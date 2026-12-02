<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = [];
$views = [
    'tareas' => [
        'file' => (string) file_get_contents($root . '/modules/correduria_seguros/views/tareas.php'),
        'region' => '#cs-tareas-region',
        'navigable' => 4,
        'metrics' => [
            'tareas_pendientes' => ["'label' => 'Pendientes'", "'value' => (string)\$kPend", "'tone' => 'neutral'", "'w' => 'abiertas'"],
            'tareas_vencidas' => ["'label' => 'Vencidas'", "'value' => (string)\$kVenc", "'tone' => 'danger'", "'w' => 'vencidas'"],
            'tareas_hoy' => ["'label' => 'Para hoy'", "'value' => (string)\$kHoy", "'tone' => 'warning'", "'w' => 'hoy'"],
            'tareas_completadas_semana' => ["'label' => 'Completadas (semana)'", "'value' => (string)\$kSem", "'tone' => 'success'", "'w' => 'comp_semana'"],
        ],
    ],
    'campanas' => [
        'file' => (string) file_get_contents($root . '/modules/correduria_seguros/views/campanas.php'),
        'region' => '#cs-cam-region',
        'navigable' => 3,
        'metrics' => [
            'campanas_enviando' => ["'label' => 'Enviando ahora'", "'value' => (string)\$kEnviando", "'tone' => 'neutral'", "'st' => 'enviando'"],
            'campanas_programadas' => ["'label' => 'Programadas'", "'value' => (string)\$kProg", "'tone' => 'neutral'", "'st' => 'programada'"],
            'campanas_enviadas_mes' => ["'label' => 'Enviadas este mes'", "'value' => (string)\$kMes", "'tone' => 'neutral'", "'st' => 'enviada'"],
            'campanas_apertura_media' => ["'label' => 'Apertura media'", "\$kOpen !== null && \$kOpen !== false", "'tone' => 'neutral'", 'cs_pct((float)$kOpen)'],
            'campanas_click_medio' => ["'label' => 'Click medio'", "\$kClick !== null && \$kClick !== false", "'tone' => 'neutral'", 'cs_pct((float)$kClick)'],
        ],
    ],
];

foreach ($views as $slug => $contract) {
    $source = $contract['file'];
    $start = strpos($source, '$coreKpis = [');
    $end = strpos($source, '<?php echo cs_chips($chips', $start === false ? 0 : $start);
    $block = $start !== false && $end !== false ? substr($source, $start, $end - $start) : '';
    if ($block === '') {
        $failures[] = "{$slug}: falta el bloque declarativo CoreKpiCard.";
        continue;
    }

    if (!str_contains($source, "include __DIR__ . '/../../../views/partials/core_kpi_card.php'")) {
        $failures[] = "{$slug}: no incluye el partial oficial CoreKpiCard.";
    }
    if (!str_contains($source, "array_unique([...\$remove, 'partial'])")) {
        $failures[] = "{$slug}: los enlaces fallback deben omitir partial=table.";
    }
    if (str_contains($source, 'cs_kpis(')) {
        $failures[] = "{$slug}: permanece el helper local cs_kpis().";
    }

    foreach ($contract['metrics'] as $id => $fields) {
        if (!str_contains($block, "'id' => '{$id}'")) {
            $failures[] = "{$slug}: falta el ID estable {$id}.";
        }
        foreach (array_slice($fields, 0, 3) as $field) {
            if (!str_contains($block, $field)) {
                $failures[] = "{$slug}/{$id}: falta {$field}.";
            }
        }
        if (count($fields) > 3 && !str_contains($block, $fields[3])) {
            $failures[] = "{$slug}/{$id}: perdió su filtro o cálculo de dominio.";
        }
    }

    if (substr_count($block, "'target' => '{$contract['region']}'") !== $contract['navigable']
        || substr_count($block, "'swap' => 'outerHTML'") !== $contract['navigable']
        || substr_count($block, "'href' => \$fallbackUrlFn(") !== $contract['navigable']) {
        $failures[] = "{$slug}: enlaces CoreKpiCard deben preservar href, target y outerHTML.";
    }
}

$campaignBlock = substr(
    $views['campanas']['file'],
    strpos($views['campanas']['file'], '$coreKpis = ['),
    strpos($views['campanas']['file'], '<?php echo cs_chips($chips') - strpos($views['campanas']['file'], '$coreKpis = [')
);
foreach (['campanas_apertura_media', 'campanas_click_medio'] as $id) {
    $metricStart = strpos($campaignBlock, "'id' => '{$id}'");
    $metricEnd = strpos($campaignBlock, "\n      ],", $metricStart === false ? 0 : $metricStart);
    $metric = $metricStart !== false && $metricEnd !== false ? substr($campaignBlock, $metricStart, $metricEnd - $metricStart) : '';
    if ($metric === '' || str_contains($metric, "'href' =>") || str_contains($metric, "'hx' =>")) {
        $failures[] = "{$id}: la tasa informativa no debe inventar navegación.";
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Tareas y Campañas usan CoreKpiCard con tonos, filtros y fallbacks conservados.\n";
