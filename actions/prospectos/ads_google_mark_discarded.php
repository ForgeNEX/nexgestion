<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Integration/GoogleAdsLeads.php';

prospect_ads_google_ensure_tables($pdo);

$leadId = (int) ($_POST['lead_id'] ?? 0);
if ($leadId <= 0) {
    return ['ok' => false, 'error' => 'Lead publicitario inválido.'];
}

try {
    $stmt = $pdo->prepare("UPDATE core_ads_leads_inbox SET inbox_status = 'discarded', updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $stmt->execute([':id' => $leadId]);
    return ['ok' => true, 'error' => null, 'ads_google_flash' => 'Lead publicitario descartado.'];
} catch (Throwable $e) {
    error_log('ads_google_mark_discarded: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo descartar el lead publicitario.'];
}
