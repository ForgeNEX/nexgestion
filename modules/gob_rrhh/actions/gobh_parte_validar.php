<?php
/** NEX Obras · gob_rrhh · Validar un parte diario. Genera (si no existía ya) el fichaje de
 *  horas con origen 'parte' y le imputa el coste de mano de obra a la obra.
 *  Idempotente: si el parte ya tiene su fichaje, no se duplica. */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_partes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Parte no indicado.', 'type' => 'error'];

try {
    $st = $pdo->prepare("SELECT p.*, t.nombre AS trab_nombre, t.coste_hora
                           FROM gob_partes p LEFT JOIN gob_trabajadores t ON t.id = p.trabajador_id
                          WHERE p.id = ?");
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) return ['ok' => false, 'msg' => 'Parte no encontrado.', 'type' => 'error'];

    $obra  = (int)$p['obra_id'];
    $horas = (float)$p['horas'];
    $coste = gobh_coste_hora_trabajador($pdo, (int)$p['trabajador_id'], (float)($p['coste_hora'] ?? 0));

    $pdo->beginTransaction();

    // ¿Ya existe un fichaje derivado de este parte? (idempotencia)
    $stF = $pdo->prepare("SELECT id FROM gob_fichajes WHERE parte_id = ? LIMIT 1");
    $stF->execute([$id]);
    $fichajeId = (int)$stF->fetchColumn();

    if (!$fichajeId) {
        $pdo->prepare("INSERT INTO gob_fichajes (trabajador_id, obra_id, fecha, horas, tipo, origen, parte_id) VALUES (?,?,?,?, 'normal', 'parte', ?)")
            ->execute([(int)$p['trabajador_id'], $obra ?: null, $p['fecha'], $horas, $id]);
        $fichajeId = (int)$pdo->lastInsertId();
    } else {
        $pdo->prepare("UPDATE gob_fichajes SET trabajador_id=?, obra_id=?, fecha=?, horas=? WHERE id=?")
            ->execute([(int)$p['trabajador_id'], $obra ?: null, $p['fecha'], $horas, $fichajeId]);
    }

    // Coste de mano de obra (idempotente por origen 'fichaje'+id). gob_costes es
    // de gob_obras: gob_coste_add devuelve false SIN error si el módulo falta.
    $imputado = false;
    if ($obra > 0) {
        $concepto = 'Mano de obra (parte) · ' . (string)$p['trab_nombre'] . ' · ' . number_format($horas, 2, ',', '.') . ' h';
        $imputado = gob_coste_add($pdo, $obra, 'mano_obra', 'fichaje', $fichajeId, $concepto, $horas * $coste, $p['fecha']);
    }

    // Marcar el parte como validado
    $pdo->prepare("UPDATE gob_partes SET estado='validado', validado_by=?, validado_at=" . gob_sql_now($pdo) . " WHERE id=?")
        ->execute([gob_current_user_id(), $id]);

    $pdo->commit();
    gob_audit('rrhh', 'gob_partes', $id, 'validar', 'estado', $p['estado'], 'validado');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al validar: ' . $e->getMessage(), 'type' => 'error'];
}

if ($imputado) {
    return ['ok' => true, 'msg' => 'Parte validado: fichaje y coste generados.', 'type' => 'success'];
}
return ['ok' => true, 'type' => 'warning',
        'msg' => 'Parte validado: fichaje generado. ' . ($obra > 0
            ? '(coste no imputado: módulo Obras no instalado)'
            : '(sin obra asignada: coste no imputado)')];
