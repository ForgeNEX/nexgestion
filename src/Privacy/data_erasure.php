<?php
/**
 * Privacy erasure/anonymization helpers.
 */

if (!function_exists('privacy_table_exists')) {
    function privacy_table_exists(PDO $pdo, string $table): bool
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=:name LIMIT 1");
            $stmt->execute([':name' => $table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name");
        $stmt->execute([':name' => $table]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}

if (!function_exists('privacy_column_exists')) {
    function privacy_column_exists(PDO $pdo, string $table, string $column): bool
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->query('PRAGMA table_info(' . $table . ')');
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                if ((string) ($row['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name");
        $stmt->execute([':table_name' => $table, ':column_name' => $column]);
        return ((int) $stmt->fetchColumn()) > 0;
    }
}

if (!function_exists('privacy_list_tables')) {
    function privacy_list_tables(PDO $pdo): array
    {
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
            return $stmt ? array_values(array_filter(array_map(static fn($v) => (string) $v, $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []))) : [];
        }
        $stmt = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()");
        return $stmt ? array_values(array_filter(array_map(static fn($v) => (string) $v, $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []))) : [];
    }
}

if (!function_exists('privacy_external_client_detach_pass')) {
    function privacy_external_client_detach_pass(PDO $pdo, int $clientId, ?array $tables = null): array
    {
        if ($clientId <= 0) {
            return [];
        }
        if ($tables === null) {
            $tables = privacy_list_tables($pdo);
        }

        $report = [];
        $coreTables = [
            'clients', 'client_portal_accounts', 'client_staff_assignments', 'client_representatives',
            'password_reset_tokens', 'tasks', 'core_notes', 'mod_tickets', 'data_erasure_requests',
            'core_audit_log', 'notifications', 'users', 'groups', 'modules', 'module_group_permissions',
        ];

        foreach ($tables as $table) {
            if (in_array($table, $coreTables, true) || !privacy_column_exists($pdo, $table, 'client_id')) {
                continue;
            }

            $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $nullable = true;
            if ($driver === 'sqlite') {
                $pragma = $pdo->query('PRAGMA table_info(' . $table . ')');
                $cols = $pragma ? $pragma->fetchAll(PDO::FETCH_ASSOC) : [];
                foreach ($cols as $col) {
                    if ((string) ($col['name'] ?? '') === 'client_id') {
                        $nullable = ((int) ($col['notnull'] ?? 0)) === 0;
                        break;
                    }
                }
            } else {
                $stmtNull = $pdo->prepare("SELECT is_nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = 'client_id' LIMIT 1");
                $stmtNull->execute([':table_name' => $table]);
                $nullable = strtoupper((string) ($stmtNull->fetchColumn() ?: 'YES')) === 'YES';
            }

            if ($nullable) {
                $stmt = $pdo->prepare('UPDATE ' . $table . ' SET client_id = NULL WHERE client_id = :client_id');
                $stmt->execute([':client_id' => $clientId]);
                $count = (int) $stmt->rowCount();
                if ($count > 0) {
                    $report[$table] = ['action' => 'detach_client_id', 'affected' => $count];
                }
            } else {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE client_id = :client_id');
                $stmt->execute([':client_id' => $clientId]);
                $count = (int) ($stmt->fetchColumn() ?: 0);
                if ($count > 0) {
                    $report[$table] = ['action' => 'pending_manual_non_nullable_client_id', 'affected' => $count];
                }
            }
        }

        return $report;
    }
}

if (!function_exists('privacy_execute_data_erasure')) {
    function privacy_execute_data_erasure(PDO $pdo, int $clientId): array
    {
        if ($clientId <= 0) {
            return ['ok' => false, 'error' => 'Cliente no válido para anonimización.'];
        }

        $report = ['client_id' => $clientId, 'core' => [], 'external_dynamic' => []];

        try {
            $pdo->beginTransaction();

            if (privacy_table_exists($pdo, 'client_portal_accounts')) {
                $stmt = $pdo->prepare('UPDATE client_portal_accounts SET login_email = :email, password_hash = :password_hash, is_active = 0, updated_at = CURRENT_TIMESTAMP WHERE client_id = :client_id');
                $stmt->execute([
                    ':email' => 'anon+' . $clientId . '@deleted.local',
                    ':password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                    ':client_id' => $clientId,
                ]);
                $report['core']['client_portal_accounts'] = (int) $stmt->rowCount();
            }

            if (privacy_table_exists($pdo, 'password_reset_tokens') && privacy_column_exists($pdo, 'password_reset_tokens', 'client_id')) {
                $stmt = $pdo->prepare('DELETE FROM password_reset_tokens WHERE client_id = :client_id');
                $stmt->execute([':client_id' => $clientId]);
                $report['core']['password_reset_tokens_deleted'] = (int) $stmt->rowCount();
            }

            if (privacy_table_exists($pdo, 'client_staff_assignments')) {
                $stmt = $pdo->prepare('DELETE FROM client_staff_assignments WHERE client_id = :client_id');
                $stmt->execute([':client_id' => $clientId]);
                $report['core']['client_staff_assignments_deleted'] = (int) $stmt->rowCount();
            }

            if (privacy_table_exists($pdo, 'client_representatives')) {
                $stmt = $pdo->prepare('DELETE FROM client_representatives WHERE representative_client_id = :client_id OR company_client_id = :client_id');
                $stmt->execute([':client_id' => $clientId]);
                $report['core']['client_representatives_deleted'] = (int) $stmt->rowCount();
            }

            if (privacy_table_exists($pdo, 'clients')) {
                $sql = 'UPDATE clients SET name = :name';
                $params = [':name' => 'Cliente anonimizado #' . $clientId, ':client_id' => $clientId];
                foreach (['email', 'phone', 'address', 'document_id', 'notes'] as $col) {
                    if (privacy_column_exists($pdo, 'clients', $col)) {
                        $sql .= ', ' . $col . ' = NULL';
                    }
                }
                if (privacy_column_exists($pdo, 'clients', 'document_id')) {
                    $sql = str_replace('document_id = NULL', 'document_id = :doc', $sql);
                    $params[':doc'] = 'ANON-' . $clientId;
                }
                $sql .= ', updated_at = CURRENT_TIMESTAMP WHERE id = :client_id';
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $report['core']['clients_anonymized'] = (int) $stmt->rowCount();
            }

            if (privacy_table_exists($pdo, 'mod_tickets')) {
                $stmt = $pdo->prepare('UPDATE mod_tickets SET client_id = NULL, guest_name = :gname, guest_email = NULL, updated_at = CURRENT_TIMESTAMP WHERE client_id = :client_id');
                $stmt->execute([':gname' => 'Cliente anonimizado', ':client_id' => $clientId]);
                $report['core']['mod_tickets_detached'] = (int) $stmt->rowCount();
            }

            if (privacy_table_exists($pdo, 'tasks') && privacy_column_exists($pdo, 'tasks', 'client_id')) {
                $stmt = $pdo->prepare('UPDATE tasks SET client_id = NULL WHERE client_id = :client_id');
                $stmt->execute([':client_id' => $clientId]);
                $report['core']['tasks_detached'] = (int) $stmt->rowCount();
            }

            if (privacy_table_exists($pdo, 'core_notes') && privacy_column_exists($pdo, 'core_notes', 'client_id')) {
                $stmt = $pdo->prepare('UPDATE core_notes SET client_id = NULL WHERE client_id = :client_id');
                $stmt->execute([':client_id' => $clientId]);
                $report['core']['core_notes_detached'] = (int) $stmt->rowCount();
            }

            $report['external_dynamic'] = privacy_external_client_detach_pass($pdo, $clientId, privacy_list_tables($pdo));

            $pdo->commit();
            return ['ok' => true, 'report' => $report];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Privacy erasure error: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo completar la anonimización automática.'];
        }
    }
}

if (!function_exists('privacy_retry_external_detach')) {
    function privacy_retry_external_detach(PDO $pdo, int $clientId): array
    {
        if ($clientId <= 0) {
            return ['ok' => false, 'error' => 'Cliente inválido para reintento.'];
        }
        try {
            $report = privacy_external_client_detach_pass($pdo, $clientId, privacy_list_tables($pdo));
            return ['ok' => true, 'report' => $report];
        } catch (Throwable $e) {
            error_log('Privacy external retry error: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo reintentar el barrido externo.'];
        }
    }
}
