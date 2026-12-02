<?php
/**
 * Guarda un elemento del checklist documental de captación.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$propertyId = (int) ($_POST['property_id'] ?? 0);
$documentId = (int) ($_POST['document_id'] ?? 0);
$documentType = trim((string) ($_POST['document_type'] ?? 'other'));
$category = trim((string) ($_POST['category'] ?? 'legal'));
$label = trim((string) ($_POST['label'] ?? ''));
$status = trim((string) ($_POST['status'] ?? 'pending'));
$isRequired = isset($_POST['is_required']) ? 1 : 0;
$dueDate = re_normalize_date((string) ($_POST['due_date'] ?? '')) ?? '';
$issuedAt = re_normalize_date((string) ($_POST['issued_at'] ?? '')) ?? '';
$expiresAt = re_normalize_date((string) ($_POST['expires_at'] ?? '')) ?? '';
$mediaId = (int) ($_POST['media_id'] ?? 0);
$notes = trim((string) ($_POST['notes'] ?? ''));
$validationNotes = trim((string) ($_POST['validation_notes'] ?? ''));
$userId = isset($current_user_id) ? (int) $current_user_id : 0;
$documentTypes = re_get_property_document_type_options();
$statusOptions = re_get_property_document_status_options();
$categoryOptions = re_get_document_category_options();

if (!re_property_exists($pdo, $propertyId)) {
    return ['ok' => false, 'error' => 'El inmueble seleccionado no existe.'];
}
if (!isset($documentTypes[$documentType])) {
    $documentType = 'other';
}
if (!isset($categoryOptions[$category])) {
    $category = 'legal';
}
if ($label === '') {
    $label = $documentTypes[$documentType];
}
if (!isset($statusOptions[$status])) {
    $status = 'pending';
}
if ($mediaId > 0) {
    $mediaStmt = $pdo->prepare("SELECT id FROM mod_re_images WHERE id = :id AND property_id = :property_id AND media_kind = 'document' LIMIT 1");
    $mediaStmt->execute([':id' => $mediaId, ':property_id' => $propertyId]);
    if (!$mediaStmt->fetchColumn()) {
        $mediaId = 0;
    }
}

$receivedAt = in_array($status, ['received', 'validated'], true) ? date('Y-m-d H:i:s') : null;
$validatedAt = $status === 'validated' ? date('Y-m-d H:i:s') : null;
$validatedByUserId = $status === 'validated' && $userId > 0 ? $userId : null;

try {
    $existingId = $documentId;
    if ($existingId <= 0) {
        $find = $pdo->prepare('SELECT id FROM mod_re_property_documents WHERE property_id = :property_id AND document_type = :document_type LIMIT 1');
        $find->execute([':property_id' => $propertyId, ':document_type' => $documentType]);
        $existingId = (int) ($find->fetchColumn() ?: 0);
    }

    if ($existingId > 0) {
        $stmt = $pdo->prepare('
            UPDATE mod_re_property_documents
            SET category = :category, label = :label, status = :status, is_required = :is_required, due_date = :due_date,
                issued_at = :issued_at, expires_at = :expires_at, received_at = :received_at, validated_at = :validated_at,
                media_id = :media_id, notes = :notes, validation_notes = :validation_notes,
                validated_by_user_id = :validated_by_user_id, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND property_id = :property_id
        ');
        $stmt->execute([
            ':id' => $existingId,
            ':property_id' => $propertyId,
            ':category' => $category,
            ':label' => $label,
            ':status' => $status,
            ':is_required' => $isRequired,
            ':due_date' => $dueDate !== '' ? $dueDate : null,
            ':issued_at' => $issuedAt !== '' ? $issuedAt : null,
            ':expires_at' => $expiresAt !== '' ? $expiresAt : null,
            ':received_at' => $receivedAt,
            ':validated_at' => $validatedAt,
            ':media_id' => $mediaId > 0 ? $mediaId : null,
            ':notes' => $notes !== '' ? $notes : null,
            ':validation_notes' => $validationNotes !== '' ? $validationNotes : null,
            ':validated_by_user_id' => $validatedByUserId,
        ]);
    } else {
        $stmt = $pdo->prepare('
            INSERT INTO mod_re_property_documents
                (property_id, document_type, category, label, status, is_required, due_date, issued_at, expires_at, received_at, validated_at, media_id, notes, validation_notes, validated_by_user_id, created_by_user_id)
            VALUES
                (:property_id, :document_type, :category, :label, :status, :is_required, :due_date, :issued_at, :expires_at, :received_at, :validated_at, :media_id, :notes, :validation_notes, :validated_by_user_id, :created_by_user_id)
        ');
        $stmt->execute([
            ':property_id' => $propertyId,
            ':document_type' => $documentType,
            ':category' => $category,
            ':label' => $label,
            ':status' => $status,
            ':is_required' => $isRequired,
            ':due_date' => $dueDate !== '' ? $dueDate : null,
            ':issued_at' => $issuedAt !== '' ? $issuedAt : null,
            ':expires_at' => $expiresAt !== '' ? $expiresAt : null,
            ':received_at' => $receivedAt,
            ':validated_at' => $validatedAt,
            ':media_id' => $mediaId > 0 ? $mediaId : null,
            ':notes' => $notes !== '' ? $notes : null,
            ':validation_notes' => $validationNotes !== '' ? $validationNotes : null,
            ':validated_by_user_id' => $validatedByUserId,
            ':created_by_user_id' => $userId > 0 ? $userId : null,
        ]);
        $existingId = (int) $pdo->lastInsertId();
    }

    re_record_activity(
        $pdo,
        $propertyId,
        'document_updated',
        'Checklist documental actualizado',
        $label . ': ' . ($statusOptions[$status] ?? $status),
        ['document_type' => $documentType, 'status' => $status, 'due_date' => $dueDate],
        $userId
    );
    $_GET['id'] = $propertyId;
    return ['ok' => true, 'id' => $propertyId, 'document_id' => $existingId, 'message' => 'Documento actualizado correctamente.'];
} catch (Throwable $e) {
    error_log('Error saving real_estate document: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el documento.'];
}
