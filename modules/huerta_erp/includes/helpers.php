<?php
/**
 * Grupo Huerta · huerta_erp — Helpers compartidos del fork de reformas.
 * Catálogos de todos los dominios (claves EXACTAS del esquema hue_*), formato
 * es-ES (dinero, porcentajes, fechas), ajustes, notificaciones, auditoría,
 * numeración automática, fetch seguro por whitelist, opciones de selects y
 * utilidades de listados (querystring, orden, paginación).
 *
 * Convención: UI en español, fechas DD/MM/YYYY y dinero 1.500,00 € en pantalla;
 * en BD siempre ISO (Y-m-d) y decimales con punto. Prefijo hue_ en funciones y
 * tablas. Los tokens de color de los catálogos los consumen hue_color_classes()
 * y hue_badge() de includes/ui.php.
 */

require_once __DIR__ . '/permissions.php';
// El core real (admin.php) provee estos ficheros en la raíz de la app; en el
// entorno de preview standalone (/workspace, sin el core) no existen y db.php
// aporta los stubs necesarios. Cargarlos solo si están presentes evita el
// Error fatal de require en preview sin alterar el comportamiento en producción.
// IMPORTANTE: db.php del core SIEMPRE primero — helpers/auth del core dependen
// de él ($pdo, constantes); cargarlos sin db.php provoca un fatal → 500 en las
// peticiones de acción que entran sin el bootstrap completo del shell.
foreach (['/db.php', '/helpers.php', '/auth.php', '/src/Modulos/GestorModulos.php'] as $__coreDep) {
    $__coreDepPath = dirname(__DIR__, 3) . $__coreDep;
    if (is_file($__coreDepPath)) {
        require_once $__coreDepPath;
    }
}
unset($__coreDep, $__coreDepPath);

// ═══════════════════════════════════════════════════════════════════════════
// RESPUESTA DE ACCIONES + RED DE SEGURIDAD ANTE FATALES
// ═══════════════════════════════════════════════════════════════════════════
// Los clientes huePost() hacen fetch con Accept: application/json. Para que
// NINGÚN paso posterior del core (re-render de la vista, hooks…) pueda romper
// la respuesta con un 500 HTML, las acciones emiten su JSON y cortan aquí
// mismo (convención soportada: «la acción emite su propio body → exit»).

