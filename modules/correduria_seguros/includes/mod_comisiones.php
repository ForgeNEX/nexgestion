<?php
/**
 * MOD-07 · COMISIONES — lógica compartida entre vista, liquidación y export.
 * El servicio de cálculo es cs_commission_calculate() (helpers.php); aquí solo
 * viven el constructor de filtros y helpers de presentación.
 */
require_once __DIR__ . '/helpers.php';

/**
 * Filtros del listado de comisiones desde GET/POST (alias c = cs_comisiones).
 * Claves: sub (pendientes|pagadas|todas), q, ag (agente), cia (compañía),
 * tp (tipo seguro), pm (YYYY-MM), st (estado). Devuelve [$where,$params,$chips].
 */
function cs_com_filters(array $src): array {
    $where = ['1=1']; $params = []; $chips = [];

    $sub = (string)($src['sub'] ?? 'pendientes');
    if ($sub === 'pendientes')    { $where[] = "c.status = 'pendiente'"; }
    elseif ($sub === 'pagadas')   { $where[] = "c.status = 'pagada'"; }
    // 'todas' → sin restricción de sub-pestaña

    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(c.client_name_cache LIKE ? OR c.policy_number_cache LIKE ? OR c.agent_name_cache LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 'c.agent_id = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }
    $cia = (int)($src['cia'] ?? 0);
    if ($cia > 0) {
        $where[] = 'c.company_id = ?'; $params[] = $cia;
        $cc = cs_fetch('cs_companies', $cia, true);
        $chips[] = ['k' => 'cia', 'label' => 'Compañía: ' . ($cc['name'] ?? '#' . $cia)];
    }
    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_insurance_types()[$tp])) {
        $where[] = 'c.insurance_type = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_type_label($tp)];
    }
    $pm = trim((string)($src['pm'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}$/', $pm)) {
        [$y, $m] = array_map('intval', explode('-', $pm));
        $where[] = 'c.period_year = ? AND c.period_month = ?';
        $params[] = $y; $params[] = $m;
        $chips[] = ['k' => 'pm', 'label' => 'Periodo: ' . sprintf('%02d/%04d', $m, $y)];
    }
    $st = trim((string)($src['st'] ?? ''));
    if (isset(cs_commission_statuses()[$st])) {
        $where[] = 'c.status = ?'; $params[] = $st;
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_commission_statuses()[$st]['label']];
    }
    // Ámbito por rol: el agente solo ve sus propias comisiones
    if (cs_role() === 'agente') { $where[] = 'c.agent_id = ?'; $params[] = cs_agent_id(); }

    return [implode(' AND ', $where), $params, $chips];
}

/** Descripción humana de una estructura de comisión (fila cs_commission_structures). */
function cs_com_structure_desc(array $r): string {
    if ($r['structure_type'] === 'porcentaje') return cs_pct($r['rate']);
    if ($r['structure_type'] === 'fijo')       return cs_money($r['rate']);
    $tiers = json_decode((string)$r['tiers'], true) ?: [];
    $parts = [];
    foreach ($tiers as $t) {
        $min = cs_money($t['min_premium'] ?? 0, '€');
        $max = ($t['max_premium'] !== null && $t['max_premium'] !== '') ? cs_money($t['max_premium'], '€') : '∞';
        $parts[] = $min . '–' . $max . ': ' . cs_pct($t['rate'] ?? 0, 1);
    }
    return $parts ? implode(' · ', $parts) : 'Escalonado (sin tramos)';
}

/** Comisiones pendientes de un agente en un periodo YYYY-MM (para liquidación). */
function cs_com_liquidacion_rows(PDO $pdo, int $agentId, string $pm): array {
    if (!preg_match('/^\d{4}-\d{2}$/', $pm)) $pm = date('Y-m');
    [$y, $m] = array_map('intval', explode('-', $pm));
    $st = $pdo->prepare("SELECT c.* FROM cs_comisiones c
                          WHERE c.agent_id = ? AND c.period_year = ? AND c.period_month = ? AND c.status = 'pendiente'
                          ORDER BY c.company_name_cache, c.policy_number_cache");
    $st->execute([$agentId, $y, $m]);
    return $st->fetchAll();
}
