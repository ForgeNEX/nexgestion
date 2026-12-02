<?php
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';

re_ensure_schema($pdo);
$actionResult = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$editId = (int) ($_GET['id'] ?? ($actionResult['id'] ?? 0));
$editing = $editId > 0 ? (re_get_demand_profile($pdo, $editId) ?: []) : [];
$profiles = re_fetch_demand_profiles($pdo, ['q' => trim((string) ($_GET['q'] ?? ''))]);
$clients = [];
$prospects = [];
$cities = [];
$agents = [];
try {
    $clientsStmt = $pdo->query('SELECT id, name FROM clients ORDER BY name ASC LIMIT 1000');
    $clients = $clientsStmt ? $clientsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $prospectsStmt = $pdo->query('SELECT id, name FROM prospects WHERE COALESCE(status, \'\') <> \'convertido\' ORDER BY name ASC LIMIT 1000');
    $prospects = $prospectsStmt ? $prospectsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $citiesStmt = $pdo->query("SELECT DISTINCT city FROM mod_re_properties WHERE city IS NOT NULL AND city <> '' ORDER BY city ASC LIMIT 300");
    $cities = $citiesStmt ? $citiesStmt->fetchAll(PDO::FETCH_COLUMN) : [];
} catch (Throwable $e) {
    // Las listas son auxiliares y no deben impedir crear un perfil.
}
$demandStatusOptions = re_get_demand_status_options();
$propertyTypeOptions = re_get_property_type_options();
$transactionOptions = re_get_transaction_type_options();
$featureOptions = re_get_feature_options();
$editingFeatures = re_decode_features((string) ($editing['features_json'] ?? ''));
$entityType = ($_GET['entity_type'] ?? '') === 'client' ? 'client' : (!empty($editing['client_id']) ? 'client' : 'prospect');
$entityId = (int) ($editing['client_id'] ?? $editing['prospect_id'] ?? 0);
?>

