<?php
/**
 * @var array<string,mixed>|null $taskPreview
 */
if (!function_exists('s')) {
    require_once __DIR__ . '/../../helpers.php';
}
$task = is_array($taskPreview ?? null) ? $taskPreview : [];
$status = (string) ($task['status'] ?? 'por_hacer');
$priority = (string) ($task['priority'] ?? 'media');
$related = trim((string) ($task['client_name'] ?? '')) !== ''
    ? 'Cliente: ' . (string) ($task['client_name'] ?? '')
    : (trim((string) ($task['prospect_name'] ?? '')) !== '' ? 'Lead: ' . (string) ($task['prospect_name'] ?? '') : 'General');
$detailUrl = 'router.php?view=tareas&modo=lista&reset_view=1&task_id=' . (int) ($task['id'] ?? 0);
?>
<article class="space-y-4">
    <section class="rounded-[24px] border border-secondary/15 bg-[linear-gradient(135deg,rgba(16,185,129,.08),rgba(255,255,255,.98))] p-5 shadow-xs">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Tarea</p>
                <h4 class="mt-2 text-3xl font-display font-bold text-primary leading-tight"><?php echo s((string) ($task['title'] ?? 'Sin título')); ?></h4>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="<?php echo ui_badge_classes('success', 'soft', 'md', true); ?>"><?php echo s($status); ?></span>
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-[11px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($priority); ?></span>
                </div>
            </div>
            <div class="rounded-[20px] bg-primary text-white px-4 py-3 text-right shadow-xs">
                <p class="label-mono text-[10px] uppercase tracking-[0.16em] text-white/70">Vencimiento</p>
                <p class="mt-1 text-sm font-semibold"><?php echo s((string) ($task['due_at'] ?? 'Sin fecha')); ?></p>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="rounded-[18px] border border-secondary/15 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Inicio</p>
            <p class="mt-2 text-sm text-primary"><?php echo s((string) ($task['start_at'] ?? 'Sin fecha')); ?></p>
        </div>
        <div class="rounded-[18px] border border-secondary/15 bg-surface p-4">
            <p class="label-mono text-[10px] text-secondary">Relacionado</p>
            <p class="mt-2 text-sm text-primary"><?php echo s($related); ?></p>
        </div>
    </section>

    <section class="rounded-[20px] border border-secondary/15 bg-white p-4 shadow-xs">
        <p class="label-mono text-[10px] text-secondary mb-3">Descripción</p>
        <div class="text-sm leading-relaxed text-primary whitespace-pre-wrap"><?php echo s((string) ($task['description'] ?? 'Sin descripción.')); ?></div>
        <p class="label-mono text-[10px] text-secondary mt-4">Creada por: <?php echo s((string) ($task['creator_name'] ?? 'Sistema')); ?></p>
    </section>

    <div class="flex justify-end">
        <button
            type="button"
            hx-get="<?php echo s($detailUrl); ?>"
            hx-target="#main-content"
            class="<?php echo ui_button_classes('primary', 'md'); ?>"
        >Abrir en tareas</button>
    </div>
</article>
