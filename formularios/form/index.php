<?php
declare(strict_types=1);
if (!isset($_GET['public_alias']) || trim((string) $_GET['public_alias']) === '') {
    $_GET['public_alias'] = 'formularios/form';
}
require __DIR__ . '/../../router.php';
