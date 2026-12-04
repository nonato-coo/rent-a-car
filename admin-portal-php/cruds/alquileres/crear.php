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

$recursosClientes   = new Recursos('/clientes');
$recursosVehiculos  = new Recursos('/vehiculos');
$recursosAlquileres = new Recursos('/alquileres');

$clientes   = $extraerLista($recursosClientes->listar(), 'clientes');
$vehiculos  = $extraerLista($recursosVehiculos->listar(), 'vehiculos');
$alquileres = $extraerLista($recursosAlquileres->listar(), 'alquileres');

$archivoOrdenes = __DIR__ . '/../../data/mantenimientos.json';
$ordenesMantenimiento = is_file($archivoOrdenes)
    ? (json_decode((string) file_get_contents($archivoOrdenes), true) ?: [])
    : [];

$archivoPlacas = __DIR__ . '/../../data/placas_vehiculos.json';
$mapaPlacas = is_file($archivoPlacas)
    ? (json_decode((string) file_get_contents($archivoPlacas), true) ?: [])
    : [];

// Calcular disponibilidad real restando alquileres activos/reservados y mantenimientos
$vehiculosConStockReal = array_map(function (array $v) use ($alquileres, $ordenesMantenimiento, $mapaPlacas): array {
    $vid        = (int) ($v['id'] ?? 0);
    $stockTotal = max(0, (int) ($v['stock_total'] ?? 0));
    $habilitado = !empty($v['habilitado']);

    $enAlquiler = 0;
    foreach ($alquileres as $a) {
        if ((int) ($a['vehiculo_id'] ?? 0) !== $vid) {
            continue;
        }
        $estado = strtolower(trim((string) ($a['estado'] ?? '')));
        if (in_array($estado, ['reservado', 'activo'], true)) {
            $enAlquiler += max(1, (int) ($a['cantidad'] ?? 1));
        }
    }

    $enMantenimiento = 0;
    $placasEnTaller  = [];
    foreach ($ordenesMantenimiento as $m) {
        if ((int) ($m['vehiculo_id'] ?? 0) !== $vid) {
            continue;
        }
        $enMantenimiento += max(1, (int) ($m['cantidad'] ?? 1));
        if (!empty($m['placas']) && is_array($m['placas'])) {
            foreach ($m['placas'] as $plM) {
                $plM = strtoupper(trim((string) $plM));
                if ($plM !== '') {
                    $placasEnTaller[] = $plM;
                }
            }
        }
    }

    $ocupadas  = min($stockTotal, $enAlquiler + $enMantenimiento);
    $stockDisp = $habilitado ? max(0, $stockTotal - $ocupadas) : 0;

    $placas = is_array($mapaPlacas[(string) $vid] ?? null) ? array_values($mapaPlacas[(string) $vid]) : [];
    $placasLibres = array_values(array_filter(
        $placas,
        static fn(string $p): bool => !in_array($p, $placasEnTaller, true)
    ));
    $placasLibres = array_slice($placasLibres, 0, $stockDisp);

    return $v + [
        '_stock_real'    => $stockDisp,
        '_placas_libres' => $placasLibres,
    ];
}, $vehiculos);

$vehiculosDisponibles = array_values(array_filter(
    $vehiculosConStockReal,
    fn(array $v): bool => !empty($v['habilitado']) && (int) ($v['_stock_real'] ?? 0) > 0
));

