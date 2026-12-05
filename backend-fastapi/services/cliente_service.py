"""Define la clase 'ServicioClientes'."""

from core.excepciones import NoEncontradoError
from repositories.cliente_repository import ClienteRepository
from repositories.usuario_repository import UsuarioRepository
from repositories.alquiler_repository import AlquilerRepository
from repositories.vehiculo_repository import VehiculoRepository
from repositories.factura_repository import FacturaRepository
from repositories.pago_repository import PagoRepository
from services.auth_service import ServicioAuth


class ServicioClientes:
    """Gestiona el CRUD de clientes y su historial de alquileres."""

    def __init__(self):
        self.cliente_repo = ClienteRepository()
        self.usuario_repo = UsuarioRepository()
        self.alquiler_repo = AlquilerRepository()
        self.vehiculo_repo = VehiculoRepository()
        self.factura_repo = FacturaRepository()
        self.pago_repo = PagoRepository()
        self.auth_service = ServicioAuth()

    def _a_dict(self, cliente) -> dict:
        datos = cliente.to_dict()

        usuario = self.usuario_repo.obtener_por_id(
            cliente.usuario_id
        )

        datos["nombre"] = usuario.nombre if usuario else None
        datos["email"] = usuario.email if usuario else None

        return datos

    def _obtener(self, cliente_id: int):
        cliente = self.cliente_repo.obtener_por_id(cliente_id)

        if not cliente:
            raise NoEncontradoError("Cliente no encontrado")

        return cliente

    def listar(self) -> list[dict]:
        return [
            self._a_dict(c)
            for c in self.cliente_repo.listar_todos()
        ]

    def obtener(self, cliente_id: int) -> dict:
        return self._a_dict(self._obtener(cliente_id))

    def crear(self, data) -> dict:
        creado = self.auth_service.registrar(
            data.nombre,
            data.email,
            data.password,
            data.telefono,
            data.direccion
        )

        return self._a_dict(
            self.cliente_repo.obtener_por_id(
                creado["cliente_id"]
            )
        )

    def actualizar(self, cliente_id: int, data) -> dict:
        cliente = self._obtener(cliente_id)

        cliente.actualizar_contacto(
            data.telefono
            if data.telefono is not None
            else cliente.telefono,

            data.direccion
            if data.direccion is not None
            else cliente.direccion
        )

        self.cliente_repo.actualizar(cliente)

        return self._a_dict(cliente)

    def eliminar(self, cliente_id: int) -> dict:
        self._obtener(cliente_id)

        if self.alquiler_repo.listar_por_cliente(cliente_id):
            raise ValueError(
                "No se puede eliminar: el cliente tiene alquileres registrados."
            )

        self.cliente_repo.eliminar(cliente_id)

        return {
            "mensaje": "Cliente eliminado",
            "id": cliente_id
        }

    def listar_alquileres(self, cliente_id: int) -> list[dict]:
        self._obtener(cliente_id)

        resultado = []

        alquileres = sorted(
            self.alquiler_repo.listar_por_cliente(cliente_id),
            key=lambda a: a.id,
            reverse=True
        )

        facturas = self.factura_repo.listar_todos()

        for alquiler in alquileres:
            datos = alquiler.to_dict()

            vehiculo = self.vehiculo_repo.obtener_por_id(
                alquiler.vehiculo_id
            )

            datos["marca"] = vehiculo.marca if vehiculo else None
            datos["modelo"] = vehiculo.modelo if vehiculo else None
            datos["anio"] = vehiculo.anio if vehiculo else None

            datos["vehiculo"] = (
                f"{vehiculo.marca} {vehiculo.modelo}"
                if vehiculo
                else None
            )

            factura = next(
                (
                    f for f in facturas
                    if f.alquiler_id == alquiler.id
                ),
                None
            )

            pagos = self.pago_repo.listar_por_alquiler(
                alquiler.id
            )

            metodos = sorted({
                pago.metodo
                for pago in pagos
                if pago.metodo
            })

            if not metodos:
                metodo_pago = "No registrado"
            elif len(metodos) == 1:
                metodo_pago = metodos[0]
            else:
                metodo_pago = "Varios métodos"

            datos["factura_id"] = factura.id if factura else None
            datos["total"] = (
                round(factura.total, 2)
                if factura
                else None
            )
            datos["metodo_pago"] = metodo_pago

            resultado.append(datos)

        return resultado