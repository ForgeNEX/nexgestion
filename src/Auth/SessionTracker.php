<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

namespace App\Auth;

use PDO;
use Throwable;

final class SessionTracker
{
    private const TTL_SECONDS = 1800;

    public static function track(PDO $pdo, int $userId, ?string $sessionId, ?string $ip, ?string $userAgent, string $clientType = 'web'): void
    {
        $normalizedSessionId = trim((string) $sessionId);
        if ($userId <= 0 || $normalizedSessionId === '') {
            return;
        }

        $normalizedSessionId = mb_substr($normalizedSessionId, 0, 190, 'UTF-8');
        $normalizedIp = trim((string) $ip);
        $normalizedUa = trim((string) $userAgent);
        $normalizedClientType = in_array($clientType, ['web', 'mobile'], true) ? $clientType : 'web';

        $now = date('Y-m-d H:i:s');
        $cutoff = date('Y-m-d H:i:s', time() - self::TTL_SECONDS);

        try {
            self::expireInactive($pdo, $cutoff);
            $ipValue = $normalizedIp !== '' ? mb_substr($normalizedIp, 0, 64, 'UTF-8') : null;
            $uaValue = $normalizedUa !== '' ? mb_substr($normalizedUa, 0, 255, 'UTF-8') : null;
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

            if ($driver === 'sqlite') {
                $stmt = $pdo->prepare("
                    INSERT INTO active_sessions (
                        session_id, user_id, ip, user_agent, client_type, started_at, last_seen_at, expired_at
                    ) VALUES (
                        :session_id, :user_id, :ip, :user_agent, :client_type, :started_at, :last_seen_at, NULL
                    )
                    ON CONFLICT(session_id) DO UPDATE SET
                        user_id = excluded.user_id,
                        ip = excluded.ip,
                        user_agent = excluded.user_agent,
                        client_type = excluded.client_type,
                        last_seen_at = excluded.last_seen_at,
                        expired_at = NULL
                ");
                $stmt->execute([
                    ':session_id' => $normalizedSessionId,
                    ':user_id' => $userId,
                    ':ip' => $ipValue,
                    ':user_agent' => $uaValue,
                    ':client_type' => $normalizedClientType,
                    ':started_at' => $now,
                    ':last_seen_at' => $now,
                ]);
                return;
            }

            $stmt = $pdo->prepare("
                INSERT INTO active_sessions (
                    session_id, user_id, ip, user_agent, client_type, started_at, last_seen_at, expired_at
                ) VALUES (
                    :session_id, :user_id, :ip, :user_agent, :client_type, :started_at, :last_seen_at, NULL
                )
                ON DUPLICATE KEY UPDATE
                    user_id = VALUES(user_id),
                    ip = VALUES(ip),
                    user_agent = VALUES(user_agent),
                    client_type = VALUES(client_type),
                    last_seen_at = VALUES(last_seen_at),
                    expired_at = NULL
            ");
            $stmt->execute([
                ':session_id' => $normalizedSessionId,
                ':user_id' => $userId,
                ':ip' => $ipValue,
                ':user_agent' => $uaValue,
                ':client_type' => $normalizedClientType,
                ':started_at' => $now,
                ':last_seen_at' => $now,
            ]);
        } catch (Throwable $e) {
            error_log('[SessionTracker] track failed: ' . $e->getMessage());
        }
    }

    public static function forget(PDO $pdo, ?string $sessionId): void
    {
        $normalizedSessionId = trim((string) $sessionId);
        if ($normalizedSessionId === '') {
            return;
        }

        try {
            $stmt = $pdo->prepare('DELETE FROM active_sessions WHERE session_id = :session_id');
            $stmt->execute([':session_id' => mb_substr($normalizedSessionId, 0, 190, 'UTF-8')]);
        } catch (Throwable $e) {
            error_log('[SessionTracker] forget failed: ' . $e->getMessage());
        }
    }

    public static function expireStale(PDO $pdo): void
    {
        try {
            self::expireInactive($pdo, date('Y-m-d H:i:s', time() - self::TTL_SECONDS));
        } catch (Throwable $e) {
            error_log('[SessionTracker] expireStale failed: ' . $e->getMessage());
        }
    }

    public static function terminate(PDO $pdo, ?string $sessionId, bool $destroyStorage = true): bool
    {
        $normalizedSessionId = trim((string) $sessionId);
        if ($normalizedSessionId === '') {
            return false;
        }
        $normalizedSessionId = mb_substr($normalizedSessionId, 0, 190, 'UTF-8');

        $removed = false;
        try {
            $stmt = $pdo->prepare('DELETE FROM active_sessions WHERE session_id = :session_id');
            $stmt->execute([':session_id' => $normalizedSessionId]);
            $removed = $stmt->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('[SessionTracker] terminate failed: ' . $e->getMessage());
        }

        if ($destroyStorage) {
            self::destroySessionStorage($normalizedSessionId);
        }

        return $removed;
    }

    private static function expireInactive(PDO $pdo, string $cutoff): void
    {
        $stmt = $pdo->prepare("
            UPDATE active_sessions
            SET expired_at = :expired_at
            WHERE expired_at IS NULL
              AND last_seen_at < :cutoff
        ");
        $stmt->execute([
            ':expired_at' => date('Y-m-d H:i:s'),
            ':cutoff' => $cutoff,
        ]);
    }

    private static function destroySessionStorage(string $sessionId): void
    {
        $sessionId = trim($sessionId);
        if ($sessionId === '') {
            return;
        }
        if ((string) ini_get('session.save_handler') !== 'files') {
            return;
        }

        $savePath = (string) session_save_path();
        if ($savePath === '') {
            $savePath = (string) sys_get_temp_dir();
        } elseif (strpos($savePath, ';') !== false) {
            $parts = explode(';', $savePath);
            $savePath = trim((string) end($parts));
        }

        if ($savePath === '') {
            return;
        }
        $safeSessionId = preg_replace('/[^a-zA-Z0-9,-]/', '', $sessionId);
        if ($safeSessionId === null || $safeSessionId === '') {
            return;
        }

        $filePath = rtrim($savePath, '\\/') . DIRECTORY_SEPARATOR . 'sess_' . $safeSessionId;
        if (is_file($filePath)) {
            @unlink($filePath);
        }
    }
}
