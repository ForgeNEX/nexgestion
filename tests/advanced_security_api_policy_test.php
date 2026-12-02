<?php

declare(strict_types=1);

namespace App\Api {
    final class StaffApiTestResponse extends \RuntimeException
    {
        public function __construct(string $message, public int $status, public string $errorCode = '')
        {
            parent::__construct($message);
        }
    }

    final class StaffApiTestCache
    {
        /** @var array<string, array<string, mixed>> */
        private array $entries = [];

        /** @param array<string, mixed> $value */
        public function set(string $key, array $value, int $ttl): void
        {
            $this->entries[$key] = $value;
        }

        /** @return array<string, mixed>|null */
        public function get(string $key, $default = null)
        {
            return $this->entries[$key] ?? $default;
        }

        public function delete(string $key): void
        {
            unset($this->entries[$key]);
        }

        public function count(): int
        {
            return count($this->entries);
        }

        public function clear(): void
        {
            $this->entries = [];
        }
    }

    function app_cache(): StaffApiTestCache
    {
        static $cache = null;
        if (!$cache instanceof StaffApiTestCache) {
            $cache = new StaffApiTestCache();
        }
        return $cache;
    }

    final class Response
    {
        public static function validation(string $message, array $errors = []): void
        {
            throw new StaffApiTestResponse($message, 422, 'validation_error');
        }

        public static function error(string $message, int $status = 400, array $errors = [], ?string $errorCode = null): void
        {
            throw new StaffApiTestResponse($message, $status, (string) $errorCode);
        }

        public static function unauthorized(string $message = 'No autorizado'): void
        {
            throw new StaffApiTestResponse($message, 401, 'unauthorized');
        }

        public static function forbidden(string $message = 'Acceso denegado'): void
        {
            throw new StaffApiTestResponse($message, 403, 'forbidden');
        }
    }
}

namespace App\Security {
    final class TwoFactorAuth
    {
        public static function verifyTotp(string $secret, string $otp): bool
        {
            return $secret !== '' && $otp === '123456';
        }
    }
}

namespace {

$root = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once $root . '/src/Security/SecurityPolicy.php';
require_once $root . '/api/StaffSession.php';

use App\Api\StaffSession;
use App\Security\SecurityPolicy;

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "advanced_security_api_policy_test requires pdo_sqlite.\n");
    exit(1);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE settings (`key` TEXT PRIMARY KEY, `value` TEXT NOT NULL)');
$pdo->exec(
    'CREATE TABLE users ('
    . 'id INTEGER PRIMARY KEY, group_id INTEGER, name TEXT, email TEXT, password_hash TEXT, status TEXT, '
    . 'avatar_style TEXT, avatar_seed TEXT, twofa_enabled INTEGER, twofa_secret TEXT, twofa_confirmed_at TEXT'
    . ')'
);
$staffPasswordHash = password_hash('not-used-by-this-cache-test', PASSWORD_DEFAULT);
$pdo->prepare(
    'INSERT INTO users (id, group_id, name, email, password_hash, status, avatar_style, avatar_seed, twofa_enabled, twofa_secret, twofa_confirmed_at) '
    . 'VALUES (1, 17, :name, :email, :password_hash, :status, \'\', \'\', 0, \'\', NULL)'
)->execute([
    ':name' => 'Staff API',
    ':email' => 'staff@example.test',
    ':password_hash' => $staffPasswordHash,
    ':status' => 'active',
]);

$setPolicy = static function (PDO $connection, bool $advancedEnabled, bool $forceTwofa): void {
    SecurityPolicy::persist($connection, [
        SecurityPolicy::KEY_ADVANCED_ENABLED => $advancedEnabled ? 1 : 0,
        SecurityPolicy::KEY_IDLE_TIMEOUT_ENABLED => 0,
        SecurityPolicy::KEY_IDLE_TIMEOUT_MINUTES => 30,
        SecurityPolicy::KEY_IDLE_WARNING_SECONDS => 60,
        SecurityPolicy::KEY_FORCE_STAFF_TWOFA => $forceTwofa ? 1 : 0,
    ]);
};

