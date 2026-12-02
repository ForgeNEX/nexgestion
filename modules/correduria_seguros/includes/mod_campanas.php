<?php
/**
 * MOD-18 · CAMPAÑAS — lógica compartida.
 * La resolución de segmentos vive aquí para que el contador en vivo
 * (cam_segment_count) y el envío real (cam_send / job CampaignSender)
 * usen EXACTAMENTE el mismo conjunto de destinatarios.
 */
require_once __DIR__ . '/helpers.php';

/**
 * Resuelve el segmento de una campaña a clientes destinatarios.
 * $type: clave de cs_segment_types() · $filters: array decodificado de
 * segment_filters. Devuelve filas {id, name, email} de cs_clients.
 * $requireEmail filtra clientes sin email (canal email).
 */
function cs_cam_resolve_segment(PDO $pdo, string $type, array $filters, bool $requireEmail = true): array {
    $where  = ["c.deleted_at IS NULL", "c.status != 'inactivo'"];
    $params = [];

    switch ($type) {
        case 'por_tipo_poliza':
            $types = array_values(array_intersect((array)($filters['types'] ?? []), array_keys(cs_insurance_types())));
            if (!$types) return [];
            $ph = implode(',', array_fill(0, count($types), '?'));
            $where[] = "EXISTS (SELECT 1 FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL
                        AND p.status = 'activa' AND p.insurance_type IN ({$ph}))";
            array_push($params, ...$types);
            break;

        case 'por_vencimiento':
            $from = (string)($filters['from'] ?? '') ?: date('Y-m-d');
            $to   = (string)($filters['to'] ?? '') ?: date('Y-m-d', strtotime('+60 days'));
            $where[] = "EXISTS (SELECT 1 FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL
                        AND p.status = 'activa' AND date(p.end_date) BETWEEN date(?) AND date(?))";
            array_push($params, $from, $to);
            break;

        case 'por_compania':
            $cias = array_values(array_filter(array_map('intval', (array)($filters['companies'] ?? []))));
            if (!$cias) return [];
            $where[] = "EXISTS (SELECT 1 FROM cs_polizas p WHERE p.client_id = c.id AND p.deleted_at IS NULL
                        AND p.status = 'activa' AND p.company_id IN (" . implode(',', $cias) . '))';
            break;

        case 'por_agente':
            $ags = array_values(array_filter(array_map('intval', (array)($filters['agents'] ?? []))));
            if (!$ags) return [];
            $where[] = 'c.agent_id IN (' . implode(',', $ags) . ')';
            break;

        case 'por_estado_cliente':
            $sts = array_values(array_intersect((array)($filters['statuses'] ?? []), array_keys(cs_client_statuses())));
            if (!$sts) return [];
            $ph = implode(',', array_fill(0, count($sts), '?'));
            // aquí sí se permite incluir inactivos si se piden explícitamente
            $where = ['c.deleted_at IS NULL', "c.status IN ({$ph})"];
            array_push($params, ...$sts);
            break;

        case 'manual':
            $ids = array_values(array_filter(array_map('intval', (array)($filters['client_ids'] ?? []))));
            if (!$ids) return [];
            $where[] = 'c.id IN (' . implode(',', $ids) . ')';
            break;

        case 'todos':
        default:
            $where[] = "c.status = 'activo'";
            break;
    }

    if ($requireEmail) $where[] = "c.email IS NOT NULL AND c.email != ''";

    $st = $pdo->prepare('SELECT c.id, c.client_type, c.first_name, c.last_name, c.company_name, c.email
                         FROM cs_clients c WHERE ' . implode(' AND ', $where) . ' ORDER BY COALESCE(c.company_name, c.last_name)');
    $st->execute($params);
    $out = [];
    foreach ($st->fetchAll() as $c) {
        $out[] = ['id' => (int)$c['id'], 'name' => cs_client_name($c), 'email' => (string)$c['email']];
    }
    return $out;
}

/** Descripción humana del segmento para listados. */
function cs_cam_segment_desc(string $type, array $filters): string {
    $base = cs_segment_types()[$type] ?? $type;
    switch ($type) {
        case 'por_tipo_poliza':
            $labels = array_map('cs_type_label', (array)($filters['types'] ?? []));
            return $base . ($labels ? ': ' . implode(', ', $labels) : '');
        case 'por_vencimiento':
            return $base . ' (' . cs_date_es($filters['from'] ?? null) . ' – ' . cs_date_es($filters['to'] ?? null) . ')';
        case 'manual':
            return $base . ' (' . count((array)($filters['client_ids'] ?? [])) . ' seleccionados)';
        default:
            return $base;
    }
}
