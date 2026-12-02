<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_panel.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
ob_start();

$result = ['ok' => false, 'results' => [], 'total' => 0];

try {
    /** @var PDO $pdo */
    if (!isset($pdo)) throw new Exception('DB not available');

    $q = trim((string) ($_GET['q'] ?? ''));
    if (mb_strlen($q, 'UTF-8') < 2) {
        ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'results' => [], 'total' => 0], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Normalizar: quitar acentos + minúsculas
    $qNorm = $q;
    if (class_exists('Normalizer')) {
        $nfd = \Normalizer::normalize($q, \Normalizer::FORM_D);
        if ($nfd !== false) $qNorm = preg_replace('/\p{Mn}/u', '', $nfd) ?? $q;
    }
    $qNorm = mb_strtolower($qNorm, 'UTF-8');
    $like  = '%' . $qNorm . '%';
    $likeS = $qNorm . '%';

    // PDO no admite el mismo :param varias veces — cada ocurrencia tiene nombre único
    $from = 'FROM mod_clientes_peludos_pets p LEFT JOIN clients c ON c.id = p.client_id';

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*) $from
         WHERE (p.pet_name LIKE :qc1 OR p.owner_name LIKE :qc2 OR p.breed LIKE :qc3 OR c.name LIKE :qc4)"
    );
    $countStmt->bindValue(':qc1', $like);
    $countStmt->bindValue(':qc2', $like);
    $countStmt->bindValue(':qc3', $like);
    $countStmt->bindValue(':qc4', $like);
    $countStmt->execute();
    $total = (int) $countStmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT p.id, p.pet_name, p.owner_name, p.breed, c.name AS crm_client_name
         $from
         WHERE (p.pet_name LIKE :q1 OR p.owner_name LIKE :q2 OR p.breed LIKE :q3 OR c.name LIKE :q4)
         ORDER BY
             CASE WHEN (p.pet_name LIKE :qs1 OR p.owner_name LIKE :qs2 OR c.name LIKE :qs3) THEN 0 ELSE 1 END,
             p.updated_at DESC, p.id DESC
         LIMIT 10"
    );
    $stmt->bindValue(':q1',  $like);
    $stmt->bindValue(':q2',  $like);
    $stmt->bindValue(':q3',  $like);
    $stmt->bindValue(':q4',  $like);
    $stmt->bindValue(':qs1', $likeS);
    $stmt->bindValue(':qs2', $likeS);
    $stmt->bindValue(':qs3', $likeS);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $results = [];
    foreach ($rows as $r) {
        $ownerName = trim((string) ($r['crm_client_name'] ?? '')) !== ''
            ? (string) $r['crm_client_name']
            : (string) ($r['owner_name'] ?? '');
        $results[] = [
            'id'         => (int) $r['id'],
            'pet_name'   => (string) ($r['pet_name'] ?? ''),
            'owner_name' => $ownerName,
            'breed'      => (string) ($r['breed'] ?? ''),
            'initial'    => mb_strtoupper(mb_substr(trim((string) ($r['pet_name'] ?? '')), 0, 1, 'UTF-8'), 'UTF-8'),
        ];
    }

    $result = ['ok' => true, 'results' => $results, 'total' => $total];

} catch (Throwable $e) {
    error_log('clientes_peludos search_pets error: ' . $e->getMessage());
    $result['error'] = $e->getMessage();
}

ob_end_clean();
header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_UNESCAPED_UNICODE);
exit;
