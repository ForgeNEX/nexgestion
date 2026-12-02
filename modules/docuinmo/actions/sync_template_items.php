<?php
require_once __DIR__ . '/_guard.php';
$guard = docuinmo_action_bootstrap(__FILE__, ['docuinmo_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * DocuInmo · Re-sincroniza el checklist de un expediente desde las plantillas
 * de su tipo de operación (solo añade los ítems que falten; no toca los que
 * ya existen ni sus estados).
 *
 * Entrada POST: expediente_id
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$expedienteId = di_post_int('expediente_id');
if ($expedienteId <= 0) return ['ok' => false, 'error' => 'Expediente inválido.'];

$stExp = $pdo->prepare('SELECT operacion_tipo FROM mod_docuinmo_expedientes WHERE id = ?');
$stExp->execute([$expedienteId]);
$tipo = $stExp->fetchColumn();
if ($tipo === false) return ['ok' => false, 'error' => 'Expediente no encontrado.'];

try {
    $stBefore = $pdo->prepare('SELECT COUNT(*) FROM mod_docuinmo_expediente_items WHERE expediente_id = ?');
    $stBefore->execute([$expedienteId]);
    $before = (int)$stBefore->fetchColumn();

    di_sync_template_items_from_action($pdo, $expedienteId, (string)$tipo);

    $stBefore->execute([$expedienteId]);
    $added = (int)$stBefore->fetchColumn() - $before;
    return ['ok' => true, 'message' => $added > 0
        ? "Checklist sincronizado: {$added} ítems nuevos desde la plantilla."
        : 'El checklist ya estaba al día con la plantilla.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo sincronizar el checklist.'];
}
