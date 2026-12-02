<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// views/configuracion_api.php
if (!class_exists(\App\Api\Settings::class)) {
    require_once __DIR__ . '/../api/Settings.php';
}
if (!class_exists(\App\Api\Auth::class)) {
    require_once __DIR__ . '/../api/Auth.php';
}
if (!class_exists(\App\Modulos\Developer\McpClientCatalog::class)) {
    require_once __DIR__ . '/../src/Modulos/Developer/McpClientCatalog.php';
}
if (!class_exists(\App\Modulos\Developer\PublicContractCatalog::class)) {
    require_once __DIR__ . '/../src/Modulos/Developer/McpPublicContract.php';
    require_once __DIR__ . '/../src/Modulos/Developer/PublicContractCatalog.php';
}
if (!class_exists(\App\Integration\IntegrationRateLimiter::class)) {
    require_once __DIR__ . '/../src/Integration/IntegrationRateLimiter.php';
}
if (!class_exists(\App\Webhook\WebhookDispatcher::class)) {
    require_once __DIR__ . '/../src/Webhook/WebhookDispatcher.php';
}
if (!class_exists(\App\Webhook\CoreWebhookService::class)) {
    require_once __DIR__ . '/../src/Webhook/CoreWebhookService.php';
}
require_once __DIR__ . '/partials/config_ui.php';

$buildConfigApiRouterUrl = static function (array $overrides = []): string {
    $params = [
        'view' => 'configuracion_api',
        'api_keys_page' => max(1, (int) ($_GET['api_keys_page'] ?? 1)),
        'api_keys_limit' => max(10, min(100, (int) ($_GET['api_keys_limit'] ?? 25))),
        'webhooks_page' => max(1, (int) ($_GET['webhooks_page'] ?? 1)),
        'webhooks_limit' => max(5, min(100, (int) ($_GET['webhooks_limit'] ?? 15))),
        'inb_log_status' => trim((string) ($_GET['inb_log_status'] ?? '')),
        'inb_log_event' => trim((string) ($_GET['inb_log_event'] ?? '')),
        'inb_log_mapping_id' => max(0, (int) ($_GET['inb_log_mapping_id'] ?? 0)),
        'inb_log_page' => max(1, (int) ($_GET['inb_log_page'] ?? 1)),
        'inb_log_limit' => max(10, min(200, (int) ($_GET['inb_log_limit'] ?? 25))),
    ];
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') {
            unset($params[$key]);
            continue;
        }
        $params[$key] = $value;
    }
    return 'router.php?' . http_build_query($params);
};

$api_flash = null;
$api_new_key = null; // clave generada recién, sólo se muestra una vez
$inbound_test_result = null;
$api_settings = \App\Api\Settings::load($pdo);
$extractions_integration = \App\Api\Settings::loadExtractionIntegration($pdo);
$extractions_demo_workflow = '';
$extractions_integration_logs = [];
if (!function_exists('extractions_integration_base_url')) {
    function extractions_integration_base_url(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return '';
        }
        return $scheme . '://' . $host . rtrim(app_base_path(), '/');
    }
}
if (!function_exists('extractions_workflow_template_build')) {
    function extractions_workflow_template_build(string $baseUrl, string $keyPlaceholder = '{{API_KEY}}'): string
    {
        $templatePath = __DIR__ . '/../app_scrapper/n8n_extracciones_demo_template.json';
        $raw = is_file($templatePath) ? (string) file_get_contents($templatePath) : '';
        if ($raw === '') {
            return '';
        }
        return str_replace(
            ['{{CRM_BASE_URL}}', '{{API_KEY}}'],
            [rtrim($baseUrl, '/'), $keyPlaceholder],
            $raw
        );
    }
}

$apiSectionPerms = [
    'general' => false,
    'automation' => false,
    'keys' => false,
    'webhooks' => false,
    'inbound' => false,
    'salud' => false,
    'referencia' => false,
    'mcp' => false,
];
$apiHasLegacyViewPermission = true;
if (isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
    $gid = isset($current_group_id) ? (int) $current_group_id : null;
    $apiHasLegacyViewPermission = (bool) $gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver', $gid);
    $apiSectionPerms['general'] = (bool) $gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver_general', $gid);
    $apiSectionPerms['automation'] = $apiSectionPerms['general'];
    $apiSectionPerms['keys'] = (bool) $gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver_keys', $gid);
    $apiSectionPerms['webhooks'] = (bool) $gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver_webhooks', $gid);
    $apiSectionPerms['inbound'] = (bool) $gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver_inbound', $gid);
    $apiSectionPerms['salud'] = (bool) $gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver_salud', $gid);
    $apiSectionPerms['referencia'] = (bool) $gestor_modulos->tienePermiso('crm_core', 'configuracion_api.ver_referencia', $gid);
}
$hasAnyFineGrainedApiPerm = in_array(true, array_values($apiSectionPerms), true);
if (!$hasAnyFineGrainedApiPerm && $apiHasLegacyViewPermission) {
    foreach (array_keys($apiSectionPerms) as $permKey) {
        $apiSectionPerms[$permKey] = true;
    }
}
if (!$apiHasLegacyViewPermission && !$hasAnyFineGrainedApiPerm) {
    foreach (array_keys($apiSectionPerms) as $permKey) {
        $apiSectionPerms[$permKey] = false;
    }
}
$apiSectionPerms['mcp'] = $apiSectionPerms['keys'];

if (!function_exists('inbound_apply_rules_local')) {
    function inbound_apply_rules_local(array $mapped, array $rules): array
    {
        foreach ($rules as $field => $rule) {
            $field = trim((string) $field);
            $rule = strtolower(trim((string) $rule));
            if ($field === '' || !array_key_exists($field, $mapped)) {
                continue;
            }
            $text = trim((string) $mapped[$field]);
            if ($rule === 'trim') {
                $mapped[$field] = $text;
            } elseif ($rule === 'lower') {
                $mapped[$field] = mb_strtolower($text, 'UTF-8');
            } elseif ($rule === 'upper') {
                $mapped[$field] = mb_strtoupper($text, 'UTF-8');
            } elseif ($rule === 'phone_digits') {
                $mapped[$field] = preg_replace('/\D+/', '', $text) ?? '';
            } elseif ($rule === 'date_to_datetime') {
                $ts = strtotime($text);
                if ($ts !== false) {
                    $mapped[$field] = date('Y-m-d H:i:s', $ts);
                }
            }
        }
        return $mapped;
    }
}

if (!function_exists('inbound_allowed_local_fields_local')) {
    function inbound_allowed_local_fields_local(string $target): array
    {
        return match ($target) {
            'client' => ['name', 'email', 'phone', 'company', 'lead_source', 'lead_notes'],
            'task' => ['title', 'description', 'status', 'priority', 'assigned_to'],
            default => ['name', 'email', 'phone', 'company', 'source', 'notes'],
        };
    }
}

if (!function_exists('inbound_normalize_field_map_local')) {
    function inbound_normalize_field_map_local(string $target, array $fieldMap): array
    {
        $allowedLocal = inbound_allowed_local_fields_local($target);
        $normalized = [];
        foreach ($fieldMap as $sourceField => $localField) {
            $sourceField = trim((string) $sourceField);
            $localField = trim((string) $localField);
            if ($sourceField === '' || $localField === '' || !in_array($localField, $allowedLocal, true)) {
                continue;
            }
            $normalized[$sourceField] = $localField;
        }
        return $normalized;
    }
}

if (!function_exists('webhook_filter_allowed_events_local')) {
    function webhook_filter_allowed_events_local(array $events): array
    {
        $allowed = array_keys(\App\Webhook\CoreWebhookService::eventLabels());
        $filtered = [];
        foreach ($events as $event) {
            $event = trim((string) $event);
            if ($event === '' || !in_array($event, $allowed, true)) {
                continue;
            }
            $filtered[$event] = $event;
        }
        return array_values($filtered);
    }
}

$apiKeysPage = max(1, (int) ($_GET['api_keys_page'] ?? 1));
$apiKeysLimit = max(10, min(100, (int) ($_GET['api_keys_limit'] ?? 25)));
$webhooksPage = max(1, (int) ($_GET['webhooks_page'] ?? 1));
$webhooksLimit = max(5, min(100, (int) ($_GET['webhooks_limit'] ?? 15)));
$inboundLogsPage = max(1, (int) ($_GET['inb_log_page'] ?? 1));
$inboundLogsLimit = max(10, min(200, (int) ($_GET['inb_log_limit'] ?? 25)));

