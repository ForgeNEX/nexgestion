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
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/portal_auth.php';

portal_auth_logout($pdo);

$returnToCrm = isset($_GET['return_to_crm']) && (int) ($_GET['return_to_crm'] ?? 0) === 1;
if ($returnToCrm) {
    header('Location: ' . app_path('admin.php?view=clientes'));
    exit;
}

header('Location: ' . app_path('portal.php'));
exit;
