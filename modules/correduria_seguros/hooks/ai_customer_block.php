<?php
/**
 * CORREDURÍA · Hook ai.context.customer — resumen de negocio del asegurado
 * para el contexto de IA del core: cartera, vencimientos, siniestros abiertos,
 * recibos pendientes y acción recomendada.
 *
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el fichero DEVUELVE un callable.
 * El core lo invoca con (int $clientId, $collector); si el colector expone
 * addBlock() se registra el bloque ahí y, en cualquier caso, se devuelve el
 * texto plano compacto ('' si el cliente no pertenece a este módulo).
 */
return static function (int $clientId = 0, mixed $collector = null): string {
    $emit = static function (string $text) use ($collector): string {
        if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
            $collector->addBlock([
                'module' => 'correduria_seguros',
                'entity' => 'customer',
                'items'  => [[
                    'type'        => 'external.summary',
                    'title'       => 'Correduría de seguros',
                    'summary'     => $text,
                    'priority'    => 'medium',
                    'tokens_hint' => (int) ceil(strlen($text) / 4),
                ]],
            ]);
        }
        return $text;
    };

    try {
        require_once __DIR__ . '/../includes/helpers.php';

        $cid = $clientId > 0 ? $clientId : (int) ($_GET['client_id'] ?? 0);
        if ($cid <= 0) return '';
        $cli = cs_fetch('cs_clients', $cid);
        if (!$cli) return '';

        $pdo = $GLOBALS['pdo'];

        $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(premium_annual),0) FROM cs_polizas
                             WHERE client_id = ? AND deleted_at IS NULL AND status = 'activa'");
        $st->execute([$cid]);
        [$nAct, $prima] = array_values($st->fetch(PDO::FETCH_NUM) ?: [0, 0]);

        $limit = date('Y-m-d', strtotime('+60 days'));
        $st = $pdo->prepare("SELECT policy_number, insurance_type, end_date FROM cs_polizas
                             WHERE client_id = ? AND deleted_at IS NULL AND status = 'activa' AND end_date <= ?
                             ORDER BY end_date ASC LIMIT 3");
        $st->execute([$cid, $limit]);
        $vencen = $st->fetchAll();

        $open = "'" . implode("','", cs_claim_open_states()) . "'";
        $st = $pdo->prepare("SELECT claim_number, status, incident_date FROM cs_siniestros
                             WHERE client_id = ? AND deleted_at IS NULL AND status IN ({$open})
                             ORDER BY incident_date DESC LIMIT 3");
        $st->execute([$cid]);
        $siniestros = $st->fetchAll();

        $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(total),0) FROM cs_facturas
                             WHERE client_id = ? AND deleted_at IS NULL AND status IN ('pendiente','vencida')");
        $st->execute([$cid]);
        [$nFactPend, $impPend] = array_values($st->fetch(PDO::FETCH_NUM) ?: [0, 0]);

        $tipos  = cs_insurance_types();
        $claims = cs_claim_statuses();

        $out = 'Correduría — ' . cs_client_name($cli) . ": {$nAct} póliza(s) activa(s), prima anual " . cs_money($prima) . ".\n";
        foreach ($vencen as $p) {
            $out .= '- Vence ' . cs_date_es($p['end_date']) . ': ' . $p['policy_number']
                  . ' (' . ($tipos[$p['insurance_type']]['label'] ?? $p['insurance_type']) . ") — gestionar renovación.\n";
        }
        foreach ($siniestros as $s) {
            $out .= '- Siniestro abierto ' . $s['claim_number'] . ' ('
                  . ($claims[$s['status']]['label'] ?? $s['status']) . ', ocurrido ' . cs_date_es($s['incident_date']) . ").\n";
        }
        if ((int)$nFactPend > 0) {
            $out .= "- Recibos pendientes de cobro: {$nFactPend} por " . cs_money($impPend) . ".\n";
        }
        if (!$vencen && !$siniestros && (int)$nFactPend === 0) {
            $out .= "- Sin vencimientos próximos, siniestros abiertos ni recibos pendientes.\n";
        } else {
            $next = $vencen ? 'contactar para renovar antes del vencimiento'
                  : ($siniestros ? 'hacer seguimiento del siniestro abierto' : 'reclamar el cobro pendiente');
            $out .= '- Acción recomendada: ' . $next . ".\n";
        }
        return $emit($out);
    } catch (Throwable $e) {
        return '';
    }
};
