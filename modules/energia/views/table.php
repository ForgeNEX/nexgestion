<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div id="energia-contract-list-region"><div id="energia-table-wrap" class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos para crear tablas.</p></div></div>';
    return;
}
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$can = static function (string $perm) use ($gestor_modulos, $groupId): bool {
    return isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', $perm, $groupId);
};
$canSeeSensitive = $can('energia_contratos.ver_datos_sensibles');
$canEdit = $can('energia_contratos.editar');
$canCreate = $can('energia_contratos.crear');
$canEditState = $can('energia_contratos.editar_estado');
$canDelete = $can('energia_contratos.eliminar');

$q = trim((string) ($_GET['energia-q'] ?? ''));
$estado = trim((string) ($_GET['energia-estado'] ?? ''));
$servicio = trim((string) ($_GET['energia-servicio'] ?? ''));
$gerenciaId = (int) ($_GET['energia-gerencia'] ?? $_GET['gerencia_id'] ?? 0);
$roleFilters = energia_contract_role_filters($pdo, [
    'director_user_id' => (int) ($_GET['energia-director'] ?? $_GET['director_user_id'] ?? 0),
    'manager_user_id' => (int) ($_GET['energia-manager'] ?? $_GET['manager_user_id'] ?? 0),
    'owner_user_id' => (int) ($_GET['energia-owner'] ?? $_GET['owner_user_id'] ?? 0),
]);
$desde = trim((string) ($_GET['energia-desde'] ?? ''));
$hasta = trim((string) ($_GET['energia-hasta'] ?? ''));
$clientId = (int) ($_GET['client_id'] ?? ($_GET['energia-client-id-filter'] ?? 0));
$carrierId = (int) ($_GET['carrier_id'] ?? ($_GET['energia-carrier-id-filter'] ?? 0));
$carrierPaymentPending = (int) ($_GET['carrier_payment_pending'] ?? ($_GET['energia-carrier-payment-pending'] ?? 0)) === 1;
$tagId = (int) ($_GET['energia-tag-filter'] ?? $_GET['tag_id'] ?? 0);
$showArchived = (int) ($_GET['energia-archived'] ?? $_GET['archived'] ?? 0) === 1;
$kpiFilter = trim((string) ($_GET['energia-kpi-filter'] ?? ''));
if (!in_array($kpiFilter, ['tramite', 'incidencias', 'documentacion', 'vencen_30', 'desbloqueos'], true)) {
    $kpiFilter = '';
}
if (!$showArchived && $kpiFilter === '' && $desde === '' && $hasta === '') {
    $desde = date('Y-m-01');
    $hasta = date('Y-m-t');
}
$page = max(1, (int) ($_GET['energia-page'] ?? 1));
$perPage = 50;
$sortKey = strtolower(trim((string) ($_GET['energia-sort'] ?? 'cambios')));
$sortDirection = strtolower(trim((string) ($_GET['energia-dir'] ?? 'desc'))) === 'asc' ? 'ASC' : 'DESC';
$sortColumns = [
    'id' => 'c.id',
    'registro' => 'c.created_at',
    'fecha_real' => 'c.fecha_real_entrada',
    'cambios' => 'c.updated_at',
    'altas_bajas' => 'c.fecha_alta',
    'cliente' => 'c.cliente_nombre',
    'cups' => 'c.cups',
    'cia_tarifa' => 'co.nombre',
    'comercial' => 'ou.name',
    'gerencia' => 'g.nombre',
    'servicio' => 'c.servicio',
    'estado' => 'c.estado',
];
if (!isset($sortColumns[$sortKey])) {
    $sortKey = 'cambios';
}
$sortSql = $sortColumns[$sortKey];
$serviceLabels = energia_service_labels();
$statusOptions = array_values(array_filter(energia_estados($pdo), static fn(array $status): bool => (int) ($status['activo'] ?? 1) === 1));
$bulkOwnerOptions = energia_people_filters($pdo)['comerciales'] ?? [];
$statusMetaByKey = [];
foreach ($statusOptions as $statusMeta) {
    $statusKey = (string) ($statusMeta['clave'] ?? '');
    $statusColor = trim((string) ($statusMeta['color'] ?? ''));
    $statusMetaByKey[$statusKey] = [
        'nombre' => (string) ($statusMeta['nombre'] ?? $statusKey),
        'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', $statusColor) ? $statusColor : '',
        'requires_motive' => (int) ($statusMeta['requires_motive'] ?? 0) === 1,
        'requires_operational_date' => (int) ($statusMeta['requires_operational_date'] ?? 0) === 1,
        'transition_kind' => (string) ($statusMeta['transition_kind'] ?? 'normal'),
    ];
}
$statusPolicyJson = json_encode(array_map(static fn(array $meta): array => [
    'requires_motive' => !empty($meta['requires_motive']),
    'requires_operational_date' => !empty($meta['requires_operational_date']),
    'transition_kind' => (string) ($meta['transition_kind'] ?? 'normal'),
], $statusMetaByKey), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
$accessScope = energia_contract_access_scope(
    $pdo,
    (int) ($current_user_id ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0),
    $groupId,
    'c',
    'energia_table_access'
);
$where = array_merge((array) ($accessScope['where'] ?? []), (array) ($roleFilters['where'] ?? []));
$params = array_merge((array) ($accessScope['params'] ?? []), (array) ($roleFilters['params'] ?? []));
$where[] = $showArchived ? energia_contract_archived_where($pdo, 'c') : energia_contract_active_where($pdo, 'c');
if ($q !== '') {
    $where[] = '(c.contrato_ref LIKE :q OR COALESCE(c.referencia_externa, "") LIKE :q OR COALESCE(c.referencia_comercializadora, "") LIKE :q OR c.cliente_nombre LIKE :q OR COALESCE(c.cliente_doc, "") LIKE :q OR COALESCE(c.cups, "") LIKE :q OR COALESCE(c.cups_gas, "") LIKE :q)';
    $params[':q'] = '%' . $q . '%';
}
if ($estado !== '') {
    $where[] = 'c.estado = :estado';
    $params[':estado'] = $estado;
}
if ($servicio !== '') {
    $where[] = 'c.servicio = :servicio';
    $params[':servicio'] = $servicio;
}
if ($desde !== '') {
    $where[] = 'c.fecha_alta >= :desde';
    $params[':desde'] = $desde;
}
if ($hasta !== '') {
    $where[] = 'c.fecha_alta <= :hasta';
    $params[':hasta'] = $hasta;
}
if ($clientId > 0) {
    $where[] = 'c.client_id = :client_id';
    $params[':client_id'] = $clientId;
}
if ($carrierId > 0) {
    $where[] = 'c.comercializadora_id = :carrier_id';
    $params[':carrier_id'] = $carrierId;
}
if ($gerenciaId > 0) {
    $where[] = 'c.gerencia_id = :gerencia_id';
    $params[':gerencia_id'] = $gerenciaId;
}
if ($carrierPaymentPending) {
    $where[] = 'COALESCE(c.comision_pagada_comercializadora, 0) <> 1';
}
if ($tagId > 0 && energia_table_exists($pdo, 'mod_energia_contrato_etiquetas')) {
    $where[] = 'EXISTS (SELECT 1 FROM mod_energia_contrato_etiquetas ct WHERE ct.contrato_id = c.id AND ct.etiqueta_id = :tag_id)';
    $params[':tag_id'] = $tagId;
}
$supportsBlocked = energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado');
if ($kpiFilter === 'tramite') {
    $where[] = 'LOWER(COALESCE(c.estado, "")) IN ("borrador", "pendiente", "validacion", "tramite", "en_tramite")';
} elseif ($kpiFilter === 'incidencias') {
    $where[] = 'LOWER(COALESCE(c.estado, "")) LIKE "%inciden%"';
} elseif ($kpiFilter === 'documentacion') {
    $where[] = 'LOWER(COALESCE(c.estado, "")) LIKE "%document%"';
} elseif ($kpiFilter === 'desbloqueos') {
    $where[] = $supportsBlocked ? 'COALESCE(c.bloqueado, 0) = 1' : '1 = 0';
} elseif ($kpiFilter === 'vencen_30') {
    $renewalSnapshot = energia_vencimientos_snapshot($pdo, [
        'director_user_id' => (int) ($_GET['energia-director'] ?? $_GET['director_user_id'] ?? 0),
        'manager_user_id' => (int) ($_GET['energia-manager'] ?? $_GET['manager_user_id'] ?? 0),
        'owner_user_id' => (int) ($_GET['energia-owner'] ?? $_GET['owner_user_id'] ?? 0),
        'q' => $q,
        'estado' => $estado,
        'servicio' => $servicio,
        'client_id' => $clientId,
        'comercializadora_id' => $carrierId,
        'scope' => 'vencen_30',
    ], 1, 1000);
    $renewalIds = array_values(array_unique(array_filter(array_map(static fn(array $row): int => (int) ($row['id'] ?? 0), (array) ($renewalSnapshot['rows'] ?? [])))));
    if ($renewalIds === []) {
        $where[] = '1 = 0';
    } else {
        $placeholders = [];
        foreach ($renewalIds as $index => $renewalId) {
            $placeholder = ':kpi_renewal_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $renewalId;
        }
        $where[] = 'c.id IN (' . implode(', ', $placeholders) . ')';
    }
}
$fromSql = ' FROM mod_energia_contratos c LEFT JOIN mod_energia_comercializadoras co ON co.id=c.comercializadora_id LEFT JOIN mod_energia_comercializadoras cog ON cog.id=c.comercializadora_gas_id LEFT JOIN mod_energia_gerencias g ON g.id=c.gerencia_id LEFT JOIN users du ON du.id=g.director_user_id LEFT JOIN users mu ON mu.id=g.manager_user_id LEFT JOIN users ou ON ou.id=c.owner_user_id';
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$countStmt = $pdo->prepare('SELECT COUNT(*)' . $fromSql . $whereSql);
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$sql = 'SELECT c.*, co.nombre AS comercializadora_nombre, cog.nombre AS comercializadora_gas_nombre, g.nombre AS gerencia_nombre, du.name AS director_nombre, mu.name AS gerente_nombre, ou.name AS comercial_nombre' . $fromSql;
$sql .= $whereSql;
$sql .= ' ORDER BY ' . ($showArchived ? 'c.deleted_at DESC, ' : '') . $sortSql . ' ' . $sortDirection . ', c.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$colspan = 14 + ($canSeeSensitive ? 1 : 0) + ($supportsBlocked ? 1 : 0) + ($showArchived ? 1 : 0) + 1;
$tableFilterInclude = '#energia-q,#energia-estado,#energia-servicio,#energia-gerencia,#energia-director,#energia-manager,#energia-owner,#energia-desde,#energia-hasta,#energia-client-id-filter,#energia-archived,#energia-carrier-id-filter,#energia-carrier-payment-pending,#energia-tag-filter,#energia-kpi-filter';
$sortHeader = static function (string $key, string $label) use ($sortKey, $sortDirection, $tableFilterInclude): string {
    $active = $sortKey === $key;
    $nextDirection = $active && $sortDirection === 'ASC' ? 'desc' : 'asc';
    $indicator = !$active ? '↕' : ($sortDirection === 'ASC' ? '↑' : '↓');
    return '<button type="button" hx-get="router.php?view=energia_contratos_table&amp;energia-sort=' . s($key) . '&amp;energia-dir=' . $nextDirection . '&amp;energia-page=1" hx-target="#energia-contract-list-region" hx-swap="outerHTML" hx-include="' . s($tableFilterInclude) . '" class="inline-flex items-center gap-1 hover:text-primary" aria-label="Ordenar por ' . s($label) . '">' . s($label) . ' <span class="text-[9px]">' . $indicator . '</span></button>';
};
$paginationUrl = 'router.php?view=energia_contratos_table';
ob_start();
?>
  <span class="label-mono text-[10px] text-secondary">Página <?php echo $page; ?> de <?php echo $totalPages; ?></span>
  <button <?php echo $page > 1 ? '' : 'disabled'; ?> hx-get="<?php echo s($paginationUrl); ?>" hx-target="#energia-contract-list-region" hx-include="<?php echo s($tableFilterInclude); ?>,#energia-page,#energia-sort,#energia-dir" onclick="document.getElementById('energia-page').value='<?php echo max(1, $page - 1); ?>'" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] <?php echo $page > 1 ? 'text-primary hover:text-tertiary' : 'text-secondary/40'; ?>">Anterior</button>
  <button <?php echo $page < $totalPages ? '' : 'disabled'; ?> hx-get="<?php echo s($paginationUrl); ?>" hx-target="#energia-contract-list-region" hx-include="<?php echo s($tableFilterInclude); ?>,#energia-page,#energia-sort,#energia-dir" onclick="document.getElementById('energia-page').value='<?php echo min($totalPages, $page + 1); ?>'" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] <?php echo $page < $totalPages ? 'text-primary hover:text-tertiary' : 'text-secondary/40'; ?>">Siguiente</button>
