<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/ApiClient.php';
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_estado'])) {
    $idAlq       = (int) ($_POST['id'] ?? 0);
    $nuevoEstado = trim((string) ($_POST['nuevo_estado'] ?? ''));

    if ($idAlq > 0 && in_array($nuevoEstado, ['reservado', 'activo', 'devuelto', 'cancelado'], true)) {
        $resEstado = ApiClient::put('/alquileres/' . $idAlq . '/estado', ['estado' => $nuevoEstado]);
        if ($resEstado['ok']) {
            header('Location: /cruds/alquileres/listar.php?msg=' . urlencode("Alquiler #{$idAlq} actualizado a '" . ucfirst($nuevoEstado) . "'."));
            exit;
        }
        $err = extraerErrorApi($resEstado['data'], 'No se pudo cambiar el estado (' . ($resEstado['status'] ?? 0) . ').');
        header('Location: /cruds/alquileres/listar.php?err=' . urlencode($err));
        exit;
    }
}

$servicioAlquileres = new Recursos('/alquileres');
$servicioClientes   = new Recursos('/clientes');
$servicioVehiculos  = new Recursos('/vehiculos');

$alquileres = $extraerLista($servicioAlquileres->listar(), 'alquileres');
$clientes   = $extraerLista($servicioClientes->listar(), 'clientes');
$vehiculos  = $extraerLista($servicioVehiculos->listar(), 'vehiculos');

$archivoOrdenes = __DIR__ . '/../../data/mantenimientos.json';
$ordenesMantenimiento = is_file($archivoOrdenes)
    ? (json_decode((string) file_get_contents($archivoOrdenes), true) ?: [])
    : [];

$archivoPlacas = __DIR__ . '/../../data/placas_vehiculos.json';
$mapaPlacas = is_file($archivoPlacas)
    ? (json_decode((string) file_get_contents($archivoPlacas), true) ?: [])
    : [];

$mapaClientes = array_reduce(
    $clientes,
    function (array $acc, array $c): array {
        $cid = (int) ($c['id'] ?? 0);
        if ($cid > 0) {
            $acc[$cid] = trim((string) ($c['nombre'] ?? 'Cliente #' . $cid));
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
            $acc[$vid] = $v;
        }
        return $acc;
    },
    []
);

$placasBloqueadasTaller = [];
foreach ($ordenesMantenimiento as $m) {
    $vidM = (int) ($m['vehiculo_id'] ?? 0);
    if ($vidM <= 0) {
        continue;
    }
    $placasBloqueadasTaller[$vidM] ??= [];
    if (!empty($m['placas']) && is_array($m['placas'])) {
        foreach ($m['placas'] as $plM) {
            $plM = strtoupper(trim((string) $plM));
            if ($plM !== '') {
                $placasBloqueadasTaller[$vidM][] = $plM;
            }
        }
    }
}

$poolPlacasPorLote = [];
foreach ($mapaVehiculos as $vid => $v) {
    $placasLote = is_array($mapaPlacas[(string) $vid] ?? null) ? array_values($mapaPlacas[(string) $vid]) : [];
    if (empty($placasLote) && !empty($v['placa']) && !str_starts_with((string) $v['placa'], 'LOT-')) {
        $placasLote = [strtoupper(trim((string) $v['placa']))];
    }
    $enTaller = array_unique($placasBloqueadasTaller[$vid] ?? []);
    $poolPlacasPorLote[$vid] = array_values(array_filter(
        $placasLote,
        static fn(string $p): bool => !in_array($p, $enTaller, true)
    ));
}

