<?php
/**
 * CAPTACIÓN DE VEHÍCULOS — Helpers de infraestructura compartidos.
 * Catálogos del dominio (combustibles, cambios, tipos de documento, tipos de
 * operación), estados de ciclo de vida configurables (tabla cv_estados),
 * formato es-ES (dinero, fechas, km), ajustes, historial de cambios,
 * subida de ficheros (fotos/documentos), fetch seguro por whitelist y
 * utilidades de listados (querystring, orden, paginación).
 *
 * Convención: UI en español, fechas DD/MM/YYYY y dinero 1.500,00 € en pantalla;
 * en BD siempre ISO (Y-m-d) y decimales con punto. Prefijo cv_ en funciones y
 * tablas. Los tokens de color los consumen cv_color_classes() y cv_badge()
 * de includes/ui.php.
 */

// Versión del módulo (debe coincidir con manifest.json). Se expone al navegador
// como window.CAPTACION_VERSION para poder comprobar qué build se está sirviendo.
if (!defined('CV_VERSION')) define('CV_VERSION', '1.5.19');

require_once __DIR__ . '/permissions.php';
// El core real (admin.php) provee estos ficheros en la raíz de la app; en el
// entorno de preview standalone (/workspace, sin el core) no existen y db.php
// aporta los stubs necesarios. db.php del core SIEMPRE primero.
//
// Cada dependencia se carga SOLO si de verdad falta, comprobando un símbolo que
// ella define — no basta con `require_once`. Motivo real (producción, 29-jul):
// si el core ya incluyó `auth.php` por una ruta que resuelve distinto (enlaces
// simbólicos, rutas relativas con otro cwd), `require_once` no lo reconoce como
// el mismo fichero, lo vuelve a ejecutar y su `session_start()` se dispara con
// la página ya empezada → «session_start(): Session cannot be started after
// headers have already been sent», repetido en cada fragmento HTMX de la página.
// Comprobar el símbolo es inmune a cómo se resolvió la ruta.
$__coreDeps = [
    '/db.php'                       => static fn(): bool => isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO,
    '/helpers.php'                  => static fn(): bool => function_exists('s'),
    '/auth.php'                     => static fn(): bool => function_exists('auth_get_current_user'),
    '/src/Modulos/GestorModulos.php' => static fn(): bool => class_exists('\\App\\Modulos\\GestorModulos'),
];
foreach ($__coreDeps as $__coreDep => $__yaCargado) {
    if ($__yaCargado()) continue;
    $__coreDepPath = dirname(__DIR__, 3) . $__coreDep;
    if (is_file($__coreDepPath)) {
        require_once $__coreDepPath;
    }
}
unset($__coreDeps, $__coreDep, $__yaCargado, $__coreDepPath);

// ── Filtro del aviso de sesión del core ─────────────────────────────────────
// `auth.php` del core llama a `session_start()` sin garantizar que sea antes de
// cualquier salida; cuando el módulo consulta al usuario con la página ya
// empezada, PHP imprime «session_start(): Session cannot be started after
// headers have already been sent» EN MEDIO de la pantalla (se veía repetido
// entre los bloques del formulario de captación).
//
// No se puede arreglar desde un módulo —el arreglo es mover `session_start()`
// al principio del arranque del core—, así que aquí se filtra ESE aviso
// concreto y solo ese: cualquier otro error o aviso se delega al manejador que
// hubiera antes, o al de PHP, sin alterarlo.
if (empty($GLOBALS['__cv_session_notice_filter'])) {
    $GLOBALS['__cv_session_notice_filter'] = true;
    $__cvPrevHandler = set_error_handler(static function ($no, $msg, $file = null, $line = null) use (&$__cvPrevHandler) {
        if (($no === E_WARNING || $no === E_NOTICE || $no === E_DEPRECATED)
            && stripos((string)$msg, 'session_start') !== false
            && stripos((string)$msg, 'headers have already been sent') !== false) {
            return true;                       // tragado: es del core y no es accionable
        }
        if (is_callable($__cvPrevHandler)) {
            return call_user_func($__cvPrevHandler, $no, $msg, $file, $line);
        }
        return false;                          // manejador estándar de PHP
    });
    unset($__cvPrevHandler);
}

// ═══════════════════════════════════════════════════════════════════════════
// RESPUESTA DE ACCIONES + RED DE SEGURIDAD ANTE FATALES
// ═══════════════════════════════════════════════════════════════════════════