if (!function_exists('hue_action_respond')) {
    /** Devuelve el array (flujo normal) o, si el cliente pide JSON, lo emite y corta. */
    function hue_action_respond(array $r): array {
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

if (!function_exists('hue_tz_init')) {
    /**
     * Fija una zona horaria EXPLICITA para el modulo. El servidor de produccion
     * tiene date.timezone = UTC, dos horas por detras de la hora peninsular: entre
     * medianoche y las 02:00 espanolas PHP seguia en el dia anterior, mientras el
     * motor de BD (NOW()/CURDATE()) usaba su propia zona. Resultado: una factura
     * creada el dia 27 podia quedar registrada como del 28. Ajustable por empresa
     * en hue_settings ('hue_timezone'); por defecto Europe/Madrid.
     */
    function hue_tz_init(): void {
        static $done = false;
        if ($done) return;
        $done = true;
        $tz = '';
        // Solo se consulta el ajuste si ya hay conexion: esto corre al cargar
        // helpers.php y puede no haberla todavia.
        if (($GLOBALS['pdo'] ?? null) instanceof PDO) {
            try { $tz = trim((string)hue_setting_get('hue_timezone', '')); } catch (Throwable $e) { $tz = ''; }
        }
        if ($tz === '') $tz = 'Europe/Madrid';
        if (in_array($tz, timezone_identifiers_list(), true)) {
            @date_default_timezone_set($tz);
        }
    }
}

if (!function_exists('hue_is_mysql')) {
    function hue_is_mysql(PDO $pdo): bool {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }
}

if (!function_exists('hue_sql_now')) {
    /** Expresión SQL del instante actual (para updated_at=..., etc). */
    function hue_sql_now(PDO $pdo): string {
        // Literal calculado en PHP, no el reloj del motor: asi la hora escrita
        // coincide con el «hoy» que ven los formularios (ver hue_tz_init()).
        hue_tz_init();
        return "'" . date('Y-m-d H:i:s') . "'";
    }
}

if (!function_exists('hue_sql_today')) {
    /** Expresión SQL de la fecha de hoy (sin hora). */
    function hue_sql_today(PDO $pdo): string {
        hue_tz_init();
        return "'" . date('Y-m-d') . "'";
    }
}

if (!function_exists('hue_sql_date_add_days')) {
    /** Expresión SQL de hoy ± N días ($days puede ser negativo). */
    function hue_sql_date_add_days(PDO $pdo, int $days): string {
        hue_tz_init();
        return "'" . date('Y-m-d', strtotime(($days >= 0 ? '+' : '-') . abs($days) . ' days')) . "'";
    }
}

if (!function_exists('hue_sql_datetime_add_days')) {
    /** Expresión SQL del instante actual ± N días (precisión de hora, no solo fecha). */
    function hue_sql_datetime_add_days(PDO $pdo, int $days): string {
        hue_tz_init();
        return "'" . date('Y-m-d H:i:s', strtotime(($days >= 0 ? '+' : '-') . abs($days) . ' days')) . "'";
    }
}

if (!function_exists('hue_sql_date_add_months')) {
    /** Expresión SQL de hoy ± N meses ($months puede ser negativo). */
    function hue_sql_date_add_months(PDO $pdo, int $months): string {
        hue_tz_init();
        return "'" . date('Y-m-d', strtotime(($months >= 0 ? '+' : '-') . abs($months) . ' months')) . "'";
    }
}

if (!function_exists('hue_sql_month_expr')) {
    /** DATE_FORMAT/strftime a 'YYYY-MM' de una columna o expresión de fecha ($expr sin comillas). */
    function hue_sql_month_expr(PDO $pdo, string $expr): string {
        return hue_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y-%m')" : "strftime('%Y-%m', $expr)";
    }
}

if (!function_exists('hue_sql_year_expr')) {
    /** DATE_FORMAT/strftime a 'YYYY' de una columna o expresión de fecha ($expr sin comillas). */
    function hue_sql_year_expr(PDO $pdo, string $expr): string {
        return hue_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y')" : "strftime('%Y', $expr)";
    }
}

if (!function_exists('hue_sql_concat')) {
    /**
     * Concatenación de columnas/literales SQL portable. En MySQL `||` es OR
     * lógico (no concatena), así que hay que usar CONCAT(); en SQLite se usa `||`
     * (su CONCAT() solo existe desde 3.44). Pasar las partes ya como SQL válido
     * (columnas sin comillas, literales con comillas simples).
     */
    function hue_sql_concat(PDO $pdo, string ...$parts): string {
        if (hue_is_mysql($pdo)) {
            return 'CONCAT(' . implode(', ', $parts) . ')';
        }
        return '(' . implode(' || ', $parts) . ')';
    }
}

if (!function_exists('hue_sql_datediff')) {
    /** Diferencia en días completos entre dos columnas/expresiones de fecha. */
    function hue_sql_datediff(PDO $pdo, string $a, string $b): string {
        return hue_is_mysql($pdo) ? "DATEDIFF($a, $b)" : "(julianday($a) - julianday(date($b)))";
    }
}


// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS
// Cada entrada: ['label' => …, 'color' => token, 'icon' => lucide?]
// Claves = enums/defaults exactos de db/install.sqlite.sql.
// ═══════════════════════════════════════════════════════════════════════════

// ── CRM comercial ────────────────────────────────────────────────────────────

function hue_canales_lead(): array {
    return [
        'web'        => ['label' => 'Web',         'color' => 'sky',     'icon' => 'globe'],
        'idealista'  => ['label' => 'Idealista',   'color' => 'lime',    'icon' => 'building-2'],
        'fotocasa'   => ['label' => 'Fotocasa',    'color' => 'violet',  'icon' => 'home'],
        'facebook'   => ['label' => 'Facebook',    'color' => 'blue',    'icon' => 'facebook'],
        'linkedin'   => ['label' => 'LinkedIn',    'color' => 'indigo',  'icon' => 'linkedin'],
        'instagram'  => ['label' => 'Instagram',   'color' => 'fuchsia', 'icon' => 'instagram'],
        'google_ads' => ['label' => 'Google Ads',  'color' => 'amber',   'icon' => 'search'],
        'meta_ads'   => ['label' => 'Meta Ads',    'color' => 'teal',    'icon' => 'megaphone'],
        'referido'   => ['label' => 'Referido',    'color' => 'emerald', 'icon' => 'handshake'],
        'manual'     => ['label' => 'Alta manual', 'color' => 'slate',   'icon' => 'pencil'],
    ];
}

function hue_tipos_obra(): array {
    return [
        'reforma_integral' => ['label' => 'Reforma integral', 'color' => 'indigo',  'icon' => 'hammer'],
        'bano'             => ['label' => 'Baño',             'color' => 'sky',     'icon' => 'bath'],
        'cocina'           => ['label' => 'Cocina',           'color' => 'amber',   'icon' => 'cooking-pot'],
        'obra_nueva'       => ['label' => 'Obra nueva',       'color' => 'emerald', 'icon' => 'building-2'],
        'local'            => ['label' => 'Local comercial',  'color' => 'violet',  'icon' => 'store'],
        'rehabilitacion'   => ['label' => 'Rehabilitación',   'color' => 'teal',    'icon' => 'paint-roller'],
        'fachada'          => ['label' => 'Fachada',          'color' => 'orange',  'icon' => 'brick-wall'],
        'otro'             => ['label' => 'Otro',             'color' => 'slate',   'icon' => 'wrench'],
    ];
}
function hue_type_label(?string $t): string { return hue_tipos_obra()[$t]['label'] ?? (string)$t; }
function hue_type_icon(?string $t): string  { return hue_tipos_obra()[$t]['icon']  ?? 'hammer'; }

function hue_clasificaciones_lead(): array {
    return [
        'caliente' => ['label' => 'Caliente', 'color' => 'red',   'icon' => 'flame'],
        'templado' => ['label' => 'Templado', 'color' => 'amber', 'icon' => 'thermometer'],
        'frio'     => ['label' => 'Frío',     'color' => 'sky',   'icon' => 'snowflake'],
    ];
}
function hue_estados_lead(): array {
    return [
        'nuevo'       => ['label' => 'Nuevo',       'color' => 'blue'],
        'contactado'  => ['label' => 'Contactado',  'color' => 'indigo'],
        'cualificado' => ['label' => 'Cualificado', 'color' => 'emerald'],
        'descartado'  => ['label' => 'Descartado',  'color' => 'slate'],
    ];
}

/** Etapas del pipeline por defecto (semilla y fallback si no hay tabla). */
function hue_etapas_pipeline_defaults(): array {
    return [
        'contacto'    => ['label' => 'Contacto',          'color' => 'slate',   'icon' => 'phone'],
        'visita'      => ['label' => 'Visita / Medición', 'color' => 'blue',    'icon' => 'map-pin'],
        'presupuesto' => ['label' => 'Presupuesto',       'color' => 'indigo',  'icon' => 'calculator'],
        'negociacion' => ['label' => 'Negociación',       'color' => 'amber',   'icon' => 'handshake'],
        'firma'       => ['label' => 'Firma',             'color' => 'emerald', 'icon' => 'pen-line'],
    ];
}

/**
 * Columnas extra del módulo sobre la tabla core `clients` (nif, zona): en el
 * preview las añade db.php con di_ensure_columns, pero en PRODUCCIÓN nadie
 * ejecuta ese ALTER (síntoma: Warning "Undefined array key nif" y SQL roto en
 * c.nif LIKE / UPDATE clients SET nif). Idempotente; si el usuario de BD no
 * tiene permisos de ALTER, las vistas sobreviven con los accesos `?? `.
 */
function hue_clients_ensure_columns(): void {
    static $done = false;
    if ($done) return;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return; // sin conexión aún: reintentar en la próxima llamada
    $done = true;
    try {
        $rows = hue_is_mysql($pdo)
            ? $pdo->query('SHOW COLUMNS FROM clients')->fetchAll(PDO::FETCH_ASSOC)
            : $pdo->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_ASSOC);
        $cols = array_map(fn($r) => strtolower((string)($r['Field'] ?? $r['name'] ?? '')), $rows ?: []);
        if (!$cols) return;
        foreach (['nif' => 'VARCHAR(32) NULL', 'zona' => 'VARCHAR(191) NULL'] as $col => $tipo) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec('ALTER TABLE clients ADD COLUMN ' . $col . ' ' . (hue_is_mysql($pdo) ? $tipo : 'TEXT NULL'));
            }
        }
    } catch (Throwable $e) { /* sin permisos de ALTER u otra causa: no romper la vista */ }
}

