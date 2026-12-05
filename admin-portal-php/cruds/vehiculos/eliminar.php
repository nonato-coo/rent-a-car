<?php
declare(strict_types=1);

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
$res = $servicio->eliminar($id);

if ($res['ok']) {
    header('Location: /cruds/vehiculos/listar.php?msg=' .
        urlencode('Vehículo eliminado correctamente.'));
    exit;
}

$error = extraerErrorApi(
    $res['data'],
    'No se pudo eliminar el vehículo (' . $res['status'] . ').'
);

header('Location: /cruds/vehiculos/listar.php?err=' . urlencode($error));
exit;