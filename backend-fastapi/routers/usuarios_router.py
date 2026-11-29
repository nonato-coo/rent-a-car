"""Endpoints del CRUD de usuarios (solo HTTP; la lógica está en ServicioUsuarios)."""

from fastapi import APIRouter
from schemas.usuario import UsuarioCreate, UsuarioUpdate
from services.usuario_service import ServicioUsuarios

router = APIRouter(tags=["Usuarios"])
service = ServicioUsuarios()

@router.get("/usuarios")
@router.get("/usuarios/", include_in_schema=False)
def listar_usuarios():
    return service.listar()

@router.get("/usuarios/{usuario_id}")
def obtener_usuario(usuario_id: int):
    return service.obtener(usuario_id)

@router.post("/usuarios")
@router.post("/usuarios/", include_in_schema=False)
def crear_usuario(data: UsuarioCreate):
    return service.crear(data)

@router.put("/usuarios/{usuario_id}")
def actualizar_usuario(usuario_id: int, data: UsuarioUpdate):
    return service.actualizar(usuario_id, data)

@router.delete("/usuarios/{usuario_id}")
def eliminar_usuario(usuario_id: int):
    return service.eliminar(usuario_id)
