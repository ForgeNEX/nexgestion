<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__, ['natacion_pool_tetris.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$eventId = (int) ($_POST['event_id'] ?? 0);
$studentId = (int) ($_POST['student_id'] ?? 0);
$createdBy = (int) ($_SESSION['user_id'] ?? 0);

if ($eventId <= 0 || $studentId <= 0) {
    return ['ok' => false, 'error' => 'Datos inválidos para asignar alumno.'];
}

try {
    $extractCategory = static function (string $desc): string {
        if (preg_match('/\[\[SWIM_CATEGORY:([a-z_]+)\]\]/i', $desc, $m) === 1) {
            return strtolower(trim((string) ($m[1] ?? '')));
        }
        return '';
    };
    $extractAllowed = static function (string $desc) use ($extractCategory): array {
        if (preg_match('/\[\[SWIM_ALLOWED:([a-z_,]+)\]\]/i', $desc, $m) === 1) {
            $vals = array_filter(array_map(static fn ($v) => strtolower(trim((string) $v)), explode(',', (string) ($m[1] ?? ''))));
            return array_values(array_unique($vals));
        }
        $legacy = $extractCategory($desc);
        return $legacy !== '' ? [$legacy] : ['nino'];
    };
    $extractCapacity = static function (string $desc): int {
        if (preg_match('/\[\[SWIM_CAPACITY:(\d+)\]\]/i', $desc, $m) === 1) {
            return max(1, min(50, (int) ($m[1] ?? 0)));
        }
        return 0;
    };
    $evtStmt = $pdo->prepare("
        SELECT id, context, description, start_at as start_date, end_at as end_date, owner_user_id as user_id
        FROM core_calendar_events
        WHERE id = :id
        LIMIT 1
    ");
    $evtStmt->execute([':id' => $eventId]);
    $evt = $evtStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$evt) {
        return ['ok' => false, 'error' => 'Bloque no encontrado.'];
    }
    if ((string) ($evt['context'] ?? '') !== 'module' || strpos((string) ($evt['description'] ?? ''), '[[SWIM_MODULE:escuela_natacion]]') !== 0) {
        return ['ok' => false, 'error' => 'Bloque inválido para Escuela Natación.'];
    }

    $studentStmt = $pdo->prepare("
        SELECT id, category, requested_days_json
        FROM mod_swim_students
        WHERE id = :id AND is_active = 1
        LIMIT 1
    ");
    $studentStmt->execute([':id' => $studentId]);
    $student = $studentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$student) {
        return ['ok' => false, 'error' => 'Alumno no encontrado o inactivo.'];
    }
    $requiredCategories = $extractAllowed((string) ($evt['description'] ?? ''));
    $capacity = $extractCapacity((string) ($evt['description'] ?? ''));
    $studentCategory = strtolower(trim((string) ($student['category'] ?? '')));
    if (!in_array($studentCategory, $requiredCategories, true)) {
        return ['ok' => false, 'error' => 'Categoría no válida para este bloque.'];
    }
    $existsStmt = $pdo->prepare("SELECT id FROM mod_swim_block_students WHERE calendar_event_id = :event_id AND student_id = :student_id LIMIT 1");
    $existsStmt->execute([':event_id' => $eventId, ':student_id' => $studentId]);
    $alreadyAssigned = (bool) $existsStmt->fetch(PDO::FETCH_ASSOC);
    if (!$alreadyAssigned && $capacity > 0) {
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_block_students WHERE calendar_event_id = :event_id");
        $countStmt->execute([':event_id' => $eventId]);
        $currentCount = (int) $countStmt->fetchColumn();
        if ($currentCount >= $capacity) {
            return ['ok' => false, 'error' => 'Bloque lleno: capacidad máxima alcanzada.'];
        }
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_swim_block_students (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                calendar_event_id INTEGER NOT NULL,
                student_id INTEGER NOT NULL,
                created_by_user_id INTEGER NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(calendar_event_id, student_id)
            )
        ");
        $stmt = $pdo->prepare("
            INSERT INTO mod_swim_block_students (calendar_event_id, student_id, created_by_user_id, created_at)
            VALUES (:calendar_event_id, :student_id, :created_by_user_id, CURRENT_TIMESTAMP)
            ON CONFLICT(calendar_event_id, student_id) DO NOTHING
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS mod_swim_block_students (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                calendar_event_id INT UNSIGNED NOT NULL,
                student_id BIGINT UNSIGNED NOT NULL,
                created_by_user_id INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_mod_swim_block_students (calendar_event_id, student_id),
                INDEX idx_mod_swim_block_students_event (calendar_event_id),
                INDEX idx_mod_swim_block_students_student (student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $stmt = $pdo->prepare("
            INSERT INTO mod_swim_block_students (calendar_event_id, student_id, created_by_user_id, created_at)
            VALUES (:calendar_event_id, :student_id, :created_by_user_id, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE created_by_user_id = VALUES(created_by_user_id)
        ");
    }

    $stmt->execute([
        ':calendar_event_id' => $eventId,
        ':student_id' => $studentId,
        ':created_by_user_id' => $createdBy > 0 ? $createdBy : null,
    ]);

    // LÓGICA DE BLOQUEO POR FRECUENCIA SEMANAL (Reflejo en días homólogos)
    $reqDays = json_decode((string)($student['requested_days_json'] ?? '[]'), true) ?: [];
    $dayMap = ['L'=>1, 'M'=>2, 'X'=>3, 'J'=>4, 'V'=>5, 'S'=>6, 'D'=>7];
    if (count($reqDays) > 1) {
        try {
            $currentDt = new DateTime($evt['start_date']);
            $currentD = (int) $currentDt->format('N');
            foreach ($reqDays as $rDay) {
                $n = $dayMap[$rDay] ?? null;
                if ($n && $n !== $currentD) {
                    $diff = $n - $currentD;
                    $homologousStart = clone $currentDt;
                    $homologousStart->modify(($diff > 0 ? "+$diff" : "$diff") . " days");
                    $homologousStartStr = $homologousStart->format('Y-m-d H:i:s');
                    
                    $stmtHom = $pdo->prepare("SELECT id FROM core_calendar_events WHERE owner_user_id = ? AND start_at = ? AND context = 'module' AND description LIKE '%[[SWIM_MODULE:escuela_natacion]]%' LIMIT 1");
                    $stmtHom->execute([$evt['user_id'], $homologousStartStr]);
                    $homEvt = $stmtHom->fetch(PDO::FETCH_ASSOC);
                    
                    if ($homEvt) {
                        $stmt->execute([
                            ':calendar_event_id' => $homEvt['id'],
                            ':student_id' => $studentId,
                            ':created_by_user_id' => $createdBy > 0 ? $createdBy : null,
                        ]);
                    }
                }
            }
        } catch (Exception $ex) {
            // Ignorar errores de fechas
        }
    }

    return ['ok' => true, 'message' => 'Alumno asignado al bloque.'];
} catch (Throwable $e) {
    error_log('escuela_natacion assign_student_block error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo asignar el alumno al bloque.'];
}
