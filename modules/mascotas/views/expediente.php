<?php
require_once __DIR__ . '/../../../db.php';
$petId = (int) ($_GET['id'] ?? 0);
if ($petId <= 0) {
    echo '<div class="p-4">Expediente no válido.</div>';
    return;
}

$pet = null;
$history = [];
$agenda = [];
$allTagsExp = [];
$coreClients = [];

try {
    $stPet = $pdo->prepare('SELECT p.*, c.name AS crm_client_name, c.phone AS crm_client_phone, c.address AS crm_client_address FROM mod_clientes_peludos_pets p LEFT JOIN clients c ON c.id = p.client_id WHERE p.id = :id LIMIT 1');
    $stPet->execute([':id' => $petId]);
    $pet = $stPet->fetch(PDO::FETCH_ASSOC) ?: null;

    try {
        $stClients = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 5000');
        $coreClients = $stClients ? ($stClients->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $_e) {
        $coreClients = [];
    }

    try {
        $stTags = $pdo->query('SELECT id, name, color FROM mod_clientes_peludos_tags ORDER BY name ASC');
        $allTagsExp = $stTags ? $stTags->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $_e) {
        $allTagsExp = [];
    }

    try {
        $stStates = $pdo->query('SELECT id, name, color, is_default FROM mod_clientes_peludos_states ORDER BY name ASC');
        $allStatesExp = $stStates ? $stStates->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $_e) {
        $allStatesExp = [];
    }
    if (empty($allStatesExp)) {
        $allStatesExp = [
            ['name' => 'Activo',         'color' => '#10B981', 'is_default' => 1],
            ['name' => 'Inactivo',       'color' => '#94A3B8', 'is_default' => 0],
            ['name' => 'En tratamiento', 'color' => '#F59E0B', 'is_default' => 0],
        ];
    }

    $stHist = $pdo->prepare('SELECT * FROM mod_clientes_peludos_historial WHERE pet_id = :id ORDER BY created_at DESC, id DESC LIMIT 200');
    $stHist->execute([':id' => $petId]);
    $history = $stHist->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $stAg = $pdo->prepare('SELECT * FROM mod_clientes_peludos_agenda WHERE pet_id = :id ORDER BY event_start DESC, id DESC LIMIT 50');
    $stAg->execute([':id' => $petId]);
    $agenda = $stAg->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    error_log('clientes_peludos expediente error: ' . $e->getMessage());
}

if (!$pet) {
    echo '<div class="p-4">Animal no encontrado.</div>';
    return;
}

$medicalAlertRaw = trim((string) ($pet['medical_alert'] ?? ''));
$medicalSeverity = '';
$medicalAlertText = $medicalAlertRaw;
if ($medicalAlertRaw !== '' && preg_match('/^\[(alta|media|baja)\]\s*(.*)$/ui', $medicalAlertRaw, $m)) {
    $medicalSeverity = strtolower((string) ($m[1] ?? ''));
    $medicalAlertText = trim((string) ($m[2] ?? ''));
}

$severityStyles = [
    'alta' => [
        'box' => 'border-red-500/30 bg-red-500/10',
        'title' => 'text-red-700',
        'text' => 'text-red-700',
        'label' => 'Severidad Alta (Rojo)',
    ],
    'media' => [
        'box' => 'border-orange-500/30 bg-orange-500/10',
        'title' => 'text-orange-700',
        'text' => 'text-orange-700',
        'label' => 'Severidad Media (Naranja)',
    ],
    'baja' => [
        'box' => 'border-yellow-500/30 bg-yellow-500/10',
        'title' => 'text-yellow-700',
        'text' => 'text-yellow-700',
        'label' => 'Severidad Baja (Amarillo)',
    ],
];
$currentSeverityStyle = $severityStyles[$medicalSeverity] ?? null;
?>
<?php $autoEdit = (bool) ($_GET['autoEdit'] ?? false); ?>
<div data-module-root="clientes_peludos" class="space-y-4" x-data="{
  showEdit: <?php echo $autoEdit ? 'true' : 'false'; ?>,
  showAddEntry: false,
  aiOpen: false, aiLoading: false, aiText: '', aiErr: '', aiSaving: false, aiSaved: false,
  async generateSummary() {
    this.aiOpen = true; this.aiLoading = true; this.aiText = ''; this.aiErr = ''; this.aiSaved = false;
    const fd = new FormData(); fd.append('pet_id', '<?php echo $petId; ?>');
    try {
      const r = await fetch('router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>&action=generate_ai_summary',
        {method:'POST', body:fd, headers:{Accept:'application/json'}});
      const d = await r.json();
      if (d.ok) { this.aiText = d.summary; }
      else { this.aiErr = d.error || 'Error desconocido al generar el resumen.'; }
    } catch(e) { this.aiErr = 'Error de red: ' + e.message; }
    this.aiLoading = false;
  },
  async saveSummary() {
    if (this.aiSaving || !this.aiText) return;
    this.aiSaving = true;
    const fd = new FormData();
    fd.append('pet_id', '<?php echo $petId; ?>');
    fd.append('save_note', '1');
    fd.append('summary', this.aiText);
    try {
      const r = await fetch('router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>&action=generate_ai_summary',
        {method:'POST', body:fd, headers:{Accept:'application/json'}});
      const d = await r.json();
      if (d.ok) {
        this.aiSaved = true;
        setTimeout(() => {
          this.aiOpen = false;
          htmx.ajax('GET', 'router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>', {target:'#main-content', swap:'innerHTML'});
        }, 900);
      } else {
        this.aiErr = d.error || 'No se pudo guardar la nota.';
      }
    } catch(e) { this.aiErr = 'Error de red: ' + e.message; }
    this.aiSaving = false;
  },
  async saveEntry() {
    const form = document.getElementById('formAddEntry');
    if (!form) return;
    const fd = new FormData(form);
    try {
      const r = await fetch('router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>&action=add_historial', {method:'POST', body:fd, headers:{Accept:'application/json'}});
      const d = await r.json();
      if (d.ok) {
        this.showAddEntry = false;
        window.dispatchEvent(new CustomEvent('cp-toast', {detail:{msg: d.message || 'Entrada guardada correctamente', type:'success'}}));
        htmx.ajax('GET', 'router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>', {target:'#main-content', swap:'innerHTML'});
      } else {
        window.dispatchEvent(new CustomEvent('cp-toast', {detail:{msg: d.error || 'Error al guardar', type:'error'}}));
      }
    } catch(e) {
      window.dispatchEvent(new CustomEvent('cp-toast', {detail:{msg: 'Error de red: ' + e.message, type:'error'}}));
    }
  },
  async saveEdit() {
    const form = document.getElementById('formEditPet');
    if (!form) return;
    const fd = new FormData(form);
    try {
      const r = await fetch('router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>&action=update_pet', {method:'POST', body:fd, headers:{Accept:'application/json'}});
      const d = await r.json();
      if (d.ok) {
        this.showEdit = false;
        window.dispatchEvent(new CustomEvent('cp-toast', {detail:{msg: d.message || 'Ficha actualizada correctamente', type:'success'}}));
        htmx.ajax('GET', 'router.php?view=clientes_peludos_expediente&id=<?php echo $petId; ?>', {target:'#main-content', swap:'innerHTML'});
      } else {
        window.dispatchEvent(new CustomEvent('cp-toast', {detail:{msg: d.error || 'Error al guardar', type:'error'}}));
      }
    } catch(e) {
      window.dispatchEvent(new CustomEvent('cp-toast', {detail:{msg: 'Error de red: ' + e.message, type:'error'}}));
    }
  }
}">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <h2 class="text-[22px] font-bold text-primary">Ficha Técnica Pro · <?php echo s((string) ($pet['pet_name'] ?? '')); ?></h2>
      <p class="text-[14px] font-normal text-secondary"><?php echo s((string) ($pet['breed'] ?? '')); ?> · <?php echo (int) ($pet['age_years'] ?? 0); ?> años</p>
      <div class="flex flex-wrap gap-2 mt-2">
        <?php if (trim((string) ($pet['coat_type'] ?? '')) !== ''): ?><span class="text-[12px] font-normal px-2 py-0.5 rounded bg-neutral/20 border border-secondary/15 text-primary"><?php echo s((string) $pet['coat_type']); ?></span><?php endif; ?>
        <?php
        $expTagColorMap = [];
        foreach ($allTagsExp as $_etc) { $expTagColorMap[strtolower(trim($_etc['name']))] = $_etc['color']; }
        foreach (array_filter(array_map('trim', explode(',', (string)($pet['temperament_tag'] ?? '')))) as $_expTag):
          $_expColor = $expTagColorMap[strtolower($_expTag)] ?? '';
        ?>
        <span class="inline-flex items-center gap-1 text-[12px] font-normal px-2 py-0.5 rounded border"
              style="<?php echo $_expColor !== '' ? 'background-color:' . s($_expColor) . '22;border-color:' . s($_expColor) . '55;color:' . s($_expColor) : 'background:rgba(0,0,0,.06);border-color:rgba(0,0,0,.1);color:var(--color-secondary)'; ?>">
          <?php if ($_expColor !== ''): ?><span class="w-1.5 h-1.5 rounded-full" style="background-color:<?php echo s($_expColor); ?>"></span><?php endif; ?>
          <?php echo s($_expTag); ?>
        </span>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <button type="button" @click="generateSummary()" data-motion-pop="1"
              class="px-4 py-2 rounded-xl border border-purple-300 bg-purple-50 text-purple-700 font-bold hover:bg-purple-100 transition-colors flex items-center gap-2">
        <i data-core-icon="sparkles" class="w-4 h-4"></i>
        Resumen IA
      </button>
      <button type="button" @click="showAddEntry = true" data-motion-pop="1" class="px-4 py-2 rounded-xl bg-tertiary text-white font-bold hover:opacity-90 transition-opacity flex items-center gap-2">
        <i data-core-icon="plus" class="w-4 h-4"></i>
        Nueva Entrada
      </button>
      <button type="button" @click="showEdit = true" data-motion-pop="1" class="px-4 py-2 rounded-xl bg-primary text-white font-bold hover:opacity-90 transition-opacity flex items-center gap-2">
        <i data-core-icon="pencil" class="w-4 h-4"></i>
        Editar Ficha
      </button>
      <button type="button" class="cp-open-media px-4 py-2 rounded-xl border border-secondary/20 text-primary font-bold hover:bg-neutral/5 transition-colors flex items-center gap-2" data-pet-id="<?php echo $petId; ?>">
        <i data-core-icon="image" class="w-4 h-4"></i>
        Fotos
      </button>
      <a href="router.php?view=clientes_peludos_panel" hx-get="router.php?view=clientes_peludos_panel" hx-target="#main-content" hx-swap="innerHTML" class="px-4 py-2 rounded-xl border border-secondary/20 text-secondary font-bold hover:bg-neutral/5 transition-colors">Volver</a>
    </div>
  </div>

  <!-- Modal de Nueva Entrada -->
  <template x-if="showAddEntry">
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-primary/40 backdrop-blur-xs p-4" @click.self="showAddEntry = false">
      <div class="bg-surface w-full max-w-lg rounded-3xl shadow-2xl border border-secondary/20 overflow-hidden">
        <div class="p-6 border-b border-secondary/10 flex items-center justify-between bg-neutral/5">
          <h3 class="text-2xl font-display font-bold text-primary">Añadir Entrada al Historial</h3>
          <button @click="showAddEntry = false" class="p-2 hover:bg-neutral/10 rounded-full transition-colors">
            <i data-core-icon="x" class="w-6 h-6"></i>
          </button>
        </div>
        <form id="formAddEntry" class="p-6 space-y-4">
          <input type="hidden" name="pet_id" value="<?php echo $petId; ?>">
          <div class="space-y-1">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Tipo de Entrada</label>
            <select name="entry_type" class="w-full px-4 py-2 rounded-xl border border-secondary/20 bg-neutral/5 focus:border-primary focus:ring-0 transition-colors">
              <option value="tecnico">Técnico / Sesión</option>
              <option value="medico">Médico / Salud</option>
              <option value="comportamiento">Comportamiento</option>
            </select>
          </div>
          <div class="space-y-1">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Título de la Entrada</label>
            <input type="text" name="entry_title" required placeholder="Ej: Baño y corte, Vacunación..." class="w-full px-4 py-2 rounded-xl border border-secondary/20 bg-neutral/5 focus:border-primary focus:ring-0 transition-colors">
          </div>
          <div class="space-y-1">
            <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Notas y Detalles</label>
            <textarea name="entry_notes" rows="4" placeholder="Detalles relevantes de la sesión o consulta..." class="w-full px-4 py-2 rounded-xl border border-secondary/20 bg-neutral/5 focus:border-primary focus:ring-0 transition-colors"></textarea>
          </div>
          <div class="pt-2">
            <button type="button" @click="saveEntry()" data-motion-pop="1" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> w-full text-xl">
              Guardar Entrada
            </button>
          </div>
        </form>
      </div>
    </div>
  </template>

  <!-- Modal de Edición -->
  <div x-show="showEdit" x-cloak class="bg-surface w-full rounded-3xl shadow-2xl border border-secondary/20 overflow-hidden flex flex-col">
        <div class="p-6 border-b border-secondary/10 flex items-center justify-between bg-neutral/5">
          <h3 class="text-2xl font-display font-bold text-primary">Editar Ficha: <?php echo s($pet['pet_name']); ?></h3>
          <button @click="showEdit = false" class="p-2 hover:bg-neutral/10 rounded-full transition-colors">
            <i data-core-icon="x" class="w-6 h-6"></i>
          </button>
        </div>
        
        <form id="formEditPet" class="p-6 overflow-y-auto space-y-6">
          <input type="hidden" name="pet_id" value="<?php echo $petId; ?>">
          
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="space-y-1">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Nombre del Peludo</label>
              <input type="text" name="pet_name" value="<?php echo s($pet['pet_name']); ?>" required class="w-full px-4 py-2 rounded-xl border border-secondary/20 bg-neutral/5 focus:border-primary focus:ring-0 transition-colors">
            </div>
            <div class="space-y-1">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Raza</label>
              <input type="text" name="breed" value="<?php echo s($pet['breed']); ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
            </div>
            <div class="space-y-1">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Edad (años)</label>
              <input type="number" name="age_years" value="<?php echo (int)$pet['age_years']; ?>" class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
            </div>
            <div class="space-y-1">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Estado</label>
              <select name="status" class="w-full px-4 py-2 rounded-xl border border-secondary/20 bg-neutral/5 focus:border-primary focus:ring-0 transition-colors">
                <?php foreach ($allStatesExp as $_expSt):
                  $_expStSlug = strtolower(str_replace(' ', '_', (string) $_expSt['name']));
                  $_expStSelected = (strtolower(trim((string) ($pet['status'] ?? ''))) === $_expStSlug || $pet['status'] === $_expSt['name']);
                ?>
                <option value="<?php echo s($_expStSlug); ?>" <?php echo $_expStSelected ? 'selected' : ''; ?>><?php echo s((string) $_expSt['name']); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="space-y-1">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Tipo de Pelo</label>
              <input type="text" name="coat_type" value="<?php echo s($pet['coat_type']); ?>" placeholder="Largo, Corto, Duro..." class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
            </div>
            <div class="space-y-1 md:col-span-2">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Etiquetas</label>
              <?php
              $currentPetTags = array_filter(array_map('trim', explode(',', (string)($pet['temperament_tag'] ?? ''))));
              $tagifyWhitelistExp = array_map(function($_t) {
                  return ['value' => $_t['name'], 'color' => $_t['color']];
              }, $allTagsExp);
              ?>
              <input type="text" id="cp-exp-edit-tags"
                     name="temperament_tag"
                     value="<?php echo s(implode(', ', $currentPetTags)); ?>"
                     placeholder="Añadir etiquetas..."
                     class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
              <script data-fragment-script="cp-exp-edit-tagify">
              (function () {
                const init = () => {
                  const inp = document.getElementById('cp-exp-edit-tags');
                  if (!inp || inp.dataset.tagifyInit === '1') return;
                  if (typeof window.CoreTagify !== 'function') return;
                  inp.dataset.tagifyInit = '1';
                  const whitelist = <?php echo json_encode(array_column($allTagsExp, 'name'), JSON_UNESCAPED_UNICODE); ?>;
                  const tagify = new window.CoreTagify(inp, {
                    whitelist,
                    enforceWhitelist: false,
                    dropdown: { enabled: 0, maxItems: 20 },
                    originalInputValueFormat: vals => vals.map(v => v.value).join(', '),
                  });
                };
                if (document.readyState !== 'loading') { init(); }
                else { document.addEventListener('DOMContentLoaded', init); }
                document.addEventListener('htmx:afterSwap', init);
              })();
              </script>
            </div>
          </div>

          <div class="space-y-4 pt-4 border-t border-secondary/10">
            <h4 class="font-bold text-primary">Propietario (Cliente CRM)</h4>
            <div class="space-y-1">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Cliente vinculado</label>
              <select name="client_id" required class="w-full px-4 py-2 rounded-xl border border-secondary/20 bg-neutral/5 focus:border-primary focus:ring-0 transition-colors">
                <option value="">Selecciona cliente...</option>
                <?php foreach ($coreClients as $_cc): ?>
                  <option value="<?php echo (int) ($_cc['id'] ?? 0); ?>" <?php echo (int) ($pet['client_id'] ?? 0) === (int) ($_cc['id'] ?? 0) ? 'selected' : ''; ?>>
                    <?php echo s((string) ($_cc['name'] ?? 'Cliente sin nombre')); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div class="space-y-1">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Nombre</label>
                <input type="text" value="<?php echo s((string) (($pet['crm_client_name'] ?? '') !== '' ? $pet['crm_client_name'] : ($pet['owner_name'] ?? ''))); ?>" readonly class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
              </div>
              <div class="space-y-1">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Teléfono</label>
                <input type="text" value="<?php echo s((string) (($pet['crm_client_phone'] ?? '') !== '' ? $pet['crm_client_phone'] : ($pet['owner_phone'] ?? ''))); ?>" readonly class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
              </div>
            </div>
            <div class="space-y-1">
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Dirección</label>
              <input type="text" value="<?php echo s((string) (($pet['crm_client_address'] ?? '') !== '' ? $pet['crm_client_address'] : ($pet['owner_address'] ?? ''))); ?>" readonly class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
            </div>
          </div>

          <div class="space-y-4 pt-4 border-t border-secondary/10">
            <h4 class="font-bold text-red-600">Alerta Médica / Cuidados Especiales</h4>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div class="md:col-span-1 space-y-1">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Severidad</label>
                <select name="medical_severity" class="w-full px-4 py-2 rounded-xl border border-secondary/20 bg-neutral/5 focus:border-primary focus:ring-0 transition-colors">
                  <option value="">Ninguna</option>
                  <option value="baja" <?php echo ($medicalSeverity === 'baja' ? 'selected' : ''); ?>>Baja (Amarillo)</option>
                  <option value="media" <?php echo ($medicalSeverity === 'media' ? 'selected' : ''); ?>>Media (Naranja)</option>
                  <option value="alta" <?php echo ($medicalSeverity === 'alta' ? 'selected' : ''); ?>>Alta (Rojo)</option>
                </select>
              </div>
              <div class="md:col-span-2 space-y-1">
                <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?>">Detalle de la Alerta</label>
                <input type="text" name="medical_alert" value="<?php echo s($medicalAlertText); ?>" placeholder="Alergias, problemas cardíacos..." class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
              </div>
            </div>
          </div>

          <div class="pt-4">
            <button type="button" @click="saveEdit()" data-motion-pop="1" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> w-full text-xl">
              Guardar Cambios
            </button>
          </div>
        </form>
  </div>

  <?php if ($medicalAlertRaw !== '' && $currentSeverityStyle !== null): ?>
    <div class="rounded-md border px-4 py-3 <?php echo s($currentSeverityStyle['box']); ?>">
      <p class="text-[12px] font-semibold uppercase tracking-[0.08em] <?php echo s($currentSeverityStyle['title']); ?>">ALERTA MÉDICA</p>
      <p class="text-[13px] font-normal mt-1 <?php echo s($currentSeverityStyle['text']); ?>"><?php echo s($currentSeverityStyle['label']); ?></p>
      <?php if ($medicalAlertText !== ''): ?>
        <p class="text-[14px] font-normal mt-1 <?php echo s($currentSeverityStyle['text']); ?>"><?php echo s($medicalAlertText); ?></p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="bg-surface rounded-md border border-secondary/20 p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
    <div><p class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">Propietario</p><p class="text-[14px] font-normal text-primary"><?php echo s((string) (($pet['crm_client_name'] ?? '') !== '' ? $pet['crm_client_name'] : ($pet['owner_name'] ?? ''))); ?> · <?php echo s((string) (($pet['crm_client_phone'] ?? '') !== '' ? $pet['crm_client_phone'] : ($pet['owner_phone'] ?? ''))); ?></p></div>
    <div><p class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">Ubicación</p><p class="text-[14px] font-normal text-primary"><?php echo s((string) (($pet['crm_client_address'] ?? '') !== '' ? $pet['crm_client_address'] : ($pet['owner_address'] ?? ''))); ?></p></div>
    <div><p class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">Estado</p><p class="text-[14px] font-normal text-primary"><?php echo s((string) ($pet['status'] ?? '')); ?></p></div>
    <div><p class="text-[11px] font-medium uppercase tracking-[0.06em] text-secondary">Último servicio</p><p class="text-[14px] font-normal text-primary"><?php echo s((string) (($pet['last_service'] ?? '') !== '' ? $pet['last_service'] : 'Sin registro')); ?></p></div>
  </div>

  <div class="bg-surface rounded-2xl border border-secondary/20 p-5 space-y-3">
    <h3 class="text-[12px] font-semibold uppercase tracking-[0.08em] text-primary flex items-center gap-2">
      <i data-core-icon="calendar" class="w-5 h-5 text-secondary"></i>
      Próximas Citas y Agenda
    </h3>
    <div class="space-y-3" data-auto-animate="1">
      <?php if (empty($agenda)): ?><p class="text-secondary text-base italic">Sin eventos en agenda.</p><?php endif; ?>
      <?php foreach ($agenda as $a): ?>
        <article class="border border-secondary/15 rounded-2xl p-4 flex gap-4 bg-neutral/5">
          <div class="shrink-0 w-10 h-10 rounded-xl flex flex-col items-center justify-center bg-white border border-secondary/10 shadow-xs overflow-hidden">
            <span class="text-[8px] font-bold text-white bg-primary w-full text-center py-0.5 uppercase"><?php echo date('M', strtotime($a['event_start'])); ?></span>
            <span class="text-lg font-bold text-primary leading-none py-1"><?php echo date('d', strtotime($a['event_start'])); ?></span>
          </div>
          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between gap-2 mb-1">
              <p class="font-bold text-primary truncate"><?php echo s((string) ($a['event_title'] ?? '')); ?></p>
              <span class="px-2 py-0.5 rounded-full bg-secondary/10 text-secondary text-[10px] font-bold uppercase tracking-wider">
                <?php echo s((string) ($a['event_status'] ?? 'pendiente')); ?>
              </span>
            </div>
            <p class="text-xs text-secondary font-medium"><?php echo date('H:i', strtotime($a['event_start'])); ?> · <?php echo s((string) ($a['event_status'] ?? '')); ?></p>
            <?php if (trim((string) ($a['notes'] ?? '')) !== ''): ?>
              <p class="text-sm text-primary/70 mt-2 italic"><?php echo s((string) $a['notes']); ?></p>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="bg-surface rounded-2xl border border-secondary/20 p-5 space-y-3">
    <h3 class="text-[12px] font-semibold uppercase tracking-[0.08em] text-primary flex items-center gap-2">
      <i data-core-icon="clock" class="w-5 h-5 text-secondary"></i>
      Historial de Servicios y Notas
    </h3>
    <div id="cp-historial-tab"></div>
    <script data-fragment-script="cp-historial-tabulator">
    (function () {
      var data = <?php echo json_encode(array_map(function($h) {
        return [
          'fecha'  => date('d/m/Y H:i', strtotime($h['created_at'])),
          'tipo'   => ucfirst($h['entry_type'] ?? 'tecnico'),
          'titulo' => $h['entry_title'] ?? '',
          'notas'  => $h['entry_notes'] ?? '',
        ];
      }, $history), JSON_UNESCAPED_UNICODE); ?>;
      if (window.Tabulator) {
        new Tabulator('#cp-historial-tab', {
          data: data,
          layout: 'fitColumns',
          locale: true,
          langs: { 'es': { pagination: { first:'Primero', prev:'Ant.', next:'Sig.', last:'Último' } } },
          pagination: 'local',
          paginationSize: 10,
          columns: [
            { title: 'Fecha',  field: 'fecha',  width: 140, hozAlign: 'center' },
            { title: 'Tipo',   field: 'tipo',   width: 130 },
            { title: 'Título', field: 'titulo', widthGrow: 1 },
            { title: 'Notas',  field: 'notas',  widthGrow: 2, formatter: 'textarea' },
          ],
        });
      }
    })();
    </script>
  </div>

  <!-- MODAL RESUMEN IA -->
  <template x-teleport="body">
    <div x-show="aiOpen" x-cloak
         class="fixed inset-0 z-[130] flex items-center justify-center px-4"
         @keydown.escape.window="if(aiOpen && !aiSaving) aiOpen = false">
      <div class="absolute inset-0 bg-black/55 backdrop-blur-xs" @click="if(!aiSaving) aiOpen = false"></div>
      <div class="relative bg-surface rounded-2xl border border-secondary/20 w-full max-w-2xl shadow-2xl flex flex-col" style="max-height:85vh">

        <!-- Cabecera -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/20 shrink-0 bg-purple-50/60">
          <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-purple-100 border border-purple-200 flex items-center justify-center">
              <i data-core-icon="sparkles" class="w-4 h-4 text-purple-600"></i>
            </div>
            <div>
              <h2 class="text-base font-display font-bold text-primary">Resumen de comportamiento · IA</h2>
              <p class="text-[11px] text-secondary mt-0.5">Análisis generado a partir del historial de <?php echo s($pet['pet_name']); ?></p>
            </div>
          </div>
          <button @click="if(!aiSaving) aiOpen = false"
                  class="h-8 w-8 rounded-md border border-secondary/20 text-secondary hover:text-primary text-xl leading-none flex items-center justify-center transition-colors">&times;</button>
        </div>

        <!-- Cuerpo -->
        <div class="overflow-y-auto flex-1 px-6 py-5 min-h-0">

          <!-- Cargando -->
          <div x-show="aiLoading" class="flex flex-col items-center justify-center py-12 gap-4">
            <svg class="w-8 h-8 animate-spin text-purple-400" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"/>
            </svg>
            <p class="text-[13px] text-secondary">Analizando historial y generando resumen…</p>
          </div>

          <!-- Error -->
          <div x-show="!aiLoading && aiErr !== ''" class="rounded-md border border-red-300 bg-red-50 px-4 py-3">
            <p class="text-[13px] text-red-700 font-semibold">No se pudo generar el resumen</p>
            <p class="text-[12px] text-red-600 mt-1" x-text="aiErr"></p>
          </div>

          <!-- Resumen generado -->
          <div x-show="!aiLoading && aiText !== ''" class="space-y-3">
            <div class="rounded-md border border-purple-200 bg-purple-50/40 px-5 py-4 text-[13px] text-primary leading-relaxed whitespace-pre-wrap" x-text="aiText"></div>
            <p x-show="aiSaved" class="text-[12px] text-emerald-600 font-semibold flex items-center gap-1.5">
              <i data-core-icon="check-circle" class="w-3.5 h-3.5"></i>
              Guardado en el historial correctamente.
            </p>
          </div>

        </div>

        <!-- Footer -->
        <div x-show="!aiLoading" class="px-6 py-4 border-t border-secondary/20 shrink-0 flex items-center justify-between gap-3">
          <button @click="generateSummary()"
                  :disabled="aiLoading"
                  class="px-4 py-2 rounded-md border border-secondary/20 text-[12px] text-secondary hover:text-primary disabled:opacity-40 transition-colors flex items-center gap-1.5">
            <i data-core-icon="refresh-cw" class="w-3.5 h-3.5"></i>
            Regenerar
          </button>
          <div class="flex items-center gap-2">
            <button @click="if(!aiSaving) aiOpen = false"
                    class="px-4 py-2 rounded-md border border-secondary/20 text-[13px] text-secondary hover:text-primary transition-colors">
              Cerrar
            </button>
            <button @click="saveSummary()"
                    :disabled="aiSaving || aiSaved || aiText === '' || aiErr !== ''"
                    class="px-4 py-2 rounded-md bg-purple-600 text-white text-[13px] font-semibold hover:bg-purple-700 disabled:opacity-40 transition-colors flex items-center gap-1.5">
              <i data-core-icon="save" class="w-3.5 h-3.5"></i>
              <span x-text="aiSaving ? 'Guardando…' : (aiSaved ? 'Guardado' : 'Guardar como nota')"></span>
            </button>
          </div>
        </div>

      </div>
    </div>
  </template>

