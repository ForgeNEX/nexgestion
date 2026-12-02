<?php
/**
 * tec_almacen · Almacén y material: stock por almacén (principal + furgonetas), catálogo, entradas,
 * carga/devolución de furgonetas, traspasos entre técnicos, herramientas y EPI, movimientos y almacenes.
 * La lógica vive en includes/tec_almacen.php.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/tec_ui.php';
require_once __DIR__ . '/../includes/tec_almacen.php';

/** Tabla de movimientos (compartida por varias pestañas). */
if (!function_exists('tec_alm_render_movs')) {
function tec_alm_render_movs(array $movs, array $tecnicos, array $almacenes, array $tipos): void
{
    if (!$movs) {
        echo '<div class="tec-empty">Sin movimientos.</div>';
        return;
    }
    $tonos = ['entrada' => 'success', 'carga_furgoneta' => 'info', 'devolucion_almacen' => 'neutral', 'traspaso_tecnico' => 'warning', 'instalacion' => 'success',
        'retirada' => 'info', 'averia' => 'danger', 'devolucion_operadora' => 'special', 'consumo' => 'neutral', 'ajuste' => 'warning', 'baja' => 'neutral'];
    echo '<div class="tec-table-wrap"><table class="tec-table"><thead><tr><th>Fecha</th><th>Tipo</th><th>Artículo</th><th class="num">Cant.</th><th>Recorrido</th><th>Estado</th><th>Notas</th></tr></thead><tbody>';
    foreach ($movs as $m) {
        $serie = (string) ($m['numero_serie'] ?? '');
        echo '<tr><td style="white-space:nowrap">' . s(tec_fecha_humana((string) $m['created_at'])) . '</td>'
            . '<td>' . tec_badge($tipos[(string) $m['tipo']] ?? (string) $m['tipo'], $tonos[(string) $m['tipo']] ?? 'neutral') . '</td>'
            . '<td>' . s((string) $m['articulo_nombre']) . ($serie !== '' ? '<div><a class="tec-alm-serie" ' . tec_nav_attrs(tec_url('tec_equipos', ['serie' => $serie])) . '>' . s($serie) . '</a></div>' : '') . '</td>'
            . '<td class="num">' . s(tec_fmt_num((float) $m['cantidad'])) . ' <span class="tec-muted">' . s((string) ($m['unidad'] ?? '')) . '</span></td>'
            . '<td>' . s(tec_movimiento_describir($m, $tecnicos, $almacenes)) . '</td>'
            . '<td>' . ((string) $m['estado'] === 'confirmado' ? '<span class="tec-muted">Confirmado</span>' : tec_badge(ucfirst((string) $m['estado']), (string) $m['estado'] === 'pendiente' ? 'warning' : 'danger')) . '</td>'
            . '<td class="tec-muted">' . s((string) ($m['notas'] ?? '')) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
}

$pdo = ($pdo ?? null) instanceof PDO ? $pdo : $GLOBALS['pdo'];
if (tec_guard_schema($pdo)) {
    return;
}

$VIEW = 'tec_almacen';
$puede = tec_puede('tec_almacen.gestionar');
$tabs = [
    'stock' => 'Stock', 'articulos' => 'Artículos', 'entradas' => 'Entradas', 'carga' => 'Cargar / devolver furgoneta',
    'traspasos' => 'Traspasos', 'epi' => 'Herramientas y EPI', 'movimientos' => 'Movimientos', 'almacenes' => 'Almacenes',
];
$tab = (string) ($_GET['tab'] ?? 'stock');
if (!isset($tabs[$tab])) {
    $tab = 'stock';
}

$tecnicos = tec_tecnicos($pdo, false);
$tecActivos = tec_tecnicos($pdo);
$almacenes = tec_almacenes($pdo, false);
$almActivos = array_filter($almacenes, static fn($a) => (int) $a['activo'] === 1);
$articulos = tec_articulos($pdo, '', false);
$artActivos = array_filter($articulos, static fn($a) => (int) $a['activo'] === 1);
$cats = tec_articulo_categorias();
$principalId = tec_almacen_principal_id($pdo);
$tipos = tec_movimiento_tipos();
$pendientes = tec_traspasos($pdo, 'pendiente');
$alertasEpi = tec_asignaciones_alertas($pdo, 30);
$mx = tec_stock_matriz($pdo);
$bajoMinimo = [];
foreach ($mx['articulos'] as $aid => $a) {
    $min = (float) $a['stock_minimo'];
    $enPrincipal = (float) ($mx['cant'][$aid][$principalId] ?? 0);
    if ($min > 0 && $enPrincipal < $min) {
        $bajoMinimo[$aid] = $enPrincipal;
    }
}
$kp = tec_equipos_kpis($pdo);

$tn = static fn($id) => $id && isset($tecnicos[(int) $id]) ? tec_tecnico_nombre($tecnicos[(int) $id]) : '—';
$an = static fn($id) => $id && isset($almacenes[(int) $id]) ? (string) $almacenes[(int) $id]['nombre'] : '—';
$opt = static function (array $items, $sel, string $vacio = ''): string {
    $h = $vacio !== '' ? '<option value="">' . s($vacio) . '</option>' : '';
    foreach ($items as $v => $l) {
        $h .= '<option value="' . s($v) . '"' . ((string) $sel === (string) $v ? ' selected' : '') . '>' . s($l) . '</option>';
    }
    return $h;
};
$tecOpts = [];
foreach ($tecActivos as $id => $t) {
    $tecOpts[$id] = tec_tecnico_nombre($t);
}
$almOpts = [];
foreach ($almActivos as $id => $a) {
    $almOpts[$id] = $a['nombre'] . ((string) $a['tipo'] === 'furgoneta' && $a['tecnico_nombre'] !== '' && !str_contains((string) $a['nombre'], (string) $a['tec_nombre']) ? ' · ' . $a['tecnico_nombre'] : '');
}
$almBaseOpts = [];
foreach ($almActivos as $id => $a) {
    if ((string) $a['tipo'] !== 'furgoneta') {
        $almBaseOpts[$id] = $a['nombre'];
    }
}
$artOpts = static function (array $arts, ?int $serial = null, array $catsIn = []) use ($cats): array {
    $o = [];
    foreach ($arts as $id => $a) {
        if ($serial !== null && (int) $a['serializado'] !== $serial) {
            continue;
        }
        if ($catsIn !== [] && !in_array((string) $a['categoria'], $catsIn, true)) {
            continue;
        }
        $o[$id] = $a['codigo'] . ' · ' . $a['nombre'];
    }
    return $o;
};
$exportUrl = tec_action_url($VIEW, 'almacen_export', ['tipo' => in_array($tab, ['movimientos', 'articulos'], true) ? $tab : ($tab === 'epi' ? 'asignaciones' : 'stock')]
    + ($tab === 'movimientos' ? array_intersect_key($_GET, array_flip(['desde', 'hasta', 'tipo', 'estado', 'articulo_id', 'almacen_id', 'tecnico_id', 'q'])) : []));

$acciones = '<a href="' . s($exportUrl) . '" target="_blank" rel="noopener" hx-boost="false" class="' . s(tec_btn('secondary', 'sm')) . '">' . tec_icon('download', 'tec-ico h-4 w-4') . 'Exportar Excel</a>'
    . '<a ' . tec_nav_attrs(tec_url('tec_equipos')) . ' class="' . s(tec_btn('secondary', 'sm')) . '">' . tec_icon('barcode', 'tec-ico h-4 w-4') . 'Trazabilidad de equipos</a>';
if ($puede) {
    $acciones .= '<button type="button" data-tec-open="m-alm-ajuste" class="' . s(tec_btn('primary', 'sm')) . '">' . tec_icon('edit', 'tec-ico h-4 w-4') . 'Ajuste de inventario</button>';
}

tec_shell_open($VIEW, 'Almacén y material', 'Almacén principal y furgonetas de cada técnico: stock, equipos, traspasos, herramientas y EPI.', $acciones, $module_action_result ?? null);
?>
<style>
[data-module-root="huerta_erp"] .tec-alm-mx th.tec-alm-sticky,[data-module-root="huerta_erp"] .tec-alm-mx td.tec-alm-sticky{position:sticky;left:0;background:var(--color-surface,#fff);z-index:1;min-width:220px}
[data-module-root="huerta_erp"] .tec-alm-mx th.tec-alm-col{white-space:normal;min-width:92px;max-width:120px;line-height:1.25;text-transform:none;letter-spacing:0}
[data-module-root="huerta_erp"] .tec-alm-mx td.num.tec-alm-zero{opacity:.35}
[data-module-root="huerta_erp"] .tec-alm-mx td.tec-alm-low{background:rgba(220,38,38,.08);color:#b91c1c;font-weight:700}
[data-module-root="huerta_erp"] .tec-alm-mx tr.tec-alm-cat td{background:rgba(100,116,139,.08);font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:.04em}
[data-module-root="huerta_erp"] .tec-alm-av{display:block;font-size:10px;color:#b91c1c;font-weight:600}
[data-module-root="huerta_erp"] .tec-alm-cellbtn{all:unset;cursor:pointer;border-bottom:1px dotted currentColor}
[data-module-root="huerta_erp"] .tec-alm-tabs{display:flex;flex-wrap:wrap;gap:4px}
[data-module-root="huerta_erp"] .tec-alm-pick{max-height:260px;overflow:auto;border:1px solid rgba(100,116,139,.18);border-radius:10px}
[data-module-root="huerta_erp"] .tec-alm-pick label{display:flex;gap:8px;align-items:center;padding:6px 10px;border-bottom:1px solid rgba(100,116,139,.1);font-size:13px;cursor:pointer}
[data-module-root="huerta_erp"] .tec-alm-pick label:hover{background:rgba(100,116,139,.06)}
[data-module-root="huerta_erp"] .tec-alm-serie{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px}
[data-module-root="huerta_erp"] .tec-alm-row{display:grid;grid-template-columns:1fr 120px auto;gap:8px;align-items:center;margin-bottom:8px}
[data-module-root="huerta_erp"] .tec-alm-trasp{border:1px solid rgba(100,116,139,.18);border-left:4px solid #f59e0b;border-radius:12px;padding:12px 14px}
[data-module-root="huerta_erp"] .tec-alm-flow{display:flex;align-items:center;gap:8px;font-weight:700;font-size:14px;flex-wrap:wrap}
[data-module-root="huerta_erp"] .tec-alm-grid2{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(340px,1fr))}
@media (max-width:640px){[data-module-root="huerta_erp"] .tec-alm-row{grid-template-columns:1fr 90px auto}}
</style>

<div class="tec-kpis">
    <div class="tec-kpi"><div class="tec-kpi__label">Bajo stock mínimo</div><div class="tec-kpi__value" style="<?= $bajoMinimo ? 'color:#b91c1c' : '' ?>"><?= count($bajoMinimo) ?></div><div class="tec-kpi__sub">artículos en el principal</div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Traspasos pendientes</div><div class="tec-kpi__value" style="<?= $pendientes ? 'color:#b45309' : '' ?>"><?= count($pendientes) ?></div><div class="tec-kpi__sub">entre técnicos</div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">Equipos en furgonetas</div><div class="tec-kpi__value"><?= (int) $kp['en_furgoneta'] ?></div><div class="tec-kpi__sub"><?= (int) $kp['en_almacen'] ?> en almacén · <?= (int) $kp['averiado'] ?> averiados</div></div>
    <div class="tec-kpi"><div class="tec-kpi__label">EPI caducados</div><div class="tec-kpi__value" style="<?= $alertasEpi['caducados'] ? 'color:#b91c1c' : '' ?>"><?= count($alertasEpi['caducados']) ?></div><div class="tec-kpi__sub"><?= count($alertasEpi['proximos']) ?> caducan en 30 días</div></div>
</div>

<nav class="tec-alm-tabs ui-selectable-track rounded-md p-1" aria-label="Apartados del almacén">
<?php foreach ($tabs as $k => $l):
    $on = $k === $tab;
    $badge = $k === 'traspasos' && $pendientes ? ' (' . count($pendientes) . ')' : ($k === 'epi' && $alertasEpi['caducados'] ? ' (' . count($alertasEpi['caducados']) . ')' : ''); ?>
    <a <?= tec_nav_attrs(tec_url($VIEW, ['tab' => $k])) ?> <?= function_exists('ui_selected_attribute') ? ui_selected_attribute($on, 'current') : ($on ? 'aria-current="page"' : '') ?> class="<?= s(function_exists('ui_selectable_classes') ? ui_selectable_classes('segment') : 'tec-seg') ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold"><?= s($l . $badge) ?></a>
<?php endforeach; ?>
</nav>

<?php
/* ═════════════════════════════ STOCK ═════════════════════════════ */
if ($tab === 'stock'):
    $catSel = (string) ($_GET['cat'] ?? '');
    $colAlm = array_filter($mx['almacenes'], static fn($a) => (int) $a['activo'] === 1);
    ?>
    <?php if ($bajoMinimo): ?>
    <div class="tec-card" role="status" style="border-color:rgba(220,38,38,.35)">
        <div class="tec-card__title" style="color:#b91c1c"><?= tec_icon('alert') ?>Por debajo del stock mínimo en el almacén principal</div>
        <div class="flex flex-wrap gap-2">
        <?php foreach ($bajoMinimo as $aid => $c): $a = $mx['articulos'][$aid]; ?>
            <?= tec_badge($a['nombre'] . ': ' . tec_fmt_num($c) . ' / ' . tec_fmt_num((float) $a['stock_minimo']) . ' ' . $a['unidad'], 'danger') ?>
        <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <div class="tec-card">
        <div class="tec-toolbar" style="justify-content:space-between;margin-bottom:10px">
            <div class="tec-card__title" style="margin:0"><?= tec_icon('box') ?>Existencias por almacén</div>
            <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" action="router.php" method="get" class="tec-toolbar">
                <input type="hidden" name="view" value="<?= s($VIEW) ?>"><input type="hidden" name="tab" value="stock">
                <select name="cat" class="<?= s(tec_field('select', 'sm', 'auto')) ?>" onchange="this.form.requestSubmit()" aria-label="Categoría">
                    <?= $opt($cats, $catSel, 'Todas las categorías') ?>
                </select>
            </form>
        </div>
        <p class="tec-muted" style="margin:0 0 8px">Equipos serializados: unidades utilizables (en almacén o furgoneta); en rojo pequeño, los averiados. <?= $puede ? 'Pulsa una cantidad de material para ajustarla tras un recuento.' : '' ?></p>
        <div class="tec-table-wrap">
            <table class="tec-table tec-alm-mx">
                <thead><tr>
                    <th class="tec-alm-sticky">Artículo</th>
                    <?php foreach ($colAlm as $al): ?>
                        <th class="num tec-alm-col" title="<?= s($al['nombre']) ?>"><?= s((string) $al['tipo'] === 'principal' ? 'Principal' : ($al['tecnico_nombre'] !== '' ? $al['tecnico_nombre'] : $al['nombre'])) ?><?php if ((string) $al['tipo'] === 'furgoneta' && !empty($al['matricula'])): ?><br><span class="tec-muted" style="font-size:10px"><?= s($al['matricula']) ?></span><?php endif; ?></th>
                    <?php endforeach; ?>
                    <th class="num">Total</th><th class="num">En traspaso</th><th class="num">Mínimo</th>
                </tr></thead>
                <tbody>
                <?php $catPrev = null; $filas = 0;
                foreach ($mx['articulos'] as $aid => $a):
                    if ($catSel !== '' && (string) $a['categoria'] !== $catSel) { continue; }
                    $filas++;
                    if ($catPrev !== $a['categoria']): $catPrev = $a['categoria']; ?>
                        <tr class="tec-alm-cat"><td class="tec-alm-sticky"><?= s($cats[(string) $a['categoria']] ?? $a['categoria']) ?></td><td colspan="<?= count($colAlm) + 3 ?>"></td></tr>
                    <?php endif;
                    $esSerie = (int) $a['serializado'] === 1 && (string) $a['categoria'] === 'equipo'; ?>
                    <tr>
                        <td class="tec-alm-sticky"><strong><?= s($a['nombre']) ?></strong><div class="tec-muted"><?= s($a['codigo']) ?> · <?= s($a['unidad']) ?><?= $esSerie ? ' · serializado' : '' ?></div></td>
                        <?php foreach ($colAlm as $alId => $al):
                            $c = (float) ($mx['cant'][$aid][$alId] ?? 0);
                            $av = (int) ($mx['averiados'][$aid][$alId] ?? 0);
                            $low = (string) $al['tipo'] === 'principal' && isset($bajoMinimo[$aid]);
                            $cls = 'num' . ($low ? ' tec-alm-low' : ($c == 0.0 && !$av ? ' tec-alm-zero' : '')); ?>
                            <td class="<?= $cls ?>">
                                <?php if ($puede && !$esSerie): ?>
                                    <button type="button" class="tec-alm-cellbtn" data-alm-ajuste data-almacen="<?= (int) $alId ?>" data-articulo="<?= (int) $aid ?>" data-cantidad="<?= s((string) $c) ?>" title="Ajustar recuento"><?= s(tec_fmt_num($c)) ?></button>
                                <?php elseif ($esSerie && $c > 0): ?>
                                    <a <?= tec_nav_attrs(tec_url('tec_equipos', ['articulo_id' => $aid, 'almacen_id' => $alId])) ?>><?= s(tec_fmt_num($c)) ?></a>
                                <?php else: ?>
                                    <?= s(tec_fmt_num($c)) ?>
                                <?php endif; ?>
                                <?php if ($av): ?><span class="tec-alm-av"><?= $av ?> aver.</span><?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                        <td class="num"><strong><?= s(tec_fmt_num((float) ($mx['total'][$aid] ?? 0))) ?></strong></td>
                        <td class="num"><?= !empty($mx['transito'][$aid]) ? tec_badge(tec_fmt_num((float) $mx['transito'][$aid]), 'warning') : '<span class="tec-muted">—</span>' ?></td>
                        <td class="num"><?= (float) $a['stock_minimo'] > 0 ? s(tec_fmt_num((float) $a['stock_minimo'])) : '<span class="tec-muted">—</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($filas === 0): ?><tr><td colspan="<?= count($colAlm) + 4 ?>" class="tec-empty">No hay artículos en el catálogo.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php
/* ═════════════════════════════ ARTÍCULOS ═════════════════════════════ */
elseif ($tab === 'articulos'): ?>
    <div class="tec-card">
        <div class="tec-toolbar" style="justify-content:space-between;margin-bottom:10px">
            <div class="tec-card__title" style="margin:0"><?= tec_icon('box') ?>Catálogo de artículos</div>
            <?php if ($puede): ?><button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-alm-articulo='{}'><?= tec_icon('plus') ?>Nuevo artículo</button><?php endif; ?>
        </div>
        <div class="tec-table-wrap">
            <table class="tec-table">
                <thead><tr><th>Código</th><th>Nombre</th><th>Categoría</th><th>Control</th><th class="num">Stock mín.</th><th class="num">Coste</th><th>Propiedad</th><th class="num">Caducidad</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($articulos as $a): ?>
                    <tr>
                        <td class="tec-alm-serie"><?= s($a['codigo']) ?></td>
                        <td><strong><?= s($a['nombre']) ?></strong></td>
                        <td><?= s($cats[(string) $a['categoria']] ?? $a['categoria']) ?></td>
                        <td><?= (int) $a['serializado'] ? tec_badge('Por nº de serie', 'info') : tec_badge('Por cantidad (' . $a['unidad'] . ')', 'neutral') ?></td>
                        <td class="num"><?= s(tec_fmt_num((float) $a['stock_minimo'])) ?></td>
                        <td class="num"><?= (int) $a['coste_cents'] > 0 ? s(tec_money((int) $a['coste_cents'])) : '<span class="tec-muted">—</span>' ?></td>
                        <td><?= (string) $a['propiedad'] === 'operadora' ? tec_badge('Operadora', 'special') : tec_badge('Empresa', 'neutral') ?></td>
                        <td class="num"><?= (int) $a['caducidad_meses'] > 0 ? (int) $a['caducidad_meses'] . ' meses' : '<span class="tec-muted">—</span>' ?></td>
                        <td><?= (int) $a['activo'] ? tec_badge('Activo', 'success') : tec_badge('Inactivo', 'neutral') ?></td>
                        <td><?php if ($puede): ?><button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-alm-articulo="<?= s(tec_json(['id' => (int) $a['id'], 'codigo' => $a['codigo'], 'nombre' => $a['nombre'], 'categoria' => $a['categoria'], 'serializado' => (int) $a['serializado'], 'unidad' => $a['unidad'], 'stock_minimo' => tec_fmt_num((float) $a['stock_minimo'], 3), 'coste' => number_format((int) $a['coste_cents'] / 100, 2, ',', ''), 'propiedad' => $a['propiedad'], 'operadora_id' => $a['operadora_id'], 'caducidad_meses' => $a['caducidad_meses'], 'activo' => (int) $a['activo'], 'notas' => $a['notas']])) ?>"><?= tec_icon('edit') ?>Editar</button><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$articulos): ?><tr><td colspan="10" class="tec-empty">Aún no hay artículos. Crea el primero (ONT, router, cable, EPI…).</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php
/* ═════════════════════════════ ENTRADAS ═════════════════════════════ */
elseif ($tab === 'entradas'):
    $ult = tec_movimientos_buscar($pdo, ['tipo' => 'entrada'], 25); ?>
    <div class="tec-alm-grid2">
        <form class="tec-card" data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VIEW, 'stock_entrada')) ?>">
            <div class="tec-card__title"><?= tec_icon('box') ?>Material fungible (por cantidad)</div>
            <div class="tec-form-grid">
                <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="ent-art">Artículo</label>
                    <select id="ent-art" name="articulo_id" required class="<?= s(tec_field('select')) ?>"><?= $opt($artOpts($artActivos, 0), '', 'Elige material, herramienta o EPI…') ?></select></div>
                <div><label class="<?= s(tec_label()) ?>" for="ent-cant">Cantidad</label><input id="ent-cant" name="cantidad" inputmode="decimal" required class="<?= s(tec_field()) ?>" placeholder="0"></div>
                <div><label class="<?= s(tec_label()) ?>" for="ent-alm">Almacén</label><select id="ent-alm" name="almacen_id" class="<?= s(tec_field('select')) ?>"><?= $opt($almOpts, $principalId) ?></select></div>
                <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="ent-not">Notas (albarán, proveedor…)</label><input id="ent-not" name="notas" maxlength="200" class="<?= s(tec_field()) ?>"></div>
            </div>
            <div class="tec-toolbar" style="justify-content:flex-end;margin-top:12px"><button type="submit" class="<?= s(tec_btn('primary')) ?>" <?= $puede ? '' : 'disabled' ?>><?= tec_icon('plus') ?>Dar entrada</button></div>
        </form>
        <form class="tec-card" data-tec-ajax hx-boost="false" method="post" enctype="multipart/form-data" action="<?= s(tec_action_url($VIEW, 'stock_entrada')) ?>">
            <div class="tec-card__title"><?= tec_icon('barcode') ?>Equipos serializados (ONT, router, deco…)</div>
            <div class="tec-form-grid">
                <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="ens-art">Artículo</label>
                    <select id="ens-art" name="articulo_id" class="<?= s(tec_field('select')) ?>"><?= $opt($artOpts($artActivos, 1), '', 'Elige el modelo de equipo…') ?></select></div>
                <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="ens-series">Números de serie (uno por línea; opcional «SERIE;MAC»)</label>
                    <textarea id="ens-series" name="series" rows="6" class="<?= s(tec_field('textarea', 'md', 'block', 'mono')) ?>" placeholder="HWTC1A2B3C4D&#10;HWTC1A2B3C4E;00:1A:2B:3C:4D:5E" data-alm-contar></textarea>
                    <p class="<?= s(tec_help()) ?>" data-alm-contador>Pega desde el Excel del albarán o escanea con el lector: cada lectura, una línea.</p></div>
                <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="ens-file">…o importa un fichero CSV / XLSX</label>
                    <input id="ens-file" type="file" name="fichero" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="<?= s(tec_field('file')) ?>">
                    <p class="<?= s(tec_help()) ?>">Columnas: «Nº serie» (obligatoria), «MAC» y «Código artículo» (opcionales: si viene el código, manda sobre el artículo elegido).</p></div>
                <div><label class="<?= s(tec_label()) ?>" for="ens-alm">Almacén</label><select id="ens-alm" name="almacen_id" class="<?= s(tec_field('select')) ?>"><?= $opt($almOpts, $principalId) ?></select></div>
                <div><label class="<?= s(tec_label()) ?>" for="ens-not">Notas</label><input id="ens-not" name="notas" maxlength="200" class="<?= s(tec_field()) ?>"></div>
            </div>
            <div class="tec-toolbar" style="justify-content:flex-end;margin-top:12px"><button type="submit" class="<?= s(tec_btn('primary')) ?>" <?= $puede ? '' : 'disabled' ?>><?= tec_icon('upload') ?>Dar de alta equipos</button></div>
        </form>
    </div>
    <div class="tec-card">
        <div class="tec-card__title"><?= tec_icon('clock') ?>Últimas entradas</div>
        <?php tec_alm_render_movs($ult, $tecnicos, $almacenes, $tipos); ?>
    </div>

<?php
/* ═════════════════════════════ CARGA / DEVOLUCIÓN ═════════════════════════════ */
elseif ($tab === 'carga'):
    // Datos para el selector de equipos y de material (JS).
    $eqDisp = [];
    foreach ($pdo->query("SELECT e.id, e.numero_serie, e.mac, e.estado, e.almacen_id, e.tecnico_id, a.nombre AS art FROM tec_equipos e JOIN tec_articulos a ON a.id = e.articulo_id WHERE e.estado IN ('en_almacen','en_furgoneta','averiado') AND e.almacen_id IS NOT NULL ORDER BY a.nombre, e.numero_serie")->fetchAll(PDO::FETCH_ASSOC) as $e) {
        $eqDisp[] = ['id' => (int) $e['id'], 's' => (string) $e['numero_serie'], 'm' => (string) ($e['mac'] ?? ''), 'e' => (string) $e['estado'], 'a' => (int) $e['almacen_id'], 'n' => (string) $e['art']];
    }
    $stockMap = [];
    foreach ($pdo->query('SELECT almacen_id, articulo_id, cantidad FROM tec_stock WHERE cantidad > 0')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $stockMap[(int) $r['almacen_id']][(int) $r['articulo_id']] = (float) $r['cantidad'];
    }
    $furgos = [];
    foreach ($almActivos as $id => $a) {
        if ((string) $a['tipo'] === 'furgoneta' && (int) $a['tecnico_id'] > 0) {
            $furgos[(int) $a['tecnico_id']] = $id;
        }
    }
    $fungArts = [];
    foreach ($artActivos as $id => $a) {
        if (!((int) $a['serializado'] === 1 && (string) $a['categoria'] === 'equipo')) {
            $fungArts[$id] = ['n' => $a['codigo'] . ' · ' . $a['nombre'], 'u' => (string) $a['unidad']];
        }
    }
    $dirSel = (string) ($_GET['dir'] ?? 'cargar') === 'devolver' ? 'devolver' : 'cargar';
    $tecSel = (int) ($_GET['tecnico_id'] ?? 0);
    ?>
    <div hidden id="tec-alm-carga-data" data-json="<?= s(tec_json(['equipos' => $eqDisp, 'stock' => $stockMap, 'furgos' => $furgos, 'principal' => $principalId, 'arts' => $fungArts])) ?>"></div>
    <form class="tec-card" id="tec-alm-carga" data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VIEW, 'stock_traspaso')) ?>">
        <div class="tec-card__title"><?= tec_icon('truck') ?>Cargar la furgoneta de un técnico o devolver material al almacén</div>
        <div class="tec-form-grid">
            <div><span class="<?= s(tec_label()) ?>">Operación</span>
                <div class="ui-selectable-track inline-flex gap-1 rounded-md p-1" role="radiogroup">
                    <?php foreach (['cargar' => 'Cargar furgoneta', 'devolver' => 'Devolver al almacén'] as $k => $l): ?>
                        <label class="<?= s(function_exists('ui_selectable_classes') ? ui_selectable_classes('segment') : 'tec-seg') ?> inline-flex h-8 items-center gap-1.5 rounded-md px-3 text-xs font-semibold" <?= function_exists('ui_selected_attribute') ? ui_selected_attribute($k === $dirSel, 'data') : '' ?>>
                            <input type="radio" name="direccion" value="<?= s($k) ?>" class="<?= s(tec_field('choice')) ?>" <?= $k === $dirSel ? 'checked' : '' ?>><?= s($l) ?></label>
                    <?php endforeach; ?>
                </div></div>
            <div><label class="<?= s(tec_label()) ?>" for="car-tec">Técnico (su furgoneta)</label>
                <select id="car-tec" name="tecnico_id" required class="<?= s(tec_field('select')) ?>"><?= $opt(array_intersect_key($tecOpts, $furgos), $tecSel ?: '', 'Elige técnico…') ?></select></div>
            <div><label class="<?= s(tec_label()) ?>" for="car-base">Almacén base</label>
                <select id="car-base" name="almacen_id_base" class="<?= s(tec_field('select')) ?>"><?= $opt($almBaseOpts, $principalId) ?></select></div>
        </div>
        <div class="tec-alm-grid2" style="margin-top:14px">
            <div>
                <div class="tec-card__title"><?= tec_icon('barcode') ?>Equipos por nº de serie</div>
                <input type="search" data-alm-buscar placeholder="Buscar nº de serie, MAC o modelo…" class="<?= s(tec_field('search')) ?>" aria-label="Buscar equipo">
                <p class="<?= s(tec_help()) ?>" data-alm-origen-txt>Elige un técnico para ver los equipos disponibles.</p>
                <div class="tec-alm-pick" data-alm-pick></div>
                <label class="<?= s(tec_label()) ?>" for="car-series" style="margin-top:10px">…o escanea / pega números de serie (uno por línea)</label>
                <textarea id="car-series" name="series" rows="3" class="<?= s(tec_field('textarea', 'md', 'block', 'mono')) ?>" data-alm-contar></textarea>
                <label class="inline-flex items-center gap-2 text-sm" style="margin-top:8px" data-alm-solo-devolver hidden><input type="checkbox" name="averiados" value="1" class="<?= s(tec_field('choice')) ?>"> Se devuelven averiados</label>
            </div>
            <div>
                <div class="tec-card__title"><?= tec_icon('box') ?>Material por cantidad</div>
                <div data-alm-fung-rows></div>
                <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-alm-fung-add><?= tec_icon('plus') ?>Añadir material</button>
                <label class="<?= s(tec_label()) ?>" for="car-not" style="margin-top:14px">Notas</label>
                <input id="car-not" name="notas" maxlength="200" class="<?= s(tec_field()) ?>">
            </div>
        </div>
        <div class="tec-toolbar" style="justify-content:flex-end;margin-top:14px">
            <span class="tec-muted" data-alm-resumen></span>
            <button type="submit" class="<?= s(tec_btn('primary')) ?>" <?= $puede ? '' : 'disabled' ?>><?= tec_icon('check') ?>Registrar movimiento</button>
        </div>
    </form>
    <template id="tec-alm-fung-tpl">
        <div class="tec-alm-row">
            <select name="fungible_articulo[]" class="<?= s(tec_field('select', 'sm')) ?>" aria-label="Material"><option value="">Material…</option><?php foreach ($fungArts as $id => $fa): ?><option value="<?= (int) $id ?>"><?= s($fa['n']) ?></option><?php endforeach; ?></select>
            <input name="fungible_cantidad[]" inputmode="decimal" placeholder="Cant." class="<?= s(tec_field('text', 'sm')) ?>" aria-label="Cantidad">
            <button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-alm-fung-del aria-label="Quitar"><?= tec_icon('x') ?></button>
            <span class="tec-muted" data-alm-disp style="grid-column:1/-1;margin-top:-4px"></span>
        </div>
    </template>
    <div class="tec-card">
        <div class="tec-card__title"><?= tec_icon('clock') ?>Últimas cargas y devoluciones</div>
        <?php
        $u1 = tec_movimientos_buscar($pdo, ['tipo' => 'carga_furgoneta'], 15);
        $u2 = tec_movimientos_buscar($pdo, ['tipo' => 'devolucion_almacen'], 15);
        $ult = array_merge($u1, $u2);
        usort($ult, static fn($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']) ?: ((int) $b['id'] <=> (int) $a['id']));
        tec_alm_render_movs(array_slice($ult, 0, 20), $tecnicos, $almacenes, $tipos); ?>
    </div>

<?php
/* ═════════════════════════════ TRASPASOS ═════════════════════════════ */
elseif ($tab === 'traspasos'):
    $resueltos = array_merge(tec_traspasos($pdo, 'confirmado', null, 40), tec_traspasos($pdo, 'rechazado', null, 20));
    usort($resueltos, static fn($a, $b) => strcmp((string) $b['created_at'], (string) $a['created_at']));
    $requiere = tec_ajuste($pdo, 'traspaso_requiere_aceptacion', '1') === '1'; ?>
    <div class="tec-card">
        <div class="tec-card__title"><?= tec_icon('swap') ?>Traspasos pendientes de aceptar</div>
        <p class="tec-muted" style="margin:0 0 10px">Los técnicos se pasan equipos y material en campo desde «Mi jornada». <?= $requiere ? 'El que recibe debe aceptarlo; mientras tanto el equipo figura «en traspaso». La oficina puede resolverlo aquí.' : 'Ajuste actual: los traspasos se confirman sin aceptación.' ?></p>
        <?php if (!$pendientes): ?>
            <div class="tec-empty">No hay traspasos pendientes.</div>
        <?php endif; ?>
        <div class="tec-grid">
        <?php foreach ($pendientes as $g): ?>
            <div class="tec-alm-trasp">
                <div class="tec-toolbar" style="justify-content:space-between">
                    <div class="tec-alm-flow"><?= tec_icon('user') ?><?= s($tn($g['tecnico_origen_id'])) ?> <?= tec_icon('swap') ?> <?= s($tn($g['tecnico_destino_id'])) ?></div>
                    <div class="tec-muted"><?= s(tec_fecha_humana($g['created_at'])) ?></div>
                </div>
                <ul style="margin:8px 0;padding-left:18px;font-size:13px">
                <?php foreach ($g['lineas'] as $l): ?>
                    <li><?= s($l['articulo_nombre']) ?><?= $l['numero_serie'] ? ' · <span class="tec-alm-serie">' . s($l['numero_serie']) . '</span>' : ' · ' . s(tec_fmt_num((float) $l['cantidad'])) . ' ' . s($l['unidad']) ?></li>
                <?php endforeach; ?>
                </ul>
                <?php if ($g['notas'] !== ''): ?><p class="tec-muted" style="margin:0 0 8px">«<?= s($g['notas']) ?>»</p><?php endif; ?>
                <?php if ($puede): ?>
                <div class="tec-toolbar">
                    <button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-alm-resolver="1" data-grupo="<?= s($g['grupo']) ?>"><?= tec_icon('check') ?>Aceptar (pasa a <?= s($tn($g['tecnico_destino_id'])) ?>)</button>
                    <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-alm-resolver="0" data-grupo="<?= s($g['grupo']) ?>"><?= tec_icon('x') ?>Rechazar (vuelve a <?= s($tn($g['tecnico_origen_id'])) ?>)</button>
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
    </div>
    <div class="tec-card">
        <div class="tec-card__title"><?= tec_icon('clock') ?>Traspasos resueltos recientes</div>
        <div class="tec-table-wrap">
            <table class="tec-table">
                <thead><tr><th>Fecha</th><th>De</th><th>A</th><th>Contenido</th><th>Estado</th><th>Resuelto</th><th>Notas</th></tr></thead>
                <tbody>
                <?php foreach ($resueltos as $g): ?>
                    <tr>
                        <td><?= s(tec_fecha_humana($g['created_at'])) ?></td>
                        <td><?= s($tn($g['tecnico_origen_id'])) ?></td>
                        <td><?= s($tn($g['tecnico_destino_id'])) ?></td>
                        <td><?php foreach ($g['lineas'] as $l): ?><div><?= s($l['articulo_nombre']) ?><?= $l['numero_serie'] ? ' · <span class="tec-alm-serie">' . s($l['numero_serie']) . '</span>' : ' · ' . s(tec_fmt_num((float) $l['cantidad'])) . ' ' . s($l['unidad']) ?></div><?php endforeach; ?></td>
                        <td><?= $g['estado'] === 'confirmado' ? tec_badge('Aceptado', 'success') : tec_badge('Rechazado', 'danger') ?></td>
                        <td><?= s(tec_fecha_humana($g['confirmado_at'])) ?></td>
                        <td class="tec-muted"><?= s($g['notas']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$resueltos): ?><tr><td colspan="7" class="tec-empty">Sin traspasos resueltos todavía.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php
/* ═════════════════════════════ HERRAMIENTAS Y EPI ═════════════════════════════ */
elseif ($tab === 'epi'):
    $fTec = (int) ($_GET['tecnico_id'] ?? 0);
    $fEst = (string) ($_GET['estado'] ?? 'entregado');
    $asigEst = tec_asignacion_estados();
    $sql = 'SELECT s.*, a.codigo, a.nombre, a.categoria FROM tec_asignaciones s JOIN tec_articulos a ON a.id = s.articulo_id WHERE 1=1';
    $p = [];
    if ($fTec > 0) { $sql .= ' AND s.tecnico_id = :t'; $p[':t'] = $fTec; }
    if ($fEst !== '' && isset($asigEst[$fEst])) { $sql .= ' AND s.estado = :e'; $p[':e'] = $fEst; }
    $st = $pdo->prepare($sql . ' ORDER BY s.fecha_caducidad IS NULL, s.fecha_caducidad, s.id DESC LIMIT 500');
    $st->execute($p);
    $asigs = $st->fetchAll(PDO::FETCH_ASSOC);
    $hoy = tec_today();
    $lim = (new DateTimeImmutable($hoy, tec_tz()))->modify('+30 days')->format('Y-m-d');
    $herrEpi = array_filter($artActivos, static fn($a) => in_array((string) $a['categoria'], ['herramienta', 'epi'], true));
    $artCad = [];
    foreach ($herrEpi as $id => $a) { $artCad[$id] = ['meses' => (int) ($a['caducidad_meses'] ?? 0), 'serie' => (int) $a['serializado'], 'stock' => (float) ($mx['cant'][$id][$principalId] ?? 0), 'u' => $a['unidad']]; }
    ?>
    <?php if ($alertasEpi['caducados'] || $alertasEpi['proximos']): ?>
    <div class="tec-alm-grid2">
        <div class="tec-card" style="border-color:rgba(220,38,38,.35)">
            <div class="tec-card__title" style="color:#b91c1c"><?= tec_icon('alert') ?>Caducados (<?= count($alertasEpi['caducados']) ?>)</div>
            <?php foreach (array_slice($alertasEpi['caducados'], 0, 12) as $r): ?>
                <div class="tec-toolbar" style="justify-content:space-between;font-size:13px;padding:3px 0"><span><strong><?= s($r['tecnico_nombre']) ?></strong> · <?= s($r['articulo_nombre']) ?></span><?= tec_badge('Caducó ' . tec_fecha_humana($r['fecha_caducidad']), 'danger') ?></div>
            <?php endforeach; ?>
            <?php if (!$alertasEpi['caducados']): ?><div class="tec-muted">Ninguno.</div><?php endif; ?>
        </div>
        <div class="tec-card" style="border-color:rgba(217,119,6,.35)">
            <div class="tec-card__title" style="color:#b45309"><?= tec_icon('clock') ?>Caducan en 30 días (<?= count($alertasEpi['proximos']) ?>)</div>
            <?php foreach (array_slice($alertasEpi['proximos'], 0, 12) as $r): ?>
                <div class="tec-toolbar" style="justify-content:space-between;font-size:13px;padding:3px 0"><span><strong><?= s($r['tecnico_nombre']) ?></strong> · <?= s($r['articulo_nombre']) ?></span><?= tec_badge(tec_fecha_humana($r['fecha_caducidad']), 'warning') ?></div>
            <?php endforeach; ?>
            <?php if (!$alertasEpi['proximos']): ?><div class="tec-muted">Ninguno.</div><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <div class="tec-card">
        <div class="tec-toolbar" style="justify-content:space-between;margin-bottom:10px">
            <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" action="router.php" method="get" class="tec-toolbar">
                <input type="hidden" name="view" value="<?= s($VIEW) ?>"><input type="hidden" name="tab" value="epi">
                <div><label class="<?= s(tec_label('sm')) ?>" for="epi-ft">Técnico</label><select id="epi-ft" name="tecnico_id" class="<?= s(tec_field('select', 'sm', 'auto')) ?>" onchange="this.form.requestSubmit()"><?= $opt($tecOpts, $fTec ?: '', 'Todos') ?></select></div>
                <div><label class="<?= s(tec_label('sm')) ?>" for="epi-fe">Estado</label><select id="epi-fe" name="estado" class="<?= s(tec_field('select', 'sm', 'auto')) ?>" onchange="this.form.requestSubmit()"><?= $opt(array_map(static fn($x) => $x['label'], $asigEst), $fEst, 'Todos') ?></select></div>
            </form>
            <?php if ($puede): ?><button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-alm-asig='{}'><?= tec_icon('plus') ?>Nueva entrega</button><?php endif; ?>
        </div>
        <div class="tec-table-wrap">
            <table class="tec-table">
                <thead><tr><th>Técnico</th><th>Artículo</th><th class="num">Cant.</th><th>Talla</th><th>Nº serie</th><th>Entrega</th><th>Caducidad</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($asigs as $r):
                    $cad = (string) ($r['fecha_caducidad'] ?? '');
                    $cadTone = $r['estado'] !== 'entregado' || $cad === '' ? 'neutral' : ($cad < $hoy ? 'danger' : ($cad <= $lim ? 'warning' : 'success')); ?>
                    <tr>
                        <td><strong><?= s($tn($r['tecnico_id'])) ?></strong></td>
                        <td><?= s($r['nombre']) ?><div class="tec-muted"><?= s($cats[(string) $r['categoria']] ?? '') ?> · <?= s($r['codigo']) ?></div></td>
                        <td class="num"><?= s(tec_fmt_num((float) $r['cantidad'])) ?></td>
                        <td><?= s($r['talla'] ?? '') ?></td>
                        <td class="tec-alm-serie"><?= s($r['numero_serie'] ?? '') ?></td>
                        <td><?= s(tec_fecha_humana($r['fecha_entrega'])) ?></td>
                        <td><?= $cad !== '' ? tec_badge(tec_fecha_humana($cad), $cadTone) : '<span class="tec-muted">—</span>' ?></td>
                        <td><?= tec_badge($asigEst[(string) $r['estado']]['label'] ?? $r['estado'], $asigEst[(string) $r['estado']]['tone'] ?? 'neutral') ?></td>
                        <td style="white-space:nowrap">
                        <?php if ($puede): ?>
                            <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-alm-asig="<?= s(tec_json(['id' => (int) $r['id'], 'articulo_id' => (int) $r['articulo_id'], 'tecnico_id' => (int) $r['tecnico_id'], 'cantidad' => tec_fmt_num((float) $r['cantidad'], 3), 'talla' => $r['talla'], 'numero_serie' => $r['numero_serie'], 'fecha_entrega' => $r['fecha_entrega'], 'fecha_caducidad' => $r['fecha_caducidad'], 'notas' => $r['notas']])) ?>" aria-label="Editar"><?= tec_icon('edit') ?></button>
                            <?php if ($r['estado'] === 'entregado'): ?>
                                <button type="button" class="<?= s(tec_btn('secondary', 'sm')) ?>" data-alm-asig-estado="devuelto" data-id="<?= (int) $r['id'] ?>" data-reponer="1">Devuelto</button>
                                <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-alm-asig-estado="perdido" data-id="<?= (int) $r['id'] ?>" data-confirm="¿Marcar como perdido? No vuelve al almacén.">Perdido</button>
                            <?php else: ?>
                                <button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-alm-asig-estado="entregado" data-id="<?= (int) $r['id'] ?>">Reabrir</button>
                            <?php endif; ?>
                        <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$asigs): ?><tr><td colspan="9" class="tec-empty">No hay entregas con estos filtros.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div hidden id="tec-alm-epi-data" data-json="<?= s(tec_json($artCad)) ?>"></div>
    <div class="tec-modal" id="m-alm-asig" hidden role="dialog" aria-modal="true" aria-labelledby="m-alm-asig-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VIEW, 'asignacion_guardar')) ?>">
                <div class="tec-modal__head"><strong id="m-alm-asig-t">Entrega de herramienta / EPI</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body">
                    <input type="hidden" name="id" value="">
                    <div class="tec-form-grid">
                        <div><label class="<?= s(tec_label()) ?>" for="as-tec">Técnico</label><select id="as-tec" name="tecnico_id" required class="<?= s(tec_field('select')) ?>"><?= $opt($tecOpts, '', 'Elige técnico…') ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="as-art">Herramienta / EPI</label><select id="as-art" name="articulo_id" required class="<?= s(tec_field('select')) ?>"><?= $opt($artOpts($herrEpi), '', 'Elige…') ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="as-cant">Cantidad</label><input id="as-cant" name="cantidad" value="1" inputmode="decimal" class="<?= s(tec_field()) ?>"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="as-talla">Talla</label><input id="as-talla" name="talla" maxlength="20" class="<?= s(tec_field()) ?>" placeholder="M, L, 42…"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="as-ns">Nº de serie</label><input id="as-ns" name="numero_serie" maxlength="120" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="as-fe">Fecha de entrega</label><input id="as-fe" type="date" name="fecha_entrega" value="<?= s(tec_today()) ?>" class="<?= s(tec_field()) ?>"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="as-fc">Caducidad</label><input id="as-fc" type="date" name="fecha_caducidad" class="<?= s(tec_field()) ?>"><p class="<?= s(tec_help('sm')) ?>" data-alm-cad-help>Vacía = se calcula con la vida útil del artículo.</p></div>
                        <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="as-not">Notas</label><input id="as-not" name="notas" maxlength="255" class="<?= s(tec_field()) ?>"></div>
                        <label class="inline-flex items-center gap-2 text-sm" style="grid-column:1/-1" data-alm-solo-alta><input type="checkbox" name="descontar" value="1" class="<?= s(tec_field('choice')) ?>" checked> Descontar del almacén principal <span class="tec-muted" data-alm-stock-epi></span></label>
                    </div>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar</button></div>
            </form>
        </div>
    </div>

<?php
/* ═════════════════════════════ MOVIMIENTOS ═════════════════════════════ */
elseif ($tab === 'movimientos'):
    $f = array_intersect_key($_GET, array_flip(['desde', 'hasta', 'tipo', 'estado', 'articulo_id', 'almacen_id', 'tecnico_id', 'q']));
    if (!isset($f['desde'])) {
        $f['desde'] = (new DateTimeImmutable(tec_today(), tec_tz()))->modify('-30 days')->format('Y-m-d');
    }
    $movs = tec_movimientos_buscar($pdo, $f, 300); ?>
    <div class="tec-card">
        <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" action="router.php" method="get" class="tec-toolbar" style="margin-bottom:12px">
            <input type="hidden" name="view" value="<?= s($VIEW) ?>"><input type="hidden" name="tab" value="movimientos">
            <div><label class="<?= s(tec_label('sm')) ?>" for="mv-d">Desde</label><input id="mv-d" type="date" name="desde" value="<?= s(tec_date((string) ($f['desde'] ?? ''))) ?>" class="<?= s(tec_field('text', 'sm', 'auto')) ?>"></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="mv-h">Hasta</label><input id="mv-h" type="date" name="hasta" value="<?= s(tec_date((string) ($f['hasta'] ?? ''))) ?>" class="<?= s(tec_field('text', 'sm', 'auto')) ?>"></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="mv-t">Tipo</label><select id="mv-t" name="tipo" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><?= $opt($tipos, $f['tipo'] ?? '', 'Todos') ?></select></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="mv-e">Estado</label><select id="mv-e" name="estado" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><?= $opt(['confirmado' => 'Confirmado', 'pendiente' => 'Pendiente', 'rechazado' => 'Rechazado'], $f['estado'] ?? '', 'Todos') ?></select></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="mv-a">Artículo</label><select id="mv-a" name="articulo_id" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><?= $opt($artOpts($articulos), $f['articulo_id'] ?? '', 'Todos') ?></select></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="mv-al">Almacén</label><select id="mv-al" name="almacen_id" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><?= $opt($almOpts, $f['almacen_id'] ?? '', 'Todos') ?></select></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="mv-tc">Técnico</label><select id="mv-tc" name="tecnico_id" class="<?= s(tec_field('select', 'sm', 'auto')) ?>"><?= $opt($tecOpts, $f['tecnico_id'] ?? '', 'Todos') ?></select></div>
            <div><label class="<?= s(tec_label('sm')) ?>" for="mv-q">Buscar</label><input id="mv-q" type="search" name="q" value="<?= s((string) ($f['q'] ?? '')) ?>" placeholder="Nº serie, orden, notas…" class="<?= s(tec_field('search', 'sm', 'auto')) ?>"></div>
            <button type="submit" class="<?= s(tec_btn('secondary', 'sm')) ?>"><?= tec_icon('search') ?>Filtrar</button>
        </form>
        <p class="tec-muted" style="margin:0 0 8px"><?= count($movs) ?> movimientos<?= count($movs) >= 300 ? ' (se muestran los 300 más recientes; exporta a Excel para el resto)' : '' ?>.</p>
        <?php tec_alm_render_movs($movs, $tecnicos, $almacenes, $tipos); ?>
    </div>

<?php
/* ═════════════════════════════ ALMACENES ═════════════════════════════ */
elseif ($tab === 'almacenes'):
    $vehiculos = [];
    try {
        foreach ($pdo->query('SELECT id, matricula, nombre FROM tec_vehiculos ORDER BY matricula')->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $vehiculos[(int) $v['id']] = $v['matricula'] . ($v['nombre'] ? ' · ' . $v['nombre'] : '');
        }
    } catch (Throwable $e) {
    }
    $conteo = [];
    foreach ($pdo->query("SELECT almacen_id, COUNT(*) AS n FROM tec_equipos WHERE almacen_id IS NOT NULL AND estado IN ('en_almacen','en_furgoneta','averiado','transito') GROUP BY almacen_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $conteo[(int) $r['almacen_id']] = (int) $r['n'];
    }
    $tiposAlm = tec_almacen_tipos(); ?>
    <div class="tec-card">
        <div class="tec-toolbar" style="justify-content:space-between;margin-bottom:10px">
            <div class="tec-card__title" style="margin:0"><?= tec_icon('truck') ?>Almacén principal y subalmacenes (una furgoneta por vehículo)</div>
            <?php if ($puede): ?><button type="button" class="<?= s(tec_btn('primary', 'sm')) ?>" data-alm-almacen='{}'><?= tec_icon('plus') ?>Nuevo almacén</button><?php endif; ?>
        </div>
        <div class="tec-table-wrap">
            <table class="tec-table">
                <thead><tr><th>Nombre</th><th>Tipo</th><th>Responsable</th><th>Vehículo</th><th class="num">Equipos</th><th>Dirección</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($almacenes as $a): ?>
                    <tr>
                        <td><strong><?= s($a['nombre']) ?></strong></td>
                        <td><?= tec_badge($tiposAlm[(string) $a['tipo']] ?? $a['tipo'], (string) $a['tipo'] === 'principal' ? 'info' : 'neutral') ?></td>
                        <td><?= s($a['tecnico_nombre'] !== '' ? $a['tecnico_nombre'] : '—') ?></td>
                        <td><?= s($a['matricula'] ?? '—') ?></td>
                        <td class="num"><?php if (!empty($conteo[(int) $a['id']])): ?><a <?= tec_nav_attrs(tec_url('tec_equipos', ['almacen_id' => $a['id']])) ?>><?= (int) $conteo[(int) $a['id']] ?></a><?php else: ?>0<?php endif; ?></td>
                        <td class="tec-muted"><?= s($a['direccion'] ?? '') ?></td>
                        <td><?= (int) $a['activo'] ? tec_badge('Activo', 'success') : tec_badge('Inactivo', 'neutral') ?></td>
                        <td><?php if ($puede): ?><button type="button" class="<?= s(tec_btn('ghost', 'sm')) ?>" data-alm-almacen="<?= s(tec_json(['id' => (int) $a['id'], 'nombre' => $a['nombre'], 'tipo' => $a['tipo'], 'tecnico_id' => $a['tecnico_id'], 'vehiculo_id' => $a['vehiculo_id'], 'direccion' => $a['direccion'], 'activo' => (int) $a['activo'], 'notas' => $a['notas']])) ?>"><?= tec_icon('edit') ?>Editar</button><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="tec-modal" id="m-alm-almacen" hidden role="dialog" aria-modal="true" aria-labelledby="m-alm-almacen-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VIEW, 'almacen_guardar')) ?>">
                <div class="tec-modal__head"><strong id="m-alm-almacen-t">Almacén</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body">
                    <input type="hidden" name="id" value="">
                    <div class="tec-form-grid">
                        <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="al-n">Nombre</label><input id="al-n" name="nombre" required maxlength="120" class="<?= s(tec_field()) ?>" placeholder="Furgoneta 16 · Nombre"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="al-t">Tipo</label><select id="al-t" name="tipo" class="<?= s(tec_field('select')) ?>"><?= $opt($tiposAlm, 'furgoneta') ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="al-tec">Técnico responsable</label><select id="al-tec" name="tecnico_id" class="<?= s(tec_field('select')) ?>"><?= $opt($tecOpts, '', 'Sin técnico') ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="al-v">Vehículo</label><select id="al-v" name="vehiculo_id" class="<?= s(tec_field('select')) ?>"><?= $opt($vehiculos, '', 'Sin vehículo') ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="al-a">Estado</label><select id="al-a" name="activo" class="<?= s(tec_field('select')) ?>"><?= $opt(['1' => 'Activo', '0' => 'Inactivo'], '1') ?></select></div>
                        <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="al-d">Dirección</label><input id="al-d" name="direccion" maxlength="255" class="<?= s(tec_field()) ?>"></div>
                        <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="al-no">Notas</label><textarea id="al-no" name="notas" rows="2" class="<?= s(tec_field('textarea')) ?>"></textarea></div>
                    </div>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar</button></div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($tab === 'articulos'):
    $ops = [];
    foreach (tec_operadoras($pdo, false) as $id => $o) { $ops[$id] = $o['nombre']; } ?>
    <div class="tec-modal" id="m-alm-articulo" hidden role="dialog" aria-modal="true" aria-labelledby="m-alm-articulo-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VIEW, 'articulo_guardar')) ?>">
                <div class="tec-modal__head"><strong id="m-alm-articulo-t">Artículo</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body">
                    <input type="hidden" name="id" value="">
                    <div class="tec-form-grid">
                        <div><label class="<?= s(tec_label()) ?>" for="ar-c">Código</label><input id="ar-c" name="codigo" required maxlength="60" class="<?= s(tec_field('text', 'md', 'block', 'mono')) ?>" placeholder="ONT-HW"></div>
                        <div style="grid-column:span 2"><label class="<?= s(tec_label()) ?>" for="ar-n">Nombre</label><input id="ar-n" name="nombre" required maxlength="160" class="<?= s(tec_field()) ?>"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="ar-cat">Categoría</label><select id="ar-cat" name="categoria" class="<?= s(tec_field('select')) ?>"><?= $opt($cats, 'material') ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="ar-u">Unidad</label><input id="ar-u" name="unidad" value="ud" maxlength="20" class="<?= s(tec_field()) ?>" placeholder="ud, m, caja, par…"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="ar-min">Stock mínimo (principal)</label><input id="ar-min" name="stock_minimo" inputmode="decimal" class="<?= s(tec_field()) ?>"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="ar-cos">Coste unitario (€)</label><input id="ar-cos" name="coste" inputmode="decimal" class="<?= s(tec_field()) ?>" placeholder="0,00"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="ar-p">Propiedad</label><select id="ar-p" name="propiedad" class="<?= s(tec_field('select')) ?>"><?= $opt(['empresa' => 'Empresa', 'operadora' => 'Operadora (se devuelve)'], 'empresa') ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="ar-op">Operadora</label><select id="ar-op" name="operadora_id" class="<?= s(tec_field('select')) ?>"><?= $opt($ops, '', '—') ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="ar-cad">Vida útil / caducidad (meses)</label><input id="ar-cad" name="caducidad_meses" inputmode="numeric" class="<?= s(tec_field()) ?>" placeholder="EPI: 24"></div>
                        <div><label class="<?= s(tec_label()) ?>" for="ar-a">Estado</label><select id="ar-a" name="activo" class="<?= s(tec_field('select')) ?>"><?= $opt(['1' => 'Activo', '0' => 'Inactivo'], '1') ?></select></div>
                        <label class="inline-flex items-center gap-2 text-sm" style="grid-column:1/-1"><input type="checkbox" name="serializado" value="1" class="<?= s(tec_field('choice')) ?>"> Se controla por nº de serie (cada unidad se localiza individualmente)</label>
                        <div style="grid-column:1/-1"><label class="<?= s(tec_label()) ?>" for="ar-no">Notas</label><textarea id="ar-no" name="notas" rows="2" class="<?= s(tec_field('textarea')) ?>"></textarea></div>
                    </div>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Guardar</button></div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($puede):
    $fungOpts = [];
    foreach ($artActivos as $id => $a) {
        if (!((int) $a['serializado'] === 1 && (string) $a['categoria'] === 'equipo')) {
            $fungOpts[$id] = $a['codigo'] . ' · ' . $a['nombre'] . ' (' . $a['unidad'] . ')';
        }
    }
    $cantMap = [];
    foreach ($mx['cant'] as $aid => $porAlm) {
        foreach ($porAlm as $alId => $c) {
            $cantMap[$alId . '-' . $aid] = $c;
        }
    } ?>
    <div hidden id="tec-alm-ajuste-data" data-json="<?= s(tec_json($cantMap)) ?>"></div>
    <div class="tec-modal" id="m-alm-ajuste" hidden role="dialog" aria-modal="true" aria-labelledby="m-alm-ajuste-t">
        <div class="tec-modal__dialog">
            <form data-tec-ajax hx-boost="false" method="post" action="<?= s(tec_action_url($VIEW, 'stock_ajuste')) ?>">
                <div class="tec-modal__head"><strong id="m-alm-ajuste-t">Ajuste de inventario (recuento)</strong><button type="button" class="<?= s(tec_btn('ghost', 'sm', true)) ?>" data-tec-close aria-label="Cerrar"><?= tec_icon('x') ?></button></div>
                <div class="tec-modal__body">
                    <div class="tec-form-grid">
                        <div><label class="<?= s(tec_label()) ?>" for="aj-al">Almacén</label><select id="aj-al" name="almacen_id" required class="<?= s(tec_field('select')) ?>"><?= $opt($almOpts, $principalId) ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="aj-ar">Material</label><select id="aj-ar" name="articulo_id" required class="<?= s(tec_field('select')) ?>"><?= $opt($fungOpts, '', 'Elige…') ?></select></div>
                        <div><label class="<?= s(tec_label()) ?>" for="aj-c">Cantidad contada</label><input id="aj-c" name="cantidad" required inputmode="decimal" class="<?= s(tec_field()) ?>"><p class="<?= s(tec_help('sm')) ?>" data-alm-aj-actual></p></div>
                        <div><label class="<?= s(tec_label()) ?>" for="aj-n">Motivo</label><input id="aj-n" name="notas" maxlength="150" class="<?= s(tec_field()) ?>" placeholder="Inventario mensual, rotura…"></div>
                    </div>
                    <p class="<?= s(tec_help()) ?>">Los equipos con nº de serie no se ajustan aquí: dales de baja o de alta desde «Trazabilidad de equipos».</p>
                </div>
                <div class="tec-modal__foot"><button type="button" class="<?= s(tec_btn('secondary')) ?>" data-tec-close>Cancelar</button><button type="submit" class="<?= s(tec_btn('primary')) ?>">Ajustar</button></div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script data-fragment-script="huerta-tec_almacen">
(function () {
    var R = '[data-module-root="huerta_erp"][data-tec-view="tec_almacen"]';
    var URL_RESOLVER = <?= json_encode(tec_action_url($VIEW, 'traspaso_resolver')) ?>;
    var URL_ASIG_ESTADO = <?= json_encode(tec_action_url($VIEW, 'asignacion_estado')) ?>;
    function jsonDe(id) { var n = document.getElementById(id); if (!n) { return null; } try { return JSON.parse(n.getAttribute('data-json') || 'null'); } catch (e) { return null; } }
    function fmt(n) { return (Math.round(n * 1000) / 1000).toString().replace('.', ','); }
    function rellenar(form, datos) {
        form.reset();
        Object.keys(datos || {}).forEach(function (k) {
            var el = form.elements[k]; if (!el) { return; }
            var v = datos[k] === null || datos[k] === undefined ? '' : String(datos[k]);
            if (el.type === 'checkbox') { el.checked = v === '1'; } else { el.value = v; }
        });
        if (form.elements.id && !(datos && datos.id)) { form.elements.id.value = ''; }
    }
    function abrirCon(modalId, datos) {
        var m = document.getElementById(modalId); if (!m) { return; }
        var f = m.querySelector('form'); rellenar(f, datos);
        var alta = !(datos && datos.id);
        m.querySelectorAll('[data-alm-solo-alta]').forEach(function (n) { n.hidden = !alta; });
        window.tecModal.open(modalId);
        f.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /* ── Carga / devolución de furgoneta ── */
    function carga() {
        var f = document.getElementById('tec-alm-carga'); if (!f) { return; }
        var d = jsonDe('tec-alm-carga-data') || { equipos: [], stock: {}, furgos: {}, principal: 0, arts: {} };
        var dir = (f.querySelector('input[name=direccion]:checked') || {}).value || 'cargar';
        var tec = f.elements.tecnico_id.value;
        var base = parseInt(f.elements.almacen_id_base.value || d.principal, 10);
        var furgo = tec ? d.furgos[tec] : null;
        var origen = dir === 'cargar' ? base : furgo;
        f.querySelectorAll('[data-alm-solo-devolver]').forEach(function (n) { n.hidden = dir !== 'devolver'; });
        f.querySelectorAll('.ui-selectable-track label').forEach(function (l) { var r = l.querySelector('input'); if (r && r.checked) { l.setAttribute('data-selected', 'true'); } else { l.removeAttribute('data-selected'); } });
        var pick = f.querySelector('[data-alm-pick]');
        var q = (f.querySelector('[data-alm-buscar]').value || '').trim().toUpperCase();
        var marcados = {}; pick.querySelectorAll('input:checked').forEach(function (c) { marcados[c.value] = true; });
        var txt = f.querySelector('[data-alm-origen-txt]');
        pick.innerHTML = '';
        if (!origen) { txt.textContent = 'Elige un técnico para ver los equipos disponibles.'; resumen(f); return; }
        var lista = d.equipos.filter(function (e) {
            if (e.a !== origen) { return false; }
            if (dir === 'cargar' && e.e !== 'en_almacen') { return false; }
            return !q || e.s.toUpperCase().indexOf(q) >= 0 || (e.m || '').toUpperCase().replace(/[^0-9A-F]/g, '').indexOf(q.replace(/[^0-9A-F]/g, '') || '§') >= 0 || e.n.toUpperCase().indexOf(q) >= 0;
        });
        txt.textContent = (dir === 'cargar' ? 'Equipos disponibles en el almacén base: ' : 'Equipos en la furgoneta del técnico: ') + lista.length + (lista.length > 200 ? ' (se muestran 200; afina la búsqueda)' : '');
        lista.slice(0, 200).forEach(function (e) {
            var l = document.createElement('label');
            var c = document.createElement('input'); c.type = 'checkbox'; c.name = 'equipos[]'; c.value = e.id; c.className = <?= json_encode(tec_field('choice')) ?>; c.checked = !!marcados[e.id];
            var sp = document.createElement('span'); sp.className = 'tec-alm-serie'; sp.textContent = e.s;
            var nm = document.createElement('span'); nm.className = 'tec-muted'; nm.textContent = e.n + (e.e === 'averiado' ? ' · AVERIADO' : '');
            l.appendChild(c); l.appendChild(sp); l.appendChild(nm); pick.appendChild(l);
        });
        if (!lista.length) { pick.innerHTML = '<div class="tec-empty">No hay equipos.</div>'; }
        f.querySelectorAll('[data-alm-fung-rows] .tec-alm-row').forEach(function (row) {
            var a = row.querySelector('select').value; var disp = row.querySelector('[data-alm-disp]');
            disp.textContent = a && origen ? 'Disponible en origen: ' + fmt((d.stock[origen] || {})[a] || 0) + ' ' + ((d.arts[a] || {}).u || '') : '';
        });
        resumen(f);
    }
    function resumen(f) {
        var n = f.querySelectorAll('[data-alm-pick] input:checked').length;
        var ta = f.elements.series.value.split(/[\r\n,;]+/).filter(function (x) { return x.trim() !== ''; }).length;
        var m = Array.prototype.filter.call(f.querySelectorAll('input[name="fungible_cantidad[]"]'), function (i) { return parseFloat((i.value || '0').replace(',', '.')) > 0; }).length;
        f.querySelector('[data-alm-resumen]').textContent = (n + ta) + ' equipos · ' + m + ' líneas de material';
    }
    function nuevaFila(f) {
        var tpl = document.getElementById('tec-alm-fung-tpl'); if (!tpl) { return; }
        f.querySelector('[data-alm-fung-rows]').appendChild(tpl.content.cloneNode(true));
    }

    /* ── EPI: caducidad sugerida ── */
    function epiInfo(form) {
        var d = jsonDe('tec-alm-epi-data') || {};
        var a = d[form.elements.articulo_id.value]; var help = form.querySelector('[data-alm-cad-help]'); var st = form.querySelector('[data-alm-stock-epi]');
        if (help) { help.textContent = a && a.meses ? 'Vacía = entrega + ' + a.meses + ' meses.' : 'Sin vida útil definida en el artículo.'; }
        if (st) { st.textContent = a ? '(hay ' + fmt(a.stock) + ' ' + a.u + ')' : ''; }
    }
    function ajusteInfo(form) {
        var d = jsonDe('tec-alm-ajuste-data') || {};
        var p = form.querySelector('[data-alm-aj-actual]'); if (!p) { return; }
        var k = form.elements.almacen_id.value + '-' + form.elements.articulo_id.value;
        p.textContent = form.elements.articulo_id.value ? 'Registrado ahora: ' + fmt(d[k] || 0) : '';
    }

    if (!window.__tecAlmBound) {
        window.__tecAlmBound = true;
        document.addEventListener('click', function (e) {
            if (!e.target.closest || !e.target.closest(R)) { return; }
            var b;
            if ((b = e.target.closest('[data-alm-articulo]'))) { abrirCon('m-alm-articulo', JSON.parse(b.getAttribute('data-alm-articulo') || '{}')); return; }
            if ((b = e.target.closest('[data-alm-almacen]'))) { abrirCon('m-alm-almacen', JSON.parse(b.getAttribute('data-alm-almacen') || '{}')); return; }
            if ((b = e.target.closest('[data-alm-asig]'))) { abrirCon('m-alm-asig', JSON.parse(b.getAttribute('data-alm-asig') || '{}')); return; }
            if ((b = e.target.closest('[data-alm-ajuste]'))) {
                abrirCon('m-alm-ajuste', { almacen_id: b.getAttribute('data-almacen'), articulo_id: b.getAttribute('data-articulo') });
                var fa = document.querySelector('#m-alm-ajuste form'); if (fa) { fa.elements.cantidad.value = String(b.getAttribute('data-cantidad') || '').replace('.', ','); ajusteInfo(fa); }
                return;
            }
            if ((b = e.target.closest('[data-alm-fung-add]'))) { nuevaFila(b.closest('form')); carga(); return; }
            if ((b = e.target.closest('[data-alm-fung-del]'))) { var f0 = b.closest('form'); b.closest('.tec-alm-row').remove(); resumen(f0); return; }
            if ((b = e.target.closest('[data-alm-resolver]'))) {
                var ok = b.getAttribute('data-alm-resolver') === '1';
                window.tecConfirm(ok ? '¿Aceptar el traspaso? El material pasa a la furgoneta del técnico que lo recibe.' : '¿Rechazar el traspaso? Todo vuelve a la furgoneta de origen.', { tone: ok ? 'primary' : 'danger' }).then(function (si) {
                    if (!si) { return; }
                    b.disabled = true;
                    window.tecPost(URL_RESOLVER, { grupo: b.getAttribute('data-grupo'), aceptar: ok ? '1' : '0' }).then(function (r) {
                        b.disabled = false;
                        if (r && r.ok) { window.tecToast(r.message, 'success'); window.tecReload(); } else { window.tecToast((r && r.error) || 'No se pudo resolver.', 'error'); }
                    });
                });
                return;
            }
            if ((b = e.target.closest('[data-alm-asig-estado]'))) {
                var est = b.getAttribute('data-alm-asig-estado');
                var ir = function () {
                    b.disabled = true;
                    window.tecPost(URL_ASIG_ESTADO, { id: b.getAttribute('data-id'), estado: est, reponer: b.getAttribute('data-reponer') || '' }).then(function (r) {
                        b.disabled = false;
                        if (r && r.ok) { window.tecToast(r.message, 'success'); window.tecReload(); } else { window.tecToast((r && r.error) || 'No se pudo guardar.', 'error'); }
                    });
                };
                var msg = b.getAttribute('data-confirm');
                if (msg) { window.tecConfirm(msg, { tone: 'danger' }).then(function (si) { if (si) { ir(); } }); } else { ir(); }
            }
        });
        document.addEventListener('change', function (e) {
            if (!e.target.closest || !e.target.closest(R)) { return; }
            var f = e.target.closest('form'); if (!f) { return; }
            if (f.id === 'tec-alm-carga') { carga(); return; }
            if (f.closest('#m-alm-asig')) { epiInfo(f); return; }
            if (f.closest('#m-alm-ajuste')) { ajusteInfo(f); }
        });
        document.addEventListener('input', function (e) {
            if (!e.target.closest || !e.target.closest(R)) { return; }
            if (e.target.matches('[data-alm-buscar]')) { carga(); return; }
            if (e.target.matches('#tec-alm-carga input[name="fungible_cantidad[]"]')) { resumen(e.target.closest('form')); return; }
            if (e.target.matches('[data-alm-contar]')) {
                var n = e.target.value.split(/\r\n|\r|\n/).filter(function (x) { return x.trim() !== ''; }).length;
                var p = e.target.parentNode.querySelector('[data-alm-contador]'); if (p) { p.textContent = n + ' números de serie.'; }
                var fc = e.target.closest('#tec-alm-carga'); if (fc) { resumen(fc); }
            }
        });
        document.addEventListener('keydown', function (e) {
            // El lector de códigos de barras "teclea" + Enter: en la búsqueda, Enter marca el único resultado.
            if (e.key !== 'Enter' || !e.target.matches || !e.target.matches(R + ' [data-alm-buscar]')) { return; }
            e.preventDefault();
            var f = e.target.closest('form'); var vis = f.querySelectorAll('[data-alm-pick] input');
            if (vis.length === 1) { vis[0].checked = true; e.target.value = ''; carga(); window.tecToast('Equipo añadido.', 'success'); }
        });
    }
    var fc = document.getElementById('tec-alm-carga');
    if (fc && !fc.dataset.init) { fc.dataset.init = '1'; nuevaFila(fc); carga(); }
})();
</script>
<?php
tec_shell_close();

