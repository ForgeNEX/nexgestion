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
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/src/Auth/password_reset.php';

$token = trim((string) ($_POST['token'] ?? ($_GET['token'] ?? '')));
$tokenData = password_reset_find_token($pdo, $token);
$error = null;
$success = null;
$accountType = $tokenData['account_type'] ?? 'staff';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');
    if ($password === '' || $passwordConfirm === '') {
        $error = 'Debes indicar y confirmar la nueva contraseña.';
    } elseif ($password !== $passwordConfirm) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        $result = password_reset_consume($pdo, $token, $password);
        if (!($result['ok'] ?? false)) {
            $error = (string) ($result['error'] ?? 'No se pudo restablecer la contraseña.');
        } else {
            $success = 'Contraseña restablecida correctamente.';
            $accountType = (string) ($result['account_type'] ?? $accountType);
            $tokenData = null;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?php echo s(app_path('/')); ?>">
    <title>Restablecer contraseña - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
    <div class="w-full max-w-xl bg-white border border-slate-200 rounded-xl shadow-xs p-8">
        <p class="text-xs uppercase tracking-[0.2em] text-slate-500">Recuperación</p>
        <h1 class="mt-1 text-3xl font-black text-slate-900">Restablecer</h1>
        <p class="mt-2 text-sm text-slate-600">Define una nueva contraseña para tu cuenta.</p>

        <?php if ($error !== null): ?>
            <div class="mt-5 rounded border border-red-200 bg-red-50 text-red-700 text-sm px-3 py-2">
                <?php echo s($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== null): ?>
            <div class="mt-5 rounded border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm px-3 py-2">
                <?php echo s($success); ?>
            </div>
            <p class="mt-5 text-sm">
                <?php if ($accountType === 'client'): ?>
                    <a href="<?php echo s(app_path('portal.php')); ?>" class="text-orange-600 hover:underline font-semibold">Ir a portal</a>
                <?php else: ?>
                    <a href="<?php echo s(app_path('login.php')); ?>" class="text-orange-600 hover:underline font-semibold">Ir a login</a>
                <?php endif; ?>
            </p>
        <?php elseif ($tokenData === null): ?>
            <div class="mt-5 rounded border border-amber-200 bg-amber-50 text-amber-800 text-sm px-3 py-2">
                El enlace no es válido o ya caducó. Solicita una nueva recuperación.
            </div>
            <p class="mt-5 text-sm">
                <a href="<?php echo s(app_path('forgot_password.php')); ?>" class="text-orange-600 hover:underline font-semibold">Solicitar otro enlace</a>
            </p>
        <?php else: ?>
            <form method="post" class="mt-6 space-y-4">
                <input type="hidden" name="token" value="<?php echo s($token); ?>">
                <div>
                    <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Nueva contraseña</label>
                    <input type="password" name="password" required minlength="8" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                </div>
                <div>
                    <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Confirmar contraseña</label>
                    <input type="password" name="password_confirm" required minlength="8" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                </div>
                <button type="submit" class="w-full py-2.5 bg-orange-500 text-white font-semibold rounded hover:bg-orange-600 transition-colors">
                    Guardar nueva contraseña
                </button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
