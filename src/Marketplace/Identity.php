<?php
declare(strict_types=1);

namespace App\Marketplace;

use PDO;
use Throwable;

final class Identity
{
    public static function resolveCrmInstanceId(PDO $pdo): string
    {
        $key = 'crm_instance_id';
        try {
            $stmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
            $stmt->execute([':key' => $key]);
            $existing = trim((string) ($stmt->fetchColumn() ?: ''));
            if ($existing !== '') {
                return $existing;
            }
        } catch (Throwable $e) {
            // fallback below
        }

        $generated = self::generateUuidV4();
        try {
            $insert = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (:key, :value)');
            $insert->execute([':key' => $key, ':value' => $generated]);
            return $generated;
        } catch (Throwable $e) {
            try {
                $stmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
                $stmt->execute([':key' => $key]);
                $existing = trim((string) ($stmt->fetchColumn() ?: ''));
                if ($existing !== '') {
                    return $existing;
                }
            } catch (Throwable $ignored) {
            }
        }

        return $generated;
    }

    private static function generateUuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}

