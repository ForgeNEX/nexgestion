<?php
/**
 * proyectos/includes/plan.php — motor de planificación del módulo Proyectos.
 *
 * Todas las funciones reciben $pdo explícito, son defensivas (try/catch) y
 * calculan TODAS las fechas en PHP (DateTime) — nada de datetime('now'),
 * strftime ni julianday en SQL (regla 6 del BUILD_SPEC).
 *
 * Formato de estructura de plantilla (pj_plantillas.estructura):
 * {iniciativas:[{nombre,color,listas:[{nombre,tareas:[{titulo,horas,offset_dias,
 *   duracion_dias,subtareas:[{titulo,horas}|string],depende_de:idx|[idx,...]}]}]}],
 *  hitos:[{nombre,tipo,offset_dias}]}
 * Los offsets son DÍAS LABORABLES desde la fecha de inicio; los índices de
 * depende_de refieren a tareas principales (no subtareas) en orden de aparición
 * global, base 0.
 */

require_once __DIR__ . '/helpers.php';

// ═══════════════════════════════════════════════════════════════════════════
// Utilidades internas de fechas (laborables = lunes-viernes)
// ═══════════════════════════════════════════════════════════════════════════

/** Suma $n días laborables a $base (Y-m-d). n=0 → primer laborable >= base. */
function pj_plan_add_laborables(string $base, int $n): string {
    try { $d = new DateTime($base); } catch (Throwable $e) { $d = new DateTime('today'); }
    while ((int)$d->format('N') > 5) { $d->modify('+1 day'); }
    $k = 0;
    while ($k < $n) {
        $d->modify('+1 day');
        if ((int)$d->format('N') <= 5) { $k++; }
    }
    return $d->format('Y-m-d');
}

/** Nº de días laborables desde $desde hasta $hasta (0 si misma fecha o anterior). */
function pj_plan_diff_laborables(string $desde, string $hasta): int {
    try {
        $a = new DateTime($desde);
        $b = new DateTime($hasta);
    } catch (Throwable $e) { return 0; }
    if ($b <= $a) { return 0; }
    while ((int)$a->format('N') > 5) { $a->modify('+1 day'); }
    $n = 0; $guard = 0;
    while ($a < $b && $guard < 3660) {
        $a->modify('+1 day');
        if ((int)$a->format('N') <= 5) { $n++; }
        $guard++;
    }
    return $n;
}

/** Diferencia en días naturales (b - a, con signo). */
function pj_plan_dias(string $a, string $b): int {
    try {
        $da = new DateTime($a);
        $db = new DateTime($b);
        return (int)$da->diff($db)->format('%r%a');
    } catch (Throwable $e) { return 0; }
}

// ═══════════════════════════════════════════════════════════════════════════
// Avance
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Recalcula el avance de una tarea desde sus subtareas (si avance_auto=1):
 * media ponderada por horas_estimadas (media simple si nadie tiene horas).
 * Refresca la cache horas_reales (suma pj_horas de la tarea + subtareas) y
 * propaga hacia arriba si la propia tarea es subtarea.
 */
function pj_recalc_avance_tarea(PDO $pdo, int $tareaId, int $profundidad = 0): void {
    if ($profundidad > 12) { return; } // corta recursiones patológicas
    try {
        $st = $pdo->prepare('SELECT id, parent_id, avance_auto FROM pj_tareas WHERE id = ?');
        $st->execute([$tareaId]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t) { return; }

        $st = $pdo->prepare('SELECT id, avance, horas_estimadas FROM pj_tareas WHERE parent_id = ?');
        $st->execute([$tareaId]);
        $subs = $st->fetchAll(PDO::FETCH_ASSOC);

        // Cache de horas reales: la tarea + sus subtareas
        $ids = [$tareaId];
        foreach ($subs as $s) { $ids[] = (int)$s['id']; }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT COALESCE(SUM(horas),0) FROM pj_horas WHERE tarea_id IN ($ph)");
        $st->execute($ids);
        $horasReales = (float)$st->fetchColumn();
        $pdo->prepare('UPDATE pj_tareas SET horas_reales = ? WHERE id = ?')
            ->execute([$horasReales, $tareaId]);

        if ($subs && (int)$t['avance_auto'] === 1) {
            $wTot = 0.0; $wSum = 0.0; $simple = 0.0;
            foreach ($subs as $s) {
                $w = (float)($s['horas_estimadas'] ?? 0);
                $wTot += $w;
                $wSum += $w * (int)$s['avance'];
                $simple += (int)$s['avance'];
            }
            $avance = $wTot > 0
                ? (int)round($wSum / $wTot)
                : (int)round($simple / max(1, count($subs)));
            $avance = max(0, min(100, $avance));
            $pdo->prepare('UPDATE pj_tareas SET avance = ? WHERE id = ?')
                ->execute([$avance, $tareaId]);
        }

        if (!empty($t['parent_id'])) {
            pj_recalc_avance_tarea($pdo, (int)$t['parent_id'], $profundidad + 1);
        }
    } catch (Throwable $e) { /* defensivo: el motor nunca rompe la vista */ }
}

/**
 * % global del proyecto: media ponderada por horas_estimadas de las tareas
 * raíz (parent_id NULL); media simple si nadie tiene horas; 0 sin tareas.
 */
function pj_avance_proyecto(PDO $pdo, int $pid): int {
    try {
        $st = $pdo->prepare('SELECT avance, horas_estimadas FROM pj_tareas WHERE proyecto_id = ? AND parent_id IS NULL');
        $st->execute([$pid]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) { return 0; }
        $wTot = 0.0; $wSum = 0.0; $simple = 0.0;
        foreach ($rows as $r) {
            $w = (float)($r['horas_estimadas'] ?? 0);
            $wTot += $w;
            $wSum += $w * (int)$r['avance'];
            $simple += (int)$r['avance'];
        }
        $pct = $wTot > 0 ? $wSum / $wTot : $simple / count($rows);
        return max(0, min(100, (int)round($pct)));
    } catch (Throwable $e) { return 0; }
}

