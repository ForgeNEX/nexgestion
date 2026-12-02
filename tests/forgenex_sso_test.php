<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Auth\ForgeNexSso;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$rejects = static function (callable $action, string $message) use ($check): void {
    try {
        $action();
    } catch (Throwable) {
        return;
    }
    $check(false, $message);
};

$metadata = [
    'authorization_endpoint' => 'https://panel.forgenex.com/oidc/authorize',
    'token_endpoint' => 'https://panel.forgenex.com/api/oidc/token',
    'userinfo_endpoint' => 'https://panel.forgenex.com/api/oidc/userinfo',
];
$provider = ForgeNexSso::provider($metadata, 'demo.nexgestion.es');
$url = $provider->getAuthorizationUrl(['scope' => ['openid', 'email', 'profile'], 'nonce' => 'nonce-test']);
parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
$check(($query['client_id'] ?? '') === 'demo.nexgestion.es', 'client_id debe ser TENANT_DOMAIN.');
$check(($query['redirect_uri'] ?? '') === 'https://demo.nexgestion.es/auth/forgenex/callback', 'Callback exacto.');
$check(($query['scope'] ?? '') === 'openid email profile', 'Scopes OIDC separados por espacios.');
$check(($query['code_challenge_method'] ?? '') === 'S256' && strlen((string) ($query['code_challenge'] ?? '')) > 40, 'PKCE S256 obligatorio.');
$check(($query['nonce'] ?? '') === 'nonce-test' && $provider->getPkceCode() !== '', 'Nonce y verifier disponibles en servidor.');
$rejects(static fn () => ForgeNexSso::tenantDomain('https://evil.example/path'), 'No aceptar URL como dominio.');
$pending = ['state' => 'safe-state', 'nonce' => 'safe-nonce', 'code_verifier' => str_repeat('a', 64), 'until' => time() + 600];
$check(ForgeNexSso::validPending($pending, 'safe-state', 'code', ForgeNexSso::ISSUER) === $pending, 'Callback válido.');
$rejects(static fn () => ForgeNexSso::validPending($pending, 'tampered', 'code', ForgeNexSso::ISSUER), 'Rechazar state alterado.');
$rejects(static fn () => ForgeNexSso::validPending($pending, 'safe-state', 'code', 'https://evil.example'), 'Rechazar emisor de callback distinto.');
$rejects(static fn () => ForgeNexSso::validPending(array_merge($pending, ['until' => time() - 1]), 'safe-state', 'code', null), 'Rechazar callback caducado.');

$history = [];
$mock = new MockHandler([new Response(200, ['Content-Type' => 'application/json'], '{"access_token":"opaque","token_type":"Bearer","id_token":"test"}')]);
$stack = HandlerStack::create($mock);
$stack->push(Middleware::history($history));
$provider->setHttpClient(new Client(['handler' => $stack]));
$provider->getAccessToken('authorization_code', ['code' => 'sample-code']);
parse_str((string) $history[0]['request']->getBody(), $tokenBody);
$check(($tokenBody['client_id'] ?? '') === 'demo.nexgestion.es', 'Canje con cliente público.');
$check(($tokenBody['code_verifier'] ?? '') === $provider->getPkceCode(), 'Canje con el verifier del inicio.');
$check(!array_key_exists('client_secret', $tokenBody), 'El canje no debe enviar client_secret.');

