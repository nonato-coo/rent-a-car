"""Define los endpoints del CRUD de alquileres."""

from fastapi import APIRouter, HTTPException

from schemas.alquiler import (
    ReservaCreate,
    AlquilerUpdate,
    EstadoAlquilerUpdate
)
from core.excepciones import NoEncontradoError
from repositories.alquiler_repository import AlquilerRepository
from services.reservas_service import ServicioReservas


router = APIRouter(tags=["Alquileres"])

alquiler_repo = AlquilerRepository()
reservas_service = ServicioReservas()


def _error_http(e: ValueError) -> HTTPException:
    return HTTPException(
        status_code=404 if isinstance(e, NoEncontradoError) else 400,
        detail=str(e)
    )


@router.get("/alquileres")
@router.get("/alquileres/", include_in_schema=False)
def listar_alquileres():
    alquileres = sorted(
        alquiler_repo.listar_todos(),
        key=lambda a: a.id,
        reverse=True
    )

    return [a.to_dict() for a in alquileres]


@router.get("/alquileres/{alquiler_id}")
def obtener_alquiler(alquiler_id: int):
    alquiler = alquiler_repo.obtener_por_id(alquiler_id)

    if not alquiler:
        raise HTTPException(
            status_code=404,
            detail="Alquiler no encontrado"
        )

    return alquiler.to_dict()


@router.post("/alquileres")
@router.post("/alquileres/", include_in_schema=False)
def crear_alquiler(data: ReservaCreate):
    try:
        return reservas_service.crear_reserva_completa(
            data.cliente_id,
            data.vehiculo_id,
            data.fecha_inicio,
            data.fecha_fin,
            data.metodo_pago,
            data.seguro,
            data.cantidad
        )

    except ValueError as e:
        raise _error_http(e) from e


@router.put("/alquileres/{alquiler_id}/estado")
def cambiar_estado_alquiler(
    alquiler_id: int,
    data: EstadoAlquilerUpdate
):
    try:
        return reservas_service.cambiar_estado(
            alquiler_id,
            data.estado
        )

    except ValueError as e:
        raise _error_http(e) from e


@router.put("/alquileres/{alquiler_id}")
def actualizar_alquiler(
    alquiler_id: int,
    data: AlquilerUpdate
):
    try:
        return reservas_service.actualizar_alquiler(
            alquiler_id,
            data.cliente_id,
            data.vehiculo_id,
            data.fecha_inicio,
            data.fecha_fin,
            data.estado
        )

    except ValueError as e:
        raise _error_http(e) from e


@router.delete("/alquileres/{alquiler_id}")
def eliminar_alquiler(alquiler_id: int):
    try:
        reservas_service.eliminar_alquiler(alquiler_id)

    except ValueError as e:
        raise _error_http(e) from e

    return {
        "mensaje": "Alquiler eliminado",
        "id": alquiler_id
    }