<?php
/** @var PDO $pdo */
$clientId = max(0, (int) ($module_mount_client_id ?? 0));
$tasks = [];
$totalSeconds = 0;
$loadError = null;

if ($clientId > 0) {
    try {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $durationExpression = $driver === 'sqlite'
            ? "MAX(0, CAST((julianday(r.departure_time) - julianday(r.arrival_time)) * 86400 AS INTEGER) - COALESCE(r.break_minutes, 0) * 60)"
            : "GREATEST(0, TIMESTAMPDIFF(SECOND, r.arrival_time, r.departure_time) - COALESCE(r.break_minutes, 0) * 60)";
        $stmt = $pdo->prepare("
            SELECT rp.id, rp.plan_date, rp.title, rp.status, rp.execution_outcome,
                   c.name AS task_client_name,
                   (SELECT COUNT(*) FROM work_route_plan_points p WHERE p.plan_id = rp.id) AS point_count,
                   (SELECT COUNT(*) FROM work_route_plan_points p WHERE p.plan_id = rp.id AND p.status = 'completed') AS completed_point_count,
                   COALESCE((
                       SELECT SUM({$durationExpression})
                       FROM work_reports r
                       INNER JOIN work_route_plan_points report_point ON report_point.id = r.plan_point_id
                       WHERE report_point.plan_id = rp.id
                         AND r.client_id = :report_client_id
                         AND r.arrival_time IS NOT NULL
                         AND r.departure_time IS NOT NULL
                         AND r.departure_time >= r.arrival_time
                   ), 0) AS reported_seconds
            FROM work_route_plans rp
            LEFT JOIN clients c ON c.id = rp.client_id
            WHERE rp.client_id = :task_client_id
               OR EXISTS (SELECT 1 FROM work_route_plan_points linked_point WHERE linked_point.plan_id = rp.id AND linked_point.client_id = :point_client_id)
            ORDER BY rp.plan_date DESC, rp.id DESC
            LIMIT 100
        ");
        $stmt->execute([
            ':report_client_id' => $clientId,
            ':task_client_id' => $clientId,
            ':point_client_id' => $clientId,
        ]);
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($tasks as $task) $totalSeconds += max(0, (int) ($task['reported_seconds'] ?? 0));
    } catch (Throwable $exception) {
        error_log('[work_reports.client_panel] ' . $exception->getMessage());
        $loadError = 'El historial estará disponible cuando se actualice el módulo Partes de Trabajo.';
    }
}

$statusLabels = [
    'draft' => 'Sin asignar', 'assigned' => 'Asignada', 'in_progress' => 'En ejecución',
    'under_review' => 'Pendiente de revisión', 'closed' => 'Cerrada', 'cancelled' => 'Cancelada',
];
$formatDuration = static function (int $seconds): string {
    $minutes = (int) floor(max(0, $seconds) / 60);
    if ($minutes < 60) return $minutes . ' min';
    return intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min';
};
?>
<section class="space-y-4">
  <div class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-secondary/15 bg-surface p-5">
    <div>
      <p class="label-mono text-[11px] uppercase tracking-widest text-secondary">Partes de Trabajo</p>
      <h3 class="mt-1 text-xl font-display font-bold text-primary">Historial de tareas</h3>
      <p class="mt-1 text-sm text-secondary">Rutas, asistencias, entregas y reparaciones vinculadas a este cliente.</p>
    </div>
    <div class="rounded-lg bg-neutral px-4 py-3 text-right">
      <strong class="block text-lg text-primary"><?= htmlspecialchars($formatDuration($totalSeconds)) ?></strong>
      <span class="text-xs text-secondary">horas registradas en partes</span>
    </div>
  </div>

  <?php if ($loadError !== null): ?>
    <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-5 text-sm text-primary"><?= htmlspecialchars($loadError) ?></div>
  <?php elseif ($tasks === []): ?>
    <div class="rounded-xl border border-secondary/15 bg-surface p-8 text-center text-sm text-secondary">Todavía no hay tareas relacionadas con este cliente.</div>
  <?php else: ?>
    <div class="space-y-3">
      <?php foreach ($tasks as $task): ?>
        <?php $taskUrl = 'router.php?view=work_reports_planner&plan_date=' . urlencode((string) $task['plan_date']) . '&plan_id=' . (int) $task['id']; ?>
        <article class="rounded-xl border border-secondary/15 bg-surface p-4">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <p class="label-mono text-[11px] uppercase tracking-widest text-secondary"><?= htmlspecialchars(date('d/m/Y', strtotime((string) $task['plan_date']))) ?></p>
              <h4 class="mt-1 font-bold text-primary"><?= htmlspecialchars((string) $task['title']) ?></h4>
              <p class="mt-1 text-sm text-secondary"><?= (int) $task['completed_point_count'] ?> de <?= (int) $task['point_count'] ?> paradas completadas · <?= htmlspecialchars($formatDuration((int) $task['reported_seconds'])) ?> registradas</p>
            </div>
            <div class="flex items-center gap-3">
              <span class="rounded-full bg-neutral px-3 py-1 text-xs font-bold text-primary"><?= htmlspecialchars($statusLabels[(string) ($task['status'] ?? '')] ?? 'Pendiente') ?></span>
              <a href="<?= htmlspecialchars($taskUrl) ?>" hx-get="<?= htmlspecialchars($taskUrl) ?>" hx-target="#main-content" hx-push-url="admin.php?view=work_reports_planner&plan_date=<?= urlencode((string) $task['plan_date']) ?>&plan_id=<?= (int) $task['id'] ?>" class="text-sm font-bold text-primary underline">Abrir tarea</a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
