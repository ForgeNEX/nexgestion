<?php
/**
 * DocuInmo · Panel principal
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/_helpers.php';

// ── Captura cualquier fatal y muestra un error legible (no 500 mudo) ──────
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {

$flash = is_array($module_action_result ?? null) ? $module_action_result : null;

$activeTab = trim((string)($_GET['tab_panel'] ?? 'expedientes'));
if (!in_array($activeTab, ['expedientes', 'busqueda', 'actividad'], true)) {
    $activeTab = 'expedientes';
}

$filterSearch    = trim((string)($_GET['q'] ?? ''));
$filterTipo      = trim((string)($_GET['operacion_tipo'] ?? ''));
$filterEstado    = trim((string)($_GET['estado'] ?? ''));
$filterMinPrice  = trim((string)($_GET['min_price'] ?? ''));
$filterMaxPrice  = trim((string)($_GET['max_price'] ?? ''));
$filterMinDays   = trim((string)($_GET['min_days'] ?? ''));
$filterMaxDays   = trim((string)($_GET['max_days'] ?? ''));

$permissionManager = $gestor_modulos ?? null;
$groupId = (int)($current_group_id ?? 0);
$hasModulePermission = static function (string $permission) use ($permissionManager, $groupId): bool {
    return is_object($permissionManager)
        && method_exists($permissionManager, 'tienePermiso')
        && $permissionManager->tienePermiso('docuinmo', $permission, $groupId);
};
$canCreateExpediente = $hasModulePermission('docuinmo_panel.gestionar')
    && ($hasModulePermission('docuinmo_nuevo.ver') || $hasModulePermission('docuinmo_nuevo.gestionar'));
$canOpenSettings = $hasModulePermission('docuinmo_ajustes.ver')
    || $hasModulePermission('docuinmo_ajustes.gestionar');
$canMoveExpedientes = $hasModulePermission('docuinmo_expediente.gestionar');
$statusTone = static fn(string $status): string => match (strtoupper($status)) {
    'ACTIVO' => 'success',
    'PAUSADO' => 'warning',
    'BLOQUEADO' => 'danger',
    'COMPLETADO' => 'info',
    default => 'neutral',
};

$defaultView = di_get_default_view($pdo);
$mode        = trim((string)($_GET['modo'] ?? $defaultView));
if (!in_array($mode, ['kanban', 'lista'], true)) {
    $mode = $defaultView;
}

$visiblePanelTabs = di_get_panel_tabs_visible($pdo);

// Clientes para el modal "Nuevo"
$clients = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$users   = $pdo->query('SELECT id, name FROM users ORDER BY name ASC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Fases para mostrar columnas Kanban
//   - Si el usuario eligió un tipo de operación concreto en el filtro → fases de ese tipo
//   - Si no eligió ninguno ("Todos los tipos") → fases genéricas configuradas en Ajustes
//   - Si no hay fases genéricas, fallback a las de COMPRA para no dejar el kanban vacío
$allOpLabels = di_all_operation_types($pdo);
if ($filterTipo !== '') {
    $phases       = di_phases_for($pdo, $filterTipo);
    $kanbanLabel  = $allOpLabels[$filterTipo] ?? $filterTipo;
    $kanbanScope  = 'op';
} else {
    $phases = di_generic_phases($pdo, true);
    if ($phases) {
        $kanbanLabel = 'Genéricas';
        $kanbanScope = 'generic';
    } else {
        $phases       = di_phases_for($pdo, 'COMPRA');
        $kanbanLabel  = 'Compra';
        $kanbanScope  = 'op_fallback';
    }
}

// Query base
$conds  = ['1 = 1'];
$params = [];
if ($filterSearch !== '') {
    $conds[] = '(e.titulo LIKE ? OR e.code LIKE ? OR e.property_address LIKE ? OR c.name LIKE ?)';
    $like = '%' . $filterSearch . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($filterTipo !== '') {
    $conds[]  = 'e.operacion_tipo = ?';
    $params[] = $filterTipo;
}
if ($filterEstado !== '') {
    $conds[]  = 'e.estado = ?';
    $params[] = $filterEstado;
}
if ($filterMinPrice !== '' && is_numeric($filterMinPrice)) {
    $conds[]  = 'e.property_price >= ?';
    $params[] = (float)$filterMinPrice;
}
if ($filterMaxPrice !== '' && is_numeric($filterMaxPrice)) {
    $conds[]  = 'e.property_price <= ?';
    $params[] = (float)$filterMaxPrice;
}
if (($filterMinDays !== '' && ctype_digit($filterMinDays)) || ($filterMaxDays !== '' && ctype_digit($filterMaxDays))) {
    $ageFilter = match ((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
        'mysql' => [
            'expression' => '(TIMESTAMPDIFF(SECOND, e.created_at, CURRENT_TIMESTAMP) / 86400.0)',
            'threshold' => 'CAST(? AS DECIMAL(10,2))',
        ],
        'sqlite' => [
            'expression' => "(julianday('now') - julianday(e.created_at))",
            'threshold' => 'CAST(? AS REAL)',
        ],
        default => throw new RuntimeException('El filtro de antigüedad no admite este motor de base de datos.'),
    };
}
if ($filterMinDays !== '' && ctype_digit($filterMinDays)) {
    $conds[]  = $ageFilter['expression'] . ' >= ' . $ageFilter['threshold'];
    $params[] = (int)$filterMinDays;
}
if ($filterMaxDays !== '' && ctype_digit($filterMaxDays)) {
    $conds[]  = $ageFilter['expression'] . ' <= ' . $ageFilter['threshold'];
    $params[] = (int)$filterMaxDays;
}
$hasActiveFilters = $filterSearch !== '' || $filterTipo !== '' || $filterEstado !== ''
    || $filterMinPrice !== '' || $filterMaxPrice !== '' || $filterMinDays !== '' || $filterMaxDays !== '';

$sql = "SELECT e.*, c.name AS client_name,
               (SELECT COUNT(*) FROM mod_docuinmo_expediente_items i WHERE i.expediente_id = e.id AND i.phase = e.current_phase) AS items_phase,
               (SELECT COUNT(*) FROM mod_docuinmo_expediente_items i WHERE i.expediente_id = e.id AND i.phase = e.current_phase AND i.estado_item = 'validado') AS items_done
        FROM mod_docuinmo_expedientes e
        INNER JOIN clients c ON c.id = e.client_id
        WHERE " . implode(' AND ', $conds) . "
        ORDER BY e.updated_at DESC, e.id DESC";
$st = $pdo->prepare($sql);
$st->execute($params);
$expedientes = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Actividad (timeline)
$actividad = $pdo->query("
    SELECT h.*, e.code AS exp_code, e.titulo AS exp_titulo, c.name AS client_name, u.name AS user_name
    FROM mod_docuinmo_phase_history h
    INNER JOIN mod_docuinmo_expedientes e ON e.id = h.expediente_id
    INNER JOIN clients c ON c.id = e.client_id
    LEFT JOIN users u ON u.id = h.changed_by_user_id
    ORDER BY h.created_at DESC
    LIMIT 60
")->fetchAll(PDO::FETCH_ASSOC) ?: [];

// KPIs
$kpiTotal     = count($expedientes);
$kpiActivos   = count(array_filter($expedientes, fn($r) => ($r['estado'] ?? '') === 'ACTIVO'));
$kpiBloq      = count(array_filter($expedientes, fn($r) => ($r['estado'] ?? '') === 'BLOQUEADO'));
$kpiCerrados  = count(array_filter($expedientes, fn($r) => in_array(($r['current_phase'] ?? ''), ['CERRADO','POSVENTA'], true)));
$kpiVolumen   = array_sum(array_map(fn($r) => (float)($r['property_price'] ?? 0), $expedientes));

// Indexar por fase para el kanban. Los expedientes cuya fase no coincide con
// ninguna columna (p.ej. fase específica de su flujo mientras el kanban muestra
// columnas genéricas) van a una columna capturadora «Otras fases»: sin ella
// esas cards desaparecerían de la vista.
$byPhase = [];
$othersBucket = [];
foreach ($phases as $p) { $byPhase[(string)$p['slug']] = []; }
foreach ($expedientes as $row) {
    $ph = (string)($row['current_phase'] ?? 'CAPTACION');
    if (isset($byPhase[$ph])) {
        $byPhase[$ph][] = $row;
    } else {
        $othersBucket[] = $row;
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'DocInmo · Expedientes';
    $moduleHeroDescription = 'Gestión operativa de DocInmo · Expedientes.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="docuinmo" class="space-y-4">

  <?php if ($flash && !empty($flash['ok'])): ?>
    <div data-motion-reveal="1" data-ds-accent="success" data-ds-accent-role="text" role="status" aria-live="polite" class="rounded-lg px-4 py-2 flex items-center gap-2 bg-success/10 border border-success/30">
      <i data-lucide="check-circle-2" data-ds-accent="success" data-ds-accent-role="icon" class="w-4 h-4"></i>
      <p class="text-[12px]"><?= s((string)($flash['message'] ?? 'Operación correcta.')) ?></p>
    </div>
  <?php elseif ($flash && !empty($flash['error'])): ?>
    <div data-motion-reveal="1" data-ds-accent="danger" data-ds-accent-role="text" role="alert" aria-live="assertive" class="rounded-lg px-4 py-2 flex items-center gap-2 bg-danger/10 border border-danger/30">
      <i data-lucide="alert-triangle" data-ds-accent="danger" data-ds-accent-role="icon" class="w-4 h-4"></i>
      <p class="text-[12px]"><?= s((string)$flash['error']) ?></p>
    </div>
  <?php endif; ?>

  <!-- Header -->
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div class="flex items-center gap-2">
      <?php if ($canOpenSettings): ?>
        <a href="router.php?view=docuinmo_ajustes" hx-get="router.php?view=docuinmo_ajustes" hx-target="#main-content" hx-push-url="true"
           class="<?= s(ui_button_classes('secondary', 'sm')) ?> cursor-pointer">
          <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i> Ajustes
        </a>
      <?php endif; ?>
      <?php if ($canCreateExpediente): ?>
        <a href="router.php?view=docuinmo_nuevo" data-motion-pop="1"
           hx-get="router.php?view=docuinmo_nuevo" hx-target="#main-content" hx-push-url="true"
           class="<?= s(ui_button_classes('primary', 'sm')) ?> shadow-xs">
          <i data-lucide="plus" class="w-4 h-4"></i> Nuevo expediente
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Tabs principales -->
  <nav aria-label="Secciones de DocuInmo" class="border-b border-secondary/10">
    <div class="ui-selectable-track flex gap-1">
      <?php
      $panelTabsLabels = [
          'expedientes' => 'Expedientes',
          'busqueda'    => 'Búsqueda Avanzada',
          'actividad'   => 'Actividad',
      ];
      foreach ($panelTabsLabels as $key => $label):
          if (!in_array($key, $visiblePanelTabs, true)) continue;
          $isActive = $activeTab === $key;
      ?>
        <a href="router.php?view=docuinmo_panel&tab_panel=<?= s($key) ?>"
           hx-get="router.php?view=docuinmo_panel&tab_panel=<?= s($key) ?>" hx-target="#main-content" hx-push-url="true"
           <?= ui_selected_attribute($isActive, 'current') ?>
           class="<?= s(ui_selectable_classes('tab')) ?> inline-flex items-center px-3 py-2.5 -mb-px text-[13px] font-semibold border-b-2">
          <?= s($label) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </nav>

  <?php if ($activeTab === 'expedientes'): ?>

    <!-- Toolbar -->
    <form hx-get="router.php?view=docuinmo_panel" hx-target="#main-content" hx-push-url="true"
          hx-trigger="change delay:120ms from:select, keyup changed delay:350ms from:input[type=search]"
          class="flex flex-wrap items-center gap-2 bg-surface border border-secondary/10 rounded-xl p-2">
      <input type="hidden" name="tab_panel" value="expedientes">
      <input type="hidden" name="modo" value="<?= s($mode) ?>">
      <div class="flex-1 min-w-[260px] relative">
        <i data-lucide="search" class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-secondary"></i>
        <input id="di-panel-filter-search" type="search" name="q" value="<?= s($filterSearch) ?>" aria-label="Buscar expedientes"
               placeholder="Buscar expediente, cliente, dirección…"
               class="<?= s(ui_field_classes('text', 'sm')) ?> pl-8 pr-3" />
      </div>
      <select id="di-panel-filter-operation" name="operacion_tipo" aria-label="Filtrar por tipo de operación" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
        <option value="">Todos los tipos</option>
        <?php foreach (di_all_operation_types($pdo, true) as $val => $label): ?>
          <option value="<?= s($val) ?>" <?= $filterTipo === $val ? 'selected' : '' ?>><?= s($label) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="di-panel-filter-status" name="estado" aria-label="Filtrar por estado" data-core-select data-core-select-engine="native" class="<?= s(ui_field_classes('select', 'sm', 'auto')) ?>">
        <option value="">Todos los estados</option>
        <option value="ACTIVO"     <?= $filterEstado === 'ACTIVO' ? 'selected' : '' ?>>Activos</option>
        <option value="PAUSADO"    <?= $filterEstado === 'PAUSADO' ? 'selected' : '' ?>>Pausados</option>
        <option value="BLOQUEADO"  <?= $filterEstado === 'BLOQUEADO' ? 'selected' : '' ?>>Bloqueados</option>
        <option value="COMPLETADO" <?= $filterEstado === 'COMPLETADO' ? 'selected' : '' ?>>Completados</option>
      </select>

      <div class="ui-selectable-track ml-auto flex items-center gap-1 rounded-md border border-secondary/20 bg-neutral p-0.5" role="group" aria-label="Modo de visualización">
        <a href="router.php?view=docuinmo_panel&tab_panel=expedientes&modo=kanban&q=<?= urlencode($filterSearch) ?>&operacion_tipo=<?= urlencode($filterTipo) ?>&estado=<?= urlencode($filterEstado) ?>"
                hx-get="router.php?view=docuinmo_panel&tab_panel=expedientes&modo=kanban&q=<?= urlencode($filterSearch) ?>&operacion_tipo=<?= urlencode($filterTipo) ?>&estado=<?= urlencode($filterEstado) ?>"
                hx-target="#main-content" hx-push-url="true" <?= ui_selected_attribute($mode === 'kanban', 'current') ?>
                class="<?= s(ui_selectable_classes('segment')) ?> inline-flex items-center gap-1 px-2.5 py-1 text-[12px] font-semibold">
          <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i> Kanban
        </a>
        <a href="router.php?view=docuinmo_panel&tab_panel=expedientes&modo=lista&q=<?= urlencode($filterSearch) ?>&operacion_tipo=<?= urlencode($filterTipo) ?>&estado=<?= urlencode($filterEstado) ?>"
                hx-get="router.php?view=docuinmo_panel&tab_panel=expedientes&modo=lista&q=<?= urlencode($filterSearch) ?>&operacion_tipo=<?= urlencode($filterTipo) ?>&estado=<?= urlencode($filterEstado) ?>"
                hx-target="#main-content" hx-push-url="true" <?= ui_selected_attribute($mode === 'lista', 'current') ?>
                class="<?= s(ui_selectable_classes('segment')) ?> inline-flex items-center gap-1 px-2.5 py-1 text-[12px] font-semibold">
          <i data-lucide="list" class="w-3.5 h-3.5"></i> Lista
        </a>
      </div>
    </form>

    <!-- KPIs -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
      <div class="bg-surface rounded-xl border border-secondary/10 p-3">
        <p class="text-[10px] label-mono text-secondary uppercase">Total</p>
        <p class="text-xl font-bold text-primary mt-1"><?= (int)$kpiTotal ?></p>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-3">
        <p class="text-[10px] label-mono text-secondary uppercase">Activos</p>
        <p data-ds-accent="success" data-ds-accent-role="value" class="text-xl font-bold mt-1"><?= (int)$kpiActivos ?></p>
        <p class="text-[10px] text-secondary"><?= (int)$kpiBloq ?> bloqueados · <?= (int)$kpiCerrados ?> cerrados</p>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-3">
        <p class="text-[10px] label-mono text-secondary uppercase">Volumen total</p>
        <p class="text-xl font-bold text-primary mt-1"><?= number_format($kpiVolumen, 0, ',', '.') ?> €</p>
      </div>
      <div class="bg-surface rounded-xl border border-secondary/10 p-3">
        <p class="text-[10px] label-mono text-secondary uppercase">Fases del Kanban</p>
        <p class="text-sm font-semibold text-primary mt-1 flex items-center gap-1.5">
          <?php if ($kanbanScope === 'generic'): ?>
            <i data-lucide="kanban" class="w-3.5 h-3.5 text-tertiary"></i>
            <?= s($kanbanLabel) ?>
          <?php else: ?>
            <i data-lucide="briefcase" class="w-3.5 h-3.5 text-tertiary"></i>
            <?= s($kanbanLabel) ?>
          <?php endif; ?>
        </p>
        <p class="text-[10px] text-secondary">
          <?= count($phases) ?> fases ·
          <?php if ($kanbanScope === 'generic'): ?>
            <?php if ($canOpenSettings): ?><a href="router.php?view=docuinmo_ajustes" hx-get="router.php?view=docuinmo_ajustes" hx-target="#main-content" hx-push-url="true" data-ds-accent="primary" data-ds-accent-role="link" class="cursor-pointer hover:underline">configurar en Ajustes</a><?php else: ?>configuradas en Ajustes<?php endif; ?>
          <?php elseif ($kanbanScope === 'op_fallback'): ?>
            <?php if ($canOpenSettings): ?><a href="router.php?view=docuinmo_ajustes" hx-get="router.php?view=docuinmo_ajustes" hx-target="#main-content" hx-push-url="true" data-ds-accent="warning" data-ds-accent-role="link" class="cursor-pointer hover:underline">crear fases genéricas</a><?php else: ?>fases de Compra<?php endif; ?>
          <?php else: ?>
            según tipo de operación
          <?php endif; ?>
        </p>
      </div>
    </div>

    <?php if ($mode === 'kanban'): ?>
      <!-- ── Kanban ─────────────────────────────────────────────── -->
      <div id="docuinmo-kanban" data-auto-animate="1" class="flex gap-3 overflow-x-auto pb-3 min-h-[460px]">
        <?php foreach ($phases as $p):
              $palette = di_phase_color_palette((string)$p['color']);
              $cards   = $byPhase[(string)$p['slug']] ?? [];
        ?>
          <section data-docuinmo-col="1" data-status="<?= s((string)$p['slug']) ?>"
                   class="w-[280px] shrink-0 bg-surface rounded-xl border border-secondary/10 flex flex-col">
            <header class="px-3 py-2.5 border-b <?= $palette['border'] ?> border-t-[3px] rounded-t-xl">
              <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wide text-primary"><?= s((string)$p['label']) ?></p>
                <span class="inline-flex items-center justify-center min-w-[20px] h-[20px] px-1.5 rounded-full text-[10px] font-bold <?= $palette['chip'] ?>" data-col-count="1"><?= count($cards) ?></span>
              </div>
            </header>
            <div class="flex-1 p-2 space-y-2 min-h-[140px]" data-auto-animate="1" data-docuinmo-col-body="1">
              <?php if (!$cards): ?>
                <p class="text-center text-[11px] text-secondary py-6">Sin expedientes</p>
              <?php endif; ?>
              <?php foreach ($cards as $card):
                  $code = di_expediente_code($card);
                  $itemsTotal = (int)($card['items_phase'] ?? 0);
                  $itemsDone  = (int)($card['items_done'] ?? 0);
                  $pct = $itemsTotal > 0 ? (int)round(($itemsDone / $itemsTotal) * 100) : 0;
              ?>
                <article <?= $canMoveExpedientes ? 'draggable="true"' : '' ?> data-docuinmo-card="1" data-id="<?= (int)$card['id'] ?>" data-status="<?= s((string)$card['current_phase']) ?>"
                         class="bg-neutral/40 rounded-lg border border-secondary/10 p-2.5 <?= $canMoveExpedientes ? 'cursor-grab active:cursor-grabbing ' : '' ?>hover:border-tertiary/30 transition-colors"
                         hx-get="router.php?view=docuinmo_expediente&id=<?= (int)$card['id'] ?>" hx-target="#main-content" hx-push-url="true">
                  <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="font-mono text-[10px] font-bold text-tertiary"><?= s($code) ?></span>
            <span data-ds-component="badge" data-ds-accent="<?= s($statusTone((string)$card['estado'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($statusTone((string)$card['estado']), 'soft', 'xs', true)) ?>"><?= s((string)$card['estado']) ?></span>
                  </div>
                  <p class="text-[13px] font-semibold text-primary truncate"><?= s((string)$card['client_name']) ?></p>
                  <p class="text-[11px] text-secondary truncate"><?= s((string)($card['property_address'] ?: 'Sin dirección')) ?></p>
                  <div class="mt-2 flex items-center gap-2">
                    <div class="flex-1 h-1.5 rounded bg-secondary/10 overflow-hidden">
                      <div class="h-full <?= $palette['bar'] ?>" style="width:<?= $pct ?>%"></div>
                    </div>
                    <span class="text-[10px] text-secondary"><?= $itemsDone ?>/<?= $itemsTotal ?></span>
                  </div>
                  <?php if (!empty($card['property_price'])): ?>
                    <p class="text-[11px] font-semibold text-primary mt-1.5"><?= number_format((float)$card['property_price'], 0, ',', '.') ?> €</p>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>

        <?php if ($othersBucket): ?>
          <!-- Columna capturadora: expedientes cuya fase no coincide con las columnas mostradas -->
          <section data-ds-accent="warning" class="w-[280px] shrink-0 bg-surface rounded-xl border border-dashed border-warning/40 flex flex-col">
            <header class="px-3 py-2.5 border-b border-warning/30 border-t-[3px] rounded-t-xl">
              <div class="flex items-center justify-between">
                <p data-ds-accent="warning" data-ds-accent-role="text" class="text-[11px] font-bold uppercase tracking-wide" title="Expedientes en fases de su propio flujo que no son columnas de este kanban. Arrastra a una columna o filtra por su tipo de operación para verlos en su flujo.">Otras fases</p>
                <span data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('warning', 'soft', 'xs', true)) ?>"><?= count($othersBucket) ?></span>
              </div>
            </header>
            <div class="flex-1 p-2 space-y-2 min-h-[140px]" data-auto-animate="1">
              <?php foreach ($othersBucket as $card):
                  $code = di_expediente_code($card);
                  $cardPhaseLbl = di_phase_label($pdo, (string)$card['operacion_tipo'], (string)$card['current_phase']);
                  $itemsTotal = (int)($card['items_phase'] ?? 0);
                  $itemsDone  = (int)($card['items_done'] ?? 0);
              ?>
                <article <?= $canMoveExpedientes ? 'draggable="true"' : '' ?> data-docuinmo-card="1" data-id="<?= (int)$card['id'] ?>" data-status="<?= s((string)$card['current_phase']) ?>"
                         class="bg-neutral/40 rounded-lg border border-secondary/10 p-2.5 <?= $canMoveExpedientes ? 'cursor-grab active:cursor-grabbing ' : '' ?>hover:border-tertiary/30 transition-colors"
                         hx-get="router.php?view=docuinmo_expediente&id=<?= (int)$card['id'] ?>" hx-target="#main-content" hx-push-url="true">
                  <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="font-mono text-[10px] font-bold text-tertiary"><?= s($code) ?></span>
                  <span data-ds-component="badge" data-ds-accent="<?= s($statusTone((string)$card['estado'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($statusTone((string)$card['estado']), 'soft', 'xs', true)) ?>"><?= s((string)$card['estado']) ?></span>
                  </div>
                  <p class="text-[13px] font-semibold text-primary truncate"><?= s((string)$card['client_name']) ?></p>
                  <p class="text-[11px] text-secondary truncate"><?= s((string)($card['property_address'] ?: 'Sin dirección')) ?></p>
                  <p data-ds-component="badge" data-ds-accent="warning" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('warning', 'soft', 'xs', true)) ?> mt-1.5">
                    <i data-lucide="milestone" class="w-2.5 h-2.5"></i>
                    <?= s($cardPhaseLbl) ?> · <?= $itemsDone ?>/<?= $itemsTotal ?>
                  </p>
                </article>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endif; ?>
      </div>

    <?php else: ?>
      <!-- ── Lista ──────────────────────────────────────────────── -->
      <section class="bg-surface rounded-xl border border-secondary/10 overflow-hidden">
        <table class="w-full text-[13px]">
          <thead>
            <tr class="bg-neutral/40 border-b border-secondary/10 text-[10px] label-mono text-secondary uppercase">
              <th class="text-left px-4 py-3">Referencia</th>
              <th class="text-left px-4 py-3">Cliente</th>
              <th class="text-left px-4 py-3">Operación</th>
              <th class="text-left px-4 py-3">Inmueble</th>
              <th class="text-left px-4 py-3">Fase</th>
              <th class="text-left px-4 py-3">Estado</th>
              <th class="text-right px-4 py-3">Precio</th>
              <th class="text-left px-4 py-3">Apertura</th>
              <th></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-secondary/10" data-auto-animate="1">
            <?php foreach ($expedientes as $row):
                $code  = di_expediente_code($row);
                $phaseLabel = di_phase_label($pdo, (string)$row['operacion_tipo'], (string)$row['current_phase']);
            ?>
              <tr class="hover:bg-neutral/30 cursor-pointer"
                  hx-get="router.php?view=docuinmo_expediente&id=<?= (int)$row['id'] ?>"
                  hx-target="#main-content" hx-push-url="true">
                <td class="px-4 py-3 font-mono font-bold text-tertiary"><?= s($code) ?></td>
                <td class="px-4 py-3 font-semibold text-primary"><?= s((string)$row['client_name']) ?></td>
                <td class="px-4 py-3"><span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs', true)) ?>"><?= s($allOpLabels[$row['operacion_tipo']] ?? (string)$row['operacion_tipo']) ?></span></td>
                <td class="px-4 py-3 text-secondary truncate max-w-[260px]"><?= s((string)($row['property_address'] ?: '—')) ?></td>
                <td class="px-4 py-3 text-primary"><?= s($phaseLabel) ?></td>
                <td class="px-4 py-3"><span data-ds-component="badge" data-ds-accent="<?= s($statusTone((string)$row['estado'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($statusTone((string)$row['estado']), 'soft', 'xs', true)) ?>"><?= s((string)$row['estado']) ?></span></td>
                <td class="px-4 py-3 text-right font-semibold text-primary"><?= !empty($row['property_price']) ? number_format((float)$row['property_price'], 0, ',', '.') . ' €' : '—' ?></td>
                <td class="px-4 py-3 text-[11px] text-secondary"><?= s(date('d M Y', strtotime((string)($row['created_at'] ?? 'now')))) ?></td>
                <td class="px-4 py-3 text-right"><i data-lucide="chevron-right" class="w-4 h-4 text-secondary"></i></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$expedientes):
                $tableEmptyColspan = 9;
                $tableEmptyMessage = $hasActiveFilters ? 'No hay expedientes que coincidan con estos filtros.' : 'Aún no hay expedientes.';
                include __DIR__ . '/../../../views/partials/core_table_empty_state.php';
            endif; ?>
          </tbody>
        </table>
      </section>
      <?php if (!$expedientes && !$hasActiveFilters && $canCreateExpediente): ?>
        <div class="flex justify-center">
          <a href="router.php?view=docuinmo_nuevo" hx-get="router.php?view=docuinmo_nuevo" hx-target="#main-content" hx-push-url="true"
             class="<?= s(ui_button_classes('primary', 'sm')) ?>">Crear el primer expediente</a>
        </div>
      <?php endif; ?>
    <?php endif; ?>

  <?php elseif ($activeTab === 'busqueda'): ?>
    <!-- ── Búsqueda avanzada ──────────────────────────────────── -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <section class="lg:col-span-1 bg-surface rounded-xl border border-secondary/10 p-5 space-y-4">
        <h3 class="font-bold text-primary">Filtros de búsqueda</h3>
        <form hx-get="router.php?view=docuinmo_panel" hx-target="#main-content" hx-push-url="true" class="space-y-3">
          <input type="hidden" name="tab_panel" value="busqueda">
          <div>
            <label for="di-search-query" class="<?= s(ui_field_label_classes('sm')) ?>">Buscar</label>
            <input id="di-search-query" type="search" name="q" value="<?= s($filterSearch) ?>" placeholder="Código, cliente, dirección…"
                   class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>">
          </div>
          <div>
            <label for="di-search-operation" class="<?= s(ui_field_label_classes('sm')) ?>">Tipo de operación</label>
            <select id="di-search-operation" name="operacion_tipo" data-core-select data-core-select-engine="native" class="mt-1 <?= s(ui_field_classes('select', 'md')) ?>">
              <option value="">Todos</option>
              <?php foreach (di_all_operation_types($pdo, true) as $val => $label): ?>
                <option value="<?= s($val) ?>" <?= $filterTipo === $val ? 'selected' : '' ?>><?= s($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label for="di-search-min-price" class="<?= s(ui_field_label_classes('sm')) ?>">Precio mín. (€)</label>
              <input id="di-search-min-price" type="number" name="min_price" value="<?= s($filterMinPrice) ?>" placeholder="0"
                     class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>">
            </div>
            <div>
              <label for="di-search-max-price" class="<?= s(ui_field_label_classes('sm')) ?>">Precio máx. (€)</label>
              <input id="di-search-max-price" type="number" name="max_price" value="<?= s($filterMaxPrice) ?>" placeholder="1000000"
                     class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>">
            </div>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label for="di-search-min-days" class="<?= s(ui_field_label_classes('sm')) ?>">Días en sistema (mín.)</label>
              <input id="di-search-min-days" type="number" name="min_days" value="<?= s($filterMinDays) ?>" placeholder="0"
                     class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>">
            </div>
            <div>
              <label for="di-search-max-days" class="<?= s(ui_field_label_classes('sm')) ?>">Días en sistema (máx.)</label>
              <input id="di-search-max-days" type="number" name="max_days" value="<?= s($filterMaxDays) ?>" placeholder="365"
                     class="mt-1 <?= s(ui_field_classes('text', 'md')) ?>">
            </div>
          </div>
          <button type="submit" class="<?= s(ui_button_classes('primary', 'sm')) ?> w-full">Aplicar filtros</button>
        </form>
      </section>

      <section class="lg:col-span-2 space-y-2" data-auto-animate="1">
        <p class="text-[11px] label-mono text-secondary uppercase"><?= count($expedientes) ?> resultados</p>
        <?php foreach ($expedientes as $row):
            $code = di_expediente_code($row);
            $phaseLabel = di_phase_label($pdo, (string)$row['operacion_tipo'], (string)$row['current_phase']);
        ?>
          <article class="bg-surface rounded-xl border border-secondary/10 p-4 hover:border-tertiary/30 transition-colors cursor-pointer"
                   hx-get="router.php?view=docuinmo_expediente&id=<?= (int)$row['id'] ?>" hx-target="#main-content" hx-push-url="true">
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <div class="flex items-center gap-2 mb-1 flex-wrap">
                  <span class="font-mono text-[12px] font-bold text-tertiary"><?= s($code) ?></span>
                  <span data-ds-component="badge" data-ds-accent="neutral" data-ds-accent-role="badge" class="<?= s(ui_badge_classes('neutral', 'soft', 'xs', true)) ?>"><?= s($allOpLabels[$row['operacion_tipo']] ?? (string)$row['operacion_tipo']) ?></span>
                  <span data-ds-component="badge" data-ds-accent="<?= s($statusTone((string)$row['estado'])) ?>" data-ds-accent-role="badge" class="<?= s(ui_badge_classes($statusTone((string)$row['estado']), 'soft', 'xs', true)) ?>"><?= s((string)$row['estado']) ?></span>
                </div>
                <p class="font-semibold text-primary truncate"><?= s((string)$row['client_name']) ?></p>
                <p class="text-[11px] text-secondary truncate">
                  <i data-lucide="map-pin" class="w-3 h-3 inline -mt-0.5"></i> <?= s((string)($row['property_address'] ?: 'Sin dirección')) ?>
                  <?php if (!empty($row['property_price'])): ?>
                    · <strong data-ds-accent="success" data-ds-accent-role="value"><?= number_format((float)$row['property_price'], 0, ',', '.') ?> €</strong>
                  <?php endif; ?>
                  · <?= s($phaseLabel) ?>
                </p>
              </div>
              <span class="text-[10px] text-secondary shrink-0"><?= s(date('d M Y', strtotime((string)($row['created_at'] ?? 'now')))) ?></span>
            </div>
          </article>
        <?php endforeach; ?>
        <?php if (!$expedientes): ?>
          <?php
          $coreState = [
              'kind' => $hasActiveFilters ? 'no_results' : 'empty',
              'tone' => 'neutral',
              'message' => $hasActiveFilters ? 'No hay expedientes que coincidan con estos filtros.' : 'Aún no hay expedientes.',
              'region' => 'panel',
          ];
          include __DIR__ . '/../../../views/partials/core_state.php';
          ?>
        <?php endif; ?>
      </section>
    </div>

  <?php else: /* actividad */ ?>
    <!-- ── Actividad ──────────────────────────────────────────── -->
    <div class="space-y-2" data-auto-animate="1">
      <?php foreach ($actividad as $a): ?>
        <article class="bg-surface rounded-xl border border-secondary/10 p-4 flex items-start gap-3">
          <div class="w-8 h-8 rounded-full bg-tertiary/10 text-tertiary grid place-items-center shrink-0">
            <?php if (!empty($a['from_phase'])): ?>
              <i data-lucide="arrow-right" class="w-4 h-4"></i>
            <?php else: ?>
              <i data-lucide="folder-plus" class="w-4 h-4"></i>
            <?php endif; ?>
          </div>
          <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2 mb-1 flex-wrap">
              <span class="font-mono text-[11px] font-bold text-tertiary"><?= s((string)$a['exp_code']) ?></span>
              <span class="text-[12px] text-primary"><?= s((string)$a['client_name']) ?></span>
            </div>
            <p class="text-[13px] text-primary">
              <?php if (!empty($a['from_phase'])): ?>
                Cambió de fase <span class="text-secondary"><?= s((string)$a['from_phase']) ?></span> <span class="opacity-40">→</span> <strong class="text-tertiary"><?= s((string)$a['to_phase']) ?></strong>
              <?php else: ?>
                <strong>Apertura</strong> en fase <strong class="text-tertiary"><?= s((string)$a['to_phase']) ?></strong>
              <?php endif; ?>
            </p>
            <?php if (!empty($a['notas'])): ?>
              <p class="text-[12px] text-secondary mt-1 italic">"<?= s((string)$a['notas']) ?>"</p>
            <?php endif; ?>
            <div class="flex items-center gap-3 mt-2 text-[10px] text-secondary">
              <span><?= s((string)($a['user_name'] ?? 'Sistema')) ?></span>
              <span><?= s(date('d M Y H:i', strtotime((string)$a['created_at']))) ?></span>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
      <?php if (!$actividad): ?>
        <?php
        $coreState = ['kind' => 'empty', 'tone' => 'neutral', 'message' => 'Sin actividad reciente.', 'region' => 'panel'];
        include __DIR__ . '/../../../views/partials/core_state.php';
        ?>
      <?php endif; ?>
    </div>

  <?php endif; ?>

