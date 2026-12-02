<?php
namespace App\Api;

use PDO;

final class ApiKeyRotationService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array{processed:int,alerts:int,revoked:int}
     */
    public function runCycle(int $limit = 300): array
    {
        $processed = 0;
        $alerts = 0;
        $revoked = 0;
        $keys = $this->fetchActiveKeys($limit);
        $nowTs = time();

        foreach ($keys as $row) {
            $processed++;
            $keyId = (int) ($row['id'] ?? 0);
            if ($keyId <= 0) {
                continue;
            }
            $dueAt = $this->resolveDueAt($row);
            if ($dueAt === null) {
                continue;
            }
            $dueTs = strtotime($dueAt);
            if ($dueTs === false) {
                continue;
            }
            $daysLeft = (int) floor(($dueTs - $nowTs) / 86400);

            if ($daysLeft < 0) {
                if ($this->revokeIfActive($keyId)) {
                    $revoked++;
                    $this->sendNotice(
                        (int) ($row['user_id'] ?? 0),
                        'error',
                        'API key revocada por vencimiento de rotación: ' . (string) ($row['name'] ?? ('#' . $keyId)),
                        'router.php?view=configuracion_api',
                        ['api_key_id' => $keyId, 'kind' => 'expired']
                    );
                }
                continue;
            }

            $bucket = $this->alertBucket($daysLeft);
            if ($bucket === null) {
                continue;
            }
            $lastBucket = isset($row['last_rotation_alert_days']) ? (int) $row['last_rotation_alert_days'] : null;
            if ($lastBucket !== null && $lastBucket <= $bucket) {
                continue;
            }

            $this->sendNotice(
                (int) ($row['user_id'] ?? 0),
                'warning',
                'API key requiere rotación en ' . $bucket . ' día(s): ' . (string) ($row['name'] ?? ('#' . $keyId)),
                'router.php?view=configuracion_api',
                ['api_key_id' => $keyId, 'kind' => 'upcoming', 'days_left' => $bucket]
            );
            $this->markAlertBucket($keyId, $bucket);
            $alerts++;
        }

        return ['processed' => $processed, 'alerts' => $alerts, 'revoked' => $revoked];
    }

    /** @return array<int,array<string,mixed>> */
    private function fetchActiveKeys(int $limit): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, name, user_id, expires_at, rotate_after_at, is_active, last_rotation_alert_days
            FROM api_keys
            WHERE is_active = 1
            ORDER BY id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':lim', max(20, min(5000, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<string,mixed> $row */
    private function resolveDueAt(array $row): ?string
    {
        $candidates = [];
        $exp = trim((string) ($row['expires_at'] ?? ''));
        $rot = trim((string) ($row['rotate_after_at'] ?? ''));
        if ($exp !== '') {
            $candidates[] = $exp;
        }
        if ($rot !== '') {
            $candidates[] = $rot;
        }
        $bestTs = null;
        foreach ($candidates as $raw) {
            $ts = strtotime($raw);
            if ($ts === false) {
                continue;
            }
            if ($bestTs === null || $ts < $bestTs) {
                $bestTs = $ts;
            }
        }
        return $bestTs !== null ? date('Y-m-d H:i:s', $bestTs) : null;
    }

    private function alertBucket(int $daysLeft): ?int
    {
        foreach ([1, 3, 7, 14] as $bucket) {
            if ($daysLeft <= $bucket) {
                return $bucket;
            }
        }
        return null;
    }

    private function markAlertBucket(int $keyId, int $bucket): void
    {
        $stmt = $this->pdo->prepare('UPDATE api_keys SET last_rotation_alert_days = :bucket, last_rotation_alert_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([':bucket' => $bucket, ':id' => $keyId]);
    }

    private function revokeIfActive(int $keyId): bool
    {
        $stmt = $this->pdo->prepare('UPDATE api_keys SET is_active = 0, last_rotation_alert_days = 0, last_rotation_alert_at = CURRENT_TIMESTAMP WHERE id = :id AND is_active = 1');
        $stmt->execute([':id' => $keyId]);
        return ((int) $stmt->rowCount()) > 0;
    }

    /** @param array<string,mixed> $meta */
    private function sendNotice(int $userId, string $type, string $message, string $href, array $meta): void
    {
        if ($userId <= 0 || !function_exists('core_notify')) {
            return;
        }
        core_notify($userId, $message, $type, $href, $meta);
    }
}

