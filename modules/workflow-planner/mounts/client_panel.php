<?php
/**
 * Mount: client_panel
 * Muestra proyectos de validación asociados a un cliente/lead.
 */

$clientId = $module_mount_client_id ?? null;

if (!$clientId) return;

// Simulación de búsqueda de proyectos
$projects = [
    ['id' => 1, 'title' => 'Lanzamiento App NexLaunch', 'status' => 'active']
];
?>
<div class="mt-4">
    <h6>Validación NexLaunch</h6>
    <?php if (empty($projects)): ?>
        <p class="text-muted small">Sin proyectos de validación activos.</p>
        <button class="btn btn-sm btn-primary">Nuevo Flujo</button>
    <?php else: ?>
        <ul class="list-group list-group-flush">
            <?php foreach ($projects as $p): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                    <div>
                        <strong><?= s($p['title']) ?></strong>
                        <br><small class="badge bg-info text-white"><?= $p['status'] ?></small>
                    </div>
                    <a href="router.php?view=workflow_planner_canvas&project_id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-secondary">
                        Ver Lienzo
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
