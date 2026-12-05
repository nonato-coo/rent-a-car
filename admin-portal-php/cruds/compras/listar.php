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

$servicioCompras   = new Recursos('/compras');
$servicioVehiculos = new Recursos('/vehiculos');

$compras   = $extraerLista($servicioCompras->listar(), 'compras');
$vehiculos = $extraerLista($servicioVehiculos->listar(), 'vehiculos');

$mapaVehiculos = array_reduce(
    $vehiculos,
    function (array $acc, array $v): array {
        $vid = (int) ($v['id'] ?? 0);
        if ($vid > 0) {
            $acc[$vid] = trim(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '') . ' (' . ($v['anio'] ?? '') . ')');
        }
        return $acc;
    },
    []
);

$busqueda = trim((string) ($_GET['q'] ?? ''));

$filas = array_map(function (array $c) use ($mapaVehiculos): array {
    $vid      = (int) ($c['vehiculo_id'] ?? 0);
    $cantidad = (int) ($c['cantidad'] ?? 0);
    $costo    = (float) ($c['costo_unitario'] ?? $c['precio_unitario'] ?? 0);
    $total    = isset($c['total']) ? (float) $c['total'] : round($cantidad * $costo, 2);

    return $c + [
        '_vehiculo' => $vid > 0 ? ($mapaVehiculos[$vid] ?? 'Vehículo #' . $vid) : 'Compra general',
        '_cantidad' => $cantidad,
        '_costo'    => $costo,
        '_total'    => $total,
    ];
}, $compras);

if ($busqueda !== '') {
    $needle = mb_strtolower($busqueda);
    $filas = array_values(array_filter(
        $filas,
        fn(array $c): bool =>
            str_contains(mb_strtolower((string) ($c['proveedor'] ?? '')), $needle) ||
            str_contains(mb_strtolower((string) ($c['_vehiculo'] ?? '')), $needle)
    ));
}

$totalInvertido = array_reduce(
    $filas,
    fn(float $acc, array $c): float => $acc + (float) $c['_total'],
    0.0
);

$mensaje = trim((string) ($_GET['msg'] ?? ''));
$error   = trim((string) ($_GET['err'] ?? ''));

$tituloPagina = 'Compras de Flota — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">
    <?php if ($mensaje !== ''): ?><div class="alert-ok"><?= e($mensaje) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

    <div class="card">
        <div class="header-row">
            <div>
                <h2 style="margin:0;">Compras</h2>
                <small style="color:#64748b;">
                    Registros: <?= count($filas) ?> | Total compras: $<?= e(number_format($totalInvertido, 2)) ?>
                </small>
            </div>
            <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <form method="GET" action="/cruds/compras/listar.php" style="display:flex; gap:0.4rem; margin:0;">
                    <input type="text" name="q" placeholder="Buscar proveedor o vehículo..." value="<?= e($busqueda) ?>">
                    <button type="submit" class="btn btn-sec">Buscar</button>
                    <?php if ($busqueda !== ''): ?>
                        <a href="/cruds/compras/listar.php" class="btn btn-sec">Limpiar</a>
                    <?php endif; ?>
                </form>
                <a href="/cruds/compras/crear.php" class="btn">+ Nueva Compra</a>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Fecha</th>
                    <th>Vehículo / Lote</th>
                    <th>Proveedor</th>
                    <th>Cantidad</th>
                    <th>Costo Unit.</th>
                    <th>Total</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($filas)): ?>
                    <tr><td colspan="8">No hay compras registradas.</td></tr>
                <?php else: foreach ($filas as $c): ?>
                    <?php $cid = (int) ($c['id'] ?? 0); ?>
                    <tr>
                        <td><?= e($cid) ?></td>
                        <td><?= e(substr((string) ($c['fecha'] ?? date('Y-m-d')), 0, 10)) ?></td>
                        <td><strong><?= e($c['_vehiculo']) ?></strong></td>
                        <td><?= e($c['proveedor'] ?? 'Proveedor General') ?></td>
                        <td><?= e($c['_cantidad']) ?></td>
                        <td>$<?= e(number_format($c['_costo'], 2)) ?></td>
                        <td><strong>$<?= e(number_format($c['_total'], 2)) ?></strong></td>
                        <td>
                            <form
                                method="POST"
                                action="/cruds/compras/eliminar.php"
                                style="margin:0;"
                                onsubmit="return confirm('¿Eliminar el registro de compra #<?= e($cid) ?>?');"
                            >
                                <input type="hidden" name="id" value="<?= e($cid) ?>">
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