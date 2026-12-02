<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DocuInmo · Registra un documento en la mediateca (core_media) y lo vincula
 * a un ítem del checklist en un solo paso.
 *
 * En el core real la subida física la gestiona la mediateca; aquí se registra
 * la referencia (nombre de fichero / URL) y el vínculo N:M con el ítem.
 *
 * Entrada POST:
 *   - item_id
 *   - file_name  (nombre visible del documento, p.ej. "nota_simple.pdf")
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$itemId   = di_post_int('item_id');
$fileName = di_post_str('file_name');
if ($itemId <= 0 || $fileName === '') {
    return ['ok' => false, 'error' => 'Indica el ítem y el nombre del documento.'];
}

$stItem = $pdo->prepare('SELECT expediente_id FROM mod_docuinmo_expediente_items WHERE id = ?');
$stItem->execute([$itemId]);
$expedienteId = $stItem->fetchColumn();
if ($expedienteId === false) return ['ok' => false, 'error' => 'Ítem no encontrado.'];

try {
    $pdo->beginTransaction();
    $pdo->prepare("INSERT INTO core_media (entity_type, entity_id, file_name) VALUES ('docuinmo_item', ?, ?)")
        ->execute([$itemId, $fileName]);
    $mediaId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO mod_docuinmo_item_media_links (expediente_item_id, media_id) VALUES (?, ?)')
        ->execute([$itemId, $mediaId]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Documento «' . $fileName . '» adjuntado al ítem.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'error' => 'No se pudo adjuntar el documento.'];
}
