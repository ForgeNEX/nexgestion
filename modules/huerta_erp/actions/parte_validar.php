<?php
/** Grupo Huerta · Validar un parte diario de obra. Imputa a la obra el coste de
 *  mano de obra (horas del parte × coste/hora del trabajador) en el libro
 *  hue_costes con origen 'parte' (idempotente por parte). NO genera fichajes:
 *  la presencia la registra el fichador del CORE; como referencia se devuelve
 *  cuántas horas fichó ese día el trabajador (si tiene usuario enlazado). */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_partes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/engine.php';
require_once __DIR__ . '/../includes/hue_fichador.php';

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'msg' => 'Parte no indicado.', 'type' => 'error'];

try {
    $st = $pdo->prepare("SELECT p.*, t.nombre AS trab_nombre, t.coste_hora
                           FROM hue_partes p LEFT JOIN hue_trabajadores t ON t.id = p.trabajador_id
                          WHERE p.id = ?");
    $st->execute([$id]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) return ['ok' => false, 'msg' => 'Parte no encontrado.', 'type' => 'error'];

    $obra  = (int)$p['obra_id'];
    $horas = (float)$p['horas'];
    $coste = (float)($p['coste_hora'] ?? 0);

    $pdo->beginTransaction();
    $concepto = 'Mano de obra (parte) · ' . (string)$p['trab_nombre'] . ' · ' . number_format($horas, 2, ',', '.') . ' h';
    hue_coste_add($pdo, $obra, 'mano_obra', 'parte', $id, $concepto, $horas * $coste, (string)$p['fecha']);
    $pdo->prepare("UPDATE hue_partes SET estado='validado', validado_by=?, validado_at=" . hue_sql_now($pdo) . " WHERE id=?")
        ->execute([hue_current_user_id(), $id]);
    $pdo->commit();
    hue_audit('rrhh', 'hue_partes', $id, 'validar', 'estado', $p['estado'], 'validado');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error al validar: ' . $e->getMessage(), 'type' => 'error'];
}

// Referencia del fichador del core (solo lectura)
$ref = '';
$dia = substr((string)$p['fecha'], 0, 10);
$fich = hue_fichador_horas($pdo, [(int)$p['trabajador_id']], $dia, $dia);
if (isset($fich[(int)$p['trabajador_id']][$dia])) {
    $hf = (float)$fich[(int)$p['trabajador_id']][$dia];
    $ref = ' Fichador del core: ' . number_format($hf, 2, ',', '.') . ' h ese día' . ($horas > $hf + 0.25 ? ' (el parte declara más horas de las fichadas).' : '.');
}

return ['ok' => true, 'msg' => 'Parte validado: coste de mano de obra imputado a la obra.' . $ref, 'type' => 'success'];
