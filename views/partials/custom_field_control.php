<?php

/**
 * Renderiza un campo personalizado dentro de un formulario CorePines.
 * Variables esperadas: $custom_field_definition, $custom_field_entity,
 * $custom_field_identity_kind.
 */
$custom_field_key = (string) ($custom_field_definition['field_key'] ?? '');
if ($custom_field_key === '') {
    return;
}
$custom_field_label = (string) ($custom_field_definition['label'] ?? $custom_field_key);
$custom_field_type = (string) ($custom_field_definition['field_type'] ?? 'text');
$custom_field_required = !empty($custom_field_definition['is_required']);
$custom_field_options = is_array($custom_field_definition['options'] ?? null) ? $custom_field_definition['options'] : [];
$custom_field_placeholder = (string) (($custom_field_definition['settings']['placeholder'] ?? '') ?: '');
$custom_field_identity_kind = (string) ($custom_field_identity_kind ?? '');
$custom_field_id = 'custom-' . (string) ($custom_field_entity ?? 'entity') . '-' . $custom_field_key;
$custom_field_is_nationality = $custom_field_identity_kind === 'nationality';
$custom_field_attrs = $custom_field_identity_kind !== ''
    ? ' data-identity-' . s($custom_field_identity_kind) . '-field="1"'
    : '';

/*
 * LAS REGLAS, TAMBIEN EN EL NAVEGADOR.
 *
 * `CustomFieldService::validateNormalizedValue()` sigue siendo la autoridad -corre
 * en el servidor sobre el valor ya normalizado-, pero sin estos atributos el
 * usuario descubriria la regla DESPUES de pulsar guardar, con el modal cerrado y
 * el contexto perdido. Una definicion sin `validation_json` devuelve un array
 * vacio y el marcado sale byte a byte como antes.
 */
$custom_field_rule_attrs = '';
foreach (\App\CustomFields\CustomFieldService::validationHtmlAttributes($custom_field_definition) as $custom_field_rule => $custom_field_rule_value) {
    $custom_field_rule_attrs .= ' ' . $custom_field_rule . '="' . s((string) $custom_field_rule_value) . '"';
}
?>
<div
    class="core-pines-modal__field md:col-span-2 custom-field <?php echo ($custom_field_entity ?? '') === 'client' ? 'client-custom-field' : 'prospect-custom-field'; ?> min-w-0"
    data-custom-key="<?php echo s($custom_field_key); ?>"
    data-custom-type="<?php echo s($custom_field_type); ?>"<?php echo $custom_field_required ? ' data-custom-required="1"' : ''; ?><?php echo $custom_field_attrs; ?><?php echo $custom_field_is_nationality ? ' hidden' : ''; ?>
