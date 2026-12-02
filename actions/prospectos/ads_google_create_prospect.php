<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Integration/GoogleAdsLeads.php';

prospect_ads_google_ensure_tables($pdo);

$leadId = (int) ($_POST['lead_id'] ?? 0);
if ($leadId <= 0) {
    return ['ok' => false, 'error' => 'Lead publicitario inválido.'];
}

try {
    $result = prospect_ads_google_create_prospect_from_inbox($pdo, $leadId);
    if (!empty($result['ok'])) {
        $status = (string) ($result['status'] ?? '');
        if ($status === 'duplicate') {
            $result['ads_google_flash'] = 'El lead ya estaba representado por un prospecto existente. Se marcó como duplicado.';
        } elseif ($status === 'existing') {
            $result['ads_google_flash'] = 'El lead ya estaba sincronizado con un prospecto.';
        } else {
            $result['ads_google_flash'] = 'Lead publicitario convertido en prospecto.';
        }
    }
    return $result;
} catch (Throwable $e) {
    error_log('ads_google_create_prospect: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el prospecto desde el lead publicitario.'];
}