<div class="space-y-6 animate-in fade-in slide-in-from-bottom-2 duration-500">
    <?php if ($actionResult && !empty($actionResult['ok'])): ?>
        <div class="rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-800"><?php echo s((string) ($actionResult['message'] ?? 'Guardado correctamente.')); ?></div>
    <?php elseif ($actionResult && !empty($actionResult['error'])): ?>
        <div class="rounded-xl border border-red-500/25 bg-red-500/10 px-4 py-3 text-sm text-red-800"><?php echo s((string) $actionResult['error']); ?></div>
    <?php endif; ?>

    <?php
    ob_start();
    ?>
    <a href="router.php?view=re_panel" hx-get="router.php?view=re_panel" hx-target="#main-content" class="rounded-md border border-secondary/15 px-3 py-2 text-sm text-secondary hover:border-secondary/40 hover:text-primary">Volver a inmuebles</a>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    $moduleHeroKey = 'real_estate';
    $moduleHeroTitle = 'Cartera de demanda';
    $moduleHeroDescription = 'Guarda lo que busca cada cliente o prospecto y convierte la cartera de inmuebles en oportunidades accionables.';
    require __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1.05fr)_minmax(0,1.35fr)]">
        <form hx-post="router.php?view=re_demand&action=save_demand_profile" hx-target="#main-content" hx-swap="innerHTML" class="rounded-2xl border border-secondary/10 bg-white/90 p-5 shadow-xs md:p-6">
            <input type="hidden" name="id" value="<?php echo $editId; ?>">
            <div class="mb-5 flex items-start justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary"><?php echo $editId > 0 ? 'Editar criterio' : 'Nueva oportunidad'; ?></p><h3 class="mt-1 text-xl font-display font-bold text-primary"><?php echo $editId > 0 ? 'Actualizar demanda' : 'Registrar demanda'; ?></h3></div><?php if ($editId > 0): ?><a href="router.php?view=re_demand" hx-get="router.php?view=re_demand" hx-target="#main-content" class="text-xs font-bold text-tertiary">Limpiar</a><?php endif; ?></div>
            <div class="space-y-4">
                <label class="block"><span class="label-mono mb-1 block text-[10px] text-secondary">Nombre del criterio *</span><input name="name" required maxlength="190" value="<?php echo s((string) ($editing['name'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm outline-hidden" placeholder="Ej. Familia busca chalet en Almería"></label>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label><span class="label-mono mb-1 block text-[10px] text-secondary">Titular</span><select name="entity_type" data-core-select data-core-select-search="false" class="w-full"><option value="prospect" <?php echo $entityType === 'prospect' ? 'selected' : ''; ?>>Prospecto</option><option value="client" <?php echo $entityType === 'client' ? 'selected' : ''; ?>>Cliente</option></select></label>
                    <label><span class="label-mono mb-1 block text-[10px] text-secondary">Persona *</span><select name="<?php echo $entityType === 'client' ? 'client_id' : 'prospect_id'; ?>" data-re-demand-entity data-core-select data-core-select-search="true" class="w-full"><option value="0">Selecciona una persona...</option><?php foreach ($entityType === 'client' ? $clients : $prospects as $person): ?><option value="<?php echo (int) $person['id']; ?>" <?php echo $entityId === (int) $person['id'] ? 'selected' : ''; ?>><?php echo s((string) $person['name']); ?></option><?php endforeach; ?></select></label>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <label><span class="label-mono mb-1 block text-[10px] text-secondary">Estado</span><select name="status" data-core-select data-core-select-search="false" class="w-full"><?php foreach ($demandStatusOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo ($editing['status'] ?? 'active') === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                    <label><span class="label-mono mb-1 block text-[10px] text-secondary">Operación</span><select name="transaction_type" data-core-select data-core-select-search="false" class="w-full"><option value="">Cualquiera</option><?php foreach ($transactionOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo ($editing['transaction_type'] ?? '') === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                    <label><span class="label-mono mb-1 block text-[10px] text-secondary">Tipología</span><select name="property_type" data-core-select data-core-select-search="false" class="w-full"><option value="">Cualquiera</option><?php foreach ($propertyTypeOptions as $key => $label): ?><option value="<?php echo s($key); ?>" <?php echo ($editing['property_type'] ?? '') === $key ? 'selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></label>
                </div>
                <div><p class="label-mono mb-2 text-[10px] text-secondary">Rangos preferidos</p><div class="grid grid-cols-2 gap-3 sm:grid-cols-4"><input name="min_price" type="number" min="0" step="0.01" value="<?php echo s((string) ($editing['min_price'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Precio mín."><input name="max_price" type="number" min="0" step="0.01" value="<?php echo s((string) ($editing['max_price'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Precio máx."><input name="min_surface_area" type="number" min="0" value="<?php echo s((string) ($editing['min_surface_area'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="m² mín."><input name="max_surface_area" type="number" min="0" value="<?php echo s((string) ($editing['max_surface_area'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="m² máx."></div></div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4"><input name="min_bedrooms" type="number" min="0" value="<?php echo s((string) ($editing['min_bedrooms'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Hab. mín."><input name="max_bedrooms" type="number" min="0" value="<?php echo s((string) ($editing['max_bedrooms'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Hab. máx."><input name="min_bathrooms" type="number" min="0" value="<?php echo s((string) ($editing['min_bathrooms'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Baños mín."><input name="max_bathrooms" type="number" min="0" value="<?php echo s((string) ($editing['max_bathrooms'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Baños máx."></div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><input name="province" value="<?php echo s((string) ($editing['province'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Provincia"><input name="city" list="re-demand-cities" value="<?php echo s((string) ($editing['city'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Localidad"><input name="zone_label" value="<?php echo s((string) ($editing['zone_label'] ?? '')); ?>" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Zona"></div>
                <datalist id="re-demand-cities"><?php foreach ($cities as $city): ?><option value="<?php echo s((string) $city); ?>"></option><?php endforeach; ?></datalist>
                <input type="hidden" name="features_json" id="re-demand-features-json" value="<?php echo s(re_encode_features($editingFeatures)); ?>">
                <label><span class="label-mono mb-1 block text-[10px] text-secondary">Características imprescindibles o deseadas</span><input id="re-demand-features-input" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Busca ascensor, terraza, garaje..."></label>
                <label class="block"><span class="label-mono mb-1 block text-[10px] text-secondary">Notas del comprador</span><textarea name="notes" rows="3" class="w-full rounded-xl border border-secondary/15 bg-neutral px-3 py-2.5 text-sm" placeholder="Contexto, urgencia, financiación, zonas alternativas..."><?php echo s((string) ($editing['notes'] ?? '')); ?></textarea></label>
                <label class="inline-flex items-center gap-2 text-sm text-primary"><input type="checkbox" name="alert_enabled" value="1" <?php echo !isset($editing['alert_enabled']) || !empty($editing['alert_enabled']) ? 'checked' : ''; ?> class="rounded border-secondary/30"> Incluir en el radar de oportunidades activas</label>
                <div class="flex justify-end border-t border-secondary/10 pt-4"><button type="submit" class="rounded-lg bg-primary px-5 py-2.5 text-sm font-bold uppercase tracking-tight text-white hover:bg-tertiary"><i data-core-icon="save" class="w-4 h-4 mr-2"></i>Guardar demanda</button></div>
            </div>
        </form>

        <?php ob_start(); ?>
        <section class="rounded-2xl border border-secondary/10 bg-white/90 p-5 shadow-xs md:p-6">
            <div class="mb-5 flex items-end justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Radar de oportunidades</p><h3 class="mt-1 text-xl font-display font-bold text-primary">Demandas guardadas</h3></div><span class="rounded-full bg-neutral px-3 py-1 text-xs font-bold text-secondary"><?php echo count($profiles); ?></span></div>
            <div class="space-y-3">
                <?php if ($profiles === []): ?><div class="rounded-xl border border-dashed border-secondary/20 p-8 text-center text-sm text-secondary">Aún no hay demandas. Registra la primera para activar el matching.</div><?php endif; ?>
                <?php foreach ($profiles as $profile): ?>
                    <?php $personName = (string) ($profile['client_name'] ?: ($profile['prospect_name'] ?: 'Sin titular')); $criteria = array_filter([$profile['transaction_type'] ? re_get_transaction_type_label((string) $profile['transaction_type']) : '', $profile['property_type'] ? re_get_property_type_label((string) $profile['property_type']) : '', $profile['city'], $profile['zone_label']]); ?>
                    <article class="rounded-xl border border-secondary/10 bg-neutral/60 p-4">
                        <div class="flex items-start justify-between gap-3"><div><h4 class="font-bold text-primary"><?php echo s((string) $profile['name']); ?></h4><p class="mt-1 text-xs text-secondary"><?php echo s($personName); ?> · <?php echo s($demandStatusOptions[(string) $profile['status']] ?? $profile['status']); ?></p></div><a href="router.php?view=re_demand&id=<?php echo (int) $profile['id']; ?>" hx-get="router.php?view=re_demand&id=<?php echo (int) $profile['id']; ?>" hx-target="#main-content" class="text-xs font-bold text-tertiary">Editar</a></div>
                        <div class="mt-3 flex flex-wrap gap-2"><?php foreach ($criteria as $criterion): ?><span class="rounded-full border border-secondary/10 bg-white px-2.5 py-1 text-[11px] text-secondary"><?php echo s((string) $criterion); ?></span><?php endforeach; ?><?php if ((float) ($profile['min_price'] ?? 0) || (float) ($profile['max_price'] ?? 0)): ?><span class="rounded-full border border-secondary/10 bg-white px-2.5 py-1 text-[11px] text-secondary"><?php echo number_format((float) ($profile['min_price'] ?? 0), 0, ',', '.'); ?>–<?php echo number_format((float) ($profile['max_price'] ?? 0), 0, ',', '.'); ?> €</span><?php endif; ?></div>
                        <?php if (trim((string) ($profile['notes'] ?? '')) !== ''): ?><p class="mt-3 text-xs text-secondary"><?php echo s((string) $profile['notes']); ?></p><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php
        $coreListSurfaceDataHtml = trim((string) ob_get_clean());
        $coreListSurfaceId = 're-demand-profiles-core-list';
        $coreListSurfaceAttributes = [
            'data-core-list' => 're_demand_profiles',
            'data-core-list-contract' => 'v1',
            'data-core-list-preferences' => 're_demand_profiles_view_v1',
        ];
        $coreListSurfaceDataMode = 'collection';
        require __DIR__ . '/../../../views/partials/core_list_surface.php';
        ?>
    </div>
</div>

<script data-fragment-script="re-demand-form">
(() => {
    if (window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(document);
    const typeSelect = document.querySelector('[name="entity_type"]');
    const entitySelect = document.querySelector('[data-re-demand-entity]');
    if (typeSelect && entitySelect && !typeSelect.dataset.reBound) {
        typeSelect.dataset.reBound = '1';
        typeSelect.addEventListener('change', () => {
            const url = new URL('router.php', window.location.href);
            url.searchParams.set('view', 're_demand');
            url.searchParams.set('entity_type', typeSelect.value);
            const id = <?php echo $editId; ?>;
            if (id) url.searchParams.set('id', String(id));
            window.crmOpenView(url.pathname + url.search, {
                target: '#main-content', swap: 'innerHTML'
            });
        });
    }
    const input = document.getElementById('re-demand-features-input');
    const hidden = document.getElementById('re-demand-features-json');
    if (input && hidden && window.CoreTagify && !input._reDemandTagify) {
        const whitelist = <?php echo json_encode(array_map(static fn($key, $label) => ['value' => $key, 'name' => $label, 'searchBy' => $label . ' ' . $key], array_keys($featureOptions), array_values($featureOptions)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const tagify = window.CoreTagify.initInput(input, { maxTags: 30, whitelist, tagTextProp: 'name', dropdownEnabled: 1 });
        if (tagify) {
            tagify.settings.enforceWhitelist = true;
            try { tagify.addTags(JSON.parse(hidden.value || '[]').map((key) => whitelist.find((item) => item.value === key)).filter(Boolean)); } catch (_error) {}
            const sync = () => { hidden.value = JSON.stringify((tagify.value || []).map((tag) => String(tag.value || '').trim()).filter(Boolean)); };
            tagify.on('change', sync); sync(); input._reDemandTagify = tagify;
        }
    }
})();
</script>
