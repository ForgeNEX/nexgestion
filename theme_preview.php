<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

use App\Themes\ThemeManager;
use App\Themes\ThemeSchema;
use App\Themes\ThemeStudioService;
use App\Modulos\GestorModulos;

$currentUser = auth_get_current_user($pdo);
if (!$currentUser) {
    http_response_code(401);
    exit('Sesión requerida.');
}
$groupId = isset($currentUser['group_id']) ? (int) $currentUser['group_id'] : null;
$moduleManager = new GestorModulos($pdo, __DIR__);
if (!$moduleManager->tienePermiso('crm_core', 'configuracion_temas.ver', $groupId)) {
    http_response_code(403);
    exit('Sin permiso para previsualizar temas.');
}

$slug = strtolower(trim((string) ($_GET['slug'] ?? '')));
$preset = strtolower(trim((string) ($_GET['preset'] ?? 'enterprise')));
if (!ThemeSchema::hasPreset($preset) || $preset === 'legacy-default') {
    $preset = 'enterprise';
}

$manager = new ThemeManager(__DIR__ . '/themes');
$useDraft = (string) ($_GET['draft'] ?? '') === '1';
$theme = null;
if ($useDraft) {
    $studio = new ThemeStudioService(__DIR__ . '/themes', __DIR__ . '/storage/theme-studio');
    $draft = $studio->draft($slug);
    if (is_array($draft)) {
        $theme = $draft;
        $theme['resolved'] = (new \App\Themes\ThemeResolver())->resolve($draft);
    }
}
if (!is_array($theme)) {
    $theme = $manager->resolveThemeWithPreset($slug, $preset);
}
$resolved = is_array($theme['resolved']['tokens'] ?? null) ? $theme['resolved']['tokens'] : [];
$css = $manager->compileThemeCss($theme);
$name = htmlspecialchars((string) ($theme['name'] ?? 'Tema'), ENT_QUOTES, 'UTF-8');
$presetLabel = htmlspecialchars($preset, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="es" data-ds-v2="1" data-ds-theme="<?php echo htmlspecialchars($slug, ENT_QUOTES, 'UTF-8'); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Preview · <?php echo $name; ?></title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_asset_url('assets/css/theme-fonts-local.css?v=1'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_asset_url('assets/css/theme-runtime-v2.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <style>
        <?php echo $css; ?>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: var(--ds-semantic-content-primary);
            background:
                radial-gradient(circle at 85% 0%, color-mix(in srgb, var(--ds-semantic-action-primary) 18%, transparent), transparent 34%),
                var(--ds-semantic-surface-canvas);
            font-family: var(--ds-primitive-typography-body-fontfamily), system-ui, sans-serif;
        }
        button, input { font: inherit; }
        .lab-shell { min-height: 720px; display: grid; grid-template-columns: 210px 1fr; gap: var(--ds-primitive-spacing-md); padding: var(--ds-primitive-spacing-md); }
        .lab-nav, .lab-card, .lab-table, .lab-form {
            border: 1px solid color-mix(in srgb, var(--ds-semantic-border-default) 28%, transparent);
            background: var(--ds-semantic-surface-card);
            border-radius: var(--ds-primitive-rounded-lg);
            box-shadow: var(--ds-primitive-shadow-md, none);
        }
        .lab-nav { padding: var(--ds-primitive-spacing-md); display: flex; flex-direction: column; gap: 8px; }
        .lab-brand { font-family: var(--ds-primitive-typography-display-fontfamily), sans-serif; font-weight: 800; font-size: 18px; margin: 4px 4px 22px; }
        .lab-nav a { color: inherit; text-decoration: none; padding: 10px 12px; border-radius: var(--ds-primitive-rounded-md); font-size: 13px; }
        .lab-nav a.active { background: var(--ds-semantic-action-primary); color: var(--ds-semantic-content-inverse); }
        .lab-main { min-width: 0; }
        .lab-header { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: var(--ds-primitive-spacing-lg); }
        h1 { margin: 0; font-family: var(--ds-primitive-typography-display-fontfamily), sans-serif; letter-spacing: -0.03em; font-size: clamp(27px, 4vw, 44px); }
        .lab-kicker { margin: 0 0 6px; color: var(--ds-semantic-content-secondary); font: 700 10px/1 var(--ds-primitive-typography-label-fontfamily), monospace; letter-spacing: .16em; text-transform: uppercase; }
        .lab-button { border: 1px solid var(--ds-semantic-action-primary); background: var(--ds-semantic-action-primary); color: var(--ds-semantic-content-inverse); padding: 11px 16px; border-radius: var(--ds-primitive-rounded-md); font-weight: 700; cursor: pointer; }
        .lab-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--ds-primitive-spacing-md); }
        .lab-card { padding: var(--ds-primitive-spacing-md); }
        .lab-card strong { display: block; font: 700 28px/1 var(--ds-primitive-typography-display-fontfamily), sans-serif; margin: 18px 0 8px; }
        .lab-card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .lab-card [data-ds-accent-role="badge"] { display: inline-flex; align-items: center; font-size: 10px; font-weight: 700; }
        .lab-card [data-ds-component="progress"] { margin-top: 14px; }
        .lab-muted { color: var(--ds-semantic-content-secondary); font-size: 12px; }
        .lab-workspace { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(250px, .8fr); gap: var(--ds-primitive-spacing-md); margin-top: var(--ds-primitive-spacing-md); }
        .lab-table { overflow: hidden; }
        .lab-row { display: grid; grid-template-columns: 1.4fr .8fr .6fr; gap: 12px; padding: 14px 16px; border-bottom: 1px solid color-mix(in srgb, var(--ds-semantic-border-default) 18%, transparent); font-size: 12px; }
        .lab-row.head { color: var(--ds-semantic-content-secondary); font: 700 10px/1 var(--ds-primitive-typography-label-fontfamily), monospace; text-transform: uppercase; }
        .lab-form { padding: var(--ds-primitive-spacing-md); }
        .lab-form label { display: block; color: var(--ds-semantic-content-secondary); font-size: 11px; margin: 14px 0 6px; }
        .lab-form input { width: 100%; border: 1px solid color-mix(in srgb, var(--ds-semantic-border-default) 35%, transparent); color: inherit; background: var(--ds-semantic-surface-canvas); padding: 10px 12px; border-radius: var(--ds-primitive-rounded-md); outline: none; }
        .lab-form input:focus { border-color: var(--ds-semantic-action-focus); box-shadow: 0 0 0 3px color-mix(in srgb, var(--ds-semantic-action-focus) 20%, transparent); }
        body[data-preset="editorial"] .lab-grid { grid-template-columns: 1.4fr .8fr .8fr; }
        body[data-preset="editorial"] .lab-card:first-child { grid-row: span 2; }
        body[data-preset="industrial"] .lab-shell, body[data-preset="terminal"] .lab-shell { grid-template-columns: 150px 1fr; }
        body[data-preset="industrial"] .lab-row, body[data-preset="terminal"] .lab-row { padding-block: 9px; }
        body[data-preset="glass"] .lab-nav, body[data-preset="glass"] .lab-card, body[data-preset="glass"] .lab-table, body[data-preset="glass"] .lab-form { background: color-mix(in srgb, var(--ds-semantic-surface-card) 78%, transparent); backdrop-filter: blur(var(--ds-primitive-effects-blur)); }
        body[data-preset="minimal"] .lab-nav, body[data-preset="minimal"] .lab-card, body[data-preset="minimal"] .lab-table, body[data-preset="minimal"] .lab-form { border-inline: 0; }
        @media (max-width: 720px) { .lab-shell { grid-template-columns: 1fr; } .lab-nav { display: none; } .lab-grid, .lab-workspace { grid-template-columns: 1fr; } }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; } }
    </style>
