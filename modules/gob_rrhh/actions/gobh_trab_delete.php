<?php
/** NEX Obras · gob_rrhh · Baja definitiva de un trabajador y sus datos RRHH asociados. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_trabajadores.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Trabajador no indicado.', 'type' => 'error'];

try {
    // Costes imputados por sus fichajes: reversión vía contrato de base (degrada
    // en silencio si el módulo Obras / gob_costes no está instalado).
    $stF = $pdo->prepare('SELECT id FROM gob_fichajes WHERE trabajador_id = ?');
    $stF->execute([$id]);
    foreach ($stF->fetchAll(PDO::FETCH_COLUMN) as $fid) {
        gob_coste_delete_origen($pdo, 'fichaje', (int)$fid);
    }
    foreach (['gob_fichajes', 'gob_partes', 'gob_ausencias', 'gob_epis', 'gob_prl'] as $tabla) {
        $pdo->prepare("DELETE FROM $tabla WHERE trabajador_id = ?")->execute([$id]);
    }
    $pdo->prepare("DELETE FROM gob_trabajadores WHERE id = ?")->execute([$id]);
    gob_audit('rrhh', 'gob_trabajadores', $id, 'eliminar');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Trabajador eliminado.', 'type' => 'success'];
