<?php
/**
 * GOOGLE BUSINESS · Gestión de fichas de Google Business Profile — Helpers.
 * Catálogos del dominio (métodos de conexión, estados, categorías de negocio,
 * atributos, tipos de post, categorías de foto, tendencias), completitud de
 * ficha, ficha activa (switcher global), historial, tareas manuales,
 * formato es-ES, ajustes, subida de ficheros y utilidades de listados.
 *
 * Convención: UI en español, fechas DD/MM/YYYY en pantalla; en BD siempre ISO
 * (Y-m-d) y decimales con punto. Prefijo gb_ en funciones y tablas.
 */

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

if (!function_exists('gb_action_respond')) {
    /** Devuelve el array (flujo normal) o, si el cliente pide JSON, lo emite y corta. */
    function gb_action_respond(array $r): array {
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
    && empty($GLOBALS['__gb_fatal_json_hook'])) {
    $GLOBALS['__gb_fatal_json_hook'] = true;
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

if (!function_exists('gb_is_mysql')) {
    function gb_is_mysql(PDO $pdo): bool {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }
}
if (!function_exists('gb_sql_now')) {
    function gb_sql_now(PDO $pdo): string {
        return gb_is_mysql($pdo) ? 'NOW()' : "datetime('now')";
    }
}
if (!function_exists('gb_sql_today')) {
    function gb_sql_today(PDO $pdo): string {
        return gb_is_mysql($pdo) ? 'CURDATE()' : "date('now')";
    }
}
if (!function_exists('gb_sql_date_add_days')) {
    function gb_sql_date_add_days(PDO $pdo, int $days): string {
        if (gb_is_mysql($pdo)) {
            return $days >= 0
                ? "DATE_ADD(CURDATE(), INTERVAL $days DAY)"
                : 'DATE_SUB(CURDATE(), INTERVAL ' . abs($days) . ' DAY)';
        }
        return "date('now','" . ($days >= 0 ? '+' : '-') . abs($days) . " days')";
    }
}
if (!function_exists('gb_sql_month_expr')) {
    function gb_sql_month_expr(PDO $pdo, string $expr): string {
        return gb_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y-%m')" : "strftime('%Y-%m', $expr)";
    }
}
if (!function_exists('gb_sql_year_expr')) {
    function gb_sql_year_expr(PDO $pdo, string $expr): string {
        return gb_is_mysql($pdo) ? "DATE_FORMAT($expr, '%Y')" : "strftime('%Y', $expr)";
    }
}
if (!function_exists('gb_sql_concat')) {
    /** CONCAT() en MySQL, `||` en SQLite (en MySQL `||` es OR lógico). */
    function gb_sql_concat(PDO $pdo, string ...$parts): string {
        if (gb_is_mysql($pdo)) return 'CONCAT(' . implode(', ', $parts) . ')';
        return '(' . implode(' || ', $parts) . ')';
    }
}
if (!function_exists('gb_sql_datediff')) {
    /** Diferencia en días completos entre dos columnas/expresiones de fecha ($a - $b). */
    function gb_sql_datediff(PDO $pdo, string $a, string $b): string {
        return gb_is_mysql($pdo) ? "DATEDIFF($a, $b)" : "CAST(julianday(date($a)) - julianday(date($b)) AS INTEGER)";
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS DEL DOMINIO — claves EXACTAS del esquema gb_*
// Cada entrada: ['label' => …, 'color' => token, 'icon' => lucide?]
// ═══════════════════════════════════════════════════════════════════════════

function gb_metodos_conexion(): array {
    return [
        'oauth'   => ['label' => 'API oficial (OAuth)',     'color' => 'emerald', 'icon' => 'plug-zap'],
        'agencia' => ['label' => 'Administrador / Agencia', 'color' => 'violet',  'icon' => 'briefcase'],
        'manual'  => ['label' => 'Manual / asistida',       'color' => 'amber',   'icon' => 'clipboard-list'],
    ];
}
function gb_estados_cuenta(): array {
    return [
        'conectada' => ['label' => 'Conectada',       'color' => 'emerald', 'icon' => 'check-circle-2'],
        'expirada'  => ['label' => 'Token caducado',  'color' => 'amber',   'icon' => 'timer-off'],
        'manual'    => ['label' => 'Manual',          'color' => 'sky',     'icon' => 'hand'],
        'error'     => ['label' => 'Error',           'color' => 'red',     'icon' => 'alert-triangle'],
    ];
}
function gb_estados_listing(): array {
    return [
        'activa'     => ['label' => 'Activa',                 'color' => 'emerald'],
        'pendiente'  => ['label' => 'Pendiente verificación', 'color' => 'amber'],
        'suspendida' => ['label' => 'Suspendida',             'color' => 'red'],
    ];
}
function gb_tipos_post(): array {
    return [
        'novedad' => ['label' => 'Novedad', 'color' => 'blue',   'icon' => 'megaphone'],
        'oferta'  => ['label' => 'Oferta',  'color' => 'orange', 'icon' => 'badge-percent'],
        'evento'  => ['label' => 'Evento',  'color' => 'violet', 'icon' => 'calendar-days'],
    ];
}
function gb_estados_post(): array {
    return [
        'borrador'   => ['label' => 'Borrador',   'color' => 'slate'],
        'programado' => ['label' => 'Programado', 'color' => 'sky'],
        'publicado'  => ['label' => 'Publicado',  'color' => 'emerald'],
        'error'      => ['label' => 'Error',      'color' => 'red'],
    ];
}
function gb_botones_post(): array {
    return [
        'ninguno'  => ['label' => 'Sin botón',    'icon' => 'minus'],
        'llamar'   => ['label' => 'Llamar',       'icon' => 'phone'],
        'reservar' => ['label' => 'Reservar',     'icon' => 'calendar-check'],
        'mas_info' => ['label' => 'Más información', 'icon' => 'info'],
        'comprar'  => ['label' => 'Comprar',      'icon' => 'shopping-cart'],
    ];
}
function gb_categorias_foto(): array {
    return [
        'logo'      => ['label' => 'Logotipo',          'color' => 'indigo',  'icon' => 'badge'],
        'portada'   => ['label' => 'Portada',           'color' => 'blue',    'icon' => 'image'],
        'interior'  => ['label' => 'Interior',          'color' => 'teal',    'icon' => 'lamp'],
        'equipo'    => ['label' => 'Equipo',            'color' => 'violet',  'icon' => 'users'],
        'productos' => ['label' => 'Productos/Trabajos','color' => 'orange',  'icon' => 'package'],
    ];
}
function gb_tendencias(): array {
    return [
        'subiendo' => ['label' => 'Subiendo', 'color' => 'emerald', 'icon' => 'trending-up'],
        'estable'  => ['label' => 'Estable',  'color' => 'slate',   'icon' => 'move-right'],
        'bajando'  => ['label' => 'Bajando',  'color' => 'red',     'icon' => 'trending-down'],
    ];
}
function gb_tipos_recomendacion(): array {
    return [
        'keyword'   => ['label' => 'Posicionar keyword',  'color' => 'indigo',  'icon' => 'search'],
        'post'      => ['label' => 'Publicar sobre tema', 'color' => 'blue',    'icon' => 'megaphone'],
        'categoria' => ['label' => 'Añadir categoría',    'color' => 'violet',  'icon' => 'tags'],
        'atributo'  => ['label' => 'Añadir atributo',     'color' => 'teal',    'icon' => 'list-checks'],
        'review'    => ['label' => 'Responder reseñas',   'color' => 'amber',   'icon' => 'message-square'],
        'foto'      => ['label' => 'Subir fotos',         'color' => 'orange',  'icon' => 'camera'],
        'horario'   => ['label' => 'Revisar horarios',    'color' => 'sky',     'icon' => 'clock'],
    ];
}
function gb_tonos_marca(): array {
    return [
        'cercano'   => ['label' => 'Cercano y amable'],
        'formal'    => ['label' => 'Formal y profesional'],
        'comercial' => ['label' => 'Comercial / ventas'],
    ];
}
/** Atributos de negocio soportados (multi-select de la ficha). */
function gb_atributos(): array {
    return [
        'parking'       => ['label' => 'Parking propio',        'icon' => 'circle-parking'],
        'accesible'     => ['label' => 'Accesible',             'icon' => 'accessibility'],
        'wifi'          => ['label' => 'Wi-Fi gratis',          'icon' => 'wifi'],
        'terraza'       => ['label' => 'Terraza',               'icon' => 'sun'],
        'tarjeta'       => ['label' => 'Pago con tarjeta',      'icon' => 'credit-card'],
        'cita_previa'   => ['label' => 'Con cita previa',       'icon' => 'calendar-check'],
        'domicilio'     => ['label' => 'Servicio a domicilio',  'icon' => 'truck'],
        'recogida'      => ['label' => 'Recogida en tienda',    'icon' => 'shopping-bag'],
        'mascotas'      => ['label' => 'Admite mascotas',       'icon' => 'paw-print'],
        'lgbtq'         => ['label' => 'Espacio seguro LGTBIQ+','icon' => 'heart'],
    ];
}
/** Categorías de negocio (catálogo abreviado tipo GBP; texto libre permitido). */
function gb_categorias_negocio(): array {
    return [
        'Restaurante', 'Cafetería', 'Bar de tapas', 'Peluquería', 'Peluquería canina',
        'Clínica veterinaria', 'Clínica dental', 'Fisioterapeuta', 'Gimnasio',
        'Tienda de ropa', 'Zapatería', 'Ferretería', 'Floristería', 'Panadería',
        'Inmobiliaria', 'Correduría de seguros', 'Asesoría fiscal', 'Abogado',
        'Taller mecánico', 'Concesionario de coches', 'Autoescuela',
        'Empresa de reformas', 'Fontanero', 'Electricista', 'Cerrajero',
        'Agencia de marketing', 'Tienda de informática', 'Academia de idiomas',
        'Centro de estética', 'Óptica', 'Farmacia', 'Frutería', 'Carnicería',
    ];
}
function gb_dias_semana(): array {
    return ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
}
/** Festivos próximos (España, aproximación estática por MM-DD) para avisos de horario. */
function gb_festivos(): array {
    return [
        '01-01' => 'Año Nuevo', '01-06' => 'Reyes', '05-01' => 'Día del Trabajador',
        '08-15' => 'Asunción', '10-12' => 'Fiesta Nacional', '11-01' => 'Todos los Santos',
        '12-06' => 'Día de la Constitución', '12-08' => 'Inmaculada',
        '12-24' => 'Nochebuena', '12-25' => 'Navidad', '12-31' => 'Nochevieja',
    ];
}
/** Festivos dentro de los próximos $dias días: [['fecha'=>Y-m-d,'nombre'=>…], …]. */
function gb_festivos_proximos(int $dias = 30): array {
    $out = [];
    $hoy = strtotime(date('Y-m-d'));
    foreach (gb_festivos() as $mmdd => $nombre) {
        foreach ([date('Y'), (string)((int)date('Y') + 1)] as $anio) {
            $f = $anio . '-' . $mmdd;
            $t = strtotime($f);
            if ($t !== false && $t >= $hoy && $t <= $hoy + $dias * 86400) {
                $out[$f] = ['fecha' => $f, 'nombre' => $nombre];
            }
        }
    }
    ksort($out);
    return array_values($out);
}
function gb_days_until(?string $iso): ?int {
    if (!$iso) return null;
    $t = strtotime(substr((string)$iso, 0, 10) . ' 00:00:00');
    if ($t === false) return null;
    return (int)floor(($t - strtotime(date('Y-m-d') . ' 00:00:00')) / 86400);
}

// ═══════════════════════════════════════════════════════════════════════════
// FORMATO es-ES
// ═══════════════════════════════════════════════════════════════════════════

function gb_money($v, string $suffix = ' €'): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 2, ',', '.') . $suffix;
}
function gb_num($v): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v, 0, ',', '.');
}
function gb_date_es(?string $iso): string {
    if (!$iso) return '—';
    $t = strtotime($iso);
    return $t ? date('d/m/Y', $t) : '—';
}
function gb_datetime_es(?string $iso): string {
    if (!$iso) return '—';
    $t = strtotime($iso);
    return $t ? date('d/m/Y H:i', $t) : '—';
}
/** Decimal desde input es-ES ("1.500,50" o "1500.50") → float|null. */
function gb_dec($raw): ?float {
    $v = trim((string)$raw);
    if ($v === '') return null;
    if (strpos($v, ',') !== false) $v = str_replace(['.', ','], ['', '.'], $v);
    return is_numeric($v) ? (float)$v : null;
}
function gb_ago(?string $iso): string {
    if (!$iso) return '—';
    $t = strtotime($iso);
    if (!$t) return '—';
    $d = time() - $t;
    if ($d < 60) return 'hace unos segundos';
    if ($d < 3600) return 'hace ' . floor($d / 60) . ' min';
    if ($d < 86400) return 'hace ' . floor($d / 3600) . ' h';
    return 'hace ' . floor($d / 86400) . ' días';
}
/** Estrellas ★ (rating 1..5, admite decimales) como HTML compacto. */
function gb_stars($rating): string {
    $r = (float)$rating;
    $full = (int)floor($r + 0.001);
    $html = '<span class="inline-flex items-center gap-0.5 text-amber-500" title="' . number_format($r, 1, ',', '.') . '">';
    for ($i = 1; $i <= 5; $i++) {
        $cls = $i <= $full ? 'fill-amber-400 text-amber-400' : 'text-slate-300';
        $html .= '<i data-lucide="star" class="w-3.5 h-3.5 ' . $cls . '"></i>';
    }
    return $html . '</span>';
}

