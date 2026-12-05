"""Define los esquemas de alquileres y reservas."""

from typing import Optional
from pydantic import BaseModel


class ReservaCreate(BaseModel):
    cliente_id: int
    vehiculo_id: int
    fecha_inicio: str
    fecha_fin: str
    metodo_pago: str = "Tarjeta Simulada"
    seguro: bool = False


class AlquilerUpdate(BaseModel):
    cliente_id: Optional[int] = None
    vehiculo_id: Optional[int] = None
    fecha_inicio: Optional[str] = None
    fecha_fin: Optional[str] = None
    estado: Optional[str] = None


class EstadoAlquilerUpdate(BaseModel):
    estado: str
