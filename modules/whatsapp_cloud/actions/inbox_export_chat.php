<?php
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export_helper.php';

$boot = wa_action_bootstrap(['wa_inbox.ver'], ['GET']);
if (!$boot['ok']) { return $boot; }
global $pdo;

$conversacionId = (int) ($_GET['conversacion_id'] ?? 0);
if ($conversacionId <= 0) { return ['ok' => false, 'error' => 'Conversación no válida.']; }

$userId = wa_current_user_id();
$vis = wa_visibility_sql($pdo, $userId, 'c');
$stmt = $pdo->prepare('SELECT c.id, ct.nombre, ct.telefono
                        FROM wa_conversaciones c
                        INNER JOIN wa_contactos ct ON ct.id = c.contacto_id
                        WHERE c.id = :id AND ' . $vis['sql']);
$stmt->execute(array_merge(['id' => $conversacionId], $vis['params']));
$conv = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$conv) { return ['ok' => false, 'error' => 'La conversación no existe o no tienes acceso.']; }

$stmtM = $pdo->prepare('SELECT direccion, tipo, contenido, adjunto_url, adjunto_nombre, estado, creado_en
                         FROM wa_mensajes WHERE conversacion_id = :id ORDER BY id ASC');
$stmtM->execute(['id' => $conversacionId]);
$mensajes = $stmtM->fetchAll(PDO::FETCH_ASSOC);

$mensajesHtml = [];
foreach ($mensajes as $m) {
    if ($m['tipo'] === 'system') {
        $mensajesHtml[] = '<div class="sep">' . htmlspecialchars((string) $m['contenido'], ENT_QUOTES) . ' · ' . htmlspecialchars((string) $m['creado_en'], ENT_QUOTES) . '</div>';
        continue;
    }
    $clase = $m['direccion'] === 'in' ? 'in' : 'out';
    $cuerpo = htmlspecialchars((string) ($m['contenido'] ?? ''), ENT_QUOTES);
    if ($m['tipo'] === 'note') {
        $cuerpo = '📝 <em>Nota interna:</em> ' . $cuerpo;
    }
    if (!empty($m['adjunto_url'])) {
        $cuerpo .= '<br><a href="' . htmlspecialchars((string) $m['adjunto_url'], ENT_QUOTES) . '">'
            . htmlspecialchars((string) ($m['adjunto_nombre'] ?: 'Adjunto'), ENT_QUOTES) . '</a>';
    }
    $mensajesHtml[] = '<div class="burbuja ' . $clase . '">' . $cuerpo
        . '<div class="meta-msg">' . htmlspecialchars((string) $m['creado_en'], ENT_QUOTES) . '</div></div>';
}

$titulo = 'Conversación WhatsApp · ' . ($conv['nombre'] ?: $conv['telefono']);
$subtitulo = wa_format_phone((string) $conv['telefono']);

wa_export_conversacion_pdf($titulo, $subtitulo, $mensajesHtml);
return;
