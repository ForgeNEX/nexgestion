<?php

declare(strict_types=1);

$root = __DIR__ . '/../modules/correduria_seguros';
$view = (string) file_get_contents($root . '/views/cotizacion_detalle.php');
$manifest = json_decode((string) file_get_contents($root . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$actions = [];
foreach ($manifest['actions'] as $action) $actions[$action['id']] = $action;
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};

$expect(str_contains($view, "ui_field_classes('choice')"), 'La opción de conversión usa CoreChoice/choice.');
$expect(substr_count($view, "ui_button_classes('primary', 'sm')") === 3, 'Enviar, Convertir y Crear póliza usan acciones primarias oficiales.');
$expect(substr_count($view, "ui_button_classes('secondary', 'sm')") === 3, 'PDF, Duplicar y Cancelar usan acciones secundarias oficiales.');
$expect(substr_count($view, "ui_button_classes('danger', 'sm')") === 1, 'Rechazar usa la variante destructiva oficial.');
$expect(str_contains($view, 'name="convert_option"') && str_contains($view, 'x-model="convertOption"'), 'El radio mantiene name y binding de Alpine.');
$expect(str_contains($view, ':class="parseInt(convertOption) ==='), 'La tarjeta sigue reflejando la opción seleccionada.');
$expect(str_contains($view, 'data-core-pines-modal-root="1"') && str_contains($view, 'data-core-pines-modal-dialog="1"') && str_contains($view, 'aria-labelledby="cs-cot-convert-title"'), 'El selector de conversión usa el modal accesible de CorePines.');
$expect(str_contains($view, 'window.CorePines.openModal($el, { initialFocus:'), 'El deep link convertir=1 abre el modal mediante CorePines y enfoca la opción.');
$expect(str_contains($view, 'data-core-pines-modal-close="1"') && str_contains($view, "window.CorePines.closeModal('cs-cot-convert-modal')"), 'La conversión y el cierre explícito usan CorePines.');
$expect(!str_contains($view, '@click.self') && !str_contains($view, 'x-show="convertOpen"'), 'El modal no cierra por backdrop ni duplica su estado con Alpine.');
$expect(str_contains($view, "window.CorePines.openModal(modal, { initialFocus: '[name=\"convert_option\"]' })"), 'La apertura manual preserva el foco inicial de CorePines.');
$expect(str_contains($view, "hx-target=\"#main-content\""), 'La vista conserva su región de navegación.');
$expect(str_contains($view, 'action="router.php?view=correduria_cotizaciones&action=cot_pdf" target="_blank"'), 'La descarga PDF conserva método, acción y nueva pestaña.');
$expect(($actions['cot_convert']['permission'] ?? null) === 'correduria_cotizaciones.editar' && ($actions['cot_convert']['methods'] ?? []) === ['POST'], 'cot_convert mantiene permiso y método POST declarados.');
$expect(str_contains($view, "'option_id' => optionId") || str_contains($view, 'option_id: optionId'), 'La conversión conserva el payload option_id.');

if (preg_match('/(?:bg|text|border|divide|ring|hover:text|hover:bg|border|bg)-(?:slate|gray|indigo|blue|sky|emerald|green|amber|orange|red|rose|yellow|purple)-/', $view)) {
    $expect(false, 'Persiste una clase de paleta física en cotizacion_detalle.');
}
$expect(str_contains($view, 'data-ds-tone="success"'), 'La conversión completada conserva un mensaje con tono success.');
$expect(str_contains($view, "data-ds-accent=\"<?php echo (float)\$o['premium_annual'] === \$minPremium ? 'success' : 'neutral'; ?>\""), 'El mejor precio conserva su énfasis success, y las demás primas quedan neutrales.');
$expect(str_contains($view, 'data-ds-accent="success" data-ds-accent-role="text" class="shrink-0">✅'), 'Las coberturas conservan su indicador positivo semántico.');
$expect(str_contains($view, 'data-ds-accent="danger" data-ds-accent-role="text" class="shrink-0">❌'), 'Las exclusiones conservan su indicador danger semántico.');
$expect(str_contains($view, "'border-tertiary/40 bg-tertiary/10' : 'border-secondary/10 hover:bg-neutral'"), 'La selección Alpine usa estados visuales Theme V2 sin cambiar el binding.');

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "OK: Detalle de cotización usa CoreChoice/botones oficiales y conserva conversiones, permisos y PDF.\n";
