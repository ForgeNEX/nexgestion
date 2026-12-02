<?php
/**
 * MOD-02 · CLIENTES — lógica compartida entre vista, export y otros módulos.
 * Convención del CRM: cada módulo define su constructor de filtros y helpers
 * propios en includes/mod_<modulo>.php para que listado y export usen
 * EXACTAMENTE el mismo WHERE.
 */
require_once __DIR__ . '/helpers.php';

/**
 * Filtros del listado de clientes desde GET/POST.
 * Claves: q, tp (tipo), st (estado), ag (agente), pr (provincia),
 * pol (con|sin póliza activa). Devuelve [$where, $params, $chips].
 */
function cs_cli_filters(array $src): array {
    $where = ['c.deleted_at IS NULL']; $params = []; $chips = [];
    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = "(" . cs_sql_name_concat('c.first_name', 'c.last_name') . " LIKE ? OR c.company_name LIKE ? OR c.nif LIKE ? OR c.email LIKE ? OR c.phone_mobile LIKE ?)";
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_client_types()[$tp])) {
        $where[] = 'c.client_type = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_client_types()[$tp]['label']];
    }
    $st = trim((string)($src['st'] ?? ''));
    if (isset(cs_client_statuses()[$st])) {
        $where[] = 'c.status = ?'; $params[] = $st;
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_client_statuses()[$st]['label']];
    }
    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 'c.agent_id = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }
    $pr = trim((string)($src['pr'] ?? ''));
    if ($pr !== '') {
        $where[] = 'c.province = ?'; $params[] = $pr;
        $chips[] = ['k' => 'pr', 'label' => 'Provincia: ' . $pr];
    }
    $pol = trim((string)($src['pol'] ?? ''));
    if ($pol === 'con') {
        $where[] = "EXISTS (SELECT 1 FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa')";
        $chips[] = ['k' => 'pol', 'label' => 'Con póliza activa'];
    } elseif ($pol === 'sin') {
        $where[] = "NOT EXISTS (SELECT 1 FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL AND p.status = 'activa')";
        $chips[] = ['k' => 'pol', 'label' => 'Sin póliza activa'];
    }
    if (cs_role() === 'agente') { $where[] = 'c.agent_id = ?'; $params[] = cs_agent_id(); }
    return [implode(' AND ', $where), $params, $chips];
}
