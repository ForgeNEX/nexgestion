<?php

declare(strict_types=1);

/**
 * Fixture mínima para renderizar views/partials/sidebar_clickup_panel.php
 * FUERA del orquestador (sin PDO/GestorModulos), con datos de control que
 * fuerzan la aparición de las dos pestañas (NAVEGACIÓN con contenido y
 * ACCIONES con una entrada `quick` y una `link`) en un grupo.
 *
 * Usado por tests/sidebar_clickup_panel_tabs_runtime_test.js para montar el
 * markup REAL (no una reescritura) en jsdom y comprobar el cableado Alpine,
 * no sólo la presencia de clases en el HTML.
 */

require_once __DIR__ . '/../../helpers.php';
require_once __DIR__ . '/../../src/UI/ClickupSidebarCatalog.php';
require_once __DIR__ . '/../../src/UI/LineMdSidebarIcons.php';

use App\UI\ClickupSidebarCatalog;
use App\UI\LineMdSidebarIcons;

$active_view = 'clientes';
$iconos_menu = [];
$default_icon = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>';

// Mismas dos closures que views/sidebar_clickup.php: el fixture no las
// reinventa, reproduce su contrato mínimo (url/push_url/skip_htmx) para que
// el partial real las consuma exactamente igual.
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
    $fullPageUrl = (string) ($entry['_full_page_url'] ?? '');

    return [
        'url' => $url,
        'push_url' => $fullPageUrl !== '' ? $fullPageUrl : $url,
        'skip_htmx' => false,
    ];
};

$context_groups = [[
    'key' => 'grupo_test',
    'label' => 'Grupo test',
    'icon' => 'dashboard',
    'family' => 'core',
    'items' => [[
        'view' => 'clientes',
        'title' => 'Clientes',
        'url' => '',
        '_panel_is_mount' => false,
        '_panel_mount_path' => '',
        '_panel_subgroup' => '',
        '_panel_badge' => 0,
        '_panel_count' => null,
    ]],
    'actions' => [
        [
            'type' => 'quick',
            'key' => 'cliente',
            'label' => 'Nuevo cliente',
            'icon' => 'user-plus',
        ],
        [
            'type' => 'link',
            'view' => 'clientes',
            'title' => 'Recientes',
            'icon' => 'clock-3',
            'url' => 'router.php?view=clientes&created_from=2026-01-01',
            '_full_page_url' => 'admin.php?view=clientes&created_from=2026-01-01',
        ],
    ],
    'action_mounts' => [],
]];

include __DIR__ . '/../../views/partials/sidebar_clickup_panel.php';
