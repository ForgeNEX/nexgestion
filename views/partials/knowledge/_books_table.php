<?php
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
?>

<style>
    .knowledge-row-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        opacity: 1;
        transition: opacity .18s ease;
    }
    .knowledge-row-action-btn {
        width: 36px;
        height: 36px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(148,163,184,.16);
        border-radius: 6px;
        background: rgba(248,250,252,.92);
        color: #64748b;
        transition: color .18s ease, border-color .18s ease, background-color .18s ease, transform .18s ease, opacity .18s ease;
    }
    .knowledge-row-action-btn:hover {
        color: #0f172a;
        border-color: rgba(59,130,246,.22);
        background: #fff;
        transform: translateY(-1px);
    }
    .knowledge-row-action-btn svg { width: 16px; height: 16px; stroke: currentColor; }
    @media (min-width: 768px) {
        .knowledge-row-actions { opacity: 0; }
        .group:hover .knowledge-row-actions,
        .group:focus-within .knowledge-row-actions { opacity: 1; }
    }
</style>

<?php
$knowledgeBookFilterOptions = ['' => 'Todos los libros'];
foreach ($books as $book) {
    $knowledgeBookFilterOptions[(string) ((int) ($book['id'] ?? 0))] = (string) ($book['title'] ?? 'Libro');
}
$knowledgeArticleFilterOptions = ['' => 'Todos los artículos'];
foreach ($articles as $article) {
    $knowledgeArticleFilterOptions[(string) ((int) ($article['id'] ?? 0))] = trim((string) ($article['book_title'] ?? '') . ' / ' . (string) ($article['title'] ?? 'Artículo'));
}
$knowledgeStatusFilterOptions = ['' => 'Todos los estados'] + knowledge_status_options();
$knowledgeVisibilityFilterOptions = ['' => 'Todas las visibilidades'] + knowledge_visibility_options();

$coreListDefinition = new ListDefinition(
    'knowledge',
    'Conocimiento',
    [
        new ListColumn('id', 'ID', static fn(array $row): string => '', headerClass: 'bg-neutral/60 border-y border-secondary/10'),
        new ListColumn('libro', 'Libro', static fn(array $row): string => '', headerClass: 'bg-neutral/60 border-y border-secondary/10', sortValues: ['asc' => 'title_asc']),
        new ListColumn('resumen', 'Resumen', static fn(array $row): string => '', headerClass: 'bg-neutral/60 border-y border-secondary/10'),
        new ListColumn('indices', 'Artículos', static fn(array $row): string => '', headerClass: 'bg-neutral/60 border-y border-secondary/10'),
        new ListColumn('paginas', 'Páginas', static fn(array $row): string => '', headerClass: 'bg-neutral/60 border-y border-secondary/10'),
        new ListColumn('estado', 'Estado', static fn(array $row): string => '', headerClass: 'bg-neutral/60 border-y border-secondary/10', sortValues: ['asc' => 'status_asc']),
        new ListColumn('actualizado', 'Actualizado', static fn(array $row): string => '', headerClass: 'bg-neutral/60 border-y border-secondary/10', sortValues: ['desc' => 'updated_desc']),
        new ListColumn('acciones', 'Acciones', static fn(array $row): string => '', align: 'right', headerClass: 'bg-neutral/60 border-y border-secondary/10'),
    ],
    [
        new ListFilter('book_id', 'Libro', 'select', $knowledgeBookFilterOptions),
        new ListFilter('article_id', 'Artículo', 'select', $knowledgeArticleFilterOptions),
        new ListFilter('status', 'Estado', 'select', $knowledgeStatusFilterOptions),
        new ListFilter('visibility', 'Visibilidad', 'select', $knowledgeVisibilityFilterOptions),
    ],
    search: ListSearch::server('search', 'Buscar por libro, artículo o contenido...', ['book.title', 'article.title', 'page.content_text']),
    sort: new ListSort(['updated_desc' => 'Actualizado', 'title_asc' => 'Título', 'status_asc' => 'Estado'], 'updated_desc'),
    pagination: ListPagination::paged([10, 25, 50, 100], 10),
    navigation: new ListNavigation('router.php?view=knowledge&modo=lista', 'admin.php?view=knowledge&modo=lista'),
    surface: new ListSurface('knowledge', 'knowledge-grid-v2', contractVersion: 'v2')
);
$coreListState = new ListState(
    search: $search,
    filters: [
        'book_id' => $bookFilter > 0 ? (string) $bookFilter : '',
        'article_id' => $articleFilter > 0 ? (string) $articleFilter : '',
        'status' => $statusFilter,
        'visibility' => $visibilityFilter,
    ],
    sort: $sortMode,
    page: $knowledgePage,
    perPage: $knowledgePerPage
);
$coreListResult = new ListResult($knowledgeBookRows, $knowledgeBookTotal, 'No hay libros que coincidan con los filtros actuales.');

ob_start();
?>
<div class="grid gap-3 sm:grid-cols-2">
    <label class="space-y-2 text-sm text-secondary">Libro
        <select name="book_id" data-core-select data-core-select-search="true" class="<?php echo ui_field_classes('select'); ?>">
            <?php foreach ($knowledgeBookFilterOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (string) $bookFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
        </select>
    </label>
    <label class="space-y-2 text-sm text-secondary">Artículo
        <select name="article_id" data-core-select class="<?php echo ui_field_classes('select'); ?>">
            <?php foreach ($knowledgeArticleFilterOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (string) $articleFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
        </select>
    </label>
    <label class="space-y-2 text-sm text-secondary">Estado
        <select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
            <?php foreach ($knowledgeStatusFilterOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $statusFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
        </select>
    </label>
    <label class="space-y-2 text-sm text-secondary">Visibilidad
        <select name="visibility" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>">
            <?php foreach ($knowledgeVisibilityFilterOptions as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo $visibilityFilter === $value ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
        </select>
    </label>
</div>
<?php
$coreListFilterControlsHtml = trim((string) ob_get_clean());
ob_start();
include __DIR__ . '/_books_table_rows.php';
$coreListRowsHtml = trim((string) ob_get_clean());
// CRMUI-040: 8 columnas flexibles sin anchos fijos; ancho de confort reducido de 1180 a 960px
// tras compactar id/actualizado (monoespaciado) y la celda libro (título+descripción).
$coreListTableClass = 'w-full min-w-[960px] border-collapse text-left';
$coreListTableBodyClass = 'divide-y divide-secondary/10 bg-white';
$coreListModeNavHtml = '';
include __DIR__ . '/../core_list_complete.php';
?>
