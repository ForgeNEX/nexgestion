<?php
/**
 * PROYECTOS · views/detalle.php (proyectos_detalle, ?id=X) — ficha completa
 * de un proyecto en 8 pestañas (?tab=resumen|entregas|riesgos|revisiones|
 * horas|notas|tickets|auditoria).
 *
 * Cabecera: cliente, responsable, fase editable rápida (pjPost proyecto_fase),
 * semáforo con tooltip de motivos (pj_salud_calcular), avance global, fechas y
 * botones [Cronograma] [Resumen IA → modal fetch ia_resumen] [Guardar como
 * plantilla → pjConfirm + proyecto_plantilla] [Exportar horas]. Asistente
 * conversacional flotante (Alpine + fetch ia_chat, SIN cabecera HX-Request).
 *
 * Todas las forms llevan &tab=<tab> en la URL de acción (patrón TABS de
 * PATTERNS.md) para no rebotar a la primera pestaña al re-renderizar.
 * Los nombres de campo casan EXACTAMENTE con lo que leen las acciones.
 */

require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/plan.php';
require_once __DIR__ . '/../includes/export.php';

pj_require('ver');
$flash  = $module_action_result ?? null;
$errors = is_array($flash) ? (array)($flash['errors'] ?? []) : [];
$old    = is_array($flash) ? (array)($flash['old'] ?? []) : [];

$id = (int)($_GET['id'] ?? 0);
$p  = $id > 0 ? pj_fetch('pj_proyectos', $id) : null;

// ═══════════════════════════════════════════════════════════════════════════
// Proyecto inexistente → aviso elegante, nunca warnings
// ═══════════════════════════════════════════════════════════════════════════
if (!$p): ?>
<div data-module-root="proyectos" x-data>
  <?= pj_flash_toast($flash) ?>
  <?= pj_page_header('folder-x', 'Proyecto no encontrado', 'El proyecto solicitado no existe o ha sido eliminado.',
        pj_btn('router.php?view=proyectos_roadmap', 'map', 'Ir a la hoja de ruta')) ?>
  <div class="bg-surface rounded-xl border border-secondary/10 p-10 text-center">
    <i data-lucide="search-x" class="w-8 h-8 mx-auto mb-3 text-secondary/40"></i>
    <p class="text-sm text-secondary">No hay ningún proyecto con id <span class="font-semibold text-primary">#<?= $id ?></span>.
      Puede que se haya eliminado o que el enlace sea antiguo.</p>
  </div>
</div>
<?= pj_shared_js() ?>
<?php return; endif;

// ═══════════════════════════════════════════════════════════════════════════
// Datos comunes de cabecera
// ═══════════════════════════════════════════════════════════════════════════
$tabs = ['resumen', 'entregas', 'riesgos', 'revisiones', 'horas', 'notas', 'tickets', 'auditoria'];
$tab  = in_array((string)($_GET['tab'] ?? ''), $tabs, true) ? (string)$_GET['tab'] : 'resumen';

$users     = pj_users_options();
$avance    = pj_avance_proyecto($pdo, $id);
$saludInfo = pj_salud_calcular($pdo, $id);
$salud     = $saludInfo['salud'] ?? ($p['salud'] ?? 'verde');
$saludTip  = $saludInfo['motivos'] ? implode(' · ', $saludInfo['motivos']) : 'Sin incidencias detectadas';
$clienteNombre = (string)($p['cliente_nombre'] ?: pj_client_name((int)($p['client_id'] ?? 0)));
$respNombre    = $users[(int)($p['responsable_user_id'] ?? 0)] ?? '—';
$decisorNombre = $users[(int)($p['decisor_user_id'] ?? 0)] ?? '—';

// URL de acción con tab (patrón TABS): todas las forms de pestaña la usan
$actUrl = fn(string $a, string $t) => 'router.php?view=proyectos_detalle&id=' . $id . '&action=' . $a . '&tab=' . $t;
$tabUrl = fn(string $t) => 'router.php?view=proyectos_detalle&id=' . $id . '&tab=' . $t;

// Contadores para las pestañas
$cnt = fn(string $sql) => (int)(function () use ($pdo, $sql, $id) { $s = $pdo->prepare($sql); $s->execute([$id]); return $s->fetchColumn(); })();
$nHitos   = $cnt('SELECT COUNT(*) FROM pj_hitos WHERE proyecto_id = ?');
$nRiesgos = $cnt("SELECT COUNT(*) FROM pj_riesgos WHERE proyecto_id = ? AND estado <> 'cerrado'");
$nRevs    = $cnt('SELECT COUNT(*) FROM pj_revisiones WHERE proyecto_id = ?');
$nNotas   = $cnt('SELECT COUNT(*) FROM pj_notas WHERE proyecto_id = ?');
$nTickets = $cnt('SELECT COUNT(*) FROM pj_ticket_links WHERE proyecto_id = ?');

