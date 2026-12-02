<?php
/**
 * RRHH · Eliminar empleado y todo su rastro: documentos (con fichero físico),
 * notas, evaluaciones + objetivos y ausencias (des-sincronizando primero las
 * espejadas en el fichador). Audita el borrado en rrhh_audit_log.
 */
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.eliminar'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    return ['ok' => false, 'msg' => 'Empleado no válido.'];
}

$st = $pdo->prepare('SELECT * FROM rrhh_empleados WHERE id = ?');
$st->execute([$id]);
$emp = $st->fetch(PDO::FETCH_ASSOC);
if (!$emp) {
    return ['ok' => false, 'msg' => 'El empleado no existe o ya fue eliminado.'];
}

$usuario = rrhh_current_user($pdo)['name'];

try {
    // Ausencias: primero des-sincronizar las espejadas en el fichador, luego
    // borrar justificantes físicos y filas.
    $st = $pdo->prepare('SELECT * FROM rrhh_ausencias WHERE empleado_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $aus) {
        if (!empty($aus['fichador_absence_id'])) {
            rrhh_sync_ausencia_fichador($pdo, $aus, $emp, $usuario, true);
        }
        if (!empty($aus['documento_path'])) {
            rrhh_upload_delete((string)$aus['documento_path']);
        }
    }
    $pdo->prepare('DELETE FROM rrhh_ausencias WHERE empleado_id = ?')->execute([$id]);

    // Documentos (con fichero físico)
    $st = $pdo->prepare('SELECT file_path FROM rrhh_documentos WHERE empleado_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $rel) {
        rrhh_upload_delete((string)$rel);
    }
    $pdo->prepare('DELETE FROM rrhh_documentos WHERE empleado_id = ?')->execute([$id]);

    // Notas
    $pdo->prepare('DELETE FROM rrhh_notas WHERE empleado_id = ?')->execute([$id]);

    // Evaluaciones + objetivos
    $st = $pdo->prepare('SELECT id FROM rrhh_evaluaciones WHERE empleado_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $evId) {
        $pdo->prepare('DELETE FROM rrhh_evaluacion_objetivos WHERE evaluacion_id = ?')->execute([(int)$evId]);
    }
    $pdo->prepare('DELETE FROM rrhh_evaluaciones WHERE empleado_id = ?')->execute([$id]);

    // Referencias colgantes: subordinados y responsable de departamento
    $pdo->prepare('UPDATE rrhh_empleados SET responsable_id = NULL WHERE responsable_id = ?')->execute([$id]);
    $pdo->prepare('UPDATE rrhh_departamentos SET responsable_empleado_id = NULL WHERE responsable_empleado_id = ?')->execute([$id]);

    // Foto y ficha
    if (!empty($emp['foto_path'])) {
        rrhh_upload_delete((string)$emp['foto_path']);
    }
    $pdo->prepare('DELETE FROM rrhh_empleados WHERE id = ?')->execute([$id]);

    // Auditoría del borrado
    rrhh_audit($pdo, $id, 'empleado', (string)$emp['nombre'], 'eliminado', $usuario);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo eliminar el empleado: ' . $e->getMessage()];
}

return ['ok' => true, 'msg' => 'Empleado «' . (string)$emp['nombre'] . '» eliminado junto con sus documentos, notas, evaluaciones y ausencias.'];
