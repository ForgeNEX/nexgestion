<?php
/**
 * MOD-13 · COMPAÑÍA — detalle con paneles de integración:
 * pólizas activas, comisiones del mes/año, siniestros abiertos, cotizaciones
 * recientes y estructura de comisiones (MOD-07).
 */
require_once __DIR__ . '/../includes/ui.php';

$flash = $module_action_result ?? null;
$id  = (int)($_GET['id'] ?? 0);
$cia = cs_fetch('cs_companies', $id);
if (!$cia) { echo '<div class="p-4 text-red-600 text-sm">Compañía no encontrada.</div>'; return; }
cs_require('ver');

$products = json_decode((string)$cia['products'], true) ?: [];
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros">
  <?php
  echo cs_page_header('building-2',
      s($cia['name']) . ' ' . ($cia['is_active'] ? cs_badge(['x' => ['label' => 'Activa', 'color' => 'emerald']], 'x') : cs_badge(['x' => ['label' => 'Inactiva', 'color' => 'slate']], 'x')),
      'CIF ' . s((string)$cia['cif']) . ' · ' . s((string)$cia['city']), '', cs_url('companias'), 'Volver a compañías');
  ?>
  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="info" class="w-3.5 h-3.5 text-indigo-500"></i>Datos de la compañía</p>
        <?php foreach (['Teléfono' => $cia['phone'], 'Email' => $cia['email'], 'Web' => $cia['website'], 'Dirección' => trim(($cia['address'] ?? '') . ' · ' . ($cia['city'] ?? ''), ' ·')] as $k => $v): ?>
        <div class="flex justify-between gap-3 border-b border-dotted border-slate-200 py-1.5">
          <span class="text-[12px] text-secondary"><?php echo s($k); ?></span>
          <span class="text-[12.5px] font-medium text-primary text-right break-all"><?php echo s((string)($v ?: '—')); ?></span>
        </div>
        <?php endforeach; ?>
        <p class="text-[11px] font-semibold text-slate-400 uppercase mt-3 mb-1.5">Delegado comercial</p>
        <div class="flex items-center gap-2.5">
          <?php echo cs_avatar((string)($cia['delegate_name'] ?: '—'), 'w-9 h-9'); ?>
          <div>
            <p class="text-[12.5px] font-semibold"><?php echo s((string)($cia['delegate_name'] ?: 'Sin delegado')); ?></p>
            <p class="text-[11.5px] text-secondary"><?php echo s((string)$cia['delegate_phone']); ?> · <?php echo s((string)$cia['delegate_email']); ?></p>
          </div>
        </div>
        <?php if ($products): ?>
        <p class="text-[11px] font-semibold text-slate-400 uppercase mt-3 mb-1.5">Productos</p>
        <div class="flex flex-wrap gap-1"><?php foreach ($products as $p) echo cs_type_chip($p); ?></div>
        <?php endif; ?>
        <?php if ($cia['payment_terms']): ?>
        <p class="text-[11px] font-semibold text-slate-400 uppercase mt-3 mb-1">Condiciones comerciales</p>
        <p class="text-[12px] text-primary bg-slate-50 rounded-lg p-2.5 border border-slate-100"><?php echo s($cia['payment_terms']); ?></p>
        <?php endif; ?>
      </div>

      <?php
      // Comisiones (MOD-07)
      echo cs_integration_panel('COMISIONES', 'euro', 'Comisiones', (function () use ($pdo, $id) {
          $m = (int)date('n'); $y = (int)date('Y');
          $mes = (float)$pdo->query("SELECT COALESCE(SUM(commission_amount),0) FROM cs_comisiones WHERE company_id = {$id} AND period_month = {$m} AND period_year = {$y}")->fetchColumn();
          $ano = (float)$pdo->query("SELECT COALESCE(SUM(commission_amount),0) FROM cs_comisiones WHERE company_id = {$id} AND period_year = {$y}")->fetchColumn();
          return '<div class="grid grid-cols-2 gap-2.5">
              <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Este mes</p><p class="text-lg font-bold text-indigo-600">' . cs_money($mes) . '</p></div>
              <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Año ' . $y . '</p><p class="text-lg font-bold text-emerald-600">' . cs_money($ano) . '</p></div></div>';
      })(), cs_url('comisiones', ['cia' => $id]));

      // Estructura de comisiones (MOD-07)
      echo cs_integration_panel('COMISIONES', 'percent', 'Estructura de comisiones', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT * FROM cs_commission_structures WHERE company_id = {$id} AND is_active = 1 ORDER BY insurance_type")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin estructura configurada. Se usa el % de cada póliza.</p>';
          $h = '<table class="w-full text-[12px]"><tbody>';
          foreach ($rows as $r) {
              $desc = $r['structure_type'] === 'porcentaje' ? cs_pct($r['rate']) : ($r['structure_type'] === 'fijo' ? cs_money($r['rate']) : 'Escalonado');
              $h .= '<tr class="border-t border-slate-100"><td class="py-1.5">' . cs_type_chip($r['insurance_type']) . '</td>'
                  . '<td class="text-right font-semibold">' . $desc . '</td>'
                  . '<td class="text-right text-[11px] text-secondary">' . ($r['payment_timing'] === 'al_cobrar' ? 'al cobrar' : 'al emitir') . '</td></tr>';
          }
          return $h . '</tbody></table>';
      })(), cs_url('comisiones', ['tab' => 'configuracion', 'cia' => $id]), 'Configurar');
      ?>
    </div>

    <div class="xl:col-span-2 space-y-4">
      <?php
      // Pólizas activas
      echo cs_integration_panel('POLIZAS', 'shield', 'Pólizas activas con esta compañía', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT * FROM cs_polizas WHERE company_id = {$id} AND deleted_at IS NULL AND status = 'activa' ORDER BY end_date ASC LIMIT 12")->fetchAll();
          $total = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE company_id = {$id} AND deleted_at IS NULL AND status = 'activa'")->fetchColumn();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin pólizas activas.</p>';
          $h = '<p class="text-[11.5px] text-secondary mb-2">' . $total . ' póliza(s) activa(s)</p><table class="w-full text-[12.5px]"><thead><tr class="text-left text-[10.5px] uppercase text-slate-400"><th class="py-1">Nº</th><th>Asegurado</th><th>Tipo</th><th>Vencimiento</th><th class="text-right">Prima</th><th></th></tr></thead><tbody>';
          foreach ($rows as $p) {
              $pu = cs_url('poliza_detalle', ['id' => (int)$p['id']]);
              $h .= '<tr class="border-t border-slate-100"><td class="py-1.5 font-semibold">' . s($p['policy_number']) . '</td>'
                  . '<td>' . s((string)$p['client_name_cache']) . '</td><td>' . cs_type_chip($p['insurance_type']) . '</td>'
                  . '<td>' . cs_date_es($p['end_date']) . '</td><td class="text-right font-medium">' . cs_money($p['premium_annual']) . '</td>'
                  . '<td class="text-right"><a href="' . s($pu) . '" hx-get="' . s($pu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 hover:underline">Ver →</a></td></tr>';
          }
          return $h . '</tbody></table>';
      })(), cs_url('polizas', ['cia' => $id]), 'Ver todas');

      // Siniestros abiertos
      echo cs_integration_panel('SINIESTROS', 'triangle-alert', 'Siniestros abiertos', (function () use ($pdo, $id) {
          $open = "'" . implode("','", cs_claim_open_states()) . "'";
          $rows = $pdo->query("SELECT s.* FROM cs_siniestros s JOIN cs_polizas p ON p.id = s.policy_id
                               WHERE p.company_id = {$id} AND s.deleted_at IS NULL AND s.status IN ({$open}) ORDER BY s.report_date DESC LIMIT 8")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin siniestros abiertos con esta compañía.</p>';
          $h = '<div class="divide-y divide-slate-100">';
          foreach ($rows as $sx) {
              $su = cs_url('siniestro_detalle', ['id' => (int)$sx['id']]);
              $h .= '<div class="flex items-center gap-2.5 py-2"><span class="font-mono text-[11px] text-slate-400">' . s($sx['claim_number']) . '</span>'
                  . '<a href="' . s($su) . '" hx-get="' . s($su) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex-1 text-[12.5px] font-medium hover:text-indigo-600 truncate">' . s((string)$sx['client_name_cache']) . ' · ' . s((string)mb_substr((string)$sx['description'], 0, 60)) . '…</a>'
                  . cs_badge(cs_claim_statuses(), $sx['status']) . '</div>';
          }
          return $h . '</div>';
      })(), cs_url('siniestros', ['cia' => $id]));

      // Cotizaciones recientes
      echo cs_integration_panel('COTIZACIONES', 'clipboard-list', 'Cotizaciones recientes con esta compañía', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT q.*, o.premium_annual AS opt_premium, o.is_recommended FROM cs_cotizacion_opciones o
                               JOIN cs_cotizaciones q ON q.id = o.cotizacion_id
                               WHERE o.company_id = {$id} AND q.deleted_at IS NULL ORDER BY q.created_at DESC LIMIT 6")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Esta compañía no aparece en cotizaciones recientes.</p>';
          $h = '<div class="divide-y divide-slate-100">';
          foreach ($rows as $qx) {
              $qu = cs_url('cotizacion_detalle', ['id' => (int)$qx['id']]);
              $h .= '<div class="flex items-center gap-2.5 py-2"><span class="font-mono text-[11px] text-slate-400">' . s($qx['quote_number']) . '</span>'
                  . '<a href="' . s($qu) . '" hx-get="' . s($qu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex-1 text-[12.5px] font-medium hover:text-indigo-600">' . s((string)$qx['client_name_cache']) . ' · ' . s(cs_type_label($qx['insurance_type'])) . '</a>'
                  . ($qx['is_recommended'] ? '<span class="text-[10px] font-bold text-amber-500">★ recomendada</span>' : '')
                  . '<span class="text-[12px] font-semibold">' . cs_money($qx['opt_premium']) . '</span>'
                  . cs_badge(cs_quote_statuses(), $qx['status']) . '</div>';
          }
          return $h . '</div>';
      })(), cs_url('cotizaciones', ['cia' => $id]));
      ?>
    </div>
  </div>
</div>
<?php echo cs_shared_js(); ?>
