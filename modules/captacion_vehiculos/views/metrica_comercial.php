<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Panel de métricas — ámbito COMERCIAL
 * (vista `metrica_comercial`).
 *
 * Es la pestaña «Comercial» del panel de captación, con vista y permiso PROPIOS
 * (`metrica_comercial.ver`) para poder concederla por grupo desde el core.
 *
 * Mide a UNA sola persona y nunca mezcla comerciales: quien no tenga además el
 * permiso de administración (`metrica_admin.ver`) solo puede verse a SÍ MISMO
 * —el selector de comercial no se le pinta y el parámetro `com` de la URL se
 * ignora—, así que sus métricas no se cruzan con las de sus compañeros.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
cv_require('ver');                       // permiso de ESTA vista (metrica_comercial.ver)

$_GET['ambito'] = 'comercial';
require __DIR__ . '/dashboard.php';
