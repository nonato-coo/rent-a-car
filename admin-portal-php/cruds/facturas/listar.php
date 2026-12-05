<?php
declare(strict_types=1);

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

$servicioVentas = new Recursos('/facturas');
$servicioCompras = new Recursos('/compras');

$facturasRaw = $extraerLista($servicioVentas->listar(), 'facturas');
$comprasRaw = $extraerLista($servicioCompras->listar(), 'compras');
$clientes = $extraerLista((new Recursos('/clientes'))->listar(), 'clientes');
$vehiculos = $extraerLista((new Recursos('/vehiculos'))->listar(), 'vehiculos');

$mapaClientes = array_reduce(
    $clientes,
    function (array $acc, array $c): array {
        $cid = (int) ($c['id'] ?? 0);

        if ($cid > 0) {
            $nombre = trim((string) ($c['nombre'] ?? $c['nombre_completo'] ?? ''));
            $acc[$cid] = $nombre !== ''
                ? ($nombre . ' (#' . $cid . ')')
                : ('Cliente #' . $cid);
        }

        return $acc;
    },
    []
);

$mapaVehiculos = array_reduce(
    $vehiculos,
    function (array $acc, array $v): array {
        $vid = (int) ($v['id'] ?? 0);

        if ($vid > 0) {
            $acc[$vid] = trim(
                (string) (($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '') . ' (' . ($v['anio'] ?? '') . ')')
            );
        }

        return $acc;
    },
    []
);

// Normalizar facturas de ventas.
$facturasVentas = $servicioVentas->transformar(
    $facturasRaw,
    function (array $f) use ($mapaClientes, $servicioVentas): array {
        $fid = (int) ($f['id'] ?? 0);

        if ($fid > 0) {
            $real = $servicioVentas->obtenerPorId($fid);

            if (is_array($real) && isset($real['estado'])) {
                $f = array_merge($f, $real);
            }
        }

        $cid = (int) ($f['cliente_id'] ?? 0);
        $clienteNombre = trim((string) ($f['cliente'] ?? $f['cliente_nombre'] ?? ''));

        if ($clienteNombre === '' || ctype_digit($clienteNombre)) {
            $clienteNombre = $mapaClientes[$cid] ?? ($cid > 0 ? 'Cliente #' . $cid : '—');
        }

        $detalles = is_array($f['detalles'] ?? null) ? $f['detalles'] : [];
        $detalleTexto = trim((string) ($f['concepto'] ?? ''));

        if ($detalleTexto === '' && !empty($detalles)) {
            $detalleTexto = implode(', ', array_filter(array_map(
                fn(array $d): string =>
                    trim((string) ($d['descripcion'] ?? $d['concepto'] ?? '')),
                $detalles
            )));
        }

        if ($detalleTexto === '') {
            $detalleTexto = count($detalles) > 0
                ? (count($detalles) . ' ítem(s)')
                : 'Servicio de alquiler';
        }

        $total = (float) ($f['total'] ?? 0);
        $impuesto = (float) ($f['impuesto'] ?? 0);
        $subtotal = isset($f['subtotal'])
            ? (float) $f['subtotal']
            : round($total - $impuesto, 2);

        return $f + [
            '_numero' => (string) ($f['numero'] ?? ('FAC-V-' . str_pad((string) $fid, 4, '0', STR_PAD_LEFT))),
            '_fecha' => substr((string) ($f['fecha'] ?? $f['fecha_emision'] ?? ''), 0, 10),
            '_cliente' => $clienteNombre,
            '_detalle' => $detalleTexto,
            '_subtotal' => $subtotal,
            '_impuesto' => $impuesto,
            '_total' => $total,
            '_estado' => strtolower(trim((string) ($f['estado'] ?? 'pendiente'))),
        ];
    }
);

// Normalizar compras como gastos.
$gastosCompras = array_values(array_map(
    function (array $c) use ($mapaVehiculos): array {
        $cid = (int) ($c['id'] ?? 0);
        $vid = (int) ($c['vehiculo_id'] ?? 0);
        $cantidad = max(1, (int) ($c['cantidad'] ?? 1));
        $costoUnit = (float) ($c['costo_unitario'] ?? $c['precio_unitario'] ?? 0);

        $total = isset($c['total']) && is_numeric($c['total'])
            ? (float) $c['total']
            : round($cantidad * $costoUnit, 2);

        $vehiculoNom = $mapaVehiculos[$vid] ?? ($vid > 0 ? 'Vehículo #' . $vid : 'Flota');
        $concepto = trim((string) ($c['concepto'] ?? ''));
        $proveedor = trim((string) ($c['proveedor'] ?? 'Proveedor General'));

        $detalle = $concepto !== ''
            ? ($concepto . ' — ' . $vehiculoNom)
            : ('Compra de ' . $cantidad . ' und. ' . $vehiculoNom);

        return [
            'id' => $cid,
            '_tipo_gasto' => 'compra',
            '_tipo_label' => 'Compra',
            '_numero' => (string) ($c['numero_factura'] ?? ('CMP-' . str_pad((string) $cid, 4, '0', STR_PAD_LEFT))),
            '_fecha' => substr((string) ($c['fecha'] ?? ''), 0, 10),
            '_origen' => $proveedor,
            '_vehiculo' => $vehiculoNom,
            '_detalle' => $detalle,
            '_total' => $total,
            '_estado' => strtolower(trim((string) ($c['estado'] ?? 'completada'))),
            '_enlace' => '/cruds/compras/listar.php',
            '_btn_texto' => 'Ver Compras',
        ];
    },
    array_filter($comprasRaw, fn($item): bool => is_array($item))
));

