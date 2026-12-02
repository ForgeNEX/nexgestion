<?php
/**
 * Grupo Huerta · Generar certificación de obra (hue_certificaciones, CERT-…),
 * prellenada desde el panel con el % de progreso actual. Estado inicial
 * 'emitida'; la facturación parcial la hace el dominio financiero
 * (cert_facturar). Devuelve flash → la vista se re-renderiza con &tab=.
 */
require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$obraId  = (int)($_POST['obra_id'] ?? 0);
$obra    = $obraId > 0 ? hue_fetch('hue_obras', $obraId) : null;
if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

$fase    = trim((string)($_POST['fase'] ?? ''));
$pct     = hue_dec($_POST['pct_completado'] ?? null);
$importe = hue_dec($_POST['importe'] ?? null);
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$evid    = trim((string)($_POST['evidencias'] ?? '')) ?: null;

$errors = [];
if ($fase === '') $errors['fase'] = 'Indica la fase o hito certificado.';
if ($pct === null || $pct < 0 || $pct > 100) $errors['pct_completado'] = 'El % completado debe estar entre 0 y 100.';
if ($importe === null || $importe < 0) $errors['importe'] = 'Importe no válido.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    $numero = hue_next_number($pdo, 'CERT');
    $pdo->prepare("INSERT INTO hue_certificaciones (numero, obra_id, fase, pct_completado, importe, evidencias, estado, fecha) VALUES (?,?,?,?,?,?, 'emitida', ?)")
        ->execute([$numero, $obraId, $fase, round($pct, 2), round($importe, 2), $evid, $fecha]);
    $certId = (int)$pdo->lastInsertId();
    hue_audit('obras', 'hue_certificaciones', $certId, 'crear', 'numero', null, $numero);
    hue_notify(1, 'certificacion', 'Certificación ' . $numero . ' emitida',
        $obra['numero'] . ' · ' . $fase . ' · ' . hue_money($importe),
        'router.php?view=hue_certificaciones');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al generar la certificación: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Certificación ' . $numero . ' emitida por ' . hue_money($importe) . ' (' . hue_pct($pct, 1) . ').', 'type' => 'success'];
