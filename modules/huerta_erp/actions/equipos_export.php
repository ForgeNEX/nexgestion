<?php
/** Exporta a XLSX los equipos (mismos filtros que el listado: estado, articulo_id, tecnico_id, almacen_id, q). GET. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_equipos.ver', 'tec_equipos.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_almacen.php';
require_once dirname(__DIR__) . '/includes/export.php';

$tecnicos = tec_tecnicos($pdo, false);
$almacenes = tec_almacenes($pdo, false);
$estados = tec_equipo_estados();
$rows = [];
foreach (tec_equipos_buscar($pdo, $_GET, 50000) as $e) {
    $u = tec_equipo_ubicacion($e, $tecnicos, $almacenes);
    $rows[] = [
        (string) $e['numero_serie'], (string) ($e['mac'] ?? ''), (string) $e['articulo_codigo'], (string) $e['articulo_nombre'],
        $estados[(string) $e['estado']]['label'] ?? (string) $e['estado'], $u['texto'],
        $e['almacen_id'] && isset($almacenes[(int) $e['almacen_id']]) ? (string) $almacenes[(int) $e['almacen_id']]['nombre'] : '',
        $e['tecnico_id'] && isset($tecnicos[(int) $e['tecnico_id']]) ? tec_tecnico_nombre($tecnicos[(int) $e['tecnico_id']]) : '',
        (string) ($e['codigo_orden'] ?? ''), (string) ($e['cliente_ref'] ?? ''), $e['instalado_at'] ? tec_fecha_humana((string) $e['instalado_at']) : '',
        (string) $e['propiedad'] === 'operadora' ? 'Operadora' : 'Empresa', tec_fecha_humana((string) $e['updated_at']),
    ];
}
hue_export_emit('xlsx', 'equipos_' . date('Ymd'), ['Nº serie', 'MAC', 'Código', 'Artículo', 'Estado', 'Localización', 'Almacén', 'Técnico', 'Orden', 'Cliente', 'Instalado', 'Propiedad', 'Último cambio'], $rows, ['title' => 'Equipos']);
exit;
