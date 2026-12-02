<?php
/**
 * @var array<string,mixed>|null $ticketPreview
 * @var array<int,array<string,mixed>>|null $ticketPreviewMessages
 */
if (!function_exists('s')) {
    require_once __DIR__ . '/../../helpers.php';
}
$ticket = is_array($ticketPreview ?? null) ? $ticketPreview : [];
$messages = is_array($ticketPreviewMessages ?? null) ? $ticketPreviewMessages : [];
$status = (string) ($ticket['status'] ?? 'open');
$priority = (string) ($ticket['priority'] ?? 'media');
$subject = (string) ($ticket['subject'] ?? 'Ticket');
$message = trim((string) ($ticket['message'] ?? ''));
$clientName = trim((string) ($ticket['client_name'] ?? ''));
$detailUrl = 'router.php?view=tickets_view&id=' . (int) ($ticket['id'] ?? 0);

$statusClass = ui_badge_classes('neutral', 'soft', 'sm');
$statusText = 'Cerrado';
if ($status === 'open') {
    $statusClass = ui_badge_classes('success', 'soft', 'sm');
    $statusText = 'Nuevo';
} elseif ($status === 'answered_customer') {
    $statusClass = ui_badge_classes('warning', 'soft', 'sm');
    $statusText = 'Respondió cliente';
} elseif ($status === 'answered_staff') {
    $statusClass = ui_badge_classes('info', 'soft', 'sm');
    $statusText = 'Respondido';
}
?>
<article class="space-y-4">
    <section class="rounded-[24px] border border-secondary/15 bg-[linear-gradient(135deg,rgba(245,158,11,.08),rgba(255,255,255,.98))] p-5 shadow-xs">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Ticket #<?php echo (int) ($ticket['id'] ?? 0); ?></p>
                <h4 class="mt-2 text-3xl font-display font-bold text-primary leading-tight"><?php echo s($subject); ?></h4>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span class="<?php echo s($statusClass); ?>"><?php echo s($statusText); ?></span>
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-[11px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($priority); ?></span>
                    <?php if ($clientName !== ''): ?>
                        <span class="inline-flex items-center rounded-full px-3 py-1 text-[11px] <?php echo ui_badge_skin_classes('neutral'); ?>"><?php echo s($clientName); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="rounded-[20px] bg-primary text-white px-4 py-3 text-right shadow-xs">
                <p class="label-mono text-[10px] uppercase tracking-[0.16em] text-white/70">Creado</p>
                <p class="mt-1 text-sm font-semibold"><?php echo s((string) ($ticket['created_at'] ?? 'Sin fecha')); ?></p>
            </div>
        </div>
    </section>

    <?php if (!empty($messages)): ?>
        <section class="space-y-3 max-h-[360px] overflow-y-auto pr-1">
            <?php foreach ($messages as $msg): ?>
                <?php
                $isStaff = (int) ($msg['is_staff_reply'] ?? 0) === 1;
                $bgClass = $isStaff ? 'bg-indigo-500/5 border-indigo-500/20' : 'bg-white border-secondary/10';
                $author = $isStaff ? ((string) ($msg['staff_name'] ?? 'Staff')) : ($clientName !== '' ? $clientName : 'Cliente');
                $createdAt = (string) ($msg['created_at'] ?? '');
                ?>
                <div class="rounded-[18px] border p-4 shadow-xs <?php echo s($bgClass); ?>">
                    <div class="flex justify-between items-center gap-3 mb-2">
                        <p class="font-semibold text-sm <?php echo $isStaff ? 'text-indigo-700' : 'text-primary'; ?>"><?php echo s($author); ?></p>
                        <p class="label-mono text-[9px] text-secondary"><?php echo s($createdAt !== '' ? date('d/m/Y H:i', strtotime($createdAt)) : ''); ?></p>
                    </div>
                    <div class="text-sm text-secondary whitespace-pre-wrap leading-relaxed"><?php echo s((string) ($msg['message'] ?? '')); ?></div>
                </div>
            <?php endforeach; ?>
        </section>
    <?php else: ?>
        <section class="rounded-[20px] border border-secondary/15 bg-white p-4 shadow-xs">
            <p class="label-mono text-[10px] text-secondary mb-3">Mensaje inicial</p>
            <div class="text-sm text-primary whitespace-pre-wrap leading-relaxed"><?php echo s($message !== '' ? $message : 'Sin detalle.'); ?></div>
        </section>
    <?php endif; ?>

    <div class="flex justify-end">
        <button
            type="button"
            hx-get="<?php echo s($detailUrl); ?>"
            hx-target="#main-content"
            class="<?php echo ui_button_classes('primary', 'md'); ?>"
        >Abrir ticket</button>
    </div>
</article>
