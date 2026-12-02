<?php
/**
 * Gestión Documental · Ajustes globales del módulo.
 *
 * Secciones:
 *   1. Tipos de operación, fases y checklist por fase  ← centro del módulo
 *   2. Fases genéricas del Kanban (compartidas)
 *   3. Preferencias (vista por defecto)
 *   4. Campos personalizados
 *   5. Pestañas del panel y de la ficha
 *   6. Secciones de la ficha (Resumen)
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/_helpers.php';

$flash = is_array($module_action_result ?? null) ? $module_action_result : null;

$defaultView      = gd_get_default_view($pdo);
$visibleTabs      = gd_get_tabs_visible($pdo);
$panelTabsVisible = gd_get_panel_tabs_visible($pdo);

$sections     = $pdo->query('SELECT * FROM mod_gestdoc_sections ORDER BY orden ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$customFields = $pdo->query('SELECT * FROM mod_gestdoc_custom_fields ORDER BY seccion, orden ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];

$tabsCatalog = gd_tab_definitions();
$panelTabs   = [
    'expedientes' => ['label' => 'Expedientes',       'desc' => 'Vista Kanban/Lista de expedientes'],
    'busqueda'    => ['label' => 'Búsqueda avanzada', 'desc' => 'Filtros multi-criterio y resultados'],
    'actividad'   => ['label' => 'Actividad',         'desc' => 'Cambios de fase, aperturas, bloqueos'],
];

$secEntidades = ['expediente' => 'Expediente', 'cliente' => 'Cliente', 'asunto' => 'Asunto'];
$fieldTypes   = [
    'text' => 'Texto', 'textarea' => 'Área de texto', 'number' => 'Número',
    'date' => 'Fecha', 'select' => 'Desplegable', 'checkbox' => 'Checkbox',
    'url' => 'URL', 'email' => 'Email', 'phone' => 'Teléfono',
];
$phaseColors = ['blue','indigo','violet','fuchsia','amber','orange','rose','emerald','slate'];

// ── Datos para la sección de tipos de operación ────────────────────────────
$allOpTypes  = gd_all_operation_types($pdo);           // slug => label (base + custom)
$baseOpTypes = gd_operation_types();                   // slug => label (solo base)
$customFlows = [];                                      // slug => row (id, visible…)
foreach (gd_get_custom_flows($pdo) as $cf) { $customFlows[(string)$cf['slug']] = $cf; }
$visibleOpTypes = gd_get_visible_operation_types($pdo);

$phasesByOp = [];
foreach (array_keys($allOpTypes) as $opType) {
    $phasesByOp[$opType] = gd_phases_for($pdo, $opType);
}

// Plantillas de checklist agrupadas por (operación, fase)
$templatesByOpPhase = [];
try {
    $tplRows = $pdo->query('SELECT * FROM mod_gestdoc_templates ORDER BY operacion_tipo, phase, orden ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($tplRows as $t) {
        $templatesByOpPhase[(string)$t['operacion_tipo']][(string)$t['phase']][] = $t;
    }
} catch (Throwable $e) { /* tabla no disponible */ }

