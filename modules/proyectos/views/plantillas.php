<?php
/**
 * PROYECTOS · views/plantillas.php — vista proyectos_plantillas (SECCIÓN 7).
 *
 * Listado de plantillas por tipo (pj_tipos_plantilla) con el nº de iniciativas/
 * listas/tareas/hitos calculado del JSON de estructura, origen y fechas.
 * Búsqueda en vivo (partial=table sobre #pj-plantillas-region). Crear/editar en
 * panel server-rendered (?nueva=1 / ?edit=N, o reabierto tras errores) con
 * editor JSON de estructura + ayuda del formato (validación en plantilla_save).
 * Botones por fila: Usar (→ proyectos_form?plantilla=N), Editar, Duplicar y
 * Eliminar (pjConfirm).
 */
require_once __DIR__ . '/../includes/ui.php';
pj_require('ver');

$flash   = $module_action_result ?? null;
$errors  = is_array($flash) && isset($flash['errors']) ? (array)$flash['errors'] : [];
$old     = is_array($flash) && isset($flash['old'])    ? (array)$flash['old']    : [];
$partial = ($_GET['partial'] ?? '') === 'table';

$origenes = ['manual' => 'Manual', 'proyecto' => 'Desde proyecto', 'ia' => 'Generada por IA'];

/** Resumen "N iniciativas · N listas · N tareas · N hitos" desde el JSON. */
$resumenEstructura = function (?string $json): array {
    $est = json_decode((string)$json, true) ?: [];
    $nIni = count($est['iniciativas'] ?? []);
    $nLis = 0; $nTar = 0; $nSub = 0;
    foreach (($est['iniciativas'] ?? []) as $i) {
        foreach (($i['listas'] ?? []) as $l) {
            $nLis++;
            foreach (($l['tareas'] ?? []) as $t) { $nTar++; $nSub += count($t['subtareas'] ?? []); }
        }
    }
    return ['ini' => $nIni, 'lis' => $nLis, 'tar' => $nTar, 'sub' => $nSub, 'hit' => count($est['hitos'] ?? [])];
};

$urlFn = fn(array $over = [], array $remove = []) => pj_qs(array_merge($over + ['partial' => 'table'], array_fill_keys($remove, null)));

// ── Filtros ─────────────────────────────────────────────────────────────────
$where = '1=1'; $params = []; $chips = [];
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where .= ' AND (t.nombre LIKE ? OR t.descripcion LIKE ?)';
    $params[] = "%$q%"; $params[] = "%$q%";
    $chips[] = ['k' => 'q', 'label' => '“' . $q . '”'];
}
$fTipo = (string)($_GET['tipo'] ?? '');
if (isset(pj_tipos_plantilla()[$fTipo])) {
    $where .= ' AND t.tipo = ?'; $params[] = $fTipo;
    $chips[] = ['k' => 'tipo', 'label' => 'Tipo: ' . pj_tipos_plantilla()[$fTipo]['label']];
}