if (!function_exists('cv_wants_json')) {
    /**
     * ¿La petición actual espera JSON?
     *
     * `cvPost()` manda SIEMPRE tres señales (Accept, `ajax=1` en la URL y
     * X-Requested-With) porque no todas sobreviven al camino: algunos proxies y
     * el propio shell del core reescriben o pierden la cabecera `Accept`. Con
     * cualquiera de las tres, la acción responde JSON.
     */
    function cv_wants_json(): bool {
        if (strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false) return true;
        if (strcasecmp((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0) return true;
        foreach ([$_GET['ajax'] ?? null, $_POST['ajax'] ?? null] as $v) {
            if ($v !== null && $v !== '' && $v !== '0') return true;
        }
        return false;
    }
}

if (!function_exists('cv_action_respond')) {
    /** Devuelve el array (flujo normal) o, si el cliente pide JSON, lo emite y corta. */
    function cv_action_respond(array $r): array {
        if (!cv_wants_json()) return $r;

        if (!headers_sent()) {
            while (ob_get_level() > 0) { @ob_end_clean(); }
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($r, JSON_UNESCAPED_UNICODE);
            exit;
        }

        // El core ya había volcado salida antes de invocar la acción (pasa en
        // producción con determinadas pantallas): ya no se puede emitir una
        // respuesta JSON limpia, así que se deja la respuesta EMBEBIDA en un
        // comentario HTML. `cvPost()` la sabe extraer, de modo que el cliente
        // recibe el resultado real de la acción en vez de tragarse el HTML de
        // la vista re-renderizada y fallar con «respuesta no JSON».
        // Solo se hace cuando el cliente pide JSON y las cabeceras ya están
        // enviadas: en ese estado el core tampoco puede redirigir, así que este
        // eco no rompe ningún flujo suyo.
        echo "\n<!--CVJSON:" . str_replace('--', '\\u002d\\u002d', (string)json_encode($r, JSON_UNESCAPED_UNICODE)) . "-->\n";
        return $r;
    }
}

if (!empty($_GET['action'])
    && cv_wants_json()
    && empty($GLOBALS['__fl_fatal_json_hook'])) {
    $GLOBALS['__fl_fatal_json_hook'] = true;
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
// PORTABILIDAD SQLite (preview) / MySQL (producción) — funciones de fecha.
// NUNCA escribir datetime('now') / strftime / julianday / || a mano en SQL.
// ═══════════════════════════════════════════════════════════════════════════

if (!function_exists('cv_is_mysql')) {
    function cv_is_mysql(PDO $pdo): bool {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }
}

// ── Hora local del negocio ──────────────────────────────────────────────────
// El servidor de producción corre en UTC: `cv_today()` daba el día anterior
// entre medianoche y las 02:00 de España (fuentes creadas «ayer», fecha
// precargada en el formulario de reserva desfasada un día). TODO el módulo
// sella fechas con cv_now()/cv_today(), nunca con date() directamente, y NO se
// toca date_default_timezone_set() para no alterar el core ni otros módulos.
if (!function_exists('cv_tz')) {
    /** Zona horaria del módulo: ajuste `cv_timezone` → `timezone` del core → Europe/Madrid. */
    function cv_tz(): DateTimeZone {
        static $tz = null, $cargando = false;
        if ($tz !== null) return $tz;
        $nombre = '';
        if (!$cargando) {                 // guarda anti-recursión (cv_setting_get no usa fechas, pero por si acaso)
            $cargando = true;
            try {
                $nombre = (string)cv_setting_get('cv_timezone', '');
                if ($nombre === '') $nombre = (string)cv_setting_get('timezone', '');
            } catch (Throwable $e) { $nombre = ''; }
            $cargando = false;
        }
        if ($nombre === '') $nombre = 'Europe/Madrid';
        try { $tz = new DateTimeZone($nombre); }
        catch (Throwable $e) { $tz = new DateTimeZone('Europe/Madrid'); }
        return $tz;
    }
}
if (!function_exists('cv_now')) {
    /** «Ahora» en hora local del negocio. Formato por defecto: timestamp de BD. */
    function cv_now(string $fmt = 'Y-m-d H:i:s'): string {
        try { return (new DateTimeImmutable('now', cv_tz()))->format($fmt); }
        catch (Throwable $e) { return date($fmt); }
    }
}
if (!function_exists('cv_today')) {
    /** Fecha de hoy (Y-m-d) en hora local del negocio. */
    function cv_today(): string {
        return cv_now('Y-m-d');
    }
}
if (!function_exists('cv_sql_now')) {
    function cv_sql_now(PDO $pdo): string {
        return cv_is_mysql($pdo) ? 'NOW()' : "datetime('now')";
    }
}
if (!function_exists('cv_sql_today')) {
    function cv_sql_today(PDO $pdo): string {
        return cv_is_mysql($pdo) ? 'CURDATE()' : "date('now')";
    }
}
if (!function_exists('cv_sql_date_add_days')) {
    function cv_sql_date_add_days(PDO $pdo, int $days): string {
        if (cv_is_mysql($pdo)) {
            return $days >= 0
                ? "DATE_ADD(CURDATE(), INTERVAL $days DAY)"
                : 'DATE_SUB(CURDATE(), INTERVAL ' . abs($days) . ' DAY)';
        }
        return "date('now','" . ($days >= 0 ? '+' : '-') . abs($days) . " days')";
    }
}
if (!function_exists('cv_sql_month_expr')) {
    function cv_sql_month_expr(PDO $pdo, string $expr): string {
        return cv_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y-%m')" : "strftime('%Y-%m', $expr)";
    }
}
if (!function_exists('cv_sql_year_expr')) {
    function cv_sql_year_expr(PDO $pdo, string $expr): string {
        return cv_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y')" : "strftime('%Y', $expr)";
    }
}
if (!function_exists('cv_sql_concat')) {
    /** CONCAT() en MySQL, `||` en SQLite (en MySQL `||` es OR lógico). */
    function cv_sql_concat(PDO $pdo, string ...$parts): string {
        if (cv_is_mysql($pdo)) return 'CONCAT(' . implode(', ', $parts) . ')';
        return '(' . implode(' || ', $parts) . ')';
    }
}
if (!function_exists('cv_sql_datediff')) {
    /** Diferencia en días completos entre dos columnas/expresiones de fecha ($a - $b). */
    function cv_sql_datediff(PDO $pdo, string $a, string $b): string {
        return cv_is_mysql($pdo) ? "DATEDIFF($a, $b)" : "CAST(julianday(date($a)) - julianday(date($b)) AS INTEGER)";
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// FORMATO es-ES
// ═══════════════════════════════════════════════════════════════════════════

/** Días que faltan hasta una fecha ISO (negativo si ya pasó; null si no hay fecha). */
function cv_days_until(?string $iso): ?int {
    if (!$iso) return null;
    $t = strtotime(substr((string)$iso, 0, 10) . ' 00:00:00');
    if ($t === false) return null;
    return (int)floor(($t - strtotime(cv_today() . ' 00:00:00')) / 86400);
}

function cv_money($v, string $suffix = ' €'): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 2, ',', '.') . $suffix;
}
function cv_km($v): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 0, ',', '.') . ' km';
}
function cv_date_es(?string $iso): string {
    if (!$iso) return '—';
    $t = strtotime($iso);
    return $t ? date('d/m/Y', $t) : '—';
}
function cv_datetime_es(?string $iso): string {
    if (!$iso) return '—';
    $t = strtotime($iso);
    return $t ? date('d/m/Y H:i', $t) : '—';
}
/** Decimal desde input es-ES ("1.500,50" o "1500.50") → float|null. */
function cv_dec($raw): ?float {
    $v = trim((string)$raw);
    if ($v === '') return null;
    if (strpos($v, ',') !== false) $v = str_replace(['.', ','], ['', '.'], $v);
    return is_numeric($v) ? (float)$v : null;
}
function cv_ago(?string $iso): string {
    if (!$iso) return '—';
    $t = strtotime($iso);
    if (!$t) return '—';
    $d = time() - $t;
    if ($d < 60) return 'hace unos segundos';
    if ($d < 3600) return 'hace ' . floor($d / 60) . ' min';
    if ($d < 86400) return 'hace ' . floor($d / 3600) . ' h';
    return 'hace ' . floor($d / 86400) . ' días';
}
// ═══════════════════════════════════════════════════════════════════════════
// AJUSTES (core_settings) · NOTIFICACIONES · HISTORIAL
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Almacén propio del módulo para sus ajustes (`cv_*`).
 *
 * Por qué existe: los datos de empresa se guardaban SOLO en `core_settings` con
 * un upsert que asumía una forma concreta de esa tabla (PK en setting_key,
 * columna setting_group) y que además tragaba cualquier excepción en silencio →
 * la acción respondía «Guardado correctamente» aunque no se escribiera nada
 * (falso positivo confirmado en producción: al recargar, campos vacíos).
 * Ahora la fuente de verdad de los ajustes del módulo es `cv_settings`, y
 * `core_settings` se sigue actualizando en modo «best effort» para que los
 * ajustes queden visibles también para el core.
 */
function cv_settings_ensure(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    $pdo = $GLOBALS['pdo'];
    // Sondeo SIN DDL antes de crear nada: en MySQL cualquier CREATE TABLE
    // —incluso IF NOT EXISTS sobre una tabla existente— hace COMMIT implícito
    // y mataría una transacción abierta (cv_now() llega aquí vía cv_tz →
    // cv_setting_get; mismo bug que el de fl_settings_ensure en flota).
    // (`!== false` por si el PDO del core va en ERRMODE_SILENT: ahí query()
    // devuelve false en vez de lanzar excepción.)
    try { if ($pdo->query('SELECT 1 FROM cv_settings LIMIT 1') !== false) return $ok = true; } catch (Throwable $e) {}
    // Tabla ausente y transacción abierta: no se puede crear ahora (el DDL la
    // cerraría). false SIN cachear para reintentar fuera de transacción.
    if ($pdo->inTransaction()) return false;
    $ok = false;
    try {
        // CREATE IF NOT EXISTS en runtime (excepción consciente a «el esquema
        // vive en db/install.*.sql»): en instalaciones ya existentes el install
        // no se vuelve a ejecutar y la tabla nueva no llegaría nunca.
        if (cv_is_mysql($pdo)) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS cv_settings (
                          clave VARCHAR(120) NOT NULL PRIMARY KEY,
                          valor TEXT NULL,
                          updated_at DATETIME NULL
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS cv_settings (
                          clave VARCHAR(120) NOT NULL PRIMARY KEY,
                          valor TEXT,
                          updated_at TEXT
                        )');
        }
        $ok = true;
    } catch (Throwable $e) { $ok = false; }
    return $ok;
}

/** Lee un ajuste: primero cv_settings (módulo), luego core_settings (core). */
function cv_setting_get(string $key, $default = null) {
    if (cv_settings_ensure()) {
        try {
            $st = $GLOBALS['pdo']->prepare('SELECT valor FROM cv_settings WHERE clave = ?');
            $st->execute([$key]);
            $v = $st->fetchColumn();
            if ($v !== false && $v !== null && $v !== '') return $v;
        } catch (Throwable $e) {}
    }
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT setting_value FROM core_settings WHERE setting_key = ?');
        $st->execute([$key]);
        // Puede haber filas duplicadas si core_settings no tiene índice único en
        // setting_key: gana el último valor no vacío, no el primero.
        $vals = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
        for ($i = count($vals) - 1; $i >= 0; $i--) {
            if ($vals[$i] !== null && $vals[$i] !== '') return $vals[$i];
        }
        if ($vals) return $vals[count($vals) - 1];
    } catch (Throwable $e) {}
    return $default;
}