$genericEdit = !empty($_GET['edit_generic']);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Gestión Documental · Ajustes globales';
    $moduleHeroDescription = 'Gestión operativa de Gestión Documental · Ajustes globales.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="gestdoc" class="space-y-5">

  <?php if ($flash && !empty($flash['ok'])): ?>
    <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600"></i>
      <p class="text-[12px] text-emerald-700"><?= s((string)($flash['message'] ?? 'Cambios guardados.')) ?></p>
    </div>
  <?php elseif ($flash && !empty($flash['error'])): ?>
    <div class="bg-red-500/10 border border-red-500/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="alert-triangle" class="w-4 h-4 text-red-600"></i>
      <p class="text-[12px] text-red-700"><?= s((string)$flash['error']) ?></p>
    </div>
  <?php endif; ?>

  <div class="flex items-center justify-between flex-wrap gap-2">
    <a hx-get="router.php?view=gestdoc_panel" hx-target="#main-content" hx-push-url="true"
       class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-secondary/20 text-secondary text-[12px]">
      <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver al panel
    </a>
  </div>

  <!-- ═══════════════ 1. TIPOS DE OPERACIÓN, FASES Y CHECKLIST ═══════════════ -->
  <details id="gd-flujos-section" class="bg-surface rounded-xl border-2 border-tertiary/30 overflow-hidden ring-1 ring-tertiary/10" open>
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none bg-tertiary/5">
      <div class="min-w-0">
        <h3 class="font-display font-bold text-primary uppercase tracking-wide flex items-center gap-2">
          <i data-lucide="git-branch" class="w-4 h-4 text-tertiary"></i>
          Tipos de operación, fases y checklist
        </h3>
        <p class="text-[11px] text-secondary mt-0.5">
          Crea tus <strong>tipos de operación</strong> (Estándar, Urgente, Premium…), define las <strong>fases</strong> de cada uno
          y el <strong>checklist</strong> de cada fase con ítems obligatorios u opcionales.
          Un expediente <strong>no puede avanzar de fase</strong> hasta validar todos los ítems obligatorios de su fase actual.
        </p>
      </div>
      <button type="button" onclick="event.preventDefault(); event.stopPropagation(); this.closest('details').open=true; document.getElementById('gd-add-flow').classList.toggle('hidden')"
              class="shrink-0 ml-3 px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold">+ Añadir tipo</button>
    </summary>

    <div class="px-5 pb-5 pt-3 border-t border-secondary/10 space-y-3">

      <!-- Alta de tipo de operación (flujo personalizado) -->
      <form id="gd-add-flow"
            hx-post="router.php?view=gestdoc_ajustes&action=flow_save"
            hx-target="#main-content"
            class="hidden gd-form border border-tertiary/30 bg-tertiary/5 rounded-md p-3 grid grid-cols-1 md:grid-cols-4 gap-2 items-end text-[13px]">
        <label class="block md:col-span-2">
          <span class="label-mono text-[10px] text-secondary uppercase">Nombre del tipo de operación *</span>
          <input type="text" name="label" required placeholder="p.ej. Urgente, Premium, Renovación…"
                 class="mt-1 w-full bg-surface border border-secondary/20 rounded-md px-3 py-2">
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Fases iniciales</span>
          <select name="copy_from" class="mt-1 w-full bg-surface border border-secondary/20 rounded-md px-3 py-2">
            <option value="BASICO">Flujo básico (4 fases)</option>
            <?php foreach ($baseOpTypes as $v => $l): ?>
              <option value="<?= s($v) ?>">Copiar de «<?= s($l) ?>»</option>
            <?php endforeach; ?>
            <option value="NONE">Empezar vacío</option>
          </select>
        </label>
        <div class="flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('gd-add-flow').classList.add('hidden')"
                  class="px-3 py-2 rounded-md border border-secondary/20 text-secondary text-[12px]">Cancelar</button>
          <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">Crear tipo</button>
        </div>
      </form>

      <?php foreach ($allOpTypes as $opType => $opLabel):
            $isCustom   = isset($customFlows[$opType]);
            $flowRow    = $customFlows[$opType] ?? null;
            $isVisible  = in_array($opType, $visibleOpTypes, true);
            $phaseRows  = $phasesByOp[$opType] ?? [];
            $tplByPhase = $templatesByOpPhase[$opType] ?? [];
            $tplTotal   = 0;
            foreach ($tplByPhase as $arr) { $tplTotal += count($arr); }
            $lastIdx    = count($phaseRows) - 1;
      ?>
        <details class="bg-neutral/20 border border-secondary/10 rounded-lg overflow-hidden group <?= $isVisible ? '' : 'opacity-70' ?>">
          <summary class="flex items-center justify-between gap-3 px-3 py-3 cursor-pointer list-none select-none hover:bg-neutral/40 transition-colors">
            <div class="flex items-center gap-2.5 min-w-0 flex-1">
              <i data-lucide="chevron-right" class="w-4 h-4 text-secondary transition-transform group-open:rotate-90 shrink-0"></i>
              <i data-lucide="<?= $isCustom ? 'git-branch' : 'briefcase' ?>" class="w-3.5 h-3.5 <?= $isCustom ? 'text-tertiary' : 'text-secondary' ?> shrink-0"></i>
              <p class="font-semibold text-primary text-[13px] truncate"><?= s($opLabel) ?></p>
              <span class="text-[10px] font-mono text-secondary shrink-0 hidden sm:inline"><?= s($opType) ?></span>
              <span class="text-[10px] text-secondary bg-secondary/10 px-1.5 py-0.5 rounded-full shrink-0"><?= count($phaseRows) ?> fases</span>
              <span class="text-[10px] text-tertiary bg-tertiary/10 px-1.5 py-0.5 rounded-full shrink-0"><?= $tplTotal ?> ítems checklist</span>
              <?php if ($isCustom): ?><span class="text-[9px] uppercase tracking-wider text-tertiary shrink-0">Personalizado</span>
              <?php else: ?><span class="text-[9px] uppercase tracking-wider text-secondary shrink-0">Sistema</span><?php endif; ?>
            </div>
            <div class="flex items-center gap-3 shrink-0" onclick="event.stopPropagation()">
              <form hx-post="router.php?view=gestdoc_ajustes&action=operation_visibility_save"
                    hx-target="#main-content" hx-trigger="change" class="flex items-center gap-1.5">
                <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
                  <input type="checkbox" name="visible" value="1" <?= $isVisible ? 'checked' : '' ?>
                         class="w-4 h-4 rounded border-secondary/30 accent-tertiary cursor-pointer">
                  <span><?= $isVisible ? 'Visible' : 'Oculto' ?></span>
                </label>
              </form>
              <button type="button"
                      onclick="event.preventDefault(); const d=this.closest('details'); d.open=true; document.getElementById('gd-add-phase-<?= s($opType) ?>').classList.toggle('hidden')"
                      class="px-2 py-1 rounded border border-tertiary text-tertiary text-[11px] hover:bg-tertiary/10">+ Fase</button>
            </div>
          </summary>

          <div class="px-3 pb-3 pt-2 border-t border-secondary/10 space-y-2">

            <?php if ($isCustom): ?>
              <!-- Renombrar / eliminar flujo personalizado -->
              <div class="flex items-center justify-between gap-2 bg-surface border border-secondary/10 rounded-md px-3 py-2">
                <form id="flow-form-<?= (int)$flowRow['id'] ?>"
                      hx-post="router.php?view=gestdoc_ajustes&action=flow_save" hx-target="#main-content"
                      class="gd-form flex-1 flex items-center gap-2 min-w-0">
                  <input type="hidden" name="op" value="update">
                  <input type="hidden" name="id" value="<?= (int)$flowRow['id'] ?>">
                  <span class="label-mono text-[10px] text-secondary uppercase shrink-0">Nombre</span>
                  <input type="text" name="label" required value="<?= s($opLabel) ?>"
                         class="flex-1 bg-neutral border border-secondary/20 rounded-md px-2 py-1 text-[13px] text-primary font-semibold min-w-0">
                </form>
                <button type="submit" form="flow-form-<?= (int)$flowRow['id'] ?>"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-tertiary text-tertiary text-[11px] font-semibold hover:bg-tertiary/10 shrink-0">
                  <i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar
                </button>
                <form hx-post="router.php?view=gestdoc_ajustes&action=flow_save" hx-target="#main-content"
                      hx-confirm="¿Eliminar el tipo «<?= s($opLabel) ?>»? Se eliminarán también sus fases y checklists de plantilla." class="inline-flex shrink-0">
                  <input type="hidden" name="op" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$flowRow['id'] ?>">
                  <button type="submit" class="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-rose-500/30 text-rose-600 text-[11px] font-semibold hover:bg-rose-500/10">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Eliminar tipo
                  </button>
                </form>
              </div>
            <?php endif; ?>

            <!-- Alta de fase -->
            <form id="gd-add-phase-<?= s($opType) ?>" hx-post="router.php?view=gestdoc_ajustes&action=phase_save" hx-target="#main-content"
                  class="hidden gd-form border border-tertiary/20 bg-tertiary/5 rounded-md p-3 grid grid-cols-1 md:grid-cols-4 gap-2 text-[13px]">
              <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
              <label class="block md:col-span-3"><span class="label-mono text-[10px] text-secondary uppercase">Nombre de la fase *</span>
                <input type="text" name="label" required placeholder="p.ej. Revisión legal" class="mt-1 w-full bg-surface border border-secondary/20 rounded-md px-2 py-1.5"></label>
              <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Color</span>
                <select name="color" class="mt-1 w-full bg-surface border border-secondary/20 rounded-md px-2 py-1.5">
                  <?php foreach ($phaseColors as $c): ?><option value="<?= s($c) ?>"><?= s($c) ?></option><?php endforeach; ?>
                </select>
              </label>
              <div class="md:col-span-4 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('gd-add-phase-<?= s($opType) ?>').classList.add('hidden')" class="px-2 py-1 rounded border border-secondary/20 text-secondary text-[11px]">Cancelar</button>
                <button type="submit" class="px-2 py-1 rounded bg-tertiary text-white text-[11px] font-semibold">Crear fase</button>
              </div>
            </form>

            <?php if (!$phaseRows): ?>
              <p class="text-[12px] text-secondary text-center py-3">Aún no hay fases para este tipo. Crea la primera con «+ Fase».</p>
            <?php endif; ?>

            <!-- Fases con su checklist -->
            <?php foreach ($phaseRows as $idx => $p):
                $pal       = gd_phase_color_palette((string)$p['color']);
                $isFirst   = $idx === 0;
                $isLast    = $idx === $lastIdx;
                $phSlug    = (string)$p['slug'];
                $phItems   = $tplByPhase[$phSlug] ?? [];
                $numOblig  = count(array_filter($phItems, fn($t) => (int)$t['obligatorio'] === 1));
                $nextOrden = 10;
                foreach ($phItems as $t) { $nextOrden = max($nextOrden, (int)$t['orden'] + 10); }
                $phaseUid  = $opType . '-' . $phSlug;
            ?>
              <details class="bg-surface border border-secondary/10 rounded-md overflow-hidden group/phase">
                <summary class="flex items-center gap-2 px-3 py-2 cursor-pointer list-none select-none hover:bg-neutral/30 transition-colors">
                  <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-secondary transition-transform group-open/phase:rotate-90 shrink-0"></i>
                  <span class="text-[10px] font-mono text-secondary w-8 text-center shrink-0"><?= $idx + 1 ?></span>
                  <span class="w-2.5 h-2.5 rounded-full <?= $pal['bar'] ?> shrink-0"></span>
                  <span class="text-[13px] font-semibold text-primary truncate"><?= s((string)$p['label']) ?></span>
                  <span class="text-[10px] font-mono text-secondary truncate hidden md:inline"><?= s($phSlug) ?></span>
                  <?php if ((int)($p['is_final'] ?? 0)): ?><i data-lucide="flag" class="w-3 h-3 text-secondary shrink-0" title="Fase final: al llegar aquí el expediente se marca COMPLETADO"></i><?php endif; ?>
                  <span class="ml-auto flex items-center gap-1.5 shrink-0">
                    <?php if ($phItems): ?>
                      <span class="text-[10px] px-1.5 py-0.5 rounded-full <?= $numOblig ? 'bg-rose-500/10 text-rose-600' : 'bg-secondary/10 text-secondary' ?>" title="Ítems del checklist (obligatorios)">
                        <?= count($phItems) ?> ítems · <?= $numOblig ?> oblig.
                      </span>
                    <?php else: ?>
                      <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-secondary/10 text-secondary">sin checklist</span>
                    <?php endif; ?>
                  </span>
                </summary>

                <div class="border-t border-secondary/10 px-3 py-2.5 space-y-3 bg-neutral/10">

                  <!-- Edición de la fase -->
                  <div class="flex flex-wrap items-center gap-2">
                    <form id="phase-form-<?= (int)$p['id'] ?>"
                          hx-post="router.php?view=gestdoc_ajustes&action=phase_save" hx-target="#main-content"
                          class="gd-form flex flex-wrap items-center gap-2 flex-1 min-w-[260px]">
                      <input type="hidden" name="op" value="update">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                      <input type="text" name="label" required value="<?= s((string)$p['label']) ?>"
                             class="flex-1 min-w-[140px] bg-surface border border-secondary/20 rounded-md px-2 py-1 text-[12px]">
                      <select name="color" class="bg-surface border border-secondary/20 rounded-md px-2 py-1 text-[12px]">
                        <?php foreach ($phaseColors as $c): ?>
                          <option value="<?= s($c) ?>" <?= (string)$p['color'] === $c ? 'selected' : '' ?>><?= s($c) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </form>
                    <button type="submit" form="phase-form-<?= (int)$p['id'] ?>" title="Guardar cambios de la fase"
                            class="inline-flex items-center gap-1 px-2 py-1 rounded border border-tertiary text-tertiary text-[10px] font-semibold hover:bg-tertiary/10">
                      <i data-lucide="save" class="w-3 h-3"></i> Guardar
                    </button>
                    <form hx-post="router.php?view=gestdoc_ajustes&action=phase_save" hx-target="#main-content" class="inline-flex">
                      <input type="hidden" name="op" value="move_up">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                      <button type="submit" title="Subir" <?= $isFirst ? 'disabled' : '' ?>
                              class="p-1 rounded border border-secondary/20 text-secondary <?= $isFirst ? 'opacity-30 cursor-not-allowed' : 'hover:text-tertiary hover:border-tertiary/40' ?>">
                        <i data-lucide="chevron-up" class="w-3.5 h-3.5"></i>
                      </button>
                    </form>
                    <form hx-post="router.php?view=gestdoc_ajustes&action=phase_save" hx-target="#main-content" class="inline-flex">
                      <input type="hidden" name="op" value="move_down">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                      <button type="submit" title="Bajar" <?= $isLast ? 'disabled' : '' ?>
                              class="p-1 rounded border border-secondary/20 text-secondary <?= $isLast ? 'opacity-30 cursor-not-allowed' : 'hover:text-tertiary hover:border-tertiary/40' ?>">
                        <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                      </button>
                    </form>
                    <form hx-post="router.php?view=gestdoc_ajustes&action=phase_delete" hx-target="#main-content"
                          hx-confirm="¿Eliminar la fase «<?= s((string)$p['label']) ?>» de <?= s($opLabel) ?>? Se eliminará también su checklist de plantilla." class="inline-flex">
                      <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                      <input type="hidden" name="slug" value="<?= s($phSlug) ?>">
                      <button type="submit" title="Eliminar fase"
                              class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                      </button>
                    </form>
                  </div>

                  <!-- Checklist de la fase -->
                  <div class="border border-secondary/10 rounded-md overflow-hidden">
                    <div class="px-3 py-1.5 bg-neutral/30 border-b border-secondary/10 flex items-center justify-between">
                      <p class="text-[10px] label-mono text-secondary uppercase flex items-center gap-1.5">
                        <i data-lucide="list-checks" class="w-3 h-3"></i> Checklist de esta fase
                      </p>
                      <p class="text-[10px] text-secondary italic">Los <strong class="text-rose-600">obligatorios</strong> bloquean el paso a la siguiente fase</p>
                    </div>
                    <ul class="divide-y divide-secondary/10">
                      <?php foreach ($phItems as $tpl): ?>
                        <li class="px-3 py-1.5 flex items-center gap-2 bg-surface">
                          <form id="tpl-form-<?= (int)$tpl['id'] ?>"
                                hx-post="router.php?view=gestdoc_ajustes&action=save_template_item" hx-target="#main-content"
                                class="gd-form flex items-center gap-2 flex-1 min-w-0">
                            <input type="hidden" name="id" value="<?= (int)$tpl['id'] ?>">
                            <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                            <input type="hidden" name="phase" value="<?= s($phSlug) ?>">
                            <input type="number" name="orden" value="<?= (int)$tpl['orden'] ?>" min="1" title="Orden"
                                   class="w-14 bg-neutral border border-secondary/20 rounded px-1.5 py-1 text-[11px] font-mono text-center shrink-0">
                            <input type="text" name="item_label" required value="<?= s((string)$tpl['item_label']) ?>"
                                   class="flex-1 min-w-0 bg-neutral border border-secondary/20 rounded px-2 py-1 text-[12px]">
                            <input type="hidden" name="obligatorio" value="0">
                            <label class="inline-flex items-center gap-1 text-[11px] shrink-0 cursor-pointer select-none <?= (int)$tpl['obligatorio'] ? 'text-rose-600 font-semibold' : 'text-secondary' ?>">
                              <input type="checkbox" name="obligatorio" value="1" <?= (int)$tpl['obligatorio'] ? 'checked' : '' ?>
                                     class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-3.5 h-3.5 accent-rose-500">
                              Obligatorio
                            </label>
                          </form>
                          <button type="submit" form="tpl-form-<?= (int)$tpl['id'] ?>" title="Guardar ítem"
                                  class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> shrink-0">
                            <i data-lucide="save" class="w-3 h-3"></i>
                          </button>
                          <form hx-post="router.php?view=gestdoc_ajustes&action=delete_template_item" hx-target="#main-content"
                                hx-confirm="¿Eliminar «<?= s((string)$tpl['item_label']) ?>» de la plantilla?" class="inline-flex shrink-0">
                            <input type="hidden" name="id" value="<?= (int)$tpl['id'] ?>">
                            <button type="submit" title="Eliminar ítem" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>">
                              <i data-lucide="trash-2" class="w-3 h-3"></i>
                            </button>
                          </form>
                        </li>
                      <?php endforeach; ?>
                      <?php if (!$phItems): ?>
                        <li class="px-3 py-2 text-[11px] text-secondary italic bg-surface">Sin ítems. Los expedientes podrán pasar esta fase sin requisitos documentales.</li>
                      <?php endif; ?>
                      <!-- Alta de ítem -->
                      <li class="px-3 py-2 bg-neutral/20">
                        <form hx-post="router.php?view=gestdoc_ajustes&action=save_template_item" hx-target="#main-content"
                              class="gd-form flex flex-wrap items-center gap-2">
                          <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                          <input type="hidden" name="phase" value="<?= s($phSlug) ?>">
                          <input type="hidden" name="orden" value="<?= (int)$nextOrden ?>">
                          <i data-lucide="plus" class="w-3.5 h-3.5 text-tertiary shrink-0"></i>
                          <input type="text" name="item_label" required placeholder="Nuevo ítem del checklist (p.ej. Nota simple registral)"
                                 class="flex-1 min-w-[180px] bg-surface border border-secondary/20 rounded px-2 py-1 text-[12px]">
                          <input type="hidden" name="obligatorio" value="0">
                          <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1 shrink-0">
                            <input type="checkbox" name="obligatorio" value="1" checked class="w-3.5 h-3.5 rounded border-secondary/30 accent-rose-500">
                            Obligatorio
                          </label>
                          <button type="submit" class="px-2.5 py-1 rounded bg-tertiary text-white text-[11px] font-semibold shrink-0">Añadir</button>
                        </form>
                      </li>
                    </ul>
                  </div>

                </div>
              </details>
            <?php endforeach; ?>

          </div>
        </details>
      <?php endforeach; ?>

    </div>
  </details>

  <!-- ═══════════════ 2. FASES GENÉRICAS DEL KANBAN ═══════════════ -->
  <?php $genericPhases = gd_generic_phases($pdo); ?>
  <details id="gd-fases-genericas" class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none">
      <div class="min-w-0">
        <h3 class="font-display font-bold text-primary uppercase tracking-wide flex items-center gap-2">
          <i data-lucide="kanban" class="w-4 h-4 text-tertiary"></i>
          Fases genéricas del Kanban
        </h3>
        <p class="text-[11px] text-secondary mt-0.5">Columnas <strong>compartidas</strong> para el kanban cuando no filtras por tipo de operación. Opcionales: si no defines ninguna, el kanban «Todos los tipos» usa las fases de General.</p>
      </div>
      <div class="flex items-center gap-2 shrink-0 ml-3" onclick="event.stopPropagation()">
        <?php if ($genericEdit): ?>
          <a hx-get="router.php?view=gestdoc_ajustes" hx-target="#main-content" hx-push-url="true"
             class="cursor-pointer inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-secondary/30 text-secondary hover:text-primary text-[12px] font-semibold">
            <i data-lucide="check" class="w-3.5 h-3.5"></i> Hecho
          </a>
        <?php else: ?>
          <a hx-get="router.php?view=gestdoc_ajustes&edit_generic=1" hx-target="#main-content" hx-push-url="true"
             class="cursor-pointer inline-flex items-center gap-1 px-3 py-1.5 rounded-md border border-tertiary text-tertiary hover:bg-tertiary/10 text-[12px] font-semibold">
            <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Editar
          </a>
        <?php endif; ?>
        <button type="button"
                onclick="event.preventDefault(); this.closest('details').open=true; document.getElementById('gd-add-generic-phase').classList.toggle('hidden')"
                class="px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold">+ Añadir fase</button>
      </div>
    </summary>
    <div class="px-5 pb-5 pt-3 border-t border-secondary/10 space-y-3">

      <form id="gd-add-generic-phase"
            hx-post="router.php?view=gestdoc_ajustes&action=generic_phase_save"
            hx-target="#main-content"
            class="hidden gd-form border border-secondary/10 bg-neutral/30 rounded-md p-3 grid grid-cols-1 md:grid-cols-4 gap-2 text-[13px]">
        <label class="block md:col-span-3">
          <span class="label-mono text-[10px] text-secondary uppercase">Nombre de la fase</span>
          <input type="text" name="label" required placeholder="p.ej. Revisión legal externa" class="mt-1 w-full bg-surface border border-secondary/20 rounded-md px-2 py-1.5">
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Color</span>
          <select name="color" class="mt-1 w-full bg-surface border border-secondary/20 rounded-md px-2 py-1.5">
            <?php foreach ($phaseColors as $c): ?><option value="<?= s($c) ?>"><?= s($c) ?></option><?php endforeach; ?>
          </select>
        </label>
        <div class="md:col-span-4 flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('gd-add-generic-phase').classList.add('hidden')"
                  class="px-3 py-1.5 rounded-md border border-secondary/20 text-secondary text-[12px]">Cancelar</button>
          <button type="submit" class="px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold">Crear fase</button>
        </div>
      </form>

      <?php if (!$genericPhases): ?>
        <div class="bg-neutral/20 border border-dashed border-secondary/20 rounded-md px-4 py-6 text-center">
          <p class="text-[12px] text-secondary">Aún no hay fases genéricas. Crea la primera con <strong>«+ Añadir fase»</strong>.</p>
          <p class="text-[10px] text-secondary mt-1 italic">Estas fases sirven como columnas comunes del kanban para todos los tipos de operación.</p>
        </div>
      <?php elseif ($genericEdit): ?>
        <!-- Modo edición -->
        <p class="text-[11px] text-secondary mb-2"><i data-lucide="move" class="w-3 h-3 inline -mt-0.5"></i> Tip: <strong>arrastra una fila</strong> desde <i data-lucide="grip-vertical" class="w-3 h-3 inline -mt-0.5"></i> para reordenar, o cambia el número de <strong>Orden</strong> y pulsa Guardar.</p>
        <div id="gd-generic-phases-list" class="space-y-1.5">
          <div class="grid grid-cols-12 gap-2 px-3 py-1 text-[10px] label-mono text-secondary uppercase">
            <span class="col-span-1 text-center">Orden</span>
            <span class="col-span-5">Etiqueta</span>
            <span class="col-span-2">Color</span>
            <span class="col-span-4 text-right">Acciones</span>
          </div>
          <?php foreach ($genericPhases as $gp):
              $pal       = gd_phase_color_palette((string)$gp['color']);
              $isVisible = (int)($gp['visible'] ?? 1) === 1;
          ?>
            <div class="gd-generic-phase-row grid grid-cols-12 gap-2 items-center px-3 py-2 rounded-md border border-secondary/10 bg-neutral/10 <?= $isVisible ? '' : 'opacity-70' ?>"
                 data-id="<?= (int)$gp['id'] ?>" draggable="true">
              <div class="col-span-1 flex items-center gap-1">
                <span class="gd-drag-handle cursor-grab active:cursor-grabbing text-secondary hover:text-tertiary p-1" title="Arrastra para reordenar">
                  <i data-lucide="grip-vertical" class="w-4 h-4"></i>
                </span>
                <input type="number" form="generic-phase-form-<?= (int)$gp['id'] ?>" name="orden"
                       value="<?= (int)($gp['orden'] ?? 0) ?>" min="0" step="10"
                       class="w-12 bg-neutral border border-secondary/20 rounded-md px-1 py-0.5 text-[12px] font-mono text-center text-secondary"
                       title="Edita el número y pulsa Guardar">
              </div>
              <form id="generic-phase-form-<?= (int)$gp['id'] ?>"
                    hx-post="router.php?view=gestdoc_ajustes&action=generic_phase_save&edit_generic=1"
                    hx-target="#main-content"
                    class="gd-form col-span-7 grid grid-cols-7 gap-2 items-center">
                <input type="hidden" name="op" value="update">
                <input type="hidden" name="id" value="<?= (int)$gp['id'] ?>">
                <div class="col-span-5 flex items-center gap-2">
                  <span class="w-2 h-2 rounded-full <?= $pal['bar'] ?> shrink-0" title="<?= s((string)$gp['slug']) ?>"></span>
                  <input type="text" name="label" required value="<?= s((string)$gp['label']) ?>"
                         class="flex-1 bg-neutral border border-secondary/20 rounded-md px-2 py-1 text-[13px] text-primary font-semibold">
                </div>
                <select name="color" class="col-span-2 bg-neutral border border-secondary/20 rounded-md px-2 py-1 text-[12px]">
                  <?php foreach ($phaseColors as $c): ?>
                    <option value="<?= s($c) ?>" <?= (string)$gp['color'] === $c ? 'selected' : '' ?>><?= s($c) ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
              <div class="col-span-4 flex items-center justify-end gap-2 flex-wrap">
                <button type="submit" form="generic-phase-form-<?= (int)$gp['id'] ?>" title="Guardar cambios"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-tertiary text-tertiary text-[11px] font-semibold hover:bg-tertiary/10">
                  <i data-lucide="save" class="w-3.5 h-3.5"></i><span>Guardar</span>
                </button>
                <form hx-post="router.php?view=gestdoc_ajustes&action=generic_phase_save&edit_generic=1"
                      hx-target="#main-content" hx-trigger="change" class="flex items-center">
                  <input type="hidden" name="op" value="toggle_visibility">
                  <input type="hidden" name="id" value="<?= (int)$gp['id'] ?>">
                  <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
                    <input type="checkbox" name="_dummy" value="1" <?= $isVisible ? 'checked' : '' ?>
                           class="w-4 h-4 rounded border-secondary/30 accent-tertiary cursor-pointer">
                    <span><?= $isVisible ? 'Visible' : 'Oculta' ?></span>
                  </label>
                </form>
                <form hx-post="router.php?view=gestdoc_ajustes&action=generic_phase_save&edit_generic=1"
                      hx-target="#main-content"
                      hx-confirm="¿Eliminar la fase «<?= s((string)$gp['label']) ?>»?" class="inline-flex">
                  <input type="hidden" name="op" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$gp['id'] ?>">
                  <button type="submit" title="Eliminar"
                          class="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-rose-500/30 text-rose-600 text-[11px] font-semibold hover:bg-rose-500/10">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i><span>Eliminar</span>
                  </button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <!-- Modo visualización -->
        <div class="space-y-1.5">
          <?php foreach ($genericPhases as $gp):
              $pal       = gd_phase_color_palette((string)$gp['color']);
              $isVisible = (int)($gp['visible'] ?? 1) === 1;
          ?>
            <div class="flex items-center justify-between gap-4 px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/10 <?= $isVisible ? '' : 'opacity-60' ?>">
              <div class="flex items-center gap-3 min-w-0 flex-1">
                <span class="w-2.5 h-2.5 rounded-full <?= $pal['bar'] ?> shrink-0"></span>
                <p class="text-[13px] text-primary font-semibold truncate"><?= s((string)$gp['label']) ?></p>
                <span class="text-[10px] font-mono text-secondary bg-secondary/10 px-1.5 py-0.5 rounded shrink-0" title="Orden">#<?= (int)($gp['orden'] ?? 0) ?></span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] <?= $pal['chip'] ?> shrink-0"><?= s((string)$gp['color']) ?></span>
              </div>
              <form hx-post="router.php?view=gestdoc_ajustes&action=generic_phase_save"
                    hx-target="#main-content" hx-trigger="change" class="flex items-center shrink-0">
                <input type="hidden" name="op" value="toggle_visibility">
                <input type="hidden" name="id" value="<?= (int)$gp['id'] ?>">
                <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?> inline-flex items-center gap-1.5">
                  <input type="checkbox" name="_dummy" value="1" <?= $isVisible ? 'checked' : '' ?>
                         class="w-4 h-4 rounded border-secondary/30 accent-tertiary cursor-pointer">
                  <span><?= $isVisible ? 'Visible' : 'Oculta' ?></span>
                </label>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="text-[10px] text-secondary italic mt-2 text-center">Pulsa <strong>Editar</strong> arriba para renombrar, cambiar color, reordenar o eliminar fases.</p>
      <?php endif; ?>
    </div>
  </details>

  <!-- ═══════════════ 3. PREFERENCIAS ═══════════════ -->
  <details class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none">
      <div>
        <h3 class="font-display font-bold text-primary uppercase tracking-wide">Preferencias del panel</h3>
        <p class="text-[11px] text-secondary mt-0.5">Vista con la que se abre el listado de expedientes.</p>
      </div>
      <span class="text-secondary">▾</span>
    </summary>
    <div class="px-5 pb-5 pt-3 border-t border-secondary/10">
      <form hx-post="router.php?view=gestdoc_ajustes&action=settings_view_save" hx-target="#main-content" class="gd-form flex flex-wrap items-center gap-3">
        <select name="default_view" class="bg-neutral border border-secondary/20 rounded-md px-3 py-2 text-[13px]">
          <option value="kanban" <?= $defaultView === 'kanban' ? 'selected' : '' ?>>Kanban</option>
          <option value="lista"  <?= $defaultView === 'lista'  ? 'selected' : '' ?>>Tabla / Lista</option>
        </select>
        <button class="px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">Guardar preferencia</button>
      </form>
    </div>
  </details>

  <!-- ═══════════════ 4. CAMPOS PERSONALIZADOS ═══════════════ -->
  <details class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none">
      <div>
        <h3 class="font-display font-bold text-primary uppercase tracking-wide">Campos personalizados</h3>
        <p class="text-[11px] text-secondary mt-0.5">Añade datos extra al expediente, cliente o asunto. Se rellenan en la pestaña «Resumen» de cada expediente.</p>
      </div>
      <button type="button" onclick="event.preventDefault(); event.stopPropagation(); this.closest('details').open=true; document.getElementById('gd-cf-form').classList.toggle('hidden')"
              class="px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold">+ Añadir campo</button>
    </summary>
    <div class="px-5 pb-5 pt-3 border-t border-secondary/10 space-y-3">
      <div id="gd-cf-form" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/30">
        <form hx-post="router.php?view=gestdoc_ajustes&action=custom_field_save" hx-target="#main-content" class="gd-form grid grid-cols-1 md:grid-cols-2 gap-3 text-[13px]">
          <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Etiqueta visible *</span><input type="text" name="field_label" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
          <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Sección</span>
            <select name="seccion" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
              <?php foreach ($secEntidades as $v => $l): ?><option value="<?= s($v) ?>"><?= s($l) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Tipo</span>
            <select name="field_type" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
              <?php foreach ($fieldTypes as $v => $l): ?><option value="<?= s($v) ?>"><?= s($l) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Opciones (si desplegable)</span><input type="text" name="opciones" placeholder="Opción 1, Opción 2…" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
          <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Orden</span><input type="number" name="orden" value="100" min="0" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
          <div class="flex items-end gap-4">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><input type="checkbox" name="visible" value="1" checked class="w-4 h-4 rounded border-secondary/30"> Visible</label>
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-1.5"><input type="checkbox" name="requerido" value="1" class="w-4 h-4 rounded border-secondary/30"> Obligatorio</label>
          </div>
          <div class="md:col-span-2 flex justify-end gap-2 mt-1">
            <button type="button" onclick="document.getElementById('gd-cf-form').classList.add('hidden')" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary text-[12px]">Cancelar</button>
            <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">Crear campo</button>
          </div>
        </form>
      </div>

      <?php if (!$customFields): ?>
        <p class="text-[12px] text-secondary">No hay campos personalizados. Crea el primero con el botón de arriba.</p>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full text-[13px]">
            <thead>
              <tr class="bg-neutral/40 border-b border-secondary/10 text-[10px] label-mono text-secondary uppercase">
                <th class="text-left px-3 py-2">Etiqueta</th>
                <th class="text-left px-3 py-2">Sección</th>
                <th class="text-left px-3 py-2">Tipo</th>
                <th class="text-left px-3 py-2">Visible</th>
                <th class="text-left px-3 py-2">Obligatorio</th>
                <th class="text-right px-3 py-2"></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-secondary/10">
              <?php foreach ($customFields as $cf): ?>
                <tr>
                  <td class="px-3 py-2 font-semibold text-primary"><?= s((string)$cf['field_label']) ?></td>
                  <td class="px-3 py-2 text-secondary"><?= s($secEntidades[$cf['seccion']] ?? (string)$cf['seccion']) ?></td>
                  <td class="px-3 py-2 text-secondary"><?= s($fieldTypes[$cf['field_type']] ?? (string)$cf['field_type']) ?></td>
                  <td class="px-3 py-2"><span class="<?= !empty($cf['visible']) ? 'text-emerald-700' : 'text-secondary' ?>"><?= !empty($cf['visible']) ? 'Sí' : 'No' ?></span></td>
                  <td class="px-3 py-2"><span class="<?= !empty($cf['requerido']) ? 'text-amber-700' : 'text-secondary' ?>"><?= !empty($cf['requerido']) ? 'Sí' : 'No' ?></span></td>
                  <td class="px-3 py-2 text-right">
                    <form hx-post="router.php?view=gestdoc_ajustes&action=custom_field_delete" hx-target="#main-content" hx-confirm="¿Eliminar campo «<?= s((string)$cf['field_label']) ?>»?" class="inline">
                      <input type="hidden" name="field_id" value="<?= (int)$cf['id'] ?>">
                      <button class="px-2 py-1 rounded border border-red-500/20 text-red-700 text-[10px]">Eliminar</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </details>

  <!-- ═══════════════ 5a. PESTAÑAS DEL PANEL ═══════════════ -->
  <details class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none">
      <div>
        <h3 class="font-display font-bold text-primary uppercase tracking-wide">Pestañas del módulo</h3>
        <p class="text-[11px] text-secondary mt-0.5">Controla qué pestañas aparecen sobre el listado de expedientes.</p>
      </div>
      <span class="text-secondary">▾</span>
    </summary>
    <div class="px-5 pb-5 pt-3 border-t border-secondary/10">
      <form hx-post="router.php?view=gestdoc_ajustes&action=settings_tabs_save" hx-target="#main-content" class="space-y-2">
        <input type="hidden" name="scope" value="panel">
        <?php foreach ($panelTabs as $slug => $def):
          $checked = in_array($slug, $panelTabsVisible, true);
        ?>
          <div class="flex items-center justify-between px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/30">
            <div>
              <p class="text-[13px] text-primary"><?= s($def['label']) ?></p>
              <p class="text-[11px] text-secondary"><?= s($def['desc']) ?></p>
            </div>
            <input type="checkbox" name="tabs[]" value="<?= s($slug) ?>" <?= $checked ? 'checked' : '' ?> class="w-4 h-4 rounded border-secondary/30">
          </div>
        <?php endforeach; ?>
        <div class="flex justify-end mt-2">
          <button class="px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">Guardar pestañas</button>
        </div>
      </form>
    </div>
  </details>

  <!-- ═══════════════ 5b. PESTAÑAS DE LA FICHA ═══════════════ -->
  <details class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none">
      <div>
        <h3 class="font-display font-bold text-primary uppercase tracking-wide">Pestañas de la ficha del expediente</h3>
        <p class="text-[11px] text-secondary mt-0.5">Elige qué pestañas aparecen al abrir un expediente (Estado, Checklist, Resumen, Visitas, Firmas…).</p>
      </div>
      <span class="text-secondary">▾</span>
    </summary>
    <div class="px-5 pb-5 pt-3 border-t border-secondary/10">
      <form hx-post="router.php?view=gestdoc_ajustes&action=settings_tabs_save" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-2 gap-2">
        <input type="hidden" name="scope" value="expediente">
        <?php foreach ($tabsCatalog as $slug => $def):
          $checked = in_array($slug, $visibleTabs, true);
          $locked  = $slug === 'dashboard';
        ?>
          <div class="flex items-center justify-between px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/30 <?= $checked ? '' : 'opacity-60' ?>">
            <div class="flex items-center gap-2">
              <i data-lucide="<?= s($def['icon']) ?>" class="w-3.5 h-3.5 text-secondary"></i>
              <p class="text-[13px] text-primary"><?= s($def['label']) ?></p>
              <?php if ($locked): ?><span class="text-[9px] uppercase tracking-wider text-secondary">sistema</span><?php endif; ?>
            </div>
            <?php if ($locked): ?>
              <input type="checkbox" name="tabs[]" value="<?= s($slug) ?>" checked disabled class="w-4 h-4 rounded border-secondary/30 opacity-60">
            <?php else: ?>
              <input type="checkbox" name="tabs[]" value="<?= s($slug) ?>" <?= $checked ? 'checked' : '' ?> class="w-4 h-4 rounded border-secondary/30">
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <div class="md:col-span-2 flex justify-end mt-2">
          <button class="px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">Guardar visibilidad</button>
        </div>
      </form>
    </div>
  </details>

  <!-- ═══════════════ 6. SECCIONES DE LA FICHA ═══════════════ -->
  <details class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none">
      <div>
        <h3 class="font-display font-bold text-primary uppercase tracking-wide">Secciones de la ficha del expediente</h3>
        <p class="text-[11px] text-secondary mt-0.5">Controla qué bloques aparecen en la pestaña «Resumen» y añade los tuyos.</p>
      </div>
      <button type="button" onclick="event.preventDefault(); event.stopPropagation(); this.closest('details').open=true; document.getElementById('gd-section-form').classList.toggle('hidden')"
              class="px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px] font-semibold">+ Añadir sección</button>
    </summary>
    <div class="px-5 pb-5 pt-3 border-t border-secondary/10 space-y-3">
      <div id="gd-section-form" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/30">
        <form hx-post="router.php?view=gestdoc_ajustes&action=section_save" hx-target="#main-content" class="gd-form grid grid-cols-1 md:grid-cols-4 gap-3 text-[13px]">
          <label class="block md:col-span-2"><span class="label-mono text-[10px] text-secondary uppercase">Nombre *</span><input type="text" name="label" required class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
          <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Icono</span><input type="text" name="icon" placeholder="folder-open" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
          <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Orden</span><input type="number" name="orden" value="100" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
          <div class="md:col-span-4 flex justify-end gap-2">
            <button type="button" onclick="document.getElementById('gd-section-form').classList.add('hidden')" class="px-3 py-2 rounded-md border border-secondary/20 text-secondary text-[12px]">Cancelar</button>
            <button type="submit" class="px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">Crear sección</button>
          </div>
        </form>
      </div>

      <form hx-post="router.php?view=gestdoc_ajustes&action=section_visibility_save" hx-target="#main-content" class="space-y-2">
        <div class="grid grid-cols-12 gap-2 px-3 py-1 text-[10px] label-mono text-secondary uppercase">
          <span class="col-span-1 text-center">Visible</span>
          <span class="col-span-5">Sección</span>
          <span class="col-span-3">Tipo</span>
          <span class="col-span-3 text-right">Acciones</span>
        </div>
        <?php foreach ($sections as $sec):
          $locked  = (int)$sec['is_system'] === 1 && $sec['slug'] === 'datos';
          $visible = (int)$sec['visible'] === 1;
        ?>
          <div class="grid grid-cols-12 gap-2 items-center px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/20 <?= !$visible ? 'opacity-60' : '' ?>">
            <div class="col-span-1 flex justify-center">
              <?php if ($locked): ?>
                <input type="checkbox" name="visible[]" value="<?= s((string)$sec['slug']) ?>" checked disabled class="w-4 h-4 rounded border-secondary/30 opacity-60" title="Sección base · no ocultable">
              <?php else: ?>
                <input type="checkbox" name="visible[]" value="<?= s((string)$sec['slug']) ?>" <?= $visible ? 'checked' : '' ?> class="w-4 h-4 rounded border-secondary/30">
              <?php endif; ?>
            </div>
            <div class="col-span-5">
              <p class="text-[13px] text-primary flex items-center gap-2">
                <?php if (!empty($sec['icon'])): ?><i data-lucide="<?= s((string)$sec['icon']) ?>" class="w-3.5 h-3.5 text-secondary"></i><?php endif; ?>
                <?= s((string)$sec['label']) ?>
              </p>
              <?php if ($locked): ?><span class="text-[10px] uppercase tracking-wider text-secondary">Sección base · no ocultable</span><?php endif; ?>
              <?php if (!empty($sec['descripcion'])): ?><span class="block text-[10px] text-secondary"><?= s((string)$sec['descripcion']) ?></span><?php endif; ?>
            </div>
            <div class="col-span-3">
              <span class="text-[10px] <?= (int)$sec['is_system'] ? 'text-secondary' : 'text-tertiary' ?>">
                <?= (int)$sec['is_system'] ? 'Sistema' : 'Personalizada' ?>
              </span>
            </div>
            <div class="col-span-3 flex justify-end gap-1.5">
              <?php if (!(int)$sec['is_system']): ?>
                <form hx-post="router.php?view=gestdoc_ajustes&action=section_delete" hx-target="#main-content"
                      hx-confirm="¿Eliminar la sección «<?= s((string)$sec['label']) ?>»?" class="inline">
                  <input type="hidden" name="id" value="<?= (int)$sec['id'] ?>">
                  <button class="px-2 py-1 rounded border border-red-500/20 text-red-700 text-[10px]">Eliminar</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <div class="flex justify-end mt-2">
          <button class="px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">Guardar visibilidad</button>
        </div>
      </form>
    </div>
  </details>

