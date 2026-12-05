"""Define la clase 'ServicioReservas'."""

from datetime import datetime
from domain.alquiler import Alquiler
from domain.factura import Factura, DetalleFactura
from domain.pago import Pago
from repositories.vehiculo_repository import VehiculoRepository
from repositories.cliente_repository import ClienteRepository
from repositories.alquiler_repository import AlquilerRepository
from repositories.factura_repository import FacturaRepository
from repositories.pago_repository import PagoRepository
from services.inventario_service import ServicioInventario
from core.excepciones import NoEncontradoError


class ServicioReservas:
    """Coordina la reserva de vehículos, su facturación y el registro de pagos."""

    TRANSICIONES = {
        "reservado": ["activo", "cancelado"],
        "activo": ["devuelto"],
        "devuelto": [],
        "cancelado": []
    }

    def __init__(self):
        """Inicializa los repositorios y servicios necesarios para gestionar las reservas."""
        self.vehiculo_repo = VehiculoRepository()
        self.cliente_repo = ClienteRepository()
        self.alquiler_repo = AlquilerRepository()
        self.factura_repo = FacturaRepository()
        self.pago_repo = PagoRepository()
        self.inventario_service = ServicioInventario()

    def validar_fechas(self, fecha_inicio: str, fecha_fin: str) -> None:
        """Verifica que las fechas tengan formato YYYY-MM-DD y un rango válido."""
        formato = "%Y-%m-%d"

        try:
            inicio = datetime.strptime(fecha_inicio, formato)
            fin = datetime.strptime(fecha_fin, formato)

        except ValueError as e:
            raise ValueError(
                "Las fechas deben tener el formato YYYY-MM-DD."
            ) from e

        if fin <= inicio:
            raise ValueError(
                "La fecha de fin debe ser posterior a la fecha de inicio."
            )

    def crear_reserva_completa(
        self,
        cliente_id: int,
        vehiculo_id: int,
        fecha_inicio: str,
        fecha_fin: str,
        metodo_pago: str = "Tarjeta Simulada",
        seguro: bool = False,
        cantidad: int = 1
    ) -> dict:
        """Crea uno o varios alquileres según la cantidad elegida, su factura y su pago."""
        self.validar_fechas(fecha_inicio, fecha_fin)

        if cantidad < 1:
            raise ValueError("La cantidad de unidades a alquilar debe ser al menos 1.")

        if not self.cliente_repo.obtener_por_id(cliente_id):
            raise NoEncontradoError("Cliente no encontrado.")

        vehiculo = self.vehiculo_repo.obtener_por_id(vehiculo_id)

        if not vehiculo:
            raise NoEncontradoError("Vehículo no encontrado.")

        disponibles = self.inventario_service.calcular_disponibles(
            vehiculo_id,
            fecha_inicio,
            fecha_fin
        )

        if not vehiculo.puede_alquilarse(disponibles) or cantidad > disponibles:
            raise ValueError(
                f"Stock insuficiente para las fechas seleccionadas. "
                f"Disponibles: {disponibles}, solicitadas: {cantidad}."
            )

        alquileres_creados = []
        factura_id = None

        try:
            for _ in range(cantidad):
                alquiler = Alquiler(
                    cliente_id=cliente_id,
                    vehiculo_id=vehiculo_id,
                    fecha_inicio=fecha_inicio,
                    fecha_fin=fecha_fin,
                    estado="reservado"
                )
                alquiler.id = self.alquiler_repo.crear(alquiler)
                alquileres_creados.append(alquiler)

            principal = alquileres_creados[0]
            dias = principal.calcular_dias()
            fecha_hoy = datetime.now().strftime("%Y-%m-%d")

            sufijo_unidades = f" x {cantidad} unid." if cantidad > 1 else ""
            detalles = [
                DetalleFactura(
                    descripcion=(
                        f"Alquiler {vehiculo.marca} {vehiculo.modelo} "
                        f"({dias} días{sufijo_unidades})"
                    ),
                    cantidad=dias * cantidad,
                    precio_unitario=vehiculo.precio_por_dia
                )
            ]

            if seguro:
                detalles.append(
                    DetalleFactura(
                        descripcion=f"Seguro contra daños{sufijo_unidades}",
                        cantidad=dias * cantidad,
                        precio_unitario=10.00
                    )
                )

            factura = Factura(
                alquiler_id=principal.id,
                cliente_id=cliente_id,
                fecha=fecha_hoy,
                detalles=detalles
            )

            factura_id = self.factura_repo.crear(factura)
            factura.id = factura_id

            pago = Pago(
                alquiler_id=principal.id,
                monto=factura.total,
                fecha=fecha_hoy,
                metodo=metodo_pago
            )

            pago_id = self.pago_repo.crear(pago)

        except Exception:
            if factura_id:
                self.factura_repo.eliminar(factura_id)

            for alq in alquileres_creados:
                if alq.id:
                    self.alquiler_repo.eliminar(alq.id)
            raise

        return {
            "alquiler": principal.to_dict(),
            "alquileres_ids": [a.id for a in alquileres_creados],
            "cantidad": cantidad,
            "factura": factura.to_dict(),
            "pago_id": pago_id
        }

    def cambiar_estado(self, alquiler_id: int, nuevo_estado: str) -> dict:
        """Cambia el estado de un alquiler respetando las transiciones permitidas."""
        alquiler = self.alquiler_repo.obtener_por_id(alquiler_id)
        if not alquiler:
            raise NoEncontradoError("Alquiler no encontrado.")

        if nuevo_estado not in self.TRANSICIONES.get(alquiler.estado, []):
            raise ValueError(f"No se puede cambiar un alquiler de '{alquiler.estado}' a '{nuevo_estado}'.")

        alquiler.cambiar_estado(nuevo_estado)
        self.alquiler_repo.actualizar_estado(alquiler_id, alquiler.estado)
        return alquiler.to_dict()

    def actualizar_alquiler(self, alquiler_id: int, cliente_id: int = None, vehiculo_id: int = None,
                            fecha_inicio: str = None, fecha_fin: str = None, estado: str = None) -> dict:
        """Actualiza un alquiler y sincroniza su factura y pago asociados."""
        actual = self.alquiler_repo.obtener_por_id(alquiler_id)

        if not actual:
            raise NoEncontradoError("Alquiler no encontrado.")

        cliente_id = cliente_id if cliente_id is not None else actual.cliente_id
        vehiculo_id = vehiculo_id if vehiculo_id is not None else actual.vehiculo_id
        fecha_inicio = fecha_inicio if fecha_inicio is not None else actual.fecha_inicio
        fecha_fin = fecha_fin if fecha_fin is not None else actual.fecha_fin

        self.validar_fechas(fecha_inicio, fecha_fin)

        if not self.cliente_repo.obtener_por_id(cliente_id):
            raise NoEncontradoError("Cliente no encontrado.")

        vehiculo = self.vehiculo_repo.obtener_por_id(vehiculo_id)

        if not vehiculo:
            raise NoEncontradoError("Vehículo no encontrado.")

        if estado is not None and estado != actual.estado:
            if estado not in self.TRANSICIONES.get(actual.estado, []):
                raise ValueError(
                    f"No se puede cambiar un alquiler de '{actual.estado}' a '{estado}'."
                )

        estado_final = estado if estado is not None else actual.estado

        if estado_final in ("reservado", "activo"):
            disponibles = self.inventario_service.calcular_disponibles(
                vehiculo_id,
                fecha_inicio,
                fecha_fin,
                excluir_alquiler_id=alquiler_id
            )

            if not vehiculo.puede_alquilarse(disponibles):
                raise ValueError(
                    "El vehículo no está habilitado o no tiene unidades "
                    "disponibles para las fechas seleccionadas."
                )

        editado = Alquiler(
            cliente_id=cliente_id,
            vehiculo_id=vehiculo_id,
            fecha_inicio=fecha_inicio,
            fecha_fin=fecha_fin,
            estado=actual.estado,
            id_alquiler=alquiler_id
        )

        if estado is not None:
            editado.cambiar_estado(estado)

        cambios_facturacion = (
            cliente_id != actual.cliente_id
            or vehiculo_id != actual.vehiculo_id
            or fecha_inicio != actual.fecha_inicio
            or fecha_fin != actual.fecha_fin
        )

        if cambios_facturacion:
            facturas = [
                factura
                for factura in self.factura_repo.listar_todos()
                if factura.alquiler_id == alquiler_id
            ]

            if facturas:
                factura_actual = facturas[0]
                dias = editado.calcular_dias()

                detalles = [
                    DetalleFactura(
                        descripcion=(
                            f"Alquiler {vehiculo.marca} {vehiculo.modelo} "
                            f"({dias} días)"
                        ),
                        cantidad=dias,
                        precio_unitario=vehiculo.precio_por_dia
                    )
                ]

                detalle_seguro = next(
                    (
                        detalle
                        for detalle in factura_actual.detalles
                        if detalle.descripcion == "Seguro contra daños"
                    ),
                    None
                )

                if detalle_seguro:
                    detalles.append(
                        DetalleFactura(
                            descripcion="Seguro contra daños",
                            cantidad=dias,
                            precio_unitario=detalle_seguro.precio_unitario
                        )
                    )

                factura_actualizada = Factura(
                    alquiler_id=alquiler_id,
                    cliente_id=cliente_id,
                    fecha=factura_actual.fecha,
                    detalles=detalles,
                    impuesto_tasa=factura_actual.impuesto_tasa,
                    id_factura=factura_actual.id
                )

                self.factura_repo.actualizar(factura_actualizada)

                pagos = self.pago_repo.listar_por_alquiler(alquiler_id)

                if pagos:
                    pago_actual = pagos[0]

                    pago_actualizado = Pago(
                        alquiler_id=alquiler_id,
                        monto=factura_actualizada.total,
                        fecha=pago_actual.fecha,
                        metodo=pago_actual.metodo,
                        pago_id=pago_actual.id
                    )

                    self.pago_repo.actualizar(pago_actualizado)

        self.alquiler_repo.actualizar(editado)

        return editado.to_dict()

    def eliminar_alquiler(self, alquiler_id: int) -> None:
        """Elimina un alquiler junto con sus facturas y pagos."""
        if not self.alquiler_repo.obtener_por_id(alquiler_id):
            raise NoEncontradoError("Alquiler no encontrado.")
        for f in self.factura_repo.listar_todos():
            if f.alquiler_id == alquiler_id:
                self.factura_repo.eliminar(f.id)
        for p in self.pago_repo.listar_todos():
            if p.alquiler_id == alquiler_id:
                self.pago_repo.eliminar(p.id)
        self.alquiler_repo.eliminar(alquiler_id)