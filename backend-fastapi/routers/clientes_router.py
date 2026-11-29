"""Endpoints del CRUD de clientes (solo HTTP; la lógica está en ServicioClientes)."""

from fastapi import APIRouter
from schemas.cliente import ClienteCreate, ClienteUpdate
from services.cliente_service import ServicioClientes

router = APIRouter(tags=["Clientes"])
service = ServicioClientes()

@router.get("/clientes")
@router.get("/clientes/", include_in_schema=False)
def listar_clientes():
    return service.listar()

@router.get("/clientes/{cliente_id}")
def obtener_cliente(cliente_id: int):
    return service.obtener(cliente_id)

@router.post("/clientes")
@router.post("/clientes/", include_in_schema=False)
def crear_cliente(data: ClienteCreate):
    return service.crear(data)

@router.put("/clientes/{cliente_id}")
def actualizar_cliente(cliente_id: int, data: ClienteUpdate):
    return service.actualizar(cliente_id, data)

@router.delete("/clientes/{cliente_id}")
def eliminar_cliente(cliente_id: int):
    return service.eliminar(cliente_id)

@router.get("/clientes/{cliente_id}/alquileres")
def listar_alquileres_cliente(cliente_id: int):
    return service.listar_alquileres(cliente_id)
