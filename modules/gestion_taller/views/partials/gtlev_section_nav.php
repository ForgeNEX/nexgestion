<?php
/**
 * Barra de sección del módulo: una pestaña por superficie.
 *
 * Las tres piezas obligatorias de cada pestaña:
 * 1. LA PISTA `ui-selectable-track` en el contenedor.
 * 2. EL GANCHO `ui_selectable_classes('segment')` en cada disparador.
 * 3. EL ATRIBUTO `ui_selected_attribute($activo, 'current')` (son enlaces → aria-current).
 * La geometría (h-8 px-3 text-xs…) va en el marcado, no en la primitiva.
 *
 * Variables esperadas:
 * - $gtlevSectionActive (string): id de vista activa.
 */

$gtlevSectionActive = isset($gtlevSectionActive) ? (string) $gtlevSectionActive : '';
?>
<div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1 align-middle">
    <?php foreach (gtlev_navegacion() as $gtlevSectionItem):
        $gtlevSectionView = (string) $gtlevSectionItem['view'];
        $gtlevSectionOn = $gtlevSectionView === $gtlevSectionActive;
    ?>
        <a href="admin.php?view=<?php echo s($gtlevSectionView); ?>"
           hx-get="router.php?view=<?php echo s($gtlevSectionView); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="admin.php?view=<?php echo s($gtlevSectionView); ?>"
           <?php echo ui_selected_attribute($gtlevSectionOn, 'current'); ?>
           class="<?php echo s(ui_selectable_classes('segment')); ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold">
            <?php echo s((string) $gtlevSectionItem['label']); ?>
        </a>
    <?php endforeach; ?>
</div>
