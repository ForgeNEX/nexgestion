<?php
/**
 * GOOGLE BUSINESS · Acción ia_config_save — guarda la tarjeta IA (Sección 8)
 * de la configuración: proveedor (gb_ia_proveedor, catálogo gb_ai_proveedores()
 * + modo 'off'), claves API por proveedor (gb_ia_key_<prov>, SOLO se
 * sobreescriben si el campo llega relleno) y modelo por tarea
 * (gb_ia_model_<tarea>, validado contra los modelos del proveedor elegido).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai.php';

$provs = gb_ai_proveedores();
$prov  = trim((string)($_POST['proveedor'] ?? ''));
if ($prov !== 'off' && !isset($provs[$prov])) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
                              'errors' => ['proveedor' => 'Elige un proveedor del catálogo (o el modo sin IA).'],
                              'msg' => 'Proveedor de IA no válido.']);
}

gb_setting_set('gb_ia_proveedor', $prov);

// Claves API: solo pisar la guardada si el campo viene relleno (input password
// vacío = mantener la clave existente).
$clavesGuardadas = 0;
foreach ($provs as $pk => $pd) {
    if (empty($pd['necesita_key'])) continue;
    $k = trim((string)($_POST['key_' . $pk] ?? ''));
    if ($k !== '') {
        gb_setting_set('gb_ia_key_' . $pk, $k);
        $clavesGuardadas++;
    }
}

// Modelo por tarea: validar contra los modelos del proveedor elegido; si el
// valor recibido no pertenece al proveedor (cambio de proveedor a mitad),
// caer al primer modelo del catálogo para no dejar un modelo huérfano.
if ($prov !== 'off') {
    $modelos = $provs[$prov]['modelos'] ?? [];
    foreach (array_keys(gb_ai_tareas()) as $tarea) {
        $m = trim((string)($_POST['model_' . $tarea] ?? ''));
        if ($m === '' || !in_array($m, $modelos, true)) $m = $modelos[0] ?? '';
        if ($m !== '') gb_setting_set('gb_ia_model_' . $tarea, $m);
    }
}

$labelProv = $prov === 'off' ? 'Sin IA (funciones IA desactivadas)' : (string)($provs[$prov]['label'] ?? $prov);
$msg = 'Configuración de IA guardada · proveedor: ' . $labelProv
     . ($clavesGuardadas ? ' · ' . $clavesGuardadas . ' clave' . ($clavesGuardadas === 1 ? '' : 's') . ' actualizada' . ($clavesGuardadas === 1 ? '' : 's') : '');
return gb_action_respond(['ok' => true, 'type' => 'success', 'msg' => $msg, 'proveedor' => $prov]);