/** Crea la tabla hue_etapas si falta y la siembra con los valores por defecto. */
function hue_etapas_ensure(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $mysql = hue_is_mysql($pdo);
    $pdo->exec($mysql
        ? "CREATE TABLE IF NOT EXISTS hue_etapas (
             id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
             clave VARCHAR(191) NOT NULL UNIQUE,
             label VARCHAR(191) NOT NULL,
             color VARCHAR(32) NOT NULL DEFAULT 'slate',
             icon VARCHAR(64) NOT NULL DEFAULT 'circle',
             orden INT NOT NULL DEFAULT 0,
             activo TINYINT NOT NULL DEFAULT 1
           ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        : "CREATE TABLE IF NOT EXISTS hue_etapas (
             id INTEGER PRIMARY KEY AUTOINCREMENT,
             clave TEXT NOT NULL UNIQUE,
             label TEXT NOT NULL,
             color TEXT NOT NULL DEFAULT 'slate',
             icon TEXT NOT NULL DEFAULT 'circle',
             orden INTEGER NOT NULL DEFAULT 0,
             activo INTEGER NOT NULL DEFAULT 1
           )");
    if ((int)$pdo->query("SELECT COUNT(*) FROM hue_etapas")->fetchColumn() === 0) {
        $st = $pdo->prepare("INSERT INTO hue_etapas (clave, label, color, icon, orden) VALUES (?,?,?,?,?)");
        $i = 1; // orden = posición humana 1..N (etapa_save renumera igual)
        foreach (hue_etapas_pipeline_defaults() as $clave => $v) {
            $st->execute([$clave, $v['label'], $v['color'], $v['icon'], $i++]);
        }
    }
}

/**
 * Etapas del pipeline comercial (gestionables desde BD), en orden de avance.
 * Lee de hue_etapas; si no hay conexión o tabla, cae a los valores por defecto.
 */
function hue_etapas_pipeline(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return hue_etapas_pipeline_defaults();
    try {
        hue_etapas_ensure($pdo);
        $rows = $pdo->query("SELECT id, clave, label, color, icon, orden FROM hue_etapas WHERE activo = 1 ORDER BY orden, id")
                    ->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[$r['clave']] = ['id' => (int)$r['id'], 'label' => $r['label'], 'color' => $r['color'], 'icon' => $r['icon'], 'orden' => (int)$r['orden']];
        }
        return $cache = ($out ?: hue_etapas_pipeline_defaults());
    } catch (Throwable $e) {
        return hue_etapas_pipeline_defaults();
    }
}
function hue_estados_oportunidad(): array {
    return [
        'abierta' => ['label' => 'Abierta', 'color' => 'blue'],
        'ganada'  => ['label' => 'Ganada',  'color' => 'emerald'],
        'perdida' => ['label' => 'Perdida', 'color' => 'red'],
    ];
}

function hue_estados_preventa(): array {
    return [
        'pendiente'  => ['label' => 'Pendiente',  'color' => 'amber'],
        'confirmada' => ['label' => 'Confirmada', 'color' => 'emerald'],
        'cancelada'  => ['label' => 'Cancelada',  'color' => 'red'],
    ];
}
function hue_formas_pago(): array {
    return [
        'transferencia' => ['label' => 'Transferencia', 'color' => 'indigo',  'icon' => 'landmark'],
        'domiciliacion' => ['label' => 'Domiciliación', 'color' => 'sky',     'icon' => 'repeat'],
        'tarjeta'       => ['label' => 'Tarjeta',       'color' => 'violet',  'icon' => 'credit-card'],
        'efectivo'      => ['label' => 'Efectivo',      'color' => 'emerald', 'icon' => 'banknote'],
    ];
}

// ── Presupuestos de reforma ──────────────────────────────────────────────────────────

function hue_estados_presupuesto(): array {
    return [
        'borrador'  => ['label' => 'Borrador',  'color' => 'slate'],
        'enviado'   => ['label' => 'Enviado',   'color' => 'blue'],
        'aceptado'  => ['label' => 'Aceptado',  'color' => 'emerald'],
        'rechazado' => ['label' => 'Rechazado', 'color' => 'red'],
        'caducado'  => ['label' => 'Caducado',  'color' => 'orange'],
    ];
}
function hue_origenes_presupuesto(): array {
    return [
        'manual'    => ['label' => 'Manual',               'color' => 'slate',  'icon' => 'pencil'],
        'memoria'   => ['label' => 'Memoria de calidades', 'color' => 'violet', 'icon' => 'file-text'],
        'historial' => ['label' => 'Historial',            'color' => 'indigo', 'icon' => 'history'],
        'plantilla' => ['label' => 'Plantilla',            'color' => 'sky',    'icon' => 'layout-template'],
    ];
}

function hue_unidades(): array {
    return [
        'm2' => ['label' => 'm²'],
        'm3' => ['label' => 'm³'],
        'ml' => ['label' => 'm lineal'],
        'ud' => ['label' => 'unidad'],
        'h'  => ['label' => 'hora'],
        'kg' => ['label' => 'kg'],
        'pa' => ['label' => 'partida alzada'],
    ];
}

/** Fuente del precio consolidado — badge visible en CADA partida (regla dura §8). */
function hue_fuentes_precio(): array {
    return [
        'proveedor' => ['label' => 'Tarifa proveedor', 'color' => 'indigo', 'icon' => 'truck'],
        'rrhh'      => ['label' => 'Coste RRHH real',  'color' => 'violet', 'icon' => 'hard-hat'],
        'catalogo'  => ['label' => 'Catálogo propio',  'color' => 'sky',    'icon' => 'book-open'],
        'historial' => ['label' => 'Histórico',        'color' => 'teal',   'icon' => 'history'],
        'banco'     => ['label' => 'Banco de precios', 'color' => 'amber',  'icon' => 'database'],
        'manual'    => ['label' => 'Manual',           'color' => 'slate',  'icon' => 'pencil'],
    ];
}
function hue_fuentes_banco(): array {
    return [
        'propio' => ['label' => 'Propio', 'color' => 'emerald'],
        'bc3'    => ['label' => 'BC3',    'color' => 'indigo'],
        'fiebdc' => ['label' => 'FIEBDC', 'color' => 'violet'],
        'preoc'  => ['label' => 'PREOC',  'color' => 'orange'],
    ];
}

