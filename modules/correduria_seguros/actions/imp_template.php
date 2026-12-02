<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_importacion.importar'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * IMPORTACIÓN · descarga la plantilla CSV de una entidad (cabeceras + ejemplo).
 * Emite el fichero y no devuelve array.
 */
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/mod_importacion.php';

cs_require('importar');

$entities = cs_import_entities();
$entity   = (string)($_GET['entity'] ?? $_POST['entity'] ?? 'clientes');
if (!isset($entities[$entity])) $entity = 'clientes';
$def = $entities[$entity];

$header = array_map(fn($c) => $c['label'], $def['columns']);
$rows   = [$def['sample']];

cs_export_emit('csv', 'plantilla_' . $entity, $header, $rows, ['title' => 'Plantilla ' . $def['label']]);
return;
