<?php

$definition = new ListDefinition('guard_fixture', 'Guard', $columns);
$surface = new ListSurface('guard_fixture', contractVersion: 'v2');
$state = new ListState();
$result = new ListResult([], 0);
$coreListRowsMode = 'columns';
include __DIR__ . '/../../views/partials/core_list_complete.php';
