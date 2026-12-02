<?php
/**
 * NEX Obras · gob_seguimientos — Listado bajo demanda de OPORTUNIDADES ESTANCADAS
 * (etapa_desde supera el umbral configurable gob_pipeline_dias_estancado, por
 * defecto 21 días — el mismo valor que ya pintaba el borde ámbar de la card).
 * Solo oportunidades ABIERTAS. Ordenado por días en la etapa, descendente.
 * Devuelve JSON: {ok:true, dias:<umbral>, rows:[...]}
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_seguimientos_action_bootstrap(__FILE__, ['gobs_pipeline.ver'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

try {
    $pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
    if (!$pdo instanceof PDO) return gob_action_respond(['ok' => false, 'msg' => 'Sin conexión a la base de datos.', 'type' => 'error']);

    $dias = gobs_pipeline_dias_estancado();
    $etapas = gobs_etapas_pipeline();
    $usersOpt = gob_users_options();

    $st = $pdo->query("SELECT o.id, o.nombre, o.importe_estimado, o.etapa, o.etapa_desde, o.agente_id, o.tipo_pipeline,
                               c.name AS cliente, l.nombre AS lead_nombre
                          FROM gob_oportunidades o
                          LEFT JOIN clients c ON c.id = o.client_id
                          LEFT JOIN gob_leads l ON l.id = o.lead_id
                         WHERE o.estado = 'abierta'");
    $rows = [];
    $hoy = time();
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $desde = strtotime((string)$o['etapa_desde']) ?: $hoy;
        $diasEtapa = max(0, (int)floor(($hoy - $desde) / 86400));
        if ($diasEtapa <= $dias) continue;
        $rows[] = [
            'id' => (int)$o['id'],
            'nombre' => (string)$o['nombre'],
            'cliente' => $o['cliente'] ?: ($o['lead_nombre'] ?: '—'),
            'etapa' => $etapas[$o['etapa']]['label'] ?? (string)$o['etapa'],
            'dias' => $diasEtapa,
            'agente' => $usersOpt[(int)$o['agente_id']] ?? 'Sin asignar',
            'importe' => gob_money($o['importe_estimado']),
            'pipeline' => gobs_tipos_pipeline()[$o['tipo_pipeline']]['label'] ?? (string)$o['tipo_pipeline'],
        ];
    }
    usort($rows, fn($a, $b) => $b['dias'] <=> $a['dias']);
} catch (Throwable $e) {
    return gob_action_respond(['ok' => false, 'msg' => 'Error al calcular estancadas: ' . $e->getMessage(), 'type' => 'error']);
}

return gob_action_respond(['ok' => true, 'dias' => $dias, 'rows' => $rows]);
