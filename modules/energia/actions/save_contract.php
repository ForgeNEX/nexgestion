<?php
require_once __DIR__ . '/_guard.php';
$isCreateAction = defined('ENERGIA_CONTRACT_CREATE_ACTION') && ENERGIA_CONTRACT_CREATE_ACTION === true;
$requestedContractId = (int) ($_POST['id'] ?? 0);
if (($isCreateAction && $requestedContractId > 0) || (!$isCreateAction && $requestedContractId <= 0)) {
    return ['ok' => false, 'error' => $isCreateAction
        ? 'La acción de alta no puede modificar un contrato existente.'
        : 'La acción de edición requiere un contrato existente.'];
}
$guard = energia_action_bootstrap(__FILE__, [$isCreateAction ? 'energia_contratos.crear' : 'energia_contratos.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../../../src/Modulos/GestorModulos.php';
use App\Modulos\GestorModulos;

if (!energia_db_has_tables($pdo)) {
    return ['ok' => false, 'error' => 'El modulo no esta instalado.'];
}

$id = $requestedContractId;
$renewFromId = $id > 0 ? 0 : (int) ($_POST['renew_from'] ?? 0);
$contratoRef = trim((string) ($_POST['contrato_ref'] ?? ''));
$clienteNombre = trim((string) ($_POST['cliente_nombre'] ?? ''));
$clientId = (int) ($_POST['client_id'] ?? 0);
if ($contratoRef === '' || $clienteNombre === '') {
    return ['ok' => false, 'error' => 'Referencia y cliente son obligatorios.'];
}

$servicios = energia_service_keys();
$servicio = in_array((string)($_POST['servicio'] ?? ''), $servicios, true) ? (string)$_POST['servicio'] : 'electricidad';
$serviceFieldsConfig = energia_service_fields_config($pdo);

$estadosDisponibles = array_map(
    static fn(array $e): string => (string) ($e['clave'] ?? ''),
    array_filter(energia_estados($pdo), static fn(array $e): bool => (int) ($e['activo'] ?? 0) === 1)
);
$estadoReq = strtolower(trim((string) ($_POST['estado'] ?? 'borrador')));
$estado = in_array($estadoReq, $estadosDisponibles, true) ? $estadoReq : ((isset($estadosDisponibles[0]) && $estadosDisponibles[0] !== '') ? $estadosDisponibles[0] : 'borrador');
$actorId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$groupId = isset($_SESSION['group_id']) ? (int) $_SESSION['group_id'] : null;
$actorId = (int) ($GLOBALS['current_user_id'] ?? $actorId ?? 0);
$groupId = (int) ($GLOBALS['current_group_id'] ?? $groupId ?? 0);
if ($id > 0 && !energia_contract_is_accessible($pdo, $id, $actorId, $groupId ?: null, false)) {
    return ['ok' => false, 'error' => 'Contrato no encontrado o fuera de tu alcance.'];
}
if ($renewFromId > 0 && !energia_contract_is_accessible($pdo, $renewFromId, $actorId, $groupId ?: null, false)) {
    return ['ok' => false, 'error' => 'El contrato de origen no existe o queda fuera de tu alcance.'];
}
$moduleManager = new GestorModulos($pdo, dirname(__DIR__, 3));
$can = static function (string $perm) use ($moduleManager, $groupId): bool { return $moduleManager->tienePermiso('energia', $perm, $groupId); };

$datos = [
    'cte_zona' => trim((string) ($_POST['cte_zona'] ?? '')),
    'cte_db_he' => trim((string) ($_POST['cte_db_he'] ?? '')),
    'dir_suministro_1' => trim((string) ($_POST['dir_suministro_1'] ?? '')),
    'dir_suministro_2' => trim((string) ($_POST['dir_suministro_2'] ?? '')),
    'supply_latitude' => trim((string) ($_POST['supply_latitude'] ?? '')),
    'supply_longitude' => trim((string) ($_POST['supply_longitude'] ?? '')),
    'supply_address_verified' => (string) ($_POST['supply_address_verified'] ?? '') === '1' ? '1' : '0',
    'cp' => trim((string) ($_POST['cp'] ?? '')),
    'ciudad' => trim((string) ($_POST['ciudad'] ?? '')),
    'provincia' => trim((string) ($_POST['provincia'] ?? '')),
    'tarifa_comercial' => trim((string) ($_POST['tarifa_comercial'] ?? '')),
    'retrocomision' => trim((string) ($_POST['retrocomision'] ?? 'sin_periodo')),
    // Campos propios de Iberlux: se activan exclusivamente por tipo de
    // contrato en el formulario, pero se conservan en el expediente.
    'tipo_suministro' => trim((string) ($_POST['tarifa'] ?? '')),
    'tipo_suministro_gas' => trim((string) ($_POST['tarifa_gas'] ?? '')),
    'num_contrato_fibra' => trim((string) ($_POST['num_contrato_fibra'] ?? '')),
    'referencia_alarma' => trim((string) ($_POST['referencia_alarma'] ?? '')),
    'superficie_m2' => trim((string) ($_POST['superficie_m2'] ?? '')),
    'anio_construccion' => trim((string) ($_POST['anio_construccion'] ?? '')),
    'motivo_aislamiento' => trim((string) ($_POST['motivo_aislamiento'] ?? '')),
    'consumo_gas_kwh' => trim((string) ($_POST['consumo_gas_kwh'] ?? '')),
    'sevilla_energia' => strtolower(trim((string) ($_POST['sevilla_energia'] ?? ''))) === 'si' ? 'si' : 'no',
    'fecha_vencimiento_comercial' => trim((string) ($_POST['fecha_vencimiento_comercial'] ?? '')),
    'mantenimiento' => strtolower(trim((string) ($_POST['mantenimiento'] ?? ''))) === 'si' ? 'si' : 'no',
    'cambio_titular' => strtolower(trim((string) ($_POST['cambio_titular'] ?? 'no'))) === 'si' ? 'si' : 'no',
    'nuevo_suministro' => strtolower(trim((string) ($_POST['nuevo_suministro'] ?? 'no'))) === 'si' ? 'si' : 'no',
    'cambio_potencia' => strtolower(trim((string) ($_POST['cambio_potencia'] ?? 'no'))) === 'si' ? 'si' : 'no',
    'factura_electronica' => strtolower(trim((string) ($_POST['factura_electronica'] ?? 'no'))) === 'si' ? 'si' : 'no',
    'autoconsumo' => strtolower(trim((string) ($_POST['autoconsumo'] ?? 'no'))) === 'si' ? 'si' : 'no',
    'iban_contrato' => trim((string) ($_POST['iban_contrato'] ?? '')),
    'notas' => trim((string) ($_POST['notas'] ?? '')),
];

// No permitimos direcciones escritas libremente: deben provenir de la
// sugerencia geocodificada del core para que el detalle pueda abrir Leaflet.
if ($datos['dir_suministro_1'] === '' || $datos['cp'] === '' || $datos['ciudad'] === '' || $datos['provincia'] === '') {
    return ['ok' => false, 'error' => 'Selecciona una dirección física completa: calle, código postal, ciudad y provincia.'];
}
if (!energia_supply_coordinates_are_valid($datos['supply_latitude'], $datos['supply_longitude']) || $datos['supply_address_verified'] !== '1') {
    return ['ok' => false, 'error' => 'La dirección del suministro debe seleccionarse de las sugerencias para validar su ubicación en el mapa.'];
}
if (!preg_match('/^\d{5}$/', $datos['cp'])) {
    return ['ok' => false, 'error' => 'El código postal del suministro debe tener cinco dígitos.'];
}
$datos['cte_zona'] = energia_cte_zone_for_location($datos['ciudad'], $datos['provincia']);
$datos['cte_db_he'] = $datos['cte_zona'] !== '' ? 'CTE DB-HE' : '';

$datos['iban_contrato'] = energia_normalize_iban($datos['iban_contrato']);
if (!energia_iban_is_valid($datos['iban_contrato'])) {
    return ['ok' => false, 'error' => 'El IBAN del contrato no es válido. Revisa la cuenta de domiciliación del suministro.'];
}

$dynInput = $_POST['dyn_fields'] ?? [];
$serviceFieldsValues = [];
if (is_array($dynInput)) {
    foreach ($servicios as $svc) {
        $defs = $serviceFieldsConfig[$svc] ?? [];
        $svcInput = $dynInput[$svc] ?? [];
        if (!is_array($defs) || !is_array($svcInput)) {
            continue;
        }
        foreach ($defs as $def) {
            if (!is_array($def)) {
                continue;
            }
            $key = strtolower(trim((string) ($def['key'] ?? '')));
            if ($key === '' || !array_key_exists($key, $svcInput)) {
                continue;
            }
            $serviceFieldsValues[$svc][$key] = trim((string) $svcInput[$key]);
        }
    }
}
if (!empty($serviceFieldsValues)) {
    $datos['service_fields'] = $serviceFieldsValues;
}

// En el alta FilePond envía multipart normal. Se valida antes de insertar y se
// mueve después a la carpeta elFinder contract/<id>, cuando ya existe el ID.
$docs = [];
$uploadedDocuments = [];
try {
    $pendingContractUploads = $id === 0 ? energia_pending_contract_uploads($_FILES['contract_documents'] ?? []) : [];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => $e->getMessage()];
}

$data = [
    'contrato_ref' => $contratoRef,
    'referencia_externa' => trim((string)($_POST['referencia_externa'] ?? '')),
    'referencia_comercializadora' => trim((string)($_POST['referencia_comercializadora'] ?? '')),
    'client_id' => $clientId > 0 ? $clientId : null,
    'cliente_nombre' => $clienteNombre,
    'cliente_doc' => trim((string)($_POST['cliente_doc'] ?? '')),
    'cups' => trim((string)($_POST['cups'] ?? '')),
    'cups_gas' => trim((string)($_POST['cups_gas'] ?? '')),
    'potencia' => trim((string)($_POST['potencia'] ?? '')),
    'potencia_gas' => trim((string)($_POST['potencia_gas'] ?? '')),
    'tarifa' => trim((string)($_POST['tarifa'] ?? '')),
    'tarifa_gas' => trim((string)($_POST['tarifa_gas'] ?? '')),
    'servicio' => $servicio,
    'estado' => $estado,
    'comercializadora_id' => (int)($_POST['comercializadora_id'] ?? 0) ?: null,
    'comercializadora_gas_id' => (int)($_POST['comercializadora_gas_id'] ?? 0) ?: null,
    'gerencia_id' => (int)($_POST['gerencia_id'] ?? 0) ?: null,
    'comision_estimada' => round((float)($_POST['comision_estimada'] ?? 0), 2),
    'bonus_estimado' => round((float)($_POST['bonus_estimado'] ?? 0), 2),
    'comision_pagada_comercializadora' => (int)($_POST['comision_pagada_comercializadora'] ?? 0) === 1 ? 1 : 0,
    'fecha_alta' => trim((string)($_POST['fecha_alta'] ?? '')) ?: null,
    'fecha_activacion' => trim((string)($_POST['fecha_activacion'] ?? '')) ?: null,
    'fecha_baja' => trim((string)($_POST['fecha_baja'] ?? '')) ?: null,
    'fecha_cancelacion' => trim((string)($_POST['fecha_cancelacion'] ?? '')) ?: null,
    'fecha_pago_comercializadora' => trim((string)($_POST['fecha_pago_comercializadora'] ?? '')) ?: null,
];

$data['cups'] = energia_normalize_supply_code($data['cups']);
$data['cups_gas'] = energia_normalize_supply_code($data['cups_gas']);
$data['potencia'] = energia_normalize_power($data['potencia']);

// Reglas de captura de Iberlux. Además de la guía visual del formulario, se
// validan aquí para que una petición manual no pueda guardar datos erróneos.
// En edición sin permiso de datos sensibles los CUPS existentes se preservan
// más abajo, por lo que no se intenta validar un valor que no se ha mostrado.
$canValidateSupplyData = $id === 0 || $can('energia_contratos.ver_datos_sensibles');
if ($canValidateSupplyData) {
    $requiresPrimaryCups = in_array($servicio, ['electricidad', 'gas', 'mixto'], true);
    if ($requiresPrimaryCups && $data['cups'] === '') {
        return ['ok' => false, 'error' => 'El CUPS es obligatorio para este tipo de contrato.'];
    }
    if (!energia_cups_is_valid($data['cups'])) {
        return ['ok' => false, 'error' => 'El CUPS debe comenzar por ES y tener entre 18 y 20 caracteres.'];
    }
    if (!energia_cups_is_valid($data['cups_gas'])) {
        return ['ok' => false, 'error' => 'El CUPS de gas debe comenzar por ES y tener entre 18 y 20 caracteres.'];
    }
}

if (in_array($servicio, ['electricidad', 'mixto'], true) && !energia_power_is_valid($data['potencia'])) {
    return ['ok' => false, 'error' => 'La potencia es obligatoria y debe tener formato X.XXX (por ejemplo, 4.600).'];
}

$supportsTariffRefs = energia_table_has_column($pdo, 'mod_energia_contratos', 'tarifa_id');
if ($supportsTariffRefs) {
    $data['tarifa_id'] = (int) ($_POST['tarifa_id'] ?? 0) ?: null;
    $data['tarifa_gas_id'] = (int) ($_POST['tarifa_gas_id'] ?? 0) ?: null;
    $validateTariff = static function (?int $tariffId, string $expectedService, ?int $expectedCarrier) use ($pdo): ?array {
        if (!$tariffId) return null;
        $stmt = $pdo->prepare('SELECT id, nombre FROM mod_energia_tarifas WHERE id = ? AND tipo_suministro = ? AND activa = 1' . ($expectedCarrier ? ' AND comercializadora_id = ?' : ''));
        $stmt->execute($expectedCarrier ? [$tariffId, $expectedService, $expectedCarrier] : [$tariffId, $expectedService]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    };
    $primaryService = $servicio === 'mixto' ? 'electricidad' : $servicio;
    if ($data['tarifa_id'] && !$validateTariff($data['tarifa_id'], $primaryService, $data['comercializadora_id'])) {
        return ['ok' => false, 'error' => 'La tarifa principal no corresponde al suministro o comercializadora seleccionados.'];
    }
    if ($data['tarifa_gas_id']) {
        $gasCarrier = $servicio === 'mixto' ? $data['comercializadora_gas_id'] : $data['comercializadora_id'];
        if (!$validateTariff($data['tarifa_gas_id'], 'gas', $gasCarrier)) {
            return ['ok' => false, 'error' => 'La tarifa de gas no corresponde al suministro o comercializadora seleccionados.'];
        }
    }
}
$supportsLegacyOperational = energia_table_has_column($pdo, 'mod_energia_contratos', 'tipo_suministro');
if ($supportsLegacyOperational) {
    foreach (['tipo_suministro', 'tipo_suministro_gas', 'num_contrato_fibra', 'referencia_alarma', 'direccion_gas', 'segunda_direccion_gas', 'codigo_postal_gas', 'ciudad_gas', 'provincia_gas', 'sevilla_energia', 'retrocomision_dias', 'retrocomision_dias_gas', 'urgente_at', 'fecha_real_entrada', 'fecha_ultima_entrada_valida'] as $field) {
        $data[$field] = ($datos[$field] ?? '') !== '' ? $datos[$field] : null;
    }
}

foreach (['comercializadora_id', 'comercializadora_gas_id'] as $carrierField) {
    $selectedCarrierId = (int) ($data[$carrierField] ?? 0);
    if ($selectedCarrierId > 0 && !energia_gerencia_allows_comercializadora($pdo, isset($data['gerencia_id']) ? (int) $data['gerencia_id'] : null, $selectedCarrierId)) {
        return ['ok' => false, 'error' => 'La comercializadora seleccionada no está autorizada para la gerencia elegida.'];
    }
}

$requestedOwnerId = max(0, (int) ($_POST['owner_user_id'] ?? 0));
$ownerExists = static function (int $userId) use ($pdo): bool {
    if ($userId <= 0) {
        return false;
    }
    try {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
};
$ownerBelongsToGerencia = static function (int $userId, ?int $gerenciaId) use ($pdo): bool {
    if ($userId <= 0 || !$gerenciaId || $gerenciaId <= 0) {
        return true;
    }
    try {
        $hasDirector = energia_table_has_column($pdo, 'mod_energia_gerencias', 'director_user_id');
        $sql = 'SELECT 1 FROM mod_energia_gerencias g LEFT JOIN mod_energia_gerencia_miembros gm ON gm.gerencia_id = g.id WHERE g.id = ? AND (gm.user_id = ? OR g.manager_user_id = ?' . ($hasDirector ? ' OR g.director_user_id = ?' : '') . ') LIMIT 1';
        $params = [$gerenciaId, $userId, $userId];
        if ($hasDirector) {
            $params[] = $userId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
};
$contractAutomationSettings = energia_contract_automation_settings($pdo);
if (!$can('energia_contratos.ver_datos_sensibles')) { $data['cups'] = null; $data['cups_gas'] = null; }
if (!$can('energia_contratos.ver_comisiones')) { $data['comision_estimada'] = 0.0; $data['bonus_estimado'] = 0.0; $data['comision_pagada_comercializadora'] = 0; $data['fecha_pago_comercializadora'] = null; }
$commissionCatalogApplied = null;
if (isset($_POST['aplicar_comision_catalogo'])) {
    if (!$can('energia_contratos.ver_comisiones')) {
        return ['ok' => false, 'error' => 'No tienes permiso para aplicar una configuración de comisión.'];
    }
    $commissionCarrierId = (int) ($data['comercializadora_id'] ?? 0) ?: null;
    $commissionTariffId = $servicio === 'gas'
        ? ((int) ($data['tarifa_gas_id'] ?? 0) ?: null)
        : ((int) ($data['tarifa_id'] ?? 0) ?: null);
    $commissionCatalogApplied = energia_commission_catalog_match($pdo, $commissionCarrierId, $commissionTariffId);
    if ($commissionCatalogApplied === null) {
        return ['ok' => false, 'error' => 'No hay una configuración de comisión activa para la comercializadora y tarifa seleccionadas.'];
    }
    $data['comision_estimada'] = round((float) ($commissionCatalogApplied['importe_bruto_iberlux'] ?? 0), 2);
    $datos['comision_catalogo'] = [
        'configuracion_id' => (int) $commissionCatalogApplied['id'],
        'comercializadora_id' => (int) $commissionCatalogApplied['comercializadora_id'],
        'tarifa_id' => $commissionCatalogApplied['tarifa_id'] !== null ? (int) $commissionCatalogApplied['tarifa_id'] : null,
        'importe_bruto' => $data['comision_estimada'],
        'aplicado_at' => date('c'),
    ];
}

try {
    if ($id > 0) {
        $currentStmt = $pdo->prepare('SELECT client_id, owner_user_id, contrato_ref, cliente_nombre, estado, gerencia_id, servicio, referencia_externa, referencia_comercializadora, tarifa, tarifa_gas, comercializadora_id, comercializadora_gas_id, fecha_alta, fecha_activacion, fecha_baja, fecha_cancelacion, cups, cups_gas, cliente_doc, comision_estimada, bonus_estimado, comision_pagada_comercializadora, fecha_pago_comercializadora, datos_json FROM mod_energia_contratos WHERE id = ? AND ' . energia_contract_active_where($pdo, '') . ' LIMIT 1');
        $currentStmt->execute([$id]);
        $current = $currentStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        if (!$current) {
            return ['ok' => false, 'error' => 'Contrato no encontrado.'];
        }
        if ($commissionCatalogApplied !== null && energia_table_exists($pdo, 'mod_energia_liquidacion_items')) {
            $liquidationItemStmt = $pdo->prepare('SELECT 1 FROM mod_energia_liquidacion_items WHERE contrato_id = ? LIMIT 1');
            $liquidationItemStmt->execute([$id]);
            if ($liquidationItemStmt->fetchColumn()) {
                return ['ok' => false, 'error' => 'No se puede aplicar el catálogo: el contrato ya participa en una liquidación.'];
            }
        }
        $resolvedClientId = energia_sync_client_from_contract($pdo, $data, $datos, $clientId > 0 ? $clientId : (int) ($current['client_id'] ?? 0));
        $data['client_id'] = $resolvedClientId;
        $currentOwnerId = (int) ($current['owner_user_id'] ?? 0);
        $data['owner_user_id'] = $currentOwnerId > 0 ? $currentOwnerId : $actorId;
        if ($can('energia_contratos.reasignar_gerencia') && $requestedOwnerId > 0) {
            if (!$ownerExists($requestedOwnerId)) {
                return ['ok' => false, 'error' => 'El comercial seleccionado ya no está disponible.'];
            }
            $data['owner_user_id'] = $requestedOwnerId;
        }
        // Estado, gerencia, bajas y liquidación no son parte del alta Iberlux.
        // Se administran desde sus flujos específicos y se preservan al editar
        // el expediente desde este formulario reducido.
        $data['estado'] = (string) ($current['estado'] ?? $data['estado']);
        $data['gerencia_id'] = $current['gerencia_id'] !== null ? (int) $current['gerencia_id'] : null;
        foreach (['comision_estimada', 'bonus_estimado', 'comision_pagada_comercializadora', 'fecha_alta', 'fecha_baja', 'fecha_pago_comercializadora'] as $preservedField) {
            $data[$preservedField] = $current[$preservedField] ?? $data[$preservedField];
        }
        foreach (['comercializadora_id', 'comercializadora_gas_id'] as $carrierField) {
            $selectedCarrierId = (int) ($data[$carrierField] ?? 0);
            if ($selectedCarrierId > 0 && !energia_gerencia_allows_comercializadora($pdo, isset($data['gerencia_id']) ? (int) $data['gerencia_id'] : null, $selectedCarrierId)) {
                return ['ok' => false, 'error' => 'La comercializadora seleccionada no está autorizada para la gerencia elegida.'];
            }
        }
        $gerenciaChanged = (int) ($current['gerencia_id'] ?? 0) !== (int) ($data['gerencia_id'] ?? 0);
        if ($can('energia_contratos.reasignar_gerencia') && ($requestedOwnerId > 0 || $gerenciaChanged) && !$ownerBelongsToGerencia((int) $data['owner_user_id'], isset($data['gerencia_id']) ? (int) $data['gerencia_id'] : null)) {
            return ['ok' => false, 'error' => 'El comercial debe pertenecer a la gerencia seleccionada.'];
        }
        if (!$can('energia_contratos.ver_datos_sensibles') && isset($current['cups'])) { $data['cups'] = (string) $current['cups']; $data['cups_gas'] = (string) ($current['cups_gas'] ?? ''); }
        $supportsDuplicateBlock = energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado');
        $duplicateFieldsChanged = energia_normalize_supply_code((string) ($current['cups'] ?? '')) !== energia_normalize_supply_code((string) ($data['cups'] ?? ''))
            || energia_normalize_supply_code((string) ($current['cups_gas'] ?? '')) !== energia_normalize_supply_code((string) ($data['cups_gas'] ?? ''))
            || energia_normalize_supply_code((string) ($current['cliente_doc'] ?? '')) !== energia_normalize_supply_code((string) ($data['cliente_doc'] ?? ''));
        $currentDatos = json_decode((string) ($current['datos_json'] ?? ''), true);
        $currentDatos = is_array($currentDatos) ? $currentDatos : [];
        foreach (['service_fields', 'tipo_suministro', 'tipo_suministro_gas', 'num_contrato_fibra', 'referencia_alarma', 'direccion_gas', 'segunda_direccion_gas', 'codigo_postal_gas', 'ciudad_gas', 'provincia_gas', 'sevilla_energia', 'retrocomision', 'fecha_vencimiento_comercial', 'retrocomision_dias', 'retrocomision_dias_gas', 'urgente_at', 'fecha_real_entrada', 'fecha_ultima_entrada_valida', 'superficie_m2', 'anio_construccion', 'zona_climatica', 'motivo_aislamiento', 'consumo_anual_kwh', 'consumo_gas_kwh'] as $legacyDataKey) {
            if (!array_key_exists($legacyDataKey, $datos) && array_key_exists($legacyDataKey, $currentDatos)) {
                $datos[$legacyDataKey] = $currentDatos[$legacyDataKey];
            }
        }
        $mergedDocPaths = [];
        if (isset($currentDatos['documentos']) && is_array($currentDatos['documentos'])) {
            $mergedDocPaths = array_values(array_filter(array_map(static fn($value): string => trim((string) $value), $currentDatos['documentos']), static fn(string $value): bool => $value !== ''));
        }
        if (!empty($docs ?? [])) {
            $mergedDocPaths = array_values(array_unique(array_merge($mergedDocPaths, array_values($docs))));
        }
        if ($mergedDocPaths !== []) {
            $datos['documentos'] = $mergedDocPaths;
        } else {
            unset($datos['documentos']);
        }
        $data['datos_json'] = json_encode($datos, JSON_UNESCAPED_UNICODE);
        $sql = 'UPDATE mod_energia_contratos SET contrato_ref=:contrato_ref, referencia_externa=:referencia_externa, referencia_comercializadora=:referencia_comercializadora, client_id=:client_id, cliente_nombre=:cliente_nombre, cliente_doc=:cliente_doc, cups=:cups, cups_gas=:cups_gas, potencia=:potencia, potencia_gas=:potencia_gas, tarifa=:tarifa, tarifa_gas=:tarifa_gas' . ($supportsTariffRefs ? ', tarifa_id=:tarifa_id, tarifa_gas_id=:tarifa_gas_id' : '') . ($supportsLegacyOperational ? ', tipo_suministro=:tipo_suministro, tipo_suministro_gas=:tipo_suministro_gas, num_contrato_fibra=:num_contrato_fibra, referencia_alarma=:referencia_alarma, direccion_gas=:direccion_gas, segunda_direccion_gas=:segunda_direccion_gas, codigo_postal_gas=:codigo_postal_gas, ciudad_gas=:ciudad_gas, provincia_gas=:provincia_gas, sevilla_energia=:sevilla_energia, retrocomision_dias=:retrocomision_dias, retrocomision_dias_gas=:retrocomision_dias_gas, urgente_at=:urgente_at, fecha_real_entrada=:fecha_real_entrada, fecha_ultima_entrada_valida=:fecha_ultima_entrada_valida' : '') . ', servicio=:servicio, estado=:estado, comercializadora_id=:comercializadora_id, comercializadora_gas_id=:comercializadora_gas_id, gerencia_id=:gerencia_id, owner_user_id=:owner_user_id, comision_estimada=:comision_estimada, bonus_estimado=:bonus_estimado, comision_pagada_comercializadora=:comision_pagada_comercializadora, fecha_alta=:fecha_alta, fecha_activacion=:fecha_activacion, fecha_baja=:fecha_baja, fecha_cancelacion=:fecha_cancelacion, fecha_pago_comercializadora=:fecha_pago_comercializadora, datos_json=:datos_json, fecha_ultimo_cambio=CURRENT_TIMESTAMP WHERE id=:id AND ' . energia_contract_active_where($pdo, '');
        $stmt = $pdo->prepare($sql);
        $stmt->execute($data + ['id' => $id]);
        if (!empty($uploadedDocuments ?? [])) {
            $documentNames = array_values(array_filter(array_map(static fn(array $document): string => trim((string) ($document['original_name'] ?? '')), $uploadedDocuments), static fn(string $value): bool => $value !== ''));
            $documentLinks = array_values(array_filter(array_map(static function (array $document): array {
                $path = trim((string) ($document['path'] ?? ''));
                $label = trim((string) ($document['original_name'] ?? ''));
                if ($path === '') {
                    return [];
                }
                return [
                    'label' => $label !== '' ? $label : basename($path),
                    'path' => $path,
                ];
            }, $uploadedDocuments), static fn(array $document): bool => $document !== []));
            energia_event($pdo, $id, 'documentos_adjuntados', count($uploadedDocuments) . ' documento(s) añadidos al expediente', $actorId, [
                'count' => count($uploadedDocuments),
                'documents' => array_slice($documentNames, 0, 6),
                'document_links' => array_slice($documentLinks, 0, 6),
            ]);
        }
        $changes = energia_diff_summary($current, $data, [
            'servicio' => 'Servicio',
            'estado' => 'Estado',
            'gerencia_id' => 'Gerencia',
            'client_id' => 'Cliente CRM',
            'referencia_externa' => 'Ref. externa',
            'referencia_comercializadora' => 'Ref. comercializadora',
            'tarifa' => 'Tarifa luz',
            'tarifa_gas' => 'Tarifa gas',
            'fecha_activacion' => 'Fecha activacion',
            'fecha_baja' => 'Fecha baja',
            'fecha_cancelacion' => 'Fecha cancelacion',
        ]);
        energia_event($pdo, $id, 'contrato_actualizado', 'Actualizacion de contrato', $actorId, ['estado' => $data['estado'], 'changes' => $changes]);
        if ($commissionCatalogApplied !== null) {
            energia_event($pdo, $id, 'comision_catalogo_aplicada', 'Comisión estimada actualizada desde el catálogo', $actorId, ['configuracion_id' => (int) $commissionCatalogApplied['id'], 'importe_bruto' => $data['comision_estimada']]);
        }
        if (($current['estado'] ?? '') !== $data['estado']) {
            energia_event($pdo, $id, 'estado_cambiado', 'Estado actualizado a ' . $data['estado'], $actorId, ['from' => (string) ($current['estado'] ?? ''), 'to' => $data['estado']]);
        }
        if ((int) ($current['gerencia_id'] ?? 0) !== (int) ($data['gerencia_id'] ?? 0)) {
            energia_event($pdo, $id, 'gerencia_cambiada', 'Gerencia reasignada', $actorId, ['from' => (int) ($current['gerencia_id'] ?? 0), 'to' => (int) ($data['gerencia_id'] ?? 0)]);
        }
        if ($currentOwnerId !== (int) ($data['owner_user_id'] ?? 0)) {
            $nextOwnerId = (int) ($data['owner_user_id'] ?? 0);
            $fromOwnerLabel = energia_user_label($pdo, $currentOwnerId);
            $toOwnerLabel = energia_user_label($pdo, $nextOwnerId);
            energia_event($pdo, $id, 'comercial_reasignado', 'Comercial reasignado de ' . $fromOwnerLabel . ' a ' . $toOwnerLabel, $actorId, [
                'from' => $currentOwnerId,
                'to' => $nextOwnerId,
                'from_label' => $fromOwnerLabel,
                'to_label' => $toOwnerLabel,
            ]);
        }
        if ((string) ($current['fecha_activacion'] ?? '') !== (string) ($data['fecha_activacion'] ?? '')) {
            energia_event($pdo, $id, 'fecha_activacion_actualizada', 'Fecha de activacion actualizada', $actorId, ['from' => (string) ($current['fecha_activacion'] ?? ''), 'to' => (string) ($data['fecha_activacion'] ?? '')]);
        }
        if ((string) ($current['fecha_baja'] ?? '') !== (string) ($data['fecha_baja'] ?? '')) {
            energia_event($pdo, $id, 'fecha_baja_actualizada', 'Fecha de baja actualizada', $actorId, ['from' => (string) ($current['fecha_baja'] ?? ''), 'to' => (string) ($data['fecha_baja'] ?? '')]);
        }
        if ((string) ($current['fecha_cancelacion'] ?? '') !== (string) ($data['fecha_cancelacion'] ?? '')) {
            energia_event($pdo, $id, 'fecha_cancelacion_actualizada', 'Fecha de cancelacion actualizada', $actorId, ['from' => (string) ($current['fecha_cancelacion'] ?? ''), 'to' => (string) ($data['fecha_cancelacion'] ?? '')]);
        }
        if ((int) ($current['comision_pagada_comercializadora'] ?? 0) !== (int) ($data['comision_pagada_comercializadora'] ?? 0) || (string) ($current['fecha_pago_comercializadora'] ?? '') !== (string) ($data['fecha_pago_comercializadora'] ?? '')) {
            energia_event($pdo, $id, 'pago_comercializadora_actualizado', 'Seguimiento de pago de comercializadora actualizado', $actorId, [
                'pagada' => (int) ($data['comision_pagada_comercializadora'] ?? 0),
                'fecha_pago' => (string) ($data['fecha_pago_comercializadora'] ?? ''),
            ]);
        }
        if ($supportsDuplicateBlock && $duplicateFieldsChanged) {
            $duplicates = energia_find_duplicate_contracts($pdo, $data, $id);
            if ($duplicates !== []) {
                $duplicateSummary = energia_duplicate_summary($duplicates);
                energia_resolve_pending_duplicate_reviews($pdo, $id, 'rechazado', $actorId, 'Revisión previa sustituida por nueva validación de duplicados.');
                $blockStmt = $pdo->prepare('UPDATE mod_energia_contratos SET bloqueado = 1, bloqueado_motivo = ?, fecha_ultimo_cambio = CURRENT_TIMESTAMP WHERE id = ?');
                $blockStmt->execute([
                    $duplicateSummary !== '' ? ('Duplicado detectado: ' . $duplicateSummary) : 'Duplicado detectado en suministro o titular.',
                    $id,
                ]);
                energia_create_duplicate_review($pdo, $id, $duplicates, $actorId, 'Edición bloqueada automaticamente por posible duplicado de suministro o titular.');
                energia_event($pdo, $id, 'contrato_bloqueado_duplicado', 'Contrato bloqueado por posible duplicado tras editar suministro o titular', $actorId, [
                    'duplicates' => $duplicateSummary,
                ]);
                return ['ok' => true, 'message' => 'Contrato actualizado, pero ha quedado bloqueado por posible duplicado de suministro o titular. Requiere revisión en la cola de desbloqueos.'];
            }

            energia_resolve_pending_duplicate_reviews($pdo, $id, 'rechazado', $actorId, 'Duplicado descartado tras corregir los datos del suministro o titular.');
            $clearBlockStmt = $pdo->prepare('UPDATE mod_energia_contratos SET bloqueado = 0, bloqueado_motivo = NULL, fecha_ultimo_cambio = CURRENT_TIMESTAMP WHERE id = ?');
            $clearBlockStmt->execute([$id]);
            energia_event($pdo, $id, 'contrato_desbloqueado', 'Contrato desbloqueado tras corregir duplicado de suministro o titular', $actorId);
        }

        $ownerUserId = (int) ($current['owner_user_id'] ?? 0);
        $automationContext = energia_contract_automation_context($id, $data + ['owner_user_id' => $ownerUserId], $ownerUserId, $actorId);
        $activatedNow = (
            ((string) ($current['estado'] ?? '') !== 'activo' && (string) ($data['estado'] ?? '') === 'activo')
            || ((string) ($current['fecha_activacion'] ?? '') === '' && (string) ($data['fecha_activacion'] ?? '') !== '')
        );
        if ($activatedNow) {
            energia_emit_contract_automation($pdo, 'contract.activated', $automationContext, $contractAutomationSettings);
        }
        $droppedNow = (
            ((string) ($current['fecha_baja'] ?? '') === '' && (string) ($data['fecha_baja'] ?? '') !== '')
            || ((string) ($current['fecha_cancelacion'] ?? '') === '' && (string) ($data['fecha_cancelacion'] ?? '') !== '')
            || (!in_array((string) ($current['estado'] ?? ''), ['cancelado', 'rechazado', 'baja_anticipada', 'cortado'], true) && in_array((string) ($data['estado'] ?? ''), ['cancelado', 'rechazado', 'baja_anticipada', 'cortado'], true))
        );
        if ($droppedNow) {
            energia_emit_contract_automation($pdo, 'contract.dropped', $automationContext, $contractAutomationSettings);
        } elseif (($current['estado'] ?? '') !== $data['estado']) {
            energia_emit_contract_automation($pdo, 'contract.state_changed', $automationContext, $contractAutomationSettings);
        }
    } else {
        $ownerUserId = $actorId;
        if ($can('energia_contratos.reasignar_gerencia') && $requestedOwnerId > 0) {
            if (!$ownerExists($requestedOwnerId)) {
                return ['ok' => false, 'error' => 'El comercial seleccionado ya no está disponible.'];
            }
            $ownerUserId = $requestedOwnerId;
        }
        $data['owner_user_id'] = $ownerUserId;
        if ($can('energia_contratos.reasignar_gerencia') && !$ownerBelongsToGerencia($ownerUserId, isset($data['gerencia_id']) ? (int) $data['gerencia_id'] : null)) {
            return ['ok' => false, 'error' => 'El comercial debe pertenecer a la gerencia seleccionada.'];
        }
        $supportsRenewLinks = energia_table_has_column($pdo, 'mod_energia_contratos', 'renewed_from_contract_id');
        if ($supportsRenewLinks && $renewFromId > 0) {
            $renewStmt = $pdo->prepare('SELECT id, contrato_ref, client_id, cliente_nombre, owner_user_id FROM mod_energia_contratos WHERE id = ? AND ' . energia_contract_active_where($pdo, '') . ' LIMIT 1');
            $renewStmt->execute([$renewFromId]);
            $renewSource = $renewStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            if (!$renewSource) {
                return ['ok' => false, 'error' => 'El contrato origen de la renovación ya no está disponible.'];
            }
            if (!$can('energia_contratos.reasignar_gerencia') && (int) ($renewSource['owner_user_id'] ?? 0) > 0) {
                $ownerUserId = (int) $renewSource['owner_user_id'];
                $data['owner_user_id'] = $ownerUserId;
            }
            $data['renewed_from_contract_id'] = $renewFromId;
        }
        $resolvedClientId = energia_sync_client_from_contract($pdo, $data, $datos, $clientId);
        $data['client_id'] = $resolvedClientId;
        if (!empty($docs ?? [])) {
            $datos['documentos'] = array_values(array_unique(array_values($docs)));
        }
        $data['datos_json'] = json_encode($datos, JSON_UNESCAPED_UNICODE);
        $insertColumns = 'contrato_ref, referencia_externa, referencia_comercializadora, client_id, cliente_nombre, cliente_doc, cups, cups_gas, potencia, potencia_gas, tarifa, tarifa_gas' . ($supportsTariffRefs ? ', tarifa_id, tarifa_gas_id' : '') . ($supportsLegacyOperational ? ', tipo_suministro, tipo_suministro_gas, num_contrato_fibra, referencia_alarma, direccion_gas, segunda_direccion_gas, codigo_postal_gas, ciudad_gas, provincia_gas, sevilla_energia, retrocomision_dias, retrocomision_dias_gas, urgente_at, fecha_real_entrada, fecha_ultima_entrada_valida' : '') . ', servicio, estado, comercializadora_id, comercializadora_gas_id, gerencia_id, comision_estimada, bonus_estimado, comision_pagada_comercializadora, fecha_alta, fecha_activacion, fecha_baja, fecha_cancelacion, fecha_pago_comercializadora, datos_json';
        $insertValues = ':contrato_ref, :referencia_externa, :referencia_comercializadora, :client_id, :cliente_nombre, :cliente_doc, :cups, :cups_gas, :potencia, :potencia_gas, :tarifa, :tarifa_gas' . ($supportsTariffRefs ? ', :tarifa_id, :tarifa_gas_id' : '') . ($supportsLegacyOperational ? ', :tipo_suministro, :tipo_suministro_gas, :num_contrato_fibra, :referencia_alarma, :direccion_gas, :segunda_direccion_gas, :codigo_postal_gas, :ciudad_gas, :provincia_gas, :sevilla_energia, :retrocomision_dias, :retrocomision_dias_gas, :urgente_at, :fecha_real_entrada, :fecha_ultima_entrada_valida' : '') . ', :servicio, :estado, :comercializadora_id, :comercializadora_gas_id, :gerencia_id, :comision_estimada, :bonus_estimado, :comision_pagada_comercializadora, :fecha_alta, :fecha_activacion, :fecha_baja, :fecha_cancelacion, :fecha_pago_comercializadora, :datos_json';
        if (!empty($supportsRenewLinks)) {
            $insertColumns .= ', renewed_from_contract_id';
            $insertValues .= ', :renewed_from_contract_id';
            $data['renewed_from_contract_id'] = $renewFromId > 0 ? $renewFromId : null;
        }
        $sql = 'INSERT INTO mod_energia_contratos (' . $insertColumns . ', fecha_ultimo_cambio, owner_user_id) VALUES (' . $insertValues . ', CURRENT_TIMESTAMP, :owner_user_id)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($data);
        $newId = (int)$pdo->lastInsertId();
        try {
            $uploadedDocuments = energia_store_new_contract_uploads($pdo, $newId, $pendingContractUploads, $actorId);
        } catch (Throwable $e) {
            // La creación debe ser atómica desde el punto de vista del usuario:
            // si no se puede materializar la carpeta documental, no queda un
            // contrato creado a medias.
            $pdo->prepare('DELETE FROM mod_energia_contratos WHERE id = ?')->execute([$newId]);
            return ['ok' => false, 'error' => 'No se pudo guardar la documentación inicial: ' . $e->getMessage()];
        }
        if ($commissionCatalogApplied !== null) {
            energia_event($pdo, $newId, 'comision_catalogo_aplicada', 'Comisión estimada aplicada desde el catálogo al crear el contrato', $actorId, ['configuracion_id' => (int) $commissionCatalogApplied['id'], 'importe_bruto' => $data['comision_estimada']]);
        }
        if (!empty($uploadedDocuments ?? [])) {
            $documentNames = array_values(array_filter(array_map(static fn(array $document): string => trim((string) ($document['original_name'] ?? '')), $uploadedDocuments), static fn(string $value): bool => $value !== ''));
            $documentLinks = array_values(array_filter(array_map(static function (array $document): array {
                $path = trim((string) ($document['path'] ?? ''));
                $label = trim((string) ($document['original_name'] ?? ''));
                if ($path === '') {
                    return [];
                }
                return [
                    'label' => $label !== '' ? $label : basename($path),
                    'path' => $path,
                ];
            }, $uploadedDocuments), static fn(array $document): bool => $document !== []));
            energia_event($pdo, $newId, 'documentos_adjuntados', count($uploadedDocuments) . ' documento(s) añadidos al expediente', $actorId, [
                'count' => count($uploadedDocuments),
                'documents' => array_slice($documentNames, 0, 6),
                'document_links' => array_slice($documentLinks, 0, 6),
            ]);
        }
        energia_event($pdo, $newId, 'contrato_creado', 'Creacion de contrato', $actorId, ['estado' => $data['estado']]);
        if (!empty($supportsRenewLinks) && $renewFromId > 0 && !empty($renewSource)) {
            energia_event($pdo, $newId, 'contrato_renovado_desde', 'Contrato creado como renovacion', $actorId, [
                'from_contract_id' => $renewFromId,
                'from_contract_ref' => (string) ($renewSource['contrato_ref'] ?? ''),
            ]);
            energia_event($pdo, $renewFromId, 'contrato_renovacion_generada', 'Se creó una renovacion desde este contrato', $actorId, [
                'to_contract_id' => $newId,
                'to_contract_ref' => $contratoRef,
            ]);
        }
        $duplicates = energia_find_duplicate_contracts($pdo, $data, $newId);
        if ($duplicates !== [] && energia_table_has_column($pdo, 'mod_energia_contratos', 'bloqueado')) {
            $duplicateSummary = energia_duplicate_summary($duplicates);
            $blockStmt = $pdo->prepare('UPDATE mod_energia_contratos SET bloqueado = 1, bloqueado_motivo = ?, fecha_ultimo_cambio = CURRENT_TIMESTAMP WHERE id = ?');
            $blockStmt->execute([
                $duplicateSummary !== '' ? ('Duplicado detectado: ' . $duplicateSummary) : 'Duplicado detectado en suministro o titular.',
                $newId,
            ]);
            energia_create_duplicate_review($pdo, $newId, $duplicates, $actorId, 'Alta bloqueada automaticamente por posible duplicado de suministro o titular.');
            energia_event($pdo, $newId, 'contrato_bloqueado_duplicado', 'Contrato bloqueado por posible duplicado de suministro o titular', $actorId, [
                'duplicates' => $duplicateSummary,
            ]);
            return ['ok' => true, 'message' => 'Contrato guardado con bloqueo preventivo por posible duplicado de suministro o titular. Requiere revisión en la cola de desbloqueos.'];
        }
        $automationContext = energia_contract_automation_context($newId, $data, $ownerUserId, $actorId);
        energia_emit_contract_automation($pdo, 'contract.created', $automationContext, $contractAutomationSettings);
        if ((string) ($data['estado'] ?? '') === 'activo' || (string) ($data['fecha_activacion'] ?? '') !== '') {
            energia_emit_contract_automation($pdo, 'contract.activated', $automationContext, $contractAutomationSettings);
        }
        if ((string) ($data['fecha_baja'] ?? '') !== '' || (string) ($data['fecha_cancelacion'] ?? '') !== '' || in_array((string) ($data['estado'] ?? ''), ['cancelado', 'rechazado', 'baja_anticipada', 'cortado'], true)) {
            energia_emit_contract_automation($pdo, 'contract.dropped', $automationContext, $contractAutomationSettings);
        }
    }
    return ['ok' => true, 'message' => 'Contrato guardado.'];
} catch (Throwable $e) {
    error_log('[energia] save_contract: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el contrato.'];
}
