<?php
declare(strict_types=1);

if (!function_exists('tickets_unread_count_for_user_cached')) {
    require_once __DIR__ . '/../../src/Tickets/ticket_reads.php';
}

$launchpadMenuEntries = isset($menu_modular) && is_array($menu_modular)
    ? $menu_modular
    : $gestor_modulos->obtenerNavegacionModular($current_group_id);
$launchpadSidebarMounts = isset($sidebar_mounts) && is_array($sidebar_mounts)
    ? $sidebar_mounts
    : $gestor_modulos->obtenerMontajes('sidebar.main', $current_group_id);
$launchpadIconCatalog = isset($iconos_menu) && is_array($iconos_menu)
    ? $iconos_menu
    : $gestor_modulos->obtenerCatalogoIconosSidebar();
$launchpadDefaultIcon = (string) ($launchpadIconCatalog['file'] ?? '');
$launchpadApps = [];
$launchpadSeenViews = [];
$launchpadTicketsUnread = tickets_unread_count_for_user_cached($pdo, (int) $current_user_id);

foreach ($launchpadMenuEntries as $entry) {
    $viewId = strtolower(trim((string) ($entry['view'] ?? '')));
    if ($viewId === '' || isset($launchpadSeenViews[$viewId])) {
        continue;
    }
    if (in_array($viewId, ['spotlight', 'sidebar_menu', 'topbar_icons'], true)) {
        continue;
    }

    $iconKey = strtolower(trim((string) ($entry['icon_key'] ?? '')));
    $route = trim((string) ($entry['url'] ?? ''));
    if ($route === '') {
        $route = 'router.php?view=' . urlencode($viewId);
    }

    $launchpadApps[] = [
        'view' => $viewId,
        'title' => (string) ($entry['title'] ?? $viewId),
        'route' => $route,
        'icon_svg' => (string) ($launchpadIconCatalog[$iconKey] ?? $launchpadDefaultIcon),
        'badge' => ($viewId === 'tickets' && $launchpadTicketsUnread > 0) ? $launchpadTicketsUnread : 0,
    ];
    $launchpadSeenViews[$viewId] = true;
}

foreach ($launchpadSidebarMounts as $mount) {
    $viewId = strtolower(trim((string) ($mount['id'] ?? '')));
    $route = trim((string) ($mount['url'] ?? ''));
    if ($viewId === '' || $route === '' || isset($launchpadSeenViews[$viewId])) {
        continue;
    }

    $launchpadApps[] = [
        'view' => $viewId,
        'title' => (string) ($mount['title'] ?? $viewId),
        'route' => $route,
        'icon_svg' => $launchpadDefaultIcon,
        'badge' => 0,
    ];
    $launchpadSeenViews[$viewId] = true;
}

$launchpadIconGradients = [
    'linear-gradient(135deg, #3b82f6, #4f46e5)',
    'linear-gradient(135deg, #10b981, #0d9488)',
    'linear-gradient(135deg, #f97316, #dc2626)',
    'linear-gradient(135deg, #06b6d4, #2563eb)',
    'linear-gradient(135deg, #f59e0b, #ea580c)',
    'linear-gradient(135deg, #84cc16, #16a34a)',
    'linear-gradient(135deg, #f43f5e, #db2777)',
    'linear-gradient(135deg, #8b5cf6, #c026d3)',
    'linear-gradient(135deg, #0ea5e9, #1d4ed8)',
    'linear-gradient(135deg, #a855f7, #db2777)',
];
?>
<div id="launchpad-catalog">
    <div id="launchpad-grid" class="p-3 grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-2">
        <?php foreach ($launchpadApps as $idx => $app): ?>
            <?php $gradient = $launchpadIconGradients[$idx % count($launchpadIconGradients)]; ?>
            <?php
                $rawIcon = trim((string) ($app['icon_svg'] ?? ''));
                if ($rawIcon === '') {
                    $rawIcon = trim($launchpadDefaultIcon);
                }
                if ($rawIcon === '') {
                    $rawIcon = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"></path>';
                }
                $iconMarkup = stripos($rawIcon, '<svg') !== false
                    ? $rawIcon
                    : ('<svg fill="none" stroke="currentColor" viewBox="0 0 24 24">' . $rawIcon . '</svg>');
            ?>
            <button
                type="button"
                data-launchpad-app="<?php echo s((string) $app['view']); ?>"
                data-launchpad-title="<?php echo s(mb_strtolower((string) $app['title'], 'UTF-8')); ?>"
                data-launchpad-route="<?php echo s((string) ($app['route'] ?? ('router.php?view=' . urlencode((string) $app['view'])))); ?>"
                class="launchpad-app group flex flex-col items-center justify-start gap-1.5 text-center outline-hidden px-1 py-2.5"
            >
                <div class="launchpad-icon-wrapper relative" style="background: <?php echo s($gradient); ?>;">
                    <div class="relative z-10">
                        <?php echo $iconMarkup; ?>
                    </div>
                    <span data-ticket-unread-badge class="<?php echo ((string) ($app['view'] ?? '') === 'tickets' && (int) ($app['badge'] ?? 0) > 0) ? '' : 'hidden'; ?> absolute -top-1 -right-1 min-w-[14px] h-[14px] px-0.5 rounded-full bg-tertiary text-white text-[9px] font-bold inline-flex items-center justify-center z-20"><?php echo ((string) ($app['view'] ?? '') === 'tickets' && (int) ($app['badge'] ?? 0) > 0) ? (int) min(99, (int) ($app['badge'] ?? 0)) : ''; ?></span>
                </div>
                <p class="label-mono text-[9px] font-bold text-primary tracking-tight uppercase leading-[1.2] w-full break-words line-clamp-2 mt-0.5"><?php echo s((string) $app['title']); ?></p>
            </button>
        <?php endforeach; ?>
    </div>
    <div class="px-4 py-2.5 border-t border-secondary/10 flex items-center justify-between">
        <p class="label-mono text-[9px] text-secondary"><?php echo count($launchpadApps); ?> módulos · Esc para cerrar</p>
        <p class="label-mono text-[9px] text-secondary">↑↓ → ← para navegar</p>
    </div>
</div>
