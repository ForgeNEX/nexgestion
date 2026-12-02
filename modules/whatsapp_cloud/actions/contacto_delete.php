<?php
/**
 * whatsapp · contacto_delete — elimina un contacto de la agenda de WhatsApp.
 *
 * Decisión documentada: los MENSAJES NO se borran. wa_contactos no tiene columna de
 * "borrado lógico", así que se elimina la fila de wa_contactos y sus conversaciones
 * quedan ARCHIVADAS (archivada = 1) con un contacto_id huérfano. Así el historial
 * sigue existiendo para auditoría/exports de conversación, pero el número deja de
 * aparecer en la agenda. Si ese número vuelve a escribir, el webhook creará un
 * contacto nuevo (wa_ensure_contacto) y una conversación nueva.
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_contactos.eliminar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) { return ['ok' => false, 'error' => 'Contacto no válido.']; }

$agent = wa_current_agent($pdo, wa_current_user_id());
if ($agent['rol'] !== 'admin') {
    return ['ok' => false, 'error' => 'Solo un administrador de WhatsApp puede eliminar contactos.'];
}

$stmt = $pdo->prepare('SELECT id, nombre, nombre_perfil_wa, telefono FROM wa_contactos WHERE id = ?');
$stmt->execute([$id]);
$contacto = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$contacto) { return ['ok' => false, 'error' => 'El contacto no existe.']; }

$pdo->beginTransaction();
try {
    $stmtC = $pdo->prepare('UPDATE wa_conversaciones SET archivada = 1 WHERE contacto_id = ?');
    $stmtC->execute([$id]);
    $archivadas = (int) $stmtC->rowCount();
    $pdo->prepare('DELETE FROM wa_contactos WHERE id = ?')->execute([$id]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'error' => 'No se pudo eliminar el contacto: ' . $e->getMessage()];
}

$etiqueta = (string) ($contacto['nombre'] ?: $contacto['nombre_perfil_wa'] ?: wa_format_phone((string) $contacto['telefono']));
return [
    'ok' => true,
    'id' => $id,
    'mensaje' => 'Contacto "' . $etiqueta . '" eliminado. '
        . ($archivadas > 0 ? $archivadas . ' conversación(es) archivada(s); los mensajes se conservan.' : 'No tenía conversaciones.'),
];
