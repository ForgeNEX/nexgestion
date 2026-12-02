<?php
/**
 * FLOTA · Compraventa de vehículos — Helpers compartidos.
 * Catálogos del dominio (combustibles, cambios, tipos de documento, tipos de
 * operación), estados de ciclo de vida configurables (tabla fl_estados),
 * formato es-ES (dinero, fechas, km), ajustes, historial de cambios,
 * subida de ficheros (fotos/documentos), fetch seguro por whitelist y
 * utilidades de listados (querystring, orden, paginación).
 *
 * Convención: UI en español, fechas DD/MM/YYYY y dinero 1.500,00 € en pantalla;
 * en BD siempre ISO (Y-m-d) y decimales con punto. Prefijo fl_ en funciones y
 * tablas. Los tokens de color los consumen fl_color_classes() y fl_badge()
 * de includes/ui.php.
 */

// Versión del módulo (debe coincidir con manifest.json). Se expone al navegador
// como window.FLOTA_VERSION para poder comprobar qué build se está sirviendo.
if (!defined('FL_VERSION')) define('FL_VERSION', '1.1.0');

require_once __DIR__ . '/permissions.php';
// El core real (admin.php) provee estos ficheros en la raíz de la app; en el
// entorno de preview standalone (/workspace, sin el core) no existen y db.php
// aporta los stubs necesarios. db.php del core SIEMPRE primero.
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

