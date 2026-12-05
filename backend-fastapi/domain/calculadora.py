"""Define la clase 'CalculadoraCostos'."""


class CalculadoraCostos:
    """Proporciona métodos para calcular los costos asociados al alquiler de vehículos."""

    TASA_IMPUESTO = 0.13

    @staticmethod
    def cotizar(precio_por_dia: float, dias: int) -> dict:
        """Calcula el costo total de alquiler de un vehículo."""
        subtotal = precio_por_dia * dias
        impuesto = subtotal * CalculadoraCostos.TASA_IMPUESTO
        total = subtotal + impuesto

        return {
            "dias": dias,
            "precio_por_dia": precio_por_dia,
            "subtotal": round(subtotal, 2),
            "impuesto": round(impuesto, 2),
            "total": round(total, 2)
        }
