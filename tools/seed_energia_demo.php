<?php
declare(strict_types=1);

/**
 * Datos navegables, idempotentes y claramente demo para Energía.
 *
 * Uso: php tools/seed_energia_demo.php --apply
 * Sin --apply solo informa de lo que haría. No modifica ni elimina datos
 * existentes; las referencias creadas empiezan por ENE-DEMO-2026-.
 */

$apply = in_array('--apply', $argv ?? [], true);
if (!$apply) {
    echo "Dry-run: se crearían datos demo de Energía. Ejecuta con --apply para aplicarlos.\n";
    exit(0);
}

require_once dirname(__DIR__) . '/db.php';

$required = [
    'mod_energia_contratos',
    'mod_energia_comercializadoras',
    'mod_energia_tarifas',
    'mod_energia_gerencias',
    'mod_energia_gerencia_miembros',
    'mod_energia_gerencia_comercializadoras',
    'mod_energia_eventos',
    'mod_energia_incidencias',
    'mod_energia_desbloqueos',
    'mod_energia_etiquetas',
    'mod_energia_contrato_etiquetas',
    'mod_energia_liquidaciones',
];
$driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
foreach ($required as $table) {
    if (!table_exists($pdo, $driver, $table)) {
        throw new RuntimeException('Energía no está instalado completamente: falta ' . $table . '.');
    }
}

