<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// router.php - Central de fragmentos HTMX

require_once __DIR__ . '/config.php';
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}
if (!CRM_INSTALLED) {
    header('Location: install.php');
    exit;
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/src/Audit/audit.php';
require_once __DIR__ . '/src/Billing/DocumentContext.php';
require_once __DIR__ . '/src/Billing/DocumentTemplateSnapshot.php';
require_once __DIR__ . '/src/Billing/DocumentRenderer.php';

use App\Modulos\GestorModulos;
use App\Modulos\Developer\ModuleRuntimeDiagnostics;
use App\Modulos\ModuleEntityRelationService;
use App\Layout\LayoutEngine;
use App\Trash\TrashService;
use App\Triggers\TriggerEngine;

$requestStart = microtime(true);
$requestId = bin2hex(random_bytes(6));
$_SERVER['CRM_REQUEST_ID'] = $requestId;
$requestUriForLog = (string) ($_SERVER['REQUEST_URI'] ?? '');
$requestMethodForLog = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$requestViewForLog = (string) ($_GET['view'] ?? '');
$requestActionForLog = (string) ($_GET['action'] ?? '');
$routerVerboseRequestLog = filter_var(
    (string) app_env('ROUTER_REQUEST_TRACE', 'false'),
    FILTER_VALIDATE_BOOL
);
if ($routerVerboseRequestLog) {
    error_log(sprintf(
        '[REQ:%s] START %s %s view=%s action=%s',
        $requestId,
        $requestMethodForLog,
        $requestUriForLog,
        $requestViewForLog,
        $requestActionForLog
    ));
}
register_shutdown_function(static function () use ($requestStart, $requestId, $requestMethodForLog, $requestUriForLog, $requestViewForLog, $requestActionForLog): void {
    $durationMs = (microtime(true) - $requestStart) * 1000;
    $status = http_response_code();
    $lastError = error_get_last();
    $routerVerboseRequestLog = filter_var(
        (string) app_env('ROUTER_REQUEST_TRACE', 'false'),
        FILTER_VALIDATE_BOOL
    );
    if (is_array($lastError)) {
        error_log(sprintf(
            '[REQ:%s] END status=%d dur=%.1fms view=%s action=%s FATAL=%s',
            $requestId,
            $status,
            $durationMs,
            $requestViewForLog,
            $requestActionForLog,
            (string) ($lastError['message'] ?? 'unknown')
        ));
        return;
    }
    if ($durationMs >= 2000 || $routerVerboseRequestLog) {
        $level = $durationMs >= 2000 ? 'SLOW' : 'END';
        error_log(sprintf(
            '[REQ:%s] %s status=%d dur=%.1fms view=%s action=%s method=%s uri=%s',
            $requestId,
            $level,
            $status,
            $durationMs,
            $requestViewForLog,
            $requestActionForLog,
            $requestMethodForLog,
            $requestUriForLog
        ));
    }
});

$gestor_modulos = new GestorModulos($pdo, __DIR__);
TriggerEngine::registerHooks($gestor_modulos, $pdo);

if (!function_exists('calendar_sync_token_load')) {
    function calendar_sync_token_load(PDO $pdo, int $userId): ?string
    {
        if ($userId <= 0) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT setting_value FROM user_settings WHERE user_id = :user_id AND setting_key = :setting_key LIMIT 1');
        $stmt->execute([
            ':user_id' => $userId,
            ':setting_key' => 'calendar_ics_token_v1',
        ]);
        $token = trim((string) ($stmt->fetchColumn() ?: ''));
        return $token !== '' ? $token : null;
    }
}

if (!function_exists('calendar_sync_token_save')) {
    function calendar_sync_token_save(PDO $pdo, int $userId, string $token): void
    {
        if ($userId <= 0 || $token === '') {
            return;
        }
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $sql = '
                INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
                VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(user_id, setting_key) DO UPDATE SET
                    setting_value = excluded.setting_value,
                    updated_at = CURRENT_TIMESTAMP
            ';
        } else {
            $sql = '
                INSERT INTO user_settings (user_id, setting_key, setting_value, created_at, updated_at)
                VALUES (:user_id, :setting_key, :setting_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE
                    setting_value = VALUES(setting_value),
                    updated_at = CURRENT_TIMESTAMP
            ';
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':setting_key' => 'calendar_ics_token_v1',
            ':setting_value' => $token,
        ]);
    }
}

if (!function_exists('calendar_sync_token_ensure')) {
    function calendar_sync_token_ensure(PDO $pdo, int $userId, bool $rotate = false): string
    {
        $token = $rotate ? null : calendar_sync_token_load($pdo, $userId);
        if ($token !== null && $token !== '') {
            return $token;
        }
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        calendar_sync_token_save($pdo, $userId, $token);
        return $token;
    }
}

if (!function_exists('crm_can_manage_general_config')) {
    function crm_can_manage_general_config(GestorModulos $gestorModulos, int $groupId): bool
    {
        return $gestorModulos->tienePermiso('crm_core', 'configuracion_general.gestionar', $groupId);
    }
}

if (!function_exists('crm_can_reply_core_mail')) {
    function crm_can_reply_core_mail(GestorModulos $gestorModulos, int $groupId): bool
    {
        return $gestorModulos->tienePermiso('crm_core', 'configuracion_general.ver', $groupId)
            && $gestorModulos->tienePermiso('crm_core', 'mensajes.crear', $groupId);
    }
}

if (!function_exists('crm_can_assign_core_mail')) {
    function crm_can_assign_core_mail(GestorModulos $gestorModulos, int $groupId): bool
    {
        return $gestorModulos->tienePermiso('crm_core', 'configuracion_general.ver', $groupId)
            && $gestorModulos->tienePermiso('crm_core', 'tickets.gestionar', $groupId);
    }
}

if (!function_exists('crm_can_manage_payments_config')) {
    function crm_can_manage_payments_config(GestorModulos $gestorModulos, int $groupId): bool
    {
        return $gestorModulos->tienePermiso('crm_core', 'configuracion_pagos.gestionar', $groupId);
    }
}

if (!function_exists('crm_can_manage_triggers_config')) {
    function crm_can_manage_triggers_config(GestorModulos $gestorModulos, int $groupId): bool
    {
        return $gestorModulos->tienePermiso('crm_core', 'configuracion_triggers.gestionar', $groupId);
    }
}

if (!function_exists('crm_can_export_triggers_config')) {
    function crm_can_export_triggers_config(GestorModulos $gestorModulos, int $groupId): bool
    {
        return $gestorModulos->tienePermiso('crm_core', 'configuracion_triggers.exportar', $groupId);
    }
}

if (!function_exists('crm_can_manage_audit_config')) {
    function crm_can_manage_audit_config(GestorModulos $gestorModulos, int $groupId): bool
    {
        return $gestorModulos->tienePermiso('crm_core', 'configuracion_auditoria.gestionar', $groupId);
    }
}

if (!function_exists('crm_can_export_audit_config')) {
    function crm_can_export_audit_config(GestorModulos $gestorModulos, int $groupId): bool
    {
        return $gestorModulos->tienePermiso('crm_core', 'configuracion_auditoria.exportar', $groupId);
    }
}

if (!function_exists('crm_can_manage_themes_config')) {
    function crm_can_manage_themes_config(GestorModulos $gestorModulos, int $groupId): bool
    {
        return $gestorModulos->tienePermiso('crm_core', 'configuracion_temas.gestionar', $groupId);
    }
}

if (!function_exists('calendar_sync_abs_url')) {
    function calendar_sync_abs_url(string $relativePath, array $query = []): string
    {
        $scheme = 'https';
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        if ($https === 'off' || $https === '0') {
            $scheme = 'http';
        } elseif ($https === '' && isset($_SERVER['REQUEST_SCHEME'])) {
            $schemeGuess = strtolower(trim((string) $_SERVER['REQUEST_SCHEME']));
            if (in_array($schemeGuess, ['http', 'https'], true)) {
                $scheme = $schemeGuess;
            }
        }
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $path = $relativePath;
        if (!empty($query)) {
            $path .= (str_contains($path, '?') ? '&' : '?') . http_build_query($query);
        }
        return $host !== '' ? ($scheme . '://' . $host . $path) : $path;
    }
}

$requestedPublicAlias = strtolower(trim((string) ($_GET['public_alias'] ?? '')));
if ($requestedPublicAlias === '' && !isset($_GET['view'])) {
    $requestUriPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $requestUriPath = str_replace('\\', '/', $requestUriPath);
    $basePath = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/router.php')));
    $basePath = rtrim($basePath, '/');

    if ($basePath !== '' && $basePath !== '/' && str_starts_with($requestUriPath, $basePath . '/')) {
        $requestUriPath = substr($requestUriPath, strlen($basePath . '/'));
    } else {
        $requestUriPath = ltrim($requestUriPath, '/');
    }

    $requestUriPath = trim($requestUriPath, '/');
    if (
        $requestUriPath !== '' &&
        !str_contains($requestUriPath, '.') &&
        !in_array(strtolower($requestUriPath), ['router.php', 'index.php', 'login.php', 'logout.php', 'install.php'], true)
    ) {
        $requestedPublicAlias = $requestUriPath;
    }
}

if ($requestedPublicAlias !== '') {
    $internalEntryPoints = [
        'login' => __DIR__ . '/login.php',
        'portal' => __DIR__ . '/portal.php',
        'admin' => __DIR__ . '/admin.php',
        'recuperar' => __DIR__ . '/forgot_password.php',
        'reset' => __DIR__ . '/reset_password.php',
    ];
    if (isset($internalEntryPoints[$requestedPublicAlias])) {
        include $internalEntryPoints[$requestedPublicAlias];
        exit;
    }

    $publicRoute = $gestor_modulos->resolverAliasPublico($requestedPublicAlias);
    if (!$publicRoute) {
        crm_error_render(404, ['code' => 'public_route_not_found']);
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $allowedMethods = is_array($publicRoute['methods'] ?? null) ? $publicRoute['methods'] : ['GET'];
    if (!in_array($method, $allowedMethods, true)) {
        crm_error_render(405, ['code' => 'method_not_allowed']);
    }

    $publicIp = app_client_ip();
    $publicIpBucket = $publicIp !== '' ? $publicIp : 'unknown';
    $publicMethodBucket = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) ? 'write' : 'read';
    $publicRateKey = 'public_alias|' . $publicMethodBucket . '|' . $requestedPublicAlias . '|' . $publicIpBucket;
    $publicRateMaxRead = 180;
    $publicRateMaxWrite = 30;
    try {
        $stmtPublicRates = $pdo->prepare("
            SELECT `key`, `value`
            FROM settings
            WHERE `key` IN ('public_rate_limit_read_per_min', 'public_rate_limit_write_per_min')
        ");
        $stmtPublicRates->execute();
        $publicRateRows = $stmtPublicRates->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($publicRateRows as $rateRow) {
            $rk = (string) ($rateRow['key'] ?? '');
            $rv = (int) ($rateRow['value'] ?? 0);
            if ($rk === 'public_rate_limit_read_per_min' && $rv >= 10 && $rv <= 5000) {
                $publicRateMaxRead = $rv;
            }
            if ($rk === 'public_rate_limit_write_per_min' && $rv >= 5 && $rv <= 1000) {
                $publicRateMaxWrite = $rv;
            }
        }
    } catch (\Throwable $e) {
        // fallback a defaults seguros
    }
    $publicRateMax = $publicMethodBucket === 'write' ? $publicRateMaxWrite : $publicRateMaxRead;
    $publicRateWindow = 60;
    if (!app_rate_limit_allow($publicRateKey, $publicRateMax, $publicRateWindow)) {
        header('Retry-After: 60');
        crm_error_render(429, ['code' => 'rate_limited']);
    }

    $embedRequested = isset($_GET['embed']) && (int) ($_GET['embed'] ?? 0) === 1;
    if ($embedRequested && !((bool) ($publicRoute['is_iframe_enabled'] ?? false))) {
        crm_error_render(403, ['code' => 'iframe_not_allowed']);
    }

    if (!defined('CRM_PUBLIC_ROUTE_CONTEXT')) {
        define('CRM_PUBLIC_ROUTE_CONTEXT', true);
    }
    include (string) $publicRoute['path'];
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (($_GET['view'] ?? '') === 'calendario') && strtolower(trim((string) ($_GET['action'] ?? ''))) === 'ics') {
    $token = trim((string) ($_GET['token'] ?? ''));
    if ($token === '') {
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Token requerido';
        exit;
    }

    $ownerStmt = $pdo->prepare('SELECT user_id FROM user_settings WHERE setting_key = :setting_key AND setting_value = :token LIMIT 1');
    $ownerStmt->execute([
        ':setting_key' => 'calendar_ics_token_v1',
        ':token' => $token,
    ]);
    $ownerUserId = (int) ($ownerStmt->fetchColumn() ?: 0);
    if ($ownerUserId <= 0) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Token inválido';
        exit;
    }

    $userStmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id LIMIT 1');
    $userStmt->execute([':id' => $ownerUserId]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $calName = trim((string) ($user['name'] ?? ''));
    if ($calName === '') {
        $calName = trim((string) ($user['email'] ?? ''));
    }
    if ($calName === '') {
        $calName = 'Calendario CRM';
    }

    $ownerGroupId = null;
    try {
        $groupStmt = $pdo->prepare('SELECT group_id FROM users WHERE id = :id LIMIT 1');
        $groupStmt->execute([':id' => $ownerUserId]);
        $ownerGroupIdRaw = $groupStmt->fetchColumn();
        if ($ownerGroupIdRaw !== false && $ownerGroupIdRaw !== null && $ownerGroupIdRaw !== '') {
            $ownerGroupId = (int) $ownerGroupIdRaw;
        }
    } catch (Throwable $e) {
        $ownerGroupId = null;
    }

    require_once __DIR__ . '/src/Calendar/calendar_events.php';
    $rangeStart = (new DateTimeImmutable('now'))->modify('-90 days');
    $rangeEnd = (new DateTimeImmutable('now'))->modify('+400 days');
    $rows = calendar_fetch_events_canonical(
        $pdo,
        $gestor_modulos ?? null,
        $rangeStart,
        $rangeEnd,
        $ownerGroupId,
        [
            'scope' => 'global',
            'scope_id' => 0,
            'sources' => [],
            'viewer_user_id' => $ownerUserId,
        ]
    );

    $lines = [];
    $lines[] = 'BEGIN:VCALENDAR';
    $lines[] = 'VERSION:2.0';
    $lines[] = 'PRODID:-//ForgeNEX//CRM Calendar//ES';
    $lines[] = 'CALSCALE:GREGORIAN';
    $lines[] = 'METHOD:PUBLISH';
    $lines[] = 'X-WR-CALNAME:' . str_replace(["\r", "\n"], ' ', $calName);
    $lines[] = 'X-WR-TIMEZONE:Europe/Madrid';

    $escapeIcs = static function (string $value): string {
        $value = str_replace(["\\", ";", ",", "\r\n", "\n", "\r"], ["\\\\", "\\;", "\\,", "\\n", "\\n", "\\n"], $value);
        return $value;
    };
    $toUtc = static function ($raw): ?DateTimeImmutable {
        if ($raw instanceof DateTimeImmutable) {
            return $raw->setTimezone(new DateTimeZone('UTC'));
        }
        $value = trim((string) $raw);
        if ($value === '') {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($value);
            return $dt->setTimezone(new DateTimeZone('UTC'));
        } catch (Throwable $e) {
            return null;
        }
    };
    $stampNow = gmdate('Ymd\THis\Z');
    foreach ($rows as $row) {
        $source = trim((string) ($row['source'] ?? 'core'));
        $entityId = (int) ($row['entity_id'] ?? 0);
        $legacyId = (int) ($row['id'] ?? 0);
        if ($entityId <= 0 && $legacyId <= 0) {
            continue;
        }
        $start = $toUtc($row['start_at'] ?? null);
        $end = $toUtc($row['end_at'] ?? null);
        if (!$start) {
            continue;
        }
        if (!$end || $end <= $start) {
            $end = $start->modify('+1 hour');
        }
        $updated = $toUtc($row['updated_at'] ?? null) ?: $start;
        $title = trim((string) ($row['title'] ?? 'Evento CRM'));
        $desc = trim((string) ($row['description'] ?? ''));
        if ($desc === '' && isset($row['meta']) && is_array($row['meta'])) {
            $meta = $row['meta'];
            if (!empty($meta['description'])) {
                $desc = trim((string) $meta['description']);
            } elseif (!empty($meta['notes'])) {
                $desc = trim((string) $meta['notes']);
            }
        }
        $loc = trim((string) ($row['location'] ?? ''));
        $allDay = (int) ($row['all_day'] ?? 0) === 1;
        $uidEntity = $entityId > 0 ? $entityId : $legacyId;

        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:crm-calendar-' . $escapeIcs($source !== '' ? $source : 'core') . '-' . $uidEntity . '@forgenex';
        $lines[] = 'DTSTAMP:' . $stampNow;
        $lines[] = 'LAST-MODIFIED:' . $updated->format('Ymd\THis\Z');
        if ($allDay) {
            $lines[] = 'DTSTART;VALUE=DATE:' . $start->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:' . $end->modify('+1 day')->format('Ymd');
        } else {
            $lines[] = 'DTSTART:' . $start->format('Ymd\THis\Z');
            $lines[] = 'DTEND:' . $end->format('Ymd\THis\Z');
        }
        $lines[] = 'SUMMARY:' . $escapeIcs($title);
        if ($desc !== '') {
            $lines[] = 'DESCRIPTION:' . $escapeIcs($desc);
        }
        if ($loc !== '') {
            $lines[] = 'LOCATION:' . $escapeIcs($loc);
        }
        $lines[] = 'END:VEVENT';
    }
    $lines[] = 'END:VCALENDAR';

    $ics = implode("\r\n", $lines) . "\r\n";
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: inline; filename="crm-calendar.ics"');
    header('Cache-Control: private, max-age=120');
    echo $ics;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (($_GET['view'] ?? '') === 'calendario') && strtolower(trim((string) ($_GET['action'] ?? ''))) === 'subscribe') {
    $token = trim((string) ($_GET['token'] ?? ''));
    if ($token === '') {
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Token requerido';
        exit;
    }
    $ownerStmt = $pdo->prepare('SELECT user_id FROM user_settings WHERE setting_key = :setting_key AND setting_value = :token LIMIT 1');
    $ownerStmt->execute([
        ':setting_key' => 'calendar_ics_token_v1',
        ':token' => $token,
    ]);
    $ownerUserId = (int) ($ownerStmt->fetchColumn() ?: 0);
    if ($ownerUserId <= 0) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Token inválido';
        exit;
    }
    $feedPath = app_path('router.php');
    $feedHttps = calendar_sync_abs_url($feedPath, [
        'view' => 'calendario',
        'action' => 'ics',
        'token' => $token,
    ]);
    $webcal = preg_replace('#^https://#i', 'webcal://', $feedHttps);
    if ($webcal === null || $webcal === $feedHttps) {
        $webcal = preg_replace('#^http://#i', 'webcal://', $feedHttps);
    }
    $google = 'https://calendar.google.com/calendar/render?cid=' . rawurlencode($feedHttps);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>Suscribir calendario CRM</title>';
    echo '<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f3f6fb;color:#111827;margin:0;padding:18px}';
    echo '.box{max-width:640px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:16px}';
    echo '.btn{display:block;text-align:center;margin:10px 0;padding:12px;border-radius:10px;text-decoration:none;font-weight:700}';
    echo '.btn-g{background:#1d9bf0;color:#fff}.btn-o{background:#eef2ff;color:#111827;border:1px solid #c7d2fe}';
    echo 'input{width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px}.muted{color:#6b7280;font-size:13px}</style></head><body>';
    echo '<div class="box"><h2>Sincronizar calendario CRM</h2>';
    echo '<p class="muted">Elige cómo suscribirte. No importes archivo .ics manual si quieres actualización automática.</p>';
    echo '<a class="btn btn-g" href="' . s($google) . '" target="_blank" rel="noopener">Abrir en Google Calendar</a>';
    echo '<a class="btn btn-o" href="' . s((string) $webcal) . '">Outlook / Apple (webcal)</a>';
    echo '<p class="muted">URL de suscripción (copiar manual):</p>';
    echo '<input readonly value="' . s($feedHttps) . '" onclick="this.select()">';
    echo '</div></body></html>';
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && (($_GET['view'] ?? '') === 'channels')
    && strtolower(trim((string) ($_GET['action'] ?? ''))) === 'inbound'
) {
    require __DIR__ . '/actions/channels/inbound.php';
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_user = auth_get_current_user($pdo);
$current_group_id = isset($current_user['group_id']) ? (int) $current_user['group_id'] : null;
$current_user_id = isset($current_user['id']) ? (int) $current_user['id'] : null;
if (!defined('CRM_ROUTER_CONTEXT')) {
    define('CRM_ROUTER_CONTEXT', true);
}
if (session_status() === PHP_SESSION_ACTIVE) {
    // Evita bloqueo entre peticiones concurrentes (HTMX + IA lenta).
    session_write_close();
}

if (
    in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'POST'], true)
    && (($_GET['view'] ?? '') === 'billing_document')
    && strtolower(trim((string) ($_GET['action'] ?? ''))) === 'render'
) {
    if (!$current_user_id) {
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Sesión requerida';
        exit;
    }

    $payload = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
    $context = BillingDocumentContext::load($pdo);
    $document = [
        'doc_type' => strtoupper(trim((string) ($payload['doc_type'] ?? 'FACTURA'))),
        'series_code' => trim((string) ($payload['series_code'] ?? ($context['runtime']['series_code'] ?? 'A'))),
        'invoice_number' => trim((string) ($payload['invoice_number'] ?? '0001')),
        'issue_date' => trim((string) ($payload['issue_date'] ?? date('Y-m-d'))),
        'due_date' => trim((string) ($payload['due_date'] ?? date('Y-m-d'))),
        'customer_name' => trim((string) ($payload['customer_name'] ?? '')),
        'customer_tax_id' => trim((string) ($payload['customer_tax_id'] ?? '')),
        'customer_email' => trim((string) ($payload['customer_email'] ?? '')),
        'description' => trim((string) ($payload['description'] ?? '')),
        'notes' => trim((string) ($payload['notes'] ?? '')),
        'payment_method' => trim((string) ($payload['payment_method'] ?? 'Transferencia')),
        'tax_rate' => trim((string) ($payload['tax_rate'] ?? '21.00')),
        'template_key' => trim((string) ($payload['template_key'] ?? 'detailed')),
    ];

    $lines = json_decode((string) ($payload['lines_json'] ?? '[]'), true);
    if (!is_array($lines)) {
        $lines = [];
    }
    $normalizedLines = [];
    foreach ($lines as $line) {
        if (!is_array($line)) {
            continue;
        }
        $normalizedLines[] = [
            'description' => trim((string) ($line['description'] ?? '')),
            'quantity' => (float) ($line['quantity'] ?? 0),
            'unit_price' => (float) ($line['unit_price'] ?? 0),
            'line_total' => ((float) ($line['quantity'] ?? 0)) * ((float) ($line['unit_price'] ?? 0)),
        ];
    }

    if ($normalizedLines === []) {
        $normalizedLines[] = [
            'description' => '',
            'quantity' => 1.0,
            'unit_price' => 0.0,
            'line_total' => 0.0,
        ];
    }

    header('Content-Type: text/html; charset=utf-8');
    echo BillingDocumentRenderer::renderPage(
        $document,
        (array) ($context['business'] ?? []),
        $normalizedLines,
        (array) ($context['runtime'] ?? []),
        [
            'title' => 'Documento fiscal',
            'auto_print' => trim((string) ($payload['_render_mode'] ?? '')) === 'print',
        ]
    );
    exit;
}

