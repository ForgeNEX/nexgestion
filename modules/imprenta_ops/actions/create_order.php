<?php
require_once __DIR__ . '/_guard.php';
$bootstrap = imprenta_ops_action_bootstrap(__FILE__, ['imprenta_ops_ordenes.editar'], ['POST']);
if (!($bootstrap['ok'] ?? false)) return $bootstrap;

$jobId = max(0, (int)($_POST['job_id'] ?? 0));
if ($jobId <= 0) return ['ok' => false, 'error' => 'ID de trabajo no válido.'];

global $pdo;
$stmt = $pdo->prepare('SELECT status FROM mod_print_jobs WHERE id = ?');
$stmt->execute([$jobId]);
$job = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$job) return ['ok' => false, 'error' => 'Trabajo no encontrado.'];

$prefix = 'OT-' . date('Ym') . '-';
$stmt = $pdo->query("SELECT COUNT(*) FROM mod_print_work_orders WHERE order_number LIKE '{$prefix}%'");
$count = (int)$stmt->fetchColumn();
$orderNumber = $prefix . str_pad((string)($count + 1), 4, '0', STR_PAD_LEFT);

try {
    $pdo->beginTransaction();
    
    $stmt = $pdo->prepare('INSERT INTO mod_print_work_orders (job_id, order_number, status) VALUES (?, ?, ?)');
    $stmt->execute([$jobId, $orderNumber, 'planned']);
    
    $stmt = $pdo->prepare("UPDATE mod_print_jobs SET status = 'in_production' WHERE id = ?");
    $stmt->execute([$jobId]);
    
    $pdo->commit();
    
    $_GET['id'] = $jobId;
    return ['ok' => true, 'message' => 'OT generada: ' . $orderNumber];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_GET['id'] = $jobId;
    return ['ok' => false, 'error' => 'No se pudo generar la OT.'];
}
