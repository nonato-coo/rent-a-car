"""Define la clase 'ServicioPagos'."""

from core.database import obtener_conexion
from core.excepciones import NoEncontradoError


class ServicioPagos:
    """Gestiona los pagos asociados a los alquileres."""

    def _actualizar_estado_factura(self, cursor, alquiler_id: int) -> None:
        """Determina si la factura está pendiente o pagada."""

        facturas = cursor.execute(
            "SELECT id, total FROM facturas WHERE alquiler_id = ?",
            (alquiler_id,)
        ).fetchall()

        total_pagado = cursor.execute("""
            SELECT COALESCE(SUM(monto), 0)
            FROM pagos
            WHERE alquiler_id = ? AND estado = 'completado'
        """, (alquiler_id,)).fetchone()[0]

        for factura in facturas:
            estado = (
                "pagada"
                if round(float(total_pagado), 2) >= round(float(factura["total"]), 2)
                else "pendiente"
            )

            cursor.execute(
                "UPDATE facturas SET estado = ? WHERE id = ?",
                (estado, factura["id"])
            )

    def listar(self) -> list[dict]:
        conexion = obtener_conexion()

        filas = conexion.execute(
            "SELECT * FROM pagos ORDER BY id DESC"
        ).fetchall()

        conexion.close()

        return [dict(fila) for fila in filas]

    def obtener(self, pago_id: int) -> dict:
        conexion = obtener_conexion()

        fila = conexion.execute(
            "SELECT * FROM pagos WHERE id = ?",
            (pago_id,)
        ).fetchone()

        conexion.close()

        if not fila:
            raise NoEncontradoError("Pago no encontrado")

        return dict(fila)

    def crear(self, data) -> dict:
        if data.monto <= 0:
            raise ValueError("El monto debe ser mayor que cero")

        conexion = obtener_conexion()
        cursor = conexion.cursor()

        try:
            alquiler = cursor.execute(
                "SELECT id FROM alquileres WHERE id = ?",
                (data.alquiler_id,)
            ).fetchone()

            if not alquiler:
                raise NoEncontradoError("Alquiler no encontrado")

            cursor.execute("""
                INSERT INTO pagos (
                    alquiler_id, monto, fecha, metodo, estado
                )
                VALUES (?, ?, ?, ?, ?)
            """, (
                data.alquiler_id,
                round(data.monto, 2),
                data.fecha,
                data.metodo,
                data.estado
            ))

            nuevo_id = cursor.lastrowid

            self._actualizar_estado_factura(
                cursor,
                data.alquiler_id
            )

            conexion.commit()

            creado = cursor.execute(
                "SELECT * FROM pagos WHERE id = ?",
                (nuevo_id,)
            ).fetchone()

            return dict(creado)

        except Exception:
            conexion.rollback()
            raise

        finally:
            conexion.close()

    def actualizar(self, pago_id: int, data) -> dict:
        conexion = obtener_conexion()
        cursor = conexion.cursor()

        try:
            actual = cursor.execute(
                "SELECT * FROM pagos WHERE id = ?",
                (pago_id,)
            ).fetchone()

            if not actual:
                raise NoEncontradoError("Pago no encontrado")

            actual = dict(actual)

            alquiler_anterior = actual["alquiler_id"]

            alquiler_id = (
                data.alquiler_id
                if data.alquiler_id is not None
                else actual["alquiler_id"]
            )

            if not cursor.execute(
                "SELECT id FROM alquileres WHERE id = ?",
                (alquiler_id,)
            ).fetchone():
                raise NoEncontradoError("Alquiler no encontrado")

            monto = float(
                data.monto
                if data.monto is not None
                else actual["monto"]
            )

            if monto <= 0:
                raise ValueError("El monto debe ser mayor que cero")

            metodo = (
                data.metodo
                if data.metodo is not None
                else actual["metodo"]
            )

            fecha = (
                data.fecha
                if data.fecha is not None
                else actual["fecha"]
            )

            estado = (
                data.estado
                if data.estado is not None
                else actual["estado"]
            )

            cursor.execute("""
                UPDATE pagos
                SET alquiler_id = ?, monto = ?, fecha = ?,
                    metodo = ?, estado = ?
                WHERE id = ?
            """, (
                alquiler_id,
                round(monto, 2),
                fecha,
                metodo,
                estado,
                pago_id
            ))

            self._actualizar_estado_factura(
                cursor,
                alquiler_anterior
            )

            if alquiler_id != alquiler_anterior:
                self._actualizar_estado_factura(
                    cursor,
                    alquiler_id
                )

            conexion.commit()

            actualizado = cursor.execute(
                "SELECT * FROM pagos WHERE id = ?",
                (pago_id,)
            ).fetchone()

            return dict(actualizado)

        except Exception:
            conexion.rollback()
            raise

        finally:
            conexion.close()

    def eliminar(self, pago_id: int) -> dict:
        conexion = obtener_conexion()
        cursor = conexion.cursor()

        try:
            actual = cursor.execute(
                "SELECT id, alquiler_id FROM pagos WHERE id = ?",
                (pago_id,)
            ).fetchone()

            if not actual:
                raise NoEncontradoError("Pago no encontrado")

            alquiler_id = actual["alquiler_id"]

            cursor.execute(
                "DELETE FROM pagos WHERE id = ?",
                (pago_id,)
            )

            self._actualizar_estado_factura(
                cursor,
                alquiler_id
            )

            conexion.commit()

            return {
                "mensaje": "Pago eliminado",
                "id": pago_id
            }

        except Exception:
            conexion.rollback()
            raise

        finally:
            conexion.close()