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

$id = $_GET['id'] ?? '';

if (empty($id)) {
    echo json_encode(['status' => 'error', 'message' => 'ID faltante']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT content_html FROM proposals WHERE proposal_id = ?");
    $stmt->execute([$id]);
    $proposal = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($proposal) {
        $content = $proposal['content_html'];
        
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
        $domain = $_SERVER['HTTP_HOST'];
        $path = dirname(dirname(dirname(dirname($_SERVER['PHP_SELF'])))); 
        $baseUrl = $protocol . $domain . rtrim($path, '/');

        // Rewriting template assets paths to absolute URL
        $content = str_replace('templates/', $baseUrl . '/modules/proposals/templates/', $content);
        
        echo json_encode(['status' => 'success', 'content' => $content]);
        exit;
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Propuesta no encontrada']);
        exit;
    }
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}

exit;
