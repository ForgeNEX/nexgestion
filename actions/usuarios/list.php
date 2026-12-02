<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// actions/usuarios/list.php - Lógica para listar usuarios

/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$rawSearch = $_GET['search'] ?? '';
$search = is_scalar($rawSearch) ? trim((string) $rawSearch) : '';
if (function_exists('mb_substr')) {
    $search = mb_substr($search, 0, 160, 'UTF-8');
} else {
    $search = substr($search, 0, 160);
}
$rawSort = $_GET['sort'] ?? '';
$requestedSort = is_scalar($rawSort) ? trim((string) $rawSort) : '';
$sorts = [
    'created_desc' => 'users.created_at DESC, users.id DESC',
    'name_asc' => 'users.name ASC, users.id ASC',
    'status_asc' => 'users.status ASC, users.name ASC, users.id ASC',
];
$sort = array_key_exists($requestedSort, $sorts) ? $requestedSort : 'created_desc';

$rawPerPage = $_GET['per_page'] ?? null;
$requestedPerPage = is_scalar($rawPerPage) ? (int) $rawPerPage : 0;
$perPage = in_array($requestedPerPage, [10, 25, 50, 100], true) ? $requestedPerPage : 25;
$rawPage = $_GET['page'] ?? 1;
$page = max(1, is_scalar($rawPage) ? (int) $rawPage : 1);

$result = [
    'items' => [],
    'total' => 0,
    'active' => 0,
    'inactive' => 0,
    'search' => $search,
    'sort' => $sort,
    'page' => $page,
    'pages' => 1,
    'per_page' => $perPage,
    'error' => null,
    'transfer_candidates' => [],
    'protected_primary_admin_id' => 0,
];

$where = '';
$searchParams = [];
if ($search !== '') {
    $where = ' WHERE (
        users.name LIKE :search_name
        OR users.email LIKE :search_email
        OR COALESCE(users.department, \'\') LIKE :search_department
        OR COALESCE(groups.name, \'\') LIKE :search_group
    )';
    $searchTerm = '%' . $search . '%';
    $searchParams = [
        ':search_name' => $searchTerm,
        ':search_email' => $searchTerm,
        ':search_department' => $searchTerm,
        ':search_group' => $searchTerm,
    ];
}

try {
    $summaryStmt = $pdo->prepare(
        'SELECT
            COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN users.status = \'active\' THEN 1 ELSE 0 END), 0) AS active
         FROM users
         LEFT JOIN groups ON users.group_id = groups.id'
        . $where
    );
    foreach ($searchParams as $placeholder => $value) {
        $summaryStmt->bindValue($placeholder, $value, PDO::PARAM_STR);
    }
    $summaryStmt->execute();
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $total = (int) ($summary['total'] ?? 0);
    $active = (int) ($summary['active'] ?? 0);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $itemsStmt = $pdo->prepare(
        'SELECT users.*, groups.name AS group_name
         FROM users
         LEFT JOIN groups ON users.group_id = groups.id'
        . $where
        . ' ORDER BY ' . $sorts[$sort] . ' LIMIT :limit OFFSET :offset'
    );
    foreach ($searchParams as $placeholder => $value) {
        $itemsStmt->bindValue($placeholder, $value, PDO::PARAM_STR);
    }
    $itemsStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $itemsStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $itemsStmt->execute();

    $result['items'] = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
    $result['total'] = $total;
    $result['active'] = $active;
    $result['inactive'] = max(0, $total - $active);
    $result['page'] = $page;
    $result['pages'] = $pages;

    if (!empty($GLOBALS['usuarios_list_include_transfer_candidates'])) {
        $transferStmt = $pdo->prepare('SELECT id, name, email FROM users ORDER BY name ASC, id ASC');
        $transferStmt->execute();
        $result['transfer_candidates'] = $transferStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $administrativeGroupIds = is_array($GLOBALS['usuarios_list_administrative_group_ids'] ?? null)
        ? array_values(array_unique(array_filter(
            array_map(static fn ($groupId): int => (int) $groupId, $GLOBALS['usuarios_list_administrative_group_ids']),
            static fn (int $groupId): bool => $groupId > 0
        )))
        : [];
    if ($administrativeGroupIds !== []) {
        $adminPlaceholders = [];
        $primaryAdminStmt = null;
        foreach ($administrativeGroupIds as $index => $groupId) {
            $placeholder = ':admin_group_' . $index;
            $adminPlaceholders[] = $placeholder;
        }
        $primaryAdminStmt = $pdo->prepare(
            'SELECT users.id
             FROM users
             WHERE users.group_id IN (' . implode(', ', $adminPlaceholders) . ')
             ORDER BY users.created_at ASC, users.id ASC
             LIMIT 1'
        );
        foreach ($administrativeGroupIds as $index => $groupId) {
            $primaryAdminStmt->bindValue(':admin_group_' . $index, $groupId, PDO::PARAM_INT);
        }
        $primaryAdminStmt->execute();
        $result['protected_primary_admin_id'] = (int) ($primaryAdminStmt->fetchColumn() ?: 0);
    }
} catch (PDOException $e) {
    error_log('Error al listar usuarios: ' . $e->getMessage());
    $result['items'] = [];
    $result['total'] = 0;
    $result['active'] = 0;
    $result['inactive'] = 0;
    $result['page'] = 1;
    $result['pages'] = 1;
    $result['transfer_candidates'] = [];
    $result['protected_primary_admin_id'] = 0;
    $result['error'] = 'No se pudo cargar el listado de usuarios. Inténtalo de nuevo.';
}

return $result;