// ═══════════════════════════════════════════════════════════════════════════
// Dependencias · camino crítico · re-planificación
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Camino crítico: ids de tareas en el camino más largo del grafo de
 * dependencias (arista depende_de → tarea). Duración de cada tarea = días
 * entre fecha_inicio y fecha_limite (mínimo 1; sin fechas cuenta 1).
 * DFS con memo y protección de ciclos (arista hacia nodo en pila se ignora).
 * Devuelve [] si el proyecto no tiene dependencias.
 */
function pj_camino_critico(PDO $pdo, int $pid): array {
    try {
        $dur = [];
        $st = $pdo->prepare('SELECT id, fecha_inicio, fecha_limite FROM pj_tareas WHERE proyecto_id = ?');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $d = 1;
            if (!empty($t['fecha_inicio']) && !empty($t['fecha_limite'])) {
                $d = max(1, pj_plan_dias($t['fecha_inicio'], $t['fecha_limite']) + 1);
            }
            $dur[(int)$t['id']] = $d;
        }
        if (!$dur) { return []; }

        $adj = [];           // depende_de_id => [tarea_id, ...]
        $tieneAntecesor = []; // tarea_id => true
        $st = $pdo->prepare('SELECT tarea_id, depende_de_id FROM pj_dependencias WHERE proyecto_id = ?');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $de = (int)$d['depende_de_id']; $a = (int)$d['tarea_id'];
            if (!isset($dur[$de]) || !isset($dur[$a])) { continue; }
            $adj[$de][] = $a;
            $tieneAntecesor[$a] = true;
        }
        if (!$adj) { return []; }

        $memo = []; $pila = [];
        $dfs = function (int $id) use (&$dfs, &$memo, &$pila, $adj, $dur): array {
            if (isset($memo[$id])) { return $memo[$id]; }
            $pila[$id] = true;
            $best = ['len' => $dur[$id], 'path' => [$id]];
            foreach ($adj[$id] ?? [] as $sig) {
                if (isset($pila[$sig])) { continue; } // ciclo → ignora arista
                $sub = $dfs($sig);
                if ($dur[$id] + $sub['len'] > $best['len']) {
                    $best = ['len' => $dur[$id] + $sub['len'], 'path' => array_merge([$id], $sub['path'])];
                }
            }
            unset($pila[$id]);
            return $memo[$id] = $best;
        };

        $mejor = ['len' => 0, 'path' => []];
        $inicios = array_keys($adj);
        // arranca en nodos sin antecesores; si todos tienen (grafo raro), prueba todos
        $raices = array_values(array_filter($inicios, fn($id) => !isset($tieneAntecesor[$id])));
        foreach (($raices ?: $inicios) as $id) {
            $r = $dfs($id);
            if ($r['len'] > $mejor['len']) { $mejor = $r; }
        }
        return $mejor['path'];
    } catch (Throwable $e) { return []; }
}

/**
 * ¿La dependencia tarea→depende_de es válida? false si son la misma tarea o
 * si crearía un ciclo (BFS desde depende_de siguiendo sus propias dependencias
 * hacia atrás: si se alcanza la tarea, habría ciclo).
 */
function pj_dependencia_valida(PDO $pdo, int $pid, int $tareaId, int $dependeDeId): bool {
    if ($tareaId === $dependeDeId || $tareaId <= 0 || $dependeDeId <= 0) { return false; }
    try {
        $ant = []; // tarea_id => [depende_de_id, ...]
        $st = $pdo->prepare('SELECT tarea_id, depende_de_id FROM pj_dependencias WHERE proyecto_id = ?');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $ant[(int)$d['tarea_id']][] = (int)$d['depende_de_id'];
        }
        $cola = [$dependeDeId];
        $visto = [$dependeDeId => true];
        while ($cola) {
            $cur = array_shift($cola);
            foreach ($ant[$cur] ?? [] as $prev) {
                if ($prev === $tareaId) { return false; } // ciclo
                if (!isset($visto[$prev])) { $visto[$prev] = true; $cola[] = $prev; }
            }
        }
        return true;
    } catch (Throwable $e) { return false; }
}

/**
 * Re-planificación en cascada tras mover fechas de una tarea: cada dependiente
 * (recursivo, con protección de ciclos) cuya fecha_inicio sea anterior a la
 * fecha_limite de su predecesora se desplaza (conservando duración) para
 * arrancar el día siguiente al fin del predecesor. Audita cada movimiento.
 * Devuelve el nº de tareas movidas.
 */
