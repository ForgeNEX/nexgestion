<?php
declare(strict_types=1);
/**
 * Editor de personalización para CoreDashboardGrid.mountSelection() en modo
 * ilimitado (sin `capacity`): quitar, intercambiar con el catálogo, lista de
 * bloques ocultos y "Mostrar todos". Reutiliza las clases `.nxg-dashboard-editor` /
 * `.nxg-dashboard-editor__panel` (Theme V2, `assets/css/theme-runtime-v2.css`)
 * ya adoptadas por el Dashboard global (`views/dashboard.php`), así que no
 * declara superficie, color ni radio propios.
 *
 * No usar para el modo `capacity` + `replaceOnly` del mini dashboard de área:
 * ese caso reutiliza `views/partials/core_mini_dashboard.php`, que ya
 * compone su propio editor de reemplazo.
 */
?>
<div class="nxg-dashboard-editor" data-core-dashboard-grid-editor="1">
    <button type="button" data-dashboard-grid-toggle="1" class="core-icon-trigger" title="Elegir bloques" aria-label="Elegir bloques">
        <i <?php echo function_exists('core_icon_attrs') ? core_icon_attrs('pencil') : 'data-core-icon="pencil" aria-hidden="true" data-core-icon-stroke="1.9"'; ?>></i>
    </button>
    <div data-dashboard-grid-panel="1" class="hidden fixed z-[2500] nxg-dashboard-editor__panel">
        <div class="flex items-start justify-between gap-3">
            <div><p class="label-mono text-[10px] text-secondary">Ficha personal</p><p class="text-sm text-primary font-semibold">Elige los bloques que quieres ver.</p></div>
            <button type="button" data-dashboard-grid-close="1" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" aria-label="Cerrar">×</button>
        </div>
        <p class="text-xs text-secondary">Puedes quitar un bloque o cambiarlo por otro del catálogo. Las acciones sólo aparecen mientras personalizas.</p>
        <div class="flex items-center justify-between gap-3">
            <p class="label-mono text-[10px] text-secondary">Bloques ocultos</p>
            <button type="button" data-dashboard-grid-show-all="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Mostrar todos</button>
        </div>
        <ul data-dashboard-grid-widgets="1" class="space-y-2"></ul>
        <p data-dashboard-grid-status="1" class="label-mono text-[10px] text-secondary" role="status"></p>
    </div>
</div>
