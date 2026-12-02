<?php
declare(strict_types=1);

require_once __DIR__ . '/../actions/_common.php';

return static function (array $context): array {
    $pdo = $context['pdo'] ?? null;
    $session = $context['session'] ?? [];
    $operation = (string) ($context['operation'] ?? '');
    $userId = (int) ($session['user_id'] ?? $session['id'] ?? 0);
    $groupId = (int) ($session['group_id'] ?? 0);
    if (!$pdo instanceof PDO || $userId <= 0 || !energia_db_has_tables($pdo)) {
        return ['_error' => 'La cartera de Energía no está disponible.', '_status' => 404];
    }
    $scope = energia_contract_access_scope($pdo, $userId, $groupId ?: null, 'c', 'energia_mobile');
    $where = implode(' AND ', array_merge([energia_contract_active_where($pdo, 'c')], $scope['where']));
    $params = $scope['params'];
    $select = 'c.id, c.contrato_ref, c.cliente_nombre, c.servicio, c.estado, c.fecha_alta, c.fecha_activacion, c.fecha_cancelacion, c.bloqueado, co.nombre AS comercializadora_nombre';
    $from = ' FROM mod_energia_contratos c LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id WHERE ' . $where;
    if ($operation === 'board') {
        $stmt = $pdo->prepare('SELECT ' . $select . $from . ' ORDER BY c.updated_at DESC, c.id DESC LIMIT 100');
        $stmt->execute($params);
        $items = array_map('energia_staff_mobile_contract', $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        $counts = [];
        foreach ($items as $item) $counts[(string) $item['status']] = (int) ($counts[(string) $item['status']] ?? 0) + 1;
        return ['items' => $items, 'counts' => $counts, 'scope_label' => $scope['label']];
    }
    if ($operation === 'detail') {
        $id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT ' . $select . $from . ' AND c.id = :energia_mobile_id LIMIT 1');
        $stmt->execute(array_merge($params, [':energia_mobile_id' => $id]));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) return ['_error' => 'Contrato no encontrado.', '_status' => 404];
        return ['item' => energia_staff_mobile_contract($row)];
    }
    return ['_error' => 'Operación no disponible.', '_status' => 404];
};

function energia_staff_mobile_contract(array $row): array
{
    return [
        'id' => (int) ($row['id'] ?? 0),
        'reference' => (string) ($row['contrato_ref'] ?? ''),
        'customer' => (string) ($row['cliente_nombre'] ?? ''),
        'service' => energia_service_labels()[(string) ($row['servicio'] ?? '')] ?? 'Suministro',
        'status' => (string) ($row['estado'] ?? ''),
        'company' => (string) ($row['comercializadora_nombre'] ?? ''),
        'started_at' => (string) ($row['fecha_activacion'] ?: ($row['fecha_alta'] ?? '')),
        'cancelled_at' => (string) ($row['fecha_cancelacion'] ?? ''),
        'blocked' => (int) ($row['bloqueado'] ?? 0) === 1,
    ];
}
