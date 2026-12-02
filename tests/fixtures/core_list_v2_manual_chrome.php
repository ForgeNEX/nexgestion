<?php

$definition = new ListDefinition('guard_fixture', 'Guard', $columns);
$surface = new ListSurface('guard_fixture', contractVersion: 'v2');
$state = new ListState();
$result = new ListResult([], 0);
include __DIR__ . '/../../views/partials/core_table_filters_panel.php';
include __DIR__ . '/../../views/partials/core_list_complete.php';
