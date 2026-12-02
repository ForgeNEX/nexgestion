<?php
declare(strict_types=1);

$hospitalitySectionItems = is_array($hospitalitySectionItems ?? null) ? $hospitalitySectionItems : [];
$hospitalitySectionActive = (string) ($hospitalitySectionActive ?? '');
if ($hospitalitySectionItems === []) {
    return;
}
?>
<nav class="flex flex-wrap items-center justify-end gap-2" data-hospitality-section-nav="1" aria-label="Navegación de Hospedaje">
    <?php foreach ($hospitalitySectionItems as $item): ?>
        <?php
        $view = (string) ($item['view'] ?? '');
        $label = (string) ($item['label'] ?? $view);
        $query = (string) ($item['query'] ?? '');
        $key = (string) ($item['key'] ?? $view);
        $active = $key !== '' && $key === $hospitalitySectionActive;
        $badge = is_array($item['badge'] ?? null) ? $item['badge'] : null;
        if ($view === '') {
            continue;
        }
        $adminUrl = 'admin.php?view=' . $view . $query;
        $routeUrl = 'router.php?view=' . $view . $query;
        ?>
        <a href="<?php echo s($adminUrl); ?>" hx-get="<?php echo s($routeUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl); ?>" class="inline-flex h-9 items-center whitespace-nowrap rounded-md border px-4 text-sm font-display font-bold transition focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary focus-visible:ring-offset-2 touch-manipulation <?php echo $active ? 'border-tertiary bg-tertiary text-white shadow-xs' : 'border-secondary/20 bg-surface text-primary hover:border-tertiary/40 hover:text-tertiary'; ?>" data-hospitality-section-action="1" data-hospitality-section-key="<?php echo s($key); ?>" <?php echo $active ? 'aria-current="page"' : ''; ?>><?php echo s($label); ?><?php if ($badge !== null): ?><span class="ml-2 inline-flex items-center gap-1 rounded-full px-1.5 py-0.5 text-[9px] font-semibold <?php echo $active ? 'bg-white/15 text-white' : 'bg-neutral text-secondary'; ?>" aria-label="Llegadas <?php echo (int) ($badge['arrivals'] ?? 0); ?>, salidas <?php echo (int) ($badge['departures'] ?? 0); ?>, retrasos <?php echo (int) ($badge['delayed'] ?? 0); ?>"><span>L <?php echo (int) ($badge['arrivals'] ?? 0); ?></span><span>·</span><span>S <?php echo (int) ($badge['departures'] ?? 0); ?></span><span>·</span><span class="<?php echo (int) ($badge['delayed'] ?? 0) > 0 ? ($active ? 'text-amber-100' : 'text-amber-700') : ''; ?>">R <?php echo (int) ($badge['delayed'] ?? 0); ?></span></span><?php endif; ?></a>
    <?php endforeach; ?>
</nav>
<?php include __DIR__ . '/uix_contract.php'; ?>
