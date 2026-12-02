<?php

declare(strict_types=1);

$root = dirname(__DIR__);
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "energia_catalog_contract_test: SKIPPED (pdo_sqlite no disponible)\n";
    exit(0);
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$schema = (string) file_get_contents($root . '/modules/energia/db/install.sqlite.sql');
$pdo->exec($schema);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['nexgestion_db_bootstrapped'] = true;
require_once $root . '/modules/energia/actions/_common.php';

$assert(energia_db_has_tables($pdo), 'Una instalación limpia debe reconocerse como instalada al crear su tabla contractual base.');
$assert(
    str_contains((string) file_get_contents($root . '/modules/energia/actions/_common.php'), 'information_schema.tables'),
    'La detección MySQL de tablas no debe usar SHOW TABLES LIKE con placeholders preparados.'
);
$assert(
    !str_contains((string) file_get_contents($root . '/modules/energia/views/vencimientos.php'), 'hx-trigger=')
        && !str_contains((string) file_get_contents($root . '/modules/energia/views/vencimientos.php'), 'some(function(item){return item.open})'),
    'Vencimientos no debe registrar polling HTMX que pueda interferir con la navegación.'
);

require_once $root . '/config.php';
require_once $root . '/src/Modulos/GestorModulos.php';
$installerPdo = new PDO('sqlite::memory:');
$installerPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$installer = new App\Modulos\GestorModulos($installerPdo, $root);
$runInstallScript = new ReflectionMethod($installer, 'ejecutarScriptModulo');
$runInstallScript->setAccessible(true);
$runInstallScript->invoke($installer, [
    'path' => $root . '/modules/energia',
    'install_sql_sqlite' => 'db/install.sqlite.sql',
], 'install', true);
$assert(
    (bool) $installerPdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'mod_energia_contratos'")->fetchColumn(),
    'El instalador debe resolver install.sqlite.sql desde el directorio del módulo y crear contratos en una instalación limpia.'
);
$installerPdo->exec('CREATE TABLE custom_field_definitions (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_module_slug TEXT, entity_type TEXT, field_key TEXT, label TEXT, field_type TEXT, is_required INTEGER, options_json TEXT, settings_json TEXT, is_active INTEGER, sort_order INTEGER, UNIQUE(owner_module_slug, entity_type, field_key))');
$runMigrations = new ReflectionMethod($installer, 'ejecutarMigracionesModulo');
$runMigrations->setAccessible(true);
$runMigrations->invoke($installer, 'energia', ['path' => $root . '/modules/energia']);
$assert(
    (int) $installerPdo->query("SELECT COUNT(*) FROM module_schema_migrations WHERE module_slug = 'energia' AND status = 'applied'")->fetchColumn() > 0,
    'Una instalación SQLite limpia debe poder registrar las migraciones de Energía sin sintaxis exclusiva de MySQL.'
);

$assert(energia_iban_is_valid('ES91 2100 0418 4502 0005 1332'), 'El checksum IBAN válido debe aceptarse.');
$assert(!energia_iban_is_valid('ES91 2100 0418 4502 0005 1333'), 'El checksum IBAN inválido debe rechazarse.');
$assert(energia_normalize_iban('es91 2100-0418 4502 0005 1332') === 'ES9121000418450200051332', 'El IBAN debe persistirse normalizado sin separadores.');
$assert(energia_supply_coordinates_are_valid('37.3891', '-5.9845') && !energia_supply_coordinates_are_valid('91', '-5.9845'), 'Las coordenadas del suministro deben ser geográficas y utilizables por Leaflet.');
$assert(energia_cte_zone_for_location('Sevilla', '') === 'A4' && energia_cte_zone_for_location('', 'Madrid') === 'D3', 'La zona CTE debe calcularse desde ciudad o provincia con la tabla Iberlux.');
$renewalMeta = energia_contract_renewal_due_meta(['datos_json' => json_encode(['fecha_vencimiento_comercial' => '2030-05-01'])]);
$assert(($renewalMeta['source'] ?? '') === 'fecha_comercial' && ($renewalMeta['due_date'] ?? '') === '2030-05-01', 'El vencimiento comercial explícito debe prevalecer en renovaciones.');
$assert(energia_renewal_escalation_days('30, 7 / 1') === [30, 7, 1], 'Los umbrales de renovación deben normalizarse y conservar su orden descendente.');
$assert(energia_renewal_escalation_days('sin valores') === [30, 7, 1], 'Los umbrales sin valores válidos deben recuperar la política segura por defecto.');
$statusCatalog = energia_estados($pdo);
$expiredStatus = array_values(array_filter($statusCatalog, static fn(array $status): bool => ($status['clave'] ?? '') === 'vencido'));
$assert(isset($expiredStatus[0]) && (int) ($expiredStatus[0]['activo'] ?? 0) === 1, 'El catálogo debe incluir el estado Vencido para el automatismo de renovaciones.');
$statusPolicyColumns = array_column($pdo->query('PRAGMA table_info(mod_energia_estados)')->fetchAll(PDO::FETCH_ASSOC), 'name');
foreach (['transition_kind', 'requires_motive', 'requires_operational_date', 'operational_date_field', 'marks_urgent', 'allowed_when_paid', 'automation_event'] as $column) {
    $assert(in_array($column, $statusPolicyColumns, true), 'El catálogo de estados debe declarar la política de transición: ' . $column);
}
$pdo->exec("INSERT INTO mod_energia_contratos (contrato_ref, cliente_nombre, servicio, estado, datos_json) VALUES ('ENE-TEST-TRANSITION', 'Cliente transición', 'electricidad', 'borrador', '{}')");
$transitionContractId = (int) $pdo->lastInsertId();
$transition = energia_transition_contract($pdo, $transitionContractId, 'activo', ['system' => true, 'defer_automation' => true]);
$assert(empty($transition['ok']) && str_contains((string) ($transition['error'] ?? ''), 'fecha de activación'), 'La activación debe exigir su fecha operativa antes de cambiar el estado.');
$transition = energia_transition_contract($pdo, $transitionContractId, 'activo', ['system' => true, 'status_date' => '2030-02-03', 'defer_automation' => true]);
$assert(!empty($transition['ok']) && (string) $pdo->query('SELECT fecha_activacion FROM mod_energia_contratos WHERE id = ' . $transitionContractId)->fetchColumn() === '2030-02-03', 'La transición válida debe persistir estado y fecha en la misma operación.');
$transition = energia_transition_contract($pdo, $transitionContractId, 'incidencia', ['system' => true, 'defer_automation' => true]);
$assert(empty($transition['ok']) && str_contains((string) ($transition['error'] ?? ''), 'motivo'), 'Un estado de incidencia no puede crear un motivo provisional silencioso.');
$transition = energia_transition_contract($pdo, $transitionContractId, 'incidencia', ['system' => true, 'incident_motive' => 'CUPS no contratable', 'incident_priority' => 'alta', 'defer_automation' => true]);
$transitionIncidentId = (int) ($transition['incident_id'] ?? 0);
$assert(!empty($transition['ok']) && $transitionIncidentId > 0 && (string) $pdo->query('SELECT estado FROM mod_energia_incidencias WHERE id = ' . $transitionIncidentId)->fetchColumn() === 'abierta', 'La transición a incidencia debe abrir el expediente formal con motivo y prioridad.');
$transition = energia_transition_contract($pdo, $transitionContractId, 'pendiente_comprobacion', ['system' => true, 'incident_id' => $transitionIncidentId, 'resolution_notes' => 'CUPS corregido', 'defer_automation' => true]);
$assert(!empty($transition['ok']) && (string) $pdo->query('SELECT estado FROM mod_energia_incidencias WHERE id = ' . $transitionIncidentId)->fetchColumn() === 'resuelta', 'Salir de incidencia debe resolverla dentro de la misma transición.');
$pdo->exec('UPDATE mod_energia_contratos SET comision_pagada_comercializadora = 1 WHERE id = ' . $transitionContractId);
$transition = energia_transition_contract($pdo, $transitionContractId, 'cancelado', ['system' => true, 'status_date' => '2030-03-04', 'defer_automation' => true]);
$assert(empty($transition['ok']) && str_contains((string) ($transition['error'] ?? ''), 'Baja anticipada'), 'Un contrato pagado no debe abandonar el flujo salvo mediante Baja anticipada recuperable.');
$transition = energia_transition_contract($pdo, $transitionContractId, 'baja_anticipada', ['system' => true, 'status_date' => '2030-03-04', 'defer_automation' => true]);
$assert(!empty($transition['ok']), 'Baja anticipada debe ser la salida auditada permitida para un contrato ya pagado.');
$pdo->exec("INSERT INTO mod_energia_contratos (contrato_ref, cliente_nombre, servicio, estado, datos_json) VALUES ('ENE-TEST-VENCIDO', 'Cliente de prueba', 'electricidad', 'activo', '{}')");
$expirationContract = $pdo->query("SELECT * FROM mod_energia_contratos WHERE contrato_ref = 'ENE-TEST-VENCIDO'")->fetch(PDO::FETCH_ASSOC) ?: [];
$assert(energia_mark_contract_expired($pdo, $expirationContract), 'Un contrato activo sin renovación debe poder pasar automáticamente a vencido.');
$assert((string) $pdo->query("SELECT estado FROM mod_energia_contratos WHERE contrato_ref = 'ENE-TEST-VENCIDO'")->fetchColumn() === 'vencido', 'El automatismo debe persistir el estado Vencido.');
$assert(!energia_mark_contract_expired($pdo, $expirationContract, true), 'Un contrato con renovación hija activa no debe volver a marcarse como vencido.');

