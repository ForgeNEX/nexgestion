<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Knowledge\KnowledgeDomainService;
use PDO;

class KnowledgeResource
{
    private KnowledgeDomainService $service;

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
        $this->service = new KnowledgeDomainService(
            $pdo,
            (int) ($apiKey['user_id'] ?? 0),
            Auth::hasScope($apiKey, 'knowledge:write') || Auth::hasScope($apiKey, 'knowledge:publish')
        );
    }

    public function books(): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:read');
        Response::ok($this->service->listBooks([
            'q' => (string) ($_GET['q'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
            'visibility' => (string) ($_GET['visibility'] ?? ''),
        ]), 'Bibliotecas de conocimiento');
    }

    public function createBook(): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->createBook($this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Biblioteca creada');
    }

    public function showBook(int $bookId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:read');
        $book = $this->service->getBook($bookId);
        if ($book === null) {
            Response::notFound('Biblioteca de conocimiento');
        }
        Response::ok($book, 'Biblioteca de conocimiento');
    }

    public function updateBook(int $bookId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->updateBook($bookId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Biblioteca actualizada');
    }

    public function deleteBook(int $bookId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->deleteBook($bookId, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Biblioteca eliminada');
    }

    public function saveBookMembers(int $bookId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $body = $this->jsonBody();
        $result = $this->service->saveBookMembers($bookId, (array) ($body['member_ids'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Miembros de biblioteca actualizados');
    }

    public function bookPortalAccess(int $bookId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:publish');
        $body = $this->jsonBody();
        $result = $this->service->saveBookPortalAccess($bookId, (array) ($body['client_ids'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Publicación portal de biblioteca actualizada');
    }

    public function articles(): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:read');
        Response::ok($this->service->listArticles([
            'q' => (string) ($_GET['q'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
            'visibility' => (string) ($_GET['visibility'] ?? ''),
            'book_id' => (int) ($_GET['book_id'] ?? 0),
        ]), 'Artículos de conocimiento');
    }

    public function createArticle(): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->createArticle($this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Artículo creado');
    }

    public function showArticle(int $articleId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:read');
        $article = $this->service->getArticle($articleId);
        if ($article === null) {
            Response::notFound('Artículo de conocimiento');
        }
        Response::ok($article, 'Artículo de conocimiento');
    }

    public function updateArticle(int $articleId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->updateArticle($articleId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Artículo actualizado');
    }

    public function deleteArticle(int $articleId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->deleteArticle($articleId, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Artículo eliminado');
    }

    public function saveArticleMembers(int $articleId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $body = $this->jsonBody();
        $result = $this->service->saveArticleMembers($articleId, (array) ($body['member_ids'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Miembros de artículo actualizados');
    }

    public function articlePortalAccess(int $articleId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:publish');
        $body = $this->jsonBody();
        $result = $this->service->saveArticlePortalAccess($articleId, (array) ($body['client_ids'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Publicación portal de artículo actualizada');
    }

    public function pages(): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:read');
        Response::ok($this->service->listPages([
            'q' => (string) ($_GET['q'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
            'visibility' => (string) ($_GET['visibility'] ?? ''),
            'book_id' => (int) ($_GET['book_id'] ?? 0),
            'article_id' => (int) ($_GET['article_id'] ?? 0),
            'tag' => (string) ($_GET['tag'] ?? ''),
        ]), 'Páginas de conocimiento');
    }

    public function showPage(int $pageId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:read');
        $page = $this->service->getPage($pageId);
        if ($page === null) {
            Response::notFound('Página de conocimiento');
        }
        Response::ok($page, 'Página de conocimiento');
    }

    public function createPage(): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->createPage($this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Página creada');
    }

    public function updatePage(int $pageId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->updatePage($pageId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Página actualizada');
    }

    public function publishPage(int $pageId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:publish');
        $body = $this->jsonBody();
        $result = $this->service->publishPage($pageId, (string) ($body['publication_note'] ?? ''), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Revisión publicada');
    }

    public function deletePage(int $pageId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->deletePage($pageId, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Página eliminada');
    }

    public function savePageSteps(int $pageId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $body = $this->jsonBody();
        $result = $this->service->savePageSteps($pageId, (array) ($body['steps'] ?? []), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Pasos de página actualizados');
    }

    public function savePageTags(int $pageId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $body = $this->jsonBody();
        $tags = $body['tags'] ?? [];
        if (is_string($tags)) {
            $tags = preg_split('/\s*,\s*/', $tags) ?: [];
        }
        $result = $this->service->savePageTags($pageId, (array) $tags, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Tags de página actualizados');
    }

    public function updatePageOrder(int $pageId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $body = $this->jsonBody();
        $result = $this->service->updatePageOrder($pageId, (int) ($body['sort_order'] ?? 0), (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Orden de página actualizado');
    }

    public function pageRevisions(int $pageId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->listPageRevisions($pageId);
        $this->respond($result, 'Revisiones de página');
    }

    public function restorePageRevision(int $pageId, int $revisionId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');
        $result = $this->service->restorePageRevision($pageId, $revisionId, (int) ($this->apiKey['user_id'] ?? 0));
        $this->respond($result, 'Revisión restaurada');
    }

    public function uploadPageAttachment(int $pageId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:write');

        $result = null;
        if (isset($_FILES['attachment']) && is_array($_FILES['attachment'])) {
            $result = $this->service->uploadPageAttachment($pageId, $_FILES['attachment'], (int) ($this->apiKey['user_id'] ?? 0));
        } elseif (isset($_FILES['attachments']) && is_array($_FILES['attachments'])) {
            $normalized = $this->firstUploadedFile($_FILES['attachments']);
            if ($normalized !== null) {
                $result = $this->service->uploadPageAttachment($pageId, $normalized, (int) ($this->apiKey['user_id'] ?? 0));
            }
        }

        if ($result === null) {
            $body = $this->jsonBody();
            $result = $this->service->uploadPageAttachmentFromBase64(
                $pageId,
                (string) ($body['filename'] ?? $body['original_name'] ?? ''),
                (string) ($body['content_base64'] ?? ''),
                array_key_exists('mime_type', $body) ? (string) $body['mime_type'] : null,
                (int) ($this->apiKey['user_id'] ?? 0)
            );
        }

        $this->respond($result, 'Adjunto subido');
    }

    public function downloadAttachment(int $attachmentId): never
    {
        Auth::requireScope($this->apiKey, 'knowledge:read');
        $result = $this->service->attachmentDownloadPayload($attachmentId);
        if (!($result['ok'] ?? false)) {
            Response::error((string) ($result['error'] ?? 'Adjunto no disponible.'), (int) ($result['status'] ?? 404));
        }

        $data = (array) ($result['data'] ?? []);
        if ((string) ($data['download_mode'] ?? '') === 'url' && trim((string) ($data['download_url'] ?? '')) !== '') {
            header('Location: ' . (string) $data['download_url'], true, 302);
            exit;
        }

        $path = trim((string) ($data['download_path'] ?? ''));
        if ($path === '' || !is_file($path)) {
            Response::notFound('Adjunto de conocimiento');
        }

        $name = trim((string) ($data['original_name'] ?? basename($path)));
        $mime = trim((string) ($data['mime_type'] ?? 'application/octet-stream'));
        header('Content-Type: ' . ($mime !== '' ? $mime : 'application/octet-stream'));
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
        readfile($path);
        exit;
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        return is_array($data) ? $data : [];
    }

    private function firstUploadedFile(array $files): ?array
    {
        if (!is_array($files['name'] ?? null)) {
            return $files;
        }

        $name = (string) (($files['name'][0] ?? ''));
        if ($name === '') {
            return null;
        }

        return [
            'name' => $name,
            'type' => (string) (($files['type'][0] ?? '')),
            'tmp_name' => (string) (($files['tmp_name'][0] ?? '')),
            'error' => (int) (($files['error'][0] ?? UPLOAD_ERR_NO_FILE)),
            'size' => (int) (($files['size'][0] ?? 0)),
        ];
    }

    private function respond(array $result, string $defaultMessage): never
    {
        if (!($result['ok'] ?? false)) {
            Response::error((string) ($result['error'] ?? 'Operación no completada.'), (int) ($result['status'] ?? 400));
        }

        $status = (int) ($result['status'] ?? 200);
        $data = $result['data'] ?? null;
        $message = (string) ($result['message'] ?? $defaultMessage);
        if ($status === 201) {
            Response::created($data, $message);
        }
        Response::ok($data, $message);
    }
}