$error = '';
$datos = [
    'cliente_busqueda' => '',
    'cliente_id'       => '',
    'vehiculo_id'      => '',
    'cantidad'         => '1',
    'fecha_inicio'     => date('Y-m-d'),
    'fecha_fin'        => date('Y-m-d', strtotime('+1 day')),
    'metodo_pago'      => 'efectivo',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clienteBusqueda = trim((string) ($_POST['cliente_busqueda'] ?? ''));
    $vehiculoId      = (int) ($_POST['vehiculo_id'] ?? 0);
    $cantidadRaw     = trim((string) ($_POST['cantidad'] ?? '1'));
    $fechaInicio     = trim((string) ($_POST['fecha_inicio'] ?? ''));
    $fechaFin        = trim((string) ($_POST['fecha_fin'] ?? ''));
    $metodoPago      = trim((string) ($_POST['metodo_pago'] ?? 'efectivo'));

    $cantidad = filter_var($cantidadRaw, FILTER_VALIDATE_INT);
    if ($cantidad === false || $cantidad <= 0) {
        $error = 'La cantidad de autos a rentar debe ser mayor que 0.';
        $cantidad = 1;
    }

    $clienteResueltoId = 0;
    if ($error === '') {
        if ($clienteBusqueda === '') {
            $error = 'Debes escribir el nombre, correo o ID del cliente.';
        } elseif (ctype_digit($clienteBusqueda)) {
            $idCandidato = (int) $clienteBusqueda;
            $porId = array_values(array_filter(
                $clientes,
                fn(array $c): bool => (int) ($c['id'] ?? 0) === $idCandidato
            ));
            if (count($porId) === 1) {
                $clienteResueltoId = (int) ($porId[0]['id'] ?? 0);
            } else {
                $error = 'No se encontró un cliente con el ID ' . $idCandidato . '.';
            }
        } else {
            $needle = mb_strtolower($clienteBusqueda);
            $exactosEmail = array_values(array_filter(
                $clientes,
                fn(array $c): bool => mb_strtolower(trim((string) ($c['email'] ?? ''))) === $needle
            ));

            if (count($exactosEmail) === 1) {
                $clienteResueltoId = (int) ($exactosEmail[0]['id'] ?? 0);
            } else {
                $coincidencias = array_values(array_filter(
                    $clientes,
                    fn(array $c): bool =>
                        str_contains(mb_strtolower((string) ($c['nombre'] ?? '')), $needle) ||
                        str_contains(mb_strtolower((string) ($c['email'] ?? '')), $needle)
                ));

                if (count($coincidencias) === 1) {
                    $clienteResueltoId = (int) ($coincidencias[0]['id'] ?? 0);
                } elseif (count($coincidencias) > 1) {
                    $error = 'Hay varios clientes que coinciden con "' . $clienteBusqueda . '". Sea mas especifico.';
                } else {
                    $error = 'No se encontró ningún cliente con "' . $clienteBusqueda . '".';
                }
            }
        }
    }

    $vehiculoSeleccionado = null;
    if ($error === '') {
        $encontrados = array_values(array_filter(
            $vehiculosConStockReal,
            fn(array $v): bool => (int) ($v['id'] ?? 0) === $vehiculoId
        ));
        $vehiculoSeleccionado = $encontrados[0] ?? null;
        if (!is_array($vehiculoSeleccionado)) {
            $error = 'Debes seleccionar un vehículo válido.';
        } else {
            $stockDisp = (int) ($vehiculoSeleccionado['_stock_real'] ?? 0);
            if ($stockDisp <= 0) {
                $error = 'El vehículo seleccionado no tiene unidades disponibles en este momento.';
            } elseif ($cantidad > $stockDisp) {
                $error = 'La cantidad solicitada (' . $cantidad . ') supera las unidades disponibles (' . $stockDisp . ').';
            }
        }
    }

    if ($error === '' && ($fechaInicio === '' || $fechaFin === '' || $fechaFin < $fechaInicio)) {
        $error = 'La fecha de fin no puede ser menor que la fecha de inicio.';
    }

    $datos = [
        'cliente_busqueda' => $clienteBusqueda,
        'cliente_id'       => $clienteResueltoId > 0 ? (string) $clienteResueltoId : '',
        'vehiculo_id'      => $vehiculoId > 0 ? (string) $vehiculoId : '',
        'cantidad'         => (string) $cantidad,
        'fecha_inicio'     => $fechaInicio,
        'fecha_fin'        => $fechaFin,
        'metodo_pago'      => $metodoPago,
    ];

    if ($error === '') {
        $d1 = new DateTimeImmutable($fechaInicio);
        $d2 = new DateTimeImmutable($fechaFin);
        $dias = max(1, (int) $d1->diff($d2)->days);
        $precioDia = (float) ($vehiculoSeleccionado['precio_por_dia'] ?? 0);
        $totalEstimado = round($dias * $precioDia * $cantidad, 2);

        $payload = [
            'cliente_id'   => $clienteResueltoId,
            'vehiculo_id'  => $vehiculoId,
            'cantidad'     => $cantidad,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin'    => $fechaFin,
            'metodo_pago'  => $metodoPago,
            'total'        => $totalEstimado,
        ];

        $res = ApiClient::post('/reservas', $payload);
        if (!$res['ok'] && in_array((int) ($res['status'] ?? 0), [404, 405], true)) {
            $res = ApiClient::post('/alquileres', $payload);
        }
        if ($res['ok']) {
            header('Location: /cruds/alquileres/listar.php?msg=' . urlencode('Alquiler registrado (' . $cantidad . ' unidad/es) e inventario actualizado.'));
            exit;
        }
        $error = extraerErrorApi($res['data'], 'Error al registrar reserva (' . $res['status'] . ').');
    }
}

