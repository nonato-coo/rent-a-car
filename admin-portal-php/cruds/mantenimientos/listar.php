<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$servicioVehiculos = new Recursos('/vehiculos');
$vehiculos = $servicioVehiculos->listar();

$mapaVehiculos = [];
foreach ($vehiculos as $v) {
    $vid = (int) ($v['id'] ?? 0);
    if ($vid > 0) {
        $mapaVehiculos[$vid] = trim(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? ''));
    }
}

$archivoOrdenes = __DIR__ . '/../../data/mantenimientos.json';
$ordenes = [];
if (is_file($archivoOrdenes)) {
    $decoded = json_decode((string) file_get_contents($archivoOrdenes), true);
    if (is_array($decoded)) {
        $ordenes = $decoded;
    }
}

$busqueda = trim($_GET['q'] ?? '');
$stockMaxRaw = trim($_GET['stock_max'] ?? '');
$stockMax = '';
$avisoFiltro = '';

if ($stockMaxRaw !== '') {
    if (!ctype_digit($stockMaxRaw)) {
        $avisoFiltro = 'El stock máximo debe ser un número entero mayor o igual a 0 (no se permiten números negativos).';
    } else {
        $stockMax = (string) (int) $stockMaxRaw;
    }
}

if ($busqueda !== '') {
    $needle = mb_strtolower($busqueda);
    $vehiculos = $servicioVehiculos->filtrar(
        $vehiculos,
        fn(array $v): bool =>
            str_contains(mb_strtolower((string) ($v['marca'] ?? '')), $needle) ||
            str_contains(mb_strtolower((string) ($v['modelo'] ?? '')), $needle)
    );
}

if ($avisoFiltro === '' && $stockMax !== '') {
    $maxStockVal = (int) $stockMax;
    $vehiculos = $servicioVehiculos->filtrar(
        $vehiculos,
        fn(array $v): bool => (int) ($v['stock_total'] ?? 0) <= $maxStockVal
    );
}

$flotaFormateada = $servicioVehiculos->transformar($vehiculos, function (array $v) use ($ordenes): array {
    $vid = (int) ($v['id'] ?? 0);
    $ordenesVehiculo = array_filter(
        $ordenes,
        fn(array $o): bool => (int) ($o['vehiculo_id'] ?? 0) === $vid
    );
    $v['ordenes_registradas'] = count($ordenesVehiculo);
    $v['estado_mantenimiento'] = count($ordenesVehiculo) > 0 ? 'Con mantenimiento' : 'Sin órdenes';
    return $v;
});

$mensaje = $_GET['msg'] ?? '';
$error   = $_GET['err'] ?? '';

$tituloPagina = 'Mantenimientos — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">
    <?php if ($mensaje !== ''): ?><div class="alert-ok"><?= e($mensaje) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>
    <?php if ($avisoFiltro !== ''): ?><div class="alert-err"><?= e($avisoFiltro) ?></div><?php endif; ?>

    <div class="card" style="margin-bottom: 1.5rem;">
        <div class="header-row">
            <div>
                <h2 style="margin:0;">Gestión de Mantenimientos</h2>
            </div>
            <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <form method="GET" action="/cruds/mantenimientos/listar.php" style="display:flex; gap:0.4rem; margin:0; flex-wrap:wrap;">
                    <input type="text" name="q" placeholder="Marca o modelo..." value="<?= e($busqueda) ?>" style="padding:0.45rem; border:1px solid #cbd5e1; border-radius:4px;">
                    <input type="number" min="0" name="stock_max" placeholder="Stock máx..." value="<?= e($stockMax) ?>" style="width:125px; padding:0.45rem; border:1px solid #cbd5e1; border-radius:4px;">
                    <button type="submit" class="btn btn-sec">Filtrar</button>
                </form>
                <a href="/cruds/mantenimientos/crear.php" class="btn">+ Nuevo Mantenimiento</a>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Vehículo</th>
                    <th>Año</th>
                    <th>Stock</th>
                    <th>Órdenes</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($flotaFormateada)): ?>
                    <tr><td colspan="6">No hay vehículos registrados o coincidentes.</td></tr>
                <?php else: foreach ($flotaFormateada as $v): ?>
                    <tr>
                        <td><?= e($v['id'] ?? '') ?></td>
                        <td><?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?></td>
                        <td><?= e($v['anio'] ?? '') ?></td>
                        <td><?= e($v['stock_total'] ?? 0) ?></td>
                        <td><?= e($v['ordenes_registradas']) ?></td>
                        <td><?= e($v['estado_mantenimiento']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h3 style="margin-top:0;">Órdenes de Mantenimiento Registradas (<?= count($ordenes) ?>)</h3>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Vehículo</th>
                    <th>Alcance / Placa</th>
                    <th>Fecha</th>
                    <th>Detalle</th>
                    <th>Costo</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($ordenes)): ?>
                    <tr><td colspan="7">No hay órdenes de mantenimiento registradas todavía.</td></tr>
                <?php else: foreach ($ordenes as $o): ?>
                    <?php
                        $vid = (int) ($o['vehiculo_id'] ?? 0);
                        $alcance = (string) ($o['alcance'] ?? 'lote');
                        $placa = trim((string) ($o['placa'] ?? ''));
                        $placasLista = is_array($o['placas'] ?? null) ? $o['placas'] : [];
                        if ($alcance === 'placa' && $placa !== '') {
                            $etiqueta = 'Placa: ' . $placa;
                        } else {
                            $etiqueta = 'Lote completo' . (!empty($placasLista) ? ' (' . implode(', ', $placasLista) . ')' : '');
                        }
                    ?>
                    <tr>
                        <td><?= e($o['id'] ?? '') ?></td>
                        <td><strong><?= e($mapaVehiculos[$vid] ?? ('Vehículo #' . $vid)) ?></strong></td>
                        <td><?= e($etiqueta) ?></td>
                        <td><?= e($o['fecha'] ?? '') ?></td>
                        <td><?= e($o['detalle'] ?? '') ?></td>
                        <td><strong>$<?= e(number_format(max(0.0, (float) ($o['costo'] ?? 0)), 2)) ?></strong></td>
                        <td style="display:flex; gap:0.4rem;">
                            <a href="/cruds/mantenimientos/editar.php?id=<?= e($o['id'] ?? 0) ?>" class="btn btn-warn btn-sm">Editar</a>
                            <form method="POST" action="/cruds/mantenimientos/eliminar.php" style="margin:0;">
                                <input type="hidden" name="id" value="<?= e($o['id'] ?? 0) ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Eliminar / Liberar</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>