<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos.</p></div>';
    return;
}

$filters = [
    'q' => trim((string) ($_GET['energia-ren-q'] ?? '')),
    'scope' => trim((string) ($_GET['energia-ren-scope'] ?? 'todos')),
    'servicio' => trim((string) ($_GET['energia-ren-servicio'] ?? '')),
    'estado' => trim((string) ($_GET['energia-ren-estado'] ?? '')),
    'comercializadora_id' => (int) ($_GET['energia-ren-comercializadora'] ?? 0),
    'director_user_id' => (int) ($_GET['energia-ren-director'] ?? 0),
    'manager_user_id' => (int) ($_GET['energia-ren-manager'] ?? 0),
    'owner_user_id' => (int) ($_GET['energia-ren-owner'] ?? 0),
    'renewal_status' => 'pendientes',
];
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canCreateContract = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_contratos.crear', $groupId);
$roleFiltersRequested = (int) $filters['director_user_id'] > 0 || (int) $filters['manager_user_id'] > 0 || (int) $filters['owner_user_id'] > 0;
if (!$roleFiltersRequested && isset($current_user_id) && (int) $current_user_id > 0) {
    $scope = energia_default_scope_filters($pdo, (int) $current_user_id, (int) ($current_group_id ?? $_SESSION['group_id'] ?? 0) ?: null);
    $filters = array_merge($filters, (array) ($scope['filters'] ?? []));
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$snapshot = energia_vencimientos_snapshot($pdo, $filters, $page, 25);
$alertSnapshot = energia_renewal_alert_snapshot($pdo, $filters, null, 1000);
$peopleFilters = energia_people_filters($pdo);
$serviceLabels = energia_service_labels();
$serviceKeys = energia_service_keys();
$estados = array_values(array_filter(energia_estados($pdo), static fn(array $e): bool => (int) ($e['activo'] ?? 1) === 1));
$comercializadoras = $pdo->query('SELECT id, nombre FROM mod_energia_comercializadoras WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$pagination = $snapshot['pagination'] ?? ['page' => 1, 'total_pages' => 1, 'total_rows' => 0];
$alertSummary = is_array($alertSnapshot['summary'] ?? null) ? $alertSnapshot['summary'] : [];
?>
<div id="energia-renovaciones-live" class="space-y-5" data-core-select-engine="native">
  <?php ob_start(); ?>
    <div class="flex gap-2 flex-wrap justify-end">
      <button hx-get="router.php?view=energia_vencimientos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Monitor general</button>
      <button hx-get="router.php?view=energia_operaciones" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Operaciones</button>
      <button hx-get="router.php?view=energia_contratos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Abrir contratos</button>
    </div>
  <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'default'; $moduleHeroTitle = 'Energía · Renovaciones'; $moduleHeroDescription = 'Bandeja dedicada para contratos pendientes de renovar, con recorte por director, gerente o comercial.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>

  <div class="grid grid-cols-2 xl:grid-cols-6 gap-3">
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Pendientes</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($snapshot['summary']['pendientes_renovar'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Vencidos</p><p class="text-2xl font-bold text-rose-700"><?php echo (int) ($snapshot['summary']['vencidos'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Vencen en 30 dias</p><p class="text-2xl font-bold text-amber-700"><?php echo (int) ($snapshot['summary']['vencen_30'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Vencen en 60 dias</p><p class="text-2xl font-bold text-sky-700"><?php echo (int) ($snapshot['summary']['vencen_60'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">En ventana alerta</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($alertSummary['alert_total'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Ya renovados</p><p class="text-2xl font-bold text-emerald-700"><?php echo (int) ($snapshot['summary']['ya_renovados'] ?? 0); ?></p></div>
  </div>

  <section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <input id="energia-ren-page" name="page" type="hidden" value="<?php echo (int) ($pagination['page'] ?? 1); ?>">
    <div class="grid grid-cols-1 md:grid-cols-4 xl:grid-cols-8 gap-3">
      <input id="energia-ren-q" name="energia-ren-q" value="<?php echo s((string) $filters['q']); ?>" type="text" placeholder="Buscar cliente, CUPS o doc" class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
      <select id="energia-ren-scope" name="energia-ren-scope" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="todos" <?php echo $filters['scope'] === 'todos' ? 'selected' : ''; ?>>Todos pendientes</option>
        <option value="vencidos" <?php echo $filters['scope'] === 'vencidos' ? 'selected' : ''; ?>>Solo vencidos</option>
        <option value="30" <?php echo in_array($filters['scope'], ['30', 'vencen_30'], true) ? 'selected' : ''; ?>>Vencen en 30 dias</option>
        <option value="60" <?php echo in_array($filters['scope'], ['60', 'vencen_60'], true) ? 'selected' : ''; ?>>Vencen en 60 dias</option>
      </select>
      <select id="energia-ren-servicio" name="energia-ren-servicio" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los servicios</option>
        <?php foreach ($serviceKeys as $serviceKey): ?><option value="<?php echo s($serviceKey); ?>" <?php echo $filters['servicio'] === $serviceKey ? 'selected' : ''; ?>><?php echo s($serviceLabels[$serviceKey] ?? ucfirst($serviceKey)); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-ren-estado" name="energia-ren-estado" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los estados</option>
        <?php foreach ($estados as $estado): ?><option value="<?php echo s((string) ($estado['clave'] ?? '')); ?>" <?php echo $filters['estado'] === (string) ($estado['clave'] ?? '') ? 'selected' : ''; ?>><?php echo s((string) ($estado['nombre'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-ren-comercializadora" name="energia-ren-comercializadora" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todas las comercializadoras</option>
        <?php foreach ($comercializadoras as $comercializadora): ?><option value="<?php echo (int) ($comercializadora['id'] ?? 0); ?>" <?php echo (int) $filters['comercializadora_id'] === (int) ($comercializadora['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($comercializadora['nombre'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-ren-director" name="energia-ren-director" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los directores</option>
        <?php foreach (($peopleFilters['directores'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['director_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-ren-manager" name="energia-ren-manager" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los gerentes</option>
        <?php foreach (($peopleFilters['gerentes'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['manager_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-ren-owner" name="energia-ren-owner" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los comerciales</option>
        <?php foreach (($peopleFilters['comerciales'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['owner_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="mt-3 flex gap-2">
      <button hx-get="router.php?view=energia_renovaciones" hx-target="#main-content" hx-include="#energia-ren-q,#energia-ren-scope,#energia-ren-servicio,#energia-ren-estado,#energia-ren-comercializadora,#energia-ren-director,#energia-ren-manager,#energia-ren-owner" class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Filtrar</button>
      <button hx-get="router.php?view=energia_renovaciones" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Reset</button>
    </div>
  </section>

  <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between gap-3">
      <div>
        <h3 class="font-display font-bold text-primary">Cola pendiente de renovar</h3>
        <p class="label-mono text-[10px] text-secondary mt-1">Solo contratos sin renovación hija activa. La ventana de alerta actual cubre <?php echo (int) ($alertSummary['lead_days'] ?? 30); ?> días.</p>
      </div>
      <button hx-get="router.php?view=energia_vencimientos&scope=todos&renewal_status=todos" hx-target="#main-content" class="px-3 py-1 rounded-md border border-secondary/20 label-mono text-[9px]">Ver monitor completo</button>
    </div>
    <div class="overflow-x-auto">
      <table data-ds-component="table" class="w-full text-left border-collapse min-w-[1180px]">
        <thead><tr class="bg-neutral/40 border-b border-secondary/10">
          <th class="px-4 py-3 label-mono text-secondary">Contrato</th>
          <th class="px-4 py-3 label-mono text-secondary">Cliente</th>
          <th class="px-4 py-3 label-mono text-secondary">Servicio</th>
          <th class="px-4 py-3 label-mono text-secondary">Retrocomision</th>
          <th class="px-4 py-3 label-mono text-secondary">Base</th>
          <th class="px-4 py-3 label-mono text-secondary">Vence</th>
          <th class="px-4 py-3 label-mono text-secondary">Situacion</th>
          <th class="px-4 py-3 label-mono text-secondary">Responsable</th>
          <th class="px-4 py-3 label-mono text-secondary text-right">Acciones</th>
        </tr></thead>
        <tbody class="divide-y divide-secondary/10">
        <?php if (empty($snapshot['rows'])): ?><tr><td colspan="9" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay contratos pendientes de renovar con el filtro actual.</td></tr><?php endif; ?>
        <?php foreach (($snapshot['rows'] ?? []) as $row): ?>
          <?php
            $renewal = is_array($row['renewal'] ?? null) ? $row['renewal'] : [];
            $daysRemaining = (int) ($renewal['days_remaining'] ?? 0);
            $statusText = $daysRemaining < 0
                ? ('Vencido hace ' . abs($daysRemaining) . ' dias')
                : ($daysRemaining === 0 ? 'Vence hoy' : ('Vence en ' . $daysRemaining . ' dias'));
            $statusClass = $daysRemaining < 0
                ? 'text-rose-700 border-rose-500/30 bg-rose-500/10'
                : ($daysRemaining <= 30 ? 'text-amber-700 border-amber-500/30 bg-amber-500/10' : 'text-sky-700 border-sky-500/30 bg-sky-500/10');
          ?>
          <tr class="hover:bg-neutral/20 transition-colors">
            <td class="px-4 py-3">
              <button hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="text-left">
                <p class="font-semibold text-sm text-primary"><?php echo s((string) ($row['contrato_ref'] ?? '')); ?></p>
                <p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($row['comercializadora_nombre'] ?? '-')); ?></p>
              </button>
            </td>
            <td class="px-4 py-3 text-sm text-primary">
              <p class="font-semibold text-sm"><?php echo s((string) ($row['cliente_nombre'] ?? '')); ?></p>
              <p class="label-mono text-[9px] text-secondary"><?php echo s(trim(implode(' / ', array_values(array_filter([(string) ($row['cliente_doc'] ?? ''), (string) ($row['cups'] ?? ''), (string) ($row['cups_gas'] ?? '')], static fn(string $value): bool => $value !== '')))) ?: '-'); ?></p>
            </td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo s($serviceLabels[(string) ($row['servicio'] ?? '')] ?? ucfirst((string) ($row['servicio'] ?? ''))); ?></td>
            <td class="px-4 py-3 text-sm text-primary">
              <p><?php echo s((string) ($renewal['retro_raw'] ?? '-')); ?></p>
              <p class="label-mono text-[9px] text-secondary"><?php echo (int) ($renewal['retro_days'] ?? 0); ?> dias</p>
            </td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($renewal['base_date'] ?? '-')); ?></td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($renewal['due_date'] ?? '-')); ?></td>
            <td class="px-4 py-3"><span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo $statusClass; ?>"><?php echo s($statusText); ?></span></td>
            <td class="px-4 py-3 text-sm text-secondary">
              <p><?php echo s(trim((string) ($row['comercial_nombre'] ?? '')) !== '' ? (string) $row['comercial_nombre'] : 'Sin comercial'); ?></p>
              <p class="label-mono text-[9px] text-secondary"><?php echo s(trim((string) ($row['gerencia_nombre'] ?? '')) !== '' ? (string) $row['gerencia_nombre'] : 'Sin gerencia'); ?></p>
            </td>
            <td class="px-4 py-3 text-right">
              <div class="flex items-center justify-end gap-2">
                <button hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Abrir</button>
                <?php if ($canCreateContract): ?><button hx-get="router.php?view=energia_contrato_form&id=0&renew_from=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-emerald-500/30 text-emerald-700 label-mono text-[9px]">Renovar</button><?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="px-4 py-3 border-t border-secondary/10 flex items-center justify-between gap-3">
      <p class="label-mono text-[10px] text-secondary">Total pendiente visible: <?php echo (int) ($pagination['total_rows'] ?? 0); ?> contratos</p>
      <div class="flex gap-2">
        <?php for ($i = 1; $i <= (int) ($pagination['total_pages'] ?? 1); $i++): ?>
          <button
            hx-get="router.php?view=energia_renovaciones&page=<?php echo $i; ?>"
            hx-target="#main-content"
            hx-include="#energia-ren-q,#energia-ren-scope,#energia-ren-servicio,#energia-ren-estado,#energia-ren-comercializadora,#energia-ren-director,#energia-ren-manager,#energia-ren-owner"
            class="px-3 py-1 rounded-xs border <?php echo $i === (int) ($pagination['page'] ?? 1) ? 'bg-tertiary text-white border-tertiary' : 'border-secondary/20 text-secondary'; ?> label-mono text-[9px]"
          ><?php echo $i; ?></button>
        <?php endfor; ?>
      </div>
    </div>
  </section>
</div>
