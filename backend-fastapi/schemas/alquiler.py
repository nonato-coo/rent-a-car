"""Define los esquemas de alquileres y reservas."""

from typing import Optional
from pydantic import BaseModel


class ReservaCreate(BaseModel):
    """Define los datos necesarios para crear una reserva."""

    cliente_id: int
    vehiculo_id: int
    fecha_inicio: str
    fecha_fin: str
    seguro: bool = False
    cantidad: int = 1


class AlquilerUpdate(BaseModel):
    """Define los campos que pueden modificarse."""

    cliente_id: Optional[int] = None
    vehiculo_id: Optional[int] = None
    fecha_inicio: Optional[str] = None
    fecha_fin: Optional[str] = None
    estado: Optional[str] = None


class EstadoAlquilerUpdate(BaseModel):
    """Define el nuevo estado de un alquiler."""

    estado: str