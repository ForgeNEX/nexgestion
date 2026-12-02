<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/modules/correduria_seguros/views/clientes.php');
$failures = [];
$kpiStart = strpos($view, '$coreKpis = [');
$kpiEnd = strpos($view, '<?php echo cs_chips($chips', $kpiStart === false ? 0 : $kpiStart);
$kpiBlock = $kpiStart !== false && $kpiEnd !== false ? substr($view, $kpiStart, $kpiEnd - $kpiStart) : '';

if ($kpiBlock === '') {
    $failures[] = 'No se encontró el bloque declarativo de KPI de Clientes.';
}

$metrics = [
    'clientes_activos' => ['Total activos', '$kActivos', "['st' => 'activo', 'p' => 1]", "['q','tp','ag','pr','pol']"],
    'clientes_particulares' => ['Particulares', '$kPart', "['tp' => 'particular', 'p' => 1]", "['q','st','ag','pr','pol']"],
    'clientes_empresas' => ['Empresas', '$kEmp', "['tp' => 'empresa', 'p' => 1]", "['q','st','ag','pr','pol']"],
    'clientes_sin_poliza' => ['Sin póliza activa', '$kSinPol', "['pol' => 'sin', 'p' => 1]", "['q','tp','st','ag','pr']"],
];

foreach ($metrics as $id => [$label, $value, $filter, $removedFilters]) {
    foreach ([
        "'id' => '{$id}'",
        "'label' => '{$label}'",
        "'value' => (string){$value}",
        "'href' => \$fallbackUrlFn({$filter}, {$removedFilters})",
        "'get' => \$urlFn({$filter}, {$removedFilters})",
    ] as $contract) {
        if (!str_contains($kpiBlock, $contract)) {
            $failures[] = "{$id} perdió el contrato: {$contract}";
        }
    }
}

if (substr_count($kpiBlock, "'target' => '#cs-cli-region'") !== 4
    || substr_count($kpiBlock, "'swap' => 'outerHTML'") !== 4) {
    $failures[] = 'Los cuatro KPI deben conservar su target y swap outerHTML.';
}
if (substr_count($kpiBlock, "'tone' => 'neutral'") !== 4
    || str_contains($kpiBlock, "'color' =>")
    || str_contains($kpiBlock, "'icon' =>")) {
    $failures[] = 'Los KPI deben usar tonos semánticos y no piel/color/iconos locales.';
}
if (!str_contains($view, "array_unique([...\$remove, 'partial'])")
    || !str_contains($view, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'")) {
    $failures[] = 'Falta CoreKpiCard o el fallback HTML sin el parámetro partial.';
}
if (str_contains($view, 'cs_kpis(')) {
    $failures[] = 'Clientes aún delega las tarjetas KPI en el wrapper local.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Clientes usa CoreKpiCard y conserva destinos, filtros HTMX, target y fallback.\n";
