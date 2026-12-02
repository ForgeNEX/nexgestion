<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/time_tracker/actions/_common.php

if (!function_exists('time_tracker_table_exists')) {
    function time_tracker_table_exists(PDO $pdo, string $driver, string $table): bool
    {
        try {
            if ($driver === 'sqlite') {
                $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1");
                $stmt->execute([':name' => $table]);
                return (bool) $stmt->fetchColumn();
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
            $stmt->execute([':name' => $table]);
            return ((int) $stmt->fetchColumn()) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('time_tracker_ensure_schema')) {
    function time_tracker_ensure_schema(PDO $pdo): void
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            return;
        }
        if (!time_tracker_table_exists($pdo, $driver, 'mod_time_entries')) {
            return;
        }

        if (!function_exists('column_exists')) {
            return;
        }

        try {
            if (!column_exists($pdo, $driver, 'mod_time_entries', 'prospect_id')) {
                if ($driver === 'mysql') {
                    $pdo->exec("ALTER TABLE mod_time_entries ADD COLUMN prospect_id INT UNSIGNED NULL AFTER client_id");
                    $pdo->exec("CREATE INDEX idx_mod_time_prospect ON mod_time_entries(prospect_id)");
                } else {
                    $pdo->exec("ALTER TABLE mod_time_entries ADD COLUMN prospect_id INTEGER NULL");
                    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_mod_time_prospect ON mod_time_entries(prospect_id)");
                }
            }
        } catch (Throwable $e) {
            // Keep module non-fatal if schema drift/uninstall is in progress.
        }
    }
}

if (!function_exists('time_tracker_resolve_user_id')) {
    function time_tracker_resolve_user_id(): int
    {
        if (isset($GLOBALS['current_user_id'])) {
            return (int) $GLOBALS['current_user_id'];
        }
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
        return (int) ($_SESSION['user_id'] ?? 0);
    }
}

if (!function_exists('time_tracker_format_duration')) {
    function time_tracker_format_duration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0m';
        }

        $h = (int) floor($seconds / 3600);
        $m = (int) floor(($seconds % 3600) / 60);
        $s = (int) ($seconds % 60);

        $parts = [];
        if ($h > 0) {
            $parts[] = $h . 'h';
        }
        if ($m > 0) {
            $parts[] = $m . 'm';
        }
        if ($h === 0 && $m === 0 && $s > 0) {
            $parts[] = $s . 's';
        }
        return implode(' ', $parts);
    }
}
