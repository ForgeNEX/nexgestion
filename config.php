<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// config.php - Configuración global del sistema

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/error_handler.php';

if (!function_exists('app_load_env_fallback')) {
    function app_load_env_fallback(string $envPath): void
    {
        if (!is_file($envPath)) {
            return;
        }

        $raw = @file_get_contents($envPath);
        if (!is_string($raw) || $raw === '') {
            return;
        }

        $lines = preg_split('/\R/u', $raw) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $parts = explode('=', $trimmed, 2);
            if (count($parts) !== 2) {
                continue;
            }

            $key = ltrim(trim($parts[0]), "\xEF\xBB\xBF");
            $value = trim($parts[1]);
            if ($key === '') {
                continue;
            }

            $processValue = getenv($key);
            if (
                (array_key_exists($key, $_ENV) && $_ENV[$key] !== '')
                || (array_key_exists($key, $_SERVER) && $_SERVER[$key] !== '')
                || ($processValue !== false && $processValue !== '')
            ) {
                continue;
            }

            if (strlen($value) >= 2) {
                $first = $value[0];
                $last = $value[strlen($value) - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                    if ($first === '"') {
                        $value = strtr($value, [
                            '\n' => "\n",
                            '\r' => "\r",
                            '\t' => "\t",
                            '\"' => '"',
                            '\\\\' => '\\',
                        ]);
                    }
                }
            }

            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

$envPath = __DIR__ . DIRECTORY_SEPARATOR . '.env';
if (class_exists(\Dotenv\Dotenv::class) && is_file($envPath)) {
    try {
        \Dotenv\Dotenv::createImmutable(__DIR__)->safeLoad();
    } catch (Throwable $e) {
        // fallback parser below.
    }
}
app_load_env_fallback($envPath);

if (!function_exists('app_env')) {
    function app_env(string $key, $default = null)
    {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return $value;
        }
        if (array_key_exists($key, $_ENV) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER) && $_SERVER[$key] !== '') {
            return $_SERVER[$key];
        }
        return $default;
    }
}

if (!defined('APP_NAME')) {
    define('APP_NAME', (string) app_env('APP_NAME', 'NEXGestión'));
}
if (!defined('APP_VERSION')) {
    define('APP_VERSION', (string) app_env('APP_VERSION', '1.1.0'));
}

if (!function_exists('app_is_https')) {
    function app_is_https(): bool
    {
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off') {
            return true;
        }
        $proto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        return $proto === 'https';
    }
}

