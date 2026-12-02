<?php
/**
 * GOOGLE BUSINESS · Acción config_save — guarda las tarjetas "Radar por
 * defecto" (valores por defecto para fichas nuevas: gb_radar_default_*) y
 * "Empresa / marca" (gb_empresa_nombre, gb_empresa_logo_url para informes)
 * de la vista de configuración. El campo hidden `bloque` indica qué tarjeta
 * se está guardando (radar | empresa).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$bloque = trim((string)($_POST['bloque'] ?? ''));

if ($bloque === 'radar') {
    $errors = [];
    $frecuencia = trim((string)($_POST['frecuencia'] ?? 'semanal'));
    if (!in_array($frecuencia, ['diaria', 'semanal', 'manual'], true)) {
        $errors['frecuencia'] = 'Frecuencia no válida (diaria, semanal o manual).';
    }
    $radio = gb_dec($_POST['radio_km'] ?? '');
    if ($radio === null || $radio <= 0 || $radio > 100) {
        $errors['radio_km'] = 'Indica un radio en km entre 0,5 y 100.';
    }
    $max = (int)($_POST['max_competidores'] ?? 0);
    if ($max < 1 || $max > 25) {
        $errors['max_competidores'] = 'Indica un máximo de competidores entre 1 y 25.';
    }
    if ($errors) {
        return gb_action_respond(['ok' => false, 'type' => 'error', 'errors' => $errors, 'old' => $_POST,
                                  'msg' => 'Revisa los campos marcados del radar por defecto.']);
    }
    gb_setting_set('gb_radar_default_frecuencia', $frecuencia);
    gb_setting_set('gb_radar_default_radio', (string)$radio);
    gb_setting_set('gb_radar_default_max_competidores', (string)$max);
    return gb_action_respond(['ok' => true, 'type' => 'success',
                              'msg' => 'Valores por defecto del radar guardados (se aplicarán a las fichas nuevas).']);
}

if ($bloque === 'empresa') {
    $errors = [];
    $nombre = trim((string)($_POST['empresa_nombre'] ?? ''));
    if (function_exists('mb_strlen') ? mb_strlen($nombre) > 120 : strlen($nombre) > 120) {
        $errors['empresa_nombre'] = 'Máximo 120 caracteres.';
    }
    $logo = trim((string)($_POST['empresa_logo_url'] ?? ''));
    if ($logo !== '' && !preg_match('#^(https?://|/|storage/)#i', $logo)) {
        $errors['empresa_logo_url'] = 'Debe ser una URL (https://…) o una ruta del servidor.';
    }
    if ($errors) {
        return gb_action_respond(['ok' => false, 'type' => 'error', 'errors' => $errors, 'old' => $_POST,
                                  'msg' => 'Revisa los campos marcados de empresa/marca.']);
    }
    gb_setting_set('gb_empresa_nombre', $nombre);
    gb_setting_set('gb_empresa_logo_url', $logo);
    // gb_pdf_shell (export.php) lee históricamente la clave gb_empresa_logb_url:
    // se espeja para que el logo aparezca también en los PDF sin tocar export.php.
    gb_setting_set('gb_empresa_logb_url', $logo);
    return gb_action_respond(['ok' => true, 'type' => 'success', 'msg' => 'Datos de empresa/marca guardados.']);
}

return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Bloque de configuración desconocido.']);
