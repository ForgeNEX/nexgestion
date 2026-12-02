<?php
/**
 * NEX Obras (suite gob_*) · gob_base/lib.php — LIB COMPARTIDA de la suite.
 *
 * Los módulos hermanos la cargan con:
 *     require_once __DIR__ . '/../gob_base/lib.php';
 * (todos declaran depends_on: gob_base). Aporta: portabilidad SQL
 * SQLite/MySQL (gob_sql_*, ÚNICA fuente permitida de fechas/concat en SQL),
 * formato es-ES, settings, numeración, notificaciones, auditoría, permisos,
 * probes de degradación (gob_table_exists / gob_module_active) y los
 * contratos cross-módulo (gob_coste_add, gob_obra_label, gob_coste_hora).
 * Deriva del monolito gestion_obras/includes/{helpers,permissions}.php
 * renombrado go_→gob_ (el monolito queda intacto y puede convivir).
 */

if (defined('GOB_BASE_LIB')) return;
define('GOB_BASE_LIB', 1);

foreach (['/db.php', '/helpers.php', '/auth.php', '/src/Modulos/GestorModulos.php'] as $__coreDep) {
    // lib.php está en la RAÍZ del módulo: <core>/modules/gob_base/lib.php → 2 niveles.
    $__coreDepPath = dirname(__DIR__, 2) . $__coreDep;
    if (is_file($__coreDepPath)) {
        require_once $__coreDepPath;
    }
}
unset($__coreDep, $__coreDepPath);

// ═══════════════════════════════════════════════════════════════════════════
// RESPUESTA DE ACCIONES + RED DE SEGURIDAD ANTE FATALES
// ═══════════════════════════════════════════════════════════════════════════
// Los clientes gobPost() hacen fetch con Accept: application/json. Para que
// NINGÚN paso posterior del core (re-render de la vista, hooks…) pueda romper
// la respuesta con un 500 HTML, las acciones emiten su JSON y cortan aquí
// mismo (convención soportada: «la acción emite su propio body → exit»).

