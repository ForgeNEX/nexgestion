<?php
/**
 * Criterios compartidos de los indicadores del Panel Taller, Órdenes activas y Agenda.
 * Una sola definición para que la tarjeta y el filtro al que lleva cuenten lo mismo.
 */

if (!function_exists('gt_panel_sql_esperando_piezas')) {
    /**
     * Condición SQL (portable SQLite/MySQL, sin marcadores) de «orden abierta que espera piezas»:
     * estado `esperando_piezas` (también lo pone la pausa por pieza del flujo) o alguna pieza
     * de la orden pendiente de pedir o pedida al proveedor y aún sin recibir.
     */
    function gt_panel_sql_esperando_piezas(string $alias = 'o'): string
    {
        return "({$alias}.status <> 'entregado' AND ({$alias}.status = 'esperando_piezas' OR EXISTS ("
            . "SELECT 1 FROM mod_gt_parts_used gtpp WHERE gtpp.work_order_id = {$alias}.id "
            . "AND COALESCE(gtpp.supply_status, 'stock') IN ('to_order','ordered'))))";
    }
}

if (!function_exists('gt_panel_fecha_ts')) {
    /**
     * Marca de tiempo de una fecha guardada en la orden. Admite «Y-m-d H:i:s», «Y-m-d\TH:i»,
     * solo fecha y «d/m/Y H:i»; devuelve null si está vacía o no es una fecha real (0000-00-00).
     */
    function gt_panel_fecha_ts(?string $valor): ?int
    {
        $valor = trim((string) $valor);
        if ($valor === '' || str_starts_with($valor, '0000-00-00')) {
            return null;
        }
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?#', $valor, $m)) {
            $valor = sprintf('%04d-%02d-%02d %02d:%02d:%02d', $m[3], $m[2], $m[1], $m[4] ?? 0, $m[5] ?? 0, $m[6] ?? 0);
        }
        $ts = strtotime(str_replace('T', ' ', $valor));
        return $ts === false ? null : $ts;
    }
}

if (!function_exists('gt_panel_fecha_corta')) {
    /** «29/09/2026 18:00» (o solo la fecha si no hay hora) para celdas estrechas. */
    function gt_panel_fecha_corta(?string $valor, bool $conAnio = true): string
    {
        $ts = gt_panel_fecha_ts($valor);
        if ($ts === null) {
            return '';
        }
        return date($conAnio ? 'd/m/Y' : 'd/m', $ts) . (date('H:i', $ts) !== '00:00' ? ' ' . date('H:i', $ts) : '');
    }
}

/* ------------------------------------------------------------------ */
/* Un solo vocabulario de estados: lo que ve el usuario es la FASE    */
/* del flujo operativo (mod_gt_ot_ordenes.fase). El estado del taller */
/* (mod_gt_work_orders.status) sigue existiendo como dato interno.    */
/* Sin flujo operativo instalado, todo cae a los estados de siempre.  */
/* ------------------------------------------------------------------ */

if (!function_exists('gtpi_fases')) {
    /**
     * Fases del flujo de esta empresa (en orden) o null si el flujo operativo no está
     * instalado (sin lib/orden_flujo.php o sin sus tablas).
     * @return array<string,array<string,mixed>>|null
     */
    function gtpi_fases(PDO $pdo): ?array
    {
        $lib = __DIR__ . '/orden_flujo.php';
        if (!function_exists('gtot_fases') && is_file($lib)) {
            require_once $lib;
        }
        if (!function_exists('gtot_fases')) {
            return null;
        }
        try {
            $fases = gtot_fases($pdo); // crea las tablas del flujo si faltan (y las cachea)
            $pdo->query('SELECT 1 FROM mod_gt_ot_ordenes LIMIT 1');
        } catch (Throwable $e) {
            return null;
        }
        return $fases !== [] ? $fases : null;
    }
}

if (!function_exists('gtpi_fase_sin_fila')) {
    /**
     * Fase de una orden que todavía no ha pasado por el flujo: la misma que le asignará
     * gtot_flujo() al abrirla (primera fase ligada a su estado; «esperando piezas» sin fase
     * propia = Reparación en pausa). @return array{0:string,1:bool} [slug, pausada]
     */
    function gtpi_fase_sin_fila(PDO $pdo, string $status): array
    {
        $pausada = $status === 'esperando_piezas' && !gtot_fase_ligada_a($pdo, 'esperando_piezas');
        return [gtot_fase_desde_estado($pdo, $pausada ? 'reparando' : $status), $pausada];
    }
}

