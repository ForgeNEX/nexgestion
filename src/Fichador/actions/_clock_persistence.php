<?php

declare(strict_types=1);

require_once __DIR__ . '/_schema.php';
require_once __DIR__ . '/_validation.php';

function fichador_clock_transition_valid(string $lastType, string $nextType): bool
{
    return match ($lastType) {
        'in' => in_array($nextType, ['break_start', 'out'], true),
        'break_start' => $nextType === 'break_end',
        'break_end' => in_array($nextType, ['break_start', 'out'], true),
        default => $nextType === 'in',
    };
}

function fichador_clock_transition_error(string $clockType): string
{
    return match ($clockType) {
        'in' => 'Primero debes registrar salida antes de una nueva entrada.',
        'out' => 'No puedes registrar salida sin una entrada activa.',
        'break_start' => 'La pausa solo puede iniciarse durante una jornada activa.',
        'break_end' => 'No hay pausa activa para finalizar.',
        default => 'Secuencia de fichaje inválida.',
    };
}

/**
 * Registra un evento y su hash dentro de una sección crítica global.
 * La fila de ajustes actúa como mutex en MySQL; BEGIN IMMEDIATE serializa SQLite.
 *
 * @param array<string, mixed> $attributes
 * @return array{ok:bool,error:?string,entry_id?:int,row?:array<string,mixed>,hash?:string}
 */
