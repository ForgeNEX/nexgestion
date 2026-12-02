<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use App\Application\Service\OutboundEmailService;
use PDO;

final class EmailsResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function send(): never
    {
        Auth::requireScope($this->apiKey, 'emails:send');
        $result = (new OutboundEmailService($this->pdo))->send($this->jsonBody(), (int) ($this->apiKey['user_id'] ?? 0));
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'No se pudo enviar el correo.');
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }

        Response::json([
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'Correo enviado.'),
            'data' => $result['data'] ?? [],
        ], (int) ($result['status'] ?? 201));
    }

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'emails:read');
        $result = (new OutboundEmailService($this->pdo))->listLogs([
            'client_id' => (int) ($_GET['client_id'] ?? 0),
            'prospect_id' => (int) ($_GET['prospect_id'] ?? 0),
            'commercial_document_type' => (string) ($_GET['commercial_document_type'] ?? ''),
            'commercial_document_id' => (int) ($_GET['commercial_document_id'] ?? 0),
            'source' => (string) ($_GET['source'] ?? ''),
            'q' => (string) ($_GET['q'] ?? ''),
            'page' => (int) ($_GET['page'] ?? 1),
            'limit' => (int) ($_GET['limit'] ?? 25),
        ]);

        Response::json([
            'ok' => true,
            'message' => 'Registros de correo',
            'data' => $result['items'],
            'count' => count($result['items']),
            'total' => (int) ($result['total'] ?? 0),
            'page' => (int) ($result['page'] ?? 1),
            'pages' => (int) ($result['pages'] ?? 1),
        ]);
    }

    public function show(int $logId): never
    {
        Auth::requireScope($this->apiKey, 'emails:read');
        $result = (new OutboundEmailService($this->pdo))->showLog($logId);
        if (!($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 400);
            $message = (string) ($result['error'] ?? 'Registro no disponible.');
            if ($status === 404) {
                Response::notFound('Registro de correo');
            }
            if ($status === 422) {
                Response::validation($message, [['field' => '*', 'message' => $message]]);
            }
            Response::error($message, $status >= 400 ? $status : 400);
        }

        Response::json([
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'Registro de correo'),
            'data' => $result['data'] ?? [],
        ], (int) ($result['status'] ?? 200));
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
}
