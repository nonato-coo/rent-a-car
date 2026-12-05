<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /cruds/mantenimientos/listar.php?err=' . urlencode('Método no permitido para eliminar.'));
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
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

$restantes = array_values(array_filter(
    $ordenes,
    fn(array $o): bool => (int) ($o['id'] ?? 0) !== $id
));

if (count($restantes) === count($ordenes)) {
    header('Location: /cruds/mantenimientos/listar.php?err=' . urlencode('No se encontró la orden #' . $id . '.'));
    exit;
}

file_put_contents($archivoOrdenes, json_encode($restantes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

$flotaData = leerFlota();
foreach ($flotaData['mantenimientos'] as $clave => $info) {
    if (
        (int) ($info['orden_id'] ?? 0) === $id ||
        (string) $clave === (string) $id ||
        str_starts_with((string) $clave, $id . '_')
    ) {
        unset($flotaData['mantenimientos'][$clave]);
    }
}
guardarFlota($flotaData);

header('Location: /cruds/mantenimientos/listar.php?msg=' . urlencode('Orden #' . $id . ' eliminada y unidades liberadas al inventario.'));
exit;