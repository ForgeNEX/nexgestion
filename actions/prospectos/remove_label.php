<?php
/**
 * Quita una etiqueta asignada de un prospecto.
 */

use App\Application\Service\ProspectService;

$prospectId = (int) ($_POST['prospect_id'] ?? 0);
$labelId = (int) ($_POST['label_id'] ?? 0);
$assignmentId = (int) ($_POST['assignment_id'] ?? 0);

if (($prospectId <= 0 || $labelId <= 0) && $assignmentId > 0) {
    $stmt = $pdo->prepare('SELECT prospect_id, label_id FROM prospect_label_assignments WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $assignmentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $prospectId = (int) ($row['prospect_id'] ?? 0);
    $labelId = (int) ($row['label_id'] ?? 0);
}

$service = new ProspectService($pdo);
$result = $service->unassignLabel($prospectId, $labelId);
if (!($result['ok'] ?? false)) {
    return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo quitar la etiqueta.')];
}
return ['ok' => true, 'error' => null];
