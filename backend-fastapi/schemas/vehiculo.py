"""Define los esquemas de vehículos."""

from typing import Optional
from pydantic import BaseModel


class VehiculoCreate(BaseModel):
    """Define los datos necesarios para registrar un nuevo vehículo."""

    placa: Optional[str] = None
    marca: str
    modelo: str
    anio: int
    categoria: str
    precio_por_dia: float
    stock_total: int = 0
    habilitado: int = 1


class VehiculoUpdate(BaseModel):
    """Define los campos que pueden modificarse de un vehículo existente."""

    placa: Optional[str] = None
    marca: Optional[str] = None
    modelo: Optional[str] = None
    anio: Optional[int] = None
    categoria: Optional[str] = None
    precio_por_dia: Optional[float] = None
    habilitado: Optional[int] = None
