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

$guard = proposals_action_bootstrap(__FILE__, ['proposals_create.gestionar'], ['GET', 'POST', 'DELETE']);
if (!$guard['ok']) {
    return $guard;
}

header('Content-Type: application/json');
global $pdo;

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action_do'] ?? ($_GET['action'] ?? '');

try {
    if ($method === 'GET') {
        $stmt = $pdo->query("SELECT *, 0 as is_product FROM concepts ORDER BY title ASC");
        $manualConcepts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($manualConcepts);
        exit;
    } 
    elseif ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        if ($action === 'create') {
            $stmt = $pdo->prepare("INSERT INTO concepts (title, description, price) VALUES (?, ?, ?)");
            $stmt->execute([$data['title'], $data['description'] ?? '', $data['price'] ?? 0]);
            echo json_encode(['status' => 'success', 'id' => $pdo->lastInsertId()]);
            exit;
        } 
        elseif ($action === 'update') {
            $stmt = $pdo->prepare("UPDATE concepts SET title = ?, description = ?, price = ? WHERE id = ?");
            $stmt->execute([$data['title'], $data['description'] ?? '', $data['price'] ?? 0, $data['id']]);
            echo json_encode(['status' => 'success']);
            exit;
        }
    } 
    elseif ($method === 'DELETE') {
        $id = $_GET['id'] ?? null;
        if ($id) {
            $stmt = $pdo->prepare("DELETE FROM concepts WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['status' => 'success']);
            exit;
        }
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
    exit;
}

exit;
