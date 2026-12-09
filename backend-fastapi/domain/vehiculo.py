"""Define la clase Vehiculo."""

from domain.entidad import Entidad


class Vehiculo(Entidad):
    """Representa un modelo/lote de vehículos."""

    def __init__(
        self,
        marca: str,
        modelo: str,
        anio: int,
        categoria: str,
        precio_por_dia: float,
        stock_total: int = 0,
        habilitado: int = 1,
        id_vehiculo: int = None
    ):
        super().__init__(id_vehiculo)
        self.marca = marca
        self.modelo = modelo
        self.anio = anio
        self.categoria = categoria
        self.precio_por_dia = precio_por_dia
        self._stock_total = stock_total
        self._habilitado = habilitado

    @property
    def stock_total(self) -> int:
        return self._stock_total

    @property
    def habilitado(self) -> int:
        return self._habilitado

    def agregar_stock(self, cantidad: int) -> None:
        if cantidad > 0:
            self._stock_total += cantidad

    def puede_alquilarse(self, disponibles: int) -> bool:
        return self._habilitado == 1 and disponibles > 0

    def to_dict(self) -> dict:
        return {
            "id": self.id,
            "marca": self.marca,
            "modelo": self.modelo,
            "anio": self.anio,
            "categoria": self.categoria,
            "precio_por_dia": self.precio_por_dia,
            "stock_total": self._stock_total,
            "habilitado": self._habilitado
        }