function fichador_record_clock_entry(
    PDO $pdo,
    int $userId,
    string $clockType,
    array $attributes,
    bool $validateTransition = true
): array {
    if ($userId <= 0 || !in_array($clockType, ['in', 'out', 'break_start', 'break_end'], true)) {
        return ['ok' => false, 'error' => 'Tipo de fichaje inválido.'];
    }
    $entrySource = (string) ($attributes['entry_source'] ?? 'legacy');
    if (!in_array($entrySource, ['web', 'mobile', 'kiosk', 'correction', 'legacy'], true)) {
        return ['ok' => false, 'error' => 'Origen de fichaje inválido.'];
    }
    $requiredChannel = $entrySource === 'kiosk' ? 'kiosk' : (in_array($entrySource, ['web', 'mobile'], true) ? 'crm' : null);
    if ($pdo->inTransaction()) {
        throw new RuntimeException('El registro de fichaje requiere controlar su propia transacción.');
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    $pdo->beginTransaction();

    try {
        if ($driver === 'sqlite') {
            $pdo->exec('UPDATE time_clock_settings SET id = id WHERE id = (SELECT id FROM time_clock_settings ORDER BY id ASC LIMIT 1)');
            $channelRow = $pdo->query('SELECT crm_clock_enabled, kiosk_clock_enabled, geolocation_required, geofence_enabled FROM time_clock_settings ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
            $staffLock = $pdo->prepare('SELECT employment_status, legal_identity_locked_at FROM time_clock_staff WHERE user_id = :user_id LIMIT 1');
        } else {
            $channelRow = $pdo->query('SELECT crm_clock_enabled, kiosk_clock_enabled, geolocation_required, geofence_enabled FROM time_clock_settings ORDER BY id ASC LIMIT 1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC) ?: [];
            $staffLock = $pdo->prepare('SELECT employment_status, legal_identity_locked_at FROM time_clock_staff WHERE user_id = :user_id LIMIT 1 FOR UPDATE');
        }
        if ($requiredChannel !== null && (int) ($channelRow[$requiredChannel === 'kiosk' ? 'kiosk_clock_enabled' : 'crm_clock_enabled'] ?? 0) !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Este canal de fichaje está desactivado.'];
        }
        $staffLock->execute([':user_id' => $userId]);
        $staffState = $staffLock->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($staffState === null || ($entrySource !== 'correction' && (string) ($staffState['employment_status'] ?? '') !== 'active') || (string) ($staffState['legal_identity_locked_at'] ?? '') === '') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'El perfil laboral no está activo o validado para fichar.'];
        }

        $clockedAt = trim((string) ($attributes['clocked_at'] ?? ''));
        if ($clockedAt === '') {
            $clockedAt = (string) ($pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn() ?: date('Y-m-d H:i:s'));
        }

        $lastStmt = $pdo->prepare(
            'SELECT clock_type, clocked_at FROM time_clock_entries
             WHERE user_id = :user_id
             ORDER BY clocked_at DESC, id DESC
             LIMIT 1' . ($driver === 'sqlite' ? '' : ' FOR UPDATE')
        );
        $lastStmt->execute([':user_id' => $userId]);
        $lastEntry = $lastStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $lastType = (string) ($lastEntry['clock_type'] ?? '');
        $newShift = $clockType === 'in'
            && (int) ($attributes['new_shift'] ?? 0) === 1
            && substr((string) ($lastEntry['clocked_at'] ?? ''), 0, 10) < substr($clockedAt, 0, 10)
            && $lastType !== '';
        if ($entrySource === 'correction') {
            $validTimestamp = preg_match('/^\d{4}-\d{2}-\d{2} (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $clockedAt) === 1
                && fichador_valid_date(substr($clockedAt, 0, 10));
            if ((int) ($attributes['recorded_by'] ?? 0) <= 0 || trim((string) ($attributes['notes'] ?? '')) === '' || !$validTimestamp || strtotime($clockedAt) > time()) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'La corrección requiere autor, motivo y hora válida no futura.'];
            }
            $before = $pdo->prepare('SELECT clock_type FROM time_clock_entries WHERE user_id = :user_id AND clocked_at <= :clocked_at ORDER BY clocked_at DESC, id DESC LIMIT 1');
            $before->execute([':user_id' => $userId, ':clocked_at' => $clockedAt]);
            $beforeType = (string) ($before->fetchColumn() ?: '');
            $after = $pdo->prepare('SELECT clock_type FROM time_clock_entries WHERE user_id = :user_id AND clocked_at > :clocked_at ORDER BY clocked_at ASC, id ASC LIMIT 1');
            $after->execute([':user_id' => $userId, ':clocked_at' => $clockedAt]);
            $afterType = (string) ($after->fetchColumn() ?: '');
            if (!fichador_clock_transition_valid($beforeType, $clockType)
                || ($afterType !== '' && !fichador_clock_transition_valid($clockType, $afterType))) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'La corrección no encaja en la secuencia de fichajes.'];
            }
        } elseif ($validateTransition && !fichador_clock_transition_valid($lastType, $clockType) && !$newShift) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => fichador_clock_transition_error($clockType)];
        }

        $previousHashStmt = $pdo->query(
            "SELECT chain_hash FROM time_clock_entries
             WHERE chain_hash IS NOT NULL AND chain_hash <> ''
             ORDER BY id DESC LIMIT 1" . ($driver === 'sqlite' ? '' : ' FOR UPDATE')
        );
        $previousHash = $previousHashStmt ? (string) ($previousHashStmt->fetchColumn() ?: '') : '';

        $insert = $pdo->prepare(
            'INSERT INTO time_clock_entries (
                user_id, legal_name_snapshot, legal_document_snapshot, legal_identity_version,
                clock_type, entry_source, kiosk_device_id, recorded_by, clocked_at, timezone, latitude, longitude, accuracy_meters,
                source_ip, user_agent, notes, chain_prev_hash, hash_version
             ) VALUES (
                :user_id, :legal_name_snapshot, :legal_document_snapshot, :legal_identity_version,
                :clock_type, :entry_source, :kiosk_device_id, :recorded_by, :clocked_at, :timezone, :latitude, :longitude, :accuracy_meters,
                :source_ip, :user_agent, :notes, :chain_prev_hash, :hash_version
             )'
        );
        $nullableAttribute = static function (array $values, string $key): mixed {
            if (!array_key_exists($key, $values) || $values[$key] === null || $values[$key] === '') {
                return null;
            }
            return $values[$key];
        };
        $captureGeo = (int) ($channelRow['geolocation_required'] ?? 0) === 1 || (int) ($channelRow['geofence_enabled'] ?? 0) === 1;
        $insert->execute([
            ':user_id' => $userId,
            ':legal_name_snapshot' => $nullableAttribute($attributes, 'legal_name_snapshot'),
            ':legal_document_snapshot' => $nullableAttribute($attributes, 'legal_document_snapshot'),
            ':legal_identity_version' => max(1, (int) ($attributes['legal_identity_version'] ?? 1)),
            ':clock_type' => $clockType,
            ':entry_source' => $entrySource,
            ':kiosk_device_id' => ($attributes['kiosk_device_id'] ?? 0) > 0 ? (int) $attributes['kiosk_device_id'] : null,
            ':recorded_by' => ($attributes['recorded_by'] ?? 0) > 0 ? (int) $attributes['recorded_by'] : null,
            ':clocked_at' => $clockedAt,
            ':timezone' => mb_substr(trim((string) ($attributes['timezone'] ?? 'UTC')) ?: 'UTC', 0, 64, 'UTF-8'),
            ':latitude' => $captureGeo ? ($attributes['latitude'] ?? null) : null,
            ':longitude' => $captureGeo ? ($attributes['longitude'] ?? null) : null,
            ':accuracy_meters' => $captureGeo ? ($attributes['accuracy_meters'] ?? null) : null,
            ':source_ip' => $nullableAttribute($attributes, 'source_ip'),
            ':user_agent' => $nullableAttribute($attributes, 'user_agent'),
            ':notes' => $nullableAttribute($attributes, 'notes'),
            ':chain_prev_hash' => $previousHash !== '' ? $previousHash : null,
            ':hash_version' => 3,
        ]);

        $entryId = (int) $pdo->lastInsertId();
        $rowStmt = $pdo->prepare(
            'SELECT id, user_id, legal_name_snapshot, legal_document_snapshot, legal_identity_version,
                    hash_version, clock_type, entry_source, kiosk_device_id, recorded_by, clocked_at, timezone, latitude, longitude, accuracy_meters,
                    source_ip, user_agent, notes, created_at
             FROM time_clock_entries WHERE id = :id LIMIT 1'
        );
        $rowStmt->execute([':id' => $entryId]);
        $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RuntimeException('No se pudo recuperar el fichaje insertado.');
        }

        $hash = fichador_chain_hash_from_row($row, $previousHash !== '' ? $previousHash : null);
        $hashStmt = $pdo->prepare('UPDATE time_clock_entries SET chain_hash = :hash WHERE id = :id');
        $hashStmt->execute([':hash' => $hash, ':id' => $entryId]);
        $pdo->commit();

        return ['ok' => true, 'error' => null, 'entry_id' => $entryId, 'row' => $row, 'hash' => $hash];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
