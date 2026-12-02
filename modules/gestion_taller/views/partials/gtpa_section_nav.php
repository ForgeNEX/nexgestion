<?php
/**
 * Pestañas del grupo «Piezas y almacén»: Catálogo, Almacén, Compras y Pedidos de piezas.
 * El menú lateral del CRM no agrupa entradas de un módulo externo (solo `menu` + `order`),
 * así que el grupo es una entrada propia (`gtpa_piezas`) y estas pestañas enlazan sus secciones.
 * Mismo marcado que `gtlev_section_nav.php` (pista + segmentos del core).
 *
 * Variables esperadas:
 * - $gtpaSectionActive (string): id de vista activa.
 */

$gtpaSectionActive = isset($gtpaSectionActive) ? (string) $gtpaSectionActive : '';
if (!function_exists('gtpa_secciones')) {
    /** @return list<array{view:string,label:string,icon:string,texto:string}> */
    function gtpa_secciones(): array
    {
        return [
            ['view' => 'gtcat_piezas', 'label' => 'Catálogo de piezas', 'icon' => 'package', 'texto' => 'Referencias, precios, proveedores y compatibilidades.'],
            ['view' => 'gtalm_almacen', 'label' => 'Almacén', 'icon' => 'warehouse', 'texto' => 'Existencias, movimientos, recuentos y reposición bajo mínimo.'],
            ['view' => 'gtcmp_pedidos', 'label' => 'Compras', 'icon' => 'truck', 'texto' => 'Pedidos a proveedor, recepciones, facturas y devoluciones.'],
            ['view' => 'gt_pedidos', 'label' => 'Pedidos de piezas', 'icon' => 'inbox', 'texto' => 'Piezas de las órdenes: por pedir, pedidas, recibidas y montadas.'],
        ];
    }
}
?>
<div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1 align-middle" data-testid="gtpa-pestanas" data-guia="gtpa-pestanas">
    <?php foreach (gtpa_secciones() as $gtpaItem):
        $gtpaView = (string) $gtpaItem['view'];
        $gtpaOn = $gtpaView === $gtpaSectionActive;
    ?>
        <a href="admin.php?view=<?php echo s($gtpaView); ?>"
           hx-get="router.php?view=<?php echo s($gtpaView); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="admin.php?view=<?php echo s($gtpaView); ?>"
           <?php echo ui_selected_attribute($gtpaOn, 'current'); ?>
           data-testid="gtpa-pestana-<?php echo s($gtpaView); ?>"
           class="<?php echo s(ui_selectable_classes('segment')); ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold">
            <?php echo s((string) $gtpaItem['label']); ?>
        </a>
    <?php endforeach; ?>
</div>
