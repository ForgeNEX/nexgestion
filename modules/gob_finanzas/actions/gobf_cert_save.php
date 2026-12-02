<?php
/**
 * gobf_cert_save · Alta/edición de certificación de obra (gob_certificaciones).
 * Alta: numeración automática gob_next_number('CERT'). Una certificación ya
 * FACTURADA no se puede editar (su importe respalda una factura emitida).
 * Validación → ['errors'=>…, 'old'=>$_POST]; éxito → flash array.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_certificaciones.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? gob_fetch('gob_certificaciones', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'Certificación no encontrada.', 'type' => 'error'];
if ($prev && $prev['estado'] === 'facturada') {
    return ['ok' => false, 'msg' => 'La certificación ' . $prev['numero'] . ' ya está facturada y no se puede editar.', 'type' => 'error'];
}

$obraId     = (int)($_POST['obra_id'] ?? 0);
$fase       = trim((string)($_POST['fase'] ?? ''));
$pct        = gob_dec($_POST['pct_completado'] ?? '');
$importe    = gob_dec($_POST['importe'] ?? '');
$evidencias = trim((string)($_POST['evidencias'] ?? '')) ?: null;
$fecha      = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');

$errors = [];
if ($obraId <= 0 || !gob_fetch('gob_obras', $obraId)) $errors['obra_id'] = 'Selecciona la obra.';
if ($fase === '')                                   $errors['fase'] = 'Indica la fase o hito certificado.';
if ($pct === null || $pct < 0 || $pct > 100)        $errors['pct_completado'] = 'El % completado debe estar entre 0 y 100.';
if ($importe === null || $importe <= 0)             $errors['importe'] = 'El valor certificado debe ser mayor que 0.';
if (!strtotime($fecha))                             $errors['fecha'] = 'Fecha no válida.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE gob_certificaciones SET obra_id=?, fase=?, pct_completado=?, importe=?, evidencias=?, fecha=? WHERE id=?')
            ->execute([$obraId, $fase, $pct, $importe, $evidencias, date('Y-m-d', strtotime($fecha)), $id]);
        gob_audit('finanzas', 'gob_certificaciones', $id, 'editar');
        $msg = 'Certificación ' . $prev['numero'] . ' actualizada.';
    } else {
        $numero = gob_next_number($pdo, 'CERT');
        $pdo->prepare("INSERT INTO gob_certificaciones (numero, obra_id, fase, pct_completado, importe, evidencias, estado, fecha) VALUES (?,?,?,?,?,?,'emitida',?)")
            ->execute([$numero, $obraId, $fase, $pct, $importe, $evidencias, date('Y-m-d', strtotime($fecha))]);
        $id = (int)$pdo->lastInsertId();
        gob_audit('finanzas', 'gob_certificaciones', $id, 'crear');
        $msg = 'Certificación ' . $numero . ' creada (' . gob_money($importe) . ').';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la certificación: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $msg, 'type' => 'success', 'id' => $id];
