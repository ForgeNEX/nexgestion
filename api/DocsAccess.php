<?php
/**
 * Control común de acceso y cabeceras para superficies documentales de la API.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/auth.php';

if (!function_exists('api_docs_visibility')) {
    function api_docs_visibility(): string
    {
        $visibility = 'public';
        if (function_exists('app_env')) {
            $candidate = strtolower(trim((string) app_env('API_DOCS_VISIBILITY', 'public')));
            if (in_array($candidate, ['public', 'staff', 'disabled'], true)) {
                $visibility = $candidate;
            }
        }
        return $visibility;
    }
}

if (!function_exists('api_docs_deny')) {
    function api_docs_deny(string $responseType, int $status, string $message): never
    {
        http_response_code($status);
        if ($responseType === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Acceso no disponible</title></head><body><h1>'
            . htmlspecialchars((string) $status, ENT_QUOTES, 'UTF-8')
            . '</h1><p>'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '</p></body></html>';
        exit;
    }
}

if (!function_exists('api_docs_bootstrap')) {
    function api_docs_bootstrap(string $responseType = 'html'): void
    {
        global $pdo;

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            api_docs_deny($responseType, 405, 'Metodo HTTP no permitido');
        }

        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Cache-Control: private, no-store, max-age=0');

        $visibility = api_docs_visibility();
        if ($visibility === 'disabled') {
            api_docs_deny($responseType, 404, 'Superficie documental deshabilitada');
        }

        if ($visibility === 'staff') {
            $user = isset($pdo) ? auth_get_current_user($pdo) : null;
            if (!is_array($user) || (int) ($user['id'] ?? 0) <= 0) {
                api_docs_deny($responseType, 401, 'Se requiere sesion staff');
            }
        }
    }
}
