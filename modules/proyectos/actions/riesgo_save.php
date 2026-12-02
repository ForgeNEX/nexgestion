<?php
/**
 * PROYECTOS · actions/riesgo_save.php — Alta/edición de riesgos. El nivel se
 * calcula SIEMPRE en servidor: peso(probabilidad) × peso(impacto) con los
 * pesos 1-3 de los catálogos pj_probabilidades/pj_impactos (nivel 1-9). Si el
 * riesgo pasa a nivel alto (≥6) estando abierto — nuevo o antes <6 — se
 * notifica al responsable del proyecto con clave idempotente riesgo_alto:ID
 * y se marca alerta_enviada=1. Audita crear/editar.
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
$desc   = trim((string)($_POST['descripcion'] ?? ''));
$prob   = trim((string)($_POST['probabilidad'] ?? 'media'));
$imp    = trim((string)($_POST['impacto'] ?? 'medio'));
$mitig  = trim((string)($_POST['mitigacion'] ?? '')) ?: null;
$resp   = (int)($_POST['responsable_user_id'] ?? 0) ?: null;
$estado = trim((string)($_POST['estado'] ?? 'abierto'));

$p = pj_fetch('pj_proyectos', $pid);
if (!$p) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Proyecto no encontrado.'];
}

$errors = [];
if ($desc === '') $errors['riesgo_descripcion'] = 'Describe el riesgo.';
if (!isset(pj_probabilidades()[$prob])) $errors['riesgo_probabilidad'] = 'Probabilidad no válida.';
if (!isset(pj_impactos()[$imp])) $errors['riesgo_impacto'] = 'Impacto no válido.';
if (!isset(pj_estados_riesgo()[$estado])) $errors['riesgo_estado'] = 'Estado no válido.';
if ($errors) return ['errors' => $errors, 'old' => $_POST];

$nivel = (int)pj_probabilidades()[$prob]['peso'] * (int)pj_impactos()[$imp]['peso'];
$now   = date('Y-m-d H:i:s'); // PHP, no SQL — portabilidad

try {
    $nivelPrevio    = null;
    $alertaEnviada  = 0;
    if ($id > 0) {
        $prev = pj_fetch('pj_riesgos', $id);
        if (!$prev || (int)$prev['proyecto_id'] !== $pid) {
            return ['ok' => false, 'type' => 'error', 'msg' => 'Riesgo no encontrado en este proyecto.'];
        }
        $nivelPrevio   = (int)$prev['nivel'];
        $alertaEnviada = (int)$prev['alerta_enviada'];
        $pdo->prepare('UPDATE pj_riesgos SET descripcion = ?, probabilidad = ?, impacto = ?, nivel = ?, mitigacion = ?, responsable_user_id = ?, estado = ?, updated_at = ? WHERE id = ?')
            ->execute([$desc, $prob, $imp, $nivel, $mitig, $resp, $estado, $now, $id]);
        pj_audit($pid, 'pj_riesgos', $id, 'editar', 'nivel', $nivelPrevio, $nivel);
        $msg = 'Riesgo actualizado (nivel ' . $nivel . ').';
    } else {
        $pdo->prepare('INSERT INTO pj_riesgos (proyecto_id, descripcion, probabilidad, impacto, nivel, mitigacion, responsable_user_id, estado, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$pid, $desc, $prob, $imp, $nivel, $mitig, $resp, $estado, $now, $now]);
        $id = (int)$pdo->lastInsertId();
        pj_audit($pid, 'pj_riesgos', $id, 'crear', 'nivel', null, $nivel);
        $msg = 'Riesgo registrado (nivel ' . $nivel . ').';
    }

    // Alerta de riesgo alto: nuevo con nivel≥6, o que cruza el umbral al editar
    if ($nivel >= 6 && $estado === 'abierto' && ($nivelPrevio === null || $nivelPrevio < 6)) {
        $notificado = pj_notify(
            (int)($p['responsable_user_id'] ?? 0) ?: pj_current_user_id(),
            'warning',
            'Riesgo alto en «' . (string)$p['nombre'] . '»',
            'Nivel ' . $nivel . '/9 · ' . mb_substr($desc, 0, 140),
            'router.php?view=proyectos_detalle&id=' . $pid . '&tab=riesgos',
            'riesgo_alto:' . $id
        );
        if ($notificado || !$alertaEnviada) {
            $pdo->prepare('UPDATE pj_riesgos SET alerta_enviada = 1 WHERE id = ?')->execute([$id]);
        }
        $msg .= ' Se ha alertado al responsable del proyecto.';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar el riesgo: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => $msg, 'nivel' => $nivel];