</div>

<script data-fragment-script="docuinmo-panel-selects">
(() => {
  const moduleRoot = document.querySelector('[data-module-root="docuinmo"]');
  if (moduleRoot && window.CoreSelect?.mount) window.CoreSelect.mount(moduleRoot);
})();
</script>

<?php if ($activeTab === 'expedientes' && $mode === 'kanban' && $canMoveExpedientes): ?>
<script data-fragment-script="docuinmo-panel-kanban">
(() => {
  const wrap = document.getElementById('docuinmo-kanban');
  if (!wrap || wrap.dataset.diInit === '1') return;
  wrap.dataset.diInit = '1';

  const cards = wrap.querySelectorAll('[data-docuinmo-card="1"]');
  const cols  = wrap.querySelectorAll('[data-docuinmo-col="1"]');
  let dragging = null;
  const ph = document.createElement('div');
  ph.className = 'h-16 rounded-md border-2 border-dashed border-tertiary/40 bg-tertiary/5';

  cards.forEach((c) => {
    c.addEventListener('dragstart', (e) => {
      dragging = c;
      c.classList.add('opacity-60');
      // prevent the htmx click from also firing on drop
      e.dataTransfer.effectAllowed = 'move';
    });
    c.addEventListener('dragend', () => {
      if (dragging) dragging.classList.remove('opacity-60');
      dragging = null;
      if (ph.parentNode) ph.parentNode.removeChild(ph);
    });
  });

  cols.forEach((col) => {
    const body = col.querySelector('[data-docuinmo-col-body="1"]');
    if (!body) return;
    col.addEventListener('dragover', (e) => {
      e.preventDefault();
      if (!dragging) return;
      const after = Array.from(body.querySelectorAll('[data-docuinmo-card="1"]')).find((el) => {
        const r = el.getBoundingClientRect();
        return e.clientY < r.top + r.height / 2;
      });
      if (after) body.insertBefore(ph, after); else body.appendChild(ph);
    });
    col.addEventListener('drop', async (e) => {
      e.preventDefault();
      if (!dragging) return;
      const card     = dragging;
      const newPhase = col.dataset.status || '';
      const oldPhase = card.dataset.status || '';
      const origParent = card.parentNode;
      const origNext   = card.nextSibling;
      if (ph.parentNode === body) body.insertBefore(card, ph); else body.appendChild(card);
      if (ph.parentNode) ph.parentNode.removeChild(ph);
      if (!newPhase || newPhase === oldPhase) return;

      const revert = () => {
        // Devuelve la card a su columna original si el servidor rechaza el cambio.
        if (origParent) origParent.insertBefore(card, origNext);
      };
      const fd = new FormData();
      fd.append('id', card.dataset.id);
      fd.append('current_phase', newPhase);
      try {
        // Sin cabecera HX-Request: el router responde JSON {ok, message|error}
        // y podemos saber si el bloqueo del checklist rechazó el movimiento.
        const res  = await fetch('router.php?view=docuinmo_expediente&action=advance_phase', {
          method: 'POST', body: fd, credentials: 'same-origin',
          headers: { 'Accept': 'application/json' }
        });
        const data = await res.json();
        if (!data || !data.ok) {
          revert();
          window.alert(data && data.error ? data.error : 'No se pudo guardar el cambio de fase.');
          return;
        }
        card.dataset.status = newPhase;
        // Actualiza los contadores de columna sin recargar
        wrap.querySelectorAll('[data-docuinmo-col="1"]').forEach((c) => {
          const badge = c.querySelector('[data-col-count="1"]');
          if (badge) badge.textContent = c.querySelectorAll('[data-docuinmo-card="1"]').length;
        });
        document.dispatchEvent(new CustomEvent('crm:celebrate'));
      } catch (err) {
        revert();
        window.alert('No se pudo guardar el cambio de fase.');
      }
    });
  });
})();
</script>
<?php endif; ?>
<?php
} catch (Throwable $e) {
    restore_error_handler();
    error_log(sprintf('[DocuInmo panel] %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
    http_response_code(200); // 200 para que HTMX inserte el fragmento
    ?>
    <?php
    $coreState = [
        'kind' => 'error',
        'tone' => 'danger',
        'title' => 'No se ha podido cargar DocuInmo.',
        'message' => 'Inténtalo de nuevo. Si el problema continúa, contacta con soporte.',
        'region' => 'panel',
    ];
    include __DIR__ . '/../../../views/partials/core_state.php';
    ?>
    <?php
}
restore_error_handler();
?>