/**
 * Escribe un ajuste. Devuelve true SOLO si el valor queda leído de vuelta igual
 * (sin falsos positivos: quien llama puede avisar al usuario si falla).
 */
function cv_setting_set(string $key, $value, string $grupo = 'captacion_vehiculos'): bool {
    $pdo   = $GLOBALS['pdo'];
    $valor = (string)$value;
    $guardado = false;

    // 1) Almacén del módulo (autoritativo).
    if (cv_settings_ensure()) {
        try {
            $st = $pdo->prepare('UPDATE cv_settings SET valor = ?, updated_at = ? WHERE clave = ?');
            $st->execute([$valor, cv_now(), $key]);
            if ($st->rowCount() < 1) {
                $sel = $pdo->prepare('SELECT COUNT(*) FROM cv_settings WHERE clave = ?');
                $sel->execute([$key]);
                if (!(int)$sel->fetchColumn()) {
                    $pdo->prepare('INSERT INTO cv_settings (clave, valor, updated_at) VALUES (?,?,?)')
                        ->execute([$key, $valor, cv_now()]);
                }
            }
            $sel = $pdo->prepare('SELECT valor FROM cv_settings WHERE clave = ?');
            $sel->execute([$key]);
            $guardado = ((string)$sel->fetchColumn() === $valor);
        } catch (Throwable $e) { $guardado = false; }
    }

    // 2) core_settings, best effort: UPDATE primero (actualiza también posibles
    //    duplicados) y INSERT solo si no existía; con y sin setting_group.
    try {
        $st = $pdo->prepare('UPDATE core_settings SET setting_value = ? WHERE setting_key = ?');
        $st->execute([$valor, $key]);
        if ($st->rowCount() < 1) {
            try {
                $pdo->prepare('INSERT INTO core_settings (setting_key, setting_value, setting_group) VALUES (?,?,?)')
                    ->execute([$key, $valor, $grupo]);
            } catch (Throwable $e2) {
                $pdo->prepare('INSERT INTO core_settings (setting_key, setting_value) VALUES (?,?)')
                    ->execute([$key, $valor]);
            }
        }
    } catch (Throwable $e) { /* core_settings inaccesible: manda cv_settings */ }

    if ($guardado) return true;

    // 3) Si el almacén propio no estaba disponible, valida contra core_settings.
    try {
        $st = $pdo->prepare('SELECT setting_value FROM core_settings WHERE setting_key = ?');
        $st->execute([$key]);
        $vals = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
        foreach ($vals as $v) if ((string)$v === $valor) return true;
    } catch (Throwable $e) {}
    return false;
}