$gastosUnificados = $gastosCompras;

// Filtros.
$vista = trim((string) ($_GET['vista'] ?? 'todos'));
$busqueda = trim((string) ($_GET['q'] ?? ''));
$montoMinRaw = trim((string) ($_GET['monto_min'] ?? ''));

$montoMin = '';
$avisoFiltro = '';

if ($montoMinRaw !== '') {
    if (!is_numeric($montoMinRaw) || (float) $montoMinRaw < 0) {
        $avisoFiltro = 'El monto mínimo no puede ser negativo.';
    } else {
        $montoMin = (string) (float) $montoMinRaw;
    }
}

if ($busqueda !== '') {
    $needle = mb_strtolower($busqueda);

    $facturasVentas = $servicioVentas->filtrar(
        $facturasVentas,
        fn(array $f): bool =>
            str_contains(mb_strtolower((string) $f['_numero']), $needle) ||
            str_contains(mb_strtolower((string) $f['_cliente']), $needle) ||
            str_contains(mb_strtolower((string) $f['_detalle']), $needle)
    );

    $gastosUnificados = array_values(array_filter(
        $gastosUnificados,
        fn(array $g): bool =>
            str_contains(mb_strtolower((string) $g['_numero']), $needle) ||
            str_contains(mb_strtolower((string) $g['_tipo_label']), $needle) ||
            str_contains(mb_strtolower((string) $g['_origen']), $needle) ||
            str_contains(mb_strtolower((string) $g['_vehiculo']), $needle) ||
            str_contains(mb_strtolower((string) $g['_detalle']), $needle)
    ));
}

if ($avisoFiltro === '' && $montoMin !== '') {
    $minVal = (float) $montoMin;

    $facturasVentas = $servicioVentas->filtrar(
        $facturasVentas,
        fn(array $f): bool => ((float) $f['_total']) >= $minVal
    );

    $gastosUnificados = array_values(array_filter(
        $gastosUnificados,
        fn(array $g): bool => ((float) $g['_total']) >= $minVal
    ));
}

$ventasActivas = $servicioVentas->filtrar(
    $facturasVentas,
    fn(array $f): bool => $f['_estado'] !== 'anulada'
);

$gastosActivos = array_values(array_filter(
    $gastosUnificados,
    fn(array $g): bool => $g['_estado'] !== 'anulada'
));

$totalVentas = (float) $servicioVentas->sumarCampo($ventasActivas, '_total');

$totalGastos = array_reduce(
    $gastosActivos,
    fn(float $acc, array $g): float => $acc + (float) $g['_total'],
    0.0
);

$mostrarVentas = in_array($vista, ['todos', 'ventas'], true);
$mostrarGastos = in_array($vista, ['todos', 'gastos'], true);

$hayFiltros = $vista !== 'todos' ||
    $busqueda !== '' ||
    $montoMinRaw !== '';

$mensaje = $_GET['msg'] ?? '';
$error = $_GET['err'] ?? '';

