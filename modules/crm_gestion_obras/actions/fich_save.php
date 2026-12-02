<?php
/** CORECONS · Alta/edición de fichaje (go_fichajes). Al guardar imputa mano de
 *  obra al libro de costes de la obra: horas × coste/hora del trabajador
 *  (go_coste_add, idempotente por origen 'fichaje'+id del fichaje). */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_fichajes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id      = (int)($_POST['id'] ?? 0);
$trab    = (int)($_POST['trabajador_id'] ?? 0);
$obra    = (int)($_POST['obra_id'] ?? 0);
$partida = (int)($_POST['partida_id'] ?? 0) ?: null;
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$horas   = go_dec($_POST['horas'] ?? null) ?? 0.0;
$tipo    = (string)($_POST['tipo'] ?? 'normal');

$errors = [];
if ($trab <= 0) $errors['trabajador_id'] = 'Selecciona un trabajador.';
if ($obra <= 0) $errors['obra_id'] = 'Selecciona una obra.';
if ($horas <= 0) $errors['horas'] = 'Las horas deben ser mayores que 0.';
if (!isset(go_tipos_fichaje()[$tipo])) $tipo = 'normal';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    // Coste/hora individual del trabajador para imputar mano de obra
    $stT = $pdo->prepare("SELECT nombre, coste_hora FROM go_trabajadores WHERE id = ?");
    $stT->execute([$trab]);
    $t = $stT->fetch();
    if (!$t) return ['ok' => false, 'msg' => 'Trabajador no encontrado.', 'type' => 'error'];
    $costeHora = (float)$t['coste_hora'];

    if ($id > 0) {
        $pdo->prepare("UPDATE go_fichajes SET trabajador_id=?, obra_id=?, partida_id=?, fecha=?, horas=?, tipo=? WHERE id=?")
            ->execute([$trab, $obra, $partida, $fecha, $horas, $tipo, $id]);
        go_audit('rrhh', 'go_fichajes', $id, 'editar');
    } else {
        $pdo->prepare("INSERT INTO go_fichajes (trabajador_id, obra_id, partida_id, fecha, horas, tipo, origen) VALUES (?,?,?,?,?,?, 'manual')")
            ->execute([$trab, $obra, $partida, $fecha, $horas, $tipo]);
        $id = (int)$pdo->lastInsertId();
        go_audit('rrhh', 'go_fichajes', $id, 'crear');
    }

    // Imputación de mano de obra al libro de costes de la obra (idempotente)
    $concepto = 'Mano de obra · ' . (string)$t['nombre'] . ' · ' . number_format($horas, 2, ',', '.') . ' h';
    go_coste_add($pdo, $obra, 'mano_obra', 'fichaje', $id, $concepto, $horas * $costeHora, $fecha, $partida);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Fichaje guardado e imputado a la obra.', 'type' => 'success', 'id' => $id];
