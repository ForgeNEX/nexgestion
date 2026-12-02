<?php
/**
 * Grupo Huerta · hook ai.context.customer — aporta contexto de reformas al asistente
 * IA del core cuando éste responde sobre un cliente: obras, presupuestos
 * y cobros pendientes. Devuelve texto plano (contrato del hook).
 */
$hookTexto = static function (int $clientId): string {
    try {
        $pdo = $GLOBALS['pdo'];
        require_once __DIR__ . '/../includes/engine.php';

        $out = [];
        $st = $pdo->prepare("SELECT numero, nombre, estado, progreso_pct, importe_contratado FROM hue_obras WHERE client_id = ? ORDER BY id DESC LIMIT 5");
        $st->execute([$clientId]);
        foreach ($st->fetchAll() as $o) {
            $out[] = sprintf('Obra %s «%s»: estado %s, progreso %.0f%%, contratado %.2f €.',
                $o['numero'], $o['nombre'], $o['estado'], (float)$o['progreso_pct'], (float)$o['importe_contratado']);
        }
        $st = $pdo->prepare("SELECT numero, tipo_obra, estado, pec FROM hue_presupuestos WHERE client_id = ? ORDER BY id DESC LIMIT 5");
        $st->execute([$clientId]);
        foreach ($st->fetchAll() as $p) {
            $out[] = sprintf('Presupuesto %s (%s): estado %s, PEC %.2f €.', $p['numero'], $p['tipo_obra'], $p['estado'], (float)$p['pec']);
        }
        $st = $pdo->prepare("SELECT t.concepto, t.importe, t.estado, t.fecha_prevista FROM hue_tesoreria t
                              LEFT JOIN hue_obras o ON o.id = t.obra_id
                              WHERE t.tipo = 'cobro' AND t.estado IN ('previsto','vencido') AND (t.client_id = ? OR o.client_id = ?)
                              ORDER BY t.fecha_prevista LIMIT 5");
        $st->execute([$clientId, $clientId]);
        foreach ($st->fetchAll() as $c) {
            $out[] = sprintf('Cobro %s «%s»: %.2f € previsto el %s.', $c['estado'], $c['concepto'], (float)$c['importe'], (string)$c['fecha_prevista']);
        }
        return $out ? "Contexto Grupo Huerta (reformas):\n- " . implode("\n- ", $out) : '';
    } catch (Throwable $e) {
        return '';
    }
};

/*
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el core invoca el callable con
 * (int $clientId, $collector). Si el colector expone addBlock() el bloque se
 * registra ahí; en cualquier caso se devuelve el texto plano de arriba.
 */
return static function (int $clientId = 0, mixed $collector = null) use ($hookTexto): string {
    $text = $clientId > 0 ? $hookTexto($clientId) : '';
    if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
        $collector->addBlock([
            'module' => 'huerta_erp',
            'entity' => 'customer',
            'items'  => [[
                'type'        => 'external.summary',
                'title'       => 'Grupo Huerta · Reformas',
                'summary'     => $text,
                'priority'    => 'medium',
                'tokens_hint' => (int) ceil(strlen($text) / 4),
            ]],
        ]);
    }
    return $text;
};
