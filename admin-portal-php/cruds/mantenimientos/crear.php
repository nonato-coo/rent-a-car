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

$vehiculos = $extraerLista((new Recursos('/vehiculos'))->listar(), 'vehiculos');
$servicioFacturas = new Recursos('/facturas');

$carpetaData = __DIR__ . '/../../data';
$archivoOrdenes = $carpetaData . '/mantenimientos.json';
$archivoFacturasMant = $carpetaData . '/facturas_mantenimiento.json';

$error = '';
$datos = [
    'vehiculo_id' => '',
    'fecha'       => date('Y-m-d'),
    'detalle'     => '',
    'costo'       => '0.00',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $vehiculoId = (int) ($_POST['vehiculo_id'] ?? 0);
    $fecha = trim($_POST['fecha'] ?? date('Y-m-d'));
    $detalle = trim($_POST['detalle'] ?? '');
    $costoRaw = trim($_POST['costo'] ?? '0');

    $datos = [
        'vehiculo_id' => $vehiculoId,
        'fecha'       => $fecha,
        'detalle'     => $detalle,
        'costo'       => $costoRaw,
    ];

    if ($vehiculoId <= 0) {
        $error = 'Debes seleccionar un vehículo válido.';
    } elseif ($detalle === '') {
        $error = 'El detalle del mantenimiento es obligatorio.';
    } elseif (!is_numeric($costoRaw) || (float) $costoRaw < 0) {
        $error = 'El costo no puede ser un número negativo.';
    } else {
        $costoNum = round((float) $costoRaw, 2);

        if (!is_dir($carpetaData)) {
            mkdir($carpetaData, 0777, true);
        }

        $ordenes = [];
        if (is_file($archivoOrdenes)) {
            $decoded = json_decode((string) file_get_contents($archivoOrdenes), true);
            if (is_array($decoded)) {
                $ordenes = $decoded;
            }
        }

        $siguienteId = count($ordenes) + 1;
        $ordenes[] = [
            'id'          => $siguienteId,
            'vehiculo_id' => $vehiculoId,
            'fecha'       => $fecha,
            'detalle'     => $detalle,
            'costo'       => $costoNum,
        ];

        file_put_contents($archivoOrdenes, json_encode($ordenes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // Facturar mantenimiento si tiene costo mayor a 0
        if ($costoNum > 0) {
            $vehiculoMatch = array_values(array_filter(
                $vehiculos,
                fn(array $v): bool => (int) ($v['id'] ?? 0) === $vehiculoId
            ));
            $nombreVehiculo = trim((string) (($vehiculoMatch[0]['marca'] ?? '') . ' ' . ($vehiculoMatch[0]['modelo'] ?? '')));
            $conceptoFactura = 'Mantenimiento #' . $siguienteId . ($nombreVehiculo !== '' ? ' (' . $nombreVehiculo . ')' : '') . ': ' . $detalle;

            $payloadFactura = [
                'fecha'    => $fecha,
                'concepto' => $conceptoFactura,
                'subtotal' => $costoNum,
                'impuesto' => 0.0,
                'total'    => $costoNum,
                'estado'   => 'pagada',
                'tipo'     => 'mantenimiento',
                'detalles' => [
                    [
                        'descripcion'     => $conceptoFactura,
                        'cantidad'        => 1,
                        'precio_unitario' => $costoNum,
                        'subtotal'        => $costoNum,
                    ],
                ],
            ];

            // Intenta crear en la API si existe /facturas
            $servicioFacturas->crear($payloadFactura);

            // Guarda también registro de factura de mantenimiento para asegurar visualización
            $facturasMant = [];
            if (is_file($archivoFacturasMant)) {
                $decFact = json_decode((string) file_get_contents($archivoFacturasMant), true);
                if (is_array($decFact)) {
                    $facturasMant = $decFact;
                }
            }
            $facturasMant[] = [
                'id'              => count($facturasMant) + 1,
                'numero'          => 'FAC-M-' . str_pad((string) $siguienteId, 4, '0', STR_PAD_LEFT),
                'mantenimiento_id'=> $siguienteId,
                'vehiculo_id'     => $vehiculoId,
                'fecha'           => $fecha,
                'detalle'         => $conceptoFactura,
                'subtotal'        => $costoNum,
                'impuesto'        => 0.0,
                'total'           => $costoNum,
                'estado'          => 'pagada',
            ];
            file_put_contents($archivoFacturasMant, json_encode($facturasMant, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        header('Location: /cruds/mantenimientos/listar.php?msg=' . urlencode('Orden de mantenimiento registrada y facturada correctamente.'));
        exit;
    }
}

$tituloPagina = 'Nuevo Mantenimiento — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Mantenimiento</h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" action="/cruds/mantenimientos/crear.php">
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

            <label>Fecha</label>
            <input type="date" name="fecha" value="<?= e($datos['fecha']) ?>" required>

            <label>Detalle del mantenimiento</label>
            <input type="text" name="detalle" placeholder="Ej. Cambio de aceite y revisión de frenos" value="<?= e($datos['detalle']) ?>" required>

            <label>Costo ($)</label>
            <input type="number" step="0.01" min="0" name="costo" value="<?= e($datos['costo']) ?>" required>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar y Facturar</button>
                <a href="/cruds/mantenimientos/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>