$filas = array_map(function (array $a) use ($mapaClientes, $mapaVehiculos, &$poolPlacasPorLote): array {
    $cid      = (int) ($a['cliente_id'] ?? 0);
    $vid      = (int) ($a['vehiculo_id'] ?? 0);
    $cantidad = max(1, (int) ($a['cantidad'] ?? 1));
    $estado   = strtolower(trim((string) ($a['estado'] ?? 'reservado')));
    $vInfo    = $mapaVehiculos[$vid] ?? null;

    $nombreVehiculo = $vInfo
        ? trim(($vInfo['marca'] ?? '') . ' ' . ($vInfo['modelo'] ?? '') . ' (' . ($vInfo['anio'] ?? '') . ')')
        : ($a['vehiculo_nombre'] ?? ('Vehículo #' . $vid));

    $placasAsignadas = [];
    if (in_array($estado, ['reservado', 'activo'], true) && !empty($poolPlacasPorLote[$vid])) {
        $placasAsignadas = array_splice($poolPlacasPorLote[$vid], 0, $cantidad);
    }

    $total = (float) ($a['total'] ?? 0);
    if ($total <= 0 && $vInfo) {
        $precioDia = (float) ($vInfo['precio_por_dia'] ?? 0);
        try {
            $d1   = new DateTimeImmutable(substr((string) ($a['fecha_inicio'] ?? ''), 0, 10));
            $d2   = new DateTimeImmutable(substr((string) ($a['fecha_fin'] ?? ''), 0, 10));
            $dias = max(1, (int) $d1->diff($d2)->days);
            $total = round($dias * $precioDia * $cantidad, 2);
        } catch (Throwable $e) {
            $total = 0.0;
        }
    }

    return $a + [
        '_cliente'  => $a['cliente_nombre'] ?? ($mapaClientes[$cid] ?? 'Cliente #' . $cid),
        '_vehiculo' => $nombreVehiculo,
        '_placas'   => $placasAsignadas,
        '_cantidad' => $cantidad,
        '_estado'   => $estado,
        '_total'    => $total,
    ];
}, $alquileres);

$busqueda     = trim((string) ($_GET['q'] ?? ''));
$filtroEstado = trim((string) ($_GET['estado'] ?? ''));

if ($filtroEstado !== '') {
    $filas = array_values(array_filter(
        $filas,
        fn(array $a): bool => $a['_estado'] === $filtroEstado
    ));
}

if ($busqueda !== '') {
    $needle = mb_strtolower($busqueda);
    $filas = array_values(array_filter(
        $filas,
        fn(array $a): bool =>
            str_contains(mb_strtolower((string) $a['_cliente']), $needle) ||
            str_contains(mb_strtolower((string) $a['_vehiculo']), $needle) ||
            str_contains(mb_strtolower(implode(', ', $a['_placas'])), $needle) ||
            str_contains((string) ($a['id'] ?? ''), $needle)
    ));
}

$activosCount = count(array_filter(
    $filas,
    fn(array $a): bool => in_array($a['_estado'], ['reservado', 'activo'], true)
));

$mensaje = trim((string) ($_GET['msg'] ?? ''));
$error   = trim((string) ($_GET['err'] ?? ''));

