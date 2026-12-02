<?php
/**
 * MOD-12 · FACTURACIÓN — lógica compartida entre listado, detalle y export.
 */
require_once __DIR__ . '/helpers.php';

/**
 * Filtros del listado de facturas desde GET/POST (alias f = cs_facturas).
 * Claves: st (tab estado: pendientes|pagadas|vencidas|anuladas|todas), q,
 * cli (cliente), pol (póliza), ag (agente), tp (tipo factura), met (método),
 * pm (YYYY-MM sobre fecha de emisión). Devuelve [$where,$params,$chips].
 */
function cs_fac_filters(array $src): array {
    $where = ['f.deleted_at IS NULL']; $params = []; $chips = [];

    $st = (string)($src['st'] ?? 'pendientes');
    if ($st === 'pendientes')      { $where[] = "f.status IN ('pendiente','fraccionada')"; }
    elseif ($st === 'pagadas')     { $where[] = "f.status = 'pagada'"; }
    elseif ($st === 'vencidas')    { $where[] = "f.status = 'vencida'"; }
    elseif ($st === 'anuladas')    { $where[] = "f.status = 'anulada'"; }
    // 'todas' → sin filtro de estado

    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(f.invoice_number LIKE ? OR f.client_name_cache LIKE ? OR f.concept LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $cli = (int)($src['cli'] ?? 0);
    if ($cli > 0) {
        $where[] = 'f.client_id = ?'; $params[] = $cli;
        $c = cs_fetch('cs_clients', $cli, true);
        $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . ($c ? cs_client_name($c) : '#' . $cli)];
    }
    $pol = (int)($src['pol'] ?? 0);
    if ($pol > 0) {
        $where[] = 'f.policy_id = ?'; $params[] = $pol;
        $p = cs_fetch('cs_polizas', $pol, true);
        $chips[] = ['k' => 'pol', 'label' => 'Póliza: ' . ($p['policy_number'] ?? '#' . $pol)];
    }
    $ag = (int)($src['ag'] ?? 0);
    if ($ag > 0) {
        $where[] = 'f.agent_id = ?'; $params[] = $ag;
        $a = cs_fetch('cs_agents', $ag, true);
        $chips[] = ['k' => 'ag', 'label' => 'Agente: ' . ($a ? cs_agent_name($a) : '#' . $ag)];
    }
    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_invoice_types()[$tp])) {
        $where[] = 'f.invoice_type = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_invoice_types()[$tp]['label']];
    }
    $met = trim((string)($src['met'] ?? ''));
    if (isset(cs_payment_methods()[$met])) {
        $where[] = 'f.payment_method = ?'; $params[] = $met;
        $chips[] = ['k' => 'met', 'label' => 'Pago: ' . cs_payment_methods()[$met]];
    }
    $pm = trim((string)($src['pm'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}$/', $pm)) {
        $where[] = "substr(f.issue_date, 1, 7) = ?"; $params[] = $pm;
        $chips[] = ['k' => 'pm', 'label' => 'Emisión: ' . date('m/Y', strtotime($pm . '-01'))];
    }
    // Ámbito por rol: el agente solo ve su facturación
    if (cs_role() === 'agente') { $where[] = 'f.agent_id = ?'; $params[] = cs_agent_id(); }

    return [implode(' AND ', $where), $params, $chips];
}

/**
 * Si todos los plazos de una factura fraccionada están pagados, marca la
 * factura como pagada (paid_at = fecha del último plazo). Devuelve true si
 * la factura quedó saldada.
 */
function cs_fac_sync_installments(PDO $pdo, int $facturaId): bool {
    $st = $pdo->prepare("SELECT COUNT(*) AS total,
                                SUM(CASE WHEN status = 'pagado' THEN 1 ELSE 0 END) AS pagados,
                                MAX(paid_at) AS last_paid
                         FROM cs_factura_pagos WHERE factura_id = ?");
    $st->execute([$facturaId]);
    $r = $st->fetch();
    if (!$r || (int)$r['total'] === 0) return false;
    if ((int)$r['total'] === (int)$r['pagados']) {
        $pdo->prepare("UPDATE cs_facturas SET status = 'pagada', paid_at = ?, updated_at = CURRENT_TIMESTAMP
                       WHERE id = ? AND status != 'anulada'")
            ->execute([$r['last_paid'] ?: date('Y-m-d'), $facturaId]);
        cs_audit('facturacion', $facturaId, 'cambiar_estado', 'status', 'fraccionada', 'pagada');
        return true;
    }
    return false;
}
