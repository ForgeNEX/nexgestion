<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** AJUSTES · guardar ajustes del sistema (settings[clave]=valor) + rol demo. */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
$settings = (array)($_POST['settings'] ?? []);
foreach ($settings as $key => $value) {
    if (!preg_match('/^[a-z0-9_]+$/', (string)$key)) continue;
    cs_setting_set((string)$key, (string)$value);
}
// Rol de demostración (matriz de permisos)
if (isset($_POST['demo_role']) && in_array($_POST['demo_role'], ['admin', 'agente', 'lectura'], true)) {
    $_SESSION['cs_role'] = (string)$_POST['demo_role'];
}
if (isset($_POST['demo_agent_id'])) {
    $_SESSION['cs_agent_id'] = max(1, (int)$_POST['demo_agent_id']);
}
return ['ok' => true, 'msg' => 'Ajustes guardados correctamente.'];
