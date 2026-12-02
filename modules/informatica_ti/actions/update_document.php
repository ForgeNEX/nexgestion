<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_documentos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$id = (int) ($_POST['id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
$assetId = (int) ($_POST['asset_id'] ?? 0);
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$docType = strtolower(trim((string) ($_POST['doc_type'] ?? 'otro')));
$externalUrl = trim((string) ($_POST['external_url'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$status = strtolower(trim((string) ($_POST['status'] ?? 'vigente')));

if ($id <= 0 || $clientId <= 0 || $title === '') {
    return ['ok' => false, 'error' => 'Documento, cliente y título son obligatorios.', 'selected_client_id' => $clientId];
}
if (!array_key_exists($docType, it_inventory_document_type_catalog())) {
    $docType = 'otro';
}
if (!array_key_exists($status, it_inventory_document_status_catalog())) {
    $status = 'vigente';
}
if ($externalUrl !== '' && !preg_match('/^https?:\/\//i', $externalUrl)) {
    return ['ok' => false, 'error' => 'El enlace debe empezar por http:// o https://', 'selected_client_id' => $clientId];
}

try {
    it_inventory_ensure_schema($pdo);

    if ($assetId > 0) {
        $assetCheck = $pdo->prepare('SELECT id FROM mod_it_assets WHERE id = :id AND client_id = :client_id LIMIT 1');
        $assetCheck->execute([':id' => $assetId, ':client_id' => $clientId]);
        if (!$assetCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El activo indicado no pertenece a este cliente.', 'selected_client_id' => $clientId];
        }
    }
    if ($assignedUserId > 0) {
        $userCheck = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
        $userCheck->execute([':id' => $assignedUserId]);
        if (!$userCheck->fetchColumn()) {
            return ['ok' => false, 'error' => 'El responsable indicado no existe.', 'selected_client_id' => $clientId];
        }
    }

    $stmt = $pdo->prepare('
        UPDATE mod_it_documents SET
            client_id = :client_id, asset_id = :asset_id, assigned_user_id = :assigned_user_id,
            title = :title, doc_type = :doc_type, external_url = :external_url, notes = :notes,
            status = :status, updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ');
    $stmt->execute([
        ':client_id' => $clientId,
        ':asset_id' => $assetId > 0 ? $assetId : null,
        ':assigned_user_id' => $assignedUserId > 0 ? $assignedUserId : null,
        ':title' => mb_substr($title, 0, 220, 'UTF-8'),
        ':doc_type' => $docType,
        ':external_url' => $externalUrl !== '' ? mb_substr($externalUrl, 0, 500, 'UTF-8') : null,
        ':notes' => $notes !== '' ? mb_substr($notes, 0, 2000, 'UTF-8') : null,
        ':status' => $status,
        ':id' => $id,
    ]);
    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare('SELECT id FROM mod_it_documents WHERE id = :id LIMIT 1');
        $check->execute([':id' => $id]);
        if (!$check->fetchColumn()) {
            return ['ok' => false, 'error' => 'Documento no encontrado.', 'selected_client_id' => $clientId];
        }
    }
    return ['ok' => true, 'selected_client_id' => $clientId, 'message' => 'Documento actualizado.'];
} catch (Throwable $e) {
    error_log('Error it update_document: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo actualizar el documento.', 'selected_client_id' => $clientId];
}
