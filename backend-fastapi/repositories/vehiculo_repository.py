"""Define la clase VehiculoRepository."""

from core.database import obtener_conexion
from domain.vehiculo import Vehiculo


class VehiculoRepository:
    """Gestiona el acceso a datos de los vehículos."""

    def _mapear(self, row) -> Vehiculo:
        return Vehiculo(
            id_vehiculo=row["id"],
            marca=row["marca"],
            modelo=row["modelo"],
            anio=row["anio"],
            categoria=row["categoria"],
            precio_por_dia=row["precio_por_dia"],
            stock_total=row["stock_total"],
            habilitado=row["habilitado"]
        )

    def crear(self, vehiculo: Vehiculo) -> int:
        conexion = obtener_conexion()

        try:
            cursor = conexion.execute("""
                INSERT INTO vehiculos (
                    marca, modelo, anio, categoria,
                    precio_por_dia, stock_total, habilitado
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            """, (
                vehiculo.marca,
                vehiculo.modelo,
                vehiculo.anio,
                vehiculo.categoria,
                vehiculo.precio_por_dia,
                vehiculo.stock_total,
                vehiculo.habilitado
            ))

            conexion.commit()
            return cursor.lastrowid

        finally:
            conexion.close()

    def listar_todos(self) -> list[Vehiculo]:
        conexion = obtener_conexion()

        try:
            filas = conexion.execute(
                "SELECT * FROM vehiculos"
            ).fetchall()

            return [self._mapear(f) for f in filas]

        finally:
            conexion.close()

    def obtener_por_id(self, vehiculo_id: int, conexion=None) -> Vehiculo | None:
        propia = conexion is None

        if propia:
            conexion = obtener_conexion()

        try:
            fila = conexion.execute(
                "SELECT * FROM vehiculos WHERE id = ?",
                (vehiculo_id,)
            ).fetchone()

            return self._mapear(fila) if fila else None

        finally:
            if propia:
                conexion.close()

    def actualizar(self, vehiculo: Vehiculo) -> None:
        conexion = obtener_conexion()

        try:
            conexion.execute("""
                UPDATE vehiculos
                SET marca = ?, modelo = ?, anio = ?, categoria = ?,
                    precio_por_dia = ?, stock_total = ?, habilitado = ?
                WHERE id = ?
            """, (
                vehiculo.marca,
                vehiculo.modelo,
                vehiculo.anio,
                vehiculo.categoria,
                vehiculo.precio_por_dia,
                vehiculo.stock_total,
                vehiculo.habilitado,
                vehiculo.id
            ))

            conexion.commit()

        finally:
            conexion.close()

    def actualizar_stock(
        self,
        vehiculo_id: int,
        nuevo_stock: int,
        conexion=None
    ) -> None:
        propia = conexion is None

        if propia:
            conexion = obtener_conexion()

        try:
            resultado = conexion.execute(
                "UPDATE vehiculos SET stock_total = ? WHERE id = ?",
                (nuevo_stock, vehiculo_id)
            )

            if resultado.rowcount == 0:
                raise ValueError("El vehículo no existe.")

            if propia:
                conexion.commit()

        finally:
            if propia:
                conexion.close()

    def eliminar(self, vehiculo_id: int) -> None:
        conexion = obtener_conexion()

        try:
            conexion.execute(
                "DELETE FROM vehiculos WHERE id = ?",
                (vehiculo_id,)
            )

            conexion.commit()

        finally:
            conexion.close()