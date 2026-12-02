<?php
declare(strict_types=1);

$root = dirname(__DIR__);

// CoreAction compone su piel con la primitiva de `helpers.php`; sin cargarla,
// la composición muere con `undefined function ui_button_classes()`.
require_once $root . '/helpers.php';

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};
$render = static function (string $partial, string $variable, array $definition) use ($root): string {
    ${$variable} = $definition;
    ob_start();
    include $root . '/views/partials/' . $partial;
    return (string) ob_get_clean();
};

$field = $render('core_form_field.php', 'coreFormField', [
    'id' => 'account-email',
    'name' => 'email',
    'label' => 'Correo <principal>',
    'type' => 'email',
    'value' => 'sergio+<test>@example.test',
    'required' => true,
    'help' => 'Usaremos este correo.',
    'error' => 'Correo no válido.',
    'attributes' => [
        'data-core-mask' => 'email_sanitize',
        'class' => 'local-visual-override',
        'style' => 'display:none',
    ],
]);
$assert(str_contains($field, 'data-core-form-field="1"') && str_contains($field, 'data-core-form-control="1"'), 'CoreForm declara wrapper y control canónicos.');
$assert(str_contains($field, 'for="account-email"') && str_contains($field, 'required') && str_contains($field, 'aria-invalid="true"'), 'CoreForm enlaza label, required y estado inválido.');
$assert(str_contains($field, 'aria-describedby="account-email-help account-email-error"'), 'Ayuda y error quedan enlazados con el control.');
$assert(str_contains($field, 'Correo &lt;principal&gt;') && str_contains($field, 'sergio+&lt;test&gt;@example.test'), 'CoreForm escapa label y valor.');
$assert(!str_contains($field, 'local-visual-override') && !str_contains($field, 'display:none'), 'El consumidor no puede inyectar clases ni estilos físicos en el control.');
$assert(str_contains($field, 'data-core-mask="email_sanitize"'), 'Los atributos funcionales data-core se conservan.');

$select = $render('core_form_field.php', 'coreFormField', [
    'id' => 'account-theme',
    'name' => 'theme_slug',
    'label' => 'Tema',
    'type' => 'select',
    'value' => 'nexo',
    'options' => [
        ['value' => 'atlas', 'label' => 'Atlas'],
        ['value' => 'nexo', 'label' => 'Nexo'],
    ],
    'attributes' => ['data-core-select' => true],
]);
/*
 * La piel ya no la escribe el partial: la emite `ui_field_classes('select')` y
 * `core-form-control` viaja delante como GANCHO estable (precedente de
 * CoreAction en `6a68f12`). Se exige el gancho, el marcador de la primitiva y
 * que el control siga siendo un `<select>` nativo con su enganche de CoreSelect.
 */
$assert(
    str_contains($select, '<select class="core-form-control ui-field ')
        && str_contains($select, ui_field_classes('select'))
        && str_contains($select, 'data-core-select'),
    'Los selects conservan el control nativo, el gancho `core-form-control` y la piel de la primitiva, y pueden activar CoreSelect.'
);
$assert(str_contains($select, 'value="nexo" selected'), 'CoreForm proyecta la opción seleccionada.');

$choice = $render('core_form_choice.php', 'coreFormChoice', [
    'id' => 'profile-notifications',
    'name' => 'notifications_enabled',
    'label' => 'Avisos por correo <interno>',
    'description' => 'Recibirás avisos operativos.',
    'type' => 'checkbox',
    'checked' => true,
    'required' => true,
    'attributes' => ['data-choice-source' => 'profile', 'class' => 'local-visual-override'],
]);
$assert(str_contains($choice, 'data-core-form-choice="1"') && str_contains($choice, 'core-form-choice--compact'), 'CoreChoice declara una elección compacta canónica.');
$assert(str_contains($choice, 'type="checkbox"') && str_contains($choice, 'checked') && str_contains($choice, 'required'), 'CoreChoice conserva semántica y estado nativos.');
$assert(str_contains($choice, 'Avisos por correo &lt;interno&gt;') && str_contains($choice, 'data-choice-source="profile"') && !str_contains($choice, 'local-visual-override'), 'CoreChoice escapa contenido, conserva atributos funcionales y bloquea presentación local.');
/*
 * EL `name` SE COMPRUEBA AQUI PORQUE EN NINGUN OTRO SITIO SE PUEDE.
 *
 * CoreChoice emite el atributo entero desde una isla PHP
 * -`<?php echo $name !== '' ? ' name="' . $escape($name) . '"' : ''; ?>`-, asi
 * que en el FUENTE no hay ningun `name=` literal y el comparador de firmas de
 * `ui_field_form_signature_parity_test.php` no puede verlo: alli la fachada se
 * declara sin `name` con ese motivo. Quien lo comprueba de verdad es esta
 * prueba, que rinde el partial con datos y lee el HTML resultante.
 */
