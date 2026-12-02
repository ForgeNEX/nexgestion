<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · seguimiento_completar — completa (o reprograma con
 * nueva fecha) un seguimiento pendiente de cv_seguimientos. La lógica real
 * (UPDATE + encadenado si se reprograma + auditoría + cv_touch) vive en
 * cv_seguimiento_completar() de includes/dominio.php.
 *
 * Convención de ids del módulo: `id`/`captacion_id` es SIEMPRE la captación;
 * el subrecurso viaja como seguimiento_id.
 *
 * POST: captacion_id (o id), seguimiento_id, [resultado], [nueva_fecha]
 *       (datetime-local → reprograma: marca `reprogramado` y crea el siguiente).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo    = $GLOBALS['pdo'];
$captId = (int)($_POST['captacion_id'] ?? $_POST['id'] ?? 0);
$c      = $captId > 0 ? cv_captacion($captId) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Captación no encontrada.']);
}
if (!cv_puede_editar($c)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . ((string)($c['comercial_nombre'] ?: 'otro comercial')) . '. Puedes consultarla pero no editarla.']);
}

$segId     = (int)($_POST['seguimiento_id'] ?? 0);
$resultado = trim((string)($_POST['resultado'] ?? ''));
$nuevaRaw  = trim((string)($_POST['nueva_fecha'] ?? ''));

// Consulta directa: cv_fetch() lleva whitelist de tablas y (a fecha de la
// ola 1) no incluye cv_seguimientos — devolvería null para filas válidas.
$seg = null;
if ($segId > 0) {
    try {
        $st = $pdo->prepare('SELECT * FROM cv_seguimientos WHERE id = ?');
        $st->execute([$segId]);
        $seg = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) { $seg = null; }
}
if (!$seg || (int)$seg['captacion_id'] !== $captId) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El seguimiento no pertenece a esta captación.']);
}

$nuevaFecha = null;
if ($nuevaRaw !== '') {
    $t = strtotime(str_replace('T', ' ', $nuevaRaw));
    if (!$t) {
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'errors' => ['nueva_fecha' => 'La nueva fecha no es válida.'], 'old' => $_POST,
            'msg' => 'La nueva fecha del seguimiento no es válida.']);
    }
    $nuevaFecha = date('Y-m-d H:i:s', $t);
}

$r = cv_seguimiento_completar($segId, $resultado, $nuevaFecha);
if (empty($r['ok'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => (string)($r['msg'] ?? 'No se pudo completar el seguimiento.')]);
}

$msg = $nuevaFecha !== null
    ? 'Seguimiento completado y reprogramado para el ' . cv_datetime_es($nuevaFecha) . '.'
    : 'Seguimiento completado.';
return cv_action_respond(['ok' => true, 'type' => 'success', 'msg' => $msg,
    'seguimiento_id' => $segId, 'siguiente_id' => $r['siguiente_id'] ?? null]);
