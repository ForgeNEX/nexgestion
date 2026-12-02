<?php
declare(strict_types=1);

require_once __DIR__ . '/_knowledge_utils.php';

knowledge_bootstrap_schema($pdo);

$pageId = (int) ($_POST['page_id'] ?? 0);
$tagNamesRaw = trim((string) ($_POST['tag_names_csv'] ?? ''));
$currentUserId = (int) ($current_user_id ?? ($_SESSION['user_id'] ?? 0));

if ($pageId <= 0) {
    return ['ok' => false, 'error' => 'Página inválida para tags.'];
}

$pageStmt = $pdo->prepare('SELECT id FROM knowledge_pages WHERE id = :id LIMIT 1');
$pageStmt->execute([':id' => $pageId]);
if (!(int) $pageStmt->fetchColumn()) {
    return ['ok' => false, 'error' => 'La página seleccionada no existe.'];
}

$pieces = preg_split('/\s*,\s*/', $tagNamesRaw) ?: [];
$tags = [];
foreach ($pieces as $piece) {
    $name = trim((string) $piece);
    if ($name === '') {
        continue;
    }
    $name = mb_substr($name, 0, 191, 'UTF-8');
    $slug = knowledge_slugify($name);
    if ($slug === '') {
        continue;
    }
    $tags[$slug] = $name;
}

try {
    $pdo->beginTransaction();
    $tagIds = [];
    $selectTag = $pdo->prepare('SELECT id FROM knowledge_tags WHERE slug = :slug LIMIT 1');
    $insertTag = $pdo->prepare("
        INSERT INTO knowledge_tags (slug, name, color, created_at, updated_at)
        VALUES (:slug, :name, NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
    ");
    foreach ($tags as $slug => $name) {
        $selectTag->execute([':slug' => $slug]);
        $tagId = (int) ($selectTag->fetchColumn() ?: 0);
        if ($tagId <= 0) {
            $insertTag->execute([
                ':slug' => $slug,
                ':name' => $name,
            ]);
            $tagId = (int) $pdo->lastInsertId();
        }
        if ($tagId > 0) {
            $tagIds[] = $tagId;
        }
    }

    $pdo->prepare("DELETE FROM knowledge_tag_links WHERE entity_type = 'page' AND entity_id = :page_id")
        ->execute([':page_id' => $pageId]);

    if ($tagIds !== []) {
        $insertLink = $pdo->prepare("
            INSERT INTO knowledge_tag_links (tag_id, entity_type, entity_id, created_at)
            VALUES (:tag_id, 'page', :entity_id, CURRENT_TIMESTAMP)
        ");
        foreach ($tagIds as $tagId) {
            $insertLink->execute([
                ':tag_id' => $tagId,
                ':entity_id' => $pageId,
            ]);
        }
    }

    $pdo->commit();
    knowledge_append_activity($pdo, 'page', $pageId, 'page.tags_saved', $currentUserId, ['count' => count($tagIds)]);
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('knowledge/save_tags: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudieron guardar los tags.'];
}

