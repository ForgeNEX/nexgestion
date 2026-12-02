<?php
/** Exporta a XLSX el listado de técnicos con los filtros actuales y la producción del periodo. GET. */
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_tecnicos.ver', 'tec_tecnicos.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_tecnicos.php';
require_once dirname(__DIR__) . '/includes/export.php';

$f = tec_tec_filtros($_GET);
$L = tec_tec_listado($pdo, $f);
$usuarios = tec_usuarios($pdo);
$lineas = tec_lineas();
$estados = tec_estados_tecnico();
$contratos = tec_tipos_contrato();
$modal = tec_modalidades_pago();
$gremios = tec_gremios();
$head = ['Código', 'Nombre', 'Apellidos', 'DNI', 'Teléfono', 'Email', 'Usuario CRM', 'Línea', 'Gremios', 'Zona', 'Furgoneta', 'Estado', 'Fichador hoy',
    'Contrato', 'Modalidad pago', 'Coste mensual (€)', 'Coste hora (€)', 'Objetivo puntos/día', 'Alta', 'Baja',
    'Órdenes ' . $f['periodo'], 'Cerradas', 'Puntos', 'Importe (€)', 'Coste periodo (€)', 'Margen (€)'];
$rows = [];
foreach ($L['tecnicos'] as $id => $t) {
    $k = $L['kpis'][$id];
    $fi = $L['fichador'][$id];
    $rows[] = [
        (string) $t['codigo'], (string) $t['nombre'], (string) $t['apellidos'], (string) $t['dni'], (string) $t['telefono'], (string) $t['email'],
        (string) ($usuarios[(int) $t['user_id']] ?? ''), $lineas[$t['linea']] ?? $t['linea'],
        implode(', ', array_map(static fn($g) => $gremios[$g] ?? $g, array_filter(explode(',', (string) $t['gremios'])))),
        $t['zona_nombre'], $t['vehiculo_matricula'], $estados[$t['estado']]['label'] ?? $t['estado'],
        $fi === null ? 'Sin usuario vinculado' : $fi['label'] . ($fi['entrada'] ? ' desde ' . substr((string) $fi['entrada'], 11, 5) : ''),
        $contratos[$t['tipo_contrato']] ?? $t['tipo_contrato'], $modal[$t['modalidad_pago']] ?? $t['modalidad_pago'],
        number_format((int) $t['coste_mensual_cents'] / 100, 2, ',', ''), number_format((int) $t['coste_hora_cents'] / 100, 2, ',', ''),
        $t['objetivo_puntos_dia'] !== null ? tec_fmt_num((float) $t['objetivo_puntos_dia']) : '',
        tec_fecha_humana((string) $t['fecha_alta']), tec_fecha_humana((string) $t['fecha_baja']),
        (string) $k['ordenes'], (string) $k['cerradas'], tec_fmt_num($k['puntos']),
        number_format($k['importe'] / 100, 2, ',', ''), number_format($k['coste'] / 100, 2, ',', ''), number_format($k['margen'] / 100, 2, ',', ''),
    ];
}
hue_export_emit('xlsx', 'tecnicos_' . $f['periodo'], $head, $rows, ['title' => 'Técnicos']);
exit;
