<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/partials/clientes/lista.php');
$styles = (string) file_get_contents($root . '/assets/css/core-pines.css');
$admin = (string) file_get_contents($root . '/admin.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$between = static function (string $source, string $start, string $end): string {
    $offset = strpos($source, $start);
    if ($offset === false) {
        return '';
    }
    $endOffset = strpos($source, $end, $offset);
    return $endOffset === false ? '' : substr($source, $offset, $endOffset - $offset);
};

$modal = $between($view, '<div id="client-modal"', '<div id="client-quick-representative-modal"');
$flow = $between($view, "<script>\n(function () {\n    const modal = document.getElementById('client-modal');", '</script>');

$assert(
    str_contains($modal, 'id="client-modal-form"')
        && str_contains($modal, 'id="client-modal-form" data-core-select-engine="native"')
        && str_contains($modal, 'hx-post="router.php?view=clientes&action=create"')
        && str_contains($modal, 'hx-target="#main-content"')
        && str_contains($modal, 'hx-swap="innerHTML"')
        && str_contains($modal, 'hx-disabled-elt="#client-submit-button"')
        && str_contains($modal, 'hx-indicator="#client-submit-button"')
        && str_contains($flow, "setFormAction('router.php?view=clientes&action=update')")
        && str_contains($flow, 'setFormAction(clientCreateActionUrl)'),
    'Alta y edición conservan formulario, endpoints y contrato HTMX con CoreSelect nativo en toda la superficie.'
);

$assert(
    str_contains($view, 'data-client-contextual-create-root="1"')
        && str_contains($view, "'&ajax=1&contextual_create=1'")
        && str_contains($modal, 'id="client-modal-feedback"')
        && str_contains($view, 'id="client-contextual-response-sink"')
        && str_contains($flow, "modalForm?.addEventListener('htmx:afterRequest'")
        && str_contains($flow, "new CustomEvent('crm:client-created'")
        && str_contains($flow, 'bubbles: true')
        && str_contains($flow, "modalForm.setAttribute('hx-target', '#client-contextual-response-sink')")
        && str_contains($flow, "modalForm.setAttribute('hx-swap', 'none')"),
    'El mismo modal completo admite alta contextual JSON y comunica el cliente creado sin reemplazar la vista de origen.'
);

$assert(
    str_contains($modal, 'id="client-submit-button"')
        && str_contains($modal, 'data-core-pines-submit-idle')
        && str_contains($modal, 'data-core-pines-submit-pending')
        && str_contains($modal, 'Guardando…')
        && str_contains($styles, '.core-pines-modal__primary-action.htmx-request [data-core-pines-submit-idle]')
        && str_contains($styles, '.core-pines-modal__primary-action.htmx-request [data-core-pines-submit-pending]'),
    'Guardar comunica el estado pendiente y evita envíos duplicados durante la petición HTMX.'
);

$requiredNames = [
    'id', 'client_type', 'first_name', 'last_name1', 'last_name2', 'birth_date',
    'name', 'dni', 'phone', 'email', 'portal_password', 'address', 'latitude',
    'longitude', 'zip_code', 'city', 'province', 'country', 'representative_ids[]',
];
$fieldsPreserved = true;
foreach ($requiredNames as $name) {
    if (!str_contains($modal, 'name="' . $name . '"')) {
        $fieldsPreserved = false;
        break;
    }
}
$assert(
    $fieldsPreserved
        && str_contains($modal, 'data-core-select')
        && str_contains($modal, 'data-core-datepicker')
        && str_contains($modal, 'data-core-mask="dni_nie"')
        && str_contains($modal, 'data-core-mask="phone_es"')
        && str_contains($modal, 'data-core-mask="email_sanitize"')
        && str_contains($modal, 'data-address-autocomplete="1"')
        && str_contains($flow, 'window.CoreTagify.initInput'),
    'Campos comerciales, portal, relaciones y primitives CoreSelect/CoreDatepicker/CoreMask/Tagify permanecen intactos.'
);

$assert(
    str_contains($modal, 'id="client-modal" data-core-pines-modal-root="1"')
        && str_contains($modal, 'data-core-pines-modal-variant="settings"')
        && str_contains($modal, 'data-core-pines-modal-size="wide"')
        && str_contains($modal, 'hidden aria-hidden="true"')
        && str_contains($modal, 'data-core-pines-modal-backdrop="1"')
        && str_contains($modal, 'class="core-pines-modal__viewport"')
        && str_contains($modal, 'role="dialog" aria-modal="true"')
        && str_contains($modal, 'data-core-pines-modal-dialog="1"'),
    'El modal principal adopta raíz, backdrop, viewport y diálogo CorePines settings/wide.'
);

$assert(
    str_contains($modal, 'core-pines-modal--commercial')
        && str_contains($modal, 'id="client-iban-help"')
        && str_contains($modal, 'aria-describedby="client-iban-help"')
        && !str_contains($modal, 'id="client-iban" type="text" name="iban" required')
        && !str_contains($modal, 'xl:grid-cols-3'),
    'La ficha comercial usa densidad equilibrada de dos columnas y comunica que el IBAN es opcional.'
);

