<?php
/**
 * PROYECTOS · actions/hito_save.php — Alta/edición de hitos y entregas
 * (pestaña Entregas del detalle). Valida nombre, tipo del catálogo
 * pj_tipos_hito y fecha objetivo; audita crear/editar destacando el cambio
 * de fecha (requisito del spec §9).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.crear']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$pid    = (int)($_POST['proyecto_id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$tipo   = trim((string)($_POST['tipo'] ?? 'hito'));
$desc   = trim((string)($_POST['descripcion'] ?? '')) ?: null;
$fecha  = trim((string)($_POST['fecha_objetivo'] ?? ''));
$iniId  = (int)($_POST['iniciativa_id'] ?? 0) ?: null;
$reqAp  = !empty($_POST['requiere_aprobacion']) ? 1 : 0;

if (!pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}

$errors = [];
if ($nombre === '') $errors['hito_nombre'] = 'El nombre es obligatorio.';
if (!isset(pj_tipos_hito()[$tipo])) $errors['hito_tipo'] = 'Tipo no válido.';
if ($fecha === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $errors['hito_fecha'] = 'Indica una fecha objetivo válida.';
if ($iniId !== null) {
    $ini = pj_fetch('pj_iniciativas', $iniId);
    if (!$ini || (int)$ini['proyecto_id'] !== $pid) $errors['hito_iniciativa'] = 'Iniciativa no válida para este proyecto.';
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $prev = pj_fetch('pj_hitos', $id);
        if (!$prev || (int)$prev['proyecto_id'] !== $pid) {
            return ['ok' => false, 'type' => 'error', 'msg' => 'Hito no encontrado en este proyecto.'];
        }
        $pdo->prepare('UPDATE pj_hitos SET nombre = ?, tipo = ?, descripcion = ?, fecha_objetivo = ?, iniciativa_id = ?, requiere_aprobacion = ? WHERE id = ?')
            ->execute([$nombre, $tipo, $desc, $fecha, $iniId, $reqAp, $id]);
        pj_audit($pid, 'pj_hitos', $id, 'editar', 'nombre', $prev['nombre'], $nombre);
        if ((string)$prev['fecha_objetivo'] !== $fecha) {
            pj_audit($pid, 'pj_hitos', $id, 'fecha', 'fecha_objetivo', $prev['fecha_objetivo'], $fecha);
        }
        $msg = ucfirst(pj_tipos_hito()[$tipo]['label']) . ' «' . $nombre . '» actualizada.';
    } else {
        $pdo->prepare('INSERT INTO pj_hitos (proyecto_id, iniciativa_id, nombre, tipo, descripcion, fecha_objetivo, requiere_aprobacion) VALUES (?,?,?,?,?,?,?)')
            ->execute([$pid, $iniId, $nombre, $tipo, $desc, $fecha, $reqAp]);
        $id = (int)$pdo->lastInsertId();
        pj_audit($pid, 'pj_hitos', $id, 'crear', 'fecha_objetivo', null, $fecha);
        $msg = ucfirst(pj_tipos_hito()[$tipo]['label']) . ' «' . $nombre . '» creada para el ' . pj_date_es($fecha) . '.';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar el hito: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => $msg];
