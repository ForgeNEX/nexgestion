<?php

declare(strict_types=1);

/**
 * Fixture mínima para renderizar views/partials/sidebar_clickup_rail.php
 * FUERA del orquestador (sin PDO/GestorModulos), con un único grupo núcleo
 * `crm` (lote "un solo pin de CRM") y `$active_view` configurable por
 * argv[1] -por defecto 'dashboard'-.
 *
 * Usado por tests/sidebar_clickup_rail_brand_runtime_test.js para montar el
 * markup REAL del rail en jsdom y comprobar que el logo de marca
 * (.crm-brand-logo) es ahora un enlace navegable con nombre accesible, y que
 * se marca activo en el Dashboard igual que el resto de nodos que lee
 * window.__clickupSidebarActiveState (views/sidebar_clickup.php).
 */

require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../src/UI/ClickupSidebarCatalog.php';
require_once __DIR__ . '/../../src/UI/LineMdSidebarIcons.php';

use App\UI\ClickupSidebarCatalog;
use App\UI\LineMdSidebarIcons;

$active_view = isset($argv[1]) && trim((string) $argv[1]) !== '' ? (string) $argv[1] : 'dashboard';
$iconos_menu = [];
$default_icon = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>';

$current_user_name = 'Usuario de pruebas';
$current_user_avatar_url = '';
$current_group_name = 'Grupo de pruebas';
$sidebar_default_accent = '#cbd5e1';
$canClickupConfig = false;
$canClickupModules = false;
$canClickupApps = false;

// Mismas dos closures que views/sidebar_clickup.php: el fixture no las
// reinventa, reproduce su contrato mínimo para que el partial real las
// consuma exactamente igual.
$clickupGroupAccent = function (array $groupItems) use ($sidebar_default_accent): string {
    return $sidebar_default_accent;
};
$clickupGroupIcon = function (string $iconKey) use ($iconos_menu, $default_icon): string {
    $icon = LineMdSidebarIcons::forView($iconKey);
    if ($icon !== null) {
        return $icon;
    }
    $rawIcon = $iconos_menu[strtolower(trim($iconKey))] ?? $default_icon;

    return stripos($rawIcon, '<svg') !== false
        ? $rawIcon
        : ('<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">' . $rawIcon . '</svg>');
};

$context_groups = [[
    'key' => 'crm',
    'label' => 'CRM',
    'icon' => 'dashboard',
    'family' => 'core',
    'divider_before' => false,
    'items' => [[
        'view' => 'dashboard',
        'title' => 'Dashboard',
        'url' => '',
    ]],
]];

include __DIR__ . '/../../views/partials/sidebar_clickup_rail.php';
