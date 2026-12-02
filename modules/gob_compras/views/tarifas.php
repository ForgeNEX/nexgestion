<?php
/**
 * NEX Obras · gob_compras — TARIFAS DE MATERIALES.
 * ⭐ Es la FUENTE VIVA del motor de presupuestos: gobk_precio_material() consulta
 * primero estas tarifas (la preferida gana; si no, la más barata actualizada en
 * los últimos 12 meses). Pestaña «Tarifas»: tarifa vigente por material×proveedor
 * con variación % vs precio anterior (flecha ↑↓ desde gob_tarifa_historial),
 * UPSERT en modal (tarifa_save: si cambia el precio registra historial y si sube
 * >5% dispara gob_notify). Pestaña «Materiales»: catálogo gob_materiales (código
 * único, categoría, unidad) con CRUD en modal (mat_save/mat_delete).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');

$canEditTarifas = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('gob_compras', 'gobk_tarifas.editar', $current_group_id);
$canDeleteTarifas = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('gob_compras', 'gobk_tarifas.eliminar', $current_group_id);
$canExportTarifas = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('gob_compras', 'gobk_tarifas.exportar', $current_group_id);
$canBulkTarifas = isset($gestor_modulos, $current_group_id)
    && $gestor_modulos->tienePermiso('gob_compras', 'gobk_tarifas.bulk', $current_group_id);

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$tab     = (string)($_GET['tab'] ?? 'tarifas');
if (!in_array($tab, ['tarifas', 'materiales'], true)) $tab = 'tarifas';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// Comparación BAJO DEMANDA (no automática) vs el Banco de precios de
// gob_presupuestos (tabla gob_precios): solo se calcula si el usuario pulsa
// «Comparar con banco de precios» (?comparar=1). Degrada con aviso si el
// módulo Presupuestos o su banco de precios no están disponibles.
$comparar    = ($_GET['comparar'] ?? '') === '1';
$bancoModulo = gob_module_active('gob_presupuestos');
$bancoTabla  = gob_table_exists($pdo, 'gob_precios');
$bancoListo  = $bancoModulo && $bancoTabla;
$umbralDesv  = (float)gob_setting_get('gob_umbral_desviacion', 10);

$provs = $pdo->query("SELECT id, nombre FROM gob_proveedores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$mats  = $pdo->query("SELECT id, " . gob_sql_concat($pdo, 'codigo', "' · '", 'nombre') . " FROM gob_materiales ORDER BY codigo")->fetchAll(PDO::FETCH_KEY_PAIR);

// ── Filtros → WHERE + chips (pestaña tarifas) ────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (m.nombre LIKE ? OR m.codigo LIKE ? OR p.nombre LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$prov = (int)($_GET['prov'] ?? 0);
if ($prov > 0 && isset($provs[$prov])) {
    $where .= ' AND t.proveedor_id = ?'; $params[] = $prov;
    $chips[] = ['k' => 'prov', 'label' => 'Proveedor: ' . $provs[$prov]];
}
$cat = (string)($_GET['cat'] ?? '');
if (isset(gobk_categorias_material()[$cat])) {
    $where .= ' AND m.categoria = ?'; $params[] = $cat;
    $chips[] = ['k' => 'cat', 'label' => 'Categoría: ' . gobk_categorias_material()[$cat]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('material', 'asc');
$sortMap = ['material' => 'm.nombre', 'proveedor' => 'p.nombre', 'precio' => 't.precio',
            'categoria' => 'm.categoria', 'fecha' => 't.fecha_actualizacion'];
$orderBy = ($sortMap[$sortCol] ?? 'm.nombre') . ' ' . $sortDir;
$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_tarifas t JOIN gob_materiales m ON m.id = t.material_id JOIN gob_proveedores p ON p.id = t.proveedor_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT t.*, m.codigo, m.nombre AS material, m.categoria, m.unidad AS mat_unidad, p.nombre AS proveedor,
                            (SELECT h.precio_anterior FROM gob_tarifa_historial h WHERE h.tarifa_id = t.id ORDER BY h.id DESC LIMIT 1) AS precio_prev
                       FROM gob_tarifas t
                       JOIN gob_materiales m ON m.id = t.material_id
                       JOIN gob_proveedores p ON p.id = t.proveedor_id
                      WHERE $where ORDER BY $orderBy, t.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// Desviación vs Banco de precios: solo si el usuario pidió comparar y hay
// datos disponibles. Une por código de material (misma clave que usa
// gobp_precio_material en gob_presupuestos para su cascada de precios).
if ($comparar && $bancoListo && $rows) {
    $selBanco = $pdo->prepare('SELECT precio_base FROM gob_precios WHERE codigo = ? AND precio_base > 0 ORDER BY updated_at DESC LIMIT 1');
    foreach ($rows as $i => $r) {
        $banco = null;
        if (!empty($r['codigo'])) {
            $selBanco->execute([$r['codigo']]);
            $val = $selBanco->fetchColumn();
            if ($val !== false) $banco = (float)$val;
        }
        $rows[$i]['banco_precio'] = $banco;
        $rows[$i]['banco_desv']   = ($banco !== null && $banco > 0) ? ((((float)$r['precio']) - $banco) / $banco) * 100 : null;
    }
}

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kTarifas = (int)$pdo->query("SELECT COUNT(*) FROM gob_tarifas")->fetchColumn();
$kMats    = (int)$pdo->query("SELECT COUNT(*) FROM gob_materiales")->fetchColumn();
$kPref    = (int)$pdo->query("SELECT COUNT(*) FROM gob_tarifas WHERE preferido = 1")->fetchColumn();
$kSubidas = (int)$pdo->query("SELECT COUNT(*) FROM gob_tarifa_historial WHERE precio_anterior > 0 AND precio_nuevo > precio_anterior * 1.05 AND date(fecha) >= " . gob_sql_date_add_days($pdo, -90) . "")->fetchColumn();

ob_start(); ?>
<div id="gobk-tar-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobk-guide-kpis"><?= gob_kpis([
      ['label' => 'Tarifas vigentes',      'value' => $kTarifas, 'color' => 'indigo',  'icon' => 'tags'],
      ['label' => 'Materiales en catálogo','value' => $kMats,    'color' => 'blue',    'icon' => 'package'],
      ['label' => 'Proveedores preferidos','value' => $kPref,    'sub' => 'materiales con preferido fijado', 'color' => 'amber', 'icon' => 'star'],
      ['label' => 'Subidas >5% (90 días)', 'value' => $kSubidas, 'color' => $kSubidas > 0 ? 'red' : 'emerald', 'icon' => 'trending-up'],
  ], '#gobk-tar-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobk-tar-region', 'router.php?view=gobk_tarifas') ?>

  <div id="gobk-guide-comparar" class="flex items-center justify-between gap-2 mb-3">
    <?php if ($comparar): ?>
      <?php if ($bancoListo): ?>
      <div class="flex items-start gap-2.5 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-[12.5px] text-slate-700 leading-snug flex-1">
        <i data-lucide="scale" class="w-4 h-4 text-indigo-600 mt-0.5 shrink-0"></i>
        Comparando contra el <strong>Banco de precios</strong> de Presupuestos (match por código). Umbral de desviación: <strong><?= gob_pct($umbralDesv, 0) ?></strong> (<code class="px-1 py-0.5 rounded bg-white border border-slate-200 text-[11px]">gob_umbral_desviacion</code>).
      </div>
      <?php else: ?>
      <div class="flex items-start gap-2.5 bg-amber-50 border border-amber-200 rounded-xl px-4 py-2.5 text-[12.5px] text-amber-900 leading-snug flex-1">
        <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 mt-0.5 shrink-0"></i>
        <?= !$bancoModulo ? 'El módulo Presupuestos (gob_presupuestos) no está activo: no hay banco de precios con el que comparar.' : 'Presupuestos está activo pero aún no tiene banco de precios (gob_precios) con datos.' ?>
      </div>
      <?php endif; ?>
      <a href="#" hx-get="<?= s($urlFn(['comparar' => null])) ?>" hx-target="#gobk-tar-region" hx-swap="outerHTML" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="x" class="w-3.5 h-3.5"></i>Ocultar comparación</a>
    <?php else: ?>
      <span></span>
      <a href="#" hx-get="<?= s($urlFn(['comparar' => '1'])) ?>" hx-target="#gobk-tar-region" hx-swap="outerHTML" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="scale" class="w-3.5 h-3.5"></i>Comparar con banco de precios</a>
    <?php endif; ?>
  </div>

  <?php if ($canBulkTarifas): ?><div id="gob-bulk-bar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-[300] bg-slate-900 text-white rounded-xl shadow-2xl px-4 py-2.5 flex items-center gap-3 flex-wrap max-w-[95vw]">
    <span class="text-[12.5px]"><span id="gob-bulk-count">0</span> seleccionadas</span>
    <label class="sr-only" for="gobk-tar-bulk-modo">Tipo de incremento masivo</label>
    <select id="gobk-tar-bulk-modo" data-core-select data-core-select-search="false" aria-label="Tipo de incremento masivo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="pct">Incremento %</option>
      <option value="fijo">Incremento fijo (€)</option>
    </select>
    <label class="sr-only" for="gobk-tar-bulk-valor">Valor del incremento</label>
    <input id="gobk-tar-bulk-valor" type="text" inputmode="decimal" placeholder="Ej.: 5 o -3,5" aria-label="Valor del incremento" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> w-24">
    <button type="button" onclick="gobkTarBulkApply()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Aplicar a seleccionadas</button>
  </div><?php endif; ?>

  <div id="gobk-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?php if ($canBulkTarifas): ?><th class="px-3 py-2 w-8"><input type="checkbox" data-gob-check-all aria-label="Seleccionar todas las tarifas" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"></th><?php endif; ?>
        <?= gob_th('material', 'Material', $sortCol, $sortDir, $urlFn, '#gobk-tar-region') ?>
        <?= gob_th('categoria', 'Categoría', $sortCol, $sortDir, $urlFn, '#gobk-tar-region') ?>
        <?= gob_th('proveedor', 'Proveedor', $sortCol, $sortDir, $urlFn, '#gobk-tar-region') ?>
        <?= gob_th('precio', 'Precio', $sortCol, $sortDir, $urlFn, '#gobk-tar-region') ?>
        <?= gob_th_plain('Variación', 'right') ?>
        <?php if ($comparar && $bancoListo): ?><?= gob_th_plain('vs Banco de precios', 'right') ?><?php endif; ?>
        <?= gob_th_plain('Preferido') ?>
        <?= gob_th('fecha', 'Actualizada', $sortCol, $sortDir, $urlFn, '#gobk-tar-region') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty((($comparar && $bancoListo) ? 10 : 9) - ($canBulkTarifas ? 0 : 1), 'No hay tarifas que coincidan con los filtros.', 'tags'); ?>
        <?php foreach ($rows as $r):
            $prev = $r['precio_prev'] !== null ? (float)$r['precio_prev'] : null;
            $var  = ($prev !== null && $prev > 0) ? (((float)$r['precio'] - $prev) / $prev) * 100 : null;
            $json = s(json_encode(['id' => $r['id'], 'material_id' => $r['material_id'], 'proveedor_id' => $r['proveedor_id'],
                                   'precio' => $r['precio'], 'unidad' => $r['unidad'], 'preferido' => $r['preferido']], JSON_UNESCAPED_UNICODE));
            $desv = $r['banco_desv'] ?? null;
            $desviado = $desv !== null && abs($desv) >= $umbralDesv; ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 <?= $desviado ? 'bg-red-50/50' : '' ?>">
          <?php if ($canBulkTarifas): ?><td class="px-3 py-2"><input type="checkbox" class="gob-row-check <?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>" value="<?= (int)$r['id'] ?>" aria-label="Seleccionar tarifa de <?= s((string)$r['material']) ?>"></td><?php endif; ?>
          <td class="px-3 py-2"><span class="font-semibold"><?= s((string)$r['material']) ?></span><span class="block text-[11px] text-secondary"><?= s((string)$r['codigo']) ?> · <?= s(gobk_unidades()[$r['unidad']]['label'] ?? $r['unidad']) ?></span></td>
          <td class="px-3 py-2"><?= gob_badge(gobk_categorias_material(), $r['categoria']) ?></td>
          <td class="px-3 py-2 text-[12.5px]"><a<?= gob_nav_attrs('router.php?view=gobk_proveedor_detalle&id=' . ((int)$r['proveedor_id'])) ?> class="text-indigo-700 hover:underline"><?= s((string)$r['proveedor']) ?></a></td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= gob_money((float)$r['precio']) ?></td>
          <td class="px-3 py-2 text-right">
            <?php if ($var === null): ?><span class="text-secondary text-[11px]">—</span>
            <?php elseif ($var > 0): ?><span class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold <?= $var > 5 ? 'text-red-600' : 'text-orange-500' ?>" title="Precio anterior: <?= s(gob_money($prev)) ?>"><i data-lucide="arrow-up-right" class="w-3 h-3"></i><?= gob_pct($var, 1) ?></span>
            <?php elseif ($var < 0): ?><span class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold text-emerald-600" title="Precio anterior: <?= s(gob_money($prev)) ?>"><i data-lucide="arrow-down-right" class="w-3 h-3"></i><?= gob_pct(abs($var), 1) ?></span>
            <?php else: ?><span class="text-secondary text-[11px]">0%</span><?php endif; ?>
          </td>
          <?php if ($comparar && $bancoListo): ?>
          <td class="px-3 py-2 text-right">
            <?php if (!array_key_exists('banco_precio', $r) || $r['banco_precio'] === null): ?>
            <span class="text-secondary text-[11px]" title="Sin partida con este código en el banco de precios">sin dato</span>
            <?php else: ?>
            <span class="block text-[11px] text-secondary"><?= gob_money((float)$r['banco_precio']) ?></span>
            <span class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold <?= $desviado ? 'text-red-600' : ($desv < 0 ? 'text-emerald-600' : 'text-slate-500') ?>" title="Umbral: <?= gob_pct($umbralDesv, 0) ?>">
              <?php if ($desv > 0): ?><i data-lucide="arrow-up-right" class="w-3 h-3"></i><?php elseif ($desv < 0): ?><i data-lucide="arrow-down-right" class="w-3 h-3"></i><?php endif; ?>
              <?= gob_pct(abs($desv), 1) ?><?= $desv >= 0 ? ' caro' : ' barato' ?><?php if ($desviado): ?> <i data-lucide="alert-triangle" class="w-3 h-3 text-red-500" title="Desviación ≥ umbral: revisar"></i><?php endif; ?>
            </span>
            <?php endif; ?>
          </td>
          <?php endif; ?>
          <td class="px-3 py-2"><?= (int)$r['preferido'] === 1 ? '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-amber-700 text-[11px] font-semibold"><i data-lucide="star" class="w-3 h-3"></i>Sí</span>' : '<span class="text-secondary text-[11px]">—</span>' ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gob_date_es(substr((string)$r['fecha_actualizacion'], 0, 10))) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a<?= gob_nav_attrs('router.php?view=gobk_comparador&mat=' . ((int)$r['material_id'])) ?> title="Comparar proveedores" class="inline-flex items-center justify-center w-7 h-7 rounded-lg border border-slate-200 text-slate-500 hover:text-indigo-600 hover:border-indigo-300"><i data-lucide="scale" class="w-3.5 h-3.5"></i></a>
            <?php if ($canEditTarifas): ?><button type="button" onclick='gobkTarEdit(<?= $json ?>)' title="Editar tarifa" aria-label="Editar tarifa de <?= s((string)$r['material']) ?>" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button><?php endif; ?>
            <?php if ($canDeleteTarifas): ?><button type="button" onclick="gobkTarDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['material'] . ' × ' . (string)$r['proveedor'])) ?>')" title="Eliminar" aria-label="Eliminar tarifa de <?= s((string)$r['material']) ?>" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobk-tar-region', 'tarifas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_compras" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('tags', 'Tarifas de materiales', 'Tarifa vigente por material × proveedor, con histórico de variación',
        ($canExportTarifas ? '<span id="gobk-guide-export">' . gob_export_menu('router.php?view=gobk_tarifas&action=gobk_tarifa_export', ['q' => $q, 'prov' => $prov, 'cat' => $cat]) . '</span>' : '')
        . ($canEditTarifas ? '<button type="button" id="gobk-guide-importar" onclick="gobkTarImportOpen()" class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . '"><i data-lucide="upload" class="w-3.5 h-3.5"></i>Importar CSV</button>' : '')
        . ($canEditTarifas ? '<button type="button" id="gobk-guide-nuevo-material" onclick="gobkMatNew()" class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . '"><i data-lucide="package-plus" class="w-3.5 h-3.5"></i>Nuevo material</button>' : '')
        . ($canEditTarifas ? '<button type="button" id="gobk-guide-nueva-tarifa" onclick="gobkTarNew()" class="' . htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva tarifa</button>' : '')
        . gobk_guide_button('tarifas')) ?>

  <div id="gobk-guide-fuente" class="flex items-start gap-2.5 bg-indigo-50 border border-indigo-200 rounded-xl px-4 py-3 mb-4">
    <i data-lucide="sparkles" class="w-4 h-4 text-indigo-600 mt-0.5 shrink-0"></i>
    <p class="text-[12.5px] text-indigo-900 leading-snug"><strong>Fuente viva del motor de Presupuestos IA.</strong>
      Cada partida de material se consolida contra estas tarifas: gana la del proveedor <strong>preferido</strong>
      y, si no hay preferido, la <strong>más barata actualizada en los últimos 12 meses</strong>.
      Si un precio sube más de un <strong>5%</strong> al guardarlo se genera una notificación de alerta y el cambio queda en el historial.</p>
  </div>

  <div id="gobk-guide-tabs"><?= gob_tabs([
      'tarifas'    => ['label' => 'Tarifas',    'url' => 'router.php?view=gobk_tarifas&tab=tarifas',    'icon' => 'tags',    'count' => $kTarifas],
      'materiales' => ['label' => 'Materiales', 'url' => 'router.php?view=gobk_tarifas&tab=materiales', 'icon' => 'package', 'count' => $kMats],
  ], $tab, '#main-content') ?></div>

  <?php if ($tab === 'tarifas'): ?>
  <form id="gobk-guide-filtros" hx-get="router.php?view=gobk_tarifas" hx-target="#gobk-tar-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]" data-gob-filters="#gobk-tar-region"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[260px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar material, código o proveedor…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="prov" data-core-select data-core-select-engine="pines" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los proveedores</option>
      <?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>" <?= $prov === (int)$k ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
    <select name="cat" data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todas las categorías</option>
      <?php foreach (gobk_categorias_material() as $k => $v): ?><option value="<?= s($k) ?>" <?= $cat === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <?php else:
      $matRows = $pdo->query("SELECT m.*, (SELECT COUNT(*) FROM gob_tarifas t WHERE t.material_id = m.id) AS n_tarifas,
                                     (SELECT MIN(t.precio) FROM gob_tarifas t WHERE t.material_id = m.id AND t.precio > 0) AS mejor_precio
                                FROM gob_materiales m ORDER BY m.codigo")->fetchAll(); ?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th_plain('Código') ?><?= gob_th_plain('Material') ?><?= gob_th_plain('Categoría') ?><?= gob_th_plain('Unidad') ?><?= gob_th_plain('Tarifas', 'right') ?><?= gob_th_plain('Mejor precio', 'right') ?><?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$matRows) echo gob_empty(7, 'No hay materiales en el catálogo.', 'package'); ?>
        <?php foreach ($matRows as $m): $jm = s(json_encode($m, JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 font-mono text-[12px] font-semibold text-slate-600"><?= s((string)$m['codigo']) ?></td>
          <td class="px-3 py-2 font-semibold"><?= s((string)$m['nombre']) ?></td>
          <td class="px-3 py-2"><?= gob_badge(gobk_categorias_material(), $m['categoria']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s(gobk_unidades()[$m['unidad']]['label'] ?? $m['unidad']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= (int)$m['n_tarifas'] ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= $m['mejor_precio'] !== null ? gob_money((float)$m['mejor_precio']) : '—' ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a<?= gob_nav_attrs('router.php?view=gobk_comparador&mat=' . ((int)$m['id'])) ?> title="Comparar proveedores" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> inline-flex items-center justify-center w-7 h-7"><i data-lucide="scale" class="w-3.5 h-3.5"></i></a>
            <?php if ($canEditTarifas): ?><button type="button" onclick='gobkMatEdit(<?= $jm ?>)' title="Editar" aria-label="Editar material <?= s((string)$m['nombre']) ?>" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button><?php endif; ?>
            <?php if ($canDeleteTarifas): ?><button type="button" onclick="gobkMatDelete(<?= (int)$m['id'] ?>, '<?= s(addslashes((string)$m['nombre'])) ?>')" title="Eliminar" aria-label="Eliminar material <?= s((string)$m['nombre']) ?>" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button><?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <?php endif; ?>

  <?php if ($canEditTarifas): ?>
  <!-- Modal tarifa (UPSERT material × proveedor) -->
  <div id="gobk-tar-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobk-tar-form" class="p-5" onsubmit="return gobkTarSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobk-tar-modal-title" class="text-[15px] font-bold text-slate-900">Nueva tarifa</h3>
          <button type="button" onclick="gobkTarClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= gob_label('Material', true) ?><select name="material_id" data-core-select data-core-select-engine="pines" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Elegir material —</option><?php foreach ($mats as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="material_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Proveedor', true) ?><select name="proveedor_id" data-core-select data-core-select-engine="pines" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Elegir proveedor —</option><?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="proveedor_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Precio (€)', true) ?><input name="precio" inputmode="decimal" placeholder="0,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="precio" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Unidad') ?><select name="unidad" data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobk_unidades() as $k => $v): ?><option value="<?= s($k) ?>" <?= $k === 'ud' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><label class="inline-flex items-center gap-2 text-[12.5px] text-slate-600"><input type="checkbox" name="preferido" value="1" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"> Proveedor preferido para este material (exclusivo: desmarca al resto)</label></div>
        </div>
        <p class="text-[11px] text-secondary mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>Si el precio cambia se guarda en el historial; una subida &gt;5% genera alerta.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobkTarClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal material -->
  <div id="gobk-mat-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobk-mat-form" class="p-5" onsubmit="return gobkMatSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobk-mat-modal-title" class="text-[15px] font-bold text-slate-900">Nuevo material</h3>
          <button type="button" onclick="gobkMatClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= gob_label('Código', true) ?><input name="codigo" placeholder="MAT-019" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="codigo" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Unidad') ?><select name="unidad" data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobk_unidades() as $k => $v): ?><option value="<?= s($k) ?>" <?= $k === 'ud' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><?= gob_label('Nombre', true) ?><input name="nombre" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="nombre" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Categoría') ?><select name="categoria" data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobk_categorias_material() as $k => $v): ?><option value="<?= s($k) ?>" <?= $k === 'general' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobkMatClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal importación CSV masiva -->
  <div id="gobk-tar-import-modal" class="hidden fixed inset-0 z-[300] bg-slate-900/50 flex items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-2xl w-full my-8 p-5">
      <div class="flex items-center justify-between mb-1">
        <h3 class="text-[15px] font-bold text-slate-900">Importar tarifas (CSV)</h3>
        <button type="button" onclick="gobkTarImportClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <p class="text-[11.5px] text-slate-500 mb-3 leading-snug">
        Pega o carga un fichero con una tarifa por línea, formato: <code class="px-1 py-0.5 rounded bg-slate-100 border border-slate-200">código;precio;proveedor</code><br>
        El código debe existir en el catálogo de materiales y el proveedor se busca por nombre (exacto o parecido). Es un UPSERT: si el precio cambia se registra en el historial igual que al editar una tarifa a mano.
      </p>
      <form hx-boost="false" id="gobk-tar-import-form" onsubmit="return gobkTarImportSubmit(event)">
        <input type="file" id="gobk-tar-import-file" accept=".csv,.txt" class="<?= htmlspecialchars(ui_field_classes('file', 'sm'), ENT_QUOTES) ?> mb-2">
        <textarea name="contenido" id="gobk-tar-import-contenido" rows="8" required placeholder="MAT-001;3,95;Almacenes La Trocha SL&#10;MAT-002;8,10;Impermeabilizaciones Guadaíra" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm', 'block', 'mono'), ENT_QUOTES) ?>"></textarea>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobkTarImportClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Importar</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
</div>
<script data-fragment-script="gobk-guide-steps-tarifas">
window.gobkGuideSteps = window.gobkGuideSteps || {};
window.gobkGuideSteps.tarifas = [
  { sel: null, title: 'Tarifas de materiales', text: 'Es la fuente viva del motor de Presupuestos: cada partida de material se precia consultando estas tarifas (proveedor preferido primero; si no hay, el más barato actualizado en 12 meses). Tiene dos pestañas: Tarifas (precio vigente por material × proveedor) y Materiales (catálogo).' },
  { sel: '#gobk-guide-fuente', title: 'Cómo se elige el precio', text: 'Regla de la cascada: gana la tarifa marcada como «preferida»; si ningún proveedor es preferido, gana la más barata actualizada en los últimos 12 meses. Una subida de precio superior al 5% genera una notificación de alerta y queda registrada en el historial.' },
  { sel: '#gobk-guide-kpis', title: 'Indicadores rápidos (KPIs)', text: 'Tarifas vigentes, materiales en catálogo, cuántos tienen ya un proveedor preferido fijado, y subidas de precio superiores al 5% en los últimos 90 días (para detectar encarecimientos).' },
  { sel: '#gobk-guide-tabs', title: 'Pestañas', text: '<strong>Tarifas</strong>: precio vigente por material y proveedor, con variación % vs el precio anterior.<br><strong>Materiales</strong>: catálogo de materiales (código, categoría, unidad) con su mejor precio disponible.' },
  { sel: '#gobk-guide-comparar', title: 'Comparar con banco de precios', text: 'Compara el precio de cada tarifa contra el «Banco de precios» del módulo de Presupuestos (si está instalado y tiene datos), casando por código de material. Si la desviación supera el umbral configurado, la fila se resalta para revisar.' },
  { sel: '#gobk-guide-filtros', title: 'Buscador y filtros', text: 'Busca por material, código o proveedor, y filtra por proveedor o categoría. Los resultados se actualizan solos, sin recargar la página.' },
  { sel: '#gobk-guide-tabla', title: 'Listado', text: 'Cada tarifa muestra el precio vigente, su variación frente al precio anterior y si es la «preferida» del material. El icono de la balanza abre el Comparador de precios de ese material con todos los proveedores.' },
  <?php if ($canBulkTarifas): ?>{ sel: '#gob-bulk-bar', title: 'Incremento masivo de precio', text: 'Marca varias tarifas con las casillas de la izquierda y aplica un incremento en bloque, en porcentaje o en euros fijos (por ejemplo, para trasladar una subida de coste de un proveedor a todas sus tarifas de golpe).' },<?php endif; ?>
  <?php if ($canEditTarifas): ?>
  { sel: '#gobk-guide-importar', title: 'Importar CSV', text: 'Carga muchas tarifas de una vez pegando o subiendo un fichero con el formato «código;precio;proveedor». Es un UPSERT: si el precio cambia, se registra en el historial igual que al editar una tarifa a mano.' },
  { sel: '#gobk-guide-nuevo-material', title: 'Nuevo material', text: 'Da de alta un material en el catálogo (código único, nombre, categoría y unidad) antes de poder tarificarlo con proveedores.' },
  { sel: '#gobk-guide-nueva-tarifa', title: 'Nueva tarifa', text: 'Registra el precio de un material para un proveedor concreto. Marcar «preferido» lo convierte en el que usará primero el motor de presupuestos para ese material (desmarca automáticamente al resto).' },
  <?php endif; ?>
  <?php if ($canExportTarifas): ?>{ sel: '#gobk-guide-export', title: 'Exportar', text: 'Descarga el listado de tarifas, con los filtros aplicados, en Excel o PDF.' }<?php endif; ?>
];
</script>
<?= gobk_guide_engine_js() ?>
<?= gob_shared_js() ?>
<script data-fragment-script="gobk-tar">
(function () {
  if (window.__gobkTarInit) return; window.__gobkTarInit = true;
  var URL = 'router.php?view=gobk_tarifas';
  function el(id) { return document.getElementById(id); }
  function clearErrs(f) { f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function paintErrs(f, errors) {
    Object.keys(errors || {}).forEach(function (k) {
      var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = errors[k]; p.classList.remove('hidden'); }
    });
  }
  function refresh() {
    var region = document.getElementById('gobk-tar-region');
    if (region) { gobReload('#gobk-tar-region'); }
    else if (window.htmx) { htmx.ajax('GET', URL + '&tab=materiales', { target: '#main-content', swap: 'innerHTML' }); }
  }

  // — Tarifas —
  window.gobkTarClose = function () { el('gobk-tar-modal').classList.add('hidden'); };
  window.gobkTarNew = function () {
    var f = el('gobk-tar-form'); f.reset(); clearErrs(f); f.elements['id'].value = '';
    f.elements['material_id'].disabled = false; f.elements['proveedor_id'].disabled = false;
    el('gobk-tar-modal-title').textContent = 'Nueva tarifa';
    el('gobk-tar-modal').classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkTarEdit = function (d) {
    var f = el('gobk-tar-form'); f.reset(); clearErrs(f);
    f.elements['id'].value = d.id;
    f.elements['material_id'].value = d.material_id;
    f.elements['proveedor_id'].value = d.proveedor_id;
    f.elements['precio'].value = String(d.precio).replace('.', ',');
    f.elements['unidad'].value = d.unidad;
    f.elements['preferido'].checked = String(d.preferido) === '1';
    el('gobk-tar-modal-title').textContent = 'Editar tarifa';
    el('gobk-tar-modal').classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkTarSubmit = function (e) {
    e.preventDefault();
    var f = el('gobk-tar-form'); clearErrs(f);
    gobPost(URL + '&action=gobk_tarifa_save', new FormData(f), function (j) {
      if (j && j.ok) { gobkTarClose(); refresh(); }
      else if (j && j.errors) paintErrs(f, j.errors);
    });
    return false;
  };
  window.gobkTarDelete = function (id, name) {
    gobConfirm('Se eliminará la tarifa <strong>' + name + '</strong> y su historial de precios.', function () {
      gobPost(URL + '&action=gobk_tarifa_delete', { id: id }, function (j) { if (j && j.ok !== false) refresh(); });
    }, { title: '¿Eliminar tarifa?' });
  };

  // — Materiales —
  window.gobkMatClose = function () { el('gobk-mat-modal').classList.add('hidden'); };
  window.gobkMatNew = function () {
    var f = el('gobk-mat-form'); f.reset(); clearErrs(f); f.elements['id'].value = '';
    el('gobk-mat-modal-title').textContent = 'Nuevo material';
    el('gobk-mat-modal').classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkMatEdit = function (d) {
    var f = el('gobk-mat-form'); f.reset(); clearErrs(f);
    ['id','codigo','nombre','categoria','unidad'].forEach(function (k) { if (f.elements[k] && d[k] != null) f.elements[k].value = d[k]; });
    el('gobk-mat-modal-title').textContent = 'Editar material';
    el('gobk-mat-modal').classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkMatSubmit = function (e) {
    e.preventDefault();
    var f = el('gobk-mat-form'); clearErrs(f);
    gobPost(URL + '&action=gobk_mat_save', new FormData(f), function (j) {
      if (j && j.ok) { gobkMatClose(); if (window.htmx) htmx.ajax('GET', URL + '&tab=materiales', { target: '#main-content', swap: 'innerHTML' }); }
      else if (j && j.errors) paintErrs(f, j.errors);
    });
    return false;
  };
  window.gobkMatDelete = function (id, name) {
    gobConfirm('Se eliminará el material <strong>' + name + '</strong> del catálogo. Si tiene tarifas registradas se bloqueará el borrado.', function () {
      gobPost(URL + '&action=gobk_mat_delete', { id: id }, function (j) { if (j && j.ok !== false && window.htmx) htmx.ajax('GET', URL + '&tab=materiales', { target: '#main-content', swap: 'innerHTML' }); });
    }, { title: '¿Eliminar material?' });
  };

  // — Importación CSV masiva —
  window.gobkTarImportOpen = function () {
    var f = el('gobk-tar-import-form'); if (f) f.reset();
    el('gobk-tar-import-modal').classList.remove('hidden'); if (window.lucide) lucide.createIcons();
  };
  window.gobkTarImportClose = function () { el('gobk-tar-import-modal').classList.add('hidden'); };
  (function () {
    var fileInput = document.getElementById('gobk-tar-import-file');
    if (fileInput) fileInput.addEventListener('change', function () {
      var file = fileInput.files && fileInput.files[0];
      if (!file) return;
      var reader = new FileReader();
      reader.onload = function (e) { el('gobk-tar-import-contenido').value = String(e.target.result || ''); };
      reader.readAsText(file);
    });
  })();
  window.gobkTarImportSubmit = function (e) {
    e.preventDefault();
    gobPost(URL + '&action=gobk_tarifa_import', new FormData(el('gobk-tar-import-form')), function (j) {
      if (j && j.ok) { gobkTarImportClose(); refresh(); if (window.gobToast) gobToast(j.msg || 'Importación completada.', j.type || 'success'); }
      else if (window.gobToast) gobToast((j && j.msg) || 'No se pudo importar.', 'error');
    });
    return false;
  };

  // — Selección múltiple: incremento masivo de precio —
  window.gobkTarBulkApply = function () {
    var ids = gobSelectedIds();
    if (!ids.length) { gobToast('Selecciona al menos una tarifa.', 'error'); return; }
    var modo  = el('gobk-tar-bulk-modo').value;
    var valor = el('gobk-tar-bulk-valor').value;
    if (!valor) { gobToast('Indica el valor del incremento.', 'error'); return; }
    gobConfirm('Se aplicará ' + (modo === 'fijo' ? (valor + ' € fijos' ) : (valor + ' %')) + ' a <strong>' + ids.length + '</strong> tarifa(s) seleccionadas.', function () {
      gobPost(URL + '&action=gobk_tarifa_bulk', { ids: ids, modo: modo, valor: valor }, function (j) {
        if (j && j.ok !== false) { refresh(); if (window.gobToast) gobToast(j.msg || 'Tarifas actualizadas.', j.type || 'success'); }
        else if (window.gobToast) gobToast((j && j.msg) || 'No se pudo aplicar el incremento.', 'error');
      });
    }, { title: '¿Aplicar incremento masivo?' });
  };
})();
</script>
