<?php
/** CORECONS · Baja definitiva de un trabajador y sus datos RRHH asociados. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_trabajadores.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Trabajador no indicado.', 'type' => 'error'];

try {
    // Costes imputados por fichajes del trabajador (mantener el libro coherente)
    $pdo->prepare("DELETE FROM go_costes WHERE origen='fichaje' AND origen_id IN (SELECT id FROM go_fichajes WHERE trabajador_id=?)")->execute([$id]);
    foreach (['go_fichajes', 'go_partes', 'go_ausencias', 'go_epis', 'go_prl'] as $tabla) {
        $pdo->prepare("DELETE FROM $tabla WHERE trabajador_id = ?")->execute([$id]);
    }
    $pdo->prepare("DELETE FROM go_trabajadores WHERE id = ?")->execute([$id]);
    go_audit('rrhh', 'go_trabajadores', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Trabajador eliminado.', 'type' => 'success'];
