<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string)file_get_contents($root . '/modules/correduria_seguros/views/campana_detalle.php');
$manifest = json_decode((string)file_get_contents($root . '/modules/correduria_seguros/manifest.json'), true);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$allSelectedCall = <<<'SOURCE'
ui_selected_attribute($rst === '', 'current')
SOURCE;
$statusSelectedCall = <<<'SOURCE'
ui_selected_attribute($rst === $k, 'current')
SOURCE;
$allManualState = <<<'SOURCE'
$rst === '' ? 'bg-slate-900
SOURCE;
$statusManualState = <<<'SOURCE'
$rst === $k ? 'bg-slate-900
SOURCE;
$allUrl = <<<'SOURCE'
$urlFn(['p' => 1], ['rst'])
SOURCE;
$statusUrl = <<<'SOURCE'
$urlFn(['rst' => $k, 'p' => 1])
SOURCE;

$assert(substr_count($view, $allSelectedCall) === 1, 'El filtro Todos declara su estado actual con la primitive del core.');
$assert(substr_count($view, $statusSelectedCall) === 1, 'Los filtros de estado declaran su estado actual con la primitive del core.');
$assert(substr_count($view, "ui_selectable_classes('chip')") === 2, 'Todos y los estados usan selectable chip.');
$assert(!str_contains($view, $allManualState) && !str_contains($view, $statusManualState), 'Los filtros ya no pintan a mano la selección.');
$assert(str_contains($view, $allUrl) && str_contains($view, $statusUrl), 'Las URLs siguen limpiando/estableciendo rst y reinician la página.');
$assert(substr_count($view, 'hx-target="#cs-camdet-region" hx-swap="outerHTML"') === 2, 'Ambos filtros conservan el swap outerHTML de la región.');
$assert(str_contains($view, 'cs_recipient_statuses()') && str_contains($view, 'empty($byStatus[$k])'), 'El catálogo visible sigue limitado a estados con destinatarios.');

$permissions = [];
foreach (($manifest['views'] ?? []) as $candidate) {
    if (($candidate['id'] ?? '') === 'correduria_campana_detalle') $permissions = $candidate['permissions'] ?? [];
}
$assert(in_array('ver', $permissions, true), 'La vista mantiene su permiso de lectura.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: filtros de destinatarios componen selectable y conservan rst, paginación, catálogo y HTMX.\n";
