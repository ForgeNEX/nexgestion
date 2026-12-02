<?php
declare(strict_types=1);

$viewPath = dirname(__DIR__) . '/modules/docuinmo/views/expediente.php';
$actionPath = dirname(__DIR__) . '/modules/docuinmo/actions/update_expediente.php';
$view = file_get_contents($viewPath);
$action = file_get_contents($actionPath);

if ($view === false || $action === false) {
    fwrite(STDERR, "No se pudieron leer los archivos DocuInmo bajo prueba.\n");
    exit(1);
}

$propertyParkingHidden = strpos($view, 'name="property_parking" value="0"');
$propertyParkingChoice = strpos($view, "'name' => 'property_parking'");
$commissionInvoicedHidden = strpos($view, 'name="commission_invoiced" value="0"');
$commissionInvoicedChoice = strpos($view, "'name' => 'commission_invoiced'");

$checks = [
    'la vista mantiene el action de actualización parcial' => str_contains($view, '&action=update_expediente'),
    'los formularios resumen conservan su pestaña' => str_contains($view, '&tab=resumen&action=update_expediente'),
    'los formularios de visitas conservan su pestaña/action' => str_contains($view, '&tab=visitas&action=visita_save'),
    'el formulario de alerta conserva nota_save y el tipo alerta' => str_contains($view, '&tab=alertas&action=nota_save') && str_contains($view, 'name="tipo" value="alerta"'),
    'actualización parcial conserva el whitelist de datos de inmueble' => str_contains($action, "'property_address'") && str_contains($action, "'property_catastral'") && str_contains($action, "'property_year'"),
    'actualización parcial conserva campos financieros y responsables' => str_contains($action, "'commission_percent'") && str_contains($action, "'mortgage_status'") && str_contains($action, "'responsable_marketing_user_id'"),
    'los checkboxes property conservan hidden 0 y usan CoreChoice' => $propertyParkingHidden !== false && $propertyParkingChoice !== false && $propertyParkingHidden < $propertyParkingChoice && str_contains($view, "'name' => 'property_storage'"),
    'los checkboxes de comisión conservan hidden 0 y usan CoreChoice' => $commissionInvoicedHidden !== false && $commissionInvoicedChoice !== false && $commissionInvoicedHidden < $commissionInvoicedChoice && str_contains($view, "'name' => 'commission_paid'"),
    'el check dinámico conserva hidden vacío antes de CoreChoice' => str_contains($view, '\'name\' => "cf[{$cfId}]"') && strpos($view, 'name="cf[<?= $cfId ?>]" value=""') < strpos($view, '\'name\' => "cf[{$cfId}]"'),
    'el campo de fecha mantiene la API CoreDatepicker y el formato ISO' => str_contains($view, 'name="visit_date"') && str_contains($view, 'data-core-datepicker-value-format="Y-m-d"'),
    'los controles documentales adoptan la primitiva de campos' => str_contains($view, "ui_field_classes('text', 'sm', 'auto')") && str_contains($view, "ui_field_classes('text', 'md')"),
    'las seis elecciones usan el partial CoreChoice del core' => substr_count($view, "include dirname(__DIR__, 3) . '/views/partials/core_form_choice.php';") === 6,
    'las acciones del expediente adoptan la primitiva de botones' => str_contains($view, "ui_button_classes('primary'") && str_contains($view, "ui_button_classes('danger'"),
    'las insignias migradas declaran acento semántico Theme V2' => str_contains($view, 'data-ds-component="badge"') && str_contains($view, 'data-ds-accent-role="badge"') && str_contains($view, "ui_badge_classes('neutral', 'soft', 'xs')"),
    'los selects staff declaran CoreSelect y el mount por fragmento' => substr_count($view, 'data-core-select') === 17 && str_contains($view, 'CoreSelect.mount(scope)'),
    'las pestañas HTMX conservan fallback, estado aria-current y CoreSelectable' => str_contains($view, 'href="router.php?view=docuinmo_expediente&id=<?= (int)$id ?>&tab=<?= s($tabKey) ?>"') && str_contains($view, 'ui_selected_attribute($isAct, \'current\')') && str_contains($view, "ui_selectable_classes('tab')"),
    'el modal de fase usa markup accesible CorePines' => str_contains($view, 'data-core-pines-modal-root="1"') && str_contains($view, 'data-core-pines-modal-dialog="1"'),
    'el ciclo del modal delega montaje y apertura/cierre en CorePines' => str_contains($view, 'CorePines.mountModals(scope)') && str_contains($view, "CorePines.openModal('di-advance-modal'") && str_contains($view, 'data-core-pines-modal-close="1"'),
    'no queda listener global de modal que se quede vinculado a un fragmento anterior' => !str_contains($view, 'window.__docuinmoExpedienteInit') && !str_contains($view, "getElementById('di-advance-modal')?.addEventListener"),
];

$failed = 0;
foreach ($checks as $label => $passed) {
    if ($passed) {
        echo "[PASS] {$label}\n";
    } else {
        fwrite(STDERR, "[FAIL] {$label}\n");
        $failed++;
    }
}

echo "Failures: {$failed}\n";
exit($failed === 0 ? 0 : 1);
