
<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$servicio = new Recursos('/pagos');

$alquileres = (new Recursos('/alquileres'))->listar();
$clientes = (new Recursos('/clientes'))->listar();
$vehiculos = (new Recursos('/vehiculos'))->listar();
$facturas = (new Recursos('/facturas'))->listar();

// Los pagos siempre proceden de FastAPI.
$resultadoPagos = $servicio->listarResultado();
$pagos = $resultadoPagos['data'];

$error = '';

if (!$resultadoPagos['ok']) {
    $error = 'No se pudieron consultar los pagos existentes. ' .
        ($resultadoPagos['error'] ?? '');
}

$mapaClientes = array_reduce(
    $clientes,
    function (array $acc, array $c): array {
        $id = (int) ($c['id'] ?? 0);

        if ($id > 0) {
            $acc[$id] = trim(
                (string) ($c['nombre'] ?? $c['nombre_completo'] ?? 'Cliente #' . $id)
            );
        }

        return $acc;
    },
    []
);

$mapaVehiculos = array_reduce(
    $vehiculos,
    function (array $acc, array $v): array {
        $id = (int) ($v['id'] ?? 0);

        if ($id > 0) {
            $acc[$id] = [
                'texto' => trim(
                    (string) (($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? ''))
                ),
                'precio' => (float) (
                    $v['precio_por_dia'] ?? $v['precio_dia'] ?? 0
                ),
            ];
        }

        return $acc;
    },
    []
);

$pagosPorAlquiler = array_reduce(
    $pagos,
    function (array $acc, array $p): array {
        $id = (int) ($p['alquiler_id'] ?? 0);

        if ($id > 0) {
            $acc[$id] = ($acc[$id] ?? 0.0) +
                (float) ($p['monto'] ?? 0);
        }

        return $acc;
    },
    []
);

$facturasPorAlquiler = array_reduce(
    $facturas,
    function (array $acc, array $f): array {
        $id = (int) ($f['alquiler_id'] ?? 0);

        if ($id > 0) {
            $acc[$id] = $f;
        }

        return $acc;
    },
    []
);

$calcularMontoAlquiler = static function (array $a) use (
    $mapaVehiculos,
    $facturasPorAlquiler
): float {
    $id = (int) ($a['id'] ?? 0);

    if (isset($facturasPorAlquiler[$id])) {
        $total = (float) ($facturasPorAlquiler[$id]['total'] ?? 0);

        if ($total > 0) {
            return $total;
        }
    }

    foreach (
        ['total', 'costo_total', 'precio_total', 'monto_total', 'monto']
        as $campo
    ) {
        if (
            isset($a[$campo]) &&
            is_numeric($a[$campo]) &&
            (float) $a[$campo] > 0
        ) {
            return (float) $a[$campo];
        }
    }

    $vehiculoId = (int) ($a['vehiculo_id'] ?? 0);
    $precioDia = (float) ($mapaVehiculos[$vehiculoId]['precio'] ?? 0);

    if ($precioDia <= 0) {
        return 0.0;
    }

    $dias = 1;
    $inicio = trim((string) ($a['fecha_inicio'] ?? ''));
    $fin = trim((string) ($a['fecha_fin'] ?? ''));

    if ($inicio !== '' && $fin !== '') {
        try {
            $d1 = new DateTimeImmutable(substr($inicio, 0, 10));
            $d2 = new DateTimeImmutable(substr($fin, 0, 10));
            $dias = max(1, (int) $d1->diff($d2)->days);
        } catch (Throwable $e) {
            $dias = 1;
        }
    }

    $cantidad = max(1, (int) ($a['cantidad'] ?? 1));

    return round($dias * $precioDia * $cantidad, 2);
};

$alquileresDisponibles = array_values(array_filter(
    $alquileres,
    static fn(array $a): bool =>
        strtolower(trim((string) ($a['estado'] ?? ''))) !== 'cancelado'
));

