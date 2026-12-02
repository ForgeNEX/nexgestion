<?php
/**
 * NEX Obras · gob_rrhh — FICHAJES de horas.
 * Registro de horas por trabajador y obra/partida con tipo normal/extra. Al
 * guardar (fich_save) el fichaje imputa mano de obra al libro de costes de la
 * obra (gob_coste_add: horas × coste/hora del trabajador, con prioridad del
 * override individual). Calcula horas extra (>8h/día) y nocturnas (22-06h, si
 * se informan horas de inicio/fin). Si el fichaje viene "desde app móvil" con
 * geolocalización, el guardado valida la distancia a la obra (radio
 * configurable, gob_setting gob_rrhh_radio_fichaje_m) y GUARDA la distancia en
 * gob_fichajes.dist_obra_m, de modo que el listado muestra un chip
 * «En obra / Fuera» por fichaje (columna Ubicación), hay KPI de verificados y
 * filtro dentro/fuera de radio. Listado con filtros en vivo (trabajador / obra
 * / fecha / ubicación), KPIs, orden, paginación y export.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../lib.php';
gob_require('ver');
gobh_ensure_schema($pdo);

$flash   = $module_action_result ?? null;
$partial = ($_GET['partial'] ?? '') === 'table';

$urlFn = fn(array $over = [], array $remove = []) => gob_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

$trabOpts = $pdo->query("SELECT id, nombre FROM gob_trabajadores ORDER BY nombre")->fetchAll(PDO::FETCH_KEY_PAIR);
$obraOpts = gob_obras_options(false); // [] si el módulo Obras no está
$hasObras = gob_table_exists($pdo, 'gob_obras'); // degradación: módulo Obras opcional
$joinObras = $hasObras ? ' LEFT JOIN gob_obras o ON o.id = f.obra_id' : '';
$selObras  = $hasObras ? ', o.numero AS obra_num, o.nombre AS obra_nombre' : ', NULL AS obra_num, NULL AS obra_nombre';

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$trab = (int)($_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND f.trabajador_id = ?'; $params[] = $trab; $chips[] = ['k' => 'trab', 'label' => 'Trabajador: ' . ($trabOpts[$trab] ?? ('#' . $trab))]; }
$obra = (int)($_GET['obra'] ?? 0);
if ($obra > 0) { $where .= ' AND f.obra_id = ?'; $params[] = $obra; $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . ($obraOpts[$obra] ?? ('#' . $obra))]; }
$tipo = (string)($_GET['tipo'] ?? '');
if (isset(gobh_tipos_fichaje()[$tipo])) { $where .= ' AND f.tipo = ?'; $params[] = $tipo; $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . gobh_tipos_fichaje()[$tipo]['label']]; }
$desde = (string)($_GET['desde'] ?? '');
if ($desde !== '') { $where .= ' AND date(f.fecha) >= date(?)'; $params[] = $desde; $chips[] = ['k' => 'desde', 'label' => 'Desde: ' . gob_date_es($desde)]; }
$hasta = (string)($_GET['hasta'] ?? '');
if ($hasta !== '') { $where .= ' AND date(f.fecha) <= date(?)'; $params[] = $hasta; $chips[] = ['k' => 'hasta', 'label' => 'Hasta: ' . gob_date_es($hasta)]; }

// ── Verificación por geolocalización (¿estaba el trabajador en la obra?) ─────
// La distancia se calcula y GUARDA al fichar (gob_fichajes.dist_obra_m); aquí
// solo se filtra/pinta. El radio admitido es el ajuste gob_rrhh_radio_fichaje_m.
$radioM   = gobh_radio_fichaje_m();
$obrasGeo = gobh_obras_geo_map($pdo);   // [] si el módulo Obras no está instalado
$geoF = (string)($_GET['geo'] ?? '');
if ($geoF === 'fuera')      { $where .= ' AND f.dist_obra_m IS NOT NULL AND f.dist_obra_m > ?'; $params[] = $radioM; $chips[] = ['k' => 'geo', 'label' => 'Fuera de radio']; }
elseif ($geoF === 'dentro') { $where .= ' AND f.dist_obra_m IS NOT NULL AND f.dist_obra_m <= ?'; $params[] = $radioM; $chips[] = ['k' => 'geo', 'label' => 'Verificados en obra']; }
elseif ($geoF !== '')       { $geoF = ''; }

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('fecha', 'desc');
$sortMap = ['fecha' => 'f.fecha', 'trabajador' => 't.nombre', 'obra' => ($hasObras ? 'o.numero' : 'f.obra_id'), 'horas' => 'f.horas', 'tipo' => 'f.tipo'];
$orderBy = ($sortMap[$sortCol] ?? 'f.fecha') . ' ' . $sortDir;
$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_fichajes f LEFT JOIN gob_trabajadores t ON t.id=f.trabajador_id$joinObras WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT f.*, t.nombre AS trab_nombre, t.coste_hora$selObras
                       FROM gob_fichajes f
                       LEFT JOIN gob_trabajadores t ON t.id = f.trabajador_id$joinObras
                      WHERE $where ORDER BY $orderBy, f.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs (sobre el filtro actual) ────────────────────────────────────────────
$stK = $pdo->prepare("SELECT COALESCE(SUM(f.horas),0) AS h, COALESCE(SUM(CASE WHEN f.tipo='extra' THEN f.horas ELSE 0 END),0) AS he,
                             COALESCE(SUM(f.horas_extra),0) AS hex, COALESCE(SUM(f.horas_nocturnas),0) AS hn,
                             COALESCE(SUM(f.horas * COALESCE(t.coste_hora,0)),0) AS coste
                        FROM gob_fichajes f LEFT JOIN gob_trabajadores t ON t.id=f.trabajador_id$joinObras WHERE $where");
$stK->execute($params);
$k = $stK->fetch();

// Fichajes verificados / fuera de radio (sobre el MISMO filtro que la tabla)
$stG = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN f.dist_obra_m IS NOT NULL AND f.dist_obra_m <= ? THEN 1 ELSE 0 END),0) AS dentro,
                             COALESCE(SUM(CASE WHEN f.dist_obra_m IS NOT NULL AND f.dist_obra_m >  ? THEN 1 ELSE 0 END),0) AS fuera
                        FROM gob_fichajes f LEFT JOIN gob_trabajadores t ON t.id=f.trabajador_id$joinObras WHERE $where");
$stG->execute(array_merge([$radioM, $radioM], $params));
$kGeo = $stG->fetch() ?: ['dentro' => 0, 'fuera' => 0];

ob_start(); ?>
<div id="gobh-fich-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobh-guide-kpis"><?= gob_kpis([
      ['label' => 'Fichajes (filtro)', 'value' => $total, 'color' => 'indigo', 'icon' => 'clock'],
      ['label' => 'Horas totales',     'value' => number_format((float)$k['h'], 1, ',', '.') . ' h', 'color' => 'blue', 'icon' => 'timer'],
      ['label' => 'Extra / nocturnas', 'value' => number_format((float)$k['hex'], 1, ',', '.') . ' / ' . number_format((float)$k['hn'], 1, ',', '.') . ' h', 'color' => 'orange', 'icon' => 'zap'],
      ['label' => 'Coste mano de obra', 'value' => gob_money((float)$k['coste']), 'color' => 'emerald', 'icon' => 'euro'],
      ['label' => 'Verificados en obra', 'value' => (int)$kGeo['dentro'] . ' / ' . ((int)$kGeo['dentro'] + (int)$kGeo['fuera']),
       'color' => (int)$kGeo['fuera'] > 0 ? 'rose' : 'emerald', 'icon' => 'map-pin-check',
       'sub' => (int)$kGeo['fuera'] > 0 ? (int)$kGeo['fuera'] . ' fuera del radio de ' . number_format($radioM, 0, ',', '.') . ' m' : 'Radio ' . number_format($radioM, 0, ',', '.') . ' m',
       'url' => (int)$kGeo['fuera'] > 0 ? $urlFn(['geo' => 'fuera', 'p' => 1]) : null],
  ], '#gobh-fich-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobh-fich-region', 'router.php?view=gobh_fichajes') ?>

  <div id="gobh-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#gobh-fich-region') ?>
        <?= gob_th('trabajador', 'Trabajador', $sortCol, $sortDir, $urlFn, '#gobh-fich-region') ?>
        <?= gob_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#gobh-fich-region') ?>
        <?= gob_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#gobh-fich-region') ?>
        <?= gob_th('horas', 'Horas', $sortCol, $sortDir, $urlFn, '#gobh-fich-region') ?>
        <?= gob_th_plain('Extra / noct.', 'right') ?>
        <?= gob_th_plain('Coste imputado', 'right') ?>
        <?= gob_th_plain('Ubicación') ?>
        <?= gob_th_plain('Origen') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(10, 'No hay fichajes que coincidan con los filtros.', 'clock'); ?>
        <?php foreach ($rows as $r):
            $costeHoraEfectivo = gobh_coste_hora_trabajador($pdo, (int)$r['trabajador_id'], (float)($r['coste_hora'] ?? 0));
            $coste = round((float)$r['horas'] * $costeHoraEfectivo, 2);
            $json  = s(json_encode($r, JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(gob_date_es($r['fecha'])) ?><?php if (!empty($r['desde_app'])): ?><span class="block text-[10px] text-indigo-500" title="Enviado desde la app móvil"><i data-lucide="smartphone" class="w-3 h-3 inline"></i> app</span><?php endif; ?></td>
          <td class="px-3 py-2"><span class="inline-flex items-center gap-2"><?= gob_avatar((string)($r['trab_nombre'] ?? '?'), 'w-6 h-6') ?><span class="font-medium"><?= s((string)($r['trab_nombre'] ?? '—')) ?></span></span></td>
          <td class="px-3 py-2"><span class="font-semibold text-indigo-700"><?= s((string)($r['obra_num'] ?? ($r['obra_id'] ? '#' . $r['obra_id'] : '— sin obra —'))) ?></span><div class="text-[11px] text-secondary truncate max-w-[180px]"><?= s((string)($r['obra_nombre'] ?? '')) ?></div></td>
          <td class="px-3 py-2"><?= gob_badge(gobh_tipos_fichaje(), $r['tipo']) ?></td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= number_format((float)$r['horas'], 2, ',', '.') ?> h</td>
          <td class="px-3 py-2 text-right tabular-nums text-[11.5px]">
            <?php if ((float)($r['horas_extra'] ?? 0) > 0): ?><span class="text-orange-600 font-semibold"><?= number_format((float)$r['horas_extra'], 2, ',', '.') ?>h</span><?php else: ?><span class="text-secondary">—</span><?php endif; ?>
            /
            <?php if ((float)($r['horas_nocturnas'] ?? 0) > 0): ?><span class="text-indigo-600 font-semibold"><?= number_format((float)$r['horas_nocturnas'], 2, ',', '.') ?>h</span><?php else: ?><span class="text-secondary">—</span><?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right tabular-nums"><?= gob_money($coste) ?></td>
          <td class="px-3 py-2"><?= gobh_geo_chip(gobh_fichaje_geo_estado($r, $obrasGeo, $radioM)) ?></td>
          <td class="px-3 py-2"><?php if ($r['origen'] === 'parte'): ?><span class="inline-flex items-center gap-1 text-[11px] text-indigo-600" title="Generado al validar un parte"><i data-lucide="clipboard-check" class="w-3.5 h-3.5"></i>Parte</span><?php else: ?><span class="text-secondary text-[11px]">Manual</span><?php endif; ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" onclick='gobhFichEdit(<?= $json ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick="gobhFichDelete(<?= (int)$r['id'] ?>)" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobh-fich-region', 'fichajes') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_rrhh" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('clock', 'Fichajes de horas', 'Horas por trabajador y obra; cada fichaje imputa mano de obra al coste real de la obra',
        '<span id="gobh-guide-export">' . gob_export_menu('router.php?view=gobh_fichajes&action=gobh_fich_export', ['trab' => $trab, 'obra' => $obra, 'tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta, 'geo' => $geoF]) . '</span>'
        . '<button type="button" id="gobh-guide-nuevo" onclick="gobhFichNew()" class="' . htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo fichaje</button>'
        . gobh_guide_button('fichajes')) ?>

  <form id="gobh-guide-filtros" hx-get="router.php?view=gobh_fichajes" hx-target="#gobh-fich-region" hx-swap="outerHTML"
        hx-trigger="submit, change" class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="partial" value="table">
    <select name="trab" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todos los trabajadores</option>
      <?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>" <?= $trab === (int)$tid ? 'selected' : '' ?>><?= s($tn) ?></option><?php endforeach; ?>
    </select>
    <select name="obra" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="0">Todas las obras</option>
      <?php foreach ($obraOpts as $oid => $on): ?><option value="<?= (int)$oid ?>" <?= $obra === (int)$oid ? 'selected' : '' ?>><?= s($on) ?></option><?php endforeach; ?>
    </select>
    <select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los tipos</option>
      <?php foreach (gobh_tipos_fichaje() as $kk => $v): ?><option value="<?= s($kk) ?>" <?= $tipo === $kk ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
    <select name="geo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>" title="Verificación por geolocalización contra la obra">
      <option value="">Ubicación: todas</option>
      <option value="dentro" <?= $geoF === 'dentro' ? 'selected' : '' ?>>Verificados en obra</option>
      <option value="fuera" <?= $geoF === 'fuera' ? 'selected' : '' ?>>Fuera del radio</option>
    </select>
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-1">Desde <input type="date" name="desde" value="<?= s($desde) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>"></label>
    <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-1">Hasta <input type="date" name="hasta" value="<?= s($hasta) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>"></label>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de fichaje -->
  <!-- Visibilidad por UN SOLO mecanismo (style.display): mezclar la clase
       `hidden` con la utilidad `flex` deja el modal a merced del orden del
       Tailwind compilado (mismo fix ya aplicado en Ausencias y PRL). -->
  <div id="gobh-fich-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobh-fich-form" class="p-5" onsubmit="return gobhFichSubmit(event)">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobh-fich-modal-title" class="text-[15px] font-bold text-slate-900">Nuevo fichaje</h3>
          <button type="button" onclick="gobhFichClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= gob_label('Trabajador', true) ?><select name="trabajador_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Obra') ?><select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— sin obra —</option><?php foreach ($obraOpts as $oid => $on): ?><option value="<?= (int)$oid ?>"><?= s($on) ?></option><?php endforeach; ?></select><p data-err="obra_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="fecha" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Horas', true) ?><input name="horas" inputmode="decimal" placeholder="8,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="horas" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Tipo') ?><select name="tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobh_tipos_fichaje() as $kk => $v): ?><option value="<?= s($kk) ?>"><?= s($v['label']) ?></option><?php endforeach; ?></select></div>
          <div><?= gob_label('Partida (id opcional)') ?><input name="partida_id" inputmode="numeric" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Hora inicio (opcional)') ?><input name="hora_inicio" type="time" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Hora fin (opcional)') ?><input name="hora_fin" type="time" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
        </div>
        <p class="text-[11px] text-slate-400 mt-2 flex items-center gap-1"><i data-lucide="moon" class="w-3 h-3"></i>Con hora inicio/fin se calculan las horas nocturnas (22:00-06:00); las horas extra (&gt;8h/día del trabajador) se calculan siempre.</p>
        <div class="mt-3 border-t border-slate-100 pt-3">
          <label class="inline-flex items-center gap-2 text-[12.5px] text-slate-600"><input type="checkbox" name="desde_app" value="1" id="gobh-fich-desde-app" class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>"> Fichaje desde app móvil (captura geolocalización)</label>
          <input type="hidden" name="lat"><input type="hidden" name="lng">
          <p id="gobh-fich-geo-status" class="text-[11px] text-slate-400 mt-1 hidden"></p>
          <p data-err="lat" class="text-[11px] text-red-600 mt-1 hidden"></p>
        </div>
        <p class="text-[11px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="calculator" class="w-3 h-3"></i>Al guardar se imputa mano de obra a la obra: horas × coste/hora del trabajador (override individual si existe).</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhFichClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar fichaje</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobh-guide-steps-fichajes">
window.gobhGuideSteps = window.gobhGuideSteps || {};
window.gobhGuideSteps.fichajes = [
  { sel: null, title: 'Fichajes de horas', text: 'Registro de horas de cada trabajador en cada obra. Al guardar un fichaje se imputa automáticamente su coste de mano de obra al libro de costes de la obra (horas × coste/hora del trabajador).' },
  { sel: '#gobh-guide-kpis', title: 'Indicadores', text: 'Sobre el filtro actual: nº de fichajes, horas totales, horas extra/nocturnas, coste de mano de obra imputado y cuántos fichajes están «verificados en obra» por geolocalización. Haz clic en este último para ver solo los que quedaron fuera de radio.' },
  { sel: '#gobh-guide-filtros', title: 'Filtros', text: 'Filtra por trabajador, obra, tipo (normal/extra), rango de fechas y verificación de ubicación (dentro/fuera del radio configurado para la obra).' },
  { sel: '#gobh-guide-tabla', title: 'Listado de fichajes', text: 'Las horas extra son las que superan 8h/día del trabajador (se reparten proporcionalmente si tiene varios fichajes ese día); las nocturnas son las que caen entre las 22:00 y las 06:00 (solo se calculan si se informó hora de inicio y fin). La columna Ubicación muestra si el fichaje se hizo dentro o fuera del radio permitido de la obra; Origen indica si viene de un parte diario validado o de alta manual.' },
  { sel: '#gobh-guide-nuevo', title: 'Nuevo fichaje', text: 'Registra horas manualmente. Si marcas «Fichaje desde app móvil», el navegador pide tu ubicación y, al guardar, se comprueba la distancia a la obra frente al radio configurado en Configuración del módulo.' },
  { sel: '#gobh-guide-export', title: 'Exportar', text: 'Descarga el listado (con los filtros aplicados) en Excel o PDF.' }
];
</script>
<?= gobh_guide_engine_js() ?>
<?= gob_shared_js() ?><?= gobh_date_esc_js() ?>
<script data-fragment-script="gobh-fich">
(function () {
  // Guard VERSIONADO (el shell del core no se recarga al navegar: con un guard
  // booleano la primera versión del script quedaría congelada para siempre).
  var GOBH_FICH_JS = '1.2.0';
  if (window.__gobhFichInit === GOBH_FICH_JS) return;
  window.__gobhFichInit = GOBH_FICH_JS;
  var URL = 'router.php?view=gobh_fichajes';
  function modal() { return document.getElementById('gobh-fich-modal'); }
  function form()  { return document.getElementById('gobh-fich-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function openModal(el) { if (el) el.style.display = 'flex'; }
  function closeModal(el) { if (el) el.style.display = 'none'; }
  window.gobhFichClose = function () { closeModal(modal()); };
  window.gobhFichNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    document.getElementById('gobh-fich-modal-title').textContent = 'Nuevo fichaje';
    openModal(modal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhFichEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','trabajador_id','obra_id','fecha','horas','tipo','partida_id','hora_inicio','hora_fin','lat','lng'].forEach(function (kk) { if (f.elements[kk] && d[kk] != null) f.elements[kk].value = d[kk]; });
    if (f.elements['desde_app']) f.elements['desde_app'].checked = String(d.desde_app) === '1';
    document.getElementById('gobh-fich-modal-title').textContent = 'Editar fichaje';
    openModal(modal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhFichSubmit = function (e) {
    e.preventDefault(); clearErrs();
    gobPost(URL + '&action=gobh_fich_save', new FormData(form()), function (j) {
      if (j && j.ok) { gobhFichClose(); gobReload('#gobh-fich-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = form().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.gobhFichDelete = function (id) {
    gobConfirm('Se eliminará el fichaje y su coste imputado a la obra.', function () {
      gobPost(URL + '&action=gobh_fich_delete', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#gobh-fich-region'); });
    }, { title: '¿Eliminar fichaje?' });
  };

  // ── Geolocalización para "fichaje desde app móvil" ───────────────────────
  // Mismo criterio que el fix aplicado en el módulo Fichador: sin HTTPS o
  // localhost (window.isSecureContext) el navegador NUNCA muestra el diálogo
  // de permiso, así que avisamos en vez de fallar en silencio.
  function gobhFichCapturarGeo() {
    var status = document.getElementById('gobh-fich-geo-status');
    var f = form();
    status.classList.remove('hidden');
    if (!window.isSecureContext) {
      status.textContent = 'Este navegador solo pide geolocalización en HTTPS o localhost (contexto no seguro).';
      return;
    }
    if (!navigator.geolocation) {
      status.textContent = 'Geolocalización no disponible en este navegador.';
      return;
    }
    status.textContent = 'Obteniendo ubicación…';
    navigator.geolocation.getCurrentPosition(function (pos) {
      f.elements['lat'].value = pos.coords.latitude.toFixed(6);
      f.elements['lng'].value = pos.coords.longitude.toFixed(6);
      status.textContent = 'Ubicación capturada (' + pos.coords.latitude.toFixed(4) + ', ' + pos.coords.longitude.toFixed(4) + ').';
    }, function (err) {
      status.textContent = 'No se pudo obtener la ubicación: ' + (err && err.message ? err.message : 'permiso denegado.');
    }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 });
  }
  document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'gobh-fich-desde-app' && e.target.checked) gobhFichCapturarGeo();
  });
})();
</script>
