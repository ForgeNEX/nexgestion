<?php
/**
 * MOD-02 · CLIENTES — ficha 360°.
 * Columna izquierda: tabs (datos, pólizas, siniestros, comunicaciones,
 * documentos, tareas, tickets, historial) con recarga parcial HTMX.
 * Columna derecha: resumen, tarjeta de cumplimiento (MOD-16), agente.
 * Cada panel de integración comprueba cs_module_active().
 */
require_once __DIR__ . '/../includes/ui.php';

$flash = $module_action_result ?? null;
$id  = (int)($_GET['id'] ?? 0);
$cli = cs_fetch('cs_clients', $id);
if (!$cli) { echo '<div class="p-4 text-red-600 text-sm">Asegurado no encontrado (quizá está en la papelera).</div>'; return; }
cs_require('ver');

$name = cs_client_name($cli);
$tab  = (string)($_GET['tab'] ?? 'datos');
$partial = ($_GET['partial'] ?? '') === 'tab';

// ── Datos agregados ──────────────────────────────────────────────────────────
$polizas = $pdo->prepare("SELECT * FROM cs_polizas WHERE client_id = ? AND deleted_at IS NULL ORDER BY status = 'activa' DESC, end_date ASC");
$polizas->execute([$id]); $polizas = $polizas->fetchAll();
$nActivas   = count(array_filter($polizas, fn($p) => $p['status'] === 'activa'));
$primaTotal = array_sum(array_map(fn($p) => $p['status'] === 'activa' ? (float)$p['premium_annual'] : 0, $polizas));

$sinAbiertos = 0; $siniestros = [];
if (cs_module_active('SINIESTROS')) {
    $st = $pdo->prepare('SELECT * FROM cs_siniestros WHERE client_id = ? AND deleted_at IS NULL ORDER BY report_date DESC');
    $st->execute([$id]); $siniestros = $st->fetchAll();
    $sinAbiertos = count(array_filter($siniestros, fn($x) => in_array($x['status'], cs_claim_open_states(), true)));
}
$ultimaComm = null;
if (cs_module_active('COMUNICACIONES')) {
    $st = $pdo->prepare("SELECT * FROM cs_communications WHERE client_id = ? AND status = 'completada' ORDER BY completed_at DESC LIMIT 1");
    $st->execute([$id]); $ultimaComm = $st->fetch() ?: null;
}
$agente = $cli['agent_id'] ? cs_fetch('cs_agents', (int)$cli['agent_id'], true) : null;

$tabUrl = fn(string $t) => cs_url('cliente_detalle', ['id' => $id, 'tab' => $t, 'partial' => 'tab']);

// ── Contenido del tab activo ─────────────────────────────────────────────────
ob_start();
?>
<div id="cs-cli-tab" data-url="<?php echo s($tabUrl($tab)); ?>">
<?php
$tabs = [
    'datos'          => ['label' => 'Datos', 'icon' => 'id-card', 'url' => $tabUrl('datos')],
    'polizas'        => ['label' => 'Pólizas', 'icon' => 'shield', 'count' => count($polizas), 'url' => $tabUrl('polizas')],
    'siniestros'     => ['label' => 'Siniestros', 'icon' => 'triangle-alert', 'count' => count($siniestros), 'url' => $tabUrl('siniestros')],
    'comunicaciones' => ['label' => 'Comunicaciones', 'icon' => 'message-square', 'url' => $tabUrl('comunicaciones')],
    'documentos'     => ['label' => 'Documentos', 'icon' => 'folder-open', 'url' => $tabUrl('documentos')],
    'tareas'         => ['label' => 'Tareas', 'icon' => 'check-square', 'url' => $tabUrl('tareas')],
    'tickets'        => ['label' => 'Tickets', 'icon' => 'ticket', 'url' => $tabUrl('tickets')],
    'historial'      => ['label' => 'Historial', 'icon' => 'history', 'url' => $tabUrl('historial')],
];
echo cs_tabs($tabs, $tab, '#cs-cli-tab', 'outerHTML');