function pj_replan_cascade(PDO $pdo, int $pid, int $tareaId): int {
    $movidas = 0;
    try {
        $dep = []; // depende_de_id => [tarea_id, ...]
        $st = $pdo->prepare('SELECT tarea_id, depende_de_id FROM pj_dependencias WHERE proyecto_id = ?');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $dep[(int)$d['depende_de_id']][] = (int)$d['tarea_id'];
        }
        if (!$dep) { return 0; }

        $fetch = function (int $id) use ($pdo): ?array {
            $st = $pdo->prepare('SELECT id, fecha_inicio, fecha_limite FROM pj_tareas WHERE id = ?');
            $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            return $r ?: null;
        };

        $cola = [$tareaId];
        $visto = [$tareaId => true];
        while ($cola) {
            $curId = array_shift($cola);
            $pred = $fetch($curId);
            if (!$pred || empty($pred['fecha_limite'])) { continue; }
            foreach ($dep[$curId] ?? [] as $hijoId) {
                if (isset($visto[$hijoId])) { continue; } // protección de ciclos
                $hijo = $fetch($hijoId);
                if (!$hijo || empty($hijo['fecha_inicio'])) { continue; }
                if ($hijo['fecha_inicio'] >= $pred['fecha_limite']) { continue; } // ya arranca después

                $nuevoIni = (new DateTime($pred['fecha_limite']))->modify('+1 day')->format('Y-m-d');
                $desplaza = pj_plan_dias($hijo['fecha_inicio'], $nuevoIni);
                $nuevoLim = null;
                if (!empty($hijo['fecha_limite'])) {
                    $nuevoLim = (new DateTime($hijo['fecha_limite']))
                        ->modify(($desplaza >= 0 ? '+' : '') . $desplaza . ' days')->format('Y-m-d');
                }
                $pdo->prepare('UPDATE pj_tareas SET fecha_inicio = ?, fecha_limite = ? WHERE id = ?')
                    ->execute([$nuevoIni, $nuevoLim, $hijoId]);
                if (function_exists('pj_audit')) {
                    pj_audit($pid, 'pj_tareas', $hijoId, 'fecha', 'replan',
                        $hijo['fecha_inicio'] . ' → ' . ($hijo['fecha_limite'] ?: '—'),
                        $nuevoIni . ' → ' . ($nuevoLim ?: '—'));
                }
                $movidas++;
                $visto[$hijoId] = true;
                $cola[] = $hijoId; // sus dependientes pueden verse arrastrados
            }
        }
    } catch (Throwable $e) { /* defensivo */ }
    return $movidas;
}

// ═══════════════════════════════════════════════════════════════════════════
// Carga de equipo
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Carga por persona. Filtros: proyecto_id, client_id, desde, hasta, estado.
 * Incluye todos los users core + cualquier asignado que no esté en users.
 * pct_carga se reparte por horas_estimadas asignadas (fallback nº de tareas
 * si nadie tiene horas) y la suma de pct es exactamente 100 (compensación de
 * redondeo en la última persona con peso). Solo proyectos no archivados.
 */
function pj_carga_equipo(PDO $pdo, array $filtros = []): array {
    try {
        $hoy = date('Y-m-d');
        $where = ['p.archivado = 0'];
        $params = [];
        if (!empty($filtros['proyecto_id'])) { $where[] = 't.proyecto_id = ?'; $params[] = (int)$filtros['proyecto_id']; }
        if (!empty($filtros['client_id']))   { $where[] = 'p.client_id = ?';   $params[] = (int)$filtros['client_id']; }
        if (!empty($filtros['desde']))       { $where[] = 't.fecha_limite >= ?'; $params[] = $filtros['desde']; }
        if (!empty($filtros['hasta']))       { $where[] = 't.fecha_limite <= ?'; $params[] = $filtros['hasta']; }
        if (!empty($filtros['estado']))      { $where[] = 't.estado = ?';      $params[] = $filtros['estado']; }
        $sqlWhere = implode(' AND ', $where);

        $st = $pdo->prepare(
            "SELECT t.asignado_user_id, t.estado, t.fecha_limite, t.horas_estimadas
               FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
              WHERE $sqlWhere"
        );
        $st->execute($params);
        $tareas = $st->fetchAll(PDO::FETCH_ASSOC);

        // Horas registradas (mismos filtros de proyecto/cliente; rango sobre h.fecha)
        $hw = ['p.archivado = 0']; $hp = [];
        if (!empty($filtros['proyecto_id'])) { $hw[] = 'h.proyecto_id = ?'; $hp[] = (int)$filtros['proyecto_id']; }
        if (!empty($filtros['client_id']))   { $hw[] = 'p.client_id = ?';   $hp[] = (int)$filtros['client_id']; }
        if (!empty($filtros['desde']))       { $hw[] = 'h.fecha >= ?';      $hp[] = $filtros['desde']; }
        if (!empty($filtros['hasta']))       { $hw[] = 'h.fecha <= ?';      $hp[] = $filtros['hasta']; }
        $st = $pdo->prepare(
            'SELECT h.user_id, COALESCE(SUM(h.horas),0) AS horas
               FROM pj_horas h JOIN pj_proyectos p ON p.id = h.proyecto_id
              WHERE ' . implode(' AND ', $hw) . ' GROUP BY h.user_id'
        );
        $st->execute($hp);
        $horasReg = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $horasReg[(int)$r['user_id']] = (float)$r['horas']; }

        $usuarios = [];
        try {
            foreach ($pdo->query('SELECT id, name FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $u) {
                $usuarios[(int)$u['id']] = (string)$u['name'];
            }
        } catch (Throwable $e) { /* sin tabla users: solo asignados */ }

        $plantilla = [
            'user_id' => 0, 'nombre' => '', 'total' => 0, 'hechas' => 0, 'pendientes' => 0,
            'en_curso' => 0, 'por_hacer' => 0, 'vencidas' => 0,
            'horas_asignadas' => 0.0, 'horas_registradas' => 0.0, 'pct_carga' => 0.0,
        ];
        $out = [];
        foreach ($usuarios as $uid => $nombre) {
            $out[$uid] = ['user_id' => $uid, 'nombre' => $nombre] + $plantilla;
        }
        foreach ($tareas as $t) {
            $uid = (int)($t['asignado_user_id'] ?? 0);
            if ($uid <= 0) { continue; } // sin responsable: no computa carga personal
            if (!isset($out[$uid])) {
                $out[$uid] = ['user_id' => $uid, 'nombre' => 'Usuario #' . $uid] + $plantilla;
            }
            $out[$uid]['total']++;
            if ($t['estado'] === 'hecho') {
                $out[$uid]['hechas']++;
            } else {
                $out[$uid]['pendientes']++;
                if ($t['estado'] === 'en_curso')  { $out[$uid]['en_curso']++; }
                if ($t['estado'] === 'por_hacer') { $out[$uid]['por_hacer']++; }
                if (!empty($t['fecha_limite']) && $t['fecha_limite'] < $hoy) { $out[$uid]['vencidas']++; }
            }
            $out[$uid]['horas_asignadas'] += (float)($t['horas_estimadas'] ?? 0);
        }
        foreach ($horasReg as $uid => $h) {
            if (!isset($out[$uid])) {
                $out[$uid] = ['user_id' => $uid, 'nombre' => 'Usuario #' . $uid] + $plantilla;
            }
            $out[$uid]['horas_registradas'] = $h;
        }

        // Reparto del % de carga (suma exacta 100)
        $totalHoras = 0.0; $totalTareas = 0;
        foreach ($out as $r) { $totalHoras += $r['horas_asignadas']; $totalTareas += $r['total']; }
        $usaHoras = $totalHoras > 0;
        $base = $usaHoras ? $totalHoras : $totalTareas;
        if ($base > 0) {
            $conPeso = [];
            foreach ($out as $uid => $r) {
                $peso = $usaHoras ? $r['horas_asignadas'] : $r['total'];
                if ($peso > 0) { $conPeso[] = $uid; }
                $out[$uid]['pct_carga'] = round($peso / $base * 100, 1);
            }
            if ($conPeso) {
                $ultimo = end($conPeso);
                $suma = 0.0;
                foreach ($conPeso as $uid) { if ($uid !== $ultimo) { $suma += $out[$uid]['pct_carga']; } }
                $out[$ultimo]['pct_carga'] = round(100 - $suma, 1); // compensa el redondeo
            }
        }
        return array_values($out);
    } catch (Throwable $e) { return []; }
}

