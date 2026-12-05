<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/ApiClient.php';
require_once __DIR__ . '/../../src/Recursos.php';
require_once __DIR__ . '/../../src/Helpers.php';

Auth::requerirLogin();

$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));

if ($id <= 0) {
    header('Location: /cruds/alquileres/listar.php?err=' .
        urlencode('ID de alquiler no válido.'));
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

$servicioAlquileres = new Recursos('/alquileres');

$alquileres = $extraerLista(
    $servicioAlquileres->listar(),
    'alquileres'
);

$clientes = $extraerLista(
    (new Recursos('/clientes'))->listar(),
    'clientes'
);

$vehiculos = $extraerLista(
    (new Recursos('/vehiculos'))->listar(),
    'vehiculos'
);

$coincidencias = array_values(array_filter(
    $alquileres,
    static fn(array $a): bool => (int) ($a['id'] ?? 0) === $id
));

$datos = $coincidencias[0] ?? null;

if (!$datos) {
    header('Location: /cruds/alquileres/listar.php?err=' .
        urlencode('No se encontró el alquiler #' . $id . '.'));
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $estado = trim((string) ($_POST['estado'] ?? 'reservado'));

    $estadosValidos = [
        'reservado',
        'activo',
        'devuelto',
        'cancelado',
    ];

    if (!in_array($estado, $estadosValidos, true)) {
        $error = 'Estado no válido.';
    } else {
        $res = ApiClient::put(
            '/alquileres/' . $id . '/estado',
            ['estado' => $estado]
        );

        if ($res['ok']) {
            header('Location: /cruds/alquileres/listar.php?msg=' .
                urlencode("Estado del alquiler #{$id} actualizado."));
            exit;
        }

        $error = extraerErrorApi(
            $res['data'],
            'Error al actualizar el estado (' . ($res['status'] ?? 0) . ').'
        );
    }

    $datos['estado'] = $estado;
}

$cid = (int) ($datos['cliente_id'] ?? 0);
$vid = (int) ($datos['vehiculo_id'] ?? 0);

$clienteMatch = array_values(array_filter(
    $clientes,
    static fn(array $c): bool => (int) ($c['id'] ?? 0) === $cid
));

$vehiculoMatch = array_values(array_filter(
    $vehiculos,
    static fn(array $v): bool => (int) ($v['id'] ?? 0) === $vid
));

$nombreCliente = $clienteMatch[0]['nombre'] ?? ('Cliente #' . $cid);

$nombreVehiculo = !empty($vehiculoMatch)
    ? trim(
        ($vehiculoMatch[0]['marca'] ?? '') . ' ' .
        ($vehiculoMatch[0]['modelo'] ?? '') . ' (' .
        ($vehiculoMatch[0]['anio'] ?? '') . ')'
    )
    : ('Vehículo #' . $vid);

$tituloPagina = 'Editar Alquiler #' . $id . ' — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Gestionar Alquiler #<?= e($id) ?></h2>

        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= e($error) ?></div>
        <?php endif; ?>

        <div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;padding:1rem;margin-bottom:1.25rem;">
            <p style="margin:0 0 0.4rem 0;">
                <strong>Cliente:</strong> <?= e($nombreCliente) ?>
            </p>

            <p style="margin:0 0 0.4rem 0;">
                <strong>Vehículo:</strong> <?= e($nombreVehiculo) ?>
            </p>

            <p style="margin:0 0 0.4rem 0;">
                <strong>Periodo:</strong>
                <?= e(substr((string) ($datos['fecha_inicio'] ?? ''), 0, 10)) ?>
                al
                <?= e(substr((string) ($datos['fecha_fin'] ?? ''), 0, 10)) ?>
            </p>

            <p style="margin:0;">
                <strong>Total:</strong>
                $<?= e(number_format((float) ($datos['total'] ?? 0), 2)) ?>
            </p>
        </div>

        <form method="POST" action="/cruds/alquileres/editar.php?id=<?= e($id) ?>">
            <input type="hidden" name="id" value="<?= e($id) ?>">

            <label>Estado del alquiler</label>

            <select name="estado" required>
                <?php $estadoActual = strtolower(trim((string) ($datos['estado'] ?? 'reservado'))); ?>

                <option value="reservado" <?= $estadoActual === 'reservado' ? 'selected' : '' ?>>
                    Reservado
                </option>

                <option value="activo" <?= $estadoActual === 'activo' ? 'selected' : '' ?>>
                    Activo / En curso
                </option>

                <option value="devuelto" <?= $estadoActual === 'devuelto' ? 'selected' : '' ?>>
                    Devuelto
                </option>

                <option value="cancelado" <?= $estadoActual === 'cancelado' ? 'selected' : '' ?>>
                    Cancelado
                </option>
            </select>

            <small class="hint">
                Los alquileres reservados y activos ocupan inventario.
                Al devolverlos o cancelarlos, la unidad vuelve a estar disponible
                según las reglas de FastAPI.
            </small>

            <div style="margin-top:1.5rem;display:flex;gap:0.5rem;">
                <button type="submit" class="btn btn-warn">
                    Actualizar Estado
                </button>

                <a href="/cruds/alquileres/listar.php" class="btn btn-sec">
                    Volver
                </a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>