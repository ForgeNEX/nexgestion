<?php

/** @var array<string,mixed> $calendar_provider_context */
$calendar_provider_events = [];
$pdo = $calendar_provider_context['pdo'] ?? null;
$monthStart = $calendar_provider_context['month_start'] ?? null;
$monthEnd = $calendar_provider_context['month_end'] ?? null;
if (!$pdo instanceof PDO || !$monthStart instanceof DateTimeImmutable || !$monthEnd instanceof DateTimeImmutable) {
    return;
}

require_once __DIR__ . '/../lib.php';
foreach (transfers_calendar_events($pdo, $monthStart->format('Y-m-d'), $monthEnd->format('Y-m-d')) as $event) {
    $start = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', (string) ($event['start'] ?? ''));
    $end = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', (string) ($event['end'] ?? ''));
    if (!$start || !$end) {
        continue;
    }
    $calendar_provider_events[] = [
        'type' => 'event',
        'source' => 'transfers',
        'title' => (string) ($event['title'] ?? 'Transfer'),
        'start_at' => $start,
        'end_at' => $end,
        'color' => ((string) ($event['color'] ?? '') === '#b45309') ? 'amber' : 'teal',
        'icon' => 'fa-car-front',
        'href' => (string) (($event['extendedProps']['edit_url'] ?? '') ?: 'router.php?view=transfers_panel'),
        'meta' => (array) ($event['extendedProps'] ?? []),
    ];
}
