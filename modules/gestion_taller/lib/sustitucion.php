<?php
/**
 * Sustitución coche · cesión de un vehículo de sustitución al cliente.
 *
 * Documento numerado (SUST-AAAA-NNNN) con cliente, vehículo cedido, entrega
 * (fecha, hora y km), estado a la entrega (depósito, neumáticos y daños),
 * observaciones, condiciones firmadas y devolución. Se firma en pantalla o se
 * imprime para firmar en papel (`gtsus_html_documento`).
 *
 * Los vehículos que se ofrecen son los marcados «Vehículo de sustitución (del
 * taller)» en su ficha (mod_gt_veh_ficha.vehiculo_sustitucion); un vehículo con
 * una cesión sin devolver no se puede volver a ceder.
 */

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/vehiculos.php';
require_once __DIR__ . '/cierre.php';
require_once __DIR__ . '/facturacion.php';

if (!function_exists('gtsus_ensure_schema')) {
    /** Crea las tablas de la sección si faltan (bloque `gtsus:inicio/fin` de install.*.sql). */
    function gtsus_ensure_schema(PDO $pdo): void
    {
        static $hecho = false;
        if ($hecho) {
            return;
        }
        $hecho = true;
        gtv_ensure_schema($pdo);
        gtcie_ensure_schema($pdo); // mod_gt_work_orders.necesita_sustitucion
        $sqlite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
        $sql = (string) @file_get_contents(__DIR__ . '/../db/' . ($sqlite ? 'install.sqlite.sql' : 'install.mysql.sql'));
        $ini = strpos($sql, '-- ===== gtsus:inicio');
        $fin = strpos($sql, '-- ===== gtsus:fin');
        if ($ini === false || $fin === false) {
            return;
        }
        foreach (preg_split('/;\s*\R/', substr($sql, $ini, $fin - $ini)) ?: [] as $st) {
            $st = trim((string) preg_replace('/^\s*--.*$/m', '', $st));
            if ($st === '') {
                continue;
            }
            try {
                $pdo->exec($st);
            } catch (Throwable $e) {
                error_log('[gestion_taller] gtsus_ensure_schema: ' . $e->getMessage());
            }
        }
    }
}

if (!function_exists('gtsus_now')) {
    function gtsus_now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

/* ------------------------------------------------------------------ */
/* Opciones y ajustes                                                 */
/* ------------------------------------------------------------------ */

if (!function_exists('gtsus_deposito_opciones')) {
    /** Nivel del depósito (o de la batería en un eléctrico). */
    function gtsus_deposito_opciones(): array
    {
        return gt_fuel_level_options();
    }
}

if (!function_exists('gtsus_neumaticos_opciones')) {
    function gtsus_neumaticos_opciones(): array
    {
        return ['nuevos' => 'Nuevos', 'bien' => 'Buen estado', 'medio' => 'Desgaste medio', 'cambiar' => 'Para cambiar'];
    }
}

if (!function_exists('gtsus_condiciones_defecto')) {
    function gtsus_condiciones_defecto(): string
    {
        return "CONDICIONES DE LA CESIÓN\n\n"
            . "1. El vehículo objeto de la presente cesión está cubierto por una póliza de seguro obligatorio contra terceros. El abajo firmante se hace responsable de los daños que sufra el vehículo durante la cesión que no cubra dicha póliza, así como de la franquicia que corresponda.\n"
            . "2. El cliente se hace responsable de las multas, sanciones, peajes y aparcamientos generados mientras el vehículo esté a su disposición, y autoriza al taller a identificarle como conductor ante la autoridad competente.\n"
            . "3. El vehículo se devolverá en el mismo estado y con el mismo nivel de combustible con que se entrega. La diferencia de combustible y la limpieza extraordinaria se podrán cobrar.\n"
            . "4. El vehículo solo podrá ser conducido por el firmante o por personas autorizadas expresamente por el taller, con permiso de conducir en vigor. Queda prohibido su uso para fines distintos del particular, el subarriendo y la salida del territorio nacional sin autorización.\n"
            . "5. El vehículo se devolverá en cuanto el taller comunique que el vehículo del cliente está listo o cuando el taller lo solicite.";
    }
}

if (!function_exists('gtsus_ajustes')) {
    /** @return array{condiciones:string,firma_taller:string,firmante_taller:string} */
    function gtsus_ajustes(PDO $pdo): array
    {
        gtsus_ensure_schema($pdo);
        $v = [];
        try {
            foreach ($pdo->query('SELECT clave, valor FROM mod_gt_sust_ajustes')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $v[(string) $r['clave']] = (string) ($r['valor'] ?? '');
            }
        } catch (Throwable $e) {
        }
        return [
            'condiciones' => trim($v['condiciones'] ?? '') !== '' ? (string) $v['condiciones'] : gtsus_condiciones_defecto(),
            'firma_taller' => gtsus_firma_valida($v['firma_taller'] ?? '') ? (string) $v['firma_taller'] : '',
            'firmante_taller' => trim($v['firmante_taller'] ?? ''),
        ];
    }
}

if (!function_exists('gtsus_firma_valida')) {
    /** Firma dibujada: imagen PNG en data URI y de tamaño razonable. */
    function gtsus_firma_valida(?string $data): bool
    {
        $data = (string) $data;
        return $data !== '' && strlen($data) < 1500000 && (bool) preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $data);
    }
}

