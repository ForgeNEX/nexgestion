<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

namespace App\Jobs;

use App\Queue\JobHandler;
use DateTimeImmutable;
use PDO;

class FichadorAutoCloseJob implements JobHandler
{
    private const RESCHEDULE_DELAY_SECONDS = 300;

    public function handle(array $payload): void
    {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return;
        }

        require_once dirname(__DIR__) . '/Fichador/actions/_schema.php';
        require_once dirname(__DIR__) . '/Fichador/actions/_daily_close.php';
        require_once dirname(__DIR__) . '/Fichador/actions/_scheduler.php';

        fichador_ensure_schema($pdo);
        if (!$this->moduleEnabled($pdo)) {
            return;
        }

        $settings = $this->loadSettings($pdo);
        $enabled = (int) ($settings['auto_close_enabled'] ?? 0) === 1;
        if (!$enabled) {
            return;
        }

        $now = new DateTimeImmutable('now');
        $today = $now->format('Y-m-d');
        $nowHm = $now->format('H:i');
        $targetHm = $this->normalizeHm((string) ($settings['auto_close_time'] ?? '23:40'));
        $lastRun = trim((string) ($settings['last_auto_close_date'] ?? ''));
        $daysBack = max(1, min(14, (int) ($settings['auto_close_days_back'] ?? 2)));

        if ($today !== $lastRun && strcmp($nowHm, $targetHm) >= 0) {
            for ($i = 1; $i <= $daysBack; $i++) {
                $workDate = $now->modify("-{$i} day")->format('Y-m-d');
                $result = fichador_close_day($pdo, $workDate, null);
                if (($result['ok'] ?? false) !== true) {
                    throw new \RuntimeException('Falló el autocierre de la fecha ' . $workDate . '.');
                }
            }
            $this->markRanToday($pdo, (int) ($settings['id'] ?? 0), $today);
        }

        fichador_enqueue_scheduler_job($pdo, self::RESCHEDULE_DELAY_SECONDS);
    }

    private function moduleEnabled(PDO $pdo): bool
    {
        $stmt = $pdo->prepare('SELECT enabled, installed FROM modules WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => 'fichador']);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            return false;
        }
        return ((int) ($row['enabled'] ?? 0) === 1) && ((int) ($row['installed'] ?? 0) === 1);
    }

    private function loadSettings(PDO $pdo): array
    {
        $stmt = $pdo->query('SELECT id, auto_close_enabled, auto_close_time, auto_close_days_back, last_auto_close_date FROM time_clock_settings ORDER BY id ASC LIMIT 1');
        return $stmt ? ((array) ($stmt->fetch(PDO::FETCH_ASSOC) ?: [])) : [];
    }

    private function markRanToday(PDO $pdo, int $settingsId, string $date): void
    {
        if ($settingsId <= 0) {
            throw new \RuntimeException('No se encontró la configuración del autocierre.');
        }
        $stmt = $pdo->prepare('UPDATE time_clock_settings SET last_auto_close_date = :run_date, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([':run_date' => $date, ':id' => $settingsId]);
        if ($stmt->rowCount() !== 1) {
            throw new \RuntimeException('No se pudo marcar la ejecución del autocierre.');
        }
    }

    private function normalizeHm(string $value): string
    {
        if (!function_exists('fichador_valid_time') || !fichador_valid_time($value)) {
            return '23:40';
        }
        return $value;
    }
}
