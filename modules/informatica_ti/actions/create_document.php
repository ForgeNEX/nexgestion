<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_documentos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/inventory_ops.php';

$clientId = (int) ($_POST['client_id'] ?? 0);
$assetId = (int) ($_POST['asset_id'] ?? 0);
$assignedUserId = (int) ($_POST['assigned_user_id'] ?? 0);
$title = trim((string) ($_POST['title'] ?? ''));
$docType = strtolower(trim((string) ($_POST['doc_type'] ?? 'otro')));
$externalUrl = trim((string) ($_POST['external_url'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$status = strtolower(trim((string) ($_POST['status'] ?? 'vigente')));
$createdBy = isset($current_user_id) ? (int) $current_user_id : 0;

if ($clientId <= 0 || $title === '') {
    return ['ok' => false, 'error' => 'Cliente y título son obligatorios.', 'selected_client_id' => $clientId];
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

    $clientCheck = $pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
    $clientCheck->execute([':id' => $clientId]);
    if (!$clientCheck->fetchColumn()) {
        return ['ok' => false, 'error' => 'El cliente indicado no existe.', 'selected_client_id' => $clientId];
    }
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
        INSERT INTO mod_it_documents
        (client_id, asset_id, assigned_user_id, title, doc_type, external_url, notes, status, created_by, created_at, updated_at)
        VALUES
        (:client_id, :asset_id, :assigned_user_id, :title, :doc_type, :external_url, :notes, :status, :created_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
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
        ':created_by' => $createdBy > 0 ? $createdBy : null,
    ]);
    return ['ok' => true, 'selected_client_id' => $clientId, 'message' => 'Documento indexado.', 'selected_document_id' => (int) $pdo->lastInsertId()];
} catch (Throwable $e) {
    error_log('Error it create_document: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el documento.', 'selected_client_id' => $clientId];
}
