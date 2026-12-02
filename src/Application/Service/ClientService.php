<?php
declare(strict_types=1);

namespace App\Application\Service;

use PDO;
use Throwable;

require_once __DIR__ . '/../../../actions/tareas/_task_utils.php';
require_once __DIR__ . '/../../../actions/notas/_note_utils.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../../Auth/client_portal_accounts.php';
require_once __DIR__ . '/../../Auth/password_reset.php';

class ClientService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function fetchClientDetail(int $clientId): array
    {
        if ($clientId <= 0) {
            return $this->error('ID de cliente no válido.', 422);
        }

        $stmt = $this->pdo->prepare('SELECT * FROM clients WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $clientId]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$client) {
            return $this->error('El cliente no existe.', 404);
        }

        $client['notes'] = $this->fetchNotes($clientId);
        $client['interactions'] = $this->fetchInteractions($clientId);
        $client['tags'] = $this->fetchTags($clientId);
        $client['staff_assignments'] = $this->fetchStaffAssignments($clientId);
        $client['portal_account'] = $this->fetchPortalAccount($clientId);

        return $this->success($client);
    }

    public function addNote(int $clientId, string $note, int $actorUserId = 0, int $mediaId = 0): array
    {
        $note = trim($note);
        if ($clientId <= 0 || $note === '') {
            return $this->error('Debes indicar cliente y contenido de la nota.', 422);
        }

        try {
            if (!$this->clientExists($clientId)) {
                return $this->error('El cliente no existe.', 404);
            }

            $stmt = $this->pdo->prepare('
                INSERT INTO client_notes (client_id, user_id, note, media_id)
                VALUES (:client_id, :user_id, :note, :media_id)
            ');
            $stmt->execute([
                ':client_id' => $clientId,
                ':user_id' => $actorUserId > 0 ? $actorUserId : null,
                ':note' => $note,
                ':media_id' => $mediaId > 0 ? $mediaId : null,
            ]);

            $noteId = (int) $this->pdo->lastInsertId();

            $relatedUsers = [];
            if (notas_table_exists($this->pdo, 'client_staff_assignments')) {
                $staffStmt = $this->pdo->prepare('SELECT user_id FROM client_staff_assignments WHERE client_id = :client_id');
                $staffStmt->execute([':client_id' => $clientId]);
                foreach ($staffStmt->fetchAll(PDO::FETCH_COLUMN) as $staffUserIdRaw) {
                    $staffUserId = (int) $staffUserIdRaw;
                    if ($staffUserId > 0 && $staffUserId !== $actorUserId) {
                        $relatedUsers[$staffUserId] = $staffUserId;
                    }
                }
            }
            if ($relatedUsers !== [] && function_exists('core_notify')) {
                $preview = trim((string) preg_replace('/\s+/u', ' ', $note));
                foreach (array_values($relatedUsers) as $relatedUserId) {
                    core_notify(
                        $relatedUserId,
                        mb_substr('Equipo añadió una nota de cliente: ' . mb_substr($preview, 0, 140, 'UTF-8'), 0, 255, 'UTF-8'),
                        'info',
                        'router.php?view=clientes&modo=detalle&id=' . $clientId,
                        [
                            'source' => 'client_note:create',
                            'client_id' => $clientId,
                            'client_note_id' => $noteId,
                        ]
                    );
                }
            }

            global $gestor_modulos;
            if (isset($gestor_modulos) && method_exists($gestor_modulos, 'do_hook')) {
                $gestor_modulos->do_hook('after_client_note_create', [
                    'id' => $noteId,
                    'note' => $note,
                    'client_id' => $clientId,
                    'user_id' => $actorUserId > 0 ? $actorUserId : null,
                    'media_id' => $mediaId > 0 ? $mediaId : null,
                ]);
            }

            return $this->success([
                'note_id' => $noteId,
                'notes' => $this->fetchNotes($clientId),
            ], 'Nota guardada');
        } catch (Throwable $e) {
            error_log('Error al agregar nota de cliente: ' . $e->getMessage());
            return $this->error('No se pudo guardar la nota.', 500);
        }
    }

    public function addInteraction(int $clientId, array $payload, int $actorUserId = 0): array
    {
        $interactionType = strtolower(trim((string) ($payload['interaction_type'] ?? 'general')));
        $outcome = strtolower(trim((string) ($payload['outcome'] ?? 'pendiente')));
        $summary = trim((string) ($payload['summary'] ?? ''));
        $nextStep = trim((string) ($payload['next_step'] ?? ''));
        $nextStepAtRaw = trim((string) ($payload['next_step_at'] ?? ''));
        $source = strtolower(trim((string) ($payload['source'] ?? 'manual')));
        $sourceEntityType = $this->normalizeInteractionSourcePart($payload['source_entity_type'] ?? '', 50);
        $sourceEntityId = max(0, (int) ($payload['source_entity_id'] ?? 0));
        $sourceParentType = $this->normalizeInteractionSourcePart($payload['source_parent_type'] ?? '', 50);
        $sourceParentId = max(0, (int) ($payload['source_parent_id'] ?? 0));
        $sourceRef = $this->normalizeInteractionSourcePart($payload['source_ref'] ?? '', 255);

        if ($clientId <= 0 || $summary === '') {
            return $this->error('Debes indicar cliente y resumen de interacción.', 422);
        }

        $interactionType = match ($interactionType) {
            'call', 'phone' => 'llamada',
            'meeting' => 'reunion',
            'visit' => 'visita',
            'other' => 'otro',
            default => $interactionType,
        };
        $validTypes = ['llamada', 'email', 'reunion', 'visita', 'chat', 'otro', 'general'];
        if (!in_array($interactionType, $validTypes, true)) {
            $interactionType = 'general';
        }

        $validOutcomes = ['pendiente', 'contactado', 'sin_respuesta', 'positivo', 'neutral', 'negativo'];
        $outcome = match ($outcome) {
            'sent', 'completed', 'complete', 'done' => 'contactado',
            'failed', 'error' => 'sin_respuesta',
            default => $outcome,
        };
        if (!in_array($outcome, $validOutcomes, true)) {
            $outcome = 'pendiente';
        }

        if ($source === '' || (!in_array($source, ['manual', 'ai', 'sistema'], true) && !str_starts_with($source, 'agent'))) {
            $source = 'manual';
        }

        $nextStepAt = null;
        if ($nextStepAtRaw !== '') {
            try {
                $nextStepAt = (new \DateTime($nextStepAtRaw))->format('Y-m-d H:i:s');
            } catch (Throwable) {
                $nextStepAt = null;
            }
        }

        try {
            if (!$this->clientExists($clientId)) {
                return $this->error('El cliente no existe.', 404);
            }

            $stmt = $this->pdo->prepare('
                INSERT INTO crm_interactions (
                    client_id, interaction_type, outcome, summary, next_step, next_step_at, source,
                    source_entity_type, source_entity_id, source_parent_type, source_parent_id, source_ref,
                    created_by_user_id
                ) VALUES (
                    :client_id, :interaction_type, :outcome, :summary, :next_step, :next_step_at, :source,
                    :source_entity_type, :source_entity_id, :source_parent_type, :source_parent_id, :source_ref,
                    :created_by_user_id
                )
            ');
            $stmt->execute([
                ':client_id' => $clientId,
                ':interaction_type' => $interactionType,
                ':outcome' => $outcome,
                ':summary' => $summary,
                ':next_step' => $nextStep !== '' ? $nextStep : null,
                ':next_step_at' => $nextStepAt,
                ':source' => $source,
                ':source_entity_type' => $sourceEntityType !== '' ? $sourceEntityType : null,
                ':source_entity_id' => $sourceEntityId > 0 ? $sourceEntityId : null,
                ':source_parent_type' => $sourceParentType !== '' ? $sourceParentType : null,
                ':source_parent_id' => $sourceParentId > 0 ? $sourceParentId : null,
                ':source_ref' => $sourceRef !== '' ? $sourceRef : null,
                ':created_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
            ]);

            $interactionId = (int) $this->pdo->lastInsertId();
            return $this->success([
                'interaction_id' => $interactionId,
                'interaction' => $this->fetchInteractionById($interactionId),
            ], 'Interacción registrada');
        } catch (Throwable $e) {
            error_log('Error add_interaction client: ' . $e->getMessage());
            return $this->error('No se pudo registrar la interacción.', 500);
        }
    }

    public function assignTag(int $clientId, int $tagId = 0, string $newTagName = '', string $newTagColor = '#3B82F6'): array
    {
        $newTagName = trim($newTagName);
        if ($clientId <= 0) {
            return $this->error('Cliente inválido para etiquetar.', 422);
        }
        if ($tagId <= 0 && $newTagName === '') {
            return $this->error('Debes elegir una etiqueta o crear una nueva.', 422);
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $newTagColor)) {
            $newTagColor = '#3B82F6';
        }

        try {
            if (!$this->clientExists($clientId)) {
                return $this->error('El cliente no existe.', 404);
            }

            if ($tagId <= 0) {
                $findStmt = $this->pdo->prepare('SELECT id FROM client_tags WHERE LOWER(name) = LOWER(:name) LIMIT 1');
                $findStmt->execute([':name' => $newTagName]);
                $existingTagId = (int) $findStmt->fetchColumn();
                if ($existingTagId > 0) {
                    $tagId = $existingTagId;
                } else {
                    $insertTagStmt = $this->pdo->prepare('INSERT INTO client_tags (name, color) VALUES (:name, :color)');
                    $insertTagStmt->execute([
                        ':name' => $newTagName,
                        ':color' => $newTagColor,
                    ]);
                    $tagId = (int) $this->pdo->lastInsertId();
                }
            }

            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $assignStmt = $this->pdo->prepare('
                    INSERT INTO client_tag_assignments (client_id, tag_id)
                    VALUES (:client_id, :tag_id)
                    ON CONFLICT(client_id, tag_id) DO NOTHING
                ');
            } else {
                $assignStmt = $this->pdo->prepare('
                    INSERT INTO client_tag_assignments (client_id, tag_id)
                    VALUES (:client_id, :tag_id)
                    ON DUPLICATE KEY UPDATE tag_id = VALUES(tag_id)
                ');
            }
            $assignStmt->execute([
                ':client_id' => $clientId,
                ':tag_id' => $tagId,
            ]);

            return $this->success([
                'client_id' => $clientId,
                'tags' => $this->fetchTags($clientId),
            ], 'Etiqueta asignada');
        } catch (Throwable $e) {
            error_log('Error al asignar etiqueta de cliente: ' . $e->getMessage());
            return $this->error('No se pudo asignar la etiqueta.', 500);
        }
    }

    public function unassignTag(int $clientId, int $tagId): array
    {
        if ($clientId <= 0 || $tagId <= 0) {
            return $this->error('Asignación de etiqueta inválida.', 422);
        }

        try {
            $stmt = $this->pdo->prepare('DELETE FROM client_tag_assignments WHERE client_id = :client_id AND tag_id = :tag_id');
            $stmt->execute([
                ':client_id' => $clientId,
                ':tag_id' => $tagId,
            ]);
            return $this->success([
                'client_id' => $clientId,
                'tags' => $this->fetchTags($clientId),
            ], 'Etiqueta eliminada');
        } catch (Throwable $e) {
            error_log('Error al quitar etiqueta de cliente: ' . $e->getMessage());
            return $this->error('No se pudo quitar la etiqueta.', 500);
        }
    }

    public function assignStaff(int $clientId, int $userId, string $roleLabel = '', int $actorUserId = 0): array
    {
        if ($clientId <= 0 || $userId <= 0) {
            return $this->error('Debes indicar cliente y usuario.', 422);
        }

        try {
            $clientStmt = $this->pdo->prepare('SELECT id, name FROM clients WHERE id = :client_id LIMIT 1');
            $clientStmt->execute([':client_id' => $clientId]);
            $clientRow = $clientStmt->fetch(PDO::FETCH_ASSOC);
            if (!$clientRow) {
                return $this->error('El cliente no existe.', 404);
            }

            $userStmt = $this->pdo->prepare('SELECT id, name FROM users WHERE id = :user_id LIMIT 1');
            $userStmt->execute([':user_id' => $userId]);
            $userRow = $userStmt->fetch(PDO::FETCH_ASSOC);
            if (!$userRow) {
                return $this->error('El usuario no existe.', 404);
            }

            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare('
                    INSERT INTO client_staff_assignments (client_id, user_id, role_label)
                    VALUES (:client_id, :user_id, :role_label)
                    ON CONFLICT(client_id, user_id) DO UPDATE SET role_label = excluded.role_label
                ');
            } else {
                $stmt = $this->pdo->prepare('
                    INSERT INTO client_staff_assignments (client_id, user_id, role_label)
                    VALUES (:client_id, :user_id, :role_label)
                    ON DUPLICATE KEY UPDATE role_label = VALUES(role_label)
                ');
            }
            $stmt->execute([
                ':client_id' => $clientId,
                ':user_id' => $userId,
                ':role_label' => trim($roleLabel) !== '' ? trim($roleLabel) : null,
            ]);

            $clientName = trim((string) ($clientRow['name'] ?? 'Cliente'));
            $assignedName = trim((string) ($userRow['name'] ?? 'Usuario'));
            if (function_exists('core_notify')) {
                core_notify($userId, 'Se te asignó el cliente: ' . $clientName, 'info', 'router.php?view=clientes&modo=detalle&id=' . $clientId, [
                    'source' => 'client:staff_assigned',
                    'client_id' => $clientId,
                    'delivery' => 'urgent',
                ]);
                if ($actorUserId > 0 && $actorUserId !== $userId) {
                    core_notify($actorUserId, 'Cliente asignado a ' . $assignedName . ': ' . $clientName, 'success', 'router.php?view=clientes&modo=detalle&id=' . $clientId);
                }
            }

            return $this->success([
                'client_id' => $clientId,
                'staff_assignments' => $this->fetchStaffAssignments($clientId),
            ], 'Staff asignado');
        } catch (Throwable $e) {
            error_log('Error al asignar staff de cliente: ' . $e->getMessage());
            return $this->error('No se pudo asignar el staff.', 500);
        }
    }

    public function unassignStaff(int $clientId, int $userId): array
    {
        if ($clientId <= 0 || $userId <= 0) {
            return $this->error('Asignación inválida.', 422);
        }

        try {
            $stmt = $this->pdo->prepare('DELETE FROM client_staff_assignments WHERE client_id = :client_id AND user_id = :user_id');
            $stmt->execute([
                ':client_id' => $clientId,
                ':user_id' => $userId,
            ]);
            return $this->success([
                'client_id' => $clientId,
                'staff_assignments' => $this->fetchStaffAssignments($clientId),
            ], 'Asignación retirada');
        } catch (Throwable $e) {
            error_log('Error al retirar staff de cliente: ' . $e->getMessage());
            return $this->error('No se pudo retirar la asignación de staff.', 500);
        }
    }

    public function togglePortal(int $clientId, bool $isActive): array
    {
        if ($clientId <= 0) {
            return $this->error('Cliente inválido.', 422);
        }

        try {
            $typeStmt = $this->pdo->prepare('SELECT client_type FROM clients WHERE id = :id LIMIT 1');
            $typeStmt->execute([':id' => $clientId]);
            $clientType = strtolower(trim((string) $typeStmt->fetchColumn()));
            if ($clientType === '') {
                return $this->error('El cliente no existe.', 404);
            }
            if ($clientType === 'empresa') {
                return $this->error('Las empresas no tienen login directo; el acceso es por representantes.', 422);
            }

            $result = client_portal_toggle_login($this->pdo, $clientId, $isActive);
            if (!($result['ok'] ?? false)) {
                return $this->error((string) ($result['error'] ?? 'No se pudo actualizar el acceso al portal.'), 422);
            }

            return $this->success([
                'client_id' => $clientId,
                'portal_account' => $this->fetchPortalAccount($clientId),
            ], $isActive ? 'Login del portal desbloqueado.' : 'Login del portal bloqueado.');
        } catch (Throwable $e) {
            error_log('Error toggle_portal_login client: ' . $e->getMessage());
            return $this->error('No se pudo actualizar el acceso al portal.', 500);
        }
    }

    public function sendPortalResetEmail(int $clientId): array
    {
        if ($clientId <= 0) {
            return $this->error('Cliente inválido.', 422);
        }

        try {
            client_portal_sync_accounts_from_clients($this->pdo, $clientId);

            $stmt = $this->pdo->prepare('
                SELECT c.id, c.name, c.email, c.lifecycle_stage, c.client_type, a.login_email, a.is_active
                FROM clients c
                LEFT JOIN client_portal_accounts a ON a.client_id = c.id
                WHERE c.id = :client_id
                LIMIT 1
            ');
            $stmt->execute([':client_id' => $clientId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return $this->error('No se encontró el cliente.', 404);
            }

            if (strtolower(trim((string) ($row['lifecycle_stage'] ?? ''))) !== 'cliente') {
                return $this->error('Solo los registros en etapa cliente pueden usar portal.', 422);
            }
            if (strtolower(trim((string) ($row['client_type'] ?? ''))) !== 'persona') {
                return $this->error('Las empresas no acceden al portal directamente; usa el representante.', 422);
            }
            if ((int) ($row['is_active'] ?? 0) !== 1) {
                return $this->error('La cuenta del portal está bloqueada.', 422);
            }

            $loginEmail = strtolower(trim((string) ($row['login_email'] ?? '')));
            if ($loginEmail === '' || !filter_var($loginEmail, FILTER_VALIDATE_EMAIL)) {
                return $this->error('El cliente no tiene email de acceso válido para portal.', 422);
            }

            $result = password_reset_request($this->pdo, 'client', $loginEmail);
            if (!($result['ok'] ?? false)) {
                return $this->error((string) ($result['error'] ?? 'No se pudo enviar el email de recuperación.'), 422);
            }

            $name = trim((string) ($row['name'] ?? 'Cliente'));
            return $this->success([
                'client_id' => $clientId,
                'login_email' => $loginEmail,
            ], 'Enlace de recuperación enviado a ' . ($name !== '' ? $name . ' ' : '') . '<' . $loginEmail . '>.');
        } catch (Throwable $e) {
            error_log('Error send_portal_reset_email client: ' . $e->getMessage());
            return $this->error('No se pudo enviar el email de recuperación.', 500);
        }
    }

    public function interactionToTask(int $clientId, int $interactionId, int $actorUserId = 0): array
    {
        if ($interactionId <= 0 || $clientId <= 0) {
            return $this->error('Interacción inválida.', 422);
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT id, interaction_type, outcome, summary, next_step, next_step_at, created_at
                FROM crm_interactions
                WHERE id = :id AND client_id = :client_id
                LIMIT 1
            ');
            $stmt->execute([
                ':id' => $interactionId,
                ':client_id' => $clientId,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return $this->error('No se encontró la interacción.', 404);
            }

            $interactionType = trim((string) ($row['interaction_type'] ?? 'interacción'));
            $title = 'Seguimiento ' . $interactionType;
            $summary = trim((string) ($row['summary'] ?? ''));
            $nextStep = trim((string) ($row['next_step'] ?? ''));
            $createdAt = trim((string) ($row['created_at'] ?? ''));

            if ($summary !== '') {
                $titleCandidate = 'Seguimiento ' . $interactionType . ': ' . $summary;
                $title = mb_substr($titleCandidate, 0, 190, 'UTF-8');
            }

            $descriptionParts = ['Interacción origen: #' . $interactionId];
            if ($summary !== '') {
                $descriptionParts[] = 'Resumen: ' . $summary;
            }
            if ($nextStep !== '') {
                $descriptionParts[] = 'Siguiente paso: ' . $nextStep;
            }
            if ($createdAt !== '') {
                $descriptionParts[] = 'Fecha interacción: ' . $createdAt;
            }
            $description = implode("\n", $descriptionParts);

            $status = 'por_hacer';
            $stepId = tareas_resolver_step_id_por_status($this->pdo, $status);
            $hasTaskKind = tareas_column_exists($this->pdo, 'tasks', 'task_kind');
            $hasStartAt = tareas_column_exists($this->pdo, 'tasks', 'start_at');
            $hasSourceType = tareas_column_exists($this->pdo, 'tasks', 'source_type');
            $hasSourceId = tareas_column_exists($this->pdo, 'tasks', 'source_id');

            $columns = ['title'];
            $values = [':title'];
            $params = [':title' => mb_substr($title, 0, 190, 'UTF-8')];

            if ($hasTaskKind) {
                $columns[] = 'task_kind';
                $values[] = ':task_kind';
                $params[':task_kind'] = 'standard';
            }
            $columns[] = 'description';
            $values[] = ':description';
            $params[':description'] = $description !== '' ? $description : null;
            $columns[] = 'status';
            $values[] = ':status';
            $params[':status'] = $status;
            $columns[] = 'priority';
            $values[] = ':priority';
            $params[':priority'] = 'media';

            if ($hasStartAt) {
                $columns[] = 'start_at';
                $values[] = ':start_at';
                $params[':start_at'] = null;
            }

            $columns[] = 'due_at';
            $values[] = ':due_at';
            $params[':due_at'] = !empty($row['next_step_at']) ? (string) $row['next_step_at'] : null;
            $columns[] = 'client_id';
            $values[] = ':client_id';
            $params[':client_id'] = $clientId;
            $columns[] = 'step_id';
            $values[] = ':step_id';
            $params[':step_id'] = $stepId > 0 ? $stepId : null;
            $columns[] = 'created_by_user_id';
            $values[] = ':created_by_user_id';
            $params[':created_by_user_id'] = $actorUserId > 0 ? $actorUserId : null;

            if ($hasSourceType) {
                $columns[] = 'source_type';
                $values[] = ':source_type';
                $params[':source_type'] = 'interaction';
            }
            if ($hasSourceId) {
                $columns[] = 'source_id';
                $values[] = ':source_id';
                $params[':source_id'] = $interactionId;
            }

            $sql = sprintf('INSERT INTO tasks (%s) VALUES (%s)', implode(', ', $columns), implode(', ', $values));
            $insert = $this->pdo->prepare($sql);
            $insert->execute($params);
            $taskId = (int) $this->pdo->lastInsertId();

            return $this->success([
                'task_id' => $taskId,
                'interaction_id' => $interactionId,
                'client_id' => $clientId,
            ], 'Interacción convertida en tarea');
        } catch (Throwable $e) {
            error_log('Error interaction_to_task client: ' . $e->getMessage());
            return $this->error('No se pudo crear la tarea desde la interacción.', 500);
        }
    }

    private function clientExists(int $clientId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $clientId]);
        return (bool) $stmt->fetchColumn();
    }

    private function fetchNotes(int $clientId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, client_id, user_id, note, media_id, created_at
            FROM client_notes
            WHERE client_id = :client_id
            ORDER BY created_at DESC, id DESC
            LIMIT 25
        ');
        $stmt->execute([':client_id' => $clientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchInteractions(int $clientId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, client_id, interaction_type, outcome, summary, next_step, next_step_at, source,
                   source_entity_type, source_entity_id, source_parent_type, source_parent_id, source_ref,
                   created_by_user_id, created_at
            FROM crm_interactions
            WHERE client_id = :client_id
            ORDER BY created_at DESC, id DESC
            LIMIT 25
        ');
        $stmt->execute([':client_id' => $clientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchInteractionById(int $interactionId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, client_id, interaction_type, outcome, summary, next_step, next_step_at, source,
                   source_entity_type, source_entity_id, source_parent_type, source_parent_id, source_ref,
                   created_by_user_id, created_at
            FROM crm_interactions
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $interactionId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function normalizeInteractionSourcePart(mixed $value, int $maxLength): string
    {
        $normalized = trim((string) $value);
        if ($normalized === '') {
            return '';
        }
        return mb_substr($normalized, 0, max(1, $maxLength), 'UTF-8');
    }

    private function fetchTags(int $clientId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT ct.id, ct.name, ct.color
            FROM client_tag_assignments cta
            INNER JOIN client_tags ct ON ct.id = cta.tag_id
            WHERE cta.client_id = :client_id
            ORDER BY ct.name ASC
        ');
        $stmt->execute([':client_id' => $clientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchStaffAssignments(int $clientId): array
    {
        if (!notas_table_exists($this->pdo, 'client_staff_assignments')) {
            return [];
        }
        $stmt = $this->pdo->prepare('
            SELECT csa.user_id, csa.role_label, u.name AS user_name, u.email AS user_email
            FROM client_staff_assignments csa
            LEFT JOIN users u ON u.id = csa.user_id
            WHERE csa.client_id = :client_id
            ORDER BY u.name ASC, csa.user_id ASC
        ');
        $stmt->execute([':client_id' => $clientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchPortalAccount(int $clientId): ?array
    {
        if (!notas_table_exists($this->pdo, 'client_portal_accounts')) {
            return null;
        }
        $stmt = $this->pdo->prepare('
            SELECT client_id, login_email, is_active, created_at, updated_at
            FROM client_portal_accounts
            WHERE client_id = :client_id
            LIMIT 1
        ');
        $stmt->execute([':client_id' => $clientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function success(array $data, string $message = 'OK'): array
    {
        return ['ok' => true, 'status' => 200, 'message' => $message, 'data' => $data];
    }

    private function error(string $message, int $status): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $message];
    }
}
