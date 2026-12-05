"""Define la aplicación FastAPI y registra los routers."""

from fastapi import FastAPI, Request
from fastapi.responses import JSONResponse
from fastapi.middleware.cors import CORSMiddleware
from core.excepciones import NoEncontradoError
from core.database import inicializar_base_de_datos
from routers import (auth_router, usuarios_router, clientes_router,
                     vehiculos_router, alquileres_router, compras_router,
                     pagos_router, facturas_router, operaciones_router
)

inicializar_base_de_datos()

app = FastAPI(
    title="Rent a Car API",
    description="Backend en FastAPI para el sistema de alquiler de autos",
    version="1.0.0"
)

app.add_middleware (
    CORSMiddleware,
    allow_credentials=False,
    allow_origins=["*"],
    allow_headers=["*"],
    allow_methods=["*"]
)

app.include_router(auth_router.router)
app.include_router(usuarios_router.router)
app.include_router(clientes_router.router)
app.include_router(vehiculos_router.router)
app.include_router(alquileres_router.router)
app.include_router(compras_router.router)
app.include_router(pagos_router.router)
app.include_router(facturas_router.router)
app.include_router(operaciones_router.router)


@app.exception_handler(NoEncontradoError)
async def manejar_no_encontrado(_: Request, error: NoEncontradoError):
    """Traduce NoEncontradoError (lanzada por los services) a HTTP 404."""
    return JSONResponse(status_code=404, content={"detail": str(error)})


@app.exception_handler(ValueError)
async def manejar_valor_invalido(_: Request, error: ValueError):
    """Traduce ValueError (reglas de negocio o dominio) a HTTP 400."""
    return JSONResponse(status_code=400, content={"detail": str(error)})


@app.get("/")
def leer_raiz():
    """Devuelve un mensaje de bienvenida para verificar que el backend está funcionando."""
    return {"mensaje": "Backend de Rent a Car - FastAPI funcionando con éxito!"}
