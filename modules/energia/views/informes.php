<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) { echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos.</p></div>'; return; }
$filters = [
  'director_user_id' => (int) ($_GET['director_user_id'] ?? 0),
  'manager_user_id' => (int) ($_GET['manager_user_id'] ?? 0),
  'owner_user_id' => (int) ($_GET['owner_user_id'] ?? 0),
  'desde' => trim((string) ($_GET['energia-desde'] ?? $_GET['desde'] ?? '')),
  'hasta' => trim((string) ($_GET['energia-hasta'] ?? $_GET['hasta'] ?? '')),
];
$roleFiltersRequested = (int) $filters['director_user_id'] > 0 || (int) $filters['manager_user_id'] > 0 || (int) $filters['owner_user_id'] > 0;
if (!$roleFiltersRequested && isset($current_user_id) && (int) $current_user_id > 0) {
  $scope = energia_default_scope_filters($pdo, (int) $current_user_id, (int) ($current_group_id ?? $_SESSION['group_id'] ?? 0) ?: null);
  $filters = array_merge($filters, (array) ($scope['filters'] ?? []));
}
$kpis = ['contratos'=>0,'activos'=>0,'bruto'=>0.0];
$serviceFieldsConfig = energia_service_fields_config($pdo);
$serviceLabels = energia_service_labels();
$peopleFilters = energia_people_filters($pdo);
$responsables = energia_responsable_dashboard($pdo, $filters);
$byService = [];
foreach (energia_service_keys() as $serviceKey) {
  $byService[$serviceKey] = ['total' => 0, 'active' => 0, 'complete' => 0];
}
try {
  $roleFilters = energia_contract_role_filters($pdo, $filters);
  $accessScope = energia_contract_context_scope($pdo, $filters, 'c', 'energia_reports_access');
  $periodFilters = energia_contract_period_filters($filters, 'c');
  $where = array_merge((array) ($accessScope['where'] ?? []), (array) ($roleFilters['where'] ?? []), (array) ($periodFilters['where'] ?? []));
  $params = array_merge((array) ($accessScope['params'] ?? []), (array) ($roleFilters['params'] ?? []), (array) ($periodFilters['params'] ?? []));
  $where[] = energia_contract_active_where($pdo, 'c');
  $sql = 'SELECT c.estado, c.servicio, c.comision_estimada, c.bonus_estimado, c.datos_json FROM mod_energia_contratos c LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $kpis['contratos']=count($rows);
  foreach($rows as $r){
    $estado = (string)($r['estado'] ?? '');
    $servicio = (string)($r['servicio'] ?? 'electricidad');
    if (!isset($byService[$servicio])) { $servicio = 'electricidad'; }
    if($estado==='activo')$kpis['activos']++;
    $kpis['bruto']+=(float)$r['comision_estimada']+(float)$r['bonus_estimado'];
    $byService[$servicio]['total']++;
    if ($estado === 'activo') { $byService[$servicio]['active']++; }

    $datos = json_decode((string)($r['datos_json'] ?? ''), true);
    $defs = $serviceFieldsConfig[$servicio] ?? [];
    $svcVals = is_array($datos) && isset($datos['service_fields'][$servicio]) && is_array($datos['service_fields'][$servicio]) ? $datos['service_fields'][$servicio] : [];
    $required = array_values(array_filter($defs, static fn($d): bool => is_array($d) && !empty($d['required']) && (!array_key_exists('metric', $d) || !empty($d['metric']))));
    $isComplete = true;
    foreach ($required as $d) {
      $key = (string)($d['key'] ?? '');
      if ($key === '') { continue; }
      if (trim((string)($svcVals[$key] ?? '')) === '') { $isComplete = false; break; }
    }
    if ($isComplete) { $byService[$servicio]['complete']++; }
  }
} catch(Throwable $e){}
?>
<div class="space-y-4" data-core-select-engine="native">
<?php $moduleHeroActionsHtml = ''; $moduleHeroKey = 'energy'; $moduleHeroTitle = 'Energía · Informes'; $moduleHeroDescription = 'Lectura consolidada de actividad, contratos y responsables del módulo.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
<section class="bg-surface rounded-lg border border-secondary/10 p-4">
  <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
    <label class="block"><span class="label-mono text-[10px] text-secondary">Director</span><select id="energia-inf-director" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos</option><?php foreach (($peopleFilters['directores'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['director_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Gerente</span><select id="energia-inf-manager" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos</option><?php foreach (($peopleFilters['gerentes'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['manager_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Comercial</span><select id="energia-inf-owner" data-core-select class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20"><option value="">Todos</option><?php foreach (($peopleFilters['comerciales'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['owner_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Desde</span><input id="energia-inf-desde" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" value="<?php echo s((string) $filters['desde']); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Hasta</span><input id="energia-inf-hasta" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" value="<?php echo s((string) $filters['hasta']); ?>" class="w-full mt-1 bg-neutral px-3 py-2 rounded-md text-sm border border-secondary/20 focus:border-tertiary outline-hidden"></label>
    <div class="flex gap-2 md:col-span-2">
      <button hx-get="router.php?view=energia_informes" hx-target="#main-content" hx-vals='js:{director_user_id: document.getElementById("energia-inf-director")?.value || "", manager_user_id: document.getElementById("energia-inf-manager")?.value || "", owner_user_id: document.getElementById("energia-inf-owner")?.value || "", "energia-desde": document.getElementById("energia-inf-desde")?.value || "", "energia-hasta": document.getElementById("energia-inf-hasta")?.value || ""}' class="px-4 py-2 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase">Filtrar</button>
      <button hx-get="router.php?view=energia_informes" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 label-mono text-[10px]">Reset</button>
    </div>
  </div>
</section>
<div class="grid grid-cols-1 md:grid-cols-3 gap-3"><div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Contratos</p><p class="text-2xl font-bold"><?php echo $kpis['contratos']; ?></p></div><div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Activos</p><p class="text-2xl font-bold"><?php echo $kpis['activos']; ?></p></div><div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Ingreso estimado</p><p class="text-2xl font-bold"><?php echo number_format($kpis['bruto'],2); ?> €</p></div></div>
<div class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
  <table data-ds-component="table" class="min-w-full">
    <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Servicio</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Activos</th><th class="px-4 py-3 label-mono text-secondary text-left">Fichas completas</th><th class="px-4 py-3 label-mono text-secondary text-left">% completitud</th></tr></thead>
    <tbody>
    <?php foreach ($byService as $service => $m): ?>
      <?php $pct = ((int)$m['total'] > 0) ? round(((int)$m['complete'] / (int)$m['total']) * 100, 1) : 0; ?>
      <tr class="border-b border-secondary/10">
        <td class="px-4 py-3 text-sm text-primary"><?php echo s($serviceLabels[$service] ?? ucfirst($service)); ?></td>
        <td class="px-4 py-3 text-sm text-primary"><?php echo (int)$m['total']; ?></td>
        <td class="px-4 py-3 text-sm text-primary"><?php echo (int)$m['active']; ?></td>
        <td class="px-4 py-3 text-sm text-primary"><?php echo (int)$m['complete']; ?></td>
        <td class="px-4 py-3 text-sm text-primary"><?php echo number_format($pct, 1); ?>%</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
  <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden"><div class="px-4 py-3 border-b border-secondary/10"><h3 class="font-display font-bold text-primary">Directores</h3></div><table data-ds-component="table" class="min-w-full"><thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Responsable</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Bruto</th></tr></thead><tbody><?php foreach (array_slice((array) ($responsables['directores'] ?? []), 0, 10) as $row): ?><tr class="border-b border-secondary/10"><td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['nombre'] ?? 'Sin director')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['contratos'] ?? 0); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['bruto'] ?? 0), 2, ',', '.'); ?> €</td></tr><?php endforeach; ?><?php if (empty($responsables['directores'])): ?><tr><td colspan="3" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin datos.</td></tr><?php endif; ?></tbody></table></section>
  <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden"><div class="px-4 py-3 border-b border-secondary/10"><h3 class="font-display font-bold text-primary">Gerentes</h3></div><table data-ds-component="table" class="min-w-full"><thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Responsable</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Bruto</th></tr></thead><tbody><?php foreach (array_slice((array) ($responsables['gerentes'] ?? []), 0, 10) as $row): ?><tr class="border-b border-secondary/10"><td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['nombre'] ?? 'Sin gerente')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['contratos'] ?? 0); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['bruto'] ?? 0), 2, ',', '.'); ?> €</td></tr><?php endforeach; ?><?php if (empty($responsables['gerentes'])): ?><tr><td colspan="3" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin datos.</td></tr><?php endif; ?></tbody></table></section>
  <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden"><div class="px-4 py-3 border-b border-secondary/10"><h3 class="font-display font-bold text-primary">Comerciales</h3></div><table data-ds-component="table" class="min-w-full"><thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Responsable</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Bruto</th></tr></thead><tbody><?php foreach (array_slice((array) ($responsables['comerciales'] ?? []), 0, 10) as $row): ?><tr class="border-b border-secondary/10"><td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['nombre'] ?? 'Sin comercial')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['contratos'] ?? 0); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['bruto'] ?? 0), 2, ',', '.'); ?> €</td></tr><?php endforeach; ?><?php if (empty($responsables['comerciales'])): ?><tr><td colspan="3" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin datos.</td></tr><?php endif; ?></tbody></table></section>
</div>
</div>
