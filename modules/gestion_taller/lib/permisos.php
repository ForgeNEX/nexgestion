<?php
/**
 * Permisos por rol del taller (§2 de las especificaciones).
 *
 * El core asigna permisos POR GRUPO y por pantalla/acción según manifest.json
 * (Configuración › Módulos › permisos). Este fichero no inventa otro sistema:
 * - declara las capacidades finas del taller (ver órdenes de otros, ver costes,
 *   cambiar precios, borrar, reabrir, validar) como permisos de vista del
 *   manifest, para que aparezcan en la matriz del core;
 * - las consulta con GestorModulos::tienePermiso(), igual que _guard.php;
 * - y solo las APLICA cuando el administrador enciende «Aplicar restricciones
 *   por rol» (apagado por defecto: el taller funciona como siempre).
 *
 * Dos precauciones del contrato del core:
 * - tienePermiso() devuelve false si la clave aún no tiene fila y puede no
 *   aplicar la excepción del grupo Administrador → el administrador se detecta
 *   aparte y siempre puede (además, grupos con acceso total configurables).
 * - Nunca lanza: si algo falla, se concede (el core ya protegió la pantalla).
 */

if (!function_exists('gt_perm_capacidades')) {
    /**
     * Capacidades finas: clave => [etiqueta, explicación, roles recomendados].
     * Roles: gerencia, recepcion, jefe, mecanico, almacen, consulta.
     */
    function gt_perm_capacidades(): array
    {
        return [
            'gt_orden.ver_todas' => ['Ver órdenes de otros mecánicos', 'Sin él, el usuario solo ve y toca las órdenes que tiene asignadas o en las que tiene tareas.', ['gerencia', 'recepcion', 'jefe', 'consulta']],
            'gt_orden.ver_costes' => ['Ver costes de compra y márgenes', 'Sin él no se muestran ni se pueden cambiar los costes de las piezas.', ['gerencia', 'almacen']],
            'gt_orden.cambiar_precios' => ['Cambiar precios, descuentos e impuestos', 'Precios de piezas, presupuesto, servicios externos, descuentos, IVA y tarifas de trabajos habituales. Sin él, las piezas que añade quedan a precio 0 para que administración las valore.', ['gerencia', 'recepcion']],
            'gt_orden.eliminar' => ['Borrar órdenes e historial', 'Borrar órdenes entregadas, hallazgos, comunicaciones, documentos y vehículos sin historial.', ['gerencia']],
            'gt_orden.reabrir' => ['Reabrir órdenes entregadas', 'Con motivo obligatorio; queda registrado quién y por qué.', ['gerencia']],
            'gtot_orden.validar' => ['Validar la finalización técnica', 'Solo quien lo tiene puede pasar una orden a las fases que exigen trabajo terminado (control final → facturación).', ['gerencia', 'jefe']],
        ];
    }
}

if (!function_exists('gt_perm_roles')) {
    function gt_perm_roles(): array
    {
        return [
            'gerencia' => 'Administrador / Gerencia',
            'recepcion' => 'Recepción / Administración',
            'jefe' => 'Jefe de taller',
            'mecanico' => 'Mecánico',
            'almacen' => 'Almacén / Compras',
            'consulta' => 'Consulta',
        ];
    }
}

