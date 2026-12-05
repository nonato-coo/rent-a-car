"""Define los esquemas de pagos."""

from typing import Optional
from pydantic import BaseModel


class PagoCreate(BaseModel):
    """Define los datos para registrar un pago simulado."""

    alquiler_id: int
    monto: float
    fecha: str
    metodo: str = "Tarjeta"
    estado: str = "completado"


class PagoUpdate(BaseModel):
    """Define los campos que pueden modificarse de un pago existente."""

    alquiler_id: Optional[int] = None
    monto: Optional[float] = None
    fecha: Optional[str] = None
    metodo: Optional[str] = None
    estado: Optional[str] = None