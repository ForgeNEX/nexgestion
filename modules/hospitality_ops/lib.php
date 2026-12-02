<?php

require_once dirname(__DIR__, 2) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/src/Modulos/GestorModulos.php';

if (!function_exists('hos_action_fail')) {
    function hos_action_fail(int $status, string $message): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('hos_action_caller_file')) {
    function hos_action_caller_file(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = str_replace('\\', '/', (string)($frame['file'] ?? ''));
            if ($file === '') {
                continue;
            }
            if (preg_match('~/modules/hospitality_ops/actions/[^/]+\.php$~', $file)) {
                return $file;
            }
        }
        return null;
    }
}

if (!function_exists('hos_action_bootstrap')) {
    function hos_action_bootstrap(PDO $pdo): ?array
    {
        static $boot = false;
        if (is_array($boot)) {
            return $boot;
        }
        if ($boot === null) {
            return null;
        }

        $caller = hos_action_caller_file();
        if ($caller === null) {
            $boot = null;
            return null;
        }

        $actionId = trim((string)($_GET['action'] ?? $_POST['action'] ?? ''));
        if ($actionId === '') {
            hos_action_fail(403, 'Acceso directo no permitido.');
        }

        $manifestPath = __DIR__ . '/manifest.json';
        $manifest = @json_decode((string)@file_get_contents($manifestPath), true);
        if (!is_array($manifest)) {
            hos_action_fail(500, 'Manifest del modulo no disponible.');
        }

        $callerBasename = basename($caller);
        $actionMeta = null;
        foreach ((array)($manifest['actions'] ?? []) as $candidate) {
            if (($candidate['id'] ?? '') === $actionId || ($candidate['file'] ?? '') === $callerBasename) {
                $actionMeta = $candidate;
                if (($candidate['id'] ?? '') === $actionId) {
                    break;
                }
            }
        }
        if (!is_array($actionMeta) || ($actionMeta['file'] ?? '') !== $callerBasename) {
            hos_action_fail(403, 'Accion no autorizada.');
        }

        $allowedMethods = array_values(array_filter(array_map('strtoupper', (array)($actionMeta['methods'] ?? ['GET']))));
        $requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($requestMethod, $allowedMethods, true)) {
            hos_action_fail(405, 'Metodo no permitido.');
        }

        if (in_array($requestMethod, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !app_verify_same_origin_request()) {
            hos_action_fail(403, 'Solicitud bloqueada por politica CSRF/origen.');
        }

        $user = auth_get_current_user($pdo);
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            hos_action_fail(401, 'Sesion no valida.');
        }

        $slug = (string)($manifest['slug'] ?? 'hospitality_ops');
        $permission = trim((string)($actionMeta['permission'] ?? ''));
        $gestor = new GestorModulos($pdo);
        if ($permission !== '' && !$gestor->tienePermiso($slug, $permission, (int)($user['group_id'] ?? 0))) {
            hos_action_fail(403, 'Sin permisos para ejecutar esta accion.');
        }

        $boot = [
            'ok' => true,
            'user' => $user,
            'user_id' => $userId,
            'action_id' => (string)($actionMeta['id'] ?? $actionId),
            'permission' => $permission,
            'methods' => $allowedMethods,
            'caller' => $callerBasename,
        ];
        return $boot;
    }
}

/**
 * Cifra PII mediante la capacidad criptográfica ya usada por el módulo y
 * rechaza la degradación a texto plano del helper core cuando falta la clave.
 */
function hos_sensitive_encrypt_string(string $plain): string
{
    if ($plain === '') {
        return '';
    }
    if (!defined('APP_CRYPTO_KEY') || strlen((string) APP_CRYPTO_KEY) < 32) {
        throw new RuntimeException('APP_CRYPTO_KEY no está configurada para datos sensibles.');
    }
    if (!function_exists('app_secret_encrypt_string')) {
        throw new RuntimeException('La capacidad de cifrado del framework no está disponible.');
    }

    $encrypted = app_secret_encrypt_string($plain);
    if (!str_starts_with($encrypted, 'enc:v1:')) {
        throw new RuntimeException('El cifrado seguro no está configurado para datos sensibles.');
    }
    return $encrypted;
}

function hos_sensitive_decrypt_string(string $encrypted): string
{
    if ($encrypted === '') {
        return '';
    }
    if (!str_starts_with($encrypted, 'enc:v1:')) {
        throw new RuntimeException('Se rechazó un valor sensible sin cifrar.');
    }
    if (!function_exists('app_secret_decrypt_string')) {
        throw new RuntimeException('La capacidad de descifrado del framework no está disponible.');
    }

    $plain = app_secret_decrypt_string($encrypted);
    if ($plain === '' || $plain === $encrypted) {
        throw new RuntimeException('No se pudo descifrar el dato sensible.');
    }
    return $plain;
}

function hos_compliance_canonicalize(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }
    if (array_is_list($value)) {
        return array_map('hos_compliance_canonicalize', $value);
    }

    ksort($value, SORT_STRING);
    foreach ($value as $key => $item) {
        $value[$key] = hos_compliance_canonicalize($item);
    }
    return $value;
}

/** @return array{payload_snapshot_enc:string,payload_hash:string} */
function hos_compliance_snapshot_payload(array $payload): array
{
    $canonical = hos_compliance_canonicalize($payload);
    $json = json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    return [
        'payload_snapshot_enc' => hos_sensitive_encrypt_string($json),
        'payload_hash' => hash('sha256', $json),
    ];
}

function hos_bootstrap(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    if (!hos_table_exists($pdo, 'res_properties')) {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sqlFile = __DIR__ . '/db/' . ($driver === 'sqlite' ? 'install.sqlite.sql' : 'install.mysql.sql');
        if (is_file($sqlFile)) {
            $sql = file_get_contents($sqlFile);
            if (is_string($sql) && trim($sql) !== '') {
                $pdo->exec($sql);
            }
        }
    }

    hos_ensure_access_schema($pdo);
    hos_ensure_journey_schema($pdo);
    hos_ensure_reservation_crm_schema($pdo);
    hos_ensure_reservation_guests_schema($pdo);
    hos_ensure_payment_links_schema($pdo);
    hos_ensure_property_profile_schema($pdo);
    hos_ensure_unit_profile_schema($pdo);
    hos_ensure_settings_schema($pdo);
    hos_ensure_default_property($pdo);

    $done = true;
}

function hos_ensure_settings_schema(PDO $pdo): void
{
    if (!hos_table_exists($pdo, 'res_module_settings')) {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS res_module_settings (
                    setting_key TEXT PRIMARY KEY,
                    setting_value TEXT NULL,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
        } else {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS res_module_settings (
                    setting_key VARCHAR(191) NOT NULL,
                    setting_value TEXT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (setting_key)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }
    }

    if (!hos_table_exists($pdo, 'core_settings')) {
        return;
    }

    try {
        $legacy = $pdo->prepare('SELECT setting_key, setting_value FROM core_settings WHERE setting_key LIKE ?');
        $legacy->execute(['hospitality_ops_ttlock_%']);
        foreach ($legacy->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = trim((string) ($row['setting_key'] ?? ''));
            if ($key === '' || hos_get_setting($pdo, $key, null) !== null) {
                continue;
            }
            hos_set_setting($pdo, $key, (string) ($row['setting_value'] ?? ''));
        }
    } catch (Throwable $e) {
        error_log('[hospitality_ops] No se pudieron importar ajustes TTLock legados: ' . $e->getMessage());
    }
}

/**
 * Devuelve los POST tradicionales a la shell administrativa tras una mutación.
 * Las peticiones HTMX conservan la respuesta fragmentaria para actualizar
 * #main-content sin navegación completa.
 */
function hos_redirect_after_non_htmx_success(string $url): void
{
    $isHtmx = strtolower(trim((string) ($_SERVER['HTTP_HX_REQUEST'] ?? ''))) === 'true';
    $isAjax = (int) ($_GET['ajax'] ?? $_POST['ajax'] ?? 0) === 1;
    if ($isHtmx || $isAjax || headers_sent()) {
        return;
    }

    header('Location: ' . $url, true, 303);
    exit;
}

/**
 * Normaliza búsqueda, orden y paginación para superficies CoreList del módulo.
 *
 * @param list<array<string, mixed>> $rows
 * @param list<string> $searchFields
 * @param array<string, array{field:string,direction?:string,numeric?:bool}> $sortOptions
 * @return array{rows:list<array<string, mixed>>,total:int,page:int,per_page:int}
 */
function hos_prepare_core_list_rows(
    array $rows,
    string $search,
    array $searchFields,
    string $sort,
    array $sortOptions,
    int $page,
    int $perPage
): array {
    $search = trim($search);
    if ($search !== '' && $searchFields !== []) {
        $rows = array_values(array_filter($rows, static function (array $row) use ($search, $searchFields): bool {
            foreach ($searchFields as $field) {
                $value = trim((string) ($row[$field] ?? ''));
                if ($value !== '' && stripos($value, $search) !== false) {
                    return true;
                }
            }
            return false;
        }));
    }

    $sortRule = $sortOptions[$sort] ?? reset($sortOptions);
    if (is_array($sortRule) && trim((string) ($sortRule['field'] ?? '')) !== '') {
        $field = (string) $sortRule['field'];
        $direction = strtolower((string) ($sortRule['direction'] ?? 'asc')) === 'desc' ? -1 : 1;
        $numeric = (bool) ($sortRule['numeric'] ?? false);
        usort($rows, static function (array $left, array $right) use ($field, $direction, $numeric): int {
            $leftValue = $left[$field] ?? '';
            $rightValue = $right[$field] ?? '';
            $comparison = $numeric
                ? ((float) $leftValue <=> (float) $rightValue)
                : strnatcasecmp((string) $leftValue, (string) $rightValue);
            if ($comparison === 0) {
                $comparison = (int) ($left['id'] ?? 0) <=> (int) ($right['id'] ?? 0);
            }
            return $comparison * $direction;
        });
    }

    $total = count($rows);
    $perPage = max(1, $perPage);
    $lastPage = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $lastPage);
    $rows = array_values(array_slice($rows, ($page - 1) * $perPage, $perPage));

    return [
        'rows' => $rows,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
    ];
}

/** @param list<int> $allowed */
function hos_core_list_size(string $parameter, array $allowed, int $default): int
{
    $value = (int) ($_GET[$parameter] ?? $default);
    return in_array($value, $allowed, true) ? $value : $default;
}

