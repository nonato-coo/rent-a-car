"""Define el esquema de la cotización."""

from pydantic import BaseModel


class CotizacionRequest(BaseModel):
    """Define los datos necesarios para cotizar un alquiler."""

    vehiculo_id: int
    fecha_inicio: str
    fecha_fin: str
