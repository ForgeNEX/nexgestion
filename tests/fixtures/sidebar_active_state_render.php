<?php

declare(strict_types=1);

/**
 * Fixture mínima para renderizar views/partials/sidebar_clickup_panel.php
 * FUERA del orquestador (sin PDO/GestorModulos) con VARIAS entradas de
 * navegación, incluidas las dos que tienen alias de vista activa (`gestion` y
 * `formularios_submissions`, ClickupSidebarCatalog::ACTIVE_VIEW_ALIASES).
 *
 * Usada por tests/sidebar_clickup_active_state_runtime_test.js para montar el
 * markup REAL en jsdom y comprobar que el runtime __clickupSidebarActiveState
 * -extraído por bytes de views/sidebar_clickup.php, no reescrito- sigue
 * marcando la vista activa tras un swap HTMX y tras un popstate.
 */

require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../src/UI/ClickupSidebarCatalog.php';
require_once __DIR__ . '/../../src/UI/LineMdSidebarIcons.php';

use App\UI\ClickupSidebarCatalog;
use App\UI\LineMdSidebarIcons;

$active_view = 'dashboard';
$iconos_menu = [];
$default_icon = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>';

// Mismo contrato mínimo de closures que views/sidebar_clickup.php.
$clickupEntryLink = function (array $entry): array {
    $viewId = (string) ($entry['view'] ?? '');
    $entryUrl = trim((string) ($entry['url'] ?? '')) ?: ('router.php?view=' . urlencode($viewId));
    $fullPageUrl = trim((string) ($entry['_full_page_url'] ?? '')) ?: ('admin.php?view=' . urlencode($viewId));

    return [
        'url' => $entryUrl,
        'push_url' => $fullPageUrl,
        'skip_htmx' => false,
        'opens_floating' => false,
        'floating_title' => '',
    ];
};

$clickupActionLink = function (array $entry): array {
    $url = (string) ($entry['url'] ?? '');

    return ['url' => $url, 'push_url' => $url, 'skip_htmx' => false];
};

$panelEntryFor = static function (string $viewId, string $title): array {
    return [
        'view' => $viewId,
        'title' => $title,
        'url' => '',
        '_panel_is_mount' => false,
        '_panel_mount_path' => '',
        '_panel_subgroup' => '',
        '_panel_badge' => 0,
        '_panel_count' => null,
    ];
};

$context_groups = [[
    'key' => 'grupo_test',
    'label' => 'Grupo test',
    'icon' => 'dashboard',
    'family' => 'core',
    'items' => [
        $panelEntryFor('dashboard', 'Dashboard'),
        $panelEntryFor('clientes', 'Clientes'),
        $panelEntryFor('gestion', 'Gestión'),
        $panelEntryFor('formularios_submissions', 'Formularios'),
    ],
    'actions' => [],
    'action_mounts' => [],
]];

include __DIR__ . '/../../views/partials/sidebar_clickup_panel.php';