>
    <?php if ($custom_field_type === 'bool'): ?>
        <div class="flex items-center gap-2">
            <input type="hidden" name="custom_fields[<?php echo s($custom_field_key); ?>]" value="0">
            <input id="<?php echo s($custom_field_id); ?>" type="checkbox" name="custom_fields[<?php echo s($custom_field_key); ?>]" value="1" class="<?php echo ui_field_classes('choice'); ?>"<?php echo $custom_field_required && !$custom_field_is_nationality ? ' required' : ''; ?>>
            <label for="<?php echo s($custom_field_id); ?>"><?php echo s($custom_field_label); ?><?php echo $custom_field_required ? ' *' : ''; ?></label>
        </div>
    <?php else: ?>
        <label for="<?php echo s($custom_field_id); ?>"><?php echo s($custom_field_label); ?><?php echo $custom_field_required ? ' *' : ''; ?></label>
        <?php if ($custom_field_type === 'textarea'): ?>
            <textarea id="<?php echo s($custom_field_id); ?>" name="custom_fields[<?php echo s($custom_field_key); ?>]" class="core-pines-modal__input <?php echo ui_field_classes('textarea'); ?>"<?php echo $custom_field_required && !$custom_field_is_nationality ? ' required' : ''; ?><?php echo $custom_field_rule_attrs; ?> rows="3" placeholder="<?php echo s($custom_field_placeholder); ?>"></textarea>
        <?php elseif ($custom_field_type === 'file'): ?>
            <?php
            /*
             * EL CAMPO DE FICHERO ES UNA REFERENCIA, NO UN SUBIDOR.
             *
             * Lo que viaja bajo `custom_fields[<clave>]` es el `id` de una fila de
             * `core_media`: un escalar, con el mismo nombre de siempre, asi que la
             * firma del formulario no cambia.
             *
             * QUIEN LO PONE AHI ES EL SELECTOR QUE YA EXISTE.
             * `views/partials/media_picker_modal.php` -incluido ya por las dos
             * superficies que rinden campos, `clientes/lista.php:1202` y
             * `prospectos.php:5825`- abre elFinder, resuelve la ruta elegida contra
             * `router.php?view=media&action=resolve_from_path` y ESCRIBE EL ID en el
             * campo cuyo `id` de DOM se le pasa. Ni endpoint nuevo, ni permiso
             * nuevo, ni un segundo sistema de ficheros.
             *
             * POR QUE `readonly` Y NO `hidden`. Un `hidden` no se rellenaria al
             * abrir la ficha: `applyCustomFields()` salta expresamente los ocultos
             * -los usa el patron de la casilla, que lleva un `hidden` con `0`
             * delante-, asi que la referencia llegaria vacia al POST y el guardado
             * BORRARIA el archivo en cada edicion, sin decir nada. Visible y de solo
             * lectura entra por el camino normal de la precarga y se sigue enviando.
             */
            ?>
            <div class="flex flex-wrap items-center gap-2">
                <input id="<?php echo s($custom_field_id); ?>" type="text" readonly name="custom_fields[<?php echo s($custom_field_key); ?>]" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?> flex-1 min-w-0" placeholder="Sin archivo" data-custom-file-reference="1">
                <button
                    type="button"
                    class="<?php echo ui_button_classes('secondary', 'md'); ?>"
                    onclick="if (typeof window.coreOpenMediaPicker === 'function') { window.coreOpenMediaPicker({ targetInputId: '<?php echo s($custom_field_id); ?>', targetLabel: '<?php echo s(str_replace(["'", '\\'], '', $custom_field_label)); ?>' }); }"
                >Elegir archivo</button>
            </div>
            <p class="<?php echo ui_field_help_classes('sm'); ?>">Referencia de Medios. Se guarda el identificador del archivo, no una copia.</p>
        <?php elseif ($custom_field_type === 'select'): ?>
            <select id="<?php echo s($custom_field_id); ?>" name="custom_fields[<?php echo s($custom_field_key); ?>]" class="core-pines-modal__input <?php echo ui_field_classes('select'); ?>"<?php echo $custom_field_required && !$custom_field_is_nationality ? ' required' : ''; ?> data-core-select>
                <option value="">Seleccionar...</option>
                <?php foreach ($custom_field_options as $custom_field_option): ?>
                    <?php $custom_field_option_value = (string) $custom_field_option; ?>
                    <option value="<?php echo s($custom_field_option_value); ?>"><?php echo s($custom_field_option_value); ?></option>
                <?php endforeach; ?>
            </select>
        <?php elseif ($custom_field_type === 'multiselect'): ?>
            <select id="<?php echo s($custom_field_id); ?>" name="custom_fields[<?php echo s($custom_field_key); ?>][]" multiple data-core-select class="core-pines-modal__input <?php echo ui_field_classes('select'); ?> min-h-[92px]">
                <?php foreach ($custom_field_options as $custom_field_option): ?>
                    <?php $custom_field_option_value = (string) $custom_field_option; ?>
                    <option value="<?php echo s($custom_field_option_value); ?>"><?php echo s($custom_field_option_value); ?></option>
                <?php endforeach; ?>
            </select>
        <?php else: ?>
            <?php
            $custom_field_input_type = 'text';
            $custom_field_picker_attrs = '';
            if (in_array($custom_field_type, ['email', 'tel', 'url', 'date', 'datetime', 'number'], true)) {
                if ($custom_field_type === 'date') {
                    $custom_field_picker_attrs = ' data-core-datepicker data-core-datepicker-placeholder="' . s($custom_field_placeholder !== '' ? $custom_field_placeholder : 'Selecciona fecha') . '" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d"';
                } elseif ($custom_field_type === 'datetime') {
                    $custom_field_picker_attrs = ' data-core-datepicker data-core-datepicker-placeholder="' . s($custom_field_placeholder !== '' ? $custom_field_placeholder : 'Selecciona fecha y hora') . '" data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i"';
                } else {
                    $custom_field_input_type = $custom_field_type;
                }
            } elseif ($custom_field_type === 'integer') {
                $custom_field_input_type = 'number';
            }
            ?>
            <input id="<?php echo s($custom_field_id); ?>" type="<?php echo s($custom_field_input_type); ?>" name="custom_fields[<?php echo s($custom_field_key); ?>]" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>"<?php echo $custom_field_required && !$custom_field_is_nationality ? ' required' : ''; ?><?php echo $custom_field_rule_attrs; ?> placeholder="<?php echo s($custom_field_placeholder); ?>"<?php echo $custom_field_picker_attrs; ?>>
        <?php endif; ?>
    <?php endif; ?>
</div>