if (!function_exists('gtpi_fases_de_ordenes')) {
    /**
     * Fase visible de varias órdenes (en lote). Cada fila necesita `id` y `status`.
     * @return array<int,array{fase:string,label:string,pausada:bool,status:string}>
     *   `status` es el estado ligado a la fase (o el propio estado sin flujo), útil para colores.
     */
    function gtpi_fases_de_ordenes(PDO $pdo, array $rows, ?array $settings = null): array
    {
        $settings ??= gt_settings_get($pdo);
        $fases = gtpi_fases($pdo);
        $out = [];
        $flujo = [];
        if ($fases !== null) {
            $ids = array_values(array_filter(array_map(static fn ($r) => (int) ($r['id'] ?? 0), $rows)));
            if ($ids !== []) {
                try {
                    $stmt = $pdo->prepare('SELECT work_order_id, fase, pausada FROM mod_gt_ot_ordenes WHERE work_order_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
                    $stmt->execute($ids);
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $f) {
                        $flujo[(int) $f['work_order_id']] = $f;
                    }
                } catch (Throwable $e) {
                    $flujo = [];
                }
            }
        }
        foreach ($rows as $r) {
            $id = (int) ($r['id'] ?? 0);
            $status = (string) ($r['status'] ?? 'recibido');
            if ($fases === null) {
                $out[$id] = ['fase' => '', 'label' => gt_status_label($settings, $status), 'pausada' => false, 'status' => $status];
                continue;
            }
            if (isset($flujo[$id])) {
                $slug = (string) $flujo[$id]['fase'];
                $pausada = (int) $flujo[$id]['pausada'] === 1 && $status !== 'entregado';
            } else {
                [$slug, $pausada] = gtpi_fase_sin_fila($pdo, $status);
            }
            $out[$id] = [
                'fase' => $slug,
                'label' => gtot_fase_label($pdo, $slug),
                'pausada' => $pausada,
                'status' => (string) ($fases[$slug]['status'] ?? $status),
            ];
        }
        return $out;
    }
}

if (!function_exists('gtpi_etiqueta')) {
    /** «Facturación» o «Reparación · En pausa». */
    function gtpi_etiqueta(array $info): string
    {
        return (string) ($info['label'] ?? '') . (!empty($info['pausada']) ? ' · En pausa' : '');
    }
}

if (!function_exists('gtpi_etiqueta_orden')) {
    /** Etiqueta visible de una sola orden (fichas): fase del flujo o, sin flujo, estado del taller. */
    function gtpi_etiqueta_orden(PDO $pdo, int $orderId, string $status, ?array $settings = null): string
    {
        $info = gtpi_fases_de_ordenes($pdo, [['id' => $orderId, 'status' => $status]], $settings)[$orderId] ?? null;
        return $info !== null ? gtpi_etiqueta($info) : gt_status_label($settings ?? gt_settings_get($pdo), $status);
    }
}

if (!function_exists('gtpi_fase_opciones')) {
    /**
     * Opciones del filtro por fase [slug => etiqueta], en el orden del flujo. Con $soloActivas
     * se quita la fase final (Entregado). null sin flujo operativo.
     * @return array<string,string>|null
     */
    function gtpi_fase_opciones(PDO $pdo, bool $soloActivas = true): ?array
    {
        $fases = gtpi_fases($pdo);
        if ($fases === null) {
            return null;
        }
        $out = [];
        foreach ($fases as $slug => $f) {
            if ($soloActivas && !empty($f['final'])) {
                continue;
            }
            $out[(string) $slug] = (string) $f['label'];
        }
        return $out;
    }
}

if (!function_exists('gtpi_fase_de_estado')) {
    /** Parámetro antiguo ?status=… → fase equivalente ('' si ninguna fase está ligada a ese estado). */
    function gtpi_fase_de_estado(PDO $pdo, string $status): string
    {
        if ($status === '' || gtpi_fases($pdo) === null || !gtot_fase_ligada_a($pdo, $status)) {
            return '';
        }
        return gtot_fase_desde_estado($pdo, $status);
    }
}

if (!function_exists('gtpi_fase_de_estado_label')) {
    /** Etiqueta de la fase ligada a un estado (para KPI que cuentan por estado) o $defecto. */
    function gtpi_fase_de_estado_label(PDO $pdo, string $status, string $defecto): string
    {
        $slug = gtpi_fase_de_estado($pdo, $status);
        return $slug !== '' ? gtot_fase_label($pdo, $slug) : $defecto;
    }
}

if (!function_exists('gtpi_sql_fase')) {
    /**
     * Condición SQL (sin marcadores, valores citados con PDO::quote) de «la orden está en la
     * fase $fase»: su fila del flujo dice esa fase o, si aún no ha pasado por el flujo, su
     * estado es uno de los que gtot_flujo() llevaría a esa fase. Mismo criterio que
     * gtpi_fases_de_ordenes(), así la etiqueta y el filtro coinciden.
     */
    function gtpi_sql_fase(PDO $pdo, string $fase, string $alias = 'o'): string
    {
        $estados = [];
        foreach (['recibido', 'diagnostico', 'esperando_aprobacion', 'esperando_piezas', 'reparando', 'control_calidad', 'listo_entrega', 'entregado'] as $st) {
            if (gtpi_fase_sin_fila($pdo, $st)[0] === $fase) {
                $estados[] = $pdo->quote($st);
            }
        }
        $sql = "(EXISTS (SELECT 1 FROM mod_gt_ot_ordenes gtpif WHERE gtpif.work_order_id = {$alias}.id AND gtpif.fase = " . $pdo->quote($fase) . ')';
        if ($estados !== []) {
            $sql .= " OR (NOT EXISTS (SELECT 1 FROM mod_gt_ot_ordenes gtpin WHERE gtpin.work_order_id = {$alias}.id) AND {$alias}.status IN (" . implode(',', $estados) . '))';
        }
        return $sql . ')';
    }
}
