<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Application\Service\CommercialDocumentService;
use PDO;

final class CommercialDocumentsResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:read');
        $result = $this->service()->list([
            'group_id' => $this->groupId(),
            'document_type' => (string) ($_GET['document_type'] ?? $_GET['type'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
            'q' => (string) ($_GET['q'] ?? ''),
            'client_id' => (int) ($_GET['client_id'] ?? 0),
            'prospect_id' => (int) ($_GET['prospect_id'] ?? 0),
            'page' => (int) ($_GET['page'] ?? 1),
            'limit' => (int) ($_GET['limit'] ?? 25),
        ]);

        Response::json([
            'ok' => true,
            'message' => 'Documentos comerciales',
            'data' => $result['items'],
            'count' => count($result['items']),
            'total' => (int) ($result['total'] ?? 0),
            'page' => (int) ($result['page'] ?? 1),
            'pages' => (int) ($result['pages'] ?? 1),
        ]);
    }

    public function show(string $documentType, int $documentId): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:read');
        $this->respond($this->service()->show($documentType, $documentId, $this->groupId()), 'Documento comercial');
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:write');
        $body = $this->jsonBody();
        $documentType = (string) ($body['document_type'] ?? $body['type'] ?? '');
        $this->respond($this->service()->create($documentType, $body, (int) ($this->apiKey['user_id'] ?? 0)), 'Documento comercial', true);
    }

    public function update(string $documentType, int $documentId): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:write');
        $this->respond($this->service()->update($documentType, $documentId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0), $this->groupId()), 'Documento comercial');
    }

    public function sendEmail(string $documentType, int $documentId): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:write');
        Auth::requireScope($this->apiKey, 'emails:send');
        $this->respond($this->service()->sendByEmail($documentType, $documentId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0), $this->groupId()), 'Documento comercial');
    }

    public function convertProposal(int $documentId): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:write');
        $this->respond($this->service()->convertProposalToBudget($documentId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0), $this->groupId()), 'Documento comercial', true);
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === '' || $raw === false) {
            return $_POST ?: [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ($_POST ?: []);
    }

    private function respond(array $result, string $resource, bool $created = false): never
    {
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? ($resource . ' no disponible'));
            if ($status === 404) {
                Response::notFound($resource);
            }
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }

        $status = (int) ($result['status'] ?? ($created ? 201 : 200));
        Response::json([
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'OK'),
            'data' => $result['data'] ?? null,
        ], $status);
    }

    private function service(): CommercialDocumentService
    {
        return new CommercialDocumentService($this->pdo);
    }

    private function groupId(): int
    {
        return $this->service()->groupIdForActor((int) ($this->apiKey['user_id'] ?? 0));
    }
}
