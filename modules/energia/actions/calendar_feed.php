<?php
require_once __DIR__ . '/_guard.php';
$guard = energia_action_bootstrap(__FILE__, ['energia_contratos.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';

if (!energia_db_has_tables($pdo)) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['events' => [], 'error' => 'El módulo no está instalado.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$normalizeDate = static function (string $value, string $fallback): string {
    $candidate = substr(trim($value), 0, 10);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate) ? $candidate : $fallback;
};
$today = date('Y-m-d');
$from = $normalizeDate((string) ($_GET['start'] ?? $_GET['from'] ?? $today), $today);
$to = $normalizeDate((string) ($_GET['end'] ?? $_GET['to'] ?? date('Y-m-d', strtotime($from . ' +42 days'))), date('Y-m-d', strtotime($from . ' +42 days')));
if ($to < $from || strtotime($to) > strtotime($from . ' +370 days')) {
    $to = date('Y-m-d', strtotime($from . ' +370 days'));
}

$requestedTypes = $_GET['event_types'] ?? ['alta', 'activacion', 'baja', 'renovacion'];
if (!is_array($requestedTypes)) {
    $requestedTypes = [$requestedTypes];
}
$allowedTypes = ['alta', 'activacion', 'baja', 'renovacion'];
$eventTypes = array_values(array_intersect($allowedTypes, array_map(static fn($value): string => strtolower(trim((string) $value)), $requestedTypes)));
if ($eventTypes === []) {
    $eventTypes = $allowedTypes;
}

$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$accessScope = energia_contract_access_scope(
    $pdo,
    (int) ($GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0),
    $groupId,
    'c',
    'energia_calendar_access'
);
$roleFilters = energia_contract_role_filters($pdo, [
    'director_user_id' => (int) ($_GET['director_user_id'] ?? 0),
    'manager_user_id' => (int) ($_GET['manager_user_id'] ?? 0),
    'owner_user_id' => (int) ($_GET['owner_user_id'] ?? 0),
]);
$where = array_merge((array) ($accessScope['where'] ?? []), (array) ($roleFilters['where'] ?? []));
$params = array_merge((array) ($accessScope['params'] ?? []), (array) ($roleFilters['params'] ?? []));
$where[] = energia_contract_active_where($pdo, 'c');
foreach (['estado' => 'c.estado', 'servicio' => 'c.servicio'] as $input => $column) {
    $value = trim((string) ($_GET[$input] ?? ''));
    if ($value !== '') {
        $placeholder = ':calendar_' . $input;
        $where[] = $column . ' = ' . $placeholder;
        $params[$placeholder] = $value;
    }
}
$carrierId = (int) ($_GET['carrier_id'] ?? 0);
if ($carrierId > 0) {
    $where[] = 'c.comercializadora_id = :calendar_carrier_id';
    $params[':calendar_carrier_id'] = $carrierId;
}
$gerenciaId = (int) ($_GET['gerencia_id'] ?? 0);
if ($gerenciaId > 0) {
    $where[] = 'c.gerencia_id = :calendar_gerencia_id';
    $params[':calendar_gerencia_id'] = $gerenciaId;
}

$sql = 'SELECT c.id, c.contrato_ref, c.cliente_nombre, c.servicio, c.estado, c.fecha_alta, c.fecha_activacion, c.fecha_baja, c.fecha_cancelacion, c.datos_json, co.nombre AS comercializadora_nombre, g.nombre AS gerencia_nombre
    FROM mod_energia_contratos c
    LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id
    LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY c.updated_at DESC';

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $contracts = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['events' => [], 'error' => 'No se pudieron cargar los contratos del calendario.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$serviceLabels = energia_service_labels();
$eventMeta = [
    'alta' => ['label' => 'Alta', 'date_field' => 'fecha_alta', 'color' => '#3b82f6'],
    'activacion' => ['label' => 'Activación', 'date_field' => 'fecha_activacion', 'color' => '#10b981'],
    'baja' => ['label' => 'Baja / cancelación', 'date_field' => '', 'color' => '#ef4444'],
    'renovacion' => ['label' => 'Renovación', 'date_field' => '', 'color' => '#f59e0b'],
];
$events = [];
foreach ($contracts as $contract) {
    $dates = [];
    if (in_array('alta', $eventTypes, true)) {
        $dates['alta'] = (string) ($contract['fecha_alta'] ?? '');
    }
    if (in_array('activacion', $eventTypes, true)) {
        $dates['activacion'] = (string) ($contract['fecha_activacion'] ?? '');
    }
    if (in_array('baja', $eventTypes, true)) {
        $dates['baja'] = (string) (($contract['fecha_baja'] ?? '') ?: ($contract['fecha_cancelacion'] ?? ''));
    }
    if (in_array('renovacion', $eventTypes, true)) {
        $renewal = energia_contract_renewal_due_meta($contract);
        $dates['renovacion'] = (string) ($renewal['due_date'] ?? '');
    }
    foreach ($dates as $type => $eventDate) {
        $eventDate = $normalizeDate($eventDate, '');
        if ($eventDate === '' || $eventDate < $from || $eventDate >= $to) {
            continue;
        }
        $meta = $eventMeta[$type];
        $title = $meta['label'] . ' · ' . trim((string) ($contract['cliente_nombre'] ?? 'Contrato')) . ' · ' . trim((string) ($contract['contrato_ref'] ?? ''));
        $events[] = [
            'id' => $type . '-' . (int) $contract['id'],
            'title' => $title,
            'start' => $eventDate,
            'allDay' => true,
            'backgroundColor' => $meta['color'],
            'borderColor' => $meta['color'],
            'extendedProps' => [
                'contract_id' => (int) $contract['id'],
                'contract_ref' => (string) ($contract['contrato_ref'] ?? ''),
                'service' => $serviceLabels[(string) ($contract['servicio'] ?? '')] ?? (string) ($contract['servicio'] ?? ''),
                'status' => (string) ($contract['estado'] ?? ''),
                'carrier' => (string) ($contract['comercializadora_nombre'] ?? ''),
                'gerencia' => (string) ($contract['gerencia_nombre'] ?? ''),
                'kind' => $type,
                'kind_label' => $meta['label'],
                'detail_url' => 'router.php?view=energia_contrato_detalle&id=' . (int) $contract['id'],
            ],
        ];
    }
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['events' => $events, 'range' => ['from' => $from, 'to' => $to]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