</div>

<script data-fragment-script="cp-form-enter-tab">
(function () {
  const bind = () => {
    ['formEditPet', 'formAddEntry'].forEach(function (id) {
      const form = document.getElementById(id);
      if (!form || form.dataset.enterTab === '1') return;
      form.dataset.enterTab = '1';
      form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'BUTTON') return;
        e.preventDefault();
        const fields = Array.from(form.querySelectorAll('input:not([type=hidden]):not([readonly]), select, textarea')).filter(el => !el.disabled);
        const idx = fields.indexOf(e.target);
        if (idx !== -1 && idx + 1 < fields.length) fields[idx + 1].focus();
      });
    });
  };
  bind();
  document.addEventListener('htmx:afterSwap', bind);
  document.addEventListener('alpine:initialized', bind);
  document.addEventListener('alpine:mutated', bind);
})();
</script>

<script data-fragment-script="clientes-peludos-expediente-media">
(() => {
  const bind = () => {
    document.querySelectorAll('.cp-open-media[data-pet-id]').forEach((btn) => {
      btn.onclick = () => {
        const id = parseInt(btn.getAttribute('data-pet-id') || '0', 10);
        if (id <= 0 || typeof window.coreOpenMediaPicker !== 'function') {
          alert('No se pudo abrir Medios en este momento.');
          return;
        }
        window.coreOpenMediaPicker({ entityType: 'clientes_peludos_pet', entityId: id, targetLabel: 'Cliente peludo #' + id });
      };
    });
  };
  bind();
  document.addEventListener('htmx:afterSwap', bind);
})();
</script>
<?php include dirname(__DIR__, 3) . '/views/partials/media_picker_modal.php'; ?>
