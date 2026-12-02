<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_clientes.ver'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * CLIENTES · búsqueda para selectores de otros módulos (GET q).
 * Devuelve array → el router lo emite como JSON: {ok, results:[{id,name,nif,email}]}
 */
require_once __DIR__ . '/../includes/helpers.php';

cs_require('ver');
$q = trim((string)($_GET['q'] ?? ''));
$like = '%' . $q . '%';
$st = $pdo->prepare("SELECT id, client_type, first_name, last_name, company_name, nif, email
                     FROM cs_clients WHERE deleted_at IS NULL
                     AND (" . cs_sql_name_concat('first_name', 'last_name') . " LIKE ? OR company_name LIKE ? OR nif LIKE ?)
                     ORDER BY COALESCE(company_name, last_name) LIMIT 12");
$st->execute([$like, $like, $like]);
$out = [];
foreach ($st->fetchAll() as $c) {
    $out[] = ['id' => (int)$c['id'], 'name' => cs_client_name($c), 'nif' => (string)$c['nif'], 'email' => (string)$c['email']];
}
return ['ok' => true, 'results' => $out];
