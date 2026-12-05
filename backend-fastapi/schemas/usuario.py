"""Define los esquemas de usuarios."""

from typing import Optional
from pydantic import BaseModel


class UsuarioCreate(BaseModel):
    """Define los datos para que un administrador cree un usuario."""

    nombre: str
    email: str
    password: str
    rol: str = "cliente"


class UsuarioUpdate(BaseModel):
    """Define los campos que pueden modificarse de un usuario existente."""

    nombre: Optional[str] = None
    email: Optional[str] = None
    password: Optional[str] = None
    rol: Optional[str] = None
