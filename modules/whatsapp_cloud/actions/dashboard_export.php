<?php
/**
 * whatsapp · acción dashboard_export (GET, wa_dashboard.ver)
 * Exporta las conversaciones del periodo (CSV / Excel / PDF) vía nx_export_emit.
 * Parámetros: formato=csv|excel|pdf · periodo=activo|mes|anyo|rango|todo (nx_export_periodo)
 *   · desde/hasta (periodo activo del dashboard) · agente_id · etiqueta_id.
 * Emite el cuerpo y hace exit (contrato de acciones con body propio).
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export_helper.php';
require_once __DIR__ . '/../includes/dashboard_stats.php';
$boot = wa_action_bootstrap(['wa_dashboard.ver'], ['GET']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$formato = strtolower(trim((string) ($_GET['formato'] ?? 'csv')));
$agenteId = max(0, (int) ($_GET['agente_id'] ?? 0));
$etiquetaId = max(0, (int) ($_GET['etiqueta_id'] ?? 0));

$valida = static fn($v): bool => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && strtotime($v) !== false;
$desdeActivo = $valida($_GET['desde'] ?? null) ? $_GET['desde'] : date('Y-m-d', strtotime('-29 days'));
$hastaActivo = $valida($_GET['hasta'] ?? null) ? $_GET['hasta'] : date('Y-m-d');
[$desde, $hasta] = nx_export_periodo($_GET, $desdeActivo, $hastaActivo);
$todo = ($desde === '' && $hasta === '');
if (!$valida($desde)) { $desde = $todo ? '2000-01-01' : $desdeActivo; }
if (!$valida($hasta)) { $hasta = $todo ? date('Y-m-d') : $hastaActivo; }
if ($desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }

$vis = wa_visibility_sql($pdo, wa_current_user_id(), 'c');
$f = wa_dashboard_filtro_sql($vis, $agenteId, $etiquetaId, 'x');
$st = $pdo->prepare("SELECT c.id, c.estado, c.agente_id, c.creado_en, c.primer_mensaje_en, c.primera_respuesta_en, c.resuelta_en,
        c.ultimo_mensaje_en, c.ultimo_mensaje_preview,
        ct.nombre AS contacto_nombre, ct.nombre_perfil_wa, ct.telefono, ct.cliente_id, ct.prospecto_id
    FROM wa_conversaciones c LEFT JOIN wa_contactos ct ON ct.id = c.contacto_id
    WHERE {$f['sql']} AND c.creado_en >= :x_ini AND c.creado_en <= :x_fin
    ORDER BY c.creado_en DESC");
$st->execute($f['params'] + ['x_ini' => $desde . ' 00:00:00', 'x_fin' => $hasta . ' 23:59:59']);
$convs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Etiquetas y nº de mensajes por conversación (una consulta por tabla, agregadas en PHP).
$etiquetas = []; $numMensajes = [];
$ids = array_map(static fn($c) => (int) $c['id'], $convs);
if ($ids !== []) {
    $ph = []; $params = [];
    foreach (array_values($ids) as $i => $id) { $ph[] = ':i' . $i; $params['i' . $i] = $id; }
    $in = implode(',', $ph);
    $q = $pdo->prepare("SELECT ce.conversacion_id, e.nombre FROM wa_conversacion_etiquetas ce
        INNER JOIN wa_etiquetas e ON e.id = ce.etiqueta_id WHERE ce.conversacion_id IN ($in) ORDER BY e.nombre");
    $q->execute($params);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $etiquetas[(int) $r['conversacion_id']][] = (string) $r['nombre']; }
    $q = $pdo->prepare("SELECT conversacion_id, COUNT(*) AS n FROM wa_mensajes
        WHERE conversacion_id IN ($in) AND tipo <> 'system' AND tipo <> 'note' GROUP BY conversacion_id");
    $q->execute($params);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $numMensajes[(int) $r['conversacion_id']] = (int) $r['n']; }
}

// Nombres de clientes/prospectos del core (defensivo: si las tablas no existen, se muestra el id).
$nombreEntidad = static function (string $tabla, int $id) use ($pdo): string {
    static $cache = [];
    $k = $tabla . '#' . $id;
    if (isset($cache[$k])) { return $cache[$k]; }
    $n = '';
    try {
        $s = $pdo->prepare("SELECT name FROM {$tabla} WHERE id = :id");
        $s->execute(['id' => $id]);
        $n = trim((string) $s->fetchColumn());
    } catch (Throwable $e) { $n = ''; }
    return $cache[$k] = ($n !== '' ? $n : '#' . $id);
};

$estados = ['abierta' => 'Abierta', 'pendiente' => 'Pendiente', 'resuelta' => 'Resuelta'];
$fmtFecha = static fn(?string $ts): string => ($ts && ($t = strtotime($ts))) ? date('d/m/Y H:i', $t) : '';
$filas = [];
foreach ($convs as $c) {
    $t0 = !empty($c['primer_mensaje_en']) ? strtotime((string) $c['primer_mensaje_en']) : strtotime((string) $c['creado_en']);
    $t1 = !empty($c['primera_respuesta_en']) ? strtotime((string) $c['primera_respuesta_en']) : false;
    $t2 = !empty($c['resuelta_en']) ? strtotime((string) $c['resuelta_en']) : false;
    $vinculado = '';
    if (!empty($c['cliente_id'])) { $vinculado = 'Cliente: ' . $nombreEntidad('clients', (int) $c['cliente_id']); }
    elseif (!empty($c['prospecto_id'])) { $vinculado = 'Prospecto: ' . $nombreEntidad('prospects', (int) $c['prospecto_id']); }
    $filas[] = [
        $fmtFecha((string) $c['creado_en']),
        trim((string) ($c['contacto_nombre'] ?: $c['nombre_perfil_wa'] ?: '')),
        wa_format_phone((string) $c['telefono']),
        $vinculado,
        wa_dashboard_nombre_usuario($pdo, $c['agente_id'] !== null ? (int) $c['agente_id'] : null),
        $estados[$c['estado']] ?? (string) $c['estado'],
        implode(', ', $etiquetas[(int) $c['id']] ?? []),
        (int) ($numMensajes[(int) $c['id']] ?? 0),
        ($t0 && $t1 && $t1 >= $t0) ? wa_dashboard_fmt_duracion($t1 - $t0) : '',
        ($t0 && $t2 && $t2 >= $t0) ? wa_dashboard_fmt_duracion($t2 - $t0) : '',
        $fmtFecha($c['ultimo_mensaje_en'] ?? null) . (!empty($c['ultimo_mensaje_preview']) ? ' · ' . mb_substr((string) $c['ultimo_mensaje_preview'], 0, 80) : ''),
    ];
}

$cabecera = ['Fecha creación', 'Contacto', 'Teléfono', 'Cliente/Prospecto vinculado', 'Agente', 'Estado', 'Etiquetas',
    'Nº mensajes', 'Tiempo primera respuesta', 'Tiempo resolución', 'Último mensaje'];
$sub = $todo ? 'Todas las conversaciones' : 'Del ' . date('d/m/Y', strtotime($desde)) . ' al ' . date('d/m/Y', strtotime($hasta));
if ($agenteId > 0) { $sub .= ' · Agente: ' . wa_dashboard_nombre_usuario($pdo, $agenteId); }
if ($etiquetaId > 0) {
    try { $s = $pdo->prepare('SELECT nombre FROM wa_etiquetas WHERE id = :id'); $s->execute(['id' => $etiquetaId]); $n = (string) $s->fetchColumn(); if ($n !== '') { $sub .= ' · Etiqueta: ' . $n; } } catch (Throwable $e) {}
}

nx_export_emit($formato, 'WhatsApp · Conversaciones', $cabecera, $filas, 'whatsapp_conversaciones', $sub);
return;
