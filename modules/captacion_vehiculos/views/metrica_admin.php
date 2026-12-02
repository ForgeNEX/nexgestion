<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Panel de métricas — ámbito ADMINISTRACIÓN
 * (vista `metrica_admin`).
 *
 * Es la pestaña «Administración» del panel de captación, con vista y permiso
 * PROPIOS para que el core pueda concederla o quitarla por grupo desde
 * Configuración → Módulos → permisos (`metrica_admin.ver`), sin tocar el resto
 * del panel: quien no la tenga concedida no ve la pestaña ni puede entrar por
 * URL, y se queda con la de Comercial.
 *
 * Mide la EMPRESA ENTERA: todos los comerciales, el reparto de la carga y las
 * colas que dependen de dirección. No duplica nada: fija el ámbito y delega en
 * la vista del panel, que es quien calcula y pinta.
 *
 * @var PDO $pdo
 * @var array|null $module_action_result
 */
require_once __DIR__ . '/../includes/ui.php';
cv_require('ver');                       // permiso de ESTA vista (metrica_admin.ver)

$_GET['ambito'] = 'admin';
require __DIR__ . '/dashboard.php';
