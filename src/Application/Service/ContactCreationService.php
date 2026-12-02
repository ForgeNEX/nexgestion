<?php
declare(strict_types=1);

namespace App\Application\Service;

use App\CRM\IdentityProfile;
use App\Modulos\GestorModulos;
use App\Triggers\TriggerEngine;
use PDO;
use Throwable;

require_once __DIR__ . '/../../CRM/IdentityProfile.php';

final class ContactCreationService
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @param array<string,mixed> $payload */
    public function createClient(array $payload): array
    {
        return $this->create(
            table: 'clients',
            resource: 'cliente',
            partyTypeField: 'client_type',
            fields: ['name', 'client_type', 'lifecycle_stage', 'email', 'phone', 'address', 'zip_code', 'city', 'province', 'dni', 'document_type', 'nationality', 'lead_source', 'lead_notes'],
            defaults: ['client_type' => 'persona', 'lifecycle_stage' => 'cliente'],
            payload: $payload,
        );
    }

    /** @param array<string,mixed> $payload */
    public function createProspect(array $payload): array
    {
        return $this->create(
            table: 'prospects',
            resource: 'prospecto',
            partyTypeField: 'prospect_type',
            fields: ['name', 'prospect_type', 'status', 'source', 'email', 'phone', 'address', 'zip_code', 'city', 'province', 'dni', 'document_type', 'nationality', 'notes'],
            defaults: ['prospect_type' => 'persona', 'status' => 'nuevo'],
            payload: $payload,
        );
    }

    /**
     * @param list<string> $fields
     * @param array<string,string> $defaults
     * @param array<string,mixed> $payload
     * @return array{ok:bool,status:int,data?:array<string,mixed>,message?:string,error?:string}
     */
    private function create(string $table, string $resource, string $partyTypeField, array $fields, array $defaults, array $payload): array
    {
        $data = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $payload)) {
                $value = $payload[$field];
                $data[$field] = $value !== '' ? $value : null;
            }
        }
        $data['name'] = trim((string) ($payload['name'] ?? ''));
        foreach ($defaults as $field => $value) {
            $data[$field] = $data[$field] ?? $value;
        }
        $identityError = $this->normalizeAndValidateIdentity($data, $partyTypeField, $resource);
        if ($identityError !== null) {
            return $this->error($identityError, 422);
        }
        $data = $this->normalizePayload($table, $data);

        if (($data['email'] ?? null) !== null && !filter_var((string) $data['email'], FILTER_VALIDATE_EMAIL)) {
            return $this->error('El campo email no es válido.', 422);
        }
        if (($data['email'] ?? null) !== null && $this->existsByField($table, 'email', (string) $data['email'])) {
            return $this->error('Ya existe un ' . $resource . ' con ese correo.', 409);
        }
        if (($data['dni'] ?? null) !== null && $this->existsByField($table, 'dni', (string) $data['dni'])) {
            return $this->error('Ya existe un ' . $resource . ' con ese DNI/NIE.', 409);
        }
        if ($data === [] || !isset($data['name'])) {
            return $this->error('La tabla ' . $table . ' no admite los campos mínimos esperados para crear ' . $table . '.', 500);
        }

        try {
            $columns = implode(', ', array_keys($data));
            $places = implode(', ', array_map(static fn(string $field): string => ':' . $field, array_keys($data)));
            $this->pdo->prepare("INSERT INTO {$table} ({$columns}) VALUES ({$places})")->execute($data);
            $id = (int) $this->pdo->lastInsertId();
        } catch (Throwable $error) {
            return $this->mapCreateException($error, $resource);
        }

        $row = $this->fetchRow($table, $id);
        $this->dispatchCreated($table, $row);
        return ['ok' => true, 'status' => 201, 'data' => $row, 'message' => ucfirst($resource) . ' creado'];
    }

    /** @param array<string,mixed> $data */
    private function normalizeAndValidateIdentity(array &$data, string $partyTypeField, string $resource): ?string
    {
        $partyType = strtolower(trim((string) ($data[$partyTypeField] ?? 'persona')));
        if (!in_array($partyType, ['persona', 'autonomo', 'empresa'], true)) {
            return 'El tipo de ' . $resource . ' no es válido.';
        }
        $data[$partyTypeField] = $partyType;

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            return $partyType === 'empresa'
                ? 'La razón social es obligatoria para una empresa.'
                : 'El nombre es obligatorio.';
        }
        $data['name'] = $name;
        $data['email'] = ($email = trim((string) ($data['email'] ?? ''))) !== '' ? strtolower($email) : null;
        $data['dni'] = ($document = trim((string) ($data['dni'] ?? ''))) !== '' ? strtoupper($document) : null;
        $documentType = IdentityProfile::normalizeDocumentType((string) ($data['document_type'] ?? ''));
        $data['document_type'] = $documentType !== '' ? $documentType : null;
        $data['nationality'] = ($nationality = trim((string) ($data['nationality'] ?? ''))) !== '' ? $nationality : null;

        if (!IdentityProfile::isAllowed($partyType, $documentType)) {
            return 'El tipo de documento no corresponde al tipo de ' . $resource . ' seleccionado.';
        }
        if ($partyType === 'empresa' && $documentType !== 'cif') {
            return 'Una empresa debe identificarse con CIF.';
        }
        if ($partyType === 'empresa' && $data['dni'] === null) {
            return 'El CIF es obligatorio para una empresa.';
        }
        if ($data['dni'] !== null && $documentType === '') {
            return 'Selecciona el tipo de documento.';
        }
        if (IdentityProfile::requiresNationality($documentType)) {
            if ($data['nationality'] === null) {
                return 'La nacionalidad es obligatoria cuando el documento es NIE.';
            }
        } else {
            $data['nationality'] = null;
        }

        return null;
    }

    /** @param array<string,mixed> $row */
    private function dispatchCreated(string $table, array $row): void
    {
        $event = $table === 'clients' ? 'client.created' : 'prospect.created';
        if ($table === 'clients' && class_exists(GestorModulos::class) && class_exists(TriggerEngine::class)) {
            try {
                $hooks = new GestorModulos($this->pdo, dirname(__DIR__, 3));
                TriggerEngine::registerHooks($hooks, $this->pdo);
                $hooks->do_hook('after_client_create', $row);
            } catch (Throwable $error) {
                error_log('client after_client_create hook error: ' . $error->getMessage());
            }
        }
        try {
            if (function_exists('app_webhook')) {
                app_webhook()->fire($event, $row);
            }
        } catch (Throwable $error) {
            error_log($event . ' webhook error: ' . $error->getMessage());
        }
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private function normalizePayload(string $table, array $data): array
    {
        $columns = $this->tableColumns($table);
        if ($columns === []) {
            return $data;
        }
        $normalized = [];
        foreach ($data as $field => $value) {
            if (isset($columns[$field])) {
                $normalized[$field] = $value;
            }
        }
        foreach (['created_at', 'updated_at'] as $field) {
            if (isset($columns[$field]) && !array_key_exists($field, $normalized)) {
                $normalized[$field] = date('Y-m-d H:i:s');
            }
        }
        return $normalized;
    }

    /** @return array<string,bool> */
    private function tableColumns(string $table): array
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }
        $columns = [];
        try {
            if ((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $statement = $this->pdo->query("PRAGMA table_info({$table})");
                foreach ($statement?->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $name = (string) ($row['name'] ?? '');
                    if ($name !== '') $columns[$name] = true;
                }
            } else {
                $statement = $this->pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table');
                $statement->execute([':table' => $table]);
                foreach ($statement->fetchAll(PDO::FETCH_COLUMN) ?: [] as $name) {
                    if ((string) $name !== '') $columns[(string) $name] = true;
                }
            }
        } catch (Throwable $error) {
            error_log('contact create tableColumns error: ' . $error->getMessage());
        }
        return $cache[$table] = $columns;
    }

    private function existsByField(string $table, string $field, string $value): bool
    {
        if (trim($value) === '' || !isset($this->tableColumns($table)[$field])) {
            return false;
        }
        $statement = $this->pdo->prepare("SELECT id FROM {$table} WHERE LOWER({$field}) = LOWER(:value) LIMIT 1");
        $statement->execute([':value' => trim($value)]);
        return (bool) $statement->fetchColumn();
    }

    /** @return array<string,mixed> */
    private function fetchRow(string $table, int $id): array
    {
        $statement = $this->pdo->prepare("SELECT * FROM {$table} WHERE id = :id LIMIT 1");
        $statement->execute([':id' => $id]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** @return array{ok:false,status:int,error:string} */
    private function error(string $message, int $status): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $message];
    }

    /** @return array{ok:false,status:int,error:string} */
    private function mapCreateException(Throwable $error, string $resource): array
    {
        $message = strtolower($error->getMessage());
        error_log($resource . ' create error: ' . $error->getMessage());
        if (str_contains($message, 'duplicate') || str_contains($message, 'unique')) {
            return $this->error('Ya existe un registro con uno de los identificadores únicos enviados.', 409);
        }
        if (str_contains($message, 'unknown column') || str_contains($message, 'has no column named')) {
            return $this->error('La instalación no tiene todavía todas las columnas esperadas para esta operación.', 500);
        }
        if (str_contains($message, 'cannot be null') || str_contains($message, 'not null')) {
            return $this->error('Faltan campos requeridos por la base de datos para crear el registro.', 422);
        }
        return $this->error('No se pudo crear el ' . $resource . '.', 500);
    }
}
