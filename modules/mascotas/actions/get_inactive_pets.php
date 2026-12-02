<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_panel.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
header('Content-Type: application/json; charset=utf-8');
ob_start();

$result = ['ok' => false, 'pets' => [], 'total' => 0, 'days' => 60, 'error' => null];

try {
    /** @var PDO $pdo */
    if (!isset($pdo)) throw new Exception('DB not available');

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $days   = max(1, min(365, (int) ($_GET['days'] ?? 60)));
    $limit  = min(500, max(1, (int) ($_GET['limit'] ?? 200)));

    $result['days'] = $days;

    $threshold = $driver === 'sqlite'
        ? "datetime('now', '-{$days} days')"
        : "DATE_SUB(NOW(), INTERVAL {$days} DAY)";

    $sql = "SELECT
        p.id,
        p.pet_name,
        p.breed,
        p.status,
        p.client_id,
        COALESCE(NULLIF(TRIM(c.name),  ''), p.owner_name)  AS owner_name,
        COALESCE(NULLIF(TRIM(c.phone), ''), p.owner_phone) AS owner_phone,
        h_last.last_visit_at,
        p.created_at
    FROM mod_clientes_peludos_pets p
    LEFT JOIN clients c ON c.id = p.client_id
    LEFT JOIN (
        SELECT pet_id, MAX(created_at) AS last_visit_at
        FROM mod_clientes_peludos_historial
        GROUP BY pet_id
    ) h_last ON h_last.pet_id = p.id
    WHERE h_last.last_visit_at IS NULL
       OR h_last.last_visit_at < {$threshold}
    ORDER BY COALESCE(h_last.last_visit_at, p.created_at) ASC
    LIMIT {$limit}";

    $stmt = $pdo->query($sql);
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $now  = time();
    $pets = [];
    foreach ($rows as $row) {
        $lastVisitTs = !empty($row['last_visit_at']) ? strtotime((string) $row['last_visit_at']) : null;
        $refTs       = $lastVisitTs ?? strtotime((string) ($row['created_at'] ?? ''));
        $daysSince   = $refTs ? (int) round(($now - $refTs) / 86400) : $days;
        $pets[] = [
            'id'             => (int) $row['id'],
            'pet_name'       => (string) ($row['pet_name'] ?? ''),
            'breed'          => (string) ($row['breed'] ?? ''),
            'status'         => (string) ($row['status'] ?? ''),
            'client_id'      => (int) ($row['client_id'] ?? 0),
            'owner_name'     => (string) ($row['owner_name'] ?? ''),
            'owner_phone'    => (string) ($row['owner_phone'] ?? ''),
            'last_visit_at'  => $row['last_visit_at'] ?? null,
            'days_since'     => $daysSince,
        ];
    }

    $result['ok']    = true;
    $result['pets']  = $pets;
    $result['total'] = count($pets);

} catch (Throwable $e) {
    error_log('clientes_peludos get_inactive_pets error: ' . $e->getMessage());
    $result['error'] = $e->getMessage();
}

ob_end_clean();
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
