<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$canImportProspects = isset($gestor_modulos)
    && $gestor_modulos->tienePermiso('gestion_prospectos_clientes', 'gpc_prospects.importar', $current_group_id ?? null);

// ── Filtros desde querystring ──────────────────────────────────────────────
$q          = trim((string)($_GET['q'] ?? ''));
$fSector    = (int)($_GET['sector'] ?? 0);
$fSub       = (int)($_GET['sub'] ?? 0);
$fTag       = (int)($_GET['tag'] ?? 0);
$fScore     = (string)($_GET['score'] ?? '');
$fSection   = (string)($_GET['section'] ?? 'PROSPECTS'); // por defecto sólo los que NO han pasado a kanban/etc.
$fMine      = (string)($_GET['mine'] ?? '') === '1';
$mode       = (string)($_GET['mode'] ?? 'list');         // list | map | import | new | detail

$sectors      = gpc_sectors($pdo, true);
$tags         = gpc_tags($pdo);
$kanbanStages = gpc_kanban_stages($pdo, null);

// ── Query principal ────────────────────────────────────────────────────────
$where  = [];
$params = [];
if ($fSection !== '' && $fSection !== 'ALL') {
    if ($fSection === 'PROSPECTS') {
        $where[] = "p.section = 'PROSPECTS'";
    } else {
        $where[] = "p.section = ?";
        $params[] = $fSection;
    }
}
if ($q !== '') {
    $where[] = "(p.name LIKE ? OR p.company_name LIKE ? OR p.email LIKE ? OR p.mobile_phone LIKE ? OR p.landline_phone LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($fSector > 0) { $where[] = "p.sector_id = ?";    $params[] = $fSector; }
if ($fSub > 0)    { $where[] = "p.subsector_id = ?"; $params[] = $fSub; }
if ($fScore !== ''){ $where[] = "p.lead_score = ?"; $params[] = $fScore; }
if ($fTag > 0)    {
    $where[] = "EXISTS (SELECT 1 FROM mod_gpc_prospect_tags pt WHERE pt.prospect_id = p.id AND pt.tag_id = ?)";
    $params[] = $fTag;
}
if ($fMine && !empty($_SESSION['user_id'])) {
    $where[] = "EXISTS (SELECT 1 FROM mod_gpc_assignments a WHERE a.prospect_id = p.id AND a.user_id = ?)";
    $params[] = (int)$_SESSION['user_id'];
}
gpc_apply_sector_filter($pdo, $where, $params, 'p.');
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$prospects = [];
$queryError = null;
// Detecta qué columnas opcionales existen para no romper la query en BDs antiguas.
$hasLastContactAt     = false;
$hasLastContactMethod = false;
try {
    $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'mysql') {
        $cols = $pdo->query("SHOW COLUMNS FROM mod_gpc_prospects")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } else {
        $cols = array_map(fn($c) => $c['name'] ?? '', $pdo->query("PRAGMA table_info(mod_gpc_prospects)")->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }
    $colsLower = array_map('strtolower', $cols);
    $hasLastContactAt     = in_array('last_contact_at', $colsLower, true);
    $hasLastContactMethod = in_array('last_contact_method', $colsLower, true);
} catch (Throwable $e) {}
try {
    $lcaSel = $hasLastContactAt     ? 'p.last_contact_at'     : 'NULL AS last_contact_at';
    $lcmSel = $hasLastContactMethod ? 'p.last_contact_method' : 'NULL AS last_contact_method';
    $sql = "SELECT p.id, p.type, p.name, p.company_name, p.mobile_phone, p.landline_phone, p.email,
                   p.address, p.province, p.website, p.sector_id, p.subsector_id, p.section, p.status,
                   p.lead_score, p.created_at, p.next_action_date, p.default_message,
                   $lcaSel, $lcmSel,
                   s.name AS sector_name, s.color AS sector_color,
                   ss.name AS subsector_name
            FROM mod_gpc_prospects p
            LEFT JOIN mod_gpc_sectors s  ON s.id  = p.sector_id
            LEFT JOIN mod_gpc_sectors ss ON ss.id = p.subsector_id
            $whereSql
            ORDER BY COALESCE(s.order_pos, 9999), s.name, ss.order_pos, ss.name, p.id DESC";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $prospects = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $queryError = $e->getMessage();
    $prospects = [];
}

// Diagnóstico: cuántos prospectos hay realmente en la BD por sección.
$diagCounts = null;
if (!$prospects) {
    try {
        $diagCounts = $pdo->query("SELECT section, COUNT(*) AS n FROM mod_gpc_prospects GROUP BY section")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $e) {
        $diagCounts = ['__error__' => $e->getMessage()];
    }
}

// Cargar todas las asignaciones del set actual en una sola consulta
$assignmentsByProspect = [];
if ($prospects) {
    $ids = array_map(fn($r) => (int)$r['id'], $prospects);
    $in = implode(',', array_fill(0, count($ids), '?'));
    try {
        $stA = $pdo->prepare("SELECT a.prospect_id, a.user_id, a.role, u.name
                              FROM mod_gpc_assignments a
                              LEFT JOIN users u ON u.id = a.user_id
                              WHERE a.prospect_id IN ($in)
                              ORDER BY a.role = 'owner' DESC, u.name ASC");
        $stA->execute($ids);
        foreach (($stA->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $assignmentsByProspect[(int)$row['prospect_id']][] = $row;
        }
    } catch (Throwable $e) {}
}

// Usuarios del equipo para el botón "Asignar a un compañero"
$teamUsers = [];
try {
    $teamUsers = $pdo->query("SELECT id, name FROM users ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

// agrupar por sector y subsector
$grouped = [];
foreach ($prospects as $p) {
    $sk = $p['sector_name'] ?? '— Sin sector —';
    $sc = $p['sector_color'] ?? '#94A3B8';
    $sub = $p['subsector_name'] ?? '— Sin subsector —';
    $grouped[$sk]['color'] = $sc;
    $grouped[$sk]['subs'][$sub][] = $p;
}

$prefix = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
?>
<div data-module-root="gestion_prospectos_clientes" class="space-y-5">
    <?php echo gpc_render_module_header('gpc_prospects', 'Prospectos', 'Captura, clasificación por sector y validación de contactos.', $flash); ?>

    <!-- ── Barra de acciones / filtros ─────────────────────────────────── -->
    <?php
    $activeFilterCount = 0;
    if ($fSection !== '' && $fSection !== 'ALL') $activeFilterCount++;
    if ($fSector > 0) $activeFilterCount++;
    if ($fSub > 0) $activeFilterCount++;
    if ($fScore !== '') $activeFilterCount++;
    if ($fTag > 0) $activeFilterCount++;
    ?>
    <section class="bg-surface rounded-lg border border-secondary/15 p-3" x-data="{ filtersOpen: false }">
        <form method="get" class="gpc-form space-y-2"
              hx-get="<?php echo s(gpc_url('gpc_prospects')); ?>"
              hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
              hx-trigger="change from:select, submit">
            <input type="hidden" name="view" value="gpc_prospects">
            <input type="hidden" name="mode" value="list">

            <div class="flex items-center gap-2">
                <a href="<?php echo s(gpc_url('gpc_kanban')); ?>"
                   hx-get="<?php echo s(gpc_url('gpc_kanban')); ?>"
                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   title="Volver a Seguimientos"
                   class="<?= s(ui_button_classes('secondary', 'sm')) ?> shrink-0">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
                    <span class="hidden sm:inline">Volver</span>
                </a>
                <div class="relative flex-1 min-w-0">
                    <i data-lucide="search" class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-secondary pointer-events-none"></i>
                    <label for="gpc-prospects-search" class="sr-only">Buscar prospectos</label>
                    <input type="text" id="gpc-prospects-search" name="q" value="<?php echo s($q); ?>"
                           placeholder="Buscar nombre, empresa, email, teléfono…"
                           autocomplete="off"
                           class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> pl-8 pr-3">
                </div>
                <button type="button" @click="filtersOpen = !filtersOpen" :aria-pressed="filtersOpen"
                        class="<?= s(ui_button_classes('secondary', 'sm')) ?> <?= s(ui_selectable_classes('toggle')) ?> shrink-0">
                    <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                    Filtros
                    <?php if ($activeFilterCount > 0): ?>
                        <span data-ds-component="badge" data-ds-accent="info" data-ds-accent-role="badge"
                              class="<?= s(ui_badge_classes('info', 'soft', 'xs', true)) ?> min-w-[18px] justify-center"><?php echo $activeFilterCount; ?></span>
                    <?php endif; ?>
                </button>
            </div>

            <div x-show="filtersOpen" x-cloak x-collapse class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-2 pt-2 border-t border-secondary/10">
                <div>
                    <label for="gpc-prospects-section" class="<?= s(ui_field_label_classes('sm')) ?>">Sección</label>
                    <select id="gpc-prospects-section" name="section" data-core-select data-core-select-search="false"
                            class="<?= s(ui_field_classes('select', 'sm')) ?> mt-0.5">
                        <option value="ALL" <?php echo $fSection === 'ALL' ? 'selected' : ''; ?>>Todas</option>
                        <?php foreach (gpc_section_catalog() as $k => $meta): ?>
                            <option value="<?php echo s($k); ?>" <?php echo $fSection === $k ? 'selected' : ''; ?>><?php echo s($meta['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="gpc-prospects-sector" class="<?= s(ui_field_label_classes('sm')) ?>">Sector</label>
                    <select id="gpc-prospects-sector" name="sector" data-core-select data-core-select-search="false"
                            class="<?= s(ui_field_classes('select', 'sm')) ?> mt-0.5">
                        <option value="0">— Todos —</option>
                        <?php foreach ($sectors as $sec): ?>
                            <option value="<?php echo (int)$sec['id']; ?>" <?php echo $fSector === (int)$sec['id'] ? 'selected' : ''; ?>>
                                <?php echo s((string)$sec['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="gpc-prospects-subsector" class="<?= s(ui_field_label_classes('sm')) ?>">Subsector</label>
                    <select id="gpc-prospects-subsector" name="sub" data-core-select data-core-select-search="false"
                            class="<?= s(ui_field_classes('select', 'sm')) ?> mt-0.5">
                        <option value="0">— Todos —</option>
                        <?php
                        if ($fSector > 0) {
                            foreach (gpc_subsectors_for($pdo, $fSector) as $ss) {
                                $sel = ((int)$ss['id'] === $fSub) ? 'selected' : '';
                                echo '<option value="'.(int)$ss['id'].'" '.$sel.'>'.s((string)$ss['name']).'</option>';
                            }
                        }
                        ?>
                    </select>
                </div>
                <div>
                    <label for="gpc-prospects-score" class="<?= s(ui_field_label_classes('sm')) ?>">Lead</label>
                    <select id="gpc-prospects-score" name="score" data-core-select data-core-select-search="false"
                            class="<?= s(ui_field_classes('select', 'sm')) ?> mt-0.5">
                        <option value="">— Todo —</option>
                        <option value="hot"  <?php echo $fScore==='hot'?'selected':''; ?>>Caliente</option>
                        <option value="warm" <?php echo $fScore==='warm'?'selected':''; ?>>Templado</option>
                        <option value="cold" <?php echo $fScore==='cold'?'selected':''; ?>>Frío</option>
                    </select>
                </div>
                <div>
                    <label for="gpc-prospects-tag" class="<?= s(ui_field_label_classes('sm')) ?>">Etiqueta</label>
                    <select id="gpc-prospects-tag" name="tag" data-core-select data-core-select-search="false"
                            class="<?= s(ui_field_classes('select', 'sm')) ?> mt-0.5">
                        <option value="0">— Todas —</option>
                        <?php foreach ($tags as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>" <?php echo $fTag===(int)$t['id']?'selected':''; ?>>
                                <?php echo s((string)$t['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </form>

        <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-secondary/10 pt-3">
            <?php if (!$fMine): ?>
                <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new'])); ?>"
                   hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new'])); ?>"
                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="<?= s(ui_button_classes('primary', 'sm')) ?>" data-motion-pop="1">
                    <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                    Nuevo prospecto
                </a>
                <?php if ($canImportProspects): ?>
                    <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'import'])); ?>"
                       hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'import'])); ?>"
                       hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                       class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
                        <i data-lucide="upload-cloud" class="w-3.5 h-3.5" aria-hidden="true"></i>
                        Importar lista
                    </a>
                <?php endif; ?>
            <?php endif; ?>
            <?php
            $listParams = array_filter(['q' => $q, 'section' => $fSection, 'sector' => $fSector, 'sub' => $fSub, 'score' => $fScore, 'tag' => $fTag, 'mine' => $fMine ? '1' : ''], fn($v) => $v !== '' && $v !== 0);
            $pdfParams = ['action' => 'prospects_pdf'] + array_filter(['q' => $q, 'section' => $fSection, 'sector' => $fSector, 'sub' => $fSub, 'score' => $fScore, 'tag' => $fTag], fn($v) => $v !== '' && $v !== 0);
            $csvParams = ['action' => 'prospect_export'] + array_filter(['q' => $q, 'section' => $fSection, 'sector' => $fSector, 'sub' => $fSub, 'score' => $fScore, 'tag' => $fTag], fn($v) => $v !== '' && $v !== 0);
            ?>
            <?php if ($fMine): ?>
                <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'map', 'mine' => '1'])); ?>"
                   hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'map', 'mine' => '1'])); ?>"
                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
                    <i data-lucide="map" class="w-3.5 h-3.5"></i>
                    Ver en mapa
                </a>
                <a href="<?php echo s(gpc_url('gpc_prospects', $pdfParams)); ?>" target="_blank"
                   class="<?= s(ui_button_classes('secondary', 'sm')) ?>">
                    <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
                    PDF
                </a>
                <a href="<?php echo s(gpc_url('gpc_prospects', $csvParams)); ?>" target="_blank" download
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-secondary/20 text-[12px]">
                    <i data-lucide="file-down" class="w-3.5 h-3.5"></i>
                    Exportar CSV
                </a>
            <?php endif; ?>
            <div class="ml-auto inline-flex items-center gap-2 text-[12px] text-secondary">
                <span class="label-mono">Total filtrados: <span class="text-primary font-bold"><?php echo count($prospects); ?></span></span>
            </div>
        </div>
    </section>

    <?php if ($mode === 'new'): ?>
        <?php include __DIR__ . '/_prospect_form.php'; ?>
    <?php elseif ($mode === 'import' && $canImportProspects): ?>
        <?php
        $pendingBatches = [];
        $importUserId = (int)($_SESSION['user_id'] ?? 0);
        if ($importUserId > 0) {
            try {
                $stPb = $pdo->prepare("SELECT token, row_count, created_at FROM mod_gpc_import_batches WHERE user_id = ? AND row_count > 0 ORDER BY created_at DESC LIMIT 5");
                $stPb->execute([$importUserId]);
                $pendingBatches = $stPb->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) {}
        }
        if ($pendingBatches): ?>
            <section data-ds-accent="warning" role="status" class="bg-[var(--ds-semantic-status-warning-surface,#FFFAEB)] border border-[var(--ds-semantic-status-warning-border,#FEDF89)] text-[var(--ds-semantic-status-warning,#B54708)] rounded-lg p-3 space-y-2 text-[12px]">
                <p class="font-bold">Importaciones pendientes de completar:</p>
                <?php foreach ($pendingBatches as $pb):
                    $resumeUrl = gpc_url('gpc_prospects', ['action' => 'prospect_import_resume', 'token' => $pb['token']]);
                    $cancelUrl = gpc_url('gpc_prospects', ['action' => 'prospect_import_cancel']);
                ?>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="flex-1 min-w-[200px]">
                            <strong><?php echo (int)$pb['row_count']; ?></strong> filas pendientes — <?php echo s((string)$pb['created_at']); ?>
                        </span>
                        <a href="<?php echo s($resumeUrl); ?>"
                           hx-get="<?php echo s($resumeUrl); ?>"
                           hx-target="#main-content"
                           hx-swap="innerHTML"
                           hx-push-url="true"
                           data-motion-pop="1"
                           class="<?= s(ui_button_classes('primary', 'sm')) ?>">
                            ▶ Importar pendientes (<?php echo (int)$pb['row_count']; ?>)
                        </a>
                        <button type="button"
                                hx-post="<?php echo s($cancelUrl); ?>"
                                hx-vals='<?php echo json_encode(['token' => $pb['token']], JSON_HEX_APOS | JSON_HEX_QUOT); ?>'
                                hx-target="#main-content" hx-swap="innerHTML"
                                hx-confirm="¿Descartar esta importación pendiente? No podrás recuperarla."
                                class="<?= s(ui_button_classes('danger', 'sm')) ?>">
                            Descartar
                        </button>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
        <?php include __DIR__ . '/_prospect_import.php'; ?>
    <?php elseif ($mode === 'import'): ?>
        <section role="status" data-ds-accent="warning" class="bg-warning/10 border border-warning/30 rounded-lg p-4 text-[13px] text-primary">
            No tienes permiso para importar prospectos.
            <a href="<?php echo s(gpc_url('gpc_prospects')); ?>" hx-get="<?php echo s(gpc_url('gpc_prospects')); ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               class="<?= s(ui_button_classes('secondary', 'sm')) ?> ml-2">Volver al listado</a>
        </section>
    <?php elseif ($mode === 'map'): ?>
        <?php include __DIR__ . '/_prospect_map.php'; ?>
    <?php elseif ($mode === 'detail'): ?>
        <?php include __DIR__ . '/_prospect_detail.php'; ?>
        <?php echo gpc_render_template_modal($pdo); ?>
    <?php else: ?>
        <!-- ── LISTA AGRUPADA POR SECTOR ─────────────────────────────────── -->
        <section x-data="{
                    selected: [],
                    isChecked(id) { return this.selected.includes(id); },
                    toggle(id, on) {
                        if (on && !this.isChecked(id)) this.selected.push(id);
                        else if (!on) this.selected = this.selected.filter(x => x !== id);
                    },
                    selectAll(on) {
                        this.selected = [];
                        if (on) document.querySelectorAll('[data-gpc-bulk-cb]').forEach(cb => { cb.checked = true; this.selected.push(+cb.value); });
                        else document.querySelectorAll('[data-gpc-bulk-cb]').forEach(cb => cb.checked = false);
                    },
                    clear() { this.selected = []; document.querySelectorAll('[data-gpc-bulk-cb]').forEach(cb => cb.checked = false); },
                    async deleteSelected(form) {
                        if (!form || !this.selected.length) return;
                        if (!(await nxConfirm('¿Eliminar ' + this.selected.length + ' prospectos? Esta acción no se puede deshacer.', { tone: 'danger' }))) return;
                        form.requestSubmit();
                        this.clear();
                    }
                 }" class="space-y-4" data-auto-animate="1">

            <!-- Cabecera select-all -->
            <div class="flex items-center justify-between bg-surface rounded-md border border-secondary/15 px-3 py-2 text-[12px]">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" @change="selectAll($event.target.checked)"
                           class="<?= s(ui_field_classes('choice', 'sm')) ?>" aria-label="Seleccionar todos los prospectos">
                    <span class="text-secondary">Seleccionar todos</span>
                </label>
                <span class="text-secondary">
                    <span x-text="selected.length" class="font-bold text-primary"></span> seleccionados de <?php echo count($prospects); ?>
                </span>
            </div>

            <?php if (!$grouped):
                $totalInDb = 0;
                if (is_array($diagCounts) && !isset($diagCounts['__error__'])) {
                    foreach ($diagCounts as $n) $totalInDb += (int)$n;
                }
            ?>
                <?php if ($queryError): ?>
                    <div role="alert" data-ds-accent="danger" class="bg-[var(--ds-semantic-status-danger-surface,#FEF3F2)] border border-[var(--ds-semantic-status-danger-border,#FECDCA)] text-[var(--ds-semantic-status-danger,#B42318)] rounded-lg p-4 text-xs">
                        <p class="font-bold mb-1">⚠ Error al cargar la lista de prospectos</p>
                        <p class="font-mono text-[11px] break-all"><?php echo s((string)$queryError); ?></p>
                        <p class="mt-2">Recarga la página: el módulo intentará añadir las columnas que faltan automáticamente.</p>
                    </div>
                <?php elseif ($totalInDb > 0): ?>
                    <div role="status" data-ds-accent="warning" class="bg-[var(--ds-semantic-status-warning-surface,#FFFAEB)] border border-[var(--ds-semantic-status-warning-border,#FEDF89)] text-[var(--ds-semantic-status-warning,#B54708)] rounded-lg p-4 text-xs">
                        <p class="font-bold mb-1">Hay <?php echo (int)$totalInDb; ?> prospectos en la base de datos pero ninguno encaja con el filtro actual.</p>
                        <p>Filtro de sección: <code class="bg-surface/60 px-1 py-0.5 rounded border border-[var(--ds-semantic-status-warning-border,#FEDF89)]"><?php echo s($fSection ?: 'PROSPECTS'); ?></code><?php if ($fMine): ?> · sólo <strong>Mis prospectos</strong><?php endif; ?>.</p>
                        <?php if (is_array($diagCounts) && !isset($diagCounts['__error__'])): ?>
                            <p class="mt-2">Reparto real por sección:</p>
                            <ul class="mt-1 ml-4 list-disc">
                                <?php foreach ($diagCounts as $sec => $n): ?>
                                    <li><code class="bg-surface/60 px-1 py-0.5 rounded border border-[var(--ds-semantic-status-warning-border,#FEDF89)]"><?php echo s((string)$sec); ?></code>: <strong><?php echo (int)$n; ?></strong></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a href="<?php echo s(gpc_url('gpc_prospects', ['section' => 'ALL'])); ?>"
                               hx-get="<?php echo s(gpc_url('gpc_prospects', ['section' => 'ALL'])); ?>"
                               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                               class="<?= s(ui_button_classes('primary', 'sm')) ?>">Ver todas las secciones</a>
                            <?php if ($fMine): ?>
                                <a href="<?php echo s(gpc_url('gpc_prospects', ['section' => 'ALL', 'mine' => '0'])); ?>"
                                   hx-get="<?php echo s(gpc_url('gpc_prospects', ['section' => 'ALL', 'mine' => '0'])); ?>"
                                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                   class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Quitar "Mis prospectos"</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="bg-surface rounded-lg border border-dashed border-secondary/30 p-8 text-center">
                        <i data-lucide="users" class="w-8 h-8 text-secondary mx-auto"></i>
                        <p class="text-sm text-primary mt-2 font-semibold">Sin prospectos todavía</p>
                        <p class="text-[12px] text-secondary mt-0.5">Crea uno manualmente o importa un CSV / Google Sheet para empezar.</p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <?php foreach ($grouped as $sectorName => $group): ?>
                <article class="bg-surface rounded-lg border border-secondary/15">
                    <header class="flex items-center gap-2.5 px-4 py-2.5 border-b border-secondary/10 rounded-t-lg"
                            style="background: linear-gradient(90deg, <?php echo s($group['color']); ?>15 0%, transparent 100%)">
                        <span class="w-2.5 h-2.5 rounded-full" style="background-color: <?php echo s($group['color']); ?>"></span>
                        <h3 class="font-display font-bold text-primary text-sm"><?php echo s($sectorName); ?></h3>
                        <span class="text-[11px] label-mono text-secondary">
                            <?php
                            $cnt = 0; foreach ($group['subs'] as $arr) $cnt += count($arr); echo $cnt;
                            ?> prospectos
                        </span>
                    </header>
                    <?php foreach ($group['subs'] as $subName => $arr): ?>
                        <div class="px-4 py-2 bg-neutral/40 text-[11px] label-mono text-secondary uppercase tracking-widest border-b border-secondary/10">
                            <?php echo s($subName); ?>
                        </div>
                        <div class="divide-y divide-secondary/10">
                            <?php foreach ($arr as $p): ?>
                                <div class="px-3 py-2 flex flex-wrap items-center gap-3 hover:bg-neutral/30 transition-colors">
                                    <div class="flex items-center gap-2 min-w-0 flex-1 basis-[260px]">
                                        <input type="checkbox" data-gpc-bulk-cb value="<?php echo (int)$p['id']; ?>"
                                               @change="toggle(<?php echo (int)$p['id']; ?>, $event.target.checked)"
                                               class="<?= s(ui_field_classes('choice', 'sm')) ?> shrink-0"
                                               aria-label="Seleccionar prospecto: <?php echo s((string)$p['name']); ?>">
                                        <span class="w-7 h-7 rounded-full bg-tertiary text-white text-[11px] font-bold flex items-center justify-center shrink-0 shadow-xs">
                                            <?php echo strtoupper(substr((string)$p['name'], 0, 1)); ?>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="text-[13px] font-semibold text-primary leading-tight truncate"><?php echo s((string)$p['name']); ?></p>
                                            <?php if (!empty($p['company_name'])): ?>
                                                <p class="text-[11px] text-secondary leading-tight truncate"><?php echo s((string)$p['company_name']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] text-secondary min-w-0 flex-1 basis-[280px]">
                                        <?php if (!empty($p['mobile_phone'])): ?><span class="inline-flex items-center gap-1 truncate"><i data-lucide="smartphone" class="w-3 h-3 shrink-0"></i><?php echo s((string)$p['mobile_phone']); ?></span><?php endif; ?>
                                        <?php if (!empty($p['email'])): ?><span class="inline-flex items-center gap-1 truncate min-w-0"><i data-lucide="mail" class="w-3 h-3 shrink-0"></i><span class="truncate"><?php echo s((string)$p['email']); ?></span></span><?php endif; ?>
                                        <?php if (!empty($p['province']) || !empty($p['address'])): ?><span class="inline-flex items-center gap-1 truncate min-w-0"><i data-lucide="map-pin" class="w-3 h-3 shrink-0"></i><span class="truncate"><?php echo s((string)($p['address'] ?: $p['province'])); ?></span></span><?php endif; ?>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1 shrink-0">
                                        <?php $scoreTone = gpc_lead_score_tone((string)$p['lead_score']); ?>
                                        <span data-ds-component="badge" data-ds-accent="<?php echo s($scoreTone); ?>" data-ds-accent-role="badge"
                                              class="<?= s(ui_badge_classes($scoreTone, 'soft', 'xs')) ?>">
                                            <?php echo s(gpc_lead_score_label((string)$p['lead_score'])); ?>
                                        </span>
                                        <?php $sla = gpc_sla_status($pdo, $p); ?>
                                        <?php if ($sla['status'] !== 'none'): ?>
                                            <?php $slaTone = gpc_sla_tone((string)$sla['status']); ?>
                                            <span data-ds-component="badge" data-ds-accent="<?php echo s($slaTone); ?>" data-ds-accent-role="badge"
                                                  class="<?= s(ui_badge_classes($slaTone, 'soft', 'xs')) ?>"
                                                  title="<?php echo (int)$sla['hours_elapsed']; ?>h de <?php echo (int)$sla['hours_max']; ?>h">
                                                SLA <?php echo (int)$sla['pct']; ?>%
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!empty($p['last_contact_at'])): ?>
                                            <?php echo gpc_last_contact_badge((string)($p['last_contact_method'] ?? ''), (string)$p['last_contact_at'], 'xs'); ?>
                                        <?php endif; ?>
                                        <?php $statusTone = ui_badge_state_tone('prospecto', strtolower((string)$p['status'])); ?>
                                        <span data-ds-component="badge" data-ds-accent="<?php echo s($statusTone); ?>" data-ds-accent-role="badge"
                                              class="<?= s(ui_badge_classes($statusTone, 'soft', 'xs')) ?>">
                                            <?php echo s((string)$p['status']); ?>
                                        </span>
                                        <?php $assigns = $assignmentsByProspect[(int)$p['id']] ?? [];
                                              $shown = array_slice($assigns, 0, 3); ?>
                                        <?php if ($shown): ?>
                                            <div class="flex -space-x-1 ml-1">
                                                <?php foreach ($shown as $a) echo gpc_render_avatar((int)$a['user_id'], (string)($a['name'] ?? ''), 'xs'); ?>
                                                <?php if (count($assigns) > 3): ?>
                                                    <span class="<?= s(ui_badge_classes('neutral', 'soft', 'xs')) ?>">+<?php echo count($assigns) - 3; ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <?php
                                            $waPhone = gpc_pick_phone($p);
                                            $hasWa = $waPhone !== '';
                                            $waMsgP = gpc_resolve_prospect_message((string)($p['default_message'] ?? ''), $p);
                                            $waUrlP = $hasWa ? gpc_wa_url($waPhone, '+34', $waMsgP) : '';
                                        ?>
                                        <?php if ($hasWa): ?>
                                            <a href="<?php echo s($waUrlP ?: '#'); ?>" target="_blank" rel="noopener"
                                               data-default-message="<?php echo s($waMsgP); ?>"
                                               onclick="return gpcQuickContact(<?php echo (int)$p['id']; ?>, 'whatsapp', { url: this.href, message: this.dataset.defaultMessage });"
                                               class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Enviar WhatsApp" title="Enviar WhatsApp con mensaje predeterminado">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413"/></svg>
                                            </a>
                                        <?php else: ?>
                                            <span class="inline-block w-8 h-8 shrink-0" aria-hidden="true"></span>
                                        <?php endif; ?>
                                        <?php if (!empty($p['email'])): ?>
                                            <a href="#"
                                               onclick="return gpcQuickContact(<?php echo (int)$p['id']; ?>, 'email');"
                                               class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Enviar email" title="Enviar email con mensaje predeterminado">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                                            </a>
                                        <?php else: ?>
                                            <span class="inline-block w-8 h-8 shrink-0" aria-hidden="true"></span>
                                        <?php endif; ?>
                                        <?php if (!empty($p['landline_phone']) || !empty($p['mobile_phone'])): ?>
                                            <a href="#"
                                               onclick="return gpcQuickContact(<?php echo (int)$p['id']; ?>, 'tel');"
                                               class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Llamar" title="Llamar">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                            </a>
                                        <?php else: ?>
                                            <span class="inline-block w-8 h-8 shrink-0" aria-hidden="true"></span>
                                        <?php endif; ?>
                                        <div x-data="{ open:false, dropUp:false }" class="relative">
                                            <button type="button"
                                                    @click="
                                                        if (!open) {
                                                            const r = $el.getBoundingClientRect();
                                                            dropUp = (window.innerHeight - r.bottom) < 180;
                                                        }
                                                        open = !open;
                                                    "
                                                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Mover a otra sección" title="Mover a otra sección">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                            </button>
                                            <div x-show="open" @click.outside="open=false" x-cloak
                                                 :style="dropUp ? 'bottom: calc(100% + 4px); right: 0;' : 'top: calc(100% + 4px); right: 0;'"
                                                 style="position:absolute;width:176px;background:#fff;border:1px solid #e2e8f0;border-radius:6px;box-shadow:0 10px 25px rgba(0,0,0,.15);z-index:9999;padding:4px 0;font-size:12px;">
                                                <!-- Kanban: submenú de fases -->
                                                <div x-data="{ subOpen: false }" class="relative">
                                                    <button type="button" @click.stop="subOpen=!subOpen" style="display:block;width:100%;text-align:left;padding:6px 12px;background:none;border:none;cursor:pointer;color:#0f172a;display:flex;align-items:center;justify-content:space-between;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='none'">
                                                        Mover a Kanban <span style="font-size:9px;opacity:.5;">▶</span>
                                                    </button>
                                                    <div x-show="subOpen" @click.outside="subOpen=false" x-cloak style="position:absolute;left:100%;top:0;width:160px;background:#fff;border:1px solid #e2e8f0;border-radius:6px;box-shadow:0 10px 25px rgba(0,0,0,.15);z-index:9999;padding:4px 0;font-size:12px;">
                                                        <?php if ($kanbanStages): foreach ($kanbanStages as $ks): ?>
                                                        <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_move'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                                            <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                                            <input type="hidden" name="section" value="KANBAN">
                                                            <input type="hidden" name="kanban_stage_id" value="<?php echo (int)$ks['id']; ?>">
                                                            <button style="display:block;width:100%;text-align:left;padding:6px 12px;background:none;border:none;cursor:pointer;color:#0f172a;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='none'"><?php echo s((string)$ks['name']); ?></button>
                                                        </form>
                                                        <?php endforeach; else: ?>
                                                        <p style="padding:6px 12px;color:#94a3b8;font-size:11px;">Sin fases configuradas</p>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <?php foreach (['FOLLOWUP' => 'Mover a Seguimiento', 'CLIENTS' => 'Convertir a Cliente', 'DISCARDED' => 'Descartar'] as $dest => $label): ?>
                                                    <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_move'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                                                        <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                                        <input type="hidden" name="section" value="<?php echo s($dest); ?>">
                                                        <button style="display:block;width:100%;text-align:left;padding:6px 12px;background:none;border:none;cursor:pointer;color:#0f172a;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='none'"><?php echo s($label); ?></button>
                                                    </form>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        <!-- Botón Asignar a compañero -->
                                        <?php if ($teamUsers): ?>
                                        <div x-data="{ openAssign:false, dropUpA:false }" class="relative">
                                            <button type="button"
                                                    @click="if (!openAssign) { const r = $el.getBoundingClientRect(); dropUpA = (window.innerHeight - r.bottom) < 220; } openAssign = !openAssign;"
                                                    class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Asignar a un compañero"
                                                    title="Asignar a un compañero">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/></svg>
                                            </button>
                                            <div x-show="openAssign" @click.outside="openAssign=false" x-cloak
                                                 :style="dropUpA ? 'bottom: calc(100% + 4px); right: 0;' : 'top: calc(100% + 4px); right: 0;'"
                                                 style="position:absolute;min-width:180px;max-width:220px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;box-shadow:0 10px 25px rgba(0,0,0,.18);z-index:9999;padding:6px 0;font-size:12px;">
                                                <p style="padding:4px 12px 6px;font-size:10px;color:#94a3b8;text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid #f1f5f9;margin-bottom:4px;">Asignar a...</p>
                                                <?php foreach ($teamUsers as $tu): ?>
                                                <button type="button"
                                                        onclick="gpcAssignToTeamMember(<?php echo (int)$p['id']; ?>, <?php echo (int)$tu['id']; ?>, '<?php echo addslashes(s((string)$tu['name'])); ?>', this)"
                                                        style="display:flex;align-items:center;gap:8px;width:100%;text-align:left;padding:7px 12px;background:none;border:none;cursor:pointer;color:#0f172a;"
                                                        onmouseover="this.style.background='#f5f3ff'" onmouseout="this.style.background='none'">
                                                    <span style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#7c3aed;color:#fff;font-size:9px;font-weight:700;flex-shrink:0;"><?php echo mb_strtoupper(mb_substr((string)$tu['name'], 0, 1)); ?></span>
                                                    <span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo s((string)$tu['name']); ?></span>
                                                </button>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $p['id']])); ?>"
                                           hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'detail', 'id' => $p['id']])); ?>"
                                           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                           class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Ver ficha del prospecto" title="Ver ficha del prospecto">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                        </a>
                                        <?php echo gpc_timeline_button((int)$p['id']); ?>
                                        <button type="button"
                                                id="gpc-replied-btn-<?php echo (int)$p['id']; ?>"
                                                onclick="gpcOpenRepliedPopup(<?php echo (int)$p['id']; ?>)"
                                                data-ds-accent="neutral" aria-pressed="false"
                                                class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>"
                                                title="¿Ha respondido el prospecto?">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 17 4 12 9 7"/><path d="M20 18v-2a4 4 0 0 0-4-4H4"/></svg>
                                        </button>
                                        <a href="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new', 'id' => $p['id']])); ?>"
                                           hx-get="<?php echo s(gpc_url('gpc_prospects', ['mode' => 'new', 'id' => $p['id']])); ?>"
                                           hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                                           class="<?= s(ui_button_classes('secondary', 'sm', true)) ?>" aria-label="Editar prospecto" title="Editar prospecto">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                                        </a>
                                        <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_delete'])); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar este prospecto? Esta acción no se puede deshacer.">
                                            <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                            <button type="submit"
                                                    class="<?= s(ui_button_classes('danger', 'sm', true)) ?>" aria-label="Eliminar prospecto" title="Eliminar prospecto">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </article>
            <?php endforeach; ?>

            <!-- Barra contextual sticky -->
            <div x-show="selected.length > 0" x-cloak
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
                 class="fixed bottom-4 left-1/2 -translate-x-1/2 z-[150] bg-surface text-primary rounded-lg shadow-xl border border-secondary/20 px-4 py-3 flex flex-wrap items-center gap-3 max-w-4xl">
                <span class="text-[12px] font-bold">
                    <span x-text="selected.length"></span> prospectos seleccionados
                </span>
                <span class="h-4 w-px bg-secondary/20"></span>

                <form data-gpc-bulk-delete-form
                      hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'prospect_bulk'])); ?>"
                      hx-target="#main-content" hx-swap="innerHTML" class="contents">
                    <input type="hidden" name="op" value="delete">
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="ids[]" :value="id">
                    </template>
                    <button type="button" @click="deleteSelected($el.form)"
                            class="<?= s(ui_button_classes('danger', 'sm')) ?>">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Eliminar
                    </button>
                </form>

                <button type="button" @click="clear()" class="<?= s(ui_button_classes('ghost', 'sm')) ?> ml-auto">
                    Limpiar selección
                </button>
            </div>
        </section>
    <?php endif; ?>
