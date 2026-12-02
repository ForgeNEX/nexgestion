<?php
/**
 * Grupo Huerta · Alta/edición de fase o hito del cronograma (hue_crono_tareas).
 * Valida nombre y fechas (fin >= inicio; en hitos fin = inicio), dependencia
 * dentro de la misma obra y sin auto-referencia. Recalcula el progreso de la
 * obra (hue_obra_progreso) tras guardar.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id     = (int)($_POST['id'] ?? 0);
$prev   = $id > 0 ? hue_fetch('hue_crono_tareas', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'La fase no existe.', 'type' => 'error'];

$obraId = $prev ? (int)$prev['obra_id'] : (int)($_POST['obra_id'] ?? 0);
if (!hue_fetch('hue_obras', $obraId)) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$nombre = trim((string)($_POST['nombre'] ?? ''));
$ini    = trim((string)($_POST['fecha_inicio'] ?? ''));
$fin    = trim((string)($_POST['fecha_fin'] ?? ''));
$hito   = !empty($_POST['es_hito']) ? 1 : 0;
if ($hito && $ini !== '' && $fin === '') $fin = $ini;   // un hito es puntual
$resp   = trim((string)($_POST['responsable'] ?? '')) ?: null;
$prog   = hue_dec($_POST['progreso_pct'] ?? null) ?? ($prev['progreso_pct'] ?? 0.0);
$prog   = max(0.0, min(100.0, (float)$prog));
$dep    = (int)($_POST['dependencia_id'] ?? 0) ?: null;
$orden  = isset($_POST['orden']) ? (int)$_POST['orden'] : (int)($prev['orden'] ?? 100);

$errors = [];
if ($nombre === '') $errors['nombre'] = 'El nombre de la fase es obligatorio.';
if ($ini === '')    $errors['fecha_inicio'] = 'Fecha de inicio obligatoria.';
if ($fin === '')    $errors['fecha_fin'] = 'Fecha de fin obligatoria.';
if ($ini !== '' && $fin !== '' && $fin < $ini) $errors['fecha_fin'] = 'La fecha fin no puede ser anterior al inicio.';
if ($dep !== null) {
    $d = hue_fetch('hue_crono_tareas', $dep);
    if (!$d || (int)$d['obra_id'] !== $obraId || $dep === $id) $dep = null; // dependencia inválida: se descarta
}
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE hue_crono_tareas SET nombre=?, fecha_inicio=?, fecha_fin=?, dependencia_id=?, responsable=?, progreso_pct=?, es_hito=?, orden=? WHERE id=?')
            ->execute([$nombre, $ini, $hito ? $ini : $fin, $dep, $resp, $hito ? ($prog >= 100 ? 100 : $prog) : $prog, $hito, $orden, $id]);
        hue_audit('obras', 'hue_crono_tareas', $id, 'editar');
    } else {
        $maxOrden = (int)$pdo->query('SELECT COALESCE(MAX(orden),0) FROM hue_crono_tareas WHERE obra_id = ' . $obraId)->fetchColumn();
        $pdo->prepare('INSERT INTO hue_crono_tareas (obra_id, nombre, fecha_inicio, fecha_fin, dependencia_id, responsable, progreso_pct, es_hito, orden) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$obraId, $nombre, $ini, $hito ? $ini : $fin, $dep, $resp, $prog, $hito, $maxOrden + 10]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('obras', 'hue_crono_tareas', $id, 'crear');
    }
    hue_obra_progreso($pdo, $obraId);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la fase: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => ($hito ? 'Hito' : 'Fase') . ' «' . $nombre . '» guardado.', 'type' => 'success'];