$assert(str_contains($choice, 'name="notifications_enabled"') && str_contains($choice, 'id="profile-notifications"'), 'CoreChoice emite el `name` y el `id` que recibe: la isla PHP los rinde aunque el fuente no los ensene.');

$action = $render('core_action.php', 'coreAction', [
    'label' => 'Guardar <perfil>',
    'icon' => 'save',
    'variant' => 'primary',
    'type' => 'submit',
    'attributes' => ['hx-post' => '/profile', 'class' => 'bg-red-500'],
]);
$assert(str_contains($action, 'data-core-action="primary"') && str_contains($action, 'type="submit"'), 'CoreAction declara jerarquía y semántica de submit.');
$assert(str_contains($action, 'data-core-icon="save"') && str_contains($action, 'Guardar &lt;perfil&gt;'), 'CoreAction compone CoreIcons y escapa el label.');
$assert(str_contains($action, 'hx-post="/profile"') && !str_contains($action, 'bg-red-500'), 'CoreAction conserva comportamiento y bloquea clases visuales locales.');

$unsafeLink = $render('core_action.php', 'coreAction', [
    'element' => 'a',
    'label' => 'Enlace',
    'href' => 'javascript:alert(1)',
]);
$assert(str_contains($unsafeLink, 'href="#"'), 'CoreAction no proyecta esquemas de enlace ejecutables.');

$css = (string) file_get_contents($root . '/assets/css/core-pines.css');
/*
 * Siguen compartiendo regla, pero ACOTADA con `:not(.ui-field)`: la gramatica
 * heredada sostiene el marcado que aun no delega -en particular las 52
 * apariciones de `core-pines-modal__input` en `modules/`- y se apaga sola en
 * cuanto un campo pasa por la primitiva. Acotar no es borrar: si alguien
 * limpiara el bloque, esos campos se quedarian sin piel EN SILENCIO.
 */
$assert(
    str_contains($css, '.core-form-control:not(.ui-field),')
        && str_contains($css, '.core-pines-modal--settings .core-pines-modal__input:not(.ui-field),'),
    'CoreForm y CorePines comparten la misma regla de control, acotada al marcado que aun no delega en la primitiva.'
);
$assert(str_contains($css, '[data-core-form-compat-field="1"]') && str_contains($css, '[data-core-form-compat-control="1"]'), 'Los formularios legacy de Modal CorePines consumen la gramática CoreForm mediante el adapter central.');
$assert(str_contains($css, '.core-form-choice,') && str_contains($css, '[data-core-form-choice-compat]'), 'CoreChoice y las elecciones legacy de Modal CorePines comparten la misma regla visual.');
// La gramática compartida ya no se escribe en la hoja a mano: CoreAction y las
// acciones de pie de modal del core pasan las dos por `ui_button_classes()`, y
// eso es lo que se comprueba. En `core-pines.css` sólo queda la piel acotada con
// `:not(.ui-btn)` que sostiene el marcado de `modules/`, todavía sin migrar.
$assert(!str_contains($css, '.core-action,') && !preg_match('/(^|[\s,])\.core-action[\s,{:]/m', $css), 'La piel de CoreAction ya no se escribe en la hoja a mano.');
$assert(str_contains($action, 'ui_button_classes') === false && str_contains($action, 'ui-btn'), 'CoreAction emite la piel resuelta por la primitiva.');
$assert(str_contains($action, ui_button_classes('primary', 'md')), 'CoreAction emite EXACTAMENTE la cadena de la primitiva para su variante y tamaño.');
$assert(str_contains($css, '.core-pines-modal__primary-action:not(.ui-btn)'), 'La piel heredada del pie de modal queda acotada al marcado que aún no delega.');
$assert(str_contains($css, 'var(--ds-component-input-height') && str_contains($css, 'var(--ds-component-button-primary-background'), 'La presentación consume tokens Theme V2 en vez de fijar una piel local.');

$profile = (string) file_get_contents($root . '/views/perfil.php');
$assert(str_contains($profile, "include __DIR__ . '/partials/core_form_field.php';") && str_contains($profile, "include __DIR__ . '/partials/core_action.php';"), 'Perfil adopta CoreForm y CoreAction como consumidor explícito.');
$assert(!str_contains($profile, 'w-full bg-neutral px-4 py-3 rounded-md text-sm border'), 'Perfil ya no define la presentación física de sus inputs estándar.');

$clients = (string) file_get_contents($root . '/views/partials/clientes/lista.php');
$prospects = (string) file_get_contents($root . '/views/prospectos.php');
$assert(str_contains($clients, 'core-pines-modal__input') && str_contains($prospects, 'core-pines-modal__input'), 'Clientes y Prospectos consumen el alias CorePines de la gramática común.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
