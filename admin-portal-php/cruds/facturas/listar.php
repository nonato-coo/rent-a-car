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

$servicioFacturas = new Recursos('/facturas');
$facturasRaw      = $extraerLista($servicioFacturas->listar(), 'facturas');
$pagosRaw         = $extraerLista((new Recursos('/pagos'))->listar(), 'pagos');
$alquileresRaw    = $extraerLista((new Recursos('/alquileres'))->listar(), 'alquileres');
$comprasRaw       = $extraerLista((new Recursos('/compras'))->listar(), 'compras');
$clientesRaw      = $extraerLista((new Recursos('/clientes'))->listar(), 'clientes');
$vehiculosRaw     = $extraerLista((new Recursos('/vehiculos'))->listar(), 'vehiculos');

// Leer mantenimientos desde JSON local
$archivoMant = __DIR__ . '/../../data/mantenimientos.json';
$mantenimientosRaw = [];
if (is_file($archivoMant)) {
    $dec = json_decode((string) file_get_contents($archivoMant), true);
    if (is_array($dec)) {
        $mantenimientosRaw = $dec;
    }
}

$mapaClientes = array_reduce($clientesRaw, static function (array $acc, array $c): array {
    $cid = (int) ($c['id'] ?? 0);
    if ($cid > 0) {
        $acc[$cid] = trim((string) ($c['nombre'] ?? $c['nombre_completo'] ?? ('Cliente #' . $cid)));
    }
    return $acc;
}, []);

