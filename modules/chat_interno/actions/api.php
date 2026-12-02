<?php
require_once __DIR__ . '/_guard.php';
$guard = chat_interno_action_bootstrap(__FILE__, ['chat_interno_hub.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
// Proxy action para API del chat bajo el mismo permiso del hub.
// Permite evitar bloqueos de permiso en view separada (chat_interno_api).
require __DIR__ . '/../views/api.php';
