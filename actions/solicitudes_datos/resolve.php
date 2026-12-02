<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://www.forgenex.com | info@forgenex.com)
 */

/** @var PDO $pdo */
require_once __DIR__ . '/../../src/Privacy/data_erasure.php';

$action = strtolower(trim((string) ($_GET['action'] ?? '')));
$id = (int) ($_POST['id'] ?? 0);
$allowedStatuses = ['approved', 'rejected', 'partial', 'retry_external'];

if ($id <= 0 || !in_array($action, $allowedStatuses, true)) {
    return ['ok' => false, 'error' => 'Solicitud o acción no válida.'];
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$notes = trim((string) ($_POST['admin_notes'] ?? ''));
$summary = trim((string) ($_POST['resolution_summary'] ?? ''));

try {
    $find = $pdo->prepare('SELECT id, status, target_client_id FROM data_erasure_requests WHERE id = :id LIMIT 1');
    $find->execute([':id' => $id]);
    $row = $find->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$row) {
        return ['ok' => false, 'error' => 'La solicitud no existe.'];
    }
    $currentStatus = (string) ($row['status'] ?? '');
    if ($action !== 'retry_external' && $currentStatus !== 'pending') {
        return ['ok' => false, 'error' => 'Solo se pueden resolver solicitudes pendientes.'];
    }
    if ($action === 'retry_external' && !in_array($currentStatus, ['approved', 'partial'], true)) {
        return ['ok' => false, 'error' => 'El reintento solo aplica a solicitudes aprobadas o parciales.'];
    }

    $resolvedSummary = $summary;
    if ($action === 'retry_external') {
        $targetClientId = (int) ($row['target_client_id'] ?? 0);
        $retryResult = privacy_retry_external_detach($pdo, $targetClientId);
        if (!($retryResult['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($retryResult['error'] ?? 'No se pudo reintentar el barrido externo.')];
        }
        $report = $retryResult['report'] ?? [];
        $append = "\n\nReintento barrido externo: " . json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $summaryStmt = $pdo->prepare('SELECT resolution_summary FROM data_erasure_requests WHERE id = :id LIMIT 1');
        $summaryStmt->execute([':id' => $id]);
        $currentSummary = (string) ($summaryStmt->fetchColumn() ?: '');
        $newSummary = $currentSummary . $append;
        $updateRetry = $pdo->prepare('UPDATE data_erasure_requests SET resolution_summary = :summary, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $updateRetry->execute([':summary' => $newSummary, ':id' => $id]);
        return ['ok' => true, 'message' => 'Reintento de barrido externo completado.'];
    }

    if ($action === 'approved') {
        $targetClientId = (int) ($row['target_client_id'] ?? 0);
        $eraseResult = privacy_execute_data_erasure($pdo, $targetClientId);
        if (!($eraseResult['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($eraseResult['error'] ?? 'No se pudo ejecutar la anonimización automática.')];
        }
        $report = $eraseResult['report'] ?? [];
        $resolvedSummary = trim(($summary !== '' ? $summary . "\n\n" : '') . 'Anonimización automática completada: ' . json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    $update = $pdo->prepare('UPDATE data_erasure_requests SET status = :status, admin_notes = :admin_notes, resolution_summary = :resolution_summary, resolved_by_user_id = :user_id, resolved_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $update->execute([
        ':status' => $action,
        ':admin_notes' => $notes !== '' ? $notes : null,
        ':resolution_summary' => $resolvedSummary !== '' ? $resolvedSummary : null,
        ':user_id' => $userId > 0 ? $userId : null,
        ':id' => $id,
    ]);

    return ['ok' => true, 'message' => 'Solicitud actualizada a ' . $action . '.'];
} catch (Throwable $e) {
    error_log('Error resolviendo solicitud RGPD: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo resolver la solicitud.'];
}
