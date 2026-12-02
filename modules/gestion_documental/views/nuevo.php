<?php
/**
 * Gestión Documental · Nuevo expediente (formulario completo, tipo paso a paso).
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/_helpers.php';

$flash = is_array($module_action_result ?? null) ? $module_action_result : null;

$clients = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$users   = $pdo->query('SELECT id, name FROM users ORDER BY name ASC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC) ?: [];

$selectedClient = (int)($_GET['client_id'] ?? 0);
?>
<div data-module-root="gestdoc" class="max-w-3xl mx-auto space-y-4">

  <?php if ($flash && !empty($flash['error'])): ?>
    <div class="bg-red-500/10 border border-red-500/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="alert-triangle" class="w-4 h-4 text-red-600"></i>
      <p class="text-[12px] text-red-700"><?= s((string)$flash['error']) ?></p>
    </div>
  <?php endif; ?>

  <div class="flex items-center gap-3">
    <button hx-get="router.php?view=gestdoc_panel" hx-target="#main-content" hx-push-url="true"
            class="h-9 w-9 rounded-lg bg-neutral border border-secondary/20 text-secondary grid place-items-center hover:bg-tertiary/10 hover:text-tertiary">
      <i data-lucide="arrow-left" class="w-4 h-4"></i>
    </button>
    <h1 class="text-xl font-bold text-primary">Nuevo expediente</h1>
  </div>

  <form hx-post="router.php?view=gestdoc_panel&action=create_expediente" hx-target="#main-content" class="gd-form space-y-4">

    <!-- 1. Cliente -->
    <section class="bg-surface rounded-xl border border-secondary/10 p-5 space-y-3">
      <h3 class="font-bold text-primary">1. Cliente</h3>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
        <span class="label-mono text-[10px] text-secondary uppercase">Cliente existente</span>
        <select name="client_id" required class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
          <option value="">Selecciona un cliente…</option>
          <?php foreach ($clients as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $selectedClient === (int)$c['id'] ? 'selected' : '' ?>><?= s((string)$c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <p class="text-[11px] text-secondary">¿Cliente nuevo? Créalo primero en el módulo de Clientes.</p>
    </section>

    <!-- 2. Operación y asunto -->
    <?php
      // Fases por tipo de operación: el select de fase inicial se repuebla por
      // JS según el tipo elegido (cada tipo tiene su propio flujo).
      $opTypes = gd_all_operation_types($pdo, true);
      $phasesByOpJson = [];
      foreach (array_keys($opTypes) as $opSlug) {
          $phasesByOpJson[$opSlug] = array_map(
              fn($p) => ['slug' => (string)$p['slug'], 'label' => (string)$p['label']],
              gd_phases_for($pdo, $opSlug)
          );
      }
      $firstOp     = array_key_first($opTypes);
      $firstPhases = $firstOp !== null ? ($phasesByOpJson[$firstOp] ?? []) : [];
    ?>
    <section class="bg-surface rounded-xl border border-secondary/10 p-5 space-y-3">
      <h3 class="font-bold text-primary">2. Operación y asunto</h3>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[13px]">
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Tipo de operación *</span>
          <select id="gd-nuevo-op" name="operacion_tipo" required class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <?php foreach ($opTypes as $v => $l): ?>
              <option value="<?= s($v) ?>"><?= s($l) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Tamaño de operación</span>
          <select name="operation_size" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <?php foreach (gd_operation_sizes() as $v => $l): ?>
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
        <select id="gd-nuevo-phase" name="current_phase" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
          <?php foreach ($firstPhases as $ph): ?>
            <option value="<?= s($ph['slug']) ?>"><?= s($ph['label']) ?></option>
          <?php endforeach; ?>
          <?php if (!$firstPhases): ?><option value="">— sin fases configuradas —</option><?php endif; ?>
        </select>
        <p class="text-[10px] text-secondary mt-1 italic">
          Fases del flujo elegido, configurables en
          <a hx-get="router.php?view=gestdoc_ajustes" hx-target="#main-content" hx-push-url="true" class="text-tertiary cursor-pointer hover:underline">Ajustes</a>.
          El expediente empieza normalmente en la primera.
        </p>
      </label>
      <script type="application/json" id="gd-phases-by-op"><?= json_encode($phasesByOpJson, JSON_UNESCAPED_UNICODE) ?></script>
      <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">
        <span class="label-mono text-[10px] text-secondary uppercase">Ubicación / referencia</span>
        <input type="text" name="asunto_ubicacion" placeholder="Calle Mayor 1, 2º A"
               class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1">
      </label>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[13px]">
        <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Localidad</span><input type="text" name="asunto_localidad" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
        <label class="block"><span class="label-mono text-[10px] text-secondary uppercase">Importe (€)</span><input type="number" name="asunto_valor" placeholder="280000" class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> mt-1"></label>
      </div>
    </section>

    <!-- 3. Responsables -->
    <section class="bg-surface rounded-xl border border-secondary/10 p-5 space-y-3">
      <h3 class="font-bold text-primary">3. Responsables</h3>
      <p class="text-[12px] text-secondary">Tú serás asignado automáticamente como comercial.</p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[13px]">
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Responsable Firmas</span>
          <select name="responsable_firmas_user_id" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= s((string)$u['name']) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="block">
          <span class="label-mono text-[10px] text-secondary uppercase">Responsable Marketing</span>
          <select name="responsable_marketing_user_id" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?> mt-1">
            <option value="">Sin asignar</option>
            <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= s((string)$u['name']) ?></option><?php endforeach; ?>
          </select>
        </label>
      </div>
    </section>

    <!-- Notas -->
    <section class="bg-surface rounded-xl border border-secondary/10 p-5 space-y-3">
      <h3 class="font-bold text-primary">Notas adicionales</h3>
      <textarea name="notas" rows="3" placeholder="Observaciones, contexto inicial…" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?>"></textarea>
    </section>

    <div class="flex justify-end gap-2">
      <button type="button" hx-get="router.php?view=gestdoc_panel" hx-target="#main-content" hx-push-url="true"
              class="px-3 py-2 rounded-md border border-secondary/20 text-secondary text-[12px]">Cancelar</button>
      <button type="submit" data-motion-pop="1"
              class="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">
        <i data-lucide="save" class="w-4 h-4"></i> Crear expediente
      </button>
    </div>

  </form>
</div>

<script data-fragment-script="gestdoc-nuevo-phases">
(() => {
  const opSel    = document.getElementById('gd-nuevo-op');
  const phaseSel = document.getElementById('gd-nuevo-phase');
  const dataEl   = document.getElementById('gd-phases-by-op');
  if (!opSel || !phaseSel || !dataEl || opSel.dataset.gdInit === '1') return;
  opSel.dataset.gdInit = '1';
  let phasesByOp = {};
  try { phasesByOp = JSON.parse(dataEl.textContent || '{}'); } catch (_) {}
  opSel.addEventListener('change', () => {
    const phases = phasesByOp[opSel.value] || [];
    phaseSel.innerHTML = '';
    if (!phases.length) {
      const o = document.createElement('option');
      o.value = ''; o.textContent = '— sin fases configuradas —';
      phaseSel.appendChild(o);
      return;
    }
    phases.forEach((p) => {
      const o = document.createElement('option');
      o.value = p.slug; o.textContent = p.label;
      phaseSel.appendChild(o);
    });
  });
})();
</script>
