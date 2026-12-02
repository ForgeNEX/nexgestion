<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/_guard.php';

$guard = proposals_action_bootstrap(__FILE__, ['proposals_list.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}

header('Content-Type: application/json');
global $pdo;

$search = trim($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = "WHERE 1=1";
$params = [];

if ($search) {
    $where .= " AND (client_name LIKE ? OR client_email LIKE ? OR subject LIKE ? OR proposal_id LIKE ?)";
    $params = ["%$search%", "%$search%", "%$search%", "%$search%"];
}

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM proposals $where");
$stmtCount->execute($params);
$totalProposals = (int) $stmtCount->fetchColumn();
$totalPages = ceil($totalProposals / $perPage);

$sql = "SELECT * FROM proposals $where ORDER BY sent_at DESC LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$proposals = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
    'success' => true,
    'proposals' => $proposals,
    'totalProposals' => $totalProposals,
    'totalPages' => $totalPages,
    'page' => $page
]);
exit;

exit;
