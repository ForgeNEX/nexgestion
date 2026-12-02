<?php

declare(strict_types=1);

$module = __DIR__ . '/../modules/correduria_seguros';
$ui = (string)file_get_contents($module . '/includes/ui.php');
$clientDetail = (string)file_get_contents($module . '/views/cliente_detalle.php');
$coreHelpers = (string)file_get_contents(__DIR__ . '/../helpers.php');
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$expect(str_contains($ui, "\$classes['tone'] = cs_badge_tone(\$token)")
    && str_contains($ui, "function_exists('ui_badge_skin_classes')")
    && str_contains($ui, "\$classes['badge'] = ui_badge_skin_classes(\$classes['tone'], 'soft')"), 'cs_color_classes debe convertir color de catálogo a tono y usar la skin core cuando está disponible.');
$expect(str_contains($ui, "\$classes = \$map[\$token] ?? \$map['slate']")
    && str_contains($ui, "'dot' =>")
    && str_contains($ui, "'text' =>"), 'El fallback de preview y los colores auxiliares de punto/icono permanecen disponibles.');
$expect(str_contains($clientDetail, "\$c['badge']")
    && !str_contains($clientDetail, "str_replace('50', '100', explode(' ', \$c['badge']))"), 'La ficha de cliente no debe extraer Tailwind de una badge para vestir un icon tile.');
$expect(str_contains($coreHelpers, 'function ui_badge_skin_classes('), 'La piel sin geometría consumida por el módulo existe en el core.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: cs_color_classes consume tono/skin Core UI y conserva colores auxiliares de preview e iconos.\n";
