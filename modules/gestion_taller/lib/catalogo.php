<?php
/**
 * Catálogo de piezas del taller (sección «Catálogo», vistas gtcat_*) y base
 * común de las secciones Almacén (gtalm_*) y Compras (gtcmp_*).
 *
 * Todo es propio del taller: tablas mod_gt_cat_*, mod_gt_alm_* y mod_gt_cmp_*
 * entre los marcadores `gtinv:inicio/fin` de db/install.*.sql. No depende de
 * ningún otro módulo (los erp_logistica_* solo sirvieron de referencia).
 */

require_once __DIR__ . '/settings.php';

/* ------------------------------------------------------------------ */
/* Utilidades comunes                                                  */
/* ------------------------------------------------------------------ */

if (!class_exists('GtStockException')) {
    /** Motivo legible por el usuario por el que no se pudo mover el stock o la compra. */
    class GtStockException extends RuntimeException
    {
    }
}

if (!function_exists('gtinv_now')) {
    function gtinv_now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('gtinv_sqlite')) {
    function gtinv_sqlite(PDO $pdo): bool
    {
        return strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
    }
}

if (!function_exists('gtinv_txt')) {
    function gtinv_txt(array $d, string $k, int $max = 190): string
    {
        return mb_substr(trim((string) ($d[$k] ?? '')), 0, $max);
    }
}

if (!function_exists('gtinv_null')) {
    function gtinv_null(string $v): ?string
    {
        return $v === '' ? null : $v;
    }
}

if (!function_exists('gtinv_num')) {
    /** Número tecleado en formato español o inglés («1.234,5», «1234.5», «12,5»). null si está vacío. */
    function gtinv_num($raw): ?float
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        $raw = str_replace([' ', '€', '%'], '', $raw);
        if (str_contains($raw, ',') && str_contains($raw, '.')) {
            $raw = strrpos($raw, ',') > strrpos($raw, '.') ? str_replace(['.', ','], ['', '.'], $raw) : str_replace(',', '', $raw);
        } else {
            $raw = str_replace(',', '.', $raw);
        }
        return is_numeric($raw) ? (float) $raw : null;
    }
}

if (!function_exists('gtinv_fecha_in')) {
    /** Fecha tecleada (dd/mm/aaaa, aaaa-mm-dd, con o sin hora) → Y-m-d H:i:s o Y-m-d. */
    function gtinv_fecha_in(string $raw, bool $conHora = false): ?string
    {
        $raw = trim(str_replace('T', ' ', $raw));
        if ($raw === '') {
            return null;
        }
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})(.*)$#', $raw, $m)) {
            $raw = sprintf('%04d-%02d-%02d%s', $m[3], $m[2], $m[1], $m[4]);
        }
        $ts = strtotime($raw);
        if (!$ts) {
            return null;
        }
        return date($conHora ? 'Y-m-d H:i:s' : 'Y-m-d', $ts);
    }
}

if (!function_exists('gtinv_fecha')) {
    function gtinv_fecha(?string $v, bool $hora = false): string
    {
        if ($v === null || trim($v) === '' || str_starts_with($v, '0000')) {
            return '—';
        }
        $ts = strtotime($v);
        return $ts ? date($hora ? 'd/m/Y H:i' : 'd/m/Y', $ts) : '—';
    }
}

if (!function_exists('gtinv_dinero')) {
    function gtinv_dinero(?float $v): string
    {
        return number_format((float) $v, 2, ',', '.') . ' €';
    }
}

if (!function_exists('gtinv_cant')) {
    /** Cantidad sin ceros sobrantes: 3 → «3», 2.5 → «2,5». */
    function gtinv_cant($v, int $dec = 3): string
    {
        $s = number_format((float) $v, $dec, ',', '.');
        return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
    }
}

if (!function_exists('gtinv_tono')) {
    function gtinv_tono(string $tono): string
    {
        return match ($tono) {
            'danger' => 'border-red-500/30 bg-red-500/10 text-red-700',
            'warning' => 'border-amber-500/30 bg-amber-500/10 text-amber-700',
            'success' => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700',
            'info' => 'border-tertiary/30 bg-tertiary/10 text-tertiary',
            default => 'border-secondary/20 bg-neutral/40 text-secondary',
        };
    }
}

