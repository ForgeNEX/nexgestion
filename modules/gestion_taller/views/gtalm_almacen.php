<?php
/**
 * Almacén del taller · existencias, movimientos, alertas de reposición,
 * recuentos de inventario, valoración y ajustes. (Referencia: erp_logistica_almacenes.)
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/compras.php';

gtinv_ensure_schema($pdo);
$gtaTabs = [
    'existencias' => ['Existencias', 'package'],
    'movimientos' => ['Movimientos', 'history'],
    'alertas' => ['Alertas y reposición', 'alert-triangle'],
    'inventario' => ['Inventario', 'list'],
    'valoracion' => ['Valoración', 'euro'],
    'ajustes' => ['Ajustes', 'settings'],
];
$gtaTab = (string) ($_GET['tab'] ?? 'existencias');
if (!isset($gtaTabs[$gtaTab])) {
    $gtaTab = 'existencias';
}
$gtcCostes = gtinv_ver_costes($pdo);
if (!$gtcCostes) {
    unset($gtaTabs['valoracion']);
    if ($gtaTab === 'valoracion') {
        $gtaTab = 'existencias';
    }
}
$gtaLabel = 'block ' . ui_field_label_classes('sm');
$gtaIn = ui_field_classes('text');
$gtaSel = ui_field_classes('select');
$gtaBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtaBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtaCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
$gtaTitulo = static fn (string $eyebrow, string $titulo, string $sub = ''): string => '<div><p class="label-mono text-[10px] text-secondary">' . s($eyebrow) . '</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">' . s($titulo) . '</h3>' . ($sub !== '' ? '<p class="text-xs text-secondary mt-1">' . s($sub) . '</p>' : '') . '</div>';
$gtaAlertas = gtalm_alertas($pdo);
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtalm="1">
    <?php $gtpaSectionActive = 'gtalm_almacen'; include __DIR__ . '/partials/gtpa_section_nav.php'; ?>
    <?php echo gtinv_feedback($module_action_result ?? null); ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <a <?php echo gtinv_nav('gtcat_piezas'); ?> class="<?php echo s($gtaBtn2); ?>">Catálogo</a>
        <a <?php echo gtinv_nav('gtcmp_pedidos'); ?> class="<?php echo s($gtaBtn2); ?>">Compras</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Almacén';
    $moduleHeroDescription = 'Existencias de las piezas del catálogo. Se descuentan solas al montar una pieza «de almacén» en una orden y entran al recibir los pedidos de reposición.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtalm_almacen'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <nav class="flex flex-wrap gap-1 border-b border-secondary/10" aria-label="Secciones del almacén" data-guia="alm-pestanas">
        <?php foreach ($gtaTabs as $k => [$t, $ic]): ?>
            <a <?php echo gtinv_nav('gtalm_almacen', ['tab' => $k]); ?> class="inline-flex items-center gap-1.5 px-3 py-2 text-sm border-b-2 -mb-px <?php echo $gtaTab === $k ? 'border-tertiary text-tertiary font-bold' : 'border-transparent text-secondary hover:text-primary'; ?>"><i <?php echo core_icon_attrs($ic, 'h-4 w-4'); ?>></i><?php echo s($t); ?><?php if ($k === 'alertas' && $gtaAlertas !== []): ?><span class="ml-1 rounded-full bg-amber-500/15 px-1.5 text-[10px] text-amber-700"><?php echo count($gtaAlertas); ?></span><?php endif; ?></a>
        <?php endforeach; ?>
    </nav>

<?php if ($gtaTab === 'existencias'):
    $gtaF = ['q' => trim((string) ($_GET['q'] ?? '')), 'familia' => trim((string) ($_GET['familia'] ?? '')), 'stock' => in_array($_GET['stock'] ?? '', ['bajo', 'sin', 'con'], true) ? (string) $_GET['stock'] : '', 'tipo' => 'producto', 'estado' => 'activas'];
    $gtaPag = max(1, (int) ($_GET['p'] ?? 1));
    $gtaDatos = gtcat_listado($pdo, $gtaF, $gtaPag, 60);
    $gtaPend = gtcat_en_pedido($pdo);
    $gtaPaginas = max(1, (int) ceil($gtaDatos['total'] / 60));
    $gtaNav = static fn (array $c = []): string => gtinv_nav('gtalm_almacen', array_merge(['tab' => 'existencias', 'q' => $gtaF['q'], 'familia' => $gtaF['familia'], 'stock' => $gtaF['stock']], $c)); ?>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3" data-guia="alm-kpis">
        <?php foreach ([['Referencias activas', (string) $gtaDatos['kpis']['productos'], ['stock' => ''], 'info'], ['Bajo mínimo', (string) $gtaDatos['kpis']['bajo'], ['stock' => 'bajo'], 'warning'], ['Sin stock', (string) $gtaDatos['kpis']['sin'], ['stock' => 'sin'], 'danger']] as [$l, $v, $c, $t]): ?>
            <a <?php echo $gtaNav($c + ['p' => '']); ?> class="rounded-lg border p-3 <?php echo $gtaF['stock'] === $c['stock'] ? 'border-tertiary/40 bg-tertiary/10' : 'border-secondary/10 bg-surface hover:border-tertiary/30'; ?>"><p class="text-[11px] text-secondary"><?php echo s($l); ?></p><p class="text-xl font-bold mt-1 <?php echo $t === 'danger' && $v !== '0' ? 'text-red-700' : ($t === 'warning' && $v !== '0' ? 'text-amber-700' : 'text-primary'); ?>"><?php echo s($v); ?></p></a>
        <?php endforeach; ?>
        <?php if ($gtcCostes): ?><a <?php echo gtinv_nav('gtalm_almacen', ['tab' => 'valoracion']); ?> class="rounded-lg border border-secondary/10 bg-surface p-3 hover:border-tertiary/30"><p class="text-[11px] text-secondary">Valor a coste medio</p><p class="text-xl font-bold text-primary mt-1"><?php echo s(gtinv_dinero($gtaDatos['kpis']['valor'])); ?></p></a><?php endif; ?>
    </div>
    <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="bg-surface rounded-lg border border-secondary/10 p-4 flex flex-wrap items-end gap-3" data-guia="alm-buscar">
        <input type="hidden" name="view" value="gtalm_almacen"><input type="hidden" name="tab" value="existencias">
        <?php if ($gtaF['stock'] !== ''): ?><input type="hidden" name="stock" value="<?php echo s($gtaF['stock']); ?>"><?php endif; ?>
        <div class="grow min-w-[14rem]"><label class="<?php echo s($gtaLabel); ?>" for="gta-q">Buscar</label><input id="gta-q" name="q" value="<?php echo s($gtaF['q']); ?>" placeholder="Referencia, nombre, marca, código de barras…" class="<?php echo s($gtaIn); ?>"></div>
        <div class="min-w-[12rem]"><label class="<?php echo s($gtaLabel); ?>" for="gta-f">Familia</label><select id="gta-f" name="familia" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s($gtaSel); ?>"><option value="">Todas</option><?php foreach (gtcat_familias($pdo) as $fa): ?><option value="<?php echo s($fa); ?>" <?php echo $gtaF['familia'] === $fa ? 'selected' : ''; ?>><?php echo s($fa); ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="<?php echo s($gtaBtn); ?>">Filtrar</button>
    </form>
    <div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto" data-guia="alm-existencias">
        <?php if ($gtaDatos['filas'] === []): ?>
            <p class="p-6 text-sm text-secondary">No hay piezas con existencias que coincidan. Las piezas se dan de alta en el <a <?php echo gtinv_nav('gtcat_piezas'); ?> class="text-tertiary hover:underline">catálogo</a>.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-3 py-2">Pieza</th><th class="px-3 py-2">Ubicación</th><th class="px-3 py-2 text-right">Stock</th><th class="px-3 py-2 text-right">Apartado en órdenes</th><th class="px-3 py-2 text-right">Disponible</th><th class="px-3 py-2 text-right">Mín. / Máx.</th><th class="px-3 py-2 text-right">Pedido</th><?php if ($gtcCostes): ?><th class="px-3 py-2 text-right">Coste medio</th><th class="px-3 py-2 text-right">Valor</th><?php endif; ?></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($gtaDatos['filas'] as $r): $stk = (float) $r['stock_actual']; $disp = $stk - $r['comprometido']; $tono = $stk <= 0 ? 'danger' : ((float) $r['stock_minimo'] > 0 && $disp <= (float) $r['stock_minimo'] ? 'warning' : 'success'); ?>
                        <tr class="hover:bg-neutral/30">
                            <td class="px-3 py-2"><a <?php echo gtinv_nav('gtcat_ficha', ['id' => (int) $r['id'], 'tab' => 'stock']); ?> class="font-bold text-tertiary hover:underline"><?php echo s((string) $r['referencia']); ?></a> <span class="text-primary"><?php echo s((string) $r['nombre']); ?></span></td>
                            <td class="px-3 py-2 text-secondary"><?php echo s((string) ($r['ubicacion'] ?? '—')); ?></td>
                            <td class="px-3 py-2 text-right"><span class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[10px] <?php echo s(gtinv_tono($tono)); ?>"><?php echo s(gtinv_cant($stk)); ?> <?php echo s((string) $r['unidad']); ?></span></td>
                            <td class="px-3 py-2 text-right text-secondary"><?php echo $r['comprometido'] > 0 ? s(gtinv_cant($r['comprometido'])) : '—'; ?></td>
                            <td class="px-3 py-2 text-right font-bold"><?php echo s(gtinv_cant($disp)); ?></td>
                            <td class="px-3 py-2 text-right text-secondary"><?php echo s(gtinv_cant($r['stock_minimo'])); ?> / <?php echo (float) $r['stock_maximo'] > 0 ? s(gtinv_cant($r['stock_maximo'])) : '—'; ?></td>
                            <td class="px-3 py-2 text-right text-secondary"><?php echo ($gtaPend[(int) $r['id']] ?? 0) > 0 ? s(gtinv_cant($gtaPend[(int) $r['id']])) : '—'; ?></td>
                            <?php if ($gtcCostes): ?><td class="px-3 py-2 text-right"><?php echo s(gtinv_dinero((float) $r['coste_medio'])); ?></td><td class="px-3 py-2 text-right"><?php echo s(gtinv_dinero(max(0.0, $stk) * (float) $r['coste_medio'])); ?></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php if ($gtaPaginas > 1): ?><nav class="flex justify-center gap-1"><?php for ($i = max(1, $gtaPag - 3); $i <= min($gtaPaginas, $gtaPag + 3); $i++): ?><a <?php echo $gtaNav(['p' => $i]); ?> class="rounded-md px-3 py-1 text-xs <?php echo $i === $gtaPag ? 'bg-tertiary text-white' : 'text-secondary border border-secondary/15'; ?>"><?php echo $i; ?></a><?php endfor; ?></nav><?php endif; ?>

    <?php $gtaOpc = array_values(array_filter(gtcat_opciones($pdo), static fn ($o) => (int) $o['es_servicio'] === 0)); ?>
    <form <?php echo gtinv_form('gtalm_almacen', 'alm_movimiento', ['tab' => 'existencias']); ?> class="<?php echo s($gtaCard); ?>" data-guia="alm-movimiento">
        <?php echo $gtaTitulo('Movimiento manual', 'Entrada, salida o regularización', 'Las entradas de proveedor se registran mejor recibiendo el pedido en Compras; aquí van compras sueltas, roturas, uso interno o correcciones.'); ?>
        <div class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
            <div class="md:col-span-2"><label class="<?php echo s($gtaLabel); ?>" for="gta-mp">Pieza</label><select id="gta-mp" name="pieza_id" required data-core-select class="<?php echo s($gtaSel); ?>"><option value="">Elige…</option><?php foreach ($gtaOpc as $o): ?><option value="<?php echo (int) $o['id']; ?>"><?php echo s($o['referencia'] . ' · ' . $o['nombre'] . ' (stock ' . gtinv_cant($o['stock_actual']) . ')'); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtaLabel); ?>" for="gta-mt">Tipo</label><select id="gta-mt" name="tipo" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s($gtaSel); ?>"><option value="entrada">Entrada</option><option value="salida">Salida</option><option value="regularizar">Regularizar a…</option></select></div>
            <div><label class="<?php echo s($gtaLabel); ?>" for="gta-mq">Cantidad</label><input id="gta-mq" name="cantidad" inputmode="decimal" required class="<?php echo s($gtaIn); ?>"></div>
            <?php if ($gtcCostes): ?><div><label class="<?php echo s($gtaLabel); ?>" for="gta-mc">Coste ud. (entradas)</label><input id="gta-mc" name="coste" inputmode="decimal" class="<?php echo s($gtaIn); ?>"></div><?php endif; ?>
            <div class="<?php echo $gtcCostes ? '' : 'md:col-span-2'; ?>"><label class="<?php echo s($gtaLabel); ?>" for="gta-mn">Motivo</label><input id="gta-mn" name="nota" maxlength="255" class="<?php echo s($gtaIn); ?>"></div>
        </div>
        <div class="flex justify-end"><button type="submit" class="<?php echo s($gtaBtn); ?>">Registrar movimiento</button></div>
    </form>

<?php elseif ($gtaTab === 'movimientos'):
    $gtaF = ['q' => trim((string) ($_GET['q'] ?? '')), 'tipo' => (string) ($_GET['tipo'] ?? ''), 'desde' => (string) ($_GET['desde'] ?? ''), 'hasta' => (string) ($_GET['hasta'] ?? '')];
    $gtaPag = max(1, (int) ($_GET['p'] ?? 1));
    $gtcMov = gtalm_movimientos($pdo, $gtaF, $gtaPag, 60);
    $gtcConPieza = true;
    $gtaPaginas = max(1, (int) ceil($gtcMov['total'] / 60)); ?>
    <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="bg-surface rounded-lg border border-secondary/10 p-4 flex flex-wrap items-end gap-3" data-guia="alm-historial">
        <input type="hidden" name="view" value="gtalm_almacen"><input type="hidden" name="tab" value="movimientos">
        <div class="grow min-w-[12rem]"><label class="<?php echo s($gtaLabel); ?>" for="gta-vq">Pieza o nota</label><input id="gta-vq" name="q" value="<?php echo s($gtaF['q']); ?>" class="<?php echo s($gtaIn); ?>"></div>
        <div><label class="<?php echo s($gtaLabel); ?>" for="gta-vt">Tipo</label><select id="gta-vt" name="tipo" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s($gtaSel); ?>"><option value="">Todos</option><?php foreach (gtalm_tipos() as $k => [$t]): ?><option value="<?php echo s($k); ?>" <?php echo $gtaF['tipo'] === $k ? 'selected' : ''; ?>><?php echo s($t); ?></option><?php endforeach; ?></select></div>
        <div><label class="<?php echo s($gtaLabel); ?>" for="gta-vd">Desde</label><input id="gta-vd" name="desde" type="date" value="<?php echo s($gtaF['desde']); ?>" class="<?php echo s($gtaIn); ?>"></div>
        <div><label class="<?php echo s($gtaLabel); ?>" for="gta-vh">Hasta</label><input id="gta-vh" name="hasta" type="date" value="<?php echo s($gtaF['hasta']); ?>" class="<?php echo s($gtaIn); ?>"></div>
        <button type="submit" class="<?php echo s($gtaBtn); ?>">Filtrar</button>
    </form>
    <p class="label-mono text-[10px] text-secondary"><?php echo (int) $gtcMov['total']; ?> movimiento(s)</p>
    <?php include __DIR__ . '/partials/gtalm_movimientos_tabla.php'; ?>
    <?php if ($gtaPaginas > 1): ?><nav class="flex justify-center gap-1"><?php for ($i = max(1, $gtaPag - 3); $i <= min($gtaPaginas, $gtaPag + 3); $i++): ?><a <?php echo gtinv_nav('gtalm_almacen', $gtaF + ['tab' => 'movimientos', 'p' => $i]); ?> class="rounded-md px-3 py-1 text-xs <?php echo $i === $gtaPag ? 'bg-tertiary text-white' : 'text-secondary border border-secondary/15'; ?>"><?php echo $i; ?></a><?php endfor; ?></nav><?php endif; ?>

<?php elseif ($gtaTab === 'alertas'):
    $gtaProv = gtcmp_proveedores($pdo, true);
    $gtaGrupos = [];
    foreach ($gtaAlertas as $a) {
        $gtaGrupos[(int) ($a['proveedor_id'] ?? 0)][] = $a;
    } ?>
    <div class="rounded-md border px-4 py-3 text-sm <?php echo s(gtinv_tono('info')); ?>" data-guia="alm-alertas">Piezas cuyo disponible (stock − apartado en órdenes) está en su mínimo o por debajo. La cantidad sugerida repone hasta el máximo (o el doble del mínimo) descontando lo ya pedido. Marca lo que quieras pedir y se crea un pedido en borrador por proveedor.</div>
    <?php if ($gtaAlertas === []): ?>
        <div class="bg-surface rounded-lg border border-secondary/10 p-8 text-center text-sm text-secondary">Todo en orden: ninguna pieza está por debajo de su stock mínimo.</div>
    <?php endif; ?>
    <?php foreach ($gtaGrupos as $provId => $lista): $provNombre = (string) ($lista[0]['proveedor_nombre'] ?? ''); ?>
        <form <?php echo gtinv_form('gtalm_almacen', 'cmp_reposicion', ['tab' => 'alertas']); ?> class="<?php echo s($gtaCard); ?>">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <?php echo $gtaTitulo('Reposición', $provId > 0 ? $provNombre : 'Sin proveedor habitual', count($lista) . ' pieza(s) bajo mínimo'); ?>
                <?php if ($provId > 0): ?><input type="hidden" name="supplier_id" value="<?php echo (int) $provId; ?>">
                <?php else: ?><div class="min-w-[14rem]"><label class="<?php echo s($gtaLabel); ?>" for="gta-rp-<?php echo (int) $provId; ?>">Pedir a</label><select id="gta-rp-<?php echo (int) $provId; ?>" name="supplier_id" required data-core-select class="<?php echo s($gtaSel); ?>"><option value="">Elige proveedor…</option><?php foreach ($gtaProv as $pv): ?><option value="<?php echo (int) $pv['id']; ?>"><?php echo s((string) $pv['name']); ?></option><?php endforeach; ?></select></div><?php endif; ?>
            </div>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-2 py-2"></th><th class="px-2 py-2">Pieza</th><th class="px-2 py-2 text-right">Stock</th><th class="px-2 py-2 text-right">Apartado</th><th class="px-2 py-2 text-right">Mínimo</th><th class="px-2 py-2 text-right">Ya pedido</th><th class="px-2 py-2 text-right">Pedir</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($lista as $a): ?>
                        <tr>
                            <td class="px-2 py-2"><input type="checkbox" name="sel[]" value="<?php echo (int) $a['id']; ?>" <?php echo $a['sugerido'] > 0 ? 'checked' : ''; ?> aria-label="Pedir <?php echo s((string) $a['nombre']); ?>" class="<?php echo s(ui_field_classes('choice')); ?>"></td>
                            <td class="px-2 py-2"><a <?php echo gtinv_nav('gtcat_ficha', ['id' => (int) $a['id'], 'tab' => 'stock']); ?> class="text-tertiary hover:underline"><?php echo s((string) $a['referencia']); ?></a> <?php echo s((string) $a['nombre']); ?></td>
                            <td class="px-2 py-2 text-right <?php echo (float) $a['stock_actual'] <= 0 ? 'text-red-700 font-bold' : ''; ?>"><?php echo s(gtinv_cant($a['stock_actual'])); ?></td>
                            <td class="px-2 py-2 text-right text-secondary"><?php echo s(gtinv_cant($a['comprometido'])); ?></td>
                            <td class="px-2 py-2 text-right text-secondary"><?php echo s(gtinv_cant($a['stock_minimo'])); ?></td>
                            <td class="px-2 py-2 text-right text-secondary"><?php echo $a['en_pedido'] > 0 ? s(gtinv_cant($a['en_pedido'])) : '—'; ?></td>
                            <td class="px-2 py-2 text-right"><input name="cantidad[<?php echo (int) $a['id']; ?>]" value="<?php echo s(gtinv_cant($a['sugerido'])); ?>" inputmode="decimal" aria-label="Cantidad a pedir" class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-24 text-right"></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
            <div class="flex justify-end" data-guia="alm-reposicion"><button type="submit" class="<?php echo s($gtaBtn); ?>"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Crear pedido de reposición</button></div>
        </form>
    <?php endforeach; ?>

<?php elseif ($gtaTab === 'inventario'):
    $gtaRec = gtalm_recuentos($pdo); ?>
    <form <?php echo gtinv_form('gtalm_almacen', 'alm_recuento_nuevo', ['tab' => 'inventario']); ?> class="<?php echo s($gtaCard); ?>" data-guia="alm-recuento">
        <?php echo $gtaTitulo('Recuento', 'Empezar un recuento de inventario', 'Se toma una foto del stock teórico. Cuenta las piezas, anota lo contado y al cerrar se regulariza solo la diferencia (los movimientos que haya mientras cuentas se respetan).'); ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
            <div><label class="<?php echo s($gtaLabel); ?>" for="gta-rf">Familia (opcional)</label><select id="gta-rf" name="familia" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s($gtaSel); ?>"><option value="">Todo el almacén</option><?php foreach (gtcat_familias($pdo) as $fa): ?><option value="<?php echo s($fa); ?>"><?php echo s($fa); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtaLabel); ?>" for="gta-rn">Nota</label><input id="gta-rn" name="nota" maxlength="1000" placeholder="Inventario anual, cierre de trimestre…" class="<?php echo s($gtaIn); ?>"></div>
            <button type="submit" class="<?php echo s($gtaBtn); ?>">Empezar recuento</button>
        </div>
    </form>
    <div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto">
        <?php if ($gtaRec === []): ?><p class="p-6 text-sm text-secondary">Todavía no se ha hecho ningún recuento.</p><?php else: ?>
        <table class="w-full text-sm">
            <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-3 py-2">Recuento</th><th class="px-3 py-2">Alcance</th><th class="px-3 py-2">Estado</th><th class="px-3 py-2 text-right">Contadas</th><th class="px-3 py-2">Empezado</th><th class="px-3 py-2">Cerrado</th></tr></thead>
            <tbody class="divide-y divide-secondary/10">
                <?php foreach ($gtaRec as $r): $tono = ['abierto' => 'warning', 'cerrado' => 'success'][$r['estado']] ?? 'neutral'; ?>
                    <tr>
                        <td class="px-3 py-2"><a <?php echo gtinv_nav('gtalm_recuento', ['id' => (int) $r['id']]); ?> class="font-bold text-tertiary hover:underline"><?php echo s((string) $r['codigo']); ?></a></td>
                        <td class="px-3 py-2 text-secondary"><?php echo s((string) ($r['familia'] ?: 'Todo el almacén')); ?></td>
                        <td class="px-3 py-2"><span class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtinv_tono($tono)); ?>"><?php echo s(ucfirst((string) $r['estado'])); ?></span></td>
                        <td class="px-3 py-2 text-right"><?php echo (int) $r['contadas']; ?> / <?php echo (int) $r['lineas']; ?></td>
                        <td class="px-3 py-2 text-secondary"><?php echo s(gtinv_fecha($r['created_at'], true)); ?></td>
                        <td class="px-3 py-2 text-secondary"><?php echo s(gtinv_fecha($r['cerrado_at'], true)); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

<?php elseif ($gtaTab === 'valoracion'):
    $gtaVal = gtalm_valoracion($pdo); ?>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <?php foreach ([['Referencias con stock', (string) $gtaVal['total']['referencias']], ['Unidades', gtinv_cant($gtaVal['total']['unidades'])], ['Valor a coste medio', gtinv_dinero($gtaVal['total']['valor'])], ['Valor a PVP', gtinv_dinero($gtaVal['total']['valor_venta'])]] as [$l, $v]): ?>
            <div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary"><?php echo s($l); ?></p><p class="text-xl font-bold text-primary mt-1"><?php echo s($v); ?></p></div>
        <?php endforeach; ?>
    </div>
    <div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-3 py-2">Familia</th><th class="px-3 py-2 text-right">Referencias</th><th class="px-3 py-2 text-right">Unidades</th><th class="px-3 py-2 text-right">Valor a coste</th><th class="px-3 py-2 text-right">Valor a PVP</th><th class="px-3 py-2 text-right">% del almacén</th></tr></thead>
            <tbody class="divide-y divide-secondary/10">
                <?php foreach ($gtaVal['familias'] as $f): ?>
                    <tr><td class="px-3 py-2 text-primary"><?php echo s((string) $f['familia']); ?></td><td class="px-3 py-2 text-right"><?php echo (int) $f['referencias']; ?></td><td class="px-3 py-2 text-right"><?php echo s(gtinv_cant($f['unidades'])); ?></td><td class="px-3 py-2 text-right font-bold"><?php echo s(gtinv_dinero((float) $f['valor'])); ?></td><td class="px-3 py-2 text-right text-secondary"><?php echo s(gtinv_dinero((float) $f['valor_venta'])); ?></td><td class="px-3 py-2 text-right text-secondary"><?php echo $gtaVal['total']['valor'] > 0 ? s(number_format((float) $f['valor'] / $gtaVal['total']['valor'] * 100, 1, ',', '.')) . ' %' : '—'; ?></td></tr>
                <?php endforeach; ?>
                <?php if ($gtaVal['familias'] === []): ?><tr><td colspan="6" class="px-3 py-6 text-center text-secondary">El almacén está vacío.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <p class="text-xs text-secondary">El coste medio ponderado se recalcula en cada entrada con coste (recepción de pedidos y entradas manuales).</p>
    <?php
    $gtaValCsv = [];
    foreach ($pdo->query("SELECT referencia, nombre, familia, ubicacion, stock_actual, unidad, coste_medio, pvp FROM mod_gt_cat_piezas WHERE activo = 1 AND es_servicio = 0 AND stock_actual <> 0 ORDER BY familia, nombre")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $gtaVr) {
        $gtaValCsv[] = ['Referencia' => $gtaVr['referencia'], 'Pieza' => $gtaVr['nombre'], 'Familia' => (string) ($gtaVr['familia'] ?? ''), 'Ubicación' => (string) ($gtaVr['ubicacion'] ?? ''), 'Stock' => (float) $gtaVr['stock_actual'], 'Unidad' => $gtaVr['unidad'], 'Coste medio' => round((float) $gtaVr['coste_medio'], 4), 'Valor a coste' => round((float) $gtaVr['stock_actual'] * (float) $gtaVr['coste_medio'], 2), 'PVP' => (float) $gtaVr['pvp'], 'Valor a PVP' => round((float) $gtaVr['stock_actual'] * (float) $gtaVr['pvp'], 2)];
    }
    ?>
    <div class="flex flex-wrap gap-2" data-gtalm-valoracion="1" data-guia="alm-valoracion">
        <button type="button" data-gtalm-csv="1" class="<?php echo s($gtaBtn); ?>"><i <?php echo core_icon_attrs('save', 'h-4 w-4'); ?>></i>Exportar valoración (CSV)</button>
        <button type="button" onclick="window.print()" class="<?php echo s($gtaBtn2); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Imprimir / PDF</button>
        <script type="application/json" data-gtalm-csv-datos><?php echo json_encode($gtaValCsv, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
    </div>
    <script data-fragment-script="gtalm-valoracion-csv">
    (() => {
        const box = document.querySelector('[data-gtalm-valoracion="1"]');
        if (!box || box.dataset.bound === '1') return;
        box.dataset.bound = '1';
        box.querySelector('[data-gtalm-csv]')?.addEventListener('click', () => {
            let filas = [];
            try { filas = JSON.parse(box.querySelector('[data-gtalm-csv-datos]')?.textContent || '[]'); } catch (e) {}
            if (!filas.length) { window.CorePines?.toast?.({ type: 'error', message: 'El almacén está vacío.' }); return; }
            const cols = Object.keys(filas[0]);
            const cel = (v) => { const t = typeof v === 'number' ? String(v).replace('.', ',') : String(v ?? ''); return /[";\n]/.test(t) ? '"' + t.replace(/"/g, '""') + '"' : t; };
            const csv = [cols.map(cel).join(';')].concat(filas.map((f) => cols.map((c) => cel(f[c])).join(';'))).join('\r\n');
            const a = document.createElement('a');
            a.href = URL.createObjectURL(new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8' }));
            a.download = 'valoracion_almacen_<?php echo date('Y-m-d'); ?>.csv';
            document.body.appendChild(a); a.click();
            setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 500);
        });
    })();
    </script>

<?php else:
    $gtaAj = gtalm_ajustes($pdo); ?>
    <form <?php echo gtinv_form('gtalm_almacen', 'alm_ajustes', ['tab' => 'ajustes']); ?> class="<?php echo s($gtaCard); ?>" data-guia="alm-ajustes">
        <?php echo $gtaTitulo('Almacén', 'Ajustes'); ?>
        <label class="flex items-start gap-3 text-sm text-primary"><input type="checkbox" name="descontar_montaje" value="1" <?php echo $gtaAj['descontar_montaje'] ? 'checked' : ''; ?> class="mt-1 <?php echo s(ui_field_classes('choice')); ?>"><span><b>Descontar del almacén al montar</b><br><span class="text-secondary">Una pieza del catálogo añadida a una orden como «En stock» se descuenta al marcarla «Montada» y vuelve si se desmonta o se borra. Las pedidas para la orden no se descuentan.</span></span></label>
        <label class="flex items-start gap-3 text-sm text-primary"><input type="checkbox" name="permitir_negativo" value="1" <?php echo $gtaAj['permitir_negativo'] ? 'checked' : ''; ?> class="mt-1 <?php echo s(ui_field_classes('choice')); ?>"><span><b>Permitir stock negativo</b><br><span class="text-secondary">Apagado: no se puede montar ni sacar una pieza sin existencias (aviso claro). Encendido: se permite y el stock queda en negativo hasta que se registre la entrada.</span></span></label>
        <div class="flex justify-end"><button type="submit" class="<?php echo s($gtaBtn); ?>">Guardar ajustes</button></div>
    </form>
<?php endif; ?>
</div>
<?php echo gtinv_select_script(); ?>
