<?php
/**
 * DocuInmo · Ajustes globales del módulo.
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

$defaultView      = di_get_default_view($pdo);
$visibleTabs      = di_get_tabs_visible($pdo);
$panelTabsVisible = di_get_panel_tabs_visible($pdo);

$sections     = $pdo->query('SELECT * FROM mod_docuinmo_sections ORDER BY orden ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$customFields = $pdo->query('SELECT * FROM mod_docuinmo_custom_fields ORDER BY seccion, orden ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];

$tabsCatalog = di_tab_definitions();
$panelTabs   = [
    'expedientes' => ['label' => 'Expedientes',       'desc' => 'Vista Kanban/Lista de expedientes'],
    'busqueda'    => ['label' => 'Búsqueda avanzada', 'desc' => 'Filtros multi-criterio y resultados'],
    'actividad'   => ['label' => 'Actividad',         'desc' => 'Cambios de fase, aperturas, bloqueos'],
];

$secEntidades = ['expediente' => 'Expediente', 'cliente' => 'Cliente', 'inmueble' => 'Inmueble'];
$fieldTypes   = [
    'text' => 'Texto', 'textarea' => 'Área de texto', 'number' => 'Número',
    'date' => 'Fecha', 'select' => 'Desplegable', 'checkbox' => 'Checkbox',
    'url' => 'URL', 'email' => 'Email', 'phone' => 'Teléfono',
];
$phaseColors = ['blue','indigo','violet','fuchsia','amber','orange','rose','emerald','slate'];
$phaseTone = static fn(string $color): string => match ($color) {
    'blue' => 'info',
    'indigo', 'violet', 'fuchsia' => 'special',
    'amber', 'orange' => 'warning',
    'rose' => 'danger',
    'emerald' => 'success',
    default => 'neutral',
};
$canManageSettings = isset($gestor_modulos)
    && method_exists($gestor_modulos, 'tienePermiso')
    && $gestor_modulos->tienePermiso('docuinmo', 'docuinmo_ajustes.gestionar', $current_group_id ?? null);
$canManageTemplates = $canManageSettings
    && isset($gestor_modulos)
    && method_exists($gestor_modulos, 'tienePermiso')
    && $gestor_modulos->tienePermiso('docuinmo', 'docuinmo_admin.gestionar', $current_group_id ?? null);

// ── Datos para la sección de tipos de operación ────────────────────────────
$allOpTypes  = di_all_operation_types($pdo);           // slug => label (base + custom)
$baseOpTypes = di_operation_types();                   // slug => label (solo base)
$customFlows = [];                                      // slug => row (id, visible…)
foreach (di_get_custom_flows($pdo) as $cf) { $customFlows[(string)$cf['slug']] = $cf; }
$visibleOpTypes = di_get_visible_operation_types($pdo);

$phasesByOp = [];
foreach (array_keys($allOpTypes) as $opType) {
    $phasesByOp[$opType] = di_phases_for($pdo, $opType);
}

// Plantillas de checklist agrupadas por (operación, fase)
$templatesByOpPhase = [];
try {
    $tplRows = $pdo->query('SELECT * FROM mod_docuinmo_templates ORDER BY operacion_tipo, phase, orden ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($tplRows as $t) {
        $templatesByOpPhase[(string)$t['operacion_tipo']][(string)$t['phase']][] = $t;
    }
} catch (Throwable $e) { /* tabla no disponible */ }

