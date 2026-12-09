<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

/**
 * Normaliza las respuestas de la API a una lista.
 */
$normalizarLista = static function ($raw, array $claves = []): array {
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

    if (array_key_exists('id', $raw) && !array_is_list($raw)) {
        return [$raw];
    }

    return array_values(
        array_filter($raw, static fn($item): bool => is_array($item))
    );
};

/**
 * Convierte importes a números.
 */
$limpiarNumero = static function ($valor): float {
    if (is_int($valor) || is_float($valor)) {
        return (float) $valor;
    }

    if (is_string($valor)) {
        $limpio = preg_replace('/[^0-9.\-]/', '', $valor);

        if ($limpio !== '' && is_numeric($limpio)) {
            return (float) $limpio;
        }
    }

    return 0.0;
};

/**
 * Recursos de la API.
 */
$servicioPagos = new Recursos('/pagos');
$servicioAlquileres = new Recursos('/alquileres');
$servicioClientes = new Recursos('/clientes');
$servicioVehiculos = new Recursos('/vehiculos');
$servicioFacturas = new Recursos('/facturas');

/**
 * Consultar información.
 */
$alquileres = $normalizarLista(
    $servicioAlquileres->listar(),
    ['alquileres', 'items', 'resultados']
);

$pagos = $normalizarLista(
    $servicioPagos->listar(),
    ['pagos', 'items', 'resultados']
);

$clientes = $normalizarLista(
    $servicioClientes->listar(),
    ['clientes', 'items', 'resultados']
);

$vehiculos = $normalizarLista(
    $servicioVehiculos->listar(),
    ['vehiculos', 'items', 'resultados']
);

$facturas = $normalizarLista(
    $servicioFacturas->listar(),
    ['facturas', 'items', 'resultados']
);

/**
 * Mapas de clientes y vehículos.
 */
$mapaClientes = [];

foreach ($clientes as $cliente) {
    $id = (int) ($cliente['id'] ?? $cliente['cliente_id'] ?? 0);

    if ($id > 0) {
        $nombre = trim((string) (
            $cliente['nombre']
            ?? $cliente['nombre_completo']
            ?? $cliente['usuario']
            ?? ''
        ));

        $mapaClientes[$id] = $nombre !== ''
            ? $nombre
            : "Cliente #{$id}";
    }
}

$mapaVehiculos = [];

foreach ($vehiculos as $vehiculo) {
    $id = (int) ($vehiculo['id'] ?? $vehiculo['vehiculo_id'] ?? 0);

    if ($id > 0) {
        $mapaVehiculos[$id] = $vehiculo;
    }
}

/**
 * Obtener el total de las facturas por alquiler.
 *
 * Se utiliza facturas.total porque ya incluye subtotal,
 * seguro e impuestos.
 */
$facturasPorAlquiler = [];

foreach ($facturas as $factura) {
    $alquilerId = (int) ($factura['alquiler_id'] ?? 0);
    $total = $limpiarNumero($factura['total'] ?? 0);

    if ($alquilerId <= 0 || $total <= 0) {
        continue;
    }

    $facturasPorAlquiler[$alquilerId] =
        ($facturasPorAlquiler[$alquilerId] ?? 0.0) + $total;
}

/**
 * Calcular cuánto se ha pagado por cada alquiler.
 *
 * Solo se consideran pagos completados.
 */
$pagadoPorAlquiler = [];

foreach ($pagos as $pago) {
    $alquilerId = (int) (
        $pago['alquiler_id']
        ?? $pago['alquilerId']
        ?? $pago['id_alquiler']
        ?? 0
    );

    $estadoPago = strtolower(
        trim((string) ($pago['estado'] ?? ''))
    );

    if (
        $alquilerId > 0
        && in_array($estadoPago, ['completado', 'pagado'], true)
    ) {
        $monto = $limpiarNumero($pago['monto'] ?? 0);

        if ($monto > 0) {
            $pagadoPorAlquiler[$alquilerId] = round(
                ($pagadoPorAlquiler[$alquilerId] ?? 0.0) + $monto,
                2
            );
        }
    }
}

/**
 * Construir la lista de alquileres con saldo pendiente.
 */
$alquileresPendientes = [];

foreach ($alquileres as $alquiler) {
    $alquilerId = (int) (
        $alquiler['id']
        ?? $alquiler['alquiler_id']
        ?? 0
    );

    if ($alquilerId <= 0) {
        continue;
    }

    $estado = strtolower(
        trim((string) ($alquiler['estado'] ?? 'activo'))
    );

    if (in_array(
        $estado,
        ['cancelado', 'anulado', 'pagado', 'pagado completo'],
        true
    )) {
        continue;
    }

    // No mostrar alquileres sin factura válida.
    if (!isset($facturasPorAlquiler[$alquilerId])) {
        continue;
    }

    $total = round($facturasPorAlquiler[$alquilerId], 2);

    $yaPagado = round(
        $pagadoPorAlquiler[$alquilerId] ?? 0.0,
        2
    );

    $pendiente = round(
        max(0.0, $total - $yaPagado),
        2
    );

    if ($pendiente < 0.01) {
        continue;
    }

    $clienteId = (int) (
        $alquiler['cliente_id']
        ?? $alquiler['id_cliente']
        ?? 0
    );

    $vehiculoId = (int) (
        $alquiler['vehiculo_id']
        ?? $alquiler['id_vehiculo']
        ?? 0
    );

    $vehiculo = $mapaVehiculos[$vehiculoId] ?? [];

    $nombreCliente = $mapaClientes[$clienteId]
        ?? "Cliente #{$clienteId}";

    $nombreVehiculo = trim(
        (string) ($vehiculo['marca'] ?? '')
        . ' '
        . (string) ($vehiculo['modelo'] ?? '')
    );

    if ($nombreVehiculo === '') {
        $nombreVehiculo = "Vehículo #{$vehiculoId}";
    }

    $estadoEtiqueta = ucfirst(
        $estado !== '' ? $estado : 'Activo'
    );

    $alquileresPendientes[$alquilerId] = [
        'id' => $alquilerId,
        'total' => $total,
        'pagado' => $yaPagado,
        'pendiente' => $pendiente,
        'etiqueta' => "#{$alquilerId} [{$estadoEtiqueta}] — "
            . "{$nombreCliente} ({$nombreVehiculo}) — "
            . 'Pendiente: $' . number_format($pendiente, 2),
    ];
}

