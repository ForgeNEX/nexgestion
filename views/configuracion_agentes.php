<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

declare(strict_types=1);

if (!class_exists(\App\Agent\AgentKnowledgeService::class)) {
    require_once __DIR__ . '/../src/Agent/AgentKnowledgeService.php';
}
if (!class_exists(\App\Agent\AgentMemoryService::class)) {
    require_once __DIR__ . '/../src/Agent/AgentMemoryService.php';
}
require_once __DIR__ . '/../src/Audit/audit.php';
require_once __DIR__ . '/partials/config_ui.php';

if (!function_exists('configuracion_agentes_normalize_slug')) {
    function configuracion_agentes_normalize_slug(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9_-]+/', '-', $value) ?? '';
        $value = trim($value, '-_');
        return mb_substr($value, 0, 120, 'UTF-8');
    }
}

if (!function_exists('configuracion_agentes_decode_json_object')) {
    function configuracion_agentes_decode_json_object(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }
}

$agentes_flash = null;
$agentes_can_manage = true;
if (isset($gestor_modulos) && method_exists($gestor_modulos, 'tienePermiso')) {
    $agentes_can_manage = (bool) $gestor_modulos->tienePermiso(
        'crm_core',
        'configuracion_agentes.ver',
        isset($current_group_id) ? (int) $current_group_id : null
    );
    if (!$agentes_can_manage) {
        $agentes_can_manage = (bool) $gestor_modulos->tienePermiso(
            'crm_core',
            'configuracion_api.ver',
            isset($current_group_id) ? (int) $current_group_id : null
        );
    }
}

