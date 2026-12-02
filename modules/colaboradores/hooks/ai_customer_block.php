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

    $rels = [];
    try {
        $st = $pdo->prepare('
            SELECT c.nombre, c.apellidos, c.cargo, c.tipo, r.tipo_relacion, r.estado
            FROM col_clientes_rel r
            JOIN col_colaboradores c ON c.id = r.colaborador_id
            WHERE r.cliente_id = ? AND r.estado = "activo"
            ORDER BY c.nombre
            LIMIT 5
        ');
        $st->execute([$clientId]);
        $rels = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return;
    }

    if (empty($rels)) return;

    $tipoLabels = ['gestor' => 'Gestor', 'proveedor_servicio' => 'Proveedor', 'comercial_asignado' => 'Comercial asignado', 'consultor' => 'Consultor'];
    $items = [];
    foreach ($rels as $r) {
        $nombre = trim(($r['nombre'] ?? '') . ' ' . ($r['apellidos'] ?? ''));
        $items[] = [
            'type'        => 'collaborator.assigned',
            'title'       => $nombre . ' (' . ($tipoLabels[$r['tipo_relacion']] ?? $r['tipo_relacion']) . ')',
            'summary'     => 'Cargo: ' . ($r['cargo'] ?? '') . '. Tipo colaborador: ' . ($r['tipo'] ?? '') . '.',
            'priority'    => 'medium',
            'tokens_hint' => 20,
        ];
    }

    $collector->addBlock([
        'module' => 'colaboradores',
        'entity' => 'customer',
        'items'  => $items,
    ]);
};
