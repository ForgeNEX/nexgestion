<?php
/**
 * Reformas: exporta en XLSX el detalle de la certificación de un periodo (una fila por
 * partida facturable) para que administración emita la factura en el core.
 * GET periodo=YYYY-MM, operadora_id, alcance=certificadas|pendientes|todas (defecto todas).
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_reformas.ver', 'tec_reformas.certificar'], ['GET']);
if (!$g['ok']) { return $g; }
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/tec_reformas.php';
require_once dirname(__DIR__) . '/includes/export.php';

$periodo = tec_periodo((string) ($_GET['periodo'] ?? ''));
$opId = (int) ($_GET['operadora_id'] ?? 0);
$alcance = (string) ($_GET['alcance'] ?? 'todas');
$partes = match ($alcance) { 'certificadas' => ['certificadas'], 'pendientes' => ['pendientes'], default => ['certificadas', 'pendientes'] };
$gremios = tec_gremios();
$tipos = tec_partida_tipos();
$rows = [];
foreach (tec_ref_certificacion($pdo, $periodo, $opId) as $gr) {
    foreach ($partes as $parte) {
        foreach ($gr[$parte] as $o) {
            $tec = trim((string) $o['tecnico_nombre'] . ' ' . (string) $o['tecnico_apellidos']);
            $base = [$periodo, (string) $gr['operadora']['nombre'], (string) $o['codigo_externo'], tec_fecha_humana(substr((string) $o['cerrada_at'], 0, 10)),
                (string) $o['cliente_nombre'], trim((string) $o['direccion'] . ', ' . (string) $o['poblacion'], ', '), $gremios[(string) $o['gremio']] ?? (string) $o['gremio'], $tec,
                $parte === 'certificadas' ? 'Certificada' : 'Pendiente'];
            if ($o['partidas'] === []) {
                $rows[] = array_merge($base, ['', '', 'Sin partidas facturables', 0.0, 0.0, 0.0]);
            }
            foreach ($o['partidas'] as $pa) {
                $imp = round((int) $pa['precio_cents'] * (float) $pa['cantidad'] / 100, 2);
                $rows[] = array_merge($base, [$tipos[(string) $pa['tipo']] ?? (string) $pa['tipo'], (string) ($pa['actividad_codigo'] ?? ''), (string) $pa['descripcion'],
                    (float) $pa['cantidad'], round((int) $pa['precio_cents'] / 100, 2), $imp]);
            }
        }
    }
}
$cab = ['Periodo', 'Operadora', 'Orden', 'Fecha cierre', 'Cliente', 'Dirección', 'Gremio', 'Técnico', 'Estado', 'Tipo partida', 'Código baremo', 'Descripción', 'Cantidad', 'Precio unitario (€)', 'Importe (€)'];
$total = 0.0;
foreach ($rows as $r) { $total += (float) $r[14]; }
$rows[] = ['', '', '', '', '', '', '', '', '', '', '', 'TOTAL', '', '', round($total, 2)];
tec_log($pdo, 'certificacion', null, 'ref_certificacion_export', "$periodo · $alcance · " . count($rows) . ' filas');
hue_export_emit('xlsx', 'certificacion_reformas_' . $periodo . ($opId > 0 ? '_op' . $opId : ''), $cab, $rows, ['title' => 'Certificación ' . $periodo]);
exit;
