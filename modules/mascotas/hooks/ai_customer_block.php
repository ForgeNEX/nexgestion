<?php
return static function (int $clientId, mixed $collector): void {
    if (!is_object($collector) || !method_exists($collector, 'addBlock') || $clientId <= 0) {
        return;
    }

    $pdo = null;
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $pdo = $GLOBALS['pdo'];
    } else {
        $dbPath = dirname(__DIR__, 3) . '/db.php';
        if (is_file($dbPath)) {
            require_once $dbPath;
            if (isset($pdo) && $pdo instanceof PDO) {
                $GLOBALS['pdo'] = $pdo;
            }
        }
    }
    if (!($pdo instanceof PDO)) {
        return;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'activo' THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN medical_alert IS NOT NULL AND TRIM(medical_alert) <> '' THEN 1 ELSE 0 END) AS alertas
             FROM mod_clientes_peludos_pets
             WHERE client_id = :client_id"
        );
        $stmt->execute([':client_id' => $clientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total = (int) ($row['total'] ?? 0);
        if ($total <= 0) {
            return;
        }

        $collector->addBlock([
            'module' => 'clientes_peludos',
            'entity' => 'customer',
            'items' => [[
                'type' => 'external.summary',
                'title' => 'Expediente peludo',
                'summary' => 'Mascotas: ' . $total . ' · Activas: ' . (int) ($row['activos'] ?? 0) . ' · Alertas médicas: ' . (int) ($row['alertas'] ?? 0),
                'priority' => 'medium',
                'tokens_hint' => 24,
            ]],
        ]);
    } catch (Throwable $e) {
    }
};
