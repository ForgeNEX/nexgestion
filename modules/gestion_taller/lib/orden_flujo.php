<?php
/**
 * Orden de trabajo y flujo operativo (sección `gtot_*` de gestion_taller).
 *
 * Capa de datos y reglas de la sección. Se apoya en las tablas del taller
 * (`mod_gt_work_orders`, `mod_gt_parts_used`, `mod_gt_labor_entries`,
 * `mod_gt_estimates`, `mod_gt_work_order_findings`, `mod_gt_work_order_events`)
 * para no duplicar datos, y guarda solo lo que el taller no tenía en `mod_gt_ot_*`.
 *
 * Fases del flujo (8) ↔ estado del taller (kanban, seguimiento público, avisos):
 *   recibido→recibido · pendiente→recibido · diagnosis→diagnostico ·
 *   autorizacion→esperando_aprobacion · reparacion→reparando · control→control_calidad ·
 *   facturacion→listo_entrega · entregado→entregado.
 * Una pausa por «espera de pieza» pone el estado del taller en `esperando_piezas`.
 * Si otra sección cambia el estado, `gtot_sincronizar()` lo refleja en la fase.
 *
 * Modelo de referencia: módulo gestion_documental (fases con bloqueo de avance en
 * servidor, historial por cambio, pestañas por área).
 */

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/presupuesto_comun.php';

if (!function_exists('gtot_now')) {
    function gtot_now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('gtot_is_sqlite')) {
    function gtot_is_sqlite(PDO $pdo): bool
    {
        return strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    }
}

/* ------------------------------------------------------------------ */
/* Catálogos                                                          */
/* ------------------------------------------------------------------ */

if (!function_exists('gtot_fases_defecto')) {
    /**
     * Flujo de partida (especificación 6). Cada empresa lo edita en Ajustes:
     * renombrar, añadir, borrar, reordenar y decidir las reglas de cada fase.
     * @return list<array<string,mixed>>
     */
    function gtot_fases_defecto(): array
    {
        return [
            ['slug' => 'recibido', 'label' => 'Recibido', 'hint' => 'Entrada registrada', 'icon' => 'inbox', 'estado_taller' => 'recibido', 'req_autorizacion' => 0, 'req_terminado' => 0, 'req_factura' => 0],
            ['slug' => 'pendiente', 'label' => 'Pendiente', 'hint' => 'Sin asignar o esperando', 'icon' => 'hourglass', 'estado_taller' => 'recibido', 'req_autorizacion' => 0, 'req_terminado' => 0, 'req_factura' => 0],
            ['slug' => 'diagnosis', 'label' => 'Diagnosis', 'hint' => 'Pruebas en curso', 'icon' => 'scan-search', 'estado_taller' => 'diagnostico', 'req_autorizacion' => 0, 'req_terminado' => 0, 'req_factura' => 0],
            ['slug' => 'autorizacion', 'label' => 'Autorización', 'hint' => 'Esperando cliente', 'icon' => 'shield-check', 'estado_taller' => 'esperando_aprobacion', 'req_autorizacion' => 0, 'req_terminado' => 0, 'req_factura' => 0],
            ['slug' => 'reparacion', 'label' => 'Reparación', 'hint' => 'Trabajo autorizado', 'icon' => 'wrench', 'estado_taller' => 'reparando', 'req_autorizacion' => 1, 'req_terminado' => 0, 'req_factura' => 0],
            ['slug' => 'control', 'label' => 'Control', 'hint' => 'Revisión final', 'icon' => 'list-checks', 'estado_taller' => 'control_calidad', 'req_autorizacion' => 0, 'req_terminado' => 0, 'req_factura' => 0],
            ['slug' => 'facturacion', 'label' => 'Facturación', 'hint' => 'Preparar / cobrar', 'icon' => 'receipt', 'estado_taller' => 'listo_entrega', 'req_autorizacion' => 0, 'req_terminado' => 1, 'req_factura' => 0],
            ['slug' => 'entregado', 'label' => 'Entregado', 'hint' => 'Orden cerrada', 'icon' => 'flag', 'estado_taller' => 'entregado', 'req_autorizacion' => 0, 'req_terminado' => 0, 'req_factura' => 1],
        ];
    }
}

if (!function_exists('gtot_estados_taller')) {
    /** Estados del taller a los que puede ligarse una fase (kanban, seguimiento, avisos). */
    function gtot_estados_taller(PDO $pdo): array
    {
        $settings = gt_settings_get($pdo);
        $out = [];
        foreach (['recibido', 'diagnostico', 'esperando_aprobacion', 'esperando_piezas', 'reparando', 'control_calidad', 'listo_entrega', 'entregado'] as $k) {
            $out[$k] = gt_status_label($settings, $k);
        }
        return $out;
    }
}

if (!function_exists('gtot_fases')) {
    /**
     * Fases del flujo de esta empresa, en orden. Se siembran con el flujo de
     * partida la primera vez.
     * @return array<string,array<string,mixed>>
     */
    function gtot_fases(PDO $pdo, bool $refrescar = false): array
    {
        static $cache = null;
        if ($cache !== null && !$refrescar) {
            return $cache;
        }
        gtot_ensure_schema($pdo);
        $rows = [];
        try {
            $rows = $pdo->query('SELECT * FROM mod_gt_ot_fases ORDER BY orden ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($rows === []) {
                $ins = $pdo->prepare('INSERT INTO mod_gt_ot_fases (slug, label, hint, icon, estado_taller, req_autorizacion, req_terminado, req_factura, orden, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                foreach (gtot_fases_defecto() as $i => $f) {
                    $ins->execute([$f['slug'], $f['label'], $f['hint'], $f['icon'], $f['estado_taller'], $f['req_autorizacion'], $f['req_terminado'], $f['req_factura'], ($i + 1) * 10, gtot_now(), gtot_now()]);
                }
                $rows = $pdo->query('SELECT * FROM mod_gt_ot_fases ORDER BY orden ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_fases: ' . $e->getMessage());
        }
        if ($rows === []) {
            $rows = gtot_fases_defecto();
        }
        $cache = [];
        foreach ($rows as $r) {
            $r['status'] = (string) ($r['estado_taller'] ?? 'recibido');
            $r['final'] = $r['status'] === 'entregado';
            $cache[(string) $r['slug']] = $r;
        }
        return $cache;
    }
}

if (!function_exists('gtot_fase_label')) {
    function gtot_fase_label(PDO $pdo, ?string $fase): string
    {
        $fase = (string) $fase;
        return (string) (gtot_fases($pdo)[$fase]['label'] ?? ($fase === '' ? '—' : ucfirst(str_replace('_', ' ', $fase))));
    }
}

if (!function_exists('gtot_fase_indice')) {
    function gtot_fase_indice(PDO $pdo, string $fase): int
    {
        $i = array_search($fase, array_keys(gtot_fases($pdo)), true);
        return $i === false ? -1 : (int) $i;
    }
}

if (!function_exists('gtot_fase_inicial')) {
    function gtot_fase_inicial(PDO $pdo): string
    {
        $fases = gtot_fases($pdo);
        return (string) (array_key_first($fases) ?? 'recibido');
    }
}

if (!function_exists('gtot_fase_desde_estado')) {
    /**
     * Estado del taller → fase del flujo (cuando otra sección lo cambia): se
     * mantiene la fase actual si ya corresponde a ese estado; si no, la primera
     * fase ligada a él. Sin fase ligada, se queda donde está.
     */
    function gtot_fase_desde_estado(PDO $pdo, string $status, string $faseActual = ''): string
    {
        $fases = gtot_fases($pdo);
        if ($faseActual !== '' && isset($fases[$faseActual]) && $fases[$faseActual]['status'] === $status) {
            return $faseActual;
        }
        foreach ($fases as $slug => $f) {
            if ($f['status'] === $status) {
                return (string) $slug;
            }
        }
        if ($faseActual !== '' && isset($fases[$faseActual])) {
            return $faseActual;
        }
        return gtot_fase_inicial($pdo);
    }
}

if (!function_exists('gtot_fase_ligada_a')) {
    function gtot_fase_ligada_a(PDO $pdo, string $status): bool
    {
        foreach (gtot_fases($pdo) as $f) {
            if ($f['status'] === $status) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('gtot_slug')) {
    function gtot_slug(string $texto): string
    {
        $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto) ?: $texto;
        $t = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '_', $t), '_'));
        // Los ids acabados en dígito dan problemas en el core: se evita también aquí.
        $t = rtrim($t, '0123456789_');
        return substr($t !== '' ? $t : 'fase', 0, 40);
    }
}

if (!function_exists('gtot_causas_pausa')) {
    function gtot_causas_pausa(): array
    {
        return [
            'pieza' => 'Espera de pieza',
            'cliente' => 'Respuesta del cliente',
            'externo' => 'Servicio externo',
            'capacidad' => 'Falta de capacidad',
            'otra' => 'Otra',
        ];
    }
}

if (!function_exists('gtot_tarea_estados')) {
    function gtot_tarea_estados(): array
    {
        return ['pendiente' => 'Pendiente', 'en_curso' => 'En curso', 'hecha' => 'Hecha', 'cancelada' => 'Cancelada'];
    }
}

if (!function_exists('gtot_autorizacion_resultados')) {
    function gtot_autorizacion_resultados(): array
    {
        return ['aprobado' => 'Aprobado', 'parcial' => 'Parcialmente aprobado', 'rechazado' => 'Rechazado'];
    }
}

if (!function_exists('gtot_canales')) {
    /** Canales de autorización y de comunicación. */
    function gtot_canales(): array
    {
        return [
            'presencial' => 'Presencial',
            'llamada' => 'Llamada',
            'whatsapp' => 'WhatsApp',
            'email' => 'Correo',
            'sms' => 'SMS',
            'portal' => 'Portal de presupuesto',
            'aviso' => 'Aviso interno',
            'otro' => 'Otro',
        ];
    }
}

if (!function_exists('gtot_direcciones')) {
    function gtot_direcciones(): array
    {
        return ['saliente' => 'Taller → cliente', 'entrante' => 'Cliente → taller', 'interna' => 'Interna'];
    }
}

if (!function_exists('gtot_material_estados')) {
    function gtot_material_estados(): array
    {
        return [
            'prevista' => 'Prevista',
            'reservada' => 'Reservada',
            'consumida' => 'Consumida',
            'devuelta' => 'Devuelta',
            'pendiente' => 'Pendiente',
        ];
    }
}

