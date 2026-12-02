<?php
/** Contexto de discovery para prospectos; no expone datos sensibles. */
$prospectId = (int) ($ai_context_prospect_id ?? $prospect_id ?? $prospectId ?? $_GET['prospect_id'] ?? 0);
if ($prospectId <= 0 || !($GLOBALS['pdo'] ?? null) instanceof PDO) {
    return;
}
try {
    $stmt = $GLOBALS['pdo']->prepare("SELECT title, coaching_type, status, objective FROM coaching_engagements WHERE prospect_id = ? ORDER BY updated_at DESC LIMIT 3");
    $stmt->execute([$prospectId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if ($rows) {
        echo "[Coaching discovery]\n";
        foreach ($rows as $row) {
            echo '- «' . (string) $row['title'] . '»: ' . (string) $row['coaching_type'] . ', ' . (string) $row['status'] . '. ' . mb_substr((string) ($row['objective'] ?? ''), 0, 180) . "\n";
        }
    }
} catch (Throwable $e) {
    // Módulo opcional o no instalado.
}
