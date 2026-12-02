<?php
/** @var PDO $pdo */
$clientId = (int) ($module_mount_client_id ?? 0);
$engagements = [];
if ($clientId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT id, title, coaching_type, status, progress_percent, next_review_date FROM coaching_engagements WHERE client_id = ? ORDER BY updated_at DESC, id DESC LIMIT 6');
        $stmt->execute([$clientId]);
        $engagements = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $engagements = [];
    }
}
?>
<section class="rounded-xl border border-secondary/10 bg-surface p-4 space-y-3">
    <div class="flex items-center justify-between gap-3"><h3 class="font-display font-bold text-primary">Coaching</h3><a href="router.php?view=coaching_panel" hx-get="router.php?view=coaching_panel" hx-target="#main-content" class="label-mono text-[9px] uppercase text-tertiary hover:underline">Abrir espacio</a></div>
    <?php if (!$engagements): ?><p class="text-sm text-secondary">Este cliente todavía no tiene acompañamientos.</p><?php else: ?>
    <ul class="space-y-2"><?php foreach ($engagements as $engagement): ?><li><a href="router.php?view=coaching_engagement&id=<?php echo (int) $engagement['id']; ?>" hx-get="router.php?view=coaching_engagement&id=<?php echo (int) $engagement['id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="block rounded-lg border border-secondary/10 p-3 hover:border-tertiary/30"><div class="flex items-center justify-between gap-3"><span class="text-sm font-semibold text-primary"><?php echo function_exists('s') ? s((string) $engagement['title']) : htmlspecialchars((string) $engagement['title'], ENT_QUOTES, 'UTF-8'); ?></span><span data-ds-accent="special" data-ds-accent-role="value" class="label-mono text-[10px]"><?php echo (int) $engagement['progress_percent']; ?>%</span></div><div data-ds-component="progress" data-ds-accent="special" class="mt-2"><div data-ds-accent-role="indicator" style="width: <?php echo max(0, min(100, (int) $engagement['progress_percent'])); ?>%"></div></div></a></li><?php endforeach; ?></ul>
    <?php endif; ?>
</section>
