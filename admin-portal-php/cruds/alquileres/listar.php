<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/ApiClient.php';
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

// Cambiar el estado de un alquiler.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_estado'])) {
    $idAlquiler = (int) ($_POST['id'] ?? 0);
    $nuevoEstado = trim((string) ($_POST['nuevo_estado'] ?? ''));

    $estadosValidos = [
        'reservado',
        'activo',
        'devuelto',
        'cancelado',
    ];

    if ($idAlquiler > 0 && in_array($nuevoEstado, $estadosValidos, true)) {
        $res = ApiClient::put(
            '/alquileres/' . $idAlquiler . '/estado',
            ['estado' => $nuevoEstado]
        );

        if ($res['ok']) {
            header('Location: /cruds/alquileres/listar.php?msg=' .
                urlencode("Alquiler #{$idAlquiler} actualizado correctamente."));
            exit;
        }

        $error = extraerErrorApi(
            $res['data'],
            'No se pudo cambiar el estado (' . ($res['status'] ?? 0) . ').'
        );

        header('Location: /cruds/alquileres/listar.php?err=' . urlencode($error));
        exit;
    }
}

$servicioAlquileres = new Recursos('/alquileres');
$servicioClientes = new Recursos('/clientes');
$servicioVehiculos = new Recursos('/vehiculos');

$alquileres = $extraerLista($servicioAlquileres->listar(), 'alquileres');
$clientes = $extraerLista($servicioClientes->listar(), 'clientes');
$vehiculos = $extraerLista($servicioVehiculos->listar(), 'vehiculos');

// Mapa de clientes.
$mapaClientes = [];

foreach ($clientes as $cliente) {
    $cid = (int) ($cliente['id'] ?? 0);

    if ($cid > 0) {
        $mapaClientes[$cid] = $cliente['nombre'] ?? ('Cliente #' . $cid);
    }
}

// Mapa de vehículos.
$mapaVehiculos = [];

foreach ($vehiculos as $vehiculo) {
    $vid = (int) ($vehiculo['id'] ?? 0);

    if ($vid > 0) {
        $mapaVehiculos[$vid] = $vehiculo;
    }
}

// Preparar registros de alquiler.
$filas = array_map(
    static function (array $alquiler) use ($mapaClientes, $mapaVehiculos): array {
        $cid = (int) ($alquiler['cliente_id'] ?? 0);
        $vid = (int) ($alquiler['vehiculo_id'] ?? 0);

        $estado = strtolower(trim(
            (string) ($alquiler['estado'] ?? 'reservado')
        ));

        $vehiculo = $mapaVehiculos[$vid] ?? null;

        $nombreVehiculo = $vehiculo
            ? trim(
                ($vehiculo['marca'] ?? '') . ' ' .
                ($vehiculo['modelo'] ?? '') . ' (' .
                ($vehiculo['anio'] ?? '') . ')'
            )
            : ($alquiler['vehiculo_nombre'] ?? ('Vehículo #' . $vid));

        $total = (float) ($alquiler['total'] ?? 0);

        // Cálculo auxiliar para registros que no tengan total.
        if ($total <= 0 && $vehiculo) {
            $precioDia = (float) ($vehiculo['precio_por_dia'] ?? 0);

            try {
                $inicio = new DateTimeImmutable(
                    substr((string) ($alquiler['fecha_inicio'] ?? ''), 0, 10)
                );

                $fin = new DateTimeImmutable(
                    substr((string) ($alquiler['fecha_fin'] ?? ''), 0, 10)
                );

                $dias = max(1, (int) $inicio->diff($fin)->days);
                $total = round($dias * $precioDia, 2);
            } catch (Throwable $e) {
                $total = 0.0;
            }
        }

        return array_merge($alquiler, [
            '_cliente' => $alquiler['cliente_nombre']
                ?? ($mapaClientes[$cid] ?? 'Cliente #' . $cid),

            '_vehiculo' => $nombreVehiculo,
            '_estado' => $estado,
            '_total' => $total,
        ]);
    },
    $alquileres
);

$busqueda = trim((string) ($_GET['q'] ?? ''));
$filtroEstado = trim((string) ($_GET['estado'] ?? ''));

if ($filtroEstado !== '') {
    $filas = array_values(array_filter(
        $filas,
        static fn(array $a): bool => $a['_estado'] === $filtroEstado
    ));
}

if ($busqueda !== '') {
    $needle = mb_strtolower($busqueda);

    $filas = array_values(array_filter(
        $filas,
        static fn(array $a): bool =>
            str_contains(mb_strtolower((string) $a['_cliente']), $needle) ||
            str_contains(mb_strtolower((string) $a['_vehiculo']), $needle) ||
            str_contains((string) ($a['id'] ?? ''), $needle)
    ));
}

$activosCount = count(array_filter(
    $filas,
    static fn(array $a): bool =>
        in_array($a['_estado'], ['reservado', 'activo'], true)
));

$mensaje = trim((string) ($_GET['msg'] ?? ''));
$error = trim((string) ($_GET['err'] ?? ''));

