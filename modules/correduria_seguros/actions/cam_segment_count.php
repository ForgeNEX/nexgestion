<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_campanas.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CAMPAÑAS · contador EN VIVO de destinatarios (paso 2 del editor).
 * POST/GET: type (canal), segment_type + campos condicionales del segmento
 * (types[], from/to, companies[], agents[], statuses[], client_ids[]).
 * Devuelve {ok, count, sample:[hasta 3 nombres], desc} — usa EXACTAMENTE el
 * mismo resolutor que cam_save/cam_send (cs_cam_resolve_segment).
 */
require_once __DIR__ . '/../includes/mod_campanas.php';

cs_require('ver');
$src = $_POST + $_GET;

$segType = (string)($src['segment_type'] ?? 'todos');
if (!isset(cs_segment_types()[$segType])) $segType = 'todos';

$filters = [];
switch ($segType) {
    case 'por_tipo_poliza':
        $filters['types'] = array_values(array_intersect((array)($src['types'] ?? []), array_keys(cs_insurance_types())));
        break;
    case 'por_vencimiento':
        $filters['from'] = trim((string)($src['from'] ?? '')) ?: date('Y-m-d');
        $filters['to']   = trim((string)($src['to'] ?? ''))   ?: date('Y-m-d', strtotime('+60 days'));
        break;
    case 'por_compania':
        $filters['companies'] = array_values(array_filter(array_map('intval', (array)($src['companies'] ?? []))));
        break;
    case 'por_agente':
        $filters['agents'] = array_values(array_filter(array_map('intval', (array)($src['agents'] ?? []))));
        break;
    case 'por_estado_cliente':
        $filters['statuses'] = array_values(array_intersect((array)($src['statuses'] ?? []), array_keys(cs_client_statuses())));
        break;
    case 'manual':
        $filters['client_ids'] = array_values(array_filter(array_map('intval', (array)($src['client_ids'] ?? []))));
        break;
}

$requireEmail = ((string)($src['type'] ?? 'email')) === 'email';
$rows = cs_cam_resolve_segment($pdo, $segType, $filters, $requireEmail);

return ['ok' => true, 'count' => count($rows),
        'sample' => array_slice(array_column($rows, 'name'), 0, 3),
        'desc' => cs_cam_segment_desc($segType, $filters)];
