<?php
/**
 * Panel reutilizable de hilos de correo enlazados a una entidad CRM.
 *
 * Variables esperadas:
 * - $mailThreadsPanelEntityType
 * - $mailThreadsPanelEntityId
 * - $mailThreadsPanelTitle (opcional)
 * - $mailThreadsPanelDescription (opcional)
 * - $mailThreadsPanelActionBase
 * - $mailThreadsPanelLimit (opcional)
 */

$mailThreadsPanelEntityType = strtolower(trim((string) ($mailThreadsPanelEntityType ?? '')));
$mailThreadsPanelEntityId = max(0, (int) ($mailThreadsPanelEntityId ?? 0));
$mailThreadsPanelTitle = trim((string) ($mailThreadsPanelTitle ?? 'Correos vinculados'));
$mailThreadsPanelDescription = trim((string) ($mailThreadsPanelDescription ?? 'Conversaciones de correo ya normalizadas en el core y enlazadas a esta entidad.'));
$mailThreadsPanelActionBase = trim((string) ($mailThreadsPanelActionBase ?? ''));
$mailThreadsPanelLimit = max(1, min(12, (int) ($mailThreadsPanelLimit ?? 6)));
$mailThreadsPanelPage = max(1, (int) ($mailThreadsPanelPage ?? ($_GET['profile_page'] ?? 1)));

$mailThreadsPanelItems = [];
$mailThreadsPanelTotal = 0;
$mailThreadsPanelNeedsReply = 0;
$mailThreadsPanelError = '';

