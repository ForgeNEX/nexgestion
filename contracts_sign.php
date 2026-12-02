<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/src/Audit/audit.php';
require_once __DIR__ . '/src/Mail/smtp_mailer.php';
require_once __DIR__ . '/src/Mail/system_mail_template.php';
require_once __DIR__ . '/modules/contracts/lib/contracts_utils.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Metodo HTTP no permitido');
}

app_require_same_origin_for_public_write('html');

$contractsAvailable = contracts_table_exists($pdo) && contracts_module_is_installed($pdo);
if ($contractsAvailable) {
    contracts_ensure_schema($pdo);
}

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$tokenHash = $token !== '' ? hash('sha256', $token) : '';
$error = '';
$ok = false;
$contract = null;
$signedMediaId = 0;
$requestIp = app_client_ip();
$policy = contracts_signature_policy($pdo);

$auditPublic = static function (string $eventName, string $resourceId = '', array $meta = []) use ($pdo, $requestIp): void {
    audit_write($pdo, [
        'actor_type' => 'public',
        'actor_label' => 'contract-sign-link',
        'event_type' => 'public_contract_sign',
        'event_name' => $eventName,
        'resource_type' => 'contract',
        'resource_id' => $resourceId,
        'metadata' => array_merge(['ip' => $requestIp], $meta),
    ]);
};

