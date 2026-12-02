<?php
declare(strict_types=1);

namespace App\Application\Service;

require_once dirname(__DIR__, 2) . '/Billing/DocumentTemplateSnapshot.php';

use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;

require_once dirname(__DIR__, 3) . '/helpers.php';
require_once dirname(__DIR__, 2) . '/Mail/system_mail_template.php';

final class CommercialDocumentService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function list(array $filters): array
    {
        $type = $this->normalizeDocumentType((string) ($filters['document_type'] ?? ''));
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        $search = trim((string) ($filters['q'] ?? ''));
        $clientId = max(0, (int) ($filters['client_id'] ?? 0));
        $prospectId = max(0, (int) ($filters['prospect_id'] ?? 0));
        $groupId = max(0, (int) ($filters['group_id'] ?? 0));
        if ($groupId <= 0) {
            return $this->error('No se pudo resolver el espacio de trabajo.', 403);
        }
        $page = max(1, (int) ($filters['page'] ?? 1));
        $limit = min(100, max(1, (int) ($filters['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;

        $types = $type !== '' ? [$type] : ['proposal', 'budget'];
        $items = [];
        $total = 0;
        foreach ($types as $documentType) {
            $meta = $this->documentMeta($documentType);
            if ($meta === null) {
                continue;
            }
            [$whereSql, $params] = $this->buildListWhere($status, $search, $clientId, $prospectId, $groupId);

            $countStmt = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM {$meta['table']} d
                LEFT JOIN clients c ON c.id = d.client_id
                LEFT JOIN prospects p ON p.id = d.prospect_id
                WHERE {$whereSql}
            ");
            $countStmt->execute($params);
            $total += (int) $countStmt->fetchColumn();

            $stmt = $this->pdo->prepare("
                SELECT d.*, c.name AS client_name, c.email AS client_email, p.name AS prospect_name, p.email AS prospect_email
                FROM {$meta['table']} d
                LEFT JOIN clients c ON c.id = d.client_id
                LEFT JOIN prospects p ON p.id = d.prospect_id
                WHERE {$whereSql}
                ORDER BY d.updated_at DESC, d.id DESC
                LIMIT :limit OFFSET :offset
            ");
            foreach ($params as $key => $value) {
                $stmt->bindValue($key, $value);
            }
            $stmt->bindValue(':limit', $offset + $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', 0, PDO::PARAM_INT);
            $stmt->execute();

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $items[] = $this->decorateRow($documentType, $row, false);
            }
        }

        usort($items, static fn(array $a, array $b): int => strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? '')));

        return [
            'items' => array_slice($items, $offset, $limit),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil(max(1, $total) / $limit)),
        ];
    }

    public function show(string $documentType, int $documentId, int $groupId = 0): array
    {
        $meta = $this->documentMeta($documentType);
        if ($meta === null || $documentId <= 0 || $groupId <= 0) {
            return $this->error('Documento comercial no válido.', 422);
        }

        $stmt = $this->pdo->prepare("
            SELECT d.*, c.name AS client_name, c.email AS client_email, p.name AS prospect_name, p.email AS prospect_email
            FROM {$meta['table']} d
            LEFT JOIN clients c ON c.id = d.client_id
            LEFT JOIN prospects p ON p.id = d.prospect_id
            WHERE d.id = :id AND d.group_id = :group_id
            LIMIT 1
        ");
        $stmt->execute([':id' => $documentId, ':group_id' => $groupId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return $this->error('Documento comercial no encontrado.', 404);
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Documento comercial',
            'data' => $this->decorateRow($documentType, $row, true),
        ];
    }

    public function create(string $documentType, array $payload, int $actorUserId = 0): array
    {
        $meta = $this->documentMeta($documentType);
        if ($meta === null) {
            return $this->error('document_type no soportado.', 422);
        }

        $title = trim((string) ($payload['title'] ?? ''));
        if ($title === '') {
            return $this->error('title es obligatorio.', 422);
        }

        $clientId = max(0, (int) ($payload['client_id'] ?? 0));
        $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
        if ($clientId > 0 && $prospectId > 0) {
            return $this->error('Solo puedes vincular cliente o prospecto, no ambos.', 422);
        }
        $actorGroupId = $this->groupIdForActor($actorUserId);
        if ($actorGroupId <= 0) {
            return $this->error('No se pudo resolver el espacio de trabajo.', 403);
        }
        if ($clientId > 0 && !$this->entityExists('clients', $clientId, $actorGroupId)) {
            return $this->error('El cliente indicado no existe.', 422);
        }
        if ($prospectId > 0 && !$this->entityExists('prospects', $prospectId, $actorGroupId)) {
            return $this->error('El prospecto indicado no existe.', 422);
        }

        $discountType = $this->normalizeDiscountType((string) ($payload['discount_type'] ?? 'none'));
        $discountValue = max(0.0, (float) ($payload['discount_value'] ?? 0));
        $itemsPrepared = $this->prepareItems($payload['items'] ?? []);
        if (!($itemsPrepared['ok'] ?? false)) {
            return $itemsPrepared;
        }
        $totals = $this->calculateTotals($itemsPrepared['items'], $discountType, $discountValue);

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("
                INSERT INTO {$meta['table']} (
                    group_id, client_id, prospect_id, title, description, footer_terms, status,
                    currency, discount_type, discount_value, subtotal, discount_total, tax_total, total,
                    valid_until, created_by_user_id, updated_by_user_id, created_at, updated_at
                ) VALUES (
                    :group_id, :client_id, :prospect_id, :title, :description, :footer_terms, :status,
                    :currency, :discount_type, :discount_value, :subtotal, :discount_total, :tax_total, :total,
                    :valid_until, :created_by_user_id, :updated_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':group_id' => $actorGroupId,
                ':client_id' => $clientId > 0 ? $clientId : null,
                ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                ':title' => $title,
                ':description' => $this->nullableString($payload['description'] ?? null),
                ':footer_terms' => $this->nullableString($payload['footer_terms'] ?? null),
                ':status' => $this->normalizeStatus((string) ($payload['status'] ?? 'draft')),
                ':currency' => $this->normalizeCurrency((string) ($payload['currency'] ?? 'EUR')),
                ':discount_type' => $discountType,
                ':discount_value' => $discountValue,
                ':subtotal' => $totals['subtotal'],
                ':discount_total' => $totals['discount_total'],
                ':tax_total' => $totals['tax_total'],
                ':total' => $totals['total'],
                ':valid_until' => $this->normalizeDate($payload['valid_until'] ?? null),
                ':created_by_user_id' => max(0, $actorUserId),
                ':updated_by_user_id' => max(0, $actorUserId),
            ]);

            $documentId = (int) $this->pdo->lastInsertId();
            $this->replaceItems($meta['items_table'], $meta['owner_key'], $documentId, $itemsPrepared['items']);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return $this->error('No se pudo crear el documento comercial: ' . $e->getMessage(), 500);
        }

        $result = $this->show($documentType, $documentId, $actorGroupId);
        if ($result['ok'] ?? false) {
            $result['status'] = 201;
        }
        return $result;
    }

    public function update(string $documentType, int $documentId, array $payload, int $actorUserId = 0, int $groupId = 0): array
    {
        $meta = $this->documentMeta($documentType);
        if ($meta === null || $documentId <= 0) {
            return $this->error('Documento comercial no válido.', 422);
        }

        $groupId = $groupId > 0 ? $groupId : $this->groupIdForActor($actorUserId);
        if ($groupId <= 0) {
            return $this->error('No se pudo resolver el espacio de trabajo.', 403);
        }
        $current = $this->show($documentType, $documentId, $groupId);
        if (!($current['ok'] ?? false)) {
            return $current;
        }
        $currentData = is_array($current['data'] ?? null) ? $current['data'] : [];

        $sets = [];
        $params = [':id' => $documentId];
        if (array_key_exists('client_id', $payload) || array_key_exists('prospect_id', $payload)) {
            $clientId = max(0, (int) ($payload['client_id'] ?? 0));
            $prospectId = max(0, (int) ($payload['prospect_id'] ?? 0));
            if ($clientId > 0 && $prospectId > 0) {
                return $this->error('Solo puedes vincular cliente o prospecto, no ambos.', 422);
            }
            if ($clientId > 0 && !$this->entityExists('clients', $clientId, $groupId)) {
                return $this->error('El cliente indicado no existe.', 422);
            }
            if ($prospectId > 0 && !$this->entityExists('prospects', $prospectId, $groupId)) {
                return $this->error('El prospecto indicado no existe.', 422);
            }
            $sets[] = 'client_id = :client_id';
            $sets[] = 'prospect_id = :prospect_id';
            $params[':client_id'] = $clientId > 0 ? $clientId : null;
            $params[':prospect_id'] = $prospectId > 0 ? $prospectId : null;
        }
        foreach ([
            'title' => 'title',
            'description' => 'description',
            'footer_terms' => 'footer_terms',
            'status' => 'status',
            'currency' => 'currency',
            'valid_until' => 'valid_until',
        ] as $field => $column) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $sets[] = "{$column} = :{$field}";
            $params[":" . $field] = match ($field) {
                'status' => $this->normalizeStatus((string) $payload[$field]),
                'currency' => $this->normalizeCurrency((string) $payload[$field]),
                'valid_until' => $this->normalizeDate($payload[$field]),
                default => $this->nullableString($payload[$field]),
            };
        }

        $recalculate = array_key_exists('items', $payload)
            || array_key_exists('discount_type', $payload)
            || array_key_exists('discount_value', $payload);

        $discountType = array_key_exists('discount_type', $payload)
            ? $this->normalizeDiscountType((string) $payload['discount_type'])
            : (string) ($currentData['discount_type'] ?? 'none');
        $discountValue = array_key_exists('discount_value', $payload)
            ? max(0.0, (float) $payload['discount_value'])
            : (float) ($currentData['discount_value'] ?? 0);

        if (array_key_exists('discount_type', $payload)) {
            $sets[] = 'discount_type = :discount_type';
            $params[':discount_type'] = $discountType;
        }
        if (array_key_exists('discount_value', $payload)) {
            $sets[] = 'discount_value = :discount_value';
            $params[':discount_value'] = $discountValue;
        }

        $itemsPrepared = null;
        if ($recalculate) {
            $rawItems = array_key_exists('items', $payload)
                ? $payload['items']
                : (array) ($currentData['items'] ?? []);
            $itemsPrepared = $this->prepareItems($rawItems);
            if (!($itemsPrepared['ok'] ?? false)) {
                return $itemsPrepared;
            }
            $totals = $this->calculateTotals($itemsPrepared['items'], $discountType, $discountValue);
            foreach (['subtotal', 'discount_total', 'tax_total', 'total'] as $field) {
                $sets[] = "{$field} = :{$field}";
                $params[":" . $field] = $totals[$field];
            }
        }

        if ($sets === []) {
            return $this->error('No se enviaron cambios.', 422);
        }

        $sets[] = 'updated_by_user_id = :updated_by_user_id';
        $params[':updated_by_user_id'] = max(0, $actorUserId);
        $sets[] = 'updated_at = CURRENT_TIMESTAMP';

        try {
            $this->pdo->beginTransaction();
            $stmt = $this->pdo->prepare("UPDATE {$meta['table']} SET " . implode(', ', $sets) . ' WHERE id = :id AND group_id = :group_id');
            $stmt->execute($params + [':group_id' => $groupId]);

            if ($itemsPrepared !== null && array_key_exists('items', $payload)) {
                $this->replaceItems($meta['items_table'], $meta['owner_key'], $documentId, $itemsPrepared['items']);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return $this->error('No se pudo actualizar el documento comercial: ' . $e->getMessage(), 500);
        }

        return $this->show($documentType, $documentId, $groupId);
    }

    public function sendByEmail(string $documentType, int $documentId, array $payload, int $actorUserId = 0, int $groupId = 0): array
    {
        $groupId = $groupId > 0 ? $groupId : $this->groupIdForActor($actorUserId);
        $document = $this->show($documentType, $documentId, $groupId);
        if (!($document['ok'] ?? false)) {
            return $document;
        }
        $data = is_array($document['data'] ?? null) ? $document['data'] : [];
        $label = $this->documentTypeLabel($documentType);
        $recipientEmail = trim((string) ($payload['to_email'] ?? $data['client_email'] ?? $data['prospect_email'] ?? ''));
        $recipientName = trim((string) ($payload['to_name'] ?? $data['client_name'] ?? $data['prospect_name'] ?? ''));
        $subject = trim((string) ($payload['subject'] ?? $this->buildSuggestedEmailSubject($documentType, $data)));
        $intro = trim((string) ($payload['message'] ?? ''));
        if ($intro === '') {
            $intro = $this->buildSuggestedEmailMessage($documentType, $data, $recipientName);
        }

        if ($recipientEmail === '') {
            return $this->error('No hay destinatario disponible para enviar el documento.', 422);
        }

        $summary = [
            $label . ' #' . $documentId,
            'Titulo: ' . (string) ($data['title'] ?? ''),
            'Estado: ' . (string) ($data['status'] ?? ''),
            'Total: ' . number_format((float) ($data['total'] ?? 0), 2, ',', '.') . ' ' . (string) ($data['currency'] ?? 'EUR'),
        ];
        $textBody = trim($intro . "\n\n" . implode("\n", $summary));
        $htmlBody = $this->buildEmailHtmlBody($documentType, $data, $intro);
        $attachment = $this->buildPdfAttachment($documentType, $data);
        if (!($attachment['ok'] ?? false)) {
            return $attachment;
        }

        $sendResult = (new OutboundEmailService($this->pdo))->queue([
                'to_email' => $recipientEmail,
                'to_name' => $recipientName,
                'subject' => $subject,
                'text_body' => $textBody,
                'html_body' => $htmlBody,
                'client_id' => (int) ($data['client_id'] ?? 0),
                'prospect_id' => (int) ($data['prospect_id'] ?? 0),
                'commercial_document_type' => $documentType,
                'commercial_document_id' => $documentId,
                'log_as_interaction' => $payload['log_as_interaction'] ?? true,
                'source' => $payload['source'] ?? 'manual',
                'summary' => 'Documento comercial enviado: ' . $label . ' #' . $documentId . ' - ' . $subject,
                'attachments' => [[
                    'path' => (string) $attachment['path'],
                    'name' => (string) $attachment['name'],
                    'mime' => 'application/pdf',
                ]],
            ], $actorUserId);

        if (!($sendResult['ok'] ?? false)) {
            return $sendResult;
        }

        if ((string) ($data['status'] ?? '') === 'draft') {
            $statusUpdate = $this->update($documentType, $documentId, ['status' => 'sent'], $actorUserId, $groupId);
            if (!($statusUpdate['ok'] ?? false)) {
                return $statusUpdate;
            }
        }

        $fresh = $this->show($documentType, $documentId, $groupId);
        $freshData = is_array($fresh['data'] ?? null) ? $fresh['data'] : $data;

        return [
            'ok' => true,
            'status' => 202,
            'message' => 'Documento en cola para envío.',
            'data' => array_merge($freshData, [
                'email_delivery' => $sendResult['data'] ?? [],
            ]),
        ];
    }

    public function generatePdf(string $documentType, int $documentId, int $groupId = 0): array
    {
        $document = $this->show($documentType, $documentId, $groupId);
        if (!($document['ok'] ?? false)) {
            return $document;
        }

        $attachment = $this->buildPdfAttachment(
            $documentType,
            is_array($document['data'] ?? null) ? $document['data'] : [],
        );
        if (!($attachment['ok'] ?? false)) {
            return $attachment;
        }

        $path = (string) ($attachment['path'] ?? '');
        $contents = $path !== '' ? @file_get_contents($path) : false;
        if ($path !== '') {
            @unlink($path);
        }
        if ($contents === false) {
            return $this->error('No se pudo preparar el PDF del documento.', 500);
        }

        return [
            'ok' => true,
            'status' => 200,
            'data' => [
                'filename' => (string) ($attachment['name'] ?? 'documento.pdf'),
                'contents' => $contents,
            ],
        ];
    }

    public function convertProposalToBudget(int $proposalId, array $payload, int $actorUserId = 0, int $groupId = 0): array
    {
        if ($proposalId <= 0) {
            return $this->error('proposal_id no válido.', 422);
        }

        $groupId = $groupId > 0 ? $groupId : $this->groupIdForActor($actorUserId);
        if ($groupId <= 0) {
            return $this->error('No se pudo resolver el espacio de trabajo.', 403);
        }
        $proposalResult = $this->show('proposal', $proposalId, $groupId);
        if (!($proposalResult['ok'] ?? false)) {
            return $proposalResult;
        }
        $proposal = is_array($proposalResult['data'] ?? null) ? $proposalResult['data'] : [];
        $existingBudgetId = max(0, (int) ($proposal['migrated_budget_id'] ?? 0));
        $force = $this->isTruthy($payload['force'] ?? false);
        if ($existingBudgetId > 0 && !$force) {
            return $this->error('La propuesta ya fue convertida a presupuesto. Usa force=true para duplicar la conversión.', 409);
        }

        $itemsPrepared = array_key_exists('items', $payload)
            ? $this->prepareItems($payload['items'])
            : ['ok' => true, 'items' => (array) ($proposal['items'] ?? [])];
        if (!($itemsPrepared['ok'] ?? false)) {
            return $itemsPrepared;
        }

        $discountType = array_key_exists('discount_type', $payload)
            ? $this->normalizeDiscountType((string) $payload['discount_type'])
            : (string) ($proposal['discount_type'] ?? 'none');
        $discountValue = array_key_exists('discount_value', $payload)
            ? max(0.0, (float) $payload['discount_value'])
            : (float) ($proposal['discount_value'] ?? 0);
        $totals = $this->calculateTotals($itemsPrepared['items'], $discountType, $discountValue);

        $title = trim((string) ($payload['title'] ?? $proposal['title'] ?? ''));
        if ($title === '') {
            return $this->error('No se pudo resolver el título del presupuesto.', 422);
        }

        $clientId = array_key_exists('client_id', $payload)
            ? max(0, (int) $payload['client_id'])
            : max(0, (int) ($proposal['client_id'] ?? 0));
        $prospectId = array_key_exists('prospect_id', $payload)
            ? max(0, (int) $payload['prospect_id'])
            : max(0, (int) ($proposal['prospect_id'] ?? 0));
        if ($clientId > 0 && $prospectId > 0) {
            return $this->error('Solo puedes vincular cliente o prospecto, no ambos.', 422);
        }
        if ($clientId > 0 && !$this->entityExists('clients', $clientId, $groupId)) {
            return $this->error('El cliente indicado no existe.', 422);
        }
        if ($prospectId > 0 && !$this->entityExists('prospects', $prospectId, $groupId)) {
            return $this->error('El prospecto indicado no existe.', 422);
        }

        $budgetStatus = $this->normalizeStatus((string) ($payload['status'] ?? 'draft'));
        $proposalStatus = $this->normalizeStatus((string) ($payload['proposal_status'] ?? 'converted'));

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("
                INSERT INTO core_budgets (
                    group_id, source_proposal_id, client_id, prospect_id, title, description, footer_terms, template_snapshot_json, status,
                    currency, discount_type, discount_value, subtotal, discount_total, tax_total, total,
                    valid_until, created_by_user_id, updated_by_user_id, created_at, updated_at
                ) VALUES (
                    :group_id, :source_proposal_id, :client_id, :prospect_id, :title, :description, :footer_terms, :template_snapshot_json, :status,
                    :currency, :discount_type, :discount_value, :subtotal, :discount_total, :tax_total, :total,
                    :valid_until, :created_by_user_id, :updated_by_user_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ");
            $stmt->execute([
                ':group_id' => $groupId,
                ':source_proposal_id' => $proposalId,
                ':client_id' => $clientId > 0 ? $clientId : null,
                ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                ':title' => $title,
                ':description' => $this->nullableString($payload['description'] ?? ($proposal['description'] ?? null)),
                ':footer_terms' => $this->nullableString($payload['footer_terms'] ?? ($proposal['footer_terms'] ?? null)),
                ':template_snapshot_json' => \DocumentTemplateSnapshot::freeze($this->pdo),
                ':status' => $budgetStatus,
                ':currency' => $this->normalizeCurrency((string) ($payload['currency'] ?? ($proposal['currency'] ?? 'EUR'))),
                ':discount_type' => $discountType,
                ':discount_value' => $discountValue,
                ':subtotal' => $totals['subtotal'],
                ':discount_total' => $totals['discount_total'],
                ':tax_total' => $totals['tax_total'],
                ':total' => $totals['total'],
                ':valid_until' => $this->normalizeDate($payload['valid_until'] ?? ($proposal['valid_until'] ?? null)),
                ':created_by_user_id' => max(0, $actorUserId),
                ':updated_by_user_id' => max(0, $actorUserId),
            ]);

            $budgetId = (int) $this->pdo->lastInsertId();
            $this->replaceItems('core_budget_items', 'budget_id', $budgetId, $itemsPrepared['items']);

            $proposalUpdate = $this->pdo->prepare("
                UPDATE core_proposals
                SET migrated_budget_id = :budget_id,
                    status = :status,
                    updated_by_user_id = :updated_by_user_id,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :proposal_id AND group_id = :group_id
            ");
            $proposalUpdate->execute([
                ':budget_id' => $budgetId,
                ':status' => $proposalStatus,
                ':updated_by_user_id' => max(0, $actorUserId),
                ':proposal_id' => $proposalId,
                ':group_id' => $groupId,
            ]);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return $this->error('No se pudo convertir la propuesta a presupuesto: ' . $e->getMessage(), 500);
        }

        $budgetResult = $this->show('budget', $budgetId, $groupId);
        if (!($budgetResult['ok'] ?? false)) {
            return $budgetResult;
        }

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Propuesta convertida a presupuesto.',
            'data' => array_merge(
                is_array($budgetResult['data'] ?? null) ? $budgetResult['data'] : [],
                [
                    'source_proposal_id' => $proposalId,
                    'converted_from_proposal' => true,
                ]
            ),
        ];
    }

    public function fetchBudgetThreadMessages(int $budgetId, int $currentUserId = 0, int $groupId = 0): array
    {
        if ($budgetId <= 0) {
            return $this->error('Presupuesto no válido.', 422);
        }

        $groupId = $groupId > 0 ? $groupId : $this->groupIdForActor($currentUserId);
        if ($groupId <= 0) {
            return $this->error('No se pudo resolver el espacio de trabajo.', 403);
        }
        $stmtBudget = $this->pdo->prepare('SELECT status FROM core_budgets WHERE id = :id AND group_id = :group_id LIMIT 1');
        $stmtBudget->execute([':id' => $budgetId, ':group_id' => $groupId]);
        $budgetStatus = (string) ($stmtBudget->fetchColumn() ?: '');
        if ($budgetStatus === '') {
            return $this->error('El presupuesto ya no existe.', 404);
        }

        $this->ensureBudgetThreadTable();

        try {
            $stmt = $this->pdo->prepare('
                SELECT
                    tm.id,
                    tm.budget_id,
                    tm.user_id,
                    tm.message,
                    tm.created_at,
                    u.name AS user_name,
                    u.email AS user_email,
                    u.avatar_style,
                    u.avatar_seed
                FROM core_budget_thread_messages tm
                LEFT JOIN users u ON u.id = tm.user_id
                WHERE tm.budget_id = :budget_id
                ORDER BY tm.created_at ASC, tm.id ASC
                LIMIT 300
            ');
            $stmt->execute([':budget_id' => $budgetId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $messages = [];
            foreach ($rows as $row) {
                $userName = trim((string) ($row['user_name'] ?? 'Usuario'));
                $userEmail = (string) ($row['user_email'] ?? '');
                $avatarStyle = (string) ($row['avatar_style'] ?? '');
                $avatarSeed = (string) ($row['avatar_seed'] ?? '');
                $avatarKey = $userEmail !== '' ? $userEmail : $userName;
                $avatarChoice = function_exists('user_avatar_choice')
                    ? user_avatar_choice($avatarStyle, $avatarSeed, $avatarKey)
                    : ['style' => 'initials', 'seed' => $avatarKey];
                $avatarUrl = function_exists('user_avatar_url')
                    ? user_avatar_url((string) ($avatarChoice['style'] ?? 'initials'), (string) ($avatarChoice['seed'] ?? $avatarKey), 40)
                    : '';
                $createdAt = (string) ($row['created_at'] ?? '');
                $createdTs = strtotime($createdAt);

                $messages[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'budget_id' => (int) ($row['budget_id'] ?? 0),
                    'user_id' => (int) ($row['user_id'] ?? 0),
                    'user_name' => $userName !== '' ? $userName : 'Usuario',
                    'message' => (string) ($row['message'] ?? ''),
                    'created_at' => $createdAt,
                    'created_label' => $createdTs !== false ? date('d/m H:i', $createdTs) : '',
                    'avatar_url' => $avatarUrl,
                    'is_me' => ((int) ($row['user_id'] ?? 0)) === $currentUserId,
                ];
            }

            return [
                'ok' => true,
                'status' => 200,
                'data' => [
                    'messages' => $messages,
                    'budget_status' => $budgetStatus,
                    'thread_count' => count($messages),
                ],
            ];
        } catch (\Throwable $e) {
            return $this->error('No se pudo cargar la conversación del presupuesto: ' . $e->getMessage(), 500);
        }
    }

    public function postBudgetThreadMessage(int $budgetId, int $userId, string $message, int $groupId = 0): array
    {
        $message = trim($message);
        if ($userId <= 0) {
            return $this->error('Sesión no válida.', 422);
        }
        if ($budgetId <= 0) {
            return $this->error('Presupuesto no válido.', 422);
        }
        if ($message === '') {
            return $this->error('Escribe un mensaje antes de enviar.', 422);
        }
        if (mb_strlen($message, 'UTF-8') > 1200) {
            $message = mb_substr($message, 0, 1200, 'UTF-8');
        }

        $groupId = $groupId > 0 ? $groupId : $this->groupIdForActor($userId);
        if ($groupId <= 0) {
            return $this->error('No se pudo resolver el espacio de trabajo.', 403);
        }
        $stmtBudget = $this->pdo->prepare('SELECT title FROM core_budgets WHERE id = :id AND group_id = :group_id LIMIT 1');
        $stmtBudget->execute([':id' => $budgetId, ':group_id' => $groupId]);
        $budgetTitle = trim((string) ($stmtBudget->fetchColumn() ?: ''));
        if ($budgetTitle === '') {
            return $this->error('El presupuesto ya no existe.', 404);
        }

        $this->ensureBudgetThreadTable();

        try {
            $stmtInsert = $this->pdo->prepare('
                INSERT INTO core_budget_thread_messages (budget_id, user_id, message, created_at)
                VALUES (:budget_id, :user_id, :message, CURRENT_TIMESTAMP)
            ');
            $stmtInsert->execute([
                ':budget_id' => $budgetId,
                ':user_id' => $userId,
                ':message' => $message,
            ]);

            $thread = $this->fetchBudgetThreadMessages($budgetId, $userId, $groupId);
            if (!($thread['ok'] ?? false)) {
                return $thread;
            }

            return [
                'ok' => true,
                'status' => 201,
                'message' => 'Mensaje publicado.',
                'data' => [
                    'budget_id' => $budgetId,
                    'budget_title' => $budgetTitle,
                    'messages' => $thread['data']['messages'] ?? [],
                    'thread_count' => (int) ($thread['data']['thread_count'] ?? 0),
                ],
            ];
        } catch (\Throwable $e) {
            return $this->error('No se pudo publicar el mensaje del presupuesto: ' . $e->getMessage(), 500);
        }
    }

    private function buildListWhere(string $status, string $search, int $clientId, int $prospectId, int $groupId): array
    {
        $where = ['d.group_id = :group_id'];
        $params = [':group_id' => $groupId];
        if ($status !== '') {
            $where[] = 'LOWER(COALESCE(d.status, \'\')) = LOWER(:status)';
            $params[':status'] = $status;
        }
        if ($search !== '') {
            $where[] = '(LOWER(COALESCE(d.title, \'\')) LIKE LOWER(:q) OR LOWER(COALESCE(d.description, \'\')) LIKE LOWER(:q) OR LOWER(COALESCE(c.name, \'\')) LIKE LOWER(:q) OR LOWER(COALESCE(p.name, \'\')) LIKE LOWER(:q))';
            $params[':q'] = '%' . $search . '%';
        }
        if ($clientId > 0) {
            $where[] = 'd.client_id = :client_id';
            $params[':client_id'] = $clientId;
        }
        if ($prospectId > 0) {
            $where[] = 'd.prospect_id = :prospect_id';
            $params[':prospect_id'] = $prospectId;
        }
        return [implode(' AND ', $where), $params];
    }

    private function documentMeta(string $documentType): ?array
    {
        return match ($this->normalizeDocumentType($documentType)) {
            'proposal' => ['table' => 'core_proposals', 'items_table' => 'core_proposal_items', 'owner_key' => 'proposal_id'],
            'budget' => ['table' => 'core_budgets', 'items_table' => 'core_budget_items', 'owner_key' => 'budget_id'],
            default => null,
        };
    }

    private function documentTypeLabel(string $documentType): string
    {
        return $this->normalizeDocumentType($documentType) === 'budget' ? 'Presupuesto' : 'Propuesta';
    }

    private function buildSuggestedEmailSubject(string $documentType, array $data): string
    {
        $label = $this->documentTypeLabel($documentType);
        $documentId = max(0, (int) ($data['id'] ?? 0));
        $title = trim((string) ($data['title'] ?? ''));

        return $label . ' #' . $documentId . ($title !== '' ? ' - ' . $title : '');
    }

    private function buildSuggestedEmailMessage(string $documentType, array $data, string $recipientName = ''): string
    {
        $label = $this->documentTypeLabel($documentType);
        $documentId = max(0, (int) ($data['id'] ?? 0));
        $title = trim((string) ($data['title'] ?? ''));
        $validUntil = trim((string) ($data['valid_until'] ?? ''));
        $currency = trim((string) ($data['currency'] ?? 'EUR'));
        $total = number_format((float) ($data['total'] ?? 0), 2, ',', '.');
        $salutation = $recipientName !== '' ? 'Hola ' . $recipientName . ',' : 'Hola,';

        $lines = [
            $salutation,
            '',
            'Te enviamos adjunto el ' . strtolower($label) . ' #' . $documentId . ($title !== '' ? ' correspondiente a "' . $title . '"' : '') . '.',
            'El importe total es de ' . $total . ' ' . $currency . '.',
        ];

        if ($validUntil !== '') {
            $lines[] = 'La validez indicada del documento es hasta el ' . $this->formatDateForHuman($validUntil) . '.';
        }

        $lines[] = 'Quedamos pendientes de tu revisión.';
        $lines[] = '';
        $lines[] = 'Gracias.';

        return implode("\n", $lines);
    }

    private function buildEmailHtmlBody(string $documentType, array $data, string $intro): string
    {
        $label = $this->documentTypeLabel($documentType);
        $documentId = max(0, (int) ($data['id'] ?? 0));
        $title = trim((string) ($data['title'] ?? ''));
        $status = trim((string) ($data['status'] ?? ''));
        $currency = trim((string) ($data['currency'] ?? 'EUR'));
        $total = number_format((float) ($data['total'] ?? 0), 2, ',', '.');
        $validUntil = trim((string) ($data['valid_until'] ?? ''));

        $rows = [
            ['label' => 'Documento', 'value' => $label . ' #' . $documentId],
            ['label' => 'Título', 'value' => $title !== '' ? $title : 'Sin título'],
            ['label' => 'Estado', 'value' => $status !== '' ? $status : 'N/D'],
            ['label' => 'Total', 'value' => $total . ' ' . $currency],
        ];
        if ($validUntil !== '') {
            $rows[] = ['label' => 'Validez', 'value' => $this->formatDateForHuman($validUntil)];
        }

        $portalUrl = max(0, (int) ($data['client_id'] ?? 0)) > 0 ? app_absolute_url('portal.php', $this->pdo) : '';

        return system_mail_render($this->pdo, [
            'eyebrow' => $label,
            'title' => $label . ' #' . $documentId,
            'lead' => 'Te enviamos este documento comercial adjunto en PDF para tu revisión.',
            'accent' => $documentType === 'budget' ? '#16a34a' : '#2563eb',
            'accent_soft' => $documentType === 'budget' ? '#f0fdf4' : '#eff6ff',
            'cta_label' => $portalUrl !== '' ? 'Acceder al portal' : '',
            'cta_url' => $portalUrl,
            'summary_rows' => $rows,
            'sections' => [[
                'title' => 'Mensaje',
                'content_html' => '<div style="white-space:pre-wrap;">' . system_mail_escape($intro) . '</div>',
            ]],
            'footer_text' => 'El documento viaja adjunto en formato PDF.',
        ]);
    }

    private function buildPdfAttachment(string $documentType, array $data): array
    {
        $documentId = max(0, (int) ($data['id'] ?? 0));
        $label = $this->documentTypeLabel($documentType);
        $html = $this->buildPdfHtml($documentType, $data);
        $directory = dirname(__DIR__, 3) . '/storage/tmp/queued-commercial-documents';
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            return $this->error('No se pudo preparar el adjunto PDF.', 500);
        }
        $pdfPath = $directory . '/commercial-document-' . $documentId . '-' . bin2hex(random_bytes(8)) . '.pdf';

        try {
            $options = new Options();
            $options->set('isRemoteEnabled', true);
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            $pdf = $dompdf->output();
            if (@file_put_contents($pdfPath, $pdf) === false) {
                return $this->error('No se pudo escribir el adjunto PDF.', 500);
            }
        } catch (\Throwable $e) {
            @unlink($pdfPath);
            return $this->error('No se pudo generar el PDF del documento: ' . $e->getMessage(), 500);
        }

        $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($label . '-' . $documentId)) ?: 'documento';
        return [
            'ok' => true,
            'path' => $pdfPath,
            'name' => $slug . '.pdf',
        ];
    }

    private function buildPdfHtml(string $documentType, array $data): string
    {
        $label = $this->documentTypeLabel($documentType);
        $documentId = max(0, (int) ($data['id'] ?? 0));
        $title = trim((string) ($data['title'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $terms = trim((string) ($data['footer_terms'] ?? ''));
        $recipient = trim((string) ($data['client_name'] ?? $data['prospect_name'] ?? ''));
        $recipientEmail = trim((string) ($data['client_email'] ?? $data['prospect_email'] ?? ''));
        $currency = trim((string) ($data['currency'] ?? 'EUR'));
        $validUntil = trim((string) ($data['valid_until'] ?? ''));
        $subtotal = number_format((float) ($data['subtotal'] ?? 0), 2, ',', '.');
        $discountTotal = number_format((float) ($data['discount_total'] ?? 0), 2, ',', '.');
        $taxTotal = number_format((float) ($data['tax_total'] ?? 0), 2, ',', '.');
        $total = number_format((float) ($data['total'] ?? 0), 2, ',', '.');
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];

        $itemRows = '';
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $itemRows .= '<tr>'
                . '<td>' . htmlspecialchars((string) ($item['concept'] ?? ''), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td class="num">' . htmlspecialchars(number_format((float) ($item['qty'] ?? 0), 2, ',', '.'), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td class="num">' . htmlspecialchars(number_format((float) ($item['unit_price'] ?? 0), 2, ',', '.'), ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td class="num">' . htmlspecialchars(number_format((float) ($item['tax_percent'] ?? 0), 2, ',', '.'), ENT_QUOTES, 'UTF-8') . '%</td>'
                . '<td class="num total-cell">' . htmlspecialchars(number_format((float) ($item['line_total'] ?? 0), 2, ',', '.'), ENT_QUOTES, 'UTF-8') . '</td>'
                . '</tr>';
        }
        if ($itemRows === '') {
            $itemRows = '<tr><td colspan="5" class="empty">Sin líneas definidas.</td></tr>';
        }

        return '<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
body{font-family:DejaVu Sans,Arial,sans-serif;color:#0f172a;font-size:12px;line-height:1.45;margin:28px;}
.header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px;}
.badge{display:inline-block;padding:6px 10px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;}
.title{font-size:28px;font-weight:700;margin:10px 0 6px;}
.muted{color:#64748b;}
.grid{width:100%;margin-bottom:18px;border-collapse:separate;border-spacing:0 10px;}
.card{background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;padding:14px;}
table.items{width:100%;border-collapse:collapse;margin-top:14px;}
table.items th{background:#f1f5f9;color:#475569;font-size:11px;text-transform:uppercase;letter-spacing:.06em;text-align:left;padding:10px;}
table.items td{border-bottom:1px solid #e2e8f0;padding:10px;vertical-align:top;}
.num{text-align:right;}
.total-cell{font-weight:700;}
.empty{text-align:center;color:#64748b;padding:18px;}
.totals{width:280px;margin-left:auto;margin-top:18px;border-collapse:collapse;}
.totals td{padding:8px 0;}
.totals .label{color:#64748b;}
.totals .final td{font-size:15px;font-weight:700;border-top:1px solid #cbd5e1;padding-top:12px;}
.terms{margin-top:22px;padding:14px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;}
</style>
</head>
<body>
    <div class="header">
        <div>
            <span class="badge">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span>
            <div class="title">' . htmlspecialchars($title !== '' ? $title : ($label . ' #' . $documentId), ENT_QUOTES, 'UTF-8') . '</div>
            <div class="muted">' . htmlspecialchars($label . ' #' . $documentId, ENT_QUOTES, 'UTF-8') . '</div>
        </div>
        <div class="card">
            <div><strong>Destinatario:</strong> ' . htmlspecialchars($recipient !== '' ? $recipient : 'Sin asignar', ENT_QUOTES, 'UTF-8') . '</div>
            <div class="muted">' . htmlspecialchars($recipientEmail, ENT_QUOTES, 'UTF-8') . '</div>
            <div style="margin-top:8px;"><strong>Validez:</strong> ' . htmlspecialchars($validUntil !== '' ? $this->formatDateForHuman($validUntil) : 'No indicada', ENT_QUOTES, 'UTF-8') . '</div>
        </div>
    </div>
    ' . ($description !== '' ? '<div class="card" style="margin-bottom:18px;">' . nl2br(htmlspecialchars($description, ENT_QUOTES, 'UTF-8')) . '</div>' : '') . '
    <table class="items">
        <thead>
            <tr>
                <th>Concepto</th>
                <th class="num">Cant.</th>
                <th class="num">Precio</th>
                <th class="num">IVA</th>
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>' . $itemRows . '</tbody>
    </table>
    <table class="totals">
        <tr><td class="label">Subtotal</td><td class="num">' . htmlspecialchars($subtotal . ' ' . $currency, ENT_QUOTES, 'UTF-8') . '</td></tr>
        <tr><td class="label">Descuento</td><td class="num">' . htmlspecialchars($discountTotal . ' ' . $currency, ENT_QUOTES, 'UTF-8') . '</td></tr>
        <tr><td class="label">Impuestos</td><td class="num">' . htmlspecialchars($taxTotal . ' ' . $currency, ENT_QUOTES, 'UTF-8') . '</td></tr>
        <tr class="final"><td>Total</td><td class="num">' . htmlspecialchars($total . ' ' . $currency, ENT_QUOTES, 'UTF-8') . '</td></tr>
    </table>
    ' . ($terms !== '' ? '<div class="terms"><strong>Condiciones</strong><br>' . nl2br(htmlspecialchars($terms, ENT_QUOTES, 'UTF-8')) . '</div>' : '') . '
</body>
</html>';
    }

    private function formatDateForHuman(string $value): string
    {
        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return $value;
        }

        return date('d/m/Y', $timestamp);
    }

    private function decorateRow(string $documentType, array $row, bool $withItems): array
    {
        $documentId = (int) ($row['id'] ?? 0);
        $data = [
            'document_type' => $documentType,
            'id' => $documentId,
            'title' => (string) ($row['title'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'footer_terms' => (string) ($row['footer_terms'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'currency' => (string) ($row['currency'] ?? 'EUR'),
            'discount_type' => (string) ($row['discount_type'] ?? 'none'),
            'discount_value' => (float) ($row['discount_value'] ?? 0),
            'subtotal' => (float) ($row['subtotal'] ?? 0),
            'discount_total' => (float) ($row['discount_total'] ?? 0),
            'tax_total' => (float) ($row['tax_total'] ?? 0),
            'total' => (float) ($row['total'] ?? 0),
            'totals_breakdown' => [
                'subtotal_before_tax' => (float) ($row['subtotal'] ?? 0),
                'discount_total' => (float) ($row['discount_total'] ?? 0),
                'tax_total' => (float) ($row['tax_total'] ?? 0),
                'grand_total' => (float) ($row['total'] ?? 0),
                'formula' => 'total = subtotal - discount_total + tax_total',
            ],
            'valid_until' => (string) ($row['valid_until'] ?? ''),
            'source_proposal_id' => isset($row['source_proposal_id']) ? (int) $row['source_proposal_id'] : null,
            'migrated_budget_id' => isset($row['migrated_budget_id']) ? (int) $row['migrated_budget_id'] : null,
            'group_id' => isset($row['group_id']) ? (int) $row['group_id'] : 0,
            'client_id' => isset($row['client_id']) ? (int) $row['client_id'] : null,
            'prospect_id' => isset($row['prospect_id']) ? (int) $row['prospect_id'] : null,
            'client_name' => (string) ($row['client_name'] ?? ''),
            'client_email' => (string) ($row['client_email'] ?? ''),
            'prospect_name' => (string) ($row['prospect_name'] ?? ''),
            'prospect_email' => (string) ($row['prospect_email'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            '_canonical_url' => '/api/v1/commercial-documents/' . $documentType . '/' . $documentId,
            '_preview_url' => '/router.php?view=propuestas_presupuestos',
            '_ui_visible_in' => ['propuestas_presupuestos'],
        ];

        if ($withItems) {
            $meta = $this->documentMeta($documentType);
            $stmt = $this->pdo->prepare("
                SELECT id, sort_order, concept, qty, unit_price, tax_percent, line_discount_pct, line_subtotal, line_discount_amount, line_tax, line_total
                FROM {$meta['items_table']}
                WHERE {$meta['owner_key']} = :id
                ORDER BY sort_order ASC, id ASC
            ");
            $stmt->execute([':id' => $documentId]);
            $data['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        return $data;
    }

    private function prepareItems(mixed $items): array
    {
        if (!is_array($items) || $items === []) {
            return $this->error('items debe contener al menos una línea.', 422);
        }

        $normalized = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                return $this->error('Cada item debe ser un objeto.', 422);
            }
            $concept = trim((string) ($item['concept'] ?? ''));
            if ($concept === '') {
                return $this->error('Cada item requiere concept.', 422);
            }
            $qty = max(0.01, $this->parseNumericValue($item['qty'] ?? 1, 1.0));
            $unitPrice = max(0.0, $this->parseNumericValue($item['unit_price'] ?? 0, 0.0));
            $taxPercent = max(0.0, $this->parseNumericValue($item['tax_percent'] ?? 0, 0.0));
            $lineDiscountPct = min(100.0, max(0.0, $this->parseNumericValue($item['line_discount_pct'] ?? 0, 0.0)));
            $lineSubtotal = round($qty * $unitPrice, 2);
            $lineDiscountAmount = round($lineSubtotal * ($lineDiscountPct / 100), 2);
            $taxableBase = max(0.0, $lineSubtotal - $lineDiscountAmount);
            $lineTax = round($taxableBase * ($taxPercent / 100), 2);
            $lineTotal = round($taxableBase + $lineTax, 2);

            $normalized[] = [
                'sort_order' => $index,
                'concept' => $concept,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'tax_percent' => $taxPercent,
                'line_discount_pct' => $lineDiscountPct,
                'line_subtotal' => $lineSubtotal,
                'line_discount_amount' => $lineDiscountAmount,
                'line_tax' => $lineTax,
                'line_total' => $lineTotal,
            ];
        }

        return ['ok' => true, 'items' => $normalized];
    }

    private function calculateTotals(array $items, string $discountType, float $discountValue): array
    {
        $subtotal = 0.0;
        $lineDiscountTotal = 0.0;
        $lineTaxTotal = 0.0;
        foreach ($items as $item) {
            $subtotal += (float) ($item['line_subtotal'] ?? 0);
            $lineDiscountTotal += (float) ($item['line_discount_amount'] ?? 0);
            $lineTaxTotal += (float) ($item['line_tax'] ?? 0);
        }

        $netBeforeGlobalDiscount = max(0.0, $subtotal - $lineDiscountTotal);
        $globalDiscount = match ($discountType) {
            'percent' => round($netBeforeGlobalDiscount * ($this->parseNumericValue($discountValue, 0.0) / 100), 2),
            'fixed' => round(min($this->parseNumericValue($discountValue, 0.0), $netBeforeGlobalDiscount), 2),
            default => 0.0,
        };
        $discountRatio = $netBeforeGlobalDiscount > 0 ? min(1.0, $globalDiscount / $netBeforeGlobalDiscount) : 0.0;
        $adjustedTax = round($lineTaxTotal * (1 - $discountRatio), 2);
        $discountTotal = round($lineDiscountTotal + $globalDiscount, 2);

        return [
            'subtotal' => round($subtotal, 2),
            'discount_total' => $discountTotal,
            'tax_total' => $adjustedTax,
            'total' => round(max(0.0, $subtotal - $discountTotal + $adjustedTax), 2),
        ];
    }

    private function parseNumericValue(mixed $value, float $default = 0.0): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return $default;
        }

        $raw = preg_replace('/[^\d,\.\-]/u', '', $raw) ?? '';
        if ($raw === '' || $raw === '-' || $raw === ',' || $raw === '.') {
            return $default;
        }

        $hasComma = str_contains($raw, ',');
        $hasDot = str_contains($raw, '.');

        if ($hasComma && $hasDot) {
            $lastComma = strrpos($raw, ',');
            $lastDot = strrpos($raw, '.');
            if ($lastComma !== false && $lastDot !== false) {
                if ($lastComma > $lastDot) {
                    $raw = str_replace('.', '', $raw);
                    $raw = str_replace(',', '.', $raw);
                } else {
                    $raw = str_replace(',', '', $raw);
                }
            }
        } elseif ($hasComma) {
            $raw = str_replace(',', '.', $raw);
        } elseif ($hasDot) {
            $parts = explode('.', $raw);
            if (count($parts) > 2) {
                $decimal = array_pop($parts);
                $raw = implode('', $parts) . '.' . $decimal;
            }
        }

        return is_numeric($raw) ? (float) $raw : $default;
    }

    private function replaceItems(string $table, string $ownerKey, int $documentId, array $items): void
    {
        $deleteStmt = $this->pdo->prepare("DELETE FROM {$table} WHERE {$ownerKey} = :id");
        $deleteStmt->execute([':id' => $documentId]);

        $insert = $this->pdo->prepare("
            INSERT INTO {$table} (
                {$ownerKey}, sort_order, concept, qty, unit_price, tax_percent,
                line_discount_pct, line_subtotal, line_discount_amount, line_tax, line_total,
                created_at, updated_at
            ) VALUES (
                :owner_id, :sort_order, :concept, :qty, :unit_price, :tax_percent,
                :line_discount_pct, :line_subtotal, :line_discount_amount, :line_tax, :line_total,
                CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )
        ");

        foreach ($items as $item) {
            $insert->execute([
                ':owner_id' => $documentId,
                ':sort_order' => (int) ($item['sort_order'] ?? 0),
                ':concept' => (string) ($item['concept'] ?? ''),
                ':qty' => (float) ($item['qty'] ?? 0),
                ':unit_price' => (float) ($item['unit_price'] ?? 0),
                ':tax_percent' => (float) ($item['tax_percent'] ?? 0),
                ':line_discount_pct' => (float) ($item['line_discount_pct'] ?? 0),
                ':line_subtotal' => (float) ($item['line_subtotal'] ?? 0),
                ':line_discount_amount' => (float) ($item['line_discount_amount'] ?? 0),
                ':line_tax' => (float) ($item['line_tax'] ?? 0),
                ':line_total' => (float) ($item['line_total'] ?? 0),
            ]);
        }
    }

    public function groupIdForActor(int $actorUserId): int
    {
        if ($actorUserId <= 0) {
            return 0;
        }
        $stmt = $this->pdo->prepare('SELECT group_id FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $actorUserId]);
        return max(0, (int) $stmt->fetchColumn());
    }

    private function entityExists(string $table, int $id, int $groupId): bool
    {
        try {
            $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE id = :id AND group_id = :group_id LIMIT 1");
            $stmt->execute([':id' => $id, ':group_id' => $groupId]);
            if ((bool) $stmt->fetchColumn()) {
                return true;
            }
            $scoped = $this->pdo->query("SELECT COUNT(*) FROM {$table} WHERE group_id IS NOT NULL AND group_id <> 0")?->fetchColumn();
            if ((int) $scoped > 0) {
                return false;
            }
        } catch (\Throwable) {
            // Compatibilidad con tenants aún pendientes de la migración que
            // añadió group_id a clientes y prospectos.
        }
        $stmt = $this->pdo->prepare("SELECT id FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    private function normalizeDocumentType(string $value): string
    {
        $value = strtolower(trim($value));
        return in_array($value, ['proposal', 'budget'], true) ? $value : '';
    }

    private function normalizeDiscountType(string $value): string
    {
        $value = strtolower(trim($value));
        return in_array($value, ['none', 'percent', 'fixed'], true) ? $value : 'none';
    }

    private function normalizeStatus(string $value): string
    {
        $value = strtolower(trim($value));
        return in_array($value, ['draft', 'sent', 'accepted', 'rejected', 'cancelled', 'converted'], true)
            ? $value
            : 'draft';
    }

    private function normalizeCurrency(string $value): string
    {
        $value = strtoupper(trim($value));
        return $value !== '' ? substr($value, 0, 10) : 'EUR';
    }

    private function normalizeDate(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value))->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : null;
    }

    private function isTruthy(mixed $value): bool
    {
        return in_array($value, [1, '1', true, 'true', 'yes', 'on'], true);
    }

    private function ensureBudgetThreadTable(): void
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS core_budget_thread_messages (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    budget_id INTEGER NOT NULL,
                    user_id INTEGER NOT NULL,
                    message TEXT NOT NULL,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_core_budget_thread_budget ON core_budget_thread_messages(budget_id)');
            return;
        }

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS core_budget_thread_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                budget_id INT NOT NULL,
                user_id INT NOT NULL,
                message TEXT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_core_budget_thread_budget (budget_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function error(string $message, int $status): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'error' => $message,
        ];
    }
}
