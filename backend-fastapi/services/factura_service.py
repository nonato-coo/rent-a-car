"""Define la clase 'ServicioFacturas'.

Contiene las reglas del CRUD de facturas; el router solo traduce HTTP.
Subtotal, impuesto y total los calcula el dominio a partir de los detalles.
"""

from core.excepciones import NoEncontradoError
from domain.factura import Factura, DetalleFactura
from repositories.factura_repository import FacturaRepository
from repositories.alquiler_repository import AlquilerRepository
from repositories.cliente_repository import ClienteRepository
from utils.funciones import sumar_montos


class ServicioFacturas:
    """Gestiona la creación, consulta, edición y eliminación de facturas."""

    def __init__(self):
        self.factura_repo = FacturaRepository()
        self.alquiler_repo = AlquilerRepository()
        self.cliente_repo = ClienteRepository()

    def _obtener(self, factura_id: int) -> Factura:
        factura = self.factura_repo.obtener_por_id(factura_id)
        if not factura:
            raise NoEncontradoError("Factura no encontrada")
        return factura

    def _verificar_referencias(self, alquiler_id: int, cliente_id: int) -> None:
        if not self.alquiler_repo.obtener_por_id(alquiler_id):
            raise NoEncontradoError("Alquiler no encontrado")
        if not self.cliente_repo.obtener_por_id(cliente_id):
            raise NoEncontradoError("Cliente no encontrado")

    @staticmethod
    def _construir_detalles(detalles) -> list[DetalleFactura]:
        if not detalles:
            raise ValueError("La factura debe tener al menos un detalle.")
        return [DetalleFactura(descripcion=d.descripcion, cantidad=d.cantidad,
                               precio_unitario=d.precio_unitario) for d in detalles]

    def listar(self) -> dict:
        facturas = sorted(self.factura_repo.listar_todos(), key=lambda f: f.id, reverse=True)
        return {
            "facturas": [f.to_dict() for f in facturas],
            "total_facturado": sumar_montos([f.total for f in facturas])
        }

    def obtener(self, factura_id: int) -> dict:
        return self._obtener(factura_id).to_dict()

    def crear(self, data) -> dict:
        self._verificar_referencias(data.alquiler_id, data.cliente_id)
        factura = Factura(alquiler_id=data.alquiler_id, cliente_id=data.cliente_id,
                          fecha=data.fecha, detalles=self._construir_detalles(data.detalles))
        factura.id = self.factura_repo.crear(factura)
        return factura.to_dict()

    def actualizar(self, factura_id: int, data) -> dict:
        actual = self._obtener(factura_id)
        alquiler_id = data.alquiler_id if data.alquiler_id is not None else actual.alquiler_id
        cliente_id = data.cliente_id if data.cliente_id is not None else actual.cliente_id
        self._verificar_referencias(alquiler_id, cliente_id)
        detalles = (self._construir_detalles(data.detalles)
                    if data.detalles is not None else actual.detalles)
        editada = Factura(id_factura=factura_id, alquiler_id=alquiler_id, cliente_id=cliente_id,
                          fecha=data.fecha if data.fecha is not None else actual.fecha,
                          detalles=detalles)
        self.factura_repo.actualizar(editada)
        return editada.to_dict()

    def eliminar(self, factura_id: int) -> dict:
        self._obtener(factura_id)
        self.factura_repo.eliminar(factura_id)
        return {"mensaje": "Factura eliminada", "id": factura_id}
