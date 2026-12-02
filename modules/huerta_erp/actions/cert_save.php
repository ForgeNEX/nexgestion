<?php
/**
 * cert_save · Alta/edición de certificación de obra (hue_certificaciones).
 * Alta: numeración automática hue_next_number('CERT'). Una certificación ya
 * FACTURADA no se puede editar (su importe respalda la factura emitida en el core).
 * Validación → ['errors'=>…, 'old'=>$_POST]; éxito → flash array.
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_certificaciones.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? 0);
$prev = $id > 0 ? hue_fetch('hue_certificaciones', $id) : null;
if ($id > 0 && !$prev) return ['ok' => false, 'msg' => 'Certificación no encontrada.', 'type' => 'error'];
if ($prev && $prev['estado'] === 'facturada') {
    return ['ok' => false, 'msg' => 'La certificación ' . $prev['numero'] . ' ya está facturada y no se puede editar.', 'type' => 'error'];
}

$obraId     = (int)($_POST['obra_id'] ?? 0);
$fase       = trim((string)($_POST['fase'] ?? ''));
$pct        = hue_dec($_POST['pct_completado'] ?? '');
$importe    = hue_dec($_POST['importe'] ?? '');
$evidencias = trim((string)($_POST['evidencias'] ?? '')) ?: null;
$fecha      = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');

$errors = [];
if ($obraId <= 0 || !hue_fetch('hue_obras', $obraId)) $errors['obra_id'] = 'Selecciona la obra.';
if ($fase === '')                                   $errors['fase'] = 'Indica la fase o hito certificado.';
if ($pct === null || $pct < 0 || $pct > 100)        $errors['pct_completado'] = 'El % completado debe estar entre 0 y 100.';
if ($importe === null || $importe <= 0)             $errors['importe'] = 'El valor certificado debe ser mayor que 0.';
if (!strtotime($fecha))                             $errors['fecha'] = 'Fecha no válida.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE hue_certificaciones SET obra_id=?, fase=?, pct_completado=?, importe=?, evidencias=?, fecha=? WHERE id=?')
            ->execute([$obraId, $fase, $pct, $importe, $evidencias, date('Y-m-d', strtotime($fecha)), $id]);
        hue_audit('finanzas', 'hue_certificaciones', $id, 'editar');
        $msg = 'Certificación ' . $prev['numero'] . ' actualizada.';
    } else {
        $numero = hue_next_number($pdo, 'CERT');
        $pdo->prepare("INSERT INTO hue_certificaciones (numero, obra_id, fase, pct_completado, importe, evidencias, estado, fecha) VALUES (?,?,?,?,?,?,'emitida',?)")
            ->execute([$numero, $obraId, $fase, $pct, $importe, $evidencias, date('Y-m-d', strtotime($fecha))]);
        $id = (int)$pdo->lastInsertId();
        hue_audit('finanzas', 'hue_certificaciones', $id, 'crear');
        $msg = 'Certificación ' . $numero . ' creada (' . hue_money($importe) . ').';
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar la certificación: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $msg, 'type' => 'success', 'id' => $id];
