<?php
/**
 * cfg_params_save · Guarda los parámetros del motor de presupuestos/finanzas
 * (go_settings, grupo 'parametros'): GG%, BI%, indirectos% por defecto, umbral
 * de desviación, IVA por defecto y días de alerta. Estos valores alimentan
 * go_calc_totales / el wizard de presupuestos AL INSTANTE (se leen de
 * go_setting_get en cada cálculo, sin caché persistente).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../includes/engine.php';

$campos = [
    // clave setting        => [campo POST, etiqueta, min, max, es_entero]
    'go_gg_pct_def'         => ['gg_pct', 'Gastos generales %', 0, 100, false],
    'go_bi_pct_def'         => ['bi_pct', 'Beneficio industrial %', 0, 100, false],
    'go_indirectos_pct_def' => ['indirectos_pct', 'Costes indirectos %', 0, 100, false],
    'go_umbral_desviacion'  => ['umbral_desviacion', 'Umbral de desviación %', 0, 100, false],
    'go_iva_def'            => ['iva_def', 'IVA por defecto %', 0, 100, false],
    'go_dias_alerta'        => ['dias_alerta', 'Días de alerta', 1, 365, true],
];

$errors = []; $valores = [];
foreach ($campos as $clave => [$post, $label, $min, $max, $entero]) {
    $v = go_dec($_POST[$post] ?? '');
    if ($v === null) { $errors[$post] = $label . ': indica un número.'; continue; }
    if ($v < $min || $v > $max) { $errors[$post] = $label . ': debe estar entre ' . $min . ' y ' . $max . '.'; continue; }
    $valores[$clave] = $entero ? (string)(int)$v : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

// Interruptor del modo demostracion del portal publico (casilla, no numero):
// con el a 1 el portal deja entrar sin codigo y vuelve a listar los clientes.
// Por defecto 0; el formulario envia siempre un hidden con 0 delante.
$valores['go_portal_demo'] = (string)($_POST['portal_demo'] ?? '0') === '1' ? '1' : '0';

try {
    foreach ($valores as $clave => $valor) {
        $old = go_setting_get($clave);
        if ((string)$old !== $valor) {
            go_setting_set($clave, $valor, $clave === 'go_portal_demo' ? 'portal' : 'parametros');
            go_audit('config', 'go_settings', 0, 'editar', $clave, $old, $valor);
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Parámetros guardados. El motor de presupuestos ya usa los nuevos valores por defecto.', 'type' => 'success'];