if (!function_exists('app_bootstrap_security')) {
    function app_bootstrap_security(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        if (session_status() === PHP_SESSION_NONE) {
            $sessionDriver = strtolower(trim((string) app_env('SESSION_DRIVER', 'files')));
            if ($sessionDriver === 'redis') {
                if (extension_loaded('redis')) {
                    $redisHost = trim((string) app_env('SESSION_REDIS_HOST', (string) app_env('REDIS_HOST', '127.0.0.1')));
                    $redisPort = (int) app_env('SESSION_REDIS_PORT', (int) app_env('REDIS_PORT', 6379));
                    $redisDb = (int) app_env('SESSION_REDIS_DB', 1);
                    $redisPassword = trim((string) app_env('SESSION_REDIS_PASSWORD', (string) app_env('REDIS_PASSWORD', '')));
                    $redisPrefix = trim((string) app_env('SESSION_REDIS_PREFIX', 'sess:crm:'));

                    $query = [
                        'database=' . max(0, $redisDb),
                    ];
                    if ($redisPrefix !== '') {
                        $query[] = 'prefix=' . rawurlencode($redisPrefix);
                    }
                    if ($redisPassword !== '') {
                        $query[] = 'auth=' . rawurlencode($redisPassword);
                    }

                    $savePath = 'tcp://' . ($redisHost !== '' ? $redisHost : '127.0.0.1') . ':' . ($redisPort > 0 ? $redisPort : 6379);
                    if (!empty($query)) {
                        $savePath .= '?' . implode('&', $query);
                    }

                    ini_set('session.save_handler', 'redis');
                    ini_set('session.save_path', $savePath);
                } else {
                    error_log('[session] SESSION_DRIVER=redis solicitado pero extensión redis no disponible; fallback a files.');
                    ini_set('session.save_handler', 'files');
                }
            } else {
                ini_set('session.save_handler', 'files');
                $sessionFilesPath = trim((string) app_env('SESSION_FILES_PATH', ''));
                if ($sessionFilesPath !== '') {
                    ini_set('session.save_path', $sessionFilesPath);
                }
            }

            $sessionName = trim((string) app_env('SESSION_COOKIE_NAME', 'CRMSESSID'));
            if ($sessionName === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $sessionName)) {
                $sessionName = 'CRMSESSID';
            }
            session_name($sessionName);

            $sessionPath = trim((string) app_env('SESSION_COOKIE_PATH', '/'));
            if ($sessionPath === '' || $sessionPath[0] !== '/') {
                $sessionPath = '/';
            }
            $sessionDomain = trim((string) app_env('SESSION_COOKIE_DOMAIN', ''));
            $sessionSameSite = trim((string) app_env('SESSION_COOKIE_SAMESITE', 'Lax'));
            if (!in_array(strtolower($sessionSameSite), ['lax', 'strict', 'none'], true)) {
                $sessionSameSite = 'Lax';
            }

            session_set_cookie_params([
                'lifetime' => 0,
                'path' => $sessionPath,
                'domain' => $sessionDomain,
                'secure' => app_is_https(),
                'httponly' => true,
                'samesite' => $sessionSameSite,
            ]);
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_strict_mode', '1');
            ini_set('session.cookie_httponly', '1');
            ini_set('session.cookie_secure', app_is_https() ? '1' : '0');
            ini_set('session.cookie_samesite', $sessionSameSite);
            ini_set('session.cookie_path', $sessionPath);
            if ($sessionDomain !== '') {
                ini_set('session.cookie_domain', $sessionDomain);
            }
        }

        if (!headers_sent()) {
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('X-Frame-Options: SAMEORIGIN');
            // Permitir geolocalización en mismo origen para módulos como fichador.
            header('Permissions-Policy: geolocation=(self), microphone=(), camera=()');
            if (app_is_https()) {
                header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
            }

            $csp = implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "object-src 'none'",
                "frame-ancestors 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://challenges.cloudflare.com",
                // CoreFilePond crea workers blob: para validar y previsualizar
                // archivos locales; no autoriza scripts blob: en la página.
                "worker-src 'self' blob:",
                "style-src 'self' 'unsafe-inline'",
                "font-src 'self' data:",
                "img-src 'self' data: blob: https:",
                "connect-src 'self' https:",
                "frame-src 'self' https://challenges.cloudflare.com https://www.youtube-nocookie.com https://www.youtube.com",
            ]);
            header('Content-Security-Policy: ' . $csp);
        }
    }
}