// ══ TAB: Datos personales ══
if ($tab === 'datos'): ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-4 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2.5">
    <?php
    $fields = $cli['client_type'] === 'empresa'
        ? ['Razón social' => $cli['company_name'], 'CIF' => $cli['nif']]
        : ['Nombre' => trim($cli['first_name'] . ' ' . $cli['last_name']), 'NIF' => $cli['nif'],
           'Fecha de nacimiento' => cs_date_es($cli['birth_date'])];
    $fields += [
        'Ocupación' => $cli['occupation'] ?: '—',
        'Email' => $cli['email'] ?: '—', 'Móvil' => $cli['phone_mobile'] ?: '—',
        'Teléfono fijo' => $cli['phone_landline'] ?: '—',
        'Dirección' => trim(($cli['address'] ?? '') . ', ' . ($cli['postal_code'] ?? '') . ' ' . ($cli['city'] ?? ''), ', ') ?: '—',
        'Provincia' => $cli['province'] ?: '—',
        'Origen' => cs_client_origins()[$cli['origin']]['label'] ?? $cli['origin'],
        'Alta' => cs_date_es($cli['created_at']),
    ];
    foreach ($fields as $label => $value): ?>
      <div class="flex justify-between gap-3 border-b border-dotted border-slate-200 pb-1.5">
        <span class="text-[12px] text-secondary"><?php echo s($label); ?></span>
        <span class="text-[12.5px] font-medium text-primary text-right"><?php echo s((string)$value); ?></span>
      </div>
    <?php endforeach; ?>
    <?php if ($cli['notes']): ?>
      <div class="md:col-span-2 mt-1"><p class="text-[11px] font-semibold text-slate-400 uppercase mb-1">Notas</p>
        <p class="text-[12.5px] text-primary whitespace-pre-line bg-slate-50 rounded-lg p-3 border border-slate-100"><?php echo s($cli['notes']); ?></p></div>
    <?php endif; ?>
  </div>

<?php // ══ TAB: Pólizas ══
elseif ($tab === 'polizas'):
  if (!cs_module_active('POLIZAS')):
    echo cs_integration_panel('POLIZAS', 'shield', 'Pólizas', '');
  else: ?>
  <div class="bg-surface rounded-xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full text-[13px]">
      <thead class="bg-slate-50 border-b border-slate-200"><tr>
        <?php echo cs_th_plain('Nº Póliza') . cs_th_plain('Tipo') . cs_th_plain('Compañía') . cs_th_plain('Prima') . cs_th_plain('Vencimiento') . cs_th_plain('Estado') . cs_th_plain('', 'right'); ?>
      </tr></thead><tbody>
      <?php if (!$polizas) echo cs_empty(7, 'Este asegurado no tiene pólizas.', 'shield-off'); ?>
      <?php foreach ($polizas as $p): $pu = cs_url('poliza_detalle', ['id' => (int)$p['id']]); ?>
      <tr class="border-b border-slate-100 hover:bg-indigo-50/40">
        <td class="px-3 py-2 font-semibold"><?php echo s($p['policy_number']); ?></td>
        <td class="px-3 py-2"><?php echo cs_type_chip($p['insurance_type']); ?></td>
        <td class="px-3 py-2 text-secondary"><?php echo s((string)$p['company_name_cache']); ?></td>
        <td class="px-3 py-2 font-medium"><?php echo cs_money($p['premium_annual']); ?></td>
        <td class="px-3 py-2"><?php echo cs_date_es($p['end_date']); ?> <?php echo $p['status'] === 'activa' ? cs_countdown_chip($p['end_date']) : ''; ?></td>
        <td class="px-3 py-2"><?php echo cs_badge(cs_policy_statuses(), $p['status']); ?></td>
        <td class="px-3 py-2 text-right"><a href="<?php echo s($pu); ?>" hx-get="<?php echo s($pu); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 text-[12px] hover:underline">Ver →</a></td>
      </tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php if (cs_can('crear')): ?>
    <div class="px-3 py-2.5 border-t border-slate-100 bg-slate-50/60">
      <?php echo cs_btn(cs_url('poliza_form', ['client_id' => $id]), 'shield-plus', 'Nueva póliza', 'secondary'); ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif;

