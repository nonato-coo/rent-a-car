<?php
$titulo = $tituloPagina ?? 'Rent a Car · Admin';

$adminNombre = $_SESSION['usuario']['nombre']
    ?? $_SESSION['usuario']['email']
    ?? 'Administrador';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($titulo) ?></title>

    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            background: #f4f6f8;
            color: #1e293b;
        }

        .navbar {
            background: #1e293b;
            color: #fff;
            padding: 0.9rem 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.8rem;
        }

        .navbar a {
            color: #e2e8f0;
            text-decoration: none;
            margin-right: 0.9rem;
            font-size: 0.92rem;
        }

        .navbar a:hover {
            color: #fff;
        }

        .navbar-brand {
            font-weight: bold;
            font-size: 1.05rem;
            color: #fff !important;
        }

        .container {
            max-width: 1100px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        .container-sm {
            max-width: 620px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        .card {
            background: #fff;
            padding: 1.5rem;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .header-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.8rem;
            margin-bottom: 1.2rem;
        }

        label {
            display: block;
            font-weight: bold;
            margin-top: 1rem;
            margin-bottom: 0.3rem;
        }

        input, select, textarea {
            width: 100%;
            padding: 0.6rem;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            box-sizing: border-box;
            font-family: inherit;
        }

        small.hint {
            display: block;
            color: #64748b;
            margin-top: 0.25rem;
            font-size: 0.82rem;
        }

        .btn {
            padding: 0.55rem 1.1rem;
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            font-size: 0.9rem;
            display: inline-block;
        }

        .btn-sm {
            padding: 0.35rem 0.7rem;
            font-size: 0.82rem;
        }

        .btn-sec {
            background: #64748b;
        }

        .btn-warn {
            background: #d97706;
        }

        .btn-danger {
            background: #dc2626;
        }

        .btn-ok {
            background: #16a34a;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0.5rem;
            font-size: 0.92rem;
        }

        th, td {
            padding: 0.7rem 0.8rem;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }

        th {
            background: #f8fafc;
            font-weight: bold;
            color: #334155;
        }

        tr:hover {
            background: #f8fafc;
        }

        .badge {
            padding: 0.25rem 0.55rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: bold;
            display: inline-block;
        }

        .badge-ok {
            background: #dcfce7;
            color: #166534;
        }

        .badge-err {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge-warn {
            background: #fef3c7;
            color: #92400e;
        }

        .alert-ok {
            background: #dcfce7;
            color: #166534;
            padding: 0.8rem;
            border-radius: 4px;
            margin-bottom: 1rem;
        }

        .alert-err {
            background: #fee2e2;
            color: #b91c1c;
            padding: 0.8rem;
            border-radius: 4px;
            margin-bottom: 1rem;
        }
    </style>
</head>

<body>
    <nav class="navbar">
        <div>
            <a class="navbar-brand" href="/index.php">
                Rent a Car · Inicio
            </a>

            <a href="/cruds/usuarios/listar.php">Usuarios</a>
            <a href="/cruds/clientes/listar.php">Clientes</a>
            <a href="/cruds/vehiculos/listar.php">Vehículos</a>
            <a href="/cruds/alquileres/listar.php">Alquileres</a>
            <a href="/cruds/compras/listar.php">Compras</a>
            <a href="/cruds/pagos/listar.php">Pagos</a>
            <a href="/cruds/facturas/listar.php">Facturas</a>
        </div>

        <div>
            <span style="margin-right:0.8rem;">
                Hola, <?= e((string) $adminNombre) ?>
            </span>

            <a href="/logout.php" class="btn btn-sec btn-sm" style="margin-right:0;">
                Salir
            </a>
        </div>
    </nav>