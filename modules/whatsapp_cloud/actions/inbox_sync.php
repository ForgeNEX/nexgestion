<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_inbox.ver'], ['GET']);
if (!$boot['ok']) { return $boot; }
global $pdo;

/**
 * Best-effort: nombre de un usuario del core (tabla users no está documentada
 * como pública para módulos externos). Si no existe/columnas distintas, degrada
 * a "Agente #id" sin romper el flujo.
 */
if (!function_exists('wa_sync_user_name')) {
    function wa_sync_user_name(PDO $pdo, ?int $userId): ?string {
        if (!$userId) return null;
        static $cache = [];
        if (array_key_exists($userId, $cache)) return $cache[$userId];
        $nombre = null;
        try {
            $stmt = $pdo->prepare('SELECT name FROM users WHERE id = :id');
            $stmt->execute(['id' => $userId]);
            $nombre = $stmt->fetchColumn() ?: null;
        } catch (Throwable $e) {
            try {
                $stmt = $pdo->prepare('SELECT nombre FROM users WHERE id = :id');
                $stmt->execute(['id' => $userId]);
                $nombre = $stmt->fetchColumn() ?: null;
            } catch (Throwable $e2) { $nombre = null; }
        }
        $cache[$userId] = $nombre ?: ('Agente #' . $userId);
        return $cache[$userId];
    }
}

