<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.', 'items' => []];
}

$query = trim((string) ($_GET['q'] ?? ''));
$limit = max(4, min(12, (int) ($_GET['limit'] ?? 8)));

return corechat_mention_lookup($pdo, $viewer, $query, $limit);
