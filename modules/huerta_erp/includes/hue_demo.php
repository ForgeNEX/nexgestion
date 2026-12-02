<?php
/**
 * Grupo Huerta ERP · Datos de demostración (Ajustes técnicos → Demostración).
 *
 * hue_demo_cargar() siembra, en UNA transacción, una operación realista de Grupo Huerta en
 * Tarragona (desde el día 1 de hace tres meses hasta hoy + 2 días): zonas, 15 técnicos con
 * furgoneta/subalmacén, baremo con precios (solo si estaba a 0), órdenes de fibra por
 * comercializadora con su producción, averías Endesa/Teleco, almacén y equipos, vehículos,
 * combustible y gastos, obras de reforma (presupuestos, certificaciones, costes, partes,
 * compras, cobros), plantilla con nóminas de los tres meses cerrados, gastos generales y la
 * liquidación de la operadora del mes anterior.
 *
 * Cada fila creada queda en tec_demo_registro (tabla + id; clave para tablas sin id; valor
 * previo para lo que se modifica: precios del baremo y contadores de numeración).
 * hue_demo_borrar() elimina exactamente eso, más las filas hijas que hayan generado las
 * funciones de dominio o el uso de la demo (producción, movimientos, visitas, adjuntos,
 * auditoría…) localizadas por clave ajena a registros demo, y restaura lo modificado.
 *
 * Reglas: solo tablas tec_* / hue_* (nunca users, clients, settings, time_clock_*); técnicos
 * y trabajadores sin user_id; clients del CRM solo se LEEN (obras sin cliente → client_id 0).
 * SQL portable SQLite/MySQL con placeholders posicionales y fechas calculadas en PHP.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';

if (defined('HUE_DEMO_LOADED')) {
    return;
}
define('HUE_DEMO_LOADED', 1);

/** Tablas que puede tocar la demo (orden de presentación en la pestaña). */
function hue_demo_tablas_etiquetas(): array
{
    return [
        'tec_zonas' => 'Zonas', 'tec_tecnicos' => 'Técnicos', 'tec_credenciales' => 'Credenciales de portal', 'tec_mapeo_tipos' => 'Mapeo de tipos',
        'tec_actividades' => 'Baremo (precios)', 'tec_ordenes' => 'Órdenes', 'tec_produccion' => 'Producción', 'tec_orden_visitas' => 'Visitas de reformas',
        'tec_orden_partidas' => 'Partidas de reformas', 'tec_importaciones' => 'Importaciones', 'tec_liquidacion_lineas' => 'Líneas de liquidación',
        'tec_turnos' => 'Turnos', 'tec_posiciones' => 'Posiciones GPS', 'tec_almacenes' => 'Almacenes (furgonetas)', 'tec_articulos' => 'Artículos',
        'tec_stock' => 'Stock', 'tec_equipos' => 'Equipos serializados', 'tec_movimientos' => 'Movimientos de almacén', 'tec_asignaciones' => 'EPI y herramientas',
        'tec_vehiculos' => 'Vehículos', 'tec_vehiculo_bloqueos' => 'Bloqueos de vehículo', 'tec_vehiculo_asignaciones' => 'Asignaciones de vehículo',
        'tec_vehiculo_jornadas' => 'Partes de furgoneta', 'tec_combustible' => 'Combustible', 'tec_gastos' => 'Gastos de campo', 'tec_ajustes' => 'Ajustes',
        'hue_trabajadores' => 'Trabajadores', 'hue_rrhh_fichas' => 'Fichas RRHH', 'hue_nominas' => 'Nóminas', 'hue_evaluaciones' => 'Evaluaciones',
        'hue_evaluacion_objetivos' => 'Objetivos de evaluación', 'hue_ausencias' => 'Ausencias', 'hue_epis' => 'EPI entregados', 'hue_prl' => 'Formación PRL',
        'hue_categorias' => 'Categorías de mano de obra', 'hue_proveedores' => 'Proveedores', 'hue_materiales' => 'Materiales', 'hue_tarifas' => 'Tarifas',
        'hue_tarifa_historial' => 'Historial de tarifas', 'hue_catalogo' => 'Catálogo de partidas', 'hue_precios' => 'Banco de precios',
        'hue_plantillas' => 'Plantillas de presupuesto', 'hue_plantilla_partidas' => 'Partidas de plantilla', 'hue_presupuestos' => 'Presupuestos',
        'hue_presupuesto_capitulos' => 'Capítulos de presupuesto', 'hue_presupuesto_partidas' => 'Partidas de presupuesto', 'hue_obras' => 'Obras',
        'hue_crono_tareas' => 'Cronograma', 'hue_tareas' => 'Tareas de obra', 'hue_subcontratas' => 'Subcontratas', 'hue_subcontrata_hitos' => 'Hitos de subcontrata',
        'hue_documentos' => 'Documentos de obra', 'hue_incidencias' => 'Incidencias', 'hue_incidencia_acciones' => 'Acciones de incidencia',
        'hue_interacciones' => 'Interacciones con clientes', 'hue_partes' => 'Partes de trabajo', 'hue_costes' => 'Costes de obra', 'hue_pedidos' => 'Pedidos de compra',
        'hue_pedido_lineas' => 'Líneas de pedido', 'hue_certificaciones' => 'Certificaciones', 'hue_facturas' => 'Facturas de proveedor',
        'hue_tesoreria' => 'Tesorería y cobros', 'hue_avales' => 'Avales', 'hue_notificaciones' => 'Notificaciones', 'hue_numeracion' => 'Numeración',
        'hue_gastos_generales' => 'Gastos generales',
    ];
}

/** Crea tec_demo_registro si la instalación es anterior a esta pestaña (DDL fuera de transacción). */
function hue_demo_asegurar_tabla(PDO $pdo): void
{
    try {
        $pdo->query('SELECT 1 FROM tec_demo_registro WHERE 1=0');
        return;
    } catch (Throwable $e) {
        // no existe: se crea
    }
    if (tec_is_sqlite($pdo)) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS tec_demo_registro (id INTEGER PRIMARY KEY AUTOINCREMENT, tabla TEXT NOT NULL, registro_id INTEGER NOT NULL DEFAULT 0, clave TEXT, accion TEXT NOT NULL DEFAULT 'insert', datos TEXT, created_at TEXT)");
        $pdo->exec('CREATE INDEX IF NOT EXISTS ix_tec_demo_reg_tabla ON tec_demo_registro (tabla, registro_id)');
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS tec_demo_registro (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tabla VARCHAR(64) NOT NULL, registro_id INT NOT NULL DEFAULT 0, clave VARCHAR(190), accion VARCHAR(20) NOT NULL DEFAULT 'insert', datos TEXT, created_at DATETIME, KEY ix_tec_demo_reg_tabla (tabla, registro_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}

/** Valor de tec_ajustes leído de la BD (sin la caché de tec_ajustes()). */
function hue_demo_ajuste(PDO $pdo, string $clave): string
{
    try {
        $st = $pdo->prepare('SELECT valor FROM tec_ajustes WHERE clave = ?');
        $st->execute([$clave]);
        return (string) ($st->fetchColumn() ?: '');
    } catch (Throwable $e) {
        return '';
    }
}

/**
 * Estado para la pestaña: fecha de carga, filas demo por tabla y datos reales (no demo) existentes.
 * @return array{cargada:string, por_tabla:array<string,int>, total:int, reales:array<string,int>}
 */
function hue_demo_estado(PDO $pdo): array
{
    $out = ['cargada' => hue_demo_ajuste($pdo, 'demo_cargada'), 'por_tabla' => [], 'total' => 0, 'reales' => []];
    try {
        foreach ($pdo->query('SELECT tabla, COUNT(*) AS n FROM tec_demo_registro GROUP BY tabla ORDER BY tabla')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out['por_tabla'][(string) $r['tabla']] = (int) $r['n'];
            $out['total'] += (int) $r['n'];
        }
    } catch (Throwable $e) {
        // tabla aún no creada
    }
    $out['reales'] = hue_demo_datos_reales($pdo, $out['por_tabla']);
    return $out;
}

/** Filas NO demo de las tablas principales (para avisar antes de mezclar). */
function hue_demo_datos_reales(PDO $pdo, array $porTabla): array
{
    $res = [];
    foreach (['tec_tecnicos' => 'técnicos', 'tec_ordenes' => 'órdenes', 'tec_produccion' => 'líneas de producción', 'tec_vehiculos' => 'vehículos',
        'hue_trabajadores' => 'trabajadores', 'hue_obras' => 'obras', 'hue_presupuestos' => 'presupuestos', 'hue_nominas' => 'nóminas'] as $t => $l) {
        try {
            $n = (int) $pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn() - (int) ($porTabla[$t] ?? 0);
            if ($t === 'tec_produccion' && $n > 0 && ($porTabla['tec_tecnicos'] ?? 0) > 0) {
                // la producción autogenerada de técnicos demo también es demo
                $n = hue_demo_contar_no_demo($pdo, 'tec_produccion', 'tecnico_id', 'tec_tecnicos');
            }
            if ($n > 0) {
                $res[$l] = $n;
            }
        } catch (Throwable $e) {
            // tabla no disponible
        }
    }
    return $res;
}

function hue_demo_contar_no_demo(PDO $pdo, string $tabla, string $col, string $padre): int
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM ' . $tabla . ' WHERE ' . $col . ' IS NULL OR ' . $col . ' NOT IN (SELECT registro_id FROM tec_demo_registro WHERE tabla = ?)');
    $st->execute([$padre]);
    return (int) $st->fetchColumn();
}

/* ════════════════════════════════════ CARGA ════════════════════════════════════ */

/** Sembrador con registro exacto (cada INSERT queda en tec_demo_registro). */
final class HueDemoSembrador
{
    public PDO $pdo;
    public array $ids = [];
    public int $uid;
    public string $now;
    public string $hoy;
    public DateTimeImmutable $hoyDt;
    public string $ini;
    private array $stmts = [];
    private array $pend = [];
    private array $nums = [];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->uid = tec_user_id();
        $this->now = tec_now();
        $this->hoy = tec_today();
        $this->hoyDt = new DateTimeImmutable($this->hoy, tec_tz());
        $this->ini = $this->hoyDt->modify('first day of this month')->modify('-3 months')->format('Y-m-d');
    }

    /** Fecha relativa a hoy (días). */
    public function d(int $dias): string
    {
        return $this->hoyDt->modify(($dias >= 0 ? '+' : '') . $dias . ' days')->format('Y-m-d');
    }

    /** Fecha-hora relativa a hoy. */
    public function dt(int $dias, string $hora = '09:00:00'): string
    {
        return $this->d($dias) . ' ' . $hora;
    }

    public function q(string $sql, array $p = []): PDOStatement
    {
        $st = $this->stmts[$sql] ?? ($this->stmts[$sql] = $this->pdo->prepare($sql));
        $st->execute($p);
        return $st;
    }

    /** INSERT portable con ? y registro del id. */
    public function ins(string $tabla, array $fila, bool $registrar = true): int
    {
        $cols = array_keys($fila);
        $sql = 'INSERT INTO ' . $tabla . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
        $this->q($sql, array_map(static fn($v) => is_bool($v) ? (int) $v : $v, array_values($fila)));
        $id = (int) $this->pdo->lastInsertId();
        if ($registrar) {
            $this->reg($tabla, $id);
        }
        return $id;
    }

    public function reg(string $tabla, int $id, ?string $clave = null, string $accion = 'insert', ?array $datos = null): void
    {
        if ($accion === 'insert' && $id > 0) {
            $this->ids[$tabla][] = $id;
        }
        $this->pend[] = [$tabla, $id, $clave, $accion, $datos === null ? null : json_encode($datos, JSON_UNESCAPED_UNICODE), $this->now];
        if (count($this->pend) >= 150) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        if ($this->pend === []) {
            return;
        }
        $ph = implode(', ', array_fill(0, count($this->pend), '(?, ?, ?, ?, ?, ?)'));
        $vals = [];
        foreach ($this->pend as $r) {
            array_push($vals, ...$r);
        }
        $this->pdo->prepare('INSERT INTO tec_demo_registro (tabla, registro_id, clave, accion, datos, created_at) VALUES ' . $ph)->execute($vals);
        $this->pend = [];
    }

    /** Busca una fila existente por clave natural; si no, la crea (registrada). */
    public function obtenerOCrear(string $tabla, string $col, string $valor, array $fila): int
    {
        $id = $this->q('SELECT id FROM ' . $tabla . ' WHERE ' . $col . ' = ?', [$valor])->fetchColumn();
        if ($id) {
            return (int) $id;
        }
        return $this->ins($tabla, [$col => $valor] + $fila);
    }

    /** Siguiente número de la serie hue_numeracion (se escribe al final con su valor previo registrado). */
    public function numero(string $pfx): string
    {
        $anio = (int) date('Y');
        if (!isset($this->nums[$pfx])) {
            $prev = $this->q('SELECT ultimo FROM hue_numeracion WHERE prefijo = ? AND anio = ?', [$pfx, $anio])->fetchColumn();
            $this->nums[$pfx] = ['prev' => $prev === false ? null : (int) $prev, 'n' => $prev === false ? 0 : (int) $prev, 'anio' => $anio];
        }
        $this->nums[$pfx]['n']++;
        return sprintf('%s-%d-%04d', $pfx, $anio, $this->nums[$pfx]['n']);
    }

    public function cerrarNumeracion(): void
    {
        foreach ($this->nums as $pfx => $n) {
            if ($n['prev'] === null) {
                $this->q('INSERT INTO hue_numeracion (prefijo, anio, ultimo) VALUES (?, ?, ?)', [$pfx, $n['anio'], $n['n']]);
            } else {
                $this->q('UPDATE hue_numeracion SET ultimo = ? WHERE prefijo = ? AND anio = ?', [$n['n'], $pfx, $n['anio']]);
            }
            $this->reg('hue_numeracion', 0, $pfx . '|' . $n['anio'], 'numeracion', ['prev' => $n['prev'], 'demo' => $n['n']]);
        }
    }

    public function r(int $a, int $b): int
    {
        return mt_rand($a, $b);
    }

    public function pick(array $a): mixed
    {
        return $a[array_rand($a)];
    }
}

/**
 * Carga la demo. Devuelve el array de la acción (ok/message o ok=false/error).
 */
