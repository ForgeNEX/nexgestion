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

$requestedType = (string) ($_POST['type'] ?? ($_GET['type'] ?? 'staff'));
$type = password_reset_normalize_type($requestedType);
$email = trim((string) ($_POST['email'] ?? ''));
$error = null;
$done = false;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Debes indicar un correo válido.';
    } else {
        $result = password_reset_request($pdo, $type, $email);
        if (!($result['ok'] ?? false)) {
            $error = (string) ($result['error'] ?? 'No se pudo procesar la recuperación en este momento.');
        } else {
            $done = true;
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
    <title>Recuperar contraseña - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
    <div class="w-full max-w-xl bg-white border border-slate-200 rounded-xl shadow-xs p-8">
        <p class="text-xs uppercase tracking-[0.2em] text-slate-500">Soporte de acceso</p>
        <h1 class="mt-1 text-3xl font-black text-slate-900">Recuperar contraseña</h1>
        <p class="mt-2 text-sm text-slate-600">Usa el correo de tu cuenta para recibir un enlace temporal.</p>

        <?php if ($error !== null): ?>
            <div class="mt-5 rounded border border-red-200 bg-red-50 text-red-700 text-sm px-3 py-2">
                <?php echo s($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($done): ?>
            <div class="mt-5 rounded border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm px-3 py-2">
                Si el correo existe, te hemos enviado instrucciones para restablecer tu contraseña.
            </div>
        <?php endif; ?>

        <form method="post" class="mt-6 space-y-4">
            <div>
                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Tipo de cuenta</label>
                <div class="grid grid-cols-2 gap-2">
                    <label class="flex items-center gap-2 border rounded px-3 py-2 <?php echo $type === 'staff' ? 'border-orange-400 bg-orange-50' : 'border-slate-300 bg-white'; ?>">
                        <input type="radio" name="type" value="staff" <?php echo $type === 'staff' ? 'checked' : ''; ?>>
                        <span class="text-sm">Staff</span>
                    </label>
                    <label class="flex items-center gap-2 border rounded px-3 py-2 <?php echo $type === 'client' ? 'border-orange-400 bg-orange-50' : 'border-slate-300 bg-white'; ?>">
                        <input type="radio" name="type" value="client" <?php echo $type === 'client' ? 'checked' : ''; ?>>
                        <span class="text-sm">Cliente portal</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Correo</label>
                <input type="email" name="email" value="<?php echo s($email); ?>" required class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
            </div>

            <button type="submit" class="w-full py-2.5 bg-orange-500 text-white font-semibold rounded hover:bg-orange-600 transition-colors">
                Enviar enlace de recuperación
            </button>
        </form>

        <p class="mt-5 text-xs text-slate-500">
            <?php if ($type === 'staff'): ?>
                Volver a <a href="<?php echo s(app_path('login.php')); ?>" class="text-orange-600 hover:underline">login</a>.
            <?php else: ?>
                Volver a <a href="<?php echo s(app_path('portal.php')); ?>" class="text-orange-600 hover:underline">portal</a>.
            <?php endif; ?>
        </p>
    </div>
</body>
</html>
