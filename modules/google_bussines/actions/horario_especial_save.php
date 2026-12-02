<?php
/**
 * GOOGLE BUSINESS · Acción horario_especial_save — alta/edición de horario
 * especial por fecha (festivos, puentes, cierres puntuales — Sección 3).
 * Valida fecha (ISO y futura para altas), franja HH:MM coherente si no está
 * cerrado, y hace upsert por UNIQUE(listing_id, fecha) con confirmado=1.
 * Historial (tipo 'horario') + tarea si la cuenta es manual.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listing.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$listingId = (int)($_POST['listing_id'] ?? ($_GET['id'] ?? 0));
$l = $listingId ? gb_listing($listingId) : null;
if (!$l) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}

$fecha    = trim((string)($_POST['fecha'] ?? ''));
$nombre   = trim((string)($_POST['nombre'] ?? ''));
$cerrado  = !empty($_POST['cerrado']) ? 1 : 0;
$apertura = trim((string)($_POST['apertura'] ?? ''));
$cierre   = trim((string)($_POST['cierre'] ?? ''));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || strtotime($fecha) === false) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Fecha no válida.']);
}

// ¿Existe ya un especial para esa fecha? (UNIQUE listing_id+fecha → edición)
$st = $pdo->prepare('SELECT * FROM gb_horarios_especiales WHERE listing_id = ? AND fecha = ?');
$st->execute([$listingId, $fecha]);
$existente = $st->fetch(PDO::FETCH_ASSOC) ?: null;

if (!$existente && $fecha < date('Y-m-d')) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La fecha del horario especial debe ser hoy o futura.']);
}

if (!$cerrado) {
    $hhmm = fn(string $v): bool => (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v);
    if (!$hhmm($apertura) || !$hhmm($cierre)) {
        return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Si el día no está cerrado, indica apertura y cierre (HH:MM).']);
    }
    if ($cierre <= $apertura) {
        return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El cierre debe ser posterior a la apertura.']);
    }
} else {
    $apertura = null; $cierre = null;
}

$txtNuevo = ($nombre !== '' ? $nombre . ' · ' : '') . ($cerrado ? 'Cerrado' : $apertura . '–' . $cierre);

if ($existente) {
    $txtViejo = ((string)($existente['nombre'] ?? '') !== '' ? $existente['nombre'] . ' · ' : '')
              . ((int)$existente['cerrado'] === 1 ? 'Cerrado' : (string)$existente['apertura'] . '–' . (string)$existente['cierre']);
    $pdo->prepare('UPDATE gb_horarios_especiales SET nombre = ?, cerrado = ?, apertura = ?, cierre = ?, confirmado = 1 WHERE id = ?')
        ->execute([$nombre !== '' ? $nombre : $existente['nombre'], $cerrado, $apertura, $cierre, (int)$existente['id']]);
    gb_historial_log($listingId, 'horario', 'Horario especial ' . gb_date_es($fecha), $txtViejo, $txtNuevo);
    $msg = 'Horario especial del ' . gb_date_es($fecha) . ' actualizado.';
} else {
    $pdo->prepare('INSERT INTO gb_horarios_especiales (listing_id, fecha, nombre, cerrado, apertura, cierre, confirmado, created_at)
                   VALUES (?,?,?,?,?,?,1,?)')
        ->execute([$listingId, $fecha, $nombre !== '' ? $nombre : null, $cerrado, $apertura, $cierre, date('Y-m-d H:i:s')]);
    gb_historial_log($listingId, 'horario', 'Horario especial ' . gb_date_es($fecha), null, $txtNuevo);
    $msg = 'Horario especial del ' . gb_date_es($fecha) . ' añadido.';
}

if (gb_listing_es_manual($listingId)) {
    gb_tarea_crear($listingId, 'Aplicar horario especial en Google · ' . $l['nombre'],
        'Añadir en Google Business Profile el horario especial del ' . gb_date_es($fecha) . ': ' . $txtNuevo,
        'cambio');
    $msg .= ' Añadido a tareas pendientes (cuenta manual).';
}

return gb_action_respond(['ok' => true, 'msg' => $msg]);
