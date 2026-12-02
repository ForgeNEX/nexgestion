<?php
/**
 * Hook anchor: ai.context.prospect
 *
 * Devuelve un callable que añade contexto del prospecto a las consultas IA
 * orquestadas por el core (resúmenes, redacción asistida, etc.).
 *
 * Firma:
 *   function (int $prospectId, mixed $collector): void
 */
return function (int $prospectId, $collector) {
    if (!is_object($collector) || !method_exists($collector, 'addBlock')) return;
    try {
        /** @var PDO $pdo */
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) return;

        $st = $pdo->prepare("SELECT p.id, p.name, p.company_name, p.email, p.mobile_phone, p.section, p.status, p.lead_score, p.next_action_date,
                                    s.name AS sector
                             FROM mod_gpc_prospects p
                             LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
                             WHERE p.id = ? LIMIT 1");
        $st->execute([$prospectId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return;

        $stH = $pdo->prepare("SELECT event_type, message, created_at FROM mod_gpc_history WHERE prospect_id = ? ORDER BY id DESC LIMIT 5");
        $stH->execute([$prospectId]);
        $events = $stH->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $collector->addBlock([
            'module'  => 'gestion_prospectos_clientes',
            'entity'  => 'prospect',
            'items'   => [
                [
                    'type'       => 'summary',
                    'title'      => 'Ficha de prospecto',
                    'summary'    => "Prospecto {$row['name']} (sector " . ($row['sector'] ?? 'N/D') . "), sección {$row['section']}, score {$row['lead_score']}.",
                    'priority'   => 'high',
                    'tokens_hint'=> 80,
                ],
                [
                    'type'       => 'history',
                    'title'      => 'Últimos eventos',
                    'summary'    => implode(' · ', array_map(fn($e) => "[{$e['event_type']}] {$e['message']}", $events)),
                    'priority'   => 'medium',
                    'tokens_hint'=> 120,
                ],
            ],
        ]);
    } catch (Throwable $e) { /* no romper la cadena IA */ }
};
