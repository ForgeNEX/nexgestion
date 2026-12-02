<?php
require_once __DIR__ . '/_guard.php';
$guard = gestdoc_action_bootstrap(__FILE__, ['gestdoc_expediente.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return ['ok' => false, 'error' => 'Método no permitido.'];
}
$id           = gd_post_int('id');
$expedienteId = gd_post_int('expediente_id');
$visitDate    = gd_post_nullable_date('visit_date') ?? date('Y-m-d');
$visitorName  = gd_post_str('visitor_name');
$visitorPhone = gd_post_str('visitor_phone');
$feedback     = gd_post_str('feedback');
$interest     = strtoupper(gd_post_str('interest_level', 'MID'));
if (!in_array($interest, ['LOW','MID','HIGH'], true)) $interest = 'MID';

if ($expedienteId <= 0 || $visitorName === '') {
    return ['ok' => false, 'error' => 'Datos de visita incompletos.'];
}
try {
    if ($id > 0) {
        $pdo->prepare('UPDATE mod_gestdoc_visitas SET visit_date=?, visitor_name=?, visitor_phone=?, feedback=?, interest_level=? WHERE id=?')
            ->execute([$visitDate, $visitorName, $visitorPhone ?: null, $feedback ?: null, $interest, $id]);
    } else {
        $pdo->prepare('INSERT INTO mod_gestdoc_visitas (expediente_id, visit_date, visitor_name, visitor_phone, feedback, interest_level) VALUES (?,?,?,?,?,?)')
            ->execute([$expedienteId, $visitDate, $visitorName, $visitorPhone ?: null, $feedback ?: null, $interest]);
    }
    return ['ok' => true, 'message' => 'Visita guardada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'No se pudo guardar la visita.'];
}
