<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../actions/_common.php';
$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = trim((string) ($module_action_result['message'] ?? ''));
}
$modo = strtolower(trim((string) ($_GET['modo'] ?? 'lista')));
$modo = in_array($modo, ['lista', 'kanban'], true) ? $modo : 'lista';
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canManageStates = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_estados.gestionar', $groupId);
$canCreateContract = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_contratos.crear', $groupId);
$canManageAdmin = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_admin.gestionar', $groupId);
$showArchived = (int) ($_GET['archived'] ?? 0) === 1;
$canToggleArchived = energia_table_has_column($pdo, 'mod_energia_contratos', 'deleted_at');
if ($showArchived) {
    $modo = 'lista';
}
$focusedClientId = (int) ($_GET['client_id'] ?? 0);
$focusedClientLabel = '';
$serviceLabels = energia_service_labels();
$serviceKeys = energia_service_keys();
$peopleFilters = energia_people_filters($pdo);
$hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
$selectedDirectorUserId = (int) ($_GET['director_user_id'] ?? 0);
$selectedManagerUserId = (int) ($_GET['manager_user_id'] ?? 0);
$selectedOwnerUserId = (int) ($_GET['owner_user_id'] ?? 0);
$selectedCarrierId = (int) ($_GET['carrier_id'] ?? 0);
$carrierPaymentPending = (int) ($_GET['carrier_payment_pending'] ?? 0) === 1;
$selectedQuery = trim((string) ($_GET['energia-q'] ?? ''));
$selectedEstado = trim((string) ($_GET['energia-estado'] ?? ''));
$selectedServicio = trim((string) ($_GET['energia-servicio'] ?? ''));
$selectedTagId = (int) ($_GET['energia-tag-filter'] ?? $_GET['tag_id'] ?? 0);
$selectedDesde = trim((string) ($_GET['energia-desde'] ?? ''));
$selectedHasta = trim((string) ($_GET['energia-hasta'] ?? ''));
// La vista operativa parte siempre del mes en curso. Las fechas siguen siendo
// editables para consultas históricas, pero no dejamos un listado global como
// estado inicial porque resulta demasiado ruidoso para el comercial.
$currentMonthStart = date('Y-m-01');
$currentMonthEnd = date('Y-m-t');
$currentToday = date('Y-m-d');
$currentWeekStart = date('Y-m-d', strtotime('-' . ((int) date('N') - 1) . ' days'));
$currentWeekEnd = date('Y-m-d', strtotime($currentWeekStart . ' +6 days'));
$selectedKpiFilter = trim((string) ($_GET['energia-kpi-filter'] ?? ''));
if (!in_array($selectedKpiFilter, ['tramite', 'incidencias', 'documentacion', 'vencen_30', 'desbloqueos'], true)) {
    $selectedKpiFilter = '';
}
if (!$showArchived && $selectedDesde === '' && $selectedHasta === '') {
    $selectedDesde = $currentMonthStart;
    $selectedHasta = $currentMonthEnd;
}
$roleFiltersRequested = $selectedDirectorUserId > 0 || $selectedManagerUserId > 0 || $selectedOwnerUserId > 0;
if (!$roleFiltersRequested && isset($current_user_id) && (int) $current_user_id > 0) {
    $scope = energia_default_scope_filters($pdo, (int) $current_user_id, $groupId);
    $selectedDirectorUserId = (int) (($scope['filters']['director_user_id'] ?? 0));
    $selectedManagerUserId = (int) (($scope['filters']['manager_user_id'] ?? 0));
    $selectedOwnerUserId = (int) (($scope['filters']['owner_user_id'] ?? 0));
}
$roleScopeFilters = [
    'director_user_id' => $selectedDirectorUserId,
    'manager_user_id' => $selectedManagerUserId,
    'owner_user_id' => $selectedOwnerUserId,
];
$hasDuplicateBlock = energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado');
$duplicateReviews = $hasDuplicateBlock ? energia_duplicate_reviews_snapshot($pdo, $roleScopeFilters, 1) : ['pending_count' => 0];
$pendingDuplicateReviews = (int) ($duplicateReviews['pending_count'] ?? 0);
$renewalSnapshot = energia_vencimientos_snapshot($pdo, $roleScopeFilters + ['scope' => 'todos'], 1, 1000);
$pendingRenewalCount = (int) (($renewalSnapshot['summary']['pendientes_renovar'] ?? 0));
$overdueRenewalCount = (int) (($renewalSnapshot['summary']['vencidos'] ?? 0));
if ($focusedClientId > 0) {
    try {
        $clientStmt = $pdo->prepare('SELECT name FROM clients WHERE id = ? LIMIT 1');
        $clientStmt->execute([$focusedClientId]);
        $focusedClientLabel = trim((string) $clientStmt->fetchColumn());
    } catch (Throwable $e) {
        $focusedClientLabel = '';
    }
}
$focusedCarrierLabel = '';
if ($selectedCarrierId > 0) {
    try {
        $carrierStmt = $pdo->prepare('SELECT nombre FROM mod_energia_comercializadoras WHERE id = ? LIMIT 1');
        $carrierStmt->execute([$selectedCarrierId]);
        $focusedCarrierLabel = trim((string) $carrierStmt->fetchColumn());
    } catch (Throwable $e) {
        $focusedCarrierLabel = '';
    }
}
$estados = array_values(array_filter(energia_estados($pdo), static fn(array $e): bool => (int) ($e['activo'] ?? 1) === 1));
$gerencias = $pdo->query('SELECT id, nombre FROM mod_energia_gerencias WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$comercializadoras = $pdo->query('SELECT id, nombre FROM mod_energia_comercializadoras WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$contractTags = energia_table_exists($pdo, 'mod_energia_etiquetas') ? ($pdo->query('SELECT id, nombre, color FROM mod_energia_etiquetas WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
$selectedGerenciaId = (int) ($_GET['gerencia_id'] ?? 0);
$metricas = ['altas_mes' => 0, 'tramite' => 0, 'incidencias' => 0, 'documentacion' => 0];
try {
    $metricRole = energia_contract_role_filters($pdo, $roleScopeFilters);
    $metricAccess = energia_contract_access_scope(
        $pdo,
        (int) ($current_user_id ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0),
        $groupId,
        'c',
        'energia_metrics_access'
    );
    $metricWhere = array_merge((array) ($metricAccess['where'] ?? []), (array) ($metricRole['where'] ?? []));
    $metricParams = array_merge((array) ($metricAccess['params'] ?? []), (array) ($metricRole['params'] ?? []));
    $metricWhere[] = energia_contract_active_where($pdo, 'c');
    $metricParams[':inicio_mes'] = date('Y-m-01');
    $metricSql = 'SELECT
        SUM(CASE WHEN c.fecha_alta >= :inicio_mes THEN 1 ELSE 0 END) AS altas_mes,
        SUM(CASE WHEN LOWER(COALESCE(c.estado, "")) IN ("borrador", "pendiente", "validacion", "tramite", "en_tramite") THEN 1 ELSE 0 END) AS tramite,
        SUM(CASE WHEN LOWER(COALESCE(c.estado, "")) LIKE "%inciden%" THEN 1 ELSE 0 END) AS incidencias,
        SUM(CASE WHEN LOWER(COALESCE(c.estado, "")) LIKE "%document%" THEN 1 ELSE 0 END) AS documentacion
        FROM mod_energia_contratos c LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id
        WHERE ' . implode(' AND ', $metricWhere);
    $metricStmt = $pdo->prepare($metricSql);
    $metricStmt->execute($metricParams);
    $metricas = array_merge($metricas, $metricStmt->fetch(PDO::FETCH_ASSOC) ?: []);
} catch (Throwable $e) {
    // La vista sigue disponible aunque una instalación antigua aún no tenga todos los índices o columnas.
}
?>
<style>
  /* Panel operativo: compacto y escaneable, inspirado en la densidad de Iberlux
     sin salir del sistema visual de NEXGestión. */
  .energia-contracts-dashboard { --energia-accent: var(--color-tertiary, #3b82f6); }
  .energia-contracts-dashboard .energia-contract-toolbar { align-items: center; }
  .energia-contracts-dashboard .energia-contract-title { font-size: clamp(1.45rem, 2.1vw, 2rem); line-height: 1.08; letter-spacing: -.025em; }
  .energia-contracts-dashboard .energia-contract-subtitle { max-width: 38rem; font-size: .8125rem; line-height: 1.35; }
  .energia-contracts-dashboard .energia-contract-actions { gap: .375rem; }
  .energia-contracts-dashboard .energia-contract-actions > .inline-flex { min-height: 2.25rem; padding: .1875rem; }
  .energia-contracts-dashboard .energia-kpi-strip { gap: .5rem; }
  .energia-contracts-dashboard .energia-kpi { min-height: 4.5rem; }
  .energia-contracts-dashboard .energia-contract-filters { padding: .75rem; border-radius: .7rem; }
  .energia-contracts-dashboard .energia-contract-filters [data-core-list-panel] { box-shadow: inset 0 1px 0 rgba(255,255,255,.55); }
  @media (min-width: 768px) {
    .energia-contracts-dashboard .energia-contract-toolbar { display: grid; grid-template-columns: minmax(16rem, .72fr) minmax(0, 1.5fr); }
  }
  @media (max-width: 767px) {
    .energia-contracts-dashboard .energia-contract-actions { justify-content: flex-start; }
  }
</style>
<div class="space-y-4 energia-contracts-dashboard" data-core-list="energia" data-core-list-contract="v1" data-core-list-preferences="energia:contratos:v1" data-core-select-engine="native">
  <?php if ($actionOk === true): ?><div class="<?php echo s(ui_badge_skin_classes('success', 'soft')); ?> rounded-md px-4 py-3"><p class="label-mono text-[10px]"><?php echo s($actionMessage !== '' ? $actionMessage : 'Operacion completada.'); ?></p></div><?php endif; ?>
  <?php if ($actionError): ?><div class="<?php echo s(ui_badge_skin_classes('danger', 'soft')); ?> rounded-md px-4 py-3"><p class="label-mono text-[10px]"><?php echo s((string) $actionError); ?></p></div><?php endif; ?>

  <?php ob_start(); ?>
    <div class="energia-contract-actions flex flex-wrap justify-end">
      <div class="ui-selectable-track inline-flex items-center bg-neutral rounded-md p-1 border border-secondary/20">
        <button hx-get="router.php?view=energia_contratos&modo=lista<?php echo $showArchived ? '&archived=1' : ''; ?><?php echo $focusedClientId > 0 ? '&client_id=' . (int) $focusedClientId : ''; ?><?php echo $selectedCarrierId > 0 ? '&carrier_id=' . $selectedCarrierId : ''; ?><?php echo $carrierPaymentPending ? '&carrier_payment_pending=1' : ''; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($modo === 'lista', 'pressed'); ?> class="<?php echo s(ui_selectable_classes('segment')); ?> px-4 py-2 rounded-xs text-sm font-display">Lista</button>
        <button hx-get="router.php?view=energia_contratos&modo=kanban<?php echo $focusedClientId > 0 ? '&client_id=' . (int) $focusedClientId : ''; ?><?php echo $selectedCarrierId > 0 ? '&carrier_id=' . $selectedCarrierId : ''; ?><?php echo $carrierPaymentPending ? '&carrier_payment_pending=1' : ''; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($modo === 'kanban' && !$showArchived, 'pressed'); ?> <?php echo $showArchived ? 'disabled' : ''; ?> class="<?php echo s(ui_selectable_classes('segment')); ?> px-4 py-2 rounded-xs text-sm font-display <?php echo $showArchived ? 'opacity-50' : ''; ?>">Kanban</button>
      </div>
      <?php if ($canToggleArchived): ?>
      <div class="ui-selectable-track inline-flex items-center bg-neutral rounded-md p-1 border border-secondary/20">
        <button hx-get="router.php?view=energia_contratos&modo=lista<?php echo $focusedClientId > 0 ? '&client_id=' . (int) $focusedClientId : ''; ?><?php echo $selectedCarrierId > 0 ? '&carrier_id=' . $selectedCarrierId : ''; ?><?php echo $carrierPaymentPending ? '&carrier_payment_pending=1' : ''; ?>" hx-target="#main-content" <?php echo ui_selected_attribute(!$showArchived, 'pressed'); ?> class="<?php echo s(ui_selectable_classes('segment')); ?> px-4 py-2 rounded-xs text-sm font-display">Activos</button>
        <button hx-get="router.php?view=energia_contratos&modo=lista&archived=1<?php echo $focusedClientId > 0 ? '&client_id=' . (int) $focusedClientId : ''; ?><?php echo $selectedCarrierId > 0 ? '&carrier_id=' . $selectedCarrierId : ''; ?><?php echo $carrierPaymentPending ? '&carrier_payment_pending=1' : ''; ?>" hx-target="#main-content" <?php echo ui_selected_attribute($showArchived, 'pressed'); ?> class="<?php echo s(ui_selectable_classes('segment')); ?> px-4 py-2 rounded-xs text-sm font-display">Papelera</button>
      </div>
      <?php endif; ?>
      <?php if ($canCreateContract): ?><button hx-get="router.php?view=energia_contrato_form&id=0<?php echo $focusedClientId > 0 ? '&client_id=' . (int) $focusedClientId : ''; ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Nuevo contrato</button><?php endif; ?>
    </div>
  <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    $moduleHeroKey = 'energy';
    $moduleHeroTitle = 'Energía · Contratos';
    $moduleHeroDescription = $focusedClientId > 0
      ? 'Vista contextual de contratos para ' . ($focusedClientLabel !== '' ? $focusedClientLabel : ('Cliente #' . $focusedClientId)) . '.'
      : 'Centro operativo para electricidad, gas, CAES, móvil y fibra.';
    include __DIR__ . '/../../../views/partials/module_hero.php';
  ?>

  <?php ob_start(); ?>
    <?php if ($hasDuplicateBlock): ?><button hx-get="router.php?view=energia_desbloqueos" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex items-center gap-2">Desbloqueos<?php if ($pendingDuplicateReviews > 0): ?><span class="min-w-[1.4rem] <?php echo s(ui_badge_classes('warning', 'soft', 'xs', true)); ?>"><?php echo (int) $pendingDuplicateReviews; ?></span><?php endif; ?></button><?php endif; ?>
    <button hx-get="router.php?view=energia_vencimientos" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex items-center gap-2">Vencimientos<?php if ($pendingRenewalCount > 0): ?><span class="min-w-[1.4rem] <?php echo s(ui_badge_classes($overdueRenewalCount > 0 ? 'danger' : 'warning', 'soft', 'xs', true)); ?>"><?php echo $pendingRenewalCount; ?></span><?php endif; ?></button>
    <button type="button" data-core-floating-view data-core-floating-view-url="router.php?view=energia_calendario&modal=1" data-core-floating-view-title="Energía · Calendario de contratos" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Calendario</button>
    <button type="button" data-core-floating-view data-core-floating-view-url="router.php?view=energia_calculadora&modal=1<?php echo $focusedClientId > 0 ? '&client_id=' . (int) $focusedClientId : ''; ?>" data-core-floating-view-title="Energía · Calculadora" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Calculadora</button>
    <?php if ($canManageAdmin): ?><button hx-get="router.php?view=energia_admin" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Regiones autocompletado</button><?php endif; ?>
    <?php if ($canManageStates): ?><button id="energia-open-flow" type="button" data-energia-modal-open="energia-flow-modal" data-energia-modal-focus="[name='clave']" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Configurar estados</button><?php endif; ?>
    <?php if ($carrierPaymentPending || $selectedCarrierId > 0): ?><span class="<?php echo s(ui_badge_skin_classes('warning', 'soft')); ?> label-mono text-[10px] px-2"><?php echo $carrierPaymentPending ? 'Filtro activo: pago carrier pendiente' : 'Filtro activo'; ?><?php if ($focusedCarrierLabel !== ''): ?> · <?php echo s($focusedCarrierLabel); ?><?php endif; ?></span><?php endif; ?>
  <?php
    $coreListModeNavHtml = trim((string) ob_get_clean());
    $coreListModeNavClass = 'rounded-2xl border border-secondary/10 bg-surface p-3 shadow-xs';
    include __DIR__ . '/../../../views/partials/core_list_mode_nav.php';
  ?>

  <section class="energia-kpi-strip grid grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
    <?php foreach ([
      ['id' => 'altas_mes', 'label' => 'Altas mes', 'value' => (int) ($metricas['altas_mes'] ?? 0), 'period' => 'mes', 'tone' => 'info'],
      ['id' => 'tramite', 'label' => 'En trámite', 'value' => (int) ($metricas['tramite'] ?? 0), 'kpi' => 'tramite', 'tone' => 'special'],
      ['id' => 'incidencias', 'label' => 'Incidencias', 'value' => (int) ($metricas['incidencias'] ?? 0), 'kpi' => 'incidencias', 'tone' => 'danger'],
      ['id' => 'documentacion', 'label' => 'Pend. documentación', 'value' => (int) ($metricas['documentacion'] ?? 0), 'kpi' => 'documentacion', 'tone' => 'warning'],
      ['id' => 'vencen_30', 'label' => 'Vencen 30 días', 'value' => (int) ($renewalSnapshot['summary']['vencen_30'] ?? 0), 'kpi' => 'vencen_30', 'tone' => 'attention'],
      ['id' => 'desbloqueos', 'label' => 'Desbloqueos', 'value' => $pendingDuplicateReviews, 'kpi' => 'desbloqueos', 'tone' => 'success'],
    ] as $metric): ?>
      <?php $metricId = (string) ($metric['id'] ?? ''); $metricLabel = (string) ($metric['label'] ?? ''); $metricValue = (int) ($metric['value'] ?? 0); $metricKpi = (string) ($metric['kpi'] ?? ''); $metricPeriod = (string) ($metric['period'] ?? ''); $metricTone = (string) ($metric['tone'] ?? 'neutral'); ?>
      <button type="button"<?php if ($metricKpi !== ''): ?> data-energia-kpi-filter="<?php echo s($metricKpi); ?>" <?php echo ui_selected_attribute($selectedKpiFilter === $metricKpi, 'pressed'); ?><?php else: ?> data-energia-period="<?php echo s($metricPeriod); ?>"<?php endif; ?> data-ds-tone="<?php echo s($metricTone); ?>" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> energia-kpi w-full text-left <?php if ($metricKpi !== ''): ?><?php echo s(ui_selectable_classes('toggle')); ?><?php endif; ?>">
        <?php $coreKpiCard = ['id' => 'energia-contract-' . $metricId, 'label' => $metricLabel, 'value' => (string) $metricValue, 'tone' => $metricTone, 'density' => 'compact']; include __DIR__ . '/../../../views/partials/core_kpi_card.php'; ?>
      </button>
    <?php endforeach; ?>
  </section>

  <section class="energia-contract-filters bg-surface border border-secondary/10" data-ds-component="table-toolbar" data-energia-contract-filters>
    <?php if ($focusedClientId > 0): ?><input id="energia-client-id-filter" type="hidden" value="<?php echo (int) $focusedClientId; ?>"><?php endif; ?>
    <?php if ($canToggleArchived): ?><input id="energia-archived" type="hidden" value="<?php echo $showArchived ? '1' : '0'; ?>"><?php endif; ?>
    <?php if ($carrierPaymentPending): ?><input id="energia-carrier-payment-pending" type="hidden" value="1"><?php endif; ?>
    <input id="energia-kpi-filter" type="hidden" value="<?php echo s($selectedKpiFilter); ?>">
    <input id="energia-page" type="hidden" value="1">
    <div class="flex flex-wrap items-center gap-2">
      <button type="button" data-core-list-toggle="filters" aria-expanded="false" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Filtros</button>
      <input id="energia-q" type="text" value="<?php echo s($selectedQuery); ?>" placeholder="Buscar cliente, CUPS o DNI" class="<?php echo s(ui_field_classes('text', 'sm', 'auto')); ?> min-w-[13rem] flex-1">
      <select id="energia-estado" data-core-select data-core-select-options-count="6" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?> min-w-[10rem]">
        <option value="">Todos los estados</option>
        <?php foreach ($estados as $es): ?><option value="<?php echo s((string)$es['clave']); ?>" <?php echo $selectedEstado === (string) ($es['clave'] ?? '') ? 'selected' : ''; ?>><?php echo s((string)$es['nombre']); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-carrier-id-filter" data-core-select data-core-select-options-count="6" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?> min-w-[12rem]">
        <option value="">Todas las comercializadoras</option>
        <?php foreach ($comercializadoras as $comercializadora): ?><option value="<?php echo (int) ($comercializadora['id'] ?? 0); ?>" <?php echo $selectedCarrierId === (int) ($comercializadora['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($comercializadora['nombre'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-owner" data-core-select data-core-select-options-count="6" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?> min-w-[10rem]">
        <option value="">Todos los comerciales</option>
        <?php foreach (($peopleFilters['comerciales'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo $selectedOwnerUserId === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-gerencia" data-core-select data-core-select-options-count="6" class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?> min-w-[10rem]">
        <option value="">Todas las gerencias</option>
        <?php foreach ($gerencias as $gerencia): ?><option value="<?php echo (int) ($gerencia['id'] ?? 0); ?>" <?php echo $selectedGerenciaId === (int) ($gerencia['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($gerencia['nombre'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-quick-sort" data-core-select class="<?php echo s(ui_field_classes('select', 'sm', 'auto')); ?>">
        <option value="cambios:desc">Orden: recientes</option>
        <option value="cambios:asc">Orden: antiguos</option>
        <option value="estado:asc">Orden: estado</option>
        <option value="id:desc">Orden: ID desc</option>
      </select>
      <button type="button" data-core-list-toggle="columns" aria-expanded="false" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Columnas</button>
      <button type="button" data-energia-reset-filters title="Restablecer filtros" aria-label="Restablecer filtros" class="<?php echo s(ui_button_classes('secondary', 'sm', true)); ?> hidden" aria-hidden="true"><span aria-hidden="true" class="text-lg leading-none">×</span></button>
      <p class="ml-auto label-mono text-[9px] text-secondary">Filtros aplicables al listado</p>
    </div>
    <div id="energia-contract-filters-panel" data-ds-component="table-filters" data-core-list-panel="filters" class="hidden mt-3 rounded-md border border-secondary/10 bg-neutral/30 p-3">
    <div class="mb-3 flex flex-wrap items-center gap-2 border-b border-secondary/10 pb-3">
      <span class="label-mono text-[9px] text-secondary">Rango rápido</span>
      <button type="button" data-energia-period="hoy" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Hoy</button>
      <button type="button" data-energia-period="semana" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Semana</button>
      <button type="button" data-energia-period="mes" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Mes</button>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-4 xl:grid-cols-5 gap-2">
      <select id="energia-servicio" data-core-select data-core-select-options-count="6" class="<?php echo s(ui_field_classes('select', 'sm', 'block')); ?>"><option value="">Todos los servicios</option><?php foreach ($serviceKeys as $serviceKey): ?><option value="<?php echo s($serviceKey); ?>" <?php echo $selectedServicio === $serviceKey ? 'selected' : ''; ?>><?php echo s($serviceLabels[$serviceKey] ?? ucfirst($serviceKey)); ?></option><?php endforeach; ?></select>
      <?php if ($contractTags): ?><select id="energia-tag-filter" name="energia-tag-filter" data-core-select data-core-select-options-count="6" class="<?php echo s(ui_field_classes('select', 'sm', 'block')); ?>"><option value="">Todas las etiquetas</option><?php foreach ($contractTags as $contractTag): ?><option value="<?php echo (int) ($contractTag['id'] ?? 0); ?>" <?php echo $selectedTagId === (int) ($contractTag['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($contractTag['nombre'] ?? '')); ?></option><?php endforeach; ?></select><?php endif; ?>
      <?php if ($hasDirectorColumn): ?>
      <select id="energia-director" data-core-select data-core-select-options-count="6" class="<?php echo s(ui_field_classes('select', 'sm', 'block')); ?>">
        <option value="">Todos los directores</option>
        <?php foreach (($peopleFilters['directores'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo $selectedDirectorUserId === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <?php endif; ?>
      <select id="energia-manager" data-core-select data-core-select-options-count="6" class="<?php echo s(ui_field_classes('select', 'sm', 'block')); ?>">
        <option value="">Todos los gerentes</option>
        <?php foreach (($peopleFilters['gerentes'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo $selectedManagerUserId === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <input id="energia-desde" type="text" value="<?php echo s($selectedDesde); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo s(ui_field_classes('text', 'sm', 'block')); ?>">
      <input id="energia-hasta" type="text" value="<?php echo s($selectedHasta); ?>" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo s(ui_field_classes('text', 'sm', 'block')); ?>">
    </div>
    </div>
  </section>

  <?php ob_start(); ?>
    <div class="flex flex-wrap gap-x-4 gap-y-2">
      <?php foreach (['registro' => 'Registro', 'fecha_real' => 'Fecha real', 'cambios' => 'Último cambio', 'altas_bajas' => 'Altas y bajas', 'cups' => 'CUPS', 'cia_tarifa' => 'Cía / tarifa', 'comercial' => 'Comercial', 'mantenimiento' => 'Mantenimiento', 'gerencia' => 'Gerencia', 'responsables' => 'Responsables', 'servicio' => 'Servicio', 'control' => 'Control'] as $columnKey => $columnLabel): ?>
        <label class="inline-flex items-center gap-2 label-mono text-[10px] text-primary"><input type="checkbox" data-energia-column-toggle="<?php echo s($columnKey); ?>" <?php echo in_array($columnKey, ['gerencia', 'responsables', 'servicio', 'control'], true) ? '' : 'checked'; ?> class="<?php echo s(ui_field_classes('choice')); ?>"> <?php echo s($columnLabel); ?></label>
      <?php endforeach; ?>
    </div>
  <?php $tableColumnsContentHtml = trim((string) ob_get_clean()); ?>
  <?php
    $tableColumnsId = 'energia-contract-columns-panel';
    $tableColumnsClass = 'hidden bg-surface border border-secondary/10 rounded-lg p-3';
    $tableColumnsAttributes = ['data-core-list-panel' => 'columns', 'data-core-list-panel-dismiss-on-outside' => '1'];
    include __DIR__ . '/../../../views/partials/core_table_columns_panel.php';
  ?>

  <?php if ($showArchived): ?>
  <div class="<?php echo s(ui_badge_skin_classes('warning', 'soft')); ?> rounded-md px-4 py-3">
    <p class="label-mono text-[10px]">Papelera activa: solo se muestran contratos archivados y su restauración. El kanban queda deshabilitado en este modo.</p>
  </div>
  <?php endif; ?>

  <?php if ($modo === 'kanban'): ?>
  <div id="energia-kanban-wrap" hx-get="router.php?view=energia_contratos_kanban<?php echo $focusedClientId > 0 ? '&client_id=' . (int) $focusedClientId : ''; ?><?php echo $carrierPaymentPending ? '&carrier_payment_pending=1' : ''; ?>" hx-trigger="load" hx-target="#energia-kanban-wrap" hx-swap="outerHTML" hx-include="#energia-q,#energia-estado,#energia-servicio,#energia-gerencia,#energia-director,#energia-manager,#energia-owner,#energia-desde,#energia-hasta,#energia-client-id-filter,#energia-archived,#energia-carrier-id-filter,#energia-carrier-payment-pending,#energia-tag-filter,#energia-kpi-filter"></div>
  <?php else: ?>
  <div id="energia-contract-list-region" hx-get="router.php?view=energia_contratos_table<?php echo $focusedClientId > 0 ? '&client_id=' . (int) $focusedClientId : ''; ?><?php echo $carrierPaymentPending ? '&carrier_payment_pending=1' : ''; ?>" hx-trigger="load" hx-target="#energia-contract-list-region" hx-swap="outerHTML" hx-include="#energia-q,#energia-estado,#energia-servicio,#energia-gerencia,#energia-director,#energia-manager,#energia-owner,#energia-desde,#energia-hasta,#energia-client-id-filter,#energia-archived,#energia-carrier-id-filter,#energia-carrier-payment-pending,#energia-tag-filter,#energia-kpi-filter,#energia-page"></div>
  <?php endif; ?>

  <?php if ($canManageStates): ?><div id="energia-flow-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div id="energia-flow-backdrop" data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-flow-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header">
          <h3 id="energia-flow-title" class="text-xl font-display font-bold tracking-tight text-primary">Configurar estados</h3>
          <button type="button" id="energia-flow-close" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button>
        </header>
        <div class="core-pines-modal__body space-y-4">
          <form hx-post="router.php?view=energia_estados&action=upsert_estado" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-5 gap-2 bg-neutral/30 rounded-md border border-secondary/10 p-3">
            <input name="clave" required placeholder="clave" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>">
            <input name="nombre" required placeholder="Nombre" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>">
            <input name="color" placeholder="#22c55e" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>">
            <input name="orden" type="number" value="100" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>">
            <button class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Guardar</button>
          </form>

          <div class="space-y-2">
            <?php foreach ($estados as $es): ?>
              <form hx-post="router.php?view=energia_estados&action=upsert_estado" hx-target="#main-content" class="grid grid-cols-1 md:grid-cols-6 gap-2 items-center bg-neutral/20 rounded-md border border-secondary/10 p-3">
                <input type="hidden" name="clave" value="<?php echo s((string)$es['clave']); ?>">
                <input class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>" value="<?php echo s((string)$es['clave']); ?>" disabled>
                <input class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>" name="nombre" value="<?php echo s((string)$es['nombre']); ?>" required>
                <input class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>" name="color" value="<?php echo s((string)($es['color'] ?? '')); ?>" placeholder="#22c55e">
                <input class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?>" type="number" name="orden" value="<?php echo (int)($es['orden'] ?? 100); ?>">
                <select data-core-select class="<?php echo s(ui_field_classes('select', 'md', 'block')); ?>" name="activo"><option value="1" <?php echo (int)($es['activo'] ?? 1)===1?'selected':''; ?>>Activo</option><option value="0" <?php echo (int)($es['activo'] ?? 1)===0?'selected':''; ?>>Inactivo</option></select>
                <button class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Actualizar</button>
              </form>
            <?php endforeach; ?>
          </div>
        </div>
    </section></div>
  </div><?php endif; ?>

  <?php if ($canManageStates): ?><script>
  (() => {
    const modal = document.getElementById('energia-flow-modal');
    const openBtn = document.getElementById('energia-open-flow');
    if (!modal || !openBtn || !window.CorePines) return;
    openBtn.addEventListener('click', () => {
      if (window.CoreSelect) window.CoreSelect.mount(modal);
      window.CorePines.openModal(modal, { initialFocus: '[name="clave"]' });
    });
  })();
  </script><?php endif; ?>

  <script>
  (() => {
    const page = document.getElementById('energia-page');
    const filterIds = ['energia-q', 'energia-estado', 'energia-servicio', 'energia-gerencia', 'energia-director', 'energia-manager', 'energia-owner', 'energia-desde', 'energia-hasta', 'energia-client-id-filter', 'energia-archived', 'energia-carrier-id-filter', 'energia-carrier-payment-pending', 'energia-tag-filter', 'energia-kpi-filter'];
    const editableFilterIds = ['energia-q', 'energia-estado', 'energia-servicio', 'energia-gerencia', 'energia-director', 'energia-manager', 'energia-owner', 'energia-desde', 'energia-hasta', 'energia-carrier-id-filter', 'energia-tag-filter', 'energia-kpi-filter'];
    const resetButton = document.querySelector('[data-energia-reset-filters]');
    const initialFilters = Object.fromEntries(editableFilterIds.map((id) => [id, document.getElementById(id)?.value ?? '']));
    const periodRanges = <?php echo json_encode([
        'hoy' => [$currentToday, $currentToday],
        'semana' => [$currentWeekStart, $currentWeekEnd],
        'mes' => [$currentMonthStart, $currentMonthEnd],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    let filterTimer = 0;
    let resetting = false;
    const setDate = (field, value) => {
      if (!field) return;
      if (field._coreDatepickerInstance?.setDate) {
        field._coreDatepickerInstance.setDate(value, false, 'Y-m-d');
      } else {
        field.value = value;
      }
    };
    const syncKpiButtons = () => {
      const selected = document.getElementById('energia-kpi-filter')?.value ?? '';
      document.querySelectorAll('[data-energia-kpi-filter]').forEach((button) => {
        const active = button.dataset.energiaKpiFilter === selected;
        button.setAttribute('aria-pressed', String(active));
      });
    };
    const syncResetButton = () => {
      if (!resetButton) return;
      const changed = editableFilterIds.some((id) => (document.getElementById(id)?.value ?? '') !== initialFilters[id]);
      resetButton.classList.toggle('hidden', !changed);
      resetButton.classList.toggle('inline-flex', changed);
      resetButton.setAttribute('aria-hidden', String(!changed));
      syncKpiButtons();
    };
    const refreshList = () => {
      const table = document.getElementById('energia-contract-list-region');
      const kanban = document.getElementById('energia-kanban-wrap');
      const target = table || kanban;
      if (!target || !window.htmx) return;
      const values = {};
      filterIds.forEach((id) => {
        const field = document.getElementById(id);
        if (field) values[id] = field.value;
      });
      values['energia-page'] = '1';
      const isKanban = !table && Boolean(kanban);
      window.htmx.ajax('GET', isKanban ? 'router.php?view=energia_contratos_kanban' : 'router.php?view=energia_contratos_table', { target: isKanban ? '#energia-kanban-wrap' : '#energia-contract-list-region', swap: 'outerHTML', values });
    };
    const scheduleRefresh = (delay = 0) => {
      if (resetting) return;
      window.clearTimeout(filterTimer);
      filterTimer = window.setTimeout(refreshList, delay);
    };
    filterIds.forEach((id) => {
      const field = document.getElementById(id);
      if (!field) return;
      field.addEventListener('change', () => { if (page) page.value = '1'; syncResetButton(); scheduleRefresh(); });
      field.addEventListener('input', () => { if (page) page.value = '1'; syncResetButton(); scheduleRefresh(id === 'energia-q' ? 260 : 0); });
    });
    resetButton?.addEventListener('click', () => {
      resetting = true;
      editableFilterIds.filter((id) => id !== 'energia-desde' && id !== 'energia-hasta').forEach((id) => {
        const field = document.getElementById(id);
        if (field) field.value = initialFilters[id] ?? '';
      });
      const desde = document.getElementById('energia-desde');
      const hasta = document.getElementById('energia-hasta');
      setDate(desde, initialFilters['energia-desde'] ?? '');
      setDate(hasta, initialFilters['energia-hasta'] ?? '');
      if (page) page.value = '1';
      if (window.CoreSelect?.sync) window.CoreSelect.sync(document);
      resetting = false;
      syncResetButton();
      refreshList();
    });
    document.querySelectorAll('[data-energia-period]').forEach((button) => {
      button.addEventListener('click', () => {
        const range = periodRanges[button.dataset.energiaPeriod || ''];
        if (!range) return;
        resetting = true;
        const kpi = document.getElementById('energia-kpi-filter');
        if (kpi) kpi.value = '';
        setDate(document.getElementById('energia-desde'), range[0]);
        setDate(document.getElementById('energia-hasta'), range[1]);
        if (page) page.value = '1';
        resetting = false;
        syncResetButton();
        refreshList();
      });
    });
    document.querySelectorAll('[data-energia-kpi-filter]').forEach((button) => {
      button.addEventListener('click', () => {
        const kpi = document.getElementById('energia-kpi-filter');
        if (!kpi) return;
        resetting = true;
        editableFilterIds.filter((id) => !['energia-desde', 'energia-hasta', 'energia-kpi-filter'].includes(id)).forEach((id) => {
          const field = document.getElementById(id);
          if (field) field.value = initialFilters[id] ?? '';
        });
        kpi.value = button.dataset.energiaKpiFilter || '';
        setDate(document.getElementById('energia-desde'), '');
        setDate(document.getElementById('energia-hasta'), '');
        if (page) page.value = '1';
        if (window.CoreSelect?.sync) window.CoreSelect.sync(document);
        resetting = false;
        syncResetButton();
        refreshList();
      });
    });
    syncResetButton();
    const quickSort = document.getElementById('energia-quick-sort');
    if (quickSort) {
      quickSort.addEventListener('change', () => {
        const [sort, direction] = String(quickSort.value || 'cambios:desc').split(':');
        const table = document.getElementById('energia-contract-list-region');
        if (!table || !window.htmx) return;
        const values = {};
        filterIds.forEach((id) => {
          const field = document.getElementById(id);
          if (field) values[id] = field.value;
        });
        values['energia-sort'] = sort;
        values['energia-dir'] = direction === 'asc' ? 'asc' : 'desc';
        values['energia-page'] = '1';
        window.htmx.ajax('GET', 'router.php?view=energia_contratos_table', { target: '#energia-contract-list-region', swap: 'outerHTML', values });
      });
    }
  })();
  </script>
</div>
