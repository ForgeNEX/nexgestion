<?php
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$guard = informatica_ti_action_bootstrap(__FILE__, ['it_documentos.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

require_once __DIR__ . '/../../../db.php';

$id = (int) ($_POST['id'] ?? 0);
$clientId = (int) ($_POST['client_id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'error' => 'Documento inválido.', 'selected_client_id' => $clientId];
}

try {
    $stmt = $pdo->prepare('DELETE FROM mod_it_documents WHERE id = :id');
    $stmt->execute([':id' => $id]);
    // El indice desaparece; los archivos que pudiera tener adjuntos por el
    // selector de medios (entity_type = 'it_document') se quedan huerfanos en
    // core_media, igual que ya ocurre hoy al borrar una credencial o un
    // servicio: el modulo de Medios no hace cascada de borrado por diseño.
    return ['ok' => true, 'selected_client_id' => $clientId, 'message' => 'Documento eliminado del índice.'];
} catch (Throwable $e) {
    error_log('Error it delete_document: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo eliminar el documento.', 'selected_client_id' => $clientId];
}
