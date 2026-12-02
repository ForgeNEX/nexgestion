<?php
/**
 * GOOGLE BUSINESS · review_ticket — abre una incidencia CRM desde una reseña
 * negativa (1-2★). POST id → gb_core_ticket_create con título/descripción de
 * la reseña y el cliente de la ficha; guarda ticket_id en gb_reviews (chip
 * «Ticket #N» en la card) + historial 'review'. En entornos sin tabla de
 * tickets del core, gb_core_ticket_create cae al fallback gb_tareas y el
 * mensaje lo avisa.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_reviews.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$review = gb_fetch('gb_reviews', $id);
if (!$review) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La reseña no existe.']);
}
$listing = gb_listing((int)$review['listing_id']);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha de la reseña no existe o fue eliminada.']);
}
if (!empty($review['ticket_id'])) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esta reseña ya tiene el ticket #' . (int)$review['ticket_id'] . ' abierto.']);
}
if ((int)$review['rating'] > 2) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Los tickets se abren solo desde reseñas negativas (1-2 estrellas).']);
}

$autor  = trim((string)($review['autor'] ?? '')) ?: 'Anónimo';
$titulo = 'Reseña negativa (' . (int)$review['rating'] . '★) de ' . $autor . ' — ' . (string)$listing['nombre'];
$descr  = 'Reseña de Google Business recibida el ' . gb_date_es($review['fecha'])
        . ' en la ficha «' . (string)$listing['nombre'] . '».'
        . "\nAutor: " . $autor . ' · Valoración: ' . (int)$review['rating'] . '/5'
        . "\nTexto de la reseña:\n" . (trim((string)($review['texto'] ?? '')) !== '' ? trim((string)$review['texto']) : '(sin texto, solo valoración)')
        . "\n\nOrigen: módulo Google Business (gb_reviews #" . $id . ').';

$clienteId = (int)($listing['cliente_id'] ?? 0) ?: null;
$ticket = gb_core_ticket_create($titulo, $descr, $clienteId);
if (empty($ticket['ok']) || empty($ticket['ticket_id'])) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se pudo crear el ticket en el CRM.']);
}
$ticketId = (int)$ticket['ticket_id'];

$pdo->prepare('UPDATE gb_reviews SET ticket_id = ? WHERE id = ?')->execute([$ticketId, $id]);

gb_historial_log((int)$listing['id'], 'review',
    'Ticket #' . $ticketId . ' creado desde reseña negativa — ' . $autor . ' · ' . (int)$review['rating'] . '★',
    null, $titulo);

$msg = 'Ticket #' . $ticketId . ' creado a partir de la reseña de ' . $autor . '.';
if (!empty($ticket['fallback'])) {
    $msg .= ' El CRM no expone tabla de tickets en este entorno: se registró como tarea de seguimiento en Tareas pendientes.';
}

return gb_action_respond(['ok' => true, 'id' => $id, 'ticket_id' => $ticketId,
    'fallback' => !empty($ticket['fallback']), 'msg' => $msg]);