// ══ TAB: Siniestros ══
elseif ($tab === 'siniestros'):
  echo cs_integration_panel('SINIESTROS', 'triangle-alert', 'Siniestros del asegurado', (function () use ($siniestros, $id) {
      if (!$siniestros) return '<p class="text-[12px] text-secondary">Sin siniestros registrados.</p>';
      $h = '<table class="w-full text-[12.5px]"><thead><tr class="text-left text-[10.5px] uppercase text-slate-400"><th class="py-1">Nº</th><th>Tipo</th><th>Fecha</th><th>Estado</th><th>Prioridad</th><th></th></tr></thead><tbody>';
      foreach ($siniestros as $sx) {
          $su = cs_url('siniestro_detalle', ['id' => (int)$sx['id']]);
          $h .= '<tr class="border-t border-slate-100"><td class="py-1.5 font-semibold">' . s($sx['claim_number']) . '</td>'
              . '<td>' . cs_type_chip($sx['type']) . '</td><td>' . cs_date_es($sx['incident_date']) . '</td>'
              . '<td>' . cs_badge(cs_claim_statuses(), $sx['status']) . '</td>'
              . '<td>' . cs_badge(cs_priorities(), $sx['priority']) . '</td>'
              . '<td class="text-right"><a href="' . s($su) . '" hx-get="' . s($su) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 hover:underline">Ver →</a></td></tr>';
      }
      $h .= '</tbody></table>';
      if (cs_can('crear')) $h .= '<div class="mt-2.5">' . cs_btn(cs_url('siniestro_form', ['client_id' => $id]), 'plus', 'Nuevo siniestro', 'secondary') . '</div>';
      return $h;
  })(), cs_url('siniestros', ['cli' => $id]));

// ══ TAB: Comunicaciones ══
elseif ($tab === 'comunicaciones'):
  echo cs_integration_panel('COMUNICACIONES', 'message-square', 'Registro de interacciones', (function () use ($pdo, $id) {
      $st = $pdo->prepare('SELECT * FROM cs_communications WHERE client_id = ? ORDER BY COALESCE(completed_at, scheduled_at) DESC LIMIT 30');
      $st->execute([$id]);
      $comms = $st->fetchAll();
      if (!$comms) return '<p class="text-[12px] text-secondary">Sin comunicaciones registradas.</p>';
      $h = '<div class="space-y-2">';
      foreach ($comms as $cm) {
          $ch = cs_channels()[$cm['channel']] ?? cs_channels()['otro'];
          $c  = cs_color_classes($ch['color']);
          $h .= '<div class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-slate-50 border border-transparent hover:border-slate-100">'
              . '<span class="w-7 h-7 rounded-lg ' . $c['badge'] . ' flex items-center justify-center shrink-0"><i data-lucide="' . $ch['icon'] . '" class="w-3.5 h-3.5"></i></span>'
              . '<div class="flex-1 min-w-0"><p class="text-[12.5px] font-medium text-primary">' . s((string)($cm['subject'] ?: $ch['label'] . ' ' . $cm['direction'])) . ' '
              . cs_badge(cs_comm_statuses(), $cm['status']) . '</p>'
              . '<p class="text-[11.5px] text-secondary truncate">' . s((string)($cm['outcome'] ?: $cm['body'] ?: '')) . '</p></div>'
              . '<span class="text-[10.5px] text-slate-400 shrink-0">' . cs_datetime_es($cm['completed_at'] ?: $cm['scheduled_at']) . '</span></div>';
      }
      return $h . '</div>';
  })(), cs_url('comunicaciones', ['cli' => $id]));

