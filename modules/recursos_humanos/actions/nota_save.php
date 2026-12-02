<?php
// modules/recursos_humanos/actions/nota_save.php - Añadir nota interna al empleado
// POST · permiso rrhh_empleados.editar.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.editar'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

$empleadoId = (int)($_GET['id'] ?? ($_POST['empleado_id'] ?? 0));
$st = $pdo->prepare('SELECT id FROM rrhh_empleados WHERE id = ?');
$st->execute([$empleadoId]);
if (!$st->fetchColumn()) return ['ok' => false, 'msg' => 'Empleado no encontrado.'];

$nota = trim((string)($_POST['nota'] ?? ''));
if ($nota === '') {
    return ['ok' => false, 'errors' => ['nota' => 'Escribe el texto de la nota.'], 'old' => $_POST];
}

$usuario = rrhh_current_user($pdo);
$pdo->prepare('INSERT INTO rrhh_notas (empleado_id, autor, nota) VALUES (?,?,?)')
    ->execute([$empleadoId, $usuario['name'], $nota]);

return ['ok' => true, 'msg' => 'Nota añadida.'];
