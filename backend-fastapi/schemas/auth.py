"""Define los esquemas de autenticación."""

from pydantic import BaseModel


class LoginRequest(BaseModel):
    """Define las credenciales necesarias para iniciar sesión."""

    email: str
    password: str


class RegistroRequest(BaseModel):
    """Define los datos para que un cliente se registre por sí mismo."""

    nombre: str
    email: str
    password: str
    telefono: str = ""
    direccion: str = ""