// cv_current_user_name() / cv_current_user_id() vienen de permissions.php.

function cv_notify(int $userId, string $tipo, string $titulo, string $mensaje = '', string $link = ''): void {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare('INSERT INTO core_notifications (user_id, type, title, message, link, is_read, created_at)
                             VALUES (?,?,?,?,?,0,?)');
        $st->execute([$userId, $tipo, $titulo, $mensaje, $link, cv_now()]);
    } catch (Throwable $e) { /* tabla del core no disponible en algunos entornos */ }
}

// ═══════════════════════════════════════════════════════════════════════════
// SUBIDA DE FICHEROS (fotos y documentos en storage/ del módulo)
// ═══════════════════════════════════════════════════════════════════════════

function cv_storage_dir(string $sub): string {
    return app_module_upload_dir('captacion_vehiculos', $sub === 'docs' ? 'docs' : 'fotos');
}
/**
 * Guarda un $_FILES[...] individual. $tipo 'foto' (jpg/png/webp/gif/svg, máx 10MB)
 * o 'doc' (además pdf/doc/xls/txt, máx 20MB).
 * Devuelve ['ok'=>bool, 'error'?, 'filename'?, 'path'? (relativo al módulo), 'size'?, 'mime'?].
 */
function cv_save_upload(array $file, string $tipo = 'foto'): array {
    if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'No se recibió el fichero (error ' . ($file['error'] ?? '?') . ').'];
    }
    $extFoto = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];
    $extDoc  = array_merge($extFoto, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt']);
    $allowed = $tipo === 'doc' ? $extDoc : $extFoto;
    $maxMb   = $tipo === 'doc' ? 20 : 10;
    $name = (string)$file['name'];
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        return ['ok' => false, 'error' => 'Tipo de fichero no permitido (.' . $ext . '). Permitidos: ' . implode(', ', $allowed) . '.'];
    }
    if ((int)$file['size'] > $maxMb * 1024 * 1024) {
        return ['ok' => false, 'error' => 'El fichero supera el máximo de ' . $maxMb . ' MB.'];
    }
    $sub  = $tipo === 'doc' ? 'docs' : 'fotos';
    $dir  = cv_storage_dir($sub);
    $slug = date('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 10) . '.' . $ext;
    $dest = $dir . '/' . $slug;
    $moved = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $dest) : @rename($file['tmp_name'], $dest);
    if (!$moved) return ['ok' => false, 'error' => 'No se pudo guardar el fichero en el servidor.'];
    return [
        'ok' => true,
        'filename' => $name,
        'path' => 'storage/' . $sub . '/' . $slug,
        'size' => (int)$file['size'],
        'mime' => cv_mime_from_ext($ext),
    ];
}
function cv_mime_from_ext(string $ext): string {
    return [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'pdf' => 'application/pdf',
        'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv', 'txt' => 'text/plain',
    ][$ext] ?? 'application/octet-stream';
}
/** Ruta absoluta de un path relativo del módulo, validando que no escapa de storage/. */
function cv_storage_path(string $relPath): ?string {
    $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
    if (!str_starts_with($relPath, 'storage/') || str_contains($relPath, '..')) return null;
    $path = app_module_upload_dir('captacion_vehiculos') . '/' . substr($relPath, strlen('storage/'));
    return is_file($path) ? $path : null;
}

// ═══════════════════════════════════════════════════════════════════════════
// DOCUMENTOS → MEDIATECA DEL CORE (uploads/media/, core_media — README_MEDIOS.md)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Raíz para uploads/media/: 3 niveles arriba de includes/ es la raíz real en
 * producción (modules/captacion_vehiculos/includes → …/captacion_vehiculos → …/modules → raíz core),
 * validado por la presencia de db.php ahí (mismo criterio usado en todo el
 * módulo para distinguir preview standalone de producción, p.ej. cv_require).
 * En preview (sin ese db.php) usa /workspace como pseudo-raíz compartida —
 * mismo patrón que proveedores/includes/documentos_helper.php::prov_documentos_root().
 */
function cv_documentos_root(): string {
    $tresNiveles = dirname(__DIR__, 3);
    if (is_file($tresNiveles . '/db.php')) {
        return $tresNiveles;
    }
    return dirname(__DIR__, 2);
}

/**
 * Sube un documento del vehículo a la mediateca del core
 * (uploads/media/capt_ficha/<vehiculo_id>/ — README_MEDIOS.md §4) en vez
 * de storage/docs/ propio del módulo: así el fichero puede gestionarse
 * también desde Medios. Devuelve ['ok'=>bool,'error'?,'filename'?,
 * 'path'? (relativo a cv_documentos_root(), el mismo que se guarda en
 * core_media.path),'size'?,'mime'?].
 */
function cv_save_documento_upload(array $file, int $vehiculoId): array {
    if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'No se recibió el fichero (error ' . ($file['error'] ?? '?') . ').'];
    }
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'];
    $maxMb   = 20;
    $name = (string)$file['name'];
    $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        return ['ok' => false, 'error' => 'Tipo de fichero no permitido (.' . $ext . '). Permitidos: ' . implode(', ', $allowed) . '.'];
    }
    if ((int)$file['size'] > $maxMb * 1024 * 1024) {
        return ['ok' => false, 'error' => 'El fichero supera el máximo de ' . $maxMb . ' MB.'];
    }

    $relDir = 'uploads/media/capt_ficha/' . $vehiculoId;
    $dir    = cv_documentos_root() . '/' . $relDir;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);

    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($name)) ?: ('documento.' . $ext);
    $fileName = date('Ymd_His') . '_' . $safeName;
    $dest     = $dir . '/' . $fileName;

    $moved = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $dest) : @rename($file['tmp_name'], $dest);
    if (!$moved) return ['ok' => false, 'error' => 'No se pudo guardar el fichero en el servidor.'];

    return [
        'ok'       => true,
        'filename' => $name,
        'path'     => $relDir . '/' . $fileName,
        'size'     => (int)$file['size'],
        'mime'     => cv_mime_from_ext($ext),
    ];
}

