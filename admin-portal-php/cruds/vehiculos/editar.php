<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));

if ($id <= 0) {
    header('Location: /cruds/vehiculos/listar.php?err=' .
        urlencode('ID de vehículo no válido.'));
    exit;
}

$servicio = new Recursos('/vehiculos');
$error = '';

$marcasOpciones = [
    'Toyota', 'Honda', 'Hyundai', 'Ford', 'Chevrolet',
    'Kia', 'Nissan', 'Mazda', 'Volkswagen', 'BMW', 'Mercedes-Benz',
];

$modelosOpciones = [
    'Corolla', 'Yaris', 'Hilux', 'RAV4',
    'Civic', 'CR-V', 'Accord',
    'Elantra', 'Accent', 'Tucson',
    'Ranger', 'Explorer', 'Escape',
    'Spark', 'Onix', 'Captiva',
    'Rio', 'Cerato', 'Sportage',
    'Sentra', 'Versa', 'Frontier',
];

$categoriasOpciones = [
    'Sedán',
    'SUV',
    'Compacto',
    'Pickup',
    'Deportivo',
    'Minivan',
    'Furgoneta / Van',
    'Híbrido / Eléctrico',
];

$datos = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = [
        'marca' => trim((string) ($_POST['marca'] ?? '')),
        'modelo' => trim((string) ($_POST['modelo'] ?? '')),
        'anio' => (int) ($_POST['anio'] ?? date('Y')),
        'categoria' => trim((string) ($_POST['categoria'] ?? 'Sedán')),
        'precio_por_dia' => (float) ($_POST['precio_por_dia'] ?? 0),
        'habilitado' => isset($_POST['habilitado']) ? 1 : 0,
    ];

    if ($datos['marca'] === '' || $datos['modelo'] === '') {
        $error = 'Debes seleccionar una marca y un modelo.';
    } elseif ($datos['precio_por_dia'] <= 0) {
        $error = 'La tarifa por día debe ser mayor a 0.';
    } else {
        $payload = $datos;

        $res = $servicio->actualizar($id, $payload);

        if ($res['ok']) {
            header('Location: /cruds/vehiculos/listar.php?msg=' .
                urlencode('Vehículo actualizado correctamente.'));
            exit;
        }

        $error = extraerErrorApi(
            $res['data'],
            'Error al actualizar vehículo (' . $res['status'] . ').'
        );
    }
} else {
    $raw = $servicio->obtenerPorId($id);

    if (isset($raw['vehiculo']) && is_array($raw['vehiculo'])) {
        $datos = $raw['vehiculo'];
    } elseif (isset($raw['data']) && is_array($raw['data'])) {
        $datos = $raw['data'];
    } else {
        $datos = $raw;
    }

    if (!is_array($datos) || empty($datos)) {
        header('Location: /cruds/vehiculos/listar.php?err=' .
            urlencode('No se encontró el vehículo #' . $id . '.'));
        exit;
    }
}

$tituloPagina = 'Editar Vehículo #' . $id . ' — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Editar Vehículo #<?= e($id) ?></h2>

        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="/cruds/vehiculos/editar.php?id=<?= e($id) ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">

            <label>Marca</label>
            <select name="marca" required>
                <option value="">Seleccione una marca...</option>
                <?php foreach ($marcasOpciones as $m): ?>
                    <option value="<?= e($m) ?>"
                        <?= ($datos['marca'] ?? '') === $m ? 'selected' : '' ?>>
                        <?= e($m) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Modelo</label>
            <select name="modelo" required>
                <option value="">Seleccione un modelo...</option>
                <?php foreach ($modelosOpciones as $mod): ?>
                    <option value="<?= e($mod) ?>"
                        <?= ($datos['modelo'] ?? '') === $mod ? 'selected' : '' ?>>
                        <?= e($mod) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Año</label>
            <input
                type="number"
                name="anio"
                min="1990"
                max="2030"
                value="<?= e($datos['anio'] ?? date('Y')) ?>"
                required
            >

            <label>Categoría</label>
            <select name="categoria" required>
                <?php foreach ($categoriasOpciones as $cat): ?>
                    <option value="<?= e($cat) ?>"
                        <?= ($datos['categoria'] ?? 'Sedán') === $cat ? 'selected' : '' ?>>
                        <?= e($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Tarifa por día ($)</label>
            <input
                type="number"
                step="0.01"
                min="0.01"
                name="precio_por_dia"
                value="<?= e($datos['precio_por_dia'] ?? '') ?>"
                required
            >

            <div style="margin-top:1rem;">
                <label style="display:inline-flex;align-items:center;gap:0.4rem;margin:0;">
                    <input
                        type="checkbox"
                        name="habilitado"
                        value="1"
                        <?= !empty($datos['habilitado']) ? 'checked' : '' ?>
                        style="width:auto;"
                    >
                    Habilitado para alquiler
                </label>
            </div>

            <div style="margin-top:1.5rem;display:flex;gap:0.5rem;">
                <button type="submit" class="btn btn-warn">Guardar Cambios</button>
                <a href="/cruds/vehiculos/listar.php" class="btn btn-sec">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>