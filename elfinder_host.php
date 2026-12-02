<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/config.php';
if (!CRM_INSTALLED) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

$currentUser = auth_get_current_user($pdo);
if (!$currentUser) {
    http_response_code(401);
    echo 'Unauthorized';
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$entityType = strtolower(trim((string) ($_GET['entity_type'] ?? '')));
$entityId = (int) ($_GET['entity_id'] ?? 0);
$lockContext = ((int) ($_GET['lock_context'] ?? 0)) === 1;
$folder = trim((string) ($_GET['folder'] ?? ''));
$folder = preg_replace('#[\\\\/]+#', '/', $folder ?? '');
$folder = trim((string) $folder, '/');
$lockFolder = ((int) ($_GET['lock_folder'] ?? 0)) === 1;
$pickerMode = ((int) ($_GET['picker'] ?? 0)) === 1;

// Use same-origin, versioned paths so reverse proxies cannot turn an HTTPS
// iframe asset into an HTTP stylesheet blocked by the page CSP, and browsers
// do not retain the pre-CSP elFinder theme response.
$efAssetBuild = max(
    (int) @filemtime(__FILE__),
    (int) @filemtime(__DIR__ . '/assets/css/elfinder-theme.css'),
    (int) @filemtime(__DIR__ . '/assets/vendor/elfinder-material-theme/css/theme.min.css'),
    1
);
$efAbsUrl = static function(string $path) use ($efAssetBuild): string {
    $url = app_path($path);
    if (!str_starts_with($url, '/')) {
        $url = '/' . ltrim($url, '/');
    }
    return $url . (str_contains($url, '?') ? '&' : '?') . 'build=' . rawurlencode((string) $efAssetBuild);
};


$connectorUrl = app_path('router.php?view=media&action=elfinder_connector');
$folderLabelsUrl = app_path('router.php?view=media&action=folder_labels');
if ($entityType !== '' && $entityId > 0) {
    $connectorUrl .= '&entity_type=' . rawurlencode($entityType);
    $connectorUrl .= '&entity_id=' . $entityId;
    $connectorUrl .= '&lock_context=' . ($lockContext ? '1' : '0');
}
if ($folder !== '') {
    $connectorUrl .= '&folder=' . rawurlencode($folder);
    $connectorUrl .= '&lock_folder=' . ($lockFolder ? '1' : '0');
}
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Medios</title>
    <link rel="stylesheet" href="<?php echo s(app_path('assets/vendor/jqueryui/jquery-ui.min.css?v=1')); ?>">
    <link rel="stylesheet" href="<?php echo s(app_path('assets/vendor/elfinder/css/elfinder.full.css')); ?>">
    <link id="elfinder-material-theme" rel="stylesheet" href="<?php echo s($efAbsUrl('assets/vendor/elfinder-material-theme/css/theme.min.css')); ?>">
    <link id="elfinder-crm-override" rel="stylesheet" href="<?php echo s($efAbsUrl('assets/css/elfinder-theme.css')); ?>">

    <style>
        :root {
            --color-primary: <?php echo s((string) COLOR_PRIMARY); ?>;
            --color-secondary: <?php echo s((string) COLOR_SECONDARY); ?>;
            --color-tertiary: <?php echo s((string) COLOR_TERTIARY); ?>;
            --color-neutral: <?php echo s((string) COLOR_NEUTRAL); ?>;
            --color-surface: <?php echo s((string) COLOR_SURFACE); ?>;
        }
        html, body { height: 100%; margin: 0; padding: 0; background: #fff; overflow: hidden; }
        #elfinder { height: 100%; margin: 0; padding: 0; }
    </style>
    <script src="<?php echo s(app_path('assets/vendor/requirejs/require.min.js?v=1')); ?>"></script>
    <script>
        (function () {
            var baseJs = <?php echo json_encode(rtrim(app_path('assets/vendor/elfinder/js'), '/'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
            require.config({
                baseUrl: baseJs,
                paths: {
                    'jquery': <?php echo json_encode(app_path('assets/vendor/jquery/jquery.min'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                    'jquery-ui': <?php echo json_encode(app_path('assets/vendor/jqueryui/jquery-ui.min'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                    'elfinder': 'elfinder.min'
                },
                waitSeconds: 20
            });
        })();

        define('elFinderConfig', {
            defaultOpts: {
                url: <?php echo json_encode($connectorUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
                lang: 'es',
                resizable: false,
                cssAutoLoad: false,
                // El tema Material y el override CRM se sirven mediante los
                // <link> estáticos del <head>. No usar `cssurls` ni
                // `changeTheme()`: elFinder concatena incluso rutas root-relative
                // con su baseUrl y produce /assets/vendor/elfinder/crm_dehesa/....
                uiOptions: {
                    toolbar: [
                        ['back', 'forward'],
                        ['mkdir', 'upload'],
                        ['open', 'quicklook', 'download'],
                        ['copy', 'cut', 'paste'],
                        ['rename', 'rm'],
                        ['search'],
                        ['view', 'sort']
                    ]
                },
                getFileCallback: <?php echo $pickerMode ? 'function(file){ try { window.parent.postMessage({ type: "nexgestion:elfinder:file", file: file || null }, "*"); } catch(e){} }' : 'null'; ?>
            },
            managers: { elfinder: {} }
        });

        require(['elfinder', 'elFinderConfig'], function (elfinderModule, config) {
            window.jQuery(function () {
                var cfg = (config && typeof config === 'object') ? config : {};
                var defaultOpts = (cfg.defaultOpts && typeof cfg.defaultOpts === 'object') ? cfg.defaultOpts : {};
                var managerOpts = (cfg.managers && cfg.managers.elfinder && typeof cfg.managers.elfinder === 'object') ? cfg.managers.elfinder : {};
                window.jQuery('#elfinder').elfinder(
                    window.jQuery.extend(true, { lang: 'es', resizable: false }, defaultOpts, managerOpts)
                );
                var instance = window.jQuery('#elfinder').elfinder('instance');
                var folderLabelsUrl = <?php echo json_encode($folderLabelsUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
                var labelRequest = null;
                var decorateEntityFolders = function () {
                    if (!instance || typeof instance.files !== 'function' || typeof instance.path !== 'function') {
                        return;
                    }
                    var candidates = {};
                    window.jQuery.each(instance.files(), function (hash, file) {
                        if (!file || file.mime !== 'directory') {
                            return;
                        }
                        var parts = String(instance.path(hash) || '').split('/');
                        if (parts.length < 3) {
                            return;
                        }
                        var relative = parts.slice(1).join('/');
                        if (/^(client|prospect|task|note|ticket)\/\d+$/.test(relative) || /^expenses\/\d{4}-\d{2}-\d{2}\/\d+$/.test(relative)) {
                            candidates[relative] = hash;
                        }
                    });
                    var paths = Object.keys(candidates);
                    if (!paths.length || labelRequest) {
                        return;
                    }
                    labelRequest = window.jQuery.getJSON(folderLabelsUrl, { paths: paths })
                        .done(function (response) {
                            var labels = response && response.labels ? response.labels : {};
                            window.jQuery.each(labels, function (relative, label) {
                                var hash = candidates[relative];
                                if (!hash || typeof label !== 'string' || label === '') {
                                    return;
                                }
                                var cwd = instance.cwdHash2Elm(hash);
                                cwd.find('.elfinder-cwd-filename').text(label).attr('title', label);
                                cwd.attr('title', label);
                                var nav = instance.navHash2Elm(hash);
                                nav.contents().filter(function () {
                                    return this.nodeType === Node.TEXT_NODE;
                                }).first().replaceWith(document.createTextNode(label));
                                nav.attr('title', label);
                            });
                        })
                        .always(function () {
                            labelRequest = null;
                        });
                };
                if (instance && typeof instance.bind === 'function') {
                    instance.bind('open add change', function () {
                        window.setTimeout(decorateEntityFolders, 0);
                    });
                    window.setTimeout(decorateEntityFolders, 120);
                }
                var fit = function () {
                    try {
                        window.jQuery('#elfinder').css({ width: '100%', height: '100%' });
                        if (instance && typeof instance.resize === 'function') {
                            instance.resize('100%', '100%');
                        }
                    } catch (e) {}
                };
                setTimeout(function () {
                    try { window.dispatchEvent(new Event('resize')); } catch (e) {}
                    fit();
                }, 60);
                window.addEventListener('resize', function () {
                    fit();
                });
            });
        }, function (error) {
            var box = document.createElement('pre');
            box.style.padding = '12px';
            box.style.margin = '0';
            box.style.color = '#b91c1c';
            box.style.font = '12px monospace';
            box.textContent = 'Error cargando elFinder: ' + (error && error.message ? error.message : 'desconocido');
            document.body.appendChild(box);
        });
    </script>
</head>
<body>
    <div id="elfinder"></div>
</body>
</html>
