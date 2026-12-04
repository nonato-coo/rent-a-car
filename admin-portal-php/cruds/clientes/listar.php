<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$extraerLista = static function ($raw): array {
    if (is_array($raw) && isset($raw['clientes']) && is_array($raw['clientes'])) {
        return $raw['clientes'];
    }
    if (is_array($raw) && isset($raw['data']) && is_array($raw['data'])) {
        return $raw['data'];
    }
    return is_array($raw) ? $raw : [];
};

$servicioClientes = new Recursos('/clientes');
$error = $_GET['err'] ?? '';
$mensaje = $_GET['msg'] ?? '';

try {
    $clientesRaw = $extraerLista($servicioClientes->listar());
} catch (Throwable $e) {
    $clientesRaw = [];
    $error = $e->getMessage();
}

$clientes = $servicioClientes->transformar($clientesRaw, function (array $c): array {
    $nombre = trim((string) ($c['nombre'] ?? $c['nombre_completo'] ?? ''));
    return $c + [
        '_nombre'    => $nombre !== '' ? $nombre : 'Sin nombre',
        '_correo'    => trim((string) ($c['correo'] ?? $c['email'] ?? '')),
        '_telefono'  => trim((string) ($c['telefono'] ?? '')),
        '_direccion' => trim((string) ($c['direccion'] ?? '')),
    ];
});

$busqueda = trim((string) ($_GET['q'] ?? ''));
if ($busqueda !== '') {
    $needle = mb_strtolower($busqueda);
    $clientes = $servicioClientes->filtrar(
        $clientes,
        fn(array $c): bool =>
            str_contains(mb_strtolower((string) $c['_nombre']), $needle) ||
            str_contains(mb_strtolower((string) $c['_correo']), $needle) ||
            str_contains(mb_strtolower((string) $c['_telefono']), $needle) ||
            str_contains(mb_strtolower((string) $c['_direccion']), $needle)
    );
}

$tituloPagina = 'Clientes — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">
    <?php if ($mensaje !== ''): ?>
        <div class="alert-ok"><?= e($mensaje) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert-err"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="header-row" style="margin-bottom:1rem; gap:0.75rem; flex-wrap:wrap;">
            <div>
                <h2 style="margin:0;">Gestión de Clientes</h2>
                <small style="color:#64748b;">Total clientes: <strong><?= count($clientes) ?></strong></small>
            </div>

            <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <form method="GET" action="/cruds/clientes/listar.php" style="display:flex; gap:0.5rem; margin:0; align-items:center;">
                    <input
                        type="text"
                        name="q"
                        placeholder="Buscar nombre, correo o teléfono..."
                        value="<?= e($busqueda) ?>"
                        style="width:240px; padding:0.45rem;"
                    >
                    <button type="submit" class="btn btn-sec">Buscar</button>
                    <?php if ($busqueda !== ''): ?>
                        <a href="/cruds/clientes/listar.php" class="btn btn-sec">Limpiar</a>
                    <?php endif; ?>
                </form>
                <a href="/cruds/clientes/crear.php" class="btn">+ Nuevo Cliente</a>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Correo</th>
                    <th>Teléfono</th>
                    <th>Dirección</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($clientes)): ?>
                    <tr>
                        <td colspan="6">
                            <?= $busqueda !== '' ? 'No se encontraron clientes con ese criterio.' : 'No hay clientes registrados.' ?>
                        </td>
                    </tr>
                <?php else: foreach ($clientes as $c): ?>
                    <tr>
                        <td><?= e($c['id'] ?? '') ?></td>
                        <td><strong><?= e($c['_nombre']) ?></strong></td>
                        <td><?= e($c['_correo'] !== '' ? $c['_correo'] : '—') ?></td>
                        <td><?= e($c['_telefono'] !== '' ? $c['_telefono'] : '—') ?></td>
                        <td><?= e($c['_direccion'] !== '' ? $c['_direccion'] : '—') ?></td>
                        <td style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                            <a href="/cruds/clientes/editar.php?id=<?= e($c['id'] ?? '') ?>" class="btn btn-warn btn-sm">Editar</a>
                            <form
                                method="POST"
                                action="/cruds/clientes/eliminar.php"
                                style="margin:0;"
                                onsubmit="return confirm('¿Eliminar este cliente?');"
                            >
                                <input type="hidden" name="id" value="<?= e($c['id'] ?? '') ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>