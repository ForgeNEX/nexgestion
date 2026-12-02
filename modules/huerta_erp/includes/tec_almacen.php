<?php
/**
 * Capa de dominio de ALMACÉN Y TRAZABILIDAD (familia tec_*).
 *
 * Modelo: un almacén principal + un subalmacén por furgoneta (tec_almacenes.tipo='furgoneta',
 * tecnico_id = su técnico). Los artículos fungibles (serializado=0) viven en tec_stock
 * (cantidad por almacén); los serializados viven en tec_equipos (una fila por nº de serie,
 * con estado + almacén + técnico + orden). TODO cambio queda en tec_movimientos.
 * Todas las operaciones públicas son ATÓMICAS (transacción propia, o se unen a la del llamante)
 * y lanzan InvalidArgumentException/RuntimeException con mensaje para el usuario.
 *
 * ── API pública ─────────────────────────────────────────────────────────────────────────
 *  tec_almacen_principal_id(PDO $pdo): int
 *  tec_almacenes(PDO $pdo, bool $soloActivos = true): array<int,array>        (+ tecnico_nombre, matricula)
 *  tec_almacen_de_tecnico(PDO $pdo, int $tecnicoId): ?array                   su furgoneta (o null)
 *  tec_almacen_nombre(array $alm): string
 *  tec_articulos(PDO $pdo, string $categoria = '', bool $soloActivos = true): array<int,array>
 *  tec_articulo(PDO $pdo, int $id): ?array
 *  tec_stock_cantidad(PDO $pdo, int $almacenId, int $articuloId): float
 *  tec_stock_mover(PDO $pdo, int $articuloId, float $cantidad, ?int $almacenOrigen, ?int $almacenDestino,
 *                  string $tipo, array $extra = []): int                        id del movimiento
 *        (fungibles; nunca deja stock negativo; extra: tecnico_origen_id, tecnico_destino_id, orden_id,
 *         codigo_orden, notas, estado, usuario_id)
 *  tec_stock_ajustar(PDO $pdo, int $almacenId, int $articuloId, float $nuevaCantidad, string $notas = ''): ?int
 *  tec_stock_consumir(PDO $pdo, int $tecnicoId, int $articuloId, float $cantidad, ?int $ordenId = null, string $codigoOrden = ''): int
 *  tec_stock_almacen(PDO $pdo, int $almacenId): list<array>                   (fungibles + serializados contados)
 *  tec_stock_matriz(PDO $pdo): array{almacenes,articulos,cant,total,transito,averiados}
 *  tec_equipo(PDO $pdo, int $id): ?array
 *  tec_equipo_por_serie(PDO $pdo, string $serieOMac): ?array
 *  tec_equipo_alta(PDO $pdo, int $articuloId, string $serie, ?int $almacenId = null, array $extra = []): int
 *  tec_equipos_alta_lote(PDO $pdo, int $articuloId, array $lineas, ?int $almacenId = null, string $notas = ''): array
 *        lineas "SERIE" o "SERIE;MAC" → ['creados'=>int,'ids'=>[],'duplicados'=>[],'errores'=>[]]
 *  tec_equipo_mover(PDO $pdo, int $equipoId, string $tipo, array|int|null $destino = null, array $extra = []): array
 *        máquina de estados; destino = int (almacen_id | tecnico_id | orden_id según tipo) o
 *        array{almacen_id?,tecnico_id?,orden_id?,codigo_orden?,cliente_ref?,averiado?}
 *        → ['equipo'=>fila nueva, 'movimiento_id'=>int]
 *  tec_equipo_transiciones(): array<tipo, array{desde:list<string>, label:string}>
 *  tec_equipo_acciones_posibles(array $equipo): list<string>                   tipos aplicables
 *  tec_traspaso_crear(PDO $pdo, array $equipos, array $fungibles, int $tecnicoOrigen, int $tecnicoDestino,
 *                     string $notas = ''): array{grupo:string, movimientos:list<int>, pendiente:bool}
 *        equipos = ids o nº de serie; fungibles = [articulo_id => cantidad] o [['articulo_id'=>..,'cantidad'=>..]]
 *  tec_traspaso_resolver(PDO $pdo, array|string|int $ref, bool $aceptar, ?int $tecnicoQueResuelve = null,
 *                        string $motivo = ''): array{resueltos:int, aceptado:bool}
 *        ref = ids de movimiento o clave de grupo (tec_traspaso_grupo_clave). null = resuelve la oficina.
 *  tec_traspaso_grupo_clave(array $mov): string
 *  tec_traspasos(PDO $pdo, string $estado = 'pendiente', ?int $tecnicoId = null, int $limite = 200): list<array>  agrupados
 *  tec_equipo_ubicacion(array $equipo, array $tecnicos, array $almacenes, ?array $traspaso = null): array{icono,texto,detalle,tono}
 *  tec_equipo_historial(PDO $pdo, int $equipoId): list<array>
 *  tec_equipo_localizar(PDO $pdo, string $serie): ?array{equipo,articulo,ubicacion,historial,traspaso,acciones}
 *  tec_movimiento_describir(array $mov, array $tecnicos, array $almacenes): string
 *  tec_asignacion_estados(): array
 *  tec_asignaciones_alertas(PDO $pdo, int $dias = 30): array{caducados:list, proximos:list}
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/tec_import.php';

if (defined('TEC_ALMACEN_LOADED')) {
    return;
}
define('TEC_ALMACEN_LOADED', 1);

/* ───────────────────────── Utilidades internas ───────────────────────── */

