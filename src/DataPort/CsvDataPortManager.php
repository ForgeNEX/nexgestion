<?php
declare(strict_types=1);

namespace App\DataPort;

use PDO;
use RuntimeException;
use Throwable;

final class CsvDataPortManager
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{filename:string,headers:array<int,string>,rows:array<int,array<int,string>>}
     */
    public function export(string $entity, array $filters = []): array
    {
        return match (strtolower(trim($entity))) {
            'clients' => $this->exportClients($filters),
            'prospects' => $this->exportProspects($filters),
            'tasks' => $this->exportTasks($filters),
            'notes_manual' => $this->exportManualNotes($filters),
            default => throw new RuntimeException('Entidad no soportada para exportación.'),
        };
    }

    /**
     * @param array<string, mixed> $upload
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function import(string $entity, array $upload, array $options = []): array
    {
        return match (strtolower(trim($entity))) {
            'clients' => $this->importClients($upload, $options),
            'prospects' => $this->importProspects($upload, $options),
            'tasks' => $this->importTasks($upload, $options),
            'notes_manual' => $this->importManualNotes($upload, $options),
            default => throw new RuntimeException('Entidad no soportada para importación.'),
        };
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{filename:string,headers:array<int,string>,rows:array<int,array<int,string>>}
     */
    private function exportClients(array $filters): array
    {
        $headers = ['id', 'name', 'client_type', 'lifecycle_stage', 'dni', 'address', 'zip_code', 'city', 'province', 'country', 'phone', 'email', 'lead_status', 'lead_source', 'lead_notes', 'created_at'];
        $sql = "SELECT id, name, client_type, lifecycle_stage, dni, address, zip_code, city, province, country, phone, email, lead_status, lead_source, lead_notes, created_at FROM clients WHERE 1=1";
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $sql .= " AND (name LIKE :search OR email LIKE :search OR phone LIKE :search OR city LIKE :search OR province LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }
        $clientType = strtolower(trim((string) ($filters['client_type'] ?? 'all')));
        if (in_array($clientType, ['empresa', 'persona'], true)) {
            $sql .= " AND client_type = :client_type";
            $params[':client_type'] = $clientType;
        }
        $sql .= " ORDER BY id DESC";
        return $this->buildExportRows($sql, $params, $headers, 'clientes_' . date('Ymd_His') . '.csv');
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{filename:string,headers:array<int,string>,rows:array<int,array<int,string>>}
     */
    private function exportProspects(array $filters): array
    {
        $headers = ['id', 'name', 'prospect_type', 'status', 'source', 'dni', 'email', 'phone', 'address', 'zip_code', 'city', 'province', 'notes', 'converted_client_id', 'converted_at', 'created_at'];
        $sql = "SELECT id, name, prospect_type, status, source, dni, email, phone, address, zip_code, city, province, notes, converted_client_id, converted_at, created_at FROM prospects WHERE 1=1";
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $sql .= " AND (name LIKE :search OR email LIKE :search OR phone LIKE :search OR city LIKE :search OR province LIKE :search OR dni LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }
        $prospectType = strtolower(trim((string) ($filters['prospect_type'] ?? '')));
        if (in_array($prospectType, ['persona', 'empresa'], true)) {
            $sql .= " AND prospect_type = :prospect_type";
            $params[':prospect_type'] = $prospectType;
        }
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if (in_array($status, ['nuevo', 'contactado', 'calificado', 'descartado', 'convertido'], true)) {
            $sql .= " AND status = :status";
            $params[':status'] = $status;
        }
        $sql .= " ORDER BY id DESC";
        return $this->buildExportRows($sql, $params, $headers, 'prospectos_' . date('Ymd_His') . '.csv');
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{filename:string,headers:array<int,string>,rows:array<int,array<int,string>>}
     */
    private function exportTasks(array $filters): array
    {
        $headers = ['id', 'title', 'description', 'status', 'priority', 'start_at', 'due_at', 'prospect_id', 'client_id', 'category_id', 'step_id', 'created_at'];
        $sql = "SELECT id, title, description, status, priority, start_at, due_at, prospect_id, client_id, category_id, step_id, created_at FROM tasks WHERE 1=1";
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $sql .= " AND (title LIKE :search OR COALESCE(description, '') LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status !== '') {
            $sql .= " AND status = :status";
            $params[':status'] = $status;
        }
        $sql .= " ORDER BY id DESC";
        return $this->buildExportRows($sql, $params, $headers, 'tareas_' . date('Ymd_His') . '.csv');
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{filename:string,headers:array<int,string>,rows:array<int,array<int,string>>}
     */
    private function exportManualNotes(array $filters): array
    {
        $headers = ['id', 'title', 'content', 'category', 'client_id', 'prospect_id', 'task_id', 'created_by_user_id', 'created_at', 'updated_at'];
        $sql = "SELECT id, title, content, category, client_id, prospect_id, task_id, created_by_user_id, created_at, updated_at
                FROM core_notes
                WHERE source_type = 'manual'";
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $sql .= " AND (title LIKE :search OR COALESCE(content, '') LIKE :search OR COALESCE(category, '') LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }
        $sql .= " ORDER BY id DESC";
        return $this->buildExportRows($sql, $params, $headers, 'notas_manuales_' . date('Ymd_His') . '.csv');
    }

    /**
     * @param array<string, mixed> $upload
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function importClients(array $upload, array $options): array
    {
        $dryRun = ((int) ($options['dry_run'] ?? 0)) === 1;
        $truncate = ((int) ($options['truncate_existing'] ?? 0)) === 1;
        $result = $this->baseImportResult($dryRun);

        $csv = $this->openCsvUpload($upload, $result);
        if ($csv === null) {
            return $result;
        }
        [$fh, $indexByField] = $csv;
        $processed = 0;

        $insertStmt = $this->pdo->prepare("INSERT INTO clients (name, client_type, lifecycle_stage, dni, address, zip_code, city, province, country, phone, email, lead_status, lead_source, lead_notes) VALUES (:name,:client_type,:lifecycle_stage,:dni,:address,:zip_code,:city,:province,:country,:phone,:email,:lead_status,:lead_source,:lead_notes)");
        $updateStmt = $this->pdo->prepare("UPDATE clients SET name=:name, client_type=:client_type, lifecycle_stage=:lifecycle_stage, dni=:dni, address=:address, zip_code=:zip_code, city=:city, province=:province, country=:country, phone=:phone, email=:email, lead_status=:lead_status, lead_source=:lead_source, lead_notes=:lead_notes WHERE id=:id");
        $findByDniStmt = $this->pdo->prepare("SELECT id FROM clients WHERE dni = :dni LIMIT 1");
        $findByEmailStmt = $this->pdo->prepare("SELECT id FROM clients WHERE email = :email LIMIT 1");

        try {
            $this->pdo->beginTransaction();
            if ($truncate) {
                $this->pdo->exec('DELETE FROM client_representatives');
                $this->pdo->exec('DELETE FROM clients');
            }

            while (($row = fgetcsv($fh, 0, $this->detectDelimiterFromIndexes($indexByField))) !== false) {
                $processed++;
                $payload = $this->buildClientPayloadFromRow($row, $indexByField);
                if ($payload['name'] === '') {
                    $result['skipped']++;
                    continue;
                }
                $existingId = null;
                if ($payload['dni'] !== null) {
                    $findByDniStmt->execute([':dni' => $payload['dni']]);
                    $existingId = $findByDniStmt->fetchColumn();
                }
                if (!$existingId && $payload['email'] !== null) {
                    $findByEmailStmt->execute([':email' => $payload['email']]);
                    $existingId = $findByEmailStmt->fetchColumn();
                }
                if ($existingId) {
                    $updateStmt->execute(array_merge([':id' => (int) $existingId], $this->prefixParams($payload)));
                    $result['updated']++;
                } else {
                    $insertStmt->execute($this->prefixParams($payload));
                    $result['success']++;
                }
            }
            $dryRun ? $this->pdo->rollBack() : $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $result['errors'][] = 'Error durante importación: ' . $e->getMessage();
        } finally {
            fclose($fh);
        }

        $this->finalizeImportResult($result, (string) ($upload['name'] ?? 'import.csv'), $processed);
        return $result;
    }

    /**
     * @param array<string, mixed> $upload
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function importProspects(array $upload, array $options): array
    {
        $dryRun = ((int) ($options['dry_run'] ?? 0)) === 1;
        $truncate = ((int) ($options['truncate_existing'] ?? 0)) === 1;
        $result = $this->baseImportResult($dryRun);

        $csv = $this->openCsvUpload($upload, $result, 'prospects');
        if ($csv === null) {
            return $result;
        }
        [$fh, $indexByField] = $csv;
        $processed = 0;

        $insertStmt = $this->pdo->prepare("INSERT INTO prospects (name, prospect_type, dni, email, phone, address, zip_code, city, province, source, status, notes) VALUES (:name,:prospect_type,:dni,:email,:phone,:address,:zip_code,:city,:province,:source,:status,:notes)");
        $updateStmt = $this->pdo->prepare("UPDATE prospects SET name=:name, prospect_type=:prospect_type, dni=:dni, email=:email, phone=:phone, address=:address, zip_code=:zip_code, city=:city, province=:province, source=:source, status=:status, notes=:notes WHERE id=:id");
        $findByDniStmt = $this->pdo->prepare("SELECT id FROM prospects WHERE dni = :dni LIMIT 1");
        $findByEmailStmt = $this->pdo->prepare("SELECT id FROM prospects WHERE email = :email LIMIT 1");

        try {
            $this->pdo->beginTransaction();
            if ($truncate) {
                $this->pdo->exec('DELETE FROM prospect_company_client_links');
                $this->pdo->exec('DELETE FROM prospect_company_prospect_links');
                $this->pdo->exec('DELETE FROM prospect_label_assignments');
                $this->pdo->exec('DELETE FROM prospects');
            }
            while (($row = fgetcsv($fh, 0, $this->detectDelimiterFromIndexes($indexByField))) !== false) {
                $processed++;
                $payload = $this->buildProspectPayloadFromRow($row, $indexByField);
                if ($payload['name'] === '') {
                    $result['skipped']++;
                    continue;
                }
                $existingId = null;
                if ($payload['dni'] !== null) {
                    $findByDniStmt->execute([':dni' => $payload['dni']]);
                    $existingId = $findByDniStmt->fetchColumn();
                }
                if (!$existingId && $payload['email'] !== null) {
                    $findByEmailStmt->execute([':email' => $payload['email']]);
                    $existingId = $findByEmailStmt->fetchColumn();
                }
                if ($existingId) {
                    $updateStmt->execute(array_merge([':id' => (int) $existingId], $this->prefixParams($payload)));
                    $result['updated']++;
                } else {
                    $insertStmt->execute($this->prefixParams($payload));
                    $result['success']++;
                }
            }
            $dryRun ? $this->pdo->rollBack() : $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $result['errors'][] = 'Error durante importación: ' . $e->getMessage();
        } finally {
            fclose($fh);
        }

        $this->finalizeImportResult($result, (string) ($upload['name'] ?? 'import.csv'), $processed);
        return $result;
    }

    /**
     * @param array<string, mixed> $upload
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function importTasks(array $upload, array $options): array
    {
        $dryRun = ((int) ($options['dry_run'] ?? 0)) === 1;
        $truncate = ((int) ($options['truncate_existing'] ?? 0)) === 1;
        $result = $this->baseImportResult($dryRun);

        $csv = $this->openCsvUpload($upload, $result, 'tasks');
        if ($csv === null) {
            return $result;
        }
        [$fh, $indexByField] = $csv;
        $processed = 0;

        $insertStmt = $this->pdo->prepare("INSERT INTO tasks (title, description, status, priority, start_at, due_at, prospect_id, client_id, category_id, step_id) VALUES (:title,:description,:status,:priority,:start_at,:due_at,:prospect_id,:client_id,:category_id,:step_id)");
        $updateStmt = $this->pdo->prepare("UPDATE tasks SET title=:title, description=:description, status=:status, priority=:priority, start_at=:start_at, due_at=:due_at, prospect_id=:prospect_id, client_id=:client_id, category_id=:category_id, step_id=:step_id WHERE id=:id");
        $findByIdStmt = $this->pdo->prepare("SELECT id FROM tasks WHERE id = :id LIMIT 1");

        try {
            $this->pdo->beginTransaction();
            if ($truncate) {
                $this->pdo->exec('DELETE FROM task_assignments');
                $this->pdo->exec('DELETE FROM task_label_assignments');
                $this->pdo->exec('DELETE FROM task_messages');
                $this->pdo->exec('DELETE FROM tasks');
            }
            while (($row = fgetcsv($fh, 0, $this->detectDelimiterFromIndexes($indexByField))) !== false) {
                $processed++;
                $payload = $this->buildTaskPayloadFromRow($row, $indexByField);
                if ($payload['title'] === '') {
                    $result['skipped']++;
                    continue;
                }
                $existingId = null;
                if ($payload['id'] !== null) {
                    $findByIdStmt->execute([':id' => $payload['id']]);
                    $existingId = $findByIdStmt->fetchColumn();
                }
                if ($existingId) {
                    $updateStmt->execute(array_merge([':id' => (int) $existingId], $this->prefixParams($payload, ['id'])));
                    $result['updated']++;
                } else {
                    $insertStmt->execute($this->prefixParams($payload, ['id']));
                    $result['success']++;
                }
            }
            $dryRun ? $this->pdo->rollBack() : $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $result['errors'][] = 'Error durante importación: ' . $e->getMessage();
        } finally {
            fclose($fh);
        }

        $this->finalizeImportResult($result, (string) ($upload['name'] ?? 'import.csv'), $processed);
        return $result;
    }

    /**
     * @param array<string, mixed> $upload
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function importManualNotes(array $upload, array $options): array
    {
        $dryRun = ((int) ($options['dry_run'] ?? 0)) === 1;
        $truncate = ((int) ($options['truncate_existing'] ?? 0)) === 1;
        $result = $this->baseImportResult($dryRun);

        $csv = $this->openCsvUpload($upload, $result, 'notes_manual');
        if ($csv === null) {
            return $result;
        }
        [$fh, $indexByField] = $csv;
        $processed = 0;

        $insertStmt = $this->pdo->prepare("INSERT INTO core_notes (title, content, category, source_type, source_module, source_ref, is_editable, client_id, prospect_id, task_id, created_by_user_id) VALUES (:title,:content,:category,'manual','crm_core',NULL,1,:client_id,:prospect_id,:task_id,:created_by_user_id)");
        $updateStmt = $this->pdo->prepare("UPDATE core_notes SET title=:title, content=:content, category=:category, client_id=:client_id, prospect_id=:prospect_id, task_id=:task_id, created_by_user_id=:created_by_user_id, updated_at=CURRENT_TIMESTAMP WHERE id=:id AND source_type='manual'");
        $findByIdStmt = $this->pdo->prepare("SELECT id FROM core_notes WHERE id = :id AND source_type = 'manual' LIMIT 1");

        try {
            $this->pdo->beginTransaction();
            if ($truncate) {
                $this->pdo->exec("DELETE FROM core_notes WHERE source_type = 'manual'");
            }
            while (($row = fgetcsv($fh, 0, $this->detectDelimiterFromIndexes($indexByField))) !== false) {
                $processed++;
                $payload = $this->buildManualNotePayloadFromRow($row, $indexByField);
                if ($payload['title'] === '') {
                    $result['skipped']++;
                    continue;
                }
                $existingId = null;
                if ($payload['id'] !== null) {
                    $findByIdStmt->execute([':id' => $payload['id']]);
                    $existingId = $findByIdStmt->fetchColumn();
                }
                if ($existingId) {
                    $updateStmt->execute(array_merge([':id' => (int) $existingId], $this->prefixParams($payload, ['id'])));
                    $result['updated']++;
                } else {
                    $insertStmt->execute($this->prefixParams($payload, ['id']));
                    $result['success']++;
                }
            }
            $dryRun ? $this->pdo->rollBack() : $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $result['errors'][] = 'Error durante importación: ' . $e->getMessage();
        } finally {
            fclose($fh);
        }

        $this->finalizeImportResult($result, (string) ($upload['name'] ?? 'import.csv'), $processed);
        return $result;
    }

    /**
     * @param array<string, mixed> $result
     * @return array{0:resource,1:array<string,int>}|null
     */
    private function openCsvUpload(array $upload, array &$result, string $entity = 'clients'): ?array
    {
        $tmpName = (string) ($upload['tmp_name'] ?? '');
        $errorCode = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errorCode !== UPLOAD_ERR_OK || $tmpName === '' || !is_file($tmpName)) {
            $result['errors'][] = 'Debes seleccionar un archivo CSV válido.';
            return null;
        }
        $fh = fopen($tmpName, 'rb');
        if ($fh === false) {
            $result['errors'][] = 'No se pudo abrir el archivo subido.';
            return null;
        }
        $firstLine = fgets($fh);
        if (!is_string($firstLine) || trim($firstLine) === '') {
            fclose($fh);
            $result['errors'][] = 'El CSV está vacío.';
            return null;
        }
        rewind($fh);
        $delimiter = $this->detectDelimiter($firstLine);
        $headersRaw = fgetcsv($fh, 0, $delimiter);
        if (!is_array($headersRaw) || count($headersRaw) === 0) {
            fclose($fh);
            $result['errors'][] = 'No se pudo leer la cabecera del CSV.';
            return null;
        }
        if (isset($headersRaw[0])) {
            $headersRaw[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headersRaw[0]) ?? (string) $headersRaw[0];
        }
        $indexes = match ($entity) {
            'prospects' => $this->resolveProspectHeaderIndexes($headersRaw),
            'tasks' => $this->resolveTaskHeaderIndexes($headersRaw),
            'notes_manual' => $this->resolveManualNoteHeaderIndexes($headersRaw),
            default => $this->resolveClientHeaderIndexes($headersRaw),
        };
        $required = match ($entity) {
            'tasks', 'notes_manual' => 'title',
            default => 'name',
        };
        if (!isset($indexes[$required])) {
            fclose($fh);
            $result['errors'][] = "La cabecera debe incluir la columna obligatoria \"{$required}\".";
            return null;
        }
        $indexes['__delimiter'] = ord($delimiter);
        return [$fh, $indexes];
    }

    private function detectDelimiterFromIndexes(array $indexes): string
    {
        $ascii = (int) ($indexes['__delimiter'] ?? ord(';'));
        return chr($ascii);
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<int,string> $exclude
     * @return array<string,mixed>
     */
    private function prefixParams(array $payload, array $exclude = []): array
    {
        $mapped = [];
        foreach ($payload as $k => $v) {
            if (in_array((string) $k, $exclude, true)) {
                continue;
            }
            $mapped[':' . $k] = $v;
        }
        return $mapped;
    }

    /**
     * @param array<string,mixed> $result
     */
    private function finalizeImportResult(array &$result, string $fileName, int $processed): void
    {
        $result['files'][] = [
            'name' => $fileName,
            'processed' => $processed,
            'imported' => $result['success'],
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
        ];
        if (($result['dry_run'] ?? false) === true) {
            $result['message'] = 'Dry-run completado sin persistir cambios.';
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function baseImportResult(bool $dryRun): array
    {
        return [
            'success' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors' => [],
            'files' => [],
            'dry_run' => $dryRun,
        ];
    }

    /**
     * @param array<string,mixed> $params
     * @param array<int,string> $headers
     * @return array{filename:string,headers:array<int,string>,rows:array<int,array<int,string>>}
     */
    private function buildExportRows(string $sql, array $params, array $headers, string $filename): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rowsRaw = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $rows = [];
        foreach ($rowsRaw as $row) {
            $line = [];
            foreach ($headers as $col) {
                $value = $row[$col] ?? '';
                $line[] = $value === null ? '' : (string) $value;
            }
            $rows[] = $line;
        }
        return ['filename' => $filename, 'headers' => $headers, 'rows' => $rows];
    }

    private function detectDelimiter(string $line): string
    {
        $candidates = [',', ';', "\t"];
        $best = ',';
        $maxCount = -1;
        foreach ($candidates as $delimiter) {
            $count = count(str_getcsv($line, $delimiter));
            if ($count > $maxCount) {
                $maxCount = $count;
                $best = $delimiter;
            }
        }
        return $best;
    }

    /**
     * @param array<int, string|null> $headersRaw
     * @return array<string, int>
     */
    private function resolveClientHeaderIndexes(array $headersRaw): array
    {
        return $this->resolveHeaderIndexes($headersRaw, [
            'name' => ['name', 'nombre', 'razon_social'],
            'client_type' => ['client_type', 'tipo_cliente', 'tipo'],
            'lifecycle_stage' => ['lifecycle_stage', 'estado_ciclo', 'fase'],
            'dni' => ['dni', 'nif', 'cif', 'documento'],
            'address' => ['address', 'direccion'],
            'zip_code' => ['zip_code', 'cp', 'codigo_postal'],
            'city' => ['city', 'ciudad', 'poblacion'],
            'province' => ['province', 'provincia'],
            'country' => ['country', 'pais'],
            'phone' => ['phone', 'telefono', 'movil'],
            'email' => ['email', 'correo', 'mail'],
            'lead_status' => ['lead_status', 'estado_lead'],
            'lead_source' => ['lead_source', 'fuente_lead', 'source'],
            'lead_notes' => ['lead_notes', 'notas_lead', 'notas'],
        ]);
    }

    /**
     * @param array<int, string|null> $headersRaw
     * @return array<string, int>
     */
    private function resolveProspectHeaderIndexes(array $headersRaw): array
    {
        return $this->resolveHeaderIndexes($headersRaw, [
            'name' => ['name', 'nombre', 'razon_social'],
            'prospect_type' => ['prospect_type', 'tipo_prospecto', 'tipo'],
            'dni' => ['dni', 'nif', 'cif', 'documento'],
            'email' => ['email', 'correo', 'mail'],
            'phone' => ['phone', 'telefono', 'movil'],
            'address' => ['address', 'direccion'],
            'zip_code' => ['zip_code', 'cp', 'codigo_postal'],
            'city' => ['city', 'ciudad', 'poblacion'],
            'province' => ['province', 'provincia'],
            'source' => ['source', 'fuente', 'origen'],
            'status' => ['status', 'estado'],
            'notes' => ['notes', 'notas'],
        ]);
    }

    /**
     * @param array<int, string|null> $headersRaw
     * @return array<string, int>
     */
    private function resolveTaskHeaderIndexes(array $headersRaw): array
    {
        return $this->resolveHeaderIndexes($headersRaw, [
            'id' => ['id'],
            'title' => ['title', 'titulo'],
            'description' => ['description', 'descripcion'],
            'status' => ['status', 'estado'],
            'priority' => ['priority', 'prioridad'],
            'start_at' => ['start_at', 'inicio'],
            'due_at' => ['due_at', 'limite', 'fecha_limite'],
            'prospect_id' => ['prospect_id'],
            'client_id' => ['client_id'],
            'category_id' => ['category_id'],
            'step_id' => ['step_id'],
        ]);
    }

    /**
     * @param array<int, string|null> $headersRaw
     * @return array<string, int>
     */
    private function resolveManualNoteHeaderIndexes(array $headersRaw): array
    {
        return $this->resolveHeaderIndexes($headersRaw, [
            'id' => ['id'],
            'title' => ['title', 'titulo'],
            'content' => ['content', 'contenido'],
            'category' => ['category', 'categoria'],
            'client_id' => ['client_id'],
            'prospect_id' => ['prospect_id'],
            'task_id' => ['task_id'],
            'created_by_user_id' => ['created_by_user_id', 'user_id', 'autor_id'],
        ]);
    }

    /**
     * @param array<int, string|null> $headersRaw
     * @param array<string, array<int,string>> $aliases
     * @return array<string, int>
     */
    private function resolveHeaderIndexes(array $headersRaw, array $aliases): array
    {
        $indexByNormalized = [];
        foreach ($headersRaw as $idx => $header) {
            $key = $this->normalizeHeader((string) ($header ?? ''));
            if ($key !== '') {
                $indexByNormalized[$key] = (int) $idx;
            }
        }
        $indexes = [];
        foreach ($aliases as $field => $fieldAliases) {
            foreach ($fieldAliases as $alias) {
                $n = $this->normalizeHeader($alias);
                if (isset($indexByNormalized[$n])) {
                    $indexes[$field] = $indexByNormalized[$n];
                    break;
                }
            }
        }
        return $indexes;
    }

    private function normalizeHeader(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = str_replace(['á', 'é', 'í', 'ó', 'ú', 'ñ', ' '], ['a', 'e', 'i', 'o', 'u', 'n', '_'], $value);
        return preg_replace('/[^a-z0-9_]/', '', $value) ?? '';
    }

    /**
     * @param array<int, string|null> $row
     * @param array<string, int> $indexByField
     * @return array<string, mixed>
     */
    private function buildClientPayloadFromRow(array $row, array $indexByField): array
    {
        $read = $this->rowReader($row, $indexByField);
        $email = $this->sanitizeEmail($read('email'));
        $clientType = strtolower($read('client_type'));
        if (!in_array($clientType, ['empresa', 'persona'], true)) {
            $clientType = 'persona';
        }
        $stage = strtolower($read('lifecycle_stage'));
        if ($stage === '') {
            $stage = 'cliente';
        }
        return [
            'name' => $read('name'),
            'client_type' => $clientType,
            'lifecycle_stage' => $stage,
            'dni' => $this->nullable($read('dni')),
            'address' => $this->nullable($read('address')),
            'zip_code' => $this->nullable($read('zip_code')),
            'city' => $this->nullable($read('city')),
            'province' => $this->nullable($read('province')),
            'country' => $this->nullable($read('country')) ?? 'España',
            'phone' => $this->nullable($read('phone')),
            'email' => $this->nullable($email),
            'lead_status' => $this->nullable($read('lead_status')),
            'lead_source' => $this->nullable($read('lead_source')),
            'lead_notes' => $this->nullable($read('lead_notes')),
        ];
    }

    /**
     * @param array<int, string|null> $row
     * @param array<string, int> $indexByField
     * @return array<string, mixed>
     */
    private function buildProspectPayloadFromRow(array $row, array $indexByField): array
    {
        $read = $this->rowReader($row, $indexByField);
        $email = $this->sanitizeEmail($read('email'));
        $type = strtolower($read('prospect_type'));
        if (!in_array($type, ['empresa', 'persona'], true)) {
            $type = 'persona';
        }
        $status = strtolower($read('status'));
        if (!in_array($status, ['nuevo', 'contactado', 'calificado', 'descartado', 'convertido'], true)) {
            $status = 'nuevo';
        }
        return [
            'name' => $read('name'),
            'prospect_type' => $type,
            'dni' => $this->nullable($read('dni')),
            'email' => $this->nullable($email),
            'phone' => $this->nullable($read('phone')),
            'address' => $this->nullable($read('address')),
            'zip_code' => $this->nullable($read('zip_code')),
            'city' => $this->nullable($read('city')),
            'province' => $this->nullable($read('province')),
            'source' => $this->nullable($read('source')),
            'status' => $status,
            'notes' => $this->nullable($read('notes')),
        ];
    }

    /**
     * @param array<int, string|null> $row
     * @param array<string, int> $indexByField
     * @return array<string, mixed>
     */
    private function buildTaskPayloadFromRow(array $row, array $indexByField): array
    {
        $read = $this->rowReader($row, $indexByField);
        $priority = strtolower($read('priority'));
        if (!in_array($priority, ['baja', 'media', 'alta'], true)) {
            $priority = 'media';
        }
        $status = strtolower($read('status'));
        if ($status === '') {
            $status = 'pendiente';
        }

        return [
            'id' => $this->nullableInt($read('id')),
            'title' => $read('title'),
            'description' => $this->nullable($read('description')),
            'status' => $status,
            'priority' => $priority,
            'start_at' => $this->normalizeDateTime($read('start_at')),
            'due_at' => $this->normalizeDateTime($read('due_at')),
            'prospect_id' => $this->nullableInt($read('prospect_id')),
            'client_id' => $this->nullableInt($read('client_id')),
            'category_id' => $this->nullableInt($read('category_id')),
            'step_id' => $this->nullableInt($read('step_id')),
        ];
    }

    /**
     * @param array<int, string|null> $row
     * @param array<string, int> $indexByField
     * @return array<string, mixed>
     */
    private function buildManualNotePayloadFromRow(array $row, array $indexByField): array
    {
        $read = $this->rowReader($row, $indexByField);
        $category = $read('category');
        if ($category === '') {
            $category = 'General';
        }
        return [
            'id' => $this->nullableInt($read('id')),
            'title' => $read('title'),
            'content' => $this->nullable($read('content')) ?? '',
            'category' => $category,
            'client_id' => $this->nullableInt($read('client_id')),
            'prospect_id' => $this->nullableInt($read('prospect_id')),
            'task_id' => $this->nullableInt($read('task_id')),
            'created_by_user_id' => $this->nullableInt($read('created_by_user_id')),
        ];
    }

    /**
     * @param array<int, string|null> $row
     * @param array<string, int> $indexByField
     * @return callable(string):string
     */
    private function rowReader(array $row, array $indexByField): callable
    {
        return static function (string $field) use ($row, $indexByField): string {
            if (!isset($indexByField[$field])) {
                return '';
            }
            return trim((string) ($row[(int) $indexByField[$field]] ?? ''));
        };
    }

    private function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function nullableInt(string $value): ?int
    {
        if ($value === '' || !preg_match('/^\d+$/', $value)) {
            return null;
        }
        return (int) $value;
    }

    private function sanitizeEmail(string $email): string
    {
        if ($email === '') {
            return '';
        }
        $email = filter_var($email, FILTER_SANITIZE_EMAIL) ?: '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return '';
        }
        return $email;
    }

    private function normalizeDateTime(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d H:i:s', $ts);
    }
}