</head>
<body data-preset="<?php echo $presetLabel; ?>">
<div class="lab-shell">
    <nav class="lab-nav" aria-label="Navegación de muestra">
        <div class="lab-brand"><?php echo $name; ?></div>
        <a class="active" href="#">Resumen</a><a href="#">Clientes</a><a href="#">Operaciones</a><a href="#">Informes</a>
    </nav>
    <main class="lab-main">
        <header class="lab-header">
            <div><p class="lab-kicker"><?php echo $presetLabel; ?> · design system v2</p><h1>Centro de operaciones</h1></div>
            <button class="lab-button" type="button">Nueva oportunidad</button>
        </header>
        <section class="lab-grid" aria-label="Indicadores">
            <article class="lab-card" data-ds-accent="info"><div class="lab-card-head"><span class="lab-muted">Pipeline activo</span><span data-ds-accent-role="badge">Cartera</span></div><strong data-ds-accent-role="value">€248K</strong><span class="lab-muted">+12,8% este mes</span></article>
            <article class="lab-card" data-ds-accent="success"><div class="lab-card-head"><span class="lab-muted">Conversión</span><span data-ds-accent-role="badge">Buena ratio</span></div><strong data-ds-accent-role="value">34%</strong><span class="lab-muted">Objetivo 38%</span><div data-ds-component="progress"><span data-ds-accent-role="indicator" style="display:block;width:81%"></span></div></article>
            <article class="lab-card" data-ds-accent="warning"><div class="lab-card-head"><span class="lab-muted">Tareas críticas</span><span data-ds-accent-role="badge">Hoy</span></div><strong data-ds-accent-role="value">08</strong><span class="lab-muted">3 vencen hoy</span></article>
        </section>
        <section class="lab-workspace">
            <div class="lab-table" role="table" aria-label="Oportunidades">
                <div class="lab-row head" role="row"><span>Cuenta</span><span>Estado</span><span>Valor</span></div>
                <div class="lab-row" role="row"><span>Atelier Norte</span><span>Propuesta</span><strong>€48.000</strong></div>
                <div class="lab-row" role="row"><span>Orbital Systems</span><span>Negociación</span><strong>€72.500</strong></div>
                <div class="lab-row" role="row"><span>Grupo Meridian</span><span>Calificación</span><strong>€31.900</strong></div>
            </div>
            <form class="lab-form"><p class="lab-kicker">Ficha rápida</p><label for="company">Empresa</label><input id="company" value="Atelier Norte"><label for="owner">Responsable</label><input id="owner" value="Marina Costa"></form>
        </section>
    </main>