$tituloPagina = 'Alquileres — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">

    <?php if ($mensaje !== ''): ?>
        <div class="alert-ok"><?= e($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert-err"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="header-row">
            <div>
                <h2 style="margin:0;">Gestión de Alquileres y Devoluciones</h2>

                <small style="color:#64748b;">
                    Total: <?= count($filas) ?>
                    |
                    En curso: <?= $activosCount ?>
                </small>
            </div>

            <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap;">
                <form
                    method="GET"
                    action="/cruds/alquileres/listar.php"
                    style="display:flex;gap:0.4rem;margin:0;flex-wrap:wrap;"
                >
                    <input
                        type="text"
                        name="q"
                        placeholder="Buscar cliente, vehículo o ID..."
                        value="<?= e($busqueda) ?>"
                    >

                    <select name="estado" style="width:auto;">
                        <option value="">Todos los estados</option>
                        <option value="reservado" <?= $filtroEstado === 'reservado' ? 'selected' : '' ?>>
                            Reservado
                        </option>
                        <option value="activo" <?= $filtroEstado === 'activo' ? 'selected' : '' ?>>
                            Activo
                        </option>
                        <option value="devuelto" <?= $filtroEstado === 'devuelto' ? 'selected' : '' ?>>
                            Devuelto
                        </option>
                        <option value="cancelado" <?= $filtroEstado === 'cancelado' ? 'selected' : '' ?>>
                            Cancelado
                        </option>
                    </select>

                    <button type="submit" class="btn btn-sec">Filtrar</button>

                    <?php if ($busqueda !== '' || $filtroEstado !== ''): ?>
                        <a href="/cruds/alquileres/listar.php" class="btn btn-sec">
                            Limpiar
                        </a>
                    <?php endif; ?>
                </form>

                <a href="/cruds/alquileres/crear.php" class="btn">
                    + Nuevo Alquiler
                </a>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Cliente</th>
                    <th>Vehículo / Lote</th>
                    <th>Fechas</th>
                    <th>Total</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($filas)): ?>
                    <tr>
                        <td colspan="7">No hay alquileres registrados.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($filas as $a): ?>
                        <?php
                        $aid = (int) ($a['id'] ?? 0);
                        $estado = $a['_estado'];

                        $colorEstado = match ($estado) {
                            'activo' => '#15803d',
                            'reservado' => '#1d4ed8',
                            'devuelto' => '#475569',
                            'cancelado' => '#b91c1c',
                            default => '#0f172a',
                        };
                        ?>

                        <tr>
                            <td><?= e($aid) ?></td>

                            <td>
                                <strong><?= e($a['_cliente']) ?></strong>
                            </td>

                            <td><?= e($a['_vehiculo']) ?></td>

                            <td>
                                <small>
                                    <?= e(substr((string) ($a['fecha_inicio'] ?? ''), 0, 10)) ?>
                                    &rarr;
                                    <?= e(substr((string) ($a['fecha_fin'] ?? ''), 0, 10)) ?>
                                </small>
                            </td>

                            <td>
                                <strong>
                                    $<?= e(number_format($a['_total'], 2)) ?>
                                </strong>
                            </td>

                            <td>
                                <strong style="color:<?= $colorEstado ?>;">
                                    <?= e(ucfirst($estado)) ?>
                                </strong>
                            </td>

                            <td style="display:flex;gap:0.35rem;flex-wrap:wrap;">
                                <?php if ($estado === 'reservado'): ?>
                                    <form
                                        method="POST"
                                        action="/cruds/alquileres/listar.php"
                                        style="margin:0;"
                                    >
                                        <input type="hidden" name="accion_estado" value="1">
                                        <input type="hidden" name="id" value="<?= e($aid) ?>">
                                        <input type="hidden" name="nuevo_estado" value="activo">

                                        <button type="submit" class="btn btn-sm">
                                            Activar
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <?php if (in_array($estado, ['reservado', 'activo'], true)): ?>
                                    <form
                                        method="POST"
                                        action="/cruds/alquileres/listar.php"
                                        style="margin:0;"
                                    >
                                        <input type="hidden" name="accion_estado" value="1">
                                        <input type="hidden" name="id" value="<?= e($aid) ?>">
                                        <input type="hidden" name="nuevo_estado" value="devuelto">

                                        <button type="submit" class="btn btn-sec btn-sm">
                                            Devolver
                                        </button>
                                    </form>

                                    <form
                                        method="POST"
                                        action="/cruds/alquileres/listar.php"
                                        style="margin:0;"
                                        onsubmit="return confirm('¿Cancelar el alquiler #<?= e($aid) ?>?');"
                                    >
                                        <input type="hidden" name="accion_estado" value="1">
                                        <input type="hidden" name="id" value="<?= e($aid) ?>">
                                        <input type="hidden" name="nuevo_estado" value="cancelado">

                                        <button type="submit" class="btn btn-danger btn-sm">
                                            Cancelar
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <a
                                    href="/cruds/alquileres/editar.php?id=<?= e($aid) ?>"
                                    class="btn btn-warn btn-sm"
                                >
                                    Editar
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>