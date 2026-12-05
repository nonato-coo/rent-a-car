<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$normalizarLista = static function ($raw, array $claves): array {
    if (!is_array($raw) || empty($raw)) {
        return [];
    }
    foreach ($claves as $clave) {
        if (isset($raw[$clave]) && is_array($raw[$clave])) {
            $raw = $raw[$clave];
            break;
        }
    }
    if (isset($raw['data']) && is_array($raw['data'])) {
        $raw = $raw['data'];
    }
    if (!is_array($raw)) {
        return [];
    }
    // Si es un único registro asociativo con 'id', envolverlo en arreglo
    if (array_key_exists('id', $raw) && !array_is_list($raw)) {
        return [$raw];
    }
    return array_values(array_filter($raw, static fn($item): bool => is_array($item)));
};

$limpiarNumero = static function ($val): float {
    if (is_int($val) || is_float($val)) {
        return (float) $val;
    }
    if (is_string($val)) {
        $limpio = preg_replace('/[^0-9.\-]/', '', $val);
        if ($limpio !== '' && is_numeric($limpio)) {
            return (float) $limpio;
        }
    }
    return 0.0;
};

$servicioPagos      = new Recursos('/pagos');
$servicioAlquileres = new Recursos('/alquileres');
$servicioClientes   = new Recursos('/clientes');
$servicioVehiculos  = new Recursos('/vehiculos');
$servicioFacturas   = new Recursos('/facturas');

$alquileres = $normalizarLista($servicioAlquileres->listar(), ['alquileres', 'items', 'resultados']);
$pagos      = $normalizarLista($servicioPagos->listar(), ['pagos', 'items', 'resultados']);
$clientes   = $normalizarLista($servicioClientes->listar(), ['clientes', 'items', 'resultados']);
$vehiculos  = $normalizarLista($servicioVehiculos->listar(), ['vehiculos', 'items', 'resultados']);

$mapaClientes = [];
foreach ($clientes as $c) {
    $cid = (int) ($c['id'] ?? $c['cliente_id'] ?? 0);
    if ($cid > 0) {
        $nombre = trim((string) ($c['nombre'] ?? $c['nombre_completo'] ?? $c['usuario'] ?? ''));
        $mapaClientes[$cid] = $nombre !== '' ? $nombre : ('Cliente #' . $cid);
    }
}

$mapaVehiculos = [];
foreach ($vehiculos as $v) {
    $vid = (int) ($v['id'] ?? $v['vehiculo_id'] ?? 0);
    if ($vid > 0) {
        $mapaVehiculos[$vid] = $v;
    }
}

$pagadoPorAlquiler = [];
foreach ($pagos as $p) {
    $aid = (int) ($p['alquiler_id'] ?? $p['alquilerId'] ?? $p['id_alquiler'] ?? 0);
    $estadoPago = strtolower(trim((string) ($p['estado'] ?? 'pagado')));
    if ($aid > 0 && !in_array($estadoPago, ['anulado', 'cancelado', 'rechazado', 'pendiente'], true)) {
        $montoP = $limpiarNumero($p['monto'] ?? $p['total'] ?? $p['importe'] ?? 0);
        if ($montoP > 0) {
            $pagadoPorAlquiler[$aid] = round(($pagadoPorAlquiler[$aid] ?? 0.0) + $montoP, 2);
        }
    }
}

