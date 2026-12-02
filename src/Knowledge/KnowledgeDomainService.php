<?php
declare(strict_types=1);

namespace App\Knowledge;

use App\Storage\StorageManager;
use PDO;
use Throwable;

require_once __DIR__ . '/../../actions/knowledge/_knowledge_utils.php';

class KnowledgeDomainService
{
    public function __construct(
        private PDO $pdo,
        private int $viewerUserId = 0,
        private bool $canManageContent = false,
    ) {
        knowledge_bootstrap_schema($this->pdo);
    }

    public function listBooks(array $filters = []): array
    {
        $rows = knowledge_fetch_books($this->pdo);
        $search = trim((string) ($filters['q'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $visibility = trim((string) ($filters['visibility'] ?? ''));

        $rows = array_values(array_filter($rows, static function (array $row) use ($search, $status, $visibility): bool {
            if ($status !== '' && (string) ($row['status'] ?? '') !== $status) {
                return false;
            }
            if ($visibility !== '' && (string) ($row['visibility'] ?? '') !== $visibility) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $haystack = mb_strtolower(trim((string) (($row['title'] ?? '') . ' ' . ($row['description'] ?? ''))), 'UTF-8');
            return str_contains($haystack, mb_strtolower($search, 'UTF-8'));
        }));

        $rows = array_values(array_filter($rows, fn(array $row): bool => $this->canReadBook((int) ($row['id'] ?? 0))));
        return array_map(fn(array $row): array => $this->normalizeBook($row), $rows);
    }

    public function listArticles(array $filters = []): array
    {
        $rows = knowledge_fetch_articles($this->pdo);
        $search = trim((string) ($filters['q'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $visibility = trim((string) ($filters['visibility'] ?? ''));
        $bookId = (int) ($filters['book_id'] ?? 0);

        $rows = array_values(array_filter($rows, static function (array $row) use ($search, $status, $visibility, $bookId): bool {
            if ($bookId > 0 && (int) ($row['book_id'] ?? 0) !== $bookId) {
                return false;
            }
            if ($status !== '' && (string) ($row['status'] ?? '') !== $status) {
                return false;
            }
            if ($visibility !== '' && (string) ($row['visibility'] ?? '') !== $visibility) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $haystack = mb_strtolower(trim((string) (($row['title'] ?? '') . ' ' . ($row['summary'] ?? '') . ' ' . ($row['book_title'] ?? ''))), 'UTF-8');
            return str_contains($haystack, mb_strtolower($search, 'UTF-8'));
        }));

        $rows = array_values(array_filter($rows, fn(array $row): bool => $this->canReadArticle((int) ($row['id'] ?? 0))));
        return array_map(fn(array $row): array => $this->normalizeArticle($row), $rows);
    }

    public function listPages(array $filters = []): array
    {
        $rows = knowledge_fetch_pages($this->pdo, [
            'book_id' => (int) ($filters['book_id'] ?? 0),
            'article_id' => (int) ($filters['article_id'] ?? 0),
            'status' => (string) ($filters['status'] ?? ''),
            'visibility' => (string) ($filters['visibility'] ?? ''),
            'search' => (string) ($filters['q'] ?? ''),
        ]);

        $tag = trim((string) ($filters['tag'] ?? ''));
        if ($tag !== '') {
            $tag = knowledge_slugify($tag);
            $rows = array_values(array_filter($rows, function (array $row) use ($tag): bool {
                $pageId = (int) ($row['id'] ?? 0);
                if ($pageId <= 0) {
                    return false;
                }
                foreach (knowledge_fetch_page_tags($this->pdo, $pageId) as $pageTag) {
                    if ((string) ($pageTag['slug'] ?? '') === $tag) {
                        return true;
                    }
                }
                return false;
            }));
        }

        $rows = knowledge_filter_pages_for_user($this->pdo, $rows, $this->viewerUserId, $this->canManageContent);
        if (!$this->canManageContent) {
            $rows = array_map(fn(array $row): array => knowledge_apply_published_revision($this->pdo, $row), $rows);
        }
        return array_map(fn(array $row): array => $this->normalizePageListRow($row), $rows);
    }

    public function getPage(int $pageId): ?array
    {
        if ($pageId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT
                kp.*,
                kb.title AS book_title, kb.status AS book_status, kb.visibility AS book_visibility,
                ka.title AS article_title, ka.status AS article_status, ka.visibility AS article_visibility,
                u.name AS owner_name
            FROM knowledge_pages kp
            INNER JOIN knowledge_books kb ON kb.id = kp.book_id
            INNER JOIN knowledge_articles ka ON ka.id = kp.article_id
            LEFT JOIN users u ON u.id = kp.owner_user_id
            WHERE kp.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $pageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            return null;
        }

        if (!knowledge_user_can_read_page($this->pdo, $row, $this->viewerUserId, $this->canManageContent)) {
            return null;
        }
        if (!$this->canManageContent) {
            $row = knowledge_apply_published_revision($this->pdo, $row);
        }
        return $this->normalizePageDetail($row);
    }

    public function createBook(array $payload, int $actorUserId): array
    {
        $title = trim((string) ($payload['title'] ?? ''));
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El título de la biblioteca es obligatorio.'];
        }

        $description = trim((string) ($payload['description'] ?? ''));
        $status = knowledge_normalize_status((string) ($payload['status'] ?? 'draft'));
        if ($status === 'published') {
            return ['ok' => false, 'status' => 422, 'error' => 'Guarda primero el borrador y publícalo mediante «Publicar revisión».'];
        }
        $visibility = knowledge_normalize_visibility((string) ($payload['visibility'] ?? 'internal'));
        $ownerUserId = max(0, (int) ($payload['owner_user_id'] ?? 0));
        $slug = $this->resolveBookSlug((string) ($payload['slug'] ?? $title), 0);

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO knowledge_books (
                    slug, title, description, status, visibility,
                    owner_user_id, created_by_user_id, updated_by_user_id, published_at, created_at, updated_at
                ) VALUES (
                    :slug, :title, :description, :status, :visibility,
                    :owner_user_id, :created_by_user_id, :updated_by_user_id, :published_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':slug' => $slug,
                ':title' => $title,
                ':description' => $description !== '' ? $description : null,
                ':status' => $status,
                ':visibility' => $visibility,
                ':owner_user_id' => $ownerUserId,
                ':created_by_user_id' => $actorUserId,
                ':updated_by_user_id' => $actorUserId,
                ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
            ]);
            $bookId = (int) $this->pdo->lastInsertId();
            knowledge_append_activity($this->pdo, 'book', $bookId, 'book.created', $actorUserId, ['title' => $title]);
            return ['ok' => true, 'status' => 201, 'data' => $this->getBook($bookId)];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/createBook: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo crear la biblioteca.'];
        }
    }

    public function updateBook(int $bookId, array $payload, int $actorUserId): array
    {
        $current = $this->getBook($bookId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Biblioteca no encontrada.'];
        }

        $title = trim((string) ($payload['title'] ?? $current['title']));
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El título de la biblioteca es obligatorio.'];
        }

        $description = trim((string) ($payload['description'] ?? ($current['description'] ?? '')));
        $status = array_key_exists('status', $payload) ? knowledge_normalize_status((string) $payload['status']) : (string) $current['status'];
        if ($status === 'published' && (string) ($current['status'] ?? '') !== 'published') {
            return ['ok' => false, 'status' => 422, 'error' => 'Guarda primero el borrador y publícalo mediante «Publicar revisión».'];
        }
        $visibility = array_key_exists('visibility', $payload) ? knowledge_normalize_visibility((string) $payload['visibility']) : (string) $current['visibility'];
        $ownerUserId = array_key_exists('owner_user_id', $payload) ? max(0, (int) $payload['owner_user_id']) : (int) ($current['owner_user_id'] ?? 0);
        $slug = $this->resolveBookSlug((string) ($payload['slug'] ?? $title), $bookId);

        try {
            $stmt = $this->pdo->prepare("
                UPDATE knowledge_books
                SET slug = :slug,
                    title = :title,
                    description = :description,
                    status = :status,
                    visibility = :visibility,
                    owner_user_id = :owner_user_id,
                    updated_by_user_id = :updated_by_user_id,
                    published_at = :published_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                ':id' => $bookId,
                ':slug' => $slug,
                ':title' => $title,
                ':description' => $description !== '' ? $description : null,
                ':status' => $status,
                ':visibility' => $visibility,
                ':owner_user_id' => $ownerUserId,
                ':updated_by_user_id' => $actorUserId,
                ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
            ]);
            knowledge_append_activity($this->pdo, 'book', $bookId, 'book.updated', $actorUserId, ['title' => $title]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getBook($bookId)];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/updateBook: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo actualizar la biblioteca.'];
        }
    }

    public function createArticle(array $payload, int $actorUserId): array
    {
        $bookId = max(0, (int) ($payload['book_id'] ?? 0));
        $title = trim((string) ($payload['title'] ?? ''));
        if ($bookId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'Debes elegir una biblioteca.'];
        }
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El título del artículo es obligatorio.'];
        }
        if (!$this->bookExists($bookId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'La biblioteca seleccionada no existe.'];
        }

