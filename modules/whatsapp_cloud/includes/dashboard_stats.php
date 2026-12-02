<?php
/**
 * whatsapp · Motor de cálculo del Dashboard (KPIs, series y tablas).
 *
 *  wa_dashboard_rango(array $q): array            → {periodo, desde, hasta} a partir de la query
 *  wa_dashboard_stats(PDO $pdo, string $desde, string $hasta, int $agenteId, int $etiquetaId): array
 *  wa_dashboard_fmt_duracion(?int $segundos): string   → "12 min" / "1 h 20 min" / "2 d 3 h"
 *  wa_dashboard_delta($actual, $anterior): array   → {pct, dir(up|down|flat|new), txt}
 *  wa_dashboard_usuarios(PDO $pdo): array          → [id => nombre]
 *  wa_dashboard_agentes(PDO $pdo): array           → agentes activos [{usuario_id, nombre, rol}]
 *
 * SQL portable MySQL + SQLite: fechas calculadas en PHP, agrupaciones con substr(),
 * diferencias de tiempo en PHP (strtotime). Todas las sentencias usan placeholders con
 * nombre únicos (la visibilidad aporta :vis_user, que se usa una sola vez por sentencia).
 */

require_once __DIR__ . '/helpers.php';

if (!function_exists('wa_dashboard_rango')) {
    /** @return array{periodo:string,desde:string,hasta:string} (fechas Y-m-d inclusive) */
    function wa_dashboard_rango(array $q): array {
        $periodo = (string) ($q['periodo'] ?? 'mes');
        if (!in_array($periodo, ['dia', 'semana', 'mes', 'anyo', 'rango'], true)) { $periodo = 'mes'; }
        $hoy = date('Y-m-d');
        $valida = static fn($v): bool => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && strtotime($v) !== false;
        switch ($periodo) {
            case 'dia':    $desde = $hoy; $hasta = $hoy; break;
            case 'semana': $desde = date('Y-m-d', strtotime('-6 days')); $hasta = $hoy; break;
            case 'anyo':   $desde = date('Y-m-d', strtotime('-364 days')); $hasta = $hoy; break;
            case 'rango':
                $desde = $valida($q['desde'] ?? null) ? $q['desde'] : date('Y-m-d', strtotime('-29 days'));
                $hasta = $valida($q['hasta'] ?? null) ? $q['hasta'] : $hoy;
                if ($desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }
                break;
            default:       $desde = date('Y-m-d', strtotime('-29 days')); $hasta = $hoy; break;
        }
        return ['periodo' => $periodo, 'desde' => $desde, 'hasta' => $hasta];
    }
}

if (!function_exists('wa_dashboard_fmt_duracion')) {
    function wa_dashboard_fmt_duracion(?int $segundos): string {
        if ($segundos === null || $segundos < 0) { return '—'; }
        $min = (int) round($segundos / 60);
        if ($min < 1) { return '< 1 min'; }
        if ($min < 60) { return $min . ' min'; }
        $h = intdiv($min, 60); $m = $min % 60;
        if ($h < 24) { return $m > 0 ? $h . ' h ' . $m . ' min' : $h . ' h'; }
        $d = intdiv($h, 24); $h = $h % 24;
        return $h > 0 ? $d . ' d ' . $h . ' h' : $d . ' d';
    }
}

if (!function_exists('wa_dashboard_delta')) {
    /**
     * Variación porcentual vs periodo anterior, segura ante ceros.
     * @return array{pct:?float,dir:string,txt:string}
     */
    function wa_dashboard_delta($actual, $anterior): array {
        $a = (float) ($actual ?? 0); $b = (float) ($anterior ?? 0);
        if ($b == 0.0 && $a == 0.0) { return ['pct' => null, 'dir' => 'flat', 'txt' => 'sin cambios']; }
        if ($b == 0.0) { return ['pct' => null, 'dir' => 'new', 'txt' => 'nuevo']; }
        $pct = round((($a - $b) / abs($b)) * 100, 1);
        $dir = $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat');
        $txt = ($pct > 0 ? '+' : '') . rtrim(rtrim(number_format($pct, 1, ',', '.'), '0'), ',') . ' %';
        return ['pct' => $pct, 'dir' => $dir, 'txt' => $txt];
    }
}

