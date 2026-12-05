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

$servicioVehiculos = new Recursos('/vehiculos');
$servicioAlquileres = new Recursos('/alquileres');

$vehiculos = $extraerLista($servicioVehiculos->listar(), 'vehiculos');
$alquileres = $extraerLista($servicioAlquileres->listar(), 'alquileres');

$archivoPlacas = __DIR__ . '/../../data/placas_vehiculos.json';
$mapaPlacas = is_file($archivoPlacas)
    ? (json_decode((string) file_get_contents($archivoPlacas), true) ?: [])
    : [];

$busqueda = trim((string) ($_GET['q'] ?? ''));

if ($busqueda !== '') {
    $needle = mb_strtolower($busqueda);

    $vehiculos = array_values(array_filter(
        $vehiculos,
        fn(array $v): bool =>
            str_contains(mb_strtolower((string) ($v['marca'] ?? '')), $needle) ||
            str_contains(mb_strtolower((string) ($v['modelo'] ?? '')), $needle) ||
            str_contains(mb_strtolower((string) ($v['categoria'] ?? '')), $needle) ||
            str_contains(mb_strtolower((string) ($v['anio'] ?? '')), $needle)
    ));
}

$inventario = array_map(
    function (array $v) use ($alquileres, $mapaPlacas): array {
        $vid = (int) ($v['id'] ?? 0);
        $stockTotal = max(0, (int) ($v['stock_total'] ?? 0));
        $habilitado = !empty($v['habilitado']);

        // Disponibilidad calculada por FastAPI.
        $disponiblesApi = max(
            0,
            (int) ($v['disponibles'] ?? $stockTotal)
        );

        $stockDisp = $habilitado
            ? min($stockTotal, $disponiblesApi)
            : 0;

        $ocupadasCount = min(
            $stockTotal,
            max(0, $stockTotal - $stockDisp)
        );

        // Placas registradas para este lote.
        $placas = is_array($mapaPlacas[(string) $vid] ?? null)
            ? array_values($mapaPlacas[(string) $vid])
            : [];

        if (
            empty($placas) &&
            !empty($v['placa']) &&
            !str_starts_with((string) $v['placa'], 'LOT-')
        ) {
            $placas = [strtoupper(trim((string) $v['placa']))];
        }

        $placasOcupadas = array_slice(
            $placas,
            0,
            min(count($placas), $ocupadasCount)
        );

        $placasLibres = $habilitado
            ? array_slice($placas, min(count($placas), $ocupadasCount))
            : [];

        $enAlquiler = 0;

        foreach ($alquileres as $a) {
            if ((int) ($a['vehiculo_id'] ?? 0) !== $vid) {
                continue;
            }

            $estado = strtolower(trim((string) ($a['estado'] ?? '')));

            if (in_array($estado, ['reservado', 'activo'], true)) {
                $enAlquiler += max(1, (int) ($a['cantidad'] ?? 1));
            }
        }

        $motivos = [];

        if (!$habilitado) {
            $motivos[] = 'Deshabilitado';
        }

        if ($enAlquiler > 0) {
            $motivos[] = $enAlquiler . ' alquilado(s)';
        }

        if ($stockTotal <= 0) {
            $motivos[] = 'Sin stock';
        }

        return $v + [
            '_stock_total' => $stockTotal,
            '_stock_disponible' => $stockDisp,
            '_ocupadas_cant' => $ocupadasCount,
            '_placas_libres' => $placasLibres,
            '_placas_ocupadas' => $placasOcupadas,
            '_disponible' => $habilitado && $stockDisp > 0,
            '_motivo' => !empty($motivos)
                ? implode(' · ', $motivos)
                : 'Sin unidades libres',
        ];
    },
    $vehiculos
);

$lotesDisponibles = array_values(array_filter(
    $inventario,
    fn(array $v): bool => !empty($v['_disponible'])
));

$lotesNoDisponibles = array_values(array_filter(
    $inventario,
    fn(array $v): bool =>
        empty($v['_disponible']) ||
        (int) ($v['_ocupadas_cant'] ?? 0) > 0
));

$mensaje = trim((string) ($_GET['msg'] ?? ''));
$error = trim((string) ($_GET['err'] ?? ''));