        $summary = trim((string) ($payload['summary'] ?? ''));
        $status = knowledge_normalize_status((string) ($payload['status'] ?? 'draft'));
        $visibility = knowledge_normalize_visibility((string) ($payload['visibility'] ?? 'internal'));
        $publicationError = knowledge_validate_article_publication($this->pdo, $bookId, $status, $visibility);
        if ($publicationError !== null) {
            return ['ok' => false, 'status' => 422, 'error' => $publicationError];
        }
        $ownerUserId = max(0, (int) ($payload['owner_user_id'] ?? 0));
        $slug = $this->resolveArticleSlug((string) ($payload['slug'] ?? $title), $bookId, 0);
        $sortOrder = $this->nextArticleSortOrder($bookId);

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO knowledge_articles (
                    book_id, slug, title, summary, status, visibility, sort_order,
                    owner_user_id, created_by_user_id, updated_by_user_id, published_at, created_at, updated_at
                ) VALUES (
                    :book_id, :slug, :title, :summary, :status, :visibility, :sort_order,
                    :owner_user_id, :created_by_user_id, :updated_by_user_id, :published_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':book_id' => $bookId,
                ':slug' => $slug,
                ':title' => $title,
                ':summary' => $summary !== '' ? $summary : null,
                ':status' => $status,
                ':visibility' => $visibility,
                ':sort_order' => $sortOrder,
                ':owner_user_id' => $ownerUserId,
                ':created_by_user_id' => $actorUserId,
                ':updated_by_user_id' => $actorUserId,
                ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
            ]);
            $articleId = (int) $this->pdo->lastInsertId();
            knowledge_append_activity($this->pdo, 'article', $articleId, 'article.created', $actorUserId, ['title' => $title]);
            return ['ok' => true, 'status' => 201, 'data' => $this->getArticle($articleId)];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/createArticle: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo crear el artículo.'];
        }
    }

    public function updateArticle(int $articleId, array $payload, int $actorUserId): array
    {
        $current = $this->getArticle($articleId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Artículo no encontrado.'];
        }

        $bookId = array_key_exists('book_id', $payload) ? max(0, (int) $payload['book_id']) : (int) ($current['book_id'] ?? 0);
        $title = trim((string) ($payload['title'] ?? $current['title']));
        if ($bookId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'Debes elegir una biblioteca.'];
        }
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El título del artículo es obligatorio.'];
        }
        if (!$this->bookExists($bookId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'La biblioteca seleccionada no existe.'];
        }

        $summary = trim((string) ($payload['summary'] ?? ($current['summary'] ?? '')));
        $status = array_key_exists('status', $payload) ? knowledge_normalize_status((string) $payload['status']) : (string) $current['status'];
        $visibility = array_key_exists('visibility', $payload) ? knowledge_normalize_visibility((string) $payload['visibility']) : (string) $current['visibility'];
        $publicationError = knowledge_validate_article_publication($this->pdo, $bookId, $status, $visibility);
        if ($publicationError !== null) {
            return ['ok' => false, 'status' => 422, 'error' => $publicationError];
        }
        $ownerUserId = array_key_exists('owner_user_id', $payload) ? max(0, (int) $payload['owner_user_id']) : (int) ($current['owner_user_id'] ?? 0);
        $slug = $this->resolveArticleSlug((string) ($payload['slug'] ?? $title), $bookId, $articleId);

        try {
            $stmt = $this->pdo->prepare("
                UPDATE knowledge_articles
                SET book_id = :book_id,
                    slug = :slug,
                    title = :title,
                    summary = :summary,
                    status = :status,
                    visibility = :visibility,
                    owner_user_id = :owner_user_id,
                    updated_by_user_id = :updated_by_user_id,
                    published_at = :published_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                ':id' => $articleId,
                ':book_id' => $bookId,
                ':slug' => $slug,
                ':title' => $title,
                ':summary' => $summary !== '' ? $summary : null,
                ':status' => $status,
                ':visibility' => $visibility,
                ':owner_user_id' => $ownerUserId,
                ':updated_by_user_id' => $actorUserId,
                ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
            ]);
            knowledge_append_activity($this->pdo, 'article', $articleId, 'article.updated', $actorUserId, ['title' => $title]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getArticle($articleId)];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/updateArticle: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo actualizar el artículo.'];
        }
    }

    public function createPage(array $payload, int $actorUserId): array
    {
        $bookId = max(0, (int) ($payload['book_id'] ?? 0));
        $articleId = max(0, (int) ($payload['article_id'] ?? 0));
        $title = trim((string) ($payload['title'] ?? ''));
        if ($bookId <= 0 || $articleId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'Debes elegir biblioteca y artículo.'];
        }
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El título de la página es obligatorio.'];
        }
        if (!$this->articleBelongsToBook($articleId, $bookId)) {
            return ['ok' => false, 'status' => 422, 'error' => 'El artículo seleccionado no pertenece a la biblioteca indicada.'];
        }

        $summary = trim((string) ($payload['summary'] ?? ''));
        $status = knowledge_normalize_status((string) ($payload['status'] ?? 'draft'));
        $visibility = knowledge_normalize_visibility((string) ($payload['visibility'] ?? 'internal'));
        $ownerUserId = max(0, (int) ($payload['owner_user_id'] ?? 0));
        $contentHtml = knowledge_sanitize_html((string) ($payload['content_html'] ?? ''));
        $contentJson = trim((string) ($payload['content_json'] ?? ''));
        $pageType = knowledge_normalize_page_type((string) ($payload['page_type'] ?? 'general'));
        $reviewDueAt = knowledge_normalize_iso_date((string) ($payload['review_due_at'] ?? ''));
        $expiresAt = knowledge_normalize_iso_date((string) ($payload['expires_at'] ?? ''));
        $contentHtml = $contentHtml !== '' ? $contentHtml : knowledge_page_template_html($pageType);
        $contentText = knowledge_normalize_content_text($contentHtml, (string) ($payload['content_text'] ?? ''));
        $slug = $this->resolvePageSlug((string) ($payload['slug'] ?? $title), $articleId, 0);
        $sortOrder = $this->nextPageSortOrder($articleId);
        $publicationError = knowledge_validate_page_publication($this->pdo, $bookId, $articleId, $status, $visibility);
        if ($publicationError !== null) {
            return ['ok' => false, 'status' => 422, 'error' => $publicationError];
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO knowledge_pages (
                    book_id, article_id, slug, title, summary, status, visibility, sort_order,
                    content_html, content_json, content_text,
                    page_type, review_due_at, expires_at,
                    owner_user_id, created_by_user_id, updated_by_user_id, published_at, created_at, updated_at
                ) VALUES (
                    :book_id, :article_id, :slug, :title, :summary, :status, :visibility, :sort_order,
                    :content_html, :content_json, :content_text,
                    :page_type, :review_due_at, :expires_at,
                    :owner_user_id, :created_by_user_id, :updated_by_user_id, :published_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':book_id' => $bookId,
                ':article_id' => $articleId,
                ':slug' => $slug,
                ':title' => $title,
                ':summary' => $summary !== '' ? $summary : null,
                ':status' => $status,
                ':visibility' => $visibility,
                ':sort_order' => $sortOrder,
                ':content_html' => $contentHtml !== '' ? $contentHtml : null,
                ':content_json' => $contentJson !== '' ? $contentJson : null,
                ':content_text' => $contentText !== '' ? $contentText : null,
                ':page_type' => $pageType,
                ':review_due_at' => $reviewDueAt,
                ':expires_at' => $expiresAt,
                ':owner_user_id' => $ownerUserId,
                ':created_by_user_id' => $actorUserId,
                ':updated_by_user_id' => $actorUserId,
                ':published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
            ]);
            $pageId = (int) $this->pdo->lastInsertId();
            knowledge_append_activity($this->pdo, 'page', $pageId, 'page.created', $actorUserId, ['title' => $title]);
            return ['ok' => true, 'status' => 201, 'data' => $this->getPage($pageId)];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/createPage: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo crear la página.'];
        }
    }

    public function updatePage(int $pageId, array $payload, int $actorUserId): array
    {
        $current = $this->getPage($pageId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Página no encontrada.'];
        }

        $bookId = array_key_exists('book_id', $payload) ? max(0, (int) $payload['book_id']) : (int) ($current['book_id'] ?? 0);
        $articleId = array_key_exists('article_id', $payload) ? max(0, (int) $payload['article_id']) : (int) ($current['article_id'] ?? 0);
        $title = trim((string) ($payload['title'] ?? $current['title']));
        if ($bookId <= 0 || $articleId <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'Debes elegir biblioteca y artículo.'];
        }
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El título de la página es obligatorio.'];
        }
        if (!$this->articleBelongsToBook($articleId, $bookId)) {
            return ['ok' => false, 'status' => 422, 'error' => 'El artículo seleccionado no pertenece a la biblioteca indicada.'];
        }

        $summary = trim((string) ($payload['summary'] ?? ($current['summary'] ?? '')));
        $status = array_key_exists('status', $payload) ? knowledge_normalize_status((string) $payload['status']) : (string) $current['status'];
        $visibility = array_key_exists('visibility', $payload) ? knowledge_normalize_visibility((string) $payload['visibility']) : (string) $current['visibility'];
        $ownerUserId = array_key_exists('owner_user_id', $payload) ? max(0, (int) $payload['owner_user_id']) : (int) ($current['owner_user_id'] ?? 0);
        $contentHtml = knowledge_sanitize_html((string) ($payload['content_html'] ?? ($current['content_html'] ?? '')));
        $contentJson = trim((string) ($payload['content_json'] ?? ($current['content_json'] ?? '')));
        $pageType = array_key_exists('page_type', $payload) ? knowledge_normalize_page_type((string) $payload['page_type']) : (string) ($current['page_type'] ?? 'general');
        $reviewDueAt = array_key_exists('review_due_at', $payload) ? knowledge_normalize_iso_date((string) $payload['review_due_at']) : (($current['review_due_at'] ?? null) ?: null);
        $expiresAt = array_key_exists('expires_at', $payload) ? knowledge_normalize_iso_date((string) $payload['expires_at']) : (($current['expires_at'] ?? null) ?: null);
        $contentText = knowledge_normalize_content_text($contentHtml, (string) ($payload['content_text'] ?? ($current['content_text'] ?? '')));
        $slug = $this->resolvePageSlug((string) ($payload['slug'] ?? $title), $articleId, $pageId);
        $publicationError = knowledge_validate_page_publication($this->pdo, $bookId, $articleId, $status, $visibility);
        if ($publicationError !== null) {
            return ['ok' => false, 'status' => 422, 'error' => $publicationError];
        }

        try {
            $stmt = $this->pdo->prepare("
                UPDATE knowledge_pages
                SET book_id = :book_id,
                    article_id = :article_id,
                    slug = :slug,
                    title = :title,
                    summary = :summary,
                    status = :status,
                    visibility = :visibility,
                    content_html = :content_html,
                    content_json = :content_json,
                    content_text = :content_text,
                    page_type = :page_type,
                    review_due_at = :review_due_at,
                    expires_at = :expires_at,
                    owner_user_id = :owner_user_id,
                    updated_by_user_id = :updated_by_user_id,
                    published_at = :published_at,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                ':id' => $pageId,
                ':book_id' => $bookId,
                ':article_id' => $articleId,
                ':slug' => $slug,
                ':title' => $title,
                ':summary' => $summary !== '' ? $summary : null,
                ':status' => $status,
                ':visibility' => $visibility,
                ':content_html' => $contentHtml !== '' ? $contentHtml : null,
                ':content_json' => $contentJson !== '' ? $contentJson : null,
                ':content_text' => $contentText !== '' ? $contentText : null,
                ':page_type' => $pageType,
                ':review_due_at' => $reviewDueAt,
                ':expires_at' => $expiresAt,
                ':owner_user_id' => $ownerUserId,
                ':updated_by_user_id' => $actorUserId,
                ':published_at' => $status === 'published' ? ($current['published_at'] ?? null) : null,
            ]);
            knowledge_append_activity($this->pdo, 'page', $pageId, 'page.updated', $actorUserId, ['title' => $title]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getPage($pageId)];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/updatePage: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo actualizar la página.'];
        }
    }

    public function publishPage(int $pageId, string $publicationNote, int $actorUserId): array
    {
        $result = knowledge_publish_page($this->pdo, $pageId, $actorUserId, $publicationNote);
        if (!($result['ok'] ?? false)) {
            return ['ok' => false, 'status' => 422, 'error' => (string) ($result['error'] ?? 'No se pudo publicar la revisión.')];
        }
        return ['ok' => true, 'status' => 200, 'data' => $this->getPage($pageId)];
    }

    public function savePageSteps(int $pageId, array $steps, int $actorUserId): array
    {
        if (!$this->pageExists($pageId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'La página seleccionada no existe.'];
        }

        $normalized = [];
        foreach ($steps as $row) {
            if (!is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $body = trim((string) ($row['body'] ?? ''));
            $normalized[] = [
                'title' => mb_substr($title, 0, 191, 'UTF-8'),
                'body' => $body !== '' ? $body : null,
                'is_required' => !empty($row['is_required']) ? 1 : 0,
            ];
        }

        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare('DELETE FROM knowledge_page_steps WHERE page_id = :page_id')->execute([':page_id' => $pageId]);
            $insert = $this->pdo->prepare("
                INSERT INTO knowledge_page_steps (
                    page_id, title, body, sort_order, is_required, is_active, created_at, updated_at
                ) VALUES (
                    :page_id, :title, :body, :sort_order, :is_required, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $sortOrder = 10;
            foreach ($normalized as $step) {
                $insert->execute([
                    ':page_id' => $pageId,
                    ':title' => $step['title'],
                    ':body' => $step['body'],
                    ':sort_order' => $sortOrder,
                    ':is_required' => $step['is_required'],
                ]);
                $sortOrder += 10;
            }
            $this->pdo->commit();
            knowledge_append_activity($this->pdo, 'page', $pageId, 'page.steps_saved', $actorUserId, ['count' => count($normalized)]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getPage($pageId)];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('KnowledgeDomainService/savePageSteps: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudieron guardar los pasos.'];
        }
    }

    public function savePageTags(int $pageId, array $tags, int $actorUserId): array
    {
        if (!$this->pageExists($pageId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'La página seleccionada no existe.'];
        }

        $normalized = [];
        foreach ($tags as $tag) {
            $name = mb_substr(trim((string) $tag), 0, 191, 'UTF-8');
            if ($name === '') {
                continue;
            }
            $slug = knowledge_slugify($name);
            if ($slug === '') {
                continue;
            }
            $normalized[$slug] = $name;
        }

        try {
            $this->pdo->beginTransaction();
            $tagIds = [];
            $selectTag = $this->pdo->prepare('SELECT id FROM knowledge_tags WHERE slug = :slug LIMIT 1');
            $insertTag = $this->pdo->prepare("
                INSERT INTO knowledge_tags (slug, name, color, created_at, updated_at)
                VALUES (:slug, :name, NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ");
            foreach ($normalized as $slug => $name) {
                $selectTag->execute([':slug' => $slug]);
                $tagId = (int) ($selectTag->fetchColumn() ?: 0);
                if ($tagId <= 0) {
                    $insertTag->execute([':slug' => $slug, ':name' => $name]);
                    $tagId = (int) $this->pdo->lastInsertId();
                }
                if ($tagId > 0) {
                    $tagIds[] = $tagId;
                }
            }

            $this->pdo->prepare("DELETE FROM knowledge_tag_links WHERE entity_type = 'page' AND entity_id = :page_id")
                ->execute([':page_id' => $pageId]);

            if ($tagIds !== []) {
                $insertLink = $this->pdo->prepare("
                    INSERT INTO knowledge_tag_links (tag_id, entity_type, entity_id, created_at)
                    VALUES (:tag_id, 'page', :entity_id, CURRENT_TIMESTAMP)
                ");
                foreach ($tagIds as $tagId) {
                    $insertLink->execute([
                        ':tag_id' => $tagId,
                        ':entity_id' => $pageId,
                    ]);
                }
            }

            $this->pdo->commit();
            knowledge_append_activity($this->pdo, 'page', $pageId, 'page.tags_saved', $actorUserId, ['count' => count($tagIds)]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getPage($pageId)];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('KnowledgeDomainService/savePageTags: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudieron guardar los tags.'];
        }
    }

    public function saveBookMembers(int $bookId, array $memberIds, int $actorUserId): array
    {
        if (!$this->bookExists($bookId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Biblioteca no encontrada.'];
        }

        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare('DELETE FROM knowledge_book_members WHERE book_id = :book_id')->execute([':book_id' => $bookId]);
            $insert = $this->pdo->prepare("
                INSERT INTO knowledge_book_members (book_id, user_id, role, created_at)
                VALUES (:book_id, :user_id, 'editor', CURRENT_TIMESTAMP)
            ");
            $seen = [];
            foreach ($memberIds as $memberIdRaw) {
                $memberId = max(0, (int) $memberIdRaw);
                if ($memberId <= 0 || isset($seen[$memberId])) {
                    continue;
                }
                $seen[$memberId] = true;
                $insert->execute([
                    ':book_id' => $bookId,
                    ':user_id' => $memberId,
                ]);
            }
            $this->pdo->commit();
            knowledge_append_activity($this->pdo, 'book', $bookId, 'book.members_saved', $actorUserId, ['count' => count($seen)]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getBook($bookId)];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('KnowledgeDomainService/saveBookMembers: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudieron guardar los miembros de la biblioteca.'];
        }
    }

    public function saveArticleMembers(int $articleId, array $memberIds, int $actorUserId): array
    {
        if (!$this->articleExists($articleId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Artículo no encontrado.'];
        }

        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare('DELETE FROM knowledge_article_members WHERE article_id = :article_id')->execute([':article_id' => $articleId]);
            $insert = $this->pdo->prepare("
                INSERT INTO knowledge_article_members (article_id, user_id, role, created_at)
                VALUES (:article_id, :user_id, 'editor', CURRENT_TIMESTAMP)
            ");
            $seen = [];
            foreach ($memberIds as $memberIdRaw) {
                $memberId = max(0, (int) $memberIdRaw);
                if ($memberId <= 0 || isset($seen[$memberId])) {
                    continue;
                }
                $seen[$memberId] = true;
                $insert->execute([
                    ':article_id' => $articleId,
                    ':user_id' => $memberId,
                ]);
            }
            $this->pdo->commit();
            knowledge_append_activity($this->pdo, 'article', $articleId, 'article.members_saved', $actorUserId, ['count' => count($seen)]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getArticle($articleId)];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('KnowledgeDomainService/saveArticleMembers: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudieron guardar los miembros del artículo.'];
        }
    }

    public function saveBookPortalAccess(int $bookId, array $clientIds, int $actorUserId): array
    {
        if (!$this->bookExists($bookId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Biblioteca no encontrada.'];
        }

        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare('DELETE FROM knowledge_portal_access WHERE book_id = :book_id AND article_id IS NULL')
                ->execute([':book_id' => $bookId]);
            $insert = $this->pdo->prepare("
                INSERT INTO knowledge_portal_access (
                    client_id, book_id, article_id, granted_by_user_id, created_at
                ) VALUES (
                    :client_id, :book_id, NULL, :granted_by_user_id, CURRENT_TIMESTAMP
                )
            ");
            $seen = [];
            foreach ($clientIds as $clientIdRaw) {
                $clientId = max(0, (int) $clientIdRaw);
                if ($clientId <= 0 || isset($seen[$clientId])) {
                    continue;
                }
                $seen[$clientId] = true;
                $insert->execute([
                    ':client_id' => $clientId,
                    ':book_id' => $bookId,
                    ':granted_by_user_id' => $actorUserId,
                ]);
            }
            $this->pdo->commit();
            knowledge_append_activity($this->pdo, 'book', $bookId, 'book.portal_access_saved', $actorUserId, ['count' => count($seen)]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getBook($bookId)];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('KnowledgeDomainService/saveBookPortalAccess: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo guardar la publicación portal de la biblioteca.'];
        }
    }

    public function saveArticlePortalAccess(int $articleId, array $clientIds, int $actorUserId): array
    {
        $article = $this->getArticle($articleId);
        if (!$article) {
            return ['ok' => false, 'status' => 404, 'error' => 'Artículo no encontrado.'];
        }

        $bookId = (int) ($article['book_id'] ?? 0);
        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare('DELETE FROM knowledge_portal_access WHERE article_id = :article_id')
                ->execute([':article_id' => $articleId]);
            $insert = $this->pdo->prepare("
                INSERT INTO knowledge_portal_access (
                    client_id, book_id, article_id, granted_by_user_id, created_at
                ) VALUES (
                    :client_id, :book_id, :article_id, :granted_by_user_id, CURRENT_TIMESTAMP
                )
            ");
            $seen = [];
            foreach ($clientIds as $clientIdRaw) {
                $clientId = max(0, (int) $clientIdRaw);
                if ($clientId <= 0 || isset($seen[$clientId])) {
                    continue;
                }
                $seen[$clientId] = true;
                $insert->execute([
                    ':client_id' => $clientId,
                    ':book_id' => $bookId,
                    ':article_id' => $articleId,
                    ':granted_by_user_id' => $actorUserId,
                ]);
            }
            $this->pdo->commit();
            knowledge_append_activity($this->pdo, 'article', $articleId, 'article.portal_access_saved', $actorUserId, ['count' => count($seen)]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getArticle($articleId)];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('KnowledgeDomainService/saveArticlePortalAccess: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo guardar la publicación portal del artículo.'];
        }
    }

    public function deleteBook(int $bookId, int $actorUserId): array
    {
        if (!$this->bookExists($bookId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Biblioteca no encontrada.'];
        }

        $childStmt = $this->pdo->prepare('SELECT COUNT(*) FROM knowledge_articles WHERE book_id = :book_id');
        $childStmt->execute([':book_id' => $bookId]);
        if ((int) $childStmt->fetchColumn() > 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'No puedes eliminar una biblioteca con artículos asignados.'];
        }

        try {
            $stmt = $this->pdo->prepare('DELETE FROM knowledge_books WHERE id = :id');
            $stmt->execute([':id' => $bookId]);
            knowledge_append_activity($this->pdo, 'book', $bookId, 'book.deleted', $actorUserId, []);
            return ['ok' => true, 'status' => 200, 'data' => ['id' => $bookId, 'deleted' => true]];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/deleteBook: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo eliminar la biblioteca.'];
        }
    }

    public function deleteArticle(int $articleId, int $actorUserId): array
    {
        if (!$this->articleExists($articleId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Artículo no encontrado.'];
        }

        $childStmt = $this->pdo->prepare('SELECT COUNT(*) FROM knowledge_pages WHERE article_id = :article_id');
        $childStmt->execute([':article_id' => $articleId]);
        if ((int) $childStmt->fetchColumn() > 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'No puedes eliminar un artículo con páginas asignadas.'];
        }

        try {
            $stmt = $this->pdo->prepare('DELETE FROM knowledge_articles WHERE id = :id');
            $stmt->execute([':id' => $articleId]);
            knowledge_append_activity($this->pdo, 'article', $articleId, 'article.deleted', $actorUserId, []);
            return ['ok' => true, 'status' => 200, 'data' => ['id' => $articleId, 'deleted' => true]];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/deleteArticle: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo eliminar el artículo.'];
        }
    }

    public function deletePage(int $pageId, int $actorUserId): array
    {
        if (!$this->pageExists($pageId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Página no encontrada.'];
        }

        $stepsStmt = $this->pdo->prepare('SELECT COUNT(*) FROM knowledge_page_steps WHERE page_id = :page_id');
        $stepsStmt->execute([':page_id' => $pageId]);
        if ((int) $stepsStmt->fetchColumn() > 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'No puedes eliminar una página que todavía tiene pasos.'];
        }

        try {
            $stmt = $this->pdo->prepare('DELETE FROM knowledge_pages WHERE id = :id');
            $stmt->execute([':id' => $pageId]);
            knowledge_append_activity($this->pdo, 'page', $pageId, 'page.deleted', $actorUserId, []);
            return ['ok' => true, 'status' => 200, 'data' => ['id' => $pageId, 'deleted' => true]];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/deletePage: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo eliminar la página.'];
        }
    }

    public function updatePageOrder(int $pageId, int $sortOrder, int $actorUserId): array
    {
        if (!$this->pageExists($pageId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Página no encontrada.'];
        }

        try {
            $stmt = $this->pdo->prepare("
                UPDATE knowledge_pages
                SET sort_order = :sort_order,
                    updated_by_user_id = :updated_by_user_id,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $stmt->execute([
                ':id' => $pageId,
                ':sort_order' => max(1, $sortOrder),
                ':updated_by_user_id' => $actorUserId,
            ]);
            knowledge_append_activity($this->pdo, 'page', $pageId, 'page.reordered', $actorUserId, ['sort_order' => max(1, $sortOrder)]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getPage($pageId)];
        } catch (Throwable $e) {
            error_log('KnowledgeDomainService/updatePageOrder: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo actualizar el orden de la página.'];
        }
    }

    public function listPageRevisions(int $pageId): array
    {
        if (!$this->canManageContent) {
            return ['ok' => false, 'status' => 403, 'error' => 'Solo los editores pueden consultar el historial de revisiones.'];
        }
        if ($this->getPage($pageId) === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Página no encontrada.'];
        }

        $stmt = $this->pdo->prepare("
            SELECT r.*, u.name AS saved_by_name
            FROM knowledge_page_revisions r
            LEFT JOIN users u ON u.id = r.saved_by_user_id
            WHERE r.page_id = :page_id
            ORDER BY r.revision_no DESC, r.id DESC
        ");
        $stmt->execute([':page_id' => $pageId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'page_id' => $pageId,
                'items' => array_map(static fn(array $row): array => [
                    'id' => (int) ($row['id'] ?? 0),
                    'page_id' => (int) ($row['page_id'] ?? 0),
                    'revision_no' => (int) ($row['revision_no'] ?? 0),
                    'title' => (string) ($row['title'] ?? ''),
                    'summary' => (string) ($row['summary'] ?? ''),
                    'saved_by_user_id' => (int) ($row['saved_by_user_id'] ?? 0),
                    'saved_by_name' => (string) ($row['saved_by_name'] ?? ''),
                    'saved_at' => (string) ($row['saved_at'] ?? ''),
                ], $rows),
            ],
        ];
    }

    public function restorePageRevision(int $pageId, int $revisionId, int $actorUserId): array
    {
        if (!$this->pageExists($pageId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Página no encontrada.'];
        }

        $stmt = $this->pdo->prepare("
            SELECT *
            FROM knowledge_page_revisions
            WHERE id = :id
              AND page_id = :page_id
            LIMIT 1
        ");
        $stmt->execute([
            ':id' => $revisionId,
            ':page_id' => $pageId,
        ]);
        $revision = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$revision) {
            return ['ok' => false, 'status' => 404, 'error' => 'Revisión no encontrada para la página indicada.'];
        }

        try {
            $this->pdo->beginTransaction();
            $this->snapshotPageRevision($pageId, $actorUserId);
            $update = $this->pdo->prepare("
                UPDATE knowledge_pages
                SET title = :title,
                    summary = :summary,
                    content_html = :content_html,
                    content_json = :content_json,
                    content_text = :content_text,
                    updated_by_user_id = :updated_by_user_id,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");
            $update->execute([
                ':id' => $pageId,
                ':title' => (string) ($revision['title'] ?? ''),
                ':summary' => $revision['summary'] !== null ? (string) $revision['summary'] : null,
                ':content_html' => $revision['content_html'] !== null ? (string) $revision['content_html'] : null,
                ':content_json' => $revision['content_json'] !== null ? (string) $revision['content_json'] : null,
                ':content_text' => $revision['content_text'] !== null ? (string) $revision['content_text'] : null,
                ':updated_by_user_id' => $actorUserId,
            ]);
            $this->pdo->commit();
            knowledge_append_activity($this->pdo, 'page', $pageId, 'page.revision_restored', $actorUserId, [
                'revision_id' => (int) ($revision['id'] ?? 0),
                'revision_no' => (int) ($revision['revision_no'] ?? 0),
            ]);
            return ['ok' => true, 'status' => 200, 'data' => $this->getPage($pageId)];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('KnowledgeDomainService/restorePageRevision: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo restaurar la revisión.'];
        }
    }

    public function uploadPageAttachment(int $pageId, array $file, int $actorUserId): array
    {
        if (!$this->pageExists($pageId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Página no encontrada.'];
        }

        $result = knowledge_store_uploaded_attachment($this->pdo, dirname(__DIR__, 2), $pageId, $file, $actorUserId);
        if (!($result['ok'] ?? false)) {
            return ['ok' => false, 'status' => 422, 'error' => (string) ($result['error'] ?? 'No se pudo subir el adjunto.')];
        }

        $attachmentId = (int) ($result['attachment_id'] ?? 0);
        return ['ok' => true, 'status' => 201, 'data' => $this->getAttachment($attachmentId)];
    }

    public function uploadPageAttachmentFromBase64(int $pageId, string $originalName, string $contentBase64, ?string $mimeType, int $actorUserId): array
    {
        if (!$this->pageExists($pageId)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Página no encontrada.'];
        }

        $originalName = mb_substr(trim($originalName), 0, 255, 'UTF-8');
        if ($originalName === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El nombre del adjunto es obligatorio.'];
        }

        if (preg_match('#^data:[^;]+;base64,#', $contentBase64) === 1) {
            $parts = explode(',', $contentBase64, 2);
            $contentBase64 = (string) ($parts[1] ?? '');
        }
        $binary = base64_decode($contentBase64, true);
        if (!is_string($binary) || $binary === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El contenido base64 del adjunto no es válido.'];
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'kna_');
        if (!is_string($tmpPath) || $tmpPath === '') {
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo preparar el adjunto temporal.'];
        }

        try {
            file_put_contents($tmpPath, $binary);
            return $this->storeAttachmentFromPath($pageId, $tmpPath, $originalName, strlen($binary), $mimeType, $actorUserId);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    public function attachmentDownloadPayload(int $attachmentId): array
    {
        $attachment = $this->getAttachment($attachmentId);
        if ($attachment === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Adjunto no encontrado.'];
        }
        if ($this->getPage((int) ($attachment['page_id'] ?? 0)) === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Adjunto no encontrado.'];
        }

        $storagePath = trim((string) ($attachment['storage_path'] ?? ''));
        if ($storagePath === '') {
            return ['ok' => false, 'status' => 404, 'error' => 'Adjunto no disponible.'];
        }

        $manager = new StorageManager($this->pdo, dirname(__DIR__, 2));
        $resolved = $manager->driver()->resolveRead($storagePath, 300);
        $mode = trim((string) ($resolved['mode'] ?? ''));
        if ($mode === 'url' && trim((string) ($resolved['url'] ?? '')) !== '') {
            return ['ok' => true, 'status' => 200, 'data' => array_merge($attachment, [
                'download_mode' => 'url',
                'download_url' => (string) ($resolved['url'] ?? ''),
            ])];
        }

        $path = trim((string) ($resolved['path'] ?? ''));
        if ($path === '' || !is_file($path)) {
            return ['ok' => false, 'status' => 404, 'error' => 'Adjunto no disponible.'];
        }

        return ['ok' => true, 'status' => 200, 'data' => array_merge($attachment, [
            'download_mode' => 'path',
            'download_path' => $path,
        ])];
    }

    public function getBook(int $bookId): ?array
    {
        if ($bookId <= 0) {
            return null;
        }
        if (!$this->canReadBook($bookId)) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT kb.*, u.name AS owner_name FROM knowledge_books kb LEFT JOIN users u ON u.id = kb.owner_user_id WHERE kb.id = :id LIMIT 1');
        $stmt->execute([':id' => $bookId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        return $row ? $this->normalizeBook($row) : null;
    }

    public function getArticle(int $articleId): ?array
    {
        if ($articleId <= 0) {
            return null;
        }
        if (!$this->canReadArticle($articleId)) {
            return null;
        }
        $stmt = $this->pdo->prepare("
            SELECT ka.*, kb.title AS book_title, u.name AS owner_name
            FROM knowledge_articles ka
            INNER JOIN knowledge_books kb ON kb.id = ka.book_id
            LEFT JOIN users u ON u.id = ka.owner_user_id
            WHERE ka.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $articleId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        return $row ? $this->normalizeArticle($row) : null;
    }

    private function normalizeBook(array $row): array
    {
        $bookId = (int) ($row['id'] ?? 0);
        return [
            'id' => $bookId,
            'slug' => (string) ($row['slug'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'status' => (string) ($row['status'] ?? 'draft'),
            'visibility' => (string) ($row['visibility'] ?? 'internal'),
            'page_type' => knowledge_normalize_page_type((string) ($row['page_type'] ?? 'general')),
            'review_due_at' => (string) ($row['review_due_at'] ?? ''),
            'expires_at' => (string) ($row['expires_at'] ?? ''),
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'owner_name' => (string) ($row['owner_name'] ?? ''),
            'published_at' => (string) ($row['published_at'] ?? ''),
            'published_revision_id' => (int) ($row['published_revision_id'] ?? 0),
            'published_revision_no' => (int) ($row['published_revision_no'] ?? 0),
            'published_by_user_id' => (int) ($row['published_by_user_id'] ?? 0),
            'publication_note' => (string) ($row['publication_note'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'member_user_ids' => knowledge_fetch_book_member_ids($this->pdo, $bookId),
            'portal_client_ids' => knowledge_fetch_book_portal_client_ids($this->pdo, $bookId),
        ];
    }

    private function normalizeArticle(array $row): array
    {
        $articleId = (int) ($row['id'] ?? 0);
        return [
            'id' => $articleId,
            'book_id' => (int) ($row['book_id'] ?? 0),
            'book_title' => (string) ($row['book_title'] ?? ''),
            'slug' => (string) ($row['slug'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'summary' => (string) ($row['summary'] ?? ''),
            'status' => (string) ($row['status'] ?? 'draft'),
            'visibility' => (string) ($row['visibility'] ?? 'internal'),
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'owner_name' => (string) ($row['owner_name'] ?? ''),
            'published_at' => (string) ($row['published_at'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'member_user_ids' => knowledge_fetch_article_member_ids($this->pdo, $articleId),
            'portal_client_ids' => knowledge_fetch_article_portal_client_ids($this->pdo, $articleId),
        ];
    }

    private function normalizePageListRow(array $row): array
    {
        $pageId = (int) ($row['id'] ?? 0);
        return [
            'id' => $pageId,
            'book_id' => (int) ($row['book_id'] ?? 0),
            'article_id' => (int) ($row['article_id'] ?? 0),
            'book_title' => (string) ($row['book_title'] ?? ''),
            'article_title' => (string) ($row['article_title'] ?? ''),
            'slug' => (string) ($row['slug'] ?? ''),
            'title' => (string) ($row['title'] ?? ''),
            'summary' => (string) ($row['summary'] ?? ''),
            'status' => (string) ($row['status'] ?? 'draft'),
            'visibility' => (string) ($row['visibility'] ?? 'internal'),
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'steps_count' => (int) ($row['steps_count'] ?? 0),
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'owner_name' => (string) ($row['owner_name'] ?? ''),
            'published_at' => (string) ($row['published_at'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'tags' => array_map(static fn(array $tag): array => [
                'id' => (int) ($tag['id'] ?? 0),
                'slug' => (string) ($tag['slug'] ?? ''),
                'name' => (string) ($tag['name'] ?? ''),
                'color' => (string) ($tag['color'] ?? ''),
            ], knowledge_fetch_page_tags($this->pdo, $pageId)),
        ];
    }

    private function normalizePageDetail(array $row): array
    {
        $pageId = (int) ($row['id'] ?? 0);
        return array_merge($this->normalizePageListRow($row), [
            'content_html' => (string) ($row['content_html'] ?? ''),
            'content_json' => (string) ($row['content_json'] ?? ''),
            'content_text' => (string) ($row['content_text'] ?? ''),
            'steps' => array_map(static fn(array $step): array => [
                'id' => (int) ($step['id'] ?? 0),
                'title' => (string) ($step['title'] ?? ''),
                'body' => (string) ($step['body'] ?? ''),
                'sort_order' => (int) ($step['sort_order'] ?? 0),
                'is_required' => !empty($step['is_required']),
            ], knowledge_fetch_page_steps($this->pdo, $pageId)),
            'attachments' => array_map(static fn(array $attachment): array => [
                'id' => (int) ($attachment['id'] ?? 0),
                'original_name' => (string) ($attachment['original_name'] ?? ''),
                'mime_type' => (string) ($attachment['mime_type'] ?? ''),
                'size_bytes' => (int) ($attachment['size_bytes'] ?? 0),
                'uploaded_by_user_id' => (int) ($attachment['uploaded_by_user_id'] ?? 0),
                'uploaded_by_name' => (string) ($attachment['uploaded_by_name'] ?? ''),
                'created_at' => (string) ($attachment['created_at'] ?? ''),
            ], knowledge_fetch_page_attachments($this->pdo, $pageId)),
        ]);
    }

    private function resolveBookSlug(string $seed, int $excludeId): string
    {
        $slugBase = knowledge_slugify($seed);
        $slug = $slugBase;
        $seq = 2;
        $check = $this->pdo->prepare('SELECT COUNT(*) FROM knowledge_books WHERE slug = :slug AND id <> :id');
        while (true) {
            $check->execute([':slug' => $slug, ':id' => $excludeId]);
            if ((int) $check->fetchColumn() === 0) {
                return $slug;
            }
            $slug = $slugBase . '-' . $seq;
            $seq++;
        }
    }

    private function resolveArticleSlug(string $seed, int $bookId, int $excludeId): string
    {
        $slugBase = knowledge_slugify($seed);
        $slug = $slugBase;
        $seq = 2;
        $check = $this->pdo->prepare('SELECT COUNT(*) FROM knowledge_articles WHERE book_id = :book_id AND slug = :slug AND id <> :id');
        while (true) {
            $check->execute([':book_id' => $bookId, ':slug' => $slug, ':id' => $excludeId]);
            if ((int) $check->fetchColumn() === 0) {
                return $slug;
            }
            $slug = $slugBase . '-' . $seq;
            $seq++;
        }
    }

    private function resolvePageSlug(string $seed, int $articleId, int $excludeId): string
    {
        $slugBase = knowledge_slugify($seed);
        $slug = $slugBase;
        $seq = 2;
        $check = $this->pdo->prepare('SELECT COUNT(*) FROM knowledge_pages WHERE article_id = :article_id AND slug = :slug AND id <> :id');
        while (true) {
            $check->execute([':article_id' => $articleId, ':slug' => $slug, ':id' => $excludeId]);
            if ((int) $check->fetchColumn() === 0) {
                return $slug;
            }
            $slug = $slugBase . '-' . $seq;
            $seq++;
        }
    }

    private function nextArticleSortOrder(int $bookId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM knowledge_articles WHERE book_id = :book_id');
        $stmt->execute([':book_id' => $bookId]);
        return ((int) $stmt->fetchColumn()) + 10;
    }

    private function nextPageSortOrder(int $articleId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM knowledge_pages WHERE article_id = :article_id');
        $stmt->execute([':article_id' => $articleId]);
        return ((int) $stmt->fetchColumn()) + 10;
    }

    private function snapshotPageRevision(int $pageId, int $actorUserId): void
    {
        $revStmt = $this->pdo->prepare('SELECT COALESCE(MAX(revision_no), 0) FROM knowledge_page_revisions WHERE page_id = :page_id');
        $revStmt->execute([':page_id' => $pageId]);
        $nextRevision = ((int) $revStmt->fetchColumn()) + 1;

        $snapshotStmt = $this->pdo->prepare('SELECT title, summary, content_html, content_json, content_text FROM knowledge_pages WHERE id = :id LIMIT 1');
        $snapshotStmt->execute([':id' => $pageId]);
        $snapshot = $snapshotStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$snapshot) {
            return;
        }

        $insertRev = $this->pdo->prepare("
            INSERT INTO knowledge_page_revisions (
                page_id, revision_no, title, summary, content_html, content_json, content_text, saved_by_user_id, saved_at
            ) VALUES (
                :page_id, :revision_no, :title, :summary, :content_html, :content_json, :content_text, :saved_by_user_id, CURRENT_TIMESTAMP
            )
        ");
        $insertRev->execute([
            ':page_id' => $pageId,
            ':revision_no' => $nextRevision,
            ':title' => (string) ($snapshot['title'] ?? ''),
            ':summary' => $snapshot['summary'] !== null ? (string) $snapshot['summary'] : null,
            ':content_html' => $snapshot['content_html'] !== null ? (string) $snapshot['content_html'] : null,
            ':content_json' => $snapshot['content_json'] !== null ? (string) $snapshot['content_json'] : null,
            ':content_text' => $snapshot['content_text'] !== null ? (string) $snapshot['content_text'] : null,
            ':saved_by_user_id' => $actorUserId,
        ]);
    }

    private function getAttachment(int $attachmentId): ?array
    {
        if ($attachmentId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare("
            SELECT kpa.*, u.name AS uploaded_by_name
            FROM knowledge_page_attachments kpa
            LEFT JOIN users u ON u.id = kpa.uploaded_by_user_id
            WHERE kpa.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $attachmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            return null;
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'page_id' => (int) ($row['page_id'] ?? 0),
            'storage_path' => (string) ($row['storage_path'] ?? ''),
            'original_name' => (string) ($row['original_name'] ?? ''),
            'mime_type' => (string) ($row['mime_type'] ?? ''),
            'size_bytes' => (int) ($row['size_bytes'] ?? 0),
            'uploaded_by_user_id' => (int) ($row['uploaded_by_user_id'] ?? 0),
            'uploaded_by_name' => (string) ($row['uploaded_by_name'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    private function canReadBook(int $bookId): bool
    {
        if ($bookId <= 0) {
            return false;
        }
        if ($this->canManageContent) {
            return true;
        }
        $stmt = $this->pdo->prepare('
            SELECT kp.*, kb.status AS book_status, kb.visibility AS book_visibility,
                   ka.status AS article_status, ka.visibility AS article_visibility
            FROM knowledge_pages kp
            INNER JOIN knowledge_books kb ON kb.id = kp.book_id
            INNER JOIN knowledge_articles ka ON ka.id = kp.article_id
            WHERE kp.book_id = :book_id
        ');
        $stmt->execute([':book_id' => $bookId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $page) {
            if (knowledge_user_can_read_page($this->pdo, $page, $this->viewerUserId)) {
                return true;
            }
        }
        return false;
    }

    private function canReadArticle(int $articleId): bool
    {
        if ($articleId <= 0) {
            return false;
        }
        if ($this->canManageContent) {
            return true;
        }
        $stmt = $this->pdo->prepare('
            SELECT kp.*, kb.status AS book_status, kb.visibility AS book_visibility,
                   ka.status AS article_status, ka.visibility AS article_visibility
            FROM knowledge_pages kp
            INNER JOIN knowledge_books kb ON kb.id = kp.book_id
            INNER JOIN knowledge_articles ka ON ka.id = kp.article_id
            WHERE kp.article_id = :article_id
        ');
        $stmt->execute([':article_id' => $articleId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $page) {
            if (knowledge_user_can_read_page($this->pdo, $page, $this->viewerUserId)) {
                return true;
            }
        }
        return false;
    }

    private function storeAttachmentFromPath(int $pageId, string $tmpPath, string $originalName, int $sizeBytes, ?string $mimeType, int $actorUserId): array
    {
        $sizeBytes = max(0, $sizeBytes);
        if ($sizeBytes <= 0) {
            return ['ok' => false, 'status' => 422, 'error' => 'El archivo está vacío.'];
        }
        if ($sizeBytes > (15 * 1024 * 1024)) {
            return ['ok' => false, 'status' => 422, 'error' => 'El archivo supera el máximo de 15 MB.'];
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $blocked = ['php', 'php3', 'php4', 'php5', 'phtml', 'exe', 'bat', 'cmd', 'com', 'scr', 'js', 'jar', 'msi', 'sh', 'ps1'];
        if ($extension !== '' && in_array($extension, $blocked, true)) {
            return ['ok' => false, 'status' => 422, 'error' => 'Tipo de archivo no permitido.'];
        }

        $resolvedMime = trim((string) ($mimeType ?? ''));
        if ($resolvedMime === '') {
            $resolvedMime = trim((string) (mime_content_type($tmpPath) ?: 'application/octet-stream'));
        }
        if ($resolvedMime === '') {
            $resolvedMime = 'application/octet-stream';
        }

        $safeBase = knowledge_slugify(pathinfo($originalName, PATHINFO_FILENAME));
        if ($safeBase === '') {
            $safeBase = 'knowledge_attachment';
        }
        if ($extension === '') {
            $extension = 'bin';
        }
        $storedName = $safeBase . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
        $relativePath = 'uploads/knowledge/' . date('Y') . '/' . date('m') . '/p' . $pageId . '/' . $storedName;
        $manager = new StorageManager($this->pdo, dirname(__DIR__, 2));
        $stored = $manager->driver()->storeUploadedFile($tmpPath, $relativePath, false);
        if (!$stored) {
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo guardar el adjunto en storage.'];
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO knowledge_page_attachments (
                    page_id, storage_path, original_name, mime_type, size_bytes, uploaded_by_user_id, created_at
                ) VALUES (
                    :page_id, :storage_path, :original_name, :mime_type, :size_bytes, :uploaded_by_user_id, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':page_id' => $pageId,
                ':storage_path' => $relativePath,
                ':original_name' => $originalName,
                ':mime_type' => mb_substr($resolvedMime, 0, 191, 'UTF-8'),
                ':size_bytes' => $sizeBytes,
                ':uploaded_by_user_id' => max(0, $actorUserId),
            ]);
            $attachmentId = (int) $this->pdo->lastInsertId();
            knowledge_append_activity($this->pdo, 'page', $pageId, 'page.attachment_uploaded', $actorUserId, [
                'attachment_id' => $attachmentId,
                'original_name' => $originalName,
            ]);
            return ['ok' => true, 'status' => 201, 'data' => $this->getAttachment($attachmentId)];
        } catch (Throwable $e) {
            $manager->driver()->delete($relativePath);
            error_log('KnowledgeDomainService/storeAttachmentFromPath: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo registrar el adjunto.'];
        }
    }

    private function bookExists(int $bookId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM knowledge_books WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $bookId]);
        return (bool) $stmt->fetchColumn();
    }

    private function articleExists(int $articleId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM knowledge_articles WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $articleId]);
        return (bool) $stmt->fetchColumn();
    }

    private function articleBelongsToBook(int $articleId, int $bookId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM knowledge_articles WHERE id = :id AND book_id = :book_id LIMIT 1');
        $stmt->execute([':id' => $articleId, ':book_id' => $bookId]);
        return (bool) $stmt->fetchColumn();
    }

    private function pageExists(int $pageId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM knowledge_pages WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $pageId]);
        return (bool) $stmt->fetchColumn();
    }
}
