<?php
/**
 * Almacén del taller (sección «Almacén», vistas gtalm_*): existencias por
 * pieza del catálogo, movimientos con historial, descuento al montar en una
 * orden, alertas de stock mínimo, recuentos de inventario y valoración a coste
 * medio ponderado.
 *
 * Regla de las piezas de una orden:
 *  - «de almacén» (se añaden como «En stock»): se descuentan al quedar
 *    «Montada» y vuelven al almacén si se desmontan, se cancelan o se borran;
 *  - «bajo pedido» (pasan por «Pendiente de pedir» / «Pedida»): se compran
 *    para esa orden y van directas al vehículo, no tocan el stock.
 * Solo los pedidos de reposición dan entrada al almacén.
 */

require_once __DIR__ . '/catalogo.php';

if (!function_exists('gtalm_tipos')) {
    /** Tipo de movimiento => [etiqueta, tono]. */
    function gtalm_tipos(): array
    {
        return [
            'entrada' => ['Entrada manual', 'success'],
            'recepcion' => ['Recepción de pedido', 'success'],
            'salida' => ['Salida manual', 'warning'],
            'montaje' => ['Montada en orden', 'info'],
            'desmontaje' => ['Devuelta de orden', 'neutral'],
            'ajuste' => ['Regularización', 'neutral'],
            'inventario' => ['Recuento de inventario', 'neutral'],
            'devolucion_proveedor' => ['Devolución a proveedor', 'warning'],
            'devolucion_rechazada' => ['Devolución rechazada', 'neutral'],
        ];
    }
}

if (!function_exists('gtalm_ajustes')) {
    /** Ajustes del almacén guardados en mod_gt_settings (clave «almacen»). */
    function gtalm_ajustes(PDO $pdo): array
    {
        $a = gt_settings_get($pdo)['almacen'] ?? [];
        return [
            'descontar_montaje' => (int) ($a['descontar_montaje'] ?? 1) === 1,
            'permitir_negativo' => (int) ($a['permitir_negativo'] ?? 0) === 1,
        ];
    }
}

if (!function_exists('gtalm_prepare')) {
    /**
     * Esquema y ajustes que necesitan las funciones de stock. Llamar ANTES de
     * abrir la transacción (en MySQL cualquier DDL la confirma sin avisar).
     */
    function gtalm_prepare(PDO $pdo): void
    {
        gtinv_ensure_schema($pdo);
        gtalm_ajustes($pdo);
    }
}