<?php
$tableFooterNav = trim((string) ob_get_clean());
ob_start();
$tableFooterSummary = 'Mostrando ' . count($rows) . ' de ' . $totalRows . ' contratos';
$tableFooterClass = 'mt-3 px-4 py-3';
$tableFooterId = 'energia-contracts-table-footer';
$tableFooterAttributes = ['data-core-list-footer-scope' => 'energia'];
$tableFooterSummaryAttributes = ['aria-live' => 'polite'];
include __DIR__ . '/../../../views/partials/core_table_footer.php';
$tableFooterHtml = trim((string) ob_get_clean());
?>
<style>
  #energia-table-wrap.energia-contract-table th { padding: .6rem .7rem; font-size: 9px; white-space: nowrap; }
  #energia-table-wrap.energia-contract-table td { padding: .58rem .7rem; }
  #energia-table-wrap.energia-contract-table table { min-width: 980px; }
</style>
<div id="energia-contract-list-region" data-core-select-engine="native">
<div id="energia-table-wrap" data-ds-component="core-table" class="energia-contract-table bg-surface rounded-lg border border-secondary/10 overflow-visible">
  <input id="energia-sort" type="hidden" name="energia-sort" value="<?php echo s($sortKey); ?>">
  <input id="energia-dir" type="hidden" name="energia-dir" value="<?php echo strtolower($sortDirection); ?>">
  <div class="px-4 py-3 border-b border-secondary/10 flex flex-wrap items-center justify-end gap-3">
    <?php if (!$showArchived && ($canEditState || $canEdit)): ?>
      <div id="energia-bulk-actions" class="hidden w-full flex flex-wrap items-center justify-end gap-2">
        <span data-energia-bulk-count class="mr-auto label-mono text-[10px] text-secondary">Acciones masivas · 0 contratos seleccionados</span>
        <?php if ($canEditState): ?><form hx-post="router.php?view=energia_contratos&action=bulk_update_contracts" hx-target="#main-content" hx-include="#energia-table-wrap [data-energia-row-select]:checked" x-data='{status: <?php echo json_encode((string) ($statusOptions[0]['clave'] ?? '')); ?>, policies: <?php echo $statusPolicyJson; ?>}' class="flex flex-wrap items-center justify-end gap-2"><input type="hidden" name="operation" value="estado"><select name="status" x-model="status" data-core-select data-core-select-engine="native" class="min-w-[11rem] rounded-md border border-secondary/20 bg-neutral px-2 py-2 text-xs text-primary"><?php foreach ($statusOptions as $bulkStatus): ?><option value="<?php echo s((string) ($bulkStatus['clave'] ?? '')); ?>"><?php echo s((string) ($bulkStatus['nombre'] ?? '')); ?></option><?php endforeach; ?></select><label x-show="policies[status] && policies[status].requires_operational_date" x-cloak><span class="sr-only">Fecha operativa</span><input type="date" name="status_date" :required="policies[status] && policies[status].requires_operational_date" class="rounded-md border border-secondary/20 bg-neutral px-2 py-2 text-xs text-primary"></label><label x-show="policies[status] && policies[status].requires_motive" x-cloak><span class="sr-only">Motivo operativo</span><input name="incident_motive" :required="policies[status] && policies[status].requires_motive" placeholder="Motivo operativo" class="min-w-[13rem] rounded-md border border-secondary/20 bg-neutral px-2 py-2 text-xs text-primary"></label><select x-show="policies[status] && policies[status].transition_kind === 'incident'" x-cloak name="incident_priority" data-core-select data-core-select-engine="native" class="rounded-md border border-secondary/20 bg-neutral px-2 py-2 text-xs text-primary"><option value="media">Prioridad media</option><option value="alta">Prioridad alta</option><option value="critica">Prioridad crítica</option></select><button class="rounded-md bg-tertiary px-3 py-2 label-mono text-[9px] text-white">Cambiar estado</button></form><?php endif; ?>
        <?php if ($canEdit): ?><form hx-post="router.php?view=energia_contratos&action=bulk_update_contracts" hx-target="#main-content" hx-include="#energia-table-wrap [data-energia-row-select]:checked" class="flex items-center gap-2"><input type="hidden" name="operation" value="comercial"><select name="owner_user_id" data-core-select data-core-select-engine="native" class="min-w-[11rem] rounded-md border border-secondary/20 bg-neutral px-2 py-2 text-xs text-primary"><option value="">Reasignar a comercial</option><?php foreach ($bulkOwnerOptions as $bulkOwner): ?><option value="<?php echo (int) ($bulkOwner['id'] ?? 0); ?>"><?php echo s((string) ($bulkOwner['name'] ?? '')); ?></option><?php endforeach; ?></select><button class="rounded-md border border-secondary/20 px-3 py-2 label-mono text-[9px] text-primary">Reasignar</button></form><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="overflow-x-auto">
    <table data-ds-component="table" class="w-full text-left border-collapse min-w-[980px]">
      <thead><tr class="bg-neutral/40 border-b border-secondary/10">
        <th class="px-4 py-3 label-mono text-secondary"><input type="checkbox" aria-label="Seleccionar contratos de la página" data-energia-select-all></th>
        <th class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('id', 'ID'); ?></th>
        <th data-energia-column="registro" class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('registro', 'Registro'); ?></th>
        <th data-energia-column="fecha_real" class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('fecha_real', 'F. real'); ?></th>
        <th data-energia-column="cambios" class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('cambios', 'Últ. cambio'); ?></th>
        <th data-energia-column="altas_bajas" class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('altas_bajas', 'F. alta / baja'); ?></th>
        <th class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('cliente', 'Cliente'); ?></th>
        <?php if ($canSeeSensitive): ?><th data-energia-column="cups" class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('cups', 'CUPS'); ?></th><?php endif; ?>
        <th data-energia-column="cia_tarifa" class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('cia_tarifa', 'Cía / tarifa'); ?></th>
        <th data-energia-column="comercial" class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('comercial', 'Comercial'); ?></th>
        <th data-energia-column="mantenimiento" class="px-4 py-3 label-mono text-secondary">Mant.</th>
        <th data-energia-column="gerencia" class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('gerencia', 'Gerencia'); ?></th>
        <th data-energia-column="responsables" class="px-4 py-3 label-mono text-secondary">Responsables</th>
        <th data-energia-column="servicio" class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('servicio', 'Servicio'); ?></th>
        <th class="px-4 py-3 label-mono text-secondary"><?php echo $sortHeader('estado', 'Estado'); ?></th>
        <?php if ($supportsBlocked): ?><th data-energia-column="control" class="px-4 py-3 label-mono text-secondary">Control</th><?php endif; ?>
        <?php if ($showArchived): ?><th class="px-4 py-3 label-mono text-secondary">Archivado</th><?php endif; ?>
        <th class="px-4 py-3 label-mono text-secondary text-right">Acciones</th>
      </tr></thead>
      <tbody class="divide-y divide-secondary/10">
      <?php if (!$rows): ?><tr><td colspan="<?php echo $colspan; ?>" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No se encontraron contratos.</td></tr><?php endif; ?>
      <?php foreach ($rows as $r): $purgeGuard = $showArchived ? energia_contract_purge_guard($pdo, (int) ($r['id'] ?? 0)) : ['allowed' => false, 'reason' => '']; $statusKey = (string) ($r['estado'] ?? ''); $statusColor = (string) ($statusMetaByKey[$statusKey]['color'] ?? ''); $statusName = (string) ($statusMetaByKey[$statusKey]['nombre'] ?? $statusKey); $rowDatos = json_decode((string) ($r['datos_json'] ?? ''), true); $rowDatos = is_array($rowDatos) ? $rowDatos : []; $mantiene = strtolower(trim((string) ($rowDatos['mantenimiento'] ?? 'si'))) !== 'no'; ?>
        <tr class="hover:bg-neutral/20 transition-colors">
          <td class="px-4 py-3"><input type="checkbox" name="ids[]" value="<?php echo (int) $r['id']; ?>" aria-label="Seleccionar contrato <?php echo s((string) $r['contrato_ref']); ?>" data-energia-row-select></td>
          <td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo (int)$r['id']; ?></td>
          <td data-energia-column="registro" class="px-4 py-3"><button type="button" hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) $r['id']; ?>" hx-target="#main-content" class="block text-left transition-colors hover:text-tertiary" aria-label="Abrir vista previa del contrato <?php echo s((string) $r['contrato_ref']); ?>"><p class="font-semibold text-sm text-primary"><?php echo s((string)$r['contrato_ref']); ?></p><p class="label-mono text-[9px] text-secondary"><?php echo s(energia_format_datetime((string) ($r['created_at'] ?? ''))); ?></p></button></td>
          <td data-energia-column="fecha_real" class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s((string) ($r['fecha_real_entrada'] ?? '') ?: '—'); ?></td>
          <td data-energia-column="cambios" class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s(energia_format_datetime((string) ($r['updated_at'] ?? ''))); ?></td>
          <td data-energia-column="altas_bajas" class="px-4 py-3 label-mono text-[10px]"><p class="text-emerald-700"><?php echo s((string) ($r['fecha_alta'] ?? '') ?: '—'); ?></p><p class="mt-1 text-rose-700"><?php echo s((string) (($r['fecha_baja'] ?? '') ?: ($r['fecha_cancelacion'] ?? '')) ?: '—'); ?></p></td>
          <td class="px-4 py-3 text-sm text-primary">
            <?php if (!empty($r['client_id'])): ?>
              <button hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $r['client_id']; ?>&tab=vista_general" hx-target="#main-content" data-core-hover-card="1" data-hover-entity-type="client" data-hover-entity-id="<?php echo (int) $r['client_id']; ?>" class="text-left hover:text-tertiary transition-colors">
                <p class="font-semibold text-sm"><?php echo s((string) $r['cliente_nombre']); ?></p>
                <p class="label-mono text-[9px] text-secondary">Cliente CRM #<?php echo (int) $r['client_id']; ?></p>
              </button>
            <?php else: ?>
              <p class="font-semibold text-sm"><?php echo s((string) $r['cliente_nombre']); ?></p>
              <p class="label-mono text-[9px] text-amber-700">Sin cliente CRM</p>
            <?php endif; ?>
          </td>
          <?php if ($canSeeSensitive): ?><td data-energia-column="cups" class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s(trim(implode(' / ', array_values(array_filter([(string)($r['cups'] ?? ''), (string)($r['cups_gas'] ?? '')], static fn(string $v): bool => $v !== ''))))); ?></td><?php endif; ?>
          <td data-energia-column="cia_tarifa" class="px-4 py-3 text-sm text-secondary"><p class="font-semibold text-primary"><?php echo s(trim(implode(' / ', array_values(array_filter([(string)($r['comercializadora_nombre'] ?? ''), (string)($r['comercializadora_gas_nombre'] ?? '')], static fn(string $v): bool => $v !== '')))) ?: '-'); ?></p><p class="label-mono text-[9px] text-secondary"><?php echo s(trim(implode(' / ', array_values(array_filter([(string)($r['tarifa'] ?? ''), (string)($r['tarifa_gas'] ?? '')], static fn(string $v): bool => $v !== '')))) ?: 'Sin tarifa'); ?></p></td>
          <td data-energia-column="comercial" class="px-4 py-3 text-sm text-secondary"><?php if ((int) ($r['owner_user_id'] ?? 0) > 0): ?><span tabindex="0" data-core-hover-card="1" data-hover-entity-type="user" data-hover-entity-id="<?php echo (int) $r['owner_user_id']; ?>" class="inline-flex cursor-default hover:text-tertiary"><?php echo s((string) ($r['comercial_nombre'] ?? '') ?: 'Sin asignar'); ?></span><?php else: ?>Sin asignar<?php endif; ?></td>
          <td data-energia-column="mantenimiento" class="px-4 py-3"><span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo $mantiene ? 'border-violet-500/30 text-violet-700' : 'border-secondary/20 text-secondary'; ?>"><?php echo $mantiene ? 'Mant.' : '—'; ?></span></td>
          <td data-energia-column="gerencia" class="px-4 py-3 text-sm text-secondary"><?php echo s((string)($r['gerencia_nombre'] ?? '-')); ?></td>
          <td data-energia-column="responsables" class="px-4 py-3 text-sm text-secondary"><?php echo s(trim(implode(' / ', array_values(array_filter([trim((string)($r['director_nombre'] ?? '')) !== '' ? 'Dir. ' . trim((string)($r['director_nombre'] ?? '')) : '', trim((string)($r['gerente_nombre'] ?? '')) !== '' ? 'Ger. ' . trim((string)($r['gerente_nombre'] ?? '')) : '', trim((string)($r['comercial_nombre'] ?? '')) !== '' ? 'Com. ' . trim((string)($r['comercial_nombre'] ?? '')) : ''], static fn(string $value): bool => $value !== '')))) ?: '-'); ?></td>
          <td data-energia-column="servicio" class="px-4 py-3"><span class="label-mono text-[9px] uppercase"><?php echo s($serviceLabels[(string)$r['servicio']] ?? (string)$r['servicio']); ?></span><?php if (!empty($r['fecha_activacion']) || !empty($r['fecha_cancelacion'])): ?><p class="label-mono text-[9px] text-secondary mt-1"><?php echo s((string)($r['fecha_activacion'] ?: $r['fecha_cancelacion'])); ?></p><?php endif; ?></td>
          <td class="px-4 py-3">
            <div class="flex items-center gap-2">
              <span data-energia-status-dot class="w-2 h-2 rounded-full shrink-0 <?php echo $statusColor === '' ? 'bg-secondary/40' : ''; ?>" <?php echo $statusColor !== '' ? 'style="background-color: ' . s($statusColor) . '"' : ''; ?>></span>
              <?php if ($canEditState): ?><form class="inline"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><input type="hidden" name="source" value="tabla"><select name="status" data-core-select data-energia-inline-status hx-post="router.php?view=energia_contratos&action=update_contract_status" hx-trigger="change" hx-target="#main-content" hx-include="closest form" class="min-w-[130px] bg-neutral px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px]" <?php echo $statusColor !== '' ? 'style="border-color: ' . s($statusColor) . '"' : ''; ?> aria-label="Cambiar estado del contrato <?php echo s((string) $r['contrato_ref']); ?>"><?php foreach ($statusOptions as $statusMeta): $optionKey = (string) ($statusMeta['clave'] ?? ''); $optionColor = (string) ($statusMetaByKey[$optionKey]['color'] ?? ''); $needsWorkflow = !empty($statusMetaByKey[$optionKey]['requires_motive']) || !empty($statusMetaByKey[$optionKey]['requires_operational_date']); ?><option value="<?php echo s($optionKey); ?>" data-energia-status-color="<?php echo s($optionColor); ?>" <?php echo $statusKey === $optionKey ? 'selected' : ''; ?> <?php echo $needsWorkflow && $statusKey !== $optionKey ? 'disabled' : ''; ?>><?php echo s((string) $statusMeta['nombre'] . ($needsWorkflow && $statusKey !== $optionKey ? ' · abrir expediente' : '')); ?></option><?php endforeach; ?></select></form><?php else: ?><span class="inline-flex px-2 py-1 rounded-xs border border-secondary/20 label-mono text-[9px]" <?php echo $statusColor !== '' ? 'style="border-color: ' . s($statusColor) . '"' : ''; ?>><?php echo s($statusName); ?></span><?php endif; ?>
            </div>
          </td>
          <?php if ($supportsBlocked): ?><td data-energia-column="control" class="px-4 py-3"><?php if ((int) ($r['bloqueado'] ?? 0) === 1): ?><span class="inline-flex px-2 py-1 rounded-xs border border-amber-500/30 text-amber-700 label-mono text-[9px]">Bloqueado</span><?php else: ?><span class="label-mono text-[9px] text-secondary">Normal</span><?php endif; ?></td><?php endif; ?>
          <?php if ($showArchived): ?><td class="px-4 py-3 label-mono text-[10px] text-secondary"><?php echo s(energia_format_datetime((string) ($r['deleted_at'] ?? ''))); ?></td><?php endif; ?>
          <td class="px-4 py-3 text-right"><div class="flex items-center justify-end gap-2">
            <button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int)$r['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Ver</button>
            <?php if (!$showArchived && $canCreate): ?><button hx-get="router.php?view=energia_contrato_form&renew_from=<?php echo (int)$r['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-emerald-500/30 text-emerald-700 label-mono text-[9px]">Renovar</button><?php endif; ?>
            <?php if (!$showArchived && $canEdit): ?><button hx-get="router.php?view=energia_contrato_form&id=<?php echo (int)$r['id']; ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Editar</button><?php endif; ?>
            <?php if (!$showArchived && $canEdit && (int) ($r['client_id'] ?? 0) <= 0): ?><form hx-post="router.php?view=energia_contratos&action=sync_contract_client" hx-target="#main-content" class="inline"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><button type="submit" class="px-3 py-1 rounded-xs border border-amber-500/30 text-amber-700 label-mono text-[9px]">Vincular cliente</button></form><?php endif; ?>
            <?php if ($canDelete && !$showArchived): ?><form hx-post="router.php?view=energia_contratos&action=delete_contract" hx-target="#main-content" hx-confirm="¿Archivar contrato?" class="inline"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><button type="submit" class="px-3 py-1 rounded-xs border border-red-500/30 text-red-700 label-mono text-[9px]">Archivar</button></form><?php endif; ?>
            <?php if ($canDelete && $showArchived): ?><form hx-post="router.php?view=energia_contratos&action=restore_contract" hx-target="#main-content" hx-confirm="¿Restaurar contrato?" class="inline"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><button type="submit" class="px-3 py-1 rounded-xs border border-emerald-500/30 text-emerald-700 label-mono text-[9px]">Restaurar</button></form><?php endif; ?>
            <?php if ($canDelete && $showArchived): ?><form hx-post="router.php?view=energia_contratos&action=purge_contract" hx-target="#main-content" <?php echo !empty($purgeGuard['allowed']) ? 'hx-confirm="¿Purgar permanentemente este contrato archivado? Esta acción no se puede deshacer."' : ''; ?> class="inline"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><button type="submit" class="px-3 py-1 rounded-xs border border-rose-500/30 text-rose-700 label-mono text-[9px] <?php echo empty($purgeGuard['allowed']) ? 'opacity-50 cursor-not-allowed' : ''; ?>" <?php echo empty($purgeGuard['allowed']) ? 'disabled title="' . s((string) ($purgeGuard['reason'] ?? 'No se puede purgar.')) . '"' : ''; ?>>Purgar</button></form><?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php echo $tableFooterHtml; ?>
</div>
<script>
(() => {
  const wrap = document.getElementById('energia-table-wrap');
  if (!wrap) return;
  const storageKey = 'energia.contract-table.columns';
  const saved = JSON.parse(window.localStorage.getItem(storageKey) || '{}');
  const compactByDefault = new Set(['gerencia', 'responsables', 'servicio', 'control']);
  const applyColumn = (key, visible) => wrap.querySelectorAll('[data-energia-column="' + key + '"]').forEach((node) => { node.classList.toggle('hidden', !visible); });
  document.querySelectorAll('[data-energia-column-toggle]').forEach((input) => {
    const key = input.dataset.energiaColumnToggle;
    input.checked = Object.prototype.hasOwnProperty.call(saved, key) ? saved[key] !== false : !compactByDefault.has(key);
    applyColumn(key, input.checked);
    if (input.dataset.energiaColumnMounted === '1') return;
    input.dataset.energiaColumnMounted = '1';
    input.addEventListener('change', () => { saved[key] = input.checked; window.localStorage.setItem(storageKey, JSON.stringify(saved)); applyColumn(key, input.checked); });
  });
  const selectAll = wrap.querySelector('[data-energia-select-all]');
  const bulkActions = wrap.querySelector('#energia-bulk-actions');
  const bulkCount = wrap.querySelector('[data-energia-bulk-count]');
  const syncBulkActions = () => {
    const selected = Array.from(wrap.querySelectorAll('[data-energia-row-select]:checked'));
    if (bulkActions) bulkActions.classList.toggle('hidden', selected.length === 0);
    if (bulkCount) bulkCount.textContent = 'Acciones masivas · ' + selected.length + (selected.length === 1 ? ' contrato seleccionado' : ' contratos seleccionados');
    if (selectAll) {
      const all = wrap.querySelectorAll('[data-energia-row-select]');
      selectAll.checked = all.length > 0 && selected.length === all.length;
      selectAll.indeterminate = selected.length > 0 && selected.length < all.length;
    }
  };
  if (selectAll) selectAll.addEventListener('change', () => { wrap.querySelectorAll('[data-energia-row-select]').forEach((input) => { input.checked = selectAll.checked; }); syncBulkActions(); });
  wrap.querySelectorAll('[data-energia-row-select]').forEach((input) => input.addEventListener('change', syncBulkActions));
  syncBulkActions();
  const applyStatusAppearance = (select) => {
    const color = select.selectedOptions[0]?.dataset.energiaStatusColor || '';
    select.style.borderColor = color;
    const dot = select.parentElement?.querySelector('[data-energia-status-dot]');
    if (dot) {
      dot.style.backgroundColor = color;
      dot.classList.toggle('bg-secondary/40', !color);
    }
  };
  wrap.querySelectorAll('[data-energia-inline-status]').forEach((select) => {
    applyStatusAppearance(select);
    select.addEventListener('change', () => applyStatusAppearance(select));
  });
})();
</script>
