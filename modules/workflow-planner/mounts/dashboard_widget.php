<?php
/**
 * Mount: dashboard_widget
 * Widget de métricas de viabilidad en el dashboard.
 */

// Simulación de conteos
$totalActive = 12;
$successRate = "68%";
?>
<div class="card shadow-xs h-100">
    <div class="card-body">
        <h5 class="card-title text-muted mb-3">Viabilidad Proyectos</h5>
        <div class="d-flex justify-content-between align-items-end">
            <div>
                <h2 class="mb-0"><?= $totalActive ?></h2>
                <small class="text-success">En progreso</small>
            </div>
            <div class="text-end">
                <h3 class="mb-0 text-primary"><?= $successRate ?></h3>
                <small class="text-muted">Tasa de Éxito</small>
            </div>
        </div>
        <div class="mt-3">
            <div class="progress" style="height: 8px;">
                <div class="progress-bar bg-primary" style="width: 68%;"></div>
            </div>
        </div>
        <a href="router.php?view=workflow_planner_canvas" class="btn btn-sm btn-outline-primary mt-3 w-100">Ver todos</a>
    </div>
</div>
