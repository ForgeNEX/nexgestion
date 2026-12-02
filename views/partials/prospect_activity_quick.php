<?php
declare(strict_types=1);

$payload = isset($prospect_activity_quick_result) && is_array($prospect_activity_quick_result)
    ? $prospect_activity_quick_result
    : ['ok' => false, 'error' => 'Respuesta inválida.'];

$esc = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

if (!($payload['ok'] ?? false)) {
    http_response_code(422);
    ?>
    <div class="rounded-md border border-red-500/30 bg-red-500/10 p-3">
        <p class="label-mono text-[10px] text-red-700"><?php echo $esc((string) ($payload['error'] ?? 'No se pudo cargar la actividad rápida.')); ?></p>
    </div>
    <?php
    return;
}

$prospectId = (int) ($payload['prospect_id'] ?? 0);
$notes = trim((string) ($payload['notes'] ?? ''));
$interactions = is_array($payload['interactions'] ?? null) ? $payload['interactions'] : [];
$followups = is_array($payload['followups'] ?? null) ? $payload['followups'] : [];
$campaigns = is_array($payload['campaigns'] ?? null) ? $payload['campaigns'] : [];
$metrics = is_array($payload['metrics'] ?? null) ? $payload['metrics'] : [];
$signals = '';
if (isset($gestor_modulos) && is_object($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
    ob_start();
    $gestor_modulos->do_hook('prospect_profile_signals', $prospectId, ['surface' => 'quick_activity']);
    $signals = trim((string) ob_get_clean());
}
?>
<div class="space-y-3" data-prospect-activity-html="1" data-prospect-id="<?php echo $prospectId; ?>">
    <div class="grid grid-cols-3 gap-2">
        <div class="rounded-md border border-violet-500/20 bg-violet-500/10 p-2"><p class="label-mono text-[9px] text-violet-700">NOTAS</p><p class="text-lg font-display font-bold text-primary"><?php echo !empty($metrics['has_notes']) ? '1' : '0'; ?></p></div>
        <div class="rounded-md border border-blue-500/20 bg-blue-500/10 p-2"><p class="label-mono text-[9px] text-blue-700">ACTIVIDAD</p><p class="text-lg font-display font-bold text-primary"><?php echo (int) ($metrics['interactions'] ?? 0); ?></p></div>
        <div class="rounded-md border border-amber-500/20 bg-amber-500/10 p-2"><p class="label-mono text-[9px] text-amber-700">PENDIENTES</p><p class="text-lg font-display font-bold text-primary"><?php echo (int) ($metrics['followups'] ?? 0); ?></p></div>
    </div>
    <?php if ($signals !== ''): ?>
        <section class="rounded-md border border-tertiary/20 bg-tertiary/5 p-3">
            <p class="label-mono text-[9px] text-tertiary mb-2">SEÑALES CONECTADAS</p>
            <?php echo $signals; ?>
        </section>
    <?php endif; ?>
    <details open class="group rounded-md border border-secondary/15 bg-neutral/30">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Notas comerciales</h4><span class="label-mono text-[9px] text-secondary group-open:rotate-180 transition-transform">⌄</span></summary>
        <p class="border-t border-secondary/10 px-3 pb-3 pt-2 text-sm text-primary whitespace-pre-line"><?php echo $esc($notes !== '' ? $notes : 'Sin notas registradas.'); ?></p>
    </details>
    <details open class="group rounded-md border border-secondary/15 bg-neutral/30">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Últimas interacciones</h4><span class="label-mono text-[9px] text-secondary"><?php echo count($interactions); ?> · ⌄</span></summary>
        <div class="space-y-2 border-t border-secondary/10 px-3 pb-3 pt-3">
        <?php if (empty($interactions)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin interacciones registradas.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach (array_slice($interactions, 0, 6) as $row): ?>
                    <article class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                        <div class="flex items-center gap-1 mb-1">
                            <span class="<?php echo ui_badge_classes('info', 'soft', 'sm'); ?>"><?php echo $esc((string) ($row['interaction_type'] ?? 'general')); ?></span>
                            <span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>"><?php echo $esc((string) ($row['outcome'] ?? 'pendiente')); ?></span>
                        </div>
                        <p class="text-xs text-primary whitespace-pre-line"><?php echo $esc((string) ($row['summary'] ?? '')); ?></p>
                        <p class="label-mono text-[9px] text-secondary mt-1"><?php echo $esc((string) ($row['created_at'] ?? '')); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </details>
    <details open class="group rounded-md border border-secondary/15 bg-neutral/30">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Seguimientos pendientes</h4><span class="label-mono text-[9px] text-secondary"><?php echo count($followups); ?> · ⌄</span></summary>
        <div class="border-t border-secondary/10 px-3 pb-3 pt-3">
        <?php if (empty($followups)): ?>
            <p class="label-mono text-[10px] text-secondary">No hay seguimientos con fecha.</p>
        <?php else: ?>
            <ul class="space-y-2">
                <?php foreach (array_slice($followups, 0, 6) as $fu): ?>
                    <li class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                        <p class="text-xs text-primary"><?php echo $esc((string) ($fu['next_step'] ?? $fu['summary'] ?? 'Seguimiento')); ?></p>
                        <p class="label-mono text-[9px] text-secondary mt-1"><?php echo $esc((string) ($fu['next_step_at'] ?? '')); ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        </div>
    </details>
    <details class="group rounded-md border border-secondary/15 bg-neutral/30">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Campañas incluyentes</h4><span class="label-mono text-[9px] text-secondary"><?php echo count($campaigns); ?> · ⌄</span></summary>
        <div class="space-y-2 border-t border-secondary/10 px-3 pb-3 pt-3">
            <p class="label-mono text-[9px] text-secondary">Coinciden con la provincia o ciudad del prospecto. No confirman un envío individual.</p>
            <?php if (empty($campaigns)): ?>
                <p class="label-mono text-[10px] text-secondary">No hay campañas que incluyan a este prospecto por filtros actuales.</p>
            <?php else: ?>
                <?php foreach ($campaigns as $campaign): ?>
                    <?php
                    $status = strtolower(trim((string) ($campaign['status'] ?? 'draft')));
                    $statusClass = $status === 'sent'
                        ? ui_badge_classes('success', 'soft', 'sm')
                        : ($status === 'scheduled' ? ui_badge_classes('info', 'soft', 'sm') : ui_badge_classes('neutral', 'soft', 'sm'));
                    ?>
                    <article class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                        <div class="flex flex-wrap items-center justify-between gap-2"><p class="min-w-0 text-xs font-semibold text-primary"><?php echo $esc((string) ($campaign['subject'] ?? 'Campaña')); ?></p><span class="shrink-0 <?php echo $statusClass; ?>"><?php echo $esc((string) ($campaign['status'] ?? 'draft')); ?></span></div>
                        <p class="mt-1 label-mono text-[9px] text-secondary">Programada: <?php echo $esc((string) (($campaign['scheduled_at'] ?? '') !== '' ? $campaign['scheduled_at'] : 'No programada')); ?></p>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </details>
    <details class="group rounded-md border border-secondary/15 bg-neutral/30">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Agenda y tareas</h4><span class="label-mono text-[9px] text-secondary">PRÓXIMAMENTE · ⌄</span></summary>
        <p class="border-t border-secondary/10 px-3 pb-3 pt-2 label-mono text-[10px] text-secondary">Las tareas vinculadas y las señales de módulos aparecerán aquí sin repetir el perfil.</p>
    </details>
</div>
