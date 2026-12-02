<?php
/**
 * CORECONS · D6 Compras — TARIFAS DE MATERIALES.
 * ⭐ Es la FUENTE VIVA del motor de presupuestos: go_precio_material() consulta
 * primero estas tarifas (la preferida gana; si no, la más barata actualizada en
 * los últimos 12 meses). Pestaña «Tarifas»: tarifa vigente por material×proveedor
 * con variación % vs precio anterior (flecha ↑↓ desde go_tarifa_historial),
 * UPSERT en modal (tarifa_save: si cambia el precio registra historial y si sube
 * >5% dispara go_notify). Pestaña «Materiales»: catálogo go_materiales (código
 * único, categoría, unidad) con CRUD en modal (mat_save/mat_delete).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/export.php';
go_require('ver');

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';
$tab     = (string)($_GET['tab'] ?? 'tarifas');
if (!in_array($tab, ['tarifas', 'materiales'], true)) $tab = 'tarifas';

$urlFn = fn(array $over = [], array $remove = []) => go_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$provs = $pdo->query("SELECT id, nombre FROM go_proveedores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$mats  = $pdo->query("SELECT id, " . go_sql_concat($pdo, 'codigo', "' · '", 'nombre') . " FROM go_materiales ORDER BY codigo")->fetchAll(PDO::FETCH_KEY_PAIR);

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
if (isset(go_categorias_material()[$cat])) {
    $where .= ' AND m.categoria = ?'; $params[] = $cat;
    $chips[] = ['k' => 'cat', 'label' => 'Categoría: ' . go_categorias_material()[$cat]['label']];
}

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = go_sort('material', 'asc');
$sortMap = ['material' => 'm.nombre', 'proveedor' => 'p.nombre', 'precio' => 't.precio',
            'categoria' => 'm.categoria', 'fecha' => 't.fecha_actualizacion'];
$orderBy = ($sortMap[$sortCol] ?? 'm.nombre') . ' ' . $sortDir;
$perPage = go_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM go_tarifas t JOIN go_materiales m ON m.id = t.material_id JOIN go_proveedores p ON p.id = t.proveedor_id WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = go_paginate($total, $perPage);
$st = $pdo->prepare("SELECT t.*, m.codigo, m.nombre AS material, m.categoria, m.unidad AS mat_unidad, p.nombre AS proveedor,
                            (SELECT h.precio_anterior FROM go_tarifa_historial h WHERE h.tarifa_id = t.id ORDER BY h.id DESC LIMIT 1) AS precio_prev
                       FROM go_tarifas t
                       JOIN go_materiales m ON m.id = t.material_id
                       JOIN go_proveedores p ON p.id = t.proveedor_id
                      WHERE $where ORDER BY $orderBy, t.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kTarifas = (int)$pdo->query("SELECT COUNT(*) FROM go_tarifas")->fetchColumn();
$kMats    = (int)$pdo->query("SELECT COUNT(*) FROM go_materiales")->fetchColumn();
$kPref    = (int)$pdo->query("SELECT COUNT(*) FROM go_tarifas WHERE preferido = 1")->fetchColumn();
$kSubidas = (int)$pdo->query("SELECT COUNT(*) FROM go_tarifa_historial WHERE precio_anterior > 0 AND precio_nuevo > precio_anterior * 1.05 AND date(fecha) >= " . go_sql_date_add_days($pdo, -90) . "")->fetchColumn();

ob_start(); ?>
<div id="go-tar-region" data-url="<?= s($urlFn()) ?>">
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 mb-4">
    <?php
    $coreKpis = [
        ['id' => 'tarifas_vigentes', 'label' => 'Tarifas vigentes', 'value' => (string)$kTarifas, 'tone' => 'neutral'],
        ['id' => 'materiales_catalogo', 'label' => 'Materiales en catálogo', 'value' => (string)$kMats, 'tone' => 'neutral'],
        ['id' => 'proveedores_preferidos', 'label' => 'Proveedores preferidos', 'value' => (string)$kPref, 'hint' => 'materiales con preferido fijado', 'tone' => 'neutral'],
        ['id' => 'subidas_tarifa_90_dias', 'label' => 'Subidas >5% (90 días)', 'value' => (string)$kSubidas, 'tone' => $kSubidas > 0 ? 'warning' : 'neutral', 'emphasis' => $kSubidas > 0],
    ];
    foreach ($coreKpis as $coreKpiCard) {
        $coreKpiCard['surface'] = true;
        $coreKpiCard['density'] = 'compact';
        include __DIR__ . '/../../../views/partials/core_kpi_card.php';
    }
    unset($coreKpiCard, $coreKpis);
    ?>
  </div>

  <?= go_chips($chips, $urlFn, '#go-tar-region', 'router.php?view=obras_tarifas') ?>

  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= go_th('material', 'Material', $sortCol, $sortDir, $urlFn, '#go-tar-region') ?>
        <?= go_th('categoria', 'Categoría', $sortCol, $sortDir, $urlFn, '#go-tar-region') ?>
        <?= go_th('proveedor', 'Proveedor', $sortCol, $sortDir, $urlFn, '#go-tar-region') ?>
        <?= go_th('precio', 'Precio', $sortCol, $sortDir, $urlFn, '#go-tar-region') ?>
        <?= go_th_plain('Variación', 'right') ?>
        <?= go_th_plain('Preferido') ?>
        <?= go_th('fecha', 'Actualizada', $sortCol, $sortDir, $urlFn, '#go-tar-region') ?>
        <?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo go_empty(8, 'No hay tarifas que coincidan con los filtros.', 'tags'); ?>
        <?php foreach ($rows as $r):
            $prev = $r['precio_prev'] !== null ? (float)$r['precio_prev'] : null;
            $var  = ($prev !== null && $prev > 0) ? (((float)$r['precio'] - $prev) / $prev) * 100 : null;
            $json = s(json_encode(['id' => $r['id'], 'material_id' => $r['material_id'], 'proveedor_id' => $r['proveedor_id'],
                                   'precio' => $r['precio'], 'unidad' => $r['unidad'], 'preferido' => $r['preferido']], JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20">
          <td class="px-3 py-2"><span class="font-semibold"><?= s((string)$r['material']) ?></span><span class="block text-[11px] text-secondary"><?= s((string)$r['codigo']) ?> · <?= s(go_unidades()[$r['unidad']]['label'] ?? $r['unidad']) ?></span></td>
          <td class="px-3 py-2"><?= go_badge(go_categorias_material(), $r['categoria']) ?></td>
          <td class="px-3 py-2 text-[12.5px]"><a href="router.php?view=obras_proveedor_detalle&id=<?= (int)$r['proveedor_id'] ?>" hx-get="router.php?view=obras_proveedor_detalle&id=<?= (int)$r['proveedor_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="text" class="hover:underline"><?= s((string)$r['proveedor']) ?></a></td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= go_money((float)$r['precio']) ?></td>
          <td class="px-3 py-2 text-right">
            <?php if ($var === null): ?><span class="text-secondary text-[11px]">—</span>
            <?php elseif ($var > 0): ?><span data-ds-accent="<?= $var > 5 ? 'danger' : 'warning' ?>" data-ds-accent-role="text" class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold" title="Precio anterior: <?= s(go_money($prev)) ?>"><i data-lucide="arrow-up-right" class="w-3 h-3"></i><?= go_pct($var, 1) ?></span>
            <?php elseif ($var < 0): ?><span data-ds-accent="success" data-ds-accent-role="text" class="inline-flex items-center gap-0.5 text-[11.5px] font-semibold" title="Precio anterior: <?= s(go_money($prev)) ?>"><i data-lucide="arrow-down-right" class="w-3 h-3"></i><?= go_pct(abs($var), 1) ?></span>
            <?php else: ?><span class="text-secondary text-[11px]">0%</span><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= (int)$r['preferido'] === 1 ? '<span class="' . s(ui_badge_classes('warning', 'soft', 'sm')) . ' inline-flex items-center gap-1"><i data-lucide="star" class="w-3 h-3"></i>Sí</span>' : '<span class="text-secondary text-[11px]">—</span>' ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_date_es(substr((string)$r['fecha_actualizacion'], 0, 10))) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="router.php?view=obras_comparador&mat=<?= (int)$r['material_id'] ?>" hx-get="router.php?view=obras_comparador&mat=<?= (int)$r['material_id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" aria-label="Comparar proveedores" title="Comparar proveedores" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="scale" class="w-3.5 h-3.5"></i></a>
            <button type="button" aria-label="Editar tarifa" onclick='goTarEdit(<?= $json ?>)' title="Editar tarifa" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar tarifa" onclick="goTarDelete(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)$r['material'] . ' × ' . (string)$r['proveedor'])) ?>')" title="Eliminar" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= go_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#go-tar-region', 'tarifas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="crm_gestion_obras" x-data>
  <?= go_flash_toast($flash) ?><?= go_saved_toast() ?>
  <?= go_page_header('tags', 'Tarifas de materiales', 'Tarifa vigente por material × proveedor, con histórico de variación',
        go_export_menu('router.php?view=obras_tarifas&action=tarifa_export', ['q' => $q, 'prov' => $prov, 'cat' => $cat])
        . '<button type="button" onclick="goMatNew()" class="' . s(ui_button_classes('secondary', 'sm')) . '"><i data-lucide="package-plus" class="w-3.5 h-3.5"></i>Nuevo material</button>'
        . '<button type="button" onclick="goTarNew()" class="' . s(ui_button_classes('primary', 'sm')) . '"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nueva tarifa</button>') ?>

  <div data-ds-tone="info" class="flex items-start gap-2.5 rounded-xl px-4 py-3 mb-4">
    <i data-lucide="sparkles" data-ds-accent="info" data-ds-accent-role="text" class="w-4 h-4 mt-0.5 shrink-0"></i>
    <p class="text-[12.5px] leading-snug"><strong>Fuente viva del motor de Presupuestos IA.</strong>
      Cada partida de material se consolida contra estas tarifas: gana la del proveedor <strong>preferido</strong>
      y, si no hay preferido, la <strong>más barata actualizada en los últimos 12 meses</strong>.
      Si un precio sube más de un <strong>5%</strong> al guardarlo se genera una notificación de alerta y el cambio queda en el historial.</p>
  </div>

  <?= go_tabs([
      'tarifas'    => ['label' => 'Tarifas',    'url' => 'router.php?view=obras_tarifas&tab=tarifas',    'icon' => 'tags',    'count' => $kTarifas],
      'materiales' => ['label' => 'Materiales', 'url' => 'router.php?view=obras_tarifas&tab=materiales', 'icon' => 'package', 'count' => $kMats],
  ], $tab, '#main-content') ?>

  <?php if ($tab === 'tarifas'): ?>
  <form hx-get="router.php?view=obras_tarifas" hx-target="#go-tar-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <div class="relative min-w-[260px]">
      <i data-lucide="search" data-ds-accent="neutral" data-ds-accent-role="text" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
      <input type="search" name="q" value="<?= s($q) ?>" placeholder="Buscar material, código o proveedor…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> pl-10 pr-3" style="padding-left:38px">
    </div>
    <select name="prov" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los proveedores</option>
      <?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>" <?= $prov === (int)$k ? 'selected' : '' ?>><?= s($lbl) ?></option><?php endforeach; ?>
    </select>
    <select name="cat" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todas las categorías</option>
      <?php foreach (go_categorias_material() as $k => $v): ?><option value="<?= s($k) ?>" <?= $cat === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <?php else:
      $matRows = $pdo->query("SELECT m.*, (SELECT COUNT(*) FROM go_tarifas t WHERE t.material_id = m.id) AS n_tarifas,
                                     (SELECT MIN(t.precio) FROM go_tarifas t WHERE t.material_id = m.id AND t.precio > 0) AS mejor_precio
                                FROM go_materiales m ORDER BY m.codigo")->fetchAll(); ?>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-neutral/30 border-b border-secondary/10"><tr>
        <?= go_th_plain('Código') ?><?= go_th_plain('Material') ?><?= go_th_plain('Categoría') ?><?= go_th_plain('Unidad') ?><?= go_th_plain('Tarifas', 'right') ?><?= go_th_plain('Mejor precio', 'right') ?><?= go_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$matRows) echo go_empty(7, 'No hay materiales en el catálogo.', 'package'); ?>
        <?php foreach ($matRows as $m): $jm = s(json_encode($m, JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-secondary/5 hover:bg-neutral/20">
          <td class="px-3 py-2 font-mono text-[12px] font-semibold text-secondary"><?= s((string)$m['codigo']) ?></td>
          <td class="px-3 py-2 font-semibold"><?= s((string)$m['nombre']) ?></td>
          <td class="px-3 py-2"><?= go_badge(go_categorias_material(), $m['categoria']) ?></td>
          <td class="px-3 py-2 text-secondary text-[12px]"><?= s(go_unidades()[$m['unidad']]['label'] ?? $m['unidad']) ?></td>
          <td class="px-3 py-2 text-right tabular-nums"><?= (int)$m['n_tarifas'] ?></td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums"><?= $m['mejor_precio'] !== null ? go_money((float)$m['mejor_precio']) : '—' ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="router.php?view=obras_comparador&mat=<?= (int)$m['id'] ?>" hx-get="router.php?view=obras_comparador&mat=<?= (int)$m['id'] ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" aria-label="Comparar proveedores" title="Comparar proveedores" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="scale" class="w-3.5 h-3.5"></i></a>
            <button type="button" aria-label="Editar material" onclick='goMatEdit(<?= $jm ?>)' title="Editar" class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" aria-label="Eliminar material" onclick="goMatDelete(<?= (int)$m['id'] ?>, '<?= s(addslashes((string)$m['nombre'])) ?>')" title="Eliminar" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <?php endif; ?>

  <!-- Modal tarifa (UPSERT material × proveedor) -->
  <div id="go-tar-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="go-tar-modal-title" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="go-tar-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="go-tar-form" class="core-pines-modal__form" onsubmit="return goTarSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="go-tar-modal-title" class="core-pines-modal__title">Nueva tarifa</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar tarifa" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div class="md:col-span-2"><?= go_label('Material', true) ?><select name="material_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Elegir material —</option><?php foreach ($mats as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="material_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= go_label('Proveedor', true) ?><select name="proveedor_id" class="<?= s(ui_field_classes('select', 'sm')) ?>"><option value="">— Elegir proveedor —</option><?php foreach ($provs as $k => $lbl): ?><option value="<?= (int)$k ?>"><?= s($lbl) ?></option><?php endforeach; ?></select><p data-err="proveedor_id" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Precio (€)', true) ?><input name="precio" inputmode="decimal" placeholder="0,00" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="precio" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Unidad') ?><select name="unidad" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (go_unidades() as $k => $v): ?><option value="<?= s($k) ?>" <?= $k === 'ud' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><label class="inline-flex items-center gap-2 text-[12.5px] text-secondary"><input type="checkbox" name="preferido" value="1" class="<?= s(ui_field_classes('choice', 'sm', 'auto')) ?>"> Proveedor preferido para este material (exclusivo: desmarca al resto)</label></div>
        </div>
        <p data-ds-tone="info" class="text-[11px] mt-3 flex items-center gap-1"><i data-lucide="info" data-ds-accent="info" data-ds-accent-role="text" class="w-3 h-3"></i>Si el precio cambia se guarda en el historial; una subida &gt;5% genera alerta.</p>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>

  <!-- Modal material -->
  <div id="go-mat-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" aria-labelledby="go-mat-modal-title" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="go-mat-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="go-mat-form" class="core-pines-modal__form" onsubmit="return goMatSubmit(event)">
        <input type="hidden" name="id">
        <header class="core-pines-modal__header">
          <h3 id="go-mat-modal-title" class="core-pines-modal__title">Nuevo material</h3>
          <button type="button" data-core-pines-modal-close="1" aria-label="Cerrar material" class="core-pines-modal__close"><i data-lucide="x" class="w-4 h-4"></i></button>
        </header>
        <div class="core-pines-modal__body grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= go_label('Código', true) ?><input name="codigo" placeholder="MAT-019" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="codigo" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div><?= go_label('Unidad') ?><select name="unidad" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (go_unidades() as $k => $v): ?><option value="<?= s($k) ?>" <?= $k === 'ud' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div class="md:col-span-2"><?= go_label('Nombre', true) ?><input name="nombre" class="<?= s(ui_field_classes('text', 'sm')) ?>"><p data-err="nombre" data-ds-accent="danger" data-ds-accent-role="text" class="text-[11px] mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= go_label('Categoría') ?><select name="categoria" class="<?= s(ui_field_classes('select', 'sm')) ?>"><?php foreach (go_categorias_material() as $k => $v): ?><option value="<?= s($k) ?>" <?= $k === 'general' ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
        </div>
        <footer class="core-pines-modal__footer">
          <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?> core-pines-modal__secondary-action">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> core-pines-modal__primary-action">Guardar</button>
        </footer>
      </form>
    </section></div>
  </div>
</div>
<?= go_shared_js() ?>
<script data-fragment-script="go-tar">
(function () {
  if (window.__goTarInit) return; window.__goTarInit = true;
  var URL = 'router.php?view=obras_tarifas';
  function el(id) { return document.getElementById(id); }
  function clearErrs(f) { f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function paintErrs(f, errors) {
    Object.keys(errors || {}).forEach(function (k) {
      var p = f.querySelector('[data-err="' + k + '"]'); if (p) { p.textContent = errors[k]; p.classList.remove('hidden'); }
    });
  }
  function refresh() {
    var region = document.getElementById('go-tar-region');
    if (region) { goReload('#go-tar-region'); }
    else if (window.htmx) { htmx.ajax('GET', URL + '&tab=materiales', { target: '#main-content', swap: 'innerHTML' }); }
  }

  // — Tarifas —
  window.goTarClose = function () { window.CorePines.closeModal(el('go-tar-modal')); };
  window.goTarNew = function () {
    var f = el('go-tar-form'); f.reset(); clearErrs(f); f.elements['id'].value = '';
    f.elements['material_id'].disabled = false; f.elements['proveedor_id'].disabled = false;
    el('go-tar-modal-title').textContent = 'Nueva tarifa';
    window.CorePines.openModal(el('go-tar-modal'), { initialFocus: '[name="material_id"]' }); if (window.lucide) lucide.createIcons();
  };
  window.goTarEdit = function (d) {
    var f = el('go-tar-form'); f.reset(); clearErrs(f);
    f.elements['id'].value = d.id;
    f.elements['material_id'].value = d.material_id;
    f.elements['proveedor_id'].value = d.proveedor_id;
    f.elements['precio'].value = String(d.precio).replace('.', ',');
    f.elements['unidad'].value = d.unidad;
    f.elements['preferido'].checked = String(d.preferido) === '1';
    el('go-tar-modal-title').textContent = 'Editar tarifa';
    window.CorePines.openModal(el('go-tar-modal'), { initialFocus: '[name="precio"]' }); if (window.lucide) lucide.createIcons();
  };
  window.goTarSubmit = function (e) {
    e.preventDefault();
    var f = el('go-tar-form'); clearErrs(f);
    goPost(URL + '&action=tarifa_save', new FormData(f), function (j) {
      if (j && j.ok) { goTarClose(); refresh(); }
      else if (j && j.errors) paintErrs(f, j.errors);
    });
    return false;
  };
  window.goTarDelete = function (id, name) {
    goConfirm('Se eliminará la tarifa <strong>' + name + '</strong> y su historial de precios.', function () {
      goPost(URL + '&action=tarifa_delete', { id: id }, function (j) { if (j && j.ok !== false) refresh(); });
    }, { title: '¿Eliminar tarifa?' });
  };

  // — Materiales —
  window.goMatClose = function () { window.CorePines.closeModal(el('go-mat-modal')); };
  window.goMatNew = function () {
    var f = el('go-mat-form'); f.reset(); clearErrs(f); f.elements['id'].value = '';
    el('go-mat-modal-title').textContent = 'Nuevo material';
    window.CorePines.openModal(el('go-mat-modal'), { initialFocus: '[name="codigo"]' }); if (window.lucide) lucide.createIcons();
  };
  window.goMatEdit = function (d) {
    var f = el('go-mat-form'); f.reset(); clearErrs(f);
    ['id','codigo','nombre','categoria','unidad'].forEach(function (k) { if (f.elements[k] && d[k] != null) f.elements[k].value = d[k]; });
    el('go-mat-modal-title').textContent = 'Editar material';
    window.CorePines.openModal(el('go-mat-modal'), { initialFocus: '[name="codigo"]' }); if (window.lucide) lucide.createIcons();
  };
  window.goMatSubmit = function (e) {
    e.preventDefault();
    var f = el('go-mat-form'); clearErrs(f);
    goPost(URL + '&action=mat_save', new FormData(f), function (j) {
      if (j && j.ok) { goMatClose(); if (window.htmx) htmx.ajax('GET', URL + '&tab=materiales', { target: '#main-content', swap: 'innerHTML' }); }
      else if (j && j.errors) paintErrs(f, j.errors);
    });
    return false;
  };
  window.goMatDelete = function (id, name) {
    goConfirm('Se eliminará el material <strong>' + name + '</strong> del catálogo. Si tiene tarifas registradas se bloqueará el borrado.', function () {
      goPost(URL + '&action=mat_delete', { id: id }, function (j) { if (j && j.ok !== false && window.htmx) htmx.ajax('GET', URL + '&tab=materiales', { target: '#main-content', swap: 'innerHTML' }); });
    }, { title: '¿Eliminar material?' });
  };
})();
</script>