</div>
<!-- Modal "¿Ha respondido?" (CorePines owns focus, Escape and lifecycle) -->
<div id="gpc-replied-popup" data-core-pines-modal-root="1" hidden aria-hidden="true" class="core-pines-modal">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="gpc-replied-title" tabindex="-1"
                 data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <h3 id="gpc-replied-title" class="core-pines-modal__title">¿Ha respondido el prospecto?</h3>
                    <p class="core-pines-modal__description">Registra el resultado del último contacto.</p>
                </div>
                <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">&times;</button>
            </header>
            <div class="core-pines-modal__body space-y-4">
                <div id="gpc-replied-step1">
                    <p class="text-sm text-secondary mb-4">Selecciona si el prospecto te ha respondido o no.</p>
                    <div class="flex gap-3">
                        <button id="gpc-replied-yes" type="button" onclick="gpcRepliedYes()" class="<?= s(ui_button_classes('primary', 'sm')) ?> flex-1">Sí, ha respondido</button>
                        <button type="button" onclick="gpcRepliedNo()" class="<?= s(ui_button_classes('danger', 'sm')) ?> flex-1">No ha respondido</button>
                    </div>
                </div>
                <div id="gpc-replied-step2" hidden>
                    <label for="gpc-replied-note" class="<?= s(ui_field_label_classes('sm')) ?>">¿Qué te ha dicho? <span class="text-secondary">(opcional)</span></label>
                    <textarea id="gpc-replied-note" rows="3" placeholder="Escribe lo que te respondió…"
                              class="<?= s(ui_field_classes('textarea', 'sm')) ?> resize-y"></textarea>
                    <p id="gpc-replied-err" role="alert" data-ds-accent="danger" class="text-xs text-danger min-h-4 mt-2" hidden></p>
                    <div class="core-pines-modal__footer px-0 pb-0">
                        <button type="button" data-core-pines-modal-close="1" class="<?= s(ui_button_classes('secondary', 'sm')) ?>">Cancelar</button>
                        <button type="button" id="gpc-replied-save-btn" onclick="gpcSubmitReplied()" class="<?= s(ui_button_classes('primary', 'sm')) ?>">Guardar</button>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
