<?php
// modules/recursos_humanos/actions/empleado_ai_summary.php - Resumen IA del empleado
// GET/POST · permiso rrhh_empleados.ver · el router lo emite como JSON (fetch + &ajax=1).

require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.ver'], ['GET', 'POST']);
if (!$g['ok']) return $g;
global $pdo;

$id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
if ($id <= 0) return ['ok' => false, 'error' => 'Empleado no indicado.'];

$analisis = rrhh_absentismo_analisis($pdo, $id);

return [
    'ok'      => true,
    'resumen' => rrhh_ai_resumen_empleado($pdo, $id),
    'riesgo'  => $analisis[0] ?? null,
];
