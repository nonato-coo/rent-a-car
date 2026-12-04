<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    header('Location: /cruds/clientes/listar.php?err=' . urlencode('ID de cliente inválido.'));
    exit;
}

$servicioClientes = new Recursos('/clientes');
$error = '';
$cliente = null;

try {
    $data = $servicioClientes->obtenerPorId($id);
    if (is_array($data) && isset($data['cliente']) && is_array($data['cliente'])) {
        $cliente = $data['cliente'];
    } elseif (is_array($data) && isset($data['id'])) {
        $cliente = $data;
    } else {
        $todos = $servicioClientes->listar();
        $lista = is_array($todos['clientes'] ?? null) ? $todos['clientes'] : (is_array($todos) ? $todos : []);
        $hallados = array_values(array_filter($lista, fn($item): bool => is_array($item) && (int) ($item['id'] ?? 0) === $id));
        $cliente = $hallados[0] ?? null;
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

if ($cliente === null && $error === '') {
    header('Location: /cruds/clientes/listar.php?err=' . urlencode('Cliente no encontrado.'));
    exit;
}

$nombre    = trim((string) ($_POST['nombre'] ?? $cliente['nombre'] ?? $cliente['nombre_completo'] ?? ''));
$correo    = trim((string) ($_POST['correo'] ?? $cliente['correo'] ?? $cliente['email'] ?? ''));
$telefono  = trim((string) ($_POST['telefono'] ?? $cliente['telefono'] ?? ''));
$direccion = trim((string) ($_POST['direccion'] ?? $cliente['direccion'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($nombre === '') {
        $error = 'El nombre del cliente es obligatorio.';
    } elseif ($correo === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = 'Ingresa un correo electrónico válido.';
    } else {
        try {
            $servicioClientes->actualizar($id, [
                'nombre'    => $nombre,
                'correo'    => $correo,
                'telefono'  => $telefono,
                'direccion' => $direccion,
            ]);
            header('Location: /cruds/clientes/listar.php?msg=' . urlencode('Cliente actualizado correctamente.'));
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

$tituloPagina = 'Editar Cliente — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <div class="header-row" style="margin-bottom:1rem;">
            <h2 style="margin:0;">Editar Cliente #<?= e($id) ?></h2>
            <a href="/cruds/clientes/listar.php" class="btn btn-sec btn-sm">Volver</a>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="/cruds/clientes/editar.php?id=<?= e($id) ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">

            <div style="margin-bottom:0.85rem;">
                <label for="nombre">Nombre completo</label>
                <input type="text" id="nombre" name="nombre" value="<?= e($nombre) ?>" required>
            </div>

            <div style="margin-bottom:0.85rem;">
                <label for="correo">Correo electrónico</label>
                <input type="email" id="correo" name="correo" value="<?= e($correo) ?>" required>
            </div>

            <div style="margin-bottom:0.85rem;">
                <label for="telefono">Teléfono</label>
                <input type="text" id="telefono" name="telefono" value="<?= e($telefono) ?>">
            </div>

            <div style="margin-bottom:1rem;">
                <label for="direccion">Dirección</label>
                <input type="text" id="direccion" name="direccion" value="<?= e($direccion) ?>">
            </div>

            <div style="display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar Cambios</button>
                <a href="/cruds/clientes/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>