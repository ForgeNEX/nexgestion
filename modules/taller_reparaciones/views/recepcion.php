<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/vehicle_components.php';

tr_workshop_ensure_operational_schema($pdo);
$settings = tr_settings_get($pdo);

$actionOk = null;
$actionError = null;
$actionMessage = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = (string) ($module_action_result['message'] ?? '');
}

$clients = [];
$vehicles = [];
$staffUsers = [];
try {
    $clientsStmt = $pdo->query("SELECT id, name, email FROM clients WHERE lifecycle_stage='cliente' ORDER BY name ASC LIMIT 500");
    $clients = $clientsStmt ? $clientsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $vehiclesStmt = $pdo->query("SELECT id, client_id, plate, brand, model, mileage, color FROM mod_tr_vehicles ORDER BY created_at DESC LIMIT 300");
    $vehicles = $vehiclesStmt ? $vehiclesStmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $staffUsers = tr_fetch_active_users_basic($pdo, 250);
} catch (Throwable $e) {
    $actionError = 'No se pudieron cargar clientes, vehículos o responsables.';
}

$orderTypeOptions = tr_order_type_options();
$priorityOptions = tr_priority_options();
$fuelLevelOptions = tr_fuel_level_options();
$intakeChecklistOptions = tr_intake_checklist_options();
$defaultVehicleColor = tr_vehicle_normalize_color('');
?>

