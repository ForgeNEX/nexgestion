<?php
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Auth/invitations.php';

$email = (string) ($_POST['invite_email'] ?? '');
return invite_issue_client($pdo, $email);