$assert(
    str_contains($styles, '.core-pines-modal--commercial .core-pines-modal__dialog')
        && str_contains($styles, 'max-width: 52rem !important;')
        && str_contains($styles, '.core-pines-modal--settings.core-pines-modal--commercial .core-pines-modal__input')
        && str_contains($styles, 'background: var(--color-surface, #fff);')
        // Acotado con `:not(.ui-field)` desde que `ui_field_classes()` es el
        // origen del campo: la piel heredada sostiene el marcado que aun no
        // delega y se apaga sola cuando migra. Acotar no es borrar.
        && str_contains($styles, '.core-pines-modal--settings.core-pines-modal--commercial .core-pines-modal__input:not(.ui-field)[readonly]')
        && str_contains($styles, '.core-pines-modal--commercial .core-pines-modal__content')
        && str_contains($styles, 'max-height: none;')
        && str_contains($styles, 'flex: 0 0 auto;'),
    'La variante comercial limita el ancho, diferencia estados y reserva el alto del footer sin cortar sus acciones.'
);

$assert(
    str_contains($styles, '.core-pines-modal--settings .core-pines-modal__body[hidden]')
        && str_contains($styles, '.core-pines-modal--settings .core-pines-modal__content[hidden]')
        && str_contains($styles, 'display: none !important;'),
    'Los modos formulario y perfil respetan hidden aunque sus contenedores tengan display grid/flex.'
);

$assert(
    str_contains($modal, 'name="document_type"')
        && str_contains($modal, 'name="nationality"')
        && str_contains($modal, 'name="iban"')
        && str_contains($modal, 'data-identity-document-type-field="1"')
        && str_contains($modal, 'data-identity-nationality-field="1"')
        && str_contains($flow, 'syncIdentityDocumentFields')
        && str_contains($flow, 'window.CoreIdentityProfile.apply')
        && str_contains($flow, 'nationality: fields.nationality')
        && str_contains($flow, 'identifierLabel: dniLabel')
        && str_contains($flow, 'identifierInput: fields.dni'),
    'Documento, nacionalidad e IBAN pertenecen al formulario core y cambian DNI/NIE según el contexto.'
);

/*
 * EL MOTOR, NO LA PIEL. Esta comprobacion miraba una cadena literal que
 * incluia el atributo `class` completo -`core-pines-modal__input w-full`-, asi
 * que la migracion del campo a `ui_field_classes()` la rompia sin que nada
 * hubiera cambiado en el motor de CoreSelect. Lo que el contrato quiere fijar
 * es que estos dos `select` pidan el motor NATIVO y no el widget reemplazable;
 * eso vive en sus `data-*`, no en su piel. Se mira sobre la etiqueta entera de
 * cada `select`, con `class` fuera.
 */
require_once __DIR__ . '/fixtures/ui_field_form_signature.php';

$etiquetaDe = static function (string $html, string $id): string {
    /*
     * Las islas PHP se enmascaran ANTES de buscar: el cierre de una isla
     * termina en el mismo caracter que cierra una etiqueta, asi que para
     * cualquier expresion regular la etiqueta acaba ahi -y la piel del campo
     * llega precisamente por una isla-. Se reutiliza el enmascarador del
     * comparador de firma funcional en vez de escribir otro.
     */
    [$masked, $islas] = ui_field_signature_mask_php($html);
    if (preg_match('#<select\b[^>]*\bid="' . preg_quote($id, '#') . '"[^>]*>#i', $masked, $m) === 1) {
        return ui_field_signature_unmask_php($m[0], $islas);
    }
    return '';
};

foreach (['client-type' => 'client_type', 'client-document-type' => 'document_type'] as $id => $name) {
    $etiqueta = $etiquetaDe($modal, $id);
    $assert(
        $etiqueta !== ''
            && str_contains($etiqueta, 'name="' . $name . '"')
            && str_contains($etiqueta, 'data-core-select')
            && str_contains($etiqueta, 'data-core-select-engine="native"')
            && !str_contains($etiqueta, 'data-core-select-clear'),
        '`' . $id . '` usa el motor nativo opt-in y no depende del widget reemplazable (la piel queda fuera de esta comprobacion a proposito): ' . ($etiqueta === '' ? 'NO SE ENCUENTRA EL SELECT' : $etiqueta)
    );
}

$coreSelectAssetOffset = strpos($admin, 'assets/js/core-select.js');
$identityProfileAssetOffset = strpos($admin, 'assets/js/core-identity-profile.js');
$assert(
    $coreSelectAssetOffset !== false
        && $identityProfileAssetOffset !== false
        && $identityProfileAssetOffset > $coreSelectAssetOffset,
    'La aplicación carga el perfil de identidad compartido después de CoreSelect.'
);

