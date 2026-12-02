<?php
/**
 * MOD-03 · PÓLIZA — detalle completo.
 * Izquierda: datos, coberturas, cliente, notas, historial de cambios.
 * Derecha: paneles de integración (renovación, siniestros, facturación,
 * comisiones, documentos, tareas, tickets, comunicaciones) con
 * cs_integration_panel → placeholder elegante si el módulo está inactivo.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_polizas.php';
require_once __DIR__ . '/../includes/mod_renovaciones.php';

$flash = $module_action_result ?? null;
$id = (int)($_GET['id'] ?? 0);
$p  = cs_fetch('cs_polizas', $id);
if (!$p) { echo '<div class="p-4 text-red-600 text-sm">Póliza no encontrada (quizá está en la papelera).</div>'; return; }
cs_require('ver');

$coverages = json_decode((string)$p['coverages'], true) ?: [];
$cli = $p['client_id'] ? cs_fetch('cs_clients', (int)$p['client_id'], true) : null;
$backUrl = (string)($_GET['back'] ?? '') === 'cliente' && $p['client_id']
    ? cs_url('cliente_detalle', ['id' => (int)$p['client_id']])
    : cs_url('polizas');
$backLabel = str_contains($backUrl, 'cliente_detalle') ? 'Volver al asegurado' : 'Volver a pólizas';
?>
<?php echo cs_flash_toast($flash); echo cs_saved_toast(); ?>
<div data-module-root="correduria_seguros">
  <?php
  $hdrActions = '';
  if (cs_can('editar')) {
      $hdrActions .= '<div x-data="{open:false}" class="relative">
        <button type="button" @click="open=!open" @click.outside="open=false"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
          <i data-lucide="refresh-ccw" class="w-3.5 h-3.5"></i>Cambiar estado <i data-lucide="chevron-down" class="w-3 h-3"></i></button>
        <div x-show="open" x-cloak x-transition class="absolute right-0 mt-1 w-44 bg-white rounded-xl border border-slate-200 shadow-xl z-50 py-1">';
      foreach (cs_policy_statuses() as $k => $m) {
          if ($k === $p['status']) continue;
          $c = cs_color_classes($m['color']);
          $hdrActions .= '<button type="button" onclick="csPolStatus(' . $id . ', \'' . s($k) . '\', \'' . s($m['label']) . '\')"
              class="w-full flex items-center gap-2 px-3 py-1.5 text-left text-[12px] hover:bg-slate-50">
              <span class="w-2 h-2 rounded-full ' . $c['dot'] . '"></span>' . s($m['label']) . '</button>';
      }
      $hdrActions .= '</div></div>';
      $hdrActions .= cs_btn(cs_url('poliza_form', ['id' => $id]), 'pencil', 'Editar', 'secondary');
  }
  if (cs_can('duplicar')) $hdrActions .= '<button type="button" onclick="csPolDupDet(' . $id . ', \'' . s(addslashes($p['policy_number'])) . '\')"
      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
      <i data-lucide="copy" class="w-3.5 h-3.5"></i>Duplicar</button>';
  $hdrActions .= '<form method="POST" action="router.php?view=correduria_polizas&action=pol_pdf" target="_blank" class="inline">
      <input type="hidden" name="id" value="' . $id . '">
      <button class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-surface text-[12.5px] font-semibold text-primary hover:bg-slate-50">
      <i data-lucide="printer" class="w-3.5 h-3.5"></i>Generar PDF</button></form>';
  if (cs_can('eliminar')) $hdrActions .= '<button type="button" onclick="csPolDelDet(' . $id . ', \'' . s(addslashes($p['policy_number'])) . '\')"
      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 text-[12.5px] font-semibold text-red-600 hover:bg-red-100">
      <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>Eliminar</button>';

  echo cs_page_header(cs_type_icon($p['insurance_type']),
      s($p['policy_number']) . ' ' . cs_badge(cs_policy_statuses(), $p['status']),
      cs_type_label($p['insurance_type']) . ($p['insurance_ramo'] ? ' · ' . s($p['insurance_ramo']) : '') . ' · ' . s((string)$p['company_name_cache']),
      $hdrActions, $backUrl, $backLabel);
  ?>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <!-- Columna izquierda (2/3) -->
    <div class="xl:col-span-2 space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="file-text" class="w-4 h-4 text-indigo-500"></i>Datos de la póliza</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2">
          <?php
          $fields = [
              'Nº póliza' => $p['policy_number'],
              'Tipo' => cs_type_label($p['insurance_type']) . ($p['insurance_ramo'] ? ' — ' . $p['insurance_ramo'] : ''),
              'Compañía' => $p['company_name_cache'],
              'Agente' => $p['agent_name_cache'],
              'Fecha de inicio' => cs_date_es($p['start_date']),
              'Fecha de vencimiento' => cs_date_es($p['end_date']),
              'Prima anual' => cs_money($p['premium_annual']),
              'Cuota (' . (cs_frequencies()[$p['payment_frequency']]['label'] ?? $p['payment_frequency']) . ')' => cs_money($p['premium_amount']),
              'Forma de pago' => cs_payment_methods()[$p['payment_method']] ?? '—',
              'Capital asegurado' => cs_money($p['insured_capital']),
              'Franquicia' => cs_money($p['deductible']),
              'Beneficiario' => $p['beneficiary'] ?: '—',
              cs_pol_object_label((string)$p['insurance_type']) => $p['insured_object'] ?: '—',
              'Comisión' => $p['commission_rate'] !== null ? cs_pct($p['commission_rate']) : '— (estructura de compañía)',
              'Alerta de renovación' => (int)$p['renewal_alert_days'] . ' días antes',
              'Origen' => cs_pol_origins()[$p['origin']] ?? $p['origin'],
          ];
          foreach ($fields as $label => $value): ?>
          <div class="flex justify-between gap-3 border-b border-dotted border-slate-200 pb-1.5">
            <span class="text-[12px] text-secondary"><?php echo s($label); ?></span>
            <span class="text-[12.5px] font-medium text-primary text-right"><?php echo is_string($value) && str_contains($value, '<') ? $value : s((string)$value); ?></span>
          </div>
          <?php endforeach; ?>
        </div>

        <?php if ($p['end_date'] && $p['status'] === 'activa'): ?>
        <div class="mt-3 flex items-center gap-2">
          <span class="text-[11.5px] text-secondary">Vencimiento:</span><?php echo cs_countdown_chip($p['end_date']); ?>
        </div>
        <?php endif; ?>

        <p class="text-[11px] font-semibold text-slate-400 uppercase mt-4 mb-1.5">Coberturas contratadas</p>
        <?php if ($coverages): ?>
        <div class="flex flex-wrap gap-1.5">
          <?php foreach ($coverages as $c): ?>
          <span class="<?= htmlspecialchars(ui_badge_classes('success', 'soft', 'sm'), ENT_QUOTES) ?>">
            <i data-lucide="check" class="w-3 h-3"></i><?php echo s((string)$c); ?></span>
          <?php endforeach; ?>
        </div>
        <?php else: ?><p class="text-[12px] text-secondary">Sin coberturas detalladas.</p><?php endif; ?>

        <?php if ($p['notes']): ?>
        <p class="text-[11px] font-semibold text-slate-400 uppercase mt-4 mb-1">Notas</p>
        <p class="text-[12.5px] text-primary whitespace-pre-line bg-slate-50 rounded-lg p-3 border border-slate-100"><?php echo s($p['notes']); ?></p>
        <?php endif; ?>
      </div>

      <!-- Asegurado -->
      <?php echo cs_integration_panel('CLIENTES', 'user', 'Tomador / asegurado', (function () use ($cli, $p) {
          if (!$cli) return '<p class="text-[12px] text-secondary">' . s((string)$p['client_name_cache']) . ' (sin ficha vinculada)</p>';
          $cn = cs_client_name($cli);
          $cu = cs_url('cliente_detalle', ['id' => (int)$cli['id']]);
          return '<div class="flex items-center gap-3">' . cs_avatar($cn, 'w-10 h-10')
               . '<div class="flex-1"><a href="' . s($cu) . '" hx-get="' . s($cu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[13px] font-semibold text-primary hover:text-indigo-600">' . s($cn) . '</a>'
               . '<p class="text-[11.5px] text-secondary">NIF ' . s((string)$cli['nif']) . ' · ' . s((string)$cli['email']) . ' · ' . s((string)$cli['phone_mobile']) . '</p></div>'
               . '<a href="' . s($cu) . '" hx-get="' . s($cu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[12px] text-indigo-600 hover:underline shrink-0">Ver asegurado →</a></div>';
      })()); ?>

      <!-- Historial de cambios -->
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-bold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="history" class="w-4 h-4 text-indigo-500"></i>Historial de cambios</p>
        <?php
        $st = $pdo->prepare("SELECT * FROM cs_audit_log WHERE module = 'polizas' AND record_id = ? ORDER BY id DESC LIMIT 30");
        $st->execute([$id]);
        $audit = $st->fetchAll();
        $auditLabels = cs_pol_audit_fields();
        if (!$audit): ?><p class="text-[12px] text-secondary">Sin cambios registrados.</p><?php endif; ?>
        <div class="space-y-2">
          <?php foreach ($audit as $a): ?>
          <div class="flex items-start gap-2.5 text-[12px]">
            <i data-lucide="<?php echo $a['action'] === 'crear' ? 'plus-circle' : ($a['action'] === 'eliminar' ? 'trash-2' : ($a['action'] === 'cambiar_estado' ? 'refresh-ccw' : 'pencil')); ?>" class="w-3.5 h-3.5 text-indigo-400 mt-0.5 shrink-0"></i>
            <div class="flex-1">
              <span class="font-medium text-primary"><?php echo s(ucfirst(str_replace('_', ' ', $a['action']))); ?></span>
              <?php if ($a['field_name']): ?>
                <span class="text-secondary"> · <?php echo s($auditLabels[$a['field_name']] ?? $a['field_name']); ?>:</span>
                <span class="text-red-500 line-through"><?php echo s((string)mb_substr((string)$a['old_value'], 0, 60)); ?></span> →
                <span class="text-emerald-600 font-medium"><?php echo s((string)mb_substr((string)$a['new_value'], 0, 60)); ?></span>
              <?php endif; ?>
            </div>
            <span class="text-[10.5px] text-slate-400 shrink-0"><?php echo cs_datetime_es($a['created_at']); ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Columna derecha: integraciones -->
    <div class="space-y-4">
      <?php
      // ── Renovación (MOD-04) ──
      echo cs_integration_panel('RENOVACIONES', 'refresh-ccw', 'Renovación', (function () use ($pdo, $id, $p) {
          $st = $pdo->prepare('SELECT * FROM cs_renovaciones WHERE policy_id = ? ORDER BY id DESC LIMIT 1');
          $st->execute([$id]);
          $r = $st->fetch();
          if (!$r) {
              $days = cs_days_until($p['end_date']);
              return '<p class="text-[12px] text-secondary">Sin gestión de renovación abierta.'
                   . ($days !== null && $p['status'] === 'activa' ? ' Se abrirá automáticamente ' . (int)$p['renewal_alert_days'] . ' días antes del vencimiento.' : '') . '</p>';
          }
          $ru = cs_url('renovaciones', ['id' => (int)$r['id']]);
          $h = '<div class="flex items-center justify-between mb-1.5"><span class="text-[12px] text-secondary">Estado</span>' . cs_badge(cs_renewal_statuses(), $r['status']) . '</div>'
             . '<div class="flex items-center justify-between mb-1.5"><span class="text-[12px] text-secondary">Vencimiento</span>' . cs_countdown_chip($r['expiry_date']) . '</div>'
             . '<div class="flex items-center justify-between mb-1.5"><span class="text-[12px] text-secondary">Riesgo</span>' . cs_badge(cs_risk_levels(), $r['risk_level']) . '</div>';
          if ($r['new_premium'] !== null) {
              $h .= '<div class="flex items-center justify-between mb-1.5"><span class="text-[12px] text-secondary">Prima ofertada</span><span class="text-[12.5px] font-semibold">' . cs_money($r['new_premium']) . '</span></div>';
          }
          $h .= '<a href="' . s($ru) . '" hx-get="' . s($ru) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[12px] text-indigo-600 hover:underline">Gestionar renovación →</a>';
          return $h;
      })(), cs_url('renovaciones'));

      // ── Siniestros (MOD-06) ──
      echo cs_integration_panel('SINIESTROS', 'triangle-alert', 'Siniestros de la póliza', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT * FROM cs_siniestros WHERE policy_id = {$id} AND deleted_at IS NULL ORDER BY report_date DESC LIMIT 5")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin siniestros sobre esta póliza.</p>';
          $h = '<div class="divide-y divide-slate-100">';
          foreach ($rows as $sx) {
              $su = cs_url('siniestro_detalle', ['id' => (int)$sx['id']]);
              $h .= '<div class="py-2"><div class="flex items-center gap-2">'
                  . '<a href="' . s($su) . '" hx-get="' . s($su) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-mono text-[11.5px] font-semibold text-indigo-600 hover:underline">' . s($sx['claim_number']) . '</a>'
                  . cs_badge(cs_claim_statuses(), $sx['status']) . '</div>'
                  . '<p class="text-[11.5px] text-secondary truncate mt-0.5">' . s((string)mb_substr((string)$sx['description'], 0, 70)) . '</p></div>';
          }
          return $h . '</div>';
      })(), cs_url('siniestros', ['pol' => $id]));

      // ── Facturación (MOD-12) ──
      echo cs_integration_panel('FACTURACION', 'receipt', 'Recibos y facturas', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT * FROM cs_facturas WHERE policy_id = {$id} AND deleted_at IS NULL ORDER BY issue_date DESC LIMIT 5")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin recibos emitidos para esta póliza.</p>';
          $h = '<div class="divide-y divide-slate-100">';
          foreach ($rows as $f) {
              $fu = cs_url('factura_detalle', ['id' => (int)$f['id']]);
              $h .= '<div class="flex items-center gap-2 py-2">'
                  . '<a href="' . s($fu) . '" hx-get="' . s($fu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="font-mono text-[11.5px] font-semibold text-indigo-600 hover:underline">' . s($f['invoice_number']) . '</a>'
                  . '<span class="flex-1 text-right text-[12px] font-medium">' . cs_money($f['total']) . '</span>'
                  . cs_badge(cs_invoice_statuses(), $f['status']) . '</div>';
          }
          return $h . '</div>';
      })(), cs_url('facturacion', ['pol' => $id]));

      // ── Comisiones (MOD-07) ──
      echo cs_integration_panel('COMISIONES', 'euro', 'Comisiones generadas', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT * FROM cs_comisiones WHERE policy_id = {$id} ORDER BY period_year DESC, period_month DESC LIMIT 4")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Aún no hay comisiones calculadas.</p>';
          $h = '<table class="w-full text-[12px]"><tbody>';
          foreach ($rows as $c) {
              $h .= '<tr class="border-t border-slate-100 first:border-0">'
                  . '<td class="py-1.5 text-secondary">' . sprintf('%02d/%d', (int)$c['period_month'], (int)$c['period_year']) . '</td>'
                  . '<td class="text-right">' . ($c['commission_rate'] !== null ? cs_pct($c['commission_rate']) : 'fijo') . '</td>'
                  . '<td class="text-right font-semibold">' . cs_money($c['commission_amount']) . '</td>'
                  . '<td class="text-right">' . cs_badge(cs_commission_statuses(), $c['status']) . '</td></tr>';
          }
          return $h . '</tbody></table>';
      })(), cs_url('comisiones'));

      // ── Documentos (MOD-09) ──
      echo cs_integration_panel('DOCUMENTOS', 'folder-open', 'Documentos', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT d.*, f.original_name, f.size_kb FROM cs_documents d JOIN cs_files f ON f.id = d.file_id
                               WHERE d.policy_id = {$id} AND d.deleted_at IS NULL ORDER BY d.created_at DESC LIMIT 6")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin documentos vinculados.</p>';
          $h = '<div class="divide-y divide-slate-100">';
          foreach ($rows as $d) {
              $dt = cs_document_types()[$d['document_type']] ?? cs_document_types()['otro'];
              $h .= '<div class="flex items-center gap-2.5 py-2"><i data-lucide="' . $dt['icon'] . '" class="w-4 h-4 text-indigo-500 shrink-0"></i>'
                  . '<div class="flex-1 min-w-0"><p class="text-[12px] font-medium truncate">' . s($d['original_name']) . ' <span class="text-[10px] text-slate-400">v' . (int)$d['version'] . '</span></p>'
                  . '<p class="text-[10.5px] text-secondary">' . s($dt['label']) . '</p></div>'
                  . '<a href="router.php?view=correduria_documentos&action=doc_download&id=' . (int)$d['id'] . '" target="_blank" class="p-1.5 rounded-md text-secondary hover:text-indigo-600 hover:bg-indigo-50" title="Descargar"><i data-lucide="download" class="w-4 h-4"></i></a></div>';
          }
          return $h . '</div>';
      })(), cs_url('documentos', ['pol' => $id]));

      // ── Tareas (MOD-11) ──
      echo cs_integration_panel('CALENDARIO', 'check-square', 'Tareas', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT * FROM cs_tasks WHERE policy_id = {$id} AND status IN ('pendiente','en_progreso') ORDER BY due_date ASC LIMIT 5")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin tareas pendientes.</p>';
          $h = '<div class="space-y-1.5">';
          foreach ($rows as $t) {
              $h .= '<div class="flex items-center gap-2 p-2 rounded-lg border border-slate-100">'
                  . '<i data-lucide="' . s(cs_task_types()[$t['task_type']]['icon'] ?? 'circle-dot') . '" class="w-3.5 h-3.5 text-indigo-500 shrink-0"></i>'
                  . '<p class="flex-1 text-[12px] font-medium">' . s($t['title']) . '</p>'
                  . '<span class="text-[10.5px] text-secondary">' . cs_date_es($t['due_date']) . '</span>' . cs_badge(cs_priorities(), $t['priority']) . '</div>';
          }
          return $h . '</div>';
      })(), cs_url('tareas', ['pol' => $id]));

      // ── Tickets (MOD-17) ──
      echo cs_integration_panel('TICKETS', 'ticket', 'Tickets', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT * FROM cs_tickets WHERE policy_id = {$id} ORDER BY opened_at DESC LIMIT 4")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin tickets vinculados.</p>';
          $h = '<div class="divide-y divide-slate-100">';
          foreach ($rows as $t) {
              $tu = cs_url('ticket_detalle', ['id' => (int)$t['id']]);
              $h .= '<div class="flex items-center gap-2 py-2">'
                  . '<a href="' . s($tu) . '" hx-get="' . s($tu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex-1 text-[12px] font-medium hover:text-indigo-600 truncate">' . s($t['title']) . '</a>'
                  . cs_badge(cs_ticket_statuses(), $t['status']) . '</div>';
          }
          return $h . '</div>';
      })(), cs_url('tickets', ['pol' => $id]));

      // ── Última comunicación (MOD-10) ──
      echo cs_integration_panel('COMUNICACIONES', 'message-square', 'Última comunicación', (function () use ($pdo, $id) {
          $r = $pdo->query("SELECT * FROM cs_communications WHERE policy_id = {$id} ORDER BY COALESCE(completed_at, scheduled_at) DESC LIMIT 1")->fetch();
          if (!$r) return '<p class="text-[12px] text-secondary">Sin comunicaciones sobre esta póliza.</p>';
          $ch = cs_channels()[$r['channel']] ?? cs_channels()['otro'];
          return '<div class="flex items-start gap-2.5">'
               . '<i data-lucide="' . $ch['icon'] . '" class="w-4 h-4 text-indigo-500 mt-0.5 shrink-0"></i>'
               . '<div><p class="text-[12.5px] font-medium">' . s((string)($r['subject'] ?: $ch['label'])) . '</p>'
               . '<p class="text-[11.5px] text-secondary">' . s((string)($r['outcome'] ?: mb_substr((string)$r['body'], 0, 80))) . '</p>'
               . '<p class="text-[10.5px] text-slate-400 mt-0.5">' . cs_datetime_es($r['completed_at'] ?: $r['scheduled_at']) . ' · ' . cs_ago($r['completed_at'] ?: $r['scheduled_at']) . '</p></div></div>';
      })(), cs_url('comunicaciones', ['pol' => $id]));
      ?>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-poliza-detalle">
(function () {
  if (window.__csPolizaDetalleInit) return;
  window.__csPolizaDetalleInit = true;

  var CS_POL_CANCEL_OPTS = <?php
      $csCancelOpts = '';
      foreach (cs_cancel_reasons() as $csCk => $csCl) $csCancelOpts .= '<option value="' . s($csCk) . '">' . s($csCl) . '</option>';
      echo json_encode($csCancelOpts, JSON_UNESCAPED_UNICODE);
  ?>;
  var CS_POL_CANCEL_FIELD_CLASS = <?php echo json_encode(ui_field_classes('select', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;

  window.csPolStatus = function (id, status, label) {
    var msg = 'La póliza pasará al estado <strong>' + label + '</strong>.';
    if (status === 'cancelada') {
      window.__csPolCancelReason = 'precio';
      msg += '<span class="block text-[11px] font-semibold text-slate-500 mt-3 mb-1">Motivo de cancelación</span>' +
             '<select data-core-select onchange="window.__csPolCancelReason=this.value" class="' + CS_POL_CANCEL_FIELD_CLASS + '">' +
             CS_POL_CANCEL_OPTS + '</select>';
    }
    csConfirm(msg, function () {
      var data = { id: id, status: status };
      if (status === 'cancelada') data.cancel_reason = window.__csPolCancelReason || 'otro';
      csPost('router.php?view=correduria_polizas&action=pol_status', data, function (j) {
        if (j && j.ok) htmx.ajax('GET', 'router.php?view=correduria_poliza_detalle&id=' + id, { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: '¿Cambiar estado?', danger: status === 'cancelada', okLabel: 'Sí, cambiar' });
  };
  window.csPolDupDet = function (id, num) {
    csConfirm('Se creará una copia en borrador de la póliza <strong>' + num + '</strong>.', function () {
      csPost('router.php?view=correduria_polizas&action=pol_duplicate', { id: id }, function (j) {
        if (j && j.ok && j.id) htmx.ajax('GET', 'router.php?view=correduria_poliza_form&id=' + j.id, { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: 'Duplicar póliza', danger: false, okLabel: 'Sí, duplicar' });
  };
  window.csPolDelDet = function (id, num) {
    csConfirm('Se eliminará la póliza <strong>' + num + '</strong> (borrado suave, restaurable desde la papelera).', function () {
      csPost('router.php?view=correduria_polizas&action=pol_delete', { id: id }, function (j) {
        if (j && j.ok) htmx.ajax('GET', 'router.php?view=correduria_polizas', { target: '#main-content', swap: 'innerHTML' });
      });
    }, { title: '¿Eliminar póliza?' });
  };
})();
</script>
