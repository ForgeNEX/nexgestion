<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';
return \App\CRM\CommercialIdentityService::update($pdo, 'prospect', (int) ($_POST['id'] ?? 0), isset($current_user_id) ? (int) $current_user_id : (int) ($_SESSION['user_id'] ?? 0), $_POST, isset($_FILES['avatar_file']) && is_array($_FILES['avatar_file']) ? $_FILES['avatar_file'] : null);
