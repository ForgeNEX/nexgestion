<?php
/**
 * Core Intranet - tablon de noticias
 */

$intranet_can_view = isset($gestor_modulos) && $gestor_modulos->tienePermiso('crm_core', 'intranet.ver', $current_group_id ?? null);
$intranet_can_create = isset($gestor_modulos) && $gestor_modulos->tienePermiso('crm_core', 'intranet.crear', $current_group_id ?? null);
$intranet_can_edit = isset($gestor_modulos) && $gestor_modulos->tienePermiso('crm_core', 'intranet.editar', $current_group_id ?? null);
$intranet_can_delete = isset($gestor_modulos) && $gestor_modulos->tienePermiso('crm_core', 'intranet.eliminar', $current_group_id ?? null);
$intranet_can_publish = isset($gestor_modulos) && $gestor_modulos->tienePermiso('crm_core', 'intranet.publicar', $current_group_id ?? null);
$intranet_can_edit_layout = isset($gestor_modulos) && $gestor_modulos->tienePermiso('crm_core', 'intranet.layout_editar', $current_group_id ?? null);
// MD4-300: Intranet retira su dashboard dedicado (`intranet_dashboard`, 5
// grupos GridStack). La vista operativa sigue siendo el tablón (`modo`
// siempre resuelve a `intranet`); `modo=dashboard`, un `modo` vacío o
// cualquier otro valor son aliases compatibles que aterrizan aquí sin perder
// el resto de la URL (`open_create` se sigue leyendo abajo).
$intranet_mode = 'intranet';
$intranet_open_create = ((string) ($_GET['open_create'] ?? '0')) === '1' && $intranet_can_create;

$intranet_posts = [];
$intranet_layout_json = '';
$intranet_scope = 'main';
$intranet_total_posts = 0;
$intranet_published_posts = 0;
$intranet_draft_posts = 0;
$intranet_posts_with_cover = 0;
$intranet_posts_with_link = 0;
$intranet_posts_with_tags = 0;
$intranet_updated_last_7d = 0;

