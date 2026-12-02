<?php
/** Shared Client/Prospect multipart control. */
use App\CRM\CommercialIdentity;
$commercialIdentityFormEntityType = (string) ($commercialIdentityFormEntityType ?? '');
$commercialIdentityFormEntityId = (int) ($commercialIdentityFormEntityId ?? 0);
$commercialIdentityFormRow = is_array($commercialIdentityFormRow ?? null) ? $commercialIdentityFormRow : [];
$commercialIdentityFormAction = (string) ($commercialIdentityFormAction ?? '');
$commercialIdentityFormIdentity = CommercialIdentity::fromRow($commercialIdentityFormEntityType, $commercialIdentityFormRow);
?>
<section class="border-t border-secondary/10 pt-4" data-commercial-identity-form="1">
    <p class="label-mono text-[9px] text-secondary">Identidad visual</p>
    <form class="mt-2 space-y-3" hx-post="<?php echo s($commercialIdentityFormAction); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" enctype="multipart/form-data">
        <input type="hidden" name="id" value="<?php echo $commercialIdentityFormEntityId; ?>">
        <?php
        $commercialIdentityPickerIdPrefix = 'commercial-identity-' . $commercialIdentityFormEntityType . '-' . $commercialIdentityFormEntityId;
        $commercialIdentityPickerSelectedStyle = (string) $commercialIdentityFormIdentity['style'];
        $commercialIdentityPickerPreviewSeed = (string) $commercialIdentityFormIdentity['seed'];
        include __DIR__ . '/commercial_identity_picker.php';
        unset($commercialIdentityPickerIdPrefix, $commercialIdentityPickerSelectedStyle, $commercialIdentityPickerPreviewSeed);
        ?>
        <label class="block"><span class="label-mono text-[9px] text-secondary">Foto privada</span>
            <input type="file" name="avatar_file" accept="image/jpeg,image/png,image/gif,image/webp" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="false" data-core-filepond-max-files="1" data-core-filepond-max-file-size="5MB" data-core-filepond-label-idle="Arrastra una foto o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" class="mt-1 <?php echo ui_field_classes('file'); ?>">
        </label>
        <p class="label-mono text-[8px] text-secondary">Máximo 5 MB; las fotos de más de 900 KB se optimizan al guardar. La foto queda protegida por el permiso de lectura de esta ficha.</p>
        <div class="flex flex-wrap gap-2">
            <button type="submit" name="avatar_action" value="preset" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Usar generado</button>
            <button type="submit" name="avatar_action" value="photo" class="<?php echo ui_button_classes('primary', 'sm'); ?>">Guardar foto</button>
            <?php if ($commercialIdentityFormIdentity['media_id'] > 0): ?><button type="submit" name="avatar_action" value="remove_photo" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">Quitar foto</button><?php endif; ?>
        </div>
    </form>
</section>
