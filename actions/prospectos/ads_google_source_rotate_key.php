<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Integration/GoogleAdsLeads.php';

prospect_ads_google_ensure_tables($pdo);

$sourceId = (int) ($_POST['source_id'] ?? 0);
if ($sourceId <= 0) {
    return ['ok' => false, 'error' => 'Fuente Google Ads inválida.'];
}

try {
    $generated = prospect_ads_google_generate_key();
    $stmt = $pdo->prepare("
        UPDATE core_ads_lead_sources
        SET webhook_key_prefix = :prefix,
            webhook_key_hash = :hash,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");
    $stmt->execute([
        ':prefix' => $generated['prefix'],
        ':hash' => $generated['hash'],
        ':id' => $sourceId,
    ]);

    return [
        'ok' => true,
        'error' => null,
        'ads_google_flash' => 'Clave regenerada. Copia la nueva clave ahora; no se volverá a mostrar.',
        'ads_google_new_key' => $generated['key'],
    ];
} catch (Throwable $e) {
    error_log('ads_google_source_rotate_key: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo regenerar la clave.'];
}