$tituloPagina = 'Inventario de Vehículos — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">
    <?php if ($mensaje !== ''): ?><div class="alert-ok"><?= e($mensaje) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert-err"><?= e($error) ?></div><?php endif; ?>

    <div class="card" style="margin-bottom: 1.5rem;">
        <div class="header-row">
            <div>
                <h2 style="margin:0;">Inventario de Vehículos Disponibles</h2>
                <small style="color:#64748b;">
                    Lotes disponibles: <?= count($lotesDisponibles) ?> |
                    Con unidades no disponibles: <?= count($lotesNoDisponibles) ?>
                </small>
            </div>

            <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                <form method="GET" action="/cruds/vehiculos/listar.php" style="display:flex; gap:0.4rem; margin:0;">
                    <input type="text" name="q" placeholder="Buscar marca, modelo, año o categoría..." value="<?= e($busqueda) ?>">
                    <button type="submit" class="btn btn-sec">Buscar</button>

                    <?php if ($busqueda !== ''): ?>
                        <a href="/cruds/vehiculos/listar.php" class="btn btn-sec">Limpiar</a>
                    <?php endif; ?>
                </form>

                <a href="/cruds/vehiculos/crear.php" class="btn">+ Nuevo Lote</a>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Vehículo</th>
                    <th>Año</th>
                    <th>Categoría</th>
                    <th>Tarifa / Día</th>
                    <th>Disponibles / Stock</th>
                    <th>Placas Disponibles</th>
                    <th>Acciones</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($lotesDisponibles)): ?>
                    <tr><td colspan="8">No hay vehículos disponibles en este momento.</td></tr>
                <?php else: foreach ($lotesDisponibles as $v): ?>
                    <?php $vid = (int) ($v['id'] ?? 0); ?>

                    <tr>
                        <td><?= e($vid) ?></td>
                        <td><strong><?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?></strong></td>
                        <td><?= e($v['anio'] ?? '') ?></td>
                        <td><?= e($v['categoria'] ?? '') ?></td>
                        <td>$<?= e(number_format((float) ($v['precio_por_dia'] ?? 0), 2)) ?></td>
                        <td>
                            <strong><?= e($v['_stock_disponible']) ?></strong>
                            / <?= e($v['_stock_total']) ?>
                        </td>
                        <td>
                            <?= e(!empty($v['_placas_libres'])
                                ? implode(', ', $v['_placas_libres'])
                                : 'Sin placas asignadas') ?>
                        </td>
                        <td style="display:flex; gap:0.4rem; align-items:center; flex-wrap:wrap;">
                            <a href="/cruds/vehiculos/editar.php?id=<?= e($vid) ?>" class="btn btn-warn btn-sm">Editar</a>

                            <form
                                method="POST"
                                action="/cruds/vehiculos/eliminar.php"
                                style="display:inline-flex; gap:0.25rem; align-items:center; margin:0;"
                                onsubmit="return confirm('¿Dar de baja esta unidad del lote #<?= e($vid) ?>?');"
                            >
                                <input type="hidden" name="id" value="<?= e($vid) ?>">
                                <input
                                    type="text"
                                    name="placa"
                                    placeholder="Placa (ej. HAA-1002)"
                                    style="width:125px; padding:0.25rem 0.4rem; font-size:0.82rem; text-transform:uppercase;"
                                >
                                <button type="submit" class="btn btn-danger btn-sm">Baja</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card" style="border-left: 4px solid #dc2626;">
        <div class="header-row">
            <div>
                <h3 style="margin:0; color:#991b1b;">
                    Vehículos No Disponibles (<?= count($lotesNoDisponibles) ?>)
                </h3>
                <small style="color:#64748b;">
                    Unidades alquiladas, sin stock o lotes deshabilitados.
                </small>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Vehículo</th>
                    <th>Año</th>
                    <th>Categoría</th>
                    <th>No Disp. / Total</th>
                    <th>Placas Ocupadas</th>
                    <th>Motivo</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($lotesNoDisponibles)): ?>
                    <tr><td colspan="9">Todos los vehículos del inventario están disponibles.</td></tr>
                <?php else: foreach ($lotesNoDisponibles as $v): ?>
                    <?php
                    $vid = (int) ($v['id'] ?? 0);
                    $placasMostrar = !empty($v['_placas_ocupadas'])
                        ? $v['_placas_ocupadas']
                        : (empty($v['habilitado']) ? ($v['_placas_libres'] ?? []) : []);
                    ?>

                    <tr style="background:#fef2f2;">
                        <td>#<?= e($vid) ?></td>
                        <td><strong><?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?></strong></td>
                        <td><?= e($v['anio'] ?? '') ?></td>
                        <td><?= e($v['categoria'] ?? '') ?></td>
                        <td>
                            <strong><?= e($v['_ocupadas_cant']) ?></strong>
                            / <?= e($v['_stock_total']) ?>
                        </td>
                        <td>
                            <?= e(!empty($placasMostrar) ? implode(', ', $placasMostrar) : '—') ?>
                        </td>
                        <td><?= e($v['_motivo']) ?></td>
                        <td><strong style="color:#991b1b;">No disponible</strong></td>
                        <td>
                            <a href="/cruds/vehiculos/editar.php?id=<?= e($vid) ?>" class="btn btn-warn btn-sm">Editar</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../vistas/footer.php'; ?>