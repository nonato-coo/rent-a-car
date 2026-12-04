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

$vehiculos  = $extraerLista((new Recursos('/vehiculos'))->listar(), 'vehiculos');
$alquileres = $extraerLista((new Recursos('/alquileres'))->listar(), 'alquileres');

$archivoOrdenes = __DIR__ . '/../../data/mantenimientos.json';
$ordenes = is_file($archivoOrdenes)
    ? (json_decode((string) file_get_contents($archivoOrdenes), true) ?: [])
    : [];

$archivoFacturasMant = __DIR__ . '/../../data/facturas_mantenimiento.json';
$facturasMant = is_file($archivoFacturasMant)
    ? (json_decode((string) file_get_contents($archivoFacturasMant), true) ?: [])
    : [];

$archivoPlacas = __DIR__ . '/../../data/placas_vehiculos.json';
$mapaPlacas = is_file($archivoPlacas)
    ? (json_decode((string) file_get_contents($archivoPlacas), true) ?: [])
    : [];

// Calcular unidades y placas disponibles reales por lote
$vehiculosConDisponibles = array_map(static function (array $v) use ($alquileres, $ordenes, $mapaPlacas): array {
    $vid        = (int) ($v['id'] ?? 0);
    $stockTotal = max(0, (int) ($v['stock_total'] ?? 0));

    $placasLote = is_array($mapaPlacas[(string) $vid] ?? null) ? $mapaPlacas[(string) $vid] : [];
    if (empty($placasLote) && $stockTotal > 0) {
        $base = trim((string) ($v['placa'] ?? ''));
        for ($i = 1; $i <= $stockTotal; $i++) {
            $placasLote[] = ($i === 1 && $base !== '') ? $base : ('UND-' . $vid . '-' . $i);
        }
    }

    $enAlquiler = array_reduce($alquileres, static function (int $acc, array $a) use ($vid): int {
        if ((int) ($a['vehiculo_id'] ?? 0) !== $vid) {
            return $acc;
        }
        $est = strtolower(trim((string) ($a['estado'] ?? '')));
        return in_array($est, ['reservado', 'activo'], true)
            ? $acc + max(1, (int) ($a['cantidad'] ?? 1))
            : $acc;
    }, 0);

    $enTaller = 0;
    $placasOcupadasTaller = [];
    foreach ($ordenes as $m) {
        if ((int) ($m['vehiculo_id'] ?? 0) !== $vid) {
            continue;
        }
        $enTaller += max(1, (int) ($m['cantidad'] ?? 1));
        if (!empty($m['placas']) && is_array($m['placas'])) {
            foreach ($m['placas'] as $pm) {
                $pm = strtoupper(trim((string) $pm));
                if ($pm !== '') {
                    $placasOcupadasTaller[] = $pm;
                }
            }
        }
    }

    // Marcar como ocupadas las placas en taller y luego las primeras disponibles por alquileres
    $ocupadas = $placasOcupadasTaller;
    $totalOcupadas = min($stockTotal, $enAlquiler + $enTaller);
    foreach ($placasLote as $pl) {
        if (count($ocupadas) >= $totalOcupadas) {
            break;
        }
        if (!in_array($pl, $ocupadas, true)) {
            $ocupadas[] = $pl;
        }
    }

    $placasLibres = array_values(array_filter(
        $placasLote,
        static fn(string $pl): bool => !in_array($pl, $ocupadas, true)
    ));

    $disp = max(0, $stockTotal - ($enAlquiler + $enTaller));
    return $v + [
        '_disponibles'   => $disp,
        '_placas_libres' => $placasLibres,
    ];
}, $vehiculos);

