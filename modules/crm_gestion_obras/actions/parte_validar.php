<?php
/** CORECONS · Validar un parte diario. Genera (si no existía ya) el fichaje de
 *  horas con origen 'parte' y le imputa el coste de mano de obra a la obra.
 *  Idempotente: si el parte ya tiene su fichaje, no se duplica. */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_partes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Parte no indicado.', 'type' => 'error'];

try {
    $st = $pdo->prepare("SELECT p.*, t.nombre AS trab_nombre, t.coste_hora
                           FROM go_partes p LEFT JOIN go_trabajadores t ON t.id = p.trabajador_id
                          WHERE p.id = ?");
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) return ['ok' => false, 'msg' => 'Parte no encontrado.', 'type' => 'error'];

    $obra  = (int)$p['obra_id'];
    $horas = (float)$p['horas'];
    $coste = (float)($p['coste_hora'] ?? 0);

    $pdo->beginTransaction();

    // ¿Ya existe un fichaje derivado de este parte? (idempotencia)
    $stF = $pdo->prepare("SELECT id FROM go_fichajes WHERE parte_id = ? LIMIT 1");
    $stF->execute([$id]);
    $fichajeId = (int)$stF->fetchColumn();

    if (!$fichajeId) {
        $pdo->prepare("INSERT INTO go_fichajes (trabajador_id, obra_id, fecha, horas, tipo, origen, parte_id) VALUES (?,?,?,?, 'normal', 'parte', ?)")
            ->execute([(int)$p['trabajador_id'], $obra, $p['fecha'], $horas, $id]);
        $fichajeId = (int)$pdo->lastInsertId();
    } else {
        $pdo->prepare("UPDATE go_fichajes SET trabajador_id=?, obra_id=?, fecha=?, horas=? WHERE id=?")
            ->execute([(int)$p['trabajador_id'], $obra, $p['fecha'], $horas, $fichajeId]);
    }

    // Coste de mano de obra (idempotente por origen 'fichaje'+id)
    $concepto = 'Mano de obra (parte) · ' . (string)$p['trab_nombre'] . ' · ' . number_format($horas, 2, ',', '.') . ' h';
    go_coste_add($pdo, $obra, 'mano_obra', 'fichaje', $fichajeId, $concepto, $horas * $coste, $p['fecha']);

    // Marcar el parte como validado
    $pdo->prepare("UPDATE go_partes SET estado='validado', validado_by=?, validado_at=" . go_sql_now($pdo) . " WHERE id=?")
        ->execute([go_current_user_id(), $id]);

    $pdo->commit();
    go_audit('rrhh', 'go_partes', $id, 'validar', 'estado', $p['estado'], 'validado');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al validar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Parte validado: fichaje y coste generados.', 'type' => 'success'];
