<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$extraerLista = static function ($raw, string $clave): array {
    if (is_array($raw) && isset($raw[$clave]) && is_array($raw[$clave])) {
        return $raw[$clave];
    }
    if (is_array($raw) && isset($raw['data']) && is_array($raw['data'])) {
        return $raw['data'];
    }
    return is_array($raw) ? $raw : [];
};

$rolInicial = strtolower(trim((string) ($_GET['rol'] ?? 'admin')));
if (!in_array($rolInicial, ['admin', 'cliente'], true)) {
    $rolInicial = 'admin';
}

$error = '';
$datos = [
    'nombre'    => '',
    'email'     => '',
    'rol'       => $rolInicial,
    'telefono'  => '',
    'direccion' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos['nombre']    = trim((string) ($_POST['nombre'] ?? ''));
    $datos['email']     = trim((string) ($_POST['email'] ?? ''));
    $password           = (string) ($_POST['password'] ?? '');
    $rol                = strtolower(trim((string) ($_POST['rol'] ?? 'admin')));
    $datos['rol']       = in_array($rol, ['admin', 'cliente'], true) ? $rol : 'admin';
    $datos['telefono']  = trim((string) ($_POST['telefono'] ?? ''));
    $datos['direccion'] = trim((string) ($_POST['direccion'] ?? ''));

    if ($datos['nombre'] === '' || $datos['email'] === '' || trim($password) === '') {
        $error = 'Nombre, correo y contraseña son obligatorios.';
    } elseif ($datos['rol'] === 'cliente' && ($datos['telefono'] === '' || $datos['direccion'] === '')) {
        $error = 'Para registrar un Cliente debes completar Teléfono y Dirección.';
    } else {
        $payload = [
            'nombre'   => $datos['nombre'],
            'email'    => $datos['email'],
            'password' => $password,
            'rol'      => $datos['rol'],
        ];

        if ($datos['rol'] === 'cliente') {
            $payload['telefono']  = $datos['telefono'];
            $payload['direccion'] = $datos['direccion'];
        }

        $servicioRegistro = new Recursos('/registro');
        $res = $servicioRegistro->crear($payload);

        if (!empty($res['ok'])) {
            // Si se eligió Administrador, verificamos/forzamos rol = 'admin' en /usuarios
            if ($datos['rol'] === 'admin') {
                $servicioUsuarios = new Recursos('/usuarios');
                $dataResp = $res['data'] ?? [];
                $nuevoId = (int) ($dataResp['usuario_id'] ?? $dataResp['id'] ?? ($dataResp['usuario']['id'] ?? 0));

                // Si /registro no devolvió el ID directo, lo buscamos por email en /usuarios
                if ($nuevoId <= 0) {
                    $listaUsuarios = $extraerLista($servicioUsuarios->listar(), 'usuarios');
                    $emailBuscado = strtolower($datos['email']);
                    $match = array_values($servicioUsuarios->filtrar(
                        $listaUsuarios,
                        fn(array $u): bool => strtolower(trim((string) ($u['email'] ?? $u['correo'] ?? ''))) === $emailBuscado
                    ));
                    if (!empty($match)) {
                        $nuevoId = (int) ($match[0]['id'] ?? 0);
                    }
                }

                if ($nuevoId > 0) {
                    $servicioUsuarios->actualizar($nuevoId, [
                        'nombre' => $datos['nombre'],
                        'email'  => $datos['email'],
                        'rol'    => 'admin',
                    ]);
                }

                header('Location: /cruds/usuarios/listar.php?msg=' . urlencode('Administrador registrado correctamente.'));
                exit;
            }

            // Si se eligió Cliente, redirigimos a Clientes con confirmación
            header('Location: /cruds/clientes/listar.php?msg=' . urlencode('Cliente registrado correctamente (también visible en Usuarios).'));
            exit;
        }

        $error = extraerErrorApi($res['data'] ?? null, 'Error al registrar usuario (' . ($res['status'] ?? 0) . ').');
    }
}

$tituloPagina = 'Nuevo Usuario — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Nuevo Usuario</h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" action="/cruds/usuarios/crear.php" autocomplete="off">
            <label>Tipo de Rol</label>
            <select name="rol" id="selectRol" required onchange="toggleCamposCliente()">
                <option value="admin" <?= $datos['rol'] === 'admin' ? 'selected' : '' ?>>Administrador</option>
                <option value="cliente" <?= $datos['rol'] === 'cliente' ? 'selected' : '' ?>>Cliente</option>
            </select>
            <small class="hint" id="hintRol">
                Si eliges <strong>Cliente</strong>, se pedirán teléfono y dirección y se creará también su ficha en Clientes.
            </small>

            <label>Nombre completo</label>
            <input type="text" name="nombre" value="<?= e($datos['nombre']) ?>" required>

            <label>Correo electrónico</label>
            <input type="email" name="email" value="<?= e($datos['email']) ?>" required>

            <label>Contraseña</label>
            <input type="password" name="password" autocomplete="new-password" required>

            <div id="bloqueCliente" style="display: <?= $datos['rol'] === 'cliente' ? 'block' : 'none' ?>;">
                <label>Teléfono (Cliente)</label>
                <input type="text" name="telefono" id="inputTelefono" value="<?= e($datos['telefono']) ?>" placeholder="Ej. 9988-7766">

                <label>Dirección (Cliente)</label>
                <input type="text" name="direccion" id="inputDireccion" value="<?= e($datos['direccion']) ?>" placeholder="Ej. Col. Kennedy, Tegucigalpa">
            </div>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar Usuario</button>
                <a href="/cruds/usuarios/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<script>
function toggleCamposCliente() {
    const rol = document.getElementById('selectRol').value;
    const bloque = document.getElementById('bloqueCliente');
    const tel = document.getElementById('inputTelefono');
    const dir = document.getElementById('inputDireccion');

    if (rol === 'cliente') {
        bloque.style.display = 'block';
        tel.required = true;
        dir.required = true;
    } else {
        bloque.style.display = 'none';
        tel.required = false;
        dir.required = false;
    }
}
toggleCamposCliente();
</script>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>