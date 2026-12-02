<?php
/**
 * App móvil del taller (1.8.0): etiqueta QR del vehículo, escaneo y flujo completo
 * desde el móvil, con registro de quién hace qué.
 *
 * - Cada orden tiene un código de etiqueta corto (GT-K7M4QX) que se imprime en QR
 *   y en texto. El QR lleva el enlace a la app (admin.php?view=gtm_movil&c=…),
 *   así que sirve la cámara normal del móvil o el escáner de la propia app.
 * - Todo lo que se hace desde el móvil usa la MISMA lógica que la ficha de la
 *   orden (gtot_accion, reglas de fase, almacén…): no hay un segundo camino.
 * - Cada función tiene su permiso (gtm_movil.<capacidad>) en la matriz del core;
 *   como el resto de capacidades finas del taller, solo se aplican cuando el
 *   administrador enciende «Aplicar restricciones por rol».
 * - Actividad de la orden = línea de tiempo del taller (mod_gt_work_order_events,
 *   con su usuario) + mod_gt_movimientos para lo que no deja evento (escaneos,
 *   tiempos, tareas, fotos, diagnosis, control final, etiqueta).
 */

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/orden_flujo.php';
require_once __DIR__ . '/orden_flujo_acciones.php';
require_once __DIR__ . '/almacen.php';
require_once __DIR__ . '/catalogo.php';
require_once __DIR__ . '/tipos_taller.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/permisos.php';

if (!function_exists('gtm_ensure_schema')) {
    function gtm_ensure_schema(PDO $pdo): void
    {
        static $hecho = false;
        if ($hecho) {
            return;
        }
        $hecho = true;
        gt_workshop_ensure_operational_schema($pdo);
        gtot_ensure_schema($pdo);
        $lite = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
        $sql = (string) @file_get_contents(__DIR__ . '/../db/' . ($lite ? 'install.sqlite.sql' : 'install.mysql.sql'));
        $ini = strpos($sql, '-- ===== gtm:inicio');
        $fin = strpos($sql, '-- ===== gtm:fin');
        if ($ini !== false && $fin !== false) {
            foreach (preg_split('/;\s*\R/', substr($sql, $ini, $fin - $ini)) ?: [] as $st) {
                $st = trim((string) preg_replace('/^\s*--.*$/m', '', $st));
                if ($st === '') {
                    continue;
                }
                try {
                    $pdo->exec($st);
                } catch (Throwable $e) {
                    error_log('[gestion_taller] gtm_ensure_schema: ' . $e->getMessage());
                }
            }
        }
        // Quién hizo cada línea de mano de obra (la imputa el tiempo del móvil).
        gt_ensure_column($pdo, 'mod_gt_labor_entries', 'user_id', 'user_id INTEGER NULL', 'user_id INT UNSIGNED NULL');
    }
}

/* ------------------------------------------------------------------ */
/* Permisos por función                                               */
/* ------------------------------------------------------------------ */

if (!function_exists('gtm_capacidades')) {
    /** capacidad => [etiqueta, explicación]. Clave del core: gtm_movil.<capacidad>. */
    function gtm_capacidades(): array
    {
        return [
            'escanear' => ['Escanear y buscar vehículos', 'Abrir una orden escaneando su etiqueta o tecleando el código, el nº de orden o la matrícula.'],
            'avance' => ['Ver el avance y la actividad', 'Fases, requisitos pendientes y el registro de quién ha hecho qué en la orden.'],
            'fase' => ['Cambiar de fase', 'Avanzar o devolver la orden de fase con las mismas reglas que el flujo del escritorio.'],
            'pausar' => ['Pausar y reanudar', 'Parar la orden con causa (pieza, cliente, externo…) y reanudarla.'],
            'asignarse' => ['Tomar la orden', 'Asignarse como responsable de la orden.'],
            'tiempo' => ['Fichar tiempo de trabajo', 'Empezar y terminar trabajos; el tiempo pasa a mano de obra con la tarifa del taller.'],
            'tareas' => ['Tareas', 'Crear tareas y marcarlas en curso o hechas.'],
            'notas' => ['Notas', 'Notas internas del taller o visibles para el cliente en el seguimiento.'],
            'cliente' => ['Lo que dice el cliente', 'Registrar lo que ha contado o acordado el cliente (presencial, llamada, WhatsApp…).'],
            'diagnosis' => ['Diagnosis y causa', 'Códigos, pruebas, mediciones, hipótesis y causa de la avería.'],
            'fotos' => ['Fotos y documentos', 'Subir fotos, vídeos o documentos a la orden.'],
            'piezas_anadir' => ['Añadir piezas del almacén', 'Añadir piezas o consumibles del almacén a la orden (se descuentan al montarlas).'],
            'piezas_pedir' => ['Pedir piezas', 'Solicitar piezas que no hay: quedan pendientes en Pedidos y Compras.'],
            'piezas_montar' => ['Montar o devolver piezas', 'Marcar piezas como montadas (descuenta almacén), reservadas o devueltas.'],
            'checklist' => ['Control final', 'Marcar los puntos del control de calidad antes de la entrega.'],
            'etiqueta' => ['Imprimir la etiqueta', 'Imprimir o reimprimir la etiqueta QR del vehículo.'],
        ];
    }
}

if (!function_exists('gtm_puede')) {
    function gtm_puede(PDO $pdo, string $cap, ?array $usuario = null): bool
    {
        return gt_puede($pdo, 'gtm_movil.' . $cap, $usuario);
    }
}

if (!function_exists('gtm_sin_permiso')) {
    function gtm_sin_permiso(string $cap): array
    {
        $txt = gtm_capacidades()[$cap][0] ?? $cap;
        return ['ok' => false, 'error' => 'Tu grupo no tiene el permiso «' . $txt . '» de la app móvil.'];
    }
}

if (!function_exists('gtm_fase_es_final')) {
    /** ¿La fase cierra la orden (entrega)? La entrega se hace en la ficha › Cierre, no en la app. */
    function gtm_fase_es_final(PDO $pdo, string $fase): bool
    {
        return !empty(gtot_fases($pdo)[$fase]['final']);
    }
}

if (!function_exists('gtm_msg_entrega')) {
    function gtm_msg_entrega(): string
    {
        return 'La entrega se hace en la ficha completa › Cierre (firmas y datos de entrega), no desde la app.';
    }
}

if (!function_exists('gtm_fase_sugerida')) {
    /**
     * Siguiente fase con trabajo real para el botón grande de la app: se saltan
     * las fases que no cambian el estado del taller respecto a la actual (p. ej.
     * Recibido → Pendiente) y nunca se sugiere la fase final (la entrega se hace
     * en la ficha). '' si no hay ninguna.
     */
    function gtm_fase_sugerida(PDO $pdo, string $faseActual): string
    {
        $fases = gtot_fases($pdo);
        $slugs = array_keys($fases);
        $idx = gtot_fase_indice($pdo, $faseActual);
        $estado = (string) ($fases[$faseActual]['status'] ?? '');
        for ($i = $idx + 1; $i < count($slugs); $i++) {
            $f = $fases[$slugs[$i]];
            if (!empty($f['final'])) {
                return '';
            }
            if ((string) $f['status'] !== $estado) {
                return (string) $slugs[$i];
            }
        }
        return '';
    }
}