if (!function_exists('wa_sync_lookup_nombre')) {
    /** Best-effort: nombre de un cliente/prospecto del core (tablas no documentadas para módulos externos). */
    function wa_sync_lookup_nombre(PDO $pdo, string $tabla, ?int $id): ?string {
        if (!$id) return null;
        try {
            $stmt = $pdo->prepare("SELECT name FROM {$tabla} WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $v = $stmt->fetchColumn();
            if ($v) return (string) $v;
        } catch (Throwable $e) {}
        try {
            $stmt = $pdo->prepare("SELECT nombre FROM {$tabla} WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $v = $stmt->fetchColumn();
            if ($v) return (string) $v;
        } catch (Throwable $e) {}
        return null;
    }
}

if (!function_exists('wa_sync_etiquetas_conversacion')) {
    function wa_sync_etiquetas_conversacion(PDO $pdo, int $conversacionId): array {
        $stmt = $pdo->prepare('SELECT e.id, e.nombre, e.color
                                FROM wa_conversacion_etiquetas ce
                                INNER JOIN wa_etiquetas e ON e.id = ce.etiqueta_id
                                WHERE ce.conversacion_id = :c ORDER BY e.nombre');
        $stmt->execute(['c' => $conversacionId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $out[] = ['id' => (int) $e['id'], 'nombre' => (string) $e['nombre'], 'color' => (string) $e['color']];
        }
        return $out;
    }
}

if (!function_exists('wa_sync_duracion_fmt')) {
    function wa_sync_duracion_fmt(?string $desde, ?string $hasta): ?string {
        if (!$desde || !$hasta) return null;
        $seg = strtotime($hasta) - strtotime($desde);
        if ($seg < 0) return null;
        if ($seg < 60) return $seg . ' s';
        if ($seg < 3600) return round($seg / 60) . ' min';
        if ($seg < 86400) return round($seg / 3600, 1) . ' h';
        return round($seg / 86400, 1) . ' días';
    }
}

$userId = wa_current_user_id();
$vis = wa_visibility_sql($pdo, $userId, 'c');
$modo = trim((string) ($_GET['modo'] ?? 'lista'));

// ══════════════════ contadores (tabs) ══════════════════════════════════
if (!function_exists('wa_sync_contadores')) {
    function wa_sync_contadores(PDO $pdo, array $vis): array {
        $sql = "SELECT c.estado, COUNT(*) n FROM wa_conversaciones c WHERE c.archivada = 0 AND {$vis['sql']} GROUP BY c.estado";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($vis['params']);
        $out = ['abiertas' => 0, 'pendientes' => 0, 'resueltas' => 0, 'todas' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $n = (int) $r['n'];
            $out['todas'] += $n;
            if ($r['estado'] === 'abierta') $out['abiertas'] = $n;
            elseif ($r['estado'] === 'pendiente') $out['pendientes'] = $n;
            elseif ($r['estado'] === 'resuelta') $out['resueltas'] = $n;
        }
        return $out;
    }
}

// ══════════════════ modo=buscar_contactos ══════════════════════════════
if ($modo === 'buscar_contactos') {
    $q = trim((string) ($_GET['q'] ?? ''));
    if (mb_strlen($q) < 2) { return ['ok' => true, 'contactos' => []]; }
    $stmt = $pdo->prepare('SELECT id, nombre, telefono FROM wa_contactos
                            WHERE nombre LIKE :q1 OR telefono LIKE :q2
                            ORDER BY ultima_vez DESC LIMIT 20');
    $stmt->execute(['q1' => '%' . $q . '%', 'q2' => '%' . $q . '%']);
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $out[] = [
            'id' => (int) $c['id'],
            'nombre' => (string) ($c['nombre'] ?: $c['telefono']),
            'telefono' => (string) $c['telefono'],
            'telefono_fmt' => wa_format_phone((string) $c['telefono']),
        ];
    }
    return ['ok' => true, 'contactos' => $out];
}

// ══════════════════ modo=poll ═══════════════════════════════════════════
if ($modo === 'poll') {
    $sinceTs = trim((string) ($_GET['since_ts'] ?? ''));
    $servidorTs = date('Y-m-d H:i:s');
    if ($sinceTs === '') {
        return ['ok' => true, 'servidor_ts' => $servidorTs, 'contadores' => wa_sync_contadores($pdo, $vis), 'conversaciones_actualizadas' => [], 'mensajes_nuevos' => new stdClass()];
    }
    $sql = "SELECT c.id,
                   (c.ultimo_mensaje_en > :t1) AS msg_nuevo,
                   EXISTS (SELECT 1 FROM wa_mensajes m WHERE m.conversacion_id = c.id AND m.tipo = 'system' AND m.creado_en > :t2) AS sys_nuevo
            FROM wa_conversaciones c
            WHERE c.archivada = 0 AND {$vis['sql']}
              AND (c.ultimo_mensaje_en > :t3 OR EXISTS (SELECT 1 FROM wa_mensajes m2 WHERE m2.conversacion_id = c.id AND m2.tipo = 'system' AND m2.creado_en > :t4))";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge(['t1' => $sinceTs, 't2' => $sinceTs, 't3' => $sinceTs, 't4' => $sinceTs], $vis['params']));
    $actualizadas = [];
    $mensajesNuevos = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $id = (int) $r['id'];
        $actualizadas[] = $id;
        if ((int) $r['msg_nuevo'] === 1) { $mensajesNuevos[(string) $id] = true; }
    }
    return [
        'ok' => true,
        'servidor_ts' => $servidorTs,
        'contadores' => wa_sync_contadores($pdo, $vis),
        'conversaciones_actualizadas' => $actualizadas,
        'mensajes_nuevos' => $mensajesNuevos ?: new stdClass(),
    ];
}

// ══════════════════ modo=hilo ═══════════════════════════════════════════
if ($modo === 'hilo') {
    $conversacionId = (int) ($_GET['conversacion_id'] ?? 0);
    if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }

    $stmt = $pdo->prepare("SELECT c.*, ct.nombre AS c_nombre, ct.telefono AS c_telefono, ct.nombre_perfil_wa,
                                   ct.cliente_id, ct.prospecto_id, ct.no_contactar
                            FROM wa_conversaciones c
                            INNER JOIN wa_contactos ct ON ct.id = c.contacto_id
                            WHERE c.id = :id AND {$vis['sql']}");
    $stmt->execute(array_merge(['id' => $conversacionId], $vis['params']));
    $c = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$c) { return ['ok' => false, 'error' => 'Conversación no encontrada o sin acceso.']; }

    // Marcar como leída para el agente actual.
    $pdo->prepare('UPDATE wa_conversaciones SET no_leidos = 0 WHERE id = :id')->execute(['id' => $conversacionId]);

    $etiquetas = wa_sync_etiquetas_conversacion($pdo, $conversacionId);

    $stmtM = $pdo->prepare('SELECT id, direccion, tipo, contenido, adjunto_url, adjunto_nombre, wa_message_id,
                                    estado, error_motivo, agente_id, creado_en
                             FROM wa_mensajes WHERE conversacion_id = :id ORDER BY id ASC LIMIT 500');
    $stmtM->execute(['id' => $conversacionId]);
    $mensajes = [];
    foreach ($stmtM->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $mensajes[] = [
            'id' => (int) $m['id'],
            'direccion' => (string) $m['direccion'],
            'tipo' => (string) $m['tipo'],
            'contenido' => $m['contenido'] !== null ? (string) $m['contenido'] : null,
            'adjunto_url' => $m['adjunto_url'] !== null ? (string) $m['adjunto_url'] : null,
            'adjunto_nombre' => $m['adjunto_nombre'] !== null ? (string) $m['adjunto_nombre'] : null,
            'estado' => (string) $m['estado'],
            'error_motivo' => $m['error_motivo'] !== null ? (string) $m['error_motivo'] : null,
            'agente_nombre' => $m['agente_id'] !== null ? wa_sync_user_name($pdo, (int) $m['agente_id']) : null,
            'creado_en' => (string) $m['creado_en'],
        ];
    }

    $contactoId = (int) $c['contacto_id'];

    $stmtT = $pdo->prepare('SELECT id, titulo, fecha, completada FROM wa_tareas WHERE contacto_id = :c ORDER BY completada ASC, fecha ASC');
    $stmtT->execute(['c' => $contactoId]);
    $tareas = array_map(static fn($t) => ['id' => (int) $t['id'], 'titulo' => (string) $t['titulo'], 'fecha' => $t['fecha'], 'completada' => (bool) (int) $t['completada']], $stmtT->fetchAll(PDO::FETCH_ASSOC));

    $stmtCi = $pdo->prepare('SELECT id, titulo, fecha, hora FROM wa_citas WHERE contacto_id = :c ORDER BY fecha ASC, hora ASC');
    $stmtCi->execute(['c' => $contactoId]);
    $citas = array_map(static fn($x) => ['id' => (int) $x['id'], 'titulo' => (string) $x['titulo'], 'fecha' => $x['fecha'], 'hora' => $x['hora']], $stmtCi->fetchAll(PDO::FETCH_ASSOC));

    $stmtN = $pdo->prepare('SELECT id, texto, creado_en FROM wa_notas WHERE contacto_id = :c ORDER BY creado_en DESC');
    $stmtN->execute(['c' => $contactoId]);
    $notas = array_map(static fn($n) => ['id' => (int) $n['id'], 'texto' => (string) $n['texto'], 'creado_en' => (string) $n['creado_en']], $stmtN->fetchAll(PDO::FETCH_ASSOC));

    $stmtF = $pdo->prepare('SELECT id, nombre_formulario, completado FROM wa_formularios_enviados WHERE conversacion_id = :c ORDER BY creado_en DESC');
    $stmtF->execute(['c' => $conversacionId]);
    $formularios = array_map(static fn($f) => ['id' => (int) $f['id'], 'nombre_formulario' => (string) $f['nombre_formulario'], 'completado' => (bool) (int) $f['completado']], $stmtF->fetchAll(PDO::FETCH_ASSOC));

    $stmtH = $pdo->prepare("SELECT h.id, h.creado_en AS fecha, h.estado, h.agente_id,
                                    (SELECT COUNT(*) FROM wa_mensajes hm WHERE hm.conversacion_id = h.id) AS num_mensajes
                             FROM wa_conversaciones h
                             WHERE h.contacto_id = :c AND h.id <> :actual
                             ORDER BY h.creado_en DESC LIMIT 20");
    $stmtH->execute(['c' => $contactoId, 'actual' => $conversacionId]);
    $historial = [];
    foreach ($stmtH->fetchAll(PDO::FETCH_ASSOC) as $h) {
        $historial[] = [
            'id' => (int) $h['id'], 'fecha' => (string) $h['fecha'], 'estado' => (string) $h['estado'],
            'agente_nombre' => $h['agente_id'] !== null ? wa_sync_user_name($pdo, (int) $h['agente_id']) : null,
            'num_mensajes' => (int) $h['num_mensajes'],
        ];
    }

    return [
        'ok' => true,
        'conversacion' => [
            'id' => $conversacionId,
            'estado' => (string) $c['estado'],
            'agente_id' => $c['agente_id'] !== null ? (int) $c['agente_id'] : null,
            'agente_nombre' => $c['agente_id'] !== null ? wa_sync_user_name($pdo, (int) $c['agente_id']) : null,
            'ventana_24h_expirada' => !wa_ventana_24h_abierta($c['ventana_24h_expira']),
            'urgente' => (bool) (int) $c['urgente'],
            'etiquetas' => $etiquetas,
            'ultimo_mensaje_en' => $c['ultimo_mensaje_en'],
        ],
        'contacto' => [
            'id' => $contactoId,
            'nombre' => (string) ($c['c_nombre'] ?: $c['nombre_perfil_wa'] ?: $c['c_telefono']),
            'telefono' => (string) $c['c_telefono'],
            'telefono_fmt' => wa_format_phone((string) $c['c_telefono']),
            'email' => null,
            'avatar_url' => null,
            'cliente_id' => $c['cliente_id'] !== null ? (int) $c['cliente_id'] : null,
            'cliente_nombre' => wa_sync_lookup_nombre($pdo, 'clients', $c['cliente_id'] !== null ? (int) $c['cliente_id'] : null),
            'prospecto_id' => $c['prospecto_id'] !== null ? (int) $c['prospecto_id'] : null,
            'prospecto_nombre' => wa_sync_lookup_nombre($pdo, 'prospects', $c['prospecto_id'] !== null ? (int) $c['prospecto_id'] : null),
            'no_contactar' => (bool) (int) $c['no_contactar'],
            'etiquetas' => $etiquetas,
        ],
        'mensajes' => $mensajes,
        'resumen_ia' => [
            'texto' => $c['resumen_ia'] !== null ? (string) $c['resumen_ia'] : null,
            'intencion' => $c['intencion_ia'] !== null ? (string) $c['intencion_ia'] : null,
            'sentimiento' => $c['sentimiento_ia'] !== null ? (string) $c['sentimiento_ia'] : null,
        ],
        'actividad' => ['tareas' => $tareas, 'citas' => $citas, 'notas' => $notas, 'formularios' => $formularios],
        'historial' => $historial,
        'datos' => [
            'creada_en' => $c['creado_en'],
            'primer_mensaje_en' => $c['primer_mensaje_en'],
            'primera_respuesta_fmt' => wa_sync_duracion_fmt($c['primer_mensaje_en'], $c['primera_respuesta_en']),
        ],
    ];
}

// ══════════════════ modo=lista (por defecto) ════════════════════════════
$tab = trim((string) ($_GET['tab'] ?? 'abiertas'));
$filtro = trim((string) ($_GET['filtro'] ?? 'todas'));
$q = trim((string) ($_GET['q'] ?? ''));
$etiquetaId = (int) ($_GET['etiqueta_id'] ?? 0);
$agenteIdF = (int) ($_GET['agente_id'] ?? 0);
$cursor = max(0, (int) ($_GET['cursor'] ?? 0));
$limit = max(1, min(100, (int) ($_GET['limit'] ?? 30)));

$estadoPorTab = ['abiertas' => 'abierta', 'pendientes' => 'pendiente', 'resueltas' => 'resuelta'];
$where = ['c.archivada = 0', $vis['sql']];
$params = $vis['params'];

if (isset($estadoPorTab[$tab])) {
    $where[] = 'c.estado = :estado_tab';
    $params['estado_tab'] = $estadoPorTab[$tab];
}
if ($filtro === 'mias') { $where[] = 'c.agente_id = :mias'; $params['mias'] = $userId; }
elseif ($filtro === 'sin_asignar') { $where[] = 'c.agente_id IS NULL'; }
elseif ($filtro === 'no_leidos') { $where[] = 'c.no_leidos > 0'; }

if ($q !== '') {
    $where[] = '(ct.nombre LIKE :q1 OR ct.telefono LIKE :q2 OR EXISTS (SELECT 1 FROM wa_mensajes m WHERE m.conversacion_id = c.id AND m.contenido LIKE :q3))';
    $params['q1'] = '%' . $q . '%'; $params['q2'] = '%' . $q . '%'; $params['q3'] = '%' . $q . '%';
}
if ($agenteIdF > 0) { $where[] = 'c.agente_id = :agente_f'; $params['agente_f'] = $agenteIdF; }
if ($etiquetaId > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM wa_conversacion_etiquetas ce WHERE ce.conversacion_id = c.id AND ce.etiqueta_id = :etq)';
    $params['etq'] = $etiquetaId;
}

$sql = 'SELECT c.id, c.contacto_id, c.estado, c.agente_id, c.no_leidos, c.ultimo_mensaje_en,
               c.ultimo_mensaje_preview, c.ultimo_mensaje_tipo, c.ultimo_mensaje_direccion,
               c.ventana_24h_expira, c.urgente,
               ct.nombre AS contacto_nombre, ct.telefono AS contacto_telefono, ct.nombre_perfil_wa
        FROM wa_conversaciones c
        INNER JOIN wa_contactos ct ON ct.id = c.contacto_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY c.ultimo_mensaje_en DESC, c.id DESC
        LIMIT ' . ($limit + 1) . ' OFFSET ' . $cursor;

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hasMore = count($rows) > $limit;
if ($hasMore) { $rows = array_slice($rows, 0, $limit); }

$conversaciones = [];
foreach ($rows as $r) {
    $cid = (int) $r['id'];
    $conversaciones[] = [
        'id' => $cid,
        'contacto_id' => (int) $r['contacto_id'],
        'nombre' => (string) ($r['contacto_nombre'] ?: $r['nombre_perfil_wa'] ?: $r['contacto_telefono']),
        'telefono' => (string) $r['contacto_telefono'],
        'telefono_fmt' => wa_format_phone((string) $r['contacto_telefono']),
        'avatar_url' => null,
        'estado' => (string) $r['estado'],
        'agente_id' => $r['agente_id'] !== null ? (int) $r['agente_id'] : null,
        'agente_nombre' => $r['agente_id'] !== null ? wa_sync_user_name($pdo, (int) $r['agente_id']) : null,
        'no_leidos' => (int) $r['no_leidos'],
        'ultimo_mensaje_preview' => $r['ultimo_mensaje_preview'] !== null ? (string) $r['ultimo_mensaje_preview'] : '',
        'ultimo_mensaje_tipo' => $r['ultimo_mensaje_tipo'] !== null ? (string) $r['ultimo_mensaje_tipo'] : null,
        'ultimo_mensaje_en' => $r['ultimo_mensaje_en'],
        'ultimo_mensaje_relativo' => wa_fecha_relativa($r['ultimo_mensaje_en']),
        'etiquetas' => wa_sync_etiquetas_conversacion($pdo, $cid),
        'ventana_24h_expirada' => !wa_ventana_24h_abierta($r['ventana_24h_expira']),
        'urgente' => (bool) (int) $r['urgente'],
    ];
}

return [
    'ok' => true,
    'conversaciones' => $conversaciones,
    'cursor_siguiente' => $hasMore ? (string) ($cursor + $limit) : null,
    'contadores' => wa_sync_contadores($pdo, $vis),
];
