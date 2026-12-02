<?php
declare(strict_types=1);

namespace App\Booking;

use PDO;

final class BookingEngineSettings
{
    public const SETTINGS_KEY = 'booking_engine_config_v1';

    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'profile' => 'generic',
            'timezone' => 'Europe/Madrid',
            'calendar_projection' => 'core_calendar_events',
            'features' => [
                'public_booking' => true,
                'resource_layouts' => false,
                'advanced_reports' => false,
            ],
        ];
    }

    public static function load(PDO $pdo): array
    {
        $defaults = self::defaults();

        try {
            $stmt = $pdo->prepare('SELECT `value` FROM settings WHERE `key` = :key LIMIT 1');
            $stmt->execute([':key' => self::SETTINGS_KEY]);
            $raw = $stmt->fetchColumn();
            if (!is_string($raw) || trim($raw) === '') {
                return $defaults;
            }

            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return $defaults;
            }

            return self::normalize(array_replace_recursive($defaults, $decoded));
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
        if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $sql = '
                INSERT INTO settings (`key`, `value`)
                VALUES (:key, :value)
                ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`
            ';
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':key' => self::SETTINGS_KEY,
            ':value' => $json,
        ]);

        return $normalized;
    }

    public static function normalize(array $data): array
    {
        $defaults = self::defaults();

        $profile = strtolower(trim((string) ($data['profile'] ?? $defaults['profile'])));
        if ($profile === '' || preg_match('/^[a-z0-9_]+$/', $profile) !== 1) {
            $profile = $defaults['profile'];
        }

        $timezone = trim((string) ($data['timezone'] ?? $defaults['timezone']));
        if ($timezone === '' || !in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = $defaults['timezone'];
        }

        $calendarProjection = trim((string) ($data['calendar_projection'] ?? $defaults['calendar_projection']));
        if ($calendarProjection === '') {
            $calendarProjection = $defaults['calendar_projection'];
        }

        $features = is_array($data['features'] ?? null) ? $data['features'] : [];

        return [
            'enabled' => !array_key_exists('enabled', $data) || !empty($data['enabled']),
            'profile' => $profile,
            'timezone' => $timezone,
            'calendar_projection' => $calendarProjection,
            'features' => [
                'public_booking' => array_key_exists('public_booking', $features)
                    ? !empty($features['public_booking'])
                    : (bool) $defaults['features']['public_booking'],
                'resource_layouts' => !empty($features['resource_layouts']),
                'advanced_reports' => !empty($features['advanced_reports']),
            ],
        ];
    }
}
