<?php
/**
 * MOD-06 · SINIESTROS — lógica compartida entre vista, export y acciones.
 * Filtros de listado + inserción de gestiones del timeline.
 */
require_once __DIR__ . '/helpers.php';

/**
 * Filtros del listado de siniestros desde GET/POST.
 * Claves: q, st (estado), pr (prioridad), tp (tipo), ag (agente),
 * cli (cliente), cia (compañía de la póliza), per (perito),
 * fd/fh (fecha incidente), rd/rh (fecha apertura/report).
 * Devuelve [$where, $params, $chips].
 */
function cs_sin_filters(array $src): array {
    $where = ['s.deleted_at IS NULL']; $params = []; $chips = [];

    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(s.claim_number LIKE ? OR s.company_claim_number LIKE ? OR s.client_name_cache LIKE ? OR s.policy_number_cache LIKE ? OR s.description LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $st = trim((string)($src['st'] ?? ''));
    if ($st === 'abiertos') {
        $where[] = "s.status IN ('" . implode("','", cs_claim_open_states()) . "')";
        $chips[] = ['k' => 'st', 'label' => 'Estado: abiertos'];
    } elseif (isset(cs_claim_statuses()[$st])) {
        $where[] = 's.status = ?'; $params[] = $st;
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_claim_statuses()[$st]['label']];
    }
    $pr = trim((string)($src['pr'] ?? ''));
    if (isset(cs_priorities()[$pr])) {
        $where[] = 's.priority = ?'; $params[] = $pr;
        $chips[] = ['k' => 'pr', 'label' => 'Prioridad: ' . cs_priorities()[$pr]['label']];
    }
    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_insurance_types()[$tp])) {
        $where[] = 's.type = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_type_label($tp)];
    }
    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 's.agent_id = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }
    $cli = (int)($src['cli'] ?? 0);
    if ($cli > 0) {
        $where[] = 's.client_id = ?'; $params[] = $cli;
        $c = cs_fetch('cs_clients', $cli, true);
        $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . ($c ? cs_client_name($c) : '#' . $cli)];
    }
    $cia = (int)($src['cia'] ?? 0);
    if ($cia > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM cs_polizas p WHERE p.id = s.policy_id AND p.company_id = ?)';
        $params[] = $cia;
        $co = cs_fetch('cs_companies', $cia, true);
        $chips[] = ['k' => 'cia', 'label' => 'Compañía: ' . ($co ? $co['name'] : '#' . $cia)];
    }
    $per = trim((string)($src['per'] ?? ''));
    if ($per !== '') {
        if ($per === 'con') { $where[] = "s.adjuster_name IS NOT NULL AND s.adjuster_name != ''"; $chips[] = ['k' => 'per', 'label' => 'Con perito']; }
        elseif ($per === 'sin') { $where[] = "(s.adjuster_name IS NULL OR s.adjuster_name = '')"; $chips[] = ['k' => 'per', 'label' => 'Sin perito']; }
        else { $where[] = 's.adjuster_name LIKE ?'; $params[] = '%' . $per . '%'; $chips[] = ['k' => 'per', 'label' => 'Perito: ' . $per]; }
    }
    $fd = trim((string)($src['fd'] ?? ''));
    if ($fd !== '') { $where[] = 'date(s.incident_date) >= ?'; $params[] = $fd; $chips[] = ['k' => 'fd', 'label' => 'Incidente desde ' . cs_date_es($fd)]; }
    $fh = trim((string)($src['fh'] ?? ''));
    if ($fh !== '') { $where[] = 'date(s.incident_date) <= ?'; $params[] = $fh; $chips[] = ['k' => 'fh', 'label' => 'Incidente hasta ' . cs_date_es($fh)]; }
    $rd = trim((string)($src['rd'] ?? ''));
    if ($rd !== '') { $where[] = 'date(s.report_date) >= ?'; $params[] = $rd; $chips[] = ['k' => 'rd', 'label' => 'Apertura desde ' . cs_date_es($rd)]; }
    $rh = trim((string)($src['rh'] ?? ''));
    if ($rh !== '') { $where[] = 'date(s.report_date) <= ?'; $params[] = $rh; $chips[] = ['k' => 'rh', 'label' => 'Apertura hasta ' . cs_date_es($rh)]; }

    if (cs_role() === 'agente') { $where[] = 's.agent_id = ?'; $params[] = cs_agent_id(); }
    return [implode(' AND ', $where), $params, $chips];
}

/** Inserta una gestión en el timeline del siniestro. */
function cs_sin_gestion(int $siniestroId, string $actionType, string $description, ?string $date = null): void {
    if (!isset(cs_gestion_types()[$actionType])) $actionType = 'nota';
    $GLOBALS['pdo']->prepare('INSERT INTO cs_siniestro_gestiones (siniestro_id, user_id, action_type, description, date) VALUES (?,?,?,?,?)')
        ->execute([$siniestroId, (int)($_SESSION['user_id'] ?? 1), $actionType, $description, $date ?: date('Y-m-d')]);
}
