<input class="<?= fixture_core_field([], 'valid') ?>">
<select class="<?= fixture_core_field([], 'wrong-variant') ?>"></select>
<select class="<?= ui_field_classes('select', 'sm') ?>"></select>
<select class="<?= fixture_variant_field([], 'variant', 'select') ?>"></select>
<input class="<?= fixture_variant_field([], 'wrong-variant', 'select') ?>">
<?php $fieldClass = fixture_composed_field(8); ?>
<input class="<?= $fieldClass ?>">
<?php require __DIR__ . '/ui_field_alias_partial.php'; ?>
<input class="<?= $includedField ?>">
<?php $overwrittenClass = fixture_composed_field(8); $overwrittenClass = 'px-3 py-2 border'; ?>
<input class="<?= $overwrittenClass ?>">
<input class="<?= fixture_fake_field() ?>">
<input class="<?= fixture_unused_core_field() ?>">
<input class="<?= fixture_unannotated_field() ?>">
<input type="file" name="ponded" data-core-filepond>
<input type="file" name="native" class="px-3 py-2 border">
<input type="radio" <?php echo $fixtureChecked ? 'checked' : ''; ?> class="<?= ui_field_classes('choice', 'sm', 'auto') ?>">
<input type="radio" <?php echo $fixtureChecked ? 'checked' : ''; ?> class="<?= ui_field_classes('text', 'sm', 'auto') ?>">
<input type="<?php echo $fixtureMultiple ? 'checkbox' : 'radio'; ?>" class="<?= ui_field_classes('choice', 'sm', 'auto') ?>">
<input class="<?= fixture_composed_field((int) 8) ?>">
<input type="range" class="w-32">
