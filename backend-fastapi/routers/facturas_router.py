"""Endpoints del CRUD de facturas (solo HTTP; la lógica está en ServicioFacturas)."""

from fastapi import APIRouter
from schemas.factura import FacturaCreate, FacturaUpdate
from services.factura_service import ServicioFacturas

router = APIRouter(tags=["Facturas"])
service = ServicioFacturas()

@router.get("/facturas")
@router.get("/facturas/", include_in_schema=False)
def listar_facturas():
    return service.listar()

@router.get("/facturas/{factura_id}")
def obtener_factura(factura_id: int):
    return service.obtener(factura_id)

@router.post("/facturas")
@router.post("/facturas/", include_in_schema=False)
def crear_factura(data: FacturaCreate):
    return service.crear(data)

@router.put("/facturas/{factura_id}")
def actualizar_factura(factura_id: int, data: FacturaUpdate):
    return service.actualizar(factura_id, data)

@router.delete("/facturas/{factura_id}")
def eliminar_factura(factura_id: int):
    return service.eliminar(factura_id)
