<?php
/** Ajuste de inventario (recuento): almacen_id, articulo_id, cantidad (la contada), notas. POST. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_almacen.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';

$alm = (int) ($_POST['almacen_id'] ?? 0);
$art = (int) ($_POST['articulo_id'] ?? 0);
$raw = trim((string) ($_POST['cantidad'] ?? ''));
if ($alm <= 0 || $art <= 0 || $raw === '') {
    return ['ok' => false, 'error' => 'Indica almacén, artículo y la cantidad contada.'];
}
try {
    $mid = tec_stock_ajustar($pdo, $alm, $art, tec_num($raw), mb_substr(trim((string) ($_POST['notas'] ?? '')), 0, 150));
} catch (InvalidArgumentException | RuntimeException $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
}
return ['ok' => true, 'message' => $mid ? 'Inventario ajustado.' : 'La cantidad ya coincidía: sin cambios.'];
