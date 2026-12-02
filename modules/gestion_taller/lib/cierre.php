<?php
/**
 * Cierre económico y documental de la orden (1.7.0):
 *  - Cobros múltiples (anticipo, pago, devolución) en mod_gt_cobros. Las columnas
 *    payment_* de mod_gt_work_orders quedan como RESUMEN calculado de esos cobros
 *    (las siguen leyendo listados, panel, historial y la app).
 *  - Presupuesto del cliente: envío con validez y texto legal, visto, aprobación
 *    parcial, aclaración y firma (columnas nuevas en mod_gt_estimates).
 *  - Hojas imprimibles de presupuesto y de orden con los datos de empresa.
 */

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/presupuesto_comun.php';

if (!function_exists('gtcie_ensure_schema')) {
    /** Tabla de cobros (bloque gtcob) y columnas nuevas. Llamar fuera de transacción. */
    function gtcie_ensure_schema(PDO $pdo): void
    {
        static $hecho = false;
        if ($hecho) {
            return;
        }
        $hecho = true;
        gt_workshop_ensure_operational_schema($pdo);
        $lite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
        $sql = (string) @file_get_contents(__DIR__ . '/../db/' . ($lite ? 'install.sqlite.sql' : 'install.mysql.sql'));
        $ini = strpos($sql, '-- ===== gtcob:inicio');
        $fin = strpos($sql, '-- ===== gtcob:fin');
        if ($ini !== false && $fin !== false) {
            foreach (preg_split('/;\s*\R/', substr($sql, $ini, $fin - $ini)) ?: [] as $st) {
                $st = trim((string) preg_replace('/^\s*--.*$/m', '', $st));
                if ($st === '') {
                    continue;
                }
                try {
                    $pdo->exec($st);
                } catch (Throwable $e) {
                    error_log('[gestion_taller] gtcie_ensure_schema: ' . $e->getMessage());
                }
            }
        }
        foreach ([
            ['mod_gt_estimates', 'sent_at', 'TEXT NULL', 'DATETIME NULL'],
            ['mod_gt_estimates', 'viewed_at', 'TEXT NULL', 'DATETIME NULL'],
            ['mod_gt_estimates', 'valid_until', 'TEXT NULL', 'DATE NULL'],
            ['mod_gt_estimates', 'legal_text', 'TEXT NULL', 'TEXT NULL'],
            ['mod_gt_estimates', 'client_signature', 'TEXT NULL', 'LONGTEXT NULL'],
            ['mod_gt_estimates', 'client_request', 'TEXT NULL', 'TEXT NULL'],
            ['mod_gt_parts_used', 'descuento_pct', 'NUMERIC NOT NULL DEFAULT 0', 'DECIMAL(5,2) NOT NULL DEFAULT 0'],
            ['mod_gt_labor_entries', 'descuento_pct', 'NUMERIC NOT NULL DEFAULT 0', 'DECIMAL(5,2) NOT NULL DEFAULT 0'],
            ['mod_gt_work_orders', 'presupuesto_opcion', "TEXT NULL", "VARCHAR(20) NULL"],
            ['mod_gt_work_orders', 'presupuesto_limite', 'NUMERIC NULL', 'DECIMAL(12,2) NULL'],
            ['mod_gt_work_orders', 'piezas_sustituidas', "TEXT NULL", "VARCHAR(20) NULL"],
            // Resguardo de depósito: tiempo previsto, autorizaciones SÍ/NO y firma del taller.
            ['mod_gt_work_orders', 'tiempo_previsto_h', 'NUMERIC NULL', 'DECIMAL(6,2) NULL'],
            ['mod_gt_work_orders', 'acepta_desmontaje', 'TEXT NULL', 'VARCHAR(2) NULL'],
            ['mod_gt_work_orders', 'ocultos_opcion', 'TEXT NULL', 'VARCHAR(2) NULL'],
            ['mod_gt_work_orders', 'ocultos_pct', 'NUMERIC NULL', 'DECIMAL(5,2) NULL'],
            ['mod_gt_work_orders', 'autoriza_conduccion', 'TEXT NULL', 'VARCHAR(2) NULL'],
            ['mod_gt_work_orders', 'piezas_usadas', 'TEXT NULL', 'VARCHAR(2) NULL'],
            ['mod_gt_work_orders', 'piezas_usadas_detalle', 'TEXT NULL', 'VARCHAR(190) NULL'],
            ['mod_gt_work_orders', 'intake_signature_taller', 'TEXT NULL', 'LONGTEXT NULL'],
            ['mod_gt_work_orders', 'necesita_sustitucion', 'INTEGER NOT NULL DEFAULT 0', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['mod_gt_work_orders', 'firma_papel', 'INTEGER NOT NULL DEFAULT 0', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ] as [$t, $c, $dl, $dm]) {
            gt_ensure_column($pdo, $t, $c, $c . ' ' . $dl, $c . ' ' . $dm);
        }
    }
}

/* ------------------------------------------------------------------ */
/* Cobros                                                              */
/* ------------------------------------------------------------------ */

if (!function_exists('gtcob_tipos')) {
    function gtcob_tipos(): array
    {
        return ['anticipo' => 'Anticipo / señal', 'pago' => 'Pago', 'devolucion' => 'Devolución al cliente'];
    }
}

if (!function_exists('gtcob_total_orden')) {
    /** Importe a cobrar: el presupuesto de la orden (misma cuenta en toda la app). */
    function gtcob_total_orden(PDO $pdo, int $orderId): float
    {
        return (float) (gtdoc_totales($pdo, $orderId)['total'] ?? 0);
    }
}

if (!function_exists('gtdoc_totales')) {
    /** Totales del presupuesto con el IVA de la orden (mismo cálculo que la pestaña Presupuesto). */
    function gtdoc_totales(PDO $pdo, int $orderId): array
    {
        if (!function_exists('gtot_presupuesto_totales') && is_file(__DIR__ . '/orden_flujo.php')) {
            require_once __DIR__ . '/orden_flujo.php';
        }
        if (function_exists('gtot_presupuesto_totales')) {
            return gtot_presupuesto_totales($pdo, $orderId);
        }
        return gt_presupuesto_totales($pdo, $orderId, gt_presupuesto_iva_pct($pdo, $orderId, 21.0));
    }
}

if (!function_exists('gtcob_cobros')) {
    /**
     * Cobros de la orden, el más reciente primero. La primera vez, un importe cobrado
     * registrado antes de 1.7.0 (solo en la orden) se convierte en un cobro.
     */
    function gtcob_cobros(PDO $pdo, int $orderId): array
    {
        gtcie_ensure_schema($pdo);
        $st = $pdo->prepare('SELECT c.*, u.name AS user_nombre FROM mod_gt_cobros c LEFT JOIN users u ON u.id = c.user_id WHERE c.work_order_id = ? ORDER BY c.fecha DESC, c.id DESC');
        $st->execute([$orderId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows === []) {
            $o = $pdo->prepare('SELECT paid_amount, payment_method, paid_at, updated_at FROM mod_gt_work_orders WHERE id = ?');
            $o->execute([$orderId]);
            $ord = $o->fetch(PDO::FETCH_ASSOC);
            if ($ord && (float) ($ord['paid_amount'] ?? 0) > 0) {
                $pdo->prepare("INSERT INTO mod_gt_cobros (work_order_id, tipo, importe, metodo, fecha, nota, created_at) VALUES (?, 'pago', ?, ?, ?, 'Cobro registrado antes de los cobros detallados', ?)")
                    ->execute([$orderId, round((float) $ord['paid_amount'], 2), $ord['payment_method'] ?: null, $ord['paid_at'] ?: ($ord['updated_at'] ?: date('Y-m-d H:i:s')), date('Y-m-d H:i:s')]);
                $st->execute([$orderId]);
                $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
        }
        return $rows;
    }
}

if (!function_exists('gtcob_resumen')) {
    /** @return array{total:float,anticipos:float,cobrado:float,devuelto:float,pendiente:float,estado:string,sin_cobro:bool} */
    function gtcob_resumen(PDO $pdo, int $orderId, ?array $cobros = null): array
    {
        $cobros ??= gtcob_cobros($pdo, $orderId);
        $total = round(gtcob_total_orden($pdo, $orderId), 2);
        $ant = 0.0;
        $pag = 0.0;
        $dev = 0.0;
        foreach ($cobros as $c) {
            $imp = (float) $c['importe'];
            match ((string) $c['tipo']) {
                'anticipo' => $ant += $imp,
                'devolucion' => $dev += $imp,
                default => $pag += $imp,
            };
        }
        $cobrado = round($ant + $pag - $dev, 2);
        $o = $pdo->prepare('SELECT payment_status FROM mod_gt_work_orders WHERE id = ?');
        $o->execute([$orderId]);
        $sinCobro = (string) $o->fetchColumn() === 'waived';
        $estado = $sinCobro ? 'waived' : ($cobrado <= 0.004 ? 'pending' : ($total > 0 && $cobrado + 0.004 >= $total ? 'paid' : 'partial'));
        return [
            'total' => $total,
            'anticipos' => round($ant, 2),
            'cobrado' => $cobrado,
            'devuelto' => round($dev, 2),
            'pendiente' => $sinCobro ? 0.0 : round(max(0.0, $total - $cobrado), 2),
            'estado' => $estado,
            'sin_cobro' => $sinCobro,
        ];
    }
}

if (!function_exists('gtcob_sincronizar')) {
    /** Recalcula el resumen payment_* de la orden a partir de sus cobros. */
    function gtcob_sincronizar(PDO $pdo, int $orderId): array
    {
        $cobros = gtcob_cobros($pdo, $orderId);
        $r = gtcob_resumen($pdo, $orderId, $cobros);
        $ultimo = $cobros[0] ?? null;
        $pdo->prepare('UPDATE mod_gt_work_orders SET payment_status = ?, paid_amount = ?, payment_method = COALESCE(?, payment_method), paid_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([
                $r['estado'],
                $r['cobrado'],
                $ultimo['metodo'] ?? null,
                $r['estado'] === 'paid' ? ($ultimo['fecha'] ?? date('Y-m-d H:i:s')) : null,
                $orderId,
            ]);
        return $r;
    }
}

if (!function_exists('gtcob_registrar')) {
    /**
     * Da de alta un cobro y recalcula el resumen. Transaccional.
     * @return array{ok:bool,message?:string,error?:string}
     */
    function gtcob_registrar(PDO $pdo, int $orderId, string $tipo, float $importe, string $metodo, ?string $fecha, string $referencia, string $nota, ?int $uid): array
    {
        gtcie_ensure_schema($pdo);
        if (!isset(gtcob_tipos()[$tipo])) {
            return ['ok' => false, 'error' => 'Tipo de cobro no válido.'];
        }
        $importe = round($importe, 2);
        if ($importe <= 0) {
            return ['ok' => false, 'error' => 'Indica un importe mayor que cero.'];
        }
        if ($metodo !== '' && !isset(gt_payment_method_options()[$metodo])) {
            return ['ok' => false, 'error' => 'Forma de pago no válida.'];
        }
        $antes = gtcob_resumen($pdo, $orderId);
        if ($tipo === 'devolucion' && $importe > $antes['cobrado'] + 0.004) {
            return ['ok' => false, 'error' => 'No se puede devolver más de lo cobrado (' . number_format($antes['cobrado'], 2, ',', '.') . ' €).'];
        }
        $fecha = $fecha ?: date('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO mod_gt_cobros (work_order_id, tipo, importe, metodo, fecha, referencia, nota, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$orderId, $tipo, $importe, $metodo !== '' ? $metodo : null, $fecha, $referencia !== '' ? mb_substr($referencia, 0, 120) : null, $nota !== '' ? mb_substr($nota, 0, 255) : null, $uid, date('Y-m-d H:i:s')]);
            if ($antes['sin_cobro']) {
                // Registrar un cobro quita la marca «Sin cobro».
                $pdo->prepare("UPDATE mod_gt_work_orders SET payment_status = 'pending' WHERE id = ?")->execute([$orderId]);
            }
            $r = gtcob_sincronizar($pdo, $orderId);
            $metodoTxt = $metodo !== '' ? ' · ' . (gt_payment_method_options()[$metodo] ?? $metodo) : '';
            $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'payment', ?, ?, 0, ?)")
                ->execute([$orderId, gtcob_tipos()[$tipo] . ' registrado', number_format($importe, 2, ',', '.') . ' €' . $metodoTxt . ' · pendiente ' . number_format($r['pendiente'], 2, ',', '.') . ' €', $uid]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        return ['ok' => true, 'message' => gtcob_tipos()[$tipo] . ' de ' . number_format($importe, 2, ',', '.') . ' € registrado. Pendiente: ' . number_format($r['pendiente'], 2, ',', '.') . ' €.'];
    }
}

if (!function_exists('gtcob_accion')) {
    function gtcob_accion(string $op, PDO $pdo, array $post, ?int $uid): array
    {
        gtcie_ensure_schema($pdo);
        $orderId = (int) ($post['work_order_id'] ?? 0);
        $o = $pdo->prepare('SELECT id, status FROM mod_gt_work_orders WHERE id = ?');
        $o->execute([$orderId]);
        if (!$o->fetch(PDO::FETCH_ASSOC)) {
            return ['ok' => false, 'error' => 'No se encontró la orden.'];
        }
        try {
            switch ($op) {
                case 'cobro_guardar':
                    $imp = str_replace(',', '.', preg_replace('/[^\d,.\-]/', '', (string) ($post['importe'] ?? '')));
                    $fecha = trim(str_replace('T', ' ', (string) ($post['fecha'] ?? '')));
                    $fecha = $fecha !== '' && strtotime($fecha) ? date('Y-m-d H:i:s', strtotime($fecha)) : null;
                    return gtcob_registrar($pdo, $orderId, (string) ($post['tipo'] ?? 'pago'), is_numeric($imp) ? (float) $imp : 0.0, trim((string) ($post['metodo'] ?? '')), $fecha, trim((string) ($post['referencia'] ?? '')), trim((string) ($post['nota'] ?? '')), $uid);

                case 'cobro_eliminar':
                    $id = (int) ($post['cobro_id'] ?? 0);
                    $st = $pdo->prepare('SELECT * FROM mod_gt_cobros WHERE id = ? AND work_order_id = ?');
                    $st->execute([$id, $orderId]);
                    $c = $st->fetch(PDO::FETCH_ASSOC);
                    if (!$c) {
                        return ['ok' => false, 'error' => 'No se encontró el cobro.'];
                    }
                    $pdo->beginTransaction();
                    $pdo->prepare('DELETE FROM mod_gt_cobros WHERE id = ?')->execute([$id]);
                    $r = gtcob_sincronizar($pdo, $orderId);
                    $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'payment', 'Cobro anulado', ?, 0, ?)")
                        ->execute([$orderId, (gtcob_tipos()[$c['tipo']] ?? 'Cobro') . ' de ' . number_format((float) $c['importe'], 2, ',', '.') . ' € del ' . date('d/m/Y', strtotime((string) $c['fecha'])), $uid]);
                    $pdo->commit();
                    return ['ok' => true, 'message' => 'Cobro anulado. Pendiente: ' . number_format($r['pendiente'], 2, ',', '.') . ' €.'];

                case 'cobro_sin_cobro':
                    // Orden sin cobro (garantía, cortesía, interna…) o quitar la marca.
                    $marcar = !empty($post['sin_cobro']);
                    $motivo = trim((string) ($post['motivo'] ?? ''));
                    if ($marcar && $motivo === '') {
                        return ['ok' => false, 'error' => 'Indica el motivo por el que la orden no se cobra.'];
                    }
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE mod_gt_work_orders SET payment_status = ?, payment_notes = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                        ->execute([$marcar ? 'waived' : 'pending', $marcar ? mb_substr($motivo, 0, 1000) : null, $orderId]);
                    $r = gtcob_sincronizar($pdo, $orderId);
                    $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'payment', ?, ?, 0, ?)")
                        ->execute([$orderId, $marcar ? 'Orden sin cobro' : 'Orden vuelve a cobrarse', $marcar ? $motivo : null, $uid]);
                    $pdo->commit();
                    return ['ok' => true, 'message' => $marcar ? 'Orden marcada «sin cobro».' : 'La orden vuelve a tener importe a cobrar (pendiente ' . number_format($r['pendiente'], 2, ',', '.') . ' €).'];
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtcob_accion ' . $op . ': ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo guardar el cobro.'];
        }
        return ['ok' => false, 'error' => 'Operación no reconocida.'];
    }
}

/* ------------------------------------------------------------------ */
/* Documentos: datos de empresa, presupuesto y hojas imprimibles        */
/* ------------------------------------------------------------------ */

if (!function_exists('gtdoc_ajustes')) {
    /**
     * Documentos (Config Taller › Documentos). Mínimos legales (RD 1457/1986 de
     * talleres de reparación de vehículos): presupuesto válido al menos 12 días
     * HÁBILES, garantía de la reparación (3 meses o 2.000 km de serie), nº de
     * registro industrial del taller y aviso de hojas de reclamaciones. Más la
     * información de protección de datos (RGPD / LOPDGDD) en el resguardo.
     */
    function gtdoc_ajustes(PDO $pdo): array
    {
        $d = gt_settings_get($pdo)['documentos'] ?? [];
        return [
            'validez_dias' => max(GTDOC_VALIDEZ_MINIMA, (int) ($d['validez_dias'] ?? GTDOC_VALIDEZ_MINIMA)),
            'texto_legal' => trim((string) ($d['texto_legal'] ?? '')) !== '' ? (string) $d['texto_legal'] : gtdoc_texto_legal_defecto(),
            'pie' => trim((string) ($d['pie'] ?? '')),
            'registro' => trim((string) ($d['registro'] ?? '')),
            'garantia_meses' => max(0, (int) ($d['garantia_meses'] ?? 3)),
            'garantia_km' => max(0, (int) ($d['garantia_km'] ?? 2000)),
            'rgpd' => trim((string) ($d['rgpd'] ?? '')),
            'reclamaciones' => !array_key_exists('reclamaciones', $d) || !empty($d['reclamaciones']),
        ];
    }
}

if (!defined('GTDOC_VALIDEZ_MINIMA')) {
    /** RD 1457/1986, art. 14: el presupuesto tiene una validez mínima de 12 días hábiles. */
    define('GTDOC_VALIDEZ_MINIMA', 12);
}

if (!function_exists('gtdoc_fecha_habiles')) {
    /** Fecha tras sumar N días hábiles (lunes a viernes; los festivos locales no se descuentan: queda a favor del cliente si se añaden a mano). */
    function gtdoc_fecha_habiles(int $dias, ?int $desde = null): string
    {
        $t = $desde ?? time();
        $n = 0;
        while ($n < $dias) {
            $t = strtotime('+1 day', $t);
            if ((int) date('N', $t) <= 5) {
                $n++;
            }
        }
        return date('Y-m-d', $t);
    }
}

if (!function_exists('gtdoc_garantia_texto')) {
    function gtdoc_garantia_texto(array $aj): string
    {
        $m = (int) $aj['garantia_meses'];
        $km = (int) $aj['garantia_km'];
        if ($m <= 0 && $km <= 0) {
            return '';
        }
        $partes = [];
        if ($m > 0) {
            $partes[] = $m . ($m === 1 ? ' mes' : ' meses');
        }
        if ($km > 0) {
            $partes[] = number_format($km, 0, ',', '.') . ' km';
        }
        return 'Garantía de la reparación: ' . implode(' o ', $partes) . (count($partes) > 1 ? ' (lo que antes se cumpla)' : '') . ' desde la entrega, sobre los trabajos realizados y las piezas montadas, en condiciones normales de uso (RD 1457/1986).';
    }
}

if (!function_exists('gtdoc_rgpd_texto')) {
    /** Información básica de protección de datos (art. 13 RGPD) para el resguardo y el presupuesto. */
    function gtdoc_rgpd_texto(array $aj, array $empresa): string
    {
        if ($aj['rgpd'] !== '') {
            return $aj['rgpd'];
        }
        $resp = trim(($empresa['nombre'] ?? '') . (($empresa['cif'] ?? '') !== '' ? ' (' . $empresa['cif'] . ')' : ''));
        return 'Protección de datos: responsable ' . ($resp !== '' ? $resp : 'el taller') . '. Finalidad: gestionar la reparación, el presupuesto, la facturación y los avisos sobre su vehículo. '
            . 'Base: la ejecución del encargo y las obligaciones legales. Los datos se conservan mientras dure la relación y los plazos legales, y no se ceden salvo obligación legal. '
            . 'Puede ejercer sus derechos de acceso, rectificación, supresión, oposición, limitación y portabilidad' . (($empresa['email'] ?? '') !== '' ? ' en ' . $empresa['email'] : ' ante el taller') . ', y reclamar ante la AEPD (www.aepd.es).';
    }
}

if (!function_exists('gtdoc_avisos_legales')) {
    /** Garantía, reclamaciones y registro: líneas comunes a los documentos para el cliente. */
    function gtdoc_avisos_legales(array $aj): array
    {
        $out = [];
        $g = gtdoc_garantia_texto($aj);
        if ($g !== '') {
            $out[] = $g;
        }
        if ($aj['reclamaciones']) {
            $out[] = 'Este taller dispone de hojas de reclamaciones a disposición de los usuarios.';
        }
        return $out;
    }
}

if (!function_exists('gtdoc_texto_legal_defecto')) {
    function gtdoc_texto_legal_defecto(): string
    {
        return "Presupuesto válido hasta la fecha indicada (mínimo 12 días hábiles). Los trabajos adicionales que se detecten durante la reparación se consultarán y presupuestarán antes de realizarse.\n"
            . "Las piezas sustituidas quedan a disposición del cliente salvo renuncia expresa.\n"
            . "La reparación está garantizada según la normativa vigente de talleres de reparación de vehículos.";
    }
}

if (!function_exists('gtdoc_empresa')) {
    /** Datos de empresa de Configuración del CRM (settings.business_*), o el nombre del módulo. */
    function gtdoc_empresa(PDO $pdo): array
    {
        $claves = ['business_name', 'business_legal_name', 'business_tax_id', 'business_address', 'business_city', 'business_phone', 'business_email', 'business_website'];
        $v = [];
        foreach ([['key', 'value'], ['setting_key', 'setting_value']] as [$k, $val]) {
            try {
                $st = $pdo->prepare('SELECT `' . $k . '` AS k, `' . $val . '` AS v FROM settings WHERE `' . $k . '` IN (' . implode(',', array_fill(0, count($claves), '?')) . ')');
                $st->execute($claves);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $v[(string) $r['k']] = trim((string) $r['v']);
                }
                break;
            } catch (Throwable $e) {
                continue;
            }
        }
        $nombre = ($v['business_legal_name'] ?? '') !== '' ? $v['business_legal_name'] : ($v['business_name'] ?? '');
        return [
            'nombre' => $nombre !== '' ? $nombre : (string) (gt_settings_get($pdo)['module_name'] ?? 'Taller'),
            'cif' => $v['business_tax_id'] ?? '',
            'direccion' => trim(($v['business_address'] ?? '') . ' ' . ($v['business_city'] ?? '')),
            'telefono' => $v['business_phone'] ?? '',
            'email' => $v['business_email'] ?? '',
            'web' => $v['business_website'] ?? '',
        ];
    }
}

if (!function_exists('gtdoc_estados_presupuesto')) {
    /** Estado del presupuesto del cliente => [etiqueta, tono]. */
    function gtdoc_estados_presupuesto(): array
    {
        return [
            'draft' => ['Borrador', 'neutral'],
            'sent' => ['Enviado al cliente', 'info'],
            'viewed' => ['Visto por el cliente', 'info'],
            'clarification' => ['El cliente pide aclaración', 'warning'],
            'partial' => ['Aprobado en parte', 'warning'],
            'approved' => ['Aprobado', 'success'],
            'rejected' => ['Rechazado', 'danger'],
            'expired' => ['Caducado', 'danger'],
        ];
    }
}

if (!function_exists('gtdoc_estado_presupuesto')) {
    /** Estado visible: añade «visto» y «caducado» a los estados guardados. */
    function gtdoc_estado_presupuesto(?array $est): string
    {
        if ($est === null) {
            return 'draft';
        }
        $s = (string) ($est['status'] ?? 'draft');
        if (in_array($s, ['sent', 'clarification'], true) && !empty($est['valid_until']) && strtotime((string) $est['valid_until'] . ' 23:59:59') < time()) {
            return 'expired';
        }
        if ($s === 'sent' && !empty($est['viewed_at'])) {
            return 'viewed';
        }
        return isset(gtdoc_estados_presupuesto()[$s]) ? $s : 'draft';
    }
}

if (!function_exists('gtdoc_lineas')) {
    /** Líneas facturables de la orden (piezas, mano de obra, externos y descuentos) con su descuento. */
    function gtdoc_lineas(PDO $pdo, int $orderId, bool $conCostes = false): array
    {
        gtcie_ensure_schema($pdo);
        $out = [];
        $p = $pdo->prepare('SELECT part_name, quantity, unit_price, unit_cost, descuento_pct, is_public, supply_status FROM mod_gt_parts_used WHERE work_order_id = ? ORDER BY id');
        $p->execute([$orderId]);
        foreach ($p->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            if ((int) ($r['is_public'] ?? 1) !== 1 || (string) $r['supply_status'] === 'cancelled' || (float) $r['quantity'] <= 0) {
                continue;
            }
            $bruto = (float) $r['quantity'] * (float) $r['unit_price'];
            $out[] = ['tipo' => 'Pieza', 'concepto' => (string) $r['part_name'], 'cantidad' => (float) $r['quantity'], 'unidad' => 'ud', 'precio' => (float) $r['unit_price'], 'dto' => (float) $r['descuento_pct'], 'importe' => round($bruto * (1 - (float) $r['descuento_pct'] / 100), 2), 'coste' => $conCostes ? (float) $r['quantity'] * (float) ($r['unit_cost'] ?? 0) : null];
        }
        $l = $pdo->prepare('SELECT concept, minutes, hourly_rate, descuento_pct, is_public FROM mod_gt_labor_entries WHERE work_order_id = ? ORDER BY id');
        $l->execute([$orderId]);
        foreach ($l->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            if ((int) ($r['is_public'] ?? 1) !== 1 || (int) $r['minutes'] <= 0) {
                continue;
            }
            $h = (int) $r['minutes'] / 60;
            $bruto = $h * (float) $r['hourly_rate'];
            $out[] = ['tipo' => 'Mano de obra', 'concepto' => (string) $r['concept'], 'cantidad' => round($h, 2), 'unidad' => 'h', 'precio' => (float) $r['hourly_rate'], 'dto' => (float) $r['descuento_pct'], 'importe' => round($bruto * (1 - (float) $r['descuento_pct'] / 100), 2), 'coste' => null];
        }
        foreach (gt_presupuesto_lineas_extra($pdo, $orderId) as $r) {
            $imp = abs((float) ($r['importe'] ?? 0));
            if ($imp <= 0) {
                continue;
            }
            $desc = (string) ($r['tipo'] ?? '') === 'descuento';
            $out[] = ['tipo' => $desc ? 'Descuento' : 'Servicio externo', 'concepto' => (string) ($r['concepto'] ?? ''), 'cantidad' => 1.0, 'unidad' => '', 'precio' => $desc ? -$imp : $imp, 'dto' => 0.0, 'importe' => $desc ? -$imp : $imp, 'coste' => null];
        }
        return $out;
    }
}

if (!function_exists('gtdoc_orden')) {
    /** Cabecera de la orden para los documentos (cliente, vehículo, códigos). */
    function gtdoc_orden(PDO $pdo, int $orderId): ?array
    {
        $st = $pdo->prepare('SELECT o.*, c.name AS client_name, c.email AS client_email, c.phone AS client_phone, v.plate, v.vin, v.brand, v.model, v.model_year, v.mileage, u.name AS assigned_user_name
            FROM mod_gt_work_orders o INNER JOIN clients c ON c.id = o.client_id INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id LEFT JOIN users u ON u.id = o.assigned_user_id WHERE o.id = ?');
        $st->execute([$orderId]);
        $o = $st->fetch(PDO::FETCH_ASSOC);
        if (!$o) {
            return null;
        }
        $o['client_address'] = gtdoc_direccion_cliente($pdo, (int) $o['client_id']);
        $o['numero'] = '#' . $orderId;
        if (is_file(__DIR__ . '/facturacion.php')) {
            require_once __DIR__ . '/facturacion.php';
            if (function_exists('gtf_numero')) {
                $o['numero'] = gtf_numero($pdo, $orderId);
            }
        }
        return $o;
    }
}

if (!function_exists('gtdoc_html_presupuesto')) {
    /** Hoja del presupuesto (imprimir / guardar en PDF): empresa, cliente, líneas, totales, validez, texto legal y firma. */
    function gtdoc_html_presupuesto(PDO $pdo, int $orderId): string
    {
        $o = gtdoc_orden($pdo, $orderId);
        if ($o === null) {
            return '';
        }
        $h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $e = gtdoc_empresa($pdo);
        $aj = gtdoc_ajustes($pdo);
        $est = null;
        try {
            $st = $pdo->prepare('SELECT * FROM mod_gt_estimates WHERE work_order_id = ?');
            $st->execute([$orderId]);
            $est = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $ex) {
        }
        $tot = gtdoc_totales($pdo, $orderId);
        $filas = '';
        foreach (gtdoc_lineas($pdo, $orderId) as $l) {
            $filas .= '<tr><td>' . $h($l['tipo']) . '</td><td>' . $h($l['concepto']) . '</td><td class="n">' . $h(rtrim(rtrim(number_format($l['cantidad'], 2, ',', '.'), '0'), ',') . ' ' . $l['unidad']) . '</td><td class="n">' . $h(number_format($l['precio'], 2, ',', '.')) . '</td><td class="n">' . ($l['dto'] > 0 ? $h(rtrim(rtrim(number_format($l['dto'], 2, ',', ''), '0'), ',')) . ' %' : '') . '</td><td class="n">' . $h(number_format($l['importe'], 2, ',', '.')) . '</td></tr>';
        }
        $estado = gtdoc_estado_presupuesto($est);
        $validez = (string) ($est['valid_until'] ?? '') !== '' ? date('d/m/Y', strtotime((string) $est['valid_until'])) : date('d/m/Y', strtotime(gtdoc_fecha_habiles($aj['validez_dias'])));
        $legal = (string) (($est['legal_text'] ?? '') !== '' ? $est['legal_text'] : $aj['texto_legal']);
        $firma = (string) ($est['client_signature'] ?? '');
        $tarifas = [];
        foreach (gtdoc_lineas($pdo, $orderId) as $l) {
            if ($l['unidad'] === 'h') {
                $tarifas[number_format($l['precio'], 2, ',', '.')] = true;
            }
        }
        $avisos = gtdoc_avisos_legales($aj);
        return '<h1>Presupuesto de reparación</h1>'
            . gtdoc_cabecera_taller($e, $aj)
            . '<table><tbody>'
            . '<tr><th>Orden</th><td>' . $h($o['numero']) . ' · seguimiento ' . $h($o['public_code']) . '</td><th>Fecha</th><td>' . $h(date('d/m/Y', strtotime((string) (($est['sent_at'] ?? '') ?: date('Y-m-d'))))) . '</td></tr>'
            . '<tr><th>Cliente</th><td>' . $h($o['client_name']) . ($o['client_address'] ? ' · ' . $h($o['client_address']) : '') . ($o['client_phone'] ? ' · ' . $h($o['client_phone']) : '') . '</td><th>Válido hasta</th><td>' . $h($validez) . '</td></tr>'
            . '<tr><th>Vehículo</th><td>' . $h(trim($o['plate'] . ' · ' . $o['brand'] . ' ' . $o['model'])) . ($o['vin'] ? ' · ' . $h($o['vin']) : '') . '</td><th>Estado</th><td>' . $h(gtdoc_estados_presupuesto()[$estado][0]) . '</td></tr>'
            . '<tr><th>Motivo</th><td>' . $h($o['breakdown_reason']) . '</td><th>Entrega prevista</th><td>' . $h(($o['promised_delivery_at'] ?? '') !== '' && $o['promised_delivery_at'] !== null ? date('d/m/Y', strtotime((string) $o['promised_delivery_at'])) : 'A confirmar al aceptar') . '</td></tr>'
            . '</tbody></table>'
            . '<h2>Detalle</h2><table><thead><tr><th>Tipo</th><th>Concepto</th><th class="n">Cant.</th><th class="n">Precio</th><th class="n">Dto.</th><th class="n">Importe</th></tr></thead><tbody>' . ($filas !== '' ? $filas : '<tr><td colspan="6">Sin líneas.</td></tr>') . '</tbody>'
            . '<tfoot><tr><th colspan="5" class="n">Base imponible</th><th class="n">' . $h(number_format((float) $tot['base'], 2, ',', '.')) . ' €</th></tr>'
            . '<tr><th colspan="5" class="n">IVA ' . $h(rtrim(rtrim(number_format((float) $tot['iva_pct'], 2, ',', ''), '0'), ',')) . ' %</th><th class="n">' . $h(number_format((float) $tot['iva'], 2, ',', '.')) . ' €</th></tr>'
            . '<tr><th colspan="5" class="n">TOTAL</th><th class="n">' . $h(number_format((float) $tot['total'], 2, ',', '.')) . ' €</th></tr></tfoot></table>'
            . ($tarifas !== [] ? '<p class="sub">Precio de la hora de mano de obra: ' . $h(implode(' / ', array_keys($tarifas))) . ' € (sin IVA).</p>' : '')
            . '<h2>Condiciones</h2><p class="legal">' . nl2br($h($legal)) . '</p>'
            . ($avisos !== [] ? '<p class="legal">' . implode('<br>', array_map($h, $avisos)) . '</p>' : '')
            . '<div class="firmas"><div><p class="sub">Aceptación del cliente</p>' . ($firma !== '' ? '<img src="' . $h($firma) . '" alt="Firma del cliente">' : '<div class="hueco"></div>') . '<p class="sub">' . (in_array($estado, ['approved', 'partial'], true) && !empty($est['approved_at']) ? ($estado === 'partial' ? 'Aceptado en parte el ' : 'Aceptado el ') . $h(date('d/m/Y H:i', strtotime((string) $est['approved_at']))) : 'Firma y fecha') . '</p></div>'
            . '<div><p class="sub">Por el taller</p><div class="hueco"></div><p class="sub">Firma, sello y fecha</p></div></div>'
            . '<p class="legal">' . $h(gtdoc_rgpd_texto($aj, $e)) . '</p>'
            . ($aj['pie'] !== '' ? '<p class="pie">' . nl2br($h($aj['pie'])) . '</p>' : '');
    }
}

if (!function_exists('gtdoc_html_orden')) {
    /** Hoja de la orden / resguardo de entrada: datos, motivo, estado de entrada, checklist y firma de recepción. */
    function gtdoc_html_orden(PDO $pdo, int $orderId): string
    {
        $o = gtdoc_orden($pdo, $orderId);
        if ($o === null) {
            return '';
        }
        $h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $e = gtdoc_empresa($pdo);
        $aj = gtdoc_ajustes($pdo);
        $check = json_decode((string) ($o['intake_checklist_json'] ?? ''), true) ?: [];
        require_once __DIR__ . '/tipos_taller.php';
        $tipoVeh = gt_vehicle_tipo_de_orden($pdo, $orderId);
        $opts = gt_checklist_para($pdo, $tipoVeh, $check);
        $perfil = gt_recepcion_perfil($tipoVeh);
        $lista = '';
        foreach ($opts as $k => $l) {
            $lista .= '<li>' . (!empty($check[$k]) ? '☑' : '☐') . ' ' . $h($l) . '</li>';
        }
        $fuel = function_exists('gt_fuel_level_options') ? (gt_fuel_level_options()[(string) ($o['intake_fuel_level'] ?? '')] ?? '—') : '—';
        $tipo = gt_order_type_options()[(string) ($o['order_type'] ?? 'reparacion')] ?? (string) $o['order_type'];
        $opcionPres = gt_recepcion_presupuesto_opciones()[(string) ($o['presupuesto_opcion'] ?? '')] ?? gt_recepcion_presupuesto_opciones()['solicita'];
        if ((string) ($o['presupuesto_opcion'] ?? '') === 'limite' && (float) ($o['presupuesto_limite'] ?? 0) > 0) {
            $opcionPres .= ': ' . number_format((float) $o['presupuesto_limite'], 2, ',', '.') . ' € (IVA incluido)';
        }
        $piezasSust = gt_recepcion_piezas_opciones()[(string) ($o['piezas_sustituidas'] ?? '')] ?? gt_recepcion_piezas_opciones()['entregar'];
        $avisos = gtdoc_avisos_legales($aj);
        return '<h1>Orden de reparación y resguardo de depósito ' . $h($o['numero']) . '</h1>'
            . gtdoc_cabecera_taller($e, $aj)
            . '<table><tbody>'
            . '<tr><th>Cliente</th><td>' . $h($o['client_name']) . ($o['client_address'] ? ' · ' . $h($o['client_address']) : '') . ($o['client_phone'] ? ' · ' . $h($o['client_phone']) : '') . ($o['client_email'] ? ' · ' . $h($o['client_email']) : '') . '</td><th>Entrada</th><td>' . $h(date('d/m/Y H:i', strtotime((string) (($o['opened_at'] ?? '') ?: $o['created_at'])))) . '</td></tr>'
            . '<tr><th>Vehículo</th><td>' . $h(trim($o['plate'] . ' · ' . $o['brand'] . ' ' . $o['model'] . ' ' . ($o['model_year'] ?? ''))) . '</td><th>Km</th><td>' . $h((string) ($o['mileage'] ?? '—')) . '</td></tr>'
            . '<tr><th>Bastidor / nº serie</th><td>' . $h((string) ($o['vin'] ?: '—')) . '</td><th>Código de seguimiento</th><td><b>' . $h($o['public_code']) . '</b></td></tr>'
            . '<tr><th>Tipo de trabajo</th><td>' . $h($tipo) . '</td><th>Entrega prevista</th><td>' . $h(($o['promised_delivery_at'] ?? '') !== '' && $o['promised_delivery_at'] !== null ? date('d/m/Y H:i', strtotime((string) $o['promised_delivery_at'])) : 'A confirmar') . '</td></tr>'
            . '<tr><th>Atendido por</th><td>' . $h((string) (($o['assigned_user_name'] ?? '') !== '' ? $o['assigned_user_name'] : '—')) . '</td><th>Tiempo previsto</th><td>' . $h((float) ($o['tiempo_previsto_h'] ?? 0) > 0 ? rtrim(rtrim(number_format((float) $o['tiempo_previsto_h'], 2, ',', ''), '0'), ',') . ' h' : 'A confirmar') . '</td></tr>'
            . '<tr><th>Motivo / avería</th><td colspan="3">' . $h($o['breakdown_reason']) . '</td></tr>'
            . '</tbody></table>'
            . '<p style="text-align:center;font-weight:bold;margin:8px 0">ES IMPRESCINDIBLE PRESENTAR ESTE RESGUARDO PARA LA RETIRADA DEL VEHÍCULO</p>'
            . '<h2>Estado a la entrada</h2><table><tbody>'
            . '<tr><th>' . $h($perfil['energia'] ? $perfil['energia_label'] : 'Energía') . '</th><td>' . $h($perfil['energia'] ? $fuel : 'No aplica') . '</td><th>Llaves</th><td>' . $h($perfil['llaves'] ? (string) ($o['intake_key_count'] ?? '—') : 'No aplica') . '</td></tr>'
            . '<tr><th>Testigos</th><td colspan="3">' . $h((string) ($o['intake_warning_lights'] ?: '—')) . '</td></tr>'
            . '<tr><th>Daños visibles</th><td colspan="3">' . nl2br($h((string) ($o['intake_visible_damage'] ?: '—'))) . '</td></tr>'
            . '<tr><th>Accesorios</th><td colspan="3">' . nl2br($h((string) ($o['intake_accessories'] ?: '—'))) . '</td></tr>'
            . '</tbody></table>'
            . ($lista !== '' ? '<h2>Checklist de entrada</h2><ul class="check">' . $lista . '</ul>' : '')
            . '<h2>Presupuesto y piezas</h2><table><tbody>'
            . '<tr><th>Presupuesto previo</th><td>' . $h($opcionPres) . '</td></tr>'
            . '<tr><th>Piezas sustituidas</th><td>' . $h($piezasSust) . '</td></tr>'
            . '</tbody></table>'
            . gtdoc_autorizaciones_html($o)
            . '<p class="legal">Este documento es el resguardo de depósito del vehículo: preséntelo para retirarlo. El cliente autoriza el diagnóstico. '
            . ((string) ($o['presupuesto_opcion'] ?? 'solicita') === 'renuncia' ? 'El cliente renuncia expresamente, con su firma, a la elaboración del presupuesto previo.' : 'Ninguna reparación se realizará sin la aceptación previa del presupuesto' . ((string) ($o['presupuesto_opcion'] ?? '') === 'limite' ? ', salvo las que no superen el importe autorizado' : '') . '.') . '</p>'
            . ($avisos !== [] ? '<p class="legal">' . implode('<br>', array_map($h, $avisos)) . '</p>' : '')
            . '<div class="firmas"><div><p class="sub">Firma del cliente</p>' . ((string) ($o['intake_signature_data'] ?? '') !== '' ? '<img src="' . $h($o['intake_signature_data']) . '" alt="Firma de recepción">' : '<div class="hueco"></div><p class="sub">Firma, DNI y fecha</p>') . '</div><div><p class="sub">Recibido por el taller</p>' . ((string) ($o['intake_signature_taller'] ?? '') !== '' ? '<img src="' . $h($o['intake_signature_taller']) . '" alt="Firma del taller">' : '<div class="hueco"></div>') . '</div></div>'
            . '<p class="legal">' . $h(gtdoc_rgpd_texto($aj, $e)) . '</p>'
            . ($aj['pie'] !== '' ? '<p class="pie">' . nl2br($h($aj['pie'])) . '</p>' : '');
    }
}

if (!function_exists('gtdoc_autorizaciones_html')) {
    /** Autorizaciones SÍ/NO del resguardo, con la opción marcada (☑) y la no marcada (☐). */
    function gtdoc_autorizaciones_html(array $o): string
    {
        require_once __DIR__ . '/tipos_taller.php';
        $h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $filas = '';
        foreach (array_keys(gt_recepcion_autorizaciones()) as $k) {
            $v = (string) ($o[$k] ?? '');
            $si = $v === 'si';
            $marca = $v === '' ? '☐ SÍ ☐ NO' : ($si ? '☑ SÍ ☐ NO' : '☐ SÍ ☑ NO');
            $filas .= '<tr><td style="white-space:nowrap">' . $marca . '</td><td>' . $h(gt_recepcion_autorizacion_texto($k, $o)) . '</td></tr>';
        }
        return '<h2>Autorizaciones del cliente</h2><table><tbody>' . $filas . '</tbody></table>';
    }
}

if (!function_exists('gtdoc_cabecera_taller')) {
    /** Identificación del taller en los documentos (nombre, NIF, domicilio, contacto y nº de registro industrial). */
    function gtdoc_cabecera_taller(array $e, array $aj): string
    {
        $h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $p = [$h($e['nombre'])];
        foreach (['cif', 'direccion', 'telefono', 'email'] as $k) {
            if (($e[$k] ?? '') !== '') {
                $p[] = $h($e[$k]);
            }
        }
        if ($aj['registro'] !== '') {
            $p[] = 'Nº registro industrial ' . $h($aj['registro']);
        }
        return '<p class="sub">' . implode(' · ', $p) . '</p>';
    }
}

if (!function_exists('gtdoc_direccion_cliente')) {
    /** Domicilio del cliente si el CRM lo guarda (las columnas varían entre instalaciones). */
    function gtdoc_direccion_cliente(PDO $pdo, int $clientId): string
    {
        $cols = gt_table_columns($pdo, 'clients');
        $partes = [];
        foreach (['address', 'direccion', 'postal_code', 'city', 'ciudad', 'province', 'provincia'] as $c) {
            if (isset($cols[$c])) {
                try {
                    $st = $pdo->prepare('SELECT ' . $c . ' FROM clients WHERE id = ?');
                    $st->execute([$clientId]);
                    $v = trim((string) ($st->fetchColumn() ?: ''));
                    if ($c === 'postal_code' && preg_match('/^\d{4}$/', $v)) {
                        $v = '0' . $v; // CP guardado como número: 04010 → 4010
                    }
                    if ($v !== '') {
                        $partes[] = $v;
                    }
                } catch (Throwable $e) {
                }
            }
        }
        return implode(', ', array_unique($partes));
    }
}

if (!function_exists('gtdoc_css')) {
    function gtdoc_css(): string
    {
        return 'body{font:12px/1.45 system-ui,sans-serif;color:#111;margin:24px}h1{font-size:20px;margin:0}h2{font-size:14px;margin:18px 0 6px;border-bottom:1px solid #ccc;padding-bottom:3px}'
            . '.sub{color:#555;font-size:11px;margin:2px 0}table{border-collapse:collapse;width:100%;margin-top:6px}th,td{border:1px solid #ddd;padding:4px 6px;text-align:left;vertical-align:top}th{background:#f3f3f3}.n{text-align:right}'
            . '.legal{font-size:10.5px;color:#333;white-space:normal}.firmas{display:flex;gap:24px;margin-top:18px}.firmas>div{flex:1}.firmas img{max-height:90px;border:1px solid #ddd}.hueco{height:70px;border-bottom:1px solid #999}'
            . 'ul.check{columns:2;list-style:none;padding:0;margin:4px 0}.pie{margin-top:16px;font-size:10px;color:#666;border-top:1px solid #ddd;padding-top:6px}';
    }
}

if (!function_exists('gtdoc_asegurar_presupuesto')) {
    /**
     * Garantiza que la orden tiene presupuesto del cliente (mod_gt_estimates, el que
     * lee el portal). Primero intenta crear el del CRM; si el CRM no puede (sin
     * servicio comercial o sin grupo), crea igualmente la copia local.
     */
    function gtdoc_asegurar_presupuesto(PDO $pdo, int $orderId): ?array
    {
        $leer = static function () use ($pdo, $orderId): ?array {
            $st = $pdo->prepare('SELECT * FROM mod_gt_estimates WHERE work_order_id = ?');
            $st->execute([$orderId]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: null;
        };
        $est = $leer();
        if ($est !== null) {
            return $est;
        }
        $tot = gtdoc_totales($pdo, $orderId);
        try {
            require_once __DIR__ . '/commercial_budget.php';
            gt_commercial_budget_sync($pdo, $orderId, (int) ($GLOBALS['current_user_id'] ?? 0), (int) ($GLOBALS['current_group_id'] ?? 0), (float) ($tot['iva_pct'] ?? 21));
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtdoc_asegurar_presupuesto CRM: ' . $e->getMessage());
        }
        $est = $leer();
        if ($est === null) {
            $pdo->prepare("INSERT INTO mod_gt_estimates (work_order_id, status, total_parts, total_labor, total_tax, total_amount) VALUES (?, 'draft', ?, ?, ?, ?)")
                ->execute([$orderId, (float) $tot['piezas'], (float) $tot['mano_obra'], (float) $tot['iva'], (float) $tot['total']]);
            $est = $leer();
        }
        return $est;
    }
}

if (!function_exists('gtdoc_accion')) {
    /** Envío del presupuesto al cliente (validez, texto legal, aviso). */
    function gtdoc_accion(string $op, PDO $pdo, array $post, ?int $uid): array
    {
        gtcie_ensure_schema($pdo);
        $orderId = (int) ($post['work_order_id'] ?? 0);
        if (gtdoc_orden($pdo, $orderId) === null) {
            return ['ok' => false, 'error' => 'No se encontró la orden.'];
        }
        if ($op !== 'presupuesto_enviar') {
            return ['ok' => false, 'error' => 'Operación no reconocida.'];
        }
        try {
            $est = gtdoc_asegurar_presupuesto($pdo, $orderId);
            if ($est === null) {
                return ['ok' => false, 'error' => 'No se pudo preparar el presupuesto del cliente.'];
            }
            if (in_array((string) $est['status'], ['approved', 'partial'], true) && empty($post['reenviar'])) {
                return ['ok' => false, 'error' => 'El cliente ya respondió a este presupuesto. Si ha cambiado, confirma el reenvío para que lo apruebe de nuevo.'];
            }
            // Importes al día antes de enviarlo.
            if (!function_exists('gtot_presupuesto_sincronizar') && is_file(__DIR__ . '/orden_flujo.php')) {
                require_once __DIR__ . '/orden_flujo.php';
            }
            if (function_exists('gtot_presupuesto_sincronizar') && !in_array((string) $est['status'], ['approved', 'partial'], true)) {
                gtot_presupuesto_sincronizar($pdo, $orderId);
            } else {
                $tot = gtdoc_totales($pdo, $orderId);
                $pdo->prepare('UPDATE mod_gt_estimates SET total_parts = ?, total_labor = ?, total_tax = ?, total_amount = ? WHERE work_order_id = ?')
                    ->execute([(float) $tot['piezas'], (float) $tot['mano_obra'], (float) $tot['iva'], (float) $tot['total'], $orderId]);
            }
            $aj = gtdoc_ajustes($pdo);
            // Mínimo legal: 12 días hábiles (RD 1457/1986, art. 14).
            $dias = max(GTDOC_VALIDEZ_MINIMA, min(250, (int) ($post['validez_dias'] ?? $aj['validez_dias'])));
            $legalEnvio = trim($aj['texto_legal'] . "\n" . implode("\n", gtdoc_avisos_legales($aj)));
            $pdo->prepare("UPDATE mod_gt_estimates SET status = 'sent', sent_at = ?, viewed_at = NULL, valid_until = ?, legal_text = ?, client_request = NULL, client_signature = NULL, approved_at = NULL, approved_by_client_id = NULL, approval_note = NULL, updated_at = CURRENT_TIMESTAMP WHERE work_order_id = ?")
                ->execute([date('Y-m-d H:i:s'), gtdoc_fecha_habiles($dias), $legalEnvio, $orderId]);
            $total = (float) ($pdo->query('SELECT total_amount FROM mod_gt_estimates WHERE work_order_id = ' . $orderId)->fetchColumn() ?: 0);
            $pdo->prepare("INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, created_by_user_id) VALUES (?, 'estimate', 'Presupuesto enviado al cliente', ?, 1, ?)")
                ->execute([$orderId, number_format($total, 2, ',', '.') . ' € · válido ' . $dias . ' días hábiles', $uid]);
            try {
                require_once __DIR__ . '/commercial_budget.php';
                gt_commercial_budget_sync_status($pdo, $orderId, 'sent', (int) ($uid ?? 0), (int) ($GLOBALS['current_group_id'] ?? 0));
            } catch (Throwable $e) {
            }
            $aviso = '';
            if (!empty($post['avisar'])) {
                $n = __DIR__ . '/../actions/_notify.php';
                if (is_file($n)) {
                    try {
                        require_once $n;
                        gt_notify_for_order($pdo, $orderId, 'estimate_sent', []);
                        $aviso = ' Se ha avisado al cliente con el enlace de aprobación.';
                    } catch (Throwable $e) {
                        $aviso = ' No se pudo enviar el aviso al cliente.';
                    }
                }
            }
            return ['ok' => true, 'message' => 'Presupuesto de ' . number_format($total, 2, ',', '.') . ' € enviado, válido hasta el ' . date('d/m/Y', strtotime('+' . $dias . ' days')) . '.' . $aviso];
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtdoc_accion: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo enviar el presupuesto.'];
        }
    }
}

/* ------------------------------------------------------------------ */
/* Analítica del historial                                             */
/* ------------------------------------------------------------------ */

if (!function_exists('gtana_datos')) {
    /**
     * Órdenes ENTREGADAS en el periodo (fecha de cierre) con sus importes y KPIs.
     * Margen = base imponible − coste de piezas (y de mano de obra si hay coste/hora).
     */
    function gtana_datos(PDO $pdo, string $desde, string $hasta, string $tipo = ''): array
    {
        gtcie_ensure_schema($pdo);
        require_once __DIR__ . '/vehicle_components.php';
        $conFicha = true;
        try {
            $pdo->query('SELECT tipo FROM mod_gt_veh_ficha WHERE 1 = 0');
        } catch (Throwable $e) {
            $conFicha = false;
        }
        $sql = 'SELECT o.id, o.public_code, o.order_type, o.status, o.opened_at, o.created_at, o.closed_at, o.updated_at, o.promised_delivery_at, o.payment_status, o.paid_amount,
                       c.name AS cliente, v.plate, v.brand, v.model' . ($conFicha ? ', f.tipo AS vtipo' : ", NULL AS vtipo") . ',
                       e.status AS est_status
                FROM mod_gt_work_orders o
                INNER JOIN clients c ON c.id = o.client_id
                INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
                LEFT JOIN mod_gt_estimates e ON e.work_order_id = o.id'
            . ($conFicha ? ' LEFT JOIN mod_gt_veh_ficha f ON f.vehicle_id = o.vehicle_id' : '')
            . " WHERE o.status = 'entregado' AND COALESCE(o.closed_at, o.updated_at) >= ? AND COALESCE(o.closed_at, o.updated_at) <= ?
                ORDER BY COALESCE(o.closed_at, o.updated_at) DESC LIMIT 3000";
        $st = $pdo->prepare($sql);
        $st->execute([$desde . ' 00:00:00', $hasta . ' 23:59:59']);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $costeHora = (float) (gt_settings_get($pdo)['operations']['coste_hora'] ?? 0);
        $tipos = function_exists('gtv_tipos') ? gtv_tipos() : [];
        $filas = [];
        foreach ($rows as $r) {
            $vt = (string) ($r['vtipo'] ?: 'turismo');
            if ($tipo !== '' && $vt !== $tipo) {
                continue;
            }
            $id = (int) $r['id'];
            $tot = gtdoc_totales($pdo, $id);
            $cp = $pdo->prepare("SELECT COALESCE(SUM(quantity * unit_cost), 0) FROM mod_gt_parts_used WHERE work_order_id = ? AND COALESCE(supply_status, '') <> 'cancelled'");
            $cp->execute([$id]);
            $costePiezas = (float) $cp->fetchColumn();
            $cm = $pdo->prepare('SELECT COALESCE(SUM(minutes), 0) FROM mod_gt_labor_entries WHERE work_order_id = ?');
            $cm->execute([$id]);
            $minutos = (int) $cm->fetchColumn();
            $cierre = (string) ($r['closed_at'] ?: $r['updated_at']);
            $prometida = (string) ($r['promised_delivery_at'] ?? '');
            $filas[] = [
                'id' => $id,
                'codigo' => (string) $r['public_code'],
                'cerrada' => $cierre,
                'cliente' => (string) $r['cliente'],
                'matricula' => (string) $r['plate'],
                'marca' => trim((string) $r['brand']),
                'modelo' => trim((string) $r['model']),
                'tipo' => $vt,
                'tipo_label' => (string) ($tipos[$vt]['label'] ?? $vt),
                'tipo_orden' => (string) ($r['order_type'] ?? 'reparacion'),
                'base' => (float) $tot['base'],
                'total' => (float) $tot['total'],
                'coste_piezas' => round($costePiezas, 2),
                'horas' => round($minutos / 60, 2),
                'coste_mo' => round($minutos / 60 * $costeHora, 2),
                'margen' => round((float) $tot['base'] - $costePiezas - $minutos / 60 * $costeHora, 2),
                'cobrado' => (float) ($r['paid_amount'] ?? 0),
                'cobro' => (string) ($r['payment_status'] ?? 'pending'),
                'presupuesto' => (string) ($r['est_status'] ?? ''),
                'en_plazo' => $prometida !== '' ? (strtotime($cierre) <= strtotime($prometida) ? 1 : 0) : null,
                'dias' => round(max(0, strtotime($cierre) - strtotime((string) ($r['opened_at'] ?: $r['created_at']))) / 86400, 1),
            ];
        }
        $n = count($filas);
        $sum = static fn (string $k): float => array_sum(array_column($filas, $k));
        $conPlazo = array_values(array_filter($filas, static fn ($f) => $f['en_plazo'] !== null));
        $resp = array_values(array_filter($filas, static fn ($f) => in_array($f['presupuesto'], ['approved', 'partial', 'rejected'], true)));
        $agrupar = static function (callable $clave) use ($filas): array {
            $g = [];
            foreach ($filas as $f) {
                $k = $clave($f);
                $g[$k] ??= ['clave' => $k, 'ordenes' => 0, 'base' => 0.0, 'margen' => 0.0];
                $g[$k]['ordenes']++;
                $g[$k]['base'] += $f['base'];
                $g[$k]['margen'] += $f['margen'];
            }
            foreach ($g as &$x) {
                $x['ticket'] = $x['ordenes'] > 0 ? $x['base'] / $x['ordenes'] : 0.0;
            }
            unset($x);
            usort($g, static fn ($a, $b) => $b['base'] <=> $a['base']);
            return $g;
        };
        // Ranking de averías: incidencias técnicas por zona del vehículo en esas órdenes.
        $averias = [];
        if ($filas !== []) {
            $ids = array_column($filas, 'id');
            $tipoDe = array_column($filas, 'tipo', 'id');
            foreach (array_chunk($ids, 500) as $lote) {
                $st = $pdo->prepare('SELECT work_order_id, component_key FROM mod_gt_work_order_findings WHERE work_order_id IN (' . implode(',', array_fill(0, count($lote), '?')) . ')');
                $st->execute($lote);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $f) {
                    $cat = gt_vehicle_component_catalog($tipoDe[(int) $f['work_order_id']] ?? null);
                    $label = (string) ($cat[$f['component_key']]['label'] ?? gt_vehicle_component_label_any((string) $f['component_key']));
                    $averias[$label] = ($averias[$label] ?? 0) + 1;
                }
            }
            arsort($averias);
        }
        return [
            'filas' => $filas,
            'kpis' => [
                'ordenes' => $n,
                'facturacion' => round($sum('base'), 2),
                'ticket' => $n > 0 ? round($sum('base') / $n, 2) : 0.0,
                'margen' => round($sum('margen'), 2),
                'margen_pct' => $sum('base') > 0 ? round($sum('margen') / $sum('base') * 100, 1) : 0.0,
                'aprobacion_pct' => $resp !== [] ? round(count(array_filter($resp, static fn ($f) => $f['presupuesto'] !== 'rejected')) / count($resp) * 100, 1) : null,
                'plazo_pct' => $conPlazo !== [] ? round(array_sum(array_column($conPlazo, 'en_plazo')) / count($conPlazo) * 100, 1) : null,
                'dias_medio' => $n > 0 ? round($sum('dias') / $n, 1) : 0.0,
                'pendiente_cobro' => round(array_sum(array_map(static fn ($f) => in_array($f['cobro'], ['paid', 'waived'], true) ? 0 : max(0, $f['total'] - $f['cobrado']), $filas)), 2),
                'coste_hora' => $costeHora,
            ],
            'por_tipo' => $agrupar(static fn ($f) => $f['tipo_label']),
            'por_modelo' => array_slice($agrupar(static fn ($f) => trim($f['marca'] . ' ' . $f['modelo']) ?: 'Sin marca'), 0, 15),
            'averias' => array_slice($averias, 0, 12, true),
        ];
    }
}
