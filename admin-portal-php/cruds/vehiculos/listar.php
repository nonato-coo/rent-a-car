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
$vehiculos = $extraerLista($servicioVehiculos->listar(), 'vehiculos');

$busqueda = trim((string) ($_GET['q'] ?? ''));

if ($busqueda !== '') {
    $needle = mb_strtolower($busqueda);

    $vehiculos = array_values(array_filter(
        $vehiculos,
        static fn(array $v): bool =>
            str_contains(mb_strtolower((string) ($v['marca'] ?? '')), $needle) ||
            str_contains(mb_strtolower((string) ($v['modelo'] ?? '')), $needle) ||
            str_contains(mb_strtolower((string) ($v['categoria'] ?? '')), $needle) ||
            str_contains(mb_strtolower((string) ($v['anio'] ?? '')), $needle)
    ));
}

$inventario = array_map(
    static function (array $v): array {
        $stockTotal = max(0, (int) ($v['stock_total'] ?? 0));
        $habilitado = !empty($v['habilitado']);

        // FastAPI es la autoridad del inventario disponible.
        $disponiblesApi = max(
            0,
            (int) ($v['disponibles'] ?? 0)
        );

        $stockDisponible = $habilitado
            ? min($stockTotal, $disponiblesApi)
            : 0;

        $ocupadas = max(0, $stockTotal - $stockDisponible);

        $motivos = [];

        if (!$habilitado) {
            $motivos[] = 'Lote deshabilitado';
        }

        if ($ocupadas > 0 && $habilitado) {
            $motivos[] = $ocupadas . ' unidad(es) no disponible(s)';
        }

        if ($stockTotal <= 0) {
            $motivos[] = 'Sin stock';
        }

        return array_merge($v, [
            '_stock_total' => $stockTotal,
            '_stock_disponible' => $stockDisponible,
            '_ocupadas' => $ocupadas,
            '_disponible' => $habilitado && $stockDisponible > 0,
            '_motivo' => !empty($motivos)
                ? implode(' · ', $motivos)
                : 'Sin unidades disponibles',
        ]);
    },
    $vehiculos
);

$lotesDisponibles = array_values(array_filter(
    $inventario,
    static fn(array $v): bool => !empty($v['_disponible'])
));

$lotesNoDisponibles = array_values(array_filter(
    $inventario,
    static fn(array $v): bool => empty($v['_disponible'])
));

$mensaje = trim((string) ($_GET['msg'] ?? ''));
$error = trim((string) ($_GET['err'] ?? ''));

$tituloPagina = 'Inventario de Vehículos — Rent a Car';
require_once __DIR__ . '/../../vistas/header.php';
?>

<div class="container">

    <?php if ($mensaje !== ''): ?>
        <div class="alert-ok"><?= e($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert-err"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="card" style="margin-bottom:1.5rem;">
        <div class="header-row">
            <div>
                <h2 style="margin:0;">Inventario de Vehículos Disponibles</h2>
                <small style="color:#64748b;">
                    Lotes disponibles: <?= count($lotesDisponibles) ?>
                    |
                    Lotes no disponibles: <?= count($lotesNoDisponibles) ?>
                </small>
            </div>

            <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap;">
                <form
                    method="GET"
                    action="/cruds/vehiculos/listar.php"
                    style="display:flex;gap:0.4rem;margin:0;"
                >
                    <input
                        type="text"
                        name="q"
                        placeholder="Buscar marca, modelo, año o categoría..."
                        value="<?= e($busqueda) ?>"
                    >

                    <button type="submit" class="btn btn-sec">Buscar</button>

                    <?php if ($busqueda !== ''): ?>
                        <a href="/cruds/vehiculos/listar.php" class="btn btn-sec">
                            Limpiar
                        </a>
                    <?php endif; ?>
                </form>

                <a href="/cruds/vehiculos/crear.php" class="btn">
                    + Nuevo Lote
                </a>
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
                    <th>Acciones</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($lotesDisponibles)): ?>
                    <tr>
                        <td colspan="7">No hay vehículos disponibles.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($lotesDisponibles as $v): ?>
                        <?php $vid = (int) ($v['id'] ?? 0); ?>

                        <tr>
                            <td><?= e($vid) ?></td>

                            <td>
                                <strong>
                                    <?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?>
                                </strong>
                            </td>

                            <td><?= e($v['anio'] ?? '') ?></td>
                            <td><?= e($v['categoria'] ?? '') ?></td>

                            <td>
                                $<?= e(number_format(
                                    (float) ($v['precio_por_dia'] ?? 0),
                                    2
                                )) ?>
                            </td>

                            <td>
                                <strong><?= e($v['_stock_disponible']) ?></strong>
                                / <?= e($v['_stock_total']) ?>
                            </td>

                            <td style="display:flex;gap:0.4rem;flex-wrap:wrap;">
                                <a
                                    href="/cruds/vehiculos/editar.php?id=<?= e($vid) ?>"
                                    class="btn btn-warn btn-sm"
                                >
                                    Editar
                                </a>

                                <form
                                    method="POST"
                                    action="/cruds/vehiculos/eliminar.php"
                                    style="margin:0;"
                                    onsubmit="return confirm('¿Deshabilitar el lote #<?= e($vid) ?>?');"
                                >
                                    <input type="hidden" name="id" value="<?= e($vid) ?>">

                                    <button type="submit" class="btn btn-danger btn-sm">
                                        Deshabilitar
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card" style="border-left:4px solid #dc2626;">
        <div class="header-row">
            <div>
                <h3 style="margin:0;color:#991b1b;">
                    Vehículos No Disponibles (<?= count($lotesNoDisponibles) ?>)
                </h3>

                <small style="color:#64748b;">
                    Lotes deshabilitados, sin stock o sin unidades disponibles.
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
                    <th>No disponibles / Total</th>
                    <th>Motivo</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>

            <tbody>
                <?php if (empty($lotesNoDisponibles)): ?>
                    <tr>
                        <td colspan="8">
                            Todos los lotes tienen unidades disponibles.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($lotesNoDisponibles as $v): ?>
                        <?php $vid = (int) ($v['id'] ?? 0); ?>

                        <tr style="background:#fef2f2;">
                            <td>#<?= e($vid) ?></td>

                            <td>
                                <strong>
                                    <?= e(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) ?>
                                </strong>
                            </td>

                            <td><?= e($v['anio'] ?? '') ?></td>
                            <td><?= e($v['categoria'] ?? '') ?></td>

                            <td>
                                <strong><?= e($v['_ocupadas']) ?></strong>
                                / <?= e($v['_stock_total']) ?>
                            </td>

                            <td><?= e($v['_motivo']) ?></td>

                            <td>
                                <strong style="color:#991b1b;">
                                    No disponible
                                </strong>
                            </td>

                            <td>
                                <a
                                    href="/cruds/vehiculos/editar.php?id=<?= e($vid) ?>"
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