if (!function_exists('gtalm_mover')) {
    /**
     * Único punto que cambia existencias: actualiza stock_actual y coste medio
     * de la pieza y deja el movimiento en el historial. Llamar dentro de una
     * transacción. $ref admite work_order_id, part_id, pedido_id, recepcion_id,
     * recuento_id, devolucion_id y nota.
     * @return float stock resultante
     */
    function gtalm_mover(PDO $pdo, int $piezaId, float $delta, string $tipo, array $ref = [], ?float $costeUnit = null, ?int $uid = null, bool $forzar = false): float
    {
        $lock = gtinv_sqlite($pdo) ? '' : ' FOR UPDATE';
        $st = $pdo->prepare('SELECT id, referencia, nombre, stock_actual, coste_medio, decimales, es_servicio, unidad FROM mod_gt_cat_piezas WHERE id = ?' . $lock);
        $st->execute([$piezaId]);
        $pz = $st->fetch(PDO::FETCH_ASSOC);
        if (!$pz) {
            throw new GtStockException('La pieza del catálogo ya no existe.');
        }
        if ((int) $pz['es_servicio'] === 1) {
            throw new GtStockException('«' . $pz['nombre'] . '» es un servicio: no lleva existencias.');
        }
        $dec = max(0, min(3, (int) $pz['decimales']));
        if (abs(round($delta, $dec) - $delta) > 0.0000001) {
            throw new GtStockException($dec === 0
                ? '«' . $pz['nombre'] . '» se cuenta en unidades enteras: la cantidad no admite decimales.'
                : '«' . $pz['nombre'] . '» admite como mucho ' . $dec . ' decimales.');
        }
        if (abs($delta) < 0.0000001) {
            return (float) $pz['stock_actual'];
        }
        $antes = (float) $pz['stock_actual'];
        $despues = round($antes + $delta, 3);
        if ($despues < -0.0000001 && !$forzar && !gtalm_ajustes($pdo)['permitir_negativo']) {
            throw new GtStockException(sprintf(
                'No hay stock suficiente de «%s» (%s): quedan %s y hacen falta %s. Registra la entrada en Almacén o permite el stock negativo en los ajustes del almacén.',
                (string) $pz['nombre'],
                (string) $pz['referencia'],
                gtinv_cant($antes),
                gtinv_cant(-$delta)
            ));
        }
        $medio = (float) $pz['coste_medio'];
        $sets = 'stock_actual = ?, updated_at = ?';
        $vals = [$despues, gtinv_now()];
        if ($delta > 0 && $costeUnit !== null && $costeUnit > 0) {
            // Coste medio ponderado: solo las entradas con coste lo mueven.
            $base = max(0.0, $antes);
            $medio = ($base + $delta) > 0 ? round(($base * $medio + $delta * $costeUnit) / ($base + $delta), 4) : $costeUnit;
            $sets .= ', coste_medio = ?';
            $vals[] = $medio;
            if (in_array($tipo, ['entrada', 'recepcion'], true)) {
                $sets .= ', ultimo_coste = ?';
                $vals[] = round($costeUnit, 4);
            }
        }
        $vals[] = $piezaId;
        $pdo->prepare('UPDATE mod_gt_cat_piezas SET ' . $sets . ' WHERE id = ?')->execute($vals);
        $pdo->prepare('INSERT INTO mod_gt_alm_movimientos (pieza_id, tipo, cantidad, coste_unitario, stock_resultante, work_order_id, part_id, pedido_id, recepcion_id, recuento_id, devolucion_id, nota, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $piezaId,
                isset(gtalm_tipos()[$tipo]) ? $tipo : 'ajuste',
                round($delta, 3),
                $costeUnit !== null ? round($costeUnit, 4) : ($medio > 0 ? $medio : null),
                $despues,
                ($ref['work_order_id'] ?? 0) ?: null,
                ($ref['part_id'] ?? 0) ?: null,
                ($ref['pedido_id'] ?? 0) ?: null,
                ($ref['recepcion_id'] ?? 0) ?: null,
                ($ref['recuento_id'] ?? 0) ?: null,
                ($ref['devolucion_id'] ?? 0) ?: null,
                gtinv_null(mb_substr(trim((string) ($ref['nota'] ?? '')), 0, 255)),
                $uid ?: null,
                gtinv_now(),
            ]);
        return $despues;
    }
}

if (!function_exists('gtalm_sync_part')) {
    /**
     * Cuadra el almacén con una pieza de una orden. Idempotente: lo ya descontado
     * vive en alm_pieza_id/alm_descontado, así que se llama tras CUALQUIER cambio
     * de la pieza y solo mueve la diferencia. Llamar dentro de la transacción
     * que modifica la pieza, tras gtalm_prepare() fuera de ella.
     * Lanza GtStockException con el motivo para el usuario.
     */
    function gtalm_sync_part(PDO $pdo, int $partId, ?int $uid, bool $removing = false): void
    {
        $st = $pdo->prepare('SELECT p.*, o.public_code FROM mod_gt_parts_used p LEFT JOIN mod_gt_work_orders o ON o.id = p.work_order_id WHERE p.id = ?');
        $st->execute([$partId]);
        $part = $st->fetch(PDO::FETCH_ASSOC);
        if (!$part) {
            return;
        }
        $estado = (string) ($part['supply_status'] ?? 'stock');
        // Origen de la pieza: se decide por el último estado que lo deja claro.
        $origen = (string) ($part['alm_origen'] ?? '');
        $nuevoOrigen = match ($estado) {
            'stock' => 'stock',
            'to_order', 'ordered' => 'pedido',
            default => $origen !== '' ? $origen : 'stock',
        };
        if ($nuevoOrigen !== $origen) {
            $pdo->prepare('UPDATE mod_gt_parts_used SET alm_origen = ? WHERE id = ?')->execute([$nuevoOrigen, $partId]);
        }

        $held = (float) ($part['alm_descontado'] ?? 0);
        $heldPieza = (int) ($part['alm_pieza_id'] ?? 0);
        $pieza = (int) ($part['cat_pieza_id'] ?? 0);
        $qty = (float) ($part['quantity'] ?? 0);
        if (!gtalm_ajustes($pdo)['descontar_montaje']) {
            return;
        }
        $want = !$removing && $estado === 'installed' && $nuevoOrigen === 'stock' && $pieza > 0 && $qty > 0;
        if ($want) {
            $srv = $pdo->prepare('SELECT es_servicio FROM mod_gt_cat_piezas WHERE id = ?');
            $srv->execute([$pieza]);
            $es = $srv->fetchColumn();
            $want = $es !== false && (int) $es === 0;
        }
        if (!$want && $held <= 0.0000001) {
            return;
        }
        $nombre = trim((string) ($part['part_name'] ?? '')) ?: ('Pieza #' . $partId);
        $ref = [
            'work_order_id' => (int) $part['work_order_id'],
            'part_id' => $partId,
            'nota' => 'OT ' . (trim((string) ($part['public_code'] ?? '')) ?: ('#' . (int) $part['work_order_id'])) . ' · ' . $nombre,
        ];
        if ($held > 0.0000001 && (!$want || $heldPieza !== $pieza)) {
            gtalm_mover($pdo, $heldPieza, $held, 'desmontaje', $ref, null, $uid, true);
            $held = 0.0;
        }
        if ($want) {
            $delta = $qty - $held;
            if ($delta > 0.0000001) {
                gtalm_mover($pdo, $pieza, -$delta, 'montaje', $ref, null, $uid);
            } elseif ($delta < -0.0000001) {
                gtalm_mover($pdo, $pieza, -$delta, 'desmontaje', $ref, null, $uid, true);
            }
            $held = $qty;
        }
        $pdo->prepare('UPDATE mod_gt_parts_used SET alm_pieza_id = ?, alm_descontado = ? WHERE id = ?')
            ->execute($want ? [$pieza, $held, $partId] : [null, 0, $partId]);
    }
}

