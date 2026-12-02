<?php
/**
 * Audita superficies públicas del core fuera de modules/<slug>/public.
 *
 * Reglas:
 * - El archivo debe existir.
 * - Debe mostrar control explícito de REQUEST_METHOD en el propio archivo.
 * - Si muta estado desde navegador, debe exponer Same-Origin.
 * - Si es webhook/callback máquina-a-máquina, debe exponer señal visible de firma/token.
 */

declare(strict_types=1);

$root = dirname(__DIR__);

$surfaces = [
    [
        'path' => 'payments_webhook.php',
        'methods' => ['POST'],
        'mode' => 'signature',
    ],
    [
        'path' => 'contracts_sign.php',
        'methods' => ['GET', 'POST'],
        'mode' => 'same_origin_or_token',
    ],
    [
        'path' => 'actions/booking/public_book.php',
        'methods' => ['POST'],
        'mode' => 'same_origin',
    ],
    [
        'path' => 'actions/booking/public_get_slots.php',
        'methods' => ['GET'],
        'mode' => 'none',
    ],
    [
        'path' => 'actions/channels/inbound.php',
        'methods' => ['POST'],
        'mode' => 'signature',
    ],
    [
        'path' => 'nexgestion/webhook.php',
        'methods' => ['POST'],
        'mode' => 'signature',
    ],
    [
        'path' => 'api/docs.php',
        'methods' => ['GET', 'HEAD'],
        'mode' => 'none',
    ],
    [
        'path' => 'api/openapi.php',
        'methods' => ['GET', 'HEAD'],
        'mode' => 'none',
    ],
    [
        'path' => 'api/guide.php',
        'methods' => ['GET', 'HEAD'],
        'mode' => 'none',
    ],
];

$signals = [
    'same_origin' => [
        'app_require_same_origin_for_public_write',
        'app_verify_same_origin_request',
    ],
    'signature' => [
        'hash_hmac',
        'hash_equals',
        'constructEvent',
        'HTTP_STRIPE_SIGNATURE',
        'HTTP_X_CHANNEL_SIGNATURE',
        'HTTP_X_CRM_SIGNATURE',
        'HTTP_X_HUB_SIGNATURE_256',
        'handleWebhook(',
    ],
    'token' => [
        '$_GET[\'token\']',
        '$_POST[\'token\']',
        'signature_token_hash',
        'tokenHash',
    ],
];

$errors = [];
$warnings = [];
$summary = [
    'surfaces' => count($surfaces),
    'mutating_surfaces' => 0,
];

foreach ($surfaces as $surface) {
    $methods = array_values(array_unique(array_map(
        static fn ($method): string => strtoupper(trim((string) $method)),
        (array) ($surface['methods'] ?? [])
    )));
    if (count(array_intersect($methods, ['POST', 'PUT', 'PATCH', 'DELETE'])) > 0) {
        $summary['mutating_surfaces']++;
    }

    $relativePath = (string) ($surface['path'] ?? '');
    $absolutePath = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (!is_file($absolutePath)) {
        $errors[] = "{$relativePath}: archivo inexistente.";
        continue;
    }

    $content = (string) file_get_contents($absolutePath);
    if (!str_contains($content, 'REQUEST_METHOD')) {
        $errors[] = "{$relativePath}: no muestra control explícito de REQUEST_METHOD.";
    }

    $mode = (string) ($surface['mode'] ?? 'none');
    $matchedSignals = [];
    foreach ($signals as $signalName => $needles) {
        foreach ($needles as $needle) {
            if (str_contains($content, $needle)) {
                $matchedSignals[] = $signalName;
                break;
            }
        }
    }
    $matchedSignals = array_values(array_unique($matchedSignals));

    if ($mode === 'same_origin' && !in_array('same_origin', $matchedSignals, true)) {
        $errors[] = "{$relativePath}: debe exigir Same-Origin y no deja señal visible.";
    }

    if ($mode === 'signature' && !in_array('signature', $matchedSignals, true)) {
        $errors[] = "{$relativePath}: debe dejar señal visible de firma/HMAC/verificación.";
    }

    if ($mode === 'same_origin_or_token'
        && !in_array('same_origin', $matchedSignals, true)
        && !in_array('token', $matchedSignals, true)
    ) {
        $errors[] = "{$relativePath}: debe dejar señal visible de Same-Origin o token.";
    }

    if ($mode === 'none' && $matchedSignals !== []) {
        $warnings[] = "{$relativePath}: superficie readonly con señales adicionales (" . implode(',', $matchedSignals) . ").";
    }
}

if ($errors !== []) {
    fwrite(STDERR, "External surface audit FAILED\n");
    foreach ($errors as $error) {
        fwrite(STDERR, "ERROR: {$error}\n");
    }
    foreach ($warnings as $warning) {
        fwrite(STDERR, "WARN: {$warning}\n");
    }
    fwrite(STDOUT, "Resumen: " . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    exit(1);
}

foreach ($warnings as $warning) {
    fwrite(STDERR, "WARN: {$warning}\n");
}

fwrite(STDOUT, "External surface audit OK: " . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
exit(0);
