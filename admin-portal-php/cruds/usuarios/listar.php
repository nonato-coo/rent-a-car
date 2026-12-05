<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$servicio = new Recursos('/usuarios');
$usuarios = $servicio->listar();

$rolFiltro = trim($_GET['rol'] ?? '');
if ($rolFiltro !== '') {
    $usuarios = $servicio->filtrar($usuarios, fn(array $u): bool => ($u['rol'] ?? '') === $rolFiltro);
}

$usuariosFormateados = $servicio->transformar($usuarios, function (array $u): array {
    $u['rol_etiqueta'] = (($u['rol'] ?? '') === 'admin') ? 'Administrador' : 'Cliente';
    return $u;
});

$totalAdmins = array_reduce(
    $usuariosFormateados,
    fn(int $acc, array $u): int => $acc + (($u['rol'] ?? '') === 'admin' ? 1 : 0),
    0
);

$mensaje = $_GET['msg'] ?? '';
$error   = $_GET['err'] ?? '';

$tituloPagina = 'Usuarios — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">
    <?php if ($mensaje !== ''): ?><div class="alert-ok"><?= e($mensaje) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>
    <div class="card">
        <div class="header-row">
            <div>
                <h2 style="margin:0;">Gestión de Usuarios</h2>
                <small style="color:#64748b;">Total: <?= count($usuariosFormateados) ?> | Administradores: <?= $totalAdmins ?></small>
            </div>
            <div style="display:flex; gap:0.5rem;">
                <form method="GET" action="/cruds/usuarios/listar.php" style="display:flex; gap:0.4rem; margin:0;">
                    <select name="rol" style="padding:0.45rem; border:1px solid #cbd5e1; border-radius:4px;">
                        <option value="">Todos</option>
                        <option value="admin" <?= $rolFiltro === 'admin' ? 'selected' : '' ?>>Admin</option>
                        <option value="cliente" <?= $rolFiltro === 'cliente' ? 'selected' : '' ?>>Cliente</option>
                    </select>
                    <button type="submit" class="btn btn-sec">Filtrar</button>
                </form>
                <a href="/cruds/usuarios/crear.php" class="btn">+ Nuevo Usuario</a>
            </div>
        </div>
        <table>
            <thead><tr><th>ID</th><th>Nombre</th><th>Correo</th><th>Rol</th><th>Acciones</th></tr></thead>
            <tbody>
                <?php if (empty($usuariosFormateados)): ?>
                    <tr><td colspan="5">No hay usuarios registrados.</td></tr>
                <?php else: foreach ($usuariosFormateados as $u): ?>
                    <tr>
                        <td><?= e($u['id'] ?? '') ?></td>
                        <td><?= e($u['nombre'] ?? '') ?></td>
                        <td><?= e($u['email'] ?? '') ?></td>
                        <td><?= e($u['rol_etiqueta']) ?></td>
                        <td style="display:flex; gap:0.4rem;">
                            <a href="/cruds/usuarios/editar.php?id=<?= e($u['id']) ?>" class="btn btn-warn">Editar</a>
                            <form method="POST" action="/cruds/usuarios/eliminar.php" style="margin:0;">
                                <input type="hidden" name="id" value="<?= e($u['id']) ?>">
                                <button type="submit" class="btn btn-danger">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>