$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$check($key !== false, 'La prueba necesita OpenSSL EC.');
openssl_pkey_export($key, $privatePem);
$details = openssl_pkey_get_details($key);
$b64 = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
$jwks = ['keys' => [[
    'kty' => 'EC', 'crv' => 'P-256', 'alg' => 'ES256', 'use' => 'sig', 'kid' => 'test-key',
    'x' => $b64($details['ec']['x']), 'y' => $b64($details['ec']['y']),
]]];
$claims = [
    'iss' => ForgeNexSso::ISSUER,
    'aud' => 'demo.nexgestion.es',
    'sub' => 'subject-1',
    'email' => 'owner@example.test',
    'email_verified' => true,
    'name' => 'Dueña',
    'forgenex_role' => 'owner',
    'forgenex_tenant' => 'demo.nexgestion.es',
    'nonce' => 'nonce-test',
    'iat' => time(),
    'exp' => time() + 300,
];
$jwt = JWT::encode($claims, $privatePem, 'ES256', 'test-key');
$verified = ForgeNexSso::verifiedClaims($jwt, $jwks, 'demo.nexgestion.es', 'nonce-test');
$check($verified['sub'] === 'subject-1', 'Firma ES256 y claims válidos.');
$tampered = $jwt;
$tampered[strlen($tampered) - 2] = $tampered[strlen($tampered) - 2] === 'A' ? 'B' : 'A';
$rejects(static fn () => ForgeNexSso::verifiedClaims($tampered, $jwks, 'demo.nexgestion.es', 'nonce-test'), 'Rechazar firma alterada.');
$rejects(static fn () => ForgeNexSso::verifiedClaims($jwt, $jwks, 'demo.nexgestion.es', 'other-nonce'), 'Rechazar nonce incorrecto.');
$rejects(static fn () => ForgeNexSso::verifiedClaims($jwt, $jwks, 'other.nexgestion.es', 'nonce-test'), 'Rechazar tenant incorrecto.');
$rejects(static fn () => ForgeNexSso::assertIdentity(['sub' => 'x', 'email' => 'x@example.test', 'email_verified' => false, 'forgenex_role' => 'admin']), 'Rechazar correo sin verificar.');

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "forgenex_sso_test: token OK; SQLite SKIPPED\n";
    exit(0);
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'active\')');
$pdo->exec((string) file_get_contents(dirname(__DIR__) . '/db/migrations/sqlite/20260924_000002_forgenex_sso_only.sql'));
$pdo->exec('CREATE TABLE auth_external_identities (id INTEGER PRIMARY KEY AUTOINCREMENT, provider TEXT NOT NULL, subject TEXT NOT NULL, audience TEXT NOT NULL, local_id INTEGER NOT NULL, email_snapshot TEXT, linked_by_user_id INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(provider, subject, audience))');
$pdo->exec("INSERT INTO groups (id,name) VALUES (1,'Administrador'),(2,'Empleado')");
$pdo->exec("INSERT INTO users (id,group_id,name,email,password_hash) VALUES (1,1,'Dueña','owner@example.test','local-hash'),(2,2,'Empleado','staff@example.test','local-hash')");
$owner = ForgeNexSso::linkStaff($pdo, $verified);
$check((int) $owner['id'] === 1, 'Primer acceso enlaza por correo verificado existente.');
$changedEmail = $verified;
$changedEmail['email'] = 'new@example.test';
$check((int) ForgeNexSso::linkStaff($pdo, $changedEmail)['id'] === 1, 'Accesos posteriores enlazan por sub aunque cambie el correo.');
$anotherSubject = $verified;
$anotherSubject['sub'] = 'subject-2';
$rejects(static fn () => ForgeNexSso::linkStaff($pdo, $anotherSubject), 'No enlazar otra identidad al mismo usuario por correo.');
$newAdmin = $verified;
$newAdmin['sub'] = 'support-1';
$newAdmin['email'] = 'support@example.test';
$newAdmin['forgenex_role'] = 'admin';
$support = ForgeNexSso::linkStaff($pdo, $newAdmin);
$check((int) $support['group_id'] === 1 && (int) $pdo->query("SELECT forgenex_sso_only FROM users WHERE email='support@example.test'")->fetchColumn() === 1, 'Soporte nuevo usa cuenta administradora solo SSO.');
$employee = $verified;
$employee['sub'] = 'staff-1';
$employee['email'] = 'staff@example.test';
$rejects(static fn () => ForgeNexSso::linkStaff($pdo, $employee), 'No elevar un empleado local por coincidencia de correo.');
echo "forgenex_sso_test: OK\n";
