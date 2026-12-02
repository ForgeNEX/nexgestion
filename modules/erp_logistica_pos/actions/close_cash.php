<?php
require_once __DIR__ . '/_guard.php';
$guard = erp_logistica_pos_action_bootstrap(__FILE__, ['erp_log_pos_caja.gestionar'], ['POST']);
if (!$guard['ok']) { return $guard; }
require_once __DIR__ . '/../../../db.php'; require_once __DIR__ . '/../lib.php';
erp_pos_ensure_schema($pdo);
try { $pdo->beginTransaction(); $result = erp_pos_close_cash_session($pdo, (int) ($_POST['cash_session_id'] ?? 0), (int) ($_SESSION['user_id'] ?? 0), (float) ($_POST['counted_cash'] ?? -1), trim((string) ($_POST['notes'] ?? ''))); $pdo->commit(); return ['ok' => true, 'message' => 'Caja ' . $result['session_code'] . ' cerrada. Diferencia: ' . number_format((float) $result['cash_difference'], 2, ',', '.') . ' EUR.']; }
catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); return ['ok' => false, 'error' => $e->getMessage() ?: 'No se pudo cerrar la caja.']; }
