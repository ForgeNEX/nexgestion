<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_prospects.eliminar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * Archiva un prospecto: serializa toda su info + tags + custom + replies en JSON,
 * comprime con gzdeflate y borra el original (history se conserva por auditoría).
 *
 *   POST id=N reason="…"   → un prospecto
 *   POST bulk_old=1        → archiva DISCARDED con updated_at < hace 730 días
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';

$single = (int)gpc_post('id', 0);
$bulk   = (string)gpc_post('bulk_old', '0') === '1';
$reason = trim((string)gpc_post('reason', '')) ?: ($bulk ? 'bulk old discarded >2y' : 'manual');
$userId = (int)($_SESSION['user_id'] ?? 0) ?: null;

$ids = [];
if ($single > 0) {
    $ids = [$single];
} elseif ($bulk) {
    try {
        $st = $pdo->query("SELECT id FROM mod_gpc_prospects WHERE section = 'DISCARDED' AND updated_at < datetime('now', '-730 days') LIMIT 500");
        $ids = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {}
}
if (!$ids) return ['ok' => false, 'error' => 'Sin prospectos para archivar.'];

$archived = 0; $errors = 0;
foreach ($ids as $pid) {
    $pid = (int)$pid;
    try {
        $st = $pdo->prepare("SELECT * FROM mod_gpc_prospects WHERE id = ? LIMIT 1");
        $st->execute([$pid]); $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p) { $errors++; continue; }

        $stTags = $pdo->prepare("SELECT t.id, t.name FROM mod_gpc_prospect_tags pt JOIN mod_gpc_tags t ON t.id = pt.tag_id WHERE pt.prospect_id = ?");
        $stTags->execute([$pid]);
        $stCv = $pdo->prepare("SELECT cf.field_key, cv.valor FROM mod_gpc_custom_values cv JOIN mod_gpc_custom_fields cf ON cf.id = cv.field_id WHERE cv.prospect_id = ?");
        $stCv->execute([$pid]);
        $stH = $pdo->prepare("SELECT event_type, message, meta, created_at FROM mod_gpc_history WHERE prospect_id = ? ORDER BY id ASC");
        $stH->execute([$pid]);

        $payload = [
            'prospect' => $p,
            'tags'     => $stTags->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'custom'   => $stCv->fetchAll(PDO::FETCH_KEY_PAIR) ?: [],
            'history'  => $stH->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $compressed = base64_encode(gzdeflate($json, 9));
        $sizeOrig = strlen($json);
        $sizeComp = strlen($compressed);

        $pdo->prepare("INSERT INTO mod_gpc_prospects_archive (original_id, name, data_compressed, size_original, size_compressed, archived_by, reason) VALUES (?,?,?,?,?,?,?)")
            ->execute([$pid, (string)$p['name'], $compressed, $sizeOrig, $sizeComp, $userId, $reason]);

        // Borrar tablas relacionadas (history se conserva con prospect_id, sin FK)
        $pdo->prepare("DELETE FROM mod_gpc_prospect_tags WHERE prospect_id = ?")->execute([$pid]);
        $pdo->prepare("DELETE FROM mod_gpc_custom_values WHERE prospect_id = ?")->execute([$pid]);
        $pdo->prepare("DELETE FROM mod_gpc_assignments WHERE prospect_id = ?")->execute([$pid]);
        $pdo->prepare("DELETE FROM mod_gpc_prospects WHERE id = ?")->execute([$pid]);

        $archived++;
    } catch (Throwable $e) { $errors++; }
}

$_GET['mode'] = 'list';
return [
    'ok' => true,
    'message' => 'Archivados: ' . $archived . ($errors ? ', errores: ' . $errors : '') . '. Compresión gzdeflate aplicada.',
];
