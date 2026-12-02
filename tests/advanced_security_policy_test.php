<?php

declare(strict_types=1);

$root = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $root . '/src/Security/SecurityPolicy.php';

use App\Security\SecurityPolicy;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$sessionDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crm-security-session-' . bin2hex(random_bytes(6));
$sessionId = 'crmsecurity' . bin2hex(random_bytes(16));
$previousSessionName = session_name();
$previousSaveHandler = (string) ini_get('session.save_handler');
$previousSavePath = (string) ini_get('session.save_path');
$previousUseCookies = (string) ini_get('session.use_cookies');
$previousStrictMode = (string) ini_get('session.use_strict_mode');
$previousCacheLimiter = session_cache_limiter();
$sessionPersistenceOk = false;

try {
    if (!mkdir($sessionDirectory, 0700, true) && !is_dir($sessionDirectory)) {
        throw new RuntimeException('No se pudo crear el directorio temporal de sesión.');
    }
    if (ini_set('session.save_handler', 'files') === false
        || ini_set('session.save_path', $sessionDirectory) === false
        || ini_set('session.use_cookies', '0') === false
        || ini_set('session.use_strict_mode', '0') === false) {
        throw new RuntimeException('No se pudo configurar el manejador de sesión temporal.');
    }
    session_cache_limiter('');
    session_name('CRMSECURITYTEST');

    session_id($sessionId);
    if (!session_start()) {
        throw new RuntimeException('No se pudo iniciar la sesión temporal inicial.');
    }
    $_SESSION = ['user_id' => 4242];
    SecurityPolicy::initializeSessionActivity(100);
    session_write_close();

    // This matches auth_get_current_user(): first read and close the session.
    $_SESSION = [];
    session_id($sessionId);
    if (!session_start(['read_and_close' => true])) {
        throw new RuntimeException('No se pudo reabrir la sesión temporal en modo lectura.');
    }
    $readOnlyUserId = (int) ($_SESSION['user_id'] ?? 0);
    $readOnlyActivity = (int) ($_SESSION[SecurityPolicy::SESSION_ACTIVITY_KEY] ?? 0);

    // This matches the keepalive fix: reopen, validate identity, refresh while
    // writable, close, then prove a fresh read sees the new epoch.
    $_SESSION = [];
    session_id($sessionId);
    if (!session_start()) {
        throw new RuntimeException('No se pudo bloquear la sesión temporal para el keepalive.');
    }
    $lockedUserId = (int) ($_SESSION['user_id'] ?? 0);
    if ($lockedUserId !== 4242) {
        throw new RuntimeException('La identidad no se conservó al reabrir la sesión temporal.');
    }
    SecurityPolicy::refreshDeliberateActivity(200);
    $refreshedActivity = (int) ($_SESSION[SecurityPolicy::SESSION_ACTIVITY_KEY] ?? 0);
    session_write_close();

    $_SESSION = [];
    session_id($sessionId);
    if (!session_start(['read_and_close' => true])) {
        throw new RuntimeException('No se pudo verificar la sesión temporal persistida.');
    }
    $persistedActivity = (int) ($_SESSION[SecurityPolicy::SESSION_ACTIVITY_KEY] ?? 0);
    $sessionTestPolicy = SecurityPolicy::normalize([
        SecurityPolicy::KEY_ADVANCED_ENABLED => '1',
        SecurityPolicy::KEY_IDLE_TIMEOUT_ENABLED => '1',
        SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES => '1',
        SecurityPolicy::KEY_IDLE_WARNING_SECONDS => '15',
    ]);
    $persistedState = SecurityPolicy::sessionState($sessionTestPolicy, 201);
    $sessionPersistenceOk = $readOnlyUserId === 4242
        && $readOnlyActivity === 100
        && $refreshedActivity === 200
        && $persistedActivity === 200
        && (int) ($persistedState['deadline_at'] ?? 0) === 260;
} catch (Throwable $e) {
    $sessionPersistenceOk = false;
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $_SESSION = [];
    session_id('');
    session_name($previousSessionName);
    ini_set('session.save_handler', $previousSaveHandler);
    ini_set('session.save_path', $previousSavePath);
    ini_set('session.use_cookies', $previousUseCookies);
    ini_set('session.use_strict_mode', $previousStrictMode);
    session_cache_limiter($previousCacheLimiter);
    $sessionFile = $sessionDirectory . DIRECTORY_SEPARATOR . 'sess_' . $sessionId;
    if (is_file($sessionFile)) {
        unlink($sessionFile);
    }
    if (is_dir($sessionDirectory)) {
        rmdir($sessionDirectory);
    }
}

$assert(
    $sessionPersistenceOk,
    'Una renovación tras read_and_close persiste el epoch de actividad al cerrar y reabrir una sesión de archivos.'
);

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "advanced_security_policy_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit($failures > 0 ? 1 : 0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT NOT NULL)');

$readSetting = static function (PDO $connection, string $key): ?string {
    $stmt = $connection->prepare('SELECT `value` FROM settings WHERE `key` = :key');
    $stmt->execute([':key' => $key]);
    $value = $stmt->fetchColumn();
    return $value === false ? null : (string) $value;
};

$defaults = SecurityPolicy::load($pdo);
$assert(
    (int) $defaults[SecurityPolicy::KEY_ADVANCED_ENABLED] === 0
        && (bool) $defaults['idle_timeout_active'] === false
        && (bool) $defaults['force_staff_twofa_active'] === false,
    'La política no aplicada permanece desactivada por defecto.'
);

