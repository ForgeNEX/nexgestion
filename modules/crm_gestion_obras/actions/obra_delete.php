<?php
/**
 * CORECONS · Eliminar obra y TODOS sus datos de ejecución: cronograma, tareas,
 * subcontratas (+hitos), documentos (+ficheros de storage), incidencias
 * (+acciones+evidencias), costes y certificaciones.
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_proyectos.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$obra = $id > 0 ? go_fetch('go_obras', $id) : null;
if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$storage = app_module_upload_dir('crm_gestion_obras') . '/';

try {
    $pdo->beginTransaction();

    // Ficheros de documentos y evidencias de incidencias
    $st = $pdo->prepare('SELECT file_name FROM go_documentos WHERE obra_id = ? AND file_name IS NOT NULL');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $f) {
        $p = $storage . basename((string)$f);
        if ($f && is_file($p)) @unlink($p);
    }
    $st = $pdo->prepare('SELECT evidencias FROM go_incidencias WHERE obra_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $ev) {
        foreach ((array)(json_decode((string)$ev, true) ?: []) as $f) {
            $p = $storage . basename((string)$f);
            if (is_string($f) && $f !== '' && is_file($p)) @unlink($p);
        }
    }

    $pdo->prepare('DELETE FROM go_incidencia_acciones WHERE incidencia_id IN (SELECT id FROM go_incidencias WHERE obra_id = ?)')->execute([$id]);
    $pdo->prepare('DELETE FROM go_incidencias WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_subcontrata_hitos WHERE subcontrata_id IN (SELECT id FROM go_subcontratas WHERE obra_id = ?)')->execute([$id]);
    $pdo->prepare('DELETE FROM go_subcontratas WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_crono_tareas WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_tareas WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_documentos WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_costes WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_certificaciones WHERE obra_id = ?')->execute([$id]);
    // Desligar el presupuesto origen (queda aceptado, pero sin obra)
    $pdo->prepare('UPDATE go_presupuestos SET obra_id = NULL WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM go_obras WHERE id = ?')->execute([$id]);

    $pdo->commit();
    go_audit('obras', 'go_obras', $id, 'eliminar', 'numero', $obra['numero'], null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Obra ' . $obra['numero'] . ' eliminada con todos sus datos.', 'type' => 'success'];
