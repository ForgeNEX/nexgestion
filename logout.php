<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    header('Location: install.php');
    exit;
}
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/src/Audit/audit.php';
require_once __DIR__ . '/helpers.php';

$logoutUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
$logoutUserEmail = isset($_SESSION['user_email']) ? (string) $_SESSION['user_email'] : null;
if ($logoutUserId !== null && $logoutUserId > 0) {
    audit_log_staff_logout($pdo, $logoutUserId, $logoutUserEmail);
}

auth_logout($pdo);

header('Location: ' . app_path('login.php'));
exit;
