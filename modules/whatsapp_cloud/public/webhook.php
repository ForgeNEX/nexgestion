<?php
/**
 * whatsapp · Webhook público de WhatsApp Cloud API (Meta).
 * Endpoint autocontenido: NO depende de que el core haya hecho bootstrap
 * (no hay sesión ni _guard.php aquí, es un endpoint público de verdad).
 *
 * Estructura de despliegue real: <core>/modules/whatsapp/public/webhook.php,
 * por eso subimos 3 niveles para llegar a la raíz del core (mismo patrón que
 * actions/_guard.php usa desde actions/).
 */

declare(strict_types=1);

$basePath = realpath(__DIR__ . '/../../../');

// No anular $pdo: si el core incluye este fichero en ámbito global, un
// `$pdo = null` destruiría la conexión global que ya existe.
if (!isset($pdo) || !($pdo instanceof PDO)) { $pdo = null; }
if (!($pdo instanceof PDO) && $basePath && is_file($basePath . '/db.php')) {
    // En el core real, db.php deja $pdo (PDO) disponible tras incluirlo.
    require_once $basePath . '/db.php';
    if (is_file($basePath . '/helpers.php')) {
        require_once $basePath . '/helpers.php';
    }
}
// Si el core ya había incluido db.php antes de despachar el alias público
// (router.php?public_alias=…), require_once no lo re-ejecuta y $pdo local
// sigue en null: la conexión viva está en $GLOBALS['pdo'].
if (!($pdo instanceof PDO) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
    $pdo = $GLOBALS['pdo'];
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    // Preview standalone / entorno sin core real: no hay forma de resolver $pdo.
    // No hacemos fatal: respondemos 200 con aviso para que quede claro en logs
    // y para que Meta no reintente agresivamente si esto se prueba por error.
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'aviso' => 'No hay $pdo disponible en este entorno (preview standalone sin core real). '
            . 'Este webhook necesita ejecutarse montado en el core NEXGESTION.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp_api.php';
require_once __DIR__ . '/../includes/ai_helper.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// ── GET: verificación del webhook por parte de Meta ─────────────────────────
if ($method === 'GET') {
    $hubMode = (string) ($_GET['hub_mode'] ?? '');
    $hubVerifyToken = (string) ($_GET['hub_verify_token'] ?? '');
    $hubChallenge = (string) ($_GET['hub_challenge'] ?? '');

    $verifyToken = wa_setting($pdo, 'conexion_verify_token');

    if ($hubMode === 'subscribe' && $verifyToken !== '' && hash_equals($verifyToken, $hubVerifyToken)) {
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        echo $hubChallenge;
        exit;
    }

    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Verificación fallida.';
    exit;
}

// ── POST: mensajes/estados entrantes ────────────────────────────────────────
if ($method !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

$raw = (string) file_get_contents('php://input');
$signatureHeader = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? null;

if (!wa_api_verify_signature($pdo, $raw, $signatureHeader)) {
    error_log('[whatsapp webhook] firma rechazada o App Secret no configurado');
    // Decisión: la firma no es válida → no procesamos el payload (403 interno para
    // nuestros logs), pero respondemos 200 con {"ok":true} de todas formas siguiendo
    // la recomendación de Meta de no devolver códigos de error al webhook: un 4xx/5xx
    // hace que Meta reintente de forma agresiva (y con backoff creciente puede acabar
    // desactivando la suscripción). Como no llegamos a procesar nada inseguro, es
    // seguro devolver 200 aquí sin haber tocado la base de datos.
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true]);
    exit;
}

try {
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('JSON no válido');
    }

    $entries = $data['entry'] ?? [];
    if (is_array($entries)) {
        foreach ($entries as $entry) {
            $changes = $entry['changes'] ?? [];
            if (!is_array($changes)) { continue; }
            foreach ($changes as $change) {
                $value = $change['value'] ?? [];
                if (!is_array($value)) { continue; }
                wa_webhook_procesar_value($pdo, $value);
            }
        }
    }
} catch (Throwable $e) {
    // No dejamos que un fallo de parseo/BD tumbe la respuesta a Meta.
    error_log('[whatsapp webhook] ' . $e->getMessage());
}

// Meta espera 200 rápido y el cuerpo exacto {"ok":true} no es obligatorio pero
// es una convención cómoda para depurar en logs de proxy/CDN.
http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true]);
exit;

/**
 * Procesa un bloque value de un "change" del payload de WhatsApp Cloud API:
 * value.messages[] (mensajes entrantes), value.statuses[] (estados de mensajes
 * salientes) y value.contacts[] (nombre de perfil del remitente).
 */
function wa_webhook_procesar_value(PDO $pdo, array $value): void
{
    // Nombre de perfil por wa_id (para poder cruzarlo con cada mensaje entrante).
    $perfiles = [];
    if (isset($value['contacts']) && is_array($value['contacts'])) {
        foreach ($value['contacts'] as $contact) {
            $waId = (string) ($contact['wa_id'] ?? '');
            $nombrePerfil = (string) ($contact['profile']['name'] ?? '');
            if ($waId !== '') {
                $perfiles[$waId] = $nombrePerfil;
            }
        }
    }

    if (isset($value['messages']) && is_array($value['messages'])) {
        foreach ($value['messages'] as $msg) {
            wa_webhook_procesar_mensaje($pdo, $msg, $perfiles);
        }
    }

    if (isset($value['statuses']) && is_array($value['statuses'])) {
        foreach ($value['statuses'] as $status) {
            wa_webhook_procesar_status($pdo, $status);
        }
    }
}

