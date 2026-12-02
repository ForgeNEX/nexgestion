<?php
/**
 * Exporta a XLSX: tipo=stock (matriz artículos × almacenes, por defecto) | movimientos (filtros desde, hasta, tipo,
 * estado, articulo_id, almacen_id, tecnico_id, q) | asignaciones (herramientas/EPI) | articulos. GET.
 */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_almacen.ver', 'tec_almacen.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';
require_once dirname(__DIR__) . '/includes/export.php';

$tipo = (string) ($_GET['tipo'] ?? 'stock');
$tecnicos = tec_tecnicos($pdo, false);
$almacenes = tec_almacenes($pdo, false);
$cats = tec_articulo_categorias();
$num = static fn($n): float => round((float) $n, 3);

if ($tipo === 'movimientos') {
    $tipos = tec_movimiento_tipos();
    $rows = [];
    foreach (tec_movimientos_buscar($pdo, $_GET, 20000) as $m) {
        $rows[] = [tec_fecha_humana((string) $m['created_at']), $tipos[(string) $m['tipo']] ?? (string) $m['tipo'], (string) $m['articulo_codigo'],
            (string) $m['articulo_nombre'], (string) ($m['numero_serie'] ?? ''), $num($m['cantidad']),
            $m['almacen_origen_id'] && isset($almacenes[(int) $m['almacen_origen_id']]) ? (string) $almacenes[(int) $m['almacen_origen_id']]['nombre'] : '',
            $m['almacen_destino_id'] && isset($almacenes[(int) $m['almacen_destino_id']]) ? (string) $almacenes[(int) $m['almacen_destino_id']]['nombre'] : '',
            $m['tecnico_origen_id'] && isset($tecnicos[(int) $m['tecnico_origen_id']]) ? tec_tecnico_nombre($tecnicos[(int) $m['tecnico_origen_id']]) : '',
            $m['tecnico_destino_id'] && isset($tecnicos[(int) $m['tecnico_destino_id']]) ? tec_tecnico_nombre($tecnicos[(int) $m['tecnico_destino_id']]) : '',
            (string) ($m['codigo_orden'] ?? ''), ucfirst((string) $m['estado']), (string) ($m['notas'] ?? '')];
    }
    hue_export_emit('xlsx', 'movimientos_almacen_' . date('Ymd'), ['Fecha', 'Tipo', 'Código', 'Artículo', 'Nº serie', 'Cantidad', 'Almacén origen', 'Almacén destino', 'Técnico origen', 'Técnico destino', 'Orden', 'Estado', 'Notas'], $rows, ['title' => 'Movimientos']);
    exit;
}
if ($tipo === 'asignaciones') {
    $est = tec_asignacion_estados();
    $st = $pdo->query('SELECT s.*, a.codigo, a.nombre, a.categoria FROM tec_asignaciones s JOIN tec_articulos a ON a.id = s.articulo_id ORDER BY s.fecha_entrega DESC, s.id DESC');
    $rows = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $rows[] = [isset($tecnicos[(int) $s['tecnico_id']]) ? tec_tecnico_nombre($tecnicos[(int) $s['tecnico_id']]) : '', $cats[(string) $s['categoria']] ?? '', (string) $s['codigo'], (string) $s['nombre'],
            $num($s['cantidad']), (string) ($s['talla'] ?? ''), (string) ($s['numero_serie'] ?? ''), tec_fecha_humana((string) $s['fecha_entrega']), tec_fecha_humana((string) ($s['fecha_caducidad'] ?? '')),
            $est[(string) $s['estado']]['label'] ?? (string) $s['estado'], tec_fecha_humana((string) ($s['fecha_devolucion'] ?? '')), (string) ($s['notas'] ?? '')];
    }
    hue_export_emit('xlsx', 'herramientas_epi_' . date('Ymd'), ['Técnico', 'Categoría', 'Código', 'Artículo', 'Cantidad', 'Talla', 'Nº serie', 'Entrega', 'Caducidad', 'Estado', 'Devolución', 'Notas'], $rows, ['title' => 'Herramientas y EPI']);
    exit;
}
if ($tipo === 'articulos') {
    $rows = [];
    foreach (tec_articulos($pdo, '', false) as $a) {
        $rows[] = [(string) $a['codigo'], (string) $a['nombre'], $cats[(string) $a['categoria']] ?? '', (int) $a['serializado'] ? 'Sí' : 'No', (string) $a['unidad'],
            $num($a['stock_minimo']), round((int) $a['coste_cents'] / 100, 2), (string) $a['propiedad'] === 'operadora' ? 'Operadora' : 'Empresa',
            (string) ($a['caducidad_meses'] ?? ''), (int) $a['activo'] ? 'Sí' : 'No'];
    }
    hue_export_emit('xlsx', 'articulos_' . date('Ymd'), ['Código', 'Nombre', 'Categoría', 'Serializado', 'Unidad', 'Stock mínimo', 'Coste (€)', 'Propiedad', 'Caducidad (meses)', 'Activo'], $rows, ['title' => 'Artículos']);
    exit;
}
// Matriz de stock
$mx = tec_stock_matriz($pdo);
$cab = ['Código', 'Artículo', 'Categoría', 'Unidad'];
foreach ($mx['almacenes'] as $al) {
    $cab[] = (string) $al['nombre'];
}
array_push($cab, 'Total', 'En traspaso', 'Stock mínimo', 'Alerta');
$rows = [];
foreach ($mx['articulos'] as $aid => $a) {
    $principal = 0.0;
    $r = [(string) $a['codigo'], (string) $a['nombre'], $cats[(string) $a['categoria']] ?? '', (string) $a['unidad']];
    foreach ($mx['almacenes'] as $alId => $al) {
        $c = (float) ($mx['cant'][$aid][$alId] ?? 0);
        if ((string) $al['tipo'] === 'principal') {
            $principal += $c;
        }
        $r[] = $num($c);
    }
    $min = (float) $a['stock_minimo'];
    array_push($r, $num($mx['total'][$aid] ?? 0), $num($mx['transito'][$aid] ?? 0), $num($min), $min > 0 && $principal < $min ? 'Bajo mínimo en principal' : '');
    $rows[] = $r;
}
hue_export_emit('xlsx', 'stock_almacenes_' . date('Ymd'), $cab, $rows, ['title' => 'Stock']);
exit;