if (!function_exists('gtm_seccion_de_fase')) {
    /** Sección de la app que se abre de serie según la fase actual ('' si ninguna). */
    function gtm_seccion_de_fase(PDO $pdo, string $fase): string
    {
        $estado = (string) (gtot_fases($pdo)[$fase]['status'] ?? '');
        return ['diagnostico' => 'diagnosis', 'reparando' => 'tareas', 'control_calidad' => 'checklist'][$estado] ?? '';
    }
}

if (!function_exists('gtm_area_de_fase')) {
    /** Apartado de documentos que corresponde a la fase actual (o «general»). */
    function gtm_area_de_fase(PDO $pdo, string $fase): string
    {
        $areas = gtot_documento_areas();
        if (isset($areas[$fase])) {
            return $fase;
        }
        $estado = (string) (gtot_fases($pdo)[$fase]['status'] ?? '');
        $porEstado = ['diagnostico' => 'diagnosis', 'esperando_aprobacion' => 'autorizacion', 'control_calidad' => 'control', 'listo_entrega' => 'cierre'][$estado] ?? '';
        return $porEstado !== '' && isset($areas[$porEstado]) ? $porEstado : 'general';
    }
}

/* ------------------------------------------------------------------ */
/* Código de etiqueta                                                 */
/* ------------------------------------------------------------------ */

if (!function_exists('gtm_codigo_nuevo')) {
    /** GT + 6 caracteres sin confusiones (sin 0/O, 1/I, 2/Z, 5/S, 8/B). */
    function gtm_codigo_nuevo(): string
    {
        $abc = 'ACDEFGHJKLMNPQRTUVWXY34679';
        $c = 'GT';
        for ($i = 0; $i < 6; $i++) {
            $c .= $abc[random_int(0, strlen($abc) - 1)];
        }
        return $c;
    }
}

if (!function_exists('gtm_codigo_mostrar')) {
    function gtm_codigo_mostrar(string $codigo): string
    {
        return strlen($codigo) > 2 ? substr($codigo, 0, 2) . '-' . substr($codigo, 2) : $codigo;
    }
}

if (!function_exists('gtm_codigo_orden')) {
    /** Código de la etiqueta de la orden (lo crea la primera vez). */
    function gtm_codigo_orden(PDO $pdo, int $orderId): string
    {
        gtm_ensure_schema($pdo);
        $st = $pdo->prepare('SELECT codigo FROM mod_gt_etiquetas WHERE work_order_id = ?');
        $st->execute([$orderId]);
        $c = (string) ($st->fetchColumn() ?: '');
        if ($c !== '') {
            return $c;
        }
        for ($i = 0; $i < 8; $i++) {
            $c = gtm_codigo_nuevo();
            try {
                $pdo->prepare('INSERT INTO mod_gt_etiquetas (work_order_id, codigo, impresiones, created_at) VALUES (?, ?, 0, ?)')->execute([$orderId, $c, gtot_now()]);
                return $c;
            } catch (Throwable $e) {
                // Colisión de código o de orden (otra petición la creó a la vez): reintenta / relee.
                $st->execute([$orderId]);
                $otro = (string) ($st->fetchColumn() ?: '');
                if ($otro !== '') {
                    return $otro;
                }
            }
        }
        throw new RuntimeException('No se pudo generar el código de la etiqueta.');
    }
}

if (!function_exists('gtm_buscar')) {
    /**
     * Orden a partir de lo escaneado o tecleado: enlace del QR, código de etiqueta
     * (con o sin guion), nº de orden (OT-2026-0001 o #123) o matrícula / bastidor
     * de un vehículo con orden abierta. Devuelve el id o 0.
     */
    function gtm_buscar(PDO $pdo, string $entrada): int
    {
        gtm_ensure_schema($pdo);
        $entrada = trim($entrada);
        if ($entrada === '') {
            return 0;
        }
        if (preg_match('/[?&]c=([A-Za-z0-9-]+)/', $entrada, $mm)) {
            $entrada = $mm[1];
        } elseif (preg_match('/[?&]id=(\d+)/', $entrada, $mm) && str_contains($entrada, 'view=gtm_movil')) {
            return (int) $mm[1];
        }
        $limpio = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $entrada));
        if ($limpio === '') {
            return 0;
        }
        $st = $pdo->prepare('SELECT work_order_id FROM mod_gt_etiquetas WHERE codigo = ?');
        $st->execute([$limpio]);
        $id = (int) ($st->fetchColumn() ?: 0);
        if ($id > 0) {
            return $id;
        }
        try {
            $st = $pdo->prepare('SELECT work_order_id FROM mod_gt_num_ordenes WHERE UPPER(REPLACE(numero, \'-\', \'\')) = ?');
            $st->execute([$limpio]);
            $id = (int) ($st->fetchColumn() ?: 0);
            if ($id > 0) {
                return $id;
            }
        } catch (Throwable $e) {
        }
        if (preg_match('/^#?(\d{1,9})$/', trim($entrada), $mm)) {
            $st = $pdo->prepare('SELECT id FROM mod_gt_work_orders WHERE id = ?');
            $st->execute([(int) $mm[1]]);
            $id = (int) ($st->fetchColumn() ?: 0);
            if ($id > 0) {
                return $id;
            }
        }
        $st = $pdo->prepare("SELECT o.id FROM mod_gt_work_orders o INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
                             WHERE (UPPER(REPLACE(REPLACE(v.plate, '-', ''), ' ', '')) = :pl OR UPPER(COALESCE(v.vin, '')) = :vin)
                             ORDER BY CASE WHEN o.status = 'entregado' THEN 1 ELSE 0 END, o.id DESC LIMIT 1");
        $st->execute([':pl' => $limpio, ':vin' => $limpio]);
        return (int) ($st->fetchColumn() ?: 0);
    }
}

