<?php
/**
 * Compras · proveedores del taller (los mismos de «Config Taller»), con datos
 * fiscales, condiciones y actividad de compra.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/compras.php';

gtinv_ensure_schema($pdo);
$gtvQ = trim((string) ($_GET['q'] ?? ''));
$gtvTodos = ($_GET['todos'] ?? '') === '1';
$gtvLista = gtcmp_proveedores($pdo, !$gtvTodos);
if ($gtvQ !== '') {
    $n = mb_strtolower($gtvQ);
    $gtvLista = array_values(array_filter($gtvLista, static fn ($p) => str_contains(mb_strtolower(implode(' ', [(string) $p['name'], (string) ($p['cif'] ?? ''), (string) ($p['email'] ?? ''), (string) ($p['phone'] ?? ''), (string) ($p['ciudad'] ?? '')])), $n)));
}
$gtvAct = [];
foreach ($pdo->query("SELECT supplier_id, COUNT(*) AS pedidos, SUM(CASE WHEN status IN ('draft', 'sent', 'partial') THEN 1 ELSE 0 END) AS abiertos, MAX(created_at) AS ultimo FROM mod_gt_supplier_orders WHERE supplier_id IS NOT NULL GROUP BY supplier_id")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
    $gtvAct[(int) $r['supplier_id']] = $r;
}
$gtvBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtvBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtcmp-proveedores="1">
    <?php $gtpaSectionActive = 'gtcmp_pedidos'; include __DIR__ . '/partials/gtpa_section_nav.php'; ?>
    <?php echo gtinv_feedback($module_action_result ?? null); ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <a <?php echo gtinv_nav('gtcmp_proveedor'); ?> data-guia="prov-nuevo" class="<?php echo s($gtvBtn); ?>"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Nuevo proveedor</a>
        <a <?php echo gtinv_nav('gtcmp_pedidos'); ?> data-guia="prov-compras" class="<?php echo s($gtvBtn2); ?>">Compras</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Proveedores';
    $moduleHeroDescription = 'Datos fiscales, condiciones de pago, plazos de entrega y actividad de compra de cada proveedor.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtcmp_proveedores'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>
    <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="bg-surface rounded-lg border border-secondary/10 p-4 flex flex-wrap items-end gap-3" data-guia="prov-buscar">
        <input type="hidden" name="view" value="gtcmp_proveedores">
        <div class="grow min-w-[14rem]"><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gtv-q">Buscar proveedor</label><input id="gtv-q" name="q" value="<?php echo s($gtvQ); ?>" placeholder="Nombre, CIF, email, teléfono o ciudad" class="<?php echo s(ui_field_classes('text')); ?>"></div>
        <label class="inline-flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="todos" value="1" <?php echo $gtvTodos ? 'checked' : ''; ?> class="<?php echo s(ui_field_classes('choice')); ?>"> Incluir inactivos</label>
        <button type="submit" class="<?php echo s($gtvBtn); ?>">Buscar</button>
    </form>
    <div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto" data-guia="prov-lista">
        <?php if ($gtvLista === []): ?><p class="p-6 text-sm text-secondary">No hay proveedores que coincidan.</p><?php else: ?>
        <table class="w-full text-sm">
            <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-3 py-2">Proveedor</th><th class="px-3 py-2">CIF</th><th class="px-3 py-2">Contacto</th><th class="px-3 py-2">Plazo</th><th class="px-3 py-2 text-right">Pedidos</th><th class="px-3 py-2 text-right">Abiertos</th><th class="px-3 py-2">Último pedido</th></tr></thead>
            <tbody class="divide-y divide-secondary/10">
                <?php foreach ($gtvLista as $p): $a = $gtvAct[(int) $p['id']] ?? []; ?>
                    <tr class="hover:bg-neutral/30 <?php echo (int) $p['is_active'] === 1 ? '' : 'opacity-60'; ?>">
                        <td class="px-3 py-2"><a <?php echo gtinv_nav('gtcmp_proveedor', ['id' => (int) $p['id']]); ?> class="font-bold text-tertiary hover:underline"><?php echo s((string) $p['name']); ?></a><span class="block text-xs text-secondary"><?php echo s(trim((string) ($p['ciudad'] ?? '') . ((int) $p['is_active'] === 1 ? '' : ' · inactivo'))); ?></span></td>
                        <td class="px-3 py-2 text-secondary"><?php echo s((string) ($p['cif'] ?? '—')); ?></td>
                        <td class="px-3 py-2 text-secondary"><?php echo s(trim(implode(' · ', array_filter([(string) ($p['contact_name'] ?? ''), (string) ($p['phone'] ?? ''), (string) ($p['email'] ?? '')])))); ?></td>
                        <td class="px-3 py-2 text-secondary"><?php echo $p['plazo_entrega_dias'] !== null ? (int) $p['plazo_entrega_dias'] . ' días' : '—'; ?></td>
                        <td class="px-3 py-2 text-right"><?php echo (int) ($a['pedidos'] ?? 0); ?></td>
                        <td class="px-3 py-2 text-right"><?php echo (int) ($a['abiertos'] ?? 0); ?></td>
                        <td class="px-3 py-2 text-secondary"><?php echo s(gtinv_fecha($a['ultimo'] ?? null)); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>
