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

    numero: Optional[str] = None
    alquiler_id: Optional[int] = None
    cliente_id: int
    fecha: Optional[str] = None
    fecha_emision: Optional[str] = None
    subtotal: Optional[float] = None
    impuesto: Optional[float] = None
    total: Optional[float] = None
    estado: str = "pendiente"
    detalles: list[DetalleFacturaCreate] = []


class FacturaUpdate(BaseModel):
    """Define los campos que pueden modificarse de una factura existente."""

    numero: Optional[str] = None
    alquiler_id: Optional[int] = None
    cliente_id: Optional[int] = None
    fecha: Optional[str] = None
    fecha_emision: Optional[str] = None
    subtotal: Optional[float] = None
    impuesto: Optional[float] = None
    total: Optional[float] = None
    estado: Optional[str] = None
    detalles: Optional[list[DetalleFacturaCreate]] = None