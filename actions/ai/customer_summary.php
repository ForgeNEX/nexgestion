<?php
declare(strict_types=1);

if (!defined('CRM_ROUTER_CONTEXT')) {
    http_response_code(404);
    exit;
}

http_response_code(410);
echo 'Legacy AI summary retired.';
