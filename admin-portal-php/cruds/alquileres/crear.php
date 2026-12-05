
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

$recursosClientes = new Recursos('/clientes');
$recursosVehiculos = new Recursos('/vehiculos');
$recursosAlquileres = new Recursos('/alquileres');

$clientes = $extraerLista($recursosClientes->listar(), 'clientes');
$vehiculos = $extraerLista($recursosVehiculos->listar(), 'vehiculos');
$alquileres = $extraerLista($recursosAlquileres->listar(), 'alquileres');

$archivoOrdenes = __DIR__ . '/../../data/mantenimientos.json';

$ordenesMantenimiento = is_file($archivoOrdenes)
    ? (json_decode((string) file_get_contents($archivoOrdenes), true) ?: [])
    : [];

// Calcular disponibilidad del inventario.
$vehiculosConStockReal = $recursosVehiculos->transformar(
    $vehiculos,
    function (array $v) use ($alquileres, $ordenesMantenimiento): array {
        $vid = (int) ($v['id'] ?? 0);
        $stockTotal = (int) ($v['stock_total'] ?? 0);
        $habilitado = !empty($v['habilitado']);

        if (!$habilitado || $stockTotal <= 0) {
            return $v + ['_stock_real' => 0];
        }

        $enAlquiler = array_reduce(
            $alquileres,
            static function (int $acc, array $a) use ($vid): int {
                if ((int) ($a['vehiculo_id'] ?? 0) !== $vid) {
                    return $acc;
                }

                $estado = strtolower(trim((string) ($a['estado'] ?? '')));

                if (in_array($estado, ['reservado', 'activo'], true)) {
                    return $acc + 1;
                }

                return $acc;
            },
            0
        );

        $enTaller = array_reduce(
            $ordenesMantenimiento,
            static function (int $acc, array $m) use ($vid): int {
                if ((int) ($m['vehiculo_id'] ?? 0) !== $vid) {
                    return $acc;
                }

                return $acc + max(1, (int) ($m['cantidad'] ?? 1));
            },
            0
        );

        $disponibles = max(0, $stockTotal - $enAlquiler - $enTaller);

        return $v + ['_stock_real' => $disponibles];
    }
);

$vehiculosDisponibles = array_values(
    $recursosVehiculos->filtrar(
        $vehiculosConStockReal,
        fn(array $v): bool =>
            !empty($v['habilitado']) &&
            (int) ($v['_stock_real'] ?? 0) > 0
    )
);

$error = '';

$datos = [
    'cliente_busqueda' => '',
    'vehiculo_id' => '',
    'fecha_inicio' => date('Y-m-d'),
    'fecha_fin' => date('Y-m-d', strtotime('+1 day')),
    'metodo_pago' => 'efectivo',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clienteBusqueda = trim((string) ($_POST['cliente_busqueda'] ?? ''));
    $vehiculoId = (int) ($_POST['vehiculo_id'] ?? 0);
    $fechaInicio = trim((string) ($_POST['fecha_inicio'] ?? ''));
    $fechaFin = trim((string) ($_POST['fecha_fin'] ?? ''));
    $metodoPago = trim((string) ($_POST['metodo_pago'] ?? 'efectivo'));

    $clienteResueltoId = 0;

    // Resolver cliente por ID, correo o nombre.
    if ($clienteBusqueda === '') {
        $error = 'Debes escribir el nombre, correo o ID del cliente.';
    } elseif (ctype_digit($clienteBusqueda)) {
        $idCandidato = (int) $clienteBusqueda;

        $porId = array_values(
            $recursosClientes->filtrar(
                $clientes,
                fn(array $c): bool => (int) ($c['id'] ?? 0) === $idCandidato
            )
        );

        if (count($porId) === 1) {
            $clienteResueltoId = (int) $porId[0]['id'];
        } else {
            $error = 'No se encontró un cliente con el ID #' . $idCandidato . '.';
        }
    } else {
        $needle = mb_strtolower($clienteBusqueda);

        $exactosEmail = array_values(
            $recursosClientes->filtrar(
                $clientes,
                fn(array $c): bool =>
                    mb_strtolower(trim((string) ($c['email'] ?? ''))) === $needle
            )
        );

        if (count($exactosEmail) === 1) {
            $clienteResueltoId = (int) $exactosEmail[0]['id'];
        } else {
            $coincidencias = array_values(
                $recursosClientes->filtrar(
                    $clientes,
                    fn(array $c): bool =>
                        str_contains(
                            mb_strtolower((string) ($c['nombre'] ?? '')),
                            $needle
                        ) ||
                        str_contains(
                            mb_strtolower((string) ($c['email'] ?? '')),
                            $needle
                        )
                )
            );

            if (count($coincidencias) === 1) {
                $clienteResueltoId = (int) $coincidencias[0]['id'];
            } elseif (count($coincidencias) > 1) {
                $error = 'Hay varios clientes que coinciden. Escribe su correo o ID exacto.';
            } else {
                $error = 'No se encontró ningún cliente con "' . $clienteBusqueda . '".';
            }
        }
    }

    // Validar vehículo y disponibilidad.
    $vehiculoSeleccionado = null;

    if ($error === '') {
        $encontrados = array_values(
            $recursosVehiculos->filtrar(
                $vehiculosConStockReal,
                fn(array $v): bool => (int) ($v['id'] ?? 0) === $vehiculoId
            )
        );

        $vehiculoSeleccionado = $encontrados[0] ?? null;

        if (!is_array($vehiculoSeleccionado)) {
            $error = 'Debes seleccionar un vehículo válido.';
        } elseif ((int) ($vehiculoSeleccionado['_stock_real'] ?? 0) <= 0) {
            $error = 'El vehículo seleccionado no tiene unidades disponibles.';
        }
    }

    // Validar fechas.
    if ($error === '') {
        if ($fechaInicio === '' || $fechaFin === '' || $fechaFin <= $fechaInicio) {
            $error = 'La fecha de fin debe ser posterior a la fecha de inicio.';
        }
    }

    $datos = [
        'cliente_busqueda' => $clienteBusqueda,
        'vehiculo_id' => $vehiculoId > 0 ? (string) $vehiculoId : '',
        'fecha_inicio' => $fechaInicio,
        'fecha_fin' => $fechaFin,
        'metodo_pago' => $metodoPago,
    ];

    // Enviar la reserva a FastAPI.
    if ($error === '') {
        $payload = [
            'cliente_id' => $clienteResueltoId,
            'vehiculo_id' => $vehiculoId,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'metodo_pago' => $metodoPago,
            'seguro' => false,
        ];

        $res = ApiClient::post('/alquileres', $payload);

        if (!$res['ok'] && in_array((int) ($res['status'] ?? 0), [404, 405], true)) {
            $res = ApiClient::post('/reservas', $payload);
        }

        if ($res['ok']) {
            header(
                'Location: /cruds/alquileres/listar.php?msg=' .
                urlencode('Alquiler, factura y pago registrados correctamente.')
            );
            exit;
        }

        $error = extraerErrorApi(
            $res['data'],
            'Error al registrar alquiler (' . $res['status'] . ').'
        );
    }
}

