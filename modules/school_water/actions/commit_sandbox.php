<?php
require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_cribado.consolidar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * HTMX Action: Consolidar Sandbox a Producción
 * @var PDO $pdo
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;

$weekDateStr = trim($_POST['week_date'] ?? date('Y-m-d', strtotime('next monday')));
$baseDate = new DateTimeImmutable($weekDateStr);
$weekStart = $baseDate->modify('monday this week');

try {
    $pdo->beginTransaction();

    // Obtener asignaciones del sandbox junto con los bloques
    $stmt = $pdo->query("
        SELECT a.student_id, b.id as sandbox_block_id, b.staff_user_id, b.day_of_week, b.start_time, b.end_time, b.capacity, b.allowed_categories_json 
        FROM mod_water_sandbox_assignments a
        JOIN mod_water_sandbox_blocks b ON a.sandbox_block_id = b.id
    ");
    $assignments = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    // Agrupar por bloque para crearlos primero
    $blocksMap = [];
    foreach ($assignments as $ass) {
        $bId = $ass['sandbox_block_id'];
        if (!isset($blocksMap[$bId])) {
            $blocksMap[$bId] = [
                'staff_user_id' => $ass['staff_user_id'],
                'day_of_week' => $ass['day_of_week'],
                'start_time' => $ass['start_time'],
                'end_time' => $ass['end_time'],
                'capacity' => $ass['capacity'],
                'allowed_categories_json' => $ass['allowed_categories_json'],
                'students' => []
            ];
        }
        $blocksMap[$bId]['students'][] = $ass['student_id'];
    }

    $daysMap = ['L' => 0, 'M' => 1, 'X' => 2, 'J' => 3, 'V' => 4, 'S' => 5, 'D' => 6];
    $createdBlocksCount = 0;
    $assignedStudentsCount = 0;

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    foreach ($blocksMap as $bId => $block) {
        if ((int)$block['staff_user_id'] === 0) {
            throw new RuntimeException('La propuesta contiene una columna sin profesor CRM asignado.');
        }
        $dayOffset = $daysMap[$block['day_of_week']] ?? 0;
        $eventDate = $weekStart->modify("+{$dayOffset} days")->format('Y-m-d');
        
        $startTs = strtotime($eventDate . ' ' . $block['start_time']);
        $endTs = strtotime($eventDate . ' ' . $block['end_time']);

        $availability = $pdo->prepare('SELECT 1 FROM mod_water_teacher_availability WHERE user_id = :user_id AND day_of_week = :day AND is_active = 1 AND valid_from <= :event_date AND (valid_until IS NULL OR valid_until >= :event_date) AND start_time <= :start_time AND end_time >= :end_time LIMIT 1');
        $availability->execute([':user_id' => (int) $block['staff_user_id'], ':day' => $dayOffset + 1, ':event_date' => $eventDate, ':start_time' => (string) $block['start_time'], ':end_time' => (string) $block['end_time']]);
        if (!$availability->fetchColumn()) {
            throw new RuntimeException('La disponibilidad del profesorado ha cambiado; recalcula la propuesta.');
        }
        
        $allowedCats = json_decode($block['allowed_categories_json'] ?: '[]', true);
        if (empty($allowedCats)) $allowedCats = ['nino']; // fallback
        
        $description = '[[WATER_MODULE:school_water]]'
            . "\n" . '[[WATER_ALLOWED:' . implode(',', $allowedCats) . ']]'
            . "\n" . '[[WATER_CAPACITY:' . $block['capacity'] . ']]';

        // Intentar insertar evento en calendario
        $stmtEvent = $pdo->prepare("
            INSERT INTO core_calendar_events (
                event_type, title, description, location, start_at, end_at, all_day, color, status,
                owner_user_id, context, context_id, notify_policy, created_at, updated_at
            ) VALUES (
                'meeting', 'Bloque Natación (Consolidado)', :description, 'Piscina', :start_at, :end_at, 0, 'indigo', 'active',
                :owner_user_id, 'module', 0, 'staff_only', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");
        
        $stmtEvent->execute([
            ':description' => $description,
            ':start_at' => date('Y-m-d H:i:s', $startTs),
            ':end_at' => date('Y-m-d H:i:s', $endTs),
            ':owner_user_id' => $block['staff_user_id']
        ]);
        
        $eventId = (int)$pdo->lastInsertId();
        if ($eventId > 0) {
            $createdBlocksCount++;
            // Asignar alumnos
            $studentInsertSql = $driver === 'sqlite'
                ? 'INSERT OR IGNORE INTO mod_water_block_students (calendar_event_id, student_id) VALUES (?, ?)'
                : 'INSERT IGNORE INTO mod_water_block_students (calendar_event_id, student_id) VALUES (?, ?)';
            $stmtStudent = $pdo->prepare($studentInsertSql);
            foreach ($block['students'] as $studentId) {
                $stmtStudent->execute([$eventId, $studentId]);
                $assignedStudentsCount++;
            }
        }
    }

    // Opcional: Limpiar el Sandbox después de consolidar
    // $pdo->exec("DELETE FROM mod_water_sandbox_assignments");
    // $pdo->exec("DELETE FROM mod_water_sandbox_blocks");

    $pdo->commit();
    $module_action_result = [
        'ok' => true,
        'message' => "Consolidación exitosa: {$createdBlocksCount} bloques creados y {$assignedStudentsCount} alumnos ubicados."
    ];

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $module_action_result = [
        'ok' => false,
        'error' => "Error en la consolidación: " . $e->getMessage()
    ];
}

return $module_action_result;
