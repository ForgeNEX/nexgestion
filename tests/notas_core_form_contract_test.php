<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$notes = (string) file_get_contents($root . '/views/notas.php');
$pines = (string) file_get_contents($root . '/assets/css/core-pines.css');
$tagify = (string) file_get_contents($root . '/assets/js/core-tagify.js');

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};

$assert(
    str_contains($notes, 'id="note-modal" data-core-pines-modal-root="1"')
        && str_contains($notes, 'class="core-pines-modal core-pines-modal--settings core-pines-modal--wide"')
        && str_contains($notes, 'data-core-pines-modal-close="1"'),
    'Nueva nota consume Modal CorePines y deja el cierre al runtime común.'
);
$assert(
    // EL ALIAS, NO LA CADENA ENTERA. Antes se exigia
    // `class="core-pines-modal__input"` textual, y eso convertia la prueba en
    // una prueba de cadena: al migrar el campo a `ui_field_classes()` el alias
    // sigue exactamente donde estaba -el alias, y detras una isla PHP que
    // llama a la primitiva- y la comprobacion se ponia roja sin
    // que faltara nada de lo que dice comprobar. Es el mismo arreglo que se
    // hizo en `clientes_main_modal_contract_test`. Lo que importa es que el
    // alias este presente como CLASE del campo, que es el gancho de CoreForm.
    preg_match('/class="core-pines-modal__input(?:[ "])/', $notes) === 1
        && str_contains($notes, 'class="core-pines-modal__editor"')
        // El alias sigue ahí como gancho, pero la PIEL la resuelve ahora la
        // primitiva `ui_button_classes()`: por eso se exige el alias junto a la
        // llamada, y no la cadena literal que había antes.
        && str_contains($notes, 'class="core-pines-modal__primary-action crm-mobile-fill <?php echo ui_button_classes('),
    'Nueva nota compone campos, editor y acciones mediante aliases CoreForm/CoreAction.'
);
$assert(
    !str_contains($notes, 'bg-amber-100/70')
        && !str_contains($notes, 'style.backgroundColor = color')
        && !str_contains($notes, "editorHolder.style.backgroundColor = 'rgba(255,255,255,0.70)'"),
    'La categoría no vuelve a inyectar fondos o bordes locales en el editor.'
);
$assert(
    str_contains($notes, 'const isNoteModalOpen = () => modal instanceof HTMLElement')
        && str_contains($notes, '&& !modal.hidden')
        && str_contains($notes, 'if (!isNoteModalOpen())'),
    'La acción global Nueva nota reconoce el estado hidden de Modal CorePines.'
);
$noteRows = (string) file_get_contents($root . '/views/partials/notas/core_list_rows.php');
$assert(
    str_contains($noteRows, 'data-core-list-column="titulo" class="px-4 py-4"')
        && str_contains($noteRows, 'class="absolute -left-4 top-1/2 h-3 w-3 -translate-y-1/2 rounded-full'),
    'Las filas de Notas comparten la geometría de CoreList y mantienen el indicador de categoría fuera del flujo del título.'
);
$assert(
    str_contains($tagify, "setAttribute('data-core-tagify', '1')")
        && str_contains($pines, '.tagify[data-core-tagify="1"]')
        && str_contains($pines, '[data-core-rich-editor="1"]'),
    'Tagify y CoreRichEditor exponen adaptadores visuales de la gramática de formularios.'
);

exit($failures === 0 ? 0 : 1);