// ── Proyectos y obras ────────────────────────────────────────────────────────

function hue_estados_obra(): array {
    return [
        'planificacion' => ['label' => 'Planificación', 'color' => 'sky'],
        'ejecucion'     => ['label' => 'Ejecución',     'color' => 'blue'],
        'parada'        => ['label' => 'Parada',        'color' => 'amber'],
        'terminada'     => ['label' => 'Terminada',     'color' => 'emerald'],
        'entregada'     => ['label' => 'Entregada',     'color' => 'teal'],
    ];
}
function hue_prioridades(): array {
    return [
        'baja'    => ['label' => 'Baja',    'color' => 'slate'],
        'media'   => ['label' => 'Media',   'color' => 'blue'],
        'alta'    => ['label' => 'Alta',    'color' => 'orange'],
        'urgente' => ['label' => 'Urgente', 'color' => 'red'],
    ];
}
function hue_estados_tarea(): array {
    return [
        'pendiente'  => ['label' => 'Pendiente',  'color' => 'amber'],
        'en_curso'   => ['label' => 'En curso',   'color' => 'blue'],
        'completada' => ['label' => 'Completada', 'color' => 'emerald'],
    ];
}
function hue_estados_subcontrata(): array {
    return [
        'activa'     => ['label' => 'Activa',     'color' => 'emerald'],
        'finalizada' => ['label' => 'Finalizada', 'color' => 'slate'],
        'cancelada'  => ['label' => 'Cancelada',  'color' => 'red'],
    ];
}
function hue_tipos_documento(): array {
    return [
        'plano'       => ['label' => 'Plano',          'color' => 'indigo',  'icon' => 'pencil-ruler'],
        'licencia'    => ['label' => 'Licencia',       'color' => 'amber',   'icon' => 'stamp'],
        'contrato'    => ['label' => 'Contrato',       'color' => 'violet',  'icon' => 'file-signature'],
        'certificado' => ['label' => 'Certificado',    'color' => 'emerald', 'icon' => 'file-check'],
        'manual'      => ['label' => 'Manual técnico', 'color' => 'sky',     'icon' => 'book-open'],
        'otro'        => ['label' => 'Otro',           'color' => 'slate',   'icon' => 'file'],
    ];
}

function hue_ambitos_incidencia(): array {
    return [
        'obra'      => ['label' => 'Obra',      'color' => 'blue',   'icon' => 'hard-hat'],
        'postventa' => ['label' => 'Postventa', 'color' => 'violet', 'icon' => 'shield-check'],
    ];
}
function hue_tipos_incidencia(): array {
    return [
        'defecto_instalacion' => ['label' => 'Defecto de instalación', 'color' => 'orange'],
        'estructural'         => ['label' => 'Estructural',            'color' => 'red'],
        'acabados'            => ['label' => 'Acabados',               'color' => 'violet'],
        'humedades'           => ['label' => 'Humedades',              'color' => 'sky'],
        'suministro'          => ['label' => 'Suministro',             'color' => 'amber'],
        'seguridad'           => ['label' => 'Seguridad',              'color' => 'rose'],
        'otro'                => ['label' => 'Otro',                   'color' => 'slate'],
    ];
}
function hue_estados_incidencia(): array {
    return [
        'abierta'  => ['label' => 'Abierta',  'color' => 'blue'],
        'en_curso' => ['label' => 'En curso', 'color' => 'indigo'],
        'resuelta' => ['label' => 'Resuelta', 'color' => 'emerald'],
        'cerrada'  => ['label' => 'Cerrada',  'color' => 'slate'],
    ];
}

// ── Control financiero ───────────────────────────────────────────────────────

function hue_estados_certificacion(): array {
    return [
        'emitida'   => ['label' => 'Emitida',   'color' => 'blue'],
        'facturada' => ['label' => 'Facturada', 'color' => 'emerald'],
    ];
}
function hue_direcciones_factura(): array {
    return [
        'emitida'  => ['label' => 'Emitida',  'color' => 'indigo', 'icon' => 'arrow-up-right'],
        'recibida' => ['label' => 'Recibida', 'color' => 'orange', 'icon' => 'arrow-down-left'],
    ];
}
function hue_estados_factura(): array {
    return [
        'emitida'     => ['label' => 'Emitida',     'color' => 'blue'],
        'pagada'      => ['label' => 'Pagada',      'color' => 'emerald'],
        'vencida'     => ['label' => 'Vencida',     'color' => 'red'],
        'rectificada' => ['label' => 'Rectificada', 'color' => 'violet'],
    ];
}
function hue_condiciones_pago(): array {
    return [
        'a_entrega' => ['label' => 'A la entrega', 'color' => 'emerald'],
        'por_hito'  => ['label' => 'Por hito',     'color' => 'indigo'],
        '30_dias'   => ['label' => '30 días',      'color' => 'amber'],
        '60_dias'   => ['label' => '60 días',      'color' => 'orange'],
    ];
}

function hue_tipos_tesoreria(): array {
    return [
        'pago'     => ['label' => 'Pago',     'color' => 'rose',    'icon' => 'arrow-up-right'],
        'cobro'    => ['label' => 'Cobro',    'color' => 'emerald', 'icon' => 'arrow-down-left'],
        'deposito' => ['label' => 'Depósito', 'color' => 'sky',     'icon' => 'piggy-bank'],
    ];
}
function hue_estados_tesoreria(): array {
    return [
        'previsto'  => ['label' => 'Previsto',  'color' => 'sky'],
        'realizado' => ['label' => 'Realizado', 'color' => 'emerald'],
        'vencido'   => ['label' => 'Vencido',   'color' => 'red'],
    ];
}
function hue_tipos_aval(): array {
    return [
        'aval'             => ['label' => 'Aval',              'color' => 'indigo'],
        'fianza'           => ['label' => 'Fianza',            'color' => 'sky'],
        'garantia_bancaria'=> ['label' => 'Garantía bancaria', 'color' => 'violet'],
    ];
}
function hue_estados_aval(): array {
    return [
        'activo'   => ['label' => 'Activo',   'color' => 'emerald'],
        'renovado' => ['label' => 'Renovado', 'color' => 'blue'],
        'liberado' => ['label' => 'Liberado', 'color' => 'slate'],
    ];
}

