<?php
/**
 * whatsapp · contacto_export — exporta contactos a CSV / Excel / PDF (GET, cuerpo propio).
 * Parámetros: formato (csv|excel|pdf), periodo (activo|mes|anyo|rango|todo) + campos de
 * nx_export_periodo, filtros del listado (q, vinc, etiqueta, agente, desde, hasta, orden, dir)
 * e ids[] para exportar solo una selección. El periodo se aplica sobre "último mensaje".
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export_helper.php';

$boot = wa_action_bootstrap(['wa_contactos.ver'], ['GET']);
if (!$boot['ok']) { return $boot; }
global $pdo;

if (!function_exists('wa_contactos_query')) {
    /** Copia del constructor de views/contactos.php (misma firma; guardado por function_exists). */
    function wa_contactos_query(array $f): array {
        $where = ['1=1'];
        $params = [];
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $digits = preg_replace('/\D+/', '', $q);
            $where[] = '(c.nombre LIKE ? OR c.nombre_perfil_wa LIKE ? OR c.telefono LIKE ?' . ($digits !== '' ? ' OR c.telefono LIKE ?' : '') . ')';
            $params[] = $like; $params[] = $like; $params[] = $like;
            if ($digits !== '') { $params[] = '%' . $digits . '%'; }
        }
        $vinc = (string) ($f['vinc'] ?? '');
        if ($vinc === 'si') { $where[] = '(COALESCE(c.cliente_id, 0) > 0 OR COALESCE(c.prospecto_id, 0) > 0)'; }
        elseif ($vinc === 'no') { $where[] = '(COALESCE(c.cliente_id, 0) = 0 AND COALESCE(c.prospecto_id, 0) = 0)'; }
        elseif ($vinc === 'cliente') { $where[] = 'COALESCE(c.cliente_id, 0) > 0'; }
        elseif ($vinc === 'prospecto') { $where[] = 'COALESCE(c.prospecto_id, 0) > 0'; }
        elseif ($vinc === 'nocontactar') { $where[] = 'c.no_contactar = 1'; }
        $etq = (int) ($f['etiqueta'] ?? 0);
        if ($etq > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM wa_conversaciones cv JOIN wa_conversacion_etiquetas ce ON ce.conversacion_id = cv.id WHERE cv.contacto_id = c.id AND ce.etiqueta_id = ?)';
            $params[] = $etq;
        }
        $ag = (int) ($f['agente'] ?? 0);
        if ($ag > 0) { $where[] = 'c.agente_habitual_id = ?'; $params[] = $ag; }
        elseif ($ag === -1) { $where[] = 'COALESCE(c.agente_habitual_id, 0) = 0'; }
        $desde = (string) ($f['desde'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) { $where[] = 'c.ultima_vez >= ?'; $params[] = $desde . ' 00:00:00'; }
        $hasta = (string) ($f['hasta'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) { $where[] = 'c.ultima_vez <= ?'; $params[] = $hasta . ' 23:59:59'; }
        $ids = $f['ids'] ?? null;
        if ($ids !== null) {
            if (is_string($ids)) { $ids = explode(',', $ids); }
            $ids = array_values(array_filter(array_map('intval', (array) $ids), fn($v) => $v > 0));
            $where[] = $ids === [] ? '1=0' : 'c.id IN (' . implode(',', $ids) . ')';
        }
        $columnas = [
            'nombre' => 'COALESCE(c.nombre, c.nombre_perfil_wa, c.telefono)',
            'telefono' => 'c.telefono',
            'vinculado' => '(CASE WHEN COALESCE(c.cliente_id, 0) > 0 THEN 1 WHEN COALESCE(c.prospecto_id, 0) > 0 THEN 2 ELSE 3 END)',
            'etiquetas' => '(SELECT COUNT(DISTINCT ce2.etiqueta_id) FROM wa_conversaciones cv2 JOIN wa_conversacion_etiquetas ce2 ON ce2.conversacion_id = cv2.id WHERE cv2.contacto_id = c.id)',
            'ultima_vez' => 'c.ultima_vez',
            'primera_vez' => 'c.primera_vez',
            'conversaciones' => 'c.num_conversaciones',
            'agente' => 'COALESCE(u.name, \'\')',
        ];
        $orden = (string) ($f['orden'] ?? 'ultima_vez');
        if (!isset($columnas[$orden])) { $orden = 'ultima_vez'; }
        $dir = strtolower((string) ($f['dir'] ?? '')) === 'asc' ? 'ASC' : (isset($f['dir']) && strtolower((string) $f['dir']) === 'desc' ? 'DESC' : ($orden === 'ultima_vez' || $orden === 'conversaciones' ? 'DESC' : 'ASC'));
        $order = $columnas[$orden] . ' ' . $dir . ', c.id DESC';
        return ['where' => implode(' AND ', $where), 'params' => $params, 'order' => $order, 'orden' => $orden, 'dir' => $dir];
    }
}

