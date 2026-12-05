<?php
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

$extraerLista = static function ($raw, string $clave): array {
    if (is_array($raw) && isset($raw[$clave]) && is_array($raw[$clave])) {
        return $raw[$clave];
    }
    if (is_array($raw) && isset($raw['data']) && is_array($raw['data'])) {
        return $raw['data'];
    }
    return is_array($raw) ? $raw : [];
};

$servicioUsuarios = new Recursos('/usuarios');
$listaUsuarios = $extraerLista($servicioUsuarios->listar(), 'usuarios');
$encontrados = array_values($servicioUsuarios->filtrar(
    $listaUsuarios,
    fn(array $u): bool => (int) ($u['id'] ?? 0) === $id
));
$usuarioActual = $encontrados[0] ?? null;

if (!$usuarioActual) {
    header('Location: /cruds/usuarios/listar.php?err=' . urlencode('No se encontró el usuario #' . $id));
    exit;
}

$rolActual = strtolower(trim((string) ($usuarioActual['rol'] ?? 'cliente')));

// Si el usuario tiene rol 'cliente', redirigir directo a editar clientes
if ($rolActual === 'cliente') {
    $emailUsuario = strtolower(trim((string) ($usuarioActual['email'] ?? $usuarioActual['correo'] ?? '')));
    $servicioClientes = new Recursos('/clientes');
    $listaClientes = $extraerLista($servicioClientes->listar(), 'clientes');

    $clienteMatch = array_values($servicioClientes->filtrar(
        $listaClientes,
        fn(array $c): bool => strtolower(trim((string) ($c['email'] ?? $c['correo'] ?? ''))) === $emailUsuario
    ));

    if (!empty($clienteMatch) && (int) ($clienteMatch[0]['id'] ?? 0) > 0) {
        $clienteId = (int) $clienteMatch[0]['id'];
        header('Location: /cruds/clientes/editar.php?id=' . $clienteId);
        exit;
    }

    header('Location: /cruds/clientes/listar.php?err=' . urlencode('Este usuario es cliente, pero no tiene ficha asociada en Clientes.'));
    exit;
}

// Si es Administrador, muestra la edición de administrador
$error = '';
$datos = [
    'nombre' => (string) ($usuarioActual['nombre'] ?? ''),
    'email'  => (string) ($usuarioActual['email'] ?? $usuarioActual['correo'] ?? ''),
    'rol'    => 'admin',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos['nombre'] = trim((string) ($_POST['nombre'] ?? ''));
    $datos['email']  = trim((string) ($_POST['email'] ?? ''));

    $payload = [
        'nombre' => $datos['nombre'],
        'email'  => $datos['email'],
        'rol'    => 'admin',
    ];

    if (trim((string) ($_POST['password'] ?? '')) !== '') {
        $payload['password'] = (string) $_POST['password'];
    }

    $res = $servicioUsuarios->actualizar($id, $payload);
    if (!empty($res['ok'])) {
        header('Location: /cruds/usuarios/listar.php?msg=' . urlencode('Administrador actualizado correctamente.'));
        exit;
    }
    $error = extraerErrorApi($res['data'] ?? null, 'Error al actualizar administrador (' . ($res['status'] ?? 0) . ').');
}

$tituloPagina = 'Editar Administrador #' . $id . ' — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Editar Administrador #<?= e($id) ?></h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" action="/cruds/usuarios/editar.php?id=<?= e($id) ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">
            <input type="hidden" name="rol" value="admin">

            <label>Nombre completo</label>
            <input type="text" name="nombre" value="<?= e($datos['nombre']) ?>" required>

            <label>Correo electrónico</label>
            <input type="email" name="email" value="<?= e($datos['email']) ?>" required>

            <label>Nueva contraseña (opcional)</label>
            <input type="password" name="password" autocomplete="new-password">
            <small class="hint">Déjalo en blanco si no deseas cambiar la contraseña actual.</small>

            <label>Rol</label>
            <input type="text" value="Administrador" readonly style="background:#f8fafc; color:#475569;">

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn btn-warn">Guardar Cambios</button>
                <a href="/cruds/usuarios/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>