$iniciativas = [];
try {
    $st = $pdo->prepare('SELECT * FROM pj_iniciativas WHERE proyecto_id = ? ORDER BY orden, id');
    $st->execute([$id]);
    $iniciativas = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$tabDefs = [
    'resumen'    => ['label' => 'Resumen',    'icon' => 'layout-list',    'url' => $tabUrl('resumen')],
    'entregas'   => ['label' => 'Entregas',   'icon' => 'package',        'url' => $tabUrl('entregas'),   'count' => $nHitos],
    'riesgos'    => ['label' => 'Riesgos',    'icon' => 'shield-alert',   'url' => $tabUrl('riesgos'),    'count' => $nRiesgos],
    'revisiones' => ['label' => 'Revisiones', 'icon' => 'calendar-check', 'url' => $tabUrl('revisiones'), 'count' => $nRevs],
    'horas'      => ['label' => 'Horas',      'icon' => 'timer',          'url' => $tabUrl('horas')],
    'notas'      => ['label' => 'Notas',      'icon' => 'sticky-note',    'url' => $tabUrl('notas'),      'count' => $nNotas],
    'tickets'    => ['label' => 'Tickets',    'icon' => 'life-buoy',      'url' => $tabUrl('tickets'),    'count' => $nTickets],
    'auditoria'  => ['label' => 'Auditoría',  'icon' => 'history',        'url' => $tabUrl('auditoria')],
];

$headerBtns = '<span id="pj-guide-cronograma">' . pj_btn('router.php?view=proyectos_cronograma&pid=' . $id, 'gantt-chart', 'Cronograma', 'secondary') . '</span>'
    . '<button type="button" id="pj-guide-resumen-ia" data-pj-resumen-ia class="' . s(ui_button_classes('primary', 'sm')) . '">
         <i data-lucide="sparkles" class="w-3.5 h-3.5"></i>Resumen IA</button>'
    . '<button type="button" id="pj-guide-plantilla" data-pj-plantilla class="' . s(ui_button_classes('secondary', 'sm')) . '">
         <i data-lucide="copy-plus" class="w-3.5 h-3.5"></i>Guardar como plantilla</button>'
    . '<span id="pj-guide-export-horas">' . pj_export_menu('router.php?view=proyectos_detalle&action=horas_export&id=' . $id, ['pid' => $id], 'Exportar horas') . '</span>'
    . pj_guide_button('detalle');
?>
<div data-module-root="proyectos" x-data id="pj-detalle-root" data-pid="<?= $id ?>" data-tab="<?= s($tab) ?>">
  <?= pj_flash_toast($flash) ?><?= pj_saved_toast() ?>
  <?= pj_page_header('folder-kanban', $p['nombre'], 'Cliente: ' . $clienteNombre, $headerBtns,
        'router.php?view=proyectos_roadmap', 'Hoja de ruta') ?>

  <!-- Cabecera del proyecto -->
  <div id="pj-guide-cabecera" class="bg-surface rounded-xl border border-secondary/10 p-4 mb-4">
    <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
      <div>
        <p class="text-[10.5px] uppercase tracking-wide text-secondary font-semibold mb-1">Fase</p>
        <select data-pj-fase-select aria-label="Fase del proyecto" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> font-medium">
          <?php foreach (pj_fases() as $k => $f): ?>
            <option value="<?= s($k) ?>" <?= $k === (string)$p['fase'] ? 'selected' : '' ?>><?= s($f['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <p class="text-[10.5px] uppercase tracking-wide text-secondary font-semibold mb-1">Salud</p>
        <span title="<?= s($saludTip) ?>" class="cursor-help inline-flex items-center gap-2">
          <?= pj_semaforo($salud) ?>
          <span class="text-[11.5px] text-secondary"><?= s(pj_saludes()[$salud]['label'] ?? $salud) ?></span>
        </span>
      </div>
      <div style="min-width:180px" class="flex-1">
        <p class="text-[10.5px] uppercase tracking-wide text-secondary font-semibold mb-1">Avance global</p>
        <?= pj_progress_bar($avance) ?>
      </div>
      <div>
        <p class="text-[10.5px] uppercase tracking-wide text-secondary font-semibold mb-1">Responsable</p>
        <span class="inline-flex items-center gap-1.5 text-[12.5px] text-primary"><?= pj_avatar((int)($p['responsable_user_id'] ?? 0) ?: $respNombre, 'w-5 h-5') ?><?= s($respNombre) ?></span>
      </div>
      <div>
        <p class="text-[10.5px] uppercase tracking-wide text-secondary font-semibold mb-1">Fechas</p>
        <span class="text-[12.5px] text-primary"><?= s(pj_date_es($p['fecha_inicio'])) ?> → <?= s(pj_date_es($p['fecha_fin'])) ?></span>
      </div>
      <?php if (!empty($p['proxima_revision'])): ?>
      <div>
        <p class="text-[10.5px] uppercase tracking-wide text-secondary font-semibold mb-1">Próxima revisión</p>
          <span class="text-[12.5px] text-primary inline-flex items-center gap-1"><i data-lucide="calendar-clock" data-ds-accent="primary" data-ds-accent-role="text" class="w-3.5 h-3.5"></i><?= s(pj_date_es($p['proxima_revision'])) ?></span>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <div id="pj-guide-tabs"><?= pj_tabs($tabDefs, $tab, '#main-content') ?></div>

<?php // ═════════════════════════════════════════════════════════════════════
      // TAB RESUMEN
      // ═════════════════════════════════════════════════════════════════════
if ($tab === 'resumen'):
    $pred      = pj_prediccion_fin($pdo, $id);
    $desv      = pj_desviacion_baseline($pdo, $id);
    $bloqueos  = pj_bloqueos($pdo, $id);
    $movs = [];
    try {
        $st = $pdo->prepare('SELECT * FROM pj_auditoria WHERE proyecto_id = ? ORDER BY created_at DESC, id DESC LIMIT 8');
        $st->execute([$id]);
        $movs = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
    $iniErr = array_filter($errors, fn($k) => strpos($k, 'ini_') === 0, ARRAY_FILTER_USE_KEY);
    $iniEditId = $iniErr ? (int)($old['id'] ?? 0) : -1; // -1 = nada abierto; 0 = form "nueva" abierto
?>
  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="xl:col-span-2 space-y-4">

      <!-- Objetivo y criterios de éxito -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="target" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Objetivo</h3>
        <p class="text-[13px] text-primary leading-relaxed"><?= $p['objetivo'] !== null && trim((string)$p['objetivo']) !== '' ? nl2br(s($p['objetivo'])) : '<span class="text-secondary">Sin objetivo definido. Edítalo desde el formulario del proyecto.</span>' ?></p>
        <?php if (!empty($p['criterios_exito'])): ?>
        <h4 class="text-[12px] font-bold text-primary mt-3 mb-1.5 flex items-center gap-1.5"><i data-lucide="list-checks" data-ds-accent="success" data-ds-accent-role="text" class="w-3.5 h-3.5"></i>Criterios de éxito</h4>
        <p class="text-[12.5px] text-primary leading-relaxed"><?= nl2br(s($p['criterios_exito'])) ?></p>
        <?php endif; ?>
      </div>

      <!-- Iniciativas (CRUD inline) -->
      <div id="pj-guide-iniciativas" class="bg-surface rounded-xl border border-secondary/10 overflow-hidden" x-data="{ edit: <?= $iniEditId ?> }">
        <div class="flex items-center justify-between px-4 py-3 border-b border-secondary/10">
          <h3 class="text-[13px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="milestone" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Iniciativas del roadmap</h3>
          <button type="button" @click="edit = edit === 0 ? -1 : 0" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="plus" class="w-3 h-3"></i>Nueva iniciativa</button>
        </div>

        <?php
        // Form reutilizable de iniciativa (crear: $ini=null / editar: fila)
        $iniForm = function (?array $ini) use ($actUrl, $id, $users, $errors, $old, $iniEditId) {
            $isErrRow = $iniEditId === (int)($ini['id'] ?? 0);
            $v = fn(string $k, $def = '') => $isErrRow ? (string)($old[$k] ?? $def) : (string)($ini[$k] ?? $def);
            ob_start(); ?>
            <form hx-post="<?= s($actUrl('iniciativa_save', 'resumen')) ?>" hx-target="#main-content" hx-swap="innerHTML"
                  class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end px-4 py-3 bg-neutral/30 border-b border-secondary/10">
              <input type="hidden" name="id" value="<?= (int)($ini['id'] ?? 0) ?>">
              <input type="hidden" name="proyecto_id" value="<?= $id ?>">
              <div class="col-span-2">
                <?= pj_label('Nombre', true, 'pj-ini-nombre-' . (int)($ini['id'] ?? 0)) ?>
                <input id="pj-ini-nombre-<?= (int)($ini['id'] ?? 0) ?>" name="nombre" value="<?= s($v('nombre')) ?>" class="<?= pj_input_cls($isErrRow ? $errors : [], 'ini_nombre') ?>" placeholder="Ej. Diseño y UX">
                <?= $isErrRow ? pj_field_error($errors, 'ini_nombre') : '' ?>
              </div>
              <div>
                <?= pj_label('Color', false, 'pj-ini-color-' . (int)($ini['id'] ?? 0)) ?>
                <select id="pj-ini-color-<?= (int)($ini['id'] ?? 0) ?>" name="color" class="<?= pj_input_cls($isErrRow ? $errors : [], 'ini_color', 'select') ?>">
                  <?php foreach (pj_colores_iniciativa() as $ck => $cv): ?>
                    <option value="<?= s($ck) ?>" <?= $v('color', 'indigo') === $ck ? 'selected' : '' ?>><?= s($cv['label']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <?= pj_label('Responsable', false, 'pj-ini-responsable-' . (int)($ini['id'] ?? 0)) ?>
                <select id="pj-ini-responsable-<?= (int)($ini['id'] ?? 0) ?>" name="responsable_user_id" class="<?= pj_input_cls($isErrRow ? $errors : [], 'ini_responsable', 'select') ?>">
                  <option value="">—</option>
                  <?php foreach ($users as $uid => $un): ?>
                    <option value="<?= $uid ?>" <?= (int)$v('responsable_user_id', 0) === $uid ? 'selected' : '' ?>><?= s($un) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <?= pj_label('Inicio', false, 'pj-ini-inicio-' . (int)($ini['id'] ?? 0)) ?>
                <input id="pj-ini-inicio-<?= (int)($ini['id'] ?? 0) ?>" type="date" name="fecha_inicio" value="<?= s($v('fecha_inicio')) ?>" class="<?= pj_input_cls($isErrRow ? $errors : [], 'ini_fecha_inicio') ?>">
                <?= $isErrRow ? pj_field_error($errors, 'ini_fecha_inicio') : '' ?>
              </div>
              <div>
                <?= pj_label('Fin', false, 'pj-ini-fin-' . (int)($ini['id'] ?? 0)) ?>
                <input id="pj-ini-fin-<?= (int)($ini['id'] ?? 0) ?>" type="date" name="fecha_fin" value="<?= s($v('fecha_fin')) ?>" class="<?= pj_input_cls($isErrRow ? $errors : [], 'ini_fecha_fin') ?>">
                <?= $isErrRow ? pj_field_error($errors, 'ini_fecha_fin') : '' ?>
              </div>
              <div class="col-span-2 md:col-span-6 flex justify-end gap-2">
                <button type="button" @click="edit = -1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
                <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar iniciativa</button>
              </div>
            </form>
            <?php return ob_get_clean();
        }; ?>

        <template x-if="edit === 0"><div><?= $iniForm(null) ?></div></template>

        <div class="divide-y divide-secondary/10">
          <?php if (!$iniciativas): ?>
            <p class="px-4 py-6 text-center text-[12.5px] text-secondary">Sin iniciativas todavía. Crea la primera para estructurar el roadmap.</p>
          <?php endif; ?>
          <?php foreach ($iniciativas as $ini): $col = pj_colores_iniciativa()[$ini['color']] ?? pj_colores_iniciativa()['indigo']; ?>
          <div>
            <div class="flex flex-wrap items-center gap-3 px-4 py-2.5" x-show="edit !== <?= (int)$ini['id'] ?>">
              <span class="w-2.5 h-2.5 rounded-full <?= s($col['bg']) ?> shrink-0"></span>
              <span class="text-[13px] font-semibold text-primary flex-1"><?= s($ini['nombre']) ?></span>
              <?php if (!empty($ini['responsable_user_id'])): ?>
                <span class="inline-flex items-center gap-1 text-[11.5px] text-secondary"><?= pj_avatar((int)$ini['responsable_user_id'], 'w-5 h-5') ?><?= s($users[(int)$ini['responsable_user_id']] ?? '') ?></span>
              <?php endif; ?>
              <span class="text-[11.5px] text-secondary whitespace-nowrap"><?= s(pj_date_es($ini['fecha_inicio'])) ?> → <?= s(pj_date_es($ini['fecha_fin'])) ?></span>
              <span class="flex items-center gap-1">
                <button type="button" @click="edit = <?= (int)$ini['id'] ?>" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar iniciativa"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
                <button type="button" data-pj-del data-action="iniciativa_delete" data-id="<?= (int)$ini['id'] ?>"
                        data-msg="Se eliminará la iniciativa «<?= s($ini['nombre']) ?>». Sus tareas, hitos y listas se conservan sin iniciativa."
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar iniciativa"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
              </span>
            </div>
            <template x-if="edit === <?= (int)$ini['id'] ?>"><div><?= $iniForm($ini) ?></div></template>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Últimos movimientos -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="history" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Últimos movimientos</h3>
        <?php if (!$movs): ?>
          <p class="text-[12.5px] text-secondary">Todavía no hay actividad registrada en este proyecto.</p>
        <?php else: ?>
        <ul class="space-y-2">
          <?php foreach ($movs as $m): ?>
          <li class="flex items-start gap-2 text-[12px]">
            <i data-lucide="dot" class="w-4 h-4 text-secondary/40 shrink-0"></i>
            <span class="text-primary">
              <span class="font-semibold"><?= s($m['user_name'] ?: 'Sistema') ?></span>
              · <?= s($m['accion']) ?> <?= s(str_replace('pj_', '', (string)$m['entidad'])) ?>
              <?php if (!empty($m['campo'])): ?><span class="text-secondary">(<?= s($m['campo']) ?><?= $m['valor_new'] !== null && $m['valor_new'] !== '' ? ': ' . s(mb_substr((string)$m['valor_new'], 0, 60)) : '' ?>)</span><?php endif; ?>
              <span class="text-secondary whitespace-nowrap">· <?= s(pj_ago($m['created_at'])) ?></span>
            </span>
          </li>
          <?php endforeach; ?>
        </ul>
        <p class="mt-3"><a href="<?= s($tabUrl('auditoria')) ?>" hx-get="<?= s($tabUrl('auditoria')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
              data-ds-accent="primary" data-ds-accent-role="link" class="text-[11.5px] font-medium">Ver auditoría completa →</a></p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Columna lateral: predicción, baseline, bloqueos, próxima revisión -->
    <div class="space-y-4">
      <div id="pj-guide-prediccion" class="bg-surface rounded-xl border border-secondary/10 p-4">
        <div class="flex items-center justify-between mb-2">
          <h3 class="text-[13px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="telescope" data-ds-accent="special" data-ds-accent-role="text" class="w-4 h-4"></i>Predicción de fin</h3>
          <button type="button" data-pj-pred-refresh class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm'), ENT_QUOTES) ?>"><i data-lucide="refresh-cw" class="w-3 h-3"></i>Recalcular</button>
        </div>
        <div id="pj-pred-texto">
        <?php if ($pred === null): ?>
          <p class="text-[12.5px] text-secondary">Sin datos suficientes: hace falta fecha de inicio y algo de avance para estimar el fin por ritmo real.</p>
        <?php else: ?>
          <p class="text-[13px] text-primary">Fin estimado: <span class="font-bold"><?= s(pj_date_es($pred['fecha_estimada'])) ?></span></p>
          <p class="text-[11.5px] text-secondary mt-1">Ritmo: <?= s(str_replace('.', ',', (string)$pred['ritmo_semanal'])) ?> pts/semana · quedan ≈ <?= s(str_replace('.', ',', (string)$pred['semanas_restantes'])) ?> semanas</p>
          <?php if ($pred['vs_objetivo_dias'] !== null): $d = (int)$pred['vs_objetivo_dias']; ?>
            <p data-ds-accent="<?= $d > 0 ? 'danger' : 'success' ?>" data-ds-accent-role="text" class="text-[11.5px] mt-1 font-semibold">
              <?= $d > 0 ? '+' . $d . ' días sobre la fecha objetivo' : ($d < 0 ? abs($d) . ' días de margen sobre el objetivo' : 'Justo en la fecha objetivo') ?>
            </p>
          <?php endif; ?>
        <?php endif; ?>
        </div>
      </div>

      <div id="pj-guide-desviacion" class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="git-compare" data-ds-accent="info" data-ds-accent-role="text" class="w-4 h-4"></i>Desviación vs baseline</h3>
        <?php if ($desv === null): ?>
          <p class="text-[12.5px] text-secondary">Este proyecto no tiene baseline guardada. Puedes congelar el plan actual desde el cronograma.</p>
        <?php elseif ((int)$desv['tareas_movidas'] === 0): ?>
          <p data-ds-accent="success" data-ds-accent-role="text" class="text-[12.5px] font-medium">Sin desviación: el plan actual coincide con la baseline.</p>
        <?php else: ?>
          <p class="text-[12.5px] text-primary"><span class="font-bold"><?= (int)$desv['tareas_movidas'] ?></span> tarea(s) desplazadas (máx. <?= (int)$desv['dias_desplazamiento_max'] ?> días).</p>
          <p class="text-[11.5px] text-secondary mt-1">Fin plan: <?= s(pj_date_es($desv['fin_plan'])) ?> · Fin actual: <?= s(pj_date_es($desv['fin_actual'])) ?></p>
          <ul class="mt-2 space-y-1">
            <?php foreach (array_slice($desv['detalle'], 0, 4) as $dd): ?>
            <li class="text-[11.5px] text-secondary">· <?= s($dd['titulo']) ?> <span data-ds-accent="danger" data-ds-accent-role="text" class="font-semibold">+<?= (int)$dd['dias'] ?>d</span></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="octagon-alert" data-ds-accent="danger" data-ds-accent-role="text" class="w-4 h-4"></i>Bloqueos detectados</h3>
        <?php if (!$bloqueos): ?>
          <p class="text-[12.5px] text-secondary">Ninguna tarea pendiente está frenando a otras ahora mismo.</p>
        <?php else: ?>
        <ul class="space-y-2">
          <?php foreach (array_slice($bloqueos, 0, 5) as $b): ?>
          <li class="text-[12px] text-primary">
            <span class="font-semibold"><?= s($b['titulo']) ?></span>
            <span class="text-secondary">bloquea <?= (int)$b['bloquea'] ?> tarea(s)</span>
            <?= $b['vencida'] ? '<span data-ds-accent="danger" data-ds-accent-role="text" class="font-semibold">· vencida</span>' : '' ?>
            <?= $b['asignado'] !== null ? '<span class="text-secondary">· ' . s($b['asignado']) . '</span>' : '' ?>
          </li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </div>

      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="calendar-clock" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Próxima revisión</h3>
        <?php if (!empty($p['proxima_revision'])): $du = pj_days_until($p['proxima_revision']); ?>
          <p class="text-[13px] font-bold text-primary"><?= s(pj_date_es($p['proxima_revision'])) ?>
            <?php if ($du !== null): ?><span <?= $du < 0 ? 'data-ds-accent="danger" data-ds-accent-role="text"' : '' ?> class="text-[11.5px] font-medium <?= $du < 0 ? '' : 'text-secondary' ?>">(<?= $du === 0 ? 'hoy' : ($du < 0 ? 'hace ' . abs($du) . ' días' : 'en ' . $du . ' días') ?>)</span><?php endif; ?>
          </p>
          <p class="text-[11.5px] text-secondary mt-1">Cadencia <?= s(pj_cadencias()[(string)$p['cadencia_revision']]['label'] ?? $p['cadencia_revision']) ?> · Decisor: <?= s($decisorNombre) ?></p>
        <?php else: ?>
          <p class="text-[12.5px] text-secondary">Sin revisión programada. Prográmala en la pestaña Revisiones.</p>
        <?php endif; ?>
        <p class="mt-2"><a href="<?= s($tabUrl('revisiones')) ?>" hx-get="<?= s($tabUrl('revisiones')) ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             data-ds-accent="primary" data-ds-accent-role="link" class="text-[11.5px] font-medium">Ir a revisiones →</a></p>
      </div>
    </div>
  </div>

<?php // ═════════════════════════════════════════════════════════════════════
      // TAB ENTREGAS (hitos + documentos)
      // ═════════════════════════════════════════════════════════════════════
elseif ($tab === 'entregas'):
    $hitos = [];
    try {
        $st = $pdo->prepare('SELECT * FROM pj_hitos WHERE proyecto_id = ? ORDER BY fecha_objetivo, id');
        $st->execute([$id]);
        $hitos = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
    $docs = []; $docsPorHito = [];
    try {
        $st = $pdo->prepare('SELECT * FROM pj_documentos WHERE proyecto_id = ? ORDER BY id DESC');
        $st->execute([$id]);
        $docs = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($docs as $d) if (!empty($d['hito_id'])) $docsPorHito[(int)$d['hito_id']] = ($docsPorHito[(int)$d['hito_id']] ?? 0) + 1;
    } catch (Throwable $e) {}
    $hitoErr = array_filter($errors, fn($k) => strpos($k, 'hito_') === 0, ARRAY_FILTER_USE_KEY);
    $hitoEditId = $hitoErr ? (int)($old['id'] ?? 0) : -1;
    $docErr = array_filter($errors, fn($k) => strpos($k, 'doc_') === 0, ARRAY_FILTER_USE_KEY);
    $mediaOk  = pj_media_available();
    $mediaOpts = $mediaOk ? pj_media_options() : [];
    $ordenHito = ['pendiente' => 0, 'en_curso' => 1, 'entregado' => 2, 'aprobado' => 3];

    $hitoForm = function (?array $h) use ($actUrl, $id, $iniciativas, $errors, $old, $hitoEditId) {
        $isErrRow = $hitoEditId === (int)($h['id'] ?? 0);
        $v = fn(string $k, $def = '') => $isErrRow ? (string)($old[$k] ?? $def) : (string)($h[$k] ?? $def);
        ob_start(); ?>
        <form hx-post="<?= s($actUrl('hito_save', 'entregas')) ?>" hx-target="#main-content" hx-swap="innerHTML"
              class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end px-4 py-3 bg-neutral/30 border-b border-secondary/10">
          <input type="hidden" name="id" value="<?= (int)($h['id'] ?? 0) ?>">
          <input type="hidden" name="proyecto_id" value="<?= $id ?>">
          <div class="col-span-2">
            <?= pj_label('Nombre', true, 'pj-hito-nombre-' . (int)($h['id'] ?? 0)) ?>
            <input id="pj-hito-nombre-<?= (int)($h['id'] ?? 0) ?>" name="nombre" value="<?= s($v('nombre')) ?>" class="<?= pj_input_cls($isErrRow ? $errors : [], 'hito_nombre') ?>" placeholder="Ej. Entrega diseño v1">
            <?= $isErrRow ? pj_field_error($errors, 'hito_nombre') : '' ?>
          </div>
          <div>
            <?= pj_label('Tipo', false, 'pj-hito-tipo-' . (int)($h['id'] ?? 0)) ?>
            <select id="pj-hito-tipo-<?= (int)($h['id'] ?? 0) ?>" name="tipo" class="<?= pj_input_cls($isErrRow ? $errors : [], 'hito_tipo', 'select') ?>">
              <?php foreach (pj_tipos_hito() as $tk => $tv): ?>
                <option value="<?= s($tk) ?>" <?= $v('tipo', 'hito') === $tk ? 'selected' : '' ?>><?= s($tv['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= pj_label('Fecha objetivo', true, 'pj-hito-fecha-' . (int)($h['id'] ?? 0)) ?>
            <input id="pj-hito-fecha-<?= (int)($h['id'] ?? 0) ?>" type="date" name="fecha_objetivo" value="<?= s($v('fecha_objetivo')) ?>" class="<?= pj_input_cls($isErrRow ? $errors : [], 'hito_fecha') ?>">
            <?= $isErrRow ? pj_field_error($errors, 'hito_fecha') : '' ?>
          </div>
          <div>
            <?= pj_label('Iniciativa', false, 'pj-hito-iniciativa-' . (int)($h['id'] ?? 0)) ?>
            <select id="pj-hito-iniciativa-<?= (int)($h['id'] ?? 0) ?>" name="iniciativa_id" class="<?= pj_input_cls($isErrRow ? $errors : [], 'hito_iniciativa', 'select') ?>">
              <option value="">—</option>
              <?php foreach ($iniciativas as $ini): ?>
                <option value="<?= (int)$ini['id'] ?>" <?= (int)$v('iniciativa_id', 0) === (int)$ini['id'] ? 'selected' : '' ?>><?= s($ini['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="flex items-center gap-1.5 pb-1.5">
            <input type="hidden" name="requiere_aprobacion" value="0">
            <input type="checkbox" id="pj-hito-req-<?= (int)($h['id'] ?? 0) ?>" name="requiere_aprobacion" value="1" <?= (int)$v('requiere_aprobacion', 0) === 1 ? 'checked' : '' ?> class="<?= htmlspecialchars(ui_field_classes('choice', 'sm', 'auto'), ENT_QUOTES) ?>">
            <label for="pj-hito-req-<?= (int)($h['id'] ?? 0) ?>" class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Requiere aprobación</label>
          </div>
          <div class="col-span-2 md:col-span-6">
            <?= pj_label('Descripción', false, 'pj-hito-descripcion-' . (int)($h['id'] ?? 0)) ?>
            <textarea id="pj-hito-descripcion-<?= (int)($h['id'] ?? 0) ?>" name="descripcion" rows="2" class="<?= pj_input_cls([], '_', 'textarea') ?>" placeholder="Qué incluye esta entrega…"><?= s($v('descripcion')) ?></textarea>
          </div>
          <div class="col-span-2 md:col-span-6 flex justify-end gap-2">
            <button type="button" @click="edit = -1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar hito</button>
          </div>
        </form>
        <?php return ob_get_clean();
    }; ?>

  <div class="space-y-4">
    <div id="pj-guide-hitos" class="bg-surface rounded-xl border border-secondary/10 overflow-hidden" x-data="{ edit: <?= $hitoEditId ?> }">
      <div class="flex items-center justify-between px-4 py-3 border-b border-secondary/10">
        <h3 class="text-[13px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="package" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Hitos y entregas</h3>
        <button type="button" @click="edit = edit === 0 ? -1 : 0" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="plus" class="w-3 h-3"></i>Nuevo hito</button>
      </div>
      <template x-if="edit === 0"><div><?= $hitoForm(null) ?></div></template>
      <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
        <thead class="bg-neutral border-b border-secondary/10"><tr>
          <?= pj_th_plain('Hito / entrega') ?><?= pj_th_plain('Tipo') ?><?= pj_th_plain('Fecha') ?><?= pj_th_plain('Estado') ?><?= pj_th_plain('Aprobación') ?><?= pj_th_plain('Docs') ?><?= pj_th_plain('Acciones', 'right') ?>
        </tr></thead>
        <tbody>
          <?php if (!$hitos) echo pj_empty(7, 'Sin hitos todavía. Crea el primero para marcar las entregas del proyecto.', 'package-open'); ?>
          <?php foreach ($hitos as $h): $du = pj_days_until($h['fecha_objetivo']); ?>
          <tr class="border-b border-secondary/10 hover:bg-tertiary/5" x-show="edit !== <?= (int)$h['id'] ?>">
            <td class="px-3 py-2">
              <p class="font-semibold text-primary"><?= s($h['nombre']) ?></p>
              <?php if (!empty($h['descripcion'])): ?><p class="text-[11px] text-secondary"><?= s(mb_substr((string)$h['descripcion'], 0, 90)) ?></p><?php endif; ?>
            </td>
            <td class="px-3 py-2"><?= pj_badge(pj_tipos_hito(), $h['tipo']) ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?= s(pj_date_es($h['fecha_objetivo'])) ?>
              <?php if ($du !== null && $du < 0 && !in_array($h['estado'], ['entregado', 'aprobado'], true)): ?>
                <span data-ds-accent="danger" data-ds-accent-role="text" class="text-[10.5px] font-semibold block">vencido hace <?= abs($du) ?> días</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2"><?= pj_badge(pj_estados_hito(), $h['estado']) ?></td>
            <td class="px-3 py-2"><?= (int)$h['requiere_aprobacion'] === 1 ? '<span data-ds-accent="info" data-ds-accent-role="text" class="text-[11px] font-semibold">Sí</span>' : '<span class="text-[11px] text-secondary">No</span>' ?></td>
            <td class="px-3 py-2 text-center"><?= (int)($docsPorHito[(int)$h['id']] ?? 0) ?></td>
            <td class="px-3 py-2 text-right whitespace-nowrap">
              <?php
              // Transición al siguiente estado permitido (solo hacia delante)
              $actual = (string)$h['estado'];
              $sig = null;
              if ($actual === 'pendiente') $sig = 'en_curso';
              elseif ($actual === 'en_curso') $sig = 'entregado';
              elseif ($actual === 'entregado' && (int)$h['requiere_aprobacion'] === 1) $sig = 'aprobado';
              if ($sig !== null): ?>
                <button type="button" data-pj-hito-estado data-id="<?= (int)$h['id'] ?>" data-estado="<?= s($sig) ?>"
                        class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                  <i data-lucide="<?= s(pj_estados_hito()[$sig]['icon']) ?>" class="w-3 h-3"></i><?= s(pj_estados_hito()[$sig]['label']) ?></button>
              <?php endif; ?>
              <button type="button" @click="edit = <?= (int)$h['id'] ?>" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
              <button type="button" data-pj-del data-action="hito_delete" data-id="<?= (int)$h['id'] ?>"
                      data-msg="Se eliminará el hito «<?= s($h['nombre']) ?>». Sus documentos se conservan a nivel de proyecto."
                      class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
            </td>
          </tr>
          <tr x-show="edit === <?= (int)$h['id'] ?>" style="display:none"><td colspan="7" class="p-0"><?= $hitoForm($h) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

    <!-- Documentos -->
    <div id="pj-guide-documentos" class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
        <h3 class="text-[13px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="paperclip" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Documentos adjuntos</h3>
        <?php if (!$mediaOk): ?>
          <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'xs'), ENT_QUOTES) ?>">Módulo Medios no disponible en este entorno: adjunta por URL.</span>
        <?php endif; ?>
      </div>
      <form hx-post="<?= s($actUrl('doc_save', 'entregas')) ?>" hx-target="#main-content" hx-swap="innerHTML"
            class="grid grid-cols-2 md:grid-cols-5 gap-2 items-end px-4 py-3 bg-neutral/30 border-b border-secondary/10">
        <input type="hidden" name="proyecto_id" value="<?= $id ?>">
        <div>
          <?= pj_label('Nombre del documento', true, 'pj-doc-nombre') ?>
          <input id="pj-doc-nombre" name="nombre" value="<?= s($docErr ? ($old['nombre'] ?? '') : '') ?>" class="<?= pj_input_cls($errors, 'doc_nombre') ?>" placeholder="Ej. Propuesta de diseño">
          <?= pj_field_error($errors, 'doc_nombre') ?>
        </div>
        <?php if ($mediaOk): ?>
        <div>
          <?= pj_label('Fichero de Medios', false, 'pj-doc-media') ?>
          <select id="pj-doc-media" name="media_id" class="<?= pj_input_cls($errors, 'doc_media', 'select') ?>">
            <option value="">— sin fichero —</option>
            <?php foreach ($mediaOpts as $mid => $mn): ?>
              <option value="<?= $mid ?>" <?= $docErr && (int)($old['media_id'] ?? 0) === $mid ? 'selected' : '' ?>><?= s($mn) ?></option>
            <?php endforeach; ?>
          </select>
          <?= pj_field_error($errors, 'doc_media') ?>
        </div>
        <?php endif; ?>
        <div>
          <?= pj_label($mediaOk ? 'o URL externa' : 'URL del documento', false, 'pj-doc-url') ?>
          <input id="pj-doc-url" name="url" value="<?= s($docErr ? ($old['url'] ?? '') : '') ?>" class="<?= pj_input_cls($errors, 'doc_url') ?>" placeholder="https://…">
          <?= pj_field_error($errors, 'doc_url') ?>
        </div>
        <div>
          <?= pj_label('Hito asociado', false, 'pj-doc-hito') ?>
          <select id="pj-doc-hito" name="hito_id" class="<?= pj_input_cls($errors, 'doc_hito', 'select') ?>">
            <option value="">— del proyecto —</option>
            <?php foreach ($hitos as $h): ?>
              <option value="<?= (int)$h['id'] ?>" <?= $docErr && (int)($old['hito_id'] ?? 0) === (int)$h['id'] ? 'selected' : '' ?>><?= s($h['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><button type="submit" class="w-full <?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Adjuntar</button></div>
      </form>
      <div class="divide-y divide-secondary/10">
        <?php if (!$docs): ?><p class="px-4 py-5 text-center text-[12.5px] text-secondary">Sin documentos adjuntos.</p><?php endif; ?>
        <?php foreach ($docs as $d):
            $hn = null;
            if (!empty($d['hito_id'])) foreach ($hitos as $h) if ((int)$h['id'] === (int)$d['hito_id']) { $hn = $h['nombre']; break; } ?>
        <div class="flex flex-wrap items-center gap-3 px-4 py-2.5">
          <i data-lucide="<?= !empty($d['media_id']) ? 'file' : 'link' ?>" class="w-4 h-4 text-secondary/50 shrink-0"></i>
          <span class="text-[12.5px] font-semibold text-primary flex-1"><?= s($d['nombre']) ?></span>
          <?php if ($hn !== null): ?><span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= s($hn) ?></span><?php endif; ?>
          <span class="text-[11px] text-secondary">Subido por <?= s($users[(int)($d['subido_por'] ?? 0)] ?? '—') ?> · <?= s(pj_ago($d['created_at'])) ?></span>
          <?php if (!empty($d['url'])): ?>
            <a hx-boost="false" target="_blank" href="<?= s($d['url']) ?>" data-ds-accent="primary" data-ds-accent-role="link" class="text-[11.5px] font-medium inline-flex items-center gap-1"><i data-lucide="external-link" class="w-3 h-3"></i>Abrir</a>
          <?php endif; ?>
          <button type="button" data-pj-del data-action="doc_delete" data-id="<?= (int)$d['id'] ?>"
                  data-msg="Se eliminará la referencia al documento «<?= s($d['nombre']) ?>» (el fichero del módulo Medios, si existe, no se toca)."
                  class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

<?php // ═════════════════════════════════════════════════════════════════════
      // TAB RIESGOS
      // ═════════════════════════════════════════════════════════════════════
elseif ($tab === 'riesgos'):
    $fNivel = (string)($_GET['r_nivel'] ?? '');   // alto|medio|bajo
    $fEst   = (string)($_GET['r_est'] ?? '');
    $where = 'proyecto_id = ?'; $params = [$id];
    if ($fNivel === 'alto')  { $where .= ' AND nivel >= 6'; }
    if ($fNivel === 'medio') { $where .= ' AND nivel IN (3,4)'; }
    if ($fNivel === 'bajo')  { $where .= ' AND nivel <= 2'; }
    if (isset(pj_estados_riesgo()[$fEst])) { $where .= ' AND estado = ?'; $params[] = $fEst; }
    $riesgos = [];
    try {
        $st = $pdo->prepare("SELECT * FROM pj_riesgos WHERE $where ORDER BY nivel DESC, id DESC");
        $st->execute($params);
        $riesgos = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
    $riesgoErr = array_filter($errors, fn($k) => strpos($k, 'riesgo_') === 0, ARRAY_FILTER_USE_KEY);
    $riesgoEditId = $riesgoErr ? (int)($old['id'] ?? 0) : -1;
    $nivelBadge = function (int $n): string {
        $tone = $n >= 6 ? 'danger' : ($n >= 3 ? 'warning' : 'success');
        return '<span class="' . s(ui_badge_classes($tone, 'soft', 'sm')) . ' min-w-8 justify-center" title="Nivel = probabilidad × impacto (1-9)">' . $n . '</span>';
    };
    $riesgoForm = function (?array $r) use ($actUrl, $id, $users, $errors, $old, $riesgoEditId) {
        $isErrRow = $riesgoEditId === (int)($r['id'] ?? 0);
        $v = fn(string $k, $def = '') => $isErrRow ? (string)($old[$k] ?? $def) : (string)($r[$k] ?? $def);
        ob_start(); ?>
        <form hx-post="<?= s($actUrl('riesgo_save', 'riesgos')) ?>" hx-target="#main-content" hx-swap="innerHTML"
              class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end px-4 py-3 bg-neutral/30 border-b border-secondary/10">
          <input type="hidden" name="id" value="<?= (int)($r['id'] ?? 0) ?>">
          <input type="hidden" name="proyecto_id" value="<?= $id ?>">
          <div class="col-span-2">
            <?= pj_label('Descripción del riesgo', true, 'pj-riesgo-descripcion-' . (int)($r['id'] ?? 0)) ?>
            <input id="pj-riesgo-descripcion-<?= (int)($r['id'] ?? 0) ?>" name="descripcion" value="<?= s($v('descripcion')) ?>" class="<?= pj_input_cls($isErrRow ? $errors : [], 'riesgo_descripcion') ?>" placeholder="Ej. Dependencia de API externa sin SLA">
            <?= $isErrRow ? pj_field_error($errors, 'riesgo_descripcion') : '' ?>
          </div>
          <div>
            <?= pj_label('Probabilidad', false, 'pj-riesgo-probabilidad-' . (int)($r['id'] ?? 0)) ?>
            <select id="pj-riesgo-probabilidad-<?= (int)($r['id'] ?? 0) ?>" name="probabilidad" class="<?= pj_input_cls($isErrRow ? $errors : [], 'riesgo_probabilidad', 'select') ?>">
              <?php foreach (pj_probabilidades() as $pk => $pv): ?>
                <option value="<?= s($pk) ?>" <?= $v('probabilidad', 'media') === $pk ? 'selected' : '' ?>><?= s($pv['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= pj_label('Impacto', false, 'pj-riesgo-impacto-' . (int)($r['id'] ?? 0)) ?>
            <select id="pj-riesgo-impacto-<?= (int)($r['id'] ?? 0) ?>" name="impacto" class="<?= pj_input_cls($isErrRow ? $errors : [], 'riesgo_impacto', 'select') ?>">
              <?php foreach (pj_impactos() as $ik => $iv): ?>
                <option value="<?= s($ik) ?>" <?= $v('impacto', 'medio') === $ik ? 'selected' : '' ?>><?= s($iv['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= pj_label('Responsable', false, 'pj-riesgo-responsable-' . (int)($r['id'] ?? 0)) ?>
            <select id="pj-riesgo-responsable-<?= (int)($r['id'] ?? 0) ?>" name="responsable_user_id" class="<?= pj_input_cls([], '_', 'select') ?>">
              <option value="">—</option>
              <?php foreach ($users as $uid => $un): ?>
                <option value="<?= $uid ?>" <?= (int)$v('responsable_user_id', 0) === $uid ? 'selected' : '' ?>><?= s($un) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <?= pj_label('Estado', false, 'pj-riesgo-estado-' . (int)($r['id'] ?? 0)) ?>
            <select id="pj-riesgo-estado-<?= (int)($r['id'] ?? 0) ?>" name="estado" class="<?= pj_input_cls($isErrRow ? $errors : [], 'riesgo_estado', 'select') ?>">
              <?php foreach (pj_estados_riesgo() as $ek => $ev): ?>
                <option value="<?= s($ek) ?>" <?= $v('estado', 'abierto') === $ek ? 'selected' : '' ?>><?= s($ev['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-span-2 md:col-span-5">
            <?= pj_label('Plan de mitigación', false, 'pj-riesgo-mitigacion-' . (int)($r['id'] ?? 0)) ?>
            <input id="pj-riesgo-mitigacion-<?= (int)($r['id'] ?? 0) ?>" name="mitigacion" value="<?= s($v('mitigacion')) ?>" class="<?= pj_input_cls([], '_') ?>" placeholder="Cómo se reduce o contiene este riesgo…">
          </div>
          <div class="flex justify-end gap-2">
            <button type="button" @click="edit = -1" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar</button>
          </div>
        </form>
        <?php return ob_get_clean();
    }; ?>

  <div id="pj-guide-riesgos" class="bg-surface rounded-xl border border-secondary/10 overflow-hidden" x-data="{ edit: <?= $riesgoEditId ?> }">
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-secondary/10">
      <h3 class="text-[13px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="shield-alert" data-ds-accent="danger" data-ds-accent-role="text" class="w-4 h-4"></i>Riesgos del proyecto</h3>
      <div class="flex flex-wrap items-center gap-2">
        <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-trigger="change" class="flex items-center gap-2">
          <input type="hidden" name="view" value="proyectos_detalle"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tab" value="riesgos">
          <select name="r_nivel" aria-label="Filtrar riesgos por nivel" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
            <option value="">Todos los niveles</option>
            <option value="alto" <?= $fNivel === 'alto' ? 'selected' : '' ?>>Alto (≥6)</option>
            <option value="medio" <?= $fNivel === 'medio' ? 'selected' : '' ?>>Medio (3-4)</option>
            <option value="bajo" <?= $fNivel === 'bajo' ? 'selected' : '' ?>>Bajo (1-2)</option>
          </select>
          <select name="r_est" aria-label="Filtrar riesgos por estado" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
            <option value="">Todos los estados</option>
            <?php foreach (pj_estados_riesgo() as $ek => $ev): ?>
              <option value="<?= s($ek) ?>" <?= $fEst === $ek ? 'selected' : '' ?>><?= s($ev['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
        <button type="button" @click="edit = edit === 0 ? -1 : 0" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
          <i data-lucide="plus" class="w-3 h-3"></i>Nuevo riesgo</button>
      </div>
    </div>
    <template x-if="edit === 0"><div><?= $riesgoForm(null) ?></div></template>
    <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
      <thead class="bg-neutral border-b border-secondary/10"><tr>
        <?= pj_th_plain('Riesgo') ?><?= pj_th_plain('Prob.') ?><?= pj_th_plain('Impacto') ?><?= pj_th_plain('Nivel') ?><?= pj_th_plain('Mitigación') ?><?= pj_th_plain('Responsable') ?><?= pj_th_plain('Estado') ?><?= pj_th_plain('Acciones', 'right') ?>
      </tr></thead>
      <tbody>
        <?php if (!$riesgos) echo pj_empty(8, 'Sin riesgos que coincidan con los filtros.', 'shield-check'); ?>
        <?php foreach ($riesgos as $r): ?>
        <tr class="border-b border-secondary/10 hover:bg-tertiary/5" x-show="edit !== <?= (int)$r['id'] ?>">
          <td class="px-3 py-2 font-semibold text-primary"><?= s($r['descripcion']) ?></td>
          <td class="px-3 py-2"><?= pj_badge(pj_probabilidades(), $r['probabilidad']) ?></td>
          <td class="px-3 py-2"><?= pj_badge(pj_impactos(), $r['impacto']) ?></td>
          <td class="px-3 py-2"><?= $nivelBadge((int)$r['nivel']) ?></td>
          <td class="px-3 py-2 text-secondary"><?= $r['mitigacion'] !== null && $r['mitigacion'] !== '' ? s(mb_substr((string)$r['mitigacion'], 0, 70)) : '—' ?></td>
          <td class="px-3 py-2"><?= !empty($r['responsable_user_id']) ? '<span class="inline-flex items-center gap-1">' . pj_avatar((int)$r['responsable_user_id'], 'w-5 h-5') . s($users[(int)$r['responsable_user_id']] ?? '') . '</span>' : '—' ?></td>
          <td class="px-3 py-2"><?= pj_badge(pj_estados_riesgo(), $r['estado']) ?></td>
          <td class="px-3 py-2 text-right whitespace-nowrap">
            <button type="button" @click="edit = <?= (int)$r['id'] ?>" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Editar"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
            <button type="button" data-pj-del data-action="riesgo_delete" data-id="<?= (int)$r['id'] ?>"
                    data-msg="Se eliminará el riesgo «<?= s(mb_substr((string)$r['descripcion'], 0, 60)) ?>»."
                    class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
          </td>
        </tr>
        <tr x-show="edit === <?= (int)$r['id'] ?>" style="display:none"><td colspan="8" class="p-0"><?= $riesgoForm($r) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="px-4 py-2.5 text-[11px] text-secondary border-t border-secondary/10">Nivel = probabilidad × impacto (pesos 1-3). <span data-ds-accent="success" data-ds-accent-role="text" class="font-semibold">1-2 bajo</span> · <span data-ds-accent="warning" data-ds-accent-role="text" class="font-semibold">3-4 medio</span> · <span data-ds-accent="danger" data-ds-accent-role="text" class="font-semibold">≥6 alto</span> (alerta automática al responsable del proyecto).</p>
  </div>

<?php // ═════════════════════════════════════════════════════════════════════
      // TAB REVISIONES
      // ═════════════════════════════════════════════════════════════════════
elseif ($tab === 'revisiones'):
    $revs = [];
    try {
        $st = $pdo->prepare('SELECT * FROM pj_revisiones WHERE proyecto_id = ? ORDER BY fecha DESC, id DESC');
        $st->execute([$id]);
        $revs = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
    $revErr = array_filter($errors, fn($k) => strpos($k, 'rev_') === 0 || strpos($k, 'acta_') === 0, ARRAY_FILTER_USE_KEY);
?>
  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="calendar-cog" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Cadencia de revisión</h3>
        <div class="space-y-1.5 text-[12.5px] text-primary">
          <p>Cadencia: <?= pj_badge(pj_cadencias(), (string)$p['cadencia_revision']) ?></p>
          <p>Próxima revisión: <span class="font-bold"><?= s(pj_date_es($p['proxima_revision'])) ?></span></p>
          <p>Decisor: <span class="font-semibold"><?= s($decisorNombre) ?></span></p>
        </div>
        <p class="text-[11px] text-secondary mt-2">La cadencia y el decisor se editan en el formulario del proyecto.
          <a href="router.php?view=proyectos_form&id=<?= $id ?>" hx-get="router.php?view=proyectos_form&id=<?= $id ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
             data-ds-accent="primary" data-ds-accent-role="link" class="font-medium">Editar proyecto →</a></p>
      </div>

      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="calendar-plus" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Programar revisión</h3>
        <form hx-post="<?= s($actUrl('revision_save', 'revisiones')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-2">
          <input type="hidden" name="proyecto_id" value="<?= $id ?>">
          <div>
            <?= pj_label('Fecha', true, 'pj-revision-fecha') ?>
            <input id="pj-revision-fecha" type="date" name="fecha" value="<?= s($revErr ? ($old['fecha'] ?? '') : '') ?>" class="<?= pj_input_cls($errors, 'rev_fecha') ?>">
            <?= pj_field_error($errors, 'rev_fecha') ?>
          </div>
          <div>
            <?= pj_label('Responsable de la revisión', false, 'pj-revision-responsable') ?>
            <select id="pj-revision-responsable" name="responsable_user_id" class="<?= pj_input_cls($errors, 'rev_responsable', 'select') ?>">
              <option value="">— decisor del proyecto —</option>
              <?php foreach ($users as $uid => $un): ?>
                <option value="<?= $uid ?>" <?= $revErr && (int)($old['responsable_user_id'] ?? 0) === $uid ? 'selected' : '' ?>><?= s($un) ?></option>
              <?php endforeach; ?>
            </select>
            <?= pj_field_error($errors, 'rev_responsable') ?>
          </div>
          <button type="submit" class="w-full <?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Programar</button>
          <p class="text-[10.5px] text-secondary">Si el CRM expone calendario se crea también el evento; si no, queda solo en el módulo (se indica al guardar).</p>
        </form>
      </div>
    </div>

    <div class="xl:col-span-2 space-y-3">
      <?php if (!$revs): ?>
        <div class="bg-surface rounded-xl border border-secondary/10 p-8 text-center text-[12.5px] text-secondary">
          <i data-lucide="calendar-off" class="w-6 h-6 mx-auto mb-2 text-secondary/40"></i>Sin revisiones todavía. Programa la primera para llevar el pulso del proyecto.
        </div>
      <?php endif; ?>
      <?php foreach ($revs as $r):
          $esProg = (string)$r['estado'] === 'programada';
          $decs = json_decode((string)($r['decisiones'] ?? '[]'), true) ?: []; ?>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <div class="flex flex-wrap items-center gap-2 mb-2">
          <?= pj_badge(pj_estados_revision(), $r['estado']) ?>
          <span class="text-[13px] font-bold text-primary"><?= s(pj_date_es($r['fecha'])) ?></span>
          <?php if (!empty($r['responsable_user_id'])): ?>
            <span class="text-[11.5px] text-secondary inline-flex items-center gap-1"><?= pj_avatar((int)$r['responsable_user_id'], 'w-5 h-5') ?><?= s($users[(int)$r['responsable_user_id']] ?? '') ?></span>
          <?php endif; ?>
          <span class="flex-1"></span>
          <button type="button" data-pj-del data-action="revision_delete" data-id="<?= (int)$r['id'] ?>"
                  data-msg="Se eliminará la revisión del <?= s(pj_date_es($r['fecha'])) ?><?= $esProg ? '' : ' y su acta' ?>."
                  class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" title="Eliminar revisión"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
        </div>
        <?php if ($esProg): ?>
        <form hx-post="<?= s($actUrl('revision_acta', 'revisiones')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-2">
          <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
          <div>
            <div class="flex items-center justify-between mb-1">
              <?= pj_label('Acta de la revisión', true, 'pj-acta-' . (int)$r['id']) ?>
              <button type="button" data-pj-rev-ia data-rev-id="<?= (int)$r['id'] ?>"
                      class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
                <i data-lucide="sparkles" class="w-3 h-3"></i>Borrador IA</button>
            </div>
          <textarea id="pj-acta-<?= (int)$r['id'] ?>" name="acta" rows="4" class="<?= pj_input_cls($errors, 'acta_' . (int)$r['id'], 'textarea') ?>"
                      placeholder="Qué se ha revisado, estado, próximos pasos…"><?= isset($errors['acta_' . (int)$r['id']]) ? s($old['acta'] ?? '') : '' ?></textarea>
            <?= pj_field_error($errors, 'acta_' . (int)$r['id']) ?>
          </div>
          <div>
            <?= pj_label('Decisiones (una por línea)', false, 'pj-acta-decisiones-' . (int)$r['id']) ?>
            <textarea id="pj-acta-decisiones-<?= (int)$r['id'] ?>" name="decisiones" rows="2" class="<?= pj_input_cls([], '_', 'textarea') ?>" placeholder="Ej. Aplazar entrega v2 al día 15&#10;Contratar refuerzo frontend"><?= isset($errors['acta_' . (int)$r['id']]) ? s($old['decisiones'] ?? '') : '' ?></textarea>
          </div>
          <div class="flex justify-end">
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
              <i data-lucide="calendar-check" class="w-3.5 h-3.5"></i>Registrar acta</button>
          </div>
          <p class="text-[10.5px] text-secondary">Al registrar el acta se programa automáticamente la siguiente revisión según la cadencia (<?= s(pj_cadencias()[(string)$p['cadencia_revision']]['label'] ?? '') ?>).</p>
        </form>
        <?php else: ?>
        <div class="text-[12.5px] text-primary leading-relaxed"><?= nl2br(s($r['acta'])) ?></div>
        <?php if ($decs): ?>
        <div class="mt-2">
          <p class="text-[11px] font-bold text-secondary uppercase tracking-wide mb-1">Decisiones</p>
          <ul class="space-y-0.5">
            <?php foreach ($decs as $dec): ?>
            <li class="text-[12px] text-primary flex items-start gap-1.5"><i data-lucide="check" data-ds-accent="success" data-ds-accent-role="text" class="w-3.5 h-3.5 shrink-0" style="margin-top:2px"></i><?= s($dec) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <?php endif; ?>
        <p class="text-[11px] text-secondary mt-2">Acta registrada por <span class="font-semibold"><?= s($r['autor_nombre'] ?: '—') ?></span> · <?= s(pj_datetime_es($r['realizada_at'])) ?></p>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

<?php // ═════════════════════════════════════════════════════════════════════
      // TAB HORAS (presupuesto + timesheet + cronómetro)
      // ═════════════════════════════════════════════════════════════════════
elseif ($tab === 'horas'):
    $puedeGestionar = pj_can('gestionar');
    $resumenH = pj_horas_resumen($pdo, $id);
    $tareasOpts = [];
    try {
        $st = $pdo->prepare('SELECT id, titulo, parent_id FROM pj_tareas WHERE proyecto_id = ? ORDER BY orden, id');
        $st->execute([$id]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $tareasOpts[(int)$t['id']] = (!empty($t['parent_id']) ? '↳ ' : '') . (string)$t['titulo'];
        }
    } catch (Throwable $e) {}

    // Filtros del histórico
    $hTarea   = (int)($_GET['htarea'] ?? 0);
    $hPersona = (int)($_GET['hpersona'] ?? 0);
    $hDesde   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['hdesde'] ?? '')) ? (string)$_GET['hdesde'] : '';
    $hHasta   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['hhasta'] ?? '')) ? (string)$_GET['hhasta'] : '';
    $whereH = 'h.proyecto_id = ?'; $paramsH = [$id];
    if ($hTarea > 0)     { $whereH .= ' AND h.tarea_id = ?'; $paramsH[] = $hTarea; }
    if ($hPersona > 0)   { $whereH .= ' AND h.user_id = ?';  $paramsH[] = $hPersona; }
    if ($hDesde !== '')  { $whereH .= ' AND h.fecha >= ?';   $paramsH[] = $hDesde; }
    if ($hHasta !== '')  { $whereH .= ' AND h.fecha <= ?';   $paramsH[] = $hHasta; }
    $horasRows = []; $totalFiltrado = 0.0;
    try {
        $st = $pdo->prepare("SELECT h.*, t.titulo AS tarea_titulo FROM pj_horas h LEFT JOIN pj_tareas t ON t.id = h.tarea_id WHERE $whereH ORDER BY h.fecha DESC, h.id DESC LIMIT 200");
        $st->execute($paramsH);
        $horasRows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($horasRows as $hr) $totalFiltrado += (float)$hr['horas'];
    } catch (Throwable $e) {}
    $horasErr = array_filter($errors, fn($k) => strpos($k, 'horas_') === 0, ARRAY_FILTER_USE_KEY);
    $pctConsumo = $resumenH['presupuestadas'] > 0 ? min(100, $resumenH['registradas'] / $resumenH['presupuestadas'] * 100) : 0;
?>
  <div data-ds-tone="warning" class="mb-3 flex items-center gap-2 rounded-xl border px-3 py-2">
    <i data-lucide="info" data-ds-accent="warning" data-ds-accent-role="text" class="w-4 h-4 shrink-0"></i>
    <p class="text-[12px] font-medium">Registro interno de horas de desarrollo — no se envía a Facturas.</p>
  </div>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="space-y-4">
      <!-- Presupuesto -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="wallet" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Presupuesto del proyecto</h3>
        <?php if ($puedeGestionar): ?>
        <form hx-post="<?= s($actUrl('presupuesto_save', 'horas')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 gap-2 items-end">
          <input type="hidden" name="proyecto_id" value="<?= $id ?>">
          <div>
            <?= pj_label('Importe (€)', false, 'pj-presupuesto-importe') ?>
            <input name="presupuesto_importe" value="<?= s(isset($errors['presu_importe']) || isset($errors['presu_horas']) ? ($old['presupuesto_importe'] ?? '') : ($p['presupuesto_importe'] !== null ? str_replace('.', ',', (string)$p['presupuesto_importe']) : '')) ?>"
                   id="pj-presupuesto-importe" class="<?= pj_input_cls($errors, 'presu_importe') ?>" placeholder="0,00" inputmode="decimal">
            <?= pj_field_error($errors, 'presu_importe') ?>
          </div>
          <div>
            <?= pj_label('Horas', false, 'pj-presupuesto-horas') ?>
            <input name="presupuesto_horas" value="<?= s(isset($errors['presu_importe']) || isset($errors['presu_horas']) ? ($old['presupuesto_horas'] ?? '') : ($p['presupuesto_horas'] !== null ? str_replace('.', ',', (string)$p['presupuesto_horas']) : '')) ?>"
                   id="pj-presupuesto-horas" class="<?= pj_input_cls($errors, 'presu_horas') ?>" placeholder="0" inputmode="decimal">
            <?= pj_field_error($errors, 'presu_horas') ?>
          </div>
          <div class="col-span-2"><button type="submit" class="w-full <?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar presupuesto</button></div>
        </form>
        <?php else: ?>
        <p class="text-[12.5px] text-primary">Importe: <span class="font-bold"><?= s(pj_money($p['presupuesto_importe'])) ?></span> · Horas: <span class="font-bold"><?= s(pj_horas_fmt($p['presupuesto_horas'])) ?></span></p>
        <p class="text-[11px] text-secondary mt-1">Solo el perfil con permiso «gestionar» puede modificar el presupuesto.</p>
        <?php endif; ?>
      </div>

      <!-- Acumulado vs presupuesto -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="gauge" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Acumulado vs presupuestadas</h3>
        <p class="text-[13px] text-primary mb-1"><span class="font-bold"><?= s(pj_horas_fmt($resumenH['registradas'])) ?></span>
          <span class="text-secondary">de <?= $resumenH['presupuestadas'] > 0 ? s(pj_horas_fmt($resumenH['presupuestadas'])) : 'presupuesto sin definir' ?></span></p>
        <?php if ($resumenH['presupuestadas'] > 0): ?>
          <?= pj_progress_bar($pctConsumo, $resumenH['desviacion_pct'] > 0 ? 'red' : ($pctConsumo > 85 ? 'amber' : 'emerald')) ?>
          <p data-ds-accent="<?= $resumenH['desviacion_pct'] > 0 ? 'danger' : 'success' ?>" data-ds-accent-role="text" class="text-[11.5px] mt-1.5 font-semibold">
            Desviación: <?= $resumenH['desviacion_pct'] > 0 ? '+' : '' ?><?= s(str_replace('.', ',', (string)$resumenH['desviacion_pct'])) ?>%</p>
        <?php endif; ?>
        <?php if ($resumenH['por_usuario']): ?>
        <div class="mt-3 space-y-1">
          <p class="text-[10.5px] uppercase tracking-wide text-secondary font-semibold">Por persona</p>
          <?php foreach (array_slice($resumenH['por_usuario'], 0, 6) as $pu): ?>
          <div class="flex items-center justify-between text-[12px]"><span class="text-primary"><?= s($pu['nombre']) ?></span><span class="font-semibold text-primary"><?= s(pj_horas_fmt($pu['horas'])) ?></span></div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Cronómetro -->
      <div id="pj-guide-cronometro" class="bg-surface rounded-xl border border-secondary/10 p-4"
           x-data="{ run: false, t0: 0, acc: 0, disp: '00:00:00', iv: null,
                     fmt(s) { const h = String(Math.floor(s/3600)).padStart(2,'0'), m = String(Math.floor(s%3600/60)).padStart(2,'0'), x = String(Math.floor(s%60)).padStart(2,'0'); return h+':'+m+':'+x; },
                     tick() { this.disp = this.fmt(this.acc + (this.run ? (Date.now()-this.t0)/1000 : 0)); },
                     start() { this.t0 = Date.now(); this.run = true; this.iv = setInterval(() => this.tick(), 500); },
                     stop() {
                       clearInterval(this.iv); this.acc += (Date.now()-this.t0)/1000; this.run = false; this.tick();
                       const horas = Math.max(0.01, Math.round(this.acc/3600*100)/100);
                       const f = document.getElementById('pj-horas-horas'); if (f) f.value = String(horas).replace('.', ',');
                       const o = document.getElementById('pj-horas-origen'); if (o) o.value = 'cronometro';
                       pjToast('Cronómetro parado: ' + String(horas).replace('.', ',') + ' h precargadas en el formulario.', 'success');
                     },
                     reset() { clearInterval(this.iv); this.run = false; this.acc = 0; this.disp = '00:00:00'; } }">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="timer" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Cronómetro</h3>
        <p class="text-3xl font-bold text-primary tabular-nums text-center my-3" x-text="disp">00:00:00</p>
        <div class="flex justify-center gap-2">
          <button type="button" x-show="!run" @click="start()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>"><i data-lucide="play" class="w-3.5 h-3.5"></i>Iniciar</button>
          <button type="button" x-show="run" style="display:none" @click="stop()" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>"><i data-lucide="square" class="w-3.5 h-3.5"></i>Parar</button>
          <button type="button" @click="reset()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Reiniciar</button>
        </div>
        <p class="text-[10.5px] text-secondary text-center mt-2">Al parar, las horas (en decimal) se precargan en el formulario con origen «Cronómetro».</p>
      </div>
    </div>

    <div class="xl:col-span-2 space-y-4">
      <!-- Alta manual -->
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="plus-circle" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Registrar horas</h3>
        <form hx-post="<?= s($actUrl('horas_save', 'horas')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="grid grid-cols-2 md:grid-cols-5 gap-2 items-end">
          <input type="hidden" name="proyecto_id" value="<?= $id ?>">
          <input type="hidden" id="pj-horas-origen" name="origen" value="<?= s($horasErr ? ($old['origen'] ?? 'manual') : 'manual') ?>">
          <div>
            <?= pj_label('Fecha', true, 'pj-horas-fecha') ?>
            <input id="pj-horas-fecha" type="date" name="fecha" value="<?= s($horasErr ? ($old['fecha'] ?? date('Y-m-d')) : date('Y-m-d')) ?>" class="<?= pj_input_cls($errors, 'horas_fecha') ?>">
            <?= pj_field_error($errors, 'horas_fecha') ?>
          </div>
          <div>
            <?= pj_label('Tarea', false, 'pj-horas-tarea') ?>
            <select id="pj-horas-tarea" name="tarea_id" class="<?= pj_input_cls($errors, 'horas_tarea', 'select') ?>">
              <option value="">— sin tarea —</option>
              <?php foreach ($tareasOpts as $tid => $tt): ?>
                <option value="<?= $tid ?>" <?= $horasErr && (int)($old['tarea_id'] ?? 0) === $tid ? 'selected' : '' ?>><?= s($tt) ?></option>
              <?php endforeach; ?>
            </select>
            <?= pj_field_error($errors, 'horas_tarea') ?>
          </div>
          <div>
            <?= pj_label('Persona', true, 'pj-horas-persona') ?>
            <?php $horasUserSel = $horasErr ? (int)($old['user_id'] ?? 0) : pj_current_user_id(); ?>
            <select id="pj-horas-persona" name="user_id" class="<?= pj_input_cls($errors, 'horas_user', 'select') ?>">
              <?php foreach ($users as $uid => $un): ?>
                <option value="<?= $uid ?>" <?= $horasUserSel === $uid ? 'selected' : '' ?>><?= s($un) ?></option>
              <?php endforeach; ?>
            </select>
            <?= pj_field_error($errors, 'horas_user') ?>
          </div>
          <div>
            <?= pj_label('Horas', true, 'pj-horas-horas') ?>
            <input id="pj-horas-horas" name="horas" value="<?= s($horasErr ? ($old['horas'] ?? '') : '') ?>" class="<?= pj_input_cls($errors, 'horas_horas') ?>" placeholder="Ej. 2,5" inputmode="decimal">
            <?= pj_field_error($errors, 'horas_horas') ?>
          </div>
          <div><button type="submit" class="w-full <?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Registrar</button></div>
          <div class="col-span-2 md:col-span-5">
            <?= pj_label('Nota', false, 'pj-horas-nota') ?>
            <input id="pj-horas-nota" name="nota" value="<?= s($horasErr ? ($old['nota'] ?? '') : '') ?>" class="<?= pj_input_cls([], '_') ?>" placeholder="Qué se ha hecho en este tiempo…">
          </div>
        </form>
      </div>

      <!-- Histórico -->
      <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-secondary/10">
          <h3 class="text-[13px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="list" data-ds-accent="primary" data-ds-accent-role="text" class="w-4 h-4"></i>Histórico
            <span class="text-[11px] font-medium text-secondary">(<?= count($horasRows) ?> registros · <?= s(pj_horas_fmt($totalFiltrado)) ?>)</span></h3>
          <div class="flex items-center gap-2">
            <?= pj_export_menu('router.php?view=proyectos_detalle&action=horas_export&id=' . $id,
                array_filter(['pid' => $id, 'htarea' => $hTarea ?: '', 'hpersona' => $hPersona ?: ''], fn($v) => $v !== '')) ?>
          </div>
        </div>
        <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-trigger="change"
              class="flex flex-wrap items-center gap-2 px-4 py-2.5 border-b border-secondary/10 bg-neutral/30">
          <input type="hidden" name="view" value="proyectos_detalle"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tab" value="horas">
          <select name="htarea" aria-label="Filtrar horas por tarea" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
            <option value="">Todas las tareas</option>
            <?php foreach ($tareasOpts as $tid => $tt): ?><option value="<?= $tid ?>" <?= $hTarea === $tid ? 'selected' : '' ?>><?= s($tt) ?></option><?php endforeach; ?>
          </select>
          <select name="hpersona" aria-label="Filtrar horas por persona" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
            <option value="">Todas las personas</option>
            <?php foreach ($users as $uid => $un): ?><option value="<?= $uid ?>" <?= $hPersona === $uid ? 'selected' : '' ?>><?= s($un) ?></option><?php endforeach; ?>
          </select>
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>" for="pj-horas-desde">Desde</label><input id="pj-horas-desde" type="date" name="hdesde" value="<?= s($hDesde) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>" for="pj-horas-hasta">Hasta</label><input id="pj-horas-hasta" type="date" name="hhasta" value="<?= s($hHasta) ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>">
        </form>
        <div class="overflow-x-auto"><table class="w-full text-[12.5px]">
          <thead class="bg-neutral border-b border-secondary/10"><tr>
            <?= pj_th_plain('Fecha') ?><?= pj_th_plain('Tarea') ?><?= pj_th_plain('Persona') ?><?= pj_th_plain('Horas', 'right') ?><?= pj_th_plain('Nota') ?><?= pj_th_plain('Origen') ?><?= pj_th_plain('', 'right') ?>
          </tr></thead>
          <tbody>
            <?php if (!$horasRows) echo pj_empty(7, 'Sin registros de horas con estos filtros.', 'timer-off'); ?>
            <?php foreach ($horasRows as $hr): ?>
            <tr class="border-b border-secondary/10 hover:bg-tertiary/5">
              <td class="px-3 py-2 whitespace-nowrap"><?= s(pj_date_es($hr['fecha'])) ?></td>
              <td class="px-3 py-2"><?= $hr['tarea_titulo'] !== null ? s($hr['tarea_titulo']) : '<span class="text-secondary">Sin tarea</span>' ?></td>
              <td class="px-3 py-2"><?= s($users[(int)$hr['user_id']] ?? ('Usuario #' . (int)$hr['user_id'])) ?></td>
              <td class="px-3 py-2 text-right font-semibold"><?= s(pj_horas_fmt($hr['horas'])) ?></td>
              <td class="px-3 py-2 text-secondary"><?= $hr['nota'] !== null && $hr['nota'] !== '' ? s(mb_substr((string)$hr['nota'], 0, 60)) : '—' ?></td>
              <td class="px-3 py-2"><?= pj_badge(pj_origenes_horas(), $hr['origen']) ?></td>
              <td class="px-3 py-2 text-right">
                <button type="button" data-pj-del data-action="horas_delete" data-id="<?= (int)$hr['id'] ?>"
                        data-msg="Se eliminará el registro de <?= s(pj_horas_fmt($hr['horas'])) ?> del <?= s(pj_date_es($hr['fecha'])) ?>."
                        class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>" title="Eliminar registro"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    </div>
  </div>

<?php // ═════════════════════════════════════════════════════════════════════
      // TAB NOTAS
      // ═════════════════════════════════════════════════════════════════════
elseif ($tab === 'notas'):
    $notas = [];
    try {
        $st = $pdo->prepare('SELECT * FROM pj_notas WHERE proyecto_id = ? ORDER BY created_at DESC, id DESC LIMIT 100');
        $st->execute([$id]);
        $notas = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
?>
  <div class="max-w-3xl">
    <div class="bg-surface rounded-xl border border-secondary/10 p-4 mb-4">
      <h3 class="text-[13px] font-bold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="sticky-note" data-ds-accent="primary" data-ds-accent-role="icon" class="w-4 h-4"></i>Nueva nota</h3>
      <form hx-post="<?= s($actUrl('nota_save', 'notas')) ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-2">
        <input type="hidden" name="proyecto_id" value="<?= $id ?>">
        <textarea name="body" rows="3" aria-label="Texto de la nota" class="<?= pj_input_cls($errors, 'nota_body', 'textarea') ?>" placeholder="Apunta acuerdos, contexto, avisos internos…"><?= s(isset($errors['nota_body']) ? ($old['body'] ?? '') : '') ?></textarea>
        <?= pj_field_error($errors, 'nota_body') ?>
        <div class="flex justify-end"><button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">Guardar nota</button></div>
      </form>
    </div>
    <div class="space-y-3">
      <?php if (!$notas): ?>
        <div class="bg-surface rounded-xl border border-secondary/10 p-8 text-center text-[12.5px] text-secondary">
          <i data-lucide="notebook" data-ds-accent="secondary" data-ds-accent-role="icon" class="w-6 h-6 mx-auto mb-2"></i>Sin notas todavía. La primera nota del proyecto se guarda con tu nombre y fecha.
        </div>
      <?php endif; ?>
      <?php foreach ($notas as $n): ?>
      <div class="bg-surface rounded-xl border border-secondary/10 p-4">
        <div class="flex items-center gap-2 mb-1.5">
          <?= pj_avatar((int)($n['autor_user_id'] ?? 0) ?: (string)$n['autor_nombre'], 'w-6 h-6') ?>
          <span class="text-[12.5px] font-bold text-primary"><?= s($n['autor_nombre'] ?: '—') ?></span>
          <span class="text-[11px] text-secondary" title="<?= s(pj_datetime_es($n['created_at'])) ?>"><?= s(pj_ago($n['created_at'])) ?></span>
          <span class="flex-1"></span>
          <button type="button" data-pj-del data-action="nota_delete" data-id="<?= (int)$n['id'] ?>"
                  data-msg="Se eliminará esta nota de <?= s($n['autor_nombre'] ?: 'autor desconocido') ?>."
                  class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" title="Eliminar nota"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
        </div>
        <p class="text-[13px] text-primary leading-relaxed"><?= nl2br(s($n['body'])) ?></p>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

<?php // ═════════════════════════════════════════════════════════════════════
      // TAB TICKETS
      // ═════════════════════════════════════════════════════════════════════
elseif ($tab === 'tickets'):
    $coreTicketsDisponible = pj_core_table_detect(['tickets', 'crm_tickets', 'support_tickets', 'core_tickets']) !== null;
    $clienteTickets = $coreTicketsDisponible ? pj_core_tickets((int)($p['client_id'] ?? 0)) : [];
    $links = [];
    try {
        $st = $pdo->prepare('SELECT * FROM pj_ticket_links WHERE proyecto_id = ? ORDER BY id DESC');
        $st->execute([$id]);
        $links = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
    $linkedIds = [];
    foreach ($links as $l) $linkedIds[(string)$l['ticket_tabla'] . '#' . (int)$l['ticket_id']] = true;
?>
  <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10">
        <h3 class="text-[13px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="link" data-ds-accent="primary" data-ds-accent-role="icon" class="w-4 h-4"></i>Tickets vinculados al proyecto</h3>
      </div>
      <div class="divide-y divide-secondary/10">
        <?php if (!$links): ?><p class="px-4 py-6 text-center text-[12.5px] text-secondary">Ningún ticket vinculado todavía.</p><?php endif; ?>
        <?php foreach ($links as $l): ?>
        <div class="flex flex-wrap items-center gap-3 px-4 py-2.5">
          <i data-lucide="ticket" data-ds-accent="secondary" data-ds-accent-role="icon" class="w-4 h-4 shrink-0"></i>
          <span class="text-[12.5px] font-semibold text-primary flex-1"><?= s($l['titulo_cache'] ?: ('Ticket #' . (int)$l['ticket_id'])) ?></span>
          <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= s($l['ticket_tabla']) ?> #<?= (int)$l['ticket_id'] ?></span>
          <span class="text-[11px] text-secondary"><?= s(pj_ago($l['created_at'])) ?></span>
          <button type="button" data-pj-del data-action="ticket_unlink" data-id="<?= (int)$l['id'] ?>"
                  data-msg="Se desvinculará el ticket «<?= s($l['titulo_cache'] ?: ('#' . (int)$l['ticket_id'])) ?>» del proyecto (el ticket del CRM no se toca)."
                  class="<?= htmlspecialchars(ui_button_classes('danger', 'sm', true), ENT_QUOTES) ?>" title="Desvincular"><i data-lucide="unlink" class="w-3.5 h-3.5"></i></button>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10">
        <h3 class="text-[13px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="life-buoy" data-ds-accent="primary" data-ds-accent-role="icon" class="w-4 h-4"></i>Tickets del cliente <span class="text-secondary font-medium">(<?= s($clienteNombre) ?>)</span></h3>
      </div>
      <?php if (!$coreTicketsDisponible): ?>
        <div class="px-4 py-8 text-center">
          <i data-lucide="plug-zap" data-ds-accent="secondary" data-ds-accent-role="icon" class="w-6 h-6 mx-auto mb-2"></i>
          <p class="text-[12.5px] text-secondary">El CRM no expone el módulo de <span class="font-semibold">Tickets</span> en este entorno,<br>así que no es posible listar ni vincular tickets del cliente.</p>
        </div>
      <?php elseif (!$clienteTickets): ?>
        <p class="px-4 py-6 text-center text-[12.5px] text-secondary">Este cliente no tiene tickets en el CRM.</p>
      <?php else: ?>
      <div class="divide-y divide-secondary/10">
        <?php foreach ($clienteTickets as $t): $ya = isset($linkedIds[$t['tabla'] . '#' . (int)$t['id']]); ?>
        <div class="flex flex-wrap items-center gap-3 px-4 py-2.5">
          <i data-lucide="ticket" data-ds-accent="secondary" data-ds-accent-role="icon" class="w-4 h-4 shrink-0"></i>
          <span class="text-[12.5px] font-semibold text-primary flex-1"><?= s($t['titulo'] ?: ('Ticket #' . (int)$t['id'])) ?></span>
          <?php if ($t['estado'] !== ''): ?><span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'sm'), ENT_QUOTES) ?>"><?= s($t['estado']) ?></span><?php endif; ?>
          <?php if ($ya): ?>
            <span data-ds-accent="success" data-ds-accent-role="text" class="text-[11px] font-semibold inline-flex items-center gap-1"><i data-lucide="check" class="w-3 h-3"></i>Vinculado</span>
          <?php else: ?>
            <button type="button" data-pj-ticket-link data-ticket-id="<?= (int)$t['id'] ?>"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex items-center gap-1">
              <i data-lucide="link" class="w-3 h-3"></i>Vincular</button>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

<?php // ═════════════════════════════════════════════════════════════════════
      // TAB AUDITORÍA
      // ═════════════════════════════════════════════════════════════════════
elseif ($tab === 'auditoria'):
    $aEnt = (string)($_GET['a_ent'] ?? '');
    $aAcc = (string)($_GET['a_acc'] ?? '');
    $entidades = []; $acciones = [];
    try {
        $st = $pdo->prepare('SELECT DISTINCT entidad FROM pj_auditoria WHERE proyecto_id = ? ORDER BY entidad');
        $st->execute([$id]);
        $entidades = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'entidad');
        $st = $pdo->prepare('SELECT DISTINCT accion FROM pj_auditoria WHERE proyecto_id = ? ORDER BY accion');
        $st->execute([$id]);
        $acciones = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'accion');
    } catch (Throwable $e) {}
    $whereA = 'proyecto_id = ?'; $paramsA = [$id];
    if ($aEnt !== '' && in_array($aEnt, $entidades, true)) { $whereA .= ' AND entidad = ?'; $paramsA[] = $aEnt; }
    if ($aAcc !== '' && in_array($aAcc, $acciones, true)) { $whereA .= ' AND accion = ?'; $paramsA[] = $aAcc; }
    $audit = [];
    try {
        $st = $pdo->prepare("SELECT * FROM pj_auditoria WHERE $whereA ORDER BY created_at DESC, id DESC LIMIT 300");
        $st->execute($paramsA);
        $audit = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
    $destacadas = ['fecha', 'asignar', 'dependencia']; // requisito: destacar fechas/responsables/dependencias
?>
  <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-secondary/10">
      <h3 class="text-[13px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="history" data-ds-accent="primary" data-ds-accent-role="icon" class="w-4 h-4"></i>Auditoría del proyecto
        <span class="text-[11px] font-medium text-secondary">(<?= count($audit) ?> registros)</span></h3>
      <form hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-trigger="change" class="flex items-center gap-2">
        <input type="hidden" name="view" value="proyectos_detalle"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tab" value="auditoria">
        <select name="a_ent" aria-label="Filtrar auditoría por entidad" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
          <option value="">Todas las entidades</option>
          <?php foreach ($entidades as $e): ?><option value="<?= s($e) ?>" <?= $aEnt === $e ? 'selected' : '' ?>><?= s(str_replace('pj_', '', $e)) ?></option><?php endforeach; ?>
        </select>
        <select name="a_acc" aria-label="Filtrar auditoría por acción" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
          <option value="">Todas las acciones</option>
          <?php foreach ($acciones as $a): ?><option value="<?= s($a) ?>" <?= $aAcc === $a ? 'selected' : '' ?>><?= s($a) ?></option><?php endforeach; ?>
        </select>
      </form>
    </div>
    <div class="overflow-x-auto"><table class="w-full text-[12px]">
      <thead class="bg-neutral border-b border-secondary/10"><tr>
        <?= pj_th_plain('Cuándo') ?><?= pj_th_plain('Quién') ?><?= pj_th_plain('Entidad') ?><?= pj_th_plain('Acción') ?><?= pj_th_plain('Campo') ?><?= pj_th_plain('Cambio') ?>
      </tr></thead>
      <tbody>
        <?php if (!$audit) echo pj_empty(6, 'Sin actividad registrada con estos filtros.', 'history'); ?>
        <?php foreach ($audit as $a): $hot = in_array((string)$a['accion'], $destacadas, true); ?>
        <tr class="border-b border-secondary/10 <?= $hot ? '' : 'hover:bg-tertiary/5' ?>" <?= $hot ? 'data-ds-tone="warning"' : '' ?>>
          <td class="px-3 py-2 whitespace-nowrap text-secondary" title="<?= s(pj_datetime_es($a['created_at'])) ?>"><?= s(pj_ago($a['created_at'])) ?></td>
          <td class="px-3 py-2 font-semibold text-primary"><?= s($a['user_name'] ?: 'Sistema') ?></td>
          <td class="px-3 py-2"><?= s(str_replace('pj_', '', (string)$a['entidad'])) ?> <span class="text-secondary">#<?= (int)$a['entidad_id'] ?></span></td>
          <td class="px-3 py-2">
            <?php if ($hot): ?>
              <span class="<?= htmlspecialchars(ui_badge_classes('warning', 'soft', 'sm'), ENT_QUOTES) ?>">
                <i data-lucide="<?= $a['accion'] === 'fecha' ? 'calendar' : ($a['accion'] === 'asignar' ? 'user-check' : 'git-branch') ?>" class="w-3 h-3"></i><?= s($a['accion']) ?></span>
            <?php else: ?>
              <span class="text-[11.5px] text-primary"><?= s($a['accion']) ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-2 text-secondary"><?= s($a['campo'] ?? '—') ?></td>
          <td class="px-3 py-2">
            <?php if ($a['valor_old'] !== null || $a['valor_new'] !== null): ?>
              <span class="text-secondary"><?= s(mb_substr((string)($a['valor_old'] ?? '—'), 0, 40)) ?></span>
              <i data-lucide="arrow-right" data-ds-accent="secondary" data-ds-accent-role="icon" class="w-3 h-3 inline"></i>
              <span class="font-semibold text-primary"><?= s(mb_substr((string)($a['valor_new'] ?? '—'), 0, 40)) ?></span>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="px-4 py-2.5 text-[11px] text-secondary border-t border-secondary/10">Las filas destacadas en ámbar son cambios de <span class="font-semibold">fechas, responsables o dependencias</span>.</p>
  </div>
<?php endif; ?>

  <!-- Modal Resumen IA (lo llena pjPost ia_resumen) -->
  <div id="pj-ia-modal" class="fixed inset-0 z-[350] items-center justify-center p-4 hidden" style="display:none;background:var(--core-pines-modal-backdrop)">
    <div class="bg-surface rounded-xl shadow-2xl border border-secondary/10 w-full p-5" style="max-width:640px;max-height:80vh;overflow-y:auto">
      <div class="flex items-center justify-between mb-3">
        <h3 class="text-[14px] font-bold text-primary flex items-center gap-1.5"><i data-lucide="sparkles" data-ds-accent="primary" data-ds-accent-role="icon" class="w-4 h-4"></i>Resumen de estado (IA)</h3>
        <button type="button" data-pj-ia-close class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-4 h-4"></i></button>
      </div>
      <div id="pj-ia-modal-body" class="text-[13px] text-primary leading-relaxed" style="white-space:pre-wrap">Generando resumen…</div>
    </div>
  </div>

  <!-- Asistente conversacional del proyecto (Alpine + fetch ia_chat) -->
  <div x-data="{ open: false, q: '', busy: false, msgs: [],
                 send() {
                   const t = this.q.trim(); if (!t || this.busy) return;
                   this.msgs.push({ de: 'yo', texto: t }); this.q = ''; this.busy = true;
                   const box = this.$refs.chatbox;
                   pjPost('router.php?view=proyectos_detalle&action=ia_chat&id=<?= $id ?>&tab=<?= s($tab) ?>', { pid: <?= $id ?>, pregunta: t }, (j) => {
                     this.busy = false;
                     this.msgs.push({ de: 'ia', texto: (j && (j.respuesta || j.msg)) || 'Sin respuesta.' });
                     this.$nextTick(() => { if (box) box.scrollTop = box.scrollHeight; });
                   });
                   this.$nextTick(() => { if (box) box.scrollTop = box.scrollHeight; });
                 } }"
       class="fixed z-[300]" style="right:18px;bottom:18px">
    <div x-show="open" style="display:none;width:340px;max-width:calc(100vw - 36px)" x-transition
         class="bg-surface rounded-xl shadow-2xl border border-secondary/10 mb-2 overflow-hidden">
      <div class="flex items-center justify-between px-3 py-2.5 bg-tertiary text-on_primary">
        <p class="text-[12.5px] font-bold flex items-center gap-1.5"><i data-lucide="bot" class="w-4 h-4"></i>Asistente del proyecto</p>
        <button type="button" @click="open = false" class="<?= htmlspecialchars(ui_button_classes('ghost', 'sm', true), ENT_QUOTES) ?>"><i data-lucide="x" class="w-3.5 h-3.5"></i></button>
      </div>
      <div x-ref="chatbox" class="p-3 space-y-2 overflow-y-auto" style="height:280px">
        <template x-if="msgs.length === 0">
          <p class="text-[11.5px] text-secondary leading-relaxed">Pregúntame sobre este proyecto: «¿qué falta para el hito X?», «tareas vencidas», «¿quién está sobrecargado?», «¿cuándo acaba?», «riesgos», «bloqueos», «horas»…</p>
        </template>
        <template x-for="(m, i) in msgs" :key="i">
          <div :class="m.de === 'yo' ? 'text-right' : 'text-left'">
            <span class="inline-block px-2.5 py-1.5 rounded-lg text-[12px] leading-snug" style="max-width:85%;white-space:pre-wrap;text-align:left"
                  :class="m.de === 'yo' ? 'bg-tertiary text-on_primary' : 'bg-neutral text-primary'" x-text="m.texto"></span>
          </div>
        </template>
        <p x-show="busy" style="display:none" class="text-[11px] text-secondary">El asistente está consultando los datos…</p>
      </div>
      <form @submit.prevent="send()" class="flex items-center gap-2 border-t border-secondary/10 p-2">
        <input x-model="q" aria-label="Pregunta sobre el proyecto" placeholder="Escribe tu pregunta…" class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?> flex-1">
        <button type="submit" :disabled="busy" class="<?= htmlspecialchars(ui_button_classes('ghost', 'md', true), ENT_QUOTES) ?> disabled:opacity-50"><i data-lucide="send" class="w-3.5 h-3.5"></i></button>
      </form>
    </div>
    <button type="button" id="pj-guide-asistente" @click="open = !open; $nextTick(() => pjIcons())"
            class="<?= htmlspecialchars(ui_button_classes('primary', 'md', true), ENT_QUOTES) ?> w-12 h-12 rounded-full shadow-lg flex items-center justify-center" title="Asistente IA del proyecto" style="margin-left:auto">
      <i data-lucide="bot" class="w-5 h-5"></i>
    </button>
  </div>
</div>

<script data-fragment-script="pj-detalle">
(function () {
  if (window.__pjDetalleInit) return;
  window.__pjDetalleInit = true;

  function root() { return document.getElementById('pj-detalle-root'); }
  function pid() { var r = root(); return r ? r.getAttribute('data-pid') : ''; }
  function tab() { var r = root(); return r ? r.getAttribute('data-tab') : 'resumen'; }
  function actionUrl(a) { return 'router.php?view=proyectos_detalle&id=' + pid() + '&action=' + a + '&tab=' + tab(); }
  function reload() {
    if (window.htmx) htmx.ajax('GET', 'router.php?view=proyectos_detalle&id=' + pid() + '&tab=' + tab(), { target: '#main-content', swap: 'innerHTML' });
  }
  function iaModal(show) {
    var m = document.getElementById('pj-ia-modal');
    if (!m) return;
    m.style.display = show ? 'flex' : 'none';
    m.classList.toggle('hidden', !show);
  }

  // Cambio rápido de fase (cabecera)
  document.addEventListener('change', function (e) {
    if (!e.target.matches('[data-pj-fase-select]') || !root()) return;
    pjPost(actionUrl('proyecto_fase'), { id: pid(), fase: e.target.value }, function (j) { if (j && j.ok) reload(); });
  });

  document.addEventListener('click', function (e) {
    if (!root()) return;

    // Eliminaciones y desvinculaciones genéricas (confirmación SIEMPRE)
    var del = e.target.closest('[data-pj-del]');
    if (del) {
      pjConfirm(del.getAttribute('data-msg') || '¿Eliminar el registro?', function () {
        pjPost(actionUrl(del.getAttribute('data-action')), { id: del.getAttribute('data-id') }, function (j) { if (j && j.ok) reload(); });
      });
      return;
    }

    // Transición de estado de hito
    var he = e.target.closest('[data-pj-hito-estado]');
    if (he) {
      pjPost(actionUrl('hito_estado'), { id: he.getAttribute('data-id'), estado: he.getAttribute('data-estado') }, function (j) { if (j && j.ok) reload(); });
      return;
    }

    // Guardar como plantilla (confirmación no destructiva)
    if (e.target.closest('[data-pj-plantilla]')) {
      pjConfirm('Se serializará la estructura actual del proyecto (iniciativas, listas, tareas, hitos) como plantilla reutilizable sin fechas concretas.', function () {
        pjPost(actionUrl('proyecto_plantilla'), { id: pid() });
      }, { danger: false, title: 'Guardar como plantilla', okLabel: 'Crear plantilla' });
      return;
    }

    // Resumen IA (modal)
    if (e.target.closest('[data-pj-resumen-ia]')) {
      iaModal(true);
      var body = document.getElementById('pj-ia-modal-body');
      if (body) body.textContent = 'Generando resumen con los datos reales del proyecto…';
      pjPost(actionUrl('ia_resumen'), { pid: pid() }, function (j) {
        if (body) body.textContent = (j && j.ok && j.resumen) ? j.resumen : ((j && j.msg) || 'No se pudo generar el resumen.');
      });
      return;
    }
    if (e.target.closest('[data-pj-ia-close]')) { iaModal(false); return; }
    var ov = document.getElementById('pj-ia-modal');
    if (ov && e.target === ov) { iaModal(false); return; }

    // Borrador IA del acta de una revisión
    var ria = e.target.closest('[data-pj-rev-ia]');
    if (ria) {
      var ta = document.getElementById('pj-acta-' + ria.getAttribute('data-rev-id'));
      if (ta) ta.value = 'Generando borrador…';
      pjPost(actionUrl('revision_ia'), { pid: pid() }, function (j) {
        if (!ta) return;
        ta.value = (j && j.ok && j.acta) ? j.acta : '';
        if (!(j && j.ok)) pjToast((j && j.msg) || 'No se pudo generar el borrador.', 'error');
      });
      return;
    }

    // Recalcular predicción de fin (ia_prediccion)
    if (e.target.closest('[data-pj-pred-refresh]')) {
      var pt = document.getElementById('pj-pred-texto');
      if (pt) pt.textContent = 'Recalculando…';
      pjPost(actionUrl('ia_prediccion'), { pid: pid() }, function (j) {
        if (!pt) return;
        pt.textContent = (j && j.texto) ? j.texto : ((j && j.msg) || 'No se pudo calcular la predicción.');
      });
      return;
    }

    // Vincular ticket del cliente
    var tl = e.target.closest('[data-pj-ticket-link]');
    if (tl) {
      pjPost(actionUrl('ticket_link'), { proyecto_id: pid(), ticket_id: tl.getAttribute('data-ticket-id') }, function (j) { if (j && j.ok) reload(); });
      return;
    }
  });
})();
</script>
<script data-fragment-script="pj-guide-steps-detalle">
window.pjGuideSteps = window.pjGuideSteps || {};
window.pjGuideSteps.detalle = [
  { sel: null, title: 'Ficha del proyecto', text: 'Ficha completa de este proyecto: cabecera con fase, salud y avance, y 8 pestañas con iniciativas, entregas, riesgos, revisiones, horas, notas, tickets y auditoría.' },
  { sel: '#pj-guide-cronograma', title: 'Cronograma', text: 'Abre el cronograma detallado del proyecto (tareas, dependencias, listas de trabajo), el nivel de detalle por debajo de las iniciativas de este roadmap.' },
  { sel: '#pj-guide-resumen-ia', title: 'Resumen IA', text: 'Genera un resumen automático del estado actual del proyecto (avance, riesgos, bloqueos) a partir de los datos reales, en lenguaje natural.' },
  { sel: '#pj-guide-plantilla', title: 'Guardar como plantilla', text: 'Congela la estructura de este proyecto (iniciativas, tareas, hitos) como plantilla reutilizable, para poder arrancar futuros proyectos similares desde el roadmap sin montarlos desde cero.' },
  { sel: '#pj-guide-export-horas', title: 'Exportar horas', text: 'Descarga el registro de horas de este proyecto en Excel o PDF.' },
  { sel: '#pj-guide-cabecera', title: 'Cabecera del proyecto', text: 'La fase se cambia al vuelo desde el desplegable, sin pasar por un formulario. El semáforo de salud (verde/ámbar/rojo) se calcula solo — pasa el ratón por encima para ver los motivos. El avance global se calcula desde el cronograma.' },
  { sel: '#pj-guide-tabs', title: 'Pestañas del proyecto', text: 'Resumen (objetivo, iniciativas, predicción y desviación), Entregas (hitos y documentos), Riesgos, Revisiones (actas periódicas), Horas (presupuesto y registro), Notas, Tickets (vinculación con soporte del CRM) y Auditoría (historial completo de cambios).' },
  { sel: '#pj-guide-iniciativas', title: 'Iniciativas del roadmap', text: 'Los bloques de trabajo de alto nivel que forman el roadmap de este proyecto (lo que se ve como barras de color en el listado). Cada una tiene su propio responsable y rango de fechas.' },
  { sel: '#pj-guide-prediccion', title: 'Predicción de fin', text: 'Estima la fecha de fin real según el ritmo de avance registrado hasta ahora (no la fecha objetivo planificada), y la compara con el objetivo. «Recalcular» la actualiza al momento.' },
  { sel: '#pj-guide-desviacion', title: 'Desviación vs baseline', text: 'Compara el plan actual con la «baseline» (foto congelada del cronograma en un momento dado, desde la pestaña Cronograma) para ver cuántas tareas se han desplazado y cuánto.' },
  { sel: 'a[href*="tab=entregas"]', title: 'Pestaña Entregas', text: 'Hitos del proyecto (entregas con fecha objetivo, algunas con «requiere aprobación» del cliente) y los documentos adjuntos asociados a cada uno.' },
  { sel: '#pj-guide-hitos', title: 'Hitos y entregas', text: 'Cada hito avanza de estado con el botón verde (pendiente → en curso → entregado → aprobado, si requiere aprobación). Solo se puede avanzar hacia adelante.' },
  { sel: '#pj-guide-documentos', title: 'Documentos adjuntos', text: 'Adjunta un fichero del módulo de Medios o simplemente pega una URL externa, y enlázalo opcionalmente a un hito concreto.' },
  { sel: 'a[href*="tab=riesgos"]', title: 'Pestaña Riesgos', text: 'Registro de riesgos con probabilidad × impacto = nivel (1-9): bajo (1-2), medio (3-4) o alto (≥6, dispara alerta automática al responsable). Cada uno lleva su plan de mitigación.' },
  { sel: 'a[href*="tab=revisiones"]', title: 'Pestaña Revisiones', text: 'Reuniones de seguimiento periódicas según la cadencia configurada en el proyecto. Al registrar el acta de una revisión programada, se programa sola la siguiente según esa cadencia. «Borrador IA» redacta un primer texto del acta.' },
  { sel: 'a[href*="tab=horas"]', title: 'Pestaña Horas', text: 'Registro interno de horas de desarrollo (no se envía a Facturas): presupuesto de horas/importe, consumo acumulado por persona, un cronómetro que precarga las horas al parar, y el histórico filtrable con exportación.' },
  { sel: '#pj-guide-cronometro', title: 'Cronómetro', text: 'Inicia, para y reinicia un cronómetro; al pararlo, precarga las horas trabajadas (en decimal) en el formulario de registro con origen «Cronómetro».' },
  { sel: 'a[href*="tab=notas"]', title: 'Pestaña Notas', text: 'Notas internas de contexto, acuerdos o avisos, ordenadas de más reciente a más antigua, cada una firmada con su autor y fecha.' },
  { sel: 'a[href*="tab=tickets"]', title: 'Pestaña Tickets', text: 'Vincula tickets de soporte del cliente (si el CRM tiene ese módulo activo) a este proyecto, para relacionar incidencias de soporte con el trabajo del proyecto.' },
  { sel: 'a[href*="tab=auditoria"]', title: 'Pestaña Auditoría', text: 'Historial completo de cambios del proyecto, filtrable por entidad y por acción. Las filas en ámbar destacan cambios de fechas, responsables o dependencias — los movimientos más sensibles de seguir.' },
  { sel: '#pj-guide-asistente', title: 'Asistente del proyecto', text: 'Un chat flotante que responde preguntas sobre este proyecto en lenguaje natural («¿qué falta para el hito X?», «¿quién está sobrecargado?», «riesgos», «bloqueos»…) usando los datos reales del proyecto.' }
];
</script>
<?= pj_guide_engine_js() ?>
<?= pj_shared_js() ?>
