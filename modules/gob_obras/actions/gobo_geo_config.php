<?php
/**
 * NEX Obras · gob_obras · gobo_geo_config — activa/desactiva las llamadas
 * salientes al geocodificador (ajuste `gob_geocoding_enabled`, activado por
 * defecto). Existe porque hay empresas que no quieren que el CRM haga ninguna
 * petición a un servicio externo: con el ajuste a 0, el botón "Localizar
 * dirección" desaparece del formulario y las coordenadas se escriben a mano
 * (el enlace "ver en mapa" y el mapa embebido siguen funcionando: son enlaces
 * del navegador del usuario, no llamadas del servidor).
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_obras_action_bootstrap(__FILE__, ['gobo_proyecto_form.editar', 'gobo_proyecto_form.crear'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$on = in_array(strtolower(trim((string)($_POST['enabled'] ?? '1'))), ['1', 'on', 'si', 'sí', 'true'], true);

try {
    $old = gob_setting_get('gob_geocoding_enabled', '1');
    gob_setting_set('gob_geocoding_enabled', $on ? '1' : '0', 'geocoding');
    if (function_exists('gob_audit')) {
        gob_audit('obras', 'gob_settings', 0, 'editar', 'gob_geocoding_enabled', (string)$old, $on ? '1' : '0');
    }
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'No se pudo guardar el ajuste: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'enabled' => $on,
        'msg' => $on
            ? 'Geocodificación online activada: el botón "Localizar dirección" consultará OpenStreetMap.'
            : 'Geocodificación online desactivada: no se harán llamadas salientes; las coordenadas se escriben a mano.'];
