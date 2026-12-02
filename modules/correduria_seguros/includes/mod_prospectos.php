<?php
/**
 * MOD-08 · PROSPECTOS — lógica compartida entre kanban/lista/funnel, detalle,
 * acciones y export. Mismo WHERE para todas las vistas del pipeline.
 */
require_once __DIR__ . '/helpers.php';

/** Nombre visible del prospecto (persona o empresa). */
function cs_pro_name(?array $p): string {
    if (!$p) return '—';
    if (!empty($p['company_name'])) return (string)$p['company_name'];
    return trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')) ?: '—';
}

/**
 * Filtros del pipeline desde GET/POST.
 * Claves: q, stg (etapa), tp (tipo seguro), og (origen), ag (agente),
 * sc (score mínimo). Devuelve [$where, $params, $chips].
 */
function cs_pro_filters(array $src): array {
    $where = ['p.deleted_at IS NULL']; $params = []; $chips = [];
    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = "(" . cs_sql_name_concat('p.first_name', 'p.last_name') . " LIKE ? OR p.company_name LIKE ? OR p.email LIKE ? OR p.phone LIKE ? OR p.lead_number LIKE ?)";
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $stg = trim((string)($src['stg'] ?? ''));
    if (isset(cs_prospect_stages()[$stg])) {
        $where[] = 'p.stage = ?'; $params[] = $stg;
        $chips[] = ['k' => 'stg', 'label' => 'Etapa: ' . cs_prospect_stages()[$stg]['label']];
    }
    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_insurance_types()[$tp])) {
        $where[] = 'p.insurance_type = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_type_label($tp)];
    }
    $og = trim((string)($src['og'] ?? ''));
    if (isset(cs_prospect_origins()[$og])) {
        $where[] = 'p.origin = ?'; $params[] = $og;
        $chips[] = ['k' => 'og', 'label' => 'Origen: ' . cs_prospect_origins()[$og]['label']];
    }
    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 'p.agent_id = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }
    $sc = (int)($src['sc'] ?? 0);
    if ($sc > 0) {
        $where[] = 'p.score >= ?'; $params[] = $sc;
        $chips[] = ['k' => 'sc', 'label' => 'Score ≥ ' . $sc];
    }
    if (cs_role() === 'agente') { $where[] = 'p.agent_id = ?'; $params[] = cs_agent_id(); }
    return [implode(' AND ', $where), $params, $chips];
}

/** Badge de score 0-100 con color por tramo. */
function cs_pro_score_badge($score): string {
    $s = (int)$score;
    if ($s >= 70)     $cls = 'bg-emerald-50 text-emerald-700 border-emerald-200';
    elseif ($s >= 40) $cls = 'bg-yellow-50 text-yellow-700 border-yellow-200';
    else              $cls = 'bg-slate-100 text-slate-500 border-slate-200';
    return '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md border text-[10.5px] font-bold ' . $cls . '" title="Lead score">'
         . '<i data-lucide="flame" class="w-3 h-3"></i>' . $s . '</span>';
}

/** Días que lleva el prospecto en su etapa actual. */
function cs_pro_days_in_stage(array $p): ?int {
    $ref = $p['stage_changed_at'] ?: $p['created_at'];
    if (!$ref) return null;
    $ts = strtotime($ref);
    return $ts ? max(0, (int)floor((time() - $ts) / 86400)) : null;
}

/** Desglose del lead score (misma lógica que cs_lead_score, con etiquetas). */
function cs_pro_score_breakdown(array $p): array {
    $items = [];
    $items[] = ['label' => 'Tiene email', 'points' => 20, 'ok' => !empty($p['email'])];
    $items[] = ['label' => 'Tiene teléfono', 'points' => 15, 'ok' => !empty($p['phone'])];
    $items[] = ['label' => 'Prima estimada > 1.000 €', 'points' => 30, 'ok' => (float)($p['estimated_premium'] ?? 0) > 1000];
    $fast = !empty($p['first_contact_at']) && !empty($p['created_at'])
        && (strtotime($p['first_contact_at']) - strtotime($p['created_at'])) <= 86400;
    $items[] = ['label' => 'Contactado en 24 h', 'points' => 20, 'ok' => $fast];
    $items[] = ['label' => 'Origen referido', 'points' => 15, 'ok' => ($p['origin'] ?? '') === 'referido'];
    return $items;
}
