<?php
/**
 * gobc_cfg_params_save · Guarda los parámetros del motor de presupuestos/finanzas
 * (gob_settings, grupo 'parametros'): GG%, BI%, indirectos% por defecto, umbral
 * de desviación, IVA por defecto y días de alerta. Estos valores alimentan
 * gob_calc_totales / el wizard de presupuestos AL INSTANTE (se leen de
 * gob_setting_get en cada cálculo, sin caché persistente).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_base_action_bootstrap(__FILE__, ['gobc_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$campos = [
    // clave setting        => [campo POST, etiqueta, min, max, es_entero]
    'gob_gg_pct_def'         => ['gg_pct', 'Gastos generales %', 0, 100, false],
    'gob_bi_pct_def'         => ['bi_pct', 'Beneficio industrial %', 0, 100, false],
    'gob_indirectos_pct_def' => ['indirectos_pct', 'Costes indirectos %', 0, 100, false],
    'gob_umbral_desviacion'  => ['umbral_desviacion', 'Umbral de desviación %', 0, 100, false],
    'gob_iva_def'            => ['iva_def', 'IVA por defecto %', 0, 100, false],
    'gob_dias_alerta'        => ['dias_alerta', 'Días de alerta', 1, 365, true],
];

$errors = []; $valores = [];
foreach ($campos as $clave => [$post, $label, $min, $max, $entero]) {
    $v = gob_dec($_POST[$post] ?? '');
    if ($v === null) { $errors[$post] = $label . ': indica un número.'; continue; }
    if ($v < $min || $v > $max) { $errors[$post] = $label . ': debe estar entre ' . $min . ' y ' . $max . '.'; continue; }
    $valores[$clave] = $entero ? (string)(int)$v : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
}
if ($errors) return ['ok' => false, 'msg' => 'Revisa los campos marcados: no se ha guardado nada.', 'type' => 'error', 'errors' => $errors, 'old' => $_POST];

try {
    foreach ($valores as $clave => $valor) {
        $old = gob_setting_get($clave);
        if ((string)$old !== $valor) {
            gob_setting_set($clave, $valor, 'parametros');
            gob_audit('config', 'gob_settings', 0, 'editar', $clave, $old, $valor);
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Parámetros guardados. El motor de presupuestos ya usa los nuevos valores por defecto.', 'type' => 'success'];
