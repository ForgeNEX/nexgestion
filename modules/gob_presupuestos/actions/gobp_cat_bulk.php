<?php
/**
 * gobp_cat_bulk · Edición masiva del catálogo (gob_catalogo): aplica un incremento
 * porcentual o fijo al precio de las partidas seleccionadas. Patrón de selección
 * múltiple (gob-row-check/gob-bulk-bar) igual que en otras vistas de la suite.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_catalogo.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$ids   = array_map('intval', (array)($_POST['ids'] ?? []));
$ids   = array_values(array_filter($ids, fn($v) => $v > 0));
$modo  = (string)($_POST['modo'] ?? 'pct'); // pct | fijo
$valor = (float)(gob_dec($_POST['valor'] ?? '0') ?? 0);

if (!$ids) return ['ok' => false, 'msg' => 'Selecciona al menos una partida.', 'type' => 'error'];
if ($valor == 0.0) return ['ok' => false, 'msg' => 'Indica un incremento distinto de 0.', 'type' => 'error'];

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$sel = $pdo->prepare("SELECT id, codigo, precio FROM gob_catalogo WHERE id IN ($placeholders)");
$sel->execute($ids);
$rows = $sel->fetchAll(PDO::FETCH_ASSOC);

$upd = $pdo->prepare("UPDATE gob_catalogo SET precio=?, updated_at=" . gob_sql_now($pdo) . " WHERE id=?");
$n = 0;
try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();
    foreach ($rows as $r) {
        $old = (float)$r['precio'];
        $new = $modo === 'fijo' ? ($old + $valor) : ($old * (1 + $valor / 100));
        $new = max(0.0, round($new, 2));
        if (abs($new - $old) < 0.005) continue;
        $upd->execute([$new, (int)$r['id']]);
        gob_audit('config', 'gob_catalogo', (int)$r['id'], 'editar', 'precio', $old, $new);
        $n++;
    }
    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error en la edición masiva: ' . $e->getMessage(), 'type' => 'error'];
}

$desc = $modo === 'fijo' ? gob_money($valor) . ' fijo' : $valor . '%';
return ['ok' => true, 'msg' => $n . ' de ' . count($ids) . ' partida(s) actualizadas (' . $desc . ').', 'type' => 'success'];
