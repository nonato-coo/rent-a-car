"""Define la clase 'ServicioPagos'."""

from core.database import obtener_conexion
from core.excepciones import NoEncontradoError


class ServicioPagos:
    """Gestiona los pagos asociados a los alquileres."""

    def _obtener_total_factura(self, cursor, alquiler_id: int) -> float:
        """Obtiene el total facturado para un alquiler."""

        fila = cursor.execute("""
            SELECT COALESCE(SUM(total), 0) AS total
            FROM facturas
            WHERE alquiler_id = ?
        """, (alquiler_id,)).fetchone()

        total = round(float(fila["total"]), 2)

        if total <= 0:
            raise NoEncontradoError(
                "No existe una factura válida para este alquiler."
            )

        return total

    def _validar_saldo(
        self,
        cursor,
        alquiler_id: int,
        monto: float,
        excluir_pago_id: int = None
    ) -> None:
        """Impide registrar pagos que superen el saldo pendiente."""

        total_factura = self._obtener_total_factura(
            cursor,
            alquiler_id
        )

        consulta = """
            SELECT COALESCE(SUM(monto), 0) AS total_pagado
            FROM pagos
            WHERE alquiler_id = ?
              AND estado = 'completado'
        """

        parametros = [alquiler_id]

        if excluir_pago_id is not None:
            consulta += " AND id != ?"
            parametros.append(excluir_pago_id)

        fila = cursor.execute(
            consulta,
            parametros
        ).fetchone()

        total_pagado = round(float(fila["total_pagado"]), 2)
        saldo = round(total_factura - total_pagado, 2)

        if round(monto, 2) > saldo:
            raise ValueError(
                f"El pago supera el saldo pendiente. "
                f"Saldo disponible: ${max(0, saldo):.2f}."
            )

    def _actualizar_estado_factura(self, cursor, alquiler_id: int) -> None:
        """Determina si las facturas están pendientes o pagadas."""

        facturas = cursor.execute(
            "SELECT id, total FROM facturas WHERE alquiler_id = ?",
            (alquiler_id,)
        ).fetchall()

        total_pagado = cursor.execute("""
            SELECT COALESCE(SUM(monto), 0)
            FROM pagos
            WHERE alquiler_id = ?
              AND estado = 'completado'
        """, (alquiler_id,)).fetchone()[0]

        total_pagado = round(float(total_pagado), 2)

        for factura in facturas:
            total_factura = round(float(factura["total"]), 2)

            estado = (
                "pagada"
                if total_pagado >= total_factura
                else "pendiente"
            )

            cursor.execute(
                "UPDATE facturas SET estado = ? WHERE id = ?",
                (estado, factura["id"])
            )

    def recalcular_estado(self, alquiler_id: int) -> None:
        """Recalcula el estado de la factura fuera de una operación de pago."""

        conexion = obtener_conexion()
        cursor = conexion.cursor()

        try:
            self._actualizar_estado_factura(cursor, alquiler_id)
            conexion.commit()
        except Exception:
            conexion.rollback()
            raise
        finally:
            conexion.close()

    def listar(self) -> list[dict]:
        conexion = obtener_conexion()

        try:
            filas = conexion.execute(
                "SELECT * FROM pagos ORDER BY id DESC"
            ).fetchall()

            return [dict(fila) for fila in filas]
        finally:
            conexion.close()

    def obtener(self, pago_id: int) -> dict:
        conexion = obtener_conexion()

        try:
            fila = conexion.execute(
                "SELECT * FROM pagos WHERE id = ?",
                (pago_id,)
            ).fetchone()

            if not fila:
                raise NoEncontradoError("Pago no encontrado")

            return dict(fila)
        finally:
            conexion.close()

    def crear(self, data) -> dict:
        if data.monto <= 0:
            raise ValueError("El monto debe ser mayor que cero")

        monto = round(float(data.monto), 2)

        conexion = obtener_conexion()
        cursor = conexion.cursor()

        try:
            alquiler = cursor.execute(
                "SELECT id FROM alquileres WHERE id = ?",
                (data.alquiler_id,)
            ).fetchone()

            if not alquiler:
                raise NoEncontradoError("Alquiler no encontrado")

            if data.estado == "completado":
                self._validar_saldo(
                    cursor,
                    data.alquiler_id,
                    monto
                )

            cursor.execute("""
                INSERT INTO pagos (
                    alquiler_id, monto, fecha, metodo, estado
                )
                VALUES (?, ?, ?, ?, ?)
            """, (
                data.alquiler_id,
                monto,
                data.fecha,
                data.metodo,
                data.estado
            ))

            nuevo_id = cursor.lastrowid

            self._actualizar_estado_factura(
                cursor,
                data.alquiler_id
            )

            creado = cursor.execute(
                "SELECT * FROM pagos WHERE id = ?",
                (nuevo_id,)
            ).fetchone()

            conexion.commit()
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

            monto = round(float(
                data.monto
                if data.monto is not None
                else actual["monto"]
            ), 2)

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

            if estado == "completado":
                self._validar_saldo(
                    cursor,
                    alquiler_id,
                    monto,
                    excluir_pago_id=pago_id
                )

            cursor.execute("""
                UPDATE pagos
                SET alquiler_id = ?, monto = ?, fecha = ?,
                    metodo = ?, estado = ?
                WHERE id = ?
            """, (
                alquiler_id,
                monto,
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

            actualizado = cursor.execute(
                "SELECT * FROM pagos WHERE id = ?",
                (pago_id,)
            ).fetchone()

            conexion.commit()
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