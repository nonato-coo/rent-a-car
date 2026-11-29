"""Define la clase 'ServicioUsuarios'."""

from core.excepciones import NoEncontradoError
from domain.usuario import Usuario
from repositories.usuario_repository import UsuarioRepository
from repositories.cliente_repository import ClienteRepository
from repositories.alquiler_repository import AlquilerRepository
from services.auth_service import ServicioAuth


class ServicioUsuarios:
    """Gestiona el CRUD de usuarios y sus reglas de eliminación."""

    def __init__(self):
        self.usuario_repo = UsuarioRepository()
        self.cliente_repo = ClienteRepository()
        self.alquiler_repo = AlquilerRepository()
        self.auth_service = ServicioAuth()

    def _obtener(self, usuario_id: int) -> Usuario:
        usuario = self.usuario_repo.obtener_por_id(usuario_id)
        if not usuario:
            raise NoEncontradoError("Usuario no encontrado")
        return usuario

    def listar(self) -> list[dict]:
        return [u.to_dict() for u in self.usuario_repo.listar_todos()]

    def obtener(self, usuario_id: int) -> dict:
        return self._obtener(usuario_id).to_dict()

    def crear(self, data) -> dict:
        return self.auth_service.crear_usuario(data.nombre, data.email, data.password, data.rol)

    def actualizar(self, usuario_id: int, data) -> dict:
        actual = self._obtener(usuario_id)
        email = data.email or actual.email
        existente = self.usuario_repo.buscar_por_email(email)
        if existente and existente.id != usuario_id:
            raise ValueError("El correo ya está registrado.")
        editado = Usuario(usuario_id=usuario_id, nombre=data.nombre or actual.nombre, email=email,
                          password=data.password or actual.password, rol=data.rol or actual.rol)
        self.usuario_repo.actualizar(editado)
        return editado.to_dict()

    def eliminar(self, usuario_id: int) -> dict:
        self._obtener(usuario_id)
        cliente = self.cliente_repo.obtener_por_usuario_id(usuario_id)
        if cliente:
            if self.alquiler_repo.listar_por_cliente(cliente.id):
                raise ValueError("No se puede eliminar: el cliente tiene alquileres registrados.")
            self.cliente_repo.eliminar(cliente.id)
        self.usuario_repo.eliminar(usuario_id)
        return {"mensaje": "Usuario eliminado", "id": usuario_id}
