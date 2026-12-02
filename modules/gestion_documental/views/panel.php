<?php
/**
 * Gestión Documental · Panel principal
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

$defaultView = gd_get_default_view($pdo);
$mode        = trim((string)($_GET['modo'] ?? $defaultView));
if (!in_array($mode, ['kanban', 'lista'], true)) {
    $mode = $defaultView;
}

$visiblePanelTabs = gd_get_panel_tabs_visible($pdo);

// Clientes para el modal "Nuevo"
$clients = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC) ?: [];
$users   = $pdo->query('SELECT id, name FROM users ORDER BY name ASC LIMIT 200')->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Fases para mostrar columnas Kanban
//   - Si el usuario eligió un tipo de operación concreto en el filtro → fases de ese tipo
//   - Si no eligió ninguno ("Todos los tipos") → fases genéricas configuradas en Ajustes
//   - Si no hay fases genéricas, fallback a las de GENERAL para no dejar el kanban vacío
$allOpLabels = gd_all_operation_types($pdo);
if ($filterTipo !== '') {
    $phases       = gd_phases_for($pdo, $filterTipo);
    $kanbanLabel  = $allOpLabels[$filterTipo] ?? $filterTipo;
    $kanbanScope  = 'op';
} else {
    $phases = gd_generic_phases($pdo, true);
    if ($phases) {
        $kanbanLabel = 'Genéricas';
        $kanbanScope = 'generic';
    } else {
        $phases       = gd_phases_for($pdo, 'GENERAL');
        $kanbanLabel  = 'General';
        $kanbanScope  = 'op_fallback';
    }
}

// Query base
$conds  = ['1 = 1'];
$params = [];
if ($filterSearch !== '') {
    $conds[] = '(e.titulo LIKE ? OR e.code LIKE ? OR e.asunto_ubicacion LIKE ? OR c.name LIKE ?)';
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
    $conds[]  = 'e.asunto_valor >= ?';
    $params[] = (float)$filterMinPrice;
}
if ($filterMaxPrice !== '' && is_numeric($filterMaxPrice)) {
    $conds[]  = 'e.asunto_valor <= ?';
    $params[] = (float)$filterMaxPrice;
}
if ($filterMinDays !== '' && ctype_digit($filterMinDays)) {
    $conds[]  = "(julianday('now') - julianday(e.created_at)) >= ?";
    $params[] = (int)$filterMinDays;
}
if ($filterMaxDays !== '' && ctype_digit($filterMaxDays)) {
    $conds[]  = "(julianday('now') - julianday(e.created_at)) <= ?";
    $params[] = (int)$filterMaxDays;
}

$sql = "SELECT e.*, c.name AS client_name,
               (SELECT COUNT(*) FROM mod_gestdoc_expediente_items i WHERE i.expediente_id = e.id AND i.phase = e.current_phase) AS items_phase,
               (SELECT COUNT(*) FROM mod_gestdoc_expediente_items i WHERE i.expediente_id = e.id AND i.phase = e.current_phase AND i.estado_item = 'validado') AS items_done
        FROM mod_gestdoc_expedientes e
        INNER JOIN clients c ON c.id = e.client_id
        WHERE " . implode(' AND ', $conds) . "
        ORDER BY e.updated_at DESC, e.id DESC";
$st = $pdo->prepare($sql);
$st->execute($params);
$expedientes = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Actividad (timeline)
$actividad = $pdo->query("
    SELECT h.*, e.code AS exp_code, e.titulo AS exp_titulo, c.name AS client_name, u.name AS user_name
    FROM mod_gestdoc_phase_history h
    INNER JOIN mod_gestdoc_expedientes e ON e.id = h.expediente_id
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
$kpiVolumen   = array_sum(array_map(fn($r) => (float)($r['asunto_valor'] ?? 0), $expedientes));

// Indexar por fase para el kanban. Los expedientes cuya fase no coincide con
// ninguna columna (p.ej. fase específica de su flujo mientras el kanban muestra
// columnas genéricas) van a una columna capturadora «Otras fases»: sin ella
// esas cards desaparecerían de la vista.
$byPhase = [];
$othersBucket = [];
foreach ($phases as $p) { $byPhase[(string)$p['slug']] = []; }
foreach ($expedientes as $row) {
    $ph = (string)($row['current_phase'] ?? 'APERTURA');
    if (isset($byPhase[$ph])) {
        $byPhase[$ph][] = $row;
    } else {
        $othersBucket[] = $row;
    }
}
?>
<?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Gestión Documental · Expedientes';
    $moduleHeroDescription = 'Gestión operativa de Gestión Documental · Expedientes.';
    $moduleHeroActionsHtml = '';
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div data-module-root="gestdoc" class="space-y-4">

  <?php if ($flash && !empty($flash['ok'])): ?>
    <div data-motion-reveal="1" class="bg-emerald-500/10 border border-emerald-500/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600"></i>
      <p class="text-[12px] text-emerald-700"><?= s((string)($flash['message'] ?? 'Operación correcta.')) ?></p>
    </div>
  <?php elseif ($flash && !empty($flash['error'])): ?>
    <div data-motion-reveal="1" class="bg-red-500/10 border border-red-500/30 rounded-lg px-4 py-2 flex items-center gap-2">
      <i data-lucide="alert-triangle" class="w-4 h-4 text-red-600"></i>
      <p class="text-[12px] text-red-700"><?= s((string)$flash['error']) ?></p>
    </div>
  <?php endif; ?>

  <!-- Header -->
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div class="flex items-center gap-2">
      <a hx-get="router.php?view=gestdoc_ajustes" hx-target="#main-content" hx-push-url="true"
         class="cursor-pointer inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-secondary/20 text-secondary hover:text-primary text-[12px]">
        <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i> Ajustes
      </a>
      <button data-motion-pop="1"
              hx-get="router.php?view=gestdoc_nuevo" hx-target="#main-content" hx-push-url="true"
              class="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-tertiary text-white text-[13px] font-semibold shadow-xs hover:bg-tertiary/90">
        <i data-lucide="plus" class="w-4 h-4"></i> Nuevo expediente
      </button>
    </div>
  </div>

  <!-- Tabs principales -->
  <div class="border-b border-secondary/10">
    <div class="flex gap-6">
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
        <button type="button"
                hx-get="router.php?view=gestdoc_panel&tab_panel=<?= s($key) ?>" hx-target="#main-content" hx-push-url="true"
                class="pb-2.5 -mb-px text-[13px] font-semibold border-b-2 transition-colors <?= $isActive ? 'border-tertiary text-tertiary' : 'border-transparent text-secondary hover:text-primary' ?>">
          <?= s($label) ?>
        </button>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($activeTab === 'expedientes'): ?>

    <!-- Toolbar -->
    <form hx-get="router.php?view=gestdoc_panel" hx-target="#main-content" hx-push-url="true"
          hx-trigger="change delay:120ms from:select, keyup changed delay:350ms from:input[type=search]"
          class="flex flex-wrap items-center gap-2 bg-surface border border-secondary/10 rounded-xl p-2">
      <input type="hidden" name="tab_panel" value="expedientes">
      <input type="hidden" name="modo" value="<?= s($mode) ?>">
      <div class="flex-1 min-w-[260px] relative">
        <i data-lucide="search" class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-secondary"></i>
        <input type="search" name="q" value="<?= s($filterSearch) ?>"
               placeholder="Buscar expediente, cliente, ubicación…"
               class="<?= htmlspecialchars(ui_button_classes('secondary', 'md'), ENT_QUOTES) ?> w-full pl-8 pr-3" />
      </div>
      <select name="operacion_tipo" class="bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-[13px]">
        <option value="">Todos los tipos</option>
        <?php foreach (gd_all_operation_types($pdo, true) as $val => $label): ?>
          <option value="<?= s($val) ?>" <?= $filterTipo === $val ? 'selected' : '' ?>><?= s($label) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="estado" class="bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-[13px]">
        <option value="">Todos los estados</option>
        <option value="ACTIVO"     <?= $filterEstado === 'ACTIVO' ? 'selected' : '' ?>>Activos</option>
        <option value="PAUSADO"    <?= $filterEstado === 'PAUSADO' ? 'selected' : '' ?>>Pausados</option>
        <option value="BLOQUEADO"  <?= $filterEstado === 'BLOQUEADO' ? 'selected' : '' ?>>Bloqueados</option>
        <option value="COMPLETADO" <?= $filterEstado === 'COMPLETADO' ? 'selected' : '' ?>>Completados</option>
      </select>

      <div class="ml-auto flex items-center gap-1 bg-neutral rounded-md border border-secondary/20 p-0.5">
        <button type="button"
                hx-get="router.php?view=gestdoc_panel&tab_panel=expedientes&modo=kanban&q=<?= urlencode($filterSearch) ?>&operacion_tipo=<?= urlencode($filterTipo) ?>&estado=<?= urlencode($filterEstado) ?>"
                hx-target="#main-content" hx-push-url="true"
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded text-[12px] font-semibold <?= $mode === 'kanban' ? 'bg-tertiary text-white' : 'text-secondary hover:text-primary' ?>">
          <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i> Kanban
        </button>
        <button type="button"
                hx-get="router.php?view=gestdoc_panel&tab_panel=expedientes&modo=lista&q=<?= urlencode($filterSearch) ?>&operacion_tipo=<?= urlencode($filterTipo) ?>&estado=<?= urlencode($filterEstado) ?>"
                hx-target="#main-content" hx-push-url="true"
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded text-[12px] font-semibold <?= $mode === 'lista' ? 'bg-tertiary text-white' : 'text-secondary hover:text-primary' ?>">
          <i data-lucide="list" class="w-3.5 h-3.5"></i> Lista
        </button>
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
        <p class="text-xl font-bold text-emerald-600 mt-1"><?= (int)$kpiActivos ?></p>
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
            <a hx-get="router.php?view=gestdoc_ajustes" hx-target="#main-content" hx-push-url="true" class="cursor-pointer text-tertiary hover:underline">configurar en Ajustes</a>
          <?php elseif ($kanbanScope === 'op_fallback'): ?>
            <a hx-get="router.php?view=gestdoc_ajustes" hx-target="#main-content" hx-push-url="true" class="cursor-pointer text-amber-600 hover:underline">crear fases genéricas</a>
          <?php else: ?>
            según tipo de operación
          <?php endif; ?>
        </p>
      </div>
    </div>

    <?php if ($mode === 'kanban'): ?>
      <!-- ── Kanban ─────────────────────────────────────────────── -->
      <div id="gestdoc-kanban" data-auto-animate="1" class="flex gap-3 overflow-x-auto pb-3 min-h-[460px]">
        <?php foreach ($phases as $p):
              $palette = gd_phase_color_palette((string)$p['color']);
              $cards   = $byPhase[(string)$p['slug']] ?? [];
        ?>
          <section data-gestdoc-col="1" data-status="<?= s((string)$p['slug']) ?>"
                   class="w-[280px] shrink-0 bg-surface rounded-xl border border-secondary/10 flex flex-col">
            <header class="px-3 py-2.5 border-b <?= $palette['border'] ?> border-t-[3px] rounded-t-xl">
              <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wide text-primary"><?= s((string)$p['label']) ?></p>
                <span class="inline-flex items-center justify-center min-w-[20px] h-[20px] px-1.5 rounded-full text-[10px] font-bold <?= $palette['chip'] ?>" data-col-count="1"><?= count($cards) ?></span>
              </div>
            </header>
            <div class="flex-1 p-2 space-y-2 min-h-[140px]" data-auto-animate="1" data-gestdoc-col-body="1">
              <?php if (!$cards): ?>
                <p class="text-center text-[11px] text-secondary py-6">Sin expedientes</p>
              <?php endif; ?>
              <?php foreach ($cards as $card):
                  $code = gd_expediente_code($card);
                  $itemsTotal = (int)($card['items_phase'] ?? 0);
                  $itemsDone  = (int)($card['items_done'] ?? 0);
                  $pct = $itemsTotal > 0 ? (int)round(($itemsDone / $itemsTotal) * 100) : 0;
              ?>
                <article draggable="true" data-gestdoc-card="1" data-id="<?= (int)$card['id'] ?>" data-status="<?= s((string)$card['current_phase']) ?>"
                         class="bg-neutral/40 rounded-lg border border-secondary/10 p-2.5 cursor-grab active:cursor-grabbing hover:border-tertiary/30 transition-colors"
                         hx-get="router.php?view=gestdoc_expediente&id=<?= (int)$card['id'] ?>" hx-target="#main-content" hx-push-url="true">
                  <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="font-mono text-[10px] font-bold text-tertiary"><?= s($code) ?></span>
                    <span class="text-[10px] px-1.5 py-0.5 rounded-full <?= gd_status_classes((string)$card['estado']) ?>"><?= s((string)$card['estado']) ?></span>
                  </div>
                  <p class="text-[13px] font-semibold text-primary truncate"><?= s((string)$card['client_name']) ?></p>
                  <p class="text-[11px] text-secondary truncate"><?= s((string)($card['asunto_ubicacion'] ?: 'Sin ubicación')) ?></p>
                  <div class="mt-2 flex items-center gap-2">
                    <div class="flex-1 h-1.5 rounded bg-secondary/10 overflow-hidden">
                      <div class="h-full <?= $palette['bar'] ?>" style="width:<?= $pct ?>%"></div>
                    </div>
                    <span class="text-[10px] text-secondary"><?= $itemsDone ?>/<?= $itemsTotal ?></span>
                  </div>
                  <?php if (!empty($card['asunto_valor'])): ?>
                    <p class="text-[11px] font-semibold text-primary mt-1.5"><?= number_format((float)$card['asunto_valor'], 0, ',', '.') ?> €</p>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>

        <?php if ($othersBucket): ?>
          <!-- Columna capturadora: expedientes cuya fase no coincide con las columnas mostradas -->
          <section class="w-[280px] shrink-0 bg-surface rounded-xl border border-dashed border-amber-500/40 flex flex-col">
            <header class="px-3 py-2.5 border-b border-amber-500/30 border-t-[3px] rounded-t-xl">
              <div class="flex items-center justify-between">
                <p class="text-[11px] font-bold uppercase tracking-wide text-amber-700" title="Expedientes en fases de su propio flujo que no son columnas de este kanban. Arrastra a una columna o filtra por su tipo de operación para verlos en su flujo.">Otras fases</p>
                <span class="inline-flex items-center justify-center min-w-[20px] h-[20px] px-1.5 rounded-full text-[10px] font-bold bg-amber-500/10 text-amber-700"><?= count($othersBucket) ?></span>
              </div>
            </header>
            <div class="flex-1 p-2 space-y-2 min-h-[140px]" data-auto-animate="1">
              <?php foreach ($othersBucket as $card):
                  $code = gd_expediente_code($card);
                  $cardPhaseLbl = gd_phase_label($pdo, (string)$card['operacion_tipo'], (string)$card['current_phase']);
                  $itemsTotal = (int)($card['items_phase'] ?? 0);
                  $itemsDone  = (int)($card['items_done'] ?? 0);
              ?>
                <article draggable="true" data-gestdoc-card="1" data-id="<?= (int)$card['id'] ?>" data-status="<?= s((string)$card['current_phase']) ?>"
                         class="bg-neutral/40 rounded-lg border border-secondary/10 p-2.5 cursor-grab active:cursor-grabbing hover:border-tertiary/30 transition-colors"
                         hx-get="router.php?view=gestdoc_expediente&id=<?= (int)$card['id'] ?>" hx-target="#main-content" hx-push-url="true">
                  <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="font-mono text-[10px] font-bold text-tertiary"><?= s($code) ?></span>
                    <span class="text-[10px] px-1.5 py-0.5 rounded-full <?= gd_status_classes((string)$card['estado']) ?>"><?= s((string)$card['estado']) ?></span>
                  </div>
                  <p class="text-[13px] font-semibold text-primary truncate"><?= s((string)$card['client_name']) ?></p>
                  <p class="text-[11px] text-secondary truncate"><?= s((string)($card['asunto_ubicacion'] ?: 'Sin ubicación')) ?></p>
                  <p class="text-[10px] mt-1.5 inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full bg-amber-500/10 text-amber-700">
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
              <th class="text-left px-4 py-3">Ubicación</th>
              <th class="text-left px-4 py-3">Fase</th>
              <th class="text-left px-4 py-3">Estado</th>
              <th class="text-right px-4 py-3">Importe</th>
              <th class="text-left px-4 py-3">Apertura</th>
              <th></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-secondary/10" data-auto-animate="1">
            <?php foreach ($expedientes as $row):
                $code  = gd_expediente_code($row);
                $phaseLabel = gd_phase_label($pdo, (string)$row['operacion_tipo'], (string)$row['current_phase']);
            ?>
              <tr class="hover:bg-neutral/30 cursor-pointer"
                  hx-get="router.php?view=gestdoc_expediente&id=<?= (int)$row['id'] ?>"
                  hx-target="#main-content" hx-push-url="true">
                <td class="px-4 py-3 font-mono font-bold text-tertiary"><?= s($code) ?></td>
                <td class="px-4 py-3 font-semibold text-primary"><?= s((string)$row['client_name']) ?></td>
                <td class="px-4 py-3"><span class="text-[11px] px-2 py-0.5 rounded-full bg-secondary/10 text-secondary"><?= s($allOpLabels[$row['operacion_tipo']] ?? (string)$row['operacion_tipo']) ?></span></td>
                <td class="px-4 py-3 text-secondary truncate max-w-[260px]"><?= s((string)($row['asunto_ubicacion'] ?: '—')) ?></td>
                <td class="px-4 py-3 text-primary"><?= s($phaseLabel) ?></td>
                <td class="px-4 py-3"><span class="text-[10px] font-bold px-2 py-0.5 rounded-full <?= gd_status_classes((string)$row['estado']) ?>"><?= s((string)$row['estado']) ?></span></td>
                <td class="px-4 py-3 text-right font-semibold text-primary"><?= !empty($row['asunto_valor']) ? number_format((float)$row['asunto_valor'], 0, ',', '.') . ' €' : '—' ?></td>
                <td class="px-4 py-3 text-[11px] text-secondary"><?= s(date('d M Y', strtotime((string)($row['created_at'] ?? 'now')))) ?></td>
                <td class="px-4 py-3 text-right"><i data-lucide="chevron-right" class="w-4 h-4 text-secondary"></i></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$expedientes): ?>
              <tr><td colspan="9" class="px-4 py-12 text-center text-secondary">
                Sin expedientes con esos filtros. <a hx-get="router.php?view=gestdoc_nuevo" hx-target="#main-content" hx-push-url="true" class="text-tertiary cursor-pointer">Crear el primero →</a>
              </td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </section>
    <?php endif; ?>

  <?php elseif ($activeTab === 'busqueda'): ?>
    <!-- ── Búsqueda avanzada ──────────────────────────────────── -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
      <section class="lg:col-span-1 bg-surface rounded-xl border border-secondary/10 p-5 space-y-4">
        <h3 class="font-bold text-primary">Filtros de búsqueda</h3>
        <form hx-get="router.php?view=gestdoc_panel" hx-target="#main-content" hx-push-url="true" class="space-y-3">
          <input type="hidden" name="tab_panel" value="busqueda">
          <div>
            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Buscar</label>
            <input type="text" name="q" value="<?= s($filterSearch) ?>" placeholder="Código, cliente, ubicación…"
                   class="w-full bg-neutral px-3 py-2 rounded-md border border-secondary/20 text-[13px]">
          </div>
          <div>
            <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Tipo de operación</label>
            <select name="operacion_tipo" class="<?= htmlspecialchars(ui_field_classes('select', 'md'), ENT_QUOTES) ?>">
              <option value="">Todos</option>
              <?php foreach (gd_all_operation_types($pdo, true) as $val => $label): ?>
                <option value="<?= s($val) ?>" <?= $filterTipo === $val ? 'selected' : '' ?>><?= s($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Importe mín. (€)</label>
              <input type="number" name="min_price" value="<?= s($filterMinPrice) ?>" placeholder="0"
                     class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
            </div>
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Importe máx. (€)</label>
              <input type="number" name="max_price" value="<?= s($filterMaxPrice) ?>" placeholder="1000000"
                     class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
            </div>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Días en sistema (mín.)</label>
              <input type="number" name="min_days" value="<?= s($filterMinDays) ?>" placeholder="0"
                     class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
            </div>
            <div>
              <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Días en sistema (máx.)</label>
              <input type="number" name="max_days" value="<?= s($filterMaxDays) ?>" placeholder="365"
                     class="<?= htmlspecialchars(ui_field_label_classes('md'), ENT_QUOTES) ?> w-full">
            </div>
          </div>
          <button type="submit" class="w-full px-3 py-2 rounded-md bg-tertiary text-white text-[12px] font-semibold">Aplicar filtros</button>
        </form>
      </section>

      <section class="lg:col-span-2 space-y-2" data-auto-animate="1">
        <p class="text-[11px] label-mono text-secondary uppercase"><?= count($expedientes) ?> resultados</p>
        <?php foreach ($expedientes as $row):
            $code = gd_expediente_code($row);
            $phaseLabel = gd_phase_label($pdo, (string)$row['operacion_tipo'], (string)$row['current_phase']);
        ?>
          <article class="bg-surface rounded-xl border border-secondary/10 p-4 hover:border-tertiary/30 transition-colors cursor-pointer"
                   hx-get="router.php?view=gestdoc_expediente&id=<?= (int)$row['id'] ?>" hx-target="#main-content" hx-push-url="true">
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <div class="flex items-center gap-2 mb-1 flex-wrap">
                  <span class="font-mono text-[12px] font-bold text-tertiary"><?= s($code) ?></span>
                  <span class="text-[10px] px-2 py-0.5 rounded-full bg-secondary/10 text-secondary"><?= s($allOpLabels[$row['operacion_tipo']] ?? (string)$row['operacion_tipo']) ?></span>
                  <span class="text-[10px] font-bold px-2 py-0.5 rounded-full <?= gd_status_classes((string)$row['estado']) ?>"><?= s((string)$row['estado']) ?></span>
                </div>
                <p class="font-semibold text-primary truncate"><?= s((string)$row['client_name']) ?></p>
                <p class="text-[11px] text-secondary truncate">
                  <i data-lucide="map-pin" class="w-3 h-3 inline -mt-0.5"></i> <?= s((string)($row['asunto_ubicacion'] ?: 'Sin ubicación')) ?>
                  <?php if (!empty($row['asunto_valor'])): ?>
                    · <strong class="text-emerald-700"><?= number_format((float)$row['asunto_valor'], 0, ',', '.') ?> €</strong>
                  <?php endif; ?>
                  · <?= s($phaseLabel) ?>
                </p>
              </div>
              <span class="text-[10px] text-secondary shrink-0"><?= s(date('d M Y', strtotime((string)($row['created_at'] ?? 'now')))) ?></span>
            </div>
          </article>
        <?php endforeach; ?>
        <?php if (!$expedientes): ?>
          <div class="bg-surface rounded-xl border border-dashed border-secondary/20 px-4 py-10 text-center text-secondary text-[13px]">
            Sin resultados.
          </div>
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
        <div class="bg-surface rounded-xl border border-dashed border-secondary/20 px-4 py-10 text-center text-secondary text-[13px]">
          Sin actividad reciente.
        </div>
      <?php endif; ?>
    </div>

  <?php endif; ?>

</div>

<?php if ($activeTab === 'expedientes' && $mode === 'kanban'): ?>
<script data-fragment-script="gestdoc-panel-kanban">
(() => {
  const wrap = document.getElementById('gestdoc-kanban');
  if (!wrap || wrap.dataset.gdInit === '1') return;
  wrap.dataset.gdInit = '1';

  const cards = wrap.querySelectorAll('[data-gestdoc-card="1"]');
  const cols  = wrap.querySelectorAll('[data-gestdoc-col="1"]');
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
    const body = col.querySelector('[data-gestdoc-col-body="1"]');
    if (!body) return;
    col.addEventListener('dragover', (e) => {
      e.preventDefault();
      if (!dragging) return;
      const after = Array.from(body.querySelectorAll('[data-gestdoc-card="1"]')).find((el) => {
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
        const res  = await fetch('router.php?view=gestdoc_panel&action=advance_phase', {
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
        wrap.querySelectorAll('[data-gestdoc-col="1"]').forEach((c) => {
          const badge = c.querySelector('[data-col-count="1"]');
          if (badge) badge.textContent = c.querySelectorAll('[data-gestdoc-card="1"]').length;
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
    // Render a visible error card so the user sees the cause instead of a generic 500.
    http_response_code(200); // 200 para que HTMX inserte el fragmento
    ?>
    <div class="bg-red-500/10 border border-red-500/30 rounded-xl p-5 space-y-2 max-w-3xl">
      <p class="text-sm font-bold text-red-700 flex items-center gap-2">
        <i data-lucide="alert-octagon" class="w-4 h-4"></i>
        Gestión Documental · panel · error inesperado
      </p>
      <p class="text-[12px] text-red-700"><?= s($e->getMessage()) ?></p>
      <pre class="text-[10px] text-red-600 whitespace-pre-wrap bg-red-500/5 p-2 rounded overflow-x-auto"><?= s($e->getFile() . ':' . (int)$e->getLine() . "\n" . $e->getTraceAsString()) ?></pre>
      <p class="text-[10px] text-secondary">
        Si ves "no such column" o "no such table": borra <code>_mascotas_preview.db</code> y vuelve a abrir el panel; el bootstrap re-creará el esquema.
      </p>
    </div>
    <?php
}
restore_error_handler();
?>