function hue_categorias_coste(): array {
    return [
        'materiales'   => ['label' => 'Materiales',   'color' => 'indigo', 'icon' => 'package'],
        'mano_obra'    => ['label' => 'Mano de obra', 'color' => 'blue',   'icon' => 'hard-hat'],
        'subcontratas' => ['label' => 'Subcontratas', 'color' => 'violet', 'icon' => 'users'],
        'otros'        => ['label' => 'Otros',        'color' => 'slate',  'icon' => 'circle-dot'],
    ];
}
function hue_origenes_coste(): array {
    return [
        'parte'        => ['label' => 'Parte de obra',     'color' => 'indigo', 'icon' => 'clipboard-list'],
        'pedido'       => ['label' => 'Pedido',            'color' => 'violet', 'icon' => 'shopping-cart'],
        'factura_prov' => ['label' => 'Factura proveedor', 'color' => 'orange', 'icon' => 'receipt'],
        'subcontrata'  => ['label' => 'Subcontrata',       'color' => 'teal',   'icon' => 'users'],
        'manual'       => ['label' => 'Manual',            'color' => 'slate',  'icon' => 'pencil'],
    ];
}

// ── RRHH y partes ────────────────────────────────────────────────────────────

function hue_estados_trabajador(): array {
    return [
        'activo'   => ['label' => 'Activo',   'color' => 'emerald'],
        'baja'     => ['label' => 'Baja',     'color' => 'rose'],
        'inactivo' => ['label' => 'Inactivo', 'color' => 'slate'],
    ];
}
function hue_tipos_fichaje(): array {
    return [
        'normal' => ['label' => 'Normal', 'color' => 'blue'],
        'extra'  => ['label' => 'Extra',  'color' => 'orange'],
    ];
}
function hue_estados_parte(): array {
    return [
        'pendiente' => ['label' => 'Pendiente', 'color' => 'amber'],
        'validado'  => ['label' => 'Validado',  'color' => 'emerald'],
    ];
}
function hue_tipos_ausencia(): array {
    return [
        'vacaciones' => ['label' => 'Vacaciones', 'color' => 'sky'],
        'baja'       => ['label' => 'Baja',       'color' => 'rose'],
        'permiso'    => ['label' => 'Permiso',    'color' => 'violet'],
    ];
}
function hue_estados_prl(): array {
    return [
        'vigente'   => ['label' => 'Vigente',   'color' => 'emerald'],
        'caducada'  => ['label' => 'Caducada',  'color' => 'red'],
        'pendiente' => ['label' => 'Pendiente', 'color' => 'amber'],
    ];
}

// ── Compras y proveedores ────────────────────────────────────────────────────

function hue_estados_proveedor(): array {
    return [
        'activo'   => ['label' => 'Activo',   'color' => 'emerald'],
        'inactivo' => ['label' => 'Inactivo', 'color' => 'slate'],
    ];
}
/**
 * Auto-crea hue_categorias_material si el core aún no la instaló (el
 * install.*.sql del módulo solo se ejecuta al instalar/reinstalar; un módulo
 * ya instalado en producción no lo relanza solo). Idempotente y silenciosa:
 * una vez por proceso, nunca lanza.
 */
function hue_categorias_material_ensure_schema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo->query('SELECT 1 FROM hue_categorias_material LIMIT 1');
        return;
    } catch (Throwable $e) {}
    try {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $pdo->exec($mysql
            ? "CREATE TABLE IF NOT EXISTS hue_categorias_material (
                 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                 nombre VARCHAR(191) NOT NULL UNIQUE,
                 label VARCHAR(191) NOT NULL,
                 color VARCHAR(32) NOT NULL DEFAULT 'slate',
                 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
               ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            : "CREATE TABLE IF NOT EXISTS hue_categorias_material (
                 id INTEGER PRIMARY KEY AUTOINCREMENT,
                 nombre TEXT NOT NULL UNIQUE,
                 label TEXT NOT NULL,
                 color TEXT NOT NULL DEFAULT 'slate',
                 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
               )");
        $seed = $pdo->prepare('INSERT INTO hue_categorias_material (nombre, label, color) VALUES (?,?,?)');
        foreach ([
            ['estructura', 'Estructura', 'indigo'], ['albanileria', 'Albañilería', 'orange'],
            ['fontaneria', 'Fontanería', 'sky'], ['electricidad', 'Electricidad', 'amber'],
            ['carpinteria', 'Carpintería', 'teal'], ['pintura', 'Pintura', 'fuchsia'],
            ['aislamiento', 'Aislamiento', 'violet'], ['revestimientos', 'Revestimientos', 'lime'],
            ['general', 'General', 'slate'],
        ] as $s) {
            try { $seed->execute($s); } catch (Throwable $e) {}
        }
    } catch (Throwable $e) {}
}

/**
 * Categorías de material (hue_categorias_material), gestionables desde
 * Catálogo de precios (crear/editar/eliminar). 'nombre' es la clave estable
 * usada por hue_catalogo.categoria y hue_materiales.categoria; cacheada por
 * petición. Si la tabla no existe (aún) o está vacía, cae a 'general'.
 */
function hue_categorias_material(): array {
    if (!isset($GLOBALS['__go_cat_material_cache'])) {
        $pdo = $GLOBALS['pdo'];
        hue_categorias_material_ensure_schema($pdo);
        $cache = [];
        try {
            foreach ($pdo->query('SELECT nombre, label, color FROM hue_categorias_material ORDER BY label') as $r) {
                $cache[$r['nombre']] = ['label' => $r['label'], 'color' => $r['color'] ?: 'slate'];
            }
        } catch (Throwable $e) {}
        if (!$cache) $cache = ['general' => ['label' => 'General', 'color' => 'slate']];
        $GLOBALS['__go_cat_material_cache'] = $cache;
    }
    return $GLOBALS['__go_cat_material_cache'];
}
function hue_categorias_material_cache_clear(): void {
    unset($GLOBALS['__go_cat_material_cache']);
}
function hue_estados_pedido(): array {
    return [
        'borrador'  => ['label' => 'Borrador',  'color' => 'slate'],
        'enviado'   => ['label' => 'Enviado',   'color' => 'blue'],
        'recibido'  => ['label' => 'Recibido',  'color' => 'emerald'],
        'facturado' => ['label' => 'Facturado', 'color' => 'indigo'],
    ];
}

