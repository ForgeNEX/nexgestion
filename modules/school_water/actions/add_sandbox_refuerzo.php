<?php
require_once __DIR__ . '/_guard.php';

$guard = school_water_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}

/**
 * Añadir Profesor de Refuerzo al Sandbox
 * @var PDO $pdo
 */

try {
    $pdo->beginTransaction();

    // Comprobar si ya existe el refuerzo para no duplicarlo
    $stmtCheck = $pdo->query("SELECT COUNT(*) FROM mod_water_sandbox_blocks WHERE staff_user_id = 0");
    if ($stmtCheck->fetchColumn() == 0) {
        $days = ['L', 'M', 'X', 'J', 'V', 'S'];
        $slots = [
            ['16:00:00', '16:45:00'],
            ['16:45:00', '17:30:00'],
            ['17:30:00', '18:15:00'],
            ['18:15:00', '19:00:00'],
            ['19:00:00', '19:45:00'],
            ['19:45:00', '20:30:00']
        ];
        
        $stmtInsert = $pdo->prepare("
            INSERT INTO mod_water_sandbox_blocks 
            (staff_user_id, day_of_week, start_time, end_time, capacity, allowed_categories_json) 
            VALUES (0, ?, ?, ?, 6, '[\"bebe\",\"nino\",\"adolescente\",\"adulto\"]')
        ");
        
        foreach ($days as $day) {
            foreach ($slots as $slot) {
                // Sábados solo por la mañana (ej. 10 a 14)
                if ($day === 'S') {
                    $saturday_slots = [
                        ['10:00:00', '10:45:00'],
                        ['10:45:00', '11:30:00'],
                        ['11:30:00', '12:15:00'],
                        ['12:15:00', '13:00:00'],
                        ['13:00:00', '13:45:00']
                    ];
                    foreach ($saturday_slots as $s_slot) {
                        $stmtInsert->execute([$day, $s_slot[0], $s_slot[1]]);
                    }
                    break; // Solo insertar los del sábado una vez y saltar al siguiente día
                } else {
                    $stmtInsert->execute([$day, $slot[0], $slot[1]]);
                }
            }
        }
        $msg = "Profesor de Refuerzo añadido al Sandbox con éxito. Ejecuta el algoritmo para ver cómo afecta.";
    } else {
        $msg = "El Profesor de Refuerzo ya estaba activo en el Sandbox.";
    }

    $pdo->commit();
    $module_action_result = [
        'ok' => true,
        'message' => $msg
    ];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $module_action_result = [
        'ok' => false,
        'error' => "Error al añadir refuerzo: " . $e->getMessage()
    ];
}

return $module_action_result;