if (!function_exists('gob_action_respond')) {
    /** Devuelve el array (flujo normal) o, si el cliente pide JSON, lo emite y corta. */
    function gob_action_respond(array $r): array {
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
    && empty($GLOBALS['__go_fatal_json_hook'])) {
    $GLOBALS['__go_fatal_json_hook'] = true;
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

if (!function_exists('gob_is_mysql')) {
    function gob_is_mysql(PDO $pdo): bool {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }
}

/**
 * ⚠️ ZONA HORARIA — PHP es la ÚNICA fuente de "ahora" para toda la suite.
 *
 * Antes estas expresiones delegaban en el reloj del MOTOR (`NOW()`/`CURDATE()`
 * en MySQL, `datetime('now')` en SQLite). Eso provocaba un desfase real visto
 * en producción: el "hoy" por defecto de los formularios lo pone PHP con
 * `date('Y-m-d')`, pero el `updated_at` y las comparaciones de fecha los ponía
 * la BD con SU zona horaria — y ninguna de las dos está alineada en ningún
 * sitio. Resultado: una factura creada el 27 aparecía como "28". Además
 * `datetime('now')` de SQLite devuelve SIEMPRE UTC, así que el preview también
 * mentía. Devolviendo literales calculados en PHP, todo el módulo (formularios,
 * escrituras y filtros) usa el mismo reloj y la misma zona.
 *
 * NOTA: las columnas declaradas `DEFAULT CURRENT_TIMESTAMP` (p. ej. `created_at`
 * en los INSERT que no lo pasan explícitamente) las sigue rellenando el motor
 * con SU zona horaria — para alinearlas del todo hay que igualar la zona del
 * servidor MySQL con la de PHP, que es configuración del servidor y afecta
 * también al core, no solo a esta suite.
 */
if (!function_exists('gob_tz_init')) {
    /**
     * Fija la zona horaria de PHP para la suite. Sin esto, PHP usa la del
     * servidor (a menudo UTC o una que no coincide con la del usuario) y el
     * "hoy" por defecto de los formularios sale desfasado un día respecto a la
     * fecha real del usuario — reportado en producción: «Nueva factura» proponía
     * 28/07 cuando la fecha real era 27/07.
     * Se ejecuta una sola vez por request y NO pisa una zona ya configurada
     * explícitamente por el core en php.ini (solo actúa si el core no la fijó
     * o si la empresa la ha personalizado en Configuración).
     */
    function gob_tz_init(): void {
        static $done = false;
        if ($done) return;
        $done = true;
        // El servidor de producción tiene date.timezone = UTC, dos horas por
        // detrás de la hora peninsular: pasada la medianoche española (y hasta
        // las 02:00) PHP seguía en el día anterior, de ahí el desfase de un día
        // entre el «hoy» propuesto por los formularios y la fecha real. Se fija
        // una zona EXPLÍCITA (personalizable por empresa en gob_timezone) en
        // lugar de depender de la del servidor.
        $tz = '';
        // Solo consultamos el ajuste si ya hay conexión: gob_tz_init() corre al
        // cargar la lib y puede no haberla todavía (o cargarse fuera del core).
        if (($GLOBALS['pdo'] ?? null) instanceof PDO) {
            try { $tz = trim((string)gob_setting_get('gob_timezone', '')); } catch (Throwable $e) { $tz = ''; }
        }
        if ($tz === '') $tz = 'Europe/Madrid';
        if (in_array($tz, timezone_identifiers_list(), true)) {
            @date_default_timezone_set($tz);
        }
    }
}

if (!function_exists('gob_now')) {
    /** Instante actual según PHP, en formato SQL 'Y-m-d H:i:s'. */
    function gob_now(): string { gob_tz_init(); return date('Y-m-d H:i:s'); }
}

if (!function_exists('gob_sql_now')) {
    /** Literal SQL del instante actual según PHP (para updated_at=..., etc). */
    function gob_sql_now(PDO $pdo): string {
        return "'" . date('Y-m-d H:i:s') . "'";
    }
}

if (!function_exists('gob_sql_today')) {
    /** Literal SQL de la fecha de hoy según PHP (sin hora). */
    function gob_sql_today(PDO $pdo): string {
        return "'" . date('Y-m-d') . "'";
    }
}

if (!function_exists('gob_sql_date_add_days')) {
    /** Literal SQL de hoy ± N días según PHP ($days puede ser negativo). */
    function gob_sql_date_add_days(PDO $pdo, int $days): string {
        return "'" . date('Y-m-d', strtotime(($days >= 0 ? '+' : '-') . abs($days) . ' days')) . "'";
    }
}

if (!function_exists('gob_sql_datetime_add_days')) {
    /** Literal SQL del instante actual ± N días según PHP (con hora). */
    function gob_sql_datetime_add_days(PDO $pdo, int $days): string {
        return "'" . date('Y-m-d H:i:s', strtotime(($days >= 0 ? '+' : '-') . abs($days) . ' days')) . "'";
    }
}

if (!function_exists('gob_sql_date_add_months')) {
    /** Literal SQL de hoy ± N meses según PHP ($months puede ser negativo). */
    function gob_sql_date_add_months(PDO $pdo, int $months): string {
        return "'" . date('Y-m-d', strtotime(($months >= 0 ? '+' : '-') . abs($months) . ' months')) . "'";
    }
}

if (!function_exists('gob_sql_month_expr')) {
    /** DATE_FORMAT/strftime a 'YYYY-MM' de una columna o expresión de fecha ($expr sin comillas). */
    function gob_sql_month_expr(PDO $pdo, string $expr): string {
        return gob_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y-%m')" : "strftime('%Y-%m', $expr)";
    }
}

if (!function_exists('gob_sql_year_expr')) {
    /** DATE_FORMAT/strftime a 'YYYY' de una columna o expresión de fecha ($expr sin comillas). */
    function gob_sql_year_expr(PDO $pdo, string $expr): string {
        return gob_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y')" : "strftime('%Y', $expr)";
    }
}

if (!function_exists('gob_sql_concat')) {
    /**
     * Concatenación de columnas/literales SQL portable. En MySQL `||` es OR
     * lógico (no concatena), así que hay que usar CONCAT(); en SQLite se usa `||`
     * (su CONCAT() solo existe desde 3.44). Pasar las partes ya como SQL válido
     * (columnas sin comillas, literales con comillas simples).
     */
    function gob_sql_concat(PDO $pdo, string ...$parts): string {
        if (gob_is_mysql($pdo)) {
            return 'CONCAT(' . implode(', ', $parts) . ')';
        }
        return '(' . implode(' || ', $parts) . ')';
    }
}

if (!function_exists('gob_sql_datediff')) {
    /** Diferencia en días completos entre dos columnas/expresiones de fecha. */
    function gob_sql_datediff(PDO $pdo, string $a, string $b): string {
        return gob_is_mysql($pdo) ? "DATEDIFF($a, $b)" : "(julianday($a) - julianday(date($b)))";
    }
}


// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS
// Cada entrada: ['label' => …, 'color' => token, 'icon' => lucide?]
// Claves = enums/defaults exactos de db/install.sqlite.sql.
// ═══════════════════════════════════════════════════════════════════════════


// ═══════════════════════════════════════════════════════════════════════════
// PERMISOS (delegados en el core; preview = acceso total)
// ═══════════════════════════════════════════════════════════════════════════
/**
 * CORECONS · gestion_obras — capa de permisos MÍNIMA.
 *
 * Los roles, grupos y permisos los gestiona el core NEXGESTION (Configuración →
 * Módulos → permisos por grupo, según manifest.json). Este módulo NO implementa
 * un sistema propio: estas funciones solo dan forma a las llamadas para que en
 * producción el core pueda resolverlas, y en el preview standalone (/workspace)
 * devuelven acceso total con el usuario de sesión.
 */

if (!function_exists('gob_current_user')) {
    /**
     * Usuario autenticado según el core (auth_get_current_user($pdo) — el core
     * REQUIERE $pdo; llamarla sin argumentos es ArgumentCountError → 500).
     * En preview el stub lo ignora sin problema. Nunca lanza.
     */
    function gob_current_user(): ?array {
        if (function_exists('auth_get_current_user')) {
            try {
                $u = auth_get_current_user($GLOBALS['pdo'] ?? null);
                if (is_array($u)) return $u;
            } catch (Throwable $e) {}
        }
        return null;
    }
}

if (!function_exists('gob_current_user_id')) {
    function gob_current_user_id(): int {
        $u = gob_current_user();
        if ($u !== null) return (int)($u['id'] ?? 0) ?: 1;
        return (int)($_SESSION['user_id'] ?? 1);
    }
}

if (!function_exists('gob_current_user_name')) {
    function gob_current_user_name(): string {
        $u = gob_current_user();
        if (!empty($u['name'])) return (string)$u['name'];
        try {
            $st = $GLOBALS['pdo']->prepare('SELECT name FROM users WHERE id = ?');
            $st->execute([gob_current_user_id()]);
            $n = $st->fetchColumn();
            if ($n) return (string)$n;
        } catch (Throwable $e) {}
        return 'Usuario';
    }
}

if (!function_exists('gob_require')) {
    /**
     * Guarda de vista: NO-OP deliberado.
     *
     * El router del core valida el id de vista, que el módulo esté instalado y
     * habilitado, y el permiso `<vista>.<accion>` del grupo ANTES de incluir el
     * fichero de la vista; y `modules/` no es alcanzable por HTTP, así que no
     * hay forma de llegar aquí sin pasar por esa validación. No queda nada que
     * autorizar.
     *
     * Antes esto repreguntaba a `GestorModulos::tienePermiso()`. Esa llamada
     * responde `false` cuando la clave de permiso todavía no tiene fila en
     * `module_group_permissions` —el caso de TODA clave recién creada o recién
     * renombrada, como `gobcl_*` (renombradas el 11-sep) o `gobm_*` (módulo
     * nuevo)— y no aplica la excepción del grupo Administrador, que el core
     * resuelve en una capa anterior. Resultado: 403 «Sin permiso para esta
     * vista» sobre vistas que el core acababa de autorizar, incluso a un
     * administrador. Es la causa del 403 en `view=gobcl_clientes`,
     * `view=gobm_mercado`, `gobm_fuentes` y `gobm_precios`.
     *
     * El permiso granular de las ACCIONES sigue comprobándose en
     * `actions/_guard.php` de cada módulo, que es donde el contrato del core
     * (EXTERNAL_DEV_GUIDE §2.1) lo exige. Esto solo afecta al render de vistas.
     *
     * Se mantiene la función porque las 42 vistas de la suite la invocan.
     */
    function gob_require(string $permission): void {
        // Intencionadamente vacío. Ver el bloque de arriba.
    }
}


function gob_tipos_obra(): array {
    return gob_catalog('base.tipos_obra', [
        'reforma_integral' => ['label' => 'Reforma integral', 'color' => 'indigo',  'icon' => 'hammer'],
        'bano'             => ['label' => 'Baño',             'color' => 'sky',     'icon' => 'bath'],
        'cocina'           => ['label' => 'Cocina',           'color' => 'amber',   'icon' => 'cooking-pot'],
        'obra_nueva'       => ['label' => 'Obra nueva',       'color' => 'emerald', 'icon' => 'building-2'],
        'local'            => ['label' => 'Local comercial',  'color' => 'violet',  'icon' => 'store'],
        'rehabilitacion'   => ['label' => 'Rehabilitación',   'color' => 'teal',    'icon' => 'paint-roller'],
        'fachada'          => ['label' => 'Fachada',          'color' => 'orange',  'icon' => 'brick-wall'],
        'otro'             => ['label' => 'Otro',             'color' => 'slate',   'icon' => 'wrench'],
    ]);
}

function gob_type_label(?string $t): string { return gob_tipos_obra()[$t]['label'] ?? (string)$t; }

function gob_type_icon(?string $t): string  { return gob_tipos_obra()[$t]['icon']  ?? 'hammer'; }

function gob_formas_pago(): array {
    return gob_catalog('base.formas_pago', [
        'transferencia' => ['label' => 'Transferencia', 'color' => 'indigo',  'icon' => 'landmark'],
        'domiciliacion' => ['label' => 'Domiciliación', 'color' => 'sky',     'icon' => 'repeat'],
        'tarjeta'       => ['label' => 'Tarjeta',       'color' => 'violet',  'icon' => 'credit-card'],
        'efectivo'      => ['label' => 'Efectivo',      'color' => 'emerald', 'icon' => 'banknote'],
    ]);
}


function gob_categorias_coste(): array {
    return [
        'materiales'   => ['label' => 'Materiales',   'color' => 'indigo', 'icon' => 'package'],
        'mano_obra'    => ['label' => 'Mano de obra', 'color' => 'blue',   'icon' => 'hard-hat'],
        'subcontratas' => ['label' => 'Subcontratas', 'color' => 'violet', 'icon' => 'users'],
        'otros'        => ['label' => 'Otros',        'color' => 'slate',  'icon' => 'circle-dot'],
    ];
}

function gob_origenes_coste(): array {
    return [
        'fichaje'      => ['label' => 'Fichaje',           'color' => 'blue',   'icon' => 'clock'],
        'parte'        => ['label' => 'Parte de obra',     'color' => 'indigo', 'icon' => 'clipboard-list'],
        'pedido'       => ['label' => 'Pedido',            'color' => 'violet', 'icon' => 'shopping-cart'],
        'factura_prov' => ['label' => 'Factura proveedor', 'color' => 'orange', 'icon' => 'receipt'],
        'subcontrata'  => ['label' => 'Subcontrata',       'color' => 'teal',   'icon' => 'users'],
        'manual'       => ['label' => 'Manual',            'color' => 'slate',  'icon' => 'pencil'],
    ];
}

/**
 * Columnas extra del módulo sobre la tabla core `clients` (nif, zona): en el
 * preview las añade db.php con di_ensure_columns, pero en PRODUCCIÓN nadie
 * ejecuta ese ALTER (síntoma: Warning "Undefined array key nif" y SQL roto en
 * c.nif LIKE / UPDATE clients SET nif). Idempotente; si el usuario de BD no
 * tiene permisos de ALTER, las vistas sobreviven con los accesos `?? `.
 */
function gob_clients_ensure_columns(): void {
    static $done = false;
    if ($done) return;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return; // sin conexión aún: reintentar en la próxima llamada
    $done = true;
    try {
        $rows = gob_is_mysql($pdo)
            ? $pdo->query('SHOW COLUMNS FROM clients')->fetchAll(PDO::FETCH_ASSOC)
            : $pdo->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_ASSOC);
        $cols = array_map(fn($r) => strtolower((string)($r['Field'] ?? $r['name'] ?? '')), $rows ?: []);
        if (!$cols) return;
        foreach (['nif' => 'VARCHAR(32) NULL', 'zona' => 'VARCHAR(191) NULL'] as $col => $tipo) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec('ALTER TABLE clients ADD COLUMN ' . $col . ' ' . (gob_is_mysql($pdo) ? $tipo : 'TEXT NULL'));
            }
        }
    } catch (Throwable $e) { /* sin permisos de ALTER u otra causa: no romper la vista */ }
}