$tituloPagina = 'Facturas y Gastos — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">
    <?php if ($mensaje !== ''): ?><div class="alert-ok"><?= e($mensaje) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>
    <?php if ($avisoFiltro !== ''): ?><div class="alert-err"><?= e($avisoFiltro) ?></div><?php endif; ?>

    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap:1rem; margin-bottom:1.25rem;">
        <div class="card" style="border-left: 4px solid #16a34a;">
            <small style="color:#64748b; font-weight:bold;">FACTURAS DE VENTAS</small>
            <h2 style="margin:0.35rem 0; color:#15803d;">$<?= e(number_format($totalVentas, 2)) ?></h2>
            <small style="color:#475569;"><?= count($facturasVentas) ?> facturas en total</small>
        </div>

        <div class="card" style="border-left: 4px solid #d97706;">
            <small style="color:#64748b; font-weight:bold;">GASTOS EN COMPRAS</small>
            <h2 style="margin:0.35rem 0; color:#b45309;">$<?= e(number_format($totalGastos, 2)) ?></h2>
            <small style="color:#475569;"><?= count($gastosUnificados) ?> registros</small>
        </div>
    </div>

    <div class="card" style="margin-bottom:1.25rem;">
        <div class="header-row" style="margin-bottom:0.8rem;">
            <div>
                <h2 style="margin:0;">Facturas y Gastos</h2>
            </div>

            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <a href="/cruds/facturas/crear.php" class="btn">+ Nueva Factura Venta</a>
                <a href="/cruds/compras/crear.php" class="btn btn-warn">+ Registrar Compra</a>
            </div>
        </div>

        <form method="GET" action="/cruds/facturas/listar.php" style="display:flex; gap:0.5rem; margin:0; flex-wrap:wrap; align-items:center;">
            <select name="vista" style="width:auto; padding:0.45rem;">
                <option value="todos" <?= $vista === 'todos' ? 'selected' : '' ?>>Mostrar: Ventas y Gastos</option>
                <option value="ventas" <?= $vista === 'ventas' ? 'selected' : '' ?>>Solo Facturas de Ventas</option>
                <option value="gastos" <?= $vista === 'gastos' ? 'selected' : '' ?>>Solo Gastos</option>
            </select>

            <input type="text" name="q" placeholder="Código, tipo, vehículo o detalle..." value="<?= e($busqueda) ?>" style="width:230px; padding:0.45rem;">

            <input type="number" step="0.01" min="0" name="monto_min" placeholder="Monto mín. ($)" value="<?= e($montoMinRaw) ?>" style="width:130px; padding:0.45rem;">

            <button type="submit" class="btn btn-sec">Filtrar</button>

            <?php if ($hayFiltros): ?>
                <a href="/cruds/facturas/listar.php" class="btn btn-sec">Limpiar</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($mostrarVentas): ?>
        <div class="card" style="margin-bottom:1.5rem;">
            <div class="header-row">
                <h3 style="margin:0; color:#15803d;">Facturas de Ventas (<?= count($facturasVentas) ?>)</h3>
                <a href="/cruds/facturas/crear.php" class="btn btn-sm">+ Nueva Factura Venta</a>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Número</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Detalle</th>
                        <th>Total</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($facturasVentas)): ?>
                        <tr><td colspan="7">No hay facturas de venta para mostrar.</td></tr>
                    <?php else: foreach ($facturasVentas as $f): ?>
                        <?php $estado = $f['_estado']; ?>

                        <tr>
                            <td><strong><?= e($f['_numero']) ?></strong></td>
                            <td><?= e($f['_fecha']) ?></td>
                            <td><?= e($f['_cliente']) ?></td>
                            <td><?= e($f['_detalle']) ?></td>
                            <td><strong>$<?= e(number_format((float) $f['_total'], 2)) ?></strong></td>
                            <td>
                                <span class="badge <?= $estado === 'pagada' ? 'badge-ok' : ($estado === 'anulada' ? 'badge-err' : 'badge-warn') ?>">
                                    <?= e(ucfirst($estado)) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($estado === 'pendiente'): ?>
                                    <a href="/cruds/facturas/editar.php?id=<?= e($f['id'] ?? '') ?>" class="btn btn-warn btn-sm">Editar</a>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($mostrarGastos): ?>
        <div class="card">
            <div class="header-row">
                <div>
                    <h3 style="margin:0; color:#b45309;">Gastos — Compras (<?= count($gastosUnificados) ?>)</h3>
                    <small style="color:#64748b;">
                        Total gastos activos: $<?= e(number_format($totalGastos, 2)) ?>
                    </small>
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Tipo</th>
                        <th>Fecha</th>
                        <th>Origen / Proveedor</th>
                        <th>Vehículo</th>
                        <th>Detalle</th>
                        <th>Monto</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (empty($gastosUnificados)): ?>
                        <tr><td colspan="8">No hay compras registradas.</td></tr>
                    <?php else: foreach ($gastosUnificados as $g): ?>
                        <tr>
                            <td><strong><?= e($g['_numero']) ?></strong></td>
                            <td><span class="badge badge-warn">Compra</span></td>
                            <td><?= e($g['_fecha']) ?></td>
                            <td><?= e($g['_origen']) ?></td>
                            <td><?= e($g['_vehiculo']) ?></td>
                            <td><?= e($g['_detalle']) ?></td>
                            <td><strong>$<?= e(number_format((float) $g['_total'], 2)) ?></strong></td>
                            <td>
                                <a href="<?= e($g['_enlace']) ?>" class="btn btn-sec btn-sm">
                                    <?= e($g['_btn_texto']) ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>