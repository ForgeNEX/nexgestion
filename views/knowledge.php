<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../actions/knowledge/_knowledge_utils.php';

use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

knowledge_bootstrap_schema($pdo);

$knowledgeMode = strtolower(trim((string) ($_GET['modo'] ?? 'lista')));
if (!in_array($knowledgeMode, ['lista', 'leer', 'bibliotecas', 'articulos', 'paginas'], true)) {
    $knowledgeMode = 'lista';
}
$knowledgeCompatOpenBooksModal = $knowledgeMode === 'bibliotecas';
$knowledgeCompatOpenArticlesModal = $knowledgeMode === 'articulos';
if ($knowledgeCompatOpenBooksModal || $knowledgeCompatOpenArticlesModal) {
    $knowledgeMode = 'lista';
}

$knowledgeActionOk = null;
$knowledgeActionError = null;
if (isset($knowledge_action_result) && is_array($knowledge_action_result)) {
    $knowledgeActionOk = (bool) ($knowledge_action_result['ok'] ?? false);
    $knowledgeActionError = $knowledge_action_result['error'] ?? null;
}

$knowledgeNeedsEditorPayload = in_array($knowledgeMode, ['leer', 'paginas'], true);
$books = knowledge_fetch_books($pdo);
$articles = knowledge_fetch_articles($pdo);
$allKnowledgePages = knowledge_fetch_pages($pdo, []);
$allTags = $knowledgeNeedsEditorPayload ? knowledge_fetch_all_tags($pdo) : [];

// Un lector normal sólo recibe documentación publicada y asignada a él. Los
// permisos editoriales mantienen acceso a borradores para poder gestionarlos.
$knowledgeViewerId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));
$knowledgeCanManageContent = false;
$knowledgeCanEditContent = false;
if (isset($gestor_modulos, $current_group_id) && is_object($gestor_modulos)) {
    $knowledgeCanEditContent = $gestor_modulos->tienePermiso('crm_core', 'knowledge.editar', (int) $current_group_id);
    $knowledgeCanManageContent = $knowledgeCanEditContent
        || $gestor_modulos->tienePermiso('crm_core', 'knowledge.gestionar_miembros', (int) $current_group_id);
}
if (!$knowledgeCanManageContent) {
    $allKnowledgePages = knowledge_filter_pages_for_user($pdo, $allKnowledgePages, $knowledgeViewerId);
    $allKnowledgePages = array_map(
        static fn(array $page): array => knowledge_apply_published_revision($pdo, $page),
        $allKnowledgePages
    );
    $visibleArticleIds = array_flip(array_map(static fn(array $page): int => (int) ($page['article_id'] ?? 0), $allKnowledgePages));
    $visibleBookIds = array_flip(array_map(static fn(array $page): int => (int) ($page['book_id'] ?? 0), $allKnowledgePages));
    $articles = array_values(array_filter($articles, static fn(array $article): bool => isset($visibleArticleIds[(int) ($article['id'] ?? 0)])));
    $books = array_values(array_filter($books, static fn(array $book): bool => isset($visibleBookIds[(int) ($book['id'] ?? 0)])));
    if ($knowledgeMode === 'paginas') {
        $knowledgeMode = 'leer';
    }
}

$bookFilter = (int) ($_GET['book_id'] ?? 0);
$articleFilter = (int) ($_GET['article_id'] ?? 0);
$selectedPageId = (int) ($_GET['page_id'] ?? 0);
$statusFilter = strtolower(trim((string) ($_GET['status'] ?? '')));
$visibilityFilter = strtolower(trim((string) ($_GET['visibility'] ?? '')));
$search = trim((string) ($_GET['search'] ?? ''));
$sortMode = strtolower(trim((string) ($_GET['sort'] ?? 'updated_desc')));
if (!in_array($sortMode, ['updated_desc', 'title_asc', 'status_asc'], true)) {
    $sortMode = 'updated_desc';
}
$knowledgePerPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($knowledgePerPage, [10, 25, 50, 100], true)) {
    $knowledgePerPage = 10;
}
$knowledgePage = max(1, (int) ($_GET['page'] ?? 1));

$bookById = [];
foreach ($books as $book) {
    $bookById[(int) ($book['id'] ?? 0)] = $book;
}

$articlesByBookId = [];
foreach ($articles as $article) {
    $articlesByBookId[(int) ($article['book_id'] ?? 0)][] = $article;
}
foreach ($articlesByBookId as &$bookArticles) {
    usort($bookArticles, static function (array $a, array $b): int {
        $cmp = ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0));
        return $cmp !== 0 ? $cmp : ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0));
    });
}
unset($bookArticles);

$pageById = [];
$pagesByArticleId = [];
foreach ($allKnowledgePages as $knowledgePageRow) {
    $pageId = (int) ($knowledgePageRow['id'] ?? 0);
    $articleId = (int) ($knowledgePageRow['article_id'] ?? 0);
    $pageById[$pageId] = $knowledgePageRow;
    $pagesByArticleId[$articleId][] = $knowledgePageRow;
}
foreach ($pagesByArticleId as &$articlePages) {
    usort($articlePages, static function (array $a, array $b): int {
        $cmp = ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0));
        return $cmp !== 0 ? $cmp : ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0));
    });
}
unset($articlePages);