$alquileresPendientes = [];
foreach ($alquileres as $a) {
    $aid = (int) ($a['id'] ?? $a['alquiler_id'] ?? 0);
    if ($aid <= 0) {
        continue;
    }

    $estadoAlq = strtolower(trim((string) ($a['estado'] ?? 'activo')));
    if (in_array($estadoAlq, ['cancelado', 'anulado', 'pagado', 'pagado completo'], true)) {
        continue;
    }

    $cid = (int) ($a['cliente_id'] ?? $a['id_cliente'] ?? 0);
    $vid = (int) ($a['vehiculo_id'] ?? $a['id_vehiculo'] ?? 0);
    $veh = $mapaVehiculos[$vid] ?? [];

    $total = 0.0;
    foreach (['total', 'total_estimado', 'costo_total', 'precio_total', 'monto_total', 'subtotal', 'monto'] as $campo) {
        if (array_key_exists($campo, $a)) {
            $num = $limpiarNumero($a[$campo]);
            if ($num > 0) {
                $total = $num;
                break;
            }
        }
    }

    if ($total <= 0) {
        $precioDia = $limpiarNumero(
            $a['precio_por_dia']
            ?? $a['tarifa_por_dia']
            ?? $a['tarifa_dia']
            ?? $a['precio_dia']
            ?? ($veh['precio_por_dia'] ?? 0)
        );
        $fIni = trim((string) ($a['fecha_inicio'] ?? ''));
        $fFin = trim((string) ($a['fecha_fin'] ?? ''));
        $dias = max(1, (int) ($a['dias'] ?? 1));
        if ($fIni !== '' && $fFin !== '') {
            try {
                $d1 = new DateTimeImmutable(substr($fIni, 0, 10));
                $d2 = new DateTimeImmutable(substr($fFin, 0, 10));
                if ($d2 > $d1) {
                    $dias = max(1, (int) $d1->diff($d2)->days);
                }
            } catch (Throwable $e) {
                $dias = max(1, $dias);
            }
        }
        $cant = max(1, (int) ($a['cantidad'] ?? 1));
        $total = round($dias * $precioDia * $cant, 2);
    }

    $yaPagado = round((float) ($pagadoPorAlquiler[$aid] ?? 0.0), 2);

    if (array_key_exists('saldo_pendiente', $a) && $a['saldo_pendiente'] !== null && $a['saldo_pendiente'] !== '') {
        $pendiente = round(max(0.0, $limpiarNumero($a['saldo_pendiente'])), 2);
        if ($total <= 0) {
            $total = round($pendiente + $yaPagado, 2);
        }
    } else {
        $pendiente = round(max(0.0, $total - $yaPagado), 2);
    }

    if ($pendiente >= 0.01) {
        $nombreCliente = $mapaClientes[$cid] ?? ($cid > 0 ? ('Cliente #' . $cid) : 'Cliente');
        $nombreVehiculo = trim((string) (($veh['marca'] ?? '') . ' ' . ($veh['modelo'] ?? '')));
        if ($nombreVehiculo === '') {
            $nombreVehiculo = trim((string) ($a['vehiculo'] ?? $a['modelo'] ?? ''));
        }
        if ($nombreVehiculo === '') {
            $nombreVehiculo = $vid > 0 ? ('Vehículo #' . $vid) : 'Vehículo';
        }
        $estadoEtiqueta = ucfirst($estadoAlq !== '' ? $estadoAlq : 'Activo');

        $alquileresPendientes[$aid] = [
            'id'        => $aid,
            'total'     => round($total, 2),
            'pagado'    => $yaPagado,
            'pendiente' => $pendiente,
            'etiqueta'  => "#{$aid} [{$estadoEtiqueta}] — {$nombreCliente} ({$nombreVehiculo}) — Pendiente de pago: $" . number_format($pendiente, 2),
        ];
    }
}

$error = '';
$datos = [
    'alquiler_id' => trim((string) ($_GET['alquiler_id'] ?? '')),
    'monto'       => '',
    'metodo'      => 'Tarjeta',
    'fecha'       => date('Y-m-d'),
];

