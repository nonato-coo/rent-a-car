<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$servicio = new Recursos('/compras');
$recursosVehiculos = new Recursos('/vehiculos');
$vehiculos = $recursosVehiculos->listar();

$vehiculos = is_array($vehiculos) ? $vehiculos : [];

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

$error = '';

$datos = [
    'vehiculo_id' => '',
    'marca' => '',
    'modelo' => '',
    'anio' => (string) date('Y'),
    'categoria' => 'Sedán',
    'precio_por_dia' => '',
    'cantidad' => '1',
    'costo_unitario' => '',
    'proveedor' => 'Proveedor General',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos['vehiculo_id'] = trim((string) ($_POST['vehiculo_id'] ?? ''));
    $datos['marca'] = trim((string) ($_POST['marca'] ?? ''));
    $datos['modelo'] = trim((string) ($_POST['modelo'] ?? ''));
    $datos['anio'] = trim((string) ($_POST['anio'] ?? date('Y')));
    $datos['categoria'] = trim((string) ($_POST['categoria'] ?? 'Sedán'));
    $datos['precio_por_dia'] = trim((string) ($_POST['precio_por_dia'] ?? ''));
    $datos['cantidad'] = trim((string) ($_POST['cantidad'] ?? '1'));
    $datos['costo_unitario'] = trim((string) ($_POST['costo_unitario'] ?? ''));
    $datos['proveedor'] = trim((string) ($_POST['proveedor'] ?? ''));

    $esNuevoLote = $datos['vehiculo_id'] === 'nuevo';

    $vehiculoId = $esNuevoLote
        ? 0
        : filter_var($datos['vehiculo_id'], FILTER_VALIDATE_INT);

    $cantidadNum = filter_var($datos['cantidad'], FILTER_VALIDATE_INT);
    $costoNum = is_numeric($datos['costo_unitario'])
        ? (float) $datos['costo_unitario']
        : -1;

    $tarifaNum = is_numeric($datos['precio_por_dia'])
        ? (float) $datos['precio_por_dia']
        : 0;

    $anioNum = (int) $datos['anio'];

    if (!$esNuevoLote && ($vehiculoId === false || $vehiculoId <= 0)) {
        $error = 'Debes seleccionar un lote existente o elegir "+ Nuevo vehículo / lote".';
    } elseif ($esNuevoLote && ($datos['marca'] === '' || $datos['modelo'] === '')) {
        $error = 'Para un vehículo nuevo debes elegir marca y modelo.';
    } elseif ($esNuevoLote && $tarifaNum <= 0) {
        $error = 'La tarifa de alquiler por día debe ser mayor a 0.';
    } elseif ($cantidadNum === false || $cantidadNum <= 0) {
        $error = 'La cantidad debe ser un número entero mayor que cero.';
    } elseif ($costoNum <= 0) {
        $error = 'El costo unitario de compra debe ser mayor que cero.';
    } else {
        if ($esNuevoLote) {
            // Guardamos los IDs existentes para identificar el nuevo lote
            // si la respuesta de creación no incluye su ID.s
            $vehiculosAntes = $recursosVehiculos->listar();

            $idsAntes = [];

            foreach ($vehiculosAntes as $item) {
                $idExistente = (int) ($item['id'] ?? 0);

                if ($idExistente > 0) {
                    $idsAntes[$idExistente] = true;
                }
            }

            $nuevoVehiculoPayload = [
                'marca' => $datos['marca'],
                'modelo' => $datos['modelo'],
                'anio' => $anioNum > 1900
                    ? $anioNum
                    : (int) date('Y'),
                'categoria' => $datos['categoria'] !== ''
                    ? $datos['categoria']
                    : 'Sedán',
                'precio_por_dia' => round($tarifaNum, 2),
                'stock_total' => 0,
                'habilitado' => 1,
            ];

            $resVehiculo = $recursosVehiculos->crear(
                $nuevoVehiculoPayload
            );

            if (!$resVehiculo['ok']) {
                $error = extraerErrorApi(
                    $resVehiculo['data'],
                    'No se pudo registrar el nuevo vehículo.'
                );
            } else {
                $dataV = $resVehiculo['data'] ?? [];

                $vehiculoId = (int) (
                    $dataV['id']
                    ?? $dataV['vehiculo']['id']
                    ?? $dataV['data']['id']
                    ?? 0
                );

                // Respaldo: buscamos el ID nuevo desde la API.
                if ($vehiculoId <= 0) {
                    $listaActual = $recursosVehiculos->listar();

                    foreach (array_reverse($listaActual) as $item) {
                        $idActual = (int) ($item['id'] ?? 0);

                        if (
                            $idActual > 0
                            && !isset($idsAntes[$idActual])
                            && ($item['marca'] ?? '') === $datos['marca']
                            && ($item['modelo'] ?? '') === $datos['modelo']
                        ) {
                            $vehiculoId = $idActual;
                            break;
                        }
                    }
                }

                if ($vehiculoId <= 0) {
                    $error = 'La API creó el vehículo, pero no se pudo obtener su ID.';
                }
            }
}

        if ($error === '') {
            $payload = [
                'vehiculo_id' => $vehiculoId,
                'cantidad' => $cantidadNum,
                'costo_unitario' => round($costoNum, 2),
                'proveedor' => $datos['proveedor'] !== ''
                    ? $datos['proveedor']
                    : 'Proveedor General',
            ];

            $res = $servicio->crear($payload);

            if (!$res['ok']) {
                $error = extraerErrorApi(
                    $res['data'],
                    'No se pudo registrar la compra (' . $res['status'] . ').'
                );
            } else {
                $msg = $esNuevoLote
                    ? "Nuevo lote creado (#{$vehiculoId}) y compra registrada (+{$cantidadNum} unidad/es)."
                    : "Compra registrada y stock actualizado (+{$cantidadNum} unidad/es).";

                header('Location: /cruds/compras/listar.php?msg=' . urlencode($msg));
                exit;
            }
        }
    }
}

