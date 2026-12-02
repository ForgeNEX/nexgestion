<?php
/**
 * PROYECTOS · actions/config_save.php — Guarda los ajustes del módulo
 * (pj_settings): umbrales de carga, capacidad semanal, días de aviso de hito,
 * horas/día efectivas del estimador, temperatura IA y datos de marca para los
 * PDFs (pj_brand_name / pj_brand_logo). Valida rangos sanos, persiste con
 * pj_setting_set, audita y devuelve flash success. La vista se re-renderiza con
 * el toast (form HTMX hx-post → #main-content). Devuelve el array — NUNCA echo.
 */
require_once __DIR__ . '/_guard.php';
$__boot = proyectos_action_bootstrap(__FILE__, ['proyectos_config.gestionar'], ['POST']);
if (!$__boot['ok']) {
    return ['ok' => false, 'type' => 'error', 'msg' => (string)($__boot['error'] ?? 'Acceso denegado.')];
}
require_once __DIR__ . '/../includes/helpers.php';
$pdo = $GLOBALS['pdo'];

// Definición de los ajustes numéricos: clave => [min, max, decimales].
$numericos = [
    'umbral_carga_pct'        => [100, 400, 0],
    'umbral_carga_alto_pct'   => [100, 400, 0],
    'capacidad_semanal_horas' => [1, 80, 1],
    'dias_aviso_hito'         => [0, 90, 0],
    'horas_dia_efectivas'     => [1, 24, 1],
    'ia_temperatura'          => [0, 2, 2],
];

$errors = [];
$valores = [];
foreach ($numericos as $clave => [$min, $max, $dec]) {
    if (!array_key_exists($clave, $_POST)) continue; // no enviado: no se toca
    $raw = trim((string)$_POST[$clave]);
    if ($raw === '') { $errors[$clave] = 'Este valor es obligatorio.'; continue; }
    $norm = str_replace(',', '.', $raw);
    if (!is_numeric($norm)) { $errors[$clave] = 'Introduce un número válido.'; continue; }
    $num = (float)$norm;
    if ($num < $min || $num > $max) {
        $errors[$clave] = 'Debe estar entre ' . $min . ' y ' . $max . '.';
        continue;
    }
    $valores[$clave] = $dec === 0 ? (string)(int)round($num) : rtrim(rtrim(number_format($num, $dec, '.', ''), '0'), '.');
    if ($valores[$clave] === '') $valores[$clave] = '0';
}

// Coherencia: el umbral rojo (sobrecarga) debe ser >= al ámbar (carga alta).
if (isset($valores['umbral_carga_pct'], $valores['umbral_carga_alto_pct'])
    && (float)$valores['umbral_carga_pct'] < (float)$valores['umbral_carga_alto_pct']) {
    $errors['umbral_carga_pct'] = 'El umbral de sobrecarga (rojo) debe ser mayor o igual al de carga alta (ámbar).';
}

// Datos de marca (strings).
$brand = [];
if (array_key_exists('pj_brand_name', $_POST)) {
    $v = trim((string)$_POST['pj_brand_name']);
    if (mb_strlen($v) > 150) $v = mb_substr($v, 0, 150);
    $brand['pj_brand_name'] = $v;
}
if (array_key_exists('pj_brand_logo', $_POST)) {
    $v = trim((string)$_POST['pj_brand_logo']);
    if ($v !== '' && !preg_match('#^(https?://|/)#i', $v)) {
        $errors['pj_brand_logo'] = 'Indica una URL válida (http(s)://… o ruta absoluta /…).';
    } elseif (mb_strlen($v) > 500) {
        $errors['pj_brand_logo'] = 'La URL del logo es demasiado larga.';
    } else {
        $brand['pj_brand_logo'] = $v;
    }
}

if ($errors) {
    return ['ok' => false, 'type' => 'error', 'errors' => $errors, 'old' => $_POST,
            'msg' => 'Revisa los ajustes: ' . implode(' ', $errors)];
}

try {
    foreach ($valores as $clave => $val) { pj_setting_set($clave, $val); }
    foreach ($brand as $clave => $val)   { pj_setting_set($clave, $val); }
    pj_audit(null, 'pj_settings', 0, 'editar', 'config', null,
        implode(', ', array_map(fn($k, $v) => $k . '=' . $v, array_keys($valores + $brand), array_values($valores + $brand))));
} catch (Throwable $e) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Error al guardar los ajustes: ' . $e->getMessage()];
}

return ['ok' => true, 'type' => 'success', 'msg' => 'Configuración guardada.'];
