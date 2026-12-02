<?php
/**
 * Dominio REFORMAS / AVERÍAS (órdenes de Teleco y Endesa con SLA, visitas, partidas,
 * adjuntos, presupuesto, cierre con firma y certificación mensual por baremo).
 *
 * Las órdenes viven en tec_ordenes con linea = 'reformas'. Este fichero NO duplica
 * nada de tec_lib.php (SLA, recálculo, subidas): lo usa.
 *
 * Firmas públicas (consumidas por otras áreas):
 *   tec_reformas_resumen(PDO $pdo, string $desde, string $hasta, string $agrupar = 'operadora'): array
 *       Filas {clave, etiqueta, ordenes, horas, importe_cents, coste_cents, margen_cents, margen_pct}
 *       de órdenes realizadas/certificadas con cerrada_at en [desde, hasta] (Y-m-d).
 *       $agrupar: operadora | mes | tecnico | gremio.
 *   tec_reformas_resumen_periodo(PDO $pdo, string $periodo): array
 *       {periodo, ordenes, horas, importe_cents, coste_cents, margen_cents, margen_pct,
 *        certificado_cents, pendiente_certificar_cents, por_operadora: [...resumen]}
 *   tec_reformas_citas_calendario(PDO $pdo, string $desde, string $hasta): array
 *       Eventos FullCalendar {id, title, start, end, url, extendedProps} de las citas
 *       (cita_at) de órdenes de reformas entre dos fechas Y-m-d (ambas incluidas).
 *
 * Reglas: SQL portable SQLite/MySQL, placeholders únicos, fechas calculadas en PHP.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';

if (defined('TEC_REFORMAS_LOADED')) {
    return;
}
define('TEC_REFORMAS_LOADED', 1);

/** Columnas del tablero (clave → etiqueta, estados que agrupa). */
function tec_ref_columnas(): array
{
    return [
        'pendiente' => ['label' => 'Pendiente', 'estados' => ['pendiente']],
        'citada' => ['label' => 'Citada', 'estados' => ['citada', 'reprogramada']],
        'en_curso' => ['label' => 'En curso', 'estados' => ['en_curso']],
        'en_espera' => ['label' => 'En espera', 'estados' => ['en_espera']],
        'realizado' => ['label' => 'Realizada', 'estados' => ['realizado']],
        'certificada' => ['label' => 'Certificada', 'estados' => ['certificada']],
    ];
}

/** Color de la operadora de una fila (operadora_color | color) o uno estable de paleta por id. */
function tec_ref_color(array $o): string
{
    $c = (string) ($o['operadora_color'] ?? ($o['color'] ?? ''));
    if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $c)) {
        return $c;
    }
    $pal = ['#0ea5e9', '#7c3aed', '#ea580c', '#0d9488', '#db2777', '#4f46e5'];
    return $pal[((int) ($o['operadora_id'] ?? ($o['id'] ?? 0))) % count($pal)];
}

/** Estados abiertos (no cerrados) de una orden. */
function tec_ref_estados_abiertos(): array
{
    return array_keys(array_filter(tec_estados_orden(), static fn($e) => !$e['cerrada']));
}

/** Filtros normalizados desde un array (GET). */
function tec_ref_filtros(array $g): array
{
    $f = [
        'operadora_id' => max(0, (int) ($g['operadora_id'] ?? 0)),
        'tecnico_id' => (string) ($g['tecnico_id'] ?? ''),
        'gremio' => (string) ($g['gremio'] ?? ''),
        'prioridad' => (string) ($g['prioridad'] ?? ''),
        'estado' => (string) ($g['estado'] ?? ''),
        'sla' => (string) ($g['sla'] ?? ''),
        'desde' => tec_date((string) ($g['desde'] ?? '')),
        'hasta' => tec_date((string) ($g['hasta'] ?? '')),
        'q' => trim(mb_substr((string) ($g['q'] ?? ''), 0, 80)),
        'presu' => (string) ($g['presu'] ?? '') === 'pendiente' ? 'pendiente' : '',
        'cita' => (string) ($g['cita'] ?? '') === 'hoy' ? 'hoy' : '',
    ];
    if (!array_key_exists($f['gremio'], tec_gremios())) {
        $f['gremio'] = '';
    }
    if (!array_key_exists($f['prioridad'], tec_prioridades())) {
        $f['prioridad'] = '';
    }
    if ($f['estado'] !== 'abiertas' && !tec_estado_orden_valido($f['estado'])) {
        $f['estado'] = '';
    }
    if (!in_array($f['sla'], ['vencido', 'riesgo'], true)) {
        $f['sla'] = '';
    }
    if ($f['tecnico_id'] !== 'sin' && (int) $f['tecnico_id'] <= 0) {
        $f['tecnico_id'] = '';
    }
    return $f;
}

