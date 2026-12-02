<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

re_ensure_schema($pdo);

$id = (int) ($_GET['id'] ?? 0);
$prop = [
    'id' => 0,
    'client_id' => 0,
    'agent_user_id' => 0,
    'ref_code' => '',
    'title' => '',
    'description' => '',
    'slug' => '',
    'property_type' => 'apartment',
    'transaction_type' => 'sale',
    'status' => 'available',
    'visibility_state' => 'public',
    'price' => 0.00,
    'surface_area' => '',
    'bedrooms' => 0,
    'bathrooms' => 0,
    'address' => '',
    'country' => 'España',
    'city' => '',
    'postal_code' => '',
    'province' => '',
    'neighborhood' => '',
    'zone_label' => '',
    'building_block' => '',
    'staircase_label' => '',
    'height_label' => '',
    'door_label' => '',
    'latitude' => '',
    'longitude' => '',
    'year_built' => '',
    'floor_label' => '',
    'usable_area' => '',
    'built_area' => '',
    'energy_rating' => '',
    'energy_consumption_scale' => '',
    'energy_consumption_value' => '',
    'energy_consumption_na' => 0,
    'energy_emissions_scale' => '',
    'energy_emissions_value' => '',
    'energy_emissions_na' => 0,
    'has_elevator' => 0,
    'has_terrace' => 0,
    'terrace_count' => 0,
    'toilets' => 0,
    'balconies' => 0,
    'has_parking' => 0,
    'has_storage_room' => 0,
    'community_fee' => '',
    'community_fee_public' => 0,
    'ibi_fee' => '',
    'ibi_fee_public' => 0,
    'price_on_request' => 0,
    'habitability_certificate' => '',
    'key_delivery_date' => '',
    'housing_use' => '',
    'orientation' => '',
    'storage_detail' => '',
    'garage_detail' => '',
    'land_detail' => '',
    'internal_notes' => '',
    'owner_internal_notes' => '',
    'has_key_holder' => 0,
    'key_holder_detail' => '',
    'honorarios_percent' => '',
    'commission_fixed' => '',
    'commission_payer' => '',
    'mandate_type' => 'none',
    'mandate_status' => 'pending',
    'mandate_reference' => '',
    'mandate_start_date' => '',
    'mandate_end_date' => '',
    'mandate_signed_at' => '',
    'owner_asking_price' => '',
    'recommended_price' => '',
    'valuation_price' => '',
    'owner_minimum_price' => '',
    'owner_requirements' => '',
    'mandate_notes' => '',
    'show_exact_location' => 0,
    'use_title_on_web' => 1,
    'captor_user_id' => 0,
    'office_label' => '',
    'features_json' => '[]',
    'description_json' => '',
    'is_exclusive' => 0,
    'is_featured' => 0,
    'captured_at' => '',
];
$clients = [];
$prospects = [];
$agents = [];
$owner = null;
$images = [];
$documents = [];
$compliance = ['score' => 100, 'ready' => true, 'required' => 0, 'validated' => 0, 'pending' => 0, 'expired' => 0, 'rejected' => 0, 'overdue' => 0, 'blockers' => []];
$visits = [];
$propertyMatches = [];
$offers = [];
$reservations = [];
$mediaCounts = array_fill_keys(array_keys(re_media_kind_options()), 0);
$features = [];
$actionOk = null;
$actionError = null;
$actionMessage = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $actionOk = $module_action_result['ok'] ?? false;
    $actionError = $module_action_result['error'] ?? null;
    $actionMessage = $module_action_result['message'] ?? null;
}

