<?php
// modules/gestor_rrss/includes/helpers.php — Helpers transversales del módulo.
// Todo SQL nuevo del módulo DEBE usar los helpers de portabilidad gr_sql_* (MySQL+SQLite).

require_once __DIR__ . '/formats.php';

// ── Escape / fallbacks de core ──────────────────────────────────────────────
if (!function_exists('s')) {
    function s($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('app_public_url')) {
    function app_public_url(string $alias, array $params = []): string
    {
        $qs = $params ? '&' . http_build_query($params) : '';
        return 'router.php?public=' . rawurlencode($alias) . $qs;
    }
}

// ── Portabilidad SQLite/MySQL ───────────────────────────────────────────────
function gr_is_mysql(PDO $pdo): bool
{
    try { return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }
    catch (Throwable $e) { return false; }
}
function gr_sql_now(PDO $pdo): string { return 'CURRENT_TIMESTAMP'; }
function gr_sql_today(PDO $pdo): string { return gr_is_mysql($pdo) ? 'CURDATE()' : "date('now')"; }
function gr_sql_date_add_days(PDO $pdo, string $expr, int $days): string
{
    $sign = $days >= 0 ? '+' : '-';
    $n = abs($days);
    return gr_is_mysql($pdo)
        ? "DATE_ADD($expr, INTERVAL $sign$n DAY)"
        : "date($expr, '$sign$n days')";
}
function gr_sql_datediff(PDO $pdo, string $a, string $b): string
{
    return gr_is_mysql($pdo) ? "DATEDIFF($a, $b)" : "CAST(julianday($a) - julianday($b) AS INTEGER)";
}
function gr_sql_concat(PDO $pdo, string ...$parts): string
{
    return gr_is_mysql($pdo) ? 'CONCAT(' . implode(', ', $parts) . ')' : implode(' || ', $parts);
}
function gr_sql_month_expr(PDO $pdo, string $col): string { return "substr($col, 1, 7)"; }

// ── Ajustes clave/valor ─────────────────────────────────────────────────────
function gr_setting_get(PDO $pdo, string $clave, ?string $default = null): ?string
{
    try {
        $st = $pdo->prepare('SELECT valor FROM gr_ajustes WHERE clave = ?');
        $st->execute([$clave]);
        $v = $st->fetchColumn();
        return $v === false ? $default : (string) $v;
    } catch (Throwable $e) { return $default; }
}
function gr_setting_set(PDO $pdo, string $clave, ?string $valor): void
{
    $st = $pdo->prepare('SELECT id FROM gr_ajustes WHERE clave = ?');
    $st->execute([$clave]);
    if ($st->fetchColumn()) {
        $pdo->prepare('UPDATE gr_ajustes SET valor = ?, updated_at = CURRENT_TIMESTAMP WHERE clave = ?')
            ->execute([$valor, $clave]);
    } else {
        $pdo->prepare('INSERT INTO gr_ajustes (clave, valor, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP)')
            ->execute([$clave, $valor]);
    }
}

// ── Usuario actual ──────────────────────────────────────────────────────────
function gr_current_user_id(): int
{
    if (!empty($GLOBALS['current_user_id'])) { return (int) $GLOBALS['current_user_id']; }
    if (!empty($GLOBALS['current_user']['id'])) { return (int) $GLOBALS['current_user']['id']; }
    if (isset($_SESSION['user_id'])) { return (int) $_SESSION['user_id']; }
    return 1; // preview
}

// ── Marcas: visibilidad, marca activa, branding ─────────────────────────────
/** Marcas visibles para el usuario. Sin filas en gr_asignaciones = ve todas. */
function gr_user_brands(PDO $pdo, ?int $userId = null): array
{
    $userId = $userId ?? gr_current_user_id();
    $st = $pdo->prepare('SELECT COUNT(*) FROM gr_asignaciones WHERE user_id = ?');
    $st->execute([$userId]);
    $sqlBase = 'SELECT m.*, c.name AS cliente_nombre FROM gr_marcas m
                LEFT JOIN clients c ON c.id = m.client_id';
    if ((int) $st->fetchColumn() > 0) {
        $q = $pdo->prepare($sqlBase . ' JOIN gr_asignaciones a ON a.marca_id = m.id AND a.user_id = ?
                                        ORDER BY c.name, m.nombre');
        $q->execute([$userId]);
    } else {
        $q = $pdo->query($sqlBase . ' ORDER BY c.name, m.nombre');
    }
    return $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/** true si el usuario puede operar la marca (aislamiento). */
function gr_brand_allowed(PDO $pdo, int $marcaId, ?int $userId = null): bool
{
    foreach (gr_user_brands($pdo, $userId) as $m) {
        if ((int) $m['id'] === $marcaId) { return true; }
    }
    return false;
}

function gr_active_brand_id(PDO $pdo): int
{
    return (int) gr_setting_get($pdo, 'active_brand_user_' . gr_current_user_id(), '0');
}

/** Marca activa (fila gr_marcas + cliente_nombre) o null. Respeta asignaciones. */
function gr_active_brand(PDO $pdo): ?array
{
    $id = gr_active_brand_id($pdo);
    if ($id <= 0) { return null; }
    if (!gr_brand_allowed($pdo, $id)) { return null; }
    $st = $pdo->prepare('SELECT m.*, c.name AS cliente_nombre FROM gr_marcas m
                         LEFT JOIN clients c ON c.id = m.client_id WHERE m.id = ?');
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function gr_set_active_brand(PDO $pdo, int $marcaId): bool
{
    if ($marcaId !== 0 && !gr_brand_allowed($pdo, $marcaId)) { return false; }
    gr_setting_set($pdo, 'active_brand_user_' . gr_current_user_id(), (string) $marcaId);
    return true;
}

/** Variables CSS de identidad de la marca (para style="" del root). */
function gr_brand_css(?array $marca): string
{
    $p = $marca['color_primario'] ?? '#4f46e5';
    $s = $marca['color_secundario'] ?? '#0ea5e9';
    return '--gr-primary:' . $p . ';--gr-secondary:' . $s . ';';
}

// ── JSON cómodo ─────────────────────────────────────────────────────────────
function gr_json_dec($v, $default = []): array
{
    if (is_array($v)) { return $v; }
    $d = json_decode((string) $v, true);
    return is_array($d) ? $d : $default;
}
function gr_json_enc($v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
}

function gr_token(int $bytes = 20): string { return bin2hex(random_bytes($bytes)); }

// ── Notificaciones core ─────────────────────────────────────────────────────
function gr_notify(PDO $pdo, string $titulo, string $cuerpo = '', ?int $userId = null): void
{
    try {
        if (function_exists('core_notify')) {
            core_notify($pdo, ['title' => $titulo, 'body' => $cuerpo, 'user_id' => $userId, 'module' => 'gestor_rrss']);
        }
    } catch (Throwable $e) { error_log('[gestor_rrss notify] ' . $e->getMessage()); }
}

// ── Eventos + webhooks + reglas ─────────────────────────────────────────────
/**
 * Registra un evento del módulo, dispara webhooks suscritos y evalúa reglas.
 * Tipos: post.publicado|post.parcial|post.fallido|post.programado|inbox.comentario|
 * inbox.dm|inbox.resena|inbox.mencion|cuenta.conectada|cuenta.desconectada|cuenta.expirada|
 * invitacion.usada|marca.creada|regla.ejecutada|webhook.entrante
 */
function gr_evento(PDO $pdo, string $tipo, ?int $marcaId, string $detalle, array $payload = [],
                   ?int $cuentaId = null, ?string $entidad = null, ?int $entidadId = null): void
{
    try {
        $pdo->prepare('INSERT INTO gr_eventos (marca_id, cuenta_id, tipo, entidad, entidad_id, detalle, payload_json)
                       VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$marcaId, $cuentaId, $tipo, $entidad, $entidadId, $detalle, gr_json_enc($payload)]);
    } catch (Throwable $e) { error_log('[gestor_rrss evento] ' . $e->getMessage()); }
    gr_webhooks_fire($pdo, $tipo, $marcaId, $detalle, $payload);
    gr_rules_eval($pdo, $tipo, $marcaId, $payload);
}

/** Dispara los webhooks activos suscritos al evento (de la marca o de agencia). */
function gr_webhooks_fire(PDO $pdo, string $tipo, ?int $marcaId, string $detalle, array $payload): void
{
    try {
        $st = $pdo->prepare('SELECT * FROM gr_webhooks WHERE activo = 1 AND (marca_id IS NULL OR marca_id = ?)');
        $st->execute([$marcaId ?? 0]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $wh) {
            $eventos = gr_json_dec($wh['eventos_json']);
            if ($eventos && !in_array($tipo, $eventos, true) && !in_array('*', $eventos, true)) { continue; }
            $body = gr_json_enc(['evento' => $tipo, 'marca_id' => $marcaId, 'detalle' => $detalle, 'payload' => $payload]);
            [$status, $ok] = gr_webhook_deliver((string) $wh['url'], $body, (string) ($wh['secreto'] ?? ''));
            $pdo->prepare('INSERT INTO gr_webhook_log (webhook_id, evento, payload_json, http_status, intentos, ok)
                           VALUES (?, ?, ?, ?, 1, ?)')
                ->execute([(int) $wh['id'], $tipo, $body, $status, $ok ? 1 : 0]);
            $pdo->prepare('UPDATE gr_webhooks SET last_status = ?, last_fired_at = CURRENT_TIMESTAMP WHERE id = ?')
                ->execute([$status, (int) $wh['id']]);
        }
    } catch (Throwable $e) { error_log('[gestor_rrss webhooks] ' . $e->getMessage()); }
}

/** Entrega HTTP real si hay red; en preview/sin red simula 200. */
function gr_webhook_deliver(string $url, string $body, string $secreto = ''): array
{
    if (!filter_var($url, FILTER_VALIDATE_URL) || !str_starts_with($url, 'http')) {
        return [0, false];
    }
    // Hosts de prueba/preview: no salir a la red.
    $host = (string) parse_url($url, PHP_URL_HOST);
    if (in_array($host, ['example.com', 'example.org', 'localhost', '127.0.0.1', 'hooks.demo'], true)) {
        return [200, true];
    }
    try {
        $headers = "Content-Type: application/json\r\n";
        if ($secreto !== '') {
            $headers .= 'X-GR-Signature: ' . hash_hmac('sha256', $body, $secreto) . "\r\n";
        }
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => $headers, 'content' => $body, 'timeout' => 5, 'ignore_errors' => true,
        ]]);
        $resp = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach (($http_response_header ?? []) as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) { $status = (int) $m[1]; }
        }
        return [$status, $resp !== false && $status >= 200 && $status < 300];
    } catch (Throwable $e) {
        return [0, false];
    }
}

/** Reglas internas no-code: evalúa disparadores contra un evento. */
function gr_rules_eval(PDO $pdo, string $tipo, ?int $marcaId, array $payload): void
{
    if ($marcaId === null) { return; }
    $mapa = [
        'inbox.comentario' => 'comentario_negativo',
        'inbox.resena'     => 'resena_negativa',
        'inbox.dm'         => 'dm_intencion_compra',
        'post.fallido'     => 'post_fallido',
        'radar.tendencia'  => 'tendencia_viral',
    ];
    $disparador = $mapa[$tipo] ?? null;
    if ($disparador === null) { return; }
    try {
        $st = $pdo->prepare('SELECT * FROM gr_reglas WHERE activa = 1 AND marca_id = ? AND disparador = ?');
        $st->execute([$marcaId, $disparador]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $regla) {
            if (!gr_rule_matches($regla, $payload)) { continue; }
            gr_rule_execute($pdo, $regla, $marcaId, $payload);
            $pdo->prepare('UPDATE gr_reglas SET last_run_at = CURRENT_TIMESTAMP WHERE id = ?')
                ->execute([(int) $regla['id']]);
        }
    } catch (Throwable $e) { error_log('[gestor_rrss reglas] ' . $e->getMessage()); }
}

function gr_rule_matches(array $regla, array $payload): bool
{
    $cond = gr_json_dec($regla['condiciones_json']);
    if (($regla['disparador'] === 'comentario_negativo' || $regla['disparador'] === 'resena_negativa')
        && ($payload['sentimiento'] ?? '') !== 'negativo'
        && (int) ($payload['rating'] ?? 5) > (int) ($cond['rating_max'] ?? 2)) {
        return false;
    }
    if ($regla['disparador'] === 'dm_intencion_compra') {
        $texto = mb_strtolower((string) ($payload['texto'] ?? ''));
        $kw = $cond['keywords'] ?? ['precio', 'comprar', 'cita', 'reserva', 'presupuesto', 'cuánto', 'cuanto'];
        $hit = false;
        foreach ((array) $kw as $k) { if ($k !== '' && str_contains($texto, mb_strtolower((string) $k))) { $hit = true; break; } }
        if (!$hit) { return false; }
    }
    if ($regla['disparador'] === 'tendencia_viral' && empty($payload['viral'])) { return false; }
    return true;
}

function gr_rule_execute(PDO $pdo, array $regla, int $marcaId, array $payload): void
{
    $accion = (string) $regla['accion'];
    $detalle = 'Regla «' . $regla['nombre'] . '» ejecutada';
    if ($accion === 'crear_ticket' || $accion === 'crear_lead') {
        // Integración opcional: si el módulo core existe se crearía la entidad real;
        // el vínculo queda registrado en la interacción (ticket_id/lead_id) por inbox_create_*.
        gr_notify($pdo, 'Redes: ' . $detalle, (string) ($payload['texto'] ?? ''));
    } elseif ($accion === 'notificar') {
        gr_notify($pdo, 'Redes: ' . $detalle, (string) ($payload['texto'] ?? ($payload['detalle'] ?? '')));
    } elseif ($accion === 'generar_borrador') {
        try {
            $texto = 'Borrador automático — ' . ((string) ($payload['nombre'] ?? $payload['texto'] ?? 'oportunidad detectada'));
            $pdo->prepare("INSERT INTO gr_posts (marca_id, texto, tipo, estado, origen) VALUES (?, ?, 'texto', 'borrador', 'radar')")
                ->execute([$marcaId, $texto]);
        } catch (Throwable $e) { error_log('[gestor_rrss regla borrador] ' . $e->getMessage()); }
    } elseif ($accion === 'reintentar') {
        // el reintento real lo hace post_retry; aquí solo se notifica
        gr_notify($pdo, 'Redes: publicación fallida pendiente de reintento', $detalle);
    }
    try {
        $pdo->prepare('INSERT INTO gr_eventos (marca_id, tipo, entidad, entidad_id, detalle, payload_json)
                       VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$marcaId, 'regla.ejecutada', 'regla', (int) $regla['id'], $detalle, gr_json_enc($payload)]);
    } catch (Throwable $e) { /* noop */ }
}