// ── Postventa y garantías ────────────────────────────────────────────────────

/** Garantías legales al entregar obra. Incluye 'meses' además de label/color. */
function hue_tipos_garantia(): array {
    return [
        'acabados'      => ['label' => 'Acabados (1 año)',           'color' => 'sky',    'meses' => 12],
        'instalaciones' => ['label' => 'Instalaciones (3 años)',     'color' => 'indigo', 'meses' => 36],
        'estructural'   => ['label' => 'Estructural (10 años · LOE)','color' => 'violet', 'meses' => 120],
    ];
}
function hue_estados_garantia(): array {
    return [
        'activa'  => ['label' => 'Activa',  'color' => 'emerald'],
        'vencida' => ['label' => 'Vencida', 'color' => 'red'],
    ];
}

// ── IA y analítica ───────────────────────────────────────────────────────────

function hue_tipos_riesgo(): array {
    return [
        'retraso'    => ['label' => 'Retraso',    'color' => 'amber',  'icon' => 'clock'],
        'sobrecoste' => ['label' => 'Sobrecoste', 'color' => 'rose',   'icon' => 'trending-up'],
        'calidad'    => ['label' => 'Calidad',    'color' => 'violet', 'icon' => 'shield-alert'],
    ];
}
function hue_niveles_riesgo(): array {
    return [
        'bajo'  => ['label' => 'Bajo',  'color' => 'emerald'],
        'medio' => ['label' => 'Medio', 'color' => 'amber'],
        'alto'  => ['label' => 'Alto',  'color' => 'red'],
    ];
}
function hue_estados_riesgo(): array {
    return [
        'activo'     => ['label' => 'Activo',     'color' => 'orange'],
        'gestionado' => ['label' => 'Gestionado', 'color' => 'emerald'],
    ];
}
function hue_demandas_mercado(): array {
    return [
        'alta'  => ['label' => 'Alta',  'color' => 'emerald'],
        'media' => ['label' => 'Media', 'color' => 'amber'],
        'baja'  => ['label' => 'Baja',  'color' => 'slate'],
    ];
}
function hue_sentimientos_cat(): array {
    return [
        'positivo' => ['label' => 'Positivo', 'color' => 'emerald', 'icon' => 'smile'],
        'negativo' => ['label' => 'Negativo', 'color' => 'red',     'icon' => 'frown'],
        'neutral'  => ['label' => 'Neutral',  'color' => 'slate',   'icon' => 'meh'],
    ];
}
function hue_temas_sentimiento(): array {
    return [
        'plazos'   => ['label' => 'Plazos',   'color' => 'amber'],
        'calidad'  => ['label' => 'Calidad',  'color' => 'violet'],
        'precio'   => ['label' => 'Precio',   'color' => 'indigo'],
        'trato'    => ['label' => 'Trato',    'color' => 'sky'],
        'limpieza' => ['label' => 'Limpieza', 'color' => 'teal'],
        'otro'     => ['label' => 'Otro',     'color' => 'slate'],
    ];
}

/** Widgets seleccionables de los paneles IA (hue_paneles.widgets_json). */
function hue_widgets_disponibles(): array {
    return [
        'ventas_mes'           => ['label' => 'Ventas del mes',        'icon' => 'trending-up'],
        'pipeline_valor'       => ['label' => 'Valor del pipeline',    'icon' => 'filter'],
        'costes_obra'          => ['label' => 'Costes por obra',       'icon' => 'euro'],
        'avance_obras'         => ['label' => 'Avance de obras',       'icon' => 'gauge'],
        'satisfaccion'         => ['label' => 'Satisfacción',          'icon' => 'smile'],
        'presupuestos_ratio'   => ['label' => 'Ratio de presupuestos', 'icon' => 'percent'],
        'tesoreria_neto'       => ['label' => 'Tesorería neta',        'icon' => 'wallet'],
        'incidencias_abiertas' => ['label' => 'Incidencias abiertas',  'icon' => 'triangle-alert'],
    ];
}

/** Dominios de reformas/administración del módulo (para paneles de integración y navegación). */
function hue_crm_modules(): array {
    return [
        'presupuestos' => ['name' => 'Presupuestos de reforma', 'icon' => 'calculator',   'view' => 'hue_presupuestos'],
        'proyectos'    => ['name' => 'Obras',                   'icon' => 'hard-hat',     'view' => 'hue_proyectos'],
        'financiero'   => ['name' => 'Control financiero',      'icon' => 'euro',         'view' => 'hue_finanzas'],
        'cobros'       => ['name' => 'Tesorería y cobros',      'icon' => 'wallet',       'view' => 'hue_tesoreria'],
        'rrhh'         => ['name' => 'Trabajadores y partes',   'icon' => 'id-card',      'view' => 'hue_trabajadores'],
        'compras'      => ['name' => 'Materiales · Compras',    'icon' => 'shopping-cart','view' => 'hue_proveedores'],
        'config'       => ['name' => 'Configuración',           'icon' => 'settings',     'view' => 'hue_config'],
    ];
}

// ═══════════════════════════════════════════════════════════════════════════
// FORMATO es-ES
// ═══════════════════════════════════════════════════════════════════════════

