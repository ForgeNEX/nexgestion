<?php
$item = is_array($docuinmoCalendarPreview ?? null) ? $docuinmoCalendarPreview : [];
$title = trim((string) ($item['item_label'] ?? 'Vencimiento documental'));
$status = trim((string) ($item['estado_item'] ?? 'pendiente'));
$phase = trim((string) ($item['phase'] ?? ''));
$deadlineRaw = trim((string) ($item['vencimiento_at'] ?? ''));
$deadlineTs = $deadlineRaw !== '' ? strtotime($deadlineRaw) : false;
$deadline = $deadlineTs ? date('d/m/Y', $deadlineTs) : 'Sin fecha';
$expedienteTitulo = trim((string) ($item['expediente_titulo'] ?? ''));
$clientName = trim((string) ($item['client_name'] ?? ''));
$propertyAddress = trim((string) ($item['property_address'] ?? ''));
$notes = trim((string) ($item['observaciones'] ?? ''));
$isRequired = (int) ($item['obligatorio'] ?? 0) === 1;
$statusTone = strtolower($status) === 'validado' ? 'emerald' : (strtolower($status) === 'entregado' ? 'sky' : 'amber');
$statusClasses = match ($statusTone) {
    'emerald' => ui_badge_classes('success', 'soft', 'sm'),
    'sky' => ui_badge_classes('info', 'soft', 'sm'),
    default => ui_badge_classes('warning', 'soft', 'sm'),
};
?>
<div class="space-y-4">
    <div class="flex items-start justify-between gap-3">
        <div class="space-y-1">
            <p class="label-mono text-[10px] text-secondary">DOCUINMO</p>
            <h4 class="text-lg font-semibold text-primary"><?php echo s($title); ?></h4>
            <?php if ($expedienteTitulo !== ''): ?>
                <p class="text-sm text-secondary"><?php echo s($expedienteTitulo); ?></p>
            <?php endif; ?>
        </div>
        <span class="<?php echo s($statusClasses); ?>">
            <?php echo s($status !== '' ? $status : 'pendiente'); ?>
        </span>
    </div>
    <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
        <div class="rounded border border-secondary/15 bg-neutral/20 p-3">
            <p class="label-mono text-[10px] text-secondary">Vence</p>
            <p class="mt-1 text-base font-semibold text-primary"><?php echo s($deadline); ?></p>
        </div>
        <div class="rounded border border-secondary/15 bg-neutral/20 p-3">
            <p class="label-mono text-[10px] text-secondary">Fase</p>
            <p class="mt-1 text-base font-semibold text-primary"><?php echo s($phase !== '' ? $phase : 'Sin fase'); ?></p>
        </div>
        <div class="rounded border border-secondary/15 bg-neutral/20 p-3">
            <p class="label-mono text-[10px] text-secondary">Tipo</p>
            <p class="mt-1 text-base font-semibold text-primary"><?php echo $isRequired ? 'Obligatorio' : 'Opcional'; ?></p>
        </div>
    </div>
    <div class="grid grid-cols-1 gap-2 text-sm md:grid-cols-2">
        <?php if ($clientName !== ''): ?><p><strong>Cliente:</strong> <?php echo s($clientName); ?></p><?php endif; ?>
        <?php if (trim((string) ($item['operacion_tipo'] ?? '')) !== ''): ?><p><strong>Operación:</strong> <?php echo s((string) ($item['operacion_tipo'] ?? '')); ?></p><?php endif; ?>
        <?php if (trim((string) ($item['current_phase'] ?? '')) !== ''): ?><p><strong>Fase actual expediente:</strong> <?php echo s((string) ($item['current_phase'] ?? '')); ?></p><?php endif; ?>
        <?php if (trim((string) ($item['expediente_estado'] ?? '')) !== ''): ?><p><strong>Estado expediente:</strong> <?php echo s((string) ($item['expediente_estado'] ?? '')); ?></p><?php endif; ?>
    </div>
    <?php if ($propertyAddress !== ''): ?>
        <div class="rounded border border-secondary/20 bg-white p-3 text-sm">
            <p><strong>Inmueble:</strong> <?php echo s($propertyAddress); ?></p>
        </div>
    <?php endif; ?>
    <?php if ($notes !== ''): ?>
        <div class="rounded border border-secondary/20 bg-white p-3 text-sm whitespace-pre-wrap"><?php echo s($notes); ?></div>
    <?php endif; ?>
</div>
