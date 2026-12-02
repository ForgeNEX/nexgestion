<?php
/**
 * Huerta ERP · mount dashboard.widgets «Técnicos · Hoy» (tamaño small): órdenes de hoy
 * cerradas/total, técnicos fichados en el fichador del core y enlace a Control (tec_control).
 * Autodefensivo: sin esquema instalado muestra el widget vacío.
 */
require_once __DIR__ . '/../includes/tec_lib.php';
require_once __DIR__ . '/../includes/tec_fichador.php';

$tecW = ['total' => 0, 'cerradas' => 0, 'tecnicos' => 0, 'fichados' => 0, 'pausa' => 0, 'ok' => false];
try {
    $tecWPdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
    if ($tecWPdo instanceof PDO && tec_schema_ready($tecWPdo)) {
        $tecWHoy = tec_today();
        $tecWSt = $tecWPdo->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN estado IN ('realizado','certificada','ausente','cancelada') THEN 1 ELSE 0 END) AS cerradas FROM tec_ordenes WHERE fecha = :f");
        $tecWSt->execute([':f' => $tecWHoy]);
        $tecWR = $tecWSt->fetch(PDO::FETCH_ASSOC) ?: [];
        $tecW['total'] = (int) ($tecWR['total'] ?? 0);
        $tecW['cerradas'] = (int) ($tecWR['cerradas'] ?? 0);
        $tecWUsers = [];
        foreach (tec_tecnicos($tecWPdo) as $tecWT) {
            $tecW['tecnicos']++;
            if ((int) $tecWT['user_id'] > 0) {
                $tecWUsers[] = (int) $tecWT['user_id'];
            }
        }
        foreach (tec_fichador_estado_hoy($tecWPdo, $tecWUsers) as $tecWE) {
            if ($tecWE['estado'] === 'trabajando') {
                $tecW['fichados']++;
            } elseif ($tecWE['estado'] === 'pausa') {
                $tecW['pausa']++;
            }
        }
        $tecW['ok'] = true;
    }
} catch (Throwable $e) {
    error_log('[huerta_erp] widget tecnicos hoy: ' . $e->getMessage());
}
$tecWPct = $tecW['total'] > 0 ? (int) round($tecW['cerradas'] / $tecW['total'] * 100) : 0;
$tecWUrl = 'router.php?view=tec_control';
$tecWTarget = isset($module_mount_target) && is_string($module_mount_target) && $module_mount_target !== '' ? $module_mount_target : '#main-content';
?>
<div data-module-root="huerta_erp" class="tec-widget-hoy" style="display:flex;flex-direction:column;gap:10px">
  <?php if (!$tecW['ok']): ?>
    <p style="font-size:12px;opacity:.7;margin:0">Módulo de técnicos pendiente de instalar.</p>
  <?php else: ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
      <div>
        <p style="font-size:11px;text-transform:uppercase;letter-spacing:.04em;opacity:.65;margin:0">Órdenes de hoy</p>
        <p style="font-size:22px;font-weight:800;margin:2px 0 0;line-height:1.1"><?php echo (int) $tecW['cerradas']; ?><span style="font-size:14px;font-weight:600;opacity:.6"> / <?php echo (int) $tecW['total']; ?></span></p>
        <p style="font-size:11px;opacity:.7;margin:0">cerradas (<?php echo $tecWPct; ?> %)</p>
      </div>
      <div>
        <p style="font-size:11px;text-transform:uppercase;letter-spacing:.04em;opacity:.65;margin:0">Técnicos fichados</p>
        <p style="font-size:22px;font-weight:800;margin:2px 0 0;line-height:1.1"><?php echo (int) $tecW['fichados']; ?><span style="font-size:14px;font-weight:600;opacity:.6"> / <?php echo (int) $tecW['tecnicos']; ?></span></p>
        <p style="font-size:11px;opacity:.7;margin:0"><?php echo $tecW['pausa'] > 0 ? (int) $tecW['pausa'] . ' en pausa' : 'trabajando ahora'; ?></p>
      </div>
    </div>
    <div style="height:6px;border-radius:999px;background:rgba(100,116,139,.18);overflow:hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo $tecWPct; ?>" aria-label="Órdenes cerradas hoy">
      <div style="height:100%;width:<?php echo $tecWPct; ?>%;background:#16a34a"></div>
    </div>
  <?php endif; ?>
  <a href="<?php echo htmlspecialchars($tecWUrl, ENT_QUOTES, 'UTF-8'); ?>" hx-get="<?php echo htmlspecialchars($tecWUrl, ENT_QUOTES, 'UTF-8'); ?>" hx-target="<?php echo htmlspecialchars($tecWTarget, ENT_QUOTES, 'UTF-8'); ?>" hx-swap="innerHTML" hx-push-url="true" style="font-size:12px;font-weight:700">Abrir Control de técnicos →</a>
</div>
