<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    http_response_code(503);
    echo 'CRM no instalado.';
    exit;
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

$attemptId = (int) ($_GET['attempt_id'] ?? 0);
$token = trim((string) ($_GET['token'] ?? ''));

if ($attemptId <= 0 || $token === '') {
    http_response_code(400);
    echo 'Checkout inválido.';
    exit;
}

$stmt = $pdo->prepare("
    SELECT
        a.id,
        a.provider_code,
        a.idempotency_key,
        a.raw_response_json,
        o.status AS order_status
    FROM payment_attempts a
    INNER JOIN payment_orders o ON o.id = a.order_id
    WHERE a.id = :id
    LIMIT 1
");
$stmt->execute([':id' => $attemptId]);
$attempt = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$attempt) {
    http_response_code(404);
    echo 'Intento de pago no encontrado.';
    exit;
}

if (!hash_equals((string) ($attempt['idempotency_key'] ?? ''), $token)) {
    http_response_code(403);
    echo 'Token de checkout inválido.';
    exit;
}

if (strtolower(trim((string) ($attempt['provider_code'] ?? ''))) !== 'redsys') {
    http_response_code(400);
    echo 'Proveedor de checkout no soportado.';
    exit;
}

if (strtolower(trim((string) ($attempt['order_status'] ?? ''))) === 'paid') {
    http_response_code(409);
    echo 'Este pago ya fue completado.';
    exit;
}

$raw = json_decode((string) ($attempt['raw_response_json'] ?? ''), true);
if (!is_array($raw)) {
    $raw = [];
}

$gateway = trim((string) ($raw['gateway'] ?? ''));
$signatureVersion = trim((string) ($raw['signature_version'] ?? 'HMAC_SHA256_V1'));
$merchantParameters = trim((string) ($raw['merchant_parameters'] ?? ''));
$signature = trim((string) ($raw['signature'] ?? ''));
$paymentMethod = strtolower(trim((string) ($raw['payment_method'] ?? 'card')));

if ($gateway === '' || $merchantParameters === '' || $signature === '') {
    http_response_code(500);
    echo 'Payload de Redsys incompleto.';
    exit;
}
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Redirigiendo al pago</title>
    <style>
        body {
            margin: 0;
            font-family: "Segoe UI", sans-serif;
            background: linear-gradient(135deg, #fff8f1 0%, #fff 45%, #fff3e7 100%);
            color: #1f2937;
            min-height: 100vh;
            display: grid;
            place-items: center;
        }
        .card {
            width: min(92vw, 560px);
            background: rgba(255,255,255,0.94);
            border: 1px solid rgba(251, 146, 60, 0.18);
            border-radius: 24px;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.10);
            padding: 32px;
        }
        .eyebrow {
            margin: 0 0 12px;
            color: #f97316;
            font-size: 12px;
            letter-spacing: .18em;
            text-transform: uppercase;
            font-weight: 700;
        }
        h1 {
            margin: 0 0 8px;
            font-size: 28px;
            line-height: 1.1;
        }
        p {
            margin: 0;
            color: #6b7280;
            line-height: 1.6;
        }
        .meta {
            margin-top: 18px;
            font-size: 13px;
            color: #9ca3af;
        }
        .fallback {
            margin-top: 24px;
        }
        .fallback button {
            border: 0;
            border-radius: 999px;
            background: #f97316;
            color: #fff;
            padding: 12px 18px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }
    </style>
</head>
<body>
    <main class="card">
        <p class="eyebrow">Pasarela de pago</p>
        <h1>Redirigiendo a <?php echo $paymentMethod === 'bizum' ? 'Bizum' : 'Redsys'; ?></h1>
        <p>Estamos abriendo la pasarela segura para completar el cobro. Si tu navegador bloquea la redirección automática, usa el botón manual.</p>
        <p class="meta">Intento #<?php echo (int) $attemptId; ?> · Método <?php echo s($paymentMethod); ?></p>

        <form id="redsys-checkout-form" method="post" action="<?php echo s($gateway); ?>" class="fallback">
            <input type="hidden" name="Ds_SignatureVersion" value="<?php echo s($signatureVersion); ?>">
            <input type="hidden" name="Ds_MerchantParameters" value="<?php echo s($merchantParameters); ?>">
            <input type="hidden" name="Ds_Signature" value="<?php echo s($signature); ?>">
            <button type="submit">Continuar al pago</button>
        </form>
    </main>
    <script>
    (() => {
        const form = document.getElementById('redsys-checkout-form');
        if (form) {
            window.setTimeout(() => form.submit(), 120);
        }
    })();
    </script>
</body>
</html>