function hos_table_exists(PDO $pdo, string $table): bool
{
    try {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=? LIMIT 1");
            $stmt->execute([$table]);
            return (bool) $stmt->fetchColumn();
        }

        $stmt = $pdo->prepare('
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name = ?
        ');
        $stmt->execute([$table]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function hos_property_type_options(): array
{
    return [
        'hotel' => 'Hotel',
        'motel' => 'Motel',
        'hostal' => 'Hostal',
        'apartamentos' => 'Apartamentos',
        'vivienda_turistica' => 'Vivienda turística',
        'casa_rural' => 'Casa rural',
        'otro' => 'Otro',
    ];
}

/**
 * El tenant opera un único alojamiento. Las relaciones siguen conservando
 * property_id para no romper el modelo ni los contratos históricos.
 */
function hos_ensure_default_property(PDO $pdo): ?array
{
    try {
        $stmt = $pdo->query("SELECT * FROM res_properties WHERE is_active = 1 ORDER BY id ASC LIMIT 1");
        $property = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if (!$property) {
            $stmt = $pdo->query("SELECT * FROM res_properties ORDER BY id ASC LIMIT 1");
            $property = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
            if ($property) {
                $pdo->prepare("UPDATE res_properties SET is_active = 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int) $property['id']]);
                $property['is_active'] = 1;
            }
        }
        if ($property) {
            return $property;
        }

        $stmt = $pdo->prepare("INSERT INTO res_properties (name, code, property_type, timezone) VALUES (?, ?, 'hotel', ?)");
        $stmt->execute(['Mi alojamiento', 'ALOJAMIENTO', date_default_timezone_get() ?: 'Europe/Madrid']);
        return hos_fetch_property($pdo, (int) $pdo->lastInsertId());
    } catch (Throwable $e) {
        return null;
    }
}

function hos_primary_property(PDO $pdo): ?array
{
    hos_bootstrap($pdo);
    return hos_ensure_default_property($pdo);
}

function hos_primary_property_id(PDO $pdo): int
{
    $property = hos_primary_property($pdo);
    return (int) ($property['id'] ?? 0);
}

function hos_ensure_property_profile_schema(PDO $pdo): void
{
    static $done = false;
    if ($done || !hos_table_exists($pdo, 'res_properties')) {
        return;
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $columns = [
            'star_rating' => $driver === 'sqlite' ? 'INTEGER NOT NULL DEFAULT 0' : 'TINYINT UNSIGNED NOT NULL DEFAULT 0',
            'latitude' => $driver === 'sqlite' ? 'REAL NULL' : 'DECIMAL(10,7) NULL',
            'longitude' => $driver === 'sqlite' ? 'REAL NULL' : 'DECIMAL(10,7) NULL',
        ];
        foreach ($columns as $column => $definition) {
            if (!hos_column_exists($pdo, 'res_properties', $column)) {
                $pdo->exec("ALTER TABLE res_properties ADD COLUMN {$column} {$definition}");
            }
        }
    } catch (Throwable $e) {
    }
    $done = true;
}

function hos_ensure_unit_profile_schema(PDO $pdo): void
{
    static $done = false;
    if ($done || !hos_table_exists($pdo, 'res_units')) {
        return;
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $columns = [
            'bed_count' => $driver === 'sqlite' ? 'INTEGER NOT NULL DEFAULT 1' : 'INT NOT NULL DEFAULT 1',
            'has_air_conditioning' => $driver === 'sqlite' ? 'INTEGER NOT NULL DEFAULT 0' : 'TINYINT(1) NOT NULL DEFAULT 0',
            'has_tv' => $driver === 'sqlite' ? 'INTEGER NOT NULL DEFAULT 0' : 'TINYINT(1) NOT NULL DEFAULT 0',
            'has_heating' => $driver === 'sqlite' ? 'INTEGER NOT NULL DEFAULT 0' : 'TINYINT(1) NOT NULL DEFAULT 0',
            'has_cold_water' => $driver === 'sqlite' ? 'INTEGER NOT NULL DEFAULT 1' : 'TINYINT(1) NOT NULL DEFAULT 1',
            'has_hot_water' => $driver === 'sqlite' ? 'INTEGER NOT NULL DEFAULT 1' : 'TINYINT(1) NOT NULL DEFAULT 1',
        ];
        foreach ($columns as $column => $definition) {
            if (!hos_column_exists($pdo, 'res_units', $column)) {
                $pdo->exec("ALTER TABLE res_units ADD COLUMN {$column} {$definition}");
            }
        }
        if (hos_column_exists($pdo, 'res_unit_types', 'code') && hos_column_exists($pdo, 'res_unit_types', 'name')) {
            $pdo->exec("UPDATE res_unit_types SET name = 'Habitación', description = 'Habitación o estancia estándar' WHERE code = 'doble'");
        }
    } catch (Throwable $e) {
    }
    $done = true;
}

function hos_unit_status_options(): array
{
    return [
        'available' => 'Disponible',
        'occupied' => 'Ocupada',
        'pending_cleaning' => 'Pendiente limpieza',
        'blocked' => 'Bloqueada',
        'maintenance' => 'Mantenimiento',
    ];
}

function hos_clean_status_options(): array
{
    return [
        'not_required' => 'No requerida',
        'pending' => 'Pendiente',
        'in_progress' => 'En proceso',
        'done' => 'Completada',
        'reviewed' => 'Revisada',
    ];
}

function hos_reservation_status_options(): array
{
    return [
        'draft' => 'Borrador',
        'pending_confirmation' => 'Pendiente confirmación',
        'confirmed' => 'Confirmada',
        'in_progress' => 'En curso',
        'checked_in' => 'Check-in realizado',
        'checked_out' => 'Check-out realizado',
        'cancelled' => 'Cancelada',
        'no_show' => 'No show',
    ];
}

function hos_payment_status_options(): array
{
    return [
        'pending' => 'Pendiente',
        'partial' => 'Parcial',
        'paid' => 'Pagado',
        'refunded' => 'Reembolsado',
    ];
}

function hos_payment_link_status_options(): array
{
    return [
        'draft' => 'Borrador',
        'sent' => 'Enviado',
        'paid' => 'Pagado',
        'expired' => 'Expirado',
        'cancelled' => 'Cancelado',
    ];
}

function hos_payment_link_source_options(): array
{
    return [
        'manual_url' => 'URL manual',
        'core_checkout' => 'Checkout CRM',
    ];
}

function hos_map_core_order_status_to_payment_link_status(string $coreStatus, string $currentStatus = 'draft'): string
{
    $coreStatus = strtolower(trim($coreStatus));
    $currentStatus = trim($currentStatus) !== '' ? trim($currentStatus) : 'draft';

    return match ($coreStatus) {
        'paid', 'succeeded', 'completed' => 'paid',
        'cancelled', 'canceled', 'voided' => 'cancelled',
        'expired' => 'expired',
        'pending', 'processing', 'requires_action' => in_array($currentStatus, ['draft', 'sent'], true) ? 'sent' : $currentStatus,
        'draft' => 'draft',
        default => $currentStatus,
    };
}

function hos_block_type_options(): array
{
    return [
        'maintenance' => 'Mantenimiento',
        'internal_use' => 'Uso interno',
        'out_of_service' => 'Fuera de servicio',
    ];
}

function hos_access_mode_options(): array
{
    return [
        'physical_key' => 'Llave física',
        'reception' => 'Recepción',
        'pin' => 'PIN',
        'smart_lock' => 'Cerradura inteligente',
    ];
}

function hos_access_provider_options(): array
{
    return [
        'manual' => 'Manual',
        'ttlock' => 'TTLock',
        'nuki' => 'Nuki',
        'other' => 'Otro',
    ];
}

function hos_access_device_role_options(): array
{
    return [
        'property_entry' => 'Acceso principal compartido',
        'property_intermediate' => 'Acceso intermedio compartido',
        'unit' => 'Acceso final de habitación',
    ];
}

function hos_access_credential_type_options(): array
{
    return [
        'manual_pin' => 'PIN manual',
        'smart_lock_pin' => 'PIN cerradura',
        'digital_key' => 'Llave digital',
        'physical_key' => 'Llave física',
    ];
}

function hos_access_credential_status_options(): array
{
    return [
        'pending' => 'Pendiente',
        'generated' => 'Generada',
        'sent' => 'Enviada',
        'active' => 'Activa',
        'expired' => 'Expirada',
        'revoked' => 'Revocada',
        'failed' => 'Fallida',
    ];
}

function hos_access_bundle_status_options(): array
{
    return [
        'pending' => 'Pendiente',
        'provisioning' => 'Generando accesos',
        'active' => 'Activo en todas las cerraduras',
        'partial_failed' => 'Incidencia parcial',
        'revocation_pending' => 'Pendiente de revocación',
        'revoked' => 'Revocado',
        'failed' => 'Fallido',
    ];
}

function hos_access_guide_mode_options(): array
{
    return [
        'manual' => 'Manual',
        'api' => 'API',
        'hybrid' => 'Híbrido',
    ];
}

function hos_message_event_options(): array
{
    return [
        'booking_confirmed' => 'Reserva confirmada',
        'payment_reminder_24h' => 'Recordatorio de pago 24h',
        'pre_arrival_24h' => 'Pre llegada 24h',
        'checkin_ready' => 'Acceso listo',
        'stay_instructions' => 'Instrucciones de estancia',
        'checkout_reminder' => 'Recordatorio checkout',
        'access_changed' => 'Cambio de acceso',
    ];
}

function hos_message_channel_options(): array
{
    return [
        'email' => 'Email',
    ];
}

function hos_get_setting(PDO $pdo, string $key, $default = null)
{
    $stmt = $pdo->prepare('SELECT setting_value FROM res_module_settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return ($value === false || $value === null) ? $default : $value;
}

function hos_set_setting(PDO $pdo, string $key, string $value): void
{
    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("
            INSERT INTO res_module_settings (setting_key, setting_value, updated_at)
            VALUES (?, ?, CURRENT_TIMESTAMP)
            ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([$key, $value]);
        return;
    }

    $stmt = $pdo->prepare("
        INSERT INTO res_module_settings (setting_key, setting_value, updated_at)
        VALUES (?, ?, CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP
    ");
    $stmt->execute([$key, $value]);
}

function hos_ttlock_api_base_url(): string
{
    return 'https://euapi.ttlock.com';
}

function hos_ttlock_settings(PDO $pdo): array
{
    return [
        'client_id' => trim((string) hos_get_setting($pdo, 'hospitality_ops_ttlock_client_id', '')),
        'client_secret' => trim(app_secret_decrypt_string((string) hos_get_setting($pdo, 'hospitality_ops_ttlock_client_secret', ''))),
        'username' => trim((string) hos_get_setting($pdo, 'hospitality_ops_ttlock_username', '')),
        'password_md5' => trim(app_secret_decrypt_string((string) hos_get_setting($pdo, 'hospitality_ops_ttlock_password_md5', ''))),
        'access_token' => trim(app_secret_decrypt_string((string) hos_get_setting($pdo, 'hospitality_ops_ttlock_access_token', ''))),
        'refresh_token' => trim(app_secret_decrypt_string((string) hos_get_setting($pdo, 'hospitality_ops_ttlock_refresh_token', ''))),
        'expires_at' => (int) hos_get_setting($pdo, 'hospitality_ops_ttlock_expires_at', '0'),
        'last_uid' => trim((string) hos_get_setting($pdo, 'hospitality_ops_ttlock_last_uid', '')),
        'last_scope' => trim((string) hos_get_setting($pdo, 'hospitality_ops_ttlock_last_scope', '')),
    ];
}

function hos_ttlock_is_configured(PDO $pdo): bool
{
    $settings = hos_ttlock_settings($pdo);
    return $settings['client_id'] !== '' && $settings['client_secret'] !== '' && $settings['username'] !== '' && $settings['password_md5'] !== '';
}

/**
 * TTLock exige recibir el password como MD5, pero el usuario no debería
 * tener que calcularlo manualmente desde la pantalla de configuración.
 * Conservamos la compatibilidad con hashes MD5 de 32 caracteres ya usados.
 */
function hos_ttlock_normalize_password_md5(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (preg_match('/^[a-f0-9]{32}$/i', $value)) {
        return strtolower($value);
    }
    return md5($value);
}

function hos_ttlock_clear_tokens(PDO $pdo): void
{
    hos_set_setting($pdo, 'hospitality_ops_ttlock_access_token', '');
    hos_set_setting($pdo, 'hospitality_ops_ttlock_refresh_token', '');
    hos_set_setting($pdo, 'hospitality_ops_ttlock_expires_at', '0');
    hos_set_setting($pdo, 'hospitality_ops_ttlock_last_uid', '');
    hos_set_setting($pdo, 'hospitality_ops_ttlock_last_scope', '');
}

function hos_http_post_form(string $url, array $params, int $timeout = 20): array
{
    $body = http_build_query($params);
    $headers = [
        'Content-Type: application/x-www-form-urlencoded',
        'Content-Length: ' . strlen($body),
    ];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        return ['status' => $status, 'body' => is_string($raw) ? $raw : '', 'error' => $error];
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $body,
            'timeout' => $timeout,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $context);
    $status = 0;
    foreach (($http_response_header ?? []) as $line) {
        if (preg_match('/\s(\d{3})\s/', (string) $line, $m)) {
            $status = (int) $m[1];
            break;
        }
    }
    return ['status' => $status, 'body' => is_string($raw) ? $raw : '', 'error' => ''];
}

function hos_ttlock_response_error(array $response, string $fallback): string
{
    $data = json_decode((string) ($response['body'] ?? ''), true);
    $detail = '';
    if (is_array($data)) {
        foreach (['errmsg', 'error_description', 'description', 'error'] as $key) {
            if (is_scalar($data[$key] ?? null)) {
                $detail = trim(strip_tags((string) $data[$key]));
                if ($detail !== '') {
                    break;
                }
            }
        }
    }
    if ($detail === '') {
        $detail = trim((string) ($response['error'] ?? ''));
    }
    $detail = hos_ttlock_operational_error($detail);
    if (strlen($detail) > 180) {
        $detail = substr($detail, 0, 177) . '...';
    }

    $status = (int) ($response['status'] ?? 0);
    $suffix = $detail !== '' ? ': ' . $detail : '';
    if ($status > 0) {
        $suffix .= ' (HTTP ' . $status . ')';
    }
    return $fallback . $suffix;
}

function hos_ttlock_operational_error(string $message): string
{
    $message = preg_replace('/\s+/', ' ', trim(strip_tags($message))) ?? '';
    if (stripos($message, 'not connected to any gateway') !== false) {
        return 'La cerradura no está vinculada a ningún gateway TTLock. Vincúlala desde la app TTLock y comprueba que el gateway esté en línea.';
    }

    return $message;
}

function hos_ttlock_store_tokens(PDO $pdo, array $data): void
{
    if (!empty($data['access_token'])) {
        hos_set_setting($pdo, 'hospitality_ops_ttlock_access_token', app_secret_encrypt_string((string) $data['access_token']));
    }
    if (!empty($data['refresh_token'])) {
        hos_set_setting($pdo, 'hospitality_ops_ttlock_refresh_token', app_secret_encrypt_string((string) $data['refresh_token']));
    }
    if (isset($data['expires_in'])) {
        hos_set_setting($pdo, 'hospitality_ops_ttlock_expires_at', (string) (time() + max(0, (int) $data['expires_in']) - 60));
    }
    if (!empty($data['uid'])) {
        hos_set_setting($pdo, 'hospitality_ops_ttlock_last_uid', (string) $data['uid']);
    }
    if (!empty($data['scope'])) {
        hos_set_setting($pdo, 'hospitality_ops_ttlock_last_scope', (string) $data['scope']);
    }
}

function hos_ttlock_request_access_token(PDO $pdo): array
{
    $settings = hos_ttlock_settings($pdo);
    if ($settings['client_id'] === '' || $settings['client_secret'] === '' || $settings['username'] === '' || $settings['password_md5'] === '') {
        return ['ok' => false, 'error' => 'Configuración TTLock incompleta.'];
    }

    $response = hos_http_post_form(hos_ttlock_api_base_url() . '/oauth2/token', [
        'client_id' => $settings['client_id'],
        'client_secret' => $settings['client_secret'],
        'grant_type' => 'password',
        'username' => $settings['username'],
        'password' => strtolower($settings['password_md5']),
    ]);
    $data = json_decode((string) $response['body'], true);
    if (!is_array($data) || empty($data['access_token'])) {
        return ['ok' => false, 'error' => hos_ttlock_response_error($response, 'TTLock no devolvió un token válido')];
    }

    hos_ttlock_store_tokens($pdo, $data);
    return ['ok' => true, 'data' => $data];
}

function hos_ttlock_refresh_access_token(PDO $pdo): array
{
    $settings = hos_ttlock_settings($pdo);
    if ($settings['client_id'] === '' || $settings['client_secret'] === '' || $settings['refresh_token'] === '') {
        return ['ok' => false, 'error' => 'No hay refresh token TTLock disponible.'];
    }

    $response = hos_http_post_form(hos_ttlock_api_base_url() . '/oauth2/token', [
        'client_id' => $settings['client_id'],
        'client_secret' => $settings['client_secret'],
        'grant_type' => 'refresh_token',
        'refresh_token' => $settings['refresh_token'],
    ]);
    $data = json_decode((string) $response['body'], true);
    if (!is_array($data) || empty($data['access_token'])) {
        return ['ok' => false, 'error' => hos_ttlock_response_error($response, 'No se pudo refrescar el token TTLock')];
    }

    hos_ttlock_store_tokens($pdo, $data);
    return ['ok' => true, 'data' => $data];
}

function hos_ttlock_access_token(PDO $pdo): array
{
    $settings = hos_ttlock_settings($pdo);
    if ($settings['access_token'] !== '' && $settings['expires_at'] > time()) {
        return ['ok' => true, 'access_token' => $settings['access_token']];
    }

    if ($settings['refresh_token'] !== '') {
        $refreshed = hos_ttlock_refresh_access_token($pdo);
        if (($refreshed['ok'] ?? false) === true) {
            return ['ok' => true, 'access_token' => (string) (($refreshed['data']['access_token'] ?? ''))];
        }
    }

    $issued = hos_ttlock_request_access_token($pdo);
    if (($issued['ok'] ?? false) !== true) {
        return $issued;
    }

    return ['ok' => true, 'access_token' => (string) (($issued['data']['access_token'] ?? ''))];
}

function hos_ttlock_api_post(PDO $pdo, string $path, array $params): array
{
    if (defined('HOSPITALITY_OPS_TESTING') && HOSPITALITY_OPS_TESTING === true) {
        $mock = $GLOBALS['hospitality_ops_ttlock_api_mock'] ?? null;
        if (is_callable($mock)) {
            return $mock($path, $params);
        }
    }

    $settings = hos_ttlock_settings($pdo);
    $token = hos_ttlock_access_token($pdo);
    if (($token['ok'] ?? false) !== true) {
        return ['ok' => false, 'error' => (string) ($token['error'] ?? 'No se pudo obtener el token TTLock.')];
    }

    $params = array_merge($params, [
        'clientId' => $settings['client_id'],
        'accessToken' => (string) $token['access_token'],
    ]);

    $response = hos_http_post_form(hos_ttlock_api_base_url() . $path, $params);
    $data = json_decode((string) $response['body'], true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => hos_ttlock_response_error($response, 'Respuesta TTLock no válida')];
    }

    if (isset($data['errcode']) && (int) $data['errcode'] !== 0) {
        return ['ok' => false, 'error' => hos_ttlock_operational_error((string) ($data['errmsg'] ?? 'Error TTLock')), 'data' => $data];
    }
    if ((int) ($response['status'] ?? 0) < 200 || (int) ($response['status'] ?? 0) >= 300) {
        return ['ok' => false, 'error' => hos_ttlock_response_error($response, 'TTLock rechazó la solicitud')];
    }

    return ['ok' => true, 'data' => $data];
}

function hos_ttlock_list_locks(PDO $pdo, int $pageNo = 1, int $pageSize = 100): array
{
    return hos_ttlock_api_post($pdo, '/v3/lock/list', [
        'pageNo' => max(1, $pageNo),
        'pageSize' => max(1, min(10000, $pageSize)),
        'type' => 1,
        'date' => (int) round(microtime(true) * 1000),
    ]);
}

function hos_ttlock_test_connection(PDO $pdo): array
{
    if (!hos_ttlock_is_configured($pdo)) {
        return ['ok' => false, 'error' => 'Guarda primero la configuración completa de TTLock.'];
    }

    $token = hos_ttlock_access_token($pdo);
    if (($token['ok'] ?? false) !== true) {
        return ['ok' => false, 'error' => (string) ($token['error'] ?? 'No se pudo autenticar con TTLock.')];
    }

    $locks = hos_ttlock_list_locks($pdo, 1, 20);
    if (($locks['ok'] ?? false) !== true) {
        return ['ok' => false, 'error' => 'TTLock autenticó, pero no se pudieron consultar las cerraduras: ' . (string) ($locks['error'] ?? 'sin detalle')];
    }

    $count = is_array($locks['data']['list'] ?? null) ? count($locks['data']['list']) : 0;
    return ['ok' => true, 'message' => 'Conexión TTLock válida. Cerraduras visibles: ' . $count . '.'];
}

function hos_match_unit_for_ttlock_lock(array $units, array $lock): ?array
{
    $alias = strtolower(trim((string) ($lock['lockAlias'] ?? '')));
    $name = strtolower(trim((string) ($lock['lockName'] ?? '')));
    $candidates = array_filter(array_unique([$alias, $name]));
    if (!$candidates) {
        return null;
    }

    foreach ($units as $unit) {
        $unitCode = strtolower(trim((string) ($unit['unit_code'] ?? '')));
        $unitName = strtolower(trim((string) ($unit['name'] ?? '')));
        foreach ($candidates as $candidate) {
            if ($candidate === '') {
                continue;
            }
            if ($unitCode !== '' && ($candidate === $unitCode || str_contains($candidate, $unitCode) || str_contains($unitCode, $candidate))) {
                return $unit;
            }
            if ($unitName !== '' && ($candidate === $unitName || str_contains($candidate, $unitName) || str_contains($unitName, $candidate))) {
                return $unit;
            }
        }
    }

    return null;
}

function hos_ttlock_add_passcode(PDO $pdo, int $lockId, string $passcode, string $label, int $startMs, int $endMs): array
{
    return hos_ttlock_api_post($pdo, '/v3/keyboardPwd/add', [
        'lockId' => $lockId,
        'keyboardPwd' => $passcode,
        'keyboardPwdName' => $label,
        'startDate' => $startMs,
        'endDate' => $endMs,
        'addType' => 2,
        'date' => (int) round(microtime(true) * 1000),
    ]);
}

function hos_ttlock_delete_passcode(PDO $pdo, int $lockId, int $keyboardPwdId): array
{
    return hos_ttlock_api_post($pdo, '/v3/keyboardPwd/delete', [
        'lockId' => $lockId,
        'keyboardPwdId' => $keyboardPwdId,
        'deleteType' => 2,
        'date' => (int) round(microtime(true) * 1000),
    ]);
}

function hos_ttlock_change_passcode(PDO $pdo, int $lockId, int $keyboardPwdId, string $label, int $startMs, int $endMs): array
{
    return hos_ttlock_api_post($pdo, '/v3/keyboardPwd/change', [
        'lockId' => $lockId,
        'keyboardPwdId' => $keyboardPwdId,
        'keyboardPwdName' => $label,
        'startDate' => $startMs,
        'endDate' => $endMs,
        'changeType' => 2,
        'date' => (int) round(microtime(true) * 1000),
    ]);
}

function hos_advance_access_bundle_for_checkin(PDO $pdo, int $reservationId, DateTimeImmutable $checkedInAt): array
{
    $reservation = hos_fetch_reservation($pdo, $reservationId);
    $bundle = hos_fetch_access_bundle($pdo, $reservationId);
    if (!$reservation || !$bundle) {
        return ['ok' => true, 'changed' => false];
    }
    $window = hos_reservation_access_window($pdo, $reservation, $checkedInAt);
    if (($window['ok'] ?? false) !== true) {
        return $window;
    }
    if ((string) ($bundle['valid_from'] ?? '') <= $window['start']->format('Y-m-d H:i:s')) {
        return ['ok' => true, 'changed' => false, 'window' => $window];
    }
    $failures = [];
    foreach (hos_fetch_access_bundle_items($pdo, (int) $bundle['id']) as $item) {
        $remote = hos_ttlock_change_passcode($pdo, (int) ($item['external_device_id'] ?? 0), (int) ($item['external_credential_id'] ?? 0), (string) ($bundle['credential_label'] ?? ''), (int) $window['start_ms'], (int) $window['end_ms']);
        if (($remote['ok'] ?? false) !== true) {
            $failures[] = (string) ($item['device_label'] ?? 'Cerradura') . ': ' . (string) ($remote['error'] ?? 'TTLock rechazó el cambio.');
        }
    }
    if ($failures !== []) {
        return ['ok' => false, 'error' => implode(' ', $failures)];
    }
    $validFrom = $window['start']->format('Y-m-d H:i:s');
    $validUntil = $window['end']->format('Y-m-d H:i:s');
    $pdo->prepare('UPDATE res_access_bundles SET valid_from = ?, valid_until = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$validFrom, $validUntil, (int) $bundle['id']]);
    $pdo->prepare("UPDATE res_access_credentials SET valid_from = ?, valid_until = ?, updated_at = CURRENT_TIMESTAMP WHERE reservation_id = ? AND provider_key = 'ttlock' AND status IN ('pending', 'generated', 'sent', 'active')")->execute([$validFrom, $validUntil, $reservationId]);
    hos_log_access_event($pdo, ['reservation_id' => $reservationId, 'log_type' => 'ttlock_access_window_advanced', 'provider_key' => 'ttlock', 'message' => 'La ventana TTLock se adelantó por check-in efectivo.', 'payload_json' => ['valid_from' => $validFrom, 'valid_until' => $validUntil]]);
    return ['ok' => true, 'changed' => true, 'window' => $window];
}

function hos_ttlock_list_lock_records(PDO $pdo, int $lockId, int $startMs, int $endMs, int $pageNo = 1, int $pageSize = 20): array
{
    return hos_ttlock_api_post($pdo, '/v3/lockRecord/list', [
        'lockId' => $lockId,
        'startDate' => $startMs,
        'endDate' => $endMs,
        'pageNo' => max(1, $pageNo),
        'pageSize' => max(1, min(100, $pageSize)),
        'date' => (int) round(microtime(true) * 1000),
    ]);
}

function hos_ttlock_list_keyboard_passwords(PDO $pdo, int $lockId, int $pageNo = 1, int $pageSize = 100): array
{
    return hos_ttlock_api_post($pdo, '/v3/lock/listKeyboardPwd', [
        'lockId' => $lockId,
        'pageNo' => max(1, $pageNo),
        'pageSize' => max(1, min(100, $pageSize)),
        'date' => (int) round(microtime(true) * 1000),
    ]);
}

function hos_ttlock_remote_status_to_local($status): string
{
    $status = (int) $status;
    return match ($status) {
        1 => 'active',
        2 => 'expired',
        3, 4, 6, 8 => 'pending',
        5, 7, 9 => 'failed',
        default => 'generated',
    };
}

function hos_mysql_datetime_from_ms($value): ?string
{
    $ms = (int) $value;
    if ($ms <= 0) {
        return null;
    }
    return date('Y-m-d H:i:s', (int) floor($ms / 1000));
}

function hos_fetch_properties(PDO $pdo): array
{
    hos_bootstrap($pdo);

    try {
        $stmt = $pdo->query("SELECT * FROM res_properties WHERE is_active = 1 ORDER BY name ASC");
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_unit_types(PDO $pdo): array
{
    hos_bootstrap($pdo);

    try {
        $stmt = $pdo->query("SELECT * FROM res_unit_types WHERE is_active = 1 ORDER BY name ASC");
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_units(PDO $pdo, ?int $propertyId = null, bool $includeInactive = false): array
{
    hos_bootstrap($pdo);

    $sql = "
        SELECT u.*, p.name AS property_name, t.name AS unit_type_name,
            (
                SELECT COALESCE(SUM(COALESCE(r.adults, 0) + COALESCE(r.children, 0) + COALESCE(r.babies, 0)), 0)
                FROM res_reservations r
                WHERE r.unit_id = u.id
                  AND r.status IN ('confirmed', 'in_progress', 'checked_in')
                  AND r.checkin_date <= CURRENT_DATE
                  AND r.checkout_date > CURRENT_DATE
            ) AS current_occupants
        FROM res_units u
        INNER JOIN res_properties p ON p.id = u.property_id
        LEFT JOIN res_unit_types t ON t.id = u.unit_type_id
        WHERE 1 = 1
    ";
    if (!$includeInactive) {
        $sql .= ' AND u.is_active = 1';
    }
    $params = [];
    if ($propertyId) {
        $sql .= " AND u.property_id = ?";
        $params[] = $propertyId;
    }
    $sql .= " ORDER BY p.name ASC, u.sort_order ASC, u.unit_code ASC, u.id ASC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Rutas internas canónicas del módulo. El lanzador global expone una sola
 * entrada; la navegación operativa sucede desde el Core Hero de cada vista.
 *
 * @return array<int, array{view:string,label:string,key:string,query?:string}>
 */
function hos_module_navigation_items(bool $includeReservationCalendar = false): array
{
    $arrivalsBadge = ['arrivals' => 0, 'departures' => 0, 'delayed' => 0];
    global $pdo;
    if (($pdo ?? null) instanceof PDO) {
        $opsToday = hos_fetch_arrivals_departures($pdo, date('Y-m-d'));
        $arrivalsBadge = [
            'arrivals' => count($opsToday['arrivals'] ?? []),
            'departures' => count($opsToday['departures'] ?? []),
            'delayed' => count($opsToday['delayed'] ?? []),
        ];
    }
    $items = [
        ['view' => 'hospitality_ops_dashboard', 'label' => 'Hospedaje', 'key' => 'hospitality_ops_dashboard', 'icon' => 'home'],
        ['view' => 'hospitality_ops_estancias', 'label' => 'Reservas', 'key' => 'hospitality_ops_estancias', 'icon' => 'calendar'],
        ['view' => 'hospitality_ops_llegadas_salidas', 'label' => 'Llegadas y salidas', 'key' => 'hospitality_ops_llegadas_salidas', 'icon' => 'arrows', 'badge' => $arrivalsBadge],
        ['view' => 'hospitality_ops_habitaciones', 'label' => 'Habitaciones', 'key' => 'hospitality_ops_habitaciones', 'icon' => 'bed'],
        ['view' => 'hospitality_ops_bloqueos', 'label' => 'Bloqueos', 'key' => 'hospitality_ops_bloqueos', 'icon' => 'lock'],
        ['view' => 'hospitality_ops_limpieza', 'label' => 'Limpieza', 'key' => 'hospitality_ops_limpieza', 'icon' => 'sparkles'],
        ['view' => 'hospitality_ops_accesos', 'label' => 'Accesos', 'key' => 'hospitality_ops_accesos', 'icon' => 'key'],
        ['view' => 'hospitality_ops_comunicaciones', 'label' => 'Comunicaciones', 'key' => 'hospitality_ops_comunicaciones', 'icon' => 'message'],
        ['view' => 'hospitality_ops_cobros', 'label' => 'Cobros', 'key' => 'hospitality_ops_cobros', 'icon' => 'card'],
    ];
    if ($includeReservationCalendar) {
        $items[] = ['view' => 'hospitality_ops_calendario', 'label' => 'Calendario de reservas', 'key' => 'hospitality_ops_calendario', 'icon' => 'calendar-days'];
    }
    return $items;
}

function hos_fetch_crm_clients(PDO $pdo, string $search = '', int $limit = 100): array
{
    $search = trim($search);
    $sql = "SELECT id, name, email, phone, dni, document_type FROM clients WHERE 1=1";
    $params = [];
    if ($search !== '') {
        $sql .= " AND (LOWER(COALESCE(name, '')) LIKE ? OR LOWER(COALESCE(email, '')) LIKE ? OR LOWER(COALESCE(phone, '')) LIKE ? OR LOWER(COALESCE(dni, '')) LIKE ?)";
        $like = '%' . strtolower($search) . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $sql .= " ORDER BY name ASC LIMIT " . max(1, min(250, $limit));

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/** @return array<int,array<string,mixed>> */
function hos_fetch_crm_clients_by_ids(PDO $pdo, array $clientIds): array
{
    $clientIds = array_values(array_unique(array_filter(array_map('intval', $clientIds), static fn(int $id): bool => $id > 0)));
    if ($clientIds === []) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($clientIds), '?'));
    $stmt = $pdo->prepare("SELECT id, name, email, phone, dni, document_type FROM clients WHERE id IN ($placeholders)");
    $stmt->execute($clientIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $byId = [];
    foreach ($rows as $row) {
        $byId[(int) $row['id']] = $row;
    }

    return array_values(array_filter(array_map(static fn(int $id): ?array => $byId[$id] ?? null, $clientIds)));
}

/** @return array<int,array<string,mixed>> */
function hos_fetch_reservation_guests(PDO $pdo, int $reservationId): array
{
    if ($reservationId <= 0 || !hos_table_exists($pdo, 'res_reservation_guests')) {
        return [];
    }

    $stmt = $pdo->prepare("\n        SELECT rg.reservation_id, rg.client_id, rg.is_primary, rg.created_at,\n            c.name, c.email, c.phone, c.dni, c.document_type\n        FROM res_reservation_guests rg\n        INNER JOIN clients c ON c.id = rg.client_id\n        WHERE rg.reservation_id = ?\n        ORDER BY rg.is_primary DESC, rg.id ASC\n    ");
    $stmt->execute([$reservationId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/** @return array{primary:array<string,mixed>,companions:array<int,array<string,mixed>>}|null */
function hos_resolve_reservation_guests(PDO $pdo, int $primaryClientId, array $companionClientIds): ?array
{
    $primaryClientId = max(0, $primaryClientId);
    $companionClientIds = array_values(array_unique(array_filter(array_map('intval', $companionClientIds), static fn(int $id): bool => $id > 0 && $id !== $primaryClientId)));
    if ($primaryClientId <= 0) {
        return null;
    }

    $clients = hos_fetch_crm_clients_by_ids($pdo, array_merge([$primaryClientId], $companionClientIds));
    $byId = [];
    foreach ($clients as $client) {
        $byId[(int) $client['id']] = $client;
    }
    if (!isset($byId[$primaryClientId]) || count($byId) !== count($companionClientIds) + 1) {
        return null;
    }

    return [
        'primary' => $byId[$primaryClientId],
        'companions' => array_map(static fn(int $id): array => $byId[$id], $companionClientIds),
    ];
}

function hos_sync_reservation_guests(PDO $pdo, int $reservationId, int $primaryClientId, array $companionClientIds): void
{
    $guests = hos_resolve_reservation_guests($pdo, $primaryClientId, $companionClientIds);
    if ($reservationId <= 0 || $guests === null) {
        throw new InvalidArgumentException('Los huéspedes CRM de la reserva no son válidos.');
    }

    $pdo->prepare('DELETE FROM res_reservation_guests WHERE reservation_id = ?')->execute([$reservationId]);
    $insert = $pdo->prepare('INSERT INTO res_reservation_guests (reservation_id, client_id, is_primary) VALUES (?, ?, ?)');
    $insert->execute([$reservationId, $primaryClientId, 1]);
    foreach ($guests['companions'] as $companion) {
        $insert->execute([$reservationId, (int) $companion['id'], 0]);
    }
}

function hos_fetch_crm_prospects(PDO $pdo, string $search = '', int $limit = 100): array
{
    $search = trim($search);
    $sql = "SELECT id, name, email, phone, converted_client_id FROM prospects WHERE 1=1";
    $params = [];
    if ($search !== '') {
        $sql .= " AND (LOWER(COALESCE(name, '')) LIKE ? OR LOWER(COALESCE(email, '')) LIKE ? OR LOWER(COALESCE(phone, '')) LIKE ?)";
        $like = '%' . strtolower($search) . '%';
        array_push($params, $like, $like, $like);
    }
    $sql .= " ORDER BY name ASC LIMIT " . max(1, min(250, $limit));

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_reservations(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);

    $viewDate = trim((string) ($filters['date'] ?? ''));
    $propertyId = (int) ($filters['property_id'] ?? 0);
    $status = trim((string) ($filters['status'] ?? ''));
    $search = trim((string) ($filters['q'] ?? ''));
    $sql = "
        SELECT
            r.*,
            p.name AS property_name,
            u.name AS unit_name,
            u.unit_code,
            c.name AS crm_client_name,
            c.email AS crm_client_email,
            c.phone AS crm_client_phone
        FROM res_reservations r
        INNER JOIN res_properties p ON p.id = r.property_id
        INNER JOIN res_units u ON u.id = r.unit_id
        LEFT JOIN clients c ON c.id = r.client_id
        WHERE 1=1
    ";
    $params = [];
    if ($propertyId > 0) {
        $sql .= " AND r.property_id = ?";
        $params[] = $propertyId;
    }
    if ($status !== '') {
        $sql .= " AND r.status = ?";
        $params[] = $status;
    }
    if ($viewDate !== '') {
        $sql .= " AND r.checkin_date <= ? AND r.checkout_date > ?";
        $params[] = $viewDate;
        $params[] = $viewDate;
    }
    if ($search !== '') {
        $sql .= " AND (LOWER(r.guest_name) LIKE ? OR LOWER(COALESCE(r.guest_email, '')) LIKE ? OR LOWER(u.unit_code) LIKE ? OR LOWER(p.name) LIKE ? OR LOWER(COALESCE(c.name, '')) LIKE ?)";
        $like = '%' . strtolower($search) . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    $sql .= " ORDER BY r.checkin_date ASC, r.id DESC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_blocks(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);

    $propertyId = (int) ($filters['property_id'] ?? 0);
    $status = trim((string) ($filters['status'] ?? ''));
    $sql = "
        SELECT b.*, p.name AS property_name, u.name AS unit_name, u.unit_code
        FROM res_maintenance_blocks b
        INNER JOIN res_properties p ON p.id = b.property_id
        INNER JOIN res_units u ON u.id = b.unit_id
        WHERE 1=1
    ";
    $params = [];
    if ($propertyId > 0) {
        $sql .= " AND b.property_id = ?";
        $params[] = $propertyId;
    }
    if ($status !== '') {
        $sql .= " AND b.status = ?";
        $params[] = $status;
    }
    $sql .= " ORDER BY b.start_date DESC, b.id DESC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_dashboard_metrics(PDO $pdo, string $today, int $propertyId = 0): array
{
    hos_bootstrap($pdo);

    $metrics = [
        'active_units' => 0,
        'active_stays' => 0,
        'arrivals' => 0,
        'departures' => 0,
        'blocked_units' => 0,
        'pending_checkins' => 0,
        'pending_cleaning' => 0,
        'access_change_alerts' => 0,
    ];

    try {
        if ($propertyId > 0) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM res_units WHERE is_active = 1 AND property_id = ?");
            $stmt->execute([$propertyId]);
            $metrics['active_units'] = (int) $stmt->fetchColumn();
        } else {
            $metrics['active_units'] = (int) $pdo->query("SELECT COUNT(*) FROM res_units WHERE is_active = 1")->fetchColumn();
        }
        $sql = "SELECT COUNT(*) FROM res_reservations WHERE status IN ('pending_confirmation','confirmed','in_progress','checked_in') AND checkin_date <= ? AND checkout_date > ?";
        $params = [$today, $today];
        if ($propertyId > 0) {
            $sql .= " AND property_id = ?";
            $params[] = $propertyId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $metrics['active_stays'] = (int) $stmt->fetchColumn();
        $sql = "SELECT COUNT(*) FROM res_reservations WHERE checkin_date = ? AND status IN ('pending_confirmation','confirmed','in_progress','checked_in')";
        $params = [$today];
        if ($propertyId > 0) {
            $sql .= " AND property_id = ?";
            $params[] = $propertyId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $metrics['arrivals'] = (int) $stmt->fetchColumn();
        $sql = "SELECT COUNT(*) FROM res_reservations WHERE checkout_date = ? AND status IN ('confirmed','in_progress','checked_in','checked_out')";
        $params = [$today];
        if ($propertyId > 0) {
            $sql .= " AND property_id = ?";
            $params[] = $propertyId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $metrics['departures'] = (int) $stmt->fetchColumn();
        $sql = "SELECT COUNT(*) FROM res_maintenance_blocks WHERE status IN ('scheduled','active') AND start_date <= ? AND end_date >= ?";
        $params = [$today, $today];
        if ($propertyId > 0) {
            $sql .= " AND property_id = ?";
            $params[] = $propertyId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $metrics['blocked_units'] = (int) $stmt->fetchColumn();
        $sql = "SELECT COUNT(*) FROM res_reservations WHERE checkin_date = ? AND status IN ('pending_confirmation','confirmed')";
        $params = [$today];
        if ($propertyId > 0) {
            $sql .= " AND property_id = ?";
            $params[] = $propertyId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $metrics['pending_checkins'] = (int) $stmt->fetchColumn();
        if ($propertyId > 0) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM res_units WHERE clean_status IN ('pending','in_progress') AND property_id = ?");
            $stmt->execute([$propertyId]);
            $metrics['pending_cleaning'] = (int) $stmt->fetchColumn();
        } else {
            $stmt = $pdo->query("SELECT COUNT(*) FROM res_units WHERE clean_status IN ('pending','in_progress')");
            $metrics['pending_cleaning'] = (int) $stmt->fetchColumn();
        }
        $metrics['access_change_alerts'] = count(hos_fetch_access_change_alerts($pdo, $today, $propertyId));
        $payments = hos_fetch_payment_overview($pdo, ['property_id' => $propertyId]);
        $metrics['payment_pending_count'] = (int) ($payments['pending_count'] ?? 0);
        $metrics['payment_pending_amount'] = (float) ($payments['pending_amount'] ?? 0);
    } catch (Throwable $e) {
    }

    return $metrics;
}

function hos_fetch_arrivals_departures(PDO $pdo, string $today, int $propertyId = 0, ?string $now = null): array
{
    hos_bootstrap($pdo);

    $arrivals = [];
    $departures = [];
    $active = [];
    $delayed = [];
    try {
        $stmt = $pdo->prepare("
            SELECT r.*, p.name AS property_name, p.timezone AS property_timezone, u.name AS unit_name, u.unit_code
            FROM res_reservations r
            INNER JOIN res_properties p ON p.id = r.property_id
            INNER JOIN res_units u ON u.id = r.unit_id
            WHERE r.checkin_date = ?
              AND r.status IN ('pending_confirmation','confirmed','in_progress')
              " . ($propertyId > 0 ? "AND r.property_id = ? " : "") . "
            ORDER BY r.arrival_time_expected ASC, r.id DESC
        ");
        $stmt->execute($propertyId > 0 ? [$today, $propertyId] : [$today]);
        $arrivals = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmt = $pdo->prepare("
            SELECT r.*, p.name AS property_name, p.timezone AS property_timezone, u.name AS unit_name, u.unit_code
            FROM res_reservations r
            INNER JOIN res_properties p ON p.id = r.property_id
            INNER JOIN res_units u ON u.id = r.unit_id
            WHERE r.checkout_date = ?
              AND r.status IN ('confirmed','in_progress','checked_in')
              " . ($propertyId > 0 ? "AND r.property_id = ? " : "") . "
            ORDER BY r.departure_time_expected ASC, r.id DESC
        ");
        $stmt->execute($propertyId > 0 ? [$today, $propertyId] : [$today]);
        $departures = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmt = $pdo->prepare("
            SELECT r.*, p.name AS property_name, p.timezone AS property_timezone, u.name AS unit_name, u.unit_code
            FROM res_reservations r
            INNER JOIN res_properties p ON p.id = r.property_id
            INNER JOIN res_units u ON u.id = r.unit_id
            WHERE r.checkin_date <= ? AND r.checkout_date > ? AND r.status IN ('pending_confirmation','confirmed','in_progress','checked_in')
              " . ($propertyId > 0 ? "AND r.property_id = ? " : "") . "
            ORDER BY p.name ASC, u.unit_code ASC
        ");
        $stmt->execute($propertyId > 0 ? [$today, $today, $propertyId] : [$today, $today]);
        $active = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
    }

    foreach ($arrivals as &$arrival) {
        $timezone = trim((string) ($arrival['property_timezone'] ?? 'Europe/Madrid')) ?: 'Europe/Madrid';
        try {
            $zone = new DateTimeZone($timezone);
            $currentAt = new DateTimeImmutable($now ?: 'now', $zone);
            $arrivalAt = DateTimeImmutable::createFromFormat('!Y-m-d H:i', (string) $arrival['checkin_date'] . ' ' . (hos_parse_time((string) ($arrival['arrival_time_expected'] ?? '')) ?: '08:00'), $zone);
        } catch (Throwable) {
            continue;
        }
        $arrival['is_delayed_checkin'] = $arrivalAt instanceof DateTimeImmutable
            && empty($arrival['actual_checkin_at'])
            && $arrivalAt <= $currentAt;
        if ($arrival['is_delayed_checkin']) {
            $delayed[] = $arrival;
        }
    }
    unset($arrival);

    return [
        'arrivals' => $arrivals,
        'departures' => $departures,
        'active' => $active,
        'delayed' => $delayed,
    ];
}

function hos_group_access_change_alerts_by_property(array $alerts): array
{
    $groups = [];
    foreach ($alerts as $alert) {
        $row = $alert['reservation'] ?? [];
        $propertyId = (int) ($row['property_id'] ?? 0);
        $propertyName = (string) ($row['property_name'] ?? ('Propiedad #' . $propertyId));
        if (!isset($groups[$propertyId])) {
            $groups[$propertyId] = [
                'property_id' => $propertyId,
                'property_name' => $propertyName,
                'count' => 0,
                'reasons' => [],
                'items' => [],
            ];
        }
        $groups[$propertyId]['count']++;
        $reason = (string) ($alert['reason'] ?? 'unknown');
        $groups[$propertyId]['reasons'][$reason] = (int) ($groups[$propertyId]['reasons'][$reason] ?? 0) + 1;
        $groups[$propertyId]['items'][] = $alert;
    }
    usort($groups, static function (array $a, array $b): int {
        return [$b['count'], $a['property_name']] <=> [$a['count'], $b['property_name']];
    });
    return $groups;
}

function hos_fetch_cleaning_queue(PDO $pdo, string $today, int $propertyId = 0): array
{
    hos_bootstrap($pdo);

    $params = [$today];
    $propertyWhere = '';
    if ($propertyId > 0) {
        $propertyWhere = ' AND u.property_id = ?';
        $params[] = $propertyId;
    }

    $sql = "
        SELECT
            u.*,
            p.name AS property_name,
            (
                SELECT guest_name
                FROM res_reservations r
                WHERE r.unit_id = u.id
                  AND r.checkout_date = ?
                ORDER BY r.id DESC
                LIMIT 1
            ) AS departing_guest_name
        FROM res_units u
        INNER JOIN res_properties p ON p.id = u.property_id
        WHERE u.is_active = 1
          AND (
                u.clean_status IN ('pending', 'in_progress')
                OR EXISTS (
                    SELECT 1
                    FROM res_reservations r2
                    WHERE r2.unit_id = u.id
                      AND r2.checkout_date = ?
                )
          )
          {$propertyWhere}
        ORDER BY
            CASE u.clean_status
                WHEN 'pending' THEN 1
                WHEN 'in_progress' THEN 2
                WHEN 'done' THEN 3
                ELSE 4
            END,
            p.name ASC,
            u.unit_code ASC
    ";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge([$today, $today], $propertyId > 0 ? [$propertyId] : []));
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_calendar_data(PDO $pdo, string $from, string $to, ?int $propertyId = null): array
{
    $units = hos_fetch_units($pdo, $propertyId);
    $reservations = hos_fetch_reservations($pdo, ['property_id' => $propertyId ?: 0]);
    $blocks = hos_fetch_blocks($pdo, ['property_id' => $propertyId ?: 0]);

    $events = [];
    foreach ($reservations as $row) {
        if ($propertyId && (int) $row['property_id'] !== $propertyId) {
            continue;
        }
        if ($row['checkout_date'] <= $from || $row['checkin_date'] >= $to) {
            continue;
        }
        $arrival = substr(trim((string) ($row['arrival_time_expected'] ?? '')), 0, 5);
        $departure = substr(trim((string) ($row['departure_time_expected'] ?? '')), 0, 5);
        $arrival = hos_parse_time($arrival) !== null ? $arrival : '08:00';
        $departure = hos_parse_time($departure) !== null ? $departure : '19:00';
        $events[] = [
            'type' => 'reservation',
            'id' => (int) $row['id'],
            'unit_id' => (int) $row['unit_id'],
            'title' => (string) $row['unit_code'] . ' · ' . $row['guest_name'],
            'status' => (string) $row['status'],
            'start' => (string) $row['checkin_date'] . 'T' . $arrival . ':00',
            'end' => (string) $row['checkout_date'] . 'T' . $departure . ':00',
            'allDay' => false,
            'backgroundColor' => '#10b981',
            'borderColor' => '#059669',
            'extendedProps' => [
                'event_type' => 'reservation',
                'unit_id' => (int) $row['unit_id'],
                'unit_code' => (string) $row['unit_code'],
                'property_name' => (string) $row['property_name'],
                'guest_name' => (string) $row['guest_name'],
                'arrival_time' => $arrival,
                'departure_time' => $departure,
                'edit_url' => 'router.php?view=hospitality_ops_estancias&open_edit=' . (int) $row['id'],
                'push_url' => 'admin.php?view=hospitality_ops_estancias&open_edit=' . (int) $row['id'],
            ],
        ];
    }
    foreach ($blocks as $row) {
        if (!in_array((string) ($row['status'] ?? ''), ['scheduled', 'active'], true)) {
            continue;
        }
        if ($row['end_date'] < $from || $row['start_date'] > $to) {
            continue;
        }
        $events[] = [
            'type' => 'block',
            'id' => (int) $row['id'],
            'unit_id' => (int) $row['unit_id'],
            'title' => (string) $row['unit_code'] . ' · ' . $row['title'],
            'status' => (string) $row['status'],
            'start' => (string) $row['start_date'],
            'end' => date('Y-m-d', strtotime((string) $row['end_date'] . ' +1 day')),
            'backgroundColor' => '#ef4444',
            'borderColor' => '#dc2626',
            'extendedProps' => [
                'event_type' => 'block',
                'unit_id' => (int) $row['unit_id'],
                'unit_code' => (string) $row['unit_code'],
                'property_name' => (string) $row['property_name'],
                'edit_url' => 'router.php?view=hospitality_ops_bloqueos&open_edit=' . (int) $row['id'],
                'push_url' => 'admin.php?view=hospitality_ops_bloqueos&open_edit=' . (int) $row['id'],
            ],
        ];
    }

    return [
        'units' => $units,
        'events' => $events,
    ];
}

function hos_dates_overlap(string $startA, string $endA, string $startB, string $endB): bool
{
    return $startA < $endB && $endA > $startB;
}

function hos_parse_date(string $value): ?DateTimeImmutable
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
        return null;
    }
    return $date;
}

function hos_parse_time(string $value): ?string
{
    $value = trim($value);
    if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $value, $matches) !== 1) {
        return null;
    }
    $hours = (int) $matches[1];
    $minutes = (int) $matches[2];
    $seconds = isset($matches[3]) ? (int) $matches[3] : 0;
    if ($hours > 23 || $minutes > 59 || $seconds > 59) {
        return null;
    }
    return sprintf('%02d:%02d', $hours, $minutes);
}

function hos_fetch_property_unit(PDO $pdo, int $propertyId, int $unitId, bool $activeOnly = true): ?array
{
    if ($propertyId <= 0 || $unitId <= 0) {
        return null;
    }
    try {
        $sql = "
            SELECT u.*, p.name AS property_name, p.timezone AS property_timezone, p.is_active AS property_is_active
            FROM res_units u
            INNER JOIN res_properties p ON p.id = u.property_id
            WHERE u.id = ? AND u.property_id = ?
        ";
        if ($activeOnly) {
            $sql .= ' AND u.is_active = 1 AND p.is_active = 1';
        }
        $sql .= ' LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$unitId, $propertyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_reservation_transition_allowed(string $from, string $to): bool
{
    $transitions = [
        'draft' => ['pending_confirmation', 'confirmed', 'cancelled'],
        'pending_confirmation' => ['confirmed', 'cancelled', 'no_show'],
        'confirmed' => ['in_progress', 'checked_in', 'cancelled', 'no_show'],
        'in_progress' => ['checked_in', 'checked_out', 'cancelled'],
        'checked_in' => ['checked_out'],
        'checked_out' => [],
        'cancelled' => [],
        'no_show' => [],
    ];
    return $from === $to || in_array($to, $transitions[$from] ?? [], true);
}

function hos_reservation_has_active_stay(PDO $pdo, int $unitId, ?int $excludeReservationId = null): bool
{
    if ($unitId <= 0) {
        return false;
    }
    $sql = "SELECT id FROM res_reservations WHERE unit_id = ? AND status IN ('pending_confirmation','confirmed','in_progress','checked_in')";
    $params = [$unitId];
    if ($excludeReservationId !== null && $excludeReservationId > 0) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeReservationId;
    }
    $sql .= ' LIMIT 1';
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function hos_has_reservation_overlap(PDO $pdo, int $unitId, string $checkinDate, string $checkoutDate, int $excludeId = 0): bool
{
    $sql = "
        SELECT id
        FROM res_reservations
        WHERE unit_id = ?
          AND status IN ('pending_confirmation','confirmed','in_progress','checked_in')
          AND checkin_date < ?
          AND checkout_date > ?
    ";
    $params = [$unitId, $checkoutDate, $checkinDate];
    if ($excludeId > 0) {
        $sql .= " AND id <> ?";
        $params[] = $excludeId;
    }
    $sql .= " LIMIT 1";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/** @return array{start:DateTimeImmutable,end:DateTimeImmutable}|null */
function hos_reservation_interval(string $checkinDate, string $checkoutDate, string $arrivalTime, string $departureTime): ?array
{
    $checkin = hos_parse_date($checkinDate);
    $checkout = hos_parse_date($checkoutDate);
    $arrival = hos_parse_time($arrivalTime);
    $departure = hos_parse_time($departureTime);
    if (!$checkin || !$checkout || $arrival === null || $departure === null) {
        return null;
    }
    $timezone = new DateTimeZone('UTC');
    $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $checkin->format('Y-m-d') . ' ' . $arrival, $timezone);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $checkout->format('Y-m-d') . ' ' . $departure, $timezone);
    if (!$start || !$end || $end <= $start) {
        return null;
    }
    return ['start' => $start, 'end' => $end];
}

function hos_has_reservation_datetime_overlap(PDO $pdo, int $unitId, string $checkinDate, string $checkoutDate, string $arrivalTime, string $departureTime, int $excludeId = 0): bool
{
    $candidate = hos_reservation_interval($checkinDate, $checkoutDate, $arrivalTime, $departureTime);
    if ($unitId <= 0 || $candidate === null) {
        return true;
    }
    $sql = "
        SELECT checkin_date, checkout_date, arrival_time_expected, departure_time_expected
        FROM res_reservations
        WHERE unit_id = ?
          AND status IN ('pending_confirmation','confirmed','in_progress','checked_in')
          AND checkin_date <= ?
          AND checkout_date >= ?
    ";
    $params = [$unitId, $checkoutDate, $checkinDate];
    if ($excludeId > 0) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $reservation) {
            $existing = hos_reservation_interval(
                (string) ($reservation['checkin_date'] ?? ''),
                (string) ($reservation['checkout_date'] ?? ''),
                trim((string) ($reservation['arrival_time_expected'] ?? '')) ?: '08:00',
                trim((string) ($reservation['departure_time_expected'] ?? '')) ?: '19:00'
            );
            if ($existing !== null && $candidate['start'] < $existing['end'] && $candidate['end'] > $existing['start']) {
                return true;
            }
        }
    } catch (Throwable) {
        return true;
    }
    return false;
}

function hos_lock_reservation_unit(PDO $pdo, int $unitId): bool
{
    if ($unitId <= 0) {
        return false;
    }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $sql = 'SELECT id FROM res_units WHERE id = ?' . ($driver === 'mysql' ? ' FOR UPDATE' : '') . ' LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$unitId]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

function hos_has_block_overlap(PDO $pdo, int $unitId, string $startDate, string $endDate, int $excludeId = 0): bool
{
    $sql = "
        SELECT id
        FROM res_maintenance_blocks
        WHERE unit_id = ?
          AND status IN ('scheduled','active')
          AND start_date <= ?
          AND end_date >= ?
    ";
    $params = [$unitId, $endDate, $startDate];
    if ($excludeId > 0) {
        $sql .= " AND id <> ?";
        $params[] = $excludeId;
    }
    $sql .= " LIMIT 1";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function hos_fetch_reservation(PDO $pdo, int $reservationId): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT
                r.*,
                p.name AS property_name,
                u.name AS unit_name,
                u.unit_code,
                c.name AS crm_client_name,
                c.email AS crm_client_email,
                c.phone AS crm_client_phone
            FROM res_reservations r
            INNER JOIN res_properties p ON p.id = r.property_id
            INNER JOIN res_units u ON u.id = r.unit_id
            LEFT JOIN clients c ON c.id = r.client_id
            WHERE r.id = ?
            LIMIT 1
        ");
        $stmt->execute([$reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_payment_links(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);

    if (!hos_table_exists($pdo, 'res_payment_links')) {
        return [];
    }

    $sql = "
        SELECT
            l.*,
            r.guest_name,
            r.checkin_date,
            r.checkout_date,
            r.property_id,
            r.unit_id,
            p.name AS property_name,
            u.unit_code,
            u.name AS unit_name,
            po.status AS core_order_status,
            po.paid_at AS core_order_paid_at,
            pa.external_checkout_url AS core_checkout_url
        FROM res_payment_links l
        INNER JOIN res_reservations r ON r.id = l.reservation_id
        INNER JOIN res_properties p ON p.id = r.property_id
        INNER JOIN res_units u ON u.id = r.unit_id
        LEFT JOIN payment_orders po ON po.id = l.core_order_id
        LEFT JOIN (
            SELECT p1.order_id, p1.external_checkout_url
            FROM payment_attempts p1
            INNER JOIN (
                SELECT order_id, MAX(id) AS latest_id
                FROM payment_attempts
                GROUP BY order_id
            ) latest ON latest.latest_id = p1.id
        ) pa ON pa.order_id = po.id
        WHERE 1=1
    ";
    $params = [];
    $reservationId = (int) ($filters['reservation_id'] ?? 0);
    $propertyId = (int) ($filters['property_id'] ?? 0);
    $status = trim((string) ($filters['status'] ?? ''));
    if ($reservationId > 0) {
        $sql .= " AND l.reservation_id = ?";
        $params[] = $reservationId;
    }
    if ($propertyId > 0) {
        $sql .= " AND r.property_id = ?";
        $params[] = $propertyId;
    }
    if ($status !== '') {
        $sql .= " AND l.status = ?";
        $params[] = $status;
    }
    $sql .= " ORDER BY l.created_at DESC, l.id DESC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_payment_overview(PDO $pdo, array $filters = []): array
{
    $links = hos_fetch_payment_links($pdo, $filters);
    $overview = [
        'pending_count' => 0,
        'pending_amount' => 0.0,
        'paid_count' => 0,
        'paid_amount' => 0.0,
        'draft_count' => 0,
        'draft_amount' => 0.0,
    ];

    foreach ($links as $link) {
        $amount = (float) ($link['amount'] ?? 0);
        $status = (string) ($link['status'] ?? 'draft');
        $coreOrderStatus = strtolower((string) ($link['core_order_status'] ?? ''));
        $isPaid = $status === 'paid' || in_array($coreOrderStatus, ['paid', 'succeeded', 'completed'], true);

        if ($isPaid) {
            $overview['paid_count']++;
            $overview['paid_amount'] += $amount;
            continue;
        }
        if ($status === 'draft') {
            $overview['draft_count']++;
            $overview['draft_amount'] += $amount;
            continue;
        }
        if (in_array($status, ['sent', 'expired'], true)) {
            $overview['pending_count']++;
            $overview['pending_amount'] += $amount;
        }
    }

    return $overview;
}

function hos_fetch_payment_link(PDO $pdo, int $linkId): ?array
{
    hos_bootstrap($pdo);

    if ($linkId <= 0 || !hos_table_exists($pdo, 'res_payment_links')) {
        return null;
    }

    try {
        $stmt = $pdo->prepare("SELECT * FROM res_payment_links WHERE id = ? LIMIT 1");
        $stmt->execute([$linkId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_reservation_payment_link(PDO $pdo, int $reservationId, bool $preferPending = true): ?array
{
    $links = hos_fetch_payment_links($pdo, ['reservation_id' => $reservationId]);
    if (!$links) {
        return null;
    }

    if ($preferPending) {
        foreach ($links as $link) {
            $status = (string) ($link['status'] ?? '');
            $coreOrderStatus = strtolower((string) ($link['core_order_status'] ?? ''));
            if (in_array($status, ['sent', 'draft'], true) || in_array($coreOrderStatus, ['pending', 'processing', 'requires_action'], true)) {
                return $link;
            }
        }
    }

    return $links[0] ?? null;
}

function hos_reconcile_payment_links(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);

    if (!hos_table_exists($pdo, 'res_payment_links') || !hos_table_exists($pdo, 'payment_orders')) {
        return ['ok' => true, 'processed' => 0, 'updated' => 0, 'message' => 'Sin tablas de cobros para conciliar.'];
    }

    $links = hos_fetch_payment_links($pdo, $filters);
    $processed = 0;
    $updated = 0;

    foreach ($links as $link) {
        $processed++;
        $linkId = (int) ($link['id'] ?? 0);
        $currentStatus = (string) ($link['status'] ?? 'draft');
        $coreStatus = (string) ($link['core_order_status'] ?? '');
        $nextStatus = $coreStatus !== '' ? hos_map_core_order_status_to_payment_link_status($coreStatus, $currentStatus) : $currentStatus;
        $checkoutUrl = trim((string) ($link['core_checkout_url'] ?? ''));
        $paymentUrl = trim((string) ($link['payment_url'] ?? ''));
        $nextPaymentUrl = $paymentUrl !== '' ? $paymentUrl : ($checkoutUrl !== '' ? $checkoutUrl : $paymentUrl);

        if ($linkId <= 0) {
            continue;
        }
        if ($nextStatus === $currentStatus && $nextPaymentUrl === $paymentUrl) {
            continue;
        }

        try {
            $stmt = $pdo->prepare("
                UPDATE res_payment_links
                SET status = ?, payment_url = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $stmt->execute([$nextStatus, $nextPaymentUrl !== '' ? $nextPaymentUrl : null, $linkId]);
            $updated++;
        } catch (Throwable $e) {
        }
    }

    return [
        'ok' => true,
        'processed' => $processed,
        'updated' => $updated,
        'message' => 'Conciliación de cobros ejecutada. Revisados: ' . $processed . ' · Actualizados: ' . $updated . '.',
    ];
}

function hos_ensure_access_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    try {
        if (!hos_table_exists($pdo, 'res_access_devices')) {
            if ($driver === 'sqlite') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_access_devices (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        property_id INTEGER NOT NULL,
                        unit_id INTEGER NOT NULL,
                        provider_key TEXT NOT NULL DEFAULT 'manual',
                        device_label TEXT NOT NULL,
                        external_device_id TEXT NULL,
                        is_active INTEGER NOT NULL DEFAULT 1,
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE INDEX IF NOT EXISTS idx_res_access_devices_unit ON res_access_devices(unit_id);
                    CREATE INDEX IF NOT EXISTS idx_res_access_devices_provider ON res_access_devices(provider_key);
                ");
            } else {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_access_devices (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        property_id BIGINT UNSIGNED NOT NULL,
                        unit_id BIGINT UNSIGNED NOT NULL,
                        provider_key VARCHAR(80) NOT NULL DEFAULT 'manual',
                        device_label VARCHAR(190) NOT NULL,
                        external_device_id VARCHAR(190) NULL,
                        is_active TINYINT(1) NOT NULL DEFAULT 1,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        INDEX idx_res_access_devices_unit (unit_id),
                        INDEX idx_res_access_devices_provider (provider_key)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        }

        if (!hos_table_exists($pdo, 'res_access_credentials')) {
            if ($driver === 'sqlite') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_access_credentials (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        reservation_id INTEGER NULL,
                        unit_id INTEGER NOT NULL,
                        access_device_id INTEGER NULL,
                        access_type TEXT NOT NULL DEFAULT 'manual_pin',
                        provider_key TEXT NOT NULL DEFAULT 'manual',
                        credential_label TEXT NULL,
                        code_value TEXT NULL,
                        external_credential_id TEXT NULL,
                        valid_from TEXT NULL,
                        valid_until TEXT NULL,
                        status TEXT NOT NULL DEFAULT 'pending',
                        payload_json TEXT NULL,
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE INDEX IF NOT EXISTS idx_res_access_credentials_reservation ON res_access_credentials(reservation_id);
                    CREATE INDEX IF NOT EXISTS idx_res_access_credentials_unit ON res_access_credentials(unit_id);
                    CREATE INDEX IF NOT EXISTS idx_res_access_credentials_status ON res_access_credentials(status);
                ");
            } else {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_access_credentials (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        reservation_id BIGINT UNSIGNED NULL,
                        unit_id BIGINT UNSIGNED NOT NULL,
                        access_device_id BIGINT UNSIGNED NULL,
                        access_type ENUM('manual_pin','smart_lock_pin','digital_key','physical_key') NOT NULL DEFAULT 'manual_pin',
                        provider_key VARCHAR(80) NOT NULL DEFAULT 'manual',
                        credential_label VARCHAR(190) NULL,
                        code_value VARCHAR(190) NULL,
                        external_credential_id VARCHAR(190) NULL,
                        valid_from DATETIME NULL,
                        valid_until DATETIME NULL,
                        status ENUM('pending','generated','sent','active','expired','revoked','failed') NOT NULL DEFAULT 'pending',
                        payload_json JSON NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        INDEX idx_res_access_credentials_reservation (reservation_id),
                        INDEX idx_res_access_credentials_unit (unit_id),
                        INDEX idx_res_access_credentials_status (status)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        }

        if (hos_table_exists($pdo, 'res_access_devices')) {
            try {
                $pdo->exec("ALTER TABLE res_access_devices ADD COLUMN device_role " . ($driver === 'sqlite' ? "TEXT NOT NULL DEFAULT 'unit'" : "VARCHAR(40) NOT NULL DEFAULT 'unit'"));
            } catch (Throwable $e) {
                // La columna ya existe en instalaciones actualizadas.
            }
        }

        if (!hos_table_exists($pdo, 'res_access_logs')) {
            if ($driver === 'sqlite') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_access_logs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        access_credential_id INTEGER NULL,
                        access_device_id INTEGER NULL,
                        reservation_id INTEGER NULL,
                        log_type TEXT NOT NULL,
                        provider_key TEXT NOT NULL DEFAULT 'manual',
                        message TEXT NULL,
                        payload_json TEXT NULL,
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE INDEX IF NOT EXISTS idx_res_access_logs_credential ON res_access_logs(access_credential_id);
                    CREATE INDEX IF NOT EXISTS idx_res_access_logs_device ON res_access_logs(access_device_id);
                    CREATE INDEX IF NOT EXISTS idx_res_access_logs_reservation ON res_access_logs(reservation_id);
                ");
            } else {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_access_logs (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        access_credential_id BIGINT UNSIGNED NULL,
                        access_device_id BIGINT UNSIGNED NULL,
                        reservation_id BIGINT UNSIGNED NULL,
                        log_type VARCHAR(80) NOT NULL,
                        provider_key VARCHAR(80) NOT NULL DEFAULT 'manual',
                        message TEXT NULL,
                        payload_json JSON NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        INDEX idx_res_access_logs_credential (access_credential_id),
                        INDEX idx_res_access_logs_device (access_device_id),
                        INDEX idx_res_access_logs_reservation (reservation_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        }
    } catch (Throwable $e) {
    }

    $done = true;
}

function hos_expire_access_credentials_for_reservation(PDO $pdo, int $reservationId): void
{
    if ($reservationId <= 0 || !hos_table_exists($pdo, 'res_access_credentials')) {
        return;
    }

    try {
        $stmt = $pdo->prepare("
            UPDATE res_access_credentials
            SET status = 'expired', updated_at = CURRENT_TIMESTAMP
            WHERE reservation_id = ?
              AND status IN ('pending', 'generated', 'sent', 'active')
        ");
        $stmt->execute([$reservationId]);
    } catch (Throwable $e) {
    }
}

function hos_fetch_access_bundle(PDO $pdo, int $reservationId): ?array
{
    if ($reservationId <= 0 || !hos_table_exists($pdo, 'res_access_bundles')) {
        return null;
    }
    try {
        $stmt = $pdo->prepare('SELECT * FROM res_access_bundles WHERE reservation_id = ? LIMIT 1');
        $stmt->execute([$reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_access_bundle_items(PDO $pdo, int $bundleId): array
{
    if ($bundleId <= 0 || !hos_table_exists($pdo, 'res_access_bundle_items')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare("SELECT i.*, d.device_label, d.external_device_id, d.provider_key, d.is_active AS device_is_active
            FROM res_access_bundle_items i
            INNER JOIN res_access_devices d ON d.id = i.access_device_id
            WHERE i.bundle_id = ? ORDER BY CASE i.device_role WHEN 'property_entry' THEN 1 WHEN 'property_intermediate' THEN 2 ELSE 3 END, i.id ASC");
        $stmt->execute([$bundleId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_access_bundle_targets(PDO $pdo, int $propertyId, int $unitId): array
{
    if ($propertyId <= 0 || $unitId <= 0) {
        return ['ok' => false, 'error' => 'Propiedad o habitación no válidas.', 'items' => []];
    }
    try {
        $stmt = $pdo->prepare("SELECT * FROM res_access_devices
            WHERE provider_key = 'ttlock' AND is_active = 1
              AND ((property_id = ? AND device_role IN ('property_entry', 'property_intermediate'))
                   OR (property_id = ? AND unit_id = ? AND device_role = 'unit'))
            ORDER BY CASE device_role WHEN 'property_entry' THEN 1 WHEN 'property_intermediate' THEN 2 ELSE 3 END, id ASC");
        $stmt->execute([$propertyId, $propertyId, $unitId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $hasUnitAccess = false;
        foreach ($rows as $row) {
            $role = trim((string) ($row['device_role'] ?? 'unit'));
            if ($role === 'unit') {
                $hasUnitAccess = true;
            }
        }
        if (!$hasUnitAccess) {
            return ['ok' => false, 'error' => 'Falta configurar al menos una cerradura TTLock final para la habitación.', 'items' => []];
        }
        return ['ok' => true, 'items' => $rows];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudo localizar el conjunto de cerraduras TTLock.', 'items' => []];
    }
}

function hos_reservation_access_window(PDO $pdo, array $reservation, ?DateTimeImmutable $earlyCheckinAt = null): array
{
    $propertyId = (int) ($reservation['property_id'] ?? 0);
    $property = hos_fetch_property($pdo, $propertyId);
    $timezoneName = trim((string) ($property['timezone'] ?? 'Europe/Madrid')) ?: 'Europe/Madrid';
    try {
        $timezone = new DateTimeZone($timezoneName);
    } catch (Throwable $e) {
        $timezone = new DateTimeZone('Europe/Madrid');
        $timezoneName = 'Europe/Madrid';
    }
    $checkin = trim((string) ($reservation['checkin_date'] ?? ''));
    $checkout = trim((string) ($reservation['checkout_date'] ?? ''));
    $arrival = hos_parse_time(trim((string) ($reservation['arrival_time_expected'] ?? '')) ?: '08:00');
    $departure = hos_parse_time(trim((string) ($reservation['departure_time_expected'] ?? '')) ?: '19:00');
    if ($arrival === null || $departure === null) {
        return ['ok' => false, 'error' => 'Las horas de entrada y salida deben tener formato HH:MM.'];
    }
    $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $checkin . ' ' . $arrival, $timezone);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $checkout . ' ' . $departure, $timezone);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$start || !$end || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $end <= $start) {
        return ['ok' => false, 'error' => 'La ventana de acceso no es válida.'];
    }
    if ($earlyCheckinAt instanceof DateTimeImmutable) {
        $candidate = $earlyCheckinAt->setTimezone($timezone);
        $candidate = $candidate->setTime((int) $candidate->format('H'), 0, 0);
        if ($candidate < $start) {
            $start = $candidate;
        }
    }
    return [
        'ok' => true,
        'timezone' => $timezoneName,
        'start' => $start,
        'end' => $end,
        'start_ms' => $start->getTimestamp() * 1000,
        'end_ms' => $end->getTimestamp() * 1000,
    ];
}

function hos_generate_access_code(PDO $pdo): string
{
    for ($attempt = 0; $attempt < 10; $attempt++) {
        $code = (string) random_int(100000, 999999);
        try {
            $stmt = $pdo->prepare("SELECT id FROM res_access_bundles WHERE code_hash = ? AND status IN ('pending','provisioning','active','partial_failed','revocation_pending') LIMIT 1");
            $stmt->execute([hos_access_code_hash($code)]);
            if (!$stmt->fetchColumn()) {
                return $code;
            }
        } catch (Throwable $e) {
            return $code;
        }
    }
    throw new RuntimeException('No se pudo generar un PIN disponible.');
}

function hos_notify_access_bundle(PDO $pdo, array $bundle, string $event): void
{
    $reservationId = (int) ($bundle['reservation_id'] ?? 0);
    $status = (string) ($bundle['status'] ?? '');
    $message = match ($event) {
        'active' => 'Acceso TTLock listo para todas las puertas de la reserva #' . $reservationId . '.',
        'revoked' => 'Acceso TTLock revocado para la reserva #' . $reservationId . '.',
        default => 'Hay una incidencia en los accesos TTLock de la reserva #' . $reservationId . '.',
    };
    if (function_exists('app_notify')) {
        app_notify(null, $status === 'active' || $status === 'revoked' ? 'success' : 'warning', $message, 'router.php?view=hospitality_ops_accesos', [
            'source' => 'hospitality_ops',
            'entity_type' => 'hospitality_access_bundle',
            'entity_id' => (int) ($bundle['id'] ?? 0),
            'idempotency_key' => 'hospitality:access_bundle:' . (int) ($bundle['id'] ?? 0) . ':' . $event,
        ]);
    }
    if (function_exists('app_webhook')) {
        app_webhook()->fire('hospitality.access.' . $event, [
            'bundle_id' => (int) ($bundle['id'] ?? 0),
            'reservation_id' => $reservationId,
            'status' => $status,
        ]);
    }
}

function hos_access_bundle_item_insert_sql(string $driver): string
{
    if (strtolower(trim($driver)) === 'sqlite') {
        return "INSERT OR IGNORE INTO res_access_bundle_items (bundle_id, access_device_id, device_role, status) VALUES (?, ?, ?, 'pending')";
    }

    return "INSERT IGNORE INTO res_access_bundle_items (bundle_id, access_device_id, device_role, status) VALUES (?, ?, ?, 'pending')";
}

function hos_provision_access_bundle(PDO $pdo, int $reservationId, ?DateTimeImmutable $earlyCheckinAt = null): array
{
    if ($reservationId <= 0 || !hos_table_exists($pdo, 'res_access_bundles')) {
        return ['ok' => false, 'status' => 'failed', 'error' => 'El esquema de paquetes de acceso todavía no está disponible.'];
    }
    $reservation = hos_fetch_reservation($pdo, $reservationId);
    if (!$reservation) {
        return ['ok' => false, 'status' => 'failed', 'error' => 'La reserva no existe.'];
    }
    if (!in_array((string) ($reservation['status'] ?? ''), ['confirmed', 'in_progress', 'checked_in'], true)) {
        return ['ok' => false, 'status' => 'failed', 'error' => 'Solo se puede provisionar acceso para una reserva confirmada.'];
    }
    $window = hos_reservation_access_window($pdo, $reservation, $earlyCheckinAt);
    if (($window['ok'] ?? false) !== true) {
        return $window + ['status' => 'failed'];
    }
    $targets = hos_fetch_access_bundle_targets($pdo, (int) $reservation['property_id'], (int) $reservation['unit_id']);
    if (($targets['ok'] ?? false) !== true) {
        return $targets + ['status' => 'failed'];
    }

    $bundle = hos_fetch_access_bundle($pdo, $reservationId);
    $code = '';
    if ($bundle) {
        $existingCredentials = hos_fetch_access_credentials($pdo, ['reservation_id' => $reservationId, 'provider_key' => 'ttlock']);
        foreach ($existingCredentials as $credential) {
            $candidate = trim((string) ($credential['code_value'] ?? ''));
            if ($candidate !== '') {
                $code = $candidate;
                break;
            }
        }
    }
    if ($code === '') {
        $code = hos_generate_access_code($pdo);
    }
    $label = 'RES-' . $reservationId . '-HAB-' . (string) ($reservation['unit_code'] ?? $reservation['unit_id']);

    try {
        if (!$bundle) {
            $stmt = $pdo->prepare("INSERT INTO res_access_bundles (reservation_id, property_id, unit_id, provider_key, credential_label, code_hash, code_last4, valid_from, valid_until, status)
                VALUES (?, ?, ?, 'ttlock', ?, ?, ?, ?, ?, 'provisioning')");
            $stmt->execute([$reservationId, (int) $reservation['property_id'], (int) $reservation['unit_id'], $label, hos_access_code_hash($code), hos_access_code_last4($code), $window['start']->format('Y-m-d H:i:s'), $window['end']->format('Y-m-d H:i:s')]);
            $bundle = hos_fetch_access_bundle($pdo, $reservationId);
        } else {
            $stmt = $pdo->prepare("UPDATE res_access_bundles SET credential_label = ?, code_hash = ?, code_last4 = ?, valid_from = ?, valid_until = ?, status = 'provisioning', last_error = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$label, hos_access_code_hash($code), hos_access_code_last4($code), $window['start']->format('Y-m-d H:i:s'), $window['end']->format('Y-m-d H:i:s'), (int) $bundle['id']]);
            $bundle = hos_fetch_access_bundle($pdo, $reservationId);
        }
        if (!$bundle) {
            throw new RuntimeException('No se pudo crear el paquete de acceso.');
        }
        $insertBundleItemSql = hos_access_bundle_item_insert_sql((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        foreach (($targets['items'] ?? []) as $device) {
            $stmt = $pdo->prepare($insertBundleItemSql);
            $stmt->execute([(int) $bundle['id'], (int) $device['id'], (string) $device['device_role']]);
        }
        $items = hos_fetch_access_bundle_items($pdo, (int) $bundle['id']);
        $failures = [];
        $activeCount = 0;
        foreach ($items as $item) {
            if ((string) ($item['status'] ?? '') === 'active' && trim((string) ($item['external_credential_id'] ?? '')) !== '') {
                $activeCount++;
                continue;
            }
            $deviceId = (int) ($item['access_device_id'] ?? 0);
            $deviceExternalId = (int) ($item['external_device_id'] ?? 0);
            if ($deviceExternalId <= 0) {
                $failures[] = (string) ($item['device_label'] ?? 'Lock') . ': falta lockId remoto.';
                continue;
            }
            $credentialId = (int) ($item['access_credential_id'] ?? 0);
            if ($credentialId <= 0) {
                $stmt = $pdo->prepare("INSERT INTO res_access_credentials (reservation_id, unit_id, access_device_id, access_type, provider_key, credential_label, code_value, valid_from, valid_until, status, payload_json)
                    VALUES (?, ?, ?, 'smart_lock_pin', 'ttlock', ?, ?, ?, ?, 'pending', ?)");
                $stmt->execute([$reservationId, (int) $reservation['unit_id'], $deviceId, $label, $code, $window['start']->format('Y-m-d H:i:s'), $window['end']->format('Y-m-d H:i:s'), json_encode(['origin' => 'access_bundle', 'bundle_id' => (int) $bundle['id'], 'device_role' => $item['device_role']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                $credentialId = (int) $pdo->lastInsertId();
                $pdo->prepare('UPDATE res_access_bundle_items SET access_credential_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$credentialId, (int) $item['id']]);
            }
            // TTLock puede haber aceptado el alta aunque la respuesta se perdiera.
            // Reconciliar por PIN/etiqueta antes de repetir evita duplicados remotos.
            $remoteExisting = hos_ttlock_list_keyboard_passwords($pdo, $deviceExternalId, 1, 100);
            if (($remoteExisting['ok'] ?? false) === true) {
                $remoteList = is_array($remoteExisting['data']['list'] ?? null) ? $remoteExisting['data']['list'] : [];
                $match = hos_find_best_ttlock_remote_match([
                    'code_value' => $code,
                    'credential_label' => $label,
                    'valid_from' => $window['start']->format('Y-m-d H:i:s'),
                    'valid_until' => $window['end']->format('Y-m-d H:i:s'),
                ], $remoteList);
                if (is_array($match) && trim((string) ($match['keyboardPwdId'] ?? '')) !== '') {
                    $externalId = trim((string) $match['keyboardPwdId']);
                    $pdo->prepare("UPDATE res_access_bundle_items SET status = 'active', external_credential_id = ?, error_message = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$externalId, (int) $item['id']]);
                    $pdo->prepare("UPDATE res_access_credentials SET external_credential_id = ?, status = 'active', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$externalId, $credentialId]);
                    $activeCount++;
                    continue;
                }
            }
            $remote = hos_ttlock_add_passcode($pdo, $deviceExternalId, $code, $label, (int) $window['start_ms'], (int) $window['end_ms']);
            if (($remote['ok'] ?? false) !== true || trim((string) ($remote['data']['keyboardPwdId'] ?? '')) === '') {
                $error = (string) ($remote['error'] ?? 'TTLock no devolvió identificador de credencial.');
                $failures[] = (string) ($item['device_label'] ?? 'Lock') . ': ' . $error;
                $pdo->prepare("UPDATE res_access_bundle_items SET status = 'failed', error_message = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$error, (int) $item['id']]);
                $pdo->prepare("UPDATE res_access_credentials SET status = 'failed', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$credentialId]);
                continue;
            }
            $externalId = (string) $remote['data']['keyboardPwdId'];
            $pdo->prepare("UPDATE res_access_bundle_items SET status = 'active', external_credential_id = ?, error_message = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$externalId, (int) $item['id']]);
            $pdo->prepare("UPDATE res_access_credentials SET external_credential_id = ?, status = 'active', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$externalId, $credentialId]);
            $activeCount++;
        }
        $bundle = hos_fetch_access_bundle($pdo, $reservationId) ?: $bundle;
        if ($failures !== []) {
            $status = $activeCount > 0 ? 'partial_failed' : 'failed';
            $error = implode(' ', $failures);
            $pdo->prepare('UPDATE res_access_bundles SET status = ?, last_error = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$status, $error, (int) $bundle['id']]);
            $bundle['status'] = $status;
            $bundle['last_error'] = $error;
            hos_notify_access_bundle($pdo, $bundle, 'failed');
            return ['ok' => false, 'status' => $status, 'error' => $error, 'bundle' => $bundle];
        }
        $pdo->prepare("UPDATE res_access_bundles SET status = 'active', activated_at = COALESCE(activated_at, CURRENT_TIMESTAMP), last_error = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int) $bundle['id']]);
        $bundle['status'] = 'active';
        hos_notify_access_bundle($pdo, $bundle, 'active');
        return ['ok' => true, 'status' => 'active', 'bundle' => $bundle, 'code' => $code];
    } catch (Throwable $e) {
        if ($bundle) {
            $pdo->prepare("UPDATE res_access_bundles SET status = 'failed', last_error = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([mb_substr($e->getMessage(), 0, 500), (int) $bundle['id']]);
        }
        return ['ok' => false, 'status' => 'failed', 'error' => 'No se pudo provisionar el paquete de accesos TTLock.'];
    }
}

function hos_revoke_access_bundle(PDO $pdo, int $reservationId): array
{
    $bundle = hos_fetch_access_bundle($pdo, $reservationId);
    if (!$bundle) {
        hos_expire_access_credentials_for_reservation($pdo, $reservationId);
        return ['ok' => true, 'status' => 'revoked', 'message' => 'No había paquete TTLock que revocar.'];
    }
    $failures = [];
    foreach (hos_fetch_access_bundle_items($pdo, (int) $bundle['id']) as $item) {
        $externalId = trim((string) ($item['external_credential_id'] ?? ''));
        $lockId = (int) ($item['external_device_id'] ?? 0);
        if ($externalId === '' || $lockId <= 0) {
            continue;
        }
        $remote = hos_ttlock_delete_passcode($pdo, $lockId, (int) $externalId);
        if (($remote['ok'] ?? false) !== true) {
            $error = (string) ($remote['error'] ?? 'TTLock no aceptó la revocación.');
            $failures[] = (string) ($item['device_label'] ?? 'Lock') . ': ' . $error;
            $pdo->prepare("UPDATE res_access_bundle_items SET status = 'revocation_pending', error_message = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$error, (int) $item['id']]);
            continue;
        }
        $pdo->prepare("UPDATE res_access_bundle_items SET status = 'revoked', error_message = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int) $item['id']]);
        if ((int) ($item['access_credential_id'] ?? 0) > 0) {
            $pdo->prepare("UPDATE res_access_credentials SET status = 'revoked', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int) $item['access_credential_id']]);
        }
    }
    hos_expire_access_credentials_for_reservation($pdo, $reservationId);
    $status = $failures === [] ? 'revoked' : 'revocation_pending';
    $error = $failures !== [] ? implode(' ', $failures) : null;
    $pdo->prepare("UPDATE res_access_bundles SET status = ?, last_error = ?, revoked_at = CASE WHEN ? = 'revoked' THEN CURRENT_TIMESTAMP ELSE revoked_at END, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$status, $error, $status, (int) $bundle['id']]);
    $bundle['status'] = $status;
    $bundle['last_error'] = $error;
    hos_notify_access_bundle($pdo, $bundle, $status === 'revoked' ? 'revoked' : 'failed');
    return ['ok' => $status === 'revoked', 'status' => $status, 'error' => $error ?: ''];
}

function hos_ensure_journey_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        if (!hos_table_exists($pdo, 'res_unit_access_guides')) {
            if ($driver === 'sqlite') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_unit_access_guides (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        property_id INTEGER NOT NULL,
                        unit_id INTEGER NOT NULL,
                        access_mode TEXT NOT NULL DEFAULT 'manual',
                        provider_key TEXT NOT NULL DEFAULT 'manual',
                        guide_title TEXT NULL,
                        manual_code TEXT NULL,
                        lockbox_location TEXT NULL,
                        lockbox_code TEXT NULL,
                        wifi_name TEXT NULL,
                        wifi_password TEXT NULL,
                        arrival_guide_url TEXT NULL,
                        video_url TEXT NULL,
                        photos_json TEXT NULL,
                        access_instructions_html TEXT NULL,
                        fallback_instructions_html TEXT NULL,
                        is_active INTEGER NOT NULL DEFAULT 1,
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE(unit_id)
                    );
                    CREATE INDEX IF NOT EXISTS idx_res_unit_access_guides_property ON res_unit_access_guides(property_id);
                ");
            } else {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_unit_access_guides (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        property_id BIGINT UNSIGNED NOT NULL,
                        unit_id BIGINT UNSIGNED NOT NULL,
                        access_mode ENUM('manual','api','hybrid') NOT NULL DEFAULT 'manual',
                        provider_key VARCHAR(80) NOT NULL DEFAULT 'manual',
                        guide_title VARCHAR(190) NULL,
                        manual_code VARCHAR(190) NULL,
                        lockbox_location VARCHAR(255) NULL,
                        lockbox_code VARCHAR(190) NULL,
                        wifi_name VARCHAR(190) NULL,
                        wifi_password VARCHAR(190) NULL,
                        arrival_guide_url VARCHAR(255) NULL,
                        video_url VARCHAR(255) NULL,
                        photos_json JSON NULL,
                        access_instructions_html LONGTEXT NULL,
                        fallback_instructions_html LONGTEXT NULL,
                        is_active TINYINT(1) NOT NULL DEFAULT 1,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        UNIQUE KEY uq_res_unit_access_guides_unit (unit_id),
                        INDEX idx_res_unit_access_guides_property (property_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        }

        if (!hos_table_exists($pdo, 'res_message_templates')) {
            if ($driver === 'sqlite') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_message_templates (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        property_id INTEGER NULL,
                        event_key TEXT NOT NULL,
                        channel TEXT NOT NULL DEFAULT 'email',
                        template_name TEXT NOT NULL,
                        subject_template TEXT NOT NULL,
                        html_template TEXT NOT NULL,
                        text_template TEXT NULL,
                        is_active INTEGER NOT NULL DEFAULT 1,
                        created_by INTEGER NULL,
                        updated_by INTEGER NULL,
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE INDEX IF NOT EXISTS idx_res_message_templates_property ON res_message_templates(property_id);
                    CREATE INDEX IF NOT EXISTS idx_res_message_templates_event ON res_message_templates(event_key);
                ");
            } else {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_message_templates (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        property_id BIGINT UNSIGNED NULL,
                        event_key VARCHAR(80) NOT NULL,
                        channel ENUM('email') NOT NULL DEFAULT 'email',
                        template_name VARCHAR(190) NOT NULL,
                        subject_template VARCHAR(255) NOT NULL,
                        html_template LONGTEXT NOT NULL,
                        text_template LONGTEXT NULL,
                        is_active TINYINT(1) NOT NULL DEFAULT 1,
                        created_by INT NULL,
                        updated_by INT NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        INDEX idx_res_message_templates_property (property_id),
                        INDEX idx_res_message_templates_event (event_key)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        }

        if (!hos_table_exists($pdo, 'res_message_deliveries')) {
            if ($driver === 'sqlite') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_message_deliveries (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        reservation_id INTEGER NOT NULL,
                        template_id INTEGER NULL,
                        property_id INTEGER NOT NULL,
                        unit_id INTEGER NOT NULL,
                        access_credential_id INTEGER NULL,
                        channel TEXT NOT NULL DEFAULT 'email',
                        event_key TEXT NOT NULL,
                        recipient_name TEXT NULL,
                        recipient_contact TEXT NOT NULL,
                        subject_rendered TEXT NOT NULL,
                        body_rendered TEXT NOT NULL,
                        access_code_hash TEXT NULL,
                        access_code_last4 TEXT NULL,
                        status TEXT NOT NULL DEFAULT 'pending',
                        provider_response TEXT NULL,
                        sent_at TEXT NULL,
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE INDEX IF NOT EXISTS idx_res_message_deliveries_reservation ON res_message_deliveries(reservation_id);
                    CREATE INDEX IF NOT EXISTS idx_res_message_deliveries_template ON res_message_deliveries(template_id);
                    CREATE INDEX IF NOT EXISTS idx_res_message_deliveries_status ON res_message_deliveries(status);
                    CREATE INDEX IF NOT EXISTS idx_res_message_deliveries_credential ON res_message_deliveries(access_credential_id);
                ");
            } else {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_message_deliveries (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        reservation_id BIGINT UNSIGNED NOT NULL,
                        template_id BIGINT UNSIGNED NULL,
                        property_id BIGINT UNSIGNED NOT NULL,
                        unit_id BIGINT UNSIGNED NOT NULL,
                        access_credential_id BIGINT UNSIGNED NULL,
                        channel ENUM('email') NOT NULL DEFAULT 'email',
                        event_key VARCHAR(80) NOT NULL,
                        recipient_name VARCHAR(190) NULL,
                        recipient_contact VARCHAR(190) NOT NULL,
                        subject_rendered VARCHAR(255) NOT NULL,
                        body_rendered LONGTEXT NOT NULL,
                        access_code_hash VARCHAR(64) NULL,
                        access_code_last4 VARCHAR(4) NULL,
                        status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
                        provider_response TEXT NULL,
                        sent_at DATETIME NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        INDEX idx_res_message_deliveries_reservation (reservation_id),
                        INDEX idx_res_message_deliveries_template (template_id),
                        INDEX idx_res_message_deliveries_status (status),
                        INDEX idx_res_message_deliveries_credential (access_credential_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        }
        if (!hos_column_exists($pdo, 'res_message_deliveries', 'access_credential_id')) {
            if ($driver === 'sqlite') {
                $pdo->exec("ALTER TABLE res_message_deliveries ADD COLUMN access_credential_id INTEGER NULL");
            } else {
                $pdo->exec("ALTER TABLE res_message_deliveries ADD COLUMN access_credential_id BIGINT UNSIGNED NULL");
            }
        }
        if (!hos_column_exists($pdo, 'res_message_deliveries', 'access_code_hash')) {
            if ($driver === 'sqlite') {
                $pdo->exec("ALTER TABLE res_message_deliveries ADD COLUMN access_code_hash TEXT NULL");
            } else {
                $pdo->exec("ALTER TABLE res_message_deliveries ADD COLUMN access_code_hash VARCHAR(64) NULL");
            }
        }
        if (!hos_column_exists($pdo, 'res_message_deliveries', 'access_code_last4')) {
            if ($driver === 'sqlite') {
                $pdo->exec("ALTER TABLE res_message_deliveries ADD COLUMN access_code_last4 TEXT NULL");
            } else {
                $pdo->exec("ALTER TABLE res_message_deliveries ADD COLUMN access_code_last4 VARCHAR(4) NULL");
            }
        }
    } catch (Throwable $e) {
    }

    $done = true;
}

function hos_ensure_reservation_crm_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if (!hos_column_exists($pdo, 'res_reservations', 'prospect_id')) {
            if ($driver === 'sqlite') {
                $pdo->exec("ALTER TABLE res_reservations ADD COLUMN prospect_id INTEGER NULL");
            } else {
                $pdo->exec("ALTER TABLE res_reservations ADD COLUMN prospect_id BIGINT UNSIGNED NULL AFTER client_id");
            }
        }
        if (!hos_column_exists($pdo, 'res_reservations', 'actual_checkin_at')) {
            $pdo->exec($driver === 'sqlite'
                ? "ALTER TABLE res_reservations ADD COLUMN actual_checkin_at TEXT NULL"
                : "ALTER TABLE res_reservations ADD COLUMN actual_checkin_at DATETIME NULL AFTER departure_time_expected");
        }
    } catch (Throwable $e) {
    }

    $done = true;
}

function hos_ensure_reservation_guests_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    try {
        if (!hos_table_exists($pdo, 'res_reservation_guests')) {
            if ($driver === 'sqlite') {
                $pdo->exec("\n                    CREATE TABLE IF NOT EXISTS res_reservation_guests (\n                        id INTEGER PRIMARY KEY AUTOINCREMENT,\n                        reservation_id INTEGER NOT NULL,\n                        client_id INTEGER NOT NULL,\n                        is_primary INTEGER NOT NULL DEFAULT 0,\n                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,\n                        UNIQUE(reservation_id, client_id),\n                        FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE\n                    );\n                    CREATE INDEX IF NOT EXISTS idx_res_reservation_guests_reservation ON res_reservation_guests(reservation_id, is_primary);\n                    CREATE INDEX IF NOT EXISTS idx_res_reservation_guests_client ON res_reservation_guests(client_id);\n                ");
            } else {
                $pdo->exec("\n                    CREATE TABLE IF NOT EXISTS res_reservation_guests (\n                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n                        reservation_id BIGINT UNSIGNED NOT NULL,\n                        client_id BIGINT UNSIGNED NOT NULL,\n                        is_primary TINYINT(1) NOT NULL DEFAULT 0,\n                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,\n                        PRIMARY KEY (id),\n                        UNIQUE KEY uq_res_reservation_guests_reservation_client (reservation_id, client_id),\n                        INDEX idx_res_reservation_guests_reservation (reservation_id, is_primary),\n                        INDEX idx_res_reservation_guests_client (client_id),\n                        CONSTRAINT fk_res_reservation_guests_reservation FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE\n                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n                ");
            }
        }
    } catch (Throwable $e) {
    }

    $done = true;
}

function hos_ensure_payment_links_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    try {
        if (!hos_table_exists($pdo, 'res_payment_links')) {
            if ($driver === 'sqlite') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_payment_links (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        reservation_id INTEGER NOT NULL,
                        source_type TEXT NOT NULL DEFAULT 'manual_url',
                        provider_key TEXT NOT NULL DEFAULT 'manual',
                        link_label TEXT NOT NULL,
                        payment_url TEXT NULL,
                        amount REAL NOT NULL DEFAULT 0,
                        currency TEXT NOT NULL DEFAULT 'EUR',
                        status TEXT NOT NULL DEFAULT 'draft',
                        core_order_id INTEGER NULL,
                        external_reference TEXT NULL,
                        expires_at TEXT NULL,
                        notes TEXT NULL,
                        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE
                    );
                    CREATE INDEX IF NOT EXISTS idx_res_payment_links_reservation ON res_payment_links(reservation_id);
                    CREATE INDEX IF NOT EXISTS idx_res_payment_links_status ON res_payment_links(status);
                    CREATE INDEX IF NOT EXISTS idx_res_payment_links_core_order ON res_payment_links(core_order_id);
                ");
            } else {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS res_payment_links (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        reservation_id BIGINT UNSIGNED NOT NULL,
                        source_type ENUM('manual_url','core_checkout') NOT NULL DEFAULT 'manual_url',
                        provider_key VARCHAR(80) NOT NULL DEFAULT 'manual',
                        link_label VARCHAR(190) NOT NULL,
                        payment_url VARCHAR(500) NULL,
                        amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        currency VARCHAR(8) NOT NULL DEFAULT 'EUR',
                        status ENUM('draft','sent','paid','expired','cancelled') NOT NULL DEFAULT 'draft',
                        core_order_id BIGINT UNSIGNED NULL,
                        external_reference VARCHAR(190) NULL,
                        expires_at DATETIME NULL,
                        notes TEXT NULL,
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        INDEX idx_res_payment_links_reservation (reservation_id),
                        INDEX idx_res_payment_links_status (status),
                        INDEX idx_res_payment_links_core_order (core_order_id),
                        CONSTRAINT fk_res_payment_links_reservation FOREIGN KEY (reservation_id) REFERENCES res_reservations(id) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        }
    } catch (Throwable $e) {
    }

    $done = true;
}

function hos_column_exists(PDO $pdo, string $table, string $column): bool
{
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $stmt = $pdo->query("PRAGMA table_info(" . $table . ")");
            $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            foreach ($rows as $row) {
                if (strcasecmp((string) ($row['name'] ?? ''), $column) === 0) {
                    return true;
                }
            }
            return false;
        }

        $stmt = $pdo->prepare("SHOW COLUMNS FROM {$table} LIKE ?");
        $stmt->execute([$column]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function hos_log_access_event(PDO $pdo, array $payload): void
{
    if (!hos_table_exists($pdo, 'res_access_logs')) {
        return;
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO res_access_logs (
                access_credential_id, access_device_id, reservation_id, log_type, provider_key, message, payload_json
            ) VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            (int) ($payload['access_credential_id'] ?? 0) ?: null,
            (int) ($payload['access_device_id'] ?? 0) ?: null,
            (int) ($payload['reservation_id'] ?? 0) ?: null,
            (string) ($payload['log_type'] ?? 'info'),
            (string) ($payload['provider_key'] ?? 'manual'),
            (string) ($payload['message'] ?? ''),
            isset($payload['payload_json']) ? json_encode($payload['payload_json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ]);
    } catch (Throwable $e) {
    }
}

function hos_fetch_access_devices(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);

    $propertyId = (int) ($filters['property_id'] ?? 0);
    $unitId = (int) ($filters['unit_id'] ?? 0);
    $providerKey = trim((string) ($filters['provider_key'] ?? ''));
    $sql = "
        SELECT d.*, p.name AS property_name, u.name AS unit_name, u.unit_code
        FROM res_access_devices d
        INNER JOIN res_properties p ON p.id = d.property_id
        INNER JOIN res_units u ON u.id = d.unit_id
        WHERE 1=1
    ";
    $params = [];
    if ($propertyId > 0) {
        $sql .= " AND d.property_id = ?";
        $params[] = $propertyId;
    }
    if ($unitId > 0) {
        $sql .= " AND d.unit_id = ?";
        $params[] = $unitId;
    }
    if ($providerKey !== '') {
        $sql .= " AND d.provider_key = ?";
        $params[] = $providerKey;
    }
    $sql .= " ORDER BY p.name ASC, u.unit_code ASC, d.device_label ASC, d.id DESC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_access_device(PDO $pdo, int $deviceId): ?array
{
    if ($deviceId <= 0) {
        return null;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT d.*, p.name AS property_name, u.name AS unit_name, u.unit_code
            FROM res_access_devices d
            INNER JOIN res_properties p ON p.id = d.property_id
            INNER JOIN res_units u ON u.id = d.unit_id
            WHERE d.id = ?
            LIMIT 1
        ");
        $stmt->execute([$deviceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_access_device_by_provider_external(PDO $pdo, string $providerKey, string $externalDeviceId): ?array
{
    $providerKey = trim($providerKey);
    $externalDeviceId = trim($externalDeviceId);
    if ($providerKey === '' || $externalDeviceId === '') {
        return null;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT d.*, p.name AS property_name, u.name AS unit_name, u.unit_code
            FROM res_access_devices d
            INNER JOIN res_properties p ON p.id = d.property_id
            INNER JOIN res_units u ON u.id = d.unit_id
            WHERE d.provider_key = ? AND d.external_device_id = ?
            LIMIT 1
        ");
        $stmt->execute([$providerKey, $externalDeviceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_access_credentials(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);

    $propertyId = (int) ($filters['property_id'] ?? 0);
    $unitId = (int) ($filters['unit_id'] ?? 0);
    $accessDeviceId = (int) ($filters['access_device_id'] ?? 0);
    $providerKey = trim((string) ($filters['provider_key'] ?? ''));
    $status = trim((string) ($filters['status'] ?? ''));
    $sql = "
        SELECT c.*, u.unit_code, u.name AS unit_name, p.name AS property_name,
               d.device_label, r.guest_name, r.checkin_date, r.checkout_date
        FROM res_access_credentials c
        INNER JOIN res_units u ON u.id = c.unit_id
        INNER JOIN res_properties p ON p.id = u.property_id
        LEFT JOIN res_access_devices d ON d.id = c.access_device_id
        LEFT JOIN res_reservations r ON r.id = c.reservation_id
        WHERE 1=1
    ";
    $params = [];
    if ($propertyId > 0) {
        $sql .= " AND u.property_id = ?";
        $params[] = $propertyId;
    }
    if ($unitId > 0) {
        $sql .= " AND c.unit_id = ?";
        $params[] = $unitId;
    }
    if ($accessDeviceId > 0) {
        $sql .= " AND c.access_device_id = ?";
        $params[] = $accessDeviceId;
    }
    if ($providerKey !== '') {
        $sql .= " AND c.provider_key = ?";
        $params[] = $providerKey;
    }
    if ($status !== '') {
        $sql .= " AND c.status = ?";
        $params[] = $status;
    }
    $sql .= " ORDER BY COALESCE(c.valid_from, c.created_at) DESC, c.id DESC";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_access_bundles(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);

    if (!hos_table_exists($pdo, 'res_access_bundles')) {
        return [];
    }
    $propertyId = (int) ($filters['property_id'] ?? 0);
    $unitId = (int) ($filters['unit_id'] ?? 0);
    $reservationId = (int) ($filters['reservation_id'] ?? 0);
    $status = trim((string) ($filters['status'] ?? ''));
    $limit = max(1, min(200, (int) ($filters['limit'] ?? 100)));
    $sql = "
        SELECT b.*, p.name AS property_name, u.name AS unit_name, u.unit_code,
               r.guest_name, r.checkin_date, r.checkout_date, r.status AS reservation_status,
               r.stay_status
        FROM res_access_bundles b
        INNER JOIN res_properties p ON p.id = b.property_id
        INNER JOIN res_units u ON u.id = b.unit_id
        INNER JOIN res_reservations r ON r.id = b.reservation_id
        WHERE 1=1
    ";
    $params = [];
    if ($propertyId > 0) {
        $sql .= ' AND b.property_id = ?';
        $params[] = $propertyId;
    }
    if ($unitId > 0) {
        $sql .= ' AND b.unit_id = ?';
        $params[] = $unitId;
    }
    if ($reservationId > 0) {
        $sql .= ' AND b.reservation_id = ?';
        $params[] = $reservationId;
    }
    if ($status !== '') {
        $sql .= ' AND b.status = ?';
        $params[] = $status;
    }
    $sql .= ' ORDER BY b.updated_at DESC, b.id DESC LIMIT ' . $limit;

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_access_logs(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);

    $limit = max(1, min(100, (int) ($filters['limit'] ?? 20)));
    $accessDeviceId = (int) ($filters['access_device_id'] ?? 0);
    $providerKey = trim((string) ($filters['provider_key'] ?? ''));
    $sql = "
        SELECT l.*, d.device_label, r.guest_name, u.unit_code
        FROM res_access_logs l
        LEFT JOIN res_access_devices d ON d.id = l.access_device_id
        LEFT JOIN res_reservations r ON r.id = l.reservation_id
        LEFT JOIN res_access_credentials c ON c.id = l.access_credential_id
        LEFT JOIN res_units u ON u.id = COALESCE(c.unit_id, d.unit_id)
        WHERE 1=1
        ORDER BY l.id DESC
    ";

    if ($accessDeviceId > 0) {
        $sql = str_replace('ORDER BY l.id DESC', 'AND l.access_device_id = ? ORDER BY l.id DESC', $sql);
    }
    if ($providerKey !== '') {
        $sql = str_replace('ORDER BY l.id DESC', 'AND l.provider_key = ? ORDER BY l.id DESC', $sql);
    }

    try {
        $params = [];
        if ($accessDeviceId > 0) {
            $params[] = $accessDeviceId;
        }
        if ($providerKey !== '') {
            $params[] = $providerKey;
        }
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $sql .= " LIMIT " . $limit;
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
        } else {
            $sql .= " LIMIT " . $limit;
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
        }
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_access_live_statuses(): array
{
    return ['pending', 'generated', 'sent', 'active'];
}

function hos_ttlock_record_outcome(array $record): string
{
    $parts = [];
    foreach ($record as $value) {
        if (is_scalar($value)) {
            $parts[] = (string) $value;
        }
    }
    $haystack = strtolower(trim(implode(' ', $parts)));
    if ($haystack === '') {
        return 'other';
    }
    foreach (['fail', 'failed', 'error', 'denied', 'invalid', 'reject', 'wrong', 'timeout'] as $needle) {
        if (strpos($haystack, $needle) !== false) {
            return 'failed';
        }
    }
    foreach (['unlock', 'open', 'opened', 'success', 'passcode', 'keyboard', 'password'] as $needle) {
        if (strpos($haystack, $needle) !== false) {
            return 'success';
        }
    }
    return 'other';
}

function hos_extract_ttlock_record_metrics(array $records): array
{
    $metrics = ['total' => count($records), 'success' => 0, 'failed' => 0, 'other' => 0];
    foreach ($records as $record) {
        $bucket = hos_ttlock_record_outcome(is_array($record) ? $record : []);
        if (!isset($metrics[$bucket])) {
            $bucket = 'other';
        }
        $metrics[$bucket]++;
    }
    return $metrics;
}

function hos_build_ttlock_device_audit(PDO $pdo, array $device): array
{
    $deviceId = (int) ($device['id'] ?? 0);
    $lockId = (int) ($device['external_device_id'] ?? 0);
    $logs = hos_fetch_access_logs($pdo, [
        'access_device_id' => $deviceId,
        'provider_key' => 'ttlock',
        'limit' => 50,
    ]);
    $localCredentials = hos_fetch_access_credentials($pdo, [
        'access_device_id' => $deviceId,
        'provider_key' => 'ttlock',
    ]);
    $liveStatuses = hos_access_live_statuses();
    $localLive = array_values(array_filter($localCredentials, static function (array $row) use ($liveStatuses): bool {
        return in_array((string) ($row['status'] ?? ''), $liveStatuses, true);
    }));

    $summary = [
        'device' => $device,
        'ok' => true,
        'local_live' => count($localLive),
        'remote_live' => 0,
        'local_missing_remote' => 0,
        'remote_missing_local' => 0,
        'local_without_external' => 0,
        'status_mismatch' => 0,
        'recent_records_total' => 0,
        'recent_records_success' => 0,
        'recent_records_failed' => 0,
        'recent_fail_logs_7d' => 0,
        'last_sync_at' => null,
        'last_reconcile_at' => null,
    ];

    $sevenDaysAgo = strtotime('-7 days');
    foreach ($logs as $log) {
        $logType = (string) ($log['log_type'] ?? '');
        $createdAt = (string) ($log['created_at'] ?? '');
        $createdTs = $createdAt !== '' ? strtotime($createdAt) : false;
        if ($summary['last_sync_at'] === null && in_array($logType, ['ttlock_sync_records', 'ttlock_bulk_sync_ok'], true)) {
            $summary['last_sync_at'] = $createdAt;
            $payload = json_decode((string) ($log['payload_json'] ?? ''), true);
            $records = is_array($payload['records'] ?? null) ? $payload['records'] : [];
            $metrics = hos_extract_ttlock_record_metrics($records);
            $summary['recent_records_total'] = (int) ($payload['total'] ?? $metrics['total']);
            $summary['recent_records_success'] = $metrics['success'];
            $summary['recent_records_failed'] = $metrics['failed'];
        }
        if ($summary['last_reconcile_at'] === null && $logType === 'ttlock_reconcile_ok') {
            $summary['last_reconcile_at'] = $createdAt;
        }
        if ($createdTs !== false && $createdTs >= $sevenDaysAgo && strpos($logType, 'failed') !== false) {
            $summary['recent_fail_logs_7d']++;
        }
    }

    if ($lockId <= 0) {
        $summary['ok'] = false;
        $summary['error'] = 'Dispositivo sin lockId remoto.';
        $summary['local_without_external'] = count(array_filter($localLive, static function (array $row): bool {
            return trim((string) ($row['external_credential_id'] ?? '')) === '';
        }));
        return $summary;
    }

    $remote = hos_ttlock_list_keyboard_passwords($pdo, $lockId, 1, 100);
    if (($remote['ok'] ?? false) !== true) {
        $summary['ok'] = false;
        $summary['error'] = (string) ($remote['error'] ?? 'No se pudo leer el estado remoto.');
        $summary['local_without_external'] = count(array_filter($localLive, static function (array $row): bool {
            return trim((string) ($row['external_credential_id'] ?? '')) === '';
        }));
        return $summary;
    }

    $remoteList = is_array($remote['data']['list'] ?? null) ? $remote['data']['list'] : [];
    $remoteLiveById = [];
    foreach ($remoteList as $row) {
        $remoteId = trim((string) ($row['keyboardPwdId'] ?? ''));
        if ($remoteId === '') {
            continue;
        }
        $status = hos_ttlock_remote_status_to_local($row['status'] ?? 0);
        if (!in_array($status, $liveStatuses, true)) {
            continue;
        }
        $remoteLiveById[$remoteId] = $status;
    }
    $summary['remote_live'] = count($remoteLiveById);

    $localLiveByExternal = [];
    foreach ($localLive as $row) {
        $externalId = trim((string) ($row['external_credential_id'] ?? ''));
        if ($externalId === '') {
            $summary['local_without_external']++;
            continue;
        }
        $localLiveByExternal[$externalId] = (string) ($row['status'] ?? '');
        if (!isset($remoteLiveById[$externalId])) {
            $summary['local_missing_remote']++;
            continue;
        }
        if ($remoteLiveById[$externalId] !== (string) ($row['status'] ?? '')) {
            $summary['status_mismatch']++;
        }
    }

    foreach ($remoteLiveById as $remoteId => $remoteStatus) {
        if (!isset($localLiveByExternal[$remoteId])) {
            $summary['remote_missing_local']++;
        }
    }

    return $summary;
}

function hos_fetch_ttlock_audit_rows(PDO $pdo, array $filters = []): array
{
    $devices = hos_fetch_access_devices($pdo, [
        'property_id' => (int) ($filters['property_id'] ?? 0),
        'unit_id' => (int) ($filters['unit_id'] ?? 0),
        'provider_key' => 'ttlock',
    ]);
    $rows = [];
    foreach ($devices as $device) {
        $rows[] = hos_build_ttlock_device_audit($pdo, $device);
    }
    return $rows;
}

function hos_ttlock_audit_recommendations(array $auditRow): array
{
    $items = [];
    if (($auditRow['ok'] ?? false) !== true) {
        $items[] = 'revisar_conexion';
        return $items;
    }
    if ((int) ($auditRow['local_without_external'] ?? 0) > 0) {
        $items[] = 'credenciales_locales_sin_external_id';
    }
    if ((int) ($auditRow['local_missing_remote'] ?? 0) > 0) {
        $items[] = 'revisar_provision_o_revocacion_remota';
    }
    if ((int) ($auditRow['remote_missing_local'] ?? 0) > 0) {
        $items[] = 'reconciliar_remoto_hacia_local';
    }
    if ((int) ($auditRow['status_mismatch'] ?? 0) > 0) {
        $items[] = 'revisar_estados';
    }
    if ((int) ($auditRow['recent_fail_logs_7d'] ?? 0) > 0) {
        $items[] = 'inspeccionar_fallos_recientes';
    }
    if (!$items) {
        $items[] = 'sin_accion';
    }
    return $items;
}

function hos_ttlock_audit_recommendations_label(array $items): string
{
    $map = [
        'revisar_conexion' => 'Revisar conexión API',
        'credenciales_locales_sin_external_id' => 'Local sin external ID',
        'revisar_provision_o_revocacion_remota' => 'Verificar provisión remota',
        'reconciliar_remoto_hacia_local' => 'Conciliar remoto→local',
        'revisar_estados' => 'Revisar estados',
        'inspeccionar_fallos_recientes' => 'Inspeccionar fallos recientes',
        'sin_accion' => 'Sin acción',
    ];
    $labels = [];
    foreach ($items as $item) {
        if (isset($map[$item])) {
            $labels[] = $map[$item];
        }
    }
    return implode(' · ', $labels);
}

function hos_sync_ttlock_device_records(PDO $pdo, array $device, int $days = 7): array
{
    $deviceId = (int) ($device['id'] ?? 0);
    if ($deviceId <= 0) {
        return ['ok' => false, 'error' => 'Dispositivo no válido para sincronizar.'];
    }
    if ((string) ($device['provider_key'] ?? '') !== 'ttlock') {
        return ['ok' => false, 'error' => 'Solo los dispositivos TTLock se pueden sincronizar contra la API remota.'];
    }
    $lockId = (int) ($device['external_device_id'] ?? 0);
    if ($lockId <= 0) {
        return ['ok' => false, 'error' => 'El dispositivo TTLock necesita `external_device_id` con el lockId remoto.'];
    }

    $endMs = (int) round(microtime(true) * 1000);
    $startMs = $endMs - (max(1, $days) * 24 * 60 * 60 * 1000);
    $records = hos_ttlock_list_lock_records($pdo, $lockId, $startMs, $endMs, 1, 20);
    if (($records['ok'] ?? false) !== true) {
        hos_log_access_event($pdo, [
            'access_device_id' => $deviceId,
            'log_type' => 'ttlock_sync_failed',
            'provider_key' => 'ttlock',
            'message' => 'Fallo al sincronizar registros TTLock: ' . (string) ($records['error'] ?? 'sin detalle'),
            'payload_json' => $records,
        ]);
        return ['ok' => false, 'error' => 'No se pudieron sincronizar los registros TTLock.'];
    }

    $list = is_array($records['data']['list'] ?? null) ? $records['data']['list'] : [];
    hos_log_access_event($pdo, [
        'access_device_id' => $deviceId,
        'log_type' => 'ttlock_sync_records',
        'provider_key' => 'ttlock',
        'message' => 'Sincronización TTLock correcta. Registros recibidos: ' . count($list) . '.',
        'payload_json' => [
            'lock_id' => $lockId,
            'total' => (int) ($records['data']['total'] ?? count($list)),
            'records' => $list,
        ],
    ]);

    return [
        'ok' => true,
        'message' => 'Sincronización TTLock completada. Registros recibidos: ' . count($list) . '.',
        'records_count' => count($list),
        'total' => (int) ($records['data']['total'] ?? count($list)),
    ];
}

function hos_reconcile_ttlock_device_credentials(PDO $pdo, array $device): array
{
    $deviceId = (int) ($device['id'] ?? 0);
    if ($deviceId <= 0) {
        return ['ok' => false, 'error' => 'Dispositivo no válido para conciliación.'];
    }
    if ((string) ($device['provider_key'] ?? '') !== 'ttlock') {
        return ['ok' => false, 'error' => 'Solo los dispositivos TTLock admiten conciliación remota.'];
    }

    $lockId = (int) ($device['external_device_id'] ?? 0);
    if ($lockId <= 0) {
        return ['ok' => false, 'error' => 'El dispositivo TTLock necesita `external_device_id` con el lockId remoto.'];
    }

    $remote = hos_ttlock_list_keyboard_passwords($pdo, $lockId, 1, 100);
    if (($remote['ok'] ?? false) !== true) {
        hos_log_access_event($pdo, [
            'access_device_id' => $deviceId,
            'log_type' => 'ttlock_reconcile_failed',
            'provider_key' => 'ttlock',
            'message' => 'Fallo al conciliar credenciales TTLock: ' . (string) ($remote['error'] ?? 'sin detalle'),
            'payload_json' => $remote,
        ]);
        return ['ok' => false, 'error' => 'No se pudieron leer las credenciales remotas TTLock.'];
    }

    $list = is_array($remote['data']['list'] ?? null) ? $remote['data']['list'] : [];
    $created = 0;
    $updated = 0;

    foreach ($list as $row) {
        $externalId = trim((string) ($row['keyboardPwdId'] ?? ''));
        if ($externalId === '') {
            continue;
        }

        $label = trim((string) ($row['keyboardPwdName'] ?? ''));
        $codeValue = trim((string) ($row['keyboardPwd'] ?? ''));
        $validFrom = hos_mysql_datetime_from_ms($row['startDate'] ?? 0);
        $validUntil = hos_mysql_datetime_from_ms($row['endDate'] ?? 0);
        $status = hos_ttlock_remote_status_to_local($row['status'] ?? 0);
        $existing = hos_fetch_access_credential_by_external($pdo, 'ttlock', $externalId);

        if ($existing) {
            $stmt = $pdo->prepare("
                UPDATE res_access_credentials
                SET access_device_id = ?, unit_id = ?, credential_label = ?, code_value = ?, valid_from = ?, valid_until = ?, status = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $stmt->execute([
                (int) $device['id'],
                (int) $device['unit_id'],
                $label !== '' ? $label : null,
                $codeValue !== '' ? $codeValue : null,
                $validFrom,
                $validUntil,
                $status,
                (int) $existing['id'],
            ]);
            $updated++;
            continue;
        }

        $stmt = $pdo->prepare("
            INSERT INTO res_access_credentials (
                reservation_id, unit_id, access_device_id, access_type, provider_key,
                credential_label, code_value, external_credential_id, valid_from, valid_until, status, payload_json
            ) VALUES (NULL, ?, ?, 'smart_lock_pin', 'ttlock', ?, ?, ?, ?, ?, ?, ?)
        ");
        $payload = json_encode([
            'origin' => 'ttlock_reconcile',
            'lock_id' => $lockId,
            'remote_status' => $row['status'] ?? null,
            'keyboardPwdVersion' => $row['keyboardPwdVersion'] ?? null,
            'keyboardPwdType' => $row['keyboardPwdType'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt->execute([
            (int) $device['unit_id'],
            (int) $device['id'],
            $label !== '' ? $label : null,
            $codeValue !== '' ? $codeValue : null,
            $externalId,
            $validFrom,
            $validUntil,
            $status,
            $payload,
        ]);
        $created++;
    }

    hos_log_access_event($pdo, [
        'access_device_id' => $deviceId,
        'log_type' => 'ttlock_reconcile_ok',
        'provider_key' => 'ttlock',
        'message' => 'Conciliación TTLock completada. Nuevas: ' . $created . ' · Actualizadas: ' . $updated . '.',
        'payload_json' => [
            'lock_id' => $lockId,
            'total_remote' => count($list),
            'created' => $created,
            'updated' => $updated,
        ],
    ]);

    return [
        'ok' => true,
        'message' => 'Conciliación TTLock completada. Nuevas: ' . $created . ' · Actualizadas: ' . $updated . '.',
        'created' => $created,
        'updated' => $updated,
        'total_remote' => count($list),
    ];
}

function hos_find_best_ttlock_remote_match(array $credential, array $remoteList): ?array
{
    $codeValue = trim((string) ($credential['code_value'] ?? ''));
    $label = trim((string) ($credential['credential_label'] ?? ''));
    $validFrom = trim((string) ($credential['valid_from'] ?? ''));
    $validUntil = trim((string) ($credential['valid_until'] ?? ''));

    if ($codeValue !== '') {
        foreach ($remoteList as $row) {
            if (!in_array(hos_ttlock_remote_status_to_local($row['status'] ?? 0), ['active', 'pending', 'generated'], true)) {
                continue;
            }
            if (trim((string) ($row['keyboardPwd'] ?? '')) === $codeValue) {
                return $row;
            }
        }
    }

    $windowMatches = [];
    foreach ($remoteList as $row) {
        if (!in_array(hos_ttlock_remote_status_to_local($row['status'] ?? 0), ['active', 'pending', 'generated'], true)) {
            continue;
        }
        $remoteLabel = trim((string) ($row['keyboardPwdName'] ?? ''));
        $remoteValidFrom = hos_mysql_datetime_from_ms($row['startDate'] ?? 0) ?? '';
        $remoteValidUntil = hos_mysql_datetime_from_ms($row['endDate'] ?? 0) ?? '';
        if ($label !== '' && $remoteLabel === $label && $validFrom !== '' && $validUntil !== '' && $remoteValidFrom === $validFrom && $remoteValidUntil === $validUntil) {
            $windowMatches[] = $row;
        }
    }
    if (count($windowMatches) === 1) {
        return $windowMatches[0];
    }

    if ($label !== '') {
        $labelMatches = [];
        foreach ($remoteList as $row) {
            if (!in_array(hos_ttlock_remote_status_to_local($row['status'] ?? 0), ['active', 'pending', 'generated'], true)) {
                continue;
            }
            if (trim((string) ($row['keyboardPwdName'] ?? '')) === $label) {
                $labelMatches[] = $row;
            }
        }
        if (count($labelMatches) === 1) {
            return $labelMatches[0];
        }
    }

    return null;
}

function hos_apply_ttlock_remote_row_to_local_credential(PDO $pdo, array $credential, array $row, string $logType, string $message): array
{
    $credentialId = (int) ($credential['id'] ?? 0);
    $externalId = trim((string) ($row['keyboardPwdId'] ?? ''));
    if ($credentialId <= 0 || $externalId === '') {
        return ['ok' => false, 'error' => 'No se pudo aplicar la credencial remota.'];
    }

    $label = trim((string) ($row['keyboardPwdName'] ?? ''));
    $codeValue = trim((string) ($row['keyboardPwd'] ?? ''));
    $validFrom = hos_mysql_datetime_from_ms($row['startDate'] ?? 0);
    $validUntil = hos_mysql_datetime_from_ms($row['endDate'] ?? 0);
    $status = hos_ttlock_remote_status_to_local($row['status'] ?? 0);
    $payload = [
        'origin' => $logType,
        'remote_status' => $row['status'] ?? null,
        'keyboardPwdVersion' => $row['keyboardPwdVersion'] ?? null,
        'keyboardPwdType' => $row['keyboardPwdType'] ?? null,
    ];

    $stmt = $pdo->prepare("
        UPDATE res_access_credentials
        SET external_credential_id = ?, credential_label = ?, code_value = ?, valid_from = ?, valid_until = ?, status = ?, payload_json = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
    ");
    $stmt->execute([
        $externalId,
        $label !== '' ? $label : ($credential['credential_label'] ?? null),
        $codeValue !== '' ? $codeValue : ($credential['code_value'] ?? null),
        $validFrom ?: ($credential['valid_from'] ?? null),
        $validUntil ?: ($credential['valid_until'] ?? null),
        $status,
        json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $credentialId,
    ]);

    hos_log_access_event($pdo, [
        'access_credential_id' => $credentialId,
        'access_device_id' => (int) ($credential['access_device_id'] ?? 0),
        'reservation_id' => (int) ($credential['reservation_id'] ?? 0),
        'log_type' => $logType,
        'provider_key' => 'ttlock',
        'message' => $message,
        'payload_json' => [
            'external_credential_id' => $externalId,
            'remote_row' => $row,
        ],
    ]);

    return ['ok' => true, 'message' => $message, 'external_credential_id' => $externalId, 'status' => $status];
}

function hos_fetch_access_credential(PDO $pdo, int $credentialId): ?array
{
    if ($credentialId <= 0) {
        return null;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT c.*, u.property_id, u.unit_code, d.external_device_id, d.provider_key AS device_provider_key
            FROM res_access_credentials c
            INNER JOIN res_units u ON u.id = c.unit_id
            LEFT JOIN res_access_devices d ON d.id = c.access_device_id
            WHERE c.id = ?
            LIMIT 1
        ");
        $stmt->execute([$credentialId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_access_credential_by_external(PDO $pdo, string $providerKey, string $externalCredentialId): ?array
{
    $providerKey = trim($providerKey);
    $externalCredentialId = trim($externalCredentialId);
    if ($providerKey === '' || $externalCredentialId === '') {
        return null;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT c.*
            FROM res_access_credentials c
            WHERE c.provider_key = ? AND c.external_credential_id = ?
            LIMIT 1
        ");
        $stmt->execute([$providerKey, $externalCredentialId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_access_guide(PDO $pdo, int $unitId): ?array
{
    if ($unitId <= 0) {
        return null;
    }
    try {
        $stmt = $pdo->prepare("SELECT * FROM res_unit_access_guides WHERE unit_id = ? LIMIT 1");
        $stmt->execute([$unitId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_message_templates(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);
    $propertyId = (int) ($filters['property_id'] ?? 0);
    $eventKey = trim((string) ($filters['event_key'] ?? ''));
    $sql = "SELECT * FROM res_message_templates WHERE 1=1";
    $params = [];
    if ($propertyId > 0) {
        $sql .= " AND (property_id = ? OR property_id IS NULL)";
        $params[] = $propertyId;
    }
    if ($eventKey !== '') {
        $sql .= " AND event_key = ?";
        $params[] = $eventKey;
    }
    $sql .= " ORDER BY property_id IS NULL DESC, template_name ASC, id DESC";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_fetch_message_template(PDO $pdo, int $templateId): ?array
{
    if ($templateId <= 0) {
        return null;
    }
    try {
        $stmt = $pdo->prepare("SELECT * FROM res_message_templates WHERE id = ? LIMIT 1");
        $stmt->execute([$templateId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_find_message_template_for_event(PDO $pdo, int $propertyId, string $eventKey): ?array
{
    $eventKey = trim($eventKey);
    if ($eventKey === '') {
        return null;
    }
    try {
        $stmt = $pdo->prepare("
            SELECT *
            FROM res_message_templates
            WHERE is_active = 1
              AND event_key = ?
              AND (property_id = ? OR property_id IS NULL)
            ORDER BY property_id IS NULL ASC, id DESC
            LIMIT 1
        ");
        $stmt->execute([$eventKey, $propertyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_message_deliveries(PDO $pdo, array $filters = []): array
{
    hos_bootstrap($pdo);
    $propertyId = (int) ($filters['property_id'] ?? 0);
    $limit = max(1, min(100, (int) ($filters['limit'] ?? 20)));
    $sql = "
        SELECT d.*, r.guest_name, u.unit_code, p.name AS property_name, t.template_name
        FROM res_message_deliveries d
        INNER JOIN res_reservations r ON r.id = d.reservation_id
        INNER JOIN res_units u ON u.id = d.unit_id
        INNER JOIN res_properties p ON p.id = d.property_id
        LEFT JOIN res_message_templates t ON t.id = d.template_id
        WHERE 1=1
    ";
    $params = [];
    if ($propertyId > 0) {
        $sql .= " AND d.property_id = ?";
        $params[] = $propertyId;
    }
    $sql .= " ORDER BY d.id DESC LIMIT " . $limit;
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function hos_access_code_hash(string $code): ?string
{
    $normalized = trim($code);
    if ($normalized === '') {
        return null;
    }
    return hash('sha256', $normalized);
}

function hos_access_code_last4(string $code): ?string
{
    $normalized = trim($code);
    if ($normalized === '') {
        return null;
    }
    return substr($normalized, -4);
}

function hos_fetch_latest_delivery_for_reservation(PDO $pdo, int $reservationId): ?array
{
    if ($reservationId <= 0) {
        return null;
    }
    try {
        $stmt = $pdo->prepare("
            SELECT d.*, t.template_name
            FROM res_message_deliveries d
            LEFT JOIN res_message_templates t ON t.id = d.template_id
            WHERE d.reservation_id = ?
              AND d.status = 'sent'
            ORDER BY COALESCE(d.sent_at, d.created_at) DESC, d.id DESC
            LIMIT 1
        ");
        $stmt->execute([$reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_reservation_delivery_access_status(PDO $pdo, int $reservationId): array
{
    $context = hos_resolve_reservation_access_context($pdo, $reservationId);
    if (!$context) {
        return ['ok' => false, 'error' => 'Reserva no encontrada.'];
    }
    $latest = hos_fetch_latest_delivery_for_reservation($pdo, $reservationId);
    $doorCode = (string) ($context['door_code'] ?? '');
    $currentHash = hos_access_code_hash($doorCode);
    $currentLast4 = hos_access_code_last4($doorCode);
    $sentHash = trim((string) ($latest['access_code_hash'] ?? ''));
    $isOutdated = $latest && $currentHash !== null && $sentHash !== '' && !hash_equals($sentHash, $currentHash);
    return [
        'ok' => true,
        'context' => $context,
        'latest_delivery' => $latest,
        'current_code_last4' => $currentLast4,
        'current_code_hash' => $currentHash,
        'sent_code_last4' => trim((string) ($latest['access_code_last4'] ?? '')) ?: null,
        'is_outdated' => $isOutdated,
    ];
}

function hos_resolve_reservation_access_context(PDO $pdo, int $reservationId): ?array
{
    $reservation = hos_fetch_reservation($pdo, $reservationId);
    if (!$reservation) {
        return null;
    }
    $guide = hos_fetch_access_guide($pdo, (int) ($reservation['unit_id'] ?? 0));
    $credentials = hos_fetch_access_credentials($pdo, [
        'property_id' => (int) ($reservation['property_id'] ?? 0),
        'unit_id' => (int) ($reservation['unit_id'] ?? 0),
    ]);

    $selectedCredential = null;
    foreach ($credentials as $credential) {
        if ((int) ($credential['reservation_id'] ?? 0) !== $reservationId) {
            continue;
        }
        if (in_array((string) ($credential['status'] ?? ''), ['active', 'generated', 'sent', 'pending'], true)) {
            $selectedCredential = $credential;
            break;
        }
    }

    $doorCode = trim((string) ($selectedCredential['code_value'] ?? ''));
    if ($doorCode === '') {
        $doorCode = trim((string) ($guide['manual_code'] ?? ''));
    }
    $paymentLink = hos_fetch_reservation_payment_link($pdo, $reservationId, true);
    $paymentUrl = '';
    $paymentAmount = (float) ($reservation['balance_due_amount'] ?? 0);
    $paymentCurrency = 'EUR';
    $paymentStatus = trim((string) ($reservation['payment_status'] ?? 'pending'));
    if ($paymentLink) {
        $paymentUrl = trim((string) (($paymentLink['core_checkout_url'] ?? '') ?: ($paymentLink['payment_url'] ?? '')));
        $paymentAmount = (float) ($paymentLink['amount'] ?? $paymentAmount);
        $paymentCurrency = trim((string) ($paymentLink['currency'] ?? $paymentCurrency)) ?: 'EUR';
        $paymentStatus = trim((string) ($paymentLink['status'] ?? $paymentStatus));
    }

    return [
        'reservation' => $reservation,
        'guide' => $guide,
        'credential' => $selectedCredential,
        'payment_link' => $paymentLink,
        'door_code' => $doorCode,
        'lockbox_code' => trim((string) ($guide['lockbox_code'] ?? '')),
        'lockbox_location' => trim((string) ($guide['lockbox_location'] ?? '')),
        'wifi_name' => trim((string) ($guide['wifi_name'] ?? '')),
        'wifi_password' => trim((string) ($guide['wifi_password'] ?? '')),
        'access_mode' => trim((string) ($guide['access_mode'] ?? 'manual')),
        'provider_key' => trim((string) ($selectedCredential['provider_key'] ?? ($guide['provider_key'] ?? 'manual'))),
        'arrival_guide_url' => trim((string) ($guide['arrival_guide_url'] ?? '')),
        'video_url' => trim((string) ($guide['video_url'] ?? '')),
        'access_instructions_html' => trim((string) ($guide['access_instructions_html'] ?? '')),
        'fallback_instructions_html' => trim((string) ($guide['fallback_instructions_html'] ?? '')),
        'payment_url' => $paymentUrl,
        'payment_amount' => $paymentAmount,
        'payment_currency' => $paymentCurrency,
        'payment_status' => $paymentStatus,
    ];
}

function hos_has_message_delivery_for_event(PDO $pdo, int $reservationId, string $eventKey): bool
{
    if ($reservationId <= 0 || trim($eventKey) === '') {
        return false;
    }
    try {
        $stmt = $pdo->prepare("
            SELECT id
            FROM res_message_deliveries
            WHERE reservation_id = ?
              AND event_key = ?
              AND status IN ('pending', 'sent')
            LIMIT 1
        ");
        $stmt->execute([$reservationId, $eventKey]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function hos_build_message_tokens(array $context): array
{
    $reservation = $context['reservation'] ?? [];
    return [
        '{guest_name}' => (string) ($reservation['guest_name'] ?? ''),
        '{property_name}' => (string) ($reservation['property_name'] ?? ''),
        '{unit_name}' => trim((string) (($reservation['unit_code'] ?? '') . ' · ' . ($reservation['unit_name'] ?? ''))),
        '{unit_code}' => (string) ($reservation['unit_code'] ?? ''),
        '{checkin_date}' => (string) ($reservation['checkin_date'] ?? ''),
        '{checkout_date}' => (string) ($reservation['checkout_date'] ?? ''),
        '{checkin_time}' => (string) ($reservation['arrival_time_expected'] ?? ''),
        '{checkout_time}' => (string) ($reservation['departure_time_expected'] ?? ''),
        '{door_code}' => (string) ($context['door_code'] ?? ''),
        '{lockbox_code}' => (string) ($context['lockbox_code'] ?? ''),
        '{lockbox_location}' => (string) ($context['lockbox_location'] ?? ''),
        '{wifi_name}' => (string) ($context['wifi_name'] ?? ''),
        '{wifi_password}' => (string) ($context['wifi_password'] ?? ''),
        '{arrival_guide_url}' => (string) ($context['arrival_guide_url'] ?? ''),
        '{video_url}' => (string) ($context['video_url'] ?? ''),
        '{access_mode}' => (string) ($context['access_mode'] ?? ''),
        '{provider_key}' => (string) ($context['provider_key'] ?? ''),
        '{access_instructions}' => (string) ($context['access_instructions_html'] ?? ''),
        '{fallback_instructions}' => (string) ($context['fallback_instructions_html'] ?? ''),
        '{payment_url}' => (string) ($context['payment_url'] ?? ''),
        '{payment_amount}' => number_format((float) ($context['payment_amount'] ?? 0), 2, ',', '.'),
        '{payment_currency}' => (string) ($context['payment_currency'] ?? 'EUR'),
        '{payment_status}' => (string) ($context['payment_status'] ?? ''),
    ];
}

function hos_render_message_content(string $template, array $tokens): string
{
    return strtr($template, $tokens);
}

function hos_preview_reservation_message(PDO $pdo, int $reservationId, int $templateId): array
{
    $template = hos_fetch_message_template($pdo, $templateId);
    if (!$template) {
        return ['ok' => false, 'error' => 'Plantilla no encontrada.'];
    }
    $context = hos_resolve_reservation_access_context($pdo, $reservationId);
    if (!$context) {
        return ['ok' => false, 'error' => 'Reserva no encontrada para preview.'];
    }
    $tokens = hos_build_message_tokens($context);
    $subject = hos_render_message_content((string) ($template['subject_template'] ?? ''), $tokens);
    $html = hos_render_message_content((string) ($template['html_template'] ?? ''), $tokens);
    $text = trim((string) ($template['text_template'] ?? ''));
    if ($text === '') {
        $text = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], ["\n", "\n", "\n", "</p>\n"], $html)));
    }
    $text = hos_render_message_content($text, $tokens);
    return [
        'ok' => true,
        'template' => $template,
        'context' => $context,
        'subject' => $subject,
        'html' => $html,
        'text' => $text,
    ];
}

function hos_send_reservation_message_now(PDO $pdo, int $reservationId, int $templateId): array
{
    require_once __DIR__ . '/../../src/Mail/smtp_mailer.php';

    $preview = hos_preview_reservation_message($pdo, $reservationId, $templateId);
    if (($preview['ok'] ?? false) !== true) {
        return ['ok' => false, 'error' => (string) ($preview['error'] ?? 'No se pudo renderizar el mensaje.')];
    }
    $template = $preview['template'];
    $context = $preview['context'];
    $reservation = $context['reservation'];
    $email = trim((string) ($reservation['guest_email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'La reserva no tiene un email válido para envío.'];
    }
    $subject = (string) ($preview['subject'] ?? '');
    $html = (string) ($preview['html'] ?? '');
    $text = (string) ($preview['text'] ?? '');
    $credential = is_array($context['credential'] ?? null) ? $context['credential'] : null;
    $doorCodeHash = hos_access_code_hash((string) ($context['door_code'] ?? ''));
    $doorCodeLast4 = hos_access_code_last4((string) ($context['door_code'] ?? ''));

    $deliveryId = 0;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO res_message_deliveries (
                reservation_id, template_id, property_id, unit_id, access_credential_id, channel, event_key, recipient_name, recipient_contact,
                subject_rendered, body_rendered, access_code_hash, access_code_last4, status
            ) VALUES (?, ?, ?, ?, ?, 'email', ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([
            $reservationId,
            $templateId,
            (int) ($reservation['property_id'] ?? 0),
            (int) ($reservation['unit_id'] ?? 0),
            (int) ($credential['id'] ?? 0) ?: null,
            (string) ($template['event_key'] ?? ''),
            (string) ($reservation['guest_name'] ?? ''),
            $email,
            $subject,
            $html,
            $doorCodeHash,
            $doorCodeLast4,
        ]);
        $deliveryId = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
    }

    $mail = smtp_mailer_send($pdo, $email, $subject, $text, $html, (string) ($reservation['guest_name'] ?? ''));
    $status = ($mail['ok'] ?? false) ? 'sent' : 'failed';
    try {
        if ($deliveryId > 0) {
            $stmt = $pdo->prepare("
                UPDATE res_message_deliveries
                SET status = ?, provider_response = ?, sent_at = ?, body_rendered = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $status,
                (string) ($mail['error'] ?? ''),
                ($mail['ok'] ?? false) ? date('Y-m-d H:i:s') : null,
                $html,
                $deliveryId,
            ]);
        }
    } catch (Throwable $e) {
    }

    return [
        'ok' => (bool) ($mail['ok'] ?? false),
        'error' => (string) ($mail['error'] ?? ''),
        'message' => ($mail['ok'] ?? false) ? 'Mensaje enviado correctamente.' : 'No se pudo enviar el mensaje.',
    ];
}

function hos_delivery_resend(PDO $pdo, int $deliveryId): array
{
    if ($deliveryId <= 0) {
        return ['ok' => false, 'error' => 'Entrega no válida para reenvío.'];
    }
    try {
        $stmt = $pdo->prepare("SELECT * FROM res_message_deliveries WHERE id = ? LIMIT 1");
        $stmt->execute([$deliveryId]);
        $delivery = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $delivery = false;
    }
    if (!$delivery) {
        return ['ok' => false, 'error' => 'La entrega indicada no existe.'];
    }
    $reservationId = (int) ($delivery['reservation_id'] ?? 0);
    $templateId = (int) ($delivery['template_id'] ?? 0);
    if ($reservationId <= 0 || $templateId <= 0) {
        return ['ok' => false, 'error' => 'La entrega no tiene reserva o plantilla reutilizable.'];
    }
    return hos_send_reservation_message_now($pdo, $reservationId, $templateId);
}

function hos_reservation_checkin_reference_ts(array $reservation): ?int
{
    $checkinDate = trim((string) ($reservation['checkin_date'] ?? ''));
    if ($checkinDate === '') {
        return null;
    }
    $arrivalTime = trim((string) ($reservation['arrival_time_expected'] ?? ''));
    if ($arrivalTime === '') {
        $arrivalTime = '15:00';
    }
    $ts = strtotime($checkinDate . ' ' . $arrivalTime);
    return $ts === false ? null : $ts;
}

function hos_handle_access_change_after_repair(PDO $pdo, int $reservationId): array
{
    $enabled = ((string) app_env('HOSPITALITY_OPS_ACCESS_CHANGE_AUTOSEND_ENABLED', '1')) === '1';
    $evaluation = hos_evaluate_access_change_notification($pdo, $reservationId, $enabled);
    if (($evaluation['ok'] ?? false) !== true) {
        return $evaluation + ['sent' => false];
    }
    if (($evaluation['should_send'] ?? false) !== true) {
        return $evaluation + ['sent' => false];
    }

    $template = $evaluation['template'] ?? null;
    $send = hos_send_reservation_message_now($pdo, $reservationId, (int) ($template['id'] ?? 0));
    return [
        'ok' => (bool) ($send['ok'] ?? false),
        'sent' => (bool) ($send['ok'] ?? false),
        'reason' => ($send['ok'] ?? false) ? 'sent' : 'send_failed',
        'message' => (string) ($send['message'] ?? ''),
        'error' => (string) ($send['error'] ?? ''),
        'template_name' => (string) ($template['template_name'] ?? ''),
    ];
}

function hos_evaluate_access_change_notification(PDO $pdo, int $reservationId, bool $autosendEnabled = true): array
{
    if ($reservationId <= 0) {
        return ['ok' => true, 'should_send' => false, 'reason' => 'no_reservation'];
    }
    if (!$autosendEnabled) {
        return ['ok' => true, 'should_send' => false, 'reason' => 'autosend_disabled'];
    }

    $reservation = hos_fetch_reservation($pdo, $reservationId);
    if (!$reservation) {
        return ['ok' => false, 'should_send' => false, 'reason' => 'reservation_not_found'];
    }
    if (in_array((string) ($reservation['status'] ?? ''), ['cancelled', 'checked_out', 'no_show'], true)) {
        return ['ok' => true, 'should_send' => false, 'reason' => 'reservation_closed', 'reservation' => $reservation];
    }

    $deliveryStatus = hos_reservation_delivery_access_status($pdo, $reservationId);
    if (($deliveryStatus['ok'] ?? false) !== true) {
        return ['ok' => false, 'should_send' => false, 'reason' => 'delivery_status_error', 'error' => (string) ($deliveryStatus['error'] ?? ''), 'reservation' => $reservation];
    }
    if (($deliveryStatus['is_outdated'] ?? false) !== true) {
        return ['ok' => true, 'should_send' => false, 'reason' => 'no_outdated_delivery', 'reservation' => $reservation, 'delivery_status' => $deliveryStatus];
    }

    $thresholdHours = max(1, (int) app_env('HOSPITALITY_OPS_ACCESS_CHANGE_AUTOSEND_HOURS', '24'));
    $checkinTs = hos_reservation_checkin_reference_ts($reservation);
    $nowTs = time();
    $checkedIn = (string) ($reservation['status'] ?? '') === 'checked_in';
    if (!$checkedIn) {
        if ($checkinTs === null) {
            return ['ok' => true, 'should_send' => false, 'reason' => 'no_checkin_reference', 'reservation' => $reservation, 'delivery_status' => $deliveryStatus];
        }
        $hoursUntilCheckin = ($checkinTs - $nowTs) / 3600;
        if ($hoursUntilCheckin > $thresholdHours) {
            return ['ok' => true, 'should_send' => false, 'reason' => 'outside_threshold', 'hours_until_checkin' => $hoursUntilCheckin, 'reservation' => $reservation, 'delivery_status' => $deliveryStatus];
        }
    }

    $template = hos_find_message_template_for_event($pdo, (int) ($reservation['property_id'] ?? 0), 'access_changed');
    if (!$template) {
        return ['ok' => true, 'should_send' => false, 'reason' => 'template_missing', 'reservation' => $reservation, 'delivery_status' => $deliveryStatus];
    }

    return [
        'ok' => true,
        'should_send' => true,
        'reason' => 'eligible',
        'reservation' => $reservation,
        'delivery_status' => $deliveryStatus,
        'template_name' => (string) ($template['template_name'] ?? ''),
        'template' => $template,
    ];
}

function hos_access_change_alert_reason_label(string $reason): string
{
    $map = [
        'autosend_disabled' => 'Autoenvío desactivado',
        'no_outdated_delivery' => 'Sin delivery desfasado',
        'no_checkin_reference' => 'Sin referencia de llegada',
        'outside_threshold' => 'Fuera de umbral',
        'template_missing' => 'Falta plantilla access_changed',
        'delivery_status_error' => 'Error calculando estado',
        'eligible' => 'Pendiente comunicar',
        'reservation_closed' => 'Reserva cerrada',
    ];
    return $map[$reason] ?? $reason;
}

function hos_fetch_access_change_alerts(PDO $pdo, string $today, int $propertyId = 0): array
{
    hos_bootstrap($pdo);

    $alerts = [];
    try {
        $sql = "
            SELECT r.*, p.name AS property_name, u.name AS unit_name, u.unit_code
            FROM res_reservations r
            INNER JOIN res_properties p ON p.id = r.property_id
            INNER JOIN res_units u ON u.id = r.unit_id
            WHERE r.status IN ('pending_confirmation','confirmed','in_progress','checked_in')
              AND (
                    r.checkin_date >= ?
                    OR r.status = 'checked_in'
                  )
        ";
        $params = [$today];
        if ($propertyId > 0) {
            $sql .= " AND r.property_id = ?";
            $params[] = $propertyId;
        }
        $sql .= " ORDER BY r.checkin_date ASC, r.arrival_time_expected ASC, r.id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }

    $autosendEnabled = ((string) app_env('HOSPITALITY_OPS_ACCESS_CHANGE_AUTOSEND_ENABLED', '1')) === '1';
    foreach ($rows as $row) {
        $evaluation = hos_evaluate_access_change_notification($pdo, (int) $row['id'], $autosendEnabled);
        if (($evaluation['ok'] ?? false) !== true) {
            continue;
        }
        $reason = (string) ($evaluation['reason'] ?? '');
        if (!in_array($reason, ['template_missing', 'outside_threshold', 'autosend_disabled', 'eligible'], true)) {
            continue;
        }
        $deliveryStatus = $evaluation['delivery_status'] ?? [];
        if (($deliveryStatus['is_outdated'] ?? false) !== true) {
            continue;
        }
        $alerts[] = [
            'reservation' => $row,
            'reason' => $reason,
            'reason_label' => hos_access_change_alert_reason_label($reason),
            'template_name' => (string) ($evaluation['template_name'] ?? ''),
            'hours_until_checkin' => isset($evaluation['hours_until_checkin']) ? (float) $evaluation['hours_until_checkin'] : null,
            'latest_delivery' => $deliveryStatus['latest_delivery'] ?? null,
            'current_code_last4' => $deliveryStatus['current_code_last4'] ?? null,
            'sent_code_last4' => $deliveryStatus['sent_code_last4'] ?? null,
            'should_send' => (bool) ($evaluation['should_send'] ?? false),
        ];
    }

    return $alerts;
}

function hos_send_event_message_if_possible(PDO $pdo, int $reservationId, string $eventKey): array
{
    $reservation = hos_fetch_reservation($pdo, $reservationId);
    if (!$reservation) {
        return ['ok' => false, 'error' => 'Reserva no encontrada.'];
    }
    if (hos_has_message_delivery_for_event($pdo, $reservationId, $eventKey)) {
        return ['ok' => true, 'message' => 'Evento ya enviado previamente.'];
    }
    $template = hos_find_message_template_for_event($pdo, (int) ($reservation['property_id'] ?? 0), $eventKey);
    if (!$template) {
        return ['ok' => true, 'message' => 'No hay plantilla activa para el evento.'];
    }
    return hos_send_reservation_message_now($pdo, $reservationId, (int) $template['id']);
}

function hos_send_payment_reminder_if_due(PDO $pdo, int $reservationId): array
{
    $reservation = hos_fetch_reservation($pdo, $reservationId);
    if (!$reservation) {
        return ['ok' => false, 'processed' => false, 'error' => 'Reserva no encontrada.'];
    }

    $balanceDue = (float) ($reservation['balance_due_amount'] ?? 0);
    $paymentStatus = strtolower(trim((string) ($reservation['payment_status'] ?? 'pending')));
    $link = hos_fetch_reservation_payment_link($pdo, $reservationId, true);
    $linkStatus = strtolower(trim((string) ($link['status'] ?? '')));
    $coreOrderStatus = strtolower(trim((string) ($link['core_order_status'] ?? '')));
    $hasPendingMoney = $balanceDue > 0.009 || in_array($paymentStatus, ['pending', 'partial'], true);
    $isAlreadyPaid = in_array($paymentStatus, ['paid', 'refunded'], true) || $linkStatus === 'paid' || in_array($coreOrderStatus, ['paid', 'succeeded', 'completed'], true);

    if (!$hasPendingMoney || $isAlreadyPaid) {
        return ['ok' => true, 'processed' => false, 'reason' => 'not_due'];
    }
    if (!$link) {
        return ['ok' => true, 'processed' => false, 'reason' => 'missing_link'];
    }

    $result = hos_send_event_message_if_possible($pdo, $reservationId, 'payment_reminder_24h');
    $message = (string) ($result['message'] ?? '');
    $sent = ($result['ok'] ?? false) === true && !in_array($message, ['Evento ya enviado previamente.', 'No hay plantilla activa para el evento.'], true);

    return [
        'ok' => (bool) ($result['ok'] ?? false),
        'processed' => true,
        'sent' => $sent,
        'message' => $message,
        'reason' => $sent ? 'sent' : 'skipped',
    ];
}

function hos_process_message_automation(PDO $pdo, ?string $today = null): array
{
    $today = trim((string) ($today ?? date('Y-m-d')));
    $targetDate = date('Y-m-d', strtotime($today . ' +1 day'));
    $processed = 0;
    $sent = 0;
    $skipped = 0;

    try {
        $stmt = $pdo->prepare("
            SELECT id
            FROM res_reservations
            WHERE status IN ('confirmed', 'pending_confirmation', 'in_progress')
              AND checkin_date = ?
            ORDER BY id ASC
        ");
        $stmt->execute([$targetDate]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'No se pudieron cargar las reservas para automatización.'];
    }

    foreach ($rows as $row) {
        $reservationId = (int) ($row['id'] ?? 0);
        $processed++;
        $result = hos_send_event_message_if_possible($pdo, $reservationId, 'pre_arrival_24h');
        if (($result['ok'] ?? false) === true && (string) ($result['message'] ?? '') !== 'Evento ya enviado previamente.' && (string) ($result['message'] ?? '') !== 'No hay plantilla activa para el evento.') {
            $sent++;
        } else {
            $skipped++;
        }

        $paymentReminder = hos_send_payment_reminder_if_due($pdo, $reservationId);
        if (($paymentReminder['processed'] ?? false) === true) {
            $processed++;
            if (($paymentReminder['sent'] ?? false) === true) {
                $sent++;
            } else {
                $skipped++;
            }
        }
    }

    return ['ok' => true, 'message' => 'Automatización ejecutada. Revisadas: ' . $processed . ' · Enviadas: ' . $sent . ' · Omitidas: ' . $skipped . '.'];
}

function hos_retry_access_bundles(PDO $pdo, ?string $now = null): array
{
    if (!hos_table_exists($pdo, 'res_access_bundles')) {
        return ['processed' => 0, 'active' => 0, 'revoked' => 0, 'failed' => 0];
    }

    $now = trim((string) ($now ?? date('Y-m-d H:i:s')));
    $cutoff = date('Y-m-d H:i:s', strtotime($now . ' -5 minutes'));
    try {
        $stmt = $pdo->prepare("SELECT b.reservation_id, b.status, r.status AS reservation_status
            FROM res_access_bundles b
            INNER JOIN res_reservations r ON r.id = b.reservation_id
            WHERE b.status IN ('partial_failed', 'revocation_pending')
              AND b.updated_at <= ?
            ORDER BY b.updated_at ASC, b.id ASC
            LIMIT 20");
        $stmt->execute([$cutoff]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return ['processed' => 0, 'active' => 0, 'revoked' => 0, 'failed' => 1, 'error' => 'No se pudieron cargar los paquetes pendientes.'];
    }

    $result = ['processed' => 0, 'active' => 0, 'revoked' => 0, 'failed' => 0];
    foreach ($rows as $row) {
        $reservationId = (int) ($row['reservation_id'] ?? 0);
        if ($reservationId <= 0) {
            continue;
        }
        $result['processed']++;
        if ((string) ($row['status'] ?? '') === 'revocation_pending') {
            $attempt = hos_revoke_access_bundle($pdo, $reservationId);
            if (($attempt['ok'] ?? false) === true) {
                $result['revoked']++;
            } else {
                $result['failed']++;
            }
            continue;
        }
        if (!in_array((string) ($row['reservation_status'] ?? ''), ['confirmed', 'in_progress', 'checked_in'], true)) {
            continue;
        }
        $attempt = hos_provision_access_bundle($pdo, $reservationId);
        if (($attempt['ok'] ?? false) === true) {
            $result['active']++;
        } else {
            $result['failed']++;
        }
    }

    return $result;
}

/** @return array<int,array{id:int,name:string,email:string}> */
function hos_staff_alert_recipients(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("
            SELECT u.id, u.name, u.email, COALESCE(g.name, '') AS group_name
            FROM users u
            LEFT JOIN groups g ON g.id = u.group_id
            WHERE u.email IS NOT NULL AND TRIM(u.email) <> ''
              AND LOWER(TRIM(COALESCE(u.status, ''))) NOT IN ('inactive', 'inactivo')
            ORDER BY u.id ASC
        ");
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable) {
        return [];
    }
    $recipients = [];
    foreach ($rows as $row) {
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        $groupName = strtolower(trim((string) ($row['group_name'] ?? '')));
        if ((int) ($row['id'] ?? 0) <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $recipients[] = [
            'id' => (int) $row['id'],
            'name' => trim((string) ($row['name'] ?? 'Staff')) ?: 'Staff',
            'email' => $email,
            'is_admin' => in_array($groupName, ['administrador', 'admin', 'administrator'], true),
        ];
    }
    $admins = array_values(array_filter($recipients, static fn(array $recipient): bool => !empty($recipient['is_admin'])));
    $selected = $admins !== [] ? $admins : $recipients;
    return array_map(static fn(array $recipient): array => [
        'id' => (int) $recipient['id'],
        'name' => (string) $recipient['name'],
        'email' => (string) $recipient['email'],
    ], $selected);
}

function hos_process_overdue_checkins(PDO $pdo, string $now): array
{
    $today = substr($now, 0, 10);
    $ops = hos_fetch_arrivals_departures($pdo, $today, 0, $now);
    $delayed = $ops['delayed'] ?? [];
    $recipients = hos_staff_alert_recipients($pdo);
    $result = ['processed' => count($delayed), 'notified' => 0, 'recipients' => count($recipients)];
    foreach ($delayed as $reservation) {
        $reservationId = (int) ($reservation['id'] ?? 0);
        if ($reservationId <= 0) {
            continue;
        }
        $message = 'Check-in retrasado: ' . (string) ($reservation['guest_name'] ?? 'Huésped') . ' en ' . (string) ($reservation['unit_code'] ?? 'habitación') . '.';
        $href = 'router.php?view=hospitality_ops_llegadas_salidas&date=' . rawurlencode($today);
        foreach ($recipients as $recipient) {
            core_notify((int) $recipient['id'], $message, 'warning', $href, [
                'source' => 'hospitality_ops.overdue_checkin',
                'delivery' => 'urgent',
                'idempotency_key' => 'hospitality:overdue-checkin:' . $reservationId . ':' . $today . ':user:' . (int) $recipient['id'],
                'entity_type' => 'reservation',
                'entity_id' => $reservationId,
                'email_summary_rows' => [
                    ['label' => 'Huésped', 'value' => (string) ($reservation['guest_name'] ?? '')],
                    ['label' => 'Habitación', 'value' => (string) (($reservation['unit_code'] ?? '') . ' · ' . ($reservation['unit_name'] ?? ''))],
                    ['label' => 'Llegada prevista', 'value' => (string) (($reservation['checkin_date'] ?? '') . ' ' . ($reservation['arrival_time_expected'] ?? ''))],
                ],
                'email_detail_label' => 'Acción requerida',
                'email_detail' => 'La hora prevista de llegada ya ha pasado y el check-in todavía no se ha registrado.',
            ]);
            $result['notified']++;
        }
    }
    return $result;
}

function hos_run_scheduled_jobs(PDO $pdo, ?string $now = null): array
{
    hos_bootstrap($pdo);

    $now = trim((string) ($now ?? date('Y-m-d H:i:s')));
    $today = substr($now, 0, 10);
    $messageAutomationEnabled = ((string) app_env('HOSPITALITY_OPS_MESSAGE_AUTOMATION_ENABLED', '1')) === '1';
    $ttlockBulkEnabled = ((string) app_env('HOSPITALITY_OPS_TTLOCK_BULK_SYNC_ENABLED', '0')) === '1';

    $result = [
        'ok' => true,
        'today' => $today,
        'message_automation' => ['enabled' => $messageAutomationEnabled, 'processed' => 0, 'sent' => 0, 'skipped' => 0],
        'payment_reconciliation' => ['processed' => 0, 'updated' => 0],
        'ttlock_access_bundles' => ['processed' => 0, 'active' => 0, 'revoked' => 0, 'failed' => 0],
        'ttlock_bulk_sync' => ['enabled' => $ttlockBulkEnabled, 'devices' => 0, 'ok' => 0, 'failed' => 0],
        'overdue_checkins' => ['processed' => 0, 'notified' => 0, 'recipients' => 0],
    ];

    $reconcile = hos_reconcile_payment_links($pdo);
    $result['payment_reconciliation']['processed'] = (int) ($reconcile['processed'] ?? 0);
    $result['payment_reconciliation']['updated'] = (int) ($reconcile['updated'] ?? 0);

    $accessBundles = hos_retry_access_bundles($pdo, $now);
    foreach (['processed', 'active', 'revoked', 'failed'] as $key) {
        $result['ttlock_access_bundles'][$key] = (int) ($accessBundles[$key] ?? 0);
    }
    if (!empty($accessBundles['error'])) {
        $result['ttlock_access_bundles']['error'] = (string) $accessBundles['error'];
        $result['ok'] = false;
    }

    if ($messageAutomationEnabled) {
        $automation = hos_process_message_automation($pdo, $today);
        $message = (string) ($automation['message'] ?? '');
        if (preg_match('/Revisadas:\s*(\d+)\s*·\s*Enviadas:\s*(\d+)\s*·\s*Omitidas:\s*(\d+)/u', $message, $m) === 1) {
            $result['message_automation']['processed'] = (int) ($m[1] ?? 0);
            $result['message_automation']['sent'] = (int) ($m[2] ?? 0);
            $result['message_automation']['skipped'] = (int) ($m[3] ?? 0);
        }
        if (($automation['ok'] ?? false) !== true) {
            $result['message_automation']['error'] = (string) ($automation['error'] ?? 'Error en automatización de mensajes.');
            $result['ok'] = false;
        }
    }

    $overdueCheckins = hos_process_overdue_checkins($pdo, $now);
    foreach (['processed', 'notified', 'recipients'] as $key) {
        $result['overdue_checkins'][$key] = (int) ($overdueCheckins[$key] ?? 0);
    }

    if ($ttlockBulkEnabled) {
        $devices = hos_fetch_access_devices($pdo, ['provider_key' => 'ttlock']);
        $result['ttlock_bulk_sync']['devices'] = count($devices);
        foreach ($devices as $device) {
            $lockId = (int) ($device['external_device_id'] ?? 0);
            if ($lockId <= 0) {
                $result['ttlock_bulk_sync']['failed']++;
                continue;
            }
            $endMs = (int) round(microtime(true) * 1000);
            $startMs = $endMs - (24 * 60 * 60 * 1000);
            $records = hos_ttlock_list_lock_records($pdo, $lockId, $startMs, $endMs, 1, 20);
            if (($records['ok'] ?? false) === true) {
                $result['ttlock_bulk_sync']['ok']++;
            } else {
                $result['ttlock_bulk_sync']['failed']++;
            }
        }
    }

    return $result;
}

function hos_fetch_property(PDO $pdo, int $propertyId): ?array
{
    try {
        $stmt = $pdo->prepare("SELECT * FROM res_properties WHERE id = ? LIMIT 1");
        $stmt->execute([$propertyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_unit(PDO $pdo, int $unitId): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT u.*, p.name AS property_name
            FROM res_units u
            INNER JOIN res_properties p ON p.id = u.property_id
            WHERE u.id = ?
            LIMIT 1
        ");
        $stmt->execute([$unitId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function hos_fetch_block(PDO $pdo, int $blockId): ?array
{
    try {
        $stmt = $pdo->prepare("
            SELECT b.*, p.name AS property_name, u.name AS unit_name, u.unit_code
            FROM res_maintenance_blocks b
            INNER JOIN res_properties p ON p.id = b.property_id
            INNER JOIN res_units u ON u.id = b.unit_id
            WHERE b.id = ?
            LIMIT 1
        ");
        $stmt->execute([$blockId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}
