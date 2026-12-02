<?php
declare(strict_types=1);

/**
 * Contrato transversal de errores del CRM.
 *
 * Este archivo no depende de helpers ni de la base de datos: el manejador
 * global también debe poder usarlo cuando falla el bootstrap de la aplicación.
 */

if (!function_exists('crm_error_request_id')) {
    function crm_error_request_id(): string
    {
        $existing = trim((string) ($_SERVER['CRM_REQUEST_ID'] ?? ''));
        if ($existing !== '' && preg_match('/^[a-f0-9]{8,64}$/i', $existing) === 1) {
            return strtolower($existing);
        }

        try {
            $generated = bin2hex(random_bytes(8));
        } catch (Throwable) {
            $generated = substr(sha1((string) microtime(true) . '|' . mt_rand()), 0, 16);
        }
        $_SERVER['CRM_REQUEST_ID'] = $generated;
        return $generated;
    }
}

if (!function_exists('crm_error_request_path')) {
    function crm_error_request_path(): string
    {
        $raw = (string) ($_SERVER['REQUEST_URI'] ?? ($_SERVER['PHP_SELF'] ?? '/'));
        $path = (string) (parse_url($raw, PHP_URL_PATH) ?? '/');
        $path = preg_replace('/[\x00-\x1F\x7F]/u', '', $path) ?: '/';
        return mb_substr($path, 0, 240, 'UTF-8');
    }
}