/* ------------------------------------------------------------------ */
/* Lectura                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gtsus_vehiculos')) {
    /**
     * Vehículos que se pueden ceder: los marcados como de sustitución en su
     * ficha. Cada uno lleva `cedido` (id de la cesión abierta, o 0).
     * @return list<array<string,mixed>>
     */
    function gtsus_vehiculos(PDO $pdo, bool $todos = false): array
    {
        gtsus_ensure_schema($pdo);
        $sql = 'SELECT v.id, v.plate, v.brand, v.model, v.color, v.vin, v.mileage, COALESCE(f.vehiculo_sustitucion, 0) AS de_sustitucion,
                       COALESCE((SELECT MAX(s.id) FROM mod_gt_sust_cesiones s WHERE s.vehicle_id = v.id AND s.devuelto = 0 AND s.deleted_at IS NULL), 0) AS cedido,
                       (SELECT COUNT(*) FROM mod_gt_work_orders o WHERE o.vehicle_id = v.id) AS ordenes
                FROM mod_gt_vehicles v LEFT JOIN mod_gt_veh_ficha f ON f.vehicle_id = v.id'
            . ($todos ? '' : ' WHERE f.vehiculo_sustitucion = 1')
            . ' ORDER BY v.plate';
        try {
            return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtsus_vehiculos: ' . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('gtsus_lista')) {
    /**
     * Cesiones, las abiertas primero.
     * @param string $estado 'abiertas' | 'devueltas' | 'todas'
     */
    function gtsus_lista(PDO $pdo, string $estado = 'abiertas', string $q = ''): array
    {
        gtsus_ensure_schema($pdo);
        $w = ['s.deleted_at IS NULL'];
        $p = [];
        if ($estado === 'abiertas') {
            $w[] = 's.devuelto = 0';
        } elseif ($estado === 'devueltas') {
            $w[] = 's.devuelto = 1';
        }
        $q = trim($q);
        if ($q !== '') {
            $w[] = '(s.numero LIKE :q1 OR c.name LIKE :q2 OR ' . gtv_sql_norm('v.plate') . ' LIKE :q3)';
            $p[':q1'] = '%' . $q . '%';
            $p[':q2'] = '%' . $q . '%';
            $p[':q3'] = '%' . gtv_norm_matricula($q) . '%';
        }
        $sql = 'SELECT s.id, s.numero, s.client_id, s.vehicle_id, s.work_order_id, s.entrega_at, s.km_entrega, s.devuelto, s.devuelto_at, s.km_devolucion,
                       (s.firma_cliente IS NOT NULL AND s.firma_cliente <> \'\') AS firmada,
                       c.name AS client_name, v.plate, v.brand, v.model
                FROM mod_gt_sust_cesiones s
                LEFT JOIN clients c ON c.id = s.client_id
                LEFT JOIN mod_gt_vehicles v ON v.id = s.vehicle_id
                WHERE ' . implode(' AND ', $w) . '
                ORDER BY s.devuelto ASC, s.entrega_at DESC, s.id DESC LIMIT 300';
        try {
            $st = $pdo->prepare($sql);
            $st->execute($p);
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtsus_lista: ' . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('gtsus_cesion')) {
    function gtsus_cesion(PDO $pdo, int $id): ?array
    {
        gtsus_ensure_schema($pdo);
        try {
            $st = $pdo->prepare('SELECT s.*, c.name AS client_name, v.plate, v.brand, v.model, v.color, v.vin
                                 FROM mod_gt_sust_cesiones s
                                 LEFT JOIN clients c ON c.id = s.client_id
                                 LEFT JOIN mod_gt_vehicles v ON v.id = s.vehicle_id
                                 WHERE s.id = ? AND s.deleted_at IS NULL LIMIT 1');
            $st->execute([$id]);
            $r = $st->fetch(PDO::FETCH_ASSOC);
            return is_array($r) ? $r : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('gtsus_ordenes_abiertas')) {
    /** Órdenes sin entregar, para enlazar la cesión con la reparación del coche del cliente. */
    function gtsus_ordenes_abiertas(PDO $pdo, int $incluir = 0): array
    {
        try {
            // Abiertas, más la ya vinculada a la cesión aunque se haya entregado (si no, editar la desvincularía).
            $st = $pdo->prepare("SELECT o.id, o.client_id, v.plate, v.brand, v.model FROM mod_gt_work_orders o
                                 LEFT JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
                                 WHERE o.status <> 'entregado' OR o.id = ? ORDER BY o.id DESC LIMIT 500");
            $st->execute([$incluir]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
        if ($rows !== [] && function_exists('gtf_numeros')) {
            $nums = gtf_numeros($pdo, array_column($rows, 'id'));
            foreach ($rows as &$r) {
                $r['numero'] = $nums[(int) $r['id']] ?? ('#' . $r['id']);
            }
            unset($r);
        }
        return $rows;
    }
}

if (!function_exists('gtsus_cliente')) {
    /** Datos del cliente para el documento (nombre, NIF, domicilio y contacto, con lo que tenga el CRM). */
    function gtsus_cliente(PDO $pdo, int $clientId): array
    {
        if (function_exists('gtf_cliente_fiscal')) {
            $c = gtf_cliente_fiscal($pdo, $clientId);
            $dir = trim(implode(', ', array_filter([(string) ($c['direccion'] ?? ''), trim((string) ($c['cp'] ?? '') . ' ' . (string) ($c['poblacion'] ?? ''))])));
            return ['nombre' => (string) ($c['nombre'] ?? $c['name'] ?? ''), 'nif' => (string) ($c['nif'] ?? ''), 'direccion' => $dir, 'telefono' => (string) ($c['telefono'] ?? ''), 'email' => (string) ($c['email'] ?? '')];
        }
        $out = ['nombre' => '', 'nif' => '', 'direccion' => gtdoc_direccion_cliente($pdo, $clientId), 'telefono' => '', 'email' => ''];
        try {
            $st = $pdo->prepare('SELECT * FROM clients WHERE id = ? LIMIT 1');
            $st->execute([$clientId]);
            $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['nombre'] = (string) ($r['name'] ?? '');
            $out['telefono'] = (string) ($r['phone'] ?? '');
            $out['email'] = (string) ($r['email'] ?? '');
            foreach (['tax_id', 'nif', 'cif', 'dni'] as $k) {
                if (!empty($r[$k])) {
                    $out['nif'] = (string) $r[$k];
                    break;
                }
            }
        } catch (Throwable $e) {
        }
        return $out;
    }
}

if (!function_exists('gtsus_de_orden')) {
    /**
     * Situación del coche de sustitución de una orden: si el cliente lo necesita
     * (recepción / lista de espera) y sus cesiones.
     * @return array{necesita:bool,cesiones:list<array<string,mixed>>,abierta:?array}
     */
    function gtsus_de_orden(PDO $pdo, int $orderId): array
    {
        gtsus_ensure_schema($pdo);
        $out = ['necesita' => false, 'cesiones' => [], 'abierta' => null];
        try {
            $st = $pdo->prepare('SELECT necesita_sustitucion FROM mod_gt_work_orders WHERE id = ?');
            $st->execute([$orderId]);
            $out['necesita'] = (int) $st->fetchColumn() === 1;
        } catch (Throwable $e) {
        }
        try {
            $st = $pdo->prepare('SELECT s.id, s.numero, s.devuelto, s.entrega_at, v.plate FROM mod_gt_sust_cesiones s LEFT JOIN mod_gt_vehicles v ON v.id = s.vehicle_id WHERE s.work_order_id = ? AND s.deleted_at IS NULL ORDER BY s.id');
            $st->execute([$orderId]);
            $out['cesiones'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
        }
        foreach ($out['cesiones'] as $c) {
            if ((int) $c['devuelto'] === 0) {
                $out['abierta'] = $c;
            }
        }
        return $out;
    }
}

if (!function_exists('gtsus_de_vehiculos')) {
    /**
     * Situación de sustitución de varios vehículos (listado y ficha de Vehículos).
     * id => ['rol' => 'flota'|'cliente', 'texto' => …, 'tono' => …, 'cesion' => ?id, 'orden' => ?id, 'client_id' => ?id]
     * - flota: coche del taller para prestar (libre o fuera).
     * - cliente: su orden abierta pide coche de sustitución (pendiente o ya dado).
     */
    function gtsus_de_vehiculos(PDO $pdo, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        gtsus_ensure_schema($pdo);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        try {
            $st = $pdo->prepare('SELECT f.vehicle_id, (SELECT MAX(s.id) FROM mod_gt_sust_cesiones s WHERE s.vehicle_id = f.vehicle_id AND s.devuelto = 0 AND s.deleted_at IS NULL) AS cesion
                                 FROM mod_gt_veh_ficha f WHERE f.vehiculo_sustitucion = 1 AND f.vehicle_id IN (' . $in . ')');
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $fuera = (int) ($r['cesion'] ?? 0) > 0;
                $out[(int) $r['vehicle_id']] = ['rol' => 'flota', 'texto' => $fuera ? 'Sustitución · fuera' : 'Sustitución · libre', 'tono' => $fuera ? 'warning' : 'success', 'cesion' => $fuera ? (int) $r['cesion'] : null, 'orden' => null, 'client_id' => null];
            }
        } catch (Throwable $e) {
        }
        try {
            $st = $pdo->prepare("SELECT o.id, o.vehicle_id, o.client_id, COALESCE(o.necesita_sustitucion, 0) AS necesita,
                                        (SELECT MAX(s.id) FROM mod_gt_sust_cesiones s WHERE s.work_order_id = o.id AND s.devuelto = 0 AND s.deleted_at IS NULL) AS cesion
                                 FROM mod_gt_work_orders o WHERE o.status <> 'entregado' AND o.vehicle_id IN (" . $in . ') ORDER BY o.id');
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $vid = (int) $r['vehicle_id'];
                if (isset($out[$vid]) && $out[$vid]['rol'] === 'flota') {
                    continue;
                }
                if ((int) ($r['cesion'] ?? 0) > 0) {
                    $out[$vid] = ['rol' => 'cliente', 'texto' => 'Con coche de sustitución', 'tono' => 'info', 'cesion' => (int) $r['cesion'], 'orden' => (int) $r['id'], 'client_id' => (int) $r['client_id']];
                } elseif ((int) $r['necesita'] === 1) {
                    $out[$vid] = ['rol' => 'cliente', 'texto' => 'Necesita coche de sustitución', 'tono' => 'warning', 'cesion' => null, 'orden' => (int) $r['id'], 'client_id' => (int) $r['client_id']];
                } elseif (!isset($out[$vid])) {
                    $out[$vid] = ['rol' => 'cliente', 'texto' => '', 'tono' => 'neutral', 'cesion' => null, 'orden' => (int) $r['id'], 'client_id' => (int) $r['client_id']];
                }
            }
        } catch (Throwable $e) {
            // Instalación sin la columna necesita_sustitucion todavía: sin aviso.
        }
        return $out;
    }
}

/* ------------------------------------------------------------------ */
/* Escritura                                                          */
/* ------------------------------------------------------------------ */

if (!function_exists('gtsus_fecha_hora')) {
    /** Fecha (Y-m-d o d/m/Y) + hora (HH:MM) → 'Y-m-d H:i:s', o null. */
    function gtsus_fecha_hora(string $fecha, string $hora): ?string
    {
        $fecha = trim($fecha);
        $hora = trim($hora) !== '' ? trim($hora) : '00:00';
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $fecha, $m)) {
            $fecha = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $hora, $h)) {
            return null;
        }
        [$y, $mo, $d] = array_map('intval', explode('-', $fecha));
        if (!checkdate($mo, $d, $y)) {
            return null;
        }
        return sprintf('%s %02d:%02d:00', $fecha, (int) $h[1], (int) $h[2]);
    }
}

if (!function_exists('gtsus_km')) {
    function gtsus_km($raw): ?int
    {
        $n = preg_replace('/[^\d]/', '', (string) $raw);
        return $n === '' ? null : (int) $n;
    }
}

if (!function_exists('gtsus_guardar')) {
    /**
     * Alta o edición de la cesión. En el alta asigna el número correlativo del año.
     * @return array{ok:bool,error?:string,message?:string,id?:int}
     */
    function gtsus_guardar(PDO $pdo, array $post, int $userId): array
    {
        gtsus_ensure_schema($pdo);
        $id = (int) ($post['cesion_id'] ?? 0);
        $antes = $id > 0 ? gtsus_cesion($pdo, $id) : null;
        if ($id > 0 && $antes === null) {
            return ['ok' => false, 'error' => 'La cesión no existe.'];
        }
        $clientId = (int) ($post['client_id'] ?? 0);
        $vehicleId = (int) ($post['vehicle_id'] ?? 0);
        $entrega = gtsus_fecha_hora((string) ($post['entrega_fecha'] ?? ''), (string) ($post['entrega_hora'] ?? ''));
        if ($clientId <= 0) {
            return ['ok' => false, 'error' => 'Elige el cliente al que se cede el vehículo.'];
        }
        if ($vehicleId <= 0) {
            return ['ok' => false, 'error' => 'Elige el vehículo de sustitución.'];
        }
        if ($entrega === null) {
            return ['ok' => false, 'error' => 'La fecha y la hora de entrega no son válidas.'];
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE id = ?');
        $st->execute([$clientId]);
        if ((int) $st->fetchColumn() === 0) {
            return ['ok' => false, 'error' => 'El cliente no existe.'];
        }
        $st = $pdo->prepare('SELECT plate FROM mod_gt_vehicles WHERE id = ?');
        $st->execute([$vehicleId]);
        $plate = $st->fetchColumn();
        if ($plate === false) {
            return ['ok' => false, 'error' => 'El vehículo no existe.'];
        }
        // Un vehículo no se puede ceder dos veces a la vez.
        $st = $pdo->prepare('SELECT numero FROM mod_gt_sust_cesiones WHERE vehicle_id = ? AND devuelto = 0 AND deleted_at IS NULL AND id <> ? LIMIT 1');
        $st->execute([$vehicleId, $id]);
        $abierta = $st->fetchColumn();
        if ($abierta !== false) {
            return ['ok' => false, 'error' => 'El vehículo ' . $plate . ' ya está cedido (documento ' . $abierta . ') y no se ha devuelto.'];
        }
        $orderId = (int) ($post['work_order_id'] ?? 0);
        if ($orderId > 0) {
            $st = $pdo->prepare('SELECT client_id FROM mod_gt_work_orders WHERE id = ?');
            $st->execute([$orderId]);
            $oc = $st->fetchColumn();
            if ($oc === false) {
                return ['ok' => false, 'error' => 'La orden de trabajo no existe.'];
            }
            if ((int) $oc !== $clientId) {
                return ['ok' => false, 'error' => 'La orden de trabajo elegida es de otro cliente.'];
            }
        }
        $dep = (string) ($post['deposito_entrega'] ?? '');
        $neu = (string) ($post['neumaticos_entrega'] ?? '');
        $firma = trim((string) ($post['firma_cliente'] ?? ''));
        if ($firma !== '' && !gtsus_firma_valida($firma)) {
            return ['ok' => false, 'error' => 'La firma no es válida. Bórrala y vuelve a firmar.'];
        }
        $txt = static fn (string $k, int $max = 4000): ?string => ($v = trim((string) ($post[$k] ?? ''))) !== '' ? mb_substr($v, 0, $max) : null;
        $datos = [
            'client_id' => $clientId,
            'vehicle_id' => $vehicleId,
            'work_order_id' => $orderId > 0 ? $orderId : null,
            'entrega_at' => $entrega,
            'km_entrega' => gtsus_km($post['km_entrega'] ?? ''),
            'deposito_entrega' => array_key_exists($dep, gtsus_deposito_opciones()) ? $dep : null,
            'neumaticos_entrega' => array_key_exists($neu, gtsus_neumaticos_opciones()) ? $neu : null,
            'danos_entrega' => $txt('danos_entrega'),
            'observaciones' => $txt('observaciones'),
            'condiciones' => $txt('condiciones', 20000) ?? gtsus_ajustes($pdo)['condiciones'],
        ];
        $ahora = gtsus_now();
        try {
            $pdo->beginTransaction();
            if ($antes === null) {
                $anio = (int) substr($entrega, 0, 4);
                $st = $pdo->prepare('SELECT COALESCE(MAX(secuencia), 0) + 1 FROM mod_gt_sust_cesiones WHERE anio = ?');
                $st->execute([$anio]);
                $sec = (int) $st->fetchColumn();
                $datos += [
                    'anio' => $anio,
                    'secuencia' => $sec,
                    'numero' => sprintf('SUST-%04d-%04d', $anio, $sec),
                    'firma_taller' => gtsus_ajustes($pdo)['firma_taller'] ?: null,
                    'created_by' => $userId ?: null,
                    'created_at' => $ahora,
                ];
                if ($firma !== '') {
                    $datos['firma_cliente'] = $firma;
                    $datos['firma_cliente_at'] = $ahora;
                }
                $datos['updated_at'] = $ahora;
                $cols = array_keys($datos);
                $pdo->prepare('INSERT INTO mod_gt_sust_cesiones (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
                    ->execute(array_values($datos));
                $id = (int) $pdo->lastInsertId();
            } else {
                if ($firma !== '') {
                    $datos['firma_cliente'] = $firma;
                    $datos['firma_cliente_at'] = $ahora;
                } elseif (!empty($post['firma_borrar'])) {
                    $datos['firma_cliente'] = null;
                    $datos['firma_cliente_at'] = null;
                }
                $datos['updated_at'] = $ahora;
                $pdo->prepare('UPDATE mod_gt_sust_cesiones SET ' . implode(', ', array_map(static fn ($c) => $c . ' = ?', array_keys($datos))) . ' WHERE id = ?')
                    ->execute(array_merge(array_values($datos), [$id]));
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtsus_guardar: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo guardar la cesión.'];
        }
        $aviso = '';
        if ($datos['km_entrega'] !== null && ($antes === null || (int) ($antes['km_entrega'] ?? 0) !== $datos['km_entrega'])) {
            $aviso = gtv_km_registrar($pdo, $vehicleId, null, (int) $datos['km_entrega'], 'manual', $userId, $entrega);
        }
        $c = gtsus_cesion($pdo, $id);
        return ['ok' => true, 'id' => $id, 'message' => ($antes === null ? 'Cesión ' . ($c['numero'] ?? '') . ' creada.' : 'Cesión guardada.') . ($aviso !== '' ? ' ' . $aviso : '')];
    }
}

if (!function_exists('gtsus_marcar_flota')) {
    /**
     * Marca o desmarca un vehículo como «coche de sustitución del taller»
     * (mod_gt_veh_ficha.vehiculo_sustitucion). Crea la ficha técnica si el
     * vehículo aún no la tiene. No se desmarca un coche que está fuera.
     */
    function gtsus_marcar_flota(PDO $pdo, int $vehicleId, bool $si, int $userId): array
    {
        gtsus_ensure_schema($pdo);
        $st = $pdo->prepare('SELECT plate FROM mod_gt_vehicles WHERE id = ?');
        $st->execute([$vehicleId]);
        $plate = $st->fetchColumn();
        if ($plate === false) {
            return ['ok' => false, 'error' => 'El vehículo no existe.'];
        }
        if ($si) {
            // Un coche que ha entrado al taller con orden de trabajo es de un cliente, no de la flota del taller.
            $st = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_work_orders WHERE vehicle_id = ?');
            $st->execute([$vehicleId]);
            $yaMarcado = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_veh_ficha WHERE vehicle_id = ? AND vehiculo_sustitucion = 1');
            $yaMarcado->execute([$vehicleId]);
            if ((int) $st->fetchColumn() > 0 && (int) $yaMarcado->fetchColumn() === 0) {
                return ['ok' => false, 'error' => 'El ' . $plate . ' tiene órdenes de trabajo: es el coche de un cliente y no se puede usar como coche de sustitución. Da de alta el coche del taller como vehículo nuevo.'];
            }
        }
        if (!$si) {
            $st = $pdo->prepare('SELECT numero FROM mod_gt_sust_cesiones WHERE vehicle_id = ? AND devuelto = 0 AND deleted_at IS NULL LIMIT 1');
            $st->execute([$vehicleId]);
            $num = $st->fetchColumn();
            if ($num !== false) {
                return ['ok' => false, 'error' => 'El ' . $plate . ' está cedido (' . $num . '). Registra su devolución antes de quitarlo de los coches de sustitución.'];
            }
        }
        $ahora = gtsus_now();
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_veh_ficha WHERE vehicle_id = ?');
            $st->execute([$vehicleId]);
            if ((int) $st->fetchColumn() > 0) {
                $pdo->prepare('UPDATE mod_gt_veh_ficha SET vehiculo_sustitucion = ?, updated_at = ?, updated_by = ? WHERE vehicle_id = ?')->execute([$si ? 1 : null, $ahora, $userId ?: null, $vehicleId]);
            } else {
                $pdo->prepare("INSERT INTO mod_gt_veh_ficha (vehicle_id, tipo, sin_matricula, vehiculo_sustitucion, created_at, updated_at, updated_by) VALUES (?, 'turismo', 0, ?, ?, ?, ?)")->execute([$vehicleId, $si ? 1 : null, $ahora, $ahora, $userId ?: null]);
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtsus_marcar_flota: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo cambiar el vehículo.'];
        }
        if (function_exists('gtv_actividad_add')) {
            gtv_actividad_add($pdo, $vehicleId, 'edicion', $si ? 'Marcado como coche de sustitución' : 'Ya no es coche de sustitución', [['campo' => 'Vehículo de sustitución (del taller)', 'antes' => $si ? '—' : 'Sí', 'despues' => $si ? 'Sí' : '—']], $userId);
        }
        return ['ok' => true, 'message' => $si ? 'El ' . $plate . ' ya es coche de sustitución: se puede ceder desde Sustitución coche.' : 'El ' . $plate . ' ya no es coche de sustitución.'];
    }
}

if (!function_exists('gtsus_devolver')) {
    /** Marca la devolución (fecha, km, depósito y daños) o la deshace. */
    function gtsus_devolver(PDO $pdo, array $post, int $userId): array
    {
        $id = (int) ($post['cesion_id'] ?? 0);
        $c = $id > 0 ? gtsus_cesion($pdo, $id) : null;
        if ($c === null) {
            return ['ok' => false, 'error' => 'La cesión no existe.'];
        }
        if (!empty($post['deshacer'])) {
            $st = $pdo->prepare('SELECT numero FROM mod_gt_sust_cesiones WHERE vehicle_id = ? AND devuelto = 0 AND deleted_at IS NULL AND id <> ? LIMIT 1');
            $st->execute([(int) $c['vehicle_id'], $id]);
            $otra = $st->fetchColumn();
            if ($otra !== false) {
                return ['ok' => false, 'error' => 'No se puede reabrir: el vehículo ya está cedido en el documento ' . $otra . '.'];
            }
            $pdo->prepare('UPDATE mod_gt_sust_cesiones SET devuelto = 0, devuelto_at = NULL, km_devolucion = NULL, deposito_devolucion = NULL, danos_devolucion = NULL, updated_at = ? WHERE id = ?')
                ->execute([gtsus_now(), $id]);
            return ['ok' => true, 'id' => $id, 'message' => 'Devolución anulada: el vehículo vuelve a constar como cedido.'];
        }
        $cuando = gtsus_fecha_hora((string) ($post['devuelto_fecha'] ?? ''), (string) ($post['devuelto_hora'] ?? ''));
        if ($cuando === null) {
            return ['ok' => false, 'error' => 'La fecha y la hora de devolución no son válidas.'];
        }
        if ($cuando < (string) $c['entrega_at']) {
            return ['ok' => false, 'error' => 'La devolución no puede ser anterior a la entrega.'];
        }
        $km = gtsus_km($post['km_devolucion'] ?? '');
        if ($km !== null && $c['km_entrega'] !== null && $km < (int) $c['km_entrega']) {
            return ['ok' => false, 'error' => 'Los km de devolución (' . $km . ') son menos que los de la entrega (' . (int) $c['km_entrega'] . ').'];
        }
        $dep = (string) ($post['deposito_devolucion'] ?? '');
        $danos = trim((string) ($post['danos_devolucion'] ?? ''));
        $pdo->prepare('UPDATE mod_gt_sust_cesiones SET devuelto = 1, devuelto_at = ?, km_devolucion = ?, deposito_devolucion = ?, danos_devolucion = ?, updated_at = ? WHERE id = ?')
            ->execute([$cuando, $km, array_key_exists($dep, gtsus_deposito_opciones()) ? $dep : null, $danos !== '' ? mb_substr($danos, 0, 4000) : null, gtsus_now(), $id]);
        $aviso = $km !== null ? gtv_km_registrar($pdo, (int) $c['vehicle_id'], null, $km, 'manual', $userId, $cuando) : '';
        return ['ok' => true, 'id' => $id, 'message' => 'Vehículo devuelto.' . ($aviso !== '' ? ' ' . $aviso : '')];
    }
}

if (!function_exists('gtsus_eliminar')) {
    function gtsus_eliminar(PDO $pdo, int $id): array
    {
        $c = $id > 0 ? gtsus_cesion($pdo, $id) : null;
        if ($c === null) {
            return ['ok' => false, 'error' => 'La cesión no existe.'];
        }
        $pdo->prepare('UPDATE mod_gt_sust_cesiones SET deleted_at = ? WHERE id = ?')->execute([gtsus_now(), $id]);
        return ['ok' => true, 'message' => 'Cesión ' . $c['numero'] . ' eliminada.'];
    }
}

if (!function_exists('gtsus_ajustes_guardar')) {
    function gtsus_ajustes_guardar(PDO $pdo, array $post): array
    {
        gtsus_ensure_schema($pdo);
        $firma = trim((string) ($post['firma_taller'] ?? ''));
        if ($firma !== '' && !gtsus_firma_valida($firma)) {
            return ['ok' => false, 'error' => 'La firma del taller no es válida. Bórrala y vuelve a firmar.'];
        }
        $valores = [
            'condiciones' => mb_substr(trim((string) ($post['condiciones'] ?? '')), 0, 20000),
            'firmante_taller' => mb_substr(trim((string) ($post['firmante_taller'] ?? '')), 0, 190),
        ];
        if ($firma !== '') {
            $valores['firma_taller'] = $firma;
        } elseif (!empty($post['firma_borrar'])) {
            $valores['firma_taller'] = '';
        }
        try {
            foreach ($valores as $k => $v) {
                $pdo->prepare('DELETE FROM mod_gt_sust_ajustes WHERE clave = ?')->execute([$k]);
                $pdo->prepare('INSERT INTO mod_gt_sust_ajustes (clave, valor, updated_at) VALUES (?, ?, ?)')->execute([$k, $v, gtsus_now()]);
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtsus_ajustes_guardar: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudieron guardar los ajustes.'];
        }
        return ['ok' => true, 'message' => 'Ajustes de la cesión guardados.'];
    }
}

/* ------------------------------------------------------------------ */
/* Documento imprimible                                               */
/* ------------------------------------------------------------------ */

if (!function_exists('gtsus_html_documento')) {
    /**
     * Documento de cesión listo para imprimir. Lo que no está firmado o no se ha
     * rellenado (devolución) sale con huecos para completarlo a mano.
     */
    function gtsus_html_documento(PDO $pdo, int $id): string
    {
        $c = gtsus_cesion($pdo, $id);
        if ($c === null) {
            return '';
        }
        $h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $f = static fn (?string $v, bool $hora = true): string => $v ? date($hora ? 'd/m/Y H:i' : 'd/m/Y', strtotime($v)) : '';
        $hueco = '<span class="linea">&nbsp;</span>';
        $val = static fn ($v) => ($v !== null && $v !== '') ? $h($v) : $hueco;
        $e = gtdoc_empresa($pdo);
        $aj = gtdoc_ajustes($pdo);
        $sus = gtsus_ajustes($pdo);
        $cli = gtsus_cliente($pdo, (int) $c['client_id']);
        $dep = gtsus_deposito_opciones();
        $neu = gtsus_neumaticos_opciones();
        $orden = '';
        if ((int) ($c['work_order_id'] ?? 0) > 0) {
            $orden = function_exists('gtf_numero') ? gtf_numero($pdo, (int) $c['work_order_id']) : '#' . (int) $c['work_order_id'];
        }
        $firmaTaller = (string) ($c['firma_taller'] ?? '') !== '' ? (string) $c['firma_taller'] : $sus['firma_taller'];
        $km = static fn ($v): string => $v !== null && $v !== '' ? number_format((int) $v, 0, ',', '.') . ' km' : '';
        return '<h1>Documento de cesión de vehículo de sustitución</h1>'
            . '<p class="sub"><b>Nº ' . $h($c['numero']) . '</b>' . ($orden !== '' ? ' · Orden de trabajo ' . $h($orden) : '') . '</p>'
            . gtdoc_cabecera_taller($e, $aj)
            . '<h2>Cliente (cesionario)</h2><table><tbody>'
            . '<tr><th>Nombre</th><td>' . $val($cli['nombre'] ?: ($c['client_name'] ?? '')) . '</td><th>NIF / DNI</th><td>' . $val($cli['nif']) . '</td></tr>'
            . '<tr><th>Domicilio</th><td colspan="3">' . $val($cli['direccion']) . '</td></tr>'
            . '<tr><th>Teléfono</th><td>' . $val($cli['telefono']) . '</td><th>Correo</th><td>' . $val($cli['email']) . '</td></tr>'
            . '<tr><th>Permiso de conducir</th><td>' . $hueco . '</td><th>Válido hasta</th><td>' . $hueco . '</td></tr>'
            . '</tbody></table>'
            . '<h2>Vehículo cedido</h2><table><tbody>'
            . '<tr><th>Matrícula</th><td><b>' . $val($c['plate']) . '</b></td><th>Marca y modelo</th><td>' . $val(trim((string) $c['brand'] . ' ' . (string) $c['model'])) . '</td></tr>'
            . '<tr><th>Bastidor</th><td>' . $val($c['vin']) . '</td><th>Color</th><td>' . $val(preg_match('/^#[0-9a-f]{6}$/i', (string) $c['color']) ? '' : $c['color']) . '</td></tr>'
            . '</tbody></table>'
            . '<h2>Entrega</h2><table><tbody>'
            . '<tr><th>Fecha y hora</th><td>' . $h($f($c['entrega_at'])) . '</td><th>Km</th><td>' . $val($km($c['km_entrega'])) . '</td></tr>'
            . '<tr><th>Depósito</th><td>' . $val($dep[(string) $c['deposito_entrega']] ?? '') . '</td><th>Neumáticos</th><td>' . $val($neu[(string) $c['neumaticos_entrega']] ?? '') . '</td></tr>'
            . '<tr><th>Daños previos a la entrega</th><td colspan="3">' . ((string) $c['danos_entrega'] !== '' ? nl2br($h($c['danos_entrega'])) : 'Sin daños anotados.') . '</td></tr>'
            . '</tbody></table>'
            . '<h2>Devolución</h2><table><tbody>'
            . '<tr><th>Fecha y hora</th><td>' . $val($f($c['devuelto_at'] ?? null)) . '</td><th>Km</th><td>' . $val($km($c['km_devolucion'] ?? null)) . '</td></tr>'
            . '<tr><th>Depósito</th><td>' . $val($dep[(string) ($c['deposito_devolucion'] ?? '')] ?? '') . '</td><th>Km recorridos</th><td>' . $val(((int) $c['devuelto'] === 1 && $c['km_devolucion'] !== null && $c['km_entrega'] !== null) ? $km((int) $c['km_devolucion'] - (int) $c['km_entrega']) : '') . '</td></tr>'
            . '<tr><th>Daños a la devolución</th><td colspan="3">' . ((int) $c['devuelto'] === 1 ? ((string) ($c['danos_devolucion'] ?? '') !== '' ? nl2br($h($c['danos_devolucion'])) : 'Sin daños nuevos.') : $hueco . '<br>' . $hueco) . '</td></tr>'
            . '</tbody></table>'
            . ((string) ($c['observaciones'] ?? '') !== '' ? '<h2>Observaciones</h2><p>' . nl2br($h($c['observaciones'])) . '</p>' : '')
            . '<h2>Condiciones</h2><p class="legal">' . nl2br($h((string) ($c['condiciones'] ?: $sus['condiciones']))) . '</p>'
            . '<div class="firmas">'
            . '<div><p class="sub">Por el taller' . ($sus['firmante_taller'] !== '' ? ': ' . $h($sus['firmante_taller']) : '') . '</p>' . ($firmaTaller !== '' ? '<img src="' . $h($firmaTaller) . '" alt="Firma del taller">' : '<div class="hueco"></div>') . '<p class="sub">Firma y sello</p></div>'
            . '<div><p class="sub">El cliente: ' . $h($cli['nombre'] ?: ($c['client_name'] ?? '')) . '</p>' . ((string) ($c['firma_cliente'] ?? '') !== '' ? '<img src="' . $h($c['firma_cliente']) . '" alt="Firma del cliente"><p class="sub">Firmado el ' . $h($f($c['firma_cliente_at'] ?? null)) . '</p>' : '<div class="hueco"></div><p class="sub">Firma, DNI y fecha</p>') . '</div>'
            . '</div>'
            . '<div class="firmas"><div><p class="sub">Devolución recibida por el taller</p><div class="hueco"></div></div><div><p class="sub">Devuelto por el cliente</p><div class="hueco"></div></div></div>'
            . '<p class="legal">' . $h(gtdoc_rgpd_texto($aj, $e)) . '</p>'
            . ($aj['pie'] !== '' ? '<p class="pie">' . nl2br($h($aj['pie'])) . '</p>' : '');
    }
}

if (!function_exists('gtsus_css')) {
    function gtsus_css(): string
    {
        return gtdoc_css() . '.linea{display:inline-block;min-width:150px;border-bottom:1px dotted #999}';
    }
}
