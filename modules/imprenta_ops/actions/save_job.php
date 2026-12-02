<?php

require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_trabajo_detalle.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) {
    return $bootstrap;
}

$jobId = isset($_POST['id']) ? (int) $_POST['id'] : 0;
$title = trim((string) ($_POST['title'] ?? ''));
$jobType = trim((string) ($_POST['job_type'] ?? 'general'));
$status = trim((string) ($_POST['status'] ?? 'draft'));
$quantity = max(0, (int) ($_POST['quantity'] ?? 0));
$clientId = max(0, (int) ($_POST['client_id'] ?? 0));
$prospectId = max(0, (int) ($_POST['prospect_id'] ?? 0));
$proposalId = max(0, (int) ($_POST['proposal_id'] ?? 0));
$technicalNotes = trim((string) ($_POST['technical_notes'] ?? ''));

if ($title === '') {
    return ['ok' => false, 'error' => 'El título del trabajo técnico es obligatorio.'];
}

$allowedTypes = ['general', 'flyer', 'card', 'catalog', 'poster', 'packaging'];
if (!in_array($jobType, $allowedTypes, true)) {
    $jobType = 'general';
}

$allowedStatuses = ['draft', 'estimating', 'ready_for_ot', 'in_production', 'completed', 'cancelled'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'draft';
}

global $pdo;

try {
    if ($jobId > 0) {
        $stmt = $pdo->prepare('UPDATE mod_print_jobs SET title = ?, job_type = ?, status = ?, quantity = ?, client_id = ?, prospect_id = ?, proposal_id = ?, technical_notes = ? WHERE id = ?');
        $stmt->execute([
            mb_substr($title, 0, 190),
            $jobType,
            $status,
            $quantity,
            $clientId > 0 ? $clientId : null,
            $prospectId > 0 ? $prospectId : null,
            $proposalId > 0 ? $proposalId : null,
            $technicalNotes !== '' ? $technicalNotes : null,
            $jobId,
        ]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO mod_print_jobs (title, job_type, status, quantity, client_id, prospect_id, proposal_id, technical_notes, created_by_user_id) VALUES (?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            mb_substr($title, 0, 190),
            $jobType,
            $status,
            $quantity,
            $clientId > 0 ? $clientId : null,
            $prospectId > 0 ? $prospectId : null,
            $proposalId > 0 ? $proposalId : null,
            $technicalNotes !== '' ? $technicalNotes : null,
            $GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? null),
        ]);
        $jobId = (int) $pdo->lastInsertId();
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar el trabajo técnico.'];
}

$_GET['id'] = $jobId;

return ['ok' => true, 'message' => $jobId > 0 ? 'Trabajo técnico guardado.' : 'Trabajo técnico creado.'];
