<?php
/**
 * Prospect preview for calendar modal
 * Expected: $prospectPreview (array)
 */
$prospect = is_array($prospectPreview ?? null) ? $prospectPreview : [];
$name = trim((string) ($prospect['name'] ?? 'Lead'));
$email = trim((string) ($prospect['email'] ?? ''));
$phone = trim((string) ($prospect['phone'] ?? ''));
$source = trim((string) ($prospect['source'] ?? ''));
$status = trim((string) ($prospect['status'] ?? 'nuevo'));
$prospectType = trim((string) ($prospect['prospect_type'] ?? 'persona'));
$createdAt = trim((string) ($prospect['created_at'] ?? ''));
$notes = trim((string) ($prospect['notes'] ?? ''));
$detailUrl = 'router.php?view=prospectos&modo=detalle&id=' . (int) ($prospect['id'] ?? 0);
$formatWhen = static function (string $value): string {
    $ts = strtotime($value);
    return $ts ? date('d/m/Y H:i', $ts) : 'Sin fecha';
};
?>
<article class="space-y-4">
    <section class="rounded-[24px] border border-secondary/15 bg-[linear-gradient(135deg,rgba(244,63,94,.08),rgba(255,255,255,.98))] p-5 shadow-xs">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Lead #<?php echo (int) ($prospect['id'] ?? 0); ?></p>
                <h4 class="mt-2 text-3xl font-display font-bold text-primary leading-tight"><?php echo s($name); ?></h4>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="<?php echo ui_badge_classes('danger', 'soft', 'md', true); ?>"><?php echo s($status); ?></span>
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-[11px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($prospectType !== '' ? $prospectType : 'general'); ?></span>
                    <?php if ($source !== ''): ?>
                        <span class="inline-flex items-center rounded-full px-3 py-1 text-[11px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($source); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="rounded-[20px] bg-primary text-white px-4 py-3 text-right shadow-xs">
                <p class="label-mono text-[10px] uppercase tracking-[0.16em] text-white/70">Alta</p>
                <p class="mt-1 text-sm font-semibold"><?php echo s($formatWhen($createdAt)); ?></p>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="rounded-[18px] border border-secondary/15 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Email</p>
            <p class="mt-2 text-sm text-primary break-all"><?php echo s($email !== '' ? $email : 'Sin email'); ?></p>
        </div>
        <div class="rounded-[18px] border border-secondary/15 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Teléfono</p>
            <p class="mt-2 text-sm text-primary"><?php echo s($phone !== '' ? $phone : 'Sin teléfono'); ?></p>
        </div>
    </section>

    <?php if ($notes !== ''): ?>
        <section class="rounded-[20px] border border-secondary/15 bg-white p-4 shadow-xs">
            <p class="label-mono text-[10px] text-secondary mb-3">Notas</p>
            <div class="text-sm leading-relaxed text-primary whitespace-pre-wrap"><?php echo s($notes); ?></div>
        </section>
    <?php endif; ?>

    <div class="flex justify-end">
        <button
            type="button"
            hx-get="<?php echo s($detailUrl); ?>"
            hx-target="#main-content"
            class="<?php echo ui_button_classes('primary', 'md'); ?>"
        >Abrir ficha del lead</button>
    </div>
</article>
