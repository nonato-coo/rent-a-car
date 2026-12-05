"""Define la clase 'ServicioFacturas'."""

from datetime import datetime
from core.database import obtener_conexion
from core.excepciones import NoEncontradoError
from utils.funciones import sumar_montos


class ServicioFacturas:
    """Gestiona la creación, consulta, edición y eliminación de facturas."""

    def _enriquecer(self, conexion, fila) -> dict:
        """Convierte una fila de factura en diccionario junto con sus detalles."""
        f = dict(fila)
        detalles = conexion.execute(
            "SELECT * FROM detalle_factura WHERE factura_id = ?", (f["id"],)
        ).fetchall()
        f["detalles"] = [dict(d) for d in detalles]
        if not f.get("numero"):
            f["numero"] = f"FAC-{f['id']:06d}"
        f.setdefault("estado", "pendiente")
        return f

    def listar(self) -> dict:
        """Obtiene todas las facturas registradas y el total facturado."""
        conexion = obtener_conexion()
        filas = conexion.execute("SELECT * FROM facturas ORDER BY id DESC").fetchall()
        facturas = [self._enriquecer(conexion, f) for f in filas]
        conexion.close()
        return {
            "facturas": facturas,
            "total_facturado": sumar_montos([f["total"] for f in facturas])
        }

    def obtener(self, factura_id: int) -> dict:
        """Obtiene una factura por su identificador."""
        conexion = obtener_conexion()
        fila = conexion.execute("SELECT * FROM facturas WHERE id = ?", (factura_id,)).fetchone()
        if not fila:
            conexion.close()
            raise NoEncontradoError("Factura no encontrada")
        factura = self._enriquecer(conexion, fila)
        conexion.close()
        return factura

    def crear(self, data) -> dict:
        """Registra una nueva factura con o sin detalles."""
        conexion = obtener_conexion()
        cursor = conexion.cursor()

        if not cursor.execute("SELECT id FROM clientes WHERE id = ?", (data.cliente_id,)).fetchone():
            conexion.close()
            raise NoEncontradoError("Cliente no encontrado")

        if data.alquiler_id is not None and not cursor.execute(
            "SELECT id FROM alquileres WHERE id = ?", (data.alquiler_id,)
        ).fetchone():
            conexion.close()
            raise NoEncontradoError("Alquiler no encontrado")

        fecha_valor = data.fecha or data.fecha_emision or datetime.now().strftime("%Y-%m-%d")

        if data.detalles:
            subtotal = round(sum(d.cantidad * d.precio_unitario for d in data.detalles), 2)
            impuesto = round(data.impuesto if data.impuesto is not None else subtotal * 0.13, 2)
        else:
            subtotal = round(float(data.subtotal or 0.0), 2)
            impuesto = round(float(data.impuesto or 0.0), 2)

        total = round(float(data.total), 2) if data.total is not None else round(subtotal + impuesto, 2)

        cursor.execute("""
            INSERT INTO facturas (numero, alquiler_id, cliente_id, fecha, fecha_emision, subtotal, impuesto, total, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        """, (data.numero, data.alquiler_id, data.cliente_id, fecha_valor, fecha_valor,
              subtotal, impuesto, total, data.estado))
        nuevo_id = cursor.lastrowid

        for d in (data.detalles or []):
            cursor.execute("""
                INSERT INTO detalle_factura (factura_id, descripcion, cantidad, precio_unitario, subtotal)
                VALUES (?, ?, ?, ?, ?)
            """, (nuevo_id, d.descripcion, d.cantidad, d.precio_unitario,
                  round(d.cantidad * d.precio_unitario, 2)))

        conexion.commit()
        fila = cursor.execute("SELECT * FROM facturas WHERE id = ?", (nuevo_id,)).fetchone()
        creada = self._enriquecer(conexion, fila)
        conexion.close()
        return creada

    def actualizar(self, factura_id: int, data) -> dict:
        """Actualiza los datos de una factura existente."""
        conexion = obtener_conexion()
        cursor = conexion.cursor()
        actual = cursor.execute("SELECT * FROM facturas WHERE id = ?", (factura_id,)).fetchone()
        if not actual:
            conexion.close()
            raise NoEncontradoError("Factura no encontrada")

        d = dict(actual)
        numero = data.numero if data.numero is not None else d.get("numero")
        alquiler_id = data.alquiler_id if data.alquiler_id is not None else d.get("alquiler_id")
        cliente_id = data.cliente_id if data.cliente_id is not None else d.get("cliente_id")
        fecha_nueva = data.fecha or data.fecha_emision or d.get("fecha") or ""
        estado = data.estado if data.estado is not None else (d.get("estado") or "pendiente")

        if data.detalles is not None:
            subtotal = round(sum(det.cantidad * det.precio_unitario for det in data.detalles), 2)
            impuesto = round(data.impuesto if data.impuesto is not None else subtotal * 0.13, 2)
        else:
            subtotal = round(float(data.subtotal if data.subtotal is not None else d["subtotal"]), 2)
            impuesto = round(float(data.impuesto if data.impuesto is not None else d["impuesto"]), 2)

        total = round(float(data.total), 2) if data.total is not None else round(subtotal + impuesto, 2)

        cursor.execute("""
            UPDATE facturas
            SET numero = ?, alquiler_id = ?, cliente_id = ?, fecha = ?, fecha_emision = ?,
                subtotal = ?, impuesto = ?, total = ?, estado = ?
            WHERE id = ?
        """, (numero, alquiler_id, cliente_id, fecha_nueva, fecha_nueva,
              subtotal, impuesto, total, estado, factura_id))

        if data.detalles is not None:
            cursor.execute("DELETE FROM detalle_factura WHERE factura_id = ?", (factura_id,))
            for det in data.detalles:
                cursor.execute("""
                    INSERT INTO detalle_factura (factura_id, descripcion, cantidad, precio_unitario, subtotal)
                    VALUES (?, ?, ?, ?, ?)
                """, (factura_id, det.descripcion, det.cantidad, det.precio_unitario,
                      round(det.cantidad * det.precio_unitario, 2)))

        conexion.commit()
        fila = cursor.execute("SELECT * FROM facturas WHERE id = ?", (factura_id,)).fetchone()
        actualizada = self._enriquecer(conexion, fila)
        conexion.close()
        return actualizada

    def eliminar(self, factura_id: int) -> dict:
        """Elimina una factura junto con sus detalles."""
        conexion = obtener_conexion()
        cursor = conexion.cursor()
        if not cursor.execute("SELECT id FROM facturas WHERE id = ?", (factura_id,)).fetchone():
            conexion.close()
            raise NoEncontradoError("Factura no encontrada")
        cursor.execute("DELETE FROM detalle_factura WHERE factura_id = ?", (factura_id,))
        cursor.execute("DELETE FROM facturas WHERE id = ?", (factura_id,))
        conexion.commit()
        conexion.close()
        return {"mensaje": "Factura eliminada", "id": factura_id}