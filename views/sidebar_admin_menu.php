<?php
// Drawer responsive exclusivo para el espacio de administración.
require __DIR__ . '/partials/admin_settings_navigation.php';

$active_admin_section = strtolower(trim((string) ($_GET['section'] ?? $_GET['active_section'] ?? '')));
if ($active_admin_section === '') {
    $active_admin_section = strtolower(trim((string) ($_GET['active_view'] ?? $_GET['view'] ?? '')));
}
?>

<nav class="flex-1 space-y-1" aria-label="Secciones de administración">
    <p class="px-2 label-mono text-secondary mb-4">Configuración</p>
    <?php foreach ($admin_settings_entries_visibles as $entry): ?>
        <?php
        $entry_view = (string) ($entry['view'] ?? '');
        $entry_label = (string) ($entry['label'] ?? 'Ajuste');
        $entry_loader = (string) ($entry['load_view'] ?? $entry_view);
        $is_active = $active_admin_section === $entry_view;
        ?>
        <a
            hx-get="router.php?view=<?php echo urlencode($entry_loader); ?>&section=<?php echo urlencode($entry_view); ?>"
            hx-target="#main-content"
            hx-sync="#main-content:replace"
            hx-push-url="admin.php?view=configuracion&section=<?php echo urlencode($entry_view); ?>"
            @click="sidebarOpen = false"
            data-view-id="<?php echo s($entry_view); ?>"
            data-view-title="<?php echo s($entry_label); ?>"
            <?php echo ui_selected_attribute($is_active, 'current'); ?>
            class="<?php echo ui_selectable_classes('row'); ?> group flex items-center gap-3 px-3 py-2 rounded-md font-medium cursor-pointer transition-all border border-transparent"
        >
            <span class="text-sm"><?php echo s($entry_label); ?></span>
        </a>
    <?php endforeach; ?>
</nav>