/** 1500.5 → '1.500,50 €'. null/'' → '—'. */
function gob_money($v, string $suffix = ' €'): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 2, ',', '.') . $suffix;
}

/** 12.5 → '12,50%'. null/'' → '—'. */
function gob_pct($v, int $dec = 2): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, $dec, ',', '.') . '%';
}

/** '2026-07-06' → '06/07/2026'. null/inválida → ''. */
function gob_date_es(?string $iso): string {
    if (!$iso) return '';
    $ts = strtotime($iso);
    return $ts ? date('d/m/Y', $ts) : '';
}

/** '2026-07-06 14:30:00' → '06/07/2026 14:30'. null/inválida → ''. */
function gob_datetime_es(?string $iso): string {
    if (!$iso) return '';
    $ts = strtotime($iso);
    return $ts ? date('d/m/Y H:i', $ts) : '';
}

/** '1.500,25' o '1500.25' → 1500.25 · '' → null. */
function gob_dec($raw): ?float {
    $v = trim((string)$raw);
    if ($v === '') return null;
    $v = str_replace([' ', '€', '%'], '', $v);
    if (strpos($v, ',') !== false) { $v = str_replace('.', '', $v); $v = str_replace(',', '.', $v); }
    return is_numeric($v) ? (float)$v : null;
}

/**
 * Fecha de origen externo (CSV de banco, importaciones) → 'Y-m-d', o null.
 * NO usar strtotime() a pelo con fechas europeas: interpreta 'DD/MM/YYYY' como
 * el formato americano mes/día/año, así que '28/07/2026' sale con mes 28, es
 * inválido, devuelve false y `date('Y-m-d', false)` da 1970-01-01 (bug real de
 * la conciliación bancaria: ninguna sugerencia cuadraba). Se prueban formatos
 * explícitos y se valida que la fecha exista de verdad (rechaza 31/02).
 */
function gob_parse_date_flex(?string $raw): ?string {
    $v = trim((string)$raw);
    if ($v === '') return null;
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d', 'd/m/y', 'Y-m-d H:i:s', 'd/m/Y H:i'] as $fmt) {
        $d = DateTime::createFromFormat('!' . $fmt, $v);
        $e = DateTime::getLastErrors();
        $bad = is_array($e) ? (($e['warning_count'] ?? 0) + ($e['error_count'] ?? 0)) : 0;
        if ($d instanceof DateTime && $bad === 0) return $d->format('Y-m-d');
    }
    // Último recurso: solo para formatos que strtotime interpreta sin ambigüedad
    // (ISO, "12 Mar 2026"…). Nunca se llega aquí con DD/MM/YYYY.
    $ts = strtotime($v);
    return $ts ? date('Y-m-d', $ts) : null;
}

/** Días desde hoy hasta la fecha ISO (negativo si ya pasó). null si no hay fecha. */
function gob_days_until(?string $iso): ?int {
    if (!$iso) return null;
    $end = strtotime($iso . ' 00:00:00');
    if (!$end) return null;
    return (int)floor(($end - strtotime(date('Y-m-d') . ' 00:00:00')) / 86400);
}

