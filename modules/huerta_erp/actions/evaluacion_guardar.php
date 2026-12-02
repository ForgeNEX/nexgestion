<?php
/**
 * RRHH · Alta/edición de una evaluación de desempeño con sus objetivos (portada de rrhh_evaluaciones).
 * POST: id?, trabajador_id, fecha, periodo, puntuacion (1-10), comentarios?, plan_mejora?,
 *       objetivo_titulo[] + objetivo_estado[] (cumplido|parcial|no_cumplido; títulos vacíos se ignoran).
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_rrhh.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}

$id = (int) ($_POST['id'] ?? 0);
$tid = (int) ($_POST['trabajador_id'] ?? 0);
$fecha = hue_admin_fecha($_POST['fecha'] ?? '');
$periodo = trim((string) ($_POST['periodo'] ?? ''));
$punt = (int) ($_POST['puntuacion'] ?? 0);
$coment = trim((string) ($_POST['comentarios'] ?? ''));
$plan = trim((string) ($_POST['plan_mejora'] ?? ''));

$errors = [];
$trab = hue_admin_trabajador($pdo, $tid);
if (!$trab) {
    $errors['trabajador_id'] = 'Selecciona un trabajador.';
}
if ($fecha === null) {
    $errors['fecha'] = 'Fecha no válida.';
}
if ($periodo === '') {
    $errors['periodo'] = 'Indica el periodo evaluado (p. ej. «S1 2026»).';
}
if ($punt < 1 || $punt > 10) {
    $errors['puntuacion'] = 'La puntuación debe estar entre 1 y 10.';
}
if ($id > 0) {
    $st = $pdo->prepare('SELECT COUNT(*) FROM hue_evaluaciones WHERE id = :id');
    $st->execute([':id' => $id]);
    if (!(int) $st->fetchColumn()) {
        return hue_admin_err('Evaluación no encontrada.');
    }
}
if ($errors) {
    return hue_admin_err('Revisa los campos marcados.', $errors);
}

$titulos = is_array($_POST['objetivo_titulo'] ?? null) ? $_POST['objetivo_titulo'] : [];
$estados = is_array($_POST['objetivo_estado'] ?? null) ? $_POST['objetivo_estado'] : [];
$now = tec_now();
$uid = tec_user_id();
$evaluador = '';
try {
    $st = $pdo->prepare('SELECT name FROM users WHERE id = :u');
    $st->execute([':u' => $uid]);
    $evaluador = (string) $st->fetchColumn();
} catch (Throwable $e) {
}

$pdo->beginTransaction();
try {
    if ($id > 0) {
        $pdo->prepare('UPDATE hue_evaluaciones SET trabajador_id = :t, fecha = :f, periodo = :p, puntuacion = :pu, comentarios = :c, plan_mejora = :pl, updated_at = :u WHERE id = :id')
            ->execute([':t' => $tid, ':f' => $fecha, ':p' => mb_substr($periodo, 0, 60), ':pu' => $punt, ':c' => $coment ?: null, ':pl' => $plan ?: null, ':u' => $now, ':id' => $id]);
        $pdo->prepare('DELETE FROM hue_evaluacion_objetivos WHERE evaluacion_id = :id')->execute([':id' => $id]);
        $msg = 'Evaluación actualizada.';
    } else {
        $pdo->prepare('INSERT INTO hue_evaluaciones (trabajador_id, evaluador_user_id, evaluador_nombre, fecha, periodo, puntuacion, comentarios, plan_mejora, created_at, updated_at)
            VALUES (:t, :eu, :en, :f, :p, :pu, :c, :pl, :ca, :ua)')
            ->execute([':t' => $tid, ':eu' => $uid ?: null, ':en' => $evaluador ?: null, ':f' => $fecha, ':p' => mb_substr($periodo, 0, 60), ':pu' => $punt,
                ':c' => $coment ?: null, ':pl' => $plan ?: null, ':ca' => $now, ':ua' => $now]);
        $id = (int) $pdo->lastInsertId();
        $msg = 'Evaluación registrada.';
    }
    $ins = $pdo->prepare('INSERT INTO hue_evaluacion_objetivos (evaluacion_id, titulo, estado, orden) VALUES (:e, :t, :s, :o)');
    $orden = 0;
    foreach ($titulos as $i => $t) {
        $t = trim((string) $t);
        if ($t === '') {
            continue;
        }
        $e = (string) ($estados[$i] ?? 'parcial');
        if (!isset(hue_admin_estados_objetivo()[$e])) {
            $e = 'parcial';
        }
        $ins->execute([':e' => $id, ':t' => mb_substr($t, 0, 255), ':s' => $e, ':o' => $orden++]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    return hue_admin_err('No se pudo guardar la evaluación: ' . $e->getMessage());
}

if ($trab['user_id'] > 0 && function_exists('core_notify')) {
    try {
        core_notify($trab['user_id'], 'Tienes una nueva evaluación de desempeño (' . $periodo . ', ' . $punt . '/10).', 'info',
            'router.php?view=hue_rrhh&tab=evaluaciones&trab=' . $tid, ['module' => 'huerta_erp', 'entity_type' => 'evaluacion', 'entity_id' => $id]);
    } catch (Throwable $e) {
    }
}
return hue_admin_ok($msg, ['id' => $id]);
