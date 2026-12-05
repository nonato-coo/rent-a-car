<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /cruds/vehiculos/listar.php?err=' .
        urlencode('Método no permitido.'));
    exit;
}

$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    header('Location: /cruds/vehiculos/listar.php?err=' .
        urlencode('ID de vehículo no válido.'));
    exit;
}

$servicio = new Recursos('/vehiculos');

$res = $servicio->actualizar($id, [
    'habilitado' => 0,
]);

if ($res['ok']) {
    header('Location: /cruds/vehiculos/listar.php?msg=' .
        urlencode("El lote #{$id} fue deshabilitado correctamente."));
    exit;
}

$error = extraerErrorApi(
    $res['data'],
    'No se pudo deshabilitar el lote (' . $res['status'] . ').'
);

header('Location: /cruds/vehiculos/listar.php?err=' . urlencode($error));
exit;