if (!function_exists('gtot_material_estado_por_defecto')) {
    /** Estado de material deducido del aprovisionamiento de la pieza en el taller. */
    function gtot_material_estado_por_defecto(string $supplyStatus): string
    {
        return match ($supplyStatus) {
            'to_order', 'ordered' => 'pendiente',
            'received' => 'reservada',
            'installed' => 'consumida',
            'cancelled' => 'devuelta',
            default => 'prevista',
        };
    }
}

if (!function_exists('gtot_material_estado_efectivo')) {
    /**
     * El aprovisionamiento de la pieza (ficha del taller, pedidos) manda sobre si
     * está pendiente o no; el estado guardado en el flujo solo matiza el resto.
     * Así una pieza marcada «pendiente» deja de bloquear en cuanto se recibe, y
     * una pieza pedida vuelve a contar como pendiente aunque aquí dijera otra cosa.
     */
    function gtot_material_estado_efectivo(string $guardado, string $supplyStatus): string
    {
        $porSuministro = gtot_material_estado_por_defecto($supplyStatus);
        if ($guardado === '') {
            return $porSuministro;
        }
        if (in_array($supplyStatus, ['to_order', 'ordered'], true)) {
            return 'pendiente';
        }
        if ($supplyStatus === 'cancelled') {
            return 'devuelta';
        }
        if ($supplyStatus === 'installed') {
            return in_array($guardado, ['consumida', 'devuelta'], true) ? $guardado : 'consumida';
        }
        return $guardado === 'pendiente' ? $porSuministro : $guardado;
    }
}

if (!function_exists('gtot_checklist_estados')) {
    function gtot_checklist_estados(): array
    {
        return ['pendiente' => 'Pendiente', 'ok' => 'Correcto', 'ko' => 'Incorrecto', 'na' => 'No aplica'];
    }
}

if (!function_exists('gtot_documento_areas')) {
    function gtot_documento_areas(): array
    {
        return [
            'general' => 'General',
            'resguardo' => 'Resguardo firmado',
            'diagnosis' => 'Diagnosis',
            'presupuesto' => 'Presupuesto',
            'autorizacion' => 'Autorización',
            'comunicacion' => 'Comunicación',
            'control' => 'Control final',
            'cierre' => 'Cierre',
        ];
    }
}

if (!function_exists('gtot_tabs')) {
    /**
     * Pestañas de la orden, en el orden del trabajo (7). Cada una reúne varias
     * secciones (las 14 pestañas de antes, que siguen existiendo como secciones y
     * como nombres válidos en los enlaces: ver gtot_tab_de_seccion()).
     */
    function gtot_tabs(): array
    {
        return [
            'resumen' => ['label' => 'Resumen', 'icon' => 'layout-dashboard', 'secciones' => ['cabecera', 'solicitud']],
            'diagnosis' => ['label' => 'Diagnosis', 'icon' => 'scan-search', 'secciones' => ['diagnosis']],
            'presupuesto' => ['label' => 'Presupuesto', 'icon' => 'calculator', 'secciones' => ['mano_obra', 'presupuesto', 'autorizacion']],
            'trabajo' => ['label' => 'Trabajo', 'icon' => 'wrench', 'secciones' => ['tareas', 'materiales']],
            'control' => ['label' => 'Control final', 'icon' => 'list-checks', 'secciones' => ['control']],
            'entrega' => ['label' => 'Entrega', 'icon' => 'flag', 'secciones' => ['cobro', 'cierre']],
            'historial' => ['label' => 'Historial', 'icon' => 'history', 'secciones' => ['historial', 'comunicaciones', 'documentos']],
        ];
    }
}

if (!function_exists('gtot_tab_de_seccion')) {
    /** Pestaña que contiene una sección (o un nombre de pestaña antiguo); '' si no existe. */
    function gtot_tab_de_seccion(string $seccion): string
    {
        $tabs = gtot_tabs();
        if (isset($tabs[$seccion])) {
            return $seccion;
        }
        $alias = ['cabecera' => 'resumen', 'medios' => 'historial', 'archivos' => 'historial'];
        if (isset($alias[$seccion])) {
            return $alias[$seccion];
        }
        foreach ($tabs as $k => $t) {
            if (in_array($seccion, $t['secciones'], true)) {
                return $k;
            }
        }
        return '';
    }
}

if (!function_exists('gtot_tab_desde_clasica')) {
    /**
     * Pestaña de la ficha única que corresponde a una pestaña de la antigua ficha
     * del taller (gt_orden, parámetro order_tab), para no romper enlaces guardados.
     */
    function gtot_tab_desde_clasica(string $orderTab, string $tab = ''): string
    {
        if ($tab !== '' && gtot_tab_de_seccion($tab) !== '') {
            return gtot_tab_de_seccion($tab);
        }
        return gtot_tab_de_seccion(match ($orderTab) {
            'operativa' => 'solicitud',
            'diagnostico' => 'diagnosis',
            'piezas' => 'materiales',
            'labor' => 'mano_obra',
            'historial' => 'historial',
            'finanzas', 'cobro' => 'cobro',
            default => 'cabecera',
        });
    }
}

/* ------------------------------------------------------------------ */
/* Esquema                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gtot_ensure_schema')) {
    /**
     * Crea las tablas de la sección si faltan (instalaciones previas a 1.2.0).
     * Mismo esquema que db/install.*.sql.
     */
    function gtot_ensure_schema(PDO $pdo): void
    {
        static $hecho = false;
        if ($hecho) {
            return;
        }
        $hecho = true;
        $file = __DIR__ . '/../db/' . (gtot_is_sqlite($pdo) ? 'install.sqlite.sql' : 'install.mysql.sql');
        $sql = (string) @file_get_contents($file);
        $ini = strpos($sql, '-- ===== gtot:inicio');
        $fin = strpos($sql, '-- ===== gtot:fin');
        if ($ini === false || $fin === false) {
            return;
        }
        $bloque = substr($sql, $ini, $fin - $ini);
        foreach (preg_split('/;\s*\R/', $bloque) ?: [] as $sentencia) {
            $sentencia = trim((string) preg_replace('/^\s*--.*$/m', '', $sentencia));
            if ($sentencia === '') {
                continue;
            }
            try {
                $pdo->exec($sentencia);
            } catch (Throwable $e) {
                error_log('[gestion_taller] gtot_ensure_schema: ' . $e->getMessage());
            }
        }
        // Inicio de la tarea (para calcular su tiempo real si no se fichó): columna en caliente.
        try {
            $pdo->query('SELECT iniciada_at FROM mod_gt_ot_tareas WHERE 1 = 0');
        } catch (Throwable $e) {
            try {
                $pdo->exec('ALTER TABLE mod_gt_ot_tareas ADD COLUMN iniciada_at ' . (gtot_is_sqlite($pdo) ? 'TEXT' : 'DATETIME') . ' NULL');
            } catch (Throwable $e2) {
                error_log('[gestion_taller] gtot_ensure_schema iniciada_at: ' . $e2->getMessage());
            }
        }
    }
}

if (!function_exists('gtot_minutos_entre')) {
    /** Minutos entre dos fechas; null si falta alguna o el intervalo no es positivo. */
    function gtot_minutos_entre(?string $ini, ?string $fin): ?int
    {
        $a = $ini !== null && $ini !== '' ? strtotime($ini) : false;
        $b = $fin !== null && $fin !== '' ? strtotime($fin) : false;
        if ($a === false || $b === false || $b <= $a) {
            return null;
        }
        return max(1, (int) round(($b - $a) / 60));
    }
}

/* ------------------------------------------------------------------ */
/* Ajustes de la sección                                              */
/* ------------------------------------------------------------------ */

if (!function_exists('gtot_ajustes_defecto')) {
    function gtot_ajustes_defecto(): array
    {
        return [
            'reglas_globales' => false,
            'iva_pct' => 21,
            'tarifa_hora' => 45,
            'checklist' => [
                'prueba_carretera' => 'Prueba de carretera',
                'diagnosis_final' => 'Diagnosis final sin errores',
                'fugas' => 'Sin fugas',
                'niveles' => 'Niveles revisados',
                'testigos' => 'Testigos del cuadro apagados',
                'validacion' => 'Validación del responsable',
            ],
        ];
    }
}

if (!function_exists('gtot_ajustes')) {
    function gtot_ajustes(PDO $pdo): array
    {
        $a = gtot_ajustes_defecto();
        try {
            $rows = $pdo->query('SELECT clave, valor FROM mod_gt_ot_ajustes')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        } catch (Throwable $e) {
            $rows = [];
        }
        if (isset($rows['iva_pct']) && is_numeric($rows['iva_pct'])) {
            $a['iva_pct'] = max(0, (float) $rows['iva_pct']);
        }
        if (isset($rows['tarifa_hora']) && is_numeric($rows['tarifa_hora'])) {
            $a['tarifa_hora'] = max(0, (float) $rows['tarifa_hora']);
        }
        if (isset($rows['reglas_globales'])) {
            $a['reglas_globales'] = (string) $rows['reglas_globales'] === '1';
        }
        if (isset($rows['checklist'])) {
            $lista = json_decode((string) $rows['checklist'], true);
            if (is_array($lista) && $lista !== []) {
                $a['checklist'] = $lista;
            }
        }
        return $a;
    }
}

if (!function_exists('gtot_ajuste_guardar')) {
    function gtot_ajuste_guardar(PDO $pdo, string $clave, string $valor): void
    {
        $existe = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_ot_ajustes WHERE clave = ?');
        $existe->execute([$clave]);
        if ((int) $existe->fetchColumn() > 0) {
            $pdo->prepare('UPDATE mod_gt_ot_ajustes SET valor = ?, updated_at = ? WHERE clave = ?')->execute([$valor, gtot_now(), $clave]);
        } else {
            $pdo->prepare('INSERT INTO mod_gt_ot_ajustes (clave, valor, updated_at) VALUES (?, ?, ?)')->execute([$clave, $valor, gtot_now()]);
        }
    }
}

if (!function_exists('gtot_checklist_desde_texto')) {
    /** Una línea por punto de control → [clave => etiqueta]. */
    function gtot_checklist_desde_texto(string $texto): array
    {
        $out = [];
        foreach (preg_split('/\R/', $texto) ?: [] as $linea) {
            $etiqueta = trim((string) $linea);
            if ($etiqueta === '') {
                continue;
            }
            $clave = strtolower((string) preg_replace('/[^a-z0-9]+/i', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $etiqueta) ?: $etiqueta));
            $clave = trim($clave, '_');
            if ($clave === '' || isset($out[$clave])) {
                $clave = 'punto_' . (count($out) + 1) . '_x';
            }
            $out[substr($clave, 0, 60)] = mb_substr($etiqueta, 0, 180);
        }
        return $out;
    }
}

