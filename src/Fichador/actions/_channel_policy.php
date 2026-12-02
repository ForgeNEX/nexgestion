<?php

declare(strict_types=1);

function fichador_clock_channel_enabled(PDO $pdo, string $channel): bool
{
    if (!in_array($channel, ['crm', 'kiosk'], true)) {
        return false;
    }
    $stmt = $pdo->query('SELECT crm_clock_enabled, kiosk_clock_enabled FROM time_clock_settings ORDER BY id ASC LIMIT 1');
    $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
    if (!is_array($row)) {
        return $channel === 'crm';
    }
    return (int) ($row[$channel === 'crm' ? 'crm_clock_enabled' : 'kiosk_clock_enabled'] ?? 0) === 1;
}