$userIds = $pdo->query("SELECT id FROM users WHERE status = 'active' ORDER BY id ASC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN) ?: [];
if ($userIds === []) {
    throw new RuntimeException('No hay usuarios activos para asignar los contratos demo.');
}
$owner = (int) $userIds[0];
$manager = (int) ($userIds[1] ?? $owner);
$director = (int) ($userIds[2] ?? $manager);

$findId = static function (string $table, string $field, string $value) use ($pdo): int {
    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE {$field} = ? ORDER BY id ASC LIMIT 1");
    $stmt->execute([$value]);
    return (int) $stmt->fetchColumn();
};

$pdo->beginTransaction();
try {
    $gerenciaId = $findId('mod_energia_gerencias', 'nombre', 'Demo · Operaciones Energía');
    if ($gerenciaId <= 0) {
        $stmt = $pdo->prepare('INSERT INTO mod_energia_gerencias (nombre, descripcion, director_user_id, manager_user_id, tipo_pago, modo_comision, contratos_min, activa) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
        $stmt->execute(['Demo · Operaciones Energía', 'Datos de prueba para recorrer contratos, comisiones y equipos.', $director, $manager, 'mixto', 'por_objetivo', 8]);
        $gerenciaId = (int) $pdo->lastInsertId();
    }
    foreach ([$owner => 'miembro', $manager => 'gerente', $director => 'lider'] as $userId => $role) {
        $member = $pdo->prepare('SELECT id FROM mod_energia_gerencia_miembros WHERE gerencia_id = ? AND user_id = ? LIMIT 1');
        $member->execute([$gerenciaId, $userId]);
        if (!$member->fetchColumn()) {
            $pdo->prepare('INSERT INTO mod_energia_gerencia_miembros (gerencia_id, user_id, rol) VALUES (?, ?, ?)')->execute([$gerenciaId, $userId, $role]);
        }
    }

    $carrierSeed = [
        ['Demo · Luz Atlántica', 'electricidad', 120, '430000', '700000', '640000', '642000'],
        ['Demo · Gas Peninsular', 'gas', 90, '431000', '701000', '641000', '643000'],
    ];
    $carrierIds = [];
    foreach ($carrierSeed as [$name, $service, $retro, $income, $company, $management, $sales]) {
        $id = $findId('mod_energia_comercializadoras', 'nombre', $name);
        if ($id <= 0) {
            $stmt = $pdo->prepare('INSERT INTO mod_energia_comercializadoras (nombre, servicio, comision_base, cuenta_ingreso, cuenta_empresa, cuenta_gerencia, cuenta_comercial, modo_retro_comision, retro_comision_dias, docs_obligatorios, activa) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
            $stmt->execute([$name, $service, $service === 'electricidad' ? 105 : 80, $income, $company, $management, $sales, 'dias', $retro, '["DNI","Factura","Mandato"]']);
            $id = (int) $pdo->lastInsertId();
        }
        $carrierIds[$service] = $id;
        $link = $pdo->prepare('SELECT id FROM mod_energia_gerencia_comercializadoras WHERE gerencia_id = ? AND comercializadora_id = ? LIMIT 1');
        $link->execute([$gerenciaId, $id]);
        if (!$link->fetchColumn()) {
            $pdo->prepare('INSERT INTO mod_energia_gerencia_comercializadoras (gerencia_id, comercializadora_id) VALUES (?, ?)')->execute([$gerenciaId, $id]);
        }
    }

    $tariffSeed = [
        ['Demo · Hogar 2.0TD', 'electricidad', '2.0TD', 2, 0.121000, 0.095000],
        ['Demo · Negocio 3.0TD', 'electricidad', '3.0TD', 3, 0.139000, 0.102000],
        ['Demo · Gas RL.1', 'gas', 'RL1', 1, 0.000000, 0.071000],
    ];
    $tariffIds = [];
    foreach ($tariffSeed as [$name, $service, $code, $periods, $power, $energy]) {
        $carrierId = $carrierIds[$service];
        $stmt = $pdo->prepare('SELECT id FROM mod_energia_tarifas WHERE comercializadora_id = ? AND nombre = ? LIMIT 1');
        $stmt->execute([$carrierId, $name]);
        $id = (int) $stmt->fetchColumn();
        if ($id <= 0) {
            $insert = $pdo->prepare('INSERT INTO mod_energia_tarifas (comercializadora_id, nombre, tipo_suministro, codigo_tarifa, num_periodos, pp1, pe1, precios_json, condiciones_json, tipo_cliente, renovacion_automatica, permanencia_meses, activa, vigente_desde, descripcion) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 12, 1, CURDATE(), ?)');
            $insert->execute([$carrierId, $name, $service, $code, $periods, $power, $energy, json_encode(['pp1' => $power, 'pe1' => $energy]), json_encode(['permanencia' => true, 'renovacion_automatica' => true]), 'ambos', 'Tarifa demo para validar el flujo de selección y comisiones.']);
            $id = (int) $pdo->lastInsertId();
        }
        $tariffIds[$code] = $id;
    }

    $clients = [
        ['Lucía Navarro Demo', 'LUCIA NAVARRO', 'DMD000001A', 'lucia.navarro.demo@example.test', 'Calle San Jacinto 22', '41010', 'Sevilla', 'Sevilla', 37.3826, -6.0045],
        ['Mateo Ruiz Demo', 'MATEO RUIZ', 'DMD000002B', 'mateo.ruiz.demo@example.test', 'Avenida de la Constitución 8', '41004', 'Sevilla', 'Sevilla', 37.3862, -5.9927],
        ['Inés Campos Demo', 'INES CAMPOS', 'DMD000003C', 'ines.campos.demo@example.test', 'Calle Feria 31', '41003', 'Sevilla', 'Sevilla', 37.3992, -5.9913],
        ['Taller Norte Demo SL', 'TALLER NORTE DEMO SL', 'B00000004', 'taller.norte.demo@example.test', 'Calle Industria 14', '28005', 'Madrid', 'Madrid', 40.4065, -3.7057],
        ['Sara Martín Demo', 'SARA MARTIN', 'DMD000005E', 'sara.martin.demo@example.test', 'Calle Reyes Católicos 11', '18001', 'Granada', 'Granada', 37.1761, -3.5995],
        ['Diego León Demo', 'DIEGO LEON', 'DMD000006F', 'diego.leon.demo@example.test', 'Calle Colón 18', '46004', 'Valencia', 'Valencia', 39.4699, -0.3763],
        ['Elena Prieto Demo', 'ELENA PRIETO', 'DMD000007G', 'elena.prieto.demo@example.test', 'Calle Larios 6', '29005', 'Málaga', 'Málaga', 36.7213, -4.4214],
        ['Comercial Río Demo SL', 'COMERCIAL RIO DEMO SL', 'B00000008', 'rio.demo@example.test', 'Paseo de la Ribera 4', '14002', 'Córdoba', 'Córdoba', 37.8847, -4.7792],
    ];
    $clientIds = [];
    foreach ($clients as [$name, $display, $doc, $email, $address, $zip, $city, $province, $lat, $lon]) {
        $stmt = $pdo->prepare('SELECT id FROM clients WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $clientId = (int) $stmt->fetchColumn();
        if ($clientId <= 0) {
            $insert = $pdo->prepare('INSERT INTO clients (name, client_type, lifecycle_stage, dni, address, zip_code, city, province, country, latitude, longitude, phone, email, lead_source) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insert->execute([$name, str_contains($name, 'SL') ? 'empresa' : 'persona', 'cliente', $doc, $address, $zip, $city, $province, 'España', $lat, $lon, '600000000', $email, 'Demo Energía']);
            $clientId = (int) $pdo->lastInsertId();
        }
        $clientIds[] = $clientId;
    }

    $today = new DateTimeImmutable('today');
    $contracts = [
        ['001', 0, 'electricidad', 'activo', '2.0TD', 'ES002100000000000001', '4.600', 'A4', '+14 days', null, 0],
        ['002', 1, 'electricidad', 'en_tramite', '3.0TD', 'ES002100000000000002', '15.000', 'A4', '+40 days', null, 0],
        ['003', 2, 'electricidad', 'incidencia', '2.0TD', 'ES002100000000000003', '5.750', 'A4', '+25 days', 'Validar CUPS con comercializadora', 0],
        ['004', 3, 'gas', 'pendiente_documentacion', 'RL1', 'ES002100000000000004', '', 'D3', '+70 days', 'Falta mandato SEPA firmado', 0],
        ['005', 4, 'electricidad', 'scoring', '2.0TD', 'ES002100000000000005', '3.450', 'B3', '+55 days', 'Pendiente de scoring documental', 0],
        ['006', 5, 'mixto', 'en_tramite', '2.0TD', 'ES002100000000000006', '6.900', 'B3', '+30 days', null, 0],
        ['007', 6, 'electricidad', 'activo', '2.0TD', 'ES002100000000000007', '4.600', 'A3', '-7 days', null, 0],
        ['008', 7, 'electricidad', 'pendiente_comprobacion', '3.0TD', 'ES002100000000000008', '12.100', 'B4', '+90 days', 'Comprobación de titular pendiente', 1],
    ];
    $contractIds = [];
    foreach ($contracts as [$suffix, $clientIndex, $service, $status, $tariffCode, $cups, $power, $zone, $expiry, $incident, $blocked]) {
        $ref = 'ENE-DEMO-2026-' . $suffix;
        $id = $findId('mod_energia_contratos', 'contrato_ref', $ref);
        if ($id <= 0) {
            $client = $clients[$clientIndex];
            $isGas = $service === 'gas';
            $isMixed = $service === 'mixto';
            $tariffId = $tariffIds[$tariffCode];
            $carrierId = $isGas ? $carrierIds['gas'] : $carrierIds['electricidad'];
            $data = [
                'cte_zona' => $zone, 'cte_db_he' => 'CTE DB-HE', 'dir_suministro_1' => $client[4], 'cp' => $client[5], 'ciudad' => $client[6], 'provincia' => $client[7], 'supply_latitude' => (string) $client[8], 'supply_longitude' => (string) $client[9], 'supply_address_verified' => '1', 'iban_contrato' => 'ES9121000418450200051332', 'mantenimiento' => 'si', 'retrocomision' => '120', 'fecha_vencimiento_comercial' => $today->modify($expiry)->format('Y-m-d'),
            ];
            $insert = $pdo->prepare('INSERT INTO mod_energia_contratos (contrato_ref, client_id, comercializadora_id, comercializadora_gas_id, gerencia_id, owner_user_id, servicio, estado, cliente_nombre, cliente_doc, cups, cups_gas, potencia, tarifa, tarifa_gas, tarifa_id, tarifa_gas_id, tipo_suministro, tipo_suministro_gas, retrocomision_dias, datos_json, comision_estimada, bonus_estimado, fecha_alta, fecha_activacion, bloqueado, bloqueado_motivo, fecha_ultimo_cambio) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
            $insert->execute([$ref, $clientIds[$clientIndex], $carrierId, $isMixed ? $carrierIds['gas'] : null, $gerenciaId, $owner, $service, $status, $client[0], $client[2], $cups, $isMixed ? 'ES002100000000100006' : null, $power ?: null, $tariffCode, $isMixed ? 'RL1' : null, $tariffId, $isMixed ? $tariffIds['RL1'] : null, $tariffCode, $isMixed ? 'RL1' : null, 120, json_encode($data, JSON_UNESCAPED_UNICODE), $isGas ? 80 : 105, 10, $today->modify('-12 days')->format('Y-m-d'), $status === 'activo' ? $today->modify('-8 days')->format('Y-m-d') : null, $blocked, $blocked ? 'Demo: posible duplicidad de documentación.' : null]);
            $id = (int) $pdo->lastInsertId();
        }
        $contractIds[$suffix] = $id;
        $event = $pdo->prepare('SELECT id FROM mod_energia_eventos WHERE contrato_id = ? AND tipo = ? AND detalle = ? LIMIT 1');
        $event->execute([$id, 'contrato_registrado', 'Alta de datos demo para pruebas de navegación.']);
        if (!$event->fetchColumn()) {
            $pdo->prepare('INSERT INTO mod_energia_eventos (contrato_id, tipo, detalle, actor_user_id) VALUES (?, ?, ?, ?)')->execute([$id, 'contrato_registrado', 'Alta de datos demo para pruebas de navegación.', $owner]);
        }
        if ($incident !== null) {
            $exists = $pdo->prepare('SELECT id FROM mod_energia_incidencias WHERE contrato_id = ? AND motivo = ? LIMIT 1');
            $exists->execute([$id, $incident]);
            if (!$exists->fetchColumn()) {
                $pdo->prepare('INSERT INTO mod_energia_incidencias (contrato_id, motivo, prioridad, estado, notas, opened_by_user_id) VALUES (?, ?, ?, ?, ?, ?)')->execute([$id, $incident, 'media', 'abierta', 'Registro de demostración para probar la cola operativa.', $owner]);
            }
        }
    }

    $unlockExists = $pdo->prepare('SELECT id FROM mod_energia_desbloqueos WHERE contrato_id = ? LIMIT 1');
    $unlockExists->execute([$contractIds['008']]);
    if (!$unlockExists->fetchColumn()) {
        $pdo->prepare('INSERT INTO mod_energia_desbloqueos (contrato_id, contrato_duplicado_id, criterio, valor_detectado, estado, notas_solicitud, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([$contractIds['008'], $contractIds['003'], 'CUPS', 'ES002100000000000008', 'pendiente', 'Solicitud demo de revisión preventiva.', $owner]);
    }
    foreach ([['Demo prioritario', '#f59e0b'], ['Renovación', '#3b82f6']] as [$name, $color]) {
        if ($findId('mod_energia_etiquetas', 'nombre', $name) <= 0) {
            $pdo->prepare('INSERT INTO mod_energia_etiquetas (nombre, color, activa) VALUES (?, ?, 1)')->execute([$name, $color]);
        }
    }
    $labelId = $findId('mod_energia_etiquetas', 'nombre', 'Demo prioritario');
    if ($labelId > 0) {
        $link = $pdo->prepare('SELECT 1 FROM mod_energia_contrato_etiquetas WHERE contrato_id = ? AND etiqueta_id = ?');
        $link->execute([$contractIds['003'], $labelId]);
        if (!$link->fetchColumn()) $pdo->prepare('INSERT INTO mod_energia_contrato_etiquetas (contrato_id, etiqueta_id) VALUES (?, ?)')->execute([$contractIds['003'], $labelId]);
    }
    $liquidation = $pdo->prepare('SELECT id FROM mod_energia_liquidaciones WHERE periodo = ? LIMIT 1');
    $period = $today->format('Y-m');
    $liquidation->execute([$period]);
    if (!$liquidation->fetchColumn()) {
        $pdo->prepare('INSERT INTO mod_energia_liquidaciones (periodo, estado, total_bruto, total_empresa, total_gerencias, total_comerciales, created_by) VALUES (?, ?, 735, 294, 147, 294, ?)')->execute([$period, 'borrador', $owner]);
    }
    $pdo->commit();
    echo "Seed demo de Energía aplicado: 8 contratos, 8 clientes demo, 2 comercializadoras y 3 tarifas.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'No se aplicó el seed demo: ' . $e->getMessage() . "\n");
    exit(1);
}
