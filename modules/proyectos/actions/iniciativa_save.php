<?php
/**
 * PROYECTOS · actions/iniciativa_save.php — Alta/edición de iniciativas del
 * roadmap desde la pestaña Resumen del detalle. Valida nombre, color del
 * catálogo pj_colores_iniciativa y fechas coherentes; audita crear/editar
 * (con detalle de cambio de fechas y responsable, requisito del spec).
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_detalle.editar']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

$id     = (int)($_POST['id'] ?? 0);
$pid    = (int)($_POST['proyecto_id'] ?? 0);
$nombre = trim((string)($_POST['nombre'] ?? ''));
$color  = trim((string)($_POST['color'] ?? 'indigo'));
$resp   = (int)($_POST['responsable_user_id'] ?? 0) ?: null;
$fIni   = trim((string)($_POST['fecha_inicio'] ?? '')) ?: null;
$fFin   = trim((string)($_POST['fecha_fin'] ?? '')) ?: null;

if (!pj_fetch('pj_proyectos', $pid)) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}

$errors = [];
if ($nombre === '') $errors['ini_nombre'] = 'El nombre de la iniciativa es obligatorio.';
if (!isset(pj_colores_iniciativa()[$color])) $errors['ini_color'] = 'Color no válido.';
foreach ([['ini_fecha_inicio', $fIni], ['ini_fecha_fin', $fFin]] as [$k, $f]) {
    if ($f !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) $errors[$k] = 'Fecha no válida.';
}
if ($fIni && $fFin && $fFin < $fIni) $errors['ini_fecha_fin'] = 'La fecha fin no puede ser anterior al inicio.';
if ($resp !== null && !isset(pj_users_options()[$resp])) $errors['ini_responsable'] = 'Responsable no válido.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $prev = pj_fetch('pj_iniciativas', $id);
        if (!$prev || (int)$prev['proyecto_id'] !== $pid) {
            return ['ok' => false, 'type' => 'error', 'msg' => 'Iniciativa no encontrada en este proyecto.'];
        }
        $pdo->prepare('UPDATE pj_iniciativas SET nombre = ?, color = ?, responsable_user_id = ?, fecha_inicio = ?, fecha_fin = ? WHERE id = ?')
            ->execute([$nombre, $color, $resp, $fIni, $fFin, $id]);
        pj_audit($pid, 'pj_iniciativas', $id, 'editar', 'nombre', $prev['nombre'], $nombre);
        if ((string)$prev['fecha_inicio'] !== (string)$fIni || (string)$prev['fecha_fin'] !== (string)$fFin) {
            pj_audit($pid, 'pj_iniciativas', $id, 'fecha', 'fechas',
                ($prev['fecha_inicio'] ?? '—') . ' → ' . ($prev['fecha_fin'] ?? '—'),
                ($fIni ?? '—') . ' → ' . ($fFin ?? '—'));
        }
        if ((int)($prev['responsable_user_id'] ?? 0) !== (int)($resp ?? 0)) {
            pj_audit($pid, 'pj_iniciativas', $id, 'asignar', 'responsable_user_id',
                $prev['responsable_user_id'] ?? null, $resp);
        }
        $msg = 'Iniciativa «' . $nombre . '» actualizada.';
    } else {
        $st = $pdo->prepare('SELECT COALESCE(MAX(orden),0)+1 FROM pj_iniciativas WHERE proyecto_id = ?');
        $st->execute([$pid]);
        $orden = (int)$st->fetchColumn();
        $pdo->prepare('INSERT INTO pj_iniciativas (proyecto_id, nombre, color, responsable_user_id, fecha_inicio, fecha_fin, orden) VALUES (?,?,?,?,?,?,?)')
            ->execute([$pid, $nombre, $color, $resp, $fIni, $fFin, $orden]);
        $id = (int)$pdo->lastInsertId();
        pj_audit($pid, 'pj_iniciativas', $id, 'crear', 'nombre', null, $nombre);
        $msg = 'Iniciativa «' . $nombre . '» creada.';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar la iniciativa: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => $msg];
