"""Define los esquemas de compras."""

from typing import Optional
from pydantic import BaseModel


class CompraCreate(BaseModel):
    """Define los datos para registrar una compra de vehículos."""

    vehiculo_id: int
    cantidad: int
    costo_unitario: float
    proveedor: str = "Proveedor General"
    concepto: str = ""
    fecha: Optional[str] = None
    estado: str = "completada"


class CompraUpdate(BaseModel):
    """Define los campos que pueden modificarse de una compra existente."""

    vehiculo_id: Optional[int] = None
    cantidad: Optional[int] = None
    costo_unitario: Optional[float] = None
    proveedor: Optional[str] = None
    concepto: Optional[str] = None
    fecha: Optional[str] = None
    estado: Optional[str] = None