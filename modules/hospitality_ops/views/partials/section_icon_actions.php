<?php
declare(strict_types=1);

$hospitalitySubsectionItems = is_array($hospitalitySubsectionItems ?? null) ? $hospitalitySubsectionItems : [];
$hospitalitySubsectionActive = (string) ($hospitalitySubsectionActive ?? '');
if ($hospitalitySubsectionItems === []) {
    return;
}
$hospitalitySubsectionIcons = [
    'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
    'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
    'key' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M15 7l2 2M18 4l2 2"/>',
    'settings' => '<path d="M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Z"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.12 2.12-.06-.06a1.7 1.7 0 0 0-1.88-.34 1.7 1.7 0 0 0-1.04 1.56v.08h-3v-.08A1.7 1.7 0 0 0 10.66 18.7a1.7 1.7 0 0 0-1.88.34l-.06.06L6.6 16.98l.06-.06A1.7 1.7 0 0 0 7 15.04a1.7 1.7 0 0 0-1.56-1.04h-.08v-3h.08A1.7 1.7 0 0 0 7 9.96a1.7 1.7 0 0 0-.34-1.88l-.06-.06L8.72 5.9l.06.06a1.7 1.7 0 0 0 1.88.34A1.7 1.7 0 0 0 11.7 4.74v-.08h3v.08a1.7 1.7 0 0 0 1.04 1.56 1.7 1.7 0 0 0 1.88-.34l.06-.06 2.12 2.12-.06.06A1.7 1.7 0 0 0 19.4 9.96 1.7 1.7 0 0 0 20.96 11h.08v3h-.08A1.7 1.7 0 0 0 19.4 15Z"/>',
];
?>
<nav class="inline-flex items-center gap-1 rounded-xl border border-secondary/15 bg-surface p-1.5 shadow-xs" data-hospitality-subsection-nav="1" aria-label="Acciones de sección">
    <?php foreach ($hospitalitySubsectionItems as $item): ?>
        <?php
        $view = (string) ($item['view'] ?? '');
        $label = (string) ($item['label'] ?? $view);
        $query = (string) ($item['query'] ?? '');
        $key = (string) ($item['key'] ?? $view);
        $active = $key !== '' && $key === $hospitalitySubsectionActive;
        $icon = $hospitalitySubsectionIcons[(string) ($item['icon'] ?? '')] ?? $hospitalitySubsectionIcons['list'];
        if ($view === '') continue;
        $adminUrl = 'admin.php?view=' . $view . $query;
        $routeUrl = 'router.php?view=' . $view . $query;
        ?>
        <a href="<?php echo s($adminUrl); ?>" hx-get="<?php echo s($routeUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl); ?>" data-core-pines-tooltip="1" data-tooltip-placement="bottom" data-tooltip-content="<?php echo s($label); ?>" aria-label="<?php echo s($label); ?>" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border transition focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary focus-visible:ring-offset-2 <?php echo $active ? 'border-tertiary bg-tertiary text-white shadow-xs' : 'border-transparent text-secondary hover:border-secondary/20 hover:bg-neutral hover:text-tertiary'; ?>" <?php echo $active ? 'aria-current="page"' : ''; ?>><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><?php echo $icon; ?></svg><span class="sr-only"><?php echo s($label); ?></span></a>
    <?php endforeach; ?>
</nav>