// ═══════════════════════════════════════════════════════════════════════════
// Salud · baseline · predicción · bloqueos · horas
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Salud del proyecto con motivos: ['salud'=>'verde'|'ambar'|'rojo','motivos'=>[]].
 * Rojo: >3 tareas vencidas, hito vencido sin entregar, desviación de horas
 * >25%, o riesgo abierto nivel>=6 con proyecto en curso.
 * Ámbar: 1-3 vencidas, hito a <=7d con avance <70%, o desviación >10%.
 */
function pj_salud_calcular(PDO $pdo, int $pid): array {
    $res = ['salud' => 'verde', 'motivos' => []];
    try {
        $st = $pdo->prepare('SELECT * FROM pj_proyectos WHERE id = ?');
        $st->execute([$pid]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p) { return $res; }

        $hoy = date('Y-m-d');
        $en7 = (new DateTime('today'))->modify('+7 days')->format('Y-m-d');

        $st = $pdo->prepare("SELECT COUNT(*) FROM pj_tareas WHERE proyecto_id = ? AND estado != 'hecho' AND fecha_limite IS NOT NULL AND fecha_limite < ?");
        $st->execute([$pid, $hoy]);
        $vencidas = (int)$st->fetchColumn();

        $st = $pdo->prepare("SELECT COUNT(*) FROM pj_hitos WHERE proyecto_id = ? AND estado IN ('pendiente','en_curso') AND fecha_objetivo IS NOT NULL AND fecha_objetivo < ?");
        $st->execute([$pid, $hoy]);
        $hitosVencidos = (int)$st->fetchColumn();

        $st = $pdo->prepare("SELECT COUNT(*) FROM pj_hitos WHERE proyecto_id = ? AND estado IN ('pendiente','en_curso') AND fecha_objetivo IS NOT NULL AND fecha_objetivo >= ? AND fecha_objetivo <= ?");
        $st->execute([$pid, $hoy, $en7]);
        $hitosProximos = (int)$st->fetchColumn();

        $st = $pdo->prepare('SELECT COALESCE(SUM(horas),0) FROM pj_horas WHERE proyecto_id = ?');
        $st->execute([$pid]);
        $registradas = (float)$st->fetchColumn();
        $presupuestadas = (float)($p['presupuesto_horas'] ?? 0);
        $desvPct = $presupuestadas > 0 ? ($registradas - $presupuestadas) / $presupuestadas * 100 : 0.0;

        $st = $pdo->prepare("SELECT COUNT(*) FROM pj_riesgos WHERE proyecto_id = ? AND estado = 'abierto' AND nivel >= 6");
        $st->execute([$pid]);
        $riesgosAltos = (int)$st->fetchColumn();

        $avance = pj_avance_proyecto($pdo, $pid);

        $motivos = [];
        $rojo = false;
        if ($vencidas > 3) { $rojo = true; $motivos[] = $vencidas . ' tareas vencidas'; }
        if ($hitosVencidos > 0) { $rojo = true; $motivos[] = $hitosVencidos . ' hito(s) vencido(s) sin entregar'; }
        if ($desvPct > 25) { $rojo = true; $motivos[] = 'Desviación de horas del ' . round($desvPct) . '%'; }
        if ($riesgosAltos > 0 && ($p['fase'] ?? '') === 'en_curso') {
            $rojo = true; $motivos[] = $riesgosAltos . ' riesgo(s) abierto(s) de nivel alto';
        }
        if ($rojo) { return ['salud' => 'rojo', 'motivos' => $motivos]; }

        if ($vencidas >= 1) { $motivos[] = $vencidas . ' tarea(s) vencida(s)'; }
        if ($hitosProximos > 0 && $avance < 70) {
            $motivos[] = 'Hito en ≤7 días con avance del ' . $avance . '%';
        }
        if ($desvPct > 10) { $motivos[] = 'Desviación de horas del ' . round($desvPct) . '%'; }
        if ($motivos) { return ['salud' => 'ambar', 'motivos' => $motivos]; }

        return ['salud' => 'verde', 'motivos' => []];
    } catch (Throwable $e) { return $res; }
}

