<?php

declare(strict_types=1);

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../lib/simulated_provider.php';
require_once __DIR__ . '/../lib/signature_service.php';

$guard = firmas_digitales_action_bootstrap(
    ['firmas_digitales_core.ver', 'firmas_digitales_core.crear', 'firmas_digitales_core.gestionar'],
    ['GET', 'POST']
);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;
$basePath = realpath(__DIR__ . '/../../../');
$service = new FirmasDigitalesSignatureService($pdo, (string) $basePath);
$operation = strtolower(trim((string) ($_GET['action'] ?? '')));
$input = $_POST;
if (isset($_POST['input_json'])) {
    $decoded = json_decode((string) $_POST['input_json'], true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'input_json no es válido.'];
    }
    $input = $decoded;
}
$idempotencyKey = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? $_POST['idempotency_key'] ?? ''));
$actorUserId = (int) ($GLOBALS['current_user_id'] ?? 0);

try {
    $result = match ($operation) {
        'create_envelope' => $service->createEnvelope($input, $idempotencyKey, $actorUserId),
        'start_signing' => $service->startSigning((int) ($input['envelope_id'] ?? $_GET['envelope_id'] ?? 0), $idempotencyKey, $actorUserId),
        'get_status' => $service->getStatus((int) ($input['envelope_id'] ?? $_GET['envelope_id'] ?? 0)),
        'validate_signature' => $service->validateSignature((int) ($input['envelope_id'] ?? $_GET['envelope_id'] ?? 0), (string) ($input['policy_version'] ?? 'simulated-1')),
        'get_evidence_package' => $service->getEvidencePackage((int) ($input['envelope_id'] ?? $_GET['envelope_id'] ?? 0), $actorUserId),
        'cancel_envelope' => $service->cancelEnvelope((int) ($input['envelope_id'] ?? $_GET['envelope_id'] ?? 0), (string) ($input['reason'] ?? ''), $actorUserId),
        default => throw new InvalidArgumentException('Operación de capability no reconocida.'),
    };
    return ['ok' => $result !== null, 'data' => $result];
} catch (InvalidArgumentException $exception) {
    return ['ok' => false, 'error' => $exception->getMessage()];
} catch (Throwable $exception) {
    error_log('[firmas_digitales] capability error: ' . $exception->getMessage());
    return ['ok' => false, 'error' => 'No se pudo completar la operación de firmas.'];
}