</div>

<script data-fragment-script="gestdoc-ajustes-drag">
(() => {
  const list = document.getElementById('gd-generic-phases-list');
  if (!list || list.dataset.gdDragInit === '1') return;
  list.dataset.gdDragInit = '1';

  let dragging = null;
  const ph = document.createElement('div');
  ph.className = 'h-12 rounded-md border-2 border-dashed border-tertiary/40 bg-tertiary/5';

  const rows = () => Array.from(list.querySelectorAll('.gd-generic-phase-row'));

  rows().forEach(row => {
    row.addEventListener('dragstart', (e) => {
      dragging = row;
      row.classList.add('opacity-50');
      e.dataTransfer.effectAllowed = 'move';
      // Necesario en Firefox para que arranque el drag
      try { e.dataTransfer.setData('text/plain', row.dataset.id); } catch (_) {}
    });
    row.addEventListener('dragend', () => {
      if (dragging) dragging.classList.remove('opacity-50');
      dragging = null;
      if (ph.parentNode) ph.parentNode.removeChild(ph);
    });
  });

  list.addEventListener('dragover', (e) => {
    e.preventDefault();
    if (!dragging) return;
    const others = rows().filter(r => r !== dragging);
    const after = others.find(r => {
      const rc = r.getBoundingClientRect();
      return e.clientY < rc.top + rc.height / 2;
    });
    if (after) list.insertBefore(ph, after);
    else list.appendChild(ph);
  });

  list.addEventListener('drop', async (e) => {
    e.preventDefault();
    if (!dragging) return;
    if (ph.parentNode === list) list.insertBefore(dragging, ph);
    else list.appendChild(dragging);
    if (ph.parentNode) ph.parentNode.removeChild(ph);

    const ids = rows().map(r => r.dataset.id).filter(Boolean);
    const fd  = new FormData();
    fd.append('op', 'reorder');
    fd.append('ids', ids.join(','));
    try {
      await fetch('router.php?view=gestdoc_ajustes&action=generic_phase_save', {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: { 'HX-Request': 'true' }
      });
      if (window.htmx) {
        window.htmx.ajax('GET', 'router.php?view=gestdoc_ajustes&edit_generic=1', '#main-content');
      }
    } catch (err) {
      alert('No se pudo guardar el nuevo orden.');
    }
  });
})();
</script>
