<?php
if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_daily_close.php';
require_once __DIR__ . '/_validation.php';

require_once __DIR__ . '/_guard.php';
$guard = fichador_action_bootstrap(__FILE__, ['fichador_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
fichador_ensure_schema($pdo);

$adminUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$workDate = trim((string) ($_POST['work_date'] ?? date('Y-m-d')));
if (!fichador_valid_date($workDate) || $workDate > date('Y-m-d')) {
    return ['ok' => false, 'error' => 'Fecha de cierre inválida.'];
}

return fichador_close_day($pdo, $workDate, $adminUserId > 0 ? $adminUserId : null);
