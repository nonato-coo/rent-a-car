<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$servicio = new Recursos('/vehiculos');
$error = '';

$datos = [
    'marca' => '',
    'modelo' => '',
    'anio' => (int) date('Y'),
    'categoria' => 'Sedán',
    'precio_por_dia' => '',
    'stock_total' => 1,
    'habilitado' => 1,
];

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = [
        'marca' => trim((string) ($_POST['marca'] ?? '')),
        'modelo' => trim((string) ($_POST['modelo'] ?? '')),
        'anio' => (int) ($_POST['anio'] ?? date('Y')),
        'categoria' => trim((string) ($_POST['categoria'] ?? 'Sedán')),
        'precio_por_dia' => (float) ($_POST['precio_por_dia'] ?? 0),
        'stock_total' => (int) ($_POST['stock_total'] ?? 0),
        'habilitado' => isset($_POST['habilitado']) ? 1 : 0,
    ];

    if ($datos['marca'] === '' || $datos['modelo'] === '') {
        $error = 'Debes seleccionar una marca y un modelo.';
    } elseif ($datos['anio'] < 1990 || $datos['anio'] > (int) date('Y') + 1) {
        $error = 'El año del vehículo no es válido.';
    } elseif ($datos['precio_por_dia'] <= 0) {
        $error = 'La tarifa por día debe ser mayor a 0.';
    } elseif ($datos['stock_total'] < 0) {
        $error = 'El stock no puede ser negativo.';
    } else {
        // No se envía una placa: FastAPI genera el identificador interno.
        $res = $servicio->crear($datos);

        if ($res['ok']) {
            header('Location: /cruds/vehiculos/listar.php?msg=' .
                urlencode('Lote registrado correctamente.'));
            exit;
        }

        $error = extraerErrorApi(
            $res['data'],
            'Error al registrar el lote (' . $res['status'] . ').'
        );
    }
}

$tituloPagina = 'Nuevo Lote — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Lote de Vehículos</h2>

        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="/cruds/vehiculos/crear.php">
            <label>Marca</label>
            <select name="marca" required>
                <option value="">Seleccione una marca...</option>
                <?php foreach ($marcasOpciones as $marca): ?>
                    <option value="<?= e($marca) ?>"
                        <?= $datos['marca'] === $marca ? 'selected' : '' ?>>
                        <?= e($marca) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Modelo</label>
            <select name="modelo" required>
                <option value="">Seleccione un modelo...</option>
                <?php foreach ($modelosOpciones as $modelo): ?>
                    <option value="<?= e($modelo) ?>"
                        <?= $datos['modelo'] === $modelo ? 'selected' : '' ?>>
                        <?= e($modelo) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Año</label>
            <input
                type="number"
                name="anio"
                min="1990"
                max="<?= e((int) date('Y') + 1) ?>"
                value="<?= e($datos['anio']) ?>"
                required
            >

            <label>Categoría</label>
            <select name="categoria" required>
                <?php foreach ($categoriasOpciones as $categoria): ?>
                    <option value="<?= e($categoria) ?>"
                        <?= $datos['categoria'] === $categoria ? 'selected' : '' ?>>
                        <?= e($categoria) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Tarifa por día ($)</label>
            <input
                type="number"
                step="0.01"
                min="0.01"
                name="precio_por_dia"
                value="<?= e($datos['precio_por_dia']) ?>"
                required
            >

            <label>Stock inicial del lote (unidades)</label>
            <input
                type="number"
                name="stock_total"
                min="0"
                value="<?= e($datos['stock_total']) ?>"
                required
            >

            <small class="hint">
                El stock representa la cantidad de unidades de este modelo.
                Las compras posteriores aumentarán el inventario.
            </small>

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
                <button type="submit" class="btn">Guardar Lote</button>
                <a href="/cruds/vehiculos/listar.php" class="btn btn-sec">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>