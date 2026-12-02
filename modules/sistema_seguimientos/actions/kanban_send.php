<?php
require_once __DIR__ . '/_guard.php';
$guard = sistema_seguimientos_action_bootstrap(__FILE__, ['gpc_kanban.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */
require_once __DIR__ . '/_common.php';

$id   = (int)gpc_post('id', 0);
$kind = (string)gpc_post('kind', 'whatsapp');
$body = trim((string)gpc_post('body', ''));
if ($id <= 0) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'ID requerido.']);
    exit;
}
if (!in_array($kind, ['whatsapp','email','call_script'], true)) {
    $kind = 'whatsapp';
}
$kindLabel = match ($kind) {
    'whatsapp'    => 'WhatsApp',
    'email'       => 'Email',
    'call_script' => 'Llamada',
    default       => $kind,
};

try {
    // 1) Resolver (o crear al vuelo) la etapa Kanban "contactado" (global, sector_id IS NULL).
    $contactedStageId = null;
    try {
        $stStage = $pdo->prepare("SELECT id FROM mod_gpc_kanban_stages WHERE slug = 'contactado' AND sector_id IS NULL LIMIT 1");
        $stStage->execute();
        $contactedStageId = (int)($stStage->fetchColumn() ?: 0) ?: null;
        if (!$contactedStageId) {
            try {
                $pdo->prepare("INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final)
                               VALUES (NULL, 'contactado', 'Contactado', 'emerald', 15, 0, 0)")->execute();
                $contactedStageId = (int)$pdo->lastInsertId();
            } catch (Throwable $e) {
                // Si carrera/duplicado, releer
                $stStage->execute();
                $contactedStageId = (int)($stStage->fetchColumn() ?: 0) ?: null;
            }
        }
    } catch (Throwable $e) {}

    // 2) Estado actual del prospecto (sección/etapa) para no degradar a Kanban si ya está en CLIENTS/DISCARDED.
    $current = null;
    try {
        $stCur = $pdo->prepare("SELECT section, kanban_stage_id FROM mod_gpc_prospects WHERE id = ? LIMIT 1");
        $stCur->execute([$id]);
        $current = $stCur->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {}

    $section = (string)($current['section'] ?? 'PROSPECTS');
    $newSection = in_array($section, ['CLIENTS','DISCARDED'], true) ? $section : 'KANBAN';
    $newStatus  = gpc_section_to_status($newSection);
    $newStageId = $contactedStageId ?? (int)($current['kanban_stage_id'] ?? 0) ?: null;

    // 3) Actualizar prospecto: sección, etapa, último contacto y método.
    $pdo->prepare("UPDATE mod_gpc_prospects
                      SET section = ?, status = ?, kanban_stage_id = ?,
                          last_contact_at = CURRENT_TIMESTAMP,
                          last_contact_method = ?,
                          updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?")
        ->execute([$newSection, $newStatus, $newStageId, $kind, $id]);

    // 4) Registrar evento de contacto en historial (manteniendo metadatos previos).
    $variantLabel = trim((string)gpc_post('variant_label', 'original'));
    $tplId = (int)gpc_post('template_id', 0);
    gpc_log_event($pdo, $id, 'contacted', "Contacto por $kindLabel" . ($variantLabel && $variantLabel !== 'original' ? " · variante $variantLabel" : ''), [
        'kind'          => $kind,
        'preview'       => mb_substr($body, 0, 140),
        'template_id'   => $tplId ?: null,
        'variant_label' => $variantLabel ?: null,
        'stage_id'      => $newStageId,
    ]);

    // 5) Registrar también el cambio de etapa si efectivamente cambia.
    if ($contactedStageId && (int)($current['kanban_stage_id'] ?? 0) !== (int)$contactedStageId) {
        gpc_log_event($pdo, $id, 'stage_changed', "Movido a 'Contactado' tras $kindLabel", [
            'stage_slug' => 'contactado',
            'stage_id'   => $contactedStageId,
            'trigger'    => 'contact',
        ]);
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok'              => true,
        'message'         => 'Contacto registrado.',
        'kanban_stage_id' => $newStageId,
        'section'         => $newSection,
        'method'          => $kind,
    ]);
    exit;
} catch (Throwable $e) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    exit;
}
