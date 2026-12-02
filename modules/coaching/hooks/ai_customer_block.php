<?php
/** Bloque IA compacto: contexto de coaching no clínico para un cliente. */
$clientId = (int) ($ai_context_client_id ?? $client_id ?? $clientId ?? $_GET['client_id'] ?? 0);
if ($clientId <= 0 || !($GLOBALS['pdo'] ?? null) instanceof PDO) {
    return;
}
try {
    $stmt = $GLOBALS['pdo']->prepare("SELECT title, coaching_type, status, progress_percent, objective FROM coaching_engagements WHERE client_id = ? AND status != 'closed' ORDER BY updated_at DESC LIMIT 5");
    $stmt->execute([$clientId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($rows) {
        $lines = ['Acompañamientos de coaching no clínico:'];
        foreach ($rows as $row) {
            $lines[] = '- «' . (string) $row['title'] . '»: tipo ' . (string) $row['coaching_type'] . ', estado ' . (string) $row['status'] . ', progreso ' . (int) $row['progress_percent'] . '%. Objetivo: ' . mb_substr((string) ($row['objective'] ?? ''), 0, 180) . '.';
        }
        echo "[Coaching]\n" . implode("\n", $lines) . "\n";
    }
} catch (Throwable $e) {
    // Módulo opcional o no instalado.
}
