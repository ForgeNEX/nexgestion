<?php
/**
 * MOD-06 · SINIESTRO — expediente completo.
 * Izquierda: datos del parte, descripción, resolución y TIMELINE de gestiones
 * (iconos cs_gestion_types + cs_ago) con alta manual (sin_gestion_add).
 * Derecha: cambio de estado (sin_status; resolver/denegar exige notas),
 * peritación (sin_adjuster), póliza, cliente y paneles de integración de
 * DOCUMENTOS y COMUNICACIONES del siniestro. Informe imprimible → sin_report.
 */
require_once __DIR__ . '/../includes/ui.php';

$flash  = $module_action_result ?? null;
$errors = is_array($flash) && !empty($flash['errors']) ? $flash['errors'] : [];
$old    = is_array($flash) && !empty($flash['old']) ? $flash['old'] : [];

$id  = (int)($_GET['id'] ?? 0);
$sin = cs_fetch('cs_siniestros', $id);
if (!$sin) { echo '<div class="p-4 text-red-600 text-sm">Siniestro no encontrado (quizá está en la papelera).</div>'; return; }
cs_require('ver');

$pol = $sin['policy_id'] ? cs_fetch('cs_polizas', (int)$sin['policy_id'], true) : null;
$cli = $sin['client_id'] ? cs_fetch('cs_clients', (int)$sin['client_id'], true) : null;
$ag  = $sin['agent_id'] ? cs_fetch('cs_agents', (int)$sin['agent_id'], true) : null;

$isOpen = in_array($sin['status'], cs_claim_open_states(), true);
$dias = null;
if (!empty($sin['report_date'])) {
    $fin  = !empty($sin['settled_at']) ? strtotime($sin['settled_at']) : time();
    $dias = max(0, (int)floor(($fin - strtotime($sin['report_date'])) / 86400));
}

$st = $pdo->prepare('SELECT * FROM cs_siniestro_gestiones WHERE siniestro_id = ? ORDER BY created_at DESC, id DESC');
$st->execute([$id]);
$gestiones = $st->fetchAll();

