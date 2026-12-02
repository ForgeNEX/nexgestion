<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Forms\FormsDomainService;
use PDO;

final class FormsResource
{
    private FormsDomainService $service;

    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
        $this->service = new FormsDomainService($pdo);
    }

    public function templates(): never
    {
        Auth::requireScope($this->apiKey, 'forms:read');
        Response::ok($this->service->listTemplates(), 'Plantillas de formularios');
    }

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'forms:read');
        $result = $this->service->listForms([
            'page' => (int) ($_GET['page'] ?? 1),
            'limit' => (int) ($_GET['limit'] ?? 25),
            'q' => (string) ($_GET['q'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
            'owner_user_id' => (int) ($_GET['owner_user_id'] ?? 0),
        ]);

        Response::json([
            'ok' => true,
            'message' => 'Formularios',
            'data' => $result['items'],
            'count' => count($result['items']),
            'total' => (int) ($result['total'] ?? 0),
            'page' => (int) ($result['page'] ?? 1),
            'pages' => (int) ($result['pages'] ?? 1),
            'limit' => (int) ($result['limit'] ?? 25),
        ]);
    }

    public function show(int $formId): never
    {
        Auth::requireScope($this->apiKey, 'forms:read');
        $form = $this->service->getForm($formId);
        if ($form === null) {
            Response::notFound('Formulario');
        }
        Response::ok($form, 'Formulario');
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'forms:write');
        $this->respond($this->service->createForm($this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0)), 'Formulario creado');
    }

    public function update(int $formId): never
    {
        Auth::requireScope($this->apiKey, 'forms:write');
        $this->respond($this->service->updateForm($formId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0)), 'Formulario actualizado');
    }

    public function delete(int $formId): never
    {
        Auth::requireScope($this->apiKey, 'forms:write');
        $this->respond($this->service->deleteForm($formId, (int) ($this->apiKey['user_id'] ?? 0)), 'Formulario eliminado');
    }

    public function duplicate(int $formId): never
    {
        Auth::requireScope($this->apiKey, 'forms:write');
        $this->respond($this->service->duplicateForm($formId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0)), 'Formulario duplicado');
    }

    public function publish(int $formId): never
    {
        Auth::requireScope($this->apiKey, 'forms:publish');
        $this->respond($this->service->publishForm($formId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0)), 'Formulario publicado');
    }

    public function createPublicLink(int $formId): never
    {
        Auth::requireScope($this->apiKey, 'forms:publish');
        $this->respond($this->service->createPublicLink($formId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0)), 'Enlace público creado');
    }

    public function submissions(?int $formId = null): never
    {
        Auth::requireScope($this->apiKey, 'forms:responses:read');
        $result = $this->service->listSubmissions([
            'page' => (int) ($_GET['page'] ?? 1),
            'limit' => (int) ($_GET['limit'] ?? 25),
            'q' => (string) ($_GET['q'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
            'assigned_user_id' => (int) ($_GET['assigned_user_id'] ?? 0),
            'client_id' => (int) ($_GET['client_id'] ?? 0),
            'prospect_id' => (int) ($_GET['prospect_id'] ?? 0),
            'form_id' => $formId ?? (int) ($_GET['form_id'] ?? 0),
            'relation_status' => (string) ($_GET['relation_status'] ?? ''),
        ]);

        Response::json([
            'ok' => true,
            'message' => 'Envíos de formularios',
            'data' => $result['items'],
            'count' => count($result['items']),
            'total' => (int) ($result['total'] ?? 0),
            'page' => (int) ($result['page'] ?? 1),
            'pages' => (int) ($result['pages'] ?? 1),
            'limit' => (int) ($result['limit'] ?? 25),
        ]);
    }

    public function showSubmission(int $submissionId): never
    {
        Auth::requireScope($this->apiKey, 'forms:responses:read');
        $submission = $this->service->getSubmission($submissionId);
        if ($submission === null) {
            Response::notFound('Envío de formulario');
        }
        Response::ok($submission, 'Envío de formulario');
    }

    public function updateSubmission(int $submissionId): never
    {
        Auth::requireScope($this->apiKey, 'forms:responses:write');
        $this->respond($this->service->updateSubmission($submissionId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0)), 'Envío actualizado');
    }

    public function linkSubmission(int $submissionId): never
    {
        Auth::requireScope($this->apiKey, 'forms:responses:write');
        $body = $this->jsonBody();
        $this->respond(
            $this->service->linkSubmissionEntity(
                $submissionId,
                (string) ($body['entity_type'] ?? ''),
                (int) ($body['entity_id'] ?? 0),
                (int) ($this->apiKey['user_id'] ?? 0)
            ),
            'Envío vinculado'
        );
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

    private function respond(array $result, string $defaultMessage): never
    {
        if (!($result['ok'] ?? false)) {
            Response::error((string) ($result['error'] ?? 'Operación no completada.'), (int) ($result['status'] ?? 400));
        }

        $status = (int) ($result['status'] ?? 200);
        $message = (string) ($result['message'] ?? $defaultMessage);
        if ($status === 201) {
            Response::created($result['data'] ?? null, $message);
        }
        Response::ok($result['data'] ?? null, $message);
    }
}
