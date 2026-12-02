<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$routes = [];
$routesJson = trim((string) ($_POST['routes_json'] ?? ''));
if ($routesJson !== '') {
    $decoded = json_decode($routesJson, true);
    if (is_array($decoded)) {
        foreach ($decoded as $row) {
            $id = strtolower(trim((string) ($row['id'] ?? '')));
            $id = preg_replace('/[^a-z0-9_]+/', '_', $id);
            $id = trim((string) $id, '_');
            $label = trim((string) ($row['label'] ?? ''));
            if ($id === '' || $label === '') {
                continue;
            }
            $routes[$id] = ['id' => $id, 'label' => $label];
        }
    }
}

if (empty($routes)) {
    $routesText = trim((string) ($_POST['routes_text'] ?? ''));
    if ($routesText === '') {
        return ['ok' => false, 'error' => 'Debes indicar al menos una ruta.'];
    }
    $lines = preg_split('/\r\n|\r|\n/', $routesText) ?: [];
    foreach ($lines as $line) {
        $raw = trim((string) $line);
        if ($raw === '') {
            continue;
        }
        $parts = explode('|', $raw, 2);
        $id = strtolower(trim((string) ($parts[0] ?? '')));
        $id = preg_replace('/[^a-z0-9_]+/', '_', $id);
        $id = trim((string) $id, '_');
        $label = trim((string) ($parts[1] ?? ''));
        if ($id === '' || $label === '') {
            continue;
        }
        $routes[$id] = ['id' => $id, 'label' => $label];
    }
}

if (empty($routes)) {
    return ['ok' => false, 'error' => 'No hay rutas válidas para guardar.'];
}

$value = json_encode(array_values($routes), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($value === false) {
    return ['ok' => false, 'error' => 'No se pudo codificar la ruta.'];
}

try {
    $currentRouteIds = [];
    $currentStmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
    $currentStmt->execute([':key' => 'prospects_followup_routes_v1']);
    $currentRaw = $currentStmt->fetchColumn();
    if (is_string($currentRaw) && trim($currentRaw) !== '') {
        $currentDecoded = json_decode($currentRaw, true);
        if (is_array($currentDecoded)) {
            foreach ($currentDecoded as $row) {
                $rid = strtolower(trim((string) ($row['id'] ?? '')));
                $rid = preg_replace('/[^a-z0-9_]+/', '_', $rid);
                $rid = trim((string) $rid, '_');
                if ($rid !== '') {
                    $currentRouteIds[] = $rid;
                }
            }
        }
    }
    if (!empty($currentRouteIds)) {
        $newRouteIds = array_keys($routes);
        $removed = array_values(array_diff($currentRouteIds, $newRouteIds));
        foreach ($removed as $removedStatus) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM prospects WHERE status = :status AND status <> :converted');
            $check->execute([
                ':status' => $removedStatus,
                ':converted' => 'convertido',
            ]);
            $total = (int) ($check->fetchColumn() ?: 0);
            if ($total > 0) {
                return ['ok' => false, 'error' => 'No puedes quitar un estado con prospectos asignados. Muévelos primero en el kanban.'];
            }
        }
    }

    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $stmt = $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES (:key, :value) ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`");
    } else {
        $stmt = $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES (:key, :value) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
    }
    $stmt->execute([
        ':key' => 'prospects_followup_routes_v1',
        ':value' => $value,
    ]);

    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    error_log('Error save_followup_routes prospect: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar las rutas.'];
}
