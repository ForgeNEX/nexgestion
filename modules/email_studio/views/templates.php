<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../includes/guide.php';

// Filters from GET
$filterCategory = trim((string)($_GET['cat'] ?? ''));
$filterMode     = trim((string)($_GET['mode'] ?? ''));
$filterSort     = trim((string)($_GET['sort'] ?? 'desc'));
$search         = trim((string)($_GET['q'] ?? ''));

$validCategories = ['newsletter', 'promocion', 'bienvenida', 'evento', 'otro'];
$validModes      = ['brand', 'url', 'image'];
if (!in_array($filterCategory, $validCategories)) $filterCategory = '';
if (!in_array($filterMode, $validModes))          $filterMode     = '';
$filterSort = ($filterSort === 'asc') ? 'asc' : 'desc';

// Load templates
$templates = [];
$total     = 0;
try {
    $where  = ['1=1'];
    $params = [];

    if ($filterCategory !== '') { $where[] = 't.category = :cat';  $params[':cat']  = $filterCategory; }
    if ($filterMode !== '')      { $where[] = 't.creation_mode = :mode'; $params[':mode'] = $filterMode; }
    if ($search !== '') {
        $where[]       = '(t.name LIKE :q OR t.brand_name LIKE :q2 OR t.subject_line LIKE :q3)';
        $params[':q']  = '%' . $search . '%';
        $params[':q2'] = '%' . $search . '%';
        $params[':q3'] = '%' . $search . '%';
    }

    $orderDir  = strtoupper($filterSort) === 'ASC' ? 'ASC' : 'DESC';
    $whereStr  = implode(' AND ', $where);
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM es_templates t WHERE $whereStr");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT t.id, t.name, t.category, t.creation_mode, t.brand_name, t.subject_line, t.colors_json, t.created_at, t.updated_at
                            FROM es_templates t WHERE $whereStr ORDER BY t.created_at $orderDir LIMIT 100");
    $stmt->execute($params);
    $templates = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $templates = [];
}

// Category labels
$categoryLabels = [
    'newsletter' => 'Newsletter', 'promocion' => 'Promoción',
    'bienvenida' => 'Bienvenida', 'evento' => 'Evento', 'otro' => 'Otro',
];
$categoryColors = [
    'newsletter' => 'bg-blue-500/10 text-blue-600',
    'promocion'  => 'bg-red-500/10 text-red-600',
    'bienvenida' => 'bg-emerald-500/10 text-emerald-600',
    'evento'     => 'bg-purple-500/10 text-purple-600',
    'otro'       => 'bg-secondary/10 text-secondary',
];
$modeLabels  = ['brand' => 'Marca', 'url' => 'URL', 'image' => 'Imagen'];
$modeIcons   = ['brand' => 'palette', 'url' => 'globe', 'image' => 'scan-eye'];
$modeColors  = ['brand' => 'text-tertiary bg-tertiary/10', 'url' => 'text-blue-500 bg-blue-500/10', 'image' => 'text-emerald-500 bg-emerald-500/10'];

