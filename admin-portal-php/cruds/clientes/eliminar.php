<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';

Auth::requerirLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /cruds/clientes/listar.php');
    exit;
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: /cruds/clientes/listar.php?err=' . urlencode('ID de cliente inválido.'));
    exit;
}

try {
    $servicioClientes = new Recursos('/clientes');
    $servicioClientes->eliminar($id);
    header('Location: /cruds/clientes/listar.php?msg=' . urlencode('Cliente eliminado correctamente.'));
    exit;
} catch (Throwable $e) {
    header('Location: /cruds/clientes/listar.php?err=' . urlencode($e->getMessage()));
    exit;
}