// ══ TAB: Documentos ══
elseif ($tab === 'documentos'):
  echo cs_integration_panel('DOCUMENTOS', 'folder-open', 'Documentos del asegurado', (function () use ($pdo, $id) {
      $st = $pdo->prepare('SELECT d.*, f.original_name, f.size_kb FROM cs_documents d JOIN cs_files f ON f.id = d.file_id
                            WHERE d.client_id = ? AND d.deleted_at IS NULL ORDER BY d.created_at DESC');
      $st->execute([$id]);
      $docs = $st->fetchAll();
      if (!$docs) return '<p class="text-[12px] text-secondary">Sin documentos. Súbelos desde Gestión Documental.</p>';
      $h = '<div class="divide-y divide-slate-100">';
      foreach ($docs as $d) {
          $dt = cs_document_types()[$d['document_type']] ?? cs_document_types()['otro'];
          $h .= '<div class="flex items-center gap-2.5 py-2"><i data-lucide="' . $dt['icon'] . '" class="w-4 h-4 text-indigo-500 shrink-0"></i>'
              . '<div class="flex-1 min-w-0"><p class="text-[12.5px] font-medium truncate">' . s($d['original_name']) . ' <span class="text-[10px] text-slate-400">v' . (int)$d['version'] . '</span></p>'
              . '<p class="text-[11px] text-secondary">' . s($dt['label']) . ' · ' . (int)$d['size_kb'] . ' KB'
              . ($d['expiry_date'] ? ' · caduca ' . cs_date_es($d['expiry_date']) : '') . '</p></div>'
              . '<a href="router.php?view=correduria_documentos&action=doc_download&id=' . (int)$d['id'] . '" target="_blank" class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Descargar"><i data-lucide="download" class="w-4 h-4"></i></a></div>';
      }
      return $h . '</div>';
  })(), cs_url('documentos', ['cli' => $id]));

// ══ TAB: Tareas ══
elseif ($tab === 'tareas'):
  echo cs_integration_panel('CALENDARIO', 'check-square', 'Tareas vinculadas', (function () use ($pdo, $id) {
      $st = $pdo->prepare("SELECT t.*, a.first_name, a.last_name FROM cs_tasks t LEFT JOIN cs_agents a ON a.id = t.assigned_to
                            WHERE t.client_id = ? ORDER BY t.status IN ('completada','cancelada'), t.due_date ASC");
      $st->execute([$id]);
      $tasks = $st->fetchAll();
      if (!$tasks) return '<p class="text-[12px] text-secondary">Sin tareas vinculadas a este asegurado.</p>';
      $h = '<div class="space-y-1.5">';
      foreach ($tasks as $t) {
          $done = $t['status'] === 'completada';
          $h .= '<div class="flex items-center gap-2.5 p-2 rounded-lg border border-slate-100 ' . ($done ? 'opacity-60' : '') . '">'
              . '<input type="checkbox" ' . ($done ? 'checked' : '') . ' onchange="csPost(\'router.php?view=correduria_calendario&action=task_complete\',{id:' . (int)$t['id'] . '},function(){csReload(\'#cs-cli-tab\')})" class="rounded border-slate-300">'
              . '<div class="flex-1"><p class="text-[12.5px] font-medium ' . ($done ? 'line-through' : '') . '">' . s($t['title']) . '</p>'
              . '<p class="text-[11px] text-secondary">Vence ' . cs_date_es($t['due_date']) . ($t['due_time'] ? ' ' . substr($t['due_time'], 0, 5) : '') . ' · ' . s(trim(($t['first_name'] ?? '') . ' ' . ($t['last_name'] ?? ''))) . '</p></div>'
              . cs_badge(cs_priorities(), $t['priority']) . '</div>';
      }
      return $h . '</div>';
  })(), cs_url('tareas', ['cli' => $id]));

// ══ TAB: Tickets ══
elseif ($tab === 'tickets'):
  echo cs_integration_panel('TICKETS', 'ticket', 'Tickets de soporte', (function () use ($pdo, $id) {
      $st = $pdo->prepare('SELECT * FROM cs_tickets WHERE client_id = ? ORDER BY opened_at DESC');
      $st->execute([$id]);
      $tks = $st->fetchAll();
      if (!$tks) return '<p class="text-[12px] text-secondary">Sin tickets de este asegurado.</p>';
      $h = '<div class="divide-y divide-slate-100">';
      foreach ($tks as $t) {
          $tu = cs_url('ticket_detalle', ['id' => (int)$t['id']]);
          $h .= '<div class="flex items-center gap-2.5 py-2"><span class="font-mono text-[11px] text-slate-400">' . s($t['ticket_number']) . '</span>'
              . '<a href="' . s($tu) . '" hx-get="' . s($tu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex-1 text-[12.5px] font-medium text-primary hover:text-indigo-600 truncate">' . s($t['title']) . '</a>'
              . cs_badge(cs_ticket_statuses(), $t['status']) . cs_badge(cs_priorities(), $t['priority']) . '</div>';
      }
      return $h . '</div>';
  })(), cs_url('tickets', ['cli' => $id]));

// ══ TAB: Historial de cambios ══
elseif ($tab === 'historial'):
  $st = $pdo->prepare("SELECT * FROM cs_audit_log WHERE module = 'clientes' AND record_id = ? ORDER BY id DESC LIMIT 50");
  $st->execute([$id]);
  $audit = $st->fetchAll(); ?>
  <div class="bg-surface rounded-xl border border-slate-200 p-4">
    <?php if (!$audit): ?><p class="text-[12px] text-secondary">Sin cambios registrados.</p><?php endif; ?>
    <div class="space-y-2">
      <?php foreach ($audit as $a): ?>
      <div class="flex items-start gap-2.5 text-[12px]">
        <i data-lucide="<?php echo $a['action'] === 'crear' ? 'plus-circle' : ($a['action'] === 'eliminar' ? 'trash-2' : 'pencil'); ?>" class="w-3.5 h-3.5 text-indigo-400 mt-0.5 shrink-0"></i>
        <div class="flex-1">
          <span class="font-medium text-primary"><?php echo s(ucfirst($a['action'])); ?></span>
          <?php if ($a['field_name']): ?>
            <span class="text-secondary"> · <?php echo s($a['field_name']); ?>:</span>
            <span class="text-red-500 line-through"><?php echo s((string)$a['old_value']); ?></span> →
            <span class="text-emerald-600 font-medium"><?php echo s((string)$a['new_value']); ?></span>
          <?php endif; ?>
        </div>
        <span class="text-[10.5px] text-slate-400 shrink-0"><?php echo cs_datetime_es($a['created_at']); ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
</div>
<?php
$tabHtml = ob_get_clean();
if ($partial) { echo $tabHtml; return; }
?>

<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $hdrActions = '';
  if (cs_can('editar')) $hdrActions .= cs_btn(cs_url('cliente_form', ['id' => $id]), 'pencil', 'Editar', 'secondary');
  if (cs_can('crear') && cs_module_active('POLIZAS')) $hdrActions .= cs_btn(cs_url('poliza_form', ['client_id' => $id]), 'shield-plus', 'Nueva Póliza', 'secondary');
  if (cs_can('crear') && cs_module_active('COMUNICACIONES')) $hdrActions .= cs_btn(cs_url('comunicaciones', ['cli' => $id, 'nuevo' => 1]), 'message-square-plus', 'Nueva Comunicación', 'secondary');
  $hdrActions .= '<form method="POST" action="router.php?view=correduria_cliente_detalle&action=cli_print" target="_blank" class="inline">
                    <input type="hidden" name="id" value="' . $id . '">
                    <button class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i>Imprimir ficha</button></form>';
  if (cs_can('eliminar')) $hdrActions .= '<button type="button" onclick="csCliDelete360(' . $id . ', \'' . s(addslashes($name)) . '\')"
      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 text-[12.5px] font-semibold text-red-600 hover:bg-red-100">
      <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Eliminar</button>';
  echo cs_page_header(cs_client_types()[$cli['client_type']]['icon'], s($name) . ' ' . cs_badge(cs_client_statuses(), $cli['status']),
      'NIF ' . s((string)$cli['nif']) . ' · Ficha 360°', $hdrActions, cs_url('clientes'), 'Volver a asegurados');
  ?>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <!-- Columna izquierda: tabs -->
    <div class="xl:col-span-2"><?php echo $tabHtml; ?></div>

    <!-- Columna derecha -->
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="gauge" class="w-3.5 h-3.5 text-indigo-500"></i>Resumen</p>
        <div class="grid grid-cols-2 gap-2.5">
          <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Pólizas activas</p><p class="text-lg font-bold text-emerald-600"><?php echo $nActivas; ?></p></div>
          <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Prima anual</p><p class="text-lg font-bold text-indigo-600"><?php echo cs_money($primaTotal); ?></p></div>
          <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Siniestros abiertos</p><p class="text-lg font-bold <?php echo $sinAbiertos ? 'text-red-500' : 'text-slate-400'; ?>"><?php echo $sinAbiertos; ?></p></div>
          <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Última comunicación</p><p class="text-[12px] font-semibold text-primary mt-1"><?php echo $ultimaComm ? cs_ago($ultimaComm['completed_at']) : '—'; ?></p></div>
        </div>
      </div>

      <?php
      // Tarjeta de cumplimiento (MOD-16)
      echo cs_integration_panel('CUMPLIMIENTO', 'scale', 'Cumplimiento RGPD / IDD', (function () use ($pdo, $cli, $id) {
          $h = '<div class="flex items-center justify-between mb-2"><span class="text-[12px] text-secondary">Consentimiento RGPD</span>'
             . ($cli['gdpr_consent']
                ? '<span class="inline-flex items-center gap-1 text-[11.5px] font-semibold text-emerald-600"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>Firmado ' . cs_date_es($cli['gdpr_consent_date']) . '</span>'
                : '<span class="inline-flex items-center gap-1 text-[11.5px] font-semibold text-red-500"><i data-lucide="circle-alert" class="w-3.5 h-3.5"></i>Pendiente</span>') . '</div>';
          $st = $pdo->prepare("SELECT doc_type, status FROM cs_compliance_docs WHERE client_id = ? AND status IN ('pendiente','caducado')");
          $st->execute([$id]);
          $pend = $st->fetchAll();
          if ($pend) {
              $h .= '<p class="text-[11px] font-semibold text-orange-600 mb-1">Documentos pendientes:</p><ul class="space-y-0.5">';
              foreach ($pend as $p) $h .= '<li class="text-[11.5px] text-secondary flex items-center gap-1"><i data-lucide="file-warning" class="w-3 h-3 text-orange-400"></i>' . s(cs_compliance_types()[$p['doc_type']] ?? $p['doc_type']) . ' (' . s($p['status']) . ')</li>';
              $h .= '</ul>';
          } else {
              $h .= '<p class="text-[11.5px] text-emerald-600 flex items-center gap-1"><i data-lucide="check" class="w-3 h-3"></i>Sin documentos pendientes.</p>';
          }
          return $h;
      })(), cs_url('cumplimiento', ['cli' => $id]));

      // Tarjeta del agente (MOD-14)
      echo cs_integration_panel('AGENTES', 'user-check', 'Agente asignado', (function () use ($agente) {
          if (!$agente) return '<p class="text-[12px] text-secondary">Sin agente asignado.</p>';
          $an = cs_agent_name($agente);
          $au = cs_url('agente_detalle', ['id' => (int)$agente['id']]);
          return '<div class="flex items-center gap-3">' . cs_avatar($an, 'w-10 h-10')
               . '<div class="flex-1"><a href="' . s($au) . '" hx-get="' . s($au) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[13px] font-semibold text-primary hover:text-indigo-600">' . s($an) . '</a>'
               . '<p class="text-[11.5px] text-secondary">' . s(cs_commission_profiles()[$agente['commission_profile']] ?? '') . ' · ' . s((string)$agente['email']) . '</p>'
               . '<p class="text-[11.5px] text-secondary">' . s((string)$agente['phone']) . '</p></div></div>';
      })());
      ?>

      <?php if ($cli['portal_access']): ?>
      <div class="bg-indigo-50 rounded-xl border border-indigo-200 p-3.5 flex items-center gap-2.5">
        <i data-lucide="globe" class="w-4 h-4 text-indigo-600 shrink-0"></i>
        <p class="text-[11.5px] text-indigo-800">Este asegurado tiene <strong>acceso al portal</strong>. Gestiónalo desde <a href="<?php echo s(cs_url('portal_gestion')); ?>" hx-get="<?php echo s(cs_url('portal_gestion')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="underline font-semibold">Portal Asegurado</a>.</p>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-cliente-detalle">
(function () {
  if (window.__csClienteDetalleInit) return;
  window.__csClienteDetalleInit = true;
  window.csCliDelete360 = function (id, name) {
    csConfirm('Se eliminará el asegurado <strong>' + name + '</strong> y dejará de aparecer en los listados. Podrás restaurarlo desde Ajustes → Papelera.', function () {
      csPost('router.php?view=correduria_clientes&action=cli_delete', { id: id }, function (j) {
        if (j && j.ok && window.htmx) htmx.ajax('GET', 'router.php?view=correduria_clientes', { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: '¿Eliminar asegurado?' });
  };
})();
</script>
