<?php

declare(strict_types=1);

namespace App\Security;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Canonical global policy for the staff CRM security controls.
 *
 * The settings table intentionally stores scalar values, while callers receive
 * a normalized policy with operational flags derived from the master switch.
 */
final class SecurityPolicy
{
    public const KEY_ADVANCED_ENABLED = 'security_advanced_enabled';
    public const KEY_IDLE_TIMEOUT_ENABLED = 'security_idle_timeout_enabled';
    public const KEY_IDLE_TIMEOUT_MINUTES = 'security_idle_timeout_minutes';
    public const KEY_IDLE_WARNING_SECONDS = 'security_idle_warning_seconds';
    public const KEY_FORCE_STAFF_TWOFA = 'security_force_staff_twofa';

    public const SESSION_ACTIVITY_KEY = 'security_last_deliberate_activity_at';

    private const DEFAULTS = [
        self::KEY_ADVANCED_ENABLED => 0,
        self::KEY_IDLE_TIMEOUT_ENABLED => 0,
        self::KEY_IDLE_TIMEOUT_MINUTES => 30,
        self::KEY_IDLE_WARNING_SECONDS => 60,
        self::KEY_FORCE_STAFF_TWOFA => 0,
    ];

    /**
     * @return array<string, int|bool>
     */
    public static function defaults(): array
    {
        return self::normalize(self::DEFAULTS);
    }

    /**
     * @return string[]
     */
    public static function keys(): array
    {
        return array_keys(self::DEFAULTS);
    }

    /**
     * Read settings defensively so deployments which have not yet applied the
     * migration retain the documented disabled-by-default behavior.
     *
     * @return array<string, int|bool>
     */
    public static function load(PDO $pdo): array
    {
        $values = self::DEFAULTS;

        try {
            $keys = self::keys();
            $placeholders = implode(', ', array_fill(0, count($keys), '?'));
            $stmt = $pdo->prepare("SELECT `key`, `value` FROM settings WHERE `key` IN ({$placeholders})");
            $stmt->execute($keys);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $key = (string) ($row['key'] ?? '');
                if (array_key_exists($key, $values)) {
                    $values[$key] = (string) ($row['value'] ?? '');
                }
            }
        } catch (Throwable $e) {
            // The feature is intentionally fail-safe while a new installation
            // or an older schema does not yet expose its settings rows.
            error_log('[SecurityPolicy] settings unavailable; using disabled defaults: ' . $e->getMessage());
        }