if (!$contractsAvailable) {
    http_response_code(404);
    $error = 'Enlace de firma no disponible.';
    $auditPublic('contract.sign.module_unavailable');
} elseif ($tokenHash === '') {
    http_response_code(400);
    $error = 'Enlace inválido.';
    $auditPublic('contract.sign.invalid_token');
} elseif (preg_match('/\\A[a-f0-9]{48}\\z/D', $token) !== 1) {
    http_response_code(400);
    $error = 'Enlace inválido.';
    $auditPublic('contract.sign.invalid_token');
} else {
    $ipBucket = 'contract_sign:ip:' . hash('sha256', $requestIp !== '' ? $requestIp : 'unknown');
    $tokenBucket = 'contract_sign:token:' . $tokenHash;
    if (!app_rate_limit_allow($ipBucket, (int) $policy['rate_get_ip'], (int) $policy['window_seconds'])
        || !app_rate_limit_allow($tokenBucket, (int) $policy['rate_get_token'], (int) $policy['window_seconds'])) {
        $error = 'Demasiados intentos. Inténtalo de nuevo en unos minutos.';
        $auditPublic('contract.sign.rate_limited');
    }

    if ($error === '') {
    $stmt = $pdo->prepare("
        SELECT c.*, cl.name AS client_name
        FROM mod_contracts c
        LEFT JOIN clients cl ON cl.id = c.client_id
        WHERE c.signature_token_hash = ?
        LIMIT 1
    ");
    $stmt->execute([$tokenHash]);
    $contract = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$contract) {
        $error = 'El enlace no existe o ya expiró.';
        $auditPublic('contract.sign.token_not_found');
    } else {
        $expiresAt = trim((string) ($contract['signature_token_expires_at'] ?? ''));
        $expired = $expiresAt !== '' && strtotime($expiresAt) !== false && strtotime($expiresAt) < time();
        if ($expired) {
            $error = 'El enlace de firma ha expirado.';
            $auditPublic('contract.sign.expired', (string) ($contract['id'] ?? '0'));
        } elseif ((string) ($contract['status'] ?? '') === 'signed') {
            $error = 'Este contrato ya ha sido firmado.';
            $auditPublic('contract.sign.already_signed', (string) ($contract['id'] ?? '0'));
        } elseif ((int) ($contract['signature_failed_attempts'] ?? 0) >= (int) $policy['max_failed_attempts']) {
            $error = 'El enlace de firma ha sido bloqueado por seguridad. Solicita uno nuevo.';
            $auditPublic('contract.sign.locked_by_attempts', (string) ($contract['id'] ?? '0'), [
                'failed_attempts' => (int) ($contract['signature_failed_attempts'] ?? 0),
            ]);
        }
    }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '' && $contract) {
    $tokenPostBucket = 'contract_sign:post:' . $tokenHash;
    if (!app_rate_limit_allow($tokenPostBucket, (int) $policy['rate_post_token'], (int) $policy['window_seconds'])) {
        $error = 'Demasiados intentos de firma. Espera unos minutos.';
        $auditPublic('contract.sign.post_rate_limited', (string) ($contract['id'] ?? '0'));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '' && $contract) {
    $signerName = trim((string) ($_POST['signer_name'] ?? ''));
    $signatureData = trim((string) ($_POST['signature_data'] ?? ''));
    if ($signerName === '' || $signatureData === '') {
        $error = 'Nombre y firma son obligatorios.';
        $nextAttempts = ((int) ($contract['signature_failed_attempts'] ?? 0)) + 1;
        $maxAttempts = (int) $policy['max_failed_attempts'];
        if ($nextAttempts >= $maxAttempts) {
            $block = $pdo->prepare("
                UPDATE mod_contracts
                SET signature_failed_attempts = ?, signature_last_attempt_at = ?, signature_token_hash = NULL, signature_token_expires_at = NULL
                WHERE id = ?
            ");
            $block->execute([$nextAttempts, (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'), (int) $contract['id']]);
            $error = 'El enlace se ha bloqueado por seguridad tras varios intentos fallidos. Solicita uno nuevo.';
            $auditPublic('contract.sign.locked_after_validation_fail', (string) ($contract['id'] ?? '0'), ['failed_attempts' => $nextAttempts]);
        } else {
            $fail = $pdo->prepare("
                UPDATE mod_contracts
                SET signature_failed_attempts = ?, signature_last_attempt_at = ?
                WHERE id = ?
            ");
            $fail->execute([$nextAttempts, (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'), (int) $contract['id']]);
            $auditPublic('contract.sign.validation_failed', (string) ($contract['id'] ?? '0'), ['failed_attempts' => $nextAttempts]);
        }
    } else {
        $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $signedAt = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $snapshotBody = trim((string) ($contract['html_template'] ?? ''));
        if ($snapshotBody === '') $snapshotBody = trim((string) ($contract['content'] ?? ''));
        $snapshot = contracts_render_contract_document($pdo, $contract, $snapshotBody);
        $up = $pdo->prepare("
            UPDATE mod_contracts
            SET status = 'signed',
                signer_name = ?,
                signer_ip = ?,
                signature_data = ?,
                signed_at = ?,
                signed_html_snapshot = ?,
                signature_token_hash = NULL,
                signature_token_expires_at = NULL,
                signature_failed_attempts = 0,
                signature_last_attempt_at = NULL
            WHERE id = ?
        ");
        $up->execute([$signerName, $ip, $signatureData, $signedAt, $snapshot, (int) $contract['id']]);
        $ok = true;
        $contract['status'] = 'signed';
        $contract['signer_name'] = $signerName;
        $contract['signer_ip'] = $ip;
        $contract['signature_data'] = $signatureData;
        $contract['signed_at'] = $signedAt;
        $contract['signed_html_snapshot'] = $snapshot;
        $persist = contracts_ensure_signed_pdf_media($pdo, $contract);
        if ($persist['ok'] ?? false) {
            $signedMediaId = (int) ($persist['media_id'] ?? 0);
        }
        $auditPublic('contract.sign.success', (string) ($contract['id'] ?? '0'), ['media_id' => $signedMediaId]);

        $signerEmail = trim((string) ($contract['signer_email'] ?? ''));
        if ($signerEmail !== '' && filter_var($signerEmail, FILTER_VALIDATE_EMAIL)) {
            $attachments = [];
            if ($signedMediaId > 0) {
                $media = app_media()->findById($signedMediaId);
                if (is_array($media)) {
                    $resolved = app_media()->resolveRead((string) ($media['path'] ?? ''), 300);
                    if (($resolved['mode'] ?? '') === 'path' && is_file((string) ($resolved['path'] ?? ''))) {
                        $attachments[] = [
                            'path' => (string) $resolved['path'],
                            'name' => (string) ($media['original_name'] ?? ('Contrato firmado #' . (int) $contract['id'] . '.pdf')),
                            'mime' => 'application/pdf',
                        ];
                    }
                }
            }
            $subject = 'Copia de contrato firmado: ' . (string) ($contract['title'] ?? ('Contrato #' . (int) $contract['id']));
            $text = "Hola,\n\nAdjuntamos la copia del contrato firmado.\n\nGracias.";
            $html = system_mail_render($pdo, [
                'eyebrow' => 'Contratos',
                'title' => 'Tu contrato ya está firmado',
                'lead' => 'Adjuntamos una copia del contrato firmado.',
                'accent' => '#2563eb',
                'accent_soft' => '#eff6ff',
                'summary_rows' => [
                    ['label' => 'Contrato', 'value' => (string) ($contract['title'] ?? ('Contrato #' . (int) $contract['id']))],
                    ['label' => 'Firmado por', 'value' => (string) ($contract['signer_name'] ?? 'Cliente')],
                ],
                'footer_text' => 'Conserva este correo como comprobante de la firma.',
            ]);
            $mail = smtp_mailer_transactional_send($pdo, $signerEmail, $subject, $text, $html, (string) ($contract['signer_name'] ?? ''), [
                'attachments' => $attachments,
            ]);
            $auditPublic($mail['ok'] ? 'contract.sign.mail_sent' : 'contract.sign.mail_failed', (string) ($contract['id'] ?? '0'), [
                'mail_error' => (string) ($mail['error'] ?? ''),
            ]);
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Firma de contrato</title>
    <script src="assets/vendor/signature_pad/signature_pad.umd.min.js"></script>
    <style>
        body{font-family:Arial,sans-serif;margin:0;background:#f3f4f6;color:#111827}
        .wrap{max-width:980px;margin:20px auto;padding:0 16px}
        .card{background:#fff;border:1px solid #d1d5db;border-radius:10px;padding:16px;margin-bottom:14px}
        .title{font-size:22px;margin:0 0 8px}
        .small{font-size:12px;color:#6b7280}
        .content{border:1px solid #e5e7eb;border-radius:8px;padding:14px;max-height:48vh;overflow:auto;background:#fff}
        .sig{border:1px dashed #9ca3af;border-radius:8px;width:100%;height:180px;touch-action:none;background:#fff}
        input,button{font:inherit}
        input[type=text]{width:100%;padding:10px;border:1px solid #d1d5db;border-radius:8px}
        button{padding:10px 14px;border-radius:8px;border:1px solid #d1d5db;background:#fff;cursor:pointer}
        .primary{background:#111827;color:#fff;border-color:#111827}
        .err{background:#fef2f2;color:#991b1b;border:1px solid #fecaca;padding:12px;border-radius:8px}
        .ok{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;padding:12px;border-radius:8px}
    </style>
</head>
<body>
<div class="wrap">
    <?php if ($error !== ''): ?>
        <div class="err"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php elseif ($contract): ?>
        <div class="card">
            <h1 class="title"><?php echo htmlspecialchars((string) ($contract['title'] ?? 'Contrato'), ENT_QUOTES, 'UTF-8'); ?></h1>
            <div class="small">Cliente: <?php echo htmlspecialchars((string) ($contract['client_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
        <div class="card">
            <div class="content" id="contract-html">
                <?php
                    $bodyForSign = (string) (($contract['html_template'] ?? '') !== '' ? $contract['html_template'] : ($contract['content'] ?? ''));
                    echo contracts_render_contract_document($pdo, $contract, $bodyForSign);
                ?>
            </div>
        </div>
        <?php if ($ok): ?>
            <div class="ok">Firma registrada correctamente.</div>
            <div class="card">
                <?php if ($signedMediaId > 0): ?>
                    <p class="small" style="margin-bottom:8px;">Copia registrada en CRM.</p>
                    <a class="primary" style="display:inline-block;text-decoration:none" href="router.php?view=contracts_panel&action=download_signed_pdf&id=<?php echo (int) ($contract['id'] ?? 0); ?>" target="_blank" rel="noopener">Descargar PDF firmado</a>
                <?php else: ?>
                    <p class="small">PDF firmado en proceso de registro. Recarga en unos segundos.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="card">
                <form method="post">
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
                    <label class="small">Nombre y apellidos del firmante</label>
                    <input type="text" name="signer_name" required maxlength="190">
                    <div style="height:10px"></div>
                    <label class="small">Firma</label>
                    <canvas id="signature-canvas" class="sig"></canvas>
                    <input type="hidden" name="signature_data" id="signature-data">
                    <div style="height:12px"></div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <button type="button" id="clear-signature">Limpiar firma</button>
                        <button type="submit" class="primary">Aceptar y firmar</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<script>
(() => {
    const canvas = document.getElementById('signature-canvas');
    const hidden = document.getElementById('signature-data');
    if (canvas && hidden && window.SignaturePad) {
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        const resize = () => {
            const rect = canvas.getBoundingClientRect();
            canvas.width = Math.floor(rect.width * ratio);
            canvas.height = Math.floor(rect.height * ratio);
            const ctx = canvas.getContext('2d');
            ctx.scale(ratio, ratio);
        };
        resize();
        const pad = new window.SignaturePad(canvas, { penColor: '#111827' });
        document.getElementById('clear-signature')?.addEventListener('click', () => pad.clear());
        canvas.closest('form')?.addEventListener('submit', (ev) => {
            if (pad.isEmpty()) {
                ev.preventDefault();
                alert('Debes firmar antes de continuar.');
                return;
            }
            hidden.value = pad.toDataURL('image/png');
        });
    }

})();
</script>
</body>
</html>
