<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$extraerLista = static function ($raw, string $clave): array {
    if (is_array($raw) && isset($raw[$clave]) && is_array($raw[$clave])) {
        return $raw[$clave];
    }
    if (is_array($raw) && isset($raw['data']) && is_array($raw['data'])) {
        return $raw['data'];
    }
    return is_array($raw) ? $raw : [];
};

$servicio   = new Recursos('/pagos');
$pagos      = $extraerLista($servicio->listar(), 'pagos');
$alquileres = $extraerLista((new Recursos('/alquileres'))->listar(), 'alquileres');
$clientes   = $extraerLista((new Recursos('/clientes'))->listar(), 'clientes');

$mapaClientes = array_reduce($clientes, function (array $acc, array $c): array {
    $cid = (int) ($c['id'] ?? 0);
    if ($cid > 0) {
        $acc[$cid] = trim((string) ($c['nombre'] ?? $c['nombre_completo'] ?? ('Cliente #' . $cid)));
    }
    return $acc;
}, []);

$mapaAlquilerCliente = array_reduce($alquileres, function (array $acc, array $a) use ($mapaClientes): array {
    $aid = (int) ($a['id'] ?? 0);
    $cid = (int) ($a['cliente_id'] ?? 0);
    if ($aid > 0) {
        $acc[$aid] = $mapaClientes[$cid] ?? ($cid > 0 ? 'Cliente #' . $cid : 'N/D');
    }
    return $acc;
}, []);

$metodoFiltro = trim($_GET['metodo'] ?? '');
if ($metodoFiltro !== '') {
    $pagos = $servicio->filtrar(
        $pagos,
        fn(array $p): bool => mb_strtolower((string) ($p['metodo'] ?? '')) === mb_strtolower($metodoFiltro)
    );
}

$totalPagos = $servicio->sumarCampo($pagos, 'monto');

$mensaje = $_GET['msg'] ?? '';
$error   = $_GET['err'] ?? '';

$tituloPagina = 'Pagos — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">
    <?php if ($mensaje !== ''): ?><div class="alert-ok"><?= e($mensaje) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

    <div class="card">
        <div class="header-row">
            <div>
                <h2 style="margin:0;">Gestión de Pagos</h2>
                <small style="color:#64748b;">Pagos registrados: <?= count($pagos) ?> | Total recaudado: $<?= number_format($totalPagos, 2) ?></small>
            </div>
            <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <form method="GET" action="/cruds/pagos/listar.php" style="display:flex; gap:0.4rem; margin:0; align-items:center;">
                    <select name="metodo" style="padding:0.45rem; border:1px solid #cbd5e1; border-radius:4px;">
                        <option value="">Todos los métodos</option>
                        <?php foreach (['Tarjeta', 'Efectivo', 'Transferencia'] as $m): ?>
                            <option value="<?= e($m) ?>" <?= mb_strtolower($metodoFiltro) === mb_strtolower($m) ? 'selected' : '' ?>><?= e($m) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-sec">Filtrar</button>
                    <?php if ($metodoFiltro !== ''): ?>
                        <a href="/cruds/pagos/listar.php" class="btn btn-sec">Limpiar</a>
                    <?php endif; ?>
                </form>
                <a href="/cruds/pagos/crear.php" class="btn">+ Nuevo Pago</a>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Alquiler</th>
                    <th>Cliente</th>
                    <th>Fecha</th>
                    <th>Método</th>
                    <th>Monto</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pagos)): ?>
                    <tr><td colspan="7">No hay pagos registrados.</td></tr>
                <?php else: foreach ($pagos as $p): ?>
                    <?php $aid = (int) ($p['alquiler_id'] ?? 0); ?>
                    <tr>
                        <td><?= e($p['id'] ?? '') ?></td>
                        <td>Alquiler #<?= e($aid) ?></td>
                        <td><?= e($mapaAlquilerCliente[$aid] ?? 'N/D') ?></td>
                        <td><?= e(substr((string) ($p['fecha'] ?? ''), 0, 10)) ?></td>
                        <td><?= e($p['metodo'] ?? '') ?></td>
                        <td><strong>$<?= e(number_format((float) ($p['monto'] ?? 0), 2)) ?></strong></td>
                        <td>
                            <form method="POST" action="/cruds/pagos/eliminar.php" style="margin:0;" onsubmit="return confirm('¿Seguro que deseas eliminar/anular este pago?');">
                                <input type="hidden" name="id" value="<?= e($p['id'] ?? 0) ?>">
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