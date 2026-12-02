<?php
declare(strict_types=1);

namespace App\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use InvalidArgumentException;
use League\OAuth2\Client\Provider\GenericProvider;
use PDO;
use RuntimeException;

/** ForgeNEX OIDC: OAuth2/PKCE via League, verified ID token via Firebase JWT. */
final class ForgeNexSso
{
    public const ISSUER = 'https://panel.forgenex.com';
    public const PROVIDER = 'forgenex';

    public static function tenantDomain(string $value): string
    {
        $domain = strtolower(trim($value));
        if (strlen($domain) > 253 || preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain) !== 1) {
            throw new InvalidArgumentException('TENANT_DOMAIN no es un dominio válido para SSO.');
        }
        return $domain;
    }

    public static function redirectUri(string $domain): string
    {
        return 'https://' . self::tenantDomain($domain) . '/auth/forgenex/callback';
    }

    /** @param array<string,mixed>|null $pending @return array<string,mixed> */
    public static function validPending(?array $pending, mixed $state, mixed $code, mixed $iss): array
    {
        if (!is_array($pending) || !is_string($state) || !is_string($code) || $code === ''
            || strlen($code) > 2048 || !is_string($pending['state'] ?? null) || $pending['state'] === ''
            || !hash_equals($pending['state'], $state)
            || (int) ($pending['until'] ?? 0) < time()
            || !is_string($pending['code_verifier'] ?? null) || $pending['code_verifier'] === ''
            || !is_string($pending['nonce'] ?? null) || $pending['nonce'] === ''
            || ($iss !== null && $iss !== self::ISSUER)) {
            throw new InvalidArgumentException('Estado OIDC inválido o caducado.');
        }
        return $pending;
    }

    /** @return array<string,mixed> */
    public static function discovery(string $issuer = self::ISSUER): array
    {
        $issuer = rtrim($issuer, '/');
        if ($issuer !== self::ISSUER) {
            throw new InvalidArgumentException('Emisor ForgeNEX no autorizado.');
        }
        $response = (new Client(['timeout' => 8, 'allow_redirects' => false]))
            ->get($issuer . '/.well-known/openid-configuration');
        $metadata = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($metadata) || ($metadata['issuer'] ?? null) !== $issuer) {
            throw new RuntimeException('Metadatos OIDC no válidos.');
        }
        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri'] as $key) {
            $url = (string) ($metadata[$key] ?? '');
            if (!str_starts_with($url, $issuer . '/')) {
                throw new RuntimeException('Endpoint OIDC fuera del emisor.');
            }
        }
        if (!in_array('ES256', (array) ($metadata['id_token_signing_alg_values_supported'] ?? []), true)
            || !in_array('S256', (array) ($metadata['code_challenge_methods_supported'] ?? []), true)
            || !in_array('none', (array) ($metadata['token_endpoint_auth_methods_supported'] ?? []), true)) {
            throw new RuntimeException('El proveedor no anuncia el contrato OIDC requerido.');
        }
        return $metadata;
    }

    /** @param array<string,mixed> $metadata */
    public static function provider(array $metadata, string $domain): GenericProvider
    {
        return new ForgeNexPublicProvider([
            'clientId' => self::tenantDomain($domain),
            'clientSecret' => '',
            'redirectUri' => self::redirectUri($domain),
            'urlAuthorize' => $metadata['authorization_endpoint'],
            'urlAccessToken' => $metadata['token_endpoint'],
            'urlResourceOwnerDetails' => $metadata['userinfo_endpoint'],
            'scopeSeparator' => ' ',
            'pkceMethod' => 'S256',
        ]);
    }

    /** @return array<string,mixed> */
    public static function jwks(string $uri): array
    {
        if (!str_starts_with($uri, self::ISSUER . '/')) {
            throw new InvalidArgumentException('JWKS fuera del emisor.');
        }
        $response = (new Client(['timeout' => 8, 'allow_redirects' => false]))->get($uri);
        $keys = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($keys) || !is_array($keys['keys'] ?? null) || $keys['keys'] === []) {
            throw new RuntimeException('JWKS inválida.');
        }
        return $keys;
    }

    /** @param array<string,mixed> $jwks @return array<string,mixed> */
    public static function verifiedClaims(string $idToken, array $jwks, string $domain, string $nonce): array
    {
        if ($idToken === '' || $nonce === '') {
            throw new InvalidArgumentException('Token o nonce ausente.');
        }
        $header = new \stdClass();
        $claims = JWT::decode($idToken, JWK::parseKeySet($jwks, 'ES256'), $header);
        if (($header->alg ?? null) !== 'ES256'
            || ($claims->iss ?? null) !== self::ISSUER
            || ($claims->aud ?? null) !== self::tenantDomain($domain)
            || !isset($claims->exp) || !is_int($claims->exp) || $claims->exp <= time()
            || !isset($claims->nonce) || !is_string($claims->nonce) || !hash_equals($nonce, $claims->nonce)
            || ($claims->forgenex_tenant ?? null) !== $domain) {
            throw new RuntimeException('El token no corresponde a este tenant o sesión.');
        }
        $identity = (array) $claims;
        self::assertIdentity($identity);
        return $identity;
    }

    /** @param array<string,mixed> $identity */
    public static function assertIdentity(array $identity): void
    {
        $sub = $identity['sub'] ?? null;
        $email = $identity['email'] ?? null;
        if (!is_string($sub) || $sub === '' || strlen($sub) > 255
            || !is_string($email) || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($identity['email_verified'] ?? null) !== true
            || !in_array($identity['forgenex_role'] ?? null, ['owner', 'partner', 'admin'], true)) {
            throw new InvalidArgumentException('Identidad ForgeNEX incompleta o sin correo verificado.');
        }
    }

    /** @param array<string,mixed> $identity @return array<string,mixed> */
    public static function linkStaff(PDO $pdo, array $identity): array
    {
        self::assertIdentity($identity);
        $subject = (string) $identity['sub'];
        $email = strtolower((string) $identity['email']);
        $name = trim((string) ($identity['name'] ?? '')) ?: $email;
        $name = mb_substr($name, 0, 180);

        $pdo->beginTransaction();
        try {
            $groupStmt = $pdo->query("SELECT id FROM groups WHERE LOWER(TRIM(name)) IN ('administrador', 'admin', 'administrator') ORDER BY id ASC");
            $adminGroupIds = array_map('intval', $groupStmt?->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $adminGroupId = $adminGroupIds[0] ?? 0;
            if ($adminGroupId <= 0) {
                throw new RuntimeException('No existe el grupo administrador del tenant.');
            }

            $linkStmt = $pdo->prepare('SELECT local_id FROM auth_external_identities WHERE provider = :provider AND audience = :audience AND subject = :subject LIMIT 1');
            $linkStmt->execute([':provider' => self::PROVIDER, ':audience' => 'staff', ':subject' => $subject]);
            $linkedId = (int) ($linkStmt->fetchColumn() ?: 0);
            if ($linkedId > 0) {
                $userStmt = $pdo->prepare('SELECT id, group_id, name, email, status FROM users WHERE id = :id LIMIT 1');
                $userStmt->execute([':id' => $linkedId]);
            } else {
                $userStmt = $pdo->prepare('SELECT id, group_id, name, email, status FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1');
                $userStmt->execute([':email' => $email]);
            }
            $user = $userStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($user && $linkedId === 0) {
                $otherLink = $pdo->prepare('SELECT subject FROM auth_external_identities WHERE provider = :provider AND audience = :audience AND local_id = :local_id LIMIT 1');
                $otherLink->execute([':provider' => self::PROVIDER, ':audience' => 'staff', ':local_id' => $user['id']]);
                if ($otherLink->fetchColumn() !== false) {
                    throw new RuntimeException('Esta cuenta ya tiene otra identidad ForgeNEX vinculada.');
                }
            }
            if ($user && (($user['status'] ?? '') !== 'active' || !in_array((int) ($user['group_id'] ?? 0), $adminGroupIds, true))) {
                throw new RuntimeException('La cuenta local no es administradora activa.');
            }
            if (!$user && $linkedId > 0) {
                throw new RuntimeException('El vínculo ForgeNEX apunta a una cuenta inexistente.');
            }
            if (!$user) {
                $create = $pdo->prepare('INSERT INTO users (group_id, name, email, password_hash, status, forgenex_sso_only) VALUES (:group_id, :name, :email, :password_hash, :status, 1)');
                $create->execute([
                    ':group_id' => $adminGroupId,
                    ':name' => $name,
                    ':email' => $email,
                    ':password_hash' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                    ':status' => 'active',
                ]);
                $user = ['id' => (int) $pdo->lastInsertId(), 'group_id' => $adminGroupId, 'name' => $name, 'email' => $email, 'status' => 'active'];
            }
            if ($linkedId === 0) {
                $link = $pdo->prepare('INSERT INTO auth_external_identities (provider, subject, audience, local_id, email_snapshot, created_at, updated_at) VALUES (:provider, :subject, :audience, :local_id, :email, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
                $link->execute([':provider' => self::PROVIDER, ':subject' => $subject, ':audience' => 'staff', ':local_id' => $user['id'], ':email' => $email]);
            }
            $pdo->commit();
            return $user;
        } catch (\Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }
}

/** Public OIDC client: token request has client_id and PKCE, never client_secret. */
final class ForgeNexPublicProvider extends GenericProvider
{
    protected function getAccessTokenRequest(array $params)
    {
        unset($params['client_secret']);
        return parent::getAccessTokenRequest($params);
    }
}