if ($datos['alquiler_id'] !== '' && isset($alquileresPendientes[(int) $datos['alquiler_id']])) {
    $datos['monto'] = number_format((float) $alquileresPendientes[(int) $datos['alquiler_id']]['pendiente'], 2, '.', '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos['alquiler_id'] = trim((string) ($_POST['alquiler_id'] ?? ''));
    $datos['monto']       = trim((string) ($_POST['monto'] ?? ''));
    $datos['metodo']      = trim((string) ($_POST['metodo'] ?? $_POST['metodo_pago'] ?? 'Tarjeta'));
    $datos['fecha']       = trim((string) ($_POST['fecha'] ?? date('Y-m-d')));

    $alquilerId = (int) $datos['alquiler_id'];
    $montoVal   = $limpiarNumero($datos['monto']);
    $alqSel     = $alquileresPendientes[$alquilerId] ?? null;

    if ($alquilerId <= 0 || !$alqSel) {
        $error = 'Selecciona un alquiler válido con saldo pendiente.';
    } elseif ($montoVal <= 0) {
        $error = 'El monto debe ser mayor a $0.00.';
    } elseif ($montoVal > ($alqSel['pendiente'] + 0.01)) {
        $error = 'El monto supera el saldo pendiente ($' . number_format($alqSel['pendiente'], 2) . ').';
    } elseif ($datos['fecha'] === '') {
        $error = 'La fecha del pago es obligatoria.';
    } else {
        $payload = [
            'alquiler_id' => $alquilerId,
            'monto'       => $montoVal,
            'metodo'      => $datos['metodo'],
            'fecha'       => $datos['fecha'],
        ];

        $res = $servicioPagos->crear($payload);

        if (!empty($res['ok'])) {
            $nuevoPendiente = round(max(0.0, (float) $alqSel['pendiente'] - $montoVal), 2);
            $facturasRaw = $normalizarLista($servicioFacturas->listar(), ['facturas', 'items', 'resultados']);
            foreach ($facturasRaw as $f) {
                if ((int) ($f['alquiler_id'] ?? 0) === $alquilerId) {
                    $fid = (int) ($f['id'] ?? 0);
                    if ($fid > 0) {
                        $servicioFacturas->actualizar($fid, [
                            'estado' => $nuevoPendiente < 0.01 ? 'pagada' : 'pendiente',
                        ]);
                    }
                    break;
                }
            }

            header('Location: /cruds/pagos/listar.php?msg=' . urlencode('Pago registrado correctamente.'));
            exit;
        }

        $error = extraerErrorApi($res['data'] ?? null, 'Error al registrar pago (' . ($res['status'] ?? 0) . ').');
    }
}

$tituloPagina = 'Nuevo Pago — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Pago</h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" action="/cruds/pagos/crear.php">
            <label>Alquiler con saldo pendiente</label>
            <select name="alquiler_id" id="selectAlquiler" required onchange="actualizarMonto()">
                <option value="" data-pendiente="">Seleccione un alquiler...</option>
                <?php foreach ($alquileresPendientes as $a): ?>
                    <?php $aid = (int) $a['id']; ?>
                    <option
                        value="<?= e($aid) ?>"
                        data-pendiente="<?= e(number_format((float) $a['pendiente'], 2, '.', '')) ?>"
                        <?= (int) $datos['alquiler_id'] === $aid ? 'selected' : '' ?>
                    >
                        <?= e($a['etiqueta']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (empty($alquileresPendientes)): ?>
                <small class="hint" style="color:#15803d;">No hay alquileres con saldo pendiente por cobrar.</small>
            <?php endif; ?>

            <label>Monto a pagar ($)</label>
            <input type="number" step="0.01" min="0.01" name="monto" id="inputMonto" value="<?= e($datos['monto']) ?>" required>

            <label>Método de pago</label>
            <select name="metodo" required>
                <?php foreach (['Tarjeta', 'Efectivo', 'Transferencia'] as $m): ?>
                    <option value="<?= e($m) ?>" <?= mb_strtolower($datos['metodo']) === mb_strtolower($m) ? 'selected' : '' ?>><?= e($m) ?></option>
                <?php endforeach; ?>
            </select>

            <label>Fecha</label>
            <input type="date" name="fecha" value="<?= e($datos['fecha']) ?>" required>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Registrar Pago</button>
                <a href="/cruds/pagos/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<script>
function actualizarMonto() {
    const sel = document.getElementById('selectAlquiler');
    const opt = sel.options[sel.selectedIndex];
    const pendiente = opt ? opt.getAttribute('data-pendiente') : '';
    if (pendiente) {
        document.getElementById('inputMonto').value = pendiente;
    }
}
window.addEventListener('DOMContentLoaded', function () {
    const inp = document.getElementById('inputMonto');
    if (inp && !inp.value) {
        actualizarMonto();
    }
});
</script>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>