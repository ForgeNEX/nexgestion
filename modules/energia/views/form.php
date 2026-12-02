<?php
require_once __DIR__ . '/../actions/_common.php';
require_once __DIR__ . '/../../../src/CustomFields/CustomFieldService.php';
if (!energia_db_has_tables($pdo)) { echo '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Instala el modulo Energia desde Modulos para usar este formulario.</p></div>'; return; }
$groupId = isset($current_group_id) ? (int) $current_group_id : null;
$can = static function (string $perm) use ($gestor_modulos, $groupId): bool { return isset($gestor_modulos) && $gestor_modulos->tienePermiso('energia', $perm, $groupId); };
$canSeeSensitive = $can('energia_contratos.ver_datos_sensibles');
$canSeeMoney = $can('energia_contratos.ver_comisiones');
$canEditState = $can('energia_contratos.editar_estado');
$canAssignGerencia = $can('energia_contratos.reasignar_gerencia');
$canDelete = $can('energia_contratos.eliminar');
$canCreateContract = $can('energia_contratos.crear');
$canEditContract = $can('energia_contratos.editar');
$serviceKeys = energia_service_keys();
$serviceLabels = energia_service_labels();
// La alta reproduce los tipos que existen en Iberlux. «Móvil» permanece
// soportado por el módulo para expedientes históricos, pero no forma parte de
// este flujo de contratos.
$contractServiceKeys = array_values(array_intersect(['electricidad', 'gas', 'fibra', 'caes', 'mixto', 'alarmas'], $serviceKeys));
$id = (int) ($_GET['id'] ?? 0);
$renewFromId = $id > 0 ? 0 : (int) ($_GET['renew_from'] ?? 0);
$renewSource = null;
$prefillClientId = $id > 0 ? 0 : (int) ($_GET['client_id'] ?? 0);
$loadError = null;
$supportsArchivedContracts = energia_table_has_column($pdo, 'mod_energia_contratos', 'deleted_at');
$supportsBlockedContracts = energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado');
$isArchived = false;
$contract = ['id'=>0,'client_id'=>null,'contrato_ref'=>energia_new_ref(),'referencia_externa'=>'','referencia_comercializadora'=>'','cliente_nombre'=>'','cliente_doc'=>'','cups'=>'','cups_gas'=>'','potencia'=>'','potencia_gas'=>'','tarifa'=>'','tarifa_gas'=>'','servicio'=>'electricidad','estado'=>'borrador','comercializadora_id'=>'','comercializadora_gas_id'=>'','gerencia_id'=>'','comision_estimada'=>'0.00','bonus_estimado'=>'0.00','comision_pagada_comercializadora'=>0,'fecha_alta'=>date('Y-m-d'),'fecha_activacion'=>'','fecha_baja'=>'','fecha_cancelacion'=>'','fecha_pago_comercializadora'=>'','datos_json'=>null];
if ($id > 0) {
    $accessScope = energia_contract_access_scope($pdo, (int) ($current_user_id ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0), $groupId, 'c', 'energia_form_access');
    $formWhere = array_merge(['c.id = :energia_form_contract_id'], (array) ($accessScope['where'] ?? []));
    $formParams = array_merge([':energia_form_contract_id' => $id], (array) ($accessScope['params'] ?? []));
    $stmt = $pdo->prepare('SELECT c.* FROM mod_energia_contratos c WHERE ' . implode(' AND ', $formWhere) . ' LIMIT 1');
    $stmt->execute($formParams);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $contract = array_merge($contract, $row);
        $isArchived = $supportsArchivedContracts && trim((string) ($row['deleted_at'] ?? '')) !== '';
    } else {
        $loadError = 'Contrato no encontrado o fuera de tu alcance.';
    }
}
$renewSourceBanner = '';
if ($id <= 0 && $renewFromId > 0) {
    $renewAccessScope = energia_contract_access_scope($pdo, (int) ($current_user_id ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0), $groupId, 'c', 'energia_renew_form_access');
    $renewWhere = array_merge(['c.id = :energia_renew_contract_id', energia_contract_active_where($pdo, 'c')], (array) ($renewAccessScope['where'] ?? []));
    $renewParams = array_merge([':energia_renew_contract_id' => $renewFromId], (array) ($renewAccessScope['params'] ?? []));
    $renewStmt = $pdo->prepare('SELECT c.* FROM mod_energia_contratos c WHERE ' . implode(' AND ', $renewWhere) . ' LIMIT 1');
    $renewStmt->execute($renewParams);
    $renewSource = $renewStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (is_array($renewSource)) {
        $renewDatos = json_decode((string) ($renewSource['datos_json'] ?? ''), true);
        $renewDatos = is_array($renewDatos) ? $renewDatos : [];
        unset($renewDatos['documentos']);
        $renewSourceBanner = trim((string) ($renewSource['contrato_ref'] ?? ''));
        $renewNotas = trim((string) ($renewDatos['notas'] ?? ''));
        $renewDatos['notas'] = trim(($renewNotas !== '' ? $renewNotas . "\n\n" : '') . 'Renovacion de ' . ($renewSourceBanner !== '' ? $renewSourceBanner : ('contrato #' . $renewFromId)));
        $contract = array_merge($contract, [
            'client_id' => $renewSource['client_id'] ?? null,
            'contrato_ref' => energia_new_ref(),
            'referencia_externa' => '',
            'referencia_comercializadora' => '',
            'cliente_nombre' => $renewSource['cliente_nombre'] ?? '',
            'cliente_doc' => $renewSource['cliente_doc'] ?? '',
            'cups' => $renewSource['cups'] ?? '',
            'cups_gas' => $renewSource['cups_gas'] ?? '',
            'potencia' => $renewSource['potencia'] ?? '',
            'potencia_gas' => $renewSource['potencia_gas'] ?? '',
            'tarifa' => $renewSource['tarifa'] ?? '',
            'tarifa_gas' => $renewSource['tarifa_gas'] ?? '',
            'servicio' => $renewSource['servicio'] ?? 'electricidad',
            'estado' => 'borrador',
            'comercializadora_id' => $renewSource['comercializadora_id'] ?? '',
            'comercializadora_gas_id' => $renewSource['comercializadora_gas_id'] ?? '',
            'gerencia_id' => $renewSource['gerencia_id'] ?? '',
            'owner_user_id' => $renewSource['owner_user_id'] ?? null,
            'comision_estimada' => $renewSource['comision_estimada'] ?? '0.00',
            'bonus_estimado' => $renewSource['bonus_estimado'] ?? '0.00',
            'comision_pagada_comercializadora' => 0,
            'fecha_alta' => date('Y-m-d'),
            'fecha_activacion' => '',
            'fecha_baja' => '',
            'fecha_cancelacion' => '',
            'fecha_pago_comercializadora' => '',
            'datos_json' => json_encode($renewDatos, JSON_UNESCAPED_UNICODE),
        ]);
        if ($prefillClientId <= 0) {
            $prefillClientId = (int) ($renewSource['client_id'] ?? 0);
        }
    } else {
        $renewSourceBanner = 'No se encontró el contrato origen solicitado para renovar.';
    }
}
$isEditableContract = $loadError === null;
$effectiveId = $isEditableContract ? $id : 0;
$canSaveContract = $effectiveId > 0 ? $canEditContract : $canCreateContract;
$contractAction = $effectiveId > 0 ? 'save_contract' : 'create_contract';
$datos=[]; if (!empty($contract['datos_json'])) { $tmp=json_decode((string)$contract['datos_json'],true); if(is_array($tmp)){$datos=$tmp;} }
foreach (['tipo_suministro', 'tipo_suministro_gas', 'num_contrato_fibra', 'referencia_alarma', 'direccion_gas', 'segunda_direccion_gas', 'codigo_postal_gas', 'ciudad_gas', 'provincia_gas', 'sevilla_energia', 'retrocomision_dias', 'retrocomision_dias_gas', 'urgente_at', 'fecha_real_entrada', 'fecha_ultima_entrada_valida'] as $legacyField) {
    if (array_key_exists($legacyField, $contract) && $contract[$legacyField] !== null && $contract[$legacyField] !== '') { $datos[$legacyField] = $contract[$legacyField]; }
}
$carrierRetroColumn = energia_table_has_column($pdo, 'mod_energia_comercializadoras', 'retro_comision_dias');
$comer = $pdo->query('SELECT id,nombre,servicio' . ($carrierRetroColumn ? ',retro_comision_dias' : '') . ' FROM mod_energia_comercializadoras WHERE activa=1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC);
$carrierScopeByGerencia = [];
if (energia_table_exists($pdo, 'mod_energia_gerencia_comercializadoras')) {
    try {
        $scopeRows = $pdo->query('SELECT gerencia_id, comercializadora_id FROM mod_energia_gerencia_comercializadoras ORDER BY gerencia_id, comercializadora_id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($scopeRows as $scopeRow) {
            $scopeGerenciaId = (int) ($scopeRow['gerencia_id'] ?? 0);
            $scopeCarrierId = (int) ($scopeRow['comercializadora_id'] ?? 0);
            if ($scopeGerenciaId > 0 && $scopeCarrierId > 0) {
                $carrierScopeByGerencia[$scopeGerenciaId][] = $scopeCarrierId;
            }
        }
    } catch (Throwable $e) {
        $carrierScopeByGerencia = [];
    }
}
$supportsTariffCatalog = energia_table_exists($pdo, 'mod_energia_tarifas') && energia_table_has_column($pdo, 'mod_energia_contratos', 'tarifa_id');
$tarifasCatalogo = [];
if ($supportsTariffCatalog) {
    $tarifasCatalogo = $pdo->query('SELECT id, comercializadora_id, nombre, tipo_suministro, codigo_tarifa, activa FROM mod_energia_tarifas WHERE activa = 1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
$commissionCatalogAvailable = energia_table_exists($pdo, 'mod_energia_comisiones_config');
$commissionCatalogCount = 0;
if ($commissionCatalogAvailable) {
    try {
        $commissionCatalogCount = (int) $pdo->query('SELECT COUNT(*) FROM mod_energia_comisiones_config WHERE activa = 1')->fetchColumn();
    } catch (Throwable $e) {
        $commissionCatalogCount = 0;
    }
}
$ger = $pdo->query('SELECT id,nombre FROM mod_energia_gerencias WHERE activa=1 ORDER BY nombre ASC')->fetchAll(PDO::FETCH_ASSOC);
$assignedOwnerId = (int) ($contract['owner_user_id'] ?? 0);
if ($assignedOwnerId <= 0) {
    $assignedOwnerId = (int) ($current_user_id ?? $_SESSION['user_id'] ?? 0);
}
$ownerOptions = [];
$ownerOptionsByGerencia = [];
if ($canAssignGerencia) {
    try {
        $ownerGerenciaId = (int) ($contract['gerencia_id'] ?? 0);
        if ($ownerGerenciaId > 0) {
            $hasDirectorColumn = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
            $ownerSql = 'SELECT DISTINCT u.id, u.name FROM users u LEFT JOIN mod_energia_gerencia_miembros gm ON gm.user_id = u.id AND gm.gerencia_id = :gerencia_id LEFT JOIN mod_energia_gerencias g ON g.id = :gerencia_id_join WHERE gm.user_id IS NOT NULL OR g.manager_user_id = u.id' . ($hasDirectorColumn ? ' OR g.director_user_id = u.id' : '') . ' OR u.id = :current_owner_id ORDER BY u.name ASC LIMIT 500';
            $ownerStmt = $pdo->prepare($ownerSql);
            $ownerStmt->execute([':gerencia_id' => $ownerGerenciaId, ':gerencia_id_join' => $ownerGerenciaId, ':current_owner_id' => $assignedOwnerId]);
            $ownerOptions = $ownerStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } else {
            $ownerOptions = $pdo->query('SELECT id, name FROM users ORDER BY name ASC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (Throwable $e) {
        $ownerOptions = [];
    }
    try {
        $ownerScopeSql = [
            'SELECT g.id AS gerencia_id, u.id, u.name FROM mod_energia_gerencias g INNER JOIN users u ON u.id = g.manager_user_id WHERE g.activa = 1 AND g.manager_user_id IS NOT NULL',
            'SELECT gm.gerencia_id, u.id, u.name FROM mod_energia_gerencia_miembros gm INNER JOIN mod_energia_gerencias g ON g.id = gm.gerencia_id INNER JOIN users u ON u.id = gm.user_id WHERE g.activa = 1',
        ];
        if (energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id')) {
            $ownerScopeSql[] = 'SELECT g.id AS gerencia_id, u.id, u.name FROM mod_energia_gerencias g INNER JOIN users u ON u.id = g.director_user_id WHERE g.activa = 1 AND g.director_user_id IS NOT NULL';
        }
        $ownerScopeRows = $pdo->query(implode(' UNION ', $ownerScopeSql) . ' ORDER BY gerencia_id ASC, name ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($ownerScopeRows as $ownerScopeRow) {
            $scopeGerenciaId = (int) ($ownerScopeRow['gerencia_id'] ?? 0);
            $scopeOwnerId = (int) ($ownerScopeRow['id'] ?? 0);
            if ($scopeGerenciaId > 0 && $scopeOwnerId > 0) {
                $ownerOptionsByGerencia[$scopeGerenciaId][] = ['id' => $scopeOwnerId, 'name' => (string) ($ownerScopeRow['name'] ?? ('Usuario #' . $scopeOwnerId))];
            }
        }
    } catch (Throwable $e) {
        $ownerOptionsByGerencia = [];
    }
}
$estados = array_values(array_filter(energia_estados($pdo), static fn(array $e): bool => (int) ($e['activo'] ?? 1) === 1));
$currentEstadoActivo = in_array((string) ($contract['estado'] ?? ''), array_map(static fn(array $estado): string => (string) ($estado['clave'] ?? ''), $estados), true);
$addressCountryCodes = energia_address_country_codes($pdo);
$serviceFieldsConfig = energia_service_fields_config($pdo);
$clients = [];
$clientTypeExpression = energia_table_has_column($pdo, 'clients', 'client_type') ? 'client_type' : "'persona' AS client_type";
try {
    $clients = $pdo->query('SELECT id, name, dni AS documento, document_type, nationality, iban, phone, email, ' . $clientTypeExpression . ' FROM clients ORDER BY name ASC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    try {
        $clients = $pdo->query('SELECT id, name, dni AS documento, phone, email, ' . $clientTypeExpression . ' FROM clients ORDER BY name ASC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e2) {
        $clients = $pdo->query('SELECT id, name, ' . $clientTypeExpression . ' FROM clients ORDER BY name ASC LIMIT 500')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
$clientCustomValues = [];
try {
    $clientCustomValues = \App\CustomFields\CustomFieldService::getValuesMapForEntityIds($pdo, 'client', array_column($clients, 'id'));
} catch (Throwable $e) {
    $clientCustomValues = [];
}
foreach ($clients as &$client) {
    $clientId = (int) ($client['id'] ?? 0);
    $client['iban_cliente'] = trim((string) ($client['iban'] ?? ($clientCustomValues[$clientId]['iban_cliente'] ?? '')));
}
unset($client);
$representativeOptions = array_values(array_filter($clients, static fn(array $client): bool => strtolower(trim((string) ($client['client_type'] ?? 'persona'))) !== 'empresa'));
if ($prefillClientId > 0 && (int) ($contract['client_id'] ?? 0) <= 0) {
    foreach ($clients as $candidate) {
        if ((int) ($candidate['id'] ?? 0) !== $prefillClientId) {
            continue;
        }
        $contract['client_id'] = $prefillClientId;
        $contract['cliente_nombre'] = trim((string) ($candidate['name'] ?? ''));
        if (trim((string) $contract['cliente_doc']) === '') {
            $contract['cliente_doc'] = trim((string) ($candidate['documento'] ?? ''));
        }
        break;
    }
}
$yn = static function(array $a, string $k, string $d='no'): string { $v=strtolower((string)($a[$k]??$d)); return in_array($v,['si','no'],true)?$v:$d; };
$clientsJson = json_encode($clients, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$serviceFieldsJson = json_encode($serviceFieldsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$carrierCatalogJson = json_encode($comer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$carrierScopeByGerenciaJson = json_encode($carrierScopeByGerencia, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$ownerOptionsByGerenciaJson = json_encode($ownerOptionsByGerencia, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$storedServiceFields = isset($datos['service_fields']) && is_array($datos['service_fields']) ? $datos['service_fields'] : [];
$events = $effectiveId > 0 ? energia_contract_events($pdo, $effectiveId, 14) : [];
$recoveries = $effectiveId > 0 ? energia_contract_recoveries($pdo, $effectiveId, 8) : [];
$contractDocuments = $effectiveId > 0 ? energia_contract_documents($pdo, $effectiveId, $datos, 20) : [];
$renewalLinks = $effectiveId > 0 ? energia_contract_renewal_links($pdo, $effectiveId) : ['supported' => false, 'parent' => null, 'children' => []];
$purgeGuard = $effectiveId > 0 && $isArchived ? energia_contract_purge_guard($pdo, $effectiveId) : ['allowed' => false, 'reason' => ''];
$linkedClientId = (int) ($contract['client_id'] ?? 0);
$assignedOwnerLabel = 'Sin asignar';
if ($assignedOwnerId > 0) {
    try {
        $ownerStmt = $pdo->prepare('SELECT name FROM users WHERE id = ? LIMIT 1');
        $ownerStmt->execute([$assignedOwnerId]);
        $assignedOwnerLabel = trim((string) $ownerStmt->fetchColumn()) ?: ('Usuario #' . $assignedOwnerId);
    } catch (Throwable $e) {
        $assignedOwnerLabel = 'Usuario #' . $assignedOwnerId;
    }
}
?>
<style>
  /* Flujo de alta: fases densas y legibles dentro del tema v2. */
  #energia-contract-form.energia-contract-flow { background: transparent; border: 0; padding: 0; gap: 1rem; }
  #energia-contract-form .energia-form-phase { grid-column: 1 / -1; overflow: hidden; border: 1px solid color-mix(in srgb, var(--color-secondary) 12%, transparent); border-radius: 1rem; background: var(--color-surface); box-shadow: 0 12px 28px -28px rgba(15, 23, 42, .45); }
  #energia-contract-form .energia-form-phase:has(.core-select-pines.is-open) { position: relative; z-index: 20; overflow: visible; }
  #energia-contract-form .energia-form-phase-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding: .9rem 1rem; border-bottom: 1px solid color-mix(in srgb, var(--color-secondary) 10%, transparent); background: color-mix(in srgb, var(--color-neutral) 55%, transparent); }
  #energia-contract-form .energia-form-phase-header > div > p:first-child { font-size: 1rem; }
  #energia-contract-form .energia-form-phase-header [class*="mt-2"], #energia-contract-form .energia-form-phase-header.mt-2 { margin-top: 0; }
  #energia-contract-form .energia-form-phase-body { display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); gap: .85rem; padding: 1rem; }
  #energia-contract-form .energia-form-phase[data-energia-phase="sistema"] .energia-form-phase-header { border-left: 3px solid #3b82f6; }
  #energia-contract-form .energia-form-phase[data-energia-phase="suministro"] .energia-form-phase-header { border-left: 3px solid #d97706; }
  #energia-contract-form .energia-form-phase[data-energia-phase="titular"] .energia-form-phase-header { border-left: 3px solid #10b981; }
  #energia-contract-form .energia-form-phase[data-energia-phase="control"] .energia-form-phase-header { border-left: 3px solid #8b5cf6; }
  #energia-contract-form .energia-form-phase[data-energia-phase="documentos"] .energia-form-phase-header { border-left: 3px solid #64748b; }
  #energia-contract-form .energia-form-phase-body > label, #energia-contract-form .energia-form-phase-body > div, #energia-contract-form .energia-form-phase-body > details { min-width: 0; }
  #energia-contract-form .energia-form-phase-body > label > span:first-child { letter-spacing: .055em; }
  #energia-contract-form .energia-form-phase-body input:not([type="checkbox"]), #energia-contract-form .energia-form-phase-body textarea { background: color-mix(in srgb, var(--color-neutral) 60%, var(--color-surface)); }
  @media (min-width: 768px) {
    #energia-contract-form .energia-form-phase-body { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    #energia-contract-form .energia-form-phase-body > .md\\:col-span-2 { grid-column: span 2 / span 2; }
    #energia-contract-form .energia-form-phase-body > .md\\:col-span-4 { grid-column: 1 / -1; }
  }
</style>
<div id="energia-contract-form-root" class="space-y-5" data-core-select-engine="native">
  <?php ob_start(); ?><div class="flex gap-2 flex-wrap justify-end"><?php if ($effectiveId > 0 && !$isArchived): ?><button type="button" data-core-floating-view data-core-floating-view-url="router.php?view=energia_calculadora&modal=1&contract_id=<?php echo $effectiveId; ?><?php echo $linkedClientId > 0 ? '&client_id=' . $linkedClientId : ''; ?>" data-core-floating-view-title="Energía · Calculadora" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Calculadora</button><?php endif; ?><?php if ($renewFromId > 0 && is_array($renewSource)): ?><button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) $renewFromId; ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Ver contrato origen</button><?php endif; ?><?php if ($effectiveId > 0 && !$isArchived && $linkedClientId <= 0 && $can('energia_contratos.editar')): ?><form hx-post="router.php?view=energia_contratos&action=sync_contract_client" hx-target="#main-content" class="inline"><input type="hidden" name="id" value="<?php echo (int) $effectiveId; ?>"><button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Vincular cliente</button></form><?php endif; ?><?php if ($linkedClientId > 0): ?><button hx-get="router.php?view=clientes&modo=detalle&id=<?php echo $linkedClientId; ?>&tab=vista_general" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Abrir cliente CRM</button><?php endif; ?><?php if ($effectiveId > 0 && $isArchived && $canDelete): ?><form hx-post="router.php?view=energia_contratos&action=restore_contract" hx-target="#main-content" class="inline"><input type="hidden" name="id" value="<?php echo (int) $effectiveId; ?>"><button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Restaurar</button></form><?php endif; ?><?php if ($effectiveId > 0 && $isArchived && $canDelete): ?><form hx-post="router.php?view=energia_contratos&action=purge_contract" hx-target="#main-content" <?php echo !empty($purgeGuard['allowed']) ? 'hx-confirm="¿Purgar permanentemente este contrato archivado? Esta acción no se puede deshacer."' : ''; ?> class="inline"><input type="hidden" name="id" value="<?php echo (int) $effectiveId; ?>"><button type="submit" class="<?php echo s(ui_button_classes('danger', 'sm')); ?> <?php echo empty($purgeGuard['allowed']) ? 'opacity-50 cursor-not-allowed' : ''; ?>" <?php echo empty($purgeGuard['allowed']) ? 'disabled title="' . s((string) ($purgeGuard['reason'] ?? 'No se puede purgar.')) . '"' : ''; ?>>Purgar</button></form><?php endif; ?><button hx-get="router.php?view=energia_contratos<?php echo $isArchived ? '&archived=1' : ''; ?>" hx-target="#main-content" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>">Volver</button></div><?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); $moduleHeroKey = 'energy'; $moduleHeroTitle = 'Energía · ' . ($effectiveId > 0 ? ($isArchived ? 'Contrato archivado' : 'Editar contrato') : ($renewFromId > 0 ? 'Renovar contrato' : 'Nuevo contrato')); $moduleHeroDescription = $effectiveId > 0 ? 'Edita la ficha contractual sin perder su relación con cliente, suministro y documentación.' : 'Completa el expediente por fases y valida los datos antes de guardarlo.'; include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
  <?php
  if ($loadError !== null) {
      echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">' . s($loadError) . '</p></div>';
      return;
  }
  ?>
  <?php if (!$isArchived && !$canSaveContract): ?><div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">No tienes permiso para <?php echo $effectiveId > 0 ? 'editar este contrato' : 'crear contratos'; ?>. El expediente se muestra en modo consulta.</p></div><?php endif; ?>
  <?php if ($renewFromId > 0 && is_array($renewSource)): ?><div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-emerald-700">Renovacion iniciada desde <?php echo s($renewSourceBanner !== '' ? $renewSourceBanner : ('Contrato #' . $renewFromId)); ?>. Se han precargado titular, suministro y condiciones comerciales base.</p></div><?php elseif ($renewFromId > 0 && $renewSourceBanner !== ''): ?><div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700"><?php echo s($renewSourceBanner); ?></p></div><?php endif; ?>
  <?php if ($isArchived): ?><div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Este contrato está archivado desde <?php echo s(energia_format_datetime((string) ($contract['deleted_at'] ?? ''))); ?>. El expediente queda en solo lectura hasta restaurarlo.</p></div><?php endif; ?>
  <?php if ($isArchived && empty($purgeGuard['allowed']) && trim((string) ($purgeGuard['reason'] ?? '')) !== ''): ?><div class="bg-sky-500/10 border border-sky-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-sky-700"><?php echo s((string) $purgeGuard['reason']); ?></p></div><?php endif; ?>
  <?php if ($effectiveId > 0 && !$isArchived && $linkedClientId <= 0): ?><div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3 flex items-center justify-between gap-3"><p class="label-mono text-[10px] text-amber-700">Este contrato todavía no está enlazado a ningún cliente CRM.</p><?php if ($can('energia_contratos.editar')): ?><form hx-post="router.php?view=energia_contratos&action=sync_contract_client" hx-target="#main-content" class="inline"><input type="hidden" name="id" value="<?php echo (int) $effectiveId; ?>"><button type="submit" class="px-3 py-1 rounded-md border border-amber-500/30 text-amber-700 label-mono text-[9px]">Vincular cliente</button></form><?php endif; ?></div><?php endif; ?>
  <?php if ($supportsBlockedContracts && (int) ($contract['bloqueado'] ?? 0) === 1): ?><div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700"><?php echo s(trim((string) ($contract['bloqueado_motivo'] ?? '')) !== '' ? (string) $contract['bloqueado_motivo'] : 'Contrato bloqueado por posible duplicado de suministro.'); ?></p></div><?php endif; ?>
  <form id="energia-contract-form" hx-post="router.php?view=energia_contratos&action=<?php echo s($contractAction); ?>" hx-target="#main-content" hx-encoding="multipart/form-data" enctype="multipart/form-data" novalidate class="energia-contract-flow bg-surface rounded-lg border border-secondary/10 p-5 grid grid-cols-1 md:grid-cols-4 gap-4">
    <input type="hidden" name="id" value="<?php echo (int)$contract['id']; ?>">
    <input type="hidden" name="contrato_ref" value="<?php echo s((string)$contract['contrato_ref']); ?>">
    <?php if ($renewFromId > 0): ?><input type="hidden" name="renew_from" value="<?php echo (int) $renewFromId; ?>"><?php endif; ?>
    <fieldset <?php echo ($isArchived || !$canSaveContract) ? 'disabled' : ''; ?> class="contents">

    <div id="energia-contract-errors" class="md:col-span-4 hidden bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3">
      <p class="label-mono text-[10px] text-red-700" id="energia-contract-errors-text">Corrige los campos obligatorios marcados en rojo.</p>
    </div>
    <?php if (!$isArchived && $canSaveContract): ?><div class="md:col-span-4 flex justify-end"><button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Guardar contrato</button></div><?php endif; ?>
    <nav class="md:col-span-4 sticky top-2 z-10 flex gap-1 overflow-x-auto rounded-lg border border-secondary/10 bg-surface/95 p-1 shadow-xs backdrop-blur" aria-label="Navegación del formulario">
      <?php foreach (['sistema' => '01 · Sistema', 'suministro' => '02 · Suministro', 'titular' => '03 · Titular', 'control' => '04 · Control', 'documentos' => '05 · Documentos'] as $formSection => $formSectionLabel): ?><button type="button" data-energia-form-section="<?php echo s($formSection); ?>" class="<?php echo s(ui_button_classes('ghost', 'sm')); ?>"><?php echo s($formSectionLabel); ?></button><?php endforeach; ?>
    </nav>

    <div id="energia-form-sistema" class="md:col-span-4 scroll-mt-20 rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3 flex flex-wrap items-center justify-between gap-2"><div><p class="font-display font-bold text-sm text-primary">01 · Información del sistema</p></div><p class="label-mono text-[10px] text-secondary">Ref. <?php echo s((string) $contract['contrato_ref']); ?></p></div>
    <label class="block md:col-span-2"><span class="label-mono text-[10px] text-secondary">Comercial asignado</span><?php if ($canAssignGerencia && $ownerOptions !== []): ?><select name="owner_user_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar comercial…" class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><?php foreach ($ownerOptions as $ownerOption): ?><option value="<?php echo (int) ($ownerOption['id'] ?? 0); ?>" <?php echo $assignedOwnerId === (int) ($ownerOption['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s((string) ($ownerOption['name'] ?? 'Usuario')); ?></option><?php endforeach; ?></select><span id="energia-owner-scope-notice" class="mt-1 block text-[10px] text-secondary">La asignación queda registrada en el expediente.</span><?php else: ?><input value="<?php echo s($assignedOwnerLabel); ?>" readonly class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"><input type="hidden" name="owner_user_id" value="<?php echo (int) $assignedOwnerId; ?>"><?php endif; ?></label>

    <div id="energia-form-suministro" class="md:col-span-4 scroll-mt-20 rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3 mt-2"><p class="font-display font-bold text-sm text-primary">02 · Suministro y condiciones</p><p class="label-mono text-[9px] text-secondary">Los campos se adaptan al tipo de contrato.</p></div>
    <input type="hidden" name="referencia_externa" value="<?php echo s((string) $contract['referencia_externa']); ?>">
    <input type="hidden" name="referencia_comercializadora" value="<?php echo s((string) $contract['referencia_comercializadora']); ?>">
    <label class="block"><span class="label-mono text-[10px] text-secondary">Tipo de contrato</span><select name="servicio" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><?php foreach ($contractServiceKeys as $serviceKey): ?><option value="<?php echo s($serviceKey); ?>" <?php echo (string) $contract['servicio'] === $serviceKey ? 'selected' : ''; ?>><?php echo s($serviceLabels[$serviceKey] ?? ucfirst($serviceKey)); ?></option><?php endforeach; ?></select></label>
    <label id="energia-tarifa-acceso-wrap" class="block"><span id="energia-tarifa-label" class="label-mono text-[10px] text-secondary">Tarifa (Luz)</span><select id="energia-tarifa-acceso" name="tarifa" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">Seleccionar tarifa</option><?php foreach (['2.0TD', '3.0TD', '6.0TD', 'RL1', 'RL2', 'RL3'] as $accessTariff): ?><option value="<?php echo s($accessTariff); ?>" data-energia-access-services="<?php echo str_starts_with($accessTariff, 'RL') ? 'gas' : 'electricidad,mixto'; ?>" <?php echo (string) $contract['tarifa'] === $accessTariff ? 'selected' : ''; ?>><?php echo s($accessTariff); ?></option><?php endforeach; ?></select></label>
    <label id="energia-tarifa-gas-acceso-wrap" class="block hidden"><span class="label-mono text-[10px] text-secondary">Tarifa (Gas)</span><select name="tarifa_gas" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">Seleccionar tarifa</option><?php foreach (['RL1', 'RL2', 'RL3'] as $gasAccessTariff): ?><option value="<?php echo $gasAccessTariff; ?>" <?php echo (string) $contract['tarifa_gas'] === $gasAccessTariff ? 'selected' : ''; ?>><?php echo $gasAccessTariff; ?></option><?php endforeach; ?></select></label>
    <?php if ($canSeeSensitive): ?><label id="energia-cups-wrap" class="block"><span id="energia-cups-label" class="label-mono text-[10px] text-secondary">CUPS (Luz)</span><input id="energia-cups-input" name="cups" value="<?php echo s((string)$contract['cups']); ?>" placeholder="ES000..." autocomplete="off" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"><span id="energia-cups-feedback" class="mt-1 block text-[10px] text-secondary">Debe comenzar por ES y tener entre 18 y 20 caracteres.</span></label><?php endif; ?>
    <label id="energia-potencia-wrap" class="block"><span class="label-mono text-[10px] text-secondary">Potencia (kW)</span><input id="energia-potencia-input" name="potencia" value="<?php echo s((string)$contract['potencia']); ?>" placeholder="4.600" inputmode="decimal" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"><span id="energia-potencia-feedback" class="mt-1 block text-[10px] text-secondary">Formato Iberlux: X.XXX, por ejemplo 4.600.</span></label>
    <?php if ($canSeeSensitive): ?><label id="energia-cups-gas-wrap" class="block hidden"><span class="label-mono text-[10px] text-secondary">CUPS gas</span><input id="energia-cups-gas-input" name="cups_gas" value="<?php echo s((string)$contract['cups_gas']); ?>" placeholder="ES002..." autocomplete="off" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"><span id="energia-cups-gas-feedback" class="mt-1 block text-[10px] text-secondary">Debe comenzar por ES y tener entre 18 y 20 caracteres.</span></label><?php endif; ?>
    <label id="energia-potencia-gas-wrap" class="block hidden"><span class="label-mono text-[10px] text-secondary">Potencia / Caudal gas</span><input name="potencia_gas" value="<?php echo s((string)$contract['potencia_gas']); ?>" placeholder="P2 / RL.1 / caudal" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block hidden" data-servicio-only="gas,mixto"><span class="label-mono text-[10px] text-secondary">Consumo anual gas (kWh)</span><input name="consumo_gas_kwh" type="number" min="0" step="1" value="<?php echo s((string)($datos['consumo_gas_kwh'] ?? '')); ?>" placeholder="Ej. 12000" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label id="energia-tarifa-gas-wrap" class="block hidden"><span class="label-mono text-[10px] text-secondary">Tarifa gas</span><?php if ($supportsTariffCatalog): ?><input type="hidden" id="energia-tarifa-gas-texto" name="tarifa_gas" value="<?php echo s((string) $contract['tarifa_gas']); ?>"><select id="energia-tarifa-gas-id" name="tarifa_gas_id" data-core-select class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">Seleccionar tarifa</option><?php foreach ($tarifasCatalogo as $tarifaCatalogo): ?><option value="<?php echo (int) $tarifaCatalogo['id']; ?>" data-carrier="<?php echo (int) $tarifaCatalogo['comercializadora_id']; ?>" data-service="<?php echo s((string) $tarifaCatalogo['tipo_suministro']); ?>" data-label="<?php echo s((string) $tarifaCatalogo['nombre']); ?>" <?php echo (int) ($contract['tarifa_gas_id'] ?? 0) === (int) $tarifaCatalogo['id'] ? 'selected' : ''; ?>><?php echo s((string) $tarifaCatalogo['nombre']); ?><?php if (trim((string) ($tarifaCatalogo['codigo_tarifa'] ?? '')) !== ''): ?> · <?php echo s((string) $tarifaCatalogo['codigo_tarifa']); ?><?php endif; ?></option><?php endforeach; ?></select><?php else: ?><input name="tarifa_gas" value="<?php echo s((string)$contract['tarifa_gas']); ?>" placeholder="RL.1 / RL.2 / TUR" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"><?php endif; ?></label>
    <label id="energia-linea-wrap" class="block hidden"><span id="energia-linea-label" class="label-mono text-[10px] text-secondary">Línea</span><input name="linea_servicio" value="<?php echo s((string)($datos['linea_servicio'] ?? '')); ?>" placeholder="Número o identificador de línea" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block hidden" data-servicio-only="fibra"><span class="label-mono text-[10px] text-secondary">N.º contrato fibra</span><input name="num_contrato_fibra" value="<?php echo s((string)($datos['num_contrato_fibra'] ?? '')); ?>" placeholder="Referencia del proveedor" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block hidden" data-servicio-only="alarmas"><span class="label-mono text-[10px] text-secondary">Referencia alarma</span><input name="referencia_alarma" value="<?php echo s((string)($datos['referencia_alarma'] ?? '')); ?>" placeholder="Número de alarma / expediente" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block hidden" data-servicio-only="caes"><span class="label-mono text-[10px] text-secondary">Superficie (m²)</span><input name="superficie_m2" type="number" step="0.01" min="0" value="<?php echo s((string)($datos['superficie_m2'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block hidden" data-servicio-only="caes"><span class="label-mono text-[10px] text-secondary">Año de construcción</span><input name="anio_construccion" type="number" min="1" max="<?php echo date('Y'); ?>" value="<?php echo s((string)($datos['anio_construccion'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block hidden md:col-span-2" data-servicio-only="caes"><span class="label-mono text-[10px] text-secondary">Motivo del aislamiento</span><input name="motivo_aislamiento" value="<?php echo s((string)($datos['motivo_aislamiento'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Comercializadora</span><select name="comercializadora_id" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">Seleccionar</option><?php foreach($comer as $it): ?><option value="<?php echo (int)$it['id']; ?>" <?php echo (int)$contract['comercializadora_id']===(int)$it['id']?'selected':''; ?>><?php echo s((string)$it['nombre']); ?></option><?php endforeach; ?></select></label>
    <label id="energia-comercializadora-gas-wrap" class="block hidden"><span class="label-mono text-[10px] text-secondary">Comercializadora gas</span><select name="comercializadora_gas_id" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">Seleccionar</option><?php foreach($comer as $it): ?><option value="<?php echo (int)$it['id']; ?>" <?php echo (int)$contract['comercializadora_gas_id']===(int)$it['id']?'selected':''; ?>><?php echo s((string)$it['nombre']); ?></option><?php endforeach; ?></select></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Tarifa comercial</span><?php if ($supportsTariffCatalog): ?><input type="hidden" id="energia-tarifa-texto" name="tarifa_comercial" value="<?php echo s((string) ($datos['tarifa_comercial'] ?? '')); ?>"><select id="energia-tarifa-id" name="tarifa_id" data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">Selecciona comercializadora primero</option><?php foreach ($tarifasCatalogo as $tarifaCatalogo): ?><option value="<?php echo (int) $tarifaCatalogo['id']; ?>" data-carrier="<?php echo (int) $tarifaCatalogo['comercializadora_id']; ?>" data-service="<?php echo s((string) $tarifaCatalogo['tipo_suministro']); ?>" data-label="<?php echo s((string) $tarifaCatalogo['nombre']); ?>" <?php echo (int) ($contract['tarifa_id'] ?? 0) === (int) $tarifaCatalogo['id'] ? 'selected' : ''; ?>><?php echo s((string) $tarifaCatalogo['nombre']); ?></option><?php endforeach; ?></select><?php else: ?><select disabled data-core-select data-core-select-engine="native" class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option>Configura primero el catálogo de tarifas</option></select><?php endif; ?></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Retrocomisión</span><input id="energia-retrocomision" type="hidden" name="retrocomision" value="<?php echo s((string)($datos['retrocomision'] ?? 'sin_periodo')); ?>"><span id="energia-retrocomision-display" class="mt-1 inline-flex rounded-md bg-neutral px-3 py-2 text-sm text-secondary">Sin período</span></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Mantenimiento</span><span class="mt-2 flex items-center gap-2 text-sm text-primary"><input name="mantenimiento" type="checkbox" value="si" <?php echo $yn($datos,'mantenimiento','si') === 'si' ? 'checked' : ''; ?> class="<?php echo s(ui_field_classes('choice')); ?>"> Incluir mantenimiento</span></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Sevilla Energía</span><span class="mt-2 flex items-center gap-2 text-sm text-primary"><input name="sevilla_energia" type="checkbox" value="si" <?php echo $yn($datos,'sevilla_energia') === 'si' ? 'checked' : ''; ?> class="<?php echo s(ui_field_classes('choice')); ?>"> Sí</span></label>

    <label class="block md:col-span-2"><span class="label-mono text-[10px] text-secondary">Dirección del suministro</span><input id="energia-dir-suministro-1" name="dir_suministro_1" value="<?php echo s((string)($datos['dir_suministro_1'] ?? '')); ?>" placeholder="Empieza a escribir calle y número…" data-address-autocomplete="1" data-addr-country-codes="<?php echo s($addressCountryCodes); ?>" data-addr-zip-target="#energia-cp" data-addr-city-target="#energia-ciudad" data-addr-province-target="#energia-provincia" data-addr-lat-target="#energia-supply-latitude" data-addr-lon-target="#energia-supply-longitude" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"><span id="energia-address-feedback" class="mt-1 block text-[10px] text-secondary">Selecciona una sugerencia para validar la ubicación y habilitar el mapa.</span></label><input id="energia-supply-latitude" type="hidden" name="supply_latitude" value="<?php echo s((string)($datos['supply_latitude'] ?? '')); ?>"><input id="energia-supply-longitude" type="hidden" name="supply_longitude" value="<?php echo s((string)($datos['supply_longitude'] ?? '')); ?>"><input id="energia-supply-address-verified" type="hidden" name="supply_address_verified" value="<?php echo (!empty($datos['supply_latitude']) && !empty($datos['supply_longitude'])) ? '1' : '0'; ?>">
    <label class="block md:col-span-2"><span class="label-mono text-[10px] text-secondary">Segunda linea direccion</span><input name="dir_suministro_2" value="<?php echo s((string)($datos['dir_suministro_2'] ?? '')); ?>" placeholder="Piso, puerta..." class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Codigo postal</span><input id="energia-cp" name="cp" value="<?php echo s((string)($datos['cp'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Ciudad</span><input id="energia-ciudad" name="ciudad" value="<?php echo s((string)($datos['ciudad'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block"><span class="label-mono text-[10px] text-secondary">Provincia</span><input id="energia-provincia" name="provincia" value="<?php echo s((string)($datos['provincia'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <div id="energia-cte-card" class="md:col-span-2 flex items-center gap-3 rounded-md border border-secondary/10 bg-neutral/30 px-3 py-3"><input id="energia-cte-zona" type="hidden" name="cte_zona" value="<?php echo s((string)($datos['cte_zona'] ?? '')); ?>"><input id="energia-cte-db-he" type="hidden" name="cte_db_he" value="<?php echo s((string)($datos['cte_db_he'] ?? '')); ?>"><span id="energia-cte-tile" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-secondary/10 font-display text-lg font-bold text-secondary">—</span><div><p class="label-mono text-[10px] text-secondary">Zona climática CTE · DB-HE</p><p id="energia-cte-summary" class="mt-1 text-sm font-semibold text-primary">Pendiente de validar dirección</p><p id="energia-cte-detail" class="text-[10px] text-secondary">Se calcula a partir de ciudad y provincia.</p></div></div>
    <div class="hidden md:col-span-4 grid grid-cols-1 md:grid-cols-4 gap-3 rounded-md border border-secondary/10 bg-neutral/20 p-3" data-servicio-only="gas,mixto"><div class="md:col-span-4"><p class="font-display font-bold text-sm text-primary">Dirección del suministro de gas</p><p class="label-mono text-[9px] text-secondary">Se conserva separada para contratos duales, como en Iberlux.</p></div><label class="md:col-span-2"><span class="label-mono text-[9px] text-secondary">Dirección gas</span><input name="direccion_gas" value="<?php echo s((string)($datos['direccion_gas'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label class="md:col-span-2"><span class="label-mono text-[9px] text-secondary">Segunda línea gas</span><input name="segunda_direccion_gas" value="<?php echo s((string)($datos['segunda_direccion_gas'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">CP gas</span><input name="codigo_postal_gas" value="<?php echo s((string)($datos['codigo_postal_gas'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Ciudad gas</span><input name="ciudad_gas" value="<?php echo s((string)($datos['ciudad_gas'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Provincia gas</span><input name="provincia_gas" value="<?php echo s((string)($datos['provincia_gas'] ?? '')); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Retrocomisión gas (días)</span><input name="retrocomision_dias_gas" type="number" min="0" value="<?php echo (int)($datos['retrocomision_dias_gas'] ?? 0); ?>" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label></div>

    <div id="energia-form-titular" class="md:col-span-4 scroll-mt-20 rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3 mt-2"><p class="font-display font-bold text-sm text-primary">03 · Cliente titular</p><p class="label-mono text-[9px] text-secondary">Busca por nombre, documento, teléfono, correo o IBAN; también puedes crear y seleccionar una ficha sin salir del alta.</p></div>
    <div class="md:col-span-4">
      <input name="cliente_nombre" type="hidden" value="<?php echo s((string)$contract['cliente_nombre']); ?>" required data-required-field="1">
      <input name="cliente_doc" type="hidden" value="<?php echo s((string)$contract['cliente_doc']); ?>">
      <div class="flex flex-col gap-2 sm:flex-row">
        <label class="block min-w-0 flex-1"><span class="sr-only">Cliente titular</span><select id="energia-client-id" name="client_id" data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar cliente por nombre, documento, teléfono, correo o IBAN…" class="<?php echo s(ui_field_classes('select', 'md')); ?>"><option value="">Seleccionar cliente</option><?php foreach ($clients as $clientOption): ?><?php $clientOptionLabel = array_values(array_filter([(string) ($clientOption['name'] ?? ''), (string) ($clientOption['documento'] ?? ''), (string) ($clientOption['phone'] ?? ''), (string) ($clientOption['email'] ?? ''), (string) ($clientOption['iban_cliente'] ?? '')], static fn(string $value): bool => trim($value) !== '')); ?><option value="<?php echo (int) ($clientOption['id'] ?? 0); ?>" <?php echo $linkedClientId === (int) ($clientOption['id'] ?? 0) ? 'selected' : ''; ?>><?php echo s(implode(' · ', $clientOptionLabel)); ?></option><?php endforeach; ?></select></label>
        <?php if ($can('energia_contratos.crear')): ?><button id="energia-client-create-open" type="button" class="shrink-0 rounded-md border border-emerald-500/30 px-3 py-2 text-emerald-700 label-mono text-[10px]">+ Crear cliente</button><?php endif; ?>
      </div>
      <p id="energia-client-selected" class="mt-2 text-sm text-secondary"><?php echo $linkedClientId > 0 ? 'Cliente seleccionado: ' . s((string) $contract['cliente_nombre']) : 'Selecciona o crea el cliente titular.'; ?></p>
    </div>

    <div id="energia-form-control" class="md:col-span-4 scroll-mt-20 rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3 mt-2"><p class="font-display font-bold text-sm text-primary">04 · Control y configuración</p><p class="label-mono text-[9px] text-secondary">Fechas operativas, solicitudes del suministro y su cuenta de domiciliación.</p></div>
    <label class="block md:col-span-2"><span class="label-mono text-[10px] text-secondary">Fecha de activación</span><input type="text" name="fecha_activacion" value="<?php echo s((string)$contract['fecha_activacion']); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha de activación" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <label class="block md:col-span-2"><span class="label-mono text-[10px] text-secondary">Fecha de cancelación</span><input type="text" name="fecha_cancelacion" value="<?php echo s((string)$contract['fecha_cancelacion']); ?>" data-core-datepicker data-core-datepicker-placeholder="Fecha de cancelación" data-core-datepicker-alt-format="d/m/Y" data-core-datepicker-value-format="Y-m-d" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
    <?php foreach(['cambio_titular'=>'Cambio de titular','nuevo_suministro'=>'Activación de nuevo suministro','cambio_potencia'=>'Cambio de potencia','factura_electronica'=>'Factura electrónica','autoconsumo'=>'Autoconsumo'] as $k=>$lbl): ?>
    <label class="block rounded-md border border-secondary/10 bg-neutral/20 px-3 py-2"><span class="label-mono text-[10px] text-secondary"><?php echo s($lbl); ?></span><span class="mt-2 flex items-center gap-2 text-sm text-primary"><input name="<?php echo s($k); ?>" type="checkbox" value="si" <?php echo $yn($datos,$k) === 'si' ? 'checked' : ''; ?> class="<?php echo s(ui_field_classes('choice')); ?>"> Sí</span></label>
    <?php endforeach; ?>

    <label class="block md:col-span-2"><span class="label-mono text-[10px] text-secondary">IBAN del contrato</span><input id="energia-iban-contrato" name="iban_contrato" value="<?php echo s((string)($datos['iban_contrato'] ?? '')); ?>" placeholder="ES00 0000 0000 0000 0000 0000" autocomplete="off" data-core-mask="iban" class="<?php echo s(ui_field_classes('text', 'md', 'block', 'mono')); ?> mt-1"><span id="energia-iban-feedback" class="mt-1 block text-[10px] text-secondary">Cuenta bancaria para domiciliar este suministro; puede diferir del IBAN habitual del cliente.</span></label>

    <div id="energia-form-documentos" class="md:col-span-4 scroll-mt-20 rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3 mt-2"><p class="font-display font-bold text-sm text-primary">05 · Notas y archivos</p><p class="label-mono text-[9px] text-secondary">Observaciones y documentación centralizada en la carpeta del expediente.</p></div>
    <label class="block md:col-span-4"><span class="label-mono text-[10px] text-secondary">Notas</span><textarea name="notas" rows="4" class="<?php echo s(ui_field_classes('textarea', 'md')); ?> mt-1"><?php echo s((string)($datos['notas'] ?? '')); ?></textarea></label>
    <div class="md:col-span-4 rounded-lg border border-dashed border-secondary/20 bg-neutral/20 px-4 py-4">
      <?php if ($effectiveId > 0): ?>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div><p class="font-semibold text-sm text-primary">Carpeta del contrato</p><p class="mt-1 text-xs text-secondary">Gestiona aquí todos los archivos del suministro: mandatos, facturas, contratos firmados y evidencias.</p></div>
          <button type="button" onclick="window.coreOpenMediaPicker && window.coreOpenMediaPicker({ entityType: 'contract', entityId: <?php echo (int) $effectiveId; ?>, lockContext: true, targetLabel: 'Archivos del contrato #<?php echo (int) $effectiveId; ?>' })" class="<?php echo s(ui_button_classes('primary', 'sm')); ?>">Abrir archivos</button>
        </div>
      <?php else: ?>
        <div><p class="font-semibold text-sm text-primary">Documentación inicial</p><p class="mt-1 text-xs text-secondary">Se guardará al crear el contrato dentro de su carpeta documental. Después se gestiona exclusivamente desde Medios.</p></div>
        <input id="energia-contract-documents" type="file" name="contract_documents[]" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" data-core-filepond data-core-filepond-store-as-file="true" data-core-filepond-multiple="true" data-core-filepond-max-files="10" data-core-filepond-max-file-size="15MB" data-core-filepond-accepted=".pdf,.jpg,.jpeg,.png,.doc,.docx" data-core-filepond-label-idle="Arrastra documentos o <span class=&quot;filepond--label-action&quot;>explora tu equipo</span>" data-core-filepond-expected-types="PDF, JPG, PNG, DOC o DOCX · máximo 15 MB por archivo" class="mt-3 w-full" aria-describedby="energia-contract-documents-help">
        <p id="energia-contract-documents-help" class="mt-2 text-[10px] text-secondary" aria-live="polite">Hasta 10 archivos. La carpeta del contrato se creará automáticamente al guardar.</p>
      <?php endif; ?>
    </div>
    </fieldset>

    <?php if (!$isArchived && $canSaveContract): ?><div class="md:col-span-4 flex justify-end"><button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Guardar</button></div><?php endif; ?>
  </form>
  <?php include __DIR__ . '/../../../views/partials/media_picker_modal.php'; ?>
  <div id="energia-client-create-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div id="energia-client-create-backdrop" data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="energia-client-create-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
      <form id="energia-client-create-form" data-core-select-engine="native" class="core-pines-modal__form">
        <header class="core-pines-modal__header"><div><p data-ds-component="badge" data-ds-accent="success" data-ds-accent-role="badge" class="label-mono text-[10px] text-emerald-700">Cliente CRM · Energía</p><h3 id="energia-client-create-title" class="text-lg font-display font-bold tracking-tight text-primary">Crear cliente</h3><p class="mt-0.5 text-[11px] text-secondary">Datos comerciales y acceso del cliente en un único flujo.</p></div><button id="energia-client-create-close" type="button" data-core-pines-modal-close="1" aria-label="Cerrar" class="core-pines-modal__close">×</button></header>
        <div class="core-pines-modal__body">
        <p id="energia-client-create-error" aria-live="polite" data-ds-component="badge" data-ds-accent="danger" data-ds-accent-role="indicator" class="hidden rounded-md border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-700"></p>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3"><label><span class="label-mono text-[9px] text-secondary">Tipo</span><select id="energia-client-type" name="client_type" data-core-select class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="persona">Persona</option><option value="empresa">Empresa</option></select></label><label><span class="label-mono text-[9px] text-secondary">Tipo documento</span><select id="energia-client-document-type" name="document_type" data-core-select class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="dni">DNI</option><option value="nie">NIE</option><option value="passport">Pasaporte</option><option value="cif">CIF</option></select></label><label><span class="label-mono text-[9px] text-secondary">Documento</span><input name="dni" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label></div>
        <div id="energia-client-person-fields" class="grid grid-cols-1 md:grid-cols-3 gap-3"><label><span class="label-mono text-[9px] text-secondary">Nombre *</span><input name="first_name" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Apellido 1</span><input name="last_name1" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Apellido 2</span><input name="last_name2" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Fecha nacimiento</span><input name="birth_date" type="date" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label></div>
        <label id="energia-client-company-field" class="hidden block"><span class="label-mono text-[9px] text-secondary">Razón social *</span><input name="company_name" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label>
        <label id="energia-client-representatives-field" class="hidden block"><span class="label-mono text-[9px] text-secondary">Representante(s) de la empresa *</span><select name="representative_ids[]" multiple data-core-select data-core-select-engine="pines" data-core-select-search="true" data-core-select-placeholder="Buscar representantes…" class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1 min-h-[96px]"><?php foreach ($representativeOptions as $representativeOption): ?><option value="<?php echo (int) ($representativeOption['id'] ?? 0); ?>"><?php echo s(trim((string) ($representativeOption['name'] ?? '')) ?: ('Cliente #' . (int) ($representativeOption['id'] ?? 0))); ?><?php if (trim((string) ($representativeOption['documento'] ?? '')) !== ''): ?> · <?php echo s((string) $representativeOption['documento']); ?><?php endif; ?></option><?php endforeach; ?></select><span class="mt-1 block text-[10px] text-secondary">La empresa conserva sus representantes como relación nativa del CRM; puedes seleccionar más de uno.</span></label>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3"><label><span class="label-mono text-[9px] text-secondary">Teléfono</span><input name="phone" type="tel" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Email</span><input name="email" type="email" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">IBAN del cliente</span><input name="iban" placeholder="ES00 0000 0000 0000 0000 0000" autocomplete="off" data-core-mask="iban" class="<?php echo s(ui_field_classes('text', 'md', 'block', 'mono')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Clasificación</span><select name="clasificacion_energia" data-core-select class="<?php echo s(ui_field_classes('select', 'md')); ?> mt-1"><option value="">—</option><option>Residencial</option><option>Negocio</option><option>Industrial</option><option>Empresa</option></select></label><label id="energia-client-nationality-field"><span class="label-mono text-[9px] text-secondary">Nacionalidad</span><input name="nationality" value="Española" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label></div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3"><label class="md:col-span-2"><span class="label-mono text-[9px] text-secondary">Dirección</span><input name="address" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">CP</span><input name="zip_code" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Ciudad</span><input name="city" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><label><span class="label-mono text-[9px] text-secondary">Provincia</span><input name="province" class="<?php echo s(ui_field_classes('text', 'md')); ?> mt-1"></label><input type="hidden" name="country" value="España"></div>
        </div>
        <div class="core-pines-modal__footer"><button id="energia-client-create-cancel" type="button" data-core-pines-modal-close="1" class="<?php echo s(ui_button_classes('secondary', 'md')); ?>">Cancelar</button><button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?>">Crear y seleccionar</button></div>
      </form>
    </section>
    </div>
  </div>
  <?php if ($effectiveId > 0): ?>
  <?php if (!empty($renewalLinks['supported'])): ?>
  <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex items-center justify-between gap-3">
      <div>
        <p class="label-mono text-secondary mb-1">Renovaciones</p>
        <h3 class="text-xl font-display font-bold uppercase text-primary">Cadena del contrato</h3>
      </div>
      <div class="text-right">
        <p class="label-mono text-[10px] text-secondary"><?php echo count((array) ($renewalLinks['children'] ?? [])); ?> renovaciones hijas</p>
      </div>
    </div>
    <?php if (is_array($renewalLinks['parent'] ?? null)): ?>
      <article class="rounded-lg border border-emerald-500/20 bg-emerald-500/5 p-4">
        <p class="label-mono text-[10px] text-emerald-700 mb-2">Origen de la renovación</p>
        <div class="flex items-center justify-between gap-3">
          <div>
            <p class="text-sm font-semibold text-primary"><?php echo s((string) ($renewalLinks['parent']['contrato_ref'] ?? '')); ?></p>
            <p class="text-xs text-secondary"><?php echo s((string) ($renewalLinks['parent']['cliente_nombre'] ?? '')); ?> · <?php echo s((string) ($renewalLinks['parent']['estado'] ?? '')); ?></p>
          </div>
          <button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) ($renewalLinks['parent']['id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-1 rounded-md border border-secondary/20 label-mono text-[9px]">Ver origen</button>
        </div>
      </article>
    <?php endif; ?>
    <?php if (!empty($renewalLinks['children'])): ?>
      <div class="space-y-3">
        <?php foreach ((array) $renewalLinks['children'] as $child): ?>
          <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4">
            <div class="flex items-center justify-between gap-3">
              <div>
                <p class="text-sm font-semibold text-primary"><?php echo s((string) ($child['contrato_ref'] ?? '')); ?></p>
                <p class="text-xs text-secondary"><?php echo s((string) ($child['cliente_nombre'] ?? '')); ?> · <?php echo s((string) ($child['estado'] ?? '')); ?></p>
              </div>
              <button hx-get="router.php?view=energia_contrato_detalle&id=<?php echo (int) ($child['id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-1 rounded-md border border-secondary/20 label-mono text-[9px]">Ver renovación</button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php elseif (!is_array($renewalLinks['parent'] ?? null)): ?>
      <div class="rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3">
        <p class="text-sm text-secondary">Este contrato todavía no tiene relación de renovación registrada.</p>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex items-center justify-between gap-3">
      <div>
        <p class="label-mono text-secondary mb-1">Recovery</p>
        <h3 class="text-xl font-display font-bold uppercase text-primary">Seguimiento de recuperaciones</h3>
      </div>
      <div class="text-right">
        <p class="label-mono text-[10px] text-secondary"><?php echo count($recoveries); ?> registros</p>
      </div>
    </div>
    <?php if ($recoveries): ?>
      <div class="space-y-3">
        <?php foreach ($recoveries as $recovery): ?>
          <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4">
            <div class="flex items-start justify-between gap-3">
              <div>
                <p class="text-sm font-semibold text-primary">Liquidacion <?php echo s((string) ($recovery['periodo'] ?? '')); ?> · <?php echo s(trim((string) ($recovery['recovery_status'] ?? '')) ?: 'pendiente'); ?></p>
                <p class="label-mono text-[10px] text-secondary"><?php echo s(trim((string) ($recovery['motivo_ajuste'] ?? '')) !== '' ? (string) $recovery['motivo_ajuste'] : 'Recovery generada en liquidacion'); ?></p>
                <?php if (trim((string) ($recovery['recovery_notes'] ?? '')) !== ''): ?><p class="text-xs text-secondary mt-2"><?php echo s((string) ($recovery['recovery_notes'] ?? '')); ?></p><?php endif; ?>
              </div>
              <div class="text-right">
                <p class="text-sm font-semibold text-primary"><?php echo number_format((float) ($recovery['ingreso_bruto'] ?? 0), 2, ',', '.'); ?> €</p>
                <p class="label-mono text-[9px] text-secondary"><?php echo s(!empty($recovery['recovery_resolved_at']) ? energia_format_datetime((string) $recovery['recovery_resolved_at']) : energia_format_datetime((string) ($recovery['created_at'] ?? ''))); ?></p>
              </div>
            </div>
            <div class="mt-3">
              <button hx-get="router.php?view=energia_liquidacion_detalle&id=<?php echo (int) ($recovery['liquidacion_id'] ?? 0); ?>" hx-target="#main-content" class="px-3 py-1 rounded-md border border-secondary/20 label-mono text-[9px]">Abrir liquidacion</button>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3">
        <p class="text-sm text-secondary">Este contrato todavía no tiene recoveries registradas.</p>
      </div>
    <?php endif; ?>
  </section>

  <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex items-center justify-between gap-3">
      <div>
        <p class="label-mono text-secondary mb-1">Documentación</p>
        <h3 class="text-xl font-display font-bold uppercase text-primary">Ficheros del contrato</h3>
      </div>
      <div class="text-right">
        <p class="label-mono text-[10px] text-secondary"><?php echo count($contractDocuments); ?> documentos</p>
      </div>
    </div>
    <?php if ($contractDocuments): ?>
      <div class="space-y-3">
        <?php foreach ($contractDocuments as $document): ?>
          <?php
          $documentPath = trim((string) ($document['path'] ?? ''));
          $documentLabel = trim((string) ($document['original_name'] ?? '')) !== '' ? (string) ($document['original_name'] ?? '') : basename($documentPath);
          $documentMeta = [];
          if ((int) ($document['size'] ?? 0) > 0) {
              $documentMeta[] = number_format(((int) ($document['size'] ?? 0)) / 1024, 1, ',', '.') . ' KB';
          }
          if (trim((string) ($document['mime_type'] ?? '')) !== '') {
              $documentMeta[] = (string) ($document['mime_type'] ?? '');
          }
          if (trim((string) ($document['created_at'] ?? '')) !== '') {
              $documentMeta[] = energia_format_datetime((string) ($document['created_at'] ?? ''));
          }
          if (!empty($document['is_legacy'])) {
              $documentMeta[] = 'legacy';
          }
          ?>
          <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4">
            <div class="flex items-center justify-between gap-3">
              <div>
                <p class="text-sm font-semibold text-primary"><?php echo s($documentLabel); ?></p>
                <p class="label-mono text-[10px] text-secondary"><?php echo s($documentMeta !== [] ? implode(' · ', $documentMeta) : 'Documento del contrato'); ?></p>
              </div>
              <?php if ($documentPath !== ''): ?>
                <a href="<?php echo s($documentPath); ?>" target="_blank" rel="noopener noreferrer" class="px-3 py-1 rounded-md border border-secondary/20 label-mono text-[9px]">Abrir</a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3">
        <p class="text-sm text-secondary">Este contrato todavía no tiene documentos registrados.</p>
      </div>
    <?php endif; ?>
  </section>

  <section class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
    <div class="flex items-center justify-between gap-3">
      <div>
        <p class="label-mono text-secondary mb-1">Seguimiento</p>
        <h3 class="text-xl font-display font-bold uppercase text-primary">Actividad del contrato</h3>
      </div>
      <div class="text-right">
        <p class="label-mono text-[10px] text-secondary"><?php echo count($events); ?> eventos recientes</p>
        <p class="text-sm text-secondary"><?php echo !empty($events[0]['created_at']) ? 'Ultimo: ' . s(energia_format_datetime((string) $events[0]['created_at'])) : 'Sin actividad registrada'; ?></p>
      </div>
    </div>
    <?php if ($events): ?>
      <div class="space-y-3">
        <?php foreach ($events as $event): ?>
          <?php
            $tone = energia_event_type_tone((string) ($event['tipo'] ?? ''));
            $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
            $toneClass = $tone === 'emerald' ? 'text-emerald-700' : ($tone === 'amber' ? 'text-amber-700' : ($tone === 'sky' ? 'text-sky-700' : ($tone === 'rose' ? 'text-rose-700' : ($tone === 'violet' ? 'text-violet-700' : 'text-secondary'))));
          ?>
          <article class="rounded-lg border border-secondary/10 bg-neutral/30 p-4">
            <div class="flex items-start justify-between gap-3">
              <div>
                <p class="text-sm font-semibold text-primary"><?php echo s(energia_event_type_label((string) ($event['tipo'] ?? ''))); ?></p>
                <p class="label-mono text-[10px] <?php echo $toneClass; ?>"><?php echo s((string) ($event['detalle'] ?? '')); ?></p>
              </div>
              <div class="text-right">
                <p class="label-mono text-[10px] text-secondary"><?php echo s(energia_format_datetime((string) ($event['created_at'] ?? ''))); ?></p>
                <?php if ((int) ($event['actor_user_id'] ?? 0) > 0): ?><p class="label-mono text-[9px] text-secondary"><?php echo s(trim((string) ($event['actor_name'] ?? '')) !== '' ? (string) $event['actor_name'] : ('Usuario #' . (int) $event['actor_user_id'])); ?></p><?php endif; ?>
              </div>
            </div>
            <?php if (!empty($payload['changes']) && is_array($payload['changes'])): ?>
              <div class="mt-3 flex flex-wrap gap-2">
                <?php foreach ($payload['changes'] as $change): ?><span class="px-2 py-1 rounded-md label-mono text-[9px] <?php echo s(ui_badge_skin_classes('neutral', 'soft')); ?>"><?php echo s((string) $change); ?></span><?php endforeach; ?>
              </div>
            <?php endif; ?>
            <?php if (!empty($payload['document_links']) && is_array($payload['document_links'])): ?>
              <div class="mt-3 flex flex-wrap gap-2">
                <?php foreach ((array) $payload['document_links'] as $documentLink): ?>
                  <?php
                  $documentPath = trim((string) ($documentLink['path'] ?? ''));
                  $documentLabel = trim((string) ($documentLink['label'] ?? '')) !== '' ? (string) ($documentLink['label'] ?? '') : 'Abrir documento';
                  if ($documentPath === '') {
                      continue;
                  }
                  ?>
                  <a href="<?php echo s($documentPath); ?>" target="_blank" rel="noopener noreferrer" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"><?php echo s($documentLabel); ?></a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="rounded-md border border-secondary/10 bg-neutral/30 px-4 py-3">
        <p class="text-sm text-secondary">Este contrato todavia no tiene eventos registrados.</p>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>
<script>
(() => {
  const form = document.getElementById('energia-contract-form');
  if (!form) return;

  const phaseHeaders = Array.from(form.querySelectorAll('[id^="energia-form-"]'));
  const phaseFieldset = form.querySelector('fieldset');
  if (phaseFieldset && phaseHeaders.length && !form.dataset.energiaPhasesMounted) {
    form.dataset.energiaPhasesMounted = '1';
    phaseHeaders.forEach((header, index) => {
      const phaseId = String(header.id || '').replace('energia-form-', '');
      if (!phaseId) return;
      const phase = document.createElement('section');
      phase.className = 'energia-form-phase';
      phase.dataset.energiaPhase = phaseId;
      phaseFieldset.insertBefore(phase, header);
      header.classList.add('energia-form-phase-header');
      header.classList.remove('md:col-span-4', 'rounded-md', 'border', 'border-secondary/10', 'bg-neutral/30', 'px-4', 'py-3', 'mt-2', 'scroll-mt-20');
      phase.appendChild(header);
      const body = document.createElement('div');
      body.className = 'energia-form-phase-body';
      phase.appendChild(body);
      const nextHeader = phaseHeaders[index + 1] || null;
      while (phase.nextSibling && phase.nextSibling !== nextHeader) {
        body.appendChild(phase.nextSibling);
      }
    });
  }

  form.querySelectorAll('[data-energia-form-section]').forEach((button) => {
    button.addEventListener('click', () => {
      const target = document.getElementById('energia-form-' + String(button.dataset.energiaFormSection || ''));
      target?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  const errorBox = document.getElementById('energia-contract-errors');
  const errorText = document.getElementById('energia-contract-errors-text');
  const requiredFields = Array.from(form.querySelectorAll('[data-required-field="1"]'));
  const clienteSelect = document.getElementById('energia-client-id');
  const clientSelected = document.getElementById('energia-client-selected');
  const clienteNombre = form.querySelector('input[name="cliente_nombre"]');
  const clienteDoc = form.querySelector('input[name="cliente_doc"]');
  const ibanContrato = document.getElementById('energia-iban-contrato');
  const ibanFeedback = document.getElementById('energia-iban-feedback');
  const supplyAddressInput = document.getElementById('energia-dir-suministro-1');
  const supplyZipInput = document.getElementById('energia-cp');
  const supplyCityInput = document.getElementById('energia-ciudad');
  const supplyProvinceInput = document.getElementById('energia-provincia');
  const supplyLatitudeInput = document.getElementById('energia-supply-latitude');
  const supplyLongitudeInput = document.getElementById('energia-supply-longitude');
  const supplyAddressVerifiedInput = document.getElementById('energia-supply-address-verified');
  const addressFeedback = document.getElementById('energia-address-feedback');
  const cteZoneInput = document.getElementById('energia-cte-zona');
  const cteDbHeInput = document.getElementById('energia-cte-db-he');
  const cteTile = document.getElementById('energia-cte-tile');
  const cteSummary = document.getElementById('energia-cte-summary');
  const cteDetail = document.getElementById('energia-cte-detail');
  const clientCreateModal = document.getElementById('energia-client-create-modal');
  const clientCreateOpen = document.getElementById('energia-client-create-open');
  const clientCreateForm = document.getElementById('energia-client-create-form');
  const clientCreateError = document.getElementById('energia-client-create-error');
  const clientType = document.getElementById('energia-client-type');
  const clientDocumentType = document.getElementById('energia-client-document-type');
  const clientNationalityField = document.getElementById('energia-client-nationality-field');
  const clientPersonFields = document.getElementById('energia-client-person-fields');
  const clientCompanyField = document.getElementById('energia-client-company-field');
  const clientRepresentativesField = document.getElementById('energia-client-representatives-field');
  const servicioEl = form.querySelector('select[name="servicio"]');
  const cupsWrap = document.getElementById('energia-cups-wrap');
  const cupsLabel = document.getElementById('energia-cups-label');
  const cupsInput = document.getElementById('energia-cups-input');
  const cupsFeedback = document.getElementById('energia-cups-feedback');
  const cupsGasWrap = document.getElementById('energia-cups-gas-wrap');
  const cupsGasInput = form.querySelector('input[name="cups_gas"]');
  const cupsGasFeedback = document.getElementById('energia-cups-gas-feedback');
  const potenciaWrap = document.getElementById('energia-potencia-wrap');
  const potenciaInput = document.getElementById('energia-potencia-input');
  const potenciaFeedback = document.getElementById('energia-potencia-feedback');
  const potenciaGasWrap = document.getElementById('energia-potencia-gas-wrap');
  const potenciaGasInput = form.querySelector('input[name="potencia_gas"]');
  const tarifaGasWrap = document.getElementById('energia-tarifa-gas-wrap');
  const tarifaWrap = document.getElementById('energia-tarifa-wrap');
  const tarifaGasInput = form.querySelector('[name="tarifa_gas"]');
  const tarifaSelect = document.getElementById('energia-tarifa-id');
  const tarifaAccesoSelect = document.getElementById('energia-tarifa-acceso');
  const tarifaAccesoWrap = document.getElementById('energia-tarifa-acceso-wrap');
  const tarifaGasAccesoWrap = document.getElementById('energia-tarifa-gas-acceso-wrap');
  const retrocomisionInput = document.getElementById('energia-retrocomision');
  const retrocomisionDisplay = document.getElementById('energia-retrocomision-display');
  const tarifaGasSelect = document.getElementById('energia-tarifa-gas-id');
  const tarifaText = document.getElementById('energia-tarifa-texto');
  const tarifaGasText = document.getElementById('energia-tarifa-gas-texto');
  const comercializadoraSelect = form.querySelector('select[name="comercializadora_id"]');
  const lineaWrap = document.getElementById('energia-linea-wrap');
  const lineaLabel = document.getElementById('energia-linea-label');
  const tarifaLabel = document.getElementById('energia-tarifa-label');
  const comercializadoraGasWrap = document.getElementById('energia-comercializadora-gas-wrap');
  const comercializadoraGasSelect = form.querySelector('select[name="comercializadora_gas_id"]');
  const gerenciaSelect = form.querySelector('select[name="gerencia_id"]');
  const carrierScopeNotice = document.getElementById('energia-carrier-scope-notice');
  const ownerSelect = form.querySelector('select[name="owner_user_id"]');
  const ownerScopeNotice = document.getElementById('energia-owner-scope-notice');
  const clients = <?php echo is_string($clientsJson) ? $clientsJson : '[]'; ?>;
  const carrierCatalog = <?php echo is_string($carrierCatalogJson) ? $carrierCatalogJson : '[]'; ?>;
  const carrierScopesByGerencia = <?php echo is_string($carrierScopeByGerenciaJson) ? $carrierScopeByGerenciaJson : '{}'; ?>;
  const ownerOptionsByGerencia = <?php echo is_string($ownerOptionsByGerenciaJson) ? $ownerOptionsByGerenciaJson : '{}'; ?>;
  const ownerCatalog = ownerSelect ? (
    window.CoreSelect && typeof window.CoreSelect.getOptions === 'function'
      ? window.CoreSelect.getOptions(ownerSelect)
      : Array.from(ownerSelect.options || []).map((option) => ({ label: option.textContent || '', value: option.value }))
  ).filter((option) => String(option?.value || '') !== '').map((option) => ({
    id: String(option.value),
    name: String(option.label || 'Comercial'),
  })) : [];
  const refreshIbanDisplay = () => ibanContrato?.dispatchEvent(new Event('input', { bubbles: true }));

  const setFieldState = (input, invalid) => {
    const wrap = input.closest('[data-required-wrap="1"]');
    input.classList.remove('border-secondary/20', 'border-red-500/60');
    if (invalid) {
      input.classList.add('border-red-500/60');
      wrap?.classList.add('text-red-700');
    } else {
      input.classList.add('border-secondary/20');
      wrap?.classList.remove('text-red-700');
    }
  };

  const setOperationalFeedback = (input, feedback, state, message) => {
    if (!input) return;
    input.classList.remove('border-secondary/20', 'border-red-500/60', 'border-emerald-500/60');
    input.removeAttribute('aria-invalid');
    if (state === 'error') {
      input.classList.add('border-red-500/60');
      input.setAttribute('aria-invalid', 'true');
    } else if (state === 'ok') {
      input.classList.add('border-emerald-500/60');
    } else {
      input.classList.add('border-secondary/20');
    }
    if (!feedback) return;
    feedback.textContent = message;
    feedback.classList.remove('text-secondary', 'text-red-700', 'text-emerald-700');
    feedback.classList.add(state === 'error' ? 'text-red-700' : (state === 'ok' ? 'text-emerald-700' : 'text-secondary'));
  };

  const normalizeSupplyCode = (value) => String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  const isCupsValid = (value) => {
    const cups = normalizeSupplyCode(value);
    return cups === '' || (cups.startsWith('ES') && cups.length >= 18 && cups.length <= 20);
  };
  const normalizePower = (value) => String(value || '').trim().replace(/\s+/g, '').replace(',', '.');
  const isPowerValid = (value) => /^\d+\.\d{3}$/.test(normalizePower(value));
  const normalizeIban = (value) => String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  const isIbanValid = (value) => {
    const iban = normalizeIban(value);
    if (!iban) return true;
    if (!/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/.test(iban) || (iban.startsWith('ES') && iban.length !== 24)) return false;
    const reordered = iban.slice(4) + iban.slice(0, 4);
    let remainder = 0;
    for (const char of reordered) {
      const digits = /[A-Z]/.test(char) ? String(char.charCodeAt(0) - 55) : char;
      for (const digit of digits) remainder = ((remainder * 10) + Number(digit)) % 97;
    }
    return remainder === 1;
  };

  const validateCupsInput = (input, feedback, required) => {
    if (!input || input.disabled) return true;
    input.value = normalizeSupplyCode(input.value);
    const value = input.value;
    if (!value) {
      setOperationalFeedback(input, feedback, required ? 'error' : 'neutral', required ? 'El CUPS es obligatorio para este suministro.' : 'Debe comenzar por ES y tener entre 18 y 20 caracteres.');
      return !required;
    }
    if (!isCupsValid(value)) {
      setOperationalFeedback(input, feedback, 'error', 'CUPS incorrecto: debe comenzar por ES y tener entre 18 y 20 caracteres.');
      return false;
    }
    setOperationalFeedback(input, feedback, 'ok', 'Formato de CUPS correcto. Al guardar se comprobará si existe otra gestión activa.');
    return true;
  };

  const validatePowerInput = (required) => {
    if (!potenciaInput || potenciaInput.disabled) return true;
    potenciaInput.value = normalizePower(potenciaInput.value);
    if (!potenciaInput.value) {
      setOperationalFeedback(potenciaInput, potenciaFeedback, required ? 'error' : 'neutral', required ? 'La potencia es obligatoria para Luz y Dual.' : 'Formato Iberlux: X.XXX, por ejemplo 4.600.');
      return !required;
    }
    if (!isPowerValid(potenciaInput.value)) {
      setOperationalFeedback(potenciaInput, potenciaFeedback, 'error', 'Formato requerido: X.XXX (por ejemplo, 4.600 o 15.001).');
      return false;
    }
    setOperationalFeedback(potenciaInput, potenciaFeedback, 'ok', 'Potencia con formato correcto.');
    return true;
  };

  const validateIbanInput = () => {
    if (!ibanContrato) return true;
    const clean = normalizeIban(ibanContrato.value);
    ibanContrato.value = clean.match(/.{1,4}/g)?.join(' ') || '';
    if (!clean) {
      setOperationalFeedback(ibanContrato, ibanFeedback, 'neutral', 'Cuenta bancaria para domiciliar este suministro; puede diferir del IBAN habitual del cliente.');
      return true;
    }
    if (!isIbanValid(clean)) {
      setOperationalFeedback(ibanContrato, ibanFeedback, 'error', 'IBAN incorrecto. Verifica el número antes de guardar.');
      return false;
    }
    setOperationalFeedback(ibanContrato, ibanFeedback, 'ok', 'IBAN válido.');
    return true;
  };

  // Misma clasificación CTE que Iberlux. Se aplica sobre la dirección
  // geocodificada; ciudad antes que provincia para evitar ambigüedades.
  const cteZones = {
    'almeria':'A4','cadiz':'A3','huelva':'A3','malaga':'A3','murcia':'B3','alicante':'B4','castellon':'B3','valencia':'B3','las palmas':'A3','santa cruz de tenerife':'A3',
    'sevilla':'A4','cordoba':'B4','jaen':'C3','granada':'B3','badajoz':'B4','caceres':'B4','toledo':'B4','ciudad real':'B4','barcelona':'C2','tarragona':'B3','girona':'C2','zaragoza':'B3','huesca':'D3','teruel':'D2','lleida':'C3','lerida':'C3','baleares':'B3','palma':'B3','illes balears':'B3','albacete':'D1','cuenca':'D1','la rioja':'D1','logrono':'D1','navarra':'D1','pamplona':'D1','alava':'E1','vitoria':'E1','vitoria gasteiz':'E1','guipuzcoa':'D1','gipuzkoa':'D1','san sebastian':'D1','vizcaya':'C1','bizkaia':'C1','bilbao':'C1','cantabria':'C1','santander':'C1','asturias':'C1','oviedo':'C1','a coruna':'C1','la coruna':'C1','coruna':'C1','pontevedra':'C2','lugo':'D1','ourense':'D2','orense':'D2','madrid':'D3','segovia':'D2','avila':'E1','burgos':'D1','soria':'E1','valladolid':'D2','palencia':'D2','salamanca':'D2','zamora':'D2','leon':'D2','ceuta':'A3','melilla':'A3'
  };
  const cteWinter = { A: 'Invierno muy suave', B: 'Invierno suave', C: 'Invierno moderado', D: 'Invierno frío', E: 'Invierno muy frío' };
  const cteSummer = { 1: 'Verano suave', 2: 'Verano moderado', 3: 'Verano cálido', 4: 'Verano muy cálido' };
  const normalizePlace = (value) => String(value || '').toLocaleLowerCase('es-ES').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z\s]/g, '').trim();
  const updateCteZone = () => {
    const zone = cteZones[normalizePlace(supplyCityInput?.value)] || cteZones[normalizePlace(supplyProvinceInput?.value)] || '';
    if (cteZoneInput) cteZoneInput.value = zone;
    if (cteDbHeInput) cteDbHeInput.value = zone ? 'CTE DB-HE' : '';
    if (!zone) {
      if (cteTile) { cteTile.textContent = '—'; cteTile.className = 'flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-secondary/10 font-display text-lg font-bold text-secondary'; }
      if (cteSummary) cteSummary.textContent = supplyCityInput?.value || supplyProvinceInput?.value ? 'Zona CTE no disponible para esta localidad' : 'Pendiente de validar dirección';
      if (cteDetail) cteDetail.textContent = 'Se calcula a partir de ciudad y provincia.';
      return '';
    }
    const colors = { A:'bg-amber-500', B:'bg-orange-500', C:'bg-sky-600', D:'bg-indigo-600', E:'bg-violet-700' };
    if (cteTile) { cteTile.textContent = zone; cteTile.className = `flex h-10 w-10 shrink-0 items-center justify-center rounded-md ${colors[zone[0]] || 'bg-secondary'} text-white font-display text-lg font-bold`; }
    if (cteSummary) cteSummary.textContent = `Zona ${zone} · ${cteWinter[zone[0]] || ''}`;
    if (cteDetail) cteDetail.textContent = cteSummer[zone[1]] || 'CTE DB-HE';
    return zone;
  };

  const addressCoordinatesAreValid = () => {
    const lat = Number(supplyLatitudeInput?.value);
    const lon = Number(supplyLongitudeInput?.value);
    return Number.isFinite(lat) && Number.isFinite(lon) && lat >= -90 && lat <= 90 && lon >= -180 && lon <= 180;
  };
  const invalidateSupplyAddress = () => {
    if (supplyAddressVerifiedInput) supplyAddressVerifiedInput.value = '0';
    if (supplyLatitudeInput) supplyLatitudeInput.value = '';
    if (supplyLongitudeInput) supplyLongitudeInput.value = '';
    setOperationalFeedback(supplyAddressInput, addressFeedback, 'neutral', 'Selecciona una sugerencia para validar la ubicación y habilitar el mapa.');
  };
  const validateSupplyAddress = (onSubmit = false) => {
    if (!supplyAddressInput) return true;
    const complete = [supplyAddressInput, supplyZipInput, supplyCityInput, supplyProvinceInput].every((input) => String(input?.value || '').trim() !== '');
    const postalCodeOk = /^\d{5}$/.test(String(supplyZipInput?.value || '').trim());
    const isResolved = String(supplyAddressVerifiedInput?.value || '') === '1' && addressCoordinatesAreValid();
    if (!complete || !postalCodeOk || !isResolved) {
      setOperationalFeedback(supplyAddressInput, addressFeedback, onSubmit ? 'error' : 'neutral', onSubmit ? 'Selecciona una dirección sugerida completa; debe incluir CP válido y coordenadas para el mapa.' : 'Selecciona una sugerencia para validar la ubicación y habilitar el mapa.');
      return !onSubmit;
    }
    setOperationalFeedback(supplyAddressInput, addressFeedback, 'ok', 'Dirección validada · coordenadas listas para mostrar este suministro en Leaflet.');
    return true;
  };

  const validateOperationalFields = (onSubmit = false) => {
    const service = String(servicioEl?.value || 'electricidad');
    const cupsOk = validateCupsInput(cupsInput, cupsFeedback, onSubmit && ['electricidad', 'gas', 'mixto'].includes(service));
    const gasCupsOk = validateCupsInput(cupsGasInput, cupsGasFeedback, false);
    const powerOk = validatePowerInput(onSubmit && ['electricidad', 'mixto'].includes(service));
    return cupsOk && gasCupsOk && powerOk && validateIbanInput() && validateSupplyAddress(onSubmit);
  };

  const validate = () => {
    let firstInvalid = null;
    let hasInvalid = false;
    requiredFields.forEach((field) => {
      const invalid = String(field.value || '').trim() === '';
      setFieldState(field, invalid);
      if (invalid) {
        hasInvalid = true;
        if (!firstInvalid) firstInvalid = field;
      }
    });
    if (hasInvalid) {
      if (errorText) errorText.textContent = 'Corrige los campos obligatorios marcados en rojo antes de guardar.';
      errorBox?.classList.remove('hidden');
      firstInvalid?.focus();
      return false;
    }
    errorBox?.classList.add('hidden');
    return true;
  };

  requiredFields.forEach((field) => {
    field.addEventListener('input', () => setFieldState(field, String(field.value || '').trim() === ''));
    field.addEventListener('blur', () => setFieldState(field, String(field.value || '').trim() === ''));
  });
  [cupsInput, cupsGasInput].forEach((input) => {
    input?.addEventListener('input', () => validateCupsInput(input, input === cupsInput ? cupsFeedback : cupsGasFeedback, false));
    input?.addEventListener('blur', () => validateCupsInput(input, input === cupsInput ? cupsFeedback : cupsGasFeedback, false));
  });
  potenciaInput?.addEventListener('input', () => validatePowerInput(false));
  potenciaInput?.addEventListener('blur', () => validatePowerInput(false));
  ibanContrato?.addEventListener('input', validateIbanInput);
  ibanContrato?.addEventListener('blur', validateIbanInput);
  supplyAddressInput?.addEventListener('input', invalidateSupplyAddress);
  [supplyZipInput, supplyCityInput, supplyProvinceInput].forEach((input) => input?.addEventListener('input', () => {
    invalidateSupplyAddress();
    updateCteZone();
  }));
  supplyAddressInput?.addEventListener('address:resolved', (event) => {
    const suggestion = event.detail?.suggestion || {};
    if (supplyAddressVerifiedInput) supplyAddressVerifiedInput.value = '1';
    updateCteZone();
    validateSupplyAddress(false);
  });
  updateCteZone();
  validateSupplyAddress(false);

  const clientOptionLabel = (client) => [client?.name, client?.documento, client?.phone, client?.email, client?.iban_cliente]
    .map((value) => String(value || '').trim()).filter(Boolean).join(' · ');
  const clientCatalogOptions = () => [{ label: 'Seleccionar cliente', value: '' }].concat(
    (Array.isArray(clients) ? clients : []).map((client) => ({
      label: clientOptionLabel(client) || ('Cliente #' + String(client?.id || '')),
      value: String(client?.id || ''),
    }))
  );

  const selectClient = (client, refreshCatalog = false) => {
    if (!client || !clienteSelect) return;
    const clientId = String(client.id || '');
    if (refreshCatalog && window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
      window.CoreSelect.setOptions(clienteSelect, clientCatalogOptions(), clientId);
    } else if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') {
      window.CoreSelect.setValue(clienteSelect, clientId);
    } else {
      if (refreshCatalog && !Array.from(clienteSelect.options || []).some((option) => String(option.value || '') === clientId)) {
        const option = document.createElement('option');
        option.value = clientId;
        option.textContent = clientOptionLabel(client);
        clienteSelect.appendChild(option);
      }
      clienteSelect.value = clientId;
    }
    if (clienteNombre) clienteNombre.value = String(client.name || '');
    if (clienteDoc) clienteDoc.value = String(client.documento || '');
    if (ibanContrato && !String(ibanContrato.value || '').trim() && String(client.iban_cliente || '').trim()) { ibanContrato.value = String(client.iban_cliente); refreshIbanDisplay(); }
    if (clientSelected) clientSelected.textContent = ['Cliente seleccionado:', client.name, client.documento, client.phone, client.email].filter(Boolean).join(' · ');
    setFieldState(clienteNombre, String(clienteNombre?.value || '').trim() === '');
  };

  // Iberlux permite que CAES y Fibra utilicen una comercializadora eléctrica
  // compatible. En NexGestion el catálogo histórico solo tiene una columna de
  // servicio, por eso aceptamos su tipo propio o electricidad.
  const carrierServicesForContract = (service) => ({
    gas: ['gas'], alarmas: ['alarmas'], fibra: ['fibra', 'electricidad'],
    caes: ['caes', 'electricidad'], mixto: ['electricidad'], electricidad: ['electricidad'],
  }[service] || ['electricidad']);
  const updateCarrierScope = (clearOutOfScope) => {
    const gerenciaId = String(gerenciaSelect?.value || '');
    const scopedIds = Array.isArray(carrierScopesByGerencia?.[gerenciaId])
      ? carrierScopesByGerencia[gerenciaId].map((id) => String(id)) : [];
    const restricted = scopedIds.length > 0;
    let hasHistoricMismatch = false;
    [comercializadoraSelect, comercializadoraGasSelect].forEach((select) => {
      if (!select) return;
      const selectedValue = String(select.value || '');
      const selectedOutsideScope = restricted && selectedValue !== '' && !scopedIds.includes(selectedValue);
      hasHistoricMismatch = hasHistoricMismatch || selectedOutsideScope;
      const visibleCatalog = (Array.isArray(carrierCatalog) ? carrierCatalog : []).filter((carrier) => {
        const carrierId = String(carrier?.id || '');
        const expectedServices = select === comercializadoraGasSelect ? ['gas'] : carrierServicesForContract(String(servicioEl?.value || 'electricidad'));
        const matchesService = expectedServices.includes(String(carrier?.servicio || ''));
        const scopeAllowed = !restricted || scopedIds.includes(carrierId) || (!clearOutOfScope && carrierId === selectedValue);
        return matchesService && scopeAllowed;
      });
      const nextValue = selectedOutsideScope && clearOutOfScope ? '' : selectedValue;
      const options = [{ label: 'Seleccionar', value: '', selected: nextValue === '' }].concat(visibleCatalog.map((carrier) => ({
        label: String(carrier?.nombre || 'Comercializadora'),
        value: String(carrier?.id || ''),
        selected: String(carrier?.id || '') === nextValue,
      })));
      if (window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
        window.CoreSelect.setOptions(select, options, nextValue);
      } else {
        select.innerHTML = '';
        options.forEach((option) => {
          const node = document.createElement('option');
          node.value = option.value;
          node.textContent = option.label;
          node.selected = !!option.selected;
          select.appendChild(node);
        });
        select.value = nextValue;
      }
    });
    if (!carrierScopeNotice) return;
    carrierScopeNotice.classList.remove('text-secondary', 'text-amber-700', 'text-emerald-700');
    if (!restricted) {
      carrierScopeNotice.textContent = gerenciaId ? 'Esta gerencia no tiene subgrupo configurado: se mantienen todas las comercializadoras activas.' : 'Selecciona una gerencia para aplicar, si existe, su subgrupo de comercializadoras.';
      carrierScopeNotice.classList.add('text-secondary');
    } else if (hasHistoricMismatch && !clearOutOfScope) {
      carrierScopeNotice.textContent = 'La comercializadora actual no pertenece al subgrupo de esta gerencia. Corrígela antes de guardar.';
      carrierScopeNotice.classList.add('text-amber-700');
    } else {
      carrierScopeNotice.textContent = 'Subgrupo activo: solo se muestran las ' + scopedIds.length + ' comercializadora(s) autorizada(s) para esta gerencia.';
      carrierScopeNotice.classList.add('text-emerald-700');
    }
  };

  const updateOwnerScope = (clearOutOfScope) => {
    if (!ownerSelect) return;
    const gerenciaId = String(gerenciaSelect?.value || '');
    const isScoped = gerenciaId !== '';
    const scopedOwners = Array.isArray(ownerOptionsByGerencia?.[gerenciaId]) ? ownerOptionsByGerencia[gerenciaId] : [];
    const availableOwners = isScoped ? scopedOwners : ownerCatalog;
    const selectedValue = String(ownerSelect.value || '');
    const selectedAvailable = selectedValue !== '' && availableOwners.some((owner) => String(owner?.id || '') === selectedValue);
    const preserveHistoric = isScoped && selectedValue !== '' && !selectedAvailable && !clearOutOfScope;
    const nextValue = isScoped && !selectedAvailable && clearOutOfScope ? '' : selectedValue;
    const visibleOwners = availableOwners.slice();
    if (preserveHistoric) {
      const existing = Array.from(ownerSelect.options || []).find((option) => String(option.value || '') === selectedValue);
      visibleOwners.unshift({ id: selectedValue, name: String(existing?.textContent || 'Comercial actual') + ' · fuera de gerencia' });
    }
    const options = [{ label: isScoped ? 'Seleccionar comercial' : 'Asignación automática', value: '', selected: nextValue === '' }].concat(visibleOwners.map((owner) => ({
      label: String(owner?.name || 'Comercial'), value: String(owner?.id || ''), selected: String(owner?.id || '') === nextValue,
    })));
    if (window.CoreSelect && typeof window.CoreSelect.setOptions === 'function') {
      window.CoreSelect.setOptions(ownerSelect, options, nextValue);
    } else {
      ownerSelect.innerHTML = '';
      options.forEach((option) => {
        const node = document.createElement('option');
        node.value = option.value;
        node.textContent = option.label;
        node.selected = !!option.selected;
        ownerSelect.appendChild(node);
      });
      ownerSelect.value = nextValue;
    }
    if (!ownerScopeNotice) return;
    ownerScopeNotice.classList.remove('text-secondary', 'text-amber-700', 'text-emerald-700');
    if (!isScoped) {
      ownerScopeNotice.textContent = 'Sin gerencia: puedes mantener el usuario actual o elegir cualquier comercial disponible.';
      ownerScopeNotice.classList.add('text-secondary');
    } else if (preserveHistoric) {
      ownerScopeNotice.textContent = 'El comercial actual no pertenece a esta gerencia. Selecciona uno de su equipo antes de guardar.';
      ownerScopeNotice.classList.add('text-amber-700');
    } else if (availableOwners.length === 0) {
      ownerScopeNotice.textContent = 'Esta gerencia no tiene miembros ni responsables disponibles para asignar el contrato.';
      ownerScopeNotice.classList.add('text-amber-700');
    } else {
      ownerScopeNotice.textContent = 'Equipo disponible: ' + availableOwners.length + ' comercial(es), responsable(s) o dirección de la gerencia.';
      ownerScopeNotice.classList.add('text-emerald-700');
    }
  };

  clienteSelect?.addEventListener('change', () => {
    const selectedId = String(clienteSelect.value || '');
    const selectedClient = (Array.isArray(clients) ? clients : []).find((client) => String(client?.id || '') === selectedId);
    if (selectedClient) {
      selectClient(selectedClient);
      return;
    }
    if (clienteNombre) clienteNombre.value = '';
    if (clienteDoc) clienteDoc.value = '';
    if (clientSelected) clientSelected.textContent = 'Selecciona o crea el cliente titular.';
    setFieldState(clienteNombre, true);
  });

  const closeClientCreate = () => {
    if (clientCreateModal && window.CorePines) window.CorePines.closeModal(clientCreateModal);
    clientCreateError?.classList.add('hidden');
  };
  const syncClientType = () => {
    const isCompany = String(clientType?.value || '') === 'empresa';
    clientPersonFields?.classList.toggle('hidden', isCompany);
    clientCompanyField?.classList.toggle('hidden', !isCompany);
    clientPersonFields?.querySelectorAll('input').forEach((input) => { input.disabled = isCompany; });
    clientCompanyField?.querySelectorAll('input').forEach((input) => { input.disabled = !isCompany; });
    clientRepresentativesField?.classList.toggle('hidden', !isCompany);
    clientRepresentativesField?.querySelectorAll('select').forEach((select) => { select.disabled = !isCompany; });
    const allowed = isCompany ? ['cif'] : ['dni', 'nie', 'passport'];
    if (clientDocumentType) {
      Array.from(clientDocumentType.options).forEach((option) => {
        option.disabled = !allowed.includes(String(option.value || ''));
        option.hidden = option.disabled;
      });
      if (!allowed.includes(String(clientDocumentType.value || ''))) clientDocumentType.value = allowed[0];
      if (window.CoreSelect && typeof window.CoreSelect.setValue === 'function') window.CoreSelect.setValue(clientDocumentType, String(clientDocumentType.value || allowed[0]));
    }
    const isNie = String(clientDocumentType?.value || '') === 'nie' && !isCompany;
    clientNationalityField?.classList.toggle('hidden', !isNie);
    clientNationalityField?.querySelectorAll('input').forEach((input) => { input.disabled = !isNie; });
    if (clientRepresentativesField && window.CoreSelect && typeof window.CoreSelect.sync === 'function') {
      window.CoreSelect.sync(clientRepresentativesField);
    }
  };
  clientCreateOpen?.addEventListener('click', () => {
    const seedName = String(clienteNombre?.value || '').trim().split(/\s+/);
    const first = clientCreateForm?.querySelector('input[name="first_name"]');
    const doc = clientCreateForm?.querySelector('input[name="dni"]');
    if (first && !first.value && seedName.length) first.value = seedName.shift() || '';
    if (doc && !doc.value && clienteDoc) doc.value = String(clienteDoc.value || '');
    syncClientType();
    if (clientCreateModal && window.CorePines) {
      if (window.CoreSelect) window.CoreSelect.mount(clientCreateModal);
      window.CorePines.openModal(clientCreateModal, { initialFocus: 'input[name="first_name"]' });
    }
  });
  clientType?.addEventListener('change', syncClientType);
  clientDocumentType?.addEventListener('change', syncClientType);
  syncClientType();
  clientCreateForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (clientCreateError) clientCreateError.classList.add('hidden');
    const submit = clientCreateForm.querySelector('button[type="submit"]');
    if (submit) submit.disabled = true;
    try {
      const response = await fetch('router.php?view=energia_contratos&action=create_contract_client&ajax=1', {
        method: 'POST', credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(clientCreateForm),
      });
      const result = await response.json();
      if (!response.ok || !result?.ok || !result?.client?.id) throw new Error(String(result?.error || 'No se pudo crear el cliente.'));
      const client = result.client;
      if (Array.isArray(clients) && !clients.some((item) => String(item?.id || '') === String(client.id))) clients.push(client);
      selectClient(client, true);
      closeClientCreate();
    } catch (error) {
      if (clientCreateError) { clientCreateError.textContent = error instanceof Error ? error.message : 'No se pudo crear el cliente.'; clientCreateError.classList.remove('hidden'); }
    } finally {
      if (submit) submit.disabled = false;
    }
  });

  const toggleByServicio = () => {
    const service = String(servicioEl?.value || 'electricidad');
    const showPrimaryAccess = service === 'electricidad' || service === 'gas' || service === 'mixto';
    if (tarifaAccesoWrap) tarifaAccesoWrap.classList.toggle('hidden', !showPrimaryAccess);
    if (tarifaGasAccesoWrap) tarifaGasAccesoWrap.classList.toggle('hidden', service !== 'mixto');
    if (tarifaLabel) tarifaLabel.textContent = service === 'gas' ? 'Tarifa (Gas)' : 'Tarifa (Luz)';
    if (tarifaAccesoSelect) {
      const allowedAccessServices = service === 'gas' ? ['gas'] : ['electricidad', 'mixto'];
      Array.from(tarifaAccesoSelect.options).forEach((option) => {
        if (!option.value) return;
        const services = typeof option.getAttribute === 'function'
          ? String(option.getAttribute('data-energia-access-services') || '')
          : '';
        const allowed = services.split(',').some((item) => allowedAccessServices.includes(item));
        option.hidden = !allowed;
        option.disabled = !allowed;
      });
      const selected = tarifaAccesoSelect.options[tarifaAccesoSelect.selectedIndex];
      if (selected?.disabled) tarifaAccesoSelect.value = '';
    }
    if (cupsWrap && cupsLabel && cupsInput) {
      const showCups = service === 'electricidad' || service === 'gas' || service === 'mixto';
      cupsWrap.classList.toggle('hidden', !showCups);
      cupsInput.disabled = !showCups;
      cupsLabel.textContent = service === 'gas' ? 'CUPS (Gas)' : 'CUPS (Luz)';
    }
    if (cupsGasWrap && cupsGasInput) {
      const showGasCups = service === 'mixto';
      cupsGasWrap.classList.toggle('hidden', !showGasCups);
      cupsGasInput.disabled = !showGasCups;
    }
    if (potenciaWrap) {
      const showPotencia = service === 'electricidad' || service === 'mixto';
      potenciaWrap.classList.toggle('hidden', !showPotencia);
      const input = potenciaWrap.querySelector('input[name="potencia"]');
      if (input) input.disabled = !showPotencia;
    }
    if (potenciaGasWrap && potenciaGasInput) {
      const showPotenciaGas = service === 'gas' || service === 'mixto';
      potenciaGasWrap.classList.toggle('hidden', !showPotenciaGas);
      potenciaGasInput.disabled = !showPotenciaGas;
    }
    if (tarifaGasWrap && tarifaGasInput) {
      const showTarifaGas = service === 'gas' || service === 'mixto';
      tarifaGasWrap.classList.toggle('hidden', !showTarifaGas);
      tarifaGasInput.disabled = !showTarifaGas;
      if (tarifaGasSelect) tarifaGasSelect.disabled = !showTarifaGas;
    }
    if (comercializadoraGasWrap && comercializadoraGasSelect) {
      const showComercializadoraGas = service === 'mixto';
      comercializadoraGasWrap.classList.toggle('hidden', !showComercializadoraGas);
      comercializadoraGasSelect.disabled = !showComercializadoraGas;
    }
    if (lineaWrap && lineaLabel) {
      const showLinea = service === 'movil' || service === 'fibra';
      lineaWrap.classList.toggle('hidden', !showLinea);
      const input = lineaWrap.querySelector('input[name="linea_servicio"]');
      if (input) input.disabled = !showLinea;
      lineaLabel.textContent = service === 'fibra' ? 'Linea / CTO' : 'Linea movil';
    }
    form.querySelectorAll('[data-servicio-only]').forEach((el) => {
      const only = String(el.getAttribute('data-servicio-only') || '').split(',').map((v) => v.trim()).filter(Boolean);
      const show = only.length === 0 || only.includes(service);
      el.classList.toggle('hidden', !show);
      el.querySelectorAll('input,select,textarea').forEach((field) => {
        field.disabled = !show;
      });
    });
    updateCarrierScope(true);
    syncTariffOptions();
    validateOperationalFields(false);
  };
  const syncTariffOptions = () => {
    const service = String(servicioEl?.value || 'electricidad');
    const allowedFor = (tariffType, gas) => {
      if (gas) return tariffType === 'gas';
      if (service === 'mixto') return tariffType === 'electricidad';
      if (service === 'caes' || service === 'fibra') return tariffType === service || tariffType === 'electricidad';
      return tariffType === service;
    };
    const sync = (select, carrierSelect, hiddenText, gas) => {
      if (!select) return;
      const carrierId = String(carrierSelect?.value || '');
      Array.from(select.options).forEach((option) => {
        if (!option.value) return;
        const carrier = typeof option.getAttribute === 'function' ? String(option.getAttribute('data-carrier') || '') : '';
        const tariffService = typeof option.getAttribute === 'function' ? String(option.getAttribute('data-service') || '') : '';
        const matchesCarrier = carrierId !== '' && carrier === carrierId;
        const matchesService = allowedFor(tariffService, gas);
        option.hidden = !(matchesCarrier && matchesService);
        option.disabled = !(matchesCarrier && matchesService);
      });
      const selected = select.options[select.selectedIndex];
      if (selected?.value && !selected.disabled && hiddenText) {
        const label = typeof selected.getAttribute === 'function' ? selected.getAttribute('data-label') : '';
        hiddenText.value = String(label || selected.textContent || '').split(' · ')[0].trim();
      }
    };
    sync(tarifaSelect, comercializadoraSelect, tarifaText, false);
    sync(tarifaGasSelect, service === 'mixto' ? comercializadoraGasSelect : comercializadoraSelect, tarifaGasText, true);
    const carrierId = String(comercializadoraSelect?.value || '');
    const carrier = (Array.isArray(carrierCatalog) ? carrierCatalog : []).find((item) => String(item?.id || '') === carrierId);
    const days = Number.parseInt(String(carrier?.retro_comision_dias || ''), 10);
    const retroText = Number.isFinite(days) && days > 0 ? `Quedan ${days} días` : 'Sin período';
    if (retrocomisionInput) retrocomisionInput.value = Number.isFinite(days) && days > 0 ? String(days) : 'sin_periodo';
    if (retrocomisionDisplay) retrocomisionDisplay.textContent = retroText;
  };
  [tarifaSelect, tarifaGasSelect].forEach((select) => select?.addEventListener('change', syncTariffOptions));
  comercializadoraSelect?.addEventListener('change', syncTariffOptions);
  comercializadoraGasSelect?.addEventListener('change', syncTariffOptions);
  gerenciaSelect?.addEventListener('change', () => {
    updateOwnerScope(true);
    updateCarrierScope(true);
    syncTariffOptions();
  });
  // El select de tipo es deliberadamente nativo: la vista debe reaccionar
  // inmediatamente y no debe retener opciones de otro suministro. La
  // delegación cubre también cambios emitidos por HTMX.
  servicioEl?.addEventListener('change', toggleByServicio);
  form.addEventListener('change', (event) => {
    if (event.target === servicioEl) toggleByServicio();
  });
  updateOwnerScope(false);
  updateCarrierScope(false);
  toggleByServicio();

  form.addEventListener('submit', (event) => {
    const ok = validate();
    const operationalOk = validateOperationalFields(true);
    const needsOwner = ownerSelect && String(gerenciaSelect?.value || '') !== '';
    const ownerInvalid = !!needsOwner && String(ownerSelect?.value || '') === '';
    if (ownerInvalid) {
      if (errorText) errorText.textContent = 'Selecciona un comercial perteneciente a la gerencia antes de guardar.';
      errorBox?.classList.remove('hidden');
      ownerSelect?.focus();
    }
    if (!operationalOk && !ownerInvalid) {
      if (errorText) errorText.textContent = 'Revisa los datos de CUPS, potencia o IBAN marcados en rojo antes de guardar.';
      errorBox?.classList.remove('hidden');
      form.querySelector('[aria-invalid="true"]')?.focus();
    }
    if (!ok || !operationalOk || ownerInvalid) {
      event.preventDefault();
      event.stopPropagation();
    }
  });
})();
</script>