// ═══════════════════════════════════════════════════════════════════════════
// AJUSTES (core_settings) · NOTIFICACIONES · HISTORIAL · TAREAS
// ═══════════════════════════════════════════════════════════════════════════

function gb_setting_get(string $key, $default = null) {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare('SELECT setting_value FROM core_settings WHERE setting_key = ?');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? $default : $v;
    } catch (Throwable $e) { return $default; }
}
function gb_setting_set(string $key, $value, string $grupo = 'google_bussines'): void {
    $pdo = $GLOBALS['pdo'];
    try {
        if (gb_is_mysql($pdo)) {
            $st = $pdo->prepare('INSERT INTO core_settings (setting_key, setting_value, setting_group) VALUES (?,?,?)
                                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        } else {
            $st = $pdo->prepare('INSERT INTO core_settings (setting_key, setting_value, setting_group) VALUES (?,?,?)
                                 ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
        }
        $st->execute([$key, (string)$value, $grupo]);
    } catch (Throwable $e) {
        // Fallback: esquemas sin columna setting_group (p.ej. core_settings del
        // preview standalone) — upsert solo con clave/valor.
        try {
            if (gb_is_mysql($pdo)) {
                $st = $pdo->prepare('INSERT INTO core_settings (setting_key, setting_value) VALUES (?,?)
                                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
            } else {
                $st = $pdo->prepare('INSERT INTO core_settings (setting_key, setting_value) VALUES (?,?)
                                     ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
            }
            $st->execute([$key, (string)$value]);
        } catch (Throwable $e2) { /* tabla no disponible: silencioso */ }
    }
}

// gb_current_user_name() / gb_current_user_id() vienen de permissions.php.

/**
 * Registra un cambio en el historial de la ficha.
 * $tipo: campo | horario | foto | post | review | conexion | sistema
 */
function gb_historial_log(int $listingId, string $tipo, string $campo, $old, $new, ?string $usuario = null): void {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare('INSERT INTO gb_historial (listing_id, tipo, campo, valor_anterior, valor_nuevo, usuario, created_at)
                             VALUES (?,?,?,?,?,?,?)');
        $st->execute([
            $listingId, $tipo, $campo,
            $old === null ? null : (string)$old,
            $new === null ? null : (string)$new,
            $usuario ?? gb_current_user_name(),
            date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) { error_log('[google_bussines historial] ' . $e->getMessage()); }
}

/**
 * Compara $oldRow vs $newRow para los campos dados y registra en historial solo
 * los que cambian. $labels: campo => etiqueta legible. Devuelve nº de cambios.
 */
function gb_historial_diff(int $listingId, array $oldRow, array $newRow, array $labels, string $tipo = 'campo'): int {
    $n = 0;
    foreach ($labels as $campo => $label) {
        $o = $oldRow[$campo] ?? null;
        $v = $newRow[$campo] ?? null;
        if ((string)$o === (string)$v) continue;
        gb_historial_log($listingId, $tipo, $label, $o, $v);
        $n++;
    }
    return $n;
}

function gb_notify(int $userId, string $tipo, string $titulo, string $mensaje = '', string $link = ''): void {
    try {
        $pdo = $GLOBALS['pdo'];
        $st = $pdo->prepare('INSERT INTO core_notifications (user_id, type, title, message, link, is_read, created_at)
                             VALUES (?,?,?,?,?,0,?)');
        $st->execute([$userId, $tipo, $titulo, $mensaje, $link, date('Y-m-d H:i:s')]);
    } catch (Throwable $e) { /* tabla del core no disponible en algunos entornos */ }
}

/**
 * Crea una tarea "pendiente de aplicar en Google" (modo manual/asistido).
 * Se usa automáticamente cuando se edita una ficha de una cuenta con método
 * 'manual', y desde el radar/recomendaciones. Devuelve id de la tarea.
 */
function gb_tarea_crear(?int $listingId, string $titulo, string $detalle = '', string $origen = 'manual', ?int $cuentaId = null): int {
    $pdo = $GLOBALS['pdo'];
    if ($cuentaId === null && $listingId) {
        $l = gb_listing($listingId);
        $cuentaId = $l ? (int)$l['cuenta_id'] : null;
    }
    $st = $pdo->prepare('INSERT INTO gb_tareas (listing_id, cuenta_id, titulo, detalle, origen, estado, created_at)
                         VALUES (?,?,?,?,?,\'pendiente\',?)');
    $st->execute([$listingId, $cuentaId, $titulo, $detalle, $origen, date('Y-m-d H:i:s')]);
    return (int)$pdo->lastInsertId();
}

/** ¿La ficha pertenece a una cuenta de método manual? (→ los cambios generan tareas). */
function gb_listing_es_manual(int $listingId): bool {
    $l = gb_listing($listingId);
    if (!$l) return false;
    $c = gb_cuenta((int)$l['cuenta_id']);
    return $c ? $c['metodo'] === 'manual' : false;
}

/**
 * Crea un ticket en el CRM (reseña negativa → ticket). Detecta en runtime la
 * tabla de tickets del core; si no existe, crea una gb_tarea como fallback.
 * Devuelve ['ok'=>bool, 'ticket_id'=>int|null, 'fallback'=>bool].
 */
function gb_core_ticket_create(string $titulo, string $descripcion, ?int $clienteId = null): array {
    $pdo = $GLOBALS['pdo'];
    foreach (['tickets', 'crm_tickets', 'core_tickets', 'support_tickets'] as $tabla) {
        try {
            $cols = [];
            if (gb_is_mysql($pdo)) {
                $st = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
                $st->execute([$tabla]);
                $cols = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } else {
                $rows = $pdo->query('PRAGMA table_info(' . $tabla . ')')->fetchAll(PDO::FETCH_ASSOC) ?: [];
                foreach ($rows as $r) $cols[] = $r['name'];
            }
            if (!$cols) continue;
            $data = [];
            foreach ([['title', $titulo], ['subject', $titulo], ['titulo', $titulo]] as [$c, $v]) {
                if (in_array($c, $cols, true)) { $data[$c] = $v; break; }
            }
            foreach ([['description', $descripcion], ['message', $descripcion], ['descripcion', $descripcion]] as [$c, $v]) {
                if (in_array($c, $cols, true)) { $data[$c] = $v; break; }
            }
            if ($clienteId && in_array('client_id', $cols, true)) $data['client_id'] = $clienteId;
            if (in_array('status', $cols, true)) $data['status'] = 'open';
            if (in_array('estado', $cols, true)) $data['estado'] = 'abierto';
            if (in_array('created_at', $cols, true)) $data['created_at'] = date('Y-m-d H:i:s');
            if (!$data) continue;
            $sql = 'INSERT INTO ' . $tabla . ' (' . implode(',', array_keys($data)) . ') VALUES (' . rtrim(str_repeat('?,', count($data)), ',') . ')';
            $pdo->prepare($sql)->execute(array_values($data));
            return ['ok' => true, 'ticket_id' => (int)$pdo->lastInsertId(), 'fallback' => false];
        } catch (Throwable $e) { continue; }
    }
    $id = gb_tarea_crear(null, $titulo, $descripcion, 'review');
    return ['ok' => true, 'ticket_id' => $id, 'fallback' => true];
}

// ═══════════════════════════════════════════════════════════════════════════
// CUENTAS · FICHAS · COMPLETITUD · FICHA ACTIVA · FETCH SEGURO
// ═══════════════════════════════════════════════════════════════════════════

/** Fetch por id con whitelist de tablas del módulo. */
function gb_fetch(string $table, int $id): ?array {
    static $white = ['gb_cuentas', 'gb_listings', 'gb_posts', 'gb_fotos', 'gb_reviews', 'gb_preguntas',
                     'gb_keywords', 'gb_competidores', 'gb_recomendaciones', 'gb_alertas', 'gb_tareas',
                     'gb_horarios_especiales', 'gb_radar_config', 'clients'];
    if (!in_array($table, $white, true)) return null;
    $st = $GLOBALS['pdo']->prepare("SELECT * FROM $table WHERE id = ?");
    $st->execute([$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}
/** Cuenta por id (null si no existe o borrada, salvo $conBorradas). */
function gb_cuenta(int $id, bool $conBorradas = false): ?array {
    $c = gb_fetch('gb_cuentas', $id);
    if (!$c) return null;
    if (!$conBorradas && !empty($c['deleted_at'])) return null;
    return $c;
}
/** Ficha por id (null si no existe o borrada, salvo $conBorradas). */
function gb_listing(int $id, bool $conBorradas = false): ?array {
    $l = gb_fetch('gb_listings', $id);
    if (!$l) return null;
    if (!$conBorradas && !empty($l['deleted_at'])) return null;
    return $l;
}
/** Todas las fichas activas (para selectores): id => fila. */
function gb_listings_activos(): array {
    $rows = $GLOBALS['pdo']->query('SELECT * FROM gb_listings WHERE deleted_at IS NULL ORDER BY nombre')
        ->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $out = [];
    foreach ($rows as $r) $out[(int)$r['id']] = $r;
    return $out;
}
/**
 * Ficha activa del switcher global: $_GET['listing_id'] > ajuste guardado >
 * primera ficha. Devuelve la fila o null si no hay fichas.
 */
function gb_listing_activo(): ?array {
    $fichas = gb_listings_activos();
    if (!$fichas) return null;
    $id = (int)($_GET['listing_id'] ?? 0);
    if ($id && isset($fichas[$id])) return $fichas[$id];
    $saved = (int)gb_setting_get('gb_listing_activo', 0);
    if ($saved && isset($fichas[$saved])) return $fichas[$saved];
    return reset($fichas);
}
/** Decodifica un campo JSON-array de la fila (atributos, categorias_secundarias, keywords). */
function gb_json_list($raw): array {
    if (is_array($raw)) return $raw;
    $v = json_decode((string)$raw, true);
    return is_array($v) ? array_values(array_filter($v, fn($x) => $x !== '' && $x !== null)) : [];
}

/**
 * Calcula la completitud (%) de una ficha y el desglose de faltantes.
 * Devuelve ['pct' => int, 'faltan' => [etiqueta, …]].
 */
function gb_completitud_calc(array $l): array {
    $pdo = $GLOBALS['pdo'];
    $id = (int)$l['id'];
    $checks = [
        ['Nombre del negocio',    !empty($l['nombre']),              10],
        ['Dirección (NAP)',       !empty($l['direccion']),           10],
        ['Teléfono',              !empty($l['telefono']),            10],
        ['Categoría principal',   !empty($l['categoria_principal']), 10],
        ['Sitio web',             !empty($l['web']),                  5],
        ['Descripción (150+ car.)', strlen((string)($l['descripcion'] ?? '')) >= 150, 10],
        ['Atributos (3 o más)',   count(gb_json_list($l['atributos'] ?? '')) >= 3, 5],
        ['Ficha verificada',      (int)($l['verificado'] ?? 0) === 1, 10],
    ];
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM gb_horarios WHERE listing_id = ? AND (cerrado = 1 OR apertura1 IS NOT NULL)');
        $st->execute([$id]);
        $checks[] = ['Horario semanal', (int)$st->fetchColumn() >= 7, 10];
        $st = $pdo->prepare("SELECT COUNT(*) FROM gb_fotos WHERE listing_id = ? AND estado = 'subida'");
        $st->execute([$id]);
        $checks[] = ['Fotos (3 o más)', (int)$st->fetchColumn() >= 3, 10];
        $st = $pdo->prepare("SELECT COUNT(*) FROM gb_posts WHERE listing_id = ? AND estado = 'publicado'");
        $st->execute([$id]);
        $checks[] = ['Alguna publicación', (int)$st->fetchColumn() >= 1, 5];
        $st = $pdo->prepare('SELECT COUNT(*) FROM gb_reviews WHERE listing_id = ? AND respondida = 0');
        $st->execute([$id]);
        $checks[] = ['Reseñas sin responder', (int)$st->fetchColumn() === 0, 5];
    } catch (Throwable $e) { /* tablas aún no pobladas */ }
    $total = 0; $ok = 0; $faltan = [];
    foreach ($checks as [$label, $pasa, $peso]) {
        $total += $peso;
        if ($pasa) $ok += $peso; else $faltan[] = $label;
    }
    return ['pct' => $total ? (int)round($ok * 100 / $total) : 0, 'faltan' => $faltan];
}
/** Recalcula y persiste la completitud de una ficha. Devuelve el %. */
function gb_completitud_refresh(int $listingId): int {
    $l = gb_listing($listingId, true);
    if (!$l) return 0;
    $c = gb_completitud_calc($l);
    $GLOBALS['pdo']->prepare('UPDATE gb_listings SET completitud = ? WHERE id = ?')
        ->execute([$c['pct'], $listingId]);
    return $c['pct'];
}
/** Barra de completitud compacta (HTML). */
function gb_completitud_bar(int $pct): string {
    $pct = max(0, min(100, $pct));
    $accent = $pct >= 80 ? 'success' : ($pct >= 50 ? 'warning' : 'danger');
    $fallback = match ($accent) {
        'success' => 'bg-success',
        'warning' => 'bg-warning',
        default => 'bg-danger',
    };
    return '<div class="flex items-center gap-2 min-w-[90px]" title="Completitud ' . $pct . '%">'
         . '<div class="flex-1 h-1.5 rounded-full bg-neutral overflow-hidden" data-ds-component="progress" data-ds-accent="' . $accent . '" role="progressbar" aria-label="Completitud de la ficha" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '"><div class="h-full rounded-full ' . $fallback . '" data-ds-accent-role="indicator" style="width:' . max(2, $pct) . '%"></div></div>'
         . '<span class="text-[11px] font-semibold text-secondary tabular-nums">' . $pct . '%</span></div>';
}

function gb_client_name(int $id): string {
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT name FROM clients WHERE id = ?');
        $st->execute([$id]);
        return (string)($st->fetchColumn() ?: 'Cliente #' . $id);
    } catch (Throwable $e) { return 'Cliente #' . $id; }
}
function gb_clients_options(): array {
    try {
        return $GLOBALS['pdo']->query('SELECT id, name FROM clients ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $e) { return []; }
}
function gb_users_options(): array {
    try {
        return $GLOBALS['pdo']->query('SELECT id, name FROM users ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $e) { return []; }
}
function gb_module_active(string $slug): bool {
    if (function_exists('core_module_active')) { try { return core_module_active($slug); } catch (Throwable $e) {} }
    return is_file(dirname(__DIR__, 2) . '/' . $slug . '/manifest.json');
}
/** URL para servir una foto vía la acción foto_ver (nunca ruta de disco directa). */
function gb_foto_url(int $fotoId, string $view = 'gb_fotos'): string {
    return 'router.php?view=' . rawurlencode($view) . '&action=foto_ver&id=' . $fotoId;
}

// ═══════════════════════════════════════════════════════════════════════════
// SUBIDA DE FICHEROS (fotos en storage/ del módulo)
// ═══════════════════════════════════════════════════════════════════════════

function gb_storage_dir(string $sub = 'fotos'): string {
    return app_module_upload_dir('google_bussines', $sub === 'docs' ? 'docs' : 'fotos');
}
/**
 * Guarda un $_FILES[...] individual. $tipo 'foto' (jpg/png/webp/gif/svg, máx 10MB)
 * o 'doc' (además pdf/doc/xls/txt, máx 20MB).
 * Devuelve ['ok'=>bool, 'error'?, 'filename'?, 'path'? (relativo al módulo), 'size'?, 'mime'?].
 */
function gb_save_upload(array $file, string $tipo = 'foto'): array {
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
    $dir  = gb_storage_dir($sub);
    $slug = date('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 10) . '.' . $ext;
    $dest = $dir . '/' . $slug;
    $moved = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $dest) : @rename($file['tmp_name'], $dest);
    if (!$moved) return ['ok' => false, 'error' => 'No se pudo guardar el fichero en el servidor.'];
    return [
        'ok' => true,
        'filename' => $name,
        'path' => 'storage/' . $sub . '/' . $slug,
        'size' => (int)$file['size'],
        'mime' => gb_mime_from_ext($ext),
    ];
}
function gb_mime_from_ext(string $ext): string {
    return [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'pdf' => 'application/pdf',
        'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv', 'txt' => 'text/plain',
    ][$ext] ?? 'application/octet-stream';
}
/** Ruta absoluta de un path relativo del módulo, validando que no escapa de storage/. */
function gb_storage_path(string $relPath): ?string {
    $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
    if (!str_starts_with($relPath, 'storage/') || str_contains($relPath, '..')) return null;
    $path = app_module_upload_dir('google_bussines') . '/' . substr($relPath, strlen('storage/'));
    return is_file($path) ? $path : null;
}
/**
 * Genera un SVG ilustrativo a disco (imágenes de posts/fotos en modo demo/IA
 * sin proveedor de imagen). Devuelve path relativo al módulo o null.
 */
function gb_svg_placeholder(string $texto, string $color = '#6366f1', int $w = 640, int $h = 360): ?string {
    $dir = gb_storage_dir('fotos');
    $slug = 'gen_' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.svg';
    $t = htmlspecialchars(function_exists('mb_substr') ? mb_substr($texto, 0, 40) : substr($texto, 0, 40), ENT_QUOTES);
    $c2 = '#0f172a';
    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="$w" height="$h" viewBox="0 0 $w $h">
  <defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
    <stop offset="0" stop-color="$color"/><stop offset="1" stop-color="$c2"/>
  </linearGradient></defs>
  <rect width="$w" height="$h" fill="url(#g)"/>
  <circle cx="82%" cy="18%" r="90" fill="#ffffff" opacity="0.08"/>
  <circle cx="12%" cy="85%" r="120" fill="#ffffff" opacity="0.06"/>
  <text x="50%" y="52%" font-family="Inter,Arial,sans-serif" font-size="28" font-weight="700"
        fill="#ffffff" text-anchor="middle">$t</text>
</svg>
SVG;
    return @file_put_contents($dir . '/' . $slug, $svg) !== false ? 'storage/fotos/' . $slug : null;
}

// ═══════════════════════════════════════════════════════════════════════════
// LISTADOS: querystring, orden, paginación
// ═══════════════════════════════════════════════════════════════════════════

/** Querystring actual con overrides/removes: gb_qs(['p'=>2], ['q']). */
function gb_qs(array $overrides = [], array $remove = []): string {
    $params = $_GET;
    unset($params['action'], $params['ajax'], $params['partial']);
    foreach ($remove as $k) unset($params[$k]);
    foreach ($overrides as $k => $v) $params[$k] = $v;
    return 'router.php?' . http_build_query($params);
}
/** [col, dir] saneados desde $_GET['s']/$_GET['d'] contra whitelist. */
function gb_sort(array $allowed, string $default, string $defaultDir = 'desc'): array {
    $s = (string)($_GET['s'] ?? $default);
    $d = strtolower((string)($_GET['d'] ?? $defaultDir)) === 'asc' ? 'asc' : 'desc';
    if (!in_array($s, $allowed, true)) $s = $default;
    return [$s, $d];
}
function gb_per_page(int $default = 25): int {
    $pp = (int)($_GET['pp'] ?? $default);
    return in_array($pp, [10, 25, 50, 100], true) ? $pp : $default;
}
/** [page, lastPage, offset] desde $_GET['p']. */
function gb_paginate(int $total, int $perPage = 25): array {
    $last = max(1, (int)ceil($total / max(1, $perPage)));
    $page = min($last, max(1, (int)($_GET['p'] ?? 1)));
    return [$page, $last, ($page - 1) * $perPage];
}
