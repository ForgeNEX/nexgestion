<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/panel_helpers.php
// Utilidades del Panel General: franja de cabecera (migas + estado de la
// BD Playoff + buscador), iconos extra y fechas en castellano. Prefijo propio swim_pg_.

declare(strict_types=1);

if (!function_exists('swim_pg_icon')) {
    /** Iconos que no están en el kit; el resto se delega en swim_icon(). */
    function swim_pg_icon(string $name, string $class = 'swim-ico'): string
    {
        static $extra = [
            'network' => '<rect x="9" y="2" width="6" height="6" rx="1"/><rect x="2" y="16" width="6" height="6" rx="1"/><rect x="16" y="16" width="6" height="6" rx="1"/><path d="M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3M12 12V8"/>',
            'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
            'swap' => '<path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/>',
            'user-x' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m17 8 5 5M22 8l-5 5"/>',
            'user-clock' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><circle cx="18" cy="16" r="4"/><path d="M18 14.5V16l1 1"/>',
            'login' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5M15 12H3"/>',
            'folder' => '<path d="M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.93a2 2 0 0 1-1.66-.9l-.82-1.2A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13c0 1.1.9 2 2 2Z"/>',
            'arrow-down' => '<path d="M12 5v14M19 12l-7 7-7-7"/>',
            'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
            'circle' => '<circle cx="12" cy="12" r="6" fill="currentColor" stroke="none"/>',
            'file-sheet' => '<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><path d="M14 2v6h6M8 13h8M8 17h8M12 11v8"/>',
        ];
        if (!isset($extra[$name])) {
            return swim_icon($name, $class);
        }
        return '<svg class="' . s($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $extra[$name] . '</svg>';
    }
}

if (!function_exists('swim_pg_long_date')) {
    /** "viernes, 25 de septiembre de 2026" */
    function swim_pg_long_date(string $date): string
    {
        $ts = strtotime($date);
        if ($ts === false) {
            return $date;
        }
        $days = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $months = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return $days[(int) date('w', $ts)] . ', ' . (int) date('j', $ts) . ' de ' . $months[(int) date('n', $ts)] . ' de ' . date('Y', $ts);
    }
}

if (!function_exists('swim_pg_short_date')) {
    /** "vie 25/09" */
    function swim_pg_short_date(string $date): string
    {
        $ts = strtotime($date);
        if ($ts === false) {
            return $date;
        }
        $days = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
        return $days[(int) date('w', $ts)] . ' ' . date('d/m', $ts);
    }
}

if (!function_exists('swim_pg_datetime_label')) {
    /** "25/09/2026 18:40" */
    function swim_pg_datetime_label(?string $value): string
    {
        $ts = $value ? strtotime($value) : false;
        return $ts ? date('d/m/Y H:i', $ts) : '';
    }
}

if (!function_exists('swim_pg_last_sync')) {
    /** Última sincronización aplicada con Playoff (o null). */
    function swim_pg_last_sync(PDO $pdo): ?array
    {
        try {
            $row = $pdo->query("SELECT id, period_id, file_name, altas, bajas, cambios, iguales, errores, applied_at, created_at FROM mod_swim_playoff_imports WHERE status = 'aplicado' ORDER BY applied_at DESC, id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_pg_last_sync: ' . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('swim_pg_strip_css')) {
    /** Estilos de la franja de cabecera, acotados al selector de la vista. */
    function swim_pg_strip_css(string $scope): string
    {
        $s = $scope;
        return <<<CSS
{$s} .swim-pg-strip{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;background:var(--sw-card);border-bottom:1px solid var(--sw-n-200);box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 5%,transparent);padding:14px 24px;margin:-16px -16px 0;border-radius:16px 16px 0 0;position:relative;z-index:2}
{$s} .swim-pg-crumbs{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:500;color:var(--sw-n-500);min-width:0}
{$s} .swim-pg-crumbs a{color:var(--sw-a-600);font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:4px}
{$s} .swim-pg-crumbs a:hover{text-decoration:underline}
{$s} .swim-pg-crumbs strong{color:var(--sw-n-800);font-weight:700}
{$s} .swim-pg-tools{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
{$s} .swim-pg-sync{display:inline-flex;align-items:center;gap:8px;background:var(--sw-n-100);border:1px solid var(--sw-n-300);color:var(--sw-n-700);padding:6px 12px;border-radius:12px;font-size:12px;font-weight:600;cursor:pointer;text-decoration:none;transition:background .15s;line-height:1.2;font-family:inherit}
{$s} .swim-pg-sync:hover{background:var(--sw-n-200)}
{$s} .swim-pg-sync strong{color:var(--sw-n-900)}
{$s} .swim-pg-sync small{font-size:10px;color:var(--sw-n-500);font-weight:600}
{$s} .swim-pg-sync .swim-ico{color:var(--sw-a-600);width:13px;height:13px}
{$s} .swim-pg-ping{position:relative;display:inline-flex;width:10px;height:10px;flex:none}
{$s} .swim-pg-ping::before{content:"";position:absolute;inset:0;border-radius:999px;background:var(--sw-g-400);opacity:.75;animation:swimPgPing 1s cubic-bezier(0,0,.2,1) infinite}
{$s} .swim-pg-ping::after{content:"";position:relative;display:inline-flex;width:10px;height:10px;border-radius:999px;background:var(--sw-g-500)}
{$s} .swim-pg-sync.is-warn{background:var(--sw-y-50);border-color:var(--sw-y-200);color:var(--sw-y-700)}
{$s} .swim-pg-sync.is-warn strong{color:var(--sw-y-600)}
{$s} .swim-pg-sync.is-warn .swim-pg-ping::before{background:var(--sw-y-300)}
{$s} .swim-pg-sync.is-warn .swim-pg-ping::after{background:var(--sw-y-400)}
{$s} .swim-pg-search{position:relative;width:224px}
{$s} .swim-pg-search .swim-ico{position:absolute;left:10px;top:50%;transform:translateY(-50%);width:13px;height:13px;color:var(--sw-n-400);pointer-events:none}
{$s} .swim-pg-search input.swim-pg-q{width:100%;height:30px;padding:0 12px 0 30px;font-size:12px;border-radius:12px;background:var(--sw-n-100);border:1px solid var(--sw-n-200);color:var(--sw-n-800);outline:none;transition:all .15s;font-family:inherit}
{$s} .swim-pg-search input.swim-pg-q:focus{background:var(--sw-card);box-shadow:0 0 0 2px color-mix(in srgb,var(--sw-a-500) 50%,transparent)}
{$s} .swim-pg-notice{display:inline-flex;align-items:center;gap:6px;background:var(--sw-y-400);color:var(--sw-n-900);border:0;border-radius:12px;padding:7px 12px;font-size:12px;font-weight:700;cursor:pointer;font-family:inherit}
{$s} .swim-pg-notice:hover{background:var(--sw-y-500)}
{$s} .swim-pg-notice .swim-ico{width:13px;height:13px}
@keyframes swimPgPing{75%,100%{transform:scale(2);opacity:0}}
CSS . "\n" . swim_pg_bell_css($s) . "\n" . <<<CSS
@media (max-width:720px){{$s} .swim-pg-strip{margin:-10px -10px 0;padding:12px 14px;border-radius:0}{$s} .swim-pg-search{width:100%}{$s} .swim-pg-tools{width:100%}}
CSS;
    }
}

if (!function_exists('swim_pg_strip')) {
    /**
     * Franja de cabecera: migas «Inicio / $crumb», botón de estado de la BD Playoff, aviso de
     * ausencia (solo en el panel), campana de alertas (swim_pg_bell(), opcional) y buscador de
     * alumnos que lleva al Horario curso con ?q=.
     */
    function swim_pg_strip(string $crumb, ?array $lastSync, bool $inPanel, bool $canEdit, string $bellHtml = ''): string
    {
        $panelUrl = swim_view_url('natacion_coordinacion');
        $syncLabel = $lastSync ? 'Sincronizado' : 'Sin sincronizar';
        $syncWhen = $lastSync ? swim_pg_datetime_label((string) ($lastSync['applied_at'] ?? '')) : '';
        $syncInner = '<span class="swim-pg-ping"></span>' . swim_icon('database') . '<span>DB: <strong>' . s($syncLabel) . '</strong>'
            . ($syncWhen !== '' ? ' <small>· ' . s($syncWhen) . '</small>' : '') . '</span>';
        $syncClass = 'swim-pg-sync' . ($lastSync ? '' : ' is-warn');
        $title = $lastSync ? ('Última sincronización aplicada: ' . $syncWhen . ' (' . (string) $lastSync['file_name'] . ')') : 'Todavía no se ha aplicado ninguna sincronización con la DB';
        if ($inPanel) {
            $sync = '<button type="button" class="' . $syncClass . '" data-swim-open="pg-sync" title="' . s($title) . '">' . $syncInner . '</button>';
        } else {
            $sync = '<a class="' . $syncClass . '" ' . swim_nav_attrs(swim_view_url('natacion_coordinacion', ['sync' => 1])) . ' title="' . s($title) . '">' . $syncInner . '</a>';
        }
        $notice = $inPanel && $canEdit ? '<button type="button" class="swim-pg-notice" data-swim-open="pg-notice">' . swim_pg_icon('user-x') . 'Avisar ausencia</button>' : '';
        $search = '<form hx-boost="false" class="swim-pg-search" data-pg-search role="search">' . swim_icon('search')
            . '<input type="search" name="q" class="swim-pg-q" placeholder="Buscar alumnos, franjas, cribado..." aria-label="Buscar alumnos" autocomplete="off"></form>';
        return '<div class="swim-pg-strip swim-noprint">'
            . '<nav class="swim-pg-crumbs" aria-label="Migas"><a ' . swim_nav_attrs($panelUrl) . '>' . swim_icon('home', 'swim-ico swim-ico--sm') . ' Inicio</a><span>/</span><strong>' . s($crumb) . '</strong></nav>'
            . '<div class="swim-pg-tools">' . $sync . $notice . $bellHtml . $search . '</div></div>';
    }
}

if (!function_exists('swim_pg_strip_js')) {
    /** JS del buscador de la franja (se incrusta dentro del script de la vista; usa la variable root). */
    function swim_pg_strip_js(): string
    {
        return "var pgSearch = root.querySelector('[data-pg-search]');\n"
            . "if (pgSearch) { pgSearch.addEventListener('submit', function (e) { e.preventDefault(); var q = (pgSearch.querySelector('input[name=q]').value || '').trim(); SwimUI.go('router.php?view=natacion_horario_curso' + (q ? '&q=' + encodeURIComponent(q) : '')); }); }\n";
    }
}

/* ───────────────────── 2.3.0: ocupación común, gráficos, campana y diagnóstico ───────────────────── */

if (!function_exists('swim_pg_occupancy')) {
    /**
     * Ocupación del curso: capacidad de las franjas CON alumnos del horario curso de la semana de
     * referencia del periodo, plazas ocupadas y libres. Es el cálculo común del KPI «Plazas
     * disponibles» del Panel y de la barra «Ocupación General del Curso» de Gestión del Curso.
     * @return array{capacity:int,occupied:int,free:int,classes:int,pct_occupied:int,pct_free:int}
     */
    function swim_pg_occupancy(PDO $pdo, ?array $period): array
    {
        $out = ['capacity' => 0, 'occupied' => 0, 'free' => 0, 'classes' => 0, 'pct_occupied' => 0, 'pct_free' => 0];
        if (!$period) {
            return $out;
        }
        try {
            $refDate = swim_reference_date($period);
            foreach ($period['weekdays_list'] as $d) {
                foreach (swim_course_day($pdo, $period, $d, $refDate) as $col) {
                    foreach ($col['slots'] as $slot) {
                        if ($slot['student_ids'] !== []) {
                            $out['capacity'] += (int) $slot['capacity'];
                            $out['occupied'] += count($slot['student_ids']);
                            $out['classes']++;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_pg_occupancy: ' . $e->getMessage());
        }
        $out['free'] = max(0, $out['capacity'] - $out['occupied']);
        if ($out['capacity'] > 0) {
            $out['pct_occupied'] = (int) round(min($out['occupied'], $out['capacity']) * 100 / $out['capacity']);
            $out['pct_free'] = 100 - $out['pct_occupied'];
        }
        return $out;
    }
}

if (!function_exists('swim_pg_growth')) {
    /**
     * Altas y bajas por mes (últimos $months meses, el actual incluido).
     * Altas = inscripciones (mod_swim_period_students.created_at). Bajas = inscripciones pasadas a
     * 'baja' o alumnos con is_active = 0, por updated_at (un alumno cuenta una vez por mes).
     * @return list<array{month:string,label:string,altas:int,bajas:int}>
     */
    function swim_pg_growth(PDO $pdo, string $today, int $months = 6): array
    {
        $names = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $first = date('Y-m-01', (int) strtotime(date('Y-m-01', (int) strtotime($today)) . ' -' . ($months - 1) . ' months'));
        $end = date('Y-m-d', (int) strtotime(date('Y-m-01', (int) strtotime($today)) . ' +1 month')) ;
        $rows = [];
        for ($i = 0; $i < $months; $i++) {
            $ts = (int) strtotime($first . ' +' . $i . ' months');
            $rows[date('Y-m', $ts)] = ['month' => date('Y-m', $ts), 'label' => $names[(int) date('n', $ts)], 'altas' => 0, 'bajas' => 0];
        }
        try {
            $st = $pdo->prepare('SELECT created_at FROM mod_swim_period_students WHERE created_at >= :f AND created_at < :t');
            $st->execute([':f' => $first, ':t' => $end]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) ?: [] as $at) {
                $m = substr((string) $at, 0, 7);
                if (isset($rows[$m])) {
                    $rows[$m]['altas']++;
                }
            }
            $bajas = [];
            $st = $pdo->prepare("SELECT student_id, updated_at FROM mod_swim_period_students WHERE status = 'baja' AND updated_at >= :f AND updated_at < :t");
            $st->execute([':f' => $first, ':t' => $end]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $bajas[substr((string) $r['updated_at'], 0, 7)][(int) $r['student_id']] = true;
            }
            $st = $pdo->prepare('SELECT id, updated_at FROM mod_swim_students WHERE is_active = 0 AND updated_at >= :f AND updated_at < :t');
            $st->execute([':f' => $first, ':t' => $end]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $bajas[substr((string) $r['updated_at'], 0, 7)][(int) $r['id']] = true;
            }
            foreach ($bajas as $m => $ids) {
                if (isset($rows[$m])) {
                    $rows[$m]['bajas'] = count($ids);
                }
            }
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_pg_growth: ' . $e->getMessage());
        }
        return array_values($rows);
    }
}

if (!function_exists('swim_pg_weekly_attendance')) {
    /**
     * Asistencias registradas por semana (lunes a domingo), últimas $weeks semanas con la actual:
     * marcas 'presente' y 'retraso' (el alumno vino) del horario de uso diario, habituales y extra.
     * @return list<array{week:string,label:string,count:int}>
     */
    function swim_pg_weekly_attendance(PDO $pdo, string $today, int $weeks = 8): array
    {
        $monday = swim_week_start($today);
        $first = date('Y-m-d', (int) strtotime($monday . ' -' . ($weeks - 1) . ' weeks'));
        $rows = [];
        for ($i = 0; $i < $weeks; $i++) {
            $w = date('Y-m-d', (int) strtotime($first . ' +' . $i . ' weeks'));
            $rows[$w] = ['week' => $w, 'label' => date('d/m', (int) strtotime($w)), 'count' => 0];
        }
        try {
            $st = $pdo->prepare("SELECT mark_date, COUNT(*) AS n FROM mod_swim_daily_marks WHERE status IN ('presente','retraso') AND mark_date >= :f AND mark_date <= :t GROUP BY mark_date");
            $st->execute([':f' => $first, ':t' => $today]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $w = swim_week_start((string) $r['mark_date']);
                if (isset($rows[$w])) {
                    $rows[$w]['count'] += (int) $r['n'];
                }
            }
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_pg_weekly_attendance: ' . $e->getMessage());
        }
        return array_values($rows);
    }
}

if (!function_exists('swim_pg_bars_svg')) {
    /**
     * Gráfico de barras en SVG en línea (sin librerías). $series = [['key'=>..,'label'=>..,'color'=>..], …];
     * $points = [['label'=>..,'<key>'=>int, …], …]. Barras agrupadas con 2px de separación, extremos
     * redondeados apoyados en la base, rejilla discreta y un <title> por barra para el tooltip.
     */
    function swim_pg_bars_svg(array $points, array $series, string $ariaLabel): string
    {
        $w = 480;
        $h = 200;
        $padL = 28;
        $padR = 8;
        $padT = 16;
        $padB = 26;
        $max = 0;
        foreach ($points as $p) {
            foreach ($series as $s) {
                $max = max($max, (int) ($p[$s['key']] ?? 0));
            }
        }
        $step = $max <= 5 ? 1 : ($max <= 10 ? 2 : (int) (ceil($max / 4 / 5) * 5));
        $top = max($step, (int) (ceil($max / $step) * $step));
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;
        $n = max(1, count($points));
        $groupW = $plotW / $n;
        $ns = max(1, count($series));
        $barW = min(28, ($groupW * 0.62 - 2 * ($ns - 1)) / $ns);
        $svg = '<svg class="swim-pg-chart__svg" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . s($ariaLabel) . '">';
        for ($v = 0; $v <= $top; $v += $step) {
            $y = $padT + $plotH - ($v / $top) * $plotH;
            $svg .= '<line x1="' . $padL . '" x2="' . ($w - $padR) . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '" class="swim-pg-chart__grid"/>';
            $svg .= '<text x="' . ($padL - 6) . '" y="' . round($y + 3, 1) . '" text-anchor="end" class="swim-pg-chart__tick">' . $v . '</text>';
        }
        foreach (array_values($points) as $i => $p) {
            $gx = $padL + $i * $groupW + ($groupW - ($barW * $ns + 2 * ($ns - 1))) / 2;
            foreach (array_values($series) as $j => $s) {
                $val = (int) ($p[$s['key']] ?? 0);
                $bh = $top > 0 ? ($val / $top) * $plotH : 0;
                $x = $gx + $j * ($barW + 2);
                $y = $padT + $plotH - $bh;
                $tip = $p['label'] . ' · ' . $s['label'] . ': ' . $val;
                if ($bh > 0) {
                    $r = min(4, $bh, $barW / 2);
                    // Extremo superior redondeado, base recta sobre el eje.
                    $d = sprintf('M%.1f %.1fV%.1fQ%.1f %.1f %.1f %.1fH%.1fQ%.1f %.1f %.1f %.1fV%.1fZ', $x, $padT + $plotH, $y + $r, $x, $y, $x + $r, $y, $x + $barW - $r, $x + $barW, $y, $x + $barW, $y + $r, $padT + $plotH);
                    $svg .= '<path d="' . $d . '" style="fill:' . s($s['color']) . '" class="swim-pg-chart__bar"><title>' . s($tip) . '</title></path>';
                }
                // Zona de impacto mayor que la barra para el tooltip.
                $svg .= '<rect x="' . round($x - 1, 1) . '" y="' . $padT . '" width="' . round($barW + 2, 1) . '" height="' . $plotH . '" fill="transparent"><title>' . s($tip) . '</title></rect>';
            }
            $svg .= '<text x="' . round($padL + $i * $groupW + $groupW / 2, 1) . '" y="' . ($h - 8) . '" text-anchor="middle" class="swim-pg-chart__tick">' . s((string) $p['label']) . '</text>';
        }
        $svg .= '<line x1="' . $padL . '" x2="' . ($w - $padR) . '" y1="' . ($padT + $plotH) . '" y2="' . ($padT + $plotH) . '" class="swim-pg-chart__axis"/>';
        return $svg . '</svg>';
    }
}

if (!function_exists('swim_pg_engine_diag')) {
    /**
     * Resumen del motor de cribado (swim_cribado_audit) del periodo: número de incidencias, cuántas
     * son de ratio/turno/especialidad (incongruencias) y los primeros mensajes.
     * @return array{total:int,incongruencias:int,forced:int,messages:list<string>,error:bool}
     */
    function swim_pg_engine_diag(PDO $pdo, ?array $period): array
    {
        $out = ['total' => 0, 'incongruencias' => 0, 'forced' => 0, 'messages' => [], 'error' => false];
        if (!$period || !function_exists('swim_cribado_audit')) {
            return $out;
        }
        try {
            foreach (swim_cribado_audit($pdo, $period) as $issue) {
                $out['total']++;
                if ((string) ($issue['code'] ?? '') === 'FORCED') {
                    $out['forced']++;
                    continue;
                }
                $out['incongruencias']++;
                if (count($out['messages']) < 3) {
                    $out['messages'][] = (string) ($issue['message'] ?? '');
                }
            }
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_pg_engine_diag: ' . $e->getMessage());
            $out['error'] = true;
        }
        return $out;
    }
}

if (!function_exists('swim_pg_bell_items')) {
    /**
     * Últimas alertas y avisos para la campana de la franja de cabecera.
     * $alerts = swim_al_alerts(); $names = [sid => nombre] (opcional; si falta se consulta).
     * @return list<array{tone:string,text:string,url:string}>
     */
    function swim_pg_bell_items(PDO $pdo, ?array $period, string $today, array $alerts, array $names = []): array
    {
        $items = [];
        try {
            if ($alerts !== []) {
                $missing = array_values(array_diff(array_keys($alerts), array_keys($names)));
                if ($missing !== []) {
                    foreach (swim_students_brief($pdo, array_slice($missing, 0, 40)) as $sid => $b) {
                        $names[$sid] = $b['name'];
                    }
                }
                $alertUrl = swim_view_url('natacion_asistencia', ['tab' => 'toma', 'alerts' => 1]);
                foreach (array_slice($alerts, 0, 5, true) as $sid => $why) {
                    $items[] = ['tone' => 'amber', 'text' => ($names[$sid] ?? ('Alumno #' . $sid)) . ': ' . $why, 'url' => $alertUrl];
                }
                if (count($alerts) > 5) {
                    $items[] = ['tone' => 'amber', 'text' => '+' . (count($alerts) - 5) . ' alumnos más con alerta de asistencia', 'url' => $alertUrl];
                }
            }
            if ($period) {
                $pend = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_period_students WHERE period_id = :p AND status IN ('pendiente','excedente')");
                $pend->execute([':p' => $period['id']]);
                $n = (int) $pend->fetchColumn();
                if ($n > 0) {
                    $items[] = ['tone' => 'blue', 'text' => $n . ' alumnos pendientes de cribado en ' . $period['name'], 'url' => swim_view_url('natacion_cribado', ['period_id' => $period['id']])];
                }
                $closed = swim_period_closed_dates($period);
                foreach ($closed as $d => $reason) {
                    if ($d >= $today && $d <= date('Y-m-d', (int) strtotime($today . ' +14 days'))) {
                        $items[] = ['tone' => 'slate', 'text' => 'Día no lectivo el ' . date('d/m', (int) strtotime($d)) . ($reason !== '' ? ' (' . $reason . ')' : ''), 'url' => swim_view_url('natacion_parametros', ['period_id' => $period['id']])];
                    }
                }
            }
            $imp = $pdo->query("SELECT id, file_name FROM mod_swim_playoff_imports WHERE status = 'previsualizado' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($imp) {
                $items[] = ['tone' => 'blue', 'text' => 'Sincronización de la DB sin aplicar: ' . (string) $imp['file_name'], 'url' => swim_view_url('natacion_coordinacion', ['sync' => 1])];
            }
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_pg_bell_items: ' . $e->getMessage());
        }
        return $items;
    }
}

if (!function_exists('swim_pg_bell')) {
    /** Campana (swim-menu del kit) con punto ámbar si hay alertas y desplegable de avisos. */
    function swim_pg_bell(array $items, int $alertCount): string
    {
        $dot = $alertCount > 0 ? '<span class="swim-pg-bell__dot" aria-hidden="true"></span>' : '';
        $label = $alertCount > 0 ? $alertCount . ' alertas de asistencia' : 'Avisos';
        $html = '<div class="swim-menu swim-pg-bell"><button type="button" class="swim-pg-bell__btn" data-swim-menu-toggle aria-label="' . s($label) . '" title="' . s($label) . '">'
            . swim_icon('bell') . $dot . '</button><div class="swim-menu__list swim-pg-bell__list hidden" role="menu">'
            . '<p class="swim-pg-bell__head">Alertas y avisos</p>';
        if ($items === []) {
            $html .= '<p class="swim-pg-bell__empty">Sin alertas ni avisos pendientes.</p>';
        }
        foreach ($items as $it) {
            $html .= '<a class="swim-menu__item swim-pg-bell__item" role="menuitem" ' . swim_nav_attrs((string) $it['url']) . '><span class="swim-pg-bell__tone swim-pg-bell__tone--' . s((string) $it['tone']) . '"></span><span>' . s((string) $it['text']) . '</span></a>';
        }
        return $html . '</div></div>';
    }
}

if (!function_exists('swim_pg_bell_css')) {
    function swim_pg_bell_css(string $s): string
    {
        return <<<CSS
{$s} .swim-pg-bell__btn{position:relative;display:inline-grid;place-items:center;width:32px;height:32px;border-radius:10px;border:1px solid var(--sw-n-200);background:var(--sw-card);color:var(--sw-n-600);cursor:pointer;font-family:inherit}
{$s} .swim-pg-bell__btn:hover{background:var(--sw-n-100);color:var(--sw-n-900)}
{$s} .swim-pg-bell__btn .swim-ico{width:16px;height:16px}
{$s} .swim-pg-bell__dot{position:absolute;top:5px;right:6px;width:8px;height:8px;border-radius:999px;background:var(--sw-y-400);box-shadow:0 0 0 2px var(--sw-card)}
{$s} .swim-pg-bell__list{width:320px;max-width:calc(100vw - 32px);max-height:360px;overflow:auto}
{$s} .swim-pg-bell__head{margin:4px 8px 6px;font-size:10px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--sw-n-500)}
{$s} .swim-pg-bell__empty{margin:6px 8px 8px;font-size:12px;color:var(--sw-n-400)}
{$s} .swim-pg-bell__item{align-items:flex-start;font-size:12px;font-weight:600;line-height:16px}
{$s} .swim-pg-bell__tone{flex:none;width:8px;height:8px;border-radius:999px;margin-top:4px;background:var(--sw-n-400)}
{$s} .swim-pg-bell__tone--amber{background:var(--sw-y-400)}
{$s} .swim-pg-bell__tone--blue{background:var(--sw-a-600)}
{$s} .swim-pg-bell__tone--slate{background:var(--sw-n-500)}
CSS;
    }
}
