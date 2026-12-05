"""Define la clase 'CompraRepository'."""

from core.database import obtener_conexion
from domain.compra import Compra


class CompraRepository:
    """Gestiona las operaciones de acceso a datos de las compras."""

    def _mapear(self, row) -> Compra:
        """Convierte una fila de la base de datos en un objeto Compra."""
        return Compra(
            compra_id=row["id"],
            vehiculo_id=row["vehiculo_id"],
            cantidad=row["cantidad"],
            costo_unitario=row["costo_unitario"],
            proveedor=row["proveedor"] or "",
            fecha=row["fecha"]
        )

    def crear(self, compra: Compra, conexion=None) -> int:
        """Registra una compra y retorna su identificador."""
        propia = conexion is None
        if propia:
            conexion = obtener_conexion()

        try:
            cursor = conexion.execute("""
                INSERT INTO compras (
                    vehiculo_id, cantidad, costo_unitario, proveedor, fecha
                )
                VALUES (?, ?, ?, ?, ?)
            """, (
                compra.vehiculo_id,
                compra.cantidad,
                compra.costo_unitario,
                compra.proveedor,
                compra.fecha
            ))

            if propia:
                conexion.commit()

            return cursor.lastrowid

        finally:
            if propia:
                conexion.close()

    def listar_todos(self) -> list[Compra]:
        """Obtiene todas las compras registradas."""
        conexion = obtener_conexion()

        try:
            filas = conexion.execute(
                "SELECT * FROM compras"
            ).fetchall()

            return [self._mapear(f) for f in filas]

        finally:
            conexion.close()

    def obtener_por_id(self, compra_id: int, conexion=None) -> Compra | None:
        """Busca una compra por su identificador."""
        propia = conexion is None
        if propia:
            conexion = obtener_conexion()

        try:
            fila = conexion.execute(
                "SELECT * FROM compras WHERE id = ?",
                (compra_id,)
            ).fetchone()

            return self._mapear(fila) if fila else None

        finally:
            if propia:
                conexion.close()

    def actualizar(self, compra: Compra, conexion=None) -> None:
        """Actualiza una compra existente."""
        propia = conexion is None
        if propia:
            conexion = obtener_conexion()

        try:
            resultado = conexion.execute("""
                UPDATE compras
                SET vehiculo_id = ?, cantidad = ?, costo_unitario = ?,
                    proveedor = ?, fecha = ?
                WHERE id = ?
            """, (
                compra.vehiculo_id,
                compra.cantidad,
                compra.costo_unitario,
                compra.proveedor,
                compra.fecha,
                compra.id
            ))

            if resultado.rowcount == 0:
                raise ValueError("La compra no existe.")

            if propia:
                conexion.commit()

        finally:
            if propia:
                conexion.close()

    def eliminar(self, compra_id: int, conexion=None) -> None:
        """Elimina una compra por su identificador."""
        propia = conexion is None
        if propia:
            conexion = obtener_conexion()

        try:
            resultado = conexion.execute(
                "DELETE FROM compras WHERE id = ?",
                (compra_id,)
            )

            if resultado.rowcount == 0:
                raise ValueError("La compra no existe.")

            if propia:
                conexion.commit()

        finally:
            if propia:
                conexion.close()