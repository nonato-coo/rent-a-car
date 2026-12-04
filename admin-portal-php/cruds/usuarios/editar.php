<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
if ($id <= 0) {
    header('Location: /cruds/usuarios/listar.php?err=' . urlencode('ID de usuario no válido.'));
    exit;
}

$servicio = new Recursos('/usuarios');
$error = '';

$lista = $servicio->listar();
$encontrados = $servicio->filtrar(
    $lista,
    fn(array $u): bool => (int) ($u['id'] ?? 0) === $id
);
$datos = $encontrados[0] ?? null;

if (!$datos) {
    header('Location: /cruds/usuarios/listar.php?err=' . urlencode('No se encontró el usuario #' . $id));
    exit;
}

$rolActual = strtolower(trim((string) ($datos['rol'] ?? 'cliente')));
if (!in_array($rolActual, ['admin', 'cliente'], true)) {
    $rolActual = 'cliente';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datosPost = [
        'nombre' => trim($_POST['nombre'] ?? ''),
        'email'  => trim($_POST['email'] ?? ''),
        'rol'    => $rolActual,
    ];

    if (trim($_POST['password'] ?? '') !== '') {
        $datosPost['password'] = $_POST['password'];
    }

    $res = $servicio->actualizar($id, $datosPost);
    if (!empty($res['ok'])) {
        header('Location: /cruds/usuarios/listar.php?msg=' . urlencode('Usuario actualizado correctamente.'));
        exit;
    }

    $datos = array_merge($datos, $datosPost);
    $error = extraerErrorApi($res['data'] ?? null, 'Error al actualizar usuario (' . ($res['status'] ?? 500) . ').');
}

$tituloPagina = 'Editar Usuario #' . $id . ' — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Editar Usuario #<?= e($id) ?></h2>
        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="/cruds/usuarios/editar.php?id=<?= e($id) ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">

            <label>Nombre completo</label>
            <input type="text" name="nombre" value="<?= e($datos['nombre'] ?? '') ?>" required>

            <label>Correo electrónico</label>
            <input type="email" name="email" value="<?= e($datos['email'] ?? '') ?>" required>

            <label>Nueva contraseña (opcional)</label>
            <input type="password" name="password" autocomplete="new-password">

            <label>Rol</label>
            <select name="rol_display" disabled>
                <option value="cliente" <?= $rolActual === 'cliente' ? 'selected' : '' ?>>Cliente</option>
                <option value="admin" <?= $rolActual === 'admin' ? 'selected' : '' ?>>Administrador</option>
            </select>
            <input type="hidden" name="rol" value="<?= e($rolActual) ?>">

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn btn-warn">Guardar Cambios</button>
                <a href="/cruds/usuarios/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>