if (!function_exists('crm_error_method')) {
    function crm_error_method(): string
    {
        $method = strtoupper(trim((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')));
        return preg_match('/^[A-Z]{3,10}$/', $method) === 1 ? $method : 'GET';
    }
}

if (!function_exists('crm_error_is_htmx')) {
    function crm_error_is_htmx(): bool
    {
        return strtolower(trim((string) ($_SERVER['HTTP_HX_REQUEST'] ?? ''))) === 'true';
    }
}

if (!function_exists('crm_error_wants_json')) {
    function crm_error_wants_json(): bool
    {
        if (defined('API_REQUEST') && API_REQUEST === true) {
            return true;
        }
        if (crm_error_is_htmx()) {
            return false;
        }

        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        return str_contains($accept, 'application/json') && !str_contains($accept, 'text/html');
    }
}

if (!function_exists('crm_error_base_path')) {
    function crm_error_base_path(): string
    {
        if (function_exists('app_path')) {
            return rtrim((string) app_path(''), '/');
        }

        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $directory = str_replace('\\', '/', dirname($script));
        return $directory === '/' || $directory === '.' ? '' : rtrim($directory, '/');
    }
}

if (!function_exists('crm_error_url')) {
    function crm_error_url(string $path): string
    {
        $base = crm_error_base_path();
        return ($base !== '' ? $base : '') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('crm_error_report_token')) {
    function crm_error_report_token(string $requestId, int $timestamp): string
    {
        $key = defined('APP_CRYPTO_KEY') ? (string) APP_CRYPTO_KEY : (string) getenv('APP_CRYPTO_KEY');
        if ($key === '' || strlen($key) < 16 || $requestId === '' || $timestamp <= 0) {
            return '';
        }

        $message = $timestamp . '|' . $requestId;
        return $timestamp . '.' . hash_hmac('sha256', $message, $key);
    }
}

if (!function_exists('crm_error_validate_report_token')) {
    function crm_error_validate_report_token(string $token, string $requestId, int $now, int $ttl = 1800): bool
    {
        $parts = explode('.', trim($token), 2);
        if (count($parts) !== 2 || !ctype_digit($parts[0])) {
            return false;
        }

        $timestamp = (int) $parts[0];
        if ($timestamp <= 0 || abs($now - $timestamp) > max(60, $ttl)) {
            return false;
        }

        $expected = crm_error_report_token($requestId, $timestamp);
        return $expected !== '' && hash_equals($expected, trim($token));
    }
}

if (!function_exists('crm_error_status')) {
    function crm_error_status(int $status): int
    {
        return $status >= 400 && $status <= 599 ? $status : 500;
    }
}

if (!function_exists('crm_error_catalog')) {
    function crm_error_catalog(int $status, string $code = ''): array
    {
        if ($status === 401 && in_array($code, ['unauthenticated', 'idle_timeout_expired'], true)) {
            return ['title' => 'Tu sesión ha caducado', 'description' => 'Vuelve a iniciar sesión para continuar trabajando con seguridad.', 'kind' => 'session'];
        }

        $catalog = [
            400 => ['title' => 'Solicitud no válida', 'description' => 'No pudimos interpretar la solicitud. Revisa los datos e inténtalo de nuevo.', 'kind' => 'warning'],
            401 => ['title' => 'Necesitas iniciar sesión', 'description' => 'Esta operación requiere una sesión activa.', 'kind' => 'session'],
            403 => ['title' => 'Acceso no permitido', 'description' => 'Tu cuenta no tiene autorización para realizar esta operación.', 'kind' => 'warning'],
            404 => ['title' => 'No encontramos esta página', 'description' => 'El recurso puede haberse movido, eliminado o la dirección puede no ser válida.', 'kind' => 'neutral'],
            405 => ['title' => 'Operación no permitida', 'description' => 'La operación solicitada no está disponible en este recurso.', 'kind' => 'warning'],
            408 => ['title' => 'La solicitud tardó demasiado', 'description' => 'El servicio no recibió una respuesta a tiempo. Puedes intentarlo de nuevo.', 'kind' => 'warning'],
            419 => ['title' => 'La sesión del formulario caducó', 'description' => 'Actualiza la pantalla y vuelve a enviar la información.', 'kind' => 'session'],
            422 => ['title' => 'Revisa los datos', 'description' => 'Hay información que necesita corregirse antes de completar la operación.', 'kind' => 'warning'],
            429 => ['title' => 'Demasiadas solicitudes', 'description' => 'Hemos protegido el servicio temporalmente. Espera unos instantes y vuelve a intentarlo.', 'kind' => 'warning'],
            500 => ['title' => 'Estamos trabajando en ello', 'description' => 'Se produjo un error inesperado. El equipo puede localizarlo con el identificador de esta pantalla.', 'kind' => 'danger'],
            502 => ['title' => 'Servicio temporalmente no disponible', 'description' => 'Un servicio intermedio no respondió correctamente. Inténtalo de nuevo en unos instantes.', 'kind' => 'danger'],
            503 => ['title' => 'Servicio temporalmente no disponible', 'description' => 'El servicio está ocupado o en mantenimiento. Inténtalo de nuevo en unos instantes.', 'kind' => 'danger'],
            504 => ['title' => 'El servicio tardó demasiado', 'description' => 'La operación no terminó a tiempo. Puedes reintentarlo sin cambiar tus datos.', 'kind' => 'danger'],
        ];

        return $catalog[$status] ?? ['title' => 'No pudimos completar la operación', 'description' => 'Ha ocurrido un problema inesperado. Puedes volver a intentarlo o reportarlo al equipo.', 'kind' => 'danger'];
    }
}

if (!function_exists('crm_error_context')) {
    function crm_error_context(int $status = 500, array $extra = []): array
    {
        $status = crm_error_status($status);
        $code = trim((string) ($extra['code'] ?? ''));
        $catalog = crm_error_catalog($status, $code);
        $requestId = crm_error_request_id();
        $timestamp = time();
        $sourceFile = trim((string) ($extra['source_file'] ?? ''));
        $sourceLine = (int) ($extra['source_line'] ?? 0);
        $source = $sourceFile !== '' ? basename($sourceFile) . ($sourceLine > 0 ? ':' . $sourceLine : '') : '';

        return [
            'status' => $status,
            'code' => $code,
            'title' => trim((string) ($extra['title'] ?? $catalog['title'])),
            'description' => trim((string) ($extra['description'] ?? $catalog['description'])),
            'kind' => (string) ($extra['kind'] ?? $catalog['kind']),
            'request_id' => $requestId,
            'timestamp' => $timestamp,
            'occurred_at' => gmdate('Y-m-d\TH:i:s\Z', $timestamp),
            'method' => crm_error_method(),
            'path' => crm_error_request_path(),
            'source' => mb_substr($source, 0, 180, 'UTF-8'),
            'report_token' => crm_error_report_token($requestId, $timestamp),
            'report_url' => crm_error_url('actions/errors/report.php'),
        ];
    }
}

if (!function_exists('crm_error_emit_json')) {
    function crm_error_emit_json(int $status, array $extra = []): never
    {
        $context = crm_error_context($status, $extra);
        $message = $status >= 500
            ? 'No se pudo completar la operación por un error interno.'
            : $context['description'];
        $payload = [
            'ok' => false,
            'message' => $message,
            'error_code' => $context['code'] !== '' ? $context['code'] : 'http_' . $status,
            'request_id' => $context['request_id'],
        ];
        $correlationId = trim((string) ($_SERVER['HTTP_X_CORRELATION_ID'] ?? ''));
        if ($correlationId === '') {
            $correlationId = $context['request_id'];
        }
        $payload['correlation_id'] = mb_substr($correlationId, 0, 120, 'UTF-8');

        if (!headers_sent()) {
            http_response_code($status);
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Content-Type: application/json; charset=utf-8');
            header('X-Request-Id: ' . $context['request_id']);
            header('X-Correlation-Id: ' . $payload['correlation_id']);
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('crm_error_render')) {
    function crm_error_render(int $status, array $extra = []): never
    {
        if (crm_error_wants_json()) {
            crm_error_emit_json($status, $extra);
        }

        $context = crm_error_context($status, $extra);
        $GLOBALS['crm_error_context'] = $context;
        if (!headers_sent()) {
            http_response_code($context['status']);
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('X-Request-Id: ' . $context['request_id']);
            header('Content-Type: text/html; charset=utf-8');
        }
        require dirname(__DIR__, 2) . '/error.php';
        exit;
    }
}
