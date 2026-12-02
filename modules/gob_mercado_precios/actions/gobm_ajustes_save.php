<?php
/**
 * NEX Obras · gob_mercado_precios · Guarda los ajustes de búsqueda del módulo
 * (proveedor, clave de API, nº de resultados, tiempo de espera, uso de IA).
 * Se guardan en gob_settings con prefijo gobm_.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_mercado_precios_action_bootstrap(__FILE__, ['gobm_fuentes.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$prov = (string)($_POST['proveedor'] ?? 'duckduckgo');
if (!isset(gobm_proveedores()[$prov])) $prov = 'duckduckgo';

$max     = max(3, min(25, (int)($_POST['max_resultados'] ?? 10)));
$timeout = max(5, min(60, (int)($_POST['timeout'] ?? 20)));
$usarIa  = !empty($_POST['usar_ia']) ? 1 : 0;
$prov_def = trim((string)($_POST['provincia_def'] ?? ''));

// La clave solo se sobrescribe si escriben una nueva (el formulario la muestra
// enmascarada; enviar el placeholder vacío no debe borrar la guardada).
$key = trim((string)($_POST['api_key'] ?? ''));

try {
    gob_setting_set('gobm_proveedor', $prov, 'mercado_precios');
    gob_setting_set('gobm_max_resultados', (string)$max, 'mercado_precios');
    gob_setting_set('gobm_timeout', (string)$timeout, 'mercado_precios');
    gob_setting_set('gobm_usar_ia', (string)$usarIa, 'mercado_precios');
    gob_setting_set('gobm_provincia_def', $prov_def, 'mercado_precios');
    if ($key !== '') {
        gob_setting_set('gobm_api_key', $key, 'mercado_precios');
    } elseif (!empty($_POST['borrar_key'])) {
        gob_setting_set('gobm_api_key', '', 'mercado_precios');
    }
    gob_audit('mercado_precios', 'gob_settings', 0, 'ajustes', 'proveedor', null, $prov);
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudieron guardar los ajustes: ' . $e->getMessage(), 'type' => 'error'];
}

$aviso = '';
if (gobm_proveedores()[$prov]['necesita_clave'] && trim((string)gob_setting_get('gobm_api_key', '')) === '') {
    $aviso = ' OJO: ese proveedor necesita clave de API y no hay ninguna guardada, así que las búsquedas fallarán.';
}
if (!$usarIa) {
    $aviso .= ' La extracción con IA queda desactivada: se usará el extractor automático, menos preciso.';
}

return ['ok' => true, 'type' => $aviso !== '' ? 'warning' : 'success',
        'msg' => 'Ajustes de búsqueda guardados (' . gobm_proveedores()[$prov]['label'] . ', ' . $max . ' resultados, ' . $timeout . ' s).' . $aviso];