<script data-fragment-script="gestion-prospectos-clientes-prospects-1">
if (!window.nxConfirm) {
  var nxConfirmCancelClasses = <?php echo json_encode(ui_button_classes('secondary', 'sm')); ?>;
  var nxConfirmAcceptClasses = <?php echo json_encode(ui_button_classes('danger', 'sm')); ?>;
  // Confirmación accesible con promesa (sustituye a window.confirm): role=alertdialog, foco atrapado, Escape cancela, devuelve el foco.
  window.nxConfirm = function (msg, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var ov = document.createElement('div');
      ov.setAttribute('data-nx-confirm', '1');
      ov.className = 'fixed inset-0 z-[400] flex items-center justify-center bg-slate-900/50 p-4';
      ov.innerHTML = '<div role="alertdialog" aria-modal="true" aria-labelledby="nx-confirm-msg" class="w-full max-w-sm rounded-xl bg-white p-5 shadow-xl">'
        + '<p id="nx-confirm-msg" class="text-sm text-slate-800 whitespace-pre-line"></p>'
        + '<div class="mt-4 flex justify-end gap-2">'
        + '<button type="button" data-nx-cancel class="' + nxConfirmCancelClasses + '"></button>'
        + '<button type="button" data-nx-ok class="' + (opts.tone === 'danger' ? nxConfirmAcceptClasses : nxConfirmCancelClasses) + '"></button>'
        + '</div></div>';
      ov.querySelector('#nx-confirm-msg').textContent = String(msg);
      ov.querySelector('[data-nx-cancel]').textContent = opts.cancelLabel || 'Cancelar';
      ov.querySelector('[data-nx-ok]').textContent = opts.okLabel || 'Aceptar';
      var onKey = function (e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); return; }
        if (e.key === 'Tab') {
          var b = ov.querySelectorAll('button'); var f = b[0], l = b[b.length - 1];
          if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus(); }
          else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus(); }
        }
      };
      var done = function (ok) {
        ov.remove(); document.removeEventListener('keydown', onKey, true);
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
        resolve(ok);
      };
      ov.querySelector('[data-nx-cancel]').addEventListener('click', function () { done(false); });
      ov.querySelector('[data-nx-ok]').addEventListener('click', function () { done(true); });
      ov.addEventListener('click', function (e) { if (e.target === ov) done(false); });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(ov);
      ov.querySelector('[data-nx-ok]').focus();
    });
  };
}

