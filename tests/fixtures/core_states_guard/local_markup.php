<?php
declare(strict_types=1);

$hasFilters = true;
$coreState = [
    'kind' => $hasFilters ? 'no_results' : 'empty',
    'message' => 'Sin resultados.',
    'region' => 'table',
];
include __DIR__ . '/../../../views/partials/core_state.php';
?>
<div class="w-12 h-12 bg-neutral rounded-md flex items-center justify-center">
    <span>No hay datos</span>
</div>
