
<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /cruds/pagos/listar.php');
    exit;
}

$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    header(
        'Location: /cruds/pagos/listar.php?err=' .
        urlencode('ID de pago no válido.')
    );
    exit;
}

$servicio = new Recursos('/pagos');
$res = $servicio->eliminar($id);

if ($res['ok']) {
    header(
        'Location: /cruds/pagos/listar.php?msg=' .
        urlencode('Pago eliminado correctamente.')
    );
    exit;
}

$error = extraerErrorApi(
    $res['data'] ?? null,
    'No se pudo eliminar el pago (' . $res['status'] . ').'
);

header(
    'Location: /cruds/pagos/listar.php?err=' . urlencode($error)
);
exit;