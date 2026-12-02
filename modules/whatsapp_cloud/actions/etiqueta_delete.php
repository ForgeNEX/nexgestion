<?php
/**
 * whatsapp · etiqueta_delete — elimina una etiqueta y la quita de todas las
 * conversaciones que la tuvieran (filas de wa_conversacion_etiquetas).
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_etiquetas.eliminar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) { return ['ok' => false, 'error' => 'Etiqueta no válida.']; }

$agent = wa_current_agent($pdo, wa_current_user_id());
if ($agent['rol'] === 'lectura') { return ['ok' => false, 'error' => 'Tu rol en WhatsApp es de solo lectura.']; }

$stmt = $pdo->prepare('SELECT nombre FROM wa_etiquetas WHERE id = ?');
$stmt->execute([$id]);
$nombre = $stmt->fetchColumn();
if ($nombre === false) { return ['ok' => false, 'error' => 'La etiqueta no existe.']; }

$pdo->beginTransaction();
try {
    $del = $pdo->prepare('DELETE FROM wa_conversacion_etiquetas WHERE etiqueta_id = ?');
    $del->execute([$id]);
    $quitadas = (int) $del->rowCount();
    $pdo->prepare('DELETE FROM wa_etiquetas WHERE id = ?')->execute([$id]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'error' => 'No se pudo eliminar la etiqueta: ' . $e->getMessage()];
}

return ['ok' => true, 'id' => $id, 'conversaciones' => $quitadas,
    'mensaje' => 'Etiqueta "' . $nombre . '" eliminada' . ($quitadas > 0 ? ' y quitada de ' . $quitadas . ' conversación(es).' : '.')];