if (!function_exists('gtinv_nav')) {
    /** Atributos de un enlace interno que se queda dentro del CRM (hx-get + #main-content). */
    function gtinv_nav(string $view, array $params = []): string
    {
        $params = array_filter($params, static fn ($v) => $v !== '' && $v !== null && $v !== 0);
        $qs = $params === [] ? '' : '&' . http_build_query($params);
        $r = 'router.php?view=' . $view . $qs;
        $a = 'admin.php?view=' . $view . $qs;
        return 'href="' . s($a) . '" hx-get="' . s($r) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s($a) . '"';
    }
}

if (!function_exists('gtinv_form')) {
    /** Atributos de un formulario que ejecuta una acción del par (vista, acción) y vuelve a la misma vista. */
    function gtinv_form(string $view, string $action, array $params = [], bool $ficheros = false): string
    {
        $qs = $params === [] ? '' : '&' . http_build_query($params);
        $u = 'router.php?view=' . $view . $qs . '&action=' . $action;
        return 'method="post" action="' . s($u) . '" hx-post="' . s($u) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s('admin.php?view=' . $view . $qs) . '"'
            . ($ficheros ? ' enctype="multipart/form-data" hx-encoding="multipart/form-data"' : '');
    }
}

if (!function_exists('gtinv_ir_a')) {
    /** Tras crear algo, lleva a su ficha sin pasar por el Dashboard (patrón HX-Location). */
    function gtinv_ir_a(string $view, array $params = []): void
    {
        if (headers_sent() || empty($_SERVER['HTTP_HX_REQUEST'])) {
            return;
        }
        $qs = $params === [] ? '' : '&' . http_build_query($params);
        header('HX-Location: ' . json_encode(['path' => 'router.php?view=' . $view . $qs, 'target' => '#main-content', 'swap' => 'innerHTML']));
        header('HX-Push-Url: admin.php?view=' . $view . $qs);
    }
}

if (!function_exists('gtinv_select_script')) {
    /**
     * Guarda del selector buscable (CoreSelect · motor PineUI) en las vistas del inventario.
     *
     * CoreSelect sabe si un <select> ya está montado por una propiedad JS del nodo, no por el
     * marcado. Cuando el HTML ya montado se vuelve a parsear (instantánea del historial de htmx
     * al volver atrás, contenido restaurado por el shell…), el <select> llega nuevo, dentro del
     * envoltorio viejo, y el core lo envuelve otra vez: aparecen DOS desplegables («Pieza del
     * catálogo» duplicada en las líneas del pedido y en Devoluciones). Esto desmonta los
     * envoltorios huérfanos (ninguno de sus <select> los reconoce) y deja uno solo.
     * Un único observador por página, delegado en document.
     */
    function gtinv_select_script(): string
    {
        return <<<'HTML'
<script data-fragment-script="gtinv-select-unico">
(() => {
    if (window.__gtinvSelectUnico) { window.__gtinvSelectUnico(document); return; }
    const ROOT = '[data-module-root="gestion_taller"]';
    const reparar = (scope) => {
        const base = scope instanceof Element || scope instanceof Document ? scope : document;
        const roots = [];
        if (base instanceof Element) { const up = base.closest(ROOT); if (up) roots.push(up); }
        base.querySelectorAll(ROOT).forEach((r) => { if (!roots.includes(r)) roots.push(r); });
        roots.forEach((root) => {
            let remontar = false;
            root.querySelectorAll('.core-select-pines').forEach((w) => {
                if (!w.isConnected || !w.parentNode) return;
                const sel = Array.from(w.children).find((c) => c instanceof HTMLSelectElement);
                if (sel && sel.__coreSelectPinesWrapper === w) return;
                Array.from(w.children).forEach((c) => { if (c.matches('[data-core-select-pines-trigger],[data-core-select-pines-menu]')) c.remove(); });
                if (sel && !sel.__coreSelectPinesWrapper) {
                    sel.classList.remove('core-select-pines-source');
                    sel.removeAttribute('aria-hidden');
                    sel.removeAttribute('tabindex');
                    sel.removeAttribute('data-core-select-mounted');
                    remontar = true;
                }
                while (w.firstChild) w.parentNode.insertBefore(w.firstChild, w);
                w.remove();
            });
            if (remontar && window.CoreSelect && typeof window.CoreSelect.mount === 'function') window.CoreSelect.mount(root);
        });
    };
    window.__gtinvSelectUnico = reparar;
    let pend = false;
    const programar = () => { if (pend) return; pend = true; requestAnimationFrame(() => { pend = false; reparar(document); }); };
    if (window.MutationObserver && document.body) {
        new MutationObserver((ms) => { if (ms.some((m) => m.addedNodes.length > 0) && document.querySelector(ROOT + ' .core-select-pines')) programar(); })
            .observe(document.body, { childList: true, subtree: true });
    }
    document.addEventListener('htmx:historyRestore', programar);
    document.addEventListener('htmx:afterSettle', (ev) => reparar(ev.target));
    reparar(document);
})();
</script>
HTML;
    }
}

