<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_signature_core.php';

$guard = contracts_action_bootstrap(__FILE__, ['contracts_panel.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

$envelopeId = (int) ($_POST['envelope_id'] ?? 0);
if ($envelopeId <= 0) {
    return ['ok' => false, 'error' => 'Sobre de firma inválido.'];
}

$result = contracts_signature_core_invoke(
    'validate_signature',
    [],
    ['input_json' => json_encode([
        'envelope_id' => $envelopeId,
        'policy_version' => trim((string) ($_POST['policy_version'] ?? 'simulated-1')),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
    'POST'
);
$result['envelope_id'] = $envelopeId;
return $result;