$mapaVehiculos = array_reduce($vehiculosRaw, static function (array $acc, array $v): array {
    $vid = (int) ($v['id'] ?? 0);
    if ($vid > 0) {
        $acc[$vid] = trim((string) (($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')));
    }
    return $acc;
}, []);

$mapaAlquileres = array_reduce($alquileresRaw, static function (array $acc, array $a): array {
    $aid = (int) ($a['id'] ?? 0);
    if ($aid > 0) {
        $acc[$aid] = $a;
    }
    return $acc;
}, []);

// Filtrar pagos activos (no anulados) y agrupar montos por alquiler_id
$pagosValidos = array_values(array_filter(
    $pagosRaw,
    static fn(array $p): bool => strtolower(trim((string) ($p['estado'] ?? 'completado'))) !== 'anulado'
));

$pagadoPorAlquiler = array_reduce($pagosValidos, static function (array $acc, array $p): array {
    $aid = (int) ($p['alquiler_id'] ?? 0);
    if ($aid > 0) {
        $acc[$aid] = ($acc[$aid] ?? 0.0) + (float) ($p['monto'] ?? 0);
    }
    return $acc;
}, []);

$alquileresCubiertosPorFactura = [];
$facturasVentas = [];

// 1. Procesar facturas existentes en /facturas y reflejar pagos asociados
foreach ($facturasRaw as $f) {
    $fid   = (int) ($f['id'] ?? 0);
    $cid   = (int) ($f['cliente_id'] ?? 0);
    $aid   = (int) ($f['alquiler_id'] ?? 0);
    $total = round((float) ($f['total'] ?? 0), 2);
    $estadoOriginal = strtolower(trim((string) ($f['estado'] ?? 'pendiente')));

    $pagadoAlq = $aid > 0 ? round((float) ($pagadoPorAlquiler[$aid] ?? 0.0), 2) : 0.0;
    $estadoReal = $estadoOriginal;

    if ($estadoOriginal !== 'anulada') {
        if ($pagadoAlq > 0 && ($total <= 0 || ($pagadoAlq + 0.01) >= $total)) {
            $estadoReal = 'pagada';
            if ($estadoOriginal === 'pendiente' && $fid > 0) {
                $servicioFacturas->actualizar($fid, ['estado' => 'pagada']);
            }
        }
    }

    if ($aid > 0 && $pagadoAlq > 0) {
        $alquileresCubiertosPorFactura[$aid] = true;
    }

    $detalle = trim((string) ($f['concepto'] ?? ''));
    if ($detalle === '' && !empty($f['detalles']) && is_array($f['detalles'])) {
        $detalle = implode(', ', array_filter(array_map(
            static fn(array $d): string => trim((string) ($d['descripcion'] ?? '')),
            $f['detalles']
        )));
    }
    if ($detalle === '' && $aid > 0 && isset($mapaAlquileres[$aid])) {
        $vid = (int) ($mapaAlquileres[$aid]['vehiculo_id'] ?? 0);
        $vehNom = $mapaVehiculos[$vid] ?? ('Vehículo #' . $vid);
        $detalle = 'Alquiler #' . $aid . ' — ' . $vehNom;
    }
    if ($detalle === '') {
        $detalle = 'Servicio de alquiler';
    }

    $numero = trim((string) ($f['numero'] ?? ''));
    if ($numero === '') {
        $numero = 'FAC-' . str_pad((string) $fid, 6, '0', STR_PAD_LEFT);
    }

    $clienteNombre = ($mapaClientes[$cid] ?? ('Cliente #' . $cid)) . ($cid > 0 ? ' (#' . $cid . ')' : '');

    $facturasVentas[] = [
        'id'           => $fid,
        '_numero'      => $numero,
        '_fecha'       => substr((string) ($f['fecha'] ?? $f['fecha_emision'] ?? ''), 0, 10),
        '_cliente'     => $clienteNombre,
        '_detalle'     => $detalle,
        '_total'       => $total,
        '_pagado'      => $pagadoAlq > 0 ? $pagadoAlq : ($estadoReal === 'pagada' ? $total : 0.0),
        '_estado'      => $estadoReal,
        '_alquiler_id' => $aid,
    ];
}

// 2. Reflejar en Facturas de Ventas cualquier pago registrado en /pagos que aún no tenga factura en /facturas
foreach ($pagosValidos as $p) {
    $pid   = (int) ($p['id'] ?? 0);
    $aid   = (int) ($p['alquiler_id'] ?? 0);
    $monto = round((float) ($p['monto'] ?? 0), 2);
    if ($monto <= 0) {
        continue;
    }

    if ($aid > 0 && !empty($alquileresCubiertosPorFactura[$aid])) {
        continue;
    }

    $alq = $mapaAlquileres[$aid] ?? [];
    $cid = (int) ($p['cliente_id'] ?? ($alq['cliente_id'] ?? 0));
    $vid = (int) ($alq['vehiculo_id'] ?? 0);
    $vehNom = $vid > 0 ? ($mapaVehiculos[$vid] ?? ('Vehículo #' . $vid)) : '';
    $metodo = trim((string) ($p['metodo'] ?? 'Pago'));

    $detallePago = $aid > 0
        ? ('Pago Alquiler #' . $aid . ($vehNom !== '' ? ' — ' . $vehNom : '') . ' (' . $metodo . ')')
        : ('Pago #' . $pid . ' (' . $metodo . ')');

    $clienteNombre = ($mapaClientes[$cid] ?? ('Cliente #' . $cid)) . ($cid > 0 ? ' (#' . $cid . ')' : '');

    $facturasVentas[] = [
        'id'           => 0,
        '_numero'      => 'FAC-P' . str_pad((string) ($pid > 0 ? $pid : (count($facturasVentas) + 1)), 5, '0', STR_PAD_LEFT),
        '_fecha'       => substr((string) ($p['fecha'] ?? date('Y-m-d')), 0, 10),
        '_cliente'     => $clienteNombre,
        '_detalle'     => $detallePago,
        '_total'       => $monto,
        '_pagado'      => $monto,
        '_estado'      => 'pagada',
        '_alquiler_id' => $aid,
    ];
}

// Normalizar Gastos (Compras + Mantenimientos)
$gastosCompras = array_map(static function (array $c) use ($mapaVehiculos): array {
    $id    = (int) ($c['id'] ?? 0);
    $vid   = (int) ($c['vehiculo_id'] ?? 0);
    $cant  = max(1, (int) ($c['cantidad'] ?? 1));
    $costo = (float) ($c['costo_unitario'] ?? $c['precio_unitario'] ?? 0);
    $total = round((float) ($c['total'] ?? ($cant * $costo)), 2);
    $veh   = $vid > 0 ? ($mapaVehiculos[$vid] ?? ('Vehículo #' . $vid)) : 'Flota';

    return [
        '_codigo'  => 'CMP-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT),
        '_tipo'    => 'compra',
        '_fecha'   => substr((string) ($c['fecha'] ?? date('Y-m-d')), 0, 10),
        '_detalle' => $veh . ' (' . $cant . ' unid.) — ' . trim((string) ($c['proveedor'] ?? 'Proveedor')),
        '_total'   => $total,
        '_estado'  => strtolower(trim((string) ($c['estado'] ?? 'completada'))),
    ];
}, $comprasRaw);

$gastosMantenimiento = array_map(static function (array $m) use ($mapaVehiculos): array {
    $id    = (int) ($m['id'] ?? 0);
    $vid   = (int) ($m['vehiculo_id'] ?? 0);
    $veh   = $vid > 0 ? ($mapaVehiculos[$vid] ?? ('Vehículo #' . $vid)) : 'Vehículo';
    $total = round((float) ($m['costo'] ?? 0), 2);

    return [
        '_codigo'  => 'MNT-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT),
        '_tipo'    => 'mantenimiento',
        '_fecha'   => substr((string) ($m['fecha'] ?? date('Y-m-d')), 0, 10),
        '_detalle' => $veh . ' — ' . trim((string) ($m['detalle'] ?? 'Mantenimiento')),
        '_total'   => $total,
        '_estado'  => 'completada',
    ];
}, $mantenimientosRaw);

$gastosTodos = array_merge($gastosCompras, $gastosMantenimiento);

// Filtros GET
$mostrar    = trim((string) ($_GET['mostrar'] ?? 'todos'));
$tipoGasto  = trim((string) ($_GET['tipo_gasto'] ?? ''));
$busqueda   = trim((string) ($_GET['q'] ?? ''));
$montoMin   = trim((string) ($_GET['monto_min'] ?? ''));

if ($busqueda !== '') {
    $needle = mb_strtolower($busqueda);
    $facturasVentas = array_values(array_filter(
        $facturasVentas,
        static fn(array $f): bool =>
            str_contains(mb_strtolower($f['_numero']), $needle) ||
            str_contains(mb_strtolower($f['_cliente']), $needle) ||
            str_contains(mb_strtolower($f['_detalle']), $needle)
    ));
    $gastosTodos = array_values(array_filter(
        $gastosTodos,
        static fn(array $g): bool =>
            str_contains(mb_strtolower($g['_codigo']), $needle) ||
            str_contains(mb_strtolower($g['_tipo']), $needle) ||
            str_contains(mb_strtolower($g['_detalle']), $needle)
    ));
}

if ($tipoGasto !== '') {
    $gastosTodos = array_values(array_filter(
        $gastosTodos,
        static fn(array $g): bool => $g['_tipo'] === $tipoGasto
    ));
}

if ($montoMin !== '' && is_numeric($montoMin)) {
    $min = (float) $montoMin;
    $facturasVentas = array_values(array_filter($facturasVentas, static fn(array $f): bool => $f['_total'] >= $min));
    $gastosTodos    = array_values(array_filter($gastosTodos, static fn(array $g): bool => $g['_total'] >= $min));
}

// Totales para tarjetas superiores
$totalVentas = array_reduce(
    array_filter($facturasVentas, static fn(array $f): bool => $f['_estado'] !== 'anulada'),
    static fn(float $acc, array $f): float => $acc + $f['_total'],
    0.0
);

$totalGastos = array_reduce(
    array_filter($gastosTodos, static fn(array $g): bool => $g['_estado'] !== 'anulada'),
    static fn(float $acc, array $g): float => $acc + $g['_total'],
    0.0
);

$mensaje = $_GET['msg'] ?? '';
$error   = $_GET['err'] ?? '';

$tituloPagina = 'Facturas y Gastos — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">
    <?php if ($mensaje !== ''): ?><div class="alert-ok"><?= e($mensaje) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

    <!-- Tarjetas de Resumen -->
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap:1rem; margin-bottom:1.25rem;">
        <div class="card" style="margin:0; border-left:4px solid #16a34a;">
            <small style="color:#64748b; font-weight:700; text-transform:uppercase;">Facturas de Ventas</small>
            <div style="font-size:1.75rem; font-weight:800; color:#16a34a; margin:0.25rem 0;">$<?= e(number_format($totalVentas, 2)) ?></div>
            <small style="color:#64748b;"><?= count($facturasVentas) ?> Facturas en total</small>
        </div>

        <div class="card" style="margin:0; border-left:4px solid #d97706;">
            <small style="color:#64748b; font-weight:700; text-transform:uppercase;">Facturas de Compras (Compras y Mantenimiento)</small>
            <div style="font-size:1.75rem; font-weight:800; color:#d97706; margin:0.25rem 0;">$<?= e(number_format($totalGastos, 2)) ?></div>
            <small style="color:#64748b;"><?= count($gastosTodos) ?> registros</small>
        </div>
    </div>

    <!-- Barra de Filtros -->
    <div class="card">
        <div class="header-row" style="margin-bottom:0.75rem;">
            <h2 style="margin:0;">Facturas y Gastos</h2>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <a href="/cruds/facturas/crear.php" class="btn">+ Nueva Factura Venta</a>
                <a href="/cruds/compras/crear.php" class="btn btn-warn">+ Registrar Compra</a>
                <a href="/cruds/mantenimientos/crear.php" class="btn btn-sec">+ Nuevo Mantenimiento</a>
            </div>
        </div>

        <form method="GET" action="/cruds/facturas/listar.php" style="display:flex; gap:0.5rem; flex-wrap:wrap; align-items:center; margin:0;">
            <select name="mostrar" style="width:auto; padding:0.45rem;">
                <option value="todos" <?= $mostrar === 'todos' ? 'selected' : '' ?>>Mostrar: Ventas y Gastos</option>
                <option value="ventas" <?= $mostrar === 'ventas' ? 'selected' : '' ?>>Solo Facturas de Ventas</option>
                <option value="gastos" <?= $mostrar === 'gastos' ? 'selected' : '' ?>>Solo Gastos (Compras/Mant.)</option>
            </select>
            <select name="tipo_gasto" style="width:auto; padding:0.45rem;">
                <option value="">Tipo de gasto: Todos</option>
                <option value="compra" <?= $tipoGasto === 'compra' ? 'selected' : '' ?>>Solo Compras</option>
                <option value="mantenimiento" <?= $tipoGasto === 'mantenimiento' ? 'selected' : '' ?>>Solo Mantenimiento</option>
            </select>
            <input type="text" name="q" placeholder="Código, tipo, vehículo o detalle..." value="<?= e($busqueda) ?>" style="width:220px; padding:0.45rem;">
            <input type="number" step="0.01" min="0" name="monto_min" placeholder="Monto mín. ($)" value="<?= e($montoMin) ?>" style="width:130px; padding:0.45rem;">
            <button type="submit" class="btn btn-sec">Filtrar</button>
            <?php if ($mostrar !== 'todos' || $tipoGasto !== '' || $busqueda !== '' || $montoMin !== ''): ?>
                <a href="/cruds/facturas/listar.php" class="btn btn-sec">Limpiar</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Tabla 1: Facturas de Ventas -->
    <?php if ($mostrar === 'todos' || $mostrar === 'ventas'): ?>
    <div class="card">
        <div class="header-row">
            <h3 style="margin:0; color:#16a34a;">Facturas de Ventas (<?= count($facturasVentas) ?>)</h3>
            <a href="/cruds/facturas/crear.php" class="btn">+ Nueva Factura Venta</a>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Número</th>
                    <th>Fecha</th>
                    <th>Cliente</th>
                    <th>Detalle</th>
                    <th>Total</th>
                    <th>Pagado</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($facturasVentas)): ?>
                    <tr><td colspan="8">No hay facturas de ventas registradas.</td></tr>
                <?php else: foreach ($facturasVentas as $f): ?>
                    <?php
                    $est = $f['_estado'];
                    $badgeBg = $est === 'pagada' ? '#dcfce7' : ($est === 'anulada' ? '#fee2e2' : '#fef3c7');
                    $badgeColor = $est === 'pagada' ? '#166534' : ($est === 'anulada' ? '#991b1b' : '#92400e');
                    ?>
                    <tr>
                        <td><strong><?= e($f['_numero']) ?></strong></td>
                        <td><?= e($f['_fecha']) ?></td>
                        <td><?= e($f['_cliente']) ?></td>
                        <td><?= e($f['_detalle']) ?></td>
                        <td><strong>$<?= e(number_format($f['_total'], 2)) ?></strong></td>
                        <td>$<?= e(number_format($f['_pagado'], 2)) ?></td>
                        <td>
                            <span style="background:<?= $badgeBg ?>; color:<?= $badgeColor ?>; padding:0.2rem 0.6rem; border-radius:999px; font-size:0.8rem; font-weight:600;">
                                <?= e(ucfirst($est)) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($est === 'pendiente' && (int) $f['id'] > 0): ?>
                                <a href="/cruds/facturas/editar.php?id=<?= e($f['id']) ?>" class="btn btn-warn">Editar</a>
                            <?php else: ?>
                                <span style="color:#94a3b8; font-size:0.85rem;">Cerrada</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Tabla 2: Gastos — Compras y Mantenimiento -->
    <?php if ($mostrar === 'todos' || $mostrar === 'gastos'): ?>
    <div class="card">
        <div class="header-row">
            <div>
                <h3 style="margin:0; color:#b45309;">Gastos — Compras y Mantenimiento (<?= count($gastosTodos) ?>)</h3>
                <small style="color:#64748b;">Total gastos activos: $<?= e(number_format($totalGastos, 2)) ?></small>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Tipo</th>
                    <th>Fecha</th>
                    <th>Detalle</th>
                    <th>Total</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($gastosTodos)): ?>
                    <tr><td colspan="6">No hay gastos registrados.</td></tr>
                <?php else: foreach ($gastosTodos as $g): ?>
                    <tr>
                        <td><strong><?= e($g['_codigo']) ?></strong></td>
                        <td><?= e(ucfirst($g['_tipo'])) ?></td>
                        <td><?= e($g['_fecha']) ?></td>
                        <td><?= e($g['_detalle']) ?></td>
                        <td><strong>$<?= e(number_format($g['_total'], 2)) ?></strong></td>
                        <td><?= e(ucfirst($g['_estado'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>