"""Define los esquemas de clientes."""

from typing import Optional
from pydantic import BaseModel


class ClienteCreate(BaseModel):
    """Define los datos para crear un cliente junto con su usuario."""

    nombre: str
    email: str
    password: str
    telefono: str = ""
    direccion: str = ""


class ClienteUpdate(BaseModel):
    """Define los campos de contacto que pueden modificarse de un cliente."""

    telefono: Optional[str] = None
    direccion: Optional[str] = None
