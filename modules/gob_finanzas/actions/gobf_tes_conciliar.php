<?php
/**
 * gobf_tes_conciliar · Conciliación bancaria — paso 2: el usuario confirma
 * manualmente una sugerencia (o marca/desmarca conciliado a mano) para un
 * movimiento de gob_tesoreria. Guarda conciliado=1 y una referencia de texto
 * libre (línea del extracto) en conciliado_ref. Reversible (conciliar=0).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_tesoreria.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$id  = (int)($_POST['id'] ?? 0);
$mov = $id > 0 ? gob_fetch('gob_tesoreria', $id) : null;
if (!$mov) return ['ok' => false, 'msg' => 'Movimiento no encontrado.', 'type' => 'error'];

$conciliar = !array_key_exists('conciliar', $_POST) || (string)$_POST['conciliar'] !== '0';
$ref = trim((string)($_POST['ref'] ?? ''));

try {
    $pdo->prepare('UPDATE gob_tesoreria SET conciliado=?, conciliado_ref=? WHERE id=?')
        ->execute([$conciliar ? 1 : 0, $conciliar ? ($ref ?: null) : null, $id]);
    gob_audit('finanzas', 'gob_tesoreria', $id, $conciliar ? 'conciliar' : 'desconciliar', 'conciliado_ref', null, $ref);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al conciliar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => $conciliar ? 'Movimiento conciliado.' : 'Conciliación revertida.', 'type' => 'success'];
