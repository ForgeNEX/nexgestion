<?php

declare(strict_types=1);

$view = (string) file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/calendario.php');
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$expect(substr_count($view, "ui_button_classes('secondary', 'sm', true)") === 2, 'Anterior/siguiente usan enlaces secundarios compactos de icono.');
$expect(substr_count($view, "ui_button_classes('secondary', 'sm')") === 1, 'Hoy usa la primitiva secundaria compacta.');
$expect(substr_count($view, 'hx-target="#cs-cal-region" hx-swap="outerHTML"') === 3, 'Los tres enlaces conservan destino y swap HTMX.');
$expect(str_contains($view, "\$navUrl(\$prevY, \$prevM)") && str_contains($view, "\$navUrl(\$nextY, \$nextM)"), 'Anterior/siguiente conservan los parámetros del mes vecino.');
$expect(str_contains($view, "\$navUrl((int)date('Y'), (int)date('n'))"), 'Hoy conserva la fecha actual como destino.');
$expect(substr_count($view, "'partial' => 'cal'") === 1, 'El generador de URL conserva la carga parcial del calendario.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: navegación mensual usa el botón core y conserva URLs/HTMX.\n";
