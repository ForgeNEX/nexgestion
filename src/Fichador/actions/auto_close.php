<?php
if (is_file(__DIR__ . '/../../../db.php')) {
    require_once __DIR__ . '/../../../db.php'; // core real; en preview el router ya provee $pdo
}
require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_daily_close.php';

require_once __DIR__ . '/_guard.php';
$guard = fichador_action_bootstrap(__FILE__, ['fichador_admin.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
fichador_ensure_schema($pdo);

$adminUserId = isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0);
$daysBack = (int) ($_POST['days_back'] ?? 7);
if ($daysBack < 1) $daysBack = 1;
if ($daysBack > 60) $daysBack = 60;

$today = new DateTimeImmutable('today');
$closed = 0;
$errors = 0;
for ($i = 1; $i <= $daysBack; $i++) {
    $d = $today->modify("-{$i} day")->format('Y-m-d');
    $res = fichador_close_day($pdo, $d, $adminUserId > 0 ? $adminUserId : null);
    if (($res['ok'] ?? false) === true) {
        $closed++;
    } else {
        $errors++;
    }
}

if ($errors > 0) {
    return ['ok' => false, 'error' => 'Autocierre parcial: ' . $closed . ' días cerrados, ' . $errors . ' con error.'];
}
return ['ok' => true, 'error' => null, 'meta' => ['closed_days' => $closed]];