$tituloPagina = 'Alquileres — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">
    <?php if ($mensaje !== ''): ?><div class="alert-ok"><?= e($mensaje) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

    <div class="card">
        <div class="header-row">
            <div>
                <h2 style="margin:0;">Gestión de Alquileres y Devoluciones</h2>
                <small style="color:#64748b;">
                    Total: <?= count($filas) ?> | En curso : <?= $activosCount ?>
                </small>
            </div>
            <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <form method="GET" action="/cruds/alquileres/listar.php" style="display:flex; gap:0.4rem; margin:0; flex-wrap:wrap;">
                    <input type="text" name="q" placeholder="Buscar cliente, vehículo, placa o ID..." value="<?= e($busqueda) ?>">
                    <select name="estado" style="width:auto;">
                        <option value="">Todos los estados</option>
                        <option value="reservado" <?= $filtroEstado === 'reservado' ? 'selected' : '' ?>>Reservado</option>
                        <option value="activo" <?= $filtroEstado === 'activo' ? 'selected' : '' ?>>Activo</option>
                        <option value="devuelto" <?= $filtroEstado === 'devuelto' ? 'selected' : '' ?>>Devuelto</option>
                        <option value="cancelado" <?= $filtroEstado === 'cancelado' ? 'selected' : '' ?>>Cancelado</option>
                    </select>
                    <button type="submit" class="btn btn-sec">Filtrar</button>
                    <?php if ($busqueda !== '' || $filtroEstado !== ''): ?>
                        <a href="/cruds/alquileres/listar.php" class="btn btn-sec">Limpiar</a>
                    <?php endif; ?>
                </form>
                <a href="/cruds/alquileres/crear.php" class="btn">+ Nuevo Alquiler</a>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Cliente</th>
                    <th>Vehículo / Lote</th>
                    <th>Cant.</th>
                    <th>Placa(s) Alquilada(s)</th>
                    <th>Fechas</th>
                    <th>Total</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($filas)): ?>
                    <tr><td colspan="9">No hay alquileres registrados.</td></tr>
                <?php else: foreach ($filas as $a): ?>
                    <?php
                    $aid = (int) ($a['id'] ?? 0);
                    $est = $a['_estado'];
                    $colorEstado = match ($est) {
                        'activo'    => '#15803d',
                        'reservado' => '#1d4ed8',
                        'devuelto'  => '#475569',
                        'cancelado' => '#b91c1c',
                        default     => '#0f172a',
                    };
                    ?>
                    <tr>
                        <td><?= e($aid) ?></td>
                        <td><strong><?= e($a['_cliente']) ?></strong></td>
                        <td><?= e($a['_vehiculo']) ?></td>
                        <td><?= e($a['_cantidad']) ?></td>
                        <td>
                            <?php if (!empty($a['_placas'])): ?>
                                <strong><?= e(implode(', ', $a['_placas'])) ?></strong>
                            <?php else: ?>
                                <span style="color:#64748b;"><?= in_array($est, ['devuelto', 'cancelado'], true) ? 'Liberada(s)' : 'Sin placa' ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <small>
                                <?= e(substr((string) ($a['fecha_inicio'] ?? ''), 0, 10)) ?>
                                &rarr;
                                <?= e(substr((string) ($a['fecha_fin'] ?? ''), 0, 10)) ?>
                            </small>
                        </td>
                        <td><strong>$<?= e(number_format($a['_total'], 2)) ?></strong></td>
                        <td><strong style="color:<?= $colorEstado ?>;"><?= e(ucfirst($est)) ?></strong></td>
                        <td style="display:flex; gap:0.35rem; flex-wrap:wrap;">
                            <?php if ($est === 'reservado'): ?>
                                <form method="POST" action="/cruds/alquileres/listar.php" style="margin:0;">
                                    <input type="hidden" name="accion_estado" value="1">
                                    <input type="hidden" name="id" value="<?= e($aid) ?>">
                                    <input type="hidden" name="nuevo_estado" value="activo">
                                    <button type="submit" class="btn btn-sm">Activar</button>
                                </form>
                            <?php endif; ?>

                            <?php if (in_array($est, ['reservado', 'activo'], true)): ?>
                                <form method="POST" action="/cruds/alquileres/listar.php" style="margin:0;">
                                    <input type="hidden" name="accion_estado" value="1">
                                    <input type="hidden" name="id" value="<?= e($aid) ?>">
                                    <input type="hidden" name="nuevo_estado" value="devuelto">
                                    <button type="submit" class="btn btn-sec btn-sm">Devolver</button>
                                </form>
                                <form method="POST" action="/cruds/alquileres/listar.php" style="margin:0;" onsubmit="return confirm('¿Cancelar el alquiler #<?= e($aid) ?>?');">
                                    <input type="hidden" name="accion_estado" value="1">
                                    <input type="hidden" name="id" value="<?= e($aid) ?>">
                                    <input type="hidden" name="nuevo_estado" value="cancelado">
                                    <button type="submit" class="btn btn-danger btn-sm">Cancelar</button>
                                </form>
                            <?php endif; ?>

                            <a href="/cruds/alquileres/editar.php?id=<?= e($aid) ?>" class="btn btn-warn btn-sm">Editar</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>