if (!function_exists('gtinv_feedback')) {
    /** Aviso de resultado de la última acción (mismo marcado que el resto del taller). */
    function gtinv_feedback($r): string
    {
        if (!is_array($r)) {
            return '';
        }
        if (($r['ok'] ?? false) === true) {
            $m = (string) ($r['message'] ?? 'Guardado.');
            return '<div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="' . s($m) . '"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1">' . s($m) . '</p></div>';
        }
        $m = (string) ($r['error'] ?? 'No se pudo completar la operación.');
        return '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="' . s($m) . '"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1">' . s($m) . '</p></div>';
    }
}

if (!function_exists('gtinv_ver_costes')) {
    /** Costes y valoración visibles (con «Aplicar restricciones por rol» exige gt_orden.ver_costes). */
    function gtinv_ver_costes(PDO $pdo): bool
    {
        $f = __DIR__ . '/permisos.php';
        if (is_file($f)) {
            require_once $f;
        }
        return !function_exists('gt_puede') || gt_puede($pdo, 'gt_orden.ver_costes');
    }
}

/* ------------------------------------------------------------------ */
/* Esquema                                                             */
/* ------------------------------------------------------------------ */

if (!function_exists('gtinv_ensure_schema')) {
    /**
     * Crea las tablas del bloque gtinv y añade las columnas nuevas en tablas del
     * taller. Llamar SIEMPRE fuera de transacción: en MySQL un CREATE/ALTER
     * confirma la transacción en curso.
     */
    function gtinv_ensure_schema(PDO $pdo): void
    {
        static $hecho = false;
        if ($hecho) {
            return;
        }
        $hecho = true;
        gt_workshop_ensure_operational_schema($pdo);
        gt_workshop_ensure_providers_schema($pdo);
        gt_workshop_ensure_supplier_orders_schema($pdo);
        gt_settings_ensure_schema($pdo);
        $lite = gtinv_sqlite($pdo);
        $sql = (string) @file_get_contents(__DIR__ . '/../db/' . ($lite ? 'install.sqlite.sql' : 'install.mysql.sql'));
        $ini = strpos($sql, '-- ===== gtinv:inicio');
        $fin = strpos($sql, '-- ===== gtinv:fin');
        if ($ini !== false && $fin !== false) {
            foreach (preg_split('/;\s*\R/', substr($sql, $ini, $fin - $ini)) ?: [] as $st) {
                $st = trim((string) preg_replace('/^\s*--.*$/m', '', $st));
                if ($st === '') {
                    continue;
                }
                try {
                    $pdo->exec($st);
                } catch (Throwable $e) {
                    error_log('[gestion_taller] gtinv_ensure_schema: ' . $e->getMessage());
                }
            }
        }
        $cols = [
            'mod_gt_cat_piezas' => [
                ['tipos_vehiculo', 'TEXT NULL', 'VARCHAR(255) NULL'],
            ],
            'mod_gt_parts_used' => [
                ['cat_pieza_id', 'INTEGER NULL', 'INT UNSIGNED NULL'],
                ['alm_pieza_id', 'INTEGER NULL', 'INT UNSIGNED NULL'],
                ['alm_descontado', 'NUMERIC NOT NULL DEFAULT 0', 'DECIMAL(14,3) NOT NULL DEFAULT 0'],
                ['alm_origen', 'TEXT NULL', 'VARCHAR(20) NULL'],
            ],
            'mod_gt_suppliers' => [
                ['cif', 'TEXT NULL', 'VARCHAR(40) NULL'],
                ['direccion', 'TEXT NULL', 'VARCHAR(190) NULL'],
                ['cp', 'TEXT NULL', 'VARCHAR(12) NULL'],
                ['ciudad', 'TEXT NULL', 'VARCHAR(120) NULL'],
                ['provincia', 'TEXT NULL', 'VARCHAR(120) NULL'],
                ['web', 'TEXT NULL', 'VARCHAR(190) NULL'],
                ['condiciones_pago', 'TEXT NULL', 'VARCHAR(190) NULL'],
                ['plazo_entrega_dias', 'INTEGER NULL', 'INT UNSIGNED NULL'],
            ],
            'mod_gt_supplier_orders' => [
                ['origen', "TEXT NOT NULL DEFAULT 'ot'", "VARCHAR(20) NOT NULL DEFAULT 'ot'"],
                ['expected_at', 'TEXT NULL', 'DATETIME NULL'],
                ['cancelled_at', 'TEXT NULL', 'DATETIME NULL'],
                ['factura_numero', 'TEXT NULL', 'VARCHAR(80) NULL'],
                ['factura_fecha', 'TEXT NULL', 'DATE NULL'],
                ['factura_importe', 'NUMERIC NULL', 'DECIMAL(12,2) NULL'],
                ['factura_notas', 'TEXT NULL', 'TEXT NULL'],
                ['email_enviado_at', 'TEXT NULL', 'DATETIME NULL'],
                ['updated_at', 'TEXT NULL', 'DATETIME NULL'],
            ],
            'mod_gt_supplier_order_items' => [
                ['cat_pieza_id', 'INTEGER NULL', 'INT UNSIGNED NULL'],
                ['cantidad_recibida', 'NUMERIC NOT NULL DEFAULT 0', 'DECIMAL(14,3) NOT NULL DEFAULT 0'],
            ],
        ];
        foreach ($cols as $tabla => $lista) {
            foreach ($lista as [$col, $defLite, $defMy]) {
                gt_ensure_column($pdo, $tabla, $col, $col . ' ' . $defLite, $col . ' ' . $defMy);
            }
        }
        gtcat_reparar_servicios($pdo);
    }
}

