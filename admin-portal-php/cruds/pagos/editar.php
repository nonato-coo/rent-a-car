<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: /cruds/pagos/listar.php?err=' . urlencode('ID de pago no válido.'));
    exit;
}

$extraerLista = static function ($raw, string $clave): array {
    if (is_array($raw) && isset($raw[$clave]) && is_array($raw[$clave])) {
        return $raw[$clave];
    }
    if (is_array($raw) && isset($raw['data']) && is_array($raw['data'])) {
        return $raw['data'];
    }
    return is_array($raw) ? $raw : [];
};

$servicio   = new Recursos('/pagos');
$pagos      = $extraerLista($servicio->listar(), 'pagos');
$alquileres = $extraerLista((new Recursos('/alquileres'))->listar(), 'alquileres');
$clientes   = $extraerLista((new Recursos('/clientes'))->listar(), 'clientes');
$vehiculos  = $extraerLista((new Recursos('/vehiculos'))->listar(), 'vehiculos');

$coincidencias = array_values($servicio->filtrar(
    $pagos,
    fn(array $item): bool => (int) ($item['id'] ?? 0) === $id
));
$pago = $coincidencias[0] ?? null;

if (!is_array($pago)) {
    header('Location: /cruds/pagos/listar.php?err=' . urlencode('No se encontró el pago #' . $id . '.'));
    exit;
}

$error = '';
$datos = [
    'alquiler_id' => (int) ($pago['alquiler_id'] ?? 0),
    'monto'       => (string) ($pago['monto'] ?? ''),
    'metodo'      => (string) ($pago['metodo'] ?? 'Efectivo'),
    'fecha'       => substr((string) ($pago['fecha'] ?? date('Y-m-d')), 0, 10),
];

$alqMatch = array_values(array_filter(
    $alquileres,
    fn(array $a): bool => (int) ($a['id'] ?? 0) === $datos['alquiler_id']
));
$alquilerInfo = $alqMatch[0] ?? null;

$nombreCliente  = 'N/D';
$nombreVehiculo = 'N/D';
$totalAlquiler  = 0.0;

if ($alquilerInfo) {
    $cid = (int) ($alquilerInfo['cliente_id'] ?? 0);
    $vid = (int) ($alquilerInfo['vehiculo_id'] ?? 0);
    $totalAlquiler = (float) ($alquilerInfo['total'] ?? 0);

    $cliMatch = array_values(array_filter($clientes, fn(array $c): bool => (int) ($c['id'] ?? 0) === $cid));
    $vehMatch = array_values(array_filter($vehiculos, fn(array $v): bool => (int) ($v['id'] ?? 0) === $vid));

    $nombreCliente = $cliMatch[0]['nombre'] ?? ('Cliente #' . $cid);
    $nombreVehiculo = !empty($vehMatch)
        ? trim(($vehMatch[0]['marca'] ?? '') . ' ' . ($vehMatch[0]['modelo'] ?? '') . ' (' . ($vehMatch[0]['anio'] ?? '') . ')')
        : ('Vehículo #' . $vid);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos['alquiler_id'] = (int) ($_POST['alquiler_id'] ?? $datos['alquiler_id']);
    $datos['monto']       = trim((string) ($_POST['monto'] ?? ''));
    $datos['metodo']      = trim((string) ($_POST['metodo'] ?? 'Efectivo'));
    $datos['fecha']       = trim((string) ($_POST['fecha'] ?? date('Y-m-d')));

    $montoVal = is_numeric($datos['monto']) ? round((float) $datos['monto'], 2) : 0.0;

    if ($datos['alquiler_id'] <= 0) {
        $error = 'El alquiler asociado no es válido.';
    } elseif ($montoVal <= 0) {
        $error = 'El monto del pago debe ser mayor a $0.00.';
    } elseif ($datos['fecha'] === '') {
        $error = 'La fecha del pago es obligatoria.';
    } else {
        $payload = [
            'alquiler_id' => $datos['alquiler_id'],
            'monto'       => $montoVal,
            'metodo'      => $datos['metodo'],
            'fecha'       => $datos['fecha'],
        ];

        $res = $servicio->actualizar($id, $payload);

        if ($res['ok']) {
            header('Location: /cruds/pagos/listar.php?msg=' . urlencode('Pago #' . $id . ' actualizado correctamente.'));
            exit;
        }

        // Respaldo automático si PUT /pagos/{id} falla con 500 en FastAPI:
        // crea el registro actualizado con POST /pagos y elimina el anterior
        if ((int) ($res['status'] ?? 0) >= 500) {
            $resCrear = $servicio->crear($payload);
            if ($resCrear['ok']) {
                $servicio->eliminar($id);
                header('Location: /cruds/pagos/listar.php?msg=' . urlencode('Pago actualizado correctamente.'));
                exit;
            }
        }

        $error = extraerErrorApi($res['data'], 'Error al actualizar el pago (' . ($res['status'] ?? 0) . ').');
    }
}

$tituloPagina = 'Editar Pago #' . $id . ' — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Editar Pago #<?= e($id) ?></h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

        <div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:6px; padding:1rem; margin-bottom:1.25rem;">
            <p style="margin:0 0 0.35rem 0;"><strong>Alquiler asociado:</strong> #<?= e($datos['alquiler_id']) ?></p>
            <p style="margin:0 0 0.35rem 0;"><strong>Cliente:</strong> <?= e($nombreCliente) ?></p>
            <p style="margin:0 0 0.35rem 0;"><strong>Vehículo:</strong> <?= e($nombreVehiculo) ?></p>
            <?php if ($totalAlquiler > 0): ?>
                <p style="margin:0;"><strong>Total del alquiler (base):</strong> $<?= e(number_format($totalAlquiler, 2)) ?></p>
            <?php endif; ?>
        </div>

        <form method="POST" action="/cruds/pagos/editar.php?id=<?= e($id) ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">
            <input type="hidden" name="alquiler_id" value="<?= e($datos['alquiler_id']) ?>">

            <label>Monto ($)</label>
            <input type="number" step="0.01" min="0.01" name="monto" value="<?= e($datos['monto']) ?>" required>

            <label>Método de pago</label>
            <select name="metodo" required>
                <?php foreach (['Efectivo', 'Tarjeta', 'Transferencia'] as $m): ?>
                    <option value="<?= e($m) ?>" <?= mb_strtolower($datos['metodo']) === mb_strtolower($m) ? 'selected' : '' ?>><?= e($m) ?></option>
                <?php endforeach; ?>
            </select>

            <label>Fecha</label>
            <input type="date" name="fecha" value="<?= e($datos['fecha']) ?>" required>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar Cambios</button>
                <a href="/cruds/pagos/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>