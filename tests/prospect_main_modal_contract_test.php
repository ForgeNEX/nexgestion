<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$view = (string) file_get_contents($root . '/views/prospectos.php');
$failures = 0;

$assert = static function (bool $condition, string $message) use (&$failures): void {
    if ($condition) {
        echo "[PASS] {$message}\n";
        return;
    }
    $failures++;
    echo "[FAIL] {$message}\n";
};

$between = static function (string $source, string $start, string $end): string {
    $offset = strpos($source, $start);
    if ($offset === false) {
        return '';
    }
    $endOffset = strpos($source, $end, $offset);
    return $endOffset === false ? '' : substr($source, $offset, $endOffset - $offset);
};

$modal = $between($view, '<div id="prospect-modal"', '<div id="prospect-quick-representative-modal"');
$flow = $between($view, "<script>\n(function () {\n    const modal = document.getElementById('prospect-modal');", '</script>');

$assert(
    str_contains($modal, 'id="prospect-modal-form"')
        && str_contains($modal, 'id="prospect-modal-form" data-core-select-engine="native"')
        && str_contains($modal, 'hx-post="router.php?view=prospectos&action=create"')
        && str_contains($modal, 'hx-target="#main-content"')
        && str_contains($modal, 'hx-swap="innerHTML"')
        && str_contains($modal, 'hx-disabled-elt="#prospect-submit-button"')
        && str_contains($modal, 'hx-indicator="#prospect-submit-button"')
        && str_contains($flow, "setFormAction('router.php?view=prospectos&action=update')")
        && str_contains($flow, "setFormAction('router.php?view=prospectos&action=create')"),
    'Alta y edición conservan formulario, endpoints y contrato HTMX con CoreSelect nativo en toda la superficie.'
);

$assert(
    str_contains($modal, 'id="prospect-submit-button"')
        && str_contains($modal, 'data-core-pines-submit-idle')
        && str_contains($modal, 'data-core-pines-submit-pending')
        && str_contains($modal, 'Guardando…')
        && str_contains($flow, 'setPending(true);')
        && str_contains($flow, "submitButton.setAttribute('aria-busy', 'true')")
        && str_contains($flow, "if (phase !== 'idle') return;"),
    'Guardar comunica el estado pendiente desde la sincronización del editor y evita envíos duplicados.'
);

$requiredNames = [
    'id', 'prospect_type', 'first_name', 'last_name1', 'last_name2', 'name',
    'dni', 'phone', 'email', 'address', 'zip_code', 'city', 'province',
    'source', 'status', 'notes', 'label_ids[]', 'related_client_ids[]',
    'related_prospect_ids[]',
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
        && str_contains($modal, 'id="prospect-type" name="prospect_type" data-core-select')
        && str_contains($modal, 'id="prospect-status" name="status" data-core-select')
        && str_contains($modal, 'data-core-mask="dni_nie"')
        && str_contains($modal, 'data-core-mask="phone_es"')
        && str_contains($modal, 'data-core-mask="email_sanitize"')
        && str_contains($modal, 'data-address-autocomplete="1"')
        && str_contains($flow, 'window.CoreTagify.initInput')
        && str_contains($flow, 'window.CoreRichEditor.createEditor')
        && str_contains($flow, 'window.CoreRichEditor.syncHidden'),
    'Campos, relaciones y primitives CoreSelect/CoreMask/Tagify/RichEditor permanecen intactos.'
);

$assert(
    str_contains($view, "require_once __DIR__ . '/../src/CustomFields/CustomFieldService.php'")
        && str_contains($view, 'data-custom-fields=')
        && str_contains($modal, 'name="document_type"')
        && str_contains($modal, 'name="nationality"')
        && str_contains($modal, 'name="iban"')
        && str_contains($flow, 'applyProspectCustomFields(customFields)')
        && str_contains($flow, 'showNationality = !isCompany && kind === \'nie\''),
    'Prospectos conserva sus custom fields propios y usa identidad e IBAN del core.'
);

