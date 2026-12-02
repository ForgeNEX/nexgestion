<?php
/**
 * Mueve un equipo por la máquina de estados (tec_equipo_mover). POST.
 * id (o serie), tipo (carga_furgoneta|devolucion_almacen|averia|instalacion|retirada|devolucion_operadora|baja|entrada),
 * tecnico_id, almacen_id, orden_id, codigo_orden, cliente_ref, averiado=1 (retirada/devolución), notas.
 */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_equipos.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';

$id = (int) ($_POST['id'] ?? 0);
$e = $id > 0 ? tec_equipo($pdo, $id) : tec_equipo_por_serie($pdo, (string) ($_POST['serie'] ?? ''));
if (!$e) {
    return ['ok' => false, 'error' => 'Equipo no encontrado.'];
}
$tipo = trim((string) ($_POST['tipo'] ?? ''));
if (!isset(tec_equipo_transiciones()[$tipo])) {
    return ['ok' => false, 'error' => 'Elige la operación.'];
}
$d = [];
foreach (['tecnico_id', 'almacen_id', 'orden_id'] as $k) {
    if ((int) ($_POST[$k] ?? 0) > 0) {
        $d[$k] = (int) $_POST[$k];
    }
}
foreach (['codigo_orden', 'cliente_ref'] as $k) {
    if (trim((string) ($_POST[$k] ?? '')) !== '') {
        $d[$k] = trim((string) $_POST[$k]);
    }
}
if (!empty($_POST['averiado'])) {
    $d['averiado'] = true;
}
try {
    $r = tec_equipo_mover($pdo, (int) $e['id'], $tipo, $d, ['notas' => mb_substr(trim((string) ($_POST['notas'] ?? '')), 0, 200)]);
} catch (InvalidArgumentException | RuntimeException $ex) {
    return ['ok' => false, 'error' => $ex->getMessage()];
}
$ubi = tec_equipo_ubicacion($r['equipo'], tec_tecnicos($pdo, false), tec_almacenes($pdo, false));
return ['ok' => true, 'message' => $e['numero_serie'] . ': ' . $ubi['texto'] . '.', 'estado' => $r['equipo']['estado'], 'movimiento_id' => $r['movimiento_id']];
