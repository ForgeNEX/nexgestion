<?php
/**
 * NEX Obras · gob_rrhh — PARTES diarios de obra.
 * Parte diario del trabajador (obra, fecha, tareas, horas, materiales,
 * observaciones) con estado pendiente/validado. "Sincronizar app de campo"
 * (parte_sync) es idempotente por sync_uid: recibir el mismo uid dos veces NO
 * duplica. Validar (parte_validar) genera el fichaje y su coste de mano de obra
 * si no existía. FIRMA DIGITAL del jefe de obra en canvas HTML5 (sin librerías):
 * el trazo se envía como data URL PNG a gobh_parte_firmar, que lo guarda como
 * fichero en storage/ junto al nombre y la fecha de quien firma. Filtros en
 * vivo, orden, paginación y export.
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
$joinObras = $hasObras ? ' LEFT JOIN gob_obras o ON o.id = p.obra_id' : '';
$selObras  = $hasObras ? ', o.numero AS obra_num, o.nombre AS obra_nombre' : ', NULL AS obra_num, NULL AS obra_nombre';

// ── Filtros → WHERE + chips ──────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$trab = (int)($_GET['trab'] ?? 0);
if ($trab > 0) { $where .= ' AND p.trabajador_id = ?'; $params[] = $trab; $chips[] = ['k' => 'trab', 'label' => 'Trabajador: ' . ($trabOpts[$trab] ?? ('#' . $trab))]; }
$obra = (int)($_GET['obra'] ?? 0);
if ($obra > 0) { $where .= ' AND p.obra_id = ?'; $params[] = $obra; $chips[] = ['k' => 'obra', 'label' => 'Obra: ' . ($obraOpts[$obra] ?? ('#' . $obra))]; }
$est = (string)($_GET['est'] ?? '');
if (isset(gobh_estados_parte()[$est])) { $where .= ' AND p.estado = ?'; $params[] = $est; $chips[] = ['k' => 'est', 'label' => 'Estado: ' . gobh_estados_parte()[$est]['label']]; }

// ── Orden + paginación ───────────────────────────────────────────────────────
[$sortCol, $sortDir] = gob_sort('fecha', 'desc');
$sortMap = ['fecha' => 'p.fecha', 'trabajador' => 't.nombre', 'obra' => ($hasObras ? 'o.numero' : 'p.obra_id'), 'horas' => 'p.horas', 'estado' => 'p.estado'];
$orderBy = ($sortMap[$sortCol] ?? 'p.fecha') . ' ' . $sortDir;
$perPage = gob_per_page();
$stc = $pdo->prepare("SELECT COUNT(*) FROM gob_partes p LEFT JOIN gob_trabajadores t ON t.id=p.trabajador_id$joinObras WHERE $where");
$stc->execute($params);
$total = (int)$stc->fetchColumn();
[$page, $lastPage, $offset] = gob_paginate($total, $perPage);
$st = $pdo->prepare("SELECT p.*, t.nombre AS trab_nombre$selObras
                       FROM gob_partes p
                       LEFT JOIN gob_trabajadores t ON t.id = p.trabajador_id$joinObras
                      WHERE $where ORDER BY $orderBy, p.id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

// ── KPIs ─────────────────────────────────────────────────────────────────────
$kPend = (int)$pdo->query("SELECT COUNT(*) FROM gob_partes WHERE estado='pendiente'")->fetchColumn();
$kVal  = (int)$pdo->query("SELECT COUNT(*) FROM gob_partes WHERE estado='validado'")->fetchColumn();
$kHoras = (float)$pdo->query("SELECT COALESCE(SUM(horas),0) FROM gob_partes WHERE " . gob_sql_month_expr($pdo, 'fecha') . "=" . gob_sql_month_expr($pdo, gob_sql_now($pdo)) . "")->fetchColumn();

ob_start(); ?>
<div id="gobh-partes-region" data-url="<?= s($urlFn()) ?>">
  <div id="gobh-guide-kpis"><?= gob_kpis([
      ['label' => 'Pendientes de validar', 'value' => $kPend, 'color' => 'amber',   'icon' => 'clipboard-list', 'url' => $urlFn(['est' => 'pendiente', 'p' => 1], ['trab', 'obra'])],
      ['label' => 'Validados',             'value' => $kVal,  'color' => 'emerald', 'icon' => 'clipboard-check', 'url' => $urlFn(['est' => 'validado', 'p' => 1], ['trab', 'obra'])],
      ['label' => 'Horas parte (este mes)', 'value' => number_format($kHoras, 1, ',', '.') . ' h', 'color' => 'blue', 'icon' => 'timer'],
  ], '#gobh-partes-region', 'outerHTML') ?></div>

  <?= gob_chips($chips, $urlFn, '#gobh-partes-region', 'router.php?view=gobh_partes') ?>

  <div id="gobh-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= gob_th('fecha', 'Fecha', $sortCol, $sortDir, $urlFn, '#gobh-partes-region') ?>
        <?= gob_th('trabajador', 'Trabajador', $sortCol, $sortDir, $urlFn, '#gobh-partes-region') ?>
        <?= gob_th('obra', 'Obra', $sortCol, $sortDir, $urlFn, '#gobh-partes-region') ?>
        <?= gob_th_plain('Tareas') ?>
        <?= gob_th('horas', 'Horas', $sortCol, $sortDir, $urlFn, '#gobh-partes-region') ?>
        <?= gob_th('estado', 'Estado', $sortCol, $sortDir, $urlFn, '#gobh-partes-region') ?>
        <?= gob_th_plain('Firma jefe de obra') ?>
        <?= gob_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo gob_empty(8, 'No hay partes que coincidan con los filtros.', 'clipboard-list'); ?>
        <?php foreach ($rows as $r):
            $json = s(json_encode($r, JSON_UNESCAPED_UNICODE)); ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
          <td class="px-3 py-2 whitespace-nowrap text-secondary"><?= s(gob_date_es($r['fecha'])) ?><?php if (!empty($r['sync_uid'])): ?><span class="block text-[10px] text-slate-400" title="Sincronizado desde la app de campo"><i data-lucide="smartphone" class="w-3 h-3 inline"></i> app</span><?php endif; ?></td>
          <td class="px-3 py-2"><span class="inline-flex items-center gap-2"><?= gob_avatar((string)($r['trab_nombre'] ?? '?'), 'w-6 h-6') ?><span class="font-medium"><?= s((string)($r['trab_nombre'] ?? '—')) ?></span></span></td>
          <td class="px-3 py-2"><span class="font-semibold text-indigo-700"><?= s((string)($r['obra_num'] ?? ($r['obra_id'] ? '#' . $r['obra_id'] : '— sin obra —'))) ?></span></td>
          <td class="px-3 py-2 text-[12px] text-primary truncate max-w-[260px]">
            <?= s((string)($r['tareas'] ?: '—')) ?>
            <?php if (!empty($r['materiales'])): ?><span class="block text-[11px] text-secondary truncate"><i data-lucide="package" class="w-3 h-3 inline"></i> <?= s((string)$r['materiales']) ?></span><?php endif; ?>
            <?php $fotosR = json_decode((string)($r['fotos'] ?? '[]'), true); $fotosR = is_array($fotosR) ? $fotosR : []; ?>
            <?php if ($fotosR): ?><span class="block text-[11px] text-indigo-600"><i data-lucide="image" class="w-3 h-3 inline"></i> <?= count($fotosR) ?> foto(s)</span><?php endif; ?>
            <?php if (!empty($r['incidencia'])): $sevLbl = gobh_severidades_incidencia()[$r['incidencia_severidad'] ?? '']['label'] ?? null; ?>
              <span class="inline-flex items-center gap-1 mt-0.5 text-[10.5px] font-semibold <?= ($r['incidencia_severidad'] ?? '') === 'alta' ? 'text-rose-600' : (($r['incidencia_severidad'] ?? '') === 'media' ? 'text-amber-600' : 'text-slate-500') ?>" title="<?= s((string)$r['incidencia']) ?>"><i data-lucide="alert-triangle" class="w-3 h-3"></i>Incidencia<?= $sevLbl ? ' (' . s($sevLbl) . ')' : '' ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2 font-semibold tabular-nums"><?= number_format((float)$r['horas'], 2, ',', '.') ?> h</td>
          <td class="px-3 py-2"><?= gob_badge(gobh_estados_parte(), $r['estado']) ?></td>
          <td class="px-3 py-2">
            <?php if (!empty($r['firma_file'])): ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>" title="Firmado digitalmente · fichero <?= s((string)$r['firma_file']) ?>">
                <i data-lucide="pen-line" class="w-3 h-3"></i><?= s((string)($r['firma_nombre'] ?? 'Firmado')) ?>
              </span>
              <div class="text-[10.5px] text-secondary mt-0.5"><?= s(gob_datetime_es($r['firma_at'])) ?></div>
            <?php else: ?>
              <button type="button" onclick="gobhParteFirmar(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)($r['trab_nombre'] ?? ''))) ?>')" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="pen-line" class="w-3 h-3"></i>Firmar</button>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <?php if ($r['estado'] === 'pendiente'): ?>
            <button type="button" onclick="gobhParteValidar(<?= (int)$r['id'] ?>)" title="Validar (genera fichaje y coste)" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="check-check" data-ds-accent="success" data-ds-accent-role="icon" class="w-3.5 h-3.5"></i></button>
            <button type="button" onclick='gobhParteEdit(<?= $json ?>)' title="Editar" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <?php else: ?>
            <span class="inline-flex items-center gap-1 text-[11px] text-emerald-600" title="Validado el <?= s(gob_datetime_es($r['validado_at'])) ?>"><i data-lucide="badge-check" class="w-3.5 h-3.5"></i></span>
            <?php endif; ?>
            <?php if (!empty($r['firma_file'])): ?>
            <button type="button" onclick="gobhParteFirmar(<?= (int)$r['id'] ?>, '<?= s(addslashes((string)($r['firma_nombre'] ?? ''))) ?>')" title="Volver a firmar (sustituye la firma actual)" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="pen-line" class="w-3.5 h-3.5"></i></button>
            <?php endif; ?>
            <button type="button" onclick="gobhParteDelete(<?= (int)$r['id'] ?>)" title="Eliminar" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?> inline-flex"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= gob_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#gobh-partes-region', 'partes') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }
?>
<div data-module-root="gob_rrhh" x-data>
  <?= gob_flash_toast($flash) ?><?= gob_saved_toast() ?>
  <?= gob_page_header('clipboard-list', 'Partes diarios', 'Partes de trabajo del tajo; validar genera el fichaje y el coste de mano de obra',
        '<span id="gobh-guide-export">' . gob_export_menu('router.php?view=gobh_partes&action=gobh_parte_export', ['trab' => $trab, 'obra' => $obra, 'est' => $est]) . '</span>'
        . '<button type="button" id="gobh-parte-sync-btn" onclick="gobhParteSync()" class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>Sincronizar app de campo</button>'
        . '<button type="button" id="gobh-guide-nuevo" onclick="gobhParteNew()" class="' . htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) . ' inline-flex"><i data-lucide="plus" class="w-3.5 h-3.5"></i>Nuevo parte</button>'
        . gobh_guide_button('partes')) ?>

  <form id="gobh-guide-filtros" hx-get="router.php?view=gobh_partes" hx-target="#gobh-partes-region" hx-swap="outerHTML"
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
    <select name="est" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
      <option value="">Todos los estados</option>
      <?php foreach (gobh_estados_parte() as $kk => $v): ?><option value="<?= s($kk) ?>" <?= $est === $kk ? 'selected' : '' ?>><?= s($v['label']) ?></option><?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>

  <!-- Modal alta/edición de parte -->
  <!-- Visibilidad por UN SOLO mecanismo (style.display), como en Ausencias/PRL. -->
  <div id="gobh-parte-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-xl w-full my-8">
      <form hx-boost="false" id="gobh-parte-form" class="p-5" onsubmit="return gobhParteSubmit(event)" enctype="multipart/form-data">
        <input type="hidden" name="id">
        <div class="flex items-center justify-between mb-4">
          <h3 id="gobh-parte-modal-title" class="text-[15px] font-bold text-slate-900">Nuevo parte</h3>
          <button type="button" onclick="gobhParteClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div><?= gob_label('Trabajador', true) ?><select name="trabajador_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— Selecciona —</option><?php foreach ($trabOpts as $tid => $tn): ?><option value="<?= (int)$tid ?>"><?= s($tn) ?></option><?php endforeach; ?></select><p data-err="trabajador_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Obra') ?><select name="obra_id" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><option value="">— sin obra —</option><?php foreach ($obraOpts as $oid => $on): ?><option value="<?= (int)$oid ?>"><?= s($on) ?></option><?php endforeach; ?></select><p data-err="obra_id" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Fecha', true) ?><input name="fecha" type="date" value="<?= date('Y-m-d') ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="fecha" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div><?= gob_label('Horas', true) ?><input name="horas" inputmode="decimal" placeholder="8,00" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"><p data-err="horas" class="text-[11px] text-red-600 mt-1 hidden"></p></div>
          <div class="md:col-span-2"><?= gob_label('Tareas realizadas') ?><textarea name="tareas" rows="2" class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?>"></textarea></div>
          <div class="md:col-span-2"><?= gob_label('Materiales usados') ?><input name="materiales" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div class="md:col-span-2"><?= gob_label('Observaciones') ?><input name="observaciones" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div class="md:col-span-2"><?= gob_label('Fotos (opcional, varias)') ?><input type="file" name="fotos[]" multiple accept="image/*" class="<?= htmlspecialchars(ui_field_classes('file', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Incidencia (opcional)') ?><input name="incidencia" placeholder="Descripción de la incidencia…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>"></div>
          <div><?= gob_label('Severidad') ?><select name="incidencia_severidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?>"><?php foreach (gobh_severidades_incidencia() as $kk => $vv): ?><option value="<?= s($kk) ?>"><?= s($vv['label']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhParteClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar parte</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal FIRMA DIGITAL del jefe de obra (canvas HTML5, sin dependencias) -->
  <div id="gobh-firma-modal" data-gobh-modal style="display:none" class="fixed inset-0 z-[300] bg-slate-900/50 items-start justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl shadow-2xl border border-slate-200 max-w-lg w-full my-8">
      <form hx-boost="false" id="gobh-firma-form" class="p-5" onsubmit="return gobhParteFirmarSubmit(event)">
        <input type="hidden" name="id">
        <input type="hidden" name="firma">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-[15px] font-bold text-slate-900">Firmar parte diario</h3>
          <button type="button" onclick="gobhParteFirmarClose()" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <div class="space-y-3">
          <div>
            <?= gob_label('Nombre de quien firma', true) ?>
            <input name="firma_nombre" placeholder="Jefe de obra…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?>">
            <p data-err="firma_nombre" class="text-[11px] text-red-600 mt-1 hidden"></p>
          </div>
          <div>
            <?= gob_label('Firma', true) ?>
            <div class="rounded-lg border border-slate-300 bg-slate-50 overflow-hidden">
              <canvas id="gobh-firma-canvas" width="600" height="200" class="w-full touch-none bg-white cursor-crosshair" style="height:200px"></canvas>
            </div>
            <div class="flex items-center justify-between mt-1">
              <p class="text-[10.5px] text-slate-400">Traza la firma con el ratón o el dedo.</p>
              <button type="button" onclick="gobhFirmaLimpiar()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex"><i data-lucide="eraser" class="w-3 h-3"></i>Limpiar</button>
            </div>
            <p data-err="firma" class="text-[11px] text-red-600 mt-1 hidden"></p>
          </div>
        </div>
        <p class="text-[10.5px] text-slate-400 mt-3 flex items-center gap-1"><i data-lucide="info" class="w-3 h-3"></i>La firma se guarda como PNG en el almacenamiento persistente del CRM con el nombre y la fecha/hora de quien firma. Volver a firmar sustituye la firma anterior.</p>
        <div class="flex justify-end gap-2 mt-4">
          <button type="button" onclick="gobhParteFirmarClose()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar firma</button>
        </div>
      </form>
    </div>
  </div>
</div>
<script data-fragment-script="gobh-guide-steps-partes">
window.gobhGuideSteps = window.gobhGuideSteps || {};
window.gobhGuideSteps.partes = [
  { sel: null, title: 'Partes diarios', text: 'El parte diario es el registro de lo que ha hecho un trabajador en la obra ese día (tareas, materiales, horas, fotos e incidencias). Al VALIDARLO se genera automáticamente su fichaje de horas y el coste de mano de obra correspondiente en la obra.' },
  { sel: '#gobh-guide-kpis', title: 'Indicadores', text: 'Partes pendientes de validar, ya validados y las horas totales de partes registradas este mes. Haz clic en «Pendientes» o «Validados» para filtrar la tabla.' },
  { sel: '#gobh-guide-filtros', title: 'Filtros', text: 'Filtra por trabajador, obra y estado (pendiente/validado).' },
  { sel: '#gobh-guide-tabla', title: 'Listado de partes', text: 'La columna Tareas resume el trabajo, los materiales usados, cuántas fotos se adjuntaron y si hay una incidencia registrada (con su severidad). «Firma jefe de obra» muestra si el parte ya tiene una firma digital adjunta.' },
  { sel: '#gobh-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: 'El check verde VALIDA el parte (genera fichaje + coste, ya no se puede editar). El lápiz edita un parte pendiente. La papelera lo elimina —si ya estaba validado, también borra su fichaje y coste asociados.' },
  { sel: '#gobh-guide-nuevo', title: 'Nuevo parte', text: 'Da de alta un parte diario manualmente: tareas realizadas, materiales, horas, fotos y, si procede, una incidencia con su severidad.' },
  { sel: '#gobh-parte-sync-btn', title: 'Sincronizar app de campo', text: 'Simula el envío de un parte desde la app móvil de campo. La sincronización es idempotente por un identificador único (sync_uid): reenviar el mismo parte dos veces nunca lo duplica.' },
  { sel: '#gobh-guide-export', title: 'Exportar', text: 'Descarga el listado de partes (con los filtros aplicados) en Excel o PDF.' }
];
</script>
<?= gobh_guide_engine_js() ?>
<?= gob_shared_js() ?><?= gobh_date_esc_js() ?>
<script data-fragment-script="gobh-partes">
(function () {
  // Guard VERSIONADO: con uno booleano, la primera versión del script quedaría
  // congelada en el shell del core (que no se recarga al navegar).
  var GOBH_PARTES_JS = '1.2.0';
  if (window.__gobhPartesInit === GOBH_PARTES_JS) return;
  window.__gobhPartesInit = GOBH_PARTES_JS;
  var URL = 'router.php?view=gobh_partes';
  function modal() { return document.getElementById('gobh-parte-modal'); }
  function form()  { return document.getElementById('gobh-parte-form'); }
  function clearErrs() { form().querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; }); }
  function openModal(el) { if (el) el.style.display = 'flex'; }
  function closeModal(el) { if (el) el.style.display = 'none'; }
  window.gobhParteClose = function () { closeModal(modal()); };
  window.gobhParteNew = function () {
    var f = form(); f.reset(); clearErrs(); f.querySelector('[name=id]').value = '';
    document.getElementById('gobh-parte-modal-title').textContent = 'Nuevo parte';
    openModal(modal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhParteEdit = function (d) {
    var f = form(); f.reset(); clearErrs();
    ['id','trabajador_id','obra_id','fecha','horas','tareas','materiales','observaciones','incidencia','incidencia_severidad'].forEach(function (kk) { if (f.elements[kk] && d[kk] != null) f.elements[kk].value = d[kk]; });
    document.getElementById('gobh-parte-modal-title').textContent = 'Editar parte';
    openModal(modal()); if (window.lucide) lucide.createIcons();
  };
  window.gobhParteSubmit = function (e) {
    e.preventDefault(); clearErrs();
    gobPost(URL + '&action=gobh_parte_save', new FormData(form()), function (j) {
      if (j && j.ok) { gobhParteClose(); gobReload('#gobh-partes-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) { var p = form().querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); } });
    });
    return false;
  };
  window.gobhParteValidar = function (id) {
    gobConfirm('Validar el parte generará su fichaje y el coste de mano de obra en la obra.', function () {
      gobPost(URL + '&action=gobh_parte_validar', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#gobh-partes-region'); });
    }, { title: '¿Validar parte?', danger: false, okLabel: 'Sí, validar' });
  };
  // ── FIRMA DIGITAL en canvas (sin librerías externas) ─────────────────────
  // El canvas se dibuja con eventos de puntero unificados (mouse + touch) y se
  // envía como data URL PNG. `dirty` evita mandar un lienzo en blanco.
  var firmaCtx = null, firmaDibujando = false, firmaDirty = false;
  function firmaModal() { return document.getElementById('gobh-firma-modal'); }
  function firmaForm()  { return document.getElementById('gobh-firma-form'); }
  function firmaCanvas() { return document.getElementById('gobh-firma-canvas'); }
  function firmaPos(c, e) {
    var r = c.getBoundingClientRect();
    var p = (e.touches && e.touches[0]) ? e.touches[0] : e;
    // El canvas se escala por CSS (w-full): hay que pasar de píxeles CSS a
    // píxeles del buffer, o el trazo aparecería desplazado.
    return { x: (p.clientX - r.left) * (c.width / r.width), y: (p.clientY - r.top) * (c.height / r.height) };
  }
  function firmaInit() {
    var c = firmaCanvas(); if (!c) return;
    firmaCtx = c.getContext('2d');
    firmaCtx.lineWidth = 2.2; firmaCtx.lineCap = 'round'; firmaCtx.lineJoin = 'round'; firmaCtx.strokeStyle = '#0f172a';
    if (c.dataset.gobhFirmaInit === '1') return;
    c.dataset.gobhFirmaInit = '1';
    var start = function (e) { e.preventDefault(); firmaDibujando = true; var p = firmaPos(c, e); firmaCtx.beginPath(); firmaCtx.moveTo(p.x, p.y); };
    var move  = function (e) { if (!firmaDibujando) return; e.preventDefault(); var p = firmaPos(c, e); firmaCtx.lineTo(p.x, p.y); firmaCtx.stroke(); firmaDirty = true; };
    var end   = function () { firmaDibujando = false; };
    c.addEventListener('mousedown', start); c.addEventListener('mousemove', move);
    document.addEventListener('mouseup', end);
    c.addEventListener('touchstart', start, { passive: false });
    c.addEventListener('touchmove', move, { passive: false });
    c.addEventListener('touchend', end);
  }
  window.gobhFirmaLimpiar = function () {
    var c = firmaCanvas(); if (!c || !firmaCtx) return;
    firmaCtx.clearRect(0, 0, c.width, c.height);
    firmaDirty = false;
  };
  window.gobhParteFirmar = function (id, nombre) {
    var f = firmaForm(); if (!f) return;
    f.reset();
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; });
    f.elements['id'].value = id;
    f.elements['firma_nombre'].value = nombre || '';
    openModal(firmaModal());
    firmaInit(); gobhFirmaLimpiar();
    if (window.lucide) lucide.createIcons();
  };
  window.gobhParteFirmarClose = function () { closeModal(firmaModal()); };
  window.gobhParteFirmarSubmit = function (e) {
    e.preventDefault();
    // El formulario REAL del evento (nunca re-buscado por id).
    var t = e.target, f = (t && t.tagName === 'FORM') ? t : (t && t.closest ? t.closest('form') : null);
    if (!f) f = firmaForm();
    f.querySelectorAll('[data-err]').forEach(function (p) { p.classList.add('hidden'); p.textContent = ''; });
    if (!firmaDirty) {
      var pe = f.querySelector('[data-err="firma"]');
      if (pe) { pe.textContent = 'Traza la firma antes de guardar.'; pe.classList.remove('hidden'); }
      return false;
    }
    f.elements['firma'].value = firmaCanvas().toDataURL('image/png');
    gobPost(URL + '&action=gobh_parte_firmar', new FormData(f), function (j) {
      if (j && j.ok) { gobhParteFirmarClose(); gobReload('#gobh-partes-region'); }
      else if (j && j.errors) Object.keys(j.errors).forEach(function (kk) {
        var p = f.querySelector('[data-err="' + kk + '"]'); if (p) { p.textContent = j.errors[kk]; p.classList.remove('hidden'); }
      });
    });
    return false;
  };

  window.gobhParteDelete = function (id) {
    gobConfirm('Se eliminará el parte (y su fichaje/coste si estaba validado).', function () {
      gobPost(URL + '&action=gobh_parte_delete', { id: id }, function (j) { if (j && j.ok !== false) gobReload('#gobh-partes-region'); });
    }, { title: '¿Eliminar parte?' });
  };
  // Simula la app de campo: envía dos veces el MISMO sync_uid para demostrar
  // que parte_sync es idempotente (el segundo envío no duplica). El botón
  // deshabilita + muestra spinner durante los DOS round-trips: sin esto, el
  // usuario no tenía ninguna señal de que la sincronización estaba en curso
  // (ni de que había terminado, si el toast pasaba desapercibido).
  window.gobhParteSync = function () {
    var btn = document.getElementById('gobh-parte-sync-btn');
    var original = btn ? btn.innerHTML : '';
    function restore() {
      if (!btn) return;
      btn.disabled = false;
      btn.innerHTML = original;
      if (window.lucide) lucide.createIcons();
    }
    if (btn) {
      btn.disabled = true;
      btn.innerHTML = '<i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin"></i>Sincronizando…';
      if (window.lucide) lucide.createIcons();
    }
    var uid = 'field-' + Date.now() + '-' + Math.floor(Math.random() * 1e6);
    var payload = { sync_uid: uid, fecha: new Date().toISOString().slice(0, 10),
      horas: 8, tareas: 'Parte sincronizado desde la app de campo', materiales: '', observaciones: 'Envío de prueba' };
    gobPost(URL + '&action=gobh_parte_sync', payload, function (j1) {
      if (!j1 || j1.ok === false) { restore(); return; }
      // Reenvío idéntico: debe ser ignorado/actualizado, nunca duplicado
      gobPost(URL + '&action=gobh_parte_sync', payload, function (j2) {
        restore();
        if (!j2 || j2.ok === false) return; // el propio gobPost ya mostró el toast de error
        gobToast('Sincronización idempotente verificada: ' + (j2.action || 'ok') + ' (el mismo sync_uid no duplica el parte).', 'success');
        gobReload('#gobh-partes-region');
      });
    });
    // Red de seguridad: si algo corta la cadena sin invocar callbacks (error de
    // red no capturado), no dejar el botón bloqueado indefinidamente.
    setTimeout(function () { if (btn && btn.disabled) restore(); }, 15000);
  };
})();
</script>
