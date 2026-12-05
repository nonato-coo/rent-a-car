<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: /cruds/mantenimientos/listar.php?err=' . urlencode('ID de mantenimiento no válido.'));
    exit;
}

$archivoOrdenes = __DIR__ . '/../../data/mantenimientos.json';
$ordenes = [];
if (is_file($archivoOrdenes)) {
    $decoded = json_decode((string) file_get_contents($archivoOrdenes), true);
    if (is_array($decoded)) {
        $ordenes = $decoded;
    }
}

$indice = null;
foreach ($ordenes as $i => $o) {
    if ((int) ($o['id'] ?? 0) === $id) {
        $indice = $i;
        break;
    }
}

if ($indice === null) {
    header('Location: /cruds/mantenimientos/listar.php?err=' . urlencode('No se encontró la orden #' . $id . '.'));
    exit;
}

$vehiculos = (new Recursos('/vehiculos'))->listar();
$error = '';

$datos = [
    'vehiculo_id' => (int) ($ordenes[$indice]['vehiculo_id'] ?? 0),
    'alcance'     => (string) ($ordenes[$indice]['alcance'] ?? 'lote'),
    'placa'       => (string) ($ordenes[$indice]['placa'] ?? ''),
    'placas'      => is_array($ordenes[$indice]['placas'] ?? null) ? $ordenes[$indice]['placas'] : [],
    'fecha'       => (string) ($ordenes[$indice]['fecha'] ?? date('Y-m-d')),
    'detalle'     => (string) ($ordenes[$indice]['detalle'] ?? ''),
    'costo'       => (string) max(0.0, (float) ($ordenes[$indice]['costo'] ?? 0)),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $vehiculoId = (int) ($_POST['vehiculo_id'] ?? 0);
    $fecha = trim((string) ($_POST['fecha'] ?? ''));
    $detalle = trim((string) ($_POST['detalle'] ?? ''));
    $costoRaw = trim((string) ($_POST['costo'] ?? '0'));

    $datos['vehiculo_id'] = $vehiculoId;
    $datos['fecha']       = $fecha;
    $datos['detalle']     = $detalle;
    $datos['costo']       = $costoRaw;

    if ($vehiculoId <= 0) {
        $error = 'Debes seleccionar un vehículo válido.';
    } elseif ($fecha === '') {
        $error = 'La fecha es obligatoria.';
    } elseif ($detalle === '') {
        $error = 'El detalle del mantenimiento es obligatorio.';
    } elseif (!is_numeric($costoRaw) || (float) $costoRaw < 0) {
        $error = 'El costo no puede ser un número negativo.';
    } else {
        $ordenes[$indice] = [
            'id'          => $id,
            'vehiculo_id' => $vehiculoId,
            'alcance'     => $datos['alcance'],
            'placa'       => $datos['placa'],
            'placas'      => $datos['placas'],
            'fecha'       => $fecha,
            'detalle'     => $detalle,
            'costo'       => round((float) $costoRaw, 2),
        ];

        file_put_contents($archivoOrdenes, json_encode(array_values($ordenes), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        header('Location: /cruds/mantenimientos/listar.php?msg=' . urlencode('Orden #' . $id . ' actualizada correctamente.'));
        exit;
    }
}

$tituloPagina = 'Editar Mantenimiento #' . $id . ' — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Editar Mantenimiento #<?= e($id) ?></h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" action="/cruds/mantenimientos/editar.php?id=<?= e($id) ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">

            <label>Vehículo</label>
            <select name="vehiculo_id" required>
                <option value="">Seleccione un vehículo...</option>
                <?php foreach ($vehiculos as $v): ?>
                    <?php $vid = (int) ($v['id'] ?? 0); ?>
                    <option value="<?= e($vid) ?>" <?= (int) $datos['vehiculo_id'] === $vid ? 'selected' : '' ?>>
                        #<?= e($vid) ?> — <?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?> (Stock: <?= e($v['stock_total'] ?? 0) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Alcance asignado</label>
            <input
                type="text"
                value="<?= e($datos['alcance'] === 'placa' ? ('Placa: ' . $datos['placa']) : 'Lote completo') ?>"
                disabled
            >

            <label>Fecha</label>
            <input type="date" name="fecha" value="<?= e($datos['fecha']) ?>" required>

            <label>Detalle del mantenimiento</label>
            <input type="text" name="detalle" value="<?= e($datos['detalle']) ?>" required>

            <label>Costo ($)</label>
            <input type="number" step="0.01" min="0" name="costo" value="<?= e($datos['costo']) ?>" required>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar Cambios</button>
                <a href="/cruds/mantenimientos/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>