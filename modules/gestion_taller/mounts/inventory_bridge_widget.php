<?php
declare(strict_types=1);

$erpCatalog = is_file(__DIR__ . '/../../erp_logistica_catalogo/lib.php');
$erpWarehouse = is_file(__DIR__ . '/../../erp_logistica_almacenes/lib.php');
$sat = is_file(__DIR__ . '/../../inventory_sat/manifest.json');
$target = $erpCatalog ? 'router.php?view=erp_log_cat_productos' : ($sat ? 'router.php?view=sat_inventory' : '');
$title = $erpCatalog ? 'Catálogo ERP disponible' : 'Inventario SAT disponible';
$copy = $erpCatalog
    ? 'El taller detectó el backend ERP de catálogo y stock. Usa esa base como fuente principal de piezas.'
    : 'El módulo de taller detectó capacidades de inventario. Puedes gestionar piezas y stock desde SAT.';
$button = $erpCatalog ? 'Abrir Catálogo ERP' : 'Abrir Inventario SAT';
?>
<section class="bg-surface border border-secondary/10 rounded-lg p-4">
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="label-mono text-[10px] text-secondary">Interconexión modular</p>
            <h3 class="font-display font-bold text-primary uppercase tracking-tight"><?php echo s($title); ?></h3>
            <p class="label-mono text-[10px] text-secondary mt-2"><?php echo s($copy); ?></p>
            <div class="mt-3 flex flex-wrap gap-2">
                <?php if ($erpCatalog): ?>
                    <span class="inline-flex items-center gap-2 rounded-md border border-emerald-500/20 bg-emerald-500/10 px-2 py-1 text-[10px] label-mono text-emerald-700">
                        <span class="inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                        ERP Catálogo
                    </span>
                <?php endif; ?>
                <?php if ($erpWarehouse): ?>
                    <span class="inline-flex items-center gap-2 rounded-md border border-sky-500/20 bg-sky-500/10 px-2 py-1 text-[10px] label-mono text-sky-700">
                        <span class="inline-flex h-2 w-2 rounded-full bg-sky-500"></span>
                        ERP Stock
                    </span>
                <?php endif; ?>
                <?php if ($sat && !$erpCatalog): ?>
                    <span class="inline-flex items-center gap-2 rounded-md border border-amber-500/20 bg-amber-500/10 px-2 py-1 text-[10px] label-mono text-amber-700">
                        <span class="inline-flex h-2 w-2 rounded-full bg-amber-500"></span>
                        SAT Legacy
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($target !== ''): ?>
        <div class="mt-3">
            <button
                hx-get="<?php echo s($target); ?>"
                hx-target="#main-content"
                class="px-3 py-2 rounded-md border border-secondary/20 bg-neutral text-primary label-mono text-[9px] hover:text-tertiary transition-all"
            ><?php echo s($button); ?></button>
        </div>
    <?php endif; ?>
</section>
