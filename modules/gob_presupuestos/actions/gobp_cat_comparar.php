<?php
/**
 * gobp_cat_comparar · "Comparar con tarifas de proveedores" (bajo demanda, no
 * enlazado automáticamente). Para una partida del catálogo propio (gob_catalogo)
 * devuelve (JSON), en solo lectura: su propio precio, el precio del Banco de
 * precios (gobp_precio_banco) y, si el módulo gob_compras está activo, el mejor
 * precio de proveedor disponible (tarifa preferida o más barata vigente) vía
 * gob_materiales/gob_tarifas — nunca escribe en tablas de gob_compras.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_catalogo.ver'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$item = $id > 0 ? gob_fetch('gob_catalogo', $id) : null;
if (!$item) return ['ok' => false, 'msg' => 'Partida de catálogo no encontrada.'];

$codigo = (string)$item['codigo'];
$desc   = (string)$item['descripcion'];

$out = [
    'ok' => true,
    'codigo' => $codigo, 'descripcion' => $desc,
    'precio_propio' => round((float)$item['precio'], 2), 'precio_propio_fmt' => gob_money($item['precio']),
    'banco' => null,
    'proveedor' => null,
    'compras_activo' => gob_module_active('gob_compras'),
];

$ban = gobp_precio_banco($pdo, $codigo, $desc);
if ($ban !== null) {
    $out['banco'] = ['precio' => $ban['precio'], 'precio_fmt' => gob_money($ban['precio']), 'fuente' => $ban['fuente']];
}

if ($out['compras_activo'] && gob_table_exists($pdo, 'gob_materiales') && gob_table_exists($pdo, 'gob_tarifas') && gob_table_exists($pdo, 'gob_proveedores')) {
    $matId = 0;
    if ($codigo !== '') {
        $st = $pdo->prepare('SELECT id FROM gob_materiales WHERE codigo = ? LIMIT 1');
        $st->execute([$codigo]);
        $matId = (int)$st->fetchColumn();
    }
    if (!$matId && $desc !== '') {
        $st = $pdo->prepare('SELECT id FROM gob_materiales WHERE nombre LIKE ? LIMIT 1');
        $st->execute(['%' . $desc . '%']);
        $matId = (int)$st->fetchColumn();
    }
    if ($matId) {
        $st = $pdo->prepare('SELECT t.precio, p.nombre AS proveedor, t.preferido
                               FROM gob_tarifas t JOIN gob_proveedores p ON p.id = t.proveedor_id
                              WHERE t.material_id = ? AND t.precio > 0
                              ORDER BY t.preferido DESC, t.precio ASC LIMIT 1');
        $st->execute([$matId]);
        $tar = $st->fetch(PDO::FETCH_ASSOC);
        if ($tar) {
            $out['proveedor'] = [
                'precio' => round((float)$tar['precio'], 2), 'precio_fmt' => gob_money($tar['precio']),
                'proveedor' => (string)$tar['proveedor'], 'preferido' => (bool)$tar['preferido'],
            ];
        }
    }
}

return $out;
