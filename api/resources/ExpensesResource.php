<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Api\StaffCapabilities;
use App\Api\StaffSession;
use App\Application\Service\ExpenseService;
use PDO;

final class ExpensesResource
{
    public function __construct(private PDO $pdo, private array $apiKey)
    {
    }

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:read');
        $this->respond($this->service()->list($this->apiGroupId(), $this->filters()), 'Gastos');
    }

    public function show(int $expenseId): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:read');
        $this->respond($this->service()->show($this->apiGroupId(), $expenseId), 'Gasto');
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:write');
        $this->respond($this->service()->create($this->apiGroupId(), $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0)), 'Gasto', true);
    }

    public function update(int $expenseId): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:write');
        $this->respond($this->service()->update($this->apiGroupId(), $expenseId, $this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0)), 'Gasto');
    }

    public function delete(int $expenseId): never
    {
        Auth::requireScope($this->apiKey, 'commercial_documents:write');
        $this->respond($this->service()->delete($this->apiGroupId(), $expenseId), 'Gasto');
    }

    public function staffIndex(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'expenses', 'read');
        $this->respond($this->service()->list((int) ($session['group_id'] ?? 0), $this->filters()), 'Gastos');
    }

    public function staffShow(int $expenseId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'expenses', 'read');
        $this->respond($this->service()->show((int) ($session['group_id'] ?? 0), $expenseId), 'Gasto');
    }

    public function staffStore(): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'expenses', 'create');
        $this->respond($this->service()->create((int) ($session['group_id'] ?? 0), $this->jsonBody(), (int) ($session['user_id'] ?? 0)), 'Gasto', true);
    }

    public function staffUpdate(int $expenseId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'expenses', 'update');
        $this->respond($this->service()->update((int) ($session['group_id'] ?? 0), $expenseId, $this->jsonBody(), (int) ($session['user_id'] ?? 0)), 'Gasto');
    }

    public function staffDelete(int $expenseId): never
    {
        $session = StaffSession::requireUser($this->pdo, $this->apiKey);
        $this->staffCapabilities()->require($session, 'expenses', 'delete');
        $this->respond($this->service()->delete((int) ($session['group_id'] ?? 0), $expenseId), 'Gasto');
    }

    private function apiGroupId(): int
    {
        return $this->service()->groupIdForActor((int) ($this->apiKey['user_id'] ?? 0));
    }

    private function filters(): array
    {
        return ['q' => (string) ($_GET['q'] ?? ''), 'category' => (string) ($_GET['category'] ?? ''), 'currency' => (string) ($_GET['currency'] ?? ''), 'client_id' => (int) ($_GET['client_id'] ?? 0), 'prospect_id' => (int) ($_GET['prospect_id'] ?? 0), 'date_from' => (string) ($_GET['date_from'] ?? ''), 'date_to' => (string) ($_GET['date_to'] ?? ''), 'page' => (int) ($_GET['page'] ?? 1), 'limit' => (int) ($_GET['limit'] ?? 25)];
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
            if ($status === 404) Response::notFound($resource);
            if ($status === 422) Response::validation($message, [['field' => '*', 'message' => $message]]);
            Response::error($message, $status >= 400 ? $status : 400);
        }
        $payload = ['ok' => true, 'message' => (string) ($result['message'] ?? $resource), 'data' => $result['data'] ?? ($result['items'] ?? null)];
        foreach (['total', 'page', 'pages'] as $key) if (array_key_exists($key, $result)) $payload[$key] = $result[$key];
        if (isset($result['items'])) $payload['count'] = count($result['items']);
        Response::json($payload, (int) ($result['status'] ?? ($created ? 201 : 200)));
    }

    private function service(): ExpenseService
    {
        return new ExpenseService($this->pdo);
    }

    private function staffCapabilities(): StaffCapabilities
    {
        return new StaffCapabilities($this->pdo);
    }
}
