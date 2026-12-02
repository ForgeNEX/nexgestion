<?php
/** MOD-14 · AGENTES — lógica compartida (ranking y rendimiento). */
require_once __DIR__ . '/helpers.php';

/**
 * Ranking mensual: pólizas nuevas, prima generada, % renovación y comisión
 * por agente para el periodo 'YYYY-MM'. Ordenado por prima nueva desc.
 */
function cs_age_ranking(PDO $pdo, string $period): array {
    [$y, $m] = array_map('intval', explode('-', $period));
    $from = sprintf('%04d-%02d-01', $y, $m);
    $to   = date('Y-m-t', strtotime($from));
    $out = [];
    foreach ($pdo->query('SELECT * FROM cs_agents WHERE deleted_at IS NULL ORDER BY first_name') as $a) {
        $id = (int)$a['id'];
        $npolTotal = (int)$pdo->query("SELECT COUNT(*) FROM cs_polizas WHERE agent_id = {$id} AND deleted_at IS NULL AND status = 'activa'")->fetchColumn();
        $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(premium_annual),0) FROM cs_polizas
                             WHERE agent_id = ? AND deleted_at IS NULL AND date(created_at) BETWEEN ? AND ?");
        $st->execute([$id, $from, $to]);
        [$npolNew, $premiumNew] = $st->fetch(PDO::FETCH_NUM);
        $st = $pdo->prepare("SELECT
                SUM(CASE WHEN status = 'renovado' THEN 1 ELSE 0 END),
                SUM(CASE WHEN status IN ('renovado','cancelado','no_renovado') THEN 1 ELSE 0 END)
                FROM cs_renovaciones WHERE agent_id = ? AND date(updated_at) BETWEEN ? AND ?");
        $st->execute([$id, $from, $to]);
        [$ren, $renTotal] = $st->fetch(PDO::FETCH_NUM);
        $st = $pdo->prepare('SELECT COALESCE(SUM(commission_amount),0) FROM cs_comisiones WHERE agent_id = ? AND period_month = ? AND period_year = ?');
        $st->execute([$id, $m, $y]);
        $commission = (float)$st->fetchColumn();
        $out[] = [
            'id' => $id, 'name' => cs_agent_name($a), 'monthly_target' => $a['monthly_target'],
            'npol_total' => $npolTotal, 'npol_new' => (int)$npolNew, 'premium_new' => (float)$premiumNew,
            'renewal_rate' => $renTotal > 0 ? round($ren / $renTotal * 100, 1) : null,
            'commission' => $commission,
        ];
    }
    usort($out, fn($a, $b) => $b['premium_new'] <=> $a['premium_new']);
    return $out;
}
