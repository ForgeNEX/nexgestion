<?php

declare(strict_types=1);

$_SERVER['SCRIPT_NAME'] = '/crm/actions/security/session.php';
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/actions/security/session.php';
$_SERVER['DOCUMENT_ROOT'] = dirname(dirname(__DIR__));

require_once dirname(__DIR__) . '/helpers.php';

$actual = app_base_path();
if ($actual !== '/crm') {
    fwrite(STDERR, "app_base_path_contract_test: esperado /crm, obtenido {$actual}\n");
    exit(1);
}

if (app_path('login.php') !== '/crm/login.php') {
    fwrite(STDERR, "app_base_path_contract_test: app_path no conserva la base de un entry point anidado\n");
    exit(1);
}

fwrite(STDOUT, "app_base_path_contract_test: OK\n");