if (!$current_user_id) {
    if (isset($_SERVER['HTTP_HX_REQUEST'])) {
        http_response_code(401);
        header('HX-Redirect: ' . app_path('login.php'));
        echo "
        <div class='flex flex-col items-center justify-center py-20 text-center animate-in fade-in duration-500'>
            <h2 class='text-2xl font-display font-bold text-primary uppercase mb-2 tracking-tight'>Sesión requerida</h2>
            <p class='text-secondary label-mono text-[10px] max-w-xs'>Debes iniciar sesión para usar NEXGestión.</p>
            <a href='" . s(app_path('login.php')) . "' class='mt-8 label-mono text-[10px] text-tertiary font-bold border-b border-tertiary/20 hover:border-tertiary transition-all'>IR A INICIO DE SESIÓN</a>
        </div>";
        exit;
    }

    header('Location: ' . app_path('login.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && (($_GET['view'] ?? '') === 'module_relations')) {
    $action = strtolower(trim((string) ($_GET['action'] ?? '')));
    if ($action === 'search') {
        $target = strtolower(trim((string) ($_GET['target'] ?? '')));
        $query = trim((string) ($_GET['q'] ?? ''));
        try {
            $relations = new ModuleEntityRelationService($pdo, $gestor_modulos, $current_group_id);
            $results = $relations->search($target, $query);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            echo json_encode(['ok' => true, 'results' => $results, 'min_query_length' => 2], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\RuntimeException $e) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
}

// Obtener la vista solicitada (por defecto 'dashboard')
$view = $_GET['view'] ?? 'dashboard';

// Las lecturas históricas de ficha aterrizan en una vista canónica. Las
// peticiones con `action` quedan intactas para preservar sus contratos.
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    $profileDetailTarget = \App\UI\ProfileDetailRoutes::resolveLegacyGet($_GET);
    if ($profileDetailTarget !== null) {
        $_GET = $profileDetailTarget;
        $_REQUEST = array_merge($_REQUEST, $profileDetailTarget);
        unset($_REQUEST['modo']);
        $view = (string) $profileDetailTarget['view'];
        if (strtolower((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '')) === 'true') {
            header('HX-Push-Url: admin.php?' . http_build_query($profileDetailTarget));
        }
    }
}

// MD4-500: Espacios ya no es un contenedor. Sus áreas son vistas sueltas y la
// URL histórica `view=espacios[&area=…]` aterriza en la vista equivalente
// conservando el resto de parámetros. El mapa vive en EspaciosLegacyRoutes para
// que admin.php (carga completa) resuelva exactamente el mismo destino.
if (\App\UI\EspaciosLegacyRoutes::isLegacyView((string) $view)) {
    $espaciosLegacyTarget = \App\UI\EspaciosLegacyRoutes::resolve(
        $_GET,
        static fn (string $slug, string $permission): bool => $gestor_modulos->tienePermiso($slug, $permission, $current_group_id)
    );
    $view = $espaciosLegacyTarget['view'];
    $_GET = $espaciosLegacyTarget['query'];
    unset($_REQUEST['area'], $_REQUEST['espacios_embed'], $_REQUEST['espacios_area']);
    $_REQUEST = array_merge($_REQUEST, $espaciosLegacyTarget['query']);
    if (strtolower((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '')) === 'true') {
        header('HX-Push-Url: admin.php?' . http_build_query($espaciosLegacyTarget['query']));
    }
}

if (!function_exists('router_get_hx_current_url')) {
    function router_get_hx_current_url(): string
    {
        $value = trim((string) ($_SERVER['HTTP_HX_CURRENT_URL'] ?? ''));
        return $value;
    }
}

if (!function_exists('router_hydrate_context_from_hx_current_url')) {
    /**
     * Hidrata $_GET con el contexto de la URL actual del navegador (HX-Current-URL),
     * para que los POST internos vuelvan al mismo modo/lista/filtros en lugar de caer al índice.
     *
     * @param string $targetView vista que procesa la petición actual
     * @param array<string,string> $defaults claves por defecto cuando no existe contexto explícito
     * @return void
     */
    function router_hydrate_context_from_hx_current_url(string $targetView, array $defaults = []): void
    {
        if (!isset($_SERVER['HTTP_HX_REQUEST'])) {
            foreach ($defaults as $k => $v) {
                if (!isset($_GET[$k]) || trim((string) $_GET[$k]) === '') {
                    $_GET[$k] = $v;
                }
            }
            return;
        }

        $currentUrl = router_get_hx_current_url();
        if ($currentUrl !== '') {
            $query = (string) parse_url($currentUrl, PHP_URL_QUERY);
            if ($query !== '') {
                $ctx = [];
                parse_str($query, $ctx);
                $ctxView = strtolower(trim((string) ($ctx['view'] ?? '')));
                $targetViewNorm = strtolower(trim($targetView));
                if ($ctxView !== '' && $ctxView === $targetViewNorm) {
                    foreach ($ctx as $key => $value) {
                        if (!is_string($key) || $key === '' || in_array($key, ['view', 'action', 'ajax'], true)) {
                            continue;
                        }
                        if ((isset($_GET[$key]) && trim((string) $_GET[$key]) !== '') || isset($_POST[$key])) {
                            continue;
                        }
                        $_GET[$key] = is_array($value) ? reset($value) : (string) $value;
                    }
                }
            }
        }

        foreach ($defaults as $k => $v) {
            if (!isset($_GET[$k]) || trim((string) $_GET[$k]) === '') {
                $_GET[$k] = $v;
            }
        }
    }
}

if (!function_exists('router_hydrate_context_from_return_post')) {
    /**
     * Hidrata $_GET usando parámetros return_* enviados por el cliente (HTMX configRequest),
     * priorizando este mecanismo sobre HX-Current-URL.
     *
     * @param string $targetView
     * @param array<string,string> $defaults
     * @return void
     */
    function router_hydrate_context_from_return_post(string $targetView, array $defaults = []): void
    {
        $returnView = strtolower(trim((string) ($_POST['return_view'] ?? '')));
        $targetViewNorm = strtolower(trim($targetView));
        if ($returnView !== '' && $returnView !== $targetViewNorm) {
            foreach ($defaults as $k => $v) {
                if (!isset($_GET[$k]) || trim((string) $_GET[$k]) === '') {
                    $_GET[$k] = $v;
                }
            }
            return;
        }

        $returnQuery = trim((string) ($_POST['return_query'] ?? ''));
        if ($returnQuery !== '') {
            $ctx = [];
            parse_str($returnQuery, $ctx);
            $ctxView = strtolower(trim((string) ($ctx['view'] ?? '')));
            if ($ctxView === '' || $ctxView === $targetViewNorm) {
                foreach ($ctx as $key => $value) {
                    if (!is_string($key) || $key === '' || in_array($key, ['view', 'action', 'ajax'], true)) {
                        continue;
                    }
                    if ((isset($_GET[$key]) && trim((string) $_GET[$key]) !== '') || isset($_POST[$key])) {
                        continue;
                    }
                    $_GET[$key] = is_array($value) ? reset($value) : (string) $value;
                }
            }
        }

        $returnModo = trim((string) ($_POST['return_modo'] ?? ''));
        if ($returnModo !== '' && (!isset($_GET['modo']) || trim((string) $_GET['modo']) === '')) {
            $_GET['modo'] = $returnModo;
        }

        foreach ($defaults as $k => $v) {
            if (!isset($_GET[$k]) || trim((string) $_GET[$k]) === '') {
                $_GET[$k] = $v;
            }
        }
    }
}

$request_method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$request_action = strtolower(trim((string) ($_GET['action'] ?? '')));
$is_mutation_request = in_array($request_method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
if ($is_mutation_request) {
    $contextDefaultsByView = [
        'clientes' => ['modo' => 'lista'],
        'prospectos' => ['modo' => 'lista'],
        'tareas' => ['modo' => 'lista'],
        'knowledge' => ['modo' => 'lista'],
        'notas' => ['modo' => 'lista'],
    ];
    $viewNorm = strtolower(trim((string) $view));
    router_hydrate_context_from_return_post((string) $viewNorm, $contextDefaultsByView[$viewNorm] ?? []);
    router_hydrate_context_from_hx_current_url((string) $viewNorm, $contextDefaultsByView[$viewNorm] ?? []);
}
if ($is_mutation_request && !app_verify_same_origin_request()) {
    http_response_code(403);
    if (isset($_SERVER['HTTP_HX_REQUEST'])) {
        echo "<div class='p-4 rounded-md border border-red-500/30 bg-red-500/10 text-red-700 text-sm'>Solicitud bloqueada por política CSRF/origen.</div>";
        exit;
    }
    echo 'Forbidden';
    exit;
}
if ($is_mutation_request && $current_user_id > 0) {
    $actorLabel = trim((string) (($current_user['name'] ?? '') !== '' ? $current_user['name'] : ($current_user['email'] ?? '')));
    if ($actorLabel === '') {
        $actorLabel = 'staff#' . $current_user_id;
    }
    $auditPayload = audit_collect_request_payload($request_method);
    if (!isset($auditPayload['id']) && isset($_GET['id'])) {
        $auditPayload['id'] = (string) $_GET['id'];
    }
    if (!isset($auditPayload['view']) && $view !== '') {
        $auditPayload['view'] = $view;
    }
    if (!isset($auditPayload['action']) && $request_action !== '') {
        $auditPayload['action'] = $request_action;
    }
    audit_log_staff_request(
        $pdo,
        $current_user_id,
        $current_group_id,
        $actorLabel,
        (string) $view,
        $request_action,
        $request_method,
        $auditPayload
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'context_guides') {
    $guideFiles = [
        'dashboard' => [
            'file' => 'dashboard.json',
            'title' => 'Guía de inicio',
            'mount' => '[data-context-guide-slot]',
            'permission' => 'dashboard.ver',
            'onboarding' => true,
            'router_url' => 'router.php?view=dashboard',
            'push_url' => 'admin.php?view=dashboard',
        ],
        'clientes' => [
            'file' => 'clientes.json',
            'title' => 'Guía de clientes',
            'mount' => '[data-context-guide-slot], [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'clientes.ver',
            'onboarding' => true,
            'router_url' => 'router.php?view=clientes&modo=lista',
            'push_url' => 'admin.php?view=clientes&modo=lista',
        ],
        'prospectos' => [
            'file' => 'prospectos.json',
            'title' => 'Guía de prospectos',
            'mount' => '[data-context-guide-slot], [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'prospectos.ver',
            'onboarding' => true,
            'router_url' => 'router.php?view=prospectos&modo=lista',
            'push_url' => 'admin.php?view=prospectos&modo=lista',
        ],
        'tareas' => [
            'file' => 'tareas.json',
            'title' => 'Guía de tareas',
            'mount' => '[data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'tareas.ver',
            'onboarding' => true,
            'router_url' => 'router.php?view=tareas&modo=lista',
            'push_url' => 'admin.php?view=tareas&modo=lista',
        ],
        'configuracion_grupos' => [
            'file' => 'configuracion_grupos.json',
            'title' => 'Guía de grupos y permisos',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'configuracion_grupos.ver',
        ],
        'configuracion_api' => [
            'file' => 'configuracion_api.json',
            'title' => 'Guía de API y Webhooks',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-context-guide-slot]',
            'permission' => 'configuracion_api.ver',
        ],
        'configuracion_agentes' => [
            'file' => 'configuracion_agentes.json',
            'title' => 'Guía de agentes IA',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permissions' => ['configuracion_agentes.ver', 'configuracion_api.ver'],
        ],
        'configuracion_modulos' => [
            'file' => 'configuracion_modulos.json',
            'title' => 'Guía de módulos',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permissions' => [
                'configuracion_modulos.ver',
                'configuracion_modulos.abrir_laboratorio',
                'configuracion_modulos.invitar_laboratorio',
                'configuracion_modulos.publicar_laboratorio',
            ],
        ],
        'configuracion_triggers' => [
            'file' => 'configuracion_triggers.json',
            'title' => 'Guía de automatizaciones',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-context-guide-slot]',
            'permission' => 'configuracion_triggers.ver',
        ],
        'configuracion_pagos' => [
            'file' => 'configuracion_pagos.json',
            'title' => 'Guía de pagos',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-context-guide-slot]',
            'permission' => 'configuracion_pagos.ver',
        ],
        'configuracion_facturacion' => [
            'file' => 'configuracion_facturacion.json',
            'title' => 'Guía de facturación y VERI*FACTU',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-context-guide-slot]',
            'permission' => 'configuracion_pagos.ver',
        ],
        'configuracion_seguridad' => [
            'file' => 'configuracion_seguridad.json',
            'title' => 'Guía de seguridad del tenant',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'configuracion_seguridad.ver',
        ],
        'configuracion_correo' => [
            'file' => 'configuracion_correo.json',
            'title' => 'Guía del correo operativo',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'configuracion_general.ver',
        ],
        'configuracion_portal_clientes' => [
            'file' => 'configuracion_portal_clientes.json',
            'title' => 'Guía del portal de clientes',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'configuracion_portal_clientes.ver',
        ],
        'configuracion_auditoria' => [
            'file' => 'configuracion_auditoria.json',
            'title' => 'Guía de auditoría',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'configuracion_auditoria.ver',
        ],
        'solicitudes_datos' => [
            'file' => 'solicitudes_datos.json',
            'title' => 'Guía de solicitudes RGPD',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-context-guide-slot]',
            'permission' => 'solicitudes_datos.ver',
        ],
        'configuracion_temas' => [
            'file' => 'configuracion_temas.json',
            'title' => 'Guía de Theme Studio',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'configuracion_temas.ver',
        ],
        'configuracion_sidebar' => [
            'file' => 'configuracion_sidebar.json',
            'title' => 'Guía de la barra lateral',
            'mount' => '#config-seccion [data-ds-component="module-hero"] [data-ds-component="hero-actions"]',
            'permission' => 'configuracion_sidebar.ver',
        ],
    ];
    $availableGuides = [];
    foreach ($guideFiles as $guideId => $guideMeta) {
        $guidePermissions = isset($guideMeta['permissions']) && is_array($guideMeta['permissions'])
            ? $guideMeta['permissions']
            : [(string) ($guideMeta['permission'] ?? '')];
        $canViewGuide = false;
        foreach ($guidePermissions as $guidePermission) {
            if ($guidePermission !== '' && $gestor_modulos->tienePermiso('crm_core', (string) $guidePermission, $current_group_id)) {
                $canViewGuide = true;
                break;
            }
        }
        if ($canViewGuide) {
            $availableGuides[$guideId] = [
                'title' => (string) $guideMeta['title'],
                'mount' => (string) ($guideMeta['mount'] ?? '#main-content'),
                'onboarding' => (bool) ($guideMeta['onboarding'] ?? false),
                'router_url' => (string) ($guideMeta['router_url'] ?? ''),
                'push_url' => (string) ($guideMeta['push_url'] ?? ''),
            ];
        }
    }

    header('Content-Type: application/json; charset=utf-8');
    $guideId = strtolower(trim((string) ($_GET['guide'] ?? '')));
    if ($guideId === '') {
        echo json_encode(['guides' => $availableGuides], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if (!isset($guideFiles[$guideId], $availableGuides[$guideId])) {
        http_response_code(404);
        echo json_encode(['error' => 'Guía no disponible.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    $guidePath = __DIR__ . '/assets/guides/' . (string) $guideFiles[$guideId]['file'];
    $rawGuide = is_file($guidePath) ? file_get_contents($guidePath) : false;
    if (!is_string($rawGuide) || $rawGuide === '') {
        http_response_code(500);
        echo json_encode(['error' => 'No se pudo cargar la guía.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    echo $rawGuide;
    exit;
}

if ($view === 'media') {
    $mediaAction = strtolower(trim((string) ($_GET['action'] ?? '')));
    if (!$gestor_modulos->tienePermiso('crm_core', 'media.ver', $current_group_id)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'No tienes permisos para acceder a Medios.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $mediaAction === 'download') {
        require __DIR__ . '/actions/media/download.php';
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $mediaAction === 'folder_labels') {
        $paths = $_GET['paths'] ?? [];
        if (!is_array($paths)) {
            $paths = [$paths];
        }
        $resolver = new \App\Media\MediaFolderLabelResolver($pdo);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'labels' => $resolver->labelsForPaths($paths, (int) $current_group_id),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true) && $mediaAction === 'resolve_from_path') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'media.crear', $current_group_id)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para vincular archivos.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        $media_resolve_result = require __DIR__ . '/actions/media/resolve_from_path.php';
        echo json_encode($media_resolve_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true) && $mediaAction === 'elfinder_connector') {
        // El conector aplica su propia validación de comandos y permisos de escritura.
        require __DIR__ . '/actions/media/elfinder_connector.php';
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mediaAction === 'purge_file_trash') {
        $ownerId = \App\Auth\TenantOwnerResolver::primaryAdminUserId($pdo, $gestor_modulos);
        if ($ownerId <= 0 || $ownerId !== (int) ($current_user['id'] ?? 0)) {
            http_response_code(403);
            $mediaFileTrashResult = ['ok' => false, 'error' => 'Solo el administrador principal del tenant puede vaciar la papelera de Medios.'];
        } else {
            try {
                $purged = \App\Media\MediaQuota::fromEnvironment(__DIR__)->purgeTrash();
                audit_log_staff_action($pdo, $ownerId, $current_group_id, 'media', 'purge_file_trash', $purged);
                $mediaFileTrashResult = ['ok' => true] + $purged;
            } catch (\Throwable $e) {
                http_response_code(500);
                $mediaFileTrashResult = ['ok' => false, 'error' => 'No se pudo vaciar la papelera de Medios.'];
            }
        }
        include __DIR__ . '/views/media_elfinder.php';
        exit;
    }
    // Manifests del tema Material (recursos públicos de UI, no requieren autenticación extra)
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $mediaAction === 'elfinder_theme_manifest') {
        $allowedThemes = [
            'mt-darkblue' => ['name' => 'Material Dark Blue', 'css' => 'theme.min.css'],
            'mt-gray'     => ['name' => 'Material Gray',     'css' => 'theme-gray.min.css'],
            'mt-light'    => ['name' => 'Material Light',    'css' => 'theme-light.min.css'],
        ];
        $themeKey = strtolower(trim((string) ($_GET['theme'] ?? '')));
        if (!isset($allowedThemes[$themeKey])) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Unknown theme'], JSON_UNESCAPED_SLASHES);
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        echo json_encode([
            'name'        => $allowedThemes[$themeKey]['name'],
            'cssurls'     => app_path('assets/vendor/elfinder-material-theme/css/' . $allowedThemes[$themeKey]['css']),
            'author'      => 'Róbert Kelčák',
            'license'     => 'MIT',
            'description' => 'Material Design theme for elFinder',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'address_autocomplete' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'search') {
        header('Content-Type: application/json; charset=utf-8');
        $address_autocomplete_result = require __DIR__ . '/actions/core/address_autocomplete.php';
        echo json_encode($address_autocomplete_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if ($view === 'layout' && isset($_GET['action'])) {
    require_once __DIR__ . '/src/Layout/LayoutEngine.php';
    $layoutEngine = new LayoutEngine($pdo);
    $action = strtolower(trim((string) $_GET['action']));
    $scope = (string) ($_GET['scope'] ?? $_POST['scope'] ?? '');
    $scopeEntityId = (int) ($_GET['scope_entity_id'] ?? $_POST['scope_entity_id'] ?? 0);
    $breakpoint = (string) ($_GET['breakpoint'] ?? $_POST['breakpoint'] ?? 'desktop');

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'widgets') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'error' => null,
            'scope' => $scope,
            'widgets' => $layoutEngine->resolveWidgets($scope, $gestor_modulos, $current_group_id),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'load') {
        $result = $layoutEngine->loadLayout($scope, $scopeEntityId, (int) $current_user_id, $current_group_id, $breakpoint);
        $result['scope'] = $scope;
        $result['scope_entity_id'] = $scopeEntityId;
        $result['breakpoint'] = $breakpoint;
        $result['widgets'] = $layoutEngine->resolveWidgets($scope, $gestor_modulos, $current_group_id);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save') {
        $layoutRaw = $_POST['layout'] ?? '[]';
        $metaRaw = $_POST['meta'] ?? '{}';
        if (!is_string($layoutRaw)) {
            $layoutRaw = '[]';
        }
        if (!is_string($metaRaw)) {
            $metaRaw = '{}';
        }
        $layoutDecoded = json_decode($layoutRaw, true);
        $metaDecoded = json_decode($metaRaw, true);
        $layout = is_array($layoutDecoded) ? $layoutDecoded : [];
        $meta = is_array($metaDecoded) ? $metaDecoded : [];
        $result = $layoutEngine->saveLayout($scope, $scopeEntityId, (int) $current_user_id, $current_group_id, $breakpoint, $layout, $meta);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'reset') {
        $result = $layoutEngine->resetLayout($scope, $scopeEntityId, (int) $current_user_id, $breakpoint);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_global_default') {
        $canManageGlobalLayouts = isset($gestor_modulos)
            && method_exists($gestor_modulos, 'tienePermiso')
            && $gestor_modulos->tienePermiso('crm_core', 'configuracion_general.gestionar', $current_group_id);
        if (!$canManageGlobalLayouts) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para guardar layouts globales.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $layoutRaw = $_POST['layout'] ?? '[]';
        $metaRaw = $_POST['meta'] ?? '{}';
        if (!is_string($layoutRaw)) {
            $layoutRaw = '[]';
        }
        if (!is_string($metaRaw)) {
            $metaRaw = '{}';
        }
        $layoutDecoded = json_decode($layoutRaw, true);
        $metaDecoded = json_decode($metaRaw, true);
        $layout = is_array($layoutDecoded) ? $layoutDecoded : [];
        $meta = is_array($metaDecoded) ? $metaDecoded : [];
        $result = $layoutEngine->saveGlobalDefault($scope, $breakpoint, $layout, $meta);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

// Sanitización básica para evitar Directory Traversal. El criterio vive en
// GestorModulos para que manifiesto, enrutador y validador no puedan divergir:
// una vista con dígitos entraba en el menú y devolvía 400 en cada petición.
if (!preg_match(\App\Modulos\GestorModulos::PATRON_IDENTIFICADOR, $view)) {
    http_response_code(400);
    echo "<div class='p-10 rounded-4xl bg-red-500/10 border border-red-500/20 text-red-500 font-bold'>Error: Solicitud de vista no válida.</div>";
    exit;
}

$view_info = $gestor_modulos->obtenerVista($view, $current_group_id);
$view_path = $view_info['path'] ?? null;
$configModulesRuntimeAccess =
    $gestor_modulos->tienePermiso('crm_core', 'configuracion_modulos.ver', $current_group_id);
$direct_core_views = [
    'configuracion_facturacion' => [
        'slug' => 'crm_core',
        'path' => __DIR__ . '/views/configuracion_facturacion.php',
        'enabled' => true,
        'allowed' => $gestor_modulos->tienePermiso('crm_core', 'configuracion_pagos.ver', $current_group_id),
    ],
    'configuracion_agentes' => [
        'slug' => 'crm_core',
        'path' => __DIR__ . '/views/configuracion_agentes.php',
        'enabled' => true,
        'allowed' => (
            $gestor_modulos->tienePermiso('crm_core', 'configuracion_agentes.ver', $current_group_id)
            || $gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver', $current_group_id)
        ),
    ],
    'charts_lab' => [
        'slug' => 'crm_core',
        'path' => __DIR__ . '/views/charts_lab.php',
        'enabled' => true,
        'allowed' => $gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id),
    ],
];
if ((!$view_info || !$view_path) && isset($direct_core_views[$view])) {
    $view_info = $direct_core_views[$view];
    $view_path = $view_info['path'];
}
$calendarViewPath = __DIR__ . '/views/calendario_fullcalendar.php';
if ($view === 'calendario' && is_file($calendarViewPath)) {
    $view_path = $calendarViewPath;
}

$isDirectDownloadRequest = $_SERVER['REQUEST_METHOD'] === 'GET' && (
    ($view === 'configuracion_api' && in_array(strtolower(trim((string) ($_GET['export'] ?? ''))), ['api_keys', 'webhooks', 'inbound_logs'], true))
    || ($view === 'configuracion_papelera' && strtolower(trim((string) ($_GET['export'] ?? ''))) === 'csv')
    || ($view === 'configuracion_triggers' && (
        strtolower(trim((string) ($_GET['export_runs'] ?? ''))) === 'csv'
        || in_array(strtolower(trim((string) ($_GET['export_sim'] ?? ''))), ['json', 'csv'], true)
    ))
    || ($view === 'informes' && in_array(strtolower(trim((string) ($_GET['format'] ?? ''))), ['csv', 'xlsx', 'pdf'], true))
);

if (isset($_GET['action']) && $view_info && (($view_info['slug'] ?? '') !== 'crm_core')) {
    $action = strtolower(trim((string) $_GET['action']));
    if (preg_match('/^[a-z0-9_]+$/', $action)) {
        if (!$view_path || !file_exists($view_path)) {
            http_response_code(404);
            echo "<div class='p-10 rounded-4xl bg-red-500/10 border border-red-500/20 text-red-500 font-bold'>Error: Vista de módulo no encontrada.</div>";
            exit;
        }

        if (!($view_info['enabled'] ?? false)) {
            $module_action_result = ['ok' => false, 'error' => 'El módulo está desactivado.'];
            include $view_path;
            exit;
        }
        if (!($view_info['allowed'] ?? false)) {
            $module_action_result = ['ok' => false, 'error' => 'Tu grupo no tiene acceso a este módulo.'];
            include $view_path;
            exit;
        }

        $module_action = $gestor_modulos->obtenerAccionModulo($view, $action, $current_group_id);
        if (!$module_action) {
            $module_action_result = ['ok' => false, 'error' => 'La acción solicitada no está declarada para este módulo.'];
            include $view_path;
            exit;
        }

        $allowedMethods = is_array($module_action['methods'] ?? null) ? $module_action['methods'] : ['POST'];
        $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($requestMethod, $allowedMethods, true)) {
            http_response_code(405);
            $module_action_result = ['ok' => false, 'error' => 'Método HTTP no permitido para esta acción.'];
            include $view_path;
            exit;
        }

        $permissionKey = (string) ($module_action['permission'] ?? '');
        $moduleSlug = (string) ($module_action['slug'] ?? '');
        if ($permissionKey !== '' && !$gestor_modulos->tienePermiso($moduleSlug, $permissionKey, $current_group_id)) {
            $module_action_result = ['ok' => false, 'error' => 'No tienes permisos para esta acción del módulo.'];
            include $view_path;
            exit;
        }

        $actionPath = (string) ($module_action['path'] ?? '');
        if ($actionPath === '' || !is_file($actionPath)) {
            $module_action_result = ['ok' => false, 'error' => 'La acción declarada no existe en disco.'];
            include $view_path;
            exit;
        }

        if (!defined('ROUTER_MODULE_CONTEXT')) {
            define('ROUTER_MODULE_CONTEXT', true);
        }

        ob_start();
        try {
            $module_action_result = require $actionPath;
            $module_action_output = (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            ModuleRuntimeDiagnostics::record($moduleSlug, 'action', $actionPath, $exception);
            error_log('[module.action.' . $moduleSlug . '] ' . $exception->getMessage());
            $module_action_result = ['ok' => false, 'error' => 'No se pudo ejecutar la acción del módulo.'];
            $module_action_output = '';
        }
        $moduleAjax = isset($_GET['ajax']) && (int) ($_GET['ajax'] ?? 0) === 1;
        if ($moduleAjax) {
            header('Content-Type: application/json; charset=utf-8');
            if (trim($module_action_output) !== '') {
                echo $module_action_output;
                exit;
            }
            if (!is_array($module_action_result)) {
                $module_action_result = ['ok' => false, 'error' => 'Respuesta inválida de acción de módulo.'];
            }
            echo json_encode($module_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if (trim($module_action_output) !== '') {
            echo $module_action_output;
            exit;
        }
        include $view_path;
        exit;
    }
}

// Lógica de acciones específicas
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $view === 'clientes'
    && isset($_GET['action'])
    && in_array(strtolower(trim((string) $_GET['action'])), ['import', 'dataport_import'], true)
) {
    if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.importar', $current_group_id)) {
        $module_action_result = ['ok' => false, 'error' => 'Tu grupo no tiene permiso para importar clientes.'];
        include __DIR__ . '/views/clientes.php';
        exit;
    }
    $results = require __DIR__ . '/actions/dataport/import.php';
    include __DIR__ . '/views/partials/import_results.php';
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'GET'
    && $view === 'clientes'
    && isset($_GET['action'])
    && in_array(strtolower(trim((string) $_GET['action'])), ['export', 'dataport_export'], true)
) {
    if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.exportar', $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-4 text-red-600 text-sm'>Tu grupo no tiene permiso para exportar clientes.</div>";
        exit;
    }
    require __DIR__ . '/actions/dataport/export.php';
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $view === 'prospectos'
    && isset($_GET['action'])
    && in_array(strtolower(trim((string) $_GET['action'])), ['import', 'dataport_import'], true)
) {
    if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.importar', $current_group_id)) {
        $module_action_result = ['ok' => false, 'error' => 'Tu grupo no tiene permiso para importar prospectos.'];
        include __DIR__ . '/views/prospectos.php';
        exit;
    }
    $results = require __DIR__ . '/actions/dataport/import.php';
    include __DIR__ . '/views/partials/import_results.php';
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'GET'
    && $view === 'prospectos'
    && isset($_GET['action'])
    && in_array(strtolower(trim((string) $_GET['action'])), ['export', 'dataport_export'], true)
) {
    if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.exportar', $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-4 text-red-600 text-sm'>Tu grupo no tiene permiso para exportar prospectos.</div>";
        exit;
    }
    require __DIR__ . '/actions/dataport/export.php';
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $view === 'tareas'
    && isset($_GET['action'])
    && in_array(strtolower(trim((string) $_GET['action'])), ['import', 'dataport_import'], true)
) {
    if (!$gestor_modulos->tienePermiso('crm_core', 'tareas.importar', $current_group_id)) {
        $module_action_result = ['ok' => false, 'error' => 'Tu grupo no tiene permiso para importar tareas.'];
        include __DIR__ . '/views/tareas.php';
        exit;
    }
    $results = require __DIR__ . '/actions/dataport/import.php';
    include __DIR__ . '/views/partials/import_results.php';
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'GET'
    && $view === 'tareas'
    && isset($_GET['action'])
    && in_array(strtolower(trim((string) $_GET['action'])), ['export', 'dataport_export'], true)
) {
    if (!$gestor_modulos->tienePermiso('crm_core', 'tareas.exportar', $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-4 text-red-600 text-sm'>Tu grupo no tiene permiso para exportar tareas.</div>";
        exit;
    }
    require __DIR__ . '/actions/dataport/export.php';
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && $view === 'notas'
    && isset($_GET['action'])
    && in_array(strtolower(trim((string) $_GET['action'])), ['import', 'dataport_import'], true)
) {
    if (!$gestor_modulos->tienePermiso('crm_core', 'notas.importar', $current_group_id)) {
        $module_action_result = ['ok' => false, 'error' => 'Tu grupo no tiene permiso para importar notas.'];
        include __DIR__ . '/views/notas.php';
        exit;
    }
    $results = require __DIR__ . '/actions/dataport/import.php';
    include __DIR__ . '/views/partials/import_results.php';
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'GET'
    && $view === 'notas'
    && isset($_GET['action'])
    && in_array(strtolower(trim((string) $_GET['action'])), ['export', 'dataport_export'], true)
) {
    if (!$gestor_modulos->tienePermiso('crm_core', 'notas.exportar', $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-4 text-red-600 text-sm'>Tu grupo no tiene permiso para exportar notas.</div>";
        exit;
    }
    require __DIR__ . '/actions/dataport/export.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'sidebar_menu_fragment') {
    $sidebar_active_view = strtolower(trim((string) ($_GET['active_view'] ?? '')));
    $admin_sidebar_views = [
        'configuracion', 'configuracion_general', 'configuracion_correo', 'configuracion_temas',
        'configuracion_modulos', 'configuracion_sidebar', 'configuracion_seguridad',
        'configuracion_papelera', 'configuracion_portal_clientes', 'configuracion_auditoria',
        'configuracion_usuarios', 'configuracion_grupos', 'configuracion_api',
        'configuracion_agentes', 'configuracion_pagos', 'configuracion_facturacion',
        'configuracion_triggers', 'solicitudes_datos',
    ];
    if (in_array($sidebar_active_view, $admin_sidebar_views, true)) {
        $_GET['active_section'] = (string) ($_GET['active_section'] ?? $_GET['section'] ?? '');
        include __DIR__ . '/views/sidebar_admin_menu.php';
    } else {
        include __DIR__ . '/views/sidebar_menu.php';
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'sidebar_clickup_fragment') {
    // Bootstrap del tema V2 para el fragment del sidebar clickup.
    // admin.php calcula estas variables al cargar la shell completa, pero cuando
    // HTMX recarga solo el fragment del sidebar las necesitamos aquí también.
    // Sin esto $theme_v2_active es null y sidebar_clickup.php usa los colores
    // hardcodeados ignorando el iconPalette y los tokens de botones del tema.
    if (!isset($theme_v2_active)) {
        require_once __DIR__ . '/src/Themes/ThemeManager.php';
        require_once __DIR__ . '/src/Themes/ThemeSchema.php';
        require_once __DIR__ . '/src/Themes/ThemeResolver.php';
        require_once __DIR__ . '/src/Themes/ThemeValidator.php';
        require_once __DIR__ . '/src/Themes/ThemeCompiler.php';

        $sidebar_theme_slug = null;
        if (!empty($current_user_id)) {
            $sidebarThemeStmt = $pdo->prepare(
                'SELECT setting_value FROM user_settings WHERE user_id = :uid AND setting_key = :key LIMIT 1'
            );
            $sidebarThemeStmt->execute([':uid' => (int) $current_user_id, ':key' => 'theme_slug']);
            $sidebar_theme_slug = (string) ($sidebarThemeStmt->fetchColumn() ?: '') ?: null;
        }

        $sidebar_theme_manager = new App\Themes\ThemeManager(__DIR__ . '/themes');
        $sidebar_active_theme  = $sidebar_theme_manager->resolveTheme($sidebar_theme_slug);
        $sidebar_theme_resolved = is_array($sidebar_active_theme['resolved'] ?? null)
            ? $sidebar_active_theme['resolved'] : [];

        $theme_v2_native = (string) ($sidebar_theme_resolved['compatibility'] ?? '') === 'native';
        $theme_v2_active = defined('THEME_DESIGN_SYSTEM_V2_ENABLED')
            && THEME_DESIGN_SYSTEM_V2_ENABLED
            && $theme_v2_native;
        $theme_v2_tokens = is_array($sidebar_theme_resolved['tokens'] ?? null)
            ? $sidebar_theme_resolved['tokens'] : [];
        $theme_v2_sidebar = is_array($theme_v2_tokens['component']['sidebar'] ?? null)
            ? $theme_v2_tokens['component']['sidebar'] : [];
    }
    include __DIR__ . '/views/sidebar_clickup.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'topbar_icons_fragment') {
    include __DIR__ . '/views/topbar_icons.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'launchpad_fragment') {
    if (!$gestor_modulos->tienePermiso('crm_core', 'apps.ver', $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-4 text-red-600 text-sm'>Tu grupo no tiene permiso para abrir el catálogo de aplicaciones.</div>";
        exit;
    }
    include __DIR__ . '/views/partials/launchpad_catalog.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'clientes' && isset($_GET['action'])) {
    $action = $_GET['action'];
    $allowed_actions = ['create', 'invite', 'create_representative', 'update', 'identity', 'update_inline', 'delete', 'add_note', 'delete_note', 'add_interaction', 'delete_interaction', 'interaction_to_task', 'postpone_interaction', 'complete_interaction_followup', 'assign_staff', 'unassign_staff', 'assign_tag', 'remove_tag', 'create_tag', 'update_tag', 'delete_tag', 'bulk_delete', 'bulk_assign_tag', 'toggle_task_status', 'reset_portal_password_manual', 'send_portal_reset_email', 'revert_snapshot'];
    $permission_map = [
        'create' => 'clientes.crear',
        'invite' => 'clientes.crear',
        'create_representative' => 'clientes.crear',
        'update' => 'clientes.editar',
        'identity' => 'clientes.editar',
        'update_inline' => 'clientes.editar',
        'delete' => 'clientes.eliminar',
        'add_note' => 'clientes.editar',
        'delete_note' => 'clientes.editar',
        'add_interaction' => 'clientes.editar',
        'delete_interaction' => 'clientes.editar',
        'interaction_to_task' => 'clientes.editar',
        'postpone_interaction' => 'clientes.editar',
        'complete_interaction_followup' => 'clientes.editar',
        'assign_staff' => 'clientes.editar',
        'unassign_staff' => 'clientes.editar',
        'assign_tag' => 'clientes.editar',
        'remove_tag' => 'clientes.editar',
        'create_tag' => 'clientes.editar',
        'update_tag' => 'clientes.editar',
        'delete_tag' => 'clientes.editar',
        'bulk_delete' => 'clientes.eliminar',
        'bulk_assign_tag' => 'clientes.editar',
        'toggle_task_status' => 'clientes.editar',
        'reset_portal_password_manual' => 'clientes.editar',
        'send_portal_reset_email' => 'clientes.editar',
        'revert_snapshot' => 'clientes.editar',
    ];
    $postedId = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if ($action === 'create' && $postedId > 0) {
        $action = 'update';
    }

    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permission_map[$action], $current_group_id)) {
            $client_action_result = ['ok' => false, 'error' => 'No tienes permisos para esta acción sobre clientes.'];
            include __DIR__ . '/views/clientes.php';
            exit;
        }
        $client_action_result = require __DIR__ . "/actions/clients/{$action}.php";
        if ($action === 'update_inline' || ((int) ($_GET['ajax'] ?? 0) === 1)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($client_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        include __DIR__ . '/views/clientes.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($view, ['usuarios', 'configuracion_usuarios'], true) && isset($_GET['action'])) {
    $action = $_GET['action'];
    $allowed_actions = ['create', 'invite', 'update', 'delete'];
    $permission_map = $view === 'configuracion_usuarios'
        ? ['create' => 'configuracion_usuarios.crear', 'invite' => 'configuracion_usuarios.crear', 'update' => 'configuracion_usuarios.editar', 'delete' => 'configuracion_usuarios.eliminar']
        : ['create' => 'usuarios.crear', 'invite' => 'usuarios.crear', 'update' => 'usuarios.editar', 'delete' => 'usuarios.eliminar'];
    $usuarios_view_file = $view === 'configuracion_usuarios' ? '/views/configuracion_usuarios.php' : '/views/usuarios.php';
    $postedId = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if ($action === 'create' && $postedId > 0) {
        $action = 'update';
    }

    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permission_map[$action], $current_group_id)) {
            $user_action_result = ['ok' => false, 'error' => 'No tienes permisos para esta acción sobre usuarios.'];
            include __DIR__ . $usuarios_view_file;
            exit;
        }
        $user_action_result = require __DIR__ . "/actions/usuarios/{$action}.php";
        include __DIR__ . $usuarios_view_file;
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($view, ['grupos', 'configuracion_grupos'], true) && isset($_GET['action'])) {
    $action = $_GET['action'];
    $allowed_actions = ['create', 'update', 'delete', 'reset_permissions'];
    $permission_map = $view === 'configuracion_grupos'
        ? ['create' => 'configuracion_grupos.crear', 'update' => 'configuracion_grupos.editar', 'delete' => 'configuracion_grupos.eliminar', 'reset_permissions' => 'modulos.permisos']
        : ['create' => 'grupos.crear', 'update' => 'grupos.editar', 'delete' => 'grupos.eliminar', 'reset_permissions' => 'modulos.permisos'];
    $grupos_view_file = $view === 'configuracion_grupos' ? '/views/configuracion_grupos.php' : '/views/grupos.php';
    $postedId = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if ($action === 'create' && $postedId > 0) {
        $action = 'update';
    }

    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permission_map[$action], $current_group_id)) {
            $group_action_result = ['ok' => false, 'error' => 'No tienes permisos para esta acción sobre grupos.'];
            include __DIR__ . $grupos_view_file;
            exit;
        }
        $group_action_result = require __DIR__ . "/actions/grupos/{$action}.php";
        if (
            $view === 'configuracion_grupos'
            && $action === 'create'
            && !empty($group_action_result['ok'])
            && (int) ($group_action_result['group_id'] ?? 0) > 0
        ) {
            $createdGroupId = (int) $group_action_result['group_id'];
            $_GET['mode'] = 'permissions';
            $_GET['group_id'] = $createdGroupId;
            $_GET['permission_module'] = 'crm_core';
            if (strtolower((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '')) === 'true') {
                header('HX-Push-Url: admin.php?' . http_build_query([
                    'view' => 'configuracion',
                    'section' => 'configuracion_grupos',
                    'mode' => 'permissions',
                    'group_id' => $createdGroupId,
                    'permission_module' => 'crm_core',
                ]));
            }
        }
        if (
            $action === 'reset_permissions'
            && !empty($_POST['return_to_permissions'])
            && (int) ($_POST['id'] ?? 0) > 0
        ) {
            $resetGroupId = (int) $_POST['id'];
            $_GET['mode'] = 'permissions';
            $_GET['group_id'] = $resetGroupId;
            $_GET['permission_module'] = strtolower(trim((string) ($_POST['permission_module'] ?? 'crm_core')));
            $_GET['permission_domain'] = strtolower(trim((string) ($_POST['permission_domain'] ?? 'all')));
            $grupos_hx_target_override = trim((string) ($_SERVER['HTTP_HX_TARGET'] ?? ''));
            if (!empty($group_action_result['ok']) && strtolower((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '')) === 'true') {
                $resetPushQuery = $view === 'configuracion_grupos'
                    ? [
                        'view' => 'configuracion',
                        'section' => 'configuracion_grupos',
                        'mode' => 'permissions',
                        'group_id' => $resetGroupId,
                        'permission_module' => $_GET['permission_module'],
                    ]
                    : [
                        'view' => 'grupos',
                        'mode' => 'permissions',
                        'group_id' => $resetGroupId,
                        'permission_module' => $_GET['permission_module'],
                    ];
                header('HX-Push-Url: admin.php?' . http_build_query($resetPushQuery));
            }
        }
        include __DIR__ . $grupos_view_file;
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'prospectos' && isset($_GET['action'])) {
    $action = $_GET['action'];
    $allowed_actions = ['create', 'update', 'identity', 'create_representative', 'update_inline', 'delete', 'convert', 'bulk_delete', 'bulk_assign_label', 'assign_label', 'create_label', 'update_label', 'delete_label', 'remove_label', 'add_interaction', 'delete_interaction', 'interaction_to_task', 'postpone_interaction', 'complete_interaction_followup', 'update_followup_status', 'save_followup_rating', 'save_followup_routes', 'revert_snapshot', 'ads_google_source_save', 'ads_google_source_rotate_key', 'ads_google_create_prospect', 'ads_google_mark_discarded', 'ads_google_reprocess'];
    $permission_map = [
        'create' => 'prospectos.crear',
        'update' => 'prospectos.editar',
        'identity' => 'prospectos.editar',
        'create_representative' => 'prospectos.editar',
        'update_inline' => 'prospectos.editar',
        'delete' => 'prospectos.eliminar',
        'convert' => 'prospectos.convertir',
        'bulk_delete' => 'prospectos.eliminar',
        'bulk_assign_label' => 'prospectos.editar',
        'assign_label' => 'prospectos.editar',
        'create_label' => 'prospectos.editar',
        'update_label' => 'prospectos.editar',
        'delete_label' => 'prospectos.editar',
        'remove_label' => 'prospectos.editar',
        'add_interaction' => 'prospectos.editar',
        'delete_interaction' => 'prospectos.editar',
        'interaction_to_task' => 'prospectos.editar',
        'postpone_interaction' => 'prospectos.editar',
        'complete_interaction_followup' => 'prospectos.editar',
        'update_followup_status' => 'prospectos.editar',
        'save_followup_rating' => 'prospectos.editar',
        'save_followup_routes' => 'prospectos.editar',
        'revert_snapshot' => 'prospectos.editar',
        'ads_google_source_save' => 'prospectos.editar',
        'ads_google_source_rotate_key' => 'prospectos.editar',
        'ads_google_create_prospect' => 'prospectos.editar',
        'ads_google_mark_discarded' => 'prospectos.editar',
        'ads_google_reprocess' => 'prospectos.editar',
    ];
    $postedId = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if ($action === 'create' && $postedId > 0) {
        $action = 'update';
    }

    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permission_map[$action], $current_group_id)) {
            $prospect_action_result = ['ok' => false, 'error' => 'No tienes permisos para esta acción sobre prospectos.'];
            if ($action === 'update_followup_status' || $action === 'save_followup_rating') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($prospect_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            include __DIR__ . '/views/prospectos.php';
            exit;
        }
        $prospect_action_result = require __DIR__ . "/actions/prospectos/{$action}.php";
        $convertedClientId = $action === 'convert' ? max(0, (int) ($prospect_action_result['client_id'] ?? 0)) : 0;
        if (
            $convertedClientId > 0
            && ((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '') === 'true')
            && ((int) ($_GET['ajax'] ?? 0) !== 1)
        ) {
            header('HX-Retarget: #main-content');
            header('HX-Reswap: innerHTML');
            header('HX-Push-Url: admin.php?' . http_build_query([
                'view' => 'clientes',
                'modo' => 'detalle',
                'id' => $convertedClientId,
            ]));
            $_GET['view'] = 'clientes';
            $_GET['modo'] = 'detalle';
            $_GET['id'] = $convertedClientId;
            include __DIR__ . '/views/clientes.php';
            exit;
        }
        if ($action === 'update_followup_status' || $action === 'save_followup_rating' || $action === 'update_inline' || ((int) ($_GET['ajax'] ?? 0) === 1)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($prospect_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        include __DIR__ . '/views/prospectos.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'perfil' && isset($_GET['action'])) {
    $action = $_GET['action'];
    if (in_array($action, ['update', 'twofa'], true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', 'perfil.ver', $current_group_id)) {
            $profile_action_result = ['ok' => false, 'error' => 'No tienes permisos para editar tu perfil.'];
            include __DIR__ . '/views/perfil.php';
            exit;
        }
        if ($action === 'update') {
            $profile_action_result = require __DIR__ . '/actions/perfil/update.php';
        } else {
            $profile_action_result = require __DIR__ . '/actions/perfil/twofa.php';
        }
        include __DIR__ . '/views/perfil.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'tareas' && isset($_GET['action'])) {
    $action = $_GET['action'];
    $isAjaxTaskRequest = ((int) ($_GET['ajax'] ?? 0)) === 1;
    $allowed_actions = ['create', 'update', 'update_media', 'delete', 'toggle_status', 'update_status', 'bulk_update_status', 'assign_label', 'unassign_label', 'create_label', 'update_label', 'delete_label', 'create_category', 'update_category', 'delete_category', 'create_step', 'update_step', 'delete_step', 'save_steps_bulk', 'thread_post', 'subtask_create', 'subtask_toggle', 'subtask_delete'];
    $permission_map = [
        'create' => 'tareas.crear',
        'update' => 'tareas.editar',
        'update_media' => 'tareas.editar',
        'delete' => 'tareas.eliminar',
        'toggle_status' => 'tareas.editar',
        'update_status' => 'tareas.editar',
        'bulk_update_status' => 'tareas.editar',
        'assign_label' => 'tareas.editar',
        'unassign_label' => 'tareas.editar',
        'create_label' => 'tareas.editar',
        'update_label' => 'tareas.editar',
        'delete_label' => 'tareas.editar',
        'create_category' => 'tareas.configurar_flujo',
        'update_category' => 'tareas.configurar_flujo',
        'delete_category' => 'tareas.configurar_flujo',
        'create_step' => 'tareas.configurar_flujo',
        'update_step' => 'tareas.configurar_flujo',
        'delete_step' => 'tareas.configurar_flujo',
        'save_steps_bulk' => 'tareas.configurar_flujo',
        'thread_post' => 'tareas.editar',
        'subtask_create' => 'tareas.editar',
        'subtask_toggle' => 'tareas.editar',
        'subtask_delete' => 'tareas.editar',
    ];
    $postedId = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if ($action === 'create' && $postedId > 0) {
        $action = 'update';
    }

    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permission_map[$action], $current_group_id)) {
            $task_action_result = ['ok' => false, 'error' => 'No tienes permisos para esta acción sobre tareas.'];
            if (in_array($action, ['thread_post', 'subtask_create', 'subtask_toggle', 'subtask_delete'], true) || $isAjaxTaskRequest) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($task_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            include __DIR__ . '/views/tareas.php';
            exit;
        }
        $task_action_result = require __DIR__ . "/actions/tareas/{$action}.php";
        if (in_array($action, ['thread_post', 'subtask_create', 'subtask_toggle', 'subtask_delete'], true) || $isAjaxTaskRequest) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($task_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        include __DIR__ . '/views/tareas.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'tareas' && isset($_GET['action'])) {
    $action = (string) $_GET['action'];
    if ($action === 'thread_messages' || $action === 'subtasks' || $action === 'entity_lookup') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'tareas.ver', $current_group_id)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para ver tareas.', 'messages' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $thread_payload = $action === 'subtasks'
            ? require __DIR__ . '/actions/tareas/subtasks.php'
            : ($action === 'entity_lookup'
                ? require __DIR__ . '/actions/tareas/entity_lookup.php'
                : require __DIR__ . '/actions/tareas/thread_messages.php');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($thread_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'knowledge' && isset($_GET['action'])) {
    require_once __DIR__ . '/actions/knowledge/_knowledge_utils.php';
    $action = strtolower(trim((string) $_GET['action']));
    $allowedActions = [
        'create_book',
        'update_book',
        'update_book_status',
        'delete_book',
        'create_article',
        'update_article',
        'delete_article',
        'create_page',
        'update_page',
        'publish_page',
        'update_page_order',
        'delete_page',
        'save_steps_bulk',
        'save_tags',
        'save_book_members',
        'save_article_members',
        'save_book_portal_access',
        'save_article_portal_access',
        'upload_attachment',
    ];
    $permissionMap = [
        'create_book' => 'knowledge.crear',
        'update_book' => 'knowledge.editar',
        'update_book_status' => 'knowledge.editar',
        'delete_book' => 'knowledge.eliminar',
        'create_article' => 'knowledge.crear',
        'update_article' => 'knowledge.editar',
        'delete_article' => 'knowledge.eliminar',
        'create_page' => 'knowledge.crear',
        'update_page' => 'knowledge.editar',
        'publish_page' => 'knowledge.editar',
        'update_page_order' => 'knowledge.editar',
        'delete_page' => 'knowledge.eliminar',
        'save_steps_bulk' => 'knowledge.gestionar_estructura',
        'save_tags' => 'knowledge.gestionar_tags',
        'save_book_members' => 'knowledge.gestionar_miembros',
        'save_article_members' => 'knowledge.gestionar_miembros',
        'save_book_portal_access' => 'knowledge.publicar_portal',
        'save_article_portal_access' => 'knowledge.publicar_portal',
        'upload_attachment' => 'knowledge.editar',
    ];

    if (in_array($action, $allowedActions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permissionMap[$action], $current_group_id)) {
            $knowledge_action_result = ['ok' => false, 'error' => 'No tienes permisos para esta acción de conocimiento.'];
            include __DIR__ . '/views/knowledge.php';
            exit;
        }

        $knowledge_action_result = require __DIR__ . '/actions/knowledge/' . $action . '.php';
        if ($action === 'create_page' && !empty($knowledge_action_result['ok']) && (int) ($knowledge_action_result['page_id'] ?? 0) > 0) {
            $_GET['page_id'] = (int) $knowledge_action_result['page_id'];
        }
        include __DIR__ . '/views/knowledge.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'solicitudes_datos' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    $allowedActions = ['approved', 'rejected', 'partial', 'retry_external'];
    if (in_array($action, $allowedActions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', 'solicitudes_datos.gestionar', $current_group_id)) {
            $solicitudes_datos_action_result = ['ok' => false, 'error' => 'No tienes permisos para gestionar solicitudes RGPD.'];
            include __DIR__ . '/views/solicitudes_datos.php';
            exit;
        }
        $solicitudes_datos_action_result = require __DIR__ . '/actions/solicitudes_datos/resolve.php';
        include __DIR__ . '/views/solicitudes_datos.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'notas' && isset($_GET['action'])) {
    $action = $_GET['action'];
    $allowed_actions = ['create', 'update', 'delete', 'upsert_external', 'bulk_delete', 'bulk_assign_category', 'thread_post', 'create_category', 'update_category', 'delete_category'];
    $permission_map = [
        'create' => 'notas.crear',
        'update' => 'notas.editar',
        'delete' => 'notas.eliminar',
        'upsert_external' => 'notas.editar',
        'bulk_delete' => 'notas.eliminar',
        'bulk_assign_category' => 'notas.editar',
        'thread_post' => 'notas.editar',
        'create_category' => 'notas.editar',
        'update_category' => 'notas.editar',
        'delete_category' => 'notas.editar',
    ];

    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permission_map[$action], $current_group_id)) {
            $notes_action_result = ['ok' => false, 'error' => 'No tienes permisos para esta acción sobre notas.'];
            if ($action === 'thread_post') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($notes_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            include __DIR__ . '/views/notas.php';
            exit;
        }
        $notes_action_result = require __DIR__ . "/actions/notas/{$action}.php";
        if ($action === 'thread_post') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($notes_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        include __DIR__ . '/views/notas.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'notas' && isset($_GET['action'])) {
    $action = (string) $_GET['action'];
    if ($action === 'thread_messages') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'notas.ver', $current_group_id)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para ver notas.', 'messages' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $thread_payload = require __DIR__ . '/actions/notas/thread_messages.php';
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($thread_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'mensajes' && isset($_GET['action'])) {
    $action = $_GET['action'];
    $allowed_actions = ['save_campaign', 'dispatch_campaign', 'control_campaign', 'save_delivery_provider', 'save_template', 'delete_template'];
    $permission_map = [
        'save_campaign' => 'mensajes.crear',
        'dispatch_campaign' => 'mensajes.crear',
        'control_campaign' => 'mensajes.crear',
        'save_delivery_provider' => 'mensajes.crear',
        'save_template' => 'mensajes.crear',
        'delete_template' => 'mensajes.crear',
    ];

    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permission_map[$action], $current_group_id)) {
            $message_action_result = ['ok' => false, 'error' => 'No tienes permisos para crear campañas email.'];
            include __DIR__ . '/views/mensajes.php';
            exit;
        }
        $message_action_result = require __DIR__ . "/actions/mensajes/{$action}.php";
        include __DIR__ . '/views/mensajes.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_general' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'save_general') {
        if (!crm_can_manage_general_config($gestor_modulos, $current_group_id)) {
            $general_action_result = ['ok' => false, 'error' => 'No tienes permisos para modificar la configuración general.'];
            include __DIR__ . '/views/configuracion_general.php';
            exit;
        }
        $general_action_result = require __DIR__ . '/actions/configuracion/save_general.php';
        include __DIR__ . '/views/configuracion_general.php';
        exit;
    }
    if ($action === 'mail_sync_now') {
        if (!crm_can_manage_general_config($gestor_modulos, $current_group_id)) {
            $general_action_result = ['ok' => false, 'error' => 'No tienes permisos para operar la sincronización de correo.'];
            include __DIR__ . '/views/configuracion_general.php';
            exit;
        }
        $general_action_result = require __DIR__ . '/actions/mail/sync_now_action.php';
        include __DIR__ . '/views/configuracion_general.php';
        exit;
    }
    if ($action === 'mail_thread_reply') {
        if (!crm_can_reply_core_mail($gestor_modulos, $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para responder correos.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard';
        require __DIR__ . '/actions/mail/thread_reply_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_assign') {
        if (!crm_can_assign_core_mail($gestor_modulos, $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para asignar hilos de correo.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard';
        require __DIR__ . '/actions/mail/thread_assign_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_link') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para enlazar hilos de correo.</div>';
            exit;
        }
        $mailLinkEntityCompound = trim((string) ($_POST['entity_compound'] ?? ''));
        $mailLinkEntityType = strtolower(trim((string) ($_POST['entity_type'] ?? '')));
        if ($mailLinkEntityCompound !== '' && str_contains($mailLinkEntityCompound, ':')) {
            [$mailLinkEntityTypeRaw] = explode(':', $mailLinkEntityCompound, 2);
            $mailLinkEntityType = strtolower(trim((string) $mailLinkEntityTypeRaw));
        }
        $mailLinkPermission = match ($mailLinkEntityType) {
            'client' => 'clientes.editar',
            'prospect' => 'prospectos.editar',
            default => '',
        };
        if ($mailLinkPermission === '' || !$gestor_modulos->tienePermiso('crm_core', $mailLinkPermission, $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para vincular este hilo a la entidad seleccionada.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard';
        require __DIR__ . '/actions/mail/thread_link_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_convert_ticket') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para convertir hilos en tickets.</div>';
            exit;
        }
        if (!$gestor_modulos->tienePermiso('crm_core', 'tickets.gestionar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para convertir hilos en tickets.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard';
        require __DIR__ . '/actions/mail/thread_convert_ticket_fragment.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'correo' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'mail_sync_now') {
        if (!crm_can_manage_general_config($gestor_modulos, $current_group_id)) {
            $mail_action_result = ['ok' => false, 'error' => 'No tienes permisos para operar la sincronización de correo.'];
            include __DIR__ . '/views/correo.php';
            exit;
        }
        $mail_action_result = require __DIR__ . '/actions/mail/sync_now_action.php';
        include __DIR__ . '/views/correo.php';
        exit;
    }
    if ($action === 'mail_thread_reply') {
        if (!crm_can_reply_core_mail($gestor_modulos, $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para responder correos.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=correo';
        require __DIR__ . '/actions/mail/thread_reply_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_assign') {
        if (!crm_can_assign_core_mail($gestor_modulos, $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para asignar hilos de correo.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=correo';
        require __DIR__ . '/actions/mail/thread_assign_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_link') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para enlazar hilos de correo.</div>';
            exit;
        }
        $mailLinkEntityCompound = trim((string) ($_POST['entity_compound'] ?? ''));
        $mailLinkEntityType = strtolower(trim((string) ($_POST['entity_type'] ?? '')));
        if ($mailLinkEntityCompound !== '' && str_contains($mailLinkEntityCompound, ':')) {
            [$mailLinkEntityTypeRaw] = explode(':', $mailLinkEntityCompound, 2);
            $mailLinkEntityType = strtolower(trim((string) $mailLinkEntityTypeRaw));
        }
        $mailLinkPermission = match ($mailLinkEntityType) {
            'client' => 'clientes.editar',
            'prospect' => 'prospectos.editar',
            default => '',
        };
        if ($mailLinkPermission === '' || !$gestor_modulos->tienePermiso('crm_core', $mailLinkPermission, $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para vincular este hilo a la entidad seleccionada.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=correo';
        require __DIR__ . '/actions/mail/thread_link_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_convert_ticket') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para convertir hilos en tickets.</div>';
            exit;
        }
        if (!$gestor_modulos->tienePermiso('crm_core', 'tickets.gestionar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para convertir hilos en tickets.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=correo';
        require __DIR__ . '/actions/mail/thread_convert_ticket_fragment.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'configuracion_general' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'mail_thread_detail') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para ver el hilo de correo.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=configuracion_general&section=configuracion_correo&correo_tab=dashboard';
        require __DIR__ . '/actions/mail/thread_detail_fragment.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'correo' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'mail_thread_detail') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_general.ver', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para ver el hilo de correo.</div>';
            exit;
        }
        $mailThreadActionBase = 'router.php?view=correo';
        require __DIR__ . '/actions/mail/thread_detail_fragment.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'clientes' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'mail_thread_reply') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para responder correos desde clientes.</div>';
            exit;
        }
        $clientId = max(0, (int) ($_GET['id'] ?? 0));
        $detalleTab = trim((string) ($_GET['tab'] ?? 'correos'));
        $detalleMonth = trim((string) ($_GET['month'] ?? date('Y-m')));
        $mailThreadActionBase = 'router.php?view=clientes&modo=detalle&id=' . $clientId . '&tab=' . urlencode($detalleTab) . '&month=' . urlencode($detalleMonth);
        require __DIR__ . '/actions/mail/thread_reply_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_assign') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para asignar correos desde clientes.</div>';
            exit;
        }
        $clientId = max(0, (int) ($_GET['id'] ?? 0));
        $detalleTab = trim((string) ($_GET['tab'] ?? 'correos'));
        $detalleMonth = trim((string) ($_GET['month'] ?? date('Y-m')));
        $mailThreadActionBase = 'router.php?view=clientes&modo=detalle&id=' . $clientId . '&tab=' . urlencode($detalleTab) . '&month=' . urlencode($detalleMonth);
        require __DIR__ . '/actions/mail/thread_assign_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_link') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para enlazar correos desde clientes.</div>';
            exit;
        }
        $clientId = max(0, (int) ($_GET['id'] ?? 0));
        $detalleTab = trim((string) ($_GET['tab'] ?? 'correos'));
        $detalleMonth = trim((string) ($_GET['month'] ?? date('Y-m')));
        $mailThreadActionBase = 'router.php?view=clientes&modo=detalle&id=' . $clientId . '&tab=' . urlencode($detalleTab) . '&month=' . urlencode($detalleMonth);
        require __DIR__ . '/actions/mail/thread_link_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_convert_ticket') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para convertir correos en tickets desde clientes.</div>';
            exit;
        }
        $clientId = max(0, (int) ($_GET['id'] ?? 0));
        $detalleTab = trim((string) ($_GET['tab'] ?? 'correos'));
        $detalleMonth = trim((string) ($_GET['month'] ?? date('Y-m')));
        $mailThreadActionBase = 'router.php?view=clientes&modo=detalle&id=' . $clientId . '&tab=' . urlencode($detalleTab) . '&month=' . urlencode($detalleMonth);
        require __DIR__ . '/actions/mail/thread_convert_ticket_fragment.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'prospectos' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'mail_thread_reply') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para responder correos desde prospectos.</div>';
            exit;
        }
        $prospectId = max(0, (int) ($_GET['id'] ?? 0));
        $mailThreadActionBase = 'router.php?view=prospectos&modo=detalle&id=' . $prospectId;
        require __DIR__ . '/actions/mail/thread_reply_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_assign') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para asignar correos desde prospectos.</div>';
            exit;
        }
        $prospectId = max(0, (int) ($_GET['id'] ?? 0));
        $mailThreadActionBase = 'router.php?view=prospectos&modo=detalle&id=' . $prospectId;
        require __DIR__ . '/actions/mail/thread_assign_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_link') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para enlazar correos desde prospectos.</div>';
            exit;
        }
        $prospectId = max(0, (int) ($_GET['id'] ?? 0));
        $mailThreadActionBase = 'router.php?view=prospectos&modo=detalle&id=' . $prospectId;
        require __DIR__ . '/actions/mail/thread_link_fragment.php';
        exit;
    }
    if ($action === 'mail_thread_convert_ticket') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para convertir correos en tickets desde prospectos.</div>';
            exit;
        }
        $prospectId = max(0, (int) ($_GET['id'] ?? 0));
        $mailThreadActionBase = 'router.php?view=prospectos&modo=detalle&id=' . $prospectId;
        require __DIR__ . '/actions/mail/thread_convert_ticket_fragment.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'clientes' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'mail_thread_detail') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para ver correos desde clientes.</div>';
            exit;
        }
        $clientId = max(0, (int) ($_GET['id'] ?? 0));
        $detalleTab = trim((string) ($_GET['tab'] ?? 'correos'));
        $detalleMonth = trim((string) ($_GET['month'] ?? date('Y-m')));
        $mailThreadActionBase = 'router.php?view=clientes&modo=detalle&id=' . $clientId . '&tab=' . urlencode($detalleTab) . '&month=' . urlencode($detalleMonth);
        require __DIR__ . '/actions/mail/thread_detail_fragment.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'prospectos' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'mail_thread_detail') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.editar', $current_group_id)) {
            http_response_code(403);
            echo '<div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">No tienes permisos para ver correos desde prospectos.</div>';
            exit;
        }
        $prospectId = max(0, (int) ($_GET['id'] ?? 0));
        $mailThreadActionBase = 'router.php?view=prospectos&modo=detalle&id=' . $prospectId;
        require __DIR__ . '/actions/mail/thread_detail_fragment.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_portal_clientes' && isset($_GET['action'])) {
    $action = $_GET['action'];
    if (in_array($action, ['save_portal_clientes'], true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_portal_clientes.ver', $current_group_id)) {
            $portal_action_result = ['ok' => false, 'error' => 'No tienes permisos para modificar el portal de clientes.'];
            include __DIR__ . '/views/configuracion_portal_clientes.php';
            exit;
        }
        if ($action === 'save_portal_clientes') {
            $portal_action_result = require __DIR__ . '/actions/configuracion/save_portal_clientes.php';
        }
        include __DIR__ . '/views/configuracion_portal_clientes.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'calendario' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'sync_info') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'calendario.ver', $current_group_id)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para ver calendario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $token = calendar_sync_token_ensure($pdo, (int) $current_user_id, false);
        $feedPath = app_path('router.php');
        $feedHttps = calendar_sync_abs_url($feedPath, [
            'view' => 'calendario',
            'action' => 'ics',
            'token' => $token,
        ]);
        $webcal = preg_replace('#^https://#i', 'webcal://', $feedHttps);
        if ($webcal === null || $webcal === $feedHttps) {
            $webcal = preg_replace('#^http://#i', 'webcal://', $feedHttps);
        }
        $google = 'https://calendar.google.com/calendar/render?cid=' . rawurlencode($feedHttps);
        $subscribe = calendar_sync_abs_url($feedPath, [
            'view' => 'calendario',
            'action' => 'subscribe',
            'token' => $token,
        ]);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'token' => $token,
            'feed_url' => $feedHttps,
            'webcal_url' => $webcal,
            'google_url' => $google,
            'subscribe_url' => $subscribe,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'feed') {
        require_once __DIR__ . '/src/Calendar/calendar_events.php';

        $startRaw = trim((string) ($_GET['start'] ?? ''));
        $endRaw = trim((string) ($_GET['end'] ?? ''));
        $start = calendar_parse_date($startRaw) ?? new DateTimeImmutable('first day of this month 00:00:00');
        $end = calendar_parse_date($endRaw) ?? $start->modify('+45 days');
        if ($end <= $start) {
            $end = $start->modify('+1 day');
        }

        $scope = strtolower(trim((string) ($_GET['scope'] ?? 'global')));
        if (!in_array($scope, ['global', 'client', 'prospect', 'module'], true)) {
            $scope = 'global';
        }
        $scopeId = max(0, (int) ($_GET['scope_id'] ?? 0));
        $sources = [];
        $sourcesParam = trim((string) ($_GET['sources'] ?? ''));
        if ($sourcesParam !== '') {
            foreach (explode(',', $sourcesParam) as $sourceRaw) {
                $sourceValue = strtolower(trim((string) $sourceRaw));
                if ($sourceValue !== '') {
                    $sources[] = $sourceValue;
                }
            }
        }
        $sources = array_values(array_unique($sources));
        $includeActivity = in_array(strtolower(trim((string) ($_GET['activity'] ?? ''))), ['1', 'true', 'yes'], true);

        $calendarFeedStartedAt = microtime(true);
        $events = calendar_fetch_events_canonical(
            $pdo,
            $gestor_modulos ?? null,
            $start,
            $end,
            $current_group_id,
            [
                'scope' => $scope,
                'scope_id' => $scopeId,
                'sources' => $sources,
                'viewer_user_id' => (int) ($current_user_id ?? 0),
                'include_activity' => $includeActivity,
            ]
        );
        $calendarFeedDurationMs = (microtime(true) - $calendarFeedStartedAt) * 1000;
        if (!headers_sent()) {
            header(sprintf('Server-Timing: calendar-feed;dur=%.1f', $calendarFeedDurationMs));
        }

        $payload = [];
        foreach ($events as $event) {
            $evStart = $event['start_at'] ?? null;
            $evEnd = $event['end_at'] ?? null;
            if (!($evStart instanceof DateTimeImmutable)) {
                continue;
            }
            if (!($evEnd instanceof DateTimeImmutable)) {
                $evEnd = $evStart;
            }
            $payload[] = [
                'id' => (string) ($event['id'] ?? (($event['source'] ?? 'core') . ':' . (int) ($event['entity_id'] ?? 0))),
                'title' => (string) ($event['title'] ?? 'Evento'),
                'start' => $evStart->format(DateTimeInterface::ATOM),
                'end' => $evEnd->format(DateTimeInterface::ATOM),
                'allDay' => (bool) ($event['all_day'] ?? false),
                'backgroundColor' => null,
                'borderColor' => null,
                'classNames' => ['crm-cal-' . strtolower((string) ($event['color'] ?? 'slate'))],
                'extendedProps' => [
                    'source' => (string) ($event['source'] ?? 'core'),
                    'type' => (string) ($event['type'] ?? 'event'),
                    'entity_id' => (int) ($event['entity_id'] ?? 0),
                    'href' => (string) ($event['href'] ?? ''),
                    'editable' => (string) ($event['source'] ?? '') === 'core_calendar',
                    'is_draggable' => (bool) ($event['is_draggable'] ?? false),
                    'is_resizable' => (bool) ($event['is_resizable'] ?? false),
                    'client_id' => (int) ($event['client_id'] ?? 0),
                    'prospect_id' => (int) ($event['prospect_id'] ?? 0),
                    'owner_user_id' => (int) ($event['owner_user_id'] ?? 0),
                    'context' => (string) ($event['context'] ?? 'global'),
                    'context_id' => (int) ($event['context_id'] ?? 0),
                    'meta' => is_array($event['meta'] ?? null) ? $event['meta'] : [],
                ],
            ];
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'events' => $payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'event_payload') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'calendario.ver', $current_group_id)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para ver eventos.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $eventId = (int) ($_GET['id'] ?? 0);
        if ($eventId <= 0) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Evento inválido.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        require_once __DIR__ . '/src/Application/Service/CalendarService.php';
        $calendarService = new \App\Application\Service\CalendarService($pdo);
        $result = $calendarService->fetchEventDetail($eventId, (int) ($current_user_id ?? 0));
        if (!($result['ok'] ?? false)) {
            http_response_code((int) ($result['status'] ?? 404));
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => (string) ($result['error'] ?? 'No se encontró el evento.')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $event = is_array($result['data'] ?? null) ? $result['data'] : null;
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'event' => $event], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'corechat' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    $allowedActions = ['bootstrap_state', 'unread_counters', 'topic_detail', 'feed', 'mention_lookup', 'hashtag_lookup', 'events_since'];
    if (in_array($action, $allowedActions, true)) {
        $payload = require __DIR__ . "/actions/corechat/{$action}.php";
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'corechat' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    $allowedActions = ['message_post', 'topic_create', 'topic_rename', 'topic_archive', 'topic_delete', 'topic_move', 'topic_follow', 'topic_status', 'channel_create', 'channel_rename', 'channel_archive', 'channel_delete', 'message_support', 'message_read', 'message_delete', 'message_favorite'];
    if (in_array($action, $allowedActions, true)) {
        $payload = require __DIR__ . "/actions/corechat/{$action}.php";
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'calendario' && isset($_GET['action'])) {
    require_once __DIR__ . '/src/Calendar/calendar_notifications.php';
    require_once __DIR__ . '/src/Application/Service/CalendarService.php';
    $action = $_GET['action'];
    if ($action === 'rotate_sync_token') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'calendario.ver', $current_group_id)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para ver calendario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $token = calendar_sync_token_ensure($pdo, (int) $current_user_id, true);
        $feedPath = app_path('router.php');
        $feedHttps = calendar_sync_abs_url($feedPath, [
            'view' => 'calendario',
            'action' => 'ics',
            'token' => $token,
        ]);
        $webcal = preg_replace('#^https://#i', 'webcal://', $feedHttps);
        if ($webcal === null || $webcal === $feedHttps) {
            $webcal = preg_replace('#^http://#i', 'webcal://', $feedHttps);
        }
        $google = 'https://calendar.google.com/calendar/render?cid=' . rawurlencode($feedHttps);
        $subscribe = calendar_sync_abs_url($feedPath, [
            'view' => 'calendario',
            'action' => 'subscribe',
            'token' => $token,
        ]);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'token' => $token,
            'feed_url' => $feedHttps,
            'webcal_url' => $webcal,
            'google_url' => $google,
            'subscribe_url' => $subscribe,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    $calendarResolveContext = static function (string $scopeRaw, int $scopeIdRaw, int $clientIdRaw, int $prospectIdRaw): array {
        $scope = strtolower(trim($scopeRaw));
        if (!in_array($scope, ['global', 'client', 'prospect', 'module'], true)) {
            $scope = 'global';
        }
        $scopeId = max(0, $scopeIdRaw);
        $clientId = max(0, $clientIdRaw);
        $prospectId = max(0, $prospectIdRaw);

        if ($scope === 'client' && $scopeId > 0) {
            $clientId = $scopeId;
            $prospectId = 0;
        } elseif ($scope === 'prospect' && $scopeId > 0) {
            $prospectId = $scopeId;
            $clientId = 0;
        } elseif ($scope !== 'global') {
            if ($clientId > 0) {
                $scope = 'client';
                $scopeId = $clientId;
            } elseif ($prospectId > 0) {
                $scope = 'prospect';
                $scopeId = $prospectId;
            } else {
                $scope = 'global';
                $scopeId = 0;
            }
        } else {
            if ($clientId > 0) {
                $scope = 'client';
                $scopeId = $clientId;
                $prospectId = 0;
            } elseif ($prospectId > 0) {
                $scope = 'prospect';
                $scopeId = $prospectId;
                $clientId = 0;
            }
        }

        return [
            'scope' => $scope,
            'scope_id' => $scopeId,
            'client_id' => $clientId > 0 ? $clientId : null,
            'prospect_id' => $prospectId > 0 ? $prospectId : null,
        ];
    };
    $calendarParseStaffIds = static function (string $raw): array {
        $out = [];
        foreach (preg_split('/[,\s;]+/', trim($raw)) as $chunk) {
            $id = (int) $chunk;
            if ($id > 0) {
                $out[] = $id;
            }
        }
        return array_values(array_unique($out));
    };
    $calendarNormalizeNotifyPolicy = static function (string $raw, string $eventType = 'event'): string {
        $value = strtolower(trim($raw));
        if ($value === '') {
            if (in_array($eventType, ['task', 'note'], true)) {
                return 'staff_only';
            }
            if (in_array($eventType, ['meeting', 'reunion'], true)) {
                return 'staff_and_clients';
            }
            return 'staff_and_clients';
        }
        if (!in_array($value, ['staff_only', 'clients_only', 'staff_and_clients', 'none'], true)) {
            if (in_array($eventType, ['task', 'note'], true)) {
                $value = 'staff_only';
            } else {
                $value = 'staff_and_clients';
            }
        }
        return $value;
    };
    $calendarNotifyTemplateToPolicy = static function (string $template, string $eventType = 'event'): ?string {
        $value = strtolower(trim($template));
        if ($value === '' || $value === 'custom') {
            return null;
        }
        if ($value === 'auto_by_type') {
            if (in_array($eventType, ['task', 'note'], true)) {
                return 'staff_only';
            }
            return 'staff_and_clients';
        }
        $map = [
            'internal' => 'staff_only',
            'client_facing' => 'staff_and_clients',
            'client_only' => 'clients_only',
            'silent' => 'none',
        ];
        return $map[$value] ?? null;
    };
    $calendarReadBoolSetting = static function (PDO $pdo, string $key, bool $default = false): bool {
        try {
            $stmt = $pdo->prepare('SELECT value FROM settings WHERE `key` = :key LIMIT 1');
            $stmt->execute([':key' => $key]);
            $raw = $stmt->fetchColumn();
            if ($raw === false || $raw === null) {
                return $default;
            }
            return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
        } catch (Throwable $e) {
            return $default;
        }
    };
    $calendarFindStaffOverlap = static function (PDO $pdo, array $userIds, int $startTs, int $endTs, int $ignoreEventId = 0): ?array {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn ($v) => $v > 0)));
        if (empty($userIds)) {
            return null;
        }
        $in = implode(',', array_fill(0, count($userIds), '?'));
        $sql = "
            SELECT e.id, e.title, e.start_at, e.end_at
            FROM core_calendar_events e
            LEFT JOIN core_calendar_event_participants p ON p.event_id = e.id
            WHERE e.id <> ?
              AND e.start_at < ?
              AND e.end_at > ?
              AND (e.owner_user_id IN ($in) OR p.user_id IN ($in))
            ORDER BY e.start_at ASC, e.id ASC
            LIMIT 1
        ";
        $params = array_merge(
            [$ignoreEventId, date('Y-m-d H:i:s', $endTs), date('Y-m-d H:i:s', $startTs)],
            $userIds,
            $userIds
        );
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    };
    $calendarSingleTeacherPerEvent = $calendarReadBoolSetting($pdo, 'mod_swim_single_teacher_per_event', false);
    $calendarHasEventColumn = static function (PDO $pdo, string $column): bool {
        try {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $stmt = $pdo->query('PRAGMA table_info(core_calendar_events)');
                $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
                foreach ($rows as $row) {
                    if ((string) ($row['name'] ?? '') === $column) {
                        return true;
                    }
                }
                return false;
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name');
            $stmt->execute([
                ':table_name' => 'core_calendar_events',
                ':column_name' => $column,
            ]);
            return ((int) $stmt->fetchColumn()) > 0;
        } catch (Throwable $e) {
            return false;
        }
    };
    $calendarNormalizeReminderPolicy = static function (?string $value): string {
        $policy = strtolower(trim((string) $value));
        return in_array($policy, ['inherit', 'none', 'custom'], true) ? $policy : 'inherit';
    };
    $calendarNormalizeReminderWindows = static function ($value): ?string {
        $items = is_array($value) ? $value : (preg_split('/[\s,;]+/u', strtolower(trim((string) $value))) ?: []);
        $valid = [];
        foreach ($items as $item) {
            $token = strtolower(trim((string) $item));
            if (preg_match('/^\d+[mhd]$/', $token)) {
                $valid[$token] = $token;
            }
        }
        return $valid !== [] ? implode(',', array_values($valid)) : null;
    };
    $calendarNormalizeReminderTargets = static function ($value): ?string {
        $items = is_array($value) ? $value : (preg_split('/[\s,;]+/u', strtolower(trim((string) $value))) ?: []);
        $valid = [];
        foreach ($items as $item) {
            $token = strtolower(trim((string) $item));
            if (in_array($token, ['owner', 'participants', 'client_staff'], true)) {
                $valid[$token] = $token;
            }
        }
        return $valid !== [] ? implode(',', array_values($valid)) : null;
    };
    if ($action === 'create_event' || $action === 'update_event' || $action === 'delete_event' || $action === 'send_event_invites' || $action === 'send_event_reminder') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'calendario.crear', $current_group_id)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para gestionar eventos de calendario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }
    if ($action === 'create_calendar_task') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'tareas.crear', $current_group_id)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para crear tareas desde el calendario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }
    $calendarService = new \App\Application\Service\CalendarService($pdo);
    if ($action === 'create_calendar_task') {
        $originalPost = $_POST;
        $_POST['title'] = trim((string) ($_POST['title'] ?? ''));
        $_POST['description'] = trim((string) ($_POST['description'] ?? ''));
        $_POST['status'] = trim((string) ($_POST['task_status'] ?? 'por_hacer'));
        $_POST['priority'] = trim((string) ($_POST['task_priority'] ?? 'media'));
        $_POST['start_at'] = trim((string) ($_POST['start_at'] ?? ''));
        $_POST['due_at'] = trim((string) ($_POST['end_at'] ?? ''));
        $_POST['assignee_ids'] = (string) ($_POST['staff_user_ids'] ?? '');
        $_POST['task_kind'] = 'standard';
        $_POST['guest_emails'] = '';
        $_POST['event_type'] = 'task';

        $result = require __DIR__ . '/actions/tareas/create.php';
        $_POST = $originalPost;

        if (!is_array($result) || !($result['ok'] ?? false)) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'No se pudo crear la tarea.'),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $taskId = (int) ($result['task_id'] ?? 0);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'error' => null,
            'id' => $taskId,
            'task_id' => $taskId,
            'href' => $taskId > 0 ? ('router.php?view=tareas&modo=lista&reset_view=1&task_id=' . $taskId) : 'router.php?view=tareas&modo=lista&reset_view=1',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'create_booking_block') {
        if (
            !$gestor_modulos->tienePermiso('crm_core', 'calendario.crear', $current_group_id)
            && !$gestor_modulos->tienePermiso('booking', 'booking_panel.gestionar', $current_group_id)
        ) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para bloquear citas desde el calendario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $result = $calendarService->createBookingBlock($_POST, (int) ($current_user_id ?? 0));
        if (!($result['ok'] ?? false)) {
            http_response_code((int) ($result['status'] ?? 422));
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo crear el bloqueo.')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'error' => null, 'id' => (int) (($result['data']['id'] ?? 0))], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'create_event' || $action === 'update_event') {
        if ($calendarSingleTeacherPerEvent) {
            $rawStaffIds = preg_split('/[,\s;]+/', trim((string) ($_POST['staff_user_ids'] ?? ''))) ?: [];
            $rawStaffIds = array_values(array_unique(array_filter(array_map('intval', $rawStaffIds), static fn ($v) => $v > 0)));
            if (count($rawStaffIds) > 1) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Con la política actual solo se permite 1 profesor/participante staff por evento.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
        }

        $payload = $_POST;
        if ($action === 'create_event') {
            $result = $calendarService->createEvent($payload, (int) ($current_user_id ?? 0));
        } else {
            $entityId = (int) ($_POST['entity_id'] ?? 0);
            $result = $calendarService->updateEvent($entityId, $payload, (int) ($current_user_id ?? 0));
        }

        if (!($result['ok'] ?? false)) {
            http_response_code((int) ($result['status'] ?? 422));
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'No se pudo guardar el evento.'),
            ] + (is_array($result['data'] ?? null) ? $result['data'] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'error' => null,
            'id' => (int) ($data['id'] ?? 0),
            'invite_delivery' => $data['invite_delivery'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'delete_event') {
        $entityId = (int) ($_POST['entity_id'] ?? 0);
        $result = $calendarService->deleteEvent($entityId, (int) ($current_user_id ?? 0));
        if (!($result['ok'] ?? false)) {
            http_response_code((int) ($result['status'] ?? 422));
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo eliminar el evento.')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'error' => null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'send_event_invites' || $action === 'send_event_reminder') {
        $entityId = (int) ($_POST['entity_id'] ?? 0);
        $options = [
            'targets' => $_POST['targets'] ?? [],
            'force' => (int) ($_POST['force'] ?? 0) === 1,
            'window' => trim((string) ($_POST['window'] ?? '')),
        ];
        $result = $action === 'send_event_invites'
            ? $calendarService->sendEventInvitations($entityId, $options, (int) ($current_user_id ?? 0))
            : $calendarService->sendEventReminder($entityId, $options, (int) ($current_user_id ?? 0));
        if (!($result['ok'] ?? false)) {
            http_response_code((int) ($result['status'] ?? 422));
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'No se pudo enviar el correo del evento.'),
                'data' => $result['data'] ?? null,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'error' => null,
            'data' => $result['data'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'resize_event') {
        if (
            !$gestor_modulos->tienePermiso('crm_core', 'tareas.editar', $current_group_id)
            && !$gestor_modulos->tienePermiso('booking', 'booking_panel.gestionar', $current_group_id)
        ) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para redimensionar eventos de calendario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $source = strtolower(trim((string) ($_POST['source'] ?? '')));
        $type = strtolower(trim((string) ($_POST['type'] ?? '')));
        $entityId = (int) ($_POST['entity_id'] ?? 0);
        $deltaMinutes = (int) ($_POST['delta_minutes'] ?? 0);
        $startAtRaw = trim((string) ($_POST['start_at'] ?? ''));
        $endAtRaw = trim((string) ($_POST['end_at'] ?? ''));
        if ($entityId <= 0 || $deltaMinutes === 0) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Faltan datos para redimensionar el evento.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ($deltaMinutes < -240 || $deltaMinutes > 240) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'El ajuste de duración está fuera de rango permitido.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if (($source === 'core' || $source === '') && in_array($type, ['task', 'tarea'], true)) {
            $stmt = $pdo->prepare('SELECT id, start_at, due_at FROM tasks WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $entityId]);
            $task = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$task) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No se encontró la tarea del evento.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            // Prioriza rango explícito enviado por cliente (futuro soporte booking/rango real).
            $baseStart = $startAtRaw !== '' ? strtotime($startAtRaw) : false;
            $baseEnd = $endAtRaw !== '' ? strtotime($endAtRaw) : false;
            if ($baseStart === false || $baseEnd === false) {
                $startRaw = trim((string) ($task['start_at'] ?? ''));
                $dueRaw = trim((string) ($task['due_at'] ?? ''));
                $baseStart = $startRaw !== '' ? strtotime($startRaw) : ($dueRaw !== '' ? strtotime($dueRaw) : false);
                $baseEnd = $dueRaw !== '' ? strtotime($dueRaw) : ($startRaw !== '' ? strtotime($startRaw) : false);
            }
            if ($baseStart === false || $baseEnd === false) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'La tarea no tiene fecha suficiente para ajustar duración.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            $newEnd = $baseEnd + ($deltaMinutes * 60);
            $minEnd = $baseStart + (5 * 60);
            if ($newEnd < $minEnd) {
                $newEnd = $minEnd;
            }
            $newDueAt = date('Y-m-d H:i:s', $newEnd);

            $upd = $pdo->prepare('UPDATE tasks SET due_at = :due_at, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $upd->execute([
                ':id' => $entityId,
                ':due_at' => $newDueAt,
            ]);

            header('Content-Type: application/json; charset=utf-8');
            calendar_notify_schedule_change($pdo, [
                'title' => trim((string) ($task['title'] ?? 'Tarea')),
                'action' => 'reprogramada',
                'start_at' => date('Y-m-d H:i:s', $baseStart),
                'end_at' => $newDueAt,
                'client_id' => isset($task['client_id']) ? (int) $task['client_id'] : 0,
                'prospect_id' => isset($task['prospect_id']) ? (int) $task['prospect_id'] : 0,
                'owner_user_id' => isset($task['created_by_user_id']) ? (int) $task['created_by_user_id'] : 0,
                'href' => 'router.php?view=tareas',
            ]);
            echo json_encode([
                'ok' => true,
                'error' => null,
                'start_at' => date('Y-m-d H:i:s', $baseStart),
                'due_at' => $newDueAt,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($source === 'booking' && in_array($type, ['booking', 'booking_appointment'], true)) {
            if (!$gestor_modulos->tienePermiso('booking', 'booking_panel.gestionar', $current_group_id)) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No tienes permisos para gestionar citas de booking.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            $stmt = $pdo->prepare('SELECT id, appointment_date, appointment_time, duration_minutes, client_id, guest_name, guest_email FROM mod_booking_appointments WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $entityId]);
            $apt = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$apt) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No se encontró la cita de booking.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            $baseStart = $startAtRaw !== '' ? strtotime($startAtRaw) : false;
            $baseEnd = $endAtRaw !== '' ? strtotime($endAtRaw) : false;
            if ($baseStart === false || $baseEnd === false) {
                $dbStart = trim((string) ($apt['appointment_date'] ?? '')) . ' ' . trim((string) ($apt['appointment_time'] ?? ''));
                $baseStart = strtotime($dbStart);
                $baseEnd = $baseStart !== false ? ($baseStart + (max(5, (int) ($apt['duration_minutes'] ?? 30)) * 60)) : false;
            }
            if ($baseStart === false || $baseEnd === false) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No se pudo resolver el rango de la cita.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            $currentMinutes = max(5, (int) round(($baseEnd - $baseStart) / 60));
            $newMinutes = max(5, $currentMinutes + $deltaMinutes);
            $upd = $pdo->prepare('UPDATE mod_booking_appointments SET duration_minutes = :minutes, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $upd->execute([
                ':id' => $entityId,
                ':minutes' => $newMinutes,
            ]);

            header('Content-Type: application/json; charset=utf-8');
            calendar_notify_schedule_change($pdo, [
                'title' => trim((string) ($apt['guest_name'] ?? 'Cita booking')),
                'action' => 'reprogramada',
                'start_at' => date('Y-m-d H:i:s', $baseStart),
                'end_at' => date('Y-m-d H:i:s', $baseStart + ($newMinutes * 60)),
                'client_id' => isset($apt['client_id']) ? (int) $apt['client_id'] : 0,
                'guest_email' => (string) ($apt['guest_email'] ?? ''),
                'guest_name' => (string) ($apt['guest_name'] ?? ''),
                'href' => 'router.php?view=booking_panel',
            ]);
            echo json_encode([
                'ok' => true,
                'error' => null,
                'start_at' => date('Y-m-d H:i:s', $baseStart),
                'end_at' => date('Y-m-d H:i:s', $baseStart + ($newMinutes * 60)),
                'duration_minutes' => $newMinutes,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $isCoreCalendarSource = in_array($source, ['core_calendar', 'calendar'], true)
            || ($source === 'core' && in_array($type, ['event', 'meeting', 'reunion', 'note'], true));
        if ($isCoreCalendarSource) {
            $stmt = $pdo->prepare('SELECT id, title, start_at, end_at, client_id, prospect_id, owner_user_id, notify_policy, ' . ($calendarHasEventColumn($pdo, 'visibility_scope') ? 'visibility_scope' : "'shared' AS visibility_scope") . ' FROM core_calendar_events WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $entityId]);
            $evt = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$evt) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No se encontró el evento.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            if (!$calendarService->canUserAccessEvent($entityId, (int) ($current_user_id ?? 0), 'edit')) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No tienes acceso a este evento.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $baseStart = $startAtRaw !== '' ? strtotime($startAtRaw) : strtotime((string) ($evt['start_at'] ?? ''));
            $baseEnd = $endAtRaw !== '' ? strtotime($endAtRaw) : strtotime((string) ($evt['end_at'] ?? ''));
            if ($baseStart === false || $baseEnd === false) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Rango de evento inválido.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $newEnd = max($baseStart, $baseEnd + ($deltaMinutes * 60));
            $staffIds = [];
            $ownerId = (int) ($evt['owner_user_id'] ?? 0);
            if ($ownerId > 0) {
                $staffIds[] = $ownerId;
            }
            try {
                $pStmt = $pdo->prepare('SELECT user_id FROM core_calendar_event_participants WHERE event_id = :event_id');
                $pStmt->execute([':event_id' => $entityId]);
                foreach (($pStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $pRow) {
                    $pid = (int) ($pRow['user_id'] ?? 0);
                    if ($pid > 0) {
                        $staffIds[] = $pid;
                    }
                }
            } catch (Throwable $e) {
            }
            $overlap = $calendarFindStaffOverlap($pdo, $staffIds, $baseStart, $newEnd, $entityId);
            if ($overlap) {
                $conflictStart = trim((string) ($overlap['start_at'] ?? ''));
                $conflictEnd = trim((string) ($overlap['end_at'] ?? ''));
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok' => false,
                    'error' => 'No se puede redimensionar: cruza otro evento del mismo staff.',
                    'conflict_event_id' => (int) ($overlap['id'] ?? 0),
                    'conflict_title' => (string) ($overlap['title'] ?? ''),
                    'conflict_start_at' => $conflictStart,
                    'conflict_end_at' => $conflictEnd,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $upd = $pdo->prepare('UPDATE core_calendar_events SET end_at = :end_at, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $upd->execute([
                ':id' => $entityId,
                ':end_at' => date('Y-m-d H:i:s', $newEnd),
            ]);
            header('Content-Type: application/json; charset=utf-8');
            calendar_notify_schedule_change($pdo, [
                'title' => trim((string) ($evt['title'] ?? 'Evento')),
                'action' => 'reprogramado',
                'start_at' => date('Y-m-d H:i:s', $baseStart),
                'end_at' => date('Y-m-d H:i:s', $newEnd),
                'event_id' => $entityId,
                'client_id' => (int) ($evt['client_id'] ?? 0),
                'prospect_id' => (int) ($evt['prospect_id'] ?? 0),
                'owner_user_id' => (int) ($evt['owner_user_id'] ?? 0),
                'href' => 'router.php?view=calendario',
                'notify_policy' => (string) ($evt['notify_policy'] ?? 'staff_and_clients'),
                'visibility_scope' => (string) ($evt['visibility_scope'] ?? 'shared'),
            ]);
            echo json_encode([
                'ok' => true,
                'error' => null,
                'start_at' => date('Y-m-d H:i:s', $baseStart),
                'end_at' => date('Y-m-d H:i:s', $newEnd),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Este tipo de evento aún no soporta redimensión.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'move_event') {
        if (
            !$gestor_modulos->tienePermiso('crm_core', 'tareas.editar', $current_group_id)
            && !$gestor_modulos->tienePermiso('booking', 'booking_panel.gestionar', $current_group_id)
        ) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para mover eventos de calendario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $source = strtolower(trim((string) ($_POST['source'] ?? '')));
        $type = strtolower(trim((string) ($_POST['type'] ?? '')));
        $entityId = (int) ($_POST['entity_id'] ?? 0);
        $startAt = trim((string) ($_POST['start_at'] ?? ''));
        if ($entityId <= 0 || $startAt === '') {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Faltan datos para mover el evento.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        // Fase inicial de escritura unificada: tareas core.
        if (($source === 'core' || $source === '') && in_array($type, ['task', 'tarea'], true)) {
            require_once __DIR__ . '/actions/tareas/_task_utils.php';
            $targetStartAt = tareas_parse_datetime($startAt);
            if ($targetStartAt === null) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Fecha/hora de destino no válida para la tarea.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            $stmtTaskBefore = $pdo->prepare('SELECT id, title, start_at, due_at, client_id, prospect_id, created_by_user_id FROM tasks WHERE id = :id LIMIT 1');
            $stmtTaskBefore->execute([':id' => $entityId]);
            $taskBefore = $stmtTaskBefore->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$taskBefore) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No se encontró la tarea indicada.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            $currentStartTs = strtotime((string) ($taskBefore['start_at'] ?? ''));
            $currentDueTs = strtotime((string) ($taskBefore['due_at'] ?? ''));
            $targetStartTs = strtotime($targetStartAt);

            if ($currentStartTs !== false && $currentDueTs !== false && $targetStartTs !== false) {
                $durationSeconds = max(0, $currentDueTs - $currentStartTs);
                $targetDueAt = date('Y-m-d H:i:s', $targetStartTs + $durationSeconds);
                $updTask = $pdo->prepare("
                    UPDATE tasks
                    SET start_at = :start_at,
                        due_at = :due_at,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ");
                $updTask->execute([
                    ':id' => $entityId,
                    ':start_at' => $targetStartAt,
                    ':due_at' => $targetDueAt,
                ]);
                $calendar_action_result = ['ok' => true, 'error' => null];
            } else {
                $_POST['id'] = $entityId;
                $_POST['due_at'] = $targetStartAt;
                $calendar_action_result = require __DIR__ . '/actions/tareas/update_due_date.php';
            }

            header('Content-Type: application/json; charset=utf-8');
            if ((bool) ($calendar_action_result['ok'] ?? false)) {
                $stmtTask = $pdo->prepare('SELECT id, title, start_at, due_at, client_id, prospect_id, created_by_user_id FROM tasks WHERE id = :id LIMIT 1');
                $stmtTask->execute([':id' => $entityId]);
                $task = $stmtTask->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($task) {
                    calendar_notify_schedule_change($pdo, [
                        'title' => trim((string) ($task['title'] ?? 'Tarea')),
                        'action' => 'reprogramada',
                        'start_at' => trim((string) ($task['start_at'] ?? $task['due_at'] ?? '')),
                        'end_at' => trim((string) ($task['due_at'] ?? '')),
                        'client_id' => isset($task['client_id']) ? (int) $task['client_id'] : 0,
                        'prospect_id' => isset($task['prospect_id']) ? (int) $task['prospect_id'] : 0,
                        'owner_user_id' => isset($task['created_by_user_id']) ? (int) $task['created_by_user_id'] : 0,
                        'href' => 'router.php?view=tareas',
                    ]);
                }
            }
            echo json_encode($calendar_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($source === 'booking' && in_array($type, ['booking', 'booking_appointment'], true)) {
            if (!$gestor_modulos->tienePermiso('booking', 'booking_panel.gestionar', $current_group_id)) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No tienes permisos para gestionar citas de booking.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $startTs = strtotime($startAt);
            if ($startTs === false) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Fecha/hora de destino no válida.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $upd = $pdo->prepare('
                UPDATE mod_booking_appointments
                SET appointment_date = :apt_date,
                    appointment_time = :apt_time,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $upd->execute([
                ':id' => $entityId,
                ':apt_date' => date('Y-m-d', $startTs),
                ':apt_time' => date('H:i:s', $startTs),
            ]);
            if ((int) $upd->rowCount() === 0) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No se encontró la cita de booking.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            header('Content-Type: application/json; charset=utf-8');
            $stmtApt = $pdo->prepare('SELECT client_id, guest_name, guest_email FROM mod_booking_appointments WHERE id = :id LIMIT 1');
            $stmtApt->execute([':id' => $entityId]);
            $apt = $stmtApt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($apt) {
                calendar_notify_schedule_change($pdo, [
                    'title' => trim((string) ($apt['guest_name'] ?? 'Cita booking')),
                    'action' => 'reprogramada',
                    'start_at' => date('Y-m-d H:i:s', $startTs),
                    'client_id' => isset($apt['client_id']) ? (int) $apt['client_id'] : 0,
                    'guest_email' => (string) ($apt['guest_email'] ?? ''),
                    'guest_name' => (string) ($apt['guest_name'] ?? ''),
                    'href' => 'router.php?view=booking_panel',
                ]);
            }
            echo json_encode([
                'ok' => true,
                'error' => null,
                'start_at' => date('Y-m-d H:i:s', $startTs),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ($source === 'core_calendar') {
            $startTs = strtotime($startAt);
            if ($startTs === false) {
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Fecha/hora de destino no válida.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $stmt = $pdo->prepare('SELECT id, start_at, end_at, owner_user_id FROM core_calendar_events WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $entityId]);
            $evt = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$evt) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No se encontró el evento.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            if (!$calendarService->canUserAccessEvent($entityId, (int) ($current_user_id ?? 0), 'edit')) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'No tienes acceso a este evento.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $oldStart = strtotime((string) ($evt['start_at'] ?? ''));
            $oldEnd = strtotime((string) ($evt['end_at'] ?? ''));
            $duration = ($oldStart !== false && $oldEnd !== false && $oldEnd >= $oldStart) ? ($oldEnd - $oldStart) : 3600;
            $newEnd = $startTs + max(0, $duration);
            $staffIds = [];
            $ownerId = (int) ($evt['owner_user_id'] ?? 0);
            if ($ownerId > 0) {
                $staffIds[] = $ownerId;
            }
            try {
                $pStmt = $pdo->prepare('SELECT user_id FROM core_calendar_event_participants WHERE event_id = :event_id');
                $pStmt->execute([':event_id' => $entityId]);
                foreach (($pStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $pRow) {
                    $pid = (int) ($pRow['user_id'] ?? 0);
                    if ($pid > 0) {
                        $staffIds[] = $pid;
                    }
                }
            } catch (Throwable $e) {
            }
            $overlap = $calendarFindStaffOverlap($pdo, $staffIds, $startTs, $newEnd, $entityId);
            if ($overlap) {
                $conflictStart = trim((string) ($overlap['start_at'] ?? ''));
                $conflictEnd = trim((string) ($overlap['end_at'] ?? ''));
                http_response_code(422);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok' => false,
                    'error' => 'No se puede mover: cruza otro evento del mismo staff.',
                    'conflict_event_id' => (int) ($overlap['id'] ?? 0),
                    'conflict_title' => (string) ($overlap['title'] ?? ''),
                    'conflict_start_at' => $conflictStart,
                    'conflict_end_at' => $conflictEnd,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $upd = $pdo->prepare('
                UPDATE core_calendar_events
                SET start_at = :start_at,
                    end_at = :end_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $upd->execute([
                ':id' => $entityId,
                ':start_at' => date('Y-m-d H:i:s', $startTs),
                ':end_at' => date('Y-m-d H:i:s', $newEnd),
            ]);
            header('Content-Type: application/json; charset=utf-8');
            $stmtEvt = $pdo->prepare('SELECT title, start_at, end_at, client_id, prospect_id, owner_user_id, notify_policy, ' . ($calendarHasEventColumn($pdo, 'visibility_scope') ? 'visibility_scope' : "'shared' AS visibility_scope") . ' FROM core_calendar_events WHERE id = :id LIMIT 1');
            $stmtEvt->execute([':id' => $entityId]);
            $evt = $stmtEvt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($evt) {
                calendar_notify_schedule_change($pdo, [
                    'title' => trim((string) ($evt['title'] ?? 'Evento')),
                    'action' => 'reprogramado',
                    'start_at' => date('Y-m-d H:i:s', $startTs),
                    'end_at' => date('Y-m-d H:i:s', $newEnd),
                    'event_id' => $entityId,
                    'client_id' => isset($evt['client_id']) ? (int) $evt['client_id'] : 0,
                    'prospect_id' => isset($evt['prospect_id']) ? (int) $evt['prospect_id'] : 0,
                    'owner_user_id' => isset($evt['owner_user_id']) ? (int) $evt['owner_user_id'] : 0,
                    'href' => 'router.php?view=calendario',
                    'notify_policy' => (string) ($evt['notify_policy'] ?? 'staff_and_clients'),
                    'visibility_scope' => (string) ($evt['visibility_scope'] ?? 'shared'),
                ]);
            }
            echo json_encode([
                'ok' => true,
                'error' => null,
                'start_at' => date('Y-m-d H:i:s', $startTs),
                'end_at' => date('Y-m-d H:i:s', $newEnd),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Este tipo de evento aún no soporta movimiento.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'create_task') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'calendario.crear', $current_group_id)) {
            $calendar_action_result = ['ok' => false, 'error' => 'No tienes permisos para crear tareas desde calendario.'];
            include $calendarViewPath;
            exit;
        }
        $calendar_action_result = require __DIR__ . '/actions/tareas/create.php';
        include $calendarViewPath;
        exit;
    }
    if ($action === 'toggle_task_status') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'tareas.editar', $current_group_id)) {
            $calendar_action_result = ['ok' => false, 'error' => 'No tienes permisos para editar tareas desde calendario.'];
            include $calendarViewPath;
            exit;
        }
        $calendar_action_result = require __DIR__ . '/actions/tareas/toggle_status.php';
        include $calendarViewPath;
        exit;
    }
    if ($action === 'update_task_due_date') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'tareas.editar', $current_group_id)) {
            $calendar_action_result = ['ok' => false, 'error' => 'No tienes permisos para editar tareas desde calendario.'];
            include $calendarViewPath;
            exit;
        }
        $calendar_action_result = require __DIR__ . '/actions/tareas/update_due_date.php';
        include $calendarViewPath;
        exit;
    }
    if ($action === 'update_prospect') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.editar', $current_group_id)) {
            $calendar_action_result = ['ok' => false, 'error' => 'No tienes permisos para editar leads desde calendario.'];
            include $calendarViewPath;
            exit;
        }
        $prospect_action_result = require __DIR__ . '/actions/prospectos/update.php';
        $calendar_action_result = [
            'ok' => (bool) ($prospect_action_result['ok'] ?? false),
            'error' => $prospect_action_result['error'] ?? null,
        ];
        include $calendarViewPath;
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_campos' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    // `section_save`, `section_delete` y `reorder` entran por la MISMA puerta que
    // `save` y `delete`: una seccion es estructura de la misma superficie y
    // reordenar ESCRIBE `sort_order` en varias filas de ella, asi que las
    // protege el mismo permiso de zona y el mismo permiso de superficie. Sin
    // esto tendriamos dos criterios de acceso para dos mitades del mismo dato.
    if (in_array($action, ['save', 'delete', 'reorder', 'section_save', 'section_delete'], true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_campos.gestionar', $current_group_id)) {
            $custom_fields_action_result = ['ok' => false, 'error' => 'No tienes permisos para gestionar campos personalizados.'];
            include __DIR__ . '/views/configuracion_campos.php';
            exit;
        }

        /*
         * EL PERMISO DE LA SUPERFICIE, ADEMAS DEL DE LA ZONA.
         *
         * Entrar en la zona y poder escribir en una superficie concreta son dos
         * cosas distintas: quien gestiona los campos de Clientes no gestiona por
         * eso los de un modulo de nomina. Clientes y Prospectos declaran
         * `crm_core/configuracion_campos.gestionar`, el mismo permiso de la
         * linea de arriba, asi que para ellos NADA cambia.
         *
         * Y ademas cierra la puerta de atras del registro: un `entity_type` que
         * no este declarado no se puede crear desde un POST fabricado a mano,
         * que es lo unico que quedaba del descubrimiento.
         */
        require_once __DIR__ . '/src/CustomFields/CustomFieldSurfaceRegistry.php';
        $customFieldsRequestedEntityType = (string) ($_POST['entity_type'] ?? $_GET['entity_type'] ?? '');
        $customFieldsModuleSurfacesForGate = $gestor_modulos->obtenerSuperficiesCamposPersonalizados($current_group_id);
        $customFieldsSurfaceForGate = \App\CustomFields\CustomFieldSurfaceRegistry::surface(
            $pdo,
            $customFieldsRequestedEntityType,
            $customFieldsModuleSurfacesForGate
        );
        if ($customFieldsSurfaceForGate === null) {
            $custom_fields_action_result = ['ok' => false, 'error' => 'Esa superficie no está declarada en el registro de campos.'];
            include __DIR__ . '/views/configuracion_campos.php';
            exit;
        }
        if (($customFieldsSurfaceForGate['storage'] ?? '') !== \App\CustomFields\CustomFieldSurfaceRegistry::STORAGE_CUSTOM_FIELDS) {
            $custom_fields_action_result = ['ok' => false, 'error' => 'Los campos de esa superficie no viven en el almacén de campos de entidad.'];
            include __DIR__ . '/views/configuracion_campos.php';
            exit;
        }
        if (!\App\CustomFields\CustomFieldSurfaceRegistry::canManage(
            $customFieldsSurfaceForGate,
            static fn (string $moduleSlug, string $permissionKey): bool
                => $gestor_modulos->tienePermiso($moduleSlug, $permissionKey, $current_group_id)
        )) {
            $custom_fields_action_result = ['ok' => false, 'error' => 'No tienes permisos para gestionar los campos de esta superficie.'];
            include __DIR__ . '/views/configuracion_campos.php';
            exit;
        }

        $custom_fields_action_result = require __DIR__ . '/actions/configuracion_campos/save.php';
        include __DIR__ . '/views/configuracion_campos.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'calendario' && isset($_GET['action'])) {
    $action = (string) $_GET['action'];
    if ($action === 'events') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'calendario.ver', $current_group_id)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para ver calendario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        require_once __DIR__ . '/src/Calendar/calendar_events.php';

        $startRaw = trim((string) ($_GET['start'] ?? ''));
        $endRaw = trim((string) ($_GET['end'] ?? ''));
        $startAt = calendar_parse_date($startRaw);
        $endAt = calendar_parse_date($endRaw);
        if (!$startAt || !$endAt || $endAt <= $startAt) {
            $monthRaw = trim((string) ($_GET['month'] ?? date('Y-m')));
            if (!preg_match('/^\d{4}-\d{2}$/', $monthRaw)) {
                $monthRaw = date('Y-m');
            }
            $startAt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $monthRaw . '-01 00:00:00') ?: new DateTimeImmutable(date('Y-m-01 00:00:00'));
            $endAt = $startAt->modify('first day of next month');
        }

        $scope = strtolower(trim((string) ($_GET['scope'] ?? 'global')));
        $scopeId = (int) ($_GET['scope_id'] ?? 0);
        $sourcesRaw = trim((string) ($_GET['sources'] ?? ''));
        $sources = [];
        if ($sourcesRaw !== '') {
            foreach (explode(',', $sourcesRaw) as $sourceRaw) {
                $src = strtolower(trim((string) $sourceRaw));
                if ($src !== '') {
                    $sources[] = $src;
                }
            }
        }
        $sources = array_values(array_unique($sources));
        $includeActivity = in_array(strtolower(trim((string) ($_GET['activity'] ?? ''))), ['1', 'true', 'yes'], true);

        $events = calendar_fetch_events_canonical(
            $pdo,
            $gestor_modulos,
            $startAt,
            $endAt,
            $current_group_id,
            [
                'scope' => $scope,
                'scope_id' => $scopeId,
                'sources' => $sources,
                'viewer_user_id' => (int) ($current_user_id ?? 0),
                'include_activity' => $includeActivity,
            ]
        );

        $payload = array_map(static function (array $event): array {
            $start = $event['start_at'] ?? null;
            $end = $event['end_at'] ?? null;
            return [
                'id' => (string) ($event['id'] ?? ''),
                'source' => (string) ($event['source'] ?? 'core'),
                'type' => (string) ($event['type'] ?? 'event'),
                'entity_type' => (string) ($event['entity_type'] ?? 'event'),
                'entity_id' => (int) ($event['entity_id'] ?? 0),
                'title' => (string) ($event['title'] ?? 'Evento'),
                'start_at' => $start instanceof DateTimeImmutable ? $start->format(DATE_ATOM) : null,
                'end_at' => $end instanceof DateTimeImmutable ? $end->format(DATE_ATOM) : null,
                'all_day' => (bool) ($event['all_day'] ?? false),
                'timezone' => (string) ($event['timezone'] ?? date_default_timezone_get()),
                'status' => (string) ($event['status'] ?? ''),
                'color' => (string) ($event['color'] ?? 'slate'),
                'icon' => (string) ($event['icon'] ?? 'circle'),
                'href' => (string) ($event['href'] ?? ''),
                'context' => (string) ($event['context'] ?? 'global'),
                'context_id' => (int) ($event['context_id'] ?? 0),
                'client_id' => (int) ($event['client_id'] ?? 0),
                'prospect_id' => (int) ($event['prospect_id'] ?? 0),
                'owner_user_id' => (int) ($event['owner_user_id'] ?? 0),
                'is_draggable' => (bool) ($event['is_draggable'] ?? false),
                'is_resizable' => (bool) ($event['is_resizable'] ?? false),
                'permissions' => is_array($event['permissions'] ?? null) ? $event['permissions'] : [],
                'meta' => is_array($event['meta'] ?? null) ? $event['meta'] : [],
            ];
        }, $events);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'range' => [
                'start' => $startAt->format(DATE_ATOM),
                'end' => $endAt->format(DATE_ATOM),
            ],
            'scope' => [
                'scope' => $scope,
                'scope_id' => $scopeId,
                'sources' => $sources,
            ],
            'events' => $payload,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($action === 'preview_task') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'tareas.ver', $current_group_id)) {
            http_response_code(403);
            echo "<div class='p-4 text-red-600 text-sm'>No tienes permisos para ver tareas.</div>";
            exit;
        }
        $taskId = (int) ($_GET['id'] ?? 0);
        if ($taskId <= 0) {
            echo "<div class='p-4 text-secondary text-sm'>Tarea inválida.</div>";
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT t.*, p.name AS prospect_name, c.name AS client_name, u.name AS creator_name
            FROM tasks t
            LEFT JOIN prospects p ON p.id = t.prospect_id
            LEFT JOIN clients c ON c.id = t.client_id
            LEFT JOIN users u ON u.id = t.created_by_user_id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $taskId]);
        $taskPreview = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$taskPreview) {
            echo "<div class='p-4 text-secondary text-sm'>No se encontró la tarea.</div>";
            exit;
        }
        include __DIR__ . '/views/partials/calendar_task_preview.php';
        exit;
    }
    if ($action === 'preview_note') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'notas.ver', $current_group_id)) {
            http_response_code(403);
            echo "<div class='p-4 text-red-600 text-sm'>No tienes permisos para ver notas.</div>";
            exit;
        }
        $noteId = (int) ($_GET['id'] ?? 0);
        if ($noteId <= 0) {
            echo "<div class='p-4 text-secondary text-sm'>Nota inválida.</div>";
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT n.*, u.name AS creator_name
            FROM core_notes n
            LEFT JOIN users u ON u.id = n.created_by_user_id
            WHERE n.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $noteId]);
        $notePreview = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$notePreview) {
            echo "<div class='p-4 text-secondary text-sm'>No se encontró la nota.</div>";
            exit;
        }
        include __DIR__ . '/views/partials/calendar_note_preview.php';
        exit;
    }
    if ($action === 'preview_prospect') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.ver', $current_group_id)) {
            http_response_code(403);
            echo "<div class='p-4 text-red-600 text-sm'>No tienes permisos para ver leads.</div>";
            exit;
        }
        $prospectId = (int) ($_GET['id'] ?? 0);
        if ($prospectId <= 0) {
            echo "<div class='p-4 text-secondary text-sm'>Lead inválido.</div>";
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT id, name, email, phone, source, status, notes, prospect_type, created_at
            FROM prospects
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $prospectId]);
        $prospectPreview = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$prospectPreview) {
            echo "<div class='p-4 text-secondary text-sm'>No se encontró el lead.</div>";
            exit;
        }
        include __DIR__ . '/views/partials/calendar_prospect_preview.php';
        exit;
    }
    if ($action === 'preview_client') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.ver', $current_group_id)) {
            http_response_code(403);
            echo "<div class='p-4 text-red-600 text-sm'>No tienes permisos para ver clientes.</div>";
            exit;
        }
        $clientId = (int) ($_GET['id'] ?? 0);
        if ($clientId <= 0) {
            echo "<div class='p-4 text-secondary text-sm'>Cliente inválido.</div>";
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT *
            FROM clients
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $clientId]);
        $clientPreview = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$clientPreview) {
            echo "<div class='p-4 text-secondary text-sm'>No se encontró el cliente.</div>";
            exit;
        }
        include __DIR__ . '/views/partials/calendar_client_preview.php';
        exit;
    }
    if ($action === 'preview_ticket') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'tickets.ver', $current_group_id)) {
            http_response_code(403);
            echo "<div class='p-4 text-red-600 text-sm'>No tienes permisos para ver tickets.</div>";
            exit;
        }
        $ticketId = (int) ($_GET['id'] ?? 0);
        if ($ticketId <= 0) {
            echo "<div class='p-4 text-secondary text-sm'>Ticket inválido.</div>";
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT t.*, c.name AS client_name
            FROM mod_tickets t
            LEFT JOIN clients c ON c.id = t.client_id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $ticketId]);
        $ticketPreview = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$ticketPreview) {
            echo "<div class='p-4 text-secondary text-sm'>No se encontró el ticket.</div>";
            exit;
        }
        $ticketPreviewMessages = [];
        try {
            $stmtMsgs = $pdo->prepare("
                SELECT m.*, u.name AS staff_name
                FROM mod_ticket_messages m
                LEFT JOIN users u ON u.id = m.user_id
                WHERE m.ticket_id = :ticket_id
                ORDER BY m.created_at ASC
                LIMIT 6
            ");
            $stmtMsgs->execute([':ticket_id' => $ticketId]);
            $ticketPreviewMessages = $stmtMsgs->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $ticketPreviewMessages = [];
        }
        include __DIR__ . '/views/partials/calendar_ticket_preview.php';
        exit;
    }
    if ($action === 'preview_docuinmo_item') {
        $itemId = (int) ($_GET['id'] ?? 0);
        if ($itemId <= 0) {
            echo "<div class='p-4 text-secondary text-sm'>Documento inválido.</div>";
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT
                i.id,
                i.phase,
                i.item_key,
                i.item_label,
                i.obligatorio,
                i.orden,
                i.estado_item,
                i.vencimiento_at,
                i.observaciones,
                e.id AS expediente_id,
                e.code AS expediente_code,
                e.titulo AS expediente_titulo,
                e.operacion_tipo,
                e.estado AS expediente_estado,
                e.current_phase,
                e.property_address,
                c.name AS client_name
            FROM mod_docuinmo_expediente_items i
            INNER JOIN mod_docuinmo_expedientes e ON e.id = i.expediente_id
            LEFT JOIN clients c ON c.id = e.client_id
            WHERE i.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $itemId]);
        $docuinmoCalendarPreview = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$docuinmoCalendarPreview) {
            echo "<div class='p-4 text-secondary text-sm'>No se encontró el vencimiento documental.</div>";
            exit;
        }
        include __DIR__ . '/views/partials/calendar_docuinmo_preview.php';
        exit;
    }
    if ($action === 'preview_clientes_peludos_event') {
        $eventId = (int) ($_GET['id'] ?? 0);
        if ($eventId <= 0) {
            echo "<div class='p-4 text-secondary text-sm'>Evento inválido.</div>";
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT
                a.id,
                a.pet_id,
                a.event_title,
                a.event_start,
                a.event_end,
                a.event_status,
                a.notes,
                p.pet_name,
                p.breed,
                p.age_years,
                p.status AS pet_status,
                p.owner_name,
                p.owner_phone,
                p.last_service,
                c.id AS client_id,
                c.name AS client_name
            FROM mod_clientes_peludos_agenda a
            INNER JOIN mod_clientes_peludos_pets p ON p.id = a.pet_id
            LEFT JOIN clients c ON c.id = p.client_id
            WHERE a.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $eventId]);
        $petCalendarPreview = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$petCalendarPreview) {
            echo "<div class='p-4 text-secondary text-sm'>No se encontró el evento de mascota.</div>";
            exit;
        }
        include __DIR__ . '/views/partials/calendar_pet_event_preview.php';
        exit;
    }
    if ($action === 'preview_event') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'calendario.ver', $current_group_id)) {
            http_response_code(403);
            echo "<div class='p-4 text-red-600 text-sm'>No tienes permisos para ver eventos.</div>";
            exit;
        }
        $eventId = (int) ($_GET['id'] ?? 0);
        if ($eventId <= 0) {
            echo "<div class='p-4 text-secondary text-sm'>Evento inválido.</div>";
            exit;
        }
        require_once __DIR__ . '/src/Application/Service/CalendarService.php';
        $calendarService = new \App\Application\Service\CalendarService($pdo);
        $detail = $calendarService->fetchEventDetail($eventId, (int) ($current_user_id ?? 0));
        $calendarEventPreview = is_array($detail['data'] ?? null) ? $detail['data'] : null;
        if ($calendarEventPreview) {
            $stmt = $pdo->prepare("
                SELECT c.name AS client_name, p.name AS prospect_name, u.name AS owner_name
                FROM core_calendar_events e
                LEFT JOIN clients c ON c.id = e.client_id
                LEFT JOIN prospects p ON p.id = e.prospect_id
                LEFT JOIN users u ON u.id = e.owner_user_id
                WHERE e.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $eventId]);
            $names = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            if ($names !== []) {
                $calendarEventPreview = array_merge($calendarEventPreview, $names);
            }
        }
        if (!$calendarEventPreview) {
            echo "<div class='p-4 text-secondary text-sm'>No se encontró el evento.</div>";
            exit;
        }
        include __DIR__ . '/views/partials/calendar_event_preview.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'clientes' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'activity_quick') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.ver', $current_group_id)) {
            http_response_code(403);
            echo "<div class='p-4 text-red-700 label-mono text-[10px]'>No tienes permisos para ver actividad rápida.</div>";
            exit;
        }
        $client_activity_quick_result = require __DIR__ . '/actions/clients/activity_quick.php';
        include __DIR__ . '/views/partials/client_activity_quick.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'prospectos' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'activity_quick') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.ver', $current_group_id)) {
            http_response_code(403);
            echo "<div class='p-4 text-red-700 label-mono text-[10px]'>No tienes permisos para ver actividad rápida.</div>";
            exit;
        }
        $prospect_activity_quick_result = require __DIR__ . '/actions/prospectos/activity_quick.php';
        include __DIR__ . '/views/partials/prospect_activity_quick.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && in_array($view, ['tickets', 'tickets_view'], true) && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'prospectos_etiquetas' && isset($_GET['action'])) {
    $action = $_GET['action'];
    $allowed_actions = ['create', 'update', 'delete'];
    $permission_map = [
        'create' => 'prospectos_etiquetas.crear',
        'update' => 'prospectos_etiquetas.editar',
        'delete' => 'prospectos_etiquetas.eliminar',
    ];
    $postedId = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    if ($action === 'create' && $postedId > 0) {
        $action = 'update';
    }

    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permission_map[$action], $current_group_id)) {
            $prospect_label_action_result = ['ok' => false, 'error' => 'No tienes permisos para administrar etiquetas de prospectos.'];
            include __DIR__ . '/views/prospectos_etiquetas.php';
            exit;
        }
        $prospect_label_action_result = require __DIR__ . "/actions/prospectos_etiquetas/{$action}.php";
        include __DIR__ . '/views/prospectos_etiquetas.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'onboarding' && (string) ($_GET['action'] ?? '') === 'save_state') {
    header('Content-Type: application/json; charset=utf-8');
    $onboardingResult = require __DIR__ . '/actions/onboarding/save_state.php';
    http_response_code(($onboardingResult['ok'] ?? false) ? 200 : 422);
    echo json_encode($onboardingResult, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_seguridad' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if (in_array($action, ['close_session', 'run_migrations', 'clear_runtime_cache', 'first_setup_wizard', 'save_policy'], true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_seguridad.ver', $current_group_id)) {
            http_response_code(403);
            $security_action_result = ['ok' => false, 'error' => 'No tienes permisos para administrar seguridad.'];
            if ($action === 'first_setup_wizard' || ((int) ($_GET['ajax'] ?? 0) === 1)) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode($security_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                include __DIR__ . '/views/configuracion_seguridad.php';
            }
            exit;
        }

        $groupName = strtolower(trim((string) ($current_user['group_name'] ?? '')));
        $isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);
        if (!$isAdminGroup) {
            http_response_code(403);
            $security_action_result = ['ok' => false, 'error' => 'Solo administradores pueden ejecutar esta acción.'];
            if ($action === 'first_setup_wizard' || ((int) ($_GET['ajax'] ?? 0) === 1)) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode($security_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                include __DIR__ . '/views/configuracion_seguridad.php';
            }
            exit;
        }

        if ($action === 'close_session') {
            $security_action_result = require __DIR__ . '/actions/configuracion_seguridad/close_session.php';
        } elseif ($action === 'first_setup_wizard') {
            $security_action_result = require __DIR__ . '/actions/configuracion_seguridad/first_setup_wizard.php';
        } elseif ($action === 'save_policy') {
            $security_action_result = require __DIR__ . '/actions/configuracion_seguridad/save_policy.php';
        } elseif ($action === 'clear_runtime_cache') {
            $security_action_result = require __DIR__ . '/actions/configuracion_seguridad/clear_runtime_cache.php';
        } else {
            $security_action_result = require __DIR__ . '/actions/configuracion_seguridad/run_migrations.php';
        }
        if ($action === 'first_setup_wizard' || ((int) ($_GET['ajax'] ?? 0) === 1)) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode($security_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            include __DIR__ . '/views/configuracion_seguridad.php';
        }
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_papelera' && isset($_GET['action'])) {
    if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_papelera.ver', $current_group_id)) {
        http_response_code(403);
        $trash_action_result = ['ok' => false, 'error' => 'No tienes permisos para ver la papelera.'];
        include __DIR__ . '/views/configuracion_papelera.php';
        exit;
    }

    $action = strtolower(trim((string) ($_GET['action'] ?? '')));
    $allowed = ['restore', 'purge', 'purge_all', 'purge_range'];
    if (!in_array($action, $allowed, true)) {
        http_response_code(404);
        $trash_action_result = ['ok' => false, 'error' => 'Acción de papelera no válida.'];
        include __DIR__ . '/views/configuracion_papelera.php';
        exit;
    }
    if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_papelera.gestionar', $current_group_id)) {
        http_response_code(403);
        $trash_action_result = ['ok' => false, 'error' => 'No tienes permisos para gestionar la papelera.'];
        include __DIR__ . '/views/configuracion_papelera.php';
        exit;
    }

    $trash_action_result = require __DIR__ . "/actions/papelera/{$action}.php";
    include __DIR__ . '/views/configuracion_papelera.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($view, ['modulos', 'configuracion_modulos', 'configuracion_sidebar', 'configuracion_seguridad'], true) && isset($_GET['action'])) {
    $action = $_GET['action'];
    $allowed_actions = ['toggle', 'toggle_access', 'toggle_permission', 'reset_permission', 'apply_permission_bundle', 'reset_permission_bundle', 'apply_permission_template', 'install', 'install_zip', 'save_sidebar_menu', 'reset_sidebar_menu', 'migrate_installed', 'uninstall'];
    $permission_map = [
        'toggle' => 'modulos.activar',
        'toggle_access' => 'modulos.permisos',
        'toggle_permission' => 'modulos.permisos',
        'reset_permission' => 'modulos.permisos',
        'apply_permission_bundle' => 'modulos.permisos',
        'reset_permission_bundle' => 'modulos.permisos',
        'apply_permission_template' => 'modulos.permisos',
        'install' => 'modulos.activar',
        'install_zip' => 'modulos.activar',
        'save_sidebar_menu' => 'configuracion_sidebar.ver',
        'reset_sidebar_menu' => 'configuracion_sidebar.ver',
        'migrate_installed' => 'modulos.activar',
        'uninstall' => 'modulos.activar',
    ];

    if (in_array($action, $allowed_actions, true)) {
        $mustRenderModulesView = ($view === 'modulos');
        $hxTarget = trim((string) ($_SERVER['HTTP_HX_TARGET'] ?? ''));
        $renderConfigShellForModules = ($view === 'configuracion_modulos' && ($hxTarget === '' || $hxTarget === '#main-content' || $hxTarget === 'main-content'));
        $requiredPermission = $permission_map[$action] ?? null;
        $hasPermission = false;
        if (is_array($requiredPermission)) {
            foreach ($requiredPermission as $candidatePermission) {
                if ($gestor_modulos->tienePermiso('crm_core', (string) $candidatePermission, $current_group_id)) {
                    $hasPermission = true;
                    break;
                }
            }
        } else {
            $hasPermission = $gestor_modulos->tienePermiso('crm_core', (string) $requiredPermission, $current_group_id);
        }
        if (!$hasPermission) {
            $module_action_result = ['ok' => false, 'error' => 'No tienes permisos para administrar módulos.'];
            if ($renderConfigShellForModules) {
                $_GET['section'] = 'configuracion_modulos';
                include __DIR__ . '/views/configuracion.php';
            } else {
                $module_view_file = $mustRenderModulesView
                    ? '/views/modulos.php'
                    : ($view === 'configuracion_seguridad'
                    ? '/views/configuracion_seguridad.php'
                    : ($view === 'configuracion_modulos'
                        ? '/views/configuracion_modulos.php'
                        : ($view === 'configuracion_sidebar' ? '/views/configuracion_sidebar.php' : '/views/modulos.php')));
                include __DIR__ . $module_view_file;
            }
            exit;
        }
        try {
            if ($action === 'reset_permission') {
                $module_action_result = $gestor_modulos->restablecerPermisoGrupo(
                    (int) ($_POST['group_id'] ?? 0),
                    (string) ($_POST['slug'] ?? ''),
                    (string) ($_POST['permission_key'] ?? '')
                );
            } elseif ($action === 'reset_permission_bundle') {
                $module_action_result = $gestor_modulos->restablecerPermisosGrupoPorDominio(
                    (int) ($_POST['group_id'] ?? 0),
                    (string) ($_POST['slug'] ?? ''),
                    (string) ($_POST['permission_domain'] ?? '')
                );
            } else {
                $module_action_result = require __DIR__ . "/actions/modulos/{$action}.php";
            }
        } catch (Throwable $e) {
            // El mensaje interno va AL LOG y solo al log. Concatenarlo en
            // `error` lo llevaba hasta el HTML del usuario: `$module_action_result`
            // termina pintado por la vista de módulos y por el toast, así que un
            // SQLSTATE, una ruta del servidor o un fragmento de consulta salían
            // en pantalla. La pantalla recibe un texto estable; quien depura
            // tiene el detalle en el log, ya etiquetado con la acción.
            error_log(sprintf('[router.modulos.%s] %s', (string) $action, $e->getMessage()));
            $module_action_result = [
                'ok' => false,
                'error' => 'Error interno ejecutando la acción de módulos. Revisa el registro del servidor.',
            ];
        }
        $isPermissionEditorRequest = in_array($action, ['toggle_permission', 'reset_permission', 'apply_permission_bundle', 'reset_permission_bundle'], true)
            && strtolower(trim((string) ($_POST['permission_editor'] ?? ''))) === '1'
            && (int) ($_POST['group_id'] ?? 0) > 0
            && (trim((string) ($_POST['permission_key'] ?? '')) !== '' || trim((string) ($_POST['permission_domain'] ?? '')) !== '');
        if ($isPermissionEditorRequest) {
            if (empty($module_action_result['ok'])) {
                http_response_code(422);
            }
            header('HX-Retarget: #group-permission-modal-container');
            header('HX-Reswap: innerHTML');
            if (!empty($module_action_result['ok']) && in_array($action, ['apply_permission_bundle', 'reset_permission_bundle'], true)) {
                header('HX-Trigger: {"groupPermissionsUpdated":true}');
                header('Content-Type: text/html; charset=utf-8');
                exit;
            }
            $permission_editor_group_id = (int) $_POST['group_id'];
            $permission_editor_slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
            $permission_editor_key = strtolower(trim((string) ($_POST['permission_key'] ?? '')));
            $permission_editor_domain = strtolower(trim((string) ($_POST['permission_domain'] ?? '')));
            $permission_editor_result = $module_action_result;
            include __DIR__ . '/views/partials/grupo_permiso_editor.php';
            exit;
        }
        $isFastPermissionToggle = in_array($action, ['toggle_access', 'toggle_permission'], true)
            && in_array($view, ['configuracion_modulos', 'configuracion_seguridad'], true)
            && strtolower((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '')) === 'true';
        if ($isFastPermissionToggle) {
            if (empty($module_action_result['ok'])) {
                http_response_code(422);
            }
            header('HX-Trigger: {"sidebarActualizado": true}');
            header('Content-Type: text/html; charset=utf-8');
            if (empty($module_action_result['ok'])) {
                $toggleError = (string) ($module_action_result['error'] ?? 'No se pudo actualizar el permiso.');
                echo '<div data-action-feedback="1" data-feedback-type="error" data-feedback-message="' . s($toggleError) . '"></div>';
            } elseif ($action === 'toggle_access' || $action === 'toggle_permission') {
                $toggleSlug = strtolower(trim((string) ($_POST['slug'] ?? '')));
                $toggleGroupId = (int) ($_POST['group_id'] ?? 0);
                $toggleRouteView = s((string) $view);
                $toggleAction = s((string) $action);
                $toggleIsAllowed = $action === 'toggle_access'
                    ? ((int) ($_POST['can_access'] ?? 0) === 1)
                    : ((int) ($_POST['is_allowed'] ?? 0) === 1);
                $toggleCurrentLabel = $action === 'toggle_access'
                    ? ($toggleIsAllowed ? 'Permitido' : 'Bloqueado')
                    : ($toggleIsAllowed ? 'Sí' : 'No');
                $toggleNextLabel = $action === 'toggle_access'
                    ? ($toggleIsAllowed ? 'Bloqueado' : 'Permitido')
                    : ($toggleIsAllowed ? 'No' : 'Sí');
                $toggleCurrentClass = ui_badge_classes($toggleIsAllowed ? 'emerald' : 'red', 'soft', 'sm');
                $toggleNextClass = ui_badge_classes($toggleIsAllowed ? 'red' : 'emerald', 'soft', 'sm');
                echo '<form hx-post="router.php?view=' . $toggleRouteView . '&action=' . $toggleAction . '" hx-target="this" hx-swap="outerHTML" hx-indicator="#hx-global-loading" data-config-spa-action="1" data-permission-toggle-fast="1" class="inline">';
                echo '<input type="hidden" name="slug" value="' . s($toggleSlug) . '">';
                echo '<input type="hidden" name="group_id" value="' . $toggleGroupId . '">';
                if ($action === 'toggle_access') {
                    echo '<input type="hidden" name="can_access" value="' . ($toggleIsAllowed ? '1' : '0') . '">';
                } else {
                    echo '<input type="hidden" name="permission_key" value="' . s((string) ($_POST['permission_key'] ?? '')) . '">';
                    echo '<input type="hidden" name="is_allowed" value="' . ($toggleIsAllowed ? '1' : '0') . '">';
                }
                echo '<button type="submit" data-permission-toggle-button="1" data-permission-toggle-next-label="' . s($toggleNextLabel) . '" data-permission-toggle-current-class="' . s($toggleCurrentClass) . '" data-permission-toggle-next-class="' . s($toggleNextClass) . '" class="transition-all ' . s($toggleCurrentClass) . '">' . s($toggleCurrentLabel) . '</button>';
                echo '</form>';
            }
            exit;
        }
        if (!empty($module_action_result['ok']) && !empty($module_action_result['redirect_url'])) {
            $redirect_url = (string) $module_action_result['redirect_url'];
            if (strtolower((string) ($_SERVER['HTTP_HX_REQUEST'] ?? '')) === 'true') {
                header('HX-Redirect: ' . $redirect_url);
            } else {
                header('Location: ' . $redirect_url);
            }
            exit;
        }
        $moduleCatalogLifecycleMutation = in_array($action, [
            'install', 'install_zip', 'uninstall', 'toggle',
        ], true);
        header($moduleCatalogLifecycleMutation
            ? 'HX-Trigger: {"crm-sidebar-revalidate": true}'
            : 'HX-Trigger: {"sidebarActualizado": true}');
        if ($renderConfigShellForModules) {
            $_GET['section'] = 'configuracion_modulos';
            include __DIR__ . '/views/configuracion.php';
        } else {
            $module_view_file = $mustRenderModulesView
                ? '/views/modulos.php'
                : ($view === 'configuracion_seguridad'
                ? '/views/configuracion_seguridad.php'
                : ($view === 'configuracion_modulos'
                    ? '/views/configuracion_modulos.php'
                    : ($view === 'configuracion_sidebar' ? '/views/configuracion_sidebar.php' : '/views/modulos.php')));
            include __DIR__ . $module_view_file;
        }
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'hover_card') {
    $entityType = strtolower(trim((string) ($_GET['entity_type'] ?? '')));
    $entityId = (int) ($_GET['entity_id'] ?? 0);
    if ($entityId <= 0 || !in_array($entityType, ['client', 'prospect', 'user'], true)) {
        http_response_code(422);
        echo "<div class='label-mono text-[10px] text-red-700'>Entidad inválida.</div>";
        exit;
    }

    $canView = false;
    if ($entityType === 'client') {
        $canView = $gestor_modulos->tienePermiso('crm_core', 'clientes.ver', $current_group_id);
    } elseif ($entityType === 'prospect') {
        $canView = $gestor_modulos->tienePermiso('crm_core', 'prospectos.ver', $current_group_id);
    } elseif ($entityType === 'user') {
        $canView = $gestor_modulos->tienePermiso('crm_core', 'configuracion_usuarios.ver', $current_group_id)
            || $gestor_modulos->tienePermiso('crm_core', 'usuarios.ver', $current_group_id);
    }
    if (!$canView) {
        http_response_code(403);
        echo "<div class='label-mono text-[10px] text-red-700'>Sin permisos para ver ficha.</div>";
        exit;
    }

    $hoverCard = [
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'title' => '',
        'subtitle' => '',
        'email' => '',
        'phone' => '',
        'meta' => [],
        'created_at' => '',
        'rating_key' => $entityType . ':' . $entityId,
        'rating_value' => 0,
        'open_url' => '',
        'open_label' => 'Abrir ficha',
    ];

    try {
        $ratingStmt = $pdo->prepare("SELECT rating FROM core_entity_ratings WHERE entity_type = :entity_type AND entity_id = :entity_id LIMIT 1");
        $ratingStmt->execute([
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
        ]);
        $hoverCard['rating_value'] = max(0, min(5, (int) $ratingStmt->fetchColumn()));
    } catch (Throwable $e) {
        $hoverCard['rating_value'] = 0;
    }

    if ($entityType === 'client') {
        $stmt = $pdo->prepare("SELECT id, name, email, phone, city, province, created_at FROM clients WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $entityId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            http_response_code(404);
            echo "<div class='label-mono text-[10px] text-secondary'>Cliente no encontrado.</div>";
            exit;
        }
        $hoverCard['title'] = (string) ($row['name'] ?? ('Cliente #' . $entityId));
        $hoverCard['subtitle'] = 'Cliente #' . $entityId;
        $hoverCard['email'] = (string) ($row['email'] ?? '');
        $hoverCard['phone'] = (string) ($row['phone'] ?? '');
        $hoverCard['created_at'] = (string) ($row['created_at'] ?? '');
        $hoverCard['open_url'] = 'router.php?view=clientes&modo=detalle&id=' . $entityId;
        if (trim((string) ($row['city'] ?? '')) !== '' || trim((string) ($row['province'] ?? '')) !== '') {
            $hoverCard['meta'][] = 'Ubicación: ' . trim(trim((string) ($row['city'] ?? '')) . ' ' . trim((string) ($row['province'] ?? '')));
        }
        $notesStmt = $pdo->prepare("SELECT COUNT(*) FROM core_notes WHERE client_id = :id");
        $notesStmt->execute([':id' => $entityId]);
        $hoverCard['meta'][] = 'Notas: ' . (int) $notesStmt->fetchColumn();
    } elseif ($entityType === 'prospect') {
        $stmt = $pdo->prepare("SELECT id, name, email, phone, status, source, created_at FROM prospects WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $entityId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            http_response_code(404);
            echo "<div class='label-mono text-[10px] text-secondary'>Prospecto no encontrado.</div>";
            exit;
        }
        $hoverCard['title'] = (string) ($row['name'] ?? ('Lead #' . $entityId));
        $hoverCard['subtitle'] = 'Lead #' . $entityId;
        $hoverCard['email'] = (string) ($row['email'] ?? '');
        $hoverCard['phone'] = (string) ($row['phone'] ?? '');
        $hoverCard['created_at'] = (string) ($row['created_at'] ?? '');
        $hoverCard['open_url'] = 'router.php?view=prospectos&modo=detalle&id=' . $entityId;
        if (trim((string) ($row['status'] ?? '')) !== '') {
            $hoverCard['meta'][] = 'Estado: ' . (string) $row['status'];
        }
        if (trim((string) ($row['source'] ?? '')) !== '') {
            $hoverCard['meta'][] = 'Origen: ' . (string) $row['source'];
        }
        $notesStmt = $pdo->prepare("SELECT COUNT(*) FROM core_notes WHERE prospect_id = :id");
        $notesStmt->execute([':id' => $entityId]);
        $hoverCard['meta'][] = 'Notas: ' . (int) $notesStmt->fetchColumn();
    } else {
        $stmt = $pdo->prepare("SELECT id, name, email, created_at FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $entityId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            http_response_code(404);
            echo "<div class='label-mono text-[10px] text-secondary'>Usuario no encontrado.</div>";
            exit;
        }
        $hoverCard['title'] = (string) ($row['name'] ?? ('Usuario #' . $entityId));
        $hoverCard['subtitle'] = 'Usuario #' . $entityId;
        $hoverCard['email'] = (string) ($row['email'] ?? '');
        $hoverCard['phone'] = '';
        $hoverCard['created_at'] = (string) ($row['created_at'] ?? '');
        $hoverCard['open_url'] = 'router.php?view=perfil&id=' . $entityId;
        $tasksStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM task_assignments ta
            INNER JOIN tasks t ON t.id = ta.task_id
            WHERE ta.user_id = :id AND COALESCE(t.status,'por_hacer') <> 'realizada'
        ");
        $tasksStmt->execute([':id' => $entityId]);
        $hoverCard['meta'][] = 'Tareas activas: ' . (int) $tasksStmt->fetchColumn();
    }

    include __DIR__ . '/views/partials/hover_card_entity.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'hover_card' && (string) ($_GET['action'] ?? '') === 'save_rating') {
    header('Content-Type: application/json; charset=utf-8');
    $entityType = strtolower(trim((string) ($_POST['entity_type'] ?? '')));
    $entityId = (int) ($_POST['entity_id'] ?? 0);
    $rating = max(0, min(5, (int) ($_POST['rating'] ?? 0)));
    if ($entityId <= 0 || !in_array($entityType, ['client', 'prospect', 'user'], true)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Entidad inválida.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $canEdit = false;
    if ($entityType === 'client') {
        $canEdit = $gestor_modulos->tienePermiso('crm_core', 'clientes.editar', $current_group_id);
    } elseif ($entityType === 'prospect') {
        $canEdit = $gestor_modulos->tienePermiso('crm_core', 'prospectos.editar', $current_group_id);
    } elseif ($entityType === 'user') {
        $canEdit = $gestor_modulos->tienePermiso('crm_core', 'configuracion_usuarios.editar', $current_group_id)
            || $gestor_modulos->tienePermiso('crm_core', 'usuarios.editar', $current_group_id);
    }
    if (!$canEdit) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Sin permisos para actualizar valoración.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $now = date('Y-m-d H:i:s');
        $currentUserId = (int) ($current_user_id ?? 0);

        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("
                INSERT INTO core_entity_ratings (entity_type, entity_id, rating, updated_by, created_at, updated_at)
                VALUES (:entity_type, :entity_id, :rating, :updated_by, :created_at, :updated_at)
                ON CONFLICT(entity_type, entity_id) DO UPDATE SET
                    rating = excluded.rating,
                    updated_by = excluded.updated_by,
                    updated_at = excluded.updated_at
            ");
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO core_entity_ratings (entity_type, entity_id, rating, updated_by, created_at, updated_at)
                VALUES (:entity_type, :entity_id, :rating, :updated_by, :created_at, :updated_at)
                ON DUPLICATE KEY UPDATE
                    rating = VALUES(rating),
                    updated_by = VALUES(updated_by),
                    updated_at = VALUES(updated_at)
            ");
        }
        $stmt->execute([
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':rating' => $rating,
            ':updated_by' => $currentUserId > 0 ? $currentUserId : null,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        echo json_encode(['ok' => true, 'rating' => $rating], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'No se pudo guardar la valoración.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_temas' && isset($_GET['action'])) {
    $action = strtolower(trim((string) ($_GET['action'] ?? '')));
    $allowed_actions = ['delete_theme', 'studio_draft_create', 'studio_draft_save', 'studio_publish', 'studio_rollback'];
    $permission_map = [
        'delete_theme' => 'configuracion_temas.gestionar',
        'studio_draft_create' => 'configuracion_temas.gestionar',
        'studio_draft_save' => 'configuracion_temas.gestionar',
        'studio_publish' => 'configuracion_temas.gestionar',
        'studio_rollback' => 'configuracion_temas.gestionar',
    ];
    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', $permission_map[$action], $current_group_id)) {
            $module_action_result = ['ok' => false, 'error' => 'No tienes permisos para administrar temas.'];
            include __DIR__ . '/views/configuracion_temas.php';
            exit;
        }
        try {
            $module_action_result = require __DIR__ . "/actions/configuracion_temas/{$action}.php";
        } catch (Throwable $e) {
            error_log(sprintf('[router.configuracion_temas.%s] %s', (string) $action, $e->getMessage()));
            $module_action_result = [
                'ok' => false,
                'error' => 'Error interno ejecutando la acción de temas: ' . $e->getMessage(),
            ];
        }
        include __DIR__ . '/views/configuracion_temas.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_api') {
    if (!$gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver', $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-6 text-red-600 text-sm'>No tienes permisos para administrar la API.</div>";
        exit;
    }
    include __DIR__ . '/views/configuracion_api.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_agentes') {
    if (
        !$gestor_modulos->tienePermiso('crm_core', 'configuracion_agentes.ver', $current_group_id)
        && !$gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver', $current_group_id)
    ) {
        http_response_code(403);
        echo "<div class='p-6 text-red-600 text-sm'>No tienes permisos para administrar agentes IA.</div>";
        exit;
    }
    include __DIR__ . '/views/configuracion_agentes.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_pagos') {
    if (!crm_can_manage_payments_config($gestor_modulos, $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-6 text-red-600 text-sm'>No tienes permisos para administrar pagos.</div>";
        exit;
    }
    include __DIR__ . '/views/configuracion_pagos.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_facturacion') {
    if (!crm_can_manage_payments_config($gestor_modulos, $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-6 text-red-600 text-sm'>No tienes permisos para administrar facturación fiscal.</div>";
        exit;
    }
    include __DIR__ . '/views/configuracion_facturacion.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'corechat') {
    include __DIR__ . '/views/corechat.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'knowledge') {
    if (isset($_GET['action']) && strtolower(trim((string) ($_GET['action'] ?? ''))) === 'download_attachment') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'knowledge.ver', $current_group_id)) {
            http_response_code(403);
            echo 'Forbidden';
            exit;
        }
        require __DIR__ . '/actions/knowledge/download_attachment.php';
    }
    if (!$gestor_modulos->tienePermiso('crm_core', 'knowledge.ver', $current_group_id)) {
        echo "<div class='p-4 text-red-600 text-sm'>No tienes permisos para ver la base de conocimiento.</div>";
        exit;
    }
    include __DIR__ . '/views/knowledge.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_triggers') {
    if (!crm_can_manage_triggers_config($gestor_modulos, $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-6 text-red-600 text-sm'>No tienes permisos para administrar automatizaciones.</div>";
        exit;
    }
    include __DIR__ . '/views/configuracion_triggers.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'configuracion_auditoria') {
    if (!crm_can_manage_audit_config($gestor_modulos, $current_group_id)) {
        http_response_code(403);
        echo "<div class='p-6 text-red-600 text-sm'>No tienes permisos para administrar la auditoría.</div>";
        exit;
    }
    include __DIR__ . '/views/configuracion_auditoria.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'payments' && isset($_GET['action'])) {
    if (
        !$gestor_modulos->tienePermiso('crm_core', 'payments.ver', $current_group_id)
        && !$gestor_modulos->tienePermiso('crm_core', 'payments.crear', $current_group_id)
    ) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'No tienes permisos para usar Payments Core.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $action = strtolower(trim((string) $_GET['action']));
    $allowed = ['create_order', 'create_checkout'];
    if (!in_array($action, $allowed, true)) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Acción de pagos no encontrada.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if (!$gestor_modulos->tienePermiso('crm_core', 'payments.crear', $current_group_id)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'No tienes permisos para crear operaciones de pago.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $payment_action_result = require __DIR__ . "/actions/payments/{$action}.php";
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payment_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($view, ['tickets', 'tickets_view'], true) && isset($_GET['action'])) {
    $action = (string) $_GET['action'];
    $allowed_actions = ['reply', 'close', 'reopen', 'delete', 'create_tag', 'update_tag', 'delete_tag', 'assign_tag', 'unassign_tag', 'upsert_contact', 'bulk_close', 'bulk_reopen', 'bulk_mark_read', 'bulk_mark_unread', 'update_meta'];
    if (in_array($action, $allowed_actions, true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', 'tickets.gestionar', $current_group_id)) {
            $ticket_action_result = ['ok' => false, 'error' => 'No tienes permisos para gestionar tickets.'];
            include __DIR__ . '/views/tickets_view.php';
            exit;
        }

        $ticket_action_result = require __DIR__ . "/actions/tickets/{$action}.php";
        if (isset($_GET['ajax']) && (int) ($_GET['ajax'] ?? 0) === 1) {
            header('Content-Type: application/json; charset=utf-8');
            if (!is_array($ticket_action_result)) {
                $ticket_action_result = ['ok' => false, 'error' => 'Respuesta inválida de acción.'];
            }
            echo json_encode($ticket_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if ($view === 'tickets') {
            include __DIR__ . '/views/tickets.php';
            exit;
        }
        include __DIR__ . '/views/tickets_view.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'whiteboards' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    $isAjax = isset($_GET['ajax']) && (int) ($_GET['ajax'] ?? 0) === 1;
    $allowed = ['save', 'update_meta', 'delete', 'clone', 'share_create', 'share_revoke'];
    if (in_array($action, $allowed, true)) {
        $permMap = [
            'save' => 'whiteboards.crear',
            'update_meta' => 'whiteboards.editar',
            'delete' => 'whiteboards.eliminar',
            'clone' => 'whiteboards.crear',
            'share_create' => 'whiteboards.editar',
            'share_revoke' => 'whiteboards.editar',
        ];
        $perm = $permMap[$action] ?? 'whiteboards.editar';
        if (!$gestor_modulos->tienePermiso('crm_core', $perm, $current_group_id)) {
            $whiteboard_action_result = ['ok' => false, 'error' => 'No tienes permisos para gestionar ideas.'];
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($whiteboard_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            include __DIR__ . '/views/whiteboards.php';
            exit;
        }
        try {
            $groupName = strtolower(trim((string) ($current_user['group_name'] ?? '')));
            $isAdminGroup = in_array($groupName, ['administrador', 'admin', 'administrator'], true);

            $whiteboardParticipantsTableExists = static function (PDO $pdo): bool {
                $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                if ($driver === 'sqlite') {
                    $st = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                    $st->execute([':name' => 'core_whiteboard_participants']);
                    return (bool) $st->fetchColumn();
                }
                $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
                $st->execute([':name' => 'core_whiteboard_participants']);
                return ((int) $st->fetchColumn()) > 0;
            };
            $whiteboardGroupPermissionsTableExists = static function (PDO $pdo): bool {
                $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                if ($driver === 'sqlite') {
                    $st = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                    $st->execute([':name' => 'core_whiteboard_group_permissions']);
                    return (bool) $st->fetchColumn();
                }
                $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
                $st->execute([':name' => 'core_whiteboard_group_permissions']);
                return ((int) $st->fetchColumn()) > 0;
            };
            $whiteboardPublicLinksTableExists = static function (PDO $pdo): bool {
                $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                if ($driver === 'sqlite') {
                    $st = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                    $st->execute([':name' => 'core_whiteboard_public_links']);
                    return (bool) $st->fetchColumn();
                }
                $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
                $st->execute([':name' => 'core_whiteboard_public_links']);
                return ((int) $st->fetchColumn()) > 0;
            };
            $hasParticipantsTable = $whiteboardParticipantsTableExists($pdo);
            $hasGroupPermissionsTable = $whiteboardGroupPermissionsTableExists($pdo);
            $hasPublicLinksTable = $whiteboardPublicLinksTableExists($pdo);

            $canEditBoard = static function (PDO $pdo, int $boardId, int $userId, ?int $groupId, bool $isAdmin, bool $hasGroups): bool {
                if ($boardId <= 0 || $userId <= 0) return false;
                if ($isAdmin) return true;
                $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                if ($driver === 'sqlite') {
                    $st = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                    $st->execute([':name' => 'core_whiteboard_participants']);
                    $hasParticipants = (bool) $st->fetchColumn();
                } else {
                    $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
                    $st->execute([':name' => 'core_whiteboard_participants']);
                    $hasParticipants = ((int) $st->fetchColumn()) > 0;
                }
                if (!$hasParticipants && !$hasGroups) {
                    $legacy = $pdo->prepare('
                        SELECT id
                        FROM core_whiteboards
                        WHERE id = :id
                          AND (
                            created_by_user_id = :uid
                            OR updated_by_user_id = :uid
                            OR created_by_user_id IS NULL
                            OR created_by_user_id = 0
                          )
                        LIMIT 1
                    ');
                    $legacy->execute([':id' => $boardId, ':uid' => $userId]);
                    return (bool) $legacy->fetchColumn();
                }
                $participantJoin = $hasParticipants ? "
                    LEFT JOIN core_whiteboard_participants wp
                        ON wp.whiteboard_id = w.id
                        AND wp.user_id = :uid_participant
                        AND wp.can_edit = 1
                " : "";
                $groupJoin = $hasGroups ? "
                    LEFT JOIN core_whiteboard_group_permissions wgp
                        ON wgp.whiteboard_id = w.id
                        AND wgp.group_id = :gid
                        AND wgp.can_edit = 1
                " : "";
                $participantCond = $hasParticipants ? " OR wp.id IS NOT NULL" : "";
                $groupCond = $hasGroups ? " OR wgp.id IS NOT NULL" : "";
                $stmt = $pdo->prepare("
                    SELECT w.id
                    FROM core_whiteboards w
                    {$participantJoin}
                    {$groupJoin}
                    WHERE w.id = :id
                      AND (
                        w.created_by_user_id = :uid_owner
                        OR w.updated_by_user_id = :uid_updated
                        OR w.created_by_user_id IS NULL
                        OR w.created_by_user_id = 0
                        {$participantCond}
                        {$groupCond}
                      )
                    LIMIT 1
                ");
                $params = [
                    ':id' => $boardId,
                    ':uid_owner' => $userId,
                    ':uid_updated' => $userId,
                ];
                if ($hasGroups) {
                    $params[':gid'] = ((int) $groupId > 0) ? (int) $groupId : -1;
                }
                if ($hasParticipants) {
                    $params[':uid_participant'] = $userId;
                }
                $stmt->execute($params);
                return (bool) $stmt->fetchColumn();
            };

            if ($action === 'share_create') {
                $id = (int) ($_POST['id'] ?? 0);
                if (!$hasPublicLinksTable) {
                    $whiteboard_action_result = ['ok' => false, 'error' => 'Falta migración: enlaces públicos de tableros no disponible todavía.'];
                } elseif ($id <= 0) {
                    $whiteboard_action_result = ['ok' => false, 'error' => 'Idea inválida.'];
                } else if (!$canEditBoard($pdo, $id, (int) $current_user_id, $current_group_id, $isAdminGroup, $hasGroupPermissionsTable)) {
                    $whiteboard_action_result = ['ok' => false, 'error' => 'No tienes permisos para compartir este tablero.'];
                } else {
                    $token = rtrim(strtr(base64_encode(random_bytes(33)), '+/', '-_'), '=');
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE core_whiteboard_public_links SET is_active = 0, revoked_at = CURRENT_TIMESTAMP WHERE whiteboard_id = :id AND is_active = 1')
                        ->execute([':id' => $id]);
                    $ins = $pdo->prepare('INSERT INTO core_whiteboard_public_links (whiteboard_id, token, is_active, created_by_user_id, created_at) VALUES (:wid, :token, 1, :uid, CURRENT_TIMESTAMP)');
                    $ok = $ins->execute([
                        ':wid' => $id,
                        ':token' => $token,
                        ':uid' => (int) $current_user_id,
                    ]);
                    if ($ok) $pdo->commit(); else $pdo->rollBack();
                    $whiteboard_action_result = [
                        'ok' => (bool) $ok,
                        'id' => $id,
                        'share_url' => $ok ? app_path('public_whiteboard.php?t=' . $token) : null,
                        'error' => $ok ? null : 'No se pudo generar el enlace público.'
                    ];
                }
            } elseif ($action === 'share_revoke') {
                $id = (int) ($_POST['id'] ?? 0);
                if (!$hasPublicLinksTable) {
                    $whiteboard_action_result = ['ok' => false, 'error' => 'Falta migración: enlaces públicos de tableros no disponible todavía.'];
                } elseif ($id <= 0) {
                    $whiteboard_action_result = ['ok' => false, 'error' => 'Idea inválida.'];
                } else if (!$canEditBoard($pdo, $id, (int) $current_user_id, $current_group_id, $isAdminGroup, $hasGroupPermissionsTable)) {
                    $whiteboard_action_result = ['ok' => false, 'error' => 'No tienes permisos para revocar este enlace.'];
                } else {
                    $stmt = $pdo->prepare('UPDATE core_whiteboard_public_links SET is_active = 0, revoked_at = CURRENT_TIMESTAMP WHERE whiteboard_id = :id AND is_active = 1');
                    $ok = $stmt->execute([':id' => $id]);
                    $whiteboard_action_result = ['ok' => (bool) $ok, 'id' => $id, 'error' => $ok ? null : 'No se pudo revocar el enlace.'];
                }
            } elseif ($action === 'save') {
                $id = (int) ($_POST['id'] ?? 0);
                $title = trim((string) ($_POST['title'] ?? ''));
                $sceneJson = (string) ($_POST['scene_json'] ?? '');
                if ($title === '') {
                    $title = 'Idea sin título';
                }
                if ($id > 0) {
                    if (!$canEditBoard($pdo, $id, (int) $current_user_id, $current_group_id, $isAdminGroup, $hasGroupPermissionsTable)) {
                        $whiteboard_action_result = ['ok' => false, 'error' => 'No tienes permisos para editar este tablero.'];
                    } else {
                    $stmt = $pdo->prepare('UPDATE core_whiteboards SET title = :title, scene_json = :scene_json, updated_by_user_id = :uid, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
                    $ok = $stmt->execute([
                        ':title' => $title,
                        ':scene_json' => $sceneJson,
                        ':uid' => (int) $current_user_id,
                        ':id' => $id,
                    ]);
                    $whiteboard_action_result = ['ok' => (bool) $ok, 'id' => $id, 'error' => $ok ? null : 'No se pudo actualizar la idea.'];
                    }
                } else {
                    $stmt = $pdo->prepare('INSERT INTO core_whiteboards (title, scene_json, created_by_user_id, updated_by_user_id, created_at, updated_at) VALUES (:title, :scene_json, :created_uid, :updated_uid, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
                    $ok = $stmt->execute([
                        ':title' => $title,
                        ':scene_json' => $sceneJson,
                        ':created_uid' => (int) $current_user_id,
                        ':updated_uid' => (int) $current_user_id,
                    ]);
                    $newId = $ok ? (int) $pdo->lastInsertId() : 0;
                    if ($ok && $newId > 0) {
                        if ($hasParticipantsTable) {
                            $ownerStmt = $pdo->prepare('INSERT INTO core_whiteboard_participants (whiteboard_id, user_id, can_edit, created_at, updated_at) VALUES (:wid, :uid, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
                            $ownerStmt->execute([':wid' => $newId, ':uid' => (int) $current_user_id]);
                        }
                    }
                    $whiteboard_action_result = ['ok' => (bool) $ok, 'id' => $newId, 'error' => $ok ? null : 'No se pudo crear la idea.'];
                }
            } elseif ($action === 'update_meta') {
                $id = (int) ($_POST['id'] ?? 0);
                $title = trim((string) ($_POST['title'] ?? ''));
                $description = trim((string) ($_POST['description'] ?? ''));
                $descriptionJson = trim((string) ($_POST['description_json'] ?? ''));
                $clientId = (int) ($_POST['client_id'] ?? 0);
                $prospectId = (int) ($_POST['prospect_id'] ?? 0);
                $participantIds = $_POST['participant_ids'] ?? [];
                $groupIds = $_POST['group_ids'] ?? [];
                if (!is_array($participantIds)) {
                    $participantIds = [];
                }
                if (!is_array($groupIds)) {
                    $groupIds = [];
                }
                if ($id <= 0) {
                    $whiteboard_action_result = ['ok' => false, 'error' => 'Idea inválida.'];
                } else {
                    if (!$canEditBoard($pdo, $id, (int) $current_user_id, $current_group_id, $isAdminGroup, $hasGroupPermissionsTable)) {
                        $whiteboard_action_result = ['ok' => false, 'error' => 'No tienes permisos para editar este tablero.'];
                    } else {
                    $stmt = $pdo->prepare('UPDATE core_whiteboards SET title = :title, description = :description, client_id = :client_id, prospect_id = :prospect_id, updated_by_user_id = :uid, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
                    $ok = $stmt->execute([
                        ':title' => $title !== '' ? $title : 'Idea sin título',
                        ':description' => $description !== '' ? $description : null,
                        ':client_id' => $clientId > 0 ? $clientId : null,
                        ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                        ':uid' => (int) $current_user_id,
                        ':id' => $id,
                    ]);
                    if ($ok) {
                        try {
                            $pdo->prepare('UPDATE core_whiteboards SET description_json = :description_json WHERE id = :id')
                                ->execute([
                                    ':description_json' => $descriptionJson !== '' ? $descriptionJson : null,
                                    ':id' => $id,
                                ]);
                        } catch (Throwable $e) {
                            // compatibilidad: columna no disponible todavía
                        }
                        $cleanIds = [];
                        foreach ($participantIds as $rawPid) {
                            $pid = (int) $rawPid;
                            if ($pid > 0) $cleanIds[$pid] = $pid;
                        }
                        $cleanIds[(int) $current_user_id] = (int) $current_user_id;
                        $cleanGroupIds = [];
                        foreach ($groupIds as $rawGid) {
                            $gid = (int) $rawGid;
                            if ($gid > 0) $cleanGroupIds[$gid] = $gid;
                        }

                        if ($hasParticipantsTable) {
                            $pdo->prepare('DELETE FROM core_whiteboard_participants WHERE whiteboard_id = :id')->execute([':id' => $id]);
                            $ins = $pdo->prepare('INSERT INTO core_whiteboard_participants (whiteboard_id, user_id, can_edit, created_at, updated_at) VALUES (:wid, :uid, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
                            foreach ($cleanIds as $pid) {
                                $ins->execute([':wid' => $id, ':uid' => $pid]);
                            }
                        }
                        if ($hasGroupPermissionsTable) {
                            $pdo->prepare('DELETE FROM core_whiteboard_group_permissions WHERE whiteboard_id = :id')->execute([':id' => $id]);
                            if ($cleanGroupIds !== []) {
                                $insg = $pdo->prepare('INSERT INTO core_whiteboard_group_permissions (whiteboard_id, group_id, can_edit, created_at, updated_at) VALUES (:wid, :gid, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
                                foreach ($cleanGroupIds as $gid) {
                                    $insg->execute([':wid' => $id, ':gid' => $gid]);
                                }
                            }
                        }
                    }
                    $whiteboard_action_result = ['ok' => (bool) $ok, 'id' => $id, 'error' => $ok ? null : 'No se pudo guardar metadatos.'];
                    }
                }
            } elseif ($action === 'clone') {
                $id = (int) ($_POST['id'] ?? 0);
                if ($id <= 0) {
                    $whiteboard_action_result = ['ok' => false, 'error' => 'Idea inválida.'];
                } else {
                    $srcStmt = $pdo->prepare('SELECT title, description, scene_json, scene_version, client_id, prospect_id FROM core_whiteboards WHERE id = :id LIMIT 1');
                    $srcStmt->execute([':id' => $id]);
                    $src = $srcStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if (!$src) {
                        $whiteboard_action_result = ['ok' => false, 'error' => 'No se encontró el tablero a clonar.'];
                    } else {
                        $newTitle = trim((string) ($src['title'] ?? 'Idea sin título')) . ' (copia)';
                        $stmt = $pdo->prepare('INSERT INTO core_whiteboards (title, description, scene_json, scene_version, client_id, prospect_id, created_by_user_id, updated_by_user_id, created_at, updated_at) VALUES (:title, :description, :scene_json, :scene_version, :client_id, :prospect_id, :uid_created, :uid_updated, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
                        $ok = $stmt->execute([
                            ':title' => $newTitle,
                            ':description' => (string) ($src['description'] ?? '') !== '' ? (string) $src['description'] : null,
                            ':scene_json' => (string) ($src['scene_json'] ?? ''),
                            ':scene_version' => (string) ($src['scene_version'] ?? '') !== '' ? (string) $src['scene_version'] : null,
                            ':client_id' => ((int) ($src['client_id'] ?? 0)) > 0 ? (int) $src['client_id'] : null,
                            ':prospect_id' => ((int) ($src['prospect_id'] ?? 0)) > 0 ? (int) $src['prospect_id'] : null,
                            ':uid_created' => (int) $current_user_id,
                            ':uid_updated' => (int) $current_user_id,
                        ]);
                        $newId = $ok ? (int) $pdo->lastInsertId() : 0;
                        if ($ok && $newId > 0) {
                            if ($hasParticipantsTable) {
                                $ownerStmt = $pdo->prepare('INSERT INTO core_whiteboard_participants (whiteboard_id, user_id, can_edit, created_at, updated_at) VALUES (:wid, :uid, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
                                $ownerStmt->execute([':wid' => $newId, ':uid' => (int) $current_user_id]);
                            }
                        }
                        $whiteboard_action_result = ['ok' => (bool) $ok, 'id' => $newId, 'error' => $ok ? null : 'No se pudo clonar la idea.'];
                    }
                }
            } else {
                $id = (int) ($_POST['id'] ?? 0);
                if ($id <= 0) {
                    $whiteboard_action_result = ['ok' => false, 'error' => 'Idea inválida.'];
                } else {
                    if (!$canEditBoard($pdo, $id, (int) $current_user_id, $current_group_id, $isAdminGroup, $hasGroupPermissionsTable)) {
                        $whiteboard_action_result = ['ok' => false, 'error' => 'No tienes permisos para eliminar este tablero.'];
                    } else {
                    $stmt = $pdo->prepare('DELETE FROM core_whiteboards WHERE id = :id');
                    $ok = $stmt->execute([':id' => $id]);
                    $whiteboard_action_result = ['ok' => (bool) $ok, 'error' => $ok ? null : 'No se pudo eliminar la idea.'];
                    }
                }
            }
        } catch (Throwable $e) {
            $whiteboard_action_result = ['ok' => false, 'error' => 'Error DB: ' . $e->getMessage()];
        }
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($whiteboard_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        include __DIR__ . '/views/whiteboards.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'propuestas_presupuestos' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'thread_messages') {
        header('Content-Type: application/json; charset=utf-8');
        try {
            if (!$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.ver', $current_group_id)) {
                throw new RuntimeException('No tienes permisos para ver la conversación del presupuesto.');
            }

            $budgetId = (int) ($_GET['budget_id'] ?? 0);
            if ($budgetId <= 0) {
                throw new RuntimeException('Presupuesto inválido.');
            }

            $groupId = isset($current_group_id) ? (int) $current_group_id : 0;
            $stmt = $pdo->prepare('SELECT id FROM core_budgets WHERE id = :id AND group_id = :gid LIMIT 1');
            $stmt->execute([':id' => $budgetId, ':gid' => $groupId]);
            if (!(int) ($stmt->fetchColumn() ?: 0)) {
                throw new RuntimeException('Presupuesto no encontrado.');
            }

            $service = new \App\Application\Service\CommercialDocumentService($pdo);
            $result = $service->fetchBudgetThreadMessages($budgetId, (int) ($current_user_id ?? 0), (int) ($current_group_id ?? 0));
            if (!($result['ok'] ?? false)) {
                throw new RuntimeException((string) ($result['error'] ?? 'No se pudo cargar la conversación.'));
            }

            $data = is_array($result['data'] ?? null) ? $result['data'] : [];
            echo json_encode([
                'ok' => true,
                'messages' => $data['messages'] ?? [],
                'budget_status' => $data['budget_status'] ?? null,
                'thread_count' => (int) ($data['thread_count'] ?? 0),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            http_response_code(422);
            echo json_encode([
                'ok' => false,
                'error' => $e->getMessage(),
                'messages' => [],
                'thread_count' => 0,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'propuestas_presupuestos' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if (in_array($action, ['save_proposal', 'save_budget', 'delete_proposal', 'delete_budget', 'migrate_to_budget', 'save_grid_config', 'update_proposal_status', 'update_budget_status', 'send_document_email', 'thread_post'], true)) {
        $result = ['ok' => false, 'error' => 'Acción no procesada.'];
        try {
            $groupId = isset($current_group_id) ? (int) $current_group_id : 0;
            $currentUserId = (int) ($current_user_id ?? 0);
            if ($groupId <= 0 || $currentUserId <= 0) {
                throw new RuntimeException('Sesión inválida para operar propuestas/presupuestos.');
            }

            if ($action === 'thread_post') {
                if (!$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.ver', $current_group_id)) {
                    throw new RuntimeException('No tienes permisos para comentar en presupuestos.');
                }
                $budgetId = (int) ($_POST['budget_id'] ?? 0);
                if ($budgetId <= 0) {
                    throw new RuntimeException('Presupuesto inválido.');
                }
                $stmt = $pdo->prepare('SELECT id FROM core_budgets WHERE id = :id AND group_id = :gid LIMIT 1');
                $stmt->execute([':id' => $budgetId, ':gid' => $groupId]);
                if (!(int) ($stmt->fetchColumn() ?: 0)) {
                    throw new RuntimeException('Presupuesto no encontrado.');
                }

                $service = new \App\Application\Service\CommercialDocumentService($pdo);
                $serviceResult = $service->postBudgetThreadMessage($budgetId, $currentUserId, trim((string) ($_POST['message'] ?? '')), $groupId);
                if (!($serviceResult['ok'] ?? false)) {
                    throw new RuntimeException((string) ($serviceResult['error'] ?? 'No se pudo publicar el mensaje.'));
                }
                $data = is_array($serviceResult['data'] ?? null) ? $serviceResult['data'] : [];
                $result = [
                    'ok' => true,
                    'budget_id' => $budgetId,
                    'messages' => $data['messages'] ?? [],
                    'thread_count' => (int) ($data['thread_count'] ?? 0),
                ];
            } elseif ($action === 'save_proposal' || $action === 'save_budget') {
                if (
                    !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.crear', $current_group_id)
                    && !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id)
                ) {
                    throw new RuntimeException('No tienes permisos para guardar propuestas.');
                }

                $proposalId = (int) ($_POST['id'] ?? 0);
                $title = trim((string) ($_POST['title'] ?? ''));
                $description = trim((string) ($_POST['description'] ?? ''));
                $footerTerms = trim((string) ($_POST['footer_terms'] ?? ''));
                $documentLabel = trim((string) ($_POST['document_label'] ?? 'Presupuesto'));
                $status = strtolower(trim((string) ($_POST['status'] ?? 'draft')));
                $currency = strtoupper(trim((string) ($_POST['currency'] ?? 'EUR')));
                $validUntil = trim((string) ($_POST['valid_until'] ?? ''));
                $clientId = (int) ($_POST['client_id'] ?? 0);
                $prospectId = (int) ($_POST['prospect_id'] ?? 0);
                $discountType = strtolower(trim((string) ($_POST['discount_type'] ?? 'none')));
                $discountValue = (float) str_replace(',', '.', (string) ($_POST['discount_value'] ?? '0'));
                $itemsRaw = trim((string) ($_POST['items_raw'] ?? ''));

                if ($title === '') {
                    throw new RuntimeException('El título de la propuesta es obligatorio.');
                }
                if (!in_array($documentLabel, ['Presupuesto', 'Propuesta económica', 'Valoración comercial'], true)) {
                    $documentLabel = 'Presupuesto';
                }
                if (!in_array($status, ['draft', 'sent', 'accepted', 'rejected', 'cancelled'], true)) {
                    $status = 'draft';
                }
                if ($currency === '' || strlen($currency) > 10) {
                    $currency = 'EUR';
                }
                if ($validUntil !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil)) {
                    $validUntil = '';
                }
                if (!in_array($discountType, ['none', 'percent', 'fixed'], true)) {
                    $discountType = 'none';
                }
                if ($discountValue < 0) {
                    $discountValue = 0.0;
                }
                if ($action === 'save_budget' && $clientId > 0 && $prospectId > 0) {
                    throw new RuntimeException('Un presupuesto solo puede asociarse a un cliente o a un prospecto, no a ambos.');
                }
                $driverName = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                $columnExists = static function (PDO $pdo, string $table, string $column) use ($driverName): bool {
                    try {
                        if ($driverName === 'sqlite') {
                            $stmt = $pdo->query('PRAGMA table_info(' . preg_replace('/[^a-zA-Z0-9_]/', '', $table) . ')');
                            foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                                if ((string) ($row['name'] ?? '') === $column) {
                                    return true;
                                }
                            }
                            return false;
                        }
                        $stmt = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '` LIKE ' . $pdo->quote($column));
                        return (bool) ($stmt && $stmt->fetch(PDO::FETCH_ASSOC));
                    } catch (Throwable $e) {
                        return false;
                    }
                };
                $hasProposalTerms = $columnExists($pdo, 'core_proposals', 'footer_terms');
                $hasBudgetTerms = $columnExists($pdo, 'core_budgets', 'footer_terms');
                $hasBudgetDocumentLabel = $columnExists($pdo, 'core_budgets', 'document_label');
                $hasBudgetTemplateSnapshot = $columnExists($pdo, 'core_budgets', 'template_snapshot_json');
                if ($action === 'save_budget' && !$hasBudgetDocumentLabel) {
                    try {
                        if ($driverName === 'sqlite') {
                            $pdo->exec('ALTER TABLE core_budgets ADD COLUMN document_label TEXT NULL');
                        } else {
                            $pdo->exec("ALTER TABLE core_budgets ADD COLUMN document_label VARCHAR(80) NULL AFTER title");
                        }
                    } catch (Throwable $e) {
                    }
                    $hasBudgetDocumentLabel = $columnExists($pdo, 'core_budgets', 'document_label');
                }
                $termsSettingKey = 'pp_default_footer_terms_group_' . $groupId;

                $lines = preg_split('/\r\n|\r|\n/', $itemsRaw) ?: [];
                $items = [];
                $subtotal = 0.0;
                $lineDiscountTotal = 0.0;
                $taxTotal = 0.0;
                foreach ($lines as $line) {
                    $line = trim((string) $line);
                    if ($line === '') {
                        continue;
                    }
                    $parts = array_map('trim', explode('|', $line));
                    $concept = (string) ($parts[0] ?? '');
                    $qty = (float) str_replace(',', '.', (string) ($parts[1] ?? '1'));
                    $unitPrice = (float) str_replace(',', '.', (string) ($parts[2] ?? '0'));
                    $taxPercent = (float) str_replace(',', '.', (string) ($parts[3] ?? '21'));
                    $lineDiscountPct = (float) str_replace(',', '.', (string) ($parts[4] ?? '0'));
                    if ($concept === '') {
                        continue;
                    }
                    if ($qty <= 0) {
                        $qty = 1.0;
                    }
                    if ($unitPrice < 0) {
                        $unitPrice = 0.0;
                    }
                    if ($taxPercent < 0) {
                        $taxPercent = 0.0;
                    }
                    if ($lineDiscountPct < 0) {
                        $lineDiscountPct = 0.0;
                    }
                    if ($lineDiscountPct > 100) {
                        $lineDiscountPct = 100.0;
                    }
                    $lineSubtotal = round($qty * $unitPrice, 2);
                    $lineDiscountAmount = round($lineSubtotal * ($lineDiscountPct / 100), 2);
                    $lineTaxBase = max(0.0, $lineSubtotal - $lineDiscountAmount);
                    $lineTax = round($lineTaxBase * ($taxPercent / 100), 2);
                    $lineTotal = round($lineTaxBase + $lineTax, 2);
                    $subtotal += $lineSubtotal;
                    $lineDiscountTotal += $lineDiscountAmount;
                    $taxTotal += $lineTax;
                    $items[] = [
                        'concept' => mb_substr($concept, 0, 255),
                        'qty' => $qty,
                        'unit_price' => $unitPrice,
                        'tax_percent' => $taxPercent,
                        'line_discount_pct' => $lineDiscountPct,
                        'line_subtotal' => $lineSubtotal,
                        'line_discount_amount' => $lineDiscountAmount,
                        'line_tax' => $lineTax,
                        'line_total' => $lineTotal,
                    ];
                }
                if ($items === []) {
                    throw new RuntimeException('Debes incluir al menos una línea (formato: concepto|cantidad|precio|iva|dto).');
                }
                $subtotal = round($subtotal, 2);
                $lineDiscountTotal = round($lineDiscountTotal, 2);
                $taxTotal = round($taxTotal, 2);
                $taxableBeforeGlobal = max(0.0, $subtotal - $lineDiscountTotal);
                $globalDiscount = 0.0;
                if ($discountType === 'percent') {
                    $pct = min(100.0, max(0.0, $discountValue));
                    $globalDiscount = round($taxableBeforeGlobal * ($pct / 100), 2);
                    $discountValue = $pct;
                } elseif ($discountType === 'fixed') {
                    $globalDiscount = round(min($taxableBeforeGlobal, max(0.0, $discountValue)), 2);
                }
                $discountTotal = round($lineDiscountTotal + $globalDiscount, 2);
                $total = round(max(0.0, $subtotal - $discountTotal + $taxTotal), 2);

                $pdo->beginTransaction();
                if ($action === 'save_budget') {
                    $budgetId = (int) ($_POST['id'] ?? 0);
                    if ($budgetId > 0) {
                        $ownerStmt = $pdo->prepare('SELECT created_by_user_id FROM core_budgets WHERE id = :id AND group_id = :gid LIMIT 1');
                        $ownerStmt->execute([':id' => $budgetId, ':gid' => $groupId]);
                        $ownerId = (int) ($ownerStmt->fetchColumn() ?: 0);
                        if ($ownerId <= 0) {
                            throw new RuntimeException('Presupuesto no encontrado.');
                        }
                        $canEditAny = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id);
                        if (!$canEditAny && $ownerId !== $currentUserId) {
                            throw new RuntimeException('No tienes permisos para editar este presupuesto.');
                        }
                        $upd = $pdo->prepare("
                            UPDATE core_budgets
                            SET client_id = :client_id,
                                prospect_id = :prospect_id,
                                title = :title,
                                " . ($hasBudgetDocumentLabel ? "document_label = :document_label," : "") . "
                                description = :description,
                                " . ($hasBudgetTerms ? "footer_terms = :footer_terms," : "") . "
                                status = :status,
                                currency = :currency,
                                discount_type = :discount_type,
                                discount_value = :discount_value,
                                subtotal = :subtotal,
                                discount_total = :discount_total,
                                tax_total = :tax_total,
                                total = :total,
                                valid_until = :valid_until,
                                updated_by_user_id = :uid,
                                updated_at = CURRENT_TIMESTAMP
                            WHERE id = :id AND group_id = :gid
                        ");
                        $upd->execute([
                            ':client_id' => $clientId > 0 ? $clientId : null,
                            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                            ':title' => $title,
                            ...($hasBudgetDocumentLabel ? [':document_label' => $documentLabel] : []),
                            ':description' => $description !== '' ? $description : null,
                            ...($hasBudgetTerms ? [':footer_terms' => $footerTerms !== '' ? $footerTerms : null] : []),
                            ':status' => $status,
                            ':currency' => $currency,
                            ':discount_type' => $discountType,
                            ':discount_value' => $discountValue,
                            ':subtotal' => $subtotal,
                            ':discount_total' => $discountTotal,
                            ':tax_total' => $taxTotal,
                            ':total' => $total,
                            ':valid_until' => $validUntil !== '' ? $validUntil : null,
                            ':uid' => $currentUserId,
                            ':id' => $budgetId,
                            ':gid' => $groupId,
                        ]);
                        $delItems = $pdo->prepare('DELETE FROM core_budget_items WHERE budget_id = :budget_id');
                        $delItems->execute([':budget_id' => $budgetId]);
                    } else {
                        $ins = $pdo->prepare("
                            INSERT INTO core_budgets
                            (group_id, source_proposal_id, client_id, prospect_id, title, " . ($hasBudgetDocumentLabel ? "document_label, " : "") . "description, " . ($hasBudgetTerms ? "footer_terms, " : "") . ($hasBudgetTemplateSnapshot ? "template_snapshot_json, " : "") . "status, currency, discount_type, discount_value, subtotal, discount_total, tax_total, total, valid_until, created_by_user_id, updated_by_user_id, created_at, updated_at)
                            VALUES
                            (:gid, NULL, :client_id, :prospect_id, :title, " . ($hasBudgetDocumentLabel ? ":document_label, " : "") . ":description, " . ($hasBudgetTerms ? ":footer_terms, " : "") . ($hasBudgetTemplateSnapshot ? ":template_snapshot_json, " : "") . ":status, :currency, :discount_type, :discount_value, :subtotal, :discount_total, :tax_total, :total, :valid_until, :uid_created, :uid_updated, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                        ");
                        $ins->execute([
                            ':gid' => $groupId,
                            ':client_id' => $clientId > 0 ? $clientId : null,
                            ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                            ':title' => $title,
                            ...($hasBudgetDocumentLabel ? [':document_label' => $documentLabel] : []),
                            ':description' => $description !== '' ? $description : null,
                            ...($hasBudgetTerms ? [':footer_terms' => $footerTerms !== '' ? $footerTerms : null] : []),
                            ...($hasBudgetTemplateSnapshot ? [':template_snapshot_json' => \DocumentTemplateSnapshot::freeze($pdo)] : []),
                            ':status' => $status,
                            ':currency' => $currency,
                            ':discount_type' => $discountType,
                            ':discount_value' => $discountValue,
                            ':subtotal' => $subtotal,
                            ':discount_total' => $discountTotal,
                            ':tax_total' => $taxTotal,
                            ':total' => $total,
                            ':valid_until' => $validUntil !== '' ? $validUntil : null,
                            ':uid_created' => $currentUserId,
                            ':uid_updated' => $currentUserId,
                        ]);
                        $budgetId = (int) $pdo->lastInsertId();
                    }
                } elseif ($proposalId > 0) {
                    $ownerStmt = $pdo->prepare('SELECT created_by_user_id FROM core_proposals WHERE id = :id AND group_id = :gid LIMIT 1');
                    $ownerStmt->execute([':id' => $proposalId, ':gid' => $groupId]);
                    $ownerId = (int) ($ownerStmt->fetchColumn() ?: 0);
                    if ($ownerId <= 0) {
                        throw new RuntimeException('Propuesta no encontrada.');
                    }
                    $canEditAny = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id);
                    if (!$canEditAny && $ownerId !== $currentUserId) {
                        throw new RuntimeException('No tienes permisos para editar esta propuesta.');
                    }
                    $upd = $pdo->prepare("
                        UPDATE core_proposals
                        SET client_id = :client_id,
                            prospect_id = :prospect_id,
                            title = :title,
                            description = :description,
                            " . ($hasProposalTerms ? "footer_terms = :footer_terms," : "") . "
                            status = :status,
                            currency = :currency,
                            discount_type = :discount_type,
                            discount_value = :discount_value,
                            subtotal = :subtotal,
                            discount_total = :discount_total,
                            tax_total = :tax_total,
                            total = :total,
                            valid_until = :valid_until,
                            updated_by_user_id = :uid,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = :id AND group_id = :gid
                    ");
                    $upd->execute([
                        ':client_id' => $clientId > 0 ? $clientId : null,
                        ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                        ':title' => $title,
                        ':description' => $description !== '' ? $description : null,
                        ...($hasProposalTerms ? [':footer_terms' => $footerTerms !== '' ? $footerTerms : null] : []),
                        ':status' => $status,
                        ':currency' => $currency,
                        ':discount_type' => $discountType,
                        ':discount_value' => $discountValue,
                        ':subtotal' => $subtotal,
                        ':discount_total' => $discountTotal,
                        ':tax_total' => $taxTotal,
                        ':total' => $total,
                        ':valid_until' => $validUntil !== '' ? $validUntil : null,
                        ':uid' => $currentUserId,
                        ':id' => $proposalId,
                        ':gid' => $groupId,
                    ]);
                    $delItems = $pdo->prepare('DELETE FROM core_proposal_items WHERE proposal_id = :proposal_id');
                    $delItems->execute([':proposal_id' => $proposalId]);
                } else {
                    $ins = $pdo->prepare("
                        INSERT INTO core_proposals
                        (group_id, client_id, prospect_id, title, description, " . ($hasProposalTerms ? "footer_terms, " : "") . "status, currency, discount_type, discount_value, subtotal, discount_total, tax_total, total, valid_until, created_by_user_id, updated_by_user_id, created_at, updated_at)
                        VALUES
                        (:gid, :client_id, :prospect_id, :title, :description, " . ($hasProposalTerms ? ":footer_terms, " : "") . ":status, :currency, :discount_type, :discount_value, :subtotal, :discount_total, :tax_total, :total, :valid_until, :uid_created, :uid_updated, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ");
                    $ins->execute([
                        ':gid' => $groupId,
                        ':client_id' => $clientId > 0 ? $clientId : null,
                        ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                        ':title' => $title,
                        ':description' => $description !== '' ? $description : null,
                        ...($hasProposalTerms ? [':footer_terms' => $footerTerms !== '' ? $footerTerms : null] : []),
                        ':status' => $status,
                        ':currency' => $currency,
                        ':discount_type' => $discountType,
                        ':discount_value' => $discountValue,
                        ':subtotal' => $subtotal,
                        ':discount_total' => $discountTotal,
                        ':tax_total' => $taxTotal,
                        ':total' => $total,
                        ':valid_until' => $validUntil !== '' ? $validUntil : null,
                        ':uid_created' => $currentUserId,
                        ':uid_updated' => $currentUserId,
                    ]);
                    $proposalId = (int) $pdo->lastInsertId();
                }

                $insItem = $action === 'save_budget'
                    ? $pdo->prepare("
                        INSERT INTO core_budget_items
                        (budget_id, sort_order, concept, qty, unit_price, tax_percent, line_discount_pct, line_subtotal, line_discount_amount, line_tax, line_total, created_at, updated_at)
                        VALUES
                        (:owner_id, :sort_order, :concept, :qty, :unit_price, :tax_percent, :line_discount_pct, :line_subtotal, :line_discount_amount, :line_tax, :line_total, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ")
                    : $pdo->prepare("
                        INSERT INTO core_proposal_items
                        (proposal_id, sort_order, concept, qty, unit_price, tax_percent, line_discount_pct, line_subtotal, line_discount_amount, line_tax, line_total, created_at, updated_at)
                        VALUES
                        (:owner_id, :sort_order, :concept, :qty, :unit_price, :tax_percent, :line_discount_pct, :line_subtotal, :line_discount_amount, :line_tax, :line_total, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ");
                $sort = 1;
                foreach ($items as $item) {
                    $insItem->execute([
                        ':owner_id' => $action === 'save_budget' ? $budgetId : $proposalId,
                        ':sort_order' => $sort++,
                        ':concept' => $item['concept'],
                        ':qty' => $item['qty'],
                        ':unit_price' => $item['unit_price'],
                        ':tax_percent' => $item['tax_percent'],
                        ':line_discount_pct' => $item['line_discount_pct'],
                        ':line_subtotal' => $item['line_subtotal'],
                        ':line_discount_amount' => $item['line_discount_amount'],
                        ':line_tax' => $item['line_tax'],
                        ':line_total' => $item['line_total'],
                    ]);
                }
                if ($footerTerms !== '') {
                    if ($driverName === 'sqlite') {
                        $stmt = $pdo->prepare("
                            INSERT INTO settings (`key`, `value`)
                            VALUES (:k, :v)
                            ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
                        ");
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO settings (`key`,`value`) VALUES (:k,:v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
                    }
                    $stmt->execute([':k' => $termsSettingKey, ':v' => $footerTerms]);
                }
                $pdo->commit();
                $result = ['ok' => true, 'id' => $action === 'save_budget' ? $budgetId : $proposalId];
            } elseif ($action === 'delete_proposal') {
                if (!$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.eliminar', $current_group_id)) {
                    throw new RuntimeException('No tienes permisos para eliminar propuestas.');
                }
                $id = (int) ($_POST['id'] ?? 0);
                if ($id <= 0) {
                    throw new RuntimeException('Propuesta inválida.');
                }
                $del = $pdo->prepare('DELETE FROM core_proposals WHERE id = :id AND group_id = :gid');
                $ok = $del->execute([':id' => $id, ':gid' => $groupId]);
                $result = ['ok' => (bool) $ok, 'error' => $ok ? null : 'No se pudo eliminar la propuesta.'];
            } elseif ($action === 'delete_budget') {
                if (!$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.eliminar', $current_group_id)) {
                    throw new RuntimeException('No tienes permisos para eliminar presupuestos.');
                }
                $id = (int) ($_POST['id'] ?? 0);
                if ($id <= 0) {
                    throw new RuntimeException('Presupuesto inválido.');
                }
                $del = $pdo->prepare('DELETE FROM core_budgets WHERE id = :id AND group_id = :gid');
                $ok = $del->execute([':id' => $id, ':gid' => $groupId]);
                $result = ['ok' => (bool) $ok, 'error' => $ok ? null : 'No se pudo eliminar el presupuesto.'];
            } elseif ($action === 'save_grid_config') {
                if (
                    !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.crear', $current_group_id)
                    && !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id)
                ) {
                    throw new RuntimeException('No tienes permisos para configurar la hoja.');
                }
                $raw = trim((string) ($_POST['columns_json'] ?? ''));
                $decoded = json_decode($raw, true);
                if (!is_array($decoded)) {
                    throw new RuntimeException('Configuración inválida.');
                }
                $allowed = ['concept', 'qty', 'price', 'tax', 'subtotal', 'total'];
                $clean = [];
                foreach ($allowed as $k) {
                    $v = trim((string) ($decoded[$k] ?? ''));
                    $clean[$k] = $v !== '' ? mb_substr($v, 0, 40) : $k;
                }
                $settingKey = 'pp_line_columns_v1_group_' . $groupId;
                $settingVal = (string) json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                if ($driver === 'sqlite') {
                    $stmt = $pdo->prepare("
                        INSERT INTO settings (`key`, `value`)
                        VALUES (:k, :v)
                        ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
                    ");
                    $ok = $stmt->execute([':k' => $settingKey, ':v' => $settingVal]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO settings (`key`,`value`) VALUES (:k,:v) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
                    $ok = $stmt->execute([':k' => $settingKey, ':v' => $settingVal]);
                }
                $result = ['ok' => (bool) $ok, 'error' => $ok ? null : 'No se pudo guardar la configuración.'];
            } elseif ($action === 'update_proposal_status') {
                if (
                    !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.crear', $current_group_id)
                    && !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id)
                ) {
                    throw new RuntimeException('No tienes permisos para cambiar estado.');
                }
                $proposalId = (int) ($_POST['id'] ?? 0);
                $status = strtolower(trim((string) ($_POST['status'] ?? '')));
                if ($proposalId <= 0) throw new RuntimeException('Propuesta inválida.');
                if (!in_array($status, ['draft', 'sent', 'accepted', 'rejected', 'cancelled'], true)) {
                    throw new RuntimeException('Estado inválido.');
                }
                $ownerStmt = $pdo->prepare('SELECT created_by_user_id FROM core_proposals WHERE id = :id AND group_id = :gid LIMIT 1');
                $ownerStmt->execute([':id' => $proposalId, ':gid' => $groupId]);
                $ownerId = (int) ($ownerStmt->fetchColumn() ?: 0);
                if ($ownerId <= 0) throw new RuntimeException('Propuesta no encontrada.');
                $canEditAny = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id);
                if (!$canEditAny && $ownerId !== $currentUserId) throw new RuntimeException('No puedes editar esta propuesta.');
                $upd = $pdo->prepare('UPDATE core_proposals SET status = :st, updated_by_user_id = :uid, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND group_id = :gid');
                $ok = $upd->execute([':st' => $status, ':uid' => $currentUserId, ':id' => $proposalId, ':gid' => $groupId]);
                $result = ['ok' => (bool) $ok, 'status' => $status, 'id' => $proposalId];
            } elseif ($action === 'update_budget_status') {
                if (
                    !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.crear', $current_group_id)
                    && !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id)
                ) {
                    throw new RuntimeException('No tienes permisos para cambiar estado.');
                }
                $budgetId = (int) ($_POST['id'] ?? 0);
                $status = strtolower(trim((string) ($_POST['status'] ?? 'draft')));
                if ($budgetId <= 0) throw new RuntimeException('Presupuesto inválido.');
                if (!in_array($status, ['draft', 'sent', 'accepted', 'rejected', 'cancelled'], true)) {
                    throw new RuntimeException('Estado inválido.');
                }
                $ownerStmt = $pdo->prepare('SELECT created_by_user_id FROM core_budgets WHERE id = :id AND group_id = :gid LIMIT 1');
                $ownerStmt->execute([':id' => $budgetId, ':gid' => $groupId]);
                $ownerId = (int) ($ownerStmt->fetchColumn() ?: 0);
                if ($ownerId <= 0) throw new RuntimeException('Presupuesto no encontrado.');
                $canEditAny = $gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id);
                if (!$canEditAny && $ownerId !== $currentUserId) throw new RuntimeException('No puedes editar este presupuesto.');
                $upd = $pdo->prepare('UPDATE core_budgets SET status = :st, updated_by_user_id = :uid, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND group_id = :gid');
                $ok = $upd->execute([':st' => $status, ':uid' => $currentUserId, ':id' => $budgetId, ':gid' => $groupId]);
                $result = ['ok' => (bool) $ok, 'status' => $status, 'id' => $budgetId];
            } elseif ($action === 'migrate_to_budget') {
                if (
                    !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.crear', $current_group_id)
                    && !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id)
                ) {
                    throw new RuntimeException('No tienes permisos para migrar propuestas.');
                }
                $proposalId = (int) ($_POST['id'] ?? 0);
                if ($proposalId <= 0) {
                    throw new RuntimeException('Propuesta inválida.');
                }

                $pdo->beginTransaction();
                $proposalStmt = $pdo->prepare('SELECT * FROM core_proposals WHERE id = :id AND group_id = :gid LIMIT 1');
                $proposalStmt->execute([':id' => $proposalId, ':gid' => $groupId]);
                $proposal = $proposalStmt->fetch(PDO::FETCH_ASSOC);
                if (!$proposal) {
                    throw new RuntimeException('La propuesta no existe.');
                }

                $existingBudgetId = (int) ($proposal['migrated_budget_id'] ?? 0);
                if ($existingBudgetId > 0) {
                    $pdo->commit();
                    $result = ['ok' => true, 'budget_id' => $existingBudgetId, 'already_migrated' => true];
                } else {
                    $driverName = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
                    $columnExists = static function (PDO $pdo, string $table, string $column) use ($driverName): bool {
                        try {
                            if ($driverName === 'sqlite') {
                                $stmt = $pdo->query('PRAGMA table_info(' . preg_replace('/[^a-zA-Z0-9_]/', '', $table) . ')');
                                foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                                    if ((string) ($row['name'] ?? '') === $column) return true;
                                }
                                return false;
                            }
                            $stmt = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '` LIKE ' . $pdo->quote($column));
                            return (bool) ($stmt && $stmt->fetch(PDO::FETCH_ASSOC));
                        } catch (Throwable $e) {
                            return false;
                        }
                    };
                    $hasBudgetTerms = $columnExists($pdo, 'core_budgets', 'footer_terms');
                    $hasProposalTerms = $columnExists($pdo, 'core_proposals', 'footer_terms');
                    $hasBudgetTemplateSnapshot = $columnExists($pdo, 'core_budgets', 'template_snapshot_json');
                    $insBudget = $pdo->prepare("
                        INSERT INTO core_budgets
                        (group_id, source_proposal_id, client_id, prospect_id, title, description, " . ($hasBudgetTerms ? "footer_terms, " : "") . ($hasBudgetTemplateSnapshot ? "template_snapshot_json, " : "") . "status, currency, discount_type, discount_value, subtotal, discount_total, tax_total, total, valid_until, created_by_user_id, updated_by_user_id, created_at, updated_at)
                        VALUES
                        (:gid, :source_proposal_id, :client_id, :prospect_id, :title, :description, " . ($hasBudgetTerms ? ":footer_terms, " : "") . ($hasBudgetTemplateSnapshot ? ":template_snapshot_json, " : "") . "'draft', :currency, :discount_type, :discount_value, :subtotal, :discount_total, :tax_total, :total, :valid_until, :uid_created, :uid_updated, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ");
                    $insBudget->execute([
                        ':gid' => $groupId,
                        ':source_proposal_id' => (int) $proposal['id'],
                        ':client_id' => (int) ($proposal['client_id'] ?? 0) > 0 ? (int) $proposal['client_id'] : null,
                        ':prospect_id' => (int) ($proposal['prospect_id'] ?? 0) > 0 ? (int) $proposal['prospect_id'] : null,
                        ':title' => (string) $proposal['title'],
                        ':description' => (string) ($proposal['description'] ?? ''),
                        ...($hasBudgetTerms ? [':footer_terms' => $hasProposalTerms && trim((string)($proposal['footer_terms'] ?? '')) !== '' ? (string)$proposal['footer_terms'] : null] : []),
                        ...($hasBudgetTemplateSnapshot ? [':template_snapshot_json' => \DocumentTemplateSnapshot::freeze($pdo)] : []),
                        ':currency' => (string) ($proposal['currency'] ?? 'EUR'),
                        ':discount_type' => (string) ($proposal['discount_type'] ?? 'none'),
                        ':discount_value' => (float) ($proposal['discount_value'] ?? 0),
                        ':subtotal' => (float) ($proposal['subtotal'] ?? 0),
                        ':discount_total' => (float) ($proposal['discount_total'] ?? 0),
                        ':tax_total' => (float) ($proposal['tax_total'] ?? 0),
                        ':total' => (float) ($proposal['total'] ?? 0),
                        ':valid_until' => (string) ($proposal['valid_until'] ?? '') !== '' ? (string) $proposal['valid_until'] : null,
                        ':uid_created' => $currentUserId,
                        ':uid_updated' => $currentUserId,
                    ]);
                    $budgetId = (int) $pdo->lastInsertId();

                    $itemsStmt = $pdo->prepare('SELECT * FROM core_proposal_items WHERE proposal_id = :proposal_id ORDER BY sort_order ASC, id ASC');
                    $itemsStmt->execute([':proposal_id' => $proposalId]);
                    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    $insBudgetItem = $pdo->prepare("
                        INSERT INTO core_budget_items
                        (budget_id, sort_order, concept, qty, unit_price, tax_percent, line_discount_pct, line_subtotal, line_discount_amount, line_tax, line_total, created_at, updated_at)
                        VALUES
                        (:budget_id, :sort_order, :concept, :qty, :unit_price, :tax_percent, :line_discount_pct, :line_subtotal, :line_discount_amount, :line_tax, :line_total, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ");
                    foreach ($items as $item) {
                        $insBudgetItem->execute([
                            ':budget_id' => $budgetId,
                            ':sort_order' => (int) ($item['sort_order'] ?? 0),
                            ':concept' => (string) ($item['concept'] ?? ''),
                            ':qty' => (float) ($item['qty'] ?? 1),
                            ':unit_price' => (float) ($item['unit_price'] ?? 0),
                            ':tax_percent' => (float) ($item['tax_percent'] ?? 0),
                            ':line_discount_pct' => (float) ($item['line_discount_pct'] ?? 0),
                            ':line_subtotal' => (float) ($item['line_subtotal'] ?? 0),
                            ':line_discount_amount' => (float) ($item['line_discount_amount'] ?? 0),
                            ':line_tax' => (float) ($item['line_tax'] ?? 0),
                            ':line_total' => (float) ($item['line_total'] ?? 0),
                        ]);
                    }
                    $updProposal = $pdo->prepare("
                        UPDATE core_proposals
                        SET migrated_budget_id = :budget_id,
                            status = CASE WHEN status = 'accepted' THEN status ELSE 'accepted' END,
                            updated_by_user_id = :uid,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = :id AND group_id = :gid
                    ");
                    $updProposal->execute([
                        ':budget_id' => $budgetId,
                        ':uid' => $currentUserId,
                        ':id' => $proposalId,
                        ':gid' => $groupId,
                    ]);
                    $pdo->commit();
                    $result = ['ok' => true, 'budget_id' => $budgetId];
                }
            } elseif ($action === 'send_document_email') {
                if (
                    !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.crear', $current_group_id)
                    && !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.editar', $current_group_id)
                    && !$gestor_modulos->tienePermiso('crm_core', 'propuestas_presupuestos.ver', $current_group_id)
                ) {
                    throw new RuntimeException('No tienes permisos para enviar documentos.');
                }
                $docType = strtolower(trim((string) ($_POST['doc_type'] ?? 'proposal')));
                $docId = (int) ($_POST['id'] ?? 0);
                $toEmail = trim((string) ($_POST['to_email'] ?? ''));
                $subject = trim((string) ($_POST['subject'] ?? ''));
                if (!in_array($docType, ['proposal', 'budget'], true)) {
                    throw new RuntimeException('Tipo de documento inválido.');
                }
                if ($docId <= 0) {
                    throw new RuntimeException('Documento inválido.');
                }
                if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Email destinatario inválido.');
                }
                $service = new \App\Application\Service\CommercialDocumentService($pdo);
                $serviceResult = $service->sendByEmail($docType, $docId, [
                    'to_email' => $toEmail,
                    'subject' => $subject,
                    'message' => trim((string) ($_POST['message'] ?? '')),
                    'source' => 'manual',
                    'log_as_interaction' => true,
                ], $currentUserId, (int) ($current_group_id ?? 0));
                if (!($serviceResult['ok'] ?? false)) {
                    throw new RuntimeException((string) ($serviceResult['error'] ?? 'No se pudo enviar el documento.'));
                }
                $result = ['ok' => true];
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $result = ['ok' => false, 'error' => 'Error DB: ' . $e->getMessage()];
        }
        if ($action === 'update_proposal_status' || $action === 'update_budget_status' || $action === 'thread_post') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $isHtmxRequest = strtolower(trim((string) ($_SERVER['HTTP_HX_REQUEST'] ?? ''))) === 'true';
        if ($isHtmxRequest && !headers_sent()) {
            header('HX-Push-Url: admin.php?view=propuestas_presupuestos');
            $propuestas_action_result = $result;
            include __DIR__ . '/views/propuestas_presupuestos.php';
            exit;
        }
        if (!headers_sent()) {
            $ok = !empty($result['ok']) ? 1 : 0;
            $error = trim((string) ($result['error'] ?? ''));
            $qs = 'admin.php?view=propuestas_presupuestos&pp_ok=' . $ok;
            if ($error !== '') {
                $qs .= '&pp_error=' . rawurlencode($error);
            }
            header('Location: ' . $qs);
            exit;
        }
        $propuestas_action_result = $result;
        include __DIR__ . '/views/propuestas_presupuestos.php';
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'gestion' && (string) ($_GET['section'] ?? '') === 'gastos' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if (in_array($action, ['save_expense', 'save_expenses', 'create_expense_draft', 'save_expense_categories', 'delete_expense'], true)) {
        $result = ['ok' => false, 'error' => 'Acción de gasto no procesada.'];
        try {
            $groupId = isset($current_group_id) ? (int) $current_group_id : 0;
            $currentUserId = (int) ($current_user_id ?? 0);
            if ($groupId <= 0 || $currentUserId <= 0) {
                throw new RuntimeException('Sesión inválida para operar gastos.');
            }

            $editingExpenseId = max(0, (int) ($_POST['id'] ?? 0), (int) ($_POST['draft_expense_id'] ?? 0));
            $requiredPermission = $action === 'delete_expense'
                ? 'gastos.eliminar'
                : ($action === 'save_expense_categories' || ($editingExpenseId > 0 && in_array($action, ['save_expense', 'save_expenses'], true)) ? 'gastos.editar' : 'gastos.crear');
            if (!$gestor_modulos->tienePermiso('crm_core', $requiredPermission, $current_group_id)) {
                throw new RuntimeException('No tienes permisos para realizar esta acción en Gastos.');
            }

            if ($action === 'create_expense_draft') {
                if (!$gestor_modulos->tienePermiso('crm_core', 'media.crear', $current_group_id)) {
                    throw new RuntimeException('No tienes permisos para adjuntar archivos a gastos.');
                }
                $expenseService = new \App\Application\Service\ExpenseService($pdo);
                $draft = $expenseService->create($groupId, $_POST, $currentUserId);
                if (!($draft['ok'] ?? false)) {
                    throw new RuntimeException((string) ($draft['error'] ?? 'No se pudo preparar el gasto para adjuntar archivos.'));
                }
                $result = ['ok' => true, 'message' => 'Gasto preparado para adjuntar archivos.', 'expense' => $draft['data'] ?? []];
            } elseif ($action === 'save_expense_categories') {
                $rawCategories = preg_split('/[\r\n,]+/', (string) ($_POST['categories'] ?? '')) ?: [];
                $categories = [];
                foreach ($rawCategories as $rawCategory) {
                    $category = mb_substr(trim((string) $rawCategory), 0, 80);
                    if ($category !== '' && !in_array($category, $categories, true)) {
                        $categories[] = $category;
                    }
                }
                if ($categories === []) {
                    throw new RuntimeException('Añade al menos una categoría.');
                }
                $settingKey = 'gastos_categories_v1_group_' . $groupId;
                $settingValue = (string) json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                $saveCategories = $driver === 'sqlite'
                    ? $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (:key, :value) ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`')
                    : $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (:key, :value) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
                $saveCategories->execute([':key' => $settingKey, ':value' => $settingValue]);
                $result = ['ok' => true, 'message' => 'Categorías de gasto actualizadas.'];
            } elseif ($action === 'delete_expense') {
                $expenseId = (int) ($_POST['id'] ?? 0);
                if ($expenseId <= 0) {
                    throw new RuntimeException('Gasto inválido.');
                }
                $deleteStmt = $pdo->prepare('DELETE FROM core_expenses WHERE id = :id AND group_id = :gid');
                $deleteStmt->execute([':id' => $expenseId, ':gid' => $groupId]);
                if ($deleteStmt->rowCount() < 1) {
                    throw new RuntimeException('El gasto ya no existe o no pertenece a este espacio.');
                }
                $result = ['ok' => true, 'message' => 'Gasto eliminado.'];
            } elseif ($action === 'save_expenses') {
                $expenseDate = trim((string) ($_POST['expense_date'] ?? ''));
                $clientId = max(0, (int) ($_POST['client_id'] ?? 0));
                $prospectId = max(0, (int) ($_POST['prospect_id'] ?? 0));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expenseDate)) {
                    throw new RuntimeException('La fecha de los gastos no es válida.');
                }
                if ($clientId > 0 && $prospectId > 0) {
                    throw new RuntimeException('Los gastos solo pueden vincularse a un cliente o a un prospecto.');
                }
                $rawTitles = $_POST['line_title'] ?? [];
                $rawCategories = $_POST['line_category'] ?? [];
                $rawAmounts = $_POST['line_amount'] ?? [];
                $rawCurrencies = $_POST['line_currency'] ?? [];
                $rawLines = json_decode((string) ($_POST['lines_json'] ?? '[]'), true);
                if (!is_array($rawLines) || $rawLines === []) {
                    $rawLines = [];
                }
                if ($rawLines === [] && is_array($rawTitles)) {
                    foreach ($rawTitles as $lineIndex => $rawTitle) {
                        $rawLines[] = [
                            'title' => $rawTitle,
                            'category' => is_array($rawCategories) ? ($rawCategories[$lineIndex] ?? '') : '',
                            'amount' => is_array($rawAmounts) ? ($rawAmounts[$lineIndex] ?? 0) : 0,
                            'currency' => is_array($rawCurrencies) ? ($rawCurrencies[$lineIndex] ?? 'EUR') : 'EUR',
                        ];
                    }
                }
                if (is_array($rawCategories)) {
                    foreach ($rawLines as $lineIndex => &$rawLine) {
                        if (!is_array($rawLine) || !array_key_exists($lineIndex, $rawCategories)) {
                            continue;
                        }
                        $rawLine['category'] = $rawCategories[$lineIndex];
                    }
                    unset($rawLine);
                }
                if (!is_array($rawLines) || $rawLines === []) {
                    throw new RuntimeException('Añade al menos una línea de gasto.');
                }
                $rawTags = explode(',', (string) ($_POST['tags'] ?? ''));
                $tags = [];
                foreach ($rawTags as $rawTag) {
                    $tag = mb_substr(trim((string) $rawTag), 0, 60);
                    if ($tag !== '' && !in_array($tag, $tags, true)) {
                        $tags[] = $tag;
                    }
                }
                $draftExpenseId = max(0, (int) ($_POST['draft_expense_id'] ?? 0));
                $expenseService = new \App\Application\Service\ExpenseService($pdo);
                $expensePayload = [
                    'expense_date' => $expenseDate,
                    'client_id' => $clientId,
                    'prospect_id' => $prospectId,
                    'tags' => $tags,
                    'lines' => $rawLines,
                ];
                $result = $draftExpenseId > 0
                    ? $expenseService->update($groupId, $draftExpenseId, $expensePayload, $currentUserId)
                    : $expenseService->create($groupId, $expensePayload, $currentUserId);
                if (!($result['ok'] ?? false)) {
                    throw new RuntimeException((string) ($result['error'] ?? 'No se pudo guardar el gasto.'));
                }
            } else {
                $expenseId = (int) ($_POST['id'] ?? 0);
                $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 190);
                $description = trim((string) ($_POST['description'] ?? ''));
                $category = mb_substr(trim((string) ($_POST['category'] ?? 'General')), 0, 80);
                $currency = strtoupper(mb_substr(trim((string) ($_POST['currency'] ?? 'EUR')), 0, 12));
                $expenseDate = trim((string) ($_POST['expense_date'] ?? ''));
                $clientId = max(0, (int) ($_POST['client_id'] ?? 0));
                $prospectId = max(0, (int) ($_POST['prospect_id'] ?? 0));
                $rawTags = explode(',', (string) ($_POST['tags'] ?? ''));
                $tags = array_map(static function ($tag): string {
                    return mb_substr(trim((string) $tag), 0, 60);
                }, $rawTags);
                $tags = array_filter($tags, static function (string $tag): bool {
                    return $tag !== '';
                });
                $tags = array_values(array_unique($tags));
                $expenseService = new \App\Application\Service\ExpenseService($pdo);
                $expensePayload = [
                    'title' => $title,
                    'description' => $description,
                    'category' => $category,
                    'currency' => $currency,
                    'amount' => $_POST['amount'] ?? 0,
                    'expense_date' => $expenseDate,
                    'client_id' => $clientId,
                    'prospect_id' => $prospectId,
                    'tags' => $tags,
                ];
                $result = $expenseId > 0
                    ? $expenseService->update($groupId, $expenseId, $expensePayload, $currentUserId)
                    : $expenseService->create($groupId, $expensePayload, $currentUserId);
                if (!($result['ok'] ?? false)) {
                    throw new RuntimeException((string) ($result['error'] ?? 'No se pudo guardar el gasto.'));
                }
            }
        } catch (Throwable $e) {
            $result = ['ok' => false, 'error' => $e->getMessage()];
        }

        if ($action === 'create_expense_draft') {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(!empty($result['ok']) ? 201 : 422);
            echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $isHtmx = strtolower(trim((string) ($_SERVER['HTTP_HX_REQUEST'] ?? ''))) === 'true';
        if ($isHtmx) {
            header('HX-Push-Url: admin.php?view=gestion&section=gastos&mode=list');
            $gastos_action_result = $result;
            include __DIR__ . '/views/gestion.php';
            exit;
        }
        $query = 'admin.php?view=gestion&section=gastos&mode=list&expense_ok=' . (!empty($result['ok']) ? '1' : '0');
        if (empty($result['ok'])) {
            $query .= '&expense_error=' . rawurlencode((string) ($result['error'] ?? 'No se pudo guardar el gasto.'));
        }
        header('Location: ' . $query);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $view === 'intranet' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    $isAjax = isset($_GET['ajax']) && (int) ($_GET['ajax'] ?? 0) === 1;
    if (in_array($action, ['save_layout', 'save_post', 'delete_post'], true)) {
        if ($action === 'save_post') {
            if (
                !$gestor_modulos->tienePermiso('crm_core', 'intranet.crear', $current_group_id)
                && !$gestor_modulos->tienePermiso('crm_core', 'intranet.editar', $current_group_id)
            ) {
                $intranet_action_result = ['ok' => false, 'error' => 'No tienes permisos para guardar noticias en Intranet.'];
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode($intranet_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    exit;
                }
                include __DIR__ . '/views/intranet.php';
                exit;
            }
            try {
                $id = (int) ($_POST['id'] ?? 0);
                $title = trim((string) ($_POST['title'] ?? ''));
                $excerpt = trim((string) ($_POST['excerpt'] ?? ''));
                $content = trim((string) ($_POST['content'] ?? ''));
                $contentJsonRaw = trim((string) ($_POST['content_json'] ?? ''));
                $coverUrl = trim((string) ($_POST['cover_url'] ?? ''));
                $linkUrl = trim((string) ($_POST['link_url'] ?? ''));
                $bgColor = trim((string) ($_POST['bg_color'] ?? ''));
                $tagsRaw = trim((string) ($_POST['tags_json'] ?? ''));
                $status = strtolower(trim((string) ($_POST['status'] ?? 'draft')));
                $publishNow = (int) ($_POST['publish_now'] ?? 0) === 1;
                if ($title === '') {
                    throw new RuntimeException('El título es obligatorio.');
                }
                if (!in_array($status, ['draft', 'published', 'archived'], true)) {
                    $status = 'draft';
                }
                if ($bgColor !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $bgColor)) {
                    $bgColor = '';
                }
                if ($linkUrl !== '' && !preg_match('/^https?:\/\//i', $linkUrl)) {
                    $linkUrl = '';
                }
                if ($coverUrl !== '' && !preg_match('/^https?:\/\//i', $coverUrl) && strpos($coverUrl, '/') !== 0) {
                    $coverUrl = '';
                }
                $contentJson = '';
                if ($contentJsonRaw !== '') {
                    $decoded = json_decode($contentJsonRaw, true);
                    if (is_array($decoded)) {
                        $contentJson = (string) json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }
                $tagsJson = '[]';
                if ($tagsRaw !== '') {
                    $tagsDecoded = json_decode($tagsRaw, true);
                    if (is_array($tagsDecoded)) {
                        $norm = [];
                        foreach ($tagsDecoded as $tg) {
                            $v = trim((string) (is_array($tg) ? ($tg['value'] ?? '') : $tg));
                            if ($v !== '') $norm[] = mb_substr($v, 0, 60);
                        }
                        $tagsJson = (string) json_encode(array_values(array_unique($norm)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                }
                $hasTagsJsonColumn = true;
                try {
                    $pdo->query('SELECT tags_json FROM core_intranet_posts LIMIT 1');
                } catch (Throwable $eTags) {
                    $hasTagsJsonColumn = false;
                }
                if ($id > 0) {
                    $check = $pdo->prepare('SELECT created_by_user_id FROM core_intranet_posts WHERE id = :id LIMIT 1');
                    $check->execute([':id' => $id]);
                    $ownerId = (int) ($check->fetchColumn() ?: 0);
                    $isOwner = $ownerId > 0 && $ownerId === (int) $current_user_id;
                    $canEditAny = $gestor_modulos->tienePermiso('crm_core', 'intranet.editar', $current_group_id);
                    if (!$isOwner && !$canEditAny) {
                        throw new RuntimeException('No tienes permisos para editar esta noticia.');
                    }
                    $sql = "
                        UPDATE core_intranet_posts
                        SET title = :title,
                            excerpt = :excerpt,
                            content = :content,
                            content_json = :content_json," . ($hasTagsJsonColumn ? "
                            tags_json = :tags_json," : "") . "
                            cover_url = :cover_url,
                            link_url = :link_url,
                            bg_color = :bg_color,
                            status = :status,
                            published_at = CASE WHEN :publish_now = 1 THEN COALESCE(published_at, CURRENT_TIMESTAMP) WHEN :status_case <> 'published' THEN NULL ELSE published_at END,
                            updated_by_user_id = :uid,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = :id
                    ";
                    $st = $pdo->prepare($sql);
                    $params = [
                        ':title' => $title,
                        ':excerpt' => $excerpt !== '' ? $excerpt : null,
                        ':content' => $content !== '' ? $content : null,
                        ':content_json' => $contentJson !== '' ? $contentJson : null,
                        ':cover_url' => $coverUrl !== '' ? $coverUrl : null,
                        ':link_url' => $linkUrl !== '' ? $linkUrl : null,
                        ':bg_color' => $bgColor !== '' ? $bgColor : null,
                        ':status' => $status,
                        ':status_case' => $status,
                        ':publish_now' => $publishNow ? 1 : 0,
                        ':uid' => (int) $current_user_id,
                        ':id' => $id,
                    ];
                    if ($hasTagsJsonColumn) $params[':tags_json'] = $tagsJson;
                    $ok = $st->execute($params);
                    $postId = $id;
                } else {
                    if (!$gestor_modulos->tienePermiso('crm_core', 'intranet.crear', $current_group_id)) {
                        throw new RuntimeException('No tienes permisos para crear noticias.');
                    }
                    $sql = "
                        INSERT INTO core_intranet_posts
                        (title, excerpt, content, content_json," . ($hasTagsJsonColumn ? " tags_json," : "") . " cover_url, link_url, bg_color, status, published_at, created_by_user_id, updated_by_user_id, created_at, updated_at)
                        VALUES
                        (:title, :excerpt, :content, :content_json," . ($hasTagsJsonColumn ? " :tags_json," : "") . " :cover_url, :link_url, :bg_color, :status,
                         CASE WHEN :publish_now = 1 OR :status_case = 'published' THEN CURRENT_TIMESTAMP ELSE NULL END,
                         :uid_created, :uid_updated, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ";
                    $st = $pdo->prepare($sql);
                    $params = [
                        ':title' => $title,
                        ':excerpt' => $excerpt !== '' ? $excerpt : null,
                        ':content' => $content !== '' ? $content : null,
                        ':content_json' => $contentJson !== '' ? $contentJson : null,
                        ':cover_url' => $coverUrl !== '' ? $coverUrl : null,
                        ':link_url' => $linkUrl !== '' ? $linkUrl : null,
                        ':bg_color' => $bgColor !== '' ? $bgColor : null,
                        ':status' => $status,
                        ':status_case' => $status,
                        ':publish_now' => $publishNow ? 1 : 0,
                        ':uid_created' => (int) $current_user_id,
                        ':uid_updated' => (int) $current_user_id,
                    ];
                    if ($hasTagsJsonColumn) $params[':tags_json'] = $tagsJson;
                    $ok = $st->execute($params);
                    $postId = $ok ? (int) $pdo->lastInsertId() : 0;
                }
                $intranet_action_result = ['ok' => (bool) $ok, 'id' => $postId, 'error' => $ok ? null : 'No se pudo guardar la noticia.'];
            } catch (Throwable $e) {
                $intranet_action_result = ['ok' => false, 'error' => 'Error DB: ' . $e->getMessage()];
            }
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($intranet_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            include __DIR__ . '/views/intranet.php';
            exit;
        }
        if ($action === 'delete_post') {
            try {
                $id = (int) ($_POST['id'] ?? 0);
                if ($id <= 0) throw new RuntimeException('Noticia inválida.');
                $stOwner = $pdo->prepare('SELECT created_by_user_id FROM core_intranet_posts WHERE id = :id LIMIT 1');
                $stOwner->execute([':id' => $id]);
                $ownerId = (int) ($stOwner->fetchColumn() ?: 0);
                $isOwner = $ownerId > 0 && $ownerId === (int) $current_user_id;
                $canDeleteAny = $gestor_modulos->tienePermiso('crm_core', 'intranet.eliminar', $current_group_id);
                if (!$canDeleteAny && !$isOwner) {
                    throw new RuntimeException('No tienes permisos para eliminar esta noticia.');
                }
                $st = $pdo->prepare('DELETE FROM core_intranet_posts WHERE id = :id');
                $ok = $st->execute([':id' => $id]);
                $intranet_action_result = ['ok' => (bool) $ok, 'error' => $ok ? null : 'No se pudo eliminar la noticia.'];
            } catch (Throwable $e) {
                $intranet_action_result = ['ok' => false, 'error' => 'Error DB: ' . $e->getMessage()];
            }
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($intranet_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            include __DIR__ . '/views/intranet.php';
            exit;
        }
        if ($action === 'save_layout') {
        if (!$gestor_modulos->tienePermiso('crm_core', 'intranet.layout_editar', $current_group_id)) {
            $intranet_action_result = ['ok' => false, 'error' => 'No tienes permisos para editar el diseño de Intranet.'];
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($intranet_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            include __DIR__ . '/views/intranet.php';
            exit;
        }
        try {
            $scopeKey = strtolower(trim((string) ($_POST['scope_key'] ?? 'main')));
            $layoutMode = strtolower(trim((string) ($_POST['layout_mode'] ?? 'group')));
            if ($scopeKey === '' || !preg_match('/^[a-z0-9_\-]{2,64}$/', $scopeKey)) {
                $scopeKey = 'main';
            }
            if (!in_array($layoutMode, ['group', 'personal'], true)) {
                $layoutMode = 'group';
            }
            $layoutRaw = (string) ($_POST['layout_json'] ?? '[]');
            $layoutDecoded = json_decode($layoutRaw, true);
            if (!is_array($layoutDecoded)) {
                throw new RuntimeException('Layout inválido.');
            }
            $layoutJson = json_encode($layoutDecoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $st = $pdo->prepare("
                    INSERT INTO core_intranet_layouts (scope_key, group_id, user_id, layout_json, updated_by_user_id, created_at, updated_at)
                    VALUES (:scope_key, :group_id, :user_id, :layout_json, :updated_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON CONFLICT(scope_key, group_id, user_id)
                    DO UPDATE SET layout_json = excluded.layout_json, updated_by_user_id = excluded.updated_by_user_id, updated_at = CURRENT_TIMESTAMP
                ");
            } else {
                $st = $pdo->prepare("
                    INSERT INTO core_intranet_layouts (scope_key, group_id, user_id, layout_json, updated_by_user_id, created_at, updated_at)
                    VALUES (:scope_key, :group_id, :user_id, :layout_json, :updated_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                    ON DUPLICATE KEY UPDATE layout_json = VALUES(layout_json), updated_by_user_id = VALUES(updated_by_user_id), updated_at = CURRENT_TIMESTAMP
                ");
            }
            $targetGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
            $targetUserId = $layoutMode === 'personal' ? (int) $current_user_id : 0;
            $ok = $st->execute([
                ':scope_key' => $scopeKey,
                ':group_id' => $targetGroupId,
                ':user_id' => $targetUserId,
                ':layout_json' => (string) $layoutJson,
                ':updated_by_user_id' => (int) $current_user_id,
            ]);
            $intranet_action_result = ['ok' => (bool) $ok, 'error' => $ok ? null : 'No se pudo guardar el diseño.'];
        } catch (Throwable $e) {
            $intranet_action_result = ['ok' => false, 'error' => 'Error DB: ' . $e->getMessage()];
        }
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($intranet_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
            include __DIR__ . '/views/intranet.php';
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'intranet' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'get_post' && isset($_GET['ajax']) && (int) ($_GET['ajax'] ?? 0) === 1) {
        if (!$gestor_modulos->tienePermiso('crm_core', 'intranet.ver', $current_group_id)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para Intranet.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        try {
            $id = (int) ($_GET['id'] ?? 0);
            if ($id <= 0) throw new RuntimeException('Noticia inválida.');
            $st = $pdo->prepare("
                SELECT id, title, excerpt, content, content_json, tags_json, cover_url, link_url, bg_color, status, published_at, created_at, updated_at
                FROM core_intranet_posts
                WHERE id = :id
                LIMIT 1
            ");
            $st->execute([':id' => $id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new RuntimeException('Noticia no encontrada.');
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'post' => $row], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Error DB: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }
    if ($action === 'load_layout' && isset($_GET['ajax']) && (int) ($_GET['ajax'] ?? 0) === 1) {
        if (!$gestor_modulos->tienePermiso('crm_core', 'intranet.ver', $current_group_id)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para Intranet.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        try {
            $scopeKey = strtolower(trim((string) ($_GET['scope_key'] ?? 'main')));
            $layoutMode = strtolower(trim((string) ($_GET['layout_mode'] ?? 'group')));
            if ($scopeKey === '' || !preg_match('/^[a-z0-9_\-]{2,64}$/', $scopeKey)) {
                $scopeKey = 'main';
            }
            if (!in_array($layoutMode, ['group', 'personal'], true)) {
                $layoutMode = 'group';
            }
            $targetGroupId = isset($current_group_id) ? (int) $current_group_id : 0;
            $targetUserId = $layoutMode === 'personal' ? (int) $current_user_id : 0;
            $st = $pdo->prepare("
                SELECT layout_json
                FROM core_intranet_layouts
                WHERE scope_key = :scope_key
                  AND group_id = :gid
                  AND user_id = :uid
                ORDER BY id DESC
                LIMIT 1
            ");
            $st->execute([
                ':scope_key' => $scopeKey,
                ':gid' => $targetGroupId,
                ':uid' => $targetUserId,
            ]);
            $layoutRaw = (string) ($st->fetchColumn() ?: '[]');
            $layout = json_decode($layoutRaw, true);
            if (!is_array($layout)) $layout = [];
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'layout' => $layout], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            $msg = (string) $e->getMessage();
            $isMissingTable = (
                strpos($msg, 'SQLSTATE[42S02]') !== false
                || strpos($msg, "doesn't exist") !== false
                || strpos($msg, 'no such table') !== false
            );
            header('Content-Type: application/json; charset=utf-8');
            if ($isMissingTable) {
                // Graceful fallback while pending intranet layout migration.
                echo json_encode(['ok' => true, 'layout' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                http_response_code(500);
                echo json_encode(['ok' => false, 'error' => 'Error DB: ' . $msg], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $view === 'whiteboards' && isset($_GET['action'])) {
    $action = strtolower(trim((string) $_GET['action']));
    if ($action === 'libraries' && isset($_GET['ajax']) && (int) ($_GET['ajax'] ?? 0) === 1) {
        if (
            !$gestor_modulos->tienePermiso('crm_core', 'whiteboards.ver', $current_group_id)
            && !$gestor_modulos->tienePermiso('crm_core', 'whiteboards.crear', $current_group_id)
        ) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'No tienes permisos para Ideas.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $baseDir = __DIR__ . '/media/whiteboards-library';
        $items = [];
        if (is_dir($baseDir)) {
            $iter = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS)
            );
            /** @var SplFileInfo $file */
            foreach ($iter as $file) {
                if (!$file->isFile()) continue;
                $ext = strtolower((string) $file->getExtension());
                if ($ext !== 'excalidrawlib') continue;
                $full = (string) $file->getPathname();
                $rel = str_replace('\\', '/', substr($full, strlen(__DIR__) + 1));
                $items[] = [
                    'name' => (string) $file->getBasename('.excalidrawlib'),
                    'url' => app_path($rel),
                    'path' => $rel,
                ];
            }
        }
        usort($items, static fn($a, $b) => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'libraries' => $items,
            'folder' => 'media/whiteboards-library',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if ($view === 'extracciones' && isset($_GET['action'])) {
    $action = strtolower(trim((string) ($_GET['action'] ?? '')));
    $isExtraccionesAjax = (string) ($_GET['ajax'] ?? '') === '1';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['set_batch_status', 'set_record_status', 'bulk_set_record_status', 'set_qualification', 'set_priority', 'save_quick_note', 'update_record_meta', 'bulk_update_meta', 'create_prospect'], true)) {
        if (!$gestor_modulos->tienePermiso('crm_core', 'extracciones.editar', $current_group_id)) {
            http_response_code(403);
            $extracciones_action_result = ['ok' => false, 'error' => 'No tienes permiso para modificar extracciones.'];
            if ($isExtraccionesAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($extracciones_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                echo "<div class='p-4 text-red-700 label-mono text-[10px]'>No tienes permiso para modificar extracciones.</div>";
            }
            exit;
        }
        $extracciones_action_result = ['ok' => false, 'error' => 'Acción no procesada.'];
        try {
            $recordId = (int) ($_POST['record_id'] ?? 0);
            $batchId = (int) ($_POST['batch_id'] ?? 0);
            $bulkActions = ['bulk_set_record_status', 'bulk_update_meta', 'set_batch_status'];
            if (!in_array($action, $bulkActions, true) && $recordId <= 0) {
                throw new RuntimeException('Registro de extracción inválido.');
            }

            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $check = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                $check->execute([':name' => 'core_extraction_records']);
                $exists = (bool) $check->fetchColumn();
            } else {
                $check = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
                $check->execute([':name' => 'core_extraction_records']);
                $exists = ((int) $check->fetchColumn()) > 0;
            }
            if (!$exists) {
                throw new RuntimeException('La tabla de extracciones aún no existe.');
            }

            $hasLinkedType = false;
            $hasLinkedId = false;
            $hasQualificationStatus = false;
            $hasPriorityLevel = false;
            $hasQuickNote = false;
            $hasTagsText = false;
            $hasContactStatus = false;
            $hasContactChannel = false;
            $hasLastContactedAt = false;
            $hasLastContactNote = false;
            if ($driver === 'sqlite') {
                $colsStmt = $pdo->query("PRAGMA table_info(core_extraction_records)");
                foreach (($colsStmt ? $colsStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $colRow) {
                    $colName = strtolower((string) ($colRow['name'] ?? ''));
                    if ($colName === 'linked_entity_type') $hasLinkedType = true;
                    if ($colName === 'linked_entity_id') $hasLinkedId = true;
                    if ($colName === 'qualification_status') $hasQualificationStatus = true;
                    if ($colName === 'priority_level') $hasPriorityLevel = true;
                    if ($colName === 'quick_note') $hasQuickNote = true;
                    if ($colName === 'tags_text') $hasTagsText = true;
                    if ($colName === 'contact_status') $hasContactStatus = true;
                    if ($colName === 'contact_channel') $hasContactChannel = true;
                    if ($colName === 'last_contacted_at') $hasLastContactedAt = true;
                    if ($colName === 'last_contact_note') $hasLastContactNote = true;
                }
                if (!$hasLinkedType) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN linked_entity_type TEXT DEFAULT ''");
                    $hasLinkedType = true;
                }
                if (!$hasLinkedId) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN linked_entity_id INTEGER DEFAULT 0");
                    $hasLinkedId = true;
                }
                if (!$hasQualificationStatus) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN qualification_status TEXT DEFAULT 'pendiente'");
                    $hasQualificationStatus = true;
                }
                if (!$hasPriorityLevel) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN priority_level TEXT DEFAULT 'media'");
                    $hasPriorityLevel = true;
                }
                if (!$hasQuickNote) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN quick_note TEXT DEFAULT ''");
                    $hasQuickNote = true;
                }
                if (!$hasTagsText) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN tags_text TEXT DEFAULT ''");
                    $hasTagsText = true;
                }
                if (!$hasContactStatus) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN contact_status TEXT DEFAULT 'pending'");
                    $hasContactStatus = true;
                }
                if (!$hasContactChannel) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN contact_channel TEXT DEFAULT ''");
                    $hasContactChannel = true;
                }
                if (!$hasLastContactedAt) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN last_contacted_at TEXT DEFAULT NULL");
                    $hasLastContactedAt = true;
                }
                if (!$hasLastContactNote) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN last_contact_note TEXT DEFAULT ''");
                    $hasLastContactNote = true;
                }
            } else {
                $colsStmt = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table");
                $colsStmt->execute([':table' => 'core_extraction_records']);
                foreach (($colsStmt ? $colsStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $colRow) {
                    $colName = strtolower((string) ($colRow['COLUMN_NAME'] ?? ''));
                    if ($colName === 'linked_entity_type') $hasLinkedType = true;
                    if ($colName === 'linked_entity_id') $hasLinkedId = true;
                    if ($colName === 'qualification_status') $hasQualificationStatus = true;
                    if ($colName === 'priority_level') $hasPriorityLevel = true;
                    if ($colName === 'quick_note') $hasQuickNote = true;
                    if ($colName === 'tags_text') $hasTagsText = true;
                    if ($colName === 'contact_status') $hasContactStatus = true;
                    if ($colName === 'contact_channel') $hasContactChannel = true;
                    if ($colName === 'last_contacted_at') $hasLastContactedAt = true;
                    if ($colName === 'last_contact_note') $hasLastContactNote = true;
                }
                if (!$hasLinkedType) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN linked_entity_type VARCHAR(30) NOT NULL DEFAULT ''");
                    $hasLinkedType = true;
                }
                if (!$hasLinkedId) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN linked_entity_id INT UNSIGNED NOT NULL DEFAULT 0");
                    $hasLinkedId = true;
                }
                if (!$hasQualificationStatus) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN qualification_status VARCHAR(30) NOT NULL DEFAULT 'pendiente'");
                    $hasQualificationStatus = true;
                }
                if (!$hasPriorityLevel) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN priority_level VARCHAR(20) NOT NULL DEFAULT 'media'");
                    $hasPriorityLevel = true;
                }
                if (!$hasQuickNote) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN quick_note TEXT NULL");
                    $hasQuickNote = true;
                }
                if (!$hasTagsText) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN tags_text TEXT NULL");
                    $hasTagsText = true;
                }
                if (!$hasContactStatus) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN contact_status VARCHAR(30) NOT NULL DEFAULT 'pending'");
                    $hasContactStatus = true;
                }
                if (!$hasContactChannel) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN contact_channel VARCHAR(30) NOT NULL DEFAULT ''");
                    $hasContactChannel = true;
                }
                if (!$hasLastContactedAt) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN last_contacted_at DATETIME NULL");
                    $hasLastContactedAt = true;
                }
                if (!$hasLastContactNote) {
                    $pdo->exec("ALTER TABLE core_extraction_records ADD COLUMN last_contact_note TEXT NULL");
                    $hasLastContactNote = true;
                }
            }

            if ($driver === 'sqlite') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS core_extraction_record_events (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        record_id INTEGER NOT NULL,
                        batch_id INTEGER NOT NULL DEFAULT 0,
                        event_type TEXT NOT NULL,
                        message TEXT NOT NULL,
                        actor_name TEXT NOT NULL DEFAULT '',
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                    )
                ");
            } else {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS core_extraction_record_events (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        record_id INT UNSIGNED NOT NULL,
                        batch_id INT UNSIGNED NOT NULL DEFAULT 0,
                        event_type VARCHAR(60) NOT NULL,
                        message VARCHAR(255) NOT NULL,
                        actor_name VARCHAR(190) NOT NULL DEFAULT '',
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        KEY idx_core_extraction_record_events_record (record_id),
                        KEY idx_core_extraction_record_events_batch (batch_id),
                        KEY idx_core_extraction_record_events_created (created_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }

            $extractionActorName = trim((string) (
                $_SESSION['staff_name']
                ?? $_SESSION['user_name']
                ?? $_SESSION['nombre']
                ?? $_SESSION['email']
                ?? $_SESSION['user_email']
                ?? 'Sistema'
            ));
            if ($extractionActorName === '') {
                $extractionActorName = 'Sistema';
            }
            $logExtractionEvent = static function (array $recordIds, string $eventType, string $message) use ($pdo, $driver, $extractionActorName): void {
                $recordIds = array_values(array_filter(array_map('intval', $recordIds), static fn(int $id): bool => $id > 0));
                if ($recordIds === []) {
                    return;
                }
                $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
                $lookup = $pdo->prepare("SELECT id, batch_id FROM core_extraction_records WHERE id IN ($placeholders)");
                $lookup->execute($recordIds);
                $rows = $lookup->fetchAll(PDO::FETCH_ASSOC) ?: [];
                if ($rows === []) {
                    return;
                }
                if ($driver === 'sqlite') {
                    $insert = $pdo->prepare("
                        INSERT INTO core_extraction_record_events (record_id, batch_id, event_type, message, actor_name, created_at)
                        VALUES (:record_id, :batch_id, :event_type, :message, :actor_name, CURRENT_TIMESTAMP)
                    ");
                } else {
                    $insert = $pdo->prepare("
                        INSERT INTO core_extraction_record_events (record_id, batch_id, event_type, message, actor_name, created_at)
                        VALUES (:record_id, :batch_id, :event_type, :message, :actor_name, NOW())
                    ");
                }
                foreach ($rows as $eventRow) {
                    $insert->execute([
                        ':record_id' => (int) ($eventRow['id'] ?? 0),
                        ':batch_id' => (int) ($eventRow['batch_id'] ?? 0),
                        ':event_type' => $eventType,
                        ':message' => $message,
                        ':actor_name' => $extractionActorName,
                    ]);
                }
            };

            if ($action === 'set_batch_status') {
                if ($batchId <= 0) {
                    throw new RuntimeException('Lote de extracción inválido.');
                }
                $status = strtolower(trim((string) ($_POST['status'] ?? '')));
                if (!in_array($status, ['received', 'reviewing', 'reviewed'], true)) {
                    throw new RuntimeException('Estado de lote inválido.');
                }
                $updateBatch = $pdo->prepare("
                    UPDATE core_extraction_batches
                    SET status = :status,
                        updated_at = " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . "
                    WHERE id = :id
                ");
                $updateBatch->execute([
                    ':status' => $status,
                    ':id' => $batchId,
                ]);
                $recordIdsStmt = $pdo->prepare("SELECT id FROM core_extraction_records WHERE batch_id = :batch_id");
                $recordIdsStmt->execute([':batch_id' => $batchId]);
                $batchRecordIds = array_map('intval', array_column($recordIdsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'id'));
                $logExtractionEvent($batchRecordIds, 'batch_status', 'Lote marcado como ' . $status . '.');
                $extracciones_action_result = ['ok' => true, 'message' => 'Estado del lote actualizado.'];
            }

            if ($action === 'set_record_status') {
                $status = strtolower(trim((string) ($_POST['status'] ?? '')));
                if (!in_array($status, ['pending_review', 'reviewed', 'discarded'], true)) {
                    throw new RuntimeException('Estado de extracción inválido.');
                }

                $update = $pdo->prepare("
                    UPDATE core_extraction_records
                    SET status = :status,
                        updated_at = " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . "
                    WHERE id = :id
                ");
                $update->execute([
                    ':status' => $status,
                    ':id' => $recordId,
                ]);
                if ($update->rowCount() <= 0) {
                    $existsStmt = $pdo->prepare('SELECT id FROM core_extraction_records WHERE id = :id LIMIT 1');
                    $existsStmt->execute([':id' => $recordId]);
                    if (!(int) $existsStmt->fetchColumn()) {
                        throw new RuntimeException('No se encontró el registro indicado.');
                    }
                }
                $statusMessageMap = [
                    'pending_review' => 'Registro devuelto a pendiente.',
                    'reviewed' => 'Registro marcado como revisado.',
                    'discarded' => 'Registro descartado correctamente.',
                ];
                $logExtractionEvent([$recordId], 'status', $statusMessageMap[$status] ?? 'Registro actualizado.');
                $extracciones_action_result = ['ok' => true, 'message' => $statusMessageMap[$status] ?? 'Registro actualizado.'];
            }

            if ($action === 'bulk_set_record_status') {
                $recordIds = array_values(array_filter(array_map('intval', (array) ($_POST['record_ids'] ?? [])), static fn(int $id): bool => $id > 0));
                if ($recordIds === []) {
                    throw new RuntimeException('No se han seleccionado registros.');
                }
                $status = strtolower(trim((string) ($_POST['status'] ?? '')));
                if (!in_array($status, ['pending_review', 'reviewed', 'discarded'], true)) {
                    throw new RuntimeException('Estado de extracción inválido.');
                }
                $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
                $sql = "
                    UPDATE core_extraction_records
                    SET status = ?,
                        updated_at = " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . "
                    WHERE id IN ($placeholders)
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_merge([$status], $recordIds));
                $extracciones_action_result = [
                    'ok' => true,
                    'message' => 'Selección actualizada.',
                    'status' => $status,
                    'record_ids' => $recordIds,
                ];
                $logExtractionEvent($recordIds, 'status_bulk', 'Selección actualizada a ' . $status . '.');
            }

            if ($action === 'set_qualification') {
                $qualificationStatus = strtolower(trim((string) ($_POST['qualification_status'] ?? '')));
                $allowedQualificationStatuses = ['pendiente', 'interesante', 'prioritario', 'listo_lead'];
                if (!in_array($qualificationStatus, $allowedQualificationStatuses, true)) {
                    throw new RuntimeException('Estado de curación inválido.');
                }

                $update = $pdo->prepare("
                    UPDATE core_extraction_records
                    SET qualification_status = :qualification_status,
                        updated_at = " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . "
                    WHERE id = :id
                ");
                $update->execute([
                    ':qualification_status' => $qualificationStatus,
                    ':id' => $recordId,
                ]);
                $logExtractionEvent([$recordId], 'qualification', 'Curación actualizada a ' . $qualificationStatus . '.');
                $extracciones_action_result = ['ok' => true, 'message' => 'Curación actualizada.'];
            }

            if ($action === 'set_priority') {
                $priorityLevel = strtolower(trim((string) ($_POST['priority_level'] ?? '')));
                $allowedPriorityLevels = ['baja', 'media', 'alta'];
                if (!in_array($priorityLevel, $allowedPriorityLevels, true)) {
                    throw new RuntimeException('Prioridad inválida.');
                }

                $update = $pdo->prepare("
                    UPDATE core_extraction_records
                    SET priority_level = :priority_level,
                        updated_at = " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . "
                    WHERE id = :id
                ");
                $update->execute([
                    ':priority_level' => $priorityLevel,
                    ':id' => $recordId,
                ]);
                $logExtractionEvent([$recordId], 'priority', 'Prioridad actualizada a ' . $priorityLevel . '.');
                $extracciones_action_result = ['ok' => true, 'message' => 'Prioridad actualizada.'];
            }

            if ($action === 'save_quick_note') {
                $quickNote = trim((string) ($_POST['quick_note'] ?? ''));
                if (function_exists('mb_substr')) {
                    $quickNote = mb_substr($quickNote, 0, 1000);
                } else {
                    $quickNote = substr($quickNote, 0, 1000);
                }

                $update = $pdo->prepare("
                    UPDATE core_extraction_records
                    SET quick_note = :quick_note,
                        updated_at = " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . "
                    WHERE id = :id
                ");
                $update->execute([
                    ':quick_note' => $quickNote,
                    ':id' => $recordId,
                ]);
                $logExtractionEvent([$recordId], 'note', $quickNote !== '' ? 'Nota rápida actualizada.' : 'Nota rápida eliminada.');
                $extracciones_action_result = ['ok' => true, 'message' => 'Nota rápida guardada.', 'quick_note' => $quickNote];
            }

            if ($action === 'update_record_meta') {
                $qualificationStatus = strtolower(trim((string) ($_POST['qualification_status'] ?? 'pendiente')));
                $priorityLevel = strtolower(trim((string) ($_POST['priority_level'] ?? 'media')));
                $contactStatus = strtolower(trim((string) ($_POST['contact_status'] ?? 'pending')));
                $contactChannel = strtolower(trim((string) ($_POST['contact_channel'] ?? 'manual')));
                $quickNote = trim((string) ($_POST['quick_note'] ?? ''));
                $tagsText = trim((string) ($_POST['tags_text'] ?? ''));
                $lastContactNote = trim((string) ($_POST['last_contact_note'] ?? ''));
                $allowedQualificationStatuses = ['pendiente', 'interesante', 'prioritario', 'listo_lead'];
                $allowedPriorityLevels = ['baja', 'media', 'alta'];
                $allowedContactStatuses = ['pending', 'contacted', 'replied', 'bounced', 'do_not_contact'];
                if (!in_array($qualificationStatus, $allowedQualificationStatuses, true)) {
                    throw new RuntimeException('Estado de curación inválido.');
                }
                if (!in_array($priorityLevel, $allowedPriorityLevels, true)) {
                    throw new RuntimeException('Prioridad inválida.');
                }
                if (!in_array($contactStatus, $allowedContactStatuses, true)) {
                    throw new RuntimeException('Estado de contacto inválido.');
                }
                if (function_exists('mb_substr')) {
                    $quickNote = mb_substr($quickNote, 0, 1000);
                    $tagsText = mb_substr($tagsText, 0, 500);
                    $lastContactNote = mb_substr($lastContactNote, 0, 1000);
                } else {
                    $quickNote = substr($quickNote, 0, 1000);
                    $tagsText = substr($tagsText, 0, 500);
                    $lastContactNote = substr($lastContactNote, 0, 1000);
                }
                $tagsText = implode(', ', array_values(array_filter(array_unique(array_map(static function (string $tag): string {
                    return trim($tag);
                }, preg_split('/,/', $tagsText) ?: [])))));

                $update = $pdo->prepare("
                    UPDATE core_extraction_records
                    SET qualification_status = :qualification_status,
                        priority_level = :priority_level,
                        contact_status = :contact_status,
                        contact_channel = :contact_channel,
                        last_contacted_at = CASE WHEN :contact_status = 'pending' THEN last_contacted_at ELSE " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . " END,
                        last_contact_note = :last_contact_note,
                        quick_note = :quick_note,
                        tags_text = :tags_text,
                        updated_at = " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . "
                    WHERE id = :id
                ");
                $update->execute([
                    ':qualification_status' => $qualificationStatus,
                    ':priority_level' => $priorityLevel,
                    ':contact_status' => $contactStatus,
                    ':contact_channel' => $contactChannel,
                    ':last_contact_note' => $lastContactNote,
                    ':quick_note' => $quickNote,
                    ':tags_text' => $tagsText,
                    ':id' => $recordId,
                ]);
                $extracciones_action_result = [
                    'ok' => true,
                    'message' => 'Ficha de prospección actualizada.',
                    'qualification_status' => $qualificationStatus,
                    'priority_level' => $priorityLevel,
                    'contact_status' => $contactStatus,
                    'contact_channel' => $contactChannel,
                    'last_contact_note' => $lastContactNote,
                    'last_contacted_at' => $contactStatus === 'pending' ? '' : date('Y-m-d H:i:s'),
                    'quick_note' => $quickNote,
                    'tags_text' => $tagsText,
                ];
                $logExtractionEvent([$recordId], 'meta', 'Ficha de prospección actualizada.');
            }

            if ($action === 'bulk_update_meta') {
                $recordIds = array_values(array_filter(array_map('intval', (array) ($_POST['record_ids'] ?? [])), static fn(int $id): bool => $id > 0));
                if ($recordIds === []) {
                    throw new RuntimeException('No se han seleccionado registros.');
                }
                $qualificationStatus = strtolower(trim((string) ($_POST['qualification_status'] ?? '')));
                $priorityLevel = strtolower(trim((string) ($_POST['priority_level'] ?? '')));
                $contactStatus = strtolower(trim((string) ($_POST['contact_status'] ?? '')));
                $contactChannel = strtolower(trim((string) ($_POST['contact_channel'] ?? 'manual')));
                $lastContactNote = trim((string) ($_POST['last_contact_note'] ?? ''));
                $tagsText = trim((string) ($_POST['tags_text'] ?? ''));
                $allowedQualificationStatuses = ['pendiente', 'interesante', 'prioritario', 'listo_lead'];
                $allowedPriorityLevels = ['baja', 'media', 'alta'];
                $allowedContactStatuses = ['pending', 'contacted', 'replied', 'bounced', 'do_not_contact'];
                if ($qualificationStatus !== '' && !in_array($qualificationStatus, $allowedQualificationStatuses, true)) {
                    throw new RuntimeException('Estado de curación inválido.');
                }
                if ($priorityLevel !== '' && !in_array($priorityLevel, $allowedPriorityLevels, true)) {
                    throw new RuntimeException('Prioridad inválida.');
                }
                if ($contactStatus !== '' && !in_array($contactStatus, $allowedContactStatuses, true)) {
                    throw new RuntimeException('Estado de contacto inválido.');
                }
                if (function_exists('mb_substr')) {
                    $tagsText = mb_substr($tagsText, 0, 500);
                    $lastContactNote = mb_substr($lastContactNote, 0, 1000);
                } else {
                    $tagsText = substr($tagsText, 0, 500);
                    $lastContactNote = substr($lastContactNote, 0, 1000);
                }
                $tagsText = implode(', ', array_values(array_filter(array_unique(array_map(static function (string $tag): string {
                    return trim($tag);
                }, preg_split('/,/', $tagsText) ?: [])))));

                $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
                $selectStmt = $pdo->prepare("SELECT id, tags_text FROM core_extraction_records WHERE id IN ($placeholders)");
                $selectStmt->execute($recordIds);
                $rows = $selectStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $row) {
                    $setParts = [];
                    $params = [':id' => (int) ($row['id'] ?? 0)];
                    if ($qualificationStatus !== '') {
                        $setParts[] = 'qualification_status = :qualification_status';
                        $params[':qualification_status'] = $qualificationStatus;
                    }
                    if ($priorityLevel !== '') {
                        $setParts[] = 'priority_level = :priority_level';
                        $params[':priority_level'] = $priorityLevel;
                    }
                    if ($contactStatus !== '') {
                        $setParts[] = 'contact_status = :contact_status';
                        $params[':contact_status'] = $contactStatus;
                        $setParts[] = 'contact_channel = :contact_channel';
                        $params[':contact_channel'] = $contactChannel;
                        $setParts[] = "last_contacted_at = CASE WHEN :contact_status = 'pending' THEN last_contacted_at ELSE " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . " END";
                        $setParts[] = 'last_contact_note = :last_contact_note';
                        $params[':last_contact_note'] = $lastContactNote;
                    }
                    if ($tagsText !== '') {
                        $currentTags = trim((string) ($row['tags_text'] ?? ''));
                        $mergedTags = array_filter(array_unique(array_map('trim', array_merge(
                            preg_split('/,/', $currentTags) ?: [],
                            preg_split('/,/', $tagsText) ?: []
                        ))));
                        $setParts[] = 'tags_text = :tags_text';
                        $params[':tags_text'] = implode(', ', $mergedTags);
                    }
                    if ($setParts === []) {
                        continue;
                    }
                    $setParts[] = 'updated_at = ' . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()');
                    $stmt = $pdo->prepare("UPDATE core_extraction_records SET " . implode(', ', $setParts) . " WHERE id = :id");
                    $stmt->execute($params);
                }
                $extracciones_action_result = [
                    'ok' => true,
                    'message' => 'Selección enriquecida.',
                    'record_ids' => $recordIds,
                    'qualification_status' => $qualificationStatus,
                    'priority_level' => $priorityLevel,
                    'contact_status' => $contactStatus,
                    'contact_channel' => $contactChannel,
                    'last_contact_note' => $lastContactNote,
                    'last_contacted_at' => $contactStatus !== '' && $contactStatus !== 'pending' ? date('Y-m-d H:i:s') : '',
                    'tags_text' => $tagsText,
                ];
                $logExtractionEvent($recordIds, 'meta_bulk', 'Selección enriquecida en bloque.');
            }

            if ($action === 'create_prospect') {
                if (!$gestor_modulos->tienePermiso('crm_core', 'prospectos.crear', $current_group_id)) {
                    throw new RuntimeException('No tienes permisos para crear leads desde extracciones.');
                }

                $selectSql = "
                    SELECT r.id, r.batch_id, r.business_name, r.address, r.website, r.phone_number, r.introduction, r.emails_json, r.status,
                           r.qualification_status, r.priority_level, r.quick_note, r.tags_text,
                           r.linked_entity_type, r.linked_entity_id,
                           b.batch_name, b.query_text
                    FROM core_extraction_records r
                    INNER JOIN core_extraction_batches b ON b.id = r.batch_id
                    WHERE r.id = :id
                    LIMIT 1
                ";
                $recordStmt = $pdo->prepare($selectSql);
                $recordStmt->execute([':id' => $recordId]);
                $record = $recordStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                if (!$record) {
                    throw new RuntimeException('No se encontró la extracción indicada.');
                }
                if ((string) ($record['linked_entity_type'] ?? '') === 'prospect' && (int) ($record['linked_entity_id'] ?? 0) > 0) {
                    throw new RuntimeException('Esta extracción ya fue convertida a lead.');
                }

                $emails = json_decode((string) ($record['emails_json'] ?? '[]'), true);
                if (!is_array($emails)) $emails = [];
                $primaryEmail = '';
                foreach ($emails as $candidateEmail) {
                    $candidateEmail = strtolower(trim((string) $candidateEmail));
                    if ($candidateEmail !== '') {
                        $primaryEmail = $candidateEmail;
                        break;
                    }
                }
                $phone = trim((string) ($record['phone_number'] ?? ''));

                $existingEntity = null;
                if ($primaryEmail !== '') {
                    $prospectByEmailStmt = $pdo->prepare("SELECT id, name FROM prospects WHERE LOWER(email) = :email LIMIT 1");
                    $prospectByEmailStmt->execute([':email' => $primaryEmail]);
                    $row = $prospectByEmailStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($row) {
                        $existingEntity = ['type' => 'prospect', 'id' => (int) $row['id'], 'name' => (string) ($row['name'] ?? '')];
                    }
                    if (!$existingEntity) {
                        $clientByEmailStmt = $pdo->prepare("SELECT id, name FROM clients WHERE LOWER(email) = :email LIMIT 1");
                        $clientByEmailStmt->execute([':email' => $primaryEmail]);
                        $row = $clientByEmailStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                        if ($row) {
                            $existingEntity = ['type' => 'client', 'id' => (int) $row['id'], 'name' => (string) ($row['name'] ?? '')];
                        }
                    }
                }
                if (!$existingEntity && $phone !== '') {
                    $prospectByPhoneStmt = $pdo->prepare("SELECT id, name FROM prospects WHERE phone = :phone LIMIT 1");
                    $prospectByPhoneStmt->execute([':phone' => $phone]);
                    $row = $prospectByPhoneStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($row) {
                        $existingEntity = ['type' => 'prospect', 'id' => (int) $row['id'], 'name' => (string) ($row['name'] ?? '')];
                    }
                    if (!$existingEntity) {
                        $clientByPhoneStmt = $pdo->prepare("SELECT id, name FROM clients WHERE phone = :phone LIMIT 1");
                        $clientByPhoneStmt->execute([':phone' => $phone]);
                        $row = $clientByPhoneStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                        if ($row) {
                            $existingEntity = ['type' => 'client', 'id' => (int) $row['id'], 'name' => (string) ($row['name'] ?? '')];
                        }
                    }
                }
                if ($existingEntity) {
                    $entityLabel = $existingEntity['type'] === 'client' ? 'cliente' : 'lead';
                    throw new RuntimeException('Ya existe un ' . $entityLabel . ' con el mismo email o teléfono.');
                }

                $notesParts = [];
                $queryText = trim((string) ($record['query_text'] ?? ''));
                $batchName = trim((string) ($record['batch_name'] ?? ''));
                $website = trim((string) ($record['website'] ?? ''));
                $address = trim((string) ($record['address'] ?? ''));
                $intro = trim((string) ($record['introduction'] ?? ''));
                $quickNote = trim((string) ($record['quick_note'] ?? ''));
                $qualificationStatus = trim((string) ($record['qualification_status'] ?? ''));
                $priorityLevel = trim((string) ($record['priority_level'] ?? ''));
                $tagsText = trim((string) ($record['tags_text'] ?? ''));
                if ($batchName !== '') $notesParts[] = 'Lote de extracción: ' . $batchName;
                if ($queryText !== '') $notesParts[] = 'Búsqueda origen: ' . $queryText;
                if ($qualificationStatus !== '') $notesParts[] = 'Curación: ' . $qualificationStatus;
                if ($priorityLevel !== '') $notesParts[] = 'Prioridad: ' . $priorityLevel;
                if ($tagsText !== '') $notesParts[] = 'Etiquetas: ' . $tagsText;
                if ($website !== '') $notesParts[] = 'Sitio web: ' . $website;
                if ($address !== '') $notesParts[] = 'Dirección: ' . $address;
                if ($quickNote !== '') $notesParts[] = "Nota rápida:\n" . $quickNote;
                if ($intro !== '') $notesParts[] = "Introducción de extracción:\n" . $intro;
                $notes = implode("\n\n", $notesParts);

                $insertProspect = $pdo->prepare("
                    INSERT INTO prospects (
                        name, prospect_type, status, source, email, phone, address, notes, created_at
                    ) VALUES (
                        :name, :prospect_type, :status, :source, :email, :phone, :address, :notes,
                        " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . "
                    )
                ");
                $insertProspect->execute([
                    ':name' => trim((string) ($record['business_name'] ?? 'Lead sin nombre')),
                    ':prospect_type' => 'empresa',
                    ':status' => 'nuevo',
                    ':source' => 'extracciones',
                    ':email' => $primaryEmail !== '' ? $primaryEmail : null,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':address' => $address !== '' ? $address : null,
                    ':notes' => $notes !== '' ? $notes : null,
                ]);
                $newProspectId = (int) $pdo->lastInsertId();

                $linkUpdate = $pdo->prepare("
                    UPDATE core_extraction_records
                    SET status = 'reviewed',
                        qualification_status = CASE
                            WHEN qualification_status = 'pendiente' OR qualification_status = '' THEN 'listo_lead'
                            ELSE qualification_status
                        END,
                        linked_entity_type = 'prospect',
                        linked_entity_id = :linked_entity_id,
                        updated_at = " . ($driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()') . "
                    WHERE id = :id
                ");
                $linkUpdate->execute([
                    ':linked_entity_id' => $newProspectId,
                    ':id' => $recordId,
                ]);
                $logExtractionEvent([$recordId], 'lead_created', 'Registro convertido a lead #' . $newProspectId . '.');

                $extracciones_action_result = [
                    'ok' => true,
                    'message' => 'Lead creado desde extracción.',
                    'linked_entity_type' => 'prospect',
                    'linked_entity_id' => $newProspectId,
                    'status' => 'reviewed',
                ];
            }
        } catch (Throwable $e) {
            $extracciones_action_result = ['ok' => false, 'error' => $e->getMessage()];
        }
        if ($isExtraccionesAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($extracciones_action_result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }
}

// Si es una petición de HTMX, devolvemos solo el fragmento
if (isset($_SERVER['HTTP_HX_REQUEST']) || $isDirectDownloadRequest) {
    if (!$view_info || !$view_path || !file_exists($view_path)) {
        crm_error_render(404, ['code' => 'view_not_found']);
    }

    if (!($view_info['enabled'] ?? false)) {
        http_response_code(403);
        echo "
        <div class='flex flex-col items-center justify-center py-20 text-center animate-in fade-in duration-500'>
            <div class='w-16 h-16 bg-neutral rounded-xs flex items-center justify-center text-secondary border border-secondary/10 mb-6'>
                <svg class='w-8 h-8' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M12 8v4m0 4h.01M4.93 19h14.14c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.2 16c-.77 1.33.19 3 1.73 3z'></path></svg>
            </div>
            <h2 class='text-2xl font-display font-bold text-primary uppercase mb-2 tracking-tight'>Módulo inactivo</h2>
            <p class='text-secondary label-mono text-[10px] max-w-xs'>La vista '{$view}' pertenece a un módulo desactivado.</p>
            <button hx-get='router.php?view=modulos' hx-target='#main-content' class='mt-8 label-mono text-[10px] text-tertiary font-bold border-b border-tertiary/20 hover:border-tertiary transition-all'>IR A GESTIÓN DE MÓDULOS</button>
        </div>";
        exit;
    }

    if (!($view_info['allowed'] ?? false)) {
        http_response_code(403);
        echo "
        <div class='flex flex-col items-center justify-center py-20 text-center animate-in fade-in duration-500'>
            <div class='w-16 h-16 bg-neutral rounded-xs flex items-center justify-center text-secondary border border-secondary/10 mb-6'>
                <svg class='w-8 h-8' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M12 11c0-1.657 1.343-3 3-3h4v10H7V8h4c1.657 0 3 1.343 3 3v0zM5 6h14'></path></svg>
            </div>
            <h2 class='text-2xl font-display font-bold text-primary uppercase mb-2 tracking-tight'>Acceso no permitido</h2>
            <p class='text-secondary label-mono text-[10px] max-w-xs'>Tu grupo actual no tiene permiso para la vista '{$view}'.</p>
        </div>";
        exit;
    }

    $isDirectCoreView = isset($direct_core_views[$view]);
    $hasDirectViewPermission = $isDirectCoreView
        ? (bool) ($view_info['allowed'] ?? false)
        : $gestor_modulos->tienePermisoVista($view, $current_group_id);
    if ($view === 'configuracion_modulos' && $configModulesRuntimeAccess) {
        $hasDirectViewPermission = true;
    }
    if (!$hasDirectViewPermission) {
        http_response_code(403);
        echo "
        <div class='flex flex-col items-center justify-center py-20 text-center animate-in fade-in duration-500'>
            <div class='w-16 h-16 bg-neutral rounded-xs flex items-center justify-center text-secondary border border-secondary/10 mb-6'>
                <svg class='w-8 h-8' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M12 11c0-1.657 1.343-3 3-3h4v10H7V8h4c1.657 0 3 1.343 3 3v0zM5 6h14'></path></svg>
            </div>
            <h2 class='text-2xl font-display font-bold text-primary uppercase mb-2 tracking-tight'>Permiso insuficiente</h2>
            <p class='text-secondary label-mono text-[10px] max-w-xs'>Tu grupo no puede visualizar '{$view}'.</p>
        </div>";
        exit;
    }

    $permissionEditorDomain = strtolower(trim((string) ($_GET['permission_domain'] ?? '')));
    $permissionEditorKey = strtolower(trim((string) ($_GET['permission_key'] ?? '')));
    if (
        in_array($view, ['grupos', 'configuracion_grupos'], true)
        && strtolower(trim((string) ($_GET['modal'] ?? ''))) === 'permission_editor'
        && (int) ($_GET['group_id'] ?? 0) > 0
        && ($permissionEditorDomain !== '' || $permissionEditorKey !== '')
    ) {
        header('HX-Retarget: #group-permission-modal-container');
        header('HX-Reswap: innerHTML');
        $permission_editor_group_id = (int) $_GET['group_id'];
        $permission_editor_slug = strtolower(trim((string) ($_GET['permission_module'] ?? 'crm_core')));
        $permission_editor_key = $permissionEditorKey;
        $permission_editor_domain = $permissionEditorDomain;
        include __DIR__ . '/views/partials/grupo_permiso_editor.php';
        exit;
    }

    if (file_exists($view_path)) {
        try {
            include $view_path;
        } catch (Throwable $exception) {
            if (($view_info['slug'] ?? 'crm_core') !== 'crm_core') {
                ModuleRuntimeDiagnostics::record((string) $view_info['slug'], 'view', $view_path, $exception);
                error_log('[module.view.' . $view_info['slug'] . '] ' . $exception->getMessage());
            }
            http_response_code(500);
            echo '<div class="p-6 text-red-600">No se pudo cargar la vista del módulo.</div>';
        }
    } else {
        crm_error_render(404, ['code' => 'view_not_found']);
        echo "
        <div class='flex flex-col items-center justify-center py-20 text-center animate-in fade-in duration-500'>
            <div class='w-16 h-16 bg-neutral rounded-xs flex items-center justify-center text-secondary border border-secondary/10 mb-6'>
                <svg class='w-8 h-8' fill='none' stroke='currentColor' viewBox='0 0 24 24'><path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M9.172 9.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'></path></svg>
            </div>
            <h2 class='text-2xl font-display font-bold text-primary uppercase mb-2 tracking-tight'>Error del sistema: 404</h2>
            <p class='text-secondary label-mono text-[10px] max-w-xs'>No se encontró el nodo '{$view}' en la arquitectura actual.</p>
            <button onclick='window.location.reload()' class='mt-8 label-mono text-[10px] text-tertiary font-bold border-b border-tertiary/20 hover:border-tertiary transition-all'>REINICIAR INTERFAZ</button>
        </div>";
    }
} else {
    // Si se accede directamente, redirigimos al panel staff
    header('Location: ' . app_path('admin.php'));
    exit;
}
