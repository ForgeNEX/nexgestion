<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_productos.ver'], ['GET']);
if (!$guard['ok']) {
    proveedores_action_emit_json((int)($guard['http_status'] ?? 403), $guard);
}
header('Content-Type: text/html; charset=utf-8');
$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) { echo '<option value="">Escribe al menos 2 caracteres</option>'; exit; }

$rows = [];
try {
    $st = $pdo->prepare('SELECT id, codigo, nombre FROM prov_productos WHERE activo=1 AND (nombre LIKE ? OR codigo LIKE ?) ORDER BY nombre LIMIT 20');
    $like = "%{$q}%";
    $st->execute([$like, $like]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

foreach ($rows as $r) {
    $label = $r['nombre'] . ($r['codigo'] ? ' [' . $r['codigo'] . ']' : '');
    echo '<option value="' . (int)$r['id'] . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
}
if (empty($rows)) echo '<option value="">Sin resultados</option>';
exit;
