<?php
/** @var array<string,mixed>|null $propertyFormRecord */
$propertyFormRecord = is_array($propertyFormRecord ?? null) ? $propertyFormRecord : null;
$propertyFormEdit = $propertyFormRecord !== null;
$propertyFormView = (string) ($propertyFormView ?? 'hospitality_ops_dashboard');
$propertyFormAction = $propertyFormEdit ? 'update_property_dashboard' : 'create_property_dashboard';
$propertyFormAdminUrl = (string) ($propertyFormAdminUrl ?? 'admin.php?view=hospitality_ops_dashboard');
$propertyFormRouteUrl = (string) ($propertyFormRouteUrl ?? 'router.php?view=hospitality_ops_dashboard');
$propertyFormContext = $propertyFormEdit
    ? '&open_edit_property=' . (int) ($propertyFormRecord['id'] ?? 0)
    : '&open_create=property';
$propertyFormTitle = $propertyFormEdit ? 'Editar alojamiento' : 'Completar alojamiento';
if ($propertyFormView === 'hospitality_ops_habitaciones') {
    $propertyFormAction = $propertyFormEdit ? 'update_property' : 'create_property';
}
?>
<div id="hospitality-property-form-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="hospitality-property-form-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <p class="label-mono text-[9px] text-secondary">Hospedaje · Alojamiento</p>
                    <h3 id="hospitality-property-form-title" class="text-xl font-display font-bold text-primary"><?php echo s($propertyFormTitle); ?></h3>
                    <p class="mt-1 text-sm text-secondary">La configuración del negocio, ubicación y datos operativos.</p>
                </div>
                <a href="<?php echo s($propertyFormAdminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($propertyFormRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($propertyFormAdminUrl); ?>" class="core-pines-modal__close" aria-label="Cerrar">×</a>
            </header>
            <form method="post" action="router.php?view=<?php echo s($propertyFormView); ?>&action=<?php echo s($propertyFormAction); ?><?php echo s($propertyFormContext); ?>" hx-post="router.php?view=<?php echo s($propertyFormView); ?>&action=<?php echo s($propertyFormAction); ?><?php echo s($propertyFormContext); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($propertyFormAdminUrl); ?>" data-core-select-engine="native" class="core-pines-modal__form">
                <div class="core-pines-modal__body grid gap-3 md:grid-cols-2">
                    <?php if ($propertyFormEdit): ?><input type="hidden" name="id" value="<?php echo (int) ($propertyFormRecord['id'] ?? 0); ?>"><?php endif; ?>
                    <input type="text" name="name" required placeholder="Nombre del alojamiento" value="<?php echo s((string) ($propertyFormRecord['name'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <input type="text" name="code" required placeholder="Código interno" value="<?php echo s((string) ($propertyFormRecord['code'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <select name="property_type" data-core-select data-core-select-engine="native" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                        <?php foreach (hos_property_type_options() as $value => $label): ?><option value="<?php echo s($value); ?>" <?php echo (($propertyFormRecord['property_type'] ?? 'hotel') === $value) ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?>
                    </select>
                    <select name="star_rating" data-core-select data-core-select-engine="native" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm" aria-label="Categoría">
                        <?php for ($stars = 0; $stars <= 5; $stars++): ?><option value="<?php echo $stars; ?>" <?php echo ((int) ($propertyFormRecord['star_rating'] ?? 0) === $stars) ? 'selected' : ''; ?>><?php echo $stars === 0 ? 'Sin categoría' : $stars . ' estrellas'; ?></option><?php endfor; ?>
                    </select>
                    <input id="hospitality-property-city" type="text" name="city" placeholder="Ciudad" value="<?php echo s((string) ($propertyFormRecord['city'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <input type="text" name="contact_phone" placeholder="Teléfono" value="<?php echo s((string) ($propertyFormRecord['contact_phone'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <input type="email" name="contact_email" placeholder="Email" value="<?php echo s((string) ($propertyFormRecord['contact_email'] ?? '')); ?>" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm">
                    <label class="grid gap-1 text-xs text-primary md:col-span-2"><span class="label-mono text-[9px] text-secondary">Dirección del alojamiento</span><input id="hospitality-property-address" type="text" name="address_line" autocomplete="street-address" data-address-autocomplete="1" data-addr-country-codes="es" data-addr-limit="6" data-addr-city-target="#hospitality-property-city" data-addr-lat-target="#hospitality-property-latitude" data-addr-lon-target="#hospitality-property-longitude" value="<?php echo s((string) ($propertyFormRecord['address_line'] ?? '')); ?>" placeholder="Empieza a escribir y selecciona una dirección" class="rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm"></label>
                    <p id="hospitality-property-address-status" class="text-xs text-secondary md:col-span-2">Las sugerencias proceden de OpenStreetMap. Selecciona una para completar la dirección.</p>
                    <input id="hospitality-property-latitude" type="hidden" name="latitude" value="<?php echo s((string) ($propertyFormRecord['latitude'] ?? '')); ?>">
                    <input id="hospitality-property-longitude" type="hidden" name="longitude" value="<?php echo s((string) ($propertyFormRecord['longitude'] ?? '')); ?>">
                    <?php if ($propertyFormEdit): ?><label class="inline-flex items-center gap-2 text-sm text-primary md:col-span-2"><input type="checkbox" name="is_active" value="1" <?php echo !empty($propertyFormRecord['is_active']) ? 'checked' : ''; ?>> Alojamiento operativo</label><?php endif; ?>
                </div>
                <div class="core-pines-modal__footer">
                    <a href="<?php echo s($propertyFormAdminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($propertyFormRouteUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($propertyFormAdminUrl); ?>" class="rounded-md border border-secondary/20 px-4 py-2 text-sm text-primary">Cancelar</a>
                    <button type="submit" class="rounded-md bg-tertiary px-4 py-2 text-sm font-semibold text-white"><?php echo $propertyFormEdit ? 'Guardar cambios' : 'Guardar alojamiento'; ?></button>
                </div>
            </form>
        </section>
    </div>
</div>
<script data-fragment-script="hospitality-property-address-autocomplete">(function(){var root=document.getElementById('hospitality-property-form-modal');var input=root&&root.querySelector('#hospitality-property-address');var lat=root&&root.querySelector('#hospitality-property-latitude');var lon=root&&root.querySelector('#hospitality-property-longitude');var status=root&&root.querySelector('#hospitality-property-address-status');if(!input||!lat||!lon||!status||root.dataset.addressBound==='1')return;root.dataset.addressBound='1';input.addEventListener('input',function(){lat.value='';lon.value='';status.textContent='Selecciona una sugerencia para completar la dirección.';});input.addEventListener('address:resolved',function(event){var suggestion=event.detail&&event.detail.suggestion?event.detail.suggestion:{};status.textContent=suggestion.label?'Dirección seleccionada: '+suggestion.label:'Dirección seleccionada.';});if(lat.value&&lon.value)status.textContent='Dirección guardada. Puedes cambiarla seleccionando otra sugerencia.';}());</script>
