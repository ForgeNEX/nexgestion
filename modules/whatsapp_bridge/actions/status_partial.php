<?php
require_once __DIR__ . '/_guard.php';
$guard = whatsapp_bridge_action_bootstrap(__FILE__, ['whatsapp_bridge.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
include __DIR__ . '/../views/status_partial.php';
exit;

