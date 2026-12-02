<?php
/**
 * Elección declarativa CoreChoice.
 *
 * Input: $coreFormChoice según CONTRATO_CORE_FORM.md.
 */

(static function (array $choice): void {
    $escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $renderAttributes = static function (array $attributes) use ($escape): string {
        $html = '';
        foreach ($attributes as $name => $value) {
            $name = (string) $name;
            if (
                preg_match('/^[A-Za-z_:][A-Za-z0-9:._-]*$/', $name) !== 1
                || in_array(strtolower($name), ['class', 'style', 'id', 'name', 'type', 'value', 'checked', 'disabled', 'required'], true)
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

    $type = strtolower((string) ($choice['type'] ?? 'checkbox'));
    if (!in_array($type, ['checkbox', 'radio'], true)) {
        $type = 'checkbox';
    }
    $name = (string) ($choice['name'] ?? '');
    $id = trim((string) ($choice['id'] ?? ''));
    if ($id === '' && $name !== '') {
        $id = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $name), '-');
    }
    $label = (string) ($choice['label'] ?? '');
    $description = trim((string) ($choice['description'] ?? ''));
    $value = (string) ($choice['value'] ?? '1');
    $checked = !empty($choice['checked']);
    $disabled = !empty($choice['disabled']);
    $required = !empty($choice['required']);
    $variant = ($choice['variant'] ?? 'compact') === 'card' ? 'card' : 'compact';
    $mediaUrl = trim((string) ($choice['media_url'] ?? ''));
    $mediaAlt = trim((string) ($choice['media_alt'] ?? ''));
    $attributes = is_array($choice['attributes'] ?? null) ? $choice['attributes'] : [];
?>
<label class="core-form-choice core-form-choice--<?php echo $variant; ?>" data-core-form-choice="1">
    <input class="core-form-choice__control m-0 <?php echo ui_field_classes('choice'); ?>" type="<?php echo $escape($type); ?>"<?php echo $id !== '' ? ' id="' . $escape($id) . '"' : ''; ?><?php echo $name !== '' ? ' name="' . $escape($name) . '"' : ''; ?> value="<?php echo $escape($value); ?>"<?php echo $checked ? ' checked' : ''; ?><?php echo $disabled ? ' disabled' : ''; ?><?php echo $required ? ' required' : ''; ?><?php echo $renderAttributes($attributes); ?>>
    <span class="core-form-choice__content">
        <?php if ($mediaUrl !== ''): ?><img src="<?php echo $escape($mediaUrl); ?>" alt="<?php echo $escape($mediaAlt); ?>" class="core-form-choice__media" width="40" height="40"><?php endif; ?>
        <strong><?php echo $escape($label); ?><?php if ($required): ?> <span class="core-form-required" aria-hidden="true">*</span><?php endif; ?></strong>
        <?php if ($description !== ''): ?><small><?php echo $escape($description); ?></small><?php endif; ?>
    </span>
</label>
<?php
})(is_array($coreFormChoice ?? null) ? $coreFormChoice : []);