$carrierColumns = $pdo->query('PRAGMA table_info(mod_energia_comercializadoras)')->fetchAll(PDO::FETCH_ASSOC);
$carrierColumnNames = array_column($carrierColumns, 'name');
foreach (['modo_retro_comision', 'retro_comision_dias', 'notificacion_email_activa', 'notificacion_email', 'docs_obligatorios'] as $column) {
    $assert(in_array($column, $carrierColumnNames, true), 'Falta columna operativa de comercializadora: ' . $column);
}
foreach (['mod_energia_comisiones_config', 'mod_energia_comisiones_objetivos', 'mod_energia_comisiones_reglas'] as $table) {
    $assert((bool) $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = '" . $table . "'")->fetchColumn(), 'Una instalación limpia debe crear el catálogo de comisiones: ' . $table);
}
$objectiveColumns = $pdo->query('PRAGMA table_info(mod_energia_comisiones_objetivos)')->fetchAll(PDO::FETCH_ASSOC);
$assert(in_array('gerencia_id', array_column($objectiveColumns, 'name'), true), 'Los objetivos deben poder conservar el ámbito de gerencia heredado de Iberlux.');
$assert(str_contains((string) file_get_contents($root . '/modules/energia/actions/save_gerencia_config.php'), "'por_objetivo'") && str_contains((string) file_get_contents($root . '/modules/energia/db/install.mysql.sql'), "'por_objetivo'"), 'Las gerencias deben admitir el modo de pago Por Objetivo de Iberlux.');
$assert(str_contains((string) file_get_contents($root . '/modules/energia/actions/_common.php'), "'gerencia_id' => (int) (\$objective['gerencia_id'] ?? 0)"), 'La política de comisión debe exponer el ámbito de gerencia del tramo aplicado.');
$assert((bool) $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'mod_energia_incidencias'")->fetchColumn(), 'Una instalación limpia debe crear el expediente de incidencias contractuales.');
$incidentColumns = $pdo->query('PRAGMA table_info(mod_energia_incidencias)')->fetchAll(PDO::FETCH_ASSOC);
foreach (['legacy_iberlux_id', 'legacy_estado', 'legacy_prioridad', 'legacy_payload_json'] as $column) {
    $assert(in_array($column, array_column($incidentColumns, 'name'), true), 'La incidencia debe conservar procedencia Iberlux: ' . $column);
}
foreach (['mod_energia_etiquetas', 'mod_energia_contrato_etiquetas'] as $table) {
    $assert((bool) $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = '" . $table . "'")->fetchColumn(), 'Una instalación limpia debe crear la relación de etiquetas contractuales: ' . $table);
}

$pdo->prepare('INSERT INTO mod_energia_comercializadoras (nombre, servicio, modo_retro_comision, retro_comision_dias, notificacion_email_activa, notificacion_email, docs_obligatorios) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute(['Comercializadora prueba', 'electricidad', 'dias', 120, 1, 'operaciones@example.test', '["dni","factura"]']);
$carrierId = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO mod_energia_comercializadoras (nombre, servicio) VALUES (?, ?)')->execute(['Comercializadora fuera de scope', 'gas']);
$outsideCarrierId = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO mod_energia_gerencias (nombre) VALUES (?)')->execute(['Gerencia de prueba']);
$gerenciaId = (int) $pdo->lastInsertId();
$assert(energia_gerencia_allows_comercializadora($pdo, $gerenciaId, $outsideCarrierId), 'Una gerencia sin catálogo debe mantener compatibilidad y permitir comercializadoras.');
$pdo->prepare('INSERT INTO mod_energia_gerencia_comercializadoras (gerencia_id, comercializadora_id) VALUES (?, ?)')->execute([$gerenciaId, $carrierId]);
$assert(energia_gerencia_allows_comercializadora($pdo, $gerenciaId, $carrierId), 'La comercializadora incluida en el subgrupo debe permitirse.');
$assert(!energia_gerencia_allows_comercializadora($pdo, $gerenciaId, $outsideCarrierId), 'Una comercializadora ajena al subgrupo debe rechazarse.');
$pdo->prepare('INSERT INTO mod_energia_tarifas (comercializadora_id, nombre, tipo_suministro, codigo_tarifa, num_periodos, precios_json, condiciones_json, activa) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
    ->execute([$carrierId, 'Plan Hogar', 'electricidad', '2.0TD', 2, '{"pe1":0.12,"pp1":30}', '{"permanencia":false}']);
$tariffId = (int) $pdo->lastInsertId();
$tariffColumns = $pdo->query('PRAGMA table_info(mod_energia_tarifas)')->fetchAll(PDO::FETCH_ASSOC);
$tariffColumnNames = array_column($tariffColumns, 'name');
foreach (['pp1', 'pp6', 'pe1', 'pe6', 'gas_termino_fijo', 'gas_tv3', 'indexada_mercado', 'valor'] as $column) {
    $assert(in_array($column, $tariffColumnNames, true), 'Falta campo tarifario heredado: ' . $column);
}
$pdo->prepare('UPDATE mod_energia_tarifas SET pp1=?, pe1=?, gas_termino_fijo=?, gas_tv1=?, indexada_mercado=?, valor=? WHERE id=?')
    ->execute([43.8, 0.12, 12.5, 0.071, 1, 105, $tariffId]);
$tariff = $pdo->query('SELECT pp1, pe1, gas_termino_fijo, gas_tv1, indexada_mercado, valor FROM mod_energia_tarifas WHERE id = ' . $tariffId)->fetch(PDO::FETCH_ASSOC) ?: [];
$assert(abs((float) ($tariff['pp1'] ?? 0) - 43.8) < 0.000001 && (int) ($tariff['indexada_mercado'] ?? 0) === 1, 'Los campos tarifarios heredados deben persistir de forma estructurada.');
$pdo->prepare('INSERT INTO mod_energia_comisiones_config (comercializadora_id, tarifa_id, importe_bruto_iberlux, activa) VALUES (?, NULL, ?, 1)')->execute([$carrierId, 90]);
$pdo->prepare('INSERT INTO mod_energia_comisiones_config (comercializadora_id, tarifa_id, importe_bruto_iberlux, activa) VALUES (?, ?, ?, 1)')->execute([$carrierId, $tariffId, 105]);
$specificCommissionConfig = energia_commission_catalog_match($pdo, $carrierId, $tariffId);
$generalCommissionConfig = energia_commission_catalog_match($pdo, $carrierId, null);
$assert(abs((float) ($specificCommissionConfig['importe_bruto_iberlux'] ?? 0) - 105) < 0.000001, 'Una configuración de tarifa debe prevalecer sobre la configuración general de comercializadora.');
$assert(abs((float) ($generalCommissionConfig['importe_bruto_iberlux'] ?? 0) - 90) < 0.000001, 'Sin tarifa, debe resolverse la configuración general de comercializadora.');
$pdo->prepare('INSERT INTO mod_energia_comisiones_objetivos (gerencia_id, contratos_desde, contratos_hasta, importe_garantizado, comision_por_contrato, activo) VALUES (?, ?, ?, ?, ?, 1)')->execute([$gerenciaId, 1, 20, 0, 9]);

$pdo->prepare('INSERT INTO mod_energia_contratos (contrato_ref, cliente_nombre, servicio, estado, comercializadora_id, tarifa, tarifa_id) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute(['ENE-TEST-1', 'Titular de prueba', 'electricidad', 'borrador', $carrierId, 'Plan Hogar', $tariffId]);
$contract = $pdo->query('SELECT tarifa, tarifa_id FROM mod_energia_contratos WHERE contrato_ref = "ENE-TEST-1"')->fetch(PDO::FETCH_ASSOC) ?: [];
$assert((int) ($contract['tarifa_id'] ?? 0) === $tariffId, 'El contrato debe conservar la referencia estructurada de tarifa.');
$assert(($contract['tarifa'] ?? '') === 'Plan Hogar', 'El contrato debe conservar el texto histórico de tarifa.');
$pdo->prepare('UPDATE mod_energia_contratos SET gerencia_id=?, comision_estimada=?, datos_json=? WHERE contrato_ref=?')->execute([$gerenciaId, 100, json_encode(['mantenimiento' => 'si']), 'ENE-TEST-1']);
$pdo->prepare('INSERT INTO mod_energia_comisiones_reglas (comercializadora_id, tarifa_id, beneficiario_tipo, beneficiario_gerencia_id, tipo_calculo, valor, valor_mant, activo) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')->execute([$carrierId, $tariffId, 'gerencia', $gerenciaId, 'fijo', 12, 3]);
$policyContract = $pdo->query('SELECT * FROM mod_energia_contratos WHERE contrato_ref = "ENE-TEST-1"')->fetch(PDO::FETCH_ASSOC) ?: [];
$policyPreview = energia_commission_policy_preview($pdo, $policyContract, '2030-01');
$assert(abs((float) ($policyPreview['reglas_total'] ?? 0) - 15) < 0.000001 && count($policyPreview['reglas'] ?? []) === 1, 'La previsualización debe aplicar reglas fijas de gerencia y su suplemento de mantenimiento.');
$pdo->prepare('INSERT INTO mod_energia_contratos (contrato_ref, cliente_nombre, servicio, estado, referencia_alarma) VALUES (?, ?, ?, ?, ?)')
    ->execute(['ENE-TEST-ALARMAS', 'Titular alarmas', 'alarmas', 'borrador', 'ALR-100']);
$assert((string) $pdo->query('SELECT servicio FROM mod_energia_contratos WHERE contrato_ref = "ENE-TEST-ALARMAS"')->fetchColumn() === 'alarmas', 'Alarmas debe ser un servicio contractual válido.');
$assert(energia_contract_is_open_pipeline_state('pendiente_sms') && energia_contract_is_open_pipeline_state('contratado_cae') && !energia_contract_is_open_pipeline_state('cancelado'), 'Los estados heredados de Iberlux deben conservarse en el pipeline abierto y las bajas quedar fuera.');
$assert(energia_contract_is_incident_state('incidencia') && energia_contract_is_incident_state('titular_incorrecto') && !energia_contract_is_incident_state('cancelado'), 'Las incidencias operativas no deben confundir bajas o cancelaciones con bloqueos de negocio.');
$contractId = (int) $pdo->query('SELECT id FROM mod_energia_contratos WHERE contrato_ref = "ENE-TEST-1"')->fetchColumn();
$pdo->prepare("INSERT INTO mod_energia_incidencias (legacy_iberlux_id, legacy_estado, legacy_prioridad, legacy_payload_json, contrato_id, motivo, prioridad, estado, notas) VALUES (?, ?, ?, ?, ?, ?, ?, 'abierta', ?)")
    ->execute([71001, 'En Revisión', 'Urgente', '{"cups":"ES00TEST"}', $contractId, 'CUPS en revisión', 'alta', 'Pendiente de confirmación de comercializadora.']);
$incident = $pdo->query('SELECT legacy_iberlux_id, legacy_estado, legacy_prioridad, motivo, prioridad, estado FROM mod_energia_incidencias WHERE contrato_id = ' . $contractId)->fetch(PDO::FETCH_ASSOC) ?: [];
$assert((int) ($incident['legacy_iberlux_id'] ?? 0) === 71001 && ($incident['legacy_estado'] ?? '') === 'En Revisión' && ($incident['legacy_prioridad'] ?? '') === 'Urgente' && ($incident['motivo'] ?? '') === 'CUPS en revisión' && ($incident['prioridad'] ?? '') === 'alta' && ($incident['estado'] ?? '') === 'abierta', 'La incidencia contractual debe conservar motivo, prioridad, procedencia y ciclo de resolución.');
$pdo->prepare('INSERT INTO mod_energia_etiquetas (nombre, color) VALUES (?, ?)')->execute(['Prioridad renovación', '#6366f1']);
$tagId = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO mod_energia_contrato_etiquetas (contrato_id, etiqueta_id) VALUES (?, ?)')->execute([$contractId, $tagId]);
$tag = $pdo->query('SELECT t.nombre FROM mod_energia_contrato_etiquetas ct INNER JOIN mod_energia_etiquetas t ON t.id = ct.etiqueta_id WHERE ct.contrato_id = ' . $contractId)->fetchColumn();
$assert($tag === 'Prioridad renovación', 'El contrato debe conservar etiquetas como relación propia y no como texto libre.');
$pdo->prepare('INSERT INTO mod_energia_comisiones_historicas (contrato_id, legacy_comision_id, legacy_periodo_id, beneficiario_tipo, beneficiario_label, importe_comision, es_pagado) VALUES (?, ?, ?, ?, ?, ?, ?)')
    ->execute([$contractId, 9001, 202607, 'Usuario', 'Comercial legado', 42.5, 1]);
$historicalCommission = $pdo->query('SELECT beneficiario_tipo, importe_comision, es_pagado FROM mod_energia_comisiones_historicas WHERE legacy_comision_id = 9001')->fetch(PDO::FETCH_ASSOC) ?: [];
$assert(($historicalCommission['beneficiario_tipo'] ?? '') === 'Usuario' && abs((float) ($historicalCommission['importe_comision'] ?? 0) - 42.5) < 0.000001 && (int) ($historicalCommission['es_pagado'] ?? 0) === 1, 'Las comisiones históricas deben preservar beneficiario, importe y pago.');

// El alcance contractual es autorización, no un filtro de conveniencia. Un
// usuario sin cartera nunca debe heredar una vista global por estar vacío.
$pdo->exec('CREATE TABLE IF NOT EXISTS module_group_permissions (module_slug TEXT NOT NULL, group_id INTEGER NOT NULL, permission_key TEXT NOT NULL, is_allowed INTEGER NOT NULL DEFAULT 0, UNIQUE(module_slug, group_id, permission_key))');
$pdo->prepare('UPDATE mod_energia_gerencias SET director_user_id = ?, manager_user_id = ? WHERE id = ?')->execute([701, 702, $gerenciaId]);
$pdo->prepare('UPDATE mod_energia_contratos SET owner_user_id = ?, gerencia_id = ? WHERE id = ?')->execute([703, $gerenciaId, $contractId]);
$pdo->prepare('INSERT INTO mod_energia_contratos (contrato_ref, cliente_nombre, servicio, estado, owner_user_id) VALUES (?, ?, ?, ?, ?)')
    ->execute(['ENE-SCOPE-OUTSIDE', 'Fuera de alcance', 'electricidad', 'activo', 799]);
$outsideScopeContractId = (int) $pdo->lastInsertId();
$assert(energia_contract_is_accessible($pdo, $contractId, 703, 900), 'El comercial debe poder consultar su propio contrato.');
$assert(!energia_contract_is_accessible($pdo, $outsideScopeContractId, 703, 900), 'El comercial no debe consultar contratos ajenos.');
$assert(energia_contract_is_accessible($pdo, $contractId, 702, 900), 'El gerente debe consultar contratos de su gerencia.');
$assert(energia_contract_is_accessible($pdo, $contractId, 701, 900), 'El director debe consultar contratos de su dirección.');
$emptyOwnerScope = energia_contract_access_scope($pdo, 704, 900, 'c', 'test_empty_owner');
$emptyOwnerStmt = $pdo->prepare('SELECT COUNT(*) FROM mod_energia_contratos c WHERE ' . implode(' AND ', $emptyOwnerScope['where']));
$emptyOwnerStmt->execute($emptyOwnerScope['params']);
$assert((int) $emptyOwnerStmt->fetchColumn() === 0 && ($emptyOwnerScope['scope'] ?? '') === 'owner', 'Un comercial sin contratos debe obtener una cartera vacía, nunca alcance global.');
$pdo->prepare('INSERT INTO module_group_permissions (module_slug, group_id, permission_key, is_allowed) VALUES (?, ?, ?, 1)')
    ->execute(['energia', 901, 'energia_contratos.ver_todos']);
$assert(energia_contract_is_accessible($pdo, $outsideScopeContractId, 704, 901), 'La vista global solo debe abrirse con ver_todos concedido explícitamente.');

$manifest = json_decode((string) file_get_contents($root . '/modules/energia/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$viewIds = array_column($manifest['views'] ?? [], 'id');
$actionIds = array_column($manifest['actions'] ?? [], 'id');
$assert(in_array('energia_tarifas', $viewIds, true), 'El catálogo de tarifas debe estar registrado como vista del módulo.');
$assert(in_array('save_tarifa', $actionIds, true), 'El catálogo de tarifas debe exponer su acción de guardado.');
$assert(in_array('energia_comisiones', $viewIds, true), 'El catálogo de comisiones debe estar registrado como vista del módulo.');
foreach (['save_comision_config', 'save_comision_objective', 'save_comision_rule', 'delete_comision_catalog'] as $actionId) {
    $assert(in_array($actionId, $actionIds, true), 'El catálogo de comisiones debe exponer la acción: ' . $actionId);
}
$assert(in_array('energia_calendario', $viewIds, true), 'El calendario de contratos debe estar registrado como vista del módulo.');
$assert(in_array('calendar_feed', $actionIds, true), 'El calendario de contratos debe exponer su feed protegido.');
$assert(in_array('create_contract_client', $actionIds, true), 'El alta desde contrato debe exponer una acción de cliente CRM.');
$assert(in_array('save_contract_incident', $actionIds, true), 'El expediente contractual debe exponer la acción protegida de incidencias.');
$assert(in_array('save_contract_tags', $actionIds, true), 'El expediente contractual debe exponer la acción protegida de etiquetas.');
$states = $pdo->query('SELECT clave FROM mod_energia_estados WHERE activo = 1')->fetchAll(PDO::FETCH_COLUMN) ?: [];
foreach (['pendiente_comprobacion', 'scoring', 'incidencia', 'en_tramite', 'pendiente_documentacion'] as $state) {
    $assert(in_array($state, $states, true), 'Falta estado operativo Iberlux en el catálogo: ' . $state);
}
$legacyStatusMigrationPdo = new PDO('sqlite::memory:');
$legacyStatusMigrationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$legacyStatusMigrationPdo->exec('CREATE TABLE mod_energia_estados (id INTEGER PRIMARY KEY, clave TEXT UNIQUE, nombre TEXT, color TEXT, orden INTEGER, activo INTEGER);');
$legacyStatusMigrationPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000030_iberlux_legacy_statuses.sql'));
$legacyStatusKeys = $legacyStatusMigrationPdo->query('SELECT clave FROM mod_energia_estados')->fetchAll(PDO::FETCH_COLUMN) ?: [];
foreach (['no_firmado', 'pendiente_firma', 'contratado_cae', 'pendiente_preevaluacion', 'titular_incorrecto', 'pendiente_sms'] as $state) {
    $assert(in_array($state, $legacyStatusKeys, true), 'La migración debe conservar el estado observado de Iberlux: ' . $state);
}
$expectedIberluxStates = [
    'Alta' => 'activo', 'Incidencia' => 'incidencia', 'Baja' => 'cancelado',
    'Baja Anticipada' => 'baja_anticipada', 'Scoring' => 'scoring',
    'No firmado' => 'no_firmado', 'En Trámite' => 'en_tramite',
    'Pendiente Comprobación' => 'pendiente_comprobacion', 'Pendiente de Firma' => 'pendiente_firma',
    'Contratado CAE' => 'contratado_cae', 'PUENTE' => 'puente', 'Contratado' => 'contratado',
    'Pendiente de Preevaluación' => 'pendiente_preevaluacion', 'Viable' => 'viable',
    'No Viable' => 'no_viable', 'Cortado' => 'cortado',
    'Pendiente Documentación' => 'pendiente_documentacion', 'Titular Incorrecto' => 'titular_incorrecto',
    'Pendiente de Verificación' => 'pendiente_verificacion', 'Pendiente SMS' => 'pendiente_sms',
];
foreach ($expectedIberluxStates as $legacyState => $expectedState) {
    $assert(energia_iberlux_status_key($legacyState) === $expectedState, 'El estado Iberlux debe normalizarse sin degradar su estado operativo: ' . $legacyState);
}
$statusCatalogPdo = new PDO('sqlite::memory:');
$statusCatalogPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$statusCatalogPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260429_000004_add_estados.sql'));
$statusCatalogPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000022_contract_status_catalog.sql'));
$statusCatalogPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000030_iberlux_legacy_statuses.sql'));
foreach (array_values(array_unique($expectedIberluxStates)) as $expectedState) {
    $stateStmt = $statusCatalogPdo->prepare('SELECT activo FROM mod_energia_estados WHERE clave = ?');
    $stateStmt->execute([$expectedState]);
    $assert((int) $stateStmt->fetchColumn() === 1, 'La instalación limpia debe registrar como activo el estado importable: ' . $expectedState);
}

$formSource = (string) file_get_contents($root . '/modules/energia/views/form.php');
$saveSource = (string) file_get_contents($root . '/modules/energia/actions/save_contract.php');
$createSource = (string) file_get_contents($root . '/modules/energia/actions/create_contract.php');
$createClientSource = (string) file_get_contents($root . '/modules/energia/actions/create_contract_client.php');
$carrierSource = (string) file_get_contents($root . '/modules/energia/actions/save_comercializadora.php');
$carrierViewSource = (string) file_get_contents($root . '/modules/energia/views/comercializadoras.php');
$commissionViewSource = (string) file_get_contents($root . '/modules/energia/views/comisiones.php');
$commissionRuleSource = (string) file_get_contents($root . '/modules/energia/actions/save_comision_rule.php');
$commissionDeleteSource = (string) file_get_contents($root . '/modules/energia/actions/delete_comision_catalog.php');
$calculatorSource = (string) file_get_contents($root . '/modules/energia/views/calculadora.php');
$assert(str_contains($formSource, 'energia-tarifa-id') && str_contains($formSource, 'syncTariffOptions'), 'El formulario contractual debe consumir el catálogo de tarifas.');
$assert(str_contains($formSource, 'energia-client-create-modal') && str_contains($formSource, 'create_contract_client&ajax=1'), 'El formulario contractual debe permitir crear una ficha de cliente sin abandonar el alta.');
$assert(str_contains($formSource, 'energia-client-representatives-field') && str_contains($formSource, 'representative_ids[]') && str_contains($createClientSource, 'client_representatives') && str_contains($createClientSource, 'Selecciona al menos un representante'), 'El alta rápida de una empresa debe conservar la relación nativa con sus representantes CRM.');
$assert(str_contains($formSource, 'data-energia-form-section') && str_contains($formSource, 'energia-form-suministro') && str_contains($formSource, "scrollIntoView({ behavior: 'smooth'"), 'El formulario largo debe ofrecer navegación visual inmediata entre las secciones del expediente.');
$assert(str_contains($formSource, "action=<?php echo s(\$contractAction); ?>") && str_contains($formSource, '$canSaveContract'), 'El formulario debe diferenciar permiso y acción de alta frente a edición.');
$assert(str_contains($saveSource, 'ENERGIA_CONTRACT_CREATE_ACTION') && str_contains($saveSource, 'La acción de edición requiere un contrato existente.'), 'La persistencia debe impedir que una acción de edición cree contratos.');
$assert(str_contains($createSource, "define('ENERGIA_CONTRACT_CREATE_ACTION', true)") && str_contains($createSource, "require __DIR__ . '/save_contract.php'"), 'El alta debe reutilizar el flujo validado con permiso propio.');
$assert(str_contains($carrierSource, 'notificacion_email_activa') && str_contains($carrierViewSource, 'Notificación por email activa'), 'La comercializadora debe separar el indicador histórico de notificación de su destinatario opcional.');
$assert(str_contains($commissionViewSource, 'data-core-pines-modal-root="1"') && str_contains($commissionViewSource, 'id="energia-commission-rule-modal"') && str_contains($commissionViewSource, 'Nueva regla') && str_contains($commissionViewSource, 'hx-post="router.php?view=energia_comisiones&action=save_comision_rule"'), 'Comisiones debe ofrecer una gestión V2 con CorePines para catálogo, objetivos y reglas.');
$vencimientosView = (string) file_get_contents($root . '/modules/energia/views/vencimientos.php');
$assert(str_contains($vencimientosView, 'id="energia-vencimientos-live"') && !str_contains($vencimientosView, 'hx-trigger=') && str_contains($vencimientosView, 'id="energia-venc-page"'), 'Vencimientos debe conservar filtros sin polling HTMX que interrumpa la navegación.');
$renovacionesView = (string) file_get_contents($root . '/modules/energia/views/renovaciones.php');
$assert(str_contains($renovacionesView, 'id="energia-renovaciones-live"') && !str_contains($renovacionesView, 'hx-trigger=') && str_contains($renovacionesView, 'id="energia-ren-page"'), 'Renovaciones debe conservar filtros sin polling HTMX que interrumpa la navegación.');
$unlocksView = (string) file_get_contents($root . '/modules/energia/views/desbloqueos.php');
$assert(str_contains($unlocksView, 'id="energia-desbloqueos-live"') && !str_contains($unlocksView, 'hx-trigger=') && !str_contains($unlocksView, 'some(function(item)'), 'Desbloqueos no debe registrar polling HTMX que interrumpa la navegación.');
$estadosView = (string) file_get_contents($root . '/modules/energia/views/estados.php');
$panelSource = (string) file_get_contents($root . '/modules/energia/views/panel.php');
$advancedTableSource = (string) file_get_contents($root . '/modules/energia/views/table.php');
$gerenciasViewSource = (string) file_get_contents($root . '/modules/energia/views/gerencias.php');
$carrierViewV2Source = (string) file_get_contents($root . '/modules/energia/views/comercializadoras.php');
$assert(str_contains($estadosView, '$canManage = isset($gestor_modulos)') && str_contains($estadosView, 'Solo lectura') && str_contains($estadosView, '<?php if ($canManage): ?><script>'), 'Estados debe alinear sus controles visuales con el permiso de gestión.');
$assert(str_contains($panelSource, '$canManageStates') && str_contains($panelSource, '<?php if ($canManageStates): ?><button id="energia-open-flow"') && str_contains($panelSource, '$canCreateContract') && str_contains($panelSource, '<?php if ($canCreateContract): ?><button hx-get="router.php?view=energia_contrato_form&id=0'), 'El panel contractual solo debe ofrecer configuración de estados y altas a perfiles autorizados.');
$assert(str_contains($advancedTableSource, '<th class="px-4 py-3 label-mono text-secondary text-right">Acciones</th>') && str_contains($advancedTableSource, 'energia_contrato_detalle&id=<?php echo (int)$r[\'id\']; ?>'), 'La vista avanzada debe conservar una acción de consulta para perfiles sin edición.');
$assert(!str_contains($advancedTableSource, 'every 8s') && !str_contains($advancedTableSource, 'some(function(item)'), 'La tabla avanzada no debe registrar polling HTMX que pueda romper la navegación.');
$assert(str_contains($gerenciasViewSource, '<?php if ($canGestionarGerencias): ?><button type="button" data-energia-modal-open="energia-gerencia-create-modal"') && str_contains($gerenciasViewSource, 'id="energia-gerencia-create-modal"') && str_contains($gerenciasViewSource, 'hx-post="router.php?view=energia_gerencias&action=save_gerencia"') && str_contains($gerenciasViewSource, 'Solo lectura'), 'Gerencias debe mostrar sus datos sin exponer operaciones administrativas a perfiles no autorizados y reservar el alta al modal CorePines.');
$assert(str_contains($carrierViewV2Source, "'energia_comercializadoras.gestionar'") && str_contains($carrierViewV2Source, '<?php if ($canManage): ?><button type="button" data-energia-modal-open="energia-carrier-create-modal"'), 'Comercializadoras debe conservar la consulta del catálogo sin exponer mutaciones a perfiles no autorizados.');
$assert(str_contains($carrierViewV2Source, '$carrierLogo') && str_contains($carrierViewV2Source, 'referrerpolicy="no-referrer"') && str_contains($carrierViewV2Source, 'loading="lazy"'), 'El catálogo de comercializadoras debe aprovechar el logo histórico con una carga visual segura y diferida.');
$tariffPermissionViewSource = (string) file_get_contents($root . '/modules/energia/views/tarifas.php');
$assert(str_contains($tariffPermissionViewSource, "'energia_tarifas.gestionar'") && str_contains($tariffPermissionViewSource, '<?php if ($canManage): ?><button type="button" data-energia-modal-open="energia-tariff-create-modal"') && str_contains($tariffPermissionViewSource, 'data-energia-modal-open="energia-tariff-edit-<?php echo (int) $row[\'id\']; ?>"') && str_contains($tariffPermissionViewSource, 'Ver condiciones') && str_contains($tariffPermissionViewSource, 'Ficha tarifaria · consulta'), 'Tarifas debe reservar las altas y ediciones para el permiso de gestión mediante fichas CorePines, manteniendo una consulta rica.');
$contractDetailSource = (string) file_get_contents($root . '/modules/energia/views/contract_detail.php');
$assert(str_contains($contractDetailSource, "'iban_cliente'") && str_contains($contractDetailSource, '$contractIban') && str_contains($contractDetailSource, 'Cuenta del titular y del suministro') && str_contains($contractDetailSource, 'DISTINTO DEL TITULAR') && str_contains($contractDetailSource, 'permiso de datos sensibles'), 'El detalle contractual debe distinguir visualmente el IBAN del titular del IBAN del suministro y proteger ambos como datos sensibles.');
$assert(str_contains($contractDetailSource, '$serviceSpecificFields') && str_contains($contractDetailSource, 'energia_service_fields_config($pdo)') && str_contains($contractDetailSource, '$storedServiceFields[$contractService]') && str_contains($contractDetailSource, 'serviceSpecificField'), 'Los campos configurables del servicio deben leerse también en el detalle contractual, respetando su estructura por servicio.');
$preflightSource = (string) file_get_contents($root . '/modules/energia/tools/iberlux_contracts_preflight.py');
$assert(str_contains($preflightSource, 'STATE_MAP') && str_contains($preflightSource, 'state_normalization') && str_contains($preflightSource, 'Estados sin normalización'), 'El preflight debe bloquear decisiones de importación hasta cubrir todos los estados Iberlux.');
$assert(str_contains($preflightSource, 'RELATION_TABLES') && str_contains($preflightSource, 'user_gerencia_roles') && str_contains($preflightSource, 'gerencia_carrier_links'), 'El preflight debe comprobar las relaciones organizativas necesarias para reconstruir gerencias y subgrupos de comercializadoras.');
$kanbanSource = (string) file_get_contents($root . '/modules/energia/views/kanban.php');
$assert(str_contains($kanbanSource, '$totalRows > $kanbanLimit') && str_contains($kanbanSource, 'Abrir vista avanzada completa') && str_contains($kanbanSource, 'hx-include="#energia-q,#energia-estado'), 'El Kanban no debe ocultar contratos por su límite visual sin informar ni perder el filtro al abrir el listado completo.');
$assert(!str_contains($kanbanSource, 'hx-trigger=') && !str_contains($kanbanSource, 'some(function(item)'), 'El Kanban no debe registrar polling HTMX que pueda romper la navegación.');
$assert(str_contains($panelSource, '$selectedQuery') && str_contains($panelSource, 'value="<?php echo s($selectedDesde); ?>"'), 'El panel contractual debe reconstruir sus filtros al alternar entre Kanban y vista avanzada.');
$adminViewSource = (string) file_get_contents($root . '/modules/energia/views/admin.php');
$assert(str_contains($adminViewSource, "'energia_admin.gestionar'") && str_contains($adminViewSource, 'requiere permiso de administración de Energía') && str_contains($panelSource, '$canManageAdmin'), 'La configuración administrativa debe protegerse tanto en la vista como en su CTA de acceso.');
$calendarViewSource = (string) file_get_contents($root . '/modules/energia/views/calendar.php');
$assert(str_contains($calendarViewSource, '$canCreateContract') && str_contains($calendarViewSource, '<?php if ($canCreateContract): ?><button hx-get="router.php?view=energia_contrato_form&id=0"'), 'El calendario debe ofrecer el alta contractual solo a perfiles con permiso de creación.');
$assert(str_contains($vencimientosView, '$canCreateContract') && str_contains($vencimientosView, 'energia_contrato_detalle&id=<?php echo (int) ($renewalChain[\'latest_child_contract_id\'] ?? 0); ?>') && str_contains($renovacionesView, '$canCreateContract'), 'Las colas de renovación deben permitir consultar la cadena, pero reservar su creación a perfiles autorizados.');
$assert(str_contains($commissionRuleSource, "['usuario', 'gerencia']") && str_contains($commissionRuleSource, 'La tarifa no coincide con el alcance'), 'Las reglas de comisión deben validar beneficiario y coherencia comercializadora/tarifa.');
$assert(str_contains($commissionViewSource, '$canManage') && str_contains($commissionViewSource, 'delete_comision_catalog') && str_contains($commissionDeleteSource, 'legacy_iberlux_id'), 'La gestión visual de comisiones debe respetar permisos y proteger las configuraciones históricas ante borrado.');
$assert(str_contains((string) file_get_contents($root . '/modules/energia/actions/_common.php'), 'function energia_commission_catalog_match') && str_contains($saveSource, 'aplicar_comision_catalogo') && str_contains($saveSource, 'ya participa en una liquidación'), 'El catálogo de comisiones debe poder aplicarse de forma explícita a contratos futuros y no reescribir contratos ya liquidados.');
$assert(str_contains((string) file_get_contents($root . '/modules/energia/actions/_common.php'), 'function energia_commission_policy_preview') && str_contains($calculatorSource, 'Política de comisión') && str_contains($calculatorSource, 'no modifica ninguna liquidación'), 'La calculadora debe explicar objetivos y reglas Iberlux sin alterar el histórico económico.');
$clientCreateSource = (string) file_get_contents($root . '/modules/energia/actions/create_contract_client.php');
$assert(str_contains($clientCreateSource, 'CustomFieldService::saveEntityValues') && str_contains($clientCreateSource, "'clasificacion_energia'") && str_contains($clientCreateSource, "'iban'"), 'El alta rápida debe guardar clasificación como custom field e identidad/IBAN en el perfil core.');
$tableSource = (string) file_get_contents($root . '/modules/energia/views/table.php');
$bulkActionSource = (string) file_get_contents($root . '/modules/energia/actions/bulk_update_contracts.php');
foreach (['F. real', 'Últ. cambio', 'F. alta / baja', 'Cía / tarifa', 'Mant.'] as $legacyColumn) {
    $assert(str_contains($tableSource, $legacyColumn), 'La vista avanzada debe conservar la columna operativa Iberlux: ' . $legacyColumn);
}
$assert(str_contains($tableSource, 'renew_from=') && str_contains((string) file_get_contents($root . '/modules/energia/views/kanban.php'), 'renew_from='), 'Las superficies de seguimiento deben iniciar una renovación desde el contrato observado.');
$assert(str_contains($tableSource, '$sortColumns') && str_contains($tableSource, 'energia-sort') && str_contains($tableSource, '$sortHeader'), 'La vista avanzada debe conservar ordenación de servidor en sus columnas operativas.');
$assert(str_contains($tableSource, 'Acciones masivas') && str_contains($tableSource, 'name="ids[]"') && str_contains($tableSource, 'bulk_update_contracts') && str_contains($bulkActionSource, "['estado', 'comercial']") && str_contains($bulkActionSource, 'energia_contract_access_scope') && str_contains($bulkActionSource, "'bulk' => true"), 'La vista avanzada debe convertir la selección Iberlux en cambios masivos de estado o comercial, dentro del alcance inmutable y con trazabilidad.');
$assert(str_contains($bulkActionSource, 'energia_transition_contract') && str_contains($tableSource, 'policies[status].requires_operational_date') && !str_contains($tableSource, "fetch('router.php?view=energia_contratos&action=update_contract_status"), 'Los cambios masivos e inline deben consumir la transición común mediante HTMX y solicitar los datos de la política.');
$unlocksSource = (string) file_get_contents($root . '/modules/energia/views/desbloqueos.php');
$assert(str_contains($unlocksSource, 'energia-desbloqueos-live') && !str_contains($unlocksSource, 'hx-trigger='), 'La cola de desbloqueos debe conservar sus estados de decisión sin polling HTMX.');
$assert(str_contains($unlocksSource, '$canResolveUnlocks') && str_contains($unlocksSource, 'Pendiente de responsable'), 'La cola de desbloqueos debe ocultar la resolución a quien no tenga autoridad de revisión.');
$operationsSource = (string) file_get_contents($root . '/modules/energia/views/operaciones.php');
$assert(str_contains($operationsSource, 'Ver expediente') && str_contains($operationsSource, 'router.php?view=energia_contrato_detalle&id=<?php echo (int) ($event[\'contrato_id\'] ?? 0); ?>') && str_contains($operationsSource, 'router.php?view=energia_contrato_detalle&id=<?php echo (int) ($review[\'contrato_id\'] ?? 0); ?>'), 'El panel operativo debe abrir el expediente contractual, también desde actividad y desbloqueos, sin llevar directamente a edición.');
$assert(str_contains($operationsSource, 'Pipeline abierto') && str_contains((string) file_get_contents($root . '/modules/energia/actions/_common.php'), 'energia_contract_is_open_pipeline_state($estado)') && str_contains((string) file_get_contents($root . '/modules/energia/actions/_common.php'), 'energia_contract_is_incident_state($estado)'), 'Los KPIs operativos deben usar la semántica del pipeline Iberlux y no el conjunto reducido de estados inicial.');
$assert(str_contains($operationsSource, '$canSeeMoney') && str_contains($operationsSource, '<?php if ($canSeeMoney): ?><section') && str_contains($operationsSource, '$responsables = $canSeeMoney ?'), 'Operaciones debe ocultar importes, recoveries y cuadros económicos a perfiles sin permiso financiero.');
$contractFormSource = (string) file_get_contents($root . '/modules/energia/views/form.php');
$assert(str_contains($contractFormSource, 'Ver contrato origen') && str_contains($contractFormSource, 'Ver origen') && str_contains($contractFormSource, 'Ver renovación') && str_contains($contractFormSource, 'router.php?view=energia_contrato_detalle&id=<?php echo (int) ($renewalLinks[\'parent\'][\'id\'] ?? 0); ?>'), 'La cadena de renovaciones debe abrir fichas de consulta y no editar contratos por accidente.');
$clientPanelSource = (string) file_get_contents($root . '/modules/energia/mounts/client_panel.php');
$assert(str_contains($clientPanelSource, '$canCreateContract') && str_contains($clientPanelSource, '<?php if ($canCreateContract): ?><button') && str_contains($clientPanelSource, 'energia_contrato_form&id=0&client_id=') && str_contains($clientPanelSource, '<?php if ($canCreateContract && $daysRemaining !== null'), 'La ficha de cliente debe reservar los CTA de alta y renovación a perfiles autorizados.');
$detailSource = (string) file_get_contents($root . '/modules/energia/views/contract_detail.php');
$commonSource = (string) file_get_contents($root . '/modules/energia/actions/_common.php');
$incidentActionSource = (string) file_get_contents($root . '/modules/energia/actions/save_contract_incident.php');
$tagActionSource = (string) file_get_contents($root . '/modules/energia/actions/save_contract_tags.php');
$statusActionSource = (string) file_get_contents($root . '/modules/energia/actions/update_contract_status.php');
$assert(str_contains($detailSource, 'INCIDENCIA ABIERTA') && str_contains($detailSource, 'save_contract_incident') && str_contains($detailSource, 'Resolver incidencia') && str_contains($incidentActionSource, 'energia_transition_contract') && str_contains($commonSource, "'incidencia_abierta'") && str_contains($commonSource, "'incidencia_resuelta'"), 'El expediente debe gestionar motivo, prioridad y resolución mediante la transición de dominio, sin reducirlas a un estado plano.');
$assert(str_contains($detailSource, 'IBERLUX:') && str_contains($detailSource, "legacy_estado") && str_contains($detailSource, "legacy_prioridad"), 'El expediente debe identificar visualmente el estado y prioridad heredados cuando se trate de una incidencia importada.');
$assert(str_contains($detailSource, 'Gestionar etiquetas') && str_contains($detailSource, 'CoreTagify') && str_contains($detailSource, 'save_contract_tags') && str_contains($tagActionSource, 'mod_energia_contrato_etiquetas'), 'El expediente debe usar Tagify para mantener etiquetas contractuales como relación auditable.');
$assert(str_contains($panelSource, 'id="energia-tag-filter"') && str_contains($advancedTableSource, 'ct.etiqueta_id = :tag_id') && str_contains($kanbanSource, "\$_GET['energia-tag-filter']"), 'La vista avanzada y el Kanban deben conservar el filtro por etiqueta de Iberlux.');
$assert(str_contains($detailSource, 'Cambiar estado') && str_contains($detailSource, 'name="status_date"') && str_contains($detailSource, 'id="energia-status-modal"') && str_contains($detailSource, 'data-core-pines-modal-root="1"') && str_contains($detailSource, 'statusPolicies') && str_contains($statusActionSource, 'energia_transition_contract') && str_contains($commonSource, 'function energia_contract_transition_date_is_valid') && str_contains($commonSource, '$pdo->beginTransaction()') && str_contains($commonSource, "'fecha_activacion'"), 'El expediente debe consumir la política del estado desde CorePines y delegar la trazabilidad atómica en la transición de dominio.');
$assert(str_contains($detailSource, '$configuredStatusColor') && str_contains($detailSource, '$configuredStatusLabel'), 'El expediente debe reflejar el nombre y color configurado del estado contractual.');
$assert(str_contains($detailSource, 'Pago histórico del contrato') && str_contains($detailSource, 'No generan ni modifican liquidaciones del CRM.'), 'El expediente debe distinguir los pagos históricos Iberlux de las liquidaciones propias del CRM.');
$assert(!str_contains($formSource, 'tarifa_acceso') && !str_contains($formSource, 'discriminacion_horaria') && !str_contains($formSource, 'consumo_anual_kwh') && !str_contains($formSource, '>Referencia externa<'), 'El alta contractual no debe inventar campos técnicos que no forman parte del flujo de Iberlux.');
$assert(str_contains($formSource, 'id="energia-tarifa-id" name="tarifa_id"') && str_contains($formSource, 'data-carrier=') && str_contains($formSource, 'syncTariffOptions'), 'La tarifa comercial debe ser un desplegable del catálogo y filtrarse por la comercializadora elegida.');
$assert(str_contains($formSource, 'data-addr-lat-target="#energia-supply-latitude"') && str_contains($formSource, 'address:resolved') && str_contains($formSource, 'energia-supply-address-verified') && str_contains($saveSource, "'supply_latitude'") && str_contains($saveSource, 'debe seleccionarse de las sugerencias'), 'El formulario debe validar una dirección geocodificada y conservar sus coordenadas para Leaflet.');
$assert(str_contains($formSource, 'energia-cte-card') && str_contains($formSource, 'updateCteZone') && str_contains((string) file_get_contents($root . '/modules/energia/actions/_common.php'), 'function energia_cte_zone_for_location'), 'La zona climática CTE debe calcularse y mostrarse desde la dirección validada, también en servidor.');
$assert(str_contains($detailSource, 'data-energia-contract-map') && str_contains($detailSource, "CRMAssetLoader.load('geo')"), 'El expediente debe mostrar el mapa Leaflet del suministro cuando existan coordenadas.');
$assert(str_contains($saveSource, 'La tarifa principal no corresponde'), 'El guardado contractual debe validar la coherencia de tarifa.');
$commonSource = (string) file_get_contents($root . '/modules/energia/actions/_common.php');
$coreMaskSource = (string) file_get_contents($root . '/assets/js/core-mask.js');
$assert(str_contains($commonSource, 'function energia_iban_is_valid') && str_contains($saveSource, 'El IBAN del contrato no es válido'), 'El contrato debe normalizar y validar su IBAN de domiciliación.');
$assert(str_contains($clientCreateSource, 'El IBAN del cliente no es válido') && str_contains($formSource, 'data-core-mask="iban"') && str_contains($coreMaskSource, "type === 'iban'"), 'Cliente y contrato deben tratar los IBAN como datos separados y con formato guiado.');
$assert(str_contains($formSource, 'name="owner_user_id"') && str_contains($saveSource, 'comercial_reasignado') && str_contains($saveSource, 'owner_user_id=:owner_user_id') && str_contains($saveSource, 'El comercial debe pertenecer a la gerencia seleccionada.'), 'El expediente debe permitir reasignar el comercial con trazabilidad y respetar la gerencia, como en Iberlux.');
$assert(str_contains($formSource, 'ownerOptionsByGerencia') && str_contains($formSource, 'updateOwnerScope(true)') && str_contains($formSource, 'Equipo disponible:') && str_contains($formSource, 'Selecciona un comercial perteneciente a la gerencia antes de guardar.'), 'Al cambiar la gerencia, el formulario debe ofrecer y exigir preventivamente el equipo comercial permitido.');
$assert(
    str_contains($formSource, 'window.CoreSelect.getOptions(ownerSelect)')
        && str_contains($formSource, 'const availableOwners = isScoped')
        && str_contains($formSource, ': ownerCatalog;'),
    'Sin gerencia, el alta debe conservar el catálogo completo de comerciales capturado por CoreSelect en lugar de vaciarlo.'
);
$assert(str_contains($commonSource, "'comercial_reasignado' => 'Comercial reasignado'") && str_contains($saveSource, 'from_label') && str_contains($detailSource, "event['actor_name']"), 'La cronología debe explicar quién reasignó el contrato y entre qué comerciales.');
$assert(str_contains($commonSource, 'function energia_gerencia_allows_comercializadora') && str_contains($saveSource, 'no está autorizada para la gerencia elegida') && str_contains($formSource, 'updateCarrierScope(true)'), 'El subgrupo de comercializadoras de la gerencia debe restringir realmente el alta contractual.');
$assert(str_contains($formSource, 'carrierScopesByGerencia') && str_contains($formSource, 'updateCarrierScope(true)') && str_contains($formSource, 'Subgrupo activo:'), 'El formulario debe filtrar preventivamente las comercializadoras y tarifas al cambiar de gerencia.');
$assert(str_contains($formSource, 'data-core-filepond') && str_contains($formSource, 'contract_documents[]') && str_contains($formSource, 'hx-encoding="multipart/form-data"') && str_contains($detailSource, 'entity_type=contract') && str_contains($saveSource, 'energia_store_new_contract_uploads') && str_contains($commonSource, "'relative_dir' => 'uploads/media/contract/' . \$contractId"), 'El alta debe aceptar documentación inicial con FilePond y guardarla en la carpeta contextual de elFinder; después, Medios sigue siendo el gestor documental.');
$mediaConnectorSource = (string) file_get_contents($root . '/actions/media/elfinder_connector.php');
$mediaResolveSource = (string) file_get_contents($root . '/actions/media/resolve_from_path.php');
$mediaHookSource = (string) file_get_contents($root . '/modules/energia/hooks/media_entity_access.php');
$assert(
    str_contains($mediaConnectorSource, 'MediaEntityAccess::resolve')
        && str_contains($mediaResolveSource, 'MediaEntityAccess::resolve')
        && str_contains($mediaHookSource, 'energia_contract_is_accessible')
        && in_array('media.entity.access', array_column($manifest['hooks'] ?? [], 'anchor'), true),
    'El expediente documental debe reutilizar un hook de autorización del core y el mismo alcance contractual de Energía.'
);
$gerenciasSource = (string) file_get_contents($root . '/modules/energia/views/gerencias.php');
$assert(
    str_contains($gerenciasSource, 'name="comercializadoras[]" multiple data-core-select data-core-select-engine="pines" data-core-select-search="true"')
        && str_contains($gerenciasSource, 'Comercializadoras autorizadas'),
    'Las comercializadoras autorizadas por gerencia deben gestionarse como selección múltiple buscable con PineUI.'
);
$assert(str_contains($commonSource, "'alarmas' => 'Alarmas'"), 'El catálogo de servicios debe exponer Alarmas.');
$carrierSaveSource = (string) file_get_contents($root . '/modules/energia/actions/save_comercializadora.php');
$assert(str_contains($carrierSaveSource, 'energia_service_keys()') && str_contains((string) file_get_contents($root . '/modules/energia/views/comercializadoras.php'), '$services = energia_service_keys()'), 'Las comercializadoras deben admitir el mismo catálogo de servicios que los contratos.');
$tariffSaveSource = (string) file_get_contents($root . '/modules/energia/actions/save_tarifa.php');
$tariffViewSource = (string) file_get_contents($root . '/modules/energia/views/tarifas.php');
$assert(str_contains($commonSource, 'function energia_tariff_service_keys') && str_contains($tariffSaveSource, 'energia_tariff_service_keys()'), 'Las tarifas deben usar un catálogo común y excluir solo el contrato mixto, que combina dos tarifas.');
$assert(str_contains($tariffViewSource, 'name="notas"') && str_contains($tariffViewSource, 'Notas operativas'), 'Las notas de tarifa de Iberlux deben ser editables sin mezclarse con la descripción comercial.');
$calendarSource = (string) file_get_contents($root . '/modules/energia/views/calendar.php');
$calendarFeedSource = (string) file_get_contents($root . '/modules/energia/actions/calendar_feed.php');
$assert(str_contains($calendarSource, 'FullCalendar.Calendar') && str_contains($calendarFeedSource, 'energia_contract_renewal_due_meta'), 'El calendario debe renderizar FullCalendar y exponer renovaciones reales.');
$calculatorSource = (string) file_get_contents($root . '/modules/energia/views/calculadora.php');
$assert(str_contains($calculatorSource, 'energia_contract_access_scope') && str_contains($calculatorSource, 'fuera de tu alcance'), 'La calculadora contextual no debe poder precargar contratos ajenos mediante su ID.');
$assert(str_contains($commonSource, '$energiaCommonOwnsActionBootstrap'), 'Los helpers de Energía deben coexistir con la guardia explícita de acciones.');

$migrationPdo = new PDO('sqlite::memory:');
$migrationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$migrationPdo->exec('CREATE TABLE mod_energia_tarifas (id INTEGER PRIMARY KEY, comercializadora_id INTEGER, nombre TEXT)');
$migrationPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000020_tarifa_legacy_fields.sql'));
$migrationColumns = array_column($migrationPdo->query('PRAGMA table_info(mod_energia_tarifas)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$assert(in_array('pp1', $migrationColumns, true) && in_array('valor', $migrationColumns, true), 'La migración SQLite de campos tarifarios debe aplicarse sobre un catálogo existente.');

$contractMigrationPdo = new PDO('sqlite::memory:');
$contractMigrationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$contractMigrationPdo->exec('CREATE TABLE mod_energia_contratos (id INTEGER PRIMARY KEY, contrato_ref TEXT)');
$contractMigrationPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000021_contract_legacy_operational_fields.sql'));
$contractMigrationColumns = array_column($contractMigrationPdo->query('PRAGMA table_info(mod_energia_contratos)')->fetchAll(PDO::FETCH_ASSOC), 'name');
foreach (['num_contrato_fibra', 'referencia_alarma', 'direccion_gas', 'retrocomision_dias_gas', 'urgente_at'] as $column) {
    $assert(in_array($column, $contractMigrationColumns, true), 'La migración de contrato debe conservar campo operativo: ' . $column);
}

$provenanceMigrationPdo = new PDO('sqlite::memory:');
$provenanceMigrationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$provenanceMigrationPdo->exec('CREATE TABLE mod_energia_contratos (id INTEGER PRIMARY KEY, contrato_ref TEXT);');
$provenanceMigrationPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000026_contract_legacy_payment_provenance.sql'));
$provenanceColumns = array_column($provenanceMigrationPdo->query('PRAGMA table_info(mod_energia_contratos)')->fetchAll(PDO::FETCH_ASSOC), 'name');
foreach (['legacy_iberlux_id', 'legacy_fecha_creacion', 'legacy_valor_contrato_pagado', 'legacy_comision_pagada', 'legacy_comision_pagada_periodo_id', 'legacy_comision_pagada_at'] as $column) {
    $assert(in_array($column, $provenanceColumns, true), 'La migración de procedencia debe conservar campo de pago histórico: ' . $column);
}
$assert(str_contains((string) file_get_contents($root . '/modules/energia/db/migrations/mysql/20260731_000026_contract_legacy_payment_provenance.sql'), 'legacy_iberlux_id'), 'La migración MySQL debe preservar una clave idempotente de Iberlux.');

$carrierMigrationPdo = new PDO('sqlite::memory:');
$carrierMigrationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$carrierMigrationPdo->exec('CREATE TABLE mod_energia_comercializadoras (id INTEGER PRIMARY KEY, nombre TEXT, email_requerido_contratos INTEGER NOT NULL DEFAULT 0, notificacion_email TEXT);');
$carrierMigrationPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000028_carrier_notification_flag.sql'));
$carrierMigrationColumns = array_column($carrierMigrationPdo->query('PRAGMA table_info(mod_energia_comercializadoras)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$assert(in_array('notificacion_email_activa', $carrierMigrationColumns, true), 'La migración de comercializadoras debe separar el indicador histórico de notificación.');

$commissionCatalogMigrationPdo = new PDO('sqlite::memory:');
$commissionCatalogMigrationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$commissionCatalogMigrationPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000029_commission_catalogs.sql'));
foreach (['mod_energia_comisiones_config', 'mod_energia_comisiones_objetivos', 'mod_energia_comisiones_reglas'] as $table) {
    $assert((bool) $commissionCatalogMigrationPdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = '" . $table . "'")->fetchColumn(), 'La migración debe crear el catálogo de comisiones: ' . $table);
}
$sqliteUninstall = (string) file_get_contents($root . '/modules/energia/db/uninstall.sqlite.sql');
$mysqlUninstall = (string) file_get_contents($root . '/modules/energia/db/uninstall.mysql.sql');
foreach (['mod_energia_comisiones_config', 'mod_energia_comisiones_objetivos', 'mod_energia_comisiones_reglas'] as $table) {
    $assert(str_contains($sqliteUninstall, 'DROP TABLE IF EXISTS ' . $table) && str_contains($mysqlUninstall, 'DROP TABLE IF EXISTS ' . $table), 'La desinstalación debe retirar el catálogo de comisiones: ' . $table);
}
$ruleColumns = array_column($commissionCatalogMigrationPdo->query('PRAGMA table_info(mod_energia_comisiones_reglas)')->fetchAll(PDO::FETCH_ASSOC), 'name');
foreach (['beneficiario_tipo', 'beneficiario_user_id', 'beneficiario_gerencia_id', 'tipo_calculo', 'valor_mant', 'legacy_iberlux_id'] as $column) {
    $assert(in_array($column, $ruleColumns, true), 'La regla de comisión debe conservar el campo Iberlux: ' . $column);
}

$gerenciaMigrationPdo = new PDO('sqlite::memory:');
$gerenciaMigrationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$gerenciaMigrationPdo->exec('CREATE TABLE mod_energia_gerencias (id INTEGER PRIMARY KEY, nombre TEXT, tipo_pago TEXT);');
$gerenciaMigrationPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000027_add_gerencia_commission_mode.sql'));
$gerenciaColumns = array_column($gerenciaMigrationPdo->query('PRAGMA table_info(mod_energia_gerencias)')->fetchAll(PDO::FETCH_ASSOC), 'name');
$assert(in_array('modo_comision', $gerenciaColumns, true), 'La gerencia debe conservar el modo de comisión de Iberlux.');
$gerenciasSource = (string) file_get_contents($root . '/modules/energia/views/gerencias.php');
$gerenciasSaveSource = (string) file_get_contents($root . '/modules/energia/actions/save_gerencia_config.php');
$assert(str_contains($gerenciasSource, 'name="modo_comision"') && str_contains($gerenciasSaveSource, '$modoComision'), 'La configuración de gerencias debe mostrar y guardar el modo de comisión.');
$gerenciaMemberSource = (string) file_get_contents($root . '/modules/energia/actions/add_gerencia_miembro.php');
$gerenciaUserSource = (string) file_get_contents($root . '/modules/energia/actions/create_gerencia_user.php');
$assert(str_contains($gerenciasSource, 'value="gerente"') && str_contains($gerenciaMemberSource, "['gerente', 'lider', 'miembro']") && str_contains($gerenciaUserSource, "['gerente', 'lider', 'miembro']") && str_contains((string) file_get_contents($root . '/modules/energia/db/migrations/mysql/20260731_000031_gerencia_member_manager_role.sql'), "ENUM('gerente','lider','miembro')"), 'La jerarquía de Iberlux debe preservar el rol gerente en la UI, acciones y esquema MySQL de Energía.');

$statusMigrationPdo = new PDO('sqlite::memory:');
$statusMigrationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$statusMigrationPdo->exec('CREATE TABLE mod_energia_contratos (id INTEGER PRIMARY KEY, estado TEXT NOT NULL DEFAULT "borrador"); CREATE TABLE mod_energia_estados (clave TEXT PRIMARY KEY, nombre TEXT, color TEXT, orden INTEGER, activo INTEGER);');
$statusMigrationPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000022_contract_status_catalog.sql'));
$assert((int) $statusMigrationPdo->query("SELECT COUNT(*) FROM mod_energia_estados WHERE clave IN ('scoring', 'incidencia', 'pendiente_comprobacion')")->fetchColumn() === 3, 'La migración de estados debe precargar el pipeline operativo Iberlux.');
$assert(str_contains((string) file_get_contents($root . '/modules/energia/db/migrations/mysql/20260731_000023_add_alarmas_contract_service.sql'), "'alarmas'"), 'La migración MySQL debe ampliar el ENUM contractual con Alarmas.');
$assert(str_contains((string) file_get_contents($root . '/modules/energia/db/install.mysql.sql'), "servicio ENUM('electricidad','gas','caes','movil','fibra','alarmas','mixto')"), 'Una instalación MySQL limpia debe aceptar Alarmas sin depender de una migración posterior.');

$profileMigrationPdo = new PDO('sqlite::memory:');
$profileMigrationPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$profileMigrationPdo->exec('CREATE TABLE custom_field_definitions (id INTEGER PRIMARY KEY, owner_module_slug TEXT, entity_type TEXT, field_key TEXT UNIQUE, label TEXT, field_type TEXT, is_required INTEGER, options_json TEXT, settings_json TEXT, is_active INTEGER, sort_order INTEGER);');
$profileMigrationPdo->exec((string) file_get_contents($root . '/modules/energia/db/migrations/sqlite/20260731_000024_add_client_energy_profile_fields.sql'));
$profileFields = $profileMigrationPdo->query('SELECT field_key FROM custom_field_definitions WHERE entity_type = "client" ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN) ?: [];
foreach (['clasificacion_energia', 'nacionalidad', 'tipo_documento_identidad'] as $profileField) {
    $assert(in_array($profileField, $profileFields, true), 'La migración del perfil del titular debe registrar ' . $profileField . '.');
}

echo "energia_catalog_contract_test: OK\n";
