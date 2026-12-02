<?php

declare(strict_types=1);

$campaigns = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/campanas.php');
$tasks = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/views/tareas.php');
$helpers = (string)file_get_contents(__DIR__ . '/../helpers.php');
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$expect(str_contains($campaigns, "ui_badge_skin_classes(\$nDest > 0 ? 'special' : 'neutral', 'soft')"), 'Campañas debe conservar su cápsula y derivar tono del contador de destinatarios al core.');
$expect(str_contains($campaigns, "\$nDest = (int)\$c['recipient_count']") && str_contains($campaigns, "<?php echo \$nDest; ?>"), 'Campañas conserva el recuento entero y el valor mostrado.');
$expect(str_contains($tasks, "ui_badge_skin_classes(\$key === 'vencidas' ? 'danger' : 'neutral', 'soft')"), 'Tareas debe usar tonos de peligro/neutral para contadores vencidos/restantes.');
$expect(str_contains($tasks, '<?php echo count($items); ?>') && str_contains($tasks, "\$key === 'vencidas'"), 'Tareas conserva el total por grupo y la condición de vencimiento.');
$expect(str_contains($helpers, 'function ui_badge_skin_classes('), 'Los contadores usan el accesor oficial que preserva su geometría local.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: contadores de Campañas y Tareas conservan datos/geometría y delegan el tono al core.\n";
