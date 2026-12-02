<?php
// modules/recursos_humanos/actions/nota_delete.php - Eliminar nota interna
// POST · permiso rrhh_empleados.editar.

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.editar'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

$notaId = (int)($_POST['nota_id'] ?? ($_POST['id'] ?? 0));
$st = $pdo->prepare('SELECT id FROM rrhh_notas WHERE id = ?');
$st->execute([$notaId]);
if (!$st->fetchColumn()) return ['ok' => false, 'msg' => 'Nota no encontrada.'];

$pdo->prepare('DELETE FROM rrhh_notas WHERE id = ?')->execute([$notaId]);

return ['ok' => true, 'msg' => 'Nota eliminada.'];
