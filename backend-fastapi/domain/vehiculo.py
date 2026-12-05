"""Define la clase 'Vehiculo', hereda de 'Entidad'."""

from domain.entidad import Entidad


class Vehiculo(Entidad):
    """Representa un vehículo y sus características dentro del sistema de alquiler."""

    def __init__(self, marca: str, modelo: str, placa: str, anio: int, categoria: str,
                 precio_por_dia: float, stock_total: int = 0,
                 habilitado: int = 1, id_vehiculo: int = None):
        """Inicializa un vehículo con sus datos, precio y estado de disponibilidad."""
        super().__init__(id_vehiculo)
        self.marca = marca
        self.modelo = modelo
        self.placa = placa
        self.anio = anio
        self.categoria = categoria
        self.precio_por_dia = precio_por_dia
        self._stock_total = stock_total
        self._habilitado = habilitado

    @property
    def stock_total(self) -> int:
        """Retorna la cantidad total de unidades registradas para este vehículo."""
        return self._stock_total

    @property
    def habilitado(self) -> int:
        """Retorna el estado de habilitación del vehículo para su alquiler."""
        return self._habilitado

    def agregar_stock(self, cantidad: int) -> None:
        """Incrementa el inventario del vehículo según la cantidad especificada."""
        if cantidad > 0:
            self._stock_total += cantidad

    def puede_alquilarse(self, disponibles: int) -> bool:
        """Determina si el vehículo puede ser alquilado."""
        return self._habilitado == 1 and disponibles > 0

    def to_dict(self) -> dict:
        """Retorna los atributos del vehículo en un diccionario."""
        return {
            "id": self.id,
            "placa": self.placa,
            "marca": self.marca,
            "modelo": self.modelo,
            "anio": self.anio,
            "categoria": self.categoria,
            "precio_por_dia": self.precio_por_dia,
            "stock_total": self._stock_total,
            "habilitado": self._habilitado
        }
