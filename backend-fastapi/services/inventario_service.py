"""Define la clase 'ServicioInventario'."""

from datetime import datetime

from core.database import obtener_conexion
from core.excepciones import NoEncontradoError
from repositories.vehiculo_repository import VehiculoRepository
from repositories.alquiler_repository import AlquilerRepository
from repositories.compra_repository import CompraRepository


class ServicioInventario:
    """Gestiona el inventario de vehículos y calcula su disponibilidad."""

    def __init__(self):
        """Inicializa los repositorios necesarios para administrar el inventario."""
        self.vehiculo_repo = VehiculoRepository()
        self.alquiler_repo = AlquilerRepository()
        self.compra_repo = CompraRepository()

    def _formatear_compra(self, fila) -> dict:
        """Convierte una fila de compra en diccionario con totales y campos compatibles."""
        c = dict(fila)
        total = round(float(c.get("total") or (c["cantidad"] * c["costo_unitario"])), 2)
        c["total"] = total
        c["costo_total"] = total
        c.setdefault("concepto", "")
        c.setdefault("estado", "completada")
        return c

    def listar_compras(self) -> list[dict]:
        """Obtiene todas las compras ordenadas de la más reciente a la más antigua."""
        conexion = obtener_conexion()
        filas = conexion.execute("SELECT * FROM compras ORDER BY id DESC").fetchall()
        conexion.close()
        return [self._formatear_compra(f) for f in filas]

    def obtener_compra(self, compra_id: int) -> dict:
        """Busca una compra por su identificador."""
        conexion = obtener_conexion()
        fila = conexion.execute("SELECT * FROM compras WHERE id = ?", (compra_id,)).fetchone()
        conexion.close()
        if not fila:
            raise NoEncontradoError("Compra no encontrada")
        return self._formatear_compra(fila)

    def calcular_disponibles(self, vehiculo_id: int, fecha_inicio: str = None,
                             fecha_fin: str = None,
                             excluir_alquiler_id: int = None) -> int:
        """Calcula las unidades disponibles de un vehículo para un período."""
        vehiculo = self.vehiculo_repo.obtener_por_id(vehiculo_id)
        if not vehiculo:
            return 0

        if fecha_inicio is not None and fecha_fin is not None:
            ocupados = self.alquiler_repo.contar_alquileres_solapados(
                vehiculo_id, fecha_inicio, fecha_fin, excluir_alquiler_id
            )
        else:
            ocupados = self.alquiler_repo.contar_alquileres_activos_vehiculo(
                vehiculo_id
            )

        return max(vehiculo.stock_total - ocupados, 0)

    def _ajustar_stock(self, vehiculo_id: int, delta: int, conexion) -> int:
        """Ajusta el stock dentro de la transacción actual."""
        vehiculo = self.vehiculo_repo.obtener_por_id(vehiculo_id, conexion)

        if not vehiculo:
            raise ValueError("El vehículo no existe.")

        nuevo_stock = vehiculo.stock_total + delta

        ocupados = self.alquiler_repo.contar_alquileres_activos_vehiculo(
            vehiculo_id, conexion
        )

        if nuevo_stock < ocupados:
            raise ValueError(
                "El stock no puede quedar por debajo de las unidades alquiladas."
            )

        self.vehiculo_repo.actualizar_stock(vehiculo_id, nuevo_stock, conexion)

        return nuevo_stock

    def registrar_compra(self, vehiculo_id: int, cantidad: int,
                         costo_unitario: float,
                         proveedor: str = "Proveedor General",
                         fecha: str = None,
                         concepto: str = "",
                         estado: str = "completada") -> dict:
        """Registra una compra y aumenta el inventario en una transacción."""
        if cantidad <= 0:
            raise ValueError("La cantidad debe ser mayor que cero.")
        if costo_unitario < 0:
            raise ValueError("El costo unitario no puede ser negativo.")

        conexion = obtener_conexion()

        try:
            conexion.execute("BEGIN IMMEDIATE")

            vehiculo = self.vehiculo_repo.obtener_por_id(vehiculo_id, conexion)
            if not vehiculo:
                raise NoEncontradoError("El vehículo no existe.")

            fecha = fecha or datetime.now().strftime("%Y-%m-%d")
            total = round(cantidad * costo_unitario, 2)

            cursor = conexion.execute("""
                INSERT INTO compras (vehiculo_id, cantidad, costo_unitario, total, proveedor, concepto, fecha, estado)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            """, (vehiculo_id, cantidad, round(costo_unitario, 2), total, proveedor, concepto, fecha, estado))
            compra_id = cursor.lastrowid

            if estado != "anulada":
                vehiculo.agregar_stock(cantidad)
                self.vehiculo_repo.actualizar_stock(vehiculo_id, vehiculo.stock_total, conexion)

            ocupados = self.alquiler_repo.contar_alquileres_activos_vehiculo(vehiculo_id, conexion)
            disponibles = max(vehiculo.stock_total - ocupados, 0)

            conexion.commit()

            return {
                "id": compra_id,
                "compra_id": compra_id,
                "vehiculo_id": vehiculo_id,
                "cantidad": cantidad,
                "costo_unitario": round(costo_unitario, 2),
                "total": total,
                "costo_total": total,
                "proveedor": proveedor,
                "concepto": concepto,
                "fecha": fecha,
                "estado": estado,
                "nuevo_stock_total": vehiculo.stock_total,
                "disponibles": disponibles
            }

        except Exception:
            conexion.rollback()
            raise

        finally:
            conexion.close()

    def actualizar_compra(self, compra_id: int, vehiculo_id: int = None,
                          cantidad: int = None,
                          costo_unitario: float = None,
                          proveedor: str = None,
                          fecha: str = None,
                          concepto: str = None,
                          estado: str = None) -> dict:
        """Actualiza una compra y reajusta el inventario en una transacción."""
        conexion = obtener_conexion()

        try:
            conexion.execute("BEGIN IMMEDIATE")

            fila = conexion.execute("SELECT * FROM compras WHERE id = ?", (compra_id,)).fetchone()
            if not fila:
                raise NoEncontradoError("La compra no existe.")

            actual = dict(fila)
            nuevo_vehiculo_id = vehiculo_id if vehiculo_id is not None else actual["vehiculo_id"]
            nueva_cantidad = cantidad if cantidad is not None else actual["cantidad"]
            nuevo_costo = costo_unitario if costo_unitario is not None else actual["costo_unitario"]
            nuevo_proveedor = proveedor if proveedor is not None else (actual.get("proveedor") or "")
            nuevo_concepto = concepto if concepto is not None else (actual.get("concepto") or "")
            nueva_fecha = fecha if fecha is not None else actual["fecha"]
            nuevo_estado = estado if estado is not None else (actual.get("estado") or "completada")

            if nueva_cantidad <= 0 or nuevo_costo < 0:
                raise ValueError("Cantidad o costo unitario inválido.")

            if (actual.get("estado") or "completada") != "anulada":
                self._ajustar_stock(actual["vehiculo_id"], -actual["cantidad"], conexion)

            if nuevo_estado != "anulada":
                self._ajustar_stock(nuevo_vehiculo_id, nueva_cantidad, conexion)

            nuevo_total = round(nueva_cantidad * nuevo_costo, 2)
            conexion.execute("""
                UPDATE compras
                SET vehiculo_id = ?, cantidad = ?, costo_unitario = ?, total = ?,
                    proveedor = ?, concepto = ?, fecha = ?, estado = ?
                WHERE id = ?
            """, (nuevo_vehiculo_id, nueva_cantidad, round(nuevo_costo, 2), nuevo_total,
                  nuevo_proveedor, nuevo_concepto, nueva_fecha, nuevo_estado, compra_id))

            conexion.commit()

            return {
                "id": compra_id,
                "vehiculo_id": nuevo_vehiculo_id,
                "cantidad": nueva_cantidad,
                "costo_unitario": round(nuevo_costo, 2),
                "total": nuevo_total,
                "costo_total": nuevo_total,
                "proveedor": nuevo_proveedor,
                "concepto": nuevo_concepto,
                "fecha": nueva_fecha,
                "estado": nuevo_estado
            }

        except Exception:
            conexion.rollback()
            raise

        finally:
            conexion.close()

    def eliminar_compra(self, compra_id: int) -> None:
        """Elimina una compra y descuenta sus unidades en una transacción."""
        conexion = obtener_conexion()

        try:
            conexion.execute("BEGIN IMMEDIATE")

            fila = conexion.execute("SELECT * FROM compras WHERE id = ?", (compra_id,)).fetchone()
            if not fila:
                raise NoEncontradoError("La compra no existe.")

            actual = dict(fila)
            if (actual.get("estado") or "completada") != "anulada":
                self._ajustar_stock(actual["vehiculo_id"], -actual["cantidad"], conexion)

            conexion.execute("DELETE FROM compras WHERE id = ?", (compra_id,))
            conexion.commit()

        except Exception:
            conexion.rollback()
            raise

        finally:
            conexion.close()