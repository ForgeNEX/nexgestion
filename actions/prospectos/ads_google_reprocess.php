<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Integration/GoogleAdsLeads.php';

prospect_ads_google_ensure_tables($pdo);

$leadId = (int) ($_POST['lead_id'] ?? 0);
if ($leadId <= 0) {
    return ['ok' => false, 'error' => 'Lead publicitario inválido.'];
}

try {
    $stmt = $pdo->prepare("SELECT source_id, inbox_status FROM core_ads_leads_inbox WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $leadId]);
    $lead = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$lead) {
        return ['ok' => false, 'error' => 'Lead publicitario no encontrado.'];
    }

    $pdo->prepare("UPDATE core_ads_leads_inbox SET error_message = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
        ->execute([':id' => $leadId]);

    $result = prospect_ads_google_create_prospect_from_inbox($pdo, $leadId);
    if (!empty($result['ok'])) {
        $status = (string) ($result['status'] ?? '');
        return [
            'ok' => true,
            'error' => null,
            'ads_google_flash' => $status === 'duplicate'
                ? 'Lead reprocesado: coincide con un prospecto existente y quedó como duplicado.'
                : ($status === 'existing'
                    ? 'Lead reprocesado: ya estaba sincronizado.'
                    : 'Lead reprocesado correctamente.'),
        ];
    }

    $pdo->prepare("UPDATE core_ads_leads_inbox SET inbox_status = 'error', error_message = :error, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
        ->execute([
            ':error' => (string) ($result['error'] ?? 'No se pudo reprocesar el lead.'),
            ':id' => $leadId,
        ]);
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo reprocesar el lead.')];
} catch (Throwable $e) {
    error_log('ads_google_reprocess: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo reprocesar el lead publicitario.'];
}
