<?php

$root = dirname(__DIR__);
$index = json_decode((string) file_get_contents($root . '/assets/guides/index.json'), true);
if (!is_array($index['guides'] ?? null)) {
    fwrite(STDERR, "Índice de guías inválido.\n");
    exit(1);
}
foreach (['dashboard', 'clientes', 'prospectos', 'tareas'] as $guideId) {
    $guide = $index['guides'][$guideId] ?? null;
    $path = $root . '/assets/guides/' . (string) ($guide['file'] ?? '');
    if (!is_array($guide) || ($guide['onboarding'] ?? false) !== true || !is_file($path)) {
        fwrite(STDERR, "Guía de onboarding incompleta: {$guideId}.\n");
        exit(1);
    }
}
$action = (string) file_get_contents($root . '/actions/onboarding/save_state.php');
if (!str_contains($action, 'crm_guided_onboarding_v1') || str_contains($action, 'INSERT INTO settings')) {
    fwrite(STDERR, "La persistencia de onboarding no es exclusivamente personal.\n");
    exit(1);
}
$router = (string) file_get_contents($root . '/router.php');
if (!str_contains($router, "view === 'onboarding'") || !str_contains($router, "'onboarding' => true")) {
    fwrite(STDERR, "El contrato de ruta o catálogo de onboarding no está registrado.\n");
    exit(1);
}
echo "onboarding guided contract: OK\n";