$tituloPagina = 'Nuevo Alquiler — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Nuevo Alquiler</h2>

        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="/cruds/alquileres/crear.php" autocomplete="off">
            <label>Cliente (nombre, correo o ID)</label>
            <input
                type="text"
                name="cliente_busqueda"
                value="<?= e($datos['cliente_busqueda']) ?>"
                placeholder="Ej. Juan, juan@gmail.com o 1"
                autocomplete="off"
                required
            >
            <small class="hint">
                Escribe el nombre, correo o ID del cliente.
            </small>

            <label>Vehículo disponible</label>
            <select name="vehiculo_id" required>
                <option value="">Seleccione un vehículo...</option>

                <?php foreach ($vehiculosDisponibles as $v): ?>
                    <?php
                    $vid = (int) ($v['id'] ?? 0);
                    $disponibles = (int) ($v['_stock_real'] ?? 0);
                    ?>

                    <option
                        value="<?= e($vid) ?>"
                        <?= (int) $datos['vehiculo_id'] === $vid ? 'selected' : '' ?>
                    >
                        #<?= e($vid) ?> —
                        <?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?>
                        ($<?= e(number_format((float) ($v['precio_por_dia'] ?? 0), 2)) ?>/día
                        | Disponibles: <?= e($disponibles) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <?php if (empty($vehiculosDisponibles)): ?>
                <small class="hint" style="color:#b91c1c;">
                    No hay vehículos disponibles en este momento.
                </small>
            <?php endif; ?>

            <label>Fecha de inicio</label>
            <input
                type="date"
                name="fecha_inicio"
                value="<?= e($datos['fecha_inicio']) ?>"
                required
            >

            <label>Fecha de fin</label>
            <input
                type="date"
                name="fecha_fin"
                value="<?= e($datos['fecha_fin']) ?>"
                required
            >

            <label>Método de pago</label>
            <select name="metodo_pago" required>
                <option value="efectivo" <?= $datos['metodo_pago'] === 'efectivo' ? 'selected' : '' ?>>
                    Efectivo
                </option>
                <option value="tarjeta" <?= $datos['metodo_pago'] === 'tarjeta' ? 'selected' : '' ?>>
                    Tarjeta
                </option>
                <option value="transferencia" <?= $datos['metodo_pago'] === 'transferencia' ? 'selected' : '' ?>>
                    Transferencia
                </option>
            </select>

            <small class="hint">
                Al registrar el alquiler, el sistema genera automáticamente
                su factura y el registro de pago con el método seleccionado.
            </small>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar Alquiler</button>
                <a href="/cruds/alquileres/listar.php" class="btn btn-sec">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>