$tituloPagina = 'Nuevo Alquiler — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Nuevo Alquiler / Reserva</h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" action="/cruds/alquileres/crear.php" autocomplete="off">
            <label>Cliente (nombre, correo o ID)</label>
            <input
                type="text"
                name="cliente_busqueda"
                value="<?= e($datos['cliente_busqueda']) ?>"
                placeholder="Ej. Juan, juan@gmail.com o 1"
                autocomplete="off"
                required
            >
            <small class="hint">Escribe el nombre, correo o ID del cliente registrado.</small>

            <label>Vehículo disponible</label>
            <select name="vehiculo_id" required>
                <option value="">Seleccione un vehículo...</option>
                <?php foreach ($vehiculosDisponibles as $v): ?>
                    <?php
                    $vid = (int) ($v['id'] ?? 0);
                    $disp = (int) ($v['_stock_real'] ?? 0);
                    $plTxt = !empty($v['_placas_libres']) ? ' [' . implode(', ', $v['_placas_libres']) . ']' : '';
                    ?>
                    <option value="<?= e($vid) ?>" <?= (int) $datos['vehiculo_id'] === $vid ? 'selected' : '' ?>>
                        #<?= e($vid) ?> — <?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?> ($<?= e(number_format((float) ($v['precio_por_dia'] ?? 0), 2)) ?>/día | Disponibles: <?= e($disp) ?>)<?= e($plTxt) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (empty($vehiculosDisponibles)): ?>
                <small class="hint" style="color:#b91c1c;">No hay vehículos disponibles en este momento.</small>
            <?php endif; ?>

            <label>Cantidad de autos a rentar</label>
            <input
                type="number"
                name="cantidad"
                min="1"
                step="1"
                value="<?= e($datos['cantidad']) ?>"
                autocomplete="off"
                required
            >
            <small class="hint">Puedes rentar 1 o varias unidades disponibles del mismo lote.</small>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div>
                    <label>Fecha de inicio</label>
                    <input type="date" name="fecha_inicio" value="<?= e($datos['fecha_inicio']) ?>" required>
                </div>
                <div>
                    <label>Fecha de fin</label>
                    <input type="date" name="fecha_fin" value="<?= e($datos['fecha_fin']) ?>" required>
                </div>
            </div>

            <label>Método de pago</label>
            <select name="metodo_pago" required>
                <option value="efectivo" <?= $datos['metodo_pago'] === 'efectivo' ? 'selected' : '' ?>>Efectivo</option>
                <option value="tarjeta" <?= $datos['metodo_pago'] === 'tarjeta' ? 'selected' : '' ?>>Tarjeta</option>
                <option value="transferencia" <?= $datos['metodo_pago'] === 'transferencia' ? 'selected' : '' ?>>Transferencia</option>
            </select>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar Alquiler</button>
                <a href="/cruds/alquileres/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>