<?php
/**
 * Mi jornada (app móvil del técnico): consultas y operaciones de dominio de la vista
 * tec_mi_jornada y sus acciones mj_*. Todo acotado al técnico del contexto
 * (tec_tecnico_contexto): nada de lo que se lee o escribe aquí puede pertenecer a otro.
 *
 * El almacén (furgoneta, traspasos, movimientos de equipos) delega en includes/tec_almacen.php
 * cuando sus funciones existen; si no, usa los mínimos locales tec_mj_* de este fichero.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/tec_fichador.php';
if (is_file(__DIR__ . '/tec_almacen.php')) {
    require_once __DIR__ . '/tec_almacen.php';
}

if (defined('TEC_MJ_LOADED')) {
    return;
}
define('TEC_MJ_LOADED', 1);

/** Ejecuta $fn y convierte cualquier excepción en respuesta de error controlada. */
function tec_mj_try(callable $fn): array
{
    try {
        return $fn();
    } catch (InvalidArgumentException | RuntimeException $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    } catch (Throwable $e) {
        error_log('[huerta_erp] mi jornada: ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        return ['ok' => false, 'error' => 'No se pudo completar la operación. Inténtalo de nuevo.'];
    }
}

/** Técnico del contexto o excepción amable (para acciones). */
function tec_mj_tecnico(PDO $pdo): array
{
    $t = tec_tecnico_contexto($pdo);
    if (!$t) {
        throw new RuntimeException('Tu usuario no está vinculado a ningún técnico. Pide a la oficina que te vincule en Técnicos.');
    }
    return $t;
}

/** Normaliza un ID de orden tecleado/pegado ("pp 8006 2623231" → "PP80062623231"). */
function tec_mj_codigo(string $v): string
{
    $v = mb_strtoupper(trim($v));
    $v = preg_replace('/\s+/u', '', $v) ?? '';
    return mb_substr($v, 0, 80);
}

function tec_mj_objetivo(PDO $pdo, array $tec): float
{
    $o = (float) ($tec['objetivo_puntos_dia'] ?? 0);
    return $o > 0 ? $o : (float) tec_ajuste($pdo, 'puntos_objetivo_dia', '0');
}

/** Actividades del técnico: [botones de la hoja física, resto]. */
function tec_mj_actividades(PDO $pdo, array $tec): array
{
    $linea = (string) ($tec['linea'] ?? 'fibra');
    $acts = $linea === 'ambas' ? tec_actividades($pdo) : tec_actividades($pdo, $linea === 'reformas' ? 'reformas' : 'fibra');
    $hoja = [];
    $resto = [];
    foreach ($acts as $id => $a) {
        if (trim((string) $a['columna_hoja']) !== '') {
            $hoja[$id] = $a;
        } else {
            $resto[$id] = $a;
        }
    }
    return [$hoja, $resto];
}

/** Producción del técnico en una fecha (con datos de la actividad). */
function tec_mj_produccion(PDO $pdo, int $tecId, string $fecha): array
{
    $st = $pdo->prepare('SELECT p.id, p.fecha, p.codigo_orden, p.actividad_id, p.cantidad, p.festivo, p.puntos, p.estado, p.origen, p.created_at, p.motivo_rechazo,
            a.codigo AS act_codigo, a.descripcion AS act_desc, a.columna_hoja AS act_hoja
        FROM tec_produccion p LEFT JOIN tec_actividades a ON a.id = p.actividad_id
        WHERE p.tecnico_id = :t AND p.fecha = :f ORDER BY p.id DESC');
    $st->execute([':t' => $tecId, ':f' => $fecha]);
    $out = [];
    $hoy = tec_today();
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[] = [
            'id' => (int) $r['id'],
            'codigo' => (string) ($r['codigo_orden'] ?? ''),
            'tipo' => trim((string) $r['act_hoja']) !== '' ? (string) $r['act_hoja'] : (string) ($r['act_codigo'] ?? ''),
            'desc' => (string) ($r['act_desc'] ?? ''),
            'cantidad' => (float) $r['cantidad'],
            'festivo' => (int) $r['festivo'] === 1,
            'puntos' => (float) $r['puntos'],
            'estado' => (string) $r['estado'],
            'origen' => (string) $r['origen'],
            'hora' => substr((string) $r['created_at'], 11, 5),
            'motivo' => (string) ($r['motivo_rechazo'] ?? ''),
            'borrable' => (string) $r['origen'] === 'app' && (string) $r['estado'] === 'pendiente' && (string) $r['fecha'] === $hoy,
        ];
    }
    return $out;
}

/** Órdenes del técnico para hoy: fibra con fecha hoy + reformas abiertas (o con cita/fecha hoy). */
function tec_mj_ordenes(PDO $pdo, int $tecId): array
{
    $hoy = tec_today();
    $cerr = [];
    foreach (tec_estados_orden() as $k => $e) {
        if ($e['cerrada']) {
            $cerr[] = $k;
        }
    }
    $ph = [];
    $p = [':t1' => $tecId, ':f1' => $hoy, ':t2' => $tecId, ':c1' => $hoy . ' 00:00:00', ':c2' => $hoy . ' 23:59:59', ':f2' => $hoy];
    foreach ($cerr as $i => $e) {
        $ph[] = ':e' . $i;
        $p[':e' . $i] = $e;
    }
    $sql = 'SELECT o.*, c.color AS com_color, c.color_texto AS com_color_texto, c.nombre AS com_nombre, op.nombre AS op_nombre, op.conector AS op_conector,
            a.codigo AS act_codigo, a.columna_hoja AS act_hoja
        FROM tec_ordenes o
        LEFT JOIN tec_comercializadoras c ON c.id = o.comercializadora_id
        LEFT JOIN tec_operadoras op ON op.id = o.operadora_id
        LEFT JOIN tec_actividades a ON a.id = o.actividad_id
        WHERE (o.tecnico_id = :t1 AND o.linea = \'fibra\' AND o.fecha = :f1)
           OR (o.tecnico_id = :t2 AND o.linea = \'reformas\' AND ((o.estado NOT IN (' . implode(',', $ph) . ')) OR (o.cita_at BETWEEN :c1 AND :c2) OR o.fecha = :f2))
        ORDER BY o.linea, o.franja_inicio, o.cita_at, o.id';
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Orden que pertenece al técnico (o excepción). */
function tec_mj_orden_propia(PDO $pdo, int $tecId, int $ordenId): array
{
    if ($ordenId <= 0) {
        throw new InvalidArgumentException('Falta la orden.');
    }
    $st = $pdo->prepare('SELECT * FROM tec_ordenes WHERE id = :id AND tecnico_id = :t');
    $st->execute([':id' => $ordenId, ':t' => $tecId]);
    $o = $st->fetch(PDO::FETCH_ASSOC);
    if (!$o) {
        throw new RuntimeException('Esa orden no está asignada a ti.');
    }
    return $o;
}

/** ¿El estado de esta orden lo gobierna la API/webhook de la operadora? */
function tec_mj_orden_por_api(array $o, ?string $conector = null): bool
{
    $origen = (string) ($o['origen'] ?? 'manual');
    $con = (string) ($conector ?? '');
    return in_array($origen, ['api', 'webhook'], true) && in_array($con, ['api_rest', 'webhook'], true);
}

/* ───────────────────────── Almacén: furgoneta y traspasos ───────────────────────── */

/** Almacén (furgoneta) del técnico. */
function tec_mj_almacen_id(PDO $pdo, array $tec): ?int
{
    if (function_exists('tec_almacen_de_tecnico')) {
        try {
            $r = tec_almacen_de_tecnico($pdo, (int) $tec['id']);
            if (is_array($r)) {
                $r = $r['id'] ?? null;
            }
            if ($r) {
                return (int) $r;
            }
        } catch (Throwable $e) {
            error_log('[huerta_erp] tec_almacen_de_tecnico: ' . $e->getMessage());
        }
    }
    $st = $pdo->prepare("SELECT id FROM tec_almacenes WHERE tipo = 'furgoneta' AND activo = 1 AND (tecnico_id = :t OR (vehiculo_id IS NOT NULL AND vehiculo_id = :v)) ORDER BY CASE WHEN tecnico_id = :t2 THEN 0 ELSE 1 END, id LIMIT 1");
    $st->execute([':t' => (int) $tec['id'], ':v' => (int) ($tec['vehiculo_id'] ?? 0), ':t2' => (int) $tec['id']]);
    $id = $st->fetchColumn();
    return $id ? (int) $id : null;
}

/** Contenido de la furgoneta: equipos serializados y fungibles con cantidad. */
function tec_mj_furgoneta(PDO $pdo, array $tec): array
{
    $alm = tec_mj_almacen_id($pdo, $tec);
    $out = ['almacen_id' => $alm, 'equipos' => [], 'fungibles' => []];
    if (!$alm) {
        return $out;
    }
    $st = $pdo->prepare("SELECT e.id, e.numero_serie, e.mac, e.estado, e.articulo_id, a.nombre AS articulo, a.codigo AS art_codigo
        FROM tec_equipos e JOIN tec_articulos a ON a.id = e.articulo_id
        WHERE e.almacen_id = :a AND e.estado IN ('en_furgoneta','averiado') ORDER BY a.nombre, e.numero_serie");
    $st->execute([':a' => $alm]);
    $out['equipos'] = $st->fetchAll(PDO::FETCH_ASSOC);
    $st = $pdo->prepare("SELECT s.articulo_id, s.cantidad, a.nombre, a.codigo, a.unidad, a.categoria
        FROM tec_stock s JOIN tec_articulos a ON a.id = s.articulo_id
        WHERE s.almacen_id = :a AND s.cantidad > 0 AND a.serializado = 0 ORDER BY a.categoria, a.nombre");
    $st->execute([':a' => $alm]);
    $out['fungibles'] = $st->fetchAll(PDO::FETCH_ASSOC);
    return $out;
}

/** Traspasos pendientes que otros le quieren pasar al técnico ($entrantes) o que él ha enviado. */
function tec_mj_traspasos(PDO $pdo, int $tecId, bool $entrantes = true): array
{
    $col = $entrantes ? 'm.tecnico_destino_id' : 'm.tecnico_origen_id';
    $otro = $entrantes ? 'm.tecnico_origen_id' : 'm.tecnico_destino_id';
    $st = $pdo->prepare("SELECT m.id, m.articulo_id, m.equipo_id, m.cantidad, m.notas, m.created_at, a.nombre AS articulo, a.unidad, e.numero_serie,
            t.nombre AS otro_nombre, t.apellidos AS otro_apellidos
        FROM tec_movimientos m JOIN tec_articulos a ON a.id = m.articulo_id
        LEFT JOIN tec_equipos e ON e.id = m.equipo_id
        LEFT JOIN tec_tecnicos t ON t.id = $otro
        WHERE m.tipo = 'traspaso_tecnico' AND m.estado = 'pendiente' AND $col = :t ORDER BY m.created_at DESC, m.id DESC");
    $st->execute([':t' => $tecId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Vehículo del técnico (el suyo fijo o el asignado ahora). */
function tec_mj_vehiculo(PDO $pdo, array $tec): ?array
{
    $vid = (int) ($tec['vehiculo_id'] ?? 0);
    if ($vid <= 0) {
        $now = tec_now();
        $st = $pdo->prepare("SELECT vehiculo_id FROM tec_vehiculo_asignaciones WHERE tecnico_id = :t AND estado = 'activa' AND start_at <= :n1 AND end_at >= :n2 ORDER BY start_at DESC LIMIT 1");
        $st->execute([':t' => (int) $tec['id'], ':n1' => $now, ':n2' => $now]);
        $vid = (int) $st->fetchColumn();
    }
    if ($vid <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM tec_vehiculos WHERE id = :id');
    $st->execute([':id' => $vid]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function tec_mj_vehiculo_jornada(PDO $pdo, int $vehId, int $tecId, string $fecha): ?array
{
    $st = $pdo->prepare('SELECT * FROM tec_vehiculo_jornadas WHERE vehiculo_id = :v AND tecnico_id = :t AND fecha = :f');
    $st->execute([':v' => $vehId, ':t' => $tecId, ':f' => $fecha]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Equipo de la furgoneta del técnico por id o nº de serie (o excepción). */
function tec_mj_equipo_propio(PDO $pdo, array $tec, int $equipoId, string $serie = ''): array
{
    $alm = tec_mj_almacen_id($pdo, $tec);
    if (!$alm) {
        throw new RuntimeException('No tienes furgoneta asignada.');
    }
    if ($equipoId > 0) {
        $st = $pdo->prepare('SELECT * FROM tec_equipos WHERE id = :id');
        $st->execute([':id' => $equipoId]);
    } else {
        $st = $pdo->prepare('SELECT * FROM tec_equipos WHERE numero_serie = :s');
        $st->execute([':s' => trim($serie)]);
    }
    $e = $st->fetch(PDO::FETCH_ASSOC);
    if (!$e || (int) $e['almacen_id'] !== $alm || !in_array((string) $e['estado'], ['en_furgoneta', 'averiado'], true)) {
        throw new RuntimeException('Ese equipo no está en tu furgoneta.');
    }
    return $e;
}

/**
 * Crea un traspaso a un compañero. $equipos: ids; $fungibles: [articulo_id => cantidad].
 * Delega en tec_traspaso_crear (almacén) si existe. Devuelve nº de líneas creadas.
 */
function tec_mj_traspaso_crear(PDO $pdo, array $tec, int $destTecId, array $equipos, array $fungibles, string $notas = ''): int
{
    $tecId = (int) $tec['id'];
    if ($destTecId <= 0 || $destTecId === $tecId) {
        throw new InvalidArgumentException('Elige el compañero al que le pasas el material.');
    }
    $dest = tec_tecnico($pdo, $destTecId);
    if (!$dest || (string) $dest['estado'] === 'baja') {
        throw new InvalidArgumentException('Ese compañero no existe o está de baja.');
    }
    $alm = tec_mj_almacen_id($pdo, $tec);
    $almDest = tec_mj_almacen_id($pdo, $dest);
    if (!$alm) {
        throw new RuntimeException('No tienes furgoneta asignada.');
    }
    if (!$almDest) {
        throw new RuntimeException('Tu compañero no tiene furgoneta asignada. Avisa a la oficina.');
    }
    $equipos = array_values(array_unique(array_filter(array_map('intval', $equipos))));
    $fung = [];
    foreach ($fungibles as $art => $cant) {
        $c = tec_num($cant);
        if ((int) $art > 0 && $c > 0) {
            $fung[(int) $art] = $c;
        }
    }
    if ($equipos === [] && $fung === []) {
        throw new InvalidArgumentException('Selecciona al menos un equipo o una cantidad de material.');
    }
    // Validación de propiedad ANTES de mover nada.
    foreach ($equipos as $eid) {
        tec_mj_equipo_propio($pdo, $tec, $eid);
    }
    $stk = $pdo->prepare('SELECT s.cantidad, a.serializado, a.nombre FROM tec_stock s JOIN tec_articulos a ON a.id = s.articulo_id WHERE s.almacen_id = :a AND s.articulo_id = :r');
    foreach ($fung as $art => $c) {
        $stk->execute([':a' => $alm, ':r' => $art]);
        $row = $stk->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int) $row['serializado'] === 1) {
            throw new RuntimeException('Ese material no está en tu furgoneta.');
        }
        if ((float) $row['cantidad'] + 1e-9 < $c) {
            throw new RuntimeException('No tienes tanto ' . $row['nombre'] . ' (quedan ' . tec_fmt_num((float) $row['cantidad']) . ').');
        }
    }

    if (function_exists('tec_traspaso_crear')) {
        $r = tec_traspaso_crear($pdo, $equipos, $fung, $tecId, $destTecId, $notas);
        return count((array) ($r['movimientos'] ?? []));
    }

    // Mínimo local: movimientos 'traspaso_tecnico' pendientes (o confirmados si no se exige aceptación).
    $acepta = tec_ajuste($pdo, 'traspaso_requiere_aceptacion', '1') === '1';
    $now = tec_now();
    $pdo->beginTransaction();
    try {
        $mov = $pdo->prepare('INSERT INTO tec_movimientos (tipo, articulo_id, equipo_id, cantidad, almacen_origen_id, almacen_destino_id, tecnico_origen_id, tecnico_destino_id, estado, usuario_id, notas, created_at, confirmado_at)
            VALUES (:tipo, :art, :eq, :cant, :ao, :ad, :to, :td, :est, :u, :n, :c, :cf)');
        $n = 0;
        foreach ($equipos as $eid) {
            $e = tec_mj_equipo_propio($pdo, $tec, $eid);
            $mov->execute([':tipo' => 'traspaso_tecnico', ':art' => (int) $e['articulo_id'], ':eq' => $eid, ':cant' => 1, ':ao' => $alm, ':ad' => $almDest, ':to' => $tecId, ':td' => $destTecId,
                ':est' => $acepta ? 'pendiente' : 'confirmado', ':u' => tec_user_id() ?: null, ':n' => $notas !== '' ? mb_substr($notas, 0, 255) : null, ':c' => $now, ':cf' => $acepta ? null : $now]);
            if ($acepta) {
                $pdo->prepare("UPDATE tec_equipos SET estado = 'transito', updated_at = :u WHERE id = :id")->execute([':u' => $now, ':id' => $eid]);
            } else {
                $pdo->prepare("UPDATE tec_equipos SET almacen_id = :a, tecnico_id = :t, estado = 'en_furgoneta', updated_at = :u WHERE id = :id")->execute([':a' => $almDest, ':t' => $destTecId, ':u' => $now, ':id' => $eid]);
            }
            $n++;
        }
        foreach ($fung as $art => $c) {
            tec_mj_stock_sumar($pdo, $alm, $art, -$c);
            if (!$acepta) {
                tec_mj_stock_sumar($pdo, $almDest, $art, $c);
            }
            $mov->execute([':tipo' => 'traspaso_tecnico', ':art' => $art, ':eq' => null, ':cant' => $c, ':ao' => $alm, ':ad' => $almDest, ':to' => $tecId, ':td' => $destTecId,
                ':est' => $acepta ? 'pendiente' : 'confirmado', ':u' => tec_user_id() ?: null, ':n' => $notas !== '' ? mb_substr($notas, 0, 255) : null, ':c' => $now, ':cf' => $acepta ? null : $now]);
            $n++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $n;
}

/** Suma (o resta) stock de un artículo en un almacén (mínimo local). */
function tec_mj_stock_sumar(PDO $pdo, int $alm, int $art, float $delta): void
{
    $up = $pdo->prepare('UPDATE tec_stock SET cantidad = cantidad + :d, updated_at = :u WHERE almacen_id = :a AND articulo_id = :r');
    $up->execute([':d' => $delta, ':u' => tec_now(), ':a' => $alm, ':r' => $art]);
    if ($up->rowCount() === 0) {
        $pdo->prepare('INSERT INTO tec_stock (almacen_id, articulo_id, cantidad, updated_at) VALUES (:a, :r, :c, :u)')
            ->execute([':a' => $alm, ':r' => $art, ':c' => $delta, ':u' => tec_now()]);
    }
}

/** Acepta o rechaza un traspaso dirigido al técnico. */
function tec_mj_traspaso_responder(PDO $pdo, array $tec, int $movId, bool $aceptar): void
{
    $st = $pdo->prepare("SELECT * FROM tec_movimientos WHERE id = :id AND tipo = 'traspaso_tecnico'");
    $st->execute([':id' => $movId]);
    $m = $st->fetch(PDO::FETCH_ASSOC);
    if (!$m || (int) $m['tecnico_destino_id'] !== (int) $tec['id']) {
        throw new RuntimeException('Ese traspaso no es para ti.');
    }
    if ((string) $m['estado'] !== 'pendiente') {
        throw new RuntimeException('Ese traspaso ya estaba resuelto.');
    }
    if (function_exists('tec_traspaso_resolver')) {
        tec_traspaso_resolver($pdo, [$movId], $aceptar, (int) $tec['id']);
        return;
    }
    $now = tec_now();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE tec_movimientos SET estado = :e, confirmado_at = :c WHERE id = :id')->execute([':e' => $aceptar ? 'confirmado' : 'rechazado', ':c' => $now, ':id' => $movId]);
        if ($m['equipo_id']) {
            if ($aceptar) {
                $pdo->prepare("UPDATE tec_equipos SET almacen_id = :a, tecnico_id = :t, estado = 'en_furgoneta', updated_at = :u WHERE id = :id")
                    ->execute([':a' => (int) $m['almacen_destino_id'], ':t' => (int) $tec['id'], ':u' => $now, ':id' => (int) $m['equipo_id']]);
            } else {
                $pdo->prepare("UPDATE tec_equipos SET estado = 'en_furgoneta', updated_at = :u WHERE id = :id")->execute([':u' => $now, ':id' => (int) $m['equipo_id']]);
            }
        } else {
            $destino = $aceptar ? (int) $m['almacen_destino_id'] : (int) $m['almacen_origen_id'];
            if ($destino > 0) {
                tec_mj_stock_sumar($pdo, $destino, (int) $m['articulo_id'], (float) $m['cantidad']);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Cambia el estado de un equipo desde campo.
 * $op: instalar (en orden) | averiado | retirar (equipo instalado en cliente → vuelve a la furgoneta).
 */
function tec_mj_equipo(PDO $pdo, array $tec, string $op, int $equipoId, string $serie, array $d): string
{
    $tecId = (int) $tec['id'];
    $alm = tec_mj_almacen_id($pdo, $tec);
    if (!$alm) {
        throw new RuntimeException('No tienes furgoneta asignada.');
    }
    $now = tec_now();
    $orden = null;
    $codigo = tec_mj_codigo((string) ($d['codigo_orden'] ?? ''));
    if ((int) ($d['orden_id'] ?? 0) > 0) {
        $orden = tec_mj_orden_propia($pdo, $tecId, (int) $d['orden_id']);
        $codigo = (string) $orden['codigo_externo'];
    } elseif ($codigo !== '') {
        $st = $pdo->prepare('SELECT * FROM tec_ordenes WHERE codigo_externo = :c AND tecnico_id = :t ORDER BY id DESC LIMIT 1');
        $st->execute([':c' => $codigo, ':t' => $tecId]);
        $orden = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    $notas = mb_substr(trim((string) ($d['notas'] ?? '')), 0, 255);

    if ($op === 'retirar') {
        $serie = trim($serie);
        if ($serie === '') {
            throw new InvalidArgumentException('Indica el nº de serie del equipo retirado.');
        }
        $st = $pdo->prepare('SELECT * FROM tec_equipos WHERE numero_serie = :s');
        $st->execute([':s' => $serie]);
        $e = $st->fetch(PDO::FETCH_ASSOC);
        $estadoNuevo = !empty($d['averiado']) ? 'averiado' : 'en_furgoneta';
        if ($e && !in_array((string) $e['estado'], ['instalado', 'devuelto_operadora', 'baja'], true)) {
            throw new RuntimeException('Ese nº de serie ya figura en un almacén o furgoneta (' . (tec_equipo_estados()[$e['estado']]['label'] ?? $e['estado']) . ').');
        }
        if (function_exists('tec_equipo_mover') && function_exists('tec_equipo_alta')) {
            if (!$e) {
                $art = (int) ($d['articulo_id'] ?? 0);
                if ($art <= 0) {
                    throw new InvalidArgumentException('Ese nº de serie no existe: elige qué tipo de equipo es para darlo de alta.');
                }
                $eid = tec_equipo_alta($pdo, $art, $serie, $alm, ['notas' => 'Retirado de cliente desde la app' . ($codigo !== '' ? ' (' . $codigo . ')' : '') . ($notas !== '' ? ': ' . $notas : '')]);
                if ($estadoNuevo === 'averiado') {
                    tec_equipo_mover($pdo, $eid, 'averia', null, ['notas' => $notas !== '' ? $notas : null, 'usuario_id' => tec_user_id() ?: null]);
                }
            } else {
                tec_equipo_mover($pdo, (int) $e['id'], 'retirada', ['tecnico_id' => $tecId, 'averiado' => $estadoNuevo === 'averiado'], ['notas' => $notas !== '' ? $notas : null, 'usuario_id' => tec_user_id() ?: null]);
            }
            return 'Equipo ' . mb_strtoupper($serie) . ' retirado y cargado en tu furgoneta' . ($estadoNuevo === 'averiado' ? ' como averiado.' : '.');
        }
        if (!$e) {
            $art = (int) ($d['articulo_id'] ?? 0);
            $chk = $pdo->prepare("SELECT id FROM tec_articulos WHERE id = :id AND serializado = 1 AND activo = 1");
            $chk->execute([':id' => $art]);
            if (!$chk->fetchColumn()) {
                throw new InvalidArgumentException('Ese nº de serie no existe: elige qué tipo de equipo es para darlo de alta.');
            }
            $pdo->prepare('INSERT INTO tec_equipos (articulo_id, numero_serie, estado, almacen_id, tecnico_id, orden_id, codigo_orden, notas, created_at, updated_at) VALUES (:a, :s, :e, :al, :t, :o, :c, :n, :cr, :up)')
                ->execute([':a' => $art, ':s' => mb_substr($serie, 0, 120), ':e' => $estadoNuevo, ':al' => $alm, ':t' => $tecId, ':o' => $orden ? (int) $orden['id'] : null, ':c' => $codigo !== '' ? $codigo : null,
                    ':n' => 'Retirado de cliente desde la app' . ($notas !== '' ? ': ' . $notas : ''), ':cr' => $now, ':up' => $now]);
            $eid = (int) $pdo->lastInsertId();
            $artId = $art;
        } else {
            $eid = (int) $e['id'];
            $artId = (int) $e['articulo_id'];
            $pdo->prepare('UPDATE tec_equipos SET estado = :e, almacen_id = :a, tecnico_id = :t, updated_at = :u WHERE id = :id')
                ->execute([':e' => $estadoNuevo, ':a' => $alm, ':t' => $tecId, ':u' => $now, ':id' => $eid]);
        }
        tec_mj_movimiento($pdo, 'retirada', $artId, $eid, null, $alm, $tecId, $orden, $codigo, $notas);
        return 'Equipo ' . $serie . ' retirado y cargado en tu furgoneta' . ($estadoNuevo === 'averiado' ? ' como averiado.' : '.');
    }

    $e = tec_mj_equipo_propio($pdo, $tec, $equipoId, $serie);
    $eid = (int) $e['id'];
    if ($op === 'instalar') {
        if ($codigo === '') {
            throw new InvalidArgumentException('Indica el ID de la orden donde lo instalas.');
        }
        if (function_exists('tec_equipo_mover')) {
            tec_equipo_mover($pdo, $eid, 'instalacion', ['orden_id' => $orden ? (int) $orden['id'] : null, 'codigo_orden' => $codigo, 'tecnico_id' => $tecId],
                ['notas' => $notas !== '' ? $notas : null, 'usuario_id' => tec_user_id() ?: null]);
        } else {
            $pdo->prepare("UPDATE tec_equipos SET estado = 'instalado', almacen_id = NULL, tecnico_id = :t, orden_id = :o, codigo_orden = :c, cliente_ref = :cr, instalado_at = :i, updated_at = :u WHERE id = :id")
                ->execute([':t' => $tecId, ':o' => $orden ? (int) $orden['id'] : null, ':c' => $codigo, ':cr' => $orden ? mb_substr(trim((string) $orden['cliente_nombre'] . ' · ' . (string) $orden['direccion']), 0, 255) : null,
                    ':i' => $now, ':u' => $now, ':id' => $eid]);
            tec_mj_movimiento($pdo, 'instalacion', (int) $e['articulo_id'], $eid, $alm, null, $tecId, $orden, $codigo, $notas);
        }
        return 'Equipo ' . $e['numero_serie'] . ' instalado en ' . $codigo . '.';
    }
    if ($op === 'averiado') {
        if (function_exists('tec_equipo_mover')) {
            if ((string) $e['estado'] === 'averiado') {
                throw new RuntimeException('Ese equipo ya está marcado como averiado.');
            }
            tec_equipo_mover($pdo, $eid, 'averia', null, ['notas' => $notas !== '' ? $notas : null, 'usuario_id' => tec_user_id() ?: null]);
        } else {
            $pdo->prepare("UPDATE tec_equipos SET estado = 'averiado', notas = :n, updated_at = :u WHERE id = :id")
                ->execute([':n' => $notas !== '' ? $notas : $e['notas'], ':u' => $now, ':id' => $eid]);
            tec_mj_movimiento($pdo, 'averia', (int) $e['articulo_id'], $eid, $alm, $alm, $tecId, $orden, $codigo, $notas);
        }
        return 'Equipo ' . $e['numero_serie'] . ' marcado como averiado. Devuélvelo al almacén.';
    }
    throw new InvalidArgumentException('Operación no válida.');
}

function tec_mj_movimiento(PDO $pdo, string $tipo, int $art, ?int $eq, ?int $almOrigen, ?int $almDest, int $tecId, ?array $orden, string $codigo, string $notas, float $cant = 1.0): void
{
    $pdo->prepare('INSERT INTO tec_movimientos (tipo, articulo_id, equipo_id, cantidad, almacen_origen_id, almacen_destino_id, tecnico_origen_id, tecnico_destino_id, orden_id, codigo_orden, estado, usuario_id, notas, created_at, confirmado_at)
        VALUES (:tipo, :art, :eq, :cant, :ao, :ad, :to, :td, :o, :c, :e, :u, :n, :cr, :cf)')
        ->execute([':tipo' => $tipo, ':art' => $art, ':eq' => $eq, ':cant' => $cant, ':ao' => $almOrigen, ':ad' => $almDest, ':to' => $tecId, ':td' => $tecId,
            ':o' => $orden ? (int) $orden['id'] : null, ':c' => $codigo !== '' ? $codigo : null, ':e' => 'confirmado', ':u' => tec_user_id() ?: null,
            ':n' => $notas !== '' ? $notas : null, ':cr' => tec_now(), ':cf' => tec_now()]);
}

/* ───────────────────────── Datos agregados (vista + mj_datos) ───────────────────────── */

function tec_mj_datos(PDO $pdo, array $tec): array
{
    $tecId = (int) $tec['id'];
    $hoy = tec_today();
    $prod = tec_mj_produccion($pdo, $tecId, $hoy);
    $puntos = 0.0;
    foreach ($prod as $p) {
        if ($p['estado'] !== 'rechazado') {
            $puntos += $p['puntos'];
        }
    }
    $fich = ['estado' => 'sin_fichar', 'label' => 'Sin fichar', 'tone' => 'neutral', 'entrada' => null];
    if ((int) ($tec['user_id'] ?? 0) > 0) {
        $e = tec_fichador_estado_hoy($pdo, [(int) $tec['user_id']]);
        $fich = $e[(int) $tec['user_id']] ?? $fich;
    }
    $ordenes = [];
    foreach (tec_mj_ordenes($pdo, $tecId) as $o) {
        $ordenes[] = ['id' => (int) $o['id'], 'codigo' => (string) $o['codigo_externo'], 'estado' => (string) $o['estado']];
    }
    return [
        'ok' => true,
        'fecha' => $hoy,
        'produccion' => $prod,
        'puntos' => round($puntos, 2),
        'objetivo' => tec_mj_objetivo($pdo, $tec),
        'entrantes' => count(tec_mj_traspasos($pdo, $tecId, true)),
        'fichaje' => ['estado' => $fich['estado'], 'label' => $fich['label'], 'tone' => $fich['tone'], 'entrada' => $fich['entrada'] ? substr((string) $fich['entrada'], 11, 5) : null],
        'ordenes' => $ordenes,
        'ts' => tec_now(),
    ];
}
