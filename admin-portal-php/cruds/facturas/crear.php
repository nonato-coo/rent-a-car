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

$servicio   = new Recursos('/facturas');
$clientes   = $extraerLista((new Recursos('/clientes'))->listar(), 'clientes');
$alquileres = $extraerLista((new Recursos('/alquileres'))->listar(), 'alquileres');

$error = '';
$datos = [
    'fecha'       => date('Y-m-d'),
    'cliente_id'  => '',
    'alquiler_id' => '',
    'concepto'    => '',
    'subtotal'    => '',
    'impuesto'    => '',
    'estado'      => 'pendiente',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos['fecha']       = trim($_POST['fecha'] ?? date('Y-m-d'));
    $datos['cliente_id']  = trim($_POST['cliente_id'] ?? '');
    $datos['alquiler_id'] = trim($_POST['alquiler_id'] ?? '');
    $datos['concepto']    = trim($_POST['concepto'] ?? '');
    $datos['subtotal']    = trim($_POST['subtotal'] ?? '');
    $datos['impuesto']    = trim($_POST['impuesto'] ?? '');
    $datos['estado']      = strtolower(trim($_POST['estado'] ?? 'pendiente'));

    $estadosValidos = ['pendiente', 'pagada', 'anulada'];
    $clienteId   = filter_var($datos['cliente_id'], FILTER_VALIDATE_INT);
    $alquilerId  = filter_var($datos['alquiler_id'], FILTER_VALIDATE_INT);
    $subtotalNum = is_numeric($datos['subtotal']) ? (float) $datos['subtotal'] : -1;

    // Si dejan el impuesto vacío, calcula el 15% automáticamente
    $impuestoNum = $datos['impuesto'] === ''
        ? ($subtotalNum >= 0 ? round($subtotalNum * 0.15, 2) : -1)
        : (is_numeric($datos['impuesto']) ? (float) $datos['impuesto'] : -1);

    if ($datos['fecha'] === '') {
        $error = 'La fecha es obligatoria.';
    } elseif ($clienteId === false || $clienteId <= 0) {
        $error = 'Debes seleccionar un cliente válido.';
    } elseif ($subtotalNum <= 0) {
        $error = 'El subtotal debe ser mayor que cero.';
    } elseif ($impuestoNum < 0) {
        $error = 'El impuesto no puede ser negativo.';
    } elseif (!in_array($datos['estado'], $estadosValidos, true)) {
        $error = 'El estado seleccionado no es válido.';
    } else {
        $conceptoFinal = $datos['concepto'] !== '' ? $datos['concepto'] : 'Servicio de alquiler de vehículo';
        $total = round($subtotalNum + $impuestoNum, 2);

        $payload = [
            'fecha'      => $datos['fecha'],
            'cliente_id' => $clienteId,
            'concepto'   => $conceptoFinal,
            'subtotal'   => round($subtotalNum, 2),
            'impuesto'   => round($impuestoNum, 2),
            'total'      => $total,
            'estado'     => $datos['estado'],
            'detalles'   => [
                [
                    'descripcion'     => $conceptoFinal,
                    'cantidad'        => 1,
                    'precio_unitario' => round($subtotalNum, 2),
                    'subtotal'        => round($subtotalNum, 2),
                ],
            ],
        ];
        if ($alquilerId !== false && $alquilerId > 0) {
            $payload['alquiler_id'] = $alquilerId;
        }

        $res = $servicio->crear($payload);

        if (!($res['ok'] ?? false)) {
            $error = extraerErrorApi($res['data'] ?? null, (string) ($res['error'] ?? 'No se pudo registrar la factura (' . ($res['status'] ?? 0) . ').'));
        } else {
            header('Location: /cruds/facturas/listar.php?msg=' . urlencode('Factura generada correctamente.'));
            exit;
        }
    }
}

$tituloPagina = 'Nueva Factura — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

    <div class="card">
        <h2 style="margin-top:0;">Registrar Nueva Factura</h2>

        <form method="POST" action="/cruds/facturas/crear.php">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div>
                    <label for="fecha">Fecha</label>
                    <input type="date" id="fecha" name="fecha" value="<?= e($datos['fecha']) ?>" required>
                </div>
                <div>
                    <label for="estado">Estado</label>
                    <select id="estado" name="estado">
                        <option value="pendiente" <?= $datos['estado'] === 'pendiente' ? 'selected' : '' ?>>Pendiente</option>
                        <option value="pagada" <?= $datos['estado'] === 'pagada' ? 'selected' : '' ?>>Pagada</option>
                        <option value="anulada" <?= $datos['estado'] === 'anulada' ? 'selected' : '' ?>>Anulada</option>
                    </select>
                </div>
            </div>

            <label for="cliente_id">Cliente</label>
            <select id="cliente_id" name="cliente_id" required>
                <option value="">Seleccione un cliente...</option>
                <?php foreach ($clientes as $c): ?>
                    <?php $cid = (int) ($c['id'] ?? 0); ?>
                    <option value="<?= e($cid) ?>" <?= (int) $datos['cliente_id'] === $cid ? 'selected' : '' ?>>
                        #<?= e($cid) ?> — <?= e($c['nombre'] ?? $c['nombre_completo'] ?? '') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="alquiler_id">Alquiler asociado (opcional)</label>
            <select id="alquiler_id" name="alquiler_id">
                <option value="">-- Sin vincular a un alquiler --</option>
                <?php foreach ($alquileres as $a): ?>
                    <?php $aid = (int) ($a['id'] ?? 0); ?>
                    <option value="<?= e($aid) ?>" <?= (int) $datos['alquiler_id'] === $aid ? 'selected' : '' ?>>
                        Alquiler #<?= e($aid) ?> (Cliente #<?= e($a['cliente_id'] ?? '') ?> | Vehículo #<?= e($a['vehiculo_id'] ?? '') ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="concepto">Detalle / Concepto</label>
            <input type="text" id="concepto" name="concepto" value="<?= e($datos['concepto']) ?>" placeholder="Ej. Alquiler de vehículo por 3 días" required>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div>
                    <label for="subtotal">Subtotal ($)</label>
                    <input type="number" id="subtotal" name="subtotal" min="0.01" step="0.01" value="<?= e($datos['subtotal']) ?>" required>
                </div>
                <div>
                    <label for="impuesto">Impuesto ($) — vacío = 15%</label>
                    <input type="number" id="impuesto" name="impuesto" min="0" step="0.01" value="<?= e($datos['impuesto']) ?>" placeholder="Automático (15%)">
                </div>
            </div>

            <div style="display: flex; gap: 0.6rem; margin-top: 1.5rem;">
                <button type="submit" class="btn">Guardar Factura</button>
                <a href="/cruds/facturas/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>