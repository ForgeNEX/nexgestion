<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$pageId = (int) ($_POST['page_id'] ?? 0);
$raw = trim((string) ($_POST['steps_json'] ?? ''));
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($pageId <= 0) {
    return ['ok' => false, 'error' => 'Página inválida para guardar pasos.'];
}

$pageStmt = $pdo->prepare('SELECT id FROM knowledge_pages WHERE id = :id LIMIT 1');
$pageStmt->execute([':id' => $pageId]);
if (!(int) $pageStmt->fetchColumn()) {
    return ['ok' => false, 'error' => 'La página seleccionada no existe.'];
}

$decoded = json_decode($raw, true);
if (!is_array($decoded)) {
    return ['ok' => false, 'error' => 'Formato de pasos no válido.'];
}

$steps = [];
foreach ($decoded as $row) {
    if (!is_array($row)) {
        continue;
    }
    $title = trim((string) ($row['title'] ?? ''));
    $body = trim((string) ($row['body'] ?? ''));
    if ($title === '') {
        continue;
    }
    $steps[] = [
        'title' => mb_substr($title, 0, 191, 'UTF-8'),
        'body' => $body !== '' ? $body : null,
        'is_required' => !empty($row['is_required']) ? 1 : 0,
    ];
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM knowledge_page_steps WHERE page_id = :page_id')->execute([':page_id' => $pageId]);
    $insert = $pdo->prepare("
        INSERT INTO knowledge_page_steps (
            page_id, title, body, sort_order, is_required, is_active, created_at, updated_at
        ) VALUES (
            :page_id, :title, :body, :sort_order, :is_required, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
        )
    ");
    $sortOrder = 10;
    foreach ($steps as $step) {
        $insert->execute([
            ':page_id' => $pageId,
            ':title' => $step['title'],
            ':body' => $step['body'],
            ':sort_order' => $sortOrder,
            ':is_required' => $step['is_required'],
        ]);
        $sortOrder += 10;
    }
    $pdo->commit();
    knowledge_append_activity($pdo, 'page', $pageId, 'page.steps_saved', $currentUserId, ['count' => count($steps)]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('knowledge/save_steps_bulk: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar los pasos.'];
}

