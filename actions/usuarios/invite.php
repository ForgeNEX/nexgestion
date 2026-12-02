<?php
require_once __DIR__ . '/../_guard.php';
core_action_require_permission($pdo, 'crm_core.usuarios.crear');
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../src/Auth/invitations.php';

$email = (string) ($_POST['invite_email'] ?? '');
$groupId = (int) ($_POST['invite_group_id'] ?? 0);

return invite_issue_staff($pdo, $email, $groupId);
