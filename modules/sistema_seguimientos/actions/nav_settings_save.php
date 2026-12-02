<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_config.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

// Catálogo de secciones ocultables (mismo que gpc_section_views)
$catalog = array_keys(gpc_section_views());

// Lo que el usuario marcó como visible
$visible = (array)($_POST['visible'] ?? []);
$visible = array_values(array_intersect($catalog, array_map('strval', $visible)));

// Lo oculto es el resto del catálogo
$hidden = array_values(array_diff($catalog, $visible));

// Nunca ocultar config ni dashboard (por si llegan por error)
$hidden = array_values(array_diff($hidden, ['gpc_config', 'gpc_dashboard']));

gpc_set_setting($pdo, 'nav_hidden_views', implode(',', $hidden));

$_GET['tab'] = 'navigation';
return ['ok' => true, 'message' => 'Visibilidad de secciones actualizada.'];
