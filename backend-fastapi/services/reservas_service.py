"""Define la clase 'ServicioReservas'."""

from datetime import datetime

from domain.alquiler import Alquiler
from domain.factura import Factura, DetalleFactura
from repositories.vehiculo_repository import VehiculoRepository
from repositories.cliente_repository import ClienteRepository
from repositories.alquiler_repository import AlquilerRepository
from repositories.factura_repository import FacturaRepository
from services.inventario_service import ServicioInventario
from services.pago_service import ServicioPagos
from core.excepciones import NoEncontradoError


class ServicioReservas:
    """Coordina las reservas de vehículos y su facturación."""

    TRANSICIONES = {
        "reservado": ["activo", "cancelado"],
        "activo": ["devuelto"],
        "devuelto": [],
        "cancelado": []
    }

    def __init__(self):
        self.vehiculo_repo = VehiculoRepository()
        self.cliente_repo = ClienteRepository()
        self.alquiler_repo = AlquilerRepository()
        self.factura_repo = FacturaRepository()
        self.inventario_service = ServicioInventario()
        self.pago_service = ServicioPagos()

    def validar_fechas(self, fecha_inicio: str, fecha_fin: str) -> None:
        """Verifica el formato y el rango de las fechas."""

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
        seguro: bool = False,
        cantidad: int = 1
    ) -> dict:
        """Crea los alquileres y su factura, sin registrar pagos."""

        self.validar_fechas(fecha_inicio, fecha_fin)

        if cantidad < 1:
            raise ValueError(
                "La cantidad de unidades a alquilar debe ser al menos 1."
            )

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

            sufijo_unidades = (
                f" x {cantidad} unid." if cantidad > 1 else ""
            )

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

        except Exception:
            if factura_id:
                self.factura_repo.eliminar(factura_id)

            for alquiler in alquileres_creados:
                if alquiler.id:
                    self.alquiler_repo.eliminar(alquiler.id)

            raise

        return {
            "alquiler": self.obtener_alquiler(principal.id),
            "alquileres_ids": [a.id for a in alquileres_creados],
            "cantidad": cantidad,
            "factura": factura.to_dict()
        }

    def _calcular_placas_virtuales(self) -> dict[int, str | None]:
        """
        Asigna identificadores ficticios a las unidades de cada lote.

        Cada registro de alquiler representa una unidad individual.
        Las asignaciones se calculan a partir de las fechas y del stock.
        """
        vehiculos = {
            vehiculo.id: vehiculo
            for vehiculo in self.vehiculo_repo.listar_todos()
        }

        alquileres = self.alquiler_repo.listar_todos()
        placas = {}

        for vehiculo_id, vehiculo in vehiculos.items():
            unidades_libres_hasta = [
                None
                for _ in range(max(0, vehiculo.stock_total))
            ]

            alquileres_lote = [
                alquiler
                for alquiler in alquileres
                if alquiler.vehiculo_id == vehiculo_id
                and alquiler.estado != "cancelado"
            ]

            alquileres_lote.sort(
                key=lambda a: (
                    a.fecha_inicio,
                    a.fecha_fin,
                    a.id
                )
            )

            for alquiler in alquileres_lote:
                indice_unidad = next(
                    (
                        indice
                        for indice, fecha_fin_anterior
                        in enumerate(unidades_libres_hasta)
                        if fecha_fin_anterior is None
                        or fecha_fin_anterior <= alquiler.fecha_inicio
                    ),
                    None
                )

                if indice_unidad is None:
                    # Respaldo para alquileres históricos que excedan
                    # el stock actualmente registrado.
                    placas[alquiler.id] = (
                        f"UNI-{vehiculo_id:03d}-R{alquiler.id:04d}"
                    )
                    continue

                unidades_libres_hasta[indice_unidad] = alquiler.fecha_fin

                placas[alquiler.id] = (
                    f"UNI-{vehiculo_id:03d}-{indice_unidad + 1:02d}"
                )

        for alquiler in alquileres:
            if alquiler.estado == "cancelado":
                placas[alquiler.id] = None

        return placas

    def listar_alquileres(self) -> list[dict]:
        """Lista los alquileres con sus identificadores de unidad."""
        placas = self._calcular_placas_virtuales()

        alquileres = sorted(
            self.alquiler_repo.listar_todos(),
            key=lambda a: a.id,
            reverse=True
        )

        resultado = []

        for alquiler in alquileres:
            datos = alquiler.to_dict()
            datos["placa"] = placas.get(alquiler.id)
            datos["cantidad"] = 1

            resultado.append(datos)

        return resultado

    def obtener_alquiler(self, alquiler_id: int) -> dict:
        """Obtiene un alquiler con su identificador ficticio."""
        for alquiler in self.listar_alquileres():
            if alquiler["id"] == alquiler_id:
                return alquiler

        raise NoEncontradoError("Alquiler no encontrado.")
    
    def cambiar_estado(self, alquiler_id: int, nuevo_estado: str) -> dict:
        """Cambia el estado respetando las transiciones permitidas."""

        alquiler = self.alquiler_repo.obtener_por_id(alquiler_id)

        if not alquiler:
            raise NoEncontradoError("Alquiler no encontrado.")

        if nuevo_estado not in self.TRANSICIONES.get(alquiler.estado, []):
            raise ValueError(
                f"No se puede cambiar un alquiler de "
                f"'{alquiler.estado}' a '{nuevo_estado}'."
            )

        alquiler.cambiar_estado(nuevo_estado)
        self.alquiler_repo.actualizar_estado(
            alquiler_id,
            alquiler.estado
        )

        return alquiler.to_dict()

    def actualizar_alquiler(
        self,
        alquiler_id: int,
        cliente_id: int = None,
        vehiculo_id: int = None,
        fecha_inicio: str = None,
        fecha_fin: str = None,
        estado: str = None
    ) -> dict:
        """Actualiza el alquiler y su factura, sin alterar los pagos."""

        actual = self.alquiler_repo.obtener_por_id(alquiler_id)

        if not actual:
            raise NoEncontradoError("Alquiler no encontrado.")

        cliente_id = (
            cliente_id if cliente_id is not None else actual.cliente_id
        )
        vehiculo_id = (
            vehiculo_id if vehiculo_id is not None else actual.vehiculo_id
        )
        fecha_inicio = (
            fecha_inicio if fecha_inicio is not None else actual.fecha_inicio
        )
        fecha_fin = (
            fecha_fin if fecha_fin is not None else actual.fecha_fin
        )

        self.validar_fechas(fecha_inicio, fecha_fin)

        if not self.cliente_repo.obtener_por_id(cliente_id):
            raise NoEncontradoError("Cliente no encontrado.")

        vehiculo = self.vehiculo_repo.obtener_por_id(vehiculo_id)

        if not vehiculo:
            raise NoEncontradoError("Vehículo no encontrado.")

        if estado is not None and estado != actual.estado:
            if estado not in self.TRANSICIONES.get(actual.estado, []):
                raise ValueError(
                    f"No se puede cambiar un alquiler de "
                    f"'{actual.estado}' a '{estado}'."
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
                        if detalle.descripcion.startswith(
                            "Seguro contra daños"
                        )
                    ),
                    None
                )

                if detalle_seguro:
                    detalles.append(
                        DetalleFactura(
                            descripcion=detalle_seguro.descripcion,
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

        self.alquiler_repo.actualizar(editado)

        if cambios_facturacion:
            self.pago_service.recalcular_estado(alquiler_id)

        return self.obtener_alquiler(alquiler_id)

    def eliminar_alquiler(self, alquiler_id: int) -> None:
        """Elimina un alquiler junto con sus facturas y pagos."""

        if not self.alquiler_repo.obtener_por_id(alquiler_id):
            raise NoEncontradoError("Alquiler no encontrado.")

        from repositories.pago_repository import PagoRepository
        pago_repo = PagoRepository()

        for pago in pago_repo.listar_por_alquiler(alquiler_id):
            pago_repo.eliminar(pago.id)

        for factura in self.factura_repo.listar_todos():
            if factura.alquiler_id == alquiler_id:
                self.factura_repo.eliminar(factura.id)

        self.alquiler_repo.eliminar(alquiler_id)