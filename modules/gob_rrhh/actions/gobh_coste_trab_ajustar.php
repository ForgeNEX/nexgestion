<?php
/**
 * NEX Obras · gob_rrhh · Ajuste manual del coste/hora de un TRABAJADOR
 * concreto (gob_coste_hora_trabajador), con prioridad sobre el cálculo por
 * categoría en la imputación de fichajes (gobh_coste_hora_trabajador()).
 * coste_hora <= 0 o vacío elimina el override (vuelve a usar el cálculo por
 * categoría / el coste_hora del trabajador).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_costes_mo.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$trabId = (int)($_POST['trabajador_id'] ?? 0);
$coste  = gob_dec($_POST['coste_hora'] ?? null);
$notas  = trim((string)($_POST['notas'] ?? '')) ?: null;

if ($trabId <= 0) return ['ok' => false, 'msg' => 'Trabajador no indicado.', 'type' => 'error'];

try {
    $stT = $pdo->prepare("SELECT nombre FROM gob_trabajadores WHERE id = ?");
    $stT->execute([$trabId]);
    $nombre = $stT->fetchColumn();
    if ($nombre === false) return ['ok' => false, 'msg' => 'El trabajador no existe.', 'type' => 'error'];

    if ($coste === null || $coste <= 0) {
        $pdo->prepare("DELETE FROM gob_coste_hora_trabajador WHERE trabajador_id = ?")->execute([$trabId]);
        gob_audit('rrhh', 'gob_coste_hora_trabajador', $trabId, 'quitar_override');
        return ['ok' => true, 'msg' => 'Override individual eliminado para ' . $nombre . ' (vuelve al cálculo por categoría).', 'type' => 'success'];
    }

    $existe = (int)$pdo->query("SELECT COUNT(*) FROM gob_coste_hora_trabajador WHERE trabajador_id = " . $trabId)->fetchColumn();
    if ($existe > 0) {
        $pdo->prepare("UPDATE gob_coste_hora_trabajador SET coste_hora=?, notas=?, updated_at=" . gob_sql_now($pdo) . " WHERE trabajador_id=?")
            ->execute([round((float)$coste, 2), $notas, $trabId]);
    } else {
        $pdo->prepare("INSERT INTO gob_coste_hora_trabajador (trabajador_id, coste_hora, notas) VALUES (?,?,?)")
            ->execute([$trabId, round((float)$coste, 2), $notas]);
    }
    gob_audit('rrhh', 'gob_coste_hora_trabajador', $trabId, 'ajuste_individual', 'coste_hora', null, round((float)$coste, 2) . ' €');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Coste/hora individual fijado para ' . $nombre . '.', 'type' => 'success'];
