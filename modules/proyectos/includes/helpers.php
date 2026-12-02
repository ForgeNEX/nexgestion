<?php
/**
 * PROYECTOS · Helpers compartidos.
 * Catálogos del dominio (claves EXACTAS del esquema pj_*), formato es-ES
 * (dinero, porcentajes, fechas, horas), ajustes, notificaciones con clave de
 * idempotencia, auditoría por proyecto, fetch seguro por whitelist, opciones
 * de selects, utilidades de listados (querystring, orden, paginación) e
 * integraciones tolerantes con el core (tareas, calendario, tickets, medios).
 *
 * Convención: UI en español, fechas DD/MM/YYYY, dinero 1.500,00 € y horas
 * 12,5 h en pantalla; en BD siempre ISO (Y-m-d) y decimales con punto.
 * Prefijo pj_ en funciones y tablas. Los tokens de color de los catálogos los
 * consumen pj_color_classes() y pj_badge() de includes/ui.php.
 */

require_once __DIR__ . '/permissions.php';
// El core real (admin.php) provee estos ficheros en la raíz de la app; en el
// entorno de preview standalone (/workspace, sin el core) no existen y db.php
// aporta los stubs necesarios. Cargarlos solo si están presentes evita el
// Error fatal de require en preview sin alterar el comportamiento en producción.
// IMPORTANTE: db.php del core SIEMPRE primero — helpers/auth del core dependen
// de él ($pdo, constantes); cargarlos sin db.php provoca un fatal → 500 en las
// peticiones de acción que entran sin el bootstrap completo del shell.
// Buffer defensivo: auth.php intenta session_start() y, si el shell del
// core ya ha emitido HTML antes de llegar al módulo (carga de página
// completa / F5, a diferencia de un fragmento HTMX que no repinta el
// shell), PHP emite un warning "Session cannot be started after headers
// have already been sent". Sin buffer ese warning se cuela como texto en
// medio del HTML (p.ej. sustituyendo el nombre de cada <option> de un
// select recorrido en un foreach) y además dispara headers_sent()=true
// para el resto de la petición, rompiendo los header('HX-Redirect: …')
// posteriores (alta/edición de proyecto). Estos ficheros del core no deben
// producir salida — si la producen, la descartamos.
ob_start();
foreach (['/db.php', '/helpers.php', '/auth.php', '/src/Modulos/GestorModulos.php'] as $__coreDep) {
    $__coreDepPath = dirname(__DIR__, 3) . $__coreDep;
    if (is_file($__coreDepPath)) {
        require_once $__coreDepPath;
    }
}
unset($__coreDep, $__coreDepPath);
if (ob_get_level() > 0) { @ob_end_clean(); }

// ═══════════════════════════════════════════════════════════════════════════
// RESPUESTA DE ACCIONES + RED DE SEGURIDAD ANTE FATALES
// ═══════════════════════════════════════════════════════════════════════════
// Los clientes pjPost() hacen fetch con Accept: application/json. Para que
// NINGÚN paso posterior del core (re-render de la vista, hooks…) pueda romper
// la respuesta con un 500 HTML, las acciones emiten su JSON y cortan aquí
// mismo (convención soportada: «la acción emite su propio body → exit»).

if (!function_exists('pj_action_respond')) {
    /** Devuelve el array (flujo normal) o, si el cliente pide JSON, lo emite y corta. */
    function pj_action_respond(array $r): array {
        $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
        if (strpos($accept, 'application/json') !== false && !headers_sent()) {
            while (ob_get_level() > 0) { @ob_end_clean(); }
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($r, JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $r;
    }
}

// Si un fatal se produce en cualquier punto de una petición de acción JSON,
// lo convertimos en una respuesta JSON con el error real (mensaje + fichero +
// línea) en vez de dejar que el core muestre su página 500 opaca.
if (!empty($_GET['action'])
    && strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
    && empty($GLOBALS['__pj_fatal_json_hook'])) {
    $GLOBALS['__pj_fatal_json_hook'] = true;
    register_shutdown_function(function () {
        $e = error_get_last();
        if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
        while (ob_get_level() > 0) { @ob_end_clean(); }
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'ok'   => false,
            'type' => 'error',
            'msg'  => 'Error interno: ' . $e['message'] . ' — ' . basename((string)$e['file']) . ':' . $e['line'],
        ], JSON_UNESCAPED_UNICODE);
    });
}

// ═══════════════════════════════════════════════════════════════════════════
// PORTABILIDAD SQLite (preview) / MySQL (producción) — funciones de fecha
// ═══════════════════════════════════════════════════════════════════════════
// SQLite y MySQL no comparten funciones de fecha (datetime('now'), strftime,
// julianday no existen en MySQL y provocan error 1305 / 500 en producción).
// Estos helpers generan la expresión SQL correcta según el driver activo del
// $pdo de turno; se usan SIEMPRE en vez de escribir la sintaxis SQLite a mano.

