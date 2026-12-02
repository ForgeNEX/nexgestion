<?php
/**
 * Contrato móvil operativo del taller.
 *
 * La app recibe solo el contexto diario que necesita. La autorización de
 * módulo, operación y grupo ya se ha comprobado en StaffModulesResource;
 * este adaptador vuelve a validar estado, pertenencia y transiciones.
 */

require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/almacen.php';
require_once __DIR__ . '/../actions/_notify.php';

return static function (array $context): array {
    /** @var PDO $pdo */
    $pdo = $context['pdo'];
    $session = is_array($context['session'] ?? null) ? $context['session'] : [];
    $payload = is_array($context['payload'] ?? null) ? $context['payload'] : [];
    $operation = (string) ($context['operation'] ?? '');
    $userId = (int) ($session['user_id'] ?? $session['id'] ?? 0);
    if ($userId <= 0) {
        return ['_error' => 'La sesión staff no es válida.', '_status' => 401];
    }

    gt_workshop_ensure_operational_schema($pdo);

    $activeStatuses = [
        'recibido',
        'diagnostico',
        'esperando_aprobacion',
        'esperando_piezas',
        'reparando',
        'control_calidad',
        'listo_entrega',
    ];
    $allStatuses = [...$activeStatuses, 'entregado'];
    $readId = static function (array $source): int {
        return max(0, (int) ($source['id'] ?? $source['work_order_id'] ?? 0));
    };
    $mobileError = static function (string $message, int $status = 422): array {
        return ['_error' => $message, '_status' => $status];
    };
    $normalizeDate = static function (mixed $value): ?string {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        $raw = str_replace('T', ' ', $raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw)) {
            $raw .= ':00';
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || (is_array($errors) && ((int) ($errors['warning_count'] ?? 0) > 0 || (int) ($errors['error_count'] ?? 0) > 0))) {
            return null;
        }
        return $date->format('Y-m-d H:i:s');
    };
    // Permisos por rol del taller (si está la capa y el administrador los activó):
    // un mecánico solo ve y toca sus órdenes en la app.
    $gtpUsuario = null;
    $gtpHook = __DIR__ . '/../lib/permisos.php';
    if (is_file($gtpHook)) {
        require_once $gtpHook;
        $gtpGrupo = $session['group_id'] ?? null;
        if ($gtpGrupo === null) {
            try {
                $gtpG = $pdo->prepare('SELECT group_id FROM users WHERE id = ?');
                $gtpG->execute([$userId]);
                $gtpGrupo = $gtpG->fetchColumn();
            } catch (Throwable $e) {
                $gtpGrupo = null;
            }
        }
        $gtpUsuario = ['id' => $userId, 'group_id' => $gtpGrupo !== null && $gtpGrupo !== false ? (int) $gtpGrupo : null, 'raw' => is_array($session) ? $session : []];
    }
    // Funciones de la app (gtm_movil.<función>, las mismas que la app web del taller):
    // cada operación que modifica comprueba la suya con el usuario de la sesión.
    $gtmLib = __DIR__ . '/../lib/movil.php';
    $gtmCapacidad = [
        'scan' => 'escanear',
        'update_status' => 'fase',
        'update_planning' => 'fase',
        'add_note' => 'notas',
        'update_part_supply' => 'piezas_montar',
    ];
    if (isset($gtmCapacidad[$operation]) && is_file($gtmLib)) {
        require_once $gtmLib;
        $gtmUsuarioApp = $gtpUsuario ?? ['id' => $userId, 'group_id' => isset($session['group_id']) ? (int) $session['group_id'] : null, 'raw' => $session];
        if (!gtm_puede($pdo, $gtmCapacidad[$operation], $gtmUsuarioApp)) {
            return $mobileError((string) gtm_sin_permiso($gtmCapacidad[$operation])['error'], 403);
        }
    }
    // La lógica compartida con la web (lib/movil.php, flujo) resuelve el usuario desde
    // el contexto global: durante la llamada se pone el de la sesión de la app.
    $comoUsuarioApp = static function (callable $fn) use ($userId, $gtpUsuario, $session) {
        $antes = [
            'current_user' => array_key_exists('current_user', $GLOBALS) ? $GLOBALS['current_user'] : null,
            'current_user_id' => array_key_exists('current_user_id', $GLOBALS) ? $GLOBALS['current_user_id'] : null,
        ];
        $grupo = $gtpUsuario['group_id'] ?? (isset($session['group_id']) ? (int) $session['group_id'] : null);
        $GLOBALS['current_user'] = ['id' => $userId, 'group_id' => $grupo] + (is_array($antes['current_user']) && (int) ($antes['current_user']['id'] ?? 0) === $userId ? $antes['current_user'] : []);
        $GLOBALS['current_user_id'] = $userId;
        try {
            return $fn();
        } finally {
            foreach ($antes as $k => $v) {
                if ($v === null) {
                    unset($GLOBALS[$k]);
                } else {
                    $GLOBALS[$k] = $v;
                }
            }
        }
    };
    $loadOrder = static function (int $orderId) use ($pdo, $gtpUsuario): ?array {
        if ($gtpUsuario !== null && function_exists('gt_perm_puede_orden') && !gt_perm_puede_orden($pdo, $orderId, $gtpUsuario)) {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT o.*, c.name AS client_name, v.plate, v.brand, v.model, v.model_year, v.mileage,
                    u.name AS assigned_user_name,
                    COALESCE((SELECT MAX(se.event_at) FROM mod_gt_work_order_events se
                              WHERE se.work_order_id = o.id AND se.event_type = \'status\'), o.opened_at, o.created_at) AS status_since
             FROM mod_gt_work_orders o
             INNER JOIN clients c ON c.id = o.client_id
             INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
             LEFT JOIN users u ON u.id = o.assigned_user_id
             WHERE o.id = ? LIMIT 1'
        );
        $stmt->execute([$orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    };
    $settings = gt_settings_get($pdo);
    $orderSummary = static function (array $row) use ($settings): array {
        $status = (string) ($row['status'] ?? '');
        $priority = (string) ($row['priority'] ?? 'media');
        return [
            'id' => (int) ($row['id'] ?? 0),
            'public_code' => (string) ($row['public_code'] ?? ''),
            'status' => $status,
            'status_label' => gt_status_label($settings, $status),
            'order_type' => (string) ($row['order_type'] ?? 'reparacion'),
            'priority' => $priority,
            'priority_label' => gt_priority_label($priority),
            'client_id' => (int) ($row['client_id'] ?? 0),
            'client_name' => (string) ($row['client_name'] ?? ''),
            'vehicle_id' => (int) ($row['vehicle_id'] ?? 0),
            'plate' => (string) ($row['plate'] ?? ''),
            'vehicle_label' => trim((string) ($row['brand'] ?? '') . ' ' . (string) ($row['model'] ?? '')),
            'assigned_user_id' => (int) ($row['assigned_user_id'] ?? 0),
            'assigned_user_name' => (string) ($row['assigned_user_name'] ?? ''),
            'promised_delivery_at' => $row['promised_delivery_at'] ?? null,
            'payment_status' => (string) ($row['payment_status'] ?? 'pending'),
            'paid_amount' => (float) ($row['paid_amount'] ?? 0),
            'pending_parts_count' => (int) ($row['pending_parts_count'] ?? 0),
            'status_since' => $row['status_since'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    };

    if ($operation === 'dashboard' || $operation === 'orders') {
        $scope = trim((string) ($_GET['scope'] ?? $payload['scope'] ?? 'active'));
        $query = trim((string) ($_GET['q'] ?? $payload['q'] ?? ''));
        $status = trim((string) ($_GET['status'] ?? $payload['status'] ?? ''));
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? $payload['limit'] ?? 50)));
        $where = ["o.status <> 'entregado'"];
        $params = [];
        if ($gtpUsuario !== null && function_exists('gt_perm_filtro_asignadas')) {
            [$gtpSql, $gtpParams] = gt_perm_filtro_asignadas($pdo, 'o', $gtpUsuario);
            if ($gtpSql !== '') {
                $where[] = $gtpSql;
                $params += $gtpParams;
            }
        }
        if (in_array($status, $activeStatuses, true)) {
            $where[] = 'o.status = :status';
            $params[':status'] = $status;
        } elseif ($scope === 'waiting_parts') {
            $where[] = "o.status = 'esperando_piezas'";
        } elseif ($scope === 'ready_delivery') {
            $where[] = "o.status = 'listo_entrega'";
        } elseif ($scope === 'due_today') {
            $where[] = "DATE(o.promised_delivery_at) = CURRENT_DATE";
        } elseif ($scope === 'unassigned') {
            $where[] = '(o.assigned_user_id IS NULL OR o.assigned_user_id = 0)';
        } elseif ($scope === 'overdue') {
            $where[] = 'o.promised_delivery_at IS NOT NULL AND o.promised_delivery_at < CURRENT_TIMESTAMP';
        }
        if ($query !== '') {
            $where[] = '(v.plate LIKE :query_1 OR c.name LIKE :query_2 OR o.public_code LIKE :query_3 OR o.breakdown_reason LIKE :query_4)';
            foreach ([1, 2, 3, 4] as $qi) {
                $params[':query_' . $qi] = '%' . mb_substr($query, 0, 80, 'UTF-8') . '%';
            }
        }
        $sql = 'SELECT o.id, o.public_code, o.status, o.order_type, o.priority, o.client_id,
                       o.vehicle_id, o.assigned_user_id, o.promised_delivery_at, o.payment_status,
                       o.paid_amount, o.updated_at, c.name AS client_name, v.plate, v.brand, v.model,
                       u.name AS assigned_user_name,
                       COALESCE((SELECT COUNT(*) FROM mod_gt_parts_used pu
                                 WHERE pu.work_order_id = o.id
                                   AND COALESCE(pu.supply_status, \'stock\') IN (\'to_order\', \'ordered\')), 0) AS pending_parts_count,
                       COALESCE((SELECT MAX(se.event_at) FROM mod_gt_work_order_events se
                                 WHERE se.work_order_id = o.id AND se.event_type = \'status\'), o.opened_at, o.created_at) AS status_since
                FROM mod_gt_work_orders o
                INNER JOIN clients c ON c.id = o.client_id
                INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
                LEFT JOIN users u ON u.id = o.assigned_user_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY CASE WHEN o.promised_delivery_at IS NOT NULL AND o.promised_delivery_at < CURRENT_TIMESTAMP THEN 0 ELSE 1 END,
                         CASE o.priority WHEN \'urgente\' THEN 0 WHEN \'alta\' THEN 1 ELSE 2 END,
                         o.updated_at DESC
                LIMIT :limit';
        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $items = array_map($orderSummary, $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        if ($operation === 'orders') {
            return ['items' => $items, 'scope' => $scope, 'count' => count($items)];
        }
        return [
            'items' => $items,
            'scope' => $scope,
            'count' => count($items),
            'counters' => [
                'active' => (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status <> 'entregado'")->fetchColumn(),
                'waiting_parts' => (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'esperando_piezas'")->fetchColumn(),
                'ready_delivery' => (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status = 'listo_entrega'")->fetchColumn(),
                'due_today' => (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status <> 'entregado' AND DATE(promised_delivery_at) = CURRENT_DATE")->fetchColumn(),
                'unassigned' => (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status <> 'entregado' AND (assigned_user_id IS NULL OR assigned_user_id = 0)")->fetchColumn(),
                'overdue' => (int) $pdo->query("SELECT COUNT(*) FROM mod_gt_work_orders WHERE status <> 'entregado' AND promised_delivery_at IS NOT NULL AND promised_delivery_at < CURRENT_TIMESTAMP")->fetchColumn(),
            ],
        ];
    }

    if ($operation === 'reception_options') {
        $query = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80, 'UTF-8');
        $like = '%' . $query . '%';
        $clientStmt = $pdo->prepare('SELECT id, name, email FROM clients WHERE name LIKE :query_a OR email LIKE :query_b ORDER BY name ASC LIMIT 200');
        $clientStmt->execute([':query_a' => $like, ':query_b' => $like]);
        $vehicleStmt = $pdo->query('SELECT v.id, v.client_id, v.plate, v.brand, v.model FROM mod_gt_vehicles v ORDER BY v.plate ASC LIMIT 500');
        return [
            'clients' => $clientStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'vehicles' => $vehicleStmt ? ($vehicleStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [],
            'priorities' => array_map(
                static fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
                array_keys(gt_priority_options()),
                array_values(gt_priority_options())
            ),
            'order_types' => array_map(
                static fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
                array_keys(gt_order_type_options()),
                array_values(gt_order_type_options())
            ),
        ];
    }

    if ($operation === 'create_reception') {
        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $vehicleId = max(0, (int) ($payload['vehicle_id'] ?? 0));
        $plate = strtoupper(trim((string) ($payload['plate'] ?? '')));
        $brand = trim((string) ($payload['brand'] ?? ''));
        $model = trim((string) ($payload['model'] ?? ''));
        $mileage = max(0, (int) ($payload['mileage'] ?? 0));
        $reason = trim((string) ($payload['breakdown_reason'] ?? ''));
        $securityLastname = trim((string) ($payload['security_lastname'] ?? ''));
        $priority = strtolower(trim((string) ($payload['priority'] ?? 'media')));
        $orderType = strtolower(trim((string) ($payload['order_type'] ?? 'reparacion')));
        $delivery = $normalizeDate($payload['promised_delivery_at'] ?? null);
        if ($clientId <= 0 || $reason === '' || $securityLastname === '' || !array_key_exists($priority, gt_priority_options()) || !array_key_exists($orderType, gt_order_type_options())) {
            return $mobileError('Cliente, apellido de verificación, motivo, prioridad y tipo de orden son obligatorios.');
        }
        if (($payload['promised_delivery_at'] ?? '') !== '' && $delivery === null) {
            return $mobileError('La fecha de entrega prometida no es válida.');
        }
        $clientStmt = $pdo->prepare('SELECT id FROM clients WHERE id = ? LIMIT 1');
        $clientStmt->execute([$clientId]);
        if (!$clientStmt->fetchColumn()) {
            return $mobileError('El cliente seleccionado no existe.');
        }
        // Fotos del vehículo (opcionales): se validan TODAS antes de crear nada, como en la recepción web.
        require_once __DIR__ . '/../lib/recepcion_fotos.php';
        $fotosApp = gt_recepcion_fotos_app($payload);
        $fotosRecepcion = gt_recepcion_fotos_validar($fotosApp);
        if (empty($fotosRecepcion['ok'])) {
            gt_recepcion_fotos_limpiar($fotosApp);
            return $mobileError((string) ($fotosRecepcion['error'] ?? 'Alguna foto no es válida.'));
        }
        if ($vehicleId > 0) {
            $vehicleStmt = $pdo->prepare('SELECT id, client_id FROM mod_gt_vehicles WHERE id = ? LIMIT 1');
            $vehicleStmt->execute([$vehicleId]);
            $vehicle = $vehicleStmt->fetch(PDO::FETCH_ASSOC);
            if (!$vehicle || (int) ($vehicle['client_id'] ?? 0) !== $clientId) {
                return $mobileError('El vehículo no pertenece al cliente seleccionado.');
            }
        } else {
            if ($plate === '') {
                return $mobileError('La matrícula es obligatoria para un vehículo nuevo.');
            }
            $vehicleStmt = $pdo->prepare('SELECT id, client_id FROM mod_gt_vehicles WHERE plate = ? LIMIT 1');
            $vehicleStmt->execute([$plate]);
            $vehicle = $vehicleStmt->fetch(PDO::FETCH_ASSOC);
            if ($vehicle) {
                if ((int) ($vehicle['client_id'] ?? 0) !== $clientId) {
                    return $mobileError('La matrícula ya pertenece a otro cliente.');
                }
                $vehicleId = (int) $vehicle['id'];
            } else {
                $insertVehicle = $pdo->prepare('INSERT INTO mod_gt_vehicles (client_id, plate, brand, model, mileage) VALUES (?, ?, ?, ?, ?)');
                $insertVehicle->execute([$clientId, $plate, $brand !== '' ? $brand : null, $model !== '' ? $model : null, $mileage > 0 ? $mileage : null]);
                $vehicleId = (int) $pdo->lastInsertId();
            }
        }
        $publicCode = 'TRK' . strtoupper(bin2hex(random_bytes(4)));
        $insertOrder = $pdo->prepare('INSERT INTO mod_gt_work_orders (client_id, vehicle_id, public_code, security_lastname, status, order_type, priority, breakdown_reason, promised_delivery_at, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $insertOrder->execute([$clientId, $vehicleId, $publicCode, mb_strtolower($securityLastname, 'UTF-8'), 'recibido', $orderType, $priority, $reason, $delivery, $userId]);
        $orderId = (int) $pdo->lastInsertId();
        $event = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'status', 'Vehículo recibido en taller', ?, 1, ?)");
        $event->execute([$orderId, $reason, $userId]);
        try {
            gt_notify_for_order($pdo, $orderId, 'order_created');
        } catch (Throwable $notifyError) {
            error_log('staff_mobile reception notify gestion_taller: ' . $notifyError->getMessage());
        }
        $fotosGuardadas = gt_recepcion_fotos_guardar($pdo, $orderId, $fotosRecepcion['fotos'] ?? [], $userId);
        gt_recepcion_fotos_limpiar($fotosApp);
        $created = $loadOrder($orderId);
        $mensaje = 'Recepción creada.';
        if ($fotosGuardadas['guardadas'] > 0) {
            $mensaje .= ' Fotos guardadas: ' . $fotosGuardadas['guardadas'] . '.';
        }
        if ($fotosGuardadas['error'] !== '') {
            $mensaje .= ' Alguna foto no se pudo guardar: ' . $fotosGuardadas['error'];
        }
        return [
            'order' => is_array($created) ? $orderSummary($created) : ['id' => $orderId, 'public_code' => $publicCode],
            'photos_saved' => $fotosGuardadas['guardadas'],
            'message' => $mensaje,
        ];
    }

    if ($operation === 'reception_photos') {
        // Añadir fotos de recepción a una orden ya creada (la app puede subirlas aparte).
        require_once __DIR__ . '/../lib/recepcion_fotos.php';
        $photoOrderId = $readId($payload);
        $photoOrder = $photoOrderId > 0 ? $loadOrder($photoOrderId) : null;
        if (!$photoOrder) {
            return $mobileError('La orden no existe.', 404);
        }
        if ((string) ($photoOrder['status'] ?? '') === 'entregado') {
            return $mobileError('La orden ya está entregada.', 409);
        }
        $fotosApp = gt_recepcion_fotos_app($payload);
        if ($fotosApp === []) {
            return $mobileError('No se ha recibido ninguna foto.');
        }
        $fotosRecepcion = gt_recepcion_fotos_validar($fotosApp);
        if (empty($fotosRecepcion['ok'])) {
            gt_recepcion_fotos_limpiar($fotosApp);
            return $mobileError((string) ($fotosRecepcion['error'] ?? 'Alguna foto no es válida.'));
        }
        $fotosGuardadas = gt_recepcion_fotos_guardar($pdo, $photoOrderId, $fotosRecepcion['fotos'] ?? [], $userId);
        gt_recepcion_fotos_limpiar($fotosApp);
        if ($fotosGuardadas['guardadas'] === 0) {
            return $mobileError($fotosGuardadas['error'] !== '' ? $fotosGuardadas['error'] : 'No se pudo guardar ninguna foto.', 500);
        }
        return [
            'order' => $orderSummary($photoOrder),
            'photos_saved' => $fotosGuardadas['guardadas'],
            'message' => 'Fotos guardadas: ' . $fotosGuardadas['guardadas'] . '.' . ($fotosGuardadas['error'] !== '' ? ' Alguna no se pudo guardar: ' . $fotosGuardadas['error'] : ''),
        ];
    }

    if ($operation === 'scan') {
        // Etiqueta QR del vehículo (código, enlace del QR, nº de orden o matrícula) → orden.
        require_once __DIR__ . '/../lib/movil.php';
        $scanId = gtm_buscar($pdo, (string) ($_GET['code'] ?? $payload['code'] ?? ''));
        $scanned = $scanId > 0 ? $loadOrder($scanId) : null;
        if (!$scanned) {
            return $mobileError('No hay ninguna orden con ese código.', 404);
        }
        gtm_registrar($pdo, $scanId, $userId, 'escaneo', 'Escaneó el vehículo', 'App del core', 'escaneo');
        $scanCode = gtm_codigo_orden($pdo, $scanId);
        return ['order' => $orderSummary($scanned) + ['label_code' => $scanCode, 'mobile_url' => gtm_url_movil($pdo, $scanCode)]];
    }

    if ($operation === 'order') {
        $order = $loadOrder($readId($_GET + $payload));
        if (!$order) {
            return $mobileError('No se encontró la orden.', 404);
        }
        $orderId = (int) $order['id'];
        $settings = gt_settings_get($pdo);
        $pendingPartsStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_gt_parts_used WHERE work_order_id = ? AND COALESCE(supply_status, 'stock') IN ('to_order', 'ordered')");
        $pendingPartsStmt->execute([$orderId]);
        $order['pending_parts_count'] = (int) $pendingPartsStmt->fetchColumn();
        $eventsStmt = $pdo->prepare('SELECT id, event_type, title, description, is_public, event_at FROM mod_gt_work_order_events WHERE work_order_id = ? ORDER BY event_at DESC, id DESC LIMIT 50');
        $eventsStmt->execute([$orderId]);
        $partsStmt = $pdo->prepare('SELECT id, part_name, quantity, unit_price, supply_status, expected_at, supplier_name, supply_notes, is_public FROM mod_gt_parts_used WHERE work_order_id = ? ORDER BY created_at DESC, id DESC');
        $partsStmt->execute([$orderId]);
        $laborStmt = $pdo->prepare('SELECT id, concept, minutes, hourly_rate, is_public FROM mod_gt_labor_entries WHERE work_order_id = ? ORDER BY created_at DESC, id DESC');
        $laborStmt->execute([$orderId]);
        $estimateStmt = $pdo->prepare('SELECT id, status, notes, total_parts, total_labor, total_tax, total_amount, approved_at, updated_at FROM mod_gt_estimates WHERE work_order_id = ? LIMIT 1');
        $estimateStmt->execute([$orderId]);
        $labelCode = '';
        $mobileUrl = '';
        try {
            require_once __DIR__ . '/../lib/movil.php';
            $labelCode = gtm_codigo_orden($pdo, $orderId);
            $mobileUrl = gtm_url_movil($pdo, $labelCode);
        } catch (Throwable $labelError) {
            error_log('staff_mobile label gestion_taller: ' . $labelError->getMessage());
        }
        return [
            'order' => $orderSummary($order) + [
                'label_code' => $labelCode,
                'mobile_url' => $mobileUrl,
                'breakdown_reason' => (string) ($order['breakdown_reason'] ?? ''),
                'general_notes' => (string) ($order['general_notes'] ?? ''),
                'intake_fuel_level' => $order['intake_fuel_level'] ?? null,
                'intake_key_count' => $order['intake_key_count'] ?? null,
                'intake_warning_lights' => (string) ($order['intake_warning_lights'] ?? ''),
                'intake_visible_damage' => (string) ($order['intake_visible_damage'] ?? ''),
                'intake_accessories' => (string) ($order['intake_accessories'] ?? ''),
                'mileage' => (int) ($order['mileage'] ?? 0),
                'opened_at' => $order['opened_at'] ?? null,
                'closed_at' => $order['closed_at'] ?? null,
            ],
            'events' => $eventsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'parts' => $partsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'labor' => $laborStmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'estimate' => $estimateStmt->fetch(PDO::FETCH_ASSOC) ?: null,
            'assigned_users' => gt_fetch_active_users_basic($pdo, 300),
            'allowed_statuses' => array_map(
                static fn (string $value): array => [
                    'value' => $value,
                    'label' => gt_status_label($settings, $value),
                ],
                $allStatuses
            ),
            'supply_statuses' => array_map(
                static fn (string $value): array => [
                    'value' => $value,
                    'label' => gt_part_supply_status_label($value),
                ],
                array_keys(gt_part_supply_status_options())
            ),
        ];
    }

    if ($operation === 'update_status') {
        $orderId = $readId($payload);
        $status = trim((string) ($payload['status'] ?? ''));
        $expectedStatus = trim((string) ($payload['expected_status'] ?? ''));
        if ($orderId <= 0 || !in_array($status, $allStatuses, true)) {
            return $mobileError('Estado u orden inválidos.');
        }
        $order = $loadOrder($orderId);
        if (!$order) {
            return $mobileError('No se encontró la orden.', 404);
        }
        $currentStatus = (string) ($order['status'] ?? '');
        if ($currentStatus === 'entregado') {
            return $mobileError('Una orden entregada no admite cambios de estado.', 409);
        }
        if ($expectedStatus !== '' && $expectedStatus !== $currentStatus) {
            return $mobileError('La orden cambió mientras la consultabas. Recarga la ficha.', 409);
        }
        if ($status === $currentStatus) {
            return ['order' => $orderSummary($order), 'message' => 'La orden ya estaba en ese estado.'];
        }
        // Con la capa de flujo (fases), el cambio va SIEMPRE por la misma ruta que la app web
        // (gtm_accion('fase') → gtot_accion('cambiar_fase')): reglas de cada fase, validación,
        // historial y avisos. La fase final (entrega) no se hace desde la app: va en la ficha › Cierre.
        $gtotHook = __DIR__ . '/../lib/orden_flujo.php';
        if (is_file($gtotHook) && is_file(__DIR__ . '/../lib/movil.php')) {
            require_once __DIR__ . '/../lib/movil.php';
            $nota = mb_substr(trim((string) ($payload['note'] ?? $payload['nota'] ?? $payload['reason'] ?? '')), 0, 500, 'UTF-8');
            $gtmR = $comoUsuarioApp(static function () use ($pdo, $orderId, $status, $nota, $userId): array {
                $datos = gtot_cargar($pdo, $orderId);
                if ($datos === null) {
                    return ['ok' => false, 'error' => 'No se encontró la orden.', '_status' => 404];
                }
                $flujo = $datos['flujo'];
                $faseActual = (string) $flujo['fase'];
                $pausada = (int) ($flujo['pausada'] ?? 0) === 1;
                if ($status === 'esperando_piezas' && !gtot_fase_ligada_a($pdo, 'esperando_piezas')) {
                    // Sin fase propia, «esperando piezas» es una pausa con causa pieza (como en la web).
                    if ($pausada) {
                        return ['ok' => true, 'message' => 'La orden ya estaba en pausa.'];
                    }
                    return gtm_accion('pausar', $pdo, ['work_order_id' => $orderId, 'causa' => 'pieza', 'nota' => $nota !== '' ? $nota : 'Esperando piezas (app del taller).'], [], $userId);
                }
                if (!gtot_fase_ligada_a($pdo, $status)) {
                    return ['ok' => false, 'error' => 'Ese estado no corresponde a ninguna fase del flujo del taller. Cámbialo en la ficha completa de la orden.'];
                }
                $destino = gtot_fase_desde_estado($pdo, $status, $faseActual);
                if (gtm_fase_es_final($pdo, $destino)) {
                    return ['ok' => false, 'error' => gtm_msg_entrega()];
                }
                if ($pausada && $destino === $faseActual) {
                    return gtm_accion('reanudar', $pdo, ['work_order_id' => $orderId, 'nota' => $nota], [], $userId);
                }
                return gtm_accion('fase', $pdo, ['work_order_id' => $orderId, 'fase' => $destino, 'nota' => $nota], [], $userId);
            });
            if (empty($gtmR['ok'])) {
                $codigo = (int) ($gtmR['_status'] ?? 0);
                $txt = (string) ($gtmR['error'] ?? 'No se pudo cambiar el estado.');
                if ($codigo === 0) {
                    $codigo = str_contains($txt, 'permiso') ? 403 : (str_contains($txt, 'motivo') ? 422 : 409);
                }
                return $mobileError($txt, $codigo);
            }
            return ['order' => $orderSummary($loadOrder($orderId) ?? $order), 'message' => (string) ($gtmR['message'] ?? 'Estado actualizado.')];
        }
        // Sin capa de flujo: comportamiento de siempre.
        // Reglas del flujo operativo (solo si existe y están activadas para todo el taller).
        $gtotHook = __DIR__ . '/../lib/orden_flujo.php';
        if (is_file($gtotHook)) {
            require_once $gtotHook;
        }
        if (function_exists('gtot_validar_estado_externo')) {
            $gtotCheck = gtot_validar_estado_externo($pdo, $orderId, $status);
            if (!$gtotCheck['ok']) {
                return $mobileError((string) $gtotCheck['error'], 409);
            }
        }
        $settings = gt_settings_get($pdo);
        $label = gt_status_label($settings, $status);
        $closedAt = $status === 'entregado' ? date('Y-m-d H:i:s') : null;
        $update = $pdo->prepare('UPDATE mod_gt_work_orders SET status = ?, closed_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?');
        $update->execute([$status, $closedAt, $orderId, $currentStatus]);
        if ($update->rowCount() < 1) {
            return $mobileError('La orden cambió mientras se actualizaba. Recarga la ficha.', 409);
        }
        $event = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'status', ?, ?, 1, ?)");
        $event->execute([$orderId, 'Estado actualizado', $label, $userId]);
        if (function_exists('gtot_tras_estado_externo')) {
            gtot_tras_estado_externo($pdo, $orderId, (int) $userId);
        }
        try {
            gt_notify_for_order($pdo, $orderId, $status === 'listo_entrega' ? 'vehicle_ready' : 'status_changed', ['status_label' => $label]);
        } catch (Throwable $notifyError) {
            error_log('staff_mobile status notify gestion_taller: ' . $notifyError->getMessage());
        }
        return ['order' => $orderSummary($loadOrder($orderId) ?? $order), 'message' => 'Estado actualizado.'];
    }

    if ($operation === 'update_planning') {
        $orderId = $readId($payload);
        $priority = strtolower(trim((string) ($payload['priority'] ?? 'media')));
        $assignedUserId = max(0, (int) ($payload['assigned_user_id'] ?? 0));
        $delivery = $normalizeDate($payload['promised_delivery_at'] ?? null);
        if ($orderId <= 0 || !array_key_exists($priority, gt_priority_options())) {
            return $mobileError('La planificación enviada no es válida.');
        }
        if (($payload['promised_delivery_at'] ?? '') !== '' && $delivery === null) {
            return $mobileError('La fecha de entrega prometida no es válida.');
        }
        $order = $loadOrder($orderId);
        if (!$order) {
            return $mobileError('No se encontró la orden.', 404);
        }
        if ((string) ($order['status'] ?? '') === 'entregado') {
            return $mobileError('Una orden entregada no admite cambios de planificación.', 409);
        }
        if ($assignedUserId > 0) {
            $userStmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND (status IS NULL OR LOWER(TRIM(status)) <> 'inactivo') LIMIT 1");
            $userStmt->execute([$assignedUserId]);
            if (!$userStmt->fetchColumn()) {
                return $mobileError('El responsable seleccionado no está disponible.');
            }
        }
        $expectedUpdatedAt = trim((string) ($payload['expected_updated_at'] ?? ''));
        if ($expectedUpdatedAt !== '' && $expectedUpdatedAt !== (string) ($order['updated_at'] ?? '')) {
            return $mobileError('La orden cambió mientras la consultabas. Recarga la ficha.', 409);
        }
        $previousAssignedUserId = (int) ($order['assigned_user_id'] ?? 0);
        $previousPriority = (string) ($order['priority'] ?? 'media');
        $previousDelivery = trim((string) ($order['promised_delivery_at'] ?? ''));
        $changes = [];
        if ($previousAssignedUserId !== $assignedUserId) {
            $changes[] = $assignedUserId > 0 ? 'Responsable actualizado' : 'Orden sin responsable';
        }
        if ($previousPriority !== $priority) {
            $changes[] = 'Prioridad: ' . gt_priority_label($priority);
        }
        if ($previousDelivery !== (string) ($delivery ?? '')) {
            $changes[] = $delivery !== null ? 'Entrega: ' . $delivery : 'Entrega sin compromiso';
        }
        if ($changes === []) {
            return ['order' => $orderSummary($order), 'message' => 'La planificación ya estaba actualizada.'];
        }
        $pdo->beginTransaction();
        $update = $pdo->prepare('UPDATE mod_gt_work_orders SET assigned_user_id = ?, promised_delivery_at = ?, priority = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status <> ?');
        $update->execute([$assignedUserId > 0 ? $assignedUserId : null, $delivery, $priority, $orderId, 'entregado']);
        if ($update->rowCount() < 1) {
            $pdo->rollBack();
            return $mobileError('No se pudo actualizar la planificación. Recarga la ficha.', 409);
        }
        $event = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'planning', 'Planificación actualizada', ?, 0, ?)");
        $event->execute([$orderId, implode(' · ', $changes), $userId]);
        $pdo->commit();
        if ($assignedUserId > 0 && $assignedUserId !== $previousAssignedUserId && function_exists('core_notify')) {
            try {
                core_notify(
                    $assignedUserId,
                    'Orden de taller #' . $orderId . ' asignada con prioridad ' . mb_strtolower(gt_priority_label($priority), 'UTF-8') . '.',
                    in_array($priority, ['alta', 'urgente'], true) ? 'warning' : 'info',
                    'router.php?view=gtot_orden&id=' . $orderId,
                    [
                        'module' => 'gestion_taller',
                        'entity_type' => 'work_order',
                        'entity_id' => $orderId,
                        'priority' => $priority,
                    ]
                );
            } catch (Throwable $notifyError) {
                error_log('staff_mobile planning notify gestion_taller: ' . $notifyError->getMessage());
            }
        }
        return ['order' => $orderSummary($loadOrder($orderId) ?? $order), 'message' => 'Planificación actualizada.'];
    }

    if ($operation === 'add_note') {
        $orderId = $readId($payload);
        $title = trim((string) ($payload['title'] ?? ''));
        $description = trim((string) ($payload['description'] ?? ''));
        $isPublic = !empty($payload['is_public']) ? 1 : 0;
        if ($orderId <= 0 || $title === '') {
            return $mobileError('Título y orden son obligatorios.');
        }
        $order = $loadOrder($orderId);
        if (!$order) {
            return $mobileError('No se encontró la orden.', 404);
        }
        $event = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'note', ?, ?, ?, ?)");
        $event->execute([$orderId, mb_substr($title, 0, 180, 'UTF-8'), mb_substr($description, 0, 4000, 'UTF-8') ?: null, $isPublic, $userId]);
        return ['message' => 'Nota añadida.'];
    }

    if ($operation === 'update_part_supply') {
        $partId = max(0, (int) ($payload['part_id'] ?? 0));
        $orderId = $readId($payload);
        $status = trim((string) ($payload['supply_status'] ?? ''));
        $allowed = array_keys(gt_part_supply_status_options());
        if ($partId <= 0 || $orderId <= 0 || !in_array($status, $allowed, true)) {
            return $mobileError('Pieza o estado de suministro inválidos.');
        }
        $order = $loadOrder($orderId);
        if (!$order) {
            return $mobileError('No se encontró la orden.', 404);
        }
        if ((string) ($order['status'] ?? '') === 'entregado') {
            return $mobileError('Una orden entregada no admite cambios de piezas.', 409);
        }
        $partStmt = $pdo->prepare('SELECT part_name, supply_status FROM mod_gt_parts_used WHERE id = ? AND work_order_id = ? LIMIT 1');
        $partStmt->execute([$partId, $orderId]);
        $part = $partStmt->fetch(PDO::FETCH_ASSOC);
        if (!$part) {
            return $mobileError('No se encontró la pieza.', 404);
        }
        require_once __DIR__ . '/../lib/compras.php';
        if (function_exists('gtcmp_seguimiento_permitidos')) {
            $pedidoPieza = gtcmp_pedidos_de_piezas($pdo, [$partId])[$partId] ?? null;
            if (!in_array($status, gtcmp_seguimiento_permitidos((string) $part['supply_status'], $pedidoPieza), true)) {
                return $mobileError($pedidoPieza !== null
                    ? 'Esta pieza está en el pedido ' . $pedidoPieza['public_code'] . ': su estado lo lleva Compras (envío y recepción con albarán).'
                    : 'Ese estado no se puede poner a mano sin un pedido de compra.', 409);
            }
        }
        $expectedAt = $normalizeDate($payload['expected_at'] ?? null);
        if (($payload['expected_at'] ?? '') !== '' && $expectedAt === null) {
            return $mobileError('La fecha prevista de la pieza no es válida.');
        }
        $now = date('Y-m-d H:i:s');
        $orderedAt = in_array($status, ['ordered', 'received', 'installed'], true) ? $now : null;
        $receivedAt = in_array($status, ['received', 'installed'], true) ? $now : null;
        $installedAt = $status === 'installed' ? $now : null;
        gtalm_prepare($pdo);
        $pdo->beginTransaction();
        $update = $pdo->prepare('UPDATE mod_gt_parts_used SET supply_status = ?, expected_at = ?, ordered_at = COALESCE(ordered_at, ?), received_at = COALESCE(received_at, ?), installed_at = COALESCE(installed_at, ?), supply_notes = ? WHERE id = ? AND work_order_id = ?');
        $update->execute([$status, $expectedAt, $orderedAt, $receivedAt, $installedAt, mb_substr(trim((string) ($payload['supply_notes'] ?? '')), 0, 1000, 'UTF-8') ?: null, $partId, $orderId]);
        try {
            gtalm_sync_part($pdo, $partId, $userId);
        } catch (GtStockException $stockError) {
            $pdo->rollBack();
            return $mobileError($stockError->getMessage(), 409);
        }
        $event = $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'parts', 'Seguimiento de pieza actualizado', ?, 0, ?)");
        $event->execute([$orderId, (string) ($part['part_name'] ?? 'Pieza') . ' · ' . gt_part_supply_status_label($status), $userId]);
        $pdo->commit();
        if ((string) ($part['supply_status'] ?? '') !== 'received' && $status === 'received') {
            try {
                gt_notify_for_order($pdo, $orderId, 'part_received', [
                    'part_name' => (string) ($part['part_name'] ?? 'Pieza'),
                    'status_label' => gt_part_supply_status_label($status),
                ]);
            } catch (Throwable $notifyError) {
                error_log('staff_mobile part notify gestion_taller: ' . $notifyError->getMessage());
            }
        }
        return ['message' => 'Seguimiento de pieza actualizado.'];
    }

    return $mobileError('Operación de taller no disponible.', 404);
};
