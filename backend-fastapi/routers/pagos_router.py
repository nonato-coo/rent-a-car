"""Endpoints del CRUD de pagos (solo HTTP; la lógica está en ServicioPagos)."""

from fastapi import APIRouter
from schemas.pago import PagoCreate, PagoUpdate
from services.pago_service import ServicioPagos

router = APIRouter(tags=["Pagos"])
service = ServicioPagos()

@router.get("/pagos")
@router.get("/pagos/", include_in_schema=False)
def listar_pagos():
    return service.listar()

@router.get("/pagos/{pago_id}")
def obtener_pago(pago_id: int):
    return service.obtener(pago_id)

@router.post("/pagos")
@router.post("/pagos/", include_in_schema=False)
def crear_pago(data: PagoCreate):
    return service.crear(data)

@router.put("/pagos/{pago_id}")
def actualizar_pago(pago_id: int, data: PagoUpdate):
    return service.actualizar(pago_id, data)

@router.delete("/pagos/{pago_id}")
def eliminar_pago(pago_id: int):
    return service.eliminar(pago_id)
