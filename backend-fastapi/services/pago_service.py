"""Define la clase 'ServicioPagos'."""

from core.excepciones import NoEncontradoError
from domain.pago import Pago
from repositories.pago_repository import PagoRepository
from repositories.alquiler_repository import AlquilerRepository


class ServicioPagos:
    """Gestiona el CRUD de pagos (simulados) asociados a alquileres."""

    def __init__(self):
        self.pago_repo = PagoRepository()
        self.alquiler_repo = AlquilerRepository()

    def _obtener(self, pago_id: int) -> Pago:
        pago = self.pago_repo.obtener_por_id(pago_id)
        if not pago:
            raise NoEncontradoError("Pago no encontrado")
        return pago

    def _verificar_alquiler(self, alquiler_id: int) -> None:
        if not self.alquiler_repo.obtener_por_id(alquiler_id):
            raise NoEncontradoError("Alquiler no encontrado")

    def listar(self) -> list[dict]:
        pagos = sorted(self.pago_repo.listar_todos(), key=lambda p: p.id, reverse=True)
        return [p.to_dict() for p in pagos]

    def obtener(self, pago_id: int) -> dict:
        return self._obtener(pago_id).to_dict()

    def crear(self, data) -> dict:
        self._verificar_alquiler(data.alquiler_id)
        pago = Pago(alquiler_id=data.alquiler_id, monto=data.monto,
                    fecha=data.fecha, metodo=data.metodo)  # ValueError si el monto es inválido
        pago.id = self.pago_repo.crear(pago)
        return pago.to_dict()

    def actualizar(self, pago_id: int, data) -> dict:
        actual = self._obtener(pago_id)
        alquiler_id = data.alquiler_id if data.alquiler_id is not None else actual.alquiler_id
        self._verificar_alquiler(alquiler_id)
        editado = Pago(pago_id=pago_id, alquiler_id=alquiler_id,
                       monto=data.monto if data.monto is not None else actual.monto,
                       fecha=data.fecha if data.fecha is not None else actual.fecha,
                       metodo=data.metodo if data.metodo is not None else actual.metodo)
        self.pago_repo.actualizar(editado)
        return editado.to_dict()

    def eliminar(self, pago_id: int) -> dict:
        self._obtener(pago_id)
        self.pago_repo.eliminar(pago_id)
        return {"mensaje": "Pago eliminado", "id": pago_id}
