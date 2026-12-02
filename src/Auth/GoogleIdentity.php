<?php
declare(strict_types=1);

namespace App\Auth;

use PDO;
use Throwable;

final class GoogleIdentity
{
    public const PROVIDER = 'google';

    /** @param array<string,mixed> $identity */
    public static function valid(array $identity): bool
    {
        return trim((string) ($identity['sub'] ?? '')) !== ''
            && filter_var(trim((string) ($identity['email'] ?? '')), FILTER_VALIDATE_EMAIL)
            && !empty($identity['email_verified']);
    }

    /** @return array<string,mixed>|null */
    public static function find(PDO $pdo, string $audience, string $subject): ?array
    {
        $stmt = $pdo->prepare('SELECT local_id, email_snapshot FROM auth_external_identities WHERE provider = :provider AND audience = :audience AND subject = :subject LIMIT 1');
        $stmt->execute([':provider' => self::PROVIDER, ':audience' => $audience, ':subject' => $subject]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function link(PDO $pdo, string $audience, int $localId, array $identity, ?int $linkedByUserId = null): array
    {
        if (!in_array($audience, ['staff', 'client'], true) || $localId <= 0 || !self::valid($identity)) {
            return ['ok' => false, 'error' => 'Identidad Google inválida.'];
        }
        $subject = trim((string) $identity['sub']);
        $email = strtolower(trim((string) $identity['email']));
        try {
            $existing = self::find($pdo, $audience, $subject);
            if ($existing && (int) $existing['local_id'] !== $localId) {
                return ['ok' => false, 'error' => 'Esta cuenta Google ya está vinculada a otra cuenta.'];
            }
            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $sql = $driver === 'sqlite'
                ? 'INSERT INTO auth_external_identities (provider,subject,audience,local_id,email_snapshot,linked_by_user_id,created_at,updated_at) VALUES (:provider,:subject,:audience,:local_id,:email,:linked_by,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP) ON CONFLICT(provider,subject,audience) DO UPDATE SET local_id=excluded.local_id,email_snapshot=excluded.email_snapshot,linked_by_user_id=excluded.linked_by_user_id,updated_at=CURRENT_TIMESTAMP'
                : 'INSERT INTO auth_external_identities (provider,subject,audience,local_id,email_snapshot,linked_by_user_id,created_at,updated_at) VALUES (:provider,:subject,:audience,:local_id,:email,:linked_by,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE local_id=VALUES(local_id),email_snapshot=VALUES(email_snapshot),linked_by_user_id=VALUES(linked_by_user_id),updated_at=CURRENT_TIMESTAMP';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':provider' => self::PROVIDER, ':subject' => $subject, ':audience' => $audience, ':local_id' => $localId, ':email' => $email, ':linked_by' => $linkedByUserId]);
            return ['ok' => true];
        } catch (Throwable $e) {
            error_log('Google identity link failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo vincular la identidad Google.'];
        }
    }

    public static function clientSignupEnabled(PDO $pdo): bool
    {
        try {
            $statement = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
            $statement->execute([':key' => 'google_client_signup_enabled']);
            return (string) ($statement->fetchColumn() ?: '0') === '1';
        } catch (Throwable) {
            return false;
        }
    }
}
