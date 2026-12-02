<?php
/**
 * pre_comparar · Devuelve (array → JSON) las tarifas de todos los proveedores para
 * el material de una partida, ordenadas por precio, marcando el preferido. Sirve al
 * modal comparador del detalle. Si la partida no tiene material con tarifas, informa
 * de la fuente real actual (nada inventado).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_presupuesto_detalle.ver'], ['GET']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/engine.php';

$partidaId = (int)($_GET['partida_id'] ?? $_POST['partida_id'] ?? 0);
$p = $partidaId > 0 ? hue_fetch('hue_presupuesto_partidas', $partidaId) : null;
if (!$p) return ['ok' => false, 'error' => 'Partida no encontrada', 'rows' => []];

// Localizar el material: por material_id, o por código/descripción
$matId = !empty($p['material_id']) ? (int)$p['material_id'] : 0;
if (!$matId) {
    if (trim((string)$p['codigo']) !== '') {
        $st = $pdo->prepare('SELECT id FROM hue_materiales WHERE codigo=? LIMIT 1');
        $st->execute([$p['codigo']]);
        $matId = (int)$st->fetchColumn();
    }
    if (!$matId && trim((string)$p['descripcion']) !== '') {
        $st = $pdo->prepare('SELECT id FROM hue_materiales WHERE nombre LIKE ? LIMIT 1');
        $st->execute(['%' . $p['descripcion'] . '%']);
        $matId = (int)$st->fetchColumn();
    }
}

$rows = [];
if ($matId) {
    $st = $pdo->prepare('SELECT t.proveedor_id, t.precio, t.preferido, t.fecha_actualizacion,
                                pr.nombre AS proveedor, pr.calidad, pr.puntualidad
                           FROM hue_tarifas t JOIN hue_proveedores pr ON pr.id = t.proveedor_id
                          WHERE t.material_id = ? AND t.precio > 0
                          ORDER BY t.preferido DESC, t.precio ASC');
    $st->execute([$matId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[] = [
            'proveedor_id' => (int)$r['proveedor_id'],
            'proveedor'    => (string)$r['proveedor'],
            'precio'       => round((float)$r['precio'], 2),
            'precio_fmt'   => hue_money($r['precio']),
            'calidad'      => (int)$r['calidad'],
            'puntualidad'  => (int)$r['puntualidad'],
            'preferido'    => (int)$r['preferido'] === 1,
            'fecha'        => hue_date_es(substr((string)$r['fecha_actualizacion'], 0, 10)),
        ];
    }
}

return [
    'ok'          => true,
    'descripcion' => (string)$p['descripcion'],
    'fuente'      => hue_fuentes_precio()[$p['fuente_precio']]['label'] ?? $p['fuente_precio'],
    'rows'        => $rows,
];