$masterOff = SecurityPolicy::normalize([
    SecurityPolicy::KEY_ADVANCED_ENABLED => '0',
    SecurityPolicy::KEY_IDLE_TIMEOUT_ENABLED => '1',
    SecurityPolicy::KEY_FORCE_STAFF_TWOFA => '1',
    SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES => '30',
    SecurityPolicy::KEY_IDLE_WARNING_SECONDS => '60',
]);
$assert(
    (bool) $masterOff['idle_timeout_active'] === false
        && (bool) $masterOff['force_staff_twofa_active'] === false,
    'El interruptor maestro conserva valores de detalle sin hacerlos operativos.'
);

$corruptStored = SecurityPolicy::normalize([
    SecurityPolicy::KEY_ADVANCED_ENABLED => 'true',
    SecurityPolicy::KEY_IDLE_TIMEOUT_ENABLED => 'yes',
    SecurityPolicy::KEY_FORCE_STAFF_TWOFA => 'on',
    SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES => '1',
    SecurityPolicy::KEY_IDLE_WARNING_SECONDS => '300',
]);
$assert(
    (int) $corruptStored[SecurityPolicy::KEY_IDLE_WARNING_SECONDS] === 59
        && (bool) $corruptStored['idle_timeout_active'] === true,
    'Los valores persistidos corruptos se normalizan a un aviso válido dentro del plazo.'
);

$validInput = [
    SecurityPolicy::KEY_ADVANCED_ENABLED => '1',
    SecurityPolicy::KEY_IDLE_TIMEOUT_ENABLED => '1',
    SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES => '45',
    SecurityPolicy::KEY_IDLE_WARNING_SECONDS => '90',
    SecurityPolicy::KEY_FORCE_STAFF_TWOFA => '1',
];
$save = SecurityPolicy::save($pdo, $validInput);
$saved = SecurityPolicy::load($pdo);
$assert(
    ($save['ok'] ?? false) === true
        && (int) $saved[SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES] === 45
        && (int) $saved[SecurityPolicy::KEY_IDLE_WARNING_SECONDS] === 90
        && (bool) $saved['idle_timeout_active'] === true
        && (bool) $saved['force_staff_twofa_active'] === true,
    'La persistencia SQLite guarda y vuelve a cargar toda la política.'
);

$beforeInvalidSave = $readSetting($pdo, SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES);
$invalidSave = SecurityPolicy::save($pdo, [
    SecurityPolicy::KEY_ADVANCED_ENABLED => '1',
    SecurityPolicy::KEY_IDLE_TIMEOUT_ENABLED => '1',
    SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES => '0',
    SecurityPolicy::KEY_IDLE_WARNING_SECONDS => '90',
    SecurityPolicy::KEY_FORCE_STAFF_TWOFA => '0',
]);
$assert(
    ($invalidSave['ok'] ?? true) === false
        && isset(($invalidSave['errors'] ?? [])[SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES])
        && $readSetting($pdo, SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES) === $beforeInvalidSave,
    'Una validación inválida no deja una política parcialmente escrita.'
);

$pdo->exec('DELETE FROM settings');
$pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (:key, :value)')->execute([
    ':key' => SecurityPolicy::KEY_ADVANCED_ENABLED,
    ':value' => '1',
]);
$sqliteMigration = (string) file_get_contents($root . '/db/migrations/sqlite/20260802_000135_add_advanced_security_settings.sql');
$pdo->exec($sqliteMigration);
$pdo->exec($sqliteMigration);
$assert(
    $readSetting($pdo, SecurityPolicy::KEY_ADVANCED_ENABLED) === '1'
        && (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn() === 5,
    'La migración SQLite es idempotente y conserva valores existentes.'
);

$mysqlMigration = (string) file_get_contents($root . '/db/migrations/mysql/20260802_000135_add_advanced_security_settings.sql');
$assert(
    str_contains($sqliteMigration, 'INSERT OR IGNORE')
        && str_contains($mysqlMigration, 'INSERT IGNORE')
        && str_contains(SecurityPolicy::persistenceSqlForDriver('sqlite'), 'ON CONFLICT')
        && str_contains(SecurityPolicy::persistenceSqlForDriver('mysql'), 'ON DUPLICATE KEY UPDATE'),
    'Las rutas de migración y upsert cubren SQLite y MySQL.'
);

$activePolicy = SecurityPolicy::normalize([
    SecurityPolicy::KEY_ADVANCED_ENABLED => '1',
    SecurityPolicy::KEY_IDLE_TIMEOUT_ENABLED => '1',
    SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES => '1',
    SecurityPolicy::KEY_IDLE_WARNING_SECONDS => '15',
]);
$_SESSION = [];
$missingState = SecurityPolicy::sessionState($activePolicy, 100);
SecurityPolicy::initializeSessionActivity(100);
$liveState = SecurityPolicy::sessionState($activePolicy, 159);
$expiredState = SecurityPolicy::sessionState($activePolicy, 160);
SecurityPolicy::refreshDeliberateActivity(200);
$refreshedState = SecurityPolicy::sessionState($activePolicy, 201);
$assert(
    ($missingState['expired'] ?? false) === true
        && ($missingState['missing_activity'] ?? false) === true
        && ($liveState['expired'] ?? true) === false
        && ($expiredState['expired'] ?? false) === true
        && (int) ($refreshedState['deadline_at'] ?? 0) === 260,
    'Una sesión heredada sin marca vence; el servidor solo mueve el límite con actividad deliberada.'
);

$assert(
    SecurityPolicy::hasConfirmedTwofa([
        'twofa_enabled' => 1,
        'twofa_secret' => 'SECRET',
        'twofa_confirmed_at' => '2026-08-02 10:00:00',
    ])
        && !SecurityPolicy::hasConfirmedTwofa([
            'twofa_enabled' => 1,
            'twofa_secret' => 'SECRET',
            'twofa_confirmed_at' => null,
        ]),
    'La obligatoriedad 2FA distingue una inscripción confirmada de una incompleta.'
);

echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