/** 1500.5 → '1.500,50 €'. null/'' → '—'. */
function hue_money($v, string $suffix = ' €'): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 2, ',', '.') . $suffix;
}
/** 12.5 → '12,50%'. null/'' → '—'. */
function hue_pct($v, int $dec = 2): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, $dec, ',', '.') . '%';
}
/** '2026-07-06' → '06/07/2026'. null/inválida → ''. */
function hue_date_es(?string $iso): string {
    if (!$iso) return '';
    $ts = strtotime($iso);
    return $ts ? date('d/m/Y', $ts) : '';
}
/** '2026-07-06 14:30:00' → '06/07/2026 14:30'. null/inválida → ''. */
function hue_datetime_es(?string $iso): string {
    if (!$iso) return '';
    $ts = strtotime($iso);
    return $ts ? date('d/m/Y H:i', $ts) : '';
}
/** '1.500,25' o '1500.25' → 1500.25 · '' → null. */
function hue_dec($raw): ?float {
    $v = trim((string)$raw);
    if ($v === '') return null;
    $v = str_replace([' ', '€', '%'], '', $v);
    if (strpos($v, ',') !== false) { $v = str_replace('.', '', $v); $v = str_replace(',', '.', $v); }
    return is_numeric($v) ? (float)$v : null;
}
/** Días desde hoy hasta la fecha ISO (negativo si ya pasó). null si no hay fecha. */
function hue_days_until(?string $iso): ?int {
    if (!$iso) return null;
    $end = strtotime($iso . ' 00:00:00');
    if (!$end) return null;
    return (int)floor(($end - strtotime(date('Y-m-d') . ' 00:00:00')) / 86400);
}
/** "hace 3 días" / "en 2 h" relativo. */
function hue_ago(?string $iso): string {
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

function hue_setting_get(string $key, $default = null) {
    if (!isset($GLOBALS['__go_settings_cache'])) {
        $cache = [];
        try {
            foreach ($GLOBALS['pdo']->query('SELECT clave, valor FROM hue_settings') as $r) {
                $cache[$r['clave']] = $r['valor'];
            }
        } catch (Throwable $e) {}
        $GLOBALS['__go_settings_cache'] = $cache;
    }
    return array_key_exists($key, $GLOBALS['__go_settings_cache']) ? $GLOBALS['__go_settings_cache'][$key] : $default;
}
function hue_setting_set(string $key, $value, string $grupo = 'general'): void {
    $pdo = $GLOBALS['pdo'];
    $val = $value === null ? null : (string)$value;
    if (isset($GLOBALS['__go_settings_cache'])) {
        $GLOBALS['__go_settings_cache'][$key] = $val;
    }
    $st = $pdo->prepare('SELECT id FROM hue_settings WHERE clave = ?');
    $st->execute([$key]);
    if ($st->fetchColumn()) {
        $pdo->prepare('UPDATE hue_settings SET valor = ?, grupo = ?, updated_at = ? WHERE clave = ?')
            ->execute([$val, $grupo, date('Y-m-d H:i:s'), $key]);
    } else {
        $pdo->prepare('INSERT INTO hue_settings (clave, valor, grupo) VALUES (?,?,?)')
            ->execute([$key, $val, $grupo]);
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// PORTAL DEL CLIENTE · CÓDIGO DE ACCESO
// ═══════════════════════════════════════════════════════════════════════════
// El portal público (alias huerta/portal) entraba con un selector que listaba a
// TODOS los clientes y no pedía contraseña: cualquiera con la URL podía entrar
// como cualquier cliente y hasta aceptar un presupuesto en su nombre. Ahora se
// pide email + código. El código se deriva de un secreto del módulo y del id
// del cliente (HMAC): no hace falta tabla nueva ni migración, y se puede
// mostrar/copiar desde la ficha del cliente en el CRM. Rotar el secreto
// (ajuste hue_portal_secret) invalida todos los códigos a la vez.

if (!function_exists('hue_portal_secret')) {
    /** Secreto del portal; se genera la primera vez y se guarda en hue_settings. */
    function hue_portal_secret(): string {
        $sec = (string)hue_setting_get('hue_portal_secret', '');
        if ($sec === '') {
            try { $sec = bin2hex(random_bytes(32)); } catch (Throwable $e) { $sec = bin2hex((string)mt_rand() . microtime()); }
            try { hue_setting_set('hue_portal_secret', $sec, 'portal'); } catch (Throwable $e) {}
        }
        return $sec;
    }
}

if (!function_exists('hue_portal_codigo')) {
    /**
     * Código de acceso del cliente al portal: 8 caracteres en mayúsculas sin
     * los que se confunden al dictarlo (0/O, 1/I, etc.).
     */
    function hue_portal_codigo(int $clientId): string {
        if ($clientId <= 0) return '';
        $alfabeto = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // 32 símbolos, sin 0 1 I O
        $raw = hash_hmac('sha256', 'portal|' . $clientId, hue_portal_secret(), true);
        $cod = '';
        for ($i = 0; $i < 8; $i++) {
            $cod .= $alfabeto[ord($raw[$i]) % 32];
        }
        return $cod;
    }
}

if (!function_exists('hue_portal_codigo_valido')) {
    /** Comprobación en tiempo constante del código de un cliente. */
    function hue_portal_codigo_valido(int $clientId, string $codigo): bool {
        $codigo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
        if ($clientId <= 0 || $codigo === '') return false;
        return hash_equals(hue_portal_codigo($clientId), $codigo);
    }
}

function hue_notify(int $userId, string $tipo, string $titulo, string $mensaje = '', string $link = ''): void {
    try {
        $GLOBALS['pdo']->prepare('INSERT INTO hue_notificaciones (user_id, tipo, titulo, mensaje, link) VALUES (?,?,?,?,?)')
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
function hue_core_task_create(array $t): ?string {
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return null;
    static $core = false; // false = sin detectar; null = no hay tabla; [tabla, cols]
    if ($core === false) {
        $core = null;
        foreach (['tasks', 'crm_tasks', 'core_tasks', 'client_tasks', 'tareas', 'crm_tareas'] as $tabla) {
            try {
                $rows = hue_is_mysql($pdo)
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

function hue_unread_count(): int {
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT COUNT(*) FROM hue_notificaciones WHERE user_id = ? AND is_read = 0');
        $st->execute([hue_current_user_id()]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

function hue_audit(string $modulo, string $entidad, int $entidadId, string $accion, ?string $campo = null, $old = null, $new = null): void {
    try {
        $GLOBALS['pdo']->prepare('INSERT INTO hue_auditoria (modulo, entidad, entidad_id, accion, campo, valor_old, valor_new, user_id) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$modulo, $entidad, $entidadId, $accion, $campo,
                       $old === null ? null : (string)$old,
                       $new === null ? null : (string)$new,
                       hue_current_user_id()]);
    } catch (Throwable $e) {}
}

/**
 * Numeración automática por prefijo y año (hue_numeracion, UPSERT ultimo+1):
 * hue_next_number($pdo, 'PRE') → 'PRE-2026-0001'.
 * Prefijos del módulo: PRE | OBR | CERT | FAC | OC | INC.
 */
function hue_next_number(PDO $pdo, string $prefijo): string {
    $anio = (int)date('Y');
    $st = $pdo->prepare('UPDATE hue_numeracion SET ultimo = ultimo + 1 WHERE prefijo = ? AND anio = ?');
    $st->execute([$prefijo, $anio]);
    if ($st->rowCount() === 0) {
        try {
            $pdo->prepare('INSERT INTO hue_numeracion (prefijo, anio, ultimo) VALUES (?,?,1)')->execute([$prefijo, $anio]);
        } catch (Throwable $e) {
            // Carrera: otra petición insertó la fila; incrementar de nuevo.
            $pdo->prepare('UPDATE hue_numeracion SET ultimo = ultimo + 1 WHERE prefijo = ? AND anio = ?')->execute([$prefijo, $anio]);
        }
    }
    $st = $pdo->prepare('SELECT ultimo FROM hue_numeracion WHERE prefijo = ? AND anio = ?');
    $st->execute([$prefijo, $anio]);
    $n = max(1, (int)$st->fetchColumn());
    return sprintf('%s-%d-%04d', $prefijo, $anio, $n);
}

/** SELECT * ... WHERE id = ? con whitelist: solo tablas hue_* o clients/users. */
function hue_fetch(string $table, int $id): ?array {
    if (!preg_match('/^hue_[a-z0-9_]+$/', $table) && !in_array($table, ['clients', 'users'], true)) {
        return null;
    }
    try {
        $st = $GLOBALS['pdo']->prepare("SELECT * FROM {$table} WHERE id = ?");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) { return null; }
}

function hue_client_name(int $id): string {
    static $cache = [];
    if ($id <= 0) return '—';
    if (!array_key_exists($id, $cache)) {
        $c = hue_fetch('clients', $id);
        $cache[$id] = $c ? trim((string)($c['name'] ?? '')) : '';
    }
    return $cache[$id] !== '' ? $cache[$id] : '—';
}
/** [id => name] de la tabla core clients, para selects. */
function hue_clients_options(): array {
    try {
        $out = [];
        foreach ($GLOBALS['pdo']->query('SELECT id, name FROM clients ORDER BY name') as $r) {
            $out[(int)$r['id']] = (string)$r['name'];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}
/** [id => name] de la tabla core users, para selects (agentes/responsables). */
function hue_users_options(): array {
    try {
        $out = [];
        foreach ($GLOBALS['pdo']->query('SELECT id, name FROM users ORDER BY name') as $r) {
            $out[(int)$r['id']] = (string)$r['name'];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

/**
 * ¿Está activo un módulo? Los dominios internos del módulo (hue_crm_modules)
 * forman parte de este mismo módulo y siempre están activos; para slugs de
 * otros módulos NEXGESTION delega en core_module_active() si el core lo
 * expone, y si no existe se asume activo.
 */
function hue_module_active(string $slug): bool {
    if (isset(hue_crm_modules()[$slug])) {
        return true;
    }
    if (function_exists('core_module_active')) {
        return (bool)core_module_active($slug);
    }
    return true;
}

/** 'OBR-2026-0001 · Reforma piso Rambla Nova' ('' si la obra no existe). */
function hue_obra_label(int $obraId): string {
    static $cache = [];
    if ($obraId <= 0) return '';
    if (!array_key_exists($obraId, $cache)) {
        $o = hue_fetch('hue_obras', $obraId);
        $cache[$obraId] = $o ? ((string)$o['numero'] . ' · ' . (string)$o['nombre']) : '';
    }
    return $cache[$obraId];
}
/** [id => 'OBR-… · Nombre'] para selects. Activas = ni terminada ni entregada. */
function hue_obras_options(bool $soloActivas = true): array {
    $sql = 'SELECT id, numero, nombre FROM hue_obras'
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

// ═══════════════════════════════════════════════════════════════════════════
// AYUDAS DE LISTADO · querystring, orden, paginación
// ═══════════════════════════════════════════════════════════════════════════

/**
 * URL con el querystring actual (conserva view y filtros) aplicando overrides.
 * Valor null en un override elimina la clave. Se descartan 'action' (no debe
 * heredarse en enlaces de vista) y 'saved' (evita re-disparar el toast).
 */
function hue_qs(array $overrides = []): string {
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
function hue_sort(string $default = 'id', string $defaultDir = 'desc'): array {
    // La capa de UI (hue_th) emite los parámetros 's' (columna) y 'd' (dirección);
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

/** Tamaño de página validado desde el selector 'pp' (emitido por hue_pagination). */
function hue_per_page(int $default = 25): int {
    $pp = (int)($_GET['pp'] ?? $default);
    return in_array($pp, [10, 25, 50, 100], true) ? $pp : $default;
}

/** [$page, $lastPage, $offset] a partir de $_GET['p'] (25/pág por defecto). */
function hue_paginate(int $total, int $perPage = 25): array {
    $perPage = max(1, $perPage);
    $lastPage = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, (int)($_GET['p'] ?? 1)), $lastPage);
    return [$page, $lastPage, ($page - 1) * $perPage];
}

// ═══════════════════════════════════════════════════════════════════════════
// FACTURACIÓN DEL CORE · Grupo Huerta no factura desde el módulo
// ═══════════════════════════════════════════════════════════════════════════

if (!function_exists('hue_core_facturacion_url')) {
    /**
     * URL de la facturación del CORE (las facturas a cliente se emiten allí,
     * nunca en el módulo). Vista configurable con el ajuste
     * `core_facturacion_vista` (por defecto `invoices`). $params se añaden
     * como querystring (p. ej. ['client_id' => 7]).
     */
    function hue_core_facturacion_url(array $params = []): string {
        $vista = preg_replace('/[^a-z_]/', '', strtolower((string)hue_setting_get('core_facturacion_vista', '')));
        // Mismo destino que la portada/contabilidad (tec_ajustes.facturacion_vista) si aquí no se fijó
        if ($vista === '' && function_exists('tec_ajuste') && ($GLOBALS['pdo'] ?? null) instanceof PDO) {
            $vista = preg_replace('/[^a-z_]/', '', (string)tec_ajuste($GLOBALS['pdo'], 'facturacion_vista', ''));
        }
        if ($vista === '') $vista = 'invoices';
        $qs = '';
        foreach ($params as $k => $v) {
            if ($v === null || $v === '') continue;
            $qs .= '&' . rawurlencode((string)$k) . '=' . rawurlencode((string)$v);
        }
        return 'router.php?view=' . $vista . $qs;
    }
}

// Zona horaria explícita ANTES de que vistas y acciones usen date(): así el
// «hoy» de los formularios y los literales de fecha que van a la BD hablan de
// la misma zona. Se ejecuta una sola vez (hue_tz_init es idempotente).
hue_tz_init();
