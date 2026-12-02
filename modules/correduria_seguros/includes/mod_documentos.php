<?php
/**
 * MOD-09 · GESTIÓN DOCUMENTAL — lógica compartida entre vista, export y bulk.
 * Base del listado: cs_documents d JOIN cs_files f + LEFT JOIN cliente/póliza/
 * siniestro/usuario. El constructor de filtros lo usan vista y doc_export
 * para garantizar el MISMO WHERE.
 */
require_once __DIR__ . '/helpers.php';

/** FROM + JOIN canónico del listado documental. */
function cs_doc_from(): string {
    return 'cs_documents d
            JOIN cs_files f        ON f.id = d.file_id
            LEFT JOIN cs_clients cl ON cl.id = d.client_id
            LEFT JOIN cs_polizas p  ON p.id = d.policy_id
            LEFT JOIN cs_siniestros sx ON sx.id = d.siniestro_id
            LEFT JOIN users u       ON u.id = f.uploaded_by';
}

/**
 * Filtros del listado documental desde GET/POST.
 * Claves: q, tp (tipo doc), cli, pol, sin, cad (prox|cad), from, to.
 * Devuelve [$where, $params, $chips].
 */
function cs_doc_filters(array $src): array {
    $where = ['d.deleted_at IS NULL']; $params = []; $chips = [];
    $q = trim((string)($src['q'] ?? ''));
    if ($q !== '') {
        $where[] = "(f.original_name LIKE ? OR " . cs_sql_name_concat('cl.first_name', 'cl.last_name') . " LIKE ? OR cl.company_name LIKE ? OR p.policy_number LIKE ?)";
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
        $chips[] = ['k' => 'q', 'label' => 'Búsqueda: ' . $q];
    }
    $tp = trim((string)($src['tp'] ?? ''));
    if (isset(cs_document_types()[$tp])) {
        $where[] = 'd.document_type = ?'; $params[] = $tp;
        $chips[] = ['k' => 'tp', 'label' => 'Tipo: ' . cs_document_types()[$tp]['label']];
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
        $px = cs_fetch('cs_polizas', $pol, true);
        $chips[] = ['k' => 'pol', 'label' => 'Póliza: ' . ($px['policy_number'] ?? '#' . $pol)];
    }
    $sin = (int)($src['sin'] ?? 0);
    if ($sin > 0) {
        $where[] = 'd.siniestro_id = ?'; $params[] = $sin;
        $sx = cs_fetch('cs_siniestros', $sin, true);
        $chips[] = ['k' => 'sin', 'label' => 'Siniestro: ' . ($sx['claim_number'] ?? '#' . $sin)];
    }
    $cad = trim((string)($src['cad'] ?? ''));
    if ($cad === 'prox') {
        $where[] = "d.expiry_date IS NOT NULL AND date(d.expiry_date) BETWEEN CURRENT_DATE AND '" . date('Y-m-d', strtotime('+30 days')) . "'";
        $chips[] = ['k' => 'cad', 'label' => 'Caducan en 30 días'];
    } elseif ($cad === 'cad') {
        $where[] = "d.expiry_date IS NOT NULL AND date(d.expiry_date) < CURRENT_DATE";
        $chips[] = ['k' => 'cad', 'label' => 'Caducados'];
    }
    $from = trim((string)($src['from'] ?? ''));
    if ($from !== '') { $where[] = 'date(d.created_at) >= ?'; $params[] = $from; $chips[] = ['k' => 'from', 'label' => 'Subidos desde ' . cs_date_es($from)]; }
    $to = trim((string)($src['to'] ?? ''));
    if ($to !== '') { $where[] = 'date(d.created_at) <= ?'; $params[] = $to; $chips[] = ['k' => 'to', 'label' => 'Subidos hasta ' . cs_date_es($to)]; }
    return [implode(' AND ', $where), $params, $chips];
}

/**
 * Cadena completa de versiones de un documento (raíz + descendientes),
 * ordenada por versión ascendente. Cada fila incluye original_name/size_kb.
 */
function cs_doc_versions(PDO $pdo, int $docId): array {
    // subir hasta la raíz
    $cur = cs_fetch('cs_documents', $docId, true);
    if (!$cur) return [];
    $guard = 0;
    while (!empty($cur['parent_document_id']) && $guard++ < 50) {
        $parent = cs_fetch('cs_documents', (int)$cur['parent_document_id'], true);
        if (!$parent) break;
        $cur = $parent;
    }
    // bajar recogiendo descendientes por niveles
    $all = [];
    $frontier = [(int)$cur['id']];
    $seen = [];
    while ($frontier) {
        $in = implode(',', $frontier);
        $rows = $pdo->query("SELECT d.*, f.original_name, f.size_kb FROM cs_documents d JOIN cs_files f ON f.id = d.file_id
                             WHERE d.id IN ({$in}) OR d.parent_document_id IN ({$in})")->fetchAll();
        $next = [];
        foreach ($rows as $r) {
            $rid = (int)$r['id'];
            if (isset($seen[$rid])) continue;
            $seen[$rid] = true;
            $all[] = $r;
            $next[] = $rid;
        }
        $frontier = array_diff($next, $frontier);
    }
    usort($all, fn($a, $b) => (int)$a['version'] <=> (int)$b['version']);
    return $all;
}
