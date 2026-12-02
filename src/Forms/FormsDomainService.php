<?php
declare(strict_types=1);

namespace App\Forms;

use PDO;
use Throwable;

require_once __DIR__ . '/lib.php';

final class FormsDomainService
{
    public function __construct(
        private PDO $pdo
    ) {
        formularios_ensure_schema($this->pdo);
    }

    public function listTemplates(): array
    {
        return array_map(function (array $row): array {
            return [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'slug' => (string) ($row['slug'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'is_system' => !empty($row['is_system']),
                'schema' => formularios_decode_schema((string) ($row['schema_json'] ?? '[]')) ?? [],
            ];
        }, formularios_get_templates($this->pdo));
    }

    public function listForms(array $filters = []): array
    {
        $rows = array_map(fn(array $row): array => $this->normalizeFormListRow($row), formularios_get_forms($this->pdo));
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')), 'UTF-8');
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        $ownerUserId = max(0, (int) ($filters['owner_user_id'] ?? 0));

        $rows = array_values(array_filter($rows, static function (array $row) use ($search, $status, $ownerUserId): bool {
            if ($status !== '' && (string) ($row['status'] ?? '') !== $status) {
                return false;
            }
            if ($ownerUserId > 0 && (int) ($row['owner_user_id'] ?? 0) !== $ownerUserId) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $haystack = mb_strtolower(trim((string) (($row['name'] ?? '') . ' ' . ($row['description'] ?? ''))), 'UTF-8');
            return str_contains($haystack, $search);
        }));

        return $this->paginateRows($rows, (int) ($filters['page'] ?? 1), (int) ($filters['limit'] ?? 25));
    }

    public function getForm(int $formId): ?array
    {
        $form = formularios_get_form($this->pdo, $formId);
        if (!$form) {
            return null;
        }

        $latestVersion = formularios_get_latest_version($this->pdo, $formId);
        $latestPublishedVersion = formularios_get_latest_published_version($this->pdo, $formId);
        $links = array_map(fn(array $row): array => $this->normalizePublicLinkRow($row), formularios_get_public_links($this->pdo, $formId));

        return array_merge($this->normalizeFormListRow($form), [
            'latest_version' => $latestVersion ? $this->normalizeVersionRow($latestVersion) : null,
            'latest_published_version' => $latestPublishedVersion ? $this->normalizeVersionRow($latestPublishedVersion) : null,
            'public_links' => $links,
        ]);
    }

    public function createForm(array $payload, int $actorUserId): array
    {
        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El nombre del formulario es obligatorio.'];
        }

        $description = trim((string) ($payload['description'] ?? ''));
        $publish = $this->toBool($payload['publish'] ?? false) || strtolower(trim((string) ($payload['status'] ?? ''))) === 'published';
        $schema = $this->resolveSchemaPayload($payload, null);
        $slug = formularios_unique_slug($this->pdo, formularios_slugify($name) ?: 'formulario', 0);
        $ownerUserId = max(0, (int) ($payload['owner_user_id'] ?? $actorUserId));

        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO mod_forms (name, slug, description, status, created_by, updated_by, created_at, updated_at)
                VALUES (:name, :slug, :description, :status, :created_by, :updated_by, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ');
            $stmt->execute([
                ':name' => $name,
                ':slug' => $slug,
                ':description' => $description !== '' ? $description : null,
                ':status' => $publish ? 'published' : $this->normalizeFormStatus((string) ($payload['status'] ?? 'draft')),
                ':created_by' => $actorUserId > 0 ? $actorUserId : null,
                ':updated_by' => $actorUserId > 0 ? $actorUserId : null,
            ]);
            $formId = (int) $this->pdo->lastInsertId();
            formularios_update_form_meta($this->pdo, $formId, [
                'owner_user_id' => $ownerUserId,
                'updated_by' => $actorUserId,
            ]);

            $versionId = formularios_create_version($this->pdo, $formId, $schema, $publish, $actorUserId);
            if ($publish) {
                formularios_sync_default_public_link($this->pdo, $formId, $versionId, $actorUserId);
            }

            $data = $this->getForm($formId);
            formularios_fire_webhook_event('form.created', [
                'form' => formularios_webhook_form_payload($this->pdo, $formId),
                'actor_user_id' => $actorUserId,
            ]);
            if ($publish) {
                formularios_fire_webhook_event('form.published', [
                    'form' => formularios_webhook_form_payload($this->pdo, $formId),
                    'actor_user_id' => $actorUserId,
                ]);
            }

            return ['ok' => true, 'status' => 201, 'data' => $data];
        } catch (Throwable $e) {
            error_log('FormsDomainService/createForm: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo crear el formulario.'];
        }
    }

    public function updateForm(int $formId, array $payload, int $actorUserId): array
    {
        $current = $this->getForm($formId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Formulario no encontrado.'];
        }

        $name = trim((string) ($payload['name'] ?? ($current['name'] ?? '')));
        if ($name === '') {
            return ['ok' => false, 'status' => 422, 'error' => 'El nombre del formulario es obligatorio.'];
        }

        $description = trim((string) ($payload['description'] ?? ($current['description'] ?? '')));
        $status = array_key_exists('status', $payload)
            ? $this->normalizeFormStatus((string) $payload['status'])
            : (string) ($current['status'] ?? 'draft');
        $publish = $this->toBool($payload['publish'] ?? false) || $status === 'published';
        $schemaFallback = is_array($current['latest_version']['schema'] ?? null) ? $current['latest_version']['schema'] : formularios_default_contact_template_schema();
        $schema = $this->resolveSchemaPayload($payload, $schemaFallback);
        $slug = formularios_unique_slug($this->pdo, formularios_slugify((string) ($payload['slug'] ?? $name)) ?: 'formulario', $formId);

        try {
            $stmt = $this->pdo->prepare('
                UPDATE mod_forms
                SET name = :name,
                    slug = :slug,
                    description = :description,
                    status = :status,
                    updated_by = :updated_by,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $stmt->execute([
                ':id' => $formId,
                ':name' => $name,
                ':slug' => $slug,
                ':description' => $description !== '' ? $description : null,
                ':status' => $status,
                ':updated_by' => $actorUserId > 0 ? $actorUserId : null,
            ]);

            formularios_update_form_meta($this->pdo, $formId, [
                'owner_user_id' => (int) ($payload['owner_user_id'] ?? ($current['owner_user_id'] ?? 0)),
                'status' => $status,
                'updated_by' => $actorUserId,
            ]);

            $versionId = formularios_create_version($this->pdo, $formId, $schema, $publish, $actorUserId);
            if ($publish) {
                formularios_sync_default_public_link($this->pdo, $formId, $versionId, $actorUserId);
            }

            $data = $this->getForm($formId);
            formularios_fire_webhook_event('form.updated', [
                'form' => formularios_webhook_form_payload($this->pdo, $formId),
                'actor_user_id' => $actorUserId,
            ]);

            return ['ok' => true, 'status' => 200, 'data' => $data];
        } catch (Throwable $e) {
            error_log('FormsDomainService/updateForm: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo actualizar el formulario.'];
        }
    }

    public function deleteForm(int $formId, int $actorUserId): array
    {
        $current = $this->getForm($formId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Formulario no encontrado.'];
        }

        try {
            $stmt = $this->pdo->prepare('
                UPDATE mod_forms
                SET deleted_at = CURRENT_TIMESTAMP,
                    status = :status,
                    updated_by = :updated_by,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $stmt->execute([
                ':id' => $formId,
                ':status' => 'archived',
                ':updated_by' => $actorUserId > 0 ? $actorUserId : null,
            ]);

            formularios_fire_webhook_event('form.deleted', [
                'form' => $current,
                'actor_user_id' => $actorUserId,
            ]);

            return ['ok' => true, 'status' => 200, 'data' => ['id' => $formId, 'deleted' => true]];
        } catch (Throwable $e) {
            error_log('FormsDomainService/deleteForm: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo eliminar el formulario.'];
        }
    }

    public function duplicateForm(int $formId, array $payload, int $actorUserId): array
    {
        $current = $this->getForm($formId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Formulario no encontrado.'];
        }

        $schema = is_array($current['latest_version']['schema'] ?? null) ? $current['latest_version']['schema'] : formularios_default_contact_template_schema();
        $createPayload = [
            'name' => trim((string) ($payload['name'] ?? (($current['name'] ?? 'Formulario') . ' copia'))),
            'description' => (string) ($payload['description'] ?? ($current['description'] ?? '')),
            'owner_user_id' => (int) ($payload['owner_user_id'] ?? ($current['owner_user_id'] ?? 0)),
            'status' => (string) ($payload['status'] ?? 'draft'),
            'schema' => $schema,
            'publish' => $this->toBool($payload['publish'] ?? false),
        ];

        return $this->createForm($createPayload, $actorUserId);
    }

    public function publishForm(int $formId, array $payload, int $actorUserId): array
    {
        $current = $this->getForm($formId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Formulario no encontrado.'];
        }

        $schema = $this->resolveSchemaPayload($payload, is_array($current['latest_version']['schema'] ?? null) ? $current['latest_version']['schema'] : formularios_default_contact_template_schema());

        try {
            $versionId = formularios_create_version($this->pdo, $formId, $schema, true, $actorUserId);
            formularios_update_form_meta($this->pdo, $formId, [
                'status' => 'published',
                'owner_user_id' => (int) ($payload['owner_user_id'] ?? ($current['owner_user_id'] ?? 0)),
                'updated_by' => $actorUserId,
            ]);
            formularios_sync_default_public_link($this->pdo, $formId, $versionId, $actorUserId);
            $data = $this->getForm($formId);
            formularios_fire_webhook_event('form.published', [
                'form' => formularios_webhook_form_payload($this->pdo, $formId),
                'actor_user_id' => $actorUserId,
            ]);
            return ['ok' => true, 'status' => 200, 'data' => $data];
        } catch (Throwable $e) {
            error_log('FormsDomainService/publishForm: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo publicar el formulario.'];
        }
    }

    public function createPublicLink(int $formId, array $payload, int $actorUserId): array
    {
        $form = $this->getForm($formId);
        if (!$form) {
            return ['ok' => false, 'status' => 404, 'error' => 'Formulario no encontrado.'];
        }

        $publishedVersion = formularios_get_latest_published_version($this->pdo, $formId);
        if (!$publishedVersion) {
            $published = $this->publishForm($formId, [], $actorUserId);
            if (!($published['ok'] ?? false)) {
                return $published;
            }
            $publishedVersion = formularios_get_latest_published_version($this->pdo, $formId);
        }
        if (!$publishedVersion) {
            return ['ok' => false, 'status' => 422, 'error' => 'El formulario no tiene una versión publicable.'];
        }

        try {
            $link = formularios_create_public_link($this->pdo, $formId, (int) $publishedVersion['id'], [
                'source_label' => trim((string) ($payload['source_label'] ?? 'API')),
                'expires_at' => trim((string) ($payload['expires_at'] ?? '')) ?: null,
                'created_by' => $actorUserId > 0 ? $actorUserId : null,
            ]);
            return ['ok' => true, 'status' => 201, 'data' => $this->normalizePublicLinkRow($link)];
        } catch (Throwable $e) {
            error_log('FormsDomainService/createPublicLink: ' . $e->getMessage());
            return ['ok' => false, 'status' => 500, 'error' => 'No se pudo crear el enlace público.'];
        }
    }

    public function listSubmissions(array $filters = []): array
    {
        $rows = array_map(fn(array $row): array => $this->normalizeSubmissionListRow($row), formularios_get_submissions($this->pdo, $filters));
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')), 'UTF-8');
        $relationStatus = strtolower(trim((string) ($filters['relation_status'] ?? '')));

        $rows = array_values(array_filter($rows, static function (array $row) use ($search, $relationStatus): bool {
            if ($relationStatus !== '' && strtolower((string) ($row['relation_status'] ?? '')) !== $relationStatus) {
                return false;
            }
            if ($search === '') {
                return true;
            }
            $haystack = mb_strtolower(trim((string) (($row['form_name'] ?? '') . ' ' . ($row['submitter_name'] ?? '') . ' ' . ($row['submitter_email'] ?? ''))), 'UTF-8');
            return str_contains($haystack, $search);
        }));

        return $this->paginateRows($rows, (int) ($filters['page'] ?? 1), (int) ($filters['limit'] ?? 25));
    }

    public function getSubmission(int $submissionId): ?array
    {
        $submission = formularios_find_submission($this->pdo, $submissionId);
        return $submission ? $this->normalizeSubmissionDetail($submission) : null;
    }

    public function updateSubmission(int $submissionId, array $payload, int $actorUserId): array
    {
        $current = $this->getSubmission($submissionId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Envío no encontrado.'];
        }

        $ok = formularios_update_submission_meta($this->pdo, $submissionId, [
            'status' => (string) ($payload['status'] ?? ''),
            'assigned_user_id' => (int) ($payload['assigned_user_id'] ?? ($current['assigned_user_id'] ?? 0)),
        ]);
        if (!$ok) {
            return ['ok' => false, 'status' => 422, 'error' => 'No se pudo actualizar el envío.'];
        }

        if (!empty($payload['entity_type']) && !empty($payload['entity_id'])) {
            $linked = formularios_link_submission_entity(
                $this->pdo,
                $submissionId,
                (string) $payload['entity_type'],
                (int) $payload['entity_id'],
                $actorUserId
            );
            if (!$linked) {
                return ['ok' => false, 'status' => 422, 'error' => 'No se pudo vincular el envío a la entidad indicada.'];
            }
        }

        return ['ok' => true, 'status' => 200, 'data' => $this->getSubmission($submissionId)];
    }

    public function linkSubmissionEntity(int $submissionId, string $entityType, int $entityId, int $actorUserId): array
    {
        $current = $this->getSubmission($submissionId);
        if (!$current) {
            return ['ok' => false, 'status' => 404, 'error' => 'Envío no encontrado.'];
        }

        $ok = formularios_link_submission_entity($this->pdo, $submissionId, $entityType, $entityId, $actorUserId);
        if (!$ok) {
            return ['ok' => false, 'status' => 422, 'error' => 'No se pudo vincular el envío.'];
        }

        return ['ok' => true, 'status' => 200, 'data' => $this->getSubmission($submissionId)];
    }

    private function resolveSchemaPayload(array $payload, ?array $fallback): array
    {
        $schema = null;

        if (isset($payload['schema']) && is_array($payload['schema'])) {
            $schema = formularios_normalize_schema((array) $payload['schema']);
        } elseif (isset($payload['schema_json'])) {
            $decoded = formularios_decode_schema(trim((string) $payload['schema_json']));
            if (is_array($decoded)) {
                $schema = $decoded;
            }
        }

        if (($schema === null || $schema === []) && trim((string) ($payload['template_slug'] ?? '')) !== '') {
            $template = formularios_find_template_by_slug($this->pdo, trim((string) $payload['template_slug']));
            if ($template) {
                $schema = formularios_decode_schema((string) ($template['schema_json'] ?? '[]'));
            }
        }

        if (!is_array($schema) || $schema === []) {
            $schema = is_array($fallback) && $fallback !== [] ? $fallback : formularios_default_contact_template_schema();
        }

        return formularios_normalize_schema($schema);
    }

    private function normalizeFormStatus(string $status): string
    {
        $status = strtolower(trim($status));
        return array_key_exists($status, formularios_form_status_options()) ? $status : 'draft';
    }

    private function normalizeFormListRow(array $row): array
    {
        $formId = (int) ($row['id'] ?? 0);
        $latestVersion = formularios_get_latest_version($this->pdo, $formId);
        $latestPublishedVersion = formularios_get_latest_published_version($this->pdo, $formId);
        return [
            'id' => $formId,
            'name' => (string) ($row['name'] ?? ''),
            'slug' => (string) ($row['slug'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'status' => (string) ($row['status'] ?? 'draft'),
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'owner_name' => (string) ($row['owner_name'] ?? ''),
            'submissions_count' => (int) ($row['submissions_count'] ?? 0),
            'last_submission_at' => (string) ($row['last_submission_at'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'latest_version_id' => (int) ($latestVersion['id'] ?? 0),
            'latest_published_version_id' => (int) ($latestPublishedVersion['id'] ?? 0),
        ];
    }

    private function normalizeVersionRow(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'form_id' => (int) ($row['form_id'] ?? 0),
            'version_number' => (int) ($row['version_number'] ?? 0),
            'schema' => formularios_decode_schema((string) ($row['schema_json'] ?? '[]')) ?? [],
            'is_published' => !empty($row['is_published']),
            'published_at' => (string) ($row['published_at'] ?? ''),
            'created_by' => (int) ($row['created_by'] ?? 0),
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    private function normalizePublicLinkRow(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'form_id' => (int) ($row['form_id'] ?? 0),
            'form_version_id' => (int) ($row['form_version_id'] ?? 0),
            'token' => (string) ($row['token'] ?? ''),
            'public_url' => formularios_public_url((string) ($row['token'] ?? '')),
            'status' => (string) ($row['status'] ?? 'active'),
            'source_label' => (string) ($row['source_label'] ?? ''),
            'expires_at' => (string) ($row['expires_at'] ?? ''),
            'max_submissions' => (int) ($row['max_submissions'] ?? 0),
            'submission_count' => (int) ($row['submission_count'] ?? 0),
            'created_by' => (int) ($row['created_by'] ?? 0),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    private function normalizeSubmissionListRow(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'form_id' => (int) ($row['form_id'] ?? 0),
            'form_name' => (string) ($row['form_name'] ?? ''),
            'form_version_id' => (int) ($row['form_version_id'] ?? 0),
            'public_link_id' => (int) ($row['public_link_id'] ?? 0),
            'submitter_name' => (string) ($row['submitter_name'] ?? ''),
            'submitter_email' => (string) ($row['submitter_email'] ?? ''),
            'submitter_phone' => (string) ($row['submitter_phone'] ?? ''),
            'client_id' => (int) ($row['client_id'] ?? 0),
            'client_name' => (string) ($row['client_name'] ?? ''),
            'prospect_id' => (int) ($row['prospect_id'] ?? 0),
            'prospect_name' => (string) ($row['prospect_name'] ?? ''),
            'assigned_user_id' => (int) ($row['assigned_user_id'] ?? 0),
            'assigned_user_name' => (string) ($row['assigned_user_name'] ?? ''),
            'status' => (string) ($row['status'] ?? 'received'),
            'relation_status' => (string) ($row['relation_status'] ?? 'unmatched'),
            'source_label' => (string) ($row['source_label'] ?? ''),
            'submitted_at' => (string) ($row['submitted_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    private function normalizeSubmissionDetail(array $row): array
    {
        $schema = json_decode((string) ($row['schema_snapshot_json'] ?? '[]'), true);
        if (!is_array($schema)) {
            $schema = [];
        }
        $answers = json_decode((string) ($row['answers_json'] ?? '{}'), true);
        if (!is_array($answers)) {
            $answers = [];
        }
        $summary = json_decode((string) ($row['summary_json'] ?? '{}'), true);
        if (!is_array($summary)) {
            $summary = [];
        }

        $answerItems = [];
        foreach ($schema as $field) {
            if (!is_array($field)) {
                continue;
            }
            $fieldName = (string) ($field['name'] ?? '');
            $answerItems[] = [
                'id' => (string) ($field['id'] ?? ''),
                'type' => (string) ($field['type'] ?? 'text'),
                'label' => (string) ($field['label'] ?? ''),
                'name' => $fieldName,
                'required' => !empty($field['required']),
                'value' => $fieldName !== '' ? ($answers[$fieldName] ?? null) : null,
            ];
        }

        return array_merge($this->normalizeSubmissionListRow($row), [
            'schema_snapshot' => $schema,
            'answers' => $answers,
            'summary' => $summary,
            'answer_items' => $answerItems,
            'referrer_url' => (string) ($row['referrer_url'] ?? ''),
            'landing_url' => (string) ($row['landing_url'] ?? ''),
            'user_agent' => (string) ($row['user_agent'] ?? ''),
            'ip_hash' => (string) ($row['ip_hash'] ?? ''),
        ]);
    }

    private function paginateRows(array $rows, int $page, int $limit): array
    {
        $page = max(1, $page);
        $limit = max(1, min(200, $limit));
        $total = count($rows);
        $pages = max(1, (int) ceil($total / $limit));
        if ($page > $pages) {
            $page = $pages;
        }

        return [
            'items' => array_values(array_slice($rows, ($page - 1) * $limit, $limit)),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'limit' => $limit,
        ];
    }

    private function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on', 'si'], true);
    }
}
