<?php
/**
 * Elección visual reutilizable de identidad comercial.
 *
 * Entradas: $commercialIdentityPickerIdPrefix, $commercialIdentityPickerSelectedStyle
 * y, opcionalmente, $commercialIdentityPickerPreviewSeed.
 */

require_once dirname(__DIR__, 2) . '/src/CRM/CommercialIdentity.php';

$commercialIdentityPickerIdPrefix = trim((string) ($commercialIdentityPickerIdPrefix ?? 'commercial-avatar'));
$commercialIdentityPickerSelectedStyle = \App\CRM\CommercialIdentity::normalizeStyle((string) ($commercialIdentityPickerSelectedStyle ?? 'initials'));
$commercialIdentityPickerPreviewSeed = trim((string) ($commercialIdentityPickerPreviewSeed ?? 'nexgestion-contact'));
?>
<fieldset class="core-commercial-identity-picker min-w-0" data-commercial-identity-picker="1">
    <legend class="text-sm font-semibold text-primary">Avatar generado</legend>
    <p class="mt-1 text-xs text-secondary">Elige una identidad visible o añade una foto privada abajo.</p>
    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
        <?php foreach (\App\CRM\CommercialIdentity::styleCatalog() as $commercialIdentityStyle => $commercialIdentityLabel): ?>
            <?php
            $coreFormChoice = [
                'id' => $commercialIdentityPickerIdPrefix . '-' . $commercialIdentityStyle,
                'name' => 'avatar_style',
                'type' => 'radio',
                'value' => $commercialIdentityStyle,
                'label' => $commercialIdentityLabel,
                'description' => 'Avatar generado',
                'checked' => $commercialIdentityPickerSelectedStyle === $commercialIdentityStyle,
                'variant' => 'card',
                'media_url' => user_avatar_url($commercialIdentityStyle, $commercialIdentityPickerPreviewSeed, 48),
                'media_alt' => '',
                'attributes' => ['data-commercial-identity-style-choice' => '1'],
            ];
            include __DIR__ . '/core_form_choice.php';
            ?>
        <?php endforeach; ?>
    </div>
</fieldset>