// Flash
$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
?>
<!-- hx-history="false": las miniaturas con HTML/base64 revientan la cuota de localStorage del snapshot de HTMX (htmx:historyCacheError) -->
<div id="es-templates-root" x-data="esTemplates()" hx-history="false" class="flex flex-col min-h-full" style="min-height:calc(100vh - 64px);">

  <!-- ═══════════ HEADER ═══════════ -->
  <div class="flex items-center justify-between px-6 py-4 border-b border-secondary/10 bg-surface shrink-0">
    <div class="flex items-center gap-3">
      <a href="#" hx-get="router.php?view=email_studio_panel" hx-target="#main-content"
         class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-secondary/20 text-secondary hover:border-tertiary/30 hover:text-tertiary transition-colors">
        <i data-core-icon="arrow-left" class="w-4 h-4"></i>
      </a>
      <div class="flex items-center gap-2.5">
        <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-tertiary/10 text-tertiary">
          <i data-core-icon="layout-grid" class="w-5 h-5"></i>
        </span>
        <div>
          <p class="label-mono text-[10px] text-secondary uppercase tracking-widest">Email Studio</p>
          <h1 class="text-xl font-display font-bold text-primary leading-tight">Plantillas guardadas</h1>
        </div>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <a href="#" hx-get="router.php?view=email_studio_panel" hx-target="#main-content" data-motion-pop="1"
         class="flex items-center gap-2 px-4 py-2 rounded-xl bg-tertiary text-white label-mono text-[10px] hover:bg-tertiary/90 transition-colors">
        <i data-core-icon="plus" class="w-3.5 h-3.5"></i>
        Nuevo email
      </a>
      <?= es_guide_button('templates') ?>
    </div>
  </div>

  <!-- ═══════════ FLASH ═══════════ -->
  <?php if ($flash && ($flash['ok'] ?? false)): ?>
    <div class="mx-6 mt-4 bg-emerald-500/10 border border-emerald-500/30 rounded-lg px-4 py-3 label-mono text-[10px] text-emerald-700 flex items-center gap-2">
      <i data-core-icon="check-circle" class="w-4 h-4"></i>
      <?php echo htmlspecialchars((string)($flash['message'] ?? 'Operación completada')); ?>
    </div>
  <?php elseif ($flash && ($flash['error'] ?? '') !== ''): ?>
    <div class="mx-6 mt-4 bg-red-500/10 border border-red-500/30 rounded-lg px-4 py-3 label-mono text-[10px] text-red-700 flex items-center gap-2">
      <i data-core-icon="alert-circle" class="w-4 h-4"></i>
      <?php echo htmlspecialchars((string)($flash['error'] ?? 'Error')); ?>
    </div>
  <?php endif; ?>

  <!-- ═══════════ FILTERS BAR ═══════════ -->
  <?php $hasActiveFilters = $filterCategory !== '' || $filterMode !== '' || $filterSort === 'asc'; ?>
  <div id="es-guide-filtros" x-data="{ open: <?php echo $hasActiveFilters ? 'true' : 'false'; ?> }" class="border-b border-secondary/10 bg-surface/50 shrink-0">

    <!-- Fila siempre visible: búsqueda + toggle -->
    <div class="px-6 py-3 flex items-center gap-3">
      <div class="relative flex-1 min-w-[200px] max-w-xs">
        <i data-core-icon="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-secondary pointer-events-none"></i>
        <form method="GET" id="filter-form">
          <input type="text" name="q" value="<?php echo htmlspecialchars($search); ?>"
                 placeholder="Buscar plantillas..."
                 class="<?= htmlspecialchars(ui_field_classes('text', 'md'), ENT_QUOTES) ?> pl-10 pr-3"
                 @keydown.enter.prevent="document.getElementById('filter-form').submit()">
          <input type="hidden" name="cat"  value="<?php echo htmlspecialchars($filterCategory); ?>">
          <input type="hidden" name="mode" value="<?php echo htmlspecialchars($filterMode); ?>">
          <input type="hidden" name="sort" value="<?php echo htmlspecialchars($filterSort); ?>">
        </form>
      </div>

      <!-- Botón toggle filtros -->
      <button @click="open = !open"
              class="flex items-center gap-1.5 px-3 py-2 rounded-lg border transition-colors label-mono text-[10px] uppercase tracking-widest"
              :class="open ? 'bg-tertiary/10 border-tertiary/30 text-tertiary' : 'bg-surface border-secondary/20 text-secondary hover:border-secondary/40'">
        <i data-core-icon="sliders-horizontal" class="w-3.5 h-3.5"></i>
        Filtros
        <?php if ($hasActiveFilters): ?>
          <span class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-tertiary text-white text-[9px] font-bold"><?php echo (int)($filterCategory !== '') + (int)($filterMode !== '') + (int)($filterSort === 'asc'); ?></span>
        <?php endif; ?>
        <i data-core-icon="chevron-down" class="w-3 h-3 transition-transform duration-200" :class="open ? 'rotate-180' : ''"></i>
      </button>
    </div>

    <!-- Filtros colapsables -->
    <div x-show="open" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 -translate-y-1"
         class="px-6 pb-3 flex flex-wrap items-center gap-3 border-t border-secondary/10">

      <!-- Category filter -->
      <div class="flex items-center gap-1.5 flex-wrap pt-3">
        <span class="label-mono text-[10px] text-secondary">Categoría:</span>
        <a href="?q=<?php echo urlencode($search); ?>&mode=<?php echo urlencode($filterMode); ?>&sort=<?php echo urlencode($filterSort); ?>"
           hx-get="router.php?view=email_studio_templates&q=<?php echo urlencode($search); ?>&mode=<?php echo urlencode($filterMode); ?>&sort=<?php echo urlencode($filterSort); ?>"
           hx-target="#main-content" <?php echo ui_selected_attribute($filterCategory === '', 'current'); ?>
           class="<?= s(ui_selectable_classes('chip')) ?> px-2.5 py-1 rounded-lg label-mono text-[10px]">
          Todas
        </a>
        <?php foreach ($categoryLabels as $key => $label): ?>
          <a href="?cat=<?php echo urlencode($key); ?>&q=<?php echo urlencode($search); ?>&mode=<?php echo urlencode($filterMode); ?>&sort=<?php echo urlencode($filterSort); ?>"
             hx-get="router.php?view=email_studio_templates&cat=<?php echo urlencode($key); ?>&q=<?php echo urlencode($search); ?>&mode=<?php echo urlencode($filterMode); ?>&sort=<?php echo urlencode($filterSort); ?>"
             hx-target="#main-content" <?php echo ui_selected_attribute($filterCategory === $key, 'current'); ?>
             class="<?= s(ui_selectable_classes('chip')) ?> px-2.5 py-1 rounded-lg label-mono text-[10px]">
            <?php echo htmlspecialchars($label); ?>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- Mode filter -->
      <div class="flex items-center gap-1.5 pt-3">
        <span class="label-mono text-[10px] text-secondary">Modo:</span>
        <a hx-get="router.php?view=email_studio_templates&q=<?php echo urlencode($search); ?>&cat=<?php echo urlencode($filterCategory); ?>&sort=<?php echo urlencode($filterSort); ?>"
           hx-target="#main-content" <?php echo ui_selected_attribute($filterMode === '', 'current'); ?>
           class="<?= s(ui_selectable_classes('chip')) ?> px-2.5 py-1 rounded-lg label-mono text-[10px]">
          Todos
        </a>
        <?php foreach ($modeLabels as $key => $label): ?>
          <a hx-get="router.php?view=email_studio_templates&mode=<?php echo urlencode($key); ?>&cat=<?php echo urlencode($filterCategory); ?>&q=<?php echo urlencode($search); ?>&sort=<?php echo urlencode($filterSort); ?>"
             hx-target="#main-content" <?php echo ui_selected_attribute($filterMode === $key, 'current'); ?>
             class="<?= s(ui_selectable_classes('chip')) ?> px-2.5 py-1 rounded-lg label-mono text-[10px]">
            <?php echo htmlspecialchars($label); ?>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- Sort -->
      <div class="ml-auto flex items-center gap-1.5 pt-3">
        <span class="label-mono text-[10px] text-secondary">Orden:</span>
        <a hx-get="router.php?view=email_studio_templates&sort=desc&cat=<?php echo urlencode($filterCategory); ?>&mode=<?php echo urlencode($filterMode); ?>&q=<?php echo urlencode($search); ?>"
           hx-target="#main-content" <?php echo ui_selected_attribute($filterSort !== 'asc', 'current'); ?>
           class="<?= s(ui_selectable_classes('chip')) ?> px-2.5 py-1 rounded-lg label-mono text-[10px]">
          Más recientes
        </a>
        <a hx-get="router.php?view=email_studio_templates&sort=asc&cat=<?php echo urlencode($filterCategory); ?>&mode=<?php echo urlencode($filterMode); ?>&q=<?php echo urlencode($search); ?>"
           hx-target="#main-content" <?php echo ui_selected_attribute($filterSort === 'asc', 'current'); ?>
           class="<?= s(ui_selectable_classes('chip')) ?> px-2.5 py-1 rounded-lg label-mono text-[10px]">
          Más antiguas
        </a>
      </div>
    </div>

  </div>

  <!-- ═══════════ STATS ROW ═══════════ -->
  <div class="px-6 py-3 flex items-center gap-4 border-b border-secondary/10 shrink-0">
    <p class="label-mono text-[10px] text-secondary">
      <span class="text-primary font-bold"><?php echo $total; ?></span>
      plantilla<?php echo $total !== 1 ? 's' : ''; ?>
      <?php if ($filterCategory || $filterMode || $search): ?>
        <span class="text-secondary/70">· filtradas</span>
      <?php endif; ?>
    </p>
  </div>

  <!-- ═══════════ CONTENT ═══════════ -->
  <div class="flex-1 overflow-y-auto px-6 py-6">

    <?php if (empty($templates)): ?>
      <!-- Empty state -->
      <div class="flex flex-col items-center justify-center py-20 gap-5 text-center">
        <div class="h-20 w-20 rounded-2xl bg-tertiary/10 flex items-center justify-center text-tertiary">
          <i data-core-icon="mail" class="w-10 h-10"></i>
        </div>
        <div>
          <h3 class="font-display font-bold text-primary text-xl mb-2">
            <?php echo ($search || $filterCategory || $filterMode) ? 'Sin resultados' : 'Aún no tienes plantillas'; ?>
          </h3>
          <p class="text-secondary text-sm leading-relaxed max-w-sm">
            <?php echo ($search || $filterCategory || $filterMode)
              ? 'Prueba con otros filtros de búsqueda o elimina los filtros activos.'
              : 'Crea tu primer email con IA y guárdalo para usarlo cuando quieras.'; ?>
          </p>
        </div>
        <a href="#" hx-get="router.php?view=email_studio_panel" hx-target="#main-content"
           class="px-6 py-3 rounded-xl bg-tertiary text-white label-mono text-[10px] hover:bg-tertiary/90 transition-colors flex items-center gap-2">
          <i data-core-icon="plus" class="w-4 h-4"></i>
          Crear primer email
        </a>
      </div>

    <?php else: ?>
      <!-- Template grid -->
      <div id="es-guide-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5" data-auto-animate="1">
        <?php foreach ($templates as $t):
          $tid       = (int)$t['id'];
          $tName     = htmlspecialchars((string)($t['name'] ?? ''), ENT_QUOTES);
          $tCat      = (string)($t['category'] ?? 'otro');
          $tMode     = (string)($t['creation_mode'] ?? 'brand');
          $tBrand    = htmlspecialchars((string)($t['brand_name'] ?? ''), ENT_QUOTES);
          $tSubject  = htmlspecialchars((string)($t['subject_line'] ?? ''), ENT_QUOTES);
          $tDate     = (string)($t['created_at'] ?? '');
          $tDateFmt  = $tDate ? date('d/m/Y', strtotime($tDate)) : '—';
          $tColors   = json_decode($t['colors_json'] ?? '[]', true) ?: [['hex' => '#2563eb'], ['hex' => '#0f172a']];
          $catLabel  = $categoryLabels[$tCat]  ?? 'Otro';
          $catColor  = $categoryColors[$tCat]  ?? 'bg-secondary/10 text-secondary';
          $modeLabel = $modeLabels[$tMode]     ?? 'Marca';
          $modeIcon  = $modeIcons[$tMode]      ?? 'palette';
          $modeColor = $modeColors[$tMode]     ?? 'text-tertiary bg-tertiary/10';
        ?>
        <div data-tpl-id="<?php echo $tid; ?>" class="bg-surface border border-secondary/10 rounded-2xl overflow-hidden flex flex-col group hover:border-tertiary/30 hover:shadow-lg transition-all duration-200">

          <!-- Template visual preview (iframe lazy) -->
          <div class="es-tpl-preview relative overflow-hidden border-b border-secondary/10"
               style="height:180px; background:#f8fafc;"
               data-preview-id="<?php echo $tid; ?>">
            <!-- Skeleton mientras carga -->
            <div class="es-preview-skeleton absolute inset-0 pointer-events-none">
              <!-- Franja de colores de marca -->
              <div class="absolute top-0 left-0 right-0 flex" style="height:3px;">
                <?php foreach (array_slice($tColors, 0, 4) as $col): ?>
                  <div class="flex-1 h-full" style="background:<?php echo htmlspecialchars((string)($col['hex'] ?? '#2563eb')); ?>;"></div>
                <?php endforeach; ?>
              </div>
              <!-- Bloques skeleton animados -->
              <div class="absolute inset-0 pt-3 px-3 flex flex-col gap-2">
                <div class="rounded-md h-10" style="background:<?php echo htmlspecialchars((string)($tColors[0]['hex'] ?? '#2563eb')); ?>22;animation:pulse 1.5s ease-in-out infinite;"></div>
                <div class="rounded-md flex-1" style="background:#e2e8f0;animation:pulse 1.5s ease-in-out infinite 0.2s;"></div>
              </div>
            </div>
            <!-- Hover overlay con acceso rápido (z-index alto para quedar sobre el iframe) -->
            <div class="absolute inset-0 bg-black/50 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-2" style="z-index:10;">
              <a href="#" hx-get="router.php?view=email_studio_panel&edit_id=<?php echo $tid; ?>" hx-target="#main-content"
                 class="px-3 py-1.5 rounded-lg bg-white text-primary label-mono text-[10px] hover:bg-tertiary hover:text-white transition-colors flex items-center gap-1.5">
                <i data-core-icon="edit-3" class="w-3.5 h-3.5"></i> Editar
              </a>
            </div>
          </div>

          <!-- Card content -->
          <div class="p-4 flex flex-col gap-3 flex-1">
            <!-- Name & badges -->
            <div>
              <h3 class="font-display font-bold text-primary text-sm leading-snug line-clamp-2 mb-2"><?php echo $tName; ?></h3>
              <div class="flex flex-wrap gap-1.5">
                <span class="px-2 py-0.5 rounded-full label-mono text-[9px] <?php echo $catColor; ?>"><?php echo $catLabel; ?></span>
                <span class="px-2 py-0.5 rounded-full label-mono text-[9px] <?php echo $modeColor; ?> inline-flex items-center gap-1">
                  <i data-core-icon="<?php echo $modeIcon; ?>" class="w-2.5 h-2.5"></i>
                  <?php echo $modeLabel; ?>
                </span>
              </div>
            </div>

            <!-- Meta -->
            <?php if ($tBrand || $tSubject): ?>
            <div class="space-y-0.5">
              <?php if ($tBrand): ?><p class="label-mono text-[9px] text-secondary truncate"><span class="text-primary/60">Marca:</span> <?php echo $tBrand; ?></p><?php endif; ?>
              <?php if ($tSubject): ?><p class="label-mono text-[9px] text-secondary truncate"><span class="text-primary/60">Asunto:</span> <?php echo $tSubject; ?></p><?php endif; ?>
            </div>
            <?php endif; ?>

            <p class="label-mono text-[9px] text-secondary mt-auto"><?php echo $tDateFmt; ?></p>

            <!-- Action buttons -->
            <div class="es-guide-card-acciones flex flex-wrap gap-1.5 pt-1 border-t border-secondary/10">
              <!-- Edit -->
              <a href="#" hx-get="router.php?view=email_studio_panel&edit_id=<?php echo $tid; ?>" hx-target="#main-content"
                 class="flex-1 py-1.5 rounded-lg bg-tertiary/10 text-tertiary label-mono text-[9px] hover:bg-tertiary hover:text-white transition-colors flex items-center justify-center gap-1">
                <i data-core-icon="edit-3" class="w-3 h-3"></i> Editar
              </a>

              <!-- Duplicate -->
              <button @click="duplicate(<?php echo $tid; ?>)"
                      class="py-1.5 px-2 rounded-lg border border-secondary/20 text-secondary label-mono text-[9px] hover:border-secondary/40 hover:text-primary transition-colors flex items-center gap-1">
                <i data-core-icon="copy" class="w-3 h-3"></i> Duplicar
              </button>

              <!-- Download HTML -->
              <button @click="downloadTplHtml(<?php echo $tid; ?>, '<?php echo addslashes($tName); ?>')"
                      class="py-1.5 px-2 rounded-lg border border-secondary/20 text-secondary label-mono text-[9px] hover:border-secondary/40 hover:text-primary transition-colors flex items-center gap-1">
                <i data-core-icon="download" class="w-3 h-3"></i> HTML
              </button>

              <!-- Delete -->
              <button @click="confirmDelete(<?php echo $tid; ?>, '<?php echo addslashes($tName); ?>')"
                      class="py-1.5 px-2 rounded-lg border border-red-500/20 text-red-500/70 label-mono text-[9px] hover:border-red-500/40 hover:text-red-600 transition-colors flex items-center gap-1">
                <i data-core-icon="trash-2" class="w-3 h-3"></i>
              </button>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ═══════════ MODAL: CONFIRM DELETE ═══════════ -->
  <div x-show="showDeleteModal" x-transition.opacity class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
    <div @click.stop x-transition.scale class="bg-surface rounded-2xl shadow-2xl w-full max-w-sm p-6 space-y-4">
      <div class="flex items-center gap-3">
        <span class="h-10 w-10 rounded-xl bg-red-500/10 text-red-500 flex items-center justify-center shrink-0">
          <i data-core-icon="trash-2" class="w-5 h-5"></i>
        </span>
        <h3 class="font-display font-bold text-primary">¿Eliminar plantilla?</h3>
      </div>
      <p class="text-secondary text-sm">
        Se eliminará permanentemente la plantilla "<strong x-text="deleteTargetName" class="text-primary"></strong>". Esta acción no se puede deshacer.
      </p>
      <div class="flex gap-3 pt-2">
        <button @click="showDeleteModal = false"
                class="flex-1 py-2.5 rounded-xl border border-secondary/20 label-mono text-[10px] text-secondary hover:border-secondary/40 transition-colors">
          Cancelar
        </button>
        <button @click="deleteTemplate()"
                class="flex-1 py-2.5 rounded-xl bg-red-500 text-white label-mono text-[10px] hover:bg-red-600 transition-colors flex items-center justify-center gap-1.5">
          <i data-core-icon="trash-2" class="w-3.5 h-3.5"></i>
          Eliminar
        </button>
      </div>
    </div>
  </div>

  <!-- ═══════════ TOAST ═══════════ -->
  <div x-show="toast.visible" x-transition.opacity
       class="fixed bottom-6 right-6 z-50 px-5 py-3 rounded-xl shadow-xl label-mono text-[10px] flex items-center gap-2"
       :class="toast.ok ? 'bg-emerald-500 text-white' : 'bg-red-500 text-white'">
    <i data-core-icon="check-circle" x-show="toast.ok" class="w-4 h-4"></i>
    <i data-core-icon="alert-circle" x-show="!toast.ok" class="w-4 h-4"></i>
    <span x-text="toast.message"></span>
  </div>

