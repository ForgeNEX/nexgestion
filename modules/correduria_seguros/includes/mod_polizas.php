<?php
/**
 * MOD-03 · PÓLIZAS — lógica compartida entre listado, export y acciones.
 * Convención del CRM: el constructor de filtros vive aquí para que la vista
 * y pol_export usen EXACTAMENTE el mismo WHERE.
 */
require_once __DIR__ . '/helpers.php';

/** Orígenes de una póliza (de dónde nació el contrato). */
function cs_pol_origins(): array {
    return [
        'manual'      => 'Alta manual',
        'cotizacion'  => 'Cotización aceptada',
        'prospecto'   => 'Prospecto convertido',
        'importacion' => 'Importación de cartera',
    ];
}

/** Campos auditables con etiqueta humana (trait Auditable). */
function cs_pol_audit_fields(): array {
    return [
        'policy_number' => 'Nº póliza', 'insurance_type' => 'Tipo', 'insurance_ramo' => 'Ramo',
        'company_name_cache' => 'Compañía', 'client_name_cache' => 'Cliente', 'agent_name_cache' => 'Agente',
        'start_date' => 'Fecha inicio', 'end_date' => 'Fecha vencimiento',
        'premium_annual' => 'Prima anual', 'premium_amount' => 'Importe cuota',
        'payment_frequency' => 'Periodicidad', 'payment_method' => 'Forma de pago',
        'status' => 'Estado', 'coverages' => 'Coberturas', 'insured_capital' => 'Capital asegurado',
        'deductible' => 'Franquicia', 'beneficiary' => 'Beneficiario', 'insured_object' => 'Objeto asegurado',
        'notes' => 'Notas', 'renewal_alert_days' => 'Días alerta renovación',
        'commission_rate' => 'Comisión %', 'origin' => 'Origen',
        'cancel_reason' => 'Motivo de cancelación',
    ];
}

/** Etiqueta del campo "Objeto asegurado" según tipo de seguro. */
function cs_pol_object_label(string $type): string {
    return match ($type) {
        'auto', 'transporte'                                        => 'Matrícula / identificación del vehículo',
        'hogar', 'multirriesgo_comercio', 'multirriesgo_industrial' => 'Dirección del inmueble / local',
        'rc_general', 'rc_profesional'                              => 'Descripción del riesgo',
        'viaje'                                                     => 'Destino / trayecto',
        'agricultura'                                               => 'Explotación / parcela',
        'ciberseguridad'                                            => 'Dominio / sistema asegurado',
        default                                                     => 'Objeto asegurado',
    };
}

/**
 * Filtros del listado de pólizas desde GET/POST.
 * Claves: q, tp[] (tipos), st[] (estados), cia (company_id), ag (agent_id),
 * cli (client_id), vd/vh (vencimiento desde/hasta), fr (frecuencia de pago).
 * Devuelve [$where, $params, $chips]. Ámbito por rol incluido.
 */
function cs_pol_filters(array $src): array {
    $where = ['p.deleted_at IS NULL']; $params = []; $chips = [];

    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(p.policy_number LIKE ? OR p.client_name_cache LIKE ? OR p.insured_object LIKE ? OR p.insurance_ramo LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }

    $tp = array_values(array_intersect((array)($src['tp'] ?? []), array_keys(cs_insurance_types())));
    if ($tp) {
        $where[] = 'p.insurance_type IN (' . implode(',', array_fill(0, count($tp), '?')) . ')';
        array_push($params, ...$tp);
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . implode(', ', array_map('cs_type_label', $tp))];
    }

    $st = array_values(array_intersect((array)($src['st'] ?? []), array_keys(cs_policy_statuses())));
    if ($st) {
        $where[] = 'p.status IN (' . implode(',', array_fill(0, count($st), '?')) . ')';
        array_push($params, ...$st);
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . implode(', ', array_map(fn($x) => cs_policy_statuses()[$x]['label'], $st))];
    }

    $cia = (int)($src['cia'] ?? 0);
    if ($cia > 0) {
        $where[] = 'p.company_id = ?'; $params[] = $cia;
        $c = cs_fetch('cs_companies', $cia, true);
        $chips[] = ['k' => 'cia', 'label' => 'Compañía: ' . ($c ? $c['name'] : '#' . $cia)];
    }

    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 'p.agent_id = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }

    $cli = (int)($src['cli'] ?? 0);
    if ($cli > 0) {
        $where[] = 'p.client_id = ?'; $params[] = $cli;
        $c = cs_fetch('cs_clients', $cli, true);
        $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . ($c ? cs_client_name($c) : '#' . $cli)];
    }

    $vd = trim((string)($src['vd'] ?? ''));
    if ($vd !== '') { $where[] = 'date(p.end_date) >= date(?)'; $params[] = $vd; $chips[] = ['k' => 'vd', 'label' => 'Vence desde ' . cs_date_es($vd)]; }
    $vh = trim((string)($src['vh'] ?? ''));
    if ($vh !== '') { $where[] = 'date(p.end_date) <= date(?)'; $params[] = $vh; $chips[] = ['k' => 'vh', 'label' => 'Vence hasta ' . cs_date_es($vh)]; }

    $fr = trim((string)($src['fr'] ?? ''));
    if ($fr !== '' && isset(cs_frequencies()[$fr])) {
        $where[] = 'p.payment_frequency = ?'; $params[] = $fr;
        $chips[] = ['k' => 'fr', 'label' => 'Pago: ' . cs_frequencies()[$fr]['label']];
    }

    if (cs_role() === 'agente') { $where[] = 'p.agent_id = ?'; $params[] = cs_agent_id(); }

    return [implode(' AND ', $where), $params, $chips];
}
