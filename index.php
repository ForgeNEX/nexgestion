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
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/portal_auth.php';
require_once __DIR__ . '/src/Modulos/GestorModulos.php';

$landing_hook_manager = null;
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $landing_hook_manager = new \App\Modulos\GestorModulos($pdo, __DIR__);
    } catch (Throwable $e) {
        $landing_hook_manager = null;
    }
}

$current_user = auth_get_current_user($pdo);
if ($current_user) {
    header('Location: ' . app_path('admin.php'));
    exit;
}

$portal_client = portal_auth_get_current_client($pdo);
if ($portal_client !== null) {
    header('Location: ' . app_path('portal.php'));
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?php echo s(app_path('/')); ?>">
    <title>Acceso - <?php echo APP_NAME; ?></title>
    <link rel="icon" type="image/x-icon" href="<?php echo s(app_asset_url('assets/favicon.ico')); ?>">
    <link rel="manifest" href="<?php echo s(app_asset_url('manifest.webmanifest')); ?>">
    <meta name="theme-color" content="#1eb8a8">
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/compiled.css')); ?>">
    <link rel="stylesheet" href="<?php echo s(app_asset_url('assets/css/document-template-engine.css?v=3')); ?>">
    <script defer src="<?php echo s(app_asset_url('assets/js/document-template-engine.js?v=4')); ?>"></script>
    <script defer src="<?php echo s(app_asset_url('assets/js/pwa-register.js')); ?>"></script>
</head>
<body class="access-home">
    <main class="access-home__main" id="main-content">
        <header class="access-home__brand">
            <img src="<?php echo s(app_path('assets/logo.png')); ?>" alt="NexGESTIÓN" class="access-home__logo">
            <span>NexGESTIÓN</span>
        </header>

        <section class="access-home__intro" aria-labelledby="access-home-title">
            <p class="access-home__eyebrow">Área privada</p>
            <h1 id="access-home-title">Accede a tu espacio de trabajo</h1>
            <p>Elige el acceso que corresponde a tu relación con la organización.</p>
        </section>

        <section class="access-home__choices" aria-label="Opciones de acceso">
            <a href="<?php echo s(app_path('login.php')); ?>" class="access-choice access-choice--staff">
                <span class="access-choice__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                </span>
                <div class="access-choice__content">
                    <p class="access-choice__label">Para el equipo</p>
                    <h2>Acceso de equipo</h2>
                    <p>Gestiona clientes, operaciones y el trabajo diario de tu organización.</p>
                </div>
                <span class="access-choice__cta">Entrar al CRM <span aria-hidden="true">→</span></span>
            </a>

            <a href="<?php echo s(app_path('portal.php')); ?>" class="access-choice access-choice--client">
                <span class="access-choice__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                </span>
                <div class="access-choice__content">
                    <p class="access-choice__label">Para clientes</p>
                    <h2>Portal de clientes</h2>
                    <p>Consulta documentos, proyectos y comunicaciones compartidas contigo.</p>
                </div>
                <span class="access-choice__cta">Abrir mi portal <span aria-hidden="true">→</span></span>
            </a>
        </section>

        <?php if ($landing_hook_manager !== null && method_exists($landing_hook_manager, 'do_hook')): ?>
            <section class="access-home__extensions" aria-label="Información adicional">
                <?php $landing_hook_manager->do_hook('public_home_cards'); ?>
            </section>
        <?php endif; ?>

        <footer class="access-home__footer">Acceso seguro para usuarios autorizados</footer>
    </main>

    <style>
        .access-home { min-height: 100dvh; margin: 0; color: #152238; background: #f5f7fb; font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        .access-home::before { content: ""; position: fixed; inset: 0; pointer-events: none; background: radial-gradient(circle at 12% 4%, rgba(198, 51, 43, .10), transparent 25rem), radial-gradient(circle at 89% 94%, rgba(24, 61, 111, .10), transparent 28rem); }
        .access-home__main { position: relative; z-index: 1; box-sizing: border-box; width: min(100% - 2.5rem, 68rem); min-height: 100dvh; margin: 0 auto; padding: 2rem 0 1.75rem; display: flex; flex-direction: column; }
        .access-home__brand { display: inline-flex; align-items: center; gap: .65rem; color: #24344d; font-size: .94rem; font-weight: 750; letter-spacing: -.01em; }
        .access-home__logo { width: 2rem; height: 2rem; object-fit: contain; }
        .access-home__intro { max-width: 39rem; margin: auto 0 2.75rem; padding-top: 4.5rem; }
        .access-home__eyebrow { margin: 0 0 .9rem; color: #be332c; font-size: .76rem; font-weight: 800; letter-spacing: .11em; text-transform: uppercase; }
        .access-home__intro h1 { max-width: 34rem; margin: 0; color: #142039; font-size: clamp(2.35rem, 5vw, 4.25rem); font-weight: 780; letter-spacing: -.06em; line-height: .98; text-wrap: balance; }
        .access-home__intro > p:last-child { max-width: 35rem; margin: 1.2rem 0 0; color: #60708a; font-size: 1.06rem; line-height: 1.65; }
        .access-home__choices { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; }
        .access-choice { min-height: 17rem; box-sizing: border-box; display: flex; flex-direction: column; padding: 1.7rem; border: 1px solid #dfe5ee; border-radius: 1rem; background: rgba(255,255,255,.88); box-shadow: 0 18px 42px -34px rgba(27, 48, 78, .48); color: inherit; text-decoration: none; transition: transform .22s ease, border-color .22s ease, box-shadow .22s ease, background .22s ease; }
        .access-choice:hover { transform: translateY(-4px); border-color: #c9d3e0; background: #fff; box-shadow: 0 24px 44px -28px rgba(27, 48, 78, .28); }
        .access-choice:focus-visible { outline: 3px solid rgba(190, 51, 44, .35); outline-offset: 4px; }
        .access-choice:active { transform: translateY(-1px); }
        .access-choice__icon { display: inline-flex; align-items: center; justify-content: center; width: 3rem; height: 3rem; border-radius: .8rem; background: #f1f4f8; color: #314867; }
        .access-choice--client .access-choice__icon { background: #fdf0ef; color: #be332c; }
        .access-choice__icon svg { width: 1.55rem; height: 1.55rem; }
        .access-choice__content { margin-top: 2rem; }
        .access-choice__label { margin: 0 0 .5rem; color: #7a8799; font-size: .75rem; font-weight: 750; letter-spacing: .08em; text-transform: uppercase; }
        .access-choice h2 { margin: 0; color: #152238; font-size: 1.55rem; letter-spacing: -.04em; line-height: 1.15; }
        .access-choice__content > p:last-child { max-width: 28rem; margin: .85rem 0 0; color: #60708a; font-size: .97rem; line-height: 1.55; }
        .access-choice__cta { margin-top: auto; padding-top: 1.6rem; color: #254a73; font-size: .9rem; font-weight: 750; }
        .access-choice--client .access-choice__cta { color: #ad302a; }
        .access-choice__cta span { display: inline-block; margin-left: .35rem; transition: transform .2s ease; }
        .access-choice:hover .access-choice__cta span { transform: translateX(4px); }
        .access-home__extensions { margin-top: 1.25rem; }
        .access-home__footer { margin-top: 2.5rem; color: #8a96a7; font-size: .78rem; }
        @media (max-width: 640px) { .access-home__main { width: min(100% - 2rem, 34rem); padding-top: 1.35rem; } .access-home__intro { margin-top: 4.5rem; padding-top: 0; } .access-home__intro h1 { font-size: 2.6rem; } .access-home__choices { grid-template-columns: 1fr; } .access-choice { min-height: 14rem; } .access-home__footer { margin-top: 1.8rem; } }
    </style>
</body>
</html>
