<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_pos_action_bootstrap(__FILE__, ['erp_log_pos_caja.gestionar'], ['POST']);
if (!$guard['ok']) { return $guard; }
require_once __DIR__ . '/../../../db.php'; require_once __DIR__ . '/../lib.php';
erp_pos_ensure_schema($pdo);
try { $pdo->beginTransaction(); $result = erp_pos_open_cash_session($pdo, (int) ($_POST['warehouse_id'] ?? 0), (int) ($_SESSION['user_id'] ?? 0), (float) ($_POST['opening_cash'] ?? 0), trim((string) ($_POST['notes'] ?? ''))); $pdo->commit(); return ['ok' => true, 'message' => 'Caja ' . $result['session_code'] . ' abierta.']; }
catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo abrir la caja.']; }
