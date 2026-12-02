<?php

declare(strict_types=1);

$ui = (string)file_get_contents(__DIR__ . '/../modules/correduria_seguros/includes/ui.php');
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$expect(str_contains($ui, 'ui_badge_classes($is ? \'special\' : \'neutral\', \'soft\', \'xs\', true)'), 'El contador de pestaña debe usar tonos de selección y conservar tamaño/cápsula core.');
$expect(str_contains($ui, "isset(\$t['count']) ? '<span class=\"' . s(\$countBadge) . '\">' . (int)\$t['count']"), 'El contador conserva su opcionalidad y emite el valor entero.');
$expect(str_contains($ui, "hx-get=\"' . s(\$t['url'])") && str_contains($ui, "hx-target=\"' . s(\$target)") && str_contains($ui, "hx-swap=\"' . s(\$swap)"), 'cs_tabs conserva URL, target y swap HTMX.');
$expect(str_contains($ui, "\$push = \$swap === 'innerHTML'") && str_contains($ui, 'hx-push-url="true"'), 'cs_tabs conserva push-url solo para navegación innerHTML.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: cs_tabs compone insignias Core UI y conserva conteos y navegación HTMX.\n";
