<?php
/**
 * MOD-14 · AGENTE — detalle: datos profesionales + rendimiento (KPIs, objetivo)
 * + cartera + pólizas + pipeline + tareas pendientes + posición en ranking.
 */
require_once __DIR__ . '/../includes/ui.php';
require_once __DIR__ . '/../includes/mod_agentes.php';

$flash = $module_action_result ?? null;
$id = (int)($_GET['id'] ?? 0);
$ag = cs_fetch('cs_agents', $id);
if (!$ag) { echo '<div class="p-4 text-red-600 text-sm">Agente no encontrado.</div>'; return; }
cs_require('ver');

$an = cs_agent_name($ag);
$period = date('Y-m');
$ranking = cs_age_ranking($pdo, $period);
$pos = 0; $stats = null;
foreach ($ranking as $i => $r) if ((int)$r['id'] === $id) { $pos = $i + 1; $stats = $r; break; }
$stats = $stats ?: ['npol_total' => 0, 'npol_new' => 0, 'premium_new' => 0, 'renewal_rate' => null, 'commission' => 0];
$target = (float)($ag['monthly_target'] ?? 0);
$prog = $target > 0 ? min(100, round((float)$stats['premium_new'] / $target * 100)) : null;
?>
<?php echo cs_flash_toast($flash); ?>
<div data-module-root="correduria_seguros">
  <?php echo cs_page_header('user-check', s($an) . ' ' . cs_badge(cs_agent_statuses(), $ag['status']),
      s(cs_commission_profiles()[$ag['commission_profile']] ?? '') . ' · ' . s(cs_contract_types()[$ag['contract_type']] ?? ''),
      '', cs_url('agentes'), 'Volver a agentes'); ?>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <div class="space-y-4">
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <div class="flex items-center gap-3 mb-3"><?php echo cs_avatar($an, 'w-12 h-12'); ?>
          <div><p class="text-[14px] font-bold"><?php echo s($an); ?></p><p class="text-[11.5px] text-secondary"><?php echo s((string)$ag['email']); ?></p></div>
        </div>
        <?php foreach ([
            'Teléfono' => $ag['phone'], 'NIF' => $ag['nif'],
            'Fecha de alta' => cs_date_es($ag['hire_date']),
            'Licencia DGS' => $ag['license_number'],
            'Caducidad licencia' => cs_date_es($ag['license_expiry']),
            'Objetivo mensual' => cs_money($ag['monthly_target']),
        ] as $k => $v): ?>
        <div class="flex justify-between gap-3 border-b border-dotted border-slate-200 py-1.5">
          <span class="text-[12px] text-secondary"><?php echo s($k); ?></span>
          <span class="text-[12.5px] font-medium text-primary"><?php echo s((string)($v ?: '—')); ?></span>
        </div>
        <?php endforeach; ?>
        <?php $ld = cs_days_until($ag['license_expiry']); if ($ld !== null && $ld < 60): ?>
        <div class="mt-2.5 flex items-center gap-2 text-[11.5px] font-medium <?php echo $ld < 0 ? 'text-red-600 bg-red-50 border-red-200' : 'text-orange-600 bg-orange-50 border-orange-200'; ?> border rounded-lg px-2.5 py-2">
          <i data-lucide="triangle-alert" class="w-3.5 h-3.5"></i> La licencia DGS <?php echo $ld < 0 ? 'está caducada' : 'caduca en ' . $ld . ' días'; ?>.
        </div>
        <?php endif; ?>
      </div>

      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-2 flex items-center gap-1.5"><i data-lucide="trophy" class="w-3.5 h-3.5 text-amber-500"></i>Ranking del mes</p>
        <div class="flex items-center gap-3">
          <span class="text-3xl font-black <?php echo $pos === 1 ? 'text-amber-500' : 'text-indigo-600'; ?>">#<?php echo $pos ?: '—'; ?></span>
          <p class="text-[11.5px] text-secondary">de <?php echo count($ranking); ?> agentes por prima nueva generada en <?php echo date('m/Y'); ?>.
            <a href="<?php echo s(cs_url('agentes', ['tab' => 'ranking'])); ?>" hx-get="<?php echo s(cs_url('agentes', ['tab' => 'ranking'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="text-indigo-600 hover:underline">Ver ranking →</a></p>
        </div>
      </div>
    </div>

    <div class="xl:col-span-2 space-y-4">
      <!-- Rendimiento -->
      <div class="bg-surface rounded-xl border border-slate-200 p-4">
        <p class="text-[12px] font-semibold text-primary mb-3 flex items-center gap-1.5"><i data-lucide="gauge" class="w-3.5 h-3.5 text-indigo-500"></i>Rendimiento · <?php echo date('m/Y'); ?></p>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5 mb-3">
          <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Cartera activa</p><p class="text-lg font-bold text-indigo-600"><?php echo (int)$stats['npol_total']; ?></p></div>
          <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Nuevas este mes</p><p class="text-lg font-bold text-emerald-600"><?php echo (int)$stats['npol_new']; ?></p></div>
          <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Renovaciones</p><p class="text-lg font-bold text-purple-600"><?php echo $stats['renewal_rate'] !== null ? cs_pct($stats['renewal_rate'], 0) : '—'; ?></p></div>
          <div class="bg-slate-50 rounded-lg p-2.5"><p class="text-[10.5px] text-secondary">Comisiones mes</p><p class="text-lg font-bold text-orange-500"><?php echo cs_money($stats['commission']); ?></p></div>
        </div>
        <?php if ($prog !== null): ?>
        <div class="flex items-center justify-between text-[11px] text-secondary mb-1">
          <span>Progreso del objetivo (<?php echo cs_money($stats['premium_new']); ?> de <?php echo cs_money($target); ?> en prima nueva)</span>
          <span class="font-bold <?php echo $prog >= 100 ? 'text-emerald-600' : 'text-primary'; ?>"><?php echo $prog; ?>%</span>
        </div>
        <div class="h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full <?php echo $prog >= 100 ? 'bg-emerald-500' : ($prog >= 50 ? 'bg-indigo-500' : 'bg-orange-400'); ?>" style="width:<?php echo $prog; ?>%"></div></div>
        <?php endif; ?>
      </div>

      <?php
      // Mi cartera (asegurados)
      echo cs_integration_panel('CLIENTES', 'users', 'Mi cartera de asegurados', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT * FROM cs_clients WHERE agent_id = {$id} AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 8")->fetchAll();
          $n = (int)$pdo->query("SELECT COUNT(*) FROM cs_clients WHERE agent_id = {$id} AND deleted_at IS NULL")->fetchColumn();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin asegurados asignados.</p>';
          $h = '<p class="text-[11.5px] text-secondary mb-2">' . $n . ' asegurado(s) asignados</p><div class="divide-y divide-slate-100">';
          foreach ($rows as $c) {
              $cn = cs_client_name($c);
              $cu = cs_url('cliente_detalle', ['id' => (int)$c['id']]);
              $h .= '<div class="flex items-center gap-2.5 py-1.5">' . cs_avatar($cn, 'w-6 h-6')
                  . '<a href="' . s($cu) . '" hx-get="' . s($cu) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex-1 text-[12.5px] font-medium hover:text-indigo-600">' . s($cn) . '</a>'
                  . cs_badge(cs_client_statuses(), $c['status']) . '</div>';
          }
          return $h . '</div>';
      })(), cs_url('clientes', ['ag' => $id]), 'Ver todos');

      // Pipeline
      echo cs_integration_panel('PROSPECTOS', 'trending-up', 'Pipeline comercial', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT stage, COUNT(*) n, COALESCE(SUM(estimated_premium),0) v FROM cs_prospectos
                               WHERE agent_id = {$id} AND deleted_at IS NULL AND stage NOT IN ('ganado','perdido') GROUP BY stage")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin prospectos vivos asignados.</p>';
          $h = '<div class="space-y-1.5">';
          foreach (cs_prospect_stages() as $k => $m) {
              foreach ($rows as $r) if ($r['stage'] === $k) {
                  $c = cs_color_classes($m['color']);
                  $h .= '<div class="flex items-center justify-between text-[12px] p-2 rounded-lg bg-slate-50">'
                      . '<span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full ' . $c['dot'] . '"></span>' . s($m['label']) . '</span>'
                      . '<span class="font-semibold">' . (int)$r['n'] . ' · ' . cs_money($r['v']) . '</span></div>';
              }
          }
          return $h . '</div>';
      })(), cs_url('prospectos', ['ag' => $id]), 'Ver pipeline');

      // Tareas pendientes
      echo cs_integration_panel('CALENDARIO', 'check-square', 'Tareas pendientes', (function () use ($pdo, $id) {
          $rows = $pdo->query("SELECT * FROM cs_tasks WHERE assigned_to = {$id} AND status IN ('pendiente','en_progreso') ORDER BY due_date ASC LIMIT 8")->fetchAll();
          if (!$rows) return '<p class="text-[12px] text-secondary">Sin tareas pendientes. 🎉</p>';
          $h = '<div class="space-y-1.5">';
          foreach ($rows as $t) {
              $overdue = $t['due_date'] && $t['due_date'] < date('Y-m-d');
              $h .= '<div class="flex items-center gap-2.5 p-2 rounded-lg border border-slate-100"><i data-lucide="' . s(cs_task_types()[$t['task_type']]['icon'] ?? 'circle-dot') . '" class="w-3.5 h-3.5 text-indigo-500 shrink-0"></i>'
                  . '<p class="flex-1 text-[12.5px] font-medium">' . s($t['title']) . '</p>'
                  . '<span class="text-[11px] ' . ($overdue ? 'text-red-600 font-bold' : 'text-secondary') . '">' . cs_date_es($t['due_date']) . '</span>'
                  . cs_badge(cs_priorities(), $t['priority']) . '</div>';
          }
          return $h . '</div>';
      })(), cs_url('tareas', ['ag' => $id]));
      ?>
    </div>
  </div>
</div>
<?php echo cs_shared_js(); ?>
