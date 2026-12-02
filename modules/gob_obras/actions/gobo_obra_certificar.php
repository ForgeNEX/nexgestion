<?php
/**
 * NEX Obras · gob_obras · Generar certificación de obra (gob_certificaciones, CERT-…),
 * prellenada desde el panel con el % de progreso actual. Estado inicial
 * 'emitida'; la facturación parcial la hace el dominio financiero
 * (cert_facturar). Devuelve flash → la vista se re-renderiza con &tab=.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_detalle.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

// El core incluye las acciones en su propio ámbito: $pdo NO se hereda, hay que
// tomarlo del global que deja el guard (mismo patrón que las acciones gobc_*).
$pdo = $GLOBALS['pdo'];

$obraId  = (int)($_POST['obra_id'] ?? 0);
$obra    = $obraId > 0 ? gob_fetch('gob_obras', $obraId) : null;
if (!$obra) return ['ok' => false, 'msg' => 'La obra no existe.', 'type' => 'error'];

// gob_certificaciones es de gob_finanzas: probe server-side (el botón de la
// vista ya se oculta con gob_module_active, pero la acción lo re-verifica).
if (!gob_table_exists($pdo, 'gob_certificaciones') || !gob_module_active('gob_finanzas')) {
    return ['ok' => false, 'msg' => 'Instala Control financiero para certificar obra.', 'type' => 'warning'];
}

$fase    = trim((string)($_POST['fase'] ?? ''));
$pct     = gob_dec($_POST['pct_completado'] ?? null);
$importe = gob_dec($_POST['importe'] ?? null);
$fecha   = trim((string)($_POST['fecha'] ?? '')) ?: date('Y-m-d');
$evid    = trim((string)($_POST['evidencias'] ?? '')) ?: null;

$errors = [];
if ($fase === '') $errors['fase'] = 'Indica la fase o hito certificado.';
if ($pct === null || $pct < 0 || $pct > 100) $errors['pct_completado'] = 'El % completado debe estar entre 0 y 100.';
if ($importe === null || $importe < 0) $errors['importe'] = 'Importe no válido.';
if ($errors) return ['ok' => false, 'errors' => $errors, 'old' => $_POST];

try {
    $numero = gob_next_number($pdo, 'CERT');
    $pdo->prepare("INSERT INTO gob_certificaciones (numero, obra_id, fase, pct_completado, importe, evidencias, estado, fecha) VALUES (?,?,?,?,?,?, 'emitida', ?)")
        ->execute([$numero, $obraId, $fase, round($pct, 2), round($importe, 2), $evid, $fecha]);
    $certId = (int)$pdo->lastInsertId();
    gob_audit('obras', 'gob_certificaciones', $certId, 'crear', 'numero', null, $numero);
    gob_notify(1, 'certificacion', 'Certificación ' . $numero . ' emitida',
        $obra['numero'] . ' · ' . $fase . ' · ' . gob_money($importe),
        'router.php?view=gobf_certificaciones');
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al generar la certificación: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Certificación ' . $numero . ' emitida por ' . gob_money($importe) . ' (' . gob_pct($pct, 1) . ').', 'type' => 'success'];
