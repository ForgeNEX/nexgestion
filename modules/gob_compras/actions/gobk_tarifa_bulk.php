<?php
/**
 * tarifa_bulk · Aplica un incremento (%) o fijo (€) a las tarifas
 * seleccionadas en el listado. Registra historial de precio por cada tarifa
 * que cambie realmente (mismo criterio que tarifa_save/tarifa_import) y
 * cuenta cuántas subieron más de un 5% para avisar.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_tarifas.bulk'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$ids = $_POST['ids'] ?? [];
if (!is_array($ids)) $ids = [$ids];
$ids = array_values(array_filter(array_map('intval', $ids), fn($v) => $v > 0));
if (!$ids) return ['ok' => false, 'msg' => 'No hay tarifas seleccionadas.', 'type' => 'error'];

$modo  = (string)($_POST['modo'] ?? 'pct'); // pct|fijo
$valor = gob_dec($_POST['valor'] ?? '');
if ($valor === null) return ['ok' => false, 'msg' => 'Indica un valor de incremento válido.', 'type' => 'error'];

$ph = implode(',', array_fill(0, count($ids), '?'));
$st = $pdo->prepare("SELECT * FROM gob_tarifas WHERE id IN ($ph)");
$st->execute($ids);
$tarifas = $st->fetchAll(PDO::FETCH_ASSOC);

$n = 0; $subidas = 0;
try {
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) $pdo->beginTransaction();

    foreach ($tarifas as $t) {
        $anterior = (float)$t['precio'];
        $nuevo = $modo === 'fijo' ? $anterior + (float)$valor : $anterior * (1 + ((float)$valor / 100));
        $nuevo = round(max(0, $nuevo), 2);
        if (abs($nuevo - $anterior) <= 0.0001) continue;

        $pdo->prepare('INSERT INTO gob_tarifa_historial (tarifa_id, precio_anterior, precio_nuevo, fecha) VALUES (?,?,?,?)')
            ->execute([$t['id'], $anterior, $nuevo, date('Y-m-d H:i:s')]);
        $pdo->prepare("UPDATE gob_tarifas SET precio = ?, fecha_actualizacion = " . gob_sql_now($pdo) . " WHERE id = ?")
            ->execute([$nuevo, $t['id']]);
        gob_audit('compras', 'gob_tarifas', (int)$t['id'], 'precio', 'precio', $anterior, $nuevo);
        if ($anterior > 0 && (($nuevo - $anterior) / $anterior) * 100 > 5) $subidas++;
        $n++;
    }

    if ($ownTx) $pdo->commit();
} catch (Throwable $e) {
    if (!empty($ownTx) && $pdo->inTransaction()) $pdo->rollBack();
    return ['ok' => false, 'msg' => 'Error: ' . $e->getMessage(), 'type' => 'error'];
}

$msg = $n . ' tarifa(s) actualizadas.';
if ($subidas > 0) $msg .= ' ' . $subidas . ' con subida >5%.';
return ['ok' => true, 'msg' => $msg, 'type' => 'success'];
