<?php
declare(strict_types=1);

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

$vehiculos = $extraerLista((new Recursos('/vehiculos'))->listar(), 'vehiculos');
$servicioFacturas = new Recursos('/facturas');

$carpetaData = __DIR__ . '/../../data';
$archivoOrdenes = $carpetaData . '/mantenimientos.json';
$archivoFacturasMant = $carpetaData . '/facturas_mantenimiento.json';
$archivoPlacas = $carpetaData . '/placas_vehiculos.json';

$mapaPlacasLegacy = is_file($archivoPlacas)
    ? (json_decode((string) file_get_contents($archivoPlacas), true) ?: [])
    : [];

$ordenesExistentes = is_file($archivoOrdenes)
    ? (json_decode((string) file_get_contents($archivoOrdenes), true) ?: [])
    : [];

$obtenerTodasPlacasVehiculo = static function (array $v) use ($mapaPlacasLegacy): array {
    $vid = (int) ($v['id'] ?? 0);
    $placasA = obtenerPlacasLote($vid);
    $placasB = is_array($mapaPlacasLegacy[(string) $vid] ?? null) ? $mapaPlacasLegacy[(string) $vid] : [];

    $placas = array_values(array_unique(array_filter(array_map(
        static fn($p): string => mb_strtoupper(trim((string) $p)),
        array_merge($placasA, $placasB)
    ))));

    if (empty($placas) && !empty($v['placa']) && !str_starts_with((string) $v['placa'], 'LOT-')) {
        $placas = [mb_strtoupper(trim((string) $v['placa']))];
    }

    return $placas;
};

$obtenerOcupadasVehiculo = static function (int $vid) use ($ordenesExistentes): array {
    $ocupadas = placasOcupadasVehiculo($vid);

    foreach ($ordenesExistentes as $ord) {
        if ((int) ($ord['vehiculo_id'] ?? 0) !== $vid) {
            continue;
        }
        $pl = mb_strtoupper(trim((string) ($ord['placa'] ?? '')));
        if ($pl !== '') {
            $ocupadas[] = $pl;
        }
        if (is_array($ord['placas'] ?? null)) {
            foreach ($ord['placas'] as $pItem) {
                $pClean = mb_strtoupper(trim((string) $pItem));
                if ($pClean !== '') {
                    $ocupadas[] = $pClean;
                }
            }
        }
    }

    return array_values(array_unique($ocupadas));
};

$placasLibresPorVehiculo = [];
foreach ($vehiculos as $v) {
    $vid = (int) ($v['id'] ?? 0);
    if ($vid <= 0) {
        continue;
    }
    $todas = $obtenerTodasPlacasVehiculo($v);
    $ocupadas = $obtenerOcupadasVehiculo($vid);
    $placasLibresPorVehiculo[$vid] = array_values(array_diff($todas, $ocupadas));
}