if (!function_exists('gt_perm_matriz_recomendada')) {
    /**
     * Matriz recomendada por pantalla (permisos del manifest) y rol, siguiendo
     * la tabla de roles de las especificaciones. Solo es una guía para el
     * administrador: la asignación real se hace en el core.
     * @return array<string,array{0:string,1:array<string,list<string>>}>
     */
    function gt_perm_matriz_recomendada(): array
    {
        return [
            'gt_panel' => ['Panel del taller', ['gerencia' => ['ver'], 'recepcion' => ['ver'], 'jefe' => ['ver'], 'mecanico' => ['ver'], 'consulta' => ['ver']]],
            'gt_recepcion' => ['Recepción', ['gerencia' => ['ver', 'crear', 'editar'], 'recepcion' => ['ver', 'crear', 'editar'], 'jefe' => ['ver', 'crear']]],
            'gt_activos' => ['Órdenes activas', ['gerencia' => ['ver', 'editar'], 'recepcion' => ['ver', 'editar'], 'jefe' => ['ver', 'editar'], 'mecanico' => ['ver'], 'consulta' => ['ver']]],
            'gt_kanban' => ['Kanban', ['gerencia' => ['ver', 'editar'], 'recepcion' => ['ver', 'editar'], 'jefe' => ['ver', 'editar'], 'mecanico' => ['ver', 'editar'], 'consulta' => ['ver']]],
            'gt_agenda' => ['Agenda', ['gerencia' => ['ver', 'editar'], 'recepcion' => ['ver', 'editar'], 'jefe' => ['ver', 'editar'], 'mecanico' => ['ver'], 'consulta' => ['ver']]],
            'gt_orden' => ['Ficha de la orden', [
                'gerencia' => ['ver', 'editar', 'ver_todas', 'ver_costes', 'cambiar_precios', 'eliminar', 'reabrir'],
                'recepcion' => ['ver', 'editar', 'ver_todas', 'cambiar_precios'],
                'jefe' => ['ver', 'editar', 'ver_todas'],
                'mecanico' => ['ver', 'editar'],
                'almacen' => ['ver', 'ver_costes'],
                'consulta' => ['ver', 'ver_todas'],
            ]],
            'gt_pedidos' => ['Pedidos de piezas', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar'], 'jefe' => ['ver'], 'consulta' => ['ver']]],
            'gt_pedido_proveedor' => ['Pedido a proveedor', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar']]],
            'gt_historial' => ['Historial cerrado', ['gerencia' => ['ver', 'editar'], 'recepcion' => ['ver'], 'jefe' => ['ver'], 'consulta' => ['ver']]],
            'gt_analitica' => ['Analítica del taller', ['gerencia' => ['ver'], 'recepcion' => ['ver']]],
            'gt_config' => ['Configuración del taller', ['gerencia' => ['ver', 'editar']]],
            'gtot_flujo' => ['Flujo operativo', ['gerencia' => ['ver'], 'recepcion' => ['ver'], 'jefe' => ['ver'], 'mecanico' => ['ver'], 'consulta' => ['ver']]],
            'gtot_orden' => ['Orden de trabajo', ['gerencia' => ['ver', 'editar', 'validar'], 'recepcion' => ['ver', 'editar'], 'jefe' => ['ver', 'editar', 'validar'], 'mecanico' => ['ver', 'editar'], 'consulta' => ['ver']]],
            'gtot_ajustes' => ['Flujo · ajustes y fases', ['gerencia' => ['ver', 'editar']]],
            'gtv_vehiculos' => ['Vehículos', ['gerencia' => ['ver'], 'recepcion' => ['ver'], 'jefe' => ['ver'], 'mecanico' => ['ver'], 'consulta' => ['ver']]],
            'gtv_ficha' => ['Ficha del vehículo', ['gerencia' => ['ver', 'editar'], 'recepcion' => ['ver', 'editar'], 'jefe' => ['ver', 'editar'], 'mecanico' => ['ver'], 'consulta' => ['ver']]],
            'gtv_form' => ['Vehículo · alta y edición', ['gerencia' => ['ver', 'editar'], 'recepcion' => ['ver', 'editar'], 'jefe' => ['ver', 'editar']]],
            'gtv_trabajos' => ['Trabajos habituales', ['gerencia' => ['ver', 'editar'], 'jefe' => ['ver', 'editar'], 'recepcion' => ['ver']]],
            'gtf_facturacion' => ['Facturación del taller', ['gerencia' => ['ver', 'editar'], 'recepcion' => ['ver', 'editar']]],
            'gtf_orden' => ['Preparar factura', ['gerencia' => ['ver', 'editar'], 'recepcion' => ['ver', 'editar']]],
            'gtcat_piezas' => ['Catálogo de piezas', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar'], 'jefe' => ['ver'], 'recepcion' => ['ver'], 'mecanico' => ['ver'], 'consulta' => ['ver']]],
            'gtcat_ficha' => ['Ficha de la pieza', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar'], 'jefe' => ['ver'], 'recepcion' => ['ver'], 'mecanico' => ['ver']]],
            'gtcat_importar' => ['Importar catálogo', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar']]],
            'gtalm_almacen' => ['Almacén', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar'], 'jefe' => ['ver'], 'consulta' => ['ver']]],
            'gtalm_recuento' => ['Recuento de inventario', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar']]],
            'gtcmp_pedidos' => ['Compras', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar'], 'jefe' => ['ver']]],
            'gtcmp_pedido' => ['Pedido de compra', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar'], 'jefe' => ['ver']]],
            'gtcmp_proveedores' => ['Proveedores', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar']]],
            'gtcmp_proveedor' => ['Ficha del proveedor', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar']]],
            'gtcmp_devoluciones' => ['Devoluciones a proveedor', ['gerencia' => ['ver', 'editar'], 'almacen' => ['ver', 'editar']]],
            'gtm_movil' => ['App móvil del taller', ['gerencia' => ['ver', 'escanear', 'avance', 'fase', 'pausar', 'asignarse', 'tiempo', 'tareas', 'notas', 'cliente', 'diagnosis', 'fotos', 'piezas_anadir', 'piezas_pedir', 'piezas_montar', 'checklist', 'etiqueta'], 'jefe' => ['ver', 'escanear', 'avance', 'fase', 'pausar', 'asignarse', 'tiempo', 'tareas', 'notas', 'cliente', 'diagnosis', 'fotos', 'piezas_anadir', 'piezas_pedir', 'piezas_montar', 'checklist', 'etiqueta'], 'mecanico' => ['ver', 'escanear', 'avance', 'fase', 'pausar', 'asignarse', 'tiempo', 'tareas', 'notas', 'cliente', 'diagnosis', 'fotos', 'piezas_anadir', 'piezas_pedir', 'piezas_montar', 'checklist', 'etiqueta'], 'recepcion' => ['ver', 'escanear', 'avance', 'notas', 'cliente', 'fotos', 'etiqueta'], 'almacen' => ['ver', 'escanear', 'avance', 'piezas_anadir', 'piezas_pedir', 'piezas_montar'], 'consulta' => ['ver', 'escanear', 'avance']]],
            'gtm_etiqueta' => ['Etiqueta QR del vehículo', ['gerencia' => ['ver'], 'recepcion' => ['ver'], 'jefe' => ['ver'], 'mecanico' => ['ver']]],
            'gtlev_lista' => ['Lista de espera', ['gerencia' => ['ver', 'gestionar'], 'recepcion' => ['ver', 'gestionar'], 'jefe' => ['ver'], 'consulta' => ['ver']]],
        ];
    }
}

/* ------------------------------------------------------------------ */
/* Ajustes                                                            */
/* ------------------------------------------------------------------ */

if (!function_exists('gt_perm_ensure_schema')) {
    function gt_perm_ensure_schema(PDO $pdo): void
    {
        static $hecho = false;
        if ($hecho) {
            return;
        }
        $hecho = true;
        $sqlite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
        try {
            $pdo->exec($sqlite
                ? 'CREATE TABLE IF NOT EXISTS mod_gt_perm_ajustes (clave TEXT NOT NULL PRIMARY KEY, valor TEXT NULL, updated_at TEXT NULL)'
                : 'CREATE TABLE IF NOT EXISTS mod_gt_perm_ajustes (clave VARCHAR(64) NOT NULL PRIMARY KEY, valor TEXT NULL, updated_at DATETIME NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('gt_perm_ajustes')) {
    /** @return array{restricciones:bool,grupos_total:list<int>} */
    function gt_perm_ajustes(PDO $pdo, bool $refrescar = false): array
    {
        static $cache = null;
        if ($cache !== null && !$refrescar) {
            return $cache;
        }
        $a = ['restricciones' => false, 'grupos_total' => []];
        try {
            gt_perm_ensure_schema($pdo);
            foreach ($pdo->query('SELECT clave, valor FROM mod_gt_perm_ajustes')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [] as $k => $v) {
                if ($k === 'restricciones') {
                    $a['restricciones'] = (string) $v === '1';
                } elseif ($k === 'grupos_total') {
                    $a['grupos_total'] = array_values(array_filter(array_map('intval', explode(',', (string) $v))));
                }
            }
        } catch (Throwable $e) {
        }
        return $cache = $a;
    }
}

if (!function_exists('gt_perm_ajuste_guardar')) {
    function gt_perm_ajuste_guardar(PDO $pdo, string $clave, string $valor): void
    {
        gt_perm_ensure_schema($pdo);
        $e = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_perm_ajustes WHERE clave = ?');
        $e->execute([$clave]);
        $pdo->prepare((int) $e->fetchColumn() > 0 ? 'UPDATE mod_gt_perm_ajustes SET valor = ?, updated_at = ? WHERE clave = ?' : 'INSERT INTO mod_gt_perm_ajustes (valor, updated_at, clave) VALUES (?, ?, ?)')
            ->execute([$valor, date('Y-m-d H:i:s'), $clave]);
        gt_perm_ajustes($pdo, true);
    }
}

/* ------------------------------------------------------------------ */
/* Usuario actual                                                     */
/* ------------------------------------------------------------------ */

if (!function_exists('gt_perm_usuario')) {
    /** @return array{id:int,group_id:?int,raw:array} */
    function gt_perm_usuario(?PDO $pdo = null): array
    {
        $u = $GLOBALS['current_user'] ?? null;
        if (!is_array($u) && function_exists('auth_get_current_user')) {
            try {
                $u = auth_get_current_user($pdo ?? ($GLOBALS['pdo'] ?? null));
            } catch (Throwable $e) {
                $u = null;
            }
        }
        $u = is_array($u) ? $u : [];
        $id = (int) ($u['id'] ?? $GLOBALS['current_user_id'] ?? $_SESSION['user_id'] ?? 0);
        $g = $u['group_id'] ?? $GLOBALS['current_group_id'] ?? $_SESSION['group_id'] ?? null;
        return ['id' => $id, 'group_id' => $g !== null ? (int) $g : null, 'raw' => $u];
    }
}

if (!function_exists('gt_perm_es_admin')) {
    /**
     * ¿Administrador? Sin contrato público del core para saberlo, se combinan
     * señales: bandera/rol del usuario, grupo con nombre «admin…» y los grupos
     * marcados como «acceso total» en Permisos del taller.
     */
    function gt_perm_es_admin(PDO $pdo, ?array $usuario = null): bool
    {
        static $cache = [];
        $usuario ??= gt_perm_usuario($pdo);
        $clave = $usuario['id'] . ':' . (string) $usuario['group_id'];
        if (isset($cache[$clave])) {
            return $cache[$clave];
        }
        $raw = $usuario['raw'];
        if (!empty($raw['is_admin']) || !empty($raw['is_superadmin']) || in_array(strtolower((string) ($raw['role'] ?? $raw['rol'] ?? '')), ['admin', 'administrator', 'administrador', 'superadmin', 'owner'], true)) {
            return $cache[$clave] = true;
        }
        if ($usuario['group_id'] !== null && in_array((int) $usuario['group_id'], gt_perm_ajustes($pdo)['grupos_total'], true)) {
            return $cache[$clave] = true;
        }
        if ($usuario['id'] > 0) {
            try {
                $st = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
                $st->execute([$usuario['id']]);
                if ((int) $st->fetchColumn() === 1) {
                    return $cache[$clave] = true;
                }
            } catch (Throwable $e) {
            }
        }
        if ($usuario['group_id'] !== null) {
            foreach (['user_groups', 'groups', 'crm_groups', 'usuarios_grupos'] as $tabla) {
                try {
                    $st = $pdo->prepare('SELECT name FROM ' . $tabla . ' WHERE id = ?');
                    $st->execute([(int) $usuario['group_id']]);
                    $nombre = $st->fetchColumn();
                    if ($nombre !== false) {
                        return $cache[$clave] = (bool) preg_match('/admin|gerenc|direcci/i', (string) $nombre);
                    }
                } catch (Throwable $e) {
                    continue;
                }
            }
        }
        return $cache[$clave] = false;
    }
}

if (!function_exists('gt_perm_grupos')) {
    /** Grupos del CRM (id => nombre) para marcar «acceso total»; vacío si no se encuentran. */
    function gt_perm_grupos(PDO $pdo): array
    {
        foreach (['user_groups', 'groups', 'crm_groups', 'usuarios_grupos'] as $tabla) {
            try {
                $rows = $pdo->query('SELECT id, name FROM ' . $tabla . ' ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
                if ($rows) {
                    return array_map('strval', $rows);
                }
            } catch (Throwable $e) {
                continue;
            }
        }
        return [];
    }
}

/* ------------------------------------------------------------------ */
/* Consultas de permiso                                               */
/* ------------------------------------------------------------------ */

if (!function_exists('gt_perm_tiene')) {
    /**
     * ¿El grupo del usuario tiene este permiso en el core? (sin mirar el
     * interruptor de restricciones). Fuera del core (preview) siempre sí.
     */
    function gt_perm_tiene(PDO $pdo, string $clave, ?array $usuario = null): bool
    {
        // Permisos propios del taller retirados el 29-sep-2026 (ver_todas, ver_costes,
        // cambiar_precios, eliminar, reabrir, validar): ya no existen en el manifest,
        // así que no restringen nada. Los permisos los da el CRM por sección (ver/editar).
        if (array_key_exists($clave, gt_perm_capacidades())) {
            return true;
        }
        static $cache = [];
        $usuario ??= gt_perm_usuario($pdo);
        $k = $clave . '@' . (string) $usuario['group_id'] . ':' . $usuario['id'];
        if (isset($cache[$k])) {
            return $cache[$k];
        }
        if (!class_exists('\\App\\Modulos\\GestorModulos') && !isset($GLOBALS['gestor_modulos'])) {
            return $cache[$k] = true;
        }
        if (gt_perm_es_admin($pdo, $usuario)) {
            return $cache[$k] = true;
        }
        try {
            $gestor = $GLOBALS['gestor_modulos'] ?? null;
            if (!is_object($gestor) || !method_exists($gestor, 'tienePermiso')) {
                $raiz = realpath(__DIR__ . '/../../../') ?: null;
                $gestor = method_exists('\\App\\Modulos\\GestorModulos', 'compartido')
                    ? \App\Modulos\GestorModulos::compartido($pdo, $raiz)
                    : new \App\Modulos\GestorModulos($pdo, $raiz);
            }
            return $cache[$k] = (bool) $gestor->tienePermiso('gestion_taller', $clave, $usuario['group_id']);
        } catch (Throwable $e) {
            return $cache[$k] = true;
        }
    }
}

if (!function_exists('gt_perm_activas')) {
    function gt_perm_activas(PDO $pdo): bool
    {
        return gt_perm_ajustes($pdo)['restricciones'];
    }
}

if (!function_exists('gt_puede')) {
    /**
     * Capacidad fina del taller. Con las restricciones apagadas, siempre sí
     * (comportamiento de siempre). Encendidas, lo decide el permiso del grupo.
     */
    function gt_puede(PDO $pdo, string $clave, ?array $usuario = null): bool
    {
        if (!gt_perm_activas($pdo)) {
            return true;
        }
        return gt_perm_tiene($pdo, $clave, $usuario);
    }
}

if (!function_exists('gt_perm_puede_orden')) {
    /** ¿Puede ver/tocar esta orden? Sí si ve todas, o si la tiene asignada o tiene tareas en ella. */
    function gt_perm_puede_orden(PDO $pdo, int $orderId, ?array $usuario = null): bool
    {
        $usuario ??= gt_perm_usuario($pdo);
        if ($orderId <= 0 || gt_puede($pdo, 'gt_orden.ver_todas', $usuario)) {
            return true;
        }
        try {
            $st = $pdo->prepare('SELECT assigned_user_id FROM mod_gt_work_orders WHERE id = ?');
            $st->execute([$orderId]);
            $asignado = $st->fetchColumn();
            if ($asignado === false) {
                return true; // Orden inexistente: que responda la pantalla o la acción.
            }
            if ((int) $asignado === $usuario['id']) {
                return true;
            }
            $t = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_ot_tareas WHERE work_order_id = ? AND responsable_user_id = ?');
            $t->execute([$orderId, $usuario['id']]);
            return (int) $t->fetchColumn() > 0;
        } catch (Throwable $e) {
            return true;
        }
    }
}

if (!function_exists('gt_perm_filtro_asignadas')) {
    /**
     * Condición SQL para las listas: solo órdenes asignadas al usuario o con
     * tareas suyas. Vacía si ve todas. Placeholders con nombre propio para no
     * chocar con los de cada lista (y sin repetir ninguno, por MySQL).
     * @return array{0:string,1:array<string,int>}
     */
    function gt_perm_filtro_asignadas(PDO $pdo, string $alias = 'o', ?array $usuario = null): array
    {
        $usuario ??= gt_perm_usuario($pdo);
        if (gt_puede($pdo, 'gt_orden.ver_todas', $usuario)) {
            return ['', []];
        }
        $sql = $alias . '.assigned_user_id = :gtp_uid_a';
        $params = [':gtp_uid_a' => $usuario['id']];
        try {
            $pdo->query('SELECT 1 FROM mod_gt_ot_tareas LIMIT 1');
            $sql .= ' OR EXISTS (SELECT 1 FROM mod_gt_ot_tareas gtp_t WHERE gtp_t.work_order_id = ' . $alias . '.id AND gtp_t.responsable_user_id = :gtp_uid_b)';
            $params[':gtp_uid_b'] = $usuario['id'];
        } catch (Throwable $e) {
        }
        return ['(' . $sql . ')', $params];
    }
}

if (!function_exists('gt_perm_aviso_orden')) {
    /** HTML del aviso cuando un usuario abre una orden que no es suya. */
    function gt_perm_aviso_orden(): string
    {
        return '<div class="bg-amber-500/10 border border-amber-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-amber-700">Esta orden está asignada a otra persona. Tu grupo solo puede ver las órdenes que tiene asignadas.</p></div>';
    }
}

/* ------------------------------------------------------------------ */
/* Acciones (desde actions/_guard.php)                                */
/* ------------------------------------------------------------------ */

if (!function_exists('gt_perm_guard_accion')) {
    /**
     * Comprobación común de TODAS las acciones del taller, tras el permiso de
     * la acción que ya valida el guard: capacidad fina requerida, orden ajena
     * y precios/costes que el usuario no puede cambiar (se conservan los que
     * había). Solo actúa con las restricciones encendidas.
     * @return array{ok:bool,error?:string}
     */
    function gt_perm_guard_accion(PDO $pdo, string $accion): array
    {
        if (!gt_perm_activas($pdo) || $accion === '') {
            return ['ok' => true];
        }
        $usuario = gt_perm_usuario($pdo);
        $requiere = [
            'delete_order' => 'gt_orden.eliminar',
            'delete_finding' => 'gt_orden.eliminar',
            'ot_comunicacion_eliminar' => 'gt_orden.eliminar',
            'ot_documento_eliminar' => 'gt_orden.eliminar',
            'veh_eliminar' => 'gt_orden.eliminar',
            'veh_documento_eliminar' => 'gt_orden.eliminar',
            'save_estimate' => 'gt_orden.cambiar_precios',
            'ot_presupuesto_linea_guardar' => 'gt_orden.cambiar_precios',
            'ot_presupuesto_linea_eliminar' => 'gt_orden.cambiar_precios',
            'ot_presupuesto_iva' => 'gt_orden.cambiar_precios',
            'trab_guardar' => 'gt_orden.cambiar_precios',
            'presupuesto_enviar' => 'gt_orden.cambiar_precios',
            'cat_eliminar' => 'gt_orden.eliminar',
            'cmp_eliminar' => 'gt_orden.eliminar',
            'cmp_devolucion_eliminar' => 'gt_orden.eliminar',
            'cobro_eliminar' => 'gt_orden.eliminar',
        ];
        if (isset($requiere[$accion]) && !gt_perm_tiene($pdo, $requiere[$accion], $usuario)) {
            $txt = gt_perm_capacidades()[$requiere[$accion]][0] ?? $requiere[$accion];
            return ['ok' => false, 'error' => 'Tu grupo no tiene el permiso «' . $txt . '».'];
        }
        $orderId = (int) ($_POST['work_order_id'] ?? 0);
        if ($orderId > 0 && !gt_perm_puede_orden($pdo, $orderId, $usuario)) {
            return ['ok' => false, 'error' => 'Esta orden está asignada a otra persona: tu grupo solo puede trabajar en sus órdenes.'];
        }
        // Precios y costes de piezas: quien no puede cambiarlos conserva los que había.
        if (in_array($accion, ['save_part', 'update_part'], true)) {
            $precios = gt_perm_tiene($pdo, 'gt_orden.cambiar_precios', $usuario);
            $costes = gt_perm_tiene($pdo, 'gt_orden.ver_costes', $usuario);
            if (!$precios || !$costes) {
                $actual = ['unit_price' => 0, 'unit_cost' => 0, 'descuento_pct' => 0];
                if ($accion === 'update_part') {
                    try {
                        $st = $pdo->prepare('SELECT unit_price, unit_cost FROM mod_gt_parts_used WHERE id = ? AND work_order_id = ?');
                        $st->execute([(int) ($_POST['part_id'] ?? 0), $orderId]);
                        $actual = $st->fetch(PDO::FETCH_ASSOC) ?: $actual;
                    } catch (Throwable $e) {
                    }
                    try {
                        $sd = $pdo->prepare('SELECT descuento_pct FROM mod_gt_parts_used WHERE id = ? AND work_order_id = ?');
                        $sd->execute([(int) ($_POST['part_id'] ?? 0), $orderId]);
                        $actual['descuento_pct'] = (float) ($sd->fetchColumn() ?: 0);
                    } catch (Throwable $e) {
                    }
                }
                if (!$precios) {
                    $_POST['unit_price'] = (string) (float) $actual['unit_price'];
                    $_POST['descuento_pct'] = (string) (float) ($actual['descuento_pct'] ?? 0);
                }
                if (!$costes) {
                    $_POST['unit_cost'] = (string) (float) $actual['unit_cost'];
                }
            }
        }
        if (in_array($accion, ['save_labor', 'update_labor'], true) && !gt_perm_tiene($pdo, 'gt_orden.cambiar_precios', $usuario)) {
            if ($accion === 'save_labor') {
                $_POST['hourly_rate'] = '';   // tarifa del taller
                $_POST['descuento_pct'] = '0';
            } else {
                unset($_POST['hourly_rate'], $_POST['descuento_pct']);   // conserva las que había
            }
        }
        return ['ok' => true];
    }
}
