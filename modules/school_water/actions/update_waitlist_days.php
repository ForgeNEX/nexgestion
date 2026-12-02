<?php
require_once __DIR__ . '/_guard.php';
$guard = school_water_action_bootstrap(__FILE__, ['water_lista_espera.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * HTMX Action: Actualizar días solicitados del alumno en lista de espera
 * @var PDO $pdo
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;

$studentId = (int)($_POST['student_id'] ?? 0);
$daysRaw = $_POST['days'] ?? [];
if (!is_array($daysRaw)) $daysRaw = [];

$validDays = ['L', 'M', 'X', 'J', 'V', 'S'];
$cleanDays = [];
foreach ($daysRaw as $d) {
    $d = strtoupper(trim($d));
    if (in_array($d, $validDays, true)) {
        $cleanDays[] = $d;
    }
}

if ($studentId > 0) {
    try {
        $json = json_encode(array_values($cleanDays));
        $stmt = $pdo->prepare("UPDATE mod_water_students SET requested_days_json = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        $stmt->execute([$json, $studentId]);
        
        $module_action_result = [
            'ok' => true,
            'message' => 'Días solicitados actualizados correctamente. El alumno tendrá más opciones en el próximo cribado.'
        ];
    } catch (Throwable $e) {
        $module_action_result = [
            'ok' => false,
            'error' => 'Error al actualizar: ' . $e->getMessage()
        ];
    }
} else {
    $module_action_result = ['ok' => false, 'error' => 'Alumno inválido.'];
}

return $module_action_result;