<div class="space-y-6" id="tr-recepcion-root">
    <?php if ($actionOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($actionMessage !== '' ? $actionMessage : 'Guardado correctamente.'); ?>">
            <p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($actionMessage !== '' ? $actionMessage : 'Guardado correctamente.'); ?></p>
        </div>
    <?php endif; ?>
    <?php if ($actionError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>">
            <p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <?php ob_start(); ?><div class="flex flex-wrap items-center gap-2"><button type="button" hx-get="router.php?view=tr_activos" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Órdenes activas</button><button type="button" hx-get="router.php?view=tr_panel" hx-target="#main-content" class="px-4 py-2 rounded-md border border-secondary/20 text-secondary label-mono text-[10px] uppercase">Volver al panel</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php $moduleHeroKey = 'default'; $moduleHeroTitle = (string) ($settings['texts']['reception_title'] ?? 'Recepción de Vehículos'); $moduleHeroDescription = 'Ficha de entrada operativa para abrir una orden con responsable, promesa de entrega, checklist y conformidad del cliente.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>

    <form hx-post="router.php?view=tr_recepcion&action=save_order" hx-target="#main-content" hx-swap="innerHTML" enctype="multipart/form-data" class="space-y-6">
        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Titular y unidad</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Cliente y vehículo</h3>
                </div>
                <span class="label-mono text-[9px] text-secondary">Paso 1</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="xl:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Cliente</label>
                    <select id="tr-client-id" name="client_id" required data-core-select data-core-select-placeholder="Selecciona cliente" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <option value="">Selecciona cliente</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>">
                                <?php echo s((string) $c['name']); ?><?php echo ($c['email'] ?? '') !== '' ? ' · ' . s((string) $c['email']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="xl:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Vehículo existente</label>
                    <select id="tr-vehicle-id" name="vehicle_id" data-core-select data-core-select-search="true" data-core-select-placeholder="Crear nuevo o elegir existente" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <option value="0">Crear nuevo</option>
                        <?php foreach ($vehicles as $v): ?>
                            <option
                                value="<?php echo (int) $v['id']; ?>"
                                data-client-id="<?php echo (int) ($v['client_id'] ?? 0); ?>"
                                data-plate="<?php echo s((string) ($v['plate'] ?? '')); ?>"
                                data-brand="<?php echo s((string) ($v['brand'] ?? '')); ?>"
                                data-model="<?php echo s((string) ($v['model'] ?? '')); ?>"
                                data-mileage="<?php echo s((string) ($v['mileage'] ?? '')); ?>"
                                data-color="<?php echo s(tr_vehicle_normalize_color((string) ($v['color'] ?? ''))); ?>"
                            >
                                <?php echo s((string) $v['plate']); ?> · <?php echo s(trim((string) ($v['brand'] ?? '') . ' ' . (string) ($v['model'] ?? ''))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="label-mono text-[9px] text-secondary mt-1">Solo se listan vehículos del cliente seleccionado.</p>
                </div>

                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Matrícula</label>
                    <input id="tr-plate" type="text" name="plate" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 uppercase" placeholder="1234ABC">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">VIN</label>
                    <input id="tr-vin" type="text" name="vin" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20 uppercase" placeholder="Número de bastidor">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Marca</label>
                    <input id="tr-brand" type="text" name="brand" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Modelo</label>
                    <input id="tr-model" type="text" name="model" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
                <div>
                    <label for="tr-color" class="label-mono text-[10px] text-secondary block mb-2">Color de carrocería</label>
                    <div class="flex items-center gap-2 rounded-md border border-secondary/20 bg-neutral px-2 py-2">
                        <input id="tr-color" type="color" name="color" value="<?php echo s($defaultVehicleColor); ?>" data-vehicle-color class="h-9 w-12 shrink-0 cursor-pointer rounded border-0 bg-transparent p-0">
                        <output for="tr-color" data-vehicle-color-value class="label-mono text-[10px] text-secondary"><?php echo s(strtoupper($defaultVehicleColor)); ?></output>
                    </div>
                    <p class="label-mono text-[9px] text-secondary mt-1">Se guarda en el vehículo y colorea su carrocería en el mapa técnico.</p>
                </div>

                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Año</label>
                    <input type="number" min="1950" max="2100" name="model_year" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Kilometraje</label>
                    <input id="tr-mileage" type="number" min="0" name="mileage" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="0">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Apellido seguridad</label>
                    <input type="text" name="security_lastname" required class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Apellido de verificación">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Tipo de orden</label>
                    <select name="order_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo de orden" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <?php foreach ($orderTypeOptions as $value => $label): ?>
                            <option value="<?php echo s($value); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Planificación</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Responsable y compromiso</h3>
                </div>
                <span class="label-mono text-[9px] text-secondary">Paso 2</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Responsable técnico</label>
                    <select name="assigned_user_id" data-core-select data-core-select-placeholder="Asignar responsable" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <option value="">Sin asignar</option>
                        <?php foreach ($staffUsers as $staff): ?>
                            <option value="<?php echo (int) ($staff['id'] ?? 0); ?>">
                                <?php echo s((string) ($staff['name'] ?? 'Usuario')); ?><?php echo (($staff['email'] ?? '') !== '') ? ' · ' . s((string) $staff['email']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Prioridad</label>
                    <select name="priority" data-core-select data-core-select-search="false" data-core-select-placeholder="Prioridad" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <?php foreach ($priorityOptions as $value => $label): ?>
                            <option value="<?php echo s($value); ?>" <?php echo $value === 'media' ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Entrega prometida</label>
                    <input type="text" name="promised_delivery_at" data-core-datepicker data-core-datepicker-enable-time="true" data-core-datepicker-alt-format="d/m/Y H:i" data-core-datepicker-value-format="Y-m-d\TH:i" data-core-datepicker-placeholder="Entrega prometida" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Nº de llaves</label>
                    <input type="number" min="0" max="10" name="intake_key_count" value="1" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                </div>
            </div>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Recepción física</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Checklist de entrada</h3>
                </div>
                <span class="label-mono text-[9px] text-secondary">Paso 3</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                <div>
                    <label class="label-mono text-[10px] text-secondary block mb-2">Combustible</label>
                    <select name="intake_fuel_level" data-core-select data-core-select-search="false" data-core-select-placeholder="Nivel de combustible" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20">
                        <option value="">No indicado</option>
                        <?php foreach ($fuelLevelOptions as $value => $label): ?>
                            <option value="<?php echo s($value); ?>"><?php echo s($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Testigos / avisos observados</label>
                    <input type="text" name="intake_warning_lights" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="ABS, motor, mantenimiento, airbag...">
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Accesorios entregados</label>
                    <textarea name="intake_accessories" rows="3" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Documentación, tornillo antirrobo, cargador, silla infantil, mando..."></textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Daños visibles / observaciones de entrada</label>
                    <textarea name="intake_visible_damage" rows="3" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Golpe aleta delantera, rayas paragolpes, interior sucio..."></textarea>
                </div>
            </div>

            <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-4">
                <p class="label-mono text-[10px] text-secondary mb-3">Confirmaciones de recepción</p>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                    <?php foreach ($intakeChecklistOptions as $checkKey => $checkLabel): ?>
                        <label class="inline-flex items-center gap-2 rounded-md border border-secondary/10 bg-surface px-3 py-2 text-sm text-primary">
                            <input type="checkbox" name="intake_checklist[<?php echo s($checkKey); ?>]" value="1" class="rounded border-secondary/30 text-tertiary focus:ring-tertiary/30">
                            <span><?php echo s($checkLabel); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Avería y conformidad</p>
                    <h3 class="font-display font-bold text-primary uppercase tracking-tight">Descripción y firma</h3>
                </div>
                <span class="label-mono text-[9px] text-secondary">Paso 4</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Motivo de avería</label>
                    <textarea name="breakdown_reason" required rows="3" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Síntoma reportado por el cliente, cuándo ocurre y cualquier contexto útil"></textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="label-mono text-[10px] text-secondary block mb-2">Notas generales</label>
                    <textarea name="general_notes" rows="3" class="w-full bg-neutral px-4 py-3 rounded-md text-sm border border-secondary/20" placeholder="Observaciones internas de recepción"></textarea>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="label-mono text-[10px] text-secondary">Firma de recepción</p>
                            <p class="text-sm text-primary">Recoge la conformidad básica del cliente al dejar el vehículo.</p>
                        </div>
                        <button type="button" id="tr-signature-clear" class="px-3 py-2 rounded-md border border-secondary/20 label-mono text-[10px] text-primary hover:text-tertiary transition-all">Limpiar</button>
                    </div>
                    <div class="rounded-lg border border-secondary/20 bg-white overflow-hidden">
                        <canvas id="tr-signature-pad" class="block w-full h-[180px]"></canvas>
                    </div>
                    <input type="hidden" name="intake_signature_data" id="tr-signature-data" value="">
                    <p class="label-mono text-[9px] text-secondary">La firma queda asociada a la orden para consulta interna.</p>
                </div>

                <div class="rounded-lg border border-secondary/15 bg-neutral/30 p-4 space-y-3">
                    <p class="label-mono text-[10px] text-secondary">Soporte fotográfico</p>
                    <p class="text-sm text-primary">Puedes dejar ya fotos y documentos básicos de recepción. Al guardar la orden quedarán también accesibles desde <strong>Medios</strong>.</p>
                    <div class="rounded-lg border border-secondary/10 bg-surface p-4 space-y-3">
                        <input
                            id="tr-intake-media"
                            type="file"
                            name="intake_media[]"
                            accept=".jpg,.jpeg,.png,.webp,.pdf"
                            multiple
                            data-core-filepond
                            data-core-filepond-store-as-file="true"
                            data-core-filepond-multiple="true"
                            data-core-filepond-max-files="8"
                            data-core-filepond-max-file-size="12MB"
                            data-core-filepond-accepted=".jpg,.jpeg,.png,.webp,.pdf"
                            data-core-filepond-label-idle="Arrastra fotos o PDFs de recepción o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>"
                            data-core-filepond-expected-types="JPG, PNG, WEBP o PDF"
                            class="w-full"
                        >
                        <div>
                            <p class="label-mono text-[9px] text-secondary mb-1">Recomendado al registrar</p>
                            <ul class="space-y-1 text-sm text-primary">
                                <li>• Foto frontal matrícula</li>
                                <li>• Foto de daños visibles</li>
                                <li>• Foto cuadro con kilometraje/testigos</li>
                                <li>• Documento adicional si aplica</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="px-6 py-2.5 rounded-md bg-tertiary text-white font-display font-bold text-sm uppercase tracking-tight">Registrar ingreso</button>
        </div>
    </form>
</div>

<script src="<?php echo s(app_path('assets/vendor/signature_pad/signature_pad.umd.min.js?v=1')); ?>"></script>
<script>
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(document);
    }
    if (window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
        window.CoreFilePond.mount(document);
    }

    const clientSelect = document.getElementById('tr-client-id');
    const vehicleSelect = document.getElementById('tr-vehicle-id');
    const plateInput = document.getElementById('tr-plate');
    const vinInput = document.getElementById('tr-vin');
    const brandInput = document.getElementById('tr-brand');
    const modelInput = document.getElementById('tr-model');
    const mileageInput = document.getElementById('tr-mileage');
    const colorInput = document.getElementById('tr-color');
    const colorValue = document.querySelector('[data-vehicle-color-value]');
    const defaultVehicleColor = <?php echo json_encode($defaultVehicleColor, JSON_UNESCAPED_SLASHES); ?>;

    const setVehicleColor = (value) => {
        const normalized = /^#[0-9a-f]{6}$/i.test(String(value || '')) ? String(value).toLowerCase() : defaultVehicleColor;
        if (colorInput) colorInput.value = normalized;
        if (colorValue) colorValue.textContent = normalized.toUpperCase();
    };

    const hydrateVehicleFields = () => {
        if (!(vehicleSelect instanceof HTMLSelectElement)) return;
        const selectedOption = vehicleSelect.selectedOptions && vehicleSelect.selectedOptions.length > 0 ? vehicleSelect.selectedOptions[0] : null;
        if (!(selectedOption instanceof HTMLOptionElement) || String(selectedOption.value || '0') === '0') {
            return;
        }
        if (plateInput && String(plateInput.value || '').trim() === '') plateInput.value = String(selectedOption.dataset.plate || '').trim().toUpperCase();
        if (brandInput && String(brandInput.value || '').trim() === '') brandInput.value = String(selectedOption.dataset.brand || '').trim();
        if (modelInput && String(modelInput.value || '').trim() === '') modelInput.value = String(selectedOption.dataset.model || '').trim();
        if (mileageInput && String(mileageInput.value || '').trim() === '') mileageInput.value = String(selectedOption.dataset.mileage || '').trim();
        setVehicleColor(selectedOption.dataset.color || defaultVehicleColor);
    };

    const filterVehiclesByClient = () => {
        if (!(clientSelect instanceof HTMLSelectElement) || !(vehicleSelect instanceof HTMLSelectElement)) return;
        const selectedClientId = String(clientSelect.value || '').trim();
        Array.from(vehicleSelect.options).forEach((opt, idx) => {
            if (idx === 0) {
                opt.hidden = false;
                return;
            }
            const ownerId = String(opt.getAttribute('data-client-id') || '').trim();
            opt.hidden = selectedClientId === '' ? true : ownerId !== selectedClientId;
        });
        vehicleSelect.value = '0';
        setVehicleColor(defaultVehicleColor);
        if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
            window.requestAnimationFrame(() => window.CoreSelect.mount(document));
        }
    };

    clientSelect?.addEventListener('change', filterVehiclesByClient);
    vehicleSelect?.addEventListener('change', hydrateVehicleFields);
    colorInput?.addEventListener('input', () => setVehicleColor(colorInput.value));
    [plateInput, vinInput].forEach((input) => {
        input?.addEventListener('input', () => {
            input.value = String(input.value || '').toUpperCase().replace(/\s+/g, '');
        });
    });

    filterVehiclesByClient();

    const canvas = document.getElementById('tr-signature-pad');
    const hidden = document.getElementById('tr-signature-data');
    const clearBtn = document.getElementById('tr-signature-clear');
    if (canvas instanceof HTMLCanvasElement && hidden instanceof HTMLInputElement && window.SignaturePad) {
        const resizeCanvas = () => {
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            const rect = canvas.getBoundingClientRect();
            canvas.width = Math.max(1, Math.floor(rect.width * ratio));
            canvas.height = Math.max(1, Math.floor(rect.height * ratio));
            const ctx = canvas.getContext('2d');
            if (ctx) ctx.scale(ratio, ratio);
        };
        resizeCanvas();
        const signaturePad = new window.SignaturePad(canvas, {
            backgroundColor: 'rgb(255,255,255)',
            penColor: 'rgb(15,23,42)',
        });
        const syncSignature = () => {
            hidden.value = signaturePad.isEmpty() ? '' : signaturePad.toDataURL('image/png');
        };
        ['pointerup', 'mouseup', 'touchend', 'mouseleave'].forEach((eventName) => {
            canvas.addEventListener(eventName, () => {
                window.setTimeout(syncSignature, 0);
            });
        });
        clearBtn?.addEventListener('click', () => {
            signaturePad.clear();
            hidden.value = '';
        });
        window.addEventListener('resize', () => {
            const data = signaturePad.isEmpty() ? null : signaturePad.toData();
            resizeCanvas();
            signaturePad.clear();
            if (data) {
                signaturePad.fromData(data);
                syncSignature();
            }
        }, { passive: true });
    }
})();
</script>
