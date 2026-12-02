<?php
/**
 * MOD-01 · PANEL — cuadro de mando de la correduría.
 * KPIs clicables (con auto-refresh vía dashboard_data), gráficos de cartera
 * (reutiliza cs_report_build), listas de alertas (renovaciones próximas,
 * siniestros abiertos, tareas del día), paneles de integración condicionados a
 * cs_module_active y actividad reciente. Export a PDF con dashboard_pdf.
 * Ámbito por rol: el agente ve solo su cartera (cs_scope_sql).
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_informes.php';

$sc = cs_role() === 'agente' ? ' AND agent_id = ' . cs_agent_id() : '';

$clientesActivos = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients WHERE deleted_at IS NULL AND status = 'activo'{$sc}")->fetchColumn();
$polActivas      = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$sc}")->fetchColumn();
$primaCartera    = (float)$pdo->query("SELECT COALESCE(SUM(premium_annual),0) FROM cs_polizas WHERE deleted_at IS NULL AND status = 'activa'{$sc}")->fetchColumn();
$comPend         = (float)$pdo->query("SELECT COALESCE(SUM(commission_amount),0) FROM cs_comisiones WHERE status = 'pendiente'{$sc}")->fetchColumn();
$openStates      = "'" . implode("','", cs_claim_open_states()) . "'";
$sinAbiertos     = (int)$pdo->query("SELECT COUNT(*) FROM cs_siniestros WHERE deleted_at IS NULL AND status IN ({$openStates}){$sc}")->fetchColumn();
$renProximas     = (int)$pdo->query("SELECT COUNT(*) FROM cs_renovaciones WHERE status IN ('pendiente','contactado','en_negociacion') AND expiry_date IS NOT NULL AND date(expiry_date) BETWEEN CURRENT_DATE AND '" . date('Y-m-d', strtotime('+30 days')) . "'{$sc}")->fetchColumn();

$hour = (int)date('H');
$saludo = $hour < 12 ? 'Buenos días' : ($hour < 20 ? 'Buenas tardes' : 'Buenas noches');
?>
<div data-module-root="correduria_seguros" id="cs-dashboard">
  <?php
  $actions = cs_btn(cs_url('dashboard'), 'refresh-ccw', 'Actualizar', 'secondary');
  if (cs_can('exportar')) {
      $actions .= '<form method="POST" action="router.php?view=correduria_dashboard&action=dashboard_pdf" target="_blank" class="inline">
        <button class="' . htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) . '">
          <i data-lucide="file-text" class="w-3.5 h-3.5"></i> Informe PDF</button></form>';
  }
  echo cs_page_header('layout-dashboard', $saludo . ', ' . s((string)($_SESSION['user_name'] ?? 'Admin')),
      'Resumen de actividad de la correduría · ' . date('d/m/Y'), $actions);

  $coreKpis = [
      ['id' => 'clientes', 'label' => 'Asegurados activos', 'value' => (string)$clientesActivos, 'tone' => 'neutral', 'href' => cs_url('clientes'), 'hx' => ['get' => cs_url('clientes'), 'target' => '#main-content', 'swap' => 'innerHTML', 'pushUrl' => 'true']],
      ['id' => 'polizas', 'label' => 'Pólizas en cartera', 'value' => (string)$polActivas, 'tone' => 'neutral', 'href' => cs_url('polizas'), 'hx' => ['get' => cs_url('polizas'), 'target' => '#main-content', 'swap' => 'innerHTML', 'pushUrl' => 'true']],
      ['id' => 'prima', 'label' => 'Prima en cartera', 'value' => cs_money($primaCartera), 'hint' => 'Prima anual vigente', 'tone' => 'neutral', 'href' => cs_url('polizas'), 'hx' => ['get' => cs_url('polizas'), 'target' => '#main-content', 'swap' => 'innerHTML', 'pushUrl' => 'true']],
      ['id' => 'comisiones', 'label' => 'Comisiones pendientes', 'value' => cs_money($comPend), 'tone' => 'warning', 'href' => cs_url('comisiones', ['st' => 'pendiente']), 'hx' => ['get' => cs_url('comisiones', ['st' => 'pendiente']), 'target' => '#main-content', 'swap' => 'innerHTML', 'pushUrl' => 'true']],
      ['id' => 'siniestros', 'label' => 'Siniestros abiertos', 'value' => (string)$sinAbiertos, 'tone' => 'warning', 'href' => cs_url('siniestros'), 'hx' => ['get' => cs_url('siniestros'), 'target' => '#main-content', 'swap' => 'innerHTML', 'pushUrl' => 'true']],
      ['id' => 'renovaciones', 'label' => 'Renovaciones ≤ 30 días', 'value' => (string)$renProximas, 'tone' => 'warning', 'href' => cs_url('renovaciones'), 'hx' => ['get' => cs_url('renovaciones'), 'target' => '#main-content', 'swap' => 'innerHTML', 'pushUrl' => 'true']],
  ];
  ?>
  <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-4">
    <?php foreach ($coreKpis as $coreKpiCard): ?>
      <?php $coreKpiCard['surface'] = true; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
    <?php endforeach; ?>
  </div>

  <?php

  // ── Gráficos de cartera (reutiliza los constructores de Informes) ──
  $chartCartera = cs_report_build($pdo, 'evolucion_cartera', date('Y-01-01'), date('Y-m-d'))['charts'][0]['config'] ?? null;
  $chartRamo    = cs_report_build($pdo, 'produccion_ramo', date('Y-01-01'), date('Y-m-d'))['charts'][0]['config'] ?? null;
  ?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 p-4">
      <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="line-chart" class="w-3.5 h-3.5 text-tertiary"></i> Evolución de la cartera (24 meses)</p>
      <?php if ($chartCartera): ?><div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($chartCartera, JSON_UNESCAPED_UNICODE)); ?>" style="min-height:260px"></div><?php endif; ?>
    </div>
    <div class="bg-surface rounded-xl border border-secondary/10 p-4">
      <p class="text-[12.5px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="chart-pie" class="w-3.5 h-3.5 text-tertiary"></i> Cartera por ramo</p>
      <?php if ($chartRamo): ?><div data-crm-chart="echarts" data-chart-config="<?php echo s(json_encode($chartRamo, JSON_UNESCAPED_UNICODE)); ?>" style="min-height:280px"></div><?php endif; ?>
    </div>
  </div>

  <?php
  // ── Listas de alertas ──
  $ren = $pdo->query("SELECT * FROM cs_renovaciones WHERE status IN ('pendiente','contactado','en_negociacion') AND expiry_date IS NOT NULL{$sc} ORDER BY date(expiry_date) ASC LIMIT 6")->fetchAll();
  $sin = $pdo->query("SELECT * FROM cs_siniestros WHERE deleted_at IS NULL AND status IN ({$openStates}){$sc}
                      ORDER BY CASE priority WHEN 'urgente' THEN 0 WHEN 'alta' THEN 1 WHEN 'media' THEN 2 ELSE 3 END, date(report_date) DESC LIMIT 6")->fetchAll();
  $scTask = cs_role() === 'agente' ? ' AND assigned_to = ' . cs_agent_id() : '';
  $tareas = $pdo->query("SELECT * FROM cs_tasks WHERE status IN ('pendiente','en_progreso') AND due_date IS NOT NULL AND date(due_date) <= '" . date('Y-m-d', strtotime('+1 days')) . "'{$scTask} ORDER BY date(due_date) ASC, due_time ASC LIMIT 6")->fetchAll();
  ?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <!-- Renovaciones próximas -->
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/20">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="refresh-ccw" class="w-3.5 h-3.5 text-tertiary"></i> Próximas renovaciones</p>
        <a href="<?php echo s(cs_url('renovaciones')); ?>" hx-get="<?php echo s(cs_url('renovaciones')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[11px] text-tertiary hover:underline">Ver todas →</a>
      </div>
      <div class="divide-y divide-secondary/10">
        <?php if (!$ren): ?><p class="px-3.5 py-6 text-center text-[12px] text-secondary">Sin renovaciones próximas.</p><?php endif; ?>
        <?php foreach ($ren as $r): ?>
        <a href="<?php echo s(cs_url('renovaciones')); ?>" hx-get="<?php echo s(cs_url('renovaciones')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="flex items-center justify-between gap-2 px-3.5 py-2.5 hover:bg-tertiary/5 transition-colors">
          <div class="min-w-0">
            <p class="text-[12.5px] font-semibold text-primary truncate"><?php echo s((string)($r['client_name_cache'] ?: '—')); ?></p>
            <p class="text-[11px] text-secondary truncate"><?php echo s((string)($r['policy_number_cache'] ?: '')); ?> · <?php echo s(cs_type_label($r['insurance_type_cache'])); ?></p>
          </div>
          <?php echo cs_countdown_chip($r['expiry_date']); ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Siniestros abiertos -->
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/20">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="triangle-alert" class="w-3.5 h-3.5 text-tertiary"></i> Siniestros abiertos</p>
        <a href="<?php echo s(cs_url('siniestros')); ?>" hx-get="<?php echo s(cs_url('siniestros')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[11px] text-tertiary hover:underline">Ver todos →</a>
      </div>
      <div class="divide-y divide-secondary/10">
        <?php if (!$sin): ?><p class="px-3.5 py-6 text-center text-[12px] text-secondary">No hay siniestros abiertos.</p><?php endif; ?>
        <?php foreach ($sin as $s): $u = cs_url('siniestro_detalle', ['id' => (int)$s['id']]); ?>
        <a href="<?php echo s($u); ?>" hx-get="<?php echo s($u); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="flex items-center justify-between gap-2 px-3.5 py-2.5 hover:bg-tertiary/5 transition-colors">
          <div class="min-w-0">
            <p class="text-[12.5px] font-semibold text-primary truncate"><?php echo s((string)($s['claim_number'] ?? '')); ?> · <?php echo s((string)($s['client_name_cache'] ?: '—')); ?></p>
            <p class="text-[11px] text-secondary truncate"><?php echo s(cs_type_label($s['type'])); ?> · <?php echo cs_date_es($s['report_date']); ?></p>
          </div>
          <?php echo cs_badge(cs_claim_statuses(), $s['status']); ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Tareas del día -->
    <div class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-secondary/10 bg-neutral/20">
        <p class="text-[12px] font-semibold text-primary flex items-center gap-1.5"><i data-lucide="check-square" class="w-3.5 h-3.5 text-tertiary"></i> Tareas para hoy</p>
        <a href="<?php echo s(cs_url('tareas')); ?>" hx-get="<?php echo s(cs_url('tareas')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-[11px] text-tertiary hover:underline">Ver todas →</a>
      </div>
      <div class="divide-y divide-secondary/10">
        <?php if (!$tareas): ?><p class="px-3.5 py-6 text-center text-[12px] text-secondary">Sin tareas pendientes para hoy.</p><?php endif; ?>
        <?php foreach ($tareas as $t): $overdue = $t['due_date'] && strtotime($t['due_date']) < strtotime(date('Y-m-d')); ?>
        <a href="<?php echo s(cs_url('tareas')); ?>" hx-get="<?php echo s(cs_url('tareas')); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
           class="flex items-center justify-between gap-2 px-3.5 py-2.5 hover:bg-tertiary/5 transition-colors">
          <div class="min-w-0 flex items-center gap-2">
            <i data-lucide="<?php echo s(cs_task_types()[$t['task_type']]['icon'] ?? 'circle-dot'); ?>" class="w-3.5 h-3.5 text-secondary shrink-0"></i>
            <div class="min-w-0">
              <p class="text-[12.5px] font-semibold text-primary truncate"><?php echo s((string)$t['title']); ?></p>
              <p data-ds-accent="<?php echo $overdue ? 'danger' : 'neutral'; ?>" data-ds-accent-role="text" class="text-[11px] <?php echo $overdue ? 'font-semibold' : ''; ?>"><?php echo $overdue ? 'Atrasada · ' : ''; ?><?php echo cs_date_es($t['due_date']); ?><?php echo $t['due_time'] ? ' ' . s(substr((string)$t['due_time'], 0, 5)) : ''; ?></p>
            </div>
          </div>
          <?php echo cs_badge(cs_priorities(), $t['priority']); ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <?php
  // ── Paneles de integración (condicionados a módulo activo) + actividad ──
  $facHtml = '';
  if (cs_module_active('FACTURACION')) {
      $fp = $pdo->query("SELECT COUNT(*) n, COALESCE(SUM(total),0) t FROM cs_facturas WHERE deleted_at IS NULL AND status IN ('pendiente','vencida','fraccionada')")->fetch();
      $fv = (int)$pdo->query("SELECT COUNT(*) FROM cs_facturas WHERE deleted_at IS NULL AND status = 'vencida'")->fetchColumn();
      $facHtml = '<div class="flex items-baseline justify-between mb-1"><span data-ds-accent="warning" data-ds-accent-role="value" class="text-2xl font-bold">' . cs_money($fp['t']) . '</span>'
               . '<span class="text-[11px] text-secondary">' . (int)$fp['n'] . ' recibos</span></div>'
               . '<p class="text-[11.5px] text-secondary">' . $fv . ' vencidos · pendientes de cobro</p>';
  }
  $proHtml = '';
  if (cs_module_active('PROSPECTOS')) {
      $forecast = (float)$pdo->query("SELECT COALESCE(SUM(estimated_premium * probability / 100.0),0) FROM cs_prospectos WHERE deleted_at IS NULL AND stage NOT IN ('ganado','perdido')")->fetchColumn();
      $nlead = (int)$pdo->query("SELECT COUNT(*) FROM cs_prospectos WHERE deleted_at IS NULL AND stage NOT IN ('ganado','perdido')")->fetchColumn();
      $proHtml = '<div class="flex items-baseline justify-between mb-1"><span data-ds-accent="primary" data-ds-accent-role="value" class="text-2xl font-bold">' . cs_money($forecast) . '</span>'
               . '<span class="text-[11px] text-secondary">' . $nlead . ' oportunidades</span></div>'
               . '<p class="text-[11.5px] text-secondary">Forecast ponderado del pipeline</p>';
  }
  $audit = $pdo->query("SELECT * FROM cs_audit_log ORDER BY id DESC LIMIT 8")->fetchAll();
  ?>
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="space-y-4">
      <?php echo cs_integration_panel('FACTURACION', 'receipt', 'Facturación pendiente', $facHtml, cs_url('facturacion'), 'Ir a facturación'); ?>
      <?php echo cs_integration_panel('PROSPECTOS', 'trending-up', 'Pipeline comercial', $proHtml, cs_url('prospectos'), 'Ir al pipeline'); ?>
    </div>
    <div class="lg:col-span-2 bg-surface rounded-xl border border-secondary/10 overflow-hidden">
      <p class="px-3.5 py-2.5 text-[12px] font-semibold text-primary border-b border-secondary/10 bg-neutral/20 flex items-center gap-1.5"><i data-lucide="history" class="w-3.5 h-3.5 text-secondary"></i> Actividad reciente</p>
      <div class="divide-y divide-secondary/10">
        <?php if (!$audit): ?><p class="px-3.5 py-6 text-center text-[12px] text-secondary">Sin actividad registrada.</p><?php endif; ?>
        <?php foreach ($audit as $a): ?>
        <div class="flex items-center justify-between gap-2 px-3.5 py-2">
          <p class="text-[12px] text-primary truncate">
            <span class="font-semibold capitalize"><?php echo s((string)$a['action']); ?></span>
            <span class="text-secondary">en <?php echo s((string)$a['module']); ?><?php echo $a['field_name'] ? ' · ' . s((string)$a['field_name']) : ''; ?> (#<?php echo (int)$a['record_id']; ?>)</span>
          </p>
          <span class="text-[11px] text-secondary shrink-0"><?php echo s(cs_ago($a['created_at'])); ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php echo cs_shared_js(); ?>
<script data-fragment-script="cs-dashboard">
(function () {
  if (window.__csDashInit) { if (window.__csDashStart) window.__csDashStart(); return; }
  window.__csDashInit = true;
  var timer = null;
  function refresh() {
    if (!document.getElementById('cs-dashboard')) { clearInterval(timer); timer = null; return; }
    fetch('router.php?view=correduria_dashboard&action=dashboard_data', { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok || !j.kpis) return;
        Object.keys(j.kpis).forEach(function (k) {
          var el = document.querySelector('[data-core-kpi-card-id="' + k + '"] [data-core-kpi-card-region="value"]');
          if (el) el.textContent = j.kpis[k];
        });
      }).catch(function () {});
  }
  window.__csDashStart = function () { if (timer) clearInterval(timer); timer = setInterval(refresh, 60000); };
  window.__csDashStart();
})();
</script>