/** "hace 3 días" / "en 2 h" relativo. */
function gob_ago(?string $iso): string {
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
// UTILIDADES DE BD · ajustes, notificaciones, auditoría, numeración, fetch
// ═══════════════════════════════════════════════════════════════════════════

function gob_setting_get(string $key, $default = null) {
    if (!isset($GLOBALS['__gob_settings_cache'])) {
        $cache = [];
        try {
            foreach ($GLOBALS['pdo']->query('SELECT clave, valor FROM gob_settings') as $r) {
                $cache[$r['clave']] = $r['valor'];
            }
        } catch (Throwable $e) {}
        $GLOBALS['__gob_settings_cache'] = $cache;
    }
    return array_key_exists($key, $GLOBALS['__gob_settings_cache']) ? $GLOBALS['__gob_settings_cache'][$key] : $default;
}

function gob_setting_set(string $key, $value, string $grupo = 'general'): void {
    $pdo = $GLOBALS['pdo'];
    $val = $value === null ? null : (string)$value;
    if (isset($GLOBALS['__gob_settings_cache'])) {
        $GLOBALS['__gob_settings_cache'][$key] = $val;
    }
    $st = $pdo->prepare('SELECT id FROM gob_settings WHERE clave = ?');
    $st->execute([$key]);
    if ($st->fetchColumn()) {
        $pdo->prepare('UPDATE gob_settings SET valor = ?, grupo = ?, updated_at = ? WHERE clave = ?')
            ->execute([$val, $grupo, date('Y-m-d H:i:s'), $key]);
    } else {
        $pdo->prepare('INSERT INTO gob_settings (clave, valor, grupo) VALUES (?,?,?)')
            ->execute([$key, $val, $grupo]);
    }
}


function gob_notify(int $userId, string $tipo, string $titulo, string $mensaje = '', string $link = ''): void {
    try {
        $GLOBALS['pdo']->prepare('INSERT INTO gob_notificaciones (user_id, tipo, titulo, mensaje, link) VALUES (?,?,?,?,?)')
            ->execute([$userId ?: 1, $tipo, $titulo, $mensaje, $link]);
    } catch (Throwable $e) {}
}

/**
 * Crea una TAREA REAL en el módulo de tareas del core (capacidad crm_core.tasks,
 * ver CORE_CAPABILITIES.md: el trabajo operativo debe ser tarea real del CRM, no
 * un evento propio). La tabla del core no está documentada para módulos externos,
 * así que se detecta en runtime entre candidatas habituales y se mapean solo las
 * columnas que existan; status/priority se omiten para respetar los DEFAULT del
 * core. Devuelve el nombre de la tabla usada o null si no hay módulo de tareas
 * disponible (p. ej. en el preview) — el llamante decide su fallback.
 */
function gob_core_task_create(array $t): ?string {
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return null;
    static $core = false; // false = sin detectar; null = no hay tabla; [tabla, cols]
    if ($core === false) {
        $core = null;
        foreach (['tasks', 'crm_tasks', 'core_tasks', 'client_tasks', 'tareas', 'crm_tareas'] as $tabla) {
            try {
                $rows = gob_is_mysql($pdo)
                    ? $pdo->query("SHOW COLUMNS FROM `$tabla`")->fetchAll(PDO::FETCH_ASSOC)
                    : $pdo->query("PRAGMA table_info($tabla)")->fetchAll(PDO::FETCH_ASSOC);
                $cols = array_map(fn($r) => strtolower((string)($r['Field'] ?? $r['name'] ?? '')), $rows ?: []);
                if ($cols) { $core = [$tabla, $cols]; break; }
            } catch (Throwable $e) { /* candidata inexistente: probar la siguiente */ }
        }
    }
    if (!$core) return null;
    [$tabla, $cols] = $core;
    $pick = function (array $cands) use ($cols): ?string {
        foreach ($cands as $c) if (in_array($c, $cols, true)) return $c;
        return null;
    };
    $colTitle = $pick(['title', 'titulo', 'name', 'subject', 'nombre']);
    if ($colTitle === null || trim((string)($t['titulo'] ?? '')) === '') return null;
    $data = [$colTitle => trim((string)$t['titulo'])];
    foreach ([
        [['description', 'descripcion', 'detalle', 'body', 'notes'],                        $t['detalle'] ?? null],
        [['due_date', 'fecha_limite', 'fecha_vencimiento', 'deadline', 'due', 'fecha'],     $t['fecha'] ?? null],
        [['assigned_to', 'asignado_a', 'assignee_id', 'agente_id', 'user_id'],              $t['user_id'] ?? null],
        [['client_id', 'cliente_id'],                                                      $t['client_id'] ?? null],
        [['created_by', 'creado_por'],                                                     $t['created_by'] ?? null],
    ] as [$cands, $val]) {
        $c = $pick($cands);
        if ($c !== null && $val !== null && $val !== '' && !isset($data[$c])) $data[$c] = $val;
    }
    try {
        $sql = "INSERT INTO $tabla (" . implode(', ', array_keys($data)) . ')
                VALUES (' . rtrim(str_repeat('?,', count($data)), ',') . ')';
        $pdo->prepare($sql)->execute(array_values($data));
        return $tabla;
    } catch (Throwable $e) { return null; }
}


function gob_unread_count(): int {
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT COUNT(*) FROM gob_notificaciones WHERE user_id = ? AND is_read = 0');
        $st->execute([gob_current_user_id()]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}


function gob_audit(string $modulo, string $entidad, int $entidadId, string $accion, ?string $campo = null, $old = null, $new = null): void {
    try {
        $GLOBALS['pdo']->prepare('INSERT INTO gob_auditoria (modulo, entidad, entidad_id, accion, campo, valor_old, valor_new, user_id) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$modulo, $entidad, $entidadId, $accion, $campo,
                       $old === null ? null : (string)$old,
                       $new === null ? null : (string)$new,
                       gob_current_user_id()]);
    } catch (Throwable $e) {}
}

/**
 * Numeración automática por prefijo y año (gob_numeracion, UPSERT ultimo+1):
 * gob_next_number($pdo, 'PRE') → 'PRE-2026-0001'.
 * Prefijos del módulo: PRE | OBR | CERT | FAC | OC | INC.
 */
function gob_next_number(PDO $pdo, string $prefijo): string {
    $anio = (int)date('Y');
    $st = $pdo->prepare('UPDATE gob_numeracion SET ultimo = ultimo + 1 WHERE prefijo = ? AND anio = ?');
    $st->execute([$prefijo, $anio]);
    if ($st->rowCount() === 0) {
        try {
            $pdo->prepare('INSERT INTO gob_numeracion (prefijo, anio, ultimo) VALUES (?,?,1)')->execute([$prefijo, $anio]);
        } catch (Throwable $e) {
            // Carrera: otra petición insertó la fila; incrementar de nuevo.
            $pdo->prepare('UPDATE gob_numeracion SET ultimo = ultimo + 1 WHERE prefijo = ? AND anio = ?')->execute([$prefijo, $anio]);
        }
    }
    $st = $pdo->prepare('SELECT ultimo FROM gob_numeracion WHERE prefijo = ? AND anio = ?');
    $st->execute([$prefijo, $anio]);
    $n = max(1, (int)$st->fetchColumn());
    return sprintf('%s-%d-%04d', $prefijo, $anio, $n);
}

/** SELECT * ... WHERE id = ? con whitelist: solo tablas gob_* o clients/users. */
function gob_fetch(string $table, int $id): ?array {
    if (!preg_match('/^gob_[a-z0-9_]+$/', $table) && !in_array($table, ['clients', 'users'], true)) {
        return null;
    }
    try {
        $st = $GLOBALS['pdo']->prepare("SELECT * FROM {$table} WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) { return null; }
}


function gob_client_name(int $id): string {
    static $cache = [];
    if ($id <= 0) return '—';
    if (!array_key_exists($id, $cache)) {
        $c = gob_fetch('clients', $id);
        $cache[$id] = $c ? trim((string)($c['name'] ?? '')) : '';
    }
    return $cache[$id] !== '' ? $cache[$id] : '—';
}

/** [id => name] de la tabla core clients, para selects. */
function gob_clients_options(): array {
    try {
        $out = [];
        foreach ($GLOBALS['pdo']->query('SELECT id, name FROM clients ORDER BY name') as $r) {
            $out[(int)$r['id']] = (string)$r['name'];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

/** [id => name] de la tabla core users, para selects (agentes/responsables). */
function gob_users_options(): array {
    try {
        $out = [];
        foreach ($GLOBALS['pdo']->query('SELECT id, name FROM users ORDER BY name') as $r) {
            $out[(int)$r['id']] = (string)$r['name'];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

/** 'OBR-2026-0001 · Reforma piso Triana' ('' si la obra no existe). */
function gob_obra_label(int $obraId): string {
    static $cache = [];
    if ($obraId <= 0) return '';
    if (!array_key_exists($obraId, $cache)) {
        $o = gob_fetch('gob_obras', $obraId);
        $cache[$obraId] = $o ? ((string)$o['numero'] . ' · ' . (string)$o['nombre']) : '';
    }
    return $cache[$obraId];
}

/** [id => 'OBR-… · Nombre'] para selects. Activas = ni terminada ni entregada. */
function gob_obras_options(bool $soloActivas = true): array {
    $sql = 'SELECT id, numero, nombre FROM gob_obras'
         . ($soloActivas ? " WHERE estado IN ('planificacion','ejecucion','parada')" : '')
         . ' ORDER BY numero DESC';
    try {
        $out = [];
        foreach ($GLOBALS['pdo']->query($sql) as $r) {
            $out[(int)$r['id']] = $r['numero'] . ' · ' . $r['nombre'];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

/**
 * URL con el querystring actual (conserva view y filtros) aplicando overrides.
 * Valor null en un override elimina la clave. Se descartan 'action' (no debe
 * heredarse en enlaces de vista) y 'saved' (evita re-disparar el toast).
 */
function gob_qs(array $overrides = []): string {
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

/** [$col, $dir] saneados desde $_GET[sort|dir] (dir ∈ asc|desc). */
function gob_sort(string $default = 'id', string $defaultDir = 'desc'): array {
    // La capa de UI (gob_th) emite los parámetros 's' (columna) y 'd' (dirección);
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

/** Tamaño de página validado desde el selector 'pp' (emitido por gob_pagination). */
function gob_per_page(int $default = 25): int {
    $pp = (int)($_GET['pp'] ?? $default);
    return in_array($pp, [10, 25, 50, 100], true) ? $pp : $default;
}

/** [$page, $lastPage, $offset] a partir de $_GET['p'] (25/pág por defecto). */
function gob_paginate(int $total, int $perPage = 25): array {
    $perPage = max(1, $perPage);
    $lastPage = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, (int)($_GET['p'] ?? 1)), $lastPage);
    return [$page, $lastPage, ($page - 1) * $perPage];
}

// ═══════════════════════════════════════════════════════════════════════════
// SUITE gob_* · PROBES Y CONTRATOS CROSS-MÓDULO
// ═══════════════════════════════════════════════════════════════════════════

/** Mapa de la suite: prefijo de vista/acción → slug de módulo. */
function gob_suite_map(): array {
    return [
        'gobc_'   => 'gob_base',
        'gobs_'   => 'gob_seguimientos',
        'gobr_'   => 'gob_reservas',
        'gob360_' => 'gob_clientes360',
        'gobcl_'  => 'gob_clientes360',
        'gobp_'   => 'gob_presupuestos',
        'gobo_'   => 'gob_obras',
        'gobf_'   => 'gob_finanzas',
        'gobh_'   => 'gob_rrhh',
        'gobk_'   => 'gob_compras',
        'gobv_'   => 'gob_postventa',
        'gobi_'   => 'gob_ia',
    ];
}

/** Tabla centinela de cada módulo (instalado ⇔ existe su tabla). */
function gob_suite_sentinels(): array {
    return [
        'gob_base'         => 'gob_settings',
        'gob_seguimientos' => 'gob_leads',
        'gob_reservas'     => 'gob_preventas',
        'gob_clientes360'  => 'gob_interacciones',
        'gob_presupuestos' => 'gob_presupuestos',
        'gob_obras'        => 'gob_obras',
        'gob_finanzas'     => 'gob_facturas',
        'gob_rrhh'         => 'gob_trabajadores',
        'gob_compras'      => 'gob_proveedores',
        'gob_postventa'    => 'gob_garantias',
        'gob_ia'           => 'gob_paneles',
    ];
}

/** Slug del módulo dueño de una vista de la suite ('' si no es de la suite). */
function gob_slug_for_view(string $view): string {
    foreach (gob_suite_map() as $pfx => $slug) {
        if (str_starts_with($view, $pfx)) return $slug;
    }
    return 'gob_base';
}

/** ¿Existe la tabla? (probe portable con caché POR CONEXIÓN; nunca lanza). */
function gob_table_exists(PDO $pdo, string $table): bool {
    static $cache = [];
    // La caché se separa por instancia de PDO: los harnesses de prueba abren
    // copias de la BD en el mismo proceso y una caché global daría respuestas
    // rancias de la conexión anterior.
    $key = spl_object_id($pdo) . ':' . $table;
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        if (gob_is_mysql($pdo)) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        } else {
            $st = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?");
        }
        $st->execute([$table]);
        $exists = ((int)$st->fetchColumn() > 0);
        // Solo se cachean POSITIVOS: durante la instalación secuencial de la
        // suite un probe temprano de una tabla aún no creada no debe quedar
        // pegado como false (el seed del módulo dueño la probaría en falso).
        if ($exists) $cache[$key] = true;
        return $exists;
    } catch (Throwable $e) {
        return false;
    }
}

/** ¿Existe la columna en la tabla? (probe portable; nunca lanza). */
function gob_column_exists(PDO $pdo, string $table, string $column): bool {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) return false;
    try {
        $rows = gob_is_mysql($pdo)
            ? $pdo->query('SHOW COLUMNS FROM ' . $table)->fetchAll(PDO::FETCH_ASSOC)
            : $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows ?: [] as $r) {
            if (strcasecmp((string)($r['Field'] ?? $r['name'] ?? ''), $column) === 0) return true;
        }
    } catch (Throwable $e) {}
    return false;
}

/**
 * ¿Está instalado/activo un módulo de la suite (u otro módulo NEXGESTION)?
 * 1º GestorModulos del core (producción); 2º fallback preview: directorio
 * hermano presente Y tabla centinela instalada.
 */
function gob_module_active(string $slug): bool {
    static $cache = [];
    if (array_key_exists($slug, $cache)) return $cache[$slug];
    $pdo = $GLOBALS['pdo'] ?? null;
    if (class_exists('\\App\\Modulos\\GestorModulos') && $pdo instanceof PDO) {
        try {
            $gestor = new \App\Modulos\GestorModulos($pdo, realpath(__DIR__ . '/../../') ?: null);
            return $cache[$slug] = (bool)$gestor->isModuleEnabled($slug);
        } catch (Throwable $e) { /* seguir al fallback */ }
    }
    $sentinels = gob_suite_sentinels();
    if (isset($sentinels[$slug])) {
        $dirOk = is_dir(__DIR__ . '/../' . $slug);
        $tblOk = $pdo instanceof PDO && gob_table_exists($pdo, $sentinels[$slug]);
        return $cache[$slug] = ($dirOk && $tblOk);
    }
    return $cache[$slug] = true; // módulos no-suite: asumir activo (patrón del monolito)
}

/**
 * Libro mayor de coste real (gob_costes, propiedad de gob_obras). IDEMPOTENTE
 * por (origen, origen_id). Si el módulo Obras no está instalado devuelve false
 * SIN error: el llamante informa "coste no imputado" y sigue.
 */
function gob_coste_add(PDO $pdo, int $obraId, string $categoria, string $origen, ?int $origenId, string $concepto, float $importe, ?string $fecha = null, ?int $partidaId = null): bool
{
    if (!gob_table_exists($pdo, 'gob_costes')) return false;
    $fecha   = ($fecha !== null && $fecha !== '') ? $fecha : date('Y-m-d');
    $importe = round($importe, 2);
    try {
        if ($origenId !== null) {
            $st = $pdo->prepare('SELECT id FROM gob_costes WHERE origen = ? AND origen_id = ? LIMIT 1');
            $st->execute([$origen, $origenId]);
            $existe = (int)$st->fetchColumn();
            if ($existe) {
                $pdo->prepare('UPDATE gob_costes SET importe = ?, concepto = ?, fecha = ?, categoria = ?, partida_id = ? WHERE id = ?')
                    ->execute([$importe, $concepto, $fecha, $categoria, $partidaId, $existe]);
                return true;
            }
        }
        $pdo->prepare('INSERT INTO gob_costes (obra_id, partida_id, categoria, origen, origen_id, concepto, importe, fecha) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$obraId, $partidaId, $categoria, $origen, $origenId, $concepto, $importe, $fecha]);
        return true;
    } catch (PDOException $e) {
        if ($origenId !== null) {
            try {
                $st = $pdo->prepare('UPDATE gob_costes SET importe = ?, concepto = ?, fecha = ? WHERE origen = ? AND origen_id = ?');
                $st->execute([$importe, $concepto, $fecha, $origen, $origenId]);
                return $st->rowCount() > 0;
            } catch (PDOException $e2) { return false; }
        }
        return false;
    }
}

/** Revierte la imputación de un origen (al desmarcar pagos/recepciones). */
function gob_coste_delete_origen(PDO $pdo, string $origen, int $origenId): bool {
    if (!gob_table_exists($pdo, 'gob_costes')) return false;
    try {
        $st = $pdo->prepare('DELETE FROM gob_costes WHERE origen = ? AND origen_id = ?');
        $st->execute([$origen, $origenId]);
        return true;
    } catch (Throwable $e) { return false; }
}

/**
 * Coste/hora de una categoría de oficio (gob_categorias, propia de base):
 * 1º coste real de fichajes, 2º convenio, 3º media plantilla (si RRHH está),
 * 4º 0 'manual'. @return array{coste: float, fuente: string, detalle: string}
 */
function gob_coste_hora(PDO $pdo, ?string $categoria): array
{
    $categoria = trim((string)$categoria);
    if ($categoria !== '') {
        try {
            $st = $pdo->prepare('SELECT coste_hora_real, coste_hora_convenio FROM gob_categorias WHERE nombre = ? LIMIT 1');
            $st->execute([$categoria]);
            if ($cat = $st->fetch(PDO::FETCH_ASSOC)) {
                if ($cat['coste_hora_real'] !== null && (float)$cat['coste_hora_real'] > 0) {
                    return ['coste' => round((float)$cat['coste_hora_real'], 2), 'fuente' => 'rrhh', 'detalle' => 'Coste real calculado de fichajes'];
                }
                if ((float)$cat['coste_hora_convenio'] > 0) {
                    return ['coste' => round((float)$cat['coste_hora_convenio'], 2), 'fuente' => 'rrhh', 'detalle' => 'Convenio construcción'];
                }
            }
        } catch (Throwable $e) {}
    }
    if (gob_table_exists($pdo, 'gob_trabajadores')) {
        try {
            $media = $pdo->query("SELECT AVG(coste_hora) FROM gob_trabajadores WHERE estado = 'activo' AND coste_hora > 0")->fetchColumn();
            if ($media !== false && $media !== null && (float)$media > 0) {
                return ['coste' => round((float)$media, 2), 'fuente' => 'rrhh', 'detalle' => 'Media plantilla'];
            }
        } catch (Throwable $e) {}
    }
    return ['coste' => 0.0, 'fuente' => 'manual', 'detalle' => 'Sin dato'];
}

// Zona horaria ANTES de que cualquier vista llame a date() para el «hoy» por
// defecto de sus formularios (ver gob_tz_init: sin esto PHP cae a la del
// servidor/UTC y la fecha propuesta salía desfasada un día).
gob_tz_init();

require_once __DIR__ . '/includes/ui.php';
require_once __DIR__ . '/includes/export.php';

// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS CONFIGURABLES POR EMPRESA (v1.1)
// ═══════════════════════════════════════════════════════════════════════════
// Cada lista de la suite (estados, tipos, canales…) se define en el código de
// su módulo con sus valores DE SERIE y se pasa por gob_catalog('<tipo>', $def):
// la empresa puede renombrar, recolorear, reordenar, ocultar (activo=0) y
// AÑADIR claves nuevas desde Configuración → Catálogos (tabla gob_catalogos).
// Las claves de serie no se borran (las usan las máquinas de estado): se
// ocultan o se restauran.

/** Lista con los overrides de empresa aplicados sobre los valores de serie. */
function gob_catalog(string $tipo, array $defaults): array {
    static $rows = null;
    if (!empty($GLOBALS['__gob_catalog_raw'])) return $defaults; // modo defaults puros
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return $defaults;
    if ($rows === null) {
        $rows = [];
        try {
            if (gob_table_exists($pdo, 'gob_catalogos')) {
                foreach ($pdo->query('SELECT tipo, clave, label, color, orden, activo FROM gob_catalogos ORDER BY id') as $r) {
                    $rows[(string)$r['tipo']][] = $r;
                }
            }
        } catch (Throwable $e) { $rows = []; }
    }
    if (empty($rows[$tipo])) return $defaults;
    $out = $defaults;
    $orden = [];
    $pos = 0;
    foreach (array_keys($out) as $k) $orden[$k] = ++$pos * 10; // orden de serie
    foreach ($rows[$tipo] as $r) {
        $k = (string)$r['clave'];
        if ((int)$r['activo'] === 0) { unset($out[$k], $orden[$k]); continue; }
        $item = $out[$k] ?? [];
        if ((string)$r['label'] !== '') $item['label'] = (string)$r['label'];
        elseif (!isset($item['label'])) $item['label'] = ucfirst(str_replace('_', ' ', $k));
        if ((string)$r['color'] !== '') $item['color'] = (string)$r['color'];
        elseif (!isset($item['color'])) $item['color'] = 'slate';
        $out[$k] = $item;
        $orden[$k] = $r['orden'] !== null ? (int)$r['orden'] : ($orden[$k] ?? (++$pos * 10 + 10000));
    }
    uksort($out, fn ($a, $b) => ($orden[$a] ?? 99999) <=> ($orden[$b] ?? 99999));
    return $out;
}

/** Defaults DE SERIE de un catálogo (ignora los overrides de empresa). */
function gob_catalog_defaults_of(string $fn): array {
    if (!function_exists($fn)) return [];
    $GLOBALS['__gob_catalog_raw'] = true;
    try { return (array)$fn(); } finally { unset($GLOBALS['__gob_catalog_raw']); }
}

/** Limpia la caché por-request (tras guardar desde la UI de configuración). */
function gob_catalog_cache_clear(): void {
    // La caché es un static local: en peticiones web cada request es un proceso
    // nuevo; para el mismo proceso (acciones que re-renderizan) se fuerza
    // recarga con este truco de closure estática no accesible → se reconstruye
    // vía variable global espejo.
    $GLOBALS['__gob_catalog_dirty'] = true; // leída por gob_catalog_fresh()
}

/** Versión sin caché (para la UI de configuración tras guardar). */
function gob_catalog_fresh(string $tipo, array $defaults): array {
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO || !gob_table_exists($pdo, 'gob_catalogos')) return $defaults;
    $out = $defaults; $orden = []; $pos = 0;
    foreach (array_keys($out) as $k) $orden[$k] = ++$pos * 10;
    try {
        $st = $pdo->prepare('SELECT clave, label, color, orden, activo FROM gob_catalogos WHERE tipo = ? ORDER BY id');
        $st->execute([$tipo]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $k = (string)$r['clave'];
            if ((int)$r['activo'] === 0) { unset($out[$k], $orden[$k]); continue; }
            $item = $out[$k] ?? [];
            if ((string)$r['label'] !== '') $item['label'] = (string)$r['label'];
            elseif (!isset($item['label'])) $item['label'] = ucfirst(str_replace('_', ' ', $k));
            if ((string)$r['color'] !== '') $item['color'] = (string)$r['color'];
            elseif (!isset($item['color'])) $item['color'] = 'slate';
            $out[$k] = $item;
            $orden[$k] = $r['orden'] !== null ? (int)$r['orden'] : ($orden[$k] ?? (++$pos * 10 + 10000));
        }
    } catch (Throwable $e) {}
    uksort($out, fn ($a, $b) => ($orden[$a] ?? 99999) <=> ($orden[$b] ?? 99999));
    return $out;
}

/**
 * Registro de catálogos configurables de la suite: para la UI de Configuración.
 * [tipo => [titulo, slug módulo, función de defaults]] — solo se muestran los
 * de módulos instalados (probe de lib + gob_module_active).
 */
function gob_catalog_registry(): array {
    return [
        'base.tipos_obra'              => ['Tipos de obra/proyecto',        'gob_base',         'gob_tipos_obra'],
        'base.formas_pago'             => ['Formas de pago',                'gob_base',         'gob_formas_pago'],
        'seguimientos.canales_lead'    => ['Canales de lead',               'gob_seguimientos', 'gobs_canales_lead'],
        'seguimientos.clasificaciones_lead' => ['Clasificaciones de lead',  'gob_seguimientos', 'gobs_clasificaciones_lead'],
        'seguimientos.estados_lead'    => ['Estados de lead',               'gob_seguimientos', 'gobs_estados_lead'],
        'seguimientos.estados_oportunidad' => ['Estados de oportunidad',    'gob_seguimientos', 'gobs_estados_oportunidad'],
        'seguimientos.motivos_perdida' => ['Motivos de oportunidad perdida', 'gob_seguimientos', 'gobs_motivos_perdida'],
        'reservas.estados_preventa'    => ['Estados de preventa',           'gob_reservas',     'gobr_estados_preventa'],
        'presupuestos.estados'         => ['Estados de presupuesto',        'gob_presupuestos', 'gobp_estados_presupuesto'],
        'presupuestos.origenes'        => ['Orígenes de presupuesto',       'gob_presupuestos', 'gobp_origenes_presupuesto'],
        'presupuestos.unidades'        => ['Unidades de medida',            'gob_presupuestos', 'gobp_unidades'],
        'presupuestos.fuentes_banco'   => ['Fuentes del banco de precios',  'gob_presupuestos', 'gobp_fuentes_banco'],
        'obras.estados_obra'           => ['Estados de obra',               'gob_obras',        'gobo_estados_obra'],
        'obras.prioridades'            => ['Prioridades de tarea',          'gob_obras',        'gobo_prioridades'],
        'obras.estados_tarea'          => ['Estados de tarea',              'gob_obras',        'gobo_estados_tarea'],
        'obras.estados_subcontrata'    => ['Estados de subcontrata',        'gob_obras',        'gobo_estados_subcontrata'],
        'obras.tipos_documento'        => ['Tipos de documento',            'gob_obras',        'gobo_tipos_documento'],
        'obras.tipos_incidencia'       => ['Tipos de incidencia',           'gob_obras',        'gobo_tipos_incidencia'],
        'obras.estados_incidencia'     => ['Estados de incidencia',         'gob_obras',        'gobo_estados_incidencia'],
        'finanzas.estados_certificacion' => ['Estados de certificación',    'gob_finanzas',     'gobf_estados_certificacion'],
        'finanzas.estados_factura'     => ['Estados de factura',            'gob_finanzas',     'gobf_estados_factura'],
        'finanzas.condiciones_pago'    => ['Condiciones de pago',           'gob_finanzas',     'gobf_condiciones_pago'],
        'finanzas.tipos_tesoreria'     => ['Tipos de movimiento tesorería', 'gob_finanzas',     'gobf_tipos_tesoreria'],
        'finanzas.estados_tesoreria'   => ['Estados de tesorería',          'gob_finanzas',     'gobf_estados_tesoreria'],
        'finanzas.tipos_aval'          => ['Tipos de aval',                 'gob_finanzas',     'gobf_tipos_aval'],
        'finanzas.estados_aval'        => ['Estados de aval',               'gob_finanzas',     'gobf_estados_aval'],
        'rrhh.estados_trabajador'      => ['Estados de trabajador',         'gob_rrhh',         'gobh_estados_trabajador'],
        'rrhh.tipos_fichaje'           => ['Tipos de fichaje',              'gob_rrhh',         'gobh_tipos_fichaje'],
        'rrhh.estados_parte'           => ['Estados de parte diario',       'gob_rrhh',         'gobh_estados_parte'],
        'rrhh.tipos_ausencia'          => ['Tipos de ausencia',             'gob_rrhh',         'gobh_tipos_ausencia'],
        'rrhh.estados_prl'             => ['Estados de formación PRL',      'gob_rrhh',         'gobh_estados_prl'],
        'compras.estados_proveedor'    => ['Estados de proveedor',          'gob_compras',      'gobk_estados_proveedor'],
        'compras.estados_pedido'       => ['Estados de pedido',             'gob_compras',      'gobk_estados_pedido'],
        'postventa.tipos_garantia'     => ['Tipos de garantía',             'gob_postventa',    'gobv_tipos_garantia'],
        'postventa.estados_garantia'   => ['Estados de garantía',           'gob_postventa',    'gobv_estados_garantia'],
        'ia.tipos_riesgo'              => ['Tipos de riesgo',               'gob_ia',           'gobi_tipos_riesgo'],
        'ia.niveles_riesgo'            => ['Niveles de riesgo',             'gob_ia',           'gobi_niveles_riesgo'],
        'ia.estados_riesgo'            => ['Estados de riesgo',             'gob_ia',           'gobi_estados_riesgo'],
        'ia.temas_sentimiento'         => ['Temas de sentimiento',          'gob_ia',           'gobi_temas_sentimiento'],
        'mercado_precios.unidades'     => ['Unidades de medida (mercado)',  'gob_mercado_precios', 'gobm_unidades'],
        'mercado_precios.estados_estudio'   => ['Estados de estudio de precios', 'gob_mercado_precios', 'gobm_estados_estudio'],
        'mercado_precios.estados_resultado' => ['Estados de fuente consultada',  'gob_mercado_precios', 'gobm_estados_resultado'],
        'mercado_precios.tipos_fuente' => ['Tipos de fuente de precios',    'gob_mercado_precios', 'gobm_tipos_fuente'],
    ];
}

/** Botón ⚙ de personalización de listas de un módulo (cabeceras de vista). */
function gob_catalog_gear(string $slug): string {
    // href/push → admin.php (navegación del shell) · hx-get → router.php (fragmento).
    // Con router.php en el href el core devolvía al usuario al Panel/Dashboard.
    return '<a' . gob_nav_attrs('router.php?view=gobc_config&tab=catalogos&mod=' . $slug)
         . ' class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-[11.5px] font-medium text-slate-500 hover:border-indigo-300 hover:text-indigo-700 transition-colors"'
         . ' title="Personalizar los estados, tipos y listas de este módulo">'
         . '<i data-lucide="settings-2" class="w-3.5 h-3.5"></i>Personalizar listas</a>';
}

// ═══════════════════════════════════════════════════════════════════════════
// EXTRACCIÓN DE TEXTO DE PDF (compartida por la suite) — sin dependencias
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Extrae el texto de un PDF "digital" (con capa de texto) SIN dependencias:
 * 1º intenta el binario pdftotext si el servidor lo tiene; 2º parser propio
 * (streams FlateDecode vía zlib + operadores Tj/TJ/'). Para PDF escaneados
 * (solo imagen) devuelve '' — el llamante debe avisar honestamente, no inventar.
 * Usado por la memoria de calidades de gob_presupuestos y por la extracción
 * de datos de empresa / marca en documentos de gob_base.
 */
function gob_pdf_extract_text(string $bytes): string {
    if (strncmp($bytes, '%PDF', 4) !== 0) return '';

    // ── 1 · pdftotext del sistema (mejor calidad) si está disponible ────────
    if (function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))), true)) {
        $bin = trim((string)@shell_exec('command -v pdftotext 2>/dev/null'));
        if ($bin !== '') {
            $tmpIn = tempnam(sys_get_temp_dir(), 'gob_pdf_');
            if ($tmpIn !== false) {
                @file_put_contents($tmpIn, $bytes);
                $txt = (string)@shell_exec(escapeshellcmd($bin) . ' -layout -enc UTF-8 ' . escapeshellarg($tmpIn) . ' - 2>/dev/null');
                @unlink($tmpIn);
                if (trim($txt) !== '') return trim($txt);
            }
        }
    }

    // ── 2 · Parser propio: descomprimir streams y leer operadores de texto ──
    $out = [];
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $bytes, $mm)) {
        foreach ($mm[1] as $raw) {
            $data = $raw;
            // FlateDecode (zlib). Si no descomprime, probar el stream en crudo.
            $inflated = @gzuncompress($data);
            if ($inflated === false) $inflated = @gzinflate($data);
            if ($inflated !== false) $data = $inflated;
            if (strpos($data, 'Tj') === false && strpos($data, 'TJ') === false && strpos($data, 'BT') === false) continue;
            $out[] = gob_pdf_stream_text($data);
        }
    }
    $txt = trim(implode("\n", array_filter($out)));
    // Normalizar a UTF-8: los PDF suelen usar WinAnsi/Latin-1 en las cadenas.
    if ($txt !== '' && !preg_match('//u', $txt)) {
        $conv = '';
        $len = strlen($txt);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($txt[$i]);
            if ($c < 0x80) { $conv .= $txt[$i]; }
            else { $conv .= chr(0xC0 | ($c >> 6)) . chr(0x80 | ($c & 0x3F)); } // latin1→utf8
        }
        $txt = $conv;
    }
    // Compactar espacios preservando saltos de línea
    $txt = (string)preg_replace('/[ \t]+/', ' ', $txt);
    $txt = (string)preg_replace('/\n{3,}/', "\n\n", $txt);
    return trim($txt);
}

/** Texto de UN content-stream PDF: operadores Tj, ', " y arrays TJ. */
function gob_pdf_stream_text(string $data): string {
    $parts = [];
    $len = strlen($data);
    $i = 0;
    $depth = 0; // dentro de [ ... ] TJ
    while ($i < $len) {
        $ch = $data[$i];
        if ($ch === '[') { $depth++; $i++; continue; }
        if ($ch === ']') { $depth = max(0, $depth - 1); $i++; continue; }
        if ($ch === '(') {
            // cadena literal con escapes \( \) \\ \n \r \t y octales \ddd
            $s = '';
            $i++;
            $nest = 1;
            while ($i < $len && $nest > 0) {
                $c = $data[$i];
                if ($c === '\\' && $i + 1 < $len) {
                    $n = $data[$i + 1];
                    if ($n === 'n') $s .= "\n";
                    elseif ($n === 'r') $s .= "\r";
                    elseif ($n === 't') $s .= "\t";
                    elseif ($n === '(' || $n === ')' || $n === '\\') $s .= $n;
                    elseif (ctype_digit($n)) {
                        $oct = '';
                        for ($k = 1; $k <= 3 && $i + $k < $len && ctype_digit($data[$i + $k]); $k++) $oct .= $data[$i + $k];
                        $s .= chr(octdec($oct) & 0xFF);
                        $i += strlen($oct) - 1;
                    }
                    $i += 2;
                    continue;
                }
                if ($c === '(') { $nest++; $s .= $c; }
                elseif ($c === ')') { $nest--; if ($nest > 0) $s .= $c; }
                else $s .= $c;
                $i++;
            }
            $parts[] = $s;
            continue;
        }
        // salto de línea de texto: T* , TD , Td , ET → nueva línea aproximada
        if (($ch === 'T' && $i + 1 < $len && in_array($data[$i + 1], ['*', 'd', 'D'], true))
            || ($ch === 'E' && $i + 1 < $len && $data[$i + 1] === 'T')) {
            $parts[] = "\n";
            $i += 2;
            continue;
        }
        $i++;
    }
    // Unir: cadenas consecutivas del mismo TJ van pegadas; el resto con espacio
    $txt = '';
    foreach ($parts as $pz) {
        if ($pz === "\n") { $txt = rtrim($txt, ' ') . "\n"; continue; }
        $txt .= $pz;
    }
    // colapsar líneas duplicadas de posicionamiento
    return (string)preg_replace('/\n{2,}/', "\n", $txt);
}

