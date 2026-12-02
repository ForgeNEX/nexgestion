<?php
/**
 * Calendar event preview (core_calendar_events)
 * Expected: $calendarEventPreview (array)
 */
$event = is_array($calendarEventPreview ?? null) ? $calendarEventPreview : [];
$eventType = strtolower(trim((string) ($event['event_type'] ?? 'event')));
$title = trim((string) ($event['title'] ?? 'Evento'));
$location = trim((string) ($event['location'] ?? ''));
$descriptionRaw = (string) ($event['description'] ?? '');
$startAt = trim((string) ($event['start_at'] ?? ''));
$endAt = trim((string) ($event['end_at'] ?? ''));
$allDay = (int) ($event['all_day'] ?? 0) === 1;
$notifyPolicy = trim((string) ($event['notify_policy'] ?? 'staff_and_clients'));
$clientName = trim((string) ($event['client_name'] ?? ''));
$prospectName = trim((string) ($event['prospect_name'] ?? ''));
$ownerName = trim((string) ($event['owner_name'] ?? ''));
$visibilityScope = strtolower(trim((string) ($event['visibility_scope'] ?? 'shared')));
$visibilityLabel = $visibilityScope === 'private' ? 'Privado' : 'Equipo';
$meetingChannel = trim((string) ($event['meeting_channel'] ?? ''));
$meetingLink = trim((string) ($event['meeting_link'] ?? ''));
$meetingDurationMinutes = (int) ($event['meeting_duration_minutes'] ?? 0);
$reminderPolicy = trim((string) ($event['reminder_policy'] ?? 'inherit'));
$reminderWindows = trim((string) ($event['reminder_windows'] ?? ''));
$reminderTargets = trim((string) ($event['reminder_targets'] ?? ''));
$invitees = is_array($event['invitees'] ?? null) ? $event['invitees'] : [];

$meetingMeta = [];
$description = trim($descriptionRaw);
$moduleMetaTokens = [];
$prefix = '[[MEETING_META]]';
$pos = mb_strpos($descriptionRaw, $prefix, 0, 'UTF-8');
if ($pos !== false) {
    $description = trim(mb_substr($descriptionRaw, 0, $pos, 'UTF-8'));
    $metaRaw = trim(mb_substr($descriptionRaw, $pos + mb_strlen($prefix, 'UTF-8'), null, 'UTF-8'));
    $decoded = json_decode($metaRaw, true);
    if (is_array($decoded)) {
        $meetingMeta = $decoded;
    }
}
if ($meetingChannel === '' && trim((string) ($meetingMeta['channel'] ?? '')) !== '') {
    $meetingChannel = trim((string) ($meetingMeta['channel'] ?? ''));
}
if ($meetingLink === '' && trim((string) ($meetingMeta['link'] ?? '')) !== '') {
    $meetingLink = trim((string) ($meetingMeta['link'] ?? ''));
}
if ($meetingDurationMinutes <= 0 && (int) ($meetingMeta['duration'] ?? 0) > 0) {
    $meetingDurationMinutes = (int) ($meetingMeta['duration'] ?? 0);
}
if ($reminderWindows === '' && trim((string) ($meetingMeta['reminder'] ?? '')) !== '') {
    $reminderWindows = trim((string) ($meetingMeta['reminder'] ?? ''));
}
if (preg_match_all('/\[\[([A-Z0-9_]+):(.*?)\]\]/u', $description, $metaMatches, PREG_SET_ORDER)) {
    foreach ($metaMatches as $match) {
        $rawKey = strtoupper(trim((string) ($match[1] ?? '')));
        $rawValue = trim((string) ($match[2] ?? ''));
        if ($rawKey === '' || $rawValue === '') {
            continue;
        }
        $label = match ($rawKey) {
            'SWIM_MODULE' => 'Programa',
            'SWIM_ALLOWED' => 'Permitido',
            'SWIM_CAPACITY' => 'Capacidad',
            default => ucwords(strtolower(str_replace('_', ' ', $rawKey))),
        };
        $moduleMetaTokens[] = [
            'label' => $label,
            'value' => $rawValue,
        ];
    }
    $description = trim((string) preg_replace('/\[\[[A-Z0-9_]+:.*?\]\]/u', '', $description));
}

