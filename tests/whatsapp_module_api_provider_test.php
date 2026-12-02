<?php
declare(strict_types=1);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE clients (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE prospects (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, nombre TEXT)');
$pdo->exec('CREATE TABLE wa_agentes (usuario_id INTEGER PRIMARY KEY, rol TEXT, ve_todas INTEGER, activo INTEGER)');
$pdo->exec('CREATE TABLE wa_contactos (id INTEGER PRIMARY KEY, telefono TEXT, nombre TEXT, nombre_perfil_wa TEXT, cliente_id INTEGER, prospecto_id INTEGER, no_contactar INTEGER, agente_habitual_id INTEGER, primera_vez TEXT, ultima_vez TEXT, num_conversaciones INTEGER, creado_en TEXT)');
$pdo->exec('CREATE TABLE wa_conversaciones (id INTEGER PRIMARY KEY, contacto_id INTEGER, estado TEXT, agente_id INTEGER, archivada INTEGER, silenciada INTEGER, no_leidos INTEGER, ultimo_mensaje_en TEXT, ultimo_mensaje_preview TEXT, ultimo_mensaje_direccion TEXT, ventana_24h_expira TEXT, primer_mensaje_en TEXT, primera_respuesta_en TEXT, resuelta_en TEXT, reabierta_veces INTEGER, resumen_ia TEXT, intencion_ia TEXT, sentimiento_ia TEXT, urgente INTEGER, creado_en TEXT)');
$pdo->exec('CREATE TABLE wa_mensajes (id INTEGER PRIMARY KEY, conversacion_id INTEGER, direccion TEXT, tipo TEXT, contenido TEXT, adjunto_nombre TEXT, estado TEXT, error_motivo TEXT, agente_id INTEGER, creado_en TEXT)');
$pdo->exec('CREATE TABLE wa_conversacion_etiquetas (conversacion_id INTEGER, etiqueta_id INTEGER)');
$pdo->exec('CREATE TABLE wa_etiquetas (id INTEGER PRIMARY KEY, nombre TEXT, color TEXT)');
$pdo->exec("INSERT INTO wa_contactos (id, telefono, nombre, no_contactar, num_conversaciones, ultima_vez) VALUES (1, '+34600000000', 'Ana', 0, 1, '2026-09-12 10:00:00')");
$pdo->exec("INSERT INTO wa_agentes (usuario_id, rol, ve_todas, activo) VALUES (1, 'admin', 1, 1)");
$pdo->exec("INSERT INTO wa_conversaciones (id, contacto_id, estado, archivada, ultimo_mensaje_en, ultimo_mensaje_preview, urgente) VALUES (7, 1, 'abierta', 0, '2026-09-12 10:00:00', 'Necesito ayuda', 0)");
$pdo->exec("INSERT INTO wa_mensajes (id, conversacion_id, direccion, tipo, contenido, estado, creado_en) VALUES (4, 7, 'in', 'text', 'Necesito ayuda', 'read', '2026-09-12 10:00:00')");

$provider = require dirname(__DIR__) . '/modules/whatsapp_cloud/api/provider.php';
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$anonymous = $provider(['operation' => 'list_conversations', 'payload' => []]);
$assert(($anonymous['status'] ?? 0) === 403, 'WhatsApp rechaza API keys sin usuario asociado.');

$context = ['principal' => ['user_id' => 1]];
$list = $provider($context + ['operation' => 'list_conversations', 'payload' => ['limit' => 10]]);
$assert(($list['data']['items'][0]['id'] ?? null) === 7, 'La operación lista conversaciones normalizadas.');
$assert(($list['data']['items'][0]['canonical_url'] ?? '') === '/api/v1/agent/modules/whatsapp/operations/read_conversation?id=7', 'La conversación apunta a la operación canónica.');

$detail = $provider($context + ['operation' => 'read_conversation', 'payload' => ['id' => 7]]);
$assert(($detail['data']['item']['mensajes'][0]['contenido'] ?? '') === 'Necesito ayuda', 'El detalle reutiliza el adaptador de mensajes visible.');

$contact = $provider($context + ['operation' => 'read_contact', 'payload' => ['id' => 1]]);
$assert(($contact['data']['item']['id'] ?? null) === 1, 'La operación lee el contacto declarado.');

$blocked = $provider($context + ['operation' => 'send_text', 'payload' => ['conversation_id' => 7, 'text' => 'No debe salir']]);
$assert(($blocked['ok'] ?? true) === false && str_contains((string) ($blocked['error'] ?? ''), 'ventana de 24h'), 'No se envía texto con la ventana cerrada.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM wa_mensajes')->fetchColumn() === 1, 'Una ventana cerrada no persiste intento ni contacta Meta.');

$pdo->exec("INSERT INTO wa_contactos (id, telefono, nombre, no_contactar, num_conversaciones, ultima_vez) VALUES (2, '+34600000001', 'Bloqueado', 1, 1, '2026-09-12 10:00:00')");
$pdo->exec("INSERT INTO wa_conversaciones (id, contacto_id, estado, archivada, ultimo_mensaje_en, ultimo_mensaje_preview, urgente, ventana_24h_expira) VALUES (8, 2, 'abierta', 0, '2026-09-12 10:00:00', 'No contactar', 0, '2099-01-01 00:00:00')");
$optOut = $provider($context + ['operation' => 'send_text', 'payload' => ['conversation_id' => 8, 'text' => 'No debe salir']]);
$assert(($optOut['ok'] ?? true) === false && str_contains((string) ($optOut['error'] ?? ''), 'no ser contactado'), 'No se envía texto a un contacto con opt-out.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM wa_mensajes')->fetchColumn() === 1, 'Un opt-out no persiste intento ni contacta Meta.');

echo "whatsapp_module_api_provider_test: OK\n";
