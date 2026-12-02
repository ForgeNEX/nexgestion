<?php
/**
 * Dominio de Técnicos y Horarios (Fase 2): KPIs por técnico, furgoneta/almacén,
 * material, credenciales de portales, enlace con RRHH (hue_trabajadores),
 * cuadrante de turnos y cruce con el fichador del core (solo lectura).
 *
 * Reglas: placeholders únicos por aparición, fechas calculadas en PHP, SQL portable.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/tec_fichador.php';

if (defined('TEC_TECNICOS_LOADED')) {
    return;
}
define('TEC_TECNICOS_LOADED', 1);

/* ───────────────────────── Utilidades ───────────────────────── */

/** Iniciales para el avatar ("Jordi Puig" → "JP"). */
function tec_tec_iniciales(array $t): string
{
    $n = trim((string) ($t['nombre'] ?? ''));
    $a = trim((string) ($t['apellidos'] ?? ''));
    $i = mb_strtoupper(mb_substr($n, 0, 1) . mb_substr($a, 0, 1));
    return $i !== '' ? $i : '?';
}

/** Color hex seguro (#rgb / #rrggbb) o uno por defecto. */
function tec_tec_color(?string $c, string $def = '#64748b'): string
{
    $c = trim((string) $c);
    return preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c) ? $c : $def;
}

/** Lunes de la semana de una fecha Y-m-d. */
function tec_tec_lunes(string $ymd): string
{
    $d = new DateTimeImmutable(tec_date($ymd) ?: tec_today(), tec_tz());
    return $d->modify('-' . ((int) $d->format('N') - 1) . ' days')->format('Y-m-d');
}

/** Lista de fechas Y-m-d entre dos fechas (incluidas). Máximo $max días. */
function tec_tec_dias(string $desde, string $hasta, int $max = 400): array
{
    $out = [];
    $d = new DateTimeImmutable($desde, tec_tz());
    $h = new DateTimeImmutable($hasta, tec_tz());
    while ($d <= $h && count($out) < $max) {
        $out[] = $d->format('Y-m-d');
        $d = $d->modify('+1 day');
    }
    return $out;
}

function tec_tec_horas_txt(int $min): string
{
    if ($min <= 0) {
        return '0 h';
    }
    return tec_fmt_num($min / 60, 1) . ' h';
}

/** Tipos de ausencia del fichador → etiqueta. */
function tec_tec_ausencia_label(string $tipo): string
{
    $m = ['vacation' => 'Vacaciones', 'vacaciones' => 'Vacaciones', 'sick' => 'Baja médica', 'sick_leave' => 'Baja médica', 'baja' => 'Baja',
        'personal' => 'Asuntos propios', 'holiday' => 'Festivo', 'leave' => 'Permiso', 'permiso' => 'Permiso', 'training' => 'Formación'];
    return $m[strtolower($tipo)] ?? ($tipo !== '' ? ucfirst(str_replace('_', ' ', $tipo)) : 'Ausencia');
}

/* ───────────────────────── Catálogos auxiliares ───────────────────────── */

/** Trabajadores de RRHH (hue_trabajadores) id => nombre. [] si la tabla no existe. */
function tec_trabajadores(PDO $pdo): array
{
    $out = [];
    try {
        foreach ($pdo->query('SELECT id, nombre FROM hue_trabajadores ORDER BY nombre')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = (string) $r['nombre'];
        }
    } catch (Throwable $e) {
    }
    return $out;
}

