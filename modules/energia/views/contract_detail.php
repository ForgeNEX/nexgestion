<?php
require_once __DIR__ . '/../actions/_common.php';
require_once __DIR__ . '/../../../src/CustomFields/CustomFieldService.php';

use App\CustomFields\CustomFieldService;

if (!energia_db_has_tables($pdo)) {
    echo '<div data-ds-tone="warning" class="rounded-md px-4 py-3"><p class="label-mono text-[10px]">Instala el módulo Energía desde Módulos.</p></div>';
    return;
}

$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$can = static function (string $permission) use ($gestor_modulos, $groupId): bool {
    return isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', $permission, $groupId);
};
$canEdit = $can('energia_contratos.editar');
$canEditState = $can('energia_contratos.editar_estado');
$canSeeMoney = $can('energia_contratos.ver_comisiones');
$canSeeSensitive = $can('energia_contratos.ver_datos_sensibles');
$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    echo '<div data-ds-tone="danger" class="rounded-md px-4 py-3"><p class="label-mono text-[10px]">Contrato no válido.</p></div>';
    return;
}

$accessScope = energia_contract_access_scope(
    $pdo,
    (int) ($current_user_id ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0),
    $groupId,
    'c',
    'energia_detail_access'
);
$detailWhere = array_merge(['c.id = :energia_detail_contract_id'], (array) ($accessScope['where'] ?? []));
$detailParams = array_merge([':energia_detail_contract_id' => $id], (array) ($accessScope['params'] ?? []));
$stmt = $pdo->prepare('SELECT c.*, co.nombre AS comercializadora_nombre, cog.nombre AS comercializadora_gas_nombre, g.nombre AS gerencia_nombre, ou.name AS comercial_nombre FROM mod_energia_contratos c LEFT JOIN mod_energia_comercializadoras co ON co.id = c.comercializadora_id LEFT JOIN mod_energia_comercializadoras cog ON cog.id = c.comercializadora_gas_id LEFT JOIN mod_energia_gerencias g ON g.id = c.gerencia_id LEFT JOIN users ou ON ou.id = c.owner_user_id WHERE ' . implode(' AND ', $detailWhere) . ' LIMIT 1');
$stmt->execute($detailParams);
$contract = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$contract) {
    echo '<div data-ds-tone="danger" class="rounded-md px-4 py-3"><p class="label-mono text-[10px]">Contrato no encontrado o fuera de tu alcance.</p></div>';
    return;
}

$ownerUserId = (int) ($contract['owner_user_id'] ?? 0);
$gerenciaId = (int) ($contract['gerencia_id'] ?? 0);
$carrierId = (int) ($contract['comercializadora_id'] ?? 0);

