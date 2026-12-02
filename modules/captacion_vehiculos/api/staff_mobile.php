<?php
/**
 * Contrato staff_mobile v1 de Captación de vehículos.
 *
 * El dispatcher ya ha validado Bearer, tenant, módulo, grupo, permiso y
 * método. Este adaptador limita el payload, vuelve a aplicar ownership y
 * reutiliza el dominio del módulo para duplicados, auditoría, tareas y estados.
 */

require_once __DIR__ . '/../includes/dominio.php';

return static function (array $context): array {
    /** @var PDO $pdo */
    $pdo = $context['pdo'];
    $session = is_array($context['session'] ?? null) ? $context['session'] : [];
    $payload = is_array($context['payload'] ?? null) ? $context['payload'] : [];
    $input = array_merge($_GET, $payload);
    $operation = (string)($context['operation'] ?? '');
    $userId = (int)($session['user_id'] ?? 0);
    $groupId = (int)($session['group_id'] ?? 0);
    if ($userId <= 0 || $groupId <= 0) {
        return ['_error' => 'La sesión staff no es válida.', '_status' => 401];
    }

    $manager = new \App\Modulos\GestorModulos($pdo, dirname(__DIR__, 3));
    $session['id'] = $userId;
    $session['is_admin'] = $manager->tienePermiso('captacion_vehiculos', 'capt_panel.gestionar', $groupId);
    $GLOBALS['pdo'] = $pdo;
    $GLOBALS['current_user'] = $session;
    $GLOBALS['current_user_id'] = $userId;
    $GLOBALS['current_group_id'] = $groupId;

    $error = static fn(string $message, int $status = 422): array => [
        '_error' => $message,
        '_status' => $status,
    ];
    $string = static fn(string $key, int $max = 500): string => mb_substr(trim((string)($input[$key] ?? '')), 0, $max, 'UTF-8');
    $decimal = static function (string $key) use ($input): ?float {
        $value = $input[$key] ?? null;
        if ($value === null || trim((string)$value) === '') return null;
        $value = str_replace(',', '.', trim((string)$value));
        return is_numeric($value) ? (float)$value : null;
    };
    $integer = static function (string $key) use ($input): ?int {
        $value = $input[$key] ?? null;
        if ($value === null || trim((string)$value) === '') return null;
        return is_numeric($value) ? (int)$value : null;
    };
    $parseDate = static function (string $value): ?string {
        $value = trim($value);
        if ($value === '') return null;
        $timestamp = strtotime(str_replace('T', ' ', $value));
        return $timestamp === false ? null : date('Y-m-d H:i:s', $timestamp);
    };
    $optionList = static function (string $list): array {
        $result = [];
        foreach (cv_opciones($list) as $value => $option) {
            $result[] = [
                'value' => (string)$value,
                'label' => (string)($option['etiqueta'] ?? $value),
                'color' => (string)($option['color'] ?? 'slate'),
            ];
        }
        return $result;
    };
    $duplicateData = static function (array $source): array {
        return [
            'tel1' => (string)($source['prop_tel1'] ?? $source['tel1'] ?? ''),
            'tel2' => (string)($source['prop_tel2'] ?? $source['tel2'] ?? ''),
            'matricula' => (string)($source['matricula'] ?? ''),
            'vin' => (string)($source['vin'] ?? ''),
            'nombre' => (string)($source['prop_nombre'] ?? $source['nombre'] ?? ''),
            'email' => (string)($source['prop_email'] ?? $source['email'] ?? ''),
            'poblacion' => (string)($source['poblacion'] ?? ''),
            'url' => (string)($source['anuncio_url'] ?? $source['url'] ?? ''),
        ];
    };
    $candidate = static function (array $match): array {
        $row = is_array($match['captacion'] ?? null) ? $match['captacion'] : [];
        return [
            'id' => (int)($row['id'] ?? 0),
            'nivel' => (string)($match['nivel'] ?? 'aviso'),
            'porcentaje' => (int)($match['pct'] ?? 0),
            'campo' => (string)($match['campo'] ?? ''),
            'motivo' => (string)($match['motivo'] ?? ''),
            'vehiculo' => trim((string)($row['marca'] ?? '') . ' ' . (string)($row['modelo'] ?? '')),
            'matricula' => (string)($row['matricula'] ?? ''),
            'marca' => (string)($row['marca'] ?? ''),
            'modelo' => (string)($row['modelo'] ?? ''),
            'anio' => $row['anio'] === null || $row['anio'] === '' ? null : (int)$row['anio'],
            'estado' => (string)($row['estado'] ?? ''),
            'estado_label' => cv_opt_label('estado', (string)($row['estado'] ?? '')),
            'comercial' => (string)($row['comercial_nombre'] ?? '') ?: cv_user_name((int)($row['comercial_id'] ?? 0)),
            'asignado_en' => (string)($row['asignado_en'] ?? $row['created_at'] ?? ''),
            'archivado_en' => (string)($row['archivado_en'] ?? ''),
        ];
    };
    $serialize = static function (array $row) use ($userId): array {
        $sem = cv_semaforo($row);
        $liberada = !empty($row['liberado_en']) || (string)($row['estado'] ?? '') === 'liberada';
        $archivada = !empty($row['archivado_en']) || (string)($row['estado'] ?? '') === 'archivada';
        $deOtro = (int)($row['comercial_id'] ?? 0) > 0 && (int)$row['comercial_id'] !== $userId;
        return [
            'id' => (int)($row['id'] ?? 0),
            'estado' => (string)($row['estado'] ?? ''),
            'estado_label' => cv_opt_label('estado', (string)($row['estado'] ?? '')),
            'prioridad' => (string)($row['prioridad'] ?? ''),
            'prioridad_label' => cv_opt_label('prioridad', (string)($row['prioridad'] ?? '')),
            'vehiculo' => cv_captacion_label($row),
            'matricula' => (string)($row['matricula'] ?? ''),
            'marca' => (string)($row['marca'] ?? ''),
            'modelo' => (string)($row['modelo'] ?? ''),
            'anio' => $row['anio'] === null || $row['anio'] === '' ? null : (int)$row['anio'],
            'km' => $row['km'] === null || $row['km'] === '' ? null : (int)$row['km'],
            'precio_pedido' => $row['precio_pedido'] === null || $row['precio_pedido'] === '' ? null : (float)$row['precio_pedido'],
            'plataforma' => (string)($row['plataforma'] ?? ''),
            'plataforma_label' => cv_opt_label('plataforma', (string)($row['plataforma'] ?? ''), 'Sin plataforma'),
            'propietario' => (string)($row['prop_nombre'] ?? ''),
            'telefono' => (string)($row['prop_tel1'] ?? ''),
            'comercial_id' => (int)($row['comercial_id'] ?? 0),
            'comercial' => (string)($row['comercial_nombre'] ?? '') ?: cv_user_name((int)($row['comercial_id'] ?? 0)),
            'fecha_deteccion' => (string)($row['fecha_deteccion'] ?? ''),
            'updated_at' => (string)($row['updated_at'] ?? ''),
            'ultima_actividad' => (string)($row['ultima_actividad'] ?? ''),
            'semaforo' => $sem,
            'archivada' => $archivada,
            'liberada' => $liberada,
            'puede_editar' => cv_puede_editar($row),
            'puede_reclamar' => $liberada,
            'puede_traspaso' => $deOtro && !$liberada && !$archivada,
            'puede_cambiar_estado' => cv_puede_editar($row) && !$liberada && !$archivada,
        ];
    };
    $serializeContact = static function (array $row): array {
        return [
            'id' => (int)($row['id'] ?? 0),
            'fecha' => (string)($row['fecha'] ?? ''),
            'tipo' => (string)($row['tipo'] ?? ''),
            'tipo_label' => cv_opt_label('contacto_tipo', (string)($row['tipo'] ?? '')),
            'resultado' => (string)($row['resultado'] ?? ''),
            'resultado_label' => cv_opt_label('contacto_resultado', (string)($row['resultado'] ?? '')),
            'notas' => (string)($row['notas'] ?? ''),
            'usuario' => (string)($row['usuario'] ?? ''),
            'duracion_seg' => $row['duracion_seg'] === null || $row['duracion_seg'] === '' ? null : (int)$row['duracion_seg'],
            'objecion_label' => cv_opt_label('objecion', (string)($row['objecion'] ?? ''), ''),
            'interes_label' => cv_opt_label('interes', (string)($row['interes'] ?? ''), ''),
            'disponibilidad' => (string)($row['disponibilidad'] ?? ''),
            'precio_esperado' => $row['precio_esperado'] === null || $row['precio_esperado'] === '' ? null : (float)$row['precio_esperado'],
            'estado_coche' => (string)($row['estado_coche'] ?? ''),
            'proximo_seguimiento' => (string)($row['proximo_seguimiento'] ?? ''),
        ];
    };
    $serializeFollowup = static function (array $row): array {
        return [
            'id' => (int)($row['id'] ?? 0),
            'fecha_prevista' => (string)($row['fecha_prevista'] ?? ''),
            'motivo' => (string)($row['motivo'] ?? ''),
            'prioridad' => (string)($row['prioridad'] ?? ''),
            'prioridad_label' => cv_opt_label('prioridad', (string)($row['prioridad'] ?? '')),
            'estado' => (string)($row['estado'] ?? ''),
            'resultado' => (string)($row['resultado'] ?? ''),
            'creado_por' => (string)($row['creado_por'] ?? ''),
            'completado_en' => (string)($row['completado_en'] ?? ''),
        ];
    };

    if ($operation === 'board') {
        $where = ['deleted_at IS NULL'];
        $params = [];
        $query = $string('q', 80);
        $state = $string('estado', 60);
        if ($query !== '') {
            $where[] = '(matricula LIKE ? OR prop_nombre LIKE ? OR prop_tel1 LIKE ? OR marca LIKE ? OR modelo LIKE ?)';
            $like = '%' . $query . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($state !== '' && cv_opt('estado', $state) !== null) {
            $where[] = 'estado = ?';
            $params[] = $state;
        }
        $limit = max(1, min(250, (int)($input['limit'] ?? 150)));
        $sql = 'SELECT * FROM cv_captaciones WHERE ' . implode(' AND ', $where)
             . " ORDER BY CASE WHEN archivado_en IS NOT NULL OR estado = 'archivada' THEN 1 ELSE 0 END, updated_at DESC, id DESC LIMIT :limit";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $index => $value) $stmt->bindValue($index + 1, $value);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $counts = [];
        foreach ($rows as $row) {
            $key = (string)($row['estado'] ?? '');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $columns = [];
        foreach (cv_estados_kanban() as $value => $option) {
            $columns[] = [
                'value' => (string)$value,
                'label' => (string)($option['etiqueta'] ?? $value),
                'color' => (string)($option['color'] ?? 'slate'),
                'count' => (int)($counts[$value] ?? 0),
            ];
        }
        return [
            'items' => array_map($serialize, $rows),
            'columns' => $columns,
            'counts' => $counts,
            'total' => count($rows),
            'filters' => ['q' => $query, 'estado' => $state],
        ];
    }

    if ($operation === 'detail') {
        $id = max(0, (int)($input['id'] ?? 0));
        $row = $id > 0 ? cv_captacion($id) : null;
        if (!$row) return $error('La captación no existe o fue eliminada.', 404);
        $contacts = [];
        $history = [];
        $contactStmt = $pdo->prepare('SELECT id, fecha, tipo, resultado, notas, usuario, duracion_seg, objecion, interes, disponibilidad, precio_esperado, estado_coche, proximo_seguimiento FROM cv_contactos WHERE captacion_id = ? ORDER BY fecha DESC, id DESC LIMIT 20');
        $contactStmt->execute([$id]);
        foreach ($contactStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $contact) $contacts[] = $serializeContact($contact);
        $followupStmt = $pdo->prepare('SELECT id, fecha_prevista, motivo, prioridad, estado, resultado, creado_por, completado_en FROM cv_seguimientos WHERE captacion_id = ? ORDER BY CASE WHEN estado = \'pendiente\' THEN 0 ELSE 1 END, fecha_prevista DESC, id DESC LIMIT 20');
        $followupStmt->execute([$id]);
        $followups = [];
        foreach ($followupStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $followup) $followups[] = $serializeFollowup($followup);
        $auditStmt = $pdo->prepare('SELECT id, tipo, campo, valor_anterior, valor_nuevo, motivo, usuario, created_at FROM cv_auditoria WHERE captacion_id = ? ORDER BY created_at DESC, id DESC LIMIT 20');
        $auditStmt->execute([$id]);
        foreach ($auditStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $event) $history[] = $event;
        $states = [];
        foreach (cv_estados_kanban() as $value => $option) {
            $states[] = ['value' => (string)$value, 'label' => (string)($option['etiqueta'] ?? $value)];
        }
        return ['item' => $serialize($row) + [
            'prop_email' => (string)($row['prop_email'] ?? ''),
            'prop_tel2' => (string)($row['prop_tel2'] ?? ''),
            'vin' => (string)($row['vin'] ?? ''),
            'anuncio_url' => (string)($row['anuncio_url'] ?? ''),
            'provincia' => (string)($row['provincia'] ?? ''),
            'poblacion' => (string)($row['poblacion'] ?? ''),
            'tipo_adquisicion' => (string)($row['tipo_adquisicion'] ?? ''),
            'tipo_adquisicion_label' => cv_opt_label('tipo_adquisicion', (string)($row['tipo_adquisicion'] ?? '')),
            'notas_internas' => (string)($row['notas_internas'] ?? ''),
            'contacts' => $contacts,
            'followups' => $followups,
            'history' => $history,
            'allowed_states' => $states,
        ]];
    }

    if ($operation === 'activity_schema') {
        return [
            'options' => [
                'contacto_tipo' => $optionList('contacto_tipo'),
                'contacto_resultado' => $optionList('contacto_resultado'),
                'objecion' => $optionList('objecion'),
                'interes' => $optionList('interes'),
                'prioridad' => $optionList('prioridad'),
            ],
            'defaults' => [
                'tipo' => cv_opt_defecto('contacto_tipo') ?: 'llamada',
                'resultado' => cv_opt_defecto('contacto_resultado') ?: 'contactado',
                'prioridad' => cv_opt_defecto('prioridad') ?: 'media',
            ],
        ];
    }

    if ($operation === 'new_schema') {
        return [
            'defaults' => [
                'estado' => cv_opt_defecto('estado') ?: 'nueva',
                'tipo_adquisicion' => cv_opt_defecto('tipo_adquisicion') ?: 'compra_directa',
                'prioridad' => cv_opt_defecto('prioridad') ?: 'media',
            ],
            'options' => [
                'plataforma' => $optionList('plataforma'),
                'estado' => $optionList('estado'),
                'tipo_adquisicion' => $optionList('tipo_adquisicion'),
                'prioridad' => $optionList('prioridad'),
            ],
            'fields' => [
                ['key' => 'prop_nombre', 'label' => 'Nombre del propietario', 'type' => 'text', 'required' => true],
                ['key' => 'prop_tel1', 'label' => 'Teléfono principal', 'type' => 'tel', 'required' => true],
                ['key' => 'prop_tel2', 'label' => 'Teléfono secundario', 'type' => 'tel', 'required' => false],
                ['key' => 'prop_email', 'label' => 'Email', 'type' => 'email', 'required' => false],
                ['key' => 'marca', 'label' => 'Marca', 'type' => 'text', 'required' => false],
                ['key' => 'modelo', 'label' => 'Modelo', 'type' => 'text', 'required' => false],
                ['key' => 'matricula', 'label' => 'Matrícula', 'type' => 'text', 'required' => false],
                ['key' => 'vin', 'label' => 'Bastidor (VIN)', 'type' => 'text', 'required' => false],
                ['key' => 'anio', 'label' => 'Año', 'type' => 'number', 'required' => false],
                ['key' => 'km', 'label' => 'Kilómetros', 'type' => 'number', 'required' => false],
                ['key' => 'precio_pedido', 'label' => 'Precio pedido', 'type' => 'currency', 'required' => false],
                ['key' => 'plataforma', 'label' => 'Plataforma', 'type' => 'select', 'required' => false],
                ['key' => 'tipo_adquisicion', 'label' => 'Tipo de captación', 'type' => 'select', 'required' => true],
                ['key' => 'prioridad', 'label' => 'Prioridad', 'type' => 'select', 'required' => false],
                ['key' => 'notas_internas', 'label' => 'Notas', 'type' => 'multiline', 'required' => false],
            ],
        ];
    }

    if ($operation === 'duplicate_check' || $operation === 'duplicate_confirm') {
        $data = $duplicateData($input);
        $matches = cv_dup_buscar($data, null);
        if ($operation === 'duplicate_check') {
            return [
                'candidates' => array_map($candidate, $matches),
                'blocking' => count(array_filter($matches, static fn(array $match): bool => ($match['nivel'] ?? '') === 'bloqueo')),
                'warnings' => count(array_filter($matches, static fn(array $match): bool => ($match['nivel'] ?? '') === 'aviso')),
            ];
        }
        $huella = cv_dup_huella($data);
        foreach ($matches as $match) {
            $row = $match['captacion'] ?? [];
            if (($match['nivel'] ?? '') === 'aviso') {
                cv_dup_registrar((int)($row['id'] ?? 0), (string)($match['campo'] ?? ''), (string)($data['tel1'] ?? ''), (int)($match['pct'] ?? 0), 'confirmado_distinto', null, (string)($row['comercial_nombre'] ?? ''));
            }
        }
        cv_audit(null, 'duplicado', 'Posible duplicado descartado', null, 'Confirmado desde app móvil', cv_current_user_name());
        return ['token' => cv_dup_token_crear('confirmado', $huella), 'candidates' => array_map($candidate, $matches)];
    }

    if ($operation === 'create') {
        $data = $duplicateData($input);
        $errors = [];
        $phone = $data['tel1'];
        if ($data['nombre'] === '') $errors['prop_nombre'] = 'El nombre del propietario es obligatorio.';
        if ($phone === '' || strlen(cv_norm_tel($phone)) < (preg_match('/^\s*(\+|00\d)/', $phone) ? 6 : 9)) {
            $errors['prop_tel1'] = 'El teléfono principal no parece completo.';
        }
        $state = $string('estado', 60) ?: (cv_opt_defecto('estado') ?: 'nueva');
        $type = $string('tipo_adquisicion', 60) ?: (cv_opt_defecto('tipo_adquisicion') ?: 'compra_directa');
        $priority = $string('prioridad', 60) ?: (cv_opt_defecto('prioridad') ?: 'media');
        if (cv_opt('estado', $state) === null) $errors['estado'] = 'El estado seleccionado no existe.';
        if (cv_opt('tipo_adquisicion', $type) === null) $errors['tipo_adquisicion'] = 'El tipo de captación seleccionado no existe.';
        if (cv_opt('prioridad', $priority) === null) $errors['prioridad'] = 'La prioridad seleccionada no existe.';
        $matricula = strtoupper($string('matricula', 20));
        if ($matricula !== '' && strlen(cv_norm_matricula($matricula)) < 4) $errors['matricula'] = 'La matrícula no parece completa.';
        if ($errors) return ['_error' => 'Revisa los datos de la captación.', '_status' => 422, 'errors' => $errors];

        $matches = cv_dup_buscar($data, null);
        $blocking = array_values(array_filter($matches, static fn(array $match): bool => ($match['nivel'] ?? '') === 'bloqueo'));
        $warnings = array_values(array_filter($matches, static fn(array $match): bool => ($match['nivel'] ?? '') === 'aviso'));
        foreach (array_merge($blocking, $warnings) as $match) {
            $row = $match['captacion'] ?? [];
            cv_dup_registrar((int)($row['id'] ?? 0), (string)($match['campo'] ?? ''), $data['tel1'], (int)($match['pct'] ?? 0), ($match['nivel'] ?? '') === 'bloqueo' ? 'bloqueado' : 'aviso', null, (string)($row['comercial_nombre'] ?? ''));
        }
        if ($blocking) return ['_error' => 'Existe una captación bloqueante. Abre la ficha existente o solicita un traspaso.', '_status' => 422, 'duplicates' => array_map($candidate, $blocking), 'blocking' => true];
        if ($warnings && !cv_dup_token_valido((string)($input['duplicate_token'] ?? ''), 'confirmado', cv_dup_huella($data))) {
            return ['_error' => 'Hay posibles duplicados. Confirma que no es la misma persona ni el mismo vehículo.', '_status' => 422, 'duplicates' => array_map($candidate, $warnings), 'warning' => true];
        }

        $now = cv_now();
        $insert = [
            'comercial_id' => $userId,
            'comercial_nombre' => cv_current_user_name(),
            'asignado_en' => $now,
            'plataforma' => $string('plataforma', 60) ?: null,
            'anuncio_url' => $string('anuncio_url', 500) ?: null,
            'fecha_deteccion' => $string('fecha_deteccion', 10) ?: cv_today(),
            'precio_anunciado' => $decimal('precio_anunciado'),
            'provincia' => $string('provincia', 120) ?: null,
            'poblacion' => $string('poblacion', 190) ?: null,
            'prop_nombre' => $data['nombre'],
            'prop_tel1' => $data['tel1'],
            'prop_tel2' => $data['tel2'] ?: null,
            'prop_email' => $data['email'] ?: null,
            'matricula' => $matricula ?: null,
            'vin' => $data['vin'] ?: null,
            'marca' => $string('marca', 80) ?: null,
            'modelo' => $string('modelo', 120) ?: null,
            'anio' => $integer('anio'),
            'km' => $integer('km'),
            'precio_pedido' => $decimal('precio_pedido'),
            'tipo_adquisicion' => $type,
            'estado' => $state,
            'prioridad' => $priority,
            'notas_internas' => $string('notas_internas', 4000) ?: null,
            'ultima_actividad' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            'created_by' => cv_current_user_name(),
            'updated_by' => cv_current_user_name(),
        ];
        $normalized = cv_normalizar_fila($data + ['matricula' => $matricula, 'prop_nombre' => $data['nombre']]);
        foreach (['matricula_norm', 'matricula_fuzzy', 'vin_norm', 'prop_tel1_norm', 'prop_tel2_norm', 'prop_nombre_norm', 'prop_email_norm'] as $key) {
            $insert[$key] = $normalized[$key] ?? null;
        }
        $columns = array_keys($insert);
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO cv_captaciones (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')');
            $stmt->execute(array_values($insert));
            $id = (int)$pdo->lastInsertId();
            cv_audit($id, 'creacion', 'Alta de captación', null, cv_captacion_label($insert + ['id' => $id]), 'Captada desde la app móvil.');
            cv_tarea_crear($id, 'Primer contacto · ' . cv_captacion_label($insert + ['id' => $id]), $userId, cv_today(), 'Llamar al propietario ' . $data['nombre'] . ' (' . $data['tel1'] . ').');
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('captacion staff_mobile create: ' . $exception->getMessage());
            return $error('No se pudo crear la captación.', 500);
        }
        return ['item' => $serialize(cv_captacion($id) ?: ($insert + ['id' => $id])), 'message' => 'Captación creada y asignada.'];
    }

    if ($operation === 'contact_create') {
        $captacionId = max(0, (int)($input['captacion_id'] ?? $input['id'] ?? 0));
        $row = $captacionId > 0 ? cv_captacion($captacionId) : null;
        if (!$row) return $error('La captación no existe o fue eliminada.', 404);
        if (!cv_puede_editar($row)) return $error('No puedes registrar actividad en una captación que lleva otro comercial.', 403);

        $type = $string('tipo', 60);
        $result = $string('resultado', 60);
        $date = $parseDate($string('fecha', 60)) ?: cv_now();
        $errors = [];
        if ($type === '' || cv_opt('contacto_tipo', $type) === null) $errors['tipo'] = 'El tipo de contacto no existe.';
        if ($result === '' || cv_opt('contacto_resultado', $result) === null) $errors['resultado'] = 'El resultado del contacto no existe.';
        if ($string('fecha', 60) !== '' && $parseDate($string('fecha', 60)) === null) $errors['fecha'] = 'La fecha del contacto no es válida.';
        $objection = $string('objecion', 60);
        $interest = $string('interes', 60);
        if ($objection !== '' && cv_opt('objecion', $objection) === null) $errors['objecion'] = 'La objeción seleccionada no existe.';
        if ($interest !== '' && cv_opt('interes', $interest) === null) $errors['interes'] = 'El interés seleccionado no existe.';
        $nextRaw = $string('proximo_seguimiento', 60);
        $nextDate = $parseDate($nextRaw);
        if ($nextRaw !== '' && $nextDate === null) $errors['proximo_seguimiento'] = 'La fecha del próximo seguimiento no es válida.';
        if ($errors) return ['_error' => 'Revisa los datos del contacto.', '_status' => 422, 'errors' => $errors];

        $durationMin = $integer('duracion_min');
        $durationSec = $integer('duracion_seg');
        $duration = null;
        if ($durationMin !== null || $durationSec !== null) {
            $duration = max(0, (int)($durationMin ?? 0)) * 60 + max(0, min(59, (int)($durationSec ?? 0)));
        } elseif ($string('duracion', 20) !== '') {
            $rawDuration = $string('duracion', 20);
            if (preg_match('/^(\d+):([0-5]?\d)$/', $rawDuration, $parts)) {
                $duration = (int)$parts[1] * 60 + (int)$parts[2];
            } elseif (is_numeric(str_replace(',', '.', $rawDuration))) {
                $duration = max(0, (int)round((float)str_replace(',', '.', $rawDuration) * 60));
            }
        }
        $contactId = 0;
        try {
            $pdo->prepare('INSERT INTO cv_contactos (captacion_id, fecha, usuario_id, usuario, tipo, resultado, notas, duracion_seg, objecion, interes, disponibilidad, precio_esperado, estado_coche, proximo_seguimiento, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $captacionId, $date, $userId, cv_current_user_name(), $type, $result,
                    $string('notas', 4000) ?: null, $duration, $objection ?: null, $interest ?: null,
                    $string('disponibilidad', 190) ?: null, $decimal('precio_esperado'),
                    $string('estado_coche', 255) ?: null, $nextDate, cv_now(),
                ]);
            $contactId = (int)$pdo->lastInsertId();
            $latest = cv_ultimo_contacto($captacionId);
            $pdo->prepare('UPDATE cv_captaciones SET ultimo_contacto_at = ?, ultimo_contacto_resultado = ? WHERE id = ?')
                ->execute([$latest ? (string)$latest['fecha'] : null, $latest ? (string)$latest['resultado'] : null, $captacionId]);
            $auditLabel = cv_opt_label('contacto_tipo', $type) . ' · ' . cv_opt_label('contacto_resultado', $result);
            $notes = $string('notas', 4000);
            if ($notes !== '') $auditLabel .= ' — ' . $notes;
            cv_audit($captacionId, 'contacto', cv_opt_label('contacto_tipo', $type), null, $auditLabel);
            cv_touch($captacionId, 'contacto');
            $followupId = 0;
            if ($nextDate !== null) {
                $followupId = cv_seguimiento_crear($captacionId, $nextDate, $string('seguimiento_motivo', 255) ?: 'Seguimiento tras contacto', 'media', $contactId);
            }
        } catch (Throwable $exception) {
            error_log('captacion staff_mobile contact_create: ' . $exception->getMessage());
            return $error('No se pudo registrar el contacto.', 500);
        }
        return [
            'contact' => $serializeContact(cv_fetch('cv_contactos', $contactId) ?: []),
            'followup_id' => $followupId ?: null,
            'message' => $followupId > 0 ? 'Contacto registrado y seguimiento programado.' : 'Contacto registrado.',
        ];
    }

    if ($operation === 'followup_create') {
        $captacionId = max(0, (int)($input['captacion_id'] ?? $input['id'] ?? 0));
        $row = $captacionId > 0 ? cv_captacion($captacionId) : null;
        if (!$row) return $error('La captación no existe o fue eliminada.', 404);
        if (!cv_puede_editar($row)) return $error('No puedes programar actividad en una captación que lleva otro comercial.', 403);
        $dateRaw = $string('fecha_prevista', 60);
        $date = $parseDate($dateRaw);
        $reason = $string('motivo', 255);
        $priority = $string('prioridad', 60) ?: 'media';
        if ($date === null || $reason === '') return $error('Indica una fecha válida y el motivo del seguimiento.');
        if (cv_opt('prioridad', $priority) === null) $priority = cv_opt_defecto('prioridad') ?: 'media';
        $contactId = max(0, (int)($input['contacto_id'] ?? 0));
        if ($contactId > 0) {
            $contact = cv_fetch('cv_contactos', $contactId);
            if (!$contact || (int)($contact['captacion_id'] ?? 0) !== $captacionId) $contactId = 0;
        }
        $followupId = cv_seguimiento_crear($captacionId, $date, $reason, $priority, $contactId > 0 ? $contactId : null);
        if ($followupId <= 0) return $error('No se pudo programar el seguimiento.', 500);
        return ['followup_id' => $followupId, 'message' => 'Seguimiento programado.'];
    }

    if ($operation === 'followup_complete') {
        $captacionId = max(0, (int)($input['captacion_id'] ?? $input['id'] ?? 0));
        $row = $captacionId > 0 ? cv_captacion($captacionId) : null;
        if (!$row) return $error('La captación no existe o fue eliminada.', 404);
        if (!cv_puede_editar($row)) return $error('No puedes completar actividad en una captación que lleva otro comercial.', 403);
        $followupId = max(0, (int)($input['seguimiento_id'] ?? 0));
        $stmt = $pdo->prepare('SELECT * FROM cv_seguimientos WHERE id = ? AND captacion_id = ? LIMIT 1');
        $stmt->execute([$followupId, $captacionId]);
        $followup = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$followup) return $error('El seguimiento no pertenece a esta captación.', 422);
        $newRaw = $string('nueva_fecha', 60);
        $newDate = $newRaw === '' ? null : $parseDate($newRaw);
        if ($newRaw !== '' && $newDate === null) return $error('La nueva fecha no es válida.');
        $result = cv_seguimiento_completar($followupId, $string('resultado', 500), $newDate);
        if (empty($result['ok'])) return $error((string)($result['msg'] ?? 'No se pudo completar el seguimiento.'), 409);
        return [
            'siguiente_id' => $result['siguiente_id'] ?? null,
            'message' => $newDate !== null ? 'Seguimiento completado y reprogramado.' : 'Seguimiento completado.',
        ];
    }

    if ($operation === 'update_status') {
        $id = max(0, (int)($input['id'] ?? 0));
        $row = $id > 0 ? cv_captacion($id) : null;
        if (!$row) return $error('La captación no existe o fue eliminada.', 404);
        if (!cv_puede_editar($row)) return $error('No puedes cambiar el estado de una captación que lleva otro comercial.', 403);
        $state = $string('estado', 60);
        if ($state === '' || cv_opt('estado', $state) === null || in_array($state, ['archivada', 'liberada'], true)) return $error('Ese estado no está disponible para el kanban móvil.');
        if ($state === 'rechazada' && $string('motivo_rechazo', 60) === '') return $error('Para rechazar una captación necesitas indicar el motivo.');
        if ($state === 'comprada' && (($decimal('precio_final') ?? (float)($row['precio_final'] ?? 0)) <= 0)) return $error('Para cerrar como comprada necesitas el precio final acordado.');
        if ($state === 'comprada' && $decimal('precio_final') !== null) {
            $pdo->prepare('UPDATE cv_captaciones SET precio_final = ? WHERE id = ?')->execute([$decimal('precio_final'), $id]);
        }
        $result = cv_estado_cambiar($id, $state, $state === 'rechazada' ? $string('motivo_rechazo', 60) : null, ['captacion' => $row]);
        if (empty($result['ok'])) return $error((string)($result['msg'] ?? 'No se pudo cambiar el estado.'), 409);
        return ['item' => $serialize(cv_captacion($id) ?: $row), 'message' => 'Estado actualizado.'];
    }

    if ($operation === 'claim') {
        $id = max(0, (int)($input['id'] ?? 0));
        $row = $id > 0 ? cv_captacion($id) : null;
        if (!$row) return $error('La captación no existe o fue eliminada.', 404);
        if (empty($row['liberado_en']) && (string)($row['estado'] ?? '') !== 'liberada') return $error('La captación no está liberada.');
        $previousId = (int)($row['comercial_id'] ?? 0);
        $destination = (string)($row['estado_previo'] ?? 'nueva');
        if (cv_opt('estado', $destination) === null || in_array($destination, ['liberada', 'archivada'], true)) $destination = 'nueva';
        $now = cv_now();
        $pdo->prepare('UPDATE cv_captaciones SET comercial_id = ?, comercial_nombre = ?, asignado_en = ?, comercial_anterior_id = ?, liberado_en = NULL, estado = ?, estado_previo = NULL, ultima_actividad = ?, updated_at = ?, updated_by = ? WHERE id = ?')
            ->execute([$userId, cv_current_user_name(), $now, $previousId ?: null, $destination, $now, $now, cv_current_user_name(), $id]);
        cv_audit($id, 'traspaso', 'Comercial asignado', (string)($row['comercial_nombre'] ?? 'Liberada'), cv_current_user_name(), 'Captación reclamada desde la app móvil.');
        cv_touch($id);
        return ['item' => $serialize(cv_captacion($id) ?: $row), 'message' => 'Captación reclamada.'];
    }

    if ($operation === 'transfer_request') {
        $id = max(0, (int)($input['id'] ?? 0));
        $row = $id > 0 ? cv_captacion($id) : null;
        $reason = $string('motivo', 1000);
        if (!$row) return $error('La captación no existe o fue eliminada.', 404);
        if ($reason === '') return $error('Explica por qué solicitas el traspaso.');
        if ((int)($row['comercial_id'] ?? 0) === $userId) return $error('La captación ya es tuya.');
        $check = $pdo->prepare("SELECT COUNT(*) FROM cv_transferencias WHERE captacion_id = ? AND solicitante_id = ? AND estado = 'pendiente'");
        $check->execute([$id, $userId]);
        if ((int)$check->fetchColumn() > 0) return $error('Ya tienes una solicitud pendiente para esta captación.');
        $now = cv_now();
        $pdo->prepare('INSERT INTO cv_transferencias (captacion_id, de_usuario_id, de_usuario, a_usuario_id, a_usuario, solicitante_id, solicitante, motivo, estado, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id, (int)($row['comercial_id'] ?? 0) ?: null, (string)($row['comercial_nombre'] ?? ''), $userId, cv_current_user_name(), $userId, cv_current_user_name(), $reason, 'pendiente', $now]);
        cv_audit($id, 'traspaso', 'Solicitud de traspaso', (string)($row['comercial_nombre'] ?? 'Sin asignar'), cv_current_user_name(), $reason);
        return ['message' => 'Solicitud de traspaso enviada.'];
    }

    return $error('Operación móvil no implementada.', 404);
};