/**
 * Desviación frente a la baseline activa. Devuelve null si el proyecto no
 * tiene baseline. Estructura: tareas_movidas, dias_desplazamiento_max,
 * fin_plan, fin_actual, detalle:[{id,titulo,limite_plan,limite_actual,dias}].
 */
function pj_desviacion_baseline(PDO $pdo, int $pid): ?array {
    try {
        $st = $pdo->prepare('SELECT baseline_id FROM pj_proyectos WHERE id = ?');
        $st->execute([$pid]);
        $bid = (int)($st->fetchColumn() ?: 0);
        if ($bid <= 0) { return null; }
        $st = $pdo->prepare('SELECT snapshot FROM pj_baselines WHERE id = ?');
        $st->execute([$bid]);
        $raw = $st->fetchColumn();
        if (!$raw) { return null; }
        $snap = json_decode((string)$raw, true);
        if (!is_array($snap)) { return null; }

        $actuales = [];
        $finActual = null;
        $st = $pdo->prepare('SELECT id, titulo, fecha_limite FROM pj_tareas WHERE proyecto_id = ?');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $actuales[(int)$t['id']] = $t;
            if (!empty($t['fecha_limite']) && ($finActual === null || $t['fecha_limite'] > $finActual)) {
                $finActual = $t['fecha_limite'];
            }
        }

        $movidas = 0; $maxDias = 0; $finPlan = null; $detalle = [];
        foreach (($snap['tareas'] ?? []) as $tp) {
            $limPlan = $tp['fecha_limite'] ?? null;
            if ($limPlan && ($finPlan === null || $limPlan > $finPlan)) { $finPlan = $limPlan; }
            $id = (int)($tp['id'] ?? 0);
            if (!$id || !isset($actuales[$id]) || !$limPlan) { continue; }
            $limAct = $actuales[$id]['fecha_limite'] ?? null;
            if (!$limAct || $limAct === $limPlan) { continue; }
            $dias = pj_plan_dias($limPlan, $limAct);
            $movidas++;
            if ($dias > $maxDias) { $maxDias = $dias; }
            $detalle[] = [
                'id' => $id,
                'titulo' => (string)($tp['titulo'] ?? $actuales[$id]['titulo']),
                'limite_plan' => $limPlan,
                'limite_actual' => $limAct,
                'dias' => $dias,
            ];
        }
        usort($detalle, fn($a, $b) => $b['dias'] <=> $a['dias']);
        return [
            'tareas_movidas' => $movidas,
            'dias_desplazamiento_max' => $maxDias,
            'fin_plan' => $finPlan,
            'fin_actual' => $finActual,
            'detalle' => $detalle,
        ];
    } catch (Throwable $e) { return null; }
}

/**
 * Predicción de fin por ritmo real: avance / semanas transcurridas desde
 * fecha_inicio (mínimo media semana). Devuelve null si no hay datos
 * suficientes (sin fecha_inicio o avance 0).
 */
function pj_prediccion_fin(PDO $pdo, int $pid): ?array {
    try {
        $st = $pdo->prepare('SELECT fecha_inicio, fecha_fin FROM pj_proyectos WHERE id = ?');
        $st->execute([$pid]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p || empty($p['fecha_inicio'])) { return null; }
        $avance = pj_avance_proyecto($pdo, $pid);
        if ($avance <= 0) { return null; }

        $dias = pj_plan_dias($p['fecha_inicio'], date('Y-m-d'));
        $semanas = max(0.5, $dias / 7);
        $ritmo = $avance / $semanas;                 // puntos de avance por semana
        if ($ritmo <= 0) { return null; }
        $restantes = max(0, (100 - $avance) / $ritmo);
        $fecha = (new DateTime('today'))->modify('+' . (int)ceil($restantes * 7) . ' days')->format('Y-m-d');
        $vsObjetivo = null;
        if (!empty($p['fecha_fin'])) {
            $vsObjetivo = pj_plan_dias($p['fecha_fin'], $fecha); // >0 = acaba más tarde de lo previsto
        }
        return [
            'fecha_estimada' => $fecha,
            'semanas_restantes' => round($restantes, 1),
            'ritmo_semanal' => round($ritmo, 1),
            'vs_objetivo_dias' => $vsObjetivo,
        ];
    } catch (Throwable $e) { return null; }
}

/**
 * Tareas NO hechas que bloquean a >=1 dependiente pendiente.
 * [['id','titulo','bloquea','vencida','asignado']] orden por bloqueadas desc.
 */