$data = json_decode((string) ($contract['datos_json'] ?? ''), true);
$data = is_array($data) ? $data : [];
foreach (['tipo_suministro', 'tipo_suministro_gas', 'num_contrato_fibra', 'referencia_alarma', 'direccion_gas', 'segunda_direccion_gas', 'codigo_postal_gas', 'ciudad_gas', 'provincia_gas', 'sevilla_energia', 'retrocomision_dias', 'retrocomision_dias_gas', 'urgente_at', 'fecha_real_entrada', 'fecha_ultima_entrada_valida'] as $legacyField) {
    if (array_key_exists($legacyField, $contract) && $contract[$legacyField] !== null && $contract[$legacyField] !== '') { $data[$legacyField] = $contract[$legacyField]; }
}
$serviceLabels = energia_service_labels();
$serviceLabel = $serviceLabels[(string) ($contract['servicio'] ?? '')] ?? ucfirst((string) ($contract['servicio'] ?? ''));
$events = energia_contract_events($pdo, $id, 30);
$notificationDeliveries = energia_contract_notification_deliveries($pdo, $id, 8);
$incidents = [];
if (energia_table_exists($pdo, 'mod_energia_incidencias')) {
    try {
        $incidentStmt = $pdo->prepare('SELECT i.*, ou.name AS opened_by_name, ru.name AS resolved_by_name FROM mod_energia_incidencias i LEFT JOIN users ou ON ou.id = i.opened_by_user_id LEFT JOIN users ru ON ru.id = i.resolved_by_user_id WHERE i.contrato_id = ? ORDER BY CASE WHEN i.estado = "abierta" THEN 0 ELSE 1 END, i.opened_at DESC, i.id DESC LIMIT 8');
        $incidentStmt->execute([$id]);
        $incidents = $incidentStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $incidents = [];
    }
}
$activeIncident = null;
foreach ($incidents as $incident) {
    if ((string) ($incident['estado'] ?? '') === 'abierta') {
        $activeIncident = $incident;
        break;
    }
}
$contractTags = [];
$tagOptions = [];
if (energia_table_exists($pdo, 'mod_energia_etiquetas') && energia_table_exists($pdo, 'mod_energia_contrato_etiquetas')) {
    try {
        $contractTagStmt = $pdo->prepare('SELECT t.id, t.nombre, t.color FROM mod_energia_contrato_etiquetas ct INNER JOIN mod_energia_etiquetas t ON t.id = ct.etiqueta_id WHERE ct.contrato_id = ? ORDER BY t.nombre ASC');
        $contractTagStmt->execute([$id]);
        $contractTags = $contractTagStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $tagOptions = $pdo->query('SELECT nombre FROM mod_energia_etiquetas WHERE activa = 1 ORDER BY nombre ASC LIMIT 200')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        $contractTags = [];
        $tagOptions = [];
    }
}
$documents = energia_contract_documents($pdo, $id, $data, 30);
$renewalLinks = energia_contract_renewal_links($pdo, $id);
$renewalMeta = energia_contract_renewal_due_meta($contract);
$liquidationItems = [];
if ($canSeeMoney && energia_table_exists($pdo, 'mod_energia_liquidacion_items') && energia_table_exists($pdo, 'mod_energia_liquidaciones')) {
    try {
        $liquidationStmt = $pdo->prepare('SELECT i.*, l.periodo, l.estado AS liquidacion_estado FROM mod_energia_liquidacion_items i INNER JOIN mod_energia_liquidaciones l ON l.id = i.liquidacion_id WHERE i.contrato_id = ? ORDER BY l.periodo DESC, i.id DESC LIMIT 8');
        $liquidationStmt->execute([$id]);
        $liquidationItems = $liquidationStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $liquidationItems = [];
    }
}
$historicalCommissions = [];
if ($canSeeMoney && energia_table_exists($pdo, 'mod_energia_comisiones_historicas')) {
    try {
        $historicalCommissionStmt = $pdo->prepare('SELECT * FROM mod_energia_comisiones_historicas WHERE contrato_id = ? ORDER BY COALESCE(legacy_created_at, imported_at) DESC, id DESC LIMIT 8');
        $historicalCommissionStmt->execute([$id]);
        $historicalCommissions = $historicalCommissionStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $historicalCommissions = [];
    }
}
$client = null;
$clientEnergyProfile = [];
if ((int) ($contract['client_id'] ?? 0) > 0) {
    try {
        $clientStmt = $pdo->prepare('SELECT id, name, phone, email, document_type, nationality, iban FROM clients WHERE id = ? LIMIT 1');
        $clientStmt->execute([(int) $contract['client_id']]);
        $client = $clientStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($client) {
            $customValues = CustomFieldService::getEntityValues($pdo, 'client', (int) $client['id']);
            if (trim((string) ($customValues['clasificacion_energia'] ?? '')) !== '') {
                $clientEnergyProfile['clasificacion_energia'] = (string) $customValues['clasificacion_energia'];
            }
            foreach (['nationality' => 'nacionalidad', 'document_type' => 'tipo_documento_identidad', 'iban' => 'iban_cliente'] as $column => $profileKey) {
                if (trim((string) ($client[$column] ?? '')) !== '') {
                    $clientEnergyProfile[$profileKey] = (string) $client[$column];
                }
            }
        }
    } catch (Throwable $e) {
        $client = null;
    }
}
$supplyAddress = trim(implode(', ', array_filter([
    trim((string) ($data['dir_suministro_1'] ?? '')),
    trim((string) ($data['dir_suministro_2'] ?? '')),
    trim((string) ($data['cp'] ?? '')),
    trim((string) ($data['ciudad'] ?? '')),
    trim((string) ($data['provincia'] ?? '')),
], static fn(string $value): bool => $value !== '')));
$supplyLatitude = is_numeric((string) ($data['supply_latitude'] ?? null)) ? (float) $data['supply_latitude'] : null;
$supplyLongitude = is_numeric((string) ($data['supply_longitude'] ?? null)) ? (float) $data['supply_longitude'] : null;
if ($supplyLatitude === null || $supplyLongitude === null || $supplyLatitude < -90 || $supplyLatitude > 90 || $supplyLongitude < -180 || $supplyLongitude > 180) {
    $supplyLatitude = null;
    $supplyLongitude = null;
}
$gasSupplyAddress = trim(implode(', ', array_filter([
    trim((string) ($data['direccion_gas'] ?? '')),
    trim((string) ($data['segunda_direccion_gas'] ?? '')),
    trim((string) ($data['codigo_postal_gas'] ?? '')),
    trim((string) ($data['ciudad_gas'] ?? '')),
    trim((string) ($data['provincia_gas'] ?? '')),
], static fn(string $value): bool => $value !== '')));
$company = trim(implode(' / ', array_filter([(string) ($contract['comercializadora_nombre'] ?? ''), (string) ($contract['comercializadora_gas_nombre'] ?? '')], static fn(string $value): bool => $value !== '')));
$supplyCodes = trim(implode(' / ', array_filter([(string) ($contract['cups'] ?? ''), (string) ($contract['cups_gas'] ?? '')], static fn(string $value): bool => $value !== '')));
$tariffText = trim(implode(' / ', array_filter([(string) ($contract['tarifa'] ?? ''), (string) ($contract['tarifa_gas'] ?? '')], static fn(string $value): bool => $value !== '')));
$powerText = trim(implode(' / ', array_filter([(string) ($contract['potencia'] ?? ''), (string) ($contract['potencia_gas'] ?? '')], static fn(string $value): bool => $value !== '')));
$contractIban = trim((string) ($data['iban_contrato'] ?? ''));
$clientIban = trim((string) ($clientEnergyProfile['iban_cliente'] ?? ''));
$ibanDiffers = $contractIban !== '' && $clientIban !== '' && energia_normalize_iban($contractIban) !== energia_normalize_iban($clientIban);
$serviceSpecificFields = [];
$storedServiceFields = is_array($data['service_fields'] ?? null) ? $data['service_fields'] : [];
$contractService = (string) ($contract['servicio'] ?? '');
$serviceFieldValues = is_array($storedServiceFields[$contractService] ?? null) ? $storedServiceFields[$contractService] : $storedServiceFields;
foreach ((array) (energia_service_fields_config($pdo)[$contractService] ?? []) as $definition) {
    if (!is_array($definition)) {
        continue;
    }
    $fieldKey = trim((string) ($definition['key'] ?? ''));
    $fieldValue = $serviceFieldValues[$fieldKey] ?? null;
    if ($fieldKey === '' || is_array($fieldValue) || is_object($fieldValue) || trim((string) $fieldValue) === '') {
        continue;
    }
    $serviceSpecificFields[] = [
        'label' => trim((string) ($definition['label'] ?? $fieldKey)) ?: $fieldKey,
        'value' => trim((string) $fieldValue),
    ];
}
$status = (string) ($contract['estado'] ?? 'borrador');
$statusTone = str_contains(strtolower($status), 'inciden') ? 'danger' : (in_array(strtolower($status), ['activo', 'aprobado'], true) ? 'success' : 'warning');
$statusCatalog = [];
$statusTransitionPolicies = [];
foreach (energia_estados($pdo) as $statusDefinition) {
    $statusKey = (string) ($statusDefinition['clave'] ?? '');
    if ($statusKey !== '') {
        $statusCatalog[$statusKey] = $statusDefinition;
        $statusTransitionPolicies[$statusKey] = [
            'requires_motive' => (int) ($statusDefinition['requires_motive'] ?? 0) === 1,
            'requires_operational_date' => (int) ($statusDefinition['requires_operational_date'] ?? 0) === 1,
            'date_field' => (string) ($statusDefinition['operational_date_field'] ?? ''),
            'transition_kind' => (string) ($statusDefinition['transition_kind'] ?? 'normal'),
        ];
    }
}
$statusTransitionPoliciesJson = json_encode($statusTransitionPolicies, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
$configuredStatus = $statusCatalog[$status] ?? [];
$configuredStatusColor = trim((string) ($configuredStatus['color'] ?? ''));
$configuredStatusColor = preg_match('/^#[0-9a-fA-F]{3,8}$/', $configuredStatusColor) ? $configuredStatusColor : '';
$configuredStatusLabel = trim((string) ($configuredStatus['nombre'] ?? '')) ?: $status;
$legacyPaymentFields = ['legacy_iberlux_id', 'legacy_fecha_creacion', 'legacy_valor_contrato_pagado', 'legacy_comision_pagada', 'legacy_comision_pagada_periodo_id', 'legacy_comision_pagada_at'];
$hasLegacyPaymentProvenance = false;
foreach ($legacyPaymentFields as $legacyPaymentField) {
    if (array_key_exists($legacyPaymentField, $contract) && $contract[$legacyPaymentField] !== null && $contract[$legacyPaymentField] !== '') {
        $hasLegacyPaymentProvenance = true;
        break;
    }
}
?>
<div id="energia-contract-detail-root" class="space-y-5" data-core-select-engine="native" x-data='{tab: "resumen"}'>
  <section class="rounded-xl border border-secondary/10 bg-surface p-5 shadow-xs">
    <div class="flex flex-col xl:flex-row xl:items-start justify-between gap-5">
      <div class="flex gap-4 min-w-0">
        <div data-ds-component="icon-tile" data-ds-accent="primary" data-ds-accent-role="icon" class="w-12 h-12 shrink-0 rounded-xl flex items-center justify-center font-display font-bold text-xl"><?php echo s(strtoupper(substr((string) ($contract['cliente_nombre'] ?? 'C'), 0, 1))); ?></div>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2"><?php if ($client): ?><button type="button" hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client['id']; ?>&tab=vista_general" hx-target="#main-content" class="text-left text-2xl font-display font-bold text-primary truncate hover:text-tertiary transition-colors" title="Abrir ficha del cliente"><?php echo s((string) ($contract['cliente_nombre'] ?? 'Contrato')); ?></button><?php else: ?><h2 class="text-2xl font-display font-bold text-primary truncate"><?php echo s((string) ($contract['cliente_nombre'] ?? 'Contrato')); ?></h2><?php endif; ?><span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'xs')); ?>">#<?php echo (int) $contract['id']; ?></span></div>
          <p class="mt-1 label-mono text-[10px] text-secondary"><?php echo s($serviceLabel); ?> · <?php echo s((string) ($contract['contrato_ref'] ?? '')); ?><?php if (!empty($contract['cups']) && $canSeeSensitive): ?> · <?php echo s((string) $contract['cups']); ?><?php endif; ?></p>
          <?php if ($supplyAddress !== ''): ?><p class="mt-2 text-sm text-secondary flex items-center gap-2"><i data-lucide="map-pin" data-ds-accent="danger" data-ds-accent-role="text" class="w-4 h-4"></i><?php echo s($supplyAddress); ?></p><?php endif; ?>
        </div>
      </div>
      <div class="flex flex-wrap gap-2 xl:justify-end">
        <?php if ($client): ?><button hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client['id']; ?>&tab=vista_general" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Ver cliente</button><?php endif; ?>
        <button type="button" data-core-floating-view data-core-floating-view-url="router.php?view=energia_calculadora&modal=1&contract_id=<?php echo $id; ?>" data-core-floating-view-title="Energía · Calculadora" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Calculadora</button>
        <?php if ($canEditState): ?><button type="button" data-energia-modal-open="energia-status-modal" data-energia-modal-focus="[name='status']" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Cambiar estado</button><?php endif; ?>
        <?php if ($canEdit): ?><button hx-get="router.php?view=energia_contrato_form&id=<?php echo $id; ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Editar contrato</button><?php endif; ?>
        <button hx-get="router.php?view=energia_contratos" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Volver</button>
      </div>
    </div>
    <div class="mt-5 grid grid-cols-2 md:grid-cols-4 gap-3">
      <div data-ds-tone="<?php echo s($statusTone); ?>" class="rounded-lg p-3" <?php echo $configuredStatusColor !== '' ? 'style="--ds-tone: ' . s($configuredStatusColor) . '; --ds-tone-surface: color-mix(in srgb, ' . s($configuredStatusColor) . ' 5%, var(--ds-semantic-surface-card))"' : ''; ?>><p class="label-mono text-[9px] text-secondary">Estado del contrato</p><p class="mt-1 font-display font-bold flex items-center gap-2"><span class="h-2 w-2 rounded-full <?php echo $configuredStatusColor === '' ? 'bg-current' : ''; ?>" <?php echo $configuredStatusColor !== '' ? 'style="background-color: ' . s($configuredStatusColor) . '"' : ''; ?>></span><?php echo s($configuredStatusLabel); ?></p></div>
      <div class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><p class="label-mono text-[9px] text-secondary">Comercial</p><?php if ($ownerUserId > 0): ?><button type="button" hx-get="router.php?view=energia_contratos&owner_user_id=<?php echo $ownerUserId; ?>" hx-target="#main-content" class="mt-1 inline-flex text-left text-sm font-semibold text-primary hover:text-tertiary" title="Ver contratos asignados"><span tabindex="0" data-core-hover-card="1" data-hover-entity-type="user" data-hover-entity-id="<?php echo $ownerUserId; ?>"><?php echo s(trim((string) ($contract['comercial_nombre'] ?? '')) ?: 'Sin asignar'); ?></span></button><?php else: ?><p class="mt-1 text-sm font-semibold text-primary">Sin asignar</p><?php endif; ?></div>
      <div class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><p class="label-mono text-[9px] text-secondary">Comercializadora</p><?php if ($carrierId > 0): ?><button type="button" hx-get="router.php?view=energia_comercializadoras&focus_id=<?php echo $carrierId; ?>" hx-target="#main-content" class="mt-1 block max-w-full truncate text-left text-sm font-semibold text-primary hover:text-tertiary" title="Abrir comercializadora"><?php echo s($company ?: 'Sin seleccionar'); ?></button><?php else: ?><p class="mt-1 text-sm font-semibold text-primary truncate">Sin seleccionar</p><?php endif; ?></div>
      <div class="rounded-lg border border-secondary/10 bg-neutral/25 p-3"><p class="label-mono text-[9px] text-secondary">Renovación</p><p class="mt-1 text-sm font-semibold text-primary"><?php echo $renewalMeta ? ($renewalMeta['days_remaining'] < 0 ? 'Vencida' : ('En ' . (int) $renewalMeta['days_remaining'] . ' días')) : 'Sin fecha'; ?></p></div>
    </div>
    <?php if ($activeIncident): ?>
      <?php $incidentPriority = (string) ($activeIncident['prioridad'] ?? 'media'); $incidentPriorityLabel = ['baja' => 'Baja', 'media' => 'Media', 'alta' => 'Alta', 'critica' => 'Crítica'][$incidentPriority] ?? ucfirst($incidentPriority); $incidentPriorityTone = match ($incidentPriority) { 'critica', 'alta' => 'danger', 'media' => 'warning', 'baja' => 'neutral', default => 'neutral' }; ?>
      <article data-ds-tone="danger" class="mt-4 rounded-xl p-4">
        <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between"><div><div class="flex flex-wrap items-center gap-2"><p class="<?php echo s(ui_badge_classes('danger', 'soft', 'xs')); ?>">INCIDENCIA ABIERTA</p><span class="<?php echo s(ui_badge_classes($incidentPriorityTone, 'soft', 'xs')); ?>">PRIORIDAD <?php echo s(strtoupper($incidentPriorityLabel)); ?></span><?php if (trim((string) ($activeIncident['legacy_estado'] ?? '')) !== ''): ?><span class="<?php echo s(ui_badge_classes('special', 'soft', 'xs')); ?>">IBERLUX: <?php echo s((string) $activeIncident['legacy_estado']); ?><?php if (trim((string) ($activeIncident['legacy_prioridad'] ?? '')) !== ''): ?> · <?php echo s((string) $activeIncident['legacy_prioridad']); ?><?php endif; ?></span><?php endif; ?></div><p class="mt-2 text-sm font-semibold text-primary"><?php echo s((string) ($activeIncident['motivo'] ?? 'Incidencia sin motivo registrado')); ?></p><?php if (trim((string) ($activeIncident['notas'] ?? '')) !== ''): ?><p class="mt-1 whitespace-pre-line text-xs text-secondary"><?php echo s((string) $activeIncident['notas']); ?></p><?php endif; ?><p class="mt-2 label-mono text-[9px] text-secondary">Abierta <?php echo s(energia_format_datetime((string) ($activeIncident['opened_at'] ?? ''))); ?><?php if (trim((string) ($activeIncident['opened_by_name'] ?? '')) !== ''): ?> · <?php echo s((string) $activeIncident['opened_by_name']); ?><?php endif; ?></p></div><?php if ($canEditState): ?><div class="flex shrink-0 gap-2"><button type="button" data-energia-modal-open="energia-incident-modal" data-energia-modal-focus="[name='motivo']" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Editar</button><button type="button" data-energia-modal-open="energia-incident-resolve-modal" data-energia-modal-focus="[name='next_status']" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Resolver</button></div><?php endif; ?></div>
      </article>
    <?php elseif ($canEditState): ?>
      <div class="mt-4 flex items-center justify-between gap-3 rounded-xl border border-dashed border-secondary/20 bg-neutral/20 px-4 py-3"><div><p class="label-mono text-[9px] text-secondary">Incidencias</p><p class="mt-1 text-sm text-primary">No hay incidencias abiertas en este expediente.</p></div><button type="button" data-energia-modal-open="energia-incident-modal" data-energia-modal-focus="[name='motivo']" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir incidencia</button></div>
    <?php endif; ?>
    <?php if (energia_table_exists($pdo, 'mod_energia_etiquetas')): ?><div class="mt-4 flex flex-col gap-3 rounded-xl border border-secondary/10 bg-neutral/20 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"><div><p class="label-mono text-[9px] text-secondary">Etiquetas</p><div class="mt-2 flex flex-wrap gap-2"><?php foreach ($contractTags as $contractTag): $tagColor = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) ($contractTag['color'] ?? '')) ? (string) $contractTag['color'] : '#6366f1'; ?><span class="<?php echo s(ui_label_dot_classes('xs')); ?> rounded-md px-2 py-1" style="<?php echo s(ui_label_dot_style($tagColor)); ?>"><?php echo s((string) ($contractTag['nombre'] ?? '')); ?></span><?php endforeach; ?><?php if (!$contractTags): ?><span class="text-xs text-secondary">Sin etiquetas.</span><?php endif; ?></div></div><?php if ($canEdit): ?><button type="button" data-energia-modal-open="energia-tags-modal" data-energia-modal-focus="#energia-contract-tags-input-<?php echo $id; ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> shrink-0">Gestionar etiquetas</button><?php endif; ?></div><?php endif; ?>
  </section>

  <nav class="flex gap-1 overflow-x-auto rounded-lg border border-secondary/10 bg-surface p-1" aria-label="Secciones del contrato">
    <?php foreach (['resumen' => 'Resumen', 'tecnico' => 'Suministro', 'cliente' => 'Cliente', 'actividad' => 'Cronología'] as $tabKey => $tabLabel): ?><button type="button" data-energia-contract-tab="<?php echo s($tabKey); ?>" @click="tab = '<?php echo $tabKey; ?>'" :class="tab === '<?php echo $tabKey; ?>' ? 'bg-tertiary text-white' : 'text-secondary hover:text-primary'" class="shrink-0 px-4 py-2 rounded-md label-mono text-[10px]"><?php echo $tabLabel; ?></button><?php endforeach; ?>
    <button type="button" @click="window.coreOpenMediaPicker && window.coreOpenMediaPicker({ entityType: 'contract', entityId: <?php echo $id; ?>, lockContext: true, targetLabel: 'Archivos del contrato #<?php echo $id; ?>' })" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> shrink-0">Documentos</button>
  </nav>

  <section x-show="tab === 'resumen'" class="grid grid-cols-1 xl:grid-cols-3 gap-5">
    <div class="xl:col-span-2 space-y-5">
      <?php if ($canSeeMoney): ?><article class="rounded-xl border border-secondary/10 bg-surface p-5"><div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Comisiones</p><h3 class="font-display font-bold text-primary">Resultado estimado</h3></div><button type="button" data-core-floating-view data-core-floating-view-url="router.php?view=energia_calculadora&modal=1&contract_id=<?php echo $id; ?>" data-core-floating-view-title="Energía · Calculadora" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Calculadora</button></div><div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4"><div class="rounded-md bg-neutral/35 p-3"><p class="label-mono text-[9px] text-secondary">Comisión estimada</p><p class="mt-1 text-xl font-bold text-primary"><?php echo number_format((float) ($contract['comision_estimada'] ?? 0), 2, ',', '.'); ?> €</p></div><div class="rounded-md bg-neutral/35 p-3"><p class="label-mono text-[9px] text-secondary">Bonus estimado</p><p class="mt-1 text-xl font-bold text-primary"><?php echo number_format((float) ($contract['bonus_estimado'] ?? 0), 2, ',', '.'); ?> €</p></div><div data-ds-tone="success" class="rounded-md p-3"><p class="label-mono text-[9px] text-secondary">Total estimado</p><p data-ds-accent="success" data-ds-accent-role="value" class="mt-1 text-xl font-bold"><?php echo number_format((float) ($contract['comision_estimada'] ?? 0) + (float) ($contract['bonus_estimado'] ?? 0), 2, ',', '.'); ?> €</p></div></div></article><?php endif; ?>
      <article class="rounded-xl border border-secondary/10 bg-surface p-5"><p class="label-mono text-[10px] text-secondary">Parámetros de control</p><div class="mt-4 grid grid-cols-2 md:grid-cols-4 gap-3"><?php foreach (['cambio_titular' => 'Titular', 'nuevo_suministro' => 'Nuevo suministro', 'cambio_potencia' => 'Potencia', 'factura_electronica' => 'Factura electrónica', 'autoconsumo' => 'Autoconsumo', 'mantenimiento' => 'Mantenimiento', 'sevilla_energia' => 'Sevilla Energía'] as $key => $label): $enabled = $key === 'sevilla_energia' ? (int) ($data[$key] ?? 0) === 1 : strtolower((string) ($data[$key] ?? 'no')) === 'si'; ?><div class="rounded-md border border-secondary/10 p-3"><p class="label-mono text-[9px] text-secondary"><?php echo s($label); ?></p><p data-ds-accent="<?php echo $enabled ? 'success' : 'neutral'; ?>" data-ds-accent-role="text" class="mt-1 text-sm font-semibold"><?php echo $enabled ? 'Sí' : 'No'; ?></p></div><?php endforeach; ?></div></article>
      <?php if ($canSeeMoney && $historicalCommissions): ?><article class="rounded-xl border border-secondary/10 bg-surface p-5"><div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Iberlux histórico</p><h3 class="font-display font-bold text-primary">Comisiones importadas</h3></div><span class="label-mono text-[9px] text-secondary"><?php echo count($historicalCommissions); ?> últimas</span></div><div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3"><?php foreach ($historicalCommissions as $historicalCommission): $isPaid = (int) ($historicalCommission['es_pagado'] ?? 0) === 1; ?><div class="rounded-md border border-secondary/10 bg-neutral/30 px-3 py-3"><div class="flex items-center justify-between gap-3"><p class="text-xs font-semibold text-primary"><?php echo s(trim((string) ($historicalCommission['beneficiario_label'] ?? '')) ?: (string) ($historicalCommission['beneficiario_tipo'] ?? 'Beneficiario')); ?></p><p class="text-sm font-bold text-primary"><?php echo number_format((float) ($historicalCommission['importe_comision'] ?? 0), 2, ',', '.'); ?> €</p></div><p class="<?php echo s(ui_badge_classes($isPaid ? 'success' : 'warning', 'soft', 'xs')); ?>"><?php echo $isPaid ? 'Pagada' : 'Pendiente'; ?><?php if (!empty($historicalCommission['legacy_periodo_id'])): ?> · período legado #<?php echo (int) $historicalCommission['legacy_periodo_id']; ?><?php endif; ?></p></div><?php endforeach; ?></div></article><?php endif; ?>
      <?php if ($canSeeMoney && $hasLegacyPaymentProvenance): ?><article data-ds-tone="special" class="rounded-xl p-5"><div class="flex items-center justify-between gap-3"><div><p data-ds-accent="special" data-ds-accent-role="text" class="label-mono text-[10px]">Procedencia Iberlux</p><h3 class="font-display font-bold text-primary">Pago histórico del contrato</h3></div><?php if (!empty($contract['legacy_iberlux_id'])): ?><span class="<?php echo s(ui_badge_classes('special', 'soft', 'xs')); ?>">ID legado #<?php echo (int) $contract['legacy_iberlux_id']; ?></span><?php endif; ?></div><p class="mt-2 text-xs text-secondary">Estos indicadores son evidencia importada. No generan ni modifican liquidaciones del CRM.</p><div class="mt-4 grid grid-cols-2 md:grid-cols-5 gap-3"><div class="rounded-md border border-secondary/10 bg-surface/70 p-3"><p class="label-mono text-[8px] text-secondary">Valor contrato</p><p data-ds-accent="<?php echo (int) ($contract['legacy_valor_contrato_pagado'] ?? 0) === 1 ? 'success' : 'neutral'; ?>" data-ds-accent-role="text" class="mt-1 text-sm font-semibold"><?php echo (int) ($contract['legacy_valor_contrato_pagado'] ?? 0) === 1 ? 'Pagado' : 'Sin registro'; ?></p></div><div class="rounded-md border border-secondary/10 bg-surface/70 p-3"><p class="label-mono text-[8px] text-secondary">Comisión</p><p data-ds-accent="<?php echo (int) ($contract['legacy_comision_pagada'] ?? 0) === 1 ? 'success' : 'neutral'; ?>" data-ds-accent-role="text" class="mt-1 text-sm font-semibold"><?php echo (int) ($contract['legacy_comision_pagada'] ?? 0) === 1 ? 'Pagada' : 'Pendiente / sin registro'; ?></p></div><div class="rounded-md border border-secondary/10 bg-surface/70 p-3"><p class="label-mono text-[8px] text-secondary">Período legado</p><p class="mt-1 text-sm font-semibold text-primary"><?php echo !empty($contract['legacy_comision_pagada_periodo_id']) ? '#' . (int) $contract['legacy_comision_pagada_periodo_id'] : '—'; ?></p></div><div class="rounded-md border border-secondary/10 bg-surface/70 p-3"><p class="label-mono text-[8px] text-secondary">Alta en Iberlux</p><p class="mt-1 text-sm font-semibold text-primary"><?php echo s((string) ($contract['legacy_fecha_creacion'] ?? '—')); ?></p></div><div class="rounded-md border border-secondary/10 bg-surface/70 p-3"><p class="label-mono text-[8px] text-secondary">Fecha de pago</p><p class="mt-1 text-sm font-semibold text-primary"><?php echo s((string) ($contract['legacy_comision_pagada_at'] ?? '—')); ?></p></div></div></article><?php endif; ?>
    </div>
    <aside class="space-y-5"><article class="rounded-xl border border-secondary/10 bg-surface p-5"><p class="label-mono text-[10px] text-secondary">Próximas fechas</p><dl class="mt-3 space-y-3 text-sm"><div class="flex justify-between gap-4"><dt class="text-secondary">Alta</dt><dd class="font-semibold text-primary"><?php echo s((string) ($contract['fecha_alta'] ?? '—')); ?></dd></div><div class="flex justify-between gap-4"><dt class="text-secondary">Entrada real</dt><dd class="font-semibold text-primary"><?php echo s((string) ($data['fecha_real_entrada'] ?? '—')); ?></dd></div><div class="flex justify-between gap-4"><dt class="text-secondary">Activación</dt><dd class="font-semibold text-primary"><?php echo s((string) ($contract['fecha_activacion'] ?? '—')); ?></dd></div><div class="flex justify-between gap-4"><dt class="text-secondary">Vencimiento</dt><dd class="font-semibold text-primary"><?php echo s((string) ($renewalMeta['due_date'] ?? '—')); ?></dd></div></dl><?php if ($gerenciaId > 0): ?><button type="button" hx-get="router.php?view=energia_gerencias&modo=detalle&id=<?php echo $gerenciaId; ?>" hx-target="#main-content" class="mt-4 text-left label-mono text-[9px] text-tertiary hover:underline">Gerencia: <?php echo s((string) ($contract['gerencia_nombre'] ?? 'Abrir')); ?></button><?php endif; ?></article><article class="rounded-xl border border-secondary/10 bg-surface p-5"><div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Cronología</p><p class="font-display font-bold text-primary">Última actividad</p></div><button type="button" @click="tab='actividad'" class="label-mono text-[9px] text-tertiary">Ver todo</button></div><div class="mt-3 space-y-3"><?php foreach (array_slice($events, 0, 3) as $event): ?><button type="button" @click="tab='actividad'" class="block w-full rounded-md bg-neutral/25 px-3 py-2 text-left hover:bg-neutral/50"><p class="text-xs font-semibold text-primary"><?php echo s(energia_event_type_label((string) ($event['tipo'] ?? ''))); ?></p><p class="mt-1 label-mono text-[8px] text-secondary"><?php echo s(energia_format_datetime((string) ($event['created_at'] ?? ''))); ?></p></button><?php endforeach; ?><?php if (!$events): ?><p class="text-sm text-secondary">Sin actividad registrada.</p><?php endif; ?></div></article><article class="rounded-xl border border-secondary/10 bg-surface p-5"><div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Documentación</p><p class="font-display font-bold text-primary"><?php echo count($documents); ?> archivo<?php echo count($documents) === 1 ? '' : 's'; ?></p></div><button type="button" @click="window.coreOpenMediaPicker && window.coreOpenMediaPicker({ entityType: 'contract', entityId: <?php echo $id; ?>, lockContext: true, targetLabel: 'Archivos del contrato #<?php echo $id; ?>' })" class="label-mono text-[9px] text-tertiary">Abrir</button></div></article><?php if ($canSeeMoney): ?><article class="rounded-xl border border-secondary/10 bg-surface p-5"><div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Liquidaciones</p><p class="font-display font-bold text-primary">Histórico económico</p></div><button hx-get="router.php?view=energia_liquidaciones" hx-target="#main-content" class="label-mono text-[9px] text-tertiary">Ver todas</button></div><div class="mt-3 space-y-2"><?php foreach ($liquidationItems as $item): $net = (float) ($item['importe_comercial'] ?? 0) - (float) ($item['importe_recovery'] ?? 0); ?><div class="rounded-md bg-neutral/30 px-3 py-2 flex items-center justify-between gap-3"><div><p class="text-xs font-semibold text-primary"><?php echo s((string) ($item['periodo'] ?? 'Periodo')); ?></p><p class="label-mono text-[8px] text-secondary"><?php echo s((string) ($item['liquidacion_estado'] ?? '')); ?> · <?php echo s((string) ($item['tipo_linea'] ?? 'comision')); ?></p></div><p data-ds-accent="<?php echo $net < 0 ? 'danger' : 'success'; ?>" data-ds-accent-role="value" class="text-sm font-bold"><?php echo number_format($net, 2, ',', '.'); ?> €</p></div><?php endforeach; ?><?php if (!$liquidationItems): ?><p class="text-sm text-secondary">Sin liquidaciones materializadas.</p><?php endif; ?></div></article><?php endif; ?><article class="rounded-xl border border-secondary/10 bg-surface p-5"><p class="label-mono text-[10px] text-secondary">Observaciones</p><p class="mt-3 text-sm text-secondary whitespace-pre-line"><?php echo s(trim((string) ($data['notas'] ?? '')) ?: 'Sin observaciones registradas.'); ?></p></article></aside>
  </section>

  <section x-show="tab === 'tecnico'" x-cloak class="rounded-xl border border-secondary/10 bg-surface p-5"><div class="grid grid-cols-1 md:grid-cols-3 gap-5 text-sm"><div><p class="label-mono text-[9px] text-secondary">CUPS / referencia suministro</p><p class="mt-1 font-semibold text-primary"><?php echo $canSeeSensitive ? s($supplyCodes ?: '—') : 'Dato restringido'; ?></p></div><div><p class="label-mono text-[9px] text-secondary">Tarifa</p><p class="mt-1 font-semibold text-primary"><?php echo s($tariffText ?: '—'); ?></p></div><div><p class="label-mono text-[9px] text-secondary">Tarifa comercial</p><p class="mt-1 font-semibold text-primary"><?php echo s((string) ($data['tarifa_comercial'] ?? '—')); ?></p></div><div><p class="label-mono text-[9px] text-secondary">Potencia / caudal</p><p class="mt-1 font-semibold text-primary"><?php echo s($powerText ?: '—'); ?></p></div><div><p class="label-mono text-[9px] text-secondary">Retrocomisión</p><p class="mt-1 font-semibold text-primary"><?php echo (int) ($data['retrocomision_dias'] ?? 0); ?> días<?php if ((int) ($data['retrocomision_dias_gas'] ?? 0) > 0): ?> · Gas: <?php echo (int) $data['retrocomision_dias_gas']; ?> días<?php endif; ?></p></div><div><p class="label-mono text-[9px] text-secondary">Zona climática</p><p class="mt-1 font-semibold text-primary"><?php echo s(trim((string) ($data['zona_climatica'] ?? $data['cte_zona'] ?? '')) ?: '—'); ?></p></div><?php if (trim((string) ($data['motivo_aislamiento'] ?? '')) !== ''): ?><div><p class="label-mono text-[9px] text-secondary">Motivo de aislamiento</p><p class="mt-1 font-semibold text-primary"><?php echo s((string) $data['motivo_aislamiento']); ?></p></div><?php endif; ?><div><p class="label-mono text-[9px] text-secondary">Dirección suministro</p><p class="mt-1 font-semibold text-primary"><?php echo s($supplyAddress ?: '—'); ?></p><?php if ($supplyAddress !== ''): ?><a href="https://www.google.com/maps/search/?api=1&query=<?php echo rawurlencode($supplyAddress); ?>" target="_blank" rel="noopener" class="mt-2 inline-flex text-xs text-tertiary">Abrir mapa</a><?php endif; ?></div><?php if ($gasSupplyAddress !== ''): ?><div><p class="label-mono text-[9px] text-secondary">Dirección gas</p><p class="mt-1 font-semibold text-primary"><?php echo s($gasSupplyAddress); ?></p><a href="https://www.google.com/maps/search/?api=1&query=<?php echo rawurlencode($gasSupplyAddress); ?>" target="_blank" rel="noopener" class="mt-2 inline-flex text-xs text-tertiary">Abrir mapa gas</a></div><?php endif; ?><?php if (trim((string) ($data['num_contrato_fibra'] ?? '')) !== ''): ?><div><p class="label-mono text-[9px] text-secondary">Contrato fibra</p><p class="mt-1 font-semibold text-primary"><?php echo s((string) $data['num_contrato_fibra']); ?></p></div><?php endif; ?><?php if (trim((string) ($data['referencia_alarma'] ?? '')) !== ''): ?><div><p class="label-mono text-[9px] text-secondary">Referencia alarma</p><p class="mt-1 font-semibold text-primary"><?php echo s((string) $data['referencia_alarma']); ?></p></div><?php endif; ?><?php foreach ($serviceSpecificFields as $serviceSpecificField): ?><div data-ds-tone="info" class="rounded-lg p-3"><p class="label-mono text-[9px] text-secondary"><?php echo s((string) $serviceSpecificField['label']); ?></p><p class="mt-1 font-semibold text-primary whitespace-pre-line"><?php echo s((string) $serviceSpecificField['value']); ?></p></div><?php endforeach; ?></div></section>

  <?php if ($supplyLatitude !== null && $supplyLongitude !== null): ?>
  <section x-show="tab === 'tecnico'" x-cloak class="rounded-xl border border-secondary/10 bg-surface overflow-hidden"><div class="px-5 py-4 border-b border-secondary/10 flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Ubicación del suministro</p><p class="font-display font-bold text-primary">Mapa operativo</p></div><a href="https://www.openstreetmap.org/?mlat=<?php echo rawurlencode((string) $supplyLatitude); ?>&mlon=<?php echo rawurlencode((string) $supplyLongitude); ?>#map=16/<?php echo rawurlencode((string) $supplyLatitude); ?>/<?php echo rawurlencode((string) $supplyLongitude); ?>" target="_blank" rel="noopener" class="label-mono text-[9px] text-tertiary">Abrir OSM</a></div><div id="energia-contract-map-<?php echo $id; ?>" data-energia-contract-map="1" data-latitude="<?php echo s((string) $supplyLatitude); ?>" data-longitude="<?php echo s((string) $supplyLongitude); ?>" data-label="<?php echo s($supplyAddress ?: (string) ($contract['contrato_ref'] ?? 'Suministro')); ?>" class="h-72 w-full"></div></section>
  <?php endif; ?>

  <section x-show="tab === 'cliente'" x-cloak class="rounded-xl border border-secondary/10 bg-surface p-5"><div class="flex flex-col md:flex-row md:items-start justify-between gap-4"><div class="grid grid-cols-1 md:grid-cols-3 gap-5 flex-1"><div><p class="label-mono text-[9px] text-secondary">Titular</p><?php if ($client): ?><button type="button" hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client['id']; ?>&tab=vista_general" hx-target="#main-content" class="mt-1 text-left font-semibold text-primary hover:text-tertiary"><?php echo s((string) ($contract['cliente_nombre'] ?? '—')); ?></button><?php else: ?><p class="mt-1 font-semibold text-primary"><?php echo s((string) ($contract['cliente_nombre'] ?? '—')); ?></p><?php endif; ?></div><div><p class="label-mono text-[9px] text-secondary">Documento</p><p class="mt-1 font-semibold text-primary"><?php echo $canSeeSensitive ? s((string) ($contract['cliente_doc'] ?? '—')) : 'Dato restringido'; ?></p><?php if (!empty($clientEnergyProfile['tipo_documento_identidad'])): ?><p class="mt-1 text-xs text-secondary"><?php echo s((string) $clientEnergyProfile['tipo_documento_identidad']); ?></p><?php endif; ?></div><div><p class="label-mono text-[9px] text-secondary">Contacto CRM</p><?php $clientPhone = trim((string) ($client['phone'] ?? '')); $clientEmail = trim((string) ($client['email'] ?? '')); ?><p class="mt-1 font-semibold text-primary"><?php echo $clientPhone !== '' ? '<a class="hover:text-tertiary" href="tel:' . s($clientPhone) . '">' . s($clientPhone) . '</a>' : '—'; ?></p><?php if ($clientEmail !== ''): ?><a href="mailto:<?php echo s($clientEmail); ?>" class="text-xs text-tertiary hover:underline"><?php echo s($clientEmail); ?></a><?php endif; ?></div><?php if (!empty($clientEnergyProfile['clasificacion_energia'])): ?><div><p class="label-mono text-[9px] text-secondary">Clasificación</p><p class="mt-1 font-semibold text-primary"><?php echo s((string) $clientEnergyProfile['clasificacion_energia']); ?></p></div><?php endif; ?><?php if (!empty($clientEnergyProfile['nacionalidad'])): ?><div><p class="label-mono text-[9px] text-secondary">Nacionalidad</p><p class="mt-1 font-semibold text-primary"><?php echo s((string) $clientEnergyProfile['nacionalidad']); ?></p></div><?php endif; ?></div><?php if ($client): ?><button hx-get="router.php?view=clientes&modo=detalle&id=<?php echo (int) $client['id']; ?>&tab=vista_general" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir perfil 360</button><?php endif; ?></div></section>

  <section x-show="tab === 'cliente'" x-cloak class="rounded-xl border border-secondary/10 bg-surface p-5">
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
      <div>
        <p class="label-mono text-[10px] text-secondary">Domiciliación</p>
        <h3 class="font-display font-bold text-primary">Cuenta del titular y del suministro</h3>
        <p class="mt-1 text-xs text-secondary">El IBAN del contrato corresponde a este suministro y puede ser distinto del IBAN habitual del cliente.</p>
      </div>
      <?php if ($canEdit): ?><button hx-get="router.php?view=energia_contrato_form&id=<?php echo $id; ?>" hx-target="#main-content" class="shrink-0 px-3 py-2 rounded-md border border-secondary/20 label-mono text-[9px]">Editar domiciliación</button><?php endif; ?>
    </div>
    <?php if ($canSeeSensitive): ?>
      <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3">
        <article class="rounded-lg border border-secondary/10 bg-neutral/25 p-4">
          <p class="label-mono text-[9px] text-secondary">IBAN del cliente</p>
          <p class="mt-2 break-all font-mono text-sm font-semibold text-primary"><?php echo s($clientIban !== '' ? $clientIban : 'Sin IBAN habitual registrado'); ?></p>
        </article>
        <article <?php echo $ibanDiffers ? 'data-ds-tone="warning"' : ''; ?> class="rounded-lg border border-secondary/10 bg-neutral/25 p-4">
          <div class="flex items-start justify-between gap-3"><p class="label-mono text-[9px] text-secondary">IBAN del contrato</p><?php if ($ibanDiffers): ?><span class="<?php echo s(ui_badge_classes('warning', 'soft', 'xs')); ?>">DISTINTO DEL TITULAR</span><?php endif; ?></div>
          <p class="mt-2 break-all font-mono text-sm font-semibold text-primary"><?php echo s($contractIban !== '' ? $contractIban : 'Sin cuenta de domiciliación registrada'); ?></p>
        </article>
      </div>
    <?php else: ?>
      <div class="mt-4 rounded-lg border border-dashed border-secondary/20 bg-neutral/20 px-4 py-4 text-sm text-secondary">Necesitas el permiso de datos sensibles para consultar las cuentas de domiciliación.</div>
    <?php endif; ?>
  </section>

  <section data-elfinder-context="entity_type=contract&entity_id=<?php echo $id; ?>" class="rounded-xl border border-secondary/10 bg-surface p-5">
    <div class="flex items-center justify-between gap-3">
      <div><p class="label-mono text-[10px] text-secondary">Documentos</p><h3 class="font-display font-bold text-primary">Expediente documental</h3><p class="mt-1 text-xs text-secondary">Archivos reales de la carpeta elFinder de este contrato.</p></div>
      <button type="button" @click="window.coreOpenMediaPicker && window.coreOpenMediaPicker({ entityType: 'contract', entityId: <?php echo $id; ?>, lockContext: true, targetLabel: 'Archivos del contrato #<?php echo $id; ?>' })" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Abrir archivos</button>
    </div>
    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3">
      <?php foreach ($documents as $document): $documentName = trim((string) ($document['original_name'] ?? '')) ?: basename((string) ($document['path'] ?? '')); $documentSize = max(0, (int) ($document['size'] ?? 0)); ?>
        <article class="rounded-lg border border-secondary/10 bg-neutral/25 p-4 flex items-center justify-between gap-3"><div class="min-w-0"><div class="flex items-center gap-2"><span class="<?php echo s(ui_badge_classes('neutral', 'soft', 'xs')); ?>"><?php echo s(strtoupper(pathinfo($documentName, PATHINFO_EXTENSION) ?: 'DOC')); ?></span><?php if (!empty($document['is_elfinder_file'])): ?><span class="<?php echo s(ui_badge_classes('info', 'soft', 'xs')); ?>">ELFINDER</span><?php endif; ?><?php if (!empty($document['is_legacy'])): ?><span class="<?php echo s(ui_badge_classes('warning', 'soft', 'xs')); ?>">LEGADO</span><?php endif; ?></div><p class="mt-2 font-semibold text-sm text-primary truncate"><?php echo s($documentName); ?></p><p class="mt-1 label-mono text-[9px] text-secondary"><?php echo s((string) ($document['mime_type'] ?? 'Documento')); ?><?php if ($documentSize > 0): ?> · <?php echo s(number_format($documentSize / 1048576, $documentSize >= 1048576 ? 1 : 2, ',', '.')); ?> MB<?php endif; ?></p></div><button type="button" @click="window.coreOpenMediaPicker && window.coreOpenMediaPicker({ entityType: 'contract', entityId: <?php echo $id; ?>, lockContext: true, targetLabel: 'Archivos del contrato #<?php echo $id; ?>' })" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> shrink-0">Gestionar</button></article>
      <?php endforeach; ?>
      <?php if (!$documents): ?><div class="md:col-span-2 rounded-lg border border-dashed border-secondary/20 bg-neutral/20 px-5 py-8 text-center"><p class="font-display font-bold text-primary">La carpeta todavía está vacía</p><p class="mt-1 text-sm text-secondary">Abre los archivos para añadir mandatos, facturas, contratos firmados o documentación de soporte.</p></div><?php endif; ?>
    </div>
  </section>

  <section x-show="tab === 'actividad'" x-cloak class="rounded-xl border border-secondary/10 bg-surface p-5"><div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[10px] text-secondary">Cronología</p><h3 class="font-display font-bold text-primary">Actividad del expediente</h3></div><span class="label-mono text-[10px] text-secondary"><?php echo count($events); ?> eventos</span></div><?php if ($notificationDeliveries): ?><div class="mt-5 rounded-lg border border-secondary/10 bg-neutral/20 p-4"><div class="flex items-center justify-between gap-3"><div><p class="label-mono text-[9px] text-secondary">Entregas de alertas</p><p class="mt-1 text-xs text-secondary">Campana y correo aceptado/fallido por el núcleo.</p></div><span class="label-mono text-[9px] text-secondary"><?php echo count($notificationDeliveries); ?> últimas</span></div><div class="mt-3 space-y-2"><?php foreach ($notificationDeliveries as $delivery): ?><div class="flex flex-col gap-2 rounded-md border border-secondary/10 bg-surface px-3 py-2 md:flex-row md:items-center md:justify-between"><div class="min-w-0"><p class="truncate text-xs font-semibold text-primary"><?php echo s((string) ($delivery['message'] ?? 'Notificación')); ?></p><p class="mt-1 label-mono text-[8px] text-secondary"><?php echo s(energia_format_datetime((string) ($delivery['created_at'] ?? ''))); ?></p></div><div class="flex flex-wrap gap-1 label-mono text-[8px]"><?php if ((int) ($delivery['bell_count'] ?? 0) > 0): ?><span class="<?php echo s(ui_badge_classes('info', 'soft', 'xs')); ?>">CAMPANA <?php echo (int) $delivery['bell_count']; ?></span><?php endif; ?><?php if ((int) ($delivery['email_accepted'] ?? 0) > 0): ?><span class="<?php echo s(ui_badge_classes('success', 'soft', 'xs')); ?>">EMAIL <?php echo (int) $delivery['email_accepted']; ?></span><?php endif; ?><?php if ((int) ($delivery['email_pending'] ?? 0) > 0): ?><span class="<?php echo s(ui_badge_classes('warning', 'soft', 'xs')); ?>">ENVIANDO <?php echo (int) $delivery['email_pending']; ?></span><?php endif; ?><?php if ((int) ($delivery['email_failed'] ?? 0) > 0): ?><span class="<?php echo s(ui_badge_classes('danger', 'soft', 'xs')); ?>">FALLÓ <?php echo (int) $delivery['email_failed']; ?></span><?php endif; ?></div></div><?php endforeach; ?></div></div><?php endif; ?><div class="mt-5 space-y-4 border-l-2 border-secondary/10 pl-5"><?php foreach ($events as $event): $tone = energia_event_type_tone((string) ($event['tipo'] ?? '')); $eventTone = match ($tone) { 'emerald' => 'success', 'rose' => 'danger', 'amber' => 'warning', 'violet' => 'special', default => 'info' }; $actorUserId = (int) ($event['actor_user_id'] ?? 0); ?><article class="relative"><span data-ds-tone="<?php echo s($eventTone); ?>" class="absolute -left-[1.85rem] top-1 w-3 h-3 rounded-full"></span><div class="flex flex-col md:flex-row md:justify-between gap-2"><div><p class="font-semibold text-sm text-primary"><?php echo s(energia_event_type_label((string) ($event['tipo'] ?? ''))); ?></p><p class="mt-1 text-xs text-secondary"><?php echo s((string) ($event['detalle'] ?? '')); ?></p><?php if (trim((string) ($event['actor_name'] ?? '')) !== ''): ?><p class="mt-1 label-mono text-[9px] text-secondary">Por <?php if ($actorUserId > 0): ?><button type="button" hx-get="router.php?view=usuarios&focus_id=<?php echo $actorUserId; ?>" hx-target="#main-content" class="hover:text-tertiary hover:underline" title="Abrir perfil de usuario"><span tabindex="0" data-core-hover-card="1" data-hover-entity-type="user" data-hover-entity-id="<?php echo $actorUserId; ?>"><?php echo s((string) $event['actor_name']); ?></span></button><?php else: ?><?php echo s((string) $event['actor_name']); ?><?php endif; ?></p><?php endif; ?></div><p class="label-mono text-[9px] text-secondary shrink-0"><?php echo s(energia_format_datetime((string) ($event['created_at'] ?? ''))); ?></p></div></article><?php endforeach; ?><?php if (!$events): ?><p class="text-sm text-secondary">No hay actividad registrada todavía.</p><?php endif; ?></div></section>

  <?php if ($canEditState): ?>
  <div id="energia-status-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-status-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
    <form hx-post="router.php?view=energia_contratos&action=update_contract_status" hx-target="#main-content" x-data='{statusKey: <?php echo json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, statusPolicies: <?php echo $statusTransitionPoliciesJson; ?>}' class="core-pines-modal__form">
      <input type="hidden" name="id" value="<?php echo $id; ?>"><input type="hidden" name="source" value="ficha_contrato">
      <header class="core-pines-modal__header"><div><p class="<?php echo s(ui_badge_classes('warning', 'soft', 'xs')); ?>">Expediente contractual</p><h3 id="energia-status-title" class="text-xl font-display font-bold text-primary">Cambiar estado</h3><p class="mt-1 text-xs text-secondary">La política del estado indica los datos necesarios y el cambio queda en la cronología.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header>
      <div class="core-pines-modal__body grid grid-cols-1 gap-4">
        <label><span class="label-mono text-[9px] text-secondary">Estado</span><select name="status" x-model="statusKey" data-core-select class="<?php echo s(ui_field_classes('select', 'md', 'block')); ?> mt-1"><?php foreach ($statusCatalog as $statusKey => $statusDefinition): if ((int) ($statusDefinition['activo'] ?? 1) !== 1) continue; ?><option value="<?php echo s($statusKey); ?>"><?php echo s((string) ($statusDefinition['nombre'] ?? $statusKey)); ?></option><?php endforeach; ?></select></label>
        <label x-show="statusPolicies[statusKey] && statusPolicies[statusKey].requires_operational_date" x-cloak><span class="label-mono text-[9px] text-secondary" x-text="statusPolicies[statusKey] && statusPolicies[statusKey].date_field === 'fecha_activacion' ? 'Fecha de activación *' : 'Fecha de baja / cancelación *'"></span><input type="date" name="status_date" :required="statusPolicies[statusKey] && statusPolicies[statusKey].requires_operational_date" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?> mt-1"></label>
        <label x-show="statusPolicies[statusKey] && statusPolicies[statusKey].requires_motive" x-cloak><span class="label-mono text-[9px] text-secondary">Motivo operativo *</span><input name="incident_motive" :required="statusPolicies[statusKey] && statusPolicies[statusKey].requires_motive" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?> mt-1" placeholder="Qué impide continuar o por qué se rechaza"></label>
        <label x-show="statusPolicies[statusKey] && statusPolicies[statusKey].transition_kind === 'incident'" x-cloak><span class="label-mono text-[9px] text-secondary">Prioridad</span><select name="incident_priority" data-core-select class="<?php echo s(ui_field_classes('select', 'md', 'block')); ?> mt-1"><option value="baja">Baja</option><option value="media" selected>Media</option><option value="alta">Alta</option><option value="critica">Crítica</option></select></label>
        <label x-show="statusPolicies[statusKey] && statusPolicies[statusKey].transition_kind === 'incident'" x-cloak><span class="label-mono text-[9px] text-secondary">Notas de seguimiento</span><textarea name="incident_notes" rows="3" class="<?php echo s(ui_field_classes('textarea', 'md', 'block')); ?> mt-1"></textarea></label>
      </div>
      <div class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</button><button class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Guardar estado</button></div>
    </form>
    </section></div>
  </div>
  <div id="energia-incident-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings"><div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-incident-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><form hx-post="router.php?view=energia_contratos&action=save_contract_incident" hx-target="#main-content" data-core-select-engine="native" class="core-pines-modal__form"><input type="hidden" name="contract_id" value="<?php echo $id; ?>"><input type="hidden" name="operation" value="open"><header class="core-pines-modal__header"><div><p data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="badge" class="<?php echo s(ui_badge_classes('danger', 'soft', 'xs')); ?>">Expediente contractual</p><h3 id="energia-incident-title" class="text-xl font-display font-bold text-primary"><?php echo $activeIncident ? 'Actualizar incidencia' : 'Abrir incidencia'; ?></h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header><div class="core-pines-modal__body grid grid-cols-1 gap-4"><label><span class="label-mono text-[9px] text-secondary">Motivo *</span><input name="motivo" required value="<?php echo s((string) ($activeIncident['motivo'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Prioridad</span><select name="prioridad" data-core-select class="<?php echo s(ui_field_classes('select', 'md', 'block')); ?> mt-1"><?php foreach (['baja' => 'Baja', 'media' => 'Media', 'alta' => 'Alta', 'critica' => 'Crítica'] as $priorityKey => $priorityLabel): ?><option value="<?php echo $priorityKey; ?>" <?php echo (string) ($activeIncident['prioridad'] ?? 'media') === $priorityKey ? 'selected' : ''; ?>><?php echo $priorityLabel; ?></option><?php endforeach; ?></select></label><label><span class="label-mono text-[9px] text-secondary">Notas operativas</span><textarea name="notas" rows="4" class="<?php echo s(ui_field_classes('textarea', 'md', 'block')); ?> mt-1"><?php echo s((string) ($activeIncident['notas'] ?? '')); ?></textarea></label></div><div class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</button><button class="<?php echo s(ui_button_classes('danger', 'md')); ?>"><?php echo $activeIncident ? 'Guardar incidencia' : 'Abrir incidencia'; ?></button></div></form></section></div></div>
  <?php if ($activeIncident): ?><div id="energia-incident-resolve-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings"><div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-incident-resolve-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><form hx-post="router.php?view=energia_contratos&action=save_contract_incident" hx-target="#main-content" data-core-select-engine="native" x-data='{resolveStatusKey: "pendiente_comprobacion", statusPolicies: <?php echo $statusTransitionPoliciesJson; ?>}' class="core-pines-modal__form"><input type="hidden" name="contract_id" value="<?php echo $id; ?>"><input type="hidden" name="incident_id" value="<?php echo (int) ($activeIncident['id'] ?? 0); ?>"><input type="hidden" name="operation" value="resolve"><header class="core-pines-modal__header"><div><p class="<?php echo s(ui_badge_classes('success', 'soft', 'xs')); ?>">Incidencia abierta</p><h3 id="energia-incident-resolve-title" class="text-xl font-display font-bold text-primary">Resolver y continuar</h3></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header><div class="core-pines-modal__body"><p class="rounded-md border border-secondary/10 bg-neutral/25 px-3 py-2 text-sm text-primary"><?php echo s((string) ($activeIncident['motivo'] ?? '')); ?></p><div class="mt-4 grid grid-cols-1 gap-4"><label><span class="label-mono text-[9px] text-secondary">Estado de salida *</span><select name="next_status" x-model="resolveStatusKey" data-core-select class="<?php echo s(ui_field_classes('select', 'md', 'block')); ?> mt-1"><?php foreach ($statusCatalog as $statusKey => $statusDefinition): if ((string) ($statusDefinition['transition_kind'] ?? 'normal') === 'incident' || (int) ($statusDefinition['activo'] ?? 1) !== 1) continue; ?><option value="<?php echo s($statusKey); ?>" <?php echo $statusKey === 'pendiente_comprobacion' ? 'selected' : ''; ?>><?php echo s((string) ($statusDefinition['nombre'] ?? $statusKey)); ?></option><?php endforeach; ?></select></label><label x-show="statusPolicies[resolveStatusKey] && statusPolicies[resolveStatusKey].requires_operational_date" x-cloak><span class="label-mono text-[9px] text-secondary" x-text="statusPolicies[resolveStatusKey] && statusPolicies[resolveStatusKey].date_field === 'fecha_activacion' ? 'Fecha de activación *' : 'Fecha de baja / cancelación *'"></span><input type="date" name="status_date" :required="statusPolicies[resolveStatusKey] && statusPolicies[resolveStatusKey].requires_operational_date" class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Resolución / seguimiento</span><textarea name="resolution_notes" rows="4" class="<?php echo s(ui_field_classes('textarea', 'md', 'block')); ?> mt-1" placeholder="Qué se ha hecho y qué debe suceder después."></textarea></label></div></div><div class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</button><button class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Resolver incidencia</button></div></form></section></div></div><?php endif; ?>
  <?php endif; ?>
  <?php if ($canEdit && energia_table_exists($pdo, 'mod_energia_etiquetas')): ?><div id="energia-tags-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings"><div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="energia-tags-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog"><form hx-post="router.php?view=energia_contratos&action=save_contract_tags" hx-target="#main-content" class="core-pines-modal__form"><input type="hidden" name="contract_id" value="<?php echo $id; ?>"><header class="core-pines-modal__header"><div><p class="<?php echo s(ui_badge_classes('special', 'soft', 'xs')); ?>">Expediente contractual</p><h3 id="energia-tags-title" class="text-xl font-display font-bold text-primary">Etiquetas del contrato</h3><p class="mt-1 text-xs text-secondary">Clasifica el expediente para encontrarlo y operarlo más rápido.</p></div><button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close" aria-label="Cerrar">×</button></header><div class="core-pines-modal__body"><label class="block"><span class="label-mono text-[9px] text-secondary">Etiquetas</span><input id="energia-contract-tags-input-<?php echo $id; ?>" name="tags" value="<?php echo s(implode(', ', array_column($contractTags, 'nombre'))); ?>" placeholder="Añadir etiquetas..." class="<?php echo s(ui_field_classes('text', 'md', 'block')); ?> mt-1"></label></div><div class="core-pines-modal__footer"><button type="button" data-core-pines-modal-close="1" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</button><button class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Guardar etiquetas</button></div></form></section></div></div><?php endif; ?>
  <script data-fragment-script="energia-contract-detail-modal-init-<?php echo $id; ?>">
  (() => {
    const root = document.getElementById('energia-contract-detail-root');
    if (!root || root.dataset.modalBound === '1') return;
    root.dataset.modalBound = '1';
    const initTags = () => {
      const input = document.getElementById('energia-contract-tags-input-<?php echo $id; ?>');
      if (!input || input.dataset.tagifyInit === '1' || typeof window.CoreTagify !== 'function') return;
      input.dataset.tagifyInit = '1';
      new window.CoreTagify(input, {
        whitelist: <?php echo json_encode(array_values($tagOptions), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
        enforceWhitelist: false,
        dropdown: { enabled: 0, maxItems: 20 },
        originalInputValueFormat: (values) => values.map((value) => value.value).join(', '),
      });
    };
    root.addEventListener('click', (event) => {
      const trigger = event.target.closest('[data-energia-modal-open]');
      if (!trigger || !root.contains(trigger)) return;
      const modal = document.getElementById(trigger.dataset.energiaModalOpen || '');
      if (!modal || !window.CorePines) return;
      if (modal.id === 'energia-tags-modal') initTags();
      if (window.CoreSelect) window.CoreSelect.mount(modal);
      window.CorePines.openModal(modal, { initialFocus: trigger.dataset.energiaModalFocus || '[data-core-pines-modal-close]' });
    });
  })();
  </script>
</div>
<?php include __DIR__ . '/../../../views/partials/media_picker_modal.php'; ?>
<script>
(() => {
  const mapNode = document.querySelector('[data-energia-contract-map="1"]');
  if (!mapNode || mapNode.dataset.mapReady === '1') return;
  const loadGeo = async () => {
    try { if (window.CRMAssetLoader?.load) await window.CRMAssetLoader.load('geo'); } catch (_error) { return false; }
    for (let attempt = 0; attempt < 25; attempt += 1) {
      if (window.L && typeof window.L.map === 'function') return true;
      await new Promise((resolve) => window.setTimeout(resolve, 120));
    }
    return false;
  };
  const render = async () => {
    if (mapNode.dataset.mapReady === '1' || !(await loadGeo())) return;
    if (mapNode.clientWidth < 60 || mapNode.clientHeight < 60) { window.setTimeout(render, 160); return; }
    const lat = Number(mapNode.dataset.latitude || ''); const lon = Number(mapNode.dataset.longitude || '');
    if (!Number.isFinite(lat) || !Number.isFinite(lon)) return;
    const map = L.map(mapNode, { scrollWheelZoom: false }).setView([lat, lon], 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    L.marker([lat, lon]).addTo(map).bindPopup(String(mapNode.dataset.label || 'Suministro'));
    mapNode.dataset.mapReady = '1';
    [100, 350].forEach((delay) => window.setTimeout(() => map.invalidateSize(), delay));
  };
  document.querySelectorAll('[data-energia-contract-tab="tecnico"]').forEach((button) => button.addEventListener('click', () => window.setTimeout(render, 60)));
})();
</script>