if (!function_exists('wa_dashboard_usuarios')) {
    /** Mapa id => nombre de la tabla users del core (defensivo: distintas columnas posibles). */
    function wa_dashboard_usuarios(PDO $pdo): array {
        static $cache = null;
        if ($cache !== null) { return $cache; }
        $cache = [];
        foreach (['name', 'nombre', 'username', 'email'] as $col) {
            try {
                $rows = $pdo->query('SELECT id, ' . $col . ' AS n FROM users')->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) { $cache[(int) $r['id']] = (string) ($r['n'] ?? ''); }
                if ($cache !== []) { break; }
            } catch (Throwable $e) { /* siguiente columna candidata */ }
        }
        return $cache;
    }
}

if (!function_exists('wa_dashboard_nombre_usuario')) {
    function wa_dashboard_nombre_usuario(PDO $pdo, ?int $id): string {
        if (!$id) { return 'Sin asignar'; }
        $u = wa_dashboard_usuarios($pdo);
        $n = trim((string) ($u[$id] ?? ''));
        return $n !== '' ? $n : 'Usuario #' . $id;
    }
}

if (!function_exists('wa_dashboard_agentes')) {
    /** @return array<int,array{usuario_id:int,nombre:string,rol:string}> */
    function wa_dashboard_agentes(PDO $pdo): array {
        $out = [];
        try {
            $rows = $pdo->query('SELECT usuario_id, rol FROM wa_agentes WHERE activo = 1 ORDER BY usuario_id')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $out[] = ['usuario_id' => (int) $r['usuario_id'], 'nombre' => wa_dashboard_nombre_usuario($pdo, (int) $r['usuario_id']), 'rol' => (string) $r['rol']];
            }
        } catch (Throwable $e) {}
        usort($out, static fn($a, $b) => strcasecmp($a['nombre'], $b['nombre']));
        return $out;
    }
}

if (!function_exists('wa_dashboard_filtro_sql')) {
    /**
     * WHERE común sobre wa_conversaciones c: visibilidad + agente + etiqueta.
     * $pfx da nombres únicos a los placeholders por sentencia ("a", "b", …).
     * @return array{sql:string,params:array<string,mixed>}
     */
    function wa_dashboard_filtro_sql(array $vis, int $agenteId, int $etiquetaId, string $pfx): array {
        $sql = '(' . $vis['sql'] . ')';
        $params = $vis['params'];
        if ($agenteId > 0) { $sql .= " AND c.agente_id = :{$pfx}_ag"; $params["{$pfx}_ag"] = $agenteId; }
        if ($etiquetaId > 0) {
            $sql .= " AND EXISTS (SELECT 1 FROM wa_conversacion_etiquetas ce{$pfx} WHERE ce{$pfx}.conversacion_id = c.id AND ce{$pfx}.etiqueta_id = :{$pfx}_et)";
            $params["{$pfx}_et"] = $etiquetaId;
        }
        return ['sql' => $sql, 'params' => $params];
    }
}

if (!function_exists('wa_dashboard_media')) {
    /** Media entera de una lista de segundos, o null si está vacía. */
    function wa_dashboard_media(array $valores): ?int {
        $n = count($valores);
        return $n > 0 ? (int) round(array_sum($valores) / $n) : null;
    }
}

