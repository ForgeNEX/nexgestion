<?php
declare(strict_types=1);

namespace App\Application\Service;

use PDO;
use Throwable;

require_once __DIR__ . '/../../../actions/tareas/_task_utils.php';
require_once __DIR__ . '/../../../helpers.php';
require_once __DIR__ . '/../../CustomFields/CustomFieldService.php';
require_once __DIR__ . '/../../CRM/IdentityProfile.php';
require_once __DIR__ . '/../../CRM/CommercialIdentity.php';

class ProspectService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function fetchProspectDetail(int $prospectId): array
    {
        if ($prospectId <= 0) {
            return $this->error('ID de prospecto no válido.', 422);
        }

        $stmt = $this->pdo->prepare('SELECT * FROM prospects WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $prospectId]);
        $prospect = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$prospect) {
            return $this->error('El prospecto no existe.', 404);
        }

        $prospect['labels'] = $this->fetchLabels($prospectId);
        $prospect['interactions'] = $this->fetchInteractions($prospectId);
        return $this->success($prospect);
    }

    public function convert(int $prospectId, int $actorUserId = 0): array
    {
        if ($prospectId <= 0) {
            return $this->error('ID de prospecto no válido.', 422);
        }

        try {
            $stmtProspect = $this->pdo->prepare('SELECT * FROM prospects WHERE id = :id LIMIT 1');
            $stmtProspect->execute([':id' => $prospectId]);
            $prospect = $stmtProspect->fetch(PDO::FETCH_ASSOC);

            if (!$prospect) {
                return $this->error('El prospecto no existe.', 404);
            }

            if (!empty($prospect['converted_client_id']) || (($prospect['status'] ?? '') === 'convertido')) {
                return $this->error('Este prospecto ya está convertido.', 422);
            }

            $name = trim((string) ($prospect['name'] ?? ''));
            if ($name === '') {
                return $this->error('El prospecto no tiene nombre para crear el cliente.', 422);
            }
            $prospectType = strtolower(trim((string) ($prospect['prospect_type'] ?? 'persona')));
            $clientType = match ($prospectType) {
                'empresa' => 'empresa',
                'autonomo' => 'autonomo',
                default => 'persona',
            };
            $firstName = trim((string) ($prospect['first_name'] ?? ''));
            $lastName1 = trim((string) ($prospect['last_name1'] ?? ''));
            $lastName2 = trim((string) ($prospect['last_name2'] ?? ''));
            if ($clientType === 'empresa') {
                $firstName = '';
                $lastName1 = '';
                $lastName2 = '';
            }

            $dni = trim((string) ($prospect['dni'] ?? ''));
            $documentType = \App\CRM\IdentityProfile::normalizeDocumentType((string) ($prospect['document_type'] ?? ''));
            $nationality = trim((string) ($prospect['nationality'] ?? ''));
            $iban = \App\CRM\IdentityProfile::normalizeIban((string) ($prospect['iban'] ?? ''));
            $email = trim((string) ($prospect['email'] ?? ''));
            $commercialIdentity = \App\CRM\CommercialIdentity::fromRow('prospect', $prospect);

            if ($dni !== '') {
                $checkDni = $this->pdo->prepare('SELECT COUNT(*) FROM clients WHERE dni = ?');
                $checkDni->execute([$dni]);
                if ((int) $checkDni->fetchColumn() > 0) {
                    return $this->error('Ya existe un cliente con ese DNI/NIE.', 422);
                }
            }

            if ($email !== '') {
                $checkEmail = $this->pdo->prepare('SELECT COUNT(*) FROM clients WHERE email = ?');
                $checkEmail->execute([$email]);
                if ((int) $checkEmail->fetchColumn() > 0) {
                    return $this->error('Ya existe un cliente con ese correo.', 422);
                }
            }

            $this->pdo->beginTransaction();

            $insertClient = $this->pdo->prepare("
                INSERT INTO clients (
                    name, first_name, last_name1, last_name2, client_type, lifecycle_stage, dni, document_type, nationality, iban, address, zip_code, city, province, phone, email,
                    lead_status, lead_source, lead_notes, converted_from_prospect_id, avatar_style, avatar_seed, avatar_media_id
                ) VALUES (
                    :name, :first_name, :last_name1, :last_name2, :client_type, :lifecycle_stage, :dni, :document_type, :nationality, :iban, :address, :zip_code, :city, :province, :phone, :email,
                    :lead_status, :lead_source, :lead_notes, :converted_from_prospect_id, :avatar_style, :avatar_seed, :avatar_media_id
                )
            ");
            $insertClient->execute([
                ':name' => $name,
                ':first_name' => $firstName !== '' ? $firstName : null,
                ':last_name1' => $lastName1 !== '' ? $lastName1 : null,
                ':last_name2' => $lastName2 !== '' ? $lastName2 : null,
                ':client_type' => $clientType,
                ':lifecycle_stage' => 'cliente',
                ':dni' => $dni !== '' ? $dni : null,
                ':document_type' => $documentType !== '' ? $documentType : null,
                ':nationality' => $nationality !== '' ? $nationality : null,
                ':iban' => $iban !== '' ? $iban : null,
                ':address' => trim((string) ($prospect['address'] ?? '')) !== '' ? trim((string) $prospect['address']) : null,
                ':zip_code' => trim((string) ($prospect['zip_code'] ?? '')) !== '' ? trim((string) $prospect['zip_code']) : null,
                ':city' => trim((string) ($prospect['city'] ?? '')) !== '' ? trim((string) $prospect['city']) : null,
                ':province' => trim((string) ($prospect['province'] ?? '')) !== '' ? trim((string) $prospect['province']) : null,
                ':phone' => trim((string) ($prospect['phone'] ?? '')) !== '' ? trim((string) $prospect['phone']) : null,
                ':email' => $email !== '' ? $email : null,
                ':lead_status' => trim((string) ($prospect['status'] ?? '')) !== '' ? trim((string) ($prospect['status'] ?? '')) : null,
                ':lead_source' => trim((string) ($prospect['source'] ?? '')) !== '' ? trim((string) ($prospect['source'] ?? '')) : null,
                ':lead_notes' => trim((string) ($prospect['notes'] ?? '')) !== '' ? trim((string) ($prospect['notes'] ?? '')) : null,
                ':converted_from_prospect_id' => $prospectId,
                ':avatar_style' => $commercialIdentity['style'],
                ':avatar_seed' => $commercialIdentity['seed'],
                ':avatar_media_id' => $commercialIdentity['media_id'] > 0 ? $commercialIdentity['media_id'] : null,
            ]);

            $clientId = (int) $this->pdo->lastInsertId();

            $customFieldsTransfer = \App\CustomFields\CustomFieldService::transferEntityValues($this->pdo, 'prospect', $prospectId, 'client', $clientId);
            if (!($customFieldsTransfer['ok'] ?? false)) {
                throw new \RuntimeException((string) ($customFieldsTransfer['error'] ?? 'No se pudieron transferir los campos personalizados.'));
            }
            \App\CustomFields\CustomFieldService::deleteEntityValues($this->pdo, 'prospect', $prospectId);

            $deleteProspect = $this->pdo->prepare('DELETE FROM prospects WHERE id = :id');
            $deleteProspect->execute([':id' => $prospectId]);
            if ($deleteProspect->rowCount() < 1) {
                throw new \RuntimeException('No se pudo eliminar el prospecto tras la conversión.');
            }

            $this->pdo->commit();

            $clientDataStmt = $this->pdo->prepare('SELECT * FROM clients WHERE id = :id LIMIT 1');
            $clientDataStmt->execute([':id' => $clientId]);
            $clientData = $clientDataStmt->fetch(PDO::FETCH_ASSOC) ?: ['id' => $clientId, 'name' => $name];

            $this->registerConversionLog($prospectId, $clientId, $prospect, $actorUserId);

            global $gestor_modulos;
            $disableModuleHooks = trim((string) (function_exists('app_env')
                ? app_env('CRM_DISABLE_MODULE_HOOKS', '0')
                : getenv('CRM_DISABLE_MODULE_HOOKS')));
            if (
                !in_array(strtolower($disableModuleHooks), ['1', 'true', 'yes', 'on'], true)
                && isset($gestor_modulos)
                && method_exists($gestor_modulos, 'do_hook')
            ) {
                $gestor_modulos->do_hook('on_prospect_converted', $prospect, $clientData);
            }

            if ($actorUserId > 0) {
                core_notify(
                    $actorUserId,
                    'Prospecto convertido a cliente: ' . $name,
                    'success',
                    'router.php?view=clientes&modo=detalle&id=' . $clientId
                );
            }

            return $this->success([
                'client_id' => $clientId,
                'client' => $clientData,
                'prospect_id' => $prospectId,
                'converted' => true,
            ], 'Prospecto convertido');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('Error al convertir prospecto: ' . $e->getMessage());
            return $this->error('No se pudo convertir el prospecto.', 500);
        }
    }

    public function addInteraction(int $prospectId, array $payload, int $actorUserId = 0): array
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

        if ($prospectId <= 0 || $summary === '') {
            return $this->error('Debes indicar prospecto y resumen de interacción.', 422);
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
            $prospectStmt = $this->pdo->prepare('SELECT id FROM prospects WHERE id = :id LIMIT 1');
            $prospectStmt->execute([':id' => $prospectId]);
            if (!$prospectStmt->fetchColumn()) {
                return $this->error('El prospecto no existe.', 404);
            }

            $stmt = $this->pdo->prepare('
                INSERT INTO crm_interactions (
                    prospect_id, interaction_type, outcome, summary, next_step, next_step_at, source,
                    source_entity_type, source_entity_id, source_parent_type, source_parent_id, source_ref,
                    created_by_user_id
                ) VALUES (
                    :prospect_id, :interaction_type, :outcome, :summary, :next_step, :next_step_at, :source,
                    :source_entity_type, :source_entity_id, :source_parent_type, :source_parent_id, :source_ref,
                    :created_by_user_id
                )
            ');
            $stmt->execute([
                ':prospect_id' => $prospectId,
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
            error_log('Error add_interaction prospect: ' . $e->getMessage());
            return $this->error('No se pudo registrar la interacción.', 500);
        }
    }

    public function assignLabel(int $prospectId, int $labelId): array
    {
        if ($prospectId <= 0 || $labelId <= 0) {
            return $this->error('Datos inválidos para asignar etiqueta.', 422);
        }

        try {
            $checkProspect = $this->pdo->prepare('SELECT COUNT(*) FROM prospects WHERE id = :id');
            $checkProspect->execute([':id' => $prospectId]);
            if ((int) $checkProspect->fetchColumn() <= 0) {
                return $this->error('El prospecto no existe.', 404);
            }

            $checkLabel = $this->pdo->prepare('SELECT COUNT(*) FROM prospect_labels WHERE id = :id');
            $checkLabel->execute([':id' => $labelId]);
            if ((int) $checkLabel->fetchColumn() <= 0) {
                return $this->error('La etiqueta no existe.', 404);
            }

            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->prepare("
                    INSERT INTO prospect_label_assignments (prospect_id, label_id)
                    VALUES (:prospect_id, :label_id)
                    ON CONFLICT(prospect_id, label_id) DO NOTHING
                ");
            } else {
                $stmt = $this->pdo->prepare("
                    INSERT INTO prospect_label_assignments (prospect_id, label_id)
                    VALUES (:prospect_id, :label_id)
                    ON DUPLICATE KEY UPDATE label_id = VALUES(label_id)
                ");
            }

            $stmt->execute([
                ':prospect_id' => $prospectId,
                ':label_id' => $labelId,
            ]);

            return $this->success([
                'prospect_id' => $prospectId,
                'labels' => $this->fetchLabels($prospectId),
            ], 'Etiqueta asignada');
        } catch (Throwable $e) {
            error_log('Error assign_label prospecto: ' . $e->getMessage());
            return $this->error('No se pudo asignar la etiqueta.', 500);
        }
    }

    public function unassignLabel(int $prospectId, int $labelId): array
    {
        if ($prospectId <= 0 || $labelId <= 0) {
            return $this->error('Asignación inválida.', 422);
        }

        try {
            $stmt = $this->pdo->prepare('DELETE FROM prospect_label_assignments WHERE prospect_id = :prospect_id AND label_id = :label_id');
            $stmt->execute([
                ':prospect_id' => $prospectId,
                ':label_id' => $labelId,
            ]);
            return $this->success([
                'prospect_id' => $prospectId,
                'labels' => $this->fetchLabels($prospectId),
            ], 'Etiqueta eliminada');
        } catch (Throwable $e) {
            error_log('Error remove_label prospecto: ' . $e->getMessage());
            return $this->error('No se pudo quitar la etiqueta.', 500);
        }
    }

    public function updateFollowupStatus(int $prospectId, string $status): array
    {
        $statusRaw = strtolower(trim($status));
        $status = preg_replace('/[^a-z0-9_]+/', '_', $statusRaw);
        $status = trim((string) $status, '_');
        if ($prospectId <= 0 || $status === '') {
            return $this->error('Datos inválidos para mover el prospecto.', 422);
        }

        $allowed = ['nuevo', 'contactado', 'calificado', 'descartado'];
        try {
            $settingStmt = $this->pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
            $settingStmt->execute([':key' => 'prospects_followup_routes_v1']);
            $raw = $settingStmt->fetchColumn();
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && !empty($decoded)) {
                    $allowed = [];
                    foreach ($decoded as $row) {
                        $routeId = strtolower(trim((string) ($row['id'] ?? '')));
                        $routeId = preg_replace('/[^a-z0-9_]+/', '_', $routeId);
                        $routeId = trim((string) $routeId, '_');
                        if ($routeId !== '') {
                            $allowed[] = $routeId;
                        }
                    }
                    $allowed = array_values(array_unique($allowed));
                }
            }
        } catch (Throwable) {
        }

        if (!in_array($status, $allowed, true)) {
            return $this->error('Estado no permitido en la ruta de seguimiento.', 422);
        }

        try {
            $stmt = $this->pdo->prepare("UPDATE prospects SET status = :status WHERE id = :id AND status <> 'convertido' LIMIT 1");
            $stmt->execute([
                ':id' => $prospectId,
                ':status' => $status,
            ]);

            if ($stmt->rowCount() <= 0) {
                return $this->error('No se pudo mover el prospecto.', 422);
            }

            return $this->fetchProspectDetail($prospectId);
        } catch (Throwable $e) {
            error_log('Error update_followup_status prospect: ' . $e->getMessage());
            return $this->error('No se pudo actualizar el estado del prospecto.', 500);
        }
    }

    public function interactionToTask(int $prospectId, int $interactionId, int $actorUserId = 0): array
    {
        if ($interactionId <= 0 || $prospectId <= 0) {
            return $this->error('Interacción inválida.', 422);
        }

        try {
            $stmt = $this->pdo->prepare('
                SELECT id, interaction_type, outcome, summary, next_step, next_step_at, created_at
                FROM crm_interactions
                WHERE id = :id AND prospect_id = :prospect_id
                LIMIT 1
            ');
            $stmt->execute([
                ':id' => $interactionId,
                ':prospect_id' => $prospectId,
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

            $descriptionParts = [];
            $descriptionParts[] = 'Interacción origen: #' . $interactionId;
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

            $columns[] = 'prospect_id';
            $values[] = ':prospect_id';
            $params[':prospect_id'] = $prospectId;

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

            $sql = sprintf(
                'INSERT INTO tasks (%s) VALUES (%s)',
                implode(', ', $columns),
                implode(', ', $values)
            );

            $insert = $this->pdo->prepare($sql);
            $insert->execute($params);
            $taskId = (int) $this->pdo->lastInsertId();

            return $this->success([
                'task_id' => $taskId,
                'interaction_id' => $interactionId,
                'prospect_id' => $prospectId,
            ], 'Interacción convertida en tarea');
        } catch (Throwable $e) {
            error_log('Error interaction_to_task prospect: ' . $e->getMessage());
            return $this->error('No se pudo crear la tarea desde la interacción.', 500);
        }
    }

    private function fetchLabels(int $prospectId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT pl.id, pl.name, pl.color
            FROM prospect_label_assignments pla
            INNER JOIN prospect_labels pl ON pl.id = pla.label_id
            WHERE pla.prospect_id = :prospect_id
            ORDER BY pl.name ASC
        ");
        $stmt->execute([':prospect_id' => $prospectId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchInteractions(int $prospectId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, interaction_type, outcome, summary, next_step, next_step_at, source,
                   source_entity_type, source_entity_id, source_parent_type, source_parent_id, source_ref,
                   created_by_user_id, created_at
            FROM crm_interactions
            WHERE prospect_id = :prospect_id
            ORDER BY created_at DESC, id DESC
            LIMIT 25
        ");
        $stmt->execute([':prospect_id' => $prospectId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function fetchInteractionById(int $interactionId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, prospect_id, interaction_type, outcome, summary, next_step, next_step_at, source,
                   source_entity_type, source_entity_id, source_parent_type, source_parent_id, source_ref,
                   created_by_user_id, created_at
            FROM crm_interactions
            WHERE id = :id
            LIMIT 1
        ");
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

    private function registerConversionLog(int $prospectId, int $clientId, array $prospect, int $actorUserId): void
    {
        try {
            $sourceDetected = $this->detectSourceType((string) ($prospect['source'] ?? ''));
            $sourceType = (string) ($sourceDetected['type'] ?? 'manual');
            $sourceId = $sourceDetected['source_id'] ?? null;
            $createdTs = strtotime((string) ($prospect['created_at'] ?? ''));
            $convertedTs = time();
            $daysToConvert = 0;
            if ($createdTs !== false && $createdTs > 0 && $convertedTs >= $createdTs) {
                $daysToConvert = (int) floor(($convertedTs - $createdTs) / 86400);
            }
            $metadata = [
                'prospect_source' => (string) ($prospect['source'] ?? ''),
                'prospect_status_before' => (string) ($prospect['status'] ?? ''),
                'converted_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
                'touchpoints' => [
                    'source' => (string) ($prospect['source'] ?? ''),
                ],
            ];
            $insConversion = $this->pdo->prepare("
                INSERT INTO core_conversion_logs
                (prospect_id, client_id, staff_id, source_type, source_id, days_to_convert, metadata, created_at)
                VALUES
                (:prospect_id, :client_id, :staff_id, :source_type, :source_id, :days_to_convert, :metadata, CURRENT_TIMESTAMP)
            ");
            $insConversion->execute([
                ':prospect_id' => $prospectId,
                ':client_id' => $clientId,
                ':staff_id' => $actorUserId > 0 ? $actorUserId : null,
                ':source_type' => $sourceType,
                ':source_id' => is_scalar($sourceId) ? (string) $sourceId : null,
                ':days_to_convert' => max(0, $daysToConvert),
                ':metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        } catch (Throwable $e) {
            error_log('No se pudo registrar core_conversion_logs: ' . $e->getMessage());
        }
    }

    private function detectSourceType(string $rawSource): array
    {
        $source = strtolower(trim($rawSource));
        if ($source === '') {
            return ['type' => 'manual', 'source_id' => null];
        }
        if (str_contains($source, 'campaign') || str_contains($source, 'campana') || str_contains($source, 'email')) {
            return ['type' => 'email_campaign', 'source_id' => $rawSource];
        }
        if (str_contains($source, 'webhook') || str_contains($source, 'inbound') || str_contains($source, 'zapier') || str_contains($source, 'typeform')) {
            return ['type' => 'inbound_webhook', 'source_id' => $rawSource];
        }
        return ['type' => 'manual', 'source_id' => $rawSource];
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
