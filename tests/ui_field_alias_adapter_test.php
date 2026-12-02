<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/ui_handwritten_criteria.php';
$baseDir = dirname(__DIR__);

$commentOnlyPhp = "<?php\n/** Example <input type=\"text\" class=\"manual\"> and <select class=\"manual\">. */\n// <textarea class=\"manual\">\n";
$commentTags = ui_guard_tags($commentOnlyPhp, ui_guard_field_tag_pattern());
$phpIslandAndRenderedTag = "<?php /** <input class=\"manual\"> */ ?>\n<input type=\"text\" class=\"manual\">";
$renderedTags = ui_guard_tags($phpIslandAndRenderedTag, ui_guard_field_tag_pattern());
if ($commentTags !== [] || count($renderedTags) !== 1 || $renderedTags[0]['line'] !== 2) {
    fwrite(STDERR, 'FAIL: las etiquetas mencionadas en comentarios PHP no son controles renderizados y las etiquetas HTML posteriores conservan offsets.' . PHP_EOL);
    exit(1);
}
$interventionView = (string) file_get_contents($baseDir . '/modules/ofta_tratamientos/views/intervencion.php');
$expectedDynamicSelect = <<<'PHP'
$h = '<select name="' . s($name) . '" class="' . ui_field_classes('select', 'sm', 'block') . ' ' . $ancho . '">';
PHP;
if (!str_contains($interventionView, $expectedDynamicSelect)) {
    fwrite(STDERR, 'FAIL: el selector de opciones generado por la vista de intervención debe emitir la variante select oficial.' . PHP_EOL);
    exit(1);
}

$files = [
    __DIR__ . '/fixtures/ui_field_alias_adapters.php',
    __DIR__ . '/fixtures/ui_field_alias_consumer.php',
    __DIR__ . '/fixtures/ui_field_alias_partial.php',
];
$adapters = ui_guard_field_adapter_names($files);
[$seen, $violations] = ui_guard_scan_fields_detailed($files, $baseDir, true);
$remaining = array_sum(array_map('count', $violations));

if ($adapters !== ['fixture_core_field', 'fixture_composed_field', 'fixture_variant_field'] || $seen !== 17 || $remaining !== 8) {
    fwrite(STDERR, 'FAIL: adaptadores directos/compuestos válidos deben excluirse y los aliases no demostrados deben seguir detectándose.' . PHP_EOL);
    fwrite(STDERR, 'Adaptadores: ' . implode(', ', $adapters) . "; vistos={$seen}; infractores={$remaining}" . PHP_EOL);
    exit(1);
}

echo "OK: sólo aliases anotados cuya salida conserva ui_field_classes() cuentan como adaptadores.\n";
echo "OK: el censo de campos ignora etiquetas citadas en comentarios PHP y conserva el marcado tras islas PHP.\n";
echo "OK: CoreFilePond cuenta como primitiva especializada; un upload nativo sin montaje sigue detectándose.\n";