if (!$agentes_can_manage) {
    http_response_code(403);
    echo "<div class='p-6 text-red-600 text-sm'>No tienes permisos para administrar agentes IA.</div>";
    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['_action'] ?? ''));

    if ($action === 'create_agent_profile') {
        $name = trim((string) ($_POST['profile_name'] ?? ''));
        $slug = configuracion_agentes_normalize_slug((string) ($_POST['profile_slug'] ?? $name));
        $description = trim((string) ($_POST['profile_description'] ?? ''));
        $baseInstruction = trim((string) ($_POST['base_instruction'] ?? ''));
        $confirmationPolicy = configuracion_agentes_decode_json_object((string) ($_POST['confirmation_policy_json'] ?? '{}'));
        $defaultScopes = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) ($_POST['default_scopes'] ?? '')) ?: [])));
        $knowledgePolicy = [
            'max_memory_summary_chars' => max(200, min(2000, (int) ($_POST['max_memory_summary_chars'] ?? 800))),
            'max_memory_detail_chars' => max(500, min(20000, (int) ($_POST['max_memory_detail_chars'] ?? 4000))),
            'default_memory_ttl_days' => max(1, min(365, (int) ($_POST['default_memory_ttl_days'] ?? 30))),
        ];
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '' || $slug === '') {
            $agentes_flash = ['ok' => false, 'msg' => 'Nombre y slug del perfil son obligatorios.'];
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO agent_profiles (
                        slug,
                        name,
                        description,
                        base_instruction,
                        confirmation_policy_json,
                        default_scopes_json,
                        knowledge_policy_json,
                        is_active,
                        created_by_user_id,
                        updated_by_user_id,
                        created_at,
                        updated_at
                    ) VALUES (
                        :slug,
                        :name,
                        :description,
                        :base_instruction,
                        :confirmation_policy_json,
                        :default_scopes_json,
                        :knowledge_policy_json,
                        :is_active,
                        :created_by_user_id,
                        :updated_by_user_id,
                        CURRENT_TIMESTAMP,
                        CURRENT_TIMESTAMP
                    )
                ");
                $stmt->execute([
                    ':slug' => $slug,
                    ':name' => $name,
                    ':description' => $description !== '' ? $description : null,
                    ':base_instruction' => $baseInstruction !== '' ? $baseInstruction : null,
                    ':confirmation_policy_json' => json_encode($confirmationPolicy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':default_scopes_json' => json_encode($defaultScopes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':knowledge_policy_json' => json_encode($knowledgePolicy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':is_active' => $isActive,
                    ':created_by_user_id' => $current_user_id ?: null,
                    ':updated_by_user_id' => $current_user_id ?: null,
                ]);
                $agentes_flash = ['ok' => true, 'msg' => 'Perfil de agente creado.'];
            } catch (Throwable $e) {
                $agentes_flash = ['ok' => false, 'msg' => 'No se pudo crear el perfil: ' . $e->getMessage()];
            }
        }
    }

    if ($action === 'update_agent_profile') {
        $profileId = (int) ($_POST['profile_id'] ?? 0);
        $name = trim((string) ($_POST['profile_name'] ?? ''));
        $slug = configuracion_agentes_normalize_slug((string) ($_POST['profile_slug'] ?? $name));
        $description = trim((string) ($_POST['profile_description'] ?? ''));
        $baseInstruction = trim((string) ($_POST['base_instruction'] ?? ''));
        $confirmationPolicy = configuracion_agentes_decode_json_object((string) ($_POST['confirmation_policy_json'] ?? '{}'));
        $defaultScopes = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) ($_POST['default_scopes'] ?? '')) ?: [])));
        $knowledgePolicy = [
            'max_memory_summary_chars' => max(200, min(2000, (int) ($_POST['max_memory_summary_chars'] ?? 800))),
            'max_memory_detail_chars' => max(500, min(20000, (int) ($_POST['max_memory_detail_chars'] ?? 4000))),
            'default_memory_ttl_days' => max(1, min(365, (int) ($_POST['default_memory_ttl_days'] ?? 30))),
        ];
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($profileId <= 0 || $name === '' || $slug === '') {
            $agentes_flash = ['ok' => false, 'msg' => 'Perfil inválido.'];
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE agent_profiles
                    SET slug = :slug,
                        name = :name,
                        description = :description,
                        base_instruction = :base_instruction,
                        confirmation_policy_json = :confirmation_policy_json,
                        default_scopes_json = :default_scopes_json,
                        knowledge_policy_json = :knowledge_policy_json,
                        is_active = :is_active,
                        updated_by_user_id = :updated_by_user_id,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':id' => $profileId,
                    ':slug' => $slug,
                    ':name' => $name,
                    ':description' => $description !== '' ? $description : null,
                    ':base_instruction' => $baseInstruction !== '' ? $baseInstruction : null,
                    ':confirmation_policy_json' => json_encode($confirmationPolicy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':default_scopes_json' => json_encode($defaultScopes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':knowledge_policy_json' => json_encode($knowledgePolicy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ':is_active' => $isActive,
                    ':updated_by_user_id' => $current_user_id ?: null,
                ]);
                $agentes_flash = ['ok' => true, 'msg' => 'Perfil de agente actualizado.'];
            } catch (Throwable $e) {
                $agentes_flash = ['ok' => false, 'msg' => 'No se pudo actualizar el perfil: ' . $e->getMessage()];
            }
        }
    }

    if ($action === 'upsert_agent_profile_key') {
        $profileId = (int) ($_POST['profile_id'] ?? 0);
        $apiKeyId = (int) ($_POST['api_key_id'] ?? 0);
        $agentName = trim((string) ($_POST['agent_name'] ?? ''));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($profileId <= 0 || $apiKeyId <= 0) {
            $agentes_flash = ['ok' => false, 'msg' => 'Debes seleccionar perfil y API key.'];
        } else {
            try {
                $apiKeyStatusStmt = $pdo->prepare("
                    SELECT id
                    FROM api_keys
                    WHERE id = :api_key_id
                      AND user_id = :user_id
                      AND is_active = 1
                      AND (expires_at IS NULL OR expires_at >= CURRENT_TIMESTAMP)
                    LIMIT 1
                ");
                $apiKeyStatusStmt->execute([
                    ':api_key_id' => $apiKeyId,
                    ':user_id' => $current_user_id,
                ]);
                if (!$apiKeyStatusStmt->fetchColumn()) {
                    $agentes_flash = ['ok' => false, 'msg' => 'La API key seleccionada ya no está activa o ha caducado.'];
                } else {
                    $existsStmt = $pdo->prepare("
                        SELECT id
                        FROM agent_profile_api_keys
                        WHERE agent_profile_id = :profile_id
                          AND api_key_id = :api_key_id
                        LIMIT 1
                    ");
                    $existsStmt->execute([
                        ':profile_id' => $profileId,
                        ':api_key_id' => $apiKeyId,
                    ]);
                    $existingId = (int) ($existsStmt->fetchColumn() ?: 0);

                    if ($existingId > 0) {
                        $stmt = $pdo->prepare("
                            UPDATE agent_profile_api_keys
                            SET agent_name = :agent_name,
                                is_active = :is_active,
                                updated_at = CURRENT_TIMESTAMP
                            WHERE id = :id
                        ");
                        $stmt->execute([
                            ':id' => $existingId,
                            ':agent_name' => $agentName !== '' ? $agentName : null,
                            ':is_active' => $isActive,
                        ]);
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO agent_profile_api_keys (
                                agent_profile_id,
                                api_key_id,
                                agent_name,
                                is_active,
                                created_at,
                                updated_at
                            ) VALUES (
                                :agent_profile_id,
                                :api_key_id,
                                :agent_name,
                                :is_active,
                                CURRENT_TIMESTAMP,
                                CURRENT_TIMESTAMP
                            )
                        ");
                        $stmt->execute([
                            ':agent_profile_id' => $profileId,
                            ':api_key_id' => $apiKeyId,
                            ':agent_name' => $agentName !== '' ? $agentName : null,
                            ':is_active' => $isActive,
                        ]);
                    }
                    $agentes_flash = ['ok' => true, 'msg' => 'Enlace perfil/API key guardado.'];
                }
            } catch (Throwable $e) {
                $agentes_flash = ['ok' => false, 'msg' => 'No se pudo guardar el enlace: ' . $e->getMessage()];
            }
        }
    }

    if ($action === 'toggle_agent_profile_key') {
        $linkId = (int) ($_POST['link_id'] ?? 0);
        $nextState = isset($_POST['next_is_active']) ? 1 : 0;

        if ($linkId <= 0) {
            $agentes_flash = ['ok' => false, 'msg' => 'Enlace inválido.'];
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE agent_profile_api_keys
                    SET is_active = :is_active,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':id' => $linkId,
                    ':is_active' => $nextState,
                ]);
                $agentes_flash = [
                    'ok' => true,
                    'msg' => $nextState === 1 ? 'Enlace activado.' : 'Enlace desactivado.',
                ];
            } catch (Throwable $e) {
                $agentes_flash = ['ok' => false, 'msg' => 'No se pudo actualizar el enlace: ' . $e->getMessage()];
            }
        }
    }

    if ($action === 'delete_agent_profile_key') {
        $linkId = (int) ($_POST['link_id'] ?? 0);

        if ($linkId <= 0) {
            $agentes_flash = ['ok' => false, 'msg' => 'Enlace inválido.'];
        } else {
            try {
                $stmt = $pdo->prepare("
                    DELETE FROM agent_profile_api_keys
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':id' => $linkId,
                ]);
                $agentes_flash = ['ok' => true, 'msg' => 'Enlace eliminado.'];
            } catch (Throwable $e) {
                $agentes_flash = ['ok' => false, 'msg' => 'No se pudo eliminar el enlace: ' . $e->getMessage()];
            }
        }
    }

    if ($action === 'save_agent_knowledge_section') {
        $sectionId = (int) ($_POST['section_id'] ?? 0);
        $sectionKey = configuracion_agentes_normalize_slug((string) ($_POST['section_key'] ?? ''));
        $title = trim((string) ($_POST['section_title'] ?? ''));
        $contentMarkdown = trim((string) ($_POST['content_markdown'] ?? ''));
        $contentJson = configuracion_agentes_decode_json_object((string) ($_POST['content_json'] ?? '{}'));
        $sortOrder = max(0, min(100000, (int) ($_POST['sort_order'] ?? 100)));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($sectionKey === '' || $title === '') {
            $agentes_flash = ['ok' => false, 'msg' => 'La sección debe tener clave y título.'];
        } else {
            try {
                if ($sectionId > 0) {
                    $stmt = $pdo->prepare("
                        UPDATE agent_knowledge_sections
                        SET section_key = :section_key,
                            title = :title,
                            content_markdown = :content_markdown,
                            content_json = :content_json,
                            sort_order = :sort_order,
                            is_active = :is_active,
                            updated_by_user_id = :updated_by_user_id,
                            updated_at = CURRENT_TIMESTAMP
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':id' => $sectionId,
                        ':section_key' => $sectionKey,
                        ':title' => $title,
                        ':content_markdown' => $contentMarkdown !== '' ? $contentMarkdown : null,
                        ':content_json' => json_encode($contentJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        ':sort_order' => $sortOrder,
                        ':is_active' => $isActive,
                        ':updated_by_user_id' => $current_user_id ?: null,
                    ]);
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO agent_knowledge_sections (
                            section_key,
                            title,
                            content_markdown,
                            content_json,
                            sort_order,
                            is_active,
                            updated_by_user_id,
                            created_at,
                            updated_at
                        ) VALUES (
                            :section_key,
                            :title,
                            :content_markdown,
                            :content_json,
                            :sort_order,
                            :is_active,
                            :updated_by_user_id,
                            CURRENT_TIMESTAMP,
                            CURRENT_TIMESTAMP
                        )
                    ");
                    $stmt->execute([
                        ':section_key' => $sectionKey,
                        ':title' => $title,
                        ':content_markdown' => $contentMarkdown !== '' ? $contentMarkdown : null,
                        ':content_json' => json_encode($contentJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        ':sort_order' => $sortOrder,
                        ':is_active' => $isActive,
                        ':updated_by_user_id' => $current_user_id ?: null,
                    ]);
                }
                $agentes_flash = ['ok' => true, 'msg' => 'Sección de conocimiento guardada.'];
            } catch (Throwable $e) {
                $agentes_flash = ['ok' => false, 'msg' => 'No se pudo guardar la sección: ' . $e->getMessage()];
            }
        }
    }
}

