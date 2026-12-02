<?php
require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    header('Location: install.php');
    exit;
}
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/src/Auth/invitations.php';

$token = trim((string) ($_POST['token'] ?? ($_GET['token'] ?? '')));
$tokenData = invite_find_token($pdo, $token);
$error = null;
$success = null;
$accountType = $tokenData['account_type'] ?? 'invite_staff';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    $result = invite_consume($pdo, $token, $_POST);
    if (!($result['ok'] ?? false)) {
        $error = (string) ($result['error'] ?? 'No se pudo completar la invitación.');
    } else {
        $success = 'Registro completado correctamente.';
        $accountType = (string) ($result['account_type'] ?? $accountType);
        $tokenData = null;
    }
}

$isClient = $accountType === 'invite_client';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?php echo s(app_path('/')); ?>">
    <title>Completar registro - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
    <style>
        :root { color-scheme: light; }
        .invite-page { margin: 0; min-height: 100vh; background: #eff4f5; color: #172333; font-family: Georgia, 'Times New Roman', serif; }
        .invite-shell { min-height: 100vh; display: grid; place-items: center; padding: 32px 18px; box-sizing: border-box; }
        .invite-card { width: min(100%, 760px); box-sizing: border-box; padding: clamp(26px, 5vw, 52px); border: 1px solid #d8e1df; border-radius: 24px; background: #fff; box-shadow: 0 28px 72px rgba(22, 51, 45, .14); }
        .invite-brand { display: flex; align-items: center; gap: 12px; margin-bottom: 28px; color: #32685a; font: 700 11px/1.2 ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: .14em; text-transform: uppercase; }
        .invite-brand::before { content: ''; width: 28px; height: 4px; border-radius: 999px; background: #57b98f; }
        .invite-title { margin: 0; color: #162e2d; font-size: clamp(32px, 5vw, 48px); line-height: 1; letter-spacing: -.045em; }
        .invite-lead { margin: 14px 0 0; max-width: 580px; color: #60706d; font: 400 16px/1.65 ui-sans-serif, system-ui, sans-serif; }
        .invite-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-top: 30px; }
        .invite-form label { display: block; margin-bottom: 7px; color: #47605c; font: 700 11px/1.2 ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: .08em; text-transform: uppercase; }
        .invite-form input { box-sizing: border-box; width: 100%; min-height: 46px; padding: 11px 13px; border: 1px solid #cdd9d6; border-radius: 10px; background: #fcfefd; color: #172333; font: 400 15px/1.3 ui-sans-serif, system-ui, sans-serif; transition: border-color .16s ease, box-shadow .16s ease; }
        .invite-form input:focus { outline: 0; border-color: #3e9877; box-shadow: 0 0 0 4px rgba(62, 152, 119, .13); }
        .invite-form button { width: 100%; min-height: 50px; border: 0; border-radius: 11px; background: #24785e; color: #fff; font: 700 14px/1 ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: .04em; cursor: pointer; transition: background .16s ease, transform .16s ease; }
        .invite-form button:hover { background: #1b634d; transform: translateY(-1px); }
        .invite-message { margin-top: 24px; padding: 13px 15px; border-radius: 12px; font: 500 14px/1.5 ui-sans-serif, system-ui, sans-serif; }
        .invite-message--error { border: 1px solid #fecaca; background: #fff1f2; color: #b4233d; }
        .invite-message--success { border: 1px solid #b7e4cf; background: #effbf4; color: #176341; }
        .invite-message--warning { border: 1px solid #f4d59b; background: #fff8e8; color: #875719; }
        .invite-action { display: inline-block; margin-top: 22px; color: #24785e; font: 700 14px/1.3 ui-sans-serif, system-ui, sans-serif; }
        .invite-wide { grid-column: span 2; }
        @media (max-width: 640px) { .invite-form { grid-template-columns: 1fr; } .invite-card { border-radius: 18px; } .invite-wide { grid-column: auto; } }
    </style>
</head>
<body class="invite-page">
    <main class="invite-shell">
    <div class="invite-card">
        <div class="invite-brand">Invitación segura</div>
        <h1 class="invite-title">Completar registro</h1>
        <p class="invite-lead">Confirma tus datos y crea una contraseña para activar tu acceso.</p>

        <?php if ($error !== null): ?>
            <div class="invite-message invite-message--error"><?php echo s($error); ?></div>
        <?php endif; ?>

        <?php if ($success !== null): ?>
            <div class="invite-message invite-message--success"><?php echo s($success); ?></div>
            <p>
                <?php if ($isClient): ?>
                    <a href="<?php echo s(app_path('portal.php')); ?>" class="invite-action">Ir al portal</a>
                <?php else: ?>
                    <a href="<?php echo s(app_path('login.php')); ?>" class="invite-action">Ir a iniciar sesión</a>
                <?php endif; ?>
            </p>
        <?php elseif ($tokenData === null): ?>
            <div class="invite-message invite-message--warning">El enlace no es válido o ya caducó.</div>
        <?php else: ?>
            <form method="post" class="invite-form">
                <input type="hidden" name="token" value="<?php echo s($token); ?>">
                <div>
                    <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Nombre</label>
                    <input type="text" name="first_name" required class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                </div>
                <div>
                    <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Primer apellido</label>
                    <input type="text" name="last_name1" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                </div>
                <div>
                    <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Segundo apellido</label>
                    <input type="text" name="last_name2" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                </div>
                <div>
                    <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Nombre completo (opcional)</label>
                    <input type="text" name="name" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                </div>

                <?php if ($isClient): ?>
                    <div>
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">NIF</label>
                        <input type="text" name="dni" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                    </div>
                    <div>
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Fecha de nacimiento</label>
                        <input type="date" name="birth_date" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                    </div>
                    <div>
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Teléfono</label>
                        <input type="text" name="phone" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                    </div>
                    <div class="invite-wide md:col-span-2">
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Dirección</label>
                        <input type="text" name="address" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                    </div>
                    <div>
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">CP</label>
                        <input type="text" name="zip_code" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                    </div>
                    <div>
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Ciudad</label>
                        <input type="text" name="city" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                    </div>
                    <div class="invite-wide md:col-span-2">
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Provincia</label>
                        <input type="text" name="province" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                    </div>
                <?php else: ?>
                    <div class="invite-wide md:col-span-2">
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">DNI/NIE</label>
                        <input type="text" name="document_id" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                    </div>
                    <div class="invite-wide md:col-span-2">
                        <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Dirección</label>
                        <input type="text" name="address" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                    </div>
                <?php endif; ?>

                <div>
                    <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Contraseña</label>
                    <input type="password" name="password" required minlength="8" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                </div>
                <div>
                    <label class="block text-xs uppercase tracking-wide text-slate-500 mb-1">Confirmar contraseña</label>
                    <input type="password" name="password_confirm" required minlength="8" class="w-full px-3 py-2 border border-slate-300 rounded focus:outline-hidden focus:border-orange-500">
                </div>

                <div class="invite-wide md:col-span-2">
                    <button type="submit">Completar registro</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
