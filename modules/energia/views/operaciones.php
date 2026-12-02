<?php
require_once __DIR__ . '/../actions/_common.php';
if (!energia_db_has_tables($pdo)) {
    echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos.</p></div>';
    return;
}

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
$groupId = (int) ($current_group_id ?? $_SESSION['group_id'] ?? 0) ?: null;
$canSeeMoney = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('energia', 'energia_contratos.ver_comisiones', $groupId);
$snap = energia_operaciones_snapshot($pdo, $filters);
$peopleFilters = energia_people_filters($pdo);
$responsables = $canSeeMoney ? energia_responsable_dashboard($pdo, $filters) : [];
$serviceLabels = energia_service_labels();
$stateLabels = [];
foreach (energia_estados($pdo) as $estadoRow) {
    if (!is_array($estadoRow)) {
        continue;
    }
    $stateLabels[(string) ($estadoRow['clave'] ?? '')] = (string) ($estadoRow['nombre'] ?? '');
}
?>
<div class="space-y-5" data-core-select-engine="native">
  <?php ob_start(); ?>
    <div class="flex flex-wrap gap-2 justify-end">
      <button hx-get="router.php?view=energia_contratos" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Abrir contratos</button>
      <button hx-get="router.php?view=energia_vencimientos" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Vencimientos</button>
      <button hx-get="router.php?view=energia_renovaciones" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Renovaciones</button>
      <?php if ((int) ($snap['kpis']['desbloqueos_pendientes'] ?? 0) > 0): ?><button hx-get="router.php?view=energia_desbloqueos" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex"><span>Desbloqueos</span> <?php echo ui_render_badge((string) (int) $snap['kpis']['desbloqueos_pendientes'], 'warning', 'soft', 'xs'); ?></button><?php endif; ?>
      <button hx-get="router.php?view=energia_informes" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Informes</button>
    </div>
  <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'dashboard'; $moduleHeroTitle = 'Energía · Operaciones'; $moduleHeroDescription = 'Vista operativa para controlar pipeline, bajas, actividad y rendimiento por gerencia.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>

  <section class="bg-surface rounded-lg border border-secondary/10 p-4">
    <div class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
      <label class="block"><span class="label-mono text-[10px] text-secondary">Director</span><select id="energia-op-director" data-core-select class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">Todos</option><?php foreach (($peopleFilters['directores'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['director_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Gerente</span><select id="energia-op-manager" data-core-select class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">Todos</option><?php foreach (($peopleFilters['gerentes'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['manager_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Comercial</span><select id="energia-op-owner" data-core-select class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">Todos</option><?php foreach (($peopleFilters['comerciales'] ?? []) as $user): ?><option value="<?php echo (int) ($user['id'] ?? 0); ?>" <?php echo (int) $filters['owner_user_id'] === (int) ($user['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($user['name'] ?? '')); ?></option><?php endforeach; ?></select></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Desde</span><input id="energia-op-desde" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Desde" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" value="<?php echo s((string) $filters['desde']); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
      <label class="block"><span class="label-mono text-[10px] text-secondary">Hasta</span><input id="energia-op-hasta" type="text" data-core-datepicker data-core-datepicker-compact="true" data-core-datepicker-placeholder="Hasta" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" value="<?php echo s((string) $filters['hasta']); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
      <div class="flex gap-2">
        <button
          hx-get="router.php?view=energia_operaciones"
          hx-target="#main-content"
          hx-vals='js:{director_user_id: document.getElementById("energia-op-director")?.value || "", manager_user_id: document.getElementById("energia-op-manager")?.value || "", owner_user_id: document.getElementById("energia-op-owner")?.value || "", "energia-desde": document.getElementById("energia-op-desde")?.value || "", "energia-hasta": document.getElementById("energia-op-hasta")?.value || ""}'
          class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex"
        >Filtrar</button>
        <button hx-get="router.php?view=energia_operaciones" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Reset</button>
      </div>
    </div>
  </section>

  <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Contratos</p><p class="text-2xl font-bold text-primary"><?php echo (int) $snap['kpis']['contratos']; ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Activos</p><p class="text-2xl font-bold text-primary"><?php echo (int) $snap['kpis']['activos']; ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Pipeline abierto</p><p class="text-2xl font-bold text-primary"><?php echo (int) $snap['kpis']['pendientes']; ?></p></div>
    <?php if ($canSeeMoney): ?><div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Ingreso estimado</p><p class="text-2xl font-bold text-primary"><?php echo number_format((float) $snap['kpis']['ingreso_estimado'], 2, ',', '.'); ?> €</p></div><?php endif; ?>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Incidencias operativas</p><p class="text-2xl font-bold text-primary"><?php echo (int) $snap['kpis']['incidencias']; ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Bajas del mes</p><p class="text-2xl font-bold text-primary"><?php echo (int) $snap['kpis']['bajas_mes']; ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Cancelaciones del mes</p><p class="text-2xl font-bold text-primary"><?php echo (int) $snap['kpis']['cancelaciones_mes']; ?></p></div>
    <?php if ($canSeeMoney): ?>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Pagos cía pendientes</p><p class="text-2xl font-bold text-primary"><?php echo (int) $snap['kpis']['pagos_pendientes']; ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Recoveries pendientes</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($snap['kpis']['recoveries_pendientes'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Recoveries aplicadas</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($snap['kpis']['recoveries_aplicadas'] ?? 0); ?></p></div>
    <?php endif; ?>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Desbloqueos pendientes</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($snap['kpis']['desbloqueos_pendientes'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Retro vencida</p><p class="text-2xl font-bold text-rose-700"><?php echo (int) ($snap['kpis']['vencimientos_vencidos'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Vencen en 30 dias</p><p class="text-2xl font-bold text-amber-700"><?php echo (int) ($snap['kpis']['vencimientos_30'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Ya renovados</p><p class="text-2xl font-bold text-emerald-700"><?php echo (int) ($snap['kpis']['vencimientos_renovados'] ?? 0); ?></p></div>
    <div class="bg-surface rounded-lg border border-secondary/10 p-4"><p class="label-mono text-[10px] text-secondary">Pendientes de renovar</p><p class="text-2xl font-bold text-primary"><?php echo (int) ($snap['kpis']['renovaciones_pendientes'] ?? 0); ?></p></div>
  </div>

  <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10">
        <h3 class="font-display font-bold text-primary">Estados del pipeline</h3>
      </div>
      <div class="p-4 space-y-3">
        <?php foreach ($snap['by_state'] as $state => $count): ?>
          <?php $pct = (int) $snap['kpis']['contratos'] > 0 ? round(((int) $count / (int) $snap['kpis']['contratos']) * 100, 1) : 0; ?>
          <div>
            <div class="flex items-center justify-between gap-2 text-sm">
              <span class="text-primary font-semibold"><?php echo s($stateLabels[$state] ?? ucfirst((string) $state)); ?></span>
              <span class="label-mono text-secondary"><?php echo (int) $count; ?> · <?php echo number_format((float) $pct, 1, ',', '.'); ?>%</span>
            </div>
            <div class="mt-2 h-2 rounded-full bg-neutral/60 overflow-hidden"><div class="h-full bg-tertiary" style="width: <?php echo max(0, min(100, (float) $pct)); ?>%"></div></div>
          </div>
        <?php endforeach; ?>
        <?php if (empty($snap['by_state'])): ?><p class="text-sm text-secondary">Sin contratos para calcular el pipeline.</p><?php endif; ?>
      </div>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10">
        <h3 class="font-display font-bold text-primary">Servicios</h3>
      </div>
      <div class="p-4 space-y-3">
        <?php foreach ($snap['by_service'] as $service => $count): ?>
          <?php $pct = (int) $snap['kpis']['contratos'] > 0 ? round(((int) $count / (int) $snap['kpis']['contratos']) * 100, 1) : 0; ?>
          <div class="flex items-center justify-between gap-2 text-sm">
            <span class="text-primary font-semibold"><?php echo s($serviceLabels[$service] ?? ucfirst((string) $service)); ?></span>
            <span class="label-mono text-secondary"><?php echo (int) $count; ?> · <?php echo number_format((float) $pct, 1, ',', '.'); ?>%</span>
          </div>
        <?php endforeach; ?>
        <?php if (empty($snap['by_service'])): ?><p class="text-sm text-secondary">Sin distribución por servicio todavía.</p><?php endif; ?>
      </div>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10">
        <h3 class="font-display font-bold text-primary">Actividad reciente</h3>
      </div>
      <div class="p-4 space-y-3">
        <?php foreach ($snap['activity'] as $event): ?>
          <article class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-2">
            <div class="flex items-start justify-between gap-3">
              <div>
                <p class="text-sm font-semibold text-primary"><?php echo s((string) ($event['contrato_ref'] ?? '')); ?> · <?php echo s((string) ($event['cliente_nombre'] ?? '')); ?></p>
                <p class="label-mono text-[10px] text-secondary"><?php echo s(energia_event_type_label((string) ($event['tipo'] ?? ''))); ?> · <?php echo s((string) ($event['detalle'] ?? '')); ?></p>
                <?php if ((int) ($event['actor_user_id'] ?? 0) > 0): ?><p class="label-mono text-[9px] text-secondary mt-1"><?php echo s(trim((string) ($event['actor_name'] ?? '')) !== '' ? (string) $event['actor_name'] : ('Usuario #' . (int) $event['actor_user_id'])); ?></p><?php endif; ?>
              </div>
              <button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) ($event['contrato_id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Ver expediente</button>
            </div>
            <p class="label-mono text-[9px] text-secondary mt-2"><?php echo s(energia_format_datetime((string) ($event['created_at'] ?? ''))); ?></p>
          </article>
        <?php endforeach; ?>
        <?php if (empty($snap['activity'])): ?><p class="text-sm text-secondary">Sin actividad registrada.</p><?php endif; ?>
      </div>
    </section>
  </div>

  <?php if ((int) ($snap['kpis']['desbloqueos_pendientes'] ?? 0) > 0): ?>
  <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between gap-3">
      <div>
        <h3 class="font-display font-bold text-primary">Desbloqueos pendientes</h3>
        <p class="label-mono text-[10px] text-secondary mt-1">Contratos bloqueados por posible duplicado todavía sin revisión.</p>
      </div>
      <button hx-get="router.php?view=energia_desbloqueos&estado=pendiente" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Abrir cola</button>
    </div>
    <table data-ds-component="table" class="min-w-full">
      <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Contrato</th><th class="px-4 py-3 label-mono text-secondary text-left">Criterio</th><th class="px-4 py-3 label-mono text-secondary text-left">Duplicado detectado</th><th class="px-4 py-3 label-mono text-secondary text-left">Creado</th></tr></thead>
      <tbody>
      <?php foreach (($snap['duplicate_reviews'] ?? []) as $review): ?>
        <tr class="border-b border-secondary/10">
          <td class="px-4 py-3">
            <button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) ($review['contrato_id'] ?? 0); ?>" hx-target="#main-content" class="text-left">
              <p class="font-semibold text-primary text-sm"><?php echo s((string) ($review['contrato_ref'] ?? '')); ?></p>
              <p class="text-xs text-secondary"><?php echo s((string) ($review['cliente_nombre'] ?? '')); ?></p>
            </button>
          </td>
          <td class="px-4 py-3 text-sm text-primary">
            <p><?php echo s((string) ($review['criterio'] ?? '')); ?></p>
            <?php if (trim((string) ($review['valor_detectado'] ?? '')) !== ''): ?><p class="text-xs text-secondary mt-1"><?php echo s((string) $review['valor_detectado']); ?></p><?php endif; ?>
          </td>
          <td class="px-4 py-3 text-sm text-secondary"><?php echo s(trim((string) ($review['contrato_duplicado_ref'] ?? '')) !== '' ? ((string) $review['contrato_duplicado_ref'] . ' · ' . (string) ($review['contrato_duplicado_cliente'] ?? '')) : 'Sin contrato asociado'); ?></td>
          <td class="px-4 py-3 text-sm text-primary"><?php echo s(energia_format_datetime((string) ($review['created_at'] ?? ''))); ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
  <?php endif; ?>

  <?php if ((int) ($snap['renewal_alert_summary']['alert_total'] ?? 0) > 0 || (int) ($snap['kpis']['renovaciones_pendientes'] ?? 0) > 0): ?>
  <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between gap-3">
      <div>
        <h3 class="font-display font-bold text-primary">Renovaciones pendientes</h3>
        <p class="label-mono text-[10px] text-secondary mt-1">
          <?php if (!empty($snap['renewal_alert_summary']['enabled'])): ?>
            Alertas activas · ventana <?php echo (int) ($snap['renewal_alert_summary']['lead_days'] ?? 30); ?> días · <?php echo (int) ($snap['renewal_alert_summary']['overdue'] ?? 0); ?> vencidas
          <?php else: ?>
            Seguimiento operativo manual desde vencimientos. Activa alertas automáticas en Configuración para crear avisos y tareas.
          <?php endif; ?>
        </p>
      </div>
      <button hx-get="router.php?view=energia_renovaciones" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Abrir bandeja</button>
    </div>
    <table data-ds-component="table" class="min-w-full">
      <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Contrato</th><th class="px-4 py-3 label-mono text-secondary text-left">Servicio</th><th class="px-4 py-3 label-mono text-secondary text-left">Responsable</th><th class="px-4 py-3 label-mono text-secondary text-left">Estado renovación</th><th class="px-4 py-3 label-mono text-secondary text-left">Acciones</th></tr></thead>
      <tbody>
      <?php foreach (($snap['renewal_alerts'] ?? []) as $row): ?>
        <?php
          $daysRemaining = (int) (($row['renewal']['days_remaining'] ?? 0));
          $dueDate = trim((string) ($row['renewal']['due_date'] ?? ''));
          $statusText = $daysRemaining < 0
            ? ('Vencido hace ' . abs($daysRemaining) . ' día' . (abs($daysRemaining) === 1 ? '' : 's'))
            : ($daysRemaining === 0
                ? 'Vence hoy'
                : ('Vence en ' . $daysRemaining . ' día' . ($daysRemaining === 1 ? '' : 's')));
          $statusTone = $daysRemaining < 0 ? 'text-rose-700' : ($daysRemaining <= 30 ? 'text-amber-700' : 'text-primary');
        ?>
        <tr class="border-b border-secondary/10">
          <td class="px-4 py-3">
            <button hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="text-left">
              <p class="font-semibold text-primary text-sm"><?php echo s((string) ($row['contrato_ref'] ?? '')); ?></p>
              <p class="text-xs text-secondary"><?php echo s((string) ($row['cliente_nombre'] ?? '')); ?></p>
            </button>
          </td>
          <td class="px-4 py-3 text-sm text-primary"><?php echo s($serviceLabels[(string) ($row['servicio'] ?? '')] ?? ucfirst((string) ($row['servicio'] ?? ''))); ?></td>
          <td class="px-4 py-3 text-sm text-secondary">
            <?php echo s(trim((string) ($row['comercial_nombre'] ?? '')) !== '' ? (string) ($row['comercial_nombre'] ?? '') : 'Sin comercial'); ?>
            <?php if (trim((string) ($row['gerencia_nombre'] ?? '')) !== ''): ?><p class="text-xs text-secondary mt-1"><?php echo s((string) ($row['gerencia_nombre'] ?? '')); ?></p><?php endif; ?>
          </td>
          <td class="px-4 py-3 text-sm">
            <p class="font-semibold <?php echo s($statusTone); ?>"><?php echo s($statusText); ?></p>
            <?php if ($dueDate !== ''): ?><p class="text-xs text-secondary mt-1">Objetivo: <?php echo s($dueDate); ?></p><?php endif; ?>
          </td>
          <td class="px-4 py-3">
            <div class="flex flex-wrap gap-2">
              <button hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Abrir</button>
              <button hx-get="router.php?view=energia_contrato_form&id=0&renew_from=<?php echo (int) ($row['id'] ?? 0); ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex"><?php echo ui_render_badge('Renovar', 'warning', 'soft', 'xs'); ?></button>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($snap['renewal_alerts'])): ?>
        <tr><td colspan="5" class="px-4 py-10 text-center label-mono text-[10px] text-secondary">No hay contratos dentro de la ventana de alerta. El monitor general sigue mostrando el total pendiente.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </section>
  <?php endif; ?>

  <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
        <h3 class="font-display font-bold text-primary">Gerencias</h3>
        <button hx-get="router.php?view=energia_gerencias" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Ver gerencias</button>
      </div>
      <table data-ds-component="table" class="min-w-full">
        <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Gerencia</th><th class="px-4 py-3 label-mono text-secondary text-left">Jerarquía</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Activos</th><th class="px-4 py-3 label-mono text-secondary text-left">Pendientes</th><?php if ($canSeeMoney): ?><th class="px-4 py-3 label-mono text-secondary text-left">Ingreso</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($snap['gerencias'] as $ger): ?>
          <?php
            $hierarchy = trim(implode(' / ', array_values(array_filter([
              trim((string) ($ger['director_nombre'] ?? '')) !== '' ? 'Dir. ' . trim((string) ($ger['director_nombre'] ?? '')) : '',
              trim((string) ($ger['gerente_nombre'] ?? '')) !== '' ? 'Ger. ' . trim((string) ($ger['gerente_nombre'] ?? '')) : '',
            ], static fn(string $v): bool => $v !== ''))));
          ?>
          <tr class="border-b border-secondary/10">
            <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($ger['nombre'] ?? 'Sin gerencia')); ?></td>
            <td class="px-4 py-3 text-sm text-secondary"><?php echo s($hierarchy !== '' ? $hierarchy : '-'); ?></td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($ger['contratos'] ?? 0); ?></td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($ger['activos'] ?? 0); ?></td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($ger['pendientes'] ?? 0); ?></td>
            <?php if ($canSeeMoney): ?><td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($ger['ingreso'] ?? 0), 2, ',', '.'); ?> €</td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($snap['gerencias'])): ?><tr><td colspan="<?php echo $canSeeMoney ? 6 : 5; ?>" class="px-4 py-10 text-center label-mono text-[10px] text-secondary">Sin métricas por gerencia todavía.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </section>

    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10">
        <h3 class="font-display font-bold text-primary">Bajas y cancelaciones</h3>
      </div>
      <table data-ds-component="table" class="min-w-full">
        <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Contrato</th><th class="px-4 py-3 label-mono text-secondary text-left">Servicio</th><th class="px-4 py-3 label-mono text-secondary text-left">Gerencia</th><th class="px-4 py-3 label-mono text-secondary text-left">Baja / cancelacion</th></tr></thead>
        <tbody>
        <?php foreach ($snap['bajas'] as $row): ?>
          <tr class="border-b border-secondary/10">
            <td class="px-4 py-3">
              <button hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) $row['id']; ?>" hx-target="#main-content" class="text-left">
                <p class="font-semibold text-primary text-sm"><?php echo s((string) $row['contrato_ref']); ?></p>
                <p class="text-xs text-secondary"><?php echo s((string) $row['cliente_nombre']); ?></p>
              </button>
            </td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo s($serviceLabels[(string) ($row['servicio'] ?? '')] ?? ucfirst((string) ($row['servicio'] ?? ''))); ?></td>
            <td class="px-4 py-3 text-sm text-secondary"><?php echo s((string) ($row['gerencia_nombre'] ?? 'Sin gerencia')); ?></td>
            <td class="px-4 py-3 text-sm text-primary"><?php echo s(trim((string) ($row['fecha_baja'] ?? '')) !== '' ? ('Baja: ' . (string) $row['fecha_baja']) : ('Cancel.: ' . (string) ($row['fecha_cancelacion'] ?? ''))); ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($snap['bajas'])): ?><tr><td colspan="4" class="px-4 py-10 text-center label-mono text-[10px] text-secondary">Sin bajas ni cancelaciones registradas.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </section>
  </div>

  <?php if ($canSeeMoney): ?><section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
    <div class="px-4 py-3 border-b border-secondary/10">
      <h3 class="font-display font-bold text-primary">Recoveries auditadas</h3>
    </div>
    <table data-ds-component="table" class="min-w-full">
      <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Contrato</th><th class="px-4 py-3 label-mono text-secondary text-left">Periodo</th><th class="px-4 py-3 label-mono text-secondary text-left">Estado</th><th class="px-4 py-3 label-mono text-secondary text-left">Importe</th><th class="px-4 py-3 label-mono text-secondary text-left">Notas</th></tr></thead>
      <tbody>
      <?php foreach (($snap['recoveries'] ?? []) as $row): ?>
        <tr class="border-b border-secondary/10">
          <td class="px-4 py-3">
            <button hx-get="router.php?view=energia_contrato_form&id=<?php echo (int) ($row['contrato_id'] ?? 0); ?>" hx-target="#main-content" class="text-left">
              <p class="font-semibold text-primary text-sm"><?php echo s((string) ($row['contrato_ref'] ?? '')); ?></p>
              <p class="text-xs text-secondary"><?php echo s((string) ($row['cliente_nombre'] ?? '')); ?></p>
            </button>
          </td>
          <td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['periodo'] ?? '')); ?></td>
          <td class="px-4 py-3 text-sm text-primary"><?php echo s(trim((string) ($row['recovery_status'] ?? '')) ?: 'pendiente'); ?></td>
          <td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['ingreso_bruto'] ?? 0), 2, ',', '.'); ?> €</td>
          <td class="px-4 py-3 text-sm text-secondary"><?php echo s(trim((string) ($row['recovery_notes'] ?? '')) !== '' ? (string) $row['recovery_notes'] : (string) ($row['motivo_ajuste'] ?? '')); ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($snap['recoveries'])): ?><tr><td colspan="5" class="px-4 py-10 text-center label-mono text-[10px] text-secondary">Sin recoveries auditadas todavía.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </section><?php endif; ?>

  <?php if ($canSeeMoney): ?><div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10"><h3 class="font-display font-bold text-primary">Economía por director</h3></div>
      <table data-ds-component="table" class="min-w-full">
        <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Director</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Bruto</th></tr></thead>
        <tbody>
        <?php foreach (array_slice((array) ($responsables['directores'] ?? []), 0, 8) as $row): ?>
          <tr class="border-b border-secondary/10"><td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['nombre'] ?? 'Sin director')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['contratos'] ?? 0); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['bruto'] ?? 0), 2, ',', '.'); ?> €</td></tr>
        <?php endforeach; ?>
        <?php if (empty($responsables['directores'])): ?><tr><td colspan="3" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin datos.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </section>
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10"><h3 class="font-display font-bold text-primary">Economía por gerente</h3></div>
      <table data-ds-component="table" class="min-w-full">
        <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Gerente</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Bruto</th></tr></thead>
        <tbody>
        <?php foreach (array_slice((array) ($responsables['gerentes'] ?? []), 0, 8) as $row): ?>
          <tr class="border-b border-secondary/10"><td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['nombre'] ?? 'Sin gerente')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['contratos'] ?? 0); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['bruto'] ?? 0), 2, ',', '.'); ?> €</td></tr>
        <?php endforeach; ?>
        <?php if (empty($responsables['gerentes'])): ?><tr><td colspan="3" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin datos.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </section>
    <section class="bg-surface rounded-lg border border-secondary/10 overflow-hidden">
      <div class="px-4 py-3 border-b border-secondary/10"><h3 class="font-display font-bold text-primary">Economía por comercial</h3></div>
      <table data-ds-component="table" class="min-w-full">
        <thead><tr class="bg-neutral/40 border-b border-secondary/10"><th class="px-4 py-3 label-mono text-secondary text-left">Comercial</th><th class="px-4 py-3 label-mono text-secondary text-left">Contratos</th><th class="px-4 py-3 label-mono text-secondary text-left">Bruto</th></tr></thead>
        <tbody>
        <?php foreach (array_slice((array) ($responsables['comerciales'] ?? []), 0, 8) as $row): ?>
          <tr class="border-b border-secondary/10"><td class="px-4 py-3 text-sm text-primary"><?php echo s((string) ($row['nombre'] ?? 'Sin comercial')); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo (int) ($row['contratos'] ?? 0); ?></td><td class="px-4 py-3 text-sm text-primary"><?php echo number_format((float) ($row['bruto'] ?? 0), 2, ',', '.'); ?> €</td></tr>
        <?php endforeach; ?>
        <?php if (empty($responsables['comerciales'])): ?><tr><td colspan="3" class="px-4 py-8 text-center label-mono text-[10px] text-secondary">Sin datos.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </section>
  </div><?php endif; ?>
</div>
