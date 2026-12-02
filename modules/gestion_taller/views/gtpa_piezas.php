<?php
/**
 * «Piezas y almacén»: entrada única del menú que agrupa Catálogo de piezas, Almacén,
 * Compras y Pedidos de piezas. Cada sección sigue siendo su propia vista, con sus
 * permisos; aquí solo se enlazan.
 */
require_once __DIR__ . '/../../../db.php';

$gtpaSectionActive = 'gtpa_piezas';
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtpa-piezas="1">
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Piezas y almacén';
    $moduleHeroDescription = 'Catálogo de piezas, almacén, compras a proveedor y pedidos de piezas de las órdenes.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtpa_piezas'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>
    <?php include __DIR__ . '/partials/gtpa_section_nav.php'; ?>
    <section class="grid grid-cols-1 gap-3 md:grid-cols-2" data-guia="gtpa-tarjetas">
        <?php foreach (gtpa_secciones() as $gtpaItem): $gtpaView = (string) $gtpaItem['view']; ?>
            <a href="admin.php?view=<?php echo s($gtpaView); ?>"
               hx-get="router.php?view=<?php echo s($gtpaView); ?>"
               hx-target="#main-content"
               hx-swap="innerHTML"
               hx-push-url="admin.php?view=<?php echo s($gtpaView); ?>"
               data-testid="gtpa-tarjeta-<?php echo s($gtpaView); ?>"
               class="flex items-start gap-3 rounded-lg border border-secondary/15 bg-surface p-4 transition-colors hover:border-tertiary/40 focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-tertiary/40">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-tertiary/10 text-tertiary"><i <?php echo core_icon_attrs((string) $gtpaItem['icon'], 'h-5 w-5'); ?>></i></span>
                <span class="min-w-0">
                    <span class="block font-display font-bold text-primary"><?php echo s((string) $gtpaItem['label']); ?></span>
                    <span class="block text-xs text-secondary"><?php echo s((string) $gtpaItem['texto']); ?></span>
                </span>
            </a>
        <?php endforeach; ?>
    </section>
</div>