/**
 * Ruta absoluta de un documento: esquema nuevo (uploads/media/… bajo
 * cv_documentos_root(), ver cv_save_documento_upload) o esquema legado
 * (storage/docs/… propio del módulo, de antes de migrar a Medios) — para no
 * romper el acceso a documentos ya subidos antes de este cambio. Ambos
 * validan que la ruta resuelta no escape de su raíz.
 */
function cv_documento_path(string $relPath): ?string {
    $root = realpath(cv_documentos_root());
    if ($root !== false) {
        $abs = realpath(cv_documentos_root() . '/' . $relPath);
        if ($abs !== false && strpos($abs, $root) === 0) return $abs;
    }
    return cv_storage_path($relPath);
}

// ═══════════════════════════════════════════════════════════════════════════
// LISTADOS: querystring, orden, paginación
// ═══════════════════════════════════════════════════════════════════════════

/** Querystring actual con overrides/removes: cv_qs(['p'=>2], ['q']). */
function cv_qs(array $overrides = [], array $remove = []): string {
    $params = $_GET;
    unset($params['action'], $params['ajax'], $params['partial']);
    foreach ($remove as $k) unset($params[$k]);
    foreach ($overrides as $k => $v) $params[$k] = $v;
    return 'router.php?' . http_build_query($params);
}
/** [col, dir] saneados desde $_GET['s']/$_GET['d'] contra whitelist. */
function cv_sort(array $allowed, string $default, string $defaultDir = 'desc'): array {
    $s = (string)($_GET['s'] ?? $default);
    $d = strtolower((string)($_GET['d'] ?? $defaultDir)) === 'asc' ? 'asc' : 'desc';
    if (!in_array($s, $allowed, true)) $s = $default;
    return [$s, $d];
}
function cv_per_page(int $default = 25): int {
    $pp = (int)($_GET['pp'] ?? $default);
    return in_array($pp, [10, 25, 50, 100], true) ? $pp : $default;
}
/** [page, lastPage, offset] desde $_GET['p']. */
function cv_paginate(int $total, int $perPage = 25): array {
    $last = max(1, (int)ceil($total / max(1, $perPage)));
    $page = min($last, max(1, (int)($_GET['p'] ?? 1)));
    return [$page, $last, ($page - 1) * $perPage];
}

// ═══════════════════════════════════════════════════════════════════════════
// MIGRACIÓN RUNTIME DEL ESQUEMA (v1.5.3 · «cv_schema_version» = 153)
// ═══════════════════════════════════════════════════════════════════════════

if (!function_exists('cv_schema_columnas_tabla')) {
    /** Columnas existentes (en minúsculas) de una tabla, o [] si no es legible. */
    function cv_schema_columnas_tabla(PDO $pdo, string $tabla): array {
        $cols = [];
        try {
            if (cv_is_mysql($pdo)) {
                $st = $pdo->query('SHOW COLUMNS FROM ' . $tabla);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $n = strtolower(trim((string)($r['Field'] ?? '')));
                    if ($n !== '') $cols[$n] = true;
                }
            } else {
                $st = $pdo->query('PRAGMA table_info(' . $tabla . ')');
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $n = strtolower(trim((string)($r['name'] ?? '')));
                    if ($n !== '') $cols[$n] = true;
                }
            }
        } catch (Throwable $e) { $cols = []; }
        return $cols;
    }
}

