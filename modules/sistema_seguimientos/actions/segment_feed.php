<?php
/**
 * Integration point: expone los segmentos para que Email Campaigns u otros
 * módulos los consuman como audiencias.
 *
 * @var PDO $pdo
 */
require_once __DIR__ . '/_common.php';
header('Content-Type: application/json; charset=utf-8');
try {
    $rows = $pdo->query("SELECT id, name, description, filter_json, created_at FROM mod_gpc_segments ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    echo json_encode(['ok' => true, 'segments' => $rows], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
exit;
