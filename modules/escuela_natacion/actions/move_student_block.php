<?php
require_once __DIR__ . '/_guard.php';
$guard = escuela_natacion_action_bootstrap(__FILE__, ['natacion_pool_tetris.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
$sourceEventId = (int) ($_POST['source_event_id'] ?? 0);
$targetEventId = (int) ($_POST['target_event_id'] ?? 0);
$studentId = (int) ($_POST['student_id'] ?? 0);

if ($sourceEventId <= 0 || $targetEventId <= 0 || $studentId <= 0) {
    return ['ok' => false, 'error' => 'Datos inválidos para mover alumno.'];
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
        SELECT id, context, description
        FROM core_calendar_events
        WHERE id = :id
        LIMIT 1
    ");
    $evtStmt->execute([':id' => $sourceEventId]);
    $src = $evtStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $evtStmt->execute([':id' => $targetEventId]);
    $dst = $evtStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    foreach ([$src, $dst] as $evt) {
        if (!$evt || (string) ($evt['context'] ?? '') !== 'module' || strpos((string) ($evt['description'] ?? ''), '[[SWIM_MODULE:escuela_natacion]]') !== 0) {
            return ['ok' => false, 'error' => 'Bloque inválido para Escuela Natación.'];
        }
    }
    $studentStmt = $pdo->prepare("SELECT id, category FROM mod_swim_students WHERE id = :id AND is_active = 1 LIMIT 1");
    $studentStmt->execute([':id' => $studentId]);
    $student = $studentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$student) {
        return ['ok' => false, 'error' => 'Alumno no encontrado o inactivo.'];
    }
    $requiredCategories = $extractAllowed((string) ($dst['description'] ?? ''));
    $capacity = $extractCapacity((string) ($dst['description'] ?? ''));
    $studentCategory = strtolower(trim((string) ($student['category'] ?? '')));
    if (!in_array($studentCategory, $requiredCategories, true)) {
        return ['ok' => false, 'error' => 'Categoría no válida para bloque destino.'];
    }
    if ($capacity > 0) {
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM mod_swim_block_students WHERE calendar_event_id = :event_id");
        $countStmt->execute([':event_id' => $targetEventId]);
        $currentCount = (int) $countStmt->fetchColumn();
        if ($currentCount >= $capacity) {
            return ['ok' => false, 'error' => 'Bloque destino lleno: capacidad máxima alcanzada.'];
        }
    }

    $pdo->beginTransaction();
    $del = $pdo->prepare("DELETE FROM mod_swim_block_students WHERE calendar_event_id = :event_id AND student_id = :student_id");
    $del->execute([':event_id' => $sourceEventId, ':student_id' => $studentId]);

    $ins = $pdo->prepare("
        INSERT INTO mod_swim_block_students (calendar_event_id, student_id, created_by_user_id, created_at)
        VALUES (:event_id, :student_id, :created_by_user_id, CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE created_by_user_id = VALUES(created_by_user_id)
    ");
    if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $ins = $pdo->prepare("
            INSERT INTO mod_swim_block_students (calendar_event_id, student_id, created_by_user_id, created_at)
            VALUES (:event_id, :student_id, :created_by_user_id, CURRENT_TIMESTAMP)
            ON CONFLICT(calendar_event_id, student_id) DO NOTHING
        ");
    }
    $ins->execute([
        ':event_id' => $targetEventId,
        ':student_id' => $studentId,
        ':created_by_user_id' => (int) ($_SESSION['user_id'] ?? 0) ?: null,
    ]);
    $pdo->commit();
    return ['ok' => true, 'message' => 'Alumno movido de bloque.'];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion move_student_block error: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo mover el alumno de bloque.'];
}
