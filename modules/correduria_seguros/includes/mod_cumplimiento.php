<?php
/**
 * MOD-16 · CUMPLIMIENTO — lógica compartida entre vista, export y otros módulos.
 * Convención del CRM: cada módulo define su constructor de filtros y helpers
 * propios en includes/mod_<modulo>.php para que listado y export usen
 * EXACTAMENTE el mismo WHERE.
 */
require_once __DIR__ . '/helpers.php';

/**
 * Filtros del listado de documentos de cumplimiento desde GET/POST (alias d).
 * Claves: q (cliente/notas), cli (cliente), pol (póliza), tp (tipo doc),
 * st (estado), fi (con|sin fichero), cad (prox|cad|alerta).
 * Devuelve [$where, $params, $chips].
 */
function cs_cum_filters(array $src): array {
    $where = ['1=1']; $params = []; $chips = [];

    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(d.client_name_cache LIKE ? OR d.notes LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $cli = (int)($src['cli'] ?? 0);
    if ($cli > 0) {
        $where[] = 'd.client_id = ?'; $params[] = $cli;
        $c = cs_fetch('cs_clients', $cli, true);
        $chips[] = ['k' => 'cli', 'label' => 'Cliente: ' . ($c ? cs_client_name($c) : '#' . $cli)];
    }
    $pol = (int)($src['pol'] ?? 0);
    if ($pol > 0) {
        $where[] = 'd.policy_id = ?'; $params[] = $pol;
        $p = cs_fetch('cs_polizas', $pol, true);
        $chips[] = ['k' => 'pol', 'label' => 'Póliza: ' . ($p ? $p['policy_number'] : '#' . $pol)];
    }
    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_compliance_types()[$tp])) {
        $where[] = 'd.doc_type = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_compliance_types()[$tp]];
    }
    $st = trim((string)($src['st'] ?? ''));
    if (isset(cs_compliance_statuses()[$st])) {
        $where[] = 'd.status = ?'; $params[] = $st;
        $chips[] = ['k' => 'st', 'label' => 'Estado: ' . cs_compliance_statuses()[$st]['label']];
    }
    $fi = trim((string)($src['fi'] ?? ''));
    if ($fi === 'con') {
        $where[] = 'd.file_id IS NOT NULL';
        $chips[] = ['k' => 'fi', 'label' => 'Con fichero adjunto'];
    } elseif ($fi === 'sin') {
        $where[] = 'd.file_id IS NULL';
        $chips[] = ['k' => 'fi', 'label' => 'Sin fichero adjunto'];
    }
    $cad = trim((string)($src['cad'] ?? ''));
    if ($cad === 'prox') {
        $where[] = "d.status != 'caducado' AND d.expiry_date IS NOT NULL AND date(d.expiry_date) BETWEEN CURRENT_DATE AND '" . date('Y-m-d', strtotime('+30 days')) . "'";
        $chips[] = ['k' => 'cad', 'label' => 'Caducan en 30 días'];
    } elseif ($cad === 'cad') {
        $where[] = "d.status = 'caducado'";
        $chips[] = ['k' => 'cad', 'label' => 'Caducados'];
    } elseif ($cad === 'alerta') {
        $where[] = "(d.status = 'caducado' OR (d.expiry_date IS NOT NULL AND date(d.expiry_date) <= '" . date('Y-m-d', strtotime('+30 days')) . "'))";
        $chips[] = ['k' => 'cad', 'label' => 'Caducados o caducan en 30 días'];
    }
    if (cs_role() === 'agente') {
        $where[] = 'EXISTS (SELECT 1 FROM cs_clients sc WHERE sc.id = d.client_id AND sc.agent_id = ?)';
        $params[] = cs_agent_id();
    }
    return [implode(' AND ', $where), $params, $chips];
}

/** Icono Lucide por tipo de documento normativo. */
function cs_cum_type_icon(?string $t): string {
    return [
        'cuestionario_necesidades' => 'clipboard-list',
        'documento_adecuacion'     => 'clipboard-check',
        'consentimiento_rgpd'      => 'shield-check',
        'declaracion_salud'        => 'heart-pulse',
        'cuestionario_previo'      => 'list-checks',
        'ipid'                     => 'file-badge',
        'dip'                      => 'file-heart',
        'contrato_mediacion'       => 'file-signature',
        'otros'                    => 'file-text',
    ][$t] ?? 'file-text';
}

/** Chip de tipo de documento normativo con icono (equivalente a cs_type_chip). */
function cs_cum_type_chip(?string $type): string {
    $label = cs_compliance_types()[$type] ?? (string)$type;
    return '<span class="' . s(ui_badge_classes('neutral', 'soft', 'sm')) . ' gap-1.5 whitespace-nowrap">'
         . '<i data-lucide="' . s(cs_cum_type_icon($type)) . '" class="w-3.5 h-3.5 text-indigo-500"></i>'
         . s($label) . '</span>';
}

/**
 * Crea o actualiza el documento consentimiento_rgpd de un cliente.
 * $mode: 'grant' (firmado + signed_date) · 'revoke' (pendiente, sin firma) ·
 * 'request' (entregado + issued_date hoy). Devuelve el id del documento.
 */
function cs_cum_gdpr_doc(int $clientId, string $mode, ?string $date = null): int {
    $pdo  = $GLOBALS['pdo'];
    $date = $date ?: date('Y-m-d');
    $st = $pdo->prepare("SELECT * FROM cs_compliance_docs WHERE client_id = ? AND doc_type = 'consentimiento_rgpd' ORDER BY id DESC LIMIT 1");
    $st->execute([$clientId]);
    $doc = $st->fetch();

    // Un consentimiento ya firmado no se reutiliza al re-solicitar: se abre uno nuevo
    if ($doc && $mode === 'request' && $doc['status'] === 'firmado') $doc = null;

    if ($doc) {
        [$status, $issued, $signed] = match ($mode) {
            'grant'   => ['firmado',   $doc['issued_date'] ?: $date, $date],
            'revoke'  => ['pendiente', $doc['issued_date'], null],
            default   => ['entregado', $date, null],
        };
        $pdo->prepare("UPDATE cs_compliance_docs SET status = ?, issued_date = ?, signed_date = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([$status, $issued, $signed, (int)$doc['id']]);
        cs_audit('cumplimiento', (int)$doc['id'], 'editar', 'status', $doc['status'], $status);
        return (int)$doc['id'];
    }

    $client = cs_fetch('cs_clients', $clientId, true);
    [$status, $issued, $signed] = match ($mode) {
        'grant'  => ['firmado',   $date, $date],
        'revoke' => ['pendiente', null, null],
        default  => ['entregado', $date, null],
    };
    $pdo->prepare("INSERT INTO cs_compliance_docs (client_id, client_name_cache, doc_type, status, issued_date, signed_date)
                   VALUES (?,?,'consentimiento_rgpd',?,?,?)")
        ->execute([$clientId, $client ? cs_client_name($client) : null, $status, $issued, $signed]);
    $id = (int)$pdo->lastInsertId();
    cs_audit('cumplimiento', $id, 'crear', null, null, 'Consentimiento RGPD (' . $status . ')');
    return $id;
}