function hue_demo_cargar(PDO $pdo): array
{
    hue_demo_asegurar_tabla($pdo);
    if (hue_demo_ajuste($pdo, 'demo_cargada') !== '' || (int) $pdo->query('SELECT COUNT(*) FROM tec_demo_registro')->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Ya hay datos de demostración cargados. Bórralos antes de volver a cargarlos.'];
    }
    $reales = hue_demo_datos_reales($pdo, []);
    $t0 = microtime(true);
    $s = new HueDemoSembrador($pdo);
    mt_srand(crc32($s->hoy));
    $pdo->beginTransaction();
    try {
        $ctx = hue_demo_sembrar_tecnicos($s);
        hue_demo_sembrar_almacen($s, $ctx);
        hue_demo_sembrar_ordenes_fibra($s, $ctx);
        hue_demo_sembrar_ordenes_reformas($s, $ctx);
        hue_demo_sembrar_campo($s, $ctx);
        hue_demo_sembrar_consumos($s, $ctx);
        $ctx = hue_demo_sembrar_plantilla($s, $ctx);
        hue_demo_sembrar_obras($s, $ctx);
        hue_demo_sembrar_contabilidad($s, $ctx);
        hue_demo_sembrar_autonomos($s, $ctx);
        hue_demo_sembrar_liquidacion($s, $ctx);
        hue_demo_sembrar_cobros_operadoras($s, $ctx);
        $s->cerrarNumeracion();
        tec_ajuste_set($pdo, 'demo_cargada', $s->now);
        $s->flush();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        mt_srand();
        tec_ajustes($pdo, true);
        error_log('[huerta_erp demo] carga: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        return ['ok' => false, 'error' => 'No se pudo cargar la demostración (no se ha guardado nada): ' . $e->getMessage()];
    }
    mt_srand();
    $total = (int) $pdo->query('SELECT COUNT(*) FROM tec_demo_registro')->fetchColumn();
    $msg = sprintf('Demostración cargada: %s filas en %s s (%s órdenes, %s técnicos, %s obras).', number_format($total, 0, ',', '.'),
        number_format(microtime(true) - $t0, 1, ',', '.'), number_format(count($s->ids['tec_ordenes'] ?? []), 0, ',', '.'),
        count($s->ids['tec_tecnicos'] ?? []), count($s->ids['hue_obras'] ?? []));
    if ($reales !== []) {
        $partes = [];
        foreach ($reales as $l => $n) {
            $partes[] = $n . ' ' . $l;
        }
        $msg .= ' Aviso: el módulo ya tenía datos reales (' . implode(', ', $partes) . '); se mezclan en las pantallas hasta que borres la demo.';
    }
    return ['ok' => true, 'message' => $msg, 'filas' => $total];
}

/* ─────────────── Técnicos, zonas, vehículos, credenciales, baremo ─────────────── */

function hue_demo_sembrar_tecnicos(HueDemoSembrador $s): array
{
    $pdo = $s->pdo;
    $now = $s->now;
    $ops = [];
    foreach ([['TELECO', 'Teleco', 'ambas', '#2563eb', 'excel'], ['OBREMO', 'Obremo', 'fibra', '#f59e0b', 'excel'], ['ENDESA', 'Endesa', 'reformas', '#0ea5e9', 'manual']] as [$cod, $nom, $lin, $col, $con]) {
        $id = $s->q('SELECT id FROM tec_operadoras WHERE codigo = ?', [$cod])->fetchColumn();
        $ops[$cod] = $id ? (int) $id : $s->ins('tec_operadoras', ['codigo' => $cod, 'nombre' => $nom, 'linea' => $lin, 'color' => $col, 'conector' => $con, 'api_auth' => 'none', 'sync_cada_min' => 15, 'activo' => 1, 'created_at' => $now, 'updated_at' => $now]);
    }
    $coms = [];
    foreach ($pdo->query('SELECT id, codigo FROM tec_comercializadoras')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $coms[(string) $r['codigo']] = (int) $r['id'];
    }

    // Baremo: precios de ejemplo SOLO donde la empresa aún no ha puesto precio (se restauran al borrar).
    $precios = ['MOI01' => [58, 1.0], 'MOI02' => [72, 1.3], 'MOI03' => [50, 0.9], 'MOI04' => [62, 1.1], 'MOI05' => [34, 0.6], 'MOI08' => [66, 1.2],
        'MOI09' => [82, 1.5], 'MOI10' => [110, 2.0], 'MOI11' => [42, 0.8], 'MOI15' => [14, 0.3], 'MOI16' => [18, 0.3], 'MOI25' => [38, 0.7],
        'MOI26' => [52, 1.0], 'MOI28' => [26, 0.5], 'MOI29' => [30, 0.6], 'MOI31' => [12, 0.2], 'MOI32' => [16, 0.3], 'B2B.4.1' => [65, 1.2],
        'SERVV' => [1, 0.0], 'GUARDIA-DOM' => [40, 0.7], 'REF-DESP' => [25, 0], 'REF-DIAG' => [35, 0], 'REF-HORA' => [34, 0], 'REF-URG' => [40, 0],
        'REF-ELEC' => [60, 0], 'REF-FONT' => [60, 0], 'REF-ALB' => [80, 0]];
    $act = [];
    foreach ($pdo->query('SELECT * FROM tec_actividades')->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $cod = (string) $a['codigo'];
        if (!isset($act[$cod]) || $a['operadora_id'] === null) {
            $act[$cod] = $a;
        }
    }
    foreach ($precios as $cod => [$eur, $pts]) {
        if (!isset($act[$cod])) {
            continue;
        }
        $a = $act[$cod];
        if ((int) $a['precio_cents'] !== 0 || (float) $a['puntos'] != 0.0 || (int) $a['pago_tecnico_cents'] !== 0) {
            continue; // la empresa ya lo configuró: se respeta
        }
        $nuevo = ['precio_cents' => $eur * 100, 'puntos' => $pts, 'pago_tecnico_cents' => (int) round($eur * 100 * 0.35), 'precio_festivo_cents' => (int) round($eur * 100 * 1.25)];
        $s->q('UPDATE tec_actividades SET precio_cents = ?, puntos = ?, pago_tecnico_cents = ?, precio_festivo_cents = ? WHERE id = ?',
            [$nuevo['precio_cents'], $nuevo['puntos'], $nuevo['pago_tecnico_cents'], $nuevo['precio_festivo_cents'], (int) $a['id']]);
        $s->reg('tec_actividades', (int) $a['id'], $cod, 'update', ['antes' => ['precio_cents' => (int) $a['precio_cents'], 'puntos' => (float) $a['puntos'],
            'pago_tecnico_cents' => (int) $a['pago_tecnico_cents'], 'precio_festivo_cents' => (int) $a['precio_festivo_cents']], 'demo' => $nuevo]);
    }
    $actId = [];
    foreach ($act as $cod => $a) {
        $actId[$cod] = (int) $a['id'];
    }
    // Mapeo de textos del portal → baremo (solo los que falten)
    foreach (['Alta Solo Datos' => 'MOI01', 'Alta FTTH + TV' => 'MOI01', 'Alta larga distancia' => 'MOI02', 'Averia' => 'MOI25', 'Avería' => 'MOI25',
        'Postventa' => 'MOI28', 'Alta en poste' => 'MOI08', 'Reutilizada' => 'MOI05', 'Instalación deco' => 'MOI15'] as $txt => $cod) {
        if (!isset($actId[$cod]) || $s->q('SELECT COUNT(*) FROM tec_mapeo_tipos WHERE texto_origen = ?', [$txt])->fetchColumn()) {
            continue;
        }
        $s->ins('tec_mapeo_tipos', ['operadora_id' => null, 'texto_origen' => $txt, 'actividad_id' => $actId[$cod], 'created_at' => $now]);
    }

    // Zonas de Tarragona
    $zonas = [];
    foreach ([['Tarragona ciudad', '#2563eb', '43001,43002,43003,43004,43005,43006,43007,43008', 41.1189, 1.2445, 'Tarragona'],
        ['Reus', '#16a34a', '432*', 41.1561, 1.1069, 'Reus'], ['Salou - Cambrils', '#f59e0b', '43840,43850,43481', 41.0764, 1.1398, 'Salou'],
        ['Torredembarra - Altafulla', '#9333ea', '43830,43893', 41.1459, 1.3970, 'Torredembarra'], ['Valls - Alt Camp', '#dc2626', '43800,43810,43820', 41.2862, 1.2500, 'Valls']] as $z) {
        $id = $s->ins('tec_zonas', ['nombre' => $z[0], 'color' => $z[1], 'codigos_postales' => $z[2], 'centro_lat' => $z[3], 'centro_lng' => $z[4], 'activo' => 1, 'notas' => 'Demostración', 'created_at' => $now, 'updated_at' => $now]);
        $zonas[] = ['id' => $id, 'nombre' => $z[0], 'cps' => explode(',', $z[2]), 'lat' => $z[3], 'lng' => $z[4], 'poblacion' => $z[5]];
    }

    // ¿Existe ya la clave de cifrado? (si la crea la demo, se retira al borrar si nadie más la usa)
    $teniaClave = getenv('TEC_SECRET_KEY') ? true : (hue_demo_ajuste($pdo, 'clave_cifrado') !== '');

    // 15 técnicos (12 fibra, 1 fibra+reformas, 2 reformas); 2 autónomos a destajo. Alta = inicio del periodo demo.
    $nombres = [['Jordi', 'Puig Ferrer'], ['Marc', 'Vidal Soler'], ['Sergi', 'Roca Martí'], ['Antonio', 'García López'], ['David', 'Martínez Ruiz'],
        ['Óscar', 'Sánchez Gil'], ['Pau', 'Serra Font'], ['Iván', 'Moreno Díaz'], ['Rubén', 'Navarro Castro'], ['Xavier', 'Costa Pons'],
        ['Luis', 'Romero Vega'], ['Adrián', 'Torres Sanz'], ['Miguel', 'Ortega Ramos'], ['Carlos', 'Delgado Rubio'], ['Raúl', 'Castillo Mora']];
    $colores = ['#ef4444', '#f97316', '#eab308', '#22c55e', '#14b8a6', '#06b6d4', '#3b82f6', '#6366f1', '#a855f7', '#ec4899', '#84cc16', '#0ea5e9', '#f43f5e', '#8b5cf6', '#10b981'];
    $marcas = [['Citroën', 'Berlingo'], ['Renault', 'Kangoo'], ['Peugeot', 'Partner'], ['Ford', 'Transit Connect'], ['Fiat', 'Doblò']];
    $principal = (int) ($s->q("SELECT id FROM tec_almacenes WHERE tipo = 'principal' ORDER BY id")->fetchColumn() ?: 0);
    if ($principal === 0) {
        $principal = $s->ins('tec_almacenes', ['nombre' => 'Almacén principal', 'tipo' => 'principal', 'direccion' => 'Pol. Ind. Riu Clar, C/ Coure 14, 43006 Tarragona', 'activo' => 1, 'created_at' => $now, 'updated_at' => $now]);
    }
    $altaTs = $s->ini . ' 08:00:00';
    $tecs = [];
    foreach ($nombres as $i => [$n, $a]) {
        $linea = $i < 12 ? 'fibra' : ($i === 12 ? 'ambas' : 'reformas');
        $auto = in_array($i, [4, 9], true);
        $zona = $zonas[$i % 5];
        $coste = $auto ? 0 : $s->r(2600, 3100) * 100;
        $mail = hue_demo_slug($n) . '.' . hue_demo_slug(explode(' ', $a)[0]) . '@grupohuerta.cat';
        $tid = $s->ins('tec_tecnicos', ['codigo' => sprintf('T%02d', $i + 1), 'nombre' => $n, 'apellidos' => $a, 'dni' => hue_demo_dni(40117000 + $i * 7919),
            'telefono' => '6' . $s->r(10000000, 99999999), 'email' => $mail, 'user_id' => null, 'zona_id' => $zona['id'], 'centro' => 'Tarragona', 'linea' => $linea,
            'gremios' => $linea === 'fibra' ? 'telecomunicaciones' : ($i === 14 ? 'electricidad,climatizacion' : 'electricidad,fontaneria,albanileria'),
            'tipo_contrato' => $auto ? 'autonomo' : 'plantilla', 'modalidad_pago' => $auto ? 'destajo' : 'fijo', 'coste_mensual_cents' => $coste,
            'coste_hora_cents' => $auto ? 0 : (int) round($coste / 160), 'objetivo_puntos_dia' => 6, 'color' => $colores[$i], 'fecha_alta' => $s->ini, 'estado' => 'activo',
            'notas' => $auto ? 'Autónomo: cobra a destajo por producción.' : null, 'created_at' => $altaTs, 'updated_at' => $now]);
        $mm = $marcas[$i % 5];
        $mat = hue_demo_matricula($s, $i);
        $vid = $s->ins('tec_vehiculos', ['matricula' => $mat, 'nombre' => 'Furgo ' . ($i + 1), 'marca' => $mm[0], 'modelo' => $mm[1], 'anio' => 2019 + $i % 6, 'tecnico_id' => $tid,
            'combustible' => 'diesel', 'km_actual' => $s->r(40000, 150000), 'itv_fecha' => $s->d($i === 7 ? 6 : $s->r(20, 300)), 'seguro_fecha' => $s->d($i === 2 ? 12 : $s->r(40, 360)),
            'revision_fecha' => $s->d($i === 5 ? -4 : $s->r(10, 150)), 'revision_km' => null, 'renting_mensual_cents' => $s->r(38, 48) * 1000, 'estado' => 'activo',
            'created_at' => $altaTs, 'updated_at' => $now]);
        $alm = $s->ins('tec_almacenes', ['nombre' => 'Furgoneta ' . ($i + 1) . ' · ' . $n, 'tipo' => 'furgoneta', 'vehiculo_id' => $vid, 'tecnico_id' => $tid, 'activo' => 1, 'created_at' => $altaTs, 'updated_at' => $now]);
        $s->q('UPDATE tec_vehiculos SET almacen_id = ? WHERE id = ?', [$alm, $vid]);
        $s->q('UPDATE tec_tecnicos SET vehiculo_id = ? WHERE id = ?', [$vid, $tid]);
        $s->ins('tec_vehiculo_asignaciones', ['vehiculo_id' => $vid, 'tecnico_id' => $tid, 'start_at' => $altaTs, 'end_at' => $s->hoyDt->format('Y') . '-12-31 23:59:59',
            'motivo' => 'Asignación habitual', 'estado' => 'activa', 'created_by' => $s->uid ?: null, 'created_at' => $altaTs]);
        $opsTec = $linea === 'reformas' ? [$ops['ENDESA'], $ops['TELECO']] : [$ops['OBREMO'], $ops['TELECO']];
        foreach ($opsTec as $op) {
            $s->ins('tec_credenciales', ['tecnico_id' => $tid, 'operadora_id' => $op, 'usuario' => hue_demo_slug($n) . '.' . ($i + 1), 'password_enc' => tec_encrypt($pdo, 'Demo' . ($i + 1) . '!Huerta'),
                'id_externo' => 'EXT' . (100 + $i), 'updated_by' => $s->uid ?: null, 'updated_at' => $now]);
        }
        $tecs[$i] = ['id' => $tid, 'i' => $i, 'nombre' => "$n $a", 'n' => $n, 'linea' => $linea, 'auto' => $auto, 'zona' => $zona, 'alm' => $alm, 'vid' => $vid, 'coste' => $coste];
    }
    if (!$teniaClave && hue_demo_ajuste($pdo, 'clave_cifrado') !== '') {
        $s->reg('tec_ajustes', 0, 'clave_cifrado');
    }
    // Vehículos en taller / ITV próximos (bloqueos)
    $s->ins('tec_vehiculo_bloqueos', ['vehiculo_id' => $tecs[3]['vid'], 'start_at' => $s->dt(2, '08:00:00'), 'end_at' => $s->dt(3, '18:00:00'), 'motivo' => 'taller', 'descripcion' => 'Cambio de embrague', 'estado' => 'activo', 'created_by' => $s->uid ?: null, 'created_at' => $now]);
    $s->ins('tec_vehiculo_bloqueos', ['vehiculo_id' => $tecs[7]['vid'], 'start_at' => $s->dt(6, '09:00:00'), 'end_at' => $s->dt(6, '11:00:00'), 'motivo' => 'itv', 'descripcion' => 'ITV periódica', 'estado' => 'activo', 'created_by' => $s->uid ?: null, 'created_at' => $now]);
    $s->ins('tec_vehiculo_bloqueos', ['vehiculo_id' => $tecs[10]['vid'], 'start_at' => $s->dt(-41, '08:00:00'), 'end_at' => $s->dt(-40, '17:00:00'), 'motivo' => 'revision', 'descripcion' => 'Revisión de los 90.000 km', 'estado' => 'activo', 'created_by' => $s->uid ?: null, 'created_at' => $now]);

    // Vacaciones: una semana de agosto para 4 técnicos + uno de vacaciones esta semana (sin órdenes esos días)
    $vac = [];
    $agosto = (new DateTimeImmutable($s->ini, tec_tz()))->modify('+2 months');
    $lunesAgo = $agosto->modify('monday this week') < $agosto ? $agosto->modify('next monday') : $agosto;
    foreach ([1 => 0, 5 => 7, 7 => 14, 10 => 21] as $ti => $off) {
        $ini = $lunesAgo->modify("+$off days");
        $vac[$ti][] = [$ini->format('Y-m-d'), $ini->modify('+4 days')->format('Y-m-d')];
    }
    $vac[3][] = [$s->hoy, $s->d(4)];

    return ['ops' => $ops, 'coms' => $coms, 'act' => $actId, 'zonas' => $zonas, 'tecs' => $tecs, 'principal' => $principal, 'vac' => $vac];
}

function hue_demo_slug(string $t): string
{
    $t = strtr(mb_strtolower($t), ['á' => 'a', 'à' => 'a', 'é' => 'e', 'è' => 'e', 'í' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c', '·' => '']);
    return preg_replace('/[^a-z0-9]+/', '', $t) ?? $t;
}

function hue_demo_dni(int $n): string
{
    return sprintf('%08d', $n) . 'TRWAGMYFPDXBNJZSQVHLCKE'[$n % 23];
}

function hue_demo_matricula(HueDemoSembrador $s, int $i): string
{
    $letras = ['LKM', 'MBC', 'KZX', 'LDF', 'MHN', 'LPR', 'MDV'];
    for ($k = 0; $k < 20; $k++) {
        $m = sprintf('%04d %s', (1000 + $i * 613 + $k * 97) % 9000 + 1000, $letras[($i + $k) % count($letras)]);
        if (!$s->q('SELECT COUNT(*) FROM tec_vehiculos WHERE matricula = ?', [$m])->fetchColumn()) {
            return $m;
        }
    }
    return 'DEMO ' . ($i + 1) . ' ' . substr(md5((string) microtime(true)), 0, 4);
}

function hue_demo_de_vacaciones(array $ctx, int $ti, string $fecha): bool
{
    foreach ($ctx['vac'][$ti] ?? [] as [$a, $b]) {
        if ($fecha >= $a && $fecha <= $b) {
            return true;
        }
    }
    return false;
}

/* ─────────────── Almacén: artículos, stock, EPI ─────────────── */

function hue_demo_sembrar_almacen(HueDemoSembrador $s, array &$ctx): void
{
    $now = $s->now;
    $arts = [
        ['ONT-HW', 'ONT Huawei HG8245', 'equipo', 1, 'ud', 20, 0, 'operadora'], ['RT-LIVEBOX', 'Router Livebox 6', 'equipo', 1, 'ud', 20, 0, 'operadora'],
        ['STB-4K', 'Deco STB 4K', 'equipo', 1, 'ud', 10, 0, 'operadora'], ['MESH-WIFI', 'Repetidor wifi mesh', 'equipo', 1, 'ud', 8, 3500, 'empresa'],
        ['CAB-DROP', 'Cable drop fibra', 'material', 0, 'm', 2000, 12, 'empresa'], ['CON-SCAPC', 'Conector SC/APC rápido', 'material', 0, 'ud', 300, 95, 'empresa'],
        ['PTRO', 'Roseta PTRO', 'material', 0, 'ud', 100, 210, 'empresa'], ['GRAPA', 'Grapas cable (caja 100)', 'material', 0, 'caja', 30, 350, 'empresa'],
        ['FUSION', 'Fusionadora Fujikura', 'herramienta', 1, 'ud', 0, 450000, 'empresa'], ['MED-POT', 'Medidor de potencia óptica', 'herramienta', 1, 'ud', 0, 18000, 'empresa'],
        ['EPI-CASCO', 'Casco con barboquejo', 'epi', 0, 'ud', 5, 2500, 'empresa'], ['EPI-ARNES', 'Arnés anticaídas', 'epi', 0, 'ud', 3, 9000, 'empresa'],
        ['EPI-GUANTES', 'Guantes dieléctricos', 'epi', 0, 'par', 20, 1200, 'empresa'],
    ];
    $art = [];
    foreach ($arts as $a) {
        $art[$a[0]] = $s->obtenerOCrear('tec_articulos', 'codigo', $a[0], ['nombre' => $a[1], 'categoria' => $a[2], 'serializado' => $a[3], 'unidad' => $a[4], 'stock_minimo' => $a[5],
            'coste_cents' => $a[6], 'propiedad' => $a[7], 'operadora_id' => $a[7] === 'operadora' ? $ctx['ops']['OBREMO'] : null, 'caducidad_meses' => $a[2] === 'epi' ? 24 : null,
            'activo' => 1, 'created_at' => $s->ini . ' 08:00:00', 'updated_at' => $now]);
    }
    $ctx['art'] = $art;
    $principal = $ctx['principal'];
    $stock = static function (int $alm, int $artId, float $cant) use ($s, $now): void {
        if ($s->q('SELECT COUNT(*) FROM tec_stock WHERE almacen_id = ? AND articulo_id = ?', [$alm, $artId])->fetchColumn()) {
            return;
        }
        $s->ins('tec_stock', ['almacen_id' => $alm, 'articulo_id' => $artId, 'cantidad' => $cant, 'updated_at' => $now]);
    };
    foreach (['CAB-DROP' => 6000, 'CON-SCAPC' => 900, 'PTRO' => 260, 'GRAPA' => 45, 'EPI-GUANTES' => 30, 'EPI-CASCO' => 8, 'EPI-ARNES' => 4, 'MESH-WIFI' => 0] as $c => $n) {
        $stock($principal, $art[$c], $n);
    }
    foreach ($ctx['tecs'] as $t) {
        if ($t['linea'] === 'reformas') {
            continue;
        }
        foreach (['CAB-DROP' => $s->r(120, 400), 'CON-SCAPC' => $s->r(10, 60), 'PTRO' => $s->r(3, 20), 'GRAPA' => $s->r(1, 4)] as $c => $n) {
            $stock($t['alm'], $art[$c], $n);
        }
    }
    // EPI entregados (casco + arnés), alguno a punto de caducar y uno caducado
    foreach ($ctx['tecs'] as $i => $t) {
        foreach (['EPI-CASCO', 'EPI-ARNES'] as $k => $c) {
            $cad = $i === 2 && $k === 1 ? $s->d(12) : ($i === 8 && $k === 0 ? $s->d(-9) : $s->d($s->r(60, 540)));
            $s->ins('tec_asignaciones', ['articulo_id' => $art[$c], 'tecnico_id' => $t['id'], 'cantidad' => 1, 'talla' => ['M', 'L', 'XL'][$i % 3],
                'fecha_entrega' => $s->d(-$s->r(30, 600)), 'fecha_caducidad' => $cad, 'estado' => 'entregado', 'created_at' => $now, 'updated_at' => $now]);
        }
        if ($t['linea'] !== 'reformas' && $i % 4 === 0) {
            $s->ins('tec_asignaciones', ['articulo_id' => $art['MED-POT'], 'tecnico_id' => $t['id'], 'cantidad' => 1, 'numero_serie' => 'MP-' . (5100 + $i),
                'fecha_entrega' => $s->d(-$s->r(40, 300)), 'estado' => 'entregado', 'notas' => 'Herramienta compartida de la zona', 'created_at' => $now, 'updated_at' => $now]);
        }
    }
}

/* ─────────────── Órdenes de fibra + producción ─────────────── */

function hue_demo_sembrar_ordenes_fibra(HueDemoSembrador $s, array &$ctx): void
{
    $pdo = $s->pdo;
    $ops = $ctx['ops'];
    $act = $ctx['act'];
    $comsPeso = ['PEPEPHONE' => 30, 'ORANGE' => 20, 'YOIGO' => 15, 'MASMOVIL' => 13, 'JAZZTEL' => 12, 'MARBLANCA' => 10];
    $bolsa = [];
    foreach ($comsPeso as $c => $p) {
        if (isset($ctx['coms'][$c])) {
            $bolsa = array_merge($bolsa, array_fill(0, $p, $c));
        }
    }
    $tipos = [['Alta Solo Datos', 'MOI01'], ['Alta Solo Datos', 'MOI01'], ['Alta Solo Datos', 'MOI01'], ['Alta Solo Datos', 'MOI01'], ['Alta FTTH + TV', 'MOI01'],
        ['Alta FTTH + TV', 'MOI01'], ['Alta larga distancia', 'MOI02'], ['Alta en poste', 'MOI08'], ['Reutilizada', 'MOI05'], ['Averia', 'MOI25'], ['Averia', 'MOI25'],
        ['Averia', 'MOI25'], ['Postventa', 'MOI28']];
    $franjas = [['09:00', '11:00'], ['09:00', '12:00'], ['11:00', '13:00'], ['12:00', '14:00'], ['15:00', '17:00'], ['16:00', '19:00'], ['18:00', '20:00'], ['18:00', '20:00']];
    $calles = ['Rambla Nova', 'Carrer Major', 'Avinguda Catalunya', 'Carrer de la Unió', 'Carrer de Pere Martell', 'Avinguda Roma', 'Carrer Sant Pere', 'Passeig de Prim',
        'Carrer Reial', 'Avinguda de Pau Casals', 'Carrer del Gasòmetre', 'Carrer de Sant Joan', 'Avinguda Andorra', 'Carrer Llovera', 'Passeig Jaume I'];
    $nom = ['Laura', 'Jordi', 'Montse', 'Pere', 'Núria', 'Joan', 'Andrea', 'Marta', 'Carlos', 'Susana', 'Albert', 'Meritxell', 'Josep', 'Cristina', 'Ramon', 'Elena'];
    $ape = ['Ferré', 'Llorens', 'Bosch', 'Mas', 'Vidal', 'Rius', 'Soler', 'Sabater', 'Pujol', 'Font', 'Casals', 'Roig', 'Serra', 'Figueras'];
    $horaAhora = substr($s->now, 11, 5);
    $usados = [];
    $codigo = static function (string $com) use ($s, &$usados): string {
        do {
            $c = match ($com) {
                'PEPEPHONE' => 'PP' . $s->r(80000000, 89999999) . $s->r(100, 999),
                'YOIGO' => 'ATC-' . $s->r(9000000, 9999999),
                'MARBLANCA' => 'WD_' . $s->r(13000000, 13999999),
                'ORANGE' => 'OR' . $s->r(100000000, 999999999),
                'JAZZTEL' => 'JZ' . $s->r(100000000, 999999999),
                default => 'MM' . $s->r(100000000, 999999999),
            };
        } while (isset($usados[$c]));
        $usados[$c] = 1;
        return $c;
    };
    $fibra = array_filter($ctx['tecs'], static fn($t) => $t['linea'] !== 'reformas');
    $upCreado = 'UPDATE tec_ordenes SET created_at = ?, updated_at = ? WHERE id = ?';
    $ordenes = [];
    $enCurso = [];
    $inicio = new DateTimeImmutable($s->ini, tec_tz());
    $fin = $s->hoyDt->modify('+2 days');
    for ($dia = $inicio; $dia <= $fin; $dia = $dia->modify('+1 day')) {
        $fecha = $dia->format('Y-m-d');
        $dow = (int) $dia->format('N');
        $rel = (int) round(($dia->getTimestamp() - $s->hoyDt->getTimestamp()) / 86400);
        $semana = (int) $dia->format('W');
        foreach ($fibra as $t) {
            if (hue_demo_de_vacaciones($ctx, $t['i'], $fecha)) {
                continue;
            }
            if ($t['linea'] === 'ambas') {
                $n = in_array($dow, [1, 3, 5], true) ? $s->r(2, 4) : 0;
            } elseif ($dow <= 5) {
                $n = $s->r(4, 7);
            } elseif ($dow === 6) {
                $n = ($t['i'] + $semana) % 3 === 0 ? $s->r(1, 3) : 0;
            } else {
                $n = ($t['i'] + $semana) % 8 === 0 ? 1 : 0;
            }
            if ($rel > 0 && $n > 0) {
                $n = max(3, $n - 1); // las de mañana/pasado aún se están asignando
            }
            for ($k = 0; $k < $n; $k++) {
                $com = $s->pick($bolsa);
                [$tipo, $cod] = $dow === 7 ? ['Averia', 'MOI25'] : $s->pick($tipos);
                $fr = $franjas[min($k, count($franjas) - 1)];
                $z = $t['zona'];
                $cpBase = $s->pick($z['cps']);
                $cp = str_contains($cpBase, '*') ? str_replace('*', sprintf('%02d', $s->r(1, 6)), $cpBase) : $cpBase;
                if ($rel < 0) {
                    $x = $s->r(1, 100);
                    $estado = $x <= 88 ? 'realizado' : ($x <= 94 ? 'ausente' : 'cancelada');
                } elseif ($rel === 0) {
                    if ($fr[1] <= $horaAhora) {
                        $estado = $s->r(1, 100) <= 90 ? 'realizado' : 'ausente';
                    } elseif ($fr[0] <= $horaAhora && empty($enCurso[$t['i']])) {
                        $estado = 'en_curso'; // una sola orden en curso por técnico
                        $enCurso[$t['i']] = true;
                    } else {
                        $estado = 'pendiente';
                    }
                } else {
                    $estado = 'pendiente';
                }
                $cerrada = in_array($estado, ['realizado', 'ausente', 'cancelada'], true);
                $hCierre = $cerrada ? sprintf('%s:%02d:00', substr($fr[1], 0, 2) === '09' ? '10' : sprintf('%02d', (int) substr($fr[1], 0, 2) - 1), $s->r(5, 55)) : null;
                $op = $s->r(1, 3) === 1 ? $ops['TELECO'] : $ops['OBREMO'];
                $res = tec_orden_upsert($pdo, [
                    'operadora_id' => $op, 'codigo_externo' => $codigo($com), 'marca' => $com, 'comercializadora_id' => $ctx['coms'][$com], 'linea' => 'fibra',
                    'tecnico_id' => $t['id'], 'tipo_trabajo' => $tipo, 'actividad_id' => $act[$cod] ?? null, 'fecha' => $fecha, 'franja_inicio' => $fr[0], 'franja_fin' => $fr[1],
                    'cliente_nombre' => $s->pick($nom) . ' ' . $s->pick($ape) . ' ' . $s->pick($ape), 'direccion' => $s->pick($calles) . ', ' . $s->r(1, 140) . ($s->r(0, 1) ? ', ' . $s->r(1, 6) . 'º ' . $s->r(1, 4) . 'ª' : ''),
                    'codigo_postal' => $cp, 'zona_id' => $z['id'], 'poblacion' => $z['poblacion'], 'provincia' => 'Tarragona', 'telefono' => '6' . $s->r(10000000, 99999999),
                    'email' => 'cliente' . $s->r(1000, 99999) . '@example.com', 'lat' => round($z['lat'] + $s->r(-450, 450) / 20000, 6), 'lng' => round($z['lng'] + $s->r(-450, 450) / 20000, 6),
                    'estado' => $estado, 'estado_origen' => ['realizado' => 'Realizado', 'ausente' => 'Cliente ausente', 'cancelada' => 'Anulada', 'en_curso' => 'En curso', 'pendiente' => 'Pendiente'][$estado],
                    'cerrada_at' => $cerrada ? $fecha . ' ' . $hCierre : null,
                ], $op === $ops['OBREMO'] && $s->r(1, 10) <= 7 ? 'excel' : 'manual');
                $oid = (int) $res['id'];
                $s->reg('tec_ordenes', $oid);
                $s->q($upCreado, [$rel > 0 ? $s->now : $s->d($rel - 1) . ' 18:' . sprintf('%02d', $s->r(10, 59)) . ':00', $cerrada ? $fecha . ' ' . $hCierre : $s->now, $oid]);
                $ordenes[] = ['id' => $oid, 'tec' => $t['i'], 'fecha' => $fecha, 'estado' => $estado, 'cod' => $cod, 'op' => $op, 'lat' => null];
            }
        }
    }
    $ctx['ordenes_fibra'] = $ordenes;

    // Extras apuntados por los técnicos desde la app («ID + tipo»): decos, repetidores, subidas a poste
    $extra = ['MOI15' => 'PP', 'MOI16' => 'PP', 'MOI31' => 'OR', 'MOI26' => 'ATC-'];
    foreach ($fibra as $t) {
        for ($dia = $inicio; $dia <= $s->hoyDt; $dia = $dia->modify('+1 day')) {
            if ((int) $dia->format('N') >= 6 || hue_demo_de_vacaciones($ctx, $t['i'], $dia->format('Y-m-d')) || $s->r(1, 10) > 3) {
                continue;
            }
            $c = array_rand($extra);
            if (!isset($act[$c])) {
                continue;
            }
            tec_produccion_insertar($pdo, ['tecnico_id' => $t['id'], 'fecha' => $dia->format('Y-m-d'), 'actividad_id' => $act[$c], 'operadora_id' => $ops['OBREMO'],
                'codigo_orden' => $extra[$c] . $s->r(100000000, 999999999), 'origen' => 'app', 'estado' => 'pendiente', 'notas' => $c === 'MOI16' ? 'Venta de repetidor en la instalación' : null]);
        }
    }
    // Producción de técnicos demo: fechas coherentes, validada hasta hace 3 días, algunas rechazadas
    $tecIds = array_map(static fn($t) => $t['id'], $ctx['tecs']);
    $ph = implode(',', array_fill(0, count($tecIds), '?'));
    $corte = $s->d(-3);
    $prod = $pdo->prepare("SELECT id, fecha, estado FROM tec_produccion WHERE tecnico_id IN ($ph)");
    $prod->execute($tecIds);
    $upVal = 'UPDATE tec_produccion SET estado = ?, validado_por = ?, validado_at = ?, created_at = ?, updated_at = ?, motivo_rechazo = ? WHERE id = ?';
    $upFecha = 'UPDATE tec_produccion SET created_at = ?, updated_at = ? WHERE id = ?';
    $n = 0;
    foreach ($prod->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $s->reg('tec_produccion', (int) $p['id']);
        $cre = $p['fecha'] . ' 19:' . sprintf('%02d', $s->r(0, 59)) . ':00';
        if ((string) $p['fecha'] < $corte) {
            $n++;
            $rech = $n % 97 === 0;
            $s->q($upVal, [$rech ? 'rechazado' : 'validado', $s->uid ?: null, (new DateTimeImmutable((string) $p['fecha'], tec_tz()))->modify('+2 days')->format('Y-m-d') . ' 09:30:00',
                $cre, $cre, $rech ? 'Duplicada: la operadora la liquida en otra orden' : null, (int) $p['id']]);
        } else {
            $s->q($upFecha, [$cre, $cre, (int) $p['id']]);
        }
    }
}

/* ─────────────── Averías de reformas (Endesa / Teleco) ─────────────── */

function hue_demo_sembrar_ordenes_reformas(HueDemoSembrador $s, array &$ctx): void
{
    $pdo = $s->pdo;
    $ops = $ctx['ops'];
    $act = $ctx['act'];
    $refTecs = array_values(array_filter($ctx['tecs'], static fn($t) => $t['linea'] !== 'fibra'));
    $trabajos = [
        ['ENDESA', 'electricidad', 'Salta el diferencial en cocina', 'REF-ELEC', 'Material eléctrico (diferencial 40A 30mA)', 4200, 2900],
        ['ENDESA', 'electricidad', 'Enchufe quemado en salón', 'REF-ELEC', 'Base de enchufe y regleta', 1200, 700],
        ['ENDESA', 'fontaneria', 'Fuga bajo fregadero', 'REF-FONT', 'Sifón y latiguillos', 1850, 1100],
        ['ENDESA', 'fontaneria', 'Termo eléctrico no calienta', 'REF-FONT', 'Resistencia y termostato de termo', 5400, 3600],
        ['ENDESA', 'climatizacion', 'Split no enfría', 'REF-ELEC', 'Carga de gas R32', 6500, 3900],
        ['ENDESA', 'electricidad', 'Sin luz en toda la vivienda', 'REF-ELEC', 'ICP y bornas de conexión', 3800, 2400],
        ['TELECO', 'albanileria', 'Reparar arqueta rota en acera', 'REF-ALB', 'Tapa de arqueta y mortero', 9500, 6200],
        ['TELECO', 'obra_civil', 'Canalización dañada', 'REF-ALB', 'Tubo corrugado y hormigón', 12500, 8100],
        ['TELECO', 'albanileria', 'Tapa de registro suelta', 'REF-ALB', 'Anclajes y mortero rápido', 2400, 1300],
    ];
    $calles = ['Carrer de Pere Martell', 'Avinguda Roma', 'Carrer Sant Pere', 'Passeig de Prim', 'Carrer Reial', 'Carrer de Sant Joan', 'Rambla Nova', 'Carrer Major'];
    $clientes = ['Rosa Pallarès', 'Enric Solé', 'Marta Guasch', 'Comunitat Rambla 14', 'Josep Mir', 'Anna Bofill', 'Bar La Plaça', 'Teresa Nolla', 'Ferran Queralt',
        'Comunitat Edifici Sol', 'Fleca Cal Pons', 'Glòria Casanova', 'Lluís Figueras'];
    $inicio = new DateTimeImmutable($s->ini, tec_tz());
    $mesActual = substr($s->hoy, 0, 7);
    $n = 0;
    $alta = function (array $o, string $estado, array $t, string $fecha, int $rel, ?string $cita, bool $visitar) use ($s, $pdo, $ops, $act, $calles, $clientes, &$n): int {
        $n++;
        $z = $ctx_z = $t['zona'];
        [$opc, $gremio, $txt, $refAct, $matDesc, $matPrecio, $matCoste] = $o;
        $cerrada = in_array($estado, ['realizado', 'certificada'], true);
        $res = tec_orden_upsert($pdo, [
            'operadora_id' => $ops[$opc], 'codigo_externo' => ($opc === 'ENDESA' ? 'END-' : 'TLC-R') . (250000 + $n * 37 + $s->r(0, 30)), 'linea' => 'reformas', 'marca' => $opc,
            'tecnico_id' => $t['id'] ?? null, 'tipo_trabajo' => $txt, 'actividad_id' => $act[$refAct] ?? null, 'gremio' => $gremio, 'prioridad' => $s->r(1, 10) <= 2 ? 'urgente' : 'normal',
            'fecha' => $fecha, 'cliente_nombre' => $s->pick($clientes), 'direccion' => $s->pick($calles) . ', ' . $s->r(2, 90), 'codigo_postal' => $s->pick($z['cps']) === '432*' ? '43204' : str_replace('*', '01', $s->pick($z['cps'])),
            'zona_id' => $z['id'], 'poblacion' => $z['poblacion'], 'provincia' => 'Tarragona', 'telefono' => '6' . $s->r(10000000, 99999999),
            'lat' => round($z['lat'] + $s->r(-300, 300) / 20000, 6), 'lng' => round($z['lng'] + $s->r(-300, 300) / 20000, 6), 'estado' => $estado,
            'cobertura' => $gremio === 'albanileria' && $s->r(1, 4) === 1 ? 'no_cubierto' : 'cubierto', 'cerrada_at' => $cerrada ? $fecha . ' 13:' . sprintf('%02d', $s->r(0, 59)) . ':00' : null,
            'sla_contacto_at' => $s->d(min(0, $rel)) . ' 12:00:00', 'sla_resolucion_at' => (new DateTimeImmutable($fecha, tec_tz()))->modify('+2 days')->format('Y-m-d') . ' 18:00:00',
            'cita_at' => $cita,
        ], 'manual');
        $oid = (int) $res['id'];
        $s->reg('tec_ordenes', $oid);
        $s->q('UPDATE tec_ordenes SET contactado_at = ?, created_at = ?, updated_at = ?, certificada_periodo = ? WHERE id = ?', [
            $estado === 'pendiente' ? null : $fecha . ' 09:' . sprintf('%02d', $s->r(0, 45)) . ':00', $fecha . ' 08:' . sprintf('%02d', $s->r(0, 50)) . ':00', $s->now,
            $estado === 'certificada' ? substr($fecha, 0, 7) : null, $oid]);
        if ($visitar && isset($t['id'])) {
            $h = [1.5, 2, 2.5, 3, 3.5][$s->r(0, 4)];
            $res2 = $estado === 'en_espera' ? 'pendiente_presupuesto' : ($estado === 'en_curso' ? 'pendiente_material' : 'reparado');
            $s->ins('tec_orden_visitas', ['orden_id' => $oid, 'tecnico_id' => $t['id'], 'fecha' => $fecha, 'hora_inicio' => '10:00', 'hora_fin' => sprintf('%02d:%02d', 10 + (int) $h, (int) (($h - (int) $h) * 60)),
                'horas' => $h, 'resultado' => $res2, 'notas' => $res2 === 'reparado' ? 'Reparado y probado con el cliente.' : 'Pendiente de segunda visita.', 'created_by' => $s->uid ?: null, 'created_at' => $fecha . ' 13:30:00']);
            foreach ([['desplazamiento', 'REF-DESP', 'Desplazamiento', 1, 2500, 800], ['mano_obra', 'REF-HORA', 'Mano de obra', $h, 3400, 1600], ['material', null, $matDesc, 1, $matPrecio, $matCoste]] as $p) {
                $s->ins('tec_orden_partidas', ['orden_id' => $oid, 'tipo' => $p[0], 'actividad_id' => $p[1] ? ($act[$p[1]] ?? null) : null, 'descripcion' => $p[2], 'cantidad' => $p[3],
                    'precio_cents' => $p[4], 'coste_cents' => $p[5], 'facturable' => 1, 'created_by' => $s->uid ?: null, 'created_at' => $fecha . ' 13:35:00']);
            }
            tec_orden_recalcular($pdo, $oid);
        }
        return $oid;
    };
    // Histórico cerrado (meses anteriores certificados; este mes realizadas)
    for ($dia = $inicio; $dia < $s->hoyDt->modify('-3 days'); $dia = $dia->modify('+1 day')) {
        $dow = (int) $dia->format('N');
        if ($dow >= 6) {
            continue;
        }
        $fecha = $dia->format('Y-m-d');
        $rel = (int) round(($dia->getTimestamp() - $s->hoyDt->getTimestamp()) / 86400);
        foreach ($refTecs as $t) {
            $cuantas = $t['linea'] === 'ambas' ? (in_array($dow, [2, 4], true) ? 1 : 0) : $s->r(2, 3);
            for ($k = 0; $k < $cuantas; $k++) {
                $alta($s->pick($trabajos), substr($fecha, 0, 7) < $mesActual ? 'certificada' : 'realizado', $t, $fecha, $rel, $fecha . ' 10:00:00', true);
            }
        }
    }
    // Situación de estos días (cola viva de la línea de reformas)
    $vivas = [[$trabajos[0], 'en_curso', 0, 0], [$trabajos[2], 'citada', 1, 1], [$trabajos[5], 'pendiente', 2, 0], [$trabajos[6], 'en_espera', 0, -2],
        [$trabajos[7], 'realizado', 1, -1], [$trabajos[4], 'realizado', 0, -2], [$trabajos[1], 'pendiente', 1, 0], [$trabajos[8], 'citada', 0, 1], [$trabajos[3], 'realizado', 1, -3]];
    foreach ($vivas as $j => [$o, $estado, $ti, $rel]) {
        $t = $refTecs[$ti % count($refTecs)];
        if ($estado === 'pendiente' && $j === 2) {
            $t = ['zona' => $t['zona']]; // emergencia aún sin técnico
        }
        $oid = $alta($o, $estado, $t, $s->d(min(0, $rel)), $rel, in_array($estado, ['citada', 'en_curso'], true) ? $s->d(max(0, $rel)) . ' 10:00:00' : null, in_array($estado, ['en_curso', 'en_espera', 'realizado'], true));
        if ($j === 2) {
            $s->q("UPDATE tec_ordenes SET prioridad = 'emergencia' WHERE id = ?", [$oid]);
        }
        if ($estado === 'en_espera') {
            $s->q("UPDATE tec_ordenes SET presupuesto_estado = 'enviado', presupuesto_importe_cents = 38000, cobertura = 'no_cubierto' WHERE id = ?", [$oid]);
        }
    }
}

/* ─────────────── Campo: turnos, posiciones, jornadas, combustible, gastos, equipos ─────────────── */

function hue_demo_sembrar_campo(HueDemoSembrador $s, array &$ctx): void
{
    $pdo = $s->pdo;
    $now = $s->now;
    $tt = tec_turno_tipos();
    // Cuadrante: semana actual y siguiente
    $lunes = $s->hoyDt->modify('monday this week');
    foreach ($ctx['tecs'] as $t) {
        for ($k = 0; $k < 14; $k++) {
            $f = $lunes->modify("+$k days")->format('Y-m-d');
            $dw = $k % 7;
            $tipo = $dw < 5 ? ($t['i'] % 3 === 0 ? 'partido' : 'manana') : (($dw === 5 && ($t['i'] + $k) % 5 === 0) ? 'guardia_sab' : (($dw === 6 && ($t['i'] + $k) % 7 === 1) ? 'guardia_dom' : 'libre'));
            if (hue_demo_de_vacaciones($ctx, $t['i'], $f)) {
                $tipo = 'vacaciones';
            }
            $s->ins('tec_turnos', ['tecnico_id' => $t['id'], 'fecha' => $f, 'tipo' => $tipo, 'hora_inicio' => $tt[$tipo]['ini'] ?: null, 'hora_fin' => $tt[$tipo]['fin'] ?: null,
                'zona_id' => $t['zona']['id'], 'created_at' => $now, 'updated_at' => $now]);
        }
    }
    // Posiciones de hoy: recorrido por sus órdenes (solo hasta la hora actual)
    $horaAhora = substr($now, 11, 8);
    $ordHoy = $pdo->prepare('SELECT lat, lng, franja_inicio, franja_fin, estado FROM tec_ordenes WHERE tecnico_id = ? AND fecha = ? ORDER BY franja_inicio, id');
    foreach ($ctx['tecs'] as $t) {
        if (hue_demo_de_vacaciones($ctx, $t['i'], $s->hoy)) {
            continue;
        }
        $z = $t['zona'];
        $pts = [[round($z['lat'] + 0.004, 6), round($z['lng'] - 0.003, 6), '07:58:00']];
        $ordHoy->execute([$t['id'], $s->hoy]);
        foreach ($ordHoy->fetchAll(PDO::FETCH_ASSOC) as $o) {
            if ($o['lat'] === null) {
                continue;
            }
            $pts[] = [(float) $o['lat'] + $s->r(-5, 5) / 100000, (float) $o['lng'] + $s->r(-5, 5) / 100000, sprintf('%s:%02d:00', substr((string) $o['franja_inicio'], 0, 2), $s->r(5, 50))];
        }
        $ultimo = null;
        foreach ($pts as $p) {
            $hora = $p[2];
            if ($hora > $horaAhora) {
                break;
            }
            tec_posicion_registrar($pdo, $t['id'], (float) $p[0], (float) $p[1], $s->r(5, 30), 'app', $s->hoy . ' ' . $hora);
            $ultimo = $p;
        }
        if ($ultimo !== null && $horaAhora >= '08:15:00' && $horaAhora <= '20:30:00') {
            // último ping reciente (la app envía la posición cada pocos minutos)
            $ts = (new DateTimeImmutable($s->now, tec_tz()))->modify('-' . $s->r(1, 9) . ' minutes')->format('H:i:s');
            if ($ts > $ultimo[2]) {
                tec_posicion_registrar($pdo, $t['id'], (float) $ultimo[0] + $s->r(-8, 8) / 100000, (float) $ultimo[1] + $s->r(-8, 8) / 100000, $s->r(5, 25), 'app', $s->hoy . ' ' . $ts);
            }
        }
        if ($ultimo === null && $horaAhora >= '07:30:00') {
            tec_posicion_registrar($pdo, $t['id'], (float) $pts[0][0], (float) $pts[0][1], 15, 'app', $s->hoy . ' ' . $horaAhora);
        }
    }
    $pos = $pdo->prepare('SELECT id FROM tec_posiciones WHERE tecnico_id = ?');
    foreach ($ctx['tecs'] as $t) {
        $pos->execute([$t['id']]);
        foreach ($pos->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            $s->reg('tec_posiciones', (int) $pid);
        }
    }
    // Combustible semanal, partes de furgoneta de los últimos días laborables y gastos de campo
    $inicio = new DateTimeImmutable($s->ini, tec_tz());
    foreach ($ctx['tecs'] as $t) {
        $km = $s->r(60000, 140000);
        for ($dia = $inicio->modify('+' . $s->r(0, 4) . ' days'); $dia <= $s->hoyDt; $dia = $dia->modify('+7 days')) {
            $km += $s->r(450, 780);
            $l = $s->r(36, 52);
            $s->ins('tec_combustible', ['vehiculo_id' => $t['vid'], 'tecnico_id' => $t['id'], 'fecha' => $dia->format('Y-m-d'), 'litros' => $l, 'importe_cents' => (int) round($l * $s->r(148, 162)),
                'km' => $km, 'estacion' => $s->pick(['Repsol Tarragona', 'Cepsa Reus', 'BP Salou', 'Petronor Valls', 'Galp Torredembarra']), 'tarjeta' => 'SOLRED-' . sprintf('%02d', $t['i'] + 1),
                'created_by' => $s->uid ?: null, 'created_at' => $dia->format('Y-m-d') . ' 19:00:00']);
        }
        $s->q('UPDATE tec_vehiculos SET km_actual = ? WHERE id = ?', [$km + $s->r(20, 300), $t['vid']]);
        $kmj = $km - 1400;
        for ($d = 14; $d >= 1; $d--) {
            $f = $s->d(-$d);
            if ((int) (new DateTimeImmutable($f, tec_tz()))->format('N') >= 6 || hue_demo_de_vacaciones($ctx, $t['i'], $f)) {
                continue;
            }
            $rec = $s->r(60, 150);
            $s->ins('tec_vehiculo_jornadas', ['vehiculo_id' => $t['vid'], 'tecnico_id' => $t['id'], 'fecha' => $f, 'km_inicio' => $kmj, 'km_fin' => $kmj + $rec,
                'entrada_at' => $f . ' 07:5' . $s->r(0, 9) . ':00', 'salida_at' => $f . ' 16:0' . $s->r(0, 9) . ':00', 'origen' => 'app',
                'incidencias' => $d === 3 && $t['i'] === 3 ? 'Ruido en el embrague al arrancar' : null, 'created_by' => $s->uid ?: null, 'created_at' => $f . ' 16:10:00', 'updated_at' => $f . ' 16:10:00']);
            $kmj += $rec + $s->r(0, 15);
        }
        for ($m = 0; $m < 4; $m++) {
            for ($g = 0; $g < $s->r(1, 3); $g++) {
                $f = $inicio->modify("+$m months")->modify('+' . $s->r(1, 27) . ' days');
                if ($f > $s->hoyDt) {
                    continue;
                }
                $c = $s->pick(['dieta', 'dieta', 'peaje', 'parking', 'lavado']);
                $imp = ['dieta' => $s->r(1100, 2400), 'peaje' => $s->r(600, 1800), 'parking' => $s->r(250, 900), 'lavado' => $s->r(800, 1500)][$c];
                $s->ins('tec_gastos', ['tecnico_id' => $t['id'], 'vehiculo_id' => $t['vid'], 'fecha' => $f->format('Y-m-d'), 'concepto' => $c, 'importe_cents' => $imp,
                    'notas' => ['dieta' => 'Comida en ruta', 'peaje' => 'AP-7', 'parking' => 'Zona azul', 'lavado' => 'Lavado furgoneta'][$c], 'created_by' => $s->uid ?: null, 'created_at' => $f->format('Y-m-d') . ' 18:00:00']);
            }
        }
    }
    $s->ins('tec_gastos', ['tecnico_id' => $ctx['tecs'][10]['id'], 'vehiculo_id' => $ctx['tecs'][10]['vid'], 'fecha' => $s->d(-40), 'concepto' => 'reparacion', 'importe_cents' => 28600,
        'notas' => 'Revisión 90.000 km (aceite y filtros)', 'created_by' => $s->uid ?: null, 'created_at' => $s->dt(-40, '17:30:00')]);
    $s->ins('tec_gastos', ['tecnico_id' => $ctx['tecs'][6]['id'], 'vehiculo_id' => $ctx['tecs'][6]['vid'], 'fecha' => $s->d(-18), 'concepto' => 'reparacion', 'importe_cents' => 34200,
        'notas' => 'Dos neumáticos delanteros', 'created_by' => $s->uid ?: null, 'created_at' => $s->dt(-18, '12:00:00')]);

    // Equipos serializados: en almacén, en furgoneta, instalados en órdenes realizadas, averiados; un traspaso pendiente
    $art = $ctx['art'];
    $principal = $ctx['principal'];
    $realizadas = array_values(array_filter($ctx['ordenes_fibra'], static fn($o) => $o['estado'] === 'realizado' && in_array($o['cod'], ['MOI01', 'MOI02', 'MOI08', 'MOI05'], true) && $o['fecha'] >= $s->d(-25)));
    shuffle($realizadas);
    $serie = 0;
    $enFurgo = [];
    foreach (['ONT-HW' => 'HWTC', 'RT-LIVEBOX' => 'LB6', 'STB-4K' => 'STB', 'MESH-WIFI' => 'MSH'] as $c => $pref) {
        for ($k = 0; $k < 45; $k++) {
            $serie++;
            $x = $s->r(1, 100);
            $t = $ctx['tecs'][$s->r(0, 12)];
            [$estado, $alm, $tec] = $x <= 30 ? ['en_almacen', $principal, null] : ($x <= 72 ? ['en_furgoneta', $t['alm'], $t['id']] : ($x <= 94 ? ['instalado', null, $t['id']] : ['averiado', $principal, null]));
            $ord = null;
            if ($estado === 'instalado' && $c !== 'MESH-WIFI') {
                $ord = array_pop($realizadas);
                if ($ord === null) {
                    $estado = 'en_almacen';
                    $alm = $principal;
                    $tec = null;
                } else {
                    $tec = $ctx['tecs'][$ord['tec']]['id'];
                }
            }
            do {
                $ns = sprintf('%s%08X', $pref, 0x1A2B0000 + $serie * 7 + $s->r(0, 3));
                $serie++;
            } while ($s->q('SELECT COUNT(*) FROM tec_equipos WHERE numero_serie = ?', [$ns])->fetchColumn());
            $alta = $s->d(-$s->r(60, 100)) . ' 09:00:00';
            $eid = $s->ins('tec_equipos', ['articulo_id' => $art[$c], 'numero_serie' => $ns, 'mac' => sprintf('00:1A:%02X:%02X:%02X:%02X', $s->r(0, 255), $s->r(0, 255), $s->r(0, 255), $s->r(0, 255)),
                'estado' => $estado, 'almacen_id' => $alm, 'tecnico_id' => $tec, 'orden_id' => $ord['id'] ?? null, 'codigo_orden' => null, 'cliente_ref' => $ord ? 'Orden ' . $ord['id'] : null,
                'instalado_at' => $ord ? $ord['fecha'] . ' 12:00:00' : null, 'notas' => $estado === 'averiado' ? 'No sincroniza: pendiente de devolver a la operadora' : null, 'created_at' => $alta, 'updated_at' => $now]);
            $s->ins('tec_movimientos', ['tipo' => 'entrada', 'articulo_id' => $art[$c], 'equipo_id' => $eid, 'cantidad' => 1, 'almacen_destino_id' => $principal, 'estado' => 'confirmado',
                'usuario_id' => $s->uid ?: null, 'notas' => 'Entrada de material de la operadora', 'created_at' => $alta, 'confirmado_at' => $alta]);
            if (in_array($estado, ['en_furgoneta', 'instalado'], true)) {
                $tt2 = $ord ? $ctx['tecs'][$ord['tec']] : $t;
                $carga = $ord ? (new DateTimeImmutable($ord['fecha'], tec_tz()))->modify('-' . $s->r(2, 9) . ' days')->format('Y-m-d') . ' 08:10:00' : $s->d(-$s->r(2, 20)) . ' 08:10:00';
                $s->ins('tec_movimientos', ['tipo' => 'carga_furgoneta', 'articulo_id' => $art[$c], 'equipo_id' => $eid, 'cantidad' => 1, 'almacen_origen_id' => $principal, 'almacen_destino_id' => $tt2['alm'],
                    'tecnico_destino_id' => $tt2['id'], 'estado' => 'confirmado', 'usuario_id' => $s->uid ?: null, 'created_at' => $carga, 'confirmado_at' => $carga]);
                if ($ord) {
                    $s->q('UPDATE tec_equipos SET codigo_orden = (SELECT codigo_externo FROM tec_ordenes WHERE id = ?) WHERE id = ?', [$ord['id'], $eid]);
                    $s->ins('tec_movimientos', ['tipo' => 'instalacion', 'articulo_id' => $art[$c], 'equipo_id' => $eid, 'cantidad' => 1, 'almacen_origen_id' => $tt2['alm'], 'tecnico_origen_id' => $tt2['id'],
                        'orden_id' => $ord['id'], 'estado' => 'confirmado', 'usuario_id' => $s->uid ?: null, 'created_at' => $ord['fecha'] . ' 12:00:00', 'confirmado_at' => $ord['fecha'] . ' 12:00:00']);
                } else {
                    $enFurgo[] = [$eid, $t, $art[$c]];
                }
            }
            if ($estado === 'averiado') {
                $s->ins('tec_movimientos', ['tipo' => 'averia', 'articulo_id' => $art[$c], 'equipo_id' => $eid, 'cantidad' => 1, 'almacen_destino_id' => $principal, 'estado' => 'confirmado',
                    'usuario_id' => $s->uid ?: null, 'notas' => 'Devuelto por el técnico: averiado', 'created_at' => $s->dt(-$s->r(1, 10), '17:00:00'), 'confirmado_at' => $s->dt(-1, '09:00:00')]);
            }
        }
    }
    // Dos traspasos entre técnicos en campo: uno pendiente de aceptar y otro confirmado
    foreach (array_slice($enFurgo, 0, 2) as $k => [$eid, $t, $aid]) {
        $dest = $ctx['tecs'][($t['i'] + 1) % 12];
        if ($k === 0) {
            $s->q("UPDATE tec_equipos SET estado = 'transito' WHERE id = ?", [$eid]);
        } else {
            $s->q("UPDATE tec_equipos SET almacen_id = ?, tecnico_id = ? WHERE id = ?", [$dest['alm'], $dest['id'], $eid]);
        }
        $s->ins('tec_movimientos', ['tipo' => 'traspaso_tecnico', 'articulo_id' => $aid, 'equipo_id' => $eid, 'cantidad' => 1, 'almacen_origen_id' => $t['alm'], 'almacen_destino_id' => $dest['alm'],
            'tecnico_origen_id' => $t['id'], 'tecnico_destino_id' => $dest['id'], 'estado' => $k === 0 ? 'pendiente' : 'confirmado', 'usuario_id' => $s->uid ?: null,
            'notas' => $k === 0 ? 'Me quedé sin ONT en Reus' : 'Le paso un router para su última alta', 'created_at' => $k === 0 ? $now : $s->dt(-1, '12:40:00'), 'confirmado_at' => $k === 0 ? null : $s->dt(-1, '12:55:00')]);
    }
}

/** Material fungible consumido: un apunte semanal por técnico según las altas realizadas. */
function hue_demo_sembrar_consumos(HueDemoSembrador $s, array $ctx): void
{
    $art = $ctx['art'];
    $sem = [];
    foreach ($ctx['ordenes_fibra'] as $o) {
        if ($o['estado'] !== 'realizado' || !in_array($o['cod'], ['MOI01', 'MOI02', 'MOI08', 'MOI05'], true)) {
            continue;
        }
        $viernes = (new DateTimeImmutable($o['fecha'], tec_tz()))->modify('friday this week')->format('Y-m-d');
        $sem[$o['tec']][$viernes] = ($sem[$o['tec']][$viernes] ?? 0) + 1;
    }
    foreach ($sem as $ti => $porSemana) {
        $t = $ctx['tecs'][$ti];
        foreach ($porSemana as $viernes => $altas) {
            $f = min($viernes, $s->hoy) . ' 17:30:00';
            foreach (['CAB-DROP' => 22, 'CON-SCAPC' => 2, 'PTRO' => 0.5] as $c => $porAlta) {
                if (round($altas * $porAlta) <= 0) {
                    continue;
                }
                $s->ins('tec_movimientos', ['tipo' => 'consumo', 'articulo_id' => $art[$c], 'cantidad' => round($altas * $porAlta), 'almacen_origen_id' => $t['alm'], 'tecnico_origen_id' => $t['id'],
                    'estado' => 'confirmado', 'usuario_id' => $s->uid ?: null, 'notas' => 'Consumo semanal en altas (' . $altas . ')', 'created_at' => $f, 'confirmado_at' => $f]);
            }
        }
    }
}

/* ─────────────── Administración: trabajadores, fichas, nóminas, PRL, ausencias ─────────────── */

function hue_demo_sembrar_plantilla(HueDemoSembrador $s, array $ctx): array
{
    $now = $s->now;
    $cat = [];
    foreach (['oficial_1a' => ['Oficial 1ª', 24.50], 'oficial_2a' => ['Oficial 2ª', 22.10], 'peon' => ['Peón', 19.80], 'electricista' => ['Electricista', 26.00],
        'fontanero' => ['Fontanero', 25.50], 'encargado' => ['Encargado', 29.00], 'alicatador' => ['Alicatador', 24.00], 'pintor' => ['Pintor', 22.50],
        'tecnico_telecom' => ['Técnico telecomunicaciones', 20.50], 'administrativo' => ['Administrativo/a', 18.50]] as $k => [$l, $ch]) {
        $cat[$k] = $s->obtenerOCrear('hue_categorias', 'nombre', $k, ['label' => $l, 'coste_hora_convenio' => $ch, 'coste_hora_real' => null]);
    }
    $mo = ['oficial_1a' => 24.50, 'oficial_2a' => 22.10, 'peon' => 19.80, 'electricista' => 26.00, 'fontanero' => 25.50, 'encargado' => 29.00, 'alicatador' => 24.00, 'pintor' => 22.50];
    $trab = [];
    $fichas = [];
    // Técnicos: su ficha de trabajador enlazada (tec_tecnicos.trabajador_id)
    $catTec = [12 => ['oficial_1a', 24.90], 13 => ['oficial_1a', 23.80], 14 => ['electricista', 26.50]];
    foreach ($ctx['tecs'] as $i => $t) {
        [$c, $ch] = $catTec[$i] ?? ['tecnico_telecom', $t['auto'] ? 0.0 : round($t['coste'] / 100 / 160, 2)];
        $id = $s->ins('hue_trabajadores', ['nombre' => $t['nombre'], 'categoria' => $c, 'coste_hora' => $ch, 'telefono' => '6' . $s->r(10000000, 99999999),
            'email' => hue_demo_slug($t['n']) . '.' . ($i + 1) . '@grupohuerta.cat', 'estado' => 'activo', 'fecha_alta' => $s->ini, 'es_jefe_obra' => 0, 'user_id' => null, 'created_at' => $s->ini . ' 08:00:00']);
        $s->q('UPDATE tec_tecnicos SET trabajador_id = ? WHERE id = ?', [$id, $t['id']]);
        $trab['t' . $i] = ['id' => $id, 'ch' => $ch, 'nombre' => $t['nombre'], 'coste' => $t['auto'] ? 0 : $t['coste'], 'tec' => $i];
        $fichas[$id] = ['dni' => hue_demo_dni(40117000 + $i * 7919), 'puesto' => $t['linea'] === 'fibra' ? 'Técnico instalador FTTH' : 'Técnico de mantenimiento y reformas', 'linea' => null,
            'contrato' => $t['auto'] ? 'otro' : ($i === 11 ? 'temporal' : 'indefinido'), 'prueba' => $i === 11 ? $s->d(9) : null, 'fin' => $i === 11 ? $s->d(160) : null, 'nac' => (1975 + $i * 2) . '-0' . (1 + $i % 9) . '-1' . ($i % 9)];
    }
    // Resto del equipo (reformas y oficina)
    foreach ([
        'antonio' => ['Josep Huerta Vidal', 'encargado', 29.00, '650 118 402', 'reformes@grupohuerta.cat', 'activo', '-2200 days', 1, 350000, 'reformas', 'Jefe de obra'],
        'montse' => ['Montse Huerta Puig', 'administrativo', 18.50, '650 118 400', 'administracio@grupohuerta.cat', 'activo', '-2900 days', 0, 265000, 'oficina', 'Administración y RRHH'],
        'rafael' => ['Pere Solé Martí', 'oficial_2a', 22.60, '611 300 782', 'psole@grupohuerta.cat', 'baja', '-1400 days', 0, 200000, 'reformas', 'Oficial de 2ª'],
        'daniel' => ['Àlex Ferrer Gil', 'peon', 19.40, '622 481 990', 'aferrer@grupohuerta.cat', 'activo', '-420 days', 0, 215000, 'reformas', 'Peón de obra'],
        'francisco' => ['Francesc Batet Roig', 'fontanero', 25.20, '699 615 208', 'fbatet@grupohuerta.cat', 'activo', '-2600 days', 0, 290000, 'reformas', 'Fontanero'],
        'andres' => ['Andreu Pons Valls', 'pintor', 23.00, '633 570 441', 'apons@grupohuerta.cat', 'activo', '-700 days', 0, 255000, 'reformas', 'Pintor'],
    ] as $k => [$nom, $c, $ch, $tel, $mail, $est, $alta, $jefe, $coste, $linea, $puesto]) {
        $id = $s->ins('hue_trabajadores', ['nombre' => $nom, 'categoria' => $c, 'coste_hora' => $ch, 'telefono' => $tel, 'email' => $mail, 'estado' => $est,
            'fecha_alta' => $s->d((int) $alta), 'es_jefe_obra' => $jefe, 'user_id' => null, 'created_at' => $s->ini . ' 08:00:00']);
        $trab[$k] = ['id' => $id, 'ch' => $ch, 'nombre' => $nom, 'coste' => $coste, 'tec' => null];
        $fichas[$id] = ['dni' => hue_demo_dni(39800000 + count($trab) * 5381), 'puesto' => $puesto, 'linea' => $linea, 'contrato' => $k === 'daniel' ? 'temporal' : 'indefinido',
            'prueba' => null, 'fin' => $k === 'daniel' ? $s->d(18) : null, 'nac' => (1968 + count($trab)) . '-0' . (1 + count($trab) % 9) . '-2' . (count($trab) % 8)];
    }
    // Alias del fork (partes de obra)
    $trab['manuel'] = $trab['t12'];
    $trab['jose'] = $trab['t13'];
    $trab['sergio'] = $trab['t14'];
    foreach ($fichas as $id => $f) {
        $s->ins('hue_rrhh_fichas', ['trabajador_id' => $id, 'dni' => $f['dni'], 'num_ss' => '43/' . $s->r(10000000, 99999999) . '/' . $s->r(10, 99), 'fecha_nacimiento' => $f['nac'],
            'puesto' => $f['puesto'], 'linea' => $f['linea'], 'tipo_contrato' => $f['contrato'], 'jornada' => 'completa', 'fecha_fin_contrato' => $f['fin'], 'fecha_fin_prueba' => $f['prueba'],
            'notas' => null, 'updated_by' => $s->uid ?: null, 'created_at' => $now, 'updated_at' => $now]);
    }
    // Nóminas de los tres meses cerrados (coste empresa = bruto + SS empresa; pagas prorrateadas)
    $inicio = new DateTimeImmutable($s->ini, tec_tz());
    $vistos = [];
    for ($m = 0; $m < 3; $m++) {
        $per = $inicio->modify("+$m months")->format('Y-m');
        foreach ($trab as $k => $w) {
            if (isset($vistos[$w['id'] . $per]) || $w['coste'] <= 0) {
                continue;
            }
            $vistos[$w['id'] . $per] = 1;
            $coste = (int) round($w['coste'] * (1 + $s->r(-15, 25) / 1000));
            $hx = $w['tec'] !== null && $s->r(1, 3) === 1 ? $s->r(4, 12) : 0;
            $hxC = $hx * 1650;
            $dietas = $w['tec'] !== null ? $s->r(0, 9) * 1000 : 0;
            $bruto = (int) round(($coste - (int) round(($hxC + $dietas) * 0.318)) / 1.318) + $hxC + $dietas;
            $ssE = $coste - $bruto;
            $ssT = (int) round($bruto * 0.0647);
            $irpf = (int) round($bruto * ($bruto > 250000 ? 0.16 : 0.12));
            $s->ins('hue_nominas', ['trabajador_id' => $w['id'], 'periodo' => $per, 'tipo' => 'mensual', 'bruto_cents' => $bruto, 'ss_trabajador_cents' => $ssT, 'irpf_cents' => $irpf,
                'neto_cents' => $bruto - $ssT - $irpf, 'ss_empresa_cents' => $ssE, 'otros_costes_cents' => 0, 'coste_empresa_cents' => $bruto + $ssE, 'horas_extra' => $hx, 'horas_extra_cents' => $hxC,
                'dietas_cents' => $dietas, 'origen' => 'importacion', 'notas' => $k === 'rafael' && $m === 2 ? 'Incapacidad temporal desde el día ' . (int) substr($s->d(-12), 8, 2) : 'Pagas extra prorrateadas',
                'created_by' => $s->uid ?: null, 'created_at' => $inicio->modify('+' . ($m + 1) . ' months')->format('Y-m') . '-03 10:00:00', 'updated_at' => $now]);
        }
    }
    // Evaluaciones de desempeño
    foreach ([['t0', 8, 'Referente de la zona de Tarragona: cero repeticiones de avería.', ['Mantener < 2 % de reincidencias' => 'cumplido', 'Formar a un técnico nuevo' => 'parcial']],
        ['t1', 7, 'Buen ritmo de altas; mejorar el registro de equipos en la app.', ['Registrar el 100 % de los equipos instalados' => 'parcial', 'Objetivo de 6 puntos/día' => 'cumplido']],
        ['daniel', 6, 'Cumple, pero necesita renovar la formación PRL.', ['Renovar PRL 20 h' => 'no_cumplido', 'Orden y limpieza en obra' => 'cumplido']]] as [$k, $p, $com, $objs]) {
        $eid = $s->ins('hue_evaluaciones', ['trabajador_id' => $trab[$k]['id'], 'evaluador_user_id' => $s->uid ?: null, 'evaluador_nombre' => 'Josep Huerta', 'fecha' => $s->d(-20),
            'periodo' => substr($s->d(-20), 0, 4) . '-S1', 'puntuacion' => $p, 'comentarios' => $com, 'plan_mejora' => $p < 7 ? 'Curso PRL antes de fin de trimestre.' : null, 'created_at' => $now, 'updated_at' => $now]);
        $o = 0;
        foreach ($objs as $tit => $est) {
            $s->ins('hue_evaluacion_objetivos', ['evaluacion_id' => $eid, 'titulo' => $tit, 'estado' => $est, 'orden' => ++$o]);
        }
    }
    // Ausencias (coherentes con los días sin órdenes)
    $aus = [[$trab['manuel']['id'], 'vacaciones', $s->d(20), $s->d(34), null, 'Vacaciones aprobadas'], [$trab['rafael']['id'], 'baja', $s->d(-12), $s->d(18), null, 'Baja por lumbalgia · parte médico semanal'],
        [$trab['francisco']['id'], 'permiso', $s->d(-25), $s->d(-24), 'mañana', 'Permiso por mudanza']];
    foreach ($ctx['vac'] as $ti => $rangos) {
        foreach ($rangos as [$a, $b]) {
            $aus[] = [$trab['t' . $ti]['id'], 'vacaciones', $a, $b, null, 'Vacaciones de verano'];
        }
    }
    foreach ($aus as $a) {
        $s->ins('hue_ausencias', ['trabajador_id' => $a[0], 'tipo' => $a[1], 'fecha_inicio' => $a[2], 'fecha_fin' => $a[3], 'turno' => $a[4], 'notas' => $a[5], 'created_at' => $now]);
    }
    // EPI y formación PRL
    foreach ([['manuel', 'Casco + botas de seguridad S3', -90, 'Renovación anual'], ['daniel', 'Guantes anticorte y gafas de protección', -45, null], ['sergio', 'Guantes dieléctricos clase 0', -120, 'Verificados antes de entrega'],
        ['jose', 'Arnés anticaídas + línea de vida', -30, 'Para trabajos en fachada'], ['andres', 'Mascarilla FFP2 y mono desechable', -15, 'Lijado y pintura']] as [$k, $epi, $d, $n]) {
        $s->ins('hue_epis', ['trabajador_id' => $trab[$k]['id'], 'epi' => $epi, 'fecha_entrega' => $s->d($d), 'notas' => $n]);
    }
    $prl = [['antonio', 'PRL 60h · Nivel básico + recurso preventivo', 'vigente', -400, 695], ['sergio', 'PRL 20h · Electricidad', 'vigente', -200, 530], ['jose', 'Trabajos en altura', 'vigente', -710, 20],
        ['daniel', 'PRL 20h · Albañilería', 'caducada', -800, -70]];
    for ($i = 0; $i < 12; $i++) {
        $prl[] = ['t' . $i, 'PRL 20h · Telecomunicaciones y trabajos en altura', $i === 6 ? 'caducada' : 'vigente', -$s->r(200, 700), $i === 3 ? 15 : ($i === 6 ? -10 : $s->r(60, 700))];
    }
    foreach ($prl as [$k, $f, $e, $d1, $d2]) {
        $s->ins('hue_prl', ['trabajador_id' => $trab[$k]['id'], 'formacion' => $f, 'estado' => $e, 'fecha' => $s->d($d1), 'fecha_caducidad' => $s->d($d2)]);
    }
    $ctx['trab'] = $trab;
    $ctx['mo'] = $mo;
    return $ctx;
}

/* ─────────────── Reformas: obras, presupuestos, compras, certificaciones, cobros ─────────────── */

function hue_demo_sembrar_obras(HueDemoSembrador $s, array $ctx): void
{
    $pdo = $s->pdo;
    $now = $s->now;
    $uid = $s->uid ?: null;
    $trab = $ctx['trab'];
    $mo = $ctx['mo'];
    $rel = static fn(string $m): string => $s->d((int) $m);
    $relT = static fn(string $m): string => $s->d((int) $m) . ' ' . sprintf('%02d:%02d:00', 9 + abs((int) $m) % 8, abs((int) $m * 7) % 60);

    // Clientes del CRM: SOLO LECTURA. Sin clientes → client_id 0 (las vistas lo muestran como «—»).
    $crm = [];
    try {
        $crm = array_map('intval', $pdo->query('SELECT id FROM clients ORDER BY id LIMIT 7')->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        $crm = [];
    }
    $cli = [];
    foreach (['nuria', 'jordi', 'miramar', 'serrallo', 'anna', 'promocamp', 'clinica'] as $k => $clave) {
        $cli[$clave] = $crm === [] ? 0 : $crm[$k % count($crm)];
    }

    // Proveedores
    $prov = [];
    foreach ([
        'almacenes' => ['Materials Tarraco', 'Materials de Construcció Tarraco SL', 'B43220387', '977 541 233', 'comandes@materialstarraco.cat', '30 días fecha factura', 4, 4, 'activo'],
        'ceramicas' => ['Ceràmiques Baix Camp', 'Ceràmiques Baix Camp SA', 'A43077902', '977 332 811', 'vendes@ceramiquesbaixcamp.cat', 'Pago a entrega', 5, 5, 'activo'],
        'vega' => ['Instal·lacions Reus SL', 'Instal·lacions Reus SL', 'B43455311', '977 802 470', 'oficina@installacionsreus.cat', '60 días fecha factura', 3, 4, 'activo'],
        'maderas' => ['Fustes del Camp', 'Fustes i Taulers del Camp SL', 'B43609218', '977 760 122', 'comercial@fustesdelcamp.cat', '30 días fecha factura', 2, 3, 'inactivo'],
        'aridos' => ['Àrids i Formigons del Francolí', 'Àrids i Formigons del Francolí SL', 'B43300556', '977 613 908', 'planta@aridsfrancoli.cat', '15 días fecha factura', 3, 2, 'activo'],
    ] as $k => $r) {
        $prov[$k] = $s->ins('hue_proveedores', ['nombre' => $r[0], 'razon_social' => $r[1], 'nif' => $r[2], 'telefono' => $r[3], 'email' => $r[4], 'condiciones_pago' => $r[5],
            'puntualidad' => $r[6], 'calidad' => $r[7], 'estado' => $r[8], 'created_at' => $s->ini . ' 09:00:00']);
    }
    // Materiales (se reutilizan si la empresa ya tiene ese código)
    $mat = [];
    foreach ([['MAT-001', 'Cemento gris CEM II/B-L 32,5N saco 25 kg', 'albanileria', 'saco'], ['MAT-002', 'Arena de río lavada 0/4', 'albanileria', 'm3'],
        ['MAT-003', 'Ladrillo cerámico hueco doble 24x11,5x7', 'albanileria', 'ud'], ['MAT-004', 'Yeso de proyección YG saco 20 kg', 'albanileria', 'saco'],
        ['MAT-005', 'Azulejo porcelánico rectificado 60x60', 'revestimientos', 'm2'], ['MAT-006', 'Gres antideslizante C3 45x45', 'revestimientos', 'm2'],
        ['MAT-007', 'Plato de ducha de resina 120x80', 'fontaneria', 'ud'], ['MAT-008', 'Grifería termostática de ducha cromada', 'fontaneria', 'ud'],
        ['MAT-009', 'Inodoro compacto salida dual', 'fontaneria', 'ud'], ['MAT-010', 'Tubería PEX 16 mm con vaina', 'fontaneria', 'ml'],
        ['MAT-011', 'Cable H07V-K 2,5 mm² (rollo 100 m)', 'electricidad', 'ud'], ['MAT-012', 'Mecanismo interruptor/enchufe gama media', 'electricidad', 'ud'],
        ['MAT-013', 'Cuadro eléctrico vivienda 24 módulos + protecciones', 'electricidad', 'ud'], ['MAT-014', 'Tarima flotante laminada AC5 roble', 'carpinteria', 'm2'],
        ['MAT-015', 'Puerta de paso lacada blanca con premarco', 'carpinteria', 'ud'], ['MAT-016', 'Pintura plástica mate blanca 15 L', 'pintura', 'ud'],
        ['MAT-017', 'Panel aislante XPS 40 mm', 'aislamiento', 'm2'], ['MAT-018', 'Hormigón HA-25/B/20/IIa en camión', 'estructura', 'm3']] as $m) {
        $mat[$m[0]] = $s->obtenerOCrear('hue_materiales', 'codigo', $m[0], ['nombre' => $m[1], 'categoria' => $m[2], 'unidad' => $m[3], 'created_at' => $s->ini . ' 09:00:00']);
    }
    $tarifa = [];
    foreach ([['MAT-001', 'almacenes', 5.95, 'saco', 1, -20], ['MAT-001', 'aridos', 6.30, 'saco', 0, -5], ['MAT-002', 'aridos', 28.40, 'm3', 1, -35], ['MAT-002', 'almacenes', 30.10, 'm3', 0, -90],
        ['MAT-003', 'almacenes', 0.42, 'ud', 1, -60], ['MAT-003', 'aridos', 0.45, 'ud', 0, -110], ['MAT-004', 'almacenes', 4.15, 'saco', 1, -75], ['MAT-005', 'ceramicas', 22.50, 'm2', 1, -8],
        ['MAT-005', 'almacenes', 24.80, 'm2', 0, -95], ['MAT-006', 'ceramicas', 19.80, 'm2', 1, -12], ['MAT-006', 'almacenes', 21.30, 'm2', 0, -100], ['MAT-007', 'ceramicas', 420.00, 'ud', 1, -30],
        ['MAT-007', 'vega', 445.00, 'ud', 0, -70], ['MAT-008', 'vega', 195.00, 'ud', 1, -40], ['MAT-009', 'ceramicas', 385.00, 'ud', 1, -55], ['MAT-010', 'vega', 1.85, 'ml', 1, -25],
        ['MAT-011', 'vega', 58.00, 'ud', 1, -45], ['MAT-012', 'vega', 12.40, 'ud', 1, -45], ['MAT-013', 'vega', 310.00, 'ud', 1, -80], ['MAT-014', 'maderas', 24.90, 'm2', 1, -120],
        ['MAT-014', 'almacenes', 26.75, 'm2', 0, -50], ['MAT-015', 'maderas', 168.00, 'ud', 1, -115], ['MAT-016', 'almacenes', 42.50, 'ud', 1, -15], ['MAT-017', 'almacenes', 9.60, 'm2', 1, -65],
        ['MAT-018', 'aridos', 118.00, 'm3', 1, -10]] as [$code, $pk, $precio, $ud, $pref, $ago]) {
        $tarifa[$code . '|' . $pk] = $s->ins('hue_tarifas', ['material_id' => $mat[$code], 'proveedor_id' => $prov[$pk], 'precio' => $precio, 'unidad' => $ud, 'preferido' => $pref, 'fecha_actualizacion' => $s->d($ago)]);
    }
    foreach ([['MAT-001|aridos', 5.80, 6.30, -5], ['MAT-001|almacenes', 5.75, 5.95, -20], ['MAT-005|ceramicas', 21.90, 22.50, -8], ['MAT-018|aridos', 112.50, 118.00, -10],
        ['MAT-014|maderas', 25.60, 24.90, -120], ['MAT-016|almacenes', 41.20, 42.50, -15]] as [$k, $a, $b, $d]) {
        $s->ins('hue_tarifa_historial', ['tarifa_id' => $tarifa[$k], 'precio_anterior' => $a, 'precio_nuevo' => $b, 'fecha' => $s->d($d)]);
    }
    foreach ([['CAT-001', 'Demolición de tabiquería interior con retirada de escombros', 'm2', 11.50, 'albanileria'], ['CAT-002', 'Levantado de solado y rodapié existente', 'm2', 8.20, 'albanileria'],
        ['CAT-003', 'Tabique de ladrillo hueco doble recibido con mortero', 'm2', 28.40, 'albanileria'], ['CAT-004', 'Guarnecido y enlucido de yeso a buena vista', 'm2', 8.50, 'albanileria'],
        ['CAT-005', 'Alicatado con azulejo porcelánico 60x60 recibido con cemento cola', 'm2', 43.00, 'revestimientos'], ['CAT-006', 'Solado de gres antideslizante 45x45', 'm2', 42.80, 'revestimientos'],
        ['CAT-007', 'Falso techo continuo de placa de yeso laminado', 'm2', 21.50, 'albanileria'], ['CAT-008', 'Instalación de plato de ducha de resina con desagüe', 'ud', 530.00, 'fontaneria'],
        ['CAT-009', 'Punto de luz/enchufe con mecanismo gama media', 'ud', 29.50, 'electricidad'], ['CAT-010', 'Colocación de puerta de paso lacada con premarco', 'ud', 222.00, 'carpinteria'],
        ['CAT-011', 'Solado de tarima flotante AC5 sobre lámina acústica', 'm2', 36.00, 'carpinteria'], ['CAT-012', 'Pintura plástica lisa en paramentos, dos manos', 'm2', 6.40, 'pintura']] as $c) {
        $s->obtenerOCrear('hue_catalogo', 'codigo', $c[0], ['descripcion' => $c[1], 'unidad' => $c[2], 'precio' => $c[3], 'categoria' => $c[4]]);
    }
    foreach ([['E02AM010', 'Demolición de tabique de ladrillo hueco sencillo', 'm2', 10.85, 'bc3'], ['E07LTH040', 'Fábrica de ladrillo hueco doble 24x11,5x7', 'm2', 27.90, 'bc3'],
        ['E08PFM010', 'Guarnecido maestreado y enlucido de yeso', 'm2', 9.10, 'bc3'], ['E11EXG030', 'Solado de gres porcelánico 60x60', 'm2', 44.60, 'bc3'],
        ['E12AC060', 'Alicatado azulejo cerámico 20x20', 'm2', 31.20, 'bc3'], ['E17MSC020', 'Circuito eléctrico monofásico 2,5 mm²', 'ml', 7.45, 'bc3'],
        ['P01CC020', 'Cemento CEM II/B-L 32,5 N granel', 't', 108.30, 'preoc'], ['P18GW120', 'Grifería termostática baño/ducha', 'ud', 187.50, 'preoc'],
        ['E20TPX010', 'Tubería PEX 16 mm empotrada', 'ml', 6.80, 'preoc'], ['E27EPA020', 'Pintura plástica lisa mate dos manos', 'm2', 5.95, 'preoc'],
        ['E13EPL010', 'Puerta de paso lisa lacada blanca', 'ud', 214.00, 'preoc'], ['E10ATX040', 'Aislamiento térmico XPS 40 mm en trasdosado', 'm2', 14.20, 'preoc']] as $p) {
        $s->ins('hue_precios', ['codigo' => $p[0], 'descripcion' => $p[1], 'unidad' => $p[2], 'precio_base' => $p[3], 'fuente' => $p[4]]);
    }
    // Plantillas
    $pltIntegral = $s->ins('hue_plantillas', ['nombre' => 'Reforma integral vivienda', 'tipo_obra' => 'reforma_integral', 'gg_pct' => 13, 'bi_pct' => 6, 'indirectos_pct' => 3]);
    $pltBano = $s->ins('hue_plantillas', ['nombre' => 'Baño completo', 'tipo_obra' => 'bano', 'gg_pct' => 13, 'bi_pct' => 6, 'indirectos_pct' => 3]);
    foreach ([[$pltIntegral, 'Demoliciones', 'CAT-001', 'Demolición de tabiquería interior con retirada de escombros', 'm2', 40, 'peon', 0.55, null, 10],
        [$pltIntegral, 'Demoliciones', 'CAT-002', 'Levantado de solado y rodapié existente', 'm2', 80, 'peon', 0.40, null, 20],
        [$pltIntegral, 'Albañilería', 'CAT-003', 'Tabique de ladrillo hueco doble recibido con mortero', 'm2', 50, 'oficial_1a', 0.75, 'MAT-003', 30],
        [$pltIntegral, 'Albañilería', 'CAT-004', 'Guarnecido y enlucido de yeso a buena vista', 'm2', 200, 'oficial_2a', 0.28, 'MAT-004', 40],
        [$pltIntegral, 'Fontanería', '', 'Renovación completa de red de fontanería en PEX', 'pa', 1, 'fontanero', 40.0, 'MAT-010', 50],
        [$pltIntegral, 'Electricidad', '', 'Renovación de instalación eléctrica con cuadro nuevo', 'pa', 1, 'electricista', 52.0, 'MAT-011', 60],
        [$pltIntegral, 'Carpintería', 'CAT-010', 'Colocación de puerta de paso lacada con premarco', 'ud', 7, 'oficial_1a', 2.2, 'MAT-015', 70],
        [$pltIntegral, 'Carpintería', 'CAT-011', 'Solado de tarima flotante AC5 sobre lámina acústica', 'm2', 75, 'oficial_1a', 0.45, 'MAT-014', 80],
        [$pltIntegral, 'Pintura', 'CAT-012', 'Pintura plástica lisa en paramentos, dos manos', 'm2', 300, 'pintor', 0.22, 'MAT-016', 90],
        [$pltBano, 'Demoliciones', 'CAT-001', 'Demolición de alicatado, solado y aparatos sanitarios', 'm2', 30, 'peon', 0.60, null, 10],
        [$pltBano, 'Albañilería', 'CAT-005', 'Alicatado con azulejo porcelánico 60x60', 'm2', 32, 'alicatador', 0.85, 'MAT-005', 20],
        [$pltBano, 'Albañilería', 'CAT-006', 'Solado de gres antideslizante 45x45', 'm2', 6, 'alicatador', 0.95, 'MAT-006', 30],
        [$pltBano, 'Fontanería', 'CAT-008', 'Instalación de plato de ducha de resina con desagüe', 'ud', 1, 'fontanero', 4.0, 'MAT-007', 40],
        [$pltBano, 'Fontanería', '', 'Sustitución de inodoro y lavabo con mueble', 'ud', 1, 'fontanero', 4.0, 'MAT-009', 50],
        [$pltBano, 'Electricidad', 'CAT-009', 'Renovación de puntos eléctricos del baño', 'ud', 6, 'electricista', 0.7, 'MAT-012', 60],
        [$pltBano, 'Pintura', 'CAT-012', 'Pintura antimoho en techo y paramentos', 'm2', 16, 'pintor', 0.25, 'MAT-016', 70]] as $pp) {
        $s->ins('hue_plantilla_partidas', ['plantilla_id' => $pp[0], 'capitulo' => $pp[1], 'codigo' => $pp[2], 'descripcion' => $pp[3], 'unidad' => $pp[4], 'cantidad_ref' => $pp[5],
            'categoria_mo' => $pp[6], 'horas_mo' => $pp[7], 'material_id' => $pp[8] !== null ? $mat[$pp[8]] : null, 'orden' => $pp[9]]);
    }

    // Presupuestos con capítulos y partidas (PEC = PEM × 1,22)
    $mkPre = function (array $cab, array $caps) use ($s, $mo, $mat, $prov, $uid): array {
        [$clientId, $tipo, $origen, $plantillaId, $validoHasta, $estado, $resumen, $notas, $creado] = $cab;
        $numero = $s->numero('PRE');
        $preId = $s->ins('hue_presupuestos', ['numero' => $numero, 'client_id' => $clientId, 'oportunidad_id' => null, 'tipo_obra' => $tipo, 'origen' => $origen, 'plantilla_id' => $plantillaId,
            'pem' => 0, 'gg_pct' => 13, 'bi_pct' => 6, 'indirectos_pct' => 3, 'margen_pct' => 0, 'pec' => 0, 'valido_hasta' => $validoHasta, 'estado' => $estado, 'version' => 1,
            'resumen_ia' => $resumen, 'notas' => $notas, 'created_by' => $uid, 'created_at' => $creado, 'updated_at' => $creado]);
        $pem = 0.0;
        $co = 0;
        foreach ($caps as $capNombre => $partidas) {
            $co += 10;
            $capId = $s->ins('hue_presupuesto_capitulos', ['presupuesto_id' => $preId, 'codigo' => sprintf('%02d', $co / 10), 'nombre' => $capNombre, 'orden' => $co]);
            $po = 0;
            foreach ($partidas as [$cod, $desc, $ud, $cant, $pMat, $catMo, $horas, $matKey, $provKey, $fuente]) {
                $po += 10;
                $pMo = $catMo !== null ? round($horas * $mo[$catMo], 2) : 0.0;
                $pUnit = round($pMat + $pMo, 2);
                $imp = round($cant * $pUnit, 2);
                $pem = round($pem + $imp, 2);
                $s->ins('hue_presupuesto_partidas', ['presupuesto_id' => $preId, 'capitulo_id' => $capId, 'codigo' => $cod, 'descripcion' => $desc, 'unidad' => $ud, 'cantidad' => $cant,
                    'precio_material' => $pMat, 'precio_mano_obra' => $pMo, 'precio_indirecto' => 0, 'precio_unitario' => $pUnit, 'importe' => $imp,
                    'material_id' => $matKey !== null ? $mat[$matKey] : null, 'proveedor_id' => $provKey !== null ? $prov[$provKey] : null, 'categoria_mo' => $catMo, 'horas_mo' => $horas,
                    'rendimiento' => $catMo !== null ? str_replace('.', ',', (string) $horas) . ' h/' . $ud : null, 'fuente_precio' => $fuente, 'orden' => $po]);
            }
        }
        $pec = round($pem * 1.22, 2);
        $s->q('UPDATE hue_presupuestos SET pem = ?, pec = ? WHERE id = ?', [$pem, $pec, $preId]);
        return [$preId, $pem, $pec, $numero];
    };
    [$pre1, , $pec1] = $mkPre([$cli['nuria'], 'reforma_integral', 'plantilla', $pltIntegral, $rel('-65'), 'aceptado',
        'Reforma integral de vivienda de 90 m² con redistribución de tabiquería, renovación completa de instalaciones, dos baños y cocina; el capítulo de mayor peso es albañilería seguido de carpintería.',
        'Cliente quiere mudarse antes de fin de año. Acceso por escalera, sin ascensor de obra.', $relT('-80')], [
        'Demoliciones' => [['CAT-001', 'Demolición de tabiquería interior con retirada de escombros', 'm2', 48, 0.00, 'peon', 0.55, null, null, 'catalogo'],
            ['CAT-002', 'Levantado de solado y rodapié existente', 'm2', 90, 0.00, 'peon', 0.40, null, null, 'catalogo'],
            ['', 'Contenedor de escombros y transporte a vertedero autorizado', 'ud', 4, 95.00, 'peon', 1.50, null, null, 'manual']],
        'Albañilería' => [['CAT-003', 'Tabique de ladrillo hueco doble recibido con mortero', 'm2', 56, 9.80, 'oficial_1a', 0.75, 'MAT-003', 'almacenes', 'proveedor'],
            ['CAT-004', 'Guarnecido y enlucido de yeso a buena vista', 'm2', 210, 2.10, 'oficial_2a', 0.28, 'MAT-004', 'almacenes', 'proveedor'],
            ['', 'Recrecido y nivelación con mortero autonivelante', 'm2', 90, 4.20, 'oficial_2a', 0.30, 'MAT-001', 'almacenes', 'proveedor'],
            ['CAT-007', 'Falso techo continuo de placa de yeso laminado', 'm2', 65, 8.90, 'oficial_1a', 0.50, null, null, 'catalogo'],
            ['CAT-005', 'Alicatado porcelánico 60x60 en baños y cocina', 'm2', 64, 22.50, 'alicatador', 0.85, 'MAT-005', 'ceramicas', 'proveedor'],
            ['CAT-011', 'Solado de tarima flotante AC5 sobre lámina acústica', 'm2', 78, 24.90, 'oficial_1a', 0.45, 'MAT-014', 'maderas', 'proveedor'],
            ['', 'Ayudas de albañilería a instalaciones (rozas, pasos y remates)', 'pa', 1, 120.00, 'peon', 60.00, null, null, 'manual']],
        'Fontanería' => [['', 'Renovación completa de red de agua y desagües en PEX', 'pa', 1, 1450.00, 'fontanero', 40.00, 'MAT-010', 'vega', 'proveedor'],
            ['CAT-008', 'Plato de ducha de resina 120x80 con desagüe y grifería', 'ud', 2, 420.00, 'fontanero', 4.50, 'MAT-007', 'ceramicas', 'proveedor'],
            ['', 'Sanitarios: inodoro compacto y lavabo con mueble, instalados', 'ud', 2, 385.00, 'fontanero', 3.00, 'MAT-009', 'ceramicas', 'proveedor']],
        'Electricidad' => [['', 'Renovación de instalación eléctrica completa de la vivienda', 'pa', 1, 1680.00, 'electricista', 52.00, 'MAT-011', 'vega', 'proveedor'],
            ['', 'Cuadro eléctrico 24 módulos con protecciones', 'ud', 1, 310.00, 'electricista', 6.00, 'MAT-013', 'vega', 'proveedor'],
            ['CAT-009', 'Puntos de luz y mecanismos gama media', 'ud', 38, 12.40, 'electricista', 0.65, 'MAT-012', 'vega', 'proveedor'],
            ['', 'Instalación de aire acondicionado por conductos', 'pa', 1, 2450.00, 'electricista', 24.00, null, null, 'manual']],
        'Carpintería' => [['CAT-010', 'Puerta de paso lacada blanca con premarco, colocada', 'ud', 7, 168.00, 'oficial_1a', 2.20, 'MAT-015', 'maderas', 'proveedor'],
            ['', 'Frente de armario de puertas correderas lacadas', 'ud', 3, 385.00, 'oficial_1a', 3.50, null, null, 'historial'],
            ['', 'Mobiliario de cocina montado con encimera compacta', 'ml', 6.5, 480.00, 'oficial_1a', 4.00, null, null, 'historial'],
            ['', 'Ventana PVC oscilobatiente con vidrio bajo emisivo', 'ud', 6, 340.00, 'oficial_1a', 2.50, null, null, 'banco']],
        'Pintura' => [['CAT-012', 'Pintura plástica lisa en paredes y techos, dos manos', 'm2', 320, 1.35, 'pintor', 0.22, 'MAT-016', 'almacenes', 'proveedor'],
            ['', 'Esmalte al agua en cercos y radiadores', 'pa', 1, 60.00, 'pintor', 12.00, null, null, 'manual']],
    ]);
    [$pre2, , $pec2] = $mkPre([$cli['jordi'], 'bano', 'plantilla', $pltBano, $rel('-25'), 'aceptado',
        'Baño completo de 6,5 m² con ducha de obra, suelo radiante eléctrico y renovación total de instalaciones; el grueso del coste está en fontanería y aparatos.',
        'Vivienda habitada durante la obra: proteger pasillo y ascensor.', $relT('-45')], [
        'Demoliciones' => [['CAT-001', 'Demolición de alicatado, solado y aparatos sanitarios', 'm2', 32, 0.00, 'peon', 0.60, null, null, 'catalogo'],
            ['', 'Contenedor de escombros y tasas de vertido', 'ud', 1, 95.00, 'peon', 2.00, null, null, 'manual']],
        'Albañilería' => [['CAT-005', 'Alicatado con azulejo porcelánico 60x60', 'm2', 34, 22.50, 'alicatador', 0.85, 'MAT-005', 'ceramicas', 'proveedor'],
            ['CAT-006', 'Solado de gres antideslizante 45x45', 'm2', 6.5, 19.80, 'alicatador', 0.95, 'MAT-006', 'ceramicas', 'proveedor'],
            ['CAT-007', 'Falso techo de placa hidrófuga con foseado de luz', 'm2', 6.5, 11.20, 'oficial_1a', 0.60, null, null, 'catalogo'],
            ['', 'Impermeabilización de zona de ducha con lámina líquida', 'm2', 8, 22.40, 'oficial_1a', 0.80, null, null, 'banco'],
            ['', 'Rozas y recibido de instalaciones', 'pa', 1, 40.00, 'oficial_2a', 16.00, null, null, 'manual']],
        'Fontanería' => [['', 'Renovación de red de agua y desagües del baño en PEX', 'pa', 1, 380.00, 'fontanero', 16.00, 'MAT-010', 'vega', 'proveedor'],
            ['CAT-008', 'Plato de ducha de resina 120x80 con desagüe', 'ud', 1, 420.00, 'fontanero', 4.00, 'MAT-007', 'ceramicas', 'proveedor'],
            ['', 'Mampara fija de vidrio templado 8 mm', 'ud', 1, 480.00, 'oficial_1a', 2.00, null, null, 'historial'],
            ['', 'Grifería termostática de ducha', 'ud', 1, 195.00, 'fontanero', 1.50, 'MAT-008', 'vega', 'proveedor'],
            ['', 'Inodoro compacto y lavabo con mueble suspendido', 'ud', 1, 520.00, 'fontanero', 4.00, 'MAT-009', 'ceramicas', 'proveedor']],
        'Electricidad' => [['CAT-009', 'Renovación de puntos eléctricos del baño', 'ud', 6, 14.50, 'electricista', 0.70, 'MAT-012', 'vega', 'proveedor'],
            ['', 'Suelo radiante eléctrico bajo solado', 'm2', 6.5, 68.00, 'electricista', 1.20, null, null, 'banco'],
            ['', 'Toallero radiador eléctrico instalado', 'ud', 1, 185.00, 'electricista', 1.50, null, null, 'historial'],
            ['', 'Extractor de ventilación forzada temporizado', 'ud', 1, 95.00, 'electricista', 2.00, null, null, 'historial']],
        'Carpintería' => [['', 'Puerta corredera empotrada con casoneto', 'ud', 1, 340.00, 'oficial_1a', 4.00, null, null, 'historial']],
        'Pintura' => [['CAT-012', 'Pintura antimoho en techo y paramentos', 'm2', 18, 1.60, 'pintor', 0.25, 'MAT-016', 'almacenes', 'proveedor']],
    ]);
    [, , , $num3] = $mkPre([$cli['anna'], 'cocina', 'manual', null, $rel('+10'), 'enviado',
        'Reforma de cocina de 12 m²: nueva distribución en L, mobiliario con encimera compacta y renovación de tomas de agua y línea eléctrica de inducción.',
        'Pendiente de elegir acabado de encimera (porcelánico vs cuarzo).', $relT('-24')], [
        'Demoliciones' => [['', 'Desmontaje de mobiliario y demolición de alicatado existente', 'pa', 1, 120.00, 'peon', 20.00, null, null, 'manual']],
        'Albañilería' => [['CAT-005', 'Alicatado porcelánico 60x60 en frente de cocina', 'm2', 18, 22.50, 'alicatador', 0.85, 'MAT-005', 'ceramicas', 'proveedor'],
            ['CAT-006', 'Solado de gres antideslizante 45x45', 'm2', 14, 19.80, 'alicatador', 0.95, 'MAT-006', 'ceramicas', 'proveedor']],
        'Fontanería' => [['', 'Redistribución de tomas de agua y desagüe de fregadero', 'pa', 1, 260.00, 'fontanero', 10.00, 'MAT-010', 'vega', 'proveedor']],
        'Electricidad' => [['', 'Línea de inducción/horno y nuevos puntos de trabajo', 'pa', 1, 340.00, 'electricista', 12.00, 'MAT-011', 'vega', 'proveedor']],
        'Carpintería' => [['', 'Mobiliario de cocina en L con encimera compacta, montado', 'ml', 5.4, 640.00, 'oficial_1a', 4.50, null, null, 'historial']],
        'Pintura' => [['CAT-012', 'Pintura plástica en techo y paramentos libres', 'm2', 40, 1.35, 'pintor', 0.22, 'MAT-016', 'almacenes', 'proveedor']],
    ]);
    $mkPre([$cli['promocamp'], 'obra_nueva', 'manual', null, $rel('+30'), 'borrador',
        'Obra nueva de 2 adosados de 135 m² por unidad: estructura de hormigón, cerramientos, cubierta invertida e instalaciones completas; los capítulos de estructura y cerramientos concentran más de la mitad del PEM.',
        'Borrador para revisión interna antes de enviar a la promotora.', $relT('-10')], [
        'Movimiento de tierras y cimentación' => [['', 'Excavación y movimiento de tierras con medios mecánicos', 'm3', 420, 8.40, 'peon', 0.15, null, null, 'manual'],
            ['', 'Losa de cimentación de hormigón HA-25 armado', 'm3', 95, 118.00, 'oficial_1a', 1.40, 'MAT-018', 'aridos', 'proveedor']],
        'Estructura y cerramientos' => [['', 'Estructura de hormigón armado (pilares y forjados)', 'm2', 560, 62.00, 'oficial_1a', 1.10, 'MAT-018', 'aridos', 'proveedor'],
            ['', 'Cerramiento de fachada de doble hoja con aislamiento', 'm2', 480, 38.50, 'oficial_1a', 1.05, 'MAT-017', 'almacenes', 'proveedor'],
            ['', 'Cubierta plana invertida transitable', 'm2', 210, 46.20, 'oficial_1a', 0.90, 'MAT-017', 'almacenes', 'proveedor'],
            ['', 'Tabiquería interior y trasdosados de placa', 'm2', 950, 12.80, 'oficial_1a', 0.55, null, null, 'banco']],
        'Instalaciones' => [['', 'Instalación de fontanería, ACS y saneamiento (2 viviendas)', 'pa', 1, 14200.00, 'fontanero', 380.00, 'MAT-010', 'vega', 'proveedor'],
            ['', 'Instalación eléctrica y telecomunicaciones (2 viviendas)', 'pa', 1, 16800.00, 'electricista', 420.00, 'MAT-011', 'vega', 'proveedor']],
        'Carpintería y acabados' => [['', 'Carpintería exterior de aluminio e interior lacada', 'pa', 1, 21500.00, 'oficial_1a', 260.00, 'MAT-015', 'maderas', 'proveedor'],
            ['CAT-012', 'Revestimientos y pintura plástica lisa', 'm2', 2200, 3.20, 'pintor', 0.28, 'MAT-016', 'almacenes', 'proveedor']],
    ]);
    $mkPre([$cli['clinica'], 'local', 'manual', null, $rel('-15'), 'rechazado',
        'Adecuación de local de 85 m² para clínica estética: demolición interior, aseo adaptado, nueva iluminación técnica y acabados listos para licencia de actividad.',
        'Rechazado: la clínica aplaza la apertura y pide reducir el capítulo de electricidad.', $relT('-50')], [
        'Demoliciones' => [['', 'Demolición interior completa del local y retirada', 'pa', 1, 480.00, 'peon', 60.00, null, null, 'manual']],
        'Albañilería' => [['CAT-006', 'Solado de gres técnico antideslizante', 'm2', 85, 19.80, 'alicatador', 0.90, 'MAT-006', 'ceramicas', 'proveedor'],
            ['', 'Falso techo desmontable 60x60 con placa vinílica', 'm2', 85, 14.20, 'oficial_1a', 0.35, null, null, 'banco']],
        'Instalaciones' => [['', 'Instalación eléctrica del local con iluminación técnica', 'pa', 1, 3600.00, 'electricista', 90.00, 'MAT-011', 'vega', 'proveedor'],
            ['', 'Aseo adaptado completo (fontanería y aparatos)', 'pa', 1, 1900.00, 'fontanero', 45.00, 'MAT-009', 'ceramicas', 'proveedor']],
        'Pintura' => [['', 'Pintura plástica y rotulación interior', 'pa', 1, 350.00, 'pintor', 40.00, 'MAT-016', 'almacenes', 'proveedor']],
    ]);

    // Obras
    $jefe = $trab['antonio']['id'];
    $mkObra = function (array $o) use ($s): int {
        return $s->ins('hue_obras', ['numero' => $s->numero('OBR')] + $o + ['umbral_desviacion_pct' => 10]);
    };
    $obra1 = $mkObra(['nombre' => 'Reforma integral piso Rambla Nova', 'client_id' => $cli['nuria'], 'tipo_obra' => 'reforma_integral', 'presupuesto_id' => $pre1, 'direccion' => 'Rambla Nova 88, 3r 2a, 43001 Tarragona',
        'geolocalizacion' => '41.1172,1.2489', 'fecha_inicio' => $rel('-60'), 'fecha_fin_prevista' => $rel('+30'), 'fecha_fin_real' => null, 'jefe_obra_id' => $jefe, 'estado' => 'ejecucion', 'progreso_pct' => 65,
        'importe_contratado' => $pec1, 'created_at' => $relT('-62')]);
    $obra2 = $mkObra(['nombre' => 'Reforma baño principal Casals (Reus)', 'client_id' => $cli['jordi'], 'tipo_obra' => 'bano', 'presupuesto_id' => $pre2, 'direccion' => 'C/ de Llovera 24, 2n 1a, 43201 Reus',
        'geolocalizacion' => '41.1545,1.1076', 'fecha_inicio' => $rel('-28'), 'fecha_fin_prevista' => $rel('+7'), 'fecha_fin_real' => null, 'jefe_obra_id' => $jefe, 'estado' => 'ejecucion', 'progreso_pct' => 80,
        'importe_contratado' => $pec2, 'created_at' => $relT('-30')]);
    $obra3 = $mkObra(['nombre' => 'Rehabilitación fachada Edifici Miramar', 'client_id' => $cli['miramar'], 'tipo_obra' => 'fachada', 'presupuesto_id' => null, 'direccion' => 'Passeig de Jaume I 30, 43840 Salou',
        'geolocalizacion' => '41.0747,1.1402', 'fecha_inicio' => $rel('+15'), 'fecha_fin_prevista' => $rel('+75'), 'fecha_fin_real' => null, 'jefe_obra_id' => $jefe, 'estado' => 'planificacion', 'progreso_pct' => 0,
        'importe_contratado' => 58000, 'created_at' => $relT('-6')]);
    $obra4 = $mkObra(['nombre' => 'Adecuación local Restaurant El Serrallo', 'client_id' => $cli['serrallo'], 'tipo_obra' => 'local', 'presupuesto_id' => null, 'direccion' => 'Moll de Pescadors 6, 43004 Tarragona',
        'geolocalizacion' => '41.1066,1.2393', 'fecha_inicio' => $s->d(-135), 'fecha_fin_prevista' => $s->d(-75), 'fecha_fin_real' => $s->d(-70), 'jefe_obra_id' => $jefe, 'estado' => 'entregada', 'progreso_pct' => 100,
        'importe_contratado' => 32000, 'created_at' => $s->dt(-138, '10:00:00')]);
    $s->q('UPDATE hue_presupuestos SET obra_id = ? WHERE id = ?', [$obra1, $pre1]);
    $s->q('UPDATE hue_presupuestos SET obra_id = ? WHERE id = ?', [$obra2, $pre2]);

    $cr = null;
    foreach ([['Demoliciones y retirada de escombros', -60, -48, 'Àlex Ferrer', 100, 0], ['Albañilería y nueva tabiquería', -50, -25, 'Miguel Ortega', 100, 0],
        ['Instalaciones de fontanería y electricidad', -26, -5, 'Raúl Castillo', 60, 0], ['Carpintería y solados', -8, 12, 'Carlos Delgado', 25, 0],
        ['Pintura y acabados', 12, 26, 'Andreu Pons', 0, 0], ['Entrega de obra', 30, 30, 'Josep Huerta', 0, 1]] as $o => [$nom, $a, $b, $resp, $pct, $hito]) {
        $cr = $s->ins('hue_crono_tareas', ['obra_id' => $obra1, 'nombre' => $nom, 'fecha_inicio' => $s->d($a), 'fecha_fin' => $s->d($b), 'dependencia_id' => $cr, 'responsable' => $resp,
            'progreso_pct' => $pct, 'es_hito' => $hito, 'orden' => ($o + 1) * 10]);
    }
    foreach ([['Replantear iluminación del salón con la clienta', 'Confirmar posición de puntos de luz antes de cerrar el falso techo.', $jefe, 'alta', 3, 'en_curso', null],
        ['Pedir mampara de la ducha principal', 'Medida especial 128 cm: pedir a Ceràmiques Baix Camp con 2 semanas de antelación.', $trab['francisco']['id'], 'urgente', 2, 'pendiente', null],
        ['Revisar nivelación del solado del pasillo', 'Comprobar con regla de 2 m antes de colocar la tarima.', $trab['jose']['id'], 'media', -4, 'completada', 'Regla de 2 m, nivel láser'],
        ['Coordinar visita del técnico de climatización', 'Cita para replanteo de rejillas con Instal·lacions Reus.', $jefe, 'baja', 8, 'pendiente', null]] as [$t, $d, $r, $p, $f, $e, $rec]) {
        $s->ins('hue_tareas', ['obra_id' => $obra1, 'titulo' => $t, 'descripcion' => $d, 'responsable_id' => $r, 'prioridad' => $p, 'fecha_limite' => $s->d($f), 'estado' => $e, 'recursos' => $rec]);
    }
    $sub1 = $s->ins('hue_subcontratas', ['obra_id' => $obra1, 'proveedor_id' => $prov['vega'], 'tipo_trabajo' => 'Instalación de climatización por conductos', 'importe' => 6500, 'estado' => 'activa', 'puntualidad' => 3, 'calidad' => 4]);
    $hito1 = $s->ins('hue_subcontrata_hitos', ['subcontrata_id' => $sub1, 'concepto' => 'Equipos y red de conductos instalados', 'importe' => 3900, 'fecha' => $s->d(-14), 'pagado' => 1, 'pagado_at' => $s->d(-12)]);
    $s->ins('hue_subcontrata_hitos', ['subcontrata_id' => $sub1, 'concepto' => 'Puesta en marcha y regulación', 'importe' => 2600, 'fecha' => $s->d(18), 'pagado' => 0, 'pagado_at' => null]);
    foreach ([['Comunicación previa de obras · Ajuntament de Tarragona', 'licencia', 1, 'Expediente OM-2214. Vigente durante toda la ejecución.', 0, -58],
        ['Plano de distribución reformada', 'plano', 2, 'v2: se amplía el baño principal 40 cm a costa del vestidor.', 1, -32],
        ['Contrato de ejecución de obra firmado', 'contrato', 1, 'Incluye anexo de calidades y plan de pagos por certificaciones.', 1, -61]] as [$n, $t, $v, $no, $vis, $d]) {
        $s->ins('hue_documentos', ['obra_id' => $obra1, 'nombre' => $n, 'tipo' => $t, 'version' => $v, 'file_name' => null, 'notas' => $no, 'visible_cliente' => $vis, 'uploaded_by' => $uid, 'created_at' => $s->dt($d, '11:00:00')]);
    }
    $inc1 = $s->ins('hue_incidencias', ['numero' => $s->numero('INC'), 'ambito' => 'obra', 'obra_id' => $obra1, 'client_id' => $cli['nuria'] ?: null, 'tipo' => 'suministro', 'titulo' => 'Retraso en la entrega de la tarima flotante',
        'descripcion' => 'Fustes del Camp confirma 10 días de demora del lote AC5 roble; bloquea el capítulo de solados.', 'responsable_id' => $uid, 'estado' => 'abierta', 'fecha_limite' => $s->d(5), 'fecha_resolucion' => null, 'created_at' => $s->dt(-6, '10:20:00')]);
    $inc2 = $s->ins('hue_incidencias', ['numero' => $s->numero('INC'), 'ambito' => 'obra', 'obra_id' => $obra1, 'client_id' => $cli['nuria'] ?: null, 'tipo' => 'seguridad', 'titulo' => 'Barandilla provisional de escalera suelta',
        'descripcion' => 'Detectada en inspección semanal; se repone anclaje y se revisa el resto de protecciones.', 'responsable_id' => $uid, 'estado' => 'resuelta', 'fecha_limite' => $s->d(-24), 'fecha_resolucion' => $s->d(-23), 'created_at' => $s->dt(-25, '09:40:00')]);
    foreach ([[$inc1, 'Reclamada fecha firme al proveedor; se estudia lote alternativo de Materials Tarraco.', -4], [$inc1, 'Reordenado el cronograma: se adelanta la pintura de techos para no parar al equipo.', -2],
        [$inc2, 'Repuesto anclaje y verificadas todas las protecciones colectivas de la planta.', -23]] as [$i, $a, $d]) {
        $s->ins('hue_incidencia_acciones', ['incidencia_id' => $i, 'accion' => $a, 'user_id' => $uid, 'created_at' => $s->dt($d, '12:00:00')]);
    }
    foreach ([['nuria', 'visita', 'Visita técnica al piso de Rambla Nova', 'Medición completa. Quiere abrir la cocina al salón y renovar los dos baños.', 'positivo', -92],
        ['nuria', 'llamada', 'Seguimiento de obra: retraso de la tarima', 'Se le explica la incidencia de suministro y el nuevo orden de trabajos.', 'neutral', -5],
        ['jordi', 'whatsapp', 'Fotos del avance del baño', 'Enviado reportaje del alicatado terminado.', 'positivo', -9],
        ['anna', 'email', 'Envío del presupuesto de cocina', 'Remitido ' . $num3 . '; pendiente de elegir encimera.', 'neutral', -24],
        ['miramar', 'reunion', 'Junta de propietarios: aprobación de la fachada', 'Aprobada la rehabilitación con andamio homologado; inicio en 2 semanas.', 'positivo', -7],
        ['promocamp', 'reunion', 'Reunión en oficina: dossier de obra nueva', 'Presentado dossier de 2 adosados en Cambrils. Piden desglose por capítulos.', 'positivo', -18]] as [$k, $tipo, $tit, $det, $sent, $d]) {
        if ($cli[$k] <= 0) {
            continue; // sin clientes en el CRM: no hay a quién colgar la interacción
        }
        $s->ins('hue_interacciones', ['entity_type' => 'cliente', 'entity_id' => $cli[$k], 'client_id' => $cli[$k], 'tipo' => $tipo, 'titulo' => $tit, 'detalle' => $det, 'fecha' => null,
            'sentimiento' => $sent, 'user_id' => $uid, 'created_at' => $s->dt($d, '10:00:00')]);
    }
    // Partes validados → coste de mano de obra
    $n = 0;
    foreach ([['manuel', 1, 2, 8, 'Tabiquería del baño principal y recibido de premarcos', '12 sacos cemento cola, 4 m² azulejo', 'Sin incidencias', true], ['manuel', 1, 3, 8, 'Guarnecido de yeso en dormitorios', null, null, true],
        ['manuel', 1, 5, 7, 'Recrecido de mortero en pasillo', null, null, true], ['manuel', 1, 9, 8, 'Tabiquería de la cocina abierta', null, null, true], ['manuel', 1, 12, 6, 'Replanteo de tabiques', null, null, true],
        ['jose', 1, 2, 8, 'Falso techo del salón', '6 placas yeso laminado', null, true], ['jose', 1, 4, 8, 'Nivelación del solado del pasillo', null, null, true], ['jose', 1, 6, 5, 'Remates de albañilería', null, null, true],
        ['daniel', 1, 3, 8, 'Limpieza de tajos y acopio de material en planta', null, null, true], ['daniel', 1, 6, 8, 'Retirada de escombros al contenedor', null, null, true], ['daniel', 1, 10, 4, 'Protección de zonas comunes', null, null, true],
        ['sergio', 1, 4, 9, 'Cableado de circuitos de cocina y salón', 'Rollo H07V-K 2,5 mm², cajas de registro', '1 hora extra por prueba de circuitos', true], ['sergio', 1, 8, 8, 'Rozas y tubo corrugado en dormitorios', null, null, true],
        ['antonio', 1, 5, 6, 'Dirección de obra y replanteos', null, null, true], ['antonio', 1, 11, 5, 'Coordinación de gremios', null, null, true],
        ['francisco', 2, 7, 8, 'Montaje de plato de ducha y prueba de estanqueidad', 'Plato resina 120x80, sifón extraplano', 'Estanqueidad OK a las 24 h', true], ['francisco', 2, 13, 8, 'Red de agua del baño en PEX', null, null, true],
        ['francisco', 2, 18, 7, 'Desagües y bajante', null, null, true], ['francisco', 2, 24, 8, 'Desmontaje de sanitarios antiguos', null, null, true], ['jose', 2, 15, 8, 'Alicatado de paramentos del baño', null, null, true],
        ['jose', 2, 20, 8, 'Solado antideslizante', null, null, true], ['daniel', 2, 17, 8, 'Demolición de alicatado antiguo', null, null, true], ['daniel', 2, 22, 6, 'Retirada de escombros', null, null, true],
        ['andres', 2, 8, 5, 'Primera mano antimoho en techo del baño', 'Pintura antimoho 4 L', null, true], ['andres', 2, 14, 4, 'Imprimación de techos', null, null, true],
        ['jose', 1, 1, 7, 'Replanteo de tarima en dormitorios', null, 'Falta material: ver incidencia de suministro', false], ['manuel', 1, 1, 8, 'Falso techo del pasillo y registro de clima', '6 placas yeso laminado', null, false],
        ['francisco', 2, 2, 6, 'Conexionado de grifería termostática y toallero', 'Grifería termostática, latiguillos', null, false]] as [$tk, $on, $ago, $h, $tar, $mats, $obs, $val]) {
        $n++;
        $obraId = $on === 1 ? $obra1 : $obra2;
        $fecha = $s->d(-$ago);
        do {
            $uidParte = sprintf('DEMO-%s-%04d', substr(md5($s->hoy), 0, 6), $n);
            $n += $s->q('SELECT COUNT(*) FROM hue_partes WHERE sync_uid = ?', [$uidParte])->fetchColumn() ? 1000 : 0;
        } while ($s->q('SELECT COUNT(*) FROM hue_partes WHERE sync_uid = ?', [$uidParte])->fetchColumn());
        $pid = $s->ins('hue_partes', ['trabajador_id' => $trab[$tk]['id'], 'obra_id' => $obraId, 'fecha' => $fecha, 'tareas' => $tar, 'horas' => $h, 'materiales' => $mats, 'observaciones' => $obs,
            'estado' => $val ? 'validado' : 'pendiente', 'sync_uid' => $uidParte, 'validado_by' => $val ? $uid : null, 'validado_at' => $val ? $s->dt(-max(0, $ago - 1), '18:00:00') : null, 'created_at' => $fecha . ' 18:30:00']);
        if ($val) {
            $s->ins('hue_costes', ['obra_id' => $obraId, 'partida_id' => null, 'categoria' => 'mano_obra', 'origen' => 'parte', 'origen_id' => $pid,
                'concepto' => 'Mano de obra (parte) · ' . $trab[$tk]['nombre'] . ' · ' . number_format($h, 2, ',', '.') . ' h', 'importe' => round($h * $trab[$tk]['ch'], 2), 'fecha' => $fecha]);
        }
    }
    // Pedidos de compra
    $mkPed = function (array $cab, array $lineas) use ($s, $mat): array {
        [$provId, $obraId, $preId, $origen, $estado, $fecha, $recibido] = $cab;
        $total = 0.0;
        foreach ($lineas as $l) {
            $total = round($total + round($l[2] * $l[3], 2), 2);
        }
        $numero = $s->numero('OC');
        $pid = $s->ins('hue_pedidos', ['numero' => $numero, 'proveedor_id' => $provId, 'obra_id' => $obraId, 'presupuesto_id' => $preId, 'origen' => $origen, 'estado' => $estado, 'importe' => $total,
            'fecha' => $fecha, 'recibido_at' => $recibido]);
        foreach ($lineas as [$mk, $desc, $cant, $precio]) {
            $s->ins('hue_pedido_lineas', ['pedido_id' => $pid, 'material_id' => $mk !== null ? $mat[$mk] : null, 'descripcion' => $desc, 'cantidad' => $cant, 'precio' => $precio,
                'importe' => round($cant * $precio, 2), 'recibido' => $estado === 'recibido' ? 1 : 0]);
        }
        return [$pid, $total, $numero];
    };
    [$ped1, $ped1Total, $num1] = $mkPed([$prov['almacenes'], $obra1, $pre1, 'presupuesto', 'recibido', $s->d(-25), $s->d(-18)], [['MAT-005', 'Azulejo porcelánico rectificado 60x60', 70, 22.50],
        ['MAT-014', 'Tarima flotante laminada AC5 roble', 82, 24.90], ['MAT-001', 'Cemento gris CEM II saco 25 kg', 60, 5.95], ['MAT-003', 'Ladrillo cerámico hueco doble', 3200, 0.42], ['MAT-016', 'Pintura plástica mate blanca 15 L', 14, 42.50]]);
    $s->ins('hue_costes', ['obra_id' => $obra1, 'categoria' => 'materiales', 'origen' => 'pedido', 'origen_id' => $ped1, 'concepto' => 'Materiales pedido ' . $num1 . ' recibido (Materials Tarraco)', 'importe' => $ped1Total, 'fecha' => $s->d(-18)]);
    $mkPed([$prov['ceramicas'], $obra1, null, 'manual', 'enviado', $s->d(-6), null], [['MAT-006', 'Gres antideslizante C3 45x45', 24, 19.80], ['MAT-008', 'Grifería termostática de ducha cromada', 2, 195.00]]);
    $mkPed([$prov['ceramicas'], $obra2, $pre2, 'presupuesto', 'borrador', $s->d(-3), null], [['MAT-005', 'Azulejo porcelánico rectificado 60x60', 36, 22.50], ['MAT-007', 'Plato de ducha de resina 120x80', 1, 420.00]]);
    [$ped4, , $num4] = $mkPed([$prov['almacenes'], $obra2, null, 'manual', 'facturado', $s->d(-34), null], [['MAT-005', 'Azulejo porcelánico rectificado 60x60', 40, 22.50], [null, 'Mueble de baño suspendido con lavabo', 1, 640.00],
        ['MAT-007', 'Plato de ducha de resina 120x80', 1, 420.00], ['MAT-008', 'Grifería termostática de ducha', 1, 195.00], ['MAT-009', 'Inodoro compacto salida dual', 1, 385.00],
        [null, 'Kit de suelo radiante eléctrico 6,5 m²', 1, 985.00], ['MAT-010', 'Tubería PEX 16 mm y accesorios (lote)', 1, 625.00], [null, 'Mampara fija de vidrio templado 8 mm', 1, 1000.00]]);

    // Certificaciones (facturadas en la facturación del CORE: aquí solo su referencia)
    $Y = (int) date('Y');
    $base1 = round($pec1 * 0.40, 2);
    $base2 = round($pec1 * 0.30, 2);
    $base3 = round($pec2 * 0.60, 2);
    $mkCert = fn(array $c): int => $s->ins('hue_certificaciones', ['numero' => $s->numero('CERT')] + $c);
    $cert4a = $mkCert(['obra_id' => $obra4, 'fase' => 'Demolición, instalaciones y albañilería', 'pct_completado' => 50, 'importe' => 16000, 'evidencias' => 'Acta de avance firmada por la propiedad', 'estado' => 'facturada', 'factura_ref' => "F-$Y-0041", 'facturada_at' => $s->d(-108), 'fecha' => $s->d(-110)]);
    $cert4b = $mkCert(['obra_id' => $obra4, 'fase' => 'Acabados y entrega del local', 'pct_completado' => 50, 'importe' => 16000, 'evidencias' => 'Acta de recepción de obra', 'estado' => 'facturada', 'factura_ref' => "F-$Y-0087", 'facturada_at' => $s->d(-69), 'fecha' => $s->d(-70)]);
    $cert1 = $mkCert(['obra_id' => $obra1, 'fase' => 'Demoliciones y albañilería', 'pct_completado' => 40, 'importe' => $base1, 'evidencias' => 'Reportaje fotográfico app de campo · avance validado por la DF', 'estado' => 'facturada', 'factura_ref' => "F-$Y-0112", 'facturada_at' => $s->d(-30), 'fecha' => $s->d(-32)]);
    $cert2 = $mkCert(['obra_id' => $obra1, 'fase' => 'Instalaciones y fontanería', 'pct_completado' => 30, 'importe' => $base2, 'evidencias' => 'Checklist de instalación firmado en obra', 'estado' => 'facturada', 'factura_ref' => "F-$Y-0131", 'facturada_at' => $s->d(-5), 'fecha' => $s->d(-6)]);
    $mkCert(['obra_id' => $obra2, 'fase' => 'Alicatados y fontanería del baño', 'pct_completado' => 60, 'importe' => $base3, 'evidencias' => 'Fotos del alicatado terminado', 'estado' => 'emitida', 'factura_ref' => null, 'facturada_at' => null, 'fecha' => $s->d(-2)]);

    // Facturas recibidas de proveedor
    // Nº de factura de proveedor único aunque el CRM ya tenga facturas reales con ese número.
    $mkFac = static function (array $f) use ($s): int {
        $base = (string) $f['numero'];
        $n = 0;
        while ((int) $s->q('SELECT COUNT(*) FROM hue_facturas WHERE numero = ?', [$f['numero']])->fetchColumn() > 0) {
            $f['numero'] = $base . '-D' . (++$n);
        }
        return $s->ins('hue_facturas', $f + ['direccion' => 'recibida']);
    };
    $facR1 = $mkFac(['numero' => "MT-$Y/0871", 'proveedor_id' => $prov['almacenes'], 'obra_id' => $obra2, 'pedido_id' => $ped4, 'concepto' => 'Materiales baño según ' . $num4, 'base' => 5150.00, 'iva_pct' => 21, 'iva' => 1081.50,
        'total' => 6231.50, 'forma_pago' => 'transferencia', 'condicion_pago' => 'a_entrega', 'estado' => 'pagada', 'fecha' => $s->d(-30), 'vencimiento' => $s->d(-30), 'pagada_at' => $s->d(-28)]);
    $s->ins('hue_costes', ['obra_id' => $obra2, 'categoria' => 'materiales', 'origen' => 'factura_prov', 'origen_id' => $facR1, 'concepto' => "Factura MT-$Y/0871 Materials Tarraco", 'importe' => 5150.00, 'fecha' => $s->d(-30)]);
    $facR2 = $mkFac(['numero' => "CBC-$Y/2145", 'proveedor_id' => $prov['ceramicas'], 'obra_id' => $obra2, 'concepto' => 'Cerámica y material de agarre (suministro directo)', 'base' => 2400.00, 'iva_pct' => 21, 'iva' => 504.00,
        'total' => 2904.00, 'forma_pago' => 'transferencia', 'condicion_pago' => '30_dias', 'estado' => 'pagada', 'fecha' => $s->d(-9), 'vencimiento' => $s->d(21), 'pagada_at' => $s->d(-2)]);
    $s->ins('hue_costes', ['obra_id' => $obra2, 'categoria' => 'materiales', 'origen' => 'factura_prov', 'origen_id' => $facR2, 'concepto' => "Factura CBC-$Y/2145 Ceràmiques Baix Camp", 'importe' => 2400.00, 'fecha' => $s->d(-9)]);
    $facR3 = $mkFac(['numero' => "MT-$Y/0915", 'proveedor_id' => $prov['almacenes'], 'obra_id' => $obra1, 'concepto' => 'Yeso, mortero y material de agarre (reposición)', 'base' => 860.00, 'iva_pct' => 21, 'iva' => 180.60,
        'total' => 1040.60, 'forma_pago' => 'transferencia', 'condicion_pago' => '30_dias', 'estado' => 'emitida', 'fecha' => $s->d(-18), 'vencimiento' => $s->d(12)]);
    $facR4 = $mkFac(['numero' => "MT-$Y/0512", 'proveedor_id' => $prov['almacenes'], 'obra_id' => $obra4, 'concepto' => 'Materiales adecuación del local (albañilería e instalaciones)', 'base' => 11800.00, 'iva_pct' => 21, 'iva' => 2478.00,
        'total' => 14278.00, 'forma_pago' => 'transferencia', 'condicion_pago' => '30_dias', 'estado' => 'pagada', 'fecha' => $s->d(-95), 'vencimiento' => $s->d(-65), 'pagada_at' => $s->d(-64)]);
    $s->ins('hue_costes', ['obra_id' => $obra4, 'categoria' => 'materiales', 'origen' => 'factura_prov', 'origen_id' => $facR4, 'concepto' => "Factura MT-$Y/0512 Materials Tarraco (local)", 'importe' => 11800.00, 'fecha' => $s->d(-95)]);
    $s->ins('hue_costes', ['obra_id' => $obra1, 'categoria' => 'subcontratas', 'origen' => 'subcontrata', 'origen_id' => $hito1, 'concepto' => 'Hito subcontrata: Equipos y red de conductos instalados', 'importe' => 3900, 'fecha' => $s->d(-14)]);
    foreach ([[$obra2, 'otros', 'Retirada de escombros y tasas del Consell Comarcal', 850.00, -15], [$obra2, 'otros', 'Alquiler de equipo de presurización y secado', 700.00, -7],
        [$obra4, 'mano_obra', 'Mano de obra adecuación del local (cierre de obra)', 9800.00, -71]] as [$o, $c, $txt, $imp, $d]) {
        $s->ins('hue_costes', ['obra_id' => $o, 'categoria' => $c, 'origen' => 'manual', 'concepto' => $txt, 'importe' => $imp, 'fecha' => $s->d($d)]);
    }
    // Tesorería de obras
    $iva = 1.10;
    foreach ([['cobro', "Cobro CERT · Demoliciones y albañilería (Rambla Nova)", round($base1 * $iva, 2), -10, -12, 'realizado', $obra1, $cli['nuria'], $cert1, "F-$Y-0112", null],
        ['cobro', "Cobro CERT · Instalaciones y fontanería (Rambla Nova)", round($base2 * $iva, 2), 25, null, 'previsto', $obra1, $cli['nuria'], $cert2, "F-$Y-0131", null],
        ['cobro', 'Señal a la firma baño Casals (40%)', round($pec2 * 0.40 * $iva, 2), -27, -27, 'realizado', $obra2, $cli['jordi'], null, "F-$Y-0120", null],
        ['cobro', 'Señal de inicio rehabilitación de fachada (40%)', round(58000 * 0.40 * $iva, 2), 12, null, 'previsto', $obra3, $cli['miramar'], null, null, null],
        ['cobro', 'Primer pago adecuación del local (50%)', 19360.00, -85, -83, 'realizado', $obra4, $cli['serrallo'], $cert4a, "F-$Y-0041", null],
        ['cobro', 'Liquidación final adecuación del local', 19360.00, -15, null, 'vencido', $obra4, $cli['serrallo'], $cert4b, "F-$Y-0087", null],
        ['pago', "Pago factura CBC-$Y/2145 Ceràmiques Baix Camp", 2904.00, -2, -2, 'realizado', $obra2, null, null, null, $facR2],
        ['pago', "Pago factura MT-$Y/0915 Materials Tarraco", 1040.60, 12, null, 'previsto', $obra1, null, null, null, $facR3],
        ['pago', 'Hito pendiente subcontrata climatización', 2600.00, 14, null, 'previsto', $obra1, null, null, null, null]] as $t) {
        $s->ins('hue_tesoreria', ['tipo' => $t[0], 'concepto' => $t[1], 'importe' => $t[2], 'fecha_prevista' => $s->d($t[3]), 'fecha_real' => $t[4] === null ? null : $s->d($t[4]), 'estado' => $t[5],
            'obra_id' => $t[6], 'client_id' => $t[7] ?: null, 'certificacion_id' => $t[8], 'factura_ref' => $t[9], 'factura_id' => $t[10]]);
    }
    $s->ins('hue_avales', ['tipo' => 'fianza', 'concepto' => 'Fianza 5% obra Rambla Nova', 'entidad' => 'CaixaBank', 'importe' => round($pec1 * 0.05, 2), 'obra_id' => $obra1, 'fecha_vencimiento' => $s->d(45), 'estado' => 'activo']);
    $s->ins('hue_avales', ['tipo' => 'aval', 'concepto' => 'Aval de obra local El Serrallo (devuelto)', 'entidad' => 'Banc Sabadell', 'importe' => 4300.00, 'obra_id' => $obra4, 'fecha_vencimiento' => $s->d(-30), 'estado' => 'liberado']);
    if ($uid) {
        $s->ins('hue_notificaciones', ['user_id' => $uid, 'tipo' => 'alerta', 'titulo' => 'Cobro vencido', 'mensaje' => 'Liquidación final del local El Serrallo (19.360,00 €) lleva 15 días vencida.', 'link' => 'router.php?view=hue_tesoreria&est=vencido', 'is_read' => 0, 'created_at' => $s->dt(-1, '08:00:00')]);
        $s->ins('hue_notificaciones', ['user_id' => $uid, 'tipo' => 'info', 'titulo' => 'Certificación pendiente de facturar', 'mensaje' => 'La certificación del baño Casals está emitida: factúrala en la facturación del core.', 'link' => 'router.php?view=hue_certificaciones&est=emitida', 'is_read' => 0, 'created_at' => $s->dt(-2, '09:00:00')]);
    }
}

/* ─────────────── Contabilidad: gastos generales ─────────────── */

function hue_demo_sembrar_contabilidad(HueDemoSembrador $s, array $ctx): void
{
    $inicio = new DateTimeImmutable($s->ini, tec_tz());
    $n = 0;
    for ($m = 0; $m < 4; $m++) {
        $mes = $inicio->modify("+$m months");
        $lineas = [
            [1, 'alquiler', 'Inmobiliària Francolí SL', 'Alquiler nave Pol. Riu Clar', 185000, 21],
            [1, 'software', 'Software de gestión SaaS', 'Licencias de software y correo', 12000, 21],
            [5, 'gestoria', 'Tarraco Assessors SLP', 'Asesoría laboral, fiscal y contable', 39000, 21],
            [10, 'seguros', 'Mapfre', 'Seguro RC general y flota (cuota mensual)', 64000, 0],
            [12, 'suministros', 'Endesa Energía', 'Electricidad nave y oficina', $s->r(28000, 36000), 21],
            [15, 'telefonia', 'Orange Empresas', '17 líneas móviles + fibra oficina', 41000, 21],
            [20, 'mantenimiento', 'Neteges Camp SL', 'Limpieza de oficina y nave', 18000, 21],
            [28, 'bancos', 'CaixaBank', 'Comisiones bancarias y TPV', $s->r(3800, 6200), 0],
        ];
        if ($m === 1) {
            $lineas[] = [18, 'marketing', 'Retols Tarragona', 'Rotulación de furgonetas', 95000, 21];
        }
        if ($m === 3) {
            $lineas[] = [8, 'tributos', 'Ajuntament de Tarragona', 'Tasa de vados y residuos', 42000, 0];
        }
        foreach ($lineas as [$dia, $cat, $prov, $concepto, $base, $ivaPct]) {
            $f = $mes->setDate((int) $mes->format('Y'), (int) $mes->format('m'), $dia)->format('Y-m-d');
            if ($f > $s->hoy) {
                continue;
            }
            $n++;
            $iva = (int) round($base * $ivaPct / 100);
            $pagado = $f <= $s->d(-5) ? 1 : 0;
            $s->ins('hue_gastos_generales', ['fecha' => $f, 'categoria' => $cat, 'proveedor' => $prov, 'concepto' => $concepto . ' · ' . tec_periodo($f), 'num_factura' => sprintf('GG-%s-%03d', substr($f, 0, 7), $n),
                'base_cents' => $base, 'iva_pct' => $ivaPct, 'iva_cents' => $iva, 'total_cents' => $base + $iva, 'pagado' => $pagado, 'fecha_pago' => $pagado ? $f : null,
                'notas' => null, 'created_by' => $s->uid ?: null, 'created_at' => $f . ' 10:00:00', 'updated_at' => $f . ' 10:00:00']);
        }
    }
}

/** Facturas de los técnicos autónomos (destajo) de los meses cerrados: su pago por producción. */
function hue_demo_sembrar_autonomos(HueDemoSembrador $s, array $ctx): void
{
    $inicio = new DateTimeImmutable($s->ini, tec_tz());
    foreach ($ctx['tecs'] as $t) {
        if (!$t['auto']) {
            continue;
        }
        for ($m = 0; $m < 3; $m++) {
            $mes = $inicio->modify("+$m months");
            [$desde, $hasta] = tec_periodo_rango($mes->format('Y-m'));
            $base = (int) $s->q("SELECT COALESCE(SUM(pago_tecnico_cents), 0) FROM tec_produccion WHERE tecnico_id = ? AND fecha BETWEEN ? AND ? AND estado <> 'rechazado'", [$t['id'], $desde, $hasta])->fetchColumn();
            if ($base <= 0) {
                continue;
            }
            $f = $mes->modify('last day of this month')->format('Y-m-d');
            $iva = (int) round($base * 0.21);
            $s->ins('hue_gastos_generales', ['fecha' => $f, 'categoria' => 'otros', 'proveedor' => $t['nombre'] . ' (autónomo)', 'concepto' => 'Servicios de instalación a destajo · ' . $mes->format('m/Y'),
                'num_factura' => sprintf('A%02d-%s', $t['i'] + 1, $mes->format('Ym')), 'base_cents' => $base, 'iva_pct' => 21, 'iva_cents' => $iva, 'total_cents' => $base + $iva,
                'pagado' => $f <= $s->d(-10) ? 1 : 0, 'fecha_pago' => $f <= $s->d(-10) ? $mes->modify('+1 month')->format('Y-m-') . '10' : null, 'notas' => 'Pago por producción según baremo',
                'created_by' => $s->uid ?: null, 'created_at' => $f . ' 12:00:00', 'updated_at' => $f . ' 12:00:00']);
        }
    }
}

/* ─────────────── Liquidación de la operadora del mes anterior ─────────────── */

function hue_demo_sembrar_liquidacion(HueDemoSembrador $s, array $ctx): void
{
    $pdo = $s->pdo;
    $op = $ctx['ops']['OBREMO'];
    $per = $s->hoyDt->modify('first day of last month')->format('Y-m');
    [$desde, $hasta] = tec_periodo_rango($per);
    $tecIds = array_map(static fn($t) => $t['id'], $ctx['tecs']);
    $ph = implode(',', array_fill(0, count($tecIds), '?'));
    $st = $pdo->prepare("SELECT a.id, a.codigo, a.descripcion, a.precio_cents, SUM(p.cantidad) AS cant, SUM(p.festivo * p.cantidad) AS fest
        FROM tec_produccion p JOIN tec_actividades a ON a.id = p.actividad_id
        WHERE p.fecha BETWEEN ? AND ? AND p.operadora_id = ? AND p.estado <> 'rechazado' AND p.tecnico_id IN ($ph)
        GROUP BY a.id, a.codigo, a.descripcion, a.precio_cents ORDER BY a.codigo");
    $st->execute(array_merge([$desde, $hasta, $op], $tecIds));
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);
    if ($filas === []) {
        return;
    }
    $iid = $s->ins('tec_importaciones', ['tipo' => 'liquidacion', 'operadora_id' => $op, 'periodo' => $per, 'fichero' => 'liquidacion_masorange_' . str_replace('-', '_', $per) . '.xlsx',
        'filas' => count($filas) + 1, 'filas_ok' => count($filas), 'filas_error' => 1, 'resumen_json' => null, 'usuario_id' => $s->uid ?: null, 'created_at' => $s->dt(-$s->r(1, 5), '10:15:00')]);
    $total = 0.0;
    foreach ($filas as $k => $f) {
        $cant = (float) $f['cant'];
        // Diferencias típicas con lo registrado: la operadora no paga un par de altas y liquida una avería de más
        if ($f['codigo'] === 'MOI01') {
            $cant = max(0, $cant - 3);
        } elseif ($f['codigo'] === 'MOI25') {
            $cant += 1;
        } elseif ($f['codigo'] === 'MOI16') {
            $cant = max(0, $cant - 1);
        }
        $extra = round((float) $f['fest'] * 0.25, 2);
        $tot = $cant + $extra;
        $total += $tot;
        $s->ins('tec_liquidacion_lineas', ['importacion_id' => $iid, 'operadora_id' => $op, 'periodo' => $per, 'operadora_texto' => 'MasOrange', 'tipo_mov' => 'Pagar',
            'contrata' => 'INSTALACIONES Y MANTENIMIENTOS HUERTA SLU', 'centro' => 'Tarragona', 'codigo_servicio' => $f['codigo'], 'descripcion' => $f['descripcion'], 'cantidad' => $cant,
            'extra_festivo' => $extra, 'cantidad_total' => $tot, 'importe_cents' => (int) round((int) $f['precio_cents'] * $tot), 'actividad_id' => (int) $f['id']]);
    }
    // Una línea con un código que aún no está en el baremo (para enseñar el «mapear»)
    $s->ins('tec_liquidacion_lineas', ['importacion_id' => $iid, 'operadora_id' => $op, 'periodo' => $per, 'operadora_texto' => 'MasOrange', 'tipo_mov' => 'Pagar',
        'contrata' => 'INSTALACIONES Y MANTENIMIENTOS HUERTA SLU', 'centro' => 'Tarragona', 'codigo_servicio' => 'MOI40', 'descripcion' => 'Retirada de equipos en baja', 'cantidad' => 6,
        'extra_festivo' => 0, 'cantidad_total' => 6, 'importe_cents' => 0, 'actividad_id' => null]);
    $s->q('UPDATE tec_importaciones SET resumen_json = ? WHERE id = ?', [tec_json(['operadora_texto' => 'MasOrange', 'cantidad_total' => $total + 6, 'sin_actividad' => ['MOI40' => 'Retirada de equipos en baja']]), $iid]);
}

/* ─────────────── Cobros de las operadoras (liquidaciones mensuales) ─────────────── */

function hue_demo_sembrar_cobros_operadoras(HueDemoSembrador $s, array $ctx): void
{
    $pdo = $s->pdo;
    $tecIds = array_map(static fn($t) => $t['id'], $ctx['tecs']);
    $ph = implode(',', array_fill(0, count($tecIds), '?'));
    $inicio = new DateTimeImmutable($s->ini, tec_tz());
    $nombres = [];
    foreach ($pdo->query('SELECT id, nombre FROM tec_operadoras')->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $nombres[(int) $o['id']] = (string) $o['nombre'];
    }
    for ($m = 0; $m < 3; $m++) {
        $mes = $inicio->modify("+$m months");
        $per = $mes->format('Y-m');
        [$desde, $hasta] = tec_periodo_rango($per);
        $st = $pdo->prepare("SELECT operadora_id, SUM(importe_cents) AS imp FROM tec_produccion WHERE fecha BETWEEN ? AND ? AND estado <> 'rechazado' AND tecnico_id IN ($ph) GROUP BY operadora_id");
        $st->execute(array_merge([$desde, $hasta], $tecIds));
        $porOp = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $porOp[(int) $r['operadora_id']] = (int) $r['imp'];
        }
        $st = $pdo->prepare("SELECT operadora_id, SUM(importe_total_cents) AS imp FROM tec_ordenes WHERE linea = 'reformas' AND estado IN ('realizado', 'certificada') AND fecha BETWEEN ? AND ? AND tecnico_id IN ($ph) GROUP BY operadora_id");
        $st->execute(array_merge([$desde, $hasta], $tecIds));
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $porOp[(int) $r['operadora_id']] = ($porOp[(int) $r['operadora_id']] ?? 0) + (int) $r['imp'];
        }
        $prevista = $mes->modify('last day of next month')->format('Y-m-d');
        foreach ($porOp as $op => $cents) {
            if ($cents <= 0 || !isset($nombres[$op])) {
                continue;
            }
            $cobrado = $prevista < $s->hoy;
            $s->ins('hue_tesoreria', ['tipo' => 'cobro', 'concepto' => 'Liquidación ' . $nombres[$op] . ' · ' . tec_periodo($desde), 'importe' => round($cents * 1.21 / 100, 2),
                'fecha_prevista' => $prevista, 'fecha_real' => $cobrado ? $mes->modify('+1 month')->format('Y-m-') . '28' : null, 'estado' => $cobrado ? 'realizado' : 'previsto',
                'obra_id' => null, 'client_id' => null, 'certificacion_id' => null, 'factura_ref' => sprintf('F-%s-%s', $mes->format('Y'), strtoupper(substr($nombres[$op], 0, 3)) . $mes->format('m')), 'factura_id' => null]);
        }
    }
}

/* ════════════════════════════════════ BORRADO ════════════════════════════════════ */

/**
 * Borra exactamente lo sembrado (registro) + filas hijas por clave ajena a registros demo, y restaura
 * precios del baremo y contadores de numeración. Transacción única.
 */
function hue_demo_borrar(PDO $pdo): array
{
    hue_demo_asegurar_tabla($pdo);
    $t0 = microtime(true);
    $reg = $pdo->query('SELECT tabla, registro_id, clave, accion, datos FROM tec_demo_registro ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
    if ($reg === [] && hue_demo_ajuste($pdo, 'demo_cargada') === '') {
        return ['ok' => false, 'error' => 'No hay datos de demostración cargados.'];
    }
    $ids = [];
    $orden = [];
    $claves = [];
    $updates = [];
    $nums = [];
    foreach ($reg as $r) {
        $t = (string) $r['tabla'];
        if (!preg_match('/^(tec|hue)_[a-z_]+$/', $t)) {
            continue; // nunca se toca nada fuera del módulo
        }
        $acc = (string) $r['accion'];
        if ($acc === 'insert' && (int) $r['registro_id'] > 0) {
            $ids[$t][(int) $r['registro_id']] = true;
            $orden[$t] = true;
        } elseif ($acc === 'insert') {
            $claves[] = [$t, (string) $r['clave']];
        } elseif ($acc === 'update') {
            $updates[] = [$t, (int) $r['registro_id'], json_decode((string) $r['datos'], true) ?: []];
        } elseif ($acc === 'numeracion') {
            $nums[] = [(string) $r['clave'], json_decode((string) $r['datos'], true) ?: []];
        }
    }
    $lista = static function (string $t) use (&$ids): array {
        return array_keys($ids[$t] ?? []); // por referencia: incluye las hijas que se van descubriendo
    };
    $selIn = static function (string $sql, array $vals, array $pre = []) use ($pdo): array {
        $out = [];
        foreach (array_chunk($vals, 400) as $ch) {
            $st = $pdo->prepare(str_replace('{IN}', implode(',', array_fill(0, count($ch), '?')), $sql));
            $st->execute(array_merge($pre, $ch));
            foreach ($st->fetchAll(PDO::FETCH_NUM) as $row) {
                $out[] = $row;
            }
        }
        return $out;
    };
    $exeIn = static function (string $sql, array $vals, array $pre = []) use ($pdo): int {
        $n = 0;
        foreach (array_chunk($vals, 400) as $ch) {
            $st = $pdo->prepare(str_replace('{IN}', implode(',', array_fill(0, count($ch), '?')), $sql));
            $st->execute(array_merge($pre, $ch));
            $n += $st->rowCount();
        }
        return $n;
    };
    // Hijas por clave ajena (se repite hasta que no aparezcan filas nuevas)
    $reglas = [
        ['tec_orden_visitas', 'orden_id', 'tec_ordenes'], ['tec_orden_partidas', 'orden_id', 'tec_ordenes'], ['tec_orden_adjuntos', 'orden_id', 'tec_ordenes'],
        ['tec_produccion', 'tecnico_id', 'tec_tecnicos'], ['tec_produccion', 'orden_id', 'tec_ordenes'],
        ['tec_movimientos', 'equipo_id', 'tec_equipos'], ['tec_movimientos', 'tecnico_origen_id', 'tec_tecnicos'], ['tec_movimientos', 'tecnico_destino_id', 'tec_tecnicos'],
        ['tec_movimientos', 'almacen_origen_id', 'tec_almacenes'], ['tec_movimientos', 'almacen_destino_id', 'tec_almacenes'], ['tec_movimientos', 'articulo_id', 'tec_articulos'],
        ['tec_movimientos', 'orden_id', 'tec_ordenes'], ['tec_equipos', 'articulo_id', 'tec_articulos'], ['tec_equipos', 'orden_id', 'tec_ordenes'],
        ['tec_stock', 'almacen_id', 'tec_almacenes'], ['tec_stock', 'articulo_id', 'tec_articulos'], ['tec_asignaciones', 'tecnico_id', 'tec_tecnicos'], ['tec_asignaciones', 'articulo_id', 'tec_articulos'],
        ['tec_turnos', 'tecnico_id', 'tec_tecnicos'], ['tec_posiciones', 'tecnico_id', 'tec_tecnicos'], ['tec_credenciales', 'tecnico_id', 'tec_tecnicos'],
        ['tec_vehiculo_jornadas', 'tecnico_id', 'tec_tecnicos'], ['tec_vehiculo_jornadas', 'vehiculo_id', 'tec_vehiculos'], ['tec_vehiculo_asignaciones', 'tecnico_id', 'tec_tecnicos'],
        ['tec_vehiculo_asignaciones', 'vehiculo_id', 'tec_vehiculos'], ['tec_vehiculo_bloqueos', 'vehiculo_id', 'tec_vehiculos'], ['tec_combustible', 'vehiculo_id', 'tec_vehiculos'],
        ['tec_combustible', 'tecnico_id', 'tec_tecnicos'], ['tec_gastos', 'vehiculo_id', 'tec_vehiculos'], ['tec_gastos', 'tecnico_id', 'tec_tecnicos'], ['tec_almacenes', 'vehiculo_id', 'tec_vehiculos'],
        ['tec_liquidacion_lineas', 'importacion_id', 'tec_importaciones'],
        ['hue_presupuesto_capitulos', 'presupuesto_id', 'hue_presupuestos'], ['hue_presupuesto_partidas', 'presupuesto_id', 'hue_presupuestos'],
        ['hue_crono_tareas', 'obra_id', 'hue_obras'], ['hue_tareas', 'obra_id', 'hue_obras'], ['hue_subcontratas', 'obra_id', 'hue_obras'], ['hue_documentos', 'obra_id', 'hue_obras'],
        ['hue_incidencias', 'obra_id', 'hue_obras'], ['hue_certificaciones', 'obra_id', 'hue_obras'], ['hue_costes', 'obra_id', 'hue_obras'], ['hue_partes', 'obra_id', 'hue_obras'],
        ['hue_tesoreria', 'obra_id', 'hue_obras'], ['hue_avales', 'obra_id', 'hue_obras'], ['hue_pedidos', 'obra_id', 'hue_obras'], ['hue_facturas', 'obra_id', 'hue_obras'], ['hue_riesgos', 'obra_id', 'hue_obras'],
        ['hue_subcontrata_hitos', 'subcontrata_id', 'hue_subcontratas'], ['hue_incidencia_acciones', 'incidencia_id', 'hue_incidencias'], ['hue_pedido_lineas', 'pedido_id', 'hue_pedidos'],
        ['hue_tesoreria', 'certificacion_id', 'hue_certificaciones'], ['hue_tesoreria', 'factura_id', 'hue_facturas'],
        ['hue_pedidos', 'proveedor_id', 'hue_proveedores'], ['hue_facturas', 'proveedor_id', 'hue_proveedores'], ['hue_subcontratas', 'proveedor_id', 'hue_proveedores'],
        ['hue_tarifas', 'proveedor_id', 'hue_proveedores'], ['hue_tarifas', 'material_id', 'hue_materiales'], ['hue_tarifa_historial', 'tarifa_id', 'hue_tarifas'],
        ['hue_partes', 'trabajador_id', 'hue_trabajadores'], ['hue_nominas', 'trabajador_id', 'hue_trabajadores'], ['hue_rrhh_fichas', 'trabajador_id', 'hue_trabajadores'],
        ['hue_rrhh_documentos', 'trabajador_id', 'hue_trabajadores'], ['hue_evaluaciones', 'trabajador_id', 'hue_trabajadores'], ['hue_epis', 'trabajador_id', 'hue_trabajadores'],
        ['hue_prl', 'trabajador_id', 'hue_trabajadores'], ['hue_ausencias', 'trabajador_id', 'hue_trabajadores'], ['hue_evaluacion_objetivos', 'evaluacion_id', 'hue_evaluaciones'],
        ['hue_plantilla_partidas', 'plantilla_id', 'hue_plantillas'],
    ];
    $costesOrigen = ['parte' => 'hue_partes', 'pedido' => 'hue_pedidos', 'factura_prov' => 'hue_facturas', 'subcontrata' => 'hue_subcontrata_hitos'];
    $ficheros = [];
    $borradas = 0;
    $pdo->beginTransaction();
    try {
        for ($pase = 0; $pase < 4; $pase++) {
            $nuevas = 0;
            foreach ($reglas as [$hija, $col, $padre]) {
                $pids = $lista($padre);
                if ($pids === []) {
                    continue;
                }
                foreach ($selIn("SELECT id FROM $hija WHERE $col IN ({IN})", $pids) as [$id]) {
                    if (!isset($ids[$hija][(int) $id])) {
                        $ids[$hija][(int) $id] = true;
                        $orden[$hija] = true;
                        $nuevas++;
                    }
                }
            }
            foreach ($costesOrigen as $origen => $padre) {
                $pids = $lista($padre);
                if ($pids === []) {
                    continue;
                }
                foreach ($selIn("SELECT id FROM hue_costes WHERE origen = ? AND origen_id IN ({IN})", $pids, [$origen]) as [$id]) {
                    if (!isset($ids['hue_costes'][(int) $id])) {
                        $ids['hue_costes'][(int) $id] = true;
                        $orden['hue_costes'] = true;
                        $nuevas++;
                    }
                }
            }
            if ($nuevas === 0) {
                break;
            }
        }
        // Ficheros subidos durante la demo (se borran tras confirmar la transacción)
        foreach ([['tec_orden_adjuntos', 'ruta', 'reformas'], ['tec_ordenes', 'firma_path', 'reformas'], ['tec_combustible', 'ticket_path', 'tickets'],
            ['hue_rrhh_documentos', 'ruta', 'rrhh'], ['hue_nominas', 'pdf_ruta', 'nominas']] as [$t, $c, $area]) {
            foreach ($selIn("SELECT $c FROM $t WHERE $c IS NOT NULL AND id IN ({IN})", $lista($t)) as [$rel]) {
                $ficheros[] = [$area, (string) $rel];
            }
        }
        // Rastro en los registros de actividad
        $logMap = ['orden' => 'tec_ordenes', 'produccion' => 'tec_produccion', 'turno' => 'tec_turnos', 'traspaso' => 'tec_movimientos', 'importacion' => 'tec_importaciones',
            'tecnico' => 'tec_tecnicos', 'equipo' => 'tec_equipos', 'credencial' => 'tec_credenciales', 'vehiculo_bloqueo' => 'tec_vehiculo_bloqueos', 'vehiculo_asignacion' => 'tec_vehiculo_asignaciones',
            'gasto' => 'tec_gastos', 'combustible' => 'tec_combustible', 'asignacion' => 'tec_asignaciones', 'articulo' => 'tec_articulos', 'almacen' => 'tec_almacenes',
            'vehiculo_jornada' => 'tec_vehiculo_jornadas', 'vehiculo' => 'tec_vehiculos', 'zona' => 'tec_zonas', 'certificacion' => 'tec_ordenes'];
        foreach ($logMap as $ent => $t) {
            $borradas += $exeIn('DELETE FROM tec_log WHERE entidad = ? AND entidad_id IN ({IN})', $lista($t), [$ent]);
        }
        $borradas += $exeIn('DELETE FROM tec_log WHERE tecnico_id IN ({IN})', $lista('tec_tecnicos'));
        foreach (array_keys($orden) as $t) {
            if (str_starts_with($t, 'hue_')) {
                $borradas += $exeIn('DELETE FROM hue_auditoria WHERE entidad = ? AND entidad_id IN ({IN})', $lista($t), [$t]);
            }
        }
        // Filas registradas + hijas
        foreach (array_keys($orden) as $t) {
            $borradas += $exeIn("DELETE FROM $t WHERE id IN ({IN})", $lista($t));
        }
        foreach ($claves as [$t, $clave]) {
            if ($t === 'tec_ajustes' && $clave === 'clave_cifrado') {
                // Solo si nadie más la necesita (credenciales o secretos de API reales)
                $usos = (int) $pdo->query('SELECT COUNT(*) FROM tec_credenciales')->fetchColumn()
                    + (int) $pdo->query("SELECT COUNT(*) FROM tec_operadoras WHERE api_secreto_enc IS NOT NULL AND api_secreto_enc <> ''")->fetchColumn();
                if ($usos > 0) {
                    continue;
                }
            }
            if ($t === 'tec_ajustes') {
                $st = $pdo->prepare('DELETE FROM tec_ajustes WHERE clave = ?');
                $st->execute([$clave]);
                $borradas += $st->rowCount();
            }
        }
        // Referencias que filas reales (creadas durante la demo) pudieran tener a registros demo: se sueltan
        foreach ([['tec_ordenes', 'tecnico_id', 'tec_tecnicos'], ['tec_ordenes', 'zona_id', 'tec_zonas'], ['tec_tecnicos', 'zona_id', 'tec_zonas'], ['tec_tecnicos', 'vehiculo_id', 'tec_vehiculos'],
            ['tec_tecnicos', 'trabajador_id', 'hue_trabajadores'], ['tec_vehiculos', 'tecnico_id', 'tec_tecnicos'], ['tec_vehiculos', 'almacen_id', 'tec_almacenes'], ['tec_turnos', 'zona_id', 'tec_zonas'],
            ['tec_almacenes', 'tecnico_id', 'tec_tecnicos'], ['tec_equipos', 'tecnico_id', 'tec_tecnicos'], ['tec_equipos', 'almacen_id', 'tec_almacenes'],
            ['hue_presupuestos', 'obra_id', 'hue_obras'], ['hue_presupuestos', 'plantilla_id', 'hue_plantillas'], ['hue_obras', 'presupuesto_id', 'hue_presupuestos'],
            ['hue_obras', 'jefe_obra_id', 'hue_trabajadores'], ['hue_tareas', 'responsable_id', 'hue_trabajadores'], ['hue_pedido_lineas', 'material_id', 'hue_materiales'],
            ['hue_presupuesto_partidas', 'material_id', 'hue_materiales'], ['hue_presupuesto_partidas', 'proveedor_id', 'hue_proveedores'], ['hue_plantilla_partidas', 'material_id', 'hue_materiales']] as [$t, $c, $padre]) {
            $exeIn("UPDATE $t SET $c = NULL WHERE $c IN ({IN})", $lista($padre));
        }
        // Precios del baremo: vuelven a su valor previo si nadie los ha cambiado durante la demo
        foreach ($updates as [$t, $id, $d]) {
            if ($t !== 'tec_actividades' || empty($d['antes']) || empty($d['demo'])) {
                continue;
            }
            $st = $pdo->prepare('SELECT precio_cents, puntos, pago_tecnico_cents, precio_festivo_cents FROM tec_actividades WHERE id = ?');
            $st->execute([$id]);
            $act = $st->fetch(PDO::FETCH_ASSOC);
            if (!$act || (int) $act['precio_cents'] !== (int) $d['demo']['precio_cents'] || (int) $act['pago_tecnico_cents'] !== (int) $d['demo']['pago_tecnico_cents']
                || (int) $act['precio_festivo_cents'] !== (int) $d['demo']['precio_festivo_cents'] || abs((float) $act['puntos'] - (float) $d['demo']['puntos']) > 0.0001) {
                continue;
            }
            $a = $d['antes'];
            $pdo->prepare('UPDATE tec_actividades SET precio_cents = ?, puntos = ?, pago_tecnico_cents = ?, precio_festivo_cents = ? WHERE id = ?')
                ->execute([(int) $a['precio_cents'], (float) $a['puntos'], (int) $a['pago_tecnico_cents'], (int) $a['precio_festivo_cents'], $id]);
        }
        // Contadores de numeración: se deshace el avance de la demo si nadie ha numerado después
        foreach ($nums as [$clave, $d]) {
            [$pfx, $anio] = array_pad(explode('|', $clave), 2, '0');
            $st = $pdo->prepare('SELECT ultimo FROM hue_numeracion WHERE prefijo = ? AND anio = ?');
            $st->execute([$pfx, (int) $anio]);
            $actual = $st->fetchColumn();
            if ($actual === false || (int) $actual !== (int) ($d['demo'] ?? -1)) {
                continue;
            }
            if (($d['prev'] ?? null) === null) {
                $pdo->prepare('DELETE FROM hue_numeracion WHERE prefijo = ? AND anio = ?')->execute([$pfx, (int) $anio]);
            } else {
                $pdo->prepare('UPDATE hue_numeracion SET ultimo = ? WHERE prefijo = ? AND anio = ?')->execute([(int) $d['prev'], $pfx, (int) $anio]);
            }
        }
        $pdo->exec('DELETE FROM tec_demo_registro');
        $pdo->prepare('DELETE FROM tec_ajustes WHERE clave = ?')->execute(['demo_cargada']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[huerta_erp demo] borrado: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo borrar la demostración (no se ha cambiado nada): ' . $e->getMessage()];
    }
    tec_ajustes($pdo, true);
    foreach ($ficheros as [$area, $rel]) {
        $abs = tec_ruta_subida($area, $rel);
        if ($abs !== null) {
            @unlink($abs);
        }
    }
    return ['ok' => true, 'message' => sprintf('Demostración borrada: %s filas eliminadas en %s s. El módulo queda como antes de cargarla.',
        number_format($borradas, 0, ',', '.'), number_format(microtime(true) - $t0, 1, ',', '.')), 'filas' => $borradas];
}
