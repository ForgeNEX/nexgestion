<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos.</p></div>';
    return;
}

$filters = [
    'q' => trim((string) ($_GET['energia-venc-q'] ?? '')),
    'scope' => trim((string) ($_GET['energia-venc-scope'] ?? 'vencidos')),
    'renewal_status' => trim((string) ($_GET['energia-venc-renewal-status'] ?? 'todos')),
    'servicio' => trim((string) ($_GET['energia-venc-servicio'] ?? '')),
    'estado' => trim((string) ($_GET['energia-venc-estado'] ?? '')),
    'client_id' => (int) ($_GET['client_id'] ?? $_GET['energia-venc-client-id'] ?? 0),
    'comercializadora_id' => (int) ($_GET['energia-venc-comercializadora'] ?? 0),
    'director_user_id' => (int) ($_GET['energia-venc-director'] ?? 0),
    'manager_user_id' => (int) ($_GET['energia-venc-manager'] ?? 0),
    'owner_user_id' => (int) ($_GET['energia-venc-owner'] ?? 0),
];
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$canCreateContract = isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', 'energia_contratos.crear', $groupId);
$roleFiltersRequested = (int) $filters['director_user_id'] > 0 || (int) $filters['manager_user_id'] > 0 || (int) $filters['owner_user_id'] > 0;
if (!$roleFiltersRequested && isset($current_user_id) && (int) $current_user_id > 0) {
    $scope = energia_default_scope_filters($pdo, (int) $current_user_id, (int) ($current_group_id ?? $_SESSION['group_id'] ?? 0) ?: null);
    $filters = array_merge($filters, (array) ($scope['filters'] ?? []));
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 25);
if (!in_array($perPage, [10, 25, 50, 100], true)) {
    $perPage = 25;
}
$snapshot = energia_vencimientos_snapshot($pdo, $filters, $page, $perPage);
$peopleFilters = energia_people_filters($pdo);
$serviceLabels = energia_service_labels();
$serviceKeys = energia_service_keys();
$estados = array_values(array_filter(energia_estados($pdo), static fn(array $e): bool => (int) ($e['activo'] ?? 1) === 1));
$comercializadoras = $pdo->query('SELECT id, nombre FROM mod_energia_comercializadoras WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$pagination = $snapshot['pagination'] ?? ['page' => 1, 'total_pages' => 1, 'total_rows' => 0];
?>
<div id="energia-vencimientos-live" class="space-y-5" data-core-select-engine="native">
  <?php ob_start(); ?>
    <div class="flex gap-2 flex-wrap justify-end">
      <button hx-get="router.php?view=energia_contratos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Abrir contratos</button>
      <button hx-get="router.php?view=energia_renovaciones" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Renovaciones</button>
      <button hx-get="router.php?view=energia_operaciones" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Operaciones</button>
    </div>
  <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    $moduleHeroKey = 'energy';
    $moduleHeroTitle = 'Energía · Vencimientos';
    $moduleHeroDescription = 'Monitor de vencimiento comercial y renovaciones. La fecha comercial declarada prevalece; el cálculo por retrocomisión queda como respaldo histórico.';
    include __DIR__ . '/../../../views/partials/module_hero.php';
  ?>

  <div class="grid grid-cols-2 xl:grid-cols-6 gap-3">
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Vencimiento comercial</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($snapshot['summary']['con_vencimiento_comercial'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Estimado por retro</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($snapshot['summary']['con_retro'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Vencidos</p><p class="text-2xl font-bold text-rose-700"><?php echo (int) ($snapshot['summary']['vencidos'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Vencen en 30 dias</p><p class="text-2xl font-bold text-amber-700"><?php echo (int) ($snapshot['summary']['vencen_30'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Vencen en 60 dias</p><p class="text-2xl font-bold text-sky-700"><?php echo (int) ($snapshot['summary']['vencen_60'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Ya renovados</p><p class="text-2xl font-bold text-emerald-700"><?php echo (int) ($snapshot['summary']['ya_renovados'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Pendientes de renovar</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($snapshot['summary']['pendientes_renovar'] ?? 0); ?></p></div>
  </div>

  <section class="bg-surface rounded-lg border border-secondary/10 p-4" data-energia-venc-filters>
    <?php if ((int) $filters['client_id'] > 0): ?><input id="energia-venc-client-id" name="client_id" type="hidden" value="<?php echo (int) $filters['client_id']; ?>"><?php endif; ?>
    <input id="energia-venc-page" name="page" type="hidden" value="<?php echo (int) ($pagination['page'] ?? 1); ?>">
    <div class="grid grid-cols-1 md:grid-cols-4 xl:grid-cols-9 gap-3">
      <input id="energia-venc-q" name="energia-venc-q" value="<?php echo s((string) $filters['q']); ?>" type="text" placeholder="Buscar cliente, CUPS o doc" class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden">
      <select id="energia-venc-scope" name="energia-venc-scope" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="vencidos" <?php echo $filters['scope'] === 'vencidos' ? 'selected' : ''; ?>>Solo vencidos</option>
        <option value="30" <?php echo in_array($filters['scope'], ['30', 'vencen_30'], true) ? 'selected' : ''; ?>>Vencen en 30 dias</option>
        <option value="60" <?php echo in_array($filters['scope'], ['60', 'vencen_60'], true) ? 'selected' : ''; ?>>Vencen en 60 dias</option>
        <option value="todos" <?php echo $filters['scope'] === 'todos' ? 'selected' : ''; ?>>Todos con vencimiento</option>
      </select>
      <select id="energia-venc-renewal-status" name="energia-venc-renewal-status" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="todos" <?php echo $filters['renewal_status'] === 'todos' ? 'selected' : ''; ?>>Renovación: todos</option>
        <option value="pendientes" <?php echo $filters['renewal_status'] === 'pendientes' ? 'selected' : ''; ?>>Pendientes de renovar</option>
        <option value="renovados" <?php echo $filters['renewal_status'] === 'renovados' ? 'selected' : ''; ?>>Ya renovados</option>
      </select>
      <select id="energia-venc-servicio" name="energia-venc-servicio" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los servicios</option>
        <?php foreach ($serviceKeys as $serviceKey): ?><option value="<?php echo s($serviceKey); ?>" <?php echo $filters['servicio'] === $serviceKey ? 'selected' : ''; ?>><?php echo s($serviceLabels[$serviceKey] ?? ucfirst($serviceKey)); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-venc-estado" name="energia-venc-estado" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los estados</option>
        <?php foreach ($estados as $estado): ?><option value="<?php echo s((string) ($estado['clave'] ?? '')); ?>" <?php echo $filters['estado'] === (string) ($estado['clave'] ?? '') ? 'selected' : ''; ?>><?php echo s((string) ($estado['nombre'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-venc-comercializadora" name="energia-venc-comercializadora" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todas las comercializadoras</option>
        <?php foreach ($comercializadoras as $comercializadora): ?><option value="<?php echo (int) ($comercializadora['id'] ?? 0); ?>" <?php echo (int) $filters['comercializadora_id'] === (int) ($comercializadora['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($comercializadora['nombre'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-venc-director" name="energia-venc-director" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los directores</option>
        <?php foreach (($peopleFilters['directores'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['director_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-venc-manager" name="energia-venc-manager" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los gerentes</option>
        <?php foreach (($peopleFilters['gerentes'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['manager_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?>
      </select>
      <select id="energia-venc-owner" name="energia-venc-owner" data-core-select class="w-full bg-neutral px-4 py-2 rounded-md text-sm border border-secondary/20">
        <option value="">Todos los comerciales</option>
        <?php foreach (($peopleFilters['comerciales'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['owner_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="mt-3 flex items-center gap-2">
      <button type="button" data-energia-venc-reset title="Restablecer filtros" aria-label="Restablecer filtros" class="hidden h-8 w-8 items-center justify-center rounded-md border border-secondary/15 text-secondary hover:border-tertiary/30 hover:text-tertiary"><span class="text-lg leading-none">×</span></button>
      <p class="label-mono text-[9px] text-secondary">Los filtros se aplican automáticamente al listado</p>
    </div>
  </section>

  <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
    <div class="overflow-x-auto">
      <table data-ds-component="table" class="w-full text-left border-collapse min-w-[1180px]">
        <thead><tr class="bg-neutral/40 border-b border-secondary/10">
          <th class="px-4 py-3 label-mono text-secondary">Contrato</th>
          <th class="px-4 py-3 label-mono text-secondary">Cliente</th>
          <th class="px-4 py-3 label-mono text-secondary">Servicio</th>
          <th class="px-4 py-3 label-mono text-secondary">Criterio</th>
          <th class="px-4 py-3 label-mono text-secondary">Base cálculo</th>
          <th class="px-4 py-3 label-mono text-secondary">Vence</th>
          <th class="px-4 py-3 label-mono text-secondary">Situacion</th>
          <th class="px-4 py-3 label-mono text-secondary">Responsable</th>
          <th class="px-4 py-3 label-mono text-secondary text-right">Acciones</th>
        </tr></thead>
        <tbody class="divide-y divide-secondary/10">
        <?php if (empty($snapshot['rows'])): ?><tr><td colspan="9" class="px-6 py-10 text-center label-mono text-[10px] text-secondary">No hay contratos que cumplan el filtro de vencimientos.</td></tr><?php endif; ?>
        <?php foreach (($snapshot['rows'] ?? []) as $row): ?>
          <?php
            $renewal = is_array($row['renewal'] ?? null) ? $row['renewal'] : [];
            $renewalChain = is_array($row['renewal_chain'] ?? null) ? $row['renewal_chain'] : [];
            $daysRemaining = (int) ($renewal['days_remaining'] ?? 0);
            $statusText = !empty($renewalChain['has_active_child'])
                ? ('Ya renovado (' . (int) ($renewalChain['active_child_count'] ?? 0) . ')')
                : ($daysRemaining < 0
                    ? ('Vencido hace ' . abs($daysRemaining) . ' dias')
                    : ($daysRemaining === 0 ? 'Vence hoy' : ('Vence en ' . $daysRemaining . ' dias')));
            $statusClass = !empty($renewalChain['has_active_child'])
                ? 'text-emerald-700 border-emerald-500/30 bg-emerald-500/10'
                : ($daysRemaining < 0 ? 'text-rose-700 border-rose-500/30 bg-rose-500/10' : ($daysRemaining <= 30 ? 'text-amber-700 border-amber-500/30 bg-amber-500/10' : 'text-sky-700 border-sky-500/30 bg-sky-500/10'));
          ?>
          <tr class="hover:bg-neutral/20 transition-colors">
            <td class="px-4 py-3">
              <button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="text-left">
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
              <p><?php echo s((string) ($renewal['source_label'] ?? 'Vencimiento')); ?></p>
              <?php if (($renewal['source'] ?? '') === 'retrocomision'): ?><p class="label-mono text-[9px] text-secondary"><?php echo s((string) ($renewal['retro_raw'] ?? '-')); ?></p><?php else: ?><p class="label-mono text-[9px] text-emerald-700">Fecha declarada</p><?php endif; ?>
            </td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($renewal['base_date'] ?? '—')); ?></td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($renewal['due_date'] ?? '-')); ?></td>
            <td class="px-4 py-3"><span class="inline-flex px-2 py-1 rounded-xs border label-mono text-[9px] <?php echo $statusClass; ?>"><?php echo s($statusText); ?></span></td>
            <td class="px-4 py-3 text-sm text-secondary">
              <p><?php echo s(trim((string) ($row['comercial_nombre'] ?? '')) !== '' ? (string) $row['comercial_nombre'] : 'Sin comercial'); ?></p>
              <p class="label-mono text-[9px] text-secondary"><?php echo s(trim((string) ($row['gerencia_nombre'] ?? '')) !== '' ? (string) $row['gerencia_nombre'] : 'Sin gerencia'); ?></p>
            </td>
            <td class="px-4 py-3 text-right">
              <div class="flex items-center justify-end gap-2">
                <button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-secondary/20 text-secondary label-mono text-[9px]">Abrir</button>
                <?php if (!empty($renewalChain['has_active_child']) && (int) ($renewalChain['latest_child_contract_id'] ?? 0) > 0): ?>
                  <button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) ($renewalChain['latest_child_contract_id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-emerald-500/30 text-emerald-700 label-mono text-[9px]">Ver renovación</button>
                <?php elseif ($canCreateContract): ?>
                  <button hx-get="router.php?view=energia_contrato_form&id=0&renew_from=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-1 rounded-xs border border-emerald-500/30 text-emerald-700 label-mono text-[9px]">Renovar</button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="px-4 py-3 border-t border-secondary/10 flex flex-wrap items-center justify-between gap-3" data-ds-component="table-footer">
      <?php $totalRows = (int) ($pagination['total_rows'] ?? 0); $currentPage = (int) ($pagination['page'] ?? 1); $totalPages = (int) ($pagination['total_pages'] ?? 1); $fromRow = $totalRows > 0 ? (($currentPage - 1) * $perPage) + 1 : 0; $toRow = min($totalRows, $currentPage * $perPage); ?>
      <p class="label-mono text-[10px] text-secondary">Mostrando <?php echo $fromRow; ?>-<?php echo $toRow; ?> de <?php echo $totalRows; ?> contratos · Página <?php echo $currentPage; ?> de <?php echo $totalPages; ?></p>
      <div class="flex flex-wrap items-center gap-2">
        <label class="inline-flex items-center gap-2 label-mono text-[9px] text-secondary">Por página
          <select id="energia-venc-per-page" class="h-8 rounded-md border border-secondary/20 bg-surface px-2 text-xs text-primary" data-core-select>
            <?php foreach ([10, 25, 50, 100] as $option): ?><option value="<?php echo $option; ?>" <?php echo $perPage === $option ? 'selected' : ''; ?>><?php echo $option; ?></option><?php endforeach; ?>
          </select>
        </label>
        <button type="button" data-energia-venc-page="<?php echo max(1, $currentPage - 1); ?>" <?php echo $currentPage <= 1 ? 'disabled' : ''; ?> class="h-8 rounded-md border border-secondary/20 px-3 label-mono text-[9px] text-secondary disabled:cursor-not-allowed disabled:opacity-40">Anterior</button>
        <?php foreach (array_unique(array_filter([1, $currentPage - 1, $currentPage, $currentPage + 1, $totalPages], static fn(int $value): bool => $value >= 1 && $value <= $totalPages)) as $i): ?><button type="button" data-energia-venc-page="<?php echo $i; ?>" class="h-8 min-w-8 rounded-md border px-2 label-mono text-[9px] <?php echo $i === $currentPage ? 'border-tertiary bg-tertiary text-white' : 'border-secondary/20 text-secondary'; ?>"><?php echo $i; ?></button><?php endforeach; ?>
        <button type="button" data-energia-venc-page="<?php echo min($totalPages, $currentPage + 1); ?>" <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?> class="h-8 rounded-md border border-secondary/20 px-3 label-mono text-[9px] text-secondary disabled:cursor-not-allowed disabled:opacity-40">Siguiente</button>
      </div>
    </div>
  </section>
</div>
<script data-fragment-script="energia-vencimientos-live">
(() => {
  const root = document.getElementById('energia-vencimientos-live');
  if (!root || root.dataset.liveReady === '1') return;
  root.dataset.liveReady = '1';
  const fieldIds = ['energia-venc-q', 'energia-venc-scope', 'energia-venc-renewal-status', 'energia-venc-servicio', 'energia-venc-estado', 'energia-venc-client-id', 'energia-venc-comercializadora', 'energia-venc-director', 'energia-venc-manager', 'energia-venc-owner', 'energia-venc-per-page'];
  const editableIds = fieldIds.filter((id) => !['energia-venc-client-id', 'energia-venc-per-page'].includes(id));
  const page = document.getElementById('energia-venc-page');
  const reset = root.querySelector('[data-energia-venc-reset]');
  const initial = Object.fromEntries(editableIds.map((id) => [id, document.getElementById(id)?.value || '']));
  let timer = 0;
  let refreshing = false;
  const values = () => {
    const result = {};
    fieldIds.forEach((id) => { const field = document.getElementById(id); if (field) result[field.name || (id === 'energia-venc-per-page' ? 'per_page' : id)] = field.value; });
    result.page = page?.value || '1';
    return result;
  };
  const syncReset = () => {
    if (!reset) return;
    const changed = editableIds.some((id) => (document.getElementById(id)?.value || '') !== initial[id]);
    reset.classList.toggle('hidden', !changed);
    reset.classList.toggle('inline-flex', changed);
  };
  const refresh = () => {
    if (refreshing || !window.htmx) return;
    refreshing = true;
    window.htmx.ajax('GET', 'router.php?view=energia_vencimientos', { target: '#main-content', swap: 'innerHTML', values: values() });
  };
  const schedule = (delay) => { window.clearTimeout(timer); timer = window.setTimeout(refresh, delay); };
  fieldIds.forEach((id) => {
    const field = document.getElementById(id);
    if (!field) return;
    field.addEventListener('change', () => { if (page) page.value = '1'; syncReset(); schedule(0); });
    field.addEventListener('input', () => { if (page) page.value = '1'; syncReset(); schedule(id === 'energia-venc-q' ? 260 : 0); });
  });
  root.querySelectorAll('[data-energia-venc-page]').forEach((button) => button.addEventListener('click', () => { if (button.disabled || !page) return; page.value = button.dataset.energiaVencPage || '1'; refresh(); }));
  reset?.addEventListener('click', () => { editableIds.forEach((id) => { const field = document.getElementById(id); if (field) field.value = initial[id] || ''; }); if (page) page.value = '1'; if (window.CoreSelect?.sync) window.CoreSelect.sync(root); syncReset(); refresh(); });
  syncReset();
})();
</script>