if (!function_exists('gtm_url_base')) {
    /** Dirección del CRM para el enlace del QR: la de Config Taller o la de esta petición. */
    function gtm_url_base(PDO $pdo): string
    {
        $conf = trim((string) (gtm_etiqueta_ajustes($pdo)['url_base'] ?? ''));
        if ($conf !== '') {
            // El QR debe llevar un enlace absoluto: sin esquema la cámara del móvil lo trata como texto.
            // Se toleran «crm.taller.es/crm» y direcciones pegadas con admin.php o con parámetros.
            if (!preg_match('#^https?://#i', $conf)) {
                $conf = 'https://' . ltrim($conf, '/');
            }
            $conf = (string) preg_replace('#[?\#].*$#', '', $conf);
            $conf = (string) preg_replace('#/(admin|router|index)\.php$#i', '', rtrim($conf, '/'));
            return rtrim($conf, '/') . '/';
        }
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $host = (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost');
        $host = trim(explode(',', $host)[0]);
        $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/admin.php')));
        $dir = $dir === '/' || $dir === '.' ? '' : rtrim($dir, '/');
        return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
    }
}

if (!function_exists('gtm_url_movil')) {
    function gtm_url_movil(PDO $pdo, string $codigo): string
    {
        return gtm_url_base($pdo) . 'admin.php?view=gtm_movil&c=' . rawurlencode($codigo);
    }
}

/* ------------------------------------------------------------------ */
/* Registro de actividad                                              */
/* ------------------------------------------------------------------ */

if (!function_exists('gtm_registrar')) {
    function gtm_registrar(PDO $pdo, int $orderId, ?int $uid, string $accion, string $titulo, string $detalle = '', string $canal = 'movil'): void
    {
        try {
            gtm_ensure_schema($pdo);
            $f = $pdo->prepare('SELECT fase FROM mod_gt_ot_ordenes WHERE work_order_id = ?');
            $f->execute([$orderId]);
            $pdo->prepare('INSERT INTO mod_gt_movimientos (work_order_id, user_id, accion, titulo, detalle, canal, fase, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$orderId, $uid ?: null, mb_substr($accion, 0, 40), mb_substr($titulo, 0, 180), $detalle !== '' ? mb_substr($detalle, 0, 4000) : null, mb_substr($canal, 0, 20), ($f->fetchColumn() ?: null), gtot_now()]);
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtm_registrar: ' . $e->getMessage());
        }
    }
}

if (!function_exists('gtm_actividad')) {
    /**
     * Quién hizo qué en la orden, lo más reciente primero: eventos del taller
     * (escritorio, portal, app) + movimientos propios de la app.
     * @return list<array{at:string,user_id:int,usuario:string,titulo:string,detalle:string,canal:string,tipo:string}>
     */
    function gtm_actividad(PDO $pdo, int $orderId, int $limite = 300): array
    {
        gtm_ensure_schema($pdo);
        $out = [];
        $canales = ['movil' => 'App móvil', 'escaneo' => 'Escaneo', 'escritorio' => 'Escritorio'];
        try {
            $st = $pdo->prepare('SELECT e.event_type, e.title, e.description, e.event_at, e.created_at, e.created_by_user_id, e.is_public, u.name AS usuario
                                 FROM mod_gt_work_order_events e LEFT JOIN users u ON u.id = e.created_by_user_id
                                 WHERE e.work_order_id = ? ORDER BY e.id DESC LIMIT ' . max(1, $limite));
            $st->execute([$orderId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[] = [
                    'at' => (string) ($r['event_at'] ?: $r['created_at']),
                    'user_id' => (int) ($r['created_by_user_id'] ?? 0),
                    'usuario' => (string) ($r['usuario'] ?? ''),
                    'titulo' => (string) $r['title'],
                    'detalle' => (string) ($r['description'] ?? ''),
                    'canal' => (int) ($r['is_public'] ?? 0) === 1 ? 'Visible al cliente' : 'Taller',
                    'tipo' => (string) $r['event_type'],
                ];
            }
        } catch (Throwable $e) {
        }
        try {
            $st = $pdo->prepare('SELECT m.*, u.name AS usuario FROM mod_gt_movimientos m LEFT JOIN users u ON u.id = m.user_id WHERE m.work_order_id = ? ORDER BY m.id DESC LIMIT ' . max(1, $limite));
            $st->execute([$orderId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[] = [
                    'at' => (string) $r['created_at'],
                    'user_id' => (int) ($r['user_id'] ?? 0),
                    'usuario' => (string) ($r['usuario'] ?? ''),
                    'titulo' => (string) $r['titulo'],
                    'detalle' => (string) ($r['detalle'] ?? ''),
                    'canal' => $canales[(string) $r['canal']] ?? (string) $r['canal'],
                    'tipo' => (string) $r['accion'],
                ];
            }
        } catch (Throwable $e) {
        }
        usort($out, static fn ($a, $b) => strcmp($b['at'], $a['at']));
        return array_slice($out, 0, $limite);
    }
}

if (!function_exists('gtm_resumen_personas')) {
    /** Por persona: nº de acciones, minutos fichados y última actuación. */
    function gtm_resumen_personas(PDO $pdo, int $orderId, array $actividad): array
    {
        $p = [];
        foreach ($actividad as $a) {
            $k = $a['user_id'];
            $p[$k] ??= ['usuario' => $a['usuario'] !== '' ? $a['usuario'] : ($k > 0 ? 'Usuario #' . $k : 'Sistema / cliente'), 'acciones' => 0, 'minutos' => 0, 'ultima' => $a['at']];
            $p[$k]['acciones']++;
        }
        foreach (gtm_tiempos_orden($pdo, $orderId) as $t) {
            $k = (int) $t['user_id'];
            $p[$k] ??= ['usuario' => (string) ($t['usuario'] ?? ('Usuario #' . $k)), 'acciones' => 0, 'minutos' => 0, 'ultima' => (string) $t['inicio']];
            $p[$k]['minutos'] += (int) ($t['minutos'] ?? 0);
        }
        uasort($p, static fn ($a, $b) => strcmp($b['ultima'], $a['ultima']));
        return $p;
    }
}

/* ------------------------------------------------------------------ */
/* Tiempos de trabajo                                                 */
/* ------------------------------------------------------------------ */

if (!function_exists('gtm_tiempo_abierto')) {
    function gtm_tiempo_abierto(PDO $pdo, int $uid): ?array
    {
        gtm_ensure_schema($pdo);
        $st = $pdo->prepare('SELECT t.*, o.public_code FROM mod_gt_tiempos t LEFT JOIN mod_gt_work_orders o ON o.id = t.work_order_id WHERE t.user_id = ? AND t.fin IS NULL ORDER BY t.id DESC LIMIT 1');
        $st->execute([$uid]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($r) ? $r : null;
    }
}

if (!function_exists('gtm_tiempos_orden')) {
    function gtm_tiempos_orden(PDO $pdo, int $orderId): array
    {
        gtm_ensure_schema($pdo);
        $st = $pdo->prepare('SELECT t.*, u.name AS usuario, ta.operacion FROM mod_gt_tiempos t LEFT JOIN users u ON u.id = t.user_id LEFT JOIN mod_gt_ot_tareas ta ON ta.id = t.tarea_id WHERE t.work_order_id = ? ORDER BY t.id DESC');
        $st->execute([$orderId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtm_minutos_entre')) {
    function gtm_minutos_entre(string $ini, string $fin): int
    {
        return max(1, (int) round((strtotime($fin) - strtotime($ini)) / 60));
    }
}

if (!function_exists('gtm_tiempo_cerrar')) {
    /**
     * Cierra un tiempo abierto. Con $imputar crea la línea de mano de obra (tarifa
     * del tipo de orden) y suma los minutos a la tarea. Sin transacción propia.
     */
    function gtm_tiempo_cerrar(PDO $pdo, array $t, bool $imputar, ?int $uid): array
    {
        $fin = gtot_now();
        $min = gtm_minutos_entre((string) $t['inicio'], $fin);
        $orderId = (int) $t['work_order_id'];
        $laborId = null;
        $concepto = trim((string) ($t['concepto'] ?? ''));
        $tareaId = (int) ($t['tarea_id'] ?? 0);
        if ($tareaId > 0) {
            $ta = $pdo->prepare('SELECT operacion FROM mod_gt_ot_tareas WHERE id = ? AND work_order_id = ?');
            $ta->execute([$tareaId, $orderId]);
            $op = (string) ($ta->fetchColumn() ?: '');
            if ($op !== '') {
                $concepto = $concepto !== '' ? $concepto : $op;
                $pdo->prepare('UPDATE mod_gt_ot_tareas SET minutos_reales = COALESCE(minutos_reales, 0) + ?, updated_at = ? WHERE id = ?')->execute([$min, $fin, $tareaId]);
            }
        }
        if ($concepto === '') {
            $concepto = 'Trabajo en taller';
        }
        $st = $pdo->prepare('SELECT status, order_type FROM mod_gt_work_orders WHERE id = ?');
        $st->execute([$orderId]);
        $o = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        if ($imputar && (string) ($o['status'] ?? '') !== 'entregado') {
            $pdo->prepare('INSERT INTO mod_gt_labor_entries (work_order_id, concept, minutes, hourly_rate, is_public, user_id, created_at) VALUES (?, ?, ?, ?, 1, ?, ?)')
                ->execute([$orderId, mb_substr($concepto, 0, 180), $min, gt_tarifa_hora($pdo, (string) ($o['order_type'] ?? '')), (int) $t['user_id'] ?: null, $fin]);
            $laborId = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('UPDATE mod_gt_tiempos SET fin = ?, minutos = ?, labor_entry_id = ? WHERE id = ? AND fin IS NULL')->execute([$fin, $min, $laborId, (int) $t['id']]);
        gtm_registrar($pdo, $orderId, $uid, 'tiempo_fin', 'Terminó: ' . $concepto, $min . ' min' . ($laborId ? ' · imputados a mano de obra' : ''));
        return ['minutos' => $min, 'labor_id' => $laborId, 'concepto' => $concepto];
    }
}

/* ------------------------------------------------------------------ */
/* Piezas desde el móvil                                              */
/* ------------------------------------------------------------------ */

if (!function_exists('gtm_pieza_insertar')) {
    /**
     * Pieza del almacén (stock, o ya montada) o pedida (to_order). Precio: SIEMPRE
     * el PVP del catálogo, o 0 si es una pieza escrita a mano (la valora la oficina
     * en el presupuesto). La app no acepta precios tecleados.
     */
    function gtm_pieza_insertar(PDO $pdo, int $orderId, array $post, ?int $uid, string $supply): array
    {
        $catId = (int) ($post['cat_pieza_id'] ?? 0);
        $nombre = trim((string) ($post['part_name'] ?? ''));
        $qty = (float) str_replace(',', '.', (string) ($post['quantity'] ?? '1'));
        $nota = mb_substr(trim((string) ($post['supply_notes'] ?? '')), 0, 1000);
        if ($qty <= 0 || ($catId <= 0 && $nombre === '')) {
            return ['ok' => false, 'error' => 'Indica la pieza (del catálogo o escrita) y la cantidad.'];
        }
        $coste = 0.0;
        $pvp = 0.0;
        $prov = null;
        $provNombre = null;
        $ref = null;
        if ($catId > 0) {
            $cat = gtcat_pieza($pdo, $catId);
            if ($cat === null) {
                return ['ok' => false, 'error' => 'La pieza del catálogo ya no existe.'];
            }
            $nombre = $nombre !== '' ? $nombre : (string) $cat['nombre'];
            $coste = gtcat_coste_referencia($pdo, $cat);
            $pvp = (float) $cat['pvp'];
            $ref = trim((string) ($cat['ref_proveedor'] ?? '')) ?: null;
            if ((int) ($cat['proveedor_id'] ?? 0) > 0) {
                $prov = (int) $cat['proveedor_id'];
                try {
                    $s = $pdo->prepare('SELECT name FROM mod_gt_suppliers WHERE id = ?');
                    $s->execute([$prov]);
                    $provNombre = (string) ($s->fetchColumn() ?: '') ?: null;
                } catch (Throwable $e) {
                }
                if ($provNombre === null) {
                    $prov = null;
                }
            }
        }
        $ahora = gtot_now();
        gtalm_prepare($pdo);
        gtcie_ensure_schema($pdo);
        try {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO mod_gt_parts_used (work_order_id, part_name, descuento_pct, cat_pieza_id, quantity, unit_cost, unit_price, supplier_id, supplier_name, supplier_reference, supply_status, installed_at, supply_notes, is_public) VALUES (?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)')
                ->execute([$orderId, mb_substr($nombre, 0, 180), $catId > 0 ? $catId : null, $qty, $coste, $pvp, $prov, $provNombre, $ref, $supply, $supply === 'installed' ? $ahora : null, $nota !== '' ? $nota : null]);
            $partId = (int) $pdo->lastInsertId();
            gtalm_sync_part($pdo, $partId, (int) $uid);
            $txt = match ($supply) {
                'to_order' => 'Pieza solicitada',
                'installed' => 'Pieza del almacén montada',
                default => 'Pieza del almacén añadida',
            };
            gtot_evento_taller($pdo, $orderId, 'parts', $txt . ': ' . $nombre, gtinv_cant($qty) . ' ud.' . ($nota !== '' ? ' · ' . $nota : ''), false, $uid);
            $pdo->commit();
        } catch (GtStockException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        $extra = gtot_presupuesto_sincronizar($pdo, $orderId);
        return ['ok' => true, 'message' => $txt . ': ' . $nombre . '.' . ($supply === 'to_order' ? ' Queda pendiente en Pedidos.' : '') . $extra];
    }
}

/* ------------------------------------------------------------------ */
/* Acciones de la app                                                 */
/* ------------------------------------------------------------------ */

if (!function_exists('gtm_accion')) {
    /** @return array{ok:bool,error?:string,message?:string} */
    function gtm_accion(string $op, PDO $pdo, array $post, array $files, ?int $uid): array
    {
        gtm_ensure_schema($pdo);
        require_once __DIR__ . '/cierre.php';
        $mapa = [
            'fase' => 'fase', 'pausar' => 'pausar', 'reanudar' => 'pausar', 'asignarme' => 'asignarse',
            'tiempo_iniciar' => 'tiempo', 'tiempo_parar' => 'tiempo', 'tarea_nueva' => 'tareas', 'tarea_estado' => 'tareas',
            'nota' => 'notas', 'cliente' => 'cliente', 'diagnosis' => 'diagnosis', 'foto' => 'fotos',
            'pieza_anadir' => 'piezas_anadir', 'pieza_pedir' => 'piezas_pedir', 'pieza_estado' => 'piezas_montar',
            'checklist' => 'checklist',
        ];
        if (!isset($mapa[$op])) {
            return ['ok' => false, 'error' => 'Operación no reconocida.'];
        }
        if (!gtm_puede($pdo, $mapa[$op])) {
            return gtm_sin_permiso($mapa[$op]);
        }
        $orderId = (int) ($post['work_order_id'] ?? 0);
        $datos = $orderId > 0 ? gtot_cargar($pdo, $orderId) : null;
        if ($datos === null) {
            return ['ok' => false, 'error' => 'No se encontró la orden.'];
        }
        if (!gt_perm_puede_orden($pdo, $orderId)) {
            return ['ok' => false, 'error' => 'Esta orden está asignada a otra persona: tu grupo solo puede trabajar en sus órdenes.'];
        }
        $orden = $datos['orden'];
        $flujo = $datos['flujo'];
        $cerrada = (string) $orden['status'] === 'entregado';
        if ($cerrada && !in_array($op, ['nota', 'cliente', 'foto', 'tiempo_parar'], true)) {
            return ['ok' => false, 'error' => 'La orden está entregada y cerrada: desde el móvil solo se admiten notas, comunicaciones y fotos.'];
        }
        $txt = static fn (string $k, int $max = 4000): string => mb_substr(trim((string) ($post[$k] ?? '')), 0, $max);
        $ahora = gtot_now();
        // Todo lo que pueda crear tablas o columnas, ANTES de abrir transacciones (MySQL confirma con DDL).
        $ajustesApp = gtm_etiqueta_ajustes($pdo);
        gt_tarifa_hora($pdo, (string) ($orden['order_type'] ?? ''));

        try {
            switch ($op) {
                case 'fase':
                    // La fase final (entrega) se cierra en la ficha › Cierre con firmas y datos de entrega.
                    if (gtm_fase_es_final($pdo, $txt('fase', 60))) {
                        return ['ok' => false, 'error' => gtm_msg_entrega()];
                    }
                    return gtot_accion('cambiar_fase', $pdo, $post, [], $uid);

                case 'pausar':
                    return gtot_accion('pausar', $pdo, $post, [], $uid);

                case 'reanudar':
                    return gtot_accion('reanudar', $pdo, $post, [], $uid);

                case 'asignarme':
                    if ((int) ($orden['assigned_user_id'] ?? 0) === (int) $uid) {
                        return ['ok' => true, 'message' => 'Ya eras el responsable de esta orden.'];
                    }
                    $pdo->prepare('UPDATE mod_gt_work_orders SET assigned_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$uid, $orderId]);
                    gtot_evento_taller($pdo, $orderId, 'planning', 'Responsable actualizado', 'Tomada desde la app móvil' . ((string) ($orden['assigned_user_name'] ?? '') !== '' ? ' (antes: ' . $orden['assigned_user_name'] . ')' : ''), false, $uid);
                    return ['ok' => true, 'message' => 'Ahora eres el responsable de la orden.'];

                case 'tiempo_iniciar':
                    if (in_array((string) ($orden['status'] ?? ''), ['listo_entrega', 'entregado'], true)) {
                        return ['ok' => false, 'error' => 'La orden ya está lista para entregar: el trabajo de taller terminó y no se ficha tiempo.'];
                    }
                    $tareaId = (int) ($post['tarea_id'] ?? 0);
                    if ($tareaId > 0) {
                        $ta = $pdo->prepare('SELECT id FROM mod_gt_ot_tareas WHERE id = ? AND work_order_id = ?');
                        $ta->execute([$tareaId, $orderId]);
                        if (!$ta->fetchColumn()) {
                            return ['ok' => false, 'error' => 'La tarea no pertenece a esta orden.'];
                        }
                    }
                    $pdo->beginTransaction();
                    $abierto = gtm_tiempo_abierto($pdo, (int) $uid);
                    $aviso = '';
                    if ($abierto !== null) {
                        $c = gtm_tiempo_cerrar($pdo, $abierto, !empty($ajustesApp['imputar_tiempo']), $uid);
                        $aviso = ' Se cerró tu trabajo anterior (' . $c['minutos'] . ' min' . ((int) $abierto['work_order_id'] !== $orderId ? ', en otra orden' : '') . ').';
                    }
                    $pdo->prepare('INSERT INTO mod_gt_tiempos (work_order_id, user_id, tarea_id, concepto, inicio, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$orderId, (int) $uid, $tareaId > 0 ? $tareaId : null, $txt('concepto', 180) ?: null, $ahora, $ahora]);
                    if ($tareaId > 0) {
                        $pdo->prepare("UPDATE mod_gt_ot_tareas SET estado = 'en_curso', responsable_user_id = COALESCE(responsable_user_id, ?), updated_at = ? WHERE id = ? AND estado IN ('pendiente')")->execute([$uid, $ahora, $tareaId]);
                    }
                    $pdo->commit();
                    gtm_registrar($pdo, $orderId, $uid, 'tiempo_inicio', 'Empezó a trabajar', $txt('concepto', 180));
                    return ['ok' => true, 'message' => 'Trabajo en marcha.' . $aviso];

                case 'tiempo_parar':
                    $abierto = gtm_tiempo_abierto($pdo, (int) $uid);
                    if ($abierto === null) {
                        return ['ok' => false, 'error' => 'No tienes ningún trabajo en marcha.'];
                    }
                    $pdo->beginTransaction();
                    // Con «Pasar a mano de obra» encendido en Config Taller lo decide la configuración;
                    // apagado, decide quien termina el trabajo (casilla de la app).
                    $c = gtm_tiempo_cerrar($pdo, $abierto, !empty($ajustesApp['imputar_tiempo']) || !empty($post['imputar']), $uid);
                    if (!empty($post['tarea_hecha']) && (int) ($abierto['tarea_id'] ?? 0) > 0) {
                        $pdo->prepare("UPDATE mod_gt_ot_tareas SET estado = 'hecha', completed_at = ?, updated_at = ? WHERE id = ?")->execute([$ahora, $ahora, (int) $abierto['tarea_id']]);
                    }
                    $pdo->commit();
                    return ['ok' => true, 'message' => 'Trabajo terminado: ' . $c['minutos'] . ' min' . ($c['labor_id'] ? ', imputados a mano de obra.' : '.')];

                case 'tarea_nueva':
                    $post['responsable_user_id'] = !empty($post['para_mi']) ? (string) $uid : (string) ($post['responsable_user_id'] ?? '');
                    $post['estado'] = 'pendiente';
                    $r = gtot_accion('tarea_guardar', $pdo, $post, [], $uid);
                    if ($r['ok']) {
                        gtm_registrar($pdo, $orderId, $uid, 'tarea', 'Tarea creada', $txt('operacion', 180));
                    }
                    return $r;

                case 'tarea_estado':
                    $r = gtot_accion('tarea_estado', $pdo, $post, [], $uid);
                    if ($r['ok']) {
                        $ta = $pdo->prepare('SELECT operacion FROM mod_gt_ot_tareas WHERE id = ?');
                        $ta->execute([(int) ($post['tarea_id'] ?? 0)]);
                        gtm_registrar($pdo, $orderId, $uid, 'tarea', 'Tarea ' . mb_strtolower(gtot_tarea_estados()[$txt('estado', 20)] ?? '', 'UTF-8'), (string) ($ta->fetchColumn() ?: ''));
                    }
                    return $r;

                case 'nota':
                    $nota = $txt('nota');
                    if ($nota === '') {
                        return ['ok' => false, 'error' => 'Escribe la nota.'];
                    }
                    $publica = !empty($post['publica']);
                    gtot_evento_taller($pdo, $orderId, 'note', $publica ? 'Nota para el cliente' : 'Nota del taller', $nota, $publica, $uid);
                    return ['ok' => true, 'message' => $publica ? 'Nota guardada: el cliente la verá en el seguimiento.' : 'Nota interna guardada.'];

                case 'cliente':
                    $post['direccion'] = 'entrante';
                    $post['canal'] = isset(gtot_canales()[(string) ($post['canal'] ?? '')]) ? (string) $post['canal'] : 'presencial';
                    return gtot_accion('comunicacion_guardar', $pdo, $post, [], $uid);

                case 'diagnosis':
                    $campos = ['diag_codigos', 'diag_parametros', 'diag_pruebas', 'diag_mediciones', 'diag_hipotesis', 'diag_causa'];
                    $cambios = [];
                    $d = [];
                    foreach ($campos as $c) {
                        // Solo lo que se envía desde el móvil; lo demás se conserva.
                        $d[$c] = array_key_exists($c, $post) ? (string) $post[$c] : (string) ($flujo[$c] ?? '');
                        if (array_key_exists($c, $post) && trim((string) $post[$c]) !== trim((string) ($flujo[$c] ?? ''))) {
                            $cambios[] = $c;
                        }
                    }
                    $d['work_order_id'] = $orderId;
                    $r = gtot_accion('diagnosis_guardar', $pdo, $d, [], $uid);
                    if ($r['ok'] && $cambios !== []) {
                        $nombres = ['diag_codigos' => 'códigos', 'diag_parametros' => 'parámetros', 'diag_pruebas' => 'pruebas', 'diag_mediciones' => 'mediciones', 'diag_hipotesis' => 'hipótesis', 'diag_causa' => 'causa'];
                        gtm_registrar($pdo, $orderId, $uid, 'diagnosis', 'Diagnosis actualizada', implode(', ', array_map(static fn ($c) => $nombres[$c], $cambios)) . ($d['diag_causa'] !== '' ? ' · Causa: ' . mb_substr($d['diag_causa'], 0, 300) : ''));
                    }
                    return $r;

                case 'foto':
                    $lista = [];
                    $f = $files['fotos'] ?? null;
                    if (is_array($f) && is_array($f['name'] ?? null)) {
                        foreach ($f['name'] as $i => $n) {
                            $lista[] = ['name' => $n, 'type' => $f['type'][$i] ?? '', 'tmp_name' => $f['tmp_name'][$i] ?? '', 'error' => $f['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $f['size'][$i] ?? 0];
                        }
                    } elseif (is_array($f)) {
                        $lista[] = $f;
                    }
                    $lista = array_values(array_filter($lista, static fn ($x) => (int) ($x['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
                    if ($lista === []) {
                        return ['ok' => false, 'error' => 'Haz o elige al menos una foto.'];
                    }
                    $bien = 0;
                    $fallo = '';
                    foreach (array_slice($lista, 0, 10) as $x) {
                        $s = gtot_subir_fichero($pdo, $orderId, $x, $txt('area', 20) ?: 'general', $uid);
                        $s['ok'] ? $bien++ : $fallo = (string) ($s['error'] ?? '');
                    }
                    if ($bien > 0) {
                        gtm_registrar($pdo, $orderId, $uid, 'foto', $bien === 1 ? 'Subió una foto' : 'Subió ' . $bien . ' fotos', $txt('nota', 500));
                        if ($txt('nota', 500) !== '') {
                            gtot_evento_taller($pdo, $orderId, 'note', 'Fotos: ' . $txt('nota', 120), $txt('nota', 500), false, $uid);
                        }
                    }
                    return $bien > 0 ? ['ok' => true, 'message' => ($bien === 1 ? 'Foto subida.' : $bien . ' fotos subidas.') . ($fallo !== '' ? ' Alguna no se subió: ' . $fallo : '')] : ['ok' => false, 'error' => $fallo ?: 'No se pudo subir.'];

                case 'pieza_anadir':
                    return gtm_pieza_insertar($pdo, $orderId, $post, $uid, !empty($post['montada']) ? 'installed' : 'stock');

                case 'pieza_pedir':
                    return gtm_pieza_insertar($pdo, $orderId, $post, $uid, 'to_order');

                case 'pieza_estado':
                    return gtot_accion('material_guardar', $pdo, $post, [], $uid);

                case 'checklist':
                    $estados = gtot_checklist_estados();
                    $estado = $txt('estado', 20);
                    if (!isset($estados[$estado])) {
                        return ['ok' => false, 'error' => 'Estado del punto de control no válido.'];
                    }
                    if ($estado === 'ko' && $txt('nota', 255) === '') {
                        return ['ok' => false, 'error' => 'Indica qué está mal en el punto de control.'];
                    }
                    $it = $pdo->prepare('SELECT etiqueta FROM mod_gt_ot_checklist WHERE id = ? AND work_order_id = ?');
                    $it->execute([(int) ($post['item_id'] ?? 0), $orderId]);
                    $etq = $it->fetchColumn();
                    if ($etq === false) {
                        return ['ok' => false, 'error' => 'El punto de control no pertenece a esta orden.'];
                    }
                    $pdo->prepare('UPDATE mod_gt_ot_checklist SET estado = ?, nota = COALESCE(?, nota), user_id = ?, updated_at = ? WHERE id = ? AND work_order_id = ?')
                        ->execute([$estado, $txt('nota', 255) !== '' ? $txt('nota', 255) : null, $uid, $ahora, (int) $post['item_id'], $orderId]);
                    gtm_registrar($pdo, $orderId, $uid, 'checklist', 'Control final: ' . $etq, $estados[$estado] . ($txt('nota', 255) !== '' ? ' · ' . $txt('nota', 255) : ''));
                    return ['ok' => true, 'message' => '«' . $etq . '» → ' . mb_strtolower($estados[$estado], 'UTF-8') . '.' . (gtot_bloqueos_terminar($pdo, $orderId) === [] ? ' La orden puede darse por terminada.' : '')];
            }
        } catch (GtStockException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[gestion_taller] gtm_accion ' . $op . ': ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo completar la operación.'];
        }
        return ['ok' => false, 'error' => 'Operación no reconocida.'];
    }
}

/* ------------------------------------------------------------------ */
/* Etiqueta                                                           */
/* ------------------------------------------------------------------ */

if (!function_exists('gtm_etiqueta_formatos')) {
    /**
     * Formatos de impresora. w/h en mm de CADA etiqueta; hoja = A4 con rejilla
     * (cols × filas, márgenes y separación) o null si la impresora corta cada una.
     */
    function gtm_etiqueta_formatos(): array
    {
        return [
            'brother62' => ['label' => 'Rollo continuo 62 mm (Brother QL, DK-22205)', 'w' => 62, 'h' => 40, 'grupo' => 'Impresora de etiquetas'],
            'brother29' => ['label' => 'Etiqueta 29 × 90 mm (Brother DK-11201)', 'w' => 90, 'h' => 29, 'grupo' => 'Impresora de etiquetas'],
            'dymo57' => ['label' => 'Etiqueta 57 × 32 mm (Dymo 11354)', 'w' => 57, 'h' => 32, 'grupo' => 'Impresora de etiquetas'],
            'e50x30' => ['label' => 'Etiqueta 50 × 30 mm (térmica genérica, Zebra, TSC)', 'w' => 50, 'h' => 30, 'grupo' => 'Impresora de etiquetas'],
            'e100x50' => ['label' => 'Etiqueta 100 × 50 mm (Zebra, TSC)', 'w' => 100, 'h' => 50, 'grupo' => 'Impresora de etiquetas'],
            'e100x150' => ['label' => 'Etiqueta 100 × 150 mm (A6, envíos)', 'w' => 100, 'h' => 150, 'grupo' => 'Impresora de etiquetas'],
            'ticket58' => ['label' => 'Ticket térmico 58 mm', 'w' => 58, 'h' => 60, 'grupo' => 'Impresora de tickets'],
            'ticket80' => ['label' => 'Ticket térmico 80 mm', 'w' => 80, 'h' => 70, 'grupo' => 'Impresora de tickets'],
            'a4_24' => ['label' => 'Hoja A4 de 24 etiquetas 70 × 37 mm (Apli 1273 / Avery 3474)', 'w' => 70, 'h' => 37, 'grupo' => 'Impresora normal (A4)', 'hoja' => ['cols' => 3, 'filas' => 8, 'mt' => 0.5, 'ml' => 0, 'gx' => 0, 'gy' => 0]],
            'a4_14' => ['label' => 'Hoja A4 de 14 etiquetas 99,1 × 38,1 mm (Avery L7163)', 'w' => 99.1, 'h' => 38.1, 'grupo' => 'Impresora normal (A4)', 'hoja' => ['cols' => 2, 'filas' => 7, 'mt' => 15.1, 'ml' => 4.7, 'gx' => 2.5, 'gy' => 0]],
            'a4_8' => ['label' => 'Hoja A4 de 8 etiquetas 105 × 74 mm', 'w' => 105, 'h' => 74, 'grupo' => 'Impresora normal (A4)', 'hoja' => ['cols' => 2, 'filas' => 4, 'mt' => 0.5, 'ml' => 0, 'gx' => 0, 'gy' => 0]],
            'a4_1' => ['label' => 'Hoja A4 completa (para el salpicadero o una funda)', 'w' => 190, 'h' => 270, 'grupo' => 'Impresora normal (A4)'],
            'personalizado' => ['label' => 'Medida personalizada', 'w' => 60, 'h' => 40, 'grupo' => 'Otra'],
        ];
    }
}

if (!function_exists('gtm_etiqueta_campos')) {
    /** Datos que puede llevar la etiqueta. Los del cliente van apagados de serie (RGPD: la etiqueta queda a la vista). */
    function gtm_etiqueta_campos(): array
    {
        return [
            'matricula' => ['Matrícula o nº de bastidor', true],
            'vehiculo' => ['Marca y modelo', true],
            'numero' => ['Nº de orden', true],
            'entrada' => ['Fecha de entrada', true],
            'entrega' => ['Entrega prevista', false],
            'taller' => ['Nombre del taller', true],
            'motivo' => ['Trabajo solicitado (resumen)', false],
            'cliente' => ['Nombre del cliente (dato personal visible en el vehículo)', false],
        ];
    }
}

if (!function_exists('gtm_etiqueta_ajustes')) {
    function gtm_etiqueta_ajustes(PDO $pdo): array
    {
        $def = [
            'formato' => 'brother62',
            'ancho' => 60,
            'alto' => 40,
            'copias' => 1,
            'campos' => array_keys(array_filter(gtm_etiqueta_campos(), static fn ($c) => $c[1])),
            'auto_recepcion' => true,
            'imputar_tiempo' => true,
            'url_base' => '',
        ];
        $conf = gt_settings_get($pdo)['etiquetas'] ?? [];
        if (!is_array($conf)) {
            return $def;
        }
        $a = array_merge($def, $conf);
        if (!isset(gtm_etiqueta_formatos()[(string) $a['formato']])) {
            $a['formato'] = 'brother62';
        }
        $a['campos'] = array_values(array_intersect(is_array($a['campos']) ? $a['campos'] : [], array_keys(gtm_etiqueta_campos())));
        $a['copias'] = max(1, min(48, (int) $a['copias']));
        $a['ancho'] = max(20, min(210, (float) $a['ancho']));
        $a['alto'] = max(15, min(297, (float) $a['alto']));
        $a['auto_recepcion'] = !empty($a['auto_recepcion']);
        $a['imputar_tiempo'] = !empty($a['imputar_tiempo']);
        return $a;
    }
}

if (!function_exists('gtm_etiqueta_html')) {
    /**
     * Documento imprimible completo (con @page) de la etiqueta de una orden.
     * $inicio: en hojas A4, posición de la primera etiqueta libre (para
     * aprovechar hojas empezadas).
     */
    function gtm_etiqueta_html(PDO $pdo, int $orderId, string $formato, int $copias, int $inicio = 1, ?array $campos = null, ?array $medida = null): string
    {
        $formatos = gtm_etiqueta_formatos();
        $f = $formatos[$formato] ?? $formatos['brother62'];
        if ($formato === 'personalizado' && $medida !== null) {
            $f['w'] = max(20, min(210, (float) ($medida[0] ?? 60)));
            $f['h'] = max(15, min(297, (float) ($medida[1] ?? 40)));
        }
        $aj = gtm_etiqueta_ajustes($pdo);
        $campos ??= $aj['campos'];
        $o = gtot_orden_taller($pdo, $orderId);
        if ($o === null) {
            return '';
        }
        $codigo = gtm_codigo_orden($pdo, $orderId);
        $url = gtm_url_movil($pdo, $codigo);
        $qr = gtqr_svg($url, 'qr');
        $numero = '#' . $orderId;
        if (is_file(__DIR__ . '/facturacion.php')) {
            require_once __DIR__ . '/facturacion.php';
            if (function_exists('gtf_numero')) {
                $numero = gtf_numero($pdo, $orderId);
            }
        }
        $empresa = '';
        if (function_exists('gtdoc_empresa') || is_file(__DIR__ . '/cierre.php')) {
            require_once __DIR__ . '/cierre.php';
            $empresa = (string) (gtdoc_empresa($pdo)['nombre'] ?? '');
        }
        $h = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $fecha = static fn ($v): string => (string) $v !== '' ? date('d/m/Y', strtotime((string) $v)) : '';
        $en = static fn (string $k): bool => in_array($k, $campos, true);
        $mat = trim((string) ($o['plate'] ?? ''));
        if ($mat === '' || str_starts_with($mat, 'SM-')) {
            $mat = trim((string) ($o['vin'] ?? '')) ?: $mat;
        }
        $lineas = '';
        if ($en('matricula') && $mat !== '') {
            $lineas .= '<div class="mat">' . $h($mat) . '</div>';
        }
        if ($en('vehiculo')) {
            $lineas .= '<div class="l">' . $h(trim((string) $o['brand'] . ' ' . (string) $o['model'])) . '</div>';
        }
        $sub = [];
        if ($en('numero')) {
            $sub[] = $h($numero);
        }
        if ($en('entrada')) {
            $sub[] = 'Entrada ' . $h($fecha($o['opened_at'] ?? $o['created_at'] ?? ''));
        }
        if ($en('entrega') && (string) ($o['promised_delivery_at'] ?? '') !== '') {
            $sub[] = 'Entrega ' . $h($fecha($o['promised_delivery_at']));
        }
        if ($sub !== []) {
            $lineas .= '<div class="s">' . implode(' · ', $sub) . '</div>';
        }
        if ($en('motivo') && trim((string) ($o['breakdown_reason'] ?? '')) !== '') {
            $lineas .= '<div class="s m">' . $h(mb_substr(trim((string) $o['breakdown_reason']), 0, 90)) . '</div>';
        }
        if ($en('cliente')) {
            $lineas .= '<div class="s">' . $h((string) $o['client_name']) . '</div>';
        }
        if ($en('taller') && $empresa !== '') {
            $lineas .= '<div class="s t">' . $h($empresa) . '</div>';
        }
        $w = (float) $f['w'];
        $hh = (float) $f['h'];
        $vertical = $hh > $w * 1.15;
        $lado = $vertical ? min($w * 0.8, $hh * 0.55) : min($hh * 0.92, $w * 0.45);
        $base = max(1.6, min(6.0, ($vertical ? $w : $hh) / 12)); // tamaño de letra en mm
        $una = '<div class="et' . ($vertical ? ' v' : '') . '"><div class="q">' . $qr . '<div class="cod">' . $h(gtm_codigo_mostrar($codigo)) . '</div></div><div class="d">' . $lineas . '</div></div>';

        $hoja = $f['hoja'] ?? null;
        $cuerpo = '';
        if ($hoja !== null) {
            $porHoja = $hoja['cols'] * $hoja['filas'];
            $inicio = max(1, min($porHoja, $inicio));
            $celdas = array_merge(array_fill(0, $inicio - 1, '<div class="celda"></div>'), array_fill(0, $copias, '<div class="celda">' . $una . '</div>'));
            foreach (array_chunk($celdas, $porHoja) as $pag) {
                $cuerpo .= '<div class="hoja">' . implode('', $pag) . '</div>';
            }
            $page = '@page{size:210mm 297mm;margin:0}';
            $css = '.hoja{width:210mm;height:297mm;box-sizing:border-box;padding:' . $hoja['mt'] . 'mm 0 0 ' . $hoja['ml'] . 'mm;display:grid;grid-template-columns:repeat(' . $hoja['cols'] . ',' . $w . 'mm);grid-auto-rows:' . $hh . 'mm;column-gap:' . $hoja['gx'] . 'mm;row-gap:' . $hoja['gy'] . 'mm;page-break-after:always;overflow:hidden}.hoja:last-child{page-break-after:auto}.celda{width:' . $w . 'mm;height:' . $hh . 'mm;overflow:hidden}';
        } else {
            $cuerpo = str_repeat('<div class="celda">' . $una . '</div>', $copias);
            $page = '@page{size:' . $w . 'mm ' . $hh . 'mm;margin:0}';
            $css = '.celda{width:' . $w . 'mm;height:' . $hh . 'mm;overflow:hidden;page-break-after:always}.celda:last-child{page-break-after:auto}';
        }
        $css .= '*{box-sizing:border-box}html,body{margin:0;padding:0;background:#fff;color:#000;font-family:Arial,Helvetica,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            . '.et{width:100%;height:100%;padding:' . round($base * 0.6, 2) . 'mm;display:flex;gap:' . round($base * 0.6, 2) . 'mm;align-items:center}.et.v{flex-direction:column;justify-content:center;text-align:center}'
            . '.q{flex:0 0 auto;width:' . round($lado, 2) . 'mm;text-align:center}.q svg{display:block;width:' . round($lado, 2) . 'mm;height:' . round($lado, 2) . 'mm}'
            . '.cod{font-family:"Courier New",monospace;font-weight:700;font-size:' . round($base * 0.95, 2) . 'mm;letter-spacing:.05em;margin-top:.3mm;white-space:nowrap}'
            . '.d{flex:1 1 auto;min-width:0;line-height:1.15}.mat{font-weight:800;font-size:' . round($base * 1.7, 2) . 'mm;letter-spacing:.03em;word-break:break-all}'
            . '.l{font-weight:700;font-size:' . round($base * 1.05, 2) . 'mm;margin-top:.4mm}.s{font-size:' . round($base * 0.85, 2) . 'mm;margin-top:.4mm}.m{font-style:italic}.t{font-weight:700;text-transform:uppercase}'
            . '@media screen{body{background:#e5e7eb;padding:6mm}.celda{background:#fff;outline:1px dashed #9ca3af;margin:0 auto 4mm}.hoja{background:#fff;margin:0 auto 6mm;box-shadow:0 1px 4px rgba(0,0,0,.25)}.hoja .celda{margin:0}}';
        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Etiqueta ' . $h(gtm_codigo_mostrar($codigo)) . '</title><style>' . $page . $css . '</style></head><body>' . $cuerpo . '</body></html>';
    }
}
