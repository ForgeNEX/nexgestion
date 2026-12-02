<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_pedidos.ver'], ['GET']);
if (!$guard['ok']) {
    if (function_exists('proveedores_action_emit_json')) {
        proveedores_action_emit_json((int)($guard['http_status'] ?? 403), $guard);
    }
    return $guard;
}
header('Content-Type: text/html; charset=utf-8');
$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) < 2) { echo '<option value="">Escribe al menos 2 caracteres</option>'; exit; }

$rows = [];
try {
    $st = $pdo->prepare('SELECT id, nombre, nif_cif FROM prov_proveedores WHERE estado = ? AND (nombre LIKE ? OR nif_cif LIKE ?) ORDER BY nombre LIMIT 20');
    $like = "%{$q}%";
    $st->execute(['activo', $like, $like]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

foreach ($rows as $r) {
    $label = $r['nombre'] . ($r['nif_cif'] ? ' (' . $r['nif_cif'] . ')' : '');
    echo '<option value="' . (int)$r['id'] . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
}
if (empty($rows)) echo '<option value="">Sin resultados</option>';
exit;
