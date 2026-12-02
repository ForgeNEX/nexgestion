<?php
/**
 * NEX Obras · gob_presupuestos/lib.php — catálogos del dominio + MOTOR de
 * precios (cascada tarifa→catálogo→histórico→banco→manual, nada inventado) y
 * orquestador gobp_presupuesto_aceptar con degradación por módulos (obras/compras
 * /seguimientos opcionales vía gob_table_exists). Troceo de engine.php del monolito.
 */

require_once __DIR__ . '/../gob_base/lib.php';

if (defined('GOB_PRESUPUESTOS_LIB')) return;
define('GOB_PRESUPUESTOS_LIB', 1);

function gobp_estados_presupuesto(): array {
    return gob_catalog('presupuestos.estados', [
        'borrador'             => ['label' => 'Borrador',              'color' => 'slate'],
        'pendiente_aprobacion' => ['label' => 'Pendiente de aprobación','color' => 'amber'],
        'enviado'              => ['label' => 'Enviado',                'color' => 'blue'],
        'aceptado'             => ['label' => 'Aceptado',               'color' => 'emerald'],
        'rechazado'            => ['label' => 'Rechazado',              'color' => 'red'],
        'caducado'             => ['label' => 'Caducado',               'color' => 'orange'],
    ]);
}

/**
 * ¿Está activo el flujo de aprobación interna antes de enviar al cliente?
 * Ajuste gob_settings 'gobp_flujo_aprobacion' (1/0). Por defecto activo, para
 * que la funcionalidad sea visible; se desactiva poniendo el valor a '0'.
 */
function gobp_flujo_aprobacion_activo(): bool {
    return (string)gob_setting_get('gobp_flujo_aprobacion', '1') === '1';
}

/** Columnas aprobado_por/aprobado_at: añadidas de forma idempotente para instalaciones
 * previas a esta versión (instalaciones nuevas ya las traen en install.*.sql). */
function gobp_aprobacion_ensure_schema(PDO $pdo): void {
    try {
        if (!gob_column_exists($pdo, 'gob_presupuestos', 'aprobado_por')) {
            $pdo->exec('ALTER TABLE gob_presupuestos ADD COLUMN aprobado_por INTEGER');
        }
        if (!gob_column_exists($pdo, 'gob_presupuestos', 'aprobado_at')) {
            $tipo = gob_is_mysql($pdo) ? 'DATETIME' : 'TEXT';
            $pdo->exec('ALTER TABLE gob_presupuestos ADD COLUMN aprobado_at ' . $tipo);
        }
    } catch (Throwable $e) {}
}

/**
 * Columna gob_plantillas.favorita (0/1): añadida de forma idempotente para
 * instalaciones anteriores a esta versión (las nuevas ya la traen en
 * install.*.sql). Marcar una plantilla como favorita la sube al principio del
 * listado y del selector del asistente.
 */
function gobp_plantillas_ensure_schema(PDO $pdo): void {
    try {
        if (!gob_table_exists($pdo, 'gob_plantillas')) return;
        if (!gob_column_exists($pdo, 'gob_plantillas', 'favorita')) {
            $tipo = gob_is_mysql($pdo) ? 'TINYINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
            $pdo->exec('ALTER TABLE gob_plantillas ADD COLUMN favorita ' . $tipo);
        }
    } catch (Throwable $e) {}
}

/**
 * Columna `superficie_m2` sobre gob_presupuestos: en el preview la añade
 * install.sqlite.sql directamente, pero en instalaciones ya existentes en
 * producción (módulo instalado antes de esta feature) nadie ejecuta el ALTER
 * — idempotente, mismo patrón que gob_clients_ensure_columns().
 */
function gobp_presupuestos_ensure_columns(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (!gob_table_exists($pdo, 'gob_presupuestos')) return;
        if (!gob_column_exists($pdo, 'gob_presupuestos', 'superficie_m2')) {
            $tipo = gob_is_mysql($pdo) ? 'DECIMAL(14,2) NULL' : 'REAL';
            $pdo->exec('ALTER TABLE gob_presupuestos ADD COLUMN superficie_m2 ' . $tipo);
        }
    } catch (Throwable $e) {}
}

/** ORDER BY del listado de plantillas: favoritas primero (si la columna existe). */
function gobp_plantillas_order_by(PDO $pdo): string {
    return gob_column_exists($pdo, 'gob_plantillas', 'favorita') ? 'favorita DESC, nombre' : 'nombre';
}

/**
 * Linaje completo de versiones de un presupuesto (cadena por parent_id) con el
 * salto de PEM/PEC respecto de la versión anterior. Lo usan el histórico visual
 * del detalle y el PDF de la comparativa — misma verdad en pantalla y en papel.
 * Devuelve filas con: id, numero, version, estado, pem, pec, created_at,
 * delta_pec, delta_pec_pct, delta_pem (null en la primera versión).
 */
function gobp_versiones_linaje(PDO $pdo, int $id): array {
    $pre = gob_fetch('gob_presupuestos', $id);
    if (!$pre) return [];

    // Subir hasta la raíz del linaje
    $raizId = (int)$pre['id'];
    $cur = $pre;
    $guard = 0;
    while (!empty($cur['parent_id']) && $guard++ < 50) {
        $prv = gob_fetch('gob_presupuestos', (int)$cur['parent_id']);
        if (!$prv) break;
        $raizId = (int)$prv['id'];
        $cur = $prv;
    }

    // Bajar recogiendo toda la descendencia (no solo los hijos directos)
    $ids = [$raizId];
    $frontera = [$raizId];
    $guard = 0;
    while ($frontera && $guard++ < 50) {
        $in = implode(',', array_map('intval', $frontera));
        $st = $pdo->query('SELECT id FROM gob_presupuestos WHERE parent_id IN (' . $in . ')');
        $hijos = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hid = (int)$r['id'];
            if (!in_array($hid, $ids, true)) { $ids[] = $hid; $hijos[] = $hid; }
        }
        $frontera = $hijos;
    }

    $in = implode(',', array_map('intval', $ids));
    $rows = $pdo->query('SELECT id, numero, version, estado, pem, pec, created_at
                           FROM gob_presupuestos WHERE id IN (' . $in . ') ORDER BY version, id')->fetchAll(PDO::FETCH_ASSOC);

    $out = []; $prevPec = null; $prevPem = null;
    foreach ($rows as $r) {
        $pec = round((float)$r['pec'], 2);
        $pem = round((float)$r['pem'], 2);
        $r['pem'] = $pem;
        $r['pec'] = $pec;
        $r['delta_pec']     = $prevPec === null ? null : round($pec - $prevPec, 2);
        $r['delta_pem']     = $prevPem === null ? null : round($pem - $prevPem, 2);
        $r['delta_pec_pct'] = ($prevPec === null || $prevPec <= 0) ? null : round(($pec - $prevPec) / $prevPec * 100, 1);
        $out[] = $r;
        $prevPec = $pec; $prevPem = $pem;
    }
    return $out;
}