</div>
<script>
(() => {
    const variableMap = {
        color_primary: ['--ds-primitive-colors-primary', '--ds-semantic-content-primary', '--ds-semantic-action-primary-hover'],
        color_secondary: ['--ds-primitive-colors-secondary', '--ds-semantic-content-secondary'],
        color_tertiary: ['--ds-primitive-colors-tertiary', '--ds-semantic-action-primary', '--ds-semantic-action-focus'],
        color_neutral: ['--ds-primitive-colors-neutral', '--ds-semantic-surface-canvas', '--ds-semantic-surface-sunken'],
        color_surface: ['--ds-primitive-colors-surface', '--ds-semantic-surface-card', '--ds-semantic-surface-elevated'],
        color_on_primary: ['--ds-primitive-colors-on-primary', '--ds-semantic-content-inverse'],
        status_success: ['--ds-semantic-status-success'],
        status_success_surface: ['--ds-semantic-status-success-surface'],
        status_success_border: ['--ds-semantic-status-success-border'],
        status_warning: ['--ds-semantic-status-warning'],
        status_warning_surface: ['--ds-semantic-status-warning-surface'],
        status_warning_border: ['--ds-semantic-status-warning-border'],
        status_danger: ['--ds-semantic-status-danger', '--ds-semantic-action-destructive'],
        status_danger_surface: ['--ds-semantic-status-danger-surface'],
        status_danger_border: ['--ds-semantic-status-danger-border'],
        status_info: ['--ds-semantic-status-info'],
        status_info_surface: ['--ds-semantic-status-info-surface'],
        status_info_border: ['--ds-semantic-status-info-border'],
        status_special: ['--ds-semantic-status-special'],
        status_special_surface: ['--ds-semantic-status-special-surface'],
        status_special_border: ['--ds-semantic-status-special-border'],
        data_series_1: ['--ds-semantic-data-series-1', '--ds-component-chart-seriesprimary'],
        data_series_2: ['--ds-semantic-data-series-2', '--ds-component-chart-seriessecondary'],
        data_series_3: ['--ds-semantic-data-series-3', '--ds-component-chart-seriespositive'],
        data_series_4: ['--ds-semantic-data-series-4', '--ds-component-chart-seriesattention'],
        data_series_5: ['--ds-semantic-data-series-5', '--ds-component-chart-seriesnegative'],
        data_grid: ['--ds-semantic-data-grid', '--ds-component-chart-grid'],
        data_axis: ['--ds-semantic-data-axis', '--ds-component-chart-axis'],
        sidebar_icon_color: ['--ds-component-sidebar-iconcolor'],
        font_display: ['--ds-primitive-typography-display-fontfamily'],
        font_body: ['--ds-primitive-typography-body-fontfamily'],
        font_label: ['--ds-primitive-typography-label-fontfamily'],
        radius_sm: ['--ds-primitive-rounded-sm'],
        radius_md: ['--ds-primitive-rounded-md'],
        radius_lg: ['--ds-primitive-rounded-lg'],
        radius_xl: ['--ds-primitive-rounded-xl']
    };
    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin) return;
        const data = event.data || {};
        if (data.type !== 'theme-studio-preview' || !data.fields || typeof data.fields !== 'object') return;
        Object.entries(data.fields).forEach(([field, value]) => {
            (variableMap[field] || []).forEach((variable) => document.documentElement.style.setProperty(variable, String(value || '')));
        });
        if (data.preset) document.body.dataset.preset = String(data.preset);
    });
})();
</script>
</body>
</html>