// Procesar acciones POST
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $exportKind = strtolower(trim((string) ($_GET['export'] ?? '')));
    if (in_array($exportKind, ['api_keys', 'webhooks', 'inbound_logs'], true)) {
        $rows = [];
        $filename = 'export.csv';
        if ($exportKind === 'api_keys') {
            $stmt = $pdo->prepare("
                SELECT id, name, scopes, is_active, last_used_at, expires_at, created_at, requests_count, last_ip, rate_limit_per_min, rotation_interval_days, rotate_after_at
                FROM api_keys
                WHERE user_id = :uid
                ORDER BY created_at DESC
            ");
            $stmt->execute([':uid' => $current_user_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $filename = 'api_keys_' . date('Ymd_His') . '.csv';
        } elseif ($exportKind === 'webhooks') {
            $stmt = $pdo->prepare("
                SELECT id, name, url, events, is_active, last_triggered_at, created_at, consecutive_failures, suspended_until, last_failure_at, last_error
                FROM webhook_endpoints
                WHERE created_by = :uid
                ORDER BY created_at DESC
            ");
            $stmt->execute([':uid' => $current_user_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $filename = 'webhooks_' . date('Ymd_His') . '.csv';
        } else {
            $where = ['m.created_by = :uid'];
            $params = [':uid' => $current_user_id];
            $status = trim((string) ($_GET['inb_log_status'] ?? ''));
            $event = trim((string) ($_GET['inb_log_event'] ?? ''));
            $mappingId = max(0, (int) ($_GET['inb_log_mapping_id'] ?? 0));
            if ($status !== '' && in_array($status, ['processed', 'failed', 'ignored'], true)) {
                $where[] = 'l.status = :status';
                $params[':status'] = $status;
            }
            if ($event !== '') {
                $where[] = 'l.event_name LIKE :event_name';
                $params[':event_name'] = '%' . $event . '%';
            }
            if ($mappingId > 0) {
                $where[] = 'l.mapping_id = :mapping_id';
                $params[':mapping_id'] = $mappingId;
            }
            $stmt = $pdo->prepare("
                SELECT l.id, l.mapping_id, l.event_name, l.status, l.message, l.idempotency_key, l.payload_hash, l.created_entity_type, l.created_entity_id, l.created_at,
                       m.name AS mapping_name
                FROM inbound_events_log l
                LEFT JOIN webhook_inbound_mappings m ON m.id = l.mapping_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY l.id DESC
                LIMIT 5000
            ");
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $filename = 'inbound_logs_' . date('Ymd_His') . '.csv';
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'wb');
        if ($out !== false) {
            fwrite($out, "\xEF\xBB\xBF");
            if ($rows !== []) {
                fputcsv($out, array_keys((array) $rows[0]), ';');
                foreach ($rows as $row) {
                    fputcsv($out, array_map(static fn($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $row), ';');
                }
            }
            fclose($out);
        }
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['_action'] ?? '');
    $postActionSectionMap = [
        'create_api_key' => 'keys',
        'update_api_key' => 'keys',
        'revoke_api_key' => 'keys',
        'delete_api_key' => 'keys',
        'save_api_settings' => 'general',
        'save_extractions_integration' => 'automation',
        'save_integration_rate_limit' => 'general',
        'create_webhook' => 'webhooks',
        'update_webhook' => 'webhooks',
        'test_webhook' => 'webhooks',
        'delete_webhook' => 'webhooks',
        'create_inbound_mapping' => 'inbound',
        'update_inbound_mapping' => 'inbound',
        'delete_inbound_mapping' => 'inbound',
        'test_inbound_mapping' => 'inbound',
        'cleanup_inbound_sandbox' => 'inbound',
    ];
    $requiredSection = $postActionSectionMap[$action] ?? '';
    if ($requiredSection !== '' && empty($apiSectionPerms[$requiredSection])) {
        $api_flash = ['ok' => false, 'msg' => 'No tienes permisos para esta sección de API & Webhooks.'];
        $action = '__denied__';
    }

    if ($action === 'create_api_key') {
        $keyName = trim($_POST['key_name'] ?? '');
        $scopes  = array_values(array_filter($_POST['scopes'] ?? []));
        $expires = trim($_POST['expires_at'] ?? '');
        $rotationDays = (int) ($_POST['rotation_interval_days'] ?? 90);
        if ($rotationDays < 0) {
            $rotationDays = 0;
        }
        if ($rotationDays > 3650) {
            $rotationDays = 3650;
        }
        $rotateAfterAt = $rotationDays > 0 ? date('Y-m-d H:i:s', strtotime('+' . $rotationDays . ' days')) : null;

        $unknownDeveloperScopes = array_values(array_filter($scopes, static fn(string $scope): bool => str_starts_with(strtolower($scope), 'developer:') && !\App\Modulos\Developer\DeveloperScopeCatalog::isKnown($scope)));
        if ($keyName === '') {
            $api_flash = ['ok' => false, 'msg' => 'El nombre de la API key es obligatorio.'];
        } elseif (empty($scopes)) {
            $api_flash = ['ok' => false, 'msg' => 'Selecciona al menos un scope.'];
        } elseif ($unknownDeveloperScopes !== []) {
            $api_flash = ['ok' => false, 'msg' => 'El scope de desarrollo solicitado no existe.'];
        } else {
            $gen = \App\Api\Auth::generateKey();
            $rateLimitPerMin = (int) ($_POST['rate_limit_per_min'] ?? 0);
            if ($rateLimitPerMin < 0) {
                $rateLimitPerMin = 0;
            }
            $stmt = $pdo->prepare("
                INSERT INTO api_keys (name, key_prefix, key_hash, scopes, user_id, expires_at, rotation_interval_days, rotate_after_at)
                VALUES (:name, :prefix, :hash, :scopes, :uid, :exp, :rotation_interval_days, :rotate_after_at)
            ");
            $stmt->execute([
                ':name'   => $keyName,
                ':prefix' => $gen['prefix'],
                ':hash'   => $gen['hash'],
                ':scopes' => json_encode($scopes),
                ':uid'    => $current_user_id,
                ':exp'    => $expires !== '' ? $expires : null,
                ':rotation_interval_days' => $rotationDays > 0 ? $rotationDays : null,
                ':rotate_after_at' => $rotateAfterAt,
            ]);
            $api_new_key = $gen['key'];
            $api_flash   = ['ok' => true, 'msg' => 'API key creada. Cópiala ahora, no se volverá a mostrar.'];
            if ($rateLimitPerMin > 0) {
                $pdo->prepare("UPDATE api_keys SET rate_limit_per_min = :rpm WHERE key_hash = :hash")
                    ->execute([':rpm' => $rateLimitPerMin, ':hash' => $gen['hash']]);
            }
        }
    }

    if ($action === 'update_api_key') {
        $keyId = (int) ($_POST['key_id'] ?? 0);
        $keyName = trim((string) ($_POST['key_name'] ?? ''));
        $scopes = array_values(array_filter(array_map('strval', $_POST['scopes'] ?? [])));
        $expires = trim((string) ($_POST['expires_at'] ?? ''));
        $rateLimitPerMin = (int) ($_POST['rate_limit_per_min'] ?? 0);
        $rotationDays = (int) ($_POST['rotation_interval_days'] ?? 0);
        $isActive = isset($_POST['is_active']) && (string) $_POST['is_active'] === '1' ? 1 : 0;

        if ($rateLimitPerMin < 0) {
            $rateLimitPerMin = 0;
        }
        if ($rotationDays < 0) {
            $rotationDays = 0;
        }
        if ($rotationDays > 3650) {
            $rotationDays = 3650;
        }
        $rotateAfterAt = $rotationDays > 0 ? date('Y-m-d H:i:s', strtotime('+' . $rotationDays . ' days')) : null;

        $unknownDeveloperScopes = array_values(array_filter($scopes, static fn(string $scope): bool => str_starts_with(strtolower($scope), 'developer:') && !\App\Modulos\Developer\DeveloperScopeCatalog::isKnown($scope)));
        if ($keyId <= 0) {
            $api_flash = ['ok' => false, 'msg' => 'API key inválida.'];
        } elseif ($keyName === '') {
            $api_flash = ['ok' => false, 'msg' => 'El nombre de la API key es obligatorio.'];
        } elseif (empty($scopes)) {
            $api_flash = ['ok' => false, 'msg' => 'Selecciona al menos un scope.'];
        } elseif ($unknownDeveloperScopes !== []) {
            $api_flash = ['ok' => false, 'msg' => 'El scope de desarrollo solicitado no existe.'];
        } else {
            $stmt = $pdo->prepare("
                UPDATE api_keys
                SET name = :name,
                    scopes = :scopes,
                    expires_at = :expires_at,
                    rate_limit_per_min = :rate_limit_per_min,
                    rotation_interval_days = :rotation_interval_days,
                    rotate_after_at = :rotate_after_at,
                    is_active = :is_active
                WHERE id = :id AND user_id = :uid
            ");
            $stmt->execute([
                ':name' => $keyName,
                ':scopes' => json_encode($scopes),
                ':expires_at' => $expires !== '' ? $expires : null,
                ':rate_limit_per_min' => $rateLimitPerMin > 0 ? $rateLimitPerMin : null,
                ':rotation_interval_days' => $rotationDays > 0 ? $rotationDays : null,
                ':rotate_after_at' => $rotateAfterAt,
                ':is_active' => $isActive,
                ':id' => $keyId,
                ':uid' => $current_user_id,
            ]);
            $api_flash = ['ok' => true, 'msg' => 'API key actualizada.'];
        }
    }

    if ($action === 'save_api_settings') {
        $api_settings = \App\Api\Settings::save($pdo, [
            'cors_allow_origins' => (string) ($_POST['cors_allow_origins'] ?? '*'),
            'rate_limit_per_min' => (int) ($_POST['rate_limit_per_min'] ?? 60),
            'rate_limit_window_sec' => (int) ($_POST['rate_limit_window_sec'] ?? 60),
        ]);
        $api_flash = ['ok' => true, 'msg' => 'Configuración API guardada.'];
    }

    if ($action === 'save_extractions_integration') {
        $extractions_integration = \App\Api\Settings::saveExtractionIntegration($pdo, array_merge(
            $extractions_integration,
            [
                'is_enabled' => isset($_POST['ext_is_enabled']) && (string) $_POST['ext_is_enabled'] === '1',
                'allowed_ips' => (string) ($_POST['ext_allowed_ips'] ?? ''),
                'can_read_records' => isset($_POST['ext_can_read_records']) && (string) $_POST['ext_can_read_records'] === '1',
                'can_mark_contacted' => isset($_POST['ext_can_mark_contacted']) && (string) $_POST['ext_can_mark_contacted'] === '1',
                'can_update_contact_status' => isset($_POST['ext_can_update_contact_status']) && (string) $_POST['ext_can_update_contact_status'] === '1',
                'can_append_note' => isset($_POST['ext_can_append_note']) && (string) $_POST['ext_can_append_note'] === '1',
            ]
        ));
        $api_flash = ['ok' => true, 'msg' => 'Configuración de acceso externo para extracciones guardada.'];
    }

    if ($action === 'save_integration_rate_limit') {
        $provider = strtolower(trim((string) ($_POST['provider'] ?? '')));
        $maxRequests = (int) ($_POST['max_requests_per_min'] ?? 120);
        $isActive = isset($_POST['is_active']) && (string) $_POST['is_active'] === '1';
        if ($provider === '' || preg_match('/^[a-z0-9._:-]{2,120}$/', $provider) !== 1) {
            $api_flash = ['ok' => false, 'msg' => 'Provider inválido. Usa letras, números, punto, guion, guion bajo o dos puntos.'];
        } else {
            app_integration_rate_limiter()->upsertLimit($provider, $maxRequests, $isActive);
            $api_flash = ['ok' => true, 'msg' => 'Cuota de integración guardada para ' . $provider . '.'];
        }
    }

    if ($action === 'revoke_api_key') {
        $kid = (int)($_POST['key_id'] ?? 0);
        if ($kid > 0) {
            $pdo->prepare("UPDATE api_keys SET is_active = 0 WHERE id = :id AND user_id = :uid")
                ->execute([':id' => $kid, ':uid' => $current_user_id]);
            $api_flash = ['ok' => true, 'msg' => 'API key revocada.'];
        }
    }

    if ($action === 'delete_api_key') {
        $kid = (int)($_POST['key_id'] ?? 0);
        if ($kid > 0) {
            $pdo->prepare("DELETE FROM api_keys WHERE id = :id AND user_id = :uid")
                ->execute([':id' => $kid, ':uid' => $current_user_id]);
            $api_flash = ['ok' => true, 'msg' => 'API key eliminada.'];
        }
    }

    if ($action === 'create_webhook') {
        $whName   = trim($_POST['wh_name']   ?? '');
        $whUrl    = trim($_POST['wh_url']    ?? '');
        $whEvents = webhook_filter_allowed_events_local($_POST['wh_events'] ?? []);

        if ($whName === '' || $whUrl === '') {
            $api_flash = ['ok' => false, 'msg' => 'Nombre y URL son obligatorios.'];
        } elseif (!filter_var($whUrl, FILTER_VALIDATE_URL)) {
            $api_flash = ['ok' => false, 'msg' => 'URL no válida.'];
        } elseif (empty($whEvents)) {
            $api_flash = ['ok' => false, 'msg' => 'Selecciona al menos un evento.'];
        } else {
            $secret = bin2hex(random_bytes(32));
            $pdo->prepare("
                INSERT INTO webhook_endpoints (name, url, secret, events, created_by)
                VALUES (:name, :url, :secret, :events, :uid)
            ")->execute([
                ':name'   => $whName,
                ':url'    => $whUrl,
                ':secret' => $secret,
                ':events' => json_encode($whEvents),
                ':uid'    => $current_user_id,
            ]);
            $api_flash = [
                'ok'     => true,
                'msg'    => 'Webhook registrado. Signing secret (cópialo ahora):',
                'extra'  => $secret,
            ];
        }
    }

    if ($action === 'delete_webhook') {
        $wid = (int)($_POST['wh_id'] ?? 0);
        if ($wid > 0) {
            $pdo->prepare("DELETE FROM webhook_endpoints WHERE id = :id AND created_by = :uid")
                ->execute([':id' => $wid, ':uid' => $current_user_id]);
            $api_flash = ['ok' => true, 'msg' => 'Webhook eliminado.'];
        }
    }

    if ($action === 'purge_webhook_deliveries_range') {
        $from = trim((string) ($_POST['delivery_date_from'] ?? ''));
        $to = trim((string) ($_POST['delivery_date_to'] ?? ''));
        if (($from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) || ($to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))) {
            $api_flash = ['ok' => false, 'msg' => 'Las fechas de entregas no son válidas.'];
        } else {
            $sql = "
                DELETE d FROM webhook_deliveries d
                INNER JOIN webhook_endpoints e ON e.id = d.endpoint_id
                WHERE e.created_by = :uid
            ";
            $params = [':uid' => $current_user_id];
            if ($from !== '') {
                $sql .= ' AND d.created_at >= :from';
                $params[':from'] = $from . ' 00:00:00';
            }
            if ($to !== '') {
                $sql .= ' AND d.created_at <= :to';
                $params[':to'] = $to . ' 23:59:59';
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $api_flash = ['ok' => true, 'msg' => 'Entregas webhook eliminadas: ' . (int) $stmt->rowCount() . '.'];
        }
    }

    if ($action === 'purge_webhook_deliveries_keep_latest') {
        $keepLatest = max(0, (int) ($_POST['keep_latest_deliveries'] ?? 0));
        try {
            if ($keepLatest <= 0) {
                $stmt = $pdo->prepare("
                    DELETE d FROM webhook_deliveries d
                    INNER JOIN webhook_endpoints e ON e.id = d.endpoint_id
                    WHERE e.created_by = :uid
                ");
                $stmt->execute([':uid' => $current_user_id]);
            } else {
                $endpointIdsStmt = $pdo->prepare('SELECT id FROM webhook_endpoints WHERE created_by = :uid');
                $endpointIdsStmt->execute([':uid' => $current_user_id]);
                $endpointIds = array_values(array_map('intval', $endpointIdsStmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
                if ($endpointIds !== []) {
                    $ph = implode(', ', array_fill(0, count($endpointIds), '?'));
                    if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite') {
                        $sql = "DELETE FROM webhook_deliveries WHERE endpoint_id IN ($ph) AND id NOT IN (SELECT id FROM webhook_deliveries WHERE endpoint_id IN ($ph) ORDER BY id DESC LIMIT ?)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute(array_merge($endpointIds, $endpointIds, [$keepLatest]));
                    } else {
                        $sql = "DELETE FROM webhook_deliveries WHERE endpoint_id IN ($ph) AND id NOT IN (SELECT id FROM (SELECT id FROM webhook_deliveries WHERE endpoint_id IN ($ph) ORDER BY id DESC LIMIT ?) keep_rows)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute(array_merge($endpointIds, $endpointIds, [$keepLatest]));
                    }
                }
            }
            $api_flash = ['ok' => true, 'msg' => $keepLatest > 0 ? ('Entregas compactadas. Conservadas las últimas ' . $keepLatest . '.') : 'Entregas webhook vaciadas.'];
        } catch (\Throwable) {
            $api_flash = ['ok' => false, 'msg' => 'No se pudo compactar el histórico de entregas webhook.'];
        }
    }

    if ($action === 'update_webhook') {
        $wid = (int) ($_POST['wh_id'] ?? 0);
        $whName = trim((string) ($_POST['wh_name'] ?? ''));
        $whUrl = trim((string) ($_POST['wh_url'] ?? ''));
        $whEvents = webhook_filter_allowed_events_local($_POST['wh_events'] ?? []);
        $isActive = isset($_POST['wh_is_active']) && (string) $_POST['wh_is_active'] === '1' ? 1 : 0;

        if ($wid <= 0) {
            $api_flash = ['ok' => false, 'msg' => 'Webhook inválido.'];
        } elseif ($whName === '' || $whUrl === '') {
            $api_flash = ['ok' => false, 'msg' => 'Nombre y URL son obligatorios.'];
        } elseif (!filter_var($whUrl, FILTER_VALIDATE_URL)) {
            $api_flash = ['ok' => false, 'msg' => 'URL no válida.'];
        } elseif ($whEvents === []) {
            $api_flash = ['ok' => false, 'msg' => 'Selecciona al menos un evento.'];
        } else {
            $stmt = $pdo->prepare("
                UPDATE webhook_endpoints
                SET name = :name,
                    url = :url,
                    events = :events,
                    is_active = :is_active,
                    consecutive_failures = CASE WHEN :is_active = 1 THEN 0 ELSE consecutive_failures END,
                    suspended_until = CASE WHEN :is_active = 1 THEN NULL ELSE suspended_until END,
                    last_error = CASE WHEN :is_active = 1 THEN NULL ELSE last_error END
                WHERE id = :id AND created_by = :uid
            ");
            $stmt->execute([
                ':name' => $whName,
                ':url' => $whUrl,
                ':events' => json_encode($whEvents, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':is_active' => $isActive,
                ':id' => $wid,
                ':uid' => $current_user_id,
            ]);
            $api_flash = ['ok' => true, 'msg' => 'Webhook actualizado.'];
        }
    }

    if ($action === 'test_webhook') {
        $wid = (int) ($_POST['wh_id'] ?? 0);
        if ($wid <= 0) {
            $api_flash = ['ok' => false, 'msg' => 'Webhook inválido.'];
        } else {
            $stmt = $pdo->prepare('SELECT * FROM webhook_endpoints WHERE id = :id AND created_by = :uid LIMIT 1');
            $stmt->execute([
                ':id' => $wid,
                ':uid' => $current_user_id,
            ]);
            $webhook = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($webhook)) {
                $api_flash = ['ok' => false, 'msg' => 'Webhook no encontrado.'];
            } else {
                $events = json_decode((string) ($webhook['events'] ?? '[]'), true);
                $events = is_array($events) ? array_values(array_filter(array_map('strval', $events))) : [];
                $event = trim((string) ($_POST['wh_test_event'] ?? ''));
                if ($event === '' || !in_array($event, $events, true)) {
                    $event = $events[0] ?? 'webhook.test';
                }

                $payload = [
                    'source' => 'manual_test',
                    'tenant_host' => (string) ($_SERVER['HTTP_HOST'] ?? ''),
                    'triggered_by_user_id' => (int) $current_user_id,
                    'triggered_at' => date('c'),
                    'webhook_endpoint_id' => (int) ($webhook['id'] ?? 0),
                    'webhook_endpoint_name' => (string) ($webhook['name'] ?? ''),
                    'note' => 'Prueba manual lanzada desde Configuración > API & Webhooks.',
                ];

                $result = (new \App\Webhook\WebhookDispatcher($pdo))->deliverNow(
                    (string) ($webhook['url'] ?? ''),
                    (string) ($webhook['secret'] ?? ''),
                    $event,
                    $payload
                );

                try {
                    $pdo->prepare("
                        INSERT INTO webhook_deliveries
                            (endpoint_id, event, payload_json, status, response_code, response_body, attempts, created_at)
                        VALUES
                            (:endpoint_id, :event, :payload_json, :status, :response_code, :response_body, 1, CURRENT_TIMESTAMP)
                    ")->execute([
                        ':endpoint_id' => (int) ($webhook['id'] ?? 0),
                        ':event' => $event,
                        ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        ':status' => !empty($result['ok']) ? 'delivered' : 'failed',
                        ':response_code' => (int) ($result['status'] ?? 0),
                        ':response_body' => mb_substr((string) ($result['body'] ?? ''), 0, 4000, 'UTF-8'),
                    ]);
                    $pdo->prepare('UPDATE webhook_endpoints SET last_triggered_at = CURRENT_TIMESTAMP WHERE id = :id AND created_by = :uid')
                        ->execute([
                            ':id' => (int) ($webhook['id'] ?? 0),
                            ':uid' => $current_user_id,
                        ]);
                } catch (\Throwable) {
                }

                $api_flash = [
                    'ok' => !empty($result['ok']),
                    'msg' => !empty($result['ok'])
                        ? 'Test webhook enviado correctamente.'
                        : 'El test webhook falló.',
                    'extra' => sprintf(
                        'Evento: %s | HTTP: %s | %d ms | Respuesta: %s',
                        $event,
                        (string) ($result['status'] ?? 0),
                        (int) ($result['duration_ms'] ?? 0),
                        trim((string) ($result['body'] ?? ''))
                    ),
                ];
            }
        }
    }

    if ($action === 'create_inbound_mapping') {
        $name = trim((string) ($_POST['inb_name'] ?? ''));
        $eventName = strtolower(trim((string) ($_POST['inb_event_name'] ?? '')));
        $target = strtolower(trim((string) ($_POST['inb_target_entity'] ?? 'prospect')));
        $fieldMapRaw = trim((string) ($_POST['inb_field_map_json'] ?? '{}'));
        $rulesRaw = trim((string) ($_POST['inb_rules_json'] ?? '{}'));
        $isActive = isset($_POST['inb_is_active']) ? 1 : 0;
        $requireSignature = isset($_POST['inb_require_signature']) ? 1 : 0;
        $signingSecret = trim((string) ($_POST['inb_signing_secret'] ?? ''));

        $fieldMap = json_decode($fieldMapRaw, true);
        $rules = json_decode($rulesRaw, true);
        if (is_array($fieldMap)) {
            $fieldMap = inbound_normalize_field_map_local($target, $fieldMap);
        }
        if ($name === '' || !preg_match('/^[a-z0-9._:-]{2,120}$/', $eventName) || !in_array($target, ['prospect', 'client', 'task'], true) || !is_array($fieldMap) || $fieldMap === []) {
            $api_flash = ['ok' => false, 'msg' => 'Inbound mapping inválido. Revisa nombre, evento, target y field_map JSON.'];
        } else {
            if ($requireSignature === 1 && $signingSecret === '') {
                $signingSecret = bin2hex(random_bytes(32));
            }
            $stmt = $pdo->prepare("
                INSERT INTO webhook_inbound_mappings
                (name, event_name, target_entity, field_map_json, transformation_rules_json, require_signature, signing_secret, is_active, created_by, created_at, updated_at)
                VALUES
                (:name, :event_name, :target_entity, :field_map_json, :rules_json, :require_signature, :signing_secret, :is_active, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([
                ':name' => $name,
                ':event_name' => $eventName,
                ':target_entity' => $target,
                ':field_map_json' => json_encode($fieldMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':rules_json' => is_array($rules) ? json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '{}',
                ':require_signature' => $requireSignature,
                ':signing_secret' => $signingSecret !== '' ? $signingSecret : null,
                ':is_active' => $isActive,
                ':created_by' => $current_user_id,
            ]);
            $api_flash = ['ok' => true, 'msg' => 'Inbound mapping creado.' . ($requireSignature === 1 ? ' Secret: ' . $signingSecret : '')];
        }
    }

    if ($action === 'delete_inbound_mapping') {
        $mid = (int) ($_POST['mapping_id'] ?? 0);
        if ($mid > 0) {
            $pdo->prepare('DELETE FROM webhook_inbound_mappings WHERE id = :id AND created_by = :uid')->execute([
                ':id' => $mid,
                ':uid' => $current_user_id,
            ]);
            $api_flash = ['ok' => true, 'msg' => 'Inbound mapping eliminado.'];
        }
    }

    if ($action === 'update_inbound_mapping') {
        $mid = (int) ($_POST['mapping_id'] ?? 0);
        $name = trim((string) ($_POST['inb_name'] ?? ''));
        $eventName = strtolower(trim((string) ($_POST['inb_event_name'] ?? '')));
        $target = strtolower(trim((string) ($_POST['inb_target_entity'] ?? 'prospect')));
        $fieldMapRaw = trim((string) ($_POST['inb_field_map_json'] ?? '{}'));
        $rulesRaw = trim((string) ($_POST['inb_rules_json'] ?? '{}'));
        $isActive = isset($_POST['inb_is_active']) ? 1 : 0;
        $requireSignature = isset($_POST['inb_require_signature']) ? 1 : 0;
        $signingSecret = trim((string) ($_POST['inb_signing_secret'] ?? ''));
        $fieldMap = json_decode($fieldMapRaw, true);
        $rules = json_decode($rulesRaw, true);
        if (is_array($fieldMap)) {
            $fieldMap = inbound_normalize_field_map_local($target, $fieldMap);
        }
        if ($mid <= 0 || $name === '' || !preg_match('/^[a-z0-9._:-]{2,120}$/', $eventName) || !in_array($target, ['prospect', 'client', 'task'], true) || !is_array($fieldMap) || $fieldMap === []) {
            $api_flash = ['ok' => false, 'msg' => 'Edición inbound inválida.'];
        } else {
            if ($requireSignature === 1 && $signingSecret === '') {
                $signingSecret = bin2hex(random_bytes(32));
            }
            $stmt = $pdo->prepare("
                UPDATE webhook_inbound_mappings
                SET name = :name,
                    event_name = :event_name,
                    target_entity = :target_entity,
                    field_map_json = :field_map_json,
                    transformation_rules_json = :rules_json,
                    require_signature = :require_signature,
                    signing_secret = :signing_secret,
                    is_active = :is_active,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND created_by = :uid
            ");
            $stmt->execute([
                ':name' => $name,
                ':event_name' => $eventName,
                ':target_entity' => $target,
                ':field_map_json' => json_encode($fieldMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':rules_json' => is_array($rules) ? json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '{}',
                ':require_signature' => $requireSignature,
                ':signing_secret' => $signingSecret !== '' ? $signingSecret : null,
                ':is_active' => $isActive,
                ':id' => $mid,
                ':uid' => $current_user_id,
            ]);
            $api_flash = ['ok' => true, 'msg' => 'Inbound mapping actualizado.'];
        }
    }

    if ($action === 'test_inbound_mapping') {
        $mid = (int) ($_POST['mapping_id'] ?? 0);
        $payloadRaw = trim((string) ($_POST['inb_test_payload_json'] ?? '{}'));
        $payload = json_decode($payloadRaw, true);
        $runRealIngest = isset($_POST['inb_test_ingest_real']) && (string) $_POST['inb_test_ingest_real'] === '1';
        $sandboxMode = isset($_POST['inb_test_sandbox']) && (string) $_POST['inb_test_sandbox'] === '1';
        $sandboxTag = '[TEST-INBOUND]';
        if ($mid <= 0 || !is_array($payload) || $payload === []) {
            $api_flash = ['ok' => false, 'msg' => 'Payload de prueba inválido.'];
        } else {
            $stmt = $pdo->prepare('SELECT field_map_json, transformation_rules_json, target_entity, event_name FROM webhook_inbound_mappings WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $mid]);
            $mrow = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($mrow)) {
                $api_flash = ['ok' => false, 'msg' => 'Mapping no encontrado para test.'];
            } else {
                $fieldMap = json_decode((string) ($mrow['field_map_json'] ?? '{}'), true);
                $rules = json_decode((string) ($mrow['transformation_rules_json'] ?? '{}'), true);
                if (!is_array($fieldMap)) {
                    $fieldMap = [];
                }
                if (!is_array($rules)) {
                    $rules = [];
                }
                $mapped = [];
                foreach ($fieldMap as $remote => $local) {
                    $remote = trim((string) $remote);
                    $local = trim((string) $local);
                    if ($remote === '' || $local === '') {
                        continue;
                    }
                    $val = $payload[$remote] ?? null;
                    if (is_scalar($val) || $val === null) {
                        $mapped[$local] = $val;
                    }
                }
                $transformed = inbound_apply_rules_local($mapped, $rules);
                if ($sandboxMode) {
                    if (isset($transformed['name'])) {
                        $transformed['name'] = $sandboxTag . ' ' . trim((string) $transformed['name']);
                    }
                    if (isset($transformed['title'])) {
                        $transformed['title'] = $sandboxTag . ' ' . trim((string) $transformed['title']);
                    }
                    if (array_key_exists('notes', $transformed)) {
                        $transformed['notes'] = trim((string) $transformed['notes'] . ' ' . $sandboxTag);
                    } else {
                        $transformed['notes'] = $sandboxTag;
                    }
                }

                $ingestedEntityType = null;
                $ingestedEntityId = 0;
                $ingestError = null;
                if ($runRealIngest) {
                    try {
                        $targetEntity = (string) ($mrow['target_entity'] ?? '');
                        if ($targetEntity === 'prospect') {
                            $name = trim((string) ($transformed['name'] ?? ''));
                            if ($name === '') {
                                throw new RuntimeException('Prospect requiere name.');
                            }
                            $allowed = ['name', 'prospect_type', 'status', 'source', 'email', 'phone', 'address', 'zip_code', 'city', 'province', 'dni', 'notes'];
                            $insert = [];
                            foreach ($allowed as $f) {
                                if (array_key_exists($f, $transformed)) {
                                    $insert[$f] = $transformed[$f] !== '' ? $transformed[$f] : null;
                                }
                            }
                            $insert['name'] = $name;
                            $insert['prospect_type'] = (string) ($insert['prospect_type'] ?? 'persona');
                            $insert['status'] = (string) ($insert['status'] ?? 'nuevo');
                            $cols = implode(', ', array_keys($insert));
                            $vals = implode(', ', array_map(static fn(string $k): string => ':' . $k, array_keys($insert)));
                            $pdo->prepare("INSERT INTO prospects ({$cols}) VALUES ({$vals})")->execute($insert);
                            $ingestedEntityType = 'prospect';
                            $ingestedEntityId = (int) $pdo->lastInsertId();
                        } elseif ($targetEntity === 'client') {
                            $name = trim((string) ($transformed['name'] ?? ''));
                            if ($name === '') {
                                throw new RuntimeException('Cliente requiere name.');
                            }
                            $allowed = ['name', 'client_type', 'lifecycle_stage', 'dni', 'address', 'zip_code', 'city', 'province', 'phone', 'email', 'lead_status', 'lead_source', 'lead_notes'];
                            $insert = [];
                            foreach ($allowed as $f) {
                                if (array_key_exists($f, $transformed)) {
                                    $insert[$f] = $transformed[$f] !== '' ? $transformed[$f] : null;
                                }
                            }
                            $insert['name'] = $name;
                            $insert['client_type'] = (string) ($insert['client_type'] ?? 'persona');
                            $insert['lifecycle_stage'] = (string) ($insert['lifecycle_stage'] ?? 'cliente');
                            $cols = implode(', ', array_keys($insert));
                            $vals = implode(', ', array_map(static fn(string $k): string => ':' . $k, array_keys($insert)));
                            $pdo->prepare("INSERT INTO clients ({$cols}) VALUES ({$vals})")->execute($insert);
                            $ingestedEntityType = 'client';
                            $ingestedEntityId = (int) $pdo->lastInsertId();
                        } elseif ($targetEntity === 'task') {
                            $title = trim((string) ($transformed['title'] ?? ''));
                            if ($title === '') {
                                throw new RuntimeException('Tarea requiere title.');
                            }
                            $allowed = ['title', 'description', 'status', 'priority', 'start_at', 'due_at', 'prospect_id', 'client_id', 'created_by_user_id', 'reminder_policy', 'reminder_windows', 'reminder_targets'];
                            $insert = [];
                            foreach ($allowed as $f) {
                                if (array_key_exists($f, $transformed)) {
                                    $insert[$f] = $transformed[$f] !== '' ? $transformed[$f] : null;
                                }
                            }
                            $insert['title'] = $title;
                            $insert['status'] = (string) ($insert['status'] ?? 'por_hacer');
                            $insert['priority'] = (string) ($insert['priority'] ?? 'media');
                            $cols = implode(', ', array_keys($insert));
                            $vals = implode(', ', array_map(static fn(string $k): string => ':' . $k, array_keys($insert)));
                            $pdo->prepare("INSERT INTO tasks ({$cols}) VALUES ({$vals})")->execute($insert);
                            $ingestedEntityType = 'task';
                            $ingestedEntityId = (int) $pdo->lastInsertId();
                        } else {
                            throw new RuntimeException('Entidad destino no soportada.');
                        }
                    } catch (Throwable $e) {
                        $ingestError = $e->getMessage();
                    }
                }

                try {
                    $logStatus = $runRealIngest ? (($ingestedEntityId > 0 && $ingestError === null) ? 'processed' : 'failed') : 'ignored';
                    $logMessage = $runRealIngest ? (($ingestError === null) ? 'test_ingest_real_ok' : ('test_ingest_real_error: ' . $ingestError)) : 'test_preview_only';
                    if ($sandboxMode) {
                        $logMessage .= ':sandbox';
                    }
                    $stmtLog = $pdo->prepare("
                        INSERT INTO inbound_events_log
                        (mapping_id, event_name, status, message, payload_json, created_entity_type, created_entity_id, created_at)
                        VALUES
                        (:mapping_id, :event_name, :status, :message, :payload_json, :created_entity_type, :created_entity_id, CURRENT_TIMESTAMP)
                    ");
                    $stmtLog->execute([
                        ':mapping_id' => $mid,
                        ':event_name' => (string) ($mrow['event_name'] ?? ''),
                        ':status' => $logStatus,
                        ':message' => mb_substr($logMessage, 0, 255),
                        ':payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        ':created_entity_type' => $ingestedEntityType,
                        ':created_entity_id' => $ingestedEntityId > 0 ? $ingestedEntityId : null,
                    ]);
                } catch (Throwable) {
                }

                $inbound_test_result = [
                    'mapping_id' => $mid,
                    'event_name' => (string) ($mrow['event_name'] ?? ''),
                    'target_entity' => (string) ($mrow['target_entity'] ?? ''),
                    'input' => $payload,
                    'mapped' => $mapped,
                    'transformed' => $transformed,
                    'ingest_real' => $runRealIngest,
                    'sandbox_mode' => $sandboxMode,
                    'ingested_entity_type' => $ingestedEntityType,
                    'ingested_entity_id' => $ingestedEntityId,
                    'ingest_error' => $ingestError,
                ];
                if ($runRealIngest) {
                    if ($ingestError === null && $ingestedEntityId > 0) {
                        $api_flash = ['ok' => true, 'msg' => 'Test + ingesta real ejecutados. Creado ' . $ingestedEntityType . ' #' . $ingestedEntityId . ($sandboxMode ? ' (sandbox)' : '') . '.'];
                    } else {
                        $api_flash = ['ok' => false, 'msg' => 'Test OK pero ingesta real falló: ' . (string) $ingestError];
                    }
                } else {
                    $api_flash = ['ok' => true, 'msg' => 'Test de mapping ejecutado (preview).'];
                }
            }
        }
    }

    if ($action === 'cleanup_inbound_sandbox') {
        $deleted = [
            'prospects' => 0,
            'clients' => 0,
            'tasks' => 0,
            'logs' => 0,
        ];
        try {
            $logStmt = $pdo->prepare("
                SELECT l.id, l.created_entity_type, l.created_entity_id
                FROM inbound_events_log l
                INNER JOIN webhook_inbound_mappings m ON m.id = l.mapping_id
                WHERE m.created_by = :uid
                  AND l.message LIKE :tag
                  AND l.created_entity_id IS NOT NULL
                  AND l.created_entity_id > 0
            ");
            $logStmt->execute([
                ':uid' => $current_user_id,
                ':tag' => '%sandbox%',
            ]);
            $sandboxRows = $logStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $entityIdsByType = [
                'prospect' => [],
                'client' => [],
                'task' => [],
            ];
            $logIds = [];
            foreach ($sandboxRows as $sandboxRow) {
                $logId = (int) ($sandboxRow['id'] ?? 0);
                $entityType = trim((string) ($sandboxRow['created_entity_type'] ?? ''));
                $entityId = (int) ($sandboxRow['created_entity_id'] ?? 0);
                if ($logId > 0) {
                    $logIds[] = $logId;
                }
                if ($entityId > 0 && isset($entityIdsByType[$entityType])) {
                    $entityIdsByType[$entityType][$entityId] = $entityId;
                }
            }

            if ($entityIdsByType['prospect'] !== []) {
                $placeholders = implode(', ', array_fill(0, count($entityIdsByType['prospect']), '?'));
                $stmt = $pdo->prepare("DELETE FROM prospects WHERE id IN ($placeholders)");
                $stmt->execute(array_values($entityIdsByType['prospect']));
                $deleted['prospects'] = $stmt->rowCount();
            }
            if ($entityIdsByType['client'] !== []) {
                $placeholders = implode(', ', array_fill(0, count($entityIdsByType['client']), '?'));
                $stmt = $pdo->prepare("DELETE FROM clients WHERE id IN ($placeholders)");
                $stmt->execute(array_values($entityIdsByType['client']));
                $deleted['clients'] = $stmt->rowCount();
            }
            if ($entityIdsByType['task'] !== []) {
                $placeholders = implode(', ', array_fill(0, count($entityIdsByType['task']), '?'));
                $stmt = $pdo->prepare("DELETE FROM tasks WHERE id IN ($placeholders)");
                $stmt->execute(array_values($entityIdsByType['task']));
                $deleted['tasks'] = $stmt->rowCount();
            }
            if ($logIds !== []) {
                $placeholders = implode(', ', array_fill(0, count($logIds), '?'));
                $stmt = $pdo->prepare("DELETE FROM inbound_events_log WHERE id IN ($placeholders)");
                $stmt->execute($logIds);
                $deleted['logs'] = $stmt->rowCount();
            }
        } catch (\Throwable) {
        }
        $api_flash = ['ok' => true, 'msg' => 'Limpieza sandbox ejecutada. Prospects: ' . $deleted['prospects'] . ', Clients: ' . $deleted['clients'] . ', Tasks: ' . $deleted['tasks'] . ', Logs: ' . $deleted['logs'] . '.'];
    }

    if ($action === 'purge_inbound_logs_range') {
        $from = trim((string) ($_POST['inb_purge_date_from'] ?? ''));
        $to = trim((string) ($_POST['inb_purge_date_to'] ?? ''));
        if (($from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) || ($to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))) {
            $api_flash = ['ok' => false, 'msg' => 'Las fechas de logs inbound no son válidas.'];
        } else {
            $sql = "
                DELETE l FROM inbound_events_log l
                INNER JOIN webhook_inbound_mappings m ON m.id = l.mapping_id
                WHERE m.created_by = :uid
            ";
            $params = [':uid' => $current_user_id];
            if ($from !== '') {
                $sql .= ' AND l.created_at >= :from';
                $params[':from'] = $from . ' 00:00:00';
            }
            if ($to !== '') {
                $sql .= ' AND l.created_at <= :to';
                $params[':to'] = $to . ' 23:59:59';
            }
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $api_flash = ['ok' => true, 'msg' => 'Logs inbound eliminados: ' . (int) $stmt->rowCount() . '.'];
        }
    }

    if ($action === 'purge_inbound_logs_keep_latest') {
        $keepLatest = max(0, (int) ($_POST['keep_latest_inbound_logs'] ?? 0));
        try {
            $mappingIdsStmt = $pdo->prepare('SELECT id FROM webhook_inbound_mappings WHERE created_by = :uid');
            $mappingIdsStmt->execute([':uid' => $current_user_id]);
            $mappingIds = array_values(array_map('intval', $mappingIdsStmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
            if ($keepLatest <= 0 && $mappingIds !== []) {
                $ph = implode(', ', array_fill(0, count($mappingIds), '?'));
                $stmt = $pdo->prepare("DELETE FROM inbound_events_log WHERE mapping_id IN ($ph)");
                $stmt->execute($mappingIds);
            } elseif ($mappingIds !== []) {
                $ph = implode(', ', array_fill(0, count($mappingIds), '?'));
                if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite') {
                    $sql = "DELETE FROM inbound_events_log WHERE mapping_id IN ($ph) AND id NOT IN (SELECT id FROM inbound_events_log WHERE mapping_id IN ($ph) ORDER BY id DESC LIMIT ?)";
                } else {
                    $sql = "DELETE FROM inbound_events_log WHERE mapping_id IN ($ph) AND id NOT IN (SELECT id FROM (SELECT id FROM inbound_events_log WHERE mapping_id IN ($ph) ORDER BY id DESC LIMIT ?) keep_rows)";
                }
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_merge($mappingIds, $mappingIds, [$keepLatest]));
            }
            $api_flash = ['ok' => true, 'msg' => $keepLatest > 0 ? ('Logs inbound compactados. Conservados los últimos ' . $keepLatest . '.') : 'Logs inbound vaciados.'];
        } catch (\Throwable) {
            $api_flash = ['ok' => false, 'msg' => 'No se pudo compactar el histórico inbound.'];
        }
    }
}

$extractions_demo_workflow = extractions_workflow_template_build(extractions_integration_base_url(), '{{API_KEY}}');

// Leer datos actuales
$apiKeys  = $pdo->prepare("
    SELECT id, name, scopes, is_active, last_used_at, expires_at, created_at, requests_count, last_ip, rate_limit_per_min, rotation_interval_days, rotate_after_at
    FROM api_keys WHERE user_id = :uid ORDER BY created_at DESC
");
$apiKeys->execute([':uid' => $current_user_id]);
$apiKeys = $apiKeys->fetchAll(PDO::FETCH_ASSOC);
$apiKeysTotalRows = is_array($apiKeys) ? count($apiKeys) : 0;
$apiKeysPages = max(1, (int) ceil($apiKeysTotalRows / $apiKeysLimit));
if ($apiKeysPage > $apiKeysPages) {
    $apiKeysPage = $apiKeysPages;
}
$apiKeysOffset = ($apiKeysPage - 1) * $apiKeysLimit;
$apiKeys = array_slice($apiKeys, $apiKeysOffset, $apiKeysLimit);

$webhooks = [];
try {
    $webhooksStmt = $pdo->prepare("
        SELECT id, name, url, events, is_active, last_triggered_at, created_at,
               consecutive_failures, suspended_until, last_failure_at, last_error
        FROM webhook_endpoints
        WHERE created_by = :uid
        ORDER BY created_at DESC
    ");
    $webhooksStmt->execute([':uid' => $current_user_id]);
    $webhooks = $webhooksStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (\Throwable) {
    $webhooksStmt = $pdo->prepare("
        SELECT id, name, url, events, is_active, last_triggered_at, created_at
        FROM webhook_endpoints
        WHERE created_by = :uid
        ORDER BY created_at DESC
    ");
    $webhooksStmt->execute([':uid' => $current_user_id]);
    $webhooks = $webhooksStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
$webhooksTotalRows = is_array($webhooks) ? count($webhooks) : 0;
$webhooksPages = max(1, (int) ceil($webhooksTotalRows / $webhooksLimit));
if ($webhooksPage > $webhooksPages) {
    $webhooksPage = $webhooksPages;
}
$webhooksOffset = ($webhooksPage - 1) * $webhooksLimit;
$webhooks = array_slice($webhooks, $webhooksOffset, $webhooksLimit);

$webhookDeliveriesByEndpoint = [];
if ($webhooks !== []) {
    $endpointIds = array_values(array_filter(array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), $webhooks), static fn(int $id): bool => $id > 0));
    if ($endpointIds !== []) {
        $placeholders = implode(', ', array_fill(0, count($endpointIds), '?'));
        try {
            $stmtWebhookDeliveries = $pdo->prepare("
                SELECT id, endpoint_id, event, status, response_code, response_body, attempts, next_retry_at, created_at
                FROM webhook_deliveries
                WHERE endpoint_id IN ($placeholders)
                ORDER BY id DESC
                LIMIT 150
            ");
            $stmtWebhookDeliveries->execute($endpointIds);
            foreach (($stmtWebhookDeliveries->fetchAll(PDO::FETCH_ASSOC) ?: []) as $deliveryRow) {
                $endpointId = (int) ($deliveryRow['endpoint_id'] ?? 0);
                if ($endpointId <= 0) {
                    continue;
                }
                if (!isset($webhookDeliveriesByEndpoint[$endpointId])) {
                    $webhookDeliveriesByEndpoint[$endpointId] = [];
                }
                if (count($webhookDeliveriesByEndpoint[$endpointId]) >= 6) {
                    continue;
                }
                $webhookDeliveriesByEndpoint[$endpointId][] = $deliveryRow;
            }
        } catch (\Throwable) {
            $webhookDeliveriesByEndpoint = [];
        }
    }
}

$inboundMappings = [];
try {
    $stmtInbound = $pdo->prepare("
        SELECT id, name, event_name, target_entity, field_map_json, transformation_rules_json, require_signature, signing_secret, is_active, created_at
        FROM webhook_inbound_mappings
        WHERE created_by = :uid
        ORDER BY event_name ASC, id DESC
    ");
    $stmtInbound->execute([':uid' => $current_user_id]);
    $inboundMappings = $stmtInbound ? $stmtInbound->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (\Throwable) {
    $inboundMappings = [];
}

$inboundLogFilters = [
    'status' => trim((string) ($_GET['inb_log_status'] ?? '')),
    'event' => trim((string) ($_GET['inb_log_event'] ?? '')),
    'mapping_id' => max(0, (int) ($_GET['inb_log_mapping_id'] ?? 0)),
];
$inboundLogs = [];
try {
    $where = ['m.created_by = :uid'];
    $params = [':uid' => $current_user_id];
    if ($inboundLogFilters['status'] !== '' && in_array($inboundLogFilters['status'], ['processed', 'failed', 'ignored'], true)) {
        $where[] = 'l.status = :status';
        $params[':status'] = $inboundLogFilters['status'];
    }
    if ($inboundLogFilters['event'] !== '') {
        $where[] = 'l.event_name LIKE :event_name';
        $params[':event_name'] = '%' . $inboundLogFilters['event'] . '%';
    }
    if ($inboundLogFilters['mapping_id'] > 0) {
        $where[] = 'l.mapping_id = :mapping_id';
        $params[':mapping_id'] = $inboundLogFilters['mapping_id'];
    }
    $sql = "
        SELECT l.id, l.mapping_id, l.event_name, l.status, l.message, l.idempotency_key, l.payload_hash, l.created_entity_type, l.created_entity_id, l.created_at,
               m.name AS mapping_name
        FROM inbound_events_log l
        LEFT JOIN webhook_inbound_mappings m ON m.id = l.mapping_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY l.id DESC
        LIMIT 120
    ";
    $stmtInboundLogs = $pdo->prepare($sql);
    $stmtInboundLogs->execute($params);
    $inboundLogs = $stmtInboundLogs ? $stmtInboundLogs->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (\Throwable) {
    $inboundLogs = [];
}
$inboundLogsTotalRows = is_array($inboundLogs) ? count($inboundLogs) : 0;
$inboundLogsPages = max(1, (int) ceil($inboundLogsTotalRows / $inboundLogsLimit));
if ($inboundLogsPage > $inboundLogsPages) {
    $inboundLogsPage = $inboundLogsPages;
}
$inboundLogsOffset = ($inboundLogsPage - 1) * $inboundLogsLimit;
$inboundLogs = array_slice($inboundLogs, $inboundLogsOffset, $inboundLogsLimit);

$integrationRateRows = [];
try {
    $stmtLimits = $pdo->query('SELECT provider, max_requests_per_min, is_active, updated_at FROM core_integration_rate_limits ORDER BY provider ASC');
    $integrationRateRows = $stmtLimits ? $stmtLimits->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (\Throwable) {
    $integrationRateRows = [];
}

try {
    $driverName = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driverName === 'sqlite') {
        $tableExistsStmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
        $tableExistsStmt->execute([':name' => 'core_extraction_integration_logs']);
        $hasExtractionIntegrationLogs = (bool) $tableExistsStmt->fetchColumn();
    } else {
        $tableExistsStmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
        $tableExistsStmt->execute([':name' => 'core_extraction_integration_logs']);
        $hasExtractionIntegrationLogs = ((int) $tableExistsStmt->fetchColumn()) > 0;
    }
    if (!empty($hasExtractionIntegrationLogs)) {
        $logStmt = $pdo->query("
            SELECT action_name, key_prefix, request_ip, request_meta_json, created_at
            FROM core_extraction_integration_logs
            ORDER BY created_at DESC, id DESC
            LIMIT 15
        ");
        $extractions_integration_logs = $logStmt ? ($logStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }
} catch (\Throwable) {
    $extractions_integration_logs = [];
}

$integrationHealthRows = [];
$integrationErrorRows = [];
try {
    $driverName = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driverName === 'sqlite') {
        $healthSql = "
            SELECT provider,
                   COUNT(*) AS total_requests,
                   SUM(CASE WHEN is_success = 1 THEN 1 ELSE 0 END) AS success_requests,
                   SUM(CASE WHEN is_success = 0 THEN 1 ELSE 0 END) AS failed_requests,
                   AVG(duration_ms) AS avg_duration_ms,
                   MAX(created_at) AS last_seen_at
            FROM core_integration_logs
            WHERE created_at >= datetime('now', '-24 hours')
            GROUP BY provider
            ORDER BY total_requests DESC, provider ASC
        ";
        $errorsSql = "
            SELECT provider, operation, method, endpoint, status_code, error_message, request_id, created_at
            FROM core_integration_logs
            WHERE is_success = 0
            ORDER BY created_at DESC
            LIMIT 25
        ";
    } else {
        $healthSql = "
            SELECT provider,
                   COUNT(*) AS total_requests,
                   SUM(CASE WHEN is_success = 1 THEN 1 ELSE 0 END) AS success_requests,
                   SUM(CASE WHEN is_success = 0 THEN 1 ELSE 0 END) AS failed_requests,
                   AVG(duration_ms) AS avg_duration_ms,
                   MAX(created_at) AS last_seen_at
            FROM core_integration_logs
            WHERE created_at >= (NOW() - INTERVAL 1 DAY)
            GROUP BY provider
            ORDER BY total_requests DESC, provider ASC
        ";
        $errorsSql = "
            SELECT provider, operation, method, endpoint, status_code, error_message, request_id, created_at
            FROM core_integration_logs
            WHERE is_success = 0
            ORDER BY created_at DESC
            LIMIT 25
        ";
    }

    $stmtHealth = $pdo->query($healthSql);
    $integrationHealthRows = $stmtHealth ? $stmtHealth->fetchAll(PDO::FETCH_ASSOC) : [];

    $stmtErrors = $pdo->query($errorsSql);
    $integrationErrorRows = $stmtErrors ? $stmtErrors->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (\Throwable) {
    $integrationHealthRows = [];
    $integrationErrorRows = [];
}

$queueHealth = [
    'pending' => 0,
    'failed' => 0,
    'processed_last' => 0,
    'oldest_age' => 0,
    'last_seen_at' => null,
];
$healthScoreSummary = [
    'avg_score' => 0,
    'low_count' => 0,
    'total' => 0,
    'last_calculated_at' => null,
];
$pushHealth = [
    'vapid_configured' => false,
    'subscriptions_active' => 0,
    'subscriptions_total' => 0,
    'push_delivered_24h' => 0,
    'push_failed_24h' => 0,
    'last_push_at' => null,
    'my_subscriptions_active' => 0,
];
try {
    $stmtQueueHealth = $pdo->query("
        SELECT pending_jobs, failed_jobs, processed_jobs_cycle, oldest_pending_age_seconds, created_at
        FROM job_monitor_snapshots
        WHERE queue = 'default'
        ORDER BY id DESC
        LIMIT 1
    ");
    $rowQueueHealth = $stmtQueueHealth ? $stmtQueueHealth->fetch(PDO::FETCH_ASSOC) : [];
    if (is_array($rowQueueHealth) && !empty($rowQueueHealth)) {
        $queueHealth['pending'] = max(0, (int) ($rowQueueHealth['pending_jobs'] ?? 0));
        $queueHealth['failed'] = max(0, (int) ($rowQueueHealth['failed_jobs'] ?? 0));
        $queueHealth['processed_last'] = max(0, (int) ($rowQueueHealth['processed_jobs_cycle'] ?? 0));
        $queueHealth['oldest_age'] = max(0, (int) ($rowQueueHealth['oldest_pending_age_seconds'] ?? 0));
        $queueHealth['last_seen_at'] = (string) ($rowQueueHealth['created_at'] ?? '');
    }
} catch (\Throwable) {
}
try {
    $vapidPublic = trim((string) app_env('WEBPUSH_VAPID_PUBLIC_KEY', ''));
    $vapidPrivate = trim((string) app_env('WEBPUSH_VAPID_PRIVATE_KEY', ''));
    $vapidSubject = trim((string) app_env('WEBPUSH_VAPID_SUBJECT', ''));
    $pushHealth['vapid_configured'] = ($vapidPublic !== '' && $vapidPrivate !== '' && $vapidSubject !== '');
} catch (\Throwable) {
}
try {
    $stmtSubs = $pdo->query("
        SELECT
            COUNT(*) AS total_subs,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_subs
        FROM push_subscriptions
    ");
    $rowSubs = $stmtSubs ? $stmtSubs->fetch(PDO::FETCH_ASSOC) : [];
    if (is_array($rowSubs) && !empty($rowSubs)) {
        $pushHealth['subscriptions_total'] = max(0, (int) ($rowSubs['total_subs'] ?? 0));
        $pushHealth['subscriptions_active'] = max(0, (int) ($rowSubs['active_subs'] ?? 0));
    }
} catch (\Throwable) {
}
try {
    $driverName = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $sinceExpr = $driverName === 'sqlite'
        ? "datetime('now', '-24 hours')"
        : "(NOW() - INTERVAL 1 DAY)";
    $stmtPush = $pdo->query("
        SELECT
            SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) AS delivered_count,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_count,
            MAX(created_at) AS last_push_at
        FROM notification_deliveries
        WHERE channel = 'push'
          AND created_at >= {$sinceExpr}
    ");
    $rowPush = $stmtPush ? $stmtPush->fetch(PDO::FETCH_ASSOC) : [];
    if (is_array($rowPush) && !empty($rowPush)) {
        $pushHealth['push_delivered_24h'] = max(0, (int) ($rowPush['delivered_count'] ?? 0));
        $pushHealth['push_failed_24h'] = max(0, (int) ($rowPush['failed_count'] ?? 0));
        $pushHealth['last_push_at'] = (string) ($rowPush['last_push_at'] ?? '');
    }
} catch (\Throwable) {
}
try {
    $uidForPush = isset($current_user_id) ? (int) $current_user_id : 0;
    if ($uidForPush > 0) {
        $stmtMine = $pdo->prepare("
            SELECT COUNT(*) FROM push_subscriptions
            WHERE user_id = :uid AND is_active = 1
        ");
        $stmtMine->execute([':uid' => $uidForPush]);
        $pushHealth['my_subscriptions_active'] = max(0, (int) ($stmtMine->fetchColumn() ?: 0));
    }
} catch (\Throwable) {
}

try {
    $stmtHealthSummary = $pdo->query("
        SELECT
            AVG(score) AS avg_score,
            SUM(CASE WHEN score < 50 THEN 1 ELSE 0 END) AS low_count,
            COUNT(*) AS total,
            MAX(calculated_at) AS last_calculated_at
        FROM client_health_snapshots
    ");
    $rowHealthSummary = $stmtHealthSummary ? $stmtHealthSummary->fetch(PDO::FETCH_ASSOC) : [];
    if (is_array($rowHealthSummary) && !empty($rowHealthSummary)) {
        $healthScoreSummary['avg_score'] = (int) round((float) ($rowHealthSummary['avg_score'] ?? 0));
        $healthScoreSummary['low_count'] = max(0, (int) ($rowHealthSummary['low_count'] ?? 0));
        $healthScoreSummary['total'] = max(0, (int) ($rowHealthSummary['total'] ?? 0));
        $healthScoreSummary['last_calculated_at'] = (string) ($rowHealthSummary['last_calculated_at'] ?? '');
    }
} catch (\Throwable) {
}

$allScopes = [
    'agent:read'      => 'Agentes IA — runtime profile, conocimiento y lectura de memoria',
    'agent:memory:write' => 'Agentes IA — escritura de memoria remota',
    'corechat:read'   => 'CoreChat — lectura operativa de canales, topics, mensajes y menciones',
    'corechat:write'  => 'CoreChat — responder, resumir, reaccionar, etiquetar y crear tareas desde chat',
    'corechat:admin'  => 'CoreChat — crear o administrar canales/topics/estado operativo',
    'clients:read'    => 'Clientes — lectura',
    'clients:write'   => 'Clientes — escritura',
    'prospects:read'  => 'Prospectos — lectura',
    'prospects:write' => 'Prospectos — escritura',
    'notes:read'      => 'Notas — lectura',
    'notes:write'     => 'Notas — escritura',
    'tickets:read'    => 'Tickets — lectura',
    'tickets:write'   => 'Tickets — escritura',
    'tasks:read'      => 'Tareas — lectura',
    'tasks:write'     => 'Tareas — escritura',
    'forms:read'      => 'Formularios — lectura de plantillas y tipos de formulario',
    'forms:write'     => 'Formularios — crear, editar, borrar y duplicar formularios',
    'forms:publish'   => 'Formularios — publicar formularios y generar enlaces públicos',
    'forms:responses:read' => 'Formularios — lectura de envíos y respuestas recibidas',
    'forms:responses:write' => 'Formularios — actualizar envíos y vincular respuestas a cliente/prospecto',
    'calendar:read'   => 'Calendario — lectura operativa',
    'calendar:write'  => 'Calendario — escritura operativa',
    'booking:read'    => 'Booking — lectura de servicios/citas',
    'booking:write'   => 'Booking — escritura de servicios/citas',
    'commercial_documents:read' => 'Documentos comerciales — lectura de propuestas y presupuestos',
    'commercial_documents:write' => 'Documentos comerciales — creación, conversión, estado y envío',
    'erp:read' => 'ERP Logística — lectura de stock, pedidos, compras, expediciones e indicadores',
    'emails:read'     => 'Correos salientes — lectura de logs y trazabilidad',
    'emails:send'     => 'Correos salientes — envío de email y entrega comercial',
    'campaigns:read' => 'Campañas email — lectura de campañas, entregas y eventos',
    'campaigns:write' => 'Campañas email — creación, edición y control de envíos',
    'communications:read' => 'Comunicaciones — lectura de consentimiento y supresiones',
    'communications:write' => 'Comunicaciones — gestión de consentimiento y supresiones',
    'extractions:read' => 'Extracciones — lectura automatizada (extractions:read)',
    'extractions:write' => 'Extracciones — actualización automatizada (extractions:write)',
    'knowledge:read' => 'Knowledge — lectura de bibliotecas, artículos y páginas',
    'knowledge:write' => 'Knowledge — escritura editorial',
    'knowledge:publish' => 'Knowledge — publicación en portal',
    'mailboxes:read' => 'Buzones — lectura de hilos, mensajes y adjuntos',
    'mailboxes:reply' => 'Buzones — responder y reenviar',
    'mailboxes:manage' => 'Buzones — asignar, vincular y convertir hilos',
    'media:read' => 'Medios — lectura de metadatos y enlaces',
    'media:write' => 'Medios — subida, vinculación y eliminación',
    'dashboard:read'  => 'Dashboard — lectura KPI',
    'webhooks:read'   => 'Webhooks — lectura',
    'webhooks:write'  => 'Webhooks — escritura',
    'inbound:read'    => 'Inbound — lectura',
    'inbound:write'   => 'Inbound — escritura/ingesta',
    'staff:mobile'    => 'Staff App — login y productividad móvil',
    ...\App\Modulos\Developer\DeveloperScopeCatalog::labels(),
];
if (class_exists(\App\Modulos\ModuleApiRegistry::class)) {
    try {
        $allScopes = array_merge(
            $allScopes,
            (new \App\Modulos\ModuleApiRegistry($pdo, dirname(__DIR__)))->scopeLabels()
        );
        ksort($allScopes);
    } catch (\Throwable $exception) {
        error_log('[module_api] no se pudieron cargar scopes dinamicos: ' . get_class($exception));
    }
}
$allEvents = \App\Webhook\CoreWebhookService::eventLabels();

$forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''), 2)[0]));
$apiPublicScheme = ($forwardedProto === 'https' || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')) ? 'https' : 'http';
$apiPublicOrigin = rtrim($apiPublicScheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . app_base_path(), '/');
$baseApiUrl = $apiPublicOrigin . '/api/v1';
$openApiUrl = $apiPublicOrigin . '/api/openapi.php';
$docsApiUrl = $apiPublicOrigin . '/api/docs.php';
$guideApiUrl = $apiPublicOrigin . '/api/guide.php';
$mcpDeveloperEndpoint = $baseApiUrl . '/mcp/developer';
$mcpClientTemplates = \App\Modulos\Developer\McpClientCatalog::all($mcpDeveloperEndpoint);
$mcpUnverifiedClients = \App\Modulos\Developer\McpClientCatalog::unverifiedClients();
$mcpInstructionFiles = [];
try {
    $instructionContract = (new \App\Modulos\Developer\PublicContractCatalog())->find('module.agent.instructions');
    foreach ((array) (($instructionContract['definition']['files'] ?? null) ?: []) as $file) {
        if (is_array($file) && is_string($file['filename'] ?? null) && is_string($file['content'] ?? null)) {
            $mcpInstructionFiles[] = ['filename' => $file['filename'], 'content' => $file['content']];
        }
    }
} catch (\Throwable $exception) {
    error_log('[mcp] no se pudieron cargar las instrucciones públicas de módulo: ' . get_class($exception));
}
$newKeyScopes = array_values(array_filter(array_map('strval', (array) ($_POST['scopes'] ?? []))));
$newKeyHasDeveloperScopes = $api_new_key !== null
    && array_intersect($newKeyScopes, array_keys(\App\Modulos\Developer\DeveloperScopeCatalog::labels())) !== [];
$mcpRevealClientTemplates = $newKeyHasDeveloperScopes
    ? \App\Modulos\Developer\McpClientCatalog::all($mcpDeveloperEndpoint, (string) $api_new_key)
    : [];
$apiKeysTotal = is_array($apiKeys ?? null) ? count($apiKeys) : 0;
$apiKeysActive = is_array($apiKeys ?? null)
    ? count(array_filter($apiKeys, static fn(array $row): bool => (int) ($row['is_active'] ?? 0) === 1))
    : 0;
$webhooksTotal = is_array($webhooks ?? null) ? count($webhooks) : 0;
$webhooksActive = is_array($webhooks ?? null)
    ? count(array_filter($webhooks, static fn(array $row): bool => (int) ($row['is_active'] ?? 0) === 1))
    : 0;
$inboundMappingsTotal = is_array($inboundMappings ?? null) ? count($inboundMappings) : 0;
$inboundMappingsActive = is_array($inboundMappings ?? null)
    ? count(array_filter($inboundMappings, static fn(array $row): bool => (int) ($row['is_active'] ?? 0) === 1))
    : 0;
$apiHealthAverage = (int) ($healthScoreSummary['avg_score'] ?? 0);
$apiQueuePending = (int) ($queueHealth['pending'] ?? 0);
$apiSectionCardClass = 'admin-shell-card rounded-[1.5rem] p-6 space-y-4';
/*
 * NAVEGADOR DE DOMINIOS: forma `segment` sobre pista, no `row`.
 *
 * `row` es la fila de navegacion vertical: su marca es un filete IZQUIERDO y
 * pone el borde a transparente, asi que en esta fila horizontal los botones
 * quedaban sin contorno visible -el `border` del marcado se anulaba-, sin fondo
 * y con un filete lateral que no explica nada. Aqui son pestanas horizontales
 * de dos niveles, y su forma es `segment` sobre una pista hundida.
 *
 * La cadena la comparten el PHP y el JavaScript que genera el submenu
 * (`btn.className = <?php echo json_encode($apiNavButtonClass) ?>`), asi que hay
 * un solo origen tambien para el segundo nivel.
 */
$apiNavButtonClass = ui_selectable_classes('segment') . ' px-4 py-2 rounded-2xl transition-all label-mono text-[10px] uppercase tracking-[0.24em]';
?>

<div class="animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6">
    <div data-ds-component="module-hero" class="rounded-[1.75rem] border border-tertiary/15 bg-surface/90 px-6 py-5 shadow-[0_20px_60px_-35px_rgba(15,23,42,0.35)]">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div class="space-y-2">
                <p class="label-mono text-secondary">Conectividad del CRM</p>
                <h2 class="text-3xl font-display font-bold tracking-tight text-primary uppercase">API &amp; Webhooks</h2>
                <?php
                echo crm_config_ui_tooltip(
                    'Consola de integraciones',
                    'Gobierna llaves, webhooks, inbound y observabilidad desde un único workspace. La idea es mantener conectividad, seguridad y monitoreo sin dispersar ajustes entre subpantallas.'
                );
                ?>
            </div>
            <div class="flex flex-wrap items-start justify-end gap-3">
                <div class="flex justify-end" data-context-guide-slot></div>
                <div data-ds-component="hero-actions" class="space-y-2 text-sm xl:text-right">
                    <p class="label-mono text-secondary">Base URL</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <code class="inline-flex max-w-full items-center rounded-2xl border border-secondary/10 bg-surface/80 px-3 py-2 text-[11px] text-primary break-all"><?php echo s($baseApiUrl); ?></code>
                        <button type="button" data-mcp-copy-value="<?php echo s($baseApiUrl); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">
                            <i data-core-icon="copy" class="w-3.5 h-3.5" aria-hidden="true"></i> Copiar URL API
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-2 xl:justify-end">
                        <a href="<?php echo s($docsApiUrl); ?>" target="_blank" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Docs</a>
                        <a href="<?php echo s($openApiUrl); ?>" target="_blank" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">OpenAPI</a>
                        <a href="<?php echo s($guideApiUrl); ?>" target="_blank" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Guía módulos</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
        <?php echo crm_config_ui_stat_card('API keys activas', (string) $apiKeysActive, $apiKeysTotal . ' total'); ?>
        <?php echo crm_config_ui_stat_card('Webhooks activos', (string) $webhooksActive, $webhooksTotal . ' total'); ?>
        <?php echo crm_config_ui_stat_card('Mappings inbound', (string) $inboundMappingsActive, $inboundMappingsTotal . ' activos/total'); ?>
        <?php echo crm_config_ui_stat_card('Health score medio', (string) $apiHealthAverage, $apiQueuePending . ' jobs pendientes'); ?>
    </div>

    <?php if ($api_flash): ?>
    <div class="rounded-2xl p-4 text-sm <?php echo $api_flash['ok'] ? 'bg-green-50 text-green-800 border border-green-200' : 'bg-red-50 text-red-800 border border-red-200'; ?>">
        <?php echo s($api_flash['msg']); ?>
        <?php if (!empty($api_flash['extra'])): ?>
        <br><code class="mt-2 block font-mono text-xs bg-surface rounded px-3 py-2 border select-all"><?php echo s($api_flash['extra']); ?></code>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($api_new_key): ?>
    <div class="rounded-2xl p-4 bg-amber-50 border border-amber-300 text-sm text-amber-900">
        <strong>Tu nueva API Key (cópiala ahora, no se volverá a mostrar):</strong>
        <code class="mt-2 block font-mono text-sm bg-surface rounded px-3 py-2 border border-amber-300 select-all"><?php echo s($api_new_key); ?></code>
        <?php if ($mcpRevealClientTemplates !== []): ?>
        <div data-mcp-new-key-reveal="1" class="mt-4 rounded-xl border border-amber-300/70 bg-surface/80 p-4 space-y-3">
            <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="font-semibold">Conexión MCP de esta key</p>
                    <p class="text-xs">Usa esta única visualización para guardar la key en el gestor de secretos del agente; Claude Code puede incorporarla al snippet, Codex la lee de <code>MCP_TOKEN</code> al arrancar y VS Code la solicita como input secreto al conectar.</p>
                </div>
                <button type="button" data-mcp-copy-value="<?php echo s($mcpDeveloperEndpoint); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">
                    <i data-core-icon="copy" class="w-3.5 h-3.5" aria-hidden="true"></i> Copiar endpoint
                </button>
            </div>
            <div class="grid grid-cols-1 gap-3 xl:grid-cols-2">
                <?php foreach ($mcpRevealClientTemplates as $client): ?>
                <article class="rounded-xl border border-amber-200 bg-surface p-3 space-y-2">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-amber-100 text-amber-900"><i data-core-icon="<?php echo s($client['icon']); ?>" class="w-4 h-4" aria-hidden="true"></i></span>
                        <strong><?php echo s($client['name']); ?></strong>
                    </div>
                    <?php if ($client['install'] !== ''): ?>
                    <button type="button" data-mcp-copy-value="<?php echo s($client['install']); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Copiar comando</button>
                    <?php endif; ?>
                    <button type="button" data-mcp-copy-value="<?php echo s($client['config']); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Copiar configuración</button>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <nav class="admin-shell-card rounded-[1.5rem] p-5 space-y-4">
        <div class="flex flex-col gap-2 md:flex-row md:items-end md:justify-between">
            <div>
                <p class="label-mono text-secondary">Navegación API</p>
                <h3 class="text-lg font-display font-bold text-primary uppercase tracking-tight">Bloques operativos</h3>
            </div>
            <?php
            echo crm_config_ui_tooltip(
                'Cómo se usa',
                'Primero eliges un dominio operativo y luego la vista concreta dentro de ese dominio. Así se evita mezclar llaves, entradas, salud y documentación en el mismo plano visual.'
            );
            ?>
        </div>
        <div class="ui-selectable-track flex flex-wrap items-center gap-1 rounded-2xl p-1">
            <?php if (!empty($apiSectionPerms['general']) || !empty($apiSectionPerms['keys'])): ?>
                <button type="button" data-api-group="conexion" class="<?php echo $apiNavButtonClass; ?>">Conexión API</button>
            <?php endif; ?>
            <?php if (!empty($apiSectionPerms['automation'])): ?>
                <button type="button" data-api-group="automatizacion" class="<?php echo $apiNavButtonClass; ?>">Accesos externos</button>
            <?php endif; ?>
            <?php if (!empty($apiSectionPerms['webhooks'])): ?>
                <button type="button" data-api-group="saliente" class="<?php echo $apiNavButtonClass; ?>">Webhooks salientes</button>
            <?php endif; ?>
            <?php if (!empty($apiSectionPerms['inbound'])): ?>
                <button type="button" data-api-group="entrada" class="<?php echo $apiNavButtonClass; ?>">Entrada</button>
            <?php endif; ?>
            <?php if (!empty($apiSectionPerms['salud'])): ?>
                <button type="button" data-api-group="observabilidad" class="<?php echo $apiNavButtonClass; ?>">Salud y monitoreo</button>
            <?php endif; ?>
            <?php if (!empty($apiSectionPerms['referencia'])): ?>
                <button type="button" data-api-group="referencia" class="<?php echo $apiNavButtonClass; ?>">Referencia</button>
            <?php endif; ?>
        </div>
        <div id="api-submenu" class="ui-selectable-track mt-4 flex flex-wrap items-center gap-1 rounded-2xl p-1 empty:hidden"></div>
    </nav>

    <?php if (!empty($apiSectionPerms['general'])): ?>
    <section id="api-section-general" data-api-group-owner="conexion" data-api-section="general" class="<?php echo $apiSectionCardClass; ?>">
        <div class="space-y-1">
            <p class="label-mono text-secondary">Ajustes base</p>
            <h3 class="text-xl font-display font-bold text-primary uppercase tracking-tight">Ajustes globales API</h3>
        </div>
        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input type="hidden" name="_action" value="save_api_settings">
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">CORS allow origins</span>
                <input type="text" name="cors_allow_origins" value="<?php echo s((string) ($api_settings['cors_allow_origins'] ?? '*')); ?>" class="<?php echo ui_field_classes('text'); ?>" placeholder="* o https://app.com,https://otra.com">
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Rate limit por minuto</span>
                <input type="number" min="1" max="5000" name="rate_limit_per_min" value="<?php echo (int) ($api_settings['rate_limit_per_min'] ?? 60); ?>" class="<?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Ventana (segundos)</span>
                <input type="number" min="10" max="3600" name="rate_limit_window_sec" value="<?php echo (int) ($api_settings['rate_limit_window_sec'] ?? 60); ?>" class="<?php echo ui_field_classes('text'); ?>">
            </label>
            <div class="md:col-span-3">
                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">Guardar ajustes</button>
            </div>
        </form>
    </section>

    <section data-api-group-owner="conexion" data-api-section="general" class="<?php echo $apiSectionCardClass; ?>">
        <div class="space-y-1">
            <p class="label-mono text-secondary">Gobierno de consumo</p>
            <h3 class="text-xl font-display font-bold text-primary uppercase tracking-tight">Cuotas Integraciones Externas</h3>
        </div>
        <p class="text-xs text-secondary">
            Limita peticiones por proveedor/minuto para evitar picos de consumo cuando se ejecutan batches concurrentes.
        </p>

        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input type="hidden" name="_action" value="save_integration_rate_limit">
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Provider</span>
                <input type="text" name="provider" required class="<?php echo ui_field_classes('text'); ?>" placeholder="apify, wordpress, woocommerce...">
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Req/min</span>
                <input type="number" min="1" max="100000" name="max_requests_per_min" value="120" class="<?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Estado</span>
                <select name="is_active" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="1">Activo</option>
                    <option value="0">Desactivado (sin límite)</option>
                </select>
            </label>
            <div class="text-sm flex items-end">
                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex w-full">
                    Guardar cuota
                </button>
            </div>
        </form>

        <?php if (empty($integrationRateRows)): ?>
            <p class="text-sm text-secondary">No hay cuotas personalizadas. Se aplica el valor por defecto del core.</p>
        <?php else: ?>
            <div class="overflow-x-auto rounded-lg border border-neutral">
                <table class="w-full text-sm">
                    <thead class="bg-neutral text-left">
                        <tr>
                            <th class="px-4 py-2 font-medium">Provider</th>
                            <th class="px-4 py-2 font-medium">Req/min</th>
                            <th class="px-4 py-2 font-medium">Estado</th>
                            <th class="px-4 py-2 font-medium">Actualizado</th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral">
                        <?php foreach ($integrationRateRows as $row): ?>
                            <tr>
                                <td class="px-4 py-2 font-mono text-xs"><?php echo s((string) ($row['provider'] ?? '')); ?></td>
                                <td class="px-4 py-2"><?php echo (int) ($row['max_requests_per_min'] ?? 0); ?></td>
                                <td class="px-4 py-2">
                                    <?php if ((int) ($row['is_active'] ?? 1) === 1): ?>
                                        <span class="<?php echo ui_badge_classes('green', 'soft', 'xs'); ?>">Activo</span>
                                    <?php else: ?>
                                        <span class="<?php echo ui_badge_classes('amber', 'soft', 'xs'); ?>">Desactivado</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-2 text-xs text-secondary">
                                    <?php echo !empty($row['updated_at']) ? s(substr((string) $row['updated_at'], 0, 16)) : '—'; ?>
                                </td>
                                <td class="px-4 py-2">
                                    <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="flex items-center gap-2">
                                        <input type="hidden" name="_action" value="save_integration_rate_limit">
                                        <input type="hidden" name="provider" value="<?php echo s((string) ($row['provider'] ?? '')); ?>">
                                        <input type="number" min="1" max="100000" name="max_requests_per_min" value="<?php echo (int) ($row['max_requests_per_min'] ?? 120); ?>" class="<?php echo ui_field_classes('text', 'sm', 'auto'); ?> w-24">
                                        <select name="is_active" class="<?php echo ui_field_classes('select', 'sm', 'auto'); ?>">
                                            <option value="1" <?php echo ((int) ($row['is_active'] ?? 1) === 1) ? 'selected' : ''; ?>>Activo</option>
                                            <option value="0" <?php echo ((int) ($row['is_active'] ?? 1) !== 1) ? 'selected' : ''; ?>>Sin límite</option>
                                        </select>
                                        <button type="submit" class="text-xs text-tertiary hover:underline">Actualizar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if (!empty($apiSectionPerms['automation'])): ?>
    <section data-api-group-owner="automatizacion" data-api-section="automation" class="<?php echo $apiSectionCardClass; ?>">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
            <div class="space-y-2">
                <p class="label-mono text-secondary">Credenciales especializadas</p>
                <h3 class="text-xl font-display font-bold text-primary uppercase tracking-tight">Acceso externo · Extracciones</h3>
                <?php echo crm_config_ui_tooltip('Acceso externo de extracciones', 'Este bloque activa la integración, acota IPs y define permisos operativos sobre extracciones. Las credenciales reales viven en API Keys estándar del CRM.'); ?>
            </div>
            <div class="inline-flex items-center gap-2 rounded-full border border-neutral px-3 py-1 text-[10px] font-mono uppercase text-secondary">
                <span class="inline-flex h-2 w-2 rounded-full" style="background:<?php echo !empty($extractions_integration['is_enabled']) ? 'var(--color-tertiary)' : '#94a3b8'; ?>"></span>
                <?php echo !empty($extractions_integration['is_enabled']) ? 'Activo' : 'Inactivo'; ?>
            </div>
        </div>

        <div class="rounded-[1.5rem] border border-emerald-200 bg-emerald-50 p-4 space-y-2">
            <p class="text-sm font-medium text-emerald-800">Modo recomendado</p>
            <p class="text-xs text-emerald-900">
                Crea una API key estándar con scopes <code>extractions:read</code> y/o <code>extractions:write</code>.
                Este panel ya no gestiona credenciales heredadas y asume API keys estándar del CRM.
            </p>
            <p class="text-xs text-emerald-900">
                Para que <code>list_extractions</code> devuelva datos deben estar activos el scope
                <code>extractions:read</code> de la API key y los checkboxes <strong>Habilitar integración</strong> y
                <strong>Leer registros</strong> de este bloque.
            </p>
        </div>

        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <input type="hidden" name="_action" value="save_extractions_integration">
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="ext_is_enabled" value="1" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($extractions_integration['is_enabled']) ? 'checked' : ''; ?>>
                Habilitar integración de extracciones
            </label>
            <div></div>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">IPs permitidas (opcional)</span>
                <input type="text" name="ext_allowed_ips" value="<?php echo s((string) ($extractions_integration['allowed_ips'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>" placeholder="1.2.3.4, 5.6.7.8">
            </label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="ext_can_read_records" value="1" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($extractions_integration['can_read_records']) ? 'checked' : ''; ?>> Leer registros</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="ext_can_mark_contacted" value="1" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($extractions_integration['can_mark_contacted']) ? 'checked' : ''; ?>> Marcar contactado</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="ext_can_update_contact_status" value="1" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($extractions_integration['can_update_contact_status']) ? 'checked' : ''; ?>> Cambiar estado de contacto</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="ext_can_append_note" value="1" class="<?php echo ui_field_classes('choice'); ?>" <?php echo !empty($extractions_integration['can_append_note']) ? 'checked' : ''; ?>> Añadir nota automática</label>
            </div>
            <div class="md:col-span-2 flex justify-end">
                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">Guardar integración</button>
            </div>
        </form>

        <div class="grid grid-cols-1 gap-4 rounded-[1.5rem] border border-secondary/10 bg-surface/70 p-4 lg:grid-cols-[1fr_auto]">
            <div class="space-y-2 text-sm">
                <p><strong>Base URL tenant:</strong> <span class="font-mono text-xs"><?php echo s(extractions_integration_base_url()); ?></span></p>
                <p><strong>Scopes recomendados:</strong> <span class="font-mono text-xs">extractions:read, extractions:write</span></p>
                <p><strong>Headers recomendados:</strong> <span class="font-mono text-xs">Authorization: Bearer crm_... o X-API-Key</span></p>
            </div>
            <div class="flex items-start justify-between gap-3 rounded-[1.25rem] border border-secondary/10 bg-neutral/20 px-4 py-3 text-xs text-secondary">
                <span>Gestiona las API keys estándar desde la sección <strong>API Keys</strong>.</span>
                <?php echo crm_config_ui_tooltip('Acceso externo', 'Este bloque solo gobierna feature flag, IPs permitidas y permisos operativos de extracciones. Las credenciales viven en API Keys, la plantilla JSON en Referencia y los logs en Salud y monitoreo.'); ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($apiSectionPerms['salud'])): ?>
    <section data-api-group-owner="observabilidad" data-api-section="salud" class="<?php echo $apiSectionCardClass; ?>">
        <h3 class="font-medium text-primary">Salud de Integraciones</h3>
        <p class="text-xs text-secondary">
            Resumen de las últimas 24 horas según logs del core.
        </p>

        <?php if (empty($integrationHealthRows)): ?>
            <p class="text-sm text-secondary">Sin actividad registrada todavía.</p>
        <?php else: ?>
            <div class="overflow-x-auto rounded-lg border border-neutral">
                <table class="w-full text-sm">
                    <thead class="bg-neutral text-left">
                        <tr>
                            <th class="px-4 py-2 font-medium">Provider</th>
                            <th class="px-4 py-2 font-medium">Total</th>
                            <th class="px-4 py-2 font-medium">OK</th>
                            <th class="px-4 py-2 font-medium">Fallos</th>
                            <th class="px-4 py-2 font-medium">Success %</th>
                            <th class="px-4 py-2 font-medium">Latencia media</th>
                            <th class="px-4 py-2 font-medium">Última actividad</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral">
                        <?php foreach ($integrationHealthRows as $row): ?>
                            <?php
                            $total = (int) ($row['total_requests'] ?? 0);
                            $ok = (int) ($row['success_requests'] ?? 0);
                            $fail = (int) ($row['failed_requests'] ?? 0);
                            $successPct = $total > 0 ? round(($ok * 100) / $total, 1) : 0;
                            $avgMs = (int) round((float) ($row['avg_duration_ms'] ?? 0));
                            ?>
                            <tr>
                                <td class="px-4 py-2 font-mono text-xs"><?php echo s((string) ($row['provider'] ?? '')); ?></td>
                                <td class="px-4 py-2"><?php echo $total; ?></td>
                                <td class="px-4 py-2 text-green-700"><?php echo $ok; ?></td>
                                <td class="px-4 py-2 <?php echo $fail > 0 ? 'text-red-700' : 'text-secondary'; ?>"><?php echo $fail; ?></td>
                                <td class="px-4 py-2"><?php echo s((string) $successPct); ?>%</td>
                                <td class="px-4 py-2"><?php echo $avgMs; ?> ms</td>
                                <td class="px-4 py-2 text-xs text-secondary">
                                    <?php echo !empty($row['last_seen_at']) ? s(substr((string) $row['last_seen_at'], 0, 16)) : '—'; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="pt-2 border-t border-neutral/70">
            <h4 class="font-medium text-sm mb-2 text-primary">Últimos errores</h4>
            <?php if (empty($integrationErrorRows)): ?>
                <p class="text-sm text-secondary">No hay errores recientes.</p>
            <?php else: ?>
                <div class="overflow-x-auto rounded-lg border border-neutral">
                    <table class="w-full text-xs">
                        <thead class="bg-neutral text-left">
                            <tr>
                                <th class="px-3 py-2 font-medium">Fecha</th>
                                <th class="px-3 py-2 font-medium">Provider</th>
                                <th class="px-3 py-2 font-medium">Operación</th>
                                <th class="px-3 py-2 font-medium">Método</th>
                                <th class="px-3 py-2 font-medium">Status</th>
                                <th class="px-3 py-2 font-medium">Error</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral">
                            <?php foreach ($integrationErrorRows as $row): ?>
                                <tr>
                                    <td class="px-3 py-2"><?php echo !empty($row['created_at']) ? s(substr((string) $row['created_at'], 0, 16)) : '—'; ?></td>
                                    <td class="px-3 py-2 font-mono"><?php echo s((string) ($row['provider'] ?? '')); ?></td>
                                    <td class="px-3 py-2"><?php echo s((string) ($row['operation'] ?? '')); ?></td>
                                    <td class="px-3 py-2"><?php echo s((string) ($row['method'] ?? '')); ?></td>
                                    <td class="px-3 py-2"><?php echo (int) ($row['status_code'] ?? 0); ?></td>
                                    <td class="px-3 py-2" title="<?php echo s((string) ($row['endpoint'] ?? '')); ?>">
                                        <?php echo s(mb_substr((string) ($row['error_message'] ?? ''), 0, 140)); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section id="api-section-salud-sistema" data-api-group-owner="observabilidad" data-api-section="salud" class="<?php echo $apiSectionCardClass; ?>">
        <h3 class="font-medium text-primary">Estado del sistema</h3>
        <p class="text-xs text-secondary">
            Datos capturados por el cron unificado (<code>bin/cron_entry.php</code>).
        </p>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                <p class="text-xs label-mono text-secondary">Cola pendiente</p>
                <p class="text-xl font-semibold text-primary"><?php echo (int) $queueHealth['pending']; ?></p>
            </div>
            <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                <p class="text-xs label-mono text-secondary">Fallidos acumulados</p>
                <p class="text-xl font-semibold <?php echo ((int) $queueHealth['failed'] > 0) ? 'text-red-700' : 'text-green-700'; ?>"><?php echo (int) $queueHealth['failed']; ?></p>
            </div>
            <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                <p class="text-xs label-mono text-secondary">Procesados último ciclo</p>
                <p class="text-xl font-semibold text-primary"><?php echo (int) $queueHealth['processed_last']; ?></p>
            </div>
            <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                <p class="text-xs label-mono text-secondary">Edad cola más antigua</p>
                <p class="text-xl font-semibold text-primary"><?php echo (int) round(((int) $queueHealth['oldest_age']) / 60); ?> min</p>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                <p class="text-xs label-mono text-secondary">Health medio clientes</p>
                <p class="text-xl font-semibold text-primary"><?php echo (int) $healthScoreSummary['avg_score']; ?>/100</p>
            </div>
            <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                <p class="text-xs label-mono text-secondary">Clientes en riesgo (&lt;50)</p>
                <p class="text-xl font-semibold <?php echo ((int) $healthScoreSummary['low_count'] > 0) ? 'text-amber-700' : 'text-green-700'; ?>"><?php echo (int) $healthScoreSummary['low_count']; ?></p>
            </div>
            <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                <p class="text-xs label-mono text-secondary">Snapshots calculados</p>
                <p class="text-xl font-semibold text-primary"><?php echo (int) $healthScoreSummary['total']; ?></p>
            </div>
        </div>

        <p class="text-xs text-secondary">
            Última captura worker:
            <strong><?php echo !empty($queueHealth['last_seen_at']) ? s(substr((string) $queueHealth['last_seen_at'], 0, 19)) : '—'; ?></strong>
            · Último cálculo health:
            <strong><?php echo !empty($healthScoreSummary['last_calculated_at']) ? s(substr((string) $healthScoreSummary['last_calculated_at'], 0, 19)) : '—'; ?></strong>
        </p>

        <div class="pt-2 border-t border-neutral">
            <h4 class="font-medium mb-2 text-primary">Push Health</h4>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                    <p class="text-xs label-mono text-secondary">VAPID configurado</p>
                    <p class="text-base font-semibold <?php echo !empty($pushHealth['vapid_configured']) ? 'text-green-700' : 'text-red-700'; ?>">
                        <?php echo !empty($pushHealth['vapid_configured']) ? 'Sí' : 'No'; ?>
                    </p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                    <p class="text-xs label-mono text-secondary">Subscripciones activas</p>
                    <p class="text-xl font-semibold text-primary">
                        <?php echo (int) $pushHealth['subscriptions_active']; ?> / <?php echo (int) $pushHealth['subscriptions_total']; ?>
                    </p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                    <p class="text-xs label-mono text-secondary">Push entregados 24h</p>
                    <p class="text-xl font-semibold text-green-700"><?php echo (int) $pushHealth['push_delivered_24h']; ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                    <p class="text-xs label-mono text-secondary">Push fallidos 24h</p>
                    <p class="text-xl font-semibold <?php echo ((int) $pushHealth['push_failed_24h'] > 0) ? 'text-red-700' : 'text-green-700'; ?>">
                        <?php echo (int) $pushHealth['push_failed_24h']; ?>
                    </p>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-3">
                <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                    <p class="text-xs label-mono text-secondary">Mi permiso navegador</p>
                    <p id="push-health-browser-permission" class="text-base font-semibold text-primary">Detectando...</p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                    <p class="text-xs label-mono text-secondary">Mi suscripción activa (DB)</p>
                    <p class="text-xl font-semibold text-primary"><?php echo (int) $pushHealth['my_subscriptions_active']; ?></p>
                </div>
                <div class="rounded-2xl border border-secondary/10 bg-surface/70 p-4">
                    <p class="text-xs label-mono text-secondary">Mi SW + PushManager</p>
                    <p id="push-health-client-ready" class="text-base font-semibold text-primary">Detectando...</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 mt-3">
                <button type="button" id="push-health-request-permission" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                    Solicitar permiso push
                </button>
                <button type="button" id="push-health-send-test" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                    Enviar push de prueba (a mí)
                </button>
                <span id="push-health-feedback" class="text-xs text-secondary"></span>
            </div>
            <p class="text-xs mt-2 text-secondary">
                Último push registrado:
                <strong><?php echo !empty($pushHealth['last_push_at']) ? s(substr((string) $pushHealth['last_push_at'], 0, 19)) : '—'; ?></strong>
            </p>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($apiSectionPerms['inbound'])): ?>
    <section id="api-section-inbound" data-api-group-owner="entrada" data-api-section="inbound" class="<?php echo $apiSectionCardClass; ?>">
        <h3 class="font-medium text-primary">Webhooks de entrada</h3>
        <p class="text-xs text-secondary">
            Recibe eventos externos por REST y mapéalos a prospecto/cliente/tarea.
            Endpoint: <code class="bg-neutral px-1 py-0.5 rounded">POST /api/v1/inbound/{event_name}</code>
        </p>

        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input type="hidden" name="_action" value="create_inbound_mapping">
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Nombre</span>
                <input type="text" name="inb_name" required class="<?php echo ui_field_classes('text'); ?>" placeholder="Leads Facebook">
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Event name</span>
                <input type="text" name="inb_event_name" required class="<?php echo ui_field_classes('text'); ?>" placeholder="facebook.lead.created">
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Entidad destino</span>
                <select name="inb_target_entity" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="prospect">Prospect</option>
                    <option value="client">Client</option>
                    <option value="task">Task</option>
                </select>
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Activo</span>
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="inb_is_active" checked class="<?php echo ui_field_classes('choice'); ?>">
                    <span>Habilitado</span>
                </label>
            </label>
            <label class="text-sm md:col-span-2">
                <span class="<?php echo ui_field_label_classes(); ?>">Field map JSON</span>
                <textarea name="inb_field_map_json" rows="3" class="<?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?> text-xs" placeholder="{&quot;full_name&quot;:&quot;name&quot;,&quot;mail&quot;:&quot;email&quot;,&quot;mobile&quot;:&quot;phone&quot;,&quot;utm_source&quot;:&quot;source&quot;}"></textarea>
            </label>
            <label class="text-sm md:col-span-2">
                <span class="<?php echo ui_field_label_classes(); ?>">Transformation rules JSON (opcional)</span>
                <textarea name="inb_rules_json" rows="2" class="<?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?> text-xs" placeholder="{&quot;email&quot;:&quot;lower&quot;,&quot;phone&quot;:&quot;phone_digits&quot;}"></textarea>
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Validar firma HMAC</span>
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="inb_require_signature" value="1" class="<?php echo ui_field_classes('choice'); ?>">
                    <span>Requerir <code>X-CRM-Signature</code></span>
                </label>
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Signing secret (opcional)</span>
                <input type="text" name="inb_signing_secret" class="<?php echo ui_field_classes('text', 'md', 'block', 'mono'); ?> text-xs" placeholder="si vacío y firma activa, se genera automático">
            </label>
            <div class="md:col-span-2">
                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">Crear regla de entrada</button>
            </div>
        </form>

        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="grid grid-cols-1 md:grid-cols-2 gap-3 border-t border-neutral pt-4">
            <input type="hidden" name="_action" value="update_inbound_mapping">
            <label class="text-sm md:col-span-2">
                <span class="<?php echo ui_field_label_classes(); ?>">Selecciona mapping a editar</span>
                <select id="inb-edit-select" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="">-- Seleccionar --</option>
                    <?php foreach ($inboundMappings as $mapping): ?>
                        <option
                            value="<?php echo (int) ($mapping['id'] ?? 0); ?>"
                            data-name="<?php echo s((string) ($mapping['name'] ?? '')); ?>"
                            data-event="<?php echo s((string) ($mapping['event_name'] ?? '')); ?>"
                            data-target="<?php echo s((string) ($mapping['target_entity'] ?? 'prospect')); ?>"
                            data-map="<?php echo s((string) ($mapping['field_map_json'] ?? '{}')); ?>"
                            data-rules="<?php echo s((string) ($mapping['transformation_rules_json'] ?? '{}')); ?>"
                            data-active="<?php echo ((int) ($mapping['is_active'] ?? 0) === 1) ? '1' : '0'; ?>"
                            data-signature="<?php echo ((int) ($mapping['require_signature'] ?? 0) === 1) ? '1' : '0'; ?>"
                            data-secret="<?php echo s((string) ($mapping['signing_secret'] ?? '')); ?>"
                        ><?php echo s((string) ($mapping['event_name'] ?? '')); ?> · <?php echo s((string) ($mapping['name'] ?? '')); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <input type="hidden" name="mapping_id" id="inb_edit_mapping_id" value="">
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Nombre</span>
                <input type="text" id="inb_edit_name" name="inb_name" class="<?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Event name</span>
                <input type="text" id="inb_edit_event" name="inb_event_name" class="<?php echo ui_field_classes('text'); ?>">
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Entidad destino</span>
                <select id="inb_edit_target" name="inb_target_entity" class="<?php echo ui_field_classes('select'); ?>">
                    <option value="prospect">Prospect</option>
                    <option value="client">Client</option>
                    <option value="task">Task</option>
                </select>
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Activo</span>
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" id="inb_edit_active" name="inb_is_active" class="<?php echo ui_field_classes('choice'); ?>">
                    <span>Habilitado</span>
                </label>
            </label>
            <label class="text-sm md:col-span-2">
                <span class="<?php echo ui_field_label_classes(); ?>">Field map JSON</span>
                <textarea id="inb_edit_map" name="inb_field_map_json" rows="3" class="<?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?> text-xs"></textarea>
            </label>
            <label class="text-sm md:col-span-2">
                <span class="<?php echo ui_field_label_classes(); ?>">Transformation rules JSON</span>
                <textarea id="inb_edit_rules" name="inb_rules_json" rows="2" class="<?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?> text-xs"></textarea>
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Firma HMAC</span>
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" id="inb_edit_signature" name="inb_require_signature" class="<?php echo ui_field_classes('choice'); ?>">
                    <span>Requerir firma</span>
                </label>
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Signing secret</span>
                <input type="text" id="inb_edit_secret" name="inb_signing_secret" class="<?php echo ui_field_classes('text', 'md', 'block', 'mono'); ?> text-xs">
            </label>
            <div class="md:col-span-2">
                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">Guardar edición</button>
            </div>
        </form>

        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="grid grid-cols-1 gap-3 border-t border-neutral pt-4">
            <input type="hidden" name="_action" value="test_inbound_mapping">
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Mapping para test</span>
                <select name="mapping_id" class="<?php echo ui_field_classes('select'); ?>">
                    <?php foreach ($inboundMappings as $mapping): ?>
                        <option value="<?php echo (int) ($mapping['id'] ?? 0); ?>"><?php echo s((string) ($mapping['event_name'] ?? '')); ?> · <?php echo s((string) ($mapping['name'] ?? '')); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="text-sm">
                <span class="<?php echo ui_field_label_classes(); ?>">Payload JSON de prueba</span>
                <textarea name="inb_test_payload_json" rows="4" class="<?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?> text-xs" placeholder="{&quot;full_name&quot;:&quot;Juan Pérez&quot;,&quot;mail&quot;:&quot;JUAN@MAIL.COM&quot;,&quot;mobile&quot;:&quot;+34 600 11 22 33&quot;}"></textarea>
            </label>
            <label class="text-sm inline-flex items-center gap-2">
                <input type="checkbox" name="inb_test_ingest_real" value="1" class="<?php echo ui_field_classes('choice'); ?>">
                <span>Ejecutar ingesta real (crea entidad destino)</span>
            </label>
            <label class="text-sm inline-flex items-center gap-2">
                <input type="checkbox" name="inb_test_sandbox" value="1" checked class="<?php echo ui_field_classes('choice'); ?>">
                <span>Modo sandbox ([TEST-INBOUND])</span>
            </label>
            <div>
                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">Probar mapping</button>
            </div>
        </form>
        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="pt-1">
            <input type="hidden" name="_action" value="cleanup_inbound_sandbox">
            <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?>" hx-confirm="¿Limpiar artefactos sandbox [TEST-INBOUND]?">Limpiar sandbox</button>
        </form>

        <?php if (is_array($inbound_test_result)): ?>
            <div class="rounded-lg border border-neutral p-3 text-xs font-mono space-y-2">
                <div><strong>Resultado test:</strong> mapping #<?php echo (int) ($inbound_test_result['mapping_id'] ?? 0); ?> · <?php echo s((string) ($inbound_test_result['event_name'] ?? '')); ?> → <?php echo s((string) ($inbound_test_result['target_entity'] ?? '')); ?></div>
                <?php if (!empty($inbound_test_result['sandbox_mode'])): ?>
                    <div><strong>Sandbox:</strong> ON ([TEST-INBOUND])</div>
                <?php endif; ?>
                <div><strong>Input:</strong><pre class="whitespace-pre-wrap"><?php echo s(json_encode($inbound_test_result['input'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)); ?></pre></div>
                <div><strong>Mapped:</strong><pre class="whitespace-pre-wrap"><?php echo s(json_encode($inbound_test_result['mapped'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)); ?></pre></div>
                <div><strong>Transformed:</strong><pre class="whitespace-pre-wrap"><?php echo s(json_encode($inbound_test_result['transformed'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)); ?></pre></div>
                <?php if (!empty($inbound_test_result['ingest_real'])): ?>
                    <?php if (!empty($inbound_test_result['ingest_error'])): ?>
                        <div><strong>Ingesta real:</strong> <span class="text-red-700"><?php echo s((string) $inbound_test_result['ingest_error']); ?></span></div>
                    <?php else: ?>
                        <div><strong>Ingesta real:</strong> creado <?php echo s((string) ($inbound_test_result['ingested_entity_type'] ?? '')); ?> #<?php echo (int) ($inbound_test_result['ingested_entity_id'] ?? 0); ?></div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($inboundMappings)): ?>
            <p class="text-sm text-secondary">Sin mappings inbound creados.</p>
        <?php else: ?>
            <div class="overflow-x-auto rounded-lg border border-neutral">
                <table class="w-full text-sm">
                    <thead class="bg-neutral text-left">
                        <tr>
                            <th class="px-3 py-2 font-medium">Evento</th>
                            <th class="px-3 py-2 font-medium">Nombre</th>
                            <th class="px-3 py-2 font-medium">Target</th>
                            <th class="px-3 py-2 font-medium">Firma</th>
                            <th class="px-3 py-2 font-medium">Activo</th>
                            <th class="px-3 py-2 font-medium">Map</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral">
                        <?php foreach ($inboundMappings as $mapping): ?>
                            <tr>
                                <td class="px-3 py-2 font-mono text-xs"><?php echo s((string) ($mapping['event_name'] ?? '')); ?></td>
                                <td class="px-3 py-2"><?php echo s((string) ($mapping['name'] ?? '')); ?></td>
                                <td class="px-3 py-2"><?php echo s((string) ($mapping['target_entity'] ?? '')); ?></td>
                                <td class="px-3 py-2 text-xs">
                                    <?php if ((int) ($mapping['require_signature'] ?? 0) === 1): ?>
                                        <span class="text-green-700">HMAC ON</span>
                                    <?php else: ?>
                                        <span class="text-secondary">OFF</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2 text-xs"><?php echo ((int) ($mapping['is_active'] ?? 0) === 1) ? 'Sí' : 'No'; ?></td>
                                <td class="px-3 py-2">
                                    <code class="text-[10px]"><?php echo s(mb_substr((string) ($mapping['field_map_json'] ?? '{}'), 0, 90)); ?></code>
                                </td>
                                <td class="px-3 py-2">
                                    <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion">
                                        <input type="hidden" name="_action" value="delete_inbound_mapping">
                                        <input type="hidden" name="mapping_id" value="<?php echo (int) ($mapping['id'] ?? 0); ?>">
                                        <button type="submit" class="text-xs text-red-700 hover:underline" hx-confirm="¿Eliminar mapping inbound?">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="border-t border-neutral pt-4 space-y-3">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <h4 class="font-medium text-sm text-primary">Registro de entradas</h4>
                <a href="<?php echo s($buildConfigApiRouterUrl(['export' => 'inbound_logs'])); ?>"
                   class="px-3 py-1.5 text-xs rounded-md border border-neutral hover:border-tertiary/40">
                    Exportar CSV
                </a>
            </div>
            <form hx-get="router.php" hx-target="#config-seccion" hx-swap="innerHTML" class="grid grid-cols-1 md:grid-cols-5 gap-2">
                <input type="hidden" name="view" value="configuracion_api">
                <label class="text-xs">
                    <span class="<?php echo ui_field_label_classes('sm'); ?>">Estado</span>
                    <select name="inb_log_status" class="<?php echo ui_field_classes('select', 'sm'); ?>">
                        <option value="">Todos</option>
                        <option value="processed" <?php echo $inboundLogFilters['status'] === 'processed' ? 'selected' : ''; ?>>processed</option>
                        <option value="failed" <?php echo $inboundLogFilters['status'] === 'failed' ? 'selected' : ''; ?>>failed</option>
                        <option value="ignored" <?php echo $inboundLogFilters['status'] === 'ignored' ? 'selected' : ''; ?>>ignored</option>
                    </select>
                </label>
                <label class="text-xs">
                    <span class="<?php echo ui_field_label_classes('sm'); ?>">Evento contiene</span>
                    <input type="text" name="inb_log_event" value="<?php echo s($inboundLogFilters['event']); ?>" class="<?php echo ui_field_classes('text', 'sm'); ?>" placeholder="facebook.lead">
                </label>
                <label class="text-xs">
                    <span class="<?php echo ui_field_label_classes('sm'); ?>">Mapping</span>
                    <select name="inb_log_mapping_id" class="<?php echo ui_field_classes('select', 'sm'); ?>">
                        <option value="0">Todos</option>
                        <?php foreach ($inboundMappings as $mapping): ?>
                            <option value="<?php echo (int) ($mapping['id'] ?? 0); ?>" <?php echo ((int) $inboundLogFilters['mapping_id'] === (int) ($mapping['id'] ?? 0)) ? 'selected' : ''; ?>>
                                #<?php echo (int) ($mapping['id'] ?? 0); ?> · <?php echo s((string) ($mapping['event_name'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="text-xs flex items-end">
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex w-full">Filtrar logs</button>
                </div>
                <div class="text-xs flex items-end">
                    <a href="router.php?view=configuracion_api" hx-get="router.php?view=configuracion_api" hx-target="#config-seccion" class="w-full text-center px-3 py-1.5 rounded-md border border-neutral hover:border-tertiary/40">Limpiar</a>
                </div>
            </form>
            <?php ob_start(); ?>
            <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_320px] gap-3">
                <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="space-y-3">
                    <input type="hidden" name="_action" value="purge_inbound_logs_range">
                    <div>
                        <h5 class="font-medium text-sm text-primary">Borrar por fechas</h5>
                        <p class="text-xs text-secondary">Lo que llegó de fuera y ya se procesó, dentro del intervalo que elijas.</p>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <label class="text-xs">
                            <span class="<?php echo ui_field_label_classes('sm'); ?>">Desde</span>
                            <input type="date" name="purge_from" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                        </label>
                        <label class="text-xs">
                            <span class="<?php echo ui_field_label_classes('sm'); ?>">Hasta</span>
                            <input type="date" name="purge_to" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                        </label>
                    </div>
                    <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?>" hx-confirm="¿Borrar el registro de entradas de ese rango?">Borrar rango</button>
                </form>
                <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="space-y-3">
                    <input type="hidden" name="_action" value="purge_inbound_logs_keep_latest">
                    <div>
                        <h5 class="font-medium text-sm text-primary">Borrar las más antiguas</h5>
                        <p class="text-xs text-secondary">Se queda sólo con las entradas más recientes.</p>
                    </div>
                    <label class="text-xs">
                        <span class="<?php echo ui_field_label_classes('sm'); ?>">Cuántas conservar</span>
                        <input type="number" min="0" name="keep_latest" value="500" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                    </label>
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>" hx-confirm="Se conservarán sólo las entradas más recientes que indicas y el resto se borrará. ¿Seguir?">Borrar las más antiguas</button>
                </form>
            </div>
            <?php echo crm_config_ui_danger_zone(
                'Borrar el registro de entradas',
                'Es la prueba de qué envió cada aplicación conectada. Lo que se borre aquí no se puede recuperar.',
                (string) ob_get_clean()
            ); ?>

            <?php if (empty($inboundLogs)): ?>
                <p class="text-xs text-secondary">Sin registros para este filtro.</p>
            <?php else: ?>
                <div class="overflow-x-auto rounded-lg border border-neutral">
                    <table class="w-full text-xs">
                        <thead class="bg-neutral text-left">
                            <tr>
                                <th class="px-2 py-1.5">Fecha</th>
                                <th class="px-2 py-1.5">Evento</th>
                                <th class="px-2 py-1.5">Estado</th>
                                <th class="px-2 py-1.5">Mapping</th>
                                <th class="px-2 py-1.5">Entidad creada</th>
                                <th class="px-2 py-1.5">Idempotency</th>
                                <th class="px-2 py-1.5">Mensaje</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral">
                            <?php foreach ($inboundLogs as $log): ?>
                                <tr>
                                    <td class="px-2 py-1.5"><?php echo !empty($log['created_at']) ? s(substr((string) $log['created_at'], 0, 19)) : '—'; ?></td>
                                    <td class="px-2 py-1.5 font-mono"><?php echo s((string) ($log['event_name'] ?? '')); ?></td>
                                    <td class="px-2 py-1.5"><?php echo s((string) ($log['status'] ?? '')); ?></td>
                                    <td class="px-2 py-1.5"><?php echo (int) ($log['mapping_id'] ?? 0); ?> <?php echo !empty($log['mapping_name']) ? ('· ' . s((string) $log['mapping_name'])) : ''; ?></td>
                                    <td class="px-2 py-1.5"><?php echo s((string) ($log['created_entity_type'] ?? '')); ?> <?php echo !empty($log['created_entity_id']) ? ('#' . (int) $log['created_entity_id']) : ''; ?></td>
                                    <td class="px-2 py-1.5 font-mono"><?php echo s((string) ($log['idempotency_key'] ?? '')); ?></td>
                                    <td class="px-2 py-1.5"><?php echo s((string) ($log['message'] ?? '')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $inboundLogsFrom = $inboundLogsTotalRows > 0 ? ($inboundLogsOffset + 1) : 0;
                $inboundLogsTo = $inboundLogsTotalRows > 0 ? min($inboundLogsOffset + count($inboundLogs), $inboundLogsTotalRows) : 0;
                $inboundLogsFooterPath = __DIR__ . '/partials/core_table_footer.php';
                if (is_file($inboundLogsFooterPath)) {
                    $total = $inboundLogsTotalRows;
                    $page = $inboundLogsPage;
                    $perPage = $inboundLogsLimit;
                    $pages = $inboundLogsPages;
                    $from = $inboundLogsFrom;
                    $to = $inboundLogsTo;
                    $baseUrl = 'router.php';
                    $pageParam = 'inb_log_page';
                    $perPageParam = 'inb_log_limit';
                    $target = '#config-seccion';
                    $includeView = false;
                    $extraQuery = array_filter([
                        'view' => 'configuracion_api',
                        'api_keys_page' => $apiKeysPage,
                        'api_keys_limit' => $apiKeysLimit,
                        'webhooks_page' => $webhooksPage,
                        'webhooks_limit' => $webhooksLimit,
                        'inb_log_status' => $inboundLogFilters['status'] ?? '',
                        'inb_log_event' => $inboundLogFilters['event'] ?? '',
                        'inb_log_mapping_id' => (int) ($inboundLogFilters['mapping_id'] ?? 0),
                    ], static fn ($value) => $value !== '' && $value !== null);
                    $perPageSelectId = 'inbound-logs-per-page';
                    include $inboundLogsFooterPath;
                    unset($total, $page, $perPage, $pages, $from, $to, $baseUrl, $pageParam, $perPageParam, $target, $includeView, $extraQuery, $perPageSelectId);
                }
                ?>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($apiSectionPerms['keys'])): ?>
    <!-- API Keys -->
    <section id="api-section-keys" data-api-group-owner="conexion" data-api-section="keys" class="<?php echo $apiSectionCardClass; ?>">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="space-y-1">
                <p class="label-mono text-secondary">Autenticación máquina a máquina</p>
                <h3 class="text-xl font-display font-bold text-primary uppercase tracking-tight">API Keys</h3>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="<?php echo s($buildConfigApiRouterUrl(['export' => 'api_keys'])); ?>"
                   class="px-3 py-1.5 text-sm rounded-md border border-neutral hover:border-tertiary/40">
                    Exportar CSV
                </a>
                <button onclick="window.CorePines.openModal('modal-new-key', { initialFocus: '#config-api-new-key-name' })"
                        class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">
                    + Nueva API Key
                </button>
            </div>
        </div>

        <?php if (empty($apiKeys)): ?>
        <p class="text-sm text-secondary">No hay API keys creadas aún.</p>
        <?php else: ?>
        <div class="overflow-x-auto rounded-lg border border-neutral">
            <table class="w-full text-sm">
                <thead class="bg-neutral text-left">
                    <tr>
                        <th class="px-4 py-2 font-medium">Nombre</th>
                        <th class="px-4 py-2 font-medium">Scopes</th>
                        <th class="px-4 py-2 font-medium">Estado</th>
                        <th class="px-4 py-2 font-medium">Último uso</th>
                        <th class="px-4 py-2 font-medium">Uso total</th>
                        <th class="px-4 py-2 font-medium">Última IP</th>
                        <th class="px-4 py-2 font-medium">Expira</th>
                        <th class="px-4 py-2 font-medium">Rotación</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral">
                    <?php foreach ($apiKeys as $key): ?>
                    <?php $scopes = json_decode((string)($key['scopes'] ?? '[]'), true) ?? []; ?>
                    <tr>
                        <td class="px-4 py-2 font-mono text-xs"><?php echo s($key['name']); ?></td>
                        <td class="px-4 py-2">
                            <div class="flex flex-wrap gap-1">
                            <?php foreach ($scopes as $scope): ?>
                                <span class="text-xs px-1.5 py-0.5 rounded <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($scope); ?></span>
                            <?php endforeach; ?>
                            </div>
                        </td>
                        <td class="px-4 py-2">
                            <?php if ($key['is_active']): ?>
                                <span class="<?php echo ui_badge_classes('green', 'soft', 'xs'); ?>">Activa</span>
                            <?php else: ?>
                                <span class="<?php echo ui_badge_classes('red', 'soft', 'xs'); ?>">Revocada</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-2 text-xs text-secondary">
                            <?php echo $key['last_used_at'] ? s(substr($key['last_used_at'], 0, 16)) : '—'; ?>
                        </td>
                        <td class="px-4 py-2 text-xs text-secondary">
                            <?php echo (int) ($key['requests_count'] ?? 0); ?>
                        </td>
                        <td class="px-4 py-2 text-xs font-mono text-secondary">
                            <?php echo s((string) ($key['last_ip'] ?? '—')); ?>
                        </td>
                        <td class="px-4 py-2 text-xs text-secondary">
                            <?php echo $key['expires_at'] ? s(substr($key['expires_at'], 0, 10)) : 'Nunca'; ?>
                        </td>
                        <td class="px-4 py-2 text-xs text-secondary">
                            <?php echo $key['rotate_after_at'] ? s(substr((string) $key['rotate_after_at'], 0, 10)) : 'Manual'; ?>
                        </td>
                        <td class="px-4 py-2">
                            <div class="flex gap-2">
                                <button
                                    type="button"
                                    class="text-xs text-blue-600 hover:underline"
                                    data-api-key-edit="1"
                                    data-key-id="<?php echo (int) $key['id']; ?>"
                                    data-key-name="<?php echo s((string) $key['name']); ?>"
                                    data-key-scopes="<?php echo s(json_encode($scopes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                                    data-key-expires="<?php echo s((string) ($key['expires_at'] ? substr((string) $key['expires_at'], 0, 10) : '')); ?>"
                                    data-key-rate-limit="<?php echo (int) ($key['rate_limit_per_min'] ?? 0); ?>"
                                    data-key-rotation-days="<?php echo (int) ($key['rotation_interval_days'] ?? 0); ?>"
                                    data-key-active="<?php echo (int) ($key['is_active'] ?? 0); ?>">
                                    Editar
                                </button>
                                <?php if ($key['is_active']): ?>
                                <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion">
                                    <input type="hidden" name="_action" value="revoke_api_key">
                                    <input type="hidden" name="key_id" value="<?php echo (int)$key['id']; ?>">
                                    <button type="submit" class="text-xs text-amber-600 hover:underline">Revocar</button>
                                </form>
                                <?php endif; ?>
                                <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" hx-confirm="¿Eliminar esta API key?">
                                    <input type="hidden" name="_action" value="delete_api_key">
                                    <input type="hidden" name="key_id" value="<?php echo (int)$key['id']; ?>">
                                    <button type="submit" class="text-xs text-red-600 hover:underline">Eliminar</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php
            $apiKeysFrom = $apiKeysTotalRows > 0 ? ($apiKeysOffset + 1) : 0;
            $apiKeysTo = $apiKeysTotalRows > 0 ? min($apiKeysOffset + count($apiKeys), $apiKeysTotalRows) : 0;
            $apiKeysFooterPath = __DIR__ . '/partials/core_table_footer.php';
            if (is_file($apiKeysFooterPath)) {
                $total = $apiKeysTotalRows;
                $page = $apiKeysPage;
                $perPage = $apiKeysLimit;
                $pages = $apiKeysPages;
                $from = $apiKeysFrom;
                $to = $apiKeysTo;
                $baseUrl = 'router.php';
                $pageParam = 'api_keys_page';
                $perPageParam = 'api_keys_limit';
                $target = '#config-seccion';
                $includeView = false;
                $extraQuery = array_filter([
                    'view' => 'configuracion_api',
                    'webhooks_page' => $webhooksPage,
                    'webhooks_limit' => $webhooksLimit,
                    'inb_log_status' => $inboundLogFilters['status'] ?? '',
                    'inb_log_event' => $inboundLogFilters['event'] ?? '',
                    'inb_log_mapping_id' => (int) ($inboundLogFilters['mapping_id'] ?? 0),
                    'inb_log_page' => $inboundLogsPage,
                    'inb_log_limit' => $inboundLogsLimit,
                ], static fn ($value) => $value !== '' && $value !== null);
                $perPageSelectId = 'api-keys-per-page';
                include $apiKeysFooterPath;
                unset($total, $page, $perPage, $pages, $from, $to, $baseUrl, $pageParam, $perPageParam, $target, $includeView, $extraQuery, $perPageSelectId);
            }
            ?>
        <?php endif; ?>
    </section>

    <section data-api-group-owner="observabilidad" data-api-section="salud" class="<?php echo $apiSectionCardClass; ?>">
        <div>
            <h3 class="font-medium text-primary">Uso reciente · Extracciones</h3>
            <p class="text-xs text-secondary">Últimas llamadas externas registradas sobre el acceso especializado de extracciones.</p>
        </div>
        <?php if ($extractions_integration_logs === []): ?>
            <p class="text-sm text-secondary">Todavía no hay actividad registrada.</p>
        <?php else: ?>
            <div class="overflow-x-auto rounded-lg border border-neutral">
                <table class="w-full text-sm">
                    <thead class="bg-neutral text-left">
                        <tr>
                            <th class="px-4 py-2 font-medium">Acción</th>
                            <th class="px-4 py-2 font-medium">Prefijo</th>
                            <th class="px-4 py-2 font-medium">IP</th>
                            <th class="px-4 py-2 font-medium">Fecha</th>
                            <th class="px-4 py-2 font-medium">Meta</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral">
                        <?php foreach ($extractions_integration_logs as $integrationLog): ?>
                            <tr>
                                <td class="px-4 py-2 font-mono text-xs"><?php echo s((string) ($integrationLog['action_name'] ?? '')); ?></td>
                                <td class="px-4 py-2 font-mono text-xs"><?php echo s((string) ($integrationLog['key_prefix'] ?? '')); ?></td>
                                <td class="px-4 py-2 font-mono text-xs"><?php echo s((string) ($integrationLog['request_ip'] ?? '')); ?></td>
                                <td class="px-4 py-2 font-mono text-xs"><?php echo s((string) ($integrationLog['created_at'] ?? '')); ?></td>
                                <td class="px-4 py-2 font-mono text-[11px] break-all"><?php echo s((string) ($integrationLog['request_meta_json'] ?? '{}')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if (!empty($apiSectionPerms['mcp'])): ?>
    <section id="api-section-mcp" data-api-group-owner="conexion" data-api-section="mcp" class="<?php echo $apiSectionCardClass; ?>">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="space-y-2">
                <p class="label-mono text-secondary">Desarrollo de módulos por IA</p>
                <h3 class="text-xl font-display font-bold text-primary uppercase tracking-tight">Conectar agente MCP</h3>
                <p class="max-w-3xl text-sm text-secondary">Entrega a tu agente local contratos públicos y un workspace aislado del tenant. No requiere SSH, SFTP ni acceso al código core.</p>
            </div>
            <button onclick="window.CorePines.openModal('modal-new-key', { initialFocus: '#config-api-new-key-name' })" class="<?php echo ui_button_classes('primary', 'sm'); ?>">
                <i data-core-icon="key-round" class="w-3.5 h-3.5" aria-hidden="true"></i> Crear key de desarrollo
            </button>
        </div>

        <div class="rounded-2xl border border-secondary/10 bg-surface/80 p-4">
            <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div class="min-w-0">
                    <p class="label-mono text-secondary">Endpoint Streamable HTTP</p>
                    <code class="mt-1 block break-all text-xs text-primary"><?php echo s($mcpDeveloperEndpoint); ?></code>
                </div>
                <button type="button" data-mcp-copy-value="<?php echo s($mcpDeveloperEndpoint); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?> shrink-0">
                    <i data-core-icon="copy" class="w-3.5 h-3.5" aria-hidden="true"></i> Copiar endpoint
                </button>
            </div>
        </div>

        <div class="rounded-2xl border border-amber-200 bg-amber-50/80 p-4 text-sm text-amber-950">
            <p class="font-semibold">Pilotos MCP priorizados</p>
            <p class="mt-1 text-xs">Codex, Claude Code y VS Code mantienen configuración Streamable HTTP en este contrato. Crea una key con los seis scopes <code>developer:*</code>, incluido <code>developer:module:read</code> para que el agente pueda revisar su workspace. El secreto se muestra una sola vez: usa la configuración revelada al crearla o define <code>MCP_TOKEN</code> en el almacén de secretos de tu cliente.</p>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            <?php foreach ($mcpClientTemplates as $client): ?>
            <article data-mcp-client="<?php echo s($client['id']); ?>" class="rounded-2xl border border-secondary/10 bg-surface/80 p-4 shadow-[0_18px_40px_-34px_rgba(15,23,42,0.36)] space-y-3">
                <div class="flex items-center gap-3">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-tertiary/10 text-tertiary"><i data-core-icon="<?php echo s($client['icon']); ?>" class="w-5 h-5" aria-hidden="true"></i></span>
                    <div>
                        <h4 class="font-semibold text-primary"><?php echo s($client['name']); ?></h4>
                        <p class="text-[11px] text-secondary"><?php echo ($client['support'] ?? '') === 'pilot' ? 'Piloto MCP priorizado' : 'Configuración MCP'; ?></p>
                    </div>
                </div>
                <p class="min-h-10 text-xs text-secondary"><?php echo s($client['note']); ?></p>
                <div class="flex flex-wrap gap-2">
                    <?php if ($client['install'] !== ''): ?>
                    <button type="button" data-mcp-copy-value="<?php echo s($client['install']); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Copiar comando</button>
                    <?php endif; ?>
                    <button type="button" data-mcp-copy-value="<?php echo s($client['config']); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Copiar configuración</button>
                </div>
                <details>
                    <summary class="cursor-pointer text-xs font-medium text-tertiary">Ver configuración</summary>
                    <pre class="mt-2 max-h-48 overflow-auto rounded-xl bg-neutral/60 p-3 text-[10px] leading-relaxed text-primary whitespace-pre-wrap break-words"><code><?php echo s($client['install'] !== '' ? $client['install'] : $client['config']); ?></code></pre>
                </details>
            </article>
            <?php endforeach; ?>
        </div>

        <p class="text-xs text-secondary">No se publican comandos ni configuraciones para <?php echo s(implode(', ', $mcpUnverifiedClients)); ?> hasta verificar su compatibilidad real con este endpoint.</p>

        <div class="border-t border-secondary/10 pt-5 space-y-3">
            <div>
                <p class="label-mono text-secondary">Contexto para el repositorio del módulo</p>
                <h4 class="font-semibold text-primary">Archivos de instrucciones</h4>
                <p class="mt-1 text-xs text-secondary">Copia estos archivos al proyecto local para que el agente siga el contrato MCP, valide antes de activar y no intente acceder al core.</p>
            </div>
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <?php foreach ($mcpInstructionFiles as $instructionFile): ?>
                <article class="rounded-xl border border-secondary/10 bg-surface/75 p-3 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <code class="font-semibold text-xs text-primary"><?php echo s($instructionFile['filename']); ?></code>
                        <button type="button" data-mcp-copy-value="<?php echo s($instructionFile['content']); ?>" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Copiar</button>
                    </div>
                    <p class="text-[11px] text-secondary">Resource: <code>crm://developer/instructions/module-agents</code></p>
                </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($apiSectionPerms['webhooks'])): ?>
    <!-- Webhooks -->
    <section id="api-section-webhooks" data-api-group-owner="saliente" data-api-section="webhooks" class="<?php echo $apiSectionCardClass; ?>">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="space-y-1">
                <p class="label-mono text-secondary">Salida hacia terceros</p>
                <h3 class="text-xl font-display font-bold text-primary uppercase tracking-tight">Webhooks de salida</h3>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="<?php echo s($buildConfigApiRouterUrl(['export' => 'webhooks'])); ?>"
                   class="px-3 py-1.5 text-sm rounded-md border border-neutral hover:border-tertiary/40">
                    Exportar CSV
                </a>
                <button onclick="window.CorePines.openModal('modal-new-webhook', { initialFocus: '#config-api-new-webhook-name' })"
                        class="<?php echo ui_button_classes('primary', 'md'); ?> inline-flex">
                    + Nuevo Webhook
                </button>
            </div>
        </div>

        <?php if (empty($webhooks)): ?>
        <p class="text-sm text-secondary">No hay webhooks registrados.</p>
        <?php else: ?>
        <?php ob_start(); ?>
        <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_320px] gap-3">
            <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="space-y-3">
                <input type="hidden" name="_action" value="purge_webhook_deliveries_range">
                <div>
                    <h4 class="font-medium text-sm text-primary">Borrar por fechas</h4>
                    <p class="text-xs text-secondary">Sólo los envíos de tus webhooks, dentro del intervalo que elijas.</p>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                    <label class="text-xs">
                        <span class="<?php echo ui_field_label_classes('sm'); ?>">Desde</span>
                        <input type="date" name="purge_from" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                    </label>
                    <label class="text-xs">
                        <span class="<?php echo ui_field_label_classes('sm'); ?>">Hasta</span>
                        <input type="date" name="purge_to" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                    </label>
                </div>
                <button type="submit" class="<?php echo ui_button_classes('danger', 'md'); ?>" hx-confirm="¿Borrar entregas webhook de este rango?">Borrar rango</button>
            </form>
            <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" class="space-y-3">
                <input type="hidden" name="_action" value="purge_webhook_deliveries_keep_latest">
                <div>
                    <h4 class="font-medium text-sm text-primary">Borrar los más antiguos</h4>
                    <p class="text-xs text-secondary">Se queda sólo con los envíos más recientes.</p>
                </div>
                <label class="text-xs">
                    <span class="<?php echo ui_field_label_classes('sm'); ?>">Cuántos conservar</span>
                    <input type="number" min="0" name="keep_latest" value="500" class="<?php echo ui_field_classes('text', 'sm'); ?>">
                </label>
                <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>" hx-confirm="Se conservarán sólo los envíos más recientes que indicas y el resto se borrará. ¿Seguir?">Borrar los más antiguos</button>
            </form>
        </div>
        <?php echo crm_config_ui_danger_zone(
            'Borrar el historial de envíos',
            'Es la prueba de qué mandó el CRM a cada sistema externo. Lo que se borre aquí no se puede recuperar.',
            (string) ob_get_clean()
        ); ?>
        <div class="overflow-x-auto rounded-lg border border-neutral">
            <table class="w-full text-sm">
                <thead class="bg-neutral text-left">
                    <tr>
                        <th class="px-4 py-2 font-medium">Nombre</th>
                        <th class="px-4 py-2 font-medium">URL</th>
                        <th class="px-4 py-2 font-medium">Eventos</th>
                        <th class="px-4 py-2 font-medium">Estado</th>
                        <th class="px-4 py-2 font-medium">Circuit breaker</th>
                        <th class="px-4 py-2 font-medium">Último envío</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral">
                    <?php foreach ($webhooks as $wh): ?>
                    <?php $events = json_decode((string)($wh['events'] ?? '[]'), true) ?? []; ?>
                    <?php $endpointId = (int) ($wh['id'] ?? 0); ?>
                    <?php $recentDeliveries = $webhookDeliveriesByEndpoint[$endpointId] ?? []; ?>
                    <tr>
                        <td class="px-4 py-2 font-medium"><?php echo s($wh['name']); ?></td>
                        <td class="px-4 py-2 text-xs font-mono max-w-xs truncate"><?php echo s($wh['url']); ?></td>
                        <td class="px-4 py-2">
                            <div class="flex flex-wrap gap-1">
                            <?php foreach ($events as $ev): ?>
                                <span class="text-xs px-1.5 py-0.5 rounded <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($ev); ?></span>
                            <?php endforeach; ?>
                            </div>
                        </td>
                        <td class="px-4 py-2">
                            <?php if ($wh['is_active']): ?>
                                <span class="<?php echo ui_badge_classes('green', 'soft', 'xs'); ?>">Activo</span>
                            <?php else: ?>
                                <span class="<?php echo ui_badge_classes('red', 'soft', 'xs'); ?>">Inactivo</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-2 text-xs">
                            <?php
                            $cbFailures = (int) ($wh['consecutive_failures'] ?? 0);
                            $cbSuspendedUntil = trim((string) ($wh['suspended_until'] ?? ''));
                            $isSuspended = false;
                            if ($cbSuspendedUntil !== '') {
                                $cbTs = strtotime($cbSuspendedUntil);
                                $isSuspended = $cbTs !== false && $cbTs > time();
                            }
                            ?>
                            <?php if ($isSuspended): ?>
                                <span class="<?php echo ui_badge_classes('amber', 'soft', 'xs'); ?>">Suspendido</span>
                                <div class="mt-1 text-secondary">
                                    hasta <?php echo s(substr($cbSuspendedUntil, 0, 16)); ?> · fallos <?php echo $cbFailures; ?>
                                </div>
                            <?php else: ?>
                                <span class="<?php echo ui_badge_classes('green', 'soft', 'xs'); ?>">Operativo</span>
                                <div class="mt-1 text-secondary">fallos consecutivos: <?php echo $cbFailures; ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-2 text-xs text-secondary">
                            <?php echo $wh['last_triggered_at'] ? s(substr($wh['last_triggered_at'], 0, 16)) : '—'; ?>
                        </td>
                        <td class="px-4 py-2">
                            <div class="flex flex-wrap items-center gap-3 text-xs">
                                <button
                                    type="button"
                                    data-webhook-edit="1"
                                    data-wh-id="<?php echo (int) $wh['id']; ?>"
                                    data-wh-name="<?php echo s((string) ($wh['name'] ?? '')); ?>"
                                    data-wh-url="<?php echo s((string) ($wh['url'] ?? '')); ?>"
                                    data-wh-active="<?php echo (int) ($wh['is_active'] ?? 0); ?>"
                                    data-wh-events="<?php echo s(json_encode($events, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                                    class="text-primary hover:underline"
                                >Editar</button>
                                <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion">
                                    <input type="hidden" name="_action" value="test_webhook">
                                    <input type="hidden" name="wh_id" value="<?php echo (int) $wh['id']; ?>">
                                    <button type="submit" class="text-emerald-700 hover:underline">Probar</button>
                                </form>
                                <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion" hx-confirm="¿Eliminar este webhook?">
                                    <input type="hidden" name="_action" value="delete_webhook">
                                    <input type="hidden" name="wh_id" value="<?php echo (int)$wh['id']; ?>">
                                    <button type="submit" class="text-red-600 hover:underline">Eliminar</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <tr class="bg-slate-50/60">
                        <td colspan="7" class="px-4 py-3">
                            <details class="group">
                                <summary class="cursor-pointer list-none flex items-center justify-between gap-3 text-xs">
                                    <span class="font-medium text-primary">Historial reciente</span>
                                    <span class="text-secondary">
                                        <?php echo $recentDeliveries === [] ? 'Sin entregas registradas todavía' : (count($recentDeliveries) . ' entrega(s) recientes'); ?>
                                    </span>
                                </summary>
                                <div class="mt-3 space-y-2">
                                    <?php if ($recentDeliveries === []): ?>
                                        <div class="rounded-xl border border-dashed border-secondary/15 bg-surface/80 px-3 py-3 text-xs text-secondary">
                                            Este endpoint aún no tiene entregas en <code>webhook_deliveries</code>.
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($recentDeliveries as $delivery): ?>
                                            <?php
                                            $deliveryStatus = strtolower(trim((string) ($delivery['status'] ?? 'pending')));
                                            $statusClass = ui_badge_classes('warning', 'soft', 'sm');
                                            if ($deliveryStatus === 'sent') {
                                                $statusClass = ui_badge_classes('success', 'soft', 'sm');
                                            } elseif ($deliveryStatus === 'failed') {
                                                $statusClass = ui_badge_classes('danger', 'soft', 'sm');
                                            }
                                            $responseExcerpt = trim((string) ($delivery['response_body'] ?? ''));
                                            if ($responseExcerpt !== '') {
                                                $responseExcerpt = mb_substr($responseExcerpt, 0, 220, 'UTF-8');
                                            }
                                            ?>
                                            <div class="rounded-xl border border-secondary/10 bg-surface px-3 py-3">
                                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                                    <span class="<?php echo $statusClass; ?>">
                                                        <?php echo s($deliveryStatus !== '' ? $deliveryStatus : 'pending'); ?>
                                                    </span>
                                                    <span class="font-mono text-primary"><?php echo s((string) ($delivery['event'] ?? '')); ?></span>
                                                    <span class="text-secondary"><?php echo s(substr((string) ($delivery['created_at'] ?? ''), 0, 16)); ?></span>
                                                    <span class="text-secondary">HTTP <?php echo (int) ($delivery['response_code'] ?? 0); ?></span>
                                                    <span class="text-secondary">intentos <?php echo (int) ($delivery['attempts'] ?? 0); ?></span>
                                                    <?php if ((string) ($delivery['next_retry_at'] ?? '') !== ''): ?>
                                                        <span class="text-amber-700">reintento <?php echo s(substr((string) $delivery['next_retry_at'], 0, 16)); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($responseExcerpt !== ''): ?>
                                                    <div class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-xs font-mono break-words text-secondary">
                                                        <?php echo s($responseExcerpt); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </details>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        $webhooksFrom = $webhooksTotalRows > 0 ? ($webhooksOffset + 1) : 0;
        $webhooksTo = $webhooksTotalRows > 0 ? min($webhooksOffset + count($webhooks), $webhooksTotalRows) : 0;
        $webhooksFooterPath = __DIR__ . '/partials/core_table_footer.php';
        if (is_file($webhooksFooterPath)) {
            $total = $webhooksTotalRows;
            $page = $webhooksPage;
            $perPage = $webhooksLimit;
            $pages = $webhooksPages;
            $from = $webhooksFrom;
            $to = $webhooksTo;
            $baseUrl = 'router.php';
            $pageParam = 'webhooks_page';
            $perPageParam = 'webhooks_limit';
            $target = '#config-seccion';
            $includeView = false;
            $extraQuery = array_filter([
                'view' => 'configuracion_api',
                'api_keys_page' => $apiKeysPage,
                'api_keys_limit' => $apiKeysLimit,
                'inb_log_status' => $inboundLogFilters['status'] ?? '',
                'inb_log_event' => $inboundLogFilters['event'] ?? '',
                'inb_log_mapping_id' => (int) ($inboundLogFilters['mapping_id'] ?? 0),
                'inb_log_page' => $inboundLogsPage,
                'inb_log_limit' => $inboundLogsLimit,
            ], static fn ($value) => $value !== '' && $value !== null);
            $perPageSelectId = 'webhooks-per-page';
            include $webhooksFooterPath;
            unset($total, $page, $perPage, $pages, $from, $to, $baseUrl, $pageParam, $perPageParam, $target, $includeView, $extraQuery, $perPageSelectId);
        }
        ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if (!empty($apiSectionPerms['referencia'])): ?>
    <!-- Documentación rápida -->
    <section id="api-section-referencia" data-api-group-owner="referencia" data-api-section="referencia" class="<?php echo $apiSectionCardClass; ?>">
        <h3 class="font-medium text-primary">Referencia rápida</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs font-mono">
            <?php
            $endpoints = [
                ['GET',    '/ping',              'Health check (sin auth)'],
                ['GET',    '/capabilities',      'Capacidades de key y módulos'],
                ['GET',    '/clients',           'Listar clientes'],
                ['POST',   '/clients',           'Crear cliente'],
                ['GET',    '/clients/{id}',      'Ver cliente'],
                ['PUT',    '/clients/{id}',      'Actualizar cliente'],
                ['GET',    '/prospects',         'Listar prospectos'],
                ['POST',   '/prospects',         'Crear prospecto'],
                ['GET',    '/prospects/{id}',    'Ver prospecto'],
                ['PUT',    '/prospects/{id}',    'Actualizar prospecto'],
                ['GET',    '/tickets',           'Listar tickets'],
                ['POST',   '/tickets',           'Crear ticket (landing/API)'],
                ['GET',    '/tickets/{id}',      'Ver ticket'],
                ['GET',    '/forms',             'Listar formularios'],
                ['POST',   '/forms',             'Crear formulario'],
                ['GET',    '/forms/{id}',        'Ver formulario'],
                ['PUT',    '/forms/{id}',        'Actualizar formulario'],
                ['DELETE', '/forms/{id}',        'Archivar formulario'],
                ['POST',   '/forms/{id}/duplicate', 'Duplicar formulario'],
                ['POST',   '/forms/{id}/publish',   'Publicar formulario'],
                ['POST',   '/forms/{id}/public-links', 'Crear enlace público de formulario'],
                ['GET',    '/form-submissions',      'Listar respuestas de formularios'],
                ['GET',    '/form-submissions/{id}', 'Ver respuesta de formulario'],
                ['PATCH',  '/form-submissions/{id}', 'Actualizar respuesta o asignación'],
                ['GET',    '/webhooks',          'Listar webhooks'],
                ['POST',   '/webhooks',          'Registrar webhook'],
                ['PATCH',  '/webhooks/{id}',     'Editar webhook'],
                ['DELETE', '/webhooks/{id}',     'Eliminar webhook'],
                ['POST',   '/webhooks/{id}/test','Enviar test'],
                ['GET',    '/inbound/mappings',  'Listar mappings inbound'],
                ['POST',   '/inbound/mappings',  'Crear mapping inbound'],
                ['PATCH',  '/inbound/mappings/{id}', 'Editar mapping inbound'],
                ['POST',   '/inbound/mappings/{id}/test', 'Simular mapping (sin insertar)'],
                ['POST',   '/inbound/{event}',   'Ingesta real de evento inbound'],
                ['POST',   '/staff/auth/login',  'Login staff (email/password/otp)'],
                ['GET',    '/staff/auth/me',     'Usuario staff autenticado'],
                ['GET',    '/staff/tasks',       'Tareas del staff autenticado'],
                ['POST',   '/staff/tasks/{id}/complete', 'Completar tarea staff'],
                ['GET',    '/staff/notes',       'Notas del staff autenticado'],
                ['GET',    '/staff/calendar',    'Agenda 7 días (eventos + tareas)'],
            ];
            foreach ($endpoints as [$met, $path, $desc]):
                $colors = ['GET'=>'text-blue-600','POST'=>'text-green-600','PUT'=>'text-amber-600','PATCH'=>'text-amber-600','DELETE'=>'text-red-600'];
                $color = $colors[$met] ?? 'text-secondary';
            ?>
            <div class="flex items-start gap-2">
                <span class="<?php echo $color; ?> w-14 shrink-0"><?php echo $met; ?></span>
                <span class="text-neutral-700"><?php echo s($path); ?></span>
                <span class="ml-auto hidden md:block text-secondary"><?php echo s($desc); ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="text-xs mt-2 text-secondary">
            Autenticación: <code>Authorization: Bearer crm_xxxxx</code> o header <code>X-API-Key: crm_xxxxx</code>
        </p>
    </section>

    <section data-api-group-owner="referencia" data-api-section="referencia" class="<?php echo $apiSectionCardClass; ?>">
        <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h3 class="font-medium text-primary">Plantilla demo · Extracciones</h3>
                <p class="text-xs text-secondary">JSON de ejemplo para importar en una automatización externa. Sirve como punto de partida para leer extracciones y marcar registros como contactados.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('extractions-n8n-workflow').value)" class="px-3 py-2 text-xs rounded-md border border-neutral hover:border-tertiary/40">Copiar JSON</button>
                <button type="button" onclick="(function(){const raw=document.getElementById('extractions-n8n-workflow').value||'';const fileName='n8n-extracciones-demo.json';const downloadFromHref=function(href,revoke){const a=document.createElement('a');a.href=href;a.download=fileName;document.body.appendChild(a);a.click();a.remove();if(revoke){setTimeout(function(){revoke();},500);}};if(window.URL&&typeof window.URL.createObjectURL==='function'&&typeof Blob!=='undefined'){const blob=new Blob([raw],{type:'application/json'});const blobUrl=window.URL.createObjectURL(blob);downloadFromHref(blobUrl,function(){window.URL.revokeObjectURL(blobUrl);});return;}downloadFromHref('data:application/json;charset=utf-8,'+encodeURIComponent(raw));})();" class="px-3 py-2 text-xs rounded-md border border-neutral hover:border-tertiary/40">Descargar JSON</button>
            </div>
        </div>
        <label for="extractions-n8n-workflow" class="text-xs font-medium text-secondary">JSON de importación</label>
        <textarea id="extractions-n8n-workflow" rows="14" readonly spellcheck="false" class="<?php echo ui_field_classes('textarea', 'md', 'block', 'mono'); ?> text-xs bg-neutral/30"><?php echo s($extractions_demo_workflow); ?></textarea>
        <p class="text-xs text-secondary">
            Endpoints usados por la demo:
            <code>/api/v1/integrations/extractions/export/n8n</code>,
            <code>/api/v1/integrations/extractions/records/mark-contacted</code>.
            Usa <code>Authorization: Bearer crm_...</code> o <code>X-API-Key</code>.
        </p>
    </section>
    <?php endif; ?>
</div>

<script data-fragment-script="configuracion-api-enhance">
(function () {
    const enhanceApiUi = (scope) => {
        const root = scope instanceof HTMLElement ? scope : document;
        root.querySelectorAll('section[data-api-group-owner] select:not([data-core-select]), #modal-new-key select:not([data-core-select]), #modal-new-webhook select:not([data-core-select])').forEach((select) => {
            if (!(select instanceof HTMLSelectElement)) return;
            select.setAttribute('data-core-select', '');
            const optionCount = Array.from(select.options || []).filter((opt) => !opt.disabled).length;
            if (optionCount <= 8 && !select.multiple) {
                select.setAttribute('data-core-select-search', 'false');
            }
            const label = select.closest('label');
            const labelText = label ? String(label.textContent || '').trim().split('\n')[0].trim() : '';
            if (labelText !== '' && !select.dataset.coreSelectPlaceholder) {
                select.dataset.coreSelectPlaceholder = labelText;
            }
        });
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.mount(root));
        }
        if (window.CoreIcons && typeof window.CoreIcons.mount === 'function') {
            window.CoreIcons.mount(root);
        }
        root.querySelectorAll('[data-mcp-copy-value]').forEach((button) => {
            if (!(button instanceof HTMLButtonElement) || button.dataset.mcpCopyBound === '1') return;
            button.dataset.mcpCopyBound = '1';
            button.addEventListener('click', () => {
                const value = String(button.getAttribute('data-mcp-copy-value') || '');
                if (window.CorePines && typeof window.CorePines.copyText === 'function') {
                    window.CorePines.copyText({
                        value,
                        successMessage: 'Configuración MCP copiada al portapapeles.',
                        errorMessage: 'No se pudo copiar la configuración MCP.',
                    });
                }
            });
        });
    };

    enhanceApiUi(document);

    if (document.body.dataset.configApiEnhanceBound === '1') return;
    document.body.dataset.configApiEnhanceBound = '1';
    document.body.addEventListener('htmx:afterSwap', (event) => {
        const target = event && event.target ? event.target : null;
        if (!(target instanceof HTMLElement)) return;
        if (target.id !== 'main-content' && !target.querySelector('section[data-api-group-owner]')) return;
        enhanceApiUi(target);
    });
})();
</script>

<script>
(function() {
    const reloadConfigApiSection = (mutator) => {
        const params = new URLSearchParams(window.location.search);
        params.set('view', 'configuracion_api');
        mutator(params);
        if (window.htmx) {
            window.htmx.ajax('GET', 'router.php?' + params.toString(), { target: '#config-seccion', swap: 'innerHTML' });
        }
    };

    document.getElementById('api-keys-per-page')?.addEventListener('change', function () {
        const value = String(this.value || '25');
        reloadConfigApiSection((params) => {
            params.set('api_keys_limit', value);
            params.set('api_keys_page', '1');
        });
    });

    document.getElementById('webhooks-per-page')?.addEventListener('change', function () {
        const value = String(this.value || '25');
        reloadConfigApiSection((params) => {
            params.set('webhooks_limit', value);
            params.set('webhooks_page', '1');
        });
    });

    document.getElementById('inbound-logs-per-page')?.addEventListener('change', function () {
        const value = String(this.value || '25');
        reloadConfigApiSection((params) => {
            params.set('inb_log_limit', value);
            params.set('inb_log_page', '1');
        });
    });

    const apiSectionPerms = <?php echo json_encode($apiSectionPerms, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?> || {};
    const groupButtons = Array.from(document.querySelectorAll('[data-api-group]'));
    const submenu = document.getElementById('api-submenu');
    const sectionPanels = Array.from(document.querySelectorAll('[data-api-section]'));
    const sectionStorageKey = 'configuracion_api_section_v2';
    const groupStorageKey = 'configuracion_api_group_v1';
    const sectionByGroupRaw = {
        conexion: [
            { key: 'general', label: 'Ajustes generales' },
            { key: 'keys', label: 'API Keys' },
            { key: 'mcp', label: 'Agentes MCP' },
        ],
        automatizacion: [
            { key: 'automation', label: 'Extracciones' },
        ],
        saliente: [
            { key: 'webhooks', label: 'Endpoints y entregas' },
        ],
        entrada: [
            { key: 'inbound', label: 'Mappings y logs' },
        ],
        observabilidad: [
            { key: 'salud', label: 'Estado de sistema' },
        ],
        referencia: [
            { key: 'referencia', label: 'Referencia rápida' },
        ],
    };
    const sectionByGroup = {};
    Object.keys(sectionByGroupRaw).forEach((groupKey) => {
        const filtered = (sectionByGroupRaw[groupKey] || []).filter((item) => Boolean(apiSectionPerms[item.key]));
        if (filtered.length > 0) {
            sectionByGroup[groupKey] = filtered;
        }
    });
    const allowedSections = Object.keys(apiSectionPerms).filter((key) => Boolean(apiSectionPerms[key]));
    if (allowedSections.length === 0) {
        return;
    }
    const showSection = (name) => {
        const target = allowedSections.includes(name) ? name : allowedSections[0];
        sectionPanels.forEach((node) => {
            const own = String(node.getAttribute('data-api-section') || '');
            node.classList.toggle('hidden', own !== target);
        });
        try { localStorage.setItem(sectionStorageKey, target); } catch (e) {}
    };

    const setButtonState = (button, active) => {
        if (!(button instanceof HTMLElement)) return;
        // El estado es el atributo; la piel la pone `.ui-selectable` desde el CSS.
        button.setAttribute('aria-current', active ? 'page' : 'false');
    };

    const resolveGroupForSection = (section) => {
        const entries = Object.entries(sectionByGroup);
        for (const [groupKey, items] of entries) {
            if (items.some((item) => item.key === section)) {
                return groupKey;
            }
        }
        return Object.keys(sectionByGroup)[0] || 'conexion';
    };

    const setActiveGroup = (groupKey) => {
        const validGroup = Object.prototype.hasOwnProperty.call(sectionByGroup, groupKey) ? groupKey : (Object.keys(sectionByGroup)[0] || 'conexion');
        groupButtons.forEach((btn) => {
            const active = String(btn.getAttribute('data-api-group') || '') === validGroup;
            setButtonState(btn, active);
            if (!Object.prototype.hasOwnProperty.call(sectionByGroup, String(btn.getAttribute('data-api-group') || ''))) {
                btn.classList.add('hidden');
            }
        });
        if (!submenu) {
            return;
        }
        submenu.innerHTML = '';
        const items = sectionByGroup[validGroup] || [];
        items.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('data-api-menu', item.key);
            btn.className = <?php echo json_encode($apiNavButtonClass, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
            btn.textContent = item.label;
            btn.addEventListener('click', () => {
                showSection(item.key);
                const allSubButtons = Array.from(submenu.querySelectorAll('[data-api-menu]'));
                allSubButtons.forEach((subBtn) => {
                    const active = String(subBtn.getAttribute('data-api-menu') || '') === item.key;
                    setButtonState(subBtn, active);
                });
            });
            submenu.appendChild(btn);
        });
        try { localStorage.setItem(groupStorageKey, validGroup); } catch (e) {}
    };

    groupButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const groupKey = String(btn.getAttribute('data-api-group') || 'conexion');
            setActiveGroup(groupKey);
            const first = (sectionByGroup[groupKey] || [])[0];
            showSection(first ? first.key : allowedSections[0]);
            const firstButton = submenu ? submenu.querySelector('[data-api-menu]') : null;
            if (firstButton) {
                setButtonState(firstButton, true);
            }
        });
    });

    let initialSection = allowedSections[0];
    let initialGroup = Object.keys(sectionByGroup)[0] || 'conexion';
    try {
        const saved = localStorage.getItem(sectionStorageKey);
        if (saved) initialSection = saved;
        const savedGroup = localStorage.getItem(groupStorageKey);
        if (savedGroup) initialGroup = savedGroup;
    } catch (e) {}
    const resolvedGroup = resolveGroupForSection(initialSection);
    if (initialGroup !== resolvedGroup) {
        initialGroup = resolvedGroup;
    }
    setActiveGroup(initialGroup);
    showSection(initialSection);
    if (submenu) {
        const activeSub = submenu.querySelector('[data-api-menu="' + initialSection.replace(/"/g, '') + '"]');
        if (activeSub) {
            setButtonState(activeSub, true);
        } else {
            const firstButton = submenu.querySelector('[data-api-menu]');
            if (firstButton) {
                setButtonState(firstButton, true);
            }
        }
    }

    const select = document.getElementById('inb-edit-select');
    if (select) {
        const fill = () => {
            const opt = select.options[select.selectedIndex];
            if (!opt || !opt.value) return;
            const byId = (id) => document.getElementById(id);
            const setVal = (id, v) => { const el = byId(id); if (el) el.value = v || ''; };
            const setChecked = (id, v) => { const el = byId(id); if (el) el.checked = String(v) === '1'; };
            setVal('inb_edit_mapping_id', opt.value);
            setVal('inb_edit_name', opt.dataset.name || '');
            setVal('inb_edit_event', opt.dataset.event || '');
            setVal('inb_edit_target', opt.dataset.target || 'prospect');
            setVal('inb_edit_map', opt.dataset.map || '{}');
            setVal('inb_edit_rules', opt.dataset.rules || '{}');
            setVal('inb_edit_secret', opt.dataset.secret || '');
            setChecked('inb_edit_active', opt.dataset.active || '0');
            setChecked('inb_edit_signature', opt.dataset.signature || '0');
        };
        select.addEventListener('change', fill);
    };

    const browserPermission = document.getElementById('push-health-browser-permission');
    const clientReady = document.getElementById('push-health-client-ready');
    const feedback = document.getElementById('push-health-feedback');
    const btnRequest = document.getElementById('push-health-request-permission');
    const btnSendTest = document.getElementById('push-health-send-test');

    const setFeedback = (msg, ok) => {
        if (!feedback) return;
        feedback.textContent = msg || '';
        feedback.style.color = ok ? '#0f766e' : '#9f1239';
    };

    const refreshPushClientHealth = async () => {
        if (browserPermission) {
            browserPermission.textContent = ('Notification' in window) ? String(Notification.permission || 'desconocido') : 'No soportado';
        }
        if (!clientReady) return;
        if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
            clientReady.textContent = 'No soportado';
            return;
        }
        try {
            const reg = await navigator.serviceWorker.getRegistration();
            if (!reg) {
                clientReady.textContent = 'SW no registrado';
                return;
            }
            const sub = await reg.pushManager.getSubscription();
            clientReady.textContent = sub ? 'Listo (suscrito)' : 'SW OK (sin suscripción)';
        } catch (e) {
            clientReady.textContent = 'Error de detección';
        }
    };

    if (btnRequest) {
        btnRequest.addEventListener('click', async () => {
            if (!('Notification' in window)) {
                setFeedback('Este navegador no soporta notificaciones.', false);
                return;
            }
            try {
                const perm = await Notification.requestPermission();
                await refreshPushClientHealth();
                setFeedback('Permiso actual: ' + perm, perm === 'granted');
            } catch (e) {
                setFeedback('No se pudo solicitar permiso.', false);
            }
        });
    }

    if (btnSendTest) {
        btnSendTest.addEventListener('click', async () => {
            try {
                const resp = await fetch('actions/notifications/push_test.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: ''
                });
                const data = await resp.json().catch(() => ({}));
                const ok = Boolean(resp.ok && data && data.ok);
                setFeedback(ok ? 'Push de prueba encolado.' : ('Error al encolar push de prueba: ' + (data.error || resp.status)), ok);
            } catch (e) {
                setFeedback('Error de red al probar push.', false);
            }
        });
    }

    refreshPushClientHealth();
})();
</script>

<script>
(function () {
    if (document.documentElement.dataset.configApiEditKeyBound === '1') return;
    document.documentElement.dataset.configApiEditKeyBound = '1';

    const getForm = () => document.querySelector('#modal-edit-key form');

    const fillForm = (button) => {
        const form = getForm();
        if (!(form instanceof HTMLFormElement)) return false;
        const keyId = String(button.getAttribute('data-key-id') || '');
        const keyName = String(button.getAttribute('data-key-name') || '');
        const expires = String(button.getAttribute('data-key-expires') || '');
        const rateLimit = String(button.getAttribute('data-key-rate-limit') || '0');
        const rotationDays = String(button.getAttribute('data-key-rotation-days') || '0');
        const isActive = String(button.getAttribute('data-key-active') || '0') === '1';
        let scopes = [];
        try {
            scopes = JSON.parse(String(button.getAttribute('data-key-scopes') || '[]')) || [];
        } catch (e) {
            scopes = [];
        }

        const keyIdInput = form.querySelector('input[name="key_id"]');
        const keyNameInput = form.querySelector('input[name="key_name"]');
        const expiresInput = form.querySelector('input[name="expires_at"]');
        const rateLimitInput = form.querySelector('input[name="rate_limit_per_min"]');
        const rotationInput = form.querySelector('input[name="rotation_interval_days"]');
        const activeInput = form.querySelector('input[name="is_active"]');

        if (keyIdInput) keyIdInput.value = keyId;
        if (keyNameInput) keyNameInput.value = keyName;
        if (expiresInput) expiresInput.value = expires;
        if (rateLimitInput) rateLimitInput.value = rateLimit;
        if (rotationInput) rotationInput.value = rotationDays;
        if (activeInput instanceof HTMLInputElement) activeInput.checked = isActive;

        form.querySelectorAll('input[name="scopes[]"]').forEach((input) => {
            if (!(input instanceof HTMLInputElement)) return;
            input.checked = scopes.includes(input.value);
        });

        return true;
    };

    document.addEventListener('click', (event) => {
        const target = event.target instanceof HTMLElement ? event.target.closest('[data-api-key-edit="1"]') : null;
        if (!(target instanceof HTMLElement)) return;
        if (!fillForm(target)) return;
        window.CorePines.openModal('modal-edit-key', { initialFocus: '#config-api-edit-key-name' });
    });
})();
</script>

<script>
(function () {
    if (document.documentElement.dataset.configApiEditWebhookBound === '1') return;
    document.documentElement.dataset.configApiEditWebhookBound = '1';

    const getForm = () => document.querySelector('#modal-edit-webhook form');

    const fillForm = (button) => {
        const form = getForm();
        if (!(form instanceof HTMLFormElement)) return false;
        const webhookId = String(button.getAttribute('data-wh-id') || '');
        const webhookName = String(button.getAttribute('data-wh-name') || '');
        const webhookUrl = String(button.getAttribute('data-wh-url') || '');
        const webhookActive = String(button.getAttribute('data-wh-active') || '0') === '1';
        let events = [];
        try {
            events = JSON.parse(String(button.getAttribute('data-wh-events') || '[]')) || [];
        } catch (e) {
            events = [];
        }

        const idInput = form.querySelector('input[name="wh_id"]');
        const nameInput = form.querySelector('input[name="wh_name"]');
        const urlInput = form.querySelector('input[name="wh_url"]');
        const activeInput = form.querySelector('input[name="wh_is_active"]');

        if (idInput) idInput.value = webhookId;
        if (nameInput) nameInput.value = webhookName;
        if (urlInput) urlInput.value = webhookUrl;
        if (activeInput instanceof HTMLInputElement) activeInput.checked = webhookActive;

        form.querySelectorAll('input[name="wh_events[]"]').forEach((input) => {
            if (!(input instanceof HTMLInputElement)) return;
            input.checked = events.includes(input.value);
        });

        return true;
    };

    document.addEventListener('click', (event) => {
        const target = event.target instanceof HTMLElement ? event.target.closest('[data-webhook-edit="1"]') : null;
        if (!(target instanceof HTMLElement)) return;
        if (!fillForm(target)) return;
        window.CorePines.openModal('modal-edit-webhook', { initialFocus: '#config-api-edit-webhook-name' });
    });
})();
</script>

<!-- Modal: Nueva API Key -->
<div id="modal-new-key" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="modal-new-key-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Seguridad · Integraciones</p>
                    <h3 id="modal-new-key-title" class="core-pines-modal__title">Nueva API Key</h3>
                    <p class="core-pines-modal__description">Crea una credencial con los permisos y límites que tendrá esta integración.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar nueva API Key" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
            </header>
        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion"
              hx-on::after-request="window.CorePines.closeModal('modal-new-key')"
              class="core-pines-modal__form">
            <input type="hidden" name="_action" value="create_api_key">
            <div class="core-pines-modal__body">
            <div class="core-pines-modal__field">
                <label for="config-api-new-key-name">Nombre descriptivo</label>
                <input type="text" name="key_name" required placeholder="ej: WooCommerce producción"
                       id="config-api-new-key-name"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
            </div>
            <div class="core-pines-modal__field">
                <label>Scopes</label>
                <p class="mb-2 text-xs text-secondary">Marca <code>extractions:read</code> para permitir <code>list_extractions</code>.</p>
                <div class="core-pines-modal__scope-list">
                    <?php foreach ($allScopes as $scope => $label): ?>
                    <label>
                        <input type="checkbox" name="scopes[]" value="<?php echo s($scope); ?>" class="<?php echo ui_field_classes('choice'); ?>">
                        <?php echo s($label); ?>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="core-pines-modal__field">
                <label>Expira (opcional)</label>
                <input type="text" name="expires_at" data-core-datepicker data-core-datepicker-placeholder="Sin expiración" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
            </div>
            <div class="core-pines-modal__field">
                <label>Límite de peticiones propio (opcional)</label>
                <input type="number" name="rate_limit_per_min" min="0" max="5000" value="0"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"
                       placeholder="0 = usar global">
            </div>
            <div class="core-pines-modal__field">
                <label>Rotación programada (días)</label>
                <input type="number" name="rotation_interval_days" min="0" max="3650" value="90"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"
                       placeholder="0 = sin rotación automática">
            </div>
            </div>
            <footer class="core-pines-modal__footer">
                <button type="button" data-core-pines-modal-close="1"
                        class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Crear</button>
            </footer>
        </form>
        </section>
    </div>
</div>

<!-- Modal: Editar API Key -->
<div id="modal-edit-key" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="modal-edit-key-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Seguridad · Integraciones</p>
                    <h3 id="modal-edit-key-title" class="core-pines-modal__title">Editar API Key</h3>
                    <p class="core-pines-modal__description">Actualiza permisos, límites y ciclo de vida sin cambiar la credencial existente.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de API Key" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
            </header>
        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion"
              hx-on::after-request="window.CorePines.closeModal('modal-edit-key')"
              class="core-pines-modal__form">
            <input type="hidden" name="_action" value="update_api_key">
            <input type="hidden" name="key_id" value="">
            <div class="core-pines-modal__body">
            <div class="core-pines-modal__field">
                <label for="config-api-edit-key-name">Nombre descriptivo</label>
                <input type="text" name="key_name" required
                       id="config-api-edit-key-name"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
            </div>
            <div class="core-pines-modal__field">
                <label>Scopes</label>
                <p class="mb-2 text-xs text-secondary">Marca <code>extractions:read</code> para permitir <code>list_extractions</code>.</p>
                <div class="core-pines-modal__scope-list">
                    <?php foreach ($allScopes as $scope => $label): ?>
                    <label>
                        <input type="checkbox" name="scopes[]" value="<?php echo s($scope); ?>" class="<?php echo ui_field_classes('choice'); ?>">
                        <?php echo s($label); ?>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="core-pines-modal__field">
                <label>Expira (opcional)</label>
                <input type="text" name="expires_at" data-core-datepicker data-core-datepicker-placeholder="Sin expiración" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
            </div>
            <div class="core-pines-modal__field">
                <label>Límite de peticiones propio (opcional)</label>
                <input type="number" name="rate_limit_per_min" min="0" max="5000" value="0"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"
                       placeholder="0 = usar global">
            </div>
            <div class="core-pines-modal__field">
                <label>Rotación programada (días)</label>
                <input type="number" name="rotation_interval_days" min="0" max="3650" value="0"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"
                       placeholder="0 = sin rotación automática">
            </div>
            <label class="core-pines-modal__toggle">
                <input type="checkbox" name="is_active" value="1" class="<?php echo ui_field_classes('choice'); ?>">
                API key activa
            </label>
            </div>
            <footer class="core-pines-modal__footer">
                <button type="button" data-core-pines-modal-close="1"
                        class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar cambios</button>
            </footer>
        </form>
        </section>
    </div>
</div>

<!-- Modal: Nuevo Webhook -->
<div id="modal-new-webhook" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="modal-new-webhook-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Eventos · Integraciones</p>
                    <h3 id="modal-new-webhook-title" class="core-pines-modal__title">Nuevo webhook de salida</h3>
                    <p class="core-pines-modal__description">Registra una URL segura y decide qué eventos del CRM debe recibir.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar nuevo webhook" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
            </header>
        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion"
              hx-on::after-request="window.CorePines.closeModal('modal-new-webhook')"
              class="core-pines-modal__form">
            <input type="hidden" name="_action" value="create_webhook">
            <div class="core-pines-modal__body">
            <div class="core-pines-modal__field">
                <label for="config-api-new-webhook-name">Nombre</label>
                <input type="text" name="wh_name" required placeholder="ej: WooCommerce pedidos"
                       id="config-api-new-webhook-name"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
            </div>
            <div class="core-pines-modal__field">
                <label for="config-api-new-webhook-url">URL destino</label>
                <input type="url" name="wh_url" required placeholder="https://tutienda.com/crm-webhook"
                       id="config-api-new-webhook-url"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
            </div>
            <div class="core-pines-modal__field">
                <label>Eventos a escuchar</label>
                <p class="mb-2 text-xs text-secondary">Selecciona al menos un evento para activar el endpoint.</p>
                <div class="core-pines-modal__choice-list">
                    <?php foreach ($allEvents as $ev => $label): ?>
                    <label>
                        <input type="checkbox" name="wh_events[]" value="<?php echo s($ev); ?>" class="<?php echo ui_field_classes('choice'); ?>">
                        <span><?php echo s($label); ?></span>
                        <span class="text-xs font-mono text-secondary"><?php echo s($ev); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            </div>
            <footer class="core-pines-modal__footer">
                <button type="button" data-core-pines-modal-close="1"
                        class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Registrar</button>
            </footer>
        </form>
        </section>
    </div>
</div>

<!-- Modal: Editar Webhook -->
<div id="modal-edit-webhook" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="modal-edit-webhook-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="core-pines-modal__eyebrow">Eventos · Integraciones</p>
                    <h3 id="modal-edit-webhook-title" class="core-pines-modal__title">Editar webhook de salida</h3>
                    <p class="core-pines-modal__description">Actualiza el destino, los eventos suscritos o el estado del endpoint.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar edición de webhook" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg">×</button>
            </header>
        <form hx-post="router.php?view=configuracion_api" hx-target="#config-seccion"
              hx-on::after-request="window.CorePines.closeModal('modal-edit-webhook')"
              class="core-pines-modal__form">
            <input type="hidden" name="_action" value="update_webhook">
            <input type="hidden" name="wh_id" value="">
            <div class="core-pines-modal__body">
            <div class="core-pines-modal__field">
                <label for="config-api-edit-webhook-name">Nombre</label>
                <input type="text" name="wh_name" required
                       id="config-api-edit-webhook-name"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
            </div>
            <div class="core-pines-modal__field">
                <label for="config-api-edit-webhook-url">URL destino</label>
                <input type="url" name="wh_url" required
                       id="config-api-edit-webhook-url"
                       class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
            </div>
            <div class="core-pines-modal__field">
                <label>Eventos suscritos</label>
                <div class="core-pines-modal__choice-list">
                    <?php foreach ($allEvents as $ev => $label): ?>
                    <label>
                        <input type="checkbox" name="wh_events[]" value="<?php echo s($ev); ?>" class="<?php echo ui_field_classes('choice'); ?>">
                        <span><?php echo s($label); ?></span>
                        <span class="text-xs font-mono text-secondary"><?php echo s($ev); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <label class="core-pines-modal__toggle">
                <input type="checkbox" name="wh_is_active" value="1" class="<?php echo ui_field_classes('choice'); ?>">
                Endpoint activo
            </label>
            <div class="core-pines-modal__note">
                Si reactivas un endpoint se limpia la suspensión temporal del circuit breaker y sus fallos consecutivos.
            </div>
            </div>
            <footer class="core-pines-modal__footer">
                <button type="button" data-core-pines-modal-close="1"
                        class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Guardar cambios</button>
            </footer>
        </form>
        </section>
    </div>
</div>