/*
 * Servicios (mano de obra, diagnosis, ITV…) frente a productos con existencias.
 *
 * El ÚNICO criterio de «no controla stock» es la columna mod_gt_cat_piezas.es_servicio:
 * con 1 la referencia no se descuenta al montar, no se compra ni se devuelve, y NO cuenta
 * en «Sin stock», «Bajo mínimo», alertas de reposición, recuentos ni valoración. Todas las
 * consultas de stock filtran por es_servicio = 0.
 *
 * gtcat_parece_servicio() solo sirve para PROPONER el valor cuando nadie lo ha dicho
 * (importación CSV sin columna «servicio», o datos antiguos que la tenían a 0 por no poder
 * indicarlo al importar): referencia con prefijo de mano de obra «MO-» (convención de los
 * talleres: MO-DIAG, MO-ITV…), familia «Mano de obra»/«Servicio(s)» o unidad en horas.
 */
if (!function_exists('gtcat_parece_servicio')) {
    function gtcat_parece_servicio(string $referencia, string $familia = '', string $unidad = ''): bool
    {
        $ref = strtoupper(trim($referencia));
        $fam = function_exists('mb_strtolower') ? mb_strtolower(trim($familia), 'UTF-8') : strtolower(trim($familia));
        $u = strtolower(trim($unidad));
        return preg_match('/^MO[-_. ]/', $ref) === 1
            || in_array($fam, ['mano de obra', 'servicio', 'servicios', 'mo'], true)
            || in_array($u, ['h', 'hr', 'hrs', 'hora', 'horas'], true);
    }
}

