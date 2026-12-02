<?php
declare(strict_types=1);

define('HOSPITALITY_OPS_TESTING', true);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;

$sql = (string) file_get_contents(__DIR__ . '/../db/install.sqlite.sql');
foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $statement) {
    $statement = trim($statement);
    if ($statement !== '') {
        try {
            $pdo->exec($statement);
        } catch (Throwable $e) {
            if (!str_contains(strtolower($e->getMessage()), 'duplicate column')) {
                throw $e;
            }
        }
    }
}

require_once __DIR__ . '/../lib.php';

$plainPassword = 'ttlock-test-password';
$legacyHash = '0123456789abcdef0123456789abcdef';
if (hos_ttlock_normalize_password_md5($plainPassword) !== md5($plainPassword)) {
    throw new RuntimeException('La contraseña normal no se convirtió a MD5.');
}
if (hos_ttlock_normalize_password_md5($legacyHash) !== $legacyHash) {
    throw new RuntimeException('El MD5 legado no se conservó.');
}
if (hos_ttlock_api_base_url() !== 'https://euapi.ttlock.com') {
    throw new RuntimeException('TTLock no está configurado contra el endpoint europeo oficial.');
}
$safeError = hos_ttlock_response_error([
    'status' => 401,
    'body' => json_encode(['errmsg' => 'Credenciales no válidas']),
    'error' => '',
], 'Fallo TTLock');
if (!str_contains($safeError, 'Credenciales no válidas') || !str_contains($safeError, 'HTTP 401')) {
    throw new RuntimeException('Los errores remotos TTLock no conservan un diagnóstico seguro.');
}
if (!str_contains(hos_ttlock_operational_error('The Device is not connected to any Gateway.'), 'Vincúlala desde la app TTLock')) {
    throw new RuntimeException('El fallo de gateway TTLock no ofrece una recuperación comprensible.');
}

hos_set_setting($pdo, 'hospitality_ops_ttlock_client_id', 'client-test');
hos_set_setting($pdo, 'hospitality_ops_ttlock_client_secret', app_secret_encrypt_string('secret-test'));
hos_set_setting($pdo, 'hospitality_ops_ttlock_username', 'user-test');
hos_set_setting($pdo, 'hospitality_ops_ttlock_password_md5', app_secret_encrypt_string(md5($plainPassword)));
hos_set_setting($pdo, 'hospitality_ops_ttlock_access_token', app_secret_encrypt_string('token-test'));
hos_set_setting($pdo, 'hospitality_ops_ttlock_expires_at', (string) (time() + 3600));

$before = hos_ttlock_settings($pdo);
$GLOBALS['hospitality_ops_ttlock_api_mock'] = static function (string $path, array $params): array {
    if ($path !== '/v3/lock/list') {
        throw new RuntimeException('Ruta TTLock no simulada: ' . $path);
    }
    return ['ok' => true, 'data' => ['list' => [['lockId' => 101], ['lockId' => 102]]]];
};

$test = hos_ttlock_test_connection($pdo);
if (($test['ok'] ?? false) !== true || !str_contains((string) ($test['message'] ?? ''), '2')) {
    throw new RuntimeException('La prueba TTLock no validó la configuración persistida.');
}
$after = hos_ttlock_settings($pdo);
if ($before['client_id'] !== $after['client_id'] || $before['username'] !== $after['username'] || $before['password_md5'] !== $after['password_md5']) {
    throw new RuntimeException('Probar conexión modificó la configuración persistida.');
}

echo "hospitality_ops_ttlock_settings_contract_test: OK\n";
