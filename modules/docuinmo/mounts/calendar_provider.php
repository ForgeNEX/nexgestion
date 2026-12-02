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
    $stmt = $ctxPdo->prepare("
        SELECT i.id AS item_id, i.item_label, i.estado_item, i.vencimiento_at,
               e.id AS expediente_id, e.client_id, e.titulo
        FROM mod_docuinmo_expediente_items i
        INNER JOIN mod_docuinmo_expedientes e ON e.id = i.expediente_id
        WHERE i.vencimiento_at IS NOT NULL
          AND i.estado_item <> 'validado'
          AND i.vencimiento_at >= :start
          AND i.vencimiento_at < :end
        ORDER BY i.vencimiento_at ASC, i.id ASC
    ");
    $stmt->execute([
        ':start' => $ctxStart->format('Y-m-d H:i:s'),
        ':end' => $ctxEnd->format('Y-m-d H:i:s'),
    ]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $start = strtotime((string) ($r['vencimiento_at'] ?? ''));
        if ($start === false) {
            continue;
        }
        $at = (new DateTimeImmutable())->setTimestamp($start);
        $calendar_provider_events[] = [
            'id' => 'docuinmo:' . (int) ($r['item_id'] ?? 0),
            'source' => 'docuinmo',
            'type' => 'docuinmo_vencimiento',
            'entity_type' => 'docuinmo_item',
            'entity_id' => (int) ($r['item_id'] ?? 0),
            'title' => 'DocuInmo · ' . trim((string) ($r['item_label'] ?? 'Documento')),
            'start_at' => $at,
            'end_at' => $at,
            'all_day' => true,
            'status' => trim((string) ($r['estado_item'] ?? 'pendiente')),
            'color' => 'amber',
            'icon' => 'fa-file-circle-exclamation',
            'href' => 'router.php?view=calendario&action=preview_docuinmo_item&id=' . (int) ($r['item_id'] ?? 0),
            'context' => 'client',
            'context_id' => (int) ($r['client_id'] ?? 0),
            'client_id' => (int) ($r['client_id'] ?? 0),
            'is_draggable' => false,
            'is_resizable' => false,
            'permissions' => ['can_view' => true, 'can_move' => false, 'can_resize' => false, 'can_edit' => false],
            'meta' => [
                'expediente_id' => (int) ($r['expediente_id'] ?? 0),
                'expediente_titulo' => (string) ($r['titulo'] ?? ''),
            ],
        ];
    }
} catch (Throwable $e) {
}