$tituloPagina = 'Registrar Compra — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <?php if ($error !== ''): ?>
        <div class="alert-err"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <h2 style="margin-top:0;">Registrar Compra de Vehículos</h2>

        <form method="POST" action="/cruds/compras/crear.php">
            <label for="vehiculo_id">Vehículo / Lote de flota</label>

            <select
                id="vehiculo_id"
                name="vehiculo_id"
                onchange="toggleNuevoVehiculo()"
                required
            >
                <option value="">
                    Seleccione un lote existente o cree uno nuevo...
                </option>

                <option
                    value="nuevo"
                    <?= $datos['vehiculo_id'] === 'nuevo' ? 'selected' : '' ?>
                >
                    + Nuevo vehículo / lote
                </option>

                <?php foreach ($vehiculos as $v): ?>
                    <?php $vid = (int) ($v['id'] ?? 0); ?>

                    <option
                        value="<?= e($vid) ?>"
                        <?= $datos['vehiculo_id'] === (string) $vid ? 'selected' : '' ?>
                    >
                        #<?= e($vid) ?> —
                        <?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '') . ' (' . ($v['anio'] ?? '') . ')') ?>
                        (Stock actual: <?= e($v['stock_total'] ?? 0) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <small class="hint">
                Puedes sumar unidades a un lote existente o registrar un vehículo nuevo.
            </small>

            <div
                id="bloque-nuevo-vehiculo"
                style="display:<?= $datos['vehiculo_id'] === 'nuevo' ? 'block' : 'none' ?>;background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;padding:1rem;margin-top:0.75rem;"
            >
                <strong style="display:block;margin-bottom:0.5rem;">
                    Datos del nuevo vehículo
                </strong>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.75rem;">
                    <div>
                        <label for="marca">Marca</label>
                        <select id="marca" name="marca">
                            <option value="">Seleccione marca...</option>

                            <?php foreach ($marcasOpciones as $m): ?>
                                <option
                                    value="<?= e($m) ?>"
                                    <?= $datos['marca'] === $m ? 'selected' : '' ?>
                                >
                                    <?= e($m) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="modelo">Modelo</label>
                        <select id="modelo" name="modelo">
                            <option value="">Seleccione modelo...</option>

                            <?php foreach ($modelosOpciones as $mod): ?>
                                <option
                                    value="<?= e($mod) ?>"
                                    <?= $datos['modelo'] === $mod ? 'selected' : '' ?>
                                >
                                    <?= e($mod) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:0.75rem;">
                    <div>
                        <label for="anio">Año</label>
                        <input
                            type="number"
                            id="anio"
                            name="anio"
                            min="1990"
                            max="2030"
                            value="<?= e($datos['anio']) ?>"
                        >
                    </div>

                    <div>
                        <label for="categoria">Categoría</label>
                        <select id="categoria" name="categoria">
                            <?php foreach ($categoriasOpciones as $cat): ?>
                                <option
                                    value="<?= e($cat) ?>"
                                    <?= $datos['categoria'] === $cat ? 'selected' : '' ?>
                                >
                                    <?= e($cat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="precio_por_dia">Tarifa alquiler/día ($)</label>
                        <input
                            type="number"
                            id="precio_por_dia"
                            name="precio_por_dia"
                            step="0.01"
                            min="0.01"
                            value="<?= e($datos['precio_por_dia']) ?>"
                        >
                    </div>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                <div>
                    <label for="cantidad">Cantidad de unidades</label>
                    <input
                        type="number"
                        id="cantidad"
                        name="cantidad"
                        min="1"
                        step="1"
                        value="<?= e($datos['cantidad']) ?>"
                        required
                    >
                </div>

                <div>
                    <label for="costo_unitario">Costo unitario de compra ($)</label>
                    <input
                        type="number"
                        id="costo_unitario"
                        name="costo_unitario"
                        min="0.01"
                        step="0.01"
                        value="<?= e($datos['costo_unitario']) ?>"
                        required
                    >
                </div>
            </div>

            <label for="proveedor">Proveedor</label>
            <input
                type="text"
                id="proveedor"
                name="proveedor"
                value="<?= e($datos['proveedor']) ?>"
                placeholder="Proveedor General"
            >

            <div style="display:flex;gap:0.6rem;margin-top:1.5rem;">
                <button type="submit" class="btn">Guardar Compra</button>

                <a href="/cruds/compras/listar.php" class="btn btn-sec">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</div>

<script>
function toggleNuevoVehiculo() {
    const select = document.getElementById('vehiculo_id');
    const bloque = document.getElementById('bloque-nuevo-vehiculo');

    bloque.style.display = select.value === 'nuevo' ? 'block' : 'none';
}
</script>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>