(function(){
    var URL_REPLY = <?php echo json_encode(gpc_url('gpc_prospects', ['action' => 'prospect_reply'])); ?>;
    var _rId = 0;

    function showRepliedToast(msg, ok) {
        if (!window.CorePines || typeof window.CorePines.toast !== 'function') return;
        window.CorePines.toast({ type: ok === false ? 'error' : 'success', message: String(msg) });
    }
    function gpcApplyReplyBtn(btn, state) {
        if (!btn) return;
        if (state !== 'yes' && state !== 'no') return;
        var label = state === 'yes' ? 'Respondió' : 'No respondió';
        btn.setAttribute('data-ds-accent', state === 'yes' ? 'success' : 'danger');
        btn.setAttribute('aria-pressed', 'true');
        btn.title = label;
        btn.setAttribute('aria-label', label);
    }
    function gpcSetReplyState(id, state) {
        try { localStorage.setItem('gpcReplied_' + id, state); } catch(e){}
        gpcApplyReplyBtn(document.getElementById('gpc-replied-btn-' + id), state);
    }
    function gpcApplyStoredReplyStates() {
        try {
            document.querySelectorAll('[id^="gpc-replied-btn-"]').forEach(function(btn) {
                var id = btn.id.replace('gpc-replied-btn-', '');
                var state = localStorage.getItem('gpcReplied_' + id);
                if (state) gpcApplyReplyBtn(btn, state);
            });
        } catch(e) {}
    }
    window.gpcOpenRepliedPopup = function(id) {
        _rId = id;
        var s1 = document.getElementById('gpc-replied-step1');
        var s2 = document.getElementById('gpc-replied-step2');
        var note = document.getElementById('gpc-replied-note');
        var err = document.getElementById('gpc-replied-err');
        var pop = document.getElementById('gpc-replied-popup');
        if (s1) s1.style.display = 'block';
        if (s2) s2.hidden = true;
        if (note) note.value = '';
        if (err) { err.textContent = ''; err.hidden = true; }
        if (s1) s1.hidden = false;
        if (pop && window.CorePines) window.CorePines.openModal(pop, { initialFocus: '#gpc-replied-yes' });
    };
    window.gpcCloseRepliedPopup = function() {
        var p = document.getElementById('gpc-replied-popup');
        if (p && window.CorePines) window.CorePines.closeModal(p);
    };
    window.gpcRepliedYes = function() {
        var s1 = document.getElementById('gpc-replied-step1');
        var s2 = document.getElementById('gpc-replied-step2');
        if (s1) s1.hidden = true;
        if (s2) s2.hidden = false;
        setTimeout(function(){ var n = document.getElementById('gpc-replied-note'); if (n) n.focus(); }, 40);
    };
    window.gpcRepliedNo = function() {
        gpcCloseRepliedPopup();
        var fd = new FormData();
        fd.append('id', _rId);
        fd.append('note', 'No ha respondido');
        var savedId = _rId;
        fetch(URL_REPLY, { method: 'POST', body: fd })
            .then(function(r){ return r.text(); })
            .then(function(raw) {
                try {
                    var data = JSON.parse(raw);
                    if (data && data.ok) gpcSetReplyState(savedId, 'no');
                    showRepliedToast(data && data.ok ? 'Sin respuesta registrada.' : (data.error || 'Error'), data && data.ok);
                } catch(e) {
                    gpcSetReplyState(savedId, 'no');
                    showRepliedToast('Sin respuesta registrada.', true);
                }
            })
            .catch(function(){ showRepliedToast('Error de conexión.', false); });
    };
    window.gpcSubmitReplied = function() {
        var noteEl = document.getElementById('gpc-replied-note');
        var btn    = document.getElementById('gpc-replied-save-btn');
        var note   = noteEl ? noteEl.value.trim() : '';
        if (btn) { btn.textContent = 'Guardando…'; btn.disabled = true; }
        var fd = new FormData();
        fd.append('id', _rId);
        fd.append('note', note || 'Ha respondido');
        var savedId = _rId;
        fetch(URL_REPLY, { method: 'POST', body: fd })
            .then(function(r){ return r.text(); })
            .then(function(raw) {
                try {
                    var data = JSON.parse(raw);
                    if (btn) { btn.textContent = 'Guardar'; btn.disabled = false; }
                    if (data && data.ok) {
                        gpcSetReplyState(savedId, 'yes');
                        gpcCloseRepliedPopup();
                        showRepliedToast(data.message || 'Respuesta registrada.');
                    } else {
                        var errEl = document.getElementById('gpc-replied-err');
                        if (errEl) { errEl.textContent = (data && data.error) ? data.error : 'Error al guardar.'; errEl.hidden = false; }
                    }
                } catch(e) {
                    if (btn) { btn.textContent = 'Guardar'; btn.disabled = false; }
                    gpcSetReplyState(savedId, 'yes');
                    gpcCloseRepliedPopup();
                    showRepliedToast('Respuesta registrada.');
                }
            })
            .catch(function(e) {
                if (btn) { btn.textContent = 'Guardar'; btn.disabled = false; }
                var errEl = document.getElementById('gpc-replied-err');
                if (errEl) { errEl.textContent = 'Error de conexión. Intenta de nuevo.'; errEl.hidden = false; }
                console.error('gpcSubmitReplied error:', e);
            });
    };
    gpcApplyStoredReplyStates();
})();
</script>
<script data-fragment-script="gpc-assign-team">
(function () {
    if (window.gpcAssignToTeamMember) return;

    var ACTION_URL = <?php echo json_encode(gpc_url('gpc_prospects', ['action' => 'assignment_add'])); ?>;

    window.gpcAssignToTeamMember = function (prospectId, userId, userName, btnEl) {
        // Feedback visual inmediato: spinner en el botón pulsado
        var origText = btnEl.innerHTML;
        btnEl.innerHTML = '<svg class="animate-spin" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>';
        btnEl.disabled = true;

        var fd = new FormData();
        fd.append('prospect_id', prospectId);
        fd.append('user_id', userId);
        fd.append('role', 'collaborator');

        fetch(ACTION_URL, {
            method: 'POST',
            body: fd,
            headers: { 'HX-Request': 'true' }
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d && d.ok) {
                btnEl.textContent = '✓ ' + userName;
                gpcShowAssignToast(d.message || ('✅ Asignado a ' + userName));
                setTimeout(function () {
                    // Cerrar el dropdown Alpine
                    var dropdown = btnEl.closest('[x-data]');
                    if (dropdown && dropdown.__x) {
                        dropdown.__x.$data.openAssign = false;
                    } else if (dropdown) {
                        // Fallback: ocultar directamente el panel
                        var panel = dropdown.querySelector('[x-show="openAssign"]');
                        if (panel) panel.style.display = 'none';
                    }
                    btnEl.innerHTML = origText;
                    btnEl.disabled = false;
                }, 1500);
            } else {
                btnEl.innerHTML = origText;
                btnEl.disabled = false;
                if (window.CorePines && typeof window.CorePines.toast === 'function') {
                    window.CorePines.toast({ type: 'error', message: String(d && d.error ? d.error : 'No se pudo asignar el prospecto.') });
                }
            }
        })
        .catch(function () {
            btnEl.innerHTML = origText;
            btnEl.disabled = false;
            if (window.CorePines && typeof window.CorePines.toast === 'function') {
                window.CorePines.toast({ type: 'error', message: 'Error de red al asignar. Inténtalo de nuevo.' });
            }
        });
    };

    // Toast de confirmación no intrusivo
    window.gpcShowAssignToast = function (msg) {
        if (window.CorePines && typeof window.CorePines.toast === 'function') {
            window.CorePines.toast({ type: 'success', message: String(msg) });
        }
    };
})();
</script>
<?php echo gpc_render_timeline_drawer(); ?>
<?php echo gpc_enter_to_next_script(); ?>
<?php echo gpc_quick_contact_script(); ?>
