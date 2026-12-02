<?php
/** @var PDO $pdo */
require_once __DIR__ . '/../../db.php';

$raw = trim((string) ($_POST['steps_json'] ?? ''));
if ($raw === '') {
    return ['ok' => false, 'error' => 'No se recibieron pasos para guardar.'];
}

$decoded = json_decode($raw, true);
if (!is_array($decoded) || empty($decoded)) {
    return ['ok' => false, 'error' => 'Formato de pasos no válido.'];
}

$steps = [];
$slugSeen = [];
foreach ($decoded as $row) {
    if (!is_array($row)) {
        continue;
    }
    $id = max(0, (int) ($row['id'] ?? 0));
    $name = trim((string) ($row['name'] ?? ''));
    $slug = strtolower(trim((string) ($row['slug'] ?? '')));
    $slug = preg_replace('/[^a-z0-9_]+/', '_', $slug);
    $slug = trim((string) $slug, '_');
    if ($name === '' || $slug === '') {
        continue;
    }
    if (mb_strlen($name, 'UTF-8') > 80) {
        $name = mb_substr($name, 0, 80, 'UTF-8');
    }
    if (isset($slugSeen[$slug])) {
        return ['ok' => false, 'error' => 'Hay slugs duplicados en los pasos.'];
    }
    $slugSeen[$slug] = true;
    $steps[] = [
        'id' => $id,
        'name' => $name,
        'slug' => $slug,
        'is_active' => 1,
    ];
}

if (empty($steps)) {
    return ['ok' => false, 'error' => 'Debes dejar al menos un paso válido.'];
}

try {
    $pdo->beginTransaction();

    $existingStmt = $pdo->query('SELECT id, slug, is_active FROM task_steps');
    $existingRows = $existingStmt ? $existingStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $existingById = [];
    foreach ($existingRows as $row) {
        $sid = (int) ($row['id'] ?? 0);
        if ($sid > 0) {
            $existingById[$sid] = $row;
        }
    }

    $keptIds = [];
    $sortOrder = 10;
    $upserted = [];
    foreach ($steps as $step) {
        $id = (int) $step['id'];
        if ($id > 0 && isset($existingById[$id])) {
            $stmt = $pdo->prepare('UPDATE task_steps SET name = :name, slug = :slug, sort_order = :sort_order, is_active = :is_active, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $stmt->execute([
                ':id' => $id,
                ':name' => $step['name'],
                ':slug' => $step['slug'],
                ':sort_order' => $sortOrder,
                ':is_active' => (int) $step['is_active'],
            ]);
            $keptIds[] = $id;
            $upserted[] = ['id' => $id, 'slug' => $step['slug'], 'is_active' => (int) $step['is_active']];
        } else {
            $insert = $pdo->prepare('INSERT INTO task_steps (slug, name, sort_order, is_active, created_at, updated_at) VALUES (:slug, :name, :sort_order, :is_active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
            $insert->execute([
                ':slug' => $step['slug'],
                ':name' => $step['name'],
                ':sort_order' => $sortOrder,
                ':is_active' => (int) $step['is_active'],
            ]);
            $newId = (int) $pdo->lastInsertId();
            if ($newId > 0) {
                $keptIds[] = $newId;
                $upserted[] = ['id' => $newId, 'slug' => $step['slug'], 'is_active' => (int) $step['is_active']];
            }
        }
        $sortOrder += 10;
    }

    foreach ($existingById as $existingId => $existing) {
        if (in_array($existingId, $keptIds, true)) {
            continue;
        }
        $inUse = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE step_id = :step_id');
        $inUse->execute([':step_id' => $existingId]);
        $count = (int) ($inUse->fetchColumn() ?: 0);
        if ($count > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'No puedes quitar un paso con tareas asignadas. Muévelas primero.'];
        }
    }

    foreach ($existingById as $existingId => $existing) {
        if (in_array($existingId, $keptIds, true)) {
            continue;
        }
        $del = $pdo->prepare('DELETE FROM task_steps WHERE id = :id');
        $del->execute([':id' => $existingId]);
    }

    foreach ($upserted as $row) {
        $sync = $pdo->prepare('UPDATE tasks SET status = :slug WHERE step_id = :step_id');
        $sync->execute([
            ':slug' => (string) ($row['slug'] ?? ''),
            ':step_id' => (int) ($row['id'] ?? 0),
        ]);
    }

    $pdo->commit();
    return ['ok' => true, 'error' => null];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error save_steps_bulk tareas: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el flujo de pasos.'];
}
