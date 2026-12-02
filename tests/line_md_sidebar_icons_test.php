<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/UI/LineMdSidebarIcons.php';

use App\UI\LineMdSidebarIcons;

$views = [
    'dashboard', 'more', 'espacios', 'clientes', 'prospectos', 'calendario',
    'booking_panel', 'tareas', 'notas', 'whiteboards', 'tickets', 'media',
    'intranet', 'knowledge', 'formularios_submissions', 'gestion',
];

foreach ($views as $view) {
    $icon = LineMdSidebarIcons::forView($view);
    if (!is_string($icon)
        || !str_contains($icon, 'clickup-line-md-icon')
        || !str_contains($icon, 'clickup-line-md-stroke')
        || !str_contains($icon, 'pathLength="1"')
        || !str_contains($icon, '--clickup-line-md-order:0')
        || !preg_match('/--clickup-line-md-duration:([0-9.]+)ms/', $icon, $durationMatch)
        || !preg_match('/--clickup-line-md-stagger:([0-9.]+)ms/', $icon, $staggerMatch)
        || !str_contains($icon, 'aria-hidden="true"')) {
        fwrite(STDERR, "Line MD icon contract failed for {$view}.\n");
        exit(1);
    }

    preg_match_all('/clickup-line-md-stroke/', $icon, $strokeMatches);
    $strokeCount = count($strokeMatches[0]);
    $totalDuration = (float) $durationMatch[1]
        + (max(0, $strokeCount - 1) * (float) $staggerMatch[1]);
    if (abs($totalDuration - 900.0) > 0.01) {
        fwrite(STDERR, "Line MD timing must total 900ms for {$view}; got {$totalDuration}ms.\n");
        exit(1);
    }
}

$dashboard = LineMdSidebarIcons::forView('dashboard');
if (!str_contains((string) $dashboard, '--clickup-line-md-duration:300ms')
    || !str_contains((string) $dashboard, '--clickup-line-md-stagger:200ms')) {
    fwrite(STDERR, "Dashboard pilot timing must remain unchanged.\n");
    exit(1);
}

if (LineMdSidebarIcons::forView('external_module') !== null) {
    fwrite(STDERR, "External module icons must retain their declared glyph.\n");
    exit(1);
}

echo "line_md_sidebar_icons_test: OK\n";
