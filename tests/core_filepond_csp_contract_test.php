<?php
declare(strict_types=1);

$config = (string) file_get_contents(dirname(__DIR__) . '/config.php');

if (!str_contains($config, '"worker-src \'self\' blob:"') || str_contains($config, "script-src 'self' blob:")) {
    fwrite(STDERR, "core_filepond_csp_contract_test: FAIL\n");
    exit(1);
}

echo "core_filepond_csp_contract_test: OK\n";