$assert(
    str_contains($flow, "tagTextProp: 'value'")
        && str_contains($flow, 'dropdownEnabled: 1')
        && str_contains($flow, 'labelTagify.settings.enforceWhitelist = whitelist.length > 0')
        && str_contains($flow, 'labelTagify.settings.dropdown.enabled = 1')
        && str_contains($flow, 'syncTagifyToSelect'),
    'Etiquetas permite elegir valores válidos desde el desplegable y mantiene sincronizado label_ids[].'
);

$assert(
    str_contains($flow, "const allowedKinds = isCompany ? ['cif'] : ['dni', 'nie', 'passport'];")
        && str_contains($flow, 'const documentSelect = fields.documentType;')
        && str_contains($flow, 'window.CoreSelect.setOptions(documentSelect, visibleOptions, selectedValue)')
        && str_contains($flow, "kind = isCompany ? 'cif' : '';")
        && str_contains($modal, 'id="prospect-document-type" name="document_type" data-core-select')
        && !str_contains($modal, 'data-core-select-clear')
        && str_contains($flow, "optionKind === '' ? !isCompany : allowedKinds.includes(optionKind)")
        && str_contains($flow, 'option.disabled = !allowed'),
    'Prospectos deja CIF como única opción no vaciable para Empresa y DNI/NIE/Pasaporte para Persona/Autónomo.'
);

$assert(
    str_contains($flow, 'resetForm();')
        && str_contains($flow, 'fillForm(button.dataset);')
        && str_contains($flow, 'setReadOnly(isView);')
        && str_contains($flow, "modalTitle.textContent = isView ? 'Detalle de Prospecto' : 'Editar Prospecto';")
        && str_contains($flow, "modalTitle.textContent = 'Nuevo Prospecto';")
        && str_contains($flow, "window.crmOpenEntityDetail('prospect', prospectId)"),
    'Estados alta, edición, lectura y salto al detalle 360 conservan su conducta.'
);

$assert(
    str_contains($flow, 'const createProspectSubmitController = ({')
        && str_contains($flow, "form.addEventListener('submit', handleSubmit, true);")
        && str_contains($flow, 'event.preventDefault();')
        && str_contains($flow, 'event.stopImmediatePropagation();')
        && str_contains($flow, 'await syncWithTimeout();')
        && str_contains($flow, 'syncTimeoutMs = 1500')
        && str_contains($flow, "return window.htmx.ajax('POST', action")
        && !str_contains($flow, 'modalForm.requestSubmit(submitter);'),
    'El submit sincroniza el editor con límite temporal e inicia HTMX sin reenvío recursivo.'
);

$assert(
    str_contains($view, 'data-action-feedback="1"')
        && str_contains($view, "in_array((string) (\$action ?? ''), ['create', 'update'], true)")
        && str_contains($flow, "form.addEventListener('htmx:afterRequest', (event) =>")
        && str_contains($flow, 'if (prospectSaveSucceeded(event)) closeModal();')
        && str_contains($flow, '[data-feedback-type="success"][data-prospect-save-ok="1"]'),
    'El modal sólo se cierra cuando la respuesta HTMX confirma explícitamente que Prospectos guardó con éxito.'
);

$assert(
    str_contains($modal, 'data-core-pines-modal-root="1"')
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
        && str_contains($modal, 'id="prospect-iban-help"')
        && str_contains($modal, 'aria-describedby="prospect-iban-help"')
        && !str_contains($modal, 'id="prospect-iban" type="text" name="iban" required')
        && !str_contains($modal, 'xl:grid-cols-3'),
    'La ficha comercial usa densidad equilibrada de dos columnas y comunica que el IBAN es opcional.'
);

