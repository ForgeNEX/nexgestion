<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../lib/contracts_utils.php';
require_once __DIR__ . '/_guard.php';

$guard = contracts_action_bootstrap(__FILE__, ['contracts_panel.ver'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}


$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Contrato inválido.'];
}

try {
    contracts_ensure_schema($pdo);
    $stmt = $pdo->prepare("
        SELECT c.*, cl.name AS client_name
        FROM mod_contracts c
        LEFT JOIN clients cl ON cl.id = c.client_id
        WHERE c.id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $contract = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$contract) {
        return ['ok' => false, 'error' => 'Contrato no encontrado.'];
    }
    if ((string) ($contract['status'] ?? '') !== 'signed') {
        return ['ok' => false, 'error' => 'El contrato aún no está firmado.'];
    }

    $mediaResult = contracts_ensure_signed_pdf_media($pdo, $contract);
    if (!($mediaResult['ok'] ?? false)) {
        return ['ok' => false, 'error' => (string) ($mediaResult['error'] ?? 'No se pudo generar PDF firmado.')];
    }
    $mediaId = (int) ($mediaResult['media_id'] ?? 0);
    if ($mediaId <= 0) {
        return ['ok' => false, 'error' => 'No se pudo resolver el PDF firmado.'];
    }

    header('Location: router.php?view=media&action=download&id=' . $mediaId, true, 302);
    exit;
} catch (Throwable $e) {
    error_log('download_signed_pdf contract: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'Error interno al descargar PDF firmado.'];
}