[$sortCol, $sortDir] = pj_sort('tipo', 'asc');
$sortMap = ['nombre' => 't.nombre', 'tipo' => 't.tipo', 'origen' => 't.origen', 'creada' => 't.created_at', 'actualizada' => 't.updated_at'];
$orderBy = ($sortMap[$sortCol] ?? 't.tipo') . ' ' . $sortDir;
$perPage = pj_per_page();
$stC = $pdo->prepare("SELECT COUNT(*) FROM pj_plantillas t WHERE $where");
$stC->execute($params);
$total = (int)$stC->fetchColumn();
[$page, $lastPage, $offset] = pj_paginate($total, $perPage);
$st = $pdo->prepare("SELECT t.* FROM pj_plantillas t WHERE $where ORDER BY $orderBy, t.nombre ASC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

ob_start(); ?>
<div id="pj-plantillas-region" data-url="<?= s($urlFn()) ?>">
  <?= pj_chips($chips, $urlFn, '#pj-plantillas-region', 'router.php?view=proyectos_plantillas') ?>
  <div id="pj-guide-tabla" class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?= pj_th('nombre', 'Plantilla', $sortCol, $sortDir, $urlFn, '#pj-plantillas-region') ?>
        <?= pj_th('tipo', 'Tipo', $sortCol, $sortDir, $urlFn, '#pj-plantillas-region') ?>
        <?= pj_th_plain('Estructura') ?>
        <?= pj_th('origen', 'Origen', $sortCol, $sortDir, $urlFn, '#pj-plantillas-region') ?>
        <?= pj_th('creada', 'Creada', $sortCol, $sortDir, $urlFn, '#pj-plantillas-region') ?>
        <?= pj_th('actualizada', 'Actualizada', $sortCol, $sortDir, $urlFn, '#pj-plantillas-region') ?>
        <?= pj_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$rows) echo pj_empty(7, 'No hay plantillas que coincidan.', 'layout-template'); ?>
        <?php foreach ($rows as $r):
            $tid = (int)$r['id'];
            $res = $resumenEstructura($r['estructura']);
        ?>
        <tr class="border-b border-slate-100 hover:bg-indigo-50/40 transition-colors">
          <td class="px-3 py-2">
            <p class="font-semibold text-primary"><?= s($r['nombre']) ?></p>
            <?php if (!empty($r['descripcion'])): ?><p class="text-[11.5px] text-secondary mt-0.5"><?= s($r['descripcion']) ?></p><?php endif; ?>
          </td>
          <td class="px-3 py-2"><?= pj_badge(pj_tipos_plantilla(), $r['tipo']) ?></td>
          <td class="px-3 py-2 whitespace-nowrap text-[12px] text-secondary">
            <span title="Iniciativas · listas · tareas (+subtareas) · hitos">
              <?= $res['ini'] ?> iniciativas · <?= $res['lis'] ?> listas · <?= $res['tar'] ?> tareas<?= $res['sub'] > 0 ? ' (+' . $res['sub'] . ' sub)' : '' ?> · <?= $res['hit'] ?> hitos
            </span>
          </td>
          <td class="px-3 py-2 text-[12px] text-secondary whitespace-nowrap"><?= s($origenes[$r['origen']] ?? $r['origen']) ?></td>
          <td class="px-3 py-2 text-[12px] text-secondary whitespace-nowrap"><?= pj_date_es($r['created_at']) ?></td>
          <td class="px-3 py-2 text-[12px] text-secondary whitespace-nowrap"><?= pj_date_es($r['updated_at']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <a href="router.php?view=proyectos_form&plantilla=<?= $tid ?>" hx-get="router.php?view=proyectos_form&plantilla=<?= $tid ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="inline-flex items-center gap-1 px-2 py-1 rounded-md border border-indigo-200 bg-indigo-50 text-indigo-700 text-[11.5px] font-semibold hover:bg-indigo-100" title="Crear un proyecto con esta plantilla">
              <i data-lucide="rocket" class="w-3 h-3"></i>Usar</a>
            <a href="router.php?view=proyectos_plantillas&edit=<?= $tid ?>" hx-get="router.php?view=proyectos_plantillas&edit=<?= $tid ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-indigo-50 hover:text-indigo-600" title="Editar">
              <i data-lucide="pencil" class="w-3.5 h-3.5"></i></a>
            <form id="pj-tpl-dup-<?= $tid ?>" method="POST" action="router.php?view=proyectos_plantillas&action=plantilla_duplicar"
                  hx-post="router.php?view=proyectos_plantillas&action=plantilla_duplicar" hx-target="#main-content" hx-swap="innerHTML" class="hidden">
              <input type="hidden" name="id" value="<?= $tid ?>">
            </form>
            <button type="button" onclick="document.getElementById('pj-tpl-dup-<?= $tid ?>').requestSubmit()"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-indigo-50 hover:text-indigo-600" title="Duplicar">
              <i data-lucide="copy" class="w-3.5 h-3.5"></i></button>
            <form id="pj-tpl-del-<?= $tid ?>" method="POST" action="router.php?view=proyectos_plantillas&action=plantilla_delete"
                  hx-post="router.php?view=proyectos_plantillas&action=plantilla_delete" hx-target="#main-content" hx-swap="innerHTML" class="hidden">
              <input type="hidden" name="id" value="<?= $tid ?>">
            </form>
            <button type="button"
                    onclick="pjConfirm('Se eliminará la plantilla «<?= s(addslashes($r['nombre'])) ?>». Los proyectos ya creados con ella no se ven afectados.', function(){ document.getElementById('pj-tpl-del-<?= $tid ?>').requestSubmit(); }, {title:'Eliminar plantilla', okLabel:'Sí, eliminar'})"
                    class="inline-flex items-center justify-center w-7 h-7 rounded-md text-slate-500 hover:bg-red-50 hover:text-red-600" title="Eliminar">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= pj_pagination($total, $page, $lastPage, $offset, $perPage, $urlFn, '#pj-plantillas-region', 'plantillas') ?>
  </div>
</div>
<?php
$region = ob_get_clean();
if ($partial) { echo $region; return; }

// ── Panel crear/editar (server-rendered: ?nueva=1, ?edit=N o errores) ───────
$editId  = (int)($_GET['edit'] ?? 0);
$abierto = !empty($_GET['nueva']) || $editId > 0 || !empty($errors);
$editRow = $editId > 0 ? pj_fetch('pj_plantillas', $editId) : null;
if ($editId > 0 && !$editRow) { $editId = 0; $editRow = null; }
if (!empty($old['id'])) { $editId = (int)$old['id']; }

$fVal = function (string $k, $def = '') use ($old, $editRow) {
    if (array_key_exists($k, $old)) return (string)$old[$k];
    if (is_array($editRow) && array_key_exists($k, $editRow)) return (string)($editRow[$k] ?? '');
    return (string)$def;
};
$estructuraVal = $fVal('estructura', '');
if ($estructuraVal === '' && is_array($editRow)) {
    $dec = json_decode((string)$editRow['estructura'], true);
    $estructuraVal = $dec !== null ? json_encode($dec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : (string)$editRow['estructura'];
}
if ($estructuraVal === '' && !$editRow) {
    $estructuraVal = json_encode([
        'iniciativas' => [[
            'nombre' => 'Fase 1',
            'color'  => 'indigo',
            'listas' => [['nombre' => 'Tareas', 'tareas' => [
                ['titulo' => 'Primera tarea', 'horas' => 8, 'offset_dias' => 0, 'duracion_dias' => 2],
                ['titulo' => 'Segunda tarea', 'horas' => 4, 'offset_dias' => 2, 'duracion_dias' => 1, 'depende_de' => [0], 'subtareas' => ['Ejemplo de subtarea']],
            ]]],
        ]],
        'hitos' => [['nombre' => 'Entrega inicial', 'tipo' => 'entrega', 'offset_dias' => 5]],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
?>
<div data-module-root="proyectos" x-data>
  <?= pj_flash_toast(is_array($flash) && !isset($flash['errors']) ? $flash : null) ?><?= pj_saved_toast() ?>
  <?= pj_page_header('layout-template', 'Plantillas de proyecto', 'Estructuras reutilizables (sin fechas: offsets en días laborables) para arrancar proyectos en un clic',
        '<span id="pj-guide-nueva">' . pj_btn('router.php?view=proyectos_plantillas&nueva=1', 'plus', 'Nueva plantilla') . '</span>'
        . pj_guide_button('plantillas')) ?>

  <?php if ($abierto): ?>
  <div class="mb-5 bg-surface rounded-xl border border-indigo-200 p-5" id="pj-plantilla-form">
    <div class="flex items-center justify-between mb-3">
      <h2 class="text-[14px] font-bold text-primary flex items-center gap-2">
        <i data-lucide="<?= $editId > 0 ? 'pencil' : 'plus' ?>" class="w-4 h-4 text-indigo-600"></i>
        <?= $editId > 0 ? 'Editar plantilla' : 'Nueva plantilla' ?>
      </h2>
      <a href="router.php?view=proyectos_plantillas" hx-get="router.php?view=proyectos_plantillas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="text-[12px] text-secondary hover:text-primary">✕ Cerrar</a>
    </div>
    <form hx-post="router.php?view=proyectos_plantillas&action=plantilla_save" hx-target="#main-content" hx-swap="innerHTML">
      <input type="hidden" name="id" value="<?= $editId ?>">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <?= pj_label('Nombre', true) ?>
          <input name="nombre" value="<?= s($fVal('nombre')) ?>" maxlength="150" class="<?= pj_input_cls($errors, 'nombre') ?>" placeholder="P. ej. Web corporativa (6 semanas)">
          <?= pj_field_error($errors, 'nombre') ?>
        </div>
        <div>
          <?= pj_label('Tipo') ?>
          <select name="tipo" class="<?= pj_input_cls($errors, 'tipo') ?>">
            <?php foreach (pj_tipos_plantilla() as $k => $v): ?>
              <option value="<?= $k ?>" <?= $fVal('tipo', 'general') === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <?= pj_label('Descripción') ?>
          <input name="descripcion" value="<?= s($fVal('descripcion')) ?>" maxlength="300" class="<?= pj_input_cls($errors, 'descripcion') ?>" placeholder="Para qué sirve esta plantilla">
        </div>
        <div class="md:col-span-3">
          <?= pj_label('Estructura (JSON)', true) ?>
          <textarea name="estructura" rows="14" spellcheck="false"
                    class="<?= pj_input_cls($errors, 'estructura') ?>"
                    style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;line-height:1.5"><?= s($estructuraVal) ?></textarea>
          <?= pj_field_error($errors, 'estructura') ?>
          <div class="mt-2 rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-[11.5px] text-secondary leading-relaxed">
            <p class="font-semibold text-slate-600 mb-0.5">Formato esperado (sin fechas concretas — solo offsets en días laborables):</p>
            <p><code>{"iniciativas":[{"nombre","color","listas":[{"nombre","tareas":[{"titulo","horas","offset_dias","duracion_dias","depende_de":[índice],"subtareas":["…"]}]}]}],"hitos":[{"nombre","tipo":"hito|entrega","offset_dias"}]}</code></p>
            <p class="mt-1">· <b>offset_dias</b>: días laborables desde el inicio del proyecto. · <b>depende_de</b>: índices (0, 1, 2…) de tareas anteriores de la misma iniciativa. · <b>color</b>: indigo, emerald, amber, rose, sky, violet o slate. El servidor valida y normaliza el JSON al guardar.</p>
          </div>
        </div>
      </div>
      <div class="flex justify-end gap-2 mt-4 pt-3 border-t border-slate-100">
        <a href="router.php?view=proyectos_plantillas" hx-get="router.php?view=proyectos_plantillas" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</a>
        <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-lg bg-slate-900 text-white text-[12.5px] font-semibold hover:bg-slate-700">
          <i data-lucide="save" class="w-3.5 h-3.5"></i><?= $editId > 0 ? 'Guardar cambios' : 'Crear plantilla' ?>
        </button>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <!-- Form de filtros FUERA de la región (búsqueda en vivo sin perder foco) -->
  <form id="pj-guide-filtros" hx-get="router.php?view=proyectos_plantillas" hx-target="#pj-plantillas-region" hx-swap="outerHTML"
        hx-trigger="submit, change, input changed delay:350ms from:find input[name=q]"
        class="flex flex-wrap items-center gap-2 mb-3">
    <input type="hidden" name="view" value="proyectos_plantillas">
    <input type="hidden" name="partial" value="table">
    <input name="q" value="<?= s($q) ?>" placeholder="Buscar plantilla…" autocomplete="off"
           class="px-3 py-1.5 rounded-lg border border-slate-300 text-[13px] focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400" style="min-width:220px">
    <select name="tipo" class="px-2 py-1.5 rounded-lg border border-slate-300 text-[13px] bg-white">
      <option value="">Todos los tipos</option>
      <?php foreach (pj_tipos_plantilla() as $k => $v): ?>
        <option value="<?= $k ?>" <?= $fTipo === $k ? 'selected' : '' ?>><?= s($v['label']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>

  <?= $region ?>
</div>
<script data-fragment-script="pj-guide-steps-plantillas">
window.pjGuideSteps = window.pjGuideSteps || {};
window.pjGuideSteps.plantillas = [
  { sel: null, title: 'Plantillas de proyecto', text: 'Estructuras reutilizables de iniciativas, listas, tareas, subtareas e hitos, sin fechas concretas (solo «offsets» en días laborables desde el inicio), para arrancar un proyecto nuevo en un clic desde el roadmap.' },
  { sel: '#pj-guide-filtros', title: 'Buscador y filtros', text: 'Busca por nombre o descripción de la plantilla, y filtra por tipo.' },
  { sel: '#pj-guide-tabla', title: 'Listado de plantillas', text: 'La columna Estructura resume cuántas iniciativas, listas, tareas (y subtareas) e hitos trae la plantilla. El origen indica si se creó a mano, se congeló desde un proyecto existente o la generó la IA.' },
  { sel: '#pj-guide-tabla tbody tr:first-child td:last-child', title: 'Acciones de la fila', text: '«Usar» arranca un proyecto nuevo con esta estructura ya montada. El lápiz edita la plantilla, el icono de copia la duplica, y la papelera la elimina (los proyectos ya creados con ella no se ven afectados).' },
  { sel: '#pj-guide-nueva', title: 'Nueva plantilla', text: 'Abre el formulario para crear una plantilla desde cero, escribiendo directamente su estructura en JSON.' },
  { sel: '#pj-plantilla-form', title: 'Estructura en JSON', text: '«offset_dias» son días laborables desde el inicio del proyecto (no fechas fijas); «depende_de» referencia tareas anteriores de la misma iniciativa por su índice (0, 1, 2…). El servidor valida y normaliza el JSON al guardar, y hay un ejemplo de formato justo debajo del editor.' }
];
</script>
<?= pj_guide_engine_js() ?>
<?= pj_shared_js() ?>