function pj_bloqueos(PDO $pdo, int $pid): array {
    try {
        $hoy = date('Y-m-d');
        $st = $pdo->prepare(
            "SELECT t.id, t.titulo, t.fecha_limite, t.asignado_user_id, COUNT(d.id) AS bloquea
               FROM pj_tareas t
               JOIN pj_dependencias d ON d.depende_de_id = t.id
               JOIN pj_tareas t2 ON t2.id = d.tarea_id AND t2.estado != 'hecho'
              WHERE t.proyecto_id = ? AND t.estado != 'hecho'
              GROUP BY t.id, t.titulo, t.fecha_limite, t.asignado_user_id
              ORDER BY bloquea DESC, t.fecha_limite ASC"
        );
        $st->execute([$pid]);
        $nombres = [];
        try {
            foreach ($pdo->query('SELECT id, name FROM users')->fetchAll(PDO::FETCH_ASSOC) as $u) {
                $nombres[(int)$u['id']] = (string)$u['name'];
            }
        } catch (Throwable $e) {}
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $uid = (int)($r['asignado_user_id'] ?? 0);
            $out[] = [
                'id' => (int)$r['id'],
                'titulo' => (string)$r['titulo'],
                'bloquea' => (int)$r['bloquea'],
                'vencida' => !empty($r['fecha_limite']) && $r['fecha_limite'] < $hoy,
                'asignado' => $uid > 0 ? ($nombres[$uid] ?? ('Usuario #' . $uid)) : null,
            ];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

/**
 * Resumen de horas del proyecto: registradas, presupuestadas, desviación % y
 * desglose por usuario y por tarea.
 */
function pj_horas_resumen(PDO $pdo, int $pid): array {
    $res = ['registradas' => 0.0, 'presupuestadas' => 0.0, 'desviacion_pct' => 0.0, 'por_usuario' => [], 'por_tarea' => []];
    try {
        $st = $pdo->prepare('SELECT presupuesto_horas FROM pj_proyectos WHERE id = ?');
        $st->execute([$pid]);
        $res['presupuestadas'] = (float)($st->fetchColumn() ?: 0);

        $st = $pdo->prepare('SELECT COALESCE(SUM(horas),0) FROM pj_horas WHERE proyecto_id = ?');
        $st->execute([$pid]);
        $res['registradas'] = (float)$st->fetchColumn();
        if ($res['presupuestadas'] > 0) {
            $res['desviacion_pct'] = round(($res['registradas'] - $res['presupuestadas']) / $res['presupuestadas'] * 100, 1);
        }

        $nombres = [];
        try {
            foreach ($pdo->query('SELECT id, name FROM users')->fetchAll(PDO::FETCH_ASSOC) as $u) {
                $nombres[(int)$u['id']] = (string)$u['name'];
            }
        } catch (Throwable $e) {}

        $st = $pdo->prepare('SELECT user_id, COALESCE(SUM(horas),0) AS horas FROM pj_horas WHERE proyecto_id = ? GROUP BY user_id ORDER BY horas DESC');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $uid = (int)$r['user_id'];
            $res['por_usuario'][] = [
                'user_id' => $uid,
                'nombre' => $nombres[$uid] ?? ('Usuario #' . $uid),
                'horas' => (float)$r['horas'],
            ];
        }

        $st = $pdo->prepare(
            'SELECT h.tarea_id, t.titulo, COALESCE(SUM(h.horas),0) AS horas, MAX(COALESCE(t.horas_estimadas,0)) AS estimadas
               FROM pj_horas h LEFT JOIN pj_tareas t ON t.id = h.tarea_id
              WHERE h.proyecto_id = ?
              GROUP BY h.tarea_id, t.titulo ORDER BY horas DESC'
        );
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $res['por_tarea'][] = [
                'tarea_id' => $r['tarea_id'] !== null ? (int)$r['tarea_id'] : null,
                'titulo' => $r['titulo'] !== null ? (string)$r['titulo'] : 'Sin tarea',
                'horas' => (float)$r['horas'],
                'estimadas' => (float)$r['estimadas'],
            ];
        }
    } catch (Throwable $e) {}
    return $res;
}

// ═══════════════════════════════════════════════════════════════════════════
// Plantillas · baseline
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Aplica una plantilla (id de pj_plantillas o estructura array ya decodificada)
 * a un proyecto: crea iniciativas, listas, tareas, subtareas, dependencias e
 * hitos con fechas repartidas en días laborables desde $fechaInicio.
 * Devuelve ['tareas'=>n,'hitos'=>n,'iniciativas'=>n].
 */
