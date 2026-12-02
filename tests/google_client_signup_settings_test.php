<?php

declare(strict_types=1);

$root = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $root . '/src/Auth/GoogleIdentity.php';

use App\Auth\GoogleIdentity;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "google_client_signup_settings_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT NOT NULL)');

$assert(
    GoogleIdentity::clientSignupEnabled($pdo) === false,
    'El alta pública con Google queda desactivada cuando el tenant no tiene la opción configurada.'
);

$pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (:key, :value)')
    ->execute([':key' => 'google_client_signup_enabled', ':value' => '1']);
$assert(
    GoogleIdentity::clientSignupEnabled($pdo) === true,
    'El alta pública con Google se habilita sólo mediante la configuración persistida del tenant.'
);

$pdo->prepare('UPDATE settings SET `value` = :value WHERE `key` = :key')
    ->execute([':key' => 'google_client_signup_enabled', ':value' => '0']);
$assert(
    GoogleIdentity::clientSignupEnabled($pdo) === false,
    'Desmarcar la opción vuelve a bloquear la autocreación de clientes.'
);

$action = (string) file_get_contents($root . '/actions/configuracion/save_general.php');
$view = (string) file_get_contents($root . '/views/configuracion_general.php');
$auth = (string) file_get_contents($root . '/google_auth.php');
$identity = (string) file_get_contents($root . '/src/Auth/GoogleIdentity.php');
$assert(
    str_contains($action, "'google_client_signup_enabled' => \$googleClientSignupEnabled")
        && str_contains($view, 'name="google_client_signup_enabled"')
        && str_contains($auth, 'GoogleIdentity::clientSignupEnabled($pdo)')
        && !str_contains($identity, 'GOOGLE_CLIENT_SIGNUP_ENABLED'),
    'La UI, el guardado y el login usan la misma configuración del tenant, sin fallback de entorno.'
);

$assert(
    str_contains($auth, 'function render_google_auth_error(')
        && str_contains($auth, 'class="google-auth-card"')
        && str_contains($auth, "'Entrar con contraseña'")
        && str_contains($auth, "'Volver a portada'")
        && !str_contains($auth, "exit('Esta cuenta Google no está vinculada a un usuario interno."),
    'El staff sin vínculo Google recibe una pantalla 403 del CRM con tarjeta y navegación segura, no texto plano.'
);

exit($failures > 0 ? 1 : 0);
