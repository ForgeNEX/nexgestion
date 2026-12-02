<?php

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$moduleRoot = $root . '/modules/energia';
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "energia_tarifas_uix_render_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec((string) file_get_contents($moduleRoot . '/db/install.sqlite.sql'));
$pdo->exec("INSERT INTO mod_energia_comercializadoras (nombre) VALUES ('Comercializadora fixture')");
$carrierId = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO mod_energia_tarifas (comercializadora_id, nombre, tipo_suministro, codigo_tarifa) VALUES ({$carrierId}, 'Tarifa fixture', 'electricidad', '2.0TD')");
$tariffId = (int) $pdo->lastInsertId();
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
require_once $moduleRoot . '/actions/_common.php';

$gestor_modulos = new class {
    public function tienePermiso(string $slug, string $permission, ?int $groupId = null): bool
    {
        return $slug === 'energia' && $permission === 'energia_tarifas.gestionar';
    }
};
$current_group_id = 1;
$module_action_result = null;
$_GET = [];
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
$warnings = [];
set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) return true;
    $warnings[] = $message;
    return true;
});
ob_start();
include $moduleRoot . '/views/tarifas.php';
$html = (string) ob_get_clean();
restore_error_handler();

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$assert($warnings === [], 'La vista de tarifas renderiza sin warnings: ' . implode(' | ', $warnings));

$document = new DOMDocument();
$previousLibxmlState = libxml_use_internal_errors(true);
$loaded = $document->loadHTML($html);
libxml_clear_errors();
libxml_use_internal_errors($previousLibxmlState);
$assert($loaded, 'El HTML renderizado se puede parsear.');
if ($loaded) {
    $xpath = new DOMXPath($document);
    $forms = $xpath->query('//form[@data-energia-tariff-form="1"]');
    $assert($forms !== false && $forms->length === 2, 'El render incluye los formularios Crear y Editar.');

    $expectedNames = [
        'comercializadora_id', 'nombre', 'tipo_suministro', 'codigo_tarifa', 'num_periodos',
        'permanencia_meses', 'tipo_cliente', 'pp1', 'pp2', 'pp3', 'pp4', 'pp5', 'pp6',
        'pe1', 'pe2', 'pe3', 'pe4', 'pe5', 'pe6', 'gas_termino_fijo', 'gas_tv1', 'gas_tv2',
        'gas_tv3', 'gas_terminalizacion', 'gas_residencial', 'gas_indexada_pmd', 'tipo_tarifa',
        'terminalizacion', 'tipo_liquidacion_mwh', 'precio_termino_energia', 'precio_termino_potencia',
        'cuota_fija_anual', 'valor', 'vigente_desde', 'vigente_hasta', 'indexada_mercado',
        'discriminacion_horaria', 'precios_json', 'condiciones_json', 'notas', 'descripcion',
        'renovacion_automatica', 'activa',
    ];
    $forIndex = 0;
    if ($forms !== false) {
        foreach ($forms as $form) {
            $forIndex++;
            $assert($form->getAttribute('hx-post') === 'router.php?view=energia_tarifas&action=save_tarifa', 'Crear/Editar conserva su action POST.');
            $assert($form->getAttribute('hx-target') === '#main-content', 'Crear/Editar conserva el target HTMX.');
            $assert($form->getAttribute('class') === 'core-pines-modal__form', 'El formulario conserva el contenedor CorePines.');
            $actualNames = [];
            foreach ($xpath->query('.//input[@name] | .//select[@name] | .//textarea[@name]', $form) ?: [] as $control) {
                $name = $control->getAttribute('name');
                $actualNames[] = $name;
                if ($name === 'id') continue;
                if ($control->tagName === 'input' && $control->getAttribute('type') === 'checkbox') {
                    $variant = 'choice';
                    $family = 'body';
                } elseif ($control->tagName === 'select') {
                    $variant = 'select';
                    $family = 'body';
                } elseif ($control->tagName === 'textarea') {
                    $variant = 'textarea';
                    $family = in_array($name, ['precios_json', 'condiciones_json'], true) ? 'mono' : 'body';
                } else {
                    $variant = 'text';
                    $family = 'body';
                }
                $classes = preg_split('/\s+/', trim($control->getAttribute('class'))) ?: [];
                $expectedClasses = preg_split('/\s+/', trim(ui_field_classes($variant, 'md', 'block', $family))) ?: [];
                $assert(array_diff($expectedClasses, $classes) === [], "El control {$name} usa CoreForm {$variant}/{$family} en formulario {$forIndex}.");
                foreach (['bg-neutral', 'rounded-md', 'border-secondary/20'] as $legacyClass) {
                    $assert(!in_array($legacyClass, $classes, true), "El control {$name} no conserva piel conflictiva {$legacyClass}.");
                }
                $assert($xpath->query('ancestor::label[1]', $control)->length === 1, "El control {$name} mantiene nombre accesible mediante label.");
            }
            sort($actualNames);
            $expectedFormNames = $expectedNames;
            $expectedFormNames[] = 'id';
            sort($expectedFormNames);
            $assert($actualNames === $expectedFormNames, 'Crear/Editar conserva el inventario exacto de nombres POST.');
        }
    }

    $assert($xpath->query('//input[@type="hidden"][@name="id"][@value="0"]')->length === 1, 'El alta conserva id=0.');
    $assert($xpath->query('//input[@type="hidden"][@name="id"][@value="' . $tariffId . '"]')->length === 1, 'La edición conserva el id seleccionado.');
    $assert($xpath->query('//form[@data-energia-tariff-form="1"]//select[@name="comercializadora_id"][@data-core-select-engine="pines"][@data-core-select-search="true"]')->length === 2, 'El catálogo extenso de comercializadoras sigue usando PineUI buscable.');
    $assert($xpath->query('//select[@id="energia-tarifas-carrier"][@name="carrier_id"][@data-core-select]')->length === 1
        && $xpath->query('//select[@id="energia-tarifas-type"][@name="tipo"][@data-core-select]')->length === 1, 'Los filtros compactos conservan sus IDs, nombres y CoreSelect nativo.');
    $assert($xpath->query('//form[@data-energia-tariff-form="1"][@hx-post="router.php?view=energia_tarifas&action=save_tarifa"]')->length === 2, 'Los dos formularios siguen despachando la action declarada.');
    $assert($xpath->query('//div[@data-core-pines-tabs="1"]//button[@data-core-pines-tab-trigger="1"]')->length === 8, 'Crear y Editar conservan sus cuatro tabs accesibles.');
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", array_map(static fn(string $failure): string => '[FAIL] ' . $failure, $failures)) . "\n");
    exit(1);
}

fwrite(STDOUT, "energia_tarifas_uix_render_test: OK (SQLite :memory:)\n");
