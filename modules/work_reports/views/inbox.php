<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../lib/template_fields.php';

$filterStatus = trim((string) ($_GET['status'] ?? 'pending'));
$filterDate = trim((string) ($_GET['date'] ?? ''));
$filterWorkerId = max(0, (int) ($_GET['worker_id'] ?? 0));
$filterClientId = max(0, (int) ($_GET['client_id'] ?? 0));
$deliveryPage = max(1, (int) ($_GET['page'] ?? 1));
$deliveryPerPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($deliveryPerPage, [10, 25, 50], true)) $deliveryPerPage = 10;
$allowedStatuses = ['pending' => 'submitted', 'returned' => 'returned', 'approved' => 'approved', 'all' => ''];
if (!array_key_exists($filterStatus, $allowedStatuses)) $filterStatus = 'pending';
$where = [];
$params = [];
if ($allowedStatuses[$filterStatus] !== '') { $where[] = 'd.status = :status'; $params[':status'] = $allowedStatuses[$filterStatus]; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDate)) { $where[] = 'rp.plan_date = :plan_date'; $params[':plan_date'] = $filterDate; }
if ($filterWorkerId > 0) { $where[] = 'd.submitted_by = :worker_id'; $params[':worker_id'] = $filterWorkerId; }
if ($filterClientId > 0) { $where[] = 'p.client_id = :client_id'; $params[':client_id'] = $filterClientId; }
$deliveries = [];
$workers = [];
$clients = [];
$schemaError = null;
$deliveryTotal = 0;
$deliveryPages = 1;
$freeReports = [];
try {
    $deliveryFromSql = " FROM work_route_form_deliveries d
    INNER JOIN work_route_form_assignments a ON a.id = d.form_assignment_id
    INNER JOIN work_route_plans rp ON rp.id = a.plan_id
    LEFT JOIN work_route_plan_points p ON p.id = a.point_id
    LEFT JOIN clients c ON c.id = p.client_id
    LEFT JOIN users u ON u.id = d.submitted_by";
    $deliveryWhereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
    $countStmt = $pdo->prepare('SELECT COUNT(*)' . $deliveryFromSql . $deliveryWhereSql);
    $countStmt->execute($params);
    $deliveryTotal = (int) $countStmt->fetchColumn();
    $deliveryPages = max(1, (int) ceil($deliveryTotal / $deliveryPerPage));
    $deliveryPage = min($deliveryPage, $deliveryPages);
    $deliveryOffset = ($deliveryPage - 1) * $deliveryPerPage;
    $sql = "SELECT d.id, d.status, d.outcome, d.outcome_note, d.returned_note, d.submitted_at, d.updated_at, d.data_json,
    a.scope, a.point_id, a.template_name_snapshot, a.structure_json_snapshot,
    rp.id AS plan_id, rp.plan_date, rp.title AS plan_title,
    p.title AS point_title, c.name AS client_name, u.name AS worker_name"
    . $deliveryFromSql . $deliveryWhereSql . "
    ORDER BY CASE d.status WHEN 'submitted' THEN 0 WHEN 'returned' THEN 1 ELSE 2 END, d.updated_at DESC, d.id DESC
    LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $name => $value) $stmt->bindValue($name, $value);
    $stmt->bindValue(':limit', $deliveryPerPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $deliveryOffset, PDO::PARAM_INT);
    $stmt->execute();
    $deliveries = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $workers = $pdo->query("SELECT DISTINCT u.id, u.name FROM users u INNER JOIN work_route_form_deliveries d ON d.submitted_by = u.id ORDER BY u.name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $clients = $pdo->query("SELECT DISTINCT c.id, c.name FROM clients c INNER JOIN work_route_plan_points p ON p.client_id = c.id INNER JOIN work_route_form_assignments a ON a.point_id = p.id INNER JOIN work_route_form_deliveries d ON d.form_assignment_id = a.id ORDER BY c.name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $freeWhere = ["r.report_kind = 'free'"];
    $freeParams = [];
    if ($allowedStatuses[$filterStatus] !== '') { $freeWhere[] = 'r.status = :free_status'; $freeParams[':free_status'] = $allowedStatuses[$filterStatus]; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDate)) { $freeWhere[] = 'DATE(r.created_at) = :free_date'; $freeParams[':free_date'] = $filterDate; }
    if ($filterWorkerId > 0) { $freeWhere[] = 'r.user_id = :free_worker_id'; $freeParams[':free_worker_id'] = $filterWorkerId; }
    $freeSql = 'SELECT r.*, t.name AS template_name, u.name AS worker_name, reviewer.name AS reviewer_name
        FROM work_reports r
        INNER JOIN work_report_templates t ON t.id = r.template_id
        INNER JOIN users u ON u.id = r.user_id
        LEFT JOIN users reviewer ON reviewer.id = r.reviewed_by
        WHERE ' . implode(' AND ', $freeWhere) . '
        ORDER BY CASE r.status WHEN \'submitted\' THEN 0 WHEN \'returned\' THEN 1 ELSE 2 END, r.created_at DESC, r.id DESC
        LIMIT 100';
    $freeStmt = $pdo->prepare($freeSql);
    $freeStmt->execute($freeParams);
    $freeReports = $freeStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $exception) {
    error_log('[work_reports.inbox] ' . $exception->getMessage());
    $schemaError = 'La bandeja estará disponible cuando se instale o actualice el módulo Partes de Trabajo.';
}
$deliveryOffset = $deliveryOffset ?? 0;
$deliveryListParams = static function (array $override = []) use ($filterStatus, $filterDate, $filterWorkerId, $filterClientId, $deliveryPerPage): array {
    return array_filter(array_merge([
        'view' => 'work_reports_inbox',
        'status' => $filterStatus,
        'date' => $filterDate,
        'worker_id' => $filterWorkerId > 0 ? $filterWorkerId : '',
        'client_id' => $filterClientId > 0 ? $filterClientId : '',
        'per_page' => $deliveryPerPage,
    ], $override), static fn ($value): bool => $value !== '');
};
$labels = ['draft' => 'Borrador', 'submitted' => 'Pendiente de revisión', 'returned' => 'Devuelto', 'approved' => 'Aprobado'];
$outcomes = ['completed' => 'Completada', 'follow_up' => 'Con seguimiento', 'blocked' => 'Bloqueada', 'rescheduled' => 'Reprogramada', 'cancelled' => 'Cancelada'];
?>
<script data-fragment-script="work-reports-inbox">
(() => {
  const submitReview = async (deliveryId, decision) => {
    const note = decision === 'returned' ? window.prompt('Explica al trabajador qué debe corregir:') : '';
    if (decision === 'returned' && !note) return;
    const body = new FormData(); body.append('delivery_id', String(deliveryId)); body.append('decision', decision); body.append('note', note || '');
    const response = await fetch('router.php?view=work_reports_inbox&action=review_work_route_delivery', {method: 'POST', body});
    const result = await response.json();
    if (result.status !== 'success') { window.alert(result.message || 'No se pudo revisar la entrega.'); return; }
    htmx.ajax('GET', 'router.php?view=work_reports_inbox', {target: '#main-content', pushUrl: 'admin.php?view=work_reports_inbox'});
  };
  const submitFreeReview = async (reportId, decision) => {
    const note = decision === 'returned' ? window.prompt('Explica al trabajador qué debe corregir:') : '';
    if (decision === 'returned' && !note) return;
    const body = new FormData(); body.append('report_id', String(reportId)); body.append('decision', decision); body.append('note', note || '');
    const response = await fetch('router.php?view=work_reports_inbox&action=review_free_report', {method: 'POST', body});
    const result = await response.json();
    if (result.status !== 'success') { window.alert(result.message || 'No se pudo revisar el parte libre.'); return; }
    htmx.ajax('GET', 'router.php?view=work_reports_inbox', {target: '#main-content', pushUrl: 'admin.php?view=work_reports_inbox'});
  };
  window.workReportsReviewDelivery = submitReview;
  window.workReportsReviewFreeReport = submitFreeReview;
})();
</script>

