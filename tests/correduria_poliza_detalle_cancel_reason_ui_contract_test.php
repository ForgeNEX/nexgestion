<?php

declare(strict_types=1);

$root = __DIR__ . '/../modules/correduria_seguros';
$view = (string) file_get_contents($root . '/views/poliza_detalle.php');
$shared = (string) file_get_contents($root . '/includes/ui.php');
$helpers = (string) file_get_contents($root . '/includes/helpers.php');
$manifest = json_decode((string) file_get_contents($root . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$actions = [];
foreach ($manifest['actions'] as $action) $actions[$action['id']] = $action;
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$expect(str_contains($view, "ui_field_classes('select', 'sm')"), 'El motivo dinámico usa la primitiva compacta select/sm.');
$expect(str_contains($view, "data-core-select onchange=\"window.__csPolCancelReason=this.value\""), 'El select dinámico monta CoreSelect y conserva el evento de selección.');
$expect(str_contains($view, "window.__csPolCancelReason = 'precio'"), 'El motivo sigue iniciando en precio.');
$expect(str_contains($view, "data.cancel_reason = window.__csPolCancelReason || 'otro'"), 'La acción usa el motivo elegido y mantiene fallback otro.');
$expect(str_contains($view, "if (status === 'cancelada') data.cancel_reason"), 'Solo las cancelaciones serializan cancel_reason.');
$expect(str_contains($shared, "window.CoreSelect.mount(ov)"), 'csConfirm monta controles CoreSelect añadidos dinámicamente.');
$expect(($actions['pol_status']['permission'] ?? null) === 'correduria_polizas.editar' && ($actions['pol_status']['methods'] ?? []) === ['POST'], 'pol_status mantiene permiso y método POST.');

foreach (['precio', 'competencia', 'siniestralidad', 'venta_bien', 'impago', 'fallecimiento', 'otro'] as $reason) {
    $expect(str_contains($helpers, "'{$reason}'"), "El catálogo de motivos conserva {$reason}.");
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: motivo dinámico monta CoreSelect y conserva estado, payload y permisos.\n";
