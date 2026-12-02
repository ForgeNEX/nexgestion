<?php
/**
 * Compras · pedidos a proveedor (los generados desde las órdenes y los de
 * reposición de almacén), con su ciclo completo. (Referencia: erp_logistica_compras.)
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/compras.php';

gtinv_ensure_schema($pdo);
$gtpF = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'estado' => (string) ($_GET['estado'] ?? 'abiertos'),
    'supplier_id' => (int) ($_GET['supplier_id'] ?? 0),
    'origen' => in_array($_GET['origen'] ?? '', ['ot', 'reposicion'], true) ? (string) $_GET['origen'] : '',
    'factura' => ($_GET['factura'] ?? '') === 'pendiente' ? 'pendiente' : '',
    'mes' => ($_GET['mes'] ?? '') === '1' ? '1' : '',
];
if ($gtpF['estado'] !== 'abiertos' && $gtpF['estado'] !== 'todos' && !isset(gtcmp_estados()[$gtpF['estado']])) {
    $gtpF['estado'] = 'abiertos';
}
$gtpPag = max(1, (int) ($_GET['p'] ?? 1));
$gtpDatos = gtcmp_listado($pdo, ['estado' => $gtpF['estado'] === 'todos' ? '' : $gtpF['estado']] + $gtpF, $gtpPag, 40);
$gtpPaginas = max(1, (int) ceil($gtpDatos['total'] / 40));
$gtpProv = gtcmp_proveedores($pdo);
$gtpCostes = gtinv_ver_costes($pdo);
$gtpNav = static fn (array $c = []): string => gtinv_nav('gtcmp_pedidos', array_merge($gtpF, $c));
$gtpBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtpBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtpChip = static fn (bool $on): string => 'inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs ' . ($on ? 'border-tertiary/40 bg-tertiary/10 text-tertiary' : 'border-secondary/15 text-secondary hover:text-primary');
$gtpK = $gtpDatos['kpis'];
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtcmp-pedidos="1">
    <?php $gtpaSectionActive = 'gtcmp_pedidos'; include __DIR__ . '/partials/gtpa_section_nav.php'; ?>
    <?php echo gtinv_feedback($module_action_result ?? null); ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <a <?php echo gtinv_nav('gtcmp_proveedores'); ?> data-guia="cmp-proveedores" class="<?php echo s($gtpBtn2); ?>">Proveedores</a>
        <a <?php echo gtinv_nav('gtcmp_devoluciones'); ?> data-guia="cmp-devoluciones" class="<?php echo s($gtpBtn2); ?>">Devoluciones</a>
        <a <?php echo gtinv_nav('gtalm_almacen', ['tab' => 'alertas']); ?> data-guia="cmp-reponer" class="<?php echo s($gtpBtn2); ?>">Reponer bajo mínimo</a>
        <a <?php echo gtinv_nav('gt_pedidos'); ?> data-guia="cmp-piezas-ordenes" class="<?php echo s($gtpBtn2); ?>">Piezas pendientes de órdenes</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Compras';
    $moduleHeroDescription = 'Pedidos a proveedor: borrador, envío (email o PDF), recepción total o parcial con albarán y factura del proveedor.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtcmp_pedidos'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3" data-guia="cmp-kpis">
        <?php foreach ([
            ['Borradores', (string) (int) ($gtpK['borradores'] ?? 0), ['estado' => 'draft', 'factura' => '', 'mes' => '']],
            ['Pendientes de recibir', (string) (int) ($gtpK['pendientes'] ?? 0), ['estado' => 'abiertos', 'factura' => '', 'mes' => '']],
            // Filtra de verdad por el mes (recibidos desde el día 1), igual que el número.
            ['Recibidos este mes', (string) (int) ($gtpK['recibidos_mes'] ?? 0), ['estado' => 'received', 'factura' => '', 'mes' => '1']],
            ['Sin factura del proveedor', (string) (int) ($gtpK['sin_factura'] ?? 0), ['estado' => 'todos', 'factura' => 'pendiente', 'mes' => '']],
        ] as [$l, $v, $c]): $on = $gtpF['estado'] === $c['estado'] && $gtpF['factura'] === $c['factura'] && $gtpF['mes'] === $c['mes']; ?>
            <a <?php echo $gtpNav($c + ['p' => '']); ?> class="rounded-lg border p-3 <?php echo $on ? 'border-tertiary/40 bg-tertiary/10' : 'border-secondary/10 bg-surface hover:border-tertiary/30'; ?>"><p class="text-[11px] text-secondary"><?php echo s($l); ?></p><p class="text-xl font-bold text-primary mt-1"><?php echo s($v); ?></p></a>
        <?php endforeach; ?>
        <?php if ($gtpCostes): ?><div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary">Importe pendiente de recibir</p><p class="text-xl font-bold text-primary mt-1"><?php echo s(gtinv_dinero((float) ($gtpK['importe_pendiente'] ?? 0))); ?></p></div><?php endif; ?>
    </div>

    <form <?php echo gtinv_form('gtcmp_pedidos', 'cmp_pedido_nuevo'); ?> data-guia="cmp-nuevo" class="bg-surface rounded-lg border border-secondary/10 p-4 flex flex-wrap items-end gap-3">
        <div class="min-w-[16rem] grow"><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gtp-np">Nuevo pedido de reposición a</label><select id="gtp-np" name="supplier_id" required data-core-select class="<?php echo s(ui_field_classes('select')); ?>"><option value="">Elige proveedor…</option><?php foreach ($gtpProv as $pv): if ((int) $pv['is_active'] !== 1) { continue; } ?><option value="<?php echo (int) $pv['id']; ?>"><?php echo s((string) $pv['name']); ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="<?php echo s($gtpBtn); ?>"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Crear borrador</button>
        <p class="basis-full text-xs text-secondary">Los pedidos de las piezas de las órdenes se crean desde «Pedidos de piezas» (botón Preparar pedido de cada proveedor) y llegan aquí en borrador para enviarlos y recibirlos.</p>
    </form>

    <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="bg-surface rounded-lg border border-secondary/10 p-4 flex flex-wrap items-end gap-3" data-guia="cmp-buscar">
        <input type="hidden" name="view" value="gtcmp_pedidos"><input type="hidden" name="estado" value="<?php echo s($gtpF['estado']); ?>"><?php if ($gtpF['mes'] === '1'): ?><input type="hidden" name="mes" value="1"><?php endif; ?>
        <div class="grow min-w-[12rem]"><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gtp-q">Buscar</label><input id="gtp-q" name="q" value="<?php echo s($gtpF['q']); ?>" placeholder="Código, proveedor, notas o nº de factura" class="<?php echo s(ui_field_classes('text')); ?>"></div>
        <div class="min-w-[12rem]"><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gtp-s">Proveedor</label><select id="gtp-s" name="supplier_id" data-core-select class="<?php echo s(ui_field_classes('select')); ?>"><option value="0">Todos</option><?php foreach ($gtpProv as $pv): ?><option value="<?php echo (int) $pv['id']; ?>" <?php echo $gtpF['supplier_id'] === (int) $pv['id'] ? 'selected' : ''; ?>><?php echo s((string) $pv['name']); ?></option><?php endforeach; ?></select></div>
        <div><label class="block <?php echo s(ui_field_label_classes('sm')); ?>" for="gtp-o">Origen</label><select id="gtp-o" name="origen" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>"><option value="">Todos</option><option value="ot" <?php echo $gtpF['origen'] === 'ot' ? 'selected' : ''; ?>>Piezas de órdenes</option><option value="reposicion" <?php echo $gtpF['origen'] === 'reposicion' ? 'selected' : ''; ?>>Reposición de almacén</option></select></div>
        <button type="submit" class="<?php echo s($gtpBtn); ?>">Filtrar</button>
    </form>

    <div class="flex flex-wrap items-center gap-1.5" data-guia="cmp-estados">
        <a <?php echo $gtpNav(['estado' => 'abiertos', 'p' => '', 'factura' => '', 'mes' => '']); ?> class="<?php echo s($gtpChip($gtpF['estado'] === 'abiertos')); ?>">Abiertos</a>
        <?php foreach (gtcmp_estados() as $k => [$t]): ?><a <?php echo $gtpNav(['estado' => $k, 'p' => '', 'factura' => '', 'mes' => '']); ?> class="<?php echo s($gtpChip($gtpF['estado'] === $k && $gtpF['mes'] === '')); ?>"><?php echo s($t); ?></a><?php endforeach; ?>
        <a <?php echo $gtpNav(['estado' => 'todos', 'p' => '', 'factura' => '', 'mes' => '']); ?> class="<?php echo s($gtpChip($gtpF['estado'] === 'todos' && $gtpF['factura'] === '')); ?>">Todos</a>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto" data-guia="cmp-lista">
        <?php if ($gtpDatos['filas'] === []): ?>
            <p class="p-6 text-sm text-secondary">No hay pedidos con estos filtros.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-3 py-2">Pedido</th><th class="px-3 py-2">Proveedor</th><th class="px-3 py-2">Origen</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2 text-right">Líneas</th><th class="px-3 py-2 text-right">Pendiente</th><?php if ($gtpCostes): ?><th class="px-3 py-2 text-right">Importe</th><?php endif; ?><th class="px-3 py-2">Fecha</th><th class="px-3 py-2">Entrega prevista</th><th class="px-3 py-2">Factura</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($gtpDatos['filas'] as $r): [$et, $eton] = gtcmp_estado((string) $r['status']); $tarde = in_array($r['status'], ['sent', 'partial'], true) && !empty($r['expected_at']) && strtotime((string) $r['expected_at']) < strtotime('today'); ?>
                        <tr class="hover:bg-neutral/30">
                            <td class="px-3 py-2"><a <?php echo gtinv_nav('gtcmp_pedido', ['id' => (int) $r['id']]); ?> class="font-bold text-tertiary hover:underline"><?php echo s((string) $r['public_code']); ?></a></td>
                            <td class="px-3 py-2 text-primary"><?php echo s((string) $r['supplier_name']); ?></td>
                            <td class="px-3 py-2 text-secondary"><?php echo ($r['origen'] ?? 'ot') === 'reposicion' ? 'Reposición' : 'Órdenes'; ?></td>
                            <td class="px-3 py-2"><span class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtinv_tono($eton)); ?>"><?php echo s($et); ?></span></td>
                            <td class="px-3 py-2 text-right"><?php echo (int) $r['lineas']; ?></td>
                            <td class="px-3 py-2 text-right"><?php echo in_array($r['status'], ['cancelled'], true) ? '—' : s(gtinv_cant(max(0.0, (float) $r['pendiente']))); ?></td>
                            <?php if ($gtpCostes): ?><td class="px-3 py-2 text-right"><?php echo s(gtinv_dinero((float) $r['total_cost'])); ?></td><?php endif; ?>
                            <td class="px-3 py-2 text-secondary whitespace-nowrap"><?php echo s(gtinv_fecha((string) ($r['sent_at'] ?: $r['created_at']))); ?></td>
                            <td class="px-3 py-2 whitespace-nowrap <?php echo $tarde ? 'text-red-700 font-bold' : 'text-secondary'; ?>"><?php echo s(gtinv_fecha($r['expected_at'] ?? null)); ?><?php echo $tarde ? ' · con retraso' : ''; ?></td>
                            <td class="px-3 py-2 text-secondary"><?php echo s((string) ($r['factura_numero'] ?: '—')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php if ($gtpPaginas > 1): ?><nav class="flex justify-center gap-1"><?php for ($i = max(1, $gtpPag - 3); $i <= min($gtpPaginas, $gtpPag + 3); $i++): ?><a <?php echo $gtpNav(['p' => $i]); ?> class="rounded-md px-3 py-1 text-xs <?php echo $i === $gtpPag ? 'bg-tertiary text-white' : 'text-secondary border border-secondary/15'; ?>"><?php echo $i; ?></a><?php endfor; ?></nav><?php endif; ?>
</div>
<?php echo gtinv_select_script(); ?>