$selfUrl = fn(string $action) => 'router.php?view=correduria_siniestro_detalle&action=' . $action . '&id=' . $id;
$gestionTypes = cs_gestion_types();
$manualTypes  = array_intersect_key($gestionTypes, array_flip(['nota', 'llamada', 'email', 'documento']));
?>
<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $hdrActions = '';
  if (cs_can('editar')) $hdrActions .= cs_btn(cs_url('siniestro_form', ['id' => $id]), 'pencil', 'Editar', 'secondary');
  $hdrActions .= '<form method="POST" action="router.php?view=correduria_siniestros&action=sin_report" target="_blank" class="inline">
      <input type="hidden" name="id" value="' . $id . '">
      <button class="' . s(ui_button_classes('secondary', 'sm')) . '">
      <i data-lucide="printer" class="w-3.5 h-3.5"></i>Informe PDF</button></form>';
  if (cs_can('eliminar')) $hdrActions .= '<button type="button" onclick="csSinDelDet(' . $id . ', \'' . s(addslashes($sin['claim_number'])) . '\')"
      class="' . s(ui_button_classes('danger', 'sm')) . '">
      <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Eliminar</button>';

  echo cs_page_header(cs_type_icon($sin['type']),
      s($sin['claim_number']) . ' ' . cs_badge(cs_claim_statuses(), $sin['status']) . ' ' . cs_badge(cs_priorities(), $sin['priority']),
      cs_type_label($sin['type']) . ' · ' . s((string)($sin['client_name_cache'] ?: '—')) . ' · póliza ' . s((string)($sin['policy_number_cache'] ?: '—'))
      . ($sin['company_claim_number'] ? ' · ref. cía. ' . s($sin['company_claim_number']) : ''),
      $hdrActions, cs_url('siniestros'), 'Volver a siniestros');
  ?>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <!-- Columna izquierda (2/3) -->
    <div class="xl:col-span-2 space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="file-text" class="w-4 h-4 text-indigo-500"></i>Datos del expediente</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2">
          <?php
          $fields = [
              'Nº siniestro'      => '<span class="font-mono">' . s($sin['claim_number']) . '</span>',
              'Ref. compañía'     => $sin['company_claim_number'] ? '<span class="font-mono">' . s($sin['company_claim_number']) . '</span>' : '—',
              'Tipo de seguro'    => cs_type_chip($sin['type']),
              'Origen'            => $sin['origin'] === 'portal' ? 'Portal del cliente' : 'Alta manual',
              'Fecha ocurrencia'  => cs_date_es($sin['incident_date']),
              'Fecha apertura'    => cs_date_es($sin['report_date']),
              'Lugar'             => $sin['location'] ?: '—',
              'Agente'            => $ag ? cs_agent_name($ag) : '—',
              'Importe reclamado' => cs_money($sin['estimated_amount']),
              'Indemnizado'       => cs_money($sin['settled_amount']),
              'Días abierto'      => $dias !== null ? $dias . ' días' . ($isOpen ? '' : ' (cerrado)') : '—',
              'Resuelto el'       => $sin['settled_at'] ? cs_datetime_es($sin['settled_at']) : '—',
          ];
          foreach ($fields as $label => $value): ?>
          <div class="flex justify-between gap-3 border-b border-dotted border-slate-200 pb-1.5">
            <span class="text-[12px] text-secondary"><?php echo s($label); ?></span>
            <span class="text-[12.5px] font-medium text-primary text-right"><?php echo is_string($value) && str_contains($value, '<') ? $value : s((string)$value); ?></span>
          </div>
          <?php endforeach; ?>
        </div>

        <p class="text-[11px] font-semibold text-slate-400 uppercase mt-4 mb-1">Descripción de lo ocurrido</p>
        <p class="text-[12.5px] text-primary whitespace-pre-line bg-slate-50 rounded-lg p-3 border border-slate-100"><?php echo s((string)$sin['description']); ?></p>

        <?php if ($sin['resolution_notes']): ?>
        <p class="text-[11px] font-semibold text-slate-400 uppercase mt-4 mb-1">Resolución</p>
        <p class="text-[12.5px] text-primary whitespace-pre-line rounded-lg p-3 border <?php echo $sin['status'] === 'denegado' ? 'bg-red-50 border-red-100' : 'bg-emerald-50 border-emerald-100'; ?>"><?php echo s((string)$sin['resolution_notes']); ?></p>
        <?php endif; ?>
      </div>

      <!-- Timeline de gestiones -->
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="list-checks" class="w-4 h-4 text-indigo-500"></i>Gestiones del expediente
          <span class="<?= htmlspecialchars(ui_badge_classes('neutral', 'soft', 'xs'), ENT_QUOTES) ?>"><?php echo count($gestiones); ?></span></p>

        <?php if (cs_can('editar')): ?>
        <form hx-post="<?php echo s($selfUrl('sin_gestion_add')); ?>" hx-target="#main-content" hx-swap="innerHTML"
              class="mb-4 rounded-lg border border-slate-200 bg-slate-50/60 p-3 space-y-2">
          <input type="hidden" name="id" value="<?php echo $id; ?>">
          <div class="flex flex-wrap gap-2">
            <select name="action_type" class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?>">
              <?php foreach ($manualTypes as $k => $m): ?>
              <option value="<?php echo s($k); ?>" <?php echo (string)($old['action_type'] ?? 'nota') === $k ? 'selected' : ''; ?>><?php echo s($m['label']); ?></option>
              <?php endforeach; ?>
            </select>
            <input type="date" name="date" value="<?php echo s((string)($old['date'] ?? '')); ?>" max="<?php echo date('Y-m-d'); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm', 'auto'), ENT_QUOTES) ?>" title="Fecha de la gestión (vacío = hoy)">
            <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?> ml-auto">
              <i data-lucide="plus" class="w-3.5 h-3.5"></i>Añadir gestión
            </button>
          </div>
          <div>
            <textarea name="description" rows="2" placeholder="Detalle de la gestión (llamada al cliente, email a la compañía, documento recibido…)"
                      class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm'), ENT_QUOTES) ?><?= isset($errors['description']) ? ' cs-invalid' : '' ?>"><?php echo s((string)($old['description'] ?? '')); ?></textarea>
            <?php echo cs_field_error($errors, 'description'); ?>
            <p class="text-[10.5px] text-slate-400 mt-1">Las gestiones de tipo llamada/email dejan rastro también en Comunicaciones.</p>
          </div>
        </form>
        <?php endif; ?>

        <?php if (!$gestiones): ?>
        <p class="text-[12px] text-secondary">Sin gestiones registradas todavía.</p>
        <?php else: ?>
        <div class="relative pl-5">
          <span class="absolute left-[13px] top-1 bottom-1 w-px bg-slate-200"></span>
          <div class="space-y-3">
            <?php foreach ($gestiones as $g):
                $gt = $gestionTypes[$g['action_type']] ?? $gestionTypes['nota'];
                $gc = cs_color_classes($gt['color']); ?>
            <div class="relative flex items-start gap-3">
              <span class="relative z-10 -ml-5 w-7 h-7 rounded-full border <?php echo $gc['badge']; ?> bg-white flex items-center justify-center shrink-0">
                <i data-lucide="<?php echo s($gt['icon']); ?>" class="w-3.5 h-3.5 <?php echo $gc['text']; ?>"></i>
              </span>
              <div class="flex-1 min-w-0 pb-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                  <span class="text-[12px] font-semibold text-primary"><?php echo s($gt['label']); ?></span>
                  <span class="text-[10.5px] text-slate-400"><?php echo cs_date_es($g['date'] ?: $g['created_at']); ?> · <?php echo cs_ago($g['created_at']); ?> · <?php echo (int)$g['user_id'] === 1 ? 'Admin' : 'Usuario #' . (int)$g['user_id']; ?></span>
                </div>
                <p class="text-[12px] text-secondary whitespace-pre-line leading-snug mt-0.5"><?php echo s((string)$g['description']); ?></p>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Columna derecha -->
    <div class="space-y-4">
      <?php if (cs_can('editar')): ?>
      <!-- Cambio de estado -->
      <div class="bg-surface rounded-xl border border-slate-200 p-4" x-data="{ st: '<?php echo s((string)($old['status'] ?? '')); ?>' }">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="refresh-ccw" class="w-4 h-4 text-indigo-500"></i>Cambiar estado</p>
        <form hx-post="<?php echo s($selfUrl('sin_status')); ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-2.5">
          <input type="hidden" name="id" value="<?php echo $id; ?>">
          <div><?php echo cs_label('Nuevo estado', true); ?>
            <select name="status" x-model="st" class="<?= htmlspecialchars(ui_field_classes('select', 'sm') . (isset($errors['status']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>">
              <option value="">— Selecciona —</option>
              <?php foreach (cs_claim_statuses() as $k => $m): if ($k === $sin['status']) continue; ?>
              <option value="<?php echo s($k); ?>"><?php echo s($m['label']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div><?php echo cs_label('Nota del cambio'); ?>
            <input type="text" name="note" value="<?php echo s((string)($old['note'] ?? '')); ?>" placeholder="Motivo o comentario (opcional)"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['note']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>">
          </div>
          <div x-show="st === 'resuelto' || st === 'denegado'" x-cloak>
            <?php echo cs_label('Notas de resolución', true); ?>
            <textarea name="resolution_notes" rows="2" placeholder="Obligatorias al resolver o denegar"
                      class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm') . (isset($errors['resolution_notes']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>"><?php echo s((string)($old['resolution_notes'] ?? '')); ?></textarea>
            <?php echo cs_field_error($errors, 'resolution_notes'); ?>
          </div>
          <div x-show="st === 'resuelto'" x-cloak>
            <?php echo cs_label('Importe indemnizado', true); ?>
            <input type="text" name="settled_amount" value="<?php echo s((string)($old['settled_amount'] ?? '')); ?>" inputmode="decimal" placeholder="1.234,56"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['settled_amount']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>">
            <?php echo cs_field_error($errors, 'settled_amount'); ?>
          </div>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('primary', 'md'), ENT_QUOTES) ?> w-full justify-center">
            <i data-lucide="check" class="w-3.5 h-3.5"></i>Aplicar cambio de estado
          </button>
        </form>
      </div>

      <!-- Peritación -->
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="hard-hat" class="w-4 h-4 text-orange-500"></i>Peritación</p>
        <?php if ($sin['adjuster_name']): ?>
        <div class="flex items-center gap-3 mb-3 p-2.5 rounded-lg bg-orange-50/60 border border-orange-100">
          <?php echo cs_avatar((string)$sin['adjuster_name'], 'w-9 h-9'); ?>
          <div class="min-w-0">
            <p class="text-[12.5px] font-semibold text-primary truncate"><?php echo s($sin['adjuster_name']); ?></p>
            <p class="text-[11px] text-secondary truncate"><?php echo s((string)($sin['adjuster_company'] ?: 'Gabinete no indicado')); ?><?php echo $sin['adjuster_phone'] ? ' · ' . s($sin['adjuster_phone']) : ''; ?></p>
            <p class="text-[10.5px] text-slate-400">Visita: <?php echo cs_date_es($sin['adjuster_assigned_at']); ?></p>
          </div>
        </div>
        <?php else: ?>
        <p class="text-[12px] text-secondary mb-3">Sin perito asignado. Al asignarlo, el expediente abierto pasa a «Pend. peritación».</p>
        <?php endif; ?>
        <form hx-post="<?php echo s($selfUrl('sin_adjuster')); ?>" hx-target="#main-content" hx-swap="innerHTML" class="space-y-2.5">
          <input type="hidden" name="id" value="<?php echo $id; ?>">
          <div><?php echo cs_label('Nombre del perito', true); ?>
            <input type="text" name="adjuster_name" value="<?php echo s((string)($old['adjuster_name'] ?? $sin['adjuster_name'] ?? '')); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['adjuster_name']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>"><?php echo cs_field_error($errors, 'adjuster_name'); ?>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div><?php echo cs_label('Teléfono'); ?>
              <input type="tel" name="adjuster_phone" value="<?php echo s((string)($old['adjuster_phone'] ?? $sin['adjuster_phone'] ?? '')); ?>"
                     class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['adjuster_phone']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>"><?php echo cs_field_error($errors, 'adjuster_phone'); ?>
            </div>
            <div><?php echo cs_label('Fecha de visita'); ?>
              <input type="date" name="adjuster_assigned_at" value="<?php echo s((string)($old['adjuster_assigned_at'] ?? $sin['adjuster_assigned_at'] ?? date('Y-m-d'))); ?>"
                     class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['adjuster_assigned_at']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>">
            </div>
          </div>
          <div><?php echo cs_label('Gabinete pericial'); ?>
            <input type="text" name="adjuster_company" value="<?php echo s((string)($old['adjuster_company'] ?? $sin['adjuster_company'] ?? '')); ?>"
                   class="<?= htmlspecialchars(ui_field_classes('text', 'sm') . (isset($errors['adjuster_company']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>">
          </div>
          <div><?php echo cs_label('Informe breve (→ timeline)'); ?>
            <textarea name="report" rows="2" placeholder="Resultado de la visita, valoración…"
                      class="<?= htmlspecialchars(ui_field_classes('textarea', 'sm') . (isset($errors['report']) ? ' cs-invalid' : ''), ENT_QUOTES) ?>"><?php echo s((string)($old['report'] ?? '')); ?></textarea>
          </div>
          <button type="submit" class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> w-full justify-center">
            <i data-lucide="hard-hat" class="w-3.5 h-3.5"></i><?php echo $sin['adjuster_name'] ? 'Actualizar peritación' : 'Asignar perito'; ?>
          </button>
        </form>
      </div>
      <?php endif; ?>

      <?php
      // ── Póliza afectada (MOD-03) ──
      echo cs_integration_panel('POLIZAS', 'shield', 'Póliza afectada', (function () use ($pol, $sin) {
          if (!$pol) return '<p class="text-[12px] text-secondary">' . s((string)($sin['policy_number_cache'] ?: 'Sin póliza vinculada')) . '</p>';
          $pu = cs_url('poliza_detalle', ['id' => (int)$pol['id']]);
          $h = '<div class="flex items-center gap-2 mb-1.5">'
             . '<a href="' . s($pu) . '" hx-get="' . s($pu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-mono text-[12px] font-semibold text-indigo-600 hover:underline">' . s($pol['policy_number']) . '</a>'
             . cs_badge(cs_policy_statuses(), $pol['status']) . '</div>'
             . '<div class="flex items-center justify-between mb-1"><span class="text-[12px] text-secondary">Compañía</span><span class="text-[12px] font-medium">' . s((string)($pol['company_name_cache'] ?: '—')) . '</span></div>'
             . '<div class="flex items-center justify-between mb-1"><span class="text-[12px] text-secondary">Vigencia</span><span class="text-[12px] font-medium">' . cs_date_es($pol['start_date']) . ' → ' . cs_date_es($pol['end_date']) . '</span></div>'
             . '<div class="flex items-center justify-between mb-1"><span class="text-[12px] text-secondary">Prima anual</span><span class="text-[12px] font-medium">' . cs_money($pol['premium_annual']) . '</span></div>'
             . '<div class="flex items-center justify-between"><span class="text-[12px] text-secondary">Franquicia</span><span class="text-[12px] font-medium">' . cs_money($pol['deductible']) . '</span></div>';
          return $h;
      })(), $pol ? cs_url('poliza_detalle', ['id' => (int)$pol['id']]) : null, 'Ver póliza');

      // ── Cliente (MOD-02) ──
      echo cs_integration_panel('CLIENTES', 'user', 'Asegurado', (function () use ($cli, $sin) {
          if (!$cli) return '<p class="text-[12px] text-secondary">' . s((string)($sin['client_name_cache'] ?: '—')) . ' (sin ficha vinculada)</p>';
          $cn = cs_client_name($cli);
          $cu = cs_url('cliente_detalle', ['id' => (int)$cli['id']]);
          return '<div class="flex items-center gap-3">' . cs_avatar($cn, 'w-10 h-10')
               . '<div class="flex-1 min-w-0"><a href="' . s($cu) . '" hx-get="' . s($cu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[13px] font-semibold text-primary hover:text-indigo-600">' . s($cn) . '</a>'
               . '<p class="text-[11.5px] text-secondary truncate">NIF ' . s((string)$cli['nif']) . ($cli['phone_mobile'] ? ' · ' . s((string)$cli['phone_mobile']) : '') . '</p>'
               . '<p class="text-[11.5px] text-secondary truncate">' . s((string)($cli['email'] ?: '')) . '</p></div></div>';
      })(), $cli ? cs_url('cliente_detalle', ['id' => (int)$cli['id']]) : null, 'Ver ficha');

      // ── Documentos del siniestro (MOD-09) ──
      echo cs_integration_panel('DOCUMENTOS', 'folder-open', 'Documentos del siniestro', (function () use ($pdo, $id) {
          $st = $pdo->prepare('SELECT d.*, f.original_name, f.size_kb FROM cs_documents d JOIN cs_files f ON f.id = d.file_id
                               WHERE d.siniestro_id = ? AND d.deleted_at IS NULL ORDER BY d.created_at DESC LIMIT 6');
          $st->execute([$id]);
          $docs = $st->fetchAll();
          if (!$docs) return '<p class="text-[12px] text-secondary">Sin documentos del expediente. Súbelos desde Gestión Documental (parte, fotos, informe pericial…).</p>';
          $h = '<div class="divide-y divide-slate-100">';
          foreach ($docs as $d) {
              $dt = cs_document_types()[$d['document_type']] ?? cs_document_types()['otro'];
              $h .= '<div class="flex items-center gap-2.5 py-2"><i data-lucide="' . $dt['icon'] . '" class="w-4 h-4 text-indigo-500 shrink-0"></i>'
                  . '<div class="flex-1 min-w-0"><p class="text-[12px] font-medium truncate">' . s($d['original_name']) . ' <span class="text-[10px] text-slate-400">v' . (int)$d['version'] . '</span></p>'
                  . '<p class="text-[10.5px] text-secondary">' . s($dt['label']) . ' · ' . (int)$d['size_kb'] . ' KB</p></div>'
                  . '<a href="router.php?view=correduria_documentos&action=doc_download&id=' . (int)$d['id'] . '" target="_blank" class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Descargar"><i data-lucide="download" class="w-4 h-4"></i></a></div>';
          }
          return $h . '</div>';
      })(), cs_url('documentos', ['sin' => $id]));

      // ── Comunicaciones del siniestro (MOD-10) ──
      echo cs_integration_panel('COMUNICACIONES', 'message-square', 'Comunicaciones del siniestro', (function () use ($pdo, $id) {
          $st = $pdo->prepare('SELECT * FROM cs_communications WHERE siniestro_id = ? ORDER BY COALESCE(completed_at, scheduled_at) DESC LIMIT 5');
          $st->execute([$id]);
          $comms = $st->fetchAll();
          if (!$comms) return '<p class="text-[12px] text-secondary">Sin comunicaciones vinculadas al expediente.</p>';
          $h = '<div class="space-y-2">';
          foreach ($comms as $cm) {
              $ch = cs_channels()[$cm['channel']] ?? cs_channels()['otro'];
              $cc = cs_color_classes($ch['color']);
              $h .= '<div class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-slate-50 border border-transparent hover:border-slate-100">'
                  . '<i data-lucide="' . $ch['icon'] . '" class="w-4 h-4 ' . $cc['text'] . ' mt-0.5 shrink-0"></i>'
                  . '<div class="flex-1 min-w-0"><p class="text-[12px] font-medium text-primary truncate">' . s((string)($cm['subject'] ?: $ch['label'] . ' ' . $cm['direction'])) . '</p>'
                  . '<p class="text-[11px] text-secondary truncate">' . s((string)($cm['outcome'] ?: $cm['body'] ?: '')) . '</p></div>'
                  . '<span class="text-[10.5px] text-slate-400 shrink-0">' . cs_ago($cm['completed_at'] ?: $cm['scheduled_at']) . '</span></div>';
          }
          return $h . '</div>';
      })(), $sin['client_id'] ? cs_url('comunicaciones', ['cli' => (int)$sin['client_id']]) : cs_url('comunicaciones'));
      ?>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-siniestro-detalle">
(function () {
  if (window.__csSiniestroDetalleInit) return;
  window.__csSiniestroDetalleInit = true;
  window.csSinDelDet = function (id, num) {
    csConfirm('Se eliminará el siniestro <strong>' + num + '</strong> (borrado suave, restaurable desde Ajustes → Papelera).', function () {
      csPost('router.php?view=correduria_siniestros&action=sin_delete', { id: id }, function (j) {
        if (j && j.ok && window.htmx) htmx.ajax('GET', 'router.php?view=correduria_siniestros', { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: '¿Eliminar siniestro?' });
  };
})();
</script>