$statusChipMap = [
    'draft' => ui_badge_classes('amber', 'soft', 'sm'),
    'published' => ui_badge_classes('emerald', 'soft', 'sm'),
    'archived' => ui_badge_classes('slate', 'soft', 'sm'),
];
$visibilityChipMap = [
    'internal' => ui_badge_classes('blue', 'soft', 'sm'),
    'portal_shared' => ui_badge_classes('fuchsia', 'soft', 'sm'),
];
$searchNeedle = mb_strtolower($search, 'UTF-8');
$filteredBookRows = [];
foreach ($books as $book) {
    $currentBookId = (int) ($book['id'] ?? 0);
    if ($bookFilter > 0 && $currentBookId !== $bookFilter) {
        continue;
    }

    $bookStatus = strtolower((string) ($book['status'] ?? 'draft'));
    $bookVisibility = strtolower((string) ($book['visibility'] ?? 'internal'));
    if ($statusFilter !== '' && $bookStatus !== $statusFilter) {
        continue;
    }
    if ($visibilityFilter !== '' && $bookVisibility !== $visibilityFilter) {
        continue;
    }

    $bookArticles = $articlesByBookId[$currentBookId] ?? [];
    $visibleArticles = [];
    $visiblePagesCount = 0;
    $latestUpdatedAt = (string) ($book['updated_at'] ?? '');
    $matchesSearch = $searchNeedle === '';
    $searchParts = [
        (string) ($book['title'] ?? ''),
        (string) ($book['description'] ?? ''),
    ];

    foreach ($bookArticles as $article) {
        $currentArticleId = (int) ($article['id'] ?? 0);
        if ($articleFilter > 0 && $currentArticleId !== $articleFilter) {
            continue;
        }

        $visibleArticles[] = $article;
        $searchParts[] = (string) ($article['title'] ?? '');
        $searchParts[] = (string) ($article['summary'] ?? '');
        $articleUpdatedAt = (string) ($article['updated_at'] ?? '');
        if ($articleUpdatedAt > $latestUpdatedAt) {
            $latestUpdatedAt = $articleUpdatedAt;
        }

        foreach ($pagesByArticleId[$currentArticleId] ?? [] as $page) {
            $visiblePagesCount++;
            $searchParts[] = (string) ($page['title'] ?? '');
            $searchParts[] = (string) ($page['summary'] ?? '');
            $searchParts[] = (string) ($page['content_text'] ?? '');
            $pageUpdatedAt = (string) ($page['updated_at'] ?? '');
            if ($pageUpdatedAt > $latestUpdatedAt) {
                $latestUpdatedAt = $pageUpdatedAt;
            }
        }
    }

    if ($articleFilter > 0 && $visibleArticles === []) {
        continue;
    }

    if (!$matchesSearch) {
        $haystack = mb_strtolower(implode(' ', $searchParts), 'UTF-8');
        $matchesSearch = $haystack !== '' && mb_strpos($haystack, $searchNeedle) !== false;
    }
    if (!$matchesSearch) {
        continue;
    }

    $book['article_count_visible'] = count($visibleArticles);
    $book['page_count_visible'] = $visiblePagesCount;
    $book['updated_sort'] = $latestUpdatedAt;
    $book['owner_name_resolved'] = trim((string) ($book['owner_name'] ?? '')) !== '' ? (string) ($book['owner_name'] ?? '') : 'Sin responsable';
    $book['first_article_id'] = (int) ($visibleArticles[0]['id'] ?? 0);
    $book['first_page_id'] = (int) (($pagesByArticleId[(int) ($visibleArticles[0]['id'] ?? 0)][0]['id'] ?? 0));
    $filteredBookRows[] = $book;
}

usort($filteredBookRows, static function (array $a, array $b) use ($sortMode): int {
    if ($sortMode === 'title_asc') {
        return strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    }
    if ($sortMode === 'status_asc') {
        $cmp = strcasecmp((string) ($a['status'] ?? ''), (string) ($b['status'] ?? ''));
        return $cmp !== 0 ? $cmp : strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
    }
    return strcmp((string) ($b['updated_sort'] ?? ''), (string) ($a['updated_sort'] ?? ''));
});

$knowledgeBookTotal = count($filteredBookRows);
$knowledgeTotalPages = max(1, (int) ceil($knowledgeBookTotal / $knowledgePerPage));
if ($knowledgePage > $knowledgeTotalPages) {
    $knowledgePage = $knowledgeTotalPages;
}
$knowledgeOffset = ($knowledgePage - 1) * $knowledgePerPage;
$knowledgeBookRows = array_slice($filteredBookRows, $knowledgeOffset, $knowledgePerPage);

// ---------------------------------------------------------------------------
// MD4-300: mini dashboard de área. Conocimiento acaba de volver como vista
// suelta (commit 0e13ba3) y no tenía inventario en el plan original. Los
// contadores se calculan sobre `$filteredBookRows` (ya respeta `book_id`,
// `article_id` y `search` activos) para que el bloque muestre el mismo
// universo que la lista bajo los mismos filtros. `status` y `visibility` se
// excluyen del contexto porque cada bloque los sobrescribe.
// ---------------------------------------------------------------------------
$knowledgePublishedCount = 0;
$knowledgeDraftCount = 0;
$knowledgeArchivedCount = 0;
$knowledgePortalSharedCount = 0;
foreach ($filteredBookRows as $knowledgeStatRow) {
    $knowledgeStatStatus = knowledge_normalize_status((string) ($knowledgeStatRow['status'] ?? 'draft'));
    $knowledgeStatVisibility = knowledge_normalize_visibility((string) ($knowledgeStatRow['visibility'] ?? 'internal'));
    if ($knowledgeStatStatus === 'published') {
        $knowledgePublishedCount++;
    } elseif ($knowledgeStatStatus === 'draft') {
        $knowledgeDraftCount++;
    } elseif ($knowledgeStatStatus === 'archived') {
        $knowledgeArchivedCount++;
    }
    if ($knowledgeStatVisibility === 'portal_shared') {
        $knowledgePortalSharedCount++;
    }
}

if ($selectedPageId > 0 && isset($pageById[$selectedPageId])) {
    $pageFromUrl = $pageById[$selectedPageId];
    $bookFilter = (int) ($pageFromUrl['book_id'] ?? $bookFilter);
    $articleFilter = (int) ($pageFromUrl['article_id'] ?? $articleFilter);
}

