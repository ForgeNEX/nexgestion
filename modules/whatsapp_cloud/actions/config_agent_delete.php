<?php
/**
 * whatsapp · Elimina un agente del módulo por usuario_id.
 * Impide borrar al último administrador activo.
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_configuracion.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$agenteActual = wa_current_agent($pdo, wa_current_user_id());
if ($agenteActual['rol'] !== 'admin') {
    return ['ok' => false, 'error' => 'Solo los administradores del módulo pueden eliminar agentes.'];
}

$usuarioId = (int) ($_POST['usuario_id'] ?? 0);
if ($usuarioId <= 0) { return ['ok' => false, 'error' => 'Usuario no válido.']; }

$st = $pdo->prepare('SELECT id, rol, activo FROM wa_agentes WHERE usuario_id = ?');
$st->execute([$usuarioId]);
$agente = $st->fetch(PDO::FETCH_ASSOC);
if (!$agente) { return ['ok' => false, 'error' => 'Ese usuario no está registrado como agente.']; }

if ((string) $agente['rol'] === 'admin' && (int) $agente['activo'] === 1) {
    $adminsActivos = (int) $pdo->query("SELECT COUNT(*) FROM wa_agentes WHERE rol = 'admin' AND activo = 1")->fetchColumn();
    if ($adminsActivos <= 1) {
        return ['ok' => false, 'error' => 'No se puede eliminar al único administrador activo del módulo. Nombra antes a otro administrador.'];
    }
}

try {
    $pdo->prepare('DELETE FROM wa_agentes WHERE usuario_id = ?')->execute([$usuarioId]);
    // Las conversaciones asignadas a ese agente quedan sin asignar para que no se pierdan de vista.
    $pdo->prepare("UPDATE wa_conversaciones SET agente_id = NULL WHERE agente_id = ? AND estado <> 'resuelta'")->execute([$usuarioId]);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo eliminar el agente: ' . $e->getMessage()];
}

$esYo = $usuarioId === wa_current_user_id();
return [
    'ok' => true,
    'mensaje' => $esYo ? 'Te has dado de baja como agente del módulo.' : 'Agente eliminado. Sus conversaciones abiertas quedan sin asignar.',
    'usuario_id' => $usuarioId,
];
