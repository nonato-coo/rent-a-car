"""Endpoints del CRUD de vehiculos (solo HTTP; la lógica está en ServicioVehiculos)."""

from typing import Optional
from fastapi import APIRouter
from schemas.vehiculo import VehiculoCreate, VehiculoUpdate
from services.vehiculo_service import ServicioVehiculos

router = APIRouter(tags=["Vehículos"])
service = ServicioVehiculos()

@router.get("/vehiculos")
@router.get("/vehiculos/", include_in_schema=False)
def listar_vehiculos(marca: Optional[str] = None, anio: Optional[int] = None,
                     categoria: Optional[str] = None, solo_disponibles: bool = False):
    return service.listar(marca, anio, categoria, solo_disponibles)

@router.get("/marcas")
def listar_marcas():
    return service.listar_marcas()

@router.get("/anios")
def listar_anios():
    return service.listar_anios()

@router.get("/vehiculos/{vehiculo_id}")
def obtener_vehiculo(vehiculo_id: int):
    return service.obtener(vehiculo_id)

@router.post("/vehiculos")
@router.post("/vehiculos/", include_in_schema=False)
def crear_vehiculo(data: VehiculoCreate):
    return service.crear(data)

@router.put("/vehiculos/{vehiculo_id}")
def actualizar_vehiculo(vehiculo_id: int, data: VehiculoUpdate):
    return service.actualizar(vehiculo_id, data)

@router.delete("/vehiculos/{vehiculo_id}")
def eliminar_vehiculo(vehiculo_id: int):
    return service.eliminar(vehiculo_id)
