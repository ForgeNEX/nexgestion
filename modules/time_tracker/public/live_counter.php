<?php
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET') {
    http_response_code(405);
    echo 'Metodo HTTP no permitido.';
    exit;
}
$startTs = (int) ($_GET['start_ts'] ?? 0);
if ($startTs < 1) {
    echo '00:00:00';
    exit;
}
$elapsed = time() - $startTs;
if ($elapsed < 0) {
    $elapsed = 0;
}
$h = (int) floor($elapsed / 3600);
$m = (int) floor(($elapsed % 3600) / 60);
$s = (int) ($elapsed % 60);
printf('%02d:%02d:%02d', $h, $m, $s);
