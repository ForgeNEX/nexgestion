<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../actions/_common.php';

$currentUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$can = static function (string $perm) use ($gestor_modulos, $groupId): bool {
    return isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', $perm, $groupId);
};

$filters = [];
$scopeLabel = 'Vista global';
$totals = [
    'contratos' => 0,
    'activos' => 0,
    'ingreso_estimado' => 0.0,
];
$ops = [
    'kpis' => [
        'recoveries_pendientes' => 0,
        'desbloqueos_pendientes' => 0,
        'renovaciones_pendientes' => 0,
        'vencimientos_vencidos' => 0,
    ],
    'duplicate_reviews' => [],
    'renewal_alerts' => [],
    'renewal_alert_summary' => [
        'enabled' => false,
        'lead_days' => 30,
        'alert_total' => 0,
        'overdue' => 0,
    ],
    'recoveries' => [],
    'activity' => [],
];
$pendingPayouts = [
  'summary' => [
    'cerradas' => 0,
    'aprobadas' => 0,
    'importe_pendiente' => 0.0,
    'importe_por_aprobar' => 0.0,
    'importe_aprobado' => 0.0,
  ],
  'items' => [],
];

try {
    if ($currentUserId > 0) {
        $scope = energia_default_scope_filters($pdo, $currentUserId, $groupId);
        $filters = (array) ($scope['filters'] ?? []);
        $scopeLabel = trim((string) ($scope['label'] ?? '')) !== '' ? (string) ($scope['label'] ?? '') : 'Vista global';
    }

    $ops = energia_operaciones_snapshot($pdo, $filters);
    $totals['contratos'] = (int) ($ops['kpis']['contratos'] ?? 0);
    $totals['activos'] = (int) ($ops['kpis']['activos'] ?? 0);
    $totals['ingreso_estimado'] = (float) ($ops['kpis']['ingreso_estimado'] ?? 0);
    $pendingPayouts = energia_pending_payouts_snapshot($pdo, $filters, 4);
} catch (Throwable $e) {
}

$canSeeMoney = $can('energia_contratos.ver_comisiones');
$workItems = [];

foreach ((array) ($ops['renewal_alerts'] ?? []) as $row) {
    $daysRemaining = (int) (($row['renewal']['days_remaining'] ?? 0));
    $label = $daysRemaining < 0
        ? 'Renovación vencida'
        : ($daysRemaining === 0 ? 'Renovación hoy' : 'Renovación en ' . $daysRemaining . 'd');
    $href = 'router.php?view=energia_contrato_form&id=' . (int) ($row['id'] ?? 0);
    $ctaHref = 'router.php?view=energia_contrato_form&id=0&renew_from=' . (int) ($row['id'] ?? 0);
    $workItems[] = [
        'type' => 'renewal',
        'tone' => $daysRemaining < 0 ? 'rose' : 'amber',
        'title' => trim((string) ($row['contrato_ref'] ?? '')) !== '' ? (string) $row['contrato_ref'] : ('Contrato #' . (int) ($row['id'] ?? 0)),
        'subtitle' => trim((string) ($row['cliente_nombre'] ?? '')) !== '' ? (string) ($row['cliente_nombre'] ?? '') : 'Cliente sin nombre',
        'meta' => $label,
        'href' => $href,
        'cta_href' => $ctaHref,
        'cta_label' => 'Renovar',
    ];
}

foreach (array_slice((array) ($ops['duplicate_reviews'] ?? []), 0, 2) as $review) {
    $workItems[] = [
        'type' => 'duplicate',
        'tone' => 'amber',
        'title' => trim((string) ($review['contrato_ref'] ?? '')) !== '' ? (string) ($review['contrato_ref'] ?? '') : 'Desbloqueo pendiente',
        'subtitle' => trim((string) ($review['cliente_nombre'] ?? '')) !== '' ? (string) ($review['cliente_nombre'] ?? '') : 'Contrato bloqueado',
        'meta' => 'Duplicado · ' . trim((string) ($review['criterio'] ?? 'revisión')),
        'href' => 'router.php?view=energia_contrato_form&id=' . (int) ($review['contrato_id'] ?? 0),
        'cta_href' => 'router.php?view=energia_desbloqueos&estado=pendiente',
        'cta_label' => 'Cola',
    ];
}