/** SELECT base de órdenes de reformas con nombre de operadora y técnico. */
function tec_ref_select(): string
{
    return 'SELECT o.*, op.nombre AS operadora_nombre, op.codigo AS operadora_codigo, op.color AS operadora_color,
            t.nombre AS tecnico_nombre, t.apellidos AS tecnico_apellidos, t.color AS tecnico_color
        FROM tec_ordenes o
        LEFT JOIN tec_operadoras op ON op.id = o.operadora_id
        LEFT JOIN tec_tecnicos t ON t.id = o.tecnico_id';
}

/**
 * Órdenes de reformas filtradas. Cada fila añade 'sla' (tec_orden_sla) y 'margen_cents'.
 * El filtro SLA (vencido / riesgo) se evalúa en PHP (portable).
 */
function tec_ref_ordenes(PDO $pdo, array $f, int $limite = 1000): array
{
    $w = ["o.linea = 'reformas'"];
    $p = [];
    if ($f['operadora_id'] > 0) {
        $w[] = 'o.operadora_id = :op';
        $p[':op'] = $f['operadora_id'];
    }
    if ($f['tecnico_id'] === 'sin') {
        $w[] = 'o.tecnico_id IS NULL';
    } elseif ((int) $f['tecnico_id'] > 0) {
        $w[] = 'o.tecnico_id = :tec';
        $p[':tec'] = (int) $f['tecnico_id'];
    }
    if ($f['gremio'] !== '') {
        $w[] = 'o.gremio = :gre';
        $p[':gre'] = $f['gremio'];
    }
    if ($f['prioridad'] !== '') {
        $w[] = 'o.prioridad = :pri';
        $p[':pri'] = $f['prioridad'];
    }
    if ($f['estado'] === 'abiertas') {
        $ph = [];
        foreach (tec_ref_estados_abiertos() as $i => $e) {
            $ph[] = ":ea$i";
            $p[":ea$i"] = $e;
        }
        $w[] = 'o.estado IN (' . implode(', ', $ph) . ')';
    } elseif ($f['estado'] !== '') {
        $w[] = 'o.estado = :est';
        $p[':est'] = $f['estado'];
    }
    if ($f['desde'] !== '') {
        $w[] = 'o.fecha >= :des';
        $p[':des'] = $f['desde'];
    }
    if ($f['hasta'] !== '') {
        $w[] = 'o.fecha <= :has';
        $p[':has'] = $f['hasta'];
    }
    if (($f['presu'] ?? '') === 'pendiente') {
        $w[] = "o.presupuesto_estado IN ('pendiente', 'enviado')";
    }
    if (($f['cita'] ?? '') === 'hoy') {
        $w[] = 'o.cita_at >= :ci1 AND o.cita_at <= :ci2';
        $p[':ci1'] = tec_today() . ' 00:00:00';
        $p[':ci2'] = tec_today() . ' 23:59:59';
    }
    if ($f['q'] !== '') {
        $w[] = '(LOWER(o.codigo_externo) LIKE :q1 OR LOWER(o.cliente_nombre) LIKE :q2 OR LOWER(o.direccion) LIKE :q3 OR LOWER(o.tipo_trabajo) LIKE :q4 OR o.telefono LIKE :q5)';
        $like = '%' . mb_strtolower($f['q']) . '%';
        foreach ([1, 2, 3, 4, 5] as $n) {
            $p[":q$n"] = $like;
        }
    }
    $sql = tec_ref_select() . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY o.fecha DESC, o.id DESC';
    $st = $pdo->prepare($sql . ' LIMIT ' . max(1, $limite));
    $st->execute($p);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['sla'] = tec_orden_sla($r);
        $r['margen_cents'] = (int) $r['importe_total_cents'] - (int) $r['coste_total_cents'];
        if ($f['sla'] === 'vencido' && $r['sla']['tone'] !== 'danger') {
            continue;
        }
        if ($f['sla'] === 'riesgo' && !in_array($r['sla']['tone'], ['danger', 'warning'], true)) {
            continue;
        }
        $out[] = $r;
    }
    return $out;
}

