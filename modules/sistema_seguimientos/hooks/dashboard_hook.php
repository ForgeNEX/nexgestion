<?php
/**
 * Hook anchor: dashboard_widgets
 *
 * Inyecta un mini-bloque en el dashboard del CRM con métricas rápidas.
 *
 * Firma:
 *   function (array $stats, array $activeWidgetIds, array $widgetCatalog): void
 */
return function (array $stats, array $activeWidgetIds, array $widgetCatalog) {
    /** @var PDO $pdo */
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) return;
    try {
        $kanban = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'KANBAN'")->fetchColumn();
        $follow = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'FOLLOWUP'")->fetchColumn();
        $over   = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE next_action_date < date('now')")->fetchColumn();
    } catch (Throwable $e) { return; }
    echo '<div data-module-root="gestion_prospectos_clientes" class="text-[11px] text-secondary mt-2">'
       . 'GPC · ' . $kanban . ' en kanban · ' . $follow . ' en seguimiento · ' . $over . ' vencidos'
       . '</div>';
};
