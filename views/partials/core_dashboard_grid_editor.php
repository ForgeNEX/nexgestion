<?php
declare(strict_types=1);
?>
<div class="relative z-[90] inline-flex" data-core-dashboard-grid-editor="1">
    <button type="button" data-dashboard-grid-toggle="1" class="core-icon-trigger" title="Organizar widgets" aria-label="Organizar widgets">
        <i <?php echo function_exists('core_icon_attrs') ? core_icon_attrs('pencil') : 'data-core-icon="pencil" aria-hidden="true" data-core-icon-stroke="1.9"'; ?>></i>
    </button>
    <div data-dashboard-grid-panel="1" class="hidden fixed z-[2500] overflow-auto rounded-xl border border-secondary/15 p-4 shadow-2xl space-y-4" style="width:min(400px,calc(100vw - 2rem));max-height:calc(100vh - 6rem);background:#fff;opacity:1;">
        <div class="flex items-start justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Dashboard personal</p><p class="text-sm text-primary font-semibold">Arrastra, redimensiona y oculta widgets.</p></div><button type="button" data-dashboard-grid-close="1" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>" aria-label="Cerrar">×</button></div>
        <div class="flex flex-wrap gap-2"><select data-dashboard-grid-breakpoint="1" class="text-primary <?php echo ui_field_classes('select', 'md', 'auto'); ?>"><option value="desktop">Escritorio</option><option value="tablet">Tablet</option><option value="mobile">Móvil</option></select><button type="button" data-dashboard-grid-reset="1" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Reorganizar todo</button><button type="button" data-dashboard-grid-save="1" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Guardar</button></div>
        <?php include __DIR__ . '/core_dashboard_grid_reset_confirm.php'; ?>
        <p class="label-mono text-[10px] text-secondary">Organiza libremente. “Reorganizar todo” vuelve a empaquetar los widgets sin huecos.</p><ul data-dashboard-grid-widgets="1" class="space-y-2"></ul><p data-dashboard-grid-status="1" class="label-mono text-[10px] text-secondary" role="status"></p>
    </div>
</div>