try {
    $stmtC = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 500');
    $clients = $stmtC ? $stmtC->fetchAll(PDO::FETCH_ASSOC) : [];
    try {
        $stmtProspects = $pdo->query('SELECT id, name FROM prospects ORDER BY name ASC LIMIT 500');
        $prospects = $stmtProspects ? $stmtProspects->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (Throwable $e) {
        $prospects = [];
    }
    $agents = re_fetch_staff_users($pdo);

    if ($id > 0) {
        $stmtP = $pdo->prepare('SELECT * FROM mod_re_properties WHERE id = ?');
        $stmtP->execute([$id]);
        $row = $stmtP->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $prop = array_merge($prop, $row);
        }

        $stmtI = $pdo->prepare('SELECT * FROM mod_re_images WHERE property_id = ? ORDER BY is_main DESC, sort_order ASC, id ASC');
        $stmtI->execute([$id]);
        $images = $stmtI->fetchAll(PDO::FETCH_ASSOC);

        $stmtM = $pdo->prepare('SELECT media_kind, COUNT(*) FROM mod_re_images WHERE property_id = ? GROUP BY media_kind');
        $stmtM->execute([$id]);
        foreach ($stmtM->fetchAll(PDO::FETCH_KEY_PAIR) as $kind => $count) {
            if (isset($mediaCounts[$kind])) {
                $mediaCounts[$kind] = (int) $count;
            }
        }

        $documents = re_fetch_property_documents($pdo, $id);
        $compliance = re_get_property_compliance($pdo, $id);
        $visits = re_fetch_property_visits($pdo, $id);
        $propertyMatches = re_refresh_property_matches($pdo, $id);
        $offers = re_fetch_property_offers($pdo, $id);
        $reservations = re_fetch_property_reservations($pdo, $id);

        $features = re_decode_features((string) ($prop['features_json'] ?? ''));
        if ((int) ($prop['client_id'] ?? 0) > 0) {
            $stmtOwner = $pdo->prepare('SELECT id, name, email, phone FROM clients WHERE id = ? LIMIT 1');
            $stmtOwner->execute([(int) $prop['client_id']]);
            $owner = $stmtOwner->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    }
} catch (Throwable $e) {
    echo '<div class="p-6 text-red-500">Error al cargar datos.</div>';
    return;
}

$publicUrl = $id > 0 && !empty($prop['slug']) ? app_public_url('inmuebles', ['slug' => (string) $prop['slug']]) : '';
$documentMedia = array_values(array_filter($images, static fn(array $image): bool => (string) ($image['media_kind'] ?? '') === 'document'));
$mainImage = '';
foreach ($images as $imageRow) {
    if (($imageRow['media_kind'] ?? 'photo') === 'photo' && !empty($imageRow['image_path'])) {
        $mainImage = (string) $imageRow['image_path'];
        break;
    }
}
$statusLabel = re_get_status_label((string) $prop['status']);
$statusOptions = re_get_followup_status_options($pdo);
if ($id <= 0 && !array_key_exists((string) $prop['status'], $statusOptions)) {
    $prop['status'] = (string) (array_key_first($statusOptions) ?: 'available');
}
$statusLabel = $statusOptions[(string) $prop['status']] ?? $statusLabel;
$transactionLabel = re_get_transaction_type_label((string) $prop['transaction_type']);
$propertyTypeLabel = re_get_property_type_label((string) $prop['property_type']);
$visibilityLabel = re_get_visibility_label((string) $prop['visibility_state']);
$priceDisplay = re_get_price_label($prop);
$locationSummary = implode(' · ', array_filter([
    (string) ($prop['city'] ?: ''),
    (string) ($prop['zone_label'] ?: ''),
    (string) ($prop['neighborhood'] ?: ''),
])) ?: 'Ubicación por definir';
$surfaceValue = $prop['built_area'] ?: ($prop['surface_area'] ?: $prop['usable_area']);
$surfaceDisplay = !empty($surfaceValue) ? s((string) $surfaceValue) . ' m²' : 'Sin superficie';
$coordsReady = is_numeric($prop['latitude'] ?? null) && is_numeric($prop['longitude'] ?? null);
$activityTimeline = $id > 0 ? re_fetch_property_timeline($pdo, $id, 80) : [];
$mandateTypeOptions = re_get_mandate_type_options();
$mandateStatusOptions = re_get_mandate_status_options();
$commissionPayerOptions = re_get_commission_payer_options();
$documentStatusOptions = re_get_property_document_status_options();
$visitStatusOptions = re_get_visit_status_options();
$visitResultOptions = re_get_visit_result_options();
$visitDatetimeValue = static function (?string $value): string {
    $raw = trim((string) $value);
    return $raw !== '' ? str_replace(' ', 'T', substr($raw, 0, 16)) : '';
};

?>

<style>
    .re-stat-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 1rem;
    }
    .re-date-wrap {
        position: relative;
    }
    .re-date-wrap i {
        position: absolute;
        right: 1rem;
        top: 50%;
        transform: translateY(-50%);
        color: #557d7d;
        pointer-events: none;
    }
    .re-gallery-uploader .filepond--drop-label {
        min-height: 12rem;
    }
    .re-gallery-uploader .filepond--drop-label label {
        font-size: .95rem;
    }
    @media (max-width: 1023px) {
        .re-stat-strip {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 767px) {
        .re-stat-strip {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="re-form-shell animate-in fade-in slide-in-from-bottom-2 duration-500 space-y-6" data-real-estate-form-root="1">
    <?php if ($actionOk === true): ?>
        <div data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s((string) ($actionMessage ?: 'Inmueble guardado correctamente.')); ?>" class="bg-surface border border-secondary/20 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-primary"><?php echo s((string) ($actionMessage ?: 'Inmueble guardado correctamente.')); ?></p>
        </div>
    <?php elseif ($actionError): ?>
        <div data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $actionError); ?>" class="bg-surface border border-secondary/20 rounded-md px-4 py-3">
            <p data-feedback-text="1" class="label-mono text-[10px] text-primary"><?php echo s((string) $actionError); ?></p>
        </div>
    <?php endif; ?>

    <?php
    ob_start();
    ?>
    <a href="router.php?view=re_panel" hx-get="router.php?view=re_panel" hx-target="#main-content" hx-swap="innerHTML" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex items-center gap-2"><i data-core-icon="arrow-left" class="w-4 h-4"></i>Volver a cartera</a>
    <?php if ($publicUrl !== ''): ?>
        <a href="<?php echo s($publicUrl); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Abrir portal</a>
    <?php endif; ?>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    $moduleHeroKey = 'default';
    $moduleHeroTitle = (string) ($prop['title'] ?: ($id > 0 ? 'Inmueble sin título' : 'Nuevo inmueble'));
    $moduleHeroDescription = $locationSummary . ' · ' . $transactionLabel . ' · ' . $propertyTypeLabel;
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-6';
    include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <?php if ($id > 0): ?>
        <nav aria-label="Vistas del inmueble" class="mb-4 flex flex-wrap gap-2">
            <a href="router.php?view=re_map&property_id=<?php echo $id; ?>" hx-get="router.php?view=re_map&property_id=<?php echo $id; ?>" hx-target="#main-content" hx-swap="innerHTML" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Ver en mapa</a>
            <a href="router.php?view=re_followup" hx-get="router.php?view=re_followup" hx-target="#main-content" hx-swap="innerHTML" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Seguimiento</a>
        </nav>
    <?php endif; ?>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-6">
        <div class="rounded-xl border border-secondary/10 bg-surface p-4"><p class="<?php echo s(ui_field_help_classes('sm')); ?>">Precio actual</p><p class="mt-2 text-xl font-semibold text-primary"><?php echo s($priceDisplay); ?></p></div>
        <div class="rounded-xl border border-secondary/10 bg-surface p-4"><p class="<?php echo s(ui_field_help_classes('sm')); ?>">Tipología</p><p class="mt-2 text-base font-semibold text-primary"><?php echo s($propertyTypeLabel); ?></p></div>
        <div class="rounded-xl border border-secondary/10 bg-surface p-4"><p class="<?php echo s(ui_field_help_classes('sm')); ?>">Superficie</p><p class="mt-2 text-base font-semibold text-primary"><?php echo s($surfaceDisplay); ?></p></div>
        <div class="rounded-xl border border-secondary/10 bg-surface p-4"><p class="<?php echo s(ui_field_help_classes('sm')); ?>">Geolocalización</p><p class="mt-2 text-base font-semibold text-primary"><?php echo $coordsReady ? 'Coordenadas listas' : 'Pendiente de pin'; ?></p></div>
    </div>

    <div x-data="{ mediaKind: 'photo' }" class="space-y-6">
        <div id="re-property-tabs" data-core-pines-tabs="1" data-core-pines-tabs-variant="line" class="core-pines-tabs mb-6">
            <div role="tablist" aria-label="Secciones del inmueble" class="core-pines-tabs__list flex gap-2 overflow-x-auto">
                <button id="re-property-tab-details" type="button" role="tab" aria-controls="re-property-panel-details" aria-selected="true" tabindex="0" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">Detalles</button>
                <button id="re-property-tab-location" type="button" role="tab" aria-controls="re-property-panel-location" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">Ubicación</button>
                <?php if ($id > 0): ?>
                    <button id="re-property-tab-gallery" type="button" role="tab" aria-controls="re-property-panel-gallery" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">Multimedia (<?php echo array_sum($mediaCounts); ?>)</button>
                    <button id="re-property-tab-capture" type="button" role="tab" aria-controls="re-property-panel-capture" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">Captación</button>
                    <button id="re-property-tab-documents" type="button" role="tab" aria-controls="re-property-panel-documents" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">Documentación (<?php echo (int) $compliance['score']; ?>%)</button>
                    <button id="re-property-tab-visits" type="button" role="tab" aria-controls="re-property-panel-visits" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">Visitas (<?php echo count($visits); ?>)</button>
                    <button id="re-property-tab-matching" type="button" role="tab" aria-controls="re-property-panel-matching" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">Matching (<?php echo count($propertyMatches); ?>)</button>
                    <button id="re-property-tab-offers" type="button" role="tab" aria-controls="re-property-panel-offers" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">Ofertas / Cierre (<?php echo count($offers) + count($reservations); ?>)</button>
                    <button id="re-property-tab-activity" type="button" role="tab" aria-controls="re-property-panel-activity" aria-selected="false" tabindex="-1" data-core-pines-tab-trigger="1" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('tab'); ?>">Seguimiento (<?php echo count($activityTimeline); ?>)</button>
                <?php endif; ?>
            </div>

        <section id="re-property-panel-details" role="tabpanel" aria-labelledby="re-property-tab-details" tabindex="0" data-core-pines-tabs-panel="1" class="space-y-6">
            <form id="re-property-form" hx-post="router.php?view=re_form&action=save_property" hx-target="#main-content" hx-swap="innerHTML" class="space-y-6">
                <input type="hidden" name="id" value="<?php echo $id; ?>">
                <input type="hidden" name="latitude" value="<?php echo s((string) $prop['latitude']); ?>">
                <input type="hidden" name="longitude" value="<?php echo s((string) $prop['longitude']); ?>">

                <div class="re-stat-strip">
                    <article class="re-stat">
                        <p class="label-mono text-[10px] text-secondary">Escaparate comercial</p>
                        <strong><?php echo s($visibilityLabel); ?></strong>
                    </article>
                    <article class="re-stat">
                        <p class="label-mono text-[10px] text-secondary">Zona de venta</p>
                        <strong><?php echo s($locationSummary); ?></strong>
                    </article>
                    <article class="re-stat">
                        <p class="label-mono text-[10px] text-secondary">Operación</p>
                        <strong><?php echo s($transactionLabel); ?></strong>
                    </article>
                    <article class="re-stat">
                        <p class="label-mono text-[10px] text-secondary">Preparación</p>
                        <strong><?php echo $coordsReady ? 'Lista para mapa' : 'Falta geolocalizar'; ?></strong>
                    </article>
                </div>

                <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                    <div class="xl:col-span-2 space-y-6">
                        <section class="re-card re-card-soft p-5 md:p-6 space-y-5">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <p class="label-mono text-[10px] text-secondary">Bloque público</p>
                                    <h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Identidad comercial</h3>
                                </div>
                                <span class="re-chip-soft">Portal y ficha interna</span>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Título / Nombre público *</label>
                                <input type="text" name="title" required value="<?php echo s((string) $prop['title']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                <label class="inline-flex items-center gap-2 mt-3 text-sm text-primary cursor-pointer">
                                    <input type="checkbox" name="use_title_on_web" value="1" <?php echo !empty($prop['use_title_on_web']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>">
                                    Usar este título en el portal público
                                </label>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Slug público</label>
                                    <input type="text" name="slug" value="<?php echo s((string) $prop['slug']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="atico-en-centro">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Referencia</label>
                                    <input type="text" name="ref_code" value="<?php echo s((string) $prop['ref_code']); ?>" placeholder="REF-001" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Descripción</label>
                                <input type="hidden" name="description" id="re-description" value="<?php echo s((string) $prop['description']); ?>">
                                <input type="hidden" name="description_json" id="re-description-json" value="<?php echo s((string) $prop['description_json']); ?>">
                                <div id="re-description-editor" class="rounded-2xl border border-secondary/15 bg-white min-h-[220px] px-4 py-3"></div>
                                <textarea id="re-description-fallback" rows="8" class="w-full <?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) $prop['description']); ?></textarea>
                                <p class="label-mono text-[9px] text-secondary mt-2">Descripción comercial preparada para ficha pública y portal.</p>
                            </div>
                        </section>

                        <section class="re-card p-5 md:p-6 space-y-5">
                            <div>
                                <p class="label-mono text-[10px] text-secondary">Ubicación comercial</p>
                                <h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Dirección y zonas</h3>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">País</label>
                                    <input type="text" name="country" value="<?php echo s((string) $prop['country']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div class="md:col-span-2 relative">
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Dirección completa</label>
                                    <input id="re-address-input" type="text" name="address" value="<?php echo s((string) $prop['address']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>" autocomplete="off">
                                    <div id="re-address-suggestions" class="hidden absolute z-20 left-0 right-0 mt-2 bg-white border border-secondary/15 rounded-xl shadow-xl overflow-hidden"></div>
                                    <p id="re-address-status" class="label-mono text-[9px] text-secondary mt-2">Escribe una dirección y el sistema sugerirá ubicaciones para rellenar ciudad, provincia y coordenadas.</p>
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Ciudad</label>
                                    <input id="re-city-input" type="text" name="city" value="<?php echo s((string) $prop['city']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Provincia</label>
                                    <input id="re-province-input" type="text" name="province" value="<?php echo s((string) $prop['province']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Código postal</label>
                                    <input id="re-postal-input" type="text" name="postal_code" value="<?php echo s((string) $prop['postal_code']); ?>" data-core-mask="postal_es" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Barrio</label>
                                    <input id="re-neighborhood-input" type="text" name="neighborhood" value="<?php echo s((string) $prop['neighborhood']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Bloque / Edificio</label>
                                    <input type="text" name="building_block" value="<?php echo s((string) $prop['building_block']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Portal / Escalera</label>
                                    <input type="text" name="staircase_label" value="<?php echo s((string) $prop['staircase_label']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Altura</label>
                                    <input type="text" name="height_label" value="<?php echo s((string) $prop['height_label']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Puerta</label>
                                    <input type="text" name="door_label" value="<?php echo s((string) $prop['door_label']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Zona comercial</label>
                                    <input id="re-zone-input" type="text" name="zone_label" value="<?php echo s((string) $prop['zone_label']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Centro, costa norte, zona universitaria...">
                                </div>
                            </div>
                        </section>
                    </div>

                    <div class="space-y-6">
                        <section class="re-card re-highlight-panel p-5 md:p-6 space-y-4">
                            <h3 class="font-bold text-sm text-primary mb-2 border-b border-secondary/10 pb-2">Clasificación y operación</h3>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Propietario</label>
                                <select name="client_id" data-core-select data-core-select-placeholder="Propietario" class="w-full <?php echo ui_field_classes('select'); ?>">
                                    <option value="">-- Sin asignar --</option>
                                    <?php foreach ($clients as $client): ?>
                                        <option value="<?php echo (int) $client['id']; ?>" <?php echo (int) $prop['client_id'] === (int) $client['id'] ? 'selected' : ''; ?>><?php echo s((string) $client['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Agente responsable</label>
                                <select name="agent_user_id" data-core-select data-core-select-placeholder="Agente responsable" class="w-full <?php echo ui_field_classes('select'); ?>">
                                    <option value="">-- Sin asignar --</option>
                                    <?php foreach ($agents as $agent): ?>
                                        <option value="<?php echo (int) $agent['id']; ?>" <?php echo (int) $prop['agent_user_id'] === (int) $agent['id'] ? 'selected' : ''; ?>><?php echo s((string) $agent['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Agente captador</label>
                                <select name="captor_user_id" data-core-select data-core-select-placeholder="Agente captador" class="w-full <?php echo ui_field_classes('select'); ?>">
                                    <option value="">-- Sin asignar --</option>
                                    <?php foreach ($agents as $agent): ?>
                                        <option value="<?php echo (int) $agent['id']; ?>" <?php echo (int) $prop['captor_user_id'] === (int) $agent['id'] ? 'selected' : ''; ?>><?php echo s((string) $agent['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Oficina</label>
                                <input type="text" name="office_label" value="<?php echo s((string) $prop['office_label']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Oficina o delegación">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Operación</label>
                                    <select name="transaction_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Operación" class="w-full <?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (re_get_transaction_type_options() as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>" <?php echo (string) $prop['transaction_type'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Tipo</label>
                                    <select name="property_type" data-core-select data-core-select-search="false" data-core-select-placeholder="Tipo de inmueble" class="w-full <?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (re_get_property_type_options() as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>" <?php echo (string) $prop['property_type'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Estado</label>
                                    <select name="status" data-core-select data-core-select-search="false" data-core-select-placeholder="Estado" class="w-full <?php echo ui_field_classes('select'); ?>">
                                        <?php foreach ($statusOptions as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>" <?php echo (string) $prop['status'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Visibilidad</label>
                                    <select name="visibility_state" data-core-select data-core-select-search="false" data-core-select-placeholder="Visibilidad" class="w-full <?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (re_get_visibility_options() as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>" <?php echo (string) $prop['visibility_state'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Precio (€)</label>
                                    <input type="number" step="0.01" name="price" value="<?php echo number_format((float) $prop['price'], 2, '.', ''); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                    <label class="inline-flex items-center gap-2 mt-2 text-xs text-secondary cursor-pointer">
                                        <input type="checkbox" name="price_on_request" value="1" <?php echo !empty($prop['price_on_request']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>">
                                        Mostrar “A consultar”
                                    </label>
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Fecha captación</label>
                                    <div class="re-date-wrap">
                                        <input type="text" name="captured_at" value="<?php echo s((string) (!empty($prop['captured_at']) ? substr((string) $prop['captured_at'], 0, 10) : '')); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha de captura" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>">
                                        <i data-core-icon="calendar" class="w-4 h-4"></i>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <section class="re-card p-5 md:p-6 space-y-4">
                            <h3 class="font-bold text-sm text-primary mb-2 border-b border-secondary/10 pb-2">Características y comercial</h3>
                            <div class="grid grid-cols-3 gap-2">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Habit.</label>
                                    <input type="number" name="bedrooms" value="<?php echo (int) $prop['bedrooms']; ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Baños</label>
                                    <input type="number" name="bathrooms" value="<?php echo (int) $prop['bathrooms']; ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">m² construidos</label>
                                    <input type="number" name="surface_area" value="<?php echo s((string) $prop['surface_area']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Aseos</label>
                                    <input type="number" min="0" name="toilets" value="<?php echo (int) $prop['toilets']; ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Balcones</label>
                                    <input type="number" min="0" name="balconies" value="<?php echo (int) $prop['balconies']; ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Terrazas</label>
                                    <input type="number" min="0" name="terrace_count" value="<?php echo (int) $prop['terrace_count']; ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Superficie útil</label>
                                    <input type="number" min="0" name="usable_area" value="<?php echo s((string) $prop['usable_area']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Superficie construida (m²)</label>
                                <input type="number" min="0" name="built_area" value="<?php echo s((string) $prop['built_area']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Año construcción</label>
                                    <input type="number" name="year_built" value="<?php echo s((string) $prop['year_built']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Planta</label>
                                    <input type="text" name="floor_label" value="<?php echo s((string) $prop['floor_label']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Certificado energético</label>
                                <select name="energy_rating" data-core-select data-core-select-search="false" data-core-select-placeholder="Etiqueta energética" class="w-full <?php echo ui_field_classes('select'); ?>">
                                    <?php foreach (re_get_energy_rating_options() as $key => $label): ?>
                                        <option value="<?php echo s($key); ?>" <?php echo (string) $prop['energy_rating'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Escala consumo</label>
                                    <select name="energy_consumption_scale" data-core-select data-core-select-search="false" data-core-select-placeholder="Escala consumo" class="w-full <?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (re_get_energy_scale_options() as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>" <?php echo (string) $prop['energy_consumption_scale'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="number" step="0.01" name="energy_consumption_value" value="<?php echo s((string) $prop['energy_consumption_value']); ?>" placeholder="kWh/m² año" class="w-full <?php echo ui_field_classes('text'); ?>">
                                    <label class="inline-flex items-center gap-2 mt-2 text-xs text-secondary cursor-pointer"><input type="checkbox" name="energy_consumption_na" value="1" <?php echo !empty($prop['energy_consumption_na']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"> No disponible</label>
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Escala emisiones</label>
                                    <select name="energy_emissions_scale" data-core-select data-core-select-search="false" data-core-select-placeholder="Escala emisiones" class="w-full <?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (re_get_energy_scale_options() as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>" <?php echo (string) $prop['energy_emissions_scale'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="number" step="0.01" name="energy_emissions_value" value="<?php echo s((string) $prop['energy_emissions_value']); ?>" placeholder="Kg CO₂/m² año" class="w-full <?php echo ui_field_classes('text'); ?>">
                                    <label class="inline-flex items-center gap-2 mt-2 text-xs text-secondary cursor-pointer"><input type="checkbox" name="energy_emissions_na" value="1" <?php echo !empty($prop['energy_emissions_na']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"> No disponible</label>
                                </div>
                            </div>
                            <div class="re-check-grid grid grid-cols-2 gap-2">
                                <label class="flex items-center gap-2 cursor-pointer bg-neutral p-2 rounded border border-secondary/10 hover:border-tertiary/40"><input type="checkbox" name="has_elevator" value="1" <?php echo !empty($prop['has_elevator']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"><span class="label-mono text-[10px] text-primary">Ascensor</span></label>
                                <label class="flex items-center gap-2 cursor-pointer bg-neutral p-2 rounded border border-secondary/10 hover:border-tertiary/40"><input type="checkbox" name="has_terrace" value="1" <?php echo !empty($prop['has_terrace']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"><span class="label-mono text-[10px] text-primary">Terraza</span></label>
                                <label class="flex items-center gap-2 cursor-pointer bg-neutral p-2 rounded border border-secondary/10 hover:border-tertiary/40"><input type="checkbox" name="has_parking" value="1" <?php echo !empty($prop['has_parking']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"><span class="label-mono text-[10px] text-primary">Parking</span></label>
                                <label class="flex items-center gap-2 cursor-pointer bg-neutral p-2 rounded border border-secondary/10 hover:border-tertiary/40"><input type="checkbox" name="has_storage_room" value="1" <?php echo !empty($prop['has_storage_room']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"><span class="label-mono text-[10px] text-primary">Trastero</span></label>
                                <label class="flex items-center gap-2 cursor-pointer bg-neutral p-2 rounded border border-secondary/10 hover:border-tertiary/40"><input type="checkbox" name="is_exclusive" value="1" <?php echo !empty($prop['is_exclusive']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"><span class="label-mono text-[10px] text-primary">Exclusiva</span></label>
                                <label class="flex items-center gap-2 cursor-pointer bg-neutral p-2 rounded border border-secondary/10 hover:border-tertiary/40"><input type="checkbox" name="is_featured" value="1" <?php echo !empty($prop['is_featured']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"><span class="label-mono text-[10px] text-primary">Destacar en portada</span></label>
                            </div>
                            <div>
                                <label class="label-mono text-[10px] text-secondary block mb-1">Equipamiento y características</label>
                                <input id="re-features-input" type="text" value="" placeholder="Busca y añade características" class="w-full <?php echo ui_field_classes('text'); ?>">
                                <input type="hidden" name="features_json" id="re-features-json" value="<?php echo s(re_encode_features($features)); ?>">
                            </div>
                        </section>

                        <section class="re-card p-5 md:p-6 space-y-4">
                            <h3 class="font-bold text-sm text-primary mb-2 border-b border-secondary/10 pb-2">Detalles operativos</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Orientación</label>
                                    <select name="orientation" data-core-select data-core-select-search="false" data-core-select-placeholder="Orientación" class="w-full <?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (re_get_orientation_options() as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>" <?php echo (string) $prop['orientation'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Uso a la firma</label>
                                    <select name="housing_use" data-core-select data-core-select-search="false" data-core-select-placeholder="Uso de la vivienda" class="w-full <?php echo ui_field_classes('select'); ?>">
                                        <?php foreach (re_get_housing_use_options() as $key => $label): ?>
                                            <option value="<?php echo s($key); ?>" <?php echo (string) $prop['housing_use'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Cuota comunidad / mes</label>
                                    <input type="number" step="0.01" name="community_fee" value="<?php echo s((string) $prop['community_fee']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                    <label class="inline-flex items-center gap-2 mt-2 text-xs text-secondary cursor-pointer"><input type="checkbox" name="community_fee_public" value="1" <?php echo !empty($prop['community_fee_public']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"> Mostrar en web</label>
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">IBI / año</label>
                                    <input type="number" step="0.01" name="ibi_fee" value="<?php echo s((string) $prop['ibi_fee']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                    <label class="inline-flex items-center gap-2 mt-2 text-xs text-secondary cursor-pointer"><input type="checkbox" name="ibi_fee_public" value="1" <?php echo !empty($prop['ibi_fee_public']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"> Mostrar en web</label>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Cédula de habitabilidad</label>
                                    <input type="text" name="habitability_certificate" value="<?php echo s((string) $prop['habitability_certificate']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="label-mono text-[10px] text-secondary block mb-1">Fecha entrega llaves</label>
                                    <input type="text" name="key_delivery_date" value="<?php echo s((string) $prop['key_delivery_date']); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div><label class="label-mono text-[10px] text-secondary block mb-1">Detalle trastero</label><input type="text" name="storage_detail" value="<?php echo s((string) $prop['storage_detail']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></div>
                                <div><label class="label-mono text-[10px] text-secondary block mb-1">Detalle garaje</label><input type="text" name="garage_detail" value="<?php echo s((string) $prop['garage_detail']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></div>
                                <div><label class="label-mono text-[10px] text-secondary block mb-1">Detalle terreno</label><input type="text" name="land_detail" value="<?php echo s((string) $prop['land_detail']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <fieldset>
                                    <legend class="label-mono text-[10px] text-secondary block mb-2">Llaveero</legend>
                                    <div class="flex items-center gap-4 text-sm text-primary">
                                        <label class="inline-flex items-center gap-2 cursor-pointer"><input type="radio" name="has_key_holder" value="1" <?php echo !empty($prop['has_key_holder']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"> Sí</label>
                                        <label class="inline-flex items-center gap-2 cursor-pointer"><input type="radio" name="has_key_holder" value="0" <?php echo empty($prop['has_key_holder']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"> No</label>
                                    </div>
                                    <input type="text" name="key_holder_detail" value="<?php echo s((string) $prop['key_holder_detail']); ?>" placeholder="Número o ubicación del llavero" class="w-full <?php echo ui_field_classes('text'); ?>">
                                </fieldset>
                            </div>
                        </section>
                    </div>
                </div>

                <section class="re-card p-5 md:p-6 space-y-5">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="label-mono text-[10px] text-secondary">Captación y mandato</p>
                            <h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Condiciones del propietario</h3>
                            <p class="text-sm text-secondary mt-1">Controla el acuerdo comercial, la valoración y los límites internos sin publicarlos en el portal.</p>
                        </div>
                        <span class="re-chip-soft">Solo equipo interno</span>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Tipo de mandato</span><select name="mandate_type" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach ($mandateTypeOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo (string) $prop['mandate_type'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Estado del mandato</span><select name="mandate_status" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach ($mandateStatusOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo (string) $prop['mandate_status'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Referencia mandato</span><input type="text" name="mandate_reference" value="<?php echo s((string) $prop['mandate_reference']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Contrato / expediente"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Pagador comisión</span><select name="commission_payer" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach ($commissionPayerOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo (string) $prop['commission_payer'] === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 xl:grid-cols-6 gap-3">
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Inicio mandato</span><input type="text" name="mandate_start_date" value="<?php echo s((string) $prop['mandate_start_date']); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Fin mandato</span><input type="text" name="mandate_end_date" value="<?php echo s((string) $prop['mandate_end_date']); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Firma</span><input type="text" name="mandate_signed_at" value="<?php echo s((string) $prop['mandate_signed_at']); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Precio propietario</span><input type="number" step="0.01" min="0" name="owner_asking_price" value="<?php echo s((string) $prop['owner_asking_price']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Precio recomendado</span><input type="number" step="0.01" min="0" name="recommended_price" value="<?php echo s((string) $prop['recommended_price']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Valoración</span><input type="number" step="0.01" min="0" name="valuation_price" value="<?php echo s((string) $prop['valuation_price']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Precio mínimo propietario</span><input type="number" step="0.01" min="0" name="owner_minimum_price" value="<?php echo s((string) $prop['owner_minimum_price']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Comisión fija</span><input type="number" step="0.01" min="0" name="commission_fixed" value="<?php echo s((string) $prop['commission_fixed']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Honorarios (%)</span><input type="number" step="0.01" min="0" max="100" name="honorarios_percent" value="<?php echo s((string) $prop['honorarios_percent']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Requisitos del propietario</span><textarea name="owner_requirements" rows="4" class="w-full <?php echo ui_field_classes('textarea'); ?>" placeholder="Condiciones de precio, plazos, visitas o negociación..."><?php echo s((string) $prop['owner_requirements']); ?></textarea></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Notas del mandato</span><textarea name="mandate_notes" rows="4" class="w-full <?php echo ui_field_classes('textarea'); ?>" placeholder="Observaciones internas del acuerdo..."><?php echo s((string) $prop['mandate_notes']); ?></textarea></label>
                    </div>
                    <div class="flex justify-end border-t border-secondary/10 pt-4"><button type="submit" class="<?php echo ui_button_classes('primary'); ?>">Guardar captación</button></div>
                </section>

                <section class="re-card p-5 md:p-6 space-y-5">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="label-mono text-[10px] text-secondary">Solo equipo interno</p>
                            <h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Operativa y privacidad</h3>
                        </div>
                        <?php if ($owner): ?>
                            <div class="text-right text-sm text-secondary">
                                <strong class="block text-primary"><?php echo s((string) $owner['name']); ?></strong>
                                <span><?php echo s((string) ($owner['phone'] ?: 'Sin teléfono')); ?> · <?php echo s((string) ($owner['email'] ?: 'Sin correo')); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="flex flex-wrap gap-5 text-sm text-primary">
                        <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" name="show_exact_location" value="1" <?php echo !empty($prop['show_exact_location']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"> Mostrar ubicación exacta en el portal</label>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Notas internas del inmueble</label>
                            <textarea name="internal_notes" rows="5" class="w-full <?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) $prop['internal_notes']); ?></textarea>
                        </div>
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-1">Notas internas del propietario</label>
                            <textarea name="owner_internal_notes" rows="5" class="w-full <?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) $prop['owner_internal_notes']); ?></textarea>
                        </div>
                    </div>
                </section>

                <div class="flex justify-end pt-4 border-t border-secondary/10">
                    <button type="submit" class="<?php echo ui_button_classes('primary'); ?>">Guardar inmueble</button>
                </div>
            </form>
        </section>

        <section id="re-property-panel-location" role="tabpanel" aria-labelledby="re-property-tab-location" tabindex="0" data-core-pines-tabs-panel="1" hidden class="space-y-6">
            <div class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="label-mono text-[10px] text-secondary">Geolocalización</p>
                        <h3 class="font-display font-bold text-primary uppercase tracking-tight">Mapa del inmueble</h3>
                    </div>
                    <p class="label-mono text-[9px] text-secondary">Haz click en el mapa para recolocar el pin.</p>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <label>
                        <span class="label-mono text-[10px] text-secondary block mb-1">Latitud</span>
                        <input id="re-map-lat" type="text" value="<?php echo s((string) $prop['latitude']); ?>" readonly class="w-full <?php echo ui_field_classes('text'); ?>">
                    </label>
                    <label>
                        <span class="label-mono text-[10px] text-secondary block mb-1">Longitud</span>
                        <input id="re-map-lng" type="text" value="<?php echo s((string) $prop['longitude']); ?>" readonly class="w-full <?php echo ui_field_classes('text'); ?>">
                    </label>
                </div>
                <div id="re-property-map" data-lat="<?php echo s((string) $prop['latitude']); ?>" data-lng="<?php echo s((string) $prop['longitude']); ?>" class="h-[420px] rounded-xl border border-secondary/10 overflow-hidden bg-neutral"></div>
                <p id="re-property-map-status" class="label-mono text-[9px] text-secondary">Si no hay coordenadas, el mapa arranca centrado en España.</p>
                <div class="flex justify-end">
                    <button type="submit" form="re-property-form" class="<?php echo ui_button_classes('primary'); ?>">Guardar ubicación</button>
                </div>
            </div>
        </section>

        <?php if ($id > 0): ?>
            <section id="re-property-panel-gallery" role="tabpanel" aria-labelledby="re-property-tab-gallery" tabindex="0" data-core-pines-tabs-panel="1" hidden class="space-y-6">
                <div class="re-card re-card-soft p-5 md:p-6 space-y-5">
                    <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
                        <div>
                            <p class="label-mono text-[10px] text-secondary">Pipeline multimedia</p>
                            <h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Multimedia del inmueble</h3>
                            <p class="text-sm text-secondary mt-2 max-w-2xl">Organiza fotos, vídeos, tours 360, planos y documentos internos desde el mismo flujo FilePond del core.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <span class="re-chip-soft">JPG</span>
                            <span class="re-chip-soft">PNG</span>
                            <span class="re-chip-soft">WEBP</span>
                            <span class="re-chip-soft">Máx. 50 MB</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-4 border-b border-secondary/10 pb-3">
                        <?php foreach (re_media_kind_options() as $kind => $label): ?>
                            <button type="button" @click="mediaKind = '<?php echo s($kind); ?>'" :aria-selected="mediaKind === '<?php echo s($kind); ?>'" class="<?php echo ui_selectable_classes('tab'); ?> inline-flex items-center border-b-2 pb-2 text-sm font-semibold">
                                <?php echo s($label); ?> <span class="<?php echo ui_badge_classes('neutral', 'soft', 'xs', true); ?> ml-1"><?php echo (int) ($mediaCounts[$kind] ?? 0); ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <form hx-post="router.php?view=re_form&action=upload_image" hx-target="#main-content" hx-swap="innerHTML" hx-encoding="multipart/form-data" class="re-gallery-uploader space-y-4">
                        <input type="hidden" name="property_id" value="<?php echo $id; ?>">
                        <input type="hidden" name="media_kind" x-bind:value="mediaKind">
                        <div>
                            <label class="label-mono text-[10px] text-secondary block mb-2">Añadir archivos</label>
                            <input
                                type="file"
                                name="images[]"
                                multiple
                                accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,application/pdf"
                                data-core-filepond
                                data-core-filepond-multiple="true"
                                data-core-filepond-max-files="20"
                                data-core-filepond-max-file-size="50MB"
                                data-core-filepond-preview-height="180"
                                data-core-filepond-label-idle="Arrastra archivos aquí o <span class='filepond--label-action'>selecciona archivos</span>"
                                data-core-filepond-accepted-file-types="image/jpeg,image/png,image/webp,video/mp4,video/webm,application/pdf"
                                data-core-filepond-expected-types="JPG, PNG, WEBP, MP4, WEBM o PDF"
                                class="block w-full text-sm text-secondary"
                            >
                        </div>
                        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 border-t border-secondary/10 pt-4">
                            <p class="text-sm text-secondary">Las fotos públicas pueden tener una portada; los documentos internos nunca se publican.</p>
                            <button type="submit" class="<?php echo ui_button_classes('secondary'); ?>"><i data-core-icon="cloud-upload" class="w-4 h-4 mr-2"></i> Subir archivos</button>
                        </div>
                    </form>
                </div>

                <?php if (empty($images)): ?>
                    <div class="p-10 border border-dashed border-secondary/20 rounded-lg text-center bg-surface">
                        <p class="label-mono text-[10px] text-secondary">Aún no hay archivos para este inmueble.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <?php foreach ($images as $img): ?>
                            <?php $mediaKind = (string) ($img['media_kind'] ?? 'photo'); ?>
                            <div x-show="mediaKind === '<?php echo s($mediaKind); ?>'" class="group relative rounded-lg overflow-hidden border border-secondary/10 bg-surface shadow-xs aspect-square">
                                <?php if ($mediaKind === 'photo' || $mediaKind === 'plan'): ?>
                                    <div class="absolute inset-0 bg-cover bg-center transition-transform duration-500 group-hover:scale-105" style="background-image: url('<?php echo s((string) $img['image_path']); ?>');"></div>
                                <?php else: ?>
                                    <div class="absolute inset-0 flex flex-col items-center justify-center gap-3 bg-neutral text-primary p-4 text-center"><i data-core-icon="<?php echo $mediaKind === 'document' ? 'file-text' : ($mediaKind === 'tour360' ? 'map-pin' : 'video'); ?>" class="w-9 h-9"></i><span class="text-sm font-semibold"><?php echo s((string) ($img['label'] ?: basename((string) $img['image_path']))); ?></span></div>
                                <?php endif; ?>
                                <span class="absolute bottom-2 left-2 px-2 py-1 rounded bg-white/90 text-[10px] font-bold text-primary"><?php echo s(re_media_kind_options()[$mediaKind] ?? 'Multimedia'); ?></span>
                                <?php if (!empty($img['is_main'])): ?>
                                    <span class="absolute top-2 left-2 px-2 py-1 rounded bg-white/90 text-[10px] font-bold text-primary">Portada</span>
                                <?php endif; ?>
                                <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-2 backdrop-blur-[2px]">
                                    <form hx-post="router.php?view=re_form&action=delete_image" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Borrar esta imagen definitivamente?">
                                        <input type="hidden" name="property_id" value="<?php echo $id; ?>">
                                        <input type="hidden" name="image_id" value="<?php echo (int) $img['id']; ?>">
                                        <button type="submit" class="flex <?php echo ui_button_classes('danger'); ?>"><i data-core-icon="trash-2" class="w-4 h-4"></i></button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($id > 0): ?>
            <section id="re-property-panel-visits" role="tabpanel" aria-labelledby="re-property-tab-visits" tabindex="0" data-core-pines-tabs-panel="1" hidden class="space-y-6">
                <form hx-post="router.php?view=re_form&action=save_visit" hx-target="#main-content" hx-swap="innerHTML" class="re-card re-card-soft p-5 md:p-6 space-y-4">
                    <input type="hidden" name="property_id" value="<?php echo $id; ?>">
                    <div class="flex items-start justify-between gap-4">
                        <div><p class="label-mono text-[10px] text-secondary">Agenda comercial</p><h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Programar visita</h3><p class="text-sm text-secondary mt-1">La visita se crea también en el calendario general del CRM.</p></div>
                        <a href="router.php?view=calendario" hx-get="router.php?view=calendario" hx-target="#main-content" class="text-xs font-bold text-tertiary hover:text-primary">Abrir calendario</a>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Inicio *</span><input type="datetime-local" name="start_at" required class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Fin</span><input type="datetime-local" name="end_at" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Agente</span><select name="agent_user_id" data-core-select data-core-select-search="true" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="0">Usuario actual</option><?php foreach ($agents as $agent): ?><option value="<?php echo (int) $agent['id']; ?>"><?php echo s((string) $agent['name']); ?></option><?php endforeach; ?></select></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Ubicación</span><input type="text" name="location" value="<?php echo s((string) ($prop['address'] ?: $prop['city'])); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Visitante *</span><input type="text" name="visitor_name" required class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Nombre de la persona"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Cliente</span><select name="client_id" data-core-select data-core-select-search="true" data-core-select-placeholder="Sin cliente" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="0">Sin cliente</option><?php foreach ($clients as $client): ?><option value="<?php echo (int) $client['id']; ?>"><?php echo s((string) $client['name']); ?></option><?php endforeach; ?></select></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Prospecto</span><select name="prospect_id" data-core-select data-core-select-search="true" data-core-select-placeholder="Sin prospecto" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="0">Sin prospecto</option><?php foreach ($prospects as $prospect): ?><option value="<?php echo (int) $prospect['id']; ?>"><?php echo s((string) $prospect['name']); ?></option><?php endforeach; ?></select></label>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Email</span><input type="email" name="visitor_email" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Teléfono</span><input type="text" name="visitor_phone" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Recordatorio</span><select name="reminder_policy" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="inherit">Configuración del calendario</option><option value="custom">Personalizado</option><option value="none">Sin recordatorio</option></select></label>
                        <label><span class="label-mono text-[10px] text-secondary block mb-1">Avisos personalizados</span><input type="text" name="reminder_windows" value="1h,1d" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Ej. 1h,1d"></label>
                    </div>
                    <div class="flex justify-end border-t border-secondary/10 pt-4"><button type="submit" class="<?php echo ui_button_classes('primary'); ?>"><i data-core-icon="calendar-plus" class="w-4 h-4 mr-2"></i>Programar visita</button></div>
                </form>

                <div class="space-y-4">
                    <?php if ($visits === []): ?>
                        <div class="re-card re-card-soft p-8 text-center"><p class="text-sm text-secondary">Todavía no hay visitas programadas para este inmueble.</p></div>
                    <?php else: ?>
                        <?php foreach ($visits as $visit): ?>
                            <?php $visitStatus = (string) ($visit['status'] ?? 'scheduled'); $visitResult = (string) ($visit['result'] ?? ''); ?>
                            <form hx-post="router.php?view=re_form&action=save_visit" hx-target="#main-content" hx-swap="innerHTML" class="re-card re-card-soft p-5 space-y-4">
                                <input type="hidden" name="property_id" value="<?php echo $id; ?>">
                                <input type="hidden" name="visit_id" value="<?php echo (int) $visit['id']; ?>">
                                <input type="hidden" name="calendar_event_id" value="<?php echo (int) ($visit['calendar_event_id'] ?? 0); ?>">
                                <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-3"><div><p class="font-bold text-primary"><?php echo s((string) ($visit['visitor_name'] ?: 'Visitante')); ?></p><p class="text-xs text-secondary mt-1"><?php echo s((string) ($visit['start_at'] ?? 'Sin fecha')); ?> · <?php echo s((string) ($visit['agent_name'] ?? 'Sin agente')); ?><?php if (!empty($visit['client_name'])): ?> · Cliente: <?php echo s((string) $visit['client_name']); ?><?php elseif (!empty($visit['prospect_name'])): ?> · Prospecto: <?php echo s((string) $visit['prospect_name']); ?><?php endif; ?></p></div><a href="router.php?view=calendario&action=preview_event&id=<?php echo (int) ($visit['calendar_event_id'] ?? 0); ?>" class="text-xs font-bold text-tertiary hover:text-primary">Ver evento</a></div>
                                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-3">
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Inicio</span><input type="datetime-local" name="start_at" value="<?php echo s($visitDatetimeValue((string) ($visit['start_at'] ?? ''))); ?>" required class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Fin</span><input type="datetime-local" name="end_at" value="<?php echo s($visitDatetimeValue((string) ($visit['end_at'] ?? ''))); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Estado</span><select name="status" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach ($visitStatusOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo $visitStatus === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Resultado</span><select name="result" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach ($visitResultOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo $visitResult === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Valoración (1–5)</span><input type="number" name="rating" min="1" max="5" value="<?php echo s((string) ($visit['rating'] ?? '')); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                                </div>
                                <label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Feedback / resultado de la visita</span><textarea name="feedback" rows="3" class="w-full <?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) ($visit['feedback'] ?? '')); ?></textarea></label>
                                <div class="flex justify-end"><button type="submit" class="<?php echo ui_button_classes('secondary'); ?>">Guardar seguimiento</button></div>
                            </form>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section id="re-property-panel-matching" role="tabpanel" aria-labelledby="re-property-tab-matching" tabindex="0" data-core-pines-tabs-panel="1" hidden class="space-y-6">
                <div class="re-card re-card-soft p-5 md:p-6 space-y-5">
                    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                        <div><p class="label-mono text-[10px] text-secondary">Cartera de demanda</p><h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Clientes compatibles</h3><p class="mt-1 text-sm text-secondary">La puntuación combina operación, tipología, precio, superficie, estancias, ubicación y características.</p></div>
                        <a href="router.php?view=re_demand" hx-get="router.php?view=re_demand" hx-target="#main-content" class="text-xs font-bold text-tertiary hover:text-primary">Gestionar demanda</a>
                    </div>
                    <?php if ($propertyMatches === []): ?>
                        <div class="rounded-xl border border-dashed border-secondary/20 p-8 text-center"><i data-core-icon="radar" class="w-6 h-6 text-secondary/60"></i><p class="mt-3 text-sm text-secondary">No hay demandas activas compatibles todavía.</p><a href="router.php?view=re_demand" hx-get="router.php?view=re_demand" hx-target="#main-content" class="mt-3 inline-block text-sm font-bold text-tertiary">Crear primer criterio de búsqueda</a></div>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($propertyMatches as $match): ?>
                                <?php $matchCriteria = json_decode((string) ($match['matched_json'] ?? '[]'), true); $matchCriteria = is_array($matchCriteria) ? $matchCriteria : []; $matchPerson = trim((string) ($match['client_name'] ?: ($match['prospect_name'] ?: 'Sin titular'))); $matchStatus = (string) ($match['status'] ?? 'new'); ?>
                                <article class="rounded-xl border border-secondary/10 bg-white/70 p-4">
                                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                        <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><span class="<?php echo ui_badge_classes('info', 'solid', 'md', true); ?>"><?php echo (int) $match['score']; ?>%</span><h4 class="font-bold text-primary"><?php echo s((string) ($match['demand_name'] ?? 'Demanda')); ?></h4></div><p class="mt-1 text-xs text-secondary"><?php echo s($matchPerson); ?><?php if (!empty($match['city'])): ?> · <?php echo s((string) $match['city']); ?><?php endif; ?><?php if (!empty($match['zone_label'])): ?> · <?php echo s((string) $match['zone_label']); ?><?php endif; ?></p><div class="mt-3 flex flex-wrap gap-2"><?php foreach ($matchCriteria as $criterion): ?><span class="<?php echo ui_badge_classes(!empty($criterion['matched']) ? 'success' : 'warning', 'soft', 'sm', true); ?>"><?php echo !empty($criterion['matched']) ? '✓ ' : '• '; ?><?php echo s((string) ($criterion['label'] ?? 'Criterio')); ?></span><?php endforeach; ?></div></div>
                                        <div class="flex shrink-0 flex-wrap items-center gap-2"><a href="router.php?view=re_demand&id=<?php echo (int) $match['demand_profile_id']; ?>" hx-get="router.php?view=re_demand&id=<?php echo (int) $match['demand_profile_id']; ?>" hx-target="#main-content" class="text-xs font-bold text-tertiary">Ver demanda</a><form hx-post="router.php?view=re_form&action=update_match_status" hx-target="#main-content" hx-swap="innerHTML"><input type="hidden" name="property_id" value="<?php echo $id; ?>"><input type="hidden" name="match_id" value="<?php echo (int) $match['id']; ?>"><select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>" onchange="this.form.requestSubmit()"><?php foreach (re_get_match_status_options() as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo $matchStatus === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></form></div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section id="re-property-panel-offers" role="tabpanel" aria-labelledby="re-property-tab-offers" tabindex="0" data-core-pines-tabs-panel="1" hidden class="space-y-6">
                <div class="re-card re-card-soft p-5 md:p-6 space-y-5">
                    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                        <div><p class="label-mono text-[10px] text-secondary">Operación comercial</p><h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Ofertas y cierre</h3><p class="text-sm text-secondary mt-1">Registra ofertas, controla contraofertas, reserva el inmueble y marca la operación como cerrada. Las ofertas también pueden crear una propuesta en el core.</p></div>
                        <a href="router.php?view=propuestas_presupuestos" hx-get="router.php?view=propuestas_presupuestos" hx-target="#main-content" class="text-xs font-bold text-tertiary hover:text-primary">Abrir propuestas del core</a>
                    </div>

                    <form hx-post="router.php?view=re_form&action=save_offer" hx-target="#main-content" hx-swap="innerHTML" class="rounded-xl border border-secondary/10 bg-white/70 p-4 space-y-4">
                        <input type="hidden" name="property_id" value="<?php echo $id; ?>">
                        <div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Nueva operación</p><h4 class="font-bold text-primary">Registrar oferta</h4></div><span class="re-chip-soft px-3 py-1 text-xs">Oferta vinculada al inmueble</span></div>
                        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Cliente</span><select name="client_id" data-core-select data-core-select-search="true" data-core-select-placeholder="Sin cliente" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="0">Sin cliente</option><?php foreach ($clients as $client): ?><option value="<?php echo (int) $client['id']; ?>"><?php echo s((string) $client['name']); ?></option><?php endforeach; ?></select></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Prospecto</span><select name="prospect_id" data-core-select data-core-select-search="true" data-core-select-placeholder="Sin prospecto" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="0">Sin prospecto</option><?php foreach ($prospects as $prospect): ?><option value="<?php echo (int) $prospect['id']; ?>"><?php echo s((string) $prospect['name']); ?></option><?php endforeach; ?></select></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Importe oferta *</span><input type="number" name="offered_price" min="0.01" step="0.01" required class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Ej. 185000"></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Estado inicial</span><select name="status" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach (re_get_offer_status_options() as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo $key === 'draft' ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Señal / depósito</span><input type="number" name="deposit_amount" min="0" step="0.01" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Opcional"></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Contraoferta</span><input type="number" name="counter_offer_price" min="0" step="0.01" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Opcional"></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Válida hasta</span><input type="text" name="valid_until" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Sin fecha"></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Financiación</span><select name="financing_status" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach (re_get_financing_status_options() as $key => $label): ?><option value="<?php echo s($key); ?>"><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                        </div>
                        <label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Condiciones y observaciones</span><textarea name="conditions" rows="3" class="w-full <?php echo ui_field_classes('textarea'); ?>" placeholder="Financiación sujeta a aprobación, muebles incluidos, plazos..."></textarea></label>
                        <div class="flex justify-end border-t border-secondary/10 pt-4"><button type="submit" class="<?php echo ui_button_classes('primary'); ?>"><i data-core-icon="file-pen-line" class="w-4 h-4 mr-2"></i>Guardar oferta</button></div>
                    </form>

                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-3"><h4 class="font-bold text-primary">Historial de ofertas</h4><span class="re-chip-soft px-3 py-1 text-xs"><?php echo count($offers); ?></span></div>
                        <?php if ($offers === []): ?><div class="rounded-xl border border-dashed border-secondary/20 p-6 text-center text-sm text-secondary">Todavía no hay ofertas registradas.</div><?php endif; ?>
                        <?php foreach ($offers as $offer): ?>
                            <?php $offerStatus = (string) ($offer['status'] ?? 'draft'); $offerPerson = (string) ($offer['client_name'] ?: ($offer['prospect_name'] ?: 'Sin titular')); ?>
                            <article class="rounded-xl border border-secondary/10 bg-white/70 p-4">
                                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between"><div><div class="flex flex-wrap items-center gap-2"><span class="<?php echo ui_badge_classes('accent', 'solid', 'sm', true); ?>"><?php echo s((string) ($offer['offer_reference'] ?: 'Oferta #' . $offer['id'])); ?></span><h5 class="font-bold text-primary"><?php echo number_format((float) ($offer['offered_price'] ?? 0), 2, ',', '.'); ?> €</h5></div><p class="mt-1 text-xs text-secondary"><?php echo s($offerPerson); ?><?php if (!empty($offer['valid_until'])): ?> · válida hasta <?php echo s((string) $offer['valid_until']); ?><?php endif; ?><?php if (!empty($offer['core_proposal_id'])): ?> · Propuesta core #<?php echo (int) $offer['core_proposal_id']; ?><?php endif; ?></p><?php if (trim((string) ($offer['conditions'] ?? '')) !== ''): ?><p class="mt-2 text-sm text-secondary whitespace-pre-line"><?php echo s((string) $offer['conditions']); ?></p><?php endif; ?></div><div class="flex items-center gap-2"><form hx-post="router.php?view=re_form&action=update_offer_status" hx-target="#main-content" hx-swap="innerHTML"><input type="hidden" name="property_id" value="<?php echo $id; ?>"><input type="hidden" name="offer_id" value="<?php echo (int) $offer['id']; ?>"><select name="status" data-core-select data-core-select-search="false" class="<?php echo ui_field_classes('select'); ?>" onchange="this.form.requestSubmit()"><?php foreach (re_get_offer_status_options() as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo $offerStatus === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></form></div></div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="re-card re-card-soft p-5 md:p-6 space-y-5">
                    <div><p class="label-mono text-[10px] text-secondary">Reserva y cierre</p><h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Crear reserva</h3><p class="text-sm text-secondary mt-1">Una reserva pendiente o activa marca el inmueble como reservado. Al cerrar, pasa a vendido o alquilado según la operación.</p></div>
                    <form hx-post="router.php?view=re_form&action=save_reservation" hx-target="#main-content" hx-swap="innerHTML" class="rounded-xl border border-secondary/10 bg-white/70 p-4 space-y-4">
                        <input type="hidden" name="property_id" value="<?php echo $id; ?>">
                        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Oferta de origen</span><select name="offer_id" data-core-select data-core-select-search="true" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="0">Sin oferta</option><?php foreach ($offers as $offer): ?><option value="<?php echo (int) $offer['id']; ?>"><?php echo s((string) ($offer['offer_reference'] ?: 'Oferta #' . $offer['id'])); ?> · <?php echo number_format((float) ($offer['offered_price'] ?? 0), 0, ',', '.'); ?> €</option><?php endforeach; ?></select></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Cliente</span><select name="client_id" data-core-select data-core-select-search="true" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="0">Sin cliente</option><?php foreach ($clients as $client): ?><option value="<?php echo (int) $client['id']; ?>"><?php echo s((string) $client['name']); ?></option><?php endforeach; ?></select></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Prospecto</span><select name="prospect_id" data-core-select data-core-select-search="true" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="0">Sin prospecto</option><?php foreach ($prospects as $prospect): ?><option value="<?php echo (int) $prospect['id']; ?>"><?php echo s((string) $prospect['name']); ?></option><?php endforeach; ?></select></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Estado</span><select name="status" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach (re_get_reservation_status_options() as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo $key === 'pending' ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3"><label><span class="label-mono text-[10px] text-secondary block mb-1">Precio reservado *</span><input type="number" name="reservation_price" min="0.01" step="0.01" required class="w-full <?php echo ui_field_classes('text'); ?>"></label><label><span class="label-mono text-[10px] text-secondary block mb-1">Depósito recibido</span><input type="number" name="deposit_amount" min="0" step="0.01" class="w-full <?php echo ui_field_classes('text'); ?>"></label><label><span class="label-mono text-[10px] text-secondary block mb-1">Vence reserva</span><input type="text" name="expires_at" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>"></label><label><span class="label-mono text-[10px] text-secondary block mb-1">Referencia contrato</span><input type="text" name="contract_reference" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Opcional"></label></div>
                        <label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Notas de reserva / cierre</span><textarea name="closing_notes" rows="3" class="w-full <?php echo ui_field_classes('textarea'); ?>" placeholder="Escritura, arras, condiciones de cierre..."></textarea></label>
                        <div class="flex justify-end border-t border-secondary/10 pt-4"><button type="submit" class="<?php echo ui_button_classes('primary'); ?>"><i data-core-icon="lock" class="w-4 h-4 mr-2"></i>Guardar reserva</button></div>
                    </form>

                    <div class="space-y-3"><div class="flex items-center justify-between gap-3"><h4 class="font-bold text-primary">Reservas y cierres</h4><span class="<?php echo ui_badge_classes('neutral', 'soft', 'sm', true); ?>"><?php echo count($reservations); ?></span></div><?php if ($reservations === []): ?><div class="rounded-xl border border-dashed border-secondary/20 p-6 text-center text-sm text-secondary">No hay reservas ni cierres registrados.</div><?php endif; ?><?php foreach ($reservations as $reservation): ?><form hx-post="router.php?view=re_form&action=save_reservation" hx-target="#main-content" hx-swap="innerHTML" class="rounded-xl border border-secondary/10 bg-white/70 p-4 space-y-3"><input type="hidden" name="property_id" value="<?php echo $id; ?>"><input type="hidden" name="reservation_id" value="<?php echo (int) $reservation['id']; ?>"><input type="hidden" name="offer_id" value="<?php echo (int) ($reservation['offer_id'] ?? 0); ?>"><input type="hidden" name="client_id" value="<?php echo (int) ($reservation['client_id'] ?? 0); ?>"><input type="hidden" name="prospect_id" value="<?php echo (int) ($reservation['prospect_id'] ?? 0); ?>"><div class="flex flex-col md:flex-row md:items-center md:justify-between gap-2"><div><h5 class="font-bold text-primary"><?php echo s((string) ($reservation['client_name'] ?: ($reservation['prospect_name'] ?: 'Reserva #' . $reservation['id']))); ?></h5><p class="text-xs text-secondary mt-1"><?php echo number_format((float) ($reservation['reservation_price'] ?? 0), 2, ',', '.'); ?> €<?php if (!empty($reservation['expires_at'])): ?> · vence <?php echo s((string) $reservation['expires_at']); ?><?php endif; ?></p></div><span class="text-xs text-secondary">Reserva #<?php echo (int) $reservation['id']; ?></span></div><div class="grid grid-cols-1 md:grid-cols-3 gap-3"><label><span class="label-mono text-[10px] text-secondary block mb-1">Estado</span><select name="status" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach (re_get_reservation_status_options() as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo (string) ($reservation['status'] ?? '') === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label><label><span class="label-mono text-[10px] text-secondary block mb-1">Referencia contrato</span><input name="contract_reference" value="<?php echo s((string) ($reservation['contract_reference'] ?? '')); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label><label><span class="label-mono text-[10px] text-secondary block mb-1">Depósito</span><input type="number" name="deposit_amount" min="0" step="0.01" value="<?php echo s((string) ($reservation['deposit_amount'] ?? '')); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label></div><input type="hidden" name="reservation_price" value="<?php echo s((string) ($reservation['reservation_price'] ?? 0)); ?>"><label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Notas</span><textarea name="closing_notes" rows="2" class="w-full <?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) ($reservation['closing_notes'] ?? '')); ?></textarea></label><div class="flex justify-end"><button type="submit" class="<?php echo ui_button_classes('secondary'); ?>">Guardar estado</button></div></form><?php endforeach; ?></div>
                </div>
            </section>

            <section id="re-property-panel-documents" role="tabpanel" aria-labelledby="re-property-tab-documents" tabindex="0" data-core-pines-tabs-panel="1" hidden class="space-y-6">
                <div class="re-card re-card-soft p-5 md:p-6 space-y-4">
                    <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
                        <div>
                            <p class="label-mono text-[10px] text-secondary">Control de captación</p>
                            <h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Checklist documental</h3>
                            <p class="text-sm text-secondary mt-1">Los documentos son internos. Controla fecha límite, vigencia real, validación y responsable antes de publicar, reservar o cerrar.</p>
                        </div>
                    <div class="flex flex-wrap gap-2 text-xs"><span class="<?php echo ui_badge_classes($compliance['ready'] ? 'success' : 'warning', 'soft', 'md', true); ?>"><?php echo (int) $compliance['score']; ?>% cumplimiento</span><span class="<?php echo ui_badge_classes('neutral', 'soft', 'md', true); ?>"><?php echo (int) $compliance['validated']; ?>/<?php echo (int) $compliance['required']; ?> validados</span></div>
                    </div>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3"><div class="rounded-xl border border-secondary/10 bg-white/60 p-3"><p class="label-mono text-[9px] text-secondary">Pendientes</p><strong class="text-lg text-primary"><?php echo (int) $compliance['pending']; ?></strong></div><div class="rounded-xl border border-secondary/10 bg-white/60 p-3"><p class="label-mono text-[9px] text-secondary">Caducados</p><strong class="text-lg <?php echo $compliance['expired'] > 0 ? 'text-red-700' : 'text-primary'; ?>"><?php echo (int) $compliance['expired']; ?></strong></div><div class="rounded-xl border border-secondary/10 bg-white/60 p-3"><p class="label-mono text-[9px] text-secondary">Rechazados</p><strong class="text-lg <?php echo $compliance['rejected'] > 0 ? 'text-red-700' : 'text-primary'; ?>"><?php echo (int) $compliance['rejected']; ?></strong></div><div class="rounded-xl border border-secondary/10 bg-white/60 p-3"><p class="label-mono text-[9px] text-secondary">Fuera de plazo</p><strong class="text-lg <?php echo $compliance['overdue'] > 0 ? 'text-amber-700' : 'text-primary'; ?>"><?php echo (int) $compliance['overdue']; ?></strong></div></div>
                    <?php if (!$compliance['ready']): ?><div class="rounded-xl border border-secondary/10 bg-surface p-3 text-sm text-primary"><span class="<?php echo ui_badge_classes('warning', 'soft', 'sm'); ?>">Bloqueos para cerrar</span> <?php echo s(implode(' · ', array_map(static fn(array $blocker): string => (string) ($blocker['label'] ?? 'Documento') . ' — ' . (string) ($blocker['reason'] ?? ''), array_slice($compliance['blockers'], 0, 5)))); ?></div><?php endif; ?>
                    <div class="space-y-3">
                        <?php foreach ($documents as $document): ?>
                            <?php
                            $documentStatus = (string) ($document['status'] ?? 'pending');
                            $dueDate = trim((string) ($document['due_date'] ?? ''));
                            $issuedDate = trim((string) ($document['issued_at'] ?? ''));
                            $expiresDate = trim((string) ($document['expires_at'] ?? ''));
                            $expired = $expiresDate !== '' && $expiresDate < date('Y-m-d') && $documentStatus !== 'not_applicable';
                            $dueExpired = $dueDate !== '' && $dueDate < date('Y-m-d') && !in_array($documentStatus, ['validated', 'not_applicable'], true);
                            ?>
                            <form hx-post="router.php?view=re_form&action=save_document" hx-target="#main-content" hx-swap="innerHTML" class="rounded-xl border border-secondary/10 bg-white/60 p-4 space-y-3">
                                <input type="hidden" name="property_id" value="<?php echo $id; ?>">
                                <input type="hidden" name="document_id" value="<?php echo (int) $document['id']; ?>">
                                <input type="hidden" name="document_type" value="<?php echo s((string) $document['document_type']); ?>">
                                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-6 gap-3 items-end">
                                    <label class="xl:col-span-2"><span class="label-mono text-[10px] text-secondary block mb-1">Documento</span><input type="text" name="label" value="<?php echo s((string) $document['label']); ?>" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Categoría</span><select name="category" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach ($documentCategoryOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo (string) ($document['category'] ?? 'legal') === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Estado</span><select name="status" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><?php foreach ($documentStatusOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo $documentStatus === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Fecha límite</span><input type="text" name="due_date" value="<?php echo s($dueDate); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">PDF privado</span><select name="media_id" data-core-select data-core-select-search="false" data-core-select-placeholder="Sin adjunto" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="0">Sin adjunto</option><?php foreach ($documentMedia as $media): ?><option value="<?php echo (int) $media['id']; ?>" <?php echo (int) ($document['media_id'] ?? 0) === (int) $media['id'] ? 'selected' : ''; ?>><?php echo s((string) ($media['label'] ?: basename((string) $media['image_path']))); ?></option><?php endforeach; ?></select></label>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Fecha de emisión</span><input type="text" name="issued_at" value="<?php echo s($issuedDate); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Sin fecha"></label>
                                    <label><span class="label-mono text-[10px] text-secondary block mb-1">Válido hasta / caducidad</span><input type="text" name="expires_at" value="<?php echo s($expiresDate); ?>" data-core-datepicker data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Sin caducidad"></label>
                                    <div class="rounded-md border border-secondary/10 bg-neutral/40 px-3 py-2 text-xs text-secondary flex items-center gap-2">
                                        <?php if ($expired): ?><span class="<?php echo ui_badge_classes('danger', 'soft', 'xs'); ?>">Caducado</span><?php elseif ($dueExpired): ?><span class="<?php echo ui_badge_classes('warning', 'soft', 'xs'); ?>">Fecha límite vencida</span><?php else: ?><span>La fecha límite es operativa; la caducidad indica validez real.</span><?php endif; ?>
                                        <?php if (!empty($document['validated_by_name'])): ?><span class="ml-auto">Validó: <?php echo s((string) $document['validated_by_name']); ?></span><?php endif; ?>
                                    </div>
                                </div>
                                <div class="flex flex-col md:flex-row md:items-center gap-3">
                                    <label class="inline-flex items-center gap-2 text-xs text-primary"><input type="checkbox" name="is_required" value="1" <?php echo !empty($document['is_required']) ? 'checked' : ''; ?> class="<?php echo ui_field_classes('choice'); ?>"> Obligatorio</label>
                                    <?php if (!empty($document['media_path'])): ?><a href="router.php?view=re_form&action=download_document&document_id=<?php echo (int) $document['id']; ?>" target="_blank" class="text-xs font-bold text-tertiary hover:text-primary">Abrir adjunto privado</a><?php endif; ?>
                                    <div class="flex-1"></div>
                                    <button type="submit" class="<?php echo ui_button_classes('secondary'); ?>">Guardar documento</button>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Notas operativas</span><input type="text" name="notes" value="<?php echo s((string) ($document['notes'] ?? '')); ?>" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Observaciones o pendiente concreto..."></label>
                                    <label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Notas de validación</span><input type="text" name="validation_notes" value="<?php echo s((string) ($document['validation_notes'] ?? '')); ?>" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Qué se ha comprobado o qué falta..."></label>
                                </div>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>

            <section id="re-property-panel-activity" role="tabpanel" aria-labelledby="re-property-tab-activity" tabindex="0" data-core-pines-tabs-panel="1" hidden class="space-y-6">
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                    <form hx-post="router.php?view=re_form&action=save_activity" hx-target="#main-content" hx-swap="innerHTML" class="re-card re-card-soft p-5 md:p-6 space-y-4">
                        <input type="hidden" name="property_id" value="<?php echo $id; ?>">
                        <input type="hidden" name="activity_type" value="note">
                        <div>
                            <p class="label-mono text-[10px] text-secondary">Actividad del core</p>
                            <h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Añadir nota</h3>
                        </div>
                        <label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Título</span><input type="text" name="title" required maxlength="220" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Ej. Documentación pendiente"></label>
                        <label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Contenido</span><textarea name="description" required rows="5" class="w-full <?php echo ui_field_classes('textarea'); ?>" placeholder="Escribe el contexto para el equipo..."></textarea></label>
                        <div class="flex justify-end"><button type="submit" class="<?php echo ui_button_classes('primary'); ?>"><i data-core-icon="sticky-note" class="w-4 h-4 mr-2"></i>Guardar nota</button></div>
                    </form>

                    <form hx-post="router.php?view=re_form&action=save_activity" hx-target="#main-content" hx-swap="innerHTML" class="re-card re-card-soft p-5 md:p-6 space-y-4">
                        <input type="hidden" name="property_id" value="<?php echo $id; ?>">
                        <input type="hidden" name="activity_type" value="task">
                        <div>
                            <p class="label-mono text-[10px] text-secondary">Tareas del core</p>
                            <h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Programar siguiente acción</h3>
                        </div>
                        <label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Título</span><input type="text" name="title" required maxlength="190" class="w-full <?php echo ui_field_classes('text'); ?>" placeholder="Ej. Llamar al propietario"></label>
                        <label class="block"><span class="label-mono text-[10px] text-secondary block mb-1">Descripción</span><textarea name="description" required rows="3" class="w-full <?php echo ui_field_classes('textarea'); ?>" placeholder="Qué debe hacerse y con qué objetivo..."></textarea></label>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Vencimiento</span><input type="datetime-local" name="due_at" class="w-full <?php echo ui_field_classes('text'); ?>"></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Prioridad</span><select name="priority" data-core-select data-core-select-search="false" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="media">Media</option><option value="alta">Alta</option><option value="baja">Baja</option></select></label>
                            <label><span class="label-mono text-[10px] text-secondary block mb-1">Responsable</span><select name="assignee_ids[]" data-core-select data-core-select-search="false" data-core-select-placeholder="Opcional" class="w-full <?php echo ui_field_classes('select'); ?>"><option value="">Sin asignar</option><?php foreach ($agents as $agent): ?><option value="<?php echo (int) $agent['id']; ?>"><?php echo s((string) $agent['name']); ?></option><?php endforeach; ?></select></label>
                        </div>
                        <div class="flex justify-end"><button type="submit" class="<?php echo ui_button_classes('primary'); ?>"><i data-core-icon="list-checks" class="w-4 h-4 mr-2"></i>Crear tarea</button></div>
                    </form>
                </div>

                <div class="re-card re-card-soft p-5 md:p-6">
                    <div class="flex items-center justify-between gap-3 mb-5">
                        <div><p class="label-mono text-[10px] text-secondary">Historial operativo</p><h3 class="re-section-title font-display font-bold text-primary uppercase tracking-tight">Línea temporal del inmueble</h3></div>
                        <a href="router.php?view=tareas&modo=lista&reset_view=1" hx-get="router.php?view=tareas&modo=lista&reset_view=1" hx-target="#main-content" class="text-xs font-bold text-tertiary hover:text-primary">Ver tareas</a>
                    </div>
                    <?php if ($activityTimeline === []): ?>
                        <div class="rounded-xl border border-dashed border-secondary/20 p-8 text-center"><p class="text-sm text-secondary">Todavía no hay actividad registrada para este inmueble.</p></div>
                    <?php else: ?>
                        <div class="relative space-y-4">
                            <?php foreach ($activityTimeline as $activity): ?>
                                <?php
                                $activityType = (string) ($activity['item_type'] ?? 'event');
                                $activityIcon = $activityType === 'task' ? 'list-checks' : ($activityType === 'note' ? 'sticky-note' : 'history');
                                $activityTone = ui_badge_classes($activityType === 'task' ? 'info' : ($activityType === 'note' ? 'success' : 'warning'), 'soft', 'sm', true);
                                ?>
                                <article class="flex gap-3 rounded-xl border border-secondary/10 bg-white/60 p-4">
                                    <span class="w-9 h-9 shrink-0 rounded-full <?php echo $activityTone; ?> flex items-center justify-center"><i data-core-icon="<?php echo $activityIcon; ?>" class="w-3.5 h-3.5"></i></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-1"><h4 class="font-bold text-primary text-sm"><?php echo s((string) ($activity['title'] ?? 'Actividad')); ?></h4><time class="label-mono text-[9px] text-secondary"><?php echo s((string) ($activity['created_at'] ?? '')); ?></time></div>
                                        <?php if (trim((string) ($activity['description'] ?? '')) !== ''): ?><p class="mt-1 text-sm text-secondary whitespace-pre-line"><?php echo s((string) $activity['description']); ?></p><?php endif; ?>
                                        <div class="mt-2 flex flex-wrap gap-2 text-[10px] text-secondary"><span><?php echo s($activityType === 'task' ? 'Tarea' : ($activityType === 'note' ? 'Nota' : 'Evento')); ?></span><?php if (!empty($activity['status'])): ?><span>· <?php echo s((string) $activity['status']); ?></span><?php endif; ?><?php if (!empty($activity['due_at'])): ?><span>· vence <?php echo s((string) $activity['due_at']); ?></span><?php endif; ?><?php if (!empty($activity['user_name'])): ?><span>· <?php echo s((string) $activity['user_name']); ?></span><?php endif; ?></div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
        </div>
    </div>
</div>

<script data-fragment-script="re-property-map">
(() => {
    const root = document.querySelector('[data-real-estate-form-root="1"]');
    if (!root) return;
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') {
        window.CoreSelect.mount(root);
    }
    if (window.CoreFilePond && typeof window.CoreFilePond.mount === 'function') {
        window.CoreFilePond.mount(root);
    }
    if (window.CoreDatepicker && typeof window.CoreDatepicker.mount === 'function') {
        window.CoreDatepicker.mount(root);
    }
    if (window.CoreMask && typeof window.CoreMask.mount === 'function') {
        window.CoreMask.mount(root);
    }
    if (window.CorePines && typeof window.CorePines.mountTabs === 'function') {
        window.CorePines.mountTabs(root);
    }
    const featuresInput = root.querySelector('#re-features-input');
    const featuresJson = root.querySelector('#re-features-json');
    if (featuresInput && featuresJson && window.CoreTagify && !featuresInput._reTagify) {
        const whitelist = <?php echo json_encode(array_map(static fn($key, $label) => ['value' => $key, 'name' => $label, 'searchBy' => $label . ' ' . $key], array_keys(re_get_feature_options()), array_values(re_get_feature_options())), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const tagify = window.CoreTagify.initInput(featuresInput, { maxTags: 50, whitelist, tagTextProp: 'name', dropdownEnabled: 1 });
        if (tagify) {
            tagify.settings.enforceWhitelist = true;
            try {
                const current = JSON.parse(featuresJson.value || '[]');
                tagify.addTags(current.map((key) => whitelist.find((item) => item.value === key)).filter(Boolean));
            } catch (_error) {}
            const syncFeatures = () => {
                featuresJson.value = JSON.stringify((tagify.value || []).map((tag) => String(tag.value || '').trim()).filter(Boolean));
            };
            tagify.on('change', syncFeatures);
            syncFeatures();
            featuresInput._reTagify = tagify;
        }
    }
    const descriptionEditor = root.querySelector('#re-description-editor');
    const descriptionFallback = root.querySelector('#re-description-fallback');
    const descriptionHidden = root.querySelector('#re-description');
    const descriptionJson = root.querySelector('#re-description-json');
    if (descriptionFallback && descriptionHidden) {
        descriptionFallback.addEventListener('input', () => { descriptionHidden.value = descriptionFallback.value; });
    }
    if (descriptionEditor && descriptionHidden && window.CoreRichEditor && !descriptionEditor.dataset.editorReady) {
        descriptionEditor.dataset.editorReady = '1';
        window.CoreRichEditor.createEditor({
            holder: descriptionEditor,
            initialHtml: descriptionHidden.value || '',
            initialJson: descriptionJson ? descriptionJson.value : '',
            autofocus: false,
            onChange: function () {
                if (window.CoreRichEditor && descriptionEditor._reEditor) {
                    window.CoreRichEditor.syncHidden(descriptionEditor._reEditor, descriptionHidden, descriptionJson).catch(() => {});
                }
            }
        }).then((editor) => {
            descriptionEditor._reEditor = editor;
            if (descriptionFallback) descriptionFallback.classList.add('hidden');
            return window.CoreRichEditor.syncHidden(editor, descriptionHidden, descriptionJson);
        }).catch(() => {
            descriptionEditor.classList.add('hidden');
            if (descriptionFallback) descriptionFallback.classList.remove('hidden');
        });
    }
    const mapNode = root.querySelector('#re-property-map');
    const latInput = root.querySelector('input[name="latitude"]');
    const lngInput = root.querySelector('input[name="longitude"]');
    const latReadOnly = root.querySelector('#re-map-lat');
    const lngReadOnly = root.querySelector('#re-map-lng');
    const statusNode = root.querySelector('#re-property-map-status');
    if (!mapNode || !latInput || !lngInput || mapNode.dataset.mapReady === '1') return;

    const init = async () => {
        try {
            if (window.CRMAssetLoader && typeof window.CRMAssetLoader.load === 'function') {
                await window.CRMAssetLoader.load('geo');
            }
        } catch (_error) {
            if (statusNode) statusNode.textContent = 'No se pudo cargar el mapa. Puedes guardar la dirección sin coordenadas.';
            return;
        }
        if (!window.CoreGeoMap || typeof window.CoreGeoMap.create !== 'function' || mapNode.dataset.mapReady === '1') return;
        if (mapNode.clientWidth < 60 || mapNode.clientHeight < 60) {
            window.setTimeout(init, 180);
            return;
        }

        const lat = parseFloat(mapNode.dataset.lat || '');
        const lng = parseFloat(mapNode.dataset.lng || '');
        const hasCoords = Number.isFinite(lat) && Number.isFinite(lng);
        const sync = (point, message) => {
            latInput.value = point.lat.toFixed(7);
            lngInput.value = point.lng.toFixed(7);
            latReadOnly.value = point.lat.toFixed(7);
            lngReadOnly.value = point.lng.toFixed(7);
            if (statusNode) statusNode.textContent = message;
        };
        let mapApi = null;
        const placeMarker = (point, message, zoom = 15) => {
            const nextPoint = { lat: Number(point.lat), lng: Number(point.lng) };
            mapApi.setPoints([{ id: 'property', title: 'Inmueble', lat: nextPoint.lat, lng: nextPoint.lng, draggable: false }]);
            mapApi.map.setView([nextPoint.lat, nextPoint.lng], zoom);
            sync(nextPoint, message);
        };
        mapApi = window.CoreGeoMap.create(mapNode, {
            center: hasCoords ? { lat, lng } : { lat: 40.4168, lng: -3.7038 },
            zoom: hasCoords ? 15 : 6,
            doubleClickZoom: false,
            onMapClick: (point) => placeMarker(point, 'Pin actualizado. Guarda la ficha para persistir la nueva ubicación.')
        });
        if (hasCoords) {
            placeMarker({ lat, lng }, 'Ubicación cargada desde la ficha del inmueble.', 15);
        }
        mapNode.dataset.mapReady = '1';
        [120, 350, 800].forEach((ms) => window.setTimeout(() => mapApi.map.invalidateSize(), ms));
        root.addEventListener('re:coords-picked', (event) => {
            const detail = event.detail || {};
            const nextLat = Number(detail.lat);
            const nextLng = Number(detail.lng);
            if (!Number.isFinite(nextLat) || !Number.isFinite(nextLng)) {
                return;
            }
            placeMarker({ lat: nextLat, lng: nextLng }, detail.message || 'Ubicación actualizada desde sugerencia.', 16);
        });
    };

    init();
})();
</script>

<script data-fragment-script="re-address-autocomplete">
(() => {
    const root = document.querySelector('[data-real-estate-form-root="1"]');
    if (!root) return;
    const addressInput = root.querySelector('#re-address-input');
    const suggestionsNode = root.querySelector('#re-address-suggestions');
    const statusNode = root.querySelector('#re-address-status');
    const cityInput = root.querySelector('#re-city-input');
    const provinceInput = root.querySelector('#re-province-input');
    const postalInput = root.querySelector('#re-postal-input');
    const neighborhoodInput = root.querySelector('#re-neighborhood-input');
    const zoneInput = root.querySelector('#re-zone-input');
    const latInput = root.querySelector('input[name="latitude"]');
    const lngInput = root.querySelector('input[name="longitude"]');
    if (!addressInput || !suggestionsNode || !cityInput || !provinceInput || !postalInput || !neighborhoodInput || !zoneInput || !latInput || !lngInput) return;
    if (addressInput.dataset.autocompleteReady === '1') return;
    addressInput.dataset.autocompleteReady = '1';

    let debounceTimer = null;
    let requestSeq = 0;

    const hideSuggestions = () => {
        suggestionsNode.replaceChildren();
        suggestionsNode.classList.add('hidden');
    };

    const setStatus = (message, isError = false) => {
        if (!statusNode) return;
        statusNode.textContent = message;
        statusNode.dataset.dsAccent = isError ? 'danger' : 'neutral';
        statusNode.dataset.dsAccentRole = 'text';
    };

    const applySuggestion = (item) => {
        const address = item.address || {};
        addressInput.value = item.display_name || addressInput.value;
        cityInput.value = address.city || address.town || address.village || address.municipality || cityInput.value;
        provinceInput.value = address.state || address.county || provinceInput.value;
        postalInput.value = address.postcode || postalInput.value;
        neighborhoodInput.value = address.suburb || address.neighbourhood || address.city_district || neighborhoodInput.value;
        if (!zoneInput.value) {
            zoneInput.value = address.suburb || address.neighbourhood || address.city_district || address.city || zoneInput.value;
        }
        latInput.value = Number(item.lat).toFixed(7);
        lngInput.value = Number(item.lon).toFixed(7);
        root.dispatchEvent(new CustomEvent('re:coords-picked', {
            detail: {
                lat: Number(item.lat),
                lng: Number(item.lon),
                message: 'Ubicación actualizada desde sugerencia de dirección.'
            },
            bubbles: true
        }));
        hideSuggestions();
        setStatus('Dirección sugerida aplicada. Revisa los datos y guarda la ficha.');
    };

    const renderSuggestions = (items) => {
        if (!Array.isArray(items) || items.length === 0) {
            hideSuggestions();
            setStatus('No se encontraron sugerencias para esa dirección.', true);
            return;
        }
        const fragment = document.createDocumentFragment();
        items.forEach((item, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.index = String(index);
            button.className = <?php echo json_encode(ui_button_classes('secondary', 'sm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?> + ' w-full justify-start whitespace-normal rounded-none border-b text-left';
            const name = document.createElement('span');
            name.className = 'block text-sm font-semibold text-primary';
            name.textContent = String(item.display_name || 'Dirección sin nombre');
            const type = document.createElement('span');
            type.className = 'mt-1 block text-xs text-secondary';
            type.textContent = String(item.type || 'direccion').toUpperCase();
            button.append(name, type);
            button.addEventListener('click', () => applySuggestion(item));
            fragment.append(button);
        });
        suggestionsNode.replaceChildren(fragment);
        suggestionsNode.classList.remove('hidden');
    };

    const fetchSuggestions = async (query) => {
        const currentSeq = ++requestSeq;
        setStatus('Buscando sugerencias de dirección...');
        try {
            const url = new URL('router.php', window.location.href);
            url.searchParams.set('view', 're_form');
            url.searchParams.set('action', 'search_address');
            url.searchParams.set('ajax', '1');
            url.searchParams.set('q', query);

            const response = await fetch(url.toString(), {
                headers: {
                    'Accept': 'application/json'
                }
            });
            if (!response.ok) {
                throw new Error('geocoder_http_' + response.status);
            }
            const payload = await response.json();
            if (currentSeq !== requestSeq) return;
            if (!payload || payload.ok !== true) {
                hideSuggestions();
                setStatus((payload && payload.error) ? payload.error : 'No se pudieron cargar sugerencias en este momento.', true);
                return;
            }
            const items = Array.isArray(payload.items) ? payload.items : [];
            renderSuggestions(items);
            if (items.length > 0) {
                setStatus('Selecciona una sugerencia para rellenar ubicación y coordenadas.');
            }
        } catch (_error) {
            if (currentSeq !== requestSeq) return;
            hideSuggestions();
            setStatus('No se pudieron cargar sugerencias en este momento.', true);
        }
    };

    addressInput.addEventListener('input', () => {
        const query = addressInput.value.trim();
        if (debounceTimer) {
            window.clearTimeout(debounceTimer);
        }
        if (query.length < 4) {
            hideSuggestions();
            setStatus('Escribe al menos 4 caracteres para buscar direcciones.');
            return;
        }
        debounceTimer = window.setTimeout(() => fetchSuggestions(query), 320);
    });

    addressInput.addEventListener('blur', () => {
        window.setTimeout(hideSuggestions, 180);
    });
})();
</script>
