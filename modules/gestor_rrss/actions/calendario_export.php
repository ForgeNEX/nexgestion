<?php
// gestor_rrss · calendario_export — exporta el calendario del mes de la marca
// activa. GET formato=ics|csv + mes=YYYY-MM. EMITE su propio body y corta
// (`return;` — no devuelve array). Enlaces siempre con hx-boost="false" target="_blank".
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_calendario', 'permission' => 'rrss_calendario.ver', 'methods' => ['GET']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';

if (!isset($pdo) || !$pdo instanceof PDO) { $pdo = $GLOBALS['pdo'] ?? null; }
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

$marca = gr_active_brand($pdo);
if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

$mes = trim((string) ($_GET['mes'] ?? ''));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) { $mes = date('Y-m'); }
$formato = ($_GET['formato'] ?? 'ics') === 'csv' ? 'csv' : 'ics';

// Rango [primer día, primer día del mes siguiente) calculado en PHP (SQL portable)
$ini = $mes . '-01';
$fin = date('Y-m-01', strtotime($ini . ' +1 month'));

$slugMarca = preg_replace('/[^a-z0-9]+/i', '_', (string) $marca['nombre']);
$fname = 'calendario_' . $slugMarca . '_' . str_replace('-', '', $mes);

// Plataformas por post (para describir cada evento/fila)
$plataformasDe = static function (PDO $pdo, array $ids): array {
    if (!$ids) { return []; }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $dq = $pdo->prepare("SELECT d.post_id, c.plataforma
                         FROM gr_post_destinos d JOIN gr_cuentas c ON c.id = d.cuenta_id
                         WHERE d.post_id IN ($ph)");
    $dq->execute($ids);
    $out = [];
    foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $d) { $out[(int) $d['post_id']][] = (string) $d['plataforma']; }
    foreach ($out as $k => $v) { $out[$k] = array_values(array_unique($v)); }
    return $out;
};

if ($formato === 'csv') {
    // ── CSV: todos los posts con fecha del mes ──────────────────────────────
    $st = $pdo->prepare('SELECT p.*, COALESCE(p.published_at, p.scheduled_at) AS fecha_cal
                         FROM gr_posts p
                         WHERE p.marca_id = ?
                           AND COALESCE(p.published_at, p.scheduled_at) >= ?
                           AND COALESCE(p.published_at, p.scheduled_at) < ?
                         ORDER BY COALESCE(p.published_at, p.scheduled_at)');
    $st->execute([(int) $marca['id'], $ini . ' 00:00:00', $fin . ' 00:00:00']);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    $plats = $plataformasDe($pdo, array_map(static fn($r) => (int) $r['id'], $rows));

    $out = [];
    foreach ($rows as $r) {
        [$estadoLabel] = gr_badge_estado((string) $r['estado']);
        $out[] = [
            'fecha'       => substr((string) $r['fecha_cal'], 0, 10),
            'hora'        => substr((string) $r['fecha_cal'], 11, 5),
            'estado'      => $estadoLabel,
            'tipo'        => (string) $r['tipo'],
            'texto'       => trim((string) $r['texto']),
            'plataformas' => implode(', ', $plats[(int) $r['id']] ?? []),
            'origen'      => (string) $r['origen'],
        ];
    }
    gr_export_emit($fname, $out, [
        'fecha' => 'Fecha', 'hora' => 'Hora', 'estado' => 'Estado', 'tipo' => 'Tipo',
        'texto' => 'Texto', 'plataformas' => 'Plataformas', 'origen' => 'Origen',
    ], 'csv');
    return; // inalcanzable: gr_export_emit hace exit
}

// ── ICS: VEVENTs de los posts programados/publicados del mes ────────────────
$st = $pdo->prepare("SELECT p.*, COALESCE(p.published_at, p.scheduled_at) AS fecha_cal
                     FROM gr_posts p
                     WHERE p.marca_id = ?
                       AND p.estado IN ('programado', 'publicado', 'parcial')
                       AND COALESCE(p.published_at, p.scheduled_at) >= ?
                       AND COALESCE(p.published_at, p.scheduled_at) < ?
                     ORDER BY COALESCE(p.published_at, p.scheduled_at)");
$st->execute([(int) $marca['id'], $ini . ' 00:00:00', $fin . ' 00:00:00']);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);
$plats = $plataformasDe($pdo, array_map(static fn($r) => (int) $r['id'], $rows));

$icsEsc = static function (string $s): string {
    $s = str_replace(['\\', ';', ','], ['\\\\', '\\;', '\\,'], $s);
    return str_replace(["\r\n", "\r", "\n"], '\\n', $s);
};

$eol = "\r\n";
$ics = 'BEGIN:VCALENDAR' . $eol
     . 'VERSION:2.0' . $eol
     . 'PRODID:-//NEXGESTION//gestor_rrss//ES' . $eol
     . 'CALSCALE:GREGORIAN' . $eol
     . 'METHOD:PUBLISH' . $eol
     . 'X-WR-CALNAME:' . $icsEsc('Redes · ' . (string) $marca['nombre'] . ' · ' . $mes) . $eol;

$dtstamp = gmdate('Ymd\THis\Z');
foreach ($rows as $r) {
    $t = strtotime((string) $r['fecha_cal']);
    if ($t === false) { continue; }
    [$estadoLabel] = gr_badge_estado((string) $r['estado']);
    $texto = trim((string) $r['texto']);
    $resumen = mb_strlen($texto) > 60 ? rtrim(mb_substr($texto, 0, 60)) . '…' : $texto;
    $lista = implode(', ', $plats[(int) $r['id']] ?? []);
    $desc = $texto . ($lista !== '' ? "\nPlataformas: " . $lista : '') . "\nEstado: " . $estadoLabel;
    $ics .= 'BEGIN:VEVENT' . $eol
          . 'UID:gr-post-' . (int) $r['id'] . '@nexgestion' . $eol
          . 'DTSTAMP:' . $dtstamp . $eol
          . 'DTSTART:' . date('Ymd\THis', $t) . $eol
          . 'DTEND:' . date('Ymd\THis', $t + 1800) . $eol
          . 'SUMMARY:' . $icsEsc('[' . $estadoLabel . '] ' . $resumen) . $eol
          . 'DESCRIPTION:' . $icsEsc($desc) . $eol
          . 'CATEGORIES:' . $icsEsc((string) $r['estado']) . $eol
          . 'END:VEVENT' . $eol;
}
$ics .= 'END:VCALENDAR' . $eol;

while (ob_get_level() > 0) { @ob_end_clean(); }
if (!headers_sent()) {
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '.ics"');
}
echo $ics;
exit;