try {
    $st = $pdo->query("
        SELECT id, title, excerpt, content, content_json, tags_json, cover_url, link_url, bg_color, status, published_at, created_by_user_id, updated_at
        FROM core_intranet_posts
        WHERE status IN ('published','draft')
        ORDER BY COALESCE(published_at, updated_at) DESC, id DESC
        LIMIT 200
    ");
    $intranet_posts = $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare("
        SELECT layout_json
        FROM core_intranet_layouts
        WHERE scope_key = :scope_key
          AND group_id = :gid
          AND user_id = 0
        ORDER BY id DESC
        LIMIT 1
    ");
    $st->execute([
        ':scope_key' => $intranet_scope,
        ':gid' => isset($current_group_id) ? (int) $current_group_id : 0,
    ]);
    $intranet_layout_json = (string) ($st->fetchColumn() ?: '');
} catch (Throwable $e) {}

foreach ($intranet_posts as $intranet_post_row) {
    $intranet_total_posts++;
    $intranet_status = strtolower(trim((string) ($intranet_post_row['status'] ?? 'draft')));
    if ($intranet_status === 'published') {
        $intranet_published_posts++;
    } else {
        $intranet_draft_posts++;
    }
    if (trim((string) ($intranet_post_row['cover_url'] ?? '')) !== '') {
        $intranet_posts_with_cover++;
    }
    if (trim((string) ($intranet_post_row['link_url'] ?? '')) !== '') {
        $intranet_posts_with_link++;
    }
    $intranet_tags = json_decode((string) ($intranet_post_row['tags_json'] ?? '[]'), true);
    if (is_array($intranet_tags) && $intranet_tags !== []) {
        $intranet_posts_with_tags++;
    }
    $intranet_updated_at = trim((string) ($intranet_post_row['updated_at'] ?? ''));
    if ($intranet_updated_at !== '') {
        $updatedTs = strtotime($intranet_updated_at);
        if ($updatedTs !== false && $updatedTs >= strtotime('-7 days')) {
            $intranet_updated_last_7d++;
        }
    }
}
$intranet_board_admin_url = 'admin.php?view=intranet&modo=intranet';
$intranet_board_router_url = 'router.php?view=intranet&modo=intranet';

// ---------------------------------------------------------------------------
// MD4-300: mini dashboard de área. El tablón de Intranet no lee ningún
// parámetro de filtro por servidor (`it-filter-status`, `it-filter-text` y
// `it-filter-tags` filtran en cliente sobre los posts ya cargados), así que
// ningún bloque puede enlazar a un destino filtrado real: los cuatro bloques
// —y sus alternativas— navegan a `modo=intranet` sin filtro, igual que los
// cuatro KPI que sustituyen del dashboard retirado.
// ---------------------------------------------------------------------------
$intranetKpiCard = static function (string $id, string $label, int $value, string $tone) use ($intranet_board_admin_url, $intranet_board_router_url): array {
    return [
        'id' => $id,
        'label' => $label,
        'value' => number_format($value, 0, ',', '.'),
        'tone' => $tone,
        'href' => $intranet_board_admin_url,
        'hx' => [
            'get' => $intranet_board_router_url,
            'target' => '#main-content',
            'pushUrl' => $intranet_board_admin_url,
        ],
    ];
};
$intranetMiniDashboardCatalog = [
    // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
    // el tono de un bloque dejaba de significar nada porque se repartia por
    // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
    // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
    // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
    // lista no es una direccion ni una alarma: queda neutro.
    'publicaciones' => ['label' => 'Publicaciones', 'card' => $intranetKpiCard('publicaciones', 'Publicaciones', $intranet_total_posts, 'neutral')],
    'publicadas' => ['label' => 'Publicadas', 'card' => $intranetKpiCard('publicadas', 'Publicadas', $intranet_published_posts, 'neutral')],
    'borradores' => ['label' => 'Borradores', 'card' => $intranetKpiCard('borradores', 'Borradores', $intranet_draft_posts, 'neutral')],
    'movidas_7d' => ['label' => 'Movidas 7 días', 'card' => $intranetKpiCard('movidas_7d', 'Movidas 7 días', $intranet_updated_last_7d, 'neutral')],
    'con_portada' => ['label' => 'Con portada', 'card' => $intranetKpiCard('con_portada', 'Con portada', $intranet_posts_with_cover, 'neutral')],
    'con_enlace' => ['label' => 'Con enlace', 'card' => $intranetKpiCard('con_enlace', 'Con enlace', $intranet_posts_with_link, 'neutral')],
    'con_etiquetas' => ['label' => 'Con etiquetas', 'card' => $intranetKpiCard('con_etiquetas', 'Con etiquetas', $intranet_posts_with_tags, 'neutral')],
];
$intranetMiniDashboardDefaults = ['publicaciones', 'publicadas', 'borradores', 'movidas_7d'];
?>

<?php ob_start(); ?>
    <?php if ($intranet_can_create): ?>
        <button type="button" class="<?php echo ui_button_classes('primary', 'md'); ?>" id="it-new-post">Nueva noticia</button>
    <?php endif; ?>
<?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
<?php
    $moduleHeroKey = 'intranet';
    $moduleHeroTitle = 'Intranet';
    $moduleHeroDescription = 'Tablón editorial operativo para navegar, filtrar y publicar noticias internas sin perder espacio útil.';
    $moduleHeroSectionClass = 'mb-5 md:mb-6';
    $moduleHeroOnCanvas = true;
    include __DIR__ . '/partials/module_hero.php';
?>
<?php
    // MD4-300: el mini dashboard se coloca entre la cabecera y el bloque de
    // lista, y fuera de `div[data-core-list="intranet"]` (`core_list_surface.php`
    // más abajo), porque el compositor CoreList gobierna su propio interior.
    // `scope` estrena identidad (`intranet_mini`) en vez de reutilizar
    // `intranet_dashboard`: esa scope guardaba geometría GridStack de cinco
    // widgets que ya no existen.
    $coreMiniDashboard = [
        'container_id' => 'intranet-mini-dashboard',
        'scope' => 'intranet_mini',
        'scope_entity_id' => 0,
        'layout_version' => 1,
        'capacity' => 4,
        'title' => 'Bloques de Intranet',
        'catalog' => $intranetMiniDashboardCatalog,
        'default_ids' => $intranetMiniDashboardDefaults,
        'pdo' => $pdo,
        'user_id' => (int) ($current_user_id ?? 0),
    ];
    include __DIR__ . '/partials/core_mini_dashboard.php';
?>

<?php if ($intranet_mode === 'intranet'): ?>
<?php ob_start(); ?>
    <?php if ($intranet_can_edit_layout): ?>
        <select class="<?php echo ui_field_classes('select'); ?> crm-mobile-fill" id="it-layout-mode" data-core-select data-core-select-search="false" data-core-select-placeholder="Layout">
            <option value="group">Layout: grupo</option>
            <option value="personal">Layout: personal</option>
        </select>
    <?php endif; ?>
    <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?> crm-mobile-fill" id="it-filters-toggle" aria-expanded="false" aria-controls="it-filters-panel">Filtros</button>
<?php $tableToolbarContentHtml = trim((string) ob_get_clean()); ?>
<?php
    $tableToolbarId = 'intranet-table-toolbar';
    $tableToolbarClass = 'min-w-0';
    $tableToolbarAttributes = ['data-core-list-toolbar' => 'intranet'];
    ob_start();
    include __DIR__ . '/partials/core_table_toolbar.php';
    $coreListSurfaceToolbarHtml = trim((string) ob_get_clean());
?>

<?php
    /*
     * GRUPOS DE FILTRO DECLARADOS.
     *
     * ESTADO SE QUEDA EN DESPLEGABLE AUNQUE SOLO TENGA TRES OPCIONES FIJAS.
     * Por aritmetica le tocaria la forma `chips`. No la usa por
     * COMPORTAMIENTO: este filtro no viaja en ninguna URL ni tiene parametro
     * de servidor -lo dice el comentario de arriba de este mismo fichero-, es
     * un CAMPO DE CLIENTE que `applyAllFiltersAndPaging()` lee por
     * `filterStatus.value` y refresca con un `change`. En este arbol un grupo
     * de chips es NAVEGACIONAL: cada opcion lleva su URL. Convertirlo exigiria
     * inventar un cableado chip-campo que no existe en ninguna otra vista, mas
     * estado nuevo en JavaScript, para tres opciones que ya se leen bien.
     *
     * Queda declarado aqui, no forzado.
     */
    /* core-table-filter-groups:intranet:inicio */
    $tableFilterGroups = [
        [
            // `parameter` es el nombre por el que viaja el valor del grupo.
            // Aqui no es un parametro de URL: es el `id` que lee el JavaScript
            // de la vista, que es el unico consumidor de este filtro.
            'label' => 'Estado',
            'parameter' => 'it-filter-status',
            'shape' => 'select',
            'options' => [
                ['value' => '', 'label' => 'Todos'],
                ['value' => 'published', 'label' => 'Publicados'],
                ['value' => 'draft', 'label' => 'Borradores'],
            ],
            'field' => [
                'id' => 'it-filter-status',
                'attributes' => [
                    'data-core-select' => true,
                    'data-core-select-search' => 'false',
                    'data-core-select-placeholder' => 'Estado',
                ],
            ],
        ],
    ];
    /* core-table-filter-groups:intranet:fin */
?>
<?php ob_start(); ?>
        <?php ob_start(); ?>
            <?php // SALIDA DE ESCAPE: buscador y etiquetas no son conjuntos de opciones. ?>
            <div class="grid gap-3 md:grid-cols-2 min-w-0">
                <label class="it-control md:col-span-2">
                    <span class="it-control-label">Buscar</span>
                    <input type="text" class="<?php echo ui_field_classes('text'); ?>" id="it-filter-text" placeholder="Buscar por título...">
                </label>
                <label class="it-control">
                    <span class="it-control-label">Etiquetas</span>
                    <input type="text" class="<?php echo ui_field_classes('text'); ?>" id="it-filter-tags" placeholder="Filtrar por etiquetas...">
                </label>
            </div>
        <?php $tableFiltersContentHtml = trim((string) ob_get_clean()); ?>
        <?php
            $tableFiltersId = 'it-filters-panel';
            $tableFiltersClass = 'hidden w-full min-w-0 overflow-x-hidden bg-surface rounded-lg border border-secondary/10 p-3 space-y-3';
            include __DIR__ . '/partials/core_table_filters_panel.php';
        ?>
<?php $coreListSurfaceFiltersHtml = trim((string) ob_get_clean()); ?>

<?php ob_start(); ?>
    <section class="it-grid-wrap">
        <div class="grid-stack" id="intranet-grid"></div>
    </section>
<?php $coreListSurfaceDataHtml = trim((string) ob_get_clean()); ?>

<?php ob_start(); ?>
    <section class="it-grid-wrap">
        <div class="mt-3 flex items-center justify-between gap-2">
            <div class="text-xs text-secondary" id="it-page-info"></div>
            <div class="flex items-center gap-2">
                <button type="button" class="it-btn" id="it-page-prev">Anterior</button>
                <button type="button" class="it-btn" id="it-page-next">Siguiente</button>
            </div>
        </div>
    </section>
<?php $coreListSurfaceFooterHtml = trim((string) ob_get_clean()); ?>
<?php
    $coreListSurfaceId = 'intranet-core-list-surface';
    $coreListSurfaceClass = 'it-shell';
    $coreListSurfaceAttributes = [
        'data-core-list' => 'intranet',
        'data-core-list-contract' => 'v1',
    ];
    $coreListSurfaceDataMode = 'collection';
    include __DIR__ . '/partials/core_list_surface.php';
?>
<?php endif; ?>

<div class="it-modal" id="it-view-modal" aria-hidden="true">
    <div class="it-backdrop" data-it-close></div>
    <div class="it-panel">
        <div class="it-panel-body">
            <div class="flex items-start justify-between gap-3">
                <h3 class="text-2xl font-display font-bold text-primary uppercase" id="it-view-title">Noticia</h3>
                <button type="button" class="it-btn" data-it-close>×</button>
            </div>
            <div class="mt-3 text-secondary text-xs uppercase tracking-wide" id="it-view-meta"></div>
            <div class="mt-3 rounded-xl overflow-hidden border border-secondary/20 hidden" id="it-view-cover-wrap">
                <img id="it-view-cover" src="" alt="" class="w-full max-h-[260px] object-cover">
            </div>
            <p class="mt-3 text-secondary" id="it-view-excerpt"></p>
            <div class="mt-3 it-view-content" id="it-view-content"></div>
            <div class="it-foot">
                <?php if ($intranet_can_edit): ?><button type="button" class="it-btn" id="it-view-edit">Editar</button><?php endif; ?>
                <?php if ($intranet_can_delete): ?><button type="button" class="it-btn" id="it-view-delete">Eliminar</button><?php endif; ?>
                <button type="button" class="it-btn" data-it-close>Cerrar</button>
            </div>
        </div>
    </div>
</div>

<div class="it-modal" id="it-edit-modal" aria-hidden="true">
    <div class="it-backdrop" data-it-edit-close></div>
    <div class="it-panel">
        <div class="it-panel-body">
            <div class="flex items-start justify-between gap-3">
                <h3 class="text-2xl font-display font-bold text-primary uppercase" id="it-edit-title">Nueva noticia</h3>
                <button type="button" class="it-btn" data-it-edit-close>×</button>
            </div>
            <form id="it-edit-form" class="mt-4">
                <input type="hidden" name="id" value="0">
                <input type="hidden" name="content" value="">
                <input type="hidden" name="content_json" value="">
                <input type="hidden" name="tags_json" value="[]">
                <div class="it-form-grid">
                    <label class="full">
                        <div class="it-label">Título</div>
                        <input class="<?php echo ui_field_classes('text'); ?>" type="text" name="title" required maxlength="190">
                    </label>
                    <label>
                        <div class="it-label">Estado</div>
                        <select class="<?php echo ui_field_classes('select'); ?>" name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado">
                            <option value="draft">Borrador</option>
                            <option value="published">Publicado</option>
                            <option value="archived">Archivado</option>
                        </select>
                    </label>
                    <label>
                        <div class="it-label">Color tile</div>
                        <input class="<?php echo ui_field_classes('text'); ?>" type="text" name="bg_color" placeholder="#fef3c7" maxlength="7">
                        <div class="it-color-row mt-2" id="it-colors"></div>
                    </label>
                    <label class="full">
                        <div class="it-label">Extracto</div>
                        <textarea class="<?php echo ui_field_classes('textarea'); ?>" name="excerpt" maxlength="400"></textarea>
                    </label>
                    <label class="full">
                        <div class="it-label">Etiquetas</div>
                        <input class="<?php echo ui_field_classes('text'); ?>" type="text" id="it-tags-input" placeholder="Ej: comercial, producto, roadmap">
                    </label>
                    <label>
                        <div class="it-label">Imagen portada (URL)</div>
                        <input class="<?php echo ui_field_classes('text'); ?>" type="text" name="cover_url" placeholder="https://...">
                    </label>
                    <label>
                        <div class="it-label">Link</div>
                        <input class="<?php echo ui_field_classes('text'); ?>" type="text" name="link_url" placeholder="https://...">
                    </label>
                    <div class="full">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <div class="it-label !mb-0">Contenido</div>
                        </div>
                        <div class="it-editor-wrap"><div id="it-editor-holder"></div></div>
                    </div>
                </div>
                <div class="it-foot">
                    <?php if ($intranet_can_publish): ?><label class="inline-flex items-center gap-2 mr-auto text-xs text-secondary"><input type="checkbox" class="<?php echo ui_field_classes('choice'); ?>" name="publish_now" value="1"> Publicar ahora</label><?php endif; ?>
                    <button type="button" class="it-btn" data-it-edit-close>Cancelar</button>
                    <button type="submit" class="it-btn it-btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function(){
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
    const canView = <?php echo $intranet_can_view ? 'true' : 'false'; ?>;
    const canCreate = <?php echo $intranet_can_create ? 'true' : 'false'; ?>;
    const canEdit = <?php echo $intranet_can_edit ? 'true' : 'false'; ?>;
    const canDelete = <?php echo $intranet_can_delete ? 'true' : 'false'; ?>;
    const canPublish = <?php echo $intranet_can_publish ? 'true' : 'false'; ?>;
    const canEditLayout = <?php echo $intranet_can_edit_layout ? 'true' : 'false'; ?>;
    const openCreateFromRoute = <?php echo $intranet_open_create ? 'true' : 'false'; ?>;
    const currentUserId = <?php echo (int) ($current_user_id ?? 0); ?>;
    if (!canView) return;

    const colors = ['#fef3c7','#dbeafe','#dcfce7','#fee2e2','#ede9fe','#fce7f3','#e2e8f0','#ffffff'];
    const posts = <?php echo json_encode($intranet_posts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?> || [];
    const savedLayoutRaw = <?php echo json_encode($intranet_layout_json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?> || '';
    const byId = new Map(posts.map((p) => [String(p.id), p]));
    const gridEl = document.getElementById('intranet-grid');
    const hasBoardView = !!gridEl;
    const viewModal = document.getElementById('it-view-modal');
    const editModal = document.getElementById('it-edit-modal');
    const editForm = document.getElementById('it-edit-form');
    const newBtn = document.getElementById('it-new-post');
    const layoutModeSelect = document.getElementById('it-layout-mode');
    let editor = null;
    let tagsTagify = null;
    let filterTagify = null;
    let currentViewId = 0;
    let currentPage = 1;
    const pageSize = 12;
    const saveLayoutBtn = document.getElementById('it-layout-save');
    let layoutSaveTimer = null;
    const queueAutoSaveLayout = () => {
        if (!canEditLayout || !grid) return;
        clearTimeout(layoutSaveTimer);
        layoutSaveTimer = setTimeout(() => { saveLayout(true).catch(() => {}); }, 900);
    };
    const getLayoutMode = () => {
        const saved = String(localStorage.getItem('intranet_layout_mode') || '').trim();
        const mode = layoutModeSelect ? String(layoutModeSelect.value || saved || 'group') : (saved || 'group');
        return mode === 'personal' ? 'personal' : 'group';
    };
    if (layoutModeSelect) {
        const initialMode = String(localStorage.getItem('intranet_layout_mode') || 'group');
        layoutModeSelect.value = initialMode === 'personal' ? 'personal' : 'group';
        layoutModeSelect.addEventListener('change', () => {
            localStorage.setItem('intranet_layout_mode', getLayoutMode());
            if (typeof window.crmReloadMainContent === 'function') {
                window.crmReloadMainContent(<?php echo json_encode($intranet_board_router_url, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, <?php echo json_encode($intranet_board_admin_url, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>);
            } else {
                window.location.href = <?php echo json_encode($intranet_board_admin_url, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            }
        });
    }

    let grid = null;
    let layoutModel = new Map();
    let suppressAutoSave = false;
    const buildGrid = () => {
        if (!window.GridStack) return null;
        return window.GridStack.init({
            float: true,
            margin: 10,
            cellHeight: 84,
            disableDrag: !canEditLayout,
            disableResize: !canEditLayout,
            column: 12,
            oneColumnMode: true
        }, gridEl);
    };
    const resolveColumns = () => 12;
    const applyResponsiveColumns = () => {
        if (!grid) return;
        const cols = 12;
        if (grid.getColumn && grid.getColumn() === cols) return;
        grid.column(cols, 'move');
    };

    function esc(v){
        return String(v || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }

    function postStatusClass(status){
        return String(status || '').toLowerCase() === 'published' ? 'it-status it-status-published' : 'it-status it-status-draft';
    }

    function tileHtml(post){
        const title = String(post?.title || 'Sin titulo');
        const excerpt = String(post?.excerpt || 'Sin extracto');
        const cover = String(post?.cover_url || '').trim();
        const bg = String(post?.bg_color || '').trim();
        const status = String(post?.status || 'draft').toLowerCase();
        const tags = parseTags(post?.tags_json);
        const coverBg = String(bg || '#dbeafe');
        return `<article class="it-tile" data-post-id="${esc(post?.id || '')}" data-status="${esc(status)}" data-title="${esc(title.toLowerCase())}" data-tags="${esc(tags.join('|').toLowerCase())}">
            <div class="it-tile-cover" style="background:${esc(coverBg)}">${cover ? `<img src="${esc(cover)}" alt="">` : ''}</div>
            <div class="it-tile-body">
                <h3 class="it-tile-title">${esc(title)}</h3>
                <p class="it-tile-excerpt">${esc(excerpt)}</p>
                ${tags.length ? `<div class="text-[10px] text-secondary">${tags.slice(0,3).map((t)=>`#${esc(t)}`).join(' · ')}</div>` : ''}
                <div class="it-tile-meta">
                    <span class="${postStatusClass(status)}">${esc(status === 'published' ? 'Publicado' : 'Borrador')}</span>
                    <span>${esc(String(post?.updated_at || '').slice(0,16).replace('T',' '))}</span>
                </div>
            </div>
        </article>`;
    }

    function parseTags(raw){
        if (!raw) return [];
        try {
            const parsed = typeof raw === 'string' ? JSON.parse(raw) : raw;
            if (!Array.isArray(parsed)) return [];
            return parsed.map((x) => String(x || '').trim()).filter(Boolean);
        } catch (_) { return []; }
    }

    function canEditThisPost(post) {
        const owner = Number(post?.created_by_user_id || 0);
        return !!(canEdit || (owner > 0 && owner === currentUserId));
    }

    function canDeleteThisPost(post) {
        const owner = Number(post?.created_by_user_id || 0);
        return !!(canDelete || (owner > 0 && owner === currentUserId));
    }

    function defaultLayoutFromPosts() {
        return posts.map((p, i) => ({
            x: (i % 3) * 4,
            y: Math.floor(i / 3) * 3,
            w: 4,
            h: 3,
            id: 'post-' + String(p.id || i + 1),
            content: tileHtml(p),
        }));
    }

    function hydrateLayout(rawItems){
        const defaultItems = defaultLayoutFromPosts();
        if (!Array.isArray(rawItems) || rawItems.length === 0) return defaultItems;
        const out = [];
        const colCount = resolveColumns();
        const minWPreferred = 1;
        const clamp = (n, min, max) => Math.max(min, Math.min(max, n));
        let invalidCount = 0;
        for (let i = 0; i < rawItems.length; i++) {
            const it = rawItems[i] || {};
            const pid = String((it.id || '').replace('post-',''));
            const post = byId.get(pid) || posts[i] || null;
            if (!post) continue;
            const rawW = Number(it.w || 4);
            if (!Number.isFinite(rawW) || rawW <= 0) invalidCount++;
            const w = clamp(rawW, minWPreferred, colCount);
            const h = clamp(Number(it.h || 3), 2, 12);
            const x = clamp(Number(it.x || 0), 0, Math.max(0, colCount - w));
            const y = clamp(Number(it.y || 0), 0, 999);
            out.push({
                x: x, y: y, w: w, h: h,
                id: 'post-' + String(post.id),
                content: tileHtml(post)
            });
        }
        if (out.length === 0) return defaultItems;
        if (invalidCount > 0 && invalidCount >= Math.ceil(out.length * 0.6)) {
            return defaultItems;
        }
        const existing = new Set(out.map((x) => String(x.id)));
        let nextY = 0;
        if (out.length > 0) {
            nextY = out.reduce((mx, n) => Math.max(mx, Number(n.y || 0) + Number(n.h || 3)), 0);
        }
        for (const p of posts) {
            const id = 'post-' + String(p.id);
            if (existing.has(id)) continue;
            const w = clamp(4, 1, colCount);
            out.push({
                x: 0, y: nextY, w: w, h: 3, id: id, content: tileHtml(p)
            });
            nextY += 3;
        }
        return out;
    }

    let parsedLayout = [];
    if (savedLayoutRaw) {
        try { parsedLayout = JSON.parse(savedLayoutRaw) || []; } catch (_) { parsedLayout = []; }
    }
    const initGridWhenReady = () => {
        if (grid) return true;
        const w = Math.round((gridEl.getBoundingClientRect && gridEl.getBoundingClientRect().width) || 0);
        if (!window.GridStack || w < 260) return false;
        grid = buildGrid();
        if (!grid) return false;
        grid.load(hydrateLayout(parsedLayout));
        layoutModel = new Map((grid.save(false) || []).map((n) => [String(n.id || ''), {
            x: Number(n.x || 0), y: Number(n.y || 0), w: Number(n.w || 1), h: Number(n.h || 2)
        }]));
        applyResponsiveColumns();
        if (typeof grid.compact === 'function') grid.compact();
        if (canEditLayout) grid.on('change', () => {
            if (suppressAutoSave) return;
            const snap = grid.save(false) || [];
            layoutModel = new Map(snap.map((n) => [String(n.id || ''), {
                x: Number(n.x || 0), y: Number(n.y || 0), w: Number(n.w || 1), h: Number(n.h || 2)
            }]));
            queueAutoSaveLayout();
        });
        return true;
    };

    const mountBoardGrid = () => {
        if (!initGridWhenReady()) {
            const fallback = document.createElement('div');
            fallback.className = 'text-xs text-red-600 p-3 rounded border border-red-300 bg-red-50';
            fallback.textContent = 'Cargando tablero...';
            gridEl.appendChild(fallback);
            let tries = 0;
            const retry = () => {
                tries++;
                if (initGridWhenReady()) {
                    fallback.remove();
                    applyAllFiltersAndPaging();
                    return;
                }
                if (tries < 30) {
                    setTimeout(retry, 120);
                } else {
                    fallback.textContent = 'GridStack no cargó. Recarga la página (Ctrl+F5).';
                }
            };
            setTimeout(retry, 80);
        }
    };

    if (hasBoardView) {
        if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
            window.CRMAssetLoader.load('gridstack').then(mountBoardGrid).catch((error) => {
                console.warn('No se pudo cargar GridStack para la Intranet', error);
            });
        } else {
            mountBoardGrid();
        }
    }

    function showModal(modal){
        if (!modal) return;
        modal.classList.add('open');
        document.body.classList.add('crm-overlay-active');
        document.body.classList.add('intranet-modal-open');
    }
    function hideModal(modal){
        if (!modal) return;
        modal.classList.remove('open');
        if (!document.querySelector('.it-modal.open')) document.body.classList.remove('intranet-modal-open');
        if (!document.querySelector('.it-modal.open')) document.body.classList.remove('crm-overlay-active');
    }
    if (canEditLayout) {
        document.body.classList.add('intranet-layout-editable');
    } else {
        document.body.classList.remove('intranet-layout-editable');
    }

    viewModal?.addEventListener('click', (ev) => {
        const t = ev.target;
        if (t && t.hasAttribute('data-it-close')) hideModal(viewModal);
    });
    editModal?.addEventListener('click', (ev) => {
        const t = ev.target;
        if (t && t.hasAttribute('data-it-edit-close')) hideModal(editModal);
    });

    function openView(post){
        if (!post) return;
        currentViewId = Number(post.id || 0);
        const titleEl = document.getElementById('it-view-title');
        const metaEl = document.getElementById('it-view-meta');
        const excerptEl = document.getElementById('it-view-excerpt');
        const contentEl = document.getElementById('it-view-content');
        const coverWrap = document.getElementById('it-view-cover-wrap');
        const coverImg = document.getElementById('it-view-cover');
        const panel = viewModal ? viewModal.querySelector('.it-panel') : null;
        if (titleEl) titleEl.textContent = String(post.title || 'Sin titulo');
        if (metaEl) metaEl.textContent = `Estado: ${String(post.status || 'draft')} · Actualizado: ${String(post.updated_at || '').replace('T',' ').slice(0,16)}`;
        if (excerptEl) excerptEl.textContent = String(post.excerpt || '');
        if (contentEl) contentEl.innerHTML = renderDetailContent(post) || '<p class="text-secondary">Sin contenido.</p>';
        const tags = parseTags(post.tags_json);
        if (excerptEl) {
            const excerpt = String(post.excerpt || '');
            excerptEl.textContent = excerpt + (tags.length ? ('  ·  ' + tags.map((t) => '#' + t).join(' ')) : '');
        }
        const cover = String(post.cover_url || '').trim();
        if (cover && coverWrap && coverImg) {
            coverImg.src = cover;
            coverWrap.classList.remove('hidden');
        } else if (coverWrap) {
            coverWrap.classList.add('hidden');
        }
        const chosenBg = String(post.bg_color || '').trim();
        if (panel) {
            panel.style.background = chosenBg && /^#[0-9a-fA-F]{6}$/.test(chosenBg) ? chosenBg : '#ffffff';
        }
        const editBtn = document.getElementById('it-view-edit');
        const delBtn = document.getElementById('it-view-delete');
        if (editBtn) editBtn.style.display = canEditThisPost(post) ? '' : 'none';
        if (delBtn) delBtn.style.display = canDeleteThisPost(post) ? '' : 'none';
        showModal(viewModal);
    }

    function renderDetailContent(post) {
        const rawJson = String(post?.content_json || '').trim();
        if (rawJson) {
            try {
                const data = JSON.parse(rawJson);
                if (data && Array.isArray(data.blocks)) {
                    const out = [];
                    data.blocks.forEach((block) => {
                        if (!block || typeof block !== 'object') return;
                        const type = String(block.type || '').toLowerCase();
                        const d = block.data || {};
                        if (type === 'paragraph') {
                            out.push(`<p>${String(d.text || '')}</p>`);
                            return;
                        }
                        if (type === 'header') {
                            const lvl = Math.min(6, Math.max(1, parseInt(String(d.level || '2'), 10) || 2));
                            out.push(`<h${lvl}>${String(d.text || '')}</h${lvl}>`);
                            return;
                        }
                        if (type === 'quote') {
                            const txt = String(d.text || '');
                            const cap = String(d.caption || '');
                            out.push(`<blockquote><p>${txt}</p>${cap ? `<cite>${cap}</cite>` : ''}</blockquote>`);
                            return;
                        }
                        if (type === 'list') {
                            const tag = String(d.style || 'unordered') === 'ordered' ? 'ol' : 'ul';
                            const items = Array.isArray(d.items) ? d.items : [];
                            out.push(`<${tag}>${items.map((it) => `<li>${String(it || '')}</li>`).join('')}</${tag}>`);
                            return;
                        }
                        if (type === 'checklist') {
                            const items = Array.isArray(d.items) ? d.items : [];
                            out.push(`<ul class="ce-checklist-readonly">${items.map((it) => `<li><label><input type="checkbox" disabled ${it && it.checked ? 'checked' : ''}> <span>${String((it && it.text) || '')}</span></label></li>`).join('')}</ul>`);
                            return;
                        }
                        if (type === 'image') {
                            const src = String((d.file && d.file.url) || d.url || '').trim();
                            const cap = String(d.caption || '').trim();
                            if (src) out.push(`<figure><img src="${esc(src)}" alt="">${cap ? `<figcaption>${cap}</figcaption>` : ''}</figure>`);
                        }
                    });
                    if (out.length > 0) return out.join('\n');
                }
            } catch (_) {}
        }
        return String(post?.content || '').trim();
    }

    async function ensureEditor(initialHtml, initialJson){
        const holder = document.getElementById('it-editor-holder');
        if (!holder || !window.CoreRichEditor) return null;
        holder.innerHTML = '';
        editor = await window.CoreRichEditor.createEditor({
            holder: holder,
            initialHtml: String(initialHtml || ''),
            initialJson: String(initialJson || ''),
            autofocus: true
        });
        return editor;
    }
    function initColors() {
        const wrap = document.getElementById('it-colors');
        const input = editForm?.querySelector('input[name="bg_color"]');
        if (!wrap || !input) return;
        wrap.innerHTML = '';
        colors.forEach((hex) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'it-color-dot';
            b.style.background = hex;
            b.dataset.hex = hex;
            b.addEventListener('click', () => {
                input.value = hex;
                [...wrap.querySelectorAll('.it-color-dot')].forEach((el) => el.classList.remove('active'));
                b.classList.add('active');
            });
            wrap.appendChild(b);
        });
    }

    async function openEditor(post){
        if (!editForm) return;
        editForm.reset();
        const setFieldValue = (selector, value) => {
            const field = editForm.querySelector(selector);
            if (
                field instanceof HTMLInputElement ||
                field instanceof HTMLTextAreaElement ||
                field instanceof HTMLSelectElement
            ) {
                field.value = String(value ?? '');
            }
            return field;
        };
        setFieldValue('input[name="id"]', String(post?.id || 0));
        setFieldValue('input[name="title"]', String(post?.title || ''));
        setFieldValue('textarea[name="excerpt"]', String(post?.excerpt || ''));
        setFieldValue('input[name="cover_url"]', String(post?.cover_url || ''));
        setFieldValue('input[name="link_url"]', String(post?.link_url || ''));
        setFieldValue('input[name="bg_color"]', String(post?.bg_color || '#fef3c7'));
        setFieldValue('select[name="status"]', String(post?.status || 'draft'));
        const tagsInput = document.getElementById('it-tags-input');
        if (tagsTagify && typeof tagsTagify.destroy === 'function') {
            tagsTagify.destroy();
            tagsTagify = null;
        }
        if (tagsInput && window.CoreTagify) {
            tagsTagify = window.CoreTagify.initInput(tagsInput, { maxTags: 20 });
            const list = parseTags(post?.tags_json || '[]');
            if (list.length) tagsTagify.addTags(list);
        }
        if (!canPublish) {
            const pub = editForm.querySelector('input[name="publish_now"]');
            if (pub) pub.checked = false;
        }
        const editTitle = document.getElementById('it-edit-title');
        if (editTitle) {
            editTitle.textContent = post?.id ? 'Editar noticia' : 'Nueva noticia';
        }
        await ensureEditor(post?.content || '', post?.content_json || '');
        showModal(editModal);
    }

    if (hasBoardView) {
        gridEl.addEventListener('click', (ev) => {
            const tile = ev.target && ev.target.closest ? ev.target.closest('.it-tile') : null;
            if (!tile) return;
            const id = String(tile.getAttribute('data-post-id') || '').trim();
            if (!id) return;
            const post = byId.get(id);
            if (!post) return;
            openView(post);
        });
    }
    document.addEventListener('click', (ev) => {
        const trigger = ev.target && ev.target.closest ? ev.target.closest('[data-it-open-recent]') : null;
        if (!trigger) return;
        const id = String(trigger.getAttribute('data-it-open-recent') || '').trim();
        if (!id) return;
        const post = byId.get(id);
        if (!post) return;
        openView(post);
    });

    document.getElementById('it-view-edit')?.addEventListener('click', () => {
        const post = byId.get(String(currentViewId));
        if (!post || !canEditThisPost(post)) return;
        hideModal(viewModal);
        openEditor(post);
    });

    document.getElementById('it-view-delete')?.addEventListener('click', async () => {
        if (!currentViewId) return;
        const post = byId.get(String(currentViewId));
        if (!post || !canDeleteThisPost(post)) return;
        if (!confirm('¿Eliminar noticia?')) return;
        try {
            const payload = new URLSearchParams();
            payload.set('id', String(currentViewId));
            const rsp = await fetch('router.php?view=intranet&action=delete_post&ajax=1', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
                body: payload.toString()
            });
            const data = await rsp.json();
            if (!rsp.ok || !data.ok) throw new Error(data.error || 'No se pudo eliminar');
            const idStr = String(currentViewId);
            byId.delete(idStr);
            const idx = posts.findIndex((p) => String(p && p.id) === idStr);
            if (idx >= 0) posts.splice(idx, 1);
            const tile = gridEl.querySelector('.it-tile[data-post-id="' + idStr + '"]');
            const item = tile && tile.closest ? tile.closest('.grid-stack-item') : null;
            if (item && grid && typeof grid.removeWidget === 'function') {
                try { grid.removeWidget(item, true, true); } catch (_) { item.remove(); }
                layoutModel.delete('post-' + idStr);
            } else if (item) {
                item.remove();
            }
            hideModal(viewModal);
            currentViewId = 0;
            applyAllFiltersAndPaging();
        } catch (e) {
            alert(e && e.message ? e.message : 'Error eliminando noticia');
        }
    });

    newBtn?.addEventListener('click', () => {
        if (!canCreate) return;
        openEditor(null);
    });
    if (openCreateFromRoute && canCreate) {
        window.setTimeout(() => {
            openEditor(null);
        }, 0);
    }

    editForm?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        try {
            const hiddenHtml = editForm.querySelector('input[name="content"]');
            const hiddenJson = editForm.querySelector('input[name="content_json"]');
            if (editor && window.CoreRichEditor) {
                await window.CoreRichEditor.syncHidden(editor, hiddenHtml, hiddenJson);
            }
            const tagsHidden = editForm.querySelector('input[name="tags_json"]');
            if (tagsHidden) {
                const values = tagsTagify ? (tagsTagify.value || []).map((x) => String((x && x.value) || '').trim()).filter(Boolean) : [];
                tagsHidden.value = JSON.stringify(values);
            }
            const payload = new URLSearchParams(new FormData(editForm));
            if (!canPublish) payload.delete('publish_now');
            const rsp = await fetch('router.php?view=intranet&action=save_post&ajax=1', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
                body: payload.toString()
            });
            const data = await rsp.json();
            if (!rsp.ok || !data.ok) throw new Error(data.error || 'No se pudo guardar');
            if (typeof window.crmReloadMainContent === 'function') {
                window.crmReloadMainContent(<?php echo json_encode($intranet_board_router_url, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, <?php echo json_encode($intranet_board_admin_url, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>);
            } else {
                window.location.href = <?php echo json_encode($intranet_board_admin_url, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            }
        } catch (e) {
            alert(e && e.message ? e.message : 'Error guardando noticia');
        }
    });

    async function saveLayout(silent) {
        if (!canEditLayout || !grid) return;
        const payload = new URLSearchParams();
        payload.set('scope_key', 'main');
        payload.set('layout_mode', getLayoutMode());
        payload.set('layout_json', JSON.stringify(grid.save(false) || []));
        const rsp = await fetch('router.php?view=intranet&action=save_layout&ajax=1', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
            body: payload.toString()
        });
        const data = await rsp.json();
        if (!rsp.ok || !data.ok) throw new Error(data.error || 'No se pudo guardar');
        if (!silent && saveLayoutBtn) {
            saveLayoutBtn.textContent = 'Guardado';
            setTimeout(() => { saveLayoutBtn.textContent = 'Guardar diseño'; }, 1000);
        }
    }
    let resizeTimer = null;
    const healCollapsedGrid = () => {
        if (!grid) return;
        const nodes = (grid.engine && Array.isArray(grid.engine.nodes)) ? grid.engine.nodes : [];
        const broken = nodes.some((n) => {
            const w = Number((n && n.w) || 0);
            const elw = n && n.el && n.el.getBoundingClientRect ? n.el.getBoundingClientRect().width : 0;
            return w <= 0 || elw < 36;
        });
        if (!broken) return;
        const snap = grid.save(false) || [];
        try { grid.destroy(false); } catch (_) {}
        grid = buildGrid();
        if (!grid) return;
        const source = Array.isArray(snap) && snap.length > 0 ? snap : parsedLayout;
        grid.load(hydrateLayout(source));
        applyResponsiveColumns();
        if (typeof grid.compact === 'function') grid.compact();
        if (canEditLayout) grid.on('change', () => {
            if (suppressAutoSave) return;
            const snap2 = grid.save(false) || [];
            layoutModel = new Map(snap2.map((n) => [String(n.id || ''), {
                x: Number(n.x || 0), y: Number(n.y || 0), w: Number(n.w || 1), h: Number(n.h || 2)
            }]));
            queueAutoSaveLayout();
        });
    };

    window.addEventListener('resize', () => {
        if (!hasBoardView) return;
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            applyResponsiveColumns();
            healCollapsedGrid();
            applyAllFiltersAndPaging();
        }, 180);
    });
    if (saveLayoutBtn && canEditLayout) {
        saveLayoutBtn.addEventListener('click', async () => {
            try {
                await saveLayout(false);
            } catch (e) {
                alert(e && e.message ? e.message : 'Error guardando diseño');
            }
        });
    }
    const loadLayoutByMode = async () => {
        if (!hasBoardView || !grid) return;
        try {
            const qs = new URLSearchParams();
            qs.set('scope_key', 'main');
            qs.set('layout_mode', getLayoutMode());
            const rsp = await fetch('router.php?view=intranet&action=load_layout&ajax=1&' + qs.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await rsp.json();
            if (rsp.ok && data && data.ok && Array.isArray(data.layout) && data.layout.length > 0) {
                grid.load(hydrateLayout(data.layout));
                if (typeof grid.compact === 'function') grid.compact();
            }
        } catch (_) {}
    };
    if (hasBoardView) {
        loadLayoutByMode();
        setTimeout(() => { healCollapsedGrid(); applyAllFiltersAndPaging(); }, 220);
    }

    initColors();

    const filterInput = document.getElementById('it-filter-tags');
    const filterTextInput = document.getElementById('it-filter-text');
    const filterStatus = document.getElementById('it-filter-status');
    const filtersToggleBtn = document.getElementById('it-filters-toggle');
    const filtersPanel = document.getElementById('it-filters-panel');
    const pageInfo = document.getElementById('it-page-info');
    const prevBtn = document.getElementById('it-page-prev');
    const nextBtn = document.getElementById('it-page-next');
    let activeTileIds = [];

    const setFiltersOpen = (open) => {
        if (!filtersPanel || !filtersToggleBtn) return;
        filtersPanel.classList.toggle('hidden', !open);
        filtersToggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        filtersToggleBtn.textContent = open ? 'Ocultar filtros' : 'Filtros';
    };
    filtersToggleBtn?.addEventListener('click', () => {
        const isOpen = !filtersPanel?.classList.contains('hidden');
        setFiltersOpen(!isOpen);
    });
    setFiltersOpen(false);

    const applyAllFiltersAndPaging = () => {
        if (!hasBoardView || !gridEl) return;
        const tagSet = new Set(((filterTagify && filterTagify.value) || []).map((x) => String((x && x.value) || '').trim().toLowerCase()).filter(Boolean));
        const q = String(filterTextInput?.value || '').trim().toLowerCase();
        const st = String(filterStatus?.value || '').trim().toLowerCase();
        const tiles = Array.from(gridEl.querySelectorAll('.it-tile'));
        activeTileIds = [];
        tiles.forEach((tile) => {
            const tagsRaw = String(tile.getAttribute('data-tags') || '');
            const tags = tagsRaw ? tagsRaw.split('|').filter(Boolean) : [];
            const title = String(tile.getAttribute('data-title') || '');
            const status = String(tile.getAttribute('data-status') || '');
            const tagMatch = tagSet.size === 0 || [...tagSet].every((tg) => tags.includes(tg));
            const qMatch = q === '' || title.includes(q);
            const sMatch = st === '' || status === st;
            const ok = tagMatch && qMatch && sMatch;
            const item = tile.closest('.grid-stack-item');
            if (item) {
                item.style.display = ok ? '' : 'none';
                if (ok) activeTileIds.push(String(tile.getAttribute('data-post-id') || ''));
            }
        });
        const total = activeTileIds.length;
        const pages = Math.max(1, Math.ceil(total / pageSize));
        if (currentPage > pages) currentPage = pages;
        if (currentPage < 1) currentPage = 1;
        const start = (currentPage - 1) * pageSize;
        const end = start + pageSize;
        const visibleSet = new Set(activeTileIds.slice(start, end));
        tiles.forEach((tile) => {
            const id = String(tile.getAttribute('data-post-id') || '');
            const item = tile.closest('.grid-stack-item');
            if (!item || item.style.display === 'none') return;
            item.style.display = visibleSet.has(id) ? '' : 'none';
        });
        // Reordenación temporal visual sin tocar el layout guardado
        if (grid && grid.engine && Array.isArray(grid.engine.nodes)) {
            const nodes = grid.engine.nodes.slice();
            const visibleNodes = [];
            const hiddenNodes = [];
            nodes.forEach((n) => {
                const id = String((n && n.id) || '').replace('post-', '');
                if (visibleSet.has(id)) visibleNodes.push(n);
                else hiddenNodes.push(n);
            });
            const isFilteredView = visibleNodes.length !== nodes.length;
            suppressAutoSave = true;
            try {
                grid.batchUpdate();
                if (!isFilteredView) {
                    // Restaurar layout real
                    nodes.forEach((n) => {
                        if (!n || !n.el) return;
                        n.el.style.display = '';
                        const saved = layoutModel.get(String(n.id || ''));
                        if (saved) grid.update(n.el, {
                            x: Number(saved.x || 0),
                            y: Number(saved.y || 0),
                            w: Number(saved.w || 1),
                            h: Number(saved.h || 2)
                        });
                    });
                } else {
                    // Compactar visibles arriba
                    hiddenNodes.forEach((n) => { if (n && n.el) n.el.style.display = 'none'; });
                    visibleNodes.sort((a, b) => {
                        const aa = layoutModel.get(String(a.id || '')) || { x: Number(a.x || 0), y: Number(a.y || 0) };
                        const bb = layoutModel.get(String(b.id || '')) || { x: Number(b.x || 0), y: Number(b.y || 0) };
                        return Number(aa.y || 0) - Number(bb.y || 0) || Number(aa.x || 0) - Number(bb.x || 0);
                    });
                    let cx = 0, cy = 0, rh = 0;
                    visibleNodes.forEach((n) => {
                        if (!n || !n.el) return;
                        n.el.style.display = '';
                        const base = layoutModel.get(String(n.id || '')) || { w: Number(n.w || 1), h: Number(n.h || 2) };
                        const w = Math.max(1, Math.min(12, Number(base.w || 1)));
                        const h = Math.max(2, Math.min(12, Number(base.h || 2)));
                        if (cx + w > 12) { cy += rh; cx = 0; rh = 0; }
                        grid.update(n.el, { x: cx, y: cy, w: w, h: h });
                        cx += w;
                        rh = Math.max(rh, h);
                    });
                }
            } catch (_) {
            } finally {
                grid.batchUpdate(false);
                suppressAutoSave = false;
            }
        }
        if (pageInfo) pageInfo.textContent = `Mostrando ${total === 0 ? 0 : start + 1}-${Math.min(end, total)} de ${total}`;
        if (prevBtn) prevBtn.disabled = currentPage <= 1;
        if (nextBtn) nextBtn.disabled = currentPage >= pages;
    };

    prevBtn?.addEventListener('click', () => { currentPage--; applyAllFiltersAndPaging(); });
    nextBtn?.addEventListener('click', () => { currentPage++; applyAllFiltersAndPaging(); });
    filterTextInput?.addEventListener('input', () => { currentPage = 1; applyAllFiltersAndPaging(); });
    filterStatus?.addEventListener('change', () => { currentPage = 1; applyAllFiltersAndPaging(); });

    if (filterInput && window.CoreTagify) {
        filterTagify = window.CoreTagify.initInput(filterInput, { maxTags: 6 });
        filterTagify.on('change', () => { currentPage = 1; applyAllFiltersAndPaging(); });
    }
    if (hasBoardView) {
        applyAllFiltersAndPaging();
    }
})();
</script>
<script data-fragment-script="intranet-charts-init-v1">
(() => {
    const root = document.getElementById('main-content');
    if (!root) {
        return;
    }
    if (window.CRMECharts && typeof window.CRMECharts.autoMount === 'function') {
        window.CRMECharts.autoMount(root);
    }
})();
</script>
