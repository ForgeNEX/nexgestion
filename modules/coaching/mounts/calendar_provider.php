<?php
/** @var array<string,mixed> $calendar_provider_context */
$calendar_provider_events = $calendar_provider_events ?? [];
$pdo = $calendar_provider_context['pdo'] ?? ($GLOBALS['pdo'] ?? null);
$monthStart = $calendar_provider_context['month_start'] ?? null;
$monthEnd = $calendar_provider_context['month_end'] ?? null;
if (!$pdo instanceof PDO || !$monthStart instanceof DateTimeImmutable || !$monthEnd instanceof DateTimeImmutable) {
    return;
}
try {
    $stmt = $pdo->prepare(
        'SELECT s.id, s.title, s.start_at, s.end_at, s.status, e.id AS engagement_id, e.title AS engagement_title, e.client_id
         FROM coaching_sessions s
         INNER JOIN coaching_engagements e ON e.id = s.engagement_id
         WHERE s.start_at < ? AND (s.end_at IS NULL OR s.end_at >= ?)
         ORDER BY s.start_at ASC'
    );
    $stmt->execute([$monthEnd->format('Y-m-d 23:59:59'), $monthStart->format('Y-m-d 00:00:00')]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $session) {
        $start = new DateTimeImmutable((string) $session['start_at']);
        $end = !empty($session['end_at']) ? new DateTimeImmutable((string) $session['end_at']) : $start->modify('+1 hour');
        $url = 'router.php?view=coaching_engagement&id=' . (int) $session['engagement_id'];
        $meta = [
            'module' => 'coaching',
            'kind' => 'session',
            'engagement_id' => (int) $session['engagement_id'],
            'client_id' => (int) ($session['client_id'] ?? 0),
        ];
        $calendar_provider_events[] = [
            'id' => 'coaching:session:' . (int) $session['id'],
            'type' => 'event',
            'source' => 'coaching',
            'title' => (string) $session['title'] . ' · ' . (string) $session['engagement_title'],
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
            'start_at' => $start,
            'end_at' => $end,
            'allDay' => false,
            'color' => 'violet',
            'icon' => 'sparkles',
            'href' => $url,
            'url' => $url,
            'meta' => $meta,
            'extendedProps' => $meta,
        ];
    }
} catch (Throwable $e) {
    // El calendario global sigue funcionando aunque el módulo no esté instalado.
}
