<?php
/**
 * MOD-17 · TICKETS — lógica compartida entre vista, export y acciones.
 * Constructor de filtros (mismo WHERE en listado y export), estados
 * "abiertos" para KPIs y máquina de transiciones de estado.
 */
require_once __DIR__ . '/helpers.php';

/** Estados de ticket considerados "abiertos" para KPIs e integraciones. */
function cs_tik_open_states(): array {
    return ['abierto', 'en_proceso', 'pendiente_cliente', 'pendiente_compania'];
}

/**
 * Transiciones de estado permitidas (tik_status / tik_bulk las validan):
 * resolver solo desde estados vivos, cerrar solo desde resuelto y
 * reabrir (→ abierto) desde resuelto o cerrado.
 */
function cs_tik_transitions(): array {
    return [
        'abierto'            => ['en_proceso', 'pendiente_cliente', 'pendiente_compania', 'resuelto'],
        'en_proceso'         => ['pendiente_cliente', 'pendiente_compania', 'resuelto'],
        'pendiente_cliente'  => ['en_proceso', 'pendiente_compania', 'resuelto'],
        'pendiente_compania' => ['en_proceso', 'pendiente_cliente', 'resuelto'],
        'resuelto'           => ['cerrado', 'abierto'],
        'cerrado'            => ['abierto'],
    ];
}

/**
 * Filtros del listado de tickets desde GET/POST.
 * Claves: q, st (estado | abiertos | pendientes), cat (categoría),
 * pr (prioridad), ori (origen), ag (agente | 'sin' = sin asignar),
 * cli (cliente), pol (póliza), sin (siniestro).
 * Devuelve [$where, $params, $chips]. Alias de tabla: t.
 */
function cs_tik_filters(array $src): array {
    $where = ['1=1']; $params = []; $chips = [];

    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(t.ticket_number LIKE ? OR t.title LIKE ? OR t.client_name_cache LIKE ? OR t.description LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $st = trim((string)($src['st'] ?? ''));
    if ($st === 'abiertos') {
        $where[] = "t.status IN ('" . implode("','", cs_tik_open_states()) . "')";
        $chips[] = ['k' => 'st', 'label' => 'Estado: abiertos'];
    } elseif ($st === 'pendientes') {
        $where[] = "t.status IN ('pendiente_cliente','pendiente_compania')";
        $chips[] = ['k' => 'st', 'label' => 'Estado: pendientes cliente/compañía'];
    } elseif (isset(cs_ticket_statuses()[$st])) {
        $where[] = 't.status = ?'; $params[] = $st;
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_ticket_statuses()[$st]['label']];
    }
    $cat = trim((string)($src['cat'] ?? ''));
    if (isset(cs_ticket_categories()[$cat])) {
        $where[] = 't.category = ?'; $params[] = $cat;
        $chips[] = ['k' => 'cat', 'label' => 'Categoría: ' . cs_ticket_categories()[$cat]];
    }
    $pr = trim((string)($src['pr'] ?? ''));
    if (isset(cs_priorities()[$pr])) {
        $where[] = 't.priority = ?'; $params[] = $pr;
        $chips[] = ['k' => 'pr', 'label' => 'Prioridad: ' . cs_priorities()[$pr]['label']];
    }
    $ori = trim((string)($src['ori'] ?? ''));
    if (isset(cs_ticket_origins()[$ori])) {
        $where[] = 't.origin = ?'; $params[] = $ori;
        $chips[] = ['k' => 'ori', 'label' => 'Origen: ' . cs_ticket_origins()[$ori]];
    }
    $ag = trim((string)($src['ag'] ?? ''));
    if ($ag === 'sin') {
        $where[] = 't.agent_id IS NULL';
        $chips[] = ['k' => 'ag', 'label' => 'Sin asignar'];
    } elseif ((int)$ag > 0) {
        $where[] = 't.agent_id = ?'; $params[] = (int)$ag;
        $a = cs_fetch('cs_agents', (int)$ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . (int)$ag)];
    }
    $cli = (int)($src['cli'] ?? 0);
    if ($cli > 0) {
        $where[] = 't.client_id = ?'; $params[] = $cli;
        $c = cs_fetch('cs_clients', $cli, true);
        $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . ($c ? cs_client_name($c) : '#' . $cli)];
    }
    $pol = (int)($src['pol'] ?? 0);
    if ($pol > 0) {
        $where[] = 't.policy_id = ?'; $params[] = $pol;
        $p = cs_fetch('cs_polizas', $pol, true);
        $chips[] = ['k' => 'pol', 'label' => 'Póliza: ' . ($p ? $p['policy_number'] : '#' . $pol)];
    }
    $sin = (int)($src['sin'] ?? 0);
    if ($sin > 0) {
        $where[] = 't.siniestro_id = ?'; $params[] = $sin;
        $sx = cs_fetch('cs_siniestros', $sin, true);
        $chips[] = ['k' => 'sin', 'label' => 'Siniestro: ' . ($sx ? $sx['claim_number'] : '#' . $sin)];
    }

    if (cs_role() === 'agente') { $where[] = 't.agent_id = ?'; $params[] = cs_agent_id(); }
    return [implode(' AND ', $where), $params, $chips];
}
