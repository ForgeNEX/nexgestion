<?php

require_once __DIR__ . '/_guard.php';
$guard = formularios_action_bootstrap(__FILE__, ['formularios_builder.crear', 'formularios_builder.editar', 'formularios_builder.gestionar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}

global $pdo;

$id = (int) ($_POST['id'] ?? 0);
$name = trim((string) ($_POST['name'] ?? ''));
$description = trim((string) ($_POST['description'] ?? ''));
$schemaJson = trim((string) ($_POST['schema_json'] ?? ''));
$automationJson = trim((string) ($_POST['automation_json'] ?? ''));
$publish = (int) ($_POST['publish'] ?? 0) === 1;
$templateSlug = trim((string) ($_POST['template_slug'] ?? ''));
$currentUserId = (int) (($GLOBALS['current_user']['id'] ?? 0));
$currentUser = function_exists('auth_get_current_user') ? auth_get_current_user($pdo) : ($GLOBALS['current_user'] ?? null);
$permissions = formularios_permissions($pdo, is_array($currentUser) ? $currentUser : null);

if ($name === '') {
    return ['ok' => false, 'msg' => 'El nombre es obligatorio.', 'type' => 'error'];
}

$schema = formularios_decode_schema($schemaJson);
if ($schema === null) {
    return ['ok' => false, 'msg' => 'La definición del formulario no es válida.', 'type' => 'error'];
}

if ($schema === [] && $templateSlug !== '') {
    $template = formularios_find_template_by_slug($pdo, $templateSlug);
    if ($template) {
        $schema = formularios_decode_schema((string) $template['schema_json']) ?? [];
    }
}

if ($schema === []) {
    $schema = formularios_default_contact_template_schema();
}

$automationRule = formularios_default_automation_rule();
if ($automationJson !== '') {
    $decodedAutomation = json_decode($automationJson, true);
    if (!is_array($decodedAutomation)) {
        return ['ok' => false, 'msg' => 'La configuración de automatización no es válida.', 'type' => 'error'];
    }
    $automationRule = array_merge($automationRule, $decodedAutomation);
}

if ($publish && !$permissions['builder_gestionar']) {
    return ['ok' => false, 'msg' => 'No tienes permiso para publicar formularios.', 'type' => 'error'];
}

if ($id > 0) {
    if (!$permissions['builder_edit'] && !$permissions['builder_gestionar']) {
        return ['ok' => false, 'msg' => 'No tienes permiso para editar formularios.', 'type' => 'error'];
    }
} else {
    if (!$permissions['builder_create'] && !$permissions['builder_gestionar']) {
        return ['ok' => false, 'msg' => 'No tienes permiso para crear formularios.', 'type' => 'error'];
    }
}

$slug = formularios_slugify($name);
if ($slug === '') {
    $slug = 'formulario';
}

try {
    $wasExisting = $id > 0;
    if ($id > 0) {
        $form = formularios_get_form($pdo, $id);
        if (!$form) {
            return ['ok' => false, 'msg' => 'Formulario no encontrado.', 'type' => 'error'];
        }
        $slug = formularios_unique_slug($pdo, $slug, $id);
        $status = $publish ? 'published' : 'draft';
        $stmt = $pdo->prepare('UPDATE mod_forms SET name = :name, slug = :slug, description = :description, status = :status, updated_by = :updated_by, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([
            ':name' => $name,
            ':slug' => $slug,
            ':description' => $description !== '' ? $description : null,
            ':status' => $status,
            ':updated_by' => $currentUserId > 0 ? $currentUserId : null,
            ':id' => $id,
        ]);
        $formId = $id;
    } else {
        $slug = formularios_unique_slug($pdo, $slug, 0);
        $status = $publish ? 'published' : 'draft';
        $stmt = $pdo->prepare('INSERT INTO mod_forms (name, slug, description, status, created_by, updated_by, created_at, updated_at) VALUES (:name, :slug, :description, :status, :created_by, :updated_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
        $stmt->execute([
            ':name' => $name,
            ':slug' => $slug,
            ':description' => $description !== '' ? $description : null,
            ':status' => $status,
            ':created_by' => $currentUserId > 0 ? $currentUserId : null,
            ':updated_by' => $currentUserId > 0 ? $currentUserId : null,
        ]);
        $formId = (int) $pdo->lastInsertId();
        formularios_update_form_meta($pdo, $formId, [
            'owner_user_id' => $currentUserId,
            'updated_by' => $currentUserId,
        ]);
    }

    $versionId = formularios_create_version($pdo, $formId, $schema, $publish, $currentUserId);
    formularios_save_automation_rule($pdo, $formId, $automationRule);
    if ($publish) {
        formularios_sync_default_public_link($pdo, $formId, $versionId, $currentUserId);
    }

    $eventPayload = [
        'form' => formularios_webhook_form_payload($pdo, $formId),
        'actor_user_id' => $currentUserId,
    ];
    formularios_fire_webhook_event($wasExisting ? 'form.updated' : 'form.created', $eventPayload);
    if ($publish) {
        formularios_fire_webhook_event('form.published', $eventPayload);
    }

    return [
        'ok' => true,
        'id' => $formId,
        'version_id' => $versionId,
        'redirect' => $publish
            ? 'admin.php?view=formularios_manage'
            : 'admin.php?view=formularios_builder&id=' . $formId,
        'msg' => $publish ? 'Formulario guardado y publicado.' : 'Formulario guardado.',
    ];
} catch (Throwable $e) {
    return ['ok' => false, 'msg' => 'No se pudo guardar el formulario.', 'error' => $e->getMessage(), 'type' => 'error'];
}
