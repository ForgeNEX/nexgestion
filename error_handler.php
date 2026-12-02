<?php
// error_handler.php - frontera global de errores y excepciones del CRM.

require_once __DIR__ . '/src/Http/ErrorResponse.php';

// Los detalles completos van al log interno; nunca deben formar parte de la
// respuesta HTTP aunque el hosting tenga display_errors habilitado por error.
if (PHP_SAPI !== 'cli') {
    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
    @ini_set('log_errors', '1');
}

function crm_error_log_internal(string $message, array $context = []): void
{
    $payload = $context !== [] ? ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
    if (function_exists('app_log')) {
        try {
            app_log()->error($message, $context);
            return;
        } catch (Throwable) {
        }
    }
    error_log('[crm-error] ' . $message . $payload);
}

function crm_error_fail_cli(string $requestId): never
{
    fwrite(STDERR, 'Error interno no controlado. ID de solicitud: ' . $requestId . PHP_EOL);
    exit(1);
}

function crm_global_exception_handler(Throwable $exception): never
{
    if (ob_get_length()) {
        ob_clean();
    }

    $context = [
        'code' => 'internal_error',
        'source_file' => $exception->getFile(),
        'source_line' => $exception->getLine(),
    ];
    $requestId = crm_error_request_id();
    crm_error_log_internal('Excepción no controlada.', [
        'request_id' => $requestId,
        'exception' => get_class($exception),
        'message' => $exception->getMessage(),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'trace' => $exception->getTraceAsString(),
        'path' => crm_error_request_path(),
        'method' => crm_error_method(),
    ]);
    if (PHP_SAPI === 'cli') {
        crm_error_fail_cli($requestId);
    }
    crm_error_render(500, $context);
}

function crm_global_error_handler(int $level, string $message, string $file, int $line): bool
{
    if (in_array($level, [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
        if (ob_get_length()) {
            ob_clean();
        }
        $requestId = crm_error_request_id();
        crm_error_log_internal('Error fatal de PHP.', [
            'request_id' => $requestId,
            'level' => $level,
            'message' => $message,
            'file' => $file,
            'line' => $line,
            'path' => crm_error_request_path(),
            'method' => crm_error_method(),
        ]);
        if (PHP_SAPI === 'cli') {
            crm_error_fail_cli($requestId);
        }
        crm_error_render(500, [
            'code' => 'internal_error',
            'source_file' => $file,
            'source_line' => $line,
        ]);
    }

    return false;
}

function crm_global_shutdown_handler(): void
{
    $error = error_get_last();
    if (!is_array($error) || !in_array((int) ($error['type'] ?? 0), [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
        return;
    }

    if (ob_get_length()) {
        ob_clean();
    }
    $requestId = crm_error_request_id();
    crm_error_log_internal('Error fatal durante shutdown.', [
        'request_id' => $requestId,
        'level' => (int) ($error['type'] ?? 0),
        'message' => (string) ($error['message'] ?? ''),
        'file' => (string) ($error['file'] ?? ''),
        'line' => (int) ($error['line'] ?? 0),
        'path' => crm_error_request_path(),
        'method' => crm_error_method(),
    ]);
    if (PHP_SAPI === 'cli') {
        crm_error_fail_cli($requestId);
    }
    crm_error_render(500, [
        'code' => 'internal_error',
        'source_file' => (string) ($error['file'] ?? ''),
        'source_line' => (int) ($error['line'] ?? 0),
    ]);
}

// Configurar los manejadores para que estén activos en toda la aplicación
set_exception_handler('crm_global_exception_handler');
set_error_handler('crm_global_error_handler');
register_shutdown_function('crm_global_shutdown_handler');