$formatWhen = static function (string $value): string {
    $ts = strtotime($value);
    return $ts ? date('d/m/Y H:i', $ts) : 'Sin fecha';
};
?>
<div class="space-y-4">
    <div class="flex items-start justify-between gap-2">
        <h4 class="text-lg font-semibold text-primary"><?php echo s($title); ?></h4>
        <span class="label-mono text-[10px] px-2 py-1 rounded <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($eventType); ?></span>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">
        <p><strong>Inicio:</strong> <?php echo s($formatWhen($startAt)); ?></p>
        <p><strong>Fin:</strong> <?php echo s($formatWhen($endAt)); ?></p>
        <p><strong>Todo el día:</strong> <?php echo $allDay ? 'Sí' : 'No'; ?></p>
        <p><strong>Visibilidad:</strong> <?php echo s($visibilityLabel); ?></p>
        <p><strong>Notificación:</strong> <?php echo s($notifyPolicy); ?></p>
        <?php if ($clientName !== ''): ?><p><strong>Cliente:</strong> <a href="<?php echo s('router.php?view=clientes&modo=detalle&id=' . (int) ($event['client_id'] ?? 0)); ?>" class="text-indigo-700 hover:underline"><?php echo s($clientName); ?></a></p><?php endif; ?>
        <?php if ($prospectName !== ''): ?><p><strong>Lead:</strong> <a href="<?php echo s('router.php?view=prospectos&modo=detalle&id=' . (int) ($event['prospect_id'] ?? 0)); ?>" class="text-indigo-700 hover:underline"><?php echo s($prospectName); ?></a></p><?php endif; ?>
        <?php if ($ownerName !== ''): ?><p><strong>Creado por:</strong> <?php echo s($ownerName); ?></p><?php endif; ?>
    </div>
    <?php if ($location !== ''): ?>
        <div class="rounded border border-secondary/20 bg-neutral/20 p-3 text-sm">
            <p><strong>Ubicación:</strong> <?php echo s($location); ?></p>
        </div>
    <?php endif; ?>
    <?php if ($eventType === 'meeting' && ($meetingChannel !== '' || $meetingLink !== '' || $meetingDurationMinutes > 0 || $reminderWindows !== '' || $reminderPolicy === 'none')): ?>
        <div class="rounded border border-indigo-200 bg-indigo-50 p-3 text-sm space-y-1">
            <?php if ($meetingChannel !== ''): ?><p><strong>Canal:</strong> <?php echo s($meetingChannel); ?></p><?php endif; ?>
            <?php if ($meetingDurationMinutes > 0): ?><p><strong>Duración:</strong> <?php echo $meetingDurationMinutes; ?> min</p><?php endif; ?>
            <?php if ($reminderPolicy === 'none' || $reminderWindows !== ''): ?><p><strong>Recordatorio:</strong> <?php echo s($reminderPolicy === 'none' ? 'none' : $reminderWindows); ?></p><?php endif; ?>
            <?php if ($reminderTargets !== ''): ?><p><strong>Destinatarios recordatorio:</strong> <?php echo s($reminderTargets); ?></p><?php endif; ?>
            <?php if ($meetingLink !== ''): ?>
                <p><strong>Enlace:</strong> <a href="<?php echo s($meetingLink); ?>" target="_blank" rel="noopener noreferrer" class="text-indigo-700 hover:underline"><?php echo s($meetingLink); ?></a></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($invitees)): ?>
        <div class="rounded border border-secondary/20 bg-neutral/20 p-3">
            <p class="label-mono text-[10px] text-secondary mb-2">Invitados externos</p>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($invitees as $invitee): ?>
                    <?php $inviteeEmail = trim((string) ($invitee['email'] ?? '')); ?>
                    <?php if ($inviteeEmail === '') { continue; } ?>
                    <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs <?php echo ui_badge_skin_classes('neutral'); ?>">
                        <strong><?php echo s(trim((string) ($invitee['name'] ?? '')) ?: 'Invitado'); ?></strong>
                        <span><?php echo s($inviteeEmail); ?></span>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php if (!empty($moduleMetaTokens)): ?>
        <div class="rounded border border-secondary/20 bg-neutral/20 p-3">
            <p class="label-mono text-[10px] text-secondary mb-2">Contexto del módulo</p>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($moduleMetaTokens as $token): ?>
                    <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs <?php echo ui_badge_skin_classes('neutral'); ?>">
                        <strong><?php echo s((string) ($token['label'] ?? 'Dato')); ?>:</strong>
                        <span><?php echo s((string) ($token['value'] ?? '')); ?></span>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($description !== ''): ?>
        <div class="rounded border border-secondary/20 bg-white p-3 text-sm whitespace-pre-wrap"><?php echo s($description); ?></div>
    <?php endif; ?>
</div>
