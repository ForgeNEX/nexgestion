<?php
/**
 * DocuInmo · Plantillas del checklist (vista clásica, solo lectura rápida).
 *
 * La edición completa de tipos de operación, fases y checklist vive ahora en
 * «Ajustes globales» (docuinmo_ajustes). Esta vista se mantiene como acceso
 * directo de consulta/edición rápida de plantillas.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/_helpers.php';

$flash = is_array($module_action_result ?? null) ? $module_action_result : null;

$allOpTypes = di_all_operation_types($pdo);
$rows = $pdo->query('SELECT * FROM mod_docuinmo_templates ORDER BY operacion_tipo, phase, orden, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];

$grouped = [];
foreach ($rows as $r) {
    $grouped[(string)$r['operacion_tipo']][(string)$r['phase']][] = $r;
}

// Fases por tipo para el selector del formulario (repoblado por JS)
$phasesByOpJson = [];
foreach (array_keys($allOpTypes) as $opSlug) {
    $phasesByOpJson[$opSlug] = array_map(
        fn($p) => ['slug' => (string)$p['slug'], 'label' => (string)$p['label']],
        di_phases_for($pdo, $opSlug)
    );
}
$firstOp = array_key_first($allOpTypes);
$canManageTemplates = isset($gestor_modulos)
    && method_exists($gestor_modulos, 'tienePermiso')
    && $gestor_modulos->tienePermiso('docuinmo', 'docuinmo_admin.gestionar', $current_group_id ?? null);
?>
<div data-module-root="docuinmo" class="space-y-4">

  <?php if ($flash && !empty($flash['ok'])): ?>
    <div data-ds-accent="success" data-ds-accent-role="text" role="status" aria-live="polite" class="bg-success/10 border border-success/30 rounded-lg px-4 py-2 text-[12px]">
      <?= s((string)($flash['message'] ?? 'Operación correcta.')) ?>
    </div>
  <?php elseif ($flash && !empty($flash['error'])): ?>
    <div data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="assertive" class="bg-danger/10 border border-danger/30 rounded-lg px-4 py-2 text-[12px]">
      <?= s((string)$flash['error']) ?>
    </div>
  <?php endif; ?>

  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <p class="text-[10px] label-mono uppercase tracking-widest text-secondary">Módulo · DocuInmo</p>
      <h1 class="text-2xl font-display font-bold text-primary">Plantillas de checklist</h1>
      <p class="text-[12px] text-secondary mt-1">Al crear un expediente, los ítems se materializan desde estas plantillas según su tipo de operación y fase. La gestión completa (tipos, fases y checklist) está en
        <a href="router.php?view=docuinmo_ajustes" hx-get="router.php?view=docuinmo_ajustes" hx-target="#main-content" hx-push-url="true" class="text-tertiary cursor-pointer hover:underline">Ajustes globales</a>.</p>
    </div>
    <a href="router.php?view=docuinmo_panel" hx-get="router.php?view=docuinmo_panel" hx-target="#main-content" hx-push-url="true"
       class="<?= s(ui_button_classes('secondary', 'sm')) ?> cursor-pointer">
      <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver al panel
    </a>
  </div>

  <section class="bg-surface rounded-xl border border-secondary/10 p-4">
    <h3 class="font-bold text-primary mb-3">Añadir ítem a plantilla</h3>
    <?php if ($canManageTemplates): ?>
    <form hx-post="router.php?view=docuinmo_admin&action=save_template_item" hx-target="#main-content" class="di-form grid grid-cols-1 md:grid-cols-6 gap-3 items-end text-[13px]">
      <label class="block">
        <span class="label-mono text-[10px] text-secondary uppercase">Tipo operación</span>
        <select id="di-admin-op" name="operacion_tipo" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'md')) ?> mt-1">
          <?php foreach ($allOpTypes as $v => $l): ?>
            <option value="<?= s($v) ?>"><?= s($l) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="block">
        <span class="label-mono text-[10px] text-secondary uppercase">Fase</span>
        <select id="di-admin-phase" name="phase" required data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'md')) ?> mt-1">
          <?php foreach (($phasesByOpJson[$firstOp] ?? []) as $ph): ?>
            <option value="<?= s($ph['slug']) ?>"><?= s($ph['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="block md:col-span-2">
        <span class="label-mono text-[10px] text-secondary uppercase">Etiqueta *</span>
        <input type="text" name="item_label" placeholder="DNI del cliente" class="<?= s(ui_field_classes('text', 'md')) ?> mt-1" required>
      </label>
      <label class="block">
        <span class="label-mono text-[10px] text-secondary uppercase">Orden</span>
        <input type="number" name="orden" value="100" min="1" class="<?= s(ui_field_classes('text', 'md')) ?> mt-1">
      </label>
      <div class="md:col-span-1">
        <input type="hidden" name="obligatorio" value="0">
        <?php
        $coreFormChoice = ['id' => 'di-admin-obligatorio', 'name' => 'obligatorio', 'label' => 'Obligatorio', 'value' => '1', 'checked' => true];
        include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';
        ?>
      </div>
      <button type="submit" class="<?= s(ui_button_classes('primary', 'md')) ?> md:col-span-5 md:w-fit md:ml-auto">
        <i data-lucide="plus" class="w-4 h-4"></i> Añadir a plantilla
      </button>
    </form>
    <script type="application/json" id="di-admin-phases-by-op"><?= json_encode($phasesByOpJson, JSON_UNESCAPED_UNICODE) ?></script>
    <?php else: ?>
      <p class="text-[12px] text-secondary">Consulta de solo lectura; no tienes permiso para modificar plantillas.</p>
    <?php endif; ?>
  </section>

  <?php foreach ($allOpTypes as $opType => $opLabel): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <h3 class="font-bold text-primary mb-3"><?= s($opLabel) ?> <span class="text-[10px] font-mono text-secondary font-normal"><?= s($opType) ?></span></h3>
      <?php if (empty($grouped[$opType])): ?>
        <p class="text-[12px] text-secondary">Sin ítems en plantilla.</p>
      <?php else: foreach ($grouped[$opType] as $phase => $items): ?>
        <div class="mb-3">
          <p class="text-[11px] label-mono text-secondary uppercase mb-1.5"><?= s(di_phase_label($pdo, $opType, (string)$phase)) ?> <span class="font-mono normal-case text-[10px]">(<?= s((string)$phase) ?>)</span></p>
          <ul class="divide-y divide-secondary/10 border border-secondary/10 rounded-md overflow-hidden">
            <?php foreach ($items as $it): ?>
              <li class="flex items-center justify-between gap-3 px-3 py-2 bg-neutral/10">
                <div class="min-w-0">
                  <p class="text-[13px] text-primary truncate">
                    <?= s((string)$it['item_label']) ?>
                    <?php if ((int)$it['obligatorio']): ?><span data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('danger', 'soft', 'xs', true)) ?> ml-1" title="Obligatorio: bloquea el paso de fase">OBLIG.</span>
                    <?php else: ?><span class="text-secondary text-[10px] ml-1">opcional</span><?php endif; ?>
                  </p>
                  <p class="text-[10px] text-secondary">clave: <span class="font-mono"><?= s((string)$it['item_key']) ?></span> · orden: <?= (int)$it['orden'] ?></p>
                </div>
                <?php if ($canManageTemplates): ?>
                  <form hx-post="router.php?view=docuinmo_admin&action=delete_template_item" hx-target="#main-content" hx-confirm="¿Eliminar ítem de la plantilla?">
                    <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                    <button type="submit" class="<?= s(ui_button_classes('danger', 'sm')) ?>">Eliminar</button>
                  </form>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endforeach; endif; ?>
    </section>
  <?php endforeach; ?>

</div>

<script data-fragment-script="docuinmo-admin-phases">
(() => {
  const moduleRoot = document.querySelector('[data-module-root="docuinmo"]');
  if (moduleRoot && window.CoreSelect?.mount) window.CoreSelect.mount(moduleRoot);
  const opSel    = document.getElementById('di-admin-op');
  const phaseSel = document.getElementById('di-admin-phase');
  const dataEl   = document.getElementById('di-admin-phases-by-op');
  if (!opSel || !phaseSel || !dataEl || opSel.dataset.diInit === '1') return;
  opSel.dataset.diInit = '1';
  let phasesByOp = {};
  try { phasesByOp = JSON.parse(dataEl.textContent || '{}'); } catch (_) {}
  opSel.addEventListener('change', () => {
    const phases = phasesByOp[opSel.value] || [];
    phaseSel.innerHTML = '';
    phases.forEach((p) => {
      const o = document.createElement('option');
      o.value = p.slug; o.textContent = p.label;
      phaseSel.appendChild(o);
    });
  });
})();
</script>