// ── Utilidades varias ───────────────────────────────────────────────────────
function gr_fmt_num($n): string
{
    $n = (float) $n;
    if ($n >= 1000000) { return number_format($n / 1000000, 1, ',', '.') . 'M'; }
    if ($n >= 1000) { return number_format($n / 1000, 1, ',', '.') . 'K'; }
    return number_format($n, 0, ',', '.');
}
function gr_fmt_fecha(?string $ts): string
{
    if (!$ts) { return '—'; }
    $t = strtotime($ts);
    return $t ? date('d/m/Y H:i', $t) : '—';
}
function gr_time_ago(?string $ts): string
{
    if (!$ts) { return '—'; }
    $d = time() - (int) strtotime($ts);
    if ($d < 60) { return 'hace un momento'; }
    if ($d < 3600) { return 'hace ' . floor($d / 60) . ' min'; }
    if ($d < 86400) { return 'hace ' . floor($d / 3600) . ' h'; }
    return 'hace ' . floor($d / 86400) . ' d';
}

/** Estado → [etiqueta, clases badge]. Compartido por posts/cuentas/inbox. */
function gr_badge_estado(string $estado): array
{
    $map = [
        'borrador'             => ['Borrador', 'background:#f1f5f9;color:#475569'],
        'pendiente_aprobacion' => ['Pdte. aprobación', 'background:#fef9c3;color:#854d0e'],
        'rechazado'            => ['Rechazado', 'background:#fee2e2;color:#b91c1c'],
        'programado'           => ['Programado', 'background:#e0e7ff;color:#4338ca'],
        'publicando'           => ['Publicando…', 'background:#fef3c7;color:#92400e'],
        'publicado'            => ['Publicado', 'background:#dcfce7;color:#166534'],
        'parcial'              => ['Parcial', 'background:#ffedd5;color:#c2410c'],
        'fallido'              => ['Fallido', 'background:#fee2e2;color:#b91c1c'],
        'cancelado'            => ['Cancelado', 'background:#f1f5f9;color:#94a3b8'],
        'retirado'             => ['Retirado', 'background:#f1f5f9;color:#94a3b8'],
        'conectada'            => ['Conectada', 'background:#dcfce7;color:#166534'],
        'expirada'             => ['Expirada', 'background:#fef3c7;color:#92400e'],
        'desconectada'         => ['No conectada', 'background:#f1f5f9;color:#94a3b8'],
        'activa'               => ['Activa', 'background:#dcfce7;color:#166534'],
        'usada'                => ['Usada', 'background:#e0e7ff;color:#4338ca'],
        'revocada'             => ['Revocada', 'background:#fee2e2;color:#b91c1c'],
        'nueva'                => ['Nueva', 'background:#e0e7ff;color:#4338ca'],
        'respondida'           => ['Respondida', 'background:#dcfce7;color:#166534'],
        'archivada'            => ['Archivada', 'background:#f1f5f9;color:#94a3b8'],
        'pendiente'            => ['Pendiente', 'background:#f1f5f9;color:#475569'],
        'convertida'           => ['Convertida', 'background:#dcfce7;color:#166534'],
        'descartada'           => ['Descartada', 'background:#f1f5f9;color:#94a3b8'],
    ];
    return $map[$estado] ?? [ucfirst($estado), 'background:#f1f5f9;color:#475569'];
}
