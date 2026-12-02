<?php
/**
 * MOD-05 · MULTICOTIZACIÓN — lógica compartida entre vista, export y acciones.
 * Convención del CRM: el constructor de filtros vive aquí para que listado y
 * export usen EXACTAMENTE el mismo WHERE.
 */
require_once __DIR__ . '/helpers.php';

/**
 * Filtros del listado de cotizaciones desde GET/POST.
 * Claves: q, st (estado), tp (tipo), ag (agente), cli (cliente),
 * cia (compañía presente en las opciones), fd/fh (rango fecha creación).
 * Devuelve [$where, $params, $chips].
 */
function cs_cot_filters(array $src): array {
    $where = ['q.deleted_at IS NULL']; $params = []; $chips = [];

    $qq = trim((string)($src['q'] ?? ''));
    if ($qq !== '') {
        $where[] = '(q.quote_number LIKE ? OR q.client_name_cache LIKE ? OR q.risk_description LIKE ? OR q.insured_object LIKE ?)';
        $like = '%' . $qq . '%';
        array_push($params, $like, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $qq];
    }
    $st = trim((string)($src['st'] ?? ''));
    if (isset(cs_quote_statuses()[$st])) {
        $where[] = 'q.status = ?'; $params[] = $st;
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_quote_statuses()[$st]['label']];
    }
    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_insurance_types()[$tp])) {
        $where[] = 'q.insurance_type = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_type_label($tp)];
    }
    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 'q.agent_id = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }
    $cli = (int)($src['cli'] ?? 0);
    if ($cli > 0) {
        $where[] = 'q.client_id = ?'; $params[] = $cli;
        $c = cs_fetch('cs_clients', $cli, true);
        $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . ($c ? cs_client_name($c) : '#' . $cli)];
    }
    $cia = (int)($src['cia'] ?? 0);
    if ($cia > 0) {
        $where[] = 'EXISTS (SELECT 1 FROM cs_cotizacion_opciones o WHERE o.cotizacion_id = q.id AND o.company_id = ?)';
        $params[] = $cia;
        $co = cs_fetch('cs_companies', $cia, true);
        $chips[] = ['k' => 'cia', 'label' => 'Compañía: ' . ($co ? $co['name'] : '#' . $cia)];
    }
    $fd = trim((string)($src['fd'] ?? ''));
    if ($fd !== '') { $where[] = 'date(q.created_at) >= ?'; $params[] = $fd; $chips[] = ['k' => 'fd', 'label' => 'Desde ' . cs_date_es($fd)]; }
    $fh = trim((string)($src['fh'] ?? ''));
    if ($fh !== '') { $where[] = 'date(q.created_at) <= ?'; $params[] = $fh; $chips[] = ['k' => 'fh', 'label' => 'Hasta ' . cs_date_es($fh)]; }

    if (cs_role() === 'agente') { $where[] = 'q.agent_id = ?'; $params[] = cs_agent_id(); }
    return [implode(' AND ', $where), $params, $chips];
}

/** Opciones de una cotización ordenadas. */
function cs_cot_options(PDO $pdo, int $quoteId): array {
    $st = $pdo->prepare('SELECT * FROM cs_cotizacion_opciones WHERE cotizacion_id = ? ORDER BY sort_order, id');
    $st->execute([$quoteId]);
    return $st->fetchAll();
}

/** Nombre a mostrar del destinatario de la cotización (cliente o prospecto). */
function cs_cot_target_name(?array $quote): string {
    if (!$quote) return '—';
    if (!empty($quote['client_name_cache'])) return (string)$quote['client_name_cache'];
    if (!empty($quote['prospect_id'])) {
        $p = cs_fetch('cs_prospectos', (int)$quote['prospect_id'], true);
        if ($p) return trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: (string)($p['company_name'] ?? '—');
    }
    return '—';
}
