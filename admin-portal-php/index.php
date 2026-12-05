<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/src/Auth.php';
require_once __DIR__ . '/src/Recursos.php';
require_once __DIR__ . '/src/Helpers.php';

Auth::requerirLogin();

$usuario = $_SESSION['usuario'] ?? [];
$nombreUsuario = $usuario['nombre'] ?? ($usuario['email'] ?? 'Administrador');

$servicioVehiculos  = new Recursos('/vehiculos');
$servicioUsuarios   = new Recursos('/usuarios');
$servicioClientes   = new Recursos('/clientes');
$servicioAlquileres = new Recursos('/alquileres');

$vehiculos  = $servicioVehiculos->listar();
$usuarios   = $servicioUsuarios->listar();
$clientes   = $servicioClientes->listar();
$alquileres = $servicioAlquileres->listar();

$disponibles = $servicioVehiculos->filtrar(
    $vehiculos,
    fn(array $v): bool =>
        !empty($v['habilitado']) &&
        (int)($v['disponibles'] ?? 0) > 0
);

$tituloPagina = 'Panel Administrativo — Rent a Car';

require_once __DIR__ . '/vistas/header.php';
?>

<div class="container">

    <div class="card" style="margin-bottom: 1.5rem;">
        <div class="header-row">
            <div>
                <h1 style="margin: 0;">
                    Panel de Administración
                </h1>

                <p style="color: #64748b; margin-bottom: 0;">
                    Conectado a la API REST en
                    <code>http://127.0.0.1:8000</code>.
                </p>
            </div>

            <span class="badge badge-ok">
                Sesión activa
            </span>
        </div>

        <p style="margin-bottom: 0;">
            Bienvenido,
            <strong><?= e($nombreUsuario) ?></strong>.
        </p>
    </div>

    <div style="
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 1rem;
    ">

        <div class="card">
            <h3>Usuarios</h3>

            <p>
                <strong><?= count($usuarios) ?></strong>
                registrados
            </p>

            <a href="/cruds/usuarios/listar.php" class="btn">
                Administrar
            </a>
        </div>

        <div class="card">
            <h3>Clientes</h3>

            <p>
                <strong><?= count($clientes) ?></strong>
                registrados
            </p>

            <a href="/cruds/clientes/listar.php" class="btn">
                Administrar
            </a>
        </div>

        <div class="card">
            <h3>Vehículos</h3>

            <p>
                <strong><?= count($vehiculos) ?></strong>
                modelos

                (<?= count($disponibles) ?> disponibles)
            </p>

            <a href="/cruds/vehiculos/listar.php" class="btn">
                Administrar
            </a>
        </div>

        <div class="card">
            <h3>Alquileres</h3>

            <p>
                <strong><?= count($alquileres) ?></strong>
                registrados
            </p>

            <a href="/cruds/alquileres/listar.php" class="btn">
                Administrar
            </a>
        </div>

        <div class="card">
            <h3>Mantenimiento</h3>

            <p>
                Gestión de mantenimientos de vehículos.
            </p>

            <a href="/cruds/mantenimientos/listar.php" class="btn">
                Abrir
            </a>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/vistas/footer.php'; ?>s