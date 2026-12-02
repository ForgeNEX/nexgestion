<?php
/**
 * Asigna una etiqueta a un prospecto (sin duplicados).
 */

use App\Application\Service\ProspectService;

$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$labelId = (int) ($_POST['label_id'] ?? 0);

$service = new ProspectService($pdo);
$result = $service->assignLabel($prospectId, $labelId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo asignar la etiqueta.')];
}
return ['ok' => true, 'error' => null];
