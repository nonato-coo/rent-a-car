"""Define la clase 'ServicioVehiculos'."""

import uuid
from typing import Optional

from core.excepciones import NoEncontradoError
from domain.vehiculo import Vehiculo
from repositories.vehiculo_repository import VehiculoRepository
from repositories.alquiler_repository import AlquilerRepository
from repositories.compra_repository import CompraRepository
from services.inventario_service import ServicioInventario
from utils.funciones import extraer_marcas_unicas, extraer_anios_unicos, filtrar_vehiculos_puro


class ServicioVehiculos:
    """Gestiona el CRUD de vehículos (flota), filtros y catálogos."""

    def __init__(self):
        self.vehiculo_repo = VehiculoRepository()
        self.alquiler_repo = AlquilerRepository()
        self.compra_repo = CompraRepository()
        self.inventario_service = ServicioInventario()

    def _a_dict(self, vehiculo: Vehiculo) -> dict:
        datos = vehiculo.to_dict()
        datos["disponibles"] = self.inventario_service.calcular_disponibles(vehiculo.id)
        return datos

    @staticmethod
    def _normalizar_placa(placa: Optional[str]) -> Optional[str]:
        placa = (placa or "").strip().upper()
        return placa or None

    def _validar_placa_libre(self, placa: str, vehiculo_id: Optional[int] = None) -> None:
        existente = self.vehiculo_repo.buscar_por_placa(placa)
        if existente and existente.id != vehiculo_id:
            raise ValueError(f"La placa {placa} ya está registrada en otro vehículo")

    def _obtener(self, vehiculo_id: int) -> Vehiculo:
        vehiculo = self.vehiculo_repo.obtener_por_id(vehiculo_id)
        if not vehiculo:
            raise NoEncontradoError("Vehículo no encontrado")
        return vehiculo

    def listar(self, marca: Optional[str] = None, anio: Optional[int] = None,
               categoria: Optional[str] = None, solo_disponibles: bool = False) -> list[dict]:
        vehiculos = [self._a_dict(v) for v in self.vehiculo_repo.listar_todos()]
        return filtrar_vehiculos_puro(vehiculos, marca, anio, categoria, solo_disponibles)

    def listar_marcas(self) -> list[str]:
        return extraer_marcas_unicas([v.to_dict() for v in self.vehiculo_repo.listar_todos()])

    def listar_anios(self) -> list[int]:
        return extraer_anios_unicos([v.to_dict() for v in self.vehiculo_repo.listar_todos()])

    def obtener(self, vehiculo_id: int) -> dict:
        return self._a_dict(self._obtener(vehiculo_id))

    def crear(self, data) -> dict:
        placa = self._normalizar_placa(data.placa) or f"LOT-{uuid.uuid4().hex[:8].upper()}"
        self._validar_placa_libre(placa)
        vehiculo = Vehiculo(marca=data.marca, modelo=data.modelo, placa=placa, anio=data.anio,
                            categoria=data.categoria, precio_por_dia=data.precio_por_dia,
                            stock_total=data.stock_total, habilitado=data.habilitado)
        vehiculo.id = self.vehiculo_repo.crear(vehiculo)
        return self._a_dict(vehiculo)

    def actualizar(self, vehiculo_id: int, data) -> dict:
        actual = self._obtener(vehiculo_id)
        placa = self._normalizar_placa(data.placa) or actual.placa
        if placa != actual.placa:
            self._validar_placa_libre(placa, vehiculo_id)
        editado = Vehiculo(
            id_vehiculo=vehiculo_id,
            placa=placa,
            marca=data.marca if data.marca is not None else actual.marca,
            modelo=data.modelo if data.modelo is not None else actual.modelo,
            anio=data.anio if data.anio is not None else actual.anio,
            categoria=data.categoria if data.categoria is not None else actual.categoria,
            precio_por_dia=(data.precio_por_dia if data.precio_por_dia is not None
                            else actual.precio_por_dia),
            stock_total=actual.stock_total,  # el stock solo cambia con compras
            habilitado=data.habilitado if data.habilitado is not None else actual.habilitado)
        self.vehiculo_repo.actualizar(editado)
        return self._a_dict(editado)

    def eliminar(self, vehiculo_id: int) -> dict:
        self._obtener(vehiculo_id)
        tiene_alquileres = any(a.vehiculo_id == vehiculo_id for a in self.alquiler_repo.listar_todos())
        tiene_compras = any(c.vehiculo_id == vehiculo_id for c in self.compra_repo.listar_todos())
        if tiene_alquileres or tiene_compras:
            raise ValueError("No se puede eliminar: tiene alquileres o compras asociados. "
                             "Deshabilítalo en su lugar.")
        self.vehiculo_repo.eliminar(vehiculo_id)
        return {"mensaje": "Vehículo eliminado", "id": vehiculo_id}
