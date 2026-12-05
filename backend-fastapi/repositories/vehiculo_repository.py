"""Define la clase 'VehiculoRepository'."""

from core.database import obtener_conexion
from domain.vehiculo import Vehiculo


class VehiculoRepository:
    """Gestiona las operaciones de acceso a datos de los vehículos."""

    def _mapear(self, row) -> Vehiculo:
        """Convierte una fila de la base de datos en un objeto Vehiculo."""
        return Vehiculo(
            id_vehiculo=row["id"],
            placa=row["placa"],
            marca=row["marca"],
            modelo=row["modelo"],
            anio=row["anio"],
            categoria=row["categoria"],
            precio_por_dia=row["precio_por_dia"],
            stock_total=row["stock_total"],
            habilitado=row["habilitado"]
        )

    def crear(self, vehiculo: Vehiculo) -> int:
        """Registra un nuevo vehículo y retorna su identificador."""
        conexion = obtener_conexion()

        try:
            cursor = conexion.execute("""
                INSERT INTO vehiculos (
                    placa, marca, modelo, anio, categoria,
                    precio_por_dia, stock_total, habilitado
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            """, (
                vehiculo.placa,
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
        """Obtiene todos los vehículos registrados."""
        conexion = obtener_conexion()

        try:
            filas = conexion.execute(
                "SELECT * FROM vehiculos"
            ).fetchall()

            return [self._mapear(f) for f in filas]

        finally:
            conexion.close()

    def obtener_por_id(self, vehiculo_id: int, conexion=None) -> Vehiculo | None:
        """Busca un vehículo por su identificador."""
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

    def buscar_por_placa(self, placa: str) -> Vehiculo | None:
        """Busca un vehículo por su placa."""
        conexion = obtener_conexion()

        try:
            fila = conexion.execute(
                "SELECT * FROM vehiculos WHERE placa = ?",
                (placa,)
            ).fetchone()

            return self._mapear(fila) if fila else None

        finally:
            conexion.close()

    def actualizar(self, vehiculo: Vehiculo) -> None:
        """Actualiza los datos de un vehículo existente."""
        conexion = obtener_conexion()

        try:
            conexion.execute("""
                UPDATE vehiculos
                SET placa = ?, marca = ?, modelo = ?, anio = ?,
                    categoria = ?, precio_por_dia = ?,
                    stock_total = ?, habilitado = ?
                WHERE id = ?
            """, (
                vehiculo.placa,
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

    def actualizar_stock(self, vehiculo_id: int, nuevo_stock: int,
                         conexion=None) -> None:
        """Actualiza el inventario usando una conexión compartida si se proporciona."""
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
        """Elimina un vehículo por su identificador."""
        conexion = obtener_conexion()

        try:
            conexion.execute(
                "DELETE FROM vehiculos WHERE id = ?",
                (vehiculo_id,)
            )

            conexion.commit()

        finally:
            conexion.close()