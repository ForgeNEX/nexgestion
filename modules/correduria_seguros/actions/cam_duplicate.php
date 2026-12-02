<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_campanas.crear'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CAMPAÑAS · duplicar como borrador.
 * POST id. Copia nombre (+ « (copia)»), canal, asunto, cuerpo y segmento;
 * sin programación, sin envíos ni métricas. Devuelve {ok,id,msg}: el JS
 * navega al editor de la copia.
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('crear');
$id = (int)($_POST['id'] ?? 0);
$cam = cs_fetch('cs_campaigns', $id);
if (!$cam) return ['ok' => false, 'msg' => 'Campaña no encontrada.', 'type' => 'error'];

$pdo->prepare("INSERT INTO cs_campaigns (name, type, status, subject, body, segment_type, segment_filters, recipient_count, created_by)
               VALUES (?,?,'borrador',?,?,?,?,?,?)")
    ->execute([$cam['name'] . ' (copia)', $cam['type'], $cam['subject'], $cam['body'],
               $cam['segment_type'], $cam['segment_filters'], (int)$cam['recipient_count'],
               (int)($_SESSION['user_id'] ?? 1)]);
$newId = (int)$pdo->lastInsertId();

cs_audit('campanas', $newId, 'crear', null, null, $cam['name'] . ' (copia) — duplicado de #' . $id);

return ['ok' => true, 'id' => $newId,
        'msg' => 'Campaña duplicada como borrador: «' . $cam['name'] . ' (copia)».'];