$profilesStmt = $pdo->query("
    SELECT
        p.*,
        COUNT(DISTINCT apk.id) AS linked_keys_count
    FROM agent_profiles p
    LEFT JOIN agent_profile_api_keys apk
        ON apk.agent_profile_id = p.id
    GROUP BY p.id
    ORDER BY p.is_active DESC, p.updated_at DESC, p.id DESC
");
$agentProfiles = $profilesStmt ? ($profilesStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

$profileLinksStmt = $pdo->prepare("
    SELECT
        apk.id,
        apk.agent_profile_id,
        apk.api_key_id,
        apk.agent_name,
        apk.is_active,
        apk.last_used_at,
        ak.name AS api_key_name,
        ak.scopes,
        ak.is_active AS api_key_is_active
    FROM agent_profile_api_keys apk
    INNER JOIN api_keys ak ON ak.id = apk.api_key_id
        AND ak.user_id = :user_id
    ORDER BY apk.updated_at DESC, apk.id DESC
");
$profileLinksStmt->execute([':user_id' => $current_user_id]);
$profileLinksRows = $profileLinksStmt ? ($profileLinksStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
$profileLinksByProfile = [];
foreach ($profileLinksRows as $row) {
    $profileLinksByProfile[(int) ($row['agent_profile_id'] ?? 0)][] = $row;
}

$apiKeysStmt = $pdo->prepare("
    SELECT id, name, scopes, is_active, expires_at, rate_limit_per_min
    FROM api_keys
    WHERE user_id = :user_id
      AND is_active = 1
      AND (expires_at IS NULL OR expires_at >= CURRENT_TIMESTAMP)
    ORDER BY is_active DESC, id DESC
    LIMIT 200
");
$apiKeysStmt->execute([':user_id' => $current_user_id]);
$availableApiKeys = $apiKeysStmt ? ($apiKeysStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

$sectionsStmt = $pdo->query("
    SELECT *
    FROM agent_knowledge_sections
    ORDER BY sort_order ASC, section_key ASC
");
$knowledgeSections = $sectionsStmt ? ($sectionsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

$memoryStmt = $pdo->query("
    SELECT
        ame.id,
        ame.api_key_id,
        ame.entity_type,
        ame.entity_id,
        ame.memory_type,
        ame.summary_text,
        ame.priority,
        ame.updated_at,
        ak.name AS api_key_name
    FROM agent_memory_entries ame
    INNER JOIN api_keys ak ON ak.id = ame.api_key_id
    ORDER BY ame.updated_at DESC, ame.id DESC
    LIMIT 12
");
$recentMemory = $memoryStmt ? ($memoryStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

$activityStmt = $pdo->query("
    SELECT
        aal.id,
        aal.api_key_id,
        aal.agent_profile_id,
        aal.agent_name,
        aal.correlation_id,
        aal.event_type,
        aal.resource,
        aal.status_code,
        aal.created_at,
        aal.request_meta_json,
        aal.response_meta_json,
        ak.name AS api_key_name,
        ap.name AS profile_name
    FROM agent_activity_log aal
    LEFT JOIN api_keys ak ON ak.id = aal.api_key_id
    LEFT JOIN agent_profiles ap ON ap.id = aal.agent_profile_id
    ORDER BY aal.created_at DESC, aal.id DESC
    LIMIT 12
");
$recentActivity = $activityStmt ? ($activityStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

$overviewStmt = $pdo->query("
    SELECT
        (SELECT COUNT(*) FROM agent_profiles WHERE is_active = 1) AS active_profiles,
        (SELECT COUNT(*) FROM agent_profile_api_keys WHERE is_active = 1) AS active_links,
        (SELECT COUNT(*) FROM agent_knowledge_sections WHERE is_active = 1) AS active_sections,
        (SELECT COUNT(*) FROM agent_memory_entries WHERE expires_at IS NULL OR expires_at >= CURRENT_TIMESTAMP) AS live_memory
");
$overview = $overviewStmt ? ($overviewStmt->fetch(PDO::FETCH_ASSOC) ?: []) : [];

$previewApiKeyId = (int) ($_GET['preview_api_key_id'] ?? 0);
if ($previewApiKeyId <= 0 && !empty($profileLinksRows)) {
    $previewApiKeyId = (int) ($profileLinksRows[0]['api_key_id'] ?? 0);
}
if ($previewApiKeyId <= 0 && !empty($availableApiKeys)) {
    $previewApiKeyId = (int) ($availableApiKeys[0]['id'] ?? 0);
}

$previewApiKey = null;
foreach ($availableApiKeys as $apiKeyRow) {
    if ((int) ($apiKeyRow['id'] ?? 0) === $previewApiKeyId) {
        $previewApiKey = $apiKeyRow;
        break;
    }
}

$previewRuntime = null;
$previewKnowledge = null;
$previewMarkdown = null;
$previewError = null;
if (is_array($previewApiKey)) {
    try {
        $previewApiKey['scopes'] = json_decode((string) ($previewApiKey['scopes'] ?? '[]'), true) ?: [];
        $knowledgeService = new \App\Agent\AgentKnowledgeService($pdo, $previewApiKey, dirname(__DIR__));
        $previewRuntime = $knowledgeService->runtimeProfile();
        $previewKnowledge = $knowledgeService->knowledge();
        $previewMarkdown = $knowledgeService->instructionsMarkdown();
    } catch (Throwable $e) {
        $previewError = $e->getMessage();
    }
}

$prettyJson = static function ($value): string {
    $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return is_string($json) ? $json : '{}';
};
?>

<div class="core-pines-tabs space-y-6" data-agent-tabs-root="1" data-core-pines-tabs="1" data-core-pines-tabs-variant="buttons">
    <div data-ds-component="module-hero" class="rounded-[1.75rem] border border-tertiary/15 bg-surface/95 p-6 shadow-[0_18px_48px_-32px_rgba(15,23,42,0.32)]">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
            <div>
                <p class="label-mono text-secondary mb-1">Control agentic</p>
                <h3 class="text-2xl font-display font-bold tracking-tight text-primary uppercase">Agentes IA</h3>
                <p class="mt-2 max-w-3xl text-sm text-secondary">
                    Reorganiza perfiles, conocimiento, preview y actividad desde una shell más clara para operadores no técnicos.
                </p>
                <div class="mt-2">
                    <?php echo crm_config_ui_tooltip('Memoria y conocimiento vivo', 'Esta sección gobierna qué ve un agente al conectarse por API, cómo se enlaza a una key concreta y qué memoria remota deja tras actuar.'); ?>
                </div>
            </div>
            <div data-ds-component="hero-actions" class="flex flex-wrap items-center gap-2"></div>
        </div>
        <?php if (is_array($agentes_flash)): ?>
            <div class="mt-4 rounded-2xl border px-4 py-3 text-sm <?php echo !empty($agentes_flash['ok']) ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-rose-200 bg-rose-50 text-rose-700'; ?>">
                <?php echo s((string) ($agentes_flash['msg'] ?? '')); ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <div class="admin-shell-card rounded-[1.5rem] p-5">
            <p class="label-mono text-[10px] text-secondary">Perfiles activos</p>
            <p class="mt-2 text-3xl font-display font-bold text-primary"><?php echo (int) ($overview['active_profiles'] ?? 0); ?></p>
        </div>
        <div class="admin-shell-card rounded-[1.5rem] p-5">
            <p class="label-mono text-[10px] text-secondary">Links key/perfil</p>
            <p class="mt-2 text-3xl font-display font-bold text-primary"><?php echo (int) ($overview['active_links'] ?? 0); ?></p>
        </div>
        <div class="admin-shell-card rounded-[1.5rem] p-5">
            <p class="label-mono text-[10px] text-secondary">Bloques editables</p>
            <p class="mt-2 text-3xl font-display font-bold text-primary"><?php echo (int) ($overview['active_sections'] ?? 0); ?></p>
        </div>
        <div class="admin-shell-card rounded-[1.5rem] p-5">
            <p class="label-mono text-[10px] text-secondary">Memorias vigentes</p>
            <p class="mt-2 text-3xl font-display font-bold text-primary"><?php echo (int) ($overview['live_memory'] ?? 0); ?></p>
        </div>
    </div>

    <div class="core-pines-tabs__nav admin-shell-card rounded-[1.5rem] p-3 md:p-4">
        <?php /* La pista la pinta el contenedor: `admin-shell-card` es casi blanco y `segment` marca en blanco. */ ?>
        <div class="core-pines-tabs__list ui-selectable-track flex flex-wrap items-center gap-1 rounded-2xl p-1" role="tablist" aria-label="Secciones de agentes IA">
            <button id="agent-tab-trigger-resumen" type="button" role="tab" aria-selected="true" tabindex="0" aria-controls="agent-tab-panel-resumen" data-core-pines-tab-trigger="1" data-agent-tab-trigger="resumen" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('segment'); ?>">
                Resumen
            </button>
            <button id="agent-tab-trigger-perfiles" type="button" role="tab" aria-selected="false" tabindex="-1" aria-controls="agent-tab-panel-perfiles" data-core-pines-tab-trigger="1" data-agent-tab-trigger="perfiles" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('segment'); ?>">
                Perfiles
            </button>
            <button id="agent-tab-trigger-conocimiento" type="button" role="tab" aria-selected="false" tabindex="-1" aria-controls="agent-tab-panel-conocimiento" data-core-pines-tab-trigger="1" data-agent-tab-trigger="conocimiento" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('segment'); ?>">
                Conocimiento
            </button>
            <button id="agent-tab-trigger-preview" type="button" role="tab" aria-selected="false" tabindex="-1" aria-controls="agent-tab-panel-preview" data-core-pines-tab-trigger="1" data-agent-tab-trigger="preview" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('segment'); ?>">
                Preview
            </button>
            <button id="agent-tab-trigger-actividad" type="button" role="tab" aria-selected="false" tabindex="-1" aria-controls="agent-tab-panel-actividad" data-core-pines-tab-trigger="1" data-agent-tab-trigger="actividad" class="core-pines-tabs__trigger <?php echo ui_selectable_classes('segment'); ?>">
                Actividad
            </button>
        </div>
    </div>

    <section id="agent-tab-panel-resumen" role="tabpanel" aria-labelledby="agent-tab-trigger-resumen" data-core-pines-tabs-panel="1" data-agent-tab-panel="resumen" class="core-pines-tabs__panel space-y-6">
        <div class="grid gap-6 xl:grid-cols-12">
            <div class="xl:col-span-7 admin-shell-card rounded-[1.5rem] p-6">
                <p class="label-mono text-[10px] text-secondary">Vista general</p>
                <h4 class="mt-2 text-lg font-semibold text-primary">Qué necesita un usuario normal para entender esta sección</h4>
                <div class="mt-4 grid gap-3 md:grid-cols-3">
                    <button type="button" data-agent-tab-trigger="perfiles" class="rounded-2xl border border-secondary/10 bg-surface/80 p-4 text-left transition hover:border-tertiary/35 hover:bg-neutral/30">
                        <p class="label-mono text-[10px] text-secondary">1. Identidad</p>
                        <p class="mt-2 text-sm font-semibold text-primary">Definir perfiles y enlazar API keys</p>
                    </button>
                    <button type="button" data-agent-tab-trigger="conocimiento" class="rounded-2xl border border-secondary/10 bg-surface/80 p-4 text-left transition hover:border-tertiary/35 hover:bg-neutral/30">
                        <p class="label-mono text-[10px] text-secondary">2. Contexto</p>
                        <p class="mt-2 text-sm font-semibold text-primary">Mantener bloques vivos de conocimiento</p>
                    </button>
                    <button type="button" data-agent-tab-trigger="preview" class="rounded-2xl border border-secondary/10 bg-surface/80 p-4 text-left transition hover:border-tertiary/35 hover:bg-neutral/30">
                        <p class="label-mono text-[10px] text-secondary">3. Verificación</p>
                        <p class="mt-2 text-sm font-semibold text-primary">Comprobar exactamente qué verá el agente</p>
                    </button>
                </div>
            </div>
            <div class="xl:col-span-5 admin-shell-card rounded-[1.5rem] p-6">
                <p class="label-mono text-[10px] text-secondary">Regla operativa</p>
                <p class="mt-2 text-sm text-primary">
                    Primero se configura el perfil, después se vincula con una API key y por último se valida en el preview. La memoria y la actividad quedan separadas para auditoría.
                </p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" data-agent-tab-trigger="perfiles" class="<?php echo ui_button_classes('primary', 'sm'); ?>">
                        Configurar perfiles
                    </button>
                    <button type="button" data-agent-tab-trigger="actividad" class="<?php echo ui_button_classes('secondary', 'sm'); ?>">
                        Revisar actividad
                    </button>
                </div>
            </div>
        </div>

        <?php include __DIR__ . '/partials/agent_activity_cards.php'; ?>
    </section>

    <section id="agent-tab-panel-perfiles" role="tabpanel" aria-labelledby="agent-tab-trigger-perfiles" data-core-pines-tabs-panel="1" data-agent-tab-panel="perfiles" class="core-pines-tabs__panel space-y-6" hidden>
        <div class="admin-shell-card rounded-[1.5rem] p-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Perfiles activos</p>
                    <p class="text-sm font-semibold text-primary">Gestiona agentes existentes y abre el alta solo cuando la necesites</p>
                </div>
                <button
                    type="button"
                    data-agent-profile-open
                    class="<?php echo ui_button_classes('secondary', 'md', true); ?> self-start"
                    aria-label="Crear nuevo perfil de agente"
                    title="Nuevo perfil"
                >
                    +
                </button>
            </div>
        </div>

        <div class="min-w-0 space-y-6">
                <?php if (empty($agentProfiles)): ?>
                    <div class="admin-shell-card rounded-[1.5rem] p-6">
                        <p class="text-sm text-secondary">Todavía no hay perfiles creados.</p>
                    </div>
                <?php endif; ?>

                <?php foreach ($agentProfiles as $profile): ?>
                    <?php
                    $profileId = (int) ($profile['id'] ?? 0);
                    $profileScopes = json_decode((string) ($profile['default_scopes_json'] ?? '[]'), true) ?: [];
                    $profileKnowledgePolicy = json_decode((string) ($profile['knowledge_policy_json'] ?? '{}'), true) ?: [];
                    $profileConfirmation = json_decode((string) ($profile['confirmation_policy_json'] ?? '{}'), true) ?: [];
                    $profileLinks = $profileLinksByProfile[$profileId] ?? [];
                    ?>
                    <details class="admin-shell-card w-full min-w-0 overflow-hidden rounded-[1.5rem] p-5" data-agent-profile-details="<?php echo $profileId; ?>" open>
                        <summary class="grid min-w-0 list-none grid-cols-[minmax(0,1fr)_auto] items-start gap-3 cursor-pointer">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-primary break-words"><?php echo s((string) ($profile['name'] ?? 'Perfil')); ?></p>
                                <p class="label-mono mt-1 break-words text-[10px] text-secondary"><?php echo s((string) ($profile['slug'] ?? '')); ?> · <?php echo (int) ($profile['linked_keys_count'] ?? 0); ?> keys enlazadas</p>
                            </div>
                            <span class="shrink-0 <?php echo ui_badge_classes((int) ($profile['is_active'] ?? 0) === 1 ? 'success' : 'neutral', 'soft', 'sm'); ?>">
                                <?php echo (int) ($profile['is_active'] ?? 0) === 1 ? 'Activo' : 'Inactivo'; ?>
                            </span>
                        </summary>
                        <div class="mt-4 min-w-0 space-y-4">
                            <form hx-post="router.php?view=configuracion_agentes" hx-target="#config-seccion" class="space-y-3">
                                <input type="hidden" name="_action" value="update_agent_profile">
                                <input type="hidden" name="profile_id" value="<?php echo $profileId; ?>">
                                <div class="grid gap-3 md:grid-cols-2">
                                    <div>
                                        <label class="block text-xs font-semibold text-primary mb-1">Nombre</label>
                                        <input type="text" name="profile_name" value="<?php echo s((string) ($profile['name'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-primary mb-1">Identificador</label>
                                        <input type="text" name="profile_slug" value="<?php echo s((string) ($profile['slug'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-primary mb-1">Descripción</label>
                                    <input type="text" name="profile_description" value="<?php echo s((string) ($profile['description'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-primary mb-1">Instrucción base</label>
                                    <textarea name="base_instruction" rows="4" class="<?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) ($profile['base_instruction'] ?? '')); ?></textarea>
                                </div>
                                <div class="grid gap-3 md:grid-cols-3">
                                    <div>
                                        <label class="block text-xs font-semibold text-primary mb-1">Resumen memoria</label>
                                        <input type="number" name="max_memory_summary_chars" min="200" max="2000" value="<?php echo (int) ($profileKnowledgePolicy['max_memory_summary_chars'] ?? 800); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-primary mb-1">Detalle memoria</label>
                                        <input type="number" name="max_memory_detail_chars" min="500" max="20000" value="<?php echo (int) ($profileKnowledgePolicy['max_memory_detail_chars'] ?? 4000); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-primary mb-1">TTL días</label>
                                        <input type="number" name="default_memory_ttl_days" min="1" max="365" value="<?php echo (int) ($profileKnowledgePolicy['default_memory_ttl_days'] ?? 30); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-primary mb-1">Scopes por defecto</label>
                                    <input type="text" name="default_scopes" value="<?php echo s(implode(', ', $profileScopes)); ?>" class="<?php echo ui_field_classes('text'); ?>">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-primary mb-1">Reglas de confirmación (JSON)</label>
                                    <textarea name="confirmation_policy_json" rows="3" class="<?php echo ui_field_classes('textarea'); ?>"><?php echo s($prettyJson($profileConfirmation)); ?></textarea>
                                </div>
                                <label class="inline-flex items-center gap-2 text-sm text-primary">
                                    <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="is_active" value="1" <?php echo (int) ($profile['is_active'] ?? 0) === 1 ? 'checked' : ''; ?>>
                                    Perfil activo
                                </label>
                                <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                                    Guardar perfil
                                </button>
                            </form>

                            <div class="min-w-0 rounded-2xl border border-secondary/10 bg-surface/60 p-4">
                                <p class="text-sm font-semibold text-primary mb-3">Enlazar API key</p>
                                <form hx-post="router.php?view=configuracion_agentes" hx-target="#config-seccion" class="grid gap-3 md:grid-cols-4">
                                    <input type="hidden" name="_action" value="upsert_agent_profile_key">
                                    <input type="hidden" name="profile_id" value="<?php echo $profileId; ?>">
                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-semibold text-primary mb-1">API key</label>
                                        <select name="api_key_id" data-core-select data-core-select-search="false" data-core-select-placeholder="Selecciona una API key activa" class="<?php echo ui_field_classes('select'); ?>">
                                            <option value="">Selecciona una API key</option>
                                            <?php foreach ($availableApiKeys as $apiKeyRow): ?>
                                                <option value="<?php echo (int) ($apiKeyRow['id'] ?? 0); ?>">
                                                    <?php echo s((string) ($apiKeyRow['name'] ?? '')); ?> · #<?php echo (int) ($apiKeyRow['id'] ?? 0); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-primary mb-1">Agent name</label>
                                        <input type="text" name="agent_name" placeholder="Hermes" class="<?php echo ui_field_classes('text'); ?>">
                                    </div>
                                    <label class="inline-flex items-center gap-2 text-sm text-primary md:self-end">
                                        <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="is_active" value="1" checked>
                                        Link activo
                                    </label>
                                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?> md:col-span-4">
                                        Guardar enlace
                                    </button>
                                </form>

                                <?php if (!empty($profileLinks)): ?>
                                    <div class="mt-4 space-y-2">
                                        <?php foreach ($profileLinks as $link): ?>
                                            <?php $linkScopes = json_decode((string) ($link['scopes'] ?? '[]'), true) ?: []; ?>
                                            <div class="min-w-0 rounded-2xl border border-secondary/10 bg-surface/80 px-4 py-3">
                                                <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                                                    <div class="min-w-0">
                                                        <p class="text-sm font-semibold text-primary break-words"><?php echo s((string) ($link['agent_name'] ?: $link['api_key_name'] ?: 'API key')); ?></p>
                                                        <p class="label-mono mt-1 break-words text-[10px] text-secondary">
                                                            key #<?php echo (int) ($link['api_key_id'] ?? 0); ?> · <?php echo s((string) ($link['api_key_name'] ?? '')); ?> · <?php echo s(implode(', ', $linkScopes)); ?>
                                                        </p>
                                                        <div class="mt-2 flex flex-wrap gap-2">
                                                            <span class="<?php echo (int) ($link['is_active'] ?? 0) === 1 ? ui_badge_classes('success', 'soft', 'md', true) : ui_badge_classes('neutral', 'soft', 'md', true); ?>">
                                                                <?php echo (int) ($link['is_active'] ?? 0) === 1 ? 'Link activo' : 'Link inactivo'; ?>
                                                            </span>
                                                            <span class="<?php echo (int) ($link['api_key_is_active'] ?? 0) === 1 ? ui_badge_classes('info', 'soft', 'md', true) : ui_badge_classes('warning', 'soft', 'md', true); ?>">
                                                                <?php echo (int) ($link['api_key_is_active'] ?? 0) === 1 ? 'API key activa' : 'API key inactiva'; ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div class="flex flex-wrap gap-2 md:justify-end">
                                                        <form hx-post="router.php?view=configuracion_agentes" hx-target="#config-seccion">
                                                            <input type="hidden" name="_action" value="toggle_agent_profile_key">
                                                            <input type="hidden" name="link_id" value="<?php echo (int) ($link['id'] ?? 0); ?>">
                                                            <input type="hidden" name="next_is_active" value="<?php echo (int) ($link['is_active'] ?? 0) === 1 ? '0' : '1'; ?>">
                                                            <button type="submit" class="<?php echo ui_button_classes('secondary', 'sm', true); ?>">
                                                                <?php echo (int) ($link['is_active'] ?? 0) === 1 ? 'Desactivar' : 'Reactivar'; ?>
                                                            </button>
                                                        </form>
                                                        <form hx-post="router.php?view=configuracion_agentes" hx-target="#config-seccion" onsubmit="return window.confirm('Se eliminará el enlace entre este perfil y la API key.');">
                                                            <input type="hidden" name="_action" value="delete_agent_profile_key">
                                                            <input type="hidden" name="link_id" value="<?php echo (int) ($link['id'] ?? 0); ?>">
                                                            <button type="submit" class="<?php echo ui_button_classes('danger', 'sm'); ?>">
                                                                Desvincular
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="mt-4 text-sm text-secondary">Este perfil todavía no tiene API keys enlazadas.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </details>
                <?php endforeach; ?>
        </div>

        <div
            id="agent-profile-modal"
            data-agent-profile-modal
            data-core-pines-modal-root="1"
            data-core-pines-modal-variant="settings"
            hidden
            aria-hidden="true"
            class="core-pines-modal core-pines-modal--settings core-pines-modal--wide"
        >
            <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
            <div class="core-pines-modal__viewport">
                <section role="dialog" aria-modal="true" aria-labelledby="agent-profile-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
                <header class="core-pines-modal__header">
                    <div>
                        <p class="core-pines-modal__eyebrow">Control agentic · Perfiles</p>
                        <h3 id="agent-profile-modal-title" class="core-pines-modal__title">Nuevo perfil de agente</h3>
                        <p class="core-pines-modal__description">Define identidad, memoria y reglas de confirmación para un agente reutilizable.</p>
                    </div>
                    <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__close inline-flex h-9 w-9 items-center justify-center rounded-lg" aria-label="Cerrar alta de perfil">×</button>
                </header>
                <form hx-post="router.php?view=configuracion_agentes" hx-target="#config-seccion"
                      hx-on::after-request="window.CorePines.closeModal('agent-profile-modal')"
                      class="core-pines-modal__form">
                    <input type="hidden" name="_action" value="create_agent_profile">
                    <div class="core-pines-modal__body">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="core-pines-modal__field">
                            <label for="agent-profile-name">Nombre</label>
                            <input id="agent-profile-name" type="text" name="profile_name" required class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="core-pines-modal__field">
                            <label for="agent-profile-slug">Identificador</label>
                            <input id="agent-profile-slug" type="text" name="profile_slug" placeholder="hermes-default" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="agent-profile-description">Descripción</label>
                        <input id="agent-profile-description" type="text" name="profile_description" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="agent-profile-instruction">Instrucción base</label>
                        <textarea id="agent-profile-instruction" name="base_instruction" rows="4" class="core-pines-modal__input <?php echo ui_field_classes('textarea'); ?>"></textarea>
                    </div>
                    <div class="grid gap-3 md:grid-cols-3">
                        <div class="core-pines-modal__field">
                            <label for="agent-profile-memory-summary">Resumen memoria</label>
                            <input id="agent-profile-memory-summary" type="number" name="max_memory_summary_chars" min="200" max="2000" value="800" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="core-pines-modal__field">
                            <label for="agent-profile-memory-detail">Detalle memoria</label>
                            <input id="agent-profile-memory-detail" type="number" name="max_memory_detail_chars" min="500" max="20000" value="4000" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="core-pines-modal__field">
                            <label for="agent-profile-memory-ttl">TTL días</label>
                            <input id="agent-profile-memory-ttl" type="number" name="default_memory_ttl_days" min="1" max="365" value="30" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                        </div>
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="agent-profile-scopes">Scopes por defecto</label>
                        <input id="agent-profile-scopes" type="text" name="default_scopes" value="agent:read, corechat:read, corechat:write" class="core-pines-modal__input <?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="core-pines-modal__field">
                        <label for="agent-profile-confirmation-policy">Reglas de confirmación (JSON)</label>
                        <textarea id="agent-profile-confirmation-policy" name="confirmation_policy_json" rows="3" class="core-pines-modal__input <?php echo ui_field_classes('textarea'); ?>">{&quot;mode&quot;:&quot;mixed&quot;}</textarea>
                    </div>
                    <label class="core-pines-modal__toggle">
                            <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="is_active" value="1" checked>
                            Perfil activo
                    </label>
                    </div>
                    <footer class="core-pines-modal__footer">
                        <button type="button" data-core-pines-modal-close="1" class="core-pines-modal__secondary-action <?php echo ui_button_classes('secondary', 'md'); ?>">Cancelar</button>
                        <button type="submit" class="core-pines-modal__primary-action <?php echo ui_button_classes('primary', 'md'); ?>">Crear perfil</button>
                    </footer>
                </form>
                </section>
            </div>
        </div>
    </section>

    <section id="agent-tab-panel-conocimiento" role="tabpanel" aria-labelledby="agent-tab-trigger-conocimiento" data-core-pines-tabs-panel="1" data-agent-tab-panel="conocimiento" class="core-pines-tabs__panel space-y-6" hidden>
        <div class="admin-shell-card rounded-[1.5rem] p-5 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Conocimiento editable</p>
                    <p class="text-sm font-semibold text-primary">Bloques que el agente debe leer siempre</p>
                </div>
            </div>
            <?php foreach ($knowledgeSections as $section): ?>
                <?php $sectionContentJson = json_decode((string) ($section['content_json'] ?? '{}'), true) ?: []; ?>
                <form hx-post="router.php?view=configuracion_agentes" hx-target="#config-seccion" class="rounded-2xl border border-secondary/10 bg-surface/70 p-4 space-y-3">
                    <input type="hidden" name="_action" value="save_agent_knowledge_section">
                    <input type="hidden" name="section_id" value="<?php echo (int) ($section['id'] ?? 0); ?>">
                    <div class="grid gap-3 md:grid-cols-3">
                        <div>
                            <label class="block text-xs font-semibold text-primary mb-1">Clave</label>
                            <input type="text" name="section_key" value="<?php echo s((string) ($section['section_key'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-primary mb-1">Título</label>
                            <input type="text" name="section_title" value="<?php echo s((string) ($section['title'] ?? '')); ?>" class="<?php echo ui_field_classes('text'); ?>">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-primary mb-1">Markdown operativo</label>
                        <textarea name="content_markdown" rows="5" class="<?php echo ui_field_classes('textarea'); ?>"><?php echo s((string) ($section['content_markdown'] ?? '')); ?></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-primary mb-1">Datos estructurados (JSON, opcional)</label>
                        <textarea name="content_json" rows="3" class="<?php echo ui_field_classes('textarea'); ?>"><?php echo s($prettyJson($sectionContentJson)); ?></textarea>
                    </div>
                    <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                        <div class="flex items-center gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-primary mb-1">Orden</label>
                                <input type="number" name="sort_order" min="0" max="100000" value="<?php echo (int) ($section['sort_order'] ?? 100); ?>" class="w-28 <?php echo ui_field_classes('text', 'md', 'auto'); ?>">
                            </div>
                            <label class="inline-flex items-center gap-2 text-sm text-primary md:pt-6">
                                <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="is_active" value="1" <?php echo (int) ($section['is_active'] ?? 0) === 1 ? 'checked' : ''; ?>>
                                Activa
                            </label>
                        </div>
                        <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                            Guardar sección
                        </button>
                    </div>
                </form>
            <?php endforeach; ?>

            <form hx-post="router.php?view=configuracion_agentes" hx-target="#config-seccion" class="rounded-2xl border border-dashed border-secondary/20 bg-surface/70 p-4 space-y-3">
                <input type="hidden" name="_action" value="save_agent_knowledge_section">
                <div class="grid gap-3 md:grid-cols-3">
                    <div>
                        <label class="block text-xs font-semibold text-primary mb-1">Nueva clave</label>
                        <input type="text" name="section_key" placeholder="tenant_sales_rules" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-primary mb-1">Título</label>
                        <input type="text" name="section_title" placeholder="Reglas comerciales del tenant" class="<?php echo ui_field_classes('text'); ?>">
                    </div>
                </div>
                <textarea name="content_markdown" rows="4" placeholder="Describe aquí reglas, tono, límites, prioridades o excepciones del cliente." class="<?php echo ui_field_classes('textarea'); ?>"></textarea>
                <div class="flex items-center justify-between gap-3">
                    <input type="hidden" name="content_json" value="{}">
                    <input type="hidden" name="sort_order" value="130">
                    <label class="inline-flex items-center gap-2 text-sm text-primary">
                        <input class="<?php echo ui_field_classes('choice'); ?>" type="checkbox" name="is_active" value="1" checked>
                        Crear activa
                    </label>
                    <button type="submit" class="<?php echo ui_button_classes('primary', 'md'); ?>">
                        Añadir bloque
                    </button>
                </div>
            </form>
        </div>
    </section>

    <section id="agent-tab-panel-preview" role="tabpanel" aria-labelledby="agent-tab-trigger-preview" data-core-pines-tabs-panel="1" data-agent-tab-panel="preview" class="core-pines-tabs__panel space-y-6" hidden>
        <div class="admin-shell-card rounded-[1.5rem] p-5 space-y-4">
            <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="label-mono text-[10px] text-secondary">Preview vivo</p>
                    <p class="text-sm font-semibold text-primary">Lo que realmente verá el agente al conectarse</p>
                </div>
                <form data-core-select-engine="native" hx-get="router.php" hx-target="#config-seccion" hx-swap="innerHTML" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="view" value="configuracion_agentes">
                    <select name="preview_api_key_id" data-core-select data-core-select-search="false" data-core-select-placeholder="Selecciona una API key activa" class="<?php echo ui_field_classes('select', 'md', 'auto'); ?>">
                        <?php foreach ($availableApiKeys as $apiKeyRow): ?>
                            <option value="<?php echo (int) ($apiKeyRow['id'] ?? 0); ?>" <?php echo (int) ($apiKeyRow['id'] ?? 0) === $previewApiKeyId ? 'selected' : ''; ?>>
                                <?php echo s((string) ($apiKeyRow['name'] ?? '')); ?> · #<?php echo (int) ($apiKeyRow['id'] ?? 0); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="<?php echo ui_button_classes('secondary', 'md'); ?>">
                        Cambiar preview
                    </button>
                </form>
            </div>

            <?php if ($previewError !== null): ?>
                <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                    No se pudo generar el preview: <?php echo s($previewError); ?>
                </div>
            <?php elseif ($previewRuntime !== null && $previewKnowledge !== null): ?>
                <div class="grid gap-4 xl:grid-cols-2">
                    <div class="rounded-2xl border border-secondary/10 bg-surface/80 p-4">
                        <p class="text-sm font-semibold text-primary mb-2">Runtime profile</p>
                        <pre class="overflow-auto rounded-2xl bg-slate-950 px-4 py-3 text-[11px] leading-5 text-slate-100"><?php echo s($prettyJson($previewRuntime)); ?></pre>
                    </div>
                    <div class="rounded-2xl border border-secondary/10 bg-surface/80 p-4">
                        <p class="text-sm font-semibold text-primary mb-2">Instructions.md renderizado</p>
                        <pre class="overflow-auto rounded-2xl bg-slate-950 px-4 py-3 text-[11px] leading-5 text-slate-100"><?php echo s((string) $previewMarkdown); ?></pre>
                    </div>
                </div>
            <?php else: ?>
                <p class="text-sm text-secondary">No hay API keys disponibles para generar preview.</p>
            <?php endif; ?>
        </div>
    </section>

    <section id="agent-tab-panel-actividad" role="tabpanel" aria-labelledby="agent-tab-trigger-actividad" data-core-pines-tabs-panel="1" data-agent-tab-panel="actividad" class="core-pines-tabs__panel space-y-6" hidden>
        <?php include __DIR__ . '/partials/agent_activity_cards.php'; ?>
    </section>
</div>

<script data-fragment-script="configuracion-agentes-tabs">
(function () {
    const root = document.querySelector('[data-agent-tabs-root="1"]');
    if (!(root instanceof HTMLElement) || root.dataset.agentTabsBound === '1') {
        return;
    }
    root.dataset.agentTabsBound = '1';

    const storageKey = 'crm-config-agentes-tab';
    const profileStateKey = 'crm-config-agentes-profile-open-state';
    const coreTriggers = Array.from(root.querySelectorAll('[data-core-pines-tab-trigger="1"]'));
    const panels = Array.from(root.querySelectorAll('[data-core-pines-tabs-panel="1"]'));

    const hasTab = function (name) {
        return panels.some(function (panel) {
            return String(panel.getAttribute('data-agent-tab-panel') || '') === String(name || '');
        });
    };

    const saveTab = function (name) {
        try {
            window.sessionStorage.setItem(storageKey, name);
        } catch (_) {
        }
    };

    const loadTab = function () {
        try {
            return window.sessionStorage.getItem(storageKey) || '';
        } catch (_) {
            return '';
        }
    };

    const loadProfileState = function () {
        try {
            const raw = window.localStorage.getItem(profileStateKey);
            if (!raw) {
                return {};
            }
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch (_) {
            return {};
        }
    };

    const saveProfileState = function (state) {
        try {
            window.localStorage.setItem(profileStateKey, JSON.stringify(state || {}));
        } catch (_) {
        }
    };

    const setActiveTab = function (name) {
        const target = hasTab(name) ? name : 'resumen';
        const coreTrigger = coreTriggers.find(function (trigger) {
            return String(trigger.getAttribute('data-agent-tab-trigger') || '') === target;
        });
        if (coreTrigger instanceof HTMLElement && window.CorePines && typeof window.CorePines.activateTab === 'function') {
            window.CorePines.activateTab(coreTrigger);
        }
        saveTab(target);
    };

    root.addEventListener('click', function (event) {
        const trigger = event.target instanceof Element ? event.target.closest('[data-agent-tab-trigger]') : null;
        if (!(trigger instanceof HTMLElement)) {
            return;
        }
        setActiveTab(trigger.getAttribute('data-agent-tab-trigger') || 'resumen');
    });

    if (window.CorePines && typeof window.CorePines.mountTabs === 'function') {
        window.CorePines.mountTabs(document);
    }
    setActiveTab(loadTab() || 'resumen');

    const openButton = root.querySelector('[data-agent-profile-open]');
    const profileDetails = Array.from(root.querySelectorAll('[data-agent-profile-details]'));
    const profileState = loadProfileState();

    if (window.CorePines && typeof window.CorePines.mountModals === 'function') {
        window.CorePines.mountModals(root);
    }

    if (openButton instanceof HTMLElement) {
        openButton.addEventListener('click', function () {
            window.CorePines.openModal('agent-profile-modal', { initialFocus: '#agent-profile-name' });
        });
    }

    profileDetails.forEach(function (item) {
        if (!(item instanceof HTMLDetailsElement)) {
            return;
        }
        const profileId = String(item.getAttribute('data-agent-profile-details') || '').trim();
        if (profileId !== '' && Object.prototype.hasOwnProperty.call(profileState, profileId)) {
            item.open = profileState[profileId] === true;
        }
        item.addEventListener('toggle', function () {
            if (profileId === '') {
                return;
            }
            profileState[profileId] = item.open === true;
            saveProfileState(profileState);
        });
    });
})();
</script>