$assert(
    str_contains($modal, 'class="core-pines-modal__header"')
        && str_contains($modal, 'class="core-pines-modal__eyebrow"')
        && str_contains($modal, 'class="core-pines-modal__title')
        && str_contains($modal, 'class="core-pines-modal__description')
        && str_contains($modal, 'data-core-pines-modal-close="1"')
        && str_contains($modal, 'aria-label="Cerrar prospecto"')
        && str_contains($modal, 'class="core-pines-modal__form"')
        && str_contains($modal, 'class="core-pines-modal__body')
        && str_contains($modal, 'class="core-pines-modal__footer"'),
    'Header, cierres y composición form/body/footer usan el contrato accesible settings.'
);

$labelledIds = [
    'prospect-type', 'prospect-created-at', 'prospect-first-name',
    'prospect-last-name1', 'prospect-last-name2', 'prospect-name', 'prospect-dni',
    'prospect-phone', 'prospect-representative-tags',
    'prospect-related-prospect-tags', 'prospect-email', 'prospect-address',
    'prospect-zip-code', 'prospect-city', 'prospect-province', 'prospect-source',
    'prospect-status', 'prospect-label-search',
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
        && str_contains($modal, 'id="prospect-notes-label"')
        && str_contains($modal, 'class="core-pines-modal__editor w-full"')
        && substr_count($modal, 'aria-labelledby="prospect-notes-label"') >= 2
        && str_contains($modal, 'type="tel" name="phone"')
        && str_contains($modal, 'autocomplete="email"')
        && str_contains($modal, 'autocomplete="street-address"'),
    'Los controles visibles tienen asociación accesible y tipos/autocomplete adecuados.'
);

$assert(
    str_contains($modal, 'id="prospect-created-at-wrap"')
        && str_contains($modal, 'id="prospect-created-at-wrap" class="core-pines-modal__field')
        && str_contains($modal, 'id="prospect-created-at-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden')
        && str_contains($modal, '<label for="prospect-created-at">')
        && str_contains($modal, 'id="prospect-created-at" type="text"')
        && str_contains($modal, 'readonly')
        && !str_contains($modal, 'name="created_at"')
        && str_contains($view, 'data-created-at=')
        && str_contains($flow, 'fields.createdAt.value = data.createdAt || \'\';')
        && str_contains($flow, 'prospectCreatedAtWrap.hidden = false')
        && str_contains($flow, 'prospectCreatedAtWrap.hidden = true'),
    'La fecha de registro queda oculta al crear, es sólo lectura y sólo se muestra al consultar o editar.'
);

$assert(
    str_contains($modal, 'id="prospect-name-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden')
        && str_contains($modal, 'id="prospect-representatives-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden')
        && str_contains($modal, 'id="prospect-related-prospects-wrap" class="core-pines-modal__field md:col-span-2 min-w-0" hidden')
        && str_contains($flow, 'prospectNameWrap.hidden = !isCompany')
        && str_contains($flow, 'prospectFirstNameWrap.hidden = isCompany')
        && str_contains($flow, 'prospectRepsWrap.hidden = type !== \'empresa\'')
        && str_contains($flow, 'relatedProspectsWrap.hidden = type !== \'empresa\'')
        && !str_contains($flow, "prospectNameWrap.classList.toggle('hidden'")
        && !str_contains($flow, "prospectFirstNameWrap.classList.toggle('hidden'")
        && !str_contains($flow, "prospectRepsWrap.classList.toggle('hidden'")
        && !str_contains($flow, "relatedProspectsWrap.classList.toggle('hidden'")
        && str_contains($flow, 'fields.firstName.required = !isCompany')
        && str_contains($flow, 'fields.name.required = isCompany'),
    'El cambio de tipo usa ocultación nativa y sincroniza nombres, razón social y relaciones.'
);