$error = '';
$datos = [
    'vehiculo_id' => '',
    'alcance'     => 'placa',
    'placa'       => '',
    'fecha'       => date('Y-m-d'),
    'detalle'     => '',
    'costo'       => '0.00',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $vehiculoId = (int) ($_POST['vehiculo_id'] ?? 0);
    $alcance    = trim((string) ($_POST['alcance'] ?? 'placa'));
    if (!in_array($alcance, ['lote', 'placa'], true)) {
        $alcance = 'placa';
    }
    $placaSel   = mb_strtoupper(trim((string) ($_POST['placa'] ?? '')));
    $fecha      = trim((string) ($_POST['fecha'] ?? date('Y-m-d')));
    $detalle    = trim((string) ($_POST['detalle'] ?? ''));
    $costoRaw   = trim((string) ($_POST['costo'] ?? '0'));

    $datos = [
        'vehiculo_id' => $vehiculoId,
        'alcance'     => $alcance,
        'placa'       => $placaSel,
        'fecha'       => $fecha,
        'detalle'     => $detalle,
        'costo'       => $costoRaw,
    ];

    $vehiculoMatch = array_values(array_filter(
        $vehiculos,
        fn(array $v): bool => (int) ($v['id'] ?? 0) === $vehiculoId
    ));
    $vehiculoObj = $vehiculoMatch[0] ?? null;

    $placasTodas    = $vehiculoObj ? $obtenerTodasPlacasVehiculo($vehiculoObj) : [];
    $placasOcupadas = $vehiculoId > 0 ? $obtenerOcupadasVehiculo($vehiculoId) : [];
    $placasLibres   = array_values(array_diff($placasTodas, $placasOcupadas));

    if (!$vehiculoObj) {
        $error = 'Debes seleccionar un vehículo válido.';
    } elseif ($alcance === 'placa' && empty($placasLibres)) {
        $error = 'Este lote no tiene placas individuales libres. Puedes enviarlo por "Lote completo" o registrar sus placas primero.';
    } elseif ($alcance === 'placa' && ($placaSel === '' || !in_array($placaSel, $placasLibres, true))) {
        $error = 'Debes seleccionar una placa disponible válida para el mantenimiento individual.';
    } elseif ($alcance === 'lote' && !empty($placasTodas) && empty($placasLibres)) {
        $error = 'Todas las unidades de este lote ya están ocupadas o en mantenimiento.';
    } elseif ($detalle === '') {
        $error = 'El detalle del mantenimiento es obligatorio.';
    } elseif (!is_numeric($costoRaw) || (float) $costoRaw < 0) {
        $error = 'El costo no puede ser un número negativo.';
    } else {
        $costoNum = round((float) $costoRaw, 2);

        if (!is_dir($carpetaData)) {
            mkdir($carpetaData, 0777, true);
        }

        if (!empty($placasTodas)) {
            registrarPlacasLote($vehiculoId, $placasTodas, false);
        }

        $maxId = 0;
        foreach ($ordenesExistentes as $ord) {
            $maxId = max($maxId, (int) ($ord['id'] ?? 0));
        }
        $siguienteId = $maxId + 1;

        $placasAfectadas = ($alcance === 'lote') ? $placasLibres : [$placaSel];
        $etiquetaAlcance = ($alcance === 'lote')
            ? ('Lote completo' . (!empty($placasAfectadas) ? ' (' . implode(', ', $placasAfectadas) . ')' : ''))
            : ('Placa ' . $placaSel);

        $ordenesExistentes[] = [
            'id'          => $siguienteId,
            'vehiculo_id' => $vehiculoId,
            'alcance'     => $alcance,
            'placa'       => $alcance === 'placa' ? $placaSel : '',
            'placas'      => $placasAfectadas,
            'fecha'       => $fecha,
            'detalle'     => $detalle,
            'costo'       => $costoNum,
        ];

        file_put_contents($archivoOrdenes, json_encode($ordenesExistentes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $flotaData = leerFlota();
        if (!empty($placasAfectadas)) {
            foreach ($placasAfectadas as $idx => $pl) {
                $claveMant = $siguienteId . '_' . $idx;
                $flotaData['mantenimientos'][$claveMant] = [
                    'orden_id'    => $siguienteId,
                    'vehiculo_id' => $vehiculoId,
                    'placa'       => $pl,
                    'alcance'     => $alcance,
                ];
            }
        } else {
            $flotaData['mantenimientos'][(string) $siguienteId] = [
                'orden_id'    => $siguienteId,
                'vehiculo_id' => $vehiculoId,
                'placa'       => '',
                'alcance'     => 'lote',
            ];
        }
        guardarFlota($flotaData);

        if ($costoNum > 0) {
            $nombreVehiculo = trim((string) (($vehiculoObj['marca'] ?? '') . ' ' . ($vehiculoObj['modelo'] ?? '')));
            $conceptoFactura = 'Mantenimiento #' . $siguienteId
                . ($nombreVehiculo !== '' ? ' (' . $nombreVehiculo . ' · ' . $etiquetaAlcance . ')' : ' (' . $etiquetaAlcance . ')')
                . ': ' . $detalle;

            $payloadFactura = [
                'fecha'    => $fecha,
                'concepto' => $conceptoFactura,
                'subtotal' => $costoNum,
                'impuesto' => 0.0,
                'total'    => $costoNum,
                'estado'   => 'pagada',
                'tipo'     => 'mantenimiento',
                'detalles' => [
                    [
                        'descripcion'     => $conceptoFactura,
                        'cantidad'        => 1,
                        'precio_unitario' => $costoNum,
                        'subtotal'        => $costoNum,
                    ],
                ],
            ];

            $servicioFacturas->crear($payloadFactura);

            $facturasMant = [];
            if (is_file($archivoFacturasMant)) {
                $decFact = json_decode((string) file_get_contents($archivoFacturasMant), true);
                if (is_array($decFact)) {
                    $facturasMant = $decFact;
                }
            }
            $facturasMant[] = [
                'id'               => count($facturasMant) + 1,
                'numero'           => 'FAC-M-' . str_pad((string) $siguienteId, 4, '0', STR_PAD_LEFT),
                'mantenimiento_id' => $siguienteId,
                'vehiculo_id'      => $vehiculoId,
                'fecha'            => $fecha,
                'detalle'          => $conceptoFactura,
                'subtotal'         => $costoNum,
                'impuesto'         => 0.0,
                'total'            => $costoNum,
                'estado'           => 'pagada',
            ];
            file_put_contents($archivoFacturasMant, json_encode($facturasMant, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        header('Location: /cruds/mantenimientos/listar.php?msg=' . urlencode("Mantenimiento registrado ($etiquetaAlcance) correctamente."));
        exit;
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
            <label for="vehiculo_id">Vehículo / Lote</label>
            <select id="vehiculo_id" name="vehiculo_id" required>
                <option value="">Seleccione un vehículo...</option>
                <?php foreach ($vehiculos as $v): ?>
                    <?php
                        $vid = (int) ($v['id'] ?? 0);
                        $libresCount = count($placasLibresPorVehiculo[$vid] ?? []);
                    ?>
                    <option value="<?= e($vid) ?>" <?= (int) $datos['vehiculo_id'] === $vid ? 'selected' : '' ?>>
                        #<?= e($vid) ?> — <?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?> (Stock: <?= e($v['stock_total'] ?? 0) ?> | Placas libres: <?= $libresCount ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="alcance">Enviar a mantenimiento</label>
            <select id="alcance" name="alcance" required>
                <option value="placa" <?= $datos['alcance'] === 'placa' ? 'selected' : '' ?>>Solo una placa específica</option>
                <option value="lote" <?= $datos['alcance'] === 'lote' ? 'selected' : '' ?>>Lote completo (todas las unidades disponibles del modelo)</option>
            </select>
            <small id="ayuda-alcance" class="hint">
                Si eliges "Placa específica", solo esa unidad quedará no disponible. Si eliges "Lote completo", todas las unidades libres pasarán a mantenimiento.
            </small>

            <div id="bloque-placa">
                <label for="placa">Placa específica disponible</label>
                <select id="placa" name="placa">
                    <option value="">Seleccione primero un vehículo...</option>
                </select>
                <small id="ayuda-placa" class="hint"></small>
            </div>

            <label for="fecha">Fecha</label>
            <input type="date" id="fecha" name="fecha" value="<?= e($datos['fecha']) ?>" required>

            <label for="detalle">Detalle del mantenimiento</label>
            <input type="text" id="detalle" name="detalle" placeholder="Ej. Cambio de aceite y revisión de frenos" value="<?= e($datos['detalle']) ?>" required>

            <label for="costo">Costo ($)</label>
            <input type="number" step="0.01" min="0" id="costo" name="costo" value="<?= e($datos['costo']) ?>" required>

            <div style="margin-top: 1.5rem; display:flex; gap:0.5rem;">
                <button type="submit" class="btn">Guardar y Facturar</button>
                <a href="/cruds/mantenimientos/listar.php" class="btn btn-sec">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const placasPorVehiculo = <?= json_encode($placasLibresPorVehiculo, JSON_UNESCAPED_UNICODE) ?>;
    const selVehiculo = document.getElementById('vehiculo_id');
    const selAlcance  = document.getElementById('alcance');
    const bloquePlaca = document.getElementById('bloque-placa');
    const selPlaca    = document.getElementById('placa');
    const ayudaPlaca  = document.getElementById('ayuda-placa');
    const placaPrev   = <?= json_encode($datos['placa'], JSON_UNESCAPED_UNICODE) ?>;

    function actualizarFormulario() {
        const vid = selVehiculo.value;
        const esPlaca = (selAlcance.value === 'placa');
        const libres = placasPorVehiculo[vid] || [];

        bloquePlaca.style.display = esPlaca ? 'block' : 'none';
        selPlaca.required = esPlaca;

        selPlaca.innerHTML = '';
        if (!vid) {
            selPlaca.innerHTML = '<option value="">Seleccione primero un vehículo...</option>';
            ayudaPlaca.textContent = '';
            return;
        }

        if (libres.length === 0) {
            selPlaca.innerHTML = '<option value="">Sin placas libres en este lote</option>';
            ayudaPlaca.textContent = 'Este lote no tiene placas individuales disponibles.';
        } else {
            const def = document.createElement('option');
            def.value = '';
            def.textContent = 'Seleccione una placa...';
            selPlaca.appendChild(def);

            libres.forEach(function (pl) {
                const opt = document.createElement('option');
                opt.value = pl;
                opt.textContent = pl;
                if (pl === placaPrev) opt.selected = true;
                selPlaca.appendChild(opt);
            });
            ayudaPlaca.textContent = 'Placas libres en este lote: ' + libres.join(', ');
        }
    }

    selVehiculo.addEventListener('change', actualizarFormulario);
    selAlcance.addEventListener('change', actualizarFormulario);
    actualizarFormulario();
})();
</script>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>