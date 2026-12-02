<?php

declare(strict_types=1);

namespace App\Api\Resources;

use App\Api\Response;
use PDO;
use Throwable;

require_once __DIR__ . '/../../src/Integration/GoogleAdsLeads.php';

final class GoogleAdsLeadsResource
{
    public function __construct(private PDO $pdo) {}

    public function ingest(): never
    {
        try {
            prospect_ads_google_ensure_tables($this->pdo);
            $raw = file_get_contents('php://input');
            $raw = is_string($raw) ? trim($raw) : '';
            if ($raw === '') {
                Response::validation('Payload vacío');
            }

            $payload = json_decode($raw, true);
            if (!is_array($payload)) {
                Response::validation('Payload JSON inválido');
            }

            $result = prospect_ads_google_ingest_payload($this->pdo, $payload);
            if (empty($result['ok'])) {
                $code = max(400, (int) ($result['code'] ?? 422));
                Response::error((string) ($result['error'] ?? 'No se pudo procesar el lead.'), $code);
            }

            Response::ok([
                'lead_id' => (int) ($result['lead_id'] ?? 0),
                'source_id' => (int) ($result['source_id'] ?? 0),
                'prospect_id' => (int) ($result['prospect_id'] ?? 0),
                'sync_status' => (string) ($result['sync_status'] ?? 'pending'),
            ], 'Lead Google Ads recibido');
        } catch (Throwable $e) {
            error_log('GoogleAdsLeadsResource::ingest error: ' . $e->getMessage());
            Response::error('Error interno procesando lead Google Ads.', 500);
        }
    }
}
