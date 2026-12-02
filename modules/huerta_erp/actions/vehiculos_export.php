<?php
/** Export XLSX de Vehículos (GET tipo=flota|bloqueos|asignaciones|jornadas|combustible|consumo|gastos, desde, hasta). */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['tec_vehiculos.ver', 'tec_vehiculos.gestionar'], ['GET']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once __DIR__ . '/../includes/tec_vehiculos.php';
require_once __DIR__ . '/../includes/export.php';

try {
    $tipo = (string) ($_GET['tipo'] ?? 'flota');
    $desde = tec_date((string) ($_GET['desde'] ?? '')) ?: date('Y-m-01', strtotime('-2 months'));
    $hasta = tec_date((string) ($_GET['hasta'] ?? '')) ?: tec_today();
    if ($hasta < $desde) {
        [$desde, $hasta] = [$hasta, $desde];
    }
    $eur = static fn($c) => round(((int) $c) / 100, 2);
    $tecs = tec_tecnicos($pdo, false);
    $tn = static fn($id) => isset($tecs[(int) $id]) ? tec_tecnico_nombre($tecs[(int) $id]) : '';
    $vehs = tec_veh_lista($pdo);
    $vm = static fn($id) => (string) ($vehs[(int) $id]['matricula'] ?? '');
    $header = [];
    $rows = [];
    switch ($tipo) {
        case 'bloqueos':
            $header = ['Vehículo', 'Motivo', 'Descripción', 'Inicio', 'Fin', 'Estado'];
            $st = $pdo->prepare('SELECT * FROM tec_vehiculo_bloqueos WHERE start_at <= :h AND end_at >= :d ORDER BY start_at DESC');
            $st->execute([':h' => $hasta . ' 23:59:59', ':d' => $desde . ' 00:00:00']);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[] = [$vm($r['vehiculo_id']) ?: 'Toda la flota', tec_bloqueo_motivos()[(string) $r['motivo']] ?? $r['motivo'], (string) $r['descripcion'], tec_fecha_humana((string) $r['start_at']), tec_fecha_humana((string) $r['end_at']), (string) $r['estado']];
            }
            break;
        case 'asignaciones':
            $header = ['Vehículo', 'Técnico', 'Inicio', 'Fin', 'Km salida', 'Km llegada', 'Motivo', 'Estado'];
            $st = $pdo->prepare('SELECT * FROM tec_vehiculo_asignaciones WHERE start_at <= :h AND end_at >= :d ORDER BY start_at DESC');
            $st->execute([':h' => $hasta . ' 23:59:59', ':d' => $desde . ' 00:00:00']);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[] = [$vm($r['vehiculo_id']), $tn($r['tecnico_id']), tec_fecha_humana((string) $r['start_at']), tec_fecha_humana((string) $r['end_at']), $r['km_salida'] !== null ? (int) $r['km_salida'] : '', $r['km_llegada'] !== null ? (int) $r['km_llegada'] : '', (string) $r['motivo'], (string) $r['estado']];
            }
            break;
        case 'jornadas':
            $header = ['Fecha', 'Técnico', 'Vehículo', 'Km inicio', 'Km fin', 'Km recorridos', 'Entrada fichada', 'Salida fichada', 'Origen', 'Incidencias'];
            $st = $pdo->prepare('SELECT * FROM tec_vehiculo_jornadas WHERE fecha BETWEEN :d AND :h ORDER BY fecha DESC, tecnico_id');
            $st->execute([':d' => $desde, ':h' => $hasta]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rec = ($r['km_inicio'] !== null && $r['km_fin'] !== null) ? (int) $r['km_fin'] - (int) $r['km_inicio'] : '';
                $rows[] = [tec_fecha_humana((string) $r['fecha']), $tn($r['tecnico_id']), $vm($r['vehiculo_id']), $r['km_inicio'] !== null ? (int) $r['km_inicio'] : '', $r['km_fin'] !== null ? (int) $r['km_fin'] : '', $rec, substr((string) $r['entrada_at'], 11, 5), substr((string) $r['salida_at'], 11, 5), (string) $r['origen'], (string) $r['incidencias']];
            }
            break;
        case 'combustible':
            $header = ['Fecha', 'Vehículo', 'Técnico', 'Litros', 'Importe (€)', '€/litro', 'Km', 'Estación', 'Tarjeta', 'Ticket', 'Notas'];
            $st = $pdo->prepare('SELECT * FROM tec_combustible WHERE fecha BETWEEN :d AND :h ORDER BY fecha DESC, id DESC');
            $st->execute([':d' => $desde, ':h' => $hasta]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $l = (float) $r['litros'];
                $rows[] = [tec_fecha_humana((string) $r['fecha']), $vm($r['vehiculo_id']), $tn($r['tecnico_id']), $l, $eur($r['importe_cents']), $l > 0 ? round((int) $r['importe_cents'] / 100 / $l, 3) : '', $r['km'] !== null ? (int) $r['km'] : '', (string) $r['estacion'], (string) $r['tarjeta'], empty($r['ticket_path']) ? 'No' : 'Sí', (string) $r['notas']];
            }
            break;
        case 'consumo':
            $header = ['Mes', 'Vehículo', 'Repostajes', 'Litros', 'Importe (€)', 'Km recorridos', 'l/100 km', '€/km'];
            foreach (tec_veh_consumo($pdo, $desde, $hasta) as $r) {
                $rows[] = [$r['mes'], $r['matricula'], $r['repostajes'], $r['litros'], $eur($r['importe_cents']), $r['km'], $r['l100'] ?? '', $r['eur_km'] ?? ''];
            }
            break;
        case 'gastos':
            $header = ['Fecha', 'Concepto', 'Técnico', 'Vehículo', 'Importe (€)', 'Notas'];
            $st = $pdo->prepare('SELECT * FROM tec_gastos WHERE fecha BETWEEN :d AND :h ORDER BY fecha DESC, id DESC');
            $st->execute([':d' => $desde, ':h' => $hasta]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[] = [tec_fecha_humana((string) $r['fecha']), tec_gasto_conceptos()[(string) $r['concepto']] ?? $r['concepto'], $tn($r['tecnico_id']), $vm($r['vehiculo_id']), $eur($r['importe_cents']), (string) $r['notas']];
            }
            break;
        default:
            $tipo = 'flota';
            $header = ['Matrícula', 'Nombre', 'Marca', 'Modelo', 'Año', 'Combustible', 'Técnico asignado', 'Km', 'ITV', 'Seguro', 'Revisión', 'Revisión (km)', 'Renting/mes (€)', 'Combustible mes (€)', 'Coste mes (€)', 'Estado', 'Alertas'];
            foreach ($vehs as $v) {
                $rows[] = [(string) $v['matricula'], (string) $v['nombre'], (string) $v['marca'], (string) $v['modelo'], $v['anio'] !== null ? (int) $v['anio'] : '', tec_combustibles()[(string) $v['combustible']] ?? $v['combustible'],
                    (string) $v['tecnico_nombre'], (int) $v['km_actual'], tec_fecha_humana((string) $v['itv_fecha']), tec_fecha_humana((string) $v['seguro_fecha']), tec_fecha_humana((string) $v['revision_fecha']), $v['revision_km'] !== null ? (int) $v['revision_km'] : '',
                    $eur($v['renting_mensual_cents']), $eur($v['comb_mes_cents']), $eur($v['coste_mes_cents']), tec_veh_estados()[(string) $v['estado']]['label'] ?? $v['estado'],
                    implode('; ', array_column(tec_veh_alertas($v), 'label'))];
            }
    }
    $titulos = ['flota' => 'Flota', 'bloqueos' => 'Bloqueos', 'asignaciones' => 'Asignaciones', 'jornadas' => 'Partes diarios', 'combustible' => 'Combustible', 'consumo' => 'Consumo', 'gastos' => 'Gastos'];
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    hue_export_emit('xlsx', 'vehiculos_' . $tipo . '_' . date('Ymd'), $header, $rows, ['title' => $titulos[$tipo] ?? 'Vehículos']);
    exit;
} catch (Throwable $e) {
    error_log('[huerta_erp] vehiculos_export: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar el Excel.'];
}