if (!function_exists('cv_schema_ensure')) {
    /**
     * Pone al día el esquema de instalaciones que ya tenían el módulo cuando el
     * install SQL no se vuelve a ejecutar (mismo motivo que cv_settings_ensure):
     * columnas nuevas de cv_captaciones/cv_contactos, tablas cv_import_lotes /
     * cv_anuncio_eventos / cv_seguimientos, opciones y ajustes nuevos de v1.5.0
     * y re-etiquetado del pipeline (solo si el admin no renombró el estado).
     *
     * Idempotente y barata: guard estático por petición + marca de versión en
     * cv_settings (`cv_schema_version`); si la versión ya es >= 153 solo cuesta
     * un SELECT. JAMÁS ejecuta DDL dentro de una transacción (en MySQL cualquier
     * CREATE/ALTER hace COMMIT implícito): si hay transacción abierta devuelve
     * false SIN cachear y se reintenta en la siguiente petición.
     */
    function cv_schema_ensure(): bool {
        static $done = null;
        if ($done !== null) return $done;
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) return false;
        if (!cv_settings_ensure()) return false;   // sin cv_settings no hay marca de versión

        // Sondeo SIN DDL: ¿ya estamos en la versión 153 o superior?
        $version = 0;
        try {
            $st = $pdo->prepare('SELECT valor FROM cv_settings WHERE clave = ?');
            $st->execute(['cv_schema_version']);
            $version = (int)$st->fetchColumn();
        } catch (Throwable $e) { $version = 0; }
        if ($version >= 153) return $done = true;

        // Transacción abierta: el DDL la mataría (COMMIT implícito en MySQL).
        // false sin cachear para reintentar fuera de transacción.
        if ($pdo->inTransaction()) return false;

        $mysql = cv_is_mysql($pdo);
        $motor = $mysql ? 1 : 0;                    // índice en los mapas [sqlite, mysql]

        // ── 1. Columnas nuevas de cv_captaciones ────────────────────────────
        $capt = [
            'anuncio_portal_id'       => ['TEXT',                    'VARCHAR(80) NULL'],
            'anuncio_titulo'          => ['TEXT',                    'VARCHAR(255) NULL'],
            'anuncio_descripcion'     => ['TEXT',                    'TEXT NULL'],
            'anuncio_num_fotos'       => ['INTEGER',                 'INT NULL'],
            'anuncio_precio_anterior' => ['REAL',                    'DECIMAL(12,2) NULL'],
            'anuncio_publicado_en'    => ['TEXT',                    'DATE NULL'],
            'scrap_extraido_en'       => ['TEXT',                    'DATE NULL'],
            'anuncio_actualizado_en'  => ['TEXT',                    'DATETIME NULL'],
            'anuncio_visto_en'        => ['TEXT',                    'DATETIME NULL'],
            'anuncio_estado'          => ["TEXT DEFAULT 'activo'",   "VARCHAR(20) NULL DEFAULT 'activo'"],
            'anuncio_retirado_en'     => ['TEXT',                    'DATETIME NULL'],
            'anuncio_sospechoso'      => ['INTEGER DEFAULT 0',       'TINYINT(1) NOT NULL DEFAULT 0'],
            'anuncio_sospecha_motivo' => ['TEXT',                    'VARCHAR(255) NULL'],
            'import_lote_id'          => ['INTEGER',                 'INT NULL'],
            'prop_idioma'             => ['TEXT',                    'VARCHAR(40) NULL'],
            'prop_whatsapp'           => ['INTEGER DEFAULT 0',       'TINYINT(1) NOT NULL DEFAULT 0'],
            'prop_observaciones'      => ['TEXT',                    'TEXT NULL'],
            'oferta_importe'          => ['REAL',                    'DECIMAL(12,2) NULL'],
            'comision_importe'        => ['REAL',                    'DECIMAL(12,2) NULL'],
            // 152 · bandeja «Scrapeados»: importadas sin agente resoluble se
            // quedan sin comercial y con esta marca a 1 hasta que se reparten.
            'asignacion_pendiente'    => ['INTEGER DEFAULT 0',       'TINYINT(1) NOT NULL DEFAULT 0'],
        ];
        // ── 2. Columnas nuevas de cv_contactos ──────────────────────────────
        $cont = [
            'duracion_seg'        => ['INTEGER', 'INT NULL'],
            'objecion'            => ['TEXT',    'VARCHAR(60) NULL'],
            'interes'             => ['TEXT',    'VARCHAR(20) NULL'],
            'disponibilidad'      => ['TEXT',    'VARCHAR(190) NULL'],
            'precio_esperado'     => ['REAL',    'DECIMAL(12,2) NULL'],
            'estado_coche'        => ['TEXT',    'VARCHAR(255) NULL'],
            'proximo_seguimiento' => ['TEXT',    'DATETIME NULL'],
            'audio_path'          => ['TEXT',    'VARCHAR(500) NULL'],
            'audio_nombre'        => ['TEXT',    'VARCHAR(255) NULL'],
            'audio_mime'          => ['TEXT',    'VARCHAR(100) NULL'],
            'audio_size'          => ['INTEGER', 'INT NULL'],
        ];
        foreach (['cv_captaciones' => $capt, 'cv_contactos' => $cont] as $tabla => $defs) {
            $existentes = cv_schema_columnas_tabla($pdo, $tabla);
            if (!$existentes) continue;             // tabla ilegible: no arriesgar ALTERs a ciegas
            foreach ($defs as $col => $tipos) {
                if (isset($existentes[$col])) continue;
                try { $pdo->exec('ALTER TABLE ' . $tabla . ' ADD COLUMN ' . $col . ' ' . $tipos[$motor]); }
                catch (Throwable $e) { error_log('[captacion schema] ' . $tabla . '.' . $col . ': ' . $e->getMessage()); }
            }
        }
        // Índice del dedupe fuerte del scrapper (duplicado → excepción tragada).
        try {
            if ($mysql) $pdo->exec('ALTER TABLE cv_captaciones ADD INDEX idx_cv_anuncio_portal (plataforma, anuncio_portal_id)');
            else        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cv_anuncio_portal ON cv_captaciones (plataforma, anuncio_portal_id)');
        } catch (Throwable $e) { /* ya existe */ }
        // Índice de la bandeja «Scrapeados» (152): pendientes por fecha de entrada.
        try {
            if ($mysql) $pdo->exec('ALTER TABLE cv_captaciones ADD INDEX idx_cv_asig_pend (asignacion_pendiente, created_at)');
            else        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cv_asig_pend ON cv_captaciones (asignacion_pendiente, created_at)');
        } catch (Throwable $e) { /* ya existe */ }

        // ── 3. Tablas nuevas ────────────────────────────────────────────────
        $tablas = $mysql ? [
            "CREATE TABLE IF NOT EXISTS cv_import_lotes (
               id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               fichero VARCHAR(255) NULL, modo VARCHAR(20) NULL, portales VARCHAR(255) NULL,
               total INT NOT NULL DEFAULT 0, nuevas INT NOT NULL DEFAULT 0, actualizadas INT NOT NULL DEFAULT 0,
               sin_cambios INT NOT NULL DEFAULT 0, ya_gestionadas INT NOT NULL DEFAULT 0, retiradas INT NOT NULL DEFAULT 0,
               republicadas INT NOT NULL DEFAULT 0, duplicadas INT NOT NULL DEFAULT 0, errores INT NOT NULL DEFAULT 0,
               sync_retiradas TINYINT(1) NOT NULL DEFAULT 0, usuario_id INT NULL, usuario VARCHAR(190) NULL,
               created_at DATETIME NULL,
               KEY idx_cv_lotes_created (created_at)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS cv_anuncio_eventos (
               id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               captacion_id INT NOT NULL, lote_id INT NULL, tipo VARCHAR(30) NULL, campo VARCHAR(60) NULL,
               valor_anterior TEXT NULL, valor_nuevo TEXT NULL, created_at DATETIME NULL,
               KEY idx_cv_aev_capt (captacion_id), KEY idx_cv_aev_tipo (tipo)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS cv_seguimientos (
               id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               captacion_id INT NOT NULL, fecha_prevista DATETIME NULL, motivo VARCHAR(255) NULL,
               prioridad VARCHAR(20) NULL DEFAULT 'media', estado VARCHAR(20) NULL DEFAULT 'pendiente',
               resultado TEXT NULL, contacto_id INT NULL, creado_por_id INT NULL, creado_por VARCHAR(190) NULL,
               completado_en DATETIME NULL, completado_por VARCHAR(190) NULL,
               created_at DATETIME NULL, updated_at DATETIME NULL,
               KEY idx_cv_seg_capt (captacion_id), KEY idx_cv_seg_estado (estado, fecha_prevista)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ] : [
            "CREATE TABLE IF NOT EXISTS cv_import_lotes (
               id INTEGER PRIMARY KEY AUTOINCREMENT,
               fichero TEXT, modo TEXT, portales TEXT,
               total INTEGER DEFAULT 0, nuevas INTEGER DEFAULT 0, actualizadas INTEGER DEFAULT 0,
               sin_cambios INTEGER DEFAULT 0, ya_gestionadas INTEGER DEFAULT 0, retiradas INTEGER DEFAULT 0,
               republicadas INTEGER DEFAULT 0, duplicadas INTEGER DEFAULT 0, errores INTEGER DEFAULT 0,
               sync_retiradas INTEGER DEFAULT 0, usuario_id INTEGER, usuario TEXT, created_at TEXT
             )",
            "CREATE INDEX IF NOT EXISTS idx_cv_lotes_created ON cv_import_lotes (created_at)",
            "CREATE TABLE IF NOT EXISTS cv_anuncio_eventos (
               id INTEGER PRIMARY KEY AUTOINCREMENT,
               captacion_id INTEGER NOT NULL, lote_id INTEGER, tipo TEXT, campo TEXT,
               valor_anterior TEXT, valor_nuevo TEXT, created_at TEXT
             )",
            "CREATE INDEX IF NOT EXISTS idx_cv_aev_capt ON cv_anuncio_eventos (captacion_id)",
            "CREATE INDEX IF NOT EXISTS idx_cv_aev_tipo ON cv_anuncio_eventos (tipo)",
            "CREATE TABLE IF NOT EXISTS cv_seguimientos (
               id INTEGER PRIMARY KEY AUTOINCREMENT,
               captacion_id INTEGER NOT NULL, fecha_prevista TEXT, motivo TEXT,
               prioridad TEXT DEFAULT 'media', estado TEXT DEFAULT 'pendiente',
               resultado TEXT, contacto_id INTEGER, creado_por_id INTEGER, creado_por TEXT,
               completado_en TEXT, completado_por TEXT, created_at TEXT, updated_at TEXT
             )",
            "CREATE INDEX IF NOT EXISTS idx_cv_seg_capt ON cv_seguimientos (captacion_id)",
            "CREATE INDEX IF NOT EXISTS idx_cv_seg_estado ON cv_seguimientos (estado, fecha_prevista)",
        ];
        foreach ($tablas as $ddl) {
            try { $pdo->exec($ddl); } catch (Throwable $e) { error_log('[captacion schema] ' . $e->getMessage()); }
        }

        // ── 4. Opciones nuevas (runtime: SELECT antes de INSERT, nunca fiarse
        //       de INSERT OR IGNORE en MySQL; UNIQUE(lista,clave) protege carreras) ──
        $opciones = [
            ['estado','pendiente_llamada','Pendiente de llamada','amber','phone-outgoing',15,0,0],
            ['estado','no_contesta','No contesta','slate','phone-missed',22,0,0],
            ['estado','interesado','Interesado','teal','thumbs-up',24,0,0],
            ['estado','seguimiento','En seguimiento','cyan','clock',26,0,0],
            ['estado','contrato_firmado','Contrato firmado','violet','file-signature',65,0,0],
            ['motivo_rechazo','no_interesa','No le interesa','red',null,65,0,0],
            ['contacto_resultado','cita_agendada','Cita agendada','indigo','calendar-check',70,0,1],
            ['contacto_resultado','volver_llamar','Volver a llamar','amber','phone-outgoing',80,0,1],
            ['objecion','ya_vendido','Ya lo ha vendido','slate',null,10,0,0],
            ['objecion','no_interesa','No le interesa','red',null,20,0,0],
            ['objecion','sin_intermediarios','No quiere intermediarios','orange',null,30,0,0],
            ['objecion','sin_prisa','No tiene prisa','amber',null,40,0,0],
            ['objecion','vende_el_mismo','Prefiere venderlo él mismo','teal',null,50,0,0],
            ['objecion','no_conoce_empresa','No conoce la empresa','sky',null,60,0,0],
            ['objecion','no_quiere_contrato','No quiere firmar contrato','indigo',null,70,0,0],
            ['objecion','quiere_mas_dinero','Quiere más dinero','emerald',null,80,0,0],
            ['objecion','no_deja_coche','No quiere dejar el coche','violet',null,90,0,0],
            ['objecion','otra_oferta','Tiene otra oferta','pink',null,100,0,0],
            ['objecion','pensandolo','Se lo está pensando','cyan',null,110,0,0],
            ['objecion','consultar_pareja','Debe consultarlo con su pareja','blue',null,120,0,0],
            ['objecion','no_puede_ahora','No puede ahora','zinc',null,130,0,0],
            ['objecion','llamar_otro_dia','Pide que le llamen otro día','amber',null,140,0,0],
            ['objecion','no_contesta','No contesta','slate',null,150,0,0],
            ['objecion','telefono_incorrecto','Teléfono incorrecto','red',null,160,0,0],
            ['objecion','otro','Otra objeción','slate',null,170,0,0],
            ['interes','muy_alto','Muy alto','emerald','flame',10,0,0],
            ['interes','alto','Alto','blue','thumbs-up',20,0,0],
            ['interes','medio','Medio','amber','equal',30,1,0],
            ['interes','bajo','Bajo','orange','thumbs-down',40,0,0],
            ['interes','nulo','Nulo','red','x',50,0,0],
            ['idioma','es','Español','blue',null,10,1,0],
            ['idioma','en','Inglés','sky',null,20,0,0],
            ['idioma','fr','Francés','indigo',null,30,0,0],
            ['idioma','de','Alemán','amber',null,40,0,0],
            ['idioma','it','Italiano','emerald',null,50,0,0],
            ['idioma','pt','Portugués','red',null,60,0,0],
            ['idioma','ar','Árabe','teal',null,70,0,0],
            ['idioma','otro','Otro','slate',null,80,0,0],
        ];
        try {
            $sel = $pdo->prepare('SELECT COUNT(*) FROM cv_opciones WHERE lista = ? AND clave = ?');
            $ins = $pdo->prepare('INSERT INTO cv_opciones (lista, clave, etiqueta, color, icono, orden, es_defecto, oculto, es_sistema, created_at)
                                  VALUES (?,?,?,?,?,?,?,0,?,?)');
            foreach ($opciones as $o) {
                $sel->execute([$o[0], $o[1]]);
                if ((int)$sel->fetchColumn() > 0) continue;
                try { $ins->execute([$o[0], $o[1], $o[2], $o[3], $o[4], $o[5], $o[6], $o[7], cv_now()]); }
                catch (Throwable $e) { /* carrera con otra petición: el UNIQUE manda */ }
            }
        } catch (Throwable $e) { error_log('[captacion schema] opciones: ' . $e->getMessage()); }

        // ── 5. Re-etiquetado del pipeline: SOLO si la etiqueta actual sigue
        //       siendo la antigua por defecto (los renombres del admin mandan) ──
        $renombres = [
            ['nueva',      'Nueva',               'Nuevo lead'],
            ['contactada', 'Contactada',          'Contactado'],
            ['cita',       'Cita concertada',     'Cita agendada'],
            ['comprada',   'Cerrada · Comprada',  'Vehículo comprado'],
            ['rechazada',  'Cerrada · Rechazada', 'Descartado'],
        ];
        try {
            $up = $pdo->prepare("UPDATE cv_opciones SET etiqueta = ? WHERE lista = 'estado' AND clave = ? AND etiqueta = ?");
            foreach ($renombres as $r) $up->execute([$r[2], $r[0], $r[1]]);
        } catch (Throwable $e) { error_log('[captacion schema] renombres: ' . $e->getMessage()); }

        // ── 6. Ajustes nuevos (sin pisar valores ya configurados) ───────────
        foreach ([
            'cv_scrap_retirado_lotes' => '2',
            'cv_lead_olvidado_dias'   => '10',
            'cv_nocontesta_max'       => '4',
            'cv_form_bloque_primero'  => 'propietario',
        ] as $clave => $valor) {
            try {
                $st = $pdo->prepare('SELECT COUNT(*) FROM cv_settings WHERE clave = ?');
                $st->execute([$clave]);
                if ((int)$st->fetchColumn() === 0) {
                    $pdo->prepare('INSERT INTO cv_settings (clave, valor, updated_at) VALUES (?,?,?)')
                        ->execute([$clave, $valor, cv_now()]);
                }
            } catch (Throwable $e) {}
        }

        // ── 6.b Obligatorios del alta (151): para crear un lead basta con
        //       saber a quién llamar. Nombre y teléfono del propietario son los
        //       únicos que bloquean; plataforma y matrícula se completan luego
        //       (la matrícula la vuelve a exigir el preflight de inventario).
        //       El admin puede volver a marcarlas desde Configuración → Campos.
        try {
            $up = $pdo->prepare('UPDATE cv_campos SET obligatorio = ? WHERE clave = ?');
            foreach (['prop_nombre' => 1, 'prop_tel1' => 1, 'matricula' => 0, 'plataforma' => 0] as $clave => $ob) {
                $up->execute([$ob, $clave]);
            }
        } catch (Throwable $e) { error_log('[captacion schema] obligatorios: ' . $e->getMessage()); }

        // ── 6.c Paso a Inventario sin papeleo (153): la documentación, el
        //       justificante de cargas y la foto dejan de bloquear el volcado.
        //       El interruptor «Exigir la documentación obligatoria» existía en
        //       Configuración pero `cv_inventario_faltan()` no lo leía, así que
        //       bloqueaba siempre; ahora lo respeta y nace desactivado. El
        //       administrador puede volver a activarlo cuando quiera.
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM cv_settings WHERE clave = ?');
            $st->execute(['cv_inventario_exigir_docs']);
            if ((int)$st->fetchColumn() === 0) {
                $pdo->prepare('INSERT INTO cv_settings (clave, valor, updated_at) VALUES (?,?,?)')
                    ->execute(['cv_inventario_exigir_docs', '0', cv_now()]);
            } else {
                $pdo->prepare('UPDATE cv_settings SET valor = ?, updated_at = ? WHERE clave = ?')
                    ->execute(['0', cv_now(), 'cv_inventario_exigir_docs']);
            }
        } catch (Throwable $e) { error_log('[captacion schema] exigir_docs: ' . $e->getMessage()); }

        // ── 7. Marca de versión ─────────────────────────────────────────────
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM cv_settings WHERE clave = ?');
            $st->execute(['cv_schema_version']);
            if ((int)$st->fetchColumn() === 0) {
                $pdo->prepare('INSERT INTO cv_settings (clave, valor, updated_at) VALUES (?,?,?)')
                    ->execute(['cv_schema_version', '153', cv_now()]);
            } else {
                $pdo->prepare('UPDATE cv_settings SET valor = ?, updated_at = ? WHERE clave = ?')
                    ->execute(['153', cv_now(), 'cv_schema_version']);
            }
        } catch (Throwable $e) { error_log('[captacion schema] versión: ' . $e->getMessage()); }

        return $done = true;
    }
}

// Punto de arranque natural: helpers.php lo cargan TODAS las vistas y acciones
// del módulo (vía dominio.php/ui.php), así que con el guard estático + la marca
// de versión la migración corre como mucho una vez por petición y, en régimen,
// cuesta un único SELECT. También se invoca al principio de cv_campos_sync()
// (campos.php) por si alguien carga el motor de campos por otra ruta.
try { cv_schema_ensure(); } catch (Throwable $e) { error_log('[captacion schema] bootstrap: ' . $e->getMessage()); }