/**
 * Datos del formulario.
 */
$error = '';

$datos = [
    'alquiler_id' => trim((string) ($_GET['alquiler_id'] ?? '')),
    'monto' => '',
    'metodo' => 'Tarjeta',
    'fecha' => date('Y-m-d'),
];

if (
    $datos['alquiler_id'] !== ''
    && isset($alquileresPendientes[(int) $datos['alquiler_id']])
) {
    $seleccionado = $alquileresPendientes[
        (int) $datos['alquiler_id']
    ];

    $datos['monto'] = number_format(
        $seleccionado['pendiente'],
        2,
        '.',
        ''
    );
}

/**
 * Procesar el pago.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos['alquiler_id'] = trim(
        (string) ($_POST['alquiler_id'] ?? '')
    );

    $datos['monto'] = trim(
        (string) ($_POST['monto'] ?? '')
    );

    $datos['metodo'] = trim(
        (string) ($_POST['metodo'] ?? 'Tarjeta')
    );

    $datos['fecha'] = trim(
        (string) ($_POST['fecha'] ?? date('Y-m-d'))
    );

    $alquilerId = (int) $datos['alquiler_id'];
    $monto = round($limpiarNumero($datos['monto']), 2);

    $alquilerSeleccionado = $alquileresPendientes[$alquilerId]
        ?? null;

    if ($alquilerId <= 0 || !$alquilerSeleccionado) {
        $error = 'Selecciona un alquiler válido con saldo pendiente.';
    } elseif ($monto <= 0) {
        $error = 'El monto debe ser mayor a $0.00.';
    } elseif ($monto > ($alquilerSeleccionado['pendiente'] + 0.01)) {
        $error = 'El monto supera el saldo pendiente ($'
            . number_format($alquilerSeleccionado['pendiente'], 2)
            . ').';
    } elseif ($datos['fecha'] === '') {
        $error = 'La fecha del pago es obligatoria.';
    } else {
        $payload = [
            'alquiler_id' => $alquilerId,
            'monto' => $monto,
            'metodo' => $datos['metodo'],
            'fecha' => $datos['fecha'],
        ];

        $respuesta = $servicioPagos->crear($payload);

        if (!empty($respuesta['ok'])) {
            header(
                'Location: /cruds/pagos/listar.php?msg='
                . urlencode('Pago registrado correctamente.')
            );

            exit;
        }

        $error = extraerErrorApi(
            $respuesta['data'] ?? null,
            'Error al registrar pago ('
                . ($respuesta['status'] ?? 0)
                . ').'
        );
    }
}

$tituloPagina = 'Nuevo Pago — Rent a Car';

require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Pago</h2>

        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="/cruds/pagos/crear.php">

            <label>Alquiler con saldo pendiente</label>

            <select
                name="alquiler_id"
                id="selectAlquiler"
                required
                onchange="actualizarMonto()"
            >
                <option value="" data-pendiente="">
                    Seleccione un alquiler...
                </option>

                <?php foreach ($alquileresPendientes as $alquiler): ?>
                    <?php $id = (int) $alquiler['id']; ?>

                    <option
                        value="<?= e($id) ?>"
                        data-pendiente="<?= e(number_format($alquiler['pendiente'], 2, '.', '')) ?>"
                        <?= (int) $datos['alquiler_id'] === $id ? 'selected' : '' ?>
                    >
                        <?= e($alquiler['etiqueta']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if (empty($alquileresPendientes)): ?>
                <small class="hint" style="color:#15803d;">
                    No hay alquileres con saldo pendiente y factura válida.
                </small>
            <?php endif; ?>

            <label>Monto a pagar ($)</label>

            <input
                type="number"
                step="0.01"
                min="0.01"
                name="monto"
                id="inputMonto"
                value="<?= e($datos['monto']) ?>"
                required
            >

            <label>Método de pago</label>

            <select name="metodo" required>
                <?php foreach (['Tarjeta', 'Efectivo', 'Transferencia'] as $metodo): ?>
                    <option
                        value="<?= e($metodo) ?>"
                        <?= mb_strtolower($datos['metodo']) === mb_strtolower($metodo) ? 'selected' : '' ?>
                    >
                        <?= e($metodo) ?>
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

            <div style="margin-top:1.5rem;display:flex;gap:.5rem;">
                <button type="submit" class="btn">
                    Registrar Pago
                </button>

                <a href="/cruds/pagos/listar.php" class="btn btn-sec">
                    Cancelar
                </a>
            </div>

        </form>
    </div>
</div>

<script>
function actualizarMonto() {
    const select = document.getElementById('selectAlquiler');
    const opcion = select.options[select.selectedIndex];
    const inputMonto = document.getElementById('inputMonto');

    if (!opcion || !opcion.value) {
        inputMonto.value = '';
        return;
    }

    const pendiente = Number(opcion.dataset.pendiente || 0);

    inputMonto.value = pendiente.toFixed(2);
}
</script>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>