if (!function_exists('pj_is_mysql')) {
    function pj_is_mysql(PDO $pdo): bool {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }
}

if (!function_exists('pj_sql_now')) {
    /** Expresión SQL del instante actual (para updated_at=..., etc). */
    function pj_sql_now(PDO $pdo): string {
        return pj_is_mysql($pdo) ? 'NOW()' : "datetime('now')";
    }
}

if (!function_exists('pj_sql_today')) {
    /** Expresión SQL de la fecha de hoy (sin hora). */
    function pj_sql_today(PDO $pdo): string {
        return pj_is_mysql($pdo) ? 'CURDATE()' : "date('now')";
    }
}

if (!function_exists('pj_sql_date_add_days')) {
    /** Expresión SQL de hoy ± N días ($days puede ser negativo). */
    function pj_sql_date_add_days(PDO $pdo, int $days): string {
        if (pj_is_mysql($pdo)) {
            return $days >= 0
                ? "DATE_ADD(CURDATE(), INTERVAL $days DAY)"
                : 'DATE_SUB(CURDATE(), INTERVAL ' . abs($days) . ' DAY)';
        }
        return "date('now','" . ($days >= 0 ? '+' : '-') . abs($days) . " days')";
    }
}

if (!function_exists('pj_sql_datetime_add_days')) {
    /** Expresión SQL del instante actual ± N días (precisión de hora, no solo fecha). */
    function pj_sql_datetime_add_days(PDO $pdo, int $days): string {
        if (pj_is_mysql($pdo)) {
            return $days >= 0
                ? "DATE_ADD(NOW(), INTERVAL $days DAY)"
                : 'DATE_SUB(NOW(), INTERVAL ' . abs($days) . ' DAY)';
        }
        return "datetime('now','" . ($days >= 0 ? '+' : '-') . abs($days) . " days')";
    }
}

if (!function_exists('pj_sql_date_add_months')) {
    /** Expresión SQL de hoy ± N meses ($months puede ser negativo). */
    function pj_sql_date_add_months(PDO $pdo, int $months): string {
        if (pj_is_mysql($pdo)) {
            return $months >= 0
                ? "DATE_ADD(CURDATE(), INTERVAL $months MONTH)"
                : 'DATE_SUB(CURDATE(), INTERVAL ' . abs($months) . ' MONTH)';
        }
        return "date('now','" . ($months >= 0 ? '+' : '-') . abs($months) . " months')";
    }
}

if (!function_exists('pj_sql_month_expr')) {
    /** DATE_FORMAT/strftime a 'YYYY-MM' de una columna o expresión de fecha ($expr sin comillas). */
    function pj_sql_month_expr(PDO $pdo, string $expr): string {
        return pj_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y-%m')" : "strftime('%Y-%m', $expr)";
    }
}

if (!function_exists('pj_sql_year_expr')) {
    /** DATE_FORMAT/strftime a 'YYYY' de una columna o expresión de fecha ($expr sin comillas). */
    function pj_sql_year_expr(PDO $pdo, string $expr): string {
        return pj_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y')" : "strftime('%Y', $expr)";
    }
}

if (!function_exists('pj_sql_concat')) {
    /**
     * Concatenación de columnas/literales SQL portable. En MySQL `||` es OR
     * lógico (no concatena), así que hay que usar CONCAT(); en SQLite se usa `||`
     * (su CONCAT() solo existe desde 3.44). Pasar las partes ya como SQL válido
     * (columnas sin comillas, literales con comillas simples).
     */
    function pj_sql_concat(PDO $pdo, string ...$parts): string {
        if (pj_is_mysql($pdo)) {
            return 'CONCAT(' . implode(', ', $parts) . ')';
        }
        return '(' . implode(' || ', $parts) . ')';
    }
}