if (!function_exists('wa_dashboard_periodo_base')) {
    /**
     * Métricas de un periodo concreto (se llama para el actual y para el anterior).
     * @return array{conversaciones:array<int,array>,nuevas:int,resueltas:int,resueltas_por_agente:array<int,int>,
     *   t_primera:?int,t_resolucion:?int,pct_1h:float,sin_responder_1h:array<int,array>,
     *   msg_out:int,msg_in:int,contactos_nuevos:int,por_hora:array<int,int>}
     */
    function wa_dashboard_periodo_base(PDO $pdo, string $d1, string $d2, array $vis, int $agenteId, int $etiquetaId, string $pfx): array {
        $ini = $d1 . ' 00:00:00'; $fin = $d2 . ' 23:59:59';
        $ahora = time();

        // 1) Conversaciones creadas en el periodo.
        $f = wa_dashboard_filtro_sql($vis, $agenteId, $etiquetaId, $pfx . '1');
        $st = $pdo->prepare("SELECT c.id, c.contacto_id, c.estado, c.agente_id, c.archivada, c.creado_en, c.primer_mensaje_en,
                c.primera_respuesta_en, c.resuelta_en, c.ultimo_mensaje_en, c.ultimo_mensaje_preview,
                ct.nombre AS contacto_nombre, ct.nombre_perfil_wa, ct.telefono
            FROM wa_conversaciones c
            LEFT JOIN wa_contactos ct ON ct.id = c.contacto_id
            WHERE {$f['sql']} AND c.creado_en >= :{$pfx}1_ini AND c.creado_en <= :{$pfx}1_fin
            ORDER BY c.creado_en ASC");
        $st->execute($f['params'] + ["{$pfx}1_ini" => $ini, "{$pfx}1_fin" => $fin]);
        $convs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $tPrimera = []; $tResol = []; $sinResp = [];
        foreach ($convs as &$c) {
            $t0 = !empty($c['primer_mensaje_en']) ? strtotime((string) $c['primer_mensaje_en']) : false;
            if (!$t0) { $t0 = strtotime((string) $c['creado_en']) ?: null; }
            $t1 = !empty($c['primera_respuesta_en']) ? strtotime((string) $c['primera_respuesta_en']) : false;
            $t2 = !empty($c['resuelta_en']) ? strtotime((string) $c['resuelta_en']) : false;
            $c['seg_primera'] = ($t0 && $t1 && $t1 >= $t0) ? ($t1 - $t0) : null;
            $c['seg_resolucion'] = ($t0 && $t2 && $t2 >= $t0) ? ($t2 - $t0) : null;
            if ($c['seg_primera'] !== null) { $tPrimera[] = $c['seg_primera']; }
            if ($c['seg_resolucion'] !== null) { $tResol[] = $c['seg_resolucion']; }
            $espera = $t0 ? (($t1 && $t1 >= $t0) ? ($t1 - $t0) : ($ahora - $t0)) : 0;
            $c['sin_responder_1h'] = ($t0 && (($t1 === false && $espera > 3600) || ($t1 !== false && $c['seg_primera'] !== null && $c['seg_primera'] > 3600)));
            $c['espera_seg'] = $espera;
            $c['nombre'] = trim((string) ($c['contacto_nombre'] ?: $c['nombre_perfil_wa'] ?: wa_format_phone((string) $c['telefono'])));
            if ($c['sin_responder_1h']) { $sinResp[] = $c; }
        }
        unset($c);
        $nuevas = count($convs);

        // 2) Resueltas dentro del periodo (independiente de la fecha de creación).
        $f = wa_dashboard_filtro_sql($vis, $agenteId, $etiquetaId, $pfx . '2');
        $st = $pdo->prepare("SELECT c.agente_id, COUNT(*) AS n FROM wa_conversaciones c
            WHERE {$f['sql']} AND c.resuelta_en IS NOT NULL AND c.resuelta_en >= :{$pfx}2_ini AND c.resuelta_en <= :{$pfx}2_fin
            GROUP BY c.agente_id");
        $st->execute($f['params'] + ["{$pfx}2_ini" => $ini, "{$pfx}2_fin" => $fin]);
        $resueltas = 0; $resueltasAg = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $resueltas += (int) $r['n'];
            $resueltasAg[(int) ($r['agente_id'] ?? 0)] = (int) $r['n'];
        }

        // 3) Mensajes enviados/recibidos en el periodo (sin system ni note) + franja horaria.
        $f = wa_dashboard_filtro_sql($vis, $agenteId, $etiquetaId, $pfx . '3');
        $st = $pdo->prepare("SELECT m.direccion, substr(m.creado_en, 12, 2) AS hora, COUNT(*) AS n
            FROM wa_mensajes m INNER JOIN wa_conversaciones c ON c.id = m.conversacion_id
            WHERE {$f['sql']} AND m.creado_en >= :{$pfx}3_ini AND m.creado_en <= :{$pfx}3_fin
              AND m.tipo <> 'system' AND m.tipo <> 'note'
            GROUP BY m.direccion, substr(m.creado_en, 12, 2)");
        $st->execute($f['params'] + ["{$pfx}3_ini" => $ini, "{$pfx}3_fin" => $fin]);
        $msgOut = 0; $msgIn = 0; $porHora = array_fill(0, 24, 0);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $n = (int) $r['n'];
            if ($r['direccion'] === 'out') { $msgOut += $n; } else { $msgIn += $n; }
            $h = (int) $r['hora'];
            if ($h >= 0 && $h < 24) { $porHora[$h] += $n; }
        }

        // 4) Contactos nuevos (primera_vez en el periodo). Con filtro de agente: los que tengan conversación suya.
        $sql = "SELECT COUNT(*) FROM wa_contactos k WHERE k.primera_vez >= :{$pfx}4_ini AND k.primera_vez <= :{$pfx}4_fin";
        $params = ["{$pfx}4_ini" => $ini, "{$pfx}4_fin" => $fin];
        if ($agenteId > 0) { $sql .= " AND EXISTS (SELECT 1 FROM wa_conversaciones cx WHERE cx.contacto_id = k.id AND cx.agente_id = :{$pfx}4_ag)"; $params["{$pfx}4_ag"] = $agenteId; }
        $st = $pdo->prepare($sql); $st->execute($params);
        $contactosNuevos = (int) $st->fetchColumn();

        $pct1h = $nuevas > 0 ? round(count($sinResp) * 100 / $nuevas, 1) : 0.0;
        usort($sinResp, static fn($a, $b) => $b['espera_seg'] <=> $a['espera_seg']);

        return [
            'conversaciones' => $convs,
            'nuevas' => $nuevas,
            'resueltas' => $resueltas,
            'resueltas_por_agente' => $resueltasAg,
            't_primera' => wa_dashboard_media($tPrimera),
            't_resolucion' => wa_dashboard_media($tResol),
            'pct_1h' => $pct1h,
            'sin_responder_1h' => $sinResp,
            'msg_out' => $msgOut,
            'msg_in' => $msgIn,
            'contactos_nuevos' => $contactosNuevos,
            'por_hora' => $porHora,
        ];
    }
}

if (!function_exists('wa_dashboard_stats')) {
    /**
     * KPIs, series y tablas del dashboard para el periodo [desde, hasta] (Y-m-d inclusive)
     * más el periodo anterior de la misma longitud. Respeta la visibilidad del usuario actual.
     */
    function wa_dashboard_stats(PDO $pdo, string $desde, string $hasta, int $agenteId = 0, int $etiquetaId = 0): array {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) || strtotime($desde) === false) { $desde = date('Y-m-d', strtotime('-29 days')); }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) || strtotime($hasta) === false) { $hasta = date('Y-m-d'); }
        if ($desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }
        $tsDesde = strtotime($desde . ' 00:00:00'); $tsHasta = strtotime($hasta . ' 00:00:00');
        $dias = (int) round(($tsHasta - $tsDesde) / 86400) + 1;
        $antHasta = date('Y-m-d', $tsDesde - 86400);
        $antDesde = date('Y-m-d', $tsDesde - 86400 * $dias);

        $vis = wa_visibility_sql($pdo, wa_current_user_id(), 'c');
        $act = wa_dashboard_periodo_base($pdo, $desde, $hasta, $vis, $agenteId, $etiquetaId, 'p');
        $ant = wa_dashboard_periodo_base($pdo, $antDesde, $antHasta, $vis, $agenteId, $etiquetaId, 'q');

        // Estado actual (no ligado al periodo): abiertas / pendientes ahora.
        $f = wa_dashboard_filtro_sql($vis, $agenteId, $etiquetaId, 'n');
        $st = $pdo->prepare("SELECT c.estado, COUNT(*) AS n FROM wa_conversaciones c WHERE {$f['sql']} AND c.archivada = 0 GROUP BY c.estado");
        $st->execute($f['params']);
        $abiertas = 0; $pendientes = 0;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ($r['estado'] === 'abierta') { $abiertas = (int) $r['n']; }
            elseif ($r['estado'] === 'pendiente') { $pendientes = (int) $r['n']; }
        }

        // Serie: conversaciones nuevas por día (rellenando días sin datos, máx. 400 puntos).
        $porDiaMap = [];
        foreach ($act['conversaciones'] as $c) { $k = substr((string) $c['creado_en'], 0, 10); $porDiaMap[$k] = ($porDiaMap[$k] ?? 0) + 1; }
        $porDia = [];
        if ($dias <= 400) {
            for ($i = 0; $i < $dias; $i++) {
                $k = date('Y-m-d', $tsDesde + $i * 86400);
                $porDia[] = ['fecha' => $k, 'etiqueta' => date('d/m', $tsDesde + $i * 86400), 'total' => (int) ($porDiaMap[$k] ?? 0)];
            }
        } else {
            ksort($porDiaMap);
            foreach ($porDiaMap as $k => $n) { $porDia[] = ['fecha' => $k, 'etiqueta' => date('d/m/y', strtotime($k)), 'total' => (int) $n]; }
        }

        // Por agente: atendidas (creadas en periodo con agente), abiertas (no resueltas), resueltas en periodo, t. medio respuesta.
        $agentes = [];
        $registrar = static function (int $id) use (&$agentes, $pdo): void {
            if (!isset($agentes[$id])) {
                $agentes[$id] = ['agente_id' => $id, 'nombre' => wa_dashboard_nombre_usuario($pdo, $id ?: null), 'atendidas' => 0, 'abiertas' => 0, 'resueltas' => 0, 'tiempos' => [], 't_primera_seg' => null, 't_primera_fmt' => '—'];
            }
        };
        foreach ($act['conversaciones'] as $c) {
            $id = (int) ($c['agente_id'] ?? 0);
            $registrar($id);
            $agentes[$id]['atendidas']++;
            if ($c['estado'] !== 'resuelta') { $agentes[$id]['abiertas']++; }
            if ($c['seg_primera'] !== null) { $agentes[$id]['tiempos'][] = $c['seg_primera']; }
        }
        foreach ($act['resueltas_por_agente'] as $id => $n) { $registrar((int) $id); $agentes[(int) $id]['resueltas'] = $n; }
        foreach ($agentes as &$a) {
            $a['t_primera_seg'] = wa_dashboard_media($a['tiempos']);
            $a['t_primera_min'] = $a['t_primera_seg'] !== null ? round($a['t_primera_seg'] / 60, 1) : null;
            $a['t_primera_fmt'] = wa_dashboard_fmt_duracion($a['t_primera_seg']);
            unset($a['tiempos']);
        }
        unset($a);
        $porAgente = array_values($agentes);
        usort($porAgente, static fn($x, $y) => [$y['atendidas'], $y['resueltas']] <=> [$x['atendidas'], $x['resueltas']]);
        $ranking = array_values(array_filter($porAgente, static fn($a) => $a['agente_id'] > 0));

        // Por etiqueta: conversaciones del periodo por etiqueta (respetando filtros).
        $porEtiqueta = [];
        $ids = array_map(static fn($c) => (int) $c['id'], $act['conversaciones']);
        if ($ids !== []) {
            $ph = [];
            $params = [];
            foreach (array_values($ids) as $i => $id) { $ph[] = ':e' . $i; $params['e' . $i] = $id; }
            $st = $pdo->prepare("SELECT e.id, e.nombre, e.color, COUNT(*) AS n
                FROM wa_conversacion_etiquetas ce INNER JOIN wa_etiquetas e ON e.id = ce.etiqueta_id
                WHERE ce.conversacion_id IN (" . implode(',', $ph) . ")
                GROUP BY e.id, e.nombre, e.color ORDER BY n DESC, e.nombre ASC");
            $st->execute($params);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $porEtiqueta[] = ['id' => (int) $r['id'], 'nombre' => (string) $r['nombre'], 'color' => (string) $r['color'], 'total' => (int) $r['n']];
            }
        }

        // Mensajes por franja horaria (3 h).
        $porFranja = [];
        for ($h = 0; $h < 24; $h += 3) {
            $n = 0; for ($i = $h; $i < $h + 3; $i++) { $n += $act['por_hora'][$i]; }
            $porFranja[] = ['franja' => sprintf('%02d-%02dh', $h, $h + 3), 'total' => $n];
        }

        // Conversaciones más antiguas sin resolver (estado actual, no ligado al periodo).
        $f = wa_dashboard_filtro_sql($vis, $agenteId, $etiquetaId, 'o');
        $st = $pdo->prepare("SELECT c.id, c.estado, c.agente_id, c.primer_mensaje_en, c.creado_en, c.ultimo_mensaje_en, c.no_leidos,
                ct.nombre AS contacto_nombre, ct.nombre_perfil_wa, ct.telefono
            FROM wa_conversaciones c LEFT JOIN wa_contactos ct ON ct.id = c.contacto_id
            WHERE {$f['sql']} AND c.archivada = 0 AND c.estado <> 'resuelta'
            ORDER BY COALESCE(c.primer_mensaje_en, c.creado_en) ASC LIMIT 10");
        $st->execute($f['params']);
        $sinResolver = [];
        $ahora = time();
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $t0 = strtotime((string) ($r['primer_mensaje_en'] ?: $r['creado_en'])) ?: $ahora;
            $sinResolver[] = [
                'id' => (int) $r['id'],
                'nombre' => trim((string) ($r['contacto_nombre'] ?: $r['nombre_perfil_wa'] ?: wa_format_phone((string) $r['telefono']))),
                'telefono' => wa_format_phone((string) $r['telefono']),
                'estado' => (string) $r['estado'],
                'agente' => wa_dashboard_nombre_usuario($pdo, $r['agente_id'] !== null ? (int) $r['agente_id'] : null),
                'desde' => (string) ($r['primer_mensaje_en'] ?: $r['creado_en']),
                'antiguedad_seg' => max(0, $ahora - $t0),
                'antiguedad_fmt' => wa_dashboard_fmt_duracion(max(0, $ahora - $t0)),
                'no_leidos' => (int) $r['no_leidos'],
            ];
        }

        $sinResponder = array_map(static fn($c) => [
            'id' => (int) $c['id'],
            'nombre' => $c['nombre'],
            'telefono' => wa_format_phone((string) $c['telefono']),
            'estado' => (string) $c['estado'],
            'agente' => wa_dashboard_nombre_usuario($pdo, $c['agente_id'] !== null ? (int) $c['agente_id'] : null),
            'primer_mensaje_en' => (string) ($c['primer_mensaje_en'] ?: $c['creado_en']),
            'respondida' => $c['seg_primera'] !== null,
            'espera_fmt' => wa_dashboard_fmt_duracion((int) $c['espera_seg']),
        ], $act['sin_responder_1h']);

        $kpis = [
            'desde' => $desde, 'hasta' => $hasta, 'dias' => $dias,
            'periodo_anterior_desde' => $antDesde, 'periodo_anterior_hasta' => $antHasta,
            'conversaciones_nuevas' => $act['nuevas'],
            'conversaciones_anterior' => $ant['nuevas'],
            'abiertas_ahora' => $abiertas,
            'pendientes_ahora' => $pendientes,
            'resueltas_periodo' => $act['resueltas'],
            'resueltas_anterior' => $ant['resueltas'],
            'tiempo_primera_respuesta_seg' => $act['t_primera'],
            'tiempo_primera_respuesta_fmt' => wa_dashboard_fmt_duracion($act['t_primera']),
            'tiempo_primera_respuesta_anterior_seg' => $ant['t_primera'],
            'tiempo_primera_respuesta_anterior_fmt' => wa_dashboard_fmt_duracion($ant['t_primera']),
            'tiempo_resolucion_seg' => $act['t_resolucion'],
            'tiempo_resolucion_fmt' => wa_dashboard_fmt_duracion($act['t_resolucion']),
            'tiempo_resolucion_anterior_seg' => $ant['t_resolucion'],
            'tiempo_resolucion_anterior_fmt' => wa_dashboard_fmt_duracion($ant['t_resolucion']),
            'mensajes_enviados' => $act['msg_out'],
            'mensajes_recibidos' => $act['msg_in'],
            'mensajes_enviados_anterior' => $ant['msg_out'],
            'mensajes_recibidos_anterior' => $ant['msg_in'],
            'contactos_nuevos' => $act['contactos_nuevos'],
            'contactos_nuevos_anterior' => $ant['contactos_nuevos'],
            'pct_sin_responder_1h' => $act['pct_1h'],
            'pct_sin_responder_1h_anterior' => $ant['pct_1h'],
            'sin_responder_1h_total' => count($act['sin_responder_1h']),
            'agente_destacado' => $ranking[0]['nombre'] ?? null,
            'etiqueta_top' => $porEtiqueta[0]['nombre'] ?? null,
        ];

        return [
            'ok' => true,
            'filtros' => ['desde' => $desde, 'hasta' => $hasta, 'agente_id' => $agenteId, 'etiqueta_id' => $etiquetaId, 'dias' => $dias],
            'kpis' => $kpis,
            'series' => [
                'por_dia' => $porDia,
                'por_agente' => $porAgente,
                'por_etiqueta' => $porEtiqueta,
                'por_franja' => $porFranja,
            ],
            'ranking_agentes' => $ranking,
            'sin_resolver' => $sinResolver,
            'sin_responder_1h' => $sinResponder,
            'etiquetas_top' => array_slice($porEtiqueta, 0, 8),
        ];
    }
}
