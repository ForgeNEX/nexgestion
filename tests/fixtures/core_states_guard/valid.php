<?php
declare(strict_types=1);

$hasFilters = true;

$coreState = [
    'kind' => $hasFilters ? 'no_results' : 'empty',
    'message' => $hasFilters ? 'Sin resultados.' : 'Sin registros.',
    'region' => 'table',
];
include __DIR__ . '/../../../views/partials/core_state.php';

$coreState = [
    'kind' => 'error',
    'tone' => 'danger',
    'message' => 'No se pudo cargar la superficie.',
    'region' => 'panel',
];
include __DIR__ . '/../../../views/partials/core_state.php';