/* ------------------------------------------------------------------ */
/* Lectura                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gtot_orden_taller')) {
    /** Orden del taller con cliente, vehículo y responsable. */
    function gtot_orden_taller(PDO $pdo, int $orderId): ?array
    {
        $stmt = $pdo->prepare('SELECT o.*, c.name AS client_name, c.email AS client_email, c.phone AS client_phone,
                                      v.plate, v.brand, v.model, v.model_year, v.mileage, v.vin, v.color,
                                      u.name AS assigned_user_name
                               FROM mod_gt_work_orders o
                               INNER JOIN clients c ON c.id = o.client_id
                               INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
                               LEFT JOIN users u ON u.id = o.assigned_user_id
                               WHERE o.id = ? LIMIT 1');
        try {
            $stmt->execute([$orderId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            // Instalaciones sin columna clients.phone
            $stmt = $pdo->prepare('SELECT o.*, c.name AS client_name, c.email AS client_email, NULL AS client_phone,
                                          v.plate, v.brand, v.model, v.model_year, v.mileage, v.vin, v.color,
                                          u.name AS assigned_user_name
                                   FROM mod_gt_work_orders o
                                   INNER JOIN clients c ON c.id = o.client_id
                                   INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
                                   LEFT JOIN users u ON u.id = o.assigned_user_id
                                   WHERE o.id = ? LIMIT 1');
            $stmt->execute([$orderId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        }
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('gtot_flujo')) {
    /** Fila del flujo de la orden, creándola si no existe. */
    function gtot_flujo(PDO $pdo, int $orderId, array $orden): array
    {
        $stmt = $pdo->prepare('SELECT * FROM mod_gt_ot_ordenes WHERE work_order_id = ? LIMIT 1');
        $stmt->execute([$orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return $row;
        }
        $status = (string) ($orden['status'] ?? 'recibido');
        $pausada = $status === 'esperando_piezas' && !gtot_fase_ligada_a($pdo, 'esperando_piezas');
        $fase = gtot_fase_desde_estado($pdo, $pausada ? 'reparando' : $status);
        $ahora = gtot_now();
        $pdo->prepare('INSERT INTO mod_gt_ot_ordenes (work_order_id, fase, fase_desde, estado_sync, pausada, pausa_causa, pausa_desde, km_entrada, iva_pct, created_at, updated_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $orderId,
                $fase,
                (string) ($orden['opened_at'] ?? '') !== '' ? (string) $orden['opened_at'] : $ahora,
                $status,
                $pausada ? 1 : 0,
                $pausada ? 'pieza' : null,
                $pausada ? $ahora : null,
                ($orden['mileage'] ?? null) !== null ? (int) $orden['mileage'] : null,
                gtot_ajustes($pdo)['iva_pct'],
                $ahora,
                $ahora,
            ]);
        $pdo->prepare('INSERT INTO mod_gt_ot_historial (work_order_id, tipo, fase_origen, fase_destino, nota, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$orderId, 'apertura', null, $fase, 'Orden incorporada al flujo operativo.', null, $ahora]);
        $stmt->execute([$orderId]);
        return (array) $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('gtot_historial_add')) {
    function gtot_historial_add(PDO $pdo, int $orderId, string $tipo, ?string $origen, ?string $destino, string $nota, ?int $userId): void
    {
        $pdo->prepare('INSERT INTO mod_gt_ot_historial (work_order_id, tipo, fase_origen, fase_destino, nota, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$orderId, $tipo, $origen, $destino, $nota !== '' ? mb_substr($nota, 0, 2000) : null, $userId ?: null, gtot_now()]);
    }
}

if (!function_exists('gtot_evento_taller')) {
    /** Deja constancia en la línea de tiempo de la orden del taller (pestaña Historial de gt_orden). */
    function gtot_evento_taller(PDO $pdo, int $orderId, string $tipo, string $titulo, string $descripcion, bool $publico, ?int $userId): void
    {
        try {
            $pdo->prepare('INSERT INTO mod_gt_work_order_events (work_order_id, event_type, title, description, is_public, event_at, created_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$orderId, $tipo, mb_substr($titulo, 0, 180), $descripcion !== '' ? $descripcion : null, $publico ? 1 : 0, gtot_now(), $userId ?: null]);
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_evento_taller: ' . $e->getMessage());
        }
    }
}

if (!function_exists('gtot_sincronizar')) {
    /**
     * Si el estado del taller cambió desde otra sección (kanban, orden, portal),
     * refleja el cambio en la fase y lo anota en el historial. También recoloca
     * órdenes cuya fase se borró en Ajustes.
     */
    function gtot_sincronizar(PDO $pdo, array $orden, array $flujo, ?int $userId = null): array
    {
        $orderId = (int) $orden['id'];
        $status = (string) ($orden['status'] ?? '');
        $fases = gtot_fases($pdo);
        $faseActual = (string) ($flujo['fase'] ?? '');
        $faseValida = isset($fases[$faseActual]);
        if ($status === '' || ($status === (string) ($flujo['estado_sync'] ?? '') && $faseValida)) {
            return $flujo;
        }
        $ahora = gtot_now();
        $settings = gt_settings_get($pdo);
        if ($faseValida && (string) ($flujo['estado_sync'] ?? '') === '') {
            // Marca de «la fase manda» (orden movida al borrar/reordenar fases):
            // el estado del taller se alinea con la fase.
            $pausaPieza = (int) ($flujo['pausada'] ?? 0) === 1 && (string) ($flujo['pausa_causa'] ?? '') === 'pieza';
            $statusFase = (string) $fases[$faseActual]['status'];
            $nuevoStatus = ($pausaPieza || $status === 'entregado') ? $status : $statusFase;
            if ($nuevoStatus !== $status) {
                $pdo->prepare('UPDATE mod_gt_work_orders SET status = ?, closed_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                    ->execute([$nuevoStatus, $nuevoStatus === 'entregado' ? $ahora : null, $orderId]);
                gtot_evento_taller($pdo, $orderId, 'status', 'Estado actualizado', gt_status_label($settings, $nuevoStatus), true, $userId);
            }
            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET estado_sync = ?, updated_at = ? WHERE work_order_id = ?')->execute([$nuevoStatus, $ahora, $orderId]);
            $stmt = $pdo->prepare('SELECT * FROM mod_gt_ot_ordenes WHERE work_order_id = ? LIMIT 1');
            $stmt->execute([$orderId]);
            return (array) $stmt->fetch(PDO::FETCH_ASSOC);
        }
        $nota = 'Estado cambiado a «' . gt_status_label($settings, $status) . '» desde otra sección del taller.';
        $pausaPieza = (int) ($flujo['pausada'] ?? 0) === 1 && (string) ($flujo['pausa_causa'] ?? '') === 'pieza';

        if (!$faseValida) {
            $nuevaFase = gtot_fase_desde_estado($pdo, $status === 'esperando_piezas' ? 'reparando' : $status);
            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET fase = ?, fase_desde = ?, estado_sync = ?, updated_at = ? WHERE work_order_id = ?')
                ->execute([$nuevaFase, $ahora, $status, $ahora, $orderId]);
            gtot_historial_add($pdo, $orderId, 'sync', $faseActual !== '' ? $faseActual : null, $nuevaFase, 'La fase anterior ya no existe en el flujo: orden recolocada.', $userId);
        } elseif ($status === 'esperando_piezas' && !gtot_fase_ligada_a($pdo, 'esperando_piezas')) {
            if (!$pausaPieza) {
                $pdo->prepare('UPDATE mod_gt_ot_ordenes SET estado_sync = ?, pausada = 1, pausa_causa = ?, pausa_nota = ?, pausa_desde = ?, updated_at = ? WHERE work_order_id = ?')
                    ->execute([$status, 'pieza', 'Marcada en espera de piezas desde el taller.', $ahora, $ahora, $orderId]);
                gtot_historial_add($pdo, $orderId, 'pausa', $faseActual, $faseActual, $nota . ' Causa: espera de pieza.', $userId);
            } else {
                $pdo->prepare('UPDATE mod_gt_ot_ordenes SET estado_sync = ?, updated_at = ? WHERE work_order_id = ?')->execute([$status, $ahora, $orderId]);
            }
        } else {
            $nuevaFase = gtot_fase_desde_estado($pdo, $status, $faseActual);
            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET fase = ?, fase_desde = ?, estado_sync = ?' . ($pausaPieza ? ', pausada = 0, pausa_causa = NULL, pausa_nota = NULL, pausa_desde = NULL' : '') . ', updated_at = ? WHERE work_order_id = ?')
                ->execute([$nuevaFase, $nuevaFase !== $faseActual ? $ahora : (string) ($flujo['fase_desde'] ?? $ahora), $status, $ahora, $orderId]);
            if ($nuevaFase !== $faseActual) {
                gtot_historial_add($pdo, $orderId, 'sync', $faseActual, $nuevaFase, $nota, $userId);
            } elseif ($pausaPieza) {
                gtot_historial_add($pdo, $orderId, 'reanudar', $faseActual, $faseActual, $nota, $userId);
            }
        }
        $stmt = $pdo->prepare('SELECT * FROM mod_gt_ot_ordenes WHERE work_order_id = ? LIMIT 1');
        $stmt->execute([$orderId]);
        return (array) $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('gtot_cargar')) {
    /** Orden del taller + flujo sincronizado. null si la orden no existe. */
    function gtot_cargar(PDO $pdo, int $orderId): ?array
    {
        gtot_ensure_schema($pdo);
        $orden = $orderId > 0 ? gtot_orden_taller($pdo, $orderId) : null;
        if ($orden === null) {
            return null;
        }
        $flujo = gtot_sincronizar($pdo, $orden, gtot_flujo($pdo, $orderId, $orden));
        if ((string) ($flujo['estado_sync'] ?? '') !== '' && (string) $flujo['estado_sync'] !== (string) ($orden['status'] ?? '')) {
            // La sincronización alineó el estado del taller con la fase: la cabecera
            // debe pintar el estado nuevo en esta misma respuesta, no al recargar.
            $orden = gtot_orden_taller($pdo, $orderId) ?? $orden;
        }
        return ['orden' => $orden, 'flujo' => $flujo];
    }
}

if (!function_exists('gtot_tareas')) {
    function gtot_tareas(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare('SELECT t.*, u.name AS responsable_nombre, l.id AS labor_existe
                               FROM mod_gt_ot_tareas t
                               LEFT JOIN users u ON u.id = t.responsable_user_id
                               LEFT JOIN mod_gt_labor_entries l ON l.id = t.labor_entry_id
                               WHERE t.work_order_id = ? ORDER BY t.orden ASC, t.id ASC');
        $stmt->execute([$orderId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            if ((int) ($r['labor_entry_id'] ?? 0) > 0 && $r['labor_existe'] === null) {
                // La línea se borró en la ficha del taller: la tarea vuelve a poder imputarse.
                $pdo->prepare('UPDATE mod_gt_ot_tareas SET labor_entry_id = NULL WHERE id = ?')->execute([(int) $r['id']]);
                $r['labor_entry_id'] = null;
            }
        }
        unset($r);
        // Tiempo real de cada tarea: minutos registrados (a mano o sumados al fichar
        // desde la app) + fichaje en marcha; si no hay, del inicio al fin de la tarea
        // hecha. Sin dato: real_min = null (la ficha muestra «—», no «0 min»).
        $fich = [];
        try {
            $f = $pdo->prepare('SELECT tarea_id, MIN(inicio) AS primer_inicio, MAX(CASE WHEN fin IS NULL THEN inicio END) AS abierto_desde FROM mod_gt_tiempos WHERE work_order_id = ? AND tarea_id IS NOT NULL GROUP BY tarea_id');
            $f->execute([$orderId]);
            foreach ($f->fetchAll(PDO::FETCH_ASSOC) ?: [] as $x) {
                $fich[(int) $x['tarea_id']] = $x;
            }
        } catch (Throwable $e) {
            $fich = [];
        }
        $ahora = gtot_now();
        foreach ($rows as &$r) {
            $fx = $fich[(int) $r['id']] ?? [];
            $real = (int) ($r['minutos_reales'] ?? 0);
            $enMarcha = (string) ($fx['abierto_desde'] ?? '') !== '' ? gtot_minutos_entre((string) $fx['abierto_desde'], $ahora) : null;
            $r['real_en_marcha'] = $enMarcha !== null;
            if ($real > 0 || $enMarcha !== null) {
                $r['real_min'] = $real + (int) $enMarcha;
            } elseif ((string) $r['estado'] === 'hecha') {
                $ini = (string) ($r['iniciada_at'] ?? '') !== '' ? (string) $r['iniciada_at'] : (string) ($fx['primer_inicio'] ?? '');
                $r['real_min'] = gtot_minutos_entre($ini, (string) ($r['completed_at'] ?? ''));
            } else {
                $r['real_min'] = null;
            }
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('gtot_minutos_texto')) {
    /** «45 min», «2 h 05 min» o «—» si no hay dato. */
    function gtot_minutos_texto(?int $min): string
    {
        if ($min === null || $min <= 0) {
            return '—';
        }
        return $min < 60 ? $min . ' min' : intdiv($min, 60) . ' h ' . str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT) . ' min';
    }
}

if (!function_exists('gtot_piezas')) {
    /** Piezas del taller + estado de material de la sección + nº de pedido a proveedor. */
    function gtot_piezas(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare('SELECT p.*, m.estado AS material_estado, m.numero_pedido AS material_pedido, m.nota AS material_nota
                               FROM mod_gt_parts_used p
                               LEFT JOIN mod_gt_ot_materiales m ON m.part_id = p.id
                               WHERE p.work_order_id = ? ORDER BY p.id ASC');
        $stmt->execute([$orderId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $codigos = [];
        try {
            $q = $pdo->prepare('SELECT i.part_id, so.public_code FROM mod_gt_supplier_order_items i INNER JOIN mod_gt_supplier_orders so ON so.id = i.supplier_order_id WHERE i.work_order_id = ?');
            $q->execute([$orderId]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $codigos[(int) $r['part_id']] = (string) $r['public_code'];
            }
        } catch (Throwable $e) {
            $codigos = [];
        }
        foreach ($rows as &$r) {
            $r['material_estado'] = gtot_material_estado_efectivo((string) ($r['material_estado'] ?? ''), (string) ($r['supply_status'] ?? 'stock'));
            $pedido = trim((string) ($r['material_pedido'] ?? ''));
            if ($pedido === '') {
                $pedido = $codigos[(int) $r['id']] ?? '';
                if ($pedido === '' && (int) ($r['erp_purchase_order_id'] ?? 0) > 0) {
                    $pedido = 'ERP #' . (int) $r['erp_purchase_order_id'];
                }
            }
            $r['numero_pedido'] = $pedido;
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('gtot_mano_obra')) {
    function gtot_mano_obra(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM mod_gt_labor_entries WHERE work_order_id = ? ORDER BY id ASC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtot_presupuesto_lineas')) {
    function gtot_presupuesto_lineas(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM mod_gt_ot_presupuesto_lineas WHERE work_order_id = ? ORDER BY tipo ASC, id ASC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtot_presupuesto_totales')) {
    /** Totales de la orden con el mismo cálculo que la ficha, el presupuesto CRM y el portal. */
    function gtot_presupuesto_totales(PDO $pdo, int $orderId): array
    {
        return gt_presupuesto_totales($pdo, $orderId, gt_presupuesto_iva_pct($pdo, $orderId, (float) gtot_ajustes($pdo)['iva_pct']));
    }
}

if (!function_exists('gtot_presupuesto_sincronizar')) {
    /**
     * Tras cambiar servicios externos, descuentos o impuesto en el flujo, lleva
     * el nuevo total al presupuesto del taller (ficha, portal y presupuesto CRM).
     * Si el cliente ya lo aprobó no se toca: el nuevo importe necesita otra
     * autorización. Devuelve un texto para el mensaje de la acción.
     */
    function gtot_presupuesto_sincronizar(PDO $pdo, int $orderId, ?float $ivaPct = null): string
    {
        $est = gtot_estimacion_taller($pdo, $orderId);
        if ($est === null) {
            // Aún no hay presupuesto del cliente: se crea (CRM o, si no se puede, copia local).
            require_once __DIR__ . '/cierre.php';
            gtcie_ensure_schema($pdo);
            $est = gtdoc_asegurar_presupuesto($pdo, $orderId);
            if ($est === null) {
                return '';
            }
        }
        $iva = $ivaPct ?? gt_presupuesto_iva_pct($pdo, $orderId, (float) gtot_ajustes($pdo)['iva_pct']);
        $tot = gt_presupuesto_totales($pdo, $orderId, $iva);
        if ((string) ($est['status'] ?? '') === 'approved') {
            return abs((float) $est['total_amount'] - $tot['total']) >= 0.01
                ? ' El cliente aprobó ' . gtot_dinero((float) $est['total_amount']) . ' y el presupuesto queda en ' . gtot_dinero($tot['total']) . ': registra una nueva autorización.'
                : '';
        }
        $aviso = '';
        try {
            require_once __DIR__ . '/commercial_budget.php';
            $sync = gt_commercial_budget_sync($pdo, $orderId, (int) ($GLOBALS['current_user_id'] ?? 0), (int) ($GLOBALS['current_group_id'] ?? 0), $iva);
            if (!empty($sync['locked'])) {
                $aviso = ' El presupuesto CRM ya no está en borrador y conserva sus líneas.';
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_presupuesto_sincronizar: ' . $e->getMessage());
        }
        try {
            $pdo->prepare('UPDATE mod_gt_estimates SET total_parts = ?, total_labor = ?, total_tax = ?, total_amount = ?, updated_at = CURRENT_TIMESTAMP WHERE work_order_id = ?')
                ->execute([$tot['piezas'], $tot['mano_obra'], $tot['iva'], $tot['total'], $orderId]);
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_presupuesto_sincronizar estimate: ' . $e->getMessage());
        }
        return ' Presupuesto del cliente actualizado a ' . gtot_dinero($tot['total']) . '.' . $aviso;
    }
}

if (!function_exists('gtot_presupuesto_versiones')) {
    function gtot_presupuesto_versiones(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare('SELECT v.*, u.name AS user_nombre FROM mod_gt_ot_presupuesto_versiones v LEFT JOIN users u ON u.id = v.user_id WHERE v.work_order_id = ? ORDER BY v.version DESC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtot_estimacion_taller')) {
    /** Presupuesto del taller (el que el cliente aprueba en el portal). */
    function gtot_estimacion_taller(PDO $pdo, int $orderId): ?array
    {
        try {
            $stmt = $pdo->prepare('SELECT * FROM mod_gt_estimates WHERE work_order_id = ? LIMIT 1');
            $stmt->execute([$orderId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('gtot_autorizaciones')) {
    function gtot_autorizaciones(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare('SELECT a.*, u.name AS user_nombre, d.nombre AS documento_nombre, d.ruta AS documento_ruta
                               FROM mod_gt_ot_autorizaciones a
                               LEFT JOIN users u ON u.id = a.user_id
                               LEFT JOIN mod_gt_ot_documentos d ON d.id = a.documento_id
                               WHERE a.work_order_id = ? ORDER BY a.fecha DESC, a.id DESC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtot_comunicaciones')) {
    function gtot_comunicaciones(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare('SELECT c.*, u.name AS user_nombre FROM mod_gt_ot_comunicaciones c LEFT JOIN users u ON u.id = c.user_id WHERE c.work_order_id = ? ORDER BY c.fecha DESC, c.id DESC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtot_checklist')) {
    /** Checklist de control final de la orden (se siembra con los puntos de Ajustes). */
    function gtot_checklist(PDO $pdo, int $orderId, array $ajustes): array
    {
        $stmt = $pdo->prepare('SELECT c.*, u.name AS user_nombre FROM mod_gt_ot_checklist c LEFT JOIN users u ON u.id = c.user_id WHERE c.work_order_id = ? ORDER BY c.orden ASC, c.id ASC');
        $stmt->execute([$orderId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows === []) {
            $ins = $pdo->prepare('INSERT INTO mod_gt_ot_checklist (work_order_id, clave, etiqueta, estado, orden, updated_at) VALUES (?, ?, ?, ?, ?, ?)');
            $i = 0;
            foreach ((array) ($ajustes['checklist'] ?? []) as $clave => $etiqueta) {
                $ins->execute([$orderId, (string) $clave, (string) $etiqueta, 'pendiente', ++$i, gtot_now()]);
            }
            $stmt->execute([$orderId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        return $rows;
    }
}

if (!function_exists('gtot_documentos')) {
    function gtot_documentos(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare('SELECT d.*, u.name AS user_nombre FROM mod_gt_ot_documentos d LEFT JOIN users u ON u.id = d.user_id WHERE d.work_order_id = ? ORDER BY d.created_at DESC, d.id DESC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtot_medios_taller')) {
    /** Medios del core ya vinculados a la orden desde la ficha del taller. */
    function gtot_medios_taller(PDO $pdo, int $orderId): array
    {
        try {
            $stmt = $pdo->prepare("SELECT m.id, m.original_name, m.mime_type, m.path, m.created_at FROM core_media m
                                   WHERE (m.entity_type = 'work_order' AND m.entity_id = ?)
                                      OR (m.entity_type = 'gt_work_order' AND m.entity_id = ?)
                                      OR m.id IN (SELECT l.media_id FROM mod_gt_work_order_media l WHERE l.work_order_id = ?)
                                   ORDER BY m.created_at DESC, m.id DESC");
            $stmt->execute([$orderId, $orderId, $orderId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gtot_hallazgos')) {
    function gtot_hallazgos(PDO $pdo, int $orderId): array
    {
        try {
            $stmt = $pdo->prepare('SELECT * FROM mod_gt_work_order_findings WHERE work_order_id = ? ORDER BY id DESC');
            $stmt->execute([$orderId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gtot_historial')) {
    function gtot_historial(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare('SELECT h.*, u.name AS user_nombre FROM mod_gt_ot_historial h LEFT JOIN users u ON u.id = h.user_id WHERE h.work_order_id = ? ORDER BY h.created_at DESC, h.id DESC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

/* ------------------------------------------------------------------ */
/* Reglas de cambio de estado (6.2)                                   */
/* ------------------------------------------------------------------ */

if (!function_exists('gtot_autorizada')) {
    /**
     * ¿Hay autorización válida? Manda la decisión MÁS RECIENTE del cliente, venga
     * del registro del flujo o del portal de presupuesto. Los trabajos
     * preautorizados cuentan siempre. Un «aprobado» puesto a mano en la ficha
     * sin respuesta del cliente no cuenta como autorización.
     */
    function gtot_autorizada(PDO $pdo, int $orderId, array $flujo): array
    {
        if ((int) ($flujo['preautorizado'] ?? 0) === 1) {
            return ['ok' => true, 'motivo' => 'Trabajos preautorizados'];
        }
        $decisiones = [];
        try {
            $stmt = $pdo->prepare('SELECT resultado, fecha, id FROM mod_gt_ot_autorizaciones WHERE work_order_id = ? ORDER BY fecha DESC, id DESC LIMIT 1');
            $stmt->execute([$orderId]);
            $a = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($a)) {
                $decisiones[] = [
                    'ok' => in_array((string) $a['resultado'], ['aprobado', 'parcial'], true),
                    'cuando' => (string) $a['fecha'],
                    'motivo' => match ((string) $a['resultado']) {
                        'parcial' => 'Autorización parcial registrada',
                        'rechazado' => 'La última respuesta registrada del cliente es un rechazo',
                        default => 'Autorización registrada',
                    },
                ];
            }
        } catch (Throwable $e) {
        }
        $est = gtot_estimacion_taller($pdo, $orderId);
        $manual = false;
        if ($est !== null && in_array((string) ($est['status'] ?? ''), ['approved', 'rejected'], true)) {
            $delCliente = (int) ($est['approved_by_client_id'] ?? 0) > 0 || trim((string) ($est['approval_ip'] ?? '')) !== '';
            $delFlujo = str_starts_with((string) ($est['approval_note'] ?? ''), 'Registrada en taller');
            if ($delCliente) {
                $decisiones[] = [
                    'ok' => (string) $est['status'] === 'approved',
                    'cuando' => (string) (($est['approved_at'] ?? '') !== '' ? $est['approved_at'] : $est['updated_at']),
                    'motivo' => (string) $est['status'] === 'approved' ? 'Presupuesto aprobado por el cliente en el portal' : 'El cliente rechazó el presupuesto en el portal',
                ];
            } elseif (!$delFlujo && (string) $est['status'] === 'approved') {
                $manual = true;
            }
        }
        if ($decisiones === []) {
            // Autorización firmada en la recepción hasta un importe (RD 1457/1986): vale mientras el presupuesto no lo supere.
            try {
                $lim = $pdo->prepare('SELECT presupuesto_opcion, presupuesto_limite FROM mod_gt_work_orders WHERE id = ?');
                $lim->execute([$orderId]);
                $l = $lim->fetch(PDO::FETCH_ASSOC) ?: [];
                if ((string) ($l['presupuesto_opcion'] ?? '') === 'limite' && (float) ($l['presupuesto_limite'] ?? 0) > 0) {
                    $total = (float) (gtot_presupuesto_totales($pdo, $orderId)['total'] ?? 0);
                    $txt = number_format((float) $l['presupuesto_limite'], 2, ',', '.') . ' €';
                    return $total <= (float) $l['presupuesto_limite'] + 0.005
                        ? ['ok' => true, 'motivo' => 'Dentro del importe autorizado en la recepción (' . $txt . ')']
                        : ['ok' => false, 'motivo' => 'El presupuesto (' . number_format($total, 2, ',', '.') . ' €) supera el importe autorizado en la recepción (' . $txt . '): necesita la aceptación del cliente'];
                }
            } catch (Throwable $e) {
            }
            return ['ok' => false, 'motivo' => $manual
                ? 'El presupuesto figura aprobado en la ficha pero sin respuesta del cliente: regístrala en Autorización'
                : 'Sin autorización del cliente'];
        }
        usort($decisiones, static fn ($x, $y) => strcmp((string) $y['cuando'], (string) $x['cuando']));
        return ['ok' => $decisiones[0]['ok'], 'motivo' => $decisiones[0]['motivo']];
    }
}

if (!function_exists('gtot_bloqueos_terminar')) {
    /** Motivos que impiden marcar la orden como terminada. @return list<string> */
    function gtot_bloqueos_terminar(PDO $pdo, int $orderId): array
    {
        $motivos = [];
        $t = $pdo->prepare("SELECT operacion FROM mod_gt_ot_tareas WHERE work_order_id = ? AND estado IN ('pendiente','en_curso') ORDER BY orden, id");
        $t->execute([$orderId]);
        $abiertas = $t->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if ($abiertas !== []) {
            $motivos[] = count($abiertas) . ' tarea(s) abierta(s): ' . implode(', ', array_slice(array_map('strval', $abiertas), 0, 4)) . (count($abiertas) > 4 ? '…' : '');
        }
        $pendientes = [];
        foreach (gtot_piezas($pdo, $orderId) as $p) {
            if ($p['material_estado'] === 'pendiente') {
                $pendientes[] = (string) $p['part_name'];
            }
        }
        if ($pendientes !== []) {
            $motivos[] = count($pendientes) . ' pieza(s) pendiente(s): ' . implode(', ', array_slice($pendientes, 0, 4)) . (count($pendientes) > 4 ? '…' : '');
        }
        $c = $pdo->prepare('SELECT etiqueta, estado FROM mod_gt_ot_checklist WHERE work_order_id = ? ORDER BY orden, id');
        $c->execute([$orderId]);
        $check = $c->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($check === []) {
            $motivos[] = 'Checklist final sin revisar';
        } else {
            $sin = [];
            $ko = [];
            foreach ($check as $row) {
                if ($row['estado'] === 'pendiente') {
                    $sin[] = (string) $row['etiqueta'];
                } elseif ($row['estado'] === 'ko') {
                    $ko[] = (string) $row['etiqueta'];
                }
            }
            if ($sin !== []) {
                $motivos[] = 'Checklist final incompleto: ' . implode(', ', array_slice($sin, 0, 4)) . (count($sin) > 4 ? '…' : '');
            }
            if ($ko !== []) {
                $motivos[] = 'Checklist final con puntos incorrectos: ' . implode(', ', $ko);
            }
        }
        return $motivos;
    }
}

if (!function_exists('gtot_requisitos')) {
    /**
     * Requisitos para ENTRAR en cada fase según las reglas configuradas en ella
     * y en las fases que se saltarían desde la actual (avanzar de golpe no
     * esquiva ninguna regla).
     * @return array<string,list<array{ok:bool,texto:string,regla:string}>>
     */
    function gtot_requisitos(PDO $pdo, int $orderId, array $flujo): array
    {
        $fases = gtot_fases($pdo);
        $slugs = array_keys($fases);
        $actual = gtot_fase_indice($pdo, (string) ($flujo['fase'] ?? ''));
        $cache = [];
        $comprobar = static function (string $regla) use (&$cache, $pdo, $orderId, $flujo): array {
            if (isset($cache[$regla])) {
                return $cache[$regla];
            }
            if ($regla === 'autorizacion') {
                $a = gtot_autorizada($pdo, $orderId, $flujo);
                return $cache[$regla] = ['ok' => $a['ok'], 'texto' => $a['motivo'], 'regla' => $regla];
            }
            if ($regla === 'terminado') {
                $b = gtot_bloqueos_terminar($pdo, $orderId);
                return $cache[$regla] = ['ok' => $b === [], 'texto' => $b === [] ? 'Tareas cerradas, piezas sin pendientes y checklist final completo' : implode(' · ', $b), 'regla' => $regla];
            }
            $factura = trim((string) ($flujo['cierre_factura_num'] ?? '')) !== '';
            $sinFactura = trim((string) ($flujo['cierre_sin_factura_motivo'] ?? '')) !== '';
            return $cache[$regla] = [
                'ok' => $factura || $sinFactura,
                'texto' => $factura ? 'Factura ' . (string) $flujo['cierre_factura_num'] : ($sinFactura ? 'Cierre sin factura: ' . (string) $flujo['cierre_sin_factura_motivo'] : 'Falta registrar la factura o el motivo de cierre sin factura (en Facturación de la orden)'),
                'regla' => $regla,
            ];
        };
        $out = [];
        foreach ($slugs as $i => $slug) {
            $reglas = [];
            $desde = $i > $actual ? $actual + 1 : $i;
            for ($j = max(0, $desde); $j <= $i; $j++) {
                $f = $fases[$slugs[$j]];
                if ((int) ($f['req_autorizacion'] ?? 0) === 1) {
                    $reglas['autorizacion'] = true;
                }
                if ((int) ($f['req_terminado'] ?? 0) === 1) {
                    $reglas['terminado'] = true;
                }
                if ((int) ($f['req_factura'] ?? 0) === 1) {
                    $reglas['factura'] = true;
                }
            }
            $out[$slug] = array_map($comprobar, array_keys($reglas));
        }
        return $out;
    }
}

if (!function_exists('gtot_cambiar_fase')) {
    /**
     * Cambia la fase aplicando las reglas configuradas (6.2). Guarda historial
     * (fecha, hora y usuario), sincroniza el estado del taller y avisa al cliente
     * como el kanban.
     * @return array{ok:bool,error?:string,message?:string}
     */
    function gtot_cambiar_fase(PDO $pdo, int $orderId, string $destino, string $nota, ?int $userId): array
    {
        $fases = gtot_fases($pdo);
        if (!isset($fases[$destino])) {
            return ['ok' => false, 'error' => 'Fase de destino no válida.'];
        }
        $datos = gtot_cargar($pdo, $orderId);
        if ($datos === null) {
            return ['ok' => false, 'error' => 'No se encontró la orden.'];
        }
        $orden = $datos['orden'];
        $flujo = $datos['flujo'];
        $origen = (string) $flujo['fase'];
        if ($origen === $destino) {
            return ['ok' => true, 'message' => 'La orden ya estaba en ' . gtot_fase_label($pdo, $destino) . '.'];
        }
        if ((string) $orden['status'] === 'entregado' || !empty($fases[$origen]['final'])) {
            return ['ok' => false, 'error' => 'Una orden entregada está cerrada: no admite cambios de fase.'];
        }
        if ((int) ($flujo['pausada'] ?? 0) === 1) {
            return ['ok' => false, 'error' => 'La orden está en pausa (' . (gtot_causas_pausa()[(string) $flujo['pausa_causa']] ?? 'pausa') . '). Reanúdala antes de cambiar de fase.'];
        }
        $avanza = gtot_fase_indice($pdo, $destino) > gtot_fase_indice($pdo, $origen);
        $validacion = '';
        if ($avanza && gtot_requiere_validacion($pdo, $origen, $destino)) {
            // Validación final del jefe de taller (permiso «gtot_orden.validar»).
            if (!gtot_puede_validar($pdo)) {
                return ['ok' => false, 'error' => 'Pasar a «' . gtot_fase_label($pdo, $destino) . '» exige la validación técnica del jefe de taller.'];
            }
            $validacion = 'Validación técnica';
        }
        if ($avanza) {
            $fallos = [];
            foreach (gtot_requisitos($pdo, $orderId, $flujo)[$destino] ?? [] as $req) {
                if (!$req['ok']) {
                    $fallos[] = $req['texto'];
                }
            }
            if ($fallos !== []) {
                return ['ok' => false, 'error' => 'No puedes pasar a «' . gtot_fase_label($pdo, $destino) . '»: ' . implode(' · ', $fallos) . '.'];
            }
        } elseif (trim($nota) === '') {
            return ['ok' => false, 'error' => 'Para volver a una fase anterior indica el motivo.'];
        }

        $settings = gt_settings_get($pdo);
        $statusAnterior = (string) $orden['status'];
        $statusNuevo = (string) $fases[$destino]['status'];
        $ahora = gtot_now();
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET fase = ?, fase_desde = ?, estado_sync = ?, updated_at = ? WHERE work_order_id = ?')
                ->execute([$destino, $ahora, $statusNuevo, $ahora, $orderId]);
            if (!empty($fases[$destino]['final'])) {
                // Entrega: si nadie rellenó «Fecha de entrega» / «Entregado a», se ponen ahora (el cliente).
                $pdo->prepare('UPDATE mod_gt_ot_ordenes SET cierre_entregado_at = COALESCE(cierre_entregado_at, ?), cierre_entregado_a = COALESCE(NULLIF(cierre_entregado_a, \'\'), ?) WHERE work_order_id = ?')
                    ->execute([$ahora, (string) ($orden['client_name'] ?? '') !== '' ? (string) $orden['client_name'] : null, $orderId]);
            }
            if ($statusNuevo !== $statusAnterior) {
                $pdo->prepare('UPDATE mod_gt_work_orders SET status = ?, closed_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                    ->execute([$statusNuevo, $statusNuevo === 'entregado' ? $ahora : null, $orderId]);
                gtot_evento_taller($pdo, $orderId, 'status', 'Estado actualizado', gt_status_label($settings, $statusNuevo), true, $userId);
            } else {
                gtot_evento_taller($pdo, $orderId, 'planning', 'Fase: ' . gtot_fase_label($pdo, $destino), trim('Flujo operativo: ' . gtot_fase_label($pdo, $origen) . ' → ' . gtot_fase_label($pdo, $destino) . '. ' . $nota), false, $userId);
            }
            gtot_historial_add($pdo, $orderId, 'fase', $origen, $destino, $nota, $userId);
            if ($validacion !== '') {
                gtot_historial_add($pdo, $orderId, 'validacion', $origen, $destino, 'Finalización técnica validada.', $userId);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtot_cambiar_fase: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo cambiar la fase.'];
        }

        if ($statusNuevo !== $statusAnterior) {
            gtot_avisar_cliente($pdo, $orderId, $statusNuevo, $settings);
        }
        return ['ok' => true, 'message' => 'Orden en fase «' . gtot_fase_label($pdo, $destino) . '».'];
    }
}

if (!function_exists('gtot_avisar_cliente')) {
    /** Mismo aviso que manda el kanban al cambiar de estado. */
    function gtot_avisar_cliente(PDO $pdo, int $orderId, string $status, array $settings): void
    {
        try {
            require_once __DIR__ . '/../actions/_notify.php';
            if (function_exists('gt_notify_for_order')) {
                $label = gt_status_label($settings, $status);
                gt_notify_for_order($pdo, $orderId, $status === 'listo_entrega' ? 'vehicle_ready' : 'status_changed', ['status_label' => $label]);
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_avisar_cliente: ' . $e->getMessage());
        }
    }
}

if (!function_exists('gtot_pausar')) {
    function gtot_pausar(PDO $pdo, int $orderId, string $causa, string $nota, ?int $userId): array
    {
        $causas = gtot_causas_pausa();
        if (!isset($causas[$causa])) {
            return ['ok' => false, 'error' => 'Indica la causa de la pausa.'];
        }
        if ($causa === 'otra' && trim($nota) === '') {
            return ['ok' => false, 'error' => 'Con la causa «Otra» describe el motivo de la pausa.'];
        }
        $datos = gtot_cargar($pdo, $orderId);
        if ($datos === null) {
            return ['ok' => false, 'error' => 'No se encontró la orden.'];
        }
        $flujo = $datos['flujo'];
        if ((string) $datos['orden']['status'] === 'entregado') {
            return ['ok' => false, 'error' => 'Una orden entregada no se puede pausar.'];
        }
        if ((int) $flujo['pausada'] === 1) {
            return ['ok' => false, 'error' => 'La orden ya está en pausa.'];
        }
        $ahora = gtot_now();
        $statusAnterior = (string) $datos['orden']['status'];
        $settings = gt_settings_get($pdo);
        try {
            $pdo->beginTransaction();
            $nuevoStatus = $causa === 'pieza' ? 'esperando_piezas' : $statusAnterior;
            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET pausada = 1, pausa_causa = ?, pausa_nota = ?, pausa_desde = ?, estado_sync = ?, updated_at = ? WHERE work_order_id = ?')
                ->execute([$causa, $nota !== '' ? $nota : null, $ahora, $nuevoStatus, $ahora, $orderId]);
            if ($nuevoStatus !== $statusAnterior) {
                $pdo->prepare('UPDATE mod_gt_work_orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$nuevoStatus, $orderId]);
                gtot_evento_taller($pdo, $orderId, 'status', 'Estado actualizado', gt_status_label($settings, $nuevoStatus), true, $userId);
            } else {
                gtot_evento_taller($pdo, $orderId, 'planning', 'Orden en pausa', $causas[$causa] . ($nota !== '' ? ': ' . $nota : ''), false, $userId);
            }
            gtot_historial_add($pdo, $orderId, 'pausa', (string) $flujo['fase'], (string) $flujo['fase'], $causas[$causa] . ($nota !== '' ? ' — ' . $nota : ''), $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtot_pausar: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo pausar la orden.'];
        }
        if ($causa === 'pieza' && $statusAnterior !== 'esperando_piezas') {
            gtot_avisar_cliente($pdo, $orderId, 'esperando_piezas', $settings);
        }
        return ['ok' => true, 'message' => 'Orden en pausa: ' . $causas[$causa] . '.'];
    }
}

if (!function_exists('gtot_reanudar')) {
    function gtot_reanudar(PDO $pdo, int $orderId, string $nota, ?int $userId): array
    {
        $datos = gtot_cargar($pdo, $orderId);
        if ($datos === null) {
            return ['ok' => false, 'error' => 'No se encontró la orden.'];
        }
        $flujo = $datos['flujo'];
        if ((int) $flujo['pausada'] !== 1) {
            return ['ok' => true, 'message' => 'La orden no estaba en pausa.'];
        }
        $fase = (string) $flujo['fase'];
        $statusFase = (string) (gtot_fases($pdo)[$fase]['status'] ?? 'recibido');
        $statusAnterior = (string) $datos['orden']['status'];
        $settings = gt_settings_get($pdo);
        $ahora = gtot_now();
        $causa = gtot_causas_pausa()[(string) $flujo['pausa_causa']] ?? 'pausa';
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE mod_gt_ot_ordenes SET pausada = 0, pausa_causa = NULL, pausa_nota = NULL, pausa_desde = NULL, estado_sync = ?, updated_at = ? WHERE work_order_id = ?')
                ->execute([$statusFase, $ahora, $orderId]);
            if ($statusAnterior !== $statusFase) {
                $pdo->prepare('UPDATE mod_gt_work_orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$statusFase, $orderId]);
                gtot_evento_taller($pdo, $orderId, 'status', 'Estado actualizado', gt_status_label($settings, $statusFase), true, $userId);
            } else {
                gtot_evento_taller($pdo, $orderId, 'planning', 'Orden reanudada', 'Fin de pausa (' . $causa . ')' . ($nota !== '' ? ': ' . $nota : ''), false, $userId);
            }
            gtot_historial_add($pdo, $orderId, 'reanudar', $fase, $fase, 'Fin de pausa (' . $causa . ')' . ($nota !== '' ? ' — ' . $nota : ''), $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtot_reanudar: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo reanudar la orden.'];
        }
        return ['ok' => true, 'message' => 'Orden reanudada en ' . gtot_fase_label($pdo, $fase) . '.'];
    }
}

/* ------------------------------------------------------------------ */
/* Configuración del flujo (fases por empresa)                        */
/* ------------------------------------------------------------------ */

if (!function_exists('gtot_fase_guardar')) {
    /** Alta o edición de una fase. $slugOriginal vacío = alta (al final del flujo). */
    function gtot_fase_guardar(PDO $pdo, string $slugOriginal, array $d, ?int $userId): array
    {
        $fases = gtot_fases($pdo, true);
        $label = mb_substr(trim((string) ($d['label'] ?? '')), 0, 80);
        if ($label === '') {
            return ['ok' => false, 'error' => 'La fase necesita un nombre.'];
        }
        $estados = gtot_estados_taller($pdo);
        $estado = (string) ($d['estado_taller'] ?? '');
        if (!isset($estados[$estado])) {
            return ['ok' => false, 'error' => 'Elige el estado del taller al que corresponde la fase.'];
        }
        $campos = [
            'label' => $label,
            'hint' => mb_substr(trim((string) ($d['hint'] ?? '')), 0, 160),
            'icon' => preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($d['icon'] ?? ''))) ?: 'circle',
            'estado_taller' => $estado,
            'req_autorizacion' => !empty($d['req_autorizacion']) ? 1 : 0,
            'req_terminado' => !empty($d['req_terminado']) ? 1 : 0,
            'req_factura' => !empty($d['req_factura']) ? 1 : 0,
        ];
        $ahora = gtot_now();
        try {
            if ($slugOriginal !== '') {
                if (!isset($fases[$slugOriginal])) {
                    return ['ok' => false, 'error' => 'La fase no existe.'];
                }
                $pdo->prepare('UPDATE mod_gt_ot_fases SET label = ?, hint = ?, icon = ?, estado_taller = ?, req_autorizacion = ?, req_terminado = ?, req_factura = ?, updated_at = ? WHERE slug = ?')
                    ->execute([$campos['label'], $campos['hint'], $campos['icon'], $campos['estado_taller'], $campos['req_autorizacion'], $campos['req_terminado'], $campos['req_factura'], $ahora, $slugOriginal]);
                gtot_fases($pdo, true);
                return ['ok' => true, 'message' => 'Fase «' . $label . '» actualizada.'];
            }
            $base = gtot_slug($label);
            $slug = $base;
            $n = 0;
            while (isset($fases[$slug])) {
                $slug = $base . '_' . str_repeat('x', ++$n);
            }
            $orden = 10;
            foreach ($fases as $f) {
                $orden = max($orden, (int) ($f['orden'] ?? 0) + 10);
            }
            $posicion = (string) ($d['despues_de'] ?? '');
            if ($posicion !== '' && isset($fases[$posicion])) {
                // Hueco justo después de la fase elegida.
                $ref = (int) $fases[$posicion]['orden'];
                $pdo->prepare('UPDATE mod_gt_ot_fases SET orden = orden + 10 WHERE orden > ?')->execute([$ref]);
                $orden = $ref + 10;
            } elseif ($posicion === '__inicio') {
                $pdo->exec('UPDATE mod_gt_ot_fases SET orden = orden + 10');
                $orden = 10;
            }
            $pdo->prepare('INSERT INTO mod_gt_ot_fases (slug, label, hint, icon, estado_taller, req_autorizacion, req_terminado, req_factura, orden, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$slug, $campos['label'], $campos['hint'], $campos['icon'], $campos['estado_taller'], $campos['req_autorizacion'], $campos['req_terminado'], $campos['req_factura'], $orden, $ahora, $ahora]);
            gtot_fases($pdo, true);
            return ['ok' => true, 'message' => 'Fase «' . $label . '» añadida al flujo.'];
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_fase_guardar: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo guardar la fase.'];
        }
    }
}

if (!function_exists('gtot_fase_mover')) {
    function gtot_fase_mover(PDO $pdo, string $slug, string $direccion): array
    {
        $fases = gtot_fases($pdo, true);
        $slugs = array_keys($fases);
        $i = array_search($slug, $slugs, true);
        if ($i === false) {
            return ['ok' => false, 'error' => 'La fase no existe.'];
        }
        $j = $direccion === 'arriba' ? $i - 1 : $i + 1;
        if ($j < 0 || $j >= count($slugs)) {
            return ['ok' => true, 'message' => 'La fase ya está en el extremo del flujo.'];
        }
        [$slugs[$i], $slugs[$j]] = [$slugs[$j], $slugs[$i]];
        $up = $pdo->prepare('UPDATE mod_gt_ot_fases SET orden = ?, updated_at = ? WHERE slug = ?');
        foreach ($slugs as $k => $s) {
            $up->execute([($k + 1) * 10, gtot_now(), $s]);
        }
        gtot_fases($pdo, true);
        return ['ok' => true, 'message' => 'Orden del flujo actualizado.'];
    }
}

if (!function_exists('gtot_fase_borrar')) {
    /** Borra una fase; las órdenes que estén en ella pasan a $destino. */
    function gtot_fase_borrar(PDO $pdo, string $slug, string $destino, ?int $userId): array
    {
        $fases = gtot_fases($pdo, true);
        if (!isset($fases[$slug])) {
            return ['ok' => false, 'error' => 'La fase no existe.'];
        }
        if (count($fases) <= 1) {
            return ['ok' => false, 'error' => 'El flujo necesita al menos una fase.'];
        }
        $c = $pdo->prepare('SELECT work_order_id FROM mod_gt_ot_ordenes WHERE fase = ?');
        $c->execute([$slug]);
        $ordenes = array_map('intval', $c->fetchAll(PDO::FETCH_COLUMN) ?: []);
        if ($ordenes !== [] && ($destino === '' || $destino === $slug || !isset($fases[$destino]))) {
            return ['ok' => false, 'error' => 'Hay ' . count($ordenes) . ' orden(es) en «' . $fases[$slug]['label'] . '»: elige a qué fase pasan antes de borrarla.'];
        }
        try {
            $pdo->beginTransaction();
            if ($ordenes !== []) {
                $pdo->prepare('UPDATE mod_gt_ot_ordenes SET fase = ?, fase_desde = ?, updated_at = ? WHERE fase = ?')
                    ->execute([$destino, gtot_now(), gtot_now(), $slug]);
                foreach ($ordenes as $oid) {
                    gtot_historial_add($pdo, $oid, 'fase', $slug, $destino, 'Fase «' . $fases[$slug]['label'] . '» eliminada del flujo: orden movida a «' . $fases[$destino]['label'] . '».', $userId);
                }
            }
            $pdo->prepare('DELETE FROM mod_gt_ot_fases WHERE slug = ?')->execute([$slug]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtot_fase_borrar: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo borrar la fase.'];
        }
        gtot_fases($pdo, true);
        // Las órdenes movidas se resincronizan con el estado del taller de su nueva fase al abrirlas.
        if ($ordenes !== []) {
            $pdo->prepare("UPDATE mod_gt_ot_ordenes SET estado_sync = '' WHERE fase = ?")->execute([$destino]);
        }
        return ['ok' => true, 'message' => 'Fase eliminada' . ($ordenes !== [] ? ' y ' . count($ordenes) . ' orden(es) movidas a «' . $fases[$destino]['label'] . '»' : '') . '.'];
    }
}

if (!function_exists('gtot_fases_restablecer')) {
    /** Vuelve al flujo de partida. Las órdenes en fases que desaparecen se recolocan por su estado. */
    function gtot_fases_restablecer(PDO $pdo): array
    {
        try {
            $pdo->exec('DELETE FROM mod_gt_ot_fases');
            gtot_fases($pdo, true);
            $pdo->exec("UPDATE mod_gt_ot_ordenes SET estado_sync = ''");
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'No se pudo restablecer el flujo.'];
        }
        return ['ok' => true, 'message' => 'Flujo restablecido a las 8 fases de partida.'];
    }
}

/* ------------------------------------------------------------------ */
/* Enganches para las otras secciones del taller                      */
/* ------------------------------------------------------------------ */
/*
 * Kanban, Órdenes activas, la ficha y la app del personal llaman a estas
 * funciones SOLO si este fichero existe, y todas toleran que las tablas del
 * flujo no estén: un taller que no usa la sección sigue funcionando igual.
 */

if (!function_exists('gtot_en_uso')) {
    /** ¿La orden ha pasado alguna vez por el flujo? (sin crear tablas ni filas) */
    function gtot_en_uso(PDO $pdo, int $orderId): ?array
    {
        try {
            $stmt = $pdo->prepare('SELECT * FROM mod_gt_ot_ordenes WHERE work_order_id = ? LIMIT 1');
            $stmt->execute([$orderId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('gtot_taller_usa_flujo')) {
    /** ¿Este taller usa la sección? (alguna orden ha pasado ya por el flujo) */
    function gtot_taller_usa_flujo(PDO $pdo): bool
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        try {
            return $cache = $pdo->query('SELECT 1 FROM mod_gt_ot_ordenes LIMIT 1')->fetchColumn() !== false;
        } catch (Throwable $e) {
            return $cache = false;
        }
    }
}

if (!function_exists('gtot_reglas_globales_activas')) {
    /** Opción de Ajustes del flujo «Aplicar las reglas en todo el taller» (apagada por defecto). */
    function gtot_reglas_globales_activas(PDO $pdo): bool
    {
        try {
            $stmt = $pdo->prepare('SELECT valor FROM mod_gt_ot_ajustes WHERE clave = ?');
            $stmt->execute(['reglas_globales']);
            return (string) $stmt->fetchColumn() === '1';
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('gtot_validar_estado_externo')) {
    /**
     * Antes de que otra sección cambie el estado de una orden. Con la opción
     * global apagada no bloquea nada. Con ella encendida aplica las mismas
     * reglas que el flujo: pausa, autorización, trabajo terminado y factura.
     * @return array{ok:bool,error?:string}
     */
    function gtot_validar_estado_externo(PDO $pdo, int $orderId, string $statusNuevo): array
    {
        if (!gtot_reglas_globales_activas($pdo)) {
            return ['ok' => true];
        }
        try {
            $datos = gtot_cargar($pdo, $orderId);
            if ($datos === null) {
                return ['ok' => true];
            }
            $flujo = $datos['flujo'];
            $faseActual = (string) $flujo['fase'];
            $pausada = (int) ($flujo['pausada'] ?? 0) === 1;
            $causa = (string) ($flujo['pausa_causa'] ?? '');
            if ($statusNuevo === 'esperando_piezas' && !gtot_fase_ligada_a($pdo, 'esperando_piezas')) {
                return ['ok' => true];
            }
            if ($pausada && $causa !== 'pieza') {
                return ['ok' => false, 'error' => 'La orden está en pausa en el flujo (' . (gtot_causas_pausa()[$causa] ?? 'pausa') . '). Reanúdala en Orden de trabajo.'];
            }
            $destino = gtot_fase_desde_estado($pdo, $statusNuevo, $faseActual);
            if (gtot_fase_indice($pdo, $destino) <= gtot_fase_indice($pdo, $faseActual)) {
                return ['ok' => true];
            }
            if (gtot_requiere_validacion($pdo, $faseActual, $destino) && !gtot_puede_validar($pdo)) {
                return ['ok' => false, 'error' => 'Pasar a «' . gtot_fase_label($pdo, $destino) . '» exige la validación técnica del jefe de taller.'];
            }
            $fallos = [];
            foreach (gtot_requisitos($pdo, $orderId, $flujo)[$destino] ?? [] as $req) {
                if (!$req['ok']) {
                    $fallos[] = $req['texto'];
                }
            }
            if ($fallos !== []) {
                return ['ok' => false, 'error' => 'No se puede pasar a «' . gtot_fase_label($pdo, $destino) . '»: ' . implode(' · ', $fallos) . '.'];
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_validar_estado_externo: ' . $e->getMessage());
        }
        return ['ok' => true];
    }
}

if (!function_exists('gtot_tras_estado_externo')) {
    /** Después de que otra sección cambie el estado: la fase se actualiza ya, a nombre de quien lo hizo. */
    function gtot_tras_estado_externo(PDO $pdo, int $orderId, ?int $userId): void
    {
        try {
            $flujo = gtot_en_uso($pdo, $orderId);
            if ($flujo === null) {
                return;
            }
            $orden = gtot_orden_taller($pdo, $orderId);
            if ($orden !== null) {
                gtot_sincronizar($pdo, $orden, $flujo, $userId ?: null);
            }
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtot_tras_estado_externo: ' . $e->getMessage());
        }
    }
}

if (!function_exists('gtot_fases_de_ordenes')) {
    /**
     * Fase del flujo de varias órdenes (para mostrarla en el kanban). Solo las
     * que han pasado por el flujo. @return array<int,array{label:string,pausada:bool}>
     */
    function gtot_fases_de_ordenes(PDO $pdo, array $orderIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $orderIds)));
        if ($ids === []) {
            return [];
        }
        try {
            $stmt = $pdo->prepare('SELECT work_order_id, fase, pausada FROM mod_gt_ot_ordenes WHERE work_order_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $stmt->execute($ids);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($rows === []) {
                return [];
            }
            $fases = gtot_fases($pdo);
            $out = [];
            foreach ($rows as $r) {
                $out[(int) $r['work_order_id']] = ['label' => (string) ($fases[(string) $r['fase']]['label'] ?? ''), 'pausada' => (int) $r['pausada'] === 1];
            }
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gtot_limpiar_orden')) {
    /** Al borrar una orden: documentos del flujo (ficheros y filas) y el resto de filas mod_gt_ot_*. */
    function gtot_limpiar_orden(PDO $pdo, int $orderId): void
    {
        try {
            $d = $pdo->prepare('SELECT ruta FROM mod_gt_ot_documentos WHERE work_order_id = ?');
            $d->execute([$orderId]);
            $rutas = $d->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if ($rutas !== [] && function_exists('app_module_upload_dir')) {
                $dir = rtrim((string) app_module_upload_dir('gestion_taller', 'ot_documentos'), '/');
                foreach ($rutas as $ruta) {
                    $f = $dir . '/' . basename((string) $ruta);
                    if (is_file($f)) {
                        @unlink($f);
                    }
                }
            }
        } catch (Throwable $e) {
            return; // Sin tablas del flujo: nada que limpiar.
        }
        foreach (['mod_gt_ot_documentos', 'mod_gt_ot_historial', 'mod_gt_ot_tareas', 'mod_gt_ot_autorizaciones', 'mod_gt_ot_presupuesto_lineas',
                  'mod_gt_ot_presupuesto_versiones', 'mod_gt_ot_materiales', 'mod_gt_ot_comunicaciones', 'mod_gt_ot_checklist', 'mod_gt_ot_ordenes'] as $t) {
            try {
                $pdo->prepare('DELETE FROM ' . $t . ' WHERE work_order_id = ?')->execute([$orderId]);
            } catch (Throwable $e) {
            }
        }
    }
}

/* ------------------------------------------------------------------ */
/* Listado                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gtot_listado')) {
    /**
     * Órdenes del taller con su fase. Sincroniza las que cambiaron de estado en
     * otras secciones antes de listar.
     */
    function gtot_listado(PDO $pdo, string $fase = '', string $busqueda = '', bool $soloPausadas = false, bool $incluirEntregadas = false): array
    {
        gtot_ensure_schema($pdo);
        $sql = 'SELECT o.id, o.status, o.priority, o.public_code, o.opened_at, o.promised_delivery_at, o.breakdown_reason, o.assigned_user_id,
                       c.name AS client_name, v.plate, v.brand, v.model, u.name AS assigned_user_name,
                       f.fase, f.fase_desde, f.estado_sync, f.pausada, f.pausa_causa, f.pausa_desde, f.ubicacion
                FROM mod_gt_work_orders o
                INNER JOIN clients c ON c.id = o.client_id
                INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
                LEFT JOIN users u ON u.id = o.assigned_user_id
                LEFT JOIN mod_gt_ot_ordenes f ON f.work_order_id = o.id';
        $rows = $pdo->query($sql . ' ORDER BY o.id DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $r) {
            if ($r['fase'] === null || (string) $r['estado_sync'] !== (string) $r['status']) {
                $datos = gtot_cargar($pdo, (int) $r['id']);
                if ($datos !== null) {
                    foreach (['fase', 'fase_desde', 'estado_sync', 'pausada', 'pausa_causa', 'pausa_desde', 'ubicacion'] as $k) {
                        $r[$k] = $datos['flujo'][$k] ?? null;
                    }
                }
            }
            $out[] = $r;
        }
        // Permisos por rol: sin «Ver órdenes de otros», solo las propias.
        if (is_file(__DIR__ . '/permisos.php')) {
            require_once __DIR__ . '/permisos.php';
            if (!gt_puede($pdo, 'gt_orden.ver_todas')) {
                $out = array_values(array_filter($out, static fn (array $r): bool => gt_perm_puede_orden($pdo, (int) $r['id'])));
            }
        }
        $cuentas = array_fill_keys(array_keys(gtot_fases($pdo)), 0);
        $pausadas = 0;
        foreach ($out as $r) {
            $cuentas[(string) $r['fase']] = ($cuentas[(string) $r['fase']] ?? 0) + 1;
            if ((int) $r['pausada'] === 1 && (string) $r['status'] !== 'entregado') {
                $pausadas++;
            }
        }
        $q = mb_strtolower(trim($busqueda), 'UTF-8');
        $filtradas = array_values(array_filter($out, static function (array $r) use ($fase, $q, $soloPausadas, $incluirEntregadas): bool {
            if ($fase !== '' && $r['fase'] !== $fase) {
                return false;
            }
            if ($fase === '' && !$incluirEntregadas && (string) $r['status'] === 'entregado') {
                return false;
            }
            if ($soloPausadas && (int) $r['pausada'] !== 1) {
                return false;
            }
            if ($q !== '') {
                $hay = mb_strtolower(implode(' ', [$r['id'], $r['public_code'], $r['client_name'], $r['plate'], $r['brand'], $r['model'], $r['assigned_user_name'], $r['ubicacion']]), 'UTF-8');
                if (!str_contains($hay, $q)) {
                    return false;
                }
            }
            return true;
        }));
        return ['filas' => $filtradas, 'cuentas' => $cuentas, 'pausadas' => $pausadas];
    }
}

/* ------------------------------------------------------------------ */
/* Utilidades de vista                                                */
/* ------------------------------------------------------------------ */

if (!function_exists('gtot_fecha')) {
    function gtot_fecha(?string $valor, bool $hora = true): string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return '—';
        }
        $ts = strtotime($valor);
        return $ts ? date($hora ? 'd/m/Y H:i' : 'd/m/Y', $ts) : $valor;
    }
}

if (!function_exists('gtot_dinero')) {
    function gtot_dinero(float $v): string
    {
        return number_format($v, 2, ',', '.') . ' €';
    }
}

if (!function_exists('gtot_fecha_input')) {
    /** Normaliza lo que llega de un datepicker (Y-m-d\TH:i, Y-m-d, d/m/Y) a Y-m-d H:i:s. */
    function gtot_fecha_input(string $valor, bool $conHora = true): ?string
    {
        $valor = trim(str_replace('T', ' ', $valor));
        if ($valor === '') {
            return null;
        }
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})(?:\s+(\d{2}):(\d{2}))?#', $valor, $m)) {
            $valor = $m[3] . '-' . $m[2] . '-' . $m[1] . (isset($m[4]) ? ' ' . $m[4] . ':' . $m[5] : '');
        }
        $ts = strtotime($valor);
        if (!$ts) {
            return null;
        }
        return date($conHora ? 'Y-m-d H:i:s' : 'Y-m-d', $ts);
    }
}

if (!function_exists('gtot_requiere_validacion')) {
    /** ¿Entre origen y destino hay alguna fase que exige trabajo terminado? */
    function gtot_requiere_validacion(PDO $pdo, string $origen, string $destino): bool
    {
        $slugs = array_keys(gtot_fases($pdo));
        $a = gtot_fase_indice($pdo, $origen);
        $b = gtot_fase_indice($pdo, $destino);
        for ($i = $a + 1; $i <= $b; $i++) {
            if ((int) (gtot_fases($pdo)[$slugs[$i]]['req_terminado'] ?? 0) === 1) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('gtot_puede_validar')) {
    /** Con las restricciones por rol apagadas, cualquiera con acceso a la orden valida (como siempre). */
    function gtot_puede_validar(PDO $pdo): bool
    {
        if (!is_file(__DIR__ . '/permisos.php')) {
            return true;
        }
        require_once __DIR__ . '/permisos.php';
        return gt_puede($pdo, 'gtot_orden.validar');
    }
}