/**
 * Presupuestos comparables (mismo tipo de obra, PEC > 0) para la comparativa
 * "presupuestos similares". Nada inventado: si no hay histórico, lista vacía.
 */
function gobp_presupuestos_similares(PDO $pdo, array $pre, int $limite = 10): array {
    $st = $pdo->prepare('SELECT id, numero, estado, pem, pec, created_at, client_id
                           FROM gob_presupuestos
                          WHERE tipo_obra = ? AND pec > 0 AND id <> ?
                          ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limite));
    $st->execute([(string)($pre['tipo_obra'] ?? ''), (int)($pre['id'] ?? 0)]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function gobp_origenes_presupuesto(): array {
    return gob_catalog('presupuestos.origenes', [
        'manual'    => ['label' => 'Manual',               'color' => 'slate',  'icon' => 'pencil'],
        'memoria'   => ['label' => 'Memoria de calidades', 'color' => 'violet', 'icon' => 'file-text'],
        'historial' => ['label' => 'Historial',            'color' => 'indigo', 'icon' => 'history'],
        'plantilla' => ['label' => 'Plantilla',            'color' => 'sky',    'icon' => 'layout-template'],
    ]);
}

function gobp_unidades(): array {
    return gob_catalog('presupuestos.unidades', [
        'm2' => ['label' => 'm²'],
        'm3' => ['label' => 'm³'],
        'ml' => ['label' => 'm lineal'],
        'ud' => ['label' => 'unidad'],
        'h'  => ['label' => 'hora'],
        'kg' => ['label' => 'kg'],
        'pa' => ['label' => 'partida alzada'],
    ]);
}

function gobp_fuentes_precio(): array {
    return [
        'proveedor' => ['label' => 'Tarifa proveedor', 'color' => 'indigo', 'icon' => 'truck'],
        'rrhh'      => ['label' => 'Coste RRHH real',  'color' => 'violet', 'icon' => 'hard-hat'],
        'catalogo'  => ['label' => 'Catálogo propio',  'color' => 'sky',    'icon' => 'book-open'],
        'historial' => ['label' => 'Histórico',        'color' => 'teal',   'icon' => 'history'],
        'banco'     => ['label' => 'Banco de precios', 'color' => 'amber',  'icon' => 'database'],
        'manual'    => ['label' => 'Manual',           'color' => 'slate',  'icon' => 'pencil'],
    ];
}

function gobp_fuentes_banco(): array {
    return gob_catalog('presupuestos.fuentes_banco', [
        'propio' => ['label' => 'Propio', 'color' => 'emerald'],
        'bc3'    => ['label' => 'BC3',    'color' => 'indigo'],
        'fiebdc' => ['label' => 'FIEBDC', 'color' => 'violet'],
        'preoc'  => ['label' => 'PREOC',  'color' => 'orange'],
    ]);
}

/**
 * Precios orientativos €/m², agregados por ubicación (clients.zona) y tipo de
 * obra, a partir de TODOS los presupuestos anteriores que llevan superficie_m2
 * informada (PEC / superficie_m2). Fuente propia real, no estimación de IA.
 * Solo agrupa filas con >=1 presupuesto; sin datos suficientes, la lista sale vacía
 * (no se inventan precios). Requiere gobp_presupuestos_ensure_columns() y
 * gob_clients_ensure_columns() ya ejecutadas antes de llamar a esto.
 * @return array<int, array{zona:string, tipo_obra:string, n:int, min:float, avg:float, max:float}>
 */
function gobp_precios_m2_por_ubicacion(PDO $pdo): array {
    if (!gob_column_exists($pdo, 'gob_presupuestos', 'superficie_m2')) return [];
    if (!gob_column_exists($pdo, 'clients', 'zona')) return [];
    $sql = "SELECT
                COALESCE(NULLIF(TRIM(c.zona), ''), 'Sin ubicación') AS zona,
                p.tipo_obra AS tipo_obra,
                COUNT(*) AS n,
                MIN(p.pec / p.superficie_m2) AS min_eur_m2,
                AVG(p.pec / p.superficie_m2) AS avg_eur_m2,
                MAX(p.pec / p.superficie_m2) AS max_eur_m2
            FROM gob_presupuestos p
            JOIN clients c ON c.id = p.client_id
            WHERE p.superficie_m2 > 0 AND p.pec > 0
            GROUP BY zona, p.tipo_obra
            ORDER BY zona ASC, n DESC";
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['n'] = (int)$r['n'];
        $r['min'] = round((float)$r['min_eur_m2'], 2);
        $r['avg'] = round((float)$r['avg_eur_m2'], 2);
        $r['max'] = round((float)$r['max_eur_m2'], 2);
        unset($r['min_eur_m2'], $r['avg_eur_m2'], $r['max_eur_m2']);
    }
    unset($r);
    return $rows;
}

if (!function_exists('gobp_engine_tipo_obra_label')) {
    /** Etiqueta legible del enum tipo_obra/tipo_proyecto (uso interno del motor). */
    function gobp_engine_tipo_obra_label(?string $tipo): string
    {
        $map = [
            'reforma_integral' => 'Reforma integral',
            'bano'             => 'Baño',
            'cocina'           => 'Cocina',
            'obra_nueva'       => 'Obra nueva',
            'local'            => 'Local comercial',
            'rehabilitacion'   => 'Rehabilitación',
            'fachada'          => 'Fachada',
            'otro'             => 'Otro',
        ];
        $tipo = (string)$tipo;
        return $map[$tipo] ?? ucfirst(str_replace('_', ' ', $tipo));
    }
}


