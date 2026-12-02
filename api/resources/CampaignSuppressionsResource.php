<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use PDO;

require_once dirname(__DIR__, 2) . '/src/Mail/campaign_suppression.php';

final class CampaignSuppressionsResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function index(): never
    {
        Auth::requireScope($this->apiKey, 'communications:read');

        $items = campaign_suppression_list($this->pdo, [
            'email' => (string) ($_GET['email'] ?? ''),
            'reason_key' => (string) ($_GET['reason_key'] ?? ''),
            'is_active' => !isset($_GET['is_active']) ? true : in_array($_GET['is_active'], ['1', 1, true, 'true', 'yes', 'on'], true),
            'limit' => (int) ($_GET['limit'] ?? 50),
        ]);

        Response::json([
            'ok' => true,
            'message' => 'Supresiones de campañas',
            'data' => $items,
            'count' => count($items),
        ]);
    }

    public function store(): never
    {
        Auth::requireScope($this->apiKey, 'communications:write');
        $body = $this->jsonBody();
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $reasonKey = strtolower(trim((string) ($body['reason_key'] ?? 'manual')));
        $source = trim((string) ($body['source'] ?? 'api_campaign_suppressions'));
        $note = trim((string) ($body['note'] ?? ''));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::validation('Debes indicar un email válido.', [['field' => 'email', 'message' => 'Email inválido.']]);
        }

        campaign_suppression_upsert($this->pdo, $email, [
            'reason_key' => $reasonKey !== '' ? $reasonKey : 'manual',
            'source_provider' => 'crm',
            'source_event' => $source,
            'notes' => $note,
        ]);
        campaign_suppression_set_client_consent($this->pdo, $email, 'denied', $source);

        Response::ok(campaign_suppression_get_preference_snapshot($this->pdo, $email), 'Supresión activada');
    }

    public function release(): never
    {
        Auth::requireScope($this->apiKey, 'communications:write');
        $body = $this->jsonBody();
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $source = trim((string) ($body['source'] ?? 'api_campaign_suppressions_release'));
        $note = trim((string) ($body['note'] ?? ''));
        $grantConsent = in_array($body['grant_consent'] ?? false, [true, 1, '1', 'true', 'yes', 'on'], true);

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::validation('Debes indicar un email válido.', [['field' => 'email', 'message' => 'Email inválido.']]);
        }

        campaign_suppression_release($this->pdo, $email, [
            'reason_key' => 'reactivated',
            'source_provider' => 'crm',
            'source_event' => $source,
            'notes' => $note !== '' ? $note : 'Liberación manual vía API.',
        ]);
        if ($grantConsent) {
            campaign_suppression_set_client_consent($this->pdo, $email, 'granted', $source);
        }

        Response::ok(campaign_suppression_get_preference_snapshot($this->pdo, $email), 'Supresión liberada');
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
