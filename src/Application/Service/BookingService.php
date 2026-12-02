<?php
declare(strict_types=1);

namespace App\Application\Service;

use App\Booking\BookingEngineSettings;
use App\Booking\BookingCommercialLinker;
use App\Booking\BookingReservationProjector;
use PDO;
use Throwable;

require_once __DIR__ . '/../../Calendar/calendar_notifications.php';
require_once __DIR__ . '/../../Mail/smtp_mailer.php';
require_once __DIR__ . '/../../Mail/system_mail_template.php';

class BookingService
{
    private ?BookingReservationProjector $projector = null;
    private ?BookingCommercialLinker $commercialLinker = null;

    public function __construct(private PDO $pdo)
    {
    }

    public function listServices(bool $onlyActive = false): array
    {
        $this->ensureCoreProjection();
        $where = $onlyActive ? 'WHERE bs.is_active = 1' : '';
        $stmt = $this->pdo->query("
            SELECT
                bs.id,
                bs.legacy_service_id,
                bs.profile_code,
                bs.schedule_id,
                sch.name AS schedule_name,
                bs.name,
                bs.description,
                bs.duration_minutes,
                bs.price,
                bs.is_active,
                bs.sort_order,
                bs.meeting_channel,
                bs.meeting_link,
                bs.created_at,
                bs.updated_at
            FROM booking_services bs
            LEFT JOIN booking_schedules sch ON sch.id = bs.schedule_id
            {$where}
            ORDER BY bs.sort_order ASC, bs.id ASC
        ");

        return $this->success([
            'items' => $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [],
        ]);
    }

    public function saveService(int $id, array $payload): array
    {
        $isNew = $id <= 0;
        $legacyServiceId = $id > 0 ? $this->resolveLegacyServiceId($id) : 0;
        $name = trim((string) ($payload['name'] ?? ''));
        $description = trim((string) ($payload['description'] ?? ''));
        $duration = max(0, (int) ($payload['duration_minutes'] ?? 0));
        $price = round((float) ($payload['price'] ?? 0), 2);
        $sortOrder = (int) ($payload['sort_order'] ?? 100);
        $isActive = filter_var($payload['is_active'] ?? false, FILTER_VALIDATE_BOOL);
        $scheduleId = $this->resolveScheduleId((int) ($payload['schedule_id'] ?? 0));
        $meetingChannel = $this->normalizeMeetingChannel((string) ($payload['meeting_channel'] ?? ''), (string) ($payload['meeting_link'] ?? ''));
        $meetingLink = $this->normalizeMeetingLink((string) ($payload['meeting_link'] ?? ''));

        if ($name === '' || $duration <= 0) {
            return $this->error('Nombre y duración válida son obligatorios.', 422);
        }
        if ($scheduleId <= 0) {
            return $this->error('Debes asignar un horario válido al servicio.', 422);
        }
        if (trim((string) ($payload['meeting_link'] ?? '')) !== '' && $meetingLink === null) {
            return $this->error('El enlace de videollamada no es válido.', 422);
        }

        try {
            // Un servicio del catalogo nuevo SIN pareja legacy se edita donde
            // vive. Antes esto caia en la rama de alta y duplicaba el servicio
            // cada vez que se guardaba.
            $coreOnlyId = 0;
            if (!$isNew && $legacyServiceId <= 0) {
                $coreOnlyId = $this->resolveCoreServiceId($id);
            }
            if ($coreOnlyId > 0) {
                $actualizaCore = $this->pdo->prepare('
                    UPDATE booking_services
                    SET name = :name,
                        description = :description,
                        duration_minutes = :duration_minutes,
                        price = :price,
                        is_active = :is_active,
                        sort_order = :sort_order,
                        meeting_channel = :meeting_channel,
                        meeting_link = :meeting_link,
                        schedule_id = :schedule_id,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ');
                $actualizaCore->execute([
                    ':id' => $coreOnlyId,
                    ':name' => $name,
                    ':description' => $description !== '' ? $description : null,
                    ':duration_minutes' => $duration,
                    ':price' => $price,
                    ':is_active' => $isActive ? 1 : 0,
                    ':sort_order' => $sortOrder,
                    ':meeting_channel' => $meetingChannel,
                    ':meeting_link' => $meetingLink,
                    ':schedule_id' => $scheduleId,
                ]);

                return $this->success([
                    'id' => $coreOnlyId,
                    'service' => $this->fetchService($coreOnlyId),
                ], 'Servicio guardado');
            }

            if ($legacyServiceId > 0) {
                $update = $this->pdo->prepare('
                    UPDATE mod_booking_services
                    SET name = :name,
                        description = :description,
                        duration_minutes = :duration_minutes,
                        price = :price,
                        is_active = :is_active,
                        sort_order = :sort_order,
                        meeting_channel = :meeting_channel,
                        meeting_link = :meeting_link,
                        schedule_id = :schedule_id
                    WHERE id = :id
                ');
                $update->execute([
                    ':id' => $legacyServiceId,
                    ':name' => $name,
                    ':description' => $description !== '' ? $description : null,
                    ':duration_minutes' => $duration,
                    ':price' => $price,
                    ':is_active' => $isActive ? 1 : 0,
                    ':sort_order' => $sortOrder,
                    ':meeting_channel' => $meetingChannel,
                    ':meeting_link' => $meetingLink,
                    ':schedule_id' => $scheduleId,
                ]);
            } else {
                $insert = $this->pdo->prepare('
                    INSERT INTO mod_booking_services (name, description, duration_minutes, price, is_active, sort_order, meeting_channel, meeting_link, schedule_id)
                    VALUES (:name, :description, :duration_minutes, :price, :is_active, :sort_order, :meeting_channel, :meeting_link, :schedule_id)
                ');
                $insert->execute([
                    ':name' => $name,
                    ':description' => $description !== '' ? $description : null,
                    ':duration_minutes' => $duration,
                    ':price' => $price,
                    ':is_active' => $isActive ? 1 : 0,
                    ':sort_order' => $sortOrder,
                    ':meeting_channel' => $meetingChannel,
                    ':meeting_link' => $meetingLink,
                    ':schedule_id' => $scheduleId,
                ]);
                $legacyServiceId = (int) $this->pdo->lastInsertId();
            }

            $coreServiceId = (int) ($this->projector()->syncLegacyService($legacyServiceId) ?? 0);
            return $this->success([
                'id' => $coreServiceId > 0 ? $coreServiceId : $id,
                'service' => $this->fetchService($coreServiceId > 0 ? $coreServiceId : $id),
            ], $isNew ? 'Servicio creado' : 'Servicio guardado');
        } catch (Throwable $e) {
            error_log('booking save service error: ' . $e->getMessage());
            return $this->error('Error al guardar el servicio.', 500);
        }
    }

    public function listSchedules(bool $onlyActive = false): array
    {
        $where = $onlyActive ? 'WHERE is_active = 1' : '';
        $stmt = $this->pdo->query("
            SELECT id, name, work_days, start_time, end_time, timezone, is_default, is_active, created_at, updated_at
            FROM booking_schedules
            {$where}
            ORDER BY is_default DESC, name ASC, id ASC
        ");

        return $this->success([
            'items' => $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [],
        ]);
    }

    public function saveSchedule(int $id, array $payload): array
    {
        $name = trim((string) ($payload['name'] ?? ''));
        $start = $this->normalizeTime((string) ($payload['start_time'] ?? '09:00'));
        $end = $this->normalizeTime((string) ($payload['end_time'] ?? '18:00'));
        $workDays = $this->normalizeWorkDays($payload['work_days'] ?? []);
        $timezone = trim((string) ($payload['timezone'] ?? 'Europe/Madrid'));
        $isDefault = filter_var($payload['is_default'] ?? false, FILTER_VALIDATE_BOOL);
        $isActive = filter_var($payload['is_active'] ?? true, FILTER_VALIDATE_BOOL);
        if ($isDefault) {
            $isActive = true;
        }

        if ($name === '') {
            return $this->error('El nombre del horario es obligatorio.', 422);
        }
        if ($start === null || $end === null || strtotime('2000-01-01 ' . $end) <= strtotime('2000-01-01 ' . $start)) {
            return $this->error('La hora de inicio y fin del horario no son válidas.', 422);
        }
        if ($timezone === '') {
            $timezone = 'Europe/Madrid';
        }
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            return $this->error('La zona horaria no es válida.', 422);
        }

        try {
            if ($isDefault) {
                $this->pdo->exec('UPDATE booking_schedules SET is_default = 0');
            }

            if ($id > 0) {
                $stmt = $this->pdo->prepare('
                    UPDATE booking_schedules
                    SET name = :name,
                        work_days = :work_days,
                        start_time = :start_time,
                        end_time = :end_time,
                        timezone = :timezone,
                        is_default = :is_default,
                        is_active = :is_active,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ');
                $stmt->execute([
                    ':id' => $id,
                    ':name' => $name,
                    ':work_days' => implode(',', $workDays),
                    ':start_time' => $start,
                    ':end_time' => $end,
                    ':timezone' => $timezone,
                    ':is_default' => $isDefault ? 1 : 0,
                    ':is_active' => $isActive ? 1 : 0,
                ]);
            } else {
                $stmt = $this->pdo->prepare('
                    INSERT INTO booking_schedules (name, work_days, start_time, end_time, timezone, is_default, is_active, created_at, updated_at)
                    VALUES (:name, :work_days, :start_time, :end_time, :timezone, :is_default, :is_active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ');
                $stmt->execute([
                    ':name' => $name,
                    ':work_days' => implode(',', $workDays),
                    ':start_time' => $start,
                    ':end_time' => $end,
                    ':timezone' => $timezone,
                    ':is_default' => $isDefault ? 1 : 0,
                    ':is_active' => $isActive ? 1 : 0,
                ]);
                $id = (int) $this->pdo->lastInsertId();
            }

            $explicitDefault = (int) ($this->pdo->query('SELECT COUNT(*) FROM booking_schedules WHERE is_default = 1 AND is_active = 1')->fetchColumn() ?: 0);
            if ($explicitDefault <= 0) {
                $fallbackDefaultId = $this->defaultScheduleId();
                if ($fallbackDefaultId > 0) {
                    $forceDefault = $this->pdo->prepare('UPDATE booking_schedules SET is_default = CASE WHEN id = :id THEN 1 ELSE 0 END');
                    $forceDefault->execute([':id' => $fallbackDefaultId]);
                }
            }

            // La tabla antigua es una proyección de compatibilidad. La fuente de
            // verdad es siempre el horario predeterminado de booking_schedules.
            $this->syncLegacySettingsFromDefaultSchedule();

            return $this->success([
                'id' => $id,
                'schedules' => $this->listSchedules(false)['data']['items'] ?? [],
            ], 'Horario guardado');
        } catch (Throwable $e) {
            error_log('booking save schedule error: ' . $e->getMessage());
            return $this->error('Error al guardar el horario.', 500);
        }
    }

    /**
     * Elimina un servicio y deja la historia en pie.
     *
     * Dos cosas cambiaron aqui, y las dos se veian como «borrar no funciona»:
     *
     * 1. SE BORRABA POR NUMERO, NO POR PAREJA. Si el servicio no tenia fila
     *    legacy, se ejecutaba `DELETE FROM mod_booking_services WHERE id = <id
     *    del catalogo nuevo>`, que casi siempre acertaba con OTRO servicio:
     *    respondia «eliminado», el servicio pedido seguia en la lista y otro
     *    desaparecia sin que nadie se enterara. Ahora cada tabla se borra por
     *    lo que le corresponde y solo se dice «no encontrado» si no se borro
     *    nada en ninguna de las dos.
     *
     * 2. CUALQUIER CITA BLOQUEABA PARA SIEMPRE. Una sola reserva cancelada de
     *    hace un año dejaba el servicio imposible de eliminar. Lo que de
     *    verdad impide borrar es una cita VIVA -pendiente o confirmada- o
     *    futura. Las pasadas ya no son un compromiso: el servicio se elimina y
     *    esas reservas conservan su historial sin servicio asociado.
     */
    public function deleteService(int $id): array
    {
        if ($id <= 0) {
            return $this->error('Servicio no válido.', 422);
        }

        try {
            $coreServiceId = $this->resolveCoreServiceId($id);
            $legacyServiceId = $this->resolveLegacyServiceId($id);
            if ($coreServiceId <= 0 && $legacyServiceId <= 0) {
                return $this->error('Servicio no encontrado.', 404);
            }

            $vivas = 0;
            $historicas = 0;
            $proxima = '';
            if ($coreServiceId > 0) {
                $ahora = date('Y-m-d H:i:s');
                $stmt = $this->pdo->prepare("
                    SELECT
                        SUM(CASE WHEN status IN ('pending', 'confirmed') AND starts_at >= :ahora THEN 1 ELSE 0 END) AS vivas,
                        COUNT(*) AS total,
                        MIN(CASE WHEN status IN ('pending', 'confirmed') AND starts_at >= :ahora_min THEN starts_at END) AS proxima
                    FROM booking_reservations
                    WHERE service_id = :id
                ");
                $stmt->execute([':id' => $coreServiceId, ':ahora' => $ahora, ':ahora_min' => $ahora]);
                $conteo = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $vivas = (int) ($conteo['vivas'] ?? 0);
                $historicas = max(0, (int) ($conteo['total'] ?? 0) - $vivas);
                $proxima = (string) ($conteo['proxima'] ?? '');
            }

            if ($vivas > 0) {
                // El aviso dice CUAL es. La agenda arranca filtrada desde hace
                // siete dias, asi que una cita vieja bloqueaba el borrado sin
                // aparecer en ninguna pantalla: «no hay nada en agenda» y aun
                // asi no dejaba borrar. Por eso solo cuentan las de POR
                // DELANTE, y por eso se nombra la primera.
                $cuando = '';
                $marca = $proxima !== '' ? strtotime($proxima) : false;
                if ($marca !== false) {
                    $cuando = ' La próxima es el ' . date('d/m/Y', $marca) . ' a las ' . date('H:i', $marca) . '.';
                }

                return $this->error(
                    ($vivas === 1
                        ? 'Este servicio tiene una cita por delante.'
                        : "Este servicio tiene {$vivas} citas por delante.")
                    . $cuando
                    . ' Cancélala primero, o desmarca «Disponible al público» para retirarlo sin borrarlo.',
                    422
                );
            }

            $borradas = 0;
            if ($legacyServiceId > 0) {
                $borradoLegacy = $this->pdo->prepare('DELETE FROM mod_booking_services WHERE id = :id');
                $borradoLegacy->execute([':id' => $legacyServiceId]);
                $borradas += (int) $borradoLegacy->rowCount();
                $this->projector()->deleteLegacyService($legacyServiceId);
            }

            if ($coreServiceId > 0) {
                // Las citas pasadas se quedan, sin servicio: la historia no se
                // borra con el catalogo.
                $desligar = $this->pdo->prepare('UPDATE booking_reservations SET service_id = NULL WHERE service_id = :id');
                $desligar->execute([':id' => $coreServiceId]);

                $borradoCore = $this->pdo->prepare('DELETE FROM booking_services WHERE id = :id');
                $borradoCore->execute([':id' => $coreServiceId]);
                $borradas += (int) $borradoCore->rowCount();
            }

            if ($borradas === 0) {
                return $this->error('Servicio no encontrado.', 404);
            }

            $mensaje = $historicas > 0
                ? ($historicas === 1
                    ? 'Servicio eliminado. Su cita pasada conserva el historial sin servicio asociado.'
                    : "Servicio eliminado. Sus {$historicas} citas pasadas conservan el historial sin servicio asociado.")
                : 'Servicio eliminado';

            return $this->success(['id' => $id], $mensaje);
        } catch (Throwable $e) {
            error_log('booking delete service error: ' . $e->getMessage());
            return $this->error('Error al eliminar el servicio.', 500);
        }
    }

    public function fetchSettings(): array
    {
        $this->ensureCoreProjection();
        $stmt = $this->pdo->query('SELECT * FROM mod_booking_settings LIMIT 1');
        $settings = $stmt ? ($stmt->fetch(PDO::FETCH_ASSOC) ?: null) : null;
        if (!$settings) {
            return $this->success([
                'work_days' => '1,2,3,4,5',
                'start_time' => '09:00:00',
                'end_time' => '18:00:00',
                'timezone' => 'Europe/Madrid',
            ]);
        }

        return $this->success($settings);
    }

    public function updateSettings(array $payload): array
    {
        $start = $this->normalizeTime((string) ($payload['start_time'] ?? '09:00'));
        $end = $this->normalizeTime((string) ($payload['end_time'] ?? '18:00'));
        $workDays = $this->normalizeWorkDays($payload['work_days'] ?? []);
        $timezone = trim((string) ($payload['timezone'] ?? 'Europe/Madrid'));

        if ($start === null || $end === null) {
            return $this->error('La hora de inicio y fin no son válidas.', 422);
        }
        if ($timezone === '') {
            $timezone = 'Europe/Madrid';
        }
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            return $this->error('La zona horaria no es válida.', 422);
        }

        try {
            $exists = (int) ($this->pdo->query('SELECT COUNT(*) FROM mod_booking_settings')->fetchColumn() ?: 0) > 0;
            if ($exists) {
                $update = $this->pdo->prepare('
                    UPDATE mod_booking_settings
                    SET start_time = :start_time,
                        end_time = :end_time,
                        work_days = :work_days,
                        timezone = :timezone
                ');
                $update->execute([
                    ':start_time' => $start,
                    ':end_time' => $end,
                    ':work_days' => implode(',', $workDays),
                    ':timezone' => $timezone,
                ]);
            } else {
                $insert = $this->pdo->prepare('
                    INSERT INTO mod_booking_settings (work_days, start_time, end_time, timezone)
                    VALUES (:work_days, :start_time, :end_time, :timezone)
                ');
                $insert->execute([
                    ':work_days' => implode(',', $workDays),
                    ':start_time' => $start,
                    ':end_time' => $end,
                    ':timezone' => $timezone,
                ]);
            }

            $result = $this->fetchSettings();
            if ($result['ok'] ?? false) {
                $result['message'] = 'Ajustes guardados';
            }
            return $result;
        } catch (Throwable $e) {
            error_log('booking save settings error: ' . $e->getMessage());
            return $this->error('Error al guardar la configuración.', 500);
        }
    }

    public function listAppointments(array $filters): array
    {
        $this->ensureCoreProjection();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $limit = min(100, max(1, (int) ($filters['limit'] ?? 25)));
        $offset = ($page - 1) * $limit;
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        $serviceId = (int) ($filters['service_id'] ?? 0);
        $clientId = (int) ($filters['client_id'] ?? 0);
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        $search = trim((string) ($filters['q'] ?? ''));
        $sort = strtolower(trim((string) ($filters['sort'] ?? 'date_asc')));

        $where = ['1=1'];
        $params = [];
        if ($status !== '') {
            $where[] = 'a.status = :status';
            $params[':status'] = $status;
        }
        if ($serviceId > 0) {
            $where[] = 'a.service_id = :service_id';
            $params[':service_id'] = $serviceId;
        }
        if ($clientId > 0) {
            $where[] = 'a.client_id = :client_id';
            $params[':client_id'] = $clientId;
        }
        if ($dateFrom !== '') {
            $where[] = 'DATE(a.starts_at) >= :date_from';
            $params[':date_from'] = $dateFrom;
        }
        if ($dateTo !== '') {
            $where[] = 'DATE(a.starts_at) <= :date_to';
            $params[':date_to'] = $dateTo;
        }
        if ($search !== '') {
            $where[] = '(a.guest_name LIKE :q_guest_name OR a.guest_email LIKE :q_guest_email OR a.guest_phone LIKE :q_guest_phone OR s.name LIKE :q_service_name)';
            $searchPattern = '%' . $search . '%';
            $params[':q_guest_name'] = $searchPattern;
            $params[':q_guest_email'] = $searchPattern;
            $params[':q_guest_phone'] = $searchPattern;
            $params[':q_service_name'] = $searchPattern;
        }
        $whereSql = implode(' AND ', $where);
        $resourceColumnReady = $this->bookingResourceColumnReady();
        $resourceSelect = $resourceColumnReady
            ? ',
                a.resource_id,
                br.name AS resource_name,
                br.group_id AS resource_group_id,
                bg.name AS resource_group_name'
            : ',
                NULL AS resource_id,
                NULL AS resource_name,
                NULL AS resource_group_id,
                NULL AS resource_group_name';
        $resourceJoin = $resourceColumnReady
            ? '
            LEFT JOIN booking_resources br ON br.id = a.resource_id
            LEFT JOIN booking_resource_groups bg ON bg.id = br.group_id'
            : '';

        $countStmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM booking_reservations a
            LEFT JOIN booking_services s ON s.id = a.service_id
            WHERE {$whereSql}
        ");
        $countStmt->execute($params);
        $total = (int) ($countStmt->fetchColumn() ?: 0);

        $orderByMap = [
            'date_asc' => 'a.starts_at ASC, a.id ASC',
            'date_desc' => 'a.starts_at DESC, a.id DESC',
            'id_desc' => 'a.legacy_appointment_id DESC, a.id DESC',
            'id_asc' => 'a.legacy_appointment_id ASC, a.id ASC',
            'status_asc' => 'a.status ASC, a.starts_at ASC, a.id ASC',
            'status_desc' => 'a.status DESC, a.starts_at DESC, a.id DESC',
            'client_asc' => 'a.guest_name ASC, a.starts_at ASC, a.id ASC',
            'service_asc' => 's.name ASC, a.starts_at ASC, a.id ASC',
        ];
        $orderBySql = $orderByMap[$sort] ?? $orderByMap['date_asc'];

        $stmt = $this->pdo->prepare("
            SELECT
                a.legacy_appointment_id AS id,
                a.id AS reservation_id,
                a.service_id,
                a.client_id,
                a.prospect_id,
                a.guest_name,
                a.guest_email,
                a.guest_phone,
                a.meeting_channel,
                a.meeting_link,
                a.reminder_windows,
                a.reminder_targets,
                a.profile_code,
                a.party_size,
                a.starts_at AS starts_at_db,
                a.ends_at AS ends_at_db,
                a.status,
                a.notes,
                a.created_at,
                a.updated_at,
                a.calendar_event_id,
                s.legacy_service_id,
                s.name AS service_name,
                s.price AS service_price,
                c.name AS client_name,
                c.email AS client_email
                , p.name AS prospect_name
                , p.email AS prospect_email
                , p.phone AS prospect_phone
                {$resourceSelect}
            FROM booking_reservations a
            LEFT JOIN booking_services s ON s.id = a.service_id
            LEFT JOIN clients c ON c.id = a.client_id
            LEFT JOIN prospects p ON p.id = a.prospect_id
            {$resourceJoin}
            WHERE {$whereSql}
            ORDER BY {$orderBySql}
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $items[] = $this->serializeAppointment($row);
        }

        return $this->success([
            'items' => $items,
            'count' => count($items),
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil($total / $limit),
        ]);
    }

    public function fetchAppointmentDetail(int $id): array
    {
        $this->ensureCoreProjection();
        if ($id <= 0) {
            return $this->error('Cita no válida.', 422);
        }
        $resourceColumnReady = $this->bookingResourceColumnReady();
        $resourceSelect = $resourceColumnReady
            ? ',
                a.resource_id,
                br.name AS resource_name,
                br.group_id AS resource_group_id,
                bg.name AS resource_group_name'
            : ',
                NULL AS resource_id,
                NULL AS resource_name,
                NULL AS resource_group_id,
                NULL AS resource_group_name';
        $resourceJoin = $resourceColumnReady
            ? '
            LEFT JOIN booking_resources br ON br.id = a.resource_id
            LEFT JOIN booking_resource_groups bg ON bg.id = br.group_id'
            : '';

        $stmt = $this->pdo->prepare("
            SELECT
                a.legacy_appointment_id AS id,
                a.id AS reservation_id,
                a.service_id,
                a.client_id,
                a.prospect_id,
                a.guest_name,
                a.guest_email,
                a.guest_phone,
                a.meeting_channel,
                a.meeting_link,
                a.reminder_windows,
                a.reminder_targets,
                a.profile_code,
                a.party_size,
                a.starts_at AS starts_at_db,
                a.ends_at AS ends_at_db,
                a.status,
                a.notes,
                a.created_at,
                a.updated_at,
                a.calendar_event_id,
                s.legacy_service_id,
                s.name AS service_name,
                s.description AS service_description,
                s.price AS service_price,
                c.name AS client_name,
                c.email AS client_email,
                c.phone AS client_phone,
                p.name AS prospect_name,
                p.email AS prospect_email,
                p.phone AS prospect_phone
                {$resourceSelect}
            FROM booking_reservations a
            LEFT JOIN booking_services s ON s.id = a.service_id
            LEFT JOIN clients c ON c.id = a.client_id
            LEFT JOIN prospects p ON p.id = a.prospect_id
            {$resourceJoin}
            WHERE a.legacy_appointment_id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            return $this->error('No se encontró la cita de booking.', 404);
        }

        return $this->success($this->serializeAppointment($row));
    }

    public function createAppointment(array $payload, bool $publicMode = false): array
    {
        $startedTransaction = false;
        try {
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $startedTransaction = true;
            }

            $normalized = $this->normalizeAppointmentPayload($payload, 0, $publicMode);
            if (!($normalized['ok'] ?? false)) {
                if ($startedTransaction && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return $normalized;
            }
            $data = $normalized['data'];

            $insert = $this->pdo->prepare('
                INSERT INTO mod_booking_appointments (
                    service_id, client_id, guest_name, guest_email, guest_phone,
                    appointment_date, appointment_time, duration_minutes, notes, status,
                    meeting_channel, meeting_link, reminder_windows, reminder_targets,
                    created_at, updated_at
                ) VALUES (
                    :service_id, :client_id, :guest_name, :guest_email, :guest_phone,
                    :appointment_date, :appointment_time, :duration_minutes, :notes, :status,
                    :meeting_channel, :meeting_link, :reminder_windows, :reminder_targets,
                    CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                )
            ');
            $insert->execute([
                ':service_id' => $data['legacy_service_id'],
                ':client_id' => $data['client_id'],
                ':guest_name' => $data['guest_name'],
                ':guest_email' => $data['guest_email'],
                ':guest_phone' => $data['guest_phone'] !== '' ? $data['guest_phone'] : null,
                ':appointment_date' => $data['appointment_date'],
                ':appointment_time' => $data['appointment_time'],
                ':duration_minutes' => $data['duration_minutes'],
                ':notes' => $data['notes'] !== '' ? $data['notes'] : null,
                ':status' => $data['status'],
                ':meeting_channel' => $data['meeting_channel'] !== '' ? $data['meeting_channel'] : null,
                ':meeting_link' => $data['meeting_link'],
                ':reminder_windows' => $data['reminder_windows'],
                ':reminder_targets' => $data['reminder_targets'],
            ]);
            $id = (int) $this->pdo->lastInsertId();

            $this->projector()->syncLegacyAppointment($id);
            $this->applyReservationProfileData($id, $data);
            $this->applyReservationPreferenceMeta($id, $data);
            $this->autoAssignRestaurantResource($id, $data);
            $this->linkAppointmentCommercialContact($id, true);
            $detail = $this->fetchAppointmentDetail($id);
            $appointment = (array) ($detail['data'] ?? []);

            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            if ($publicMode && ($data['status'] ?? '') === 'confirmed') {
                $this->notifyAppointmentStatusChange($appointment, 'confirmed');
            } else {
                $this->notifyTenantAboutNewAppointment($appointment);
            }

            return $this->success([
                'id' => $id,
                'appointment' => $detail['data'] ?? ['id' => $id],
            ], 'Cita creada');
        } catch (Throwable $e) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('booking create appointment error: ' . $e->getMessage());
            return $this->error('No se pudo crear la cita.', 500);
        }
    }

    public function updateAppointment(int $id, array $payload): array
    {
        if ($id <= 0) {
            return $this->error('Cita no válida.', 422);
        }

        $current = $this->fetchAppointmentDetail($id);
        if (!($current['ok'] ?? false)) {
            return $current;
        }

        $normalized = $this->normalizeAppointmentPayload($payload, $id, false, (array) ($current['data'] ?? []));
        if (!($normalized['ok'] ?? false)) {
            return $normalized;
        }
        $data = $normalized['data'];
        if ((string) ($data['status'] ?? '') !== (string) (($current['data']['status'] ?? ''))) {
            return $this->error('El estado debe cambiarse mediante la transición de reserva correspondiente.', 422);
        }

        try {
            $update = $this->pdo->prepare('
                UPDATE mod_booking_appointments
                SET service_id = :service_id,
                    client_id = :client_id,
                    guest_name = :guest_name,
                    guest_email = :guest_email,
                    guest_phone = :guest_phone,
                    appointment_date = :appointment_date,
                    appointment_time = :appointment_time,
                    duration_minutes = :duration_minutes,
                    notes = :notes,
                    status = :status,
                    meeting_channel = :meeting_channel,
                    meeting_link = :meeting_link,
                    reminder_windows = :reminder_windows,
                    reminder_targets = :reminder_targets,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $update->execute([
                ':id' => $id,
                ':service_id' => $data['legacy_service_id'],
                ':client_id' => $data['client_id'],
                ':guest_name' => $data['guest_name'],
                ':guest_email' => $data['guest_email'],
                ':guest_phone' => $data['guest_phone'] !== '' ? $data['guest_phone'] : null,
                ':appointment_date' => $data['appointment_date'],
                ':appointment_time' => $data['appointment_time'],
                ':duration_minutes' => $data['duration_minutes'],
                ':notes' => $data['notes'] !== '' ? $data['notes'] : null,
                ':status' => $data['status'],
                ':meeting_channel' => $data['meeting_channel'] !== '' ? $data['meeting_channel'] : null,
                ':meeting_link' => $data['meeting_link'],
                ':reminder_windows' => $data['reminder_windows'],
                ':reminder_targets' => $data['reminder_targets'],
            ]);

            $this->projector()->syncLegacyAppointment($id);
            $this->applyReservationProfileData($id, $data);
            $this->applyReservationPreferenceMeta($id, $data);
            $this->autoAssignRestaurantResource($id, $data);
            $this->linkAppointmentCommercialContact($id, true);
            $detail = $this->fetchAppointmentDetail($id);
            $this->notifyAppointment($detail['data'] ?? [], 'reprogramada');
            $this->notifyAppointmentDetailsChange((array) ($detail['data'] ?? []));

            return $this->success([
                'id' => $id,
                'appointment' => $detail['data'] ?? ['id' => $id],
            ], 'Cita actualizada');
        } catch (Throwable $e) {
            error_log('booking update appointment error: ' . $e->getMessage());
            return $this->error('No se pudo actualizar la cita.', 500);
        }
    }

    public function deleteAppointment(int $id, int $reservationId = 0): array
    {
        if ($id <= 0 && $reservationId <= 0) {
            return $this->error('Cita no válida.', 422);
        }

        $deleteCanonicalReservation = $id <= 0 && $reservationId > 0;
        if (!$deleteCanonicalReservation) {
            $detail = $this->fetchAppointmentDetail($id);
            if (!($detail['ok'] ?? false)) {
                return $detail;
            }
        } else {
            $exists = $this->pdo->prepare('SELECT id FROM booking_reservations WHERE id = :id LIMIT 1');
            $exists->execute([':id' => $reservationId]);
            if ((int) ($exists->fetchColumn() ?: 0) <= 0) {
                return $this->error('No se encontró la reserva de booking.', 404);
            }
        }

        $startedTransaction = false;
        try {
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $startedTransaction = true;
            }

            // La reserva canónica es la que Agenda lista. Se retira antes de
            // la fila legacy para que un fallo no deje un espejo huérfano que
            // ya no se pueda borrar desde la interfaz.
            if ($deleteCanonicalReservation) {
                $legacyAppointmentId = $this->projector()->deleteReservation($reservationId);
                if ($legacyAppointmentId === null) {
                    throw new \RuntimeException('La reserva de booking desapareció antes de eliminarse.');
                }
                if ($legacyAppointmentId > 0) {
                    $delete = $this->pdo->prepare('DELETE FROM mod_booking_appointments WHERE id = :id');
                    $delete->execute([':id' => $legacyAppointmentId]);
                }
            } else {
                $this->projector()->deleteLegacyAppointment($id);
                $delete = $this->pdo->prepare('DELETE FROM mod_booking_appointments WHERE id = :id');
                $delete->execute([':id' => $id]);
            }
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $this->success(['id' => $id], 'Cita eliminada');
        } catch (Throwable $e) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('booking delete appointment error: ' . $e->getMessage());
            return $this->error('No se pudo eliminar la cita.', 500);
        }
    }

    public function updateAppointmentCommunication(int $id, array $payload): array
    {
        if ($id <= 0) {
            return $this->error('Cita no válida.', 422);
        }

        $current = $this->fetchAppointmentDetail($id);
        if (!($current['ok'] ?? false)) {
            return $current;
        }

        $linkRaw = trim((string) ($payload['meeting_link'] ?? ''));
        $link = $this->normalizeMeetingLink($linkRaw);
        if ($linkRaw !== '' && $link === null) {
            return $this->error('El enlace de videollamada no es válido.', 422);
        }
        $channel = $this->normalizeMeetingChannel((string) ($payload['meeting_channel'] ?? ''), $link ?? '');
        $windows = $this->normalizeReminderWindows((string) ($payload['reminder_windows'] ?? ($current['data']['reminder_windows'] ?? '1d,1h')));

        try {
            $stmt = $this->pdo->prepare('
                UPDATE mod_booking_appointments
                SET meeting_channel = :meeting_channel,
                    meeting_link = :meeting_link,
                    reminder_windows = :reminder_windows,
                    reminder_targets = :reminder_targets,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $stmt->execute([
                ':id' => $id,
                ':meeting_channel' => $channel !== '' ? $channel : null,
                ':meeting_link' => $link,
                ':reminder_windows' => $windows,
                ':reminder_targets' => $this->normalizeReminderTargets((string) ($payload['reminder_targets'] ?? ($current['data']['reminder_targets'] ?? 'booking_staff,guest'))),
            ]);

            $this->projector()->syncLegacyAppointment($id);
            $detail = $this->fetchAppointmentDetail($id);
            $appointment = (array) ($detail['data'] ?? []);
            if (($appointment['status'] ?? '') === 'confirmed') {
                $this->notifyAppointmentDetailsChange($appointment);
            }

            return $this->success(['id' => $id, 'appointment' => $appointment], 'Comunicación de la cita guardada');
        } catch (Throwable $e) {
            error_log('booking update appointment communication error: ' . $e->getMessage());
            return $this->error('No se pudo guardar el enlace de la cita.', 500);
        }
    }

    public function listBookingBlocks(): array
    {
        try {
            $stmt = $this->pdo->query('
                SELECT id, title, start_at, end_at, all_day, context, context_id
                FROM core_calendar_events
                WHERE event_type = \'booking_block\'
                  AND status = \'active\'
                  AND end_at >= CURRENT_TIMESTAMP
                ORDER BY start_at ASC, id ASC
                LIMIT 100
            ');
            return $this->success(['items' => $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : []]);
        } catch (Throwable $e) {
            error_log('booking list blocks error: ' . $e->getMessage());
            return $this->error('No se pudieron cargar los bloqueos.', 500);
        }
    }

    public function setAppointmentStatus(int $id, string $status): array
    {
        $status = strtolower(trim($status));
        if ($id <= 0 || !in_array($status, ['pending', 'confirmed', 'rejected', 'completed', 'cancelled'], true)) {
            return $this->error('Datos de actualización no válidos.', 422);
        }

        $before = $this->fetchAppointmentDetail($id);
        if (!($before['ok'] ?? false)) {
            return $before;
        }
        $previousStatus = strtolower(trim((string) (($before['data']['status'] ?? ''))));
        $allowedTransitions = [
            'pending' => ['confirmed', 'rejected'],
            'confirmed' => ['completed', 'cancelled'],
        ];
        if ($previousStatus === $status) {
            return $this->success(['id' => $id, 'status' => $status, 'appointment' => $before['data'] ?? []], 'La reserva ya tiene ese estado.');
        }
        if (!in_array($status, $allowedTransitions[$previousStatus] ?? [], true)) {
            return $this->error('La transición de estado solicitada no está permitida.', 422);
        }

        try {
            $update = $this->pdo->prepare('
                UPDATE mod_booking_appointments
                SET status = :status,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $update->execute([
                ':id' => $id,
                ':status' => $status,
            ]);
            if ((int) $update->rowCount() === 0) {
                $exists = $this->fetchAppointmentDetail($id);
                if (!($exists['ok'] ?? false)) {
                    return $exists;
                }
            }

            $this->projector()->syncLegacyAppointment($id);
            $detail = $this->fetchAppointmentDetail($id);
            $appointment = (array) ($detail['data'] ?? []);
            if (in_array($status, ['confirmed', 'rejected', 'cancelled'], true)) {
                $this->notifyAppointmentStatusChange($appointment, $status);
            } elseif ($previousStatus !== $status && $status === 'completed') {
                $this->notifyAppointment($appointment, 'completada');
            }

            return $this->success([
                'id' => $id,
                'status' => $status,
                'appointment' => $detail['data'] ?? ['id' => $id, 'status' => $status],
            ], 'Estado de cita actualizado');
        } catch (Throwable $e) {
            error_log('booking update appointment status error: ' . $e->getMessage());
            return $this->error('Error al actualizar la cita.', 500);
        }
    }

    public function moveAppointment(int $id, string $startAt): array
    {
        $ts = strtotime($startAt);
        if ($id <= 0 || $ts === false) {
            return $this->error('Fecha/hora de destino no válida.', 422);
        }

        $detail = $this->fetchAppointmentDetail($id);
        if (!($detail['ok'] ?? false)) {
            return $detail;
        }
        $appointment = (array) ($detail['data'] ?? []);
        $duration = max(5, (int) ($appointment['duration_minutes'] ?? 30));

        $conflict = $this->findAppointmentOverlap(
            date('Y-m-d', $ts),
            $ts,
            $ts + ($duration * 60),
            $id
        );
        if ($conflict) {
            return $this->error('Lo sentimos, este horario ya no está disponible.', 422, [
                'conflict_appointment_id' => (int) ($conflict['id'] ?? 0),
            ]);
        }

        try {
            $upd = $this->pdo->prepare('
                UPDATE mod_booking_appointments
                SET appointment_date = :appointment_date,
                    appointment_time = :appointment_time,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $upd->execute([
                ':id' => $id,
                ':appointment_date' => date('Y-m-d', $ts),
                ':appointment_time' => date('H:i:s', $ts),
            ]);

            $this->projector()->syncLegacyAppointment($id);
            $updated = $this->fetchAppointmentDetail($id);
            $this->notifyAppointment((array) ($updated['data'] ?? []), 'reprogramada');
            $this->notifyAppointmentDetailsChange((array) ($updated['data'] ?? []));

            return $this->success([
                'id' => $id,
                'appointment' => $updated['data'] ?? ['id' => $id],
            ], 'Cita movida');
        } catch (Throwable $e) {
            error_log('booking move appointment error: ' . $e->getMessage());
            return $this->error('No se pudo mover la cita.', 500);
        }
    }

    public function resizeAppointment(int $id, int $deltaMinutes, ?string $startAtRaw = null, ?string $endAtRaw = null): array
    {
        if ($id <= 0 || $deltaMinutes === 0) {
            return $this->error('Faltan datos para redimensionar la cita.', 422);
        }
        if ($deltaMinutes < -240 || $deltaMinutes > 240) {
            return $this->error('El ajuste de duración está fuera de rango permitido.', 422);
        }

        $detail = $this->fetchAppointmentDetail($id);
        if (!($detail['ok'] ?? false)) {
            return $detail;
        }
        $appointment = (array) ($detail['data'] ?? []);

        $baseStart = trim((string) $startAtRaw) !== '' ? strtotime((string) $startAtRaw) : strtotime((string) ($appointment['start_at'] ?? ''));
        $baseEnd = trim((string) $endAtRaw) !== '' ? strtotime((string) $endAtRaw) : strtotime((string) ($appointment['end_at'] ?? ''));
        if ($baseStart === false || $baseEnd === false) {
            return $this->error('No se pudo resolver el rango de la cita.', 422);
        }

        $currentMinutes = max(5, (int) round(($baseEnd - $baseStart) / 60));
        $newMinutes = max(5, $currentMinutes + $deltaMinutes);
        $newEnd = $baseStart + ($newMinutes * 60);

        $conflict = $this->findAppointmentOverlap(
            date('Y-m-d', $baseStart),
            $baseStart,
            $newEnd,
            $id
        );
        if ($conflict) {
            return $this->error('Lo sentimos, este horario ya no está disponible.', 422, [
                'conflict_appointment_id' => (int) ($conflict['id'] ?? 0),
            ]);
        }

        try {
            $upd = $this->pdo->prepare('
                UPDATE mod_booking_appointments
                SET duration_minutes = :duration_minutes,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $upd->execute([
                ':id' => $id,
                ':duration_minutes' => $newMinutes,
            ]);

            $this->projector()->syncLegacyAppointment($id);
            $updated = $this->fetchAppointmentDetail($id);
            $this->notifyAppointment((array) ($updated['data'] ?? []), 'reprogramada');

            return $this->success([
                'id' => $id,
                'appointment' => $updated['data'] ?? ['id' => $id],
            ], 'Cita redimensionada');
        } catch (Throwable $e) {
            error_log('booking resize appointment error: ' . $e->getMessage());
            return $this->error('No se pudo redimensionar la cita.', 500);
        }
    }

    public function availableSlots(string $date, int $serviceId, int $partySize = 1, int $preferredGroupId = 0): array
    {
        $this->ensureCoreProjection();
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $serviceId <= 0) {
            return $this->error('Datos inválidos.', 422);
        }
        $partySize = max(1, $partySize);

        $schedule = $this->resolveServiceSchedule($serviceId);
        $workDays = $this->normalizeWorkDays((string) ($schedule['work_days'] ?? '1,2,3,4,5'));
        $dayOfWeek = (int) date('N', strtotime($date));
        if (!in_array($dayOfWeek, $workDays, true)) {
            return $this->success(['slots' => []]);
        }

        $duration = $this->resolveServiceDuration($serviceId, true);
        if ($duration <= 0) {
            return $this->error('Servicio no disponible.', 422);
        }

        $existing = $this->fetchDailyBusyAppointments($date);
        $startTime = strtotime($date . ' ' . ((string) ($schedule['start_time'] ?? '09:00:00')));
        $endTime = strtotime($date . ' ' . ((string) ($schedule['end_time'] ?? '18:00:00')));
        $now = time();
        if ($startTime === false || $endTime === false || $endTime <= $startTime) {
            return $this->error('Configuración horaria inválida.', 422);
        }

        $slots = [];
        $currentTime = $startTime;
        while (($currentTime + ($duration * 60)) <= $endTime) {
            if ($currentTime > $now + 3600) {
                $slotStart = $currentTime;
                $slotEnd = $currentTime + ($duration * 60);
                $isAvailable = $this->slotAvailableForProfile($date, $slotStart, $slotEnd, $existing, $partySize, $preferredGroupId);
                if ($isAvailable) {
                    $slots[] = date('H:i', $slotStart);
                }
            }
            $currentTime += 1800;
        }

        return $this->success([
            'date' => $date,
            'service_id' => $serviceId,
            'slots' => array_values(array_unique($slots)),
        ]);
    }

    private function fetchService(int $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT
                bs.id,
                bs.legacy_service_id,
                bs.profile_code,
                bs.schedule_id,
                sch.name AS schedule_name,
                bs.name,
                bs.description,
                bs.duration_minutes,
                bs.price,
                bs.is_active,
                bs.sort_order,
                bs.meeting_channel,
                bs.meeting_link,
                bs.created_at,
                bs.updated_at
            FROM booking_services bs
            LEFT JOIN booking_schedules sch ON sch.id = bs.schedule_id
            WHERE bs.id = :id OR bs.legacy_service_id = :legacy_service_id
            LIMIT 1
        ');
        $stmt->execute([':id' => $id, ':legacy_service_id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        return $row ?: null;
    }

    private function normalizeAppointmentPayload(array $payload, int $ignoreAppointmentId = 0, bool $publicMode = false, array $current = []): array
    {
        $serviceId = (int) ($payload['service_id'] ?? ($current['service_id'] ?? 0));
        $date = trim((string) ($payload['date'] ?? $payload['appointment_date'] ?? ($current['appointment_date'] ?? '')));
        $time = trim((string) ($payload['time'] ?? $payload['appointment_time'] ?? ($current['appointment_time'] ?? '')));
        $status = strtolower(trim((string) ($payload['status'] ?? ($current['status'] ?? ($publicMode ? 'confirmed' : 'confirmed')))));
        $clientId = (int) ($payload['client_id'] ?? ($current['client_id'] ?? 0));
        $guestName = trim((string) ($payload['guest_name'] ?? $payload['name'] ?? ($current['guest_name'] ?? '')));
        $guestEmail = trim((string) ($payload['guest_email'] ?? $payload['email'] ?? ($current['guest_email'] ?? '')));
        $guestPhone = trim((string) ($payload['guest_phone'] ?? $payload['phone'] ?? ($current['guest_phone'] ?? '')));
        $notes = trim((string) ($payload['notes'] ?? ($current['notes'] ?? '')));
        $partySize = max(1, (int) ($payload['party_size'] ?? ($current['party_size'] ?? 1)));
        $preferredGroupId = max(0, (int) ($payload['preferred_group_id'] ?? $payload['group_id'] ?? ($current['preferred_group_id'] ?? 0)));
        $meetingLinkRaw = array_key_exists('meeting_link', $payload)
            ? (string) ($payload['meeting_link'] ?? '')
            : (string) ($current['meeting_link'] ?? '');
        $meetingChannelRaw = array_key_exists('meeting_channel', $payload)
            ? (string) ($payload['meeting_channel'] ?? '')
            : (string) ($current['meeting_channel'] ?? '');
        $reminderWindows = $this->normalizeReminderWindows((string) ($payload['reminder_windows'] ?? ($current['reminder_windows'] ?? '1d,1h')));
        $reminderTargets = $this->normalizeReminderTargets((string) ($payload['reminder_targets'] ?? ($current['reminder_targets'] ?? 'booking_staff,guest')));

        if ($serviceId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->error('Servicio y fecha son obligatorios.', 422);
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
            return $this->error('La hora indicada no es válida.', 422);
        }
        if (!in_array($status, ['pending', 'confirmed', 'rejected', 'completed', 'cancelled'], true)) {
            return $this->error('Estado de cita no válido.', 422);
        }

        $client = $clientId > 0 ? $this->fetchClient($clientId) : null;
        if ($client) {
            if ($guestName === '') {
                $guestName = trim((string) ($client['name'] ?? ''));
            }
            if ($guestEmail === '') {
                $guestEmail = trim((string) ($client['email'] ?? ''));
            }
            if ($guestPhone === '') {
                $guestPhone = trim((string) ($client['phone'] ?? ''));
            }
        }

        if ($guestEmail !== '' && $clientId <= 0) {
            $linkedClientId = $this->resolveClientIdByEmail($guestEmail);
            if ($linkedClientId > 0) {
                $clientId = $linkedClientId;
            }
        }

        if ($guestName === '' || $guestEmail === '') {
            return $this->error('Nombre y email son obligatorios para la cita.', 422);
        }
        if (!filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
            return $this->error('Email inválido.', 422);
        }

        $coreServiceId = $this->resolveCoreServiceId($serviceId);
        $legacyServiceId = $this->resolveLegacyServiceId($serviceId);
        if ($coreServiceId <= 0 || $legacyServiceId <= 0) {
            return $this->error('Servicio no disponible.', 422);
        }

        $serviceDefaults = $this->fetchService($coreServiceId) ?: [];
        if (!array_key_exists('meeting_link', $payload) && trim($meetingLinkRaw) === '') {
            $meetingLinkRaw = (string) ($serviceDefaults['meeting_link'] ?? '');
        }
        if (!array_key_exists('meeting_channel', $payload) && trim($meetingChannelRaw) === '') {
            $meetingChannelRaw = (string) ($serviceDefaults['meeting_channel'] ?? '');
        }
        $meetingLink = $this->normalizeMeetingLink($meetingLinkRaw);
        if ($meetingLinkRaw !== '' && $meetingLink === null) {
            return $this->error('El enlace de videollamada no es válido.', 422);
        }
        $meetingChannel = $this->normalizeMeetingChannel($meetingChannelRaw, $meetingLink ?? '');
        $duration = (int) ($payload['duration_minutes'] ?? 0);
        if ($duration <= 0) {
            $duration = $this->resolveServiceDuration($coreServiceId, $publicMode);
        }
        if ($duration <= 0) {
            return $this->error('Servicio no disponible.', 422);
        }

        $timeFull = strlen($time) === 5 ? $time . ':00' : $time;
        $startTs = strtotime($date . ' ' . $timeFull);
        if ($startTs === false) {
            return $this->error('No se pudo interpretar la fecha/hora de la cita.', 422);
        }
        $endTs = $startTs + ($duration * 60);

        if ($status !== 'cancelled' && $status !== 'completed') {
            $schedule = $this->resolveServiceSchedule($coreServiceId);
            $workDays = $this->normalizeWorkDays((string) ($schedule['work_days'] ?? '1,2,3,4,5'));
            $dayOfWeek = (int) date('N', strtotime($date));
            if (!in_array($dayOfWeek, $workDays, true)) {
                return $this->error('El servicio no atiende reservas ese día.', 422);
            }
            $scheduleStartTs = strtotime($date . ' ' . ((string) ($schedule['start_time'] ?? '09:00:00')));
            $scheduleEndTs = strtotime($date . ' ' . ((string) ($schedule['end_time'] ?? '18:00:00')));
            if ($scheduleStartTs === false || $scheduleEndTs === false || $scheduleEndTs <= $scheduleStartTs) {
                return $this->error('Configuración horaria inválida para este servicio.', 422);
            }
            if ($startTs < $scheduleStartTs || $endTs > $scheduleEndTs) {
                return $this->error('El horario indicado está fuera de la disponibilidad del servicio.', 422);
            }

            if ($this->activeProfileCode() === 'restaurant' && $this->bookingResourceColumnReady()) {
                $blockConflict = $this->findBookingBlockOverlap($date, $startTs, $endTs);
                if ($blockConflict) {
                    return $this->error('Lo sentimos, este horario está bloqueado operativamente.', 422, [
                        'conflict_appointment_id' => (int) ($blockConflict['id'] ?? 0),
                    ]);
                }
                $resourceIds = $this->findAvailableRestaurantResourceAssignment($date, $startTs, $endTs, $partySize, $ignoreAppointmentId, $preferredGroupId);
                if ($resourceIds === []) {
                    return $this->error('No queda ninguna mesa disponible para ese horario y número de comensales.', 422);
                }
            } else {
                $conflict = $this->findAppointmentOverlap($date, $startTs, $endTs, $ignoreAppointmentId);
                if ($conflict) {
                    return $this->error('Lo sentimos, este horario ya no está disponible.', 422, [
                        'conflict_appointment_id' => (int) ($conflict['id'] ?? 0),
                    ]);
                }
            }
        }

        return $this->success([
            'service_id' => $coreServiceId,
            'legacy_service_id' => $legacyServiceId,
            'client_id' => $clientId > 0 ? $clientId : null,
            'guest_name' => $guestName,
            'guest_email' => $guestEmail,
            'guest_phone' => $guestPhone,
            'appointment_date' => $date,
            'appointment_time' => $timeFull,
            'duration_minutes' => $duration,
            'status' => $status,
            'notes' => $notes,
            'party_size' => $partySize,
            'preferred_group_id' => $preferredGroupId,
            'profile_code' => $this->activeProfileCode(),
            'meeting_channel' => $meetingChannel,
            'meeting_link' => $meetingLink,
            'reminder_windows' => $reminderWindows,
            'reminder_targets' => $reminderTargets,
        ]);
    }

    private function fetchClient(int $clientId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, email, phone FROM clients WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $clientId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        return $row ?: null;
    }

    private function resolveClientIdByEmail(string $email): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM clients WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => trim($email)]);
        return (int) ($stmt->fetchColumn() ?: 0);
    }

    private function resolveServiceDuration(int $serviceId, bool $activeOnly): int
    {
        if ($serviceId <= 0) {
            return 0;
        }
        $sql = 'SELECT duration_minutes FROM booking_services WHERE id = :id';
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $serviceId]);
        return max(0, (int) ($stmt->fetchColumn() ?: 0));
    }

    private function fetchDailyBusyAppointments(string $date): array
    {
        $dayStart = $date . ' 00:00:00';
        $dayEnd = $date . ' 23:59:59';
        $stmt = $this->pdo->prepare("
            SELECT id, starts_at, ends_at, profile_code, party_size, resource_id
            FROM booking_reservations
            WHERE starts_at <= :day_end_res
              AND ends_at >= :day_start_res
              AND status IN ('pending', 'confirmed')
            UNION ALL
            SELECT id, start_at AS starts_at, end_at AS ends_at, 'generic' AS profile_code, 1 AS party_size, NULL AS resource_id
            FROM core_calendar_events
            WHERE start_at <= :day_end_blk
              AND end_at >= :day_start_blk
              AND event_type = 'booking_block'
              AND status = 'active'
        ");
        $stmt->execute([
            ':day_start_res' => $dayStart,
            ':day_end_res' => $dayEnd,
            ':day_start_blk' => $dayStart,
            ':day_end_blk' => $dayEnd,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function findAppointmentOverlap(string $date, int $startTs, int $endTs, int $ignoreId = 0): ?array
    {
        $dayStart = $date . ' 00:00:00';
        $dayEnd = $date . ' 23:59:59';
        $stmt = $this->pdo->prepare("
            SELECT id, starts_at, ends_at
            FROM (
                SELECT legacy_appointment_id AS id, starts_at, ends_at
                FROM booking_reservations
                WHERE starts_at <= :day_end_res
                  AND ends_at >= :day_start_res
                  AND status IN ('pending', 'confirmed')
                  AND (:ignore_id_threshold <= 0 OR legacy_appointment_id <> :ignore_id_value)
                UNION ALL
                SELECT id, start_at AS starts_at, end_at AS ends_at
                FROM core_calendar_events
                WHERE start_at <= :day_end_blk
                  AND end_at >= :day_start_blk
                  AND event_type = 'booking_block'
                  AND status = 'active'
            ) busy_ranges
            ORDER BY starts_at ASC, id ASC
        ");
        $stmt->execute([
            ':day_start_res' => $dayStart,
            ':day_end_res' => $dayEnd,
            ':day_start_blk' => $dayStart,
            ':day_end_blk' => $dayEnd,
            ':ignore_id_threshold' => $ignoreId,
            ':ignore_id_value' => $ignoreId,
        ]);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $aptStart = strtotime((string) ($row['starts_at'] ?? ''));
            if ($aptStart === false) {
                continue;
            }
            $aptEnd = strtotime((string) ($row['ends_at'] ?? ''));
            if ($aptEnd === false || $aptEnd <= $aptStart) {
                $aptEnd = $aptStart + 1800;
            }
            if ($startTs < $aptEnd && $endTs > $aptStart) {
                return $row;
            }
        }
        return null;
    }

    private function findBookingBlockOverlap(string $date, int $startTs, int $endTs): ?array
    {
        $dayStart = $date . ' 00:00:00';
        $dayEnd = $date . ' 23:59:59';
        $stmt = $this->pdo->prepare("
            SELECT id, start_at AS starts_at, end_at AS ends_at
            FROM core_calendar_events
            WHERE start_at <= :day_end
              AND end_at >= :day_start
              AND event_type = 'booking_block'
              AND status = 'active'
            ORDER BY start_at ASC, id ASC
        ");
        $stmt->execute([
            ':day_start' => $dayStart,
            ':day_end' => $dayEnd,
        ]);
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $aptStart = strtotime((string) ($row['starts_at'] ?? ''));
            if ($aptStart === false) {
                continue;
            }
            $aptEnd = strtotime((string) ($row['ends_at'] ?? ''));
            if ($aptEnd === false || $aptEnd <= $aptStart) {
                $aptEnd = $aptStart + 1800;
            }
            if ($startTs < $aptEnd && $endTs > $aptStart) {
                return $row;
            }
        }
        return null;
    }

    private function serializeAppointment(array $row): array
    {
        $startRaw = trim((string) ($row['starts_at_db'] ?? ''));
        $endRaw = trim((string) ($row['ends_at_db'] ?? ''));
        $startTs = $startRaw !== '' ? strtotime($startRaw) : false;
        $endTs = $endRaw !== '' ? strtotime($endRaw) : false;
        if ($startTs === false) {
            $date = trim((string) ($row['appointment_date'] ?? ''));
            $time = trim((string) ($row['appointment_time'] ?? ''));
            $startTs = strtotime($date . ' ' . $time);
        } else {
            $date = date('Y-m-d', $startTs);
            $time = date('H:i:s', $startTs);
        }
        $duration = max(5, (int) ($row['duration_minutes'] ?? (($startTs !== false && $endTs !== false && $endTs > $startTs) ? round(($endTs - $startTs) / 60) : 30)));
        if ($endTs === false && $startTs !== false) {
            $endTs = $startTs + ($duration * 60);
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'service_id' => (int) ($row['service_id'] ?? 0),
            'service_name' => (string) ($row['service_name'] ?? ''),
            'service_description' => (string) ($row['service_description'] ?? ''),
            'service_price' => isset($row['service_price']) ? (float) $row['service_price'] : null,
            'client_id' => (int) ($row['client_id'] ?? 0),
            'client_name' => (string) ($row['client_name'] ?? ''),
            'client_email' => (string) ($row['client_email'] ?? ''),
            'client_phone' => (string) ($row['client_phone'] ?? ''),
            'prospect_id' => (int) ($row['prospect_id'] ?? 0),
            'prospect_name' => (string) ($row['prospect_name'] ?? ''),
            'prospect_email' => (string) ($row['prospect_email'] ?? ''),
            'prospect_phone' => (string) ($row['prospect_phone'] ?? ''),
            'guest_name' => (string) ($row['guest_name'] ?? ''),
            'guest_email' => (string) ($row['guest_email'] ?? ''),
            'guest_phone' => (string) ($row['guest_phone'] ?? ''),
            'profile_code' => (string) ($row['profile_code'] ?? 'generic'),
            'party_size' => max(1, (int) ($row['party_size'] ?? 1)),
            'appointment_date' => $date,
            'appointment_time' => $time,
            'duration_minutes' => $duration,
            'status' => (string) ($row['status'] ?? 'pending'),
            'notes' => (string) ($row['notes'] ?? ''),
            'start_at' => $startTs !== false ? date(DATE_ATOM, $startTs) : null,
            'end_at' => $endTs !== false ? date(DATE_ATOM, $endTs) : null,
            'reservation_id' => (int) ($row['reservation_id'] ?? 0),
            'calendar_event_id' => (int) ($row['calendar_event_id'] ?? 0),
            'calendar_ref' => 'booking:' . (int) ($row['id'] ?? 0),
            'source' => 'booking',
            'entity_type' => 'booking_appointment',
            'resource_id' => isset($row['resource_id']) ? (int) ($row['resource_id'] ?? 0) : 0,
            'resource_name' => (string) ($row['resource_name'] ?? ''),
            'resource_group_id' => isset($row['resource_group_id']) ? (int) ($row['resource_group_id'] ?? 0) : 0,
            'resource_group_name' => (string) ($row['resource_group_name'] ?? ''),
            'resource_bundle_ids' => $this->reservationBundleIds((int) ($row['reservation_id'] ?? 0)),
            'resource_bundle_names' => $this->resourceNamesByIds($this->reservationBundleIds((int) ($row['reservation_id'] ?? 0))),
            'restaurant_turnover_minutes' => $this->activeProfileCode() === 'restaurant' ? $this->restaurantTurnoverMinutes() : 0,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'legacy_service_id' => (int) ($row['legacy_service_id'] ?? 0),
            'meeting_channel' => (string) ($row['meeting_channel'] ?? ''),
            'meeting_link' => $this->normalizeMeetingLink((string) ($row['meeting_link'] ?? '')),
            'reminder_windows' => trim((string) ($row['reminder_windows'] ?? '')) ?: '1d,1h',
            'reminder_targets' => trim((string) ($row['reminder_targets'] ?? '')) ?: 'booking_staff,guest',
        ];
    }

    private function bookingResourceColumnReady(): bool
    {
        if (!function_exists('table_exists') || !function_exists('column_exists')) {
            return false;
        }
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        return \table_exists($this->pdo, $driver, 'booking_resources')
            && \table_exists($this->pdo, $driver, 'booking_resource_groups')
            && \column_exists($this->pdo, $driver, 'booking_reservations', 'resource_id');
    }

    private function slotAvailableForProfile(string $date, int $slotStart, int $slotEnd, array $existing, int $partySize, int $preferredGroupId = 0): bool
    {
        if ($this->activeProfileCode() !== 'restaurant' || !$this->bookingResourceColumnReady()) {
            foreach ($existing as $apt) {
                $aptStart = strtotime((string) ($apt['starts_at'] ?? ''));
                if ($aptStart === false) {
                    continue;
                }
                $aptEnd = strtotime((string) ($apt['ends_at'] ?? ''));
                if ($aptEnd === false || $aptEnd <= $aptStart) {
                    $aptEnd = $aptStart + 1800;
                }
                if ($slotStart < $aptEnd && $slotEnd > $aptStart) {
                    return false;
                }
            }
            return true;
        }

        return $this->findAvailableRestaurantResourceAssignment($date, $slotStart, $slotEnd, $partySize, 0, $preferredGroupId) !== [];
    }

    private function autoAssignRestaurantResource(int $legacyAppointmentId, array $data): void
    {
        if ($legacyAppointmentId <= 0 || $this->activeProfileCode() !== 'restaurant' || !$this->bookingResourceColumnReady()) {
            return;
        }

        $date = (string) ($data['appointment_date'] ?? '');
        $time = (string) ($data['appointment_time'] ?? '');
        $duration = max(5, (int) ($data['duration_minutes'] ?? 30));
        $partySize = max(1, (int) ($data['party_size'] ?? 1));
        $startTs = strtotime($date . ' ' . $time);
        if ($startTs === false) {
            return;
        }
        $endTs = $startTs + ($duration * 60);

        $resourceIds = $this->findAvailableRestaurantResourceAssignment(
            $date,
            $startTs,
            $endTs,
            $partySize,
            $legacyAppointmentId,
            max(0, (int) ($data['preferred_group_id'] ?? 0))
        );
        try {
            $stmt = $this->pdo->prepare('
                UPDATE booking_reservations
                SET resource_id = :resource_id,
                    updated_at = CURRENT_TIMESTAMP
                WHERE legacy_appointment_id = :legacy_appointment_id
            ');
            $stmt->execute([
                ':legacy_appointment_id' => $legacyAppointmentId,
                ':resource_id' => isset($resourceIds[0]) ? (int) $resourceIds[0] : null,
            ]);
            $reservationStmt = $this->pdo->prepare('SELECT id FROM booking_reservations WHERE legacy_appointment_id = :legacy_appointment_id LIMIT 1');
            $reservationStmt->execute([':legacy_appointment_id' => $legacyAppointmentId]);
            $reservationId = (int) ($reservationStmt->fetchColumn() ?: 0);
            if ($reservationId > 0) {
                $bundleValue = count($resourceIds) > 1 ? implode(',', array_map('intval', $resourceIds)) : null;
                $this->upsertReservationMeta($reservationId, 'resource_bundle_ids', $bundleValue);
            }
        } catch (Throwable $e) {
            error_log('booking auto assign resource error: ' . $e->getMessage());
        }
    }

    private function findAvailableRestaurantResourceAssignment(string $date, int $slotStart, int $slotEnd, int $partySize, int $ignoreLegacyAppointmentId, int $preferredGroupId = 0): array
    {
        if (!$this->bookingResourceColumnReady()) {
            return [];
        }
        $bufferMinutes = $this->restaurantTurnoverMinutes();

        $resourceStmt = $this->pdo->prepare("
            SELECT id, capacity, group_id, sort_order
            FROM booking_resources
            WHERE profile_code = 'restaurant'
              AND is_active = 1
              AND status = 'available'
            ORDER BY capacity ASC, sort_order ASC, id ASC
        ");
        $resourceStmt->execute();
        $resources = $resourceStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($resources === []) {
            return [];
        }

        $overlapStmt = $this->pdo->prepare("
            SELECT id AS reservation_id, legacy_appointment_id, resource_id
            FROM booking_reservations
            WHERE profile_code = 'restaurant'
              AND DATE(starts_at) = :date
              AND status IN ('pending', 'confirmed')
              AND (:ignore_id <= 0 OR legacy_appointment_id <> :ignore_id)
              AND starts_at < :slot_end_with_buffer
              AND ends_at > :slot_start_with_buffer
        ");
        $overlapStmt->execute([
            ':date' => $date,
            ':ignore_id' => $ignoreLegacyAppointmentId,
            ':slot_start_with_buffer' => date('Y-m-d H:i:s', $slotStart - ($bufferMinutes * 60)),
            ':slot_end_with_buffer' => date('Y-m-d H:i:s', $slotEnd + ($bufferMinutes * 60)),
        ]);
        $overlaps = $overlapStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $blockedIds = [];
        $unassignedCount = 0;
        $reservationIds = [];
        foreach ($overlaps as $overlap) {
            $reservationId = (int) ($overlap['reservation_id'] ?? 0);
            if ($reservationId > 0) {
                $reservationIds[] = $reservationId;
            }
            $resourceId = (int) ($overlap['resource_id'] ?? 0);
            if ($resourceId > 0) {
                $blockedIds[$resourceId] = true;
            } else {
                $unassignedCount++;
            }
        }

        foreach ($this->reservationBundleMap($reservationIds) as $bundleIds) {
            foreach ($bundleIds as $bundleId) {
                if ($bundleId > 0) {
                    $blockedIds[$bundleId] = true;
                }
            }
        }

        $freeResources = [];
        foreach ($resources as $resource) {
            $resourceId = (int) ($resource['id'] ?? 0);
            if ($resourceId > 0 && !isset($blockedIds[$resourceId])) {
                $freeResources[] = [
                    'id' => $resourceId,
                    'capacity' => max(1, (int) ($resource['capacity'] ?? 1)),
                    'group_id' => (int) ($resource['group_id'] ?? 0),
                    'sort_order' => (int) ($resource['sort_order'] ?? 100),
                ];
            }
        }

        if ($freeResources === []) {
            return [];
        }

        if ($unassignedCount > 0) {
            usort($freeResources, static fn(array $a, array $b): int => (($a['capacity'] <=> $b['capacity']) ?: ($a['sort_order'] <=> $b['sort_order']) ?: ($a['id'] <=> $b['id'])));
            $freeResources = array_slice($freeResources, $unassignedCount);
        }

        $preferred = [];
        $fallback = [];
        foreach ($freeResources as $resource) {
            if ($preferredGroupId > 0 && (int) ($resource['group_id'] ?? 0) === $preferredGroupId) {
                $preferred[] = $resource;
            } else {
                $fallback[] = $resource;
            }
        }

        $assignment = $this->bestRestaurantAssignment($preferred, $partySize);
        if ($assignment !== []) {
            return $assignment;
        }

        return $this->bestRestaurantAssignment($fallback, $partySize);
    }

    private function applyReservationPreferenceMeta(int $legacyAppointmentId, array $data): void
    {
        if ($legacyAppointmentId <= 0) {
            return;
        }

        $preferredGroupId = max(0, (int) ($data['preferred_group_id'] ?? 0));
        try {
            $reservationStmt = $this->pdo->prepare('SELECT id FROM booking_reservations WHERE legacy_appointment_id = :legacy_appointment_id LIMIT 1');
            $reservationStmt->execute([':legacy_appointment_id' => $legacyAppointmentId]);
            $reservationId = (int) ($reservationStmt->fetchColumn() ?: 0);
            if ($reservationId <= 0) {
                return;
            }

            $this->upsertReservationMeta($reservationId, 'preferred_group_id', $preferredGroupId > 0 ? (string) $preferredGroupId : null);
        } catch (Throwable $e) {
            error_log('booking apply reservation preference meta error: ' . $e->getMessage());
        }
    }

    private function upsertReservationMeta(int $reservationId, string $metaKey, ?string $metaValue): void
    {
        if ($reservationId <= 0 || $metaKey === '') {
            return;
        }

        $metaStmt = $this->pdo->prepare('SELECT id FROM booking_reservation_meta WHERE reservation_id = :reservation_id AND meta_key = :meta_key LIMIT 1');
        $metaStmt->execute([
            ':reservation_id' => $reservationId,
            ':meta_key' => $metaKey,
        ]);
        $metaId = (int) ($metaStmt->fetchColumn() ?: 0);

        if ($metaValue === null || trim($metaValue) === '') {
            if ($metaId > 0) {
                $deleteStmt = $this->pdo->prepare('DELETE FROM booking_reservation_meta WHERE id = :id');
                $deleteStmt->execute([':id' => $metaId]);
            }
            return;
        }

        if ($metaId > 0) {
            $updateStmt = $this->pdo->prepare('
                UPDATE booking_reservation_meta
                SET meta_value = :meta_value,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $updateStmt->execute([
                ':id' => $metaId,
                ':meta_value' => $metaValue,
            ]);
            return;
        }

        $insertStmt = $this->pdo->prepare('
            INSERT INTO booking_reservation_meta (reservation_id, meta_key, meta_value, created_at, updated_at)
            VALUES (:reservation_id, :meta_key, :meta_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ');
        $insertStmt->execute([
            ':reservation_id' => $reservationId,
            ':meta_key' => $metaKey,
            ':meta_value' => $metaValue,
        ]);
    }

    /** @param array<int, array{id:int,capacity:int,group_id:int,sort_order:int}> $resources */
    private function bestRestaurantAssignment(array $resources, int $partySize): array
    {
        if ($resources === []) {
            return [];
        }

        usort($resources, static fn(array $a, array $b): int => (($a['capacity'] <=> $b['capacity']) ?: ($a['sort_order'] <=> $b['sort_order']) ?: ($a['id'] <=> $b['id'])));

        foreach ($resources as $resource) {
            if ((int) ($resource['capacity'] ?? 0) >= $partySize) {
                return [(int) $resource['id']];
            }
        }

        $byGroup = [];
        foreach ($resources as $resource) {
            $groupId = (int) ($resource['group_id'] ?? 0);
            $byGroup[$groupId][] = $resource;
        }

        $bestIds = [];
        $bestWaste = PHP_INT_MAX;
        $bestCount = PHP_INT_MAX;
        foreach ($byGroup as $groupResources) {
            $capacitySum = 0;
            $candidateIds = [];
            foreach ($groupResources as $resource) {
                $capacitySum += max(1, (int) ($resource['capacity'] ?? 1));
                $candidateIds[] = (int) ($resource['id'] ?? 0);
                if ($capacitySum >= $partySize) {
                    $waste = $capacitySum - $partySize;
                    $count = count($candidateIds);
                    if ($waste < $bestWaste || ($waste === $bestWaste && $count < $bestCount)) {
                        $bestWaste = $waste;
                        $bestCount = $count;
                        $bestIds = $candidateIds;
                    }
                    break;
                }
            }
        }

        return $bestIds;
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
            $ids = array_values(array_filter(array_map('intval', preg_split('/[\s,;]+/u', $raw) ?: []), static fn(int $id): bool => $id > 0));
            if ($ids !== []) {
                $map[$reservationId] = $ids;
            }
        }
        return $map;
    }

    private function reservationBundleIds(int $reservationId): array
    {
        if ($reservationId <= 0) {
            return [];
        }
        return $this->reservationBundleMap([$reservationId])[$reservationId] ?? [];
    }

    private function resourceNamesByIds(array $resourceIds): array
    {
        $resourceIds = array_values(array_filter(array_map('intval', $resourceIds), static fn(int $id): bool => $id > 0));
        if ($resourceIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($resourceIds), '?'));
        $stmt = $this->pdo->prepare("
            SELECT id, name
            FROM booking_resources
            WHERE id IN ({$placeholders})
            ORDER BY sort_order ASC, id ASC
        ");
        $stmt->execute($resourceIds);
        $names = [];
        foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        }
        return $names;
    }

    private function restaurantTurnoverMinutes(): int
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $minutes = 15;
        try {
            $stmt = $this->pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
            $stmt->execute([':key' => 'booking_restaurant_turnover_minutes']);
            $raw = $stmt->fetchColumn();
            if (is_string($raw) || is_numeric($raw)) {
                $minutes = max(0, min(120, (int) $raw));
            }
        } catch (Throwable) {
        }

        $cached = $minutes;
        return $cached;
    }

    private function applyReservationProfileData(int $legacyAppointmentId, array $data): void
    {
        if ($legacyAppointmentId <= 0) {
            return;
        }

        try {
            $stmt = $this->pdo->prepare('
                UPDATE booking_reservations
                SET profile_code = :profile_code,
                    party_size = :party_size,
                    updated_at = CURRENT_TIMESTAMP
                WHERE legacy_appointment_id = :legacy_appointment_id
            ');
            $stmt->execute([
                ':legacy_appointment_id' => $legacyAppointmentId,
                ':profile_code' => (string) ($data['profile_code'] ?? $this->activeProfileCode()),
                ':party_size' => max(1, (int) ($data['party_size'] ?? 1)),
            ]);
        } catch (Throwable $e) {
            error_log('booking apply reservation profile error: ' . $e->getMessage());
        }
    }

    private function activeProfileCode(): string
    {
        $settings = BookingEngineSettings::load($this->pdo);
        $profile = strtolower(trim((string) ($settings['profile'] ?? 'generic')));
        return $profile !== '' ? $profile : 'generic';
    }

    /**
     * Pareja legacy de un servicio, SIN ADIVINAR.
     *
     * Aqui habia una suposicion que borraba datos: si el servicio del catalogo
     * nuevo no tenia mapeo, se buscaba «una fila legacy con ese mismo numero»
     * y se daba por buena. Como las dos tablas numeran por su cuenta, el
     * numero 3 del catalogo nuevo no tiene nada que ver con el numero 3 del
     * legacy: borrar un servicio sin mapeo borraba OTRO servicio, decia que
     * todo habia ido bien, y el que se queria borrar seguia en la lista.
     *
     * Regla: si el id es de un servicio del catalogo nuevo, su pareja es la
     * que diga el mapeo; si no tiene, NO HAY PAREJA. Solo cuando el id no
     * pertenece al catalogo nuevo se interpreta como id legacy.
     */
    private function resolveLegacyServiceId(int $serviceId): int
    {
        if ($serviceId <= 0) {
            return 0;
        }
        $stmt = $this->pdo->prepare('SELECT legacy_service_id FROM booking_services WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $serviceId]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($fila)) {
            return (int) ($fila['legacy_service_id'] ?? 0);
        }

        $stmtLegacy = $this->pdo->prepare('SELECT id FROM mod_booking_services WHERE id = :id LIMIT 1');
        $stmtLegacy->execute([':id' => $serviceId]);
        return (int) ($stmtLegacy->fetchColumn() ?: 0);
    }

    private function resolveCoreServiceId(int $serviceId): int
    {
        if ($serviceId <= 0) {
            return 0;
        }
        $stmt = $this->pdo->prepare('SELECT id FROM booking_services WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $serviceId]);
        $coreId = (int) ($stmt->fetchColumn() ?: 0);
        if ($coreId > 0) {
            return $coreId;
        }
        $stmtLegacy = $this->pdo->prepare('SELECT id FROM booking_services WHERE legacy_service_id = :legacy_service_id LIMIT 1');
        $stmtLegacy->execute([':legacy_service_id' => $serviceId]);
        return (int) ($stmtLegacy->fetchColumn() ?: 0);
    }

    private function resolveScheduleId(int $scheduleId): int
    {
        if ($scheduleId > 0) {
            $stmt = $this->pdo->prepare('SELECT id FROM booking_schedules WHERE id = :id AND is_active = 1 LIMIT 1');
            $stmt->execute([':id' => $scheduleId]);
            $resolved = (int) ($stmt->fetchColumn() ?: 0);
            if ($resolved > 0) {
                return $resolved;
            }
        }

        return $this->defaultScheduleId();
    }

    private function defaultScheduleId(): int
    {
        try {
            $stmt = $this->pdo->query('SELECT id FROM booking_schedules WHERE is_default = 1 AND is_active = 1 ORDER BY id ASC LIMIT 1');
            $id = (int) ($stmt ? ($stmt->fetchColumn() ?: 0) : 0);
            if ($id > 0) {
                return $id;
            }

            $fallback = $this->pdo->query('SELECT id FROM booking_schedules WHERE is_active = 1 ORDER BY id ASC LIMIT 1');
            return (int) ($fallback ? ($fallback->fetchColumn() ?: 0) : 0);
        } catch (Throwable) {
            return 0;
        }
    }

    private function syncLegacySettingsFromDefaultSchedule(): void
    {
        try {
            $schedule = $this->pdo->query('
                SELECT work_days, start_time, end_time, timezone
                FROM booking_schedules
                WHERE is_default = 1 AND is_active = 1
                ORDER BY id ASC
                LIMIT 1
            ')->fetch(PDO::FETCH_ASSOC);
            if (!$schedule) {
                return;
            }

            $exists = (int) ($this->pdo->query('SELECT COUNT(*) FROM mod_booking_settings')->fetchColumn() ?: 0) > 0;
            $params = [
                ':work_days' => (string) $schedule['work_days'],
                ':start_time' => (string) $schedule['start_time'],
                ':end_time' => (string) $schedule['end_time'],
                ':timezone' => (string) $schedule['timezone'],
            ];
            if ($exists) {
                $statement = $this->pdo->prepare('
                    UPDATE mod_booking_settings
                    SET work_days = :work_days,
                        start_time = :start_time,
                        end_time = :end_time,
                        timezone = :timezone
                ');
            } else {
                $statement = $this->pdo->prepare('
                    INSERT INTO mod_booking_settings (work_days, start_time, end_time, timezone)
                    VALUES (:work_days, :start_time, :end_time, :timezone)
                ');
            }
            $statement->execute($params);
        } catch (Throwable $e) {
            error_log('booking schedule legacy sync error: ' . $e->getMessage());
        }
    }

    private function resolveServiceSchedule(int $serviceId): array
    {
        $settingsFallback = (array) ($this->fetchSettings()['data'] ?? []);
        $fallback = [
            'id' => 0,
            'name' => 'Horario general',
            'work_days' => (string) ($settingsFallback['work_days'] ?? '1,2,3,4,5'),
            'start_time' => (string) ($settingsFallback['start_time'] ?? '09:00:00'),
            'end_time' => (string) ($settingsFallback['end_time'] ?? '18:00:00'),
            'timezone' => (string) ($settingsFallback['timezone'] ?? 'Europe/Madrid'),
            'is_default' => 1,
            'is_active' => 1,
        ];

        try {
            $stmt = $this->pdo->prepare('
                SELECT sch.id, sch.name, sch.work_days, sch.start_time, sch.end_time, sch.timezone, sch.is_default, sch.is_active
                FROM booking_services bs
                LEFT JOIN booking_schedules sch ON sch.id = bs.schedule_id
                WHERE (bs.id = :id OR bs.legacy_service_id = :legacy_service_id)
                  AND sch.id IS NOT NULL
                  AND sch.is_active = 1
                LIMIT 1
            ');
            $stmt->execute([':id' => $serviceId, ':legacy_service_id' => $serviceId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($row) {
                return $row;
            }

            $defaultStmt = $this->pdo->query('
                SELECT id, name, work_days, start_time, end_time, timezone, is_default, is_active
                FROM booking_schedules
                WHERE is_default = 1 AND is_active = 1
                ORDER BY id ASC
                LIMIT 1
            ');
            $default = $defaultStmt ? ($defaultStmt->fetch(PDO::FETCH_ASSOC) ?: null) : null;
            if ($default) {
                return $default;
            }
        } catch (Throwable $e) {
            error_log('booking resolve service schedule error: ' . $e->getMessage());
        }

        return $fallback;
    }

    /** @return array<int, array{id:int,name:string,email:string}> */
    private function bookingManagers(): array
    {
        try {
            $stmt = $this->pdo->query("\n                SELECT DISTINCT u.id, u.name, u.email\n                FROM users u\n                LEFT JOIN module_group_access access_rule\n                    ON access_rule.module_slug = 'booking'\n                   AND access_rule.group_id = u.group_id\n                LEFT JOIN module_group_permissions permission_rule\n                    ON permission_rule.module_slug = 'booking'\n                   AND permission_rule.group_id = u.group_id\n                   AND permission_rule.permission_key = 'booking_panel.gestionar'\n                WHERE u.status = 'active'\n                  AND (access_rule.can_access IS NULL OR access_rule.can_access = 1)\n                  AND (permission_rule.is_allowed IS NULL OR permission_rule.is_allowed = 1)\n                ORDER BY u.id ASC\n            ");
            $recipients = [];
            foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                $id = (int) ($row['id'] ?? 0);
                $email = strtolower(trim((string) ($row['email'] ?? '')));
                if ($id <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $recipients[] = [
                    'id' => $id,
                    'name' => trim((string) ($row['name'] ?? 'Equipo')) ?: 'Equipo',
                    'email' => $email,
                ];
            }
            return $recipients;
        } catch (Throwable $e) {
            error_log('booking managers lookup error: ' . $e->getMessage());
            return [];
        }
    }

    private function appointmentWhen(array $appointment): string
    {
        $startAt = trim((string) ($appointment['start_at'] ?? ''));
        $timestamp = $startAt !== '' ? strtotime($startAt) : false;
        return $timestamp === false ? 'Fecha pendiente de confirmar' : date('d/m/Y \a \l\a\s H:i', $timestamp);
    }

    /** @return array<int, array{label:string,value:string}> */
    private function appointmentSummaryRows(array $appointment): array
    {
        $rows = [
            ['label' => 'Servicio', 'value' => trim((string) ($appointment['service_name'] ?? 'Reserva online'))],
            ['label' => 'Fecha y hora', 'value' => $this->appointmentWhen($appointment)],
            ['label' => 'Cliente', 'value' => trim((string) ($appointment['guest_name'] ?? 'Cliente'))],
            ['label' => 'Email', 'value' => trim((string) ($appointment['guest_email'] ?? ''))],
        ];
        $phone = trim((string) ($appointment['guest_phone'] ?? ''));
        if ($phone !== '') {
            $rows[] = ['label' => 'Teléfono', 'value' => $phone];
        }
        $meetingLink = $this->normalizeMeetingLink((string) ($appointment['meeting_link'] ?? ''));
        if ($meetingLink !== null) {
            $rows[] = ['label' => 'Videollamada', 'value' => $meetingLink];
        }
        return array_values(array_filter($rows, static fn(array $row): bool => $row['value'] !== ''));
    }

    private function notifyTenantAboutNewAppointment(array $appointment): void
    {
        $managers = $this->bookingManagers();
        if ($managers === []) {
            return;
        }

        $guestName = trim((string) ($appointment['guest_name'] ?? 'Cliente')) ?: 'Cliente';
        $serviceName = trim((string) ($appointment['service_name'] ?? 'Reserva online')) ?: 'Reserva online';
        $when = $this->appointmentWhen($appointment);
        $href = 'router.php?view=booking_panel';
        $absoluteHref = app_absolute_url($href, $this->pdo);
        $summaryRows = $this->appointmentSummaryRows($appointment);

        foreach ($managers as $manager) {
            try {
                core_notify(
                    (int) $manager['id'],
                    sprintf('Nueva reserva pendiente: %s · %s · %s', $guestName, $serviceName, $when),
                    'info',
                    $href,
                    ['source' => 'booking:pending', 'appointment_id' => (int) ($appointment['id'] ?? 0), 'skip_email' => true]
                );

                $html = system_mail_render($this->pdo, [
                    'eyebrow' => 'Nueva reserva online',
                    'title' => 'Tienes una reserva pendiente',
                    'lead' => 'Un cliente ha solicitado una reserva. Revísala y confirma o rechaza la disponibilidad desde la Agenda.',
                    'accent' => '#2563eb',
                    'accent_soft' => '#eff6ff',
                    'cta_label' => 'Abrir Agenda',
                    'cta_url' => $absoluteHref,
                    'summary_rows' => $summaryRows,
                    'badges' => ['Pendiente de confirmación'],
                    'footer_text' => 'Este aviso se ha generado desde las reservas online de tu CRM.',
                ]);
                smtp_mailer_transactional_send(
                    $this->pdo,
                    (string) $manager['email'],
                    '[' . APP_NAME . '] Nueva reserva pendiente: ' . $guestName,
                    "Nueva reserva pendiente.\n\nCliente: {$guestName}\nServicio: {$serviceName}\nFecha: {$when}\n\nGestionar: {$absoluteHref}",
                    $html,
                    (string) $manager['name'],
                    [],
                    5
                );
            } catch (Throwable $e) {
                error_log('booking tenant notification warning: ' . $e->getMessage());
            }
        }
    }

    private function notifyAppointmentStatusChange(array $appointment, string $status): void
    {
        $email = strtolower(trim((string) ($appointment['guest_email'] ?? '')));
        $labels = ['confirmed' => 'Reservada', 'rejected' => 'Rechazada', 'cancelled' => 'Cancelada'];
        $label = $labels[$status] ?? 'Actualizada';
        $accepted = $status === 'confirmed';
        $cancelled = $status === 'cancelled';
        $name = trim((string) ($appointment['guest_name'] ?? '')) ?: 'Cliente';
        $serviceName = trim((string) ($appointment['service_name'] ?? 'Reserva')) ?: 'Reserva';
        $when = $this->appointmentWhen($appointment);
        $meetingLink = $this->normalizeMeetingLink((string) ($appointment['meeting_link'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
            $html = system_mail_render($this->pdo, [
                'eyebrow' => 'Estado de tu reserva',
                'title' => $accepted ? '¡Tu reserva está confirmada!' : ($cancelled ? 'Tu reserva ha sido cancelada' : 'Tu reserva ha sido rechazada'),
                'lead' => $accepted ? 'Ya está todo preparado. Te esperamos en la fecha y hora indicadas.' : ($cancelled ? 'La reserva que estaba confirmada ha sido cancelada. Contacta con el equipo si necesitas una alternativa.' : 'El equipo no ha podido confirmar esta solicitud. Si lo necesitas, contacta con nosotros para buscar otra opción.'),
                'accent' => $accepted ? '#16a34a' : '#dc2626',
                'accent_soft' => $accepted ? '#f0fdf4' : '#fef2f2',
                'summary_rows' => $this->appointmentSummaryRows($appointment),
                'badges' => [$label],
                'cta_label' => $accepted && $meetingLink !== null ? 'Entrar en videollamada' : null,
                'cta_url' => $accepted && $meetingLink !== null ? $meetingLink : null,
                'footer_text' => $accepted ? 'Gracias por confiar en nosotros. Si necesitas cualquier cambio, ponte en contacto con el equipo.' : 'Sentimos las molestias. El equipo estará encantado de ayudarte.',
            ]);
            smtp_mailer_transactional_send(
                $this->pdo,
                $email,
                '[' . APP_NAME . '] Reserva ' . strtolower($label) . ': ' . $serviceName,
                "Estado de la reserva: {$label}.\n\nServicio: {$serviceName}\nFecha: {$when}" . ($meetingLink !== null ? "\nVideollamada: {$meetingLink}" : ''),
                $html,
                $name,
                [],
                5
            );
            } catch (Throwable $e) {
                error_log('booking guest decision notification warning: ' . $e->getMessage());
            }
        }

        foreach ($this->bookingManagers() as $manager) {
            if ((string) $manager['email'] === $email) {
                continue;
            }
            try {
                $html = system_mail_render($this->pdo, [
                    'eyebrow' => 'Reserva actualizada',
                    'title' => 'Reserva ' . strtolower($label),
                    'lead' => sprintf('La reserva de %s ha pasado a estado %s.', $name, $label),
                    'accent' => $accepted ? '#16a34a' : '#dc2626',
                    'accent_soft' => $accepted ? '#f0fdf4' : '#fef2f2',
                    'summary_rows' => $this->appointmentSummaryRows($appointment),
                    'badges' => [$label],
                    'cta_label' => $meetingLink !== null ? 'Entrar en videollamada' : 'Abrir Agenda',
                    'cta_url' => $meetingLink !== null ? $meetingLink : app_absolute_url('router.php?view=booking_panel', $this->pdo),
                ]);
                smtp_mailer_transactional_send($this->pdo, (string) $manager['email'], '[' . APP_NAME . '] Reserva ' . strtolower($label) . ': ' . $name, "Reserva {$label}: {$name}\nServicio: {$serviceName}\nFecha: {$when}" . ($meetingLink !== null ? "\nVideollamada: {$meetingLink}" : ''), $html, (string) $manager['name'], [], 5);
            } catch (Throwable $e) {
                error_log('booking manager status notification warning: ' . $e->getMessage());
            }
        }
    }

    private function notifyAppointmentDetailsChange(array $appointment): void
    {
        $email = strtolower(trim((string) ($appointment['guest_email'] ?? '')));
        $name = trim((string) ($appointment['guest_name'] ?? '')) ?: 'Cliente';
        $serviceName = trim((string) ($appointment['service_name'] ?? 'Reserva')) ?: 'Reserva';
        $when = $this->appointmentWhen($appointment);
        $meetingLink = $this->normalizeMeetingLink((string) ($appointment['meeting_link'] ?? ''));
        $summaryRows = $this->appointmentSummaryRows($appointment);

        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                $html = system_mail_render($this->pdo, [
                    'eyebrow' => 'Detalles de tu reserva',
                    'title' => 'Tu reserva ha sido actualizada',
                    'lead' => 'Hemos actualizado los detalles de tu cita. Revisa la información antes de la fecha indicada.',
                    'accent' => '#2563eb',
                    'accent_soft' => '#eff6ff',
                    'summary_rows' => $summaryRows,
                    'cta_label' => $meetingLink !== null ? 'Entrar en videollamada' : null,
                    'cta_url' => $meetingLink,
                ]);
                smtp_mailer_transactional_send(
                    $this->pdo,
                    $email,
                    '[' . APP_NAME . '] Detalles actualizados: ' . $serviceName,
                    "Tu reserva ha sido actualizada.\n\nServicio: {$serviceName}\nFecha: {$when}" . ($meetingLink !== null ? "\nVideollamada: {$meetingLink}" : ''),
                    $html,
                    $name,
                    [],
                    5
                );
            } catch (Throwable $e) {
                error_log('booking guest details notification warning: ' . $e->getMessage());
            }
        }

        foreach ($this->bookingManagers() as $manager) {
            if ((string) $manager['email'] === $email) {
                continue;
            }
            try {
                $html = system_mail_render($this->pdo, [
                    'eyebrow' => 'Reserva actualizada',
                    'title' => 'Detalles de reserva actualizados',
                    'lead' => 'Se han actualizado los detalles de la reserva de ' . $name . '.',
                    'accent' => '#2563eb',
                    'accent_soft' => '#eff6ff',
                    'summary_rows' => $summaryRows,
                    'cta_label' => $meetingLink !== null ? 'Entrar en videollamada' : 'Abrir Agenda',
                    'cta_url' => $meetingLink !== null ? $meetingLink : app_absolute_url('router.php?view=booking_panel', $this->pdo),
                ]);
                smtp_mailer_transactional_send(
                    $this->pdo,
                    (string) $manager['email'],
                    '[' . APP_NAME . '] Detalles actualizados: ' . $name,
                    "Reserva actualizada: {$name}\nServicio: {$serviceName}\nFecha: {$when}" . ($meetingLink !== null ? "\nVideollamada: {$meetingLink}" : ''),
                    $html,
                    (string) $manager['name'],
                    [],
                    5
                );
            } catch (Throwable $e) {
                error_log('booking manager details notification warning: ' . $e->getMessage());
            }
        }
    }

    private function notifyAppointment(array $appointment, string $action): void
    {
        try {
            if (($appointment['start_at'] ?? null) === null) {
                return;
            }
            calendar_notify_schedule_change($this->pdo, [
                'title' => trim((string) ($appointment['guest_name'] ?? 'Cita booking')),
                'action' => $action,
                'start_at' => date('Y-m-d H:i:s', strtotime((string) $appointment['start_at'])),
                'end_at' => isset($appointment['end_at']) && $appointment['end_at'] !== null
                    ? date('Y-m-d H:i:s', strtotime((string) $appointment['end_at']))
                    : '',
                'client_id' => (int) ($appointment['client_id'] ?? 0),
                'guest_email' => (string) ($appointment['guest_email'] ?? ''),
                'guest_name' => (string) ($appointment['guest_name'] ?? ''),
                'href' => 'router.php?view=booking_panel',
            ]);
        } catch (Throwable) {
        }
    }

    private function normalizeTime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{2}:\d{2}$/', $value)) {
            return $value . ':00';
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $value)) {
            return $value;
        }
        return null;
    }

    private function normalizeWorkDays(array|string $raw): array
    {
        $items = is_array($raw) ? $raw : (preg_split('/[\s,;]+/u', trim((string) $raw)) ?: []);
        $days = [];
        foreach ($items as $item) {
            $day = (int) $item;
            if ($day >= 1 && $day <= 7) {
                $days[$day] = $day;
            }
        }
        if ($days === []) {
            return [1, 2, 3, 4, 5];
        }
        return array_values($days);
    }

    private function normalizeMeetingLink(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || !filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $value : null;
    }

    private function normalizeMeetingChannel(string $channel, string $link = ''): string
    {
        $channel = strtolower(trim($channel));
        if (in_array($channel, ['presencial', 'online', 'telefono'], true)) {
            return $channel;
        }

        return $this->normalizeMeetingLink($link) !== null ? 'online' : '';
    }

    private function normalizeReminderWindows(string $value): string
    {
        $valid = [];
        foreach (preg_split('/[\s,;]+/u', strtolower(trim($value))) ?: [] as $token) {
            $token = trim((string) $token);
            if (preg_match('/^(\d+)([mhd])$/', $token, $matches) !== 1 || (int) $matches[1] <= 0) {
                continue;
            }
            $valid[$token] = $token;
        }

        return $valid !== [] ? implode(',', array_values($valid)) : '1d,1h';
    }

    private function normalizeReminderTargets(string $value): string
    {
        $allowed = ['owner', 'participants', 'client_staff', 'booking_staff', 'guest'];
        $targets = [];
        foreach (preg_split('/[\s,;]+/u', strtolower(trim($value))) ?: [] as $token) {
            $token = trim((string) $token);
            if (in_array($token, $allowed, true)) {
                $targets[$token] = $token;
            }
        }
        $targets['booking_staff'] = 'booking_staff';
        $targets['guest'] = 'guest';

        return implode(',', array_values($targets));
    }

    private function success(array $data, string $message = 'OK'): array
    {
        return ['ok' => true, 'status' => 200, 'message' => $message, 'data' => $data];
    }

    private function projector(): BookingReservationProjector
    {
        if ($this->projector === null) {
            $this->projector = new BookingReservationProjector($this->pdo);
        }

        return $this->projector;
    }

    private function commercialLinker(): BookingCommercialLinker
    {
        if ($this->commercialLinker === null) {
            $this->commercialLinker = new BookingCommercialLinker($this->pdo);
        }

        return $this->commercialLinker;
    }

    private function linkAppointmentCommercialContact(int $legacyAppointmentId, bool $createProspect): void
    {
        $reservationStmt = $this->pdo->prepare('SELECT id FROM booking_reservations WHERE legacy_appointment_id = :legacy_appointment_id LIMIT 1');
        $reservationStmt->execute([':legacy_appointment_id' => $legacyAppointmentId]);
        $reservationId = (int) ($reservationStmt->fetchColumn() ?: 0);
        if ($reservationId <= 0) {
            return;
        }

        $this->commercialLinker()->linkReservation($reservationId, $createProspect);
        // El proyector es dueño del espejo de calendario: se vuelve a ejecutar
        // una vez que la relación CRM ya es canónica en booking_reservations.
        $this->projector()->syncLegacyAppointment($legacyAppointmentId);
    }

    private function ensureCoreProjection(): void
    {
        $this->projector()->syncAllLegacyData();
    }

    private function error(string $message, int $status, array $data = []): array
    {
        return ['ok' => false, 'status' => $status, 'error' => $message, 'data' => $data];
    }
}
