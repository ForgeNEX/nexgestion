<?php
/**
 * Reformas: certificación mensual. Marca como certificadas (estado certificada +
 * certificada_periodo) las órdenes realizadas indicadas (`ids[]`) o, con `todas=1`,
 * todas las pendientes del periodo (y operadora si se indica). `modo=revertir`
 * devuelve órdenes certificadas del periodo a «realizada». La factura se emite en
 * el core (Facturación); aquí no se genera ninguna.
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.certificar'], ['POST']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';

$periodoTxt = trim((string) ($_POST['periodo'] ?? ''));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodoTxt)) { return ['ok' => false, 'error' => 'Indica el periodo (mes) de la certificación.']; }
$periodo = $periodoTxt;
$opId = (int) ($_POST['operadora_id'] ?? 0);
$revertir = (string) ($_POST['modo'] ?? '') === 'revertir';
$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));

$grupos = tec_ref_certificacion($pdo, $periodo, $opId);
$validos = [];
foreach ($grupos as $gr) {
    foreach ($gr[$revertir ? 'certificadas' : 'pendientes'] as $o) {
        $validos[(int) $o['id']] = $o;
    }
}
if (empty($_POST['todas'])) {
    if ($ids === []) { return ['ok' => false, 'error' => 'Selecciona al menos una orden.']; }
    $validos = array_intersect_key($validos, array_flip($ids));
}
if ($validos === []) { return ['ok' => false, 'error' => $revertir ? 'No hay órdenes certificadas en ese periodo con esa selección.' : 'No hay órdenes realizadas pendientes de certificar con esa selección.']; }

$up = $revertir
    ? $pdo->prepare("UPDATE tec_ordenes SET estado = 'realizado', certificada_periodo = NULL, updated_at = :u WHERE id = :id AND estado = 'certificada'")
    : $pdo->prepare("UPDATE tec_ordenes SET estado = 'certificada', certificada_periodo = :p, updated_at = :u WHERE id = :id AND estado = 'realizado'");
$n = 0;
$total = 0;
$pdo->beginTransaction();
try {
    foreach ($validos as $id => $o) {
        $up->execute($revertir ? [':u' => tec_now(), ':id' => $id] : [':p' => $periodo, ':u' => tec_now(), ':id' => $id]);
        if ($up->rowCount() > 0) { $n++; $total += (int) $o['importe_total_cents']; }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    return ['ok' => false, 'error' => 'No se pudo certificar: ' . $e->getMessage()];
}
tec_log($pdo, 'certificacion', null, $revertir ? 'ref_certificar_revertir' : 'ref_certificar', "$periodo · $n órdenes · " . tec_money($total));
return ['ok' => true, 'message' => $revertir
    ? "$n órdenes devueltas a «realizada»."
    : "$n órdenes certificadas en $periodo por " . tec_money($total) . '. Exporta el detalle y emite la factura desde Facturación.', 'n' => $n, 'importe_cents' => $total];