foreach (array_slice((array) ($ops['recoveries'] ?? []), 0, 2) as $recovery) {
    $status = trim((string) ($recovery['recovery_status'] ?? '')) ?: 'pendiente';
    if ($status !== 'pendiente') {
        continue;
    }
    $workItems[] = [
        'type' => 'recovery',
        'tone' => 'violet',
        'title' => trim((string) ($recovery['contrato_ref'] ?? '')) !== '' ? (string) ($recovery['contrato_ref'] ?? '') : 'Recovery pendiente',
        'subtitle' => trim((string) ($recovery['cliente_nombre'] ?? '')) !== '' ? (string) ($recovery['cliente_nombre'] ?? '') : 'Contrato sin cliente',
        'meta' => 'Recovery pendiente · ' . trim((string) ($recovery['periodo'] ?? '')),
        'href' => 'router.php?view=energia_contrato_form&id=' . (int) ($recovery['contrato_id'] ?? 0),
        'cta_href' => 'router.php?view=energia_liquidacion_detalle&id=' . (int) ($recovery['liquidacion_id'] ?? 0),
        'cta_label' => 'Liquidación',
    ];
}

$workItems = array_slice($workItems, 0, 5);
$latestActivity = array_slice((array) ($ops['activity'] ?? []), 0, 2);
?>
<article class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-4">
  <div class="flex items-start justify-between gap-3">
    <div>
      <p class="label-mono text-[10px] text-secondary mb-1">Energia</p>
      <h3 class="font-display font-bold text-primary text-lg">Contratos</h3>
      <p class="label-mono text-[9px] text-secondary mt-1"><?php echo s($scopeLabel); ?></p>
    </div>
    <a href="router.php?view=energia_operaciones" class="label-mono text-[10px] text-tertiary uppercase">Operaciones</a>
  </div>

  <div class="grid grid-cols-3 gap-2">
    <div>
      <p class="label-mono text-[9px] text-secondary">Total</p>
      <p class="font-bold text-primary"><?php echo (int) $totals['contratos']; ?></p>
    </div>
    <div>
      <p class="label-mono text-[9px] text-secondary">Activos</p>
      <p class="font-bold text-emerald-700"><?php echo (int) $totals['activos']; ?></p>
    </div>
    <div>
      <p class="label-mono text-[9px] text-secondary"><?php echo $canSeeMoney ? 'Est.' : 'Trabajo'; ?></p>
      <p class="font-bold text-primary">
        <?php if ($canSeeMoney): ?>
          <?php echo number_format((float) $totals['ingreso_estimado'], 2); ?> €
        <?php else: ?>
          <?php echo (int) (($ops['kpis']['renovaciones_pendientes'] ?? 0) + ($ops['kpis']['desbloqueos_pendientes'] ?? 0) + ($ops['kpis']['recoveries_pendientes'] ?? 0)); ?>
        <?php endif; ?>
      </p>
    </div>
  </div>

  <div class="grid grid-cols-2 gap-2">
    <div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2">
      <p class="label-mono text-[9px] text-amber-800">Renovaciones</p>
      <p class="text-lg font-display font-bold text-amber-800"><?php echo (int) ($ops['kpis']['renovaciones_pendientes'] ?? 0); ?></p>
      <p class="label-mono text-[9px] text-amber-800"><?php echo (int) ($ops['renewal_alert_summary']['overdue'] ?? 0); ?> vencidas</p>
    </div>
    <div class="rounded-md border border-violet-500/30 bg-violet-500/10 px-3 py-2">
      <p class="label-mono text-[9px] text-violet-800">Recuperación</p>
      <p class="text-lg font-display font-bold text-violet-800"><?php echo (int) ($ops['kpis']['recoveries_pendientes'] ?? 0); ?></p>
      <p class="label-mono text-[9px] text-violet-800"><?php echo (int) ($ops['kpis']['desbloqueos_pendientes'] ?? 0); ?> desbloqueos</p>
    </div>
  </div>

  <?php if ($canSeeMoney): ?>
  <div>
    <div class="flex items-center justify-between gap-3 mb-2">
      <p class="label-mono text-[10px] text-secondary uppercase">Liquidaciones pendientes</p>
      <a href="router.php?view=energia_liquidaciones" class="label-mono text-[9px] text-tertiary">Ver liquidaciones</a>
    </div>
    <div class="grid grid-cols-3 gap-2 mb-2">
      <div class="rounded-md border border-secondary/10 bg-neutral px-3 py-2">
        <p class="label-mono text-[9px] text-secondary">Pendiente</p>
        <p class="text-sm font-bold text-primary"><?php echo number_format((float) ($pendingPayouts['summary']['importe_pendiente'] ?? 0), 2); ?> €</p>
      </div>
      <div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-amber-800">Cerradas</p>
        <p class="text-sm font-bold text-amber-800"><?php echo (int) ($pendingPayouts['summary']['cerradas'] ?? 0); ?></p>
      </div>
      <div class="rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2">
        <p class="label-mono text-[9px] text-emerald-800">Aprobadas</p>
        <p class="text-sm font-bold text-emerald-800"><?php echo (int) ($pendingPayouts['summary']['aprobadas'] ?? 0); ?></p>
      </div>
    </div>
    <?php if (empty($pendingPayouts['items'])): ?>
      <p class="label-mono text-[9px] text-secondary">Sin liquidaciones pendientes para este scope.</p>
    <?php else: ?>
      <ul class="space-y-2">
        <?php foreach ((array) ($pendingPayouts['items'] ?? []) as $item): ?>
          <?php
            $estado = (string) ($item['estado'] ?? '');
            $toneClass = $estado === 'aprobada'
              ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-800'
              : 'border-amber-500/30 bg-amber-500/10 text-amber-800';
          ?>
          <li class="rounded-md border px-3 py-2 <?php echo s($toneClass); ?>">
            <div class="flex items-start justify-between gap-3">
              <a href="router.php?view=energia_liquidacion_detalle&id=<?php echo (int) ($item['liquidacion_id'] ?? 0); ?>" class="min-w-0">
                <p class="text-xs font-semibold truncate"><?php echo s((string) ($item['periodo'] ?? '')); ?></p>
                <p class="label-mono text-[9px] opacity-80"><?php echo s(ucfirst($estado)); ?> · <?php echo (int) ($item['lineas'] ?? 0); ?> líneas</p>
                <p class="label-mono text-[9px] mt-1 opacity-90"><?php echo number_format((float) ($item['importe_scope'] ?? 0), 2); ?> €<?php if ((int) ($item['recoveries_count'] ?? 0) > 0): ?> · <?php echo (int) ($item['recoveries_count'] ?? 0); ?> rec.<?php endif; ?></p>
              </a>
              <a href="router.php?view=energia_liquidacion_detalle&id=<?php echo (int) ($item['liquidacion_id'] ?? 0); ?>" class="label-mono text-[9px] uppercase whitespace-nowrap">Detalle</a>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div>
    <div class="flex items-center justify-between gap-3 mb-2">
      <p class="label-mono text-[10px] text-secondary uppercase">Trabajo pendiente</p>
      <a href="router.php?view=energia_vencimientos&scope=todos&renewal_status=pendientes" class="label-mono text-[9px] text-tertiary">Ver monitor</a>
    </div>
    <?php if ($workItems === []): ?>
      <p class="label-mono text-[9px] text-secondary">Sin alertas operativas dentro de esta vista.</p>
    <?php else: ?>
      <ul class="space-y-2">
        <?php foreach ($workItems as $item): ?>
          <?php
            $toneMap = [
              'rose' => 'border-rose-500/30 bg-rose-500/10 text-rose-800',
              'amber' => 'border-amber-500/30 bg-amber-500/10 text-amber-800',
              'violet' => 'border-violet-500/30 bg-violet-500/10 text-violet-800',
            ];
            $toneClass = $toneMap[$item['tone']] ?? 'border-secondary/10 bg-neutral text-primary';
          ?>
          <li class="rounded-md border px-3 py-2 <?php echo s($toneClass); ?>">
            <div class="flex items-start justify-between gap-3">
              <a href="<?php echo s($item['href']); ?>" class="min-w-0">
                <p class="text-xs font-semibold truncate"><?php echo s($item['title']); ?></p>
                <p class="label-mono text-[9px] truncate opacity-80"><?php echo s($item['subtitle']); ?></p>
                <p class="label-mono text-[9px] mt-1 opacity-90"><?php echo s($item['meta']); ?></p>
              </a>
              <a href="<?php echo s($item['cta_href']); ?>" class="label-mono text-[9px] uppercase whitespace-nowrap"><?php echo s($item['cta_label']); ?></a>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div>
    <p class="label-mono text-[10px] text-secondary uppercase mb-2">Actividad</p>
    <?php if ($latestActivity === []): ?>
      <p class="label-mono text-[9px] text-secondary">Sin actividad reciente.</p>
    <?php else: ?>
      <ul class="space-y-2">
        <?php foreach ($latestActivity as $event): ?>
          <li class="rounded-md border border-secondary/10 bg-neutral px-3 py-2">
            <p class="text-xs font-semibold text-primary truncate"><?php echo s((string) ($event['contrato_ref'] ?? '')); ?> · <?php echo s((string) ($event['cliente_nombre'] ?? '')); ?></p>
            <p class="label-mono text-[9px] text-secondary truncate"><?php echo s(energia_event_type_label((string) ($event['tipo'] ?? ''))); ?> · <?php echo s((string) ($event['detalle'] ?? '')); ?></p>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</article>
