<?php
/**
 * RRHH · Widget KPI para el dashboard del core (mount dashboard.widgets).
 */
require_once __DIR__ . '/../includes/helpers.php';

$rhwActivos = 0; $rhwAusHoy = 0; $rhwAlertas = 0;
try {
    $rhwActivos = (int)$pdo->query("SELECT COUNT(*) FROM rrhh_empleados WHERE estado = 'activo'")->fetchColumn();
    $hoy = date('Y-m-d');
    $rhwAusHoy = (int)$pdo->query("SELECT COUNT(*) FROM rrhh_ausencias WHERE estado = 'aprobada' AND '{$hoy}' BETWEEN fecha_inicio AND fecha_fin")->fetchColumn();
    $rhwAlertas = count(rrhh_alertas($pdo));
} catch (Throwable $e) { /* módulo sin instalar */ }
?>
<div class="bg-surface rounded-xl border border-slate-200 p-4">
  <div class="flex items-center gap-2 mb-3">
    <i data-lucide="users" class="w-4 h-4 text-indigo-500"></i>
    <h3 class="text-[13px] font-semibold text-primary">Recursos Humanos</h3>
  </div>
  <div class="grid grid-cols-3 gap-3">
    <div><p class="text-[11px] text-secondary">Activos</p><p class="text-lg font-bold text-emerald-600"><?php echo $rhwActivos; ?></p></div>
    <div><p class="text-[11px] text-secondary">Ausentes hoy</p><p class="text-lg font-bold text-orange-500"><?php echo $rhwAusHoy; ?></p></div>
    <div><p class="text-[11px] text-secondary">Alertas</p><p class="text-lg font-bold text-red-500"><?php echo $rhwAlertas; ?></p></div>
  </div>
  <a href="router.php?view=rrhh_dashboard" hx-get="router.php?view=rrhh_dashboard" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
     class="inline-flex items-center gap-1 mt-3 text-[12px] font-medium text-indigo-600 hover:text-indigo-700">
    Ver panel de personal → </a>
</div>
