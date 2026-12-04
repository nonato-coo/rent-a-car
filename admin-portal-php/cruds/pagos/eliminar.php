<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id > 0) {
        $servicio = new Recursos('/pagos');
        $res = $servicio->eliminar($id);

        $archivoConfirmados = __DIR__ . '/../../data/pagos_confirmados.json';
        if (is_file($archivoConfirmados)) {
            $lista = json_decode((string) file_get_contents($archivoConfirmados), true) ?: [];
            $filtrada = array_values(array_filter(
                $lista,
                static fn(array $p): bool => (int) ($p['id'] ?? 0) !== $id
            ));
            file_put_contents($archivoConfirmados, json_encode($filtrada, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        if ($res['ok']) {
            header('Location: /cruds/pagos/listar.php?msg=' . urlencode('Pago eliminado correctamente.'));
            exit;
        }
        $err = extraerErrorApi($res['data'], 'No se pudo eliminar el pago (' . $res['status'] . ').');
        header('Location: /cruds/pagos/listar.php?err=' . urlencode($err));
        exit;
    }
}
header('Location: /cruds/pagos/listar.php');
exit;