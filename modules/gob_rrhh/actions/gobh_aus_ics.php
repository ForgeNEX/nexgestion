<?php
/**
 * NEX Obras · gob_rrhh · Exportación a Google Calendar/iCal (.ics) de las
 * ausencias APROBADAS (opcionalmente filtradas por trabajador). Un VEVENT
 * por ausencia, formato iCalendar estándar (RFC 5545) — sin integración
 * OAuth con Google: el fichero es importable directamente en Google
 * Calendar / Outlook / Apple Calendar.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_rrhh_action_bootstrap(__FILE__, ['gobh_ausencias.ver'], ['GET']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobh_ensure_schema($pdo);

$trab = (int)($_GET['trab'] ?? 0);
$where = "a.estado = 'aprobada'"; $params = [];
if ($trab > 0) { $where .= ' AND a.trabajador_id = ?'; $params[] = $trab; }

$st = $pdo->prepare("SELECT a.*, t.nombre AS trab_nombre FROM gob_ausencias a
                     LEFT JOIN gob_trabajadores t ON t.id = a.trabajador_id
                     WHERE $where ORDER BY date(a.fecha_inicio) ASC");
$st->execute($params);
$rows = $st->fetchAll();

function gobh_ics_escape(string $v): string {
    return str_replace(["\\", ";", ",", "\n"], ["\\\\", "\\;", "\\,", "\\n"], $v);
}
function gobh_ics_date(string $iso): string {
    // DTEND en VEVENT de día completo es EXCLUSIVO: +1 día sobre fecha_fin.
    return date('Ymd', strtotime($iso . ' +1 day'));
}

$lines = [];
$lines[] = 'BEGIN:VCALENDAR';
$lines[] = 'VERSION:2.0';
$lines[] = 'PRODID:-//NEX Obras//gob_rrhh Ausencias//ES';
$lines[] = 'CALSCALE:GREGORIAN';
foreach ($rows as $a) {
    $tipoLbl = gobh_tipos_ausencia()[$a['tipo']]['label'] ?? $a['tipo'];
    $summary = trim((string)($a['trab_nombre'] ?? '')) . ' · ' . $tipoLbl;
    $uid = 'gobh-ausencia-' . $a['id'] . '@nexgestion';
    $lines[] = 'BEGIN:VEVENT';
    $lines[] = 'UID:' . $uid;
    $lines[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z');
    $lines[] = 'DTSTART;VALUE=DATE:' . date('Ymd', strtotime((string)$a['fecha_inicio']));
    $lines[] = 'DTEND;VALUE=DATE:' . gobh_ics_date((string)$a['fecha_fin']);
    $lines[] = 'SUMMARY:' . gobh_ics_escape($summary);
    if (!empty($a['notas'])) $lines[] = 'DESCRIPTION:' . gobh_ics_escape((string)$a['notas']);
    $lines[] = 'TRANSP:TRANSPARENT';
    $lines[] = 'END:VEVENT';
}
$lines[] = 'END:VCALENDAR';
$body = implode("\r\n", $lines) . "\r\n";

if (!headers_sent()) {
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="ausencias-rrhh.ics"');
    header('Content-Length: ' . strlen($body));
}
echo $body;
exit;
