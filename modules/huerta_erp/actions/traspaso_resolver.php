<?php
/**
 * Acepta o rechaza un traspaso entre técnicos. POST: grupo (clave) o ids[] (movimientos), aceptar=1|0, motivo.
 * Con tec_almacen.gestionar resuelve la oficina; si no, solo el técnico implicado (su usuario del CRM).
 */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_almacen.gestionar', 'tec_mi_jornada.ver'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';

$grupo = trim((string) ($_POST['grupo'] ?? ''));
$ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn($x) => $x > 0));
if ($grupo === '' && $ids === [] && (int) ($_POST['id'] ?? 0) > 0) {
    $ids = [(int) $_POST['id']];
}
if ($grupo === '' && $ids === []) {
    return ['ok' => false, 'error' => 'Indica el traspaso.'];
}
$aceptar = (string) ($_POST['aceptar'] ?? '') === '1';
$quien = null;
if (!tec_puede('tec_almacen.gestionar')) {
    $t = tec_tecnico_actual($pdo);
    if (!$t) {
        return ['ok' => false, 'error' => 'Tu usuario no está vinculado a ningún técnico.'];
    }
    $quien = (int) $t['id'];
}
try {
    $r = tec_traspaso_resolver($pdo, $grupo !== '' ? $grupo : $ids, $aceptar, $quien, mb_substr(trim((string) ($_POST['motivo'] ?? '')), 0, 120));
} catch (InvalidArgumentException | RuntimeException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
}
return ['ok' => true, 'message' => ($aceptar ? 'Traspaso aceptado' : 'Traspaso rechazado: el material vuelve al origen') . ' (' . $r['resueltos'] . ' ' . ($r['resueltos'] === 1 ? 'línea' : 'líneas') . ').'];