$assert(
    str_contains($modal, 'grid-cols-1 md:grid-cols-2')
        && str_contains($modal, '>Contacto</span>')
        && str_contains($modal, '>Dirección</span>')
        && str_contains($modal, '>Seguimiento</span>')
        && str_contains($modal, 'overflow-y-auto')
        && str_contains($modal, 'overscroll-contain')
        && str_contains($modal, 'min-w-0')
        && str_contains($modal, 'core-pines-modal__primary-action')
        && str_contains($modal, 'core-pines-modal__secondary-action')
        && !str_contains($modal, 'transition-all')
        && !str_contains($modal, 'placeholder="Buscar representante por nombre o correo..."')
        && !str_contains($modal, 'placeholder="Notas del prospecto..."'),
    'El formulario largo conserva dos columnas, scroll contenido, foco core y copy tipográfico coherente.'
);

$assert(
    str_contains($flow, "window.CorePines.openModal('prospect-modal', { initialFocus")
        && str_contains($flow, "isView ? '#prospect-open-full' : '#prospect-type'")
        && str_contains($flow, 'window.CorePines.closeModal(modal)')
        && str_contains($flow, 'const ensureModalControls = async () =>')
        && str_contains($flow, 'await window.CoreSelect.mount(modal)')
        && str_contains($flow, 'await ensureModalControls();')
        && str_contains($flow, 'syncProspectTypeLabels(resolvedType);')
        && str_contains($flow, 'syncIdentityDocumentFields(type);')
        && !str_contains($flow, 'window.CoreSelect.remount(modal)'),
    'La apertura monta CoreSelect una vez y rehidrata después con el tipo persistido explícito, sin reconstruir valores ya cargados.'
);

$prospectCustomApplyOffset = strpos($flow, 'applyProspectCustomFields(customFields);');
$prospectFinalTypeOffset = strrpos($flow, "setSingleSelectValue(fields.prospectType, resolvedType, 'persona');");
$assert(
    $prospectCustomApplyOffset !== false
        && $prospectFinalTypeOffset !== false
        && $prospectFinalTypeOffset > $prospectCustomApplyOffset
        && str_contains($flow, "setSingleSelectValue(fields.documentType, resolvedType === 'empresa' ? 'cif'"),
    'La edición reaplica Tipo y CIF después de sincronizar custom fields para que el CoreSelect visible no vuelva a Persona.'
);

$assert(
    !str_contains($modal, 'id="prospect-modal-backdrop"')
        && !str_contains($flow, "modal.classList.add('hidden')")
        && !str_contains($flow, "modal.classList.remove('hidden')")
        && !str_contains($flow, "document.body.classList.add('crm-overlay-active')")
        && !str_contains($flow, "document.body.classList.remove('crm-overlay-active')")
        && !str_contains($flow, "document.getElementById('prospect-modal-close')?.addEventListener")
        && !str_contains($flow, "document.getElementById('prospect-modal-cancel')?.addEventListener"),
    'Se retira exclusivamente el ciclo vanilla de visibilidad, backdrop y cierres del modal principal.'
);

$assert(
    str_contains($view, 'id="prospect-open-create"')
        && str_contains($view, 'aria-label="Crear prospecto"')
        && str_contains($view, 'data-prospect-action="edit"')
        && str_contains($view, 'aria-label="Editar prospecto"')
        && substr_count($view, 'focus-visible:ring-2 focus-visible:ring-tertiary/40') >= 6
        && str_contains($flow, 'submitButton.disabled = readOnly;')
        && str_contains($flow, 'openFullButton.disabled = !readOnly;')
        && str_contains($flow, '[labelIdsSelect, prospectRepSelect, relatedProspectSelect]')
        && str_contains($flow, 'el.disabled = readOnly;'),
    'Triggers y estados de lectura mantienen foco visible y excluyen controles ocultos del ciclo de Tab.'
);

$assert(
    str_contains($view, 'id="prospect-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospect-quick-representative-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospect-routes-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospect-quick-activity-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospects-tags-modal" data-core-pines-modal-root="1"')
        && str_contains($view, 'id="prospects-import-modal" data-core-pines-modal-root="1"'),
    'Los seis overlays de Prospectos consumen Modal CorePines sin alterar sus fronteras.'
);

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
