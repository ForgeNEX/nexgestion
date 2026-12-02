<?php
/**
 * MOD-04 · RENOVACIONES — lógica compartida entre listado, export y acciones.
 */
require_once __DIR__ . '/helpers.php';

/** Estados "vivos" de una gestión de renovación. */
function cs_ren_alive_states(): array {
    return ['pendiente', 'contactado', 'en_negociacion'];
}

/** Pestañas del semáforo: clave → [label, icono/emoji]. */
function cs_ren_semaforo(): array {
    return [
        'todas'      => ['label' => 'Todas las vivas'],
        'urgente'    => ['label' => '🔴 Urgente (<7 días)'],
        'proximas'   => ['label' => '🟡 Próximas (7–30 días)'],
        'plazo'      => ['label' => '🟢 En plazo (30–90 días)'],
        'renovadas'  => ['label' => '✅ Renovadas'],
        'canceladas' => ['label' => '❌ Canceladas'],
    ];
}

/**
 * Filtros del listado desde GET/POST.
 * Claves: q, sem (pestaña semáforo), st (estado explícito), ag (agent_id),
 * cia (company_id → se resuelve por nombre cacheado), tp (tipo),
 * fd/fh (vencimiento desde/hasta). Devuelve [$where, $params, $chips].
 */
function cs_ren_filters(array $src): array {
    $where = ['1=1']; $params = []; $chips = [];
    $alive = "'" . implode("','", cs_ren_alive_states()) . "'";
    $today = date('Y-m-d');

    $sem = (string)($src['sem'] ?? 'todas');
    if (!isset(cs_ren_semaforo()[$sem])) $sem = 'todas';
    switch ($sem) {
        case 'urgente':
            $where[] = "r.status IN ({$alive}) AND date(r.expiry_date) < date('{$today}', '+7 days')";
            break;
        case 'proximas':
            $where[] = "r.status IN ({$alive}) AND date(r.expiry_date) >= date('{$today}', '+7 days') AND date(r.expiry_date) <= date('{$today}', '+30 days')";
            break;
        case 'plazo':
            $where[] = "r.status IN ({$alive}) AND date(r.expiry_date) > date('{$today}', '+30 days') AND date(r.expiry_date) <= date('{$today}', '+90 days')";
            break;
        case 'renovadas':
            $where[] = "r.status = 'renovado'";
            break;
        case 'canceladas':
            $where[] = "r.status IN ('cancelado','no_renovado')";
            break;
        default: // todas las vivas
            $where[] = "r.status IN ({$alive})";
    }

    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(r.client_name_cache LIKE ? OR r.policy_number_cache LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }

    $st = trim((string)($src['st'] ?? ''));
    if (isset(cs_renewal_statuses()[$st])) {
        $where[] = 'r.status = ?'; $params[] = $st;
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_renewal_statuses()[$st]['label']];
    }

    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 'r.agent_id = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }

    $cia = (int)($src['cia'] ?? 0);
    if ($cia > 0) {
        $c = cs_fetch('cs_companies', $cia, true);
        if ($c) {
            $where[] = 'r.company_name_cache = ?'; $params[] = $c['name'];
            $chips[] = ['k' => 'cia', 'label' => 'Compañía: ' . $c['name']];
        }
    }

    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_insurance_types()[$tp])) {
        $where[] = 'r.insurance_type_cache = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_type_label($tp)];
    }

    $fd = trim((string)($src['fd'] ?? ''));
    if ($fd !== '') { $where[] = 'date(r.expiry_date) >= date(?)'; $params[] = $fd; $chips[] = ['k' => 'fd', 'label' => 'Vence desde ' . cs_date_es($fd)]; }
    $fh = trim((string)($src['fh'] ?? ''));
    if ($fh !== '') { $where[] = 'date(r.expiry_date) <= date(?)'; $params[] = $fh; $chips[] = ['k' => 'fh', 'label' => 'Vence hasta ' . cs_date_es($fh)]; }

    if (cs_role() === 'agente') { $where[] = 'r.agent_id = ?'; $params[] = cs_agent_id(); }

    return [implode(' AND ', $where), $params, $chips];
}

/** Tasa de renovación % = renovadas / (renovadas + canceladas + no renovadas). */
function cs_ren_rate(PDO $pdo, ?int $agentId = null, ?string $from = null, ?string $to = null): ?float {
    $w = "1=1"; $p = [];
    if ($agentId) { $w .= ' AND agent_id = ?'; $p[] = $agentId; }
    if ($from)    { $w .= ' AND date(updated_at) >= date(?)'; $p[] = $from; }
    if ($to)      { $w .= ' AND date(updated_at) <= date(?)'; $p[] = $to; }
    $st = $pdo->prepare("SELECT
            SUM(CASE WHEN status = 'renovado' THEN 1 ELSE 0 END),
            SUM(CASE WHEN status IN ('renovado','cancelado','no_renovado') THEN 1 ELSE 0 END)
            FROM cs_renovaciones WHERE {$w}");
    $st->execute($p);
    [$ren, $total] = $st->fetch(PDO::FETCH_NUM);
    return $total > 0 ? round($ren / $total * 100, 1) : null;
}
