<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_dashboard.ver'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Limpia asignaciones e historial huérfanos cuyo prospect_id ya no existe
 * en mod_gpc_prospects. No toca el archivo ni los prospectos vivos.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}

$assignmentsDeleted = 0;
$historyDeleted     = 0;
$repliesDeleted     = 0;
$tagsDeleted        = 0;
$customDeleted      = 0;

try {
    $st = $pdo->prepare("DELETE FROM mod_gpc_assignments WHERE prospect_id NOT IN (SELECT id FROM mod_gpc_prospects)");
    $st->execute();
    $assignmentsDeleted = $st->rowCount();
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare("DELETE FROM mod_gpc_history WHERE prospect_id NOT IN (SELECT id FROM mod_gpc_prospects)");
    $st->execute();
    $historyDeleted = $st->rowCount();
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare("DELETE FROM mod_gpc_note_replies WHERE prospect_id NOT IN (SELECT id FROM mod_gpc_prospects)");
    $st->execute();
    $repliesDeleted = $st->rowCount();
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare("DELETE FROM mod_gpc_prospect_tags WHERE prospect_id NOT IN (SELECT id FROM mod_gpc_prospects)");
    $st->execute();
    $tagsDeleted = $st->rowCount();
} catch (Throwable $e) {}

try {
    $st = $pdo->prepare("DELETE FROM mod_gpc_custom_values WHERE prospect_id NOT IN (SELECT id FROM mod_gpc_prospects)");
    $st->execute();
    $customDeleted = $st->rowCount();
} catch (Throwable $e) {}

// Informativo: prospectos que existen pero no tienen ninguna asignación.
// No se borran; sólo se avisa para revisión manual.
$unassignedCount = 0;
try {
    $unassignedCount = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects
        WHERE id NOT IN (SELECT DISTINCT prospect_id FROM mod_gpc_assignments)")->fetchColumn();
} catch (Throwable $e) {}

$msg = "Limpieza completada · $assignmentsDeleted asignaciones, $historyDeleted eventos de historial";
if ($repliesDeleted) $msg .= ", $repliesDeleted respuestas a notas";
if ($tagsDeleted)    $msg .= ", $tagsDeleted relaciones de etiqueta";
if ($customDeleted)  $msg .= ", $customDeleted valores custom";
if ($unassignedCount > 0) $msg .= " · $unassignedCount prospectos sin propietario detectados (no se eliminan, revísalos manualmente si procede)";
return ['ok' => true, 'message' => $msg];