function pj_plantilla_aplicar(PDO $pdo, int $proyectoId, $plantilla, string $fechaInicio): array {
    $res = ['tareas' => 0, 'hitos' => 0, 'iniciativas' => 0];
    try {
        $est = null;
        if (is_array($plantilla)) {
            $est = $plantilla;
        } elseif (is_numeric($plantilla)) {
            $st = $pdo->prepare('SELECT estructura FROM pj_plantillas WHERE id = ?');
            $st->execute([(int)$plantilla]);
            $raw = $st->fetchColumn();
            if ($raw) { $est = json_decode((string)$raw, true); }
        }
        if (!is_array($est)) { return $res; }
        if ($fechaInicio === '') { $fechaInicio = date('Y-m-d'); }

        $idxMap = [];   // índice global de tarea principal → id real
        $pendDeps = []; // [tarea_id, idx destino]
        $gi = 0;

        foreach (($est['iniciativas'] ?? []) as $io => $ini) {
            $stI = $pdo->prepare('INSERT INTO pj_iniciativas (proyecto_id, nombre, color, orden) VALUES (?,?,?,?)');
            $stI->execute([
                $proyectoId,
                (string)($ini['nombre'] ?? ('Iniciativa ' . ($io + 1))),
                (string)($ini['color'] ?? 'indigo'),
                (int)$io,
            ]);
            $iniId = (int)$pdo->lastInsertId();
            $res['iniciativas']++;
            $iniMin = null; $iniMax = null;

            foreach (($ini['listas'] ?? []) as $lo => $lst) {
                $stL = $pdo->prepare('INSERT INTO pj_listas (proyecto_id, iniciativa_id, nombre, orden) VALUES (?,?,?,?)');
                $stL->execute([$proyectoId, $iniId, (string)($lst['nombre'] ?? ('Lista ' . ($lo + 1))), (int)$lo]);
                $listaId = (int)$pdo->lastInsertId();

                foreach (($lst['tareas'] ?? []) as $to => $t) {
                    $off = max(0, (int)($t['offset_dias'] ?? 0));
                    $dur = max(1, (int)($t['duracion_dias'] ?? 1));
                    $fIni = pj_plan_add_laborables($fechaInicio, $off);
                    $fLim = pj_plan_add_laborables($fechaInicio, $off + $dur - 1);
                    $stT = $pdo->prepare(
                        'INSERT INTO pj_tareas (proyecto_id, iniciativa_id, lista_id, titulo, horas_estimadas, fecha_inicio, fecha_limite, orden)
                         VALUES (?,?,?,?,?,?,?,?)'
                    );
                    $stT->execute([
                        $proyectoId, $iniId, $listaId,
                        (string)($t['titulo'] ?? ('Tarea ' . ($gi + 1))),
                        isset($t['horas']) ? (float)$t['horas'] : null,
                        $fIni, $fLim, (int)$to,
                    ]);
                    $tareaId = (int)$pdo->lastInsertId();
                    $idxMap[$gi] = $tareaId;
                    if (isset($t['depende_de'])) {
                        foreach ((array)$t['depende_de'] as $dix) {
                            $pendDeps[] = [$tareaId, (int)$dix];
                        }
                    }
                    $gi++;
                    $res['tareas']++;
                    if ($iniMin === null || $fIni < $iniMin) { $iniMin = $fIni; }
                    if ($iniMax === null || $fLim > $iniMax) { $iniMax = $fLim; }

                    foreach (($t['subtareas'] ?? []) as $so => $sub) {
                        $titulo = is_array($sub) ? (string)($sub['titulo'] ?? '') : (string)$sub;
                        if ($titulo === '') { continue; }
                        $stS = $pdo->prepare(
                            'INSERT INTO pj_tareas (proyecto_id, iniciativa_id, lista_id, parent_id, titulo, horas_estimadas, fecha_inicio, fecha_limite, orden)
                             VALUES (?,?,?,?,?,?,?,?,?)'
                        );
                        $stS->execute([
                            $proyectoId, $iniId, $listaId, $tareaId, $titulo,
                            is_array($sub) && isset($sub['horas']) ? (float)$sub['horas'] : null,
                            $fIni, $fLim, (int)$so,
                        ]);
                        $res['tareas']++;
                    }
                }
            }
            if ($iniMin !== null) {
                $pdo->prepare('UPDATE pj_iniciativas SET fecha_inicio = ?, fecha_fin = ? WHERE id = ?')
                    ->execute([$iniMin, $iniMax, $iniId]);
            }
        }

        foreach ($pendDeps as [$tareaId, $dix]) {
            if (!isset($idxMap[$dix]) || $idxMap[$dix] === $tareaId) { continue; }
            try {
                $pdo->prepare('INSERT INTO pj_dependencias (proyecto_id, tarea_id, depende_de_id) VALUES (?,?,?)')
                    ->execute([$proyectoId, $tareaId, $idxMap[$dix]]);
            } catch (Throwable $e) { /* duplicada: ignorar */ }
        }

        foreach (($est['hitos'] ?? []) as $h) {
            $nombre = (string)($h['nombre'] ?? '');
            if ($nombre === '') { continue; }
            $pdo->prepare('INSERT INTO pj_hitos (proyecto_id, nombre, tipo, fecha_objetivo) VALUES (?,?,?,?)')
                ->execute([
                    $proyectoId, $nombre,
                    in_array(($h['tipo'] ?? 'hito'), ['hito', 'entrega'], true) ? $h['tipo'] : 'hito',
                    pj_plan_add_laborables($fechaInicio, max(0, (int)($h['offset_dias'] ?? 0))),
                ]);
            $res['hitos']++;
        }
    } catch (Throwable $e) { /* defensivo */ }
    return $res;
}

/**
 * Inverso de pj_plantilla_aplicar: serializa un proyecto real a estructura de
 * plantilla SIN fechas concretas (offsets laborables relativos a la fecha de
 * inicio del proyecto). Las tareas sin lista/iniciativa caen en "General".
 */
