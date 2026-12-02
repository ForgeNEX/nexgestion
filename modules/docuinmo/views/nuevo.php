<?php
/**
 * DocuInmo · Nuevo expediente (formulario completo, tipo paso a paso).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/_helpers.php';

$flash = is_array($module_action_result ?? null) ? $module_action_result : null;

$permissionManager = $gestor_modulos ?? null;
$canCreateExpediente = is_object($permissionManager)
    && method_exists($permissionManager, 'tienePermiso')
    && $permissionManager->tienePermiso('docuinmo', 'docuinmo_panel.gestionar', $current_group_id ?? null);

$clients = $canCreateExpediente
    ? ($pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC) ?: [])
    : [];
$users = $canCreateExpediente
    ? ($pdo->query('SELECT id, name FROM users ORDER BY name ASC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC) ?: [])
    : [];

$selectedClient = (int)($_GET['client_id'] ?? 0);
?>
<div data-module-root="docuinmo" class="max-w-3xl mx-auto space-y-4">

  <?php if ($flash && !empty($flash['error'])): ?>
    <div data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="assertive" class="bg-danger/10 border border-danger/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="alert-triangle" data-ds-accent="danger" data-ds-accent-role="icon" class="w-4 h-4"></i>
      <p class="text-[12px]"><?= s((string)$flash['error']) ?></p>
    </div>
  <?php endif; ?>

  <div class="flex items-center gap-3">
    <a href="router.php?view=docuinmo_panel" hx-get="router.php?view=docuinmo_panel" hx-target="#main-content" hx-push-url="true"
       aria-label="Volver al panel" title="Volver al panel"
       class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>">
      <i data-lucide="arrow-left" class="w-4 h-4"></i>
    </a>
    <h1 class="text-xl font-bold text-primary">Nuevo expediente</h1>
  </div>

  <?php if ($canCreateExpediente): ?>
  <form hx-post="router.php?view=docuinmo_panel&action=create_expediente" hx-target="#main-content" class="di-form space-y-4">

    <!-- 1. Cliente -->
    <section class="bg-surface rounded-xl border border-secondary/10 p-5 space-y-3">
      <h3 class="font-bold text-primary">1. Cliente</h3>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
        <span class="label-mono text-[10px] text-secondary uppercase">Cliente existente</span>
        <select id="di-nuevo-client" name="client_id" required data-core-select class="<?= s(ui_field_classes('select', 'md')) ?> mt-1">
          <option value="">Selecciona un cliente…</option>
          <?php foreach ($clients as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $selectedClient === (int)$c['id'] ? 'selected' : '' ?>><?= s((string)$c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <p class="text-[11px] text-secondary">¿Cliente nuevo? Créalo primero en el módulo de Clientes.</p>
    </section>

    <!-- 2. Operación e inmueble -->
    <?php
      // Fases por tipo de operación: el select de fase inicial se repuebla por
      // JS según el tipo elegido (cada tipo tiene su propio flujo).
      $opTypes = di_all_operation_types($pdo, true);
      $phasesByOpJson = [];
      foreach (array_keys($opTypes) as $opSlug) {
          $phasesByOpJson[$opSlug] = array_map(
              fn($p) => ['slug' => (string)$p['slug'], 'label' => (string)$p['label']],
              di_phases_for($pdo, $opSlug)
          );
      }
      $firstOp     = array_key_first($opTypes);
      $firstPhases = $firstOp !== null ? ($phasesByOpJson[$firstOp] ?? []) : [];
    ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-5 space-y-3">
      <h3 class="font-bold text-primary">2. Operación e inmueble</h3>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[13px]">
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Tipo de operación *</span>
          <select id="di-nuevo-op" name="operacion_tipo" required data-core-select class="<?= s(ui_field_classes('select', 'md')) ?> mt-1">
            <?php foreach ($opTypes as $v => $l): ?>
              <option value="<?= s($v) ?>"><?= s($l) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Tamaño de operación</span>
          <select id="di-nuevo-size" name="operation_size" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'md')) ?> mt-1">
            <?php foreach (di_operation_sizes() as $v => $l): ?>
              <option value="<?= s($v) ?>"><?= s($l) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>

      <!-- Fase inicial (del flujo del tipo elegido) -->
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
        <span class="label-mono text-[10px] text-secondary uppercase flex items-center gap-1.5">
          <i data-lucide="kanban" class="w-3 h-3 text-tertiary"></i>
          Fase inicial
        </span>
        <select id="di-nuevo-phase" name="current_phase" data-core-select class="<?= s(ui_field_classes('select', 'md')) ?> mt-1">
          <?php foreach ($firstPhases as $ph): ?>
            <option value="<?= s($ph['slug']) ?>"><?= s($ph['label']) ?></option>
          <?php endforeach; ?>
          <?php if (!$firstPhases): ?><option value="">— sin fases configuradas —</option><?php endif; ?>
        </select>
        <p class="text-[10px] text-secondary mt-1 italic">
          Fases del flujo elegido, configurables en
          <a hx-get="router.php?view=docuinmo_ajustes" hx-target="#main-content" hx-push-url="true" class="text-tertiary cursor-pointer hover:underline">Ajustes</a>.
          El expediente empieza normalmente en la primera.
        </p>
      </label>
      <script type="application/json" id="di-phases-by-op"><?= json_encode($phasesByOpJson, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
        <span class="label-mono text-[10px] text-secondary uppercase">Dirección del inmueble</span>
        <input type="text" name="property_address" placeholder="Calle Mayor 1, 2º A"
               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1">
      </label>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[13px]">
        <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Ciudad</span><input type="text" name="property_city" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Precio (€)</span><input type="number" name="property_price" placeholder="280000" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-[13px]">
        <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Superficie (m²)</span><input type="number" name="property_m2" placeholder="85" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Habitaciones</span><input type="number" name="property_rooms" placeholder="3" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Baños</span><input type="number" name="property_baths" placeholder="2" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
      </div>
    </section>

    <!-- 3. Responsables -->
    <section class="bg-surface rounded-xl border border-secondary/10 p-5 space-y-3">
      <h3 class="font-bold text-primary">3. Responsables</h3>
      <p class="text-[12px] text-secondary">Tú serás asignado automáticamente como comercial.</p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[13px]">
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Responsable Firmas</span>
          <select id="di-nuevo-user-firmas" name="responsable_firmas_user_id" data-core-select class="<?= s(ui_field_classes('select', 'md')) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= s((string)$u['name']) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Responsable Marketing</span>
          <select id="di-nuevo-user-marketing" name="responsable_marketing_user_id" data-core-select class="<?= s(ui_field_classes('select', 'md')) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= s((string)$u['name']) ?></option><?php endforeach; ?>
          </select>
        </label>
      </div>
    </section>

    <!-- Notas -->
    <section class="bg-surface rounded-xl border border-secondary/10 p-5 space-y-3">
      <h3 class="font-bold text-primary">Notas adicionales</h3>
      <label for="di-nuevo-notas" class="<?= s(ui_field_label_classes('md')) ?>">Observaciones, contexto inicial</label>
      <textarea id="di-nuevo-notas" name="notas" rows="3" placeholder="Observaciones, contexto inicial…" class="<?= s(ui_field_classes('textarea', 'md')) ?>"></textarea>
    </section>

    <div class="flex justify-end gap-2">
      <a href="router.php?view=docuinmo_panel" hx-get="router.php?view=docuinmo_panel" hx-target="#main-content" hx-push-url="true"
         class="<?= s(ui_button_classes('secondary', 'md')) ?>">Cancelar</a>
      <button type="submit" data-motion-pop="1"
              class="<?= s(ui_button_classes('primary', 'md')) ?>">
        <i data-lucide="save" class="w-4 h-4"></i> Crear expediente
      </button>
    </div>

  </form>
  <?php else: ?>
    <div data-ds-accent="warning" data-ds-accent-role="text" role="status" aria-live="polite" class="bg-warning/10 border border-warning/30 rounded-xl p-4 text-[13px]">
      No tienes permiso para crear expedientes. Puedes volver al panel o solicitar acceso a un administrador.
    </div>
  <?php endif; ?>
</div>

<script data-fragment-script="docuinmo-nuevo-phases">
(() => {
  const moduleRoot = document.querySelector('[data-module-root="docuinmo"]');
  if (moduleRoot && window.CoreSelect?.mount) window.CoreSelect.mount(moduleRoot);
  const opSel    = document.getElementById('di-nuevo-op');
  const phaseSel = document.getElementById('di-nuevo-phase');
  const dataEl   = document.getElementById('di-phases-by-op');
  if (!opSel || !phaseSel || !dataEl || opSel.dataset.diInit === '1') return;
  opSel.dataset.diInit = '1';
  let phasesByOp = {};
  try { phasesByOp = JSON.parse(dataEl.textContent || '{}'); } catch (_) {}
  opSel.addEventListener('change', () => {
    const phases = phasesByOp[opSel.value] || [];
    const options = phases.length
      ? phases.map((phase) => ({ value: phase.slug, label: phase.label }))
      : [{ value: '', label: '— sin fases configuradas —' }];
    const selected = options[0].value;
    if (window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
      window.CoreSelect.setOptions(phaseSel, options, selected);
      return;
    }
    phaseSel.replaceChildren();
    options.forEach((option) => {
      const node = document.createElement('option');
      node.value = option.value;
      node.textContent = option.label;
      phaseSel.appendChild(node);
    });
    phaseSel.value = selected;
  });
})();
</script>
