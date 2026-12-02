<?php
require_once __DIR__ . '/_guard.php';
$guard = mascotas_action_bootstrap(__FILE__, ['clientes_peludos_panel.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
ob_start();
error_reporting(0);

$data = [
    'states' => [],
    'tags'   => [],
    'breeds' => [],
];

try {
    /** @var PDO $pdo */
    if (!isset($pdo)) {
        throw new Exception('Database connection not available');
    }

    // Load states
    try {
        $stmt = $pdo->query('SELECT id, name, color, is_default FROM mod_clientes_peludos_states ORDER BY name ASC');
        if ($stmt) {
            $data['states'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (Throwable $e) {
        error_log('Load states error (ignorado): ' . $e->getMessage());
    }

    // Load tags
    try {
        $stmt = $pdo->query('SELECT id, name, color FROM mod_clientes_peludos_tags ORDER BY name ASC');
        if ($stmt) {
            $data['tags'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (Throwable $e) {
        error_log('Load tags error (ignorado): ' . $e->getMessage());
    }

    // Load breeds
    try {
        $stmt = $pdo->query('SELECT id, name FROM mod_clientes_peludos_breeds ORDER BY name ASC');
        if ($stmt) {
            $data['breeds'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (Throwable $e) {
        error_log('Load breeds error (ignorado): ' . $e->getMessage());
    }

} catch (Throwable $e) {
    error_log('Load settings error: ' . $e->getMessage());
}

ob_end_clean();
header('Content-Type: application/json; charset=utf-8');
echo json_encode($data, JSON_UNESCAPED_UNICODE);
exit;
