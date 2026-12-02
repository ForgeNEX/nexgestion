<?php

require_once __DIR__ . '/_common.php';

$viewer = corechat_current_user($pdo);
if (!$viewer) {
    return ['ok' => false, 'error' => 'Sesión no válida.'];
}

$topicId = (int) ($_GET['topic_id'] ?? 0);
if ($topicId <= 0) {
    return ['ok' => false, 'error' => 'Topic no válido.'];
}

$tag = trim((string) ($_GET['tag'] ?? ''));
$scope = trim((string) ($_GET['scope'] ?? 'topic'));
$search = trim((string) ($_GET['search'] ?? ''));
$beforeMessageId = (int) ($_GET['before_message_id'] ?? 0);

return corechat_topic_detail_payload($pdo, $viewer, $topicId, $tag, $scope, $search, $beforeMessageId);
