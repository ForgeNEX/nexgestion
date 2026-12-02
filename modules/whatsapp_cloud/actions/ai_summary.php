<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai_helper.php';

$boot = wa_action_bootstrap(['wa_inbox.ver'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_POST['conversacion_id'] ?? 0);
$forzar = (string) ($_POST['forzar'] ?? '0') === '1';

if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }

$stmt = $pdo->prepare('SELECT c.id, c.resumen_ia, c.resumen_ia_en, c.resumen_ia_msgs_en, ct.nombre, ct.telefono
                        FROM wa_conversaciones c
                        INNER JOIN wa_contactos ct ON ct.id = c.contacto_id
                        WHERE c.id = :id');
$stmt->execute(['id' => $conversacionId]);
$conv = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$conv) { return ['ok' => false, 'error' => 'La conversación no existe.']; }

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM wa_mensajes WHERE conversacion_id = :id AND tipo <> 'system'");
$stmtCount->execute(['id' => $conversacionId]);
$totalMensajes = (int) $stmtCount->fetchColumn();
$msgsNuevos = $totalMensajes - (int) $conv['resumen_ia_msgs_en'];

if (!$forzar && $conv['resumen_ia'] && $msgsNuevos < 10) {
    return [
        'ok' => true,
        'resumen' => (string) $conv['resumen_ia'],
        'generado_en' => $conv['resumen_ia_en'],
        'cacheado' => true,
    ];
}

$stmtM = $pdo->prepare('SELECT direccion, tipo, contenido, creado_en FROM wa_mensajes WHERE conversacion_id = :id ORDER BY id ASC');
$stmtM->execute(['id' => $conversacionId]);
$mensajes = $stmtM->fetchAll(PDO::FETCH_ASSOC);

$contacto = ['nombre' => (string) $conv['nombre'], 'telefono' => (string) $conv['telefono']];
$res = wa_ai_resumen_conversacion($pdo, $contacto, $mensajes);

$now = date('Y-m-d H:i:s');
$pdo->prepare('UPDATE wa_conversaciones SET resumen_ia = :r, resumen_ia_en = :now, resumen_ia_msgs_en = :n WHERE id = :id')
    ->execute(['r' => $res['content'], 'now' => $now, 'n' => $totalMensajes, 'id' => $conversacionId]);

return ['ok' => true, 'resumen' => $res['content'], 'generado_en' => $now, 'cacheado' => false];
