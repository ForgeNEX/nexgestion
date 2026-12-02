<?php
/** @var PDO $pdo */
use App\Application\Service\ProspectService;
$id = (int) ($_POST['id'] ?? 0);
$status = (string) ($_POST['status'] ?? '');
$service = new ProspectService($pdo);
$result = $service->updateFollowupStatus($id, $status);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo actualizar el estado del prospecto.')];
}
return ['ok' => true, 'error' => null];