        return self::normalize($values);
    }

    /**
     * Normalizes untrusted persisted values without mutating their storage.
     *
     * @param array<string, mixed> $values
     * @return array<string, int|bool>
     */
    public static function normalize(array $values): array
    {
        $timeoutMinutes = self::normalizeInteger(
            $values[self::KEY_IDLE_TIMEOUT_MINUTES] ?? self::DEFAULTS[self::KEY_IDLE_TIMEOUT_MINUTES],
            self::DEFAULTS[self::KEY_IDLE_TIMEOUT_MINUTES],
            1,
            1440
        );
        $warningSeconds = self::normalizeInteger(
            $values[self::KEY_IDLE_WARNING_SECONDS] ?? self::DEFAULTS[self::KEY_IDLE_WARNING_SECONDS],
            self::DEFAULTS[self::KEY_IDLE_WARNING_SECONDS],
            15,
            300
        );
        $timeoutSeconds = $timeoutMinutes * 60;

        // A one-minute timeout is valid, so ensure the warning stays strictly
        // inside its window even if a stale/invalid stored value says 60.
        if ($warningSeconds >= $timeoutSeconds) {
            $warningSeconds = max(15, min(300, $timeoutSeconds - 1));
        }

        $advancedEnabled = self::normalizeFlag($values[self::KEY_ADVANCED_ENABLED] ?? self::DEFAULTS[self::KEY_ADVANCED_ENABLED]);
        $idleEnabled = self::normalizeFlag($values[self::KEY_IDLE_TIMEOUT_ENABLED] ?? self::DEFAULTS[self::KEY_IDLE_TIMEOUT_ENABLED]);
        $forceTwofa = self::normalizeFlag($values[self::KEY_FORCE_STAFF_TWOFA] ?? self::DEFAULTS[self::KEY_FORCE_STAFF_TWOFA]);

        return [
            self::KEY_ADVANCED_ENABLED => $advancedEnabled,
            self::KEY_IDLE_TIMEOUT_ENABLED => $idleEnabled,
            self::KEY_IDLE_TIMEOUT_MINUTES => $timeoutMinutes,
            self::KEY_IDLE_WARNING_SECONDS => $warningSeconds,
            self::KEY_FORCE_STAFF_TWOFA => $forceTwofa,
            'idle_timeout_seconds' => $timeoutSeconds,
            'idle_timeout_active' => $advancedEnabled === 1 && $idleEnabled === 1,
            'force_staff_twofa_active' => $advancedEnabled === 1 && $forceTwofa === 1,
        ];
    }

    /**
     * Strict validation used before a policy write. Configuration is all or
     * nothing: invalid timeout values do not partially change feature flags.
     *
     * @param array<string, mixed> $input
     * @return array{ok:bool, policy?:array<string, int|bool>, errors?:array<string, string>}
     */
    public static function validateForSave(array $input): array
    {
        $errors = [];
        $timeoutMinutes = self::parseBoundedInteger(
            $input[self::KEY_IDLE_TIMEOUT_MINUTES] ?? null,
            1,
            1440
        );
        if ($timeoutMinutes === null) {
            $errors[self::KEY_IDLE_TIMEOUT_MINUTES] = 'El tiempo de inactividad debe estar entre 1 y 1440 minutos.';
        }

        $warningSeconds = self::parseBoundedInteger(
            $input[self::KEY_IDLE_WARNING_SECONDS] ?? null,
            15,
            300
        );
        if ($warningSeconds === null) {
            $errors[self::KEY_IDLE_WARNING_SECONDS] = 'El aviso debe estar entre 15 y 300 segundos.';
        }

        if ($timeoutMinutes !== null && $warningSeconds !== null && $warningSeconds >= ($timeoutMinutes * 60)) {
            $errors[self::KEY_IDLE_WARNING_SECONDS] = 'El aviso debe ser inferior al tiempo de inactividad configurado.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        return [
            'ok' => true,
            'policy' => self::normalize([
                self::KEY_ADVANCED_ENABLED => $input[self::KEY_ADVANCED_ENABLED] ?? 0,
                self::KEY_IDLE_TIMEOUT_ENABLED => $input[self::KEY_IDLE_TIMEOUT_ENABLED] ?? 0,
                self::KEY_IDLE_TIMEOUT_MINUTES => $timeoutMinutes,
                self::KEY_IDLE_WARNING_SECONDS => $warningSeconds,
                self::KEY_FORCE_STAFF_TWOFA => $input[self::KEY_FORCE_STAFF_TWOFA] ?? 0,
            ]),
        ];
    }

    /**
     * Validate and write the full policy atomically.
     *
     * @param array<string, mixed> $input
     * @return array{ok:bool, policy?:array<string, int|bool>, error?:string, errors?:array<string, string>}
     */
    public static function save(PDO $pdo, array $input): array
    {
        $validation = self::validateForSave($input);
        if (!($validation['ok'] ?? false)) {
            return $validation;
        }

        /** @var array<string, int|bool> $policy */
        $policy = $validation['policy'];
        try {
            self::persist($pdo, $policy);
        } catch (Throwable $e) {
            error_log('[SecurityPolicy] unable to persist policy: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo guardar la política de seguridad.'];
        }

        return ['ok' => true, 'policy' => $policy];
    }

    /**
     * @param array<string, mixed> $policy
     */
    public static function persist(PDO $pdo, array $policy): void
    {
        $normalized = self::normalize($policy);
        $driver = strtolower(trim((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)));
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Unsupported settings driver.');
        }

        $startedTransaction = false;
        try {
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $startedTransaction = true;
            }

            $stmt = $pdo->prepare(self::persistenceSqlForDriver($driver));
            foreach (self::keys() as $key) {
                $stmt->execute([
                    ':key' => $key,
                    ':value' => (string) ($normalized[$key] ?? self::DEFAULTS[$key]),
                ]);
            }

            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function persistenceSqlForDriver(string $driver): string
    {
        if (strtolower(trim($driver)) === 'sqlite') {
            return 'INSERT INTO settings (`key`, `value`) VALUES (:key, :value) '
                . 'ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`';
        }

        return 'INSERT INTO settings (`key`, `value`) VALUES (:key, :value) '
            . 'ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)';
    }

    /**
     * @param array<string, mixed> $policy
     */
    public static function isIdleTimeoutOperational(array $policy): bool
    {
        $normalized = self::normalize($policy);
        return (bool) $normalized['idle_timeout_active'];
    }

    /**
     * @param array<string, mixed> $policy
     */
    public static function isForceStaffTwofaOperational(array $policy): bool
    {
        $normalized = self::normalize($policy);
        return (bool) $normalized['force_staff_twofa_active'];
    }

    /**
     * A confirmed factor requires all three persisted signals. This prevents a
     * partially-created setup record from satisfying the mandatory policy.
     *
     * @param array<string, mixed> $user
     */
    public static function hasConfirmedTwofa(array $user): bool
    {
        return (int) ($user['twofa_enabled'] ?? 0) === 1
            && trim((string) ($user['twofa_secret'] ?? '')) !== ''
            && trim((string) ($user['twofa_confirmed_at'] ?? '')) !== '';
    }

    public static function initializeSessionActivity(?int $now = null): int
    {
        $epoch = self::normalizeEpoch($now);
        $_SESSION[self::SESSION_ACTIVITY_KEY] = $epoch;
        return $epoch;
    }

    public static function refreshDeliberateActivity(?int $now = null): int
    {
        return self::initializeSessionActivity($now);
    }

    /**
     * @param array<string, mixed> $policy
     * @return array{active:bool,last_activity_at:?int,deadline_at:?int,expired:bool,missing_activity:bool,server_now:int}
     */
    public static function sessionState(array $policy, ?int $now = null): array
    {
        $normalized = self::normalize($policy);
        $epoch = self::normalizeEpoch($now);
        $active = (bool) $normalized['idle_timeout_active'];
        if (!$active) {
            return [
                'active' => false,
                'last_activity_at' => null,
                'deadline_at' => null,
                'expired' => false,
                'missing_activity' => false,
                'server_now' => $epoch,
            ];
        }

        $lastActivity = self::sessionActivityAt();
        if ($lastActivity <= 0) {
            return [
                'active' => true,
                'last_activity_at' => null,
                'deadline_at' => null,
                'expired' => true,
                'missing_activity' => true,
                'server_now' => $epoch,
            ];
        }

        $deadline = $lastActivity + (int) $normalized['idle_timeout_seconds'];
        return [
            'active' => true,
            'last_activity_at' => $lastActivity,
            'deadline_at' => $deadline,
            'expired' => $epoch >= $deadline,
            'missing_activity' => false,
            'server_now' => $epoch,
        ];
    }

    /**
     * @param array<string, mixed> $policy
     * @return array<string, int|bool>
     */
    public static function browserPolicy(array $policy): array
    {
        $normalized = self::normalize($policy);
        return [
            self::KEY_ADVANCED_ENABLED => (int) $normalized[self::KEY_ADVANCED_ENABLED],
            self::KEY_IDLE_TIMEOUT_ENABLED => (int) $normalized[self::KEY_IDLE_TIMEOUT_ENABLED],
            self::KEY_IDLE_TIMEOUT_MINUTES => (int) $normalized[self::KEY_IDLE_TIMEOUT_MINUTES],
            self::KEY_IDLE_WARNING_SECONDS => (int) $normalized[self::KEY_IDLE_WARNING_SECONDS],
            'idle_timeout_active' => (bool) $normalized['idle_timeout_active'],
        ];
    }

    /**
     * @param mixed $value
     */
    private static function normalizeFlag($value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        return in_array(
            strtolower(trim((string) $value)),
            ['1', 'true', 'yes', 'on'],
            true
        ) ? 1 : 0;
    }

    /**
     * @param mixed $value
     */
    private static function normalizeInteger($value, int $default, int $min, int $max): int
    {
        $parsed = self::parseBoundedInteger($value, $min, $max);
        return $parsed === null ? $default : $parsed;
    }

    /**
     * @param mixed $value
     */
    private static function parseBoundedInteger($value, int $min, int $max): ?int
    {
        if (is_int($value)) {
            return $value >= $min && $value <= $max ? $value : null;
        }

        $value = trim((string) $value);
        if ($value === '' || strlen($value) > 10 || preg_match('/^\d+$/', $value) !== 1) {
            return null;
        }

        $integer = (int) $value;
        return $integer >= $min && $integer <= $max ? $integer : null;
    }

    private static function normalizeEpoch(?int $epoch): int
    {
        return $epoch !== null && $epoch > 0 ? $epoch : time();
    }

    private static function sessionActivityAt(): int
    {
        $value = $_SESSION[self::SESSION_ACTIVITY_KEY] ?? 0;
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }

        $value = trim((string) $value);
        if ($value === '' || preg_match('/^\d+$/', $value) !== 1) {
            return 0;
        }

        $epoch = (int) $value;
        return $epoch > 0 ? $epoch : 0;
    }
}