if (!function_exists('fl_action_respond')) {
    /** Devuelve el array (flujo normal) o, si el cliente pide JSON, lo emite y corta. */
    function fl_action_respond(array $r): array {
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

if (!empty($_GET['action'])
    && strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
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

if (!function_exists('fl_is_mysql')) {
    function fl_is_mysql(PDO $pdo): bool {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }
}

// ── Hora local del negocio ──────────────────────────────────────────────────
// El servidor de producción corre en UTC: `fl_today()` daba el día anterior
// entre medianoche y las 02:00 de España (fuentes creadas «ayer», fecha
// precargada en el formulario de reserva desfasada un día). TODO el módulo
// sella fechas con fl_now()/fl_today(), nunca con date() directamente, y NO se
// toca date_default_timezone_set() para no alterar el core ni otros módulos.
if (!function_exists('fl_tz')) {
    /** Zona horaria del módulo: ajuste `fl_timezone` → `timezone` del core → Europe/Madrid. */
    function fl_tz(): DateTimeZone {
        static $tz = null, $cargando = false;
        if ($tz !== null) return $tz;
        $nombre = '';
        if (!$cargando) {                 // guarda anti-recursión (fl_setting_get no usa fechas, pero por si acaso)
            $cargando = true;
            try {
                $nombre = (string)fl_setting_get('fl_timezone', '');
                if ($nombre === '') $nombre = (string)fl_setting_get('timezone', '');
            } catch (Throwable $e) { $nombre = ''; }
            $cargando = false;
        }
        if ($nombre === '') $nombre = 'Europe/Madrid';
        try { $tz = new DateTimeZone($nombre); }
        catch (Throwable $e) { $tz = new DateTimeZone('Europe/Madrid'); }
        return $tz;
    }
}
if (!function_exists('fl_now')) {
    /** «Ahora» en hora local del negocio. Formato por defecto: timestamp de BD. */
    function fl_now(string $fmt = 'Y-m-d H:i:s'): string {
        try { return (new DateTimeImmutable('now', fl_tz()))->format($fmt); }
        catch (Throwable $e) { return date($fmt); }
    }
}
if (!function_exists('fl_today')) {
    /** Fecha de hoy (Y-m-d) en hora local del negocio. */
    function fl_today(): string {
        return fl_now('Y-m-d');
    }
}
if (!function_exists('fl_sql_now')) {
    function fl_sql_now(PDO $pdo): string {
        return fl_is_mysql($pdo) ? 'NOW()' : "datetime('now')";
    }
}
if (!function_exists('fl_sql_today')) {
    function fl_sql_today(PDO $pdo): string {
        return fl_is_mysql($pdo) ? 'CURDATE()' : "date('now')";
    }
}
if (!function_exists('fl_sql_date_add_days')) {
    function fl_sql_date_add_days(PDO $pdo, int $days): string {
        if (fl_is_mysql($pdo)) {
            return $days >= 0
                ? "DATE_ADD(CURDATE(), INTERVAL $days DAY)"
                : 'DATE_SUB(CURDATE(), INTERVAL ' . abs($days) . ' DAY)';
        }
        return "date('now','" . ($days >= 0 ? '+' : '-') . abs($days) . " days')";
    }
}
if (!function_exists('fl_sql_month_expr')) {
    function fl_sql_month_expr(PDO $pdo, string $expr): string {
        return fl_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y-%m')" : "strftime('%Y-%m', $expr)";
    }
}
if (!function_exists('fl_sql_year_expr')) {
    function fl_sql_year_expr(PDO $pdo, string $expr): string {
        return fl_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y')" : "strftime('%Y', $expr)";
    }
}
if (!function_exists('fl_sql_concat')) {
    /** CONCAT() en MySQL, `||` en SQLite (en MySQL `||` es OR lógico). */
    function fl_sql_concat(PDO $pdo, string ...$parts): string {
        if (fl_is_mysql($pdo)) return 'CONCAT(' . implode(', ', $parts) . ')';
        return '(' . implode(' || ', $parts) . ')';
    }
}
if (!function_exists('fl_sql_datediff')) {
    /** Diferencia en días completos entre dos columnas/expresiones de fecha ($a - $b). */
    function fl_sql_datediff(PDO $pdo, string $a, string $b): string {
        return fl_is_mysql($pdo) ? "DATEDIFF($a, $b)" : "CAST(julianday(date($a)) - julianday(date($b)) AS INTEGER)";
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS DEL DOMINIO — claves EXACTAS del esquema fl_*
// Cada entrada: ['label' => …, 'color' => token, 'icon' => lucide?]
// ═══════════════════════════════════════════════════════════════════════════

function fl_combustibles(): array {
    // Claves IDÉNTICAS a la lista «combustible» de Captación de vehículos
    // (cv_opciones): el volcado a inventario las copia sin traducir. Si aquí
    // faltara una clave (p. ej. hibrido_enchufable), ese dato se perdería.
    return [
        'gasolina'           => ['label' => 'Gasolina',           'color' => 'orange',  'icon' => 'fuel'],
        'diesel'             => ['label' => 'Diésel',             'color' => 'slate',   'icon' => 'fuel'],
        'hibrido'            => ['label' => 'Híbrido',            'color' => 'teal',    'icon' => 'leaf'],
        'hibrido_enchufable' => ['label' => 'Híbrido enchufable', 'color' => 'lime',    'icon' => 'plug-zap'],
        'electrico'          => ['label' => 'Eléctrico',          'color' => 'emerald', 'icon' => 'zap'],
        'glp'                => ['label' => 'GLP',                'color' => 'sky',     'icon' => 'flame'],
        'gnc'                => ['label' => 'GNC',                'color' => 'indigo',  'icon' => 'flame'],
    ];
}
function fl_cambios(): array {
    return [
        'manual'      => ['label' => 'Manual',      'color' => 'slate',  'icon' => 'settings-2'],
        'automatico'  => ['label' => 'Automático',  'color' => 'indigo', 'icon' => 'cog'],
    ];
}

// ── Catálogos compartidos con Captación de vehículos ────────────────────────
// Las CLAVES son exactamente las de cv_opciones (listas etiqueta_dgt,
// uso_anterior, num_llaves, rueda_repuesto, estado_general, estado_pintura,
// estado_neumaticos) para que los datos viajen entre módulos sin traducción.
function fl_etiquetas_dgt(): array {
    return [
        '0'   => ['label' => '0 (Cero emisiones)', 'color' => 'blue',    'icon' => 'badge'],
        'eco' => ['label' => 'ECO',                'color' => 'emerald', 'icon' => 'badge'],
        'c'   => ['label' => 'C',                  'color' => 'amber',   'icon' => 'badge'],
        'b'   => ['label' => 'B',                  'color' => 'orange',  'icon' => 'badge'],
        'sin' => ['label' => 'Sin etiqueta',       'color' => 'slate',   'icon' => 'badge-x'],
    ];
}
function fl_usos_anteriores(): array {
    return [
        'particular'  => ['label' => 'Particular',    'color' => 'slate'],
        'taxi'        => ['label' => 'Taxi/VTC',      'color' => 'amber'],
        'rent_a_car'  => ['label' => 'Rent a car',    'color' => 'sky'],
        'autoescuela' => ['label' => 'Autoescuela',   'color' => 'violet'],
        'empresa'     => ['label' => 'Empresa/Flota', 'color' => 'blue'],
        'desconocido' => ['label' => 'Desconocido',   'color' => 'slate'],
    ];
}
function fl_num_llaves(): array {
    return [
        '1' => ['label' => '1 llave',  'color' => 'amber'],
        '2' => ['label' => '2 llaves', 'color' => 'emerald'],
        '0' => ['label' => 'Ninguna',  'color' => 'red'],
    ];
}
function fl_ruedas_repuesto(): array {
    return [
        'completa' => ['label' => 'Rueda completa',    'color' => 'emerald'],
        'galleta'  => ['label' => 'Rueda galleta',     'color' => 'amber'],
        'kit'      => ['label' => 'Kit antipinchazos', 'color' => 'sky'],
        'no'       => ['label' => 'Sin repuesto',      'color' => 'red'],
    ];
}
/** Estado general (carrocería y tapicería) — lista `estado_general` de captación. */
function fl_estados_generales(): array {
    return [
        'excelente' => ['label' => 'Excelente', 'color' => 'emerald'],
        'bueno'     => ['label' => 'Bueno',     'color' => 'sky'],
        'regular'   => ['label' => 'Regular',   'color' => 'amber'],
        'malo'      => ['label' => 'Malo',      'color' => 'red'],
    ];
}
function fl_estados_pintura(): array {
    return [
        'original' => ['label' => 'Original',                'color' => 'emerald'],
        'parcial'  => ['label' => 'Parcialmente repintado',  'color' => 'amber'],
        'total'    => ['label' => 'Totalmente repintado',    'color' => 'orange'],
    ];
}
function fl_estados_neumaticos(): array {
    return [
        'nuevos'  => ['label' => 'Nuevos',         'color' => 'emerald'],
        'buenos'  => ['label' => 'Buenos',         'color' => 'sky'],
        'medio'   => ['label' => 'Medio desgaste', 'color' => 'amber'],
        'cambiar' => ['label' => 'Para cambiar',   'color' => 'red'],
    ];
}
/**
 * Campos que llegan 1:1 desde una captación (cv_captaciones → fl_vehiculos):
 * columna => ['label', 'tipo'] con tipo texto|bool|int|dec|fecha|<catálogo>.
 * Fuente única para el formulario, el guardado, el historial y la ficha.
 */
function fl_campos_captacion(): array {
    return [
        'fecha_matriculacion' => ['label' => 'Fecha de matriculación', 'tipo' => 'fecha'],
        'cilindrada'          => ['label' => 'Cilindrada (cc)',        'tipo' => 'int'],
        'etiqueta_dgt'        => ['label' => 'Etiqueta medioambiental','tipo' => 'etiqueta_dgt'],
        'itv_vigente'         => ['label' => 'ITV en vigor',           'tipo' => 'bool'],
        'itv_caducidad'       => ['label' => 'Caducidad de la ITV',    'tipo' => 'fecha'],
        'num_propietarios'    => ['label' => 'Número de propietarios', 'tipo' => 'int'],
        'uso_anterior'        => ['label' => 'Uso anterior',           'tipo' => 'uso_anterior'],
        'tiene_cargas'        => ['label' => 'Tiene cargas',           'tipo' => 'bool'],
        'cargas_importe'      => ['label' => 'Importe de las cargas',  'tipo' => 'dec'],
        'cargas_entidad'      => ['label' => 'Entidad de las cargas',  'tipo' => 'texto'],
        'embargos'            => ['label' => 'Embargos',               'tipo' => 'bool'],
        'impuesto_al_dia'     => ['label' => 'Impuesto de circulación al día', 'tipo' => 'bool'],
        'siniestros'          => ['label' => 'Siniestros declarados',  'tipo' => 'bool'],
        'siniestros_desc'     => ['label' => 'Descripción de los siniestros', 'tipo' => 'texto'],
        'num_llaves'          => ['label' => 'Llaves',                 'tipo' => 'num_llaves'],
        'mando_adicional'     => ['label' => 'Mando adicional',        'tipo' => 'bool'],
        'manuales'            => ['label' => 'Manuales',               'tipo' => 'bool'],
        'rueda_repuesto'      => ['label' => 'Rueda de repuesto',      'tipo' => 'rueda_repuesto'],
        'gato_herramientas'   => ['label' => 'Gato y herramientas',    'tipo' => 'bool'],
        'alfombrillas'        => ['label' => 'Alfombrillas',           'tipo' => 'bool'],
        'chaleco_triangulos'  => ['label' => 'Chaleco y triángulos',   'tipo' => 'bool'],
        'extras'              => ['label' => 'Extras y equipamiento',  'tipo' => 'texto'],
        'estado_carroceria'   => ['label' => 'Estado de la carrocería','tipo' => 'estado_general'],
        'danos_desc'          => ['label' => 'Daños visibles',         'tipo' => 'texto'],
        'estado_pintura'      => ['label' => 'Estado de la pintura',   'tipo' => 'estado_pintura'],
        'estado_tapiceria'    => ['label' => 'Estado de la tapicería', 'tipo' => 'estado_general'],
        'estado_neumaticos'   => ['label' => 'Estado de los neumáticos', 'tipo' => 'estado_neumaticos'],
        'correa_cambiada'     => ['label' => 'Correa de distribución cambiada', 'tipo' => 'bool'],
        'correa_km'           => ['label' => 'Km de cambio de la correa', 'tipo' => 'int'],
        'testigos'            => ['label' => 'Testigos encendidos',    'tipo' => 'bool'],
        'testigos_desc'       => ['label' => 'Testigos: detalle',      'tipo' => 'texto'],
        'arranca_ok'          => ['label' => 'Arranca y circula',      'tipo' => 'bool'],
        'averias'             => ['label' => 'Averías conocidas',      'tipo' => 'texto'],
        'obs_mecanicas'       => ['label' => 'Observaciones mecánicas','tipo' => 'texto'],
    ];
}
/** Catálogo (array de fl_badge) del tipo de un campo de fl_campos_captacion, o null. */
function fl_catalogo_por_tipo(string $tipo): ?array {
    switch ($tipo) {
        case 'etiqueta_dgt':      return fl_etiquetas_dgt();
        case 'uso_anterior':      return fl_usos_anteriores();
        case 'num_llaves':        return fl_num_llaves();
        case 'rueda_repuesto':    return fl_ruedas_repuesto();
        case 'estado_general':    return fl_estados_generales();
        case 'estado_pintura':    return fl_estados_pintura();
        case 'estado_neumaticos': return fl_estados_neumaticos();
    }
    return null;
}
/** Valor legible (para historial y ficha) de un campo de fl_campos_captacion. */
function fl_valor_captacion_legible(string $campo, $valor): string {
    $def = fl_campos_captacion()[$campo] ?? null;
    if (!$def) return (string)$valor;
    if ($valor === null || $valor === '') return '—';
    switch ($def['tipo']) {
        case 'bool':  return (int)$valor === 1 ? 'Sí' : 'No';
        case 'fecha': return fl_date_es((string)$valor);
        case 'dec':   return fl_money($valor);
        case 'int':   return $campo === 'correa_km' ? fl_km($valor) : (string)(int)$valor;
        case 'texto': return (string)$valor;
    }
    $cat = fl_catalogo_por_tipo((string)$def['tipo']);
    return $cat[(string)$valor]['label'] ?? (string)$valor;
}
function fl_tipos_documento(): array {
    return [
        'ficha_tecnica'      => ['label' => 'Ficha técnica',          'color' => 'blue',    'icon' => 'file-text'],
        'permiso_circulacion'=> ['label' => 'Permiso de circulación', 'color' => 'indigo',  'icon' => 'file-badge'],
        'itv'                => ['label' => 'ITV',                    'color' => 'emerald', 'icon' => 'shield-check'],
        'factura_compra'     => ['label' => 'Factura de compra',      'color' => 'amber',   'icon' => 'receipt'],
        'tasacion'           => ['label' => 'Informe de tasación',    'color' => 'violet',  'icon' => 'clipboard-check'],
        'otro'               => ['label' => 'Otro',                   'color' => 'slate',   'icon' => 'file'],
    ];
}
function fl_tipos_operacion(): array {
    return [
        'reserva' => ['label' => 'Reserva', 'color' => 'violet', 'icon' => 'bookmark'],
        'venta'   => ['label' => 'Venta',   'color' => 'blue',   'icon' => 'handshake'],
    ];
}
function fl_estados_operacion(): array {
    return [
        'activa'     => ['label' => 'Activa',              'color' => 'emerald'],
        'convertida' => ['label' => 'Convertida en venta', 'color' => 'blue'],
        'cancelada'  => ['label' => 'Cancelada',           'color' => 'red'],
    ];
}
/** Compat con ui.php (fl_type_chip): tipo = combustible. */
function fl_type_label(?string $t): string { return fl_combustibles()[$t]['label'] ?? (string)$t; }
function fl_type_icon(?string $t): string  { return fl_combustibles()[$t]['icon']  ?? 'car-front'; }
function fl_days_until(?string $iso): ?int {
    if (!$iso) return null;
    $t = strtotime(substr((string)$iso, 0, 10) . ' 00:00:00');
    if ($t === false) return null;
    return (int)floor(($t - strtotime(fl_today() . ' 00:00:00')) / 86400);
}

// ═══════════════════════════════════════════════════════════════════════════
// ESTADOS DE CICLO DE VIDA (tabla fl_estados, configurables + claves sistema)
// ═══════════════════════════════════════════════════════════════════════════

/** Todos los estados activos ordenados: id => ['id','clave','nombre','color','orden','es_sistema']. */
function fl_estados(bool $incluirInactivos = false): array {
    static $cache = null;
    if ($cache === null) {
        $pdo = $GLOBALS['pdo'];
        $rows = $pdo->query('SELECT * FROM fl_estados ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $cache = [];
        foreach ($rows as $r) $cache[(int)$r['id']] = $r;
    }
    if ($incluirInactivos) return $cache;
    return array_filter($cache, fn($e) => (int)$e['activo'] === 1);
}
/** Estado por id (o null). */
function fl_estado(?int $id): ?array {
    return $id ? (fl_estados(true)[$id] ?? null) : null;
}
/** Estado por clave de sistema ('disponible', 'reservado', 'vendido', …). */
function fl_estado_by_clave(string $clave): ?array {
    foreach (fl_estados(true) as $e) if ($e['clave'] === $clave) return $e;
    return null;
}
/** Badge de estado de vehículo (chip de color desde fl_estados). */
function fl_estado_badge(?int $estadoId): string {
    $e = fl_estado($estadoId);
    if (!$e) return '<span class="text-secondary text-xs">—</span>';
    return fl_badge([$e['clave'] => ['label' => $e['nombre'], 'color' => $e['color']]], $e['clave']);
}
/** Invalida la caché de estados (tras estado_save/estado_delete). */
function fl_estados_reset_cache(): void {
    // static local: truco de reset vía closure no disponible — reejecutar consulta
    // en la siguiente petición es suficiente (las acciones responden JSON y salen).
}

// ═══════════════════════════════════════════════════════════════════════════
// FORMATO es-ES
// ═══════════════════════════════════════════════════════════════════════════

function fl_money($v, string $suffix = ' €'): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 2, ',', '.') . $suffix;
}
function fl_km($v): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 0, ',', '.') . ' km';
}
function fl_date_es(?string $iso): string {
    if (!$iso) return '—';
    $t = strtotime($iso);
    return $t ? date('d/m/Y', $t) : '—';
}
function fl_datetime_es(?string $iso): string {
    if (!$iso) return '—';
    $t = strtotime($iso);
    return $t ? date('d/m/Y H:i', $t) : '—';
}
/** Decimal desde input es-ES ("1.500,50" o "1500.50") → float|null. */
function fl_dec($raw): ?float {
    $v = trim((string)$raw);
    if ($v === '') return null;
    if (strpos($v, ',') !== false) $v = str_replace(['.', ','], ['', '.'], $v);
    return is_numeric($v) ? (float)$v : null;
}
function fl_ago(?string $iso): string {
    if (!$iso) return '—';
    $t = strtotime($iso);
    if (!$t) return '—';
    $d = time() - $t;
    if ($d < 60) return 'hace unos segundos';
    if ($d < 3600) return 'hace ' . floor($d / 60) . ' min';
    if ($d < 86400) return 'hace ' . floor($d / 3600) . ' h';
    return 'hace ' . floor($d / 86400) . ' días';
}
/** Días en stock: desde fecha_alta hasta hoy (o hasta fecha_venta si vendido). */
function fl_dias_stock(array $vehiculo): int {
    $desde = strtotime(substr((string)($vehiculo['fecha_alta'] ?: $vehiculo['created_at'] ?? ''), 0, 10));
    if (!$desde) return 0;
    $hasta = !empty($vehiculo['fecha_venta']) ? strtotime(substr((string)$vehiculo['fecha_venta'], 0, 10)) : time();
    return max(0, (int)floor(($hasta - $desde) / 86400));
}
/** Chip de días en stock (verde <30 · ámbar 30-90 · rojo >90). */
function fl_stock_chip(array $vehiculo): string {
    $d = fl_dias_stock($vehiculo);
    if ($d <= 30)      $cls = 'bg-emerald-50 text-emerald-700 border-emerald-200';
    elseif ($d <= 90)  $cls = 'bg-amber-50 text-amber-700 border-amber-200';
    else               $cls = 'bg-red-50 text-red-700 border-red-200';
    return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap ' . $cls . '" title="Días en stock">'
         . '<i data-lucide="calendar-clock" class="w-3 h-3"></i>' . $d . ' d</span>';
}

// ═══════════════════════════════════════════════════════════════════════════
// AJUSTES (core_settings) · NOTIFICACIONES · HISTORIAL
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Almacén propio del módulo para sus ajustes (`fl_*`).
 *
 * Por qué existe: los datos de empresa se guardaban SOLO en `core_settings` con
 * un upsert que asumía una forma concreta de esa tabla (PK en setting_key,
 * columna setting_group) y que además tragaba cualquier excepción en silencio →
 * la acción respondía «Guardado correctamente» aunque no se escribiera nada
 * (falso positivo confirmado en producción: al recargar, campos vacíos).
 * Ahora la fuente de verdad de los ajustes del módulo es `fl_settings`, y
 * `core_settings` se sigue actualizando en modo «best effort» para que los
 * ajustes queden visibles también para el core.
 */
function fl_settings_ensure(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    $pdo = $GLOBALS['pdo'];
    // Sondeo SIN DDL: en MySQL cualquier CREATE TABLE —incluso IF NOT EXISTS
    // sobre una tabla que ya existe— hace COMMIT implícito. Como fl_now() acaba
    // llamando aquí (vía fl_tz → fl_setting_get), el CREATE incondicional mataba
    // la transacción de inventario_push: el volcado se escribía en autocommit y
    // el commit() final reventaba con «There is no active transaction».
    // (`!== false` por si el PDO del core va en ERRMODE_SILENT: ahí query()
    // devuelve false en vez de lanzar excepción.)
    try { if ($pdo->query('SELECT 1 FROM fl_settings LIMIT 1') !== false) return $ok = true; } catch (Throwable $e) {}
    // La tabla no existe y hay una transacción abierta: NO se puede crear ahora
    // (el DDL la cerraría). Se responde false SIN cachear para reintentar en la
    // siguiente llamada fuera de transacción; los lectores caen a core_settings.
    if ($pdo->inTransaction()) return false;
    $ok = false;
    try {
        // CREATE IF NOT EXISTS en runtime (excepción consciente a «el esquema
        // vive en db/install.*.sql»): en instalaciones ya existentes el install
        // no se vuelve a ejecutar y la tabla nueva no llegaría nunca.
        if (fl_is_mysql($pdo)) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS fl_settings (
                          clave VARCHAR(120) NOT NULL PRIMARY KEY,
                          valor TEXT NULL,
                          updated_at DATETIME NULL
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS fl_settings (
                          clave VARCHAR(120) NOT NULL PRIMARY KEY,
                          valor TEXT,
                          updated_at TEXT
                        )');
        }
        $ok = true;
    } catch (Throwable $e) { $ok = false; }
    return $ok;
}

/** Lee un ajuste: primero fl_settings (módulo), luego core_settings (core). */
function fl_setting_get(string $key, $default = null) {
    if (fl_settings_ensure()) {
        try {
            $st = $GLOBALS['pdo']->prepare('SELECT valor FROM fl_settings WHERE clave = ?');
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
function fl_setting_set(string $key, $value, string $grupo = 'flota'): bool {
    $pdo   = $GLOBALS['pdo'];
    $valor = (string)$value;
    $guardado = false;

    // 1) Almacén del módulo (autoritativo).
    if (fl_settings_ensure()) {
        try {
            $st = $pdo->prepare('UPDATE fl_settings SET valor = ?, updated_at = ? WHERE clave = ?');
            $st->execute([$valor, fl_now(), $key]);
            if ($st->rowCount() < 1) {
                $sel = $pdo->prepare('SELECT COUNT(*) FROM fl_settings WHERE clave = ?');
                $sel->execute([$key]);
                if (!(int)$sel->fetchColumn()) {
                    $pdo->prepare('INSERT INTO fl_settings (clave, valor, updated_at) VALUES (?,?,?)')
                        ->execute([$key, $valor, fl_now()]);
                }
            }
            $sel = $pdo->prepare('SELECT valor FROM fl_settings WHERE clave = ?');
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
    } catch (Throwable $e) { /* core_settings inaccesible: manda fl_settings */ }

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

// fl_current_user_name() / fl_current_user_id() vienen de permissions.php.

/**
 * Registra un cambio en el historial del vehículo (regla del módulo: todo
 * cambio relevante — estado, precio, cliente, campos — queda auditado).
 * $tipo: estado | precio | cliente | campo | foto | documento | operacion | sistema
 */
function fl_historial_log(int $vehiculoId, string $tipo, string $campo, $old, $new, ?string $usuario = null): void {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare('INSERT INTO fl_historial (vehiculo_id, tipo, campo, valor_anterior, valor_nuevo, usuario, created_at)
                             VALUES (?,?,?,?,?,?,?)');
        $st->execute([
            $vehiculoId, $tipo, $campo,
            $old === null ? null : (string)$old,
            $new === null ? null : (string)$new,
            $usuario ?? fl_current_user_name(),
            fl_now(),
        ]);
    } catch (Throwable $e) { error_log('[flota historial] ' . $e->getMessage()); }
}

/**
 * Compara $old vs $post para los campos dados y registra en historial solo los
 * que cambian. $labels: campo => etiqueta legible. Devuelve nº de cambios.
 */
function fl_historial_diff(int $vehiculoId, array $oldRow, array $newRow, array $labels): int {
    $n = 0;
    foreach ($labels as $campo => $label) {
        $o = $oldRow[$campo] ?? null;
        $v = $newRow[$campo] ?? null;
        if ((string)$o === (string)$v) continue;
        $tipo = in_array($campo, ['precio_venta', 'precio_compra'], true) ? 'precio'
              : ($campo === 'estado_id' ? 'estado' : ($campo === 'cliente_id' ? 'cliente' : 'campo'));
        if ($campo === 'estado_id') {
            $o = fl_estado($o ? (int)$o : null)['nombre'] ?? $o;
            $v = fl_estado($v ? (int)$v : null)['nombre'] ?? $v;
        }
        fl_historial_log($vehiculoId, $tipo, $label, $o, $v);
        $n++;
    }
    return $n;
}

function fl_notify(int $userId, string $tipo, string $titulo, string $mensaje = '', string $link = ''): void {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare('INSERT INTO core_notifications (user_id, type, title, message, link, is_read, created_at)
                             VALUES (?,?,?,?,?,0,?)');
        $st->execute([$userId, $tipo, $titulo, $mensaje, $link, fl_now()]);
    } catch (Throwable $e) { /* tabla del core no disponible en algunos entornos */ }
}

// ═══════════════════════════════════════════════════════════════════════════
// VEHÍCULOS · CLIENTES · FETCH SEGURO
// ═══════════════════════════════════════════════════════════════════════════

/** Fetch por id con whitelist de tablas del módulo. */
function fl_fetch(string $table, int $id): ?array {
    static $white = ['fl_vehiculos', 'fl_estados', 'fl_fotos', 'fl_documentos', 'fl_operaciones', 'fl_historial', 'fl_fuentes', 'clients', 'users'];
    if (!in_array($table, $white, true)) return null;
    $st = $GLOBALS['pdo']->prepare("SELECT * FROM $table WHERE id = ?");
    $st->execute([$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}
/** Vehículo por id (null si no existe o está borrado, salvo $conBorrados). */
function fl_vehiculo(int $id, bool $conBorrados = false): ?array {
    $v = fl_fetch('fl_vehiculos', $id);
    if (!$v) return null;
    if (!$conBorrados && !empty($v['deleted_at'])) return null;
    return $v;
}
function fl_vehiculo_label(array $v): string {
    return trim(($v['marca'] ?? '') . ' ' . ($v['modelo'] ?? '')) . ' · ' . ($v['matricula'] ?? '');
}
/** Foto principal del vehículo (fila fl_fotos o null). */
function fl_foto_principal(int $vehiculoId): ?array {
    $pdo = $GLOBALS['pdo'];
    $st = $pdo->prepare('SELECT * FROM fl_fotos WHERE vehiculo_id = ? ORDER BY es_principal DESC, orden, id LIMIT 1');
    $st->execute([$vehiculoId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}
/** URL para servir una foto vía la acción foto_ver (nunca ruta de disco directa). */
function fl_foto_url(int $fotoId, string $view = 'flota_panel'): string {
    return 'router.php?view=' . rawurlencode($view) . '&action=foto_ver&id=' . $fotoId;
}
function fl_client_name(int $id): string {
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT name FROM clients WHERE id = ?');
        $st->execute([$id]);
        return (string)($st->fetchColumn() ?: 'Cliente #' . $id);
    } catch (Throwable $e) { return 'Cliente #' . $id; }
}
function fl_clients_options(): array {
    try {
        return $GLOBALS['pdo']->query('SELECT id, name FROM clients ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $e) { return []; }
}
function fl_users_options(): array {
    try {
        return $GLOBALS['pdo']->query('SELECT id, name FROM users ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $e) { return []; }
}
function fl_module_active(string $slug): bool {
    if (function_exists('core_module_active')) { try { return core_module_active($slug); } catch (Throwable $e) {} }
    return is_file(dirname(__DIR__, 2) . '/' . $slug . '/manifest.json');
}
function fl_crm_modules(): array {
    return [
        'flota' => ['name' => 'Flota · Compraventa'],
    ];
}
/** Marca una fuente de adquisición como usada; la crea si es nueva. Devuelve id|null. */
function fl_fuente_touch(?string $nombre): ?int {
    $nombre = trim((string)$nombre);
    if ($nombre === '') return null;
    $pdo = $GLOBALS['pdo'];
    $st = $pdo->prepare('SELECT id FROM fl_fuentes WHERE nombre = ?');
    $st->execute([$nombre]);
    $id = $st->fetchColumn();
    if ($id) {
        $pdo->prepare('UPDATE fl_fuentes SET veces_usada = veces_usada + 1 WHERE id = ?')->execute([(int)$id]);
        return (int)$id;
    }
    $pdo->prepare('INSERT INTO fl_fuentes (nombre, veces_usada, created_at) VALUES (?,1,?)')
        ->execute([$nombre, fl_now()]);
    return (int)$pdo->lastInsertId();
}

// ═══════════════════════════════════════════════════════════════════════════
// SUBIDA DE FICHEROS (fotos y documentos en storage/ del módulo)
// ═══════════════════════════════════════════════════════════════════════════

function fl_storage_dir(string $sub): string {
    return app_module_upload_dir('flota', $sub === 'docs' ? 'docs' : 'fotos');
}
/**
 * Guarda un $_FILES[...] individual. $tipo 'foto' (jpg/png/webp/gif/svg, máx 10MB)
 * o 'doc' (además pdf/doc/xls/txt, máx 20MB).
 * Devuelve ['ok'=>bool, 'error'?, 'filename'?, 'path'? (relativo al módulo), 'size'?, 'mime'?].
 */
function fl_save_upload(array $file, string $tipo = 'foto'): array {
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
    $dir  = fl_storage_dir($sub);
    $slug = date('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 10) . '.' . $ext;
    $dest = $dir . '/' . $slug;
    $moved = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $dest) : @rename($file['tmp_name'], $dest);
    if (!$moved) return ['ok' => false, 'error' => 'No se pudo guardar el fichero en el servidor.'];
    return [
        'ok' => true,
        'filename' => $name,
        'path' => 'storage/' . $sub . '/' . $slug,
        'size' => (int)$file['size'],
        'mime' => fl_mime_from_ext($ext),
    ];
}
function fl_mime_from_ext(string $ext): string {
    return [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'pdf' => 'application/pdf',
        'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv', 'txt' => 'text/plain',
    ][$ext] ?? 'application/octet-stream';
}
/** Ruta absoluta de un path relativo del módulo, validando que no escapa de storage/. */
function fl_storage_path(string $relPath): ?string {
    $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
    if (!str_starts_with($relPath, 'storage/') || str_contains($relPath, '..')) return null;
    $path = app_module_upload_dir('flota') . '/' . substr($relPath, strlen('storage/'));
    return is_file($path) ? $path : null;
}

// ═══════════════════════════════════════════════════════════════════════════
// DOCUMENTOS → MEDIATECA DEL CORE (uploads/media/, core_media — README_MEDIOS.md)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Raíz para uploads/media/: 3 niveles arriba de includes/ es la raíz real en
 * producción (modules/flota/includes → …/flota → …/modules → raíz core),
 * validado por la presencia de db.php ahí (mismo criterio usado en todo el
 * módulo para distinguir preview standalone de producción, p.ej. fl_require).
 * En preview (sin ese db.php) usa /workspace como pseudo-raíz compartida —
 * mismo patrón que proveedores/includes/documentos_helper.php::prov_documentos_root().
 */
function fl_documentos_root(): string {
    $tresNiveles = dirname(__DIR__, 3);
    if (is_file($tresNiveles . '/db.php')) {
        return $tresNiveles;
    }
    return dirname(__DIR__, 2);
}

/**
 * Sube un documento del vehículo a la mediateca del core
 * (uploads/media/flota_vehiculo/<vehiculo_id>/ — README_MEDIOS.md §4) en vez
 * de storage/docs/ propio del módulo: así el fichero puede gestionarse
 * también desde Medios. Devuelve ['ok'=>bool,'error'?,'filename'?,
 * 'path'? (relativo a fl_documentos_root(), el mismo que se guarda en
 * core_media.path),'size'?,'mime'?].
 */
function fl_save_documento_upload(array $file, int $vehiculoId): array {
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

    $relDir = 'uploads/media/flota_vehiculo/' . $vehiculoId;
    $dir    = fl_documentos_root() . '/' . $relDir;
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
        'mime'     => fl_mime_from_ext($ext),
    ];
}

/**
 * Ruta absoluta de un documento: esquema nuevo (uploads/media/… bajo
 * fl_documentos_root(), ver fl_save_documento_upload) o esquema legado
 * (storage/docs/… propio del módulo, de antes de migrar a Medios) — para no
 * romper el acceso a documentos ya subidos antes de este cambio. Ambos
 * validan que la ruta resuelta no escape de su raíz.
 */
function fl_documento_path(string $relPath): ?string {
    $root = realpath(fl_documentos_root());
    if ($root !== false) {
        $abs = realpath(fl_documentos_root() . '/' . $relPath);
        if ($abs !== false && strpos($abs, $root) === 0) return $abs;
    }
    return fl_storage_path($relPath);
}

// ═══════════════════════════════════════════════════════════════════════════
// LISTADOS: querystring, orden, paginación
// ═══════════════════════════════════════════════════════════════════════════

/** Querystring actual con overrides/removes: fl_qs(['p'=>2], ['q']). */
function fl_qs(array $overrides = [], array $remove = []): string {
    $params = $_GET;
    unset($params['action'], $params['ajax'], $params['partial']);
    foreach ($remove as $k) unset($params[$k]);
    foreach ($overrides as $k => $v) $params[$k] = $v;
    return 'router.php?' . http_build_query($params);
}
/** [col, dir] saneados desde $_GET['s']/$_GET['d'] contra whitelist. */
function fl_sort(array $allowed, string $default, string $defaultDir = 'desc'): array {
    $s = (string)($_GET['s'] ?? $default);
    $d = strtolower((string)($_GET['d'] ?? $defaultDir)) === 'asc' ? 'asc' : 'desc';
    if (!in_array($s, $allowed, true)) $s = $default;
    return [$s, $d];
}
function fl_per_page(int $default = 25): int {
    $pp = (int)($_GET['pp'] ?? $default);
    return in_array($pp, [10, 25, 50, 100], true) ? $pp : $default;
}
/** [page, lastPage, offset] desde $_GET['p']. */
function fl_paginate(int $total, int $perPage = 25): array {
    $last = max(1, (int)ceil($total / max(1, $perPage)));
    $page = min($last, max(1, (int)($_GET['p'] ?? 1)));
    return [$page, $last, ($page - 1) * $perPage];
}
