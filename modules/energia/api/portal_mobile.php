<?php
declare(strict_types=1);

require_once __DIR__ . '/../actions/_common.php';

return static function (array $context): array {
    $pdo = $context['pdo'] ?? null;
    $session = $context['session'] ?? [];
    $operation = (string) ($context['operation'] ?? '');
    $clientId = (int) ($session['client_id'] ?? 0);
    if (!$pdo instanceof PDO || $clientId <= 0 || !energia_db_has_tables($pdo)) {
        return ['_error' => 'Los suministros no están disponibles.', '_status' => 404];
    }

    $select = 'c.id, c.contrato_ref, c.servicio, c.estado, c.fecha_alta, c.fecha_activacion, c.fecha_cancelacion, c.datos_json, co.nombre AS comercializadora_nombre';
    $base = ' FROM mod_energia_contratos c LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id WHERE c.client_id = :client_id AND ' . energia_contract_active_where($pdo, 'c');
    if ($operation === 'contracts') {
        $stmt = $pdo->prepare('SELECT ' . $select . $base . ' ORDER BY COALESCE(c.fecha_activacion, c.fecha_alta, c.created_at) DESC, c.id DESC LIMIT 100');
        $stmt->execute([':client_id' => $clientId]);
        return ['items' => array_map('energia_portal_contract_payload', $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [])];
    }
    if ($operation === 'contract') {
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) return ['_error' => 'Contrato no encontrado.', '_status' => 404];
        $stmt = $pdo->prepare('SELECT ' . $select . $base . ' AND c.id = :id LIMIT 1');
        $stmt->execute([':client_id' => $clientId, ':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) return ['_error' => 'Contrato no encontrado.', '_status' => 404];
        return energia_portal_contract_payload($row, true);
    }
    return ['_error' => 'Operación de suministros no disponible.', '_status' => 404];
};

function energia_portal_contract_payload(array $row, bool $detail = false): array
{
    $renewal = energia_contract_renewal_due_meta($row);
    $payload = [
        'id' => (int) ($row['id'] ?? 0),
        'reference' => (string) ($row['contrato_ref'] ?? ''),
        'service' => (string) ($row['servicio'] ?? ''),
        'service_label' => energia_service_labels()[(string) ($row['servicio'] ?? '')] ?? 'Suministro',
        'status' => (string) ($row['estado'] ?? ''),
        'company' => (string) ($row['comercializadora_nombre'] ?? ''),
        'started_at' => (string) ($row['fecha_activacion'] ?: ($row['fecha_alta'] ?? '')),
        'cancelled_at' => (string) ($row['fecha_cancelacion'] ?? ''),
        'renewal_due_at' => (string) ($renewal['due_date'] ?? ''),
    ];
    if ($detail) $payload['renewal_status'] = ($renewal['is_overdue'] ?? false) ? 'overdue' : 'none';
    return $payload;
}
