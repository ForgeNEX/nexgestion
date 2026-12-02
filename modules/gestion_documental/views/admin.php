<?php
/**
 * Gestión Documental · Plantillas del checklist (vista clásica, solo lectura rápida).
 *
 * La edición completa de tipos de operación, fases y checklist vive ahora en
 * «Ajustes globales» (gestdoc_ajustes). Esta vista se mantiene como acceso
 * directo de consulta/edición rápida de plantillas.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/_helpers.php';

$flash = is_array($module_action_result ?? null) ? $module_action_result : null;
$canManageTemplates = isset($gestor_modulos, $current_group_id)
    && is_object($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestdoc', 'gestdoc_admin.gestionar', $current_group_id);

$allOpTypes = gd_all_operation_types($pdo);
$rows = $pdo->query('SELECT * FROM mod_gestdoc_templates ORDER BY operacion_tipo, phase, orden, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];

$grouped = [];
foreach ($rows as $r) {
    $grouped[(string)$r['operacion_tipo']][(string)$r['phase']][] = $r;
}

// Fases por tipo para el selector del formulario (repoblado por JS)
$phasesByOpJson = [];
foreach (array_keys($allOpTypes) as $opSlug) {
    $phasesByOpJson[$opSlug] = array_map(
        fn($p) => ['slug' => (string)$p['slug'], 'label' => (string)$p['label']],
        gd_phases_for($pdo, $opSlug)
    );
}
$firstOp = array_key_first($allOpTypes);
?>
<div data-module-root="gestdoc" class="space-y-4">

  <?php if ($flash && !empty($flash['ok'])): ?>
    <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-lg px-4 py-2 text-[12px] text-emerald-700">
      <?= s((string)($flash['message'] ?? 'Operación correcta.')) ?>
    </div>
  <?php elseif ($flash && !empty($flash['error'])): ?>
    <div class="bg-red-500/10 border border-red-500/30 rounded-lg px-4 py-2 text-[12px] text-red-700">
      <?= s((string)$flash['error']) ?>
    </div>
  <?php endif; ?>

  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <p class="text-[10px] label-mono uppercase tracking-widest text-secondary">Módulo · Gestión Documental</p>
      <h1 class="text-2xl font-display font-bold text-primary">Plantillas de checklist</h1>
      <p class="text-[12px] text-secondary mt-1">Al crear un expediente, los ítems se materializan desde estas plantillas según su tipo de operación y fase. La gestión completa (tipos, fases y checklist) está en
        <a hx-get="router.php?view=gestdoc_ajustes" hx-target="#main-content" hx-push-url="true" class="text-tertiary cursor-pointer hover:underline">Ajustes globales</a>.</p>
    </div>
    <a hx-get="router.php?view=gestdoc_panel" hx-target="#main-content" hx-push-url="true"
       class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">
      <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver al panel
    </a>
  </div>

  <?php if (!$canManageTemplates): ?>
    <p role="status" aria-live="polite" class="rounded-lg border border-secondary/15 bg-surface px-4 py-2 text-[12px] text-secondary">
      Modo de solo lectura: tu grupo puede consultar las plantillas, pero no modificarlas.
    </p>
  <?php endif; ?>

  <section class="bg-surface rounded-xl border border-secondary/10 p-4">
    <h3 class="font-bold text-primary mb-3">Añadir ítem a plantilla</h3>
    <?php if ($canManageTemplates): ?>
    <form hx-post="router.php?view=gestdoc_admin&action=save_template_item" hx-target="#main-content" class="gd-form grid grid-cols-1 md:grid-cols-6 gap-3 items-end text-[13px]">
      <label class="block">
        <span class="label-mono text-[10px] text-secondary uppercase">Tipo operación</span>
        <select id="gd-admin-op" name="operacion_tipo" data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
          <?php foreach ($allOpTypes as $v => $l): ?>
            <option value="<?= s($v) ?>"><?= s($l) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="block">
        <span class="label-mono text-[10px] text-secondary uppercase">Fase</span>
        <select id="gd-admin-phase" name="phase" required data-core-select data-core-select-search="false" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
          <?php foreach (($phasesByOpJson[$firstOp] ?? []) as $ph): ?>
            <option value="<?= s($ph['slug']) ?>"><?= s($ph['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="block md:col-span-2">
        <span class="label-mono text-[10px] text-secondary uppercase">Etiqueta *</span>
        <input type="text" name="item_label" placeholder="DNI del cliente" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1" required>
      </label>
      <label class="block">
        <span class="label-mono text-[10px] text-secondary uppercase">Orden</span>
        <input type="number" name="orden" value="100" min="1" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1">
      </label>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> inline-flex items-center gap-2 md:col-span-1">
        <input type="hidden" name="obligatorio" value="0">
        <input type="checkbox" name="obligatorio" value="1" checked class="<?= htmlspecialchars(ui_field_classes('choice', 'md', 'auto'), ENT_QUOTES) ?>"> Obligatorio
      </label>
      <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> md:col-span-5 md:w-fit md:ml-auto">
        <i data-lucide="plus" class="w-4 h-4"></i> Añadir a plantilla
      </button>
    </form>
    <?php endif; ?>
    <script type="application/json" id="gd-admin-phases-by-op"><?= json_encode($phasesByOpJson, JSON_UNESCAPED_UNICODE) ?></script>
  </section>

  <?php foreach ($allOpTypes as $opType => $opLabel): ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-4">
      <h3 class="font-bold text-primary mb-3"><?= s($opLabel) ?> <span class="text-[10px] font-mono text-secondary font-normal"><?= s($opType) ?></span></h3>
      <?php if (empty($grouped[$opType])): ?>
        <p class="text-[12px] text-secondary">Sin ítems en plantilla.</p>
      <?php else: foreach ($grouped[$opType] as $phase => $items): ?>
        <div class="mb-3">
          <p class="text-[11px] label-mono text-secondary uppercase mb-1.5"><?= s(gd_phase_label($pdo, $opType, (string)$phase)) ?> <span class="font-mono normal-case text-[10px]">(<?= s((string)$phase) ?>)</span></p>
          <ul class="divide-y divide-secondary/10 border border-secondary/10 rounded-md overflow-hidden">
            <?php foreach ($items as $it): ?>
              <li class="flex items-center justify-between gap-3 px-3 py-2 bg-neutral/10">
                <div class="min-w-0">
                  <p class="text-[13px] text-primary truncate">
                    <?= s((string)$it['item_label']) ?>
                    <?php if ((int)$it['obligatorio']): ?><span class="text-rose-500 text-[10px] font-bold ml-1" title="Obligatorio: bloquea el paso de fase">OBLIG.</span>
                    <?php else: ?><span class="text-secondary text-[10px] ml-1">opcional</span><?php endif; ?>
                  </p>
                  <p class="text-[10px] text-secondary">clave: <span class="font-mono"><?= s((string)$it['item_key']) ?></span> · orden: <?= (int)$it['orden'] ?></p>
                </div>
                <?php if ($canManageTemplates): ?>
                  <form hx-post="router.php?view=gestdoc_admin&action=delete_template_item" hx-target="#main-content" hx-confirm="¿Eliminar ítem de la plantilla?">
                    <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                    <button type="submit" class="<?= htmlspecialchars(ui_button_classes('danger', 'sm'), ENT_QUOTES) ?>">Eliminar</button>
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

<script data-fragment-script="gestdoc-admin-phases">
(() => {
  const moduleRoot = document.querySelector('[data-module-root="gestdoc"]');
  if (moduleRoot && window.CoreSelect) window.CoreSelect.mount(moduleRoot);
  const opSel    = document.getElementById('gd-admin-op');
  const phaseSel = document.getElementById('gd-admin-phase');
  const dataEl   = document.getElementById('gd-admin-phases-by-op');
  if (!opSel || !phaseSel || !dataEl || opSel.dataset.gdInit === '1') return;
  opSel.dataset.gdInit = '1';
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
