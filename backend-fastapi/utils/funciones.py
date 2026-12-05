"""Define funciones auxiliares para el manejo de vehículos y montos."""

from functools import reduce


def extraer_marcas_unicas(vehiculos: list[dict]) -> list[str]:
    """Obtiene las marcas únicas de una lista de vehículos."""
    marcas = map(lambda v: v["marca"], vehiculos)
    return sorted(list(set(marcas)))


def extraer_anios_unicos(vehiculos: list[dict]) -> list[int]:
    """Obtiene los años de fabricación únicos de una lista de vehículos."""
    anios = map(lambda v: v["anio"], vehiculos)
    return sorted(list(set(anios)), reverse=True)


def filtrar_vehiculos_puro(vehiculos: list[dict], marca: str = None, anio: int = None,
    categoria: str = None,solo_disponibles: bool = False) -> list[dict]:
    """Filtra vehículos según los criterios especificados sin modificar la lista original."""
    resultado = list(vehiculos)
    if marca:
        resultado = list(filter(lambda v: v["marca"].lower() == marca.lower(), resultado))
    if anio:
        resultado = list(filter(lambda v: v["anio"] == anio, resultado))
    if categoria:
        resultado = list(filter(lambda v: v["categoria"].lower() == categoria.lower(), resultado))
    if solo_disponibles:
        resultado = list(filter(
            lambda v: v.get("habilitado") == 1 and v.get("disponibles", 0) > 0,
            resultado
        ))
    return resultado


def sumar_montos(montos: list[float]) -> float:
    """Calcula la suma de una lista de montos monetarios."""
    
    if not montos:
        return 0.0
    return round(reduce(lambda acc, val: acc + val, montos, 0.0), 2)
