<?php
/**
 * cfg_params_save · Guarda los parámetros del motor de presupuestos/finanzas
 * (hue_settings, grupo 'parametros'): GG%, BI%, indirectos% por defecto, umbral
 * de desviación, IVA por defecto y días de alerta. Estos valores alimentan
 * hue_calc_totales / el wizard de presupuestos AL INSTANTE (se leen de
 * hue_setting_get en cada cálculo, sin caché persistente).
 */

require_once __DIR__ . '/_guard_obras.php';
$__guard = huerta_erp_action_bootstrap(__FILE__, ['hue_config.gestionar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../includes/engine.php';

$campos = [
    // clave setting        => [campo POST, etiqueta, min, max, es_entero]
    'hue_gg_pct_def'         => ['gg_pct', 'Gastos generales %', 0, 100, false],
    'hue_bi_pct_def'         => ['bi_pct', 'Beneficio industrial %', 0, 100, false],
    'hue_indirectos_pct_def' => ['indirectos_pct', 'Costes indirectos %', 0, 100, false],
    'hue_umbral_desviacion'  => ['umbral_desviacion', 'Umbral de desviación %', 0, 100, false],
    'hue_iva_def'            => ['iva_def', 'IVA por defecto %', 0, 100, false],
    'hue_dias_alerta'        => ['dias_alerta', 'Días de alerta', 1, 365, true],
];

$errors = []; $valores = [];
foreach ($campos as $clave => [$post, $label, $min, $max, $entero]) {
    $v = hue_dec($_POST[$post] ?? '');
    if ($v === null) { $errors[$post] = $label . ': indica un número.'; continue; }
    if ($v < $min || $v > $max) { $errors[$post] = $label . ': debe estar entre ' . $min . ' y ' . $max . '.'; continue; }
    $valores[$clave] = $entero ? (string)(int)$v : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
}
if ($errors) return ['errors' => $errors, 'old' => $_POST];

// Interruptor del modo demostracion del portal publico (casilla, no numero):
// con el a 1 el portal deja entrar sin codigo y vuelve a listar los clientes.
// Por defecto 0; el formulario envia siempre un hidden con 0 delante.
$valores['hue_portal_demo'] = (string)($_POST['portal_demo'] ?? '0') === '1' ? '1' : '0';

// Vista de la facturación del CORE a la que enlazan certificaciones, cobros y
// clientes (el módulo no factura). Solo [a-z_]; vacío = 'invoices'.
if (array_key_exists('core_facturacion_vista', $_POST)) {
    $vistaFac = strtolower(trim((string)$_POST['core_facturacion_vista']));
    if ($vistaFac !== '' && !preg_match('/^[a-z_]+$/', $vistaFac)) {
        return ['errors' => ['core_facturacion_vista' => 'Id de vista no válido: solo letras minúsculas y guion bajo.'], 'old' => $_POST];
    }
    $valores['core_facturacion_vista'] = $vistaFac !== '' ? $vistaFac : 'invoices';
}

try {
    foreach ($valores as $clave => $valor) {
        $old = hue_setting_get($clave);
        if ((string)$old !== $valor) {
            hue_setting_set($clave, $valor, $clave === 'hue_portal_demo' ? 'portal' : ($clave === 'core_facturacion_vista' ? 'integracion' : 'parametros'));
            hue_audit('config', 'hue_settings', 0, 'editar', $clave, $old, $valor);
        }
    }
    // Un solo destino de facturación en todo el módulo: se replica en
    // tec_ajustes.facturacion_vista (lo usan la portada y contabilidad).
    if (isset($valores['core_facturacion_vista'])) {
        require_once __DIR__ . '/../includes/tec_lib.php';
        $pdoCfg = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
        if ($pdoCfg instanceof PDO && function_exists('tec_ajuste_set')) {
            try { tec_ajuste_set($pdoCfg, 'facturacion_vista', $valores['core_facturacion_vista']); } catch (Throwable $e) { /* tec_ajustes aún no instalada */ }
        }
    }
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'Error al guardar: ' . $e->getMessage(), 'type' => 'error'];
}

return ['ok' => true, 'msg' => 'Parámetros guardados. El motor de presupuestos ya usa los nuevos valores por defecto.', 'type' => 'success'];