/** Ejecuta $fn en transacción (o dentro de la del llamante si ya hay una abierta). */
function tec_alm_tx(PDO $pdo, callable $fn): mixed
{
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Inserta un movimiento y devuelve su id. */
function tec_alm_mov_insert(PDO $pdo, array $m): int
{
    $estado = (string) ($m['estado'] ?? 'confirmado');
    $now = tec_now();
    $pdo->prepare('INSERT INTO tec_movimientos (tipo, articulo_id, equipo_id, cantidad, almacen_origen_id, almacen_destino_id, tecnico_origen_id, tecnico_destino_id, orden_id, codigo_orden, estado, usuario_id, notas, created_at, confirmado_at)
        VALUES (:tipo, :art, :eq, :cant, :ao, :ad, :to, :td, :ord, :cod, :est, :usr, :notas, :c, :conf)')
        ->execute([
            ':tipo' => (string) $m['tipo'], ':art' => (int) $m['articulo_id'], ':eq' => !empty($m['equipo_id']) ? (int) $m['equipo_id'] : null,
            ':cant' => (float) ($m['cantidad'] ?? 1),
            ':ao' => !empty($m['almacen_origen_id']) ? (int) $m['almacen_origen_id'] : null,
            ':ad' => !empty($m['almacen_destino_id']) ? (int) $m['almacen_destino_id'] : null,
            ':to' => !empty($m['tecnico_origen_id']) ? (int) $m['tecnico_origen_id'] : null,
            ':td' => !empty($m['tecnico_destino_id']) ? (int) $m['tecnico_destino_id'] : null,
            ':ord' => !empty($m['orden_id']) ? (int) $m['orden_id'] : null,
            ':cod' => trim((string) ($m['codigo_orden'] ?? '')) !== '' ? mb_substr(trim((string) $m['codigo_orden']), 0, 80) : null,
            ':est' => $estado, ':usr' => !empty($m['usuario_id']) ? (int) $m['usuario_id'] : (tec_user_id() ?: null),
            ':notas' => trim((string) ($m['notas'] ?? '')) !== '' ? mb_substr(trim((string) $m['notas']), 0, 255) : null,
            ':c' => (string) ($m['created_at'] ?? $now), ':conf' => $estado === 'confirmado' ? $now : null,
        ]);
    return (int) $pdo->lastInsertId();
}

/** Suma (o resta) cantidad a tec_stock. Lanza si el resultado fuese negativo. */
function tec_alm_stock_delta(PDO $pdo, int $almacenId, int $articuloId, float $delta): float
{
    $st = $pdo->prepare('SELECT id, cantidad FROM tec_stock WHERE almacen_id = :a AND articulo_id = :r');
    $st->execute([':a' => $almacenId, ':r' => $articuloId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    $actual = $row ? (float) $row['cantidad'] : 0.0;
    $nueva = round($actual + $delta, 3);
    if ($nueva < -0.0001) {
        $art = tec_articulo($pdo, $articuloId);
        $alm = tec_almacen($pdo, $almacenId);
        throw new RuntimeException(sprintf('Stock insuficiente de «%s» en %s: hay %s y se piden %s.',
            (string) ($art['nombre'] ?? '#' . $articuloId), $alm ? tec_almacen_nombre($alm) : 'el almacén', tec_fmt_num($actual), tec_fmt_num(-$delta)));
    }
    if ($row) {
        $pdo->prepare('UPDATE tec_stock SET cantidad = :c, updated_at = :u WHERE id = :id')
            ->execute([':c' => $nueva, ':u' => tec_now(), ':id' => (int) $row['id']]);
    } else {
        $pdo->prepare('INSERT INTO tec_stock (almacen_id, articulo_id, cantidad, updated_at) VALUES (:a, :r, :c, :u)')
            ->execute([':a' => $almacenId, ':r' => $articuloId, ':c' => $nueva, ':u' => tec_now()]);
    }
    return $nueva;
}

function tec_alm_notificar(PDO $pdo, ?int $tecnicoId, string $msg, string $tipo = 'info', string $href = 'router.php?view=tec_mi_jornada'): void
{
    if (!$tecnicoId || !function_exists('core_notify')) {
        return;
    }
    $t = tec_tecnico($pdo, $tecnicoId);
    $uid = (int) ($t['user_id'] ?? 0);
    if ($uid <= 0) {
        return;
    }
    try {
        core_notify($uid, $msg, $tipo, $href, ['module' => TEC_SLUG, 'area' => 'almacen']);
    } catch (Throwable $e) {
        error_log('[huerta_erp] core_notify: ' . $e->getMessage());
    }
}

/* ───────────────────────── Almacenes ───────────────────────── */

function tec_almacen_tipos(): array
{
    return ['principal' => 'Almacén principal', 'furgoneta' => 'Furgoneta (subalmacén)', 'otro' => 'Otro'];
}

function tec_almacen(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM tec_almacenes WHERE id = :id');
    $st->execute([':id' => $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

function tec_almacen_principal_id(PDO $pdo): int
{
    $id = (int) $pdo->query("SELECT id FROM tec_almacenes WHERE tipo = 'principal' ORDER BY activo DESC, id ASC LIMIT 1")->fetchColumn();
    if ($id > 0) {
        return $id;
    }
    $pdo->prepare("INSERT INTO tec_almacenes (nombre, tipo, activo, created_at, updated_at) VALUES ('Almacén principal', 'principal', 1, :c, :u)")
        ->execute([':c' => tec_now(), ':u' => tec_now()]);
    return (int) $pdo->lastInsertId();
}

/** Almacenes (principal primero, luego furgonetas) con nombre de técnico y matrícula. */
function tec_almacenes(PDO $pdo, bool $soloActivos = true): array
{
    $sql = 'SELECT a.*, t.nombre AS tec_nombre, t.apellidos AS tec_apellidos, v.matricula AS matricula
        FROM tec_almacenes a
        LEFT JOIN tec_tecnicos t ON t.id = a.tecnico_id
        LEFT JOIN tec_vehiculos v ON v.id = a.vehiculo_id'
        . ($soloActivos ? ' WHERE a.activo = 1' : '')
        . " ORDER BY CASE a.tipo WHEN 'principal' THEN 0 WHEN 'otro' THEN 1 ELSE 2 END, a.nombre";
    $out = [];
    foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['tecnico_nombre'] = trim((string) ($r['tec_nombre'] ?? '') . ' ' . (string) ($r['tec_apellidos'] ?? ''));
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

function tec_almacen_nombre(array $alm): string
{
    $n = (string) ($alm['nombre'] ?? 'Almacén');
    return $n;
}

/** Furgoneta (subalmacén) del técnico: por tec_almacenes.tecnico_id o por su vehículo. */
function tec_almacen_de_tecnico(PDO $pdo, int $tecnicoId): ?array
{
    if ($tecnicoId <= 0) {
        return null;
    }
    $st = $pdo->prepare("SELECT * FROM tec_almacenes WHERE tecnico_id = :t AND tipo = 'furgoneta' AND activo = 1 ORDER BY id LIMIT 1");
    $st->execute([':t' => $tecnicoId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if ($r) {
        return $r;
    }
    $st2 = $pdo->prepare('SELECT a.* FROM tec_tecnicos t JOIN tec_vehiculos v ON v.id = t.vehiculo_id JOIN tec_almacenes a ON a.id = v.almacen_id WHERE t.id = :t AND a.activo = 1');
    $st2->execute([':t' => $tecnicoId]);
    $r = $st2->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/* ───────────────────────── Artículos ───────────────────────── */

function tec_articulos(PDO $pdo, string $categoria = '', bool $soloActivos = true): array
{
    $sql = 'SELECT * FROM tec_articulos WHERE 1=1';
    $p = [];
    if ($soloActivos) {
        $sql .= ' AND activo = 1';
    }
    if ($categoria !== '' && array_key_exists($categoria, tec_articulo_categorias())) {
        $sql .= ' AND categoria = :cat';
        $p[':cat'] = $categoria;
    }
    $st = $pdo->prepare($sql . " ORDER BY CASE categoria WHEN 'equipo' THEN 0 WHEN 'material' THEN 1 WHEN 'herramienta' THEN 2 ELSE 3 END, nombre");
    $st->execute($p);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(int) $r['id']] = $r;
    }
    return $out;
}

function tec_articulo(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM tec_articulos WHERE id = :id');
    $st->execute([':id' => $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/* ───────────────────────── Stock fungible ───────────────────────── */

function tec_stock_cantidad(PDO $pdo, int $almacenId, int $articuloId): float
{
    $st = $pdo->prepare('SELECT cantidad FROM tec_stock WHERE almacen_id = :a AND articulo_id = :r');
    $st->execute([':a' => $almacenId, ':r' => $articuloId]);
    return (float) ($st->fetchColumn() ?: 0);
}

/**
 * Mueve stock fungible entre almacenes (origen null = entra de fuera; destino null = sale: consumo,
 * baja, entrega a técnico…). Transaccional, sin stock negativo. Devuelve el id del movimiento.
 * Si extra['estado'] = 'pendiente' (traspasos) solo descuenta del origen: el destino se abona al aceptar.
 */
function tec_stock_mover(PDO $pdo, int $articuloId, float $cantidad, ?int $almacenOrigen, ?int $almacenDestino, string $tipo, array $extra = []): int
{
    $art = tec_articulo($pdo, $articuloId);
    if (!$art) {
        throw new InvalidArgumentException('El artículo no existe.');
    }
    if ((int) $art['serializado'] === 1 && (string) $art['categoria'] === 'equipo') {
        throw new InvalidArgumentException('«' . $art['nombre'] . '» es un equipo serializado: se mueve por nº de serie.');
    }
    if (!array_key_exists($tipo, tec_movimiento_tipos())) {
        throw new InvalidArgumentException('Tipo de movimiento no válido.');
    }
    $cantidad = round($cantidad, 3);
    if ($cantidad <= 0) {
        throw new InvalidArgumentException('La cantidad debe ser mayor que cero.');
    }
    $almacenOrigen = $almacenOrigen ?: null;
    $almacenDestino = $almacenDestino ?: null;
    if ($almacenOrigen === null && $almacenDestino === null) {
        throw new InvalidArgumentException('Indica almacén de origen o de destino.');
    }
    if ($almacenOrigen !== null && $almacenOrigen === $almacenDestino) {
        throw new InvalidArgumentException('Origen y destino son el mismo almacén.');
    }
    $ao = $almacenOrigen ? tec_almacen($pdo, $almacenOrigen) : null;
    $ad = $almacenDestino ? tec_almacen($pdo, $almacenDestino) : null;
    if (($almacenOrigen && !$ao) || ($almacenDestino && !$ad)) {
        throw new InvalidArgumentException('Almacén no válido.');
    }
    $estado = (string) ($extra['estado'] ?? 'confirmado');
    return (int) tec_alm_tx($pdo, static function () use ($pdo, $articuloId, $cantidad, $almacenOrigen, $almacenDestino, $ao, $ad, $tipo, $extra, $estado) {
        if ($almacenOrigen) {
            tec_alm_stock_delta($pdo, $almacenOrigen, $articuloId, -$cantidad);
        }
        if ($almacenDestino && $estado === 'confirmado') {
            tec_alm_stock_delta($pdo, $almacenDestino, $articuloId, $cantidad);
        }
        return tec_alm_mov_insert($pdo, [
            'tipo' => $tipo, 'articulo_id' => $articuloId, 'cantidad' => $cantidad,
            'almacen_origen_id' => $almacenOrigen, 'almacen_destino_id' => $almacenDestino,
            'tecnico_origen_id' => $extra['tecnico_origen_id'] ?? ($ao['tecnico_id'] ?? null),
            'tecnico_destino_id' => $extra['tecnico_destino_id'] ?? ($ad['tecnico_id'] ?? null),
            'orden_id' => $extra['orden_id'] ?? null, 'codigo_orden' => $extra['codigo_orden'] ?? null,
            'notas' => $extra['notas'] ?? null, 'estado' => $estado, 'usuario_id' => $extra['usuario_id'] ?? null,
        ]);
    });
}

/** Ajuste de inventario: fija la cantidad contada. Devuelve id de movimiento o null si no cambia. */
function tec_stock_ajustar(PDO $pdo, int $almacenId, int $articuloId, float $nuevaCantidad, string $notas = ''): ?int
{
    if ($nuevaCantidad < 0) {
        throw new InvalidArgumentException('La cantidad contada no puede ser negativa.');
    }
    if (!tec_almacen($pdo, $almacenId)) {
        throw new InvalidArgumentException('Almacén no válido.');
    }
    $art = tec_articulo($pdo, $articuloId);
    if (!$art) {
        throw new InvalidArgumentException('El artículo no existe.');
    }
    if ((int) $art['serializado'] === 1 && (string) $art['categoria'] === 'equipo') {
        throw new InvalidArgumentException('Los equipos serializados se ajustan por nº de serie (baja o entrada).');
    }
    return tec_alm_tx($pdo, static function () use ($pdo, $almacenId, $articuloId, $nuevaCantidad, $notas) {
        $actual = tec_stock_cantidad($pdo, $almacenId, $articuloId);
        $delta = round($nuevaCantidad - $actual, 3);
        if (abs($delta) < 0.0005) {
            return null;
        }
        tec_alm_stock_delta($pdo, $almacenId, $articuloId, $delta);
        return tec_alm_mov_insert($pdo, [
            'tipo' => 'ajuste', 'articulo_id' => $articuloId, 'cantidad' => abs($delta),
            'almacen_origen_id' => $delta < 0 ? $almacenId : null, 'almacen_destino_id' => $delta > 0 ? $almacenId : null,
            'notas' => trim(($notas !== '' ? $notas . ' · ' : '') . 'Recuento: ' . tec_fmt_num($actual, 3) . ' → ' . tec_fmt_num($nuevaCantidad, 3)),
        ]);
    });
}

/** Consumo de material en una orden desde la furgoneta del técnico. */
function tec_stock_consumir(PDO $pdo, int $tecnicoId, int $articuloId, float $cantidad, ?int $ordenId = null, string $codigoOrden = ''): int
{
    $alm = tec_almacen_de_tecnico($pdo, $tecnicoId);
    if (!$alm) {
        throw new InvalidArgumentException('El técnico no tiene furgoneta (subalmacén) asignada.');
    }
    return tec_stock_mover($pdo, $articuloId, $cantidad, (int) $alm['id'], null, 'consumo', ['tecnico_origen_id' => $tecnicoId, 'orden_id' => $ordenId, 'codigo_orden' => $codigoOrden]);
}

/** Existencias de un almacén: fungibles (tec_stock) + serializados contados desde tec_equipos. */
function tec_stock_almacen(PDO $pdo, int $almacenId): array
{
    $out = [];
    $st = $pdo->prepare('SELECT s.articulo_id, s.cantidad, a.codigo, a.nombre, a.categoria, a.unidad, a.serializado, a.stock_minimo
        FROM tec_stock s JOIN tec_articulos a ON a.id = s.articulo_id WHERE s.almacen_id = :a AND s.cantidad <> 0 ORDER BY a.nombre');
    $st->execute([':a' => $almacenId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['cantidad'] = (float) $r['cantidad'];
        $r['averiados'] = 0;
        $out[(int) $r['articulo_id']] = $r;
    }
    $st2 = $pdo->prepare("SELECT e.articulo_id, a.codigo, a.nombre, a.categoria, a.unidad, a.serializado, a.stock_minimo,
            SUM(CASE WHEN e.estado IN ('en_almacen','en_furgoneta') THEN 1 ELSE 0 END) AS cantidad,
            SUM(CASE WHEN e.estado = 'averiado' THEN 1 ELSE 0 END) AS averiados
        FROM tec_equipos e JOIN tec_articulos a ON a.id = e.articulo_id
        WHERE e.almacen_id = :a AND e.estado IN ('en_almacen','en_furgoneta','averiado')
        GROUP BY e.articulo_id, a.codigo, a.nombre, a.categoria, a.unidad, a.serializado, a.stock_minimo");
    $st2->execute([':a' => $almacenId]);
    foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $id = (int) $r['articulo_id'];
        $r['cantidad'] = (float) $r['cantidad'] + (float) ($out[$id]['cantidad'] ?? 0);
        $r['averiados'] = (int) $r['averiados'];
        $out[$id] = $r;
    }
    uasort($out, static fn($a, $b) => strcmp((string) $a['nombre'], (string) $b['nombre']));
    return array_values($out);
}

/**
 * Matriz artículos × almacenes. cant[art][alm] = disponible (fungible o equipos utilizables);
 * transito[art] = en traspaso pendiente; averiados[art][alm] = equipos averiados.
 */
function tec_stock_matriz(PDO $pdo): array
{
    $almacenes = tec_almacenes($pdo);
    $articulos = tec_articulos($pdo);
    $cant = [];
    $aver = [];
    foreach ($pdo->query('SELECT almacen_id, articulo_id, cantidad FROM tec_stock')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $cant[(int) $r['articulo_id']][(int) $r['almacen_id']] = ((float) ($cant[(int) $r['articulo_id']][(int) $r['almacen_id']] ?? 0)) + (float) $r['cantidad'];
    }
    $q = "SELECT articulo_id, almacen_id, estado, COUNT(*) AS n FROM tec_equipos WHERE almacen_id IS NOT NULL AND estado IN ('en_almacen','en_furgoneta','averiado') GROUP BY articulo_id, almacen_id, estado";
    foreach ($pdo->query($q)->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $a = (int) $r['articulo_id'];
        $al = (int) $r['almacen_id'];
        if ((string) $r['estado'] === 'averiado') {
            $aver[$a][$al] = ($aver[$a][$al] ?? 0) + (int) $r['n'];
        } else {
            $cant[$a][$al] = ((float) ($cant[$a][$al] ?? 0)) + (int) $r['n'];
        }
    }
    $transito = [];
    foreach ($pdo->query("SELECT articulo_id, SUM(cantidad) AS n FROM tec_movimientos WHERE tipo = 'traspaso_tecnico' AND estado = 'pendiente' GROUP BY articulo_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $transito[(int) $r['articulo_id']] = (float) $r['n'];
    }
    $total = [];
    foreach ($articulos as $id => $a) {
        $total[$id] = array_sum($cant[$id] ?? []);
    }
    return ['almacenes' => $almacenes, 'articulos' => $articulos, 'cant' => $cant, 'total' => $total, 'transito' => $transito, 'averiados' => $aver];
}

/* ───────────────────────── Equipos serializados ───────────────────────── */

function tec_equipo(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM tec_equipos WHERE id = :id');
    $st->execute([':id' => $id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/** Busca por nº de serie o MAC (sin distinguir mayúsculas; MAC admite sin separadores). */
function tec_equipo_por_serie(PDO $pdo, string $serieOMac): ?array
{
    $v = mb_strtoupper(trim($serieOMac));
    if ($v === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM tec_equipos WHERE UPPER(numero_serie) = :s LIMIT 1');
    $st->execute([':s' => $v]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if ($r) {
        return $r;
    }
    $mac = preg_replace('/[^0-9A-F]/', '', $v);
    if (strlen((string) $mac) === 12) {
        $fmt = implode(':', str_split((string) $mac, 2));
        $st = $pdo->prepare('SELECT * FROM tec_equipos WHERE UPPER(mac) = :m1 OR UPPER(mac) = :m2 OR UPPER(mac) = :m3 LIMIT 1');
        $st->execute([':m1' => $fmt, ':m2' => str_replace(':', '-', $fmt), ':m3' => $mac]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if ($r) {
            return $r;
        }
    }
    $st = $pdo->prepare('SELECT * FROM tec_equipos WHERE UPPER(mac) = :m LIMIT 1');
    $st->execute([':m' => $v]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/** Alta de un equipo serializado con movimiento 'entrada'. Devuelve id. */
function tec_equipo_alta(PDO $pdo, int $articuloId, string $serie, ?int $almacenId = null, array $extra = []): int
{
    $art = tec_articulo($pdo, $articuloId);
    if (!$art) {
        throw new InvalidArgumentException('El artículo no existe.');
    }
    if ((int) $art['serializado'] !== 1) {
        throw new InvalidArgumentException('«' . $art['nombre'] . '» no es serializado: da entrada por cantidad.');
    }
    $serie = mb_strtoupper(trim(preg_replace('/\s+/', '', $serie) ?? ''));
    if ($serie === '' || mb_strlen($serie) > 120) {
        throw new InvalidArgumentException('Nº de serie vacío o demasiado largo.');
    }
    $almacenId = $almacenId ?: tec_almacen_principal_id($pdo);
    $alm = tec_almacen($pdo, $almacenId);
    if (!$alm) {
        throw new InvalidArgumentException('Almacén no válido.');
    }
    return (int) tec_alm_tx($pdo, static function () use ($pdo, $articuloId, $serie, $alm, $extra) {
        if (tec_equipo_por_serie($pdo, $serie)) {
            throw new RuntimeException('El nº de serie ' . $serie . ' ya existe.');
        }
        $enFurgo = (string) $alm['tipo'] === 'furgoneta' && (int) $alm['tecnico_id'] > 0;
        $mac = mb_strtoupper(trim((string) ($extra['mac'] ?? '')));
        $now = tec_now();
        $pdo->prepare('INSERT INTO tec_equipos (articulo_id, numero_serie, mac, estado, almacen_id, tecnico_id, notas, created_at, updated_at) VALUES (:a, :s, :m, :e, :al, :t, :n, :c, :u)')
            ->execute([':a' => $articuloId, ':s' => $serie, ':m' => $mac !== '' ? mb_substr($mac, 0, 40) : null,
                ':e' => $enFurgo ? 'en_furgoneta' : 'en_almacen', ':al' => (int) $alm['id'], ':t' => $enFurgo ? (int) $alm['tecnico_id'] : null,
                ':n' => trim((string) ($extra['notas_equipo'] ?? '')) ?: null, ':c' => $now, ':u' => $now]);
        $id = (int) $pdo->lastInsertId();
        tec_alm_mov_insert($pdo, ['tipo' => 'entrada', 'articulo_id' => $articuloId, 'equipo_id' => $id, 'cantidad' => 1,
            'almacen_destino_id' => (int) $alm['id'], 'tecnico_destino_id' => $enFurgo ? (int) $alm['tecnico_id'] : null, 'notas' => $extra['notas'] ?? null]);
        return $id;
    });
}

/**
 * Alta masiva: una línea por equipo ("SERIE" o "SERIE;MAC" / "SERIE,MAC" / tab). Todo o nada
 * para errores de datos del artículo; los duplicados se saltan y se informan.
 */
function tec_equipos_alta_lote(PDO $pdo, int $articuloId, array $lineas, ?int $almacenId = null, string $notas = ''): array
{
    $res = ['creados' => 0, 'ids' => [], 'duplicados' => [], 'errores' => []];
    $vistos = [];
    return tec_alm_tx($pdo, static function () use ($pdo, $articuloId, $lineas, $almacenId, $notas, $res, $vistos) {
        foreach ($lineas as $l) {
            $l = trim((string) $l);
            if ($l === '') {
                continue;
            }
            $partes = preg_split('/[;,\t]+/', $l) ?: [$l];
            $serie = mb_strtoupper(trim((string) ($partes[0] ?? '')));
            $mac = trim((string) ($partes[1] ?? ''));
            if ($serie === '' || in_array(tec_norm($serie), ['n serie', 'serie', 'numero serie', 'numero de serie', 'num serie', 'sn', 'serial', 'serial number', 'numero serie mac'], true)) {
                continue;
            }
            if (isset($vistos[$serie]) || tec_equipo_por_serie($pdo, $serie)) {
                $res['duplicados'][] = $serie;
                continue;
            }
            $vistos[$serie] = true;
            try {
                $id = tec_equipo_alta($pdo, $articuloId, $serie, $almacenId, ['mac' => $mac, 'notas' => $notas]);
                $res['ids'][] = $id;
                $res['creados']++;
            } catch (InvalidArgumentException $e) {
                throw $e;
            } catch (Throwable $e) {
                $res['errores'][] = $serie . ': ' . $e->getMessage();
            }
        }
        return $res;
    });
}

/** Transiciones válidas de la máquina de estados de un equipo. */
function tec_equipo_transiciones(): array
{
    return [
        'entrada' => ['desde' => ['devuelto_operadora', 'baja'], 'label' => 'Reingresar en almacén'],
        'carga_furgoneta' => ['desde' => ['en_almacen', 'en_furgoneta'], 'label' => 'Cargar a furgoneta'],
        'devolucion_almacen' => ['desde' => ['en_furgoneta', 'averiado'], 'label' => 'Devolver al almacén'],
        'averia' => ['desde' => ['en_almacen', 'en_furgoneta', 'instalado'], 'label' => 'Marcar averiado'],
        'instalacion' => ['desde' => ['en_furgoneta', 'en_almacen'], 'label' => 'Instalar en cliente'],
        'retirada' => ['desde' => ['instalado'], 'label' => 'Retirar de cliente'],
        'devolucion_operadora' => ['desde' => ['en_almacen', 'averiado', 'en_furgoneta'], 'label' => 'Devolver a operadora'],
        'baja' => ['desde' => ['en_almacen', 'en_furgoneta', 'averiado', 'instalado', 'devuelto_operadora'], 'label' => 'Dar de baja'],
    ];
}

function tec_equipo_acciones_posibles(array $equipo): array
{
    $out = [];
    foreach (tec_equipo_transiciones() as $tipo => $t) {
        if (in_array((string) $equipo['estado'], $t['desde'], true)) {
            $out[] = $tipo;
        }
    }
    return $out;
}

/** Datos de una orden por id o por código externo (para instalar). */
function tec_alm_orden(PDO $pdo, ?int $ordenId, string $codigo): ?array
{
    if ($ordenId) {
        $st = $pdo->prepare('SELECT id, codigo_externo, cliente_nombre, direccion, poblacion, tecnico_id FROM tec_ordenes WHERE id = :id');
        $st->execute([':id' => $ordenId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if ($r) {
            return $r;
        }
    }
    $codigo = trim($codigo);
    if ($codigo !== '') {
        $st = $pdo->prepare('SELECT id, codigo_externo, cliente_nombre, direccion, poblacion, tecnico_id FROM tec_ordenes WHERE codigo_externo = :c ORDER BY id DESC LIMIT 1');
        $st->execute([':c' => $codigo]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }
    return null;
}

/**
 * Mueve un equipo según la máquina de estados y registra el movimiento.
 *   entrada              → en_almacen (reingreso; destino almacen_id o principal)
 *   carga_furgoneta      → en_furgoneta + técnico (destino tecnico_id o almacen_id de una furgoneta)
 *   devolucion_almacen   → en_almacen (o sigue averiado si lo estaba) en principal/almacen_id
 *   averia               → averiado (se queda donde está; si estaba instalado vuelve a la furgoneta del técnico)
 *   instalacion          → instalado + orden_id/codigo_orden/cliente_ref (destino orden_id int o array)
 *   retirada             → en_furgoneta del técnico (o averiado si destino['averiado'])
 *   devolucion_operadora → devuelto_operadora (fuera de inventario)
 *   baja                 → baja
 * Los traspasos entre técnicos van por tec_traspaso_crear().
 */
function tec_equipo_mover(PDO $pdo, int $equipoId, string $tipo, array|int|null $destino = null, array $extra = []): array
{
    $trans = tec_equipo_transiciones();
    if ($tipo === 'traspaso_tecnico') {
        throw new InvalidArgumentException('Los traspasos entre técnicos se hacen desde «Traspasos».');
    }
    if (!isset($trans[$tipo])) {
        throw new InvalidArgumentException('Operación no válida para un equipo.');
    }
    $d = is_array($destino) ? $destino : [];
    if (is_int($destino) && $destino > 0) {
        $clave = match ($tipo) {
            'carga_furgoneta', 'retirada' => 'tecnico_id',
            'instalacion' => 'orden_id',
            default => 'almacen_id',
        };
        $d[$clave] = $destino;
    }
    return tec_alm_tx($pdo, static function () use ($pdo, $equipoId, $tipo, $d, $extra, $trans) {
        $e = tec_equipo($pdo, $equipoId);
        if (!$e) {
            throw new InvalidArgumentException('El equipo no existe.');
        }
        $estado = (string) $e['estado'];
        if ($estado === 'transito') {
            throw new RuntimeException('El equipo ' . $e['numero_serie'] . ' está en un traspaso pendiente: acéptalo o recházalo primero.');
        }
        if (!in_array($estado, $trans[$tipo]['desde'], true)) {
            $lbl = tec_equipo_estados()[$estado]['label'] ?? $estado;
            throw new RuntimeException('No se puede «' . mb_strtolower($trans[$tipo]['label']) . '» un equipo que está «' . mb_strtolower($lbl) . '».');
        }
        $principal = tec_almacen_principal_id($pdo);
        $n = ['estado' => $estado, 'almacen_id' => $e['almacen_id'] !== null ? (int) $e['almacen_id'] : null,
            'tecnico_id' => $e['tecnico_id'] !== null ? (int) $e['tecnico_id'] : null,
            'orden_id' => $e['orden_id'] !== null ? (int) $e['orden_id'] : null, 'codigo_orden' => $e['codigo_orden'],
            'cliente_ref' => $e['cliente_ref'], 'instalado_at' => $e['instalado_at']];
        $movOrden = null;
        $movCodigo = null;
        switch ($tipo) {
            case 'entrada':
            case 'devolucion_almacen':
                $alm = tec_almacen($pdo, (int) ($d['almacen_id'] ?? 0) ?: $principal);
                if (!$alm) {
                    throw new InvalidArgumentException('Almacén de destino no válido.');
                }
                if ((string) $alm['tipo'] === 'furgoneta') {
                    throw new InvalidArgumentException('Para llevarlo a una furgoneta usa «Cargar a furgoneta».');
                }
                $n['estado'] = ($tipo === 'devolucion_almacen' && ($estado === 'averiado' || !empty($d['averiado']))) ? 'averiado' : 'en_almacen';
                $n['almacen_id'] = (int) $alm['id'];
                $n['tecnico_id'] = null;
                $n['orden_id'] = null;
                $n['codigo_orden'] = null;
                $n['cliente_ref'] = null;
                break;
            case 'carga_furgoneta':
                $alm = null;
                if (!empty($d['tecnico_id'])) {
                    $alm = tec_almacen_de_tecnico($pdo, (int) $d['tecnico_id']);
                    if (!$alm) {
                        throw new InvalidArgumentException('Ese técnico no tiene furgoneta (subalmacén) asignada.');
                    }
                } elseif (!empty($d['almacen_id'])) {
                    $alm = tec_almacen($pdo, (int) $d['almacen_id']);
                }
                if (!$alm || (string) $alm['tipo'] !== 'furgoneta') {
                    throw new InvalidArgumentException('Indica el técnico o la furgoneta de destino.');
                }
                if ((int) $alm['id'] === (int) $n['almacen_id']) {
                    throw new RuntimeException('El equipo ' . $e['numero_serie'] . ' ya está en esa furgoneta.');
                }
                $n['estado'] = 'en_furgoneta';
                $n['almacen_id'] = (int) $alm['id'];
                $n['tecnico_id'] = (int) ($d['tecnico_id'] ?? 0) ?: ((int) $alm['tecnico_id'] ?: null);
                break;
            case 'averia':
                $n['estado'] = 'averiado';
                if ($estado === 'instalado') {
                    $alm = $n['tecnico_id'] ? tec_almacen_de_tecnico($pdo, (int) $n['tecnico_id']) : null;
                    $n['almacen_id'] = $alm ? (int) $alm['id'] : $principal;
                    if (!$alm) {
                        $n['tecnico_id'] = null;
                    }
                }
                if (!empty($d['almacen_id'])) {
                    $alm = tec_almacen($pdo, (int) $d['almacen_id']);
                    if (!$alm) {
                        throw new InvalidArgumentException('Almacén no válido.');
                    }
                    $n['almacen_id'] = (int) $alm['id'];
                    $n['tecnico_id'] = (string) $alm['tipo'] === 'furgoneta' ? ((int) $alm['tecnico_id'] ?: null) : null;
                }
                break;
            case 'instalacion':
                $orden = tec_alm_orden($pdo, !empty($d['orden_id']) ? (int) $d['orden_id'] : null, (string) ($d['codigo_orden'] ?? ''));
                $codigo = trim((string) ($d['codigo_orden'] ?? ''));
                if (!$orden && $codigo === '') {
                    throw new InvalidArgumentException('Indica la orden (ID de la operadora) donde se instala.');
                }
                $n['estado'] = 'instalado';
                $n['almacen_id'] = null;
                $n['tecnico_id'] = (int) ($d['tecnico_id'] ?? 0) ?: ($n['tecnico_id'] ?: ($orden && $orden['tecnico_id'] ? (int) $orden['tecnico_id'] : null));
                $n['orden_id'] = $orden ? (int) $orden['id'] : null;
                $n['codigo_orden'] = $orden ? (string) $orden['codigo_externo'] : mb_substr($codigo, 0, 80);
                $ref = trim((string) ($d['cliente_ref'] ?? ''));
                if ($ref === '' && $orden) {
                    $ref = trim((string) $orden['cliente_nombre'] . ' · ' . trim((string) $orden['direccion'] . ' ' . (string) $orden['poblacion']), ' ·');
                }
                $n['cliente_ref'] = $ref !== '' ? mb_substr($ref, 0, 255) : null;
                $n['instalado_at'] = tec_now();
                $movOrden = $n['orden_id'];
                $movCodigo = $n['codigo_orden'];
                break;
            case 'retirada':
                $tec = (int) ($d['tecnico_id'] ?? 0) ?: (int) $n['tecnico_id'];
                $alm = $tec ? tec_almacen_de_tecnico($pdo, $tec) : null;
                $movOrden = $n['orden_id'];
                $movCodigo = $n['codigo_orden'];
                $n['estado'] = !empty($d['averiado']) ? 'averiado' : 'en_furgoneta';
                if ($alm) {
                    $n['almacen_id'] = (int) $alm['id'];
                    $n['tecnico_id'] = $tec;
                } else {
                    $n['almacen_id'] = $principal;
                    $n['tecnico_id'] = null;
                    if ($n['estado'] === 'en_furgoneta') {
                        $n['estado'] = 'en_almacen';
                    }
                }
                $n['orden_id'] = null;
                $n['codigo_orden'] = null;
                $n['cliente_ref'] = null;
                $n['instalado_at'] = null;
                break;
            case 'devolucion_operadora':
            case 'baja':
                $n['estado'] = $tipo === 'baja' ? 'baja' : 'devuelto_operadora';
                $n['almacen_id'] = null;
                $n['tecnico_id'] = null;
                break;
        }
        $pdo->prepare('UPDATE tec_equipos SET estado = :e, almacen_id = :a, tecnico_id = :t, orden_id = :o, codigo_orden = :c, cliente_ref = :r, instalado_at = :i, updated_at = :u WHERE id = :id')
            ->execute([':e' => $n['estado'], ':a' => $n['almacen_id'], ':t' => $n['tecnico_id'], ':o' => $n['orden_id'], ':c' => $n['codigo_orden'],
                ':r' => $n['cliente_ref'], ':i' => $n['instalado_at'], ':u' => tec_now(), ':id' => $equipoId]);
        $movId = tec_alm_mov_insert($pdo, [
            'tipo' => $tipo, 'articulo_id' => (int) $e['articulo_id'], 'equipo_id' => $equipoId, 'cantidad' => 1,
            'almacen_origen_id' => $e['almacen_id'], 'almacen_destino_id' => $n['almacen_id'],
            'tecnico_origen_id' => $e['tecnico_id'], 'tecnico_destino_id' => $n['tecnico_id'],
            'orden_id' => $movOrden, 'codigo_orden' => $movCodigo, 'notas' => $extra['notas'] ?? null, 'usuario_id' => $extra['usuario_id'] ?? null,
        ]);
        tec_log($pdo, 'equipo', $equipoId, $tipo, (string) $e['numero_serie'] . ': ' . $estado . ' → ' . $n['estado'], $n['tecnico_id']);
        return ['equipo' => tec_equipo($pdo, $equipoId), 'movimiento_id' => $movId];
    });
}

/* ───────────────────────── Traspasos entre técnicos ───────────────────────── */

/** Clave de grupo: los movimientos creados juntos comparten origen, destino e instante. */
function tec_traspaso_grupo_clave(array $mov): string
{
    return 'g' . (int) ($mov['tecnico_origen_id'] ?? 0) . '-' . (int) ($mov['tecnico_destino_id'] ?? 0) . '-' . preg_replace('/\D/', '', (string) ($mov['created_at'] ?? ''));
}

/**
 * Traspaso de equipos y material de la furgoneta de un técnico a la de otro (en campo).
 * Si el ajuste traspaso_requiere_aceptacion=1 queda PENDIENTE (equipos en 'transito', material
 * descontado del origen) hasta que el destinatario (o la oficina) lo acepte/rechace.
 */
function tec_traspaso_crear(PDO $pdo, array $equipos, array $fungibles, int $tecnicoOrigen, int $tecnicoDestino, string $notas = ''): array
{
    if ($tecnicoOrigen <= 0 || $tecnicoDestino <= 0) {
        throw new InvalidArgumentException('Indica técnico de origen y de destino.');
    }
    if ($tecnicoOrigen === $tecnicoDestino) {
        throw new InvalidArgumentException('El técnico de origen y el de destino son el mismo.');
    }
    $to = tec_tecnico($pdo, $tecnicoOrigen);
    $td = tec_tecnico($pdo, $tecnicoDestino);
    if (!$to || !$td) {
        throw new InvalidArgumentException('Técnico no encontrado.');
    }
    $ao = tec_almacen_de_tecnico($pdo, $tecnicoOrigen);
    $ad = tec_almacen_de_tecnico($pdo, $tecnicoDestino);
    if (!$ao || !$ad) {
        throw new InvalidArgumentException('Los dos técnicos necesitan furgoneta (subalmacén) asignada.');
    }
    // Normaliza fungibles a [articulo_id => cantidad]
    $fung = [];
    foreach ($fungibles as $k => $v) {
        if (is_array($v)) {
            $aid = (int) ($v['articulo_id'] ?? 0);
            $c = tec_num($v['cantidad'] ?? 0);
        } else {
            $aid = (int) $k;
            $c = tec_num($v);
        }
        if ($aid > 0 && $c > 0) {
            $fung[$aid] = ($fung[$aid] ?? 0) + $c;
        }
    }
    $equipos = array_values(array_filter(array_map(static fn($x) => is_string($x) ? trim($x) : $x, $equipos), static fn($x) => $x !== '' && $x !== 0 && $x !== null));
    if ($equipos === [] && $fung === []) {
        throw new InvalidArgumentException('Añade al menos un equipo o material al traspaso.');
    }
    $pendiente = tec_ajuste($pdo, 'traspaso_requiere_aceptacion', '1') === '1';
    $estadoMov = $pendiente ? 'pendiente' : 'confirmado';
    $ids = tec_alm_tx($pdo, static function () use ($pdo, $equipos, $fung, $tecnicoOrigen, $tecnicoDestino, $ao, $ad, $notas, $pendiente, $estadoMov) {
        $ids = [];
        $ahora = tec_now();
        foreach ($equipos as $ref) {
            $e = (is_int($ref) || ctype_digit((string) $ref)) ? tec_equipo($pdo, (int) $ref) : null;
            if (!$e && !is_int($ref)) {
                $e = tec_equipo_por_serie($pdo, (string) $ref);
            }
            if (!$e) {
                throw new InvalidArgumentException('Equipo no encontrado: ' . $ref . '.');
            }
            if ((string) $e['estado'] !== 'en_furgoneta' || (int) $e['tecnico_id'] !== $tecnicoOrigen) {
                $lbl = tec_equipo_estados()[(string) $e['estado']]['label'] ?? (string) $e['estado'];
                throw new RuntimeException('El equipo ' . $e['numero_serie'] . ' no está en la furgoneta del técnico de origen (' . mb_strtolower($lbl) . ').');
            }
            if ($pendiente) {
                $pdo->prepare("UPDATE tec_equipos SET estado = 'transito', updated_at = :u WHERE id = :id")->execute([':u' => $ahora, ':id' => (int) $e['id']]);
            } else {
                $pdo->prepare("UPDATE tec_equipos SET estado = 'en_furgoneta', almacen_id = :a, tecnico_id = :t, updated_at = :u WHERE id = :id")
                    ->execute([':a' => (int) $ad['id'], ':t' => $tecnicoDestino, ':u' => $ahora, ':id' => (int) $e['id']]);
            }
            $ids[] = tec_alm_mov_insert($pdo, ['tipo' => 'traspaso_tecnico', 'articulo_id' => (int) $e['articulo_id'], 'equipo_id' => (int) $e['id'], 'cantidad' => 1,
                'almacen_origen_id' => (int) $ao['id'], 'almacen_destino_id' => (int) $ad['id'], 'tecnico_origen_id' => $tecnicoOrigen,
                'tecnico_destino_id' => $tecnicoDestino, 'estado' => $estadoMov, 'notas' => $notas, 'created_at' => $ahora]);
        }
        foreach ($fung as $aid => $cant) {
            $ids[] = tec_stock_mover($pdo, (int) $aid, (float) $cant, (int) $ao['id'], (int) $ad['id'], 'traspaso_tecnico',
                ['tecnico_origen_id' => $tecnicoOrigen, 'tecnico_destino_id' => $tecnicoDestino, 'estado' => $estadoMov, 'notas' => $notas]);
        }
        // Mismo instante para todo el grupo (la clave de grupo lo usa).
        $in = implode(',', array_map('intval', $ids));
        $pdo->prepare("UPDATE tec_movimientos SET created_at = :c WHERE id IN ($in)")->execute([':c' => $ahora]);
        return $ids;
    });
    $n = count($ids);
    $nomO = tec_tecnico_nombre($to);
    if ($pendiente) {
        tec_alm_notificar($pdo, $tecnicoDestino, $nomO . ' te quiere pasar ' . $n . ' ' . ($n === 1 ? 'artículo' : 'artículos') . '. Acéptalo en Mi jornada.', 'warning');
    } else {
        tec_alm_notificar($pdo, $tecnicoDestino, $nomO . ' te ha pasado ' . $n . ' ' . ($n === 1 ? 'artículo' : 'artículos') . ' a tu furgoneta.');
    }
    tec_log($pdo, 'traspaso', $ids[0] ?? null, $pendiente ? 'crear_pendiente' : 'crear_confirmado', $nomO . ' → ' . tec_tecnico_nombre($td) . ' (' . $n . ')', $tecnicoOrigen);
    return ['grupo' => tec_traspaso_grupo_clave(['tecnico_origen_id' => $tecnicoOrigen, 'tecnico_destino_id' => $tecnicoDestino, 'created_at' => tec_alm_mov_created($pdo, $ids[0] ?? 0)]),
        'movimientos' => $ids, 'pendiente' => $pendiente];
}

function tec_alm_mov_created(PDO $pdo, int $movId): string
{
    $st = $pdo->prepare('SELECT created_at FROM tec_movimientos WHERE id = :id');
    $st->execute([':id' => $movId]);
    return (string) ($st->fetchColumn() ?: '');
}

/**
 * Acepta o rechaza un traspaso pendiente. $ref: lista de ids de movimiento o clave de grupo.
 * $tecnicoQueResuelve: null = oficina (puede todo); si es el destinatario puede aceptar/rechazar;
 * si es el emisor solo puede anular (rechazar).
 */
function tec_traspaso_resolver(PDO $pdo, array|string|int $ref, bool $aceptar, ?int $tecnicoQueResuelve = null, string $motivo = ''): array
{
    $movs = [];
    if (is_string($ref) && preg_match('/^g(\d+)-(\d+)-(\d{14})$/', $ref, $m)) {
        $c = substr($m[3], 0, 4) . '-' . substr($m[3], 4, 2) . '-' . substr($m[3], 6, 2) . ' ' . substr($m[3], 8, 2) . ':' . substr($m[3], 10, 2) . ':' . substr($m[3], 12, 2);
        $st = $pdo->prepare("SELECT * FROM tec_movimientos WHERE tipo = 'traspaso_tecnico' AND estado = 'pendiente' AND tecnico_origen_id = :o AND tecnico_destino_id = :d AND created_at = :c");
        $st->execute([':o' => (int) $m[1], ':d' => (int) $m[2], ':c' => $c]);
        $movs = $st->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $ids = array_values(array_filter(array_map('intval', is_array($ref) ? $ref : [$ref]), static fn($x) => $x > 0));
        if ($ids !== []) {
            $st = $pdo->prepare("SELECT * FROM tec_movimientos WHERE tipo = 'traspaso_tecnico' AND id IN (" . implode(',', $ids) . ')');
            $st->execute();
            $movs = $st->fetchAll(PDO::FETCH_ASSOC);
        }
    }
    if ($movs === []) {
        throw new InvalidArgumentException('No se encontró el traspaso o ya estaba resuelto.');
    }
    foreach ($movs as $mv) {
        if ((string) $mv['estado'] !== 'pendiente') {
            throw new RuntimeException('Este traspaso ya estaba resuelto (' . $mv['estado'] . ').');
        }
        if ($tecnicoQueResuelve !== null) {
            $esDest = (int) $mv['tecnico_destino_id'] === $tecnicoQueResuelve;
            $esOrig = (int) $mv['tecnico_origen_id'] === $tecnicoQueResuelve;
            if (!$esDest && !($esOrig && !$aceptar)) {
                throw new RuntimeException('Solo el técnico que recibe puede aceptar este traspaso.');
            }
        }
    }
    $motivo = trim($motivo);
    tec_alm_tx($pdo, static function () use ($pdo, $movs, $aceptar, $motivo) {
        $ahora = tec_now();
        foreach ($movs as $mv) {
            $mid = (int) $mv['id'];
            $ao = (int) $mv['almacen_origen_id'];
            $ad = (int) $mv['almacen_destino_id'];
            if (!empty($mv['equipo_id'])) {
                $e = tec_equipo($pdo, (int) $mv['equipo_id']);
                if ($e && (string) $e['estado'] === 'transito') {
                    if ($aceptar) {
                        $pdo->prepare("UPDATE tec_equipos SET estado = 'en_furgoneta', almacen_id = :a, tecnico_id = :t, updated_at = :u WHERE id = :id")
                            ->execute([':a' => $ad ?: null, ':t' => (int) $mv['tecnico_destino_id'] ?: null, ':u' => $ahora, ':id' => (int) $e['id']]);
                    } else {
                        $pdo->prepare("UPDATE tec_equipos SET estado = 'en_furgoneta', almacen_id = :a, tecnico_id = :t, updated_at = :u WHERE id = :id")
                            ->execute([':a' => $ao ?: null, ':t' => (int) $mv['tecnico_origen_id'] ?: null, ':u' => $ahora, ':id' => (int) $e['id']]);
                    }
                }
            } else {
                $dest = $aceptar ? $ad : $ao;
                if ($dest > 0) {
                    tec_alm_stock_delta($pdo, $dest, (int) $mv['articulo_id'], (float) $mv['cantidad']);
                }
            }
            $notas = (string) ($mv['notas'] ?? '');
            if ($motivo !== '') {
                $notas = trim($notas . ($notas !== '' ? ' · ' : '') . ($aceptar ? 'Aceptado: ' : 'Rechazado: ') . $motivo);
            }
            $pdo->prepare('UPDATE tec_movimientos SET estado = :e, confirmado_at = :c, notas = :n WHERE id = :id')
                ->execute([':e' => $aceptar ? 'confirmado' : 'rechazado', ':c' => $ahora, ':n' => $notas !== '' ? mb_substr($notas, 0, 255) : null, ':id' => $mid]);
        }
    });
    $first = $movs[0];
    $td = tec_tecnico($pdo, (int) $first['tecnico_destino_id']);
    $n = count($movs);
    tec_alm_notificar($pdo, (int) $first['tecnico_origen_id'],
        ($td ? tec_tecnico_nombre($td) : 'El compañero') . ($aceptar ? ' ha aceptado' : ' ha rechazado') . ' tu traspaso de ' . $n . ' ' . ($n === 1 ? 'artículo' : 'artículos') . ($aceptar ? '.' : ': vuelve a tu furgoneta.'),
        $aceptar ? 'info' : 'warning');
    tec_log($pdo, 'traspaso', (int) $first['id'], $aceptar ? 'aceptar' : 'rechazar', $n . ' movimientos' . ($motivo !== '' ? ' · ' . $motivo : ''), (int) $first['tecnico_destino_id']);
    return ['resueltos' => $n, 'aceptado' => $aceptar];
}

/**
 * Traspasos agrupados (una entrada por grupo) con sus líneas.
 * $estado: pendiente|confirmado|rechazado|'' (todos). $tecnicoId filtra por origen o destino.
 */
function tec_traspasos(PDO $pdo, string $estado = 'pendiente', ?int $tecnicoId = null, int $limite = 200): array
{
    $sql = "SELECT m.*, a.nombre AS articulo_nombre, a.codigo AS articulo_codigo, a.unidad, e.numero_serie
        FROM tec_movimientos m JOIN tec_articulos a ON a.id = m.articulo_id LEFT JOIN tec_equipos e ON e.id = m.equipo_id
        WHERE m.tipo = 'traspaso_tecnico'";
    $p = [];
    if ($estado !== '') {
        $sql .= ' AND m.estado = :e';
        $p[':e'] = $estado;
    }
    if ($tecnicoId) {
        $sql .= ' AND (m.tecnico_origen_id = :t1 OR m.tecnico_destino_id = :t2)';
        $p[':t1'] = $tecnicoId;
        $p[':t2'] = $tecnicoId;
    }
    $sql .= ' ORDER BY m.created_at DESC, m.id DESC';
    $st = $pdo->prepare($sql);
    $st->execute($p);
    $grupos = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $k = tec_traspaso_grupo_clave($r);
        if (!isset($grupos[$k])) {
            if (count($grupos) >= $limite) {
                break;
            }
            $grupos[$k] = ['grupo' => $k, 'estado' => (string) $r['estado'], 'tecnico_origen_id' => (int) $r['tecnico_origen_id'],
                'tecnico_destino_id' => (int) $r['tecnico_destino_id'], 'created_at' => (string) $r['created_at'],
                'confirmado_at' => (string) ($r['confirmado_at'] ?? ''), 'notas' => (string) ($r['notas'] ?? ''), 'lineas' => [], 'ids' => []];
        }
        $grupos[$k]['lineas'][] = $r;
        $grupos[$k]['ids'][] = (int) $r['id'];
    }
    return array_values($grupos);
}

/* ───────────────────────── Localización e historial ───────────────────────── */

/**
 * Descripción humana de dónde está un equipo ahora mismo.
 * $tecnicos / $almacenes: catálogos indexados por id (tec_tecnicos(), tec_almacenes()).
 * $traspaso: movimiento pendiente del equipo (si está en tránsito).
 */
function tec_equipo_ubicacion(array $e, array $tecnicos, array $almacenes, ?array $traspaso = null): array
{
    $tn = static function (?int $id) use ($tecnicos): string {
        return $id && isset($tecnicos[$id]) ? tec_tecnico_nombre($tecnicos[$id]) : ($id ? 'técnico #' . $id : '—');
    };
    $an = static function (?int $id) use ($almacenes): string {
        return $id && isset($almacenes[$id]) ? tec_almacen_nombre($almacenes[$id]) : 'almacén';
    };
    $alm = $e['almacen_id'] !== null ? (int) $e['almacen_id'] : null;
    $tec = $e['tecnico_id'] !== null ? (int) $e['tecnico_id'] : null;
    $esFurgo = $alm && isset($almacenes[$alm]) && (string) $almacenes[$alm]['tipo'] === 'furgoneta';
    switch ((string) $e['estado']) {
        case 'instalado':
            $partes = ['Instalado en cliente'];
            if (!empty($e['codigo_orden'])) {
                $partes[] = 'orden ' . $e['codigo_orden'];
            }
            if (!empty($e['instalado_at'])) {
                $partes[] = substr(tec_fecha_humana((string) $e['instalado_at']), 0, 10);
            }
            return ['icono' => 'pin', 'tono' => 'success', 'texto' => implode(' · ', $partes),
                'detalle' => trim((string) ($e['cliente_ref'] ?? '') . ($tec ? ' · instalado por ' . $tn($tec) : ''), ' ·')];
        case 'en_furgoneta':
            return ['icono' => 'truck', 'tono' => 'info', 'texto' => 'En la furgoneta de ' . $tn($tec ?: ($alm ? (int) ($almacenes[$alm]['tecnico_id'] ?? 0) : null)),
                'detalle' => $alm ? $an($alm) . (!empty($almacenes[$alm]['matricula']) ? ' · ' . $almacenes[$alm]['matricula'] : '') : ''];
        case 'transito':
            $o = $traspaso ? (int) $traspaso['tecnico_origen_id'] : $tec;
            $d = $traspaso ? (int) $traspaso['tecnico_destino_id'] : null;
            return ['icono' => 'swap', 'tono' => 'warning', 'texto' => 'En traspaso de ' . $tn($o) . ' → ' . ($d ? $tn($d) : '¿?'),
                'detalle' => 'Pendiente de aceptar' . ($traspaso ? ' desde ' . tec_fecha_humana((string) $traspaso['created_at']) : '')];
        case 'averiado':
            return ['icono' => 'alert', 'tono' => 'danger', 'texto' => $esFurgo ? 'Averiado en la furgoneta de ' . $tn($tec) : 'Averiado en ' . mb_strtolower($an($alm)),
                'detalle' => $esFurgo ? 'Pendiente de devolver al almacén' : 'Pendiente de devolver a la operadora'];
        case 'devuelto_operadora':
            return ['icono' => 'upload', 'tono' => 'special', 'texto' => 'Devuelto a operadora', 'detalle' => 'Fuera del inventario'];
        case 'baja':
            return ['icono' => 'x', 'tono' => 'neutral', 'texto' => 'Dado de baja', 'detalle' => 'Fuera del inventario'];
        case 'en_almacen':
        default:
            return ['icono' => 'box', 'tono' => 'neutral', 'texto' => 'En ' . mb_strtolower(mb_substr($an($alm), 0, 1)) . mb_substr($an($alm), 1), 'detalle' => 'Disponible'];
    }
}

/** Historial de movimientos de un equipo (más reciente primero). */
function tec_equipo_historial(PDO $pdo, int $equipoId): array
{
    $st = $pdo->prepare('SELECT m.*, u.name AS usuario_nombre FROM tec_movimientos m LEFT JOIN users u ON u.id = m.usuario_id WHERE m.equipo_id = :e ORDER BY m.created_at DESC, m.id DESC');
    try {
        $st->execute([':e' => $equipoId]);
    } catch (Throwable $e) {
        $st = $pdo->prepare('SELECT m.* FROM tec_movimientos m WHERE m.equipo_id = :e ORDER BY m.created_at DESC, m.id DESC');
        $st->execute([':e' => $equipoId]);
    }
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Frase corta de un movimiento: "Almacén principal → Furgoneta 1 · Jordi Puig". */
function tec_movimiento_describir(array $m, array $tecnicos, array $almacenes): string
{
    $tn = static fn($id) => $id && isset($tecnicos[(int) $id]) ? tec_tecnico_nombre($tecnicos[(int) $id]) : '';
    $an = static fn($id) => $id && isset($almacenes[(int) $id]) ? tec_almacen_nombre($almacenes[(int) $id]) : '';
    $o = $an($m['almacen_origen_id'] ?? null) ?: $tn($m['tecnico_origen_id'] ?? null);
    $d = $an($m['almacen_destino_id'] ?? null) ?: $tn($m['tecnico_destino_id'] ?? null);
    switch ((string) $m['tipo']) {
        case 'traspaso_tecnico':
            $txt = $tn($m['tecnico_origen_id']) . ' → ' . $tn($m['tecnico_destino_id']);
            break;
        case 'instalacion':
            $txt = ($o ?: $tn($m['tecnico_origen_id'])) . ' → cliente' . (!empty($m['codigo_orden']) ? ' (orden ' . $m['codigo_orden'] . ')' : '');
            break;
        case 'retirada':
            $txt = 'cliente' . (!empty($m['codigo_orden']) ? ' (orden ' . $m['codigo_orden'] . ')' : '') . ' → ' . ($d ?: '—');
            break;
        case 'devolucion_operadora':
            $txt = ($o ?: '—') . ' → operadora';
            break;
        case 'consumo':
            $txt = ($o ?: '—') . ' → consumo' . (!empty($m['codigo_orden']) ? ' en orden ' . $m['codigo_orden'] : '');
            break;
        case 'entrada':
            $txt = 'Alta → ' . ($d !== '' ? $d : '—');
            break;
        case 'baja':
            $txt = ($o !== '' ? $o : '—') . ' → baja';
            break;
        default:
            $txt = ($o !== '' ? $o : 'fuera') . ' → ' . ($d !== '' ? $d : 'fuera');
    }
    return $txt;
}

/** Ficha completa para el buscador de trazabilidad. null si no existe. */
function tec_equipo_localizar(PDO $pdo, string $serie): ?array
{
    $e = tec_equipo_por_serie($pdo, $serie);
    if (!$e) {
        return null;
    }
    $traspaso = null;
    if ((string) $e['estado'] === 'transito') {
        $st = $pdo->prepare("SELECT * FROM tec_movimientos WHERE equipo_id = :e AND tipo = 'traspaso_tecnico' AND estado = 'pendiente' ORDER BY id DESC LIMIT 1");
        $st->execute([':e' => (int) $e['id']]);
        $traspaso = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    $tecnicos = tec_tecnicos($pdo, false);
    $almacenes = tec_almacenes($pdo, false);
    return [
        'equipo' => $e,
        'articulo' => tec_articulo($pdo, (int) $e['articulo_id']),
        'ubicacion' => tec_equipo_ubicacion($e, $tecnicos, $almacenes, $traspaso),
        'historial' => tec_equipo_historial($pdo, (int) $e['id']),
        'traspaso' => $traspaso,
        'acciones' => tec_equipo_acciones_posibles($e),
    ];
}

/* ───────────────────────── Herramientas y EPI ───────────────────────── */

function tec_asignacion_estados(): array
{
    return [
        'entregado' => ['label' => 'Entregado', 'tone' => 'success'],
        'devuelto' => ['label' => 'Devuelto', 'tone' => 'neutral'],
        'perdido' => ['label' => 'Perdido', 'tone' => 'danger'],
        'sustituido' => ['label' => 'Sustituido', 'tone' => 'info'],
    ];
}

/** EPI/herramientas entregados caducados o que caducan en $dias días. */
function tec_asignaciones_alertas(PDO $pdo, int $dias = 30): array
{
    $hoy = tec_today();
    $lim = (new DateTimeImmutable($hoy, tec_tz()))->modify('+' . max(0, $dias) . ' days')->format('Y-m-d');
    $st = $pdo->prepare("SELECT s.*, a.nombre AS articulo_nombre, a.categoria, t.nombre AS tec_nombre, t.apellidos AS tec_apellidos
        FROM tec_asignaciones s JOIN tec_articulos a ON a.id = s.articulo_id LEFT JOIN tec_tecnicos t ON t.id = s.tecnico_id
        WHERE s.estado = 'entregado' AND s.fecha_caducidad IS NOT NULL AND s.fecha_caducidad <= :lim ORDER BY s.fecha_caducidad");
    $st->execute([':lim' => $lim]);
    $out = ['caducados' => [], 'proximos' => []];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['tecnico_nombre'] = trim((string) $r['tec_nombre'] . ' ' . (string) $r['tec_apellidos']);
        $out[(string) $r['fecha_caducidad'] < $hoy ? 'caducados' : 'proximos'][] = $r;
    }
    return $out;
}

/* ───────────────────────── Listados (vistas y exportes) ───────────────────────── */

/**
 * Movimientos filtrados. $f: desde, hasta (Y-m-d o d/m/Y), tipo, estado, articulo_id, almacen_id (origen o destino),
 * tecnico_id (origen o destino), q (nº serie / código orden / notas). Más reciente primero.
 */
function tec_movimientos_buscar(PDO $pdo, array $f, int $limite = 300): array
{
    $sql = 'SELECT m.*, a.codigo AS articulo_codigo, a.nombre AS articulo_nombre, a.unidad, e.numero_serie
        FROM tec_movimientos m JOIN tec_articulos a ON a.id = m.articulo_id LEFT JOIN tec_equipos e ON e.id = m.equipo_id WHERE 1=1';
    $p = [];
    $desde = tec_date((string) ($f['desde'] ?? ''));
    $hasta = tec_date((string) ($f['hasta'] ?? ''));
    if ($desde !== '') {
        $sql .= ' AND m.created_at >= :desde';
        $p[':desde'] = $desde . ' 00:00:00';
    }
    if ($hasta !== '') {
        $sql .= ' AND m.created_at <= :hasta';
        $p[':hasta'] = $hasta . ' 23:59:59';
    }
    if (!empty($f['tipo']) && isset(tec_movimiento_tipos()[(string) $f['tipo']])) {
        $sql .= ' AND m.tipo = :tipo';
        $p[':tipo'] = (string) $f['tipo'];
    }
    if (!empty($f['estado']) && in_array((string) $f['estado'], ['pendiente', 'confirmado', 'rechazado'], true)) {
        $sql .= ' AND m.estado = :est';
        $p[':est'] = (string) $f['estado'];
    }
    if ((int) ($f['articulo_id'] ?? 0) > 0) {
        $sql .= ' AND m.articulo_id = :art';
        $p[':art'] = (int) $f['articulo_id'];
    }
    if ((int) ($f['almacen_id'] ?? 0) > 0) {
        $sql .= ' AND (m.almacen_origen_id = :al1 OR m.almacen_destino_id = :al2)';
        $p[':al1'] = (int) $f['almacen_id'];
        $p[':al2'] = (int) $f['almacen_id'];
    }
    if ((int) ($f['tecnico_id'] ?? 0) > 0) {
        $sql .= ' AND (m.tecnico_origen_id = :t1 OR m.tecnico_destino_id = :t2)';
        $p[':t1'] = (int) $f['tecnico_id'];
        $p[':t2'] = (int) $f['tecnico_id'];
    }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $sql .= ' AND (UPPER(e.numero_serie) LIKE :q1 OR UPPER(m.codigo_orden) LIKE :q2 OR UPPER(m.notas) LIKE :q3 OR UPPER(a.nombre) LIKE :q4)';
        $like = '%' . mb_strtoupper($q) . '%';
        $p[':q1'] = $like;
        $p[':q2'] = $like;
        $p[':q3'] = $like;
        $p[':q4'] = $like;
    }
    $sql .= ' ORDER BY m.created_at DESC, m.id DESC LIMIT ' . max(1, min(20000, $limite));
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Equipos filtrados. $f: estado, articulo_id, tecnico_id, almacen_id, q (serie/MAC/orden/cliente). */
function tec_equipos_buscar(PDO $pdo, array $f, int $limite = 500): array
{
    $sql = 'SELECT e.*, a.codigo AS articulo_codigo, a.nombre AS articulo_nombre, a.propiedad
        FROM tec_equipos e JOIN tec_articulos a ON a.id = e.articulo_id WHERE 1=1';
    $p = [];
    if (!empty($f['estado']) && isset(tec_equipo_estados()[(string) $f['estado']])) {
        $sql .= ' AND e.estado = :est';
        $p[':est'] = (string) $f['estado'];
    }
    if ((int) ($f['articulo_id'] ?? 0) > 0) {
        $sql .= ' AND e.articulo_id = :art';
        $p[':art'] = (int) $f['articulo_id'];
    }
    if ((int) ($f['tecnico_id'] ?? 0) > 0) {
        $sql .= ' AND e.tecnico_id = :tec';
        $p[':tec'] = (int) $f['tecnico_id'];
    }
    if ((int) ($f['almacen_id'] ?? 0) > 0) {
        $sql .= ' AND e.almacen_id = :alm';
        $p[':alm'] = (int) $f['almacen_id'];
    }
    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $sql .= ' AND (UPPER(e.numero_serie) LIKE :q1 OR UPPER(e.mac) LIKE :q2 OR UPPER(e.codigo_orden) LIKE :q3 OR UPPER(e.cliente_ref) LIKE :q4)';
        $like = '%' . mb_strtoupper($q) . '%';
        $p[':q1'] = $like;
        $p[':q2'] = $like;
        $p[':q3'] = $like;
        $p[':q4'] = $like;
    }
    $sql .= ' ORDER BY e.updated_at DESC, e.id DESC LIMIT ' . max(1, min(50000, $limite));
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Contadores de equipos por estado. */
function tec_equipos_kpis(PDO $pdo): array
{
    $out = array_fill_keys(array_keys(tec_equipo_estados()), 0);
    foreach ($pdo->query('SELECT estado, COUNT(*) AS n FROM tec_equipos GROUP BY estado')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(string) $r['estado']] = (int) $r['n'];
    }
    return $out;
}
