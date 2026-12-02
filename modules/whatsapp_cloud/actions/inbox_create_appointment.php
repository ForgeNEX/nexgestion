<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
$titulo = trim((string) ($_POST['titulo'] ?? ''));
$fecha = trim((string) ($_POST['fecha'] ?? ''));
$hora = trim((string) ($_POST['hora'] ?? ''));
$duracion = (int) ($_POST['duracion_min'] ?? 30);
$agenteId = (int) ($_POST['agente_id'] ?? 0);

if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }
if ($titulo === '') { return ['ok' => false, 'error' => 'Indica el título de la cita.']; }
if ($fecha === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) { return ['ok' => false, 'error' => 'Indica una fecha válida (AAAA-MM-DD).']; }
if ($hora === '' || !preg_match('/^\d{2}:\d{2}$/', $hora)) { return ['ok' => false, 'error' => 'Indica una hora válida (HH:MM).']; }
if ($duracion <= 0) { $duracion = 30; }

$stmt = $pdo->prepare('SELECT contacto_id FROM wa_conversaciones WHERE id = :id');
$stmt->execute(['id' => $conversacionId]);
$contactoId = $stmt->fetchColumn();
if (!$contactoId) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$ins = $pdo->prepare('INSERT INTO wa_citas (conversacion_id, contacto_id, titulo, fecha, hora, duracion_min, agente_id, creado_en)
                       VALUES (:c, :ct, :t, :f, :h, :d, :ag, :now)');
$ins->execute([
    'c' => $conversacionId,
    'ct' => (int) $contactoId,
    't' => $titulo,
    'f' => $fecha,
    'h' => $hora,
    'd' => $duracion,
    'ag' => $agenteId > 0 ? $agenteId : (wa_current_user_id() ?: null),
    'now' => date('Y-m-d H:i:s'),
]);
$citaId = (int) $pdo->lastInsertId();

wa_system_message($pdo, $conversacionId, 'Cita agendada: ' . $titulo . ' el ' . $fecha . ' ' . $hora);

return ['ok' => true, 'cita_id' => $citaId, 'conversacion_id' => $conversacionId];
