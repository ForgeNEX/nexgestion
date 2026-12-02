<?php
/**
 * MOD-18 · CAMPAÑAS — editor crear/editar en 3 bloques.
 * 1) Datos (nombre + tipo + asunto) · 2) Segmento (constructor con campos
 * condicionales + contador EN VIVO vía cam_segment_count) · 3) Contenido
 * (body con variables + vista previa + programación borrador/programar/ahora).
 * Validación server-side con errores inline + repoblado con old (cam_save).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_campanas.php';

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) ? $flash['old'] : null;

$id  = (int)($_GET['id'] ?? ($old['id'] ?? 0));
$cam = $id > 0 ? cs_fetch('cs_campaigns', $id) : null;
if ($id > 0 && !$cam) { echo '<div data-ds-accent="danger" data-ds-accent-role="text" class="p-4 text-sm">Campaña no encontrada.</div>'; return; }
cs_require($id > 0 ? 'editar' : 'crear');

// Las campañas enviadas / en envío no se editan: se consultan en resultados
if ($cam && in_array($cam['status'], ['enviada', 'enviando'], true)) {
    $dUrl = cs_url('campana_detalle', ['id' => $id]);
    echo '<div class="p-4"><div data-ds-tone="warning" class="rounded-xl p-4 text-[13px]">
            Esta campaña ya está ' . s(cs_campaign_statuses()[$cam['status']]['label']) . ' y no se puede editar.
            <a href="' . s($dUrl) . '" hx-get="' . s($dUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               data-ds-accent="warning" data-ds-accent-role="link" class="font-semibold underline">Ver resultados →</a></div></div>';
    return;
}

// valor del campo: old (tras error) > registro > default
$v = function (string $k, $def = '') use ($old, $cam) {
    if ($old !== null) return (string)($old[$k] ?? $def);
    if ($cam !== null) return (string)($cam[$k] ?? $def);
    return (string)$def;
};
$filters = $cam ? (json_decode((string)$cam['segment_filters'], true) ?: []) : [];
$selArr  = function (string $postKey, string $filterKey) use ($old, $filters): array {
    if ($old !== null) return array_map('strval', (array)($old[$postKey] ?? []));
    return array_map('strval', (array)($filters[$filterKey] ?? []));
};
$selTypes    = $selArr('types', 'types');
$selCias     = $selArr('companies', 'companies');
$selAgents   = $selArr('agents', 'agents');
$selStatuses = $selArr('statuses', 'statuses');
$selClients  = $selArr('client_ids', 'client_ids');
$segFrom = $old !== null ? (string)($old['from'] ?? '') : (string)($filters['from'] ?? '');
$segTo   = $old !== null ? (string)($old['to'] ?? '')   : (string)($filters['to'] ?? '');
if ($segFrom === '') $segFrom = date('Y-m-d');
if ($segTo === '')   $segTo   = date('Y-m-d', strtotime('+60 days'));

$type = $v('type', 'email') ?: 'email';
$seg  = $v('segment_type', 'todos') ?: 'todos';
if (!isset(cs_segment_types()[$seg])) $seg = 'todos';

// modo de envío por defecto: old > estado del registro > borrador
if ($old !== null)                                  $mode = (string)($old['send_mode'] ?? 'borrador');
elseif ($cam && $cam['status'] === 'programada')    $mode = 'programar';
else                                                $mode = 'borrador';
if (!in_array($mode, ['borrador', 'programar', 'ahora'], true)) $mode = 'borrador';

$schedVal = '';
$schedRaw = $old !== null ? (string)($old['scheduled_at'] ?? '') : (string)($cam['scheduled_at'] ?? '');
if ($schedRaw !== '' && strtotime($schedRaw)) $schedVal = date('Y-m-d\TH:i', strtotime($schedRaw));

$agentes   = cs_agents_list();
$companias = cs_companies_list();
$clientes  = cs_clients_list();
$backUrl   = $id > 0 ? cs_url('campana_detalle', ['id' => $id]) : cs_url('campanas');
$brand     = (string)cs_setting_get('brand_name', 'Correduría');
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros" class="max-w-5xl">
  <?php echo cs_page_header('megaphone', $id > 0 ? 'Editar campaña' : 'Nueva campaña',
      $id > 0 ? s($cam['name']) . ' · #' . $id : 'Editor de campañas de marketing · MOD-18', '', $backUrl); ?>

  <form id="cs-cam-form" class="space-y-4"
        x-data="{ tipo: '<?php echo s($type); ?>', seg: '<?php echo s($seg); ?>', mode: '<?php echo s($mode); ?>' }"
        hx-post="<?php echo s('router.php?view=correduria_campana_form&action=cam_save' . ($id ? '&id=' . $id : '')); ?>"
        hx-target="#main-content" hx-swap="innerHTML">
    <input type="hidden" name="id" value="<?php echo $id; ?>">

    <!-- 1 · Datos de la campaña -->
    <div class="bg-surface rounded-xl border border-secondary/15 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="megaphone" class="w-4 h-4 text-tertiary"></i>1 · Datos de la campaña</p>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div class="md:col-span-2"><?php echo cs_label('Nombre de la campaña', true); ?>
          <input type="text" name="name" value="<?php echo s($v('name')); ?>" placeholder="Ej.: Renovación autos otoño"
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['name']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'name'); ?>
        </div>
        <div><?php echo cs_label('Canal', true); ?>
          <div class="flex gap-2">
            <?php foreach (cs_campaign_types() as $k => $m): ?>
            <label class="flex-1 cursor-pointer">
              <!-- No migrar: radio sr-only; su hermano span es la superficie peer-checked visible. -->
              <input type="radio" name="type" value="<?php echo s($k); ?>" x-model="tipo" class="peer sr-only" <?php echo $type === $k ? 'checked' : ''; ?>>
              <span class="flex items-center justify-center gap-1.5 px-2 py-2 rounded-lg border text-[12.5px] font-semibold transition-colors
                           peer-checked:border-tertiary border-secondary/15 text-secondary hover:bg-neutral">
                <i data-lucide="<?php echo s($m['icon']); ?>" class="w-4 h-4"></i><?php echo s($m['label']); ?>
              </span>
            </label>
            <?php endforeach; ?>
          </div>
        </div>
        <div><?php echo cs_label('Asunto'); ?>
          <input type="text" name="subject" value="<?php echo s($v('subject')); ?>" placeholder="Asunto del mensaje"
                 class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['subject']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'subject'); ?>
          <p class="text-[10.5px] text-secondary mt-1" x-show="tipo === 'email'">Obligatorio para campañas de email.</p>
        </div>
      </div>
    </div>

    <!-- 2 · Segmento de destinatarios -->
    <div class="bg-surface rounded-xl border border-secondary/15 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="users" class="w-4 h-4 text-tertiary"></i>2 · Segmento de destinatarios</p>
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div id="cs-cam-seg" class="lg:col-span-2 space-y-3">
          <div><?php echo cs_label('Tipo de segmento', true); ?>
            <select name="segment_type" x-model="seg" class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?><?= isset($errors['segment_type']) ? ' cs-invalid' : '' ?>">
              <?php foreach (cs_segment_types() as $k => $label): ?>
              <option value="<?php echo s($k); ?>" <?php echo $seg === $k ? 'selected' : ''; ?>><?php echo s($label); ?></option>
              <?php endforeach; ?>
            </select><?php echo cs_field_error($errors, 'segment_type'); ?>
          </div>

          <div x-show="seg === 'por_tipo_poliza'" x-cloak>
            <?php echo cs_label('Con póliza activa de tipo…'); ?>
            <div class="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto p-2 rounded-lg border border-secondary/15 bg-neutral/40">
              <?php foreach (cs_insurance_types() as $k => $m): ?>
              <label class="cursor-pointer">
                <!-- No migrar: checkbox sr-only; el chip span recibe el estado peer-checked. -->
                <input type="checkbox" name="types[]" value="<?php echo s($k); ?>" class="peer sr-only" <?php echo in_array($k, $selTypes, true) ? 'checked' : ''; ?>>
                <span class="inline-flex items-center gap-1 px-2 py-1 rounded-md border text-[11.5px] font-medium transition-colors
                             peer-checked:border-tertiary border-secondary/15 bg-surface text-secondary hover:bg-neutral">
                  <i data-lucide="<?php echo s($m['icon']); ?>" class="w-3 h-3"></i><?php echo s($m['label']); ?>
                </span>
              </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div x-show="seg === 'por_vencimiento'" x-cloak class="grid grid-cols-2 gap-3">
            <div><?php echo cs_label('Pólizas que vencen desde'); ?>
              <input type="date" name="from" value="<?php echo s($segFrom); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['from']) ? ' cs-invalid' : '' ?>"></div>
            <div><?php echo cs_label('Hasta'); ?>
              <input type="date" name="to" value="<?php echo s($segTo); ?>" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['to']) ? ' cs-invalid' : '' ?>"></div>
          </div>

          <div x-show="seg === 'por_compania'" x-cloak>
            <?php echo cs_label('Con póliza activa en…'); ?>
            <div class="grid grid-cols-2 gap-1 max-h-40 overflow-y-auto p-2 rounded-lg border border-secondary/15 bg-neutral/40">
              <?php foreach ($companias as $cia): ?>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2">
                <input type="checkbox" name="companies[]" value="<?php echo (int)$cia['id']; ?>" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" <?php echo in_array((string)$cia['id'], $selCias, true) ? 'checked' : ''; ?>>
                <?php echo s($cia['name']); ?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div x-show="seg === 'por_agente'" x-cloak>
            <?php echo cs_label('Asegurados del agente…'); ?>
            <div class="grid grid-cols-2 gap-1 max-h-40 overflow-y-auto p-2 rounded-lg border border-secondary/15 bg-neutral/40">
              <?php foreach ($agentes as $a): ?>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2">
                <input type="checkbox" name="agents[]" value="<?php echo (int)$a['id']; ?>" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" <?php echo in_array((string)$a['id'], $selAgents, true) ? 'checked' : ''; ?>>
                <?php echo s(cs_agent_name($a)); ?>
              </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div x-show="seg === 'por_estado_cliente'" x-cloak>
            <?php echo cs_label('Asegurados en estado…'); ?>
            <div class="flex flex-wrap gap-1.5">
              <?php foreach (cs_client_statuses() as $k => $m): ?>
              <label class="cursor-pointer">
                <!-- No migrar: checkbox sr-only; el chip span recibe el estado peer-checked. -->
                <input type="checkbox" name="statuses[]" value="<?php echo s($k); ?>" class="peer sr-only" <?php echo in_array($k, $selStatuses, true) ? 'checked' : ''; ?>>
                <span class="inline-flex items-center px-2.5 py-1 rounded-md border text-[11.5px] font-medium transition-colors
                             peer-checked:border-tertiary border-secondary/15 bg-surface text-secondary hover:bg-neutral">
                  <?php echo s($m['label']); ?>
                </span>
              </label>
              <?php endforeach; ?>
            </div>
          </div>

          <div x-show="seg === 'manual'" x-cloak>
            <?php echo cs_label('Selecciona los asegurados'); ?>
            <div class="grid grid-cols-2 gap-1 max-h-48 overflow-y-auto p-2 rounded-lg border border-secondary/15 bg-neutral/40">
              <?php foreach ($clientes as $cli): ?>
              <label class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> flex items-center gap-2">
                <input type="checkbox" name="client_ids[]" value="<?php echo (int)$cli['id']; ?>" class="<?= htmlspecialchars(ui_field_classes('choice'), ENT_QUOTES) ?>" <?php echo in_array((string)$cli['id'], $selClients, true) ? 'checked' : ''; ?>>
                <span class="truncate"><?php echo s(cs_client_name($cli)); ?></span>
              </label>
              <?php endforeach; ?>
            </div>
          </div>

          <p x-show="seg === 'todos'" x-cloak class="text-[11.5px] text-secondary flex items-center gap-1.5">
            <i data-lucide="info" class="w-3.5 h-3.5 text-secondary"></i>Se incluirán todos los asegurados con estado «Activo».
          </p>
          <p class="text-[10.5px] text-secondary">En campañas de email solo se incluyen asegurados con dirección de email.</p>
        </div>

        <!-- Contador en vivo -->
        <div data-ds-tone="info" class="rounded-xl p-4 flex flex-col items-center justify-center text-center" id="cs-cam-counter">
          <i data-ds-accent="info" data-ds-accent-role="icon" data-lucide="users" class="w-5 h-5 mb-1"></i>
          <p data-ds-accent="info" data-ds-accent-role="value" class="text-3xl font-bold" id="cs-cam-count-num">…</p>
          <p data-ds-accent="info" data-ds-accent-role="text" class="text-[11.5px] font-medium">destinatarios estimados</p>
          <p class="text-[11px] text-secondary mt-2 leading-snug" id="cs-cam-count-sample"></p>
          <p class="text-[10.5px] text-secondary mt-1" id="cs-cam-count-desc"></p>
        </div>
      </div>
    </div>

    <!-- 3 · Contenido y programación -->
    <div class="bg-surface rounded-xl border border-secondary/15 p-4">
      <p class="text-[12px] font-bold text-primary mb-2.5 flex items-center gap-1.5"><i data-lucide="file-text" class="w-4 h-4 text-tertiary"></i>3 · Contenido y programación</p>
      <div class="space-y-3">
        <div>
          <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
            <?php echo cs_label('Cuerpo del mensaje', true); ?>
            <div class="flex items-center gap-1">
              <span class="text-[10.5px] text-secondary mr-1">Insertar variable:</span>
              <?php foreach (['client_name' => 'Asegurado', 'agent_name' => 'Agente', 'brand_name' => 'Correduría'] as $vk => $vl): ?>
              <button type="button" onclick="csCamInsertVar('<?php echo s($vk); ?>')"
                      class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex font-mono"
                      title="{{<?php echo s($vk); ?>}}"><?php echo s($vl); ?></button>
              <?php endforeach; ?>
            </div>
          </div>
          <textarea name="body" rows="8" placeholder="Hola {{client_name}},&#10;&#10;Escribe aquí el contenido de la campaña…"
                    class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm', 'block', 'mono'), ENT_QUOTES) ?><?= isset($errors['body']) ? ' cs-invalid' : '' ?>"><?php echo s($v('body')); ?></textarea>
          <?php echo cs_field_error($errors, 'body'); ?>
          <div class="flex items-center justify-end mt-1.5">
            <button type="button" onclick="csCamPreview()"
                    class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> inline-flex">
              <i data-lucide="eye" class="w-3.5 h-3.5"></i>Vista previa
            </button>
          </div>
          <div id="cs-cam-preview" class="hidden mt-2 rounded-xl border border-secondary/15 bg-surface overflow-hidden">
            <div class="px-3.5 py-2 bg-neutral/40 border-b border-secondary/10">
              <p class="text-[10.5px] text-secondary uppercase font-semibold">Vista previa</p>
              <p class="text-[12.5px] font-semibold text-primary" data-preview-subject></p>
            </div>
            <div class="px-3.5 py-3 text-[12.5px] text-primary leading-relaxed" data-preview-body></div>
          </div>
        </div>

        <div class="border-t border-secondary/10 pt-3">
          <?php echo cs_label('Programación', true); ?>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
            <?php foreach ([
                'borrador' => ['icon' => 'file-pen-line', 'label' => 'Guardar borrador', 'sub' => 'Sin destinatarios preparados'],
                'programar' => ['icon' => 'calendar-clock', 'label' => 'Programar envío', 'sub' => 'El sistema la enviará en la fecha'],
                'ahora' => ['icon' => 'send', 'label' => 'Enviar ahora', 'sub' => 'Envío inmediato (simulado)'],
            ] as $mk => $mm): ?>
            <label class="cursor-pointer">
              <!-- No migrar: radio sr-only; la tarjeta span es la superficie peer-checked visible. -->
              <input type="radio" name="send_mode" value="<?php echo s($mk); ?>" x-model="mode" class="peer sr-only" <?php echo $mode === $mk ? 'checked' : ''; ?>>
              <span class="flex items-start gap-2.5 p-3 rounded-lg border transition-colors h-full
                           peer-checked:border-tertiary border-secondary/15 hover:bg-neutral">
                <i data-lucide="<?php echo s($mm['icon']); ?>" class="w-4 h-4 text-tertiary mt-0.5 shrink-0"></i>
                <span><span class="block text-[12.5px] font-semibold text-primary"><?php echo s($mm['label']); ?></span>
                <span class="block text-[10.5px] text-secondary"><?php echo s($mm['sub']); ?></span></span>
              </span>
            </label>
            <?php endforeach; ?>
          </div>
          <div x-show="mode === 'programar'" x-cloak class="mt-2.5 max-w-xs">
            <?php echo cs_label('Fecha y hora de envío', true); ?>
            <input type="datetime-local" name="scheduled_at" value="<?php echo s($schedVal); ?>" min="<?php echo s(date('Y-m-d\TH:i')); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?><?= isset($errors['scheduled_at']) ? ' cs-invalid' : '' ?>"><?php echo cs_field_error($errors, 'scheduled_at'); ?>
          </div>
        </div>
      </div>
    </div>

    <div class="flex items-center justify-end gap-2">
      <a href="<?php echo s($backUrl); ?>" hx-get="<?php echo s($backUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
         class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> inline-flex">Cancelar</a>
      <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> inline-flex">
        <i data-lucide="save" class="w-4 h-4"></i>
        <span x-text="mode === 'ahora' ? 'Guardar y enviar ahora' : (mode === 'programar' ? 'Programar campaña' : 'Guardar borrador')"></span>
      </button>
    </div>
  </form>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-campana-form">
(function () {
  if (!window.__csCampanaFormInit) {
    window.__csCampanaFormInit = true;

    // Contador EN VIVO → cam_segment_count {ok,count,sample,desc}
    window.csCamSegCount = function () {
      var f = document.getElementById('cs-cam-form');
      if (!f) return;
      csPost('router.php?view=correduria_campanas&action=cam_segment_count', new FormData(f), function (j) {
        if (!j || !j.ok) return;
        var num = document.getElementById('cs-cam-count-num');
        var sam = document.getElementById('cs-cam-count-sample');
        var des = document.getElementById('cs-cam-count-desc');
        if (num) num.textContent = j.count;
        if (sam) sam.textContent = (j.sample && j.sample.length) ? 'Ej.: ' + j.sample.join(', ') + (j.count > j.sample.length ? '…' : '') : '';
        if (des) des.textContent = j.desc || '';
        window.__csCamSample = (j.sample && j.sample[0]) || null;
      });
    };

    // Recalcular al tocar el segmento o el canal (delegación + debounce)
    var t = null;
    function trigger(e) {
      var el = e.target;
      if (!el || !el.closest) return;
      if (!el.closest('#cs-cam-seg') && el.name !== 'type') return;
      clearTimeout(t);
      t = setTimeout(window.csCamSegCount, 300);
    }
    document.addEventListener('change', trigger);
    document.addEventListener('input', trigger);

    // Insertar variable en el cursor del textarea
    window.csCamInsertVar = function (name) {
      var ta = document.querySelector('#cs-cam-form textarea[name=body]');
      if (!ta) return;
      var tag = '{{' + name + '}}';
      var start = ta.selectionStart != null ? ta.selectionStart : ta.value.length;
      var end = ta.selectionEnd != null ? ta.selectionEnd : start;
      ta.value = ta.value.slice(0, start) + tag + ta.value.slice(end);
      ta.focus();
      ta.selectionStart = ta.selectionEnd = start + tag.length;
    };

    // Vista previa con variables sustituidas (muestra con un cliente del segmento)
    window.csCamPreview = function () {
      var f = document.getElementById('cs-cam-form');
      var box = document.getElementById('cs-cam-preview');
      if (!f || !box) return;
      if (!box.classList.contains('hidden')) { box.classList.add('hidden'); return; }
      var esc = function (s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); };
      var vars = {
        client_name: window.__csCamSample || 'María García López',
        agent_name: 'Su agente',
        brand_name: window.__csCamBrand || 'Correduría'
      };
      var render = function (raw) {
        var h = esc(raw);
        Object.keys(vars).forEach(function (k) {
          h = h.split('{{' + k + '}}').join('<span class="text-tertiary font-semibold">' + esc(vars[k]) + '</span>');
        });
        return h.replace(/\n/g, '<br>');
      };
      var subj = f.querySelector('input[name=subject]');
      var body = f.querySelector('textarea[name=body]');
      box.querySelector('[data-preview-subject]').innerHTML = render(subj ? subj.value : '') || '<span class="text-secondary">(sin asunto)</span>';
      box.querySelector('[data-preview-body]').innerHTML = render(body ? body.value : '') || '<span class="text-secondary">(sin contenido)</span>';
      box.classList.remove('hidden');
    };
  }

  // Init por render (el fragmento se re-ejecuta con cada swap HTMX)
  window.__csCamBrand = <?php echo json_encode($brand, JSON_UNESCAPED_UNICODE); ?>;
  if (document.getElementById('cs-cam-form')) window.csCamSegCount();
})();
</script>