if ($mailThreadsPanelEntityType !== '' && $mailThreadsPanelEntityId > 0) {
    try {
        require_once __DIR__ . '/../../src/Mail/MailboxSchema.php';
        require_once __DIR__ . '/../../src/Mail/MailMonitoringService.php';

        $mailThreadsPanelService = new \App\Mail\MailMonitoringService($pdo);
        $mailThreadsPanelResult = $mailThreadsPanelService->listThreads([
            'entity_type' => $mailThreadsPanelEntityType,
            'entity_id' => $mailThreadsPanelEntityId,
            'limit' => $mailThreadsPanelLimit,
            'page' => $mailThreadsPanelPage,
        ]);

        $mailThreadsPanelItems = is_array($mailThreadsPanelResult['items'] ?? null) ? $mailThreadsPanelResult['items'] : [];
        $mailThreadsPanelTotal = max(0, (int) ($mailThreadsPanelResult['total'] ?? 0));
        $mailThreadsPanelPage = max(1, (int) ($mailThreadsPanelResult['page'] ?? $mailThreadsPanelPage));
        foreach ($mailThreadsPanelItems as $mailThreadsPanelItem) {
            if (!empty($mailThreadsPanelItem['needs_reply'])) {
                $mailThreadsPanelNeedsReply++;
            }
        }
    } catch (\Throwable $e) {
        $mailThreadsPanelError = 'No se pudo cargar el estado de correo para esta ficha.';
    }
}
?>
<?php include __DIR__ . '/profile_collection_styles.php'; ?>
<section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
        <div>
            <p class="label-mono text-[10px] text-secondary mb-2">Correo operativo</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s($mailThreadsPanelTitle); ?></h3>
            <p class="text-sm text-secondary mt-1"><?php echo s($mailThreadsPanelDescription); ?></p>
        </div>
        <div class="flex flex-wrap gap-2">
            <span class="inline-flex items-center rounded-md px-3 py-2 label-mono text-[10px] <?php echo ui_badge_skin_classes('neutral'); ?>">Hilos: <?php echo (int) $mailThreadsPanelTotal; ?></span>
            <span class="<?php echo ui_badge_classes($mailThreadsPanelNeedsReply > 0 ? 'amber' : 'emerald', 'soft', 'sm'); ?>"><?php echo $mailThreadsPanelNeedsReply > 0 ? 'Pendientes: ' . (int) $mailThreadsPanelNeedsReply : 'Sin pendientes'; ?></span>
        </div>
    </div>

    <?php if ($mailThreadsPanelError !== ''): ?>
        <div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-4 text-sm text-red-700">
            <?php echo s($mailThreadsPanelError); ?>
        </div>
    <?php elseif ($mailThreadsPanelItems === []): ?>
        <div class="rounded-2xl border border-dashed border-secondary/20 bg-neutral px-4 py-5 text-sm text-secondary">
            No hay hilos de correo enlazados todavía a esta entidad.
        </div>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($mailThreadsPanelItems as $thread): ?>
                <?php
                $threadLastAt = trim((string) ($thread['last_message_at'] ?? ''));
                $threadUrl = $mailThreadsPanelActionBase . '&action=mail_thread_detail&thread_id=' . (int) ($thread['id'] ?? 0);
                ?>
                <?php
                $mailThreadStatus = !empty($thread['needs_reply']) ? 'needs_reply' : strtolower(trim((string) ($thread['status'] ?? 'open')));
                $mailThreadColor = profile_collection_color('mail', $mailThreadStatus);
                ?>
                <article class="profile-collection-card rounded-2xl border px-4 py-4 pl-5 space-y-2" style="--profile-collection-color:<?php echo s($mailThreadColor); ?>">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div class="space-y-1">
                            <p class="label-mono text-[10px] text-secondary uppercase"><?php echo s((string) ($thread['mailbox_name'] ?? 'Buzón')); ?> · hilo #<?php echo (int) ($thread['id'] ?? 0); ?></p>
                            <p class="text-sm font-semibold text-primary"><?php echo s((string) (($thread['subject'] ?? '') !== '' ? $thread['subject'] : 'Sin asunto')); ?></p>
                            <p class="text-xs text-secondary">
                                <?php echo s((string) ($thread['direction_summary'] ?? 'mixed')); ?> ·
                                <?php echo s((string) ($thread['status'] ?? 'open')); ?> ·
                                <?php echo (int) ($thread['message_count'] ?? 0); ?> mensajes
                            </p>
                            <?php if (trim((string) ($thread['latest_inbound_from'] ?? '')) !== ''): ?>
                                <p class="text-xs text-secondary">Último inbound: <?php echo s((string) $thread['latest_inbound_from']); ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-col items-start gap-2 lg:items-end">
                            <span class="uppercase tracking-[0.18em] <?php echo ui_badge_classes(!empty($thread['needs_reply']) ? 'amber' : 'emerald', 'soft', 'sm'); ?>">
                                <?php echo !empty($thread['needs_reply']) ? 'Needs reply' : 'Estable'; ?>
                            </span>
                            <span class="text-xs text-secondary"><?php echo s($threadLastAt !== '' ? date('d/m/Y H:i', strtotime($threadLastAt)) : 'Sin fecha'); ?></span>
                            <button
                                type="button"
                                data-mail-thread-open="1"
                                data-mail-thread-id="<?php echo (int) ($thread['id'] ?? 0); ?>"
                                data-mail-thread-subject="<?php echo s((string) (($thread['subject'] ?? '') !== '' ? $thread['subject'] : 'Hilo de correo')); ?>"
                                data-mail-thread-url="<?php echo s($threadUrl); ?>"
                                class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                            >Abrir hilo</button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <?php
        $mailThreadsPanelPages = max(1, (int) ceil(max(1, $mailThreadsPanelTotal) / $mailThreadsPanelLimit));
        if ($mailThreadsPanelPages > 1) {
            $profile_pagination_page = $mailThreadsPanelPage;
            $profile_pagination_pages = $mailThreadsPanelPages;
            $profile_pagination_total = $mailThreadsPanelTotal;
            $profile_pagination_items = count($mailThreadsPanelItems);
            $profile_pagination_per_page = $mailThreadsPanelLimit;
            $profile_pagination_label = 'hilos';
            $profile_pagination_base_url = $mailThreadsPanelActionBase;
            include __DIR__ . '/profile_pagination.php';
            unset($profile_pagination_page, $profile_pagination_pages, $profile_pagination_total, $profile_pagination_items, $profile_pagination_per_page, $profile_pagination_label, $profile_pagination_base_url);
        }
        ?>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/mail_thread_slideover_bindings.php'; ?>
