<?php
/**
 * GOOGLE BUSINESS · tarea_toggle — marca/desmarca una tarea del checklist.
 * Sin parámetro estado: alterna pendiente ⇄ aplicada (checkbox de la lista).
 * Con estado explícito (pendiente | aplicada | descartada): lo fija (botones
 * descartar / reactivar). fecha_aplicada se rellena solo al quedar aplicada.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_tareas.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$tarea = gb_fetch('gb_tareas', $id);
if (!$tarea) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La tarea no existe.']);
}

$estados = ['pendiente', 'aplicada', 'descartada'];
$nuevo   = trim((string)($_POST['estado'] ?? ''));
if (!in_array($nuevo, $estados, true)) {
    $nuevo = $tarea['estado'] === 'aplicada' ? 'pendiente' : 'aplicada';
}

$fechaAplicada = $nuevo === 'aplicada' ? date('Y-m-d H:i:s') : null;
$pdo->prepare('UPDATE gb_tareas SET estado = ?, fecha_aplicada = ? WHERE id = ?')
    ->execute([$nuevo, $fechaAplicada, $id]);

$msgs = [
    'aplicada'   => 'Tarea marcada como aplicada en Google. ¡Buen trabajo!',
    'pendiente'  => 'Tarea devuelta a pendientes.',
    'descartada' => 'Tarea descartada.',
];

return gb_action_respond(['ok' => true, 'id' => $id, 'estado' => $nuevo, 'msg' => $msgs[$nuevo]]);
