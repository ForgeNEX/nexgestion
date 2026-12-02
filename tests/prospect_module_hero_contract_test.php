<?php

declare(strict_types=1);

$source = file_get_contents(__DIR__ . '/../views/prospectos.php');
if ($source === false) {
    fwrite(STDERR, "No se pudo leer views/prospectos.php\n");
    exit(1);
}

// MD4-200: la cabecera y el mini dashboard de área quedan fuera de
// `div[data-core-list="prospectos"]`, así que el bloque de la vista de lista se
// ancla en el punto donde empieza a construir sus URLs, antes de su markup.
$listStart = strpos($source, "\$list_base_url = 'router.php?view=prospectos&modo=lista';");
if ($listStart === false) {
    fwrite(STDERR, "No se encontró el bloque de lista de Prospectos\n");
    exit(1);
}

$listSource = substr($source, $listStart);
$followupStart = strpos($source, "if (\$modo === 'seguimiento')");
$followupEnd = $followupStart === false ? false : strpos($source, "if (\$modo === 'detalle')", $followupStart);
$followupSource = $followupStart === false
    ? ''
    : substr($source, $followupStart, $followupEnd === false ? null : $followupEnd - $followupStart);

$assertions = [
    'la lista declara el título del hero compartido' => str_contains($listSource, "\$moduleHeroTitle = 'Prospectos';"),
    'la lista incluye module_hero.php' => str_contains($listSource, "include __DIR__ . '/partials/module_hero.php';"),
    'la búsqueda sigue dentro de las acciones del hero' => str_contains($listSource, 'id="prospect-filter-search"'),
    'las acciones de Prospectos siguen disponibles' => str_contains($listSource, 'id="prospect-open-create"'),
    'se retiró el encabezado local duplicado' => !str_contains($listSource, 'text-3xl font-display font-bold tracking-tight text-primary uppercase truncate">Prospectos'),
    'el kanban declara el título del hero compartido' => str_contains($followupSource, "\$moduleHeroTitle = 'Kanban de prospectos';"),
    'el kanban incluye module_hero.php' => str_contains($followupSource, "include __DIR__ . '/partials/module_hero.php';"),
    'el kanban no conserva la cabecera local duplicada' => !str_contains($followupSource, 'text-3xl font-display font-bold tracking-tight text-primary uppercase truncate">Prospectos'),
];

$failed = false;
foreach ($assertions as $label => $ok) {
    if ($ok) {
        echo "[PASS] {$label}\n";
        continue;
    }
    $failed = true;
    echo "[FAIL] {$label}\n";
}

if ($failed) {
    exit(1);
}

echo "prospect_module_hero_contract_test: OK\n";
