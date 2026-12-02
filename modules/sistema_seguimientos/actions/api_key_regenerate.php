<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';
$key = 'gpc_' . bin2hex(random_bytes(24));
gpc_set_setting($pdo, 'api_key', $key);
$_GET['tab'] = 'general';
return ['ok' => true, 'message' => 'Nueva API key generada. Cópiala desde la pestaña General.'];
