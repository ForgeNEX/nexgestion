<?php
declare(strict_types=1);

namespace App\Booking;

use PDO;
use Throwable;

final class BookingResourceService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function listGroups(string $profile = 'restaurant', bool $onlyActive = false): array
    {
        if (!$this->resourceSchemaReady()) {
            return $this->ok(['items' => []]);
        }
        $where = 'WHERE profile_code = :profile';
        if ($onlyActive) {
            $where .= ' AND is_active = 1';
        }
        $stmt = $this->pdo->prepare("
            SELECT id, profile_code, name, slug, color, sort_order, is_active, created_at, updated_at
            FROM booking_resource_groups
            {$where}
            ORDER BY sort_order ASC, id ASC
        ");
        $stmt->execute([':profile' => $profile]);

        return $this->ok(['items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []]);
    }

    public function saveGroup(int $id, array $payload): array
    {
        if (!$this->resourceSchemaReady()) {
            return $this->error('La capa de zonas/recursos todavía no está disponible en la base de datos.', 503);
        }
        $profile = strtolower(trim((string) ($payload['profile_code'] ?? 'restaurant'))) ?: 'restaurant';
        $name = trim((string) ($payload['name'] ?? ''));
        $slug = $this->normalizeSlug((string) ($payload['slug'] ?? $name));
        $color = trim((string) ($payload['color'] ?? 'emerald')) ?: 'emerald';
        $sortOrder = (int) ($payload['sort_order'] ?? 100);
        $isActive = filter_var($payload['is_active'] ?? true, FILTER_VALIDATE_BOOL);

        if ($name === '' || $slug === '') {
            return $this->error('Nombre y slug de zona son obligatorios.', 422);
        }

        try {
            if ($id > 0) {
                $stmt = $this->pdo->prepare('
                    UPDATE booking_resource_groups
                    SET profile_code = :profile_code,
                        name = :name,
                        slug = :slug,
                        color = :color,
                        sort_order = :sort_order,
                        is_active = :is_active,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ');
                $stmt->execute([
                    ':id' => $id,
                    ':profile_code' => $profile,
                    ':name' => $name,
                    ':slug' => $slug,
                    ':color' => $color,
                    ':sort_order' => $sortOrder,
                    ':is_active' => $isActive ? 1 : 0,
                ]);
            } else {
                $stmt = $this->pdo->prepare('
                    INSERT INTO booking_resource_groups (profile_code, name, slug, color, sort_order, is_active, created_at, updated_at)
                    VALUES (:profile_code, :name, :slug, :color, :sort_order, :is_active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ');
                $stmt->execute([
                    ':profile_code' => $profile,
                    ':name' => $name,
                    ':slug' => $slug,
                    ':color' => $color,
                    ':sort_order' => $sortOrder,
                    ':is_active' => $isActive ? 1 : 0,
                ]);
                $id = (int) $this->pdo->lastInsertId();
            }
            return $this->ok(['id' => $id], 'Zona guardada');
        } catch (Throwable $e) {
            error_log('booking save group error: ' . $e->getMessage());
            return $this->error('No se pudo guardar la zona.', 500);
        }
    }

    public function deleteGroup(int $id): array
    {
        if (!$this->resourceSchemaReady()) {
            return $this->error('La capa de zonas/recursos todavía no está disponible en la base de datos.', 503);
        }
        if ($id <= 0) {
            return $this->error('Zona no válida.', 422);
        }
        try {
            $check = $this->pdo->prepare('SELECT COUNT(*) FROM booking_resources WHERE group_id = :id');
            $check->execute([':id' => $id]);
            if ((int) ($check->fetchColumn() ?: 0) > 0) {
                return $this->error('No puedes borrar una zona con mesas/recursos asignados.', 422);
            }

            $stmt = $this->pdo->prepare('DELETE FROM booking_resource_groups WHERE id = :id');
            $stmt->execute([':id' => $id]);
            return $this->ok(['id' => $id], 'Zona eliminada');
        } catch (Throwable $e) {
            error_log('booking delete group error: ' . $e->getMessage());
            return $this->error('No se pudo eliminar la zona.', 500);
        }
    }

    public function listResources(string $profile = 'restaurant', bool $onlyActive = false): array
    {
        if (!$this->resourceSchemaReady()) {
            return $this->ok(['items' => []]);
        }
        $where = 'WHERE r.profile_code = :profile';
        if ($onlyActive) {
            $where .= ' AND r.is_active = 1';
        }
        $stmt = $this->pdo->prepare("
            SELECT
                r.id, r.profile_code, r.group_id, r.name, r.slug, r.capacity, r.status, r.color,
                r.sort_order, r.is_active, r.meta_json, r.created_at, r.updated_at,
                g.name AS group_name, g.color AS group_color
            FROM booking_resources r
            LEFT JOIN booking_resource_groups g ON g.id = r.group_id
            {$where}
            ORDER BY COALESCE(g.sort_order, 999999) ASC, g.id ASC, r.sort_order ASC, r.id ASC
        ");
        $stmt->execute([':profile' => $profile]);

        return $this->ok(['items' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []]);
    }

    public function saveResource(int $id, array $payload): array
    {
        if (!$this->resourceSchemaReady()) {
            return $this->error('La capa de zonas/recursos todavía no está disponible en la base de datos.', 503);
        }
        $profile = strtolower(trim((string) ($payload['profile_code'] ?? 'restaurant'))) ?: 'restaurant';
        $groupId = (int) ($payload['group_id'] ?? 0);
        $name = trim((string) ($payload['name'] ?? ''));
        $slug = $this->normalizeSlug((string) ($payload['slug'] ?? $name));
        $capacity = max(1, (int) ($payload['capacity'] ?? 2));
        $status = strtolower(trim((string) ($payload['status'] ?? 'available'))) ?: 'available';
        $color = trim((string) ($payload['color'] ?? 'emerald')) ?: 'emerald';
        $sortOrder = (int) ($payload['sort_order'] ?? 100);
        $isActive = filter_var($payload['is_active'] ?? true, FILTER_VALIDATE_BOOL);

        if ($name === '' || $slug === '') {
            return $this->error('Nombre y slug de mesa/recurso son obligatorios.', 422);
        }

        try {
            if ($id > 0) {
                $stmt = $this->pdo->prepare('
                    UPDATE booking_resources
                    SET profile_code = :profile_code,
                        group_id = :group_id,
                        name = :name,
                        slug = :slug,
                        capacity = :capacity,
                        status = :status,
                        color = :color,
                        sort_order = :sort_order,
                        is_active = :is_active,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ');
                $stmt->execute([
                    ':id' => $id,
                    ':profile_code' => $profile,
                    ':group_id' => $groupId > 0 ? $groupId : null,
                    ':name' => $name,
                    ':slug' => $slug,
                    ':capacity' => $capacity,
                    ':status' => $status,
                    ':color' => $color,
                    ':sort_order' => $sortOrder,
                    ':is_active' => $isActive ? 1 : 0,
                ]);
            } else {
                $stmt = $this->pdo->prepare('
                    INSERT INTO booking_resources (
                        profile_code, group_id, name, slug, capacity, status, color, sort_order, is_active, created_at, updated_at
                    ) VALUES (
                        :profile_code, :group_id, :name, :slug, :capacity, :status, :color, :sort_order, :is_active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                    )
                ');
                $stmt->execute([
                    ':profile_code' => $profile,
                    ':group_id' => $groupId > 0 ? $groupId : null,
                    ':name' => $name,
                    ':slug' => $slug,
                    ':capacity' => $capacity,
                    ':status' => $status,
                    ':color' => $color,
                    ':sort_order' => $sortOrder,
                    ':is_active' => $isActive ? 1 : 0,
                ]);
                $id = (int) $this->pdo->lastInsertId();
            }
            return $this->ok(['id' => $id], 'Mesa/recurso guardado');
        } catch (Throwable $e) {
            error_log('booking save resource error: ' . $e->getMessage());
            return $this->error('No se pudo guardar la mesa/recurso.', 500);
        }
    }

    public function deleteResource(int $id): array
    {
        if (!$this->resourceSchemaReady()) {
            return $this->error('La capa de zonas/recursos todavía no está disponible en la base de datos.', 503);
        }
        if ($id <= 0) {
            return $this->error('Recurso no válido.', 422);
        }
        try {
            $check = $this->pdo->prepare('SELECT COUNT(*) FROM booking_reservations WHERE resource_id = :id');
            $check->execute([':id' => $id]);
            if ((int) ($check->fetchColumn() ?: 0) > 0) {
                return $this->error('No puedes borrar una mesa/recurso con reservas asignadas.', 422);
            }

            $stmt = $this->pdo->prepare('DELETE FROM booking_resources WHERE id = :id');
            $stmt->execute([':id' => $id]);
            return $this->ok(['id' => $id], 'Mesa/recurso eliminado');
        } catch (Throwable $e) {
            error_log('booking delete resource error: ' . $e->getMessage());
            return $this->error('No se pudo eliminar la mesa/recurso.', 500);
        }
    }

    public function assignReservationResource(int $legacyAppointmentId, int $resourceId): array
    {
        if (!$this->reservationResourceColumnReady()) {
            return $this->error('La asignación de mesas/recursos todavía no está disponible en la base de datos.', 503);
        }
        if ($legacyAppointmentId <= 0) {
            return $this->error('Reserva/cita no válida.', 422);
        }

        try {
            if ($resourceId > 0) {
                $exists = $this->pdo->prepare('SELECT id FROM booking_resources WHERE id = :id LIMIT 1');
                $exists->execute([':id' => $resourceId]);
                if (!(bool) $exists->fetchColumn()) {
                    return $this->error('La mesa/recurso seleccionada no existe.', 422);
                }
            }

            $stmt = $this->pdo->prepare('
                UPDATE booking_reservations
                SET resource_id = :resource_id,
                    updated_at = CURRENT_TIMESTAMP
                WHERE legacy_appointment_id = :legacy_appointment_id
            ');
            $stmt->execute([
                ':resource_id' => $resourceId > 0 ? $resourceId : null,
                ':legacy_appointment_id' => $legacyAppointmentId,
            ]);

            return $this->ok([
                'legacy_appointment_id' => $legacyAppointmentId,
                'resource_id' => $resourceId > 0 ? $resourceId : null,
            ], 'Mesa/recurso asignado');
        } catch (Throwable $e) {
            error_log('booking assign resource error: ' . $e->getMessage());
            return $this->error('No se pudo asignar la mesa/recurso.', 500);
        }
    }

    public function fetchDiary(string $date, string $profile = 'restaurant'): array
    {
        if (!$this->reservationResourceColumnReady()) {
            return $this->ok([
                'date' => $date,
                'rows' => [],
                'unassigned' => [],
            ]);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->error('Fecha no válida.', 422);
        }

        try {
            $groups = $this->listGroups($profile, true);
            $resources = $this->listResources($profile, true);
            $rows = [];
            $resourceRows = (array) (($resources['data']['items'] ?? []));
            $groupMap = [];
            foreach (((array) ($groups['data']['items'] ?? [])) as $group) {
                $groupMap[(int) ($group['id'] ?? 0)] = $group;
            }

            $stmt = $this->pdo->prepare("
                SELECT
                    r.id AS reservation_id,
                    r.legacy_appointment_id,
                    r.resource_id,
                    r.title,
                    r.guest_name,
                    r.guest_email,
                    r.party_size,
                    r.status,
                    r.starts_at,
                    r.ends_at,
                    r.notes
                FROM booking_reservations r
                WHERE DATE(r.starts_at) = :date
            ");
            $stmt->execute([':date' => $date]);
            $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $bundleMap = $this->reservationBundleMap(array_map(static fn(array $row): int => (int) ($row['reservation_id'] ?? 0), $reservations));
            $resourceNameMap = $this->resourceNameMap();
            $byResource = [];
            foreach ($reservations as $reservation) {
                $reservationId = (int) ($reservation['reservation_id'] ?? 0);
                $bundleIds = $bundleMap[$reservationId] ?? [];
                $reservation['resource_bundle_ids'] = $bundleIds;
                $bundleNames = [];
                foreach ($bundleIds as $bundleId) {
                    if (isset($resourceNameMap[$bundleId])) {
                        $bundleNames[] = $resourceNameMap[$bundleId];
                    }
                }
                $reservation['resource_bundle_names'] = $bundleNames;
                $byResource[(int) ($reservation['resource_id'] ?? 0)][] = $reservation;
            }

            foreach ($resourceRows as $resource) {
                $groupId = (int) ($resource['group_id'] ?? 0);
                $rows[] = [
                    'resource' => $resource,
                    'group' => $groupMap[$groupId] ?? null,
                    'reservations' => $byResource[(int) ($resource['id'] ?? 0)] ?? [],
                ];
            }

            $unassigned = $byResource[0] ?? [];

            return $this->ok([
                'date' => $date,
                'rows' => $rows,
                'unassigned' => $unassigned,
            ]);
        } catch (Throwable $e) {
            error_log('booking diary error: ' . $e->getMessage());
            return $this->error('No se pudo cargar el diario.', 500);
        }
    }

    private function normalizeSlug(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
        return trim($value, '-');
    }

    private function resourceSchemaReady(): bool
    {
        return $this->tableExists('booking_resource_groups')
            && $this->tableExists('booking_resources');
    }

    private function reservationResourceColumnReady(): bool
    {
        return $this->resourceSchemaReady()
            && $this->tableExists('booking_reservations')
            && $this->columnExists('booking_reservations', 'resource_id');
    }

    /** @param array<int> $reservationIds @return array<int, array<int>> */
    private function reservationBundleMap(array $reservationIds): array
    {
        $reservationIds = array_values(array_filter(array_map('intval', $reservationIds), static fn(int $id): bool => $id > 0));
        if ($reservationIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($reservationIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT reservation_id, meta_value
            FROM booking_reservation_meta
            WHERE meta_key = 'resource_bundle_ids'
              AND reservation_id IN ({$placeholders})
        ");
        $stmt->execute($reservationIds);
        $map = [];
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $reservationId = (int) ($row['reservation_id'] ?? 0);
            $raw = trim((string) ($row['meta_value'] ?? ''));
            if ($reservationId <= 0 || $raw === '') {
                continue;
            }
            $map[$reservationId] = array_values(array_filter(array_map('intval', preg_split('/[\s,;]+/u', $raw) ?: []), static fn(int $id): bool => $id > 0));
        }
        return $map;
    }

    /** @return array<int, string> */
    private function resourceNameMap(): array
    {
        if (!$this->resourceSchemaReady()) {
            return [];
        }

        $stmt = $this->pdo->query('SELECT id, name FROM booking_resources');
        $map = [];
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $resourceId = (int) ($row['id'] ?? 0);
            if ($resourceId > 0) {
                $map[$resourceId] = (string) ($row['name'] ?? '');
            }
        }
        return $map;
    }

    private function tableExists(string $table): bool
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        return \table_exists($this->pdo, $driver, $table);
    }

    private function columnExists(string $table, string $column): bool
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        return \column_exists($this->pdo, $driver, $table, $column);
    }

    private function ok(array $data, string $message = 'OK'): array
    {
        return ['ok' => true, 'status' => 200, 'message' => $message, 'data' => $data];
    }

    private function error(string $message, int $status): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $message, 'data' => []];
    }
}