$g = $_GET;
$formato = strtolower(trim((string) ($g['formato'] ?? 'csv')));
$f = [
    'q' => trim((string) ($g['q'] ?? '')),
    'vinc' => (string) ($g['vinc'] ?? ''),
    'etiqueta' => (int) ($g['etiqueta'] ?? 0),
    'agente' => (int) ($g['agente'] ?? 0),
    'desde' => (string) ($g['desde'] ?? ''),
    'hasta' => (string) ($g['hasta'] ?? ''),
    'orden' => (string) ($g['orden'] ?? 'nombre'),
    'dir' => (string) ($g['dir'] ?? 'asc'),
];
if (isset($g['ids'])) { $f['ids'] = $g['ids']; }

// Periodo sobre "último mensaje": sustituye desde/hasta de los filtros activos.
[$pDesde, $pHasta] = nx_export_periodo($g, $f['desde'], $f['hasta']);
$f['desde'] = (string) $pDesde;
$f['hasta'] = (string) $pHasta;

$qb = wa_contactos_query($f);
$sql = 'SELECT c.*, u.name AS agente_nombre FROM wa_contactos c LEFT JOIN users u ON u.id = c.agente_habitual_id WHERE ' . $qb['where'] . ' ORDER BY ' . $qb['order'] . ' LIMIT 20000';
try {
    $st = $pdo->prepare($sql);
    $st->execute($qb['params']);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo generar la exportación: ' . $e->getMessage()];
}

$ids = array_map(fn($r) => (int) $r['id'], $rows);
$tags = []; $cli = []; $pro = [];
if ($ids !== []) {
    $in = implode(',', $ids);
    try {
        foreach ($pdo->query('SELECT DISTINCT cv.contacto_id, e.nombre FROM wa_conversacion_etiquetas ce JOIN wa_conversaciones cv ON cv.id = ce.conversacion_id JOIN wa_etiquetas e ON e.id = ce.etiqueta_id WHERE cv.contacto_id IN (' . $in . ') ORDER BY e.nombre')->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $tags[(int) $t['contacto_id']][] = (string) $t['nombre'];
        }
    } catch (Throwable $e) {}
    $cliIds = array_values(array_unique(array_filter(array_map(fn($r) => (int) $r['cliente_id'], $rows))));
    if ($cliIds !== []) { try { foreach ($pdo->query('SELECT id, name FROM clients WHERE id IN (' . implode(',', $cliIds) . ')')->fetchAll(PDO::FETCH_ASSOC) as $c) { $cli[(int) $c['id']] = (string) $c['name']; } } catch (Throwable $e) {} }
    $proIds = array_values(array_unique(array_filter(array_map(fn($r) => (int) $r['prospecto_id'], $rows))));
    if ($proIds !== []) { try { foreach ($pdo->query('SELECT id, name FROM prospects WHERE id IN (' . implode(',', $proIds) . ')')->fetchAll(PDO::FETCH_ASSOC) as $c) { $pro[(int) $c['id']] = (string) $c['name']; } } catch (Throwable $e) {} }
}

$fmt = fn(?string $ts) => $ts ? date('d/m/Y H:i', strtotime($ts)) : '';
$filas = [];
foreach ($rows as $r) {
    $id = (int) $r['id'];
    $vinculado = '';
    if ((int) $r['cliente_id'] > 0) { $vinculado = 'Cliente: ' . ($cli[(int) $r['cliente_id']] ?? ('#' . (int) $r['cliente_id'])); }
    elseif ((int) $r['prospecto_id'] > 0) { $vinculado = 'Prospecto: ' . ($pro[(int) $r['prospecto_id']] ?? ('#' . (int) $r['prospecto_id'])); }
    $filas[] = [
        (string) ($r['nombre'] ?: $r['nombre_perfil_wa'] ?: ''),
        wa_format_phone((string) $r['telefono']),
        $vinculado,
        implode(', ', $tags[$id] ?? []),
        $fmt($r['primera_vez']),
        $fmt($r['ultima_vez']),
        (int) $r['num_conversaciones'],
        (int) $r['no_contactar'] === 1 ? 'Sí' : 'No',
    ];
}

$sub = [];
if ($f['desde'] !== '' || $f['hasta'] !== '') {
    $sub[] = 'Último mensaje ' . ($f['desde'] !== '' ? 'desde ' . date('d/m/Y', strtotime($f['desde'])) : '') . ($f['hasta'] !== '' ? ' hasta ' . date('d/m/Y', strtotime($f['hasta'])) : '');
}
if ($f['q'] !== '') { $sub[] = 'Búsqueda: «' . $f['q'] . '»'; }
if (isset($f['ids'])) { $sub[] = 'Selección manual'; }
if ($f['vinc'] !== '') { $sub[] = 'Vínculo: ' . $f['vinc']; }

nx_export_emit(
    $formato,
    'Contactos de WhatsApp',
    ['Nombre', 'Teléfono', 'Vinculado a', 'Etiquetas', 'Primer contacto', 'Último mensaje', 'Conversaciones', 'No contactar'],
    $filas,
    'whatsapp_contactos',
    implode(' · ', $sub)
);
return;