$genericEdit = !empty($_GET['edit_generic']);
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'DocInmo · Ajustes globales';
    $moduleHeroDescription = 'Gestión operativa de DocInmo · Ajustes globales.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="docuinmo" class="space-y-5">

  <?php if ($flash && !empty($flash['ok'])): ?>
    <div class="bg-success/10 border border-success/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="check-circle-2" class="w-4 h-4 text-success"></i>
      <p class="text-[12px] text-success"><?= s((string)($flash['message'] ?? 'Cambios guardados.')) ?></p>
    </div>
  <?php elseif ($flash && !empty($flash['error'])): ?>
    <div class="bg-danger/10 border border-danger/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="alert-triangle" class="w-4 h-4 text-danger"></i>
      <p class="text-[12px] text-danger"><?= s((string)$flash['error']) ?></p>
    </div>
  <?php endif; ?>

  <div class="flex items-center justify-between flex-wrap gap-2">
    <a href="router.php?view=docuinmo_panel" hx-get="router.php?view=docuinmo_panel" hx-target="#main-content" hx-push-url="true"
       class="<?= s(ui_button_classes('secondary', 'sm')) ?> cursor-pointer">
      <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver al panel
    </a>
  </div>

  <!-- ═══════════════ 1. TIPOS DE OPERACIÓN, FASES Y CHECKLIST ═══════════════ -->
  <details id="di-flujos-section" class="bg-surface rounded-xl border-2 border-tertiary/30 overflow-hidden ring-1 ring-tertiary/10" open>
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none bg-tertiary/5">
      <div class="min-w-0">
        <h3 class="font-display font-bold text-primary uppercase tracking-wide flex items-center gap-2">
          <i data-lucide="git-branch" class="w-4 h-4 text-tertiary"></i>
          Tipos de operación, fases y checklist
        </h3>
        <p class="text-[11px] text-secondary mt-0.5">
          Crea tus <strong>tipos de operación</strong> (Compra, Venta, Subasta…), define las <strong>fases</strong> de cada uno
          y el <strong>checklist</strong> de cada fase con ítems obligatorios u opcionales.
          Un expediente <strong>no puede avanzar de fase</strong> hasta validar todos los ítems obligatorios de su fase actual.
        </p>
      </div>
      <?php if ($canManageSettings): ?>
        <button type="button" onclick="event.preventDefault(); event.stopPropagation(); this.closest('details').open=true; document.getElementById('di-add-flow').classList.toggle('hidden')"
                class="<?= s(ui_button_classes('primary', 'sm')) ?> shrink-0 ml-3">+ Añadir tipo</button>
      <?php endif; ?>
    </summary>

    <div class="px-5 pb-5 pt-3 border-t border-secondary/10 space-y-3">

      <!-- Alta de tipo de operación (flujo personalizado) -->
      <?php if ($canManageSettings): ?><form id="di-add-flow"
            hx-post="router.php?view=docuinmo_ajustes&action=flow_save"
            hx-target="#main-content"
            class="hidden di-form border border-tertiary/30 bg-tertiary/5 rounded-md p-3 grid grid-cols-1 md:grid-cols-4 gap-2 items-end text-[13px]">
        <label class="<?= s(ui_field_label_classes('md')) ?> md:col-span-2">
          <span class="label-mono text-[10px] text-secondary uppercase">Nombre del tipo de operación *</span>
          <input type="text" name="label" required placeholder="p.ej. Subasta, Permuta, Reforma llave en mano…"
                 class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>">
        </label>
        <label class="<?= s(ui_field_label_classes('md')) ?>">
          <span class="label-mono text-[10px] text-secondary uppercase">Fases iniciales</span>
          <select id="di-flow-copy-from" name="copy_from" data-core-select data-core-select-engine="native" class="mt-1 <?= s(ui_field_classes('select', 'md')) ?>">
            <option value="BASICO">Flujo básico (6 fases)</option>
            <?php foreach ($baseOpTypes as $v => $l): ?>
              <option value="<?= s($v) ?>">Copiar de «<?= s($l) ?>»</option>
            <?php endforeach; ?>
            <option value="NONE">Empezar vacío</option>
          </select>
        </label>
        <div class="flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('di-add-flow').classList.add('hidden')"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Crear tipo</button>
        </div>
      </form><?php endif; ?>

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
              <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?> shrink-0"><?= count($phaseRows) ?> fases</span>
              <span data-ds-component="badge" data-ds-accent="info" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('info', 'soft', 'xs')) ?> shrink-0"><?= $tplTotal ?> ítems checklist</span>
              <?php if ($isCustom): ?><span class="text-[9px] uppercase tracking-wider text-tertiary shrink-0">Personalizado</span>
              <?php else: ?><span class="text-[9px] uppercase tracking-wider text-secondary shrink-0">Sistema</span><?php endif; ?>
            </div>
            <div class="flex items-center gap-3 shrink-0" onclick="event.stopPropagation()">
              <?php if ($canManageSettings): ?><form hx-post="router.php?view=docuinmo_ajustes&action=operation_visibility_save"
                    hx-target="#main-content" hx-trigger="change" class="flex items-center gap-1.5">
                <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                <?php
                $coreFormChoice = [
                    'id' => 'di-operation-visible-' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string)$opType),
                    'name' => 'visible',
                    'label' => $isVisible ? 'Visible' : 'Oculto',
                    'value' => '1',
                    'checked' => $isVisible,
                    'variant' => 'compact',
                ];
                include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
                ?>
              </form><?php else: ?><span class="text-[11px] text-secondary"><?= $isVisible ? 'Visible' : 'Oculto' ?></span><?php endif; ?>
              <?php if ($canManageSettings): ?><button type="button"
                      onclick="event.preventDefault(); const d=this.closest('details'); d.open=true; document.getElementById('di-add-phase-<?= s($opType) ?>').classList.toggle('hidden')"
                      class="<?= s(ui_button_classes('secondary', 'sm')) ?>">+ Fase</button><?php endif; ?>
            </div>
          </summary>

          <div class="px-3 pb-3 pt-2 border-t border-secondary/10 space-y-2">

            <?php if ($isCustom): ?>
              <!-- Renombrar / eliminar flujo personalizado -->
              <div class="flex items-center justify-between gap-2 bg-surface border border-secondary/10 rounded-md px-3 py-2">
                <?php if ($canManageSettings): ?><form id="flow-form-<?= (int)$flowRow['id'] ?>"
                      hx-post="router.php?view=docuinmo_ajustes&action=flow_save" hx-target="#main-content"
                      class="di-form flex-1 flex items-center gap-2 min-w-0">
                  <input type="hidden" name="op" value="update">
                  <input type="hidden" name="id" value="<?= (int)$flowRow['id'] ?>">
                  <span class="label-mono text-[10px] text-secondary uppercase shrink-0">Nombre</span>
                  <input type="text" name="label" required value="<?= s($opLabel) ?>" aria-label="Nombre del tipo de operación"
                         class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> flex-1 font-semibold min-w-0">
                </form>
                <button type="submit" form="flow-form-<?= (int)$flowRow['id'] ?>"
                        class="<?= s(ui_button_classes('secondary', 'sm')) ?> shrink-0">
                  <i data-lucide="save" class="w-3.5 h-3.5"></i> Guardar
                </button>
                <form hx-post="router.php?view=docuinmo_ajustes&action=flow_save" hx-target="#main-content"
                      hx-confirm="¿Eliminar el tipo «<?= s($opLabel) ?>»? Se eliminarán también sus fases y checklists de plantilla." class="inline-flex shrink-0">
                  <input type="hidden" name="op" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$flowRow['id'] ?>">
                  <button type="submit" class="<?= s(ui_button_classes('danger', 'sm')) ?>">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Eliminar tipo
                  </button>
                </form><?php else: ?><span class="flex-1 min-w-0 text-[13px] font-semibold text-primary"><?= s($opLabel) ?></span><?php endif; ?>
              </div>
            <?php endif; ?>

            <!-- Alta de fase -->
            <?php if ($canManageSettings): ?><form id="di-add-phase-<?= s($opType) ?>" hx-post="router.php?view=docuinmo_ajustes&action=phase_save" hx-target="#main-content"
                  class="hidden di-form border border-tertiary/20 bg-tertiary/5 rounded-md p-3 grid grid-cols-1 md:grid-cols-4 gap-2 text-[13px]">
              <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
              <label class="<?= s(ui_field_label_classes('md')) ?> md:col-span-3"><span class="label-mono text-[10px] text-secondary uppercase">Nombre de la fase *</span>
                <input type="text" name="label" required placeholder="p.ej. Revisión legal" class="mt-1 <?= s(ui_field_classes('text', 'sm')) ?>"></label>
              <label class="<?= s(ui_field_label_classes('md')) ?>"><span class="label-mono text-[10px] text-secondary uppercase">Color</span>
                <select id="di-phase-color-add-<?= s($opType) ?>" name="color" data-core-select data-core-select-engine="native" class="mt-1 <?= s(ui_field_classes('select', 'sm')) ?>">
                  <?php foreach ($phaseColors as $c): ?><option value="<?= s($c) ?>"><?= s($c) ?></option><?php endforeach; ?>
                </select>
              </label>
              <div class="md:col-span-4 flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('di-add-phase-<?= s($opType) ?>').classList.add('hidden')" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
                <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Crear fase</button>
              </div>
            </form><?php endif; ?>

            <?php if (!$phaseRows): ?>
              <p class="text-[12px] text-secondary text-center py-3">Aún no hay fases para este tipo. Crea la primera con «+ Fase».</p>
            <?php endif; ?>

            <!-- Fases con su checklist -->
            <?php foreach ($phaseRows as $idx => $p):
                $pal       = di_phase_color_palette((string)$p['color']);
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
                      <span data-ds-component="badge" data-ds-accent="<?= $numOblig ? 'warning' : 'neutral' ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($numOblig ? 'warning' : 'neutral', 'soft', 'xs')) ?>" title="Ítems del checklist (obligatorios)">
                        <?= count($phItems) ?> ítems · <?= $numOblig ?> oblig.
                      </span>
                    <?php else: ?>
                      <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">sin checklist</span>
                    <?php endif; ?>
                  </span>
                </summary>

                <div class="border-t border-secondary/10 px-3 py-2.5 space-y-3 bg-neutral/10">

                  <!-- Edición de la fase -->
                  <div class="flex flex-wrap items-center gap-2">
                    <?php if ($canManageSettings): ?>
                    <form id="phase-form-<?= (int)$p['id'] ?>"
                          hx-post="router.php?view=docuinmo_ajustes&action=phase_save" hx-target="#main-content"
                          class="di-form flex flex-wrap items-center gap-2 flex-1 min-w-[260px]">
                      <input type="hidden" name="op" value="update">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                      <input type="text" name="label" required value="<?= s((string)$p['label']) ?>" aria-label="Nombre de la fase"
                             class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> flex-1 min-w-[140px]">
                      <select id="di-phase-color-<?= (int)$p['id'] ?>" name="color" aria-label="Color de la fase" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
                        <?php foreach ($phaseColors as $c): ?>
                          <option value="<?= s($c) ?>" <?= (string)$p['color'] === $c ? 'selected' : '' ?>><?= s($c) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </form>
                    <button type="submit" form="phase-form-<?= (int)$p['id'] ?>" title="Guardar cambios de la fase"
                            class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
                      <i data-lucide="save" class="w-3 h-3"></i> Guardar
                    </button>
                    <form hx-post="router.php?view=docuinmo_ajustes&action=phase_save" hx-target="#main-content" class="inline-flex">
                      <input type="hidden" name="op" value="move_up">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                      <button type="submit" title="Subir" aria-label="Subir fase" <?= $isFirst ? 'disabled' : '' ?>
                              class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>">
                        <i data-lucide="chevron-up" class="w-3.5 h-3.5"></i>
                      </button>
                    </form>
                    <form hx-post="router.php?view=docuinmo_ajustes&action=phase_save" hx-target="#main-content" class="inline-flex">
                      <input type="hidden" name="op" value="move_down">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                      <button type="submit" title="Bajar" aria-label="Bajar fase" <?= $isLast ? 'disabled' : '' ?>
                              class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>">
                        <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                      </button>
                    </form>
                    <form hx-post="router.php?view=docuinmo_ajustes&action=phase_delete" hx-target="#main-content"
                          hx-confirm="¿Eliminar la fase «<?= s((string)$p['label']) ?>» de <?= s($opLabel) ?>? Se eliminará también su checklist de plantilla." class="inline-flex">
                      <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                      <input type="hidden" name="slug" value="<?= s($phSlug) ?>">
                      <button type="submit" title="Eliminar fase" aria-label="Eliminar fase"
                              class="<?= s(ui_button_classes('danger', 'sm', true)) ?>">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                      </button>
                    </form>
                    <?php else: ?>
                      <span class="flex-1 text-[13px] font-semibold text-primary"><?= s((string)$p['label']) ?></span>
                      <span data-ds-component="badge" data-ds-accent="<?= s($phaseTone((string)$p['color'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($phaseTone((string)$p['color']), 'soft', 'xs')) ?>"><?= s((string)$p['color']) ?></span>
                    <?php endif; ?>
                  </div>

                  <!-- Checklist de la fase -->
                  <div class="border border-secondary/10 rounded-md overflow-hidden">
                    <div class="px-3 py-1.5 bg-neutral/30 border-b border-secondary/10 flex items-center justify-between">
                      <p class="text-[10px] label-mono text-secondary uppercase flex items-center gap-1.5">
                        <i data-lucide="list-checks" class="w-3 h-3"></i> Checklist de esta fase
                      </p>
                      <p class="text-[10px] text-secondary italic">Los <span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('danger', 'soft', 'xs')) ?>">obligatorios</span> bloquean el paso a la siguiente fase</p>
                    </div>
                    <ul class="divide-y divide-secondary/10">
                      <?php foreach ($phItems as $tpl): ?>
                        <li class="px-3 py-1.5 flex items-center gap-2 bg-surface">
                          <?php if ($canManageTemplates): ?>
                            <form id="tpl-form-<?= (int)$tpl['id'] ?>"
                                  hx-post="router.php?view=docuinmo_ajustes&action=ajustes_save_template_item" hx-target="#main-content"
                                  class="di-form flex items-center gap-2 flex-1 min-w-0">
                              <input type="hidden" name="id" value="<?= (int)$tpl['id'] ?>">
                              <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                              <input type="hidden" name="phase" value="<?= s($phSlug) ?>">
                              <input type="number" name="orden" value="<?= (int)$tpl['orden'] ?>" min="1" title="Orden"
                                     aria-label="Orden del ítem" class="<?= s(ui_field_classes('text', 'sm', 'auto', 'mono')) ?> w-14 text-center shrink-0">
                              <input type="text" name="item_label" required value="<?= s((string)$tpl['item_label']) ?>"
                                     aria-label="Nombre del ítem" class="<?= s(ui_field_classes('text', 'sm', 'auto')) ?> flex-1 min-w-0">
                              <input type="hidden" name="obligatorio" value="0">
                              <?php
                              $coreFormChoice = [
                                  'id' => 'di-template-required-' . (int)$tpl['id'],
                                  'name' => 'obligatorio',
                                  'label' => 'Obligatorio',
                                  'value' => '1',
                                  'checked' => (int)$tpl['obligatorio'] === 1,
                                  'variant' => 'compact',
                                  'attributes' => ['class' => '', 'data-template-required' => '1'],
                              ];
                              include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
                              ?>
                            </form>
                            <button type="submit" form="tpl-form-<?= (int)$tpl['id'] ?>" title="Guardar ítem" aria-label="Guardar ítem"
                                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?> shrink-0">
                              <i data-lucide="save" class="w-3 h-3"></i>
                            </button>
                            <form hx-post="router.php?view=docuinmo_ajustes&action=ajustes_delete_template_item" hx-target="#main-content"
                                  hx-confirm="¿Eliminar «<?= s((string)$tpl['item_label']) ?>» de la plantilla?" class="inline-flex shrink-0">
                              <input type="hidden" name="id" value="<?= (int)$tpl['id'] ?>">
                              <button type="submit" title="Eliminar ítem" aria-label="Eliminar ítem" class="<?= s(ui_button_classes('danger', 'sm', true)) ?>">
                                <i data-lucide="trash-2" class="w-3 h-3"></i>
                              </button>
                            </form>
                          <?php else: ?>
                            <span class="flex-1 min-w-0 text-[12px] text-primary"><?= s((string)$tpl['item_label']) ?></span>
                            <?php if ((int)$tpl['obligatorio'] === 1): ?>
                              <span data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('warning', 'soft', 'xs')) ?>">Obligatorio</span>
                            <?php else: ?>
                              <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">Opcional</span>
                            <?php endif; ?>
                          <?php endif; ?>
                        </li>
                      <?php endforeach; ?>
                      <?php if (!$phItems): ?>
                        <li class="px-3 py-2 text-[11px] text-secondary italic bg-surface">Sin ítems. Los expedientes podrán pasar esta fase sin requisitos documentales.</li>
                      <?php endif; ?>
                      <!-- Alta de ítem -->
                      <?php if ($canManageTemplates): ?>
                      <li class="px-3 py-2 bg-neutral/20">
                        <form hx-post="router.php?view=docuinmo_ajustes&action=ajustes_save_template_item" hx-target="#main-content"
                              class="di-form flex flex-wrap items-center gap-2">
                          <input type="hidden" name="operacion_tipo" value="<?= s($opType) ?>">
                          <input type="hidden" name="phase" value="<?= s($phSlug) ?>">
                          <input type="hidden" name="orden" value="<?= (int)$nextOrden ?>">
                          <i data-lucide="plus" class="w-3.5 h-3.5 text-tertiary shrink-0"></i>
                              <input type="text" name="item_label" required placeholder="Nuevo ítem del checklist (p.ej. Nota simple registral)" aria-label="Nombre del ítem"
                                 class="flex-1 min-w-[180px] <?= s(ui_field_classes('text', 'sm', 'auto')) ?>">
                          <input type="hidden" name="obligatorio" value="0">
                          <?php
                          $coreFormChoice = [
                              'id' => 'di-template-required-new-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $phaseUid),
                              'name' => 'obligatorio',
                              'label' => 'Obligatorio',
                              'value' => '1',
                              'checked' => true,
                              'variant' => 'compact',
                          ];
                          include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
                          ?>
                          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> shrink-0">Añadir</button>
                        </form>
                      </li>
                      <?php endif; ?>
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
  <?php $genericPhases = di_generic_phases($pdo); ?>
  <details id="di-fases-genericas" class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none">
      <div class="min-w-0">
        <h3 class="font-display font-bold text-primary uppercase tracking-wide flex items-center gap-2">
          <i data-lucide="kanban" class="w-4 h-4 text-tertiary"></i>
          Fases genéricas del Kanban
        </h3>
        <p class="text-[11px] text-secondary mt-0.5">Columnas <strong>compartidas</strong> para el kanban cuando no filtras por tipo de operación. Opcionales: si no defines ninguna, el kanban «Todos los tipos» usa las fases de Compra.</p>
      </div>
      <?php if ($canManageSettings): ?><div class="flex items-center gap-2 shrink-0 ml-3" onclick="event.stopPropagation()">
        <?php if ($genericEdit): ?>
          <a href="router.php?view=docuinmo_ajustes" hx-get="router.php?view=docuinmo_ajustes" hx-target="#main-content" hx-push-url="true"
             class="<?= s(ui_button_classes('secondary', 'sm')) ?> cursor-pointer">
            <i data-lucide="check" class="w-3.5 h-3.5"></i> Hecho
          </a>
        <?php else: ?>
          <a href="router.php?view=docuinmo_ajustes&edit_generic=1" hx-get="router.php?view=docuinmo_ajustes&edit_generic=1" hx-target="#main-content" hx-push-url="true"
             class="<?= s(ui_button_classes('secondary', 'sm')) ?> cursor-pointer">
            <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Editar
          </a>
        <?php endif; ?>
        <button type="button"
                onclick="event.preventDefault(); this.closest('details').open=true; document.getElementById('di-add-generic-phase').classList.toggle('hidden')"
                class="<?= s(ui_button_classes('primary', 'sm')) ?>">+ Añadir fase</button>
      </div><?php endif; ?>
    </summary>
    <div class="px-5 pb-5 pt-3 border-t border-secondary/10 space-y-3">

      <?php if ($canManageSettings): ?><form id="di-add-generic-phase"
            hx-post="router.php?view=docuinmo_ajustes&action=generic_phase_save"
            hx-target="#main-content"
            class="hidden di-form border border-secondary/10 bg-neutral/30 rounded-md p-3 grid grid-cols-1 md:grid-cols-4 gap-2 text-[13px]">
        <label class="<?= s(ui_field_label_classes('md')) ?> md:col-span-3">
          <span class="label-mono text-[10px] text-secondary uppercase">Nombre de la fase</span>
          <input type="text" name="label" required placeholder="p.ej. Revisión legal externa" class="mt-1 <?= s(ui_field_classes('text', 'sm')) ?>">
        </label>
        <label class="<?= s(ui_field_label_classes('md')) ?>">
          <span class="label-mono text-[10px] text-secondary uppercase">Color</span>
          <select id="di-generic-phase-color-add" name="color" data-core-select data-core-select-engine="native" class="mt-1 <?= s(ui_field_classes('select', 'sm')) ?>">
            <?php foreach ($phaseColors as $c): ?><option value="<?= s($c) ?>"><?= s($c) ?></option><?php endforeach; ?>
          </select>
        </label>
        <div class="md:col-span-4 flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('di-add-generic-phase').classList.add('hidden')"
                  class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Crear fase</button>
        </div>
      </form><?php endif; ?>

      <?php if (!$genericPhases): ?>
        <div class="bg-neutral/20 border border-dashed border-secondary/20 rounded-md px-4 py-6 text-center">
          <p class="text-[12px] text-secondary">Aún no hay fases genéricas. Crea la primera con <strong>«+ Añadir fase»</strong>.</p>
          <p class="text-[10px] text-secondary mt-1 italic">Estas fases sirven como columnas comunes del kanban para todos los tipos de operación.</p>
        </div>
      <?php elseif ($genericEdit && $canManageSettings): ?>
        <!-- Modo edición -->
        <p class="text-[11px] text-secondary mb-2"><i data-lucide="move" class="w-3 h-3 inline -mt-0.5"></i> Tip: <strong>arrastra una fila</strong> desde <i data-lucide="grip-vertical" class="w-3 h-3 inline -mt-0.5"></i> para reordenar, o cambia el número de <strong>Orden</strong> y pulsa Guardar.</p>
        <div id="di-generic-phases-list" class="space-y-1.5">
          <div class="grid grid-cols-12 gap-2 px-3 py-1 text-[10px] label-mono text-secondary uppercase">
            <span class="col-span-1 text-center">Orden</span>
            <span class="col-span-5">Etiqueta</span>
            <span class="col-span-2">Color</span>
            <span class="col-span-4 text-right">Acciones</span>
          </div>
          <?php foreach ($genericPhases as $gp):
              $pal       = di_phase_color_palette((string)$gp['color']);
              $isVisible = (int)($gp['visible'] ?? 1) === 1;
          ?>
            <div class="di-generic-phase-row grid grid-cols-12 gap-2 items-center px-3 py-2 rounded-md border border-secondary/10 bg-neutral/10 <?= $isVisible ? '' : 'opacity-70' ?>"
                 data-id="<?= (int)$gp['id'] ?>" draggable="true">
              <div class="col-span-1 flex items-center gap-1">
                <span class="di-drag-handle cursor-grab active:cursor-grabbing text-secondary hover:text-tertiary p-1" title="Arrastra para reordenar">
                  <i data-lucide="grip-vertical" class="w-4 h-4"></i>
                </span>
                <input type="number" form="generic-phase-form-<?= (int)$gp['id'] ?>" name="orden"
                       value="<?= (int)($gp['orden'] ?? 0) ?>" min="0" step="10"
                       class="w-12 text-center <?= s(ui_field_classes('text', 'sm', 'auto', 'mono')) ?>"
                       title="Edita el número y pulsa Guardar" aria-label="Orden de la fase">
              </div>
              <form id="generic-phase-form-<?= (int)$gp['id'] ?>"
                    hx-post="router.php?view=docuinmo_ajustes&action=generic_phase_save&edit_generic=1"
                    hx-target="#main-content"
                    class="di-form col-span-7 grid grid-cols-7 gap-2 items-center">
                <input type="hidden" name="op" value="update">
                <input type="hidden" name="id" value="<?= (int)$gp['id'] ?>">
                <div class="col-span-5 flex items-center gap-2">
                  <span class="w-2 h-2 rounded-full <?= $pal['bar'] ?> shrink-0" title="<?= s((string)$gp['slug']) ?>"></span>
                  <input type="text" name="label" required value="<?= s((string)$gp['label']) ?>" aria-label="Nombre de la fase"
                         class="flex-1 <?= s(ui_field_classes('text', 'sm', 'auto')) ?>">
                </div>
                <select id="di-generic-phase-color-<?= (int)$gp['id'] ?>" name="color" aria-label="Color de la fase" data-core-select data-core-select-engine="native" class="col-span-2 <?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
                  <?php foreach ($phaseColors as $c): ?>
                    <option value="<?= s($c) ?>" <?= (string)$gp['color'] === $c ? 'selected' : '' ?>><?= s($c) ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
              <div class="col-span-4 flex items-center justify-end gap-2 flex-wrap">
                <button type="submit" form="generic-phase-form-<?= (int)$gp['id'] ?>" title="Guardar cambios"
                        class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
                  <i data-lucide="save" class="w-3.5 h-3.5"></i><span>Guardar</span>
                </button>
                <form hx-post="router.php?view=docuinmo_ajustes&action=generic_phase_save&edit_generic=1"
                      hx-target="#main-content" hx-trigger="change" class="flex items-center">
                  <input type="hidden" name="op" value="toggle_visibility">
                  <input type="hidden" name="id" value="<?= (int)$gp['id'] ?>">
                  <?php
                  $coreFormChoice = [
                      'id' => 'di-generic-phase-visible-edit-' . (int)$gp['id'],
                      'name' => '_dummy',
                      'label' => $isVisible ? 'Visible' : 'Oculta',
                      'value' => '1',
                      'checked' => $isVisible,
                      'variant' => 'compact',
                  ];
                  include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
                  ?>
                </form>
                <form hx-post="router.php?view=docuinmo_ajustes&action=generic_phase_save&edit_generic=1"
                      hx-target="#main-content"
                      hx-confirm="¿Eliminar la fase «<?= s((string)$gp['label']) ?>»?" class="inline-flex">
                  <input type="hidden" name="op" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$gp['id'] ?>">
                  <button type="submit" title="Eliminar" aria-label="Eliminar fase"
                          class="<?= s(ui_button_classes('danger', 'sm')) ?>">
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
              $pal       = di_phase_color_palette((string)$gp['color']);
              $isVisible = (int)($gp['visible'] ?? 1) === 1;
          ?>
            <div class="flex items-center justify-between gap-4 px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/10 <?= $isVisible ? '' : 'opacity-60' ?>">
              <div class="flex items-center gap-3 min-w-0 flex-1">
                <span class="w-2.5 h-2.5 rounded-full <?= $pal['bar'] ?> shrink-0"></span>
                <p class="text-[13px] text-primary font-semibold truncate"><?= s((string)$gp['label']) ?></p>
                <span class="text-[10px] font-mono text-secondary bg-secondary/10 px-1.5 py-0.5 rounded shrink-0" title="Orden">#<?= (int)($gp['orden'] ?? 0) ?></span>
                <span data-ds-component="badge" data-ds-accent="<?= s($phaseTone((string)$gp['color'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($phaseTone((string)$gp['color']), 'soft', 'xs')) ?> shrink-0"><?= s((string)$gp['color']) ?></span>
              </div>
              <?php if ($canManageSettings): ?><form hx-post="router.php?view=docuinmo_ajustes&action=generic_phase_save"
                    hx-target="#main-content" hx-trigger="change" class="flex items-center shrink-0">
                <input type="hidden" name="op" value="toggle_visibility">
                <input type="hidden" name="id" value="<?= (int)$gp['id'] ?>">
                <?php
                $coreFormChoice = [
                    'id' => 'di-generic-phase-visible-view-' . (int)$gp['id'],
                    'name' => '_dummy',
                    'label' => $isVisible ? 'Visible' : 'Oculta',
                    'value' => '1',
                    'checked' => $isVisible,
                    'variant' => 'compact',
                ];
                include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
                ?>
              </form><?php else: ?><span class="text-[11px] text-secondary"><?= $isVisible ? 'Visible' : 'Oculta' ?></span><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if ($canManageSettings): ?><p class="text-[10px] text-secondary italic mt-2 text-center">Pulsa <strong>Editar</strong> arriba para renombrar, cambiar color, reordenar o eliminar fases.</p><?php endif; ?>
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
      <?php if ($canManageSettings): ?><form hx-post="router.php?view=docuinmo_ajustes&action=settings_view_save" hx-target="#main-content" class="di-form flex flex-wrap items-center gap-3">
        <select id="di-default-view" name="default_view" aria-label="Vista por defecto" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'md', 'auto')) ?>">
          <option value="kanban" <?= $defaultView === 'kanban' ? 'selected' : '' ?>>Kanban</option>
          <option value="lista"  <?= $defaultView === 'lista'  ? 'selected' : '' ?>>Tabla / Lista</option>
        </select>
        <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar preferencia</button>
      </form><?php else: ?><p class="text-[13px] text-primary">Vista por defecto: <strong><?= $defaultView === 'lista' ? 'Tabla / Lista' : 'Kanban' ?></strong></p><?php endif; ?>
    </div>
  </details>

  <!-- ═══════════════ 4. CAMPOS PERSONALIZADOS ═══════════════ -->
  <details class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none">
      <div>
        <h3 class="font-display font-bold text-primary uppercase tracking-wide">Campos personalizados</h3>
        <p class="text-[11px] text-secondary mt-0.5">Añade datos extra al expediente, cliente o inmueble. Se rellenan en la pestaña «Resumen» de cada expediente.</p>
      </div>
      <?php if ($canManageSettings): ?><button type="button" onclick="event.preventDefault(); event.stopPropagation(); this.closest('details').open=true; document.getElementById('di-cf-form').classList.toggle('hidden')"
              class="<?= s(ui_button_classes('primary', 'sm')) ?>">+ Añadir campo</button>
      <?php endif; ?>
    </summary>
    <div class="px-5 pb-5 pt-3 border-t border-secondary/10 space-y-3">
      <?php if ($canManageSettings): ?><div id="di-cf-form" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/30">
        <form hx-post="router.php?view=docuinmo_ajustes&action=custom_field_save" hx-target="#main-content" class="di-form grid grid-cols-1 md:grid-cols-2 gap-3 text-[13px]">
          <label class="<?= s(ui_field_label_classes('md')) ?>"><span class="label-mono text-[10px] text-secondary uppercase">Etiqueta visible *</span><input type="text" name="field_label" required class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>"></label>
          <label class="<?= s(ui_field_label_classes('md')) ?>"><span class="label-mono text-[10px] text-secondary uppercase">Sección</span>
            <select id="di-custom-field-section" name="seccion" data-core-select data-core-select-engine="native" class="mt-1 <?= s(ui_field_classes('select', 'md')) ?>">
              <?php foreach ($secEntidades as $v => $l): ?><option value="<?= s($v) ?>"><?= s($l) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="<?= s(ui_field_label_classes('md')) ?>"><span class="label-mono text-[10px] text-secondary uppercase">Tipo</span>
            <select id="di-custom-field-type" name="field_type" data-core-select data-core-select-engine="native" class="mt-1 <?= s(ui_field_classes('select', 'md')) ?>">
              <?php foreach ($fieldTypes as $v => $l): ?><option value="<?= s($v) ?>"><?= s($l) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="<?= s(ui_field_label_classes('md')) ?>"><span class="label-mono text-[10px] text-secondary uppercase">Opciones (si desplegable)</span><input type="text" name="opciones" placeholder="Opción 1, Opción 2…" class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>"></label>
          <label class="<?= s(ui_field_label_classes('md')) ?>"><span class="label-mono text-[10px] text-secondary uppercase">Orden</span><input type="number" name="orden" value="100" min="0" class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>"></label>
          <div class="flex items-end gap-4">
            <?php
            $coreFormChoice = ['id' => 'di-custom-field-visible', 'name' => 'visible', 'label' => 'Visible', 'value' => '1', 'checked' => true];
            include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
            $coreFormChoice = ['id' => 'di-custom-field-required', 'name' => 'requerido', 'label' => 'Obligatorio', 'value' => '1', 'checked' => false];
            include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
            ?>
          </div>
          <div class="md:col-span-2 flex justify-end gap-2 mt-1">
            <button type="button" onclick="document.getElementById('di-cf-form').classList.add('hidden')" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Crear campo</button>
          </div>
        </form>
      </div><?php endif; ?>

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
                  <td class="px-3 py-2"><span class="<?= !empty($cf['visible']) ? 'text-success' : 'text-secondary' ?>"><?= !empty($cf['visible']) ? 'Sí' : 'No' ?></span></td>
                  <td class="px-3 py-2"><span class="<?= !empty($cf['requerido']) ? 'text-warning' : 'text-secondary' ?>"><?= !empty($cf['requerido']) ? 'Sí' : 'No' ?></span></td>
                  <td class="px-3 py-2 text-right">
                    <?php if ($canManageSettings): ?><form hx-post="router.php?view=docuinmo_ajustes&action=custom_field_delete" hx-target="#main-content" hx-confirm="¿Eliminar campo «<?= s((string)$cf['field_label']) ?>»?" class="inline">
                      <input type="hidden" name="field_id" value="<?= (int)$cf['id'] ?>">
                      <button type="submit" class="<?= s(ui_button_classes('danger', 'sm')) ?>">Eliminar</button>
                    </form><?php endif; ?>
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
      <?php if ($canManageSettings): ?><form hx-post="router.php?view=docuinmo_ajustes&action=settings_tabs_save" hx-target="#main-content" class="space-y-2">
        <input type="hidden" name="scope" value="panel">
        <?php foreach ($panelTabs as $slug => $def):
          $checked = in_array($slug, $panelTabsVisible, true);
        ?>
          <div class="flex items-center justify-between px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/30">
            <?php
            $coreFormChoice = [
                'id' => 'di-panel-tab-' . $slug,
                'name' => 'tabs[]',
                'label' => (string)$def['label'],
                'description' => (string)$def['desc'],
                'value' => (string)$slug,
                'checked' => $checked,
            ];
            include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
            ?>
          </div>
        <?php endforeach; ?>
        <div class="flex justify-end mt-2">
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar pestañas</button>
        </div>
      </form>
      <?php else: ?>
        <p class="text-sm text-secondary">Pestañas visibles: <?= s(implode(', ', array_map(static fn(string $slug): string => (string)($panelTabs[$slug]['label'] ?? $slug), $panelTabsVisible))) ?></p>
      <?php endif; ?>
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
      <?php if ($canManageSettings): ?><form hx-post="router.php?view=docuinmo_ajustes&action=settings_tabs_save" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-2 gap-2">
        <input type="hidden" name="scope" value="expediente">
        <?php foreach ($tabsCatalog as $slug => $def):
          $checked = in_array($slug, $visibleTabs, true);
          $locked  = $slug === 'dashboard';
        ?>
          <div class="flex items-center justify-between px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/30 <?= $checked ? '' : 'opacity-60' ?>">
            <div class="flex items-center gap-2">
              <i data-lucide="<?= s($def['icon']) ?>" class="w-3.5 h-3.5 text-secondary"></i>
              <?php if ($locked): ?><span class="text-[9px] uppercase tracking-wider text-secondary">sistema</span><?php endif; ?>
            </div>
            <?php if ($locked): ?>
              <?php
              $coreFormChoice = ['id' => 'di-expediente-tab-' . $slug, 'name' => 'tabs[]', 'label' => (string)$def['label'], 'value' => (string)$slug, 'checked' => true, 'disabled' => true];
              include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
              ?>
            <?php else: ?>
              <?php
              $coreFormChoice = ['id' => 'di-expediente-tab-' . $slug, 'name' => 'tabs[]', 'label' => (string)$def['label'], 'value' => (string)$slug, 'checked' => $checked];
              include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
              ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <div class="md:col-span-2 flex justify-end mt-2">
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar visibilidad</button>
        </div>
      </form>
      <?php else: ?>
        <p class="text-sm text-secondary">Pestañas visibles: <?= s(implode(', ', array_map(static fn(string $slug): string => (string)($tabsCatalog[$slug]['label'] ?? $slug), $visibleTabs))) ?></p>
      <?php endif; ?>
    </div>
  </details>

  <!-- ═══════════════ 6. SECCIONES DE LA FICHA ═══════════════ -->
  <details class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer list-none select-none">
      <div>
        <h3 class="font-display font-bold text-primary uppercase tracking-wide">Secciones de la ficha del expediente</h3>
        <p class="text-[11px] text-secondary mt-0.5">Controla qué bloques aparecen en la pestaña «Resumen» y añade los tuyos.</p>
      </div>
      <?php if ($canManageSettings): ?><button type="button" onclick="event.preventDefault(); event.stopPropagation(); this.closest('details').open=true; document.getElementById('di-section-form').classList.toggle('hidden')"
              class="<?= s(ui_button_classes('primary', 'sm')) ?>">+ Añadir sección</button>
      <?php endif; ?>
    </summary>
    <div class="px-5 pb-5 pt-3 border-t border-secondary/10 space-y-3">
      <?php if ($canManageSettings): ?><div id="di-section-form" class="hidden border border-secondary/10 rounded-md p-4 bg-neutral/30">
        <form hx-post="router.php?view=docuinmo_ajustes&action=section_save" hx-target="#main-content" class="di-form grid grid-cols-1 md:grid-cols-4 gap-3 text-[13px]">
          <label class="<?= s(ui_field_label_classes('md')) ?> md:col-span-2"><span class="label-mono text-[10px] text-secondary uppercase">Nombre *</span><input type="text" name="label" required class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>"></label>
          <label class="<?= s(ui_field_label_classes('md')) ?>"><span class="label-mono text-[10px] text-secondary uppercase">Icono</span><input type="text" name="icon" placeholder="folder-open" class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>"></label>
          <label class="<?= s(ui_field_label_classes('md')) ?>"><span class="label-mono text-[10px] text-secondary uppercase">Orden</span><input type="number" name="orden" value="100" class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>"></label>
          <div class="md:col-span-4 flex justify-end gap-2">
            <button type="button" onclick="document.getElementById('di-section-form').classList.add('hidden')" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
            <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Crear sección</button>
          </div>
        </form>
      </div>
      <?php endif; ?>

      <?php if ($canManageSettings): ?><form hx-post="router.php?view=docuinmo_ajustes&action=section_visibility_save" hx-target="#main-content" class="space-y-2">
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
              <?php if ($canManageSettings): ?><?php
              $coreFormChoice = [
                  'id' => 'di-section-visible-' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string)$sec['slug']),
                  'name' => 'visible[]',
                  'label' => '',
                  'value' => (string)$sec['slug'],
                  'checked' => $locked || $visible,
                  'disabled' => $locked,
                  'attributes' => ['aria-label' => 'Visible: ' . (string)$sec['label']],
              ];
              include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
              ?><?php else: ?><span class="text-secondary" aria-label="<?= $visible ? 'Visible' : 'Oculta' ?>"><?= $visible ? '✓' : '—' ?></span><?php endif; ?>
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
              <?php if ($canManageSettings && !(int)$sec['is_system']): ?>
                <form hx-post="router.php?view=docuinmo_ajustes&action=section_delete" hx-target="#main-content"
                      hx-confirm="¿Eliminar la sección «<?= s((string)$sec['label']) ?>»?" class="inline">
                  <input type="hidden" name="id" value="<?= (int)$sec['id'] ?>">
                  <button type="submit" class="<?= s(ui_button_classes('danger', 'sm')) ?>">Eliminar</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <div class="flex justify-end mt-2">
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar visibilidad</button>
        </div>
      </form>
      <?php else: ?>
        <div class="space-y-2">
          <?php foreach ($sections as $sec): ?>
            <div class="flex items-center justify-between px-3 py-2.5 rounded-md border border-secondary/10 bg-neutral/20">
              <span class="text-sm text-primary"><?= s((string)$sec['label']) ?></span>
              <span class="text-xs text-secondary"><?= (int)$sec['visible'] === 1 ? 'Visible' : 'Oculta' ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </details>

</div>

<script data-fragment-script="docuinmo-ajustes-drag">
(() => {
  const moduleRoot = document.querySelector('[data-module-root="docuinmo"]');
  const scope = moduleRoot?.closest('#main-content') || moduleRoot;
  if (scope && window.CoreSelect?.mount) window.CoreSelect.mount(scope);

  const list = document.getElementById('di-generic-phases-list');
  if (!list || list.dataset.diDragInit === '1') return;
  list.dataset.diDragInit = '1';

  let dragging = null;
  const ph = document.createElement('div');
  ph.className = 'h-12 rounded-md border-2 border-dashed border-tertiary/40 bg-tertiary/5';

  const rows = () => Array.from(list.querySelectorAll('.di-generic-phase-row'));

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
      await fetch('router.php?view=docuinmo_ajustes&action=generic_phase_save', {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: { 'HX-Request': 'true' }
      });
      if (window.htmx) {
        window.htmx.ajax('GET', 'router.php?view=docuinmo_ajustes&edit_generic=1', '#main-content');
      }
    } catch (err) {
      alert('No se pudo guardar el nuevo orden.');
    }
  });
})();
</script>
