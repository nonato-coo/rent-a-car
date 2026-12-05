<?php
require_once __DIR__ . '/../config.php';

class ApiClient
{
    public static function request(
        string $method,
        string $endpoint,
        ?array $data = null,
        ?string $token = null
    ): array {
        $url = rtrim(API_BASE_URL, '/') . '/' . ltrim($endpoint, '/');

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
        ];

        $authToken = $token ?? ($_SESSION['token'] ?? null);

        if ($authToken) {
            $headers[] = 'Authorization: Bearer ' . $authToken;
        }

        $method = strtoupper($method);
        $options = [
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers) . "\r\n",
                'ignore_errors' => true,
                'timeout' => 10,
            ],
        ];

        if ($data !== null && in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            try {
                $options['http']['content'] = json_encode(
                    $data,
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                );
            } catch (JsonException $e) {
                return [
                    'ok' => false,
                    'status' => 0,
                    'data' => null,
                    'error' => 'No se pudieron convertir los datos a JSON.',
                ];
            }
        }

        $context = stream_context_create($options);
        $rawBody = @file_get_contents($url, false, $context);

        $responseHeaders = $http_response_header ?? [];
        $statusCode = 0;

        if (
            isset($responseHeaders[0]) &&
            preg_match('/HTTP\/\S+\s+(\d+)/', $responseHeaders[0], $matches)
        ) {
            $statusCode = (int) $matches[1];
        }

        if ($rawBody === false) {
            return [
                'ok' => false,
                'status' => $statusCode,
                'data' => null,
                'error' => 'No fue posible comunicarse con el servidor API.',
            ];
        }

        if (trim($rawBody) === '') {
            $decoded = null;
        } else {
            try {
                $decoded = json_decode(
                    $rawBody,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
            } catch (JsonException $e) {
                return [
                    'ok' => false,
                    'status' => $statusCode,
                    'data' => $rawBody,
                    'error' => 'La API devolvió una respuesta JSON inválida.',
                ];
            }
        }

        $ok = $statusCode >= 200 && $statusCode < 300;

        return [
            'ok' => $ok,
            'status' => $statusCode,
            'data' => $decoded,
            'error' => $ok ? null : 'La API respondió con HTTP ' . $statusCode . '.',
        ];
    }

    public static function get(string $endpoint): array
    {
        return self::request('GET', $endpoint);
    }

    public static function post(string $endpoint, array $data): array
    {
        return self::request('POST', $endpoint, $data);
    }

    public static function put(string $endpoint, array $data): array
    {
        return self::request('PUT', $endpoint, $data);
    }

    public static function delete(string $endpoint): array
    {
        return self::request('DELETE', $endpoint);
    }
}
