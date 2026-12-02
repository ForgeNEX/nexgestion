<?php
require_once __DIR__ . '/../lib/template_fields.php';

/** @var PDO $pdo */
$user = auth_get_current_user($pdo);
$userId = (int) ($user['id'] ?? 0);
$selectedDate = trim((string) ($_GET['date'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}
$selectedPlanId = max(0, (int) ($_GET['plan_id'] ?? 0));
$plansPage = max(1, (int) ($_GET['page'] ?? 1));
$plansPerPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($plansPerPage, [10, 25, 50], true)) {
    $plansPerPage = 10;
}
$monthStart = date('Y-m-01', strtotime($selectedDate));
$monthEnd = date('Y-m-t', strtotime($selectedDate));
$previousMonth = date('Y-m-d', strtotime($monthStart . ' -1 month'));
$nextMonth = date('Y-m-d', strtotime($monthStart . ' +1 month'));
$monthNames = ['01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril', '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto', '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre'];
$weekdayNames = [1 => 'LUN', 2 => 'MAR', 3 => 'MIÉ', 4 => 'JUE', 5 => 'VIE', 6 => 'SÁB', 7 => 'DOM'];
$plansByDate = [];
$plans = [];
$points = [];
$forms = [];
$selectedPlan = null;
$plansTotal = 0;
$plansPageCount = 1;
$plansFirstItem = 0;
$plansLastItem = 0;
$returnedFreeReports = [];
$statusLabels = ['draft' => 'Borrador', 'assigned' => 'Pendiente', 'in_progress' => 'En curso', 'under_review' => 'En revisión', 'closed' => 'Completada', 'cancelled' => 'Cancelada'];

if ($userId > 0) {
    $freeStmt = $pdo->prepare("SELECT r.id, r.manual_destination, r.review_note, r.created_at, t.name AS template_name FROM work_reports r INNER JOIN work_report_templates t ON t.id = r.template_id WHERE r.user_id = ? AND r.report_kind = 'free' AND r.status = 'returned' ORDER BY r.reviewed_at DESC, r.id DESC");
    $freeStmt->execute([$userId]);
    $returnedFreeReports = $freeStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $stmt = $pdo->prepare("SELECT rp.id, rp.plan_date, rp.title, rp.notes, rp.status,
        (SELECT COUNT(*) FROM work_route_form_assignments a WHERE a.plan_id = rp.id) AS forms_total,
        (SELECT COUNT(*) FROM work_route_form_deliveries d INNER JOIN work_route_form_assignments a ON a.id = d.form_assignment_id WHERE a.plan_id = rp.id AND d.submitted_by = :delivery_user_id AND d.status IN ('submitted', 'approved')) AS forms_done
        FROM work_route_plans rp
        WHERE rp.plan_date BETWEEN :month_start AND :month_end
          AND (EXISTS (SELECT 1 FROM work_route_plan_members m WHERE m.plan_id = rp.id AND m.user_id = :member_user_id)
               OR EXISTS (SELECT 1 FROM work_route_plan_points p WHERE p.plan_id = rp.id AND p.assignee_user_id = :point_user_id))
        ORDER BY rp.plan_date ASC, rp.id DESC");
    $stmt->execute([':delivery_user_id' => $userId, ':month_start' => $monthStart, ':month_end' => $monthEnd, ':member_user_id' => $userId, ':point_user_id' => $userId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $plan) {
        $plansByDate[(string) $plan['plan_date']][] = $plan;
    }
    $plans = $plansByDate[$selectedDate] ?? [];

    if ($selectedPlanId > 0) {
        $access = $pdo->prepare('SELECT rp.id, rp.title, rp.notes, rp.plan_date, rp.status FROM work_route_plans rp WHERE rp.id = :plan_id AND (EXISTS (SELECT 1 FROM work_route_plan_members m WHERE m.plan_id = rp.id AND m.user_id = :member_user_id) OR EXISTS (SELECT 1 FROM work_route_plan_points p WHERE p.plan_id = rp.id AND p.assignee_user_id = :point_user_id)) LIMIT 1');
        $access->execute([':plan_id' => $selectedPlanId, ':member_user_id' => $userId, ':point_user_id' => $userId]);
        $selectedPlan = $access->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$selectedPlan) {
            $selectedPlanId = 0;
        }
    }

    if ($selectedPlanId > 0) {
        $pointStmt = $pdo->prepare('SELECT id, title, address, lat, lng, sort_order, marker_icon, marker_color FROM work_route_plan_points WHERE plan_id = ? ORDER BY sort_order ASC, id ASC');
        $pointStmt->execute([$selectedPlanId]);
        $points = $pointStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $formsStmt = $pdo->prepare("SELECT a.id, a.point_id, a.scope, a.required, a.template_name_snapshot, a.structure_json_snapshot, p.title AS point_title, d.status AS delivery_status, d.data_json, d.returned_note
            FROM work_route_form_assignments a
            INNER JOIN work_route_plans rp ON rp.id = a.plan_id
            LEFT JOIN work_route_plan_points p ON p.id = a.point_id
            LEFT JOIN work_route_form_deliveries d ON d.form_assignment_id = a.id AND d.submitted_by = :delivery_user_id
            WHERE a.plan_id = :plan_id
              AND (EXISTS (SELECT 1 FROM work_route_plan_members m WHERE m.plan_id = rp.id AND m.user_id = :member_user_id)
                   OR EXISTS (SELECT 1 FROM work_route_plan_points own WHERE own.plan_id = rp.id AND own.assignee_user_id = :point_user_id))
            ORDER BY a.scope ASC, p.sort_order ASC, a.id ASC");
        $formsStmt->execute([':delivery_user_id' => $userId, ':plan_id' => $selectedPlanId, ':member_user_id' => $userId, ':point_user_id' => $userId]);
        $forms = $formsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

$plansTotal = count($plans);
$plansPageCount = max(1, (int) ceil($plansTotal / $plansPerPage));
$plansPage = min($plansPage, $plansPageCount);
$plansFirstItem = $plansTotal === 0 ? 0 : (($plansPage - 1) * $plansPerPage) + 1;
$plansLastItem = min($plansTotal, $plansPage * $plansPerPage);
$plans = array_slice($plans, ($plansPage - 1) * $plansPerPage, $plansPerPage);
$plansQueryBase = http_build_query([
    'view' => 'work_reports_my_tasks',
    'date' => $selectedDate,
    'per_page' => $plansPerPage,
]);
$plansBrowseUrl = static fn(int $page): string => 'admin.php?' . $plansQueryBase . '&page=' . $page;
$plansBrowseHtmxUrl = static fn(int $page): string => 'router.php?' . $plansQueryBase . '&page=' . $page;

$days = [];
for ($cursor = new DateTimeImmutable($monthStart); $cursor <= new DateTimeImmutable($monthEnd); $cursor = $cursor->modify('+1 day')) {
    $days[] = $cursor;
}
$taskStatus = static function (array $plan) use ($statusLabels): array {
    $total = (int) ($plan['forms_total'] ?? 0);
    $done = (int) ($plan['forms_done'] ?? 0);
    $raw = (string) ($plan['status'] ?? 'assigned');
    if ($raw === 'cancelled') return ['Cancelada', 'text-red-700 border-red-300 bg-red-50'];
    if ($total > 0 && $done >= $total) return ['Completada', 'text-emerald-700 border-emerald-300 bg-emerald-50'];
    if ($raw === 'under_review') return ['En revisión', 'text-amber-700 border-amber-300 bg-amber-50'];
    return [$statusLabels[$raw] ?? 'Pendiente', 'text-blue-700 border-blue-300 bg-blue-50'];
};
$mapPoints = array_map(static function (array $point, int $index): array {
    return [
        'id' => (int) $point['id'], 'title' => (string) $point['title'], 'address' => (string) $point['address'],
        'lat' => (float) $point['lat'], 'lng' => (float) $point['lng'], 'order' => $index + 1,
        'marker_icon' => (string) ($point['marker_icon'] ?? 'map-pin'), 'marker_color' => (string) ($point['marker_color'] ?? ''),
    ];
}, $points, array_keys($points));
$pointsById = [];
foreach ($points as $index => $point) {
    $point['route_position'] = $index + 1;
    $pointsById[(int) $point['id']] = $point;
}
$formPresentation = [];
foreach ($forms as $form) {
    $point = $pointsById[(int) ($form['point_id'] ?? 0)] ?? null;
    $color = is_array($point) && preg_match('/^#[0-9a-f]{6}$/i', (string) ($point['marker_color'] ?? '')) ? (string) $point['marker_color'] : '#2563eb';
    $formPresentation[(int) $form['id']] = [
        'general' => (string) ($form['scope'] ?? '') !== 'point' || !$point,
        'color' => $point ? $color : '#7c3aed',
        'icon' => (string) ($point['marker_icon'] ?? 'clipboard-check'),
        'label' => $point ? ('Parada ' . (int) ($point['route_position'] ?? 1) . ' · ' . (string) ($point['title'] ?? 'Destino')) : 'Formulario general · al finalizar todas las visitas',
    ];
}
$fieldDependencies = [];
foreach ($forms as $form) {
    $dependencies = [];
    foreach (work_reports_normalize_template_fields(json_decode((string) ($form['structure_json_snapshot'] ?? '[]'), true)) as $field) {
        if (!empty($field['depends_on'])) $dependencies[(string) $field['key']] = (string) $field['depends_on'];
    }
    $fieldDependencies[(int) $form['id']] = $dependencies;
}
$submittedForms = count(array_filter($forms, static fn(array $form): bool => in_array((string) ($form['delivery_status'] ?? ''), ['submitted', 'approved'], true)));
$allFormsSubmitted = $forms !== [] && $submittedForms === count($forms);
?>
<style>
  .wr-worker-month { display:grid; grid-template-columns:repeat(31,minmax(0,1fr)); gap:.25rem; padding:1rem 1.25rem 1.1rem; }
  .wr-worker-day { display:grid; min-width:0; min-height:4.25rem; place-content:center; gap:.12rem; border:1px solid color-mix(in srgb,var(--color-secondary) 16%,transparent); border-radius:.7rem; background:var(--color-surface); color:var(--color-secondary); text-align:center; text-decoration:none; }
  .wr-worker-day:hover { background:color-mix(in srgb,var(--color-tertiary) 7%,var(--color-surface)); }
  .wr-worker-day.is-week-start { border-left-color:color-mix(in srgb,var(--color-tertiary) 48%,transparent); }
  .wr-worker-day.is-week-1 { border-top:3px solid #2563eb; } .wr-worker-day.is-week-2 { border-top:3px solid #0f766e; } .wr-worker-day.is-week-3 { border-top:3px solid #9333ea; } .wr-worker-day.is-week-4 { border-top:3px solid #d97706; } .wr-worker-day.is-week-5 { border-top:3px solid #db2777; }
  .wr-worker-day.is-week-even { background:color-mix(in srgb,var(--color-secondary) 3%,var(--color-surface)); }
  .wr-worker-day.is-selected { border-color:var(--color-tertiary); box-shadow:0 0 0 2px color-mix(in srgb,var(--color-tertiary) 24%,transparent); color:var(--color-tertiary); }
  .wr-worker-day__weekday, .wr-worker-day__week { font-size:.64rem; font-weight:800; letter-spacing:.05em; } .wr-worker-day__number { font-size:1.05rem; font-weight:800; } .wr-worker-day__count { height:.35rem; min-width:.35rem; border-radius:999px; background:#10b981; }
  .wr-worker-execution { display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem; align-items:start; }
  .wr-worker-operation-sidebar { min-width:0; }
  .wr-worker-route-map { height:17rem; min-height:17rem; overflow:hidden; border:1px solid color-mix(in srgb,var(--color-secondary) 15%,transparent); border-radius:.5rem; background:var(--color-neutral); }
  [data-worker-form-card] { border-left:4px solid var(--wr-form-accent, #7c3aed); }
  .wr-worker-form-scope { display:flex; align-items:center; gap:.45rem; color:var(--wr-form-accent, #7c3aed); font-size:.7rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; }
  .wr-worker-form-scope__icon { display:grid; width:1.65rem; height:1.65rem; place-items:center; border-radius:.45rem; background:color-mix(in srgb,var(--wr-form-accent, #7c3aed) 12%,transparent); }
  @media (min-width:1200px) { .wr-worker-execution { grid-template-columns:minmax(0,1fr) 21rem; } .wr-worker-operation-sidebar { position:sticky; top:1.25rem; } }
  @media (max-width:900px) { .wr-worker-month { overflow-x:auto; grid-template-columns:repeat(31,3.7rem); } }
</style>

<div class="max-w-7xl mx-auto p-4 md:p-8 space-y-6 animate-fade-in">
  <?php if ($selectedPlanId === 0): ?>
  <section class="rounded-xl border border-secondary/20 bg-surface p-6 flex flex-wrap items-center justify-between gap-4">
    <div><p class="label-mono text-[11px] text-secondary">PARTES DE TRABAJO</p><h1 class="mt-2 text-2xl font-bold text-primary">Mis tareas asignadas</h1><p class="mt-2 text-secondary">Consulta tu ruta y entrega únicamente los formularios que tienes asignados.</p></div>
    <div class="flex flex-wrap gap-2"><a href="admin.php?view=work_reports_free_report" hx-get="router.php?view=work_reports_free_report" hx-target="#main-content" hx-push-url="true" class="rounded-md bg-tertiary px-4 py-2 text-sm font-bold text-on_primary">+ Registrar parte libre</a><a href="admin.php?view=work_reports_my_tasks&date=<?= htmlspecialchars(date('Y-m-d')) ?>" hx-get="router.php?view=work_reports_my_tasks&date=<?= htmlspecialchars(date('Y-m-d')) ?>" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-4 py-2 text-sm font-bold text-primary">Hoy</a></div>
  </section>

  <section class="rounded-xl border border-secondary/20 bg-surface overflow-hidden">
    <header class="flex items-center justify-between gap-3 border-b border-secondary/10 p-5"><div><p class="label-mono text-[10px] text-secondary">PLANIFICACIÓN PERSONAL</p><h2 class="mt-1 text-xl font-bold text-primary"><?= htmlspecialchars($monthNames[date('m', strtotime($monthStart))] . ' ' . date('Y', strtotime($monthStart))) ?></h2><p class="mt-1 text-sm text-secondary">Elige un día para consultar las tareas que tienes asignadas.</p></div><div class="flex gap-2"><a href="admin.php?view=work_reports_my_tasks&date=<?= $previousMonth ?>" hx-get="router.php?view=work_reports_my_tasks&date=<?= $previousMonth ?>" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-3 py-2" aria-label="Mes anterior">‹</a><a href="admin.php?view=work_reports_my_tasks&date=<?= $nextMonth ?>" hx-get="router.php?view=work_reports_my_tasks&date=<?= $nextMonth ?>" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-3 py-2" aria-label="Mes siguiente">›</a></div></header>
    <div class="wr-worker-month"><?php foreach ($days as $day): $dayValue = $day->format('Y-m-d'); $week = (int) floor(((int) $day->format('j') - 1) / 7) + 1; $classes = 'wr-worker-day is-week-' . $week . ($week % 2 === 0 ? ' is-week-even' : '') . ((int) $day->format('N') === 1 ? ' is-week-start' : '') . ($dayValue === $selectedDate ? ' is-selected' : ''); ?><a class="<?= $classes ?>" href="admin.php?view=work_reports_my_tasks&date=<?= $dayValue ?>" hx-get="router.php?view=work_reports_my_tasks&date=<?= $dayValue ?>" hx-target="#main-content" hx-push-url="true"><span class="wr-worker-day__weekday"><?= $weekdayNames[(int) $day->format('N')] ?></span><span class="wr-worker-day__number"><?= (int) $day->format('j') ?></span><?php if (!empty($plansByDate[$dayValue])): ?><span class="wr-worker-day__count" title="<?= count($plansByDate[$dayValue]) ?> tarea(s)"></span><?php elseif ((int) $day->format('j') === 1 || (int) $day->format('N') === 1): ?><span class="wr-worker-day__week">S<?= $week ?></span><?php endif; ?></a><?php endforeach; ?></div>
  </section>

  <?php if ($returnedFreeReports !== []): ?>
    <section class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-5"><header><p class="label-mono text-[10px] text-amber-800">CORRECCIONES PENDIENTES</p><h2 class="mt-1 text-lg font-bold text-primary">Partes libres devueltos</h2><p class="mt-1 text-sm text-secondary">Corrige y reenvía estos partes para que vuelvan a revisión.</p></header><div class="mt-4 space-y-3"><?php foreach ($returnedFreeReports as $report): ?><article class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-500/25 bg-surface p-4"><div><p class="font-bold text-primary"><?= htmlspecialchars((string) $report['manual_destination']) ?></p><p class="mt-1 text-sm text-secondary"><?= htmlspecialchars((string) $report['template_name']) ?></p><?php if (!empty($report['review_note'])): ?><p class="mt-2 text-sm text-amber-800"><?= htmlspecialchars((string) $report['review_note']) ?></p><?php endif; ?></div><a href="admin.php?view=work_reports_free_report&report_id=<?= (int) $report['id'] ?>" hx-get="router.php?view=work_reports_free_report&report_id=<?= (int) $report['id'] ?>" hx-target="#main-content" hx-push-url="true" class="rounded-md bg-tertiary px-4 py-2 text-sm font-bold text-on_primary">Corregir parte</a></article><?php endforeach; ?></div></section>
  <?php endif; ?>

  <section class="rounded-xl border border-secondary/20 bg-surface p-5 space-y-4"><header><p class="label-mono text-[10px] text-secondary">JORNADA SELECCIONADA</p><h2 class="mt-1 text-xl font-bold text-primary"><?= htmlspecialchars(date('d/m/Y', strtotime($selectedDate))) ?></h2><p class="mt-1 text-sm text-secondary"><?= count($plans) ?> tarea<?= count($plans) === 1 ? '' : 's' ?> asignada<?= count($plans) === 1 ? '' : 's' ?>.</p></header><div class="overflow-x-auto"><table class="w-full min-w-[760px] text-left"><thead class="bg-neutral/60 label-mono text-[10px] text-secondary"><tr><th class="px-4 py-3">Tarea</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3">Progreso</th><th class="px-4 py-3 text-right">Acción</th></tr></thead><tbody class="divide-y divide-secondary/10 text-sm"><?php if ($plans === []): ?><tr><td colspan="4" class="px-4 py-10 text-center text-secondary">No tienes tareas para esta fecha.</td></tr><?php endif; ?><?php foreach ($plans as $plan): [$label, $statusClass] = $taskStatus($plan); ?><tr class="hover:bg-neutral/30"><td class="px-4 py-4"><p class="font-bold text-primary"><?= htmlspecialchars((string) $plan['title']) ?></p><?php if (!empty($plan['notes'])): ?><p class="mt-1 text-xs text-secondary"><?= htmlspecialchars((string) $plan['notes']) ?></p><?php endif; ?></td><td class="px-4 py-4"><span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-bold <?= $statusClass ?>"><?= $label ?></span></td><td class="px-4 py-4 text-secondary"><?= (int) $plan['forms_done'] ?> / <?= (int) $plan['forms_total'] ?> enviados</td><td class="px-4 py-4 text-right"><a href="admin.php?view=work_reports_my_tasks&date=<?= $selectedDate ?>&plan_id=<?= (int) $plan['id'] ?>" hx-get="router.php?view=work_reports_my_tasks&date=<?= $selectedDate ?>&plan_id=<?= (int) $plan['id'] ?>" hx-target="#main-content" hx-push-url="true" class="inline-flex rounded-md bg-tertiary px-3 py-2 text-xs font-bold text-on_primary">Abrir tarea</a></td></tr><?php endforeach; ?></tbody></table></div></section>
    <?php
      ob_start();
    ?>
    <select data-core-select aria-label="Tareas por página" class="rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm text-primary" onchange="window.location.href='<?= htmlspecialchars('admin.php?' . $plansQueryBase . '&page=1&per_page=') ?>' + encodeURIComponent(this.value)">
      <?php foreach ([10, 25, 50] as $perPageOption): ?>
        <option value="<?= $perPageOption ?>" <?= $plansPerPage === $perPageOption ? 'selected' : '' ?>><?= $perPageOption ?></option>
      <?php endforeach; ?>
    </select>
    <?php
      $tableFooterPerPageControl = trim(ob_get_clean());
      $tableFooterSummary = sprintf('Mostrando %d–%d de %d tareas', $plansFirstItem, $plansLastItem, $plansTotal);
      $previousPage = max(1, $plansPage - 1);
      $nextPage = min($plansPageCount, $plansPage + 1);
      $tableFooterNav = '<a href="' . htmlspecialchars($plansBrowseUrl($previousPage), ENT_QUOTES, 'UTF-8') . '" hx-get="' . htmlspecialchars($plansBrowseHtmxUrl($previousPage), ENT_QUOTES, 'UTF-8') . '" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-3 py-2 text-xs font-bold ' . ($plansPage <= 1 ? 'pointer-events-none opacity-40' : '') . '">Anterior</a>'
        . '<span class="label-mono text-[10px] text-secondary">Página ' . $plansPage . ' de ' . $plansPageCount . '</span>'
        . '<a href="' . htmlspecialchars($plansBrowseUrl($nextPage), ENT_QUOTES, 'UTF-8') . '" hx-get="' . htmlspecialchars($plansBrowseHtmxUrl($nextPage), ENT_QUOTES, 'UTF-8') . '" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-3 py-2 text-xs font-bold ' . ($plansPage >= $plansPageCount ? 'pointer-events-none opacity-40' : '') . '">Siguiente</a>';
      $tableFooterClass = 'pt-1';
      include __DIR__ . '/../../../views/partials/core_table_footer.php';
    ?>
  <?php endif; ?>

  <?php if ($selectedPlanId > 0 && $selectedPlan): ?>
    <section class="rounded-xl border border-secondary/20 bg-surface p-5"><header class="flex flex-wrap items-start justify-between gap-4"><div><p class="label-mono text-[10px] text-secondary">EJECUCIÓN DE TAREA</p><h1 class="mt-1 text-2xl font-bold text-primary"><?= htmlspecialchars((string) $selectedPlan['title']) ?></h1><?php if (!empty($selectedPlan['notes'])): ?><p class="mt-2 text-sm text-secondary"><?= htmlspecialchars((string) $selectedPlan['notes']) ?></p><?php endif; ?></div><a href="admin.php?view=work_reports_my_tasks&date=<?= $selectedDate ?>" hx-get="router.php?view=work_reports_my_tasks&date=<?= $selectedDate ?>" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-3 py-2 text-sm font-bold text-primary">Volver a mis tareas</a></header></section>
    <div class="wr-worker-execution">
      <main class="space-y-4"><section class="rounded-xl border border-secondary/20 bg-surface p-5 space-y-4"><header><p class="label-mono text-[10px] text-secondary">FORMULARIOS DE LA TAREA</p><div class="mt-1 flex flex-wrap items-center gap-3"><h2 class="text-xl font-bold text-primary">Registrar trabajo realizado</h2><span id="wr-worker-progress" class="rounded-full border border-secondary/20 px-2.5 py-1 text-xs font-bold text-secondary"><?= $submittedForms ?> / <?= count($forms) ?> enviados</span></div></header>
      <?php if ($forms === []): ?><p class="rounded-lg border border-dashed border-secondary/20 p-5 text-center text-secondary">No tienes formularios asignados en esta tarea.</p><?php endif; ?>
      <?php foreach ($forms as $form): $values = []; foreach ((json_decode((string) ($form['data_json'] ?? '[]'), true) ?: []) as $item) { if (is_array($item) && !empty($item['key'])) $values[(string) $item['key']] = $item; } $locked = in_array((string) ($form['delivery_status'] ?? ''), ['submitted', 'approved'], true); if ($locked && !$allFormsSubmitted) continue; ?>
        <form data-worker-form-card data-submitted="<?= $locked ? '1' : '0' ?>" class="relative overflow-hidden rounded-xl border border-secondary/15 p-5 space-y-4" enctype="multipart/form-data"><?php if ($locked): ?><span class="pointer-events-none absolute inset-0 grid place-items-center text-4xl font-black tracking-[.25em] text-emerald-600/10 -rotate-12">ENVIADO</span><?php endif; ?><input type="hidden" name="plan_id" value="<?= $selectedPlanId ?>"><input type="hidden" name="assignment_id" value="<?= (int) $form['id'] ?>"><header><p class="label-mono text-[10px] text-secondary"><?= htmlspecialchars((string) ($form['point_title'] ?: 'Formulario general')) ?></p><h3 class="mt-1 font-bold text-primary"><?= htmlspecialchars((string) $form['template_name_snapshot']) ?></h3><?php if (!empty($form['returned_note'])): ?><p class="mt-2 text-sm text-amber-700">Corrección solicitada: <?= htmlspecialchars((string) $form['returned_note']) ?></p><?php endif; ?></header><div class="grid grid-cols-1 gap-4 md:grid-cols-2"><?php foreach (work_reports_normalize_template_fields(json_decode((string) $form['structure_json_snapshot'], true)) as $field): $key = (string) $field['key']; $value = $values[$key] ?? []; $type = (string) $field['type']; ?><label class="block text-sm font-semibold text-primary"><?= htmlspecialchars($field['label']) ?><?= !empty($field['required']) ? ' *' : '' ?><?php if ($type === 'check'): ?><input data-route-field="<?= htmlspecialchars($key) ?>" type="checkbox" class="ml-3" <?= !empty($value['value']) ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>><?php elseif (in_array($type, ['photo', 'doc'], true)): ?><span class="mt-2 block text-xs font-normal text-secondary"><?= $type === 'photo' ? 'Adjunta una imagen (JPG, PNG o WEBP).' : 'Adjunta un documento (PDF, DOC o DOCX).' ?></span><?php if (!empty($value['files']) && is_array($value['files'])): ?><span class="mt-2 block text-xs font-normal text-secondary"><?php foreach ($value['files'] as $file): ?><a class="mr-2 text-tertiary underline" target="_blank" rel="noopener" href="<?= htmlspecialchars((string) ($file['url'] ?? '#')) ?>"><?= htmlspecialchars((string) ($file['name'] ?? 'Adjunto')) ?></a><?php endforeach; ?></span><?php endif; ?><?php if (!$locked): ?><input data-route-existing-files="<?= htmlspecialchars(json_encode(['key' => $key, 'files' => is_array($value['files'] ?? null) ? $value['files'] : []], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>" type="file" name="files[<?= htmlspecialchars($key) ?>]" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-instant-upload="false" data-core-filepond-accepted-file-types="<?= $type === 'photo' ? 'image/jpeg,image/png,image/webp' : 'application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document' ?>" data-core-filepond-label-idle="Arrastra un archivo o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" accept="<?= $type === 'photo' ? 'image/jpeg,image/png,image/webp' : 'application/pdf,.doc,.docx' ?>" class="mt-2" /><?php endif; ?><?php else: ?><input data-route-field="<?= htmlspecialchars($key) ?>" type="text" value="<?= htmlspecialchars((string) ($value['value'] ?? '')) ?>" placeholder="<?= htmlspecialchars((string) $field['placeholder']) ?>" class="mt-2 h-10 w-full rounded-md border border-secondary/20 bg-neutral px-3 font-normal" <?= $locked ? 'readonly' : '' ?>><?php endif; ?></label><?php endforeach; ?></div><?php if (!$locked): ?><footer class="flex flex-wrap justify-end gap-2"><button type="button" onclick="workReportsSaveMyDelivery(this.form, 'draft')" class="rounded-md border border-secondary/20 px-4 py-2 text-sm font-bold">Guardar borrador</button><button type="button" onclick="workReportsSaveMyDelivery(this.form, 'submit')" class="rounded-md bg-tertiary px-4 py-2 text-sm font-bold text-on_primary">Enviar parte</button></footer><?php else: ?><p class="text-sm font-bold text-emerald-700">Formulario enviado</p><?php endif; ?></form>
      <?php endforeach; ?>
    <p id="wr-worker-complete" class="<?= $allFormsSubmitted ? '' : 'hidden' ?> rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-sm font-bold text-emerald-800">Tarea completada: todos los formularios han sido enviados.</p></section></main>
      <aside class="wr-worker-operation-sidebar space-y-4"><section class="rounded-xl border border-secondary/20 bg-surface p-4 space-y-3"><p class="label-mono text-[10px] text-secondary">INFORMACIÓN OPERATIVA</p><div class="flex justify-between text-sm"><span class="text-secondary">Fecha</span><strong class="text-primary"><?= htmlspecialchars(date('d/m/Y', strtotime((string) $selectedPlan['plan_date']))) ?></strong></div><div class="flex justify-between text-sm"><span class="text-secondary">Progreso</span><strong id="wr-worker-sidebar-progress" class="text-primary"><?= $submittedForms ?> / <?= count($forms) ?></strong></div><div class="flex justify-between text-sm"><span class="text-secondary">Paradas</span><strong class="text-primary"><?= count($points) ?></strong></div></section><section class="rounded-xl border border-secondary/20 bg-surface p-4 space-y-3"><p class="label-mono text-[10px] text-secondary">RUTA Y MAPA</p><?php if ($points !== []): ?><div id="wr-worker-route-map" class="wr-worker-route-map"></div><label class="block text-xs font-bold text-secondary">ABRIR RUTA CON<select id="wr-worker-route-provider" class="mt-2 w-full rounded-md border border-secondary/20 bg-surface px-3 py-2 text-sm text-primary"><option value="google">Google Maps</option><option value="apple">Apple Maps</option><option value="osm">OpenStreetMap</option></select></label><button type="button" id="wr-worker-open-route" class="w-full rounded-md bg-tertiary px-3 py-2 text-sm font-bold text-on_primary">Abrir ruta completa</button><div class="space-y-2 border-t border-secondary/10 pt-3"><?php foreach ($points as $index => $point): ?><div class="rounded-lg bg-neutral/60 p-3"><p class="font-bold text-primary"><?= (int) $index + 1 ?>. <?= htmlspecialchars((string) $point['title']) ?></p><p class="mt-1 text-xs text-secondary"><?= htmlspecialchars((string) $point['address']) ?></p><button type="button" class="wr-worker-open-point mt-2 text-xs font-bold text-tertiary" data-point-index="<?= (int) $index ?>">Navegar a esta parada</button></div><?php endforeach; ?></div><?php else: ?><p class="text-sm text-secondary">Esta tarea no tiene paradas de ruta.</p><?php endif; ?></section></aside>
    </div>
  <?php endif; ?>
</div>

<script data-fragment-script="work-reports-my-tasks">
(() => {
  window.workReportsSaveMyDelivery = async (form, intent) => {
    const rows = new Map();
    form.querySelectorAll('[data-route-field]').forEach((input) => { if (!input.closest('label')?.hidden) rows.set(input.dataset.routeField, { key: input.dataset.routeField, value: input.type === 'checkbox' ? input.checked : input.value }); });
    form.querySelectorAll('[data-route-existing-files]').forEach((input) => {
      try { const existing = JSON.parse(input.dataset.routeExistingFiles || '{}'); if (!input.closest('label')?.hidden && existing.key && Array.isArray(existing.files) && existing.files.length) rows.set(existing.key, existing); } catch (_error) {}
    });
    if (intent === 'submit' && !window.confirm('¿Enviar este parte? Después quedará bloqueado para edición.')) return;
    const fd = new FormData(form);
    fd.set('intent', intent);
    fd.set('data_json', JSON.stringify([...rows.values()]));
    const response = await fetch('router.php?view=work_reports_my_tasks&action=save_my_route_delivery', { method: 'POST', body: fd });
    const result = await response.json();
    if (result.status !== 'success') { window.alert(result.message || 'No se pudo guardar el parte.'); return; }
    if (intent !== 'submit') { window.alert(result.message || 'Borrador guardado.'); return; }
    window.CoreConfetti?.success();
    form.closest('[data-worker-form-card]')?.remove();
    const remaining = document.querySelectorAll('[data-worker-form-card]').length;
    const progress = document.getElementById('wr-worker-progress');
    const sidebarProgress = document.getElementById('wr-worker-sidebar-progress');
    const total = Number((progress?.textContent || '0 / 0').split('/')[1]?.trim() || 0);
    const completed = Math.max(0, total - remaining);
    if (progress) progress.textContent = `${completed} / ${total} enviados`;
    if (sidebarProgress) sidebarProgress.textContent = `${completed} / ${total}`;
    if (remaining === 0) document.getElementById('wr-worker-complete')?.classList.remove('hidden');
  };

  const points = <?= json_encode($mapPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const dependencies = <?= json_encode($fieldDependencies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const presentations = <?= json_encode($formPresentation, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const fieldFor = (form, key) => {
    const direct = [...form.querySelectorAll('[data-route-field]')].find((input) => input.dataset.routeField === key);
    if (direct) return direct;
    return [...form.querySelectorAll('[data-route-existing-files]')].find((input) => {
      try { return JSON.parse(input.dataset.routeExistingFiles || '{}').key === key; } catch (_error) { return false; }
    }) || null;
  };
  const syncDependencies = (form) => {
    const assignmentId = form.querySelector('[name="assignment_id"]')?.value || '';
    Object.entries(dependencies[assignmentId] || {}).forEach(([childKey, parentKey]) => {
      const child = fieldFor(form, childKey); const parent = fieldFor(form, parentKey);
      if (!child || !parent) return;
      child.closest('label').hidden = parent.type === 'checkbox' ? !parent.checked : !parent.value;
    });
  };
  document.querySelectorAll('[data-worker-form-card]').forEach((form) => {
    const assignmentId = form.querySelector('[name="assignment_id"]')?.value || '';
    const presentation = presentations[assignmentId];
    if (presentation && form.dataset.workerScopeMounted !== '1') {
      form.dataset.workerScopeMounted = '1';
      form.style.setProperty('--wr-form-accent', presentation.color);
      const header = form.querySelector('header');
      const scope = document.createElement('div');
      scope.className = 'wr-worker-form-scope';
      const icon = document.createElement('span'); icon.className = 'wr-worker-form-scope__icon';
      const iconNode = document.createElement('i'); iconNode.setAttribute('data-core-icon', presentation.general ? 'clipboard-check' : presentation.icon); icon.append(iconNode);
      const text = document.createElement('span'); text.textContent = presentation.label;
      scope.append(icon, text); header?.prepend(scope);
      header?.querySelector('.label-mono')?.remove();
    }
    syncDependencies(form);
    form.addEventListener('change', () => syncDependencies(form));
  });
  window.CoreIcons?.mount?.(document);
  const routeUrl = (provider) => {
    if (!points.length) return '#';
    const coords = (point) => `${point.lat},${point.lng}`;
    const first = points[0]; const last = points[points.length - 1];
    if (provider === 'apple') return `https://maps.apple.com/?saddr=${encodeURIComponent(coords(first))}&daddr=${encodeURIComponent(coords(last))}&dirflg=d`;
    if (provider === 'osm') return `https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=${encodeURIComponent(points.map(coords).join(';'))}`;
    const waypoints = points.slice(1, -1).map(coords).join('|');
    return `https://www.google.com/maps/dir/?api=1&origin=${encodeURIComponent(coords(first))}&destination=${encodeURIComponent(coords(last))}${waypoints ? `&waypoints=${encodeURIComponent(waypoints)}` : ''}&travelmode=driving`;
  };
  const mountMap = () => {
    const target = document.getElementById('wr-worker-route-map');
    if (!target || !points.length) return;
    if (!window.CoreGeoMap || !window.L) {
      if (window.CRMAssetLoader?.load) window.CRMAssetLoader.load('geo').then(mountMap).catch(() => {});
      return;
    }
    try { window.__workReportsWorkerMap?.destroy?.(); } catch (_error) {}
    const map = window.CoreGeoMap.create(target, { center: points[0], zoom: 13, doubleClickZoom: true, zoomAnimation: false });
    window.__workReportsWorkerMap = map;
    map.setPoints(points); map.fitToPoints(points);
  };
  mountMap();
  const provider = document.getElementById('wr-worker-route-provider');
  document.getElementById('wr-worker-open-route')?.addEventListener('click', () => window.open(routeUrl(provider?.value || 'google'), '_blank', 'noopener'));
  document.querySelectorAll('.wr-worker-open-point').forEach((button) => button.addEventListener('click', () => {
    const point = points[Number(button.dataset.pointIndex)]; if (!point) return;
    const index = Number(button.dataset.pointIndex); const from = index > 0 ? points[index - 1] : null;
    window.open(window.CoreGeoMap?.buildNavLink(provider?.value || 'google', point, from) || routeUrl('google'), '_blank', 'noopener');
  }));
  if (!window.__workReportsWorkerMapCleanupBound) {
    window.__workReportsWorkerMapCleanupBound = true;
    document.body.addEventListener('htmx:beforeSwap', (event) => {
      if (event.target?.id !== 'main-content') return;
      try { window.__workReportsWorkerMap?.destroy?.(); } catch (_error) {}
      window.__workReportsWorkerMap = null;
    });
  }
})();
</script>