$selectedReaderBookId = $bookFilter > 0
    ? $bookFilter
    : (int) ($knowledgeBookRows[0]['id'] ?? ($books[0]['id'] ?? 0));
$selectedBook = $bookById[$selectedReaderBookId] ?? null;
$readerArticles = $selectedBook ? ($articlesByBookId[(int) ($selectedBook['id'] ?? 0)] ?? []) : [];
$knowledgeIsCreatingPage = $knowledgeMode === 'paginas' && $selectedPageId <= 0;
$selectedArticle = null;
foreach ($readerArticles as $article) {
    if ((int) ($article['id'] ?? 0) === $articleFilter) {
        $selectedArticle = $article;
        break;
    }
}
if (!$selectedArticle && $readerArticles !== []) {
    $selectedArticle = $readerArticles[0];
}

$selectedPage = null;
if ($selectedPageId > 0 && isset($pageById[$selectedPageId])) {
    $selectedPage = $pageById[$selectedPageId];
    $selectedArticle = null;
    foreach ($readerArticles as $article) {
        if ((int) ($article['id'] ?? 0) === (int) ($selectedPage['article_id'] ?? 0)) {
            $selectedArticle = $article;
            break;
        }
    }
}
if (!$selectedPage && $selectedArticle && !$knowledgeIsCreatingPage) {
    $selectedArticlePages = $pagesByArticleId[(int) ($selectedArticle['id'] ?? 0)] ?? [];
    $selectedPage = $selectedArticlePages[0] ?? null;
} else {
    $selectedArticlePages = $selectedArticle ? ($pagesByArticleId[(int) ($selectedArticle['id'] ?? 0)] ?? []) : [];
}
if ($selectedPage && !$selectedArticle) {
    foreach ($readerArticles as $article) {
        if ((int) ($article['id'] ?? 0) === (int) ($selectedPage['article_id'] ?? 0)) {
            $selectedArticle = $article;
            break;
        }
    }
    $selectedArticlePages = $selectedArticle ? ($pagesByArticleId[(int) ($selectedArticle['id'] ?? 0)] ?? []) : [];
}

$selectedPageSteps = $knowledgeNeedsEditorPayload && $selectedPage ? knowledge_fetch_page_steps($pdo, (int) ($selectedPage['id'] ?? 0)) : [];
$selectedPageTags = $knowledgeNeedsEditorPayload && $selectedPage ? knowledge_fetch_page_tags($pdo, (int) ($selectedPage['id'] ?? 0)) : [];
$selectedPageAttachments = $knowledgeNeedsEditorPayload && $selectedPage ? knowledge_fetch_page_attachments($pdo, (int) ($selectedPage['id'] ?? 0)) : [];

$bookCount = count($books);
$articleCount = count($articles);
$pageCount = count($allKnowledgePages);

$knowledgeAdminUrl = static function (array $params = []): string {
    return 'admin.php?' . http_build_query(array_merge(['view' => 'knowledge'], $params));
};
$knowledgeRouterUrl = static function (array $params = []): string {
    return 'router.php?' . http_build_query(array_merge(['view' => 'knowledge'], $params));
};
$knowledgeHtmxAttrs = static function (array $params = []) use ($knowledgeAdminUrl, $knowledgeRouterUrl): string {
    $adminUrl = $knowledgeAdminUrl($params);
    $routerUrl = $knowledgeRouterUrl($params);
    return 'hx-get="' . s($routerUrl) . '" hx-target="#main-content" hx-sync="#main-content:replace" hx-push-url="' . s($adminUrl) . '"';
};

$knowledgeListState = [
    'modo' => 'lista',
    'search' => $search,
    'book_id' => $bookFilter,
    'article_id' => $articleFilter,
    'status' => $statusFilter,
    'visibility' => $visibilityFilter,
    'sort' => $sortMode,
    'per_page' => $knowledgePerPage,
    'page' => $knowledgePage,
];
$knowledgeBookStatusActionUrl = $knowledgeRouterUrl(array_merge($knowledgeListState, ['action' => 'update_book_status']));
$knowledgeListAdminUrl = $knowledgeAdminUrl($knowledgeListState);
?>

