<?php
/** Grupo Huerta · Baja definitiva de un trabajador y sus datos RRHH asociados. */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_trabajadores.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Trabajador no indicado.', 'type' => 'error'];

try {
    // Costes imputados por los partes del trabajador (mantener el libro coherente)
    $pdo->prepare("DELETE FROM hue_costes WHERE origen = 'parte' AND origen_id IN (SELECT id FROM hue_partes WHERE trabajador_id = ?)")->execute([$id]);
    foreach (['hue_partes', 'hue_ausencias', 'hue_epis', 'hue_prl'] as $tabla) {
        $pdo->prepare("DELETE FROM $tabla WHERE trabajador_id = ?")->execute([$id]);
    }
    $pdo->prepare("DELETE FROM hue_trabajadores WHERE id = ?")->execute([$id]);
    hue_audit('rrhh', 'hue_trabajadores', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Trabajador eliminado.', 'type' => 'success'];
