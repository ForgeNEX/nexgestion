<?php
/**
 * FLOTA · Acción config_save — datos de empresa para PDF y exportaciones.
 * Guarda las 3 claves fl_empresa_nombre · fl_empresa_direccion ·
 * fl_empresa_logo_url en `fl_settings` (almacén del módulo) y, en modo best
 * effort, también en `core_settings`.
 *
 * fl_setting_set() devuelve true solo si el valor se relee igual, así que aquí
 * se informa del fallo REAL: antes se respondía «Guardado correctamente» aunque
 * la escritura hubiera fallado en silencio (falso positivo visto en producción).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$fallidas = [];
foreach (['fl_empresa_nombre', 'fl_empresa_direccion', 'fl_empresa_logo_url'] as $k) {
    if (!fl_setting_set($k, trim((string)($_POST[$k] ?? '')))) $fallidas[] = $k;
}

if ($fallidas) {
    return fl_action_respond([
        'ok'   => false,
        'type' => 'error',
        'msg'  => 'No se pudieron guardar los datos de empresa (' . implode(', ', $fallidas)
                . '): la tabla de ajustes no aceptó la escritura.',
    ]);
}

return fl_action_respond(['ok' => true, 'msg' => 'Datos de empresa guardados.']);