if (!function_exists('pj_sql_datediff')) {
    /** Diferencia en días completos entre dos columnas/expresiones de fecha. */
    function pj_sql_datediff(PDO $pdo, string $a, string $b): string {
        return pj_is_mysql($pdo) ? "DATEDIFF($a, $b)" : "(julianday($a) - julianday(date($b)))";
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS
// Cada entrada: ['label' => …, 'color' => token, 'icon' => lucide]
// Claves = enums/defaults exactos de db/install.sqlite.sql.
// ═══════════════════════════════════════════════════════════════════════════

/** Fases de un proyecto (pj_proyectos.fase). */
function pj_fases(): array {
    return [
        'planificacion' => ['label' => 'Planificación', 'color' => 'sky',     'icon' => 'clipboard-list'],
        'en_curso'      => ['label' => 'En curso',      'color' => 'blue',    'icon' => 'play'],
        'en_revision'   => ['label' => 'En revisión',   'color' => 'amber',   'icon' => 'eye'],
        'cerrado'       => ['label' => 'Cerrado',       'color' => 'emerald', 'icon' => 'check-circle-2'],
    ];
}

/** Salud del proyecto — semáforo (pj_proyectos.salud). */
function pj_saludes(): array {
    return [
        'verde' => ['label' => 'Verde', 'color' => 'emerald', 'icon' => 'circle-check'],
        'ambar' => ['label' => 'Ámbar', 'color' => 'amber',   'icon' => 'circle-alert'],
        'rojo'  => ['label' => 'Rojo',  'color' => 'red',     'icon' => 'circle-x'],
    ];
}

/** Estados de tarea (pj_tareas.estado — columnas del kanban). */
function pj_estados_tarea(): array {
    return [
        'por_hacer'   => ['label' => 'Por hacer',   'color' => 'slate',   'icon' => 'circle'],
        'en_curso'    => ['label' => 'En curso',    'color' => 'blue',    'icon' => 'play'],
        'en_revision' => ['label' => 'En revisión', 'color' => 'amber',   'icon' => 'eye'],
        'hecho'       => ['label' => 'Hecho',       'color' => 'emerald', 'icon' => 'check'],
    ];
}

/** Prioridades de tarea (pj_tareas.prioridad). */
function pj_prioridades(): array {
    return [
        'baja'    => ['label' => 'Baja',    'color' => 'slate',  'icon' => 'arrow-down'],
        'media'   => ['label' => 'Media',   'color' => 'blue',   'icon' => 'minus'],
        'alta'    => ['label' => 'Alta',    'color' => 'orange', 'icon' => 'arrow-up'],
        'urgente' => ['label' => 'Urgente', 'color' => 'red',    'icon' => 'flame'],
    ];
}

/** Tipos de hito (pj_hitos.tipo). */
function pj_tipos_hito(): array {
    return [
        'entrega' => ['label' => 'Entrega', 'color' => 'indigo', 'icon' => 'package'],
        'hito'    => ['label' => 'Hito',    'color' => 'violet', 'icon' => 'flag'],
    ];
}

/** Estados de hito/entrega (pj_hitos.estado). */
function pj_estados_hito(): array {
    return [
        'pendiente' => ['label' => 'Pendiente', 'color' => 'amber',   'icon' => 'clock'],
        'en_curso'  => ['label' => 'En curso',  'color' => 'blue',    'icon' => 'play'],
        'entregado' => ['label' => 'Entregado', 'color' => 'indigo',  'icon' => 'package-check'],
        'aprobado'  => ['label' => 'Aprobado',  'color' => 'emerald', 'icon' => 'badge-check'],
    ];
}

/** Probabilidad de un riesgo (pj_riesgos.probabilidad). Incluye 'peso' 1-3 para el nivel. */
function pj_probabilidades(): array {
    return [
        'baja'  => ['label' => 'Baja',  'color' => 'sky',   'icon' => 'trending-down', 'peso' => 1],
        'media' => ['label' => 'Media', 'color' => 'amber', 'icon' => 'minus',         'peso' => 2],
        'alta'  => ['label' => 'Alta',  'color' => 'red',   'icon' => 'trending-up',   'peso' => 3],
    ];
}

/** Impacto de un riesgo (pj_riesgos.impacto). Incluye 'peso' 1-3 para el nivel. */
function pj_impactos(): array {
    return [
        'bajo'  => ['label' => 'Bajo',  'color' => 'sky',   'icon' => 'shield',       'peso' => 1],
        'medio' => ['label' => 'Medio', 'color' => 'amber', 'icon' => 'shield-alert', 'peso' => 2],
        'alto'  => ['label' => 'Alto',  'color' => 'red',   'icon' => 'shield-x',     'peso' => 3],
    ];
}

/** Estados de riesgo (pj_riesgos.estado). */
function pj_estados_riesgo(): array {
    return [
        'abierto'     => ['label' => 'Abierto',     'color' => 'orange',  'icon' => 'triangle-alert'],
        'seguimiento' => ['label' => 'Seguimiento', 'color' => 'blue',    'icon' => 'eye'],
        'cerrado'     => ['label' => 'Cerrado',     'color' => 'emerald', 'icon' => 'check'],
    ];
}

/** Estados de revisión (pj_revisiones.estado). */
function pj_estados_revision(): array {
    return [
        'programada' => ['label' => 'Programada', 'color' => 'blue',    'icon' => 'calendar-clock'],
        'realizada'  => ['label' => 'Realizada',  'color' => 'emerald', 'icon' => 'calendar-check'],
    ];
}

/** Cadencias de revisión (pj_proyectos.cadencia_revision). Incluye 'dias' del ciclo. */
function pj_cadencias(): array {
    return [
        'semanal'   => ['label' => 'Semanal',   'color' => 'sky',    'icon' => 'calendar-days',  'dias' => 7],
        'quincenal' => ['label' => 'Quincenal', 'color' => 'indigo', 'icon' => 'calendar-range', 'dias' => 14],
        'mensual'   => ['label' => 'Mensual',   'color' => 'violet', 'icon' => 'calendar',       'dias' => 30],
    ];
}

/**
 * Colores de iniciativa (pj_iniciativas.color) → clases Tailwind estándar
 * listas para barras del roadmap/Gantt y chips: bg sólido, texto y badge suave.
 */
function pj_colores_iniciativa(): array {
    return [
        'indigo'  => ['label' => 'Índigo',   'bg' => 'bg-indigo-500',  'text' => 'text-indigo-700',  'soft' => 'bg-indigo-50 border-indigo-200'],
        'emerald' => ['label' => 'Esmeralda','bg' => 'bg-emerald-500', 'text' => 'text-emerald-700', 'soft' => 'bg-emerald-50 border-emerald-200'],
        'amber'   => ['label' => 'Ámbar',    'bg' => 'bg-amber-500',   'text' => 'text-amber-700',   'soft' => 'bg-amber-50 border-amber-200'],
        'rose'    => ['label' => 'Rosa',     'bg' => 'bg-rose-500',    'text' => 'text-rose-700',    'soft' => 'bg-rose-50 border-rose-200'],
        'sky'     => ['label' => 'Cielo',    'bg' => 'bg-sky-500',     'text' => 'text-sky-700',     'soft' => 'bg-sky-50 border-sky-200'],
        'violet'  => ['label' => 'Violeta',  'bg' => 'bg-violet-500',  'text' => 'text-violet-700',  'soft' => 'bg-violet-50 border-violet-200'],
        'slate'   => ['label' => 'Gris',     'bg' => 'bg-slate-500',   'text' => 'text-slate-700',   'soft' => 'bg-slate-100 border-slate-200'],
    ];
}

/** Tipos de plantilla de proyecto (pj_plantillas.tipo). */
function pj_tipos_plantilla(): array {
    return [
        'web'           => ['label' => 'Web corporativa', 'color' => 'sky',     'icon' => 'globe'],
        'crm'           => ['label' => 'CRM',             'color' => 'indigo',  'icon' => 'users'],
        'automatizacion'=> ['label' => 'Automatización',  'color' => 'violet',  'icon' => 'workflow'],
        'ecommerce'     => ['label' => 'E-commerce',      'color' => 'emerald', 'icon' => 'shopping-cart'],
        'app'           => ['label' => 'Aplicación',      'color' => 'blue',    'icon' => 'smartphone'],
        'marketing'     => ['label' => 'Marketing',       'color' => 'rose',    'icon' => 'megaphone'],
        'general'       => ['label' => 'General',         'color' => 'slate',   'icon' => 'folder'],
    ];
}

/** Origen de un registro de horas (pj_horas.origen). */
function pj_origenes_horas(): array {
    return [
        'manual'     => ['label' => 'Manual',     'color' => 'slate',  'icon' => 'pencil'],
        'cronometro' => ['label' => 'Cronómetro', 'color' => 'indigo', 'icon' => 'timer'],
    ];
}

// ═══════════════════════════════════════════════════════════════════════════
// FORMATO es-ES
// ═══════════════════════════════════════════════════════════════════════════

/** 1500.5 → '1.500,50 €'. null/'' → '—'. */
function pj_money($v, string $suffix = ' €'): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 2, ',', '.') . $suffix;
}
/** 12.5 → '12,50%'. null/'' → '—'. */
function pj_pct($v, int $dec = 2): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, $dec, ',', '.') . '%';
}
/** 12.5 → '12,5 h' · 8 → '8 h' · null/'' → '—'. Máx. 2 decimales, sin ceros de cola. */
function pj_horas_fmt($v): string {
    if ($v === null || $v === '') return '—';
    $s = number_format((float)$v, 2, ',', '.');
    $s = rtrim(rtrim($s, '0'), ',');
    return ($s === '' ? '0' : $s) . ' h';
}
/** '2026-07-06' → '06/07/2026'. null/inválida → ''. */
function pj_date_es(?string $iso): string {
    if (!$iso) return '';
    $ts = strtotime($iso);
    return $ts ? date('d/m/Y', $ts) : '';
}
/** '2026-07-06 14:30:00' → '06/07/2026 14:30'. null/inválida → ''. */
function pj_datetime_es(?string $iso): string {
    if (!$iso) return '';
    $ts = strtotime($iso);
    return $ts ? date('d/m/Y H:i', $ts) : '';
}
/** '1.500,25' o '1500.25' → 1500.25 · '' → null. */
function pj_dec($raw): ?float {
    $v = trim((string)$raw);
    if ($v === '') return null;
    $v = str_replace([' ', '€', '%', 'h'], '', $v);
    if (strpos($v, ',') !== false) { $v = str_replace('.', '', $v); $v = str_replace(',', '.', $v); }
    return is_numeric($v) ? (float)$v : null;
}
/** Días desde hoy hasta la fecha ISO (negativo si ya pasó). null si no hay fecha. */
function pj_days_until(?string $iso): ?int {
    if (!$iso) return null;
    $end = strtotime($iso . ' 00:00:00');
    if (!$end) return null;
    return (int)floor(($end - strtotime(date('Y-m-d') . ' 00:00:00')) / 86400);
}
/** "hace 3 días" / "en 2 h" relativo. */
function pj_ago(?string $iso): string {
    if (!$iso) return '';
    $ts = strtotime($iso);
    if (!$ts) return '';
    $d = time() - $ts;
    $abs = abs($d); $pre = $d >= 0 ? 'hace ' : 'en ';
    if ($abs < 3600) return $pre . max(1, (int)round($abs / 60)) . ' min';
    if ($abs < 86400) return $pre . (int)round($abs / 3600) . ' h';
    return $pre . (int)round($abs / 86400) . ' días';
}

