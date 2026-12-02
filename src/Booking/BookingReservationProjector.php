<?php
declare(strict_types=1);

namespace App\Booking;

use PDO;
use Throwable;

final class BookingReservationProjector
{
    private bool $backfillAttempted = false;

    public function __construct(private PDO $pdo)
    {
    }

    public function syncAllLegacyData(): void
    {
        if ($this->backfillAttempted) {
            return;
        }
        $this->backfillAttempted = true;

        try {
            $serviceStmt = $this->pdo->query('SELECT id FROM mod_booking_services ORDER BY id ASC');
            foreach (($serviceStmt ? $serviceStmt->fetchAll(PDO::FETCH_COLUMN) : []) as $serviceId) {
                $this->syncLegacyService((int) $serviceId);
            }

            $appointmentStmt = $this->pdo->query('SELECT id FROM mod_booking_appointments ORDER BY id ASC');
            foreach (($appointmentStmt ? $appointmentStmt->fetchAll(PDO::FETCH_COLUMN) : []) as $appointmentId) {
                $this->syncLegacyAppointment((int) $appointmentId);
            }
        } catch (Throwable $e) {
            error_log('booking projector backfill error: ' . $e->getMessage());
        }
    }

    public function syncLegacyService(int $legacyServiceId): ?int
    {
        if ($legacyServiceId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare('
            SELECT id, name, description, duration_minutes, price, is_active, sort_order, schedule_id,
                   meeting_channel, meeting_link, created_at
            FROM mod_booking_services
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $legacyServiceId]);
        $legacy = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$legacy) {
            return null;
        }

        $existingStmt = $this->pdo->prepare('SELECT id FROM booking_services WHERE legacy_service_id = :legacy_service_id LIMIT 1');
        $existingStmt->execute([':legacy_service_id' => $legacyServiceId]);
        $existingId = (int) ($existingStmt->fetchColumn() ?: 0);

