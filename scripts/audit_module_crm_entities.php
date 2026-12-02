<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$modulesPath = $root . DIRECTORY_SEPARATOR . 'modules';

if (!is_dir($modulesPath)) {
    fwrite(STDERR, "No se encontró carpeta modules.\n");
    exit(1);
}

$regexBadTable = '/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+[`"]?([a-zA-Z0-9_]*(clients?|clientes?|prospects?|leads?|customers?)[a-zA-Z0-9_]*)/i';
$regexGoodRef = '/\b(client_id|prospect_id)\b/i';
$ignoreTables = [
    'broker_simulacion_clientes',
    'col_clientes_rel',
    'mod_clientes_peludos_states',
    'mod_clientes_peludos_tags',
    'mod_clientes_peludos_breeds',
    'mod_clientes_peludos_pets',
    'mod_clientes_peludos_historial',
    'mod_clientes_peludos_agenda',
    'wp_connector_client_map',
    'mod_it_client_services',
    'mod_it_client_licenses',
    'mod_landing_builder_leads',
];

$scanFolders = ['db', 'actions', 'views', 'mounts', 'hooks', 'lib', 'public'];
$filesToScan = [];
foreach (glob($modulesPath . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) as $moduleDir) {
    foreach ($scanFolders as $folder) {
        $target = $moduleDir . DIRECTORY_SEPARATOR . $folder;
        if (!is_dir($target)) {
            continue;
        }
        $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target));
        foreach ($rii as $f) {
            if ($f->isFile()) {
                $filesToScan[] = $f->getPathname();
            }
        }
    }
}
$issues = [];
$refs = [];

foreach ($filesToScan as $path) {
    if (strpos($path, DIRECTORY_SEPARATOR . 'node_modules' . DIRECTORY_SEPARATOR) !== false) {
        continue;
    }
    if (!preg_match('/\.(sql|php)$/i', $path)) {
        continue;
    }
    $content = @file_get_contents($path);
    if (!is_string($content) || $content === '') {
        continue;
    }

    if (preg_match_all($regexBadTable, $content, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            $table = strtolower($m[1] ?? '');
            if ($table === '' || in_array($table, $ignoreTables, true)) {
                continue;
            }
            $issues[] = [$path, $table];
        }
    }
    if (preg_match($regexGoodRef, $content)) {
        $refs[] = $path;
    }
}

echo "=== Auditoría CRM entities en módulos externos ===\n";
echo "Módulos con referencias client_id/prospect_id: " . count(array_unique($refs)) . "\n";
echo "Posibles tablas locales de clientes/prospectos: " . count($issues) . "\n\n";

if (!$issues) {
    echo "OK: no se detectaron tablas sospechosas fuera de excepciones permitidas.\n";
    exit(0);
}

foreach ($issues as [$path, $table]) {
    $rel = str_replace($root . DIRECTORY_SEPARATOR, '', $path);
    echo "- {$table} :: {$rel}\n";
}

exit(2);
