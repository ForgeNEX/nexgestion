<?php
/**
 * Campo declarativo CoreForm.
 *
 * Input: $coreFormField según CONTRATO_CORE_FORM.md.
 *
 * ---------------------------------------------------------------------------
 * QUIÉN RESUELVE LA PIEL
 * ---------------------------------------------------------------------------
 * La PIEL la manda `ui_field_classes()` (`helpers.php`). Este partial NO la
 * escribe: traduce su vocabulario declarativo al de la primitiva y emite la
 * cadena que ésta devuelve. Es exactamente lo que `6a68f12` hizo con
 * CoreAction, y por el mismo motivo.
 *
 * No son dos implementaciones de lo mismo, y por eso conviven:
 *
 *   - Este partial aporta lo que una cadena de clases no puede aportar: lista
 *     blanca de `type`, etiqueta asociada por `for`/`id`, `id` derivado del
 *     `name`, estado de error con `aria-invalid` y `aria-describedby`, texto
 *     de ayuda enlazado, escapado de valores, opciones y atributos, y bloqueo
 *     de `class`/`style`/`id`/`name`/`type`/`value` en `attributes`.
 *   - La primitiva aporta lo que un partial declarativo no puede aportar:
 *     aplicarse a marcado que YA existe sin reescribirlo a forma declarativa.
 *     Son 1.111 campos escritos a mano frente a 6 usos de este partial, y esa
 *     diferencia es de forma, no de calidad.
 *
 * Lo que se duplicaba no era la fachada: era que cada una llevaba su propia
 * piel, en dos cascadas paralelas -las utilidades que Tailwind compila y
 * `assets/css/core-pines.css`, que Tailwind no lee y `admin.php` enlaza
 * suelta-. `core-form-control` se conserva como GANCHO -nombre estable para
 * pruebas y selectores-, no como piel: sus reglas quedan acotadas con
 * `:not(.ui-field)` y se apagan solas en cuanto el campo pasa por la
 * primitiva.
 *
 * MAPA DE VARIANTES. El vocabulario de `type` no cambia; su traducción es:
 *
 *   textarea                                    → textarea
 *   select                                      → select
 *   text, email, password, tel, url, number,
 *   date, datetime-local, search                → text
 *   custom                                      → ninguna: la piel del control
 *                                                 la trae `control_html`
 *
 * LA ETIQUETA Y LA AYUDA TAMBIEN SALEN DE LA PRIMITIVA. Este partial las
 * emitia con su piel propia -`.core-form-label` a 14px y la separacion del
 * bloque en el `gap` de la rejilla del envoltorio-, y el marcado escrito a
 * mano las emitia con la suya -10px monoespaciados y `mb-2`-. Dos ritmos
 * verticales distintos para el mismo bloque de campo: exactamente la
 * divergencia que esta serie retira. Ahora las dos las manda
 * `ui_field_label_classes()` / `ui_field_help_classes()`.
 *
 * Y POR ESO EL ENVOLTORIO APAGA SU REJILLA. La separacion etiqueta->campo
 * viaja en la clase de la etiqueta -es la unica forma de aplicarla a marcado
 * escrito a mano, que no tiene contenedor donde declararla-, asi que si el
 * envoltorio conservara su `gap` las dos se sumarian. `ui-field-block` lo
 * pone a cero y `core-pines.css` acota su regla con `:not(.ui-field-block)`,
 * el mismo `:not()` con que este lote aparto la piel heredada del control.
 *
 * `rows` POR DEFECTO TRES. El área de texto medía 270px de alto mínimo vacío y
 * era el motivo de que el modal no cupiese. Ahora el alto lo decide `rows` y
 * crece con el contenido (`field-sizing: content`), así que el partial tiene
 * que emitir un `rows`: sin él el navegador daría dos filas y el campo saldría
 * más corto que antes en vez de más útil.
 */