// This represents a token payload already stored in the staff-token cache. Its
// deliberately stale claims prove that request-time validation supplies the
// current database identity instead of trusting the cache as authorization.
// The password fingerprint is part of the contract since 86136cb, so it is
// kept current on purpose: this payload measures identity resolution, and the
// binding itself is measured by its own assertion below.
$cachedTokenPayload = [
    'user_id' => 1,
    'group_id' => 999,
    'name' => 'Stale token name',
    'email' => 'stale@example.test',
    'password_fingerprint' => hash('sha256', $staffPasswordHash),
    'issued_at' => 100,
    'expires_at' => 9999999999,
];

$cache = \App\Api\app_cache();
$putCachedBearer = static function (string $token, array $payload) use ($cache): void {
    $cache->set('api_staff_session:' . hash('sha256', $token), $payload, 43200);
};
$requireBearer = static function (PDO $connection, string $token): array {
    unset($_SERVER['HTTP_X_STAFF_TOKEN'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
    try {
        return ['session' => StaffSession::requireUser($connection, [])];
    } catch (\App\Api\StaffApiTestResponse $response) {
        return ['response' => $response];
    }
};

$cache->clear();
$setPolicy($pdo, false, true);
$issuedWhileDisabled = StaffSession::login($pdo, [], 'staff@example.test', 'not-used-by-this-cache-test');
$issuedToken = (string) ($issuedWhileDisabled['access_token'] ?? '');
$assert(
    str_starts_with($issuedToken, 'stf_') && $cache->count() === 1,
    'Con la política desactivada, login staff emite y guarda un token bearer.'
);

$staleBearer = 'stf_stale-cache-claims';
$putCachedBearer($staleBearer, $cachedTokenPayload);
$disabled = $requireBearer($pdo, $staleBearer);
$assert(
    isset($disabled['session'])
        && (int) (($disabled['session']['group_id'] ?? 0)) === 17
        && ($disabled['session']['email'] ?? '') === 'staff@example.test',
    'La política desactivada permite el token cacheado y resuelve identidad y grupo actuales desde SQLite.'
);

// The cache only proves possession: a payload whose password fingerprint no
// longer matches the stored hash is revoked and evicted, so a remote password
// change kills every bearer it had issued.
$cacheCountBeforeStalePassword = $cache->count();
$stalePasswordBearer = 'stf_stale-password-fingerprint';
$putCachedBearer($stalePasswordBearer, array_merge($cachedTokenPayload, [
    'password_fingerprint' => hash('sha256', 'a-previous-password-hash'),
]));
$stalePassword = $requireBearer($pdo, $stalePasswordBearer);
$assert(
    ($stalePassword['response'] ?? null) instanceof \App\Api\StaffApiTestResponse
        && $stalePassword['response']->errorCode === 'unauthorized'
        && $cache->count() === $cacheCountBeforeStalePassword,
    'Un token cacheado deja de ser válido si cambia la contraseña que lo originó.'
);

// The same pre-existing cached payload must be denied immediately after the
// mandatory-2FA policy is activated for a user with an incomplete factor.
$setPolicy($pdo, true, true);
$blockedLogin = null;
try {
    StaffSession::login($pdo, [], 'staff@example.test', 'not-used-by-this-cache-test');
} catch (\App\Api\StaffApiTestResponse $response) {
    $blockedLogin = $response;
}
$assert(
    $blockedLogin instanceof \App\Api\StaffApiTestResponse
        && $blockedLogin->status === 401
        && $blockedLogin->errorCode === 'two_factor_enrollment_required'
        && $cache->count() === 2,
    '2FA obligatorio rechaza el login incompleto antes de emitir o guardar otro token.'
);

$previousBearerBlocked = $requireBearer($pdo, $issuedToken);
$assert(
    ($previousBearerBlocked['response'] ?? null) instanceof \App\Api\StaffApiTestResponse
        && $previousBearerBlocked['response']->errorCode === 'two_factor_enrollment_required'
        && $cache->count() === 1,
    'Al activar 2FA obligatorio, requireUser bloquea y revoca el bearer previamente cacheado.'
);

$pdo->exec("UPDATE users SET twofa_enabled = 1, twofa_secret = 'JBSWY3DPEHPK3PXP', twofa_confirmed_at = '2026-08-02 12:00:00' WHERE id = 1");
$missingOtp = null;
try {
    StaffSession::login($pdo, [], 'staff@example.test', 'not-used-by-this-cache-test');
} catch (\App\Api\StaffApiTestResponse $response) {
    $missingOtp = $response;
}
$confirmedLogin = StaffSession::login($pdo, [], 'staff@example.test', 'not-used-by-this-cache-test', '123456');
$confirmedToken = (string) ($confirmedLogin['access_token'] ?? '');
$confirmedSession = $requireBearer($pdo, $confirmedToken);
$assert(
    $missingOtp instanceof \App\Api\StaffApiTestResponse
        && $missingOtp->errorCode === 'two_factor_required'
        && str_starts_with($confirmedToken, 'stf_')
        && isset($confirmedSession['session']),
    'Con 2FA confirmado, el OTP sigue siendo obligatorio y después permite el bearer staff.'
);

$pdo->exec("UPDATE users SET status = 'inactive' WHERE id = 1");
$inactive = $requireBearer($pdo, $confirmedToken);
$assert(
    ($inactive['response'] ?? null) instanceof \App\Api\StaffApiTestResponse
        && $inactive['response']->errorCode === 'unauthorized'
        && $cache->count() === 1,
    'Un token cacheado deja de ser válido si la cuenta staff se desactiva.'
);

$pdo->exec("UPDATE users SET status = 'active', group_id = 17 WHERE id = 1");
$groupToken = (string) (StaffSession::login($pdo, [], 'staff@example.test', 'not-used-by-this-cache-test', '123456')['access_token'] ?? '');
$pdo->exec('UPDATE users SET group_id = 0 WHERE id = 1');
$missingGroup = $requireBearer($pdo, $groupToken);
$assert(
    ($missingGroup['response'] ?? null) instanceof \App\Api\StaffApiTestResponse
        && $missingGroup['response']->errorCode === 'unauthorized',
    'Un token cacheado deja de ser válido si la cuenta pierde su grupo.'
);

$pdo->exec('UPDATE users SET group_id = 17 WHERE id = 1');
$deletedUserToken = (string) (StaffSession::login($pdo, [], 'staff@example.test', 'not-used-by-this-cache-test', '123456')['access_token'] ?? '');
$pdo->exec('DELETE FROM users WHERE id = 1');
$missingUser = $requireBearer($pdo, $deletedUserToken);
$assert(
    ($missingUser['response'] ?? null) instanceof \App\Api\StaffApiTestResponse
        && $missingUser['response']->errorCode === 'unauthorized',
    'Un token cacheado deja de ser válido si su usuario ya no existe.'
);

$source = (string) file_get_contents($root . '/api/StaffSession.php');
$resourceFiles = [
    'api/resources/StaffResource.php',
    'api/resources/StaffModulesResource.php',
    'api/resources/FiscalInvoicesResource.php',
    'api/resources/ExpensesResource.php',
    'api/resources/FinanceComposerResource.php',
];
$updatedCallCount = 0;
$legacyCallCount = 0;
$totalCallCount = 0;
foreach ($resourceFiles as $resourceFile) {
    $resource = (string) file_get_contents($root . '/' . $resourceFile);
    $updatedCallCount += preg_match_all('/StaffSession::requireUser\(\$this->pdo, \$this->apiKey\)/', $resource);
    $legacyCallCount += preg_match_all('/StaffSession::requireUser\(\$this->apiKey\)/', $resource);
    $totalCallCount += preg_match_all('/StaffSession::requireUser\(/', $resource);
}
$assert(
    str_contains($source, 'public static function requireUser(PDO $pdo, array $apiKey): array')
        && str_contains($source, 'validateCachedSession($pdo, $session)')
        && str_contains($source, 'private static function validateCachedSession(PDO $pdo, array $session): array')
        && str_contains($source, 'twofa_confirmed_at')
        && str_contains($source, 'two_factor_enrollment_required')
        // Every staff call site must hand over an explicit PDO. The floor is
        // the 60 routes this contract landed with, so the guard cannot be
        // satisfied by deleting call sites, and the equality catches any new
        // signature, not only the known legacy spelling.
        && $updatedCallCount === $totalCallCount
        && $updatedCallCount >= 60
        && $legacyCallCount === 0,
    'Las rutas staff pasan PDO explícito y requieren la validación actual antes de usar claims cacheados.'
);

echo 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
}
