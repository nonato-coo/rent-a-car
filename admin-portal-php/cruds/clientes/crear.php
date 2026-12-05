<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/ApiClient.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$error = '';
$datos = ['nombre' => '', 'email' => '', 'password' => '', 'telefono' => '', 'direccion' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = [
        'nombre'    => trim($_POST['nombre'] ?? ''),
        'email'     => trim($_POST['email'] ?? ''),
        'password'  => $_POST['password'] ?? '',
        'rol'       => 'cliente',
        'telefono'  => trim($_POST['telefono'] ?? ''),
        'direccion' => trim($_POST['direccion'] ?? ''),
    ];
    $res = ApiClient::post('/registro', $datos);
    if ($res['ok']) {
        header('Location: /cruds/clientes/listar.php?msg=' . urlencode('Cliente registrado correctamente.'));
        exit;
    }
    $error = extraerErrorApi($res['data'], 'Error al registrar cliente (' . $res['status'] . ').');
}

$tituloPagina = 'Nuevo Cliente — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Nuevo Cliente</h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>
        <form method="POST" action="/cruds/clientes/crear.php" autocomplete="off">
            <label>Nombre completo</label>
            <input type="text" name="nombre" value="<?= e($datos['nombre']) ?>" autocomplete="off" required>

            <label>Correo electrónico</label>
            <input type="email" name="email" value="<?= e($datos['email']) ?>" autocomplete="off" required>

            <label>Contraseña</label>
            <input type="password" name="password" autocomplete="new-password" required>

            <label>Teléfono</label>
            <input type="text" name="telefono" value="<?= e($datos['telefono']) ?>" autocomplete="off" required>

            <label>Dirección</label>
            <input type="text" name="direccion" value="<?= e($datos['direccion']) ?>" autocomplete="off" required>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar Cliente</button>
                <a href="/cruds/clientes/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>