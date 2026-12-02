<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Api;

use PDO;

final class Settings
{
    private const API_SETTINGS_KEY = 'api_config_v1';
    private const EXTRACTIONS_INTEGRATION_KEY = 'extractions_integration_v1';

    public static function defaults(): array
    {
        $defaultCors = '*';
        if (function_exists('app_env')) {
            $defaultCors = trim((string) app_env('API_CORS_ALLOW_ORIGINS', '*'));
            if ($defaultCors === '') {
                $defaultCors = '*';
            }
        }
        return [
            'cors_allow_origins' => $defaultCors,
            'rate_limit_per_min' => 60,
            'rate_limit_window_sec' => 60,
        ];
    }

    public static function load(PDO $pdo): array
    {
        $defaults = self::defaults();
        try {
            $stmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
            $stmt->execute([':key' => self::API_SETTINGS_KEY]);
            $raw = $stmt->fetchColumn();
            if (!is_string($raw) || trim($raw) === '') {
                return $defaults;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return $defaults;
            }
            return self::normalize(array_replace($defaults, $decoded));
        } catch (\Throwable) {
            return $defaults;
        }
    }

    public static function save(PDO $pdo, array $data): array
    {
        $normalized = self::normalize($data);
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return self::defaults();
        }

        $sql = '
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ';
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $sql = '
                INSERT INTO settings (`key`, `value`)
                VALUES (:key, :value)
                ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
            ';
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':key' => self::API_SETTINGS_KEY, ':value' => $json]);
        return $normalized;
    }

    public static function extractionIntegrationDefaults(): array
    {
        return [
            'is_enabled' => false,
            'allowed_ips' => '',
            'can_read_records' => true,
            'can_mark_contacted' => true,
            'can_update_contact_status' => true,
            'can_append_note' => true,
        ];
    }

    public static function loadExtractionIntegration(PDO $pdo): array
    {
        $defaults = self::extractionIntegrationDefaults();
        try {
            $stmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
            $stmt->execute([':key' => self::EXTRACTIONS_INTEGRATION_KEY]);
            $raw = $stmt->fetchColumn();
            if (!is_string($raw) || trim($raw) === '') {
                return $defaults;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return $defaults;
            }
            return self::normalizeExtractionIntegration(array_replace($defaults, $decoded));
        } catch (\Throwable) {
            return $defaults;
        }
    }

    public static function saveExtractionIntegration(PDO $pdo, array $data): array
    {
        $normalized = self::normalizeExtractionIntegration($data);
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            return self::extractionIntegrationDefaults();
        }

        $sql = '
            INSERT INTO settings (`key`, `value`)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
        ';
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $sql = '
                INSERT INTO settings (`key`, `value`)
                VALUES (:key, :value)
                ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
            ';
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':key' => self::EXTRACTIONS_INTEGRATION_KEY, ':value' => $json]);
        return $normalized;
    }

    private static function normalize(array $data): array
    {
        $origins = trim((string) ($data['cors_allow_origins'] ?? '*'));
        if ($origins === '') {
            $origins = '*';
        }

        $rpm = (int) ($data['rate_limit_per_min'] ?? 60);
        if ($rpm < 1) {
            $rpm = 1;
        } elseif ($rpm > 5000) {
            $rpm = 5000;
        }

        $window = (int) ($data['rate_limit_window_sec'] ?? 60);
        if ($window < 10) {
            $window = 10;
        } elseif ($window > 3600) {
            $window = 3600;
        }

        return [
            'cors_allow_origins' => $origins,
            'rate_limit_per_min' => $rpm,
            'rate_limit_window_sec' => $window,
        ];
    }

    private static function normalizeExtractionIntegration(array $data): array
    {
        $allowedIps = trim((string) ($data['allowed_ips'] ?? ''));

        return [
            'is_enabled' => !empty($data['is_enabled']),
            'allowed_ips' => $allowedIps,
            'can_read_records' => array_key_exists('can_read_records', $data) ? !empty($data['can_read_records']) : true,
            'can_mark_contacted' => array_key_exists('can_mark_contacted', $data) ? !empty($data['can_mark_contacted']) : true,
            'can_update_contact_status' => array_key_exists('can_update_contact_status', $data) ? !empty($data['can_update_contact_status']) : true,
            'can_append_note' => array_key_exists('can_append_note', $data) ? !empty($data['can_append_note']) : true,
        ];
    }
}
