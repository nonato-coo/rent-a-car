"""Define los esquemas de facturas."""

from typing import Optional
from pydantic import BaseModel


class DetalleFacturaCreate(BaseModel):
    """Define una línea de detalle de una factura."""

    descripcion: str
    cantidad: int
    precio_unitario: float


class FacturaCreate(BaseModel):
    """Define los datos para crear una factura."""

    alquiler_id: int
    cliente_id: int
    fecha: str
    detalles: list[DetalleFacturaCreate]


class FacturaUpdate(BaseModel):
    """Define los campos que pueden modificarse de una factura existente."""

    alquiler_id: Optional[int] = None
    cliente_id: Optional[int] = None
    fecha: Optional[str] = None
    detalles: Optional[list[DetalleFacturaCreate]] = None