(static function (array $field): void {
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$renderAttributes = static function (array $attributes) use ($escape): string {
    $html = '';
    foreach ($attributes as $name => $value) {
        $name = (string) $name;
        if (
            preg_match('/^[A-Za-z_:][A-Za-z0-9:._-]*$/', $name) !== 1
            || in_array(strtolower($name), ['class', 'style', 'id', 'name', 'type', 'value'], true)
            || $value === false
            || $value === null
        ) {
            continue;
        }
        $html .= ' ' . $escape($name);
        if ($value !== true) {
            $html .= '="' . $escape($value) . '"';
        }
    }
    return $html;
};

$type = strtolower((string) ($field['type'] ?? 'text'));
$allowedTypes = ['text', 'email', 'password', 'tel', 'url', 'number', 'date', 'datetime-local', 'search', 'textarea', 'select', 'custom'];
if (!in_array($type, $allowedTypes, true)) {
    $type = 'text';
}

$name = (string) ($field['name'] ?? '');
$id = trim((string) ($field['id'] ?? ''));
if ($id === '' && $name !== '') {
    $id = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
}
$label = (string) ($field['label'] ?? '');
$value = $field['value'] ?? '';
$required = !empty($field['required']);
$disabled = !empty($field['disabled']);
$readonly = !empty($field['readonly']);
$hidden = !empty($field['hidden']);
$span = ($field['span'] ?? 'default') === 'full' ? 'full' : 'default';
$help = trim((string) ($field['help'] ?? ''));
$error = trim((string) ($field['error'] ?? ''));
$attributes = is_array($field['attributes'] ?? null) ? $field['attributes'] : [];
$rows = max(1, (int) ($field['rows'] ?? 3));
$helpId = $id !== '' && $help !== '' ? $id . '-help' : '';
$errorId = $id !== '' && $error !== '' ? $id . '-error' : '';
$labelFor = $type === 'custom' ? trim((string) ($field['label_for'] ?? '')) : $id;
$describedBy = trim(implode(' ', array_filter([$helpId, $errorId])));
if ($describedBy !== '' && !array_key_exists('aria-describedby', $attributes)) {
    $attributes['aria-describedby'] = $describedBy;
}
if ($error !== '') {
    $attributes['aria-invalid'] = 'true';
}

/*
 * La piel sale entera de la primitiva; `core-form-control` viaja delante como
 * gancho estable. El tamaño es siempre `md`: CoreForm no tiene vocabulario de
 * densidad y no se le inventa uno aquí.
 */
$controlVariant = match ($type) {
    'textarea' => 'textarea',
    'select' => 'select',
    default => 'text',
};
$controlClass = 'core-form-control ' . ui_field_classes($controlVariant);
$labelClass = ui_field_label_classes();
$helpClass = ui_field_help_classes();

$controlAttributes = $renderAttributes($attributes);
$commonAttributes = ($id !== '' ? ' id="' . $escape($id) . '"' : '')
    . ($name !== '' ? ' name="' . $escape($name) . '"' : '')
    . ($required ? ' required' : '')
    . ($disabled ? ' disabled' : '')
    . ($readonly && $type !== 'select' ? ' readonly' : '')
    . (!empty($field['autocomplete']) ? ' autocomplete="' . $escape($field['autocomplete']) . '"' : '')
    . (!empty($field['placeholder']) ? ' placeholder="' . $escape($field['placeholder']) . '"' : '')
    . $controlAttributes;
?>
<div class="core-form-field ui-field-block core-form-field--<?php echo $span; ?>" data-core-form-field="1"<?php echo $error !== '' ? ' data-core-form-state="error"' : ''; ?><?php echo $hidden ? ' hidden' : ''; ?>>
    <?php if ($label !== ''): ?>
        <?php if ($type === 'custom'): ?>
            <div class="core-form-label <?php echo $escape($labelClass); ?>">
                <span><?php echo $escape($label); ?></span>
                <?php if ($required): ?><span class="core-form-required ml-0.5" aria-hidden="true">*</span><?php endif; ?>
            </div>
        <?php else: ?>
            <label class="core-form-label <?php echo $escape($labelClass); ?>"<?php echo $labelFor !== '' ? ' for="' . $escape($labelFor) . '"' : ''; ?>>
                <span><?php echo $escape($label); ?></span>
                <?php if ($required): ?><span class="core-form-required ml-0.5" aria-hidden="true">*</span><?php endif; ?>
            </label>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($type === 'custom'): ?>
        <div class="core-form-custom" data-core-form-control="custom"<?php echo $id !== '' ? ' id="' . $escape($id) . '"' : ''; ?>>
            <?php echo (string) ($field['control_html'] ?? ''); ?>
        </div>
    <?php elseif ($type === 'textarea'): ?>
        <textarea class="<?php echo $escape($controlClass); ?>" rows="<?php echo $rows; ?>" data-core-form-control="1"<?php echo $commonAttributes; ?>><?php echo $escape($value); ?></textarea>
    <?php elseif ($type === 'select'): ?>
        <select class="<?php echo $escape($controlClass); ?>" data-core-form-control="1"<?php echo $commonAttributes; ?>>
            <?php
            $selectedValues = is_array($value) ? array_map('strval', $value) : [(string) $value];
            foreach ((array) ($field['options'] ?? []) as $option):
                if (!is_array($option)) {
                    continue;
                }
                $optionValue = (string) ($option['value'] ?? '');
                $isSelected = in_array($optionValue, $selectedValues, true);
            ?>
                <option value="<?php echo $escape($optionValue); ?>"<?php echo $isSelected ? ' selected' : ''; ?><?php echo !empty($option['disabled']) ? ' disabled' : ''; ?>><?php echo $escape((string) ($option['label'] ?? $optionValue)); ?></option>
            <?php endforeach; ?>
        </select>
    <?php else: ?>
        <input type="<?php echo $escape($type); ?>" class="<?php echo $escape($controlClass); ?>" data-core-form-control="1"<?php echo $commonAttributes; ?><?php echo $type !== 'password' || array_key_exists('value', $field) ? ' value="' . $escape($value) . '"' : ''; ?>>
    <?php endif; ?>

    <?php if ($help !== ''): ?><p id="<?php echo $escape($helpId); ?>" class="core-form-help <?php echo $escape($helpClass); ?>"><?php echo $escape($help); ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p id="<?php echo $escape($errorId); ?>" class="core-form-error mt-1" role="alert"><?php echo $escape($error); ?></p><?php endif; ?>
</div>
<?php
})(is_array($coreFormField ?? null) ? $coreFormField : []);
