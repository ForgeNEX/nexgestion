<?php
declare(strict_types=1);

$payload = isset($client_activity_quick_result) && is_array($client_activity_quick_result)
    ? $client_activity_quick_result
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

$notes = is_array($payload['notes'] ?? null) ? $payload['notes'] : [];
$interactions = is_array($payload['interactions'] ?? null) ? $payload['interactions'] : [];
$followups = is_array($payload['followups'] ?? null) ? $payload['followups'] : [];
$tasks = is_array($payload['tasks'] ?? null) ? $payload['tasks'] : [];
$clientId = (int) ($payload['client_id'] ?? 0);
$moduleSignalsHtml = '';
if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
    ob_start();
    try {
        $gestor_modulos->do_hook('client_profile_signals', $clientId, ['surface' => 'quick_activity']);
    } catch (Throwable $e) {
        error_log('Error cargando señales de perfil de cliente: ' . $e->getMessage());
    }
    $moduleSignalsHtml = trim((string) ob_get_clean());
}
?>
<div class="space-y-4" data-client-activity-html="1" data-client-id="<?php echo $clientId; ?>">
    <div class="grid grid-cols-3 gap-2">
        <div class="rounded-md border border-violet-500/25 bg-violet-500/10 p-2"><p class="label-mono text-[8px] text-violet-700">NOTAS</p><p class="mt-1 font-display text-lg font-bold text-primary"><?php echo count($notes); ?></p></div>
        <div class="rounded-md border border-blue-500/25 bg-blue-500/10 p-2"><p class="label-mono text-[8px] text-blue-700">ACTIVIDAD</p><p class="mt-1 font-display text-lg font-bold text-primary"><?php echo count($interactions); ?></p></div>
        <div class="rounded-md border border-amber-500/25 bg-amber-500/10 p-2"><p class="label-mono text-[8px] text-amber-700">PENDIENTES</p><p class="mt-1 font-display text-lg font-bold text-primary"><?php echo count($followups); ?></p></div>
    </div>

    <?php if ($moduleSignalsHtml !== ''): ?>
        <details open class="group rounded-md border border-tertiary/20 bg-tertiary/5">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Señales conectadas</h4><span class="label-mono text-[9px] text-tertiary group-open:rotate-180 transition-transform">⌄</span></summary>
            <div class="border-t border-tertiary/15 px-3 pb-3 pt-3"><?php echo $moduleSignalsHtml; ?></div>
        </details>
    <?php endif; ?>

    <details open class="group rounded-md border border-secondary/15 bg-neutral/30">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Notas comerciales</h4><span class="label-mono text-[9px] text-secondary group-open:rotate-180 transition-transform">⌄</span></summary>
        <div class="border-t border-secondary/10 px-3 pb-3">
        <?php if (empty($notes)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin notas registradas.</p>
        <?php else: ?>
            <div class="space-y-2">
                <?php foreach (array_slice($notes, 0, 6) as $note): ?>
                    <article class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                        <p class="text-xs text-primary whitespace-pre-line"><?php echo $esc((string) ($note['note'] ?? '')); ?></p>
                        <p class="label-mono text-[9px] text-secondary mt-1">
                            <?php echo $esc((string) (($note['user_name'] ?? '') !== '' ? $note['user_name'] : 'Sistema')); ?>
                            · <?php echo $esc((string) ($note['created_at'] ?? '')); ?>
                        </p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </div>
    </details>

    <details open class="group rounded-md border border-secondary/15 bg-neutral/30">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Últimas interacciones</h4><span class="label-mono text-[9px] text-secondary group-open:rotate-180 transition-transform">⌄</span></summary>
        <div class="border-t border-secondary/10 px-3 pb-3">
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

    <details class="group rounded-md border border-secondary/15 bg-neutral/30">
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Seguimientos pendientes</h4><span class="label-mono text-[9px] text-secondary group-open:rotate-180 transition-transform">⌄</span></summary>
        <div class="border-t border-secondary/10 px-3 pb-3">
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
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 p-3"><h4 class="font-display font-bold text-primary uppercase tracking-tight text-sm">Agenda de tareas</h4><span class="label-mono text-[9px] text-secondary group-open:rotate-180 transition-transform">⌄</span></summary>
        <div class="space-y-2 border-t border-secondary/10 px-3 pb-3 pt-3">
        <?php if (empty($tasks)): ?>
            <p class="label-mono text-[10px] text-secondary">Sin tareas vinculadas.</p>
        <?php else: ?>
            <?php foreach ($tasks as $task): ?>
                <?php $taskDone = in_array(strtolower((string) ($task['status'] ?? '')), ['completada', 'realizada'], true); ?>
                <article class="rounded-md border border-secondary/15 bg-surface/80 p-2">
                    <div class="flex items-start justify-between gap-2"><p class="text-xs font-semibold <?php echo $taskDone ? 'text-secondary line-through' : 'text-primary'; ?>"><?php echo $esc((string) ($task['title'] ?? 'Tarea')); ?></p><span class="shrink-0 rounded-md px-1.5 py-0.5 label-mono text-[8px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo $esc((string) ($task['status'] ?? 'pendiente')); ?></span></div>
                    <p class="mt-1 label-mono text-[8px] text-secondary">Vence: <?php echo $esc((string) (($task['due_at'] ?? '') !== '' ? $task['due_at'] : 'Sin fecha')); ?></p>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
        </div>
    </details>
</div>