function pj_proyecto_a_estructura(PDO $pdo, int $pid): array {
    $est = ['iniciativas' => [], 'hitos' => []];
    try {
        $st = $pdo->prepare('SELECT fecha_inicio FROM pj_proyectos WHERE id = ?');
        $st->execute([$pid]);
        $base = (string)($st->fetchColumn() ?: '');
        if ($base === '') {
            $st = $pdo->prepare('SELECT MIN(fecha_inicio) FROM pj_tareas WHERE proyecto_id = ? AND fecha_inicio IS NOT NULL');
            $st->execute([$pid]);
            $base = (string)($st->fetchColumn() ?: date('Y-m-d'));
        }

        $st = $pdo->prepare('SELECT * FROM pj_iniciativas WHERE proyecto_id = ? ORDER BY orden, id');
        $st->execute([$pid]);
        $iniciativas = $st->fetchAll(PDO::FETCH_ASSOC);

        $st = $pdo->prepare('SELECT * FROM pj_listas WHERE proyecto_id = ? ORDER BY orden, id');
        $st->execute([$pid]);
        $listasPorIni = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $listasPorIni[(int)($l['iniciativa_id'] ?? 0)][] = $l;
        }

        $st = $pdo->prepare('SELECT * FROM pj_tareas WHERE proyecto_id = ? AND parent_id IS NULL ORDER BY orden, id');
        $st->execute([$pid]);
        $tareasPorLista = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $tareasPorLista[(int)($t['lista_id'] ?? 0)][] = $t;
        }

        $st = $pdo->prepare('SELECT * FROM pj_tareas WHERE proyecto_id = ? AND parent_id IS NOT NULL ORDER BY orden, id');
        $st->execute([$pid]);
        $subsPorPadre = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $subsPorPadre[(int)$s['parent_id']][] = $s;
        }

        $st = $pdo->prepare('SELECT tarea_id, depende_de_id FROM pj_dependencias WHERE proyecto_id = ?');
        $st->execute([$pid]);
        $depsPorTarea = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $depsPorTarea[(int)$d['tarea_id']][] = (int)$d['depende_de_id'];
        }

        // Primera pasada: construir estructura y mapa id→índice global
        $idToIdx = []; $gi = 0;
        $refs = []; // referencias [iIdx, lIdx, tIdx, tarea_id] para segunda pasada

        $serieIni = $iniciativas;
        if (isset($listasPorIni[0]) || isset($tareasPorLista[0])) {
            $serieIni[] = ['id' => 0, 'nombre' => 'General', 'color' => 'slate']; // huérfanas
        }
        foreach ($serieIni as $ini) {
            $iniId = (int)($ini['id'] ?? 0);
            $bloque = ['nombre' => (string)$ini['nombre'], 'color' => (string)($ini['color'] ?? 'slate'), 'listas' => []];
            $listas = $listasPorIni[$iniId] ?? [];
            if ($iniId === 0 && isset($tareasPorLista[0])) {
                $listas[] = ['id' => 0, 'nombre' => 'General']; // tareas sin lista
            }
            foreach ($listas as $l) {
                $listaId = (int)($l['id'] ?? 0);
                $bloqueL = ['nombre' => (string)$l['nombre'], 'tareas' => []];
                foreach (($tareasPorLista[$listaId] ?? []) as $t) {
                    $off = !empty($t['fecha_inicio']) ? pj_plan_diff_laborables($base, $t['fecha_inicio']) : 0;
                    $dur = 1;
                    if (!empty($t['fecha_inicio']) && !empty($t['fecha_limite'])) {
                        $dur = max(1, pj_plan_diff_laborables($t['fecha_inicio'], $t['fecha_limite']) + 1);
                    }
                    $item = [
                        'titulo' => (string)$t['titulo'],
                        'horas' => $t['horas_estimadas'] !== null ? (float)$t['horas_estimadas'] : null,
                        'offset_dias' => $off,
                        'duracion_dias' => $dur,
                    ];
                    $subs = [];
                    foreach (($subsPorPadre[(int)$t['id']] ?? []) as $s) {
                        $subs[] = [
                            'titulo' => (string)$s['titulo'],
                            'horas' => $s['horas_estimadas'] !== null ? (float)$s['horas_estimadas'] : null,
                        ];
                    }
                    if ($subs) { $item['subtareas'] = $subs; }
                    $idToIdx[(int)$t['id']] = $gi;
                    $refs[] = [count($est['iniciativas']), count($bloque['listas']), count($bloqueL['tareas']), (int)$t['id']];
                    $bloqueL['tareas'][] = $item;
                    $gi++;
                }
                $bloque['listas'][] = $bloqueL;
            }
            $est['iniciativas'][] = $bloque;
        }

        // Segunda pasada: dependencias por índice (solo tareas serializadas)
        foreach ($refs as [$iIdx, $lIdx, $tIdx, $tid]) {
            $idxs = [];
            foreach (($depsPorTarea[$tid] ?? []) as $depId) {
                if (isset($idToIdx[$depId])) { $idxs[] = $idToIdx[$depId]; }
            }
            if ($idxs) {
                $est['iniciativas'][$iIdx]['listas'][$lIdx]['tareas'][$tIdx]['depende_de'] =
                    count($idxs) === 1 ? $idxs[0] : $idxs;
            }
        }

        $st = $pdo->prepare('SELECT nombre, tipo, fecha_objetivo FROM pj_hitos WHERE proyecto_id = ? ORDER BY fecha_objetivo, id');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $h) {
            $est['hitos'][] = [
                'nombre' => (string)$h['nombre'],
                'tipo' => (string)$h['tipo'],
                'offset_dias' => !empty($h['fecha_objetivo']) ? pj_plan_diff_laborables($base, $h['fecha_objetivo']) : 0,
            ];
        }
    } catch (Throwable $e) {}
    return $est;
}

/**
 * Construye el snapshot de baseline (array; el llamante lo json_encode-a):
 * tareas [{id,titulo,fecha_inicio,fecha_limite,horas_estimadas}] +
 * hitos [{id,nombre,fecha_objetivo}].
 */
function pj_baseline_snapshot(PDO $pdo, int $pid): array {
    $snap = ['tareas' => [], 'hitos' => []];
    try {
        $st = $pdo->prepare('SELECT id, titulo, fecha_inicio, fecha_limite, horas_estimadas FROM pj_tareas WHERE proyecto_id = ? ORDER BY id');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $snap['tareas'][] = [
                'id' => (int)$t['id'],
                'titulo' => (string)$t['titulo'],
                'fecha_inicio' => $t['fecha_inicio'],
                'fecha_limite' => $t['fecha_limite'],
                'horas_estimadas' => $t['horas_estimadas'] !== null ? (float)$t['horas_estimadas'] : null,
            ];
        }
        $st = $pdo->prepare('SELECT id, nombre, fecha_objetivo FROM pj_hitos WHERE proyecto_id = ? ORDER BY id');
        $st->execute([$pid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $h) {
            $snap['hitos'][] = [
                'id' => (int)$h['id'],
                'nombre' => (string)$h['nombre'],
                'fecha_objetivo' => $h['fecha_objetivo'],
            ];
        }
    } catch (Throwable $e) {}
    return $snap;
}
