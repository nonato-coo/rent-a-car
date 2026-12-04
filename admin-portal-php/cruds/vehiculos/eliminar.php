<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /cruds/vehiculos/listar.php?err=' . urlencode('Método no permitido.'));
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
$placaIngresada = strtoupper(trim((string) ($_POST['placa'] ?? '')));

if ($id <= 0) {
    header('Location: /cruds/vehiculos/listar.php?err=' . urlencode('ID de vehículo no válido.'));
    exit;
}

$servicio = new Recursos('/vehiculos');
$raw = $servicio->obtenerPorId($id);

$vehiculo = null;
if (is_array($raw) && isset($raw['vehiculo']) && is_array($raw['vehiculo'])) {
    $vehiculo = $raw['vehiculo'];
} elseif (is_array($raw) && isset($raw['data']) && is_array($raw['data'])) {
    $vehiculo = $raw['data'];
} elseif (is_array($raw) && !empty($raw)) {
    $vehiculo = $raw;
}

if (!$vehiculo) {
    header('Location: /cruds/vehiculos/listar.php?err=' . urlencode('No se encontró el vehículo #' . $id . '.'));
    exit;
}

$stockActual = max(0, (int) ($vehiculo['stock_total'] ?? 0));
$archivoPlacas = __DIR__ . '/../../data/placas_vehiculos.json';
$mapaPlacas = is_file($archivoPlacas)
    ? (json_decode((string) file_get_contents($archivoPlacas), true) ?: [])
    : [];
$placasLote = is_array($mapaPlacas[(string) $id] ?? null) ? array_values($mapaPlacas[(string) $id]) : [];

// Si se escribió una placa específica y el lote tiene más de 1 unidad, retiramos esa placa y restamos 1 al stock
if ($placaIngresada !== '' && $stockActual > 1) {
    $idx = array_search($placaIngresada, $placasLote, true);
    if ($idx !== false) {
        unset($placasLote[$idx]);
        $placasLote = array_values($placasLote);
    }

    $nuevoStock = $stockActual - 1;
    $payload = [
        'placa'          => $placasLote[0] ?? (string) ($vehiculo['placa'] ?? ('LOT-' . $id)),
        'marca'          => (string) ($vehiculo['marca'] ?? ''),
        'modelo'         => (string) ($vehiculo['modelo'] ?? ''),
        'anio'           => (int) ($vehiculo['anio'] ?? date('Y')),
        'categoria'      => (string) ($vehiculo['categoria'] ?? 'Sedán'),
        'precio_por_dia' => (float) ($vehiculo['precio_por_dia'] ?? 0),
        'stock_total'    => $nuevoStock,
        'habilitado'     => !empty($vehiculo['habilitado']) ? 1 : 0,
    ];

    $res = $servicio->actualizar($id, $payload);
    if ($res['ok']) {
        $dir = dirname($archivoPlacas);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        if (!empty($placasLote)) {
            $mapaPlacas[(string) $id] = $placasLote;
        } else {
            unset($mapaPlacas[(string) $id]);
        }
        file_put_contents($archivoPlacas, json_encode($mapaPlacas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        header('Location: /cruds/vehiculos/listar.php?msg=' . urlencode("Placa {$placaIngresada} dada de baja del lote #{$id}. Stock restante: {$nuevoStock}."));
        exit;
    }

    $err = extraerErrorApi($res['data'], 'No se pudo dar de baja la placa (' . $res['status'] . ').');
    header('Location: /cruds/vehiculos/listar.php?err=' . urlencode($err));
    exit;
}

// Si solo quedaba 1 unidad (o no se indicó placa), eliminar el registro de la API
$res = $servicio->eliminar($id);
if ($res['ok']) {
    if (isset($mapaPlacas[(string) $id])) {
        unset($mapaPlacas[(string) $id]);
        file_put_contents($archivoPlacas, json_encode($mapaPlacas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    $extraPlaca = $placaIngresada !== '' ? " (Placa {$placaIngresada})" : '';
    header('Location: /cruds/vehiculos/listar.php?msg=' . urlencode("Vehículo #{$id}{$extraPlaca} eliminado permanentemente del inventario."));
    exit;
}

$err = extraerErrorApi($res['data'], 'No se pudo eliminar el vehículo (' . $res['status'] . ').');
header('Location: /cruds/vehiculos/listar.php?err=' . urlencode($err));
exit;