$assert(
    str_contains($modal, 'class="core-pines-modal__header"')
        && str_contains($modal, 'class="core-pines-modal__eyebrow"')
        && str_contains($modal, 'class="core-pines-modal__title')
        && str_contains($modal, 'class="core-pines-modal__description')
        && str_contains($modal, 'data-core-pines-modal-close="1"')
        && str_contains($modal, 'aria-label="Cerrar cliente"')
        && str_contains($modal, 'class="core-pines-modal__form"')
        && str_contains($modal, 'class="core-pines-modal__body')
        && str_contains($modal, 'class="core-pines-modal__footer"')
        && str_contains($modal, 'id="client-profile-wrap" class="core-pines-modal__body space-y-4" hidden'),
    'Header, cierres y composición form/body/footer usan el contrato accesible settings.'
);

$labelledIds = [
    'client-type', 'client-first-name', 'client-last-name1', 'client-last-name2',
    'client-birth-date', 'client-name', 'client-representative-tags', 'client-dni',
    'client-phone', 'client-email', 'client-portal-password', 'client-address',
    'client-zip-code', 'client-city', 'client-province', 'client-country',
    'client-created-at',
];
$labelsAssociated = true;
foreach ($labelledIds as $id) {
    if (!str_contains($modal, 'for="' . $id . '"')) {
        $labelsAssociated = false;
        break;
    }
}
$assert(
    $labelsAssociated
        && str_contains($modal, 'autocomplete="email"')
        && str_contains($modal, 'autocomplete="street-address"')
        && str_contains($modal, 'type="tel" name="phone"'),
    'Los controles principales tienen asociación accesible, tipos y autocomplete adecuados.'
);

$assert(
    str_contains($modal, 'id="client-created-at-wrap" hidden')
        && str_contains($modal, 'id="client-created-at" type="text"')
        && str_contains($modal, 'readonly')
        && !str_contains($modal, 'name="created_at"')
        && str_contains($flow, 'fields.createdAt.value = data.createdAt || \'\';')
        && str_contains($flow, 'createdAtWrap.hidden = false')
        && str_contains($flow, 'createdAtWrap.hidden = true'),
    'La fecha de registro queda oculta al crear, es sólo lectura y sólo se muestra al editar o consultar.'
);

$assert(
    str_contains($flow, 'window.CorePines.openModal(\'client-modal\', { initialFocus })')
        && str_contains($flow, 'window.CorePines.closeModal(\'client-modal\')')
        && str_contains($flow, 'const ensureModalControls = async () =>')
        && str_contains($flow, 'await window.CoreSelect.mount(modal)')
        && str_contains($flow, 'await ensureModalControls();')
        && str_contains($flow, 'setRepresentativeVisibility(resolvedType);')
        && str_contains($flow, 'syncIdentityDocumentFields(normalizedType);')
        && !str_contains($flow, 'window.CoreSelect.remount(modal)'),
    'La apertura monta CoreSelect una vez y rehidrata después con el tipo persistido explícito, sin reconstruir valores ya cargados.'
);

$clientCustomApplyOffset = strpos($flow, 'applyCustomFields(customFields);');
$clientFinalTypeOffset = strrpos($flow, "setSingleSelectValue(fields.clientType, resolvedType, 'persona');");
$assert(
    $clientCustomApplyOffset !== false
        && $clientFinalTypeOffset !== false
        && $clientFinalTypeOffset > $clientCustomApplyOffset
        && str_contains($flow, "setSingleSelectValue(fields.documentType, resolvedType === 'empresa' ? 'cif'"),
    'La edición reaplica Tipo y CIF después de sincronizar custom fields para que el CoreSelect visible no vuelva a Persona.'
);

$assert(
    !str_contains($flow, "modal.classList.add('hidden')")
        && !str_contains($flow, "modal.classList.remove('hidden')")
        && !str_contains($flow, "document.getElementById('client-modal-backdrop')?.addEventListener"),
    'El modal principal no conserva el ciclo vanilla de visibilidad ni backdrop.'
);

$assert(
    str_contains($flow, "modalTitle.textContent = 'Crear Cliente';")
        && str_contains($flow, "modalTitle.textContent = 'Editar Cliente';")
        && str_contains($flow, "modalTitle.textContent = 'Perfil de Cliente';")
        && str_contains($flow, 'showFormMode();')
        && str_contains($flow, 'showProfileMode();')
        && str_contains($flow, 'formWrap.hidden = false')
        && str_contains($flow, 'profileWrap.hidden = true')
        && str_contains($flow, 'profileWrap.hidden = false')
        && str_contains($flow, 'formWrap.hidden = true')
        && str_contains($flow, 'setReadOnly(false);')
        && str_contains($flow, 'representativesWrap.hidden = !isCompany')
        && str_contains($flow, 'clientNameWrap.hidden = !isCompany')
        && str_contains($flow, 'firstNameWrap.hidden = isCompany'),
    'Crear, editar y perfil rápido conservan sus modos y estados.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
