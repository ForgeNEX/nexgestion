<?php
/**
 * Hook: ai_customer_block
 * Inyecta contexto del workflow en el asistente de IA para el cliente.
 */

return function (int $clientId, mixed $collector): void {
    if (!is_object($collector) || !method_exists($collector, 'addBlock') || $clientId <= 0) {
        return;
    }

    // En un entorno real, buscaríamos proyectos reales asociados al $clientId
    // $stmt = $pdo->prepare("SELECT title, status FROM mod_wf_projects WHERE client_id = ?");

    $collector->addBlock([
        'module' => 'workflow_planner',
        'entity' => 'customer',
        'items' => [
            [
                'type' => 'status_summary',
                'title' => 'Validación NexLaunch',
                'summary' => "El cliente tiene 1 proyecto de validación activo (Lanzamiento App). La última fase completada fue 'Market Research'.",
                'priority' => 80,
                'tokens_hint' => 50
            ]
        ]
    ]);
};
