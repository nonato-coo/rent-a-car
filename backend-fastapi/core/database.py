"""Define la conexión y la creación de tablas de la base de datos."""

import sqlite3

DB_NOMBRE = "rentacar.db"


def obtener_conexion():
    """Retorna una conexión a SQLite con claves foráneas activadas."""
    conexion = sqlite3.connect(DB_NOMBRE)
    conexion.execute("PRAGMA foreign_keys = ON")
    conexion.row_factory = sqlite3.Row
    return conexion


def _asegurar_columnas(cursor, tabla: str, columnas_definicion: dict[str, str]):
    """Agrega columnas faltantes en una tabla existente sin perder datos."""
    existentes = {
        fila["name"]
        for fila in cursor.execute(f"PRAGMA table_info({tabla})").fetchall()
    }
    for col, definicion in columnas_definicion.items():
        if col not in existentes:
            cursor.execute(f"ALTER TABLE {tabla} ADD COLUMN {col} {definicion}")


def inicializar_base_de_datos():
    """Crea las tablas necesarias para el sistema Rent a Car."""
    conexion = obtener_conexion()
    cursor = conexion.cursor()

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS usuarios (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        email TEXT UNIQUE NOT NULL,
        password TEXT NOT NULL,
        rol TEXT NOT NULL
    )
    """)

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS clientes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        usuario_id INTEGER,
        telefono TEXT,
        direccion TEXT,
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
    )
    """)

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS vehiculos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        placa TEXT NOT NULL UNIQUE,
        marca TEXT NOT NULL,
        modelo TEXT NOT NULL,
        anio INTEGER NOT NULL,
        categoria TEXT NOT NULL,
        precio_por_dia REAL NOT NULL,
        stock_total INTEGER NOT NULL DEFAULT 0,
        habilitado INTEGER NOT NULL DEFAULT 1
    )
    """)

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS compras (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        vehiculo_id INTEGER,
        cantidad INTEGER NOT NULL,
        costo_unitario REAL NOT NULL,
        total REAL NOT NULL DEFAULT 0,
        proveedor TEXT,
        concepto TEXT DEFAULT '',
        fecha TEXT NOT NULL,
        estado TEXT NOT NULL DEFAULT 'completada',
        FOREIGN KEY (vehiculo_id) REFERENCES vehiculos(id)
    )
    """)

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS alquileres (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        cliente_id INTEGER,
        vehiculo_id INTEGER,
        fecha_inicio TEXT NOT NULL,
        fecha_fin TEXT NOT NULL,
        estado TEXT NOT NULL DEFAULT 'reservado',
        FOREIGN KEY (cliente_id) REFERENCES clientes(id),
        FOREIGN KEY (vehiculo_id) REFERENCES vehiculos(id)
    )
    """)

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS pagos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        alquiler_id INTEGER,
        monto REAL NOT NULL,
        fecha TEXT NOT NULL,
        metodo TEXT NOT NULL,
        estado TEXT NOT NULL DEFAULT 'completado',
        FOREIGN KEY (alquiler_id) REFERENCES alquileres(id)
    )
    """)

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS facturas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        numero TEXT,
        alquiler_id INTEGER,
        cliente_id INTEGER,
        fecha TEXT NOT NULL,
        fecha_emision TEXT,
        subtotal REAL NOT NULL,
        impuesto REAL NOT NULL,
        total REAL NOT NULL,
        estado TEXT NOT NULL DEFAULT 'pendiente',
        FOREIGN KEY (alquiler_id) REFERENCES alquileres(id),
        FOREIGN KEY (cliente_id) REFERENCES clientes(id)
    )
    """)

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS detalle_factura (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        factura_id INTEGER,
        descripcion TEXT NOT NULL,
        cantidad INTEGER NOT NULL,
        precio_unitario REAL NOT NULL,
        subtotal REAL NOT NULL,
        FOREIGN KEY (factura_id) REFERENCES facturas(id)
    )
    """)

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS mantenimientos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        vehiculo_id INTEGER,
        descripcion TEXT NOT NULL,
        fecha TEXT NOT NULL,
        costo REAL,
        FOREIGN KEY (vehiculo_id) REFERENCES vehiculos(id)
    )
    """)

    _asegurar_columnas(cursor, "vehiculos", {"placa": "TEXT"})
    cursor.execute("UPDATE vehiculos SET placa = 'LOT-' || id WHERE placa IS NULL")
    cursor.execute(
        "CREATE UNIQUE INDEX IF NOT EXISTS idx_vehiculos_placa ON vehiculos(placa)"
    )

    _asegurar_columnas(cursor, "compras", {
        "total": "REAL NOT NULL DEFAULT 0",
        "concepto": "TEXT DEFAULT ''",
        "estado": "TEXT NOT NULL DEFAULT 'completada'"
    })
    cursor.execute("UPDATE compras SET total = ROUND(cantidad * costo_unitario, 2) WHERE total = 0")

    _asegurar_columnas(cursor, "facturas", {
        "numero": "TEXT",
        "fecha_emision": "TEXT",
        "estado": "TEXT NOT NULL DEFAULT 'pendiente'"
    })
    cursor.execute("UPDATE facturas SET fecha_emision = fecha WHERE fecha_emision IS NULL")

    _asegurar_columnas(cursor, "pagos", {
        "estado": "TEXT NOT NULL DEFAULT 'completado'"
    })

    conexion.commit()
    conexion.close()

    print("Base de datos inicializada correctamente.")