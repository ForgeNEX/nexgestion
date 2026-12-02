<?php
/**
 * GOOGLE BUSINESS · Acción horario_especial_confirmar — confirma el horario de
 * un festivo próximo detectado (aviso de la pestaña Horarios, Sección 3):
 * crea la fila propuesta en gb_horarios_especiales (cerrado todo el día,
 * confirmado=1) para que Google no muestre «horario sin confirmar».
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

$fecha  = trim((string)($_POST['fecha'] ?? ''));
$nombre = trim((string)($_POST['nombre'] ?? ''));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || strtotime($fecha) === false || $fecha < date('Y-m-d')) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Fecha de festivo no válida.']);
}
// Nombre del festivo desde el catálogo si no viene informado
if ($nombre === '') {
    $nombre = gb_festivos()[substr($fecha, 5)] ?? 'Festivo';
}

// Ya existe → solo asegurar confirmado=1 (idempotente)
$st = $pdo->prepare('SELECT * FROM gb_horarios_especiales WHERE listing_id = ? AND fecha = ?');
$st->execute([$listingId, $fecha]);
$existente = $st->fetch(PDO::FETCH_ASSOC) ?: null;

if ($existente) {
    if ((int)$existente['confirmado'] !== 1) {
        $pdo->prepare('UPDATE gb_horarios_especiales SET confirmado = 1 WHERE id = ?')->execute([(int)$existente['id']]);
        gb_historial_log($listingId, 'horario', 'Horario especial ' . gb_date_es($fecha), 'Propuesto', 'Confirmado');
    }
    return gb_action_respond(['ok' => true, 'msg' => 'El horario del ' . gb_date_es($fecha) . ' ya estaba registrado; queda confirmado.']);
}

$pdo->prepare('INSERT INTO gb_horarios_especiales (listing_id, fecha, nombre, cerrado, apertura, cierre, confirmado, created_at)
               VALUES (?,?,?,1,NULL,NULL,1,?)')
    ->execute([$listingId, $fecha, $nombre, date('Y-m-d H:i:s')]);
gb_historial_log($listingId, 'horario', 'Horario especial ' . gb_date_es($fecha), null, $nombre . ' · Cerrado (festivo confirmado)');

$msg = 'Horario del festivo «' . $nombre . '» (' . gb_date_es($fecha) . ') confirmado como cerrado.';
if (gb_listing_es_manual($listingId)) {
    gb_tarea_crear($listingId, 'Confirmar festivo en Google · ' . $l['nombre'],
        'Marcar en Google Business Profile el ' . gb_date_es($fecha) . ' (' . $nombre . ') como cerrado (horario especial).',
        'cambio');
    $msg .= ' Añadido a tareas pendientes (cuenta manual).';
}

return gb_action_respond(['ok' => true, 'msg' => $msg]);
