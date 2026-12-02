<?php
/**
 * Crea una nota del core o una tarea del core vinculada a un inmueble.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/_guard.php';

$guard = real_estate_action_bootstrap(__FILE__, ['re_form.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

re_ensure_schema($pdo);
$propertyId = (int) ($_POST['property_id'] ?? 0);
$activityType = strtolower(trim((string) ($_POST['activity_type'] ?? 'note')));
$title = trim((string) ($_POST['title'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$userId = isset($current_user_id) ? (int) $current_user_id : 0;

if (!re_property_exists($pdo, $propertyId)) {
    return ['ok' => false, 'error' => 'El inmueble seleccionado no existe.'];
}
if ($title === '') {
    return ['ok' => false, 'error' => 'El título de la actividad es obligatorio.'];
}
if ($description === '') {
    return ['ok' => false, 'error' => 'Añade una descripción para guardar la actividad.'];
}

try {
    if ($activityType === 'task') {
        require_once __DIR__ . '/../../../src/Application/Service/TaskService.php';

        $payload = [
            'title' => $title,
            'description' => $description,
            'status' => 'por_hacer',
            'priority' => trim((string) ($_POST['priority'] ?? 'media')),
            'due_at' => trim((string) ($_POST['due_at'] ?? '')),
            'reminder_policy' => trim((string) ($_POST['reminder_policy'] ?? 'inherit')),
            'reminder_targets' => ['assignees', 'creator'],
            'assignee_ids' => $_POST['assignee_ids'] ?? [],
            'source_type' => 'real_estate',
            'source_id' => $propertyId,
        ];

        $service = new \App\Application\Service\TaskService($pdo);
        $result = $service->create(
            $payload,
            $userId,
            trim((string) ($current_user['name'] ?? $_SESSION['user_name'] ?? ''))
        );
        if (!($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($result['error'] ?? 'No se pudo crear la tarea.')];
        }

        $taskId = (int) (($result['data']['task_id'] ?? 0));
        $_GET['id'] = $propertyId;
        return [
            'ok' => true,
            'id' => $propertyId,
            'task_id' => $taskId,
            'message' => 'Tarea vinculada al inmueble creada correctamente.',
        ];
    }

    if (!re_table_exists($pdo, 'core_notes') || !re_has_column($pdo, 'core_notes', 'source_type') || !re_has_column($pdo, 'core_notes', 'source_module') || !re_has_column($pdo, 'core_notes', 'source_ref')) {
        return ['ok' => false, 'error' => 'Las notas del core no están disponibles en esta instalación.'];
    }

    $columns = ['title', 'content', 'category', 'source_type', 'source_module', 'source_ref', 'is_editable', 'created_by_user_id'];
    $values = [':title', ':content', ':category', ':source_type', ':source_module', ':source_ref', ':is_editable', ':created_by_user_id'];
    $params = [
        ':title' => $title,
        ':content' => $description,
        ':category' => 'Inmueble',
        ':source_type' => 'property',
        ':source_module' => 'real_estate',
        ':source_ref' => (string) $propertyId,
        ':is_editable' => 1,
        ':created_by_user_id' => $userId > 0 ? $userId : null,
    ];
    $stmt = $pdo->prepare('INSERT INTO core_notes (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
    $stmt->execute($params);
    $noteId = (int) $pdo->lastInsertId();

    $_GET['id'] = $propertyId;
    return [
        'ok' => true,
        'id' => $propertyId,
        'note_id' => $noteId,
        'message' => 'Nota vinculada al inmueble creada correctamente.',
    ];
} catch (Throwable $e) {
    error_log('Error saving real_estate activity: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la actividad del inmueble.'];
}