if (!function_exists('gtcat_reparar_servicios')) {
    /**
     * Una sola vez por instalación: las referencias que son claramente mano de obra (criterio
     * de gtcat_parece_servicio sobre referencia/familia) y que NUNCA han tenido existencias
     * —stock 0, sin movimientos de almacén y sin líneas de pedido a proveedor— quedan como
     * servicio. Antes la importación CSV no podía marcarlas y contaban como «Sin stock».
     * La marca `almacen.servicios_revisados` evita repetirlo si luego alguien las vuelve a
     * poner como producto a propósito.
     */
    function gtcat_reparar_servicios(PDO $pdo): void
    {
        try {
            $s = gt_settings_get($pdo);
            if ((int) ($s['almacen']['servicios_revisados'] ?? 0) === 1) {
                return;
            }
            $ids = $pdo->query("SELECT p.id FROM mod_gt_cat_piezas p
                WHERE p.es_servicio = 0 AND p.stock_actual = 0
                  AND (UPPER(p.referencia) LIKE 'MO-%' OR UPPER(p.referencia) LIKE 'MO.%' OR UPPER(p.referencia) LIKE 'MO %'
                       OR LOWER(COALESCE(p.familia, '')) IN ('mano de obra', 'servicio', 'servicios'))
                  AND NOT EXISTS (SELECT 1 FROM mod_gt_alm_movimientos m WHERE m.pieza_id = p.id)
                  AND NOT EXISTS (SELECT 1 FROM mod_gt_supplier_order_items i WHERE i.cat_pieza_id = p.id)")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if ($ids !== []) {
                $up = $pdo->prepare('UPDATE mod_gt_cat_piezas SET es_servicio = 1, stock_minimo = 0, stock_maximo = 0, updated_at = ? WHERE id = ? AND es_servicio = 0');
                foreach ($ids as $id) {
                    $up->execute([gtinv_now(), (int) $id]);
                }
            }
            // Sin fila de ajustes (instalación nueva) y nada que reparar: no se crea una solo
            // por la marca, para no congelar los valores por defecto del módulo.
            if ($ids === [] && (int) $pdo->query('SELECT COUNT(*) FROM mod_gt_settings')->fetchColumn() === 0) {
                return;
            }
            $s['almacen'] = array_merge(is_array($s['almacen'] ?? null) ? $s['almacen'] : [], ['servicios_revisados' => 1]);
            gt_settings_save($pdo, $s);
        } catch (Throwable $e) {
            error_log('[gestion_taller] gtcat_reparar_servicios: ' . $e->getMessage());
        }
    }
}

/* ------------------------------------------------------------------ */
/* Catálogo: opciones y lectura                                        */
/* ------------------------------------------------------------------ */

if (!function_exists('gtcat_unidades')) {
    /** Unidad => [etiqueta, decimales admitidos]. */
    function gtcat_unidades(): array
    {
        return [
            'ud' => ['Unidad', 0],
            'jgo' => ['Juego', 0],
            'par' => ['Par', 0],
            'l' => ['Litro', 2],
            'kg' => ['Kilo', 3],
            'm' => ['Metro', 2],
        ];
    }
}

if (!function_exists('gtcat_pieza')) {
    function gtcat_pieza(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $st = $pdo->prepare('SELECT p.*, s.name AS proveedor_nombre FROM mod_gt_cat_piezas p LEFT JOIN mod_gt_suppliers s ON s.id = p.proveedor_id WHERE p.id = ?');
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }
}

