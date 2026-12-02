<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../src/Mail/smtp_mailer.php';
require_once __DIR__ . '/../../../src/Mail/system_mail_template.php';
require_once __DIR__ . '/../lib/contracts_utils.php';
require_once __DIR__ . '/_guard.php';

$guard = contracts_action_bootstrap(__FILE__, ['contracts_panel.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}


$id = (int) ($_POST['id'] ?? 0);
$email = trim((string) ($_POST['signer_email'] ?? ''));
$hours = (int) ($_POST['expires_hours'] ?? 72);
if ($hours < 1) $hours = 1;
if ($hours > 720) $hours = 720;

if ($id <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'Contrato y email válidos son obligatorios.'];
}

try {
    contracts_ensure_schema($pdo);
    $stmt = $pdo->prepare("SELECT c.id, c.title, cl.name AS client_name FROM mod_contracts c LEFT JOIN clients cl ON cl.id = c.client_id WHERE c.id = ? LIMIT 1");
    $stmt->execute([$id]);
    $contract = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$contract) {
        return ['ok' => false, 'error' => 'Contrato no encontrado.'];
    }

    $token = bin2hex(random_bytes(24));
    $tokenHash = hash('sha256', $token);
    $expiresAt = (new DateTimeImmutable('now'))->modify('+' . $hours . ' hours')->format('Y-m-d H:i:s');

    $createdAt = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
    $up = $pdo->prepare("
        UPDATE mod_contracts
        SET signer_email = ?, signature_token_hash = ?, signature_token_expires_at = ?, signature_token_created_at = ?,
            signature_failed_attempts = 0, signature_last_attempt_at = NULL
        WHERE id = ?
    ");
    $up->execute([$email, $tokenHash, $expiresAt, $createdAt, $id]);

    $base = contracts_build_public_base_url($pdo);
    if ($base === null) {
        return ['ok' => false, 'error' => 'No se pudo construir URL pública.'];
    }
    $signUrl = $base . '/contracts_sign.php?token=' . urlencode($token);

    $subject = 'Firma pendiente de contrato: ' . (string) ($contract['title'] ?? ('Contrato #' . $id));
    $clientName = trim((string) ($contract['client_name'] ?? ''));
    $text = "Hola,\n\nTienes un contrato pendiente de revisión y firma.\n\nContrato: " . (string) ($contract['title'] ?? '') . "\nCliente: " . ($clientName !== '' ? $clientName : '-') . "\nEnlace de firma: " . $signUrl . "\nVálido hasta: " . $expiresAt . "\n\nSi no esperabas este correo, ignóralo.";
    $html = system_mail_render($pdo, [
        'eyebrow' => 'Contratos',
        'title' => 'Completa la firma de tu contrato',
        'lead' => 'Tienes un contrato pendiente de revisión y firma.',
        'accent' => '#2563eb',
        'accent_soft' => '#eff6ff',
        'summary_rows' => [
            ['label' => 'Contrato', 'value' => (string) ($contract['title'] ?? ('Contrato #' . $id))],
            ['label' => 'Cliente', 'value' => $clientName !== '' ? $clientName : '-'],
            ['label' => 'Válido hasta', 'value' => $expiresAt],
        ],
        'cta_label' => 'Abrir enlace de firma',
        'cta_url' => $signUrl,
        'footer_text' => 'Si no esperabas este correo, puedes ignorarlo.',
    ]);

    $mail = smtp_mailer_transactional_send($pdo, $email, $subject, $text, $html);
    if (!($mail['ok'] ?? false)) {
        return [
            'ok' => false,
            'error' => (string) ($mail['error'] ?? 'No se pudo enviar el enlace de firma.'),
            'mail_ok' => false,
            'expires_at' => $expiresAt,
        ];
    }

    return [
        'ok' => true,
        'sign_url' => $signUrl,
        'mail_ok' => true,
        'expires_at' => $expiresAt,
    ];
} catch (Throwable $e) {
    error_log('Error send signature link contract: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar/enviar el enlace de firma.'];
}
