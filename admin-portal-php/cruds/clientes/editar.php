<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
if ($id <= 0) {
    header('Location: /cruds/clientes/listar.php?err=' . urlencode('ID de cliente no válido.'));
    exit;
}

$extraerLista = static function ($raw, string $clave): array {
    if (is_array($raw) && isset($raw[$clave]) && is_array($raw[$clave])) {
        return $raw[$clave];
    }
    if (is_array($raw) && isset($raw['data']) && is_array($raw['data'])) {
        return $raw['data'];
    }
    return is_array($raw) ? $raw : [];
};

$servicio = new Recursos('/clientes');
$listaClientes = $extraerLista($servicio->listar(), 'clientes');
$encontrados = array_values($servicio->filtrar(
    $listaClientes,
    fn(array $c): bool => (int) ($c['id'] ?? 0) === $id
));
$clienteActual = $encontrados[0] ?? null;

if (!$clienteActual) {
    header('Location: /cruds/clientes/listar.php?err=' . urlencode('No se encontró el cliente #' . $id));
    exit;
}

$error = '';
$datos = [
    'nombre'    => (string) ($clienteActual['nombre'] ?? ''),
    'email'     => (string) ($clienteActual['email'] ?? $clienteActual['correo'] ?? ''),
    'telefono'  => (string) ($clienteActual['telefono'] ?? ''),
    'direccion' => (string) ($clienteActual['direccion'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = [
        'nombre'    => trim((string) ($_POST['nombre'] ?? '')),
        'email'     => trim((string) ($_POST['email'] ?? '')),
        'telefono'  => trim((string) ($_POST['telefono'] ?? '')),
        'direccion' => trim((string) ($_POST['direccion'] ?? '')),
    ];

    if ($datos['nombre'] === '' || $datos['email'] === '' || $datos['telefono'] === '' || $datos['direccion'] === '') {
        $error = 'Todos los campos son obligatorios.';
    } else {
        $res = $servicio->actualizar($id, $datos);
        if (!empty($res['ok'])) {
            // Sincronizar también nombre y correo en /usuarios para que coincidan ambas tablas
            $servicioUsuarios = new Recursos('/usuarios');
            $listaUsuarios = $extraerLista($servicioUsuarios->listar(), 'usuarios');
            $correoAnterior = strtolower(trim((string) ($clienteActual['email'] ?? $clienteActual['correo'] ?? $datos['email'])));

            foreach ($listaUsuarios as $u) {
                if (is_array($u) && strtolower(trim((string) ($u['email'] ?? $u['correo'] ?? ''))) === $correoAnterior) {
                    $uid = (int) ($u['id'] ?? 0);
                    if ($uid > 0) {
                        $servicioUsuarios->actualizar($uid, [
                            'nombre' => $datos['nombre'],
                            'email'  => $datos['email'],
                            'rol'    => (string) ($u['rol'] ?? 'cliente'),
                        ]);
                    }
                    break;
                }
            }

            header('Location: /cruds/clientes/listar.php?msg=' . urlencode('Cliente actualizado correctamente.'));
            exit;
        }
        $error = extraerErrorApi($res['data'] ?? null, 'Error al actualizar cliente (' . ($res['status'] ?? 0) . ').');
    }
}

$tituloPagina = 'Editar Cliente #' . $id . ' — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Editar Cliente #<?= e($id) ?></h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" action="/cruds/clientes/editar.php?id=<?= e($id) ?>" autocomplete="off">
            <input type="hidden" name="id" value="<?= e($id) ?>">

            <label>Nombre completo</label>
            <input type="text" name="nombre" value="<?= e($datos['nombre']) ?>" required>

            <label>Correo electrónico</label>
            <input type="email" name="email" value="<?= e($datos['email']) ?>" required>

            <label>Teléfono</label>
            <input type="text" name="telefono" value="<?= e($datos['telefono']) ?>" required>

            <label>Dirección</label>
            <input type="text" name="direccion" value="<?= e($datos['direccion']) ?>" required>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn btn-warn">Guardar Cambios</button>
                <a href="/cruds/clientes/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>