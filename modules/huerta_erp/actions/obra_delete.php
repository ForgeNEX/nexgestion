<?php
/**
 * Grupo Huerta · Eliminar obra y TODOS sus datos de ejecución: cronograma, tareas,
 * subcontratas (+hitos), documentos (+ficheros de storage), incidencias
 * (+acciones+evidencias), costes, partes y certificaciones; los cobros pendientes
 * se retiran y los ya cobrados se conservan desligados de la obra.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyectos.eliminar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$obra = $id > 0 ? hue_fetch('hue_obras', $id) : null;
if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$storage = app_module_upload_dir('huerta_erp', 'obras') . '/';

try {
    $pdo->beginTransaction();

    // Ficheros de documentos y evidencias de incidencias
    $st = $pdo->prepare('SELECT file_name FROM hue_documentos WHERE obra_id = ? AND file_name IS NOT NULL');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $f) {
        $p = $storage . basename((string)$f);
        if ($f && is_file($p)) @unlink($p);
    }
    $st = $pdo->prepare('SELECT evidencias FROM hue_incidencias WHERE obra_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $ev) {
        foreach ((array)(json_decode((string)$ev, true) ?: []) as $f) {
            $p = $storage . basename((string)$f);
            if (is_string($f) && $f !== '' && is_file($p)) @unlink($p);
        }
    }

    $pdo->prepare('DELETE FROM hue_incidencia_acciones WHERE incidencia_id IN (SELECT id FROM hue_incidencias WHERE obra_id = ?)')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_incidencias WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_subcontrata_hitos WHERE subcontrata_id IN (SELECT id FROM hue_subcontratas WHERE obra_id = ?)')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_subcontratas WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_crono_tareas WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_tareas WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_documentos WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_costes WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_partes WHERE obra_id = ?')->execute([$id]);
    // Cobros: los ya cobrados se conservan (desligados de la obra, con su cliente);
    // los pendientes de una obra que desaparece se retiran.
    $pdo->prepare("UPDATE hue_tesoreria SET client_id = COALESCE(client_id, ?), obra_id = NULL, certificacion_id = NULL WHERE obra_id = ? AND estado = 'realizado'")
        ->execute([(int)$obra['client_id'] ?: null, $id]);
    $pdo->prepare("DELETE FROM hue_tesoreria WHERE obra_id = ? AND estado IN ('previsto','vencido')")->execute([$id]);
    $pdo->prepare('DELETE FROM hue_certificaciones WHERE obra_id = ?')->execute([$id]);
    // Desligar el presupuesto origen (queda aceptado, pero sin obra)
    $pdo->prepare('UPDATE hue_presupuestos SET obra_id = NULL WHERE obra_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM hue_obras WHERE id = ?')->execute([$id]);

    $pdo->commit();
    hue_audit('obras', 'hue_obras', $id, 'eliminar', 'numero', $obra['numero'], null);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al eliminar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Obra ' . $obra['numero'] . ' eliminada con todos sus datos.', 'type' => 'success'];
