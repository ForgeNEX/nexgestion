<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
$titulo = trim((string) ($_POST['titulo'] ?? ''));
$fecha = trim((string) ($_POST['fecha'] ?? ''));
$responsableId = (int) ($_POST['responsable_id'] ?? 0);

if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }
if ($titulo === '') { return ['ok' => false, 'error' => 'Indica el título de la tarea.']; }

$stmt = $pdo->prepare('SELECT contacto_id FROM wa_conversaciones WHERE id = :id');
$stmt->execute(['id' => $conversacionId]);
$contactoId = $stmt->fetchColumn();
if (!$contactoId) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$ins = $pdo->prepare('INSERT INTO wa_tareas (conversacion_id, contacto_id, titulo, fecha, responsable_id, completada, creado_en)
                       VALUES (:c, :ct, :t, :f, :r, 0, :now)');
$ins->execute([
    'c' => $conversacionId,
    'ct' => (int) $contactoId,
    't' => $titulo,
    'f' => $fecha !== '' ? $fecha : null,
    'r' => $responsableId > 0 ? $responsableId : null,
    'now' => date('Y-m-d H:i:s'),
]);
$tareaId = (int) $pdo->lastInsertId();

wa_system_message($pdo, $conversacionId, 'Tarea creada: ' . $titulo);

return ['ok' => true, 'tarea_id' => $tareaId, 'conversacion_id' => $conversacionId];
