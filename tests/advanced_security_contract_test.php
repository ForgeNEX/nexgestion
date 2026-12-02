<?php

declare(strict_types=1);

$root = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$read = static function (string $relative) use ($root): string {
    $path = $root . '/' . $relative;
    return is_file($path) ? (string) file_get_contents($path) : '';
};

$policy = $read('src/Security/SecurityPolicy.php');
$auth = $read('auth.php');
$httpGate = $read('actions/_http_gate.php');
$sessionEndpoint = $read('actions/security/session.php');
$router = $read('router.php');
$savePolicy = $read('actions/configuracion_seguridad/save_policy.php');
$securityView = $read('views/configuracion_seguridad.php');
$modulesView = $read('views/modulos.php');
$profileAction = $read('actions/perfil/twofa.php');
$profileView = $read('views/perfil.php');
$setup = $read('twofa_setup.php');
$admin = $read('admin.php');
$client = $read('assets/js/core-session-security.js');
$staffSession = $read('api/StaffSession.php');
$sqliteMigration = $read('db/migrations/sqlite/20260802_000135_add_advanced_security_settings.sql');
$mysqlMigration = $read('db/migrations/mysql/20260802_000135_add_advanced_security_settings.sql');
$manual = $read('docs/manuales/configuracion/06_seguridad.md');
$sessionLockStart = strpos($sessionEndpoint, 'auth_start_session();');
$sessionIdentityCheck = strpos($sessionEndpoint, '$lockedSessionUserId !== $authenticatedUserId');
$sessionLockedState = $sessionIdentityCheck === false
    ? false
    : strpos($sessionEndpoint, 'SecurityPolicy::sessionState($policy)', $sessionIdentityCheck);
$sessionRefresh = strpos($sessionEndpoint, 'SecurityPolicy::refreshDeliberateActivity()');

foreach ([
    'security_advanced_enabled',
    'security_idle_timeout_enabled',
    'security_idle_timeout_minutes',
    'security_idle_warning_seconds',
    'security_force_staff_twofa',
] as $settingKey) {
    $assert(
        str_contains($policy, $settingKey)
            && str_contains($sqliteMigration, $settingKey)
            && str_contains($mysqlMigration, $settingKey),
        'La clave de política ' . $settingKey . ' se declara y se siembra en ambos motores.'
    );
}

$assert(
    str_contains($policy, 'idle_timeout_active')
        && str_contains($policy, 'force_staff_twofa_active')
        && str_contains($policy, 'warningSeconds >= $timeoutSeconds')
        && str_contains($policy, 'persist(PDO $pdo'),
    'El servicio central aplica el maestro, las dependencias y la persistencia atómica.'
);

$assert(
    str_contains($auth, 'auth_get_current_user(PDO $pdo, bool $allowIncompleteTwofa = false)')
        && str_contains($auth, 'SecurityPolicy::initializeSessionActivity()')
        && str_contains($auth, 'SecurityPolicy::sessionState($policy)')
        && str_contains($auth, 'auth_enforce_twofa_enrollment')
        && str_contains($auth, 'twofa_confirmed_at'),
    'La autenticación central inicia y hace cumplir el estado de seguridad en servidor.'
);

$assert(
    str_contains($auth, 'HX-Redirect: ')
        && str_contains($auth, 'twofa_enrollment_required')
        && str_contains($auth, "app_path('twofa_setup.php')"),
    'Las respuestas para la inscripción forzada diferencian HTMX, JSON y navegación completa.'
);

$assert(
    str_contains($httpGate, "'security/session.php'")
        && str_contains($httpGate, '$sessionEndpointOwnsAuth'),
    'La puerta de acciones permite únicamente el endpoint de estado de sesión con su contrato propio.'
);

$assert(
    str_contains($sessionEndpoint, "['GET', 'POST']")
        && str_contains($sessionEndpoint, "'application/json'")
        && str_contains($sessionEndpoint, 'app_verify_same_origin_request()')
        && str_contains($sessionEndpoint, 'app_csrf_validate($csrfToken)')
        && str_contains($sessionEndpoint, "'keepalive'")
        && $sessionLockStart !== false
        && $sessionIdentityCheck !== false
        && $sessionLockedState !== false
        && $sessionRefresh !== false
        && $sessionLockStart < $sessionIdentityCheck
        && $sessionIdentityCheck < $sessionLockedState
        && $sessionLockedState < $sessionRefresh
        && str_contains($sessionEndpoint, 'session_write_close()'),
    'El keepalive bloquea, revalida identidad y vencimiento, y persiste antes de refrescar la actividad.'
);

