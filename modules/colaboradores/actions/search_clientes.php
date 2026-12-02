<?php
require_once __DIR__ . '/_guard.php';
$guard = Colaboradores_action_bootstrap(__FILE__, ['colaboradores_perfil.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
header('Content-Type: text/html; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) { exit; }

$like   = '%' . $q . '%';
$rows   = [];
try {
    $st = $pdo->prepare('SELECT id, name, email, phone FROM clients WHERE name LIKE ? OR email LIKE ? OR phone LIKE ? ORDER BY name LIMIT 10');
    $st->execute([$like, $like, $like]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $rows = []; }

if (empty($rows)) {
    echo '<p class="px-3 py-2 label-mono text-[10px] text-secondary">Sin resultados para "' . htmlspecialchars($q, ENT_QUOTES) . '".</p>';
    exit;
}

foreach ($rows as $r) {
    $nombre = htmlspecialchars((string)($r['name'] ?? ''), ENT_QUOTES);
    $email  = htmlspecialchars((string)($r['email'] ?? ''), ENT_QUOTES);
    $id     = (int)$r['id'];
    echo '<button type="button" data-cliente-id="' . $id . '" data-cliente-nombre="' . $nombre . '"'
       . ' class="w-full text-left px-3 py-2 hover:bg-neutral rounded-md flex flex-col cursor-pointer">'
       . '<span class="text-sm font-semibold text-primary">' . $nombre . '</span>'
       . '<span class="label-mono text-[10px] text-secondary">' . $email . '</span>'
       . '</button>';
}
exit;
