<?php
/**
 * Reformas: estado e importe del presupuesto de una avería no cubierta (o parcial).
 * Por preparar / enviado → la orden pasa a «en espera»; aceptado → «en curso».
 * Opcionalmente actualiza la cobertura.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.gestionar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$ordenId = (int) ($_POST['orden_id'] ?? 0);
$o = tec_ref_orden($pdo, $ordenId);
if (!$o) { return ['ok' => false, 'error' => 'Orden de reformas no encontrada.']; }
if ((string) $o['estado'] === 'certificada') { return ['ok' => false, 'error' => 'La orden ya está certificada.']; }
$estado = (string) ($_POST['presupuesto_estado'] ?? '');
if (!array_key_exists($estado, tec_presupuesto_estados())) { return ['ok' => false, 'error' => 'Selecciona el estado del presupuesto.']; }
$importeTxt = trim((string) ($_POST['importe'] ?? ''));
$importe = $importeTxt !== '' ? tec_cents($importeTxt) : (!empty($_POST['desde_partidas']) ? (int) $o['importe_total_cents'] : (int) $o['presupuesto_importe_cents']);
if ($importe < 0) { return ['ok' => false, 'error' => 'Importe no válido.']; }
if (in_array($estado, ['enviado', 'aceptado'], true) && $importe <= 0) { return ['ok' => false, 'error' => 'Indica el importe del presupuesto antes de marcarlo como enviado o aceptado.']; }
$cobertura = (string) ($_POST['cobertura'] ?? '');

$sets = ['presupuesto_estado = :e', 'presupuesto_importe_cents = :i', 'updated_at = :u'];
$p = [':e' => $estado, ':i' => $estado === 'no_requiere' ? 0 : $importe, ':u' => tec_now(), ':id' => $ordenId];
if ($cobertura !== '' && array_key_exists($cobertura, tec_coberturas())) {
    $sets[] = 'cobertura = :c';
    $p[':c'] = $cobertura;
}
$pdo->prepare('UPDATE tec_ordenes SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($p);

$abierta = !(tec_estados_orden()[(string) $o['estado']]['cerrada'] ?? false);
$msg = 'Presupuesto: ' . tec_presupuesto_estados()[$estado]['label'] . '.';
if ($abierta) {
    if (in_array($estado, ['pendiente', 'enviado'], true) && (string) $o['estado'] !== 'en_espera') {
        tec_ref_set_estado($pdo, $ordenId, 'en_espera');
        $msg .= ' La orden queda en espera de presupuesto.';
    } elseif ($estado === 'aceptado' && in_array((string) $o['estado'], ['en_espera', 'pendiente'], true)) {
        tec_ref_set_estado($pdo, $ordenId, 'en_curso');
        $msg .= ' La orden pasa a en curso: programa la reparación.';
    } elseif ($estado === 'rechazado') {
        $msg .= ' Cierra la orden (diagnóstico / desplazamiento) desde «Cierre».';
    }
}
tec_log($pdo, 'orden', $ordenId, 'ref_presupuesto', $estado . ' · ' . tec_money($importe));
return ['ok' => true, 'message' => $msg];