if (!function_exists('gtalm_movimientos')) {
    /** Historial de movimientos. Filtros: pieza_id, tipo, desde, hasta, q (ref/nombre/nota). */
    function gtalm_movimientos(PDO $pdo, array $f, int $pagina = 1, int $porPagina = 50): array
    {
        $where = ['1 = 1'];
        $p = [];
        if ((int) ($f['pieza_id'] ?? 0) > 0) {
            $where[] = 'm.pieza_id = :pieza';
            $p[':pieza'] = (int) $f['pieza_id'];
        }
        if (($f['tipo'] ?? '') !== '' && isset(gtalm_tipos()[$f['tipo']])) {
            $where[] = 'm.tipo = :tipo';
            $p[':tipo'] = (string) $f['tipo'];
        }
        if (($d = gtinv_fecha_in((string) ($f['desde'] ?? ''))) !== null) {
            $where[] = 'm.created_at >= :desde';
            $p[':desde'] = $d . ' 00:00:00';
        }
        if (($h = gtinv_fecha_in((string) ($f['hasta'] ?? ''))) !== null) {
            $where[] = 'm.created_at <= :hasta';
            $p[':hasta'] = $h . ' 23:59:59';
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(c.referencia LIKE :q1 OR c.nombre LIKE :q2 OR m.nota LIKE :q3)';
            $p += [':q1' => '%' . $q . '%', ':q2' => '%' . $q . '%', ':q3' => '%' . $q . '%'];
        }
        $w = implode(' AND ', $where);
        $c = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_alm_movimientos m INNER JOIN mod_gt_cat_piezas c ON c.id = m.pieza_id WHERE ' . $w);
        $c->execute($p);
        $st = $pdo->prepare('SELECT m.*, c.referencia, c.nombre, c.unidad, o.public_code, so.public_code AS pedido_codigo
            FROM mod_gt_alm_movimientos m
            INNER JOIN mod_gt_cat_piezas c ON c.id = m.pieza_id
            LEFT JOIN mod_gt_work_orders o ON o.id = m.work_order_id
            LEFT JOIN mod_gt_supplier_orders so ON so.id = m.pedido_id
            WHERE ' . $w . ' ORDER BY m.id DESC LIMIT ' . max(1, $porPagina) . ' OFFSET ' . max(0, ($pagina - 1) * $porPagina));
        $st->execute($p);
        return ['filas' => $st->fetchAll(PDO::FETCH_ASSOC) ?: [], 'total' => (int) $c->fetchColumn()];
    }
}

if (!function_exists('gtalm_alertas')) {
    /**
     * Piezas activas por debajo de su mínimo, con la cantidad sugerida para
     * reponer hasta el máximo (o dos veces el mínimo si no hay máximo), descontando
     * lo comprometido en órdenes y sumando lo ya pedido y pendiente de recibir.
     */
    function gtalm_alertas(PDO $pdo): array
    {
        $rows = $pdo->query('SELECT p.*, s.name AS proveedor_nombre FROM mod_gt_cat_piezas p LEFT JOIN mod_gt_suppliers s ON s.id = p.proveedor_id
            WHERE p.activo = 1 AND p.es_servicio = 0 AND p.stock_minimo > 0 ORDER BY s.name, p.nombre')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $comp = gtcat_comprometido($pdo, array_column($rows, 'id'));
        $pend = gtcat_en_pedido($pdo);
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $r['comprometido'] = $comp[$id] ?? 0.0;
            $r['en_pedido'] = $pend[$id] ?? 0.0;
            $disponible = (float) $r['stock_actual'] - $r['comprometido'];
            if ($disponible > (float) $r['stock_minimo'] + 0.0000001) {
                continue;
            }
            $objetivo = (float) $r['stock_maximo'] > 0 ? (float) $r['stock_maximo'] : 2 * (float) $r['stock_minimo'];
            $sug = $objetivo - $disponible - $r['en_pedido'];
            $dec = (int) $r['decimales'];
            $r['sugerido'] = $sug > 0 ? ($dec === 0 ? ceil($sug) : round($sug, $dec)) : 0.0;
            $r['disponible'] = $disponible;
            $out[] = $r;
        }
        return $out;
    }
}

if (!function_exists('gtalm_valoracion')) {
    /** Valor del almacén a coste medio, por familia y total. */
    function gtalm_valoracion(PDO $pdo): array
    {
        // Subconsulta con alias propio: con ONLY_FULL_GROUP_BY (MySQL/MariaDB) el alias
        // `familia` chocaba con la columna del mismo nombre (error 1055).
        $rows = $pdo->query("SELECT t.fam AS familia, COUNT(*) AS referencias,
                SUM(t.stock_actual) AS unidades, SUM(t.stock_actual * t.coste_medio) AS valor, SUM(t.stock_actual * t.pvp) AS valor_venta
            FROM (SELECT COALESCE(NULLIF(familia, ''), 'Sin familia') AS fam, stock_actual, coste_medio, pvp
                  FROM mod_gt_cat_piezas WHERE activo = 1 AND es_servicio = 0 AND stock_actual > 0) t
            GROUP BY t.fam ORDER BY valor DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $tot = ['referencias' => 0, 'unidades' => 0.0, 'valor' => 0.0, 'valor_venta' => 0.0];
        foreach ($rows as $r) {
            foreach ($tot as $k => $_) {
                $tot[$k] += (float) $r[$k];
            }
        }
        return ['familias' => $rows, 'total' => $tot];
    }
}

if (!function_exists('gtalm_recuentos')) {
    function gtalm_recuentos(PDO $pdo, int $limite = 50): array
    {
        return $pdo->query('SELECT r.*, (SELECT COUNT(*) FROM mod_gt_alm_recuento_lineas l WHERE l.recuento_id = r.id) AS lineas,
                (SELECT COUNT(*) FROM mod_gt_alm_recuento_lineas l WHERE l.recuento_id = r.id AND l.contado IS NOT NULL) AS contadas
            FROM mod_gt_alm_recuentos r ORDER BY r.id DESC LIMIT ' . max(1, $limite))->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtalm_recuento')) {
    function gtalm_recuento(PDO $pdo, int $id): ?array
    {
        $st = $pdo->prepare('SELECT * FROM mod_gt_alm_recuentos WHERE id = ?');
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            return null;
        }
        $l = $pdo->prepare('SELECT l.*, p.referencia, p.nombre, p.ubicacion, p.unidad, p.decimales, p.stock_actual, p.coste_medio, p.familia
            FROM mod_gt_alm_recuento_lineas l INNER JOIN mod_gt_cat_piezas p ON p.id = l.pieza_id
            WHERE l.recuento_id = ? ORDER BY p.ubicacion, p.nombre');
        $l->execute([$id]);
        $r['lineas'] = $l->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return $r;
    }
}