if (!function_exists('gtcat_familias')) {
    /** @return list<string> */
    function gtcat_familias(PDO $pdo): array
    {
        try {
            $rows = $pdo->query("SELECT DISTINCT familia FROM mod_gt_cat_piezas WHERE familia IS NOT NULL AND familia <> '' ORDER BY familia")->fetchAll(PDO::FETCH_COLUMN);
            return array_map('strval', $rows ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gtcat_marcas')) {
    /** @return list<string> */
    function gtcat_marcas(PDO $pdo): array
    {
        try {
            $rows = $pdo->query("SELECT DISTINCT marca FROM mod_gt_cat_piezas WHERE marca IS NOT NULL AND marca <> '' ORDER BY marca")->fetchAll(PDO::FETCH_COLUMN);
            return array_map('strval', $rows ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gtcat_opciones')) {
    /**
     * Piezas activas para los desplegables (orden, pedidos, devoluciones).
     * @return list<array{id:int,referencia:string,nombre:string,pvp:float,coste:float,stock:float,es_servicio:int,unidad:string}>
     */
    function gtcat_opciones(PDO $pdo, int $limite = 2000): array
    {
        try {
            $st = $pdo->prepare('SELECT id, referencia, nombre, marca, pvp, coste, coste_medio, ultimo_coste, stock_actual, es_servicio, unidad, proveedor_id, ref_proveedor, tipos_vehiculo FROM mod_gt_cat_piezas WHERE activo = 1 ORDER BY nombre ASC LIMIT ' . max(1, $limite));
            $st->execute();
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gtcat_coste_referencia')) {
    /** Coste de compra razonable de una pieza: tarifa del proveedor › último coste › coste de ficha. */
    function gtcat_coste_referencia(PDO $pdo, array $pieza, int $supplierId = 0): float
    {
        if ($supplierId > 0) {
            $st = $pdo->prepare('SELECT coste FROM mod_gt_cat_precios WHERE pieza_id = ? AND supplier_id = ?');
            $st->execute([(int) $pieza['id'], $supplierId]);
            $c = $st->fetchColumn();
            if ($c !== false && (float) $c > 0) {
                return (float) $c;
            }
        }
        foreach (['ultimo_coste', 'coste', 'coste_medio'] as $k) {
            if ((float) ($pieza[$k] ?? 0) > 0) {
                return (float) $pieza[$k];
            }
        }
        return 0.0;
    }
}

if (!function_exists('gtcat_comprometido')) {
    /**
     * Unidades de cada pieza apartadas en órdenes abiertas y todavía no
     * montadas (solo piezas «de almacén»; las pedidas para la orden no cuentan).
     * @param list<int> $ids
     * @return array<int,float>
     */
    function gtcat_comprometido(PDO $pdo, array $ids = []): array
    {
        $where = '';
        $params = [];
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids !== []) {
            $where = ' AND p.cat_pieza_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = $ids;
        }
        $st = $pdo->prepare("SELECT p.cat_pieza_id, SUM(p.quantity) AS q
            FROM mod_gt_parts_used p INNER JOIN mod_gt_work_orders o ON o.id = p.work_order_id
            WHERE p.cat_pieza_id IS NOT NULL AND COALESCE(p.supply_status, 'stock') IN ('stock', 'received')
              AND COALESCE(p.alm_origen, 'stock') = 'stock' AND o.status <> 'entregado'" . $where . '
            GROUP BY p.cat_pieza_id');
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(int) $r['cat_pieza_id']] = (float) $r['q'];
        }
        return $out;
    }
}

if (!function_exists('gtcat_en_pedido')) {
    /**
     * Unidades de reposición pedidas a proveedor y pendientes de recibir
     * (pedidos en borrador, enviados o parciales).
     * @return array<int,float>
     */
    function gtcat_en_pedido(PDO $pdo): array
    {
        $st = $pdo->query("SELECT i.cat_pieza_id, SUM(i.quantity - COALESCE(i.cantidad_recibida, 0)) AS q
            FROM mod_gt_supplier_order_items i INNER JOIN mod_gt_supplier_orders o ON o.id = i.supplier_order_id
            WHERE i.cat_pieza_id IS NOT NULL AND COALESCE(i.part_id, 0) = 0 AND o.status IN ('draft', 'sent', 'partial')
            GROUP BY i.cat_pieza_id");
        $out = [];
        foreach ($st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $r) {
            $out[(int) $r['cat_pieza_id']] = max(0.0, (float) $r['q']);
        }
        return $out;
    }
}

if (!function_exists('gtcat_listado')) {
    /**
     * Listado filtrado del catálogo con KPIs.
     * Filtros: q (ref, nombre, marca, código de barras, ref. proveedor, compatibilidad),
     * familia, tipo (producto|servicio), estado (activas|inactivas|todas), stock (bajo|sin|con).
     */
    function gtcat_listado(PDO $pdo, array $f, int $pagina = 1, int $porPagina = 50): array
    {
        $where = ['1 = 1'];
        $p = [];
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(p.referencia LIKE :q1 OR p.nombre LIKE :q2 OR p.marca LIKE :q3 OR p.codigo_barras = :q4 OR p.ref_proveedor LIKE :q5 OR p.compatibilidad LIKE :q6)';
            $like = '%' . $q . '%';
            $p += [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $q, ':q5' => $like, ':q6' => $like];
        }
        if (($f['familia'] ?? '') !== '') {
            $where[] = 'p.familia = :familia';
            $p[':familia'] = (string) $f['familia'];
        }
        if (($f['tipo'] ?? '') === 'servicio') {
            $where[] = 'p.es_servicio = 1';
        } elseif (($f['tipo'] ?? '') === 'producto') {
            $where[] = 'p.es_servicio = 0';
        }
        $estado = (string) ($f['estado'] ?? 'activas');
        if ($estado === 'activas') {
            $where[] = 'p.activo = 1';
        } elseif ($estado === 'inactivas') {
            $where[] = 'p.activo = 0';
        }
        $stock = (string) ($f['stock'] ?? '');
        if ($stock === 'bajo') {
            $where[] = 'p.es_servicio = 0 AND p.stock_minimo > 0 AND p.stock_actual <= p.stock_minimo';
        } elseif ($stock === 'sin') {
            $where[] = 'p.es_servicio = 0 AND p.stock_actual <= 0';
        } elseif ($stock === 'con') {
            $where[] = 'p.es_servicio = 0 AND p.stock_actual > 0';
        }
        $w = implode(' AND ', $where);
        $c = $pdo->prepare('SELECT COUNT(*) FROM mod_gt_cat_piezas p WHERE ' . $w);
        $c->execute($p);
        $total = (int) $c->fetchColumn();
        $st = $pdo->prepare('SELECT p.*, s.name AS proveedor_nombre FROM mod_gt_cat_piezas p LEFT JOIN mod_gt_suppliers s ON s.id = p.proveedor_id WHERE ' . $w
            . ' ORDER BY p.nombre ASC LIMIT ' . max(1, $porPagina) . ' OFFSET ' . max(0, ($pagina - 1) * $porPagina));
        $st->execute($p);
        $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $comp = gtcat_comprometido($pdo, array_column($filas, 'id'));
        foreach ($filas as &$r) {
            $r['comprometido'] = $comp[(int) $r['id']] ?? 0.0;
        }
        unset($r);
        $k = $pdo->query("SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN es_servicio = 0 THEN 1 ELSE 0 END) AS productos,
                SUM(CASE WHEN es_servicio = 0 AND stock_minimo > 0 AND stock_actual <= stock_minimo THEN 1 ELSE 0 END) AS bajo,
                SUM(CASE WHEN es_servicio = 0 AND stock_actual <= 0 THEN 1 ELSE 0 END) AS sin,
                SUM(CASE WHEN es_servicio = 0 AND stock_actual > 0 THEN stock_actual * coste_medio ELSE 0 END) AS valor
            FROM mod_gt_cat_piezas WHERE activo = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['filas' => $filas, 'total' => $total, 'kpis' => [
            'total' => (int) ($k['total'] ?? 0),
            'productos' => (int) ($k['productos'] ?? 0),
            'bajo' => (int) ($k['bajo'] ?? 0),
            'sin' => (int) ($k['sin'] ?? 0),
            'valor' => (float) ($k['valor'] ?? 0),
        ]];
    }
}

if (!function_exists('gtcat_precios')) {
    /** Tarifas de proveedor de una pieza, la más barata primero. */
    function gtcat_precios(PDO $pdo, int $piezaId): array
    {
        $st = $pdo->prepare('SELECT c.*, s.name AS proveedor, s.plazo_entrega_dias FROM mod_gt_cat_precios c INNER JOIN mod_gt_suppliers s ON s.id = c.supplier_id WHERE c.pieza_id = ? ORDER BY c.coste ASC, s.name ASC');
        $st->execute([$piezaId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtcat_usos')) {
    /** Órdenes en las que se ha usado la pieza (últimas primero). */
    function gtcat_usos(PDO $pdo, int $piezaId, int $limite = 100): array
    {
        $st = $pdo->prepare('SELECT p.id, p.work_order_id, p.quantity, p.unit_price, p.supply_status, p.alm_descontado, p.created_at, o.public_code, o.status, v.plate, c.name AS cliente
            FROM mod_gt_parts_used p
            INNER JOIN mod_gt_work_orders o ON o.id = p.work_order_id
            LEFT JOIN mod_gt_vehicles v ON v.id = o.vehicle_id
            LEFT JOIN clients c ON c.id = o.client_id
            WHERE p.cat_pieza_id = ? ORDER BY p.id DESC LIMIT ' . max(1, $limite));
        $st->execute([$piezaId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

if (!function_exists('gtcat_buscar_por_ref_o_nombre')) {
    /** Pieza activa por referencia exacta o, si no, por nombre exacto (trabajos habituales). */
    function gtcat_buscar_por_ref_o_nombre(PDO $pdo, string $ref, string $nombre): ?array
    {
        if ($ref !== '') {
            $st = $pdo->prepare('SELECT * FROM mod_gt_cat_piezas WHERE activo = 1 AND (referencia = ? OR ref_proveedor = ?) ORDER BY id LIMIT 1');
            $st->execute([$ref, $ref]);
            if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                return $r;
            }
        }
        if ($nombre !== '') {
            $st = $pdo->prepare('SELECT * FROM mod_gt_cat_piezas WHERE activo = 1 AND LOWER(nombre) = LOWER(?) ORDER BY id LIMIT 1');
            $st->execute([$nombre]);
            if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                return $r;
            }
        }
        return null;
    }
}

if (!function_exists('gtcat_siguiente_referencia')) {
    function gtcat_siguiente_referencia(PDO $pdo): string
    {
        $n = (int) $pdo->query('SELECT COUNT(*) FROM mod_gt_cat_piezas')->fetchColumn() + 1;
        do {
            $ref = 'P-' . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
            $st = $pdo->prepare('SELECT 1 FROM mod_gt_cat_piezas WHERE referencia = ?');
            $st->execute([$ref]);
            $n++;
        } while ($st->fetchColumn());
        return $ref;
    }
}

if (!function_exists('gtcat_pvp_desde_margen')) {
    /** PVP = coste × (1 + margen %). El margen se aplica sobre el coste. */
    function gtcat_pvp_desde_margen(float $coste, float $margen): float
    {
        return round($coste * (1 + $margen / 100), 2);
    }
}

if (!function_exists('gtcat_compatible')) {
    /** ¿La pieza vale para este tipo de vehículo? Sin tipos marcados vale para todos. */
    function gtcat_compatible(array $pieza, ?string $tipo): bool
    {
        $tipos = array_filter(array_map('trim', explode(',', (string) ($pieza['tipos_vehiculo'] ?? ''))));
        return $tipos === [] || $tipo === null || in_array($tipo, $tipos, true);
    }
}
