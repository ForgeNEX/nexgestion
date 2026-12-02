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
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/portal_auth.php';
require_once __DIR__ . '/src/Auth/client_portal_accounts.php';

use App\Modulos\GestorModulos;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$currentUser = auth_get_current_user($pdo);
$groupId = isset($currentUser['group_id']) ? (int) $currentUser['group_id'] : null;
$userId = isset($currentUser['id']) ? (int) $currentUser['id'] : 0;
if ($userId <= 0) {
    header('Location: ' . app_path('login.php'));
    exit;
}

$gestor_modulos = new GestorModulos($pdo, __DIR__);
if (!$gestor_modulos->tienePermiso('crm_core', 'clientes.editar', $groupId)) {
    header('Location: ' . app_path('router.php?view=clientes&modo=lista'));
    exit;
}

$requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$clientId = $requestMethod === 'POST'
    ? (int) ($_POST['client_id'] ?? 0)
    : (int) ($_GET['client_id'] ?? 0);
$returnUrl = app_path('router.php?view=clientes&modo=lista');
if ($clientId <= 0) {
    header('Location: ' . $returnUrl);
    exit;
}

$stmtTarget = $pdo->prepare('SELECT id, client_type, lifecycle_stage, name FROM clients WHERE id = :id LIMIT 1');
$stmtTarget->execute([':id' => $clientId]);
$targetClient = $stmtTarget->fetch(PDO::FETCH_ASSOC) ?: null;
if (!$targetClient || strtolower((string) ($targetClient['lifecycle_stage'] ?? '')) !== 'cliente') {
    $_SESSION['flash_message'] = 'Cliente no válido para abrir portal.';
    header('Location: ' . $returnUrl);
    exit;
}

if ($requestMethod !== 'POST') {
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <base href="<?php echo s(app_path('/')); ?>">
        <title>Abrir Portal Cliente</title>
        <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
    </head>
    <body class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
        <div class="w-full max-w-lg bg-white rounded-xl border border-slate-200 shadow-xs p-6 space-y-4">
            <div>
                <p class="text-xs uppercase tracking-[0.2em] text-slate-500 mb-1">Impersonación de soporte</p>
                <h1 class="text-2xl font-black text-slate-900">Abrir portal del cliente</h1>
                <p class="text-sm text-slate-600 mt-2">
                    Vas a entrar como <strong><?php echo s((string) ($targetClient['name'] ?? 'Cliente')); ?></strong>.
                    Esta acción cambiará tu contexto actual del portal.
                </p>
            </div>
            <form method="post" class="flex flex-col sm:flex-row gap-3 sm:justify-end">
                <input type="hidden" name="client_id" value="<?php echo (int) $clientId; ?>">
                <input type="hidden" name="_csrf" value="<?php echo s(app_csrf_token()); ?>">
                <a href="<?php echo s($returnUrl); ?>" class="px-4 py-2 border border-slate-300 rounded text-slate-700 text-center hover:bg-slate-50">Cancelar</a>
                <button type="submit" class="px-4 py-2 rounded bg-orange-500 text-white font-semibold hover:bg-orange-600">Entrar al portal</button>
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}

if (!app_verify_same_origin_request() || !app_csrf_validate((string) ($_POST['_csrf'] ?? ''))) {
    http_response_code(403);
    $_SESSION['flash_message'] = 'Solicitud bloqueada por seguridad.';
    header('Location: ' . $returnUrl);
    exit;
}

$targetType = strtolower((string) ($targetClient['client_type'] ?? 'persona'));
$loginClientId = $clientId;
$requestedCompanyId = 0;
try {
    if ($targetType === 'empresa') {
        $stmtRepIds = $pdo->prepare('SELECT representative_client_id FROM client_representatives WHERE company_client_id = :company_id');
        $stmtRepIds->execute([':company_id' => $clientId]);
        foreach ($stmtRepIds->fetchAll(PDO::FETCH_COLUMN) as $representativeId) {
            if ((int) $representativeId > 0) {
                client_portal_sync_accounts_from_clients($pdo, (int) $representativeId);
            }
        }
    } else {
        client_portal_sync_accounts_from_clients($pdo, $clientId);
    }
} catch (Throwable $e) {
    error_log('No se pudo preparar impersonación portal para cliente #' . $clientId . ': ' . $e->getMessage());
    $_SESSION['flash_message'] = 'No se pudo preparar la cuenta de portal del cliente.';
    header('Location: ' . $returnUrl);
    exit;
}

if ($targetType === 'empresa') {
    $stmtRep = $pdo->prepare("
        SELECT r.id
        FROM client_representatives cr
        INNER JOIN clients r ON r.id = cr.representative_client_id
        INNER JOIN client_portal_accounts a ON a.client_id = r.id
        WHERE cr.company_client_id = :company_id
          AND a.is_active = 1
          AND r.lifecycle_stage = 'cliente'
          AND r.client_type = 'persona'
        ORDER BY r.name ASC, r.id ASC
        LIMIT 1
    ");
    $stmtRep->execute([':company_id' => $clientId]);
    $repId = (int) ($stmtRep->fetchColumn() ?: 0);
    if ($repId <= 0) {
        $_SESSION['flash_message'] = 'La empresa no tiene representante con acceso al portal.';
        header('Location: ' . $returnUrl);
        exit;
    }
    $loginClientId = $repId;
    $requestedCompanyId = $clientId;
}

$displayName = trim((string) ($currentUser['name'] ?? $currentUser['email'] ?? 'Usuario staff'));
$result = portal_auth_login_as_client($pdo, $loginClientId, $userId, $displayName);
if (!($result['ok'] ?? false)) {
    $_SESSION['flash_message'] = (string) ($result['error'] ?? 'No se pudo entrar como cliente.');
    header('Location: ' . $returnUrl);
    exit;
}

if ($requestedCompanyId > 0) {
    portal_auth_set_active_client_context($requestedCompanyId);
    $_SESSION['portal_company_client_id'] = $requestedCompanyId;
    $_SESSION['portal_effective_client_id'] = $requestedCompanyId;
    header('Location: ' . app_path('portal.php?company_id=' . urlencode((string) $requestedCompanyId)));
    exit;
}

header('Location: ' . app_path('portal.php'));
exit;
