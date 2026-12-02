<?php

$__publicRequestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($__publicRequestMethod !== 'POST') {
    http_response_code(405);
    exit('Method Not Allowed');
}
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../helpers.php';

require __DIR__ . '/../actions/inbound.php';