// ═══════════════════════════════════════════════════════════════════════════
// UTILIDADES DE BD · ajustes, notificaciones, auditoría, fetch
// ═══════════════════════════════════════════════════════════════════════════

/** Lee un ajuste de pj_settings (setting_key/setting_value) con caché de petición. */
function pj_setting_get(string $key, $default = null) {
    if (!isset($GLOBALS['__pj_settings_cache'])) {
        $cache = [];
        try {
            foreach ($GLOBALS['pdo']->query('SELECT setting_key, setting_value FROM pj_settings') as $r) {
                $cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Throwable $e) {}
        $GLOBALS['__pj_settings_cache'] = $cache;
    }
    return array_key_exists($key, $GLOBALS['__pj_settings_cache']) ? $GLOBALS['__pj_settings_cache'][$key] : $default;
}
/** Escribe un ajuste en pj_settings (upsert portable) y refresca la caché. */
function pj_setting_set(string $key, $value): void {
    $pdo = $GLOBALS['pdo'];
    $val = $value === null ? null : (string)$value;
    if (isset($GLOBALS['__pj_settings_cache'])) {
        $GLOBALS['__pj_settings_cache'][$key] = $val;
    }
    $st = $pdo->prepare('UPDATE pj_settings SET setting_value = ? WHERE setting_key = ?');
    $st->execute([$val, $key]);
    if ($st->rowCount() === 0) {
        try {
            $pdo->prepare('INSERT INTO pj_settings (setting_key, setting_value) VALUES (?,?)')->execute([$key, $val]);
        } catch (Throwable $e) {
            // Carrera: otra petición insertó la fila; actualizar de nuevo.
            try { $pdo->prepare('UPDATE pj_settings SET setting_value = ? WHERE setting_key = ?')->execute([$val, $key]); } catch (Throwable $e2) {}
        }
    }
}

/**
 * Notificación del módulo (pj_notificaciones) + core_notify() si el core la
 * expone. $clave = clave de idempotencia (UNIQUE en BD, p.ej. 'tarea_due:12:2026-07-22'):
 * si ya existe una notificación con esa clave NO se inserta otra ni se
 * re-notifica al core. Devuelve true si la notificación se creó.
 */
function pj_notify(int $userId, string $tipo, string $titulo, string $mensaje = '', string $link = '', ?string $clave = null): bool {
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return false;
    try {
        if ($clave !== null && $clave !== '') {
            $st = $pdo->prepare('SELECT 1 FROM pj_notificaciones WHERE clave = ?');
            $st->execute([$clave]);
            if ($st->fetchColumn()) return false; // ya emitida: idempotencia
        }
        $pdo->prepare('INSERT INTO pj_notificaciones (user_id, tipo, titulo, mensaje, link, clave) VALUES (?,?,?,?,?,?)')
            ->execute([$userId ?: 1, $tipo, $titulo, $mensaje, $link, ($clave !== null && $clave !== '') ? $clave : null]);
    } catch (Throwable $e) {
        // Violación del UNIQUE de clave (carrera entre jobs) u otra causa: no duplicar ni romper.
        return false;
    }
    if (function_exists('core_notify')) {
        try {
            core_notify($userId ?: 1, $titulo . ($mensaje !== '' ? ' — ' . $mensaje : ''), $tipo, $link !== '' ? $link : null);
        } catch (Throwable $e) {}
    }
    return true;
}

/**
 * Auditoría por proyecto (pj_auditoria). Priorizar campo/old/new en cambios de
 * fechas, responsables y dependencias (requisito del spec §9).
 */
function pj_audit(?int $proyectoId, string $entidad, int $entidadId, string $accion, ?string $campo = null, $old = null, $new = null): void {
    try {
        $GLOBALS['pdo']->prepare('INSERT INTO pj_auditoria (proyecto_id, entidad, entidad_id, user_id, user_name, accion, campo, valor_old, valor_new) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$proyectoId, $entidad, $entidadId,
                       pj_current_user_id(), pj_current_user_name(),
                       $accion, $campo,
                       $old === null ? null : (string)$old,
                       $new === null ? null : (string)$new]);
    } catch (Throwable $e) {}
}

