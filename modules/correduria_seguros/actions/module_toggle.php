<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** AJUSTES · activar/desactivar submódulos del CRM (registro cs_modules). */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('gestionar');
$slug = strtoupper(trim((string)($_POST['slug'] ?? '')));
if (!isset(cs_crm_modules()[$slug])) return ['ok' => false, 'msg' => 'Módulo desconocido.', 'type' => 'error'];
if ($slug === 'DASHBOARD') return ['ok' => false, 'msg' => 'El panel principal no puede desactivarse.', 'type' => 'error'];

$active = (int)($_POST['is_active'] ?? 1) ? 1 : 0;
$pdo->prepare('UPDATE cs_modules SET is_active = ? WHERE slug = ?')->execute([$active, $slug]);
cs_audit('modulos', 0, $active ? 'activar' : 'desactivar', 'module', null, $slug);
return ['ok' => true, 'msg' => 'Módulo ' . cs_crm_modules()[$slug]['name'] . ($active ? ' activado.' : ' desactivado. Sus paneles de integración mostrarán aviso.')];