<div class="max-w-7xl mx-auto p-4 md:p-8 space-y-6 animate-fade-in" x-data="{ selectedDeliveryId: 0, selectedFreeReportId: 0 }">
  <?php $workReportsHeroExtraHtml = ''; $workReportsHeroActive = 'inbox'; $workReportsHeroTitle = 'Entregas de rutas'; $workReportsHeroDescription = 'Revisa partes entregados por el equipo sin consultar datos internos.'; include __DIR__ . '/partials/module_hero.php'; ?>

  <div class="flex flex-wrap items-center justify-end gap-2 rounded-xl border border-secondary/20 bg-surface p-3"><span class="inline-flex h-10 items-center rounded-md border border-secondary/20 bg-neutral px-4 text-sm text-secondary"><strong class="mr-1 text-primary"><?= (int) count($deliveries) ?></strong> entregas visibles</span></div>

  <?php if ($schemaError !== null): ?>
    <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-5 text-sm text-primary"><?= htmlspecialchars($schemaError) ?></div>
  <?php else: ?>

  <section class="overflow-hidden rounded-xl border border-secondary/20 bg-surface">
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-secondary/10 bg-neutral/30 p-5">
      <div><p class="label-mono text-[10px] text-secondary">PARTES LIBRES</p><h2 class="mt-1 text-lg font-bold text-primary">Intervenciones no planificadas</h2><p class="mt-1 text-sm text-secondary">Partes oficiales enviados por técnicos sin una ruta previa.</p></div>
      <span class="rounded-md border border-secondary/15 bg-surface px-3 py-1.5 label-mono text-[10px] text-primary"><?= count($freeReports) ?> visibles</span>
    </header>
    <div class="overflow-x-auto"><table class="w-full min-w-[820px] text-left text-sm"><thead><tr class="border-b border-secondary/10 bg-neutral/50"><th class="px-4 py-3 label-mono text-secondary">Parte y destino</th><th class="px-4 py-3 label-mono text-secondary">Operario</th><th class="px-4 py-3 label-mono text-secondary">Origen</th><th class="px-4 py-3 label-mono text-secondary">Estado</th><th class="px-4 py-3 text-right label-mono text-secondary">Acciones</th></tr></thead><tbody class="divide-y divide-secondary/10">
      <?php if ($freeReports === []): ?><tr><td colspan="5" class="px-4 py-8 text-center text-secondary">No hay partes libres con estos filtros.</td></tr><?php endif; ?>
      <?php foreach ($freeReports as $report): ?><tr class="group hover:bg-neutral/30"><td class="px-4 py-3"><p class="font-semibold text-primary"><?= htmlspecialchars((string) $report['template_name']) ?></p><p class="mt-1 text-xs text-secondary"><?= htmlspecialchars((string) $report['manual_destination']) ?> · <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $report['created_at']))) ?></p></td><td class="px-4 py-3 text-primary"><?= htmlspecialchars((string) $report['worker_name']) ?></td><td class="px-4 py-3 text-secondary"><?= htmlspecialchars((string) ($report['origin_type'] ?: 'other')) ?></td><td class="px-4 py-3"><span class="inline-flex rounded-md border border-secondary/15 bg-neutral px-2.5 py-1 label-mono text-[10px] uppercase text-primary"><?= htmlspecialchars($labels[$report['status']] ?? (string) $report['status']) ?></span></td><td class="px-4 py-3 text-right"><div data-core-list-actions class="flex justify-end gap-2 opacity-100 transition-opacity md:opacity-0 md:group-hover:opacity-100"><button type="button" @click="selectedFreeReportId = <?= (int) $report['id'] ?>" class="inline-flex h-9 items-center rounded-md border border-secondary/20 bg-neutral px-3 text-xs font-bold text-primary">Revisar</button></div></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php foreach ($freeReports as $report): ?>
      <?php $freeValues = []; foreach ((json_decode((string) ($report['data_json'] ?? '[]'), true) ?: []) as $item) if (is_array($item) && !empty($item['key'])) $freeValues[] = $item; ?>
      <article x-show="selectedFreeReportId === <?= (int) $report['id'] ?>" x-cloak class="border-t border-secondary/10 p-5 space-y-4">
        <header class="flex flex-wrap justify-between gap-4"><div><h3 class="font-bold text-primary"><?= htmlspecialchars((string) $report['manual_destination']) ?></h3><p class="mt-1 text-sm text-secondary"><?= htmlspecialchars((string) ($report['manual_address'] ?: 'Sin dirección declarada')) ?><?= !empty($report['manual_contact']) ? ' · ' . htmlspecialchars((string) $report['manual_contact']) : '' ?></p></div><p class="text-sm text-secondary"><?= htmlspecialchars((string) $report['worker_name']) ?></p></header>
        <?php if (!empty($report['review_note'])): ?><p class="rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm text-primary"><strong>Corrección solicitada:</strong> <?= nl2br(htmlspecialchars((string) $report['review_note'])) ?></p><?php endif; ?>
        <dl class="grid grid-cols-1 gap-3 md:grid-cols-2"><?php foreach ($freeValues as $value): ?><div class="rounded-lg border border-secondary/10 p-3"><dt class="label-mono text-[10px] text-secondary"><?= htmlspecialchars((string) ($value['label'] ?? $value['key'])) ?></dt><dd class="mt-1 text-sm text-primary"><?php if (($value['type'] ?? '') === 'check'): ?><?= !empty($value['value']) ? 'Sí' : 'No' ?><?php else: ?><?= nl2br(htmlspecialchars((string) ($value['value'] ?? 'Sin respuesta'))) ?><?php endif; ?></dd></div><?php endforeach; ?></dl>
        <?php if (($report['status'] ?? '') === 'submitted'): ?><footer class="flex justify-end gap-2"><button type="button" class="rounded-md border border-secondary/25 px-4 py-2 text-sm font-bold" onclick="workReportsReviewFreeReport(<?= (int) $report['id'] ?>, 'returned')">Devolver para corregir</button><button type="button" class="rounded-md bg-tertiary px-4 py-2 text-sm font-bold text-on_primary" onclick="workReportsReviewFreeReport(<?= (int) $report['id'] ?>, 'approved')">Aprobar parte</button></footer><?php endif; ?>
      </article>
    <?php endforeach; ?>
  </section>

  <section data-core-list="work-route-deliveries" data-core-list-contract="v1" data-core-list-preferences="crm_work_route_deliveries_columns_v1" class="space-y-3">
    <?php ob_start(); ?>
      <button type="button" data-core-list-toggle="filters" aria-expanded="false" class="h-10 rounded-md border border-secondary/20 bg-neutral px-4 label-mono text-[10px] text-primary">Filtros</button>
    <?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableToolbarId = 'work-route-deliveries-toolbar'; $tableToolbarLeadingHtml = '<div><p class="label-mono text-[10px] uppercase text-secondary">Entregas</p><p class="mt-1 text-sm text-secondary">Abre una entrega para revisar sus respuestas.</p></div>'; $tableToolbarAttributes = ['data-core-list-toolbar' => 'work-route-deliveries']; include __DIR__ . '/../../../views/partials/core_table_toolbar.php'; ?>

    <?php ob_start(); ?>
      <form id="work-route-deliveries-filters-form" hx-get="router.php?view=work_reports_inbox" hx-target="#main-content" hx-push-url="true" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
        <select name="status" data-core-select data-core-select-search="false" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-sm text-primary"><option value="pending" <?= $filterStatus === 'pending' ? 'selected' : '' ?>>Pendientes de revisión</option><option value="returned" <?= $filterStatus === 'returned' ? 'selected' : '' ?>>Devueltas para corregir</option><option value="approved" <?= $filterStatus === 'approved' ? 'selected' : '' ?>>Aprobadas</option><option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>Todas</option></select>
        <input type="date" name="date" value="<?= htmlspecialchars($filterDate) ?>" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-sm text-primary">
        <select name="worker_id" data-core-select data-core-select-search="true" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-sm text-primary"><option value="">Todo el equipo</option><?php foreach ($workers as $worker): ?><option value="<?= (int) $worker['id'] ?>" <?= $filterWorkerId === (int) $worker['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $worker['name']) ?></option><?php endforeach; ?></select>
        <select name="client_id" data-core-select data-core-select-search="true" class="h-10 rounded-md border border-secondary/20 bg-neutral px-3 text-sm text-primary"><option value="">Todos los clientes</option><?php foreach ($clients as $client): ?><option value="<?= (int) $client['id'] ?>" <?= $filterClientId === (int) $client['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string) $client['name']) ?></option><?php endforeach; ?></select>
        <div class="flex gap-2"><button type="submit" class="h-10 rounded-md bg-tertiary px-4 label-mono text-[10px] text-on_primary">Aplicar</button><button type="button" hx-get="router.php?view=work_reports_inbox" hx-target="#main-content" hx-push-url="admin.php?view=work_reports_inbox" class="h-10 rounded-md border border-secondary/20 bg-neutral px-4 label-mono text-[10px] text-secondary">Limpiar</button></div>
      </form>
    <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
    <?php $tableFiltersId = 'work-route-deliveries-filters'; $tableFiltersAttributes = ['data-core-list-panel' => 'filters', 'data-core-list-panel-preferences' => 'crm_work_route_deliveries_filters_v1']; include __DIR__ . '/../../../views/partials/core_table_filters_panel.php'; ?>

    <div class="overflow-hidden rounded-lg border border-secondary/10 bg-surface shadow-xs"><div class="overflow-x-auto"><table class="w-full min-w-[920px] border-collapse text-left"><thead><tr class="border-b border-secondary/10 bg-neutral/50"><th class="px-4 py-3 label-mono text-secondary">Fecha y ruta</th><th class="px-4 py-3 label-mono text-secondary">Formulario</th><th class="px-4 py-3 label-mono text-secondary">Destino</th><th class="px-4 py-3 label-mono text-secondary">Trabajador</th><th class="px-4 py-3 label-mono text-secondary">Estado</th><th class="px-4 py-3 text-right label-mono text-secondary">Acciones</th></tr></thead><tbody class="divide-y divide-secondary/10 text-sm text-primary">
      <?php if ($deliveries === []): ?><tr><td colspan="6" class="px-4 py-10 text-center text-sm text-secondary">Todavía no hay entregas que coincidan con los filtros.</td></tr><?php endif; ?>
      <?php foreach ($deliveries as $delivery): ?><tr class="group transition-colors hover:bg-neutral/30"><td class="px-4 py-3"><p class="font-semibold text-primary"><?= htmlspecialchars((string) $delivery['plan_date']) ?></p><p class="mt-1 text-xs text-secondary"><?= htmlspecialchars((string) ($delivery['plan_title'] ?? 'Tarea')) ?></p></td><td class="px-4 py-3 text-secondary"><?= htmlspecialchars((string) $delivery['template_name_snapshot']) ?></td><td class="px-4 py-3 text-secondary"><?= htmlspecialchars((string) ($delivery['point_title'] ?: 'General de tarea')) ?></td><td class="px-4 py-3 text-primary"><?= htmlspecialchars((string) ($delivery['worker_name'] ?: 'Equipo')) ?></td><td class="px-4 py-3"><span class="inline-flex rounded-md border border-secondary/15 bg-neutral px-2.5 py-1 label-mono text-[10px] uppercase text-primary"><?= htmlspecialchars($labels[$delivery['status']] ?? (string) $delivery['status']) ?></span></td><td class="px-4 py-3 text-right"><div data-core-list-actions class="flex justify-end gap-2 opacity-100 transition-opacity md:opacity-0 md:group-hover:opacity-100"><button type="button" @click="selectedDeliveryId = <?= (int) $delivery['id'] ?>" class="inline-flex h-9 items-center rounded-md border border-secondary/20 bg-neutral px-3 text-xs font-bold text-primary hover:border-tertiary/40 hover:text-tertiary">Revisar</button></div></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
    <?php ob_start(); ?><select form="work-route-deliveries-filters-form" name="per_page" data-core-select data-core-select-engine="native" data-core-select-search="false" class="h-9 rounded-md border border-secondary/20 bg-neutral px-2 text-sm" onchange="this.form.requestSubmit()"><?php foreach ([10, 25, 50] as $size): ?><option value="<?= $size ?>" <?= $deliveryPerPage === $size ? 'selected' : '' ?>><?= $size ?></option><?php endforeach; ?></select><?php $tableFooterPerPageControl = trim((string) ob_get_clean()); ?>
    <?php ob_start(); $deliveryPreviousPage = max(1, $deliveryPage - 1); $deliveryNextPage = min($deliveryPages, $deliveryPage + 1); ?><button type="button" <?= $deliveryPage <= 1 ? 'disabled' : '' ?> hx-get="router.php?<?= htmlspecialchars(http_build_query($deliveryListParams(['page' => $deliveryPreviousPage])), ENT_QUOTES) ?>" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] <?= $deliveryPage <= 1 ? 'text-secondary/40' : 'text-primary' ?>">Anterior</button><span class="label-mono text-[10px] text-secondary">Página <?= $deliveryPage ?> de <?= $deliveryPages ?></span><button type="button" <?= $deliveryPage >= $deliveryPages ? 'disabled' : '' ?> hx-get="router.php?<?= htmlspecialchars(http_build_query($deliveryListParams(['page' => $deliveryNextPage])), ENT_QUOTES) ?>" hx-target="#main-content" hx-push-url="true" class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[10px] <?= $deliveryPage >= $deliveryPages ? 'text-secondary/40' : 'text-primary' ?>">Siguiente</button><?php $tableFooterNav = trim((string) ob_get_clean()); ?>
    <?php $tableFooterSummary = 'Mostrando ' . ($deliveryTotal === 0 ? 0 : ($deliveryOffset + 1)) . '–' . min($deliveryOffset + $deliveryPerPage, $deliveryTotal) . ' de ' . $deliveryTotal . ' entregas'; $tableFooterPerPageLabel = 'Por página'; $tableFooterId = 'work-route-deliveries-footer'; $tableFooterAttributes = ['data-core-list-footer-scope' => 'work-route-deliveries']; $tableFooterSummaryAttributes = ['aria-live' => 'polite']; include __DIR__ . '/../../../views/partials/core_table_footer.php'; ?>
  </section>

  <?php if ($deliveries !== []): ?>
    <section x-show="selectedDeliveryId > 0" x-cloak class="space-y-4">
      <?php foreach ($deliveries as $delivery): ?>
        <?php
          $submitted = json_decode((string) ($delivery['data_json'] ?? '[]'), true);
          $values = [];
          foreach (is_array($submitted) ? $submitted : [] as $item) if (is_array($item) && !empty($item['key'])) $values[(string) $item['key']] = $item;
          $fields = work_reports_normalize_template_fields(json_decode((string) ($delivery['structure_json_snapshot'] ?? '[]'), true));
        ?>
        <article x-show="selectedDeliveryId === <?= (int) $delivery['id'] ?>" class="rounded-xl border border-secondary/20 bg-surface overflow-hidden">
          <header class="flex flex-wrap items-start justify-between gap-4 p-5 bg-neutral/35 border-b border-secondary/10">
            <div>
              <p class="label-mono text-[11px] text-secondary uppercase tracking-widest"><?= htmlspecialchars((string) $delivery['plan_date']) ?> · <?= htmlspecialchars((string) ($delivery['plan_title'] ?? 'Tarea')) ?></p>
              <h2 class="mt-1 text-lg font-bold text-primary"><?= htmlspecialchars((string) $delivery['template_name_snapshot']) ?></h2>
              <p class="mt-1 text-sm text-secondary"><?= htmlspecialchars((string) ($delivery['point_title'] ?: 'Formulario general de tarea')) ?><?= !empty($delivery['client_name']) ? ' · ' . htmlspecialchars((string) $delivery['client_name']) : '' ?></p>
            </div>
            <div class="text-right text-sm">
              <div class="font-bold text-primary"><?= htmlspecialchars($labels[$delivery['status']] ?? (string) $delivery['status']) ?></div>
              <div class="text-secondary"><?= htmlspecialchars($outcomes[$delivery['outcome']] ?? (string) ($delivery['outcome'] ?? '')) ?></div>
              <div class="text-secondary mt-1">Por <?= htmlspecialchars((string) ($delivery['worker_name'] ?: 'Equipo')) ?></div>
            </div>
          </header>
          <div class="p-5 space-y-4">
            <?php if (!empty($delivery['outcome_note'])): ?><p class="rounded-lg border border-secondary/15 bg-neutral/30 p-3 text-sm"><strong>Observación de ejecución:</strong> <?= nl2br(htmlspecialchars((string) $delivery['outcome_note'])) ?></p><?php endif; ?>
            <?php if (!empty($delivery['returned_note'])): ?><p class="rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-sm"><strong>Corrección solicitada:</strong> <?= nl2br(htmlspecialchars((string) $delivery['returned_note'])) ?></p><?php endif; ?>
            <dl class="grid grid-cols-1 md:grid-cols-2 gap-3">
              <?php foreach ($fields as $field): ?>
                <?php $value = $values[(string) $field['key']] ?? []; if (!work_reports_field_is_visible($field, $values)) continue; ?>
                <div class="rounded-lg border border-secondary/10 p-3">
                  <dt class="text-[11px] font-bold uppercase tracking-wider text-secondary"><?= htmlspecialchars((string) $field['label']) ?></dt>
                  <dd class="mt-1 text-sm text-primary"><?php if (($field['type'] ?? '') === 'check'): ?><?= !empty($value['value']) ? 'Sí' : 'No' ?><?php elseif (in_array(($field['type'] ?? ''), ['photo', 'doc'], true)): ?><?php $files = is_array($value['files'] ?? null) ? $value['files'] : []; ?><?php if ($files === []): ?>Sin archivos adjuntos<?php else: ?><span class="flex flex-wrap gap-2"><?php foreach ($files as $file): ?><?php if (!is_array($file) || empty($file['url'])) continue; ?><a class="inline-flex items-center rounded-md border border-secondary/20 px-2 py-1 text-xs font-semibold text-primary hover:bg-neutral" href="<?= htmlspecialchars((string) $file['url']) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars((string) ($file['name'] ?? 'Abrir archivo')) ?></a><?php endforeach; ?></span><?php endif; ?><?php else: ?><?= nl2br(htmlspecialchars((string) ($value['value'] ?? 'Sin respuesta'))) ?><?php endif; ?></dd>
                </div>
              <?php endforeach; ?>
            </dl>
          </div>
          <?php if (($delivery['status'] ?? '') === 'submitted'): ?>
            <footer class="flex justify-end gap-2 p-4 border-t border-secondary/10 bg-neutral/20">
              <button type="button" class="inline-flex items-center rounded-md border border-secondary/25 px-4 py-2 text-sm font-bold" onclick="workReportsReviewDelivery(<?= (int) $delivery['id'] ?>, 'returned')">Devolver para corregir</button>
              <button type="button" class="inline-flex items-center rounded-md bg-tertiary text-on_primary px-4 py-2 text-sm font-bold" onclick="workReportsReviewDelivery(<?= (int) $delivery['id'] ?>, 'approved')">Aprobar entrega</button>
            </footer>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endif; ?>
  <?php endif; ?>
</div>