/** SELECT * ... WHERE id = ? con whitelist: solo tablas pj_* o clients/users. */
function pj_fetch(string $table, int $id): ?array {
    if (!preg_match('/^pj_[a-z0-9_]+$/', $table) && !in_array($table, ['clients', 'users'], true)) {
        return null;
    }
    try {
        $st = $GLOBALS['pdo']->prepare("SELECT * FROM {$table} WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) { return null; }
}

/** Nombre de cliente core con caché ('—' si no existe). */
function pj_client_name(?int $id): string {
    static $cache = [];
    $id = (int)$id;
    if ($id <= 0) return '—';
    if (!array_key_exists($id, $cache)) {
        $c = pj_fetch('clients', $id);
        $cache[$id] = $c ? trim((string)($c['name'] ?? '')) : '';
    }
    return $cache[$id] !== '' ? $cache[$id] : '—';
}
/** [id => name] de la tabla core clients, para selects. */
function pj_clients_options(): array {
    try {
        $out = [];
        foreach ($GLOBALS['pdo']->query('SELECT id, name FROM clients ORDER BY name') as $r) {
            $out[(int)$r['id']] = (string)$r['name'];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}
/** [id => name] de la tabla core users, para selects (responsables/equipo). Con caché de petición. */
function pj_users_options(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    try {
        $out = [];
        foreach ($GLOBALS['pdo']->query('SELECT id, name FROM users ORDER BY name') as $r) {
            $out[(int)$r['id']] = (string)$r['name'];
        }
        return $cache = $out;
    } catch (Throwable $e) { return $cache = []; }
}

// ═══════════════════════════════════════════════════════════════════════════
// AYUDAS DE LISTADO · querystring, orden, paginación
// ═══════════════════════════════════════════════════════════════════════════

/**
 * URL con el querystring actual (conserva view y filtros) aplicando overrides.
 * Valor null en un override elimina la clave. Se descartan 'action' (no debe
 * heredarse en enlaces de vista) y 'saved' (evita re-disparar el toast).
 */
function pj_qs(array $overrides = []): string {
    $params = $_GET;
    unset($params['action'], $params['saved']);
    foreach ($overrides as $k => $v) {
        if ($v === null) {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return 'router.php?' . http_build_query($params);
}

/** [$col, $dir] saneados desde $_GET[s|d] (dir ∈ asc|desc; alias sort|dir). */
function pj_sort(string $default = 'id', string $defaultDir = 'desc'): array {
    // La capa de UI (pj_th) emite los parámetros 's' (columna) y 'd' (dirección);
    // se aceptan 'sort'/'dir' como alias por robustez.
    $col = trim((string)($_GET['s'] ?? $_GET['sort'] ?? $default));
    if ($col === '' || !preg_match('/^[A-Za-z0-9_.]+$/', $col)) {
        $col = $default;
    }
    $dir = strtolower(trim((string)($_GET['d'] ?? $_GET['dir'] ?? $defaultDir)));
    if (!in_array($dir, ['asc', 'desc'], true)) {
        $dir = strtolower($defaultDir) === 'asc' ? 'asc' : 'desc';
    }
    return [$col, $dir];
}

/** Tamaño de página validado desde el selector 'pp' (emitido por pj_pagination). */
function pj_per_page(int $default = 25): int {
    $pp = (int)($_GET['pp'] ?? $default);
    return in_array($pp, [10, 25, 50, 100], true) ? $pp : $default;
}

/** [$page, $lastPage, $offset] a partir de $_GET['p'] (25/pág por defecto). */
function pj_paginate(int $total, int $perPage = 25): array {
    $perPage = max(1, $perPage);
    $lastPage = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, (int)($_GET['p'] ?? 1)), $lastPage);
    return [$page, $lastPage, ($page - 1) * $perPage];
}

// ═══════════════════════════════════════════════════════════════════════════
// INTEGRACIONES CORE · detección tolerante de tablas candidatas
// ═══════════════════════════════════════════════════════════════════════════
// La estructura interna del core no está documentada para módulos externos, así
// que cada integración detecta en runtime la tabla candidata y mapea solo las
// columnas que existan. TODAS devuelven null/[]/false sin romper si el core no
// expone la tabla — la UI debe decirlo honestamente ("módulo X no disponible").

/**
 * Detecta la primera tabla existente entre $candidatas y devuelve
 * [tabla, columnas[]] o null. Cache por petición (clave = lista de candidatas).
 */
function pj_core_table_detect(array $candidatas): ?array {
    static $cache = [];
    $key = implode('|', $candidatas);
    if (array_key_exists($key, $cache)) return $cache[$key];
    $cache[$key] = null;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return null;
    foreach ($candidatas as $tabla) {
        try {
            $rows = pj_is_mysql($pdo)
                ? $pdo->query("SHOW COLUMNS FROM `$tabla`")->fetchAll(PDO::FETCH_ASSOC)
                : $pdo->query("PRAGMA table_info($tabla)")->fetchAll(PDO::FETCH_ASSOC);
            $cols = array_map(fn($r) => strtolower((string)($r['Field'] ?? $r['name'] ?? '')), $rows ?: []);
            if ($cols) { $cache[$key] = [$tabla, $cols]; break; }
        } catch (Throwable $e) { /* candidata inexistente: probar la siguiente */ }
    }
    return $cache[$key];
}

/** Primera columna de $cands presente en $cols, o null. */
function pj_core_col_pick(array $cols, array $cands): ?string {
    foreach ($cands as $c) if (in_array($c, $cols, true)) return $c;
    return null;
}

/**
 * Crea una TAREA REAL en el módulo de tareas del core (capacidad crm_core.tasks).
 * $t: ['titulo', 'detalle'?, 'fecha'?, 'user_id'?, 'client_id'?, 'created_by'?].
 * Devuelve el nombre de la tabla usada o null si no hay módulo de tareas
 * disponible (p. ej. en el preview) — el llamante decide su fallback.
 */
function pj_core_task_create(array $t): ?string {
    $core = pj_core_table_detect(['tasks', 'crm_tasks', 'core_tasks', 'client_tasks', 'tareas', 'crm_tareas']);
    if (!$core) return null;
    [$tabla, $cols] = $core;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return null;
    $colTitle = pj_core_col_pick($cols, ['title', 'titulo', 'name', 'subject', 'nombre']);
    if ($colTitle === null || trim((string)($t['titulo'] ?? '')) === '') return null;
    $data = [$colTitle => trim((string)$t['titulo'])];
    foreach ([
        [['description', 'descripcion', 'detalle', 'body', 'notes'],                    $t['detalle'] ?? null],
        [['due_date', 'fecha_limite', 'fecha_vencimiento', 'deadline', 'due', 'fecha'], $t['fecha'] ?? null],
        [['assigned_to', 'asignado_a', 'assignee_id', 'agente_id', 'user_id'],          $t['user_id'] ?? null],
        [['client_id', 'cliente_id'],                                                   $t['client_id'] ?? null],
        [['created_by', 'creado_por'],                                                  $t['created_by'] ?? null],
    ] as [$cands, $val]) {
        $c = pj_core_col_pick($cols, $cands);
        if ($c !== null && $val !== null && $val !== '' && !isset($data[$c])) $data[$c] = $val;
    }
    try {
        $sql = "INSERT INTO $tabla (" . implode(', ', array_keys($data)) . ')
                VALUES (' . rtrim(str_repeat('?,', count($data)), ',') . ')';
        $pdo->prepare($sql)->execute(array_values($data));
        return $tabla;
    } catch (Throwable $e) { return null; }
}

/**
 * Proyecta un EVENTO en el calendario del core (además del calendar provider).
 * $e: ['titulo', 'inicio' (Y-m-d o Y-m-d H:i:s), 'fin'?, 'descripcion'?, 'user_id'?, 'client_id'?].
 * Devuelve la tabla usada o null si el core no expone calendario.
 */
function pj_core_event_create(array $e): ?string {
    $core = pj_core_table_detect(['events', 'calendar_events', 'core_events', 'crm_events', 'citas', 'appointments']);
    if (!$core) return null;
    [$tabla, $cols] = $core;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return null;
    $colTitle = pj_core_col_pick($cols, ['title', 'titulo', 'name', 'subject', 'nombre', 'service_name']);
    if ($colTitle === null || trim((string)($e['titulo'] ?? '')) === '') return null;
    $data = [$colTitle => trim((string)$e['titulo'])];
    foreach ([
        [['start', 'fecha_inicio', 'start_date', 'starts_at', 'start_at', 'appointment_start', 'fecha'], $e['inicio'] ?? null],
        [['end', 'fecha_fin', 'end_date', 'ends_at', 'end_at', 'appointment_end'],                        $e['fin'] ?? null],
        [['description', 'descripcion', 'detalle', 'body', 'notes'],                                      $e['descripcion'] ?? null],
        [['user_id', 'owner_user_id', 'assigned_to', 'agente_id'],                                        $e['user_id'] ?? null],
        [['client_id', 'cliente_id'],                                                                     $e['client_id'] ?? null],
    ] as [$cands, $val]) {
        $c = pj_core_col_pick($cols, $cands);
        if ($c !== null && $val !== null && $val !== '' && !isset($data[$c])) $data[$c] = $val;
    }
    try {
        $sql = "INSERT INTO $tabla (" . implode(', ', array_keys($data)) . ')
                VALUES (' . rtrim(str_repeat('?,', count($data)), ',') . ')';
        $pdo->prepare($sql)->execute(array_values($data));
        return $tabla;
    } catch (Throwable $e2) { return null; }
}

/**
 * Tickets del cliente desde la tabla candidata del core. Mapeo tolerante:
 * devuelve [['tabla','id','titulo','estado','created_at'], …] ([] si el core
 * no expone tickets — la UI lo dice honestamente).
 */
function pj_core_tickets(int $clientId): array {
    if ($clientId <= 0) return [];
    $core = pj_core_table_detect(['tickets', 'crm_tickets', 'support_tickets', 'core_tickets']);
    if (!$core) return [];
    [$tabla, $cols] = $core;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return [];
    $colClient = pj_core_col_pick($cols, ['client_id', 'cliente_id', 'customer_id']);
    if ($colClient === null) return [];
    $colTitle   = pj_core_col_pick($cols, ['title', 'titulo', 'subject', 'asunto', 'name', 'nombre']);
    $colEstado  = pj_core_col_pick($cols, ['status', 'estado', 'state']);
    $colCreated = pj_core_col_pick($cols, ['created_at', 'fecha', 'fecha_creacion', 'created']);
    try {
        $st = $pdo->prepare("SELECT * FROM $tabla WHERE $colClient = ? ORDER BY id DESC LIMIT 100");
        $st->execute([$clientId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[] = [
                'tabla'      => $tabla,
                'id'         => (int)($r['id'] ?? 0),
                'titulo'     => (string)($colTitle !== null ? ($r[$colTitle] ?? '') : ('Ticket #' . ($r['id'] ?? ''))),
                'estado'     => (string)($colEstado !== null ? ($r[$colEstado] ?? '') : ''),
                'created_at' => (string)($colCreated !== null ? ($r[$colCreated] ?? '') : ''),
            ];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

/** ¿Expone el core la tabla core_media (módulo Medios)? */
function pj_media_available(): bool {
    return pj_core_table_detect(['core_media']) !== null;
}

/** Ficheros de core_media asociados a una entidad. [] si no hay módulo Medios. */
function pj_media_list(string $entityType, int $entityId): array {
    if (!pj_media_available()) return [];
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT * FROM core_media WHERE entity_type = ? AND entity_id = ? ORDER BY id DESC');
        $st->execute([$entityType, $entityId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

/** [id => file_name] de los últimos 50 medios del core, para selects de adjuntos. */
function pj_media_options(): array {
    if (!pj_media_available()) return [];
    try {
        $out = [];
        foreach ($GLOBALS['pdo']->query('SELECT id, file_name FROM core_media ORDER BY id DESC LIMIT 50') as $r) {
            $out[(int)$r['id']] = (string)$r['file_name'];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

/**
 * Estado de integraciones con el core para el panel de configuración:
 * ['tareas' => tabla|null, 'calendario' => tabla|null, 'tickets' => tabla|null, 'medios' => bool].
 */
function pj_integration_status(): array {
    $tareas     = pj_core_table_detect(['tasks', 'crm_tasks', 'core_tasks', 'client_tasks', 'tareas', 'crm_tareas']);
    $calendario = pj_core_table_detect(['events', 'calendar_events', 'core_events', 'crm_events', 'citas', 'appointments']);
    $tickets    = pj_core_table_detect(['tickets', 'crm_tickets', 'support_tickets', 'core_tickets']);
    return [
        'tareas'     => $tareas ? $tareas[0] : null,
        'calendario' => $calendario ? $calendario[0] : null,
        'tickets'    => $tickets ? $tickets[0] : null,
        'medios'     => pj_media_available(),
    ];
}
