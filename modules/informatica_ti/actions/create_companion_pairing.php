<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';

$guard = informatica_ti_action_bootstrap(__FILE__, ['it_mantenimiento.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/companion_admin.php';

$clientId = (int) ($_POST['client_id'] ?? 0);
$assetId = (int) ($_POST['asset_id'] ?? 0);
if ($clientId <= 0 || $assetId <= 0) {
    return ['ok' => false, 'error' => 'Cliente y activo son obligatorios.', 'selected_client_id' => $clientId];
}

try {
    $pairing = it_companion_issue_pairing(
        $pdo,
        $clientId,
        $assetId,
        isset($current_user_id) ? (int) $current_user_id : null,
        false
    );

    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $pairing['filename']) . '"');
    header('Content-Length: ' . strlen($pairing['settings']));
    echo $pairing['settings'];
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error it create_companion_pairing: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar el pairing. Comprueba que las migraciones del módulo estén aplicadas.', 'selected_client_id' => $clientId];
}
