<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$tareaId = (int) ($_POST['tarea_id'] ?? 0);
if ($tareaId <= 0) { return ['ok' => false, 'error' => 'Tarea no válida.']; }

$stmt = $pdo->prepare('SELECT id, conversacion_id, titulo, completada FROM wa_tareas WHERE id = :id');
$stmt->execute(['id' => $tareaId]);
$tarea = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$tarea) { return ['ok' => false, 'error' => 'La tarea no existe.']; }

$nuevo = (int) $tarea['completada'] === 1 ? 0 : 1;
$pdo->prepare('UPDATE wa_tareas SET completada = :c WHERE id = :id')->execute(['c' => $nuevo, 'id' => $tareaId]);

if ($nuevo === 1) {
    wa_system_message($pdo, (int) $tarea['conversacion_id'], 'Tarea completada: ' . $tarea['titulo']);
}

return ['ok' => true, 'tarea_id' => $tareaId, 'completada' => (bool) $nuevo];
