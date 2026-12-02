<?php
/**
 * CORREDURÍA · Panel «Pólizas y siniestros» en la ficha de cliente del core
 * (mount client.profile.panels). El core inyecta $module_mount_client_id.
 */
require_once __DIR__ . '/../includes/ui.php';

$targetClientId = isset($module_mount_client_id) ? (int)$module_mount_client_id : (int)($_GET['client_id'] ?? 0);

$cli = null; $polizas = []; $nActivas = 0; $primaTotal = 0.0; $sinAbiertos = 0; $portal = null;
if ($targetClientId > 0) {
    try {
        $cli = cs_fetch('cs_clients', $targetClientId);
        if ($cli) {
            $st = $pdo->prepare("SELECT * FROM cs_polizas WHERE client_id = ? AND deleted_at IS NULL
                                 ORDER BY status = 'activa' DESC, end_date ASC LIMIT 5");
            $st->execute([$targetClientId]);
            $polizas = $st->fetchAll();

            $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(premium_annual),0) FROM cs_polizas
                                 WHERE client_id = ? AND deleted_at IS NULL AND status = 'activa'");
            $st->execute([$targetClientId]);
            [$nActivas, $primaTotal] = array_values($st->fetch(PDO::FETCH_NUM) ?: [0, 0]);

            $open = "'" . implode("','", cs_claim_open_states()) . "'";
            $st = $pdo->prepare("SELECT COUNT(*) FROM cs_siniestros WHERE client_id = ? AND deleted_at IS NULL AND status IN ({$open})");
            $st->execute([$targetClientId]);
            $sinAbiertos = (int)$st->fetchColumn();

            $st = $pdo->prepare('SELECT * FROM cs_portal_users WHERE client_id = ?');
            $st->execute([$targetClientId]);
            $portal = $st->fetch() ?: null;
        }
    } catch (Throwable $e) {
        $cli = null;
    }
}
?>
<section data-module-root="correduria_seguros" class="bg-surface rounded-xl border border-slate-200 p-4 space-y-3">
  <div class="flex items-center justify-between gap-3">
    <h3 class="text-[13px] font-semibold text-primary flex items-center gap-1.5">
      <i data-lucide="shield" class="w-4 h-4 text-indigo-500"></i>Pólizas y siniestros
    </h3>
    <?php if ($cli): ?>
    <a href="<?php echo s(cs_url('cliente_detalle', ['id' => $targetClientId])); ?>"
       hx-get="<?php echo s(cs_url('cliente_detalle', ['id' => $targetClientId])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="text-[11px] text-indigo-600 hover:underline">Ficha 360° →</a>
    <?php endif; ?>
  </div>

  <?php if ($targetClientId <= 0): ?>
  <p class="text-[12px] text-secondary">No hay cliente seleccionado.</p>
  <?php elseif (!$cli): ?>
  <p class="text-[12px] text-secondary">Este cliente no está en la cartera de la correduría.</p>
  <?php else: ?>

  <div class="grid grid-cols-3 gap-2">
    <a href="<?php echo s(cs_url('polizas', ['cli' => $targetClientId])); ?>"
       hx-get="<?php echo s(cs_url('polizas', ['cli' => $targetClientId])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="rounded-lg border border-slate-200 bg-slate-50/60 px-2.5 py-2 hover:border-indigo-300 transition-colors">
      <p class="text-[10px] uppercase tracking-wide text-secondary">Pólizas activas</p>
      <p class="text-lg font-bold text-indigo-600"><?php echo (int)$nActivas; ?></p>
      <p class="text-[10.5px] text-secondary"><?php echo s(cs_money($primaTotal)); ?>/año</p>
    </a>
    <a href="<?php echo s(cs_url('siniestros', ['cli' => $targetClientId])); ?>"
       hx-get="<?php echo s(cs_url('siniestros', ['cli' => $targetClientId])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="rounded-lg border border-slate-200 bg-slate-50/60 px-2.5 py-2 hover:border-indigo-300 transition-colors">
      <p class="text-[10px] uppercase tracking-wide text-secondary">Siniestros abiertos</p>
      <p class="text-lg font-bold <?php echo $sinAbiertos > 0 ? 'text-orange-600' : 'text-emerald-600'; ?>"><?php echo $sinAbiertos; ?></p>
      <p class="text-[10.5px] text-secondary"><?php echo $sinAbiertos > 0 ? 'en gestión' : 'sin incidencias'; ?></p>
    </a>
    <a href="<?php echo s(cs_url('portal_gestion', ['q' => (string)($cli['email'] ?: cs_client_name($cli))])); ?>"
       hx-get="<?php echo s(cs_url('portal_gestion', ['q' => (string)($cli['email'] ?: cs_client_name($cli))])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="rounded-lg border border-slate-200 bg-slate-50/60 px-2.5 py-2 hover:border-indigo-300 transition-colors">
      <p class="text-[10px] uppercase tracking-wide text-secondary">Portal cliente</p>
      <p class="mt-1"><?php echo $portal
          ? cs_badge(cs_portal_statuses(), (string)$portal['status'])
          : cs_badge(['sin' => ['label' => 'Sin invitar', 'color' => 'slate']], 'sin'); ?></p>
      <p class="text-[10.5px] text-secondary mt-0.5"><?php echo $portal && $portal['last_login'] ? 'acceso ' . s(cs_ago($portal['last_login'])) : '—'; ?></p>
    </a>
  </div>

  <?php if (!$polizas): ?>
  <p class="text-[12px] text-secondary">Este cliente no tiene pólizas registradas.</p>
  <?php else: ?>
  <div>
    <?php foreach ($polizas as $p):
        $pUrl = cs_url('poliza_detalle', ['id' => (int)$p['id']]); ?>
    <a href="<?php echo s($pUrl); ?>" hx-get="<?php echo s($pUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
       class="flex items-center justify-between gap-2 py-1.5 border-b border-slate-100 last:border-0 hover:bg-slate-50 rounded px-1 -mx-1">
      <span class="flex items-center gap-2 text-[12px] font-medium text-primary min-w-0">
        <i data-lucide="<?php echo s(cs_type_icon($p['insurance_type'])); ?>" class="w-3.5 h-3.5 text-indigo-500 shrink-0"></i>
        <span class="truncate"><?php echo s((string)$p['policy_number']); ?></span>
      </span>
      <span class="flex items-center gap-2 shrink-0">
        <span class="text-[11px] text-secondary"><?php echo s(cs_date_es($p['end_date'])); ?></span>
        <?php echo cs_badge(cs_policy_statuses(), $p['status']); ?>
      </span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php endif; ?>
</section>
