<?php
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos.</p></div>';
    return;
}
if (!energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado')) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">La cola de desbloqueos no está disponible temporalmente.</p></div>';
    return;
}
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canResolveUnlocks = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_contratos.eliminar', $groupId);
$statusFilter = strtolower(trim((string) ($_GET['estado'] ?? 'pendiente')));
$statusFilter = in_array($statusFilter, ['pendiente', 'aprobado', 'rechazado', 'todos'], true) ? $statusFilter : 'pendiente';
$query = trim((string) ($_GET['q'] ?? ''));
$accessScope = energia_contract_access_scope(
    $pdo,
    (int) ($current_user_id ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0),
    $groupId,
    'c',
    'energia_unlocks_access'
);
$whereParts = (array) ($accessScope['where'] ?? []);
$params = (array) ($accessScope['params'] ?? []);
if ($statusFilter !== 'todos') {
    $whereParts[] = 'd.estado = :energia_unlock_status';
    $params[':energia_unlock_status'] = $statusFilter;
}
if ($query !== '') {
    $whereParts[] = '(c.contrato_ref LIKE :energia_unlock_query_ref OR c.cliente_nombre LIKE :energia_unlock_query_client OR COALESCE(dc.contrato_ref, "") LIKE :energia_unlock_query_duplicate_ref OR COALESCE(dc.cliente_nombre, "") LIKE :energia_unlock_query_duplicate_client OR COALESCE(d.valor_detectado, "") LIKE :energia_unlock_query_value)';
    foreach (['ref', 'client', 'duplicate_ref', 'duplicate_client', 'value'] as $queryField) {
        $params[':energia_unlock_query_' . $queryField] = '%' . $query . '%';
    }
}
$where = $whereParts !== [] ? 'WHERE ' . implode(' AND ', $whereParts) : '';
$rows = [];
$summary = ['pendiente' => 0, 'aprobado' => 0, 'rechazado' => 0];
try {
    $summaryWhere = array_merge((array) ($accessScope['where'] ?? []), [energia_contract_active_where($pdo, 'c')]);
    $summaryStmt = $pdo->prepare('SELECT d.estado, COUNT(*) AS total FROM mod_energia_desbloqueos d INNER JOIN mod_energia_contratos c ON c.id = d.contrato_id WHERE ' . implode(' AND ', $summaryWhere) . ' GROUP BY d.estado');
    $summaryStmt->execute((array) ($accessScope['params'] ?? []));
    foreach (($summaryStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $summaryRow) {
        $key = (string) ($summaryRow['estado'] ?? '');
        if (array_key_exists($key, $summary)) {
            $summary[$key] = (int) ($summaryRow['total'] ?? 0);
        }
    }
    $sql = '
        SELECT d.*, c.contrato_ref, c.cliente_nombre, c.bloqueado, c.bloqueado_motivo,
               dc.contrato_ref AS duplicado_ref, dc.cliente_nombre AS duplicado_cliente,
               reviewer.name AS reviewer_name
        FROM mod_energia_desbloqueos d
        INNER JOIN mod_energia_contratos c ON c.id = d.contrato_id
        LEFT JOIN mod_energia_contratos dc ON dc.id = d.contrato_duplicado_id
        LEFT JOIN users reviewer ON reviewer.id = d.reviewed_by
        ' . $where . '
        ORDER BY CASE d.estado WHEN "pendiente" THEN 0 WHEN "aprobado" THEN 1 ELSE 2 END, d.created_at DESC, d.id DESC
        LIMIT 200
    ';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$row) {
        $duplicateId = (int) ($row['contrato_duplicado_id'] ?? 0);
        if ($duplicateId > 0 && !energia_contract_is_accessible($pdo, $duplicateId, (int) ($current_user_id ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0), $groupId, true)) {
            $row['duplicado_ref'] = 'Contrato fuera de tu alcance';
            $row['duplicado_cliente'] = '';
        }
    }
    unset($row);
} catch (Throwable $e) {
}
?>
<div id="energia-desbloqueos-live" class="space-y-5" data-core-select-engine="native">
  <?php ob_start(); ?><button hx-get="router.php?view=energia_contratos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Abrir contratos</button><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'default'; $moduleHeroTitle = 'Energía · Desbloqueos'; $moduleHeroDescription = 'Cola operativa para revisar contratos bloqueados por posible duplicado de suministro.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>

  <section class="grid grid-cols-1 md:grid-cols-3 gap-3">
    <div class="bg-surface rounded-lg border border-amber-500/20 p-4"><p class="label-mono text-[10px] text-secondary">Pendientes</p><p class="text-2xl font-bold text-amber-700"><?php echo (int) $summary['pendiente']; ?></p><p class="label-mono text-[9px] text-secondary mt-1">Requieren una decisión.</p></div>
    <div class="bg-surface rounded-lg border border-emerald-500/20 p-4"><p class="label-mono text-[10px] text-secondary">Desbloqueados</p><p class="text-2xl font-bold text-emerald-700"><?php echo (int) $summary['aprobado']; ?></p><p class="label-mono text-[9px] text-secondary mt-1">Coincidencia autorizada.</p></div>
    <div class="bg-surface rounded-lg border border-rose-500/20 p-4"><p class="label-mono text-[10px] text-secondary">Duplicados confirmados</p><p class="text-2xl font-bold text-rose-700"><?php echo (int) $summary['rechazado']; ?></p><p class="label-mono text-[9px] text-secondary mt-1">El bloqueo se mantiene.</p></div>
  </section>

  <?php ob_start(); ?>
    <nav class="flex flex-wrap gap-2" aria-label="Estados de desbloqueo">
      <?php foreach (['pendiente' => 'Pendientes', 'aprobado' => 'Desbloqueados', 'rechazado' => 'Confirmados', 'todos' => 'Todos'] as $tabKey => $tabLabel): ?>
        <button hx-get="router.php?view=energia_desbloqueos&estado=<?php echo s($tabKey); ?>" hx-target="#main-content" class="px-3 py-2 rounded-md border label-mono text-[10px] <?php echo $statusFilter === $tabKey ? 'border-tertiary bg-tertiary text-white' : 'border-secondary/20 text-secondary'; ?>"><?php echo s($tabLabel); ?><?php if ($tabKey !== 'todos'): ?> · <?php echo (int) ($summary[$tabKey] ?? 0); ?><?php endif; ?></button>
      <?php endforeach; ?>
    </nav>
  <?php $coreListModeNavHtml = trim((string) ob_get_clean()); ?>
  <?php ob_start(); ?>
    <?php foreach ($rows as $row): ?>
      <tr data-core-list-row data-core-list-row-key="<?php echo (int) ($row['id'] ?? 0); ?>" class="border-b border-secondary/10 align-top">
        <td data-core-list-column="contract" class="px-4 py-3"><button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) ($row['contrato_id'] ?? 0); ?>" hx-target="#main-content" class="text-left"><p class="font-semibold text-primary text-sm"><?php echo s((string) ($row['contrato_ref'] ?? '')); ?></p><p class="text-xs text-secondary"><?php echo s((string) ($row['cliente_nombre'] ?? '')); ?></p></button><?php if ((int) ($row['bloqueado'] ?? 0) === 1 && trim((string) ($row['bloqueado_motivo'] ?? '')) !== ''): ?><p data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="indicator" class="label-mono text-[9px] text-amber-700 mt-1"><?php echo s((string) ($row['bloqueado_motivo'] ?? '')); ?></p><?php endif; ?></td>
        <td data-core-list-column="duplicate" class="px-4 py-3"><p class="text-sm text-primary"><?php echo s((string) ($row['duplicado_ref'] ?? 'Sin referencia')); ?></p><p class="text-xs text-secondary"><?php echo s((string) ($row['duplicado_cliente'] ?? '')); ?></p></td>
        <td data-core-list-column="criterion" class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['criterio'] ?? '')); ?><?php if (trim((string) ($row['valor_detectado'] ?? '')) !== ''): ?><p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string) ($row['valor_detectado'] ?? '')); ?></p><?php endif; ?></td>
        <td data-core-list-column="status" class="px-4 py-3"><span data-ds-component="badge" data-ds-accent="<?php echo (string) ($row['estado'] ?? 'pendiente') === 'aprobado' ? 'success' : ((string) ($row['estado'] ?? 'pendiente') === 'rechazado' ? 'danger' : 'warning'); ?>" data-ds-accent-role="badge" class="inline-flex px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px]"><?php echo s((string) ($row['estado'] ?? 'pendiente')); ?></span></td>
        <td data-core-list-column="request" class="px-4 py-3 text-sm text-secondary"><p><?php echo s(trim((string) ($row['notas_solicitud'] ?? '')) !== '' ? (string) $row['notas_solicitud'] : 'Sin notas'); ?></p><p class="label-mono text-[9px] text-secondary mt-1"><?php echo s(energia_format_datetime((string) ($row['created_at'] ?? ''))); ?></p><?php if (trim((string) ($row['notas_revision'] ?? '')) !== ''): ?><p class="label-mono text-[9px] text-secondary mt-1">Revisión: <?php echo s((string) ($row['notas_revision'] ?? '')); ?></p><?php endif; ?><?php if (trim((string) ($row['reviewer_name'] ?? '')) !== ''): ?><p class="label-mono text-[9px] text-secondary mt-1">Resuelto por: <?php echo s((string) ($row['reviewer_name'] ?? '')); ?></p><?php endif; ?></td>
        <td data-core-list-column="actions" class="px-4 py-3 text-right"><?php if ((string) ($row['estado'] ?? 'pendiente') === 'pendiente' && $canResolveUnlocks): ?><details class="text-left"><summary class="cursor-pointer list-none inline-flex px-3 py-1 rounded-md border border-secondary/20 text-secondary label-mono text-[9px]">Resolver</summary><form hx-post="router.php?view=energia_desbloqueos&action=review_duplicate_contract" hx-target="#main-content" class="mt-2 w-64 space-y-2"><input type="hidden" name="review_id" value="<?php echo (int) ($row['id'] ?? 0); ?>"><textarea name="notes" rows="2" placeholder="Motivo de la decisión (recomendado)" class="w-full bg-neutral px-2 py-2 rounded-md text-xs border border-secondary/20"></textarea><div class="flex justify-end gap-2"><button type="submit" name="decision" value="aprobar" hx-confirm="¿Desbloquear este contrato?" class="px-3 py-1 rounded-md border border-emerald-500/30 text-emerald-700 label-mono text-[9px]">Desbloquear</button><button type="submit" name="decision" value="rechazar" hx-confirm="¿Confirmar que el contrato debe seguir bloqueado?" class="px-3 py-1 rounded-md border border-red-500/30 text-red-700 label-mono text-[9px]">Confirmar</button></div></form></details><?php elseif ((string) ($row['estado'] ?? 'pendiente') === 'pendiente'): ?><span class="label-mono text-[9px] text-secondary">Pendiente de responsable</span><?php else: ?><span class="label-mono text-[9px] text-secondary">Resuelta</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
  <?php
  $coreListRowsHtml = trim((string) ob_get_clean());
  $coreListDefinition = new ListDefinition(
      'energia-unlocks',
      'Cola de desbloqueos',
      [
          new ListColumn('contract', 'Contrato bloqueado', static fn(array $row): string => ''),
          new ListColumn('duplicate', 'Duplicado detectado', static fn(array $row): string => ''),
          new ListColumn('criterion', 'Criterio', static fn(array $row): string => ''),
          new ListColumn('status', 'Estado', static fn(array $row): string => ''),
          new ListColumn('request', 'Solicitud', static fn(array $row): string => ''),
          new ListColumn('actions', 'Acciones', static fn(array $row): string => '', align: 'right'),
      ],
      search: ListSearch::server('q', 'Contrato, cliente, duplicado o valor detectado', ['contract.ref', 'client.name', 'duplicate.ref', 'duplicate.client', 'detected.value']),
      sort: ListSort::disabled('La prioridad de estado y la fecha de solicitud definen el orden operativo.'),
      pagination: ListPagination::disabled('La cola está acotada a 200 solicitudes por la consulta de dominio.'),
      navigation: new ListNavigation(
          'router.php?view=energia_desbloqueos&estado=' . rawurlencode($statusFilter),
          'admin.php?view=energia_desbloqueos&estado=' . rawurlencode($statusFilter)
      ),
      surface: new ListSurface('energia-unlocks', 'energia:desbloqueos:v2', contractVersion: 'v2')
  );
  $coreListState = new ListState(search: $query);
  $coreListResult = new ListResult($rows, count($rows), 'Sin contratos en la cola de desbloqueos.');
  $coreListTableClass = 'min-w-[980px] w-full text-left border-collapse';
  include __DIR__ . '/../../../views/partials/core_list_complete.php';
  ?>
</div>