<div class="space-y-6" data-knowledge-root="1">
    <?php ob_start(); ?>
    <a
        <?php echo $knowledgeHtmxAttrs(['modo' => 'lista']); ?>
        href="<?php echo s($knowledgeAdminUrl(['modo' => 'lista'])); ?>"
        <?php echo ui_selected_attribute($knowledgeMode === 'lista', 'current'); ?>
        class="<?php echo ui_selectable_classes('segment'); ?> px-4 h-9 rounded-md border label-mono text-[10px] transition-all active:scale-95 whitespace-nowrap inline-flex items-center"
    >Lista</a>
    <?php if ($knowledgeCanManageContent): ?>
        <button type="button" data-knowledge-open="books" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Libros</button>
        <button type="button" data-knowledge-open="articles" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Artículos</button>
    <?php endif; ?>
    <?php $knowledgeModeNavHtml = trim((string) ob_get_clean()); ?>

    <?php ob_start(); ?>
    <a
        <?php echo $knowledgeHtmxAttrs([
            'modo' => 'paginas',
            'book_id' => (int) ($selectedBook['id'] ?? 0),
            'article_id' => (int) ($selectedArticle['id'] ?? 0),
        ]); ?>
        href="<?php echo s($knowledgeAdminUrl([
            'modo' => 'paginas',
            'book_id' => (int) ($selectedBook['id'] ?? 0),
            'article_id' => (int) ($selectedArticle['id'] ?? 0),
        ])); ?>"
        class="bg-tertiary px-5 h-9 rounded-md font-display font-bold text-white shadow-xs hover:brightness-110 active:scale-95 transition-all uppercase text-sm tracking-tight whitespace-nowrap self-start sm:self-auto inline-flex items-center"
    >Nueva página</a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroActionsHtml = trim($knowledgeModeNavHtml . $moduleHeroActionsHtml); ?>
    <?php
    $moduleHeroKey = 'tareas';
    $moduleHeroTitle = 'Conocimiento';
    $moduleHeroDescription = 'La operativa se centra en libros. Cada libro agrupa artículos y cada artículo organiza páginas navegables en una lectura SPA con índice lateral.';
    $moduleHeroOnCanvas = true;
    include __DIR__ . '/partials/module_hero.php';
    ?>

    <div id="knowledge-books-modal" class="hidden fixed inset-0 z-[80]">
        <div data-knowledge-modal-backdrop="books" class="absolute inset-0 bg-primary/45"></div>
        <div class="relative flex h-full w-full items-end justify-center p-0 sm:items-center sm:p-4">
            <div class="h-[100dvh] w-full overflow-y-auto rounded-none border border-secondary/20 bg-surface shadow-xl sm:h-auto sm:max-h-[92vh] sm:max-w-5xl sm:rounded-lg">
                <div class="sticky top-0 z-10 flex items-center justify-between border-b border-secondary/10 bg-surface px-4 py-3 sm:px-6">
                    <div>
                        <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Estructura</p>
                        <h3 class="font-display text-xl font-bold uppercase tracking-tight text-primary">Gestionar libros</h3>
                    </div>
                    <button type="button" data-knowledge-modal-close="books" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>
                <div class="space-y-4 p-4 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-secondary/10 bg-white px-5 py-4 shadow-xs">
                        <div>
                            <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Libros existentes</p>
                            <p class="mt-1 text-sm text-secondary"><?php echo count($books); ?> libro<?php echo count($books) === 1 ? '' : 's'; ?> editable<?php echo count($books) === 1 ? '' : 's'; ?> inline.</p>
                        </div>
                        <button type="button" data-knowledge-create-toggle="books" class="<?php echo ui_button_classes('secondary', 'md'); ?>">+ Nuevo libro</button>
                    </div>

                    <section data-knowledge-create-panel="books" class="hidden rounded-3xl border border-secondary/10 bg-white p-5 shadow-xs">
                        <form method="post" hx-post="router.php?view=knowledge&action=create_book" hx-target="#main-content" class="space-y-4">
                            <input type="text" name="title" class="<?php echo ui_field_classes('text'); ?>" placeholder="Nombre del libro" required>
                            <textarea name="description" rows="3" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Descripcion del libro"></textarea>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <label class="space-y-2 text-sm text-secondary">Estado
                                    <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (knowledge_status_options() as $statusValue => $statusLabel): ?>
                                            <option value="<?php echo s($statusValue); ?>" <?php echo $statusValue === 'draft' ? 'selected' : ''; ?>><?php echo s($statusLabel); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-2 text-sm text-secondary">Visibilidad
                                    <select name="visibility" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (knowledge_visibility_options() as $visibilityValue => $visibilityLabel): ?>
                                            <option value="<?php echo s($visibilityValue); ?>" <?php echo $visibilityValue === 'internal' ? 'selected' : ''; ?>><?php echo s($visibilityLabel); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                            <input type="hidden" name="owner_user_id" value="0">
                            <div class="flex flex-wrap items-center gap-3">
                                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Crear libro</button>
                                <button type="button" data-knowledge-create-cancel="books" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                            </div>
                        </form>
                    </section>

                    <section class="space-y-3">
                        <?php foreach ($books as $book): ?>
                            <article class="rounded-3xl border border-secondary/10 bg-white p-5 shadow-xs">
                                <form method="post" hx-post="router.php?view=knowledge&action=update_book" hx-target="#main-content" class="space-y-4">
                                    <input type="hidden" name="id" value="<?php echo (int) ($book['id'] ?? 0); ?>">
                                    <input type="text" name="title" value="<?php echo s((string) ($book['title'] ?? '')); ?>" class="font-semibold <?php echo ui_field_classes('text'); ?>" required>
                                    <textarea name="description" rows="2" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Descripcion del libro"><?php echo s((string) ($book['description'] ?? '')); ?></textarea>
                                    <div class="grid gap-4 sm:grid-cols-2">
                                        <label class="space-y-2 text-sm text-secondary">Estado
                                            <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                                                <?php foreach (knowledge_status_options() as $statusValue => $statusLabel): ?>
                                                    <option value="<?php echo s($statusValue); ?>" <?php echo knowledge_normalize_status((string) ($book['status'] ?? 'draft')) === $statusValue ? 'selected' : ''; ?>><?php echo s($statusLabel); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label class="space-y-2 text-sm text-secondary">Visibilidad
                                            <select name="visibility" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                                                <?php foreach (knowledge_visibility_options() as $visibilityValue => $visibilityLabel): ?>
                                                    <option value="<?php echo s($visibilityValue); ?>" <?php echo knowledge_normalize_visibility((string) ($book['visibility'] ?? 'internal')) === $visibilityValue ? 'selected' : ''; ?>><?php echo s($visibilityLabel); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                    </div>
                                    <input type="hidden" name="owner_user_id" value="<?php echo (int) ($book['owner_user_id'] ?? 0); ?>">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">#<?php echo (int) ($book['id'] ?? 0); ?></p>
                                        <div class="flex flex-wrap items-center gap-3">
                                            <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                                            <button type="submit" formmethod="post" formaction="router.php?view=knowledge&action=delete_book" hx-post="router.php?view=knowledge&action=delete_book" hx-target="#main-content" hx-confirm="¿Eliminar este libro?" name="id" value="<?php echo (int) ($book['id'] ?? 0); ?>" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Eliminar</button>
                                        </div>
                                    </div>
                                </form>
                            </article>
                        <?php endforeach; ?>
                    </section>
                </div>
            </div>
        </div>
    </div>

    <div id="knowledge-articles-modal" class="hidden fixed inset-0 z-[80]">
        <div data-knowledge-modal-backdrop="articles" class="absolute inset-0 bg-primary/45"></div>
        <div class="relative flex h-full w-full items-end justify-center p-0 sm:items-center sm:p-4">
            <div class="h-[100dvh] w-full overflow-y-auto rounded-none border border-secondary/20 bg-surface shadow-xl sm:h-auto sm:max-h-[92vh] sm:max-w-5xl sm:rounded-lg">
                <div class="sticky top-0 z-10 flex items-center justify-between border-b border-secondary/10 bg-surface px-4 py-3 sm:px-6">
                    <div>
                        <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Estructura</p>
                        <h3 class="font-display text-xl font-bold uppercase tracking-tight text-primary">Gestionar artículos</h3>
                    </div>
                    <button type="button" data-knowledge-modal-close="articles" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>
                <div class="space-y-4 p-4 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-secondary/10 bg-white px-5 py-4 shadow-xs">
                        <div>
                            <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary">Articulos existentes</p>
                            <p class="mt-1 text-sm text-secondary"><?php echo count($articles); ?> articulo<?php echo count($articles) === 1 ? '' : 's'; ?> editable<?php echo count($articles) === 1 ? '' : 's'; ?> inline.</p>
                        </div>
                        <button type="button" data-knowledge-create-toggle="articles" class="<?php echo ui_button_classes('secondary', 'md'); ?>">+ Nuevo articulo</button>
                    </div>

                    <section data-knowledge-create-panel="articles" class="hidden rounded-3xl border border-secondary/10 bg-white p-5 shadow-xs">
                        <form method="post" hx-post="router.php?view=knowledge&action=create_article" hx-target="#main-content" class="space-y-4">
                            <select name="book_id" data-core-select data-core-select-placeholder="Libro" class="<?php echo ui_field_classes('select'); ?>" required>
                                <option value="0">Selecciona libro</option>
                                <?php foreach ($books as $book): ?>
                                    <option value="<?php echo (int) ($book['id'] ?? 0); ?>" <?php echo $bookFilter === (int) ($book['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($book['title'] ?? 'Libro')); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="title" class="<?php echo ui_field_classes('text'); ?>" placeholder="Nombre del articulo" required>
                            <textarea name="summary" rows="3" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Descripcion del articulo"></textarea>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <label class="space-y-2 text-sm text-secondary">Estado
                                    <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (knowledge_status_options() as $statusValue => $statusLabel): ?>
                                            <option value="<?php echo s($statusValue); ?>" <?php echo $statusValue === 'draft' ? 'selected' : ''; ?>><?php echo s($statusLabel); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label class="space-y-2 text-sm text-secondary">Visibilidad
                                    <select name="visibility" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (knowledge_visibility_options() as $visibilityValue => $visibilityLabel): ?>
                                            <option value="<?php echo s($visibilityValue); ?>" <?php echo $visibilityValue === 'internal' ? 'selected' : ''; ?>><?php echo s($visibilityLabel); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                            <input type="hidden" name="owner_user_id" value="0">
                            <div class="flex flex-wrap items-center gap-3">
                                <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Crear articulo</button>
                                <button type="button" data-knowledge-create-cancel="articles" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                            </div>
                        </form>
                    </section>

                    <section class="space-y-3">
                        <?php foreach ($articles as $article): ?>
                            <article class="rounded-3xl border border-secondary/10 bg-white p-5 shadow-xs">
                                <form method="post" hx-post="router.php?view=knowledge&action=update_article" hx-target="#main-content" class="space-y-4">
                                    <input type="hidden" name="id" value="<?php echo (int) ($article['id'] ?? 0); ?>">
                                    <select name="book_id" data-core-select data-core-select-placeholder="Libro" class="<?php echo ui_field_classes('select'); ?>" required>
                                        <?php foreach ($books as $book): ?>
                                            <option value="<?php echo (int) ($book['id'] ?? 0); ?>" <?php echo (int) ($article['book_id'] ?? 0) === (int) ($book['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($book['title'] ?? 'Libro')); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="title" value="<?php echo s((string) ($article['title'] ?? '')); ?>" class="font-semibold <?php echo ui_field_classes('text'); ?>" required>
                                    <textarea name="summary" rows="2" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Descripcion del articulo"><?php echo s((string) ($article['summary'] ?? '')); ?></textarea>
                                    <div class="grid gap-4 sm:grid-cols-2">
                                        <label class="space-y-2 text-sm text-secondary">Estado
                                            <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                                                <?php foreach (knowledge_status_options() as $statusValue => $statusLabel): ?>
                                                    <option value="<?php echo s($statusValue); ?>" <?php echo knowledge_normalize_status((string) ($article['status'] ?? 'draft')) === $statusValue ? 'selected' : ''; ?>><?php echo s($statusLabel); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label class="space-y-2 text-sm text-secondary">Visibilidad
                                            <select name="visibility" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
                                                <?php foreach (knowledge_visibility_options() as $visibilityValue => $visibilityLabel): ?>
                                                    <option value="<?php echo s($visibilityValue); ?>" <?php echo knowledge_normalize_visibility((string) ($article['visibility'] ?? 'internal')) === $visibilityValue ? 'selected' : ''; ?>><?php echo s($visibilityLabel); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                    </div>
                                    <input type="hidden" name="owner_user_id" value="<?php echo (int) ($article['owner_user_id'] ?? 0); ?>">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <p class="label-mono text-[10px] uppercase tracking-[0.18em] text-secondary"><?php echo s((string) ($article['book_title'] ?? 'Libro')); ?></p>
                                        <div class="flex flex-wrap items-center gap-3">
                                            <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">Guardar</button>
                                            <button type="submit" formmethod="post" formaction="router.php?view=knowledge&action=delete_article" hx-post="router.php?view=knowledge&action=delete_article" hx-target="#main-content" hx-confirm="¿Eliminar este articulo?" name="id" value="<?php echo (int) ($article['id'] ?? 0); ?>" class="<?php echo ui_button_classes('secondary', 'md'); ?>">Eliminar</button>
                                        </div>
                                    </div>
                                </form>
                            </article>
                        <?php endforeach; ?>
                    </section>
                </div>
            </div>
        </div>
    </div>

    <?php if ($knowledgeActionError): ?>
        <div class="rounded-2xl border border-red-500/20 bg-red-500/5 px-4 py-3 text-sm text-red-700"><?php echo s((string) $knowledgeActionError); ?></div>
    <?php elseif ($knowledgeActionOk): ?>
        <div class="rounded-2xl border border-emerald-500/20 bg-emerald-500/5 px-4 py-3 text-sm text-emerald-700">Cambios guardados en conocimiento.</div>
    <?php endif; ?>

    <?php if ($knowledgeMode === 'lista'):
        // MD4-300: mini dashboard de área. Conocimiento no tenía inventario en
        // el plan original (volvió como vista suelta en el commit 0e13ba3).
        // Sólo se compone sobre `modo=lista`, la vista operativa; `leer` y
        // `paginas` son lectura y edición de una página, no listados.
        // `status` y `visibility` quedan fuera del contexto porque cada bloque
        // los sobrescribe con su propio filtro.
        $knowledgeKpiContextParams = ['view' => 'knowledge', 'modo' => 'lista'];
        if ($search !== '') {
            $knowledgeKpiContextParams['search'] = $search;
        }
        if ($bookFilter > 0) {
            $knowledgeKpiContextParams['book_id'] = (string) $bookFilter;
        }
        if ($articleFilter > 0) {
            $knowledgeKpiContextParams['article_id'] = (string) $articleFilter;
        }
        $knowledgeKpiContextQuery = http_build_query($knowledgeKpiContextParams);
        $knowledgeKpiCard = static function (string $id, string $label, int $value, string $tone, string $ownQuery) use ($knowledgeKpiContextQuery): array {
            $query = $knowledgeKpiContextQuery . ($ownQuery !== '' ? '&' . $ownQuery : '');

            return [
                'id' => $id,
                'label' => $label,
                'value' => number_format($value, 0, ',', '.'),
                'tone' => $tone,
                'href' => 'admin.php?' . $query,
                'hx' => [
                    'get' => 'router.php?' . $query,
                    'target' => '#main-content',
                    'pushUrl' => 'admin.php?' . $query,
                ],
            ];
        };
        $knowledgeMiniDashboardCatalog = [
            // Piloto "color donde importa mirar" (2026-09, propagacion del Dashboard):
            // el tono de un bloque dejaba de significar nada porque se repartia por
            // categoria -un color por cada corte de la lista-. `data-ds-accent` pinta
            // una barra lateral de 3px por bloque (recipes.dashboard.kpi = "accented"),
            // asi que con todos los bloques coloreados ninguno señalaba. Un corte de la
            // lista no es una direccion ni una alarma: queda neutro.
            'total' => ['label' => 'Total', 'card' => $knowledgeKpiCard('total', 'Total', $knowledgeBookTotal, 'neutral', '')],
            'publicados' => ['label' => 'Publicados', 'card' => $knowledgeKpiCard('publicados', 'Publicados', $knowledgePublishedCount, 'neutral', 'status=published')],
            'borradores' => ['label' => 'Borradores', 'card' => $knowledgeKpiCard('borradores', 'Borradores', $knowledgeDraftCount, 'neutral', 'status=draft')],
            'portal' => ['label' => 'Compartidos con portal', 'card' => $knowledgeKpiCard('portal', 'Compartidos con portal', $knowledgePortalSharedCount, 'neutral', 'visibility=portal_shared')],
            'archivados' => ['label' => 'Archivados', 'card' => $knowledgeKpiCard('archivados', 'Archivados', $knowledgeArchivedCount, 'neutral', 'status=archived')],
        ];
        $knowledgeMiniDashboardDefaults = ['total', 'publicados', 'borradores', 'portal'];
        $coreMiniDashboard = [
            'container_id' => 'knowledge-mini-dashboard',
            'scope' => 'knowledge_mini',
            'scope_entity_id' => 0,
            'layout_version' => 1,
            'capacity' => 4,
            'title' => 'Bloques de Conocimiento',
            'catalog' => $knowledgeMiniDashboardCatalog,
            'default_ids' => $knowledgeMiniDashboardDefaults,
            'pdo' => $pdo,
            'user_id' => $knowledgeViewerId,
        ];
        include __DIR__ . '/partials/core_mini_dashboard.php';
    endif; ?>

    <?php
    if ($knowledgeMode === 'lista') {
        include __DIR__ . '/partials/knowledge/_books_table.php';
    } elseif ($knowledgeMode === 'leer') {
        include __DIR__ . '/partials/knowledge/_reader.php';
    } elseif ($knowledgeMode === 'paginas') {
        include __DIR__ . '/partials/knowledge/_manage.php';
    }
    ?>
</div>

<script>
(() => {
    const root = document.querySelector('[data-knowledge-root="1"]');
    if (!root) return;

    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.requestAnimationFrame(() => window.CoreSelect.mount(root));
    }

    const openKnowledgeUrl = (adminUrl) => {
        if (!adminUrl || !window.htmx) return;
        const routerUrl = String(adminUrl).replace(/^admin\.php\?/, 'router.php?');
        window.htmx.ajax('GET', routerUrl, { target: '#main-content', swap: 'innerHTML' });
        if (window.history && typeof window.history.pushState === 'function') {
            window.history.pushState({}, '', adminUrl);
        }
    };

    const filterBtn = document.getElementById('knowledge-grid-filter');
    const filtersPanel = document.getElementById('knowledge-filters');
    const columnsBtn = document.getElementById('knowledge-grid-columns');
    const columnsPanel = document.getElementById('knowledge-columns-panel');
    const filtersForm = document.getElementById('knowledge-filters-form');
    const sortControl = document.getElementById('knowledge-grid-sort');
    const perPageControl = document.getElementById('knowledge-grid-per-page');
    const footerPerPageControl = document.getElementById('knowledge-footer-per-page');
    const pageHidden = document.getElementById('knowledge-page-hidden');
    const toggles = Array.from(document.querySelectorAll('#knowledge-columns-panel [data-col-toggle]'));
    const filtersStorageKey = 'knowledge_filters_expanded_v2';
    const booksModal = document.getElementById('knowledge-books-modal');
    const articlesModal = document.getElementById('knowledge-articles-modal');
    const openBooksOnLoad = <?php echo $knowledgeCompatOpenBooksModal ? 'true' : 'false'; ?>;
    const openArticlesOnLoad = <?php echo $knowledgeCompatOpenArticlesModal ? 'true' : 'false'; ?>;
    const createToggles = Array.from(document.querySelectorAll('[data-knowledge-create-toggle]'));
    const createCancels = Array.from(document.querySelectorAll('[data-knowledge-create-cancel]'));

    const syncOverlayBodyState = () => {
        const hasVisibleOverlay = [booksModal, articlesModal].some((node) => node instanceof HTMLElement && !node.classList.contains('hidden'));
        document.body.classList.toggle('overflow-hidden', hasVisibleOverlay);
    };
    const openKnowledgeModal = (modal) => {
        if (!(modal instanceof HTMLElement)) return;
        modal.classList.remove('hidden');
        syncOverlayBodyState();
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.mount(modal));
        }
    };
    const closeKnowledgeModal = (modal) => {
        if (!(modal instanceof HTMLElement)) return;
        modal.classList.add('hidden');
        syncOverlayBodyState();
    };

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) return;
        const booksTrigger = target.closest('[data-knowledge-open="books"]');
        if (booksTrigger) {
            openKnowledgeModal(booksModal);
            return;
        }
        const articlesTrigger = target.closest('[data-knowledge-open="articles"]');
        if (articlesTrigger) {
            openKnowledgeModal(articlesModal);
        }
    });
    document.querySelectorAll('[data-knowledge-modal-close="books"], [data-knowledge-modal-backdrop="books"]').forEach((node) => {
        node.addEventListener('click', () => closeKnowledgeModal(booksModal));
    });
    document.querySelectorAll('[data-knowledge-modal-close="articles"], [data-knowledge-modal-backdrop="articles"]').forEach((node) => {
        node.addEventListener('click', () => closeKnowledgeModal(articlesModal));
    });
    if (openBooksOnLoad) {
        openKnowledgeModal(booksModal);
    }
    if (openArticlesOnLoad) {
        openKnowledgeModal(articlesModal);
    }
    createToggles.forEach((node) => {
        node.addEventListener('click', () => {
            const key = String(node.getAttribute('data-knowledge-create-toggle') || '').trim();
            const panel = document.querySelector(`[data-knowledge-create-panel="${key}"]`);
            if (!(panel instanceof HTMLElement)) return;
            panel.classList.toggle('hidden');
        });
    });
    createCancels.forEach((node) => {
        node.addEventListener('click', () => {
            const key = String(node.getAttribute('data-knowledge-create-cancel') || '').trim();
            const panel = document.querySelector(`[data-knowledge-create-panel="${key}"]`);
            panel?.classList.add('hidden');
        });
    });

    const applyColumns = () => {
        toggles.forEach((checkbox) => {
            const key = String(checkbox.getAttribute('data-col-toggle') || '').trim();
            if (!key) return;
            document.querySelectorAll(`[data-grid-col="${key}"]`).forEach((node) => {
                node.classList.toggle('hidden', !checkbox.checked);
            });
        });
    };

    toggles.forEach((checkbox) => checkbox.addEventListener('change', applyColumns));
    applyColumns();

    const submitFilters = () => {
        if (!(filtersForm instanceof HTMLFormElement)) return;
        const hiddenSort = filtersForm.querySelector('input[name="sort"]');
        if (hiddenSort instanceof HTMLInputElement && sortControl instanceof HTMLSelectElement) {
            hiddenSort.value = String(sortControl.value || 'updated_desc');
        }
        const hiddenPerPage = filtersForm.querySelector('input[name="per_page"]');
        if (hiddenPerPage instanceof HTMLInputElement) {
            if (footerPerPageControl instanceof HTMLSelectElement && document.activeElement === footerPerPageControl) {
                hiddenPerPage.value = String(footerPerPageControl.value || '10');
            } else if (perPageControl instanceof HTMLSelectElement) {
                hiddenPerPage.value = String(perPageControl.value || '10');
            }
        }
        const params = new URLSearchParams(new FormData(filtersForm));
        openKnowledgeUrl(`admin.php?${params.toString()}`);
    };

    filtersForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        submitFilters();
    });
    sortControl?.addEventListener('change', submitFilters);
    perPageControl?.addEventListener('change', () => {
        if (pageHidden) pageHidden.value = '1';
        submitFilters();
    });
    footerPerPageControl?.addEventListener('change', () => {
        if (filtersForm instanceof HTMLFormElement) {
            const hiddenPerPage = filtersForm.querySelector('input[name="per_page"]');
            if (hiddenPerPage instanceof HTMLInputElement) {
                hiddenPerPage.value = String(footerPerPageControl.value || '10');
            }
        }
        if (pageHidden) pageHidden.value = '1';
        submitFilters();
    });

    const editorHolder = document.getElementById('knowledge-content-editor');
    const htmlField = document.getElementById('knowledge-content-html');
    const jsonField = document.getElementById('knowledge-content-json');
    const textField = document.getElementById('knowledge-content-text');
    const tagsInput = document.getElementById('knowledge-page-tags-input');
    const tagsCsvField = document.getElementById('knowledge-tag-names-csv');
    const stepsForm = document.getElementById('knowledge-steps-form');
    const stepsJsonField = document.getElementById('knowledge-steps-json');
    const stepsList = document.getElementById('knowledge-steps-list');
    const addStepBtn = document.getElementById('knowledge-step-add');
    const attachmentsForm = document.getElementById('knowledge-attachments-form');
    let knowledgeEditor = null;
    let knowledgeTagify = null;

    const tagsWhitelist = <?php echo json_encode(array_values(array_map(static function (array $tag): array {
        return [
            'value' => (string) ($tag['name'] ?? ''),
            'name' => (string) ($tag['name'] ?? ''),
            'id' => (int) ($tag['id'] ?? 0),
        ];
    }, $allTags)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const selectedTags = <?php echo json_encode(array_values(array_map(static function (array $tag): array {
        return [
            'value' => (string) ($tag['name'] ?? ''),
            'name' => (string) ($tag['name'] ?? ''),
            'id' => (int) ($tag['id'] ?? 0),
        ];
    }, $selectedPageTags)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    const syncTagsCsv = () => {
        if (!tagsCsvField) return;
        if (!knowledgeTagify) {
            tagsCsvField.value = '';
            return;
        }
        const values = (knowledgeTagify.value || [])
            .map((tag) => String(tag.value || tag.name || '').trim())
            .filter(Boolean);
        tagsCsvField.value = values.join(', ');
    };

    if (tagsInput && window.CoreTagify) {
        knowledgeTagify = window.CoreTagify.initInput(tagsInput, {
            whitelist: tagsWhitelist,
            tagTextProp: 'name',
            dropdownEnabled: 1
        });
        if (knowledgeTagify) {
            knowledgeTagify.settings.enforceWhitelist = false;
            knowledgeTagify.settings.dropdown.enabled = 1;
            knowledgeTagify.settings.dropdown.mapValueTo = 'name';
            if (selectedTags.length > 0) {
                knowledgeTagify.addTags(selectedTags);
            }
            knowledgeTagify.on('change', syncTagsCsv);
            syncTagsCsv();
        }
    }

    const renderStepRow = (step = {}) => {
        const wrapper = document.createElement('div');
        wrapper.className = 'rounded-2xl border border-secondary/10 bg-white/70 p-4 space-y-3';
        wrapper.setAttribute('data-step-row', '1');
        wrapper.innerHTML = `
            <input type="text" data-step-title="1" class="<?php echo ui_field_classes('text'); ?>" placeholder="Titulo del paso" value="${String(step.title || '').replace(/"/g, '&quot;')}">
            <textarea data-step-body="1" rows="3" class="<?php echo ui_field_classes('textarea'); ?>" placeholder="Detalle del paso">${String(step.body || '')}</textarea>
            <div class="flex items-center justify-between gap-3">
                <label class="inline-flex items-center gap-2 text-sm text-primary">
                    <input type="checkbox" data-step-required="1" class="<?php echo ui_field_classes('choice'); ?>" ${step.is_required ? 'checked' : ''}>
                    Obligatorio
                </label>
                <button type="button" class="<?php echo ui_button_classes('secondary', 'md'); ?>" data-step-remove="1">Quitar</button>
            </div>
        `;
        wrapper.querySelector('[data-step-remove="1"]')?.addEventListener('click', () => wrapper.remove());
        return wrapper;
    };

    addStepBtn?.addEventListener('click', () => {
        if (!stepsList) return;
        stepsList.appendChild(renderStepRow({}));
    });

    stepsForm?.addEventListener('submit', () => {
        if (!stepsJsonField || !stepsList) return;
        const payload = Array.from(stepsList.querySelectorAll('[data-step-row="1"]')).map((row) => ({
            title: String(row.querySelector('[data-step-title="1"]')?.value || '').trim(),
            body: String(row.querySelector('[data-step-body="1"]')?.value || '').trim(),
            is_required: !!row.querySelector('[data-step-required="1"]')?.checked
        })).filter((row) => row.title !== '');
        stepsJsonField.value = JSON.stringify(payload);
    });

    const initEditor = async () => {
        if (!editorHolder || !htmlField || !window.CoreRichEditor) return;
        try {
            knowledgeEditor = await window.CoreRichEditor.createEditor({
                holder: editorHolder,
                initialHtml: String(htmlField.value || ''),
                initialJson: String(jsonField?.value || ''),
                onChange: async () => {
                    if (!knowledgeEditor || !window.CoreRichEditor) return;
                    await window.CoreRichEditor.syncHidden(knowledgeEditor, htmlField, jsonField).catch(() => {});
                    if (textField) {
                        textField.value = String(htmlField.value || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
                    }
                }
            });
            await window.CoreRichEditor.syncHidden(knowledgeEditor, htmlField, jsonField).catch(() => {});
            if (textField) {
                textField.value = String(htmlField.value || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
            }
        } catch (_) {}
    };
    initEditor();

    document.querySelectorAll('form[data-knowledge-editor-form="1"]').forEach((form) => {
        form.addEventListener('submit', async () => {
            if (knowledgeEditor && window.CoreRichEditor) {
                await window.CoreRichEditor.syncHidden(knowledgeEditor, htmlField, jsonField).catch(() => {});
                if (textField) {
                    textField.value = String(htmlField?.value || '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
                }
            }
        });
    });

    if (attachmentsForm && window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
        window.requestAnimationFrame(() => window.CoreFilePond.mount(attachmentsForm));
    }
})();
</script>
