<?php
/**
 * gobp_banco_historico · Evolución de precio (JSON) de un ítem del banco de precios,
 * a partir de gob_banco_precios_historico (se registra en gobp_banco_save y
 * gobp_banco_import cada vez que precio_base cambia de verdad). Lo consume el
 * modal "Histórico" de banco_precios.php (tabla + sparkline SVG inline).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_banco_precios.ver'], ['GET']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$itemId = (int)($_GET['item_id'] ?? 0);
$item = $itemId > 0 ? gob_fetch('gob_precios', $itemId) : null;
if (!$item) return ['ok' => false, 'msg' => 'Partida del banco no encontrada.', 'rows' => []];

gobp_historico_ensure_schema($pdo);

$rows = [];
try {
    $st = $pdo->prepare('SELECT * FROM gob_banco_precios_historico WHERE item_id = ? ORDER BY fecha ASC, id ASC');
    $st->execute([$itemId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
            'fecha'            => gob_date_es(substr((string)$r['fecha'], 0, 10)),
            'precio_anterior'  => round((float)$r['precio_anterior'], 2),
            'precio_nuevo'     => round((float)$r['precio_nuevo'], 2),
            'precio_nuevo_fmt' => gob_money($r['precio_nuevo']),
            'origen'           => (string)$r['origen'],
        ];
    }
} catch (Throwable $e) {}

return [
    'ok'          => true,
    'codigo'      => (string)$item['codigo'],
    'descripcion' => (string)$item['descripcion'],
    'precio_actual'     => round((float)$item['precio_base'], 2),
    'precio_actual_fmt' => gob_money($item['precio_base']),
    'rows'        => $rows,
    'msg'         => count($rows) > 0 ? count($rows) . ' cambio(s) de precio registrados.' : 'Sin cambios de precio registrados todavía para esta partida.',
];
