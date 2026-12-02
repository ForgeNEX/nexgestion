<?php
/**
 * Catálogo de piezas · listado. Búsqueda por referencia, nombre, marca, código
 * de barras, referencia de proveedor o compatibilidad; KPIs clicables de stock;
 * filtros por familia, tipo y estado. (Referencia: erp_logistica_catalogo.)
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/almacen.php';

gtinv_ensure_schema($pdo);
$gtcF = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'familia' => trim((string) ($_GET['familia'] ?? '')),
    'tipo' => in_array($_GET['tipo'] ?? '', ['producto', 'servicio'], true) ? (string) $_GET['tipo'] : '',
    'estado' => in_array($_GET['estado'] ?? '', ['activas', 'inactivas', 'todas'], true) ? (string) $_GET['estado'] : 'activas',
    'stock' => in_array($_GET['stock'] ?? '', ['bajo', 'sin', 'con'], true) ? (string) $_GET['stock'] : '',
];
$gtcPagina = max(1, (int) ($_GET['p'] ?? 1));
$gtcPorPagina = 50;
$gtcDatos = ['filas' => [], 'total' => 0, 'kpis' => ['total' => 0, 'bajo' => 0, 'sin' => 0, 'valor' => 0.0]];
$gtcFallo = '';
try {
    $gtcDatos = gtcat_listado($pdo, $gtcF, $gtcPagina, $gtcPorPagina);
} catch (Throwable $e) {
    error_log('[gestion_taller] gtcat_piezas: ' . $e->getMessage());
    $gtcFallo = 'No se pudo cargar el catálogo.';
}
$gtcCostes = gtinv_ver_costes($pdo);
$gtcFamilias = gtcat_familias($pdo);
$gtcPaginas = max(1, (int) ceil($gtcDatos['total'] / $gtcPorPagina));
$gtcNav = static fn (array $cambios = []): string => gtinv_nav('gtcat_piezas', array_merge($gtcF, $cambios));
$gtcBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtcBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtcChip = static fn (bool $on): string => 'inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs ' . ($on ? 'border-tertiary/40 bg-tertiary/10 text-tertiary' : 'border-secondary/15 text-secondary hover:text-primary');
$gtcKpis = [
    ['Piezas activas', (string) $gtcDatos['kpis']['total'], ['stock' => ''], 'package', 'info', $gtcF['stock'] === ''],
    ['Bajo mínimo', (string) $gtcDatos['kpis']['bajo'], ['stock' => 'bajo'], 'alert-triangle', 'warning', $gtcF['stock'] === 'bajo'],
    ['Sin stock', (string) $gtcDatos['kpis']['sin'], ['stock' => 'sin'], 'package-x', 'danger', $gtcF['stock'] === 'sin'],
];
if ($gtcCostes) {
    $gtcKpis[] = ['Valor del almacén (coste medio)', gtinv_dinero($gtcDatos['kpis']['valor']), ['stock' => 'con'], 'euro', 'success', $gtcF['stock'] === 'con'];
}
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtcat-lista="1">
    <?php $gtpaSectionActive = 'gtcat_piezas'; include __DIR__ . '/partials/gtpa_section_nav.php'; ?>
    <?php echo gtinv_feedback($module_action_result ?? null); ?>
    <?php if ($gtcFallo !== ''): ?><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700"><?php echo s($gtcFallo); ?></p></div><?php endif; ?>

    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <a <?php echo gtinv_nav('gtcat_ficha'); ?> data-guia="cat-nueva" class="<?php echo s($gtcBtn); ?>"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Nueva pieza</a>
        <a <?php echo gtinv_nav('gtcat_importar'); ?> data-guia="cat-importar" class="<?php echo s($gtcBtn2); ?>"><i <?php echo core_icon_attrs('upload', 'h-4 w-4'); ?>></i>Importar CSV</a>
        <a <?php echo gtinv_nav('gtalm_almacen'); ?> class="<?php echo s($gtcBtn2); ?>">Almacén</a>
        <a <?php echo gtinv_nav('gtcmp_pedidos'); ?> class="<?php echo s($gtcBtn2); ?>">Compras</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Catálogo de piezas';
    $moduleHeroDescription = 'Recambios, consumibles y servicios del taller con su referencia, precios, proveedor y existencias.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtcat_piezas'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <form method="get" action="admin.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" hx-sync="this:replace" data-guia="cat-buscar" class="bg-surface rounded-lg border border-secondary/10 p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="view" value="gtcat_piezas">
        <?php foreach (['tipo', 'estado', 'stock'] as $k): if ($gtcF[$k] !== ''): ?><input type="hidden" name="<?php echo s($k); ?>" value="<?php echo s($gtcF[$k]); ?>"><?php endif; endforeach; ?>
        <div class="grow min-w-[16rem]">
            <label for="gtcat-q" class="block <?php echo s(ui_field_label_classes('sm')); ?>">Buscar pieza</label>
            <input id="gtcat-q" name="q" value="<?php echo s($gtcF['q']); ?>" autocomplete="off" autofocus placeholder="Referencia, nombre, marca, código de barras, ref. del proveedor o vehículo compatible" class="<?php echo s(ui_field_classes('text')); ?>">
        </div>
        <div class="min-w-[12rem]">
            <label for="gtcat-familia" class="block <?php echo s(ui_field_label_classes('sm')); ?>">Familia</label>
            <select id="gtcat-familia" name="familia" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s(ui_field_classes('select')); ?>">
                <option value="">Todas</option>
                <?php foreach ($gtcFamilias as $fa): ?><option value="<?php echo s($fa); ?>" <?php echo $gtcF['familia'] === $fa ? 'selected' : ''; ?>><?php echo s($fa); ?></option><?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="<?php echo s($gtcBtn); ?>"><i <?php echo core_icon_attrs('search', 'h-4 w-4'); ?>></i>Buscar</button>
        <?php if ($gtcF['q'] !== '' || $gtcF['familia'] !== '' || $gtcF['tipo'] !== '' || $gtcF['stock'] !== '' || $gtcF['estado'] !== 'activas'): ?>
            <a <?php echo gtinv_nav('gtcat_piezas'); ?> class="label-mono text-[10px] text-secondary hover:text-primary underline">Limpiar</a>
        <?php endif; ?>
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-<?php echo count($gtcKpis); ?> gap-3" data-guia="cat-kpis">
        <?php foreach ($gtcKpis as [$label, $valor, $cambio, $icono, $tono, $on]): ?>
            <a <?php echo $gtcNav($cambio + ['p' => '']); ?> class="rounded-lg border p-3 <?php echo $on ? 'border-tertiary/40 bg-tertiary/10 ring-1 ring-tertiary/30' : 'border-secondary/10 bg-surface hover:border-tertiary/30'; ?>">
                <div class="flex items-start justify-between gap-2">
                    <p class="text-[11px] text-secondary leading-tight"><?php echo s($label); ?></p>
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-md border <?php echo s(gtinv_tono($tono)); ?>"><i <?php echo core_icon_attrs($icono, 'h-4 w-4'); ?>></i></span>
                </div>
                <p class="text-xl font-bold text-primary mt-1"><?php echo s($valor); ?></p>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="flex flex-wrap items-center gap-1.5" data-guia="cat-filtros">
        <a <?php echo $gtcNav(['tipo' => '', 'p' => '']); ?> class="<?php echo s($gtcChip($gtcF['tipo'] === '')); ?>">Todo</a>
        <a <?php echo $gtcNav(['tipo' => 'producto', 'p' => '']); ?> class="<?php echo s($gtcChip($gtcF['tipo'] === 'producto')); ?>">Con existencias</a>
        <a <?php echo $gtcNav(['tipo' => 'servicio', 'p' => '']); ?> class="<?php echo s($gtcChip($gtcF['tipo'] === 'servicio')); ?>">Servicios</a>
        <span class="mx-1 h-4 w-px bg-secondary/20"></span>
        <a <?php echo $gtcNav(['estado' => 'activas', 'p' => '']); ?> class="<?php echo s($gtcChip($gtcF['estado'] === 'activas')); ?>">Activas</a>
        <a <?php echo $gtcNav(['estado' => 'inactivas', 'p' => '']); ?> class="<?php echo s($gtcChip($gtcF['estado'] === 'inactivas')); ?>">Desactivadas</a>
        <a <?php echo $gtcNav(['estado' => 'todas', 'p' => '']); ?> class="<?php echo s($gtcChip($gtcF['estado'] === 'todas')); ?>">Todas</a>
    </div>

    <p class="label-mono text-[10px] text-secondary"><?php echo (int) $gtcDatos['total']; ?> pieza(s)</p>

    <?php if ($gtcDatos['filas'] === []): ?>
        <div class="bg-surface rounded-lg border border-secondary/10 p-8 text-center space-y-3" data-guia="cat-tabla">
            <p class="text-sm text-secondary"><?php echo $gtcDatos['kpis']['total'] === 0 ? 'El catálogo está vacío. Da de alta tus piezas o impórtalas desde la tarifa de tu proveedor.' : 'No hay piezas que coincidan.'; ?></p>
            <div class="flex justify-center gap-2">
                <a <?php echo gtinv_nav('gtcat_ficha', $gtcF['q'] !== '' ? ['nombre' => $gtcF['q']] : []); ?> class="<?php echo s($gtcBtn); ?>">Nueva pieza<?php echo $gtcF['q'] !== '' ? ' «' . s($gtcF['q']) . '»' : ''; ?></a>
                <a <?php echo gtinv_nav('gtcat_importar'); ?> class="<?php echo s($gtcBtn2); ?>">Importar CSV</a>
            </div>
        </div>
    <?php else: ?>
        <div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto" data-guia="cat-tabla">
            <table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10">
                    <th class="px-3 py-2">Referencia</th><th class="px-3 py-2">Pieza</th><th class="px-3 py-2">Familia</th><th class="px-3 py-2">Ubicación</th>
                    <th class="px-3 py-2 text-right">Stock</th><th class="px-3 py-2 text-right">En órdenes</th>
                    <?php if ($gtcCostes): ?><th class="px-3 py-2 text-right">Coste</th><?php endif; ?>
                    <th class="px-3 py-2 text-right">PVP</th><?php if ($gtcCostes): ?><th class="px-3 py-2 text-right">Margen</th><?php endif; ?>
                </tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($gtcDatos['filas'] as $r):
                        $srv = (int) $r['es_servicio'] === 1;
                        $stk = (float) $r['stock_actual'];
                        $tono = $srv ? 'neutral' : ($stk <= 0 ? 'danger' : ((float) $r['stock_minimo'] > 0 && $stk <= (float) $r['stock_minimo'] ? 'warning' : 'success'));
                        $coste = gtcat_coste_referencia($pdo, $r);
                        $margen = $coste > 0 && (float) $r['pvp'] > 0 ? ((float) $r['pvp'] / $coste - 1) * 100 : null; ?>
                        <tr class="hover:bg-neutral/30 <?php echo (int) $r['activo'] === 1 ? '' : 'opacity-60'; ?>">
                            <td class="px-3 py-2 whitespace-nowrap"><a <?php echo gtinv_nav('gtcat_ficha', ['id' => (int) $r['id']]); ?> class="font-bold text-tertiary hover:underline"><?php echo s((string) $r['referencia']); ?></a></td>
                            <td class="px-3 py-2">
                                <a <?php echo gtinv_nav('gtcat_ficha', ['id' => (int) $r['id']]); ?> class="text-primary hover:underline"><?php echo s((string) $r['nombre']); ?></a>
                                <span class="block text-xs text-secondary"><?php echo s(trim((string) ($r['marca'] ?? '') . ((string) ($r['proveedor_nombre'] ?? '') !== '' ? ' · ' . $r['proveedor_nombre'] : ''), ' ·')); ?><?php echo (int) $r['activo'] === 1 ? '' : ' · desactivada'; ?></span>
                            </td>
                            <td class="px-3 py-2 text-secondary"><?php echo s((string) ($r['familia'] ?? '—')); ?></td>
                            <td class="px-3 py-2 text-secondary"><?php echo s((string) ($r['ubicacion'] ?? '—')); ?></td>
                            <td class="px-3 py-2 text-right whitespace-nowrap"><?php if ($srv): ?><span class="label-mono text-[9px] text-secondary">servicio</span><?php else: ?><span class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[10px] <?php echo s(gtinv_tono($tono)); ?>"><?php echo s(gtinv_cant($stk)); ?> <?php echo s((string) $r['unidad']); ?></span><?php endif; ?></td>
                            <td class="px-3 py-2 text-right text-secondary"><?php echo !$srv && $r['comprometido'] > 0 ? s(gtinv_cant($r['comprometido'])) : '—'; ?></td>
                            <?php if ($gtcCostes): ?><td class="px-3 py-2 text-right whitespace-nowrap"><?php echo s(gtinv_dinero($coste)); ?></td><?php endif; ?>
                            <td class="px-3 py-2 text-right whitespace-nowrap font-bold text-primary"><?php echo s(gtinv_dinero((float) $r['pvp'])); ?></td>
                            <?php if ($gtcCostes): ?><td class="px-3 py-2 text-right text-secondary"><?php echo $margen !== null ? s(number_format($margen, 1, ',', '.')) . ' %' : '—'; ?></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($gtcPaginas > 1): ?>
            <nav class="flex items-center justify-center gap-1" aria-label="Páginas">
                <?php for ($i = max(1, $gtcPagina - 3); $i <= min($gtcPaginas, $gtcPagina + 3); $i++): ?>
                    <a <?php echo $gtcNav(['p' => $i]); ?> class="rounded-md px-3 py-1 text-xs <?php echo $i === $gtcPagina ? 'bg-tertiary text-white' : 'text-secondary hover:text-primary border border-secondary/15'; ?>"><?php echo $i; ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php echo gtinv_select_script(); ?>
