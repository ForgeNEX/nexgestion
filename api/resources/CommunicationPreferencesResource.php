<?php
declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Auth;
use App\Api\Response;
use PDO;

require_once dirname(__DIR__, 2) . '/src/Mail/campaign_preferences.php';

final class CommunicationPreferencesResource
{
    public function __construct(
        private PDO $pdo,
        private array $apiKey
    ) {
    }

    public function show(): never
    {
        Auth::requireScope($this->apiKey, 'communications:read');
        $email = strtolower(trim((string) ($_GET['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::validation('Debes indicar un email válido.', [['field' => 'email', 'message' => 'Email inválido.']]);
        }

        Response::ok(campaign_suppression_get_preference_snapshot($this->pdo, $email), 'Preferencias de comunicación');
    }

    public function update(): never
    {
        Auth::requireScope($this->apiKey, 'communications:write');
        $body = $this->jsonBody();
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $status = strtolower(trim((string) ($body['marketing_consent_status'] ?? '')));
        $source = trim((string) ($body['source'] ?? 'api_communication_preferences'));
        $note = trim((string) ($body['note'] ?? ''));
        $reactivate = in_array($body['reactivate'] ?? false, [true, 1, '1', 'true', 'yes', 'on'], true);

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::validation('Debes indicar un email válido.', [['field' => 'email', 'message' => 'Email inválido.']]);
        }
        if (!in_array($status, ['granted', 'denied', 'unknown'], true)) {
            Response::validation('Estado de consentimiento inválido.', [['field' => 'marketing_consent_status', 'message' => 'Usa granted, denied o unknown.']]);
        }

        $snapshot = campaign_suppression_get_preference_snapshot($this->pdo, $email);
        if ($status === 'denied') {
            $result = campaign_preferences_apply_unsubscribe($this->pdo, $email, $source, $note);
            Response::ok($result['snapshot'] ?? $snapshot, 'Preferencia actualizada');
        }

        if ($status === 'granted') {
            if (($snapshot['suppressed'] ?? false) && !$reactivate) {
                Response::error('El email está suprimido. Para reactivarlo debes enviar reactivate=true.', 409);
            }
            $result = campaign_preferences_apply_grant($this->pdo, $email, $source, $note);
            Response::ok($result['snapshot'] ?? $snapshot, 'Preferencia actualizada');
        }

        campaign_suppression_set_client_consent($this->pdo, $email, 'unknown', $source);
        Response::ok(campaign_suppression_get_preference_snapshot($this->pdo, $email), 'Preferencia actualizada');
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