/** Crea una ficha mínima en hue_trabajadores y devuelve su id. */
function tec_trabajador_crear(PDO $pdo, array $t): int
{
    $nombre = trim(tec_tecnico_nombre($t));
    if ($nombre === '') {
        throw new InvalidArgumentException('El técnico necesita nombre para crear su ficha de trabajador.');
    }
    // Categoría del fork (hue_categorias.nombre) deducida del gremio principal.
    $gremios = array_filter(explode(',', (string) ($t['gremios'] ?? '')));
    $cat = 'oficial_1a';
    foreach (['electricidad' => 'electricista', 'fontaneria' => 'fontanero', 'pintura' => 'pintor', 'albanileria' => 'oficial_1a'] as $g => $c) {
        if (in_array($g, $gremios, true)) {
            $cat = $c;
            break;
        }
    }
    $pdo->prepare('INSERT INTO hue_trabajadores (nombre, categoria, coste_hora, telefono, email, estado, fecha_alta, es_jefe_obra, user_id, created_at)
        VALUES (:n, :cat, :ch, :tel, :em, :est, :fa, 0, :u, :c)')
        ->execute([
            ':n' => mb_substr($nombre, 0, 190), ':cat' => $cat, ':ch' => round(((int) ($t['coste_hora_cents'] ?? 0)) / 100, 2),
            ':tel' => ($t['telefono'] ?? '') !== '' ? (string) $t['telefono'] : null,
            ':em' => ($t['email'] ?? '') !== '' ? (string) $t['email'] : null,
            ':est' => 'activo', ':fa' => ($t['fecha_alta'] ?? '') !== '' ? (string) $t['fecha_alta'] : tec_today(),
            ':u' => !empty($t['user_id']) ? (int) $t['user_id'] : null, ':c' => tec_now(),
        ]);
    return (int) $pdo->lastInsertId();
}

/** Vehículos id => fila (activos o el indicado). */
function tec_tec_vehiculos(PDO $pdo): array
{
    $out = [];
    try {
        foreach ($pdo->query('SELECT * FROM tec_vehiculos ORDER BY matricula')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = $r;
        }
    } catch (Throwable $e) {
    }
    return $out;
}

/** Vehículo del técnico: el de su ficha o el que lo tenga asignado. */
function tec_tec_vehiculo(PDO $pdo, array $t): ?array
{
    $vid = (int) ($t['vehiculo_id'] ?? 0);
    if ($vid > 0) {
        $st = $pdo->prepare('SELECT * FROM tec_vehiculos WHERE id = :id');
        $st->execute([':id' => $vid]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if ($r) {
            return $r;
        }
    }
    $st = $pdo->prepare('SELECT * FROM tec_vehiculos WHERE tecnico_id = :t ORDER BY id LIMIT 1');
    $st->execute([':t' => (int) $t['id']]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Almacén-furgoneta del técnico (por técnico o por su vehículo). */
function tec_tec_almacen(PDO $pdo, array $t): ?array
{
    $st = $pdo->prepare("SELECT * FROM tec_almacenes WHERE tipo <> 'principal' AND (tecnico_id = :t OR (vehiculo_id IS NOT NULL AND vehiculo_id = :v)) ORDER BY (tecnico_id = :t2) DESC, id LIMIT 1");
    $st->execute([':t' => (int) $t['id'], ':v' => (int) ($t['vehiculo_id'] ?? 0), ':t2' => (int) $t['id']]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Asigna la furgoneta habitual del técnico (o la libera con $vehiculoId = null):
 * mantiene coherentes tec_tecnicos.vehiculo_id, tec_vehiculos.tecnico_id y el
 * almacén-furgoneta. No toca el histórico de tec_vehiculo_asignaciones.
 */
function tec_tec_asignar_vehiculo(PDO $pdo, int $tecnicoId, ?int $vehiculoId): void
{
    $now = tec_now();
    // Liberar lo que tuviera antes.
    $pdo->prepare('UPDATE tec_vehiculos SET tecnico_id = NULL, updated_at = :u WHERE tecnico_id = :t' . ($vehiculoId ? ' AND id <> :v' : ''))
        ->execute($vehiculoId ? [':u' => $now, ':t' => $tecnicoId, ':v' => $vehiculoId] : [':u' => $now, ':t' => $tecnicoId]);
    $pdo->prepare("UPDATE tec_almacenes SET tecnico_id = NULL, updated_at = :u WHERE tipo <> 'principal' AND tecnico_id = :t" . ($vehiculoId ? ' AND (vehiculo_id IS NULL OR vehiculo_id <> :v)' : ''))
        ->execute($vehiculoId ? [':u' => $now, ':t' => $tecnicoId, ':v' => $vehiculoId] : [':u' => $now, ':t' => $tecnicoId]);
    if ($vehiculoId) {
        // Si el vehículo era de otro técnico, ese técnico se queda sin furgoneta habitual.
        $pdo->prepare('UPDATE tec_tecnicos SET vehiculo_id = NULL, updated_at = :u WHERE vehiculo_id = :v AND id <> :t')
            ->execute([':u' => $now, ':v' => $vehiculoId, ':t' => $tecnicoId]);
        $pdo->prepare('UPDATE tec_vehiculos SET tecnico_id = :t, updated_at = :u WHERE id = :v')
            ->execute([':t' => $tecnicoId, ':u' => $now, ':v' => $vehiculoId]);
        $pdo->prepare("UPDATE tec_almacenes SET tecnico_id = :t, updated_at = :u WHERE tipo <> 'principal' AND vehiculo_id = :v")
            ->execute([':t' => $tecnicoId, ':u' => $now, ':v' => $vehiculoId]);
    }
    $pdo->prepare('UPDATE tec_tecnicos SET vehiculo_id = :v, updated_at = :u WHERE id = :t')
        ->execute([':v' => $vehiculoId, ':u' => $now, ':t' => $tecnicoId]);
}

/* ───────────────────────── KPIs y producción ───────────────────────── */

/**
 * KPIs de un rango por técnico: órdenes, cerradas, puntos, importe y pago de producción
 * (sin rechazadas), coste (fijo mensual prorrateado + pago a destajo) y margen.
 * @return array<int, array{ordenes:int,cerradas:int,puntos:float,importe:int,pago:int,coste:int,margen:int,lineas:int}>
 */
function tec_tec_kpis(PDO $pdo, array $tecnicos, string $desde, string $hasta): array
{
    $out = [];
    foreach ($tecnicos as $id => $t) {
        $out[(int) $id] = ['ordenes' => 0, 'cerradas' => 0, 'puntos' => 0.0, 'importe' => 0, 'pago' => 0, 'coste' => 0, 'margen' => 0, 'lineas' => 0];
    }
    if ($out === []) {
        return $out;
    }
    $cerr = [];
    foreach (tec_estados_orden() as $k => $e) {
        if ($e['cerrada'] && $k !== 'cancelada') {
            $cerr[] = $k;
        }
    }
    $ph = [];
    $p = [':d1' => $desde, ':d2' => $hasta];
    foreach ($cerr as $i => $k) {
        $ph[] = ':e' . $i;
        $p[':e' . $i] = $k;
    }
    $st = $pdo->prepare('SELECT tecnico_id, COUNT(*) AS n, SUM(CASE WHEN estado IN (' . implode(',', $ph) . ') THEN 1 ELSE 0 END) AS c
        FROM tec_ordenes WHERE tecnico_id IS NOT NULL AND fecha BETWEEN :d1 AND :d2 GROUP BY tecnico_id');
    $st->execute($p);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $id = (int) $r['tecnico_id'];
        if (isset($out[$id])) {
            $out[$id]['ordenes'] = (int) $r['n'];
            $out[$id]['cerradas'] = (int) $r['c'];
        }
    }
    $st = $pdo->prepare("SELECT tecnico_id, COUNT(*) AS n, SUM(puntos) AS pts, SUM(importe_cents) AS imp, SUM(pago_tecnico_cents) AS pago
        FROM tec_produccion WHERE fecha BETWEEN :d1 AND :d2 AND estado <> :rech GROUP BY tecnico_id");
    $st->execute([':d1' => $desde, ':d2' => $hasta, ':rech' => 'rechazado']);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $id = (int) $r['tecnico_id'];
        if (isset($out[$id])) {
            $out[$id]['lineas'] = (int) $r['n'];
            $out[$id]['puntos'] = round((float) $r['pts'], 2);
            $out[$id]['importe'] = (int) $r['imp'];
            $out[$id]['pago'] = (int) $r['pago'];
        }
    }
    $fraccion = tec_tec_fraccion_meses($desde, $hasta);
    foreach ($tecnicos as $id => $t) {
        $id = (int) $id;
        $fijo = (int) round(((int) ($t['coste_mensual_cents'] ?? 0)) * $fraccion);
        $variable = in_array((string) ($t['modalidad_pago'] ?? 'fijo'), ['destajo', 'mixto'], true) ? $out[$id]['pago'] : 0;
        $out[$id]['coste'] = $fijo + $variable;
        $out[$id]['margen'] = $out[$id]['importe'] - $out[$id]['coste'];
    }
    return $out;
}

/** Fracción de meses que cubre un rango (un mes natural completo = 1). */
function tec_tec_fraccion_meses(string $desde, string $hasta): float
{
    $total = 0.0;
    foreach (tec_tec_dias($desde, $hasta, 800) as $d) {
        $total += 1 / (int) (new DateTimeImmutable($d, tec_tz()))->format('t');
    }
    return round($total, 4);
}

/** Puntos e importe por día de un técnico (para el mini-gráfico). */
function tec_tec_produccion_diaria(PDO $pdo, int $tecnicoId, string $desde, string $hasta): array
{
    $out = [];
    foreach (tec_tec_dias($desde, $hasta) as $d) {
        $out[$d] = ['puntos' => 0.0, 'importe' => 0];
    }
    $st = $pdo->prepare('SELECT fecha, SUM(puntos) AS pts, SUM(importe_cents) AS imp FROM tec_produccion WHERE tecnico_id = :t AND fecha BETWEEN :d1 AND :d2 AND estado <> :rech GROUP BY fecha');
    $st->execute([':t' => $tecnicoId, ':d1' => $desde, ':d2' => $hasta, ':rech' => 'rechazado']);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $d = substr((string) $r['fecha'], 0, 10);
        if (isset($out[$d])) {
            $out[$d] = ['puntos' => round((float) $r['pts'], 2), 'importe' => (int) $r['imp']];
        }
    }
    return $out;
}

/** Órdenes de un técnico en un rango con operadora y comercializadora. */
function tec_tec_ordenes(PDO $pdo, int $tecnicoId, string $desde, string $hasta, int $limite = 300): array
{
    $st = $pdo->prepare('SELECT o.*, op.nombre AS operadora_nombre, c.nombre AS com_nombre, c.color AS com_color, c.color_texto AS com_color_texto
        FROM tec_ordenes o LEFT JOIN tec_operadoras op ON op.id = o.operadora_id LEFT JOIN tec_comercializadoras c ON c.id = o.comercializadora_id
        WHERE o.tecnico_id = :t AND o.fecha BETWEEN :d1 AND :d2 ORDER BY o.fecha, o.franja_inicio, o.id LIMIT ' . max(1, $limite));
    $st->execute([':t' => $tecnicoId, ':d1' => $desde, ':d2' => $hasta]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Material del técnico: equipos serializados y stock de su furgoneta + asignaciones (herramientas/EPI). */
function tec_tec_material(PDO $pdo, array $t, ?array $almacen): array
{
    $aid = $almacen ? (int) $almacen['id'] : 0;
    $st = $pdo->prepare("SELECT e.*, a.codigo AS art_codigo, a.nombre AS art_nombre, a.propiedad FROM tec_equipos e LEFT JOIN tec_articulos a ON a.id = e.articulo_id
        WHERE (e.almacen_id = :a AND e.estado IN ('en_furgoneta','transito','averiado')) OR (e.tecnico_id = :t AND e.estado IN ('en_furgoneta','transito'))
        ORDER BY a.nombre, e.numero_serie");
    $st->execute([':a' => $aid, ':t' => (int) $t['id']]);
    $equipos = $st->fetchAll(PDO::FETCH_ASSOC);
    $stock = [];
    if ($aid > 0) {
        $st = $pdo->prepare('SELECT s.cantidad, a.codigo, a.nombre, a.categoria, a.unidad, a.stock_minimo FROM tec_stock s JOIN tec_articulos a ON a.id = s.articulo_id
            WHERE s.almacen_id = :a AND s.cantidad <> 0 ORDER BY a.categoria, a.nombre');
        $st->execute([':a' => $aid]);
        $stock = $st->fetchAll(PDO::FETCH_ASSOC);
    }
    $asig = [];
    try {
        $st = $pdo->prepare("SELECT s.*, a.nombre AS art_nombre, a.categoria FROM tec_asignaciones s LEFT JOIN tec_articulos a ON a.id = s.articulo_id
            WHERE s.tecnico_id = :t AND s.estado = :e ORDER BY s.fecha_entrega DESC");
        $st->execute([':t' => (int) $t['id'], ':e' => 'entregado']);
        $asig = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
    }
    return ['equipos' => $equipos, 'stock' => $stock, 'asignaciones' => $asig];
}

/** Credenciales del técnico indexadas por operadora_id (sin descifrar). */
function tec_tec_credenciales(PDO $pdo, int $tecnicoId): array
{
    $st = $pdo->prepare('SELECT * FROM tec_credenciales WHERE tecnico_id = :t');
    $st->execute([':t' => $tecnicoId]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(int) $r['operadora_id']] = $r;
    }
    return $out;
}

/** Actividad reciente del técnico (tec_log). */
function tec_tec_log(PDO $pdo, int $tecnicoId, int $limite = 60): array
{
    $st = $pdo->prepare('SELECT l.*, u.name AS usuario_nombre FROM tec_log l LEFT JOIN users u ON u.id = l.usuario_id
        WHERE l.tecnico_id = :t OR (l.entidad = :e AND l.entidad_id = :id) ORDER BY l.ts DESC, l.id DESC LIMIT ' . max(1, $limite));
    try {
        $st->execute([':t' => $tecnicoId, ':e' => 'tecnico', ':id' => $tecnicoId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $st = $pdo->prepare('SELECT l.*, NULL AS usuario_nombre FROM tec_log l WHERE l.tecnico_id = :t OR (l.entidad = :e AND l.entidad_id = :id) ORDER BY l.ts DESC, l.id DESC LIMIT ' . max(1, $limite));
        $st->execute([':t' => $tecnicoId, ':e' => 'tecnico', ':id' => $tecnicoId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

/* ───────────────────────── Turnos / cuadrante ───────────────────────── */

/** Tipos de turno en los que se espera trabajar (y fichar). */
function tec_turno_trabaja(string $tipo): bool
{
    return in_array($tipo, ['manana', 'tarde', 'partido', 'guardia_sab', 'guardia_dom'], true);
}

/** Minutos planificados de un turno (partido descuenta 1 h de comida si supera 6 h). */
function tec_turno_minutos(array $turno): int
{
    if (!tec_turno_trabaja((string) ($turno['tipo'] ?? ''))) {
        return 0;
    }
    $ini = tec_time((string) ($turno['hora_inicio'] ?? ''));
    $fin = tec_time((string) ($turno['hora_fin'] ?? ''));
    if ($ini === '' || $fin === '') {
        $def = tec_turno_tipos()[(string) $turno['tipo']] ?? null;
        $ini = $ini ?: (string) ($def['ini'] ?? '');
        $fin = $fin ?: (string) ($def['fin'] ?? '');
    }
    if ($ini === '' || $fin === '') {
        return 0;
    }
    [$h1, $m1] = array_map('intval', explode(':', $ini));
    [$h2, $m2] = array_map('intval', explode(':', $fin));
    $min = ($h2 * 60 + $m2) - ($h1 * 60 + $m1);
    if ($min <= 0) {
        $min += 1440; // turno que cruza medianoche
    }
    if ((string) $turno['tipo'] === 'partido' && $min > 360) {
        $min -= 60;
    }
    return $min;
}

/** Turnos del rango: [tecnico_id][Y-m-d] => fila. */
function tec_turnos_rango(PDO $pdo, string $desde, string $hasta, array $tecIds = []): array
{
    $sql = 'SELECT * FROM tec_turnos WHERE fecha BETWEEN :d1 AND :d2';
    $p = [':d1' => $desde, ':d2' => $hasta];
    $tecIds = array_values(array_filter(array_map('intval', $tecIds)));
    if ($tecIds !== []) {
        $ph = [];
        foreach ($tecIds as $i => $id) {
            $ph[] = ':t' . $i;
            $p[':t' . $i] = $id;
        }
        $sql .= ' AND tecnico_id IN (' . implode(',', $ph) . ')';
    }
    $st = $pdo->prepare($sql);
    $st->execute($p);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(int) $r['tecnico_id']][substr((string) $r['fecha'], 0, 10)] = $r;
    }
    return $out;
}

/**
 * Crea o actualiza el turno (tecnico, fecha). Horas vacías = las del tipo.
 * $sobrescribir=false no toca un turno ya existente. Devuelve 'nuevo'|'actualizado'|'omitido'.
 */
function tec_turno_upsert(PDO $pdo, int $tecnicoId, string $fecha, string $tipo, string $ini = '', string $fin = '', ?int $zonaId = null, string $notas = '', bool $sobrescribir = true): string
{
    $tipos = tec_turno_tipos();
    if (!isset($tipos[$tipo])) {
        throw new InvalidArgumentException('Tipo de turno no válido.');
    }
    $fecha = tec_date($fecha);
    if ($tecnicoId <= 0 || $fecha === '') {
        throw new InvalidArgumentException('Técnico y fecha son obligatorios.');
    }
    $ini = tec_time($ini);
    $fin = tec_time($fin);
    if (tec_turno_trabaja($tipo)) {
        $ini = $ini ?: $tipos[$tipo]['ini'];
        $fin = $fin ?: $tipos[$tipo]['fin'];
    } else {
        $ini = '';
        $fin = '';
    }
    $sel = $pdo->prepare('SELECT id FROM tec_turnos WHERE tecnico_id = :t AND fecha = :f');
    $sel->execute([':t' => $tecnicoId, ':f' => $fecha]);
    $id = $sel->fetchColumn();
    $notas = mb_substr(trim($notas), 0, 255);
    if ($id) {
        if (!$sobrescribir) {
            return 'omitido';
        }
        $pdo->prepare('UPDATE tec_turnos SET tipo = :ti, hora_inicio = :hi, hora_fin = :hf, zona_id = :z, notas = :n, updated_at = :u WHERE id = :id')
            ->execute([':ti' => $tipo, ':hi' => $ini ?: null, ':hf' => $fin ?: null, ':z' => $zonaId, ':n' => $notas !== '' ? $notas : null, ':u' => tec_now(), ':id' => (int) $id]);
        return 'actualizado';
    }
    $pdo->prepare('INSERT INTO tec_turnos (tecnico_id, fecha, tipo, hora_inicio, hora_fin, zona_id, notas, created_at, updated_at) VALUES (:t, :f, :ti, :hi, :hf, :z, :n, :c, :u)')
        ->execute([':t' => $tecnicoId, ':f' => $fecha, ':ti' => $tipo, ':hi' => $ini ?: null, ':hf' => $fin ?: null, ':z' => $zonaId, ':n' => $notas !== '' ? $notas : null, ':c' => tec_now(), ':u' => tec_now()]);
    return 'nuevo';
}

/**
 * Cuadrante completo de un rango: planificado + real del fichador + ausencias + discrepancias.
 * @return array{dias:list<string>, celdas:array<int,array<string,array>>, resumen:array<int,array>, guardias:array<string,list<int>>}
 */
function tec_cuadrante(PDO $pdo, array $tecnicos, string $desde, string $hasta): array
{
    $dias = tec_tec_dias($desde, $hasta, 62);
    $ids = array_map('intval', array_keys($tecnicos));
    $turnos = tec_turnos_rango($pdo, $desde, $hasta, $ids);
    $users = [];
    foreach ($tecnicos as $id => $t) {
        if ((int) ($t['user_id'] ?? 0) > 0) {
            $users[(int) $id] = (int) $t['user_id'];
        }
    }
    $hoy = tec_today();
    $ahoraHm = substr(tec_now(), 11, 5);
    $res = tec_fichador_resumen($pdo, array_values($users), $desde, $hasta);
    $vivo = ($hoy >= $desde && $hoy <= $hasta) ? tec_fichador_minutos_desde_entradas($pdo, array_values($users), $hoy, $hoy) : [];
    $estadoHoy = ($hoy >= $desde && $hoy <= $hasta) ? tec_fichador_estado_hoy($pdo, array_values($users)) : [];
    $aus = tec_fichador_ausencias($pdo, array_values($users), $desde, $hasta);
    $celdas = [];
    $resumen = [];
    $guardias = [];
    foreach ($tecnicos as $tid => $t) {
        $tid = (int) $tid;
        $uid = $users[$tid] ?? 0;
        $r = ['plan_min' => 0, 'real_min' => 0, 'extra_min' => 0, 'tarde_min' => 0, 'dias_plan' => 0, 'dias_fichados' => 0, 'guardias' => 0, 'discrepancias' => 0,
            'coste_plan' => 0, 'coste_real' => 0];
        foreach ($dias as $d) {
            $turno = $turnos[$tid][$d] ?? null;
            $tipo = $turno ? (string) $turno['tipo'] : '';
            $plan = $turno ? tec_turno_minutos($turno) : 0;
            $real = null;
            $extra = 0;
            $tarde = 0;
            if ($uid > 0) {
                if (isset($res[$uid][$d])) {
                    $real = $res[$uid][$d]['worked'];
                    $extra = $res[$uid][$d]['extra'];
                    $tarde = $res[$uid][$d]['late'];
                } elseif ($d === $hoy && isset($vivo[$uid][$d])) {
                    $real = (int) $vivo[$uid][$d];
                }
            }
            $ausencia = null;
            foreach ($aus[$uid] ?? [] as $a) {
                if ($d >= substr($a['desde'], 0, 10) && $d <= substr($a['hasta'], 0, 10)) {
                    $ausencia = $a;
                    break;
                }
            }
            $disc = null;
            $trabaja = tec_turno_trabaja($tipo);
            $hoyEstado = ($d === $hoy && $uid > 0) ? ($estadoHoy[$uid] ?? null) : null;
            $fichoHoy = $hoyEstado && $hoyEstado['estado'] !== 'sin_fichar';
            $pasado = $d < $hoy || ($d === $hoy && $turno && tec_time((string) $turno['hora_inicio']) !== '' && $ahoraHm > tec_time((string) $turno['hora_inicio']));
            if ($trabaja && $ausencia) {
                $disc = ['tone' => 'warning', 'label' => tec_tec_ausencia_label($ausencia['tipo']) . ' en el fichador (' . ($ausencia['estado'] === 'approved' ? 'aprobada' : $ausencia['estado']) . ') con turno planificado'];
            } elseif ($trabaja && $pasado && $uid <= 0) {
                $disc = null; // sin usuario vinculado no hay fichaje que comparar
            } elseif ($trabaja && $pasado && !$real && !$fichoHoy) {
                $disc = ['tone' => 'danger', 'label' => str_starts_with($tipo, 'guardia') ? 'Guardia sin fichaje' : 'Turno planificado sin fichar'];
            } elseif ($turno && !$trabaja && ($real ?? 0) > 0) {
                $disc = ['tone' => 'info', 'label' => 'Fichó sin turno de trabajo planificado'];
            }
            $celdas[$tid][$d] = ['turno' => $turno, 'plan' => $plan, 'real' => $real, 'extra' => $extra, 'tarde' => $tarde, 'ausencia' => $ausencia,
                'disc' => $disc, 'hoy' => $hoyEstado];
            $r['plan_min'] += $plan;
            $r['real_min'] += (int) $real;
            $r['extra_min'] += $extra;
            $r['tarde_min'] += $tarde;
            $r['dias_plan'] += $trabaja ? 1 : 0;
            $r['dias_fichados'] += ($real ?? 0) > 0 ? 1 : 0;
            $r['discrepancias'] += $disc && $disc['tone'] !== 'info' ? 1 : 0;
            if (str_starts_with($tipo, 'guardia')) {
                $r['guardias']++;
                $guardias[$d][] = $tid;
            }
        }
        $ch = (int) ($t['coste_hora_cents'] ?? 0);
        $r['coste_plan'] = (int) round($r['plan_min'] / 60 * $ch);
        $r['coste_real'] = (int) round($r['real_min'] / 60 * $ch);
        $resumen[$tid] = $r;
    }
    ksort($guardias);
    return ['dias' => $dias, 'celdas' => $celdas, 'resumen' => $resumen, 'guardias' => $guardias];
}

/** Rango de la vista de horarios según modo (semana|mes) y fecha ancla. */
function tec_horarios_rango(string $modo, string $fecha): array
{
    $fecha = tec_date($fecha) ?: tec_today();
    if ($modo === 'mes') {
        return tec_periodo_rango(substr($fecha, 0, 7));
    }
    $l = tec_tec_lunes($fecha);
    return [$l, (new DateTimeImmutable($l, tec_tz()))->modify('+6 days')->format('Y-m-d')];
}

/** Filtro común de técnicos para horarios/listados (línea, zona, ids). */
function tec_tec_filtrar(array $tecnicos, string $linea = '', int $zonaId = 0): array
{
    return array_filter($tecnicos, static function (array $t) use ($linea, $zonaId): bool {
        if ($linea !== '' && (string) $t['linea'] !== $linea && (string) $t['linea'] !== 'ambas') {
            return false;
        }
        if ($zonaId > 0 && (int) $t['zona_id'] !== $zonaId) {
            return false;
        }
        return true;
    });
}

/* ───────────────────────── Listado (vista + export) ───────────────────────── */

/** Filtros del listado desde un array de request. */
function tec_tec_filtros(array $src): array
{
    $estado = (string) ($src['estado'] ?? 'activos');
    return [
        'q' => mb_substr(trim((string) ($src['q'] ?? '')), 0, 80),
        'linea' => in_array((string) ($src['linea'] ?? ''), ['fibra', 'reformas'], true) ? (string) $src['linea'] : '',
        'zona_id' => max(0, (int) ($src['zona_id'] ?? 0)),
        'estado' => in_array($estado, ['activos', 'activo', 'vacaciones', 'baja', 'todos'], true) ? $estado : 'activos',
        'fichaje' => in_array((string) ($src['fichaje'] ?? ''), ['trabajando', 'pausa', 'fuera', 'sin_fichar', 'sin_usuario'], true) ? (string) $src['fichaje'] : '',
        'periodo' => tec_periodo((string) ($src['periodo'] ?? '')),
    ];
}

/**
 * Técnicos filtrados y enriquecidos: zona, vehículo, estado del fichador hoy y KPIs del periodo.
 * @return array{tecnicos:array<int,array>, kpis:array<int,array>, fichador:array<int,array>}
 */
function tec_tec_listado(PDO $pdo, array $f): array
{
    $todos = tec_tecnicos($pdo, false);
    $zonas = tec_zonas($pdo, false);
    $vehs = tec_tec_vehiculos($pdo);
    $q = mb_strtolower($f['q']);
    $lista = [];
    foreach ($todos as $id => $t) {
        if ($f['estado'] === 'activos' && (string) $t['estado'] === 'baja') {
            continue;
        }
        if (!in_array($f['estado'], ['activos', 'todos'], true) && (string) $t['estado'] !== $f['estado']) {
            continue;
        }
        if ($f['linea'] !== '' && (string) $t['linea'] !== $f['linea'] && (string) $t['linea'] !== 'ambas') {
            continue;
        }
        if ($f['zona_id'] > 0 && (int) $t['zona_id'] !== $f['zona_id']) {
            continue;
        }
        if ($q !== '') {
            $hay = mb_strtolower(implode(' ', [tec_tecnico_nombre($t), $t['codigo'], $t['dni'], $t['telefono'], $t['email'], $t['centro']]));
            if (!str_contains($hay, $q)) {
                continue;
            }
        }
        $t['zona_nombre'] = (string) ($zonas[(int) $t['zona_id']]['nombre'] ?? '');
        $t['zona_color'] = (string) ($zonas[(int) $t['zona_id']]['color'] ?? '');
        $veh = null;
        if ((int) $t['vehiculo_id'] > 0 && isset($vehs[(int) $t['vehiculo_id']])) {
            $veh = $vehs[(int) $t['vehiculo_id']];
        } else {
            foreach ($vehs as $v) {
                if ((int) $v['tecnico_id'] === (int) $id) {
                    $veh = $v;
                    break;
                }
            }
        }
        $t['vehiculo_matricula'] = $veh ? (string) $veh['matricula'] : '';
        $t['vehiculo_nombre'] = $veh ? trim((string) ($veh['nombre'] ?: ($veh['marca'] . ' ' . $veh['modelo']))) : '';
        $lista[(int) $id] = $t;
    }
    $users = array_filter(array_map(static fn($t) => (int) $t['user_id'], $lista));
    $fich = tec_fichador_estado_hoy($pdo, array_values($users));
    $porTec = [];
    foreach ($lista as $id => $t) {
        $u = (int) $t['user_id'];
        $porTec[$id] = $u > 0 ? ($fich[$u] ?? null) : null;
    }
    if ($f['fichaje'] !== '') {
        foreach ($lista as $id => $t) {
            $e = $porTec[$id];
            $est = $e === null ? 'sin_usuario' : (string) $e['estado'];
            if ($est !== $f['fichaje']) {
                unset($lista[$id], $porTec[$id]);
            }
        }
    }
    [$d1, $d2] = tec_periodo_rango($f['periodo']);
    return ['tecnicos' => $lista, 'kpis' => tec_tec_kpis($pdo, $lista, $d1, $d2), 'fichador' => $porTec];
}
