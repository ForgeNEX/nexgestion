<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/contracts_utils.php';
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_signature_core.php';

$guard = contracts_action_bootstrap(__FILE__, ['contracts_panel.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

$contractId = (int) ($_POST['id'] ?? 0);
if ($contractId <= 0) {
    return ['ok' => false, 'error' => 'Contrato inválido.'];
}

try {
    contracts_ensure_schema($pdo);
    $stmt = $pdo->prepare('
        SELECT c.*, cl.name AS client_name, cl.email AS client_email
        FROM mod_contracts c
        LEFT JOIN clients cl ON cl.id = c.client_id
        WHERE c.id = ?
        LIMIT 1
    ');
    $stmt->execute([$contractId]);
    $contract = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($contract)) {
        return ['ok' => false, 'error' => 'Contrato no encontrado.'];
    }

    $status = strtolower(trim((string) ($contract['status'] ?? 'draft')));
    if (in_array($status, ['signed', 'cancelled'], true)) {
        return ['ok' => false, 'error' => 'El contrato ya está firmado o cancelado; no se crea un sobre nuevo.'];
    }

    $email = trim((string) ($contract['signer_email'] ?? ''));
    if ($email === '') {
        $email = trim((string) ($contract['client_email'] ?? ''));
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'El contrato necesita un email de firmante válido.'];
    }

    $pdf = contracts_ensure_signed_pdf_media($pdo, $contract);
    if (!($pdf['ok'] ?? false) || (int) ($pdf['media_id'] ?? 0) <= 0) {
        return ['ok' => false, 'error' => (string) ($pdf['error'] ?? 'No se pudo preparar el PDF del contrato.')];
    }

    $signerName = trim((string) ($contract['signer_name'] ?? ''));
    if ($signerName === '') {
        $signerName = trim((string) ($contract['client_name'] ?? ''));
    }
    if ($signerName === '') {
        $signerName = 'Firmante del contrato';
    }

    $input = [
        'source_type' => 'contracts',
        'source_id' => $contractId,
        'title' => (string) ($contract['title'] ?? ('Contrato #' . $contractId)),
        'profile' => 'simple',
        'document_media_id' => (int) $pdf['media_id'],
        'metadata' => [
            'consumer' => 'contracts',
            'legacy_contract_id' => $contractId,
            'legacy_status' => $status,
        ],
        'signers' => [[
            'name' => $signerName,
            'email' => $email,
            'role' => 'signer',
            'order' => 1,
        ]],
    ];

    $result = contracts_signature_core_invoke(
        'create_envelope',
        [],
        [
            'input_json' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ],
        'POST',
        ['HTTP_IDEMPOTENCY_KEY' => contracts_signature_core_idempotency_key('contracts-create-envelope-' . $contractId)]
    );
    if (!($result['ok'] ?? false)) {
        return $result;
    }

    $result['contract_id'] = $contractId;
    return $result;
} catch (Throwable $exception) {
    error_log('[contracts] create signature envelope error: ' . $exception->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el sobre de firma.'];
}