$datos = [
    'alquiler_id' => trim((string) ($_GET['alquiler_id'] ?? '')),
    'monto' => '',
    'metodo' => 'Tarjeta',
    'fecha' => date('Y-m-d'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $datos['alquiler_id'] = trim((string) ($_POST['alquiler_id'] ?? ''));
    $datos['monto'] = trim((string) ($_POST['monto'] ?? ''));
    $datos['metodo'] = trim((string) ($_POST['metodo'] ?? 'Tarjeta'));
    $datos['fecha'] = trim((string) ($_POST['fecha'] ?? ''));

    $alquilerId = (int) $datos['alquiler_id'];
    $monto = is_numeric($datos['monto'])
        ? round((float) $datos['monto'], 2)
        : 0.0;

    $alquiler = null;

    foreach ($alquileres as $a) {
        if ((int) ($a['id'] ?? 0) === $alquilerId) {
            $alquiler = $a;
            break;
        }
    }

    $metodosPermitidos = ['Tarjeta', 'Efectivo', 'Transferencia'];

    if ($alquilerId <= 0 || $alquiler === null) {
        $error = 'Debes seleccionar un alquiler válido.';
    } elseif (
        strtolower(trim((string) ($alquiler['estado'] ?? ''))) === 'cancelado'
    ) {
        $error = 'No se pueden registrar pagos para un alquiler cancelado.';
    } elseif ($monto <= 0) {
        $error = 'El monto debe ser mayor a $0.00.';
    } elseif (!in_array($datos['metodo'], $metodosPermitidos, true)) {
        $error = 'El método de pago seleccionado no es válido.';
    } elseif (
        !DateTimeImmutable::createFromFormat('!Y-m-d', $datos['fecha']) ||
        DateTimeImmutable::createFromFormat('!Y-m-d', $datos['fecha'])->format('Y-m-d')
            !== $datos['fecha']
    ) {
        $error = 'La fecha del pago no es válida.';
    } else {
        $totalAlquiler = $calcularMontoAlquiler($alquiler);
        $yaPagado = (float) ($pagosPorAlquiler[$alquilerId] ?? 0);
        $saldo = round($totalAlquiler - $yaPagado, 2);

        if ($totalAlquiler > 0 && $monto > $saldo + 0.01) {
            $error = 'El pago supera el saldo pendiente de $' .
                number_format(max(0, $saldo), 2) . '.';
        } else {
            $payload = [
                'alquiler_id' => $alquilerId,
                'monto' => $monto,
                'metodo' => $datos['metodo'],
                'fecha' => $datos['fecha'],
            ];

            $res = $servicio->crear($payload);

            if ($res['ok']) {
                header(
                    'Location: /cruds/pagos/listar.php?msg=' .
                    urlencode('Pago registrado correctamente.')
                );
                exit;
            }

            $error = extraerErrorApi(
                $res['data'] ?? null,
                'No se pudo registrar el pago (' . $res['status'] . ').'
            );
        }
    }
}

$tituloPagina = 'Nuevo Pago — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Nuevo Pago</h2>

        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="/cruds/pagos/crear.php">
            <label>Alquiler</label>

            <select name="alquiler_id" id="alquiler_id" required>
                <option value="">Seleccione alquiler...</option>

                <?php foreach ($alquileresDisponibles as $a):
                    $aid = (int) ($a['id'] ?? 0);
                    $cid = (int) ($a['cliente_id'] ?? 0);
                    $vid = (int) ($a['vehiculo_id'] ?? 0);

                    $cliente = $mapaClientes[$cid] ?? ('Cliente #' . $cid);
                    $vehiculo = $mapaVehiculos[$vid]['texto'] ?? ('Vehículo #' . $vid);

                    $estado = ucfirst(
                        strtolower(trim((string) ($a['estado'] ?? 'reservado')))
                    );

                    $total = $calcularMontoAlquiler($a);
                    $pagado = (float) ($pagosPorAlquiler[$aid] ?? 0);
                    $saldo = max(0, round($total - $pagado, 2));

                    $resumen = $pagado > 0
                        ? 'Abonado: $' . number_format($pagado, 2) .
                            ' | Pendiente: $' . number_format($saldo, 2)
                        : 'Pendiente: $' . number_format($total, 2);
                ?>
                    <option
                        value="<?= e($aid) ?>"
                        data-saldo="<?= e($saldo) ?>"
                        <?= (int) $datos['alquiler_id'] === $aid ? 'selected' : '' ?>
                    >
                        #<?= e($aid) ?> [<?= e($estado) ?>] —
                        <?= e($cliente) ?> (<?= e($vehiculo) ?>) —
                        <?= e($resumen) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if (empty($alquileresDisponibles)): ?>
                <small class="hint">
                    No hay alquileres disponibles para registrar pagos.
                </small>
            <?php endif; ?>

            <label>Monto ($)</label>
            <input
                type="number"
                step="0.01"
                min="0.01"
                name="monto"
                id="monto"
                value="<?= e($datos['monto']) ?>"
                required
            >

            <label>Método de pago</label>
            <select name="metodo" required>
                <?php foreach (['Tarjeta', 'Efectivo', 'Transferencia'] as $m): ?>
                    <option
                        value="<?= e($m) ?>"
                        <?= $datos['metodo'] === $m ? 'selected' : '' ?>
                    >
                        <?= e($m) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Fecha</label>
            <input
                type="date"
                name="fecha"
                value="<?= e($datos['fecha']) ?>"
                required
            >

            <div style="margin-top:1.5rem;display:flex;gap:0.5rem;">
                <button
                    type="submit"
                    class="btn"
                    <?= !$resultadoPagos['ok'] ? 'disabled' : '' ?>
                >
                    Guardar Pago
                </button>

                <a href="/cruds/pagos/listar.php" class="btn btn-sec">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const select = document.getElementById('alquiler_id');
    const monto = document.getElementById('monto');

    select.addEventListener('change', function () {
        const opcion = select.options[select.selectedIndex];

        if (!opcion || !opcion.value) {
            monto.value = '';
            return;
        }

        const saldo = parseFloat(opcion.dataset.saldo || '0');

        monto.value = saldo > 0 ? saldo.toFixed(2) : '';
    });
})();
</script>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>