$assert(
    str_contains($router, "'save_policy'")
        && str_contains($savePolicy, "'configuracion_seguridad.ver'")
        && str_contains($savePolicy, 'app_csrf_validate')
        && str_contains($savePolicy, 'SecurityPolicy::save'),
    'El guardado administrativo pasa por router, permisos y validación del servicio.'
);

$assert(
    str_contains($securityView, 'data-security-advanced-policy')
        && str_contains($securityView, 'security_idle_timeout_minutes')
        && str_contains($securityView, 'security_force_staff_twofa')
        && str_contains($securityView, 'portal de clientes'),
    'La configuración muestra controles administrativos y delimita el alcance interno.'
);

$assert(
    str_contains($securityView, 'data-core-pines-tabs="1"')
        && str_contains($securityView, 'id="security-panel-policies"')
        && str_contains($securityView, '$defaultSecurityTab = $isAdminGroup ? \'access\' : \'sessions\';')
        && str_contains($securityView, 'new ListDefinition(')
        && str_contains($securityView, 'core_list_complete.php'),
    'Seguridad prioriza acceso y módulos, y separa políticas y sesiones con CorePines y CoreList v2.'
);

$assert(
    str_contains($modulesView, 'permission-bulk-confirm-modal')
        && str_contains($modulesView, 'data-core-pines-modal-root="1"')
        && str_contains($modulesView, 'data-core-select-engine="native"')
        && str_contains($modulesView, 'data-core-pines-tabs="1"')
        && !str_contains($modulesView, 'window.confirm('),
    'La matriz de módulos usa CorePines/CoreSelect y confirma cambios masivos sin APIs vanilla.'
);

$assert(
    !str_contains($securityView, '>Políticas de seguridad</h3>')
        && !str_contains($securityView, '>Sesiones activas</h3>')
        && !str_contains($modulesView, 'Permisos por grupo y módulo</p>')
        && !str_contains($modulesView, 'Permisos por acción</p>')
        && str_contains($securityView, 'Actividad de sesiones'),
    'Seguridad evita encabezados internos redundantes y conserva títulos sólo para controles concretos.'
);

$assert(
    str_contains($profileAction, '$action === \'disable\'')
        && str_contains($profileAction, 'isForceStaffTwofaOperational')
        && str_contains($profileAction, '$lockedSessionUserId !== $userId')
        && str_contains($profileView, '$profileTwofaForced')
        && str_contains($profileView, '!$profileTwofaForced'),
    'El perfil revalida la sesión y no ofrece ni acepta desactivar 2FA mientras la política la exige.'
);

$assert(
    str_contains($setup, 'auth_get_current_user($pdo, true)')
        && str_contains($setup, 'twofa_confirmed_at = CURRENT_TIMESTAMP')
        && str_contains($setup, 'generateRecoveryCodes(8)')
        && str_contains($setup, 'Cache-Control: no-store')
        && str_contains($setup, '$lockedSessionUserId !== $userId')
        && !str_contains($setup, 'admin.php?view='),
    'La inscripción dedicada bloquea y revalida la sesión antes de confirmar 2FA con códigos de recuperación de un solo uso.'
);

$assert(
    str_contains($admin, 'CRM_SESSION_SECURITY_CONFIG')
        && str_contains($admin, 'core-session-security.js')
        && str_contains($client, 'BroadcastChannel')
        && str_contains($client, "addEventListener('storage'")
        && str_contains($client, 'recheckExpiryWithServer')
        && str_contains($client, 'last_activity_at')
        && str_contains($client, 'serverStateIsCurrent')
        && str_contains($client, 'config.testMode === true')
        && str_contains($client, 'Mantener sesión')
        && str_contains($client, "'role', 'alertdialog'"),
    'El cliente de sesión carga globalmente, ordena actividad/deadline y mantiene un aviso accesible.'
);

$assert(
    str_contains($staffSession, 'twofa_confirmed_at')
        && str_contains($staffSession, 'validateCachedSession(PDO $pdo, array $session)')
        && str_contains($staffSession, 'public static function requireUser(PDO $pdo, array $apiKey): array')
        && str_contains($staffSession, 'two_factor_enrollment_required'),
    'La sesión REST staff comprueba la inscripción 2FA y revalida tokens con el PDO actual.'
);

$assert(
    str_contains($manual, 'Política avanzada')
        && str_contains($manual, 'portal de clientes')
        && str_contains($manual, 'códigos de recuperación')
        && str_contains($manual, 'sesiones heredadas que existían antes de disponer de una marca válida de actividad deliberada'),
    'El manual explica activación, sesiones heredadas, alcance y recuperación de la política avanzada.'
);

echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