/** Procesa un mensaje entrante único (value.messages[i]). */
function wa_webhook_procesar_mensaje(PDO $pdo, array $msg, array $perfiles): void
{
    $waMessageId = (string) ($msg['id'] ?? '');
    if ($waMessageId === '') { return; }

    // Deduplicación: INSERT en wa_webhook_log con UNIQUE(wa_message_id, tipo).
    // Si ya existe (violación de UNIQUE), este mensaje ya fue procesado: se salta.
    try {
        $ins = $pdo->prepare("INSERT INTO wa_webhook_log (wa_message_id, tipo) VALUES (:id, 'inbound')");
        $ins->execute(['id' => $waMessageId]);
    } catch (Throwable $e) {
        return; // ya procesado (UNIQUE constraint) u otro error de BD: no seguimos.
    }

    $from = (string) ($msg['from'] ?? '');
    if ($from === '') { return; }
    $timestamp = isset($msg['timestamp']) ? (int) $msg['timestamp'] : time();
    $tipo = (string) ($msg['type'] ?? 'text');
    $nombrePerfil = $perfiles[$from] ?? null;

    // Contenido según tipo. La Cloud API solo da un "media id" para adjuntos;
    // resolver la URL real requiere una llamada extra a la Graph API
    // (GET /{media-id} → url temporal, y luego descargar con el token).
    // MEJORA FUTURA: no se resuelve en esta fase; guardamos el media id como
    // referencia en adjunto_url para poder resolverlo después si se implementa.
    $contenido = '';
    $adjuntoUrl = null;
    $adjuntoNombre = null;
    $tipoMapeado = 'text';

    switch ($tipo) {
        case 'text':
            $contenido = (string) ($msg['text']['body'] ?? '');
            $tipoMapeado = 'text';
            break;
        case 'image':
            $contenido = (string) ($msg['image']['caption'] ?? '');
            $adjuntoUrl = (string) ($msg['image']['id'] ?? ''); // media id sin resolver, ver comentario arriba.
            $tipoMapeado = 'image';
            break;
        case 'document':
            $contenido = (string) ($msg['document']['caption'] ?? '');
            $adjuntoUrl = (string) ($msg['document']['id'] ?? '');
            $adjuntoNombre = (string) ($msg['document']['filename'] ?? '');
            $tipoMapeado = 'document';
            break;
        case 'audio':
            $adjuntoUrl = (string) ($msg['audio']['id'] ?? '');
            $tipoMapeado = 'audio';
            break;
        case 'video':
            $contenido = (string) ($msg['video']['caption'] ?? '');
            $adjuntoUrl = (string) ($msg['video']['id'] ?? '');
            $tipoMapeado = 'document'; // no hay tipo "video" propio en el esquema; se trata como adjunto genérico.
            break;
        case 'sticker':
            $adjuntoUrl = (string) ($msg['sticker']['id'] ?? '');
            $tipoMapeado = 'image';
            break;
        case 'location':
            $lat = $msg['location']['latitude'] ?? '';
            $lng = $msg['location']['longitude'] ?? '';
            $contenido = "Ubicación compartida: {$lat}, {$lng}";
            $tipoMapeado = 'text';
            break;
        case 'button':
            $contenido = (string) ($msg['button']['text'] ?? '');
            $tipoMapeado = 'text';
            break;
        case 'interactive':
            $contenido = (string) ($msg['interactive']['button_reply']['title']
                ?? $msg['interactive']['list_reply']['title']
                ?? '');
            $tipoMapeado = 'text';
            break;
        default:
            $contenido = '[Mensaje de tipo no soportado: ' . $tipo . ']';
            $tipoMapeado = 'text';
            break;
    }

    $contactoId = wa_ensure_contacto($pdo, $from, $nombrePerfil, $nombrePerfil);
    $conversacionId = wa_ensure_conversacion($pdo, $contactoId, true);

    $creadoEn = date('Y-m-d H:i:s', $timestamp > 0 ? $timestamp : time());
    $stmt = $pdo->prepare('INSERT INTO wa_mensajes
        (conversacion_id, direccion, tipo, contenido, adjunto_url, adjunto_nombre, wa_message_id, estado, creado_en)
        VALUES (:conv, :dir, :tipo, :contenido, :adj, :adjn, :wamid, :estado, :creado)');
    $stmt->execute([
        'conv' => $conversacionId,
        'dir' => 'in',
        'tipo' => $tipoMapeado,
        'contenido' => $contenido,
        'adj' => $adjuntoUrl,
        'adjn' => $adjuntoNombre,
        'wamid' => $waMessageId,
        'estado' => 'delivered',
        'creado' => $creadoEn,
    ]);

    $preview = $contenido !== '' ? $contenido : ('[' . $tipoMapeado . ']');
    wa_touch_conversacion($pdo, $conversacionId, 'in', $tipoMapeado, $preview);

    // Clasificación automática (intención/sentimiento/urgencia + etiqueta si está activada):
    // solo en los primeros mensajes de la conversación, tal como pide el spec del módulo
    // ("on the first messages of a conversation"). Nunca bloquea el ack del webhook: cualquier
    // fallo de IA queda contenido dentro de wa_ai_clasificar_y_guardar (heurística de respaldo).
    if (wa_setting($pdo, 'ai_clasificacion_enabled', '1') === '1') {
        try {
            $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM wa_mensajes WHERE conversacion_id = :c AND direccion = 'in'");
            $stmtCnt->execute(['c' => $conversacionId]);
            $numIn = (int) $stmtCnt->fetchColumn();
            if ($numIn <= 3) {
                wa_ai_clasificar_y_guardar($pdo, $conversacionId);
            }
        } catch (Throwable $e) { /* clasificación best-effort: nunca debe romper el webhook */ }
    }

    // Fuera de horario: respuesta automática, solo una vez por conversación
    // "reabierta" (comprobamos si ya existe un mensaje system con ese texto
    // en las últimas 24h de esta conversación).
    if (!wa_dentro_horario($pdo)) {
        $textoAuto = wa_setting($pdo, 'mensaje_fuera_horario');
        if ($textoAuto !== '') {
            $yaEnviado = false;
            try {
                $chk = $pdo->prepare("SELECT COUNT(*) FROM wa_mensajes
                    WHERE conversacion_id = :conv AND tipo = 'system' AND contenido = :txt
                      AND creado_en >= :desde");
                $chk->execute([
                    'conv' => $conversacionId,
                    'txt' => $textoAuto,
                    'desde' => date('Y-m-d H:i:s', time() - 86400),
                ]);
                $yaEnviado = ((int) $chk->fetchColumn()) > 0;
            } catch (Throwable $e) { $yaEnviado = false; }

            if (!$yaEnviado) {
                $envio = wa_api_send_text($pdo, $from, $textoAuto);
                // Se registra como mensaje de sistema (auto-respuesta), tanto si el
                // envío a la API tuvo éxito como si no (para no reintentarlo en bucle).
                wa_system_message($pdo, $conversacionId, $textoAuto);
                if ($envio['ok']) {
                    wa_touch_conversacion($pdo, $conversacionId, 'out', 'system', $textoAuto);
                }
            }
        }
    }

    // Notificación al agente asignado, o a todos los admins si no hay asignado.
    try {
        $agStmt = $pdo->prepare('SELECT agente_id FROM wa_conversaciones WHERE id = :id');
        $agStmt->execute(['id' => $conversacionId]);
        $agenteId = (int) $agStmt->fetchColumn();
        $mensajeNotif = 'Nuevo mensaje de WhatsApp de ' . ($nombrePerfil !== null && $nombrePerfil !== '' ? $nombrePerfil : $from);
        if ($agenteId > 0) {
            wa_notify($pdo, $agenteId, $mensajeNotif, 'info', 'router.php?view=wa_inbox&contacto_id=' . $contactoId);
        } else {
            wa_notify_admins($pdo, $mensajeNotif, 'info', 'router.php?view=wa_inbox&contacto_id=' . $contactoId);
        }
    } catch (Throwable $e) { /* notificación no crítica */ }
}

/** Procesa una actualización de estado de un mensaje saliente (value.statuses[i]). */
function wa_webhook_procesar_status(PDO $pdo, array $status): void
{
    $waMessageId = (string) ($status['id'] ?? '');
    $estadoRaw = (string) ($status['status'] ?? '');
    if ($waMessageId === '' || $estadoRaw === '') { return; }

    $mapa = ['delivered' => 'delivered', 'read' => 'read', 'failed' => 'failed', 'sent' => 'sent'];
    if (!isset($mapa[$estadoRaw])) { return; } // p.ej. "deleted" u otros no contemplados en el esquema.
    $nuevoEstado = $mapa[$estadoRaw];

    // Deduplicación por tipo 'status_<estado>' (además del wa_message_id).
    try {
        $ins = $pdo->prepare('INSERT INTO wa_webhook_log (wa_message_id, tipo) VALUES (:id, :tipo)');
        $ins->execute(['id' => $waMessageId, 'tipo' => 'status_' . $estadoRaw]);
    } catch (Throwable $e) {
        return; // ya procesado.
    }

    $errorMotivo = null;
    if ($nuevoEstado === 'failed' && isset($status['errors'][0]['title'])) {
        $errorMotivo = (string) $status['errors'][0]['title'];
    }

    try {
        $stmt = $pdo->prepare('UPDATE wa_mensajes SET estado = :estado, error_motivo = :err
            WHERE wa_message_id = :wamid');
        $stmt->execute(['estado' => $nuevoEstado, 'err' => $errorMotivo, 'wamid' => $waMessageId]);
    } catch (Throwable $e) { /* no crítico */ }
}
