<?php
$event = is_array($petCalendarPreview ?? null) ? $petCalendarPreview : [];
$title = trim((string) ($event['event_title'] ?? 'Evento'));
$petName = trim((string) ($event['pet_name'] ?? 'Mascota'));
$breed = trim((string) ($event['breed'] ?? ''));
$ownerName = trim((string) ($event['client_name'] ?? '')) !== '' ? trim((string) ($event['client_name'] ?? '')) : trim((string) ($event['owner_name'] ?? ''));
$ownerPhone = trim((string) ($event['owner_phone'] ?? ''));
$status = trim((string) ($event['event_status'] ?? 'pending'));
$notes = trim((string) ($event['notes'] ?? ''));
$petStatus = trim((string) ($event['pet_status'] ?? ''));
$lastService = trim((string) ($event['last_service'] ?? ''));
$startTs = strtotime((string) ($event['event_start'] ?? ''));
$endTs = strtotime((string) ($event['event_end'] ?? ''));
$ageYears = (int) ($event['age_years'] ?? 0);
$when = $startTs ? date('d/m/Y H:i', $startTs) : 'Sin fecha';
$duration = ($startTs && $endTs && $endTs > $startTs) ? (int) round(($endTs - $startTs) / 60) : 0;
$statusTone = $status === 'confirmed' ? 'emerald' : ($status === 'cancelled' ? 'rose' : 'amber');
$statusClasses = match ($statusTone) {
    'emerald' => ui_badge_classes('success', 'soft', 'sm'),
    'rose' => ui_badge_classes('danger', 'soft', 'sm'),
    default => ui_badge_classes('warning', 'soft', 'sm'),
};
?>
<div class="space-y-4">
    <div class="flex items-start justify-between gap-3">
        <div class="space-y-1">
            <p class="label-mono text-[10px] text-secondary">CLIENTES PELUDOS</p>
            <h4 class="text-lg font-semibold text-primary"><?php echo s($title); ?></h4>
            <p class="text-sm text-secondary"><?php echo s($petName); ?><?php echo $breed !== '' ? ' · ' . s($breed) : ''; ?></p>
        </div>
        <span class="<?php echo s($statusClasses); ?>">
            <?php echo s($status !== '' ? $status : 'pending'); ?>
        </span>
    </div>
    <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
        <div class="rounded border border-secondary/15 bg-neutral/20 p-3">
            <p class="label-mono text-[10px] text-secondary">Cita</p>
            <p class="mt-1 text-base font-semibold text-primary"><?php echo s($when); ?></p>
        </div>
        <div class="rounded border border-secondary/15 bg-neutral/20 p-3">
            <p class="label-mono text-[10px] text-secondary">Duración</p>
            <p class="mt-1 text-base font-semibold text-primary"><?php echo $duration > 0 ? $duration . ' min' : 'Sin fin'; ?></p>
        </div>
        <div class="rounded border border-secondary/15 bg-neutral/20 p-3">
            <p class="label-mono text-[10px] text-secondary">Estado mascota</p>
            <p class="mt-1 text-base font-semibold text-primary"><?php echo s($petStatus !== '' ? $petStatus : 'activo'); ?></p>
        </div>
    </div>
    <div class="grid grid-cols-1 gap-2 text-sm md:grid-cols-2">
        <?php if ($ownerName !== ''): ?><p><strong>Propietario:</strong> <?php echo s($ownerName); ?></p><?php endif; ?>
        <?php if ($ownerPhone !== ''): ?><p><strong>Teléfono:</strong> <?php echo s($ownerPhone); ?></p><?php endif; ?>
        <?php if ($ageYears > 0): ?><p><strong>Edad:</strong> <?php echo $ageYears; ?> años</p><?php endif; ?>
        <?php if ($lastService !== ''): ?><p><strong>Último servicio:</strong> <?php echo s($lastService); ?></p><?php endif; ?>
    </div>
    <?php if ($notes !== ''): ?>
        <div class="rounded border border-secondary/20 bg-white p-3 text-sm whitespace-pre-wrap"><?php echo s($notes); ?></div>
    <?php endif; ?>
</div>
