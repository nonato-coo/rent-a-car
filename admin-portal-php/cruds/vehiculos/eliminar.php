<?php
declare(strict_types=1);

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
$placaRaw = mb_strtoupper(trim((string) ($_POST['placa'] ?? '')));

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

$dirData = __DIR__ . '/../../data';
if (!is_dir($dirData)) {
    mkdir($dirData, 0777, true);
}

$archivoPlacas = $dirData . '/placas_vehiculos.json';
$mapaPlacas = is_file($archivoPlacas)
    ? (json_decode((string) file_get_contents($archivoPlacas), true) ?: [])
    : [];

$flotaData = leerFlota();
$placasA = is_array($mapaPlacas[(string) $id] ?? null) ? $mapaPlacas[(string) $id] : [];
$placasB = is_array($flotaData['lotes'][(string) $id] ?? null) ? $flotaData['lotes'][(string) $id] : [];

$placasLote = array_values(array_unique(array_filter(array_map(
    static fn($p): string => mb_strtoupper(trim((string) $p)),
    array_merge($placasA, $placasB)
))));

if (empty($placasLote) && !empty($vehiculo['placa']) && !str_starts_with((string) $vehiculo['placa'], 'LOT-')) {
    $placasLote = [mb_strtoupper(trim((string) $vehiculo['placa']))];
}

$archivoBajas = $dirData . '/bajas_vehiculos.json';
$mapaBajas = is_file($archivoBajas)
    ? (json_decode((string) file_get_contents($archivoBajas), true) ?: [])
    : [];
$bajasActuales = max(0, (int) ($mapaBajas[(string) $id] ?? 0));

$stockApi = max(0, (int) ($vehiculo['stock_total'] ?? 0));
$stockActual = max(0, $stockApi - $bajasActuales);

$placasSolicitadas = array_values(array_unique(array_filter(
    array_map(static fn(string $p): string => mb_strtoupper(trim($p)), explode(',', $placaRaw)),
    static fn(string $p): bool => $p !== ''
)));

if (!empty($placasSolicitadas) && !empty($placasLote)) {
    $noPertenecen = array_values(array_diff($placasSolicitadas, $placasLote));
    if (!empty($noPertenecen)) {
        $listaErr = implode(', ', $noPertenecen);
        header('Location: /cruds/vehiculos/listar.php?err=' . urlencode("La(s) placa(s) {$listaErr} no pertenecen al lote #{$id}."));
        exit;
    }
}

$cantBaja = !empty($placasSolicitadas) ? count($placasSolicitadas) : 1;

if ($stockActual > $cantBaja) {
    if (!empty($placasSolicitadas)) {
        $placasLote = array_values(array_diff($placasLote, $placasSolicitadas));
    }

    $nuevoStock = $stockActual - $cantBaja;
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

    $servicio->actualizar($id, $payload);

    $mapaBajas[(string) $id] = $bajasActuales + $cantBaja;
    file_put_contents($archivoBajas, json_encode($mapaBajas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    if (!empty($placasLote)) {
        $mapaPlacas[(string) $id] = $placasLote;
        $flotaData['lotes'][(string) $id] = $placasLote;
    } else {
        unset($mapaPlacas[(string) $id], $flotaData['lotes'][(string) $id]);
    }
    file_put_contents($archivoPlacas, json_encode($mapaPlacas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    guardarFlota($flotaData);

    $textoPlacas = !empty($placasSolicitadas) ? implode(', ', $placasSolicitadas) : 'unidad';
    header('Location: /cruds/vehiculos/listar.php?msg=' . urlencode("Baja aplicada ({$textoPlacas}) en el lote #{$id}. Stock restante: {$nuevoStock}."));
    exit;
}

$res = $servicio->eliminar($id);
if ($res['ok']) {
    unset($mapaPlacas[(string) $id], $mapaBajas[(string) $id], $flotaData['lotes'][(string) $id]);
    file_put_contents($archivoPlacas, json_encode($mapaPlacas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    file_put_contents($archivoBajas, json_encode($mapaBajas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    guardarFlota($flotaData);

    $extraPlaca = !empty($placasSolicitadas) ? ' (' . implode(', ', $placasSolicitadas) . ')' : '';
    header('Location: /cruds/vehiculos/listar.php?msg=' . urlencode("Vehículo #{$id}{$extraPlaca} eliminado permanentemente del inventario."));
    exit;
}

$err = extraerErrorApi($res['data'], 'No se pudo eliminar el vehículo (' . $res['status'] . ').');
header('Location: /cruds/vehiculos/listar.php?err=' . urlencode($err));
exit;