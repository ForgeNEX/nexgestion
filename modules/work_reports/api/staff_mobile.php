<?php
/**
 * Adaptador móvil de ejecución de rutas. Nunca devuelve rutas no asignadas ni
 * acepta cambios de estado sin comprobar membresía en el servidor.
 */

require_once __DIR__ . '/../lib/template_fields.php';

return static function (array $context): array {
    /** @var PDO $pdo */
    $pdo = $context['pdo'];
    $session = is_array($context['session'] ?? null) ? $context['session'] : [];
    $payload = is_array($context['payload'] ?? null) ? $context['payload'] : [];
    $operation = (string) ($context['operation'] ?? '');
    $userId = (int) ($session['user_id'] ?? $session['id'] ?? 0);
    $isSqlite = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';

    if ($userId <= 0) {
        return ['_error' => 'La sesión de trabajador no es válida.', '_status' => 401];
    }

    $taskId = static function (array $payload): int {
        return max(0, (int) ($payload['plan_id'] ?? 0));
    };
    $isMember = static function (int $planId) use ($pdo, $userId): bool {
        $stmt = $pdo->prepare('
            SELECT 1
            FROM work_route_plans rp
            WHERE rp.id = :plan_id AND (
                EXISTS (SELECT 1 FROM work_route_plan_members m WHERE m.plan_id = rp.id AND m.user_id = :member_user_id)
                OR EXISTS (SELECT 1 FROM work_route_plan_points p WHERE p.plan_id = rp.id AND p.assignee_user_id = :point_user_id)
            )
            LIMIT 1
        ');
        $stmt->execute([':plan_id' => $planId, ':member_user_id' => $userId, ':point_user_id' => $userId]);
        return (bool) $stmt->fetchColumn();
    };
    $loadAssignment = static function (int $assignmentId) use ($pdo, $userId): ?array {
        $stmt = $pdo->prepare('
            SELECT a.*, d.id AS delivery_id, d.status AS delivery_status, d.data_json,
                   d.outcome, d.outcome_note, d.returned_note, d.updated_at AS delivery_updated_at
            FROM work_route_form_assignments a
            INNER JOIN work_route_plans rp ON rp.id = a.plan_id
            LEFT JOIN work_route_form_deliveries d ON d.form_assignment_id = a.id AND d.submitted_by = :delivery_user_id
            WHERE a.id = :assignment_id AND (
                EXISTS (SELECT 1 FROM work_route_plan_members m WHERE m.plan_id = rp.id AND m.user_id = :member_user_id)
                OR EXISTS (SELECT 1 FROM work_route_plan_points p WHERE p.plan_id = rp.id AND p.assignee_user_id = :point_user_id)
            )
            LIMIT 1
        ');
        $stmt->execute([':assignment_id' => $assignmentId, ':delivery_user_id' => $userId, ':member_user_id' => $userId, ':point_user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    };
    $validateData = static function (array $assignment, mixed $rawData): array {
        $fields = work_reports_normalize_template_fields(json_decode((string) ($assignment['structure_json_snapshot'] ?? '[]'), true));
        $data = is_array($rawData) ? $rawData : [];
        $byKey = [];
        foreach ($data as $item) {
            if (is_array($item) && !empty($item['key'])) {
                $byKey[(string) $item['key']] = $item;
            }
        }
        foreach ($fields as $field) {
            if (!work_reports_field_is_visible($field, $byKey) || empty($field['required'])) {
                continue;
            }
            $value = $byKey[(string) $field['key']] ?? [];
            $type = (string) ($field['type'] ?? 'text');
            if ($type === 'check' && empty($value['value'])) {
                return ['_error' => 'Completa: ' . (string) $field['label'], '_status' => 422];
            }
            if ($type === 'text' && trim((string) ($value['value'] ?? '')) === '') {
                return ['_error' => 'Completa: ' . (string) $field['label'], '_status' => 422];
            }
            if (in_array($type, ['photo', 'doc'], true) && (!is_array($value['files'] ?? null) || $value['files'] === [])) {
                return ['_error' => 'Adjunta el archivo requerido: ' . (string) $field['label'], '_status' => 422];
            }
        }
        return ['data_json' => json_encode(array_values($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    };
    $refreshPoint = static function (?int $pointId) use ($pdo, $userId): void {
        if (!$pointId) {
            return;
        }
        $stmt = $pdo->prepare('
            SELECT COUNT(*)
            FROM work_route_form_assignments a
            LEFT JOIN work_route_form_deliveries d ON d.form_assignment_id = a.id AND d.submitted_by = :delivery_user_id
            WHERE a.point_id = :point_id AND a.required = 1
              AND (d.status NOT IN (\'submitted\', \'approved\') OR d.id IS NULL)
        ');
        $stmt->execute([':point_id' => $pointId, ':delivery_user_id' => $userId]);
        if ((int) $stmt->fetchColumn() === 0) {
            $pdo->prepare("UPDATE work_route_plan_points SET status = 'completed', completed_at = CURRENT_TIMESTAMP, completed_by = :user_id, updated_at = CURRENT_TIMESTAMP WHERE id = :point_id")
                ->execute([':user_id' => $userId, ':point_id' => $pointId]);
        }
    };

    if ($operation === 'dashboard') {
        $dateFrom = $isSqlite ? "DATE('now', '-1 day')" : 'DATE_SUB(CURDATE(), INTERVAL 1 DAY)';
        $dateUntil = $isSqlite ? "DATE('now', '+30 days')" : 'DATE_ADD(CURDATE(), INTERVAL 30 DAY)';
        $stmt = $pdo->prepare("
            SELECT rp.id, rp.plan_date, rp.title, rp.notes, rp.status, rp.execution_outcome,
                   (SELECT COUNT(*) FROM work_route_plan_points point_count WHERE point_count.plan_id = rp.id) AS point_count,
                   (SELECT COUNT(*) FROM work_route_plan_points completed_count WHERE completed_count.plan_id = rp.id AND completed_count.status = 'completed') AS completed_points,
                   (SELECT COUNT(*) FROM work_route_form_assignments assignment_count WHERE assignment_count.plan_id = rp.id) AS form_count,
                   (SELECT COUNT(*)
                      FROM work_route_form_deliveries delivered_count
                      INNER JOIN work_route_form_assignments delivered_assignment ON delivered_assignment.id = delivered_count.form_assignment_id
                     WHERE delivered_assignment.plan_id = rp.id
                       AND delivered_count.submitted_by = :delivery_user_id
                       AND delivered_count.status IN ('submitted', 'approved')) AS delivered_forms
            FROM work_route_plans rp
            WHERE rp.plan_date >= {$dateFrom}
              AND rp.plan_date <= {$dateUntil}
              AND (EXISTS (SELECT 1 FROM work_route_plan_members m WHERE m.plan_id = rp.id AND m.user_id = :member_user_id)
                   OR EXISTS (SELECT 1 FROM work_route_plan_points own WHERE own.plan_id = rp.id AND own.assignee_user_id = :point_user_id))
            ORDER BY rp.plan_date ASC, rp.id ASC
        ");
        $stmt->execute([':member_user_id' => $userId, ':point_user_id' => $userId, ':delivery_user_id' => $userId]);
        return ['items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []];
    }

    if ($operation === 'free_templates') {
        $stmt = $pdo->query("SELECT id, name, structure_json FROM work_report_templates WHERE is_active = 1 AND usage_scope = 'free' ORDER BY name ASC");
        return ['templates' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []];
    }

    if ($operation === 'free_reports') {
        $stmt = $pdo->prepare("SELECT r.*, t.name AS template_name FROM work_reports r INNER JOIN work_report_templates t ON t.id = r.template_id WHERE r.user_id = :user_id AND r.report_kind = 'free' ORDER BY CASE r.status WHEN 'returned' THEN 0 WHEN 'submitted' THEN 1 ELSE 2 END, r.created_at DESC LIMIT 50");
        $stmt->execute([':user_id' => $userId]);
        return ['reports' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []];
    }

    if ($operation === 'upload_free_attachment') {
        $templateId = max(0, (int) ($payload['template_id'] ?? 0));
        $templateStmt = $pdo->prepare("SELECT id FROM work_report_templates WHERE id = ? AND is_active = 1 AND usage_scope = 'free' LIMIT 1");
        $templateStmt->execute([$templateId]);
        if (!$templateStmt->fetchColumn()) return ['_error' => 'El tipo de parte libre no está disponible.', '_status' => 422];
        $filename = trim((string) ($payload['filename'] ?? 'archivo'));
        $mimeType = strtolower(trim((string) ($payload['mime_type'] ?? '')));
        $encoded = (string) ($payload['content_base64'] ?? '');
        $allowed = [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'application/pdf' => 'pdf', 'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        ];
        if (!isset($allowed[$mimeType]) || $encoded === '') return ['_error' => 'El tipo de archivo no está permitido.', '_status' => 422];
        $binary = base64_decode($encoded, true);
        if (!is_string($binary) || $binary === '' || strlen($binary) > 8 * 1024 * 1024) return ['_error' => 'El archivo no es válido o supera 8 MB.', '_status' => 422];
        $directory = app_module_upload_dir('work_reports', 'uploads');
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) return ['_error' => 'No se pudo preparar el almacenamiento del archivo.', '_status' => 500];
        $storedName = 'wrf_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mimeType];
        if (file_put_contents($directory . DIRECTORY_SEPARATOR . $storedName, $binary, LOCK_EX) === false) return ['_error' => 'No se pudo guardar el archivo.', '_status' => 500];
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $base = rtrim(dirname(dirname(dirname(dirname($_SERVER['PHP_SELF'] ?? '/api/index.php')))), '/');
        $path = app_module_upload_relative_dir('work_reports', 'uploads') . '/' . $storedName;
        return ['file' => ['name' => mb_substr($filename, 0, 120, 'UTF-8'), 'type' => $mimeType, 'path' => $path, 'url' => $protocol . $host . $base . '/' . $path]];
    }

    if ($operation === 'submit_free_report') {
        $reportId = max(0, (int) ($payload['report_id'] ?? 0));
        $templateId = max(0, (int) ($payload['template_id'] ?? 0));
        $destination = trim((string) ($payload['manual_destination'] ?? ''));
        $origin = trim((string) ($payload['origin_type'] ?? 'other'));
        $allowedOrigins = ['emergency', 'manager_request', 'client_request', 'recurring', 'other'];
        if ($templateId <= 0 || $destination === '' || !in_array($origin, $allowedOrigins, true)) return ['_error' => 'Indica el destino, el origen y el tipo de parte libre.', '_status' => 422];
        $templateStmt = $pdo->prepare("SELECT id, structure_json FROM work_report_templates WHERE id = ? AND is_active = 1 AND usage_scope = 'free' LIMIT 1");
        $templateStmt->execute([$templateId]);
        $template = $templateStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$template) return ['_error' => 'El tipo de parte libre no está disponible.', '_status' => 422];
        $validated = $validateData(['structure_json_snapshot' => (string) $template['structure_json']], $payload['data'] ?? []);
        if (isset($validated['_error'])) return $validated;
        $contact = trim((string) ($payload['manual_contact'] ?? ''));
        $address = trim((string) ($payload['manual_address'] ?? ''));
        $arrival = trim((string) ($payload['arrival_time'] ?? '')) ?: null;
        $departure = trim((string) ($payload['departure_time'] ?? '')) ?: null;
        $breakMinutes = max(0, (int) ($payload['break_minutes'] ?? 0));
        $travelKm = is_numeric($payload['travel_km'] ?? null) ? max(0, (float) $payload['travel_km']) : null;
        $latitude = is_numeric($payload['latitude'] ?? null) ? (float) $payload['latitude'] : null;
        $longitude = is_numeric($payload['longitude'] ?? null) ? (float) $payload['longitude'] : null;
        $pdo->beginTransaction();
        try {
            $params = [':template_id' => $templateId, ':user_id' => $userId, ':arrival_time' => $arrival, ':departure_time' => $departure, ':break_minutes' => $breakMinutes, ':data_json' => $validated['data_json'], ':destination' => $destination, ':contact' => $contact ?: null, ':address' => $address ?: null, ':origin_type' => $origin, ':latitude' => $latitude, ':longitude' => $longitude, ':travel_km' => $travelKm];
            $existingFilePaths = [];
            if ($reportId > 0) {
                $update = $pdo->prepare("UPDATE work_reports SET template_id = :template_id, arrival_time = :arrival_time, departure_time = :departure_time, break_minutes = :break_minutes, data_json = :data_json, status = 'submitted', manual_destination = :destination, manual_contact = :contact, manual_address = :address, origin_type = :origin_type, latitude = :latitude, longitude = :longitude, travel_km = :travel_km, review_note = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = :report_id AND user_id = :user_id AND report_kind = 'free' AND status = 'returned'");
                $update->execute($params + [':report_id' => $reportId]);
                if ($update->rowCount() === 0) throw new RuntimeException('Este parte libre ya no está disponible para corregir.');
                $pathsStmt = $pdo->prepare('SELECT file_path FROM work_report_files WHERE report_id = ?');
                $pathsStmt->execute([$reportId]);
                $existingFilePaths = $pathsStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } else {
                $insert = $pdo->prepare("INSERT INTO work_reports (template_id, client_id, user_id, arrival_time, departure_time, break_minutes, data_json, status, report_kind, manual_destination, manual_contact, manual_address, origin_type, latitude, longitude, travel_km) VALUES (:template_id, NULL, :user_id, :arrival_time, :departure_time, :break_minutes, :data_json, 'submitted', 'free', :destination, :contact, :address, :origin_type, :latitude, :longitude, :travel_km)");
                $insert->execute($params);
                $reportId = (int) $pdo->lastInsertId();
            }
            $fileStmt = $pdo->prepare('INSERT INTO work_report_files (report_id, file_path, file_type, label) VALUES (?, ?, ?, ?)');
            foreach (is_array($payload['data'] ?? null) ? $payload['data'] : [] as $item) {
                foreach (is_array($item['files'] ?? null) ? $item['files'] : [] as $file) {
                    if (!is_array($file) || empty($file['path']) || in_array((string) $file['path'], $existingFilePaths, true)) continue;
                    $fileStmt->execute([$reportId, (string) $file['path'], (string) ($file['type'] ?? 'file'), (string) ($item['label'] ?? $item['key'] ?? 'Adjunto')]);
                }
            }
            $pdo->commit();
            return ['status' => 'submitted', 'report_id' => $reportId];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            return ['_error' => 'No se pudo enviar el parte libre. Conserva los datos e inténtalo de nuevo.', '_status' => 500];
        }
    }

    $planId = $taskId($payload);
    if ($planId <= 0 || !$isMember($planId)) {
        return ['_error' => 'Esta tarea no está asignada a tu usuario.', '_status' => 403];
    }

    if ($operation === 'task') {
        $planStmt = $pdo->prepare('SELECT id, plan_date, title, notes, status, execution_outcome FROM work_route_plans WHERE id = ? LIMIT 1');
        $planStmt->execute([$planId]);
        $plan = $planStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $pointStmt = $pdo->prepare('
            SELECT p.id, p.title, p.address, p.lat, p.lng, p.priority, p.status, p.sort_order, p.marker_icon, p.marker_color,
                   c.name AS client_name, c.email AS client_email, c.phone AS client_phone
            FROM work_route_plan_points p
            LEFT JOIN clients c ON c.id = p.client_id
            WHERE p.plan_id = ?
            ORDER BY p.sort_order ASC, p.id ASC
        ');
        $pointStmt->execute([$planId]);
        $formStmt = $pdo->prepare('
            SELECT a.id, a.point_id, a.scope, a.required, a.template_name_snapshot, a.structure_json_snapshot,
                   p.title AS point_title, p.sort_order AS point_sort_order,
                   d.status AS delivery_status, d.data_json, d.outcome, d.outcome_note, d.returned_note, d.updated_at
            FROM work_route_form_assignments a
            INNER JOIN (
                SELECT MIN(id) AS id
                FROM work_route_form_assignments
                WHERE plan_id = :plan_id_group
                GROUP BY plan_id, point_id, template_id, scope
            ) unique_assignments ON unique_assignments.id = a.id
            LEFT JOIN work_route_plan_points p ON p.id = a.point_id
            LEFT JOIN work_route_form_deliveries d ON d.form_assignment_id = a.id AND d.submitted_by = :delivery_user_id
            WHERE a.plan_id = :plan_id ORDER BY a.scope ASC, a.point_id ASC, a.id ASC
        ');
        $formStmt->execute([':plan_id_group' => $planId, ':plan_id' => $planId, ':delivery_user_id' => $userId]);
        return ['task' => $plan, 'points' => $pointStmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'forms' => $formStmt->fetchAll(PDO::FETCH_ASSOC) ?: []];
    }

    $assignmentId = max(0, (int) ($payload['assignment_id'] ?? 0));
    $assignment = $loadAssignment($assignmentId);
    if (!$assignment || (int) $assignment['plan_id'] !== $planId) {
        return ['_error' => 'El formulario no está asignado a esta tarea.', '_status' => 403];
    }
    if (in_array((string) ($assignment['delivery_status'] ?? ''), ['submitted', 'approved'], true)
        && in_array($operation, ['upload_attachment', 'save_draft', 'submit_delivery'], true)) {
        return ['_error' => 'Este formulario está enviado y no puede modificarse hasta que sea devuelto.', '_status' => 409];
    }
    if ($operation === 'upload_attachment') {
        $filename = trim((string) ($payload['filename'] ?? 'archivo'));
        $mimeType = strtolower(trim((string) ($payload['mime_type'] ?? '')));
        $encoded = (string) ($payload['content_base64'] ?? '');
        $allowed = [
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        ];
        if (!isset($allowed[$mimeType]) || $encoded === '') {
            return ['_error' => 'El tipo de archivo no está permitido.', '_status' => 422];
        }
        $binary = base64_decode($encoded, true);
        if (!is_string($binary) || $binary === '' || strlen($binary) > 8 * 1024 * 1024) {
            return ['_error' => 'El archivo no es válido o supera 8 MB.', '_status' => 422];
        }
        $directory = app_module_upload_dir('work_reports', 'uploads');
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            return ['_error' => 'No se pudo preparar el almacenamiento del archivo.', '_status' => 500];
        }
        $storedName = 'wrm_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mimeType];
        if (file_put_contents($directory . DIRECTORY_SEPARATOR . $storedName, $binary, LOCK_EX) === false) {
            return ['_error' => 'No se pudo guardar el archivo.', '_status' => 500];
        }
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $base = rtrim(dirname(dirname(dirname(dirname($_SERVER['PHP_SELF'] ?? '/api/index.php')))), '/');
        return ['file' => [
            'name' => mb_substr($filename, 0, 120, 'UTF-8'),
            'type' => $mimeType,
            'path' => app_module_upload_relative_dir('work_reports', 'uploads') . '/' . $storedName,
            'url' => $protocol . $host . $base . '/' . app_module_upload_relative_dir('work_reports', 'uploads') . '/' . $storedName,
        ]];
    }
    $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
    if ($operation === 'save_draft') {
        $json = json_encode(array_values($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || strlen($json) > 1000000) {
            return ['_error' => 'El borrador es demasiado grande.', '_status' => 422];
        }
        $stmt = $pdo->prepare($isSqlite
            ? 'INSERT INTO work_route_form_deliveries (form_assignment_id, submitted_by, status, data_json, created_at, updated_at)
                VALUES (:assignment_id, :user_id, \'draft\', :data_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(form_assignment_id, submitted_by) DO UPDATE SET
                  status = CASE WHEN work_route_form_deliveries.status = \'returned\' THEN \'returned\' ELSE \'draft\' END,
                  data_json = excluded.data_json, updated_at = CURRENT_TIMESTAMP'
            : 'INSERT INTO work_route_form_deliveries (form_assignment_id, submitted_by, status, data_json, created_at, updated_at)
                VALUES (:assignment_id, :user_id, \'draft\', :data_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE status = IF(status = \'returned\', \'returned\', \'draft\'), data_json = VALUES(data_json), updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([':assignment_id' => $assignmentId, ':user_id' => $userId, ':data_json' => $json]);
        return ['status' => 'draft_saved'];
    }
    if ($operation !== 'submit_delivery') {
        return ['_error' => 'Operación no disponible.', '_status' => 404];
    }
    $validated = $validateData($assignment, $data);
    if (isset($validated['_error'])) return $validated;
    $outcome = 'completed';
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare($isSqlite
            ? 'INSERT INTO work_route_form_deliveries (form_assignment_id, submitted_by, status, outcome, outcome_note, data_json, submitted_at, created_at, updated_at)
                VALUES (:assignment_id, :user_id, \'submitted\', :outcome, :outcome_note, :data_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON CONFLICT(form_assignment_id, submitted_by) DO UPDATE SET status = \'submitted\',
                  outcome = excluded.outcome, outcome_note = excluded.outcome_note, data_json = excluded.data_json,
                  submitted_at = CURRENT_TIMESTAMP, returned_note = NULL, updated_at = CURRENT_TIMESTAMP'
            : 'INSERT INTO work_route_form_deliveries (form_assignment_id, submitted_by, status, outcome, outcome_note, data_json, submitted_at, created_at, updated_at)
                VALUES (:assignment_id, :user_id, \'submitted\', :outcome, :outcome_note, :data_json, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ON DUPLICATE KEY UPDATE status = \'submitted\', outcome = VALUES(outcome), outcome_note = VALUES(outcome_note), data_json = VALUES(data_json), submitted_at = CURRENT_TIMESTAMP, returned_note = NULL, updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([':assignment_id' => $assignmentId, ':user_id' => $userId, ':outcome' => $outcome, ':outcome_note' => null, ':data_json' => $validated['data_json']]);
        $refreshPoint(!empty($assignment['point_id']) ? (int) $assignment['point_id'] : null);
        $pdo->prepare("UPDATE work_route_plans SET status = 'under_review', execution_outcome = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$outcome, $planId]);
        $pdo->commit();
        return ['status' => 'submitted', 'outcome' => $outcome];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['_error' => 'No se pudo enviar el formulario. Conserva el borrador e inténtalo de nuevo.', '_status' => 500];
    }
};
