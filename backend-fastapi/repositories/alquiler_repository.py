"""Define la clase 'AlquilerRepository'."""

from core.database import obtener_conexion
from domain.alquiler import Alquiler


class AlquilerRepository:
    """Gestiona las operaciones de acceso a datos de los alquileres."""

    def _mapear(self, row) -> Alquiler:
        """Convierte una fila de la base de datos en un objeto Alquiler."""
        return Alquiler(
            id_alquiler=row["id"],
            cliente_id=row["cliente_id"],
            vehiculo_id=row["vehiculo_id"],
            fecha_inicio=row["fecha_inicio"],
            fecha_fin=row["fecha_fin"],
            estado=row["estado"]
        )

    def crear(self, alquiler: Alquiler) -> int:
        """Registra un nuevo alquiler y retorna su identificador."""
        conexion = obtener_conexion()

        try:
            cursor = conexion.execute("""
                INSERT INTO alquileres (
                    cliente_id, vehiculo_id, fecha_inicio, fecha_fin, estado
                )
                VALUES (?, ?, ?, ?, ?)
            """, (
                alquiler.cliente_id,
                alquiler.vehiculo_id,
                alquiler.fecha_inicio,
                alquiler.fecha_fin,
                alquiler.estado
            ))

            conexion.commit()
            return cursor.lastrowid

        finally:
            conexion.close()

    def listar_todos(self) -> list[Alquiler]:
        """Obtiene todos los alquileres registrados."""
        conexion = obtener_conexion()

        try:
            filas = conexion.execute(
                "SELECT * FROM alquileres"
            ).fetchall()

            return [self._mapear(f) for f in filas]

        finally:
            conexion.close()

    def obtener_por_id(self, alquiler_id: int) -> Alquiler | None:
        """Busca un alquiler por su identificador."""
        conexion = obtener_conexion()

        try:
            fila = conexion.execute(
                "SELECT * FROM alquileres WHERE id = ?",
                (alquiler_id,)
            ).fetchone()

            return self._mapear(fila) if fila else None

        finally:
            conexion.close()

    def listar_por_cliente(self, cliente_id: int) -> list[Alquiler]:
        """Obtiene los alquileres realizados por un cliente."""
        conexion = obtener_conexion()

        try:
            filas = conexion.execute(
                "SELECT * FROM alquileres WHERE cliente_id = ?",
                (cliente_id,)
            ).fetchall()

            return [self._mapear(f) for f in filas]

        finally:
            conexion.close()

    def actualizar(self, alquiler: Alquiler) -> None:
        """Actualiza los datos de un alquiler existente."""
        conexion = obtener_conexion()

        try:
            conexion.execute("""
                UPDATE alquileres
                SET cliente_id = ?, vehiculo_id = ?, fecha_inicio = ?,
                    fecha_fin = ?, estado = ?
                WHERE id = ?
            """, (
                alquiler.cliente_id,
                alquiler.vehiculo_id,
                alquiler.fecha_inicio,
                alquiler.fecha_fin,
                alquiler.estado,
                alquiler.id
            ))

            conexion.commit()

        finally:
            conexion.close()

    def actualizar_estado(self, alquiler_id: int, estado: str) -> None:
        """Actualiza únicamente el estado de un alquiler."""
        conexion = obtener_conexion()

        try:
            conexion.execute(
                "UPDATE alquileres SET estado = ? WHERE id = ?",
                (estado, alquiler_id)
            )

            conexion.commit()

        finally:
            conexion.close()

    def eliminar(self, alquiler_id: int) -> None:
        """Elimina un alquiler por su identificador."""
        conexion = obtener_conexion()

        try:
            conexion.execute(
                "DELETE FROM alquileres WHERE id = ?",
                (alquiler_id,)
            )

            conexion.commit()

        finally:
            conexion.close()

    def contar_alquileres_activos_vehiculo(self, vehiculo_id: int,
                                           conexion=None) -> int:
        """Cuenta los alquileres reservados o activos de un vehículo."""
        propia = conexion is None
        if propia:
            conexion = obtener_conexion()

        try:
            resultado = conexion.execute("""
                SELECT COUNT(*) AS total
                FROM alquileres
                WHERE vehiculo_id = ?
                  AND estado IN ('reservado', 'activo')
            """, (vehiculo_id,)).fetchone()

            return resultado["total"] if resultado else 0

        finally:
            if propia:
                conexion.close()

    def contar_alquileres_solapados(self, vehiculo_id: int, fecha_inicio: str,
                                    fecha_fin: str,
                                    excluir_alquiler_id: int = None) -> int:
        """Cuenta los alquileres reservados o activos que coinciden con un período."""
        conexion = obtener_conexion()

        try:
            consulta = """
                SELECT COUNT(*) AS total
                FROM alquileres
                WHERE vehiculo_id = ?
                  AND estado IN ('reservado', 'activo')
                  AND fecha_inicio < ?
                  AND fecha_fin > ?
            """

            parametros = [vehiculo_id, fecha_fin, fecha_inicio]

            if excluir_alquiler_id is not None:
                consulta += " AND id != ?"
                parametros.append(excluir_alquiler_id)

            resultado = conexion.execute(
                consulta, parametros
            ).fetchone()

            return resultado["total"] if resultado else 0

        finally:
            conexion.close()