<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$servicio = new Recursos('/vehiculos');
$error = '';
$placasTexto = '';

$datos = [
    'marca'          => '',
    'modelo'         => '',
    'anio'           => (int) date('Y'),
    'categoria'      => 'Sedán',
    'precio_por_dia' => '',
    'stock_total'    => 1,
    'habilitado'     => 1,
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
    $placasTexto = mb_strtoupper(trim((string) ($_POST['placas'] ?? '')));

    $datos = [
        'marca'          => trim((string) ($_POST['marca'] ?? '')),
        'modelo'         => trim((string) ($_POST['modelo'] ?? '')),
        'anio'           => (int) ($_POST['anio'] ?? date('Y')),
        'categoria'      => trim((string) ($_POST['categoria'] ?? 'Sedán')),
        'precio_por_dia' => (float) ($_POST['precio_por_dia'] ?? 0),
        'stock_total'    => max(0, (int) ($_POST['stock_total'] ?? 0)),
        'habilitado'     => isset($_POST['habilitado']) ? 1 : 0,
    ];

    $partesCrudas = array_values(array_filter(
        array_map(static fn(string $p): string => mb_strtoupper(trim($p)), explode(',', $placasTexto)),
        static fn(string $p): bool => $p !== ''
    ));
    $placasArray = array_values(array_unique($partesCrudas));

    if ($datos['marca'] === '' || $datos['modelo'] === '') {
        $error = 'Debes seleccionar una marca y un modelo.';
    } elseif ($datos['precio_por_dia'] <= 0) {
        $error = 'La tarifa por día debe ser mayor a 0.';
    } elseif (count($partesCrudas) !== count($placasArray)) {
        $error = 'Hay placas duplicadas en la lista. Cada unidad debe tener una placa distinta.';
    } elseif ($datos['stock_total'] > 0 && count($placasArray) !== $datos['stock_total']) {
        $error = 'Debes ingresar exactamente ' . $datos['stock_total'] . ' placa(s) individual(es), una por cada unidad del lote.';
    } else {
        $placaBase = $placasArray[0] ?? ('LOT-' . time());
        $payload = $datos + [
            'placa' => $placaBase,
        ];

        $res = $servicio->crear($payload);
        if ($res['ok']) {
            $dataResp = $res['data'] ?? [];
            $nuevoId = (int) ($dataResp['id'] ?? $dataResp['vehiculo']['id'] ?? $dataResp['data']['id'] ?? 0);

            if ($nuevoId <= 0) {
                $listaRaw = $servicio->listar();
                $lista = is_array($listaRaw['vehiculos'] ?? null) ? $listaRaw['vehiculos'] : (is_array($listaRaw) ? $listaRaw : []);
                foreach (array_reverse($lista) as $item) {
                    if (($item['placa'] ?? '') === $placaBase) {
                        $nuevoId = (int) ($item['id'] ?? 0);
                        break;
                    }
                }
            }

            if ($nuevoId > 0 && !empty($placasArray)) {
                registrarPlacasLote($nuevoId, $placasArray, true);

                $dir = __DIR__ . '/../../data';
                if (!is_dir($dir)) {
                    mkdir($dir, 0777, true);
                }
                $archivoPlacas = $dir . '/placas_vehiculos.json';
                $mapa = is_file($archivoPlacas)
                    ? (json_decode((string) file_get_contents($archivoPlacas), true) ?: [])
                    : [];

                $mapa[(string) $nuevoId] = $placasArray;
                file_put_contents($archivoPlacas, json_encode($mapa, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }

            header('Location: /cruds/vehiculos/listar.php?msg=' . urlencode('Lote de vehículos registrado en el inventario.'));
            exit;
        }

        $error = extraerErrorApi($res['data'], 'Error al crear vehículo (' . $res['status'] . ').');
    }
}

$tituloPagina = 'Nuevo Vehículo — Rent a Car';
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
                <?php foreach ($marcasOpciones as $m): ?>
                    <option value="<?= e($m) ?>" <?= $datos['marca'] === $m ? 'selected' : '' ?>>
                        <?= e($m) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Modelo</label>
            <select name="modelo" required>
                <option value="">Seleccione un modelo...</option>
                <?php foreach ($modelosOpciones as $mod): ?>
                    <option value="<?= e($mod) ?>" <?= $datos['modelo'] === $mod ? 'selected' : '' ?>>
                        <?= e($mod) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Año</label>
            <input type="number" name="anio" min="1990" max="2030" value="<?= e($datos['anio']) ?>" required>

            <label>Categoría</label>
            <select name="categoria" required>
                <?php foreach ($categoriasOpciones as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $datos['categoria'] === $cat ? 'selected' : '' ?>>
                        <?= e($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Tarifa por día ($)</label>
            <input type="number" step="0.01" min="0.01" name="precio_por_dia" value="<?= e($datos['precio_por_dia']) ?>" required>

            <label>Stock total (unidades del lote)</label>
            <input type="number" min="0" name="stock_total" value="<?= e($datos['stock_total']) ?>" required>

            <label>Placas individuales (una por cada unidad, separadas por coma)</label>
            <input
                type="text"
                name="placas"
                placeholder="Ej. HAA-1001, HAA-1002, HAA-1003"
                value="<?= e($placasTexto) ?>"
                style="text-transform:uppercase;"
            >
            <small class="hint">La cantidad de placas debe coincidir con el stock total del lote.</small>

            <div style="margin-top: 1rem;">
                <label style="display:inline-flex; align-items:center; gap:0.4rem; margin:0;">
                    <input type="checkbox" name="habilitado" value="1" <?= !empty($datos['habilitado']) ? 'checked' : '' ?> style="width:auto;">
                    Habilitado para alquiler
                </label>
            </div>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar Lote</button>
                <a href="/cruds/vehiculos/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>