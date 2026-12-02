<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_signature_core.php';

$guard = contracts_action_bootstrap(__FILE__, ['contracts_panel.ver'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}

$envelopeId = (int) ($_GET['envelope_id'] ?? $_POST['envelope_id'] ?? 0);
if ($envelopeId <= 0) {
    return ['ok' => false, 'error' => 'Sobre de firma inválido.'];
}

$result = contracts_signature_core_invoke(
    'get_evidence_package',
    ['envelope_id' => $envelopeId],
    [],
    'GET'
);
$result['envelope_id'] = $envelopeId;
return $result;

