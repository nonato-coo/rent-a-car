<?php

function e($valor): string {
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function extraerErrorApi($data, string $porDefecto = 'Ocurrió un error al comunicarse con la API.'): string {
    if (is_array($data)) {
        if (isset($data['detail'])) {
            if (is_string($data['detail'])) {
                return $data['detail'];
            }
            if (is_array($data['detail'])) {
                $mensajes = [];
                foreach ($data['detail'] as $err) {
                    $campo = isset($err['loc']) ? end($err['loc']) : 'campo';
                    $msg   = $err['msg'] ?? 'inválido';
                    $mensajes[] = "$campo: $msg";
                }
                return implode(' | ', $mensajes);
            }
        }
        if (isset($data['mensaje']) && is_string($data['mensaje'])) {
            return $data['mensaje'];
        }
    }
    return $porDefecto;
}

function rutaFlotaJson(): string {
    $dir = __DIR__ . '/../data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    return $dir . '/flota_placas.json';
}

function leerFlota(): array {
    $ruta = rutaFlotaJson();
    if (!file_exists($ruta)) {
        return ['lotes' => [], 'alquileres' => [], 'mantenimientos' => []];
    }
    $data = json_decode((string) @file_get_contents($ruta), true);
    if (!is_array($data)) {
        return ['lotes' => [], 'alquileres' => [], 'mantenimientos' => []];
    }
    $data['lotes'] ??= [];
    $data['alquileres'] ??= [];
    $data['mantenimientos'] ??= [];
    return $data;
}

function guardarFlota(array $data): void {
    file_put_contents(
        rutaFlotaJson(),
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    );
}

function parsearPlacas(string $texto): array {
    $partes = array_map(
        fn(string $p): string => mb_strtoupper(trim($p)),
        explode(',', $texto)
    );
    return array_values(array_unique(array_filter($partes, fn(string $p): bool => $p !== '')));
}

function registrarPlacasLote(int $vehiculoId, array $placas, bool $reemplazar = false): void {
    $data = leerFlota();
    $actuales = $reemplazar ? [] : ($data['lotes'][(string) $vehiculoId] ?? []);
    $data['lotes'][(string) $vehiculoId] = array_values(array_unique(array_merge($actuales, $placas)));
    guardarFlota($data);
}

function obtenerPlacasLote(int $vehiculoId): array {
    return leerFlota()['lotes'][(string) $vehiculoId] ?? [];
}

function placasOcupadasVehiculo(int $vehiculoId, ?array $data = null): array {
    $data ??= leerFlota();
    $ocupadas = [];
    foreach ($data['alquileres'] as $info) {
        if ((int) ($info['vehiculo_id'] ?? 0) === $vehiculoId) {
            $ocupadas = array_merge($ocupadas, $info['placas'] ?? []);
        }
    }
    foreach ($data['mantenimientos'] as $info) {
        if ((int) ($info['vehiculo_id'] ?? 0) === $vehiculoId && !empty($info['placa'])) {
            $ocupadas[] = $info['placa'];
        }
    }
    return array_values(array_unique($ocupadas));
}

function darDeBajaPlaca(int $vehiculoId, string $placa): bool {
    $placa = mb_strtoupper(trim($placa));
    $data = leerFlota();
    $lista = $data['lotes'][(string) $vehiculoId] ?? [];
    $indice = array_search($placa, $lista, true);
    if ($indice === false) {
        return false;
    }
    unset($lista[$indice]);
    $data['lotes'][(string) $vehiculoId] = array_values($lista);
    guardarFlota($data);
    return true;
}

function registrarAlquilerPlacas(int $alquilerId, int $vehiculoId, int $cantidad): array {
    $data = leerFlota();
    $todas = $data['lotes'][(string) $vehiculoId] ?? [];
    $ocupadas = placasOcupadasVehiculo($vehiculoId, $data);
    $libres = array_values(array_diff($todas, $ocupadas));
    $asignadas = array_slice($libres, 0, $cantidad);

    $data['alquileres'][(string) $alquilerId] = [
        'vehiculo_id' => $vehiculoId,
        'cantidad' => $cantidad,
        'placas' => $asignadas,
    ];
    guardarFlota($data);
    return $asignadas;
}

function obtenerInfoAlquiler(int $alquilerId): array {
    return leerFlota()['alquileres'][(string) $alquilerId] ?? ['cantidad' => 1, 'placas' => []];
}

function liberarAlquiler(int $alquilerId): void {
    $data = leerFlota();
    unset($data['alquileres'][(string) $alquilerId]);
    guardarFlota($data);
}