$error = '';
$datos = [
    'vehiculo_id' => trim((string) ($_GET['vehiculo_id'] ?? '')),
    'cantidad'    => '1',
    'placas'      => '',
    'fecha'       => date('Y-m-d'),
    'detalle'     => '',
    'costo'       => '0.00',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos['vehiculo_id'] = trim((string) ($_POST['vehiculo_id'] ?? ''));
    $datos['cantidad']    = trim((string) ($_POST['cantidad'] ?? '1'));
    $datos['placas']      = strtoupper(trim((string) ($_POST['placas'] ?? '')));
    $datos['fecha']       = trim((string) ($_POST['fecha'] ?? date('Y-m-d')));
    $datos['detalle']     = trim((string) ($_POST['detalle'] ?? ''));
    $datos['costo']       = trim((string) ($_POST['costo'] ?? '0'));

    $vehiculoId = (int) $datos['vehiculo_id'];
    $cantidad   = filter_var($datos['cantidad'], FILTER_VALIDATE_INT);
    $costoVal   = is_numeric($datos['costo']) ? round((float) $datos['costo'], 2) : -1;

    $placasArray = array_values(array_unique(array_filter(
        array_map(static fn(string $p): string => strtoupper(trim($p)), explode(',', $datos['placas'])),
        static fn(string $p): bool => $p !== ''
    )));

    $encontrados = array_values(array_filter(
        $vehiculosConDisponibles,
        static fn(array $v): bool => (int) ($v['id'] ?? 0) === $vehiculoId
    ));
    $vehiculoSel = $encontrados[0] ?? null;

    if ($vehiculoId <= 0 || !is_array($vehiculoSel)) {
        $error = 'Debes seleccionar un vehículo válido.';
    } elseif ($cantidad === false || $cantidad <= 0) {
        $error = 'La cantidad de autos debe ser mayor a 0.';
    } elseif ($cantidad > (int) ($vehiculoSel['_disponibles'] ?? 0)) {
        $error = 'Solo hay ' . (int) ($vehiculoSel['_disponibles'] ?? 0) . ' unidad(es) disponible(s) de este modelo para enviar a taller.';
    } elseif (empty($placasArray)) {
        $error = 'Debes indicar la(s) placa(s) específica(s) que entran a mantenimiento.';
    } elseif (count($placasArray) !== $cantidad) {
        $error = 'Debes ingresar exactamente ' . $cantidad . ' placa(s) separadas por coma (ingresaste ' . count($placasArray) . ').';
    } elseif ($datos['fecha'] === '') {
        $error = 'La fecha es obligatoria.';
    } elseif ($datos['detalle'] === '') {
        $error = 'El detalle del mantenimiento es obligatorio.';
    } elseif ($costoVal < 0) {
        $error = 'El costo no puede ser negativo.';
    } else {
        $libres = $vehiculoSel['_placas_libres'] ?? [];
        $noDisponibles = array_values(array_filter(
            $placasArray,
            static fn(string $pl): bool => !in_array($pl, $libres, true)
        ));

        if (!empty($libres) && !empty($noDisponibles)) {
            $error = 'Las siguientes placas no están disponibles en este lote: ' . implode(', ', $noDisponibles) . '.';
        } else {
            $nuevoId = empty($ordenes)
                ? 1
                : (max(array_map(static fn(array $o): int => (int) ($o['id'] ?? 0), $ordenes)) + 1);

            $nuevaOrden = [
                'id'          => $nuevoId,
                'vehiculo_id' => $vehiculoId,
                'cantidad'    => $cantidad,
                'placas'      => $placasArray,
                'placa'       => $placasArray[0],
                'fecha'       => $datos['fecha'],
                'detalle'     => $datos['detalle'],
                'costo'       => $costoVal,
                'estado'      => 'en_taller',
            ];
            $ordenes[] = $nuevaOrden;

            if (!is_dir(dirname($archivoOrdenes))) {
                mkdir(dirname($archivoOrdenes), 0777, true);
            }
            file_put_contents($archivoOrdenes, json_encode($ordenes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            if ($costoVal > 0) {
                $facturasMant[] = [
                    'id'               => count($facturasMant) + 1,
                    'mantenimiento_id' => $nuevoId,
                    'vehiculo_id'      => $vehiculoId,
                    'vehiculo'         => trim(($vehiculoSel['marca'] ?? '') . ' ' . ($vehiculoSel['modelo'] ?? '')),
                    'cantidad'         => $cantidad,
                    'placas'           => $placasArray,
                    'fecha'            => $datos['fecha'],
                    'detalle'          => $datos['detalle'] . ' [' . implode(', ', $placasArray) . ']',
                    'total'            => $costoVal,
                ];
                file_put_contents($archivoFacturasMant, json_encode($facturasMant, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }

            $restantes = (int) ($vehiculoSel['_disponibles'] ?? 0) - $cantidad;
            if ($restantes <= 0) {
                (new Recursos('/vehiculos'))->actualizar($vehiculoId, ['habilitado' => false]);
            }

            header('Location: /cruds/mantenimientos/listar.php?msg=' . urlencode('Mantenimiento registrado para placa(s): ' . implode(', ', $placasArray) . '.'));
            exit;
        }
    }
}

$tituloPagina = 'Nuevo Mantenimiento — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container-sm">
    <div class="card">
        <h2 style="margin-top:0;">Registrar Mantenimiento</h2>
        <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

        <form method="POST" action="/cruds/mantenimientos/crear.php">
            <label>Vehículo</label>
            <select name="vehiculo_id" id="vehiculo_id" required>
                <option value="">Seleccione un vehículo...</option>
                <?php foreach ($vehiculosConDisponibles as $v):
                    $vid  = (int) ($v['id'] ?? 0);
                    $disp = (int) ($v['_disponibles'] ?? 0);
                    $tot  = (int) ($v['stock_total'] ?? 0);
                    $libresStr = implode(', ', $v['_placas_libres'] ?? []);
                ?>
                    <option
                        value="<?= e($vid) ?>"
                        data-placas="<?= e($libresStr) ?>"
                        <?= (int) $datos['vehiculo_id'] === $vid ? 'selected' : '' ?>
                    >
                        #<?= e($vid) ?> — <?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?> (Disponibles: <?= e($disp) ?> de <?= e($tot) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <small id="info-placas-libres" class="hint" style="color:#0369a1; font-weight:600;"></small>

            <label>Cantidad de autos a enviar a taller</label>
            <input type="number" name="cantidad" id="cantidad" min="1" step="1" value="<?= e($datos['cantidad']) ?>" required>

            <label>Placa(s) específica(s) a reparar (separadas por coma)</label>
            <input
                type="text"
                name="placas"
                id="placas"
                value="<?= e($datos['placas']) ?>"
                placeholder="Ej. HAA-1001"
                style="text-transform:uppercase;"
                required
            >
            <small class="hint">Si mandas 1 auto, escribe 1 placa. Si mandas varios, sepáralas por coma.</small>

            <label>Fecha</label>
            <input type="date" name="fecha" value="<?= e($datos['fecha']) ?>" required>

            <label>Detalle del mantenimiento</label>
            <input type="text" name="detalle" value="<?= e($datos['detalle']) ?>" placeholder="Ej. Cambio de aceite y revisión de frenos" required>

            <label>Costo ($)</label>
            <input type="number" step="0.01" min="0" name="costo" value="<?= e($datos['costo']) ?>" required>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar y Facturar</button>
                <a href="/cruds/mantenimientos/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const selVeh = document.getElementById('vehiculo_id');
        const info   = document.getElementById('info-placas-libres');
        const inputP = document.getElementById('placas');
        const inputC = document.getElementById('cantidad');

        const actualizarSugerencia = () => {
            const opt = selVeh.options[selVeh.selectedIndex];
            const lista = opt && opt.dataset.placas ? opt.dataset.placas.split(', ').filter(Boolean) : [];
            if (lista.length > 0) {
                info.textContent = 'Placas disponibles en este lote: ' + lista.join(', ');
                const cant = Math.max(1, parseInt(inputC.value || '1', 10));
                if (!inputP.value.trim()) {
                    inputP.value = lista.slice(0, cant).join(', ');
                }
            } else {
                info.textContent = '';
            }
        };

        selVeh.addEventListener('change', () => {
            inputP.value = '';
            actualizarSugerencia();
        });
        inputC.addEventListener('change', () => {
            inputP.value = '';
            actualizarSugerencia();
        });
        actualizarSugerencia();
    })();
</script>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>
