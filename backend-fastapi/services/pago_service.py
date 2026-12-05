"""Define la clase 'ServicioPagos'."""

from core.database import obtener_conexion
from core.excepciones import NoEncontradoError


class ServicioPagos:
    """Gestiona el CRUD de pagos (simulados) asociados a alquileres."""

    def listar(self) -> list[dict]:
        """Obtiene todos los pagos ordenados del más reciente al más antiguo."""
        conexion = obtener_conexion()
        filas = conexion.execute("SELECT * FROM pagos ORDER BY id DESC").fetchall()
        conexion.close()
        return [dict(f) for f in filas]

    def obtener(self, pago_id: int) -> dict:
        """Obtiene un pago por su identificador."""
        conexion = obtener_conexion()
        fila = conexion.execute("SELECT * FROM pagos WHERE id = ?", (pago_id,)).fetchone()
        conexion.close()
        if not fila:
            raise NoEncontradoError("Pago no encontrado")
        return dict(fila)

    def crear(self, data) -> dict:
        """Registra un nuevo pago y marca como pagada la factura asociada al alquiler."""
        if data.monto <= 0:
            raise ValueError("El monto debe ser mayor que cero")

        conexion = obtener_conexion()
        cursor = conexion.cursor()
        if not cursor.execute("SELECT id FROM alquileres WHERE id = ?", (data.alquiler_id,)).fetchone():
            conexion.close()
            raise NoEncontradoError("Alquiler no encontrado")

        cursor.execute("""
            INSERT INTO pagos (alquiler_id, monto, fecha, metodo, estado)
            VALUES (?, ?, ?, ?, ?)
        """, (data.alquiler_id, round(data.monto, 2), data.fecha, data.metodo, data.estado))
        nuevo_id = cursor.lastrowid

        cursor.execute(
            "UPDATE facturas SET estado = 'pagada' WHERE alquiler_id = ? AND estado = 'pendiente'",
            (data.alquiler_id,)
        )

        conexion.commit()
        creado = dict(cursor.execute("SELECT * FROM pagos WHERE id = ?", (nuevo_id,)).fetchone())
        conexion.close()
        return creado

    def actualizar(self, pago_id: int, data) -> dict:
        """Actualiza los datos de un pago existente."""
        conexion = obtener_conexion()
        cursor = conexion.cursor()
        actual = cursor.execute("SELECT * FROM pagos WHERE id = ?", (pago_id,)).fetchone()
        if not actual:
            conexion.close()
            raise NoEncontradoError("Pago no encontrado")

        d = dict(actual)
        alquiler_id = data.alquiler_id if data.alquiler_id is not None else d["alquiler_id"]
        if not cursor.execute("SELECT id FROM alquileres WHERE id = ?", (alquiler_id,)).fetchone():
            conexion.close()
            raise NoEncontradoError("Alquiler no encontrado")

        monto = float(data.monto if data.monto is not None else d["monto"])
        if monto <= 0:
            conexion.close()
            raise ValueError("El monto debe ser mayor que cero")

        metodo = data.metodo if data.metodo is not None else d["metodo"]
        fecha = data.fecha if data.fecha is not None else d["fecha"]
        estado = data.estado if data.estado is not None else (d.get("estado") or "completado")

        cursor.execute("""
            UPDATE pagos
            SET alquiler_id = ?, monto = ?, fecha = ?, metodo = ?, estado = ?
            WHERE id = ?
        """, (alquiler_id, round(monto, 2), fecha, metodo, estado, pago_id))

        conexion.commit()
        actualizado = dict(cursor.execute("SELECT * FROM pagos WHERE id = ?", (pago_id,)).fetchone())
        conexion.close()
        return actualizado

    def eliminar(self, pago_id: int) -> dict:
        """Elimina un pago y revierte a pendiente la factura asociada al alquiler."""
        conexion = obtener_conexion()
        cursor = conexion.cursor()
        actual = cursor.execute("SELECT id, alquiler_id FROM pagos WHERE id = ?", (pago_id,)).fetchone()
        if not actual:
            conexion.close()
            raise NoEncontradoError("Pago no encontrado")

        alquiler_id = dict(actual)["alquiler_id"]
        cursor.execute("DELETE FROM pagos WHERE id = ?", (pago_id,))
        cursor.execute(
            "UPDATE facturas SET estado = 'pendiente' WHERE alquiler_id = ? AND estado = 'pagada'",
            (alquiler_id,)
        )
        conexion.commit()
        conexion.close()
        return {"mensaje": "Pago eliminado", "id": pago_id}