function gobp_precio_material(PDO $pdo, ?int $materialId, ?string $codigo = null, ?string $descripcion = null): array
{
    $codigo      = trim((string)$codigo);
    $descripcion = trim((string)$descripcion);

    $hayCompras = gob_table_exists($pdo, 'gob_materiales') && gob_table_exists($pdo, 'gob_tarifas');
    if (!$hayCompras) {
        $materialId = null; // sin módulo Compras: cascada sigue por catálogo/histórico/banco
    }
    if ($materialId) {
        // Completar codigo/descripcion desde la ficha para las fuentes de respaldo
        $st = $pdo->prepare('SELECT codigo, nombre FROM gob_materiales WHERE id = ?');
        $st->execute([$materialId]);
        if ($mat = $st->fetch(PDO::FETCH_ASSOC)) {
            if ($codigo === '')      $codigo = (string)$mat['codigo'];
            if ($descripcion === '') $descripcion = (string)$mat['nombre'];
        } else {
            $materialId = null; // id huérfano: seguir con codigo/descripcion
        }
    } elseif ($hayCompras) {
        // Sin id: localizar el material por código exacto o nombre parecido
        if ($codigo !== '') {
            $st = $pdo->prepare('SELECT id FROM gob_materiales WHERE codigo = ? LIMIT 1');
            $st->execute([$codigo]);
            $materialId = (int)$st->fetchColumn() ?: null;
        }
        if (!$materialId && $descripcion !== '') {
            $st = $pdo->prepare('SELECT id FROM gob_materiales WHERE nombre LIKE ? LIMIT 1');
            $st->execute(['%' . $descripcion . '%']);
            $materialId = (int)$st->fetchColumn() ?: null;
        }
    }

    // a) Tarifas de proveedor: la preferida gana siempre; si no hay preferida,
    //    la más barata actualizada en los últimos 12 meses (una tarifa vieja ya
    //    no es un precio real de compra). Tarifas a 0 = sin dato, se ignoran.
    if ($materialId) {
        $st = $pdo->prepare('SELECT t.precio, t.proveedor_id, t.fecha_actualizacion, p.nombre AS proveedor
                               FROM gob_tarifas t JOIN gob_proveedores p ON p.id = t.proveedor_id
                              WHERE t.material_id = ? AND t.preferido = 1 AND t.precio > 0
                              ORDER BY t.fecha_actualizacion DESC LIMIT 1');
        $st->execute([$materialId]);
        $tarifa = $st->fetch(PDO::FETCH_ASSOC);
        if (!$tarifa) {
            $st = $pdo->prepare("SELECT t.precio, t.proveedor_id, t.fecha_actualizacion, p.nombre AS proveedor
                                   FROM gob_tarifas t JOIN gob_proveedores p ON p.id = t.proveedor_id
                                  WHERE t.material_id = ? AND t.precio > 0
                                    AND date(t.fecha_actualizacion) >= " . gob_sql_date_add_months($pdo, -12) . "
                                  ORDER BY t.precio ASC LIMIT 1");
            $st->execute([$materialId]);
            $tarifa = $st->fetch(PDO::FETCH_ASSOC);
        }
        if ($tarifa) {
            return [
                'precio'       => round((float)$tarifa['precio'], 2),
                'fuente'       => 'proveedor',
                'proveedor_id' => (int)$tarifa['proveedor_id'],
                'detalle'      => 'Tarifa ' . $tarifa['proveedor'] . ' (' . gob_date_es(substr((string)$tarifa['fecha_actualizacion'], 0, 10)) . ')',
            ];
        }
    }

    // b) Catálogo propio: código exacto primero, descripción parecida después
    $cat = null;
    if ($codigo !== '') {
        $st = $pdo->prepare('SELECT codigo, precio FROM gob_catalogo WHERE codigo = ? AND precio > 0 LIMIT 1');
        $st->execute([$codigo]);
        $cat = $st->fetch(PDO::FETCH_ASSOC);
    }
    if (!$cat && $descripcion !== '') {
        $st = $pdo->prepare('SELECT codigo, precio FROM gob_catalogo WHERE descripcion LIKE ? AND precio > 0 LIMIT 1');
        $st->execute(['%' . $descripcion . '%']);
        $cat = $st->fetch(PDO::FETCH_ASSOC);
    }
    if ($cat) {
        return [
            'precio'       => round((float)$cat['precio'], 2),
            'fuente'       => 'catalogo',
            'proveedor_id' => null,
            'detalle'      => 'Catálogo propio (' . $cat['codigo'] . ')',
        ];
    }

    // c) Histórico: media de lo que costó realmente en presupuestos ACEPTADOS
    //    (solo precios > 0: un 0 histórico es ausencia de dato, no un precio)
    $hist = null;
    if ($codigo !== '') {
        $st = $pdo->prepare("SELECT AVG(pa.precio_material) AS media, COUNT(DISTINCT pa.presupuesto_id) AS n
                               FROM gob_presupuesto_partidas pa
                               JOIN gob_presupuestos pr ON pr.id = pa.presupuesto_id
                              WHERE pr.estado = 'aceptado' AND pa.precio_material > 0 AND pa.codigo = ?");
        $st->execute([$codigo]);
        $hist = $st->fetch(PDO::FETCH_ASSOC);
        if (!$hist || (int)$hist['n'] === 0) $hist = null;
    }
    if (!$hist && $descripcion !== '') {
        $st = $pdo->prepare("SELECT AVG(pa.precio_material) AS media, COUNT(DISTINCT pa.presupuesto_id) AS n
                               FROM gob_presupuesto_partidas pa
                               JOIN gob_presupuestos pr ON pr.id = pa.presupuesto_id
                              WHERE pr.estado = 'aceptado' AND pa.precio_material > 0 AND pa.descripcion LIKE ?");
        $st->execute(['%' . $descripcion . '%']);
        $hist = $st->fetch(PDO::FETCH_ASSOC);
        if (!$hist || (int)$hist['n'] === 0) $hist = null;
    }
    if ($hist) {
        return [
            'precio'       => round((float)$hist['media'], 2),
            'fuente'       => 'historial',
            'proveedor_id' => null,
            'detalle'      => 'Media de ' . (int)$hist['n'] . ' obras',
        ];
    }

    // d) Banco de precios externo (BC3/FIEBDC/PREOC importados o banco propio)
    $ban = null;
    if ($codigo !== '') {
        $st = $pdo->prepare('SELECT precio_base, fuente FROM gob_precios WHERE codigo = ? AND precio_base > 0 ORDER BY updated_at DESC LIMIT 1');
        $st->execute([$codigo]);
        $ban = $st->fetch(PDO::FETCH_ASSOC);
    }
    if (!$ban && $descripcion !== '') {
        $st = $pdo->prepare('SELECT precio_base, fuente FROM gob_precios WHERE descripcion LIKE ? AND precio_base > 0 ORDER BY updated_at DESC LIMIT 1');
        $st->execute(['%' . $descripcion . '%']);
        $ban = $st->fetch(PDO::FETCH_ASSOC);
    }
    if ($ban) {
        return [
            'precio'       => round((float)$ban['precio_base'], 2),
            'fuente'       => 'banco',
            'proveedor_id' => null,
            'detalle'      => 'Banco de precios (' . $ban['fuente'] . ')',
        ];
    }

    // e) Sin dato real: precio 0 y fuente manual — jamás un número mágico
    return ['precio' => 0.0, 'fuente' => 'manual', 'proveedor_id' => null, 'detalle' => 'Sin dato real — introducir a mano'];
}

/**
 * Precio del Banco de precios (gob_precios) para un código/descripción, o null si no
 * hay dato real. Usado por "Verificar desviaciones" del detalle de presupuesto
 * (comparación puntual, bajo demanda — no confundir con la cascada completa de
 * gobp_precio_material, que antepone tarifa/catálogo/histórico al banco).
 */
function gobp_precio_banco(PDO $pdo, string $codigo, string $descripcion): ?array {
    $codigo = trim($codigo); $descripcion = trim($descripcion);
    $ban = null;
    if ($codigo !== '') {
        $st = $pdo->prepare('SELECT precio_base, fuente FROM gob_precios WHERE codigo = ? AND precio_base > 0 ORDER BY updated_at DESC LIMIT 1');
        $st->execute([$codigo]);
        $ban = $st->fetch(PDO::FETCH_ASSOC);
    }
    if (!$ban && $descripcion !== '') {
        $st = $pdo->prepare('SELECT precio_base, fuente FROM gob_precios WHERE descripcion LIKE ? AND precio_base > 0 ORDER BY updated_at DESC LIMIT 1');
        $st->execute(['%' . $descripcion . '%']);
        $ban = $st->fetch(PDO::FETCH_ASSOC);
    }
    if (!$ban) return null;
    return ['precio' => round((float)$ban['precio_base'], 2), 'fuente' => (string)$ban['fuente']];
}

/**
 * Umbral (%) de desviación de partida vs. banco de precios para el botón
 * "Verificar desviaciones". Se reutiliza el ajuste genérico gob_umbral_desviacion
 * (mismo % que usa Control financiero de gob_obras para baseline vs. coste real)
 * salvo que se configure uno específico gob_umbral_desviacion_partidas.
 */
function gobp_umbral_desviacion_partidas(): float {
    $especifico = gob_setting_get('gob_umbral_desviacion_partidas', null);
    if ($especifico !== null && $especifico !== '') return (float)$especifico;
    return (float)gob_setting_get('gob_umbral_desviacion', 10);
}

// ═══════════════════════════════════════════════════════════════════════════
// HISTÓRICO DE EVOLUCIÓN DE PRECIOS DEL BANCO (gob_banco_precios_historico) —
// tabla propia de este módulo; se crea perezosamente si una instalación previa
// a esta versión aún no la tiene (idempotente, igual que el resto de la suite).
// ═══════════════════════════════════════════════════════════════════════════
function gobp_historico_ensure_schema(PDO $pdo): bool {
    if (gob_table_exists($pdo, 'gob_banco_precios_historico')) return true;
    try {
        if (gob_is_mysql($pdo)) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS gob_banco_precios_historico (
                id INT AUTO_INCREMENT PRIMARY KEY,
                item_id INT NOT NULL,
                precio_anterior DECIMAL(12,2) NOT NULL DEFAULT 0,
                precio_nuevo DECIMAL(12,2) NOT NULL DEFAULT 0,
                fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                origen VARCHAR(20) NOT NULL DEFAULT 'edicion',
                KEY idx_gbph_item (item_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS gob_banco_precios_historico (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                item_id INTEGER NOT NULL,
                precio_anterior REAL NOT NULL DEFAULT 0,
                precio_nuevo REAL NOT NULL DEFAULT 0,
                fecha TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                origen TEXT NOT NULL DEFAULT 'edicion'
            )");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_gbph_item ON gob_banco_precios_historico(item_id)');
        }
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** Registra un cambio de precio del banco si de verdad cambió (>= 0.005 de diferencia). */
function gobp_historico_registrar(PDO $pdo, int $itemId, float $anterior, float $nuevo, string $origen = 'edicion'): void {
    if (abs($nuevo - $anterior) < 0.005) return;
    if (!gobp_historico_ensure_schema($pdo)) return;
    try {
        $pdo->prepare('INSERT INTO gob_banco_precios_historico (item_id, precio_anterior, precio_nuevo, origen) VALUES (?,?,?,?)')
            ->execute([$itemId, round($anterior, 2), round($nuevo, 2), $origen]);
    } catch (Throwable $e) {}
}

function gobp_consolidar_partida(PDO $pdo, array $partida): array
{
    $cambios  = [];
    $oldMat   = round((float)($partida['precio_material'] ?? 0), 2);
    $oldMo    = round((float)($partida['precio_mano_obra'] ?? 0), 2);
    $ind      = round((float)($partida['precio_indirecto'] ?? 0), 2);
    $cantidad = (float)($partida['cantidad'] ?? 1);

    // ── Material: cascada de fuentes reales ──
    $matId = (isset($partida['material_id']) && $partida['material_id'] !== null && $partida['material_id'] !== '')
        ? (int)$partida['material_id'] : null;
    $res    = gobp_precio_material($pdo, $matId, (string)($partida['codigo'] ?? ''), (string)($partida['descripcion'] ?? ''));
    $newMat = $oldMat;
    if ($res['fuente'] !== 'manual') {
        $newMat = round((float)$res['precio'], 2);
        // El proveedor elegido es el de la fuente; si el precio viene de catálogo/
        // histórico/banco no hay proveedor asociado y se limpia el anterior.
        $partida['proveedor_id'] = $res['proveedor_id'];
    }
    $cambioMat = abs($newMat - $oldMat) >= 0.005;
    if ($cambioMat) {
        $cambios[] = 'material: ' . gob_money($oldMat) . ' → ' . gob_money($newMat) . ' (' . $res['fuente'] . ')';
    }
    $partida['precio_material'] = $newMat;

    // ── Mano de obra: horas de rendimiento × coste/hora de la categoría ──
    $newMo = $oldMo;
    $horas = (float)($partida['horas_mo'] ?? 0);
    if ($horas > 0) {
        $ch = gob_coste_hora($pdo, (string)($partida['categoria_mo'] ?? ''));
        if ($ch['fuente'] !== 'manual') { // sin dato de RRHH no se toca el valor manual
            $newMo = round($horas * (float)$ch['coste'], 2);
        }
    }
    $cambioMo = abs($newMo - $oldMo) >= 0.005;
    if ($cambioMo) {
        $cambios[] = 'mano de obra: ' . gob_money($oldMo) . ' → ' . gob_money($newMo) . ' (rrhh)';
    }
    $partida['precio_mano_obra'] = $newMo;

    // ── Fuente resultante: la del material; si SOLO cambió la MO, 'rrhh' ──
    $partida['fuente_precio'] = $partida['fuente_precio'] ?? 'manual';
    if ($res['fuente'] !== 'manual') {
        $partida['fuente_precio'] = $res['fuente'];
    }
    if (!$cambioMat && $cambioMo) {
        $partida['fuente_precio'] = 'rrhh';
    }

    // ── Totales de la partida ──
    $partida['precio_unitario'] = round($newMat + $newMo + $ind, 2);
    $partida['importe']         = round($cantidad * $partida['precio_unitario'], 2);
    $partida['_cambios']        = $cambios;
    return $partida;
}

function gobp_calc_totales(float $pem, float $ggPct, float $biPct, float $indPct, float $margenPct): array
{
    $pem    = round($pem, 2);
    $gg     = round($pem * $ggPct / 100, 2);
    $bi     = round($pem * $biPct / 100, 2);
    $ind    = round($pem * $indPct / 100, 2);
    $margen = round($pem * $margenPct / 100, 2);
    $pec    = round($pem + $gg + $bi + $ind + $margen, 2);
    return ['pem' => $pem, 'gg' => $gg, 'bi' => $bi, 'indirectos' => $ind, 'margen' => $margen, 'pec' => $pec];
}

function gobp_recalc_presupuesto(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT * FROM gob_presupuestos WHERE id = ?');
    $st->execute([$id]);
    $pre = $st->fetch(PDO::FETCH_ASSOC);
    if (!$pre) return gobp_calc_totales(0, 0, 0, 0, 0); // presupuesto inexistente → todo a 0

    $st = $pdo->prepare('SELECT id, cantidad, precio_material, precio_mano_obra, precio_indirecto, precio_unitario, importe
                           FROM gob_presupuesto_partidas WHERE presupuesto_id = ?');
    $st->execute([$id]);
    $upd = $pdo->prepare('UPDATE gob_presupuesto_partidas SET precio_unitario = ?, importe = ? WHERE id = ?');

    $pem = 0.0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $unitario = round((float)$p['precio_material'] + (float)$p['precio_mano_obra'] + (float)$p['precio_indirecto'], 2);
        $importe  = round((float)$p['cantidad'] * $unitario, 2);
        if (abs($unitario - (float)$p['precio_unitario']) >= 0.005 || abs($importe - (float)$p['importe']) >= 0.005) {
            $upd->execute([$unitario, $importe, (int)$p['id']]);
        }
        $pem += $importe;
    }

    $tot = gobp_calc_totales($pem, (float)$pre['gg_pct'], (float)$pre['bi_pct'], (float)$pre['indirectos_pct'], (float)$pre['margen_pct']);
    $pdo->prepare("UPDATE gob_presupuestos SET pem = ?, pec = ?, updated_at = " . gob_sql_now($pdo) . " WHERE id = ?")
        ->execute([$tot['pem'], $tot['pec'], $id]);
    return $tot;
}

function gobp_consolidar_presupuesto(PDO $pdo, int $presupuestoId): array
{
    $st = $pdo->prepare('SELECT id FROM gob_presupuestos WHERE id = ?');
    $st->execute([$presupuestoId]);
    if (!$st->fetchColumn()) {
        return ['ok' => false, 'error' => 'Presupuesto no encontrado', 'cambios' => [], 'pem' => 0.0, 'pec' => 0.0];
    }

    $st = $pdo->prepare('SELECT * FROM gob_presupuesto_partidas WHERE presupuesto_id = ? ORDER BY orden, id');
    $st->execute([$presupuestoId]);
    $upd = $pdo->prepare('UPDATE gob_presupuesto_partidas
                             SET precio_material = ?, precio_mano_obra = ?, precio_unitario = ?, importe = ?,
                                 fuente_precio = ?, proveedor_id = ?
                           WHERE id = ?');

    $cambios = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $c = gobp_consolidar_partida($pdo, $p);
        if (!empty($c['_cambios'])) {
            $prov = ($c['proveedor_id'] === null || $c['proveedor_id'] === '') ? null : (int)$c['proveedor_id'];
            $upd->execute([
                $c['precio_material'], $c['precio_mano_obra'], $c['precio_unitario'], $c['importe'],
                $c['fuente_precio'], $prov, (int)$p['id'],
            ]);
            $etiqueta = trim((string)$p['codigo']) !== '' ? (string)$p['codigo'] : 'partida #' . (int)$p['id'];
            foreach ($c['_cambios'] as $txt) {
                $cambios[] = $etiqueta . ' · ' . $txt;
            }
        }
    }

    $tot = gobp_recalc_presupuesto($pdo, $presupuestoId);
    gob_audit('presupuestos', 'gob_presupuestos', $presupuestoId, 'consolidar', null, null, count($cambios) . ' cambio(s) de precio');
    return ['ok' => true, 'cambios' => $cambios, 'pem' => $tot['pem'], 'pec' => $tot['pec']];
}

function gobp_presupuesto_aceptar(PDO $pdo, int $id, int $userId = 1): array
{
    $st = $pdo->prepare('SELECT * FROM gob_presupuestos WHERE id = ?');
    $st->execute([$id]);
    $pre = $st->fetch(PDO::FETCH_ASSOC);
    if (!$pre) return ['ok' => false, 'error' => 'Presupuesto no encontrado'];
    if (!in_array($pre['estado'], ['borrador', 'enviado'], true)) {
        return ['ok' => false, 'error' => 'Solo se puede aceptar un presupuesto en borrador o enviado (estado actual: ' . $pre['estado'] . ')'];
    }

    $hoy   = date('Y-m-d');
    $ownTx = !$pdo->inTransaction(); // no anidar si el llamante ya abrió transacción
    try {
        if ($ownTx) $pdo->beginTransaction();

        // a) Presupuesto aceptado; si nació de una oportunidad, ésta pasa a ganada/firma
        $pdo->prepare("UPDATE gob_presupuestos SET estado = 'aceptado', updated_at = " . gob_sql_now($pdo) . " WHERE id = ?")->execute([$id]);
        if (!empty($pre['oportunidad_id']) && gob_table_exists($pdo, 'gob_oportunidades')) {
            $pdo->prepare("UPDATE gob_oportunidades SET estado = 'ganada', etapa = 'firma', etapa_desde = " . gob_sql_now($pdo) . ", updated_at = " . gob_sql_now($pdo) . " WHERE id = ?")
                ->execute([(int)$pre['oportunidad_id']]);
        }

        // b) Obra: solo si el módulo Obras está instalado (degradación de suite);
        //    reutilizar si ya existe (idempotencia), si no crearla con el baseline
        $omitido = [];
        $numeroObra = '';
        $obraId = 0;
        if (!gob_table_exists($pdo, 'gob_obras')) {
            $omitido[] = 'obras';
        } else {
        if (!empty($pre['obra_id'])) {
            $st = $pdo->prepare('SELECT id FROM gob_obras WHERE id = ?');
            $st->execute([(int)$pre['obra_id']]);
            $obraId = (int)$st->fetchColumn();
        }
        if (!$obraId) {
            $st = $pdo->prepare('SELECT id FROM gob_obras WHERE presupuesto_id = ? LIMIT 1');
            $st->execute([$id]);
            $obraId = (int)$st->fetchColumn();
        }
        if (!$obraId) {
            $st = $pdo->prepare('SELECT name FROM clients WHERE id = ?');
            $st->execute([(int)$pre['client_id']]);
            $cliente    = (string)($st->fetchColumn() ?: ('Cliente #' . (int)$pre['client_id']));
            $numeroObra = gob_next_number($pdo, 'OBR');
            // Umbral de desviación por defecto configurable en gob_settings
            $umbral = (float)gob_setting_get('gob_umbral_desviacion', 10);
            $pdo->prepare('INSERT INTO gob_obras (numero, nombre, client_id, tipo_obra, presupuesto_id, fecha_inicio, fecha_fin_prevista, estado, importe_contratado, umbral_desviacion_pct)
                           VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $numeroObra,
                    gobp_engine_tipo_obra_label((string)$pre['tipo_obra']) . ' · ' . $cliente,
                    (int)$pre['client_id'],
                    (string)$pre['tipo_obra'],
                    $id,
                    $hoy,
                    date('Y-m-d', strtotime($hoy . ' +90 days')), // planificación inicial estándar: 90 días
                    'planificacion',
                    round((float)$pre['pec'], 2), // baseline = PEC aceptado (read-only)
                    $umbral > 0 ? $umbral : 10,
                ]);
            $obraId = (int)$pdo->lastInsertId();
            gob_audit('proyectos', 'gob_obras', $obraId, 'crear', null, null, $numeroObra);
        } else {
            $st = $pdo->prepare('SELECT numero FROM gob_obras WHERE id = ?');
            $st->execute([$obraId]);
            $numeroObra = (string)$st->fetchColumn();
        }
        $pdo->prepare('UPDATE gob_presupuestos SET obra_id = ? WHERE id = ?')->execute([$obraId ?: null, $id]);
        }

        // c) Pedidos borrador: solo con obra creada y módulo Compras instalado
        $pedidoIds = [];
        if ($obraId > 0 && gob_table_exists($pdo, 'gob_pedidos') && gob_table_exists($pdo, 'gob_proveedores')) {
        $st = $pdo->prepare('SELECT * FROM gob_presupuesto_partidas WHERE presupuesto_id = ? AND precio_material > 0 ORDER BY orden, id');
        $st->execute([$id]);
        $grupos = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $prov = !empty($p['proveedor_id']) ? (int)$p['proveedor_id'] : 0; // 0 = sin proveedor asignado
            $grupos[$prov][] = $p;
        }
        // Las partidas sin proveedor van juntas en un pedido al proveedor activo con
        // mejor calidad (desempate por puntualidad). Sin proveedores dados de alta,
        // ese grupo se omite (no se puede pedir a nadie).
        if (isset($grupos[0])) {
            $mejor = (int)$pdo->query("SELECT id FROM gob_proveedores WHERE estado = 'activo' ORDER BY calidad DESC, puntualidad DESC, id ASC LIMIT 1")->fetchColumn();
            if ($mejor > 0) {
                $grupos[$mejor] = array_merge($grupos[$mejor] ?? [], $grupos[0]);
            }
            unset($grupos[0]);
        }

        $insPed = $pdo->prepare('INSERT INTO gob_pedidos (numero, proveedor_id, obra_id, presupuesto_id, origen, estado, importe, fecha) VALUES (?,?,?,?,?,?,?,?)');
        $insLin = $pdo->prepare('INSERT INTO gob_pedido_lineas (pedido_id, material_id, descripcion, cantidad, precio, importe) VALUES (?,?,?,?,?,?)');
        foreach ($grupos as $provId => $parts) {
            $total = 0.0;
            foreach ($parts as $p) {
                $total += round((float)$p['cantidad'] * (float)$p['precio_material'], 2);
            }
            $numPed = gob_next_number($pdo, 'OC');
            $insPed->execute([$numPed, (int)$provId, $obraId, $id, 'presupuesto', 'borrador', round($total, 2), $hoy]);
            $pid = (int)$pdo->lastInsertId();
            foreach ($parts as $p) {
                $insLin->execute([
                    $pid,
                    !empty($p['material_id']) ? (int)$p['material_id'] : null,
                    (string)$p['descripcion'],
                    (float)$p['cantidad'],
                    round((float)$p['precio_material'], 2),
                    round((float)$p['cantidad'] * (float)$p['precio_material'], 2),
                ]);
            }
            gob_audit('compras', 'gob_pedidos', $pid, 'crear', null, null, $numPed . ' (desde ' . $pre['numero'] . ')');
            $pedidoIds[] = $pid;
        }
        } elseif ($obraId > 0) {
            $omitido[] = 'compras';
        }

        // d) Notificaciones + auditoría del cambio de estado
        gob_audit('presupuestos', 'gob_presupuestos', $id, 'aceptar', 'estado', $pre['estado'], 'aceptado');
        $destino = (int)($pre['created_by'] ?? 0) ?: $userId;
        if ($obraId > 0) {
            gob_notify($destino, 'exito', 'Presupuesto aceptado: ' . $pre['numero'],
                'Obra ' . $numeroObra . ' · PEC ' . gob_money($pre['pec']) . ' · ' . count($pedidoIds) . ' pedido(s) en borrador',
                'router.php?view=gobo_proyecto_detalle&id=' . $obraId);
        } else {
            gob_notify($destino, 'exito', 'Presupuesto aceptado: ' . $pre['numero'],
                'PEC ' . gob_money($pre['pec']) . ' · sin obra creada (módulo Obras no instalado)',
                'router.php?view=gobp_presupuesto_detalle&id=' . $id);
        }
        if (!empty($pre['oportunidad_id']) && gob_table_exists($pdo, 'gob_oportunidades')) {
            $st = $pdo->prepare('SELECT agente_id FROM gob_oportunidades WHERE id = ?');
            $st->execute([(int)$pre['oportunidad_id']]);
            $agente = (int)$st->fetchColumn();
            if ($agente > 0 && $agente !== $destino) {
                gob_notify($agente, 'exito', 'Oportunidad ganada: presupuesto ' . $pre['numero'],
                    'El cliente aceptó el presupuesto. Obra ' . $numeroObra . ' creada.',
                    'router.php?view=gobs_pipeline');
            }
        }

        // Commit incondicional: el llamante (gobp_pre_aceptar) termina con HX-Redirect
        // (return no-array); no debe quedar la persistencia pendiente de un commit
        // externo que quizá no llegue.
        if ($pdo->inTransaction()) $pdo->commit();
        return ['ok' => true, 'obra_id' => $obraId, 'pedidos' => $pedidoIds, 'omitido' => $omitido];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function gobp_resumen_ia_presupuesto(PDO $pdo, array $pre): string
{
    $pec    = round((float)($pre['pec'] ?? 0), 2);
    $pem    = round((float)($pre['pem'] ?? 0), 2);
    $tipo   = gobp_engine_tipo_obra_label((string)($pre['tipo_obra'] ?? ''));
    $margen = $pec > 0 ? round(($pec - $pem) / $pec * 100, 1) : 0.0;

    $st = $pdo->prepare('SELECT AVG(pec) AS media, COUNT(*) AS n FROM gob_presupuestos WHERE tipo_obra = ? AND pec > 0 AND id != ?');
    $st->execute([(string)($pre['tipo_obra'] ?? ''), (int)($pre['id'] ?? 0)]);
    $sim = $st->fetch(PDO::FETCH_ASSOC) ?: ['media' => 0, 'n' => 0];
    $n   = (int)$sim['n'];

    $txt = 'Presupuesto de ' . $tipo . ' por ' . gob_money($pec) . ': ';
    if ($n > 0 && (float)$sim['media'] > 0) {
        $media = round((float)$sim['media'], 2);
        $dif   = round(($pec - $media) / $media * 100, 1);
        if (abs($dif) < 0.05) {
            $txt .= 'en línea con la media de ' . $n . ' presupuestos similares (media ' . gob_money($media) . ').';
        } else {
            $txt .= 'un ' . number_format(abs($dif), 1, ',', '.') . '% por ' . ($dif > 0 ? 'encima' : 'debajo')
                . ' de la media de ' . $n . ' presupuestos similares (media ' . gob_money($media) . ').';
        }
    } else {
        // Honestidad: sin histórico comparable no se inventa una referencia
        $txt .= 'sin presupuestos similares de este tipo en el histórico para comparar.';
    }
    $txt .= ' Margen bruto estimado ' . number_format($margen, 1, ',', '.') . '%.';
    return $txt;
}

// ── Categorías de material: la tabla gob_categorias_material es del módulo
// Compras. El catálogo la usa para agrupar; sin Compras se degrada a lista
// plana. NUNCA se crea la tabla desde aquí (ownership de gob_compras).
function gob_categorias_material_ensure_schema(PDO $pdo): bool {
    return gob_table_exists($pdo, 'gob_categorias_material');
}
function gob_categorias_material(): array {
    if (!isset($GLOBALS['__gob_cat_material_cache'])) {
        $pdo = $GLOBALS['pdo'] ?? null;
        $cache = [];
        if ($pdo instanceof PDO && gob_table_exists($pdo, 'gob_categorias_material')) {
            try {
                foreach ($pdo->query('SELECT nombre, label, color FROM gob_categorias_material ORDER BY label') as $r) {
                    $cache[$r['nombre']] = ['label' => $r['label'], 'color' => $r['color'] ?: 'slate'];
                }
            } catch (Throwable $e) {}
        }
        if (!$cache) $cache = ['general' => ['label' => 'General', 'color' => 'slate']];
        $GLOBALS['__gob_cat_material_cache'] = $cache;
    }
    return $GLOBALS['__gob_cat_material_cache'];
}
function gob_categorias_material_cache_clear(): void {
    unset($GLOBALS['__gob_cat_material_cache']);
}

// ═══════════════════════════════════════════════════════════════════════════
// MEMORIAS DE CALIDADES EN PDF (v1.1) — extracción de texto sin dependencias
// ═══════════════════════════════════════════════════════════════════════════

/** Extrae texto de un PDF/TXT: delega en el helper compartido de gob_base. */
function gobp_pdf_extract_text(string $bytes): string {
    return gob_pdf_extract_text($bytes);
}

// ═══════════════════════════════════════════════════════════════════════════
// PRECIOS DE MERCADO POR IA (opinión externa, NUNCA sustituye la cascada de
// precios reales del motor) — mismo puente \App\AI\AIEngine que usa Proyectos.
// ═══════════════════════════════════════════════════════════════════════════

function _gobp_ai_engine_path(): ?string {
    foreach ([__DIR__ . '/../src/AI/AIEngine.php', __DIR__ . '/../../src/AI/AIEngine.php'] as $p) {
        if (is_file($p)) return $p;
    }
    return null;
}

/** ¿Hay motor LLM utilizable (clase + API key)? Igual que pj_ai_available() de Proyectos. */
function gobp_ai_available(): bool {
    if (!class_exists('\\App\\AI\\AIEngine') && _gobp_ai_engine_path() === null) return false;

    $key = (string)(getenv('DEEPSEEK_API_KEY') ?: ($_ENV['DEEPSEEK_API_KEY'] ?? ''));
    if ($key !== '') return true;

    try {
        $pdo = $GLOBALS['pdo'] ?? null;
        if ($pdo instanceof PDO) {
            $st = $pdo->prepare("SELECT setting_value FROM core_settings WHERE setting_key = 'deepseek_api_key' LIMIT 1");
            $st->execute();
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row && !empty($row['setting_value'])) return true;
        }
    } catch (Throwable $e) {}
    return false;
}

/** Llama al LLM real. Nunca lanza: cualquier fallo → ok:false con mensaje honesto. */
function gobp_ai_llm(array $messages, array $opts = []): array {
    try {
        if (!class_exists('\\App\\AI\\AIEngine')) {
            $path = _gobp_ai_engine_path();
            if ($path === null) return ['ok' => false, 'content' => '', 'error' => 'Motor IA no instalado.'];
            require_once $path;
        }
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) return ['ok' => false, 'content' => '', 'error' => 'Sin conexión a BD para el motor IA.'];

        $engine = new \App\AI\AIEngine($pdo);
        $res = $engine->chatTask($messages, 'presupuestos_precio_mercado', [
            'temperature' => (float)($opts['temperature'] ?? 0.2),
            'max_tokens'  => (int)($opts['max_tokens'] ?? 500),
            'timeout'     => (int)($opts['timeout'] ?? 30),
        ]);
        return [
            'ok'      => (bool)($res['ok'] ?? false),
            'content' => (string)($res['content'] ?? ''),
            'error'   => $res['error'] ?? null,
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'content' => '', 'error' => 'Error del motor IA: ' . $e->getMessage()];
    }
}

// ── Guía de esta sección (tour contextual) ──────────────────────────────────
/**
 * Botón "Guía de esta sección" (mismo patrón visual que Configuración →
 * Módulos del core, y que gob_obras). $key identifica el array de pasos
 * registrado en JS con window.gobpGuideSteps[$key] — namespace PROPIO de este
 * módulo (gobp) para no chocar con el de gob_obras (gobo) si ambos coexisten
 * en la misma sesión de administración.
 */
function gobp_guide_button(string $key): string {
    return '<button type="button" onclick="gobpGuideStart(\'' . $key . '\')"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-[12.5px] font-semibold hover:bg-indigo-100">
              <i data-lucide="circle-help" class="w-3.5 h-3.5"></i>Guía de esta sección</button>';
}

/**
 * Motor del tour (una sola vez por documento, guardado en <body> para que
 * sobreviva a la navegación htmx entre vistas del módulo, que solo reemplaza
 * #main-content). Sin dependencias de Alpine: cada paso es {sel, title, text}
 * y si `sel` no está visible en el DOM el tooltip se muestra centrado en vez
 * de fallar.
 */
function gobp_guide_engine_js(): string {
    return <<<'HTML'
<script data-fragment-script="gobp-guide-engine">
(function () {
  if (window.__gobpGuideEngineInit) return; window.__gobpGuideEngineInit = true;
  window.gobpGuideSteps = window.gobpGuideSteps || {};
  var els = {}, state = { steps: [], i: 0 };

  function build() {
    els.backdrop = document.createElement('div');
    els.backdrop.id = 'gobp-guide-backdrop';
    els.backdrop.style.cssText = 'position:fixed;inset:0;z-index:2000;background:rgba(15,23,42,.5);display:none';
    els.highlight = document.createElement('div');
    els.highlight.style.cssText = 'position:fixed;z-index:2001;border-radius:10px;box-shadow:0 0 0 3px #6366f1,0 0 0 9999px rgba(15,23,42,.5);transition:all .2s ease;pointer-events:none;display:none';
    els.tooltip = document.createElement('div');
    els.tooltip.style.cssText = 'position:fixed;z-index:2002;width:340px;max-width:calc(100vw - 24px);background:#fff;border-radius:12px;box-shadow:0 20px 40px rgba(15,23,42,.28);border:1px solid #e2e8f0;padding:16px;display:none;font-family:inherit';
    document.body.appendChild(els.backdrop);
    document.body.appendChild(els.highlight);
    document.body.appendChild(els.tooltip);
    els.backdrop.addEventListener('click', close);
  }

  function render() {
    var step = state.steps[state.i], n = state.steps.length;
    var target = step.sel ? document.querySelector(step.sel) : null;
    var visible = !!(target && target.offsetParent !== null);

    if (visible) {
      var r = target.getBoundingClientRect();
      els.highlight.style.display = 'block';
      els.highlight.style.top = (r.top - 6) + 'px';
      els.highlight.style.left = (r.left - 6) + 'px';
      els.highlight.style.width = (r.width + 12) + 'px';
      els.highlight.style.height = (r.height + 12) + 'px';
    } else {
      els.highlight.style.display = 'none';
    }

    var prevDisabled = state.i === 0;
    els.tooltip.innerHTML =
      '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">' +
        '<h3 style="font-size:14px;font-weight:700;color:#0f172a;margin:0;line-height:1.3">' + step.title + '</h3>' +
        '<button type="button" data-gg="close" style="border:0;background:none;cursor:pointer;color:#94a3b8;font-size:15px;line-height:1;padding:2px">✕</button>' +
      '</div>' +
      '<p style="font-size:12.5px;color:#475569;line-height:1.55;margin:0 0 14px">' + step.text + '</p>' +
      '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px">' +
        '<span style="font-size:11px;color:#94a3b8;font-weight:600">Paso ' + (state.i + 1) + ' de ' + n + '</span>' +
        '<div style="display:flex;gap:6px">' +
          '<button type="button" data-gg="prev" ' + (prevDisabled ? 'disabled' : '') + ' style="padding:5px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;font-size:12px;font-weight:600;color:#334155;cursor:' + (prevDisabled ? 'not-allowed' : 'pointer') + ';opacity:' + (prevDisabled ? '.45' : '1') + '">Anterior</button>' +
          '<button type="button" data-gg="next" style="padding:5px 14px;border-radius:8px;border:0;background:#4f46e5;color:#fff;font-size:12px;font-weight:600;cursor:pointer">' + (state.i === n - 1 ? 'Finalizar' : 'Siguiente') + '</button>' +
        '</div>' +
      '</div>';
    els.tooltip.style.display = 'block';

    var tw = els.tooltip.offsetWidth || 340, pad = 14, tx, ty;
    if (visible) {
      var r2 = target.getBoundingClientRect();
      tx = Math.min(window.innerWidth - tw - pad, Math.max(pad, r2.left));
      ty = r2.bottom + 14;
      var th = els.tooltip.offsetHeight || 150;
      if (ty + th > window.innerHeight - pad) ty = Math.max(pad, r2.top - th - 14);
    } else {
      tx = window.innerWidth / 2 - tw / 2;
      ty = window.innerHeight / 2 - 90;
    }
    els.tooltip.style.left = tx + 'px';
    els.tooltip.style.top = ty + 'px';

    if (visible) target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    els.tooltip.querySelector('[data-gg="close"]').onclick = close;
    var pb = els.tooltip.querySelector('[data-gg="prev"]');
    if (pb) pb.onclick = function () { if (state.i > 0) { state.i--; render(); } };
    els.tooltip.querySelector('[data-gg="next"]').onclick = function () {
      if (state.i < n - 1) { state.i++; render(); } else close();
    };
  }

  function close() {
    if (!els.backdrop) return;
    els.backdrop.style.display = 'none';
    els.highlight.style.display = 'none';
    els.tooltip.style.display = 'none';
  }

  window.gobpGuideStart = function (key) {
    var steps = window.gobpGuideSteps[key];
    if (!steps || !steps.length) return;
    if (!els.backdrop) build();
    state.i = 0; state.steps = steps;
    els.backdrop.style.display = 'block';
    render();
  };

  window.addEventListener('resize', function () {
    if (els.tooltip && els.tooltip.style.display === 'block') render();
  });
})();
</script>
HTML;
}