app_bootstrap_security();
if (!defined('APP_CRYPTO_KEY')) {
    define('APP_CRYPTO_KEY', (string) app_env('APP_CRYPTO_KEY', ''));
}
if (!defined('CRM_INSTALLED')) {
    $installedEnv = (string) app_env('CRM_INSTALLED', 'false');
    $installed = filter_var($installedEnv, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    define('CRM_INSTALLED', $installed === null ? false : $installed);
}

// Configuración de la Base de Datos
if (!defined('DB_DRIVER')) {
    define('DB_DRIVER', (string) app_env('DB_DRIVER', 'mysql')); // mysql | sqlite
}
if (!defined('DB_HOST')) {
    define('DB_HOST', (string) app_env('DB_HOST', '127.0.0.1'));
}
if (!defined('DB_PORT')) {
    define('DB_PORT', (int) app_env('DB_PORT', 3306));
}
if (!defined('DB_NAME')) {
    define('DB_NAME', (string) app_env('DB_NAME', 'crm'));
}
if (!defined('DB_USER')) {
    define('DB_USER', (string) app_env('DB_USER', 'root'));
}
if (!defined('DB_PASS')) {
    define('DB_PASS', (string) app_env('DB_PASS', ''));
}
if (!defined('DB_PATH')) {
    define('DB_PATH', (string) app_env('DB_PATH', __DIR__ . '/storage/crm.sqlite'));
}

// Configuración de Logging
if (!defined('LOG_LEVEL')) {
    define('LOG_LEVEL', (string) app_env('LOG_LEVEL', 'debug')); // debug|info|warning|error
}
if (!defined('LOG_PATH')) {
    $rawLogPath = (string) app_env('LOG_PATH', '');
    define('LOG_PATH', $rawLogPath !== '' ? $rawLogPath : __DIR__ . '/storage/logs');
}

// Configuración de Cache
if (!defined('CACHE_DRIVER')) {
    define('CACHE_DRIVER', (string) app_env('CACHE_DRIVER', 'file')); // file | redis
}
if (!defined('CACHE_PATH')) {
    $rawCachePath = (string) app_env('CACHE_PATH', '');
    define('CACHE_PATH', $rawCachePath !== '' ? $rawCachePath : __DIR__ . '/storage/cache');
}

// Configuración de Redis
if (!defined('REDIS_HOST')) {
    define('REDIS_HOST', (string) app_env('REDIS_HOST', '127.0.0.1'));
}
if (!defined('REDIS_PORT')) {
    define('REDIS_PORT', (int) app_env('REDIS_PORT', 6379));
}
if (!defined('REDIS_PASSWORD')) {
    define('REDIS_PASSWORD', (string) app_env('REDIS_PASSWORD', ''));
}
if (!defined('REDIS_DB')) {
    define('REDIS_DB', (int) app_env('REDIS_DB', 0));
}
if (!defined('REDIS_PREFIX')) {
    define('REDIS_PREFIX', (string) app_env('REDIS_PREFIX', 'crm:'));
}

// Configuración de Colores (Robotics Lab Design)
if (!defined('COLOR_PRIMARY')) {
    define('COLOR_PRIMARY', (string) app_env('COLOR_PRIMARY', '#17191C'));
}
if (!defined('COLOR_SECONDARY')) {
    define('COLOR_SECONDARY', (string) app_env('COLOR_SECONDARY', '#636870'));
}
if (!defined('COLOR_TERTIARY')) {
    define('COLOR_TERTIARY', (string) app_env('COLOR_TERTIARY', '#FF6A00'));
}
if (!defined('COLOR_NEUTRAL')) {
    define('COLOR_NEUTRAL', (string) app_env('COLOR_NEUTRAL', '#F2F3F5'));
}
if (!defined('COLOR_SURFACE')) {
    define('COLOR_SURFACE', (string) app_env('COLOR_SURFACE', '#FFFFFF'));
}
if (!defined('CALENDAR_ENGINE')) {
    // Calendar engine: legacy | fullcalendar
    define('CALENDAR_ENGINE', strtolower(trim((string) app_env('CALENDAR_ENGINE', 'fullcalendar'))));
}
if (!defined('THEME_DESIGN_SYSTEM_V2_ENABLED')) {
    define(
        'THEME_DESIGN_SYSTEM_V2_ENABLED',
        (bool) filter_var((string) app_env('THEME_DESIGN_SYSTEM_V2_ENABLED', '1'), FILTER_VALIDATE_BOOLEAN)
    );
}

if (!defined('CONTROL_PLANE_URL')) {
    define('CONTROL_PLANE_URL', rtrim((string) app_env('CONTROL_PLANE_URL', ''), '/'));
}
if (!defined('CONTROL_PLANE_INTEGRATION_CLIENT_ID')) {
    define('CONTROL_PLANE_INTEGRATION_CLIENT_ID', (string) app_env('CONTROL_PLANE_INTEGRATION_CLIENT_ID', ''));
}
if (!defined('CONTROL_PLANE_INTEGRATION_CLIENT_SECRET')) {
    define('CONTROL_PLANE_INTEGRATION_CLIENT_SECRET', (string) app_env('CONTROL_PLANE_INTEGRATION_CLIENT_SECRET', ''));
}