/** Una orden de reformas con joins (null si no existe o no es de reformas). */
function tec_ref_orden(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare(tec_ref_select() . " WHERE o.id = :id AND o.linea = 'reformas'");
    $st->execute([':id' => $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) {
        return null;
    }
    $r['sla'] = tec_orden_sla($r);
    $r['margen_cents'] = (int) $r['importe_total_cents'] - (int) $r['coste_total_cents'];
    return $r;
}

function tec_ref_visitas(PDO $pdo, int $ordenId): array
{
    $st = $pdo->prepare('SELECT v.*, t.nombre AS tecnico_nombre, t.apellidos AS tecnico_apellidos FROM tec_orden_visitas v
        LEFT JOIN tec_tecnicos t ON t.id = v.tecnico_id WHERE v.orden_id = :id ORDER BY v.fecha, v.hora_inicio, v.id');
    $st->execute([':id' => $ordenId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function tec_ref_partidas(PDO $pdo, int $ordenId): array
{
    $st = $pdo->prepare('SELECT p.*, a.codigo AS actividad_codigo, ar.codigo AS articulo_codigo FROM tec_orden_partidas p
        LEFT JOIN tec_actividades a ON a.id = p.actividad_id LEFT JOIN tec_articulos ar ON ar.id = p.articulo_id
        WHERE p.orden_id = :id ORDER BY p.id');
    $st->execute([':id' => $ordenId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function tec_ref_adjuntos(PDO $pdo, int $ordenId): array
{
    $st = $pdo->prepare('SELECT * FROM tec_orden_adjuntos WHERE orden_id = :id ORDER BY id');
    $st->execute([':id' => $ordenId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Artículos que se pueden imputar como material (material y equipos activos). */
function tec_ref_articulos(PDO $pdo): array
{
    try {
        return $pdo->query("SELECT id, codigo, nombre, categoria, unidad, coste_cents FROM tec_articulos WHERE activo = 1 AND categoria IN ('material', 'equipo') ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

/** Margen en % (null si no hay importe). */
function tec_ref_margen_pct(int $importe, int $coste): ?float
{
    return $importe > 0 ? round(($importe - $coste) * 100 / $importe, 1) : null;
}

/** Estado de la orden tras una visita según su resultado (null = no tocar). */
function tec_ref_estado_tras_visita(string $resultado, string $actual): ?string
{
    if (in_array($actual, ['realizado', 'certificada', 'cancelada'], true)) {
        return null;
    }
    return match ($resultado) {
        'pendiente_material', 'pendiente_presupuesto', 'otro_gremio' => 'en_espera',
        'cliente_ausente' => 'reprogramada',
        default => 'en_curso',
    };
}

/** Cambia el estado de una orden de reformas (fija cerrada_at si pasa a cerrada). */
function tec_ref_set_estado(PDO $pdo, int $id, string $estado): void
{
    if (!tec_estado_orden_valido($estado)) {
        return;
    }
    $cerrada = tec_estados_orden()[$estado]['cerrada'];
    $pdo->prepare('UPDATE tec_ordenes SET estado = :e, cerrada_at = ' . ($cerrada ? 'COALESCE(cerrada_at, :c)' : 'NULL') . ', updated_at = :u WHERE id = :id')
        ->execute($cerrada ? [':e' => $estado, ':c' => tec_now(), ':u' => tec_now(), ':id' => $id] : [':e' => $estado, ':u' => tec_now(), ':id' => $id]);
}

/** KPIs de la bandeja. */
function tec_ref_kpis(PDO $pdo): array
{
    $abiertos = tec_ref_estados_abiertos();
    $hoy = tec_today();
    $periodo = substr($hoy, 0, 7);
    [, $finMes] = tec_periodo_rango($periodo);
    [$iniMes] = tec_periodo_rango($periodo);
    $k = ['abiertas' => 0, 'fuera_plazo' => 0, 'riesgo' => 0, 'citas_hoy' => 0, 'presupuesto_pend' => 0, 'a_certificar_cents' => 0, 'a_certificar_n' => 0, 'margen_pct' => null];
    $st = $pdo->query("SELECT id, estado, contactado_at, sla_contacto_at, sla_resolucion_at, cita_at, presupuesto_estado, cerrada_at, importe_total_cents, coste_total_cents FROM tec_ordenes WHERE linea = 'reformas'");
    $imp = 0;
    $cos = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $abierta = in_array((string) $o['estado'], $abiertos, true);
        if ($abierta) {
            $k['abiertas']++;
            $sla = tec_orden_sla($o);
            if ($sla['tone'] === 'danger') {
                $k['fuera_plazo']++;
            } elseif ($sla['tone'] === 'warning') {
                $k['riesgo']++;
            }
            if (in_array((string) $o['presupuesto_estado'], ['pendiente', 'enviado'], true)) {
                $k['presupuesto_pend']++;
            }
        }
        if ($abierta && substr((string) $o['cita_at'], 0, 10) === $hoy) {
            $k['citas_hoy']++;
        }
        $cerr = substr((string) $o['cerrada_at'], 0, 10);
        if ((string) $o['estado'] === 'realizado' && $cerr !== '' && $cerr <= $finMes) {
            $k['a_certificar_cents'] += (int) $o['importe_total_cents'];
            $k['a_certificar_n']++;
        }
        if (in_array((string) $o['estado'], ['realizado', 'certificada'], true) && $cerr >= $iniMes && $cerr <= $finMes) {
            $imp += (int) $o['importe_total_cents'];
            $cos += (int) $o['coste_total_cents'];
        }
    }
    $k['margen_pct'] = tec_ref_margen_pct($imp, $cos);
    $k['margen_cents'] = $imp - $cos;
    return $k;
}

/**
 * Certificación de un periodo: por operadora, órdenes realizadas pendientes (cerradas
 * hasta el fin del periodo) y las ya certificadas en ese periodo, con sus partidas
 * facturables. Devuelve [operadora_id => ['operadora'=>row, 'pendientes'=>[], 'certificadas'=>[], 'tot_pend'=>int, 'tot_cert'=>int]].
 */
function tec_ref_certificacion(PDO $pdo, string $periodo, int $operadoraId = 0): array
{
    $periodo = tec_periodo($periodo);
    [, $fin] = tec_periodo_rango($periodo);
    $sql = tec_ref_select() . " WHERE o.linea = 'reformas' AND ((o.estado = 'realizado' AND o.cerrada_at <= :fin) OR (o.estado = 'certificada' AND o.certificada_periodo = :per))";
    $p = [':fin' => $fin . ' 23:59:59', ':per' => $periodo];
    if ($operadoraId > 0) {
        $sql .= ' AND o.operadora_id = :op';
        $p[':op'] = $operadoraId;
    }
    $st = $pdo->prepare($sql . ' ORDER BY o.cerrada_at, o.id');
    $st->execute($p);
    $ordenes = $st->fetchAll(PDO::FETCH_ASSOC);
    $partidas = [];
    if ($ordenes) {
        $ids = array_map(static fn($o) => (int) $o['id'], $ordenes);
        $ph = [];
        $pp = [];
        foreach ($ids as $i => $id) {
            $ph[] = ":id$i";
            $pp[":id$i"] = $id;
        }
        $sp = $pdo->prepare('SELECT p.*, a.codigo AS actividad_codigo FROM tec_orden_partidas p LEFT JOIN tec_actividades a ON a.id = p.actividad_id
            WHERE p.facturable = 1 AND p.orden_id IN (' . implode(', ', $ph) . ') ORDER BY p.id');
        $sp->execute($pp);
        foreach ($sp->fetchAll(PDO::FETCH_ASSOC) as $pa) {
            $partidas[(int) $pa['orden_id']][] = $pa;
        }
    }
    $ops = tec_operadoras($pdo, false);
    $out = [];
    foreach ($ordenes as $o) {
        $opId = (int) $o['operadora_id'];
        if (!isset($out[$opId])) {
            $out[$opId] = ['operadora' => $ops[$opId] ?? ['id' => $opId, 'nombre' => (string) $o['operadora_nombre'], 'color' => ''], 'pendientes' => [], 'certificadas' => [], 'tot_pend' => 0, 'tot_cert' => 0];
        }
        $o['partidas'] = $partidas[(int) $o['id']] ?? [];
        $o['margen_cents'] = (int) $o['importe_total_cents'] - (int) $o['coste_total_cents'];
        if ((string) $o['estado'] === 'certificada') {
            $out[$opId]['certificadas'][] = $o;
            $out[$opId]['tot_cert'] += (int) $o['importe_total_cents'];
        } else {
            $out[$opId]['pendientes'][] = $o;
            $out[$opId]['tot_pend'] += (int) $o['importe_total_cents'];
        }
    }
    return $out;
}

/** Resumen económico (ver cabecera). */
function tec_reformas_resumen(PDO $pdo, string $desde, string $hasta, string $agrupar = 'operadora'): array
{
    $desde = tec_date($desde) ?: substr(tec_today(), 0, 7) . '-01';
    $hasta = tec_date($hasta) ?: tec_today();
    $st = $pdo->prepare("SELECT o.id, o.operadora_id, o.tecnico_id, o.gremio, o.cerrada_at, o.horas_total, o.importe_total_cents, o.coste_total_cents,
            op.nombre AS operadora_nombre, t.nombre AS tecnico_nombre, t.apellidos AS tecnico_apellidos
        FROM tec_ordenes o LEFT JOIN tec_operadoras op ON op.id = o.operadora_id LEFT JOIN tec_tecnicos t ON t.id = o.tecnico_id
        WHERE o.linea = 'reformas' AND o.estado IN ('realizado', 'certificada') AND o.cerrada_at >= :d AND o.cerrada_at <= :h");
    $st->execute([':d' => $desde . ' 00:00:00', ':h' => $hasta . ' 23:59:59']);
    $gremios = tec_gremios();
    $g = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        switch ($agrupar) {
            case 'mes':
                $clave = substr((string) $r['cerrada_at'], 0, 7);
                $etq = $clave;
                break;
            case 'tecnico':
                $clave = (string) ((int) $r['tecnico_id']);
                $etq = (int) $r['tecnico_id'] > 0 ? trim($r['tecnico_nombre'] . ' ' . $r['tecnico_apellidos']) : 'Sin técnico';
                break;
            case 'gremio':
                $clave = (string) ($r['gremio'] ?? '');
                $etq = $gremios[$clave] ?? 'Sin gremio';
                break;
            default:
                $clave = (string) ((int) $r['operadora_id']);
                $etq = (string) ($r['operadora_nombre'] ?? 'Operadora');
        }
        $g[$clave] ??= ['clave' => $clave, 'etiqueta' => $etq, 'ordenes' => 0, 'horas' => 0.0, 'importe_cents' => 0, 'coste_cents' => 0];
        $g[$clave]['ordenes']++;
        $g[$clave]['horas'] += (float) $r['horas_total'];
        $g[$clave]['importe_cents'] += (int) $r['importe_total_cents'];
        $g[$clave]['coste_cents'] += (int) $r['coste_total_cents'];
    }
    foreach ($g as &$x) {
        $x['margen_cents'] = $x['importe_cents'] - $x['coste_cents'];
        $x['margen_pct'] = tec_ref_margen_pct($x['importe_cents'], $x['coste_cents']);
    }
    unset($x);
    ksort($g);
    return array_values($g);
}

/** Totales de un periodo YYYY-MM (ver cabecera). */
function tec_reformas_resumen_periodo(PDO $pdo, string $periodo): array
{
    $periodo = tec_periodo($periodo);
    [$ini, $fin] = tec_periodo_rango($periodo);
    $por = tec_reformas_resumen($pdo, $ini, $fin, 'operadora');
    $t = ['periodo' => $periodo, 'ordenes' => 0, 'horas' => 0.0, 'importe_cents' => 0, 'coste_cents' => 0];
    foreach ($por as $r) {
        $t['ordenes'] += $r['ordenes'];
        $t['horas'] += $r['horas'];
        $t['importe_cents'] += $r['importe_cents'];
        $t['coste_cents'] += $r['coste_cents'];
    }
    $t['margen_cents'] = $t['importe_cents'] - $t['coste_cents'];
    $t['margen_pct'] = tec_ref_margen_pct($t['importe_cents'], $t['coste_cents']);
    $c = $pdo->prepare("SELECT COALESCE(SUM(importe_total_cents),0) FROM tec_ordenes WHERE linea = 'reformas' AND estado = 'certificada' AND certificada_periodo = :p");
    $c->execute([':p' => $periodo]);
    $t['certificado_cents'] = (int) $c->fetchColumn();
    $pe = $pdo->prepare("SELECT COALESCE(SUM(importe_total_cents),0) FROM tec_ordenes WHERE linea = 'reformas' AND estado = 'realizado' AND cerrada_at <= :f");
    $pe->execute([':f' => $fin . ' 23:59:59']);
    $t['pendiente_certificar_cents'] = (int) $pe->fetchColumn();
    $t['por_operadora'] = $por;
    return $t;
}

/** Citas de reformas como eventos FullCalendar (ver cabecera). */
function tec_reformas_citas_calendario(PDO $pdo, string $desde, string $hasta): array
{
    $desde = tec_date($desde) ?: tec_today();
    $hasta = tec_date($hasta) ?: $desde;
    $st = $pdo->prepare(tec_ref_select() . " WHERE o.linea = 'reformas' AND o.cita_at IS NOT NULL AND o.cita_at >= :d AND o.cita_at <= :h ORDER BY o.cita_at");
    $st->execute([':d' => $desde . ' 00:00:00', ':h' => $hasta . ' 23:59:59']);
    $estados = tec_estados_orden();
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $ini = new DateTimeImmutable((string) $o['cita_at'], tec_tz());
        $tec = trim((string) $o['tecnico_nombre'] . ' ' . (string) $o['tecnico_apellidos']);
        $out[] = [
            'id' => 'ref-' . (int) $o['id'],
            'title' => (string) $o['codigo_externo'] . ' · ' . ((string) $o['cliente_nombre'] ?: (string) $o['tipo_trabajo']),
            'start' => $ini->format('Y-m-d\TH:i:s'),
            'end' => $ini->modify('+1 hour')->format('Y-m-d\TH:i:s'),
            'url' => 'router.php?view=tec_reformas&id=' . (int) $o['id'],
            'extendedProps' => [
                'tipo' => 'reforma', 'orden_id' => (int) $o['id'], 'estado' => (string) $o['estado'],
                'estado_label' => $estados[(string) $o['estado']]['label'] ?? (string) $o['estado'],
                'operadora' => (string) $o['operadora_nombre'], 'tecnico_id' => (int) $o['tecnico_id'], 'tecnico' => $tec,
                'direccion' => trim((string) $o['direccion'] . ', ' . (string) $o['poblacion'], ', '), 'gremio' => (string) $o['gremio'],
                'prioridad' => (string) $o['prioridad'], 'color' => tec_ref_color($o),
            ],
        ];
    }
    return $out;
}
