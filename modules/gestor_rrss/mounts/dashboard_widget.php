<?php
// mount dashboard.widgets — resumen de agencia en el dashboard del CRM.
require_once dirname(__DIR__) . '/includes/helpers.php';

$grW = ['marcas' => 0, 'cuentas' => 0, 'expiradas' => 0, 'pendientes' => 0, 'programados' => 0];
try {
    global $pdo;
    if ($pdo instanceof PDO) {
        $grW['marcas'] = (int) $pdo->query('SELECT COUNT(*) FROM gr_marcas')->fetchColumn();
        $grW['cuentas'] = (int) $pdo->query("SELECT COUNT(*) FROM gr_cuentas WHERE estado = 'conectada'")->fetchColumn();
        $grW['expiradas'] = (int) $pdo->query("SELECT COUNT(*) FROM gr_cuentas WHERE estado = 'expirada'")->fetchColumn();
        $grW['pendientes'] = (int) $pdo->query("SELECT COUNT(*) FROM gr_interacciones WHERE estado = 'nueva'")->fetchColumn();
        $grW['programados'] = (int) $pdo->query("SELECT COUNT(*) FROM gr_posts WHERE estado = 'programado'")->fetchColumn();
    }
} catch (Throwable $e) { /* módulo sin instalar */ }
?>
<div data-module-root="gestor_rrss" class="rounded-xl border bg-white p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-sm font-semibold flex items-center gap-2" style="color:#1e293b">
            <i data-lucide="share-2" style="width:16px;height:16px;color:#4f46e5"></i>Redes Sociales
        </h3>
        <a href="router.php?view=rrss_panel" class="text-xs" style="color:#4f46e5" hx-get="router.php?view=rrss_panel" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true">Abrir →</a>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:12px">
        <div style="flex:1;min-width:90px"><div class="text-xl font-bold" style="color:#1e293b"><?= (int) $grW['marcas'] ?></div><div class="text-xs" style="color:#64748b">Marcas</div></div>
        <div style="flex:1;min-width:90px"><div class="text-xl font-bold" style="color:#16a34a"><?= (int) $grW['cuentas'] ?></div><div class="text-xs" style="color:#64748b">Cuentas OK</div></div>
        <div style="flex:1;min-width:90px"><div class="text-xl font-bold" style="color:<?= $grW['expiradas'] > 0 ? '#dc2626' : '#1e293b' ?>"><?= (int) $grW['expiradas'] ?></div><div class="text-xs" style="color:#64748b">Expiradas</div></div>
        <div style="flex:1;min-width:90px"><div class="text-xl font-bold" style="color:<?= $grW['pendientes'] > 0 ? '#d97706' : '#1e293b' ?>"><?= (int) $grW['pendientes'] ?></div><div class="text-xs" style="color:#64748b">Sin responder</div></div>
        <div style="flex:1;min-width:90px"><div class="text-xl font-bold" style="color:#4338ca"><?= (int) $grW['programados'] ?></div><div class="text-xs" style="color:#64748b">Programados</div></div>
    </div>
</div>