        if ($existingId > 0) {
            $update = $this->pdo->prepare('
                UPDATE booking_services
                SET profile_code = :profile_code,
                    schedule_id = :schedule_id,
                    name = :name,
                    description = :description,
                    duration_minutes = :duration_minutes,
                    price = :price,
                    is_active = :is_active,
                    sort_order = :sort_order,
                    meeting_channel = :meeting_channel,
                    meeting_link = :meeting_link,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');
            $update->execute([
                ':id' => $existingId,
                ':profile_code' => $this->activeProfileCode(),
                ':schedule_id' => (int) ($legacy['schedule_id'] ?? 0) > 0 ? (int) $legacy['schedule_id'] : null,
                ':name' => (string) ($legacy['name'] ?? ''),
                ':description' => ($legacy['description'] ?? null) !== '' ? $legacy['description'] : null,
                ':duration_minutes' => max(0, (int) ($legacy['duration_minutes'] ?? 0)),
                ':price' => round((float) ($legacy['price'] ?? 0), 2),
                ':is_active' => !empty($legacy['is_active']) ? 1 : 0,
                ':sort_order' => (int) ($legacy['sort_order'] ?? 100),
                ':meeting_channel' => $this->normalizeMeetingChannel((string) ($legacy['meeting_channel'] ?? ''), (string) ($legacy['meeting_link'] ?? '')),
                ':meeting_link' => $this->normalizeMeetingLink((string) ($legacy['meeting_link'] ?? '')),
            ]);

            return $existingId;
        }

        $insert = $this->pdo->prepare('
            INSERT INTO booking_services (
                legacy_service_id, profile_code, schedule_id, name, description, duration_minutes, price,
                is_active, sort_order, meeting_channel, meeting_link, created_at, updated_at
            ) VALUES (
                :legacy_service_id, :profile_code, :schedule_id, :name, :description, :duration_minutes, :price,
                :is_active, :sort_order, :meeting_channel, :meeting_link, :created_at, CURRENT_TIMESTAMP
            )
        ');
        $insert->execute([
            ':legacy_service_id' => $legacyServiceId,
            ':profile_code' => $this->activeProfileCode(),
            ':schedule_id' => (int) ($legacy['schedule_id'] ?? 0) > 0 ? (int) $legacy['schedule_id'] : null,
            ':name' => (string) ($legacy['name'] ?? ''),
            ':description' => ($legacy['description'] ?? null) !== '' ? $legacy['description'] : null,
            ':duration_minutes' => max(0, (int) ($legacy['duration_minutes'] ?? 0)),
            ':price' => round((float) ($legacy['price'] ?? 0), 2),
            ':is_active' => !empty($legacy['is_active']) ? 1 : 0,
            ':sort_order' => (int) ($legacy['sort_order'] ?? 100),
            ':meeting_channel' => $this->normalizeMeetingChannel((string) ($legacy['meeting_channel'] ?? ''), (string) ($legacy['meeting_link'] ?? '')),
            ':meeting_link' => $this->normalizeMeetingLink((string) ($legacy['meeting_link'] ?? '')),
            ':created_at' => (string) ($legacy['created_at'] ?? date('Y-m-d H:i:s')),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function deleteLegacyService(int $legacyServiceId): void
    {
        if ($legacyServiceId <= 0) {
            return;
        }

        try {
            $stmt = $this->pdo->prepare('DELETE FROM booking_services WHERE legacy_service_id = :legacy_service_id');
            $stmt->execute([':legacy_service_id' => $legacyServiceId]);
        } catch (Throwable $e) {
            error_log('booking projector delete service error: ' . $e->getMessage());
        }
    }

    public function syncLegacyAppointment(int $legacyAppointmentId): void
    {
        if ($legacyAppointmentId <= 0) {
            return;
        }

        try {
            $appointment = $this->fetchLegacyAppointment($legacyAppointmentId);
            if (!$appointment) {
                return;
            }

            $coreServiceId = $this->syncLegacyService((int) ($appointment['service_id'] ?? 0));
            $title = $this->buildTitle($appointment);
            $description = $this->buildDescription($appointment);
            $isCalendarEligible = strtolower((string) ($appointment['status'] ?? 'pending')) === 'confirmed';
            $calendarEventId = $this->findCalendarEventId($legacyAppointmentId);
            $commercialLink = $this->existingCommercialLink($legacyAppointmentId);
            $clientId = (int) ($appointment['client_id'] ?? 0) > 0
                ? (int) $appointment['client_id']
                : (int) ($commercialLink['client_id'] ?? 0);
            $prospectId = $clientId > 0 ? 0 : (int) ($commercialLink['prospect_id'] ?? 0);

            if (!$isCalendarEligible) {
                if ($calendarEventId > 0) {
                    $deleteEvent = $this->pdo->prepare('DELETE FROM core_calendar_events WHERE id = :id');
                    $deleteEvent->execute([':id' => $calendarEventId]);
                }
                $calendarEventId = 0;
            }

            if ($isCalendarEligible && $calendarEventId > 0) {
                $updateEvent = $this->pdo->prepare('
                    UPDATE core_calendar_events
                    SET event_type = :event_type,
                        title = :title,
                        description = :description,
                        start_at = :start_at,
                        end_at = :end_at,
                        all_day = 0,
                        color = :color,
                        status = :status,
                        client_id = :client_id,
                        prospect_id = :prospect_id,
                        owner_user_id = NULL,
                        context = :context,
                        context_id = :context_id,
                        meeting_channel = :meeting_channel,
                        meeting_link = :meeting_link,
                        reminder_policy = :reminder_policy,
                        reminder_windows = :reminder_windows,
                        reminder_targets = :reminder_targets,
                        notify_policy = :notify_policy,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ');
                $updateEvent->execute([
                    ':id' => $calendarEventId,
                    ':event_type' => 'booking',
                    ':title' => $title,
                    ':description' => $description,
                    ':start_at' => (string) ($appointment['start_at_db'] ?? ''),
                    ':end_at' => (string) ($appointment['end_at_db'] ?? ''),
                    ':color' => $this->mapColor((string) ($appointment['status'] ?? 'pending')),
                    ':status' => 'active',
                    ':client_id' => $clientId > 0 ? $clientId : null,
                    ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                    ':context' => 'module',
                    ':context_id' => $legacyAppointmentId,
                    ':meeting_channel' => $this->effectiveMeetingChannel($appointment),
                    ':meeting_link' => $this->effectiveMeetingLink($appointment),
                    ':reminder_policy' => 'custom',
                    ':reminder_windows' => $this->effectiveReminderWindows($appointment),
                    ':reminder_targets' => $this->effectiveReminderTargets($appointment),
                    ':notify_policy' => 'staff_and_clients',
                ]);
            } elseif ($isCalendarEligible) {
                $insertEvent = $this->pdo->prepare('
                    INSERT INTO core_calendar_events (
                        event_type, title, description, location, start_at, end_at, all_day, color, status,
                        notify_policy, client_id, prospect_id, owner_user_id, context, context_id,
                        meeting_channel, meeting_link, reminder_policy, reminder_windows, reminder_targets,
                        created_at, updated_at
                    ) VALUES (
                        :event_type, :title, :description, NULL, :start_at, :end_at, 0, :color, :status,
                        :notify_policy, :client_id, :prospect_id, NULL, :context, :context_id,
                        :meeting_channel, :meeting_link, :reminder_policy, :reminder_windows, :reminder_targets,
                        :created_at, :updated_at
                    )
                ');
                $insertEvent->execute([
                    ':event_type' => 'booking',
                    ':title' => $title,
                    ':description' => $description,
                    ':start_at' => (string) ($appointment['start_at_db'] ?? ''),
                    ':end_at' => (string) ($appointment['end_at_db'] ?? ''),
                    ':color' => $this->mapColor((string) ($appointment['status'] ?? 'pending')),
                    ':status' => 'active',
                    ':client_id' => $clientId > 0 ? $clientId : null,
                    ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                    ':context' => 'module',
                    ':context_id' => $legacyAppointmentId,
                    ':meeting_channel' => $this->effectiveMeetingChannel($appointment),
                    ':meeting_link' => $this->effectiveMeetingLink($appointment),
                    ':notify_policy' => 'staff_and_clients',
                    ':reminder_policy' => 'custom',
                    ':reminder_windows' => $this->effectiveReminderWindows($appointment),
                    ':reminder_targets' => $this->effectiveReminderTargets($appointment),
                    ':created_at' => (string) ($appointment['created_at'] ?? date('Y-m-d H:i:s')),
                    ':updated_at' => (string) ($appointment['updated_at'] ?? date('Y-m-d H:i:s')),
                ]);
                $calendarEventId = (int) $this->pdo->lastInsertId();
            }

            $reservationStmt = $this->pdo->prepare('SELECT id FROM booking_reservations WHERE legacy_appointment_id = :legacy_appointment_id LIMIT 1');
            $reservationStmt->execute([':legacy_appointment_id' => $legacyAppointmentId]);
            $reservationId = (int) ($reservationStmt->fetchColumn() ?: 0);

            $params = [
                ':profile_code' => $this->activeProfileCode(),
                ':legacy_appointment_id' => $legacyAppointmentId,
                ':service_id' => $coreServiceId,
                ':calendar_event_id' => $calendarEventId > 0 ? $calendarEventId : null,
                ':client_id' => $clientId > 0 ? $clientId : null,
                ':prospect_id' => $prospectId > 0 ? $prospectId : null,
                ':status' => (string) ($appointment['status'] ?? 'pending'),
                ':title' => $title,
                ':notes' => trim((string) ($appointment['notes'] ?? '')) !== '' ? (string) ($appointment['notes'] ?? '') : null,
                ':starts_at' => (string) ($appointment['start_at_db'] ?? ''),
                ':ends_at' => (string) ($appointment['end_at_db'] ?? ''),
                ':timezone' => $this->resolveTimezone(),
                ':party_size' => 1,
                ':guest_name' => (string) ($appointment['guest_name'] ?? ''),
                ':guest_email' => (string) ($appointment['guest_email'] ?? ''),
                ':guest_phone' => trim((string) ($appointment['guest_phone'] ?? '')) !== '' ? (string) ($appointment['guest_phone'] ?? '') : null,
                ':meeting_channel' => $this->effectiveMeetingChannel($appointment),
                ':meeting_link' => $this->effectiveMeetingLink($appointment),
                ':reminder_windows' => $this->effectiveReminderWindows($appointment),
                ':reminder_targets' => $this->effectiveReminderTargets($appointment),
                ':source_channel' => 'legacy_booking',
                ':source_ref' => 'legacy:booking_appointment:' . $legacyAppointmentId,
                ':created_at' => (string) ($appointment['created_at'] ?? date('Y-m-d H:i:s')),
            ];

            if ($reservationId > 0) {
                $updateReservation = $this->pdo->prepare('
                    UPDATE booking_reservations
                    SET profile_code = :profile_code,
                        service_id = :service_id,
                        calendar_event_id = :calendar_event_id,
                        client_id = :client_id,
                        prospect_id = :prospect_id,
                        status = :status,
                        title = :title,
                        notes = :notes,
                        starts_at = :starts_at,
                        ends_at = :ends_at,
                        timezone = :timezone,
                        party_size = :party_size,
                        guest_name = :guest_name,
                        guest_email = :guest_email,
                        guest_phone = :guest_phone,
                        meeting_channel = :meeting_channel,
                        meeting_link = :meeting_link,
                        reminder_windows = :reminder_windows,
                        reminder_targets = :reminder_targets,
                        source_channel = :source_channel,
                        source_ref = :source_ref,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ');
                $updateParams = $params;
                unset($updateParams[':legacy_appointment_id']);
                unset($updateParams[':created_at']);
                $updateReservation->execute($updateParams + [':id' => $reservationId]);
            } else {
                $insertReservation = $this->pdo->prepare('
                    INSERT INTO booking_reservations (
                        profile_code, legacy_appointment_id, service_id, calendar_event_id, client_id, prospect_id,
                        status, title, notes, starts_at, ends_at, timezone, party_size, guest_name, guest_email,
                        guest_phone, meeting_channel, meeting_link, reminder_windows, reminder_targets,
                        source_channel, source_ref, created_at, updated_at
                    ) VALUES (
                        :profile_code, :legacy_appointment_id, :service_id, :calendar_event_id, :client_id, :prospect_id,
                        :status, :title, :notes, :starts_at, :ends_at, :timezone, :party_size, :guest_name, :guest_email,
                        :guest_phone, :meeting_channel, :meeting_link, :reminder_windows, :reminder_targets,
                        :source_channel, :source_ref, :created_at, CURRENT_TIMESTAMP
                    )
                ');
                $insertReservation->execute($params);
                $reservationId = (int) $this->pdo->lastInsertId();
            }

            $metaStmt = $this->pdo->prepare('SELECT id FROM booking_reservation_meta WHERE reservation_id = :reservation_id AND meta_key = :meta_key LIMIT 1');
            $metaStmt->execute([
                ':reservation_id' => $reservationId,
                ':meta_key' => 'legacy_booking_appointment_id',
            ]);
            $metaId = (int) ($metaStmt->fetchColumn() ?: 0);
            if ($metaId > 0) {
                $updateMeta = $this->pdo->prepare('
                    UPDATE booking_reservation_meta
                    SET meta_value = :meta_value,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ');
                $updateMeta->execute([
                    ':id' => $metaId,
                    ':meta_value' => (string) $legacyAppointmentId,
                ]);
            } else {
                $insertMeta = $this->pdo->prepare('
                    INSERT INTO booking_reservation_meta (reservation_id, meta_key, meta_value, created_at, updated_at)
                    VALUES (:reservation_id, :meta_key, :meta_value, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                ');
                $insertMeta->execute([
                    ':reservation_id' => $reservationId,
                    ':meta_key' => 'legacy_booking_appointment_id',
                    ':meta_value' => (string) $legacyAppointmentId,
                ]);
            }
        } catch (Throwable $e) {
            error_log('booking projector sync appointment error: ' . $e->getMessage());
        }
    }

    public function deleteLegacyAppointment(int $legacyAppointmentId): void
    {
        if ($legacyAppointmentId <= 0) {
            return;
        }

        $stmt = $this->pdo->prepare('
            SELECT id, calendar_event_id
            FROM booking_reservations
            WHERE legacy_appointment_id = :legacy_appointment_id
            LIMIT 1
        ');
        $stmt->execute([':legacy_appointment_id' => $legacyAppointmentId]);
        $reservation = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($reservation) {
            $this->deleteReservationRow($reservation);
            return;
        }

        $deleteFallbackEvent = $this->pdo->prepare('
            DELETE FROM core_calendar_events
            WHERE event_type = :event_type
              AND context = :context
              AND context_id = :context_id
        ');
        $deleteFallbackEvent->execute([
            ':event_type' => 'booking',
            ':context' => 'module',
            ':context_id' => $legacyAppointmentId,
        ]);
    }

    /**
     * Elimina una reserva canónica que no tiene por qué conservar un ID legacy.
     * Devuelve `null` si no existe, `0` si se saneó sin legacy y el ID legacy
     * cuando existe para que el servicio pueda eliminar el origen temporal.
     */
    public function deleteReservation(int $reservationId): ?int
    {
        if ($reservationId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare('
            SELECT id, legacy_appointment_id, calendar_event_id
            FROM booking_reservations
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $reservationId]);
        $reservation = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$reservation) {
            return null;
        }

        $legacyAppointmentId = (int) ($reservation['legacy_appointment_id'] ?? 0);
        $this->deleteReservationRow($reservation);
        return $legacyAppointmentId;
    }

    /** @param array<string,mixed> $reservation */
    private function deleteReservationRow(array $reservation): void
    {
        $reservationId = (int) ($reservation['id'] ?? 0);
        $calendarEventId = (int) ($reservation['calendar_event_id'] ?? 0);

        if ($calendarEventId > 0) {
            $deleteEvent = $this->pdo->prepare('DELETE FROM core_calendar_events WHERE id = :id');
            $deleteEvent->execute([':id' => $calendarEventId]);
        }

        if ($reservationId > 0) {
            // `booking_reservation_meta` depende de la reserva con ON DELETE
            // CASCADE. Borrar la entidad dueña evita una fila fantasma.
            $deleteReservation = $this->pdo->prepare('DELETE FROM booking_reservations WHERE id = :id');
            $deleteReservation->execute([':id' => $reservationId]);
        }
    }

    private function fetchLegacyAppointment(int $legacyAppointmentId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT
                a.id,
                a.service_id,
                a.client_id,
                a.guest_name,
                a.guest_email,
                a.guest_phone,
                a.appointment_date,
                a.appointment_time,
                a.duration_minutes,
                a.status,
                a.notes,
                a.meeting_channel,
                a.meeting_link,
                a.reminder_windows,
                a.reminder_targets,
                s.meeting_channel AS service_meeting_channel,
                s.meeting_link AS service_meeting_link,
                a.created_at,
                a.updated_at,
                s.name AS service_name
            FROM mod_booking_appointments a
            LEFT JOIN mod_booking_services s ON s.id = a.service_id
            WHERE a.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $legacyAppointmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$row) {
            return null;
        }

        $date = trim((string) ($row['appointment_date'] ?? ''));
        $time = trim((string) ($row['appointment_time'] ?? ''));
        $startTs = strtotime($date . ' ' . $time);
        if ($startTs === false) {
            return null;
        }
        $durationMinutes = max(5, (int) ($row['duration_minutes'] ?? 30));
        $endTs = $startTs + ($durationMinutes * 60);
        $row['start_at_db'] = date('Y-m-d H:i:s', $startTs);
        $row['end_at_db'] = date('Y-m-d H:i:s', $endTs);

        return $row;
    }

    private function findCalendarEventId(int $legacyAppointmentId): int
    {
        $stmt = $this->pdo->prepare('SELECT calendar_event_id FROM booking_reservations WHERE legacy_appointment_id = :legacy_appointment_id LIMIT 1');
        $stmt->execute([':legacy_appointment_id' => $legacyAppointmentId]);
        $eventId = (int) ($stmt->fetchColumn() ?: 0);
        if ($eventId > 0) {
            return $eventId;
        }

        $fallback = $this->pdo->prepare('
            SELECT id
            FROM core_calendar_events
            WHERE event_type = :event_type
              AND context = :context
              AND context_id = :context_id
            ORDER BY id DESC
            LIMIT 1
        ');
        $fallback->execute([
            ':event_type' => 'booking',
            ':context' => 'module',
            ':context_id' => $legacyAppointmentId,
        ]);

        return (int) ($fallback->fetchColumn() ?: 0);
    }

    /** @return array{client_id:int,prospect_id:int} */
    private function existingCommercialLink(int $legacyAppointmentId): array
    {
        $stmt = $this->pdo->prepare('SELECT client_id, prospect_id FROM booking_reservations WHERE legacy_appointment_id = :legacy_appointment_id LIMIT 1');
        $stmt->execute([':legacy_appointment_id' => $legacyAppointmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'client_id' => (int) ($row['client_id'] ?? 0),
            'prospect_id' => (int) ($row['prospect_id'] ?? 0),
        ];
    }

    private function buildTitle(array $appointment): string
    {
        $service = trim((string) ($appointment['service_name'] ?? 'Cita'));
        $guest = trim((string) ($appointment['guest_name'] ?? 'Invitado'));
        return $service . ' · ' . $guest;
    }

    private function buildDescription(array $appointment): string
    {
        $parts = [];
        $service = trim((string) ($appointment['service_name'] ?? ''));
        $guest = trim((string) ($appointment['guest_name'] ?? ''));
        $email = trim((string) ($appointment['guest_email'] ?? ''));
        $phone = trim((string) ($appointment['guest_phone'] ?? ''));
        $notes = trim((string) ($appointment['notes'] ?? ''));

        if ($service !== '') {
            $parts[] = 'Servicio: ' . $service;
        }
        if ($guest !== '') {
            $parts[] = 'Invitado: ' . $guest;
        }
        if ($email !== '') {
            $parts[] = 'Email: ' . $email;
        }
        if ($phone !== '') {
            $parts[] = 'Teléfono: ' . $phone;
        }
        if ($notes !== '') {
            $parts[] = 'Notas: ' . $notes;
        }

        $meetingLink = $this->effectiveMeetingLink($appointment);
        if ($meetingLink !== '') {
            $parts[] = 'Videollamada: ' . $meetingLink;
        }

        return implode("\n", $parts);
    }

    private function mapColor(string $status): string
    {
        $status = strtolower(trim($status));
        return match ($status) {
            'completed' => 'emerald',
            'confirmed' => 'blue',
            'cancelled' => 'slate',
            default => 'amber',
        };
    }

    private function resolveTimezone(): string
    {
        $settings = BookingEngineSettings::load($this->pdo);
        return trim((string) ($settings['timezone'] ?? 'Europe/Madrid')) ?: 'Europe/Madrid';
    }

    private function activeProfileCode(): string
    {
        $settings = BookingEngineSettings::load($this->pdo);
        $profile = strtolower(trim((string) ($settings['profile'] ?? 'generic')));
        return $profile !== '' ? $profile : 'generic';
    }

    private function effectiveMeetingLink(array $appointment): string
    {
        $appointmentLink = $this->normalizeMeetingLink((string) ($appointment['meeting_link'] ?? ''));
        if ($appointmentLink !== null) {
            return $appointmentLink;
        }

        return $this->normalizeMeetingLink((string) ($appointment['service_meeting_link'] ?? '')) ?? '';
    }

    private function effectiveMeetingChannel(array $appointment): string
    {
        $channel = strtolower(trim((string) ($appointment['meeting_channel'] ?? '')));
        if (in_array($channel, ['presencial', 'online', 'telefono'], true)) {
            return $channel;
        }

        return $this->effectiveMeetingLink($appointment) !== '' ? 'online' : '';
    }

    private function effectiveReminderWindows(array $appointment): string
    {
        $valid = [];
        foreach (preg_split('/[\s,;]+/u', strtolower(trim((string) ($appointment['reminder_windows'] ?? '')))) ?: [] as $token) {
            $token = trim((string) $token);
            if (preg_match('/^(\d+)([mhd])$/', $token, $matches) !== 1 || (int) $matches[1] <= 0) {
                continue;
            }
            $valid[$token] = $token;
        }
        return $valid !== [] ? implode(',', array_values($valid)) : '1d,1h';
    }

    private function effectiveReminderTargets(array $appointment): string
    {
        $allowed = ['owner', 'participants', 'client_staff', 'booking_staff', 'guest'];
        $targets = [];
        foreach (preg_split('/[\s,;]+/u', strtolower(trim((string) ($appointment['reminder_targets'] ?? '')))) ?: [] as $token) {
            $token = trim((string) $token);
            if (in_array($token, $allowed, true)) {
                $targets[$token] = $token;
            }
        }
        $targets['booking_staff'] = 'booking_staff';
        $targets['guest'] = 'guest';
        return implode(',', array_values($targets));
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
}
