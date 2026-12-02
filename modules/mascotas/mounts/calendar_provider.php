<?php
if (!isset($calendar_provider_context) || !is_array($calendar_provider_context)) {
    return;
}

$ctxStart = $calendar_provider_context['month_start'] ?? null;
$ctxEnd = $calendar_provider_context['month_end'] ?? null;
$ctxPdo = $calendar_provider_context['pdo'] ?? null;
if (!($ctxStart instanceof DateTimeImmutable) || !($ctxEnd instanceof DateTimeImmutable) || !($ctxPdo instanceof PDO)) {
    return;
}

$calendar_provider_events = is_array($calendar_provider_events ?? null) ? $calendar_provider_events : [];

try {
    $stmt = $ctxPdo->prepare(
        "SELECT a.id, a.pet_id, a.event_title, a.event_start, a.event_end, a.event_status, a.notes, p.client_id, p.pet_name
         FROM mod_clientes_peludos_agenda a
         INNER JOIN mod_clientes_peludos_pets p ON p.id = a.pet_id
         WHERE a.event_start >= :start
           AND a.event_start < :end
         ORDER BY a.event_start ASC, a.id ASC"
    );
    $stmt->execute([
        ':start' => $ctxStart->format('Y-m-d H:i:s'),
        ':end' => $ctxEnd->format('Y-m-d H:i:s'),
    ]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $startRaw = trim((string) ($row['event_start'] ?? ''));
        $endRaw = trim((string) ($row['event_end'] ?? ''));
        if ($startRaw === '') {
            continue;
        }

        $start = new DateTimeImmutable($startRaw);
        $end = $endRaw !== '' ? new DateTimeImmutable($endRaw) : $start->modify('+1 hour');
        $status = strtolower(trim((string) ($row['event_status'] ?? 'pending')));
        $color = $status === 'confirmed' ? 'emerald' : ($status === 'cancelled' ? 'rose' : 'amber');

        $petId = (int) ($row['pet_id'] ?? 0);
        $title = trim((string) ($row['event_title'] ?? 'Evento'));
        $petName = trim((string) ($row['pet_name'] ?? 'Mascota'));

        $calendar_provider_events[] = [
            'id' => 'clientes_peludos:' . (int) ($row['id'] ?? 0),
            'source' => 'clientes_peludos',
            'type' => 'clientes_peludos_event',
            'entity_type' => 'clientes_peludos_agenda',
            'entity_id' => (int) ($row['id'] ?? 0),
            'title' => $title . ' · ' . $petName,
            'start_at' => $start,
            'end_at' => $end,
            'all_day' => false,
            'status' => $status,
            'color' => $color,
            'icon' => 'fa-dog',
            'href' => 'router.php?view=calendario&action=preview_clientes_peludos_event&id=' . (int) ($row['id'] ?? 0),
            'context' => 'client',
            'context_id' => (int) ($row['client_id'] ?? 0),
            'client_id' => (int) ($row['client_id'] ?? 0),
            'is_draggable' => false,
            'is_resizable' => false,
            'permissions' => [
                'can_view' => true,
                'can_move' => false,
                'can_resize' => false,
                'can_edit' => false,
            ],
            'meta' => [
                'pet_id' => $petId,
                'pet_name' => $petName,
                'notes' => (string) ($row['notes'] ?? ''),
            ],
        ];
    }
} catch (Throwable $e) {
}