</div><!-- /root -->

<script data-fragment-script="es-templates">
(() => {
  const factory = () => ({
    showDeleteModal: false,
    deleteTargetId:   null,
    deleteTargetName: '',
    toast: { visible: false, ok: true, message: '' },
    _toastTimer: null,

    confirmDelete(id, name) {
      this.deleteTargetId   = id;
      this.deleteTargetName = name;
      this.showDeleteModal  = true;
    },

    async deleteTemplate() {
      if (!this.deleteTargetId) return;
      const fd = new FormData();
      fd.append('id', this.deleteTargetId);
      try {
        const resp = await fetch('router.php?view=email_studio_templates&action=delete_template&ajax=1', {method: 'POST', body: fd, headers: {Accept: 'application/json'}});
        const data = await resp.json();
        if (data.ok) {
          this.showDeleteModal = false;
          this.showToast(true, 'Plantilla eliminada');
          // Remove card from DOM
          const card = document.querySelector(`[data-tpl-id="${this.deleteTargetId}"]`);
          if (card) card.remove();
          // Reload the view for fresh count
          setTimeout(() => {
            if (window.htmx) htmx.ajax('GET', 'router.php?view=email_studio_templates', {target:'#main-content'});
          }, 1200);
        } else {
          this.showToast(false, data.error || 'No se pudo eliminar');
        }
      } catch(e) {
        this.showToast(false, 'Error de conexión');
      }
      this.showDeleteModal = false;
    },

    async duplicate(id) {
      const fd = new FormData();
      fd.append('id', id);
      try {
        const resp = await fetch('router.php?view=email_studio_templates&action=duplicate_template&ajax=1', {method: 'POST', body: fd, headers: {Accept: 'application/json'}});
        const data = await resp.json();
        if (data.ok) {
          this.showToast(true, 'Plantilla duplicada correctamente');
          setTimeout(() => {
            if (window.htmx) htmx.ajax('GET', 'router.php?view=email_studio_templates', {target:'#main-content'});
          }, 1000);
        } else {
          this.showToast(false, data.error || 'No se pudo duplicar');
        }
      } catch(e) {
        this.showToast(false, 'Error de conexión');
      }
    },

    async downloadTplHtml(id, name) {
      try {
        const resp = await fetch(`router.php?view=email_studio_panel&action=get_template&id=${id}&ajax=1`, {headers: {Accept: 'application/json'}});
        const data = await resp.json();
        if (data.ok && data.template) {
          const html  = data.template.html_content;
          const blob  = new Blob([html], {type: 'text/html;charset=utf-8'});
          const url   = URL.createObjectURL(blob);
          const a     = document.createElement('a');
          const date  = new Date().toISOString().slice(0, 10);
          const safeName = name.toLowerCase().replace(/\s+/g, '_').replace(/[^a-z0-9_]/g, '') || 'email';
          a.href = url;
          a.download = `email_${safeName}_${date}.html`;
          a.click();
          URL.revokeObjectURL(url);
        }
      } catch(e) {
        this.showToast(false, 'Error al descargar');
      }
    },

    showToast(ok, message) {
      this.toast = { visible: true, ok, message };
      clearTimeout(this._toastTimer);
      this._toastTimer = setTimeout(() => { this.toast.visible = false; }, 3500);
    },

    init() {
      if (window.CoreIcons) window.CoreIcons.mount(document.getElementById('es-templates-root'));
      this.$nextTick(() => this.initPreviews());
    },

    initPreviews() {
      const containers = document.querySelectorAll('.es-tpl-preview[data-preview-id]');
      if (!containers.length) return;

      const loaded = new Set();

      const loadPreview = async (container) => {
        const id = container.dataset.previewId;
        if (loaded.has(id)) return;
        loaded.add(id);

        try {
          const resp = await fetch(
            `router.php?view=email_studio_panel&action=get_template&id=${id}&ajax=1`,
            { headers: { Accept: 'application/json' } }
          );
          const data = await resp.json();
          if (!data.ok || !data.template || !data.template.html_content) return;

          const html = data.template.html_content;

          // Wrapper que contiene el iframe escalado
          const wrapper = document.createElement('div');
          wrapper.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%;overflow:hidden;pointer-events:none;z-index:1;';

          const iframe = document.createElement('iframe');
          iframe.setAttribute('sandbox', 'allow-same-origin');
          iframe.scrolling = 'no';
          iframe.style.cssText = 'position:absolute;top:0;left:0;width:600px;height:520px;border:0;transform-origin:top left;pointer-events:none;';

          // Escalar para que el email de 600px de ancho quepa en el contenedor
          const scale = Math.min((container.offsetWidth || 240) / 600, 1);
          iframe.style.transform = `scale(${scale})`;

          wrapper.appendChild(iframe);
          // Insertar ANTES del overlay de hover (último hijo)
          container.insertBefore(wrapper, container.lastElementChild);

          iframe.addEventListener('load', () => {
            const skeleton = container.querySelector('.es-preview-skeleton');
            if (skeleton) skeleton.style.display = 'none';
          }, { once: true });

          iframe.srcdoc = html;
        } catch (_) {
          // Mantener skeleton si falla la carga
        }
      };

      if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
          entries.forEach(entry => {
            if (entry.isIntersecting) {
              loadPreview(entry.target);
              observer.unobserve(entry.target);
            }
          });
        }, { rootMargin: '120px' });
        containers.forEach(c => observer.observe(c));
      } else {
        // Fallback sin IntersectionObserver
        containers.forEach(c => loadPreview(c));
      }
    },
  });

  window.esTemplates = factory;

  const register = () => {
    if (!window.Alpine) return;
    if (window.__esTemplatesReady) return;
    window.__esTemplatesReady = true;
    window.Alpine.data('esTemplates', factory);
  };

  if (window.Alpine) register();
  else document.addEventListener('alpine:init', register, { once: true });
})();
</script>
<script data-fragment-script="es-guide-steps-templates">
window.esGuideSteps = window.esGuideSteps || {};
window.esGuideSteps.templates = [
  { sel: null, title: 'Plantillas guardadas', text: 'Galería de todos los emails que has guardado desde el editor de Email Studio: reutilízalos, duplícalos o descárgalos en HTML cuando quieras.' },
  { sel: '#es-guide-filtros', title: 'Buscar y filtrar', text: 'Busca por nombre, marca o asunto, y filtra por categoría (newsletter, promoción, bienvenida, evento, otro) o por el modo con el que se creó (Marca, URL o Imagen). El orden puede ser de más recientes a más antiguas o al revés.' },
  { sel: '.es-tpl-preview', title: 'Vista previa en vivo', text: 'Cada tarjeta muestra una miniatura real del email (se carga solo al hacer scroll hasta ella, para no ralentizar la galería). Pasa el ratón por encima para ver el acceso rápido a Editar.' },
  { sel: '.es-guide-card-acciones', title: 'Acciones de la plantilla', text: '«Editar» abre el email en el editor visual para seguir modificándolo. «Duplicar» crea una copia independiente. «HTML» descarga el código completo listo para usar en tu proveedor de email. El icono de la papelera elimina la plantilla de forma permanente (pide confirmación).' },
  { sel: '#es-guide-grid', title: 'Crear el primer email', text: 'Si aún no tienes plantillas, esta zona muestra un acceso directo para crear tu primer email con IA. Una vez lo guardes, aparecerá aquí como una tarjeta más.' }
];
</script>
<?= es_guide_engine_js() ?>
