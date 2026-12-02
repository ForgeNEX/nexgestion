<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_dashboard.ver'], ['GET', 'POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

$enabled = (string)gpc_get_setting($pdo, 'ai_summary_enabled', '0') === '1';
if (!$enabled) {
    echo '<p class="text-[12px] text-secondary italic">Activa el resumen IA en Configuración → IA para generar este bloque.</p>';
    exit;
}

// Phase 1 stub: redacta un párrafo determinístico con los datos reales del periodo.
try {
    $total = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE created_at >= datetime('now','-30 days')")->fetchColumn();
    $conv  = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'CLIENTS' AND updated_at >= datetime('now','-30 days')")->fetchColumn();
    $fu    = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'FOLLOWUP'")->fetchColumn();
    $top = $pdo->query("SELECT s.name AS sector, COUNT(*) AS n FROM mod_gpc_prospects p LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id WHERE p.created_at >= datetime('now','-30 days') GROUP BY p.sector_id ORDER BY n DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $topSector = $top['sector'] ?? '—';
    $msg = "En los últimos 30 días entraron <strong>$total prospectos</strong>. El sector más activo fue <strong>" . htmlspecialchars($topSector ?: '—', ENT_QUOTES) . "</strong>. Tienes <strong>$fu</strong> en seguimiento y se han convertido <strong>$conv</strong> en cliente.";
    echo "<p>$msg</p>";
    echo "<p class='text-[11px] text-secondary mt-2 italic'>Resumen determinístico de la versión sin proveedor IA. Al conectar un proveedor (OpenAI / Anthropic / Gemini) este bloque pasará a redacción en lenguaje natural enriquecido.</p>";
} catch (Throwable $e) {
    echo '<p class="text-[12px] text-red-700">No se pudo calcular el resumen.</p>';
}
exit;
