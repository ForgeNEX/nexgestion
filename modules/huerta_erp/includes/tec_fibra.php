<?php
/**
 * Dominio de Fibra (Fase 3) y Centro de control: consulta/filtrado de órdenes, normalización
 * de órdenes llegadas de Excel/API/webhook (alias de cabecera tolerantes), resolución de
 * técnico/operadora por texto, tarjeta de orden estilo portal "Planificación" y el paquete
 * JSON del Centro de control (técnicos + órdenes + KPIs + feed de cierres).
 *
 * Prefijo `tec_fib_`. SQL portable SQLite/MySQL, un placeholder por aparición.
 */

declare(strict_types=1);

require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/tec_fichador.php';
require_once __DIR__ . '/tec_import.php';

if (defined('TEC_FIBRA_LOADED')) {
    return;
}
define('TEC_FIBRA_LOADED', 1);

/* ───────────────────────── Filtros y consulta ───────────────────────── */

/** Opciones de orden del listado. */
function tec_fib_ordenaciones(): array
{
    return [
        'franja' => 'Fecha y franja',
        'fecha_desc' => 'Más recientes primero',
        'tecnico' => 'Técnico',
        'estado' => 'Estado',
        'codigo' => 'ID de orden',
        'actualizada' => 'Última actualización',
    ];
}

/** Estados agrupados usables como filtro además de los estados sueltos. */
function tec_fib_estado_grupos(): array
{
    return ['abiertas' => 'Abiertas (sin cerrar)', 'cerradas' => 'Cerradas (todas)'];
}

/** Filtros normalizados desde GET/POST. Por defecto: hoy, línea fibra. */
function tec_fib_filtros(array $g, string $lineaDefecto = 'fibra'): array
{
    $hoy = tec_today();
    $desde = tec_date((string) ($g['desde'] ?? ($g['fecha'] ?? ''))) ?: $hoy;
    $hasta = tec_date((string) ($g['hasta'] ?? ($g['fecha'] ?? ''))) ?: $desde;
    if ($hasta < $desde) {
        [$desde, $hasta] = [$hasta, $desde];
    }
    $linea = (string) ($g['linea'] ?? $lineaDefecto);
    if (!in_array($linea, ['fibra', 'reformas', 'todas'], true)) {
        $linea = $lineaDefecto;
    }
    $estado = (string) ($g['estado'] ?? '');
    if ($estado !== '' && !tec_estado_orden_valido($estado) && !array_key_exists($estado, tec_fib_estado_grupos())) {
        $estado = '';
    }
    $orden = (string) ($g['orden'] ?? 'franja');
    return [
        'desde' => $desde,
        'hasta' => $hasta,
        'q' => mb_substr(trim((string) ($g['q'] ?? '')), 0, 80),
        'tecnico_id' => (int) ($g['tecnico_id'] ?? 0),
        'operadora_id' => (int) ($g['operadora_id'] ?? 0),
        'comercializadora_id' => (int) ($g['comercializadora_id'] ?? 0),
        'zona_id' => (int) ($g['zona_id'] ?? 0),
        'estado' => $estado,
        'tipo' => mb_substr(trim((string) ($g['tipo'] ?? '')), 0, 120),
        'linea' => $linea,
        'orden' => array_key_exists($orden, tec_fib_ordenaciones()) ? $orden : 'franja',
        'sin_tecnico' => !empty($g['sin_tecnico']) ? 1 : 0,
    ];
}

/** WHERE + parámetros para tec_ordenes (alias o). */
function tec_fib_where(array $f): array
{
    $w = ['o.fecha >= :f_desde', 'o.fecha <= :f_hasta'];
    $p = [':f_desde' => $f['desde'], ':f_hasta' => $f['hasta']];
    if (($f['linea'] ?? 'fibra') !== 'todas') {
        $w[] = 'o.linea = :f_linea';
        $p[':f_linea'] = $f['linea'] ?? 'fibra';
    }
    foreach (['tecnico_id', 'operadora_id', 'comercializadora_id', 'zona_id'] as $k) {
        if (!empty($f[$k])) {
            $w[] = "o.$k = :f_$k";
            $p[":f_$k"] = (int) $f[$k];
        }
    }
    if (!empty($f['sin_tecnico'])) {
        $w[] = 'o.tecnico_id IS NULL';
    }
    $estado = (string) ($f['estado'] ?? '');
    if ($estado === 'abiertas' || $estado === 'cerradas') {
        $cerr = array_keys(array_filter(tec_estados_orden(), static fn($e) => $e['cerrada']));
        $ph = [];
        foreach ($cerr as $i => $e) {
            $ph[] = ':f_ce' . $i;
            $p[':f_ce' . $i] = $e;
        }
        $w[] = 'o.estado ' . ($estado === 'abiertas' ? 'NOT ' : '') . 'IN (' . implode(',', $ph) . ')';
    } elseif ($estado !== '') {
        $w[] = 'o.estado = :f_estado';
        $p[':f_estado'] = $estado;
    }
    if (($f['tipo'] ?? '') !== '') {
        $w[] = 'o.tipo_trabajo = :f_tipo';
        $p[':f_tipo'] = $f['tipo'];
    }
    if (($f['q'] ?? '') !== '') {
        $cols = ['o.codigo_externo', 'o.cliente_nombre', 'o.direccion', 'o.telefono', 'o.email', 'o.codigo_postal', 'o.poblacion', 'o.tipo_trabajo', 'o.marca'];
        $or = [];
        foreach ($cols as $i => $c) {
            $or[] = "LOWER($c) LIKE :f_q$i";
            $p[":f_q$i"] = '%' . mb_strtolower((string) $f['q']) . '%';
        }
        $w[] = '(' . implode(' OR ', $or) . ')';
    }
    return [implode(' AND ', $w), $p];
}

function tec_fib_select(): string
{
    return 'SELECT o.*, t.nombre AS t_nombre, t.apellidos AS t_apellidos, t.color AS t_color, t.codigo AS t_codigo,
        c.nombre AS c_nombre, c.color AS c_color, c.color_texto AS c_color_texto,
        op.nombre AS op_nombre, op.codigo AS op_codigo, z.nombre AS z_nombre, z.color AS z_color,
        z.centro_lat AS z_lat, z.centro_lng AS z_lng, a.codigo AS a_codigo, a.descripcion AS a_descripcion, a.puntos AS a_puntos
        FROM tec_ordenes o
        LEFT JOIN tec_tecnicos t ON t.id = o.tecnico_id
        LEFT JOIN tec_comercializadoras c ON c.id = o.comercializadora_id
        LEFT JOIN tec_operadoras op ON op.id = o.operadora_id
        LEFT JOIN tec_zonas z ON z.id = o.zona_id
        LEFT JOIN tec_actividades a ON a.id = o.actividad_id';
}

function tec_fib_order_by(string $orden): string
{
    return match ($orden) {
        'fecha_desc' => 'o.fecha DESC, o.franja_inicio DESC, o.id DESC',
        'tecnico' => 't.nombre ASC, t.apellidos ASC, o.fecha ASC, o.franja_inicio ASC, o.id ASC',
        'estado' => 'o.estado ASC, o.fecha ASC, o.franja_inicio ASC, o.id ASC',
        'codigo' => 'o.codigo_externo ASC, o.id ASC',
        'actualizada' => 'o.updated_at DESC, o.id DESC',
        'grupo' => 'o.fecha ASC, CASE WHEN t.id IS NULL THEN 1 ELSE 0 END, t.nombre ASC, t.apellidos ASC, o.tecnico_id ASC, o.franja_inicio ASC, o.id ASC',
        'grupo_desc' => 'o.fecha DESC, CASE WHEN t.id IS NULL THEN 1 ELSE 0 END, t.nombre ASC, t.apellidos ASC, o.tecnico_id ASC, o.franja_inicio ASC, o.id ASC',
        'grupo_tecnico' => 'CASE WHEN t.id IS NULL THEN 1 ELSE 0 END, t.nombre ASC, t.apellidos ASC, o.tecnico_id ASC, o.fecha ASC, o.franja_inicio ASC, o.id ASC',
        default => 'o.fecha ASC, o.franja_inicio ASC, o.id ASC',
    };
}

/** Busca órdenes. Devuelve ['total'=>int, 'filas'=>list]. $limite 0 = sin límite. */
function tec_fib_buscar(PDO $pdo, array $f, int $limite = 50, int $offset = 0): array
{
    [$where, $p] = tec_fib_where($f);
    $st = $pdo->prepare('SELECT COUNT(*) FROM tec_ordenes o WHERE ' . $where);
    $st->execute($p);
    $total = (int) $st->fetchColumn();
    $sql = tec_fib_select() . ' WHERE ' . $where . ' ORDER BY ' . tec_fib_order_by((string) ($f['orden'] ?? 'franja'));
    if ($limite > 0) {
        $sql .= ' LIMIT ' . max(1, $limite) . ' OFFSET ' . max(0, $offset);
    }
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return ['total' => $total, 'filas' => $st->fetchAll(PDO::FETCH_ASSOC)];
}

/** Resumen por estado con los mismos filtros (sin el filtro de estado). */
function tec_fib_resumen_estados(PDO $pdo, array $f): array
{
    $f['estado'] = '';
    [$where, $p] = tec_fib_where($f);
    $st = $pdo->prepare('SELECT o.estado, COUNT(*) AS n FROM tec_ordenes o WHERE ' . $where . ' GROUP BY o.estado');
    $st->execute($p);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[(string) $r['estado']] = (int) $r['n'];
    }
    return $out;
}

/** Tipos de trabajo distintos vistos en una línea (para el filtro "tipo"). */
function tec_fib_tipos(PDO $pdo, string $linea = 'fibra'): array
{
    $sql = 'SELECT DISTINCT tipo_trabajo FROM tec_ordenes WHERE tipo_trabajo IS NOT NULL';
    $p = [];
    if ($linea !== 'todas') {
        $sql .= ' AND linea = :l';
        $p[':l'] = $linea;
    }
    $st = $pdo->prepare($sql . ' ORDER BY tipo_trabajo');
    $st->execute($p);
    return array_values(array_filter(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN)), static fn($x) => $x !== ''));
}

/* ───────────────────────── Presentación ───────────────────────── */

/** "09:00 (09:00 - 12:00)" como el portal de la operadora. */
function tec_fib_franja(?string $ini, ?string $fin): string
{
    $ini = tec_time((string) $ini);
    $fin = tec_time((string) $fin);
    if ($ini === '') {
        return $fin !== '' ? 'hasta ' . $fin : 'Sin franja';
    }
    return $fin !== '' ? $ini . ' (' . $ini . ' - ' . $fin . ')' : $ini;
}

function tec_fib_iniciales(string $nombre, string $apellidos = ''): string
{
    $a = mb_substr(trim($nombre), 0, 1);
    $b = mb_substr(trim($apellidos), 0, 1);
    return mb_strtoupper($a . ($b !== '' ? $b : mb_substr(trim($nombre), 1, 1)));
}

/** Color válido (#rgb/#rrggbb) o el de reserva. */
function tec_fib_color(?string $c, string $defecto = '#64748b'): string
{
    $c = trim((string) $c);
    return preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $c) ? $c : $defecto;
}

/**
 * Variante legible sobre fondo blanco de un color de marca: los amarillos/naranjas claros
 * (MásMóvil, Jazztel…) se oscurecen para que el texto de la tarjeta se lea.
 */
function tec_fib_color_legible(?string $c): string
{
    $c = ltrim(tec_fib_color($c, '#f59e0b'), '#');
    if (strlen($c) === 3) {
        $c = $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2];
    }
    [$r, $g, $b] = [hexdec(substr($c, 0, 2)), hexdec(substr($c, 2, 2)), hexdec(substr($c, 4, 2))];
    $lum = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
    if ($lum <= 0.55) {
        return '#' . $c;
    }
    $k = $lum > 0.75 ? 0.5 : 0.62;
    return sprintf('#%02x%02x%02x', (int) ($r * $k), (int) ($g * $k), (int) ($b * $k));
}

/** Marca de la orden (texto) con su color de comercializadora. */
function tec_fib_brand_html(array $o): string
{
    $marca = (string) ($o['marca'] ?: ($o['c_nombre'] ?? ''));
    if ($marca === '') {
        return '';
    }
    $bg = tec_fib_color($o['c_color'] ?? '', '#475569');
    $fg = tec_fib_color($o['c_color_texto'] ?? '', '#ffffff');
    return '<span class="tec-brand" style="background:' . s($bg) . ';color:' . s($fg) . '">' . s($marca) . '</span>';
}

/**
 * Tarjeta de orden estilo portal "Planificación".
 * $opts: seleccionable (bool), acciones (bool), json (string: datos para el modal de edición)
 */
function tec_fib_tarjeta_html(array $o, array $opts = []): string
{
    $estados = tec_estados_orden();
    $est = $estados[(string) $o['estado']] ?? ['label' => (string) $o['estado'], 'tone' => 'neutral'];
    $color = tec_fib_color($o['c_color'] ?? '', '#f59e0b');
    $marca = (string) ($o['marca'] ?: ($o['c_nombre'] ?? ''));
    $linea = tec_fib_franja($o['franja_inicio'] ?? '', $o['franja_fin'] ?? '') . ' › ' . (string) $o['codigo_externo'] . ($marca !== '' ? ' › ' . mb_strtoupper($marca) : '');
    $h = '<article class="tec-orden tec-fib-card" data-orden-id="' . (int) $o['id'] . '"' . (!empty($opts['json']) ? ' data-fib-json="' . s($opts['json']) . '"' : '') . ' style="--tec-orden-color:' . s($color) . '">';
    $h .= '<div class="tec-fib-card__top">';
    if (!empty($opts['seleccionable'])) {
        $h .= '<input type="checkbox" class="tec-fib-sel" name="ids[]" value="' . (int) $o['id'] . '" aria-label="Seleccionar orden ' . s($o['codigo_externo']) . '">';
    }
    $h .= tec_fib_brand_html($o);
    $h .= '<span class="tec-fib-card__op">' . s($o['op_nombre'] ?? '') . '</span></div>';
    $h .= '<div class="tec-orden__linea" style="color:' . s(tec_fib_color_legible($o['c_color'] ?? '')) . '">' . s($linea) . '</div>';
    $h .= '<div class="tec-orden__cliente">' . s($o['cliente_nombre'] ?: 'Cliente sin nombre') . '</div>';
    $dir = trim((string) $o['direccion']);
    $loc = trim(trim((string) $o['codigo_postal']) . ' ' . trim((string) $o['poblacion']));
    $h .= '<div class="tec-orden__meta">';
    $h .= s($dir !== '' ? $dir : 'Sin dirección') . ($loc !== '' ? '<br>' . s($loc) : '');
    $contacto = [];
    if (!empty($o['telefono'])) {
        $contacto[] = '<a href="tel:' . s(preg_replace('/[^0-9+]/', '', (string) $o['telefono'])) . '" hx-boost="false">' . s($o['telefono']) . '</a>';
    }
    if (!empty($o['email'])) {
        $contacto[] = '<a href="mailto:' . s($o['email']) . '" hx-boost="false">' . s($o['email']) . '</a>';
    }
    if ($contacto) {
        $h .= '<br>' . implode(' · ', $contacto);
    }
    $h .= '</div><div class="tec-fib-chips">';
    if (!empty($o['tipo_trabajo'])) {
        $h .= tec_badge((string) $o['tipo_trabajo'], 'info');
    }
    $h .= tec_badge($est['label'], $est['tone']);
    if (!empty($o['a_codigo'])) {
        $h .= '<span class="tec-muted" title="' . s($o['a_descripcion'] ?? '') . '">' . s($o['a_codigo']) . ($o['a_puntos'] !== null ? ' · ' . s(tec_fmt_num((float) $o['a_puntos'])) . ' pt' : '') . '</span>';
    }
    if (!empty($o['cerrada_at']) && ($est['cerrada'] ?? false)) {
        $h .= '<span class="tec-muted">Cerrada ' . s(substr((string) $o['cerrada_at'], 11, 5)) . '</span>';
    }
    $h .= '</div>';
    $tn = trim((string) ($o['t_nombre'] ?? '') . ' ' . (string) ($o['t_apellidos'] ?? ''));
    $h .= '<div class="tec-fib-card__foot"><span class="tec-fib-tec"><span class="tec-dot" style="background:' . s(tec_fib_color($o['t_color'] ?? '', '#cbd5e1')) . '"></span>' . s($tn !== '' ? $tn : 'Sin técnico') . '</span>';
    if (!empty($opts['acciones'])) {
        $h .= '<span class="tec-fib-card__acts">'
            . '<button type="button" class="' . s(tec_btn('ghost', 'sm', true)) . '" data-fib-edit="' . (int) $o['id'] . '" title="Editar" aria-label="Editar orden">' . tec_icon('edit') . '</button>'
            . '<button type="button" class="' . s(tec_btn('ghost', 'sm', true)) . '" data-fib-estado="' . (int) $o['id'] . '" title="Cambiar estado" aria-label="Cambiar estado">' . tec_icon('check') . '</button>'
            . '</span>';
    }
    $h .= '</div>';
    return $h . '</article>';
}

/** Datos mínimos de una orden para el modal de edición (JSON seguro para <script>). */
function tec_fib_orden_json(array $o): string
{
    $campos = ['id', 'operadora_id', 'linea', 'tecnico_id', 'codigo_externo', 'comercializadora_id', 'marca', 'tipo_trabajo', 'actividad_id', 'fecha',
        'franja_inicio', 'franja_fin', 'cliente_nombre', 'direccion', 'codigo_postal', 'poblacion', 'provincia', 'telefono', 'email', 'lat', 'lng',
        'zona_id', 'estado', 'observaciones'];
    $d = [];
    foreach ($campos as $c) {
        $d[$c] = $o[$c] ?? null;
    }
    return (string) json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/* ───────────────────────── Normalización de órdenes externas ───────────────────────── */

/** Alias de cabecera/clave (normalizados con tec_norm) → campo interno. */
function tec_fib_alias(): array
{
    return [
        'codigo_externo' => ['id orden', 'orden', 'codigo', 'codigo orden', 'codigo externo', 'id', 'n orden', 'num orden', 'numero orden', 'order id', 'orderid', 'id servicio', 'referencia', 'ot'],
        'marca' => ['comercializadora', 'marca', 'brand', 'cliente operador', 'operador comercial'],
        'tipo_trabajo' => ['tipo', 'tipo trabajo', 'tipo de trabajo', 'tipo orden', 'tipo actuacion', 'actuacion', 'actividad', 'type', 'work type', 'descripcion servicio'],
        'estado' => ['estado', 'status', 'situacion', 'estado orden'],
        'fecha' => ['fecha', 'fecha cita', 'dia', 'date', 'fecha planificada', 'fecha planificacion'],
        'hora' => ['hora', 'hora cita', 'hour', 'time'],
        'franja' => ['franja', 'franja horaria', 'slot', 'ventana'],
        'franja_inicio' => ['franja inicio', 'hora inicio', 'inicio', 'desde', 'slot start', 'from'],
        'franja_fin' => ['franja fin', 'hora fin', 'fin', 'hasta', 'slot end', 'to'],
        'cliente_nombre' => ['cliente', 'nombre', 'nombre cliente', 'cliente nombre', 'titular', 'customer', 'customer name'],
        'direccion' => ['direccion', 'domicilio', 'address', 'direccion instalacion', 'calle'],
        'codigo_postal' => ['cp', 'codigo postal', 'c p', 'postal code', 'zip', 'postcode'],
        'poblacion' => ['poblacion', 'localidad', 'municipio', 'ciudad', 'city', 'town'],
        'provincia' => ['provincia', 'province', 'state'],
        'telefono' => ['telefono', 'tel', 'movil', 'telefono contacto', 'phone', 'mobile'],
        'email' => ['email', 'correo', 'e mail', 'mail', 'correo electronico'],
        'tecnico' => ['tecnico', 'usuario', 'usuario tecnico', 'login', 'instalador', 'technician', 'recurso', 'tecnico id', 'tecnico codigo'],
        'operadora' => ['operadora', 'contrata', 'operator'],
        'observaciones' => ['observaciones', 'notas', 'comentarios', 'comments', 'notes'],
        'lat' => ['lat', 'latitud', 'latitude'],
        'lng' => ['lng', 'lon', 'longitud', 'longitude'],
        'linea' => ['linea'],
        'gremio' => ['gremio'],
        'prioridad' => ['prioridad', 'priority'],
        'cobertura' => ['cobertura'],
        'cerrada_at' => ['cerrada at', 'fecha cierre', 'cierre', 'closed at'],
    ];
}

/** Aplana un registro asociativo (API/webhook) a [clave_normalizada => valor escalar]. */
function tec_fib_aplanar(array $r, string $pref = ''): array
{
    $out = [];
    foreach ($r as $k => $v) {
        $key = $pref === '' ? (string) $k : $pref . '.' . $k;
        if (is_array($v)) {
            $out += tec_fib_aplanar($v, $key);
        } elseif ($v !== null && !is_object($v)) {
            $out[$key] = is_bool($v) ? ($v ? '1' : '0') : trim((string) $v);
        }
    }
    return $out;
}

/** Valor de un registro asociativo por la lista de alias del campo. */
function tec_fib_valor(array $plano, string $campo): string
{
    $norm = [];
    foreach ($plano as $k => $v) {
        $n = tec_norm((string) $k);
        if (!isset($norm[$n])) {
            $norm[$n] = $v;
        }
    }
    foreach (array_merge([tec_norm($campo)], tec_fib_alias()[$campo] ?? []) as $a) {
        $a = tec_norm($a);
        if (isset($norm[$a]) && $norm[$a] !== '') {
            return (string) $norm[$a];
        }
    }
    return '';
}

/** Parsea "09:00 (09:00 - 12:00)", "09:00-12:00", "09:00". → [hora, ini, fin] */
function tec_fib_parse_franja(string $txt): array
{
    preg_match_all('/(\d{1,2}[:.h]\d{2})/', $txt, $m);
    $horas = array_map(static fn($x) => tec_time(str_replace(['.', 'h'], ':', $x)), $m[1] ?? []);
    $horas = array_values(array_filter($horas));
    if (count($horas) >= 3) {
        return [$horas[0], $horas[1], $horas[2]];
    }
    if (count($horas) === 2) {
        return [$horas[0], $horas[0], $horas[1]];
    }
    return [$horas[0] ?? '', $horas[0] ?? '', ''];
}

/** Fecha tolerante: Y-m-d, d/m/Y, d/m/y, ISO 8601, "d/m/Y H:i". → [Y-m-d, H:i] */
function tec_fib_parse_fecha(string $v): array
{
    $v = trim($v);
    if ($v === '') {
        return ['', ''];
    }
    $hora = '';
    if (preg_match('/(\d{1,2}:\d{2})/', substr($v, 8), $mh)) {
        $hora = tec_time($mh[1]);
    }
    $solo = preg_split('/[\sT]/', $v)[0] ?? $v;
    $d = tec_date($solo);
    if ($d === '' && preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2,4})$#', $solo, $m)) {
        $y = (int) $m[3];
        $y = $y < 100 ? 2000 + $y : $y;
        if (checkdate((int) $m[2], (int) $m[1], $y)) {
            $d = sprintf('%04d-%02d-%02d', $y, (int) $m[2], (int) $m[1]);
        }
    }
    if ($d === '' && is_numeric($v) && (float) $v > 30000 && (float) $v < 80000) {
        $d = (new DateTimeImmutable('1899-12-30'))->modify('+' . (int) $v . ' days')->format('Y-m-d');
    }
    if ($d === '') {
        $ts = strtotime($v);
        if ($ts !== false) {
            $dt = (new DateTimeImmutable('@' . $ts))->setTimezone(tec_tz());
            $d = $dt->format('Y-m-d');
            $hora = $hora ?: $dt->format('H:i');
        }
    }
    return [$d, $hora];
}

/** Operadora por código o nombre (insensible a mayúsculas/acentos). */
function tec_fib_resolver_operadora(PDO $pdo, string $txt): ?array
{
    $n = tec_norm($txt);
    if ($n === '') {
        return null;
    }
    foreach (tec_operadoras($pdo, false) as $op) {
        if ($n === tec_norm((string) $op['codigo']) || $n === tec_norm((string) $op['nombre'])) {
            return $op;
        }
    }
    foreach (tec_operadoras($pdo, false) as $op) {
        if (str_contains($n, tec_norm((string) $op['codigo']))) {
            return $op;
        }
    }
    return null;
}

/**
 * Técnico por texto: código (T01), usuario o id externo de su credencial en la operadora
 * (o en cualquiera), nombre completo, o nombre de pila si es único. null si no se reconoce.
 */
function tec_fib_resolver_tecnico(PDO $pdo, string $txt, ?int $operadoraId = null): ?int
{
    static $cache = [];
    $n = tec_norm($txt);
    if ($n === '') {
        return null;
    }
    $key = $n . '|' . (int) $operadoraId;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    if (ctype_digit($txt) && tec_tecnico($pdo, (int) $txt)) {
        return $cache[$key] = (int) $txt;
    }
    $tecs = tec_tecnicos($pdo, false);
    foreach ($tecs as $id => $t) {
        if ($n === tec_norm((string) $t['codigo'])) {
            return $cache[$key] = (int) $id;
        }
    }
    try {
        $creds = $pdo->query('SELECT tecnico_id, operadora_id, usuario, id_externo FROM tec_credenciales')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $creds = [];
    }
    $mejor = null;
    foreach ($creds as $c) {
        if ($n === tec_norm((string) $c['usuario']) || $n === tec_norm((string) $c['id_externo'])) {
            if ((int) $c['operadora_id'] === (int) $operadoraId) {
                return $cache[$key] = (int) $c['tecnico_id'];
            }
            $mejor = $mejor ?? (int) $c['tecnico_id'];
        }
    }
    if ($mejor !== null) {
        return $cache[$key] = $mejor;
    }
    $porNombre = [];
    foreach ($tecs as $id => $t) {
        $full = tec_norm(tec_tecnico_nombre($t));
        $inv = tec_norm(trim((string) $t['apellidos'] . ' ' . (string) $t['nombre']));
        if ($n === $full || $n === $inv) {
            return $cache[$key] = (int) $id;
        }
        if ($n === tec_norm((string) $t['nombre']) || ($full !== '' && str_starts_with($full, $n . ' '))) {
            $porNombre[] = (int) $id;
        }
    }
    return $cache[$key] = (count($porNombre) === 1 ? $porNombre[0] : null);
}

/**
 * Convierte un registro externo (fila de Excel ya asociada a cabeceras, JSON de API o webhook)
 * en columnas de tec_ordenes. $defecto: operadora_id, tecnico_id, fecha, linea.
 * Devuelve ['datos'=>array, 'error'=>string, 'avisos'=>list].
 */
function tec_fib_normalizar(PDO $pdo, array $registro, array $defecto = []): array
{
    $plano = tec_fib_aplanar($registro);
    $v = static fn(string $c): string => tec_fib_valor($plano, $c);
    $avisos = [];
    $opId = (int) ($defecto['operadora_id'] ?? 0);
    $opTxt = $v('operadora');
    if ($opTxt !== '') {
        $op = ctype_digit($opTxt) ? (tec_operadoras($pdo, false)[(int) $opTxt] ?? null) : tec_fib_resolver_operadora($pdo, $opTxt);
        if ($op) {
            $opId = (int) $op['id'];
        } elseif ($opId <= 0) {
            return ['datos' => [], 'error' => 'Operadora «' . $opTxt . '» desconocida', 'avisos' => []];
        }
    }
    $cod = $v('codigo_externo');
    if ($cod === '') {
        return ['datos' => [], 'error' => 'Falta el ID de la orden', 'avisos' => []];
    }
    if ($opId <= 0) {
        return ['datos' => [], 'error' => 'Falta la operadora (columna «Operadora» o elige una por defecto)', 'avisos' => []];
    }
    $d = ['operadora_id' => $opId, 'codigo_externo' => mb_substr($cod, 0, 80)];
    [$fecha, $horaFecha] = tec_fib_parse_fecha($v('fecha'));
    if ($fecha === '') {
        $fecha = (string) ($defecto['fecha'] ?? '');
    }
    if ($fecha !== '') {
        $d['fecha'] = $fecha;
    }
    [$hFr, $iniFr, $finFr] = tec_fib_parse_franja($v('franja'));
    $hora = tec_time($v('hora')) ?: ($hFr ?: $horaFecha);
    $ini = tec_time($v('franja_inicio')) ?: ($iniFr ?: $hora);
    $fin = tec_time($v('franja_fin')) ?: $finFr;
    if ($ini !== '') {
        $d['franja_inicio'] = $ini;
    }
    if ($fin !== '') {
        $d['franja_fin'] = $fin;
    }
    foreach (['marca', 'tipo_trabajo', 'cliente_nombre', 'direccion', 'codigo_postal', 'poblacion', 'provincia', 'telefono', 'email', 'observaciones', 'gremio', 'cobertura'] as $c) {
        $x = $v($c);
        if ($x !== '') {
            $d[$c] = mb_substr($x, 0, $c === 'observaciones' ? 2000 : 190);
        }
    }
    if (isset($d['marca'])) {
        $d['marca'] = mb_strtoupper($d['marca']);
    }
    if (isset($d['codigo_postal']) && preg_match('/^\d{4}$/', $d['codigo_postal'])) {
        $d['codigo_postal'] = '0' . $d['codigo_postal'];
    }
    $est = $v('estado');
    if ($est !== '') {
        $propio = null;
        foreach (tec_estados_orden() as $k => $e) {
            if (tec_norm($est) === tec_norm($k) || tec_norm($est) === tec_norm($e['label'])) {
                $propio = $k;
            }
        }
        if ($propio !== null) {
            // Texto de nuestro propio vocabulario (p. ej. un export re-importado): no es "estado de origen".
            $d['estado'] = $propio;
        } else {
            $d['estado_origen'] = mb_substr($est, 0, 60);
            $d['estado'] = tec_estado_desde_texto($est);
        }
    }
    $linea = $v('linea') ?: (string) ($defecto['linea'] ?? '');
    if (in_array($linea, ['fibra', 'reformas'], true)) {
        $d['linea'] = $linea;
    }
    $prio = mb_strtolower($v('prioridad'));
    if ($prio !== '' && array_key_exists($prio, tec_prioridades())) {
        $d['prioridad'] = $prio;
    }
    $lat = $v('lat');
    $lng = $v('lng');
    if ($lat !== '' && $lng !== '' && is_numeric(str_replace(',', '.', $lat)) && is_numeric(str_replace(',', '.', $lng))) {
        $la = (float) str_replace(',', '.', $lat);
        $ln = (float) str_replace(',', '.', $lng);
        if ($la >= -90 && $la <= 90 && $ln >= -180 && $ln <= 180 && !($la == 0.0 && $ln == 0.0)) {
            $d['lat'] = $la;
            $d['lng'] = $ln;
        }
    }
    $cierre = $v('cerrada_at');
    if ($cierre !== '') {
        [$cd, $ch] = tec_fib_parse_fecha($cierre);
        if ($cd !== '') {
            $d['cerrada_at'] = $cd . ' ' . ($ch ?: '00:00') . ':00';
        }
    }
    $tecTxt = $v('tecnico');
    if ($tecTxt !== '') {
        $tid = tec_fib_resolver_tecnico($pdo, $tecTxt, $opId);
        if ($tid) {
            $d['tecnico_id'] = $tid;
        } else {
            $avisos[] = 'Técnico «' . $tecTxt . '» no reconocido en la orden ' . $cod;
        }
    }
    if (empty($d['tecnico_id']) && !empty($defecto['tecnico_id'])) {
        $d['tecnico_id'] = (int) $defecto['tecnico_id'];
    }
    return ['datos' => $d, 'error' => '', 'avisos' => $avisos];
}

/**
 * tec_orden_upsert + producción al día: si la orden queda realizada y aún no tiene producción
 * (p. ej. el Excel de hoy trae el técnico de una orden que ayer llegó cerrada sin técnico), la genera.
 * $extra: columnas a fijar SOLO si hubo cambios (importacion_id), para que re-volcar el mismo
 * fichero dé "sin cambios". Devuelve lo de tec_orden_upsert + 'produccion' (bool: generada ahora).
 */
function tec_fib_upsert(PDO $pdo, array $d, string $origen, array $extra = []): array
{
    $r = tec_orden_upsert($pdo, $d, $origen);
    $st = $pdo->prepare('SELECT estado, produccion_generada FROM tec_ordenes WHERE id = :id');
    $st->execute([':id' => $r['id']]);
    $o = $st->fetch(PDO::FETCH_ASSOC) ?: ['estado' => '', 'produccion_generada' => 0];
    $prod = false;
    if ($r['cerrada'] && (int) $o['produccion_generada'] === 1) {
        $prod = true;
    } elseif ((string) $o['estado'] === 'realizado' && (int) $o['produccion_generada'] !== 1) {
        $prod = tec_orden_generar_produccion($pdo, (int) $r['id'], $origen) !== null;
    }
    if ($extra !== [] && $r['accion'] !== 'sin_cambios') {
        $sets = [];
        $p = [':id' => $r['id']];
        $i = 0;
        foreach ($extra as $c => $v) {
            if (preg_match('/^[a-z_]+$/', (string) $c)) {
                $sets[] = "$c = :e$i";
                $p[":e$i"] = $v;
                $i++;
            }
        }
        if ($sets) {
            $pdo->prepare('UPDATE tec_ordenes SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($p);
        }
    }
    return $r + ['produccion' => $prod];
}

/**
 * Importa filas tabulares (Excel/CSV del plan B) con tolerancia de cabeceras.
 * $opts: operadora_id, tecnico_id, fecha, linea, simular (bool), fichero (nombre)
 * Devuelve resumen: filas, nuevas, actualizadas, sin_cambios, cerradas, errores[], avisos[], importacion_id, sin_comercializadora
 */
function tec_fib_importar_filas(PDO $pdo, array $filas, array $opts = []): array
{
    $alias = tec_fib_alias();
    $cab = null;
    $datos = [];
    $filaCab = 0;
    foreach (array_slice($filas, 0, 15, true) as $i => $f) {
        $idx = tec_tabla_indices($f, ['codigo_externo' => $alias['codigo_externo']]);
        if ($idx['codigo_externo'] !== null) {
            $cab = $f;
            $filaCab = (int) $i;
            $datos = array_values(array_slice($filas, $i + 1));
            break;
        }
    }
    if ($cab === null) {
        throw new RuntimeException('No se encontró la fila de cabecera: falta una columna de ID de orden («ID orden», «Orden» o «Código»).');
    }
    $res = ['filas' => 0, 'nuevas' => 0, 'actualizadas' => 0, 'sin_cambios' => 0, 'cerradas' => 0, 'produccion' => 0, 'errores' => [], 'avisos' => [], 'sin_comercializadora' => 0, 'importacion_id' => null];
    $simular = !empty($opts['simular']);
    $pdo->beginTransaction();
    try {
        $impId = null;
        if (!$simular) {
            $pdo->prepare('INSERT INTO tec_importaciones (tipo, operadora_id, periodo, fichero, filas, filas_ok, filas_error, resumen_json, usuario_id, created_at) VALUES (:t, :o, :p, :f, 0, 0, 0, NULL, :u, :c)')
                ->execute([':t' => 'ordenes', ':o' => !empty($opts['operadora_id']) ? (int) $opts['operadora_id'] : null, ':p' => substr((string) ($opts['fecha'] ?? tec_today()), 0, 7),
                    ':f' => mb_substr((string) ($opts['fichero'] ?? ''), 0, 190), ':u' => tec_user_id() ?: null, ':c' => tec_now()]);
            $impId = (int) $pdo->lastInsertId();
            $res['importacion_id'] = $impId;
        }
        foreach ($datos as $n => $fila) {
            if (array_filter($fila, static fn($x) => trim((string) $x) !== '') === []) {
                continue;
            }
            $res['filas']++;
            $reg = [];
            foreach ($cab as $ci => $nombre) {
                if (trim((string) $nombre) !== '') {
                    $reg[(string) $nombre] = (string) ($fila[$ci] ?? '');
                }
            }
            $norm = tec_fib_normalizar($pdo, $reg, $opts);
            $numFila = $filaCab + $n + 2;
            if ($norm['error'] !== '') {
                $res['errores'][] = 'Fila ' . $numFila . ': ' . $norm['error'];
                continue;
            }
            foreach ($norm['avisos'] as $a) {
                $res['avisos'][] = 'Fila ' . $numFila . ': ' . $a;
            }
            $d = $norm['datos'];
            try {
                $r = tec_fib_upsert($pdo, $d, 'excel', $impId ? ['importacion_id' => $impId] : []);
                $fd = $pdo->prepare('SELECT fecha FROM tec_ordenes WHERE id = :id');
                $fd->execute([':id' => $r['id']]);
                $fOrden = (string) $fd->fetchColumn();
                if ($fOrden !== '') {
                    $res['desde'] = min($res['desde'] ?? $fOrden, $fOrden);
                    $res['hasta'] = max($res['hasta'] ?? $fOrden, $fOrden);
                }
                $res[$r['accion'] === 'nueva' ? 'nuevas' : ($r['accion'] === 'actualizada' ? 'actualizadas' : 'sin_cambios')]++;
                if ($r['cerrada']) {
                    $res['cerradas']++;
                }
                if ($r['produccion']) {
                    $res['produccion']++;
                }
                $chk = $pdo->prepare('SELECT comercializadora_id FROM tec_ordenes WHERE id = :id');
                $chk->execute([':id' => $r['id']]);
                if (!$chk->fetchColumn()) {
                    $res['sin_comercializadora']++;
                }
            } catch (Throwable $e) {
                $res['errores'][] = 'Fila ' . $numFila . ': ' . $e->getMessage();
            }
        }
        if ($impId) {
            $ok = $res['nuevas'] + $res['actualizadas'] + $res['sin_cambios'];
            $pdo->prepare('UPDATE tec_importaciones SET filas = :f, filas_ok = :o, filas_error = :e, resumen_json = :r WHERE id = :id')
                ->execute([':f' => $res['filas'], ':o' => $ok, ':e' => count($res['errores']), ':r' => tec_json(array_merge($res, ['errores' => array_slice($res['errores'], 0, 50), 'avisos' => array_slice($res['avisos'], 0, 50)])), ':id' => $impId]);
        }
        if ($simular) {
            $pdo->rollBack();
        } else {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    return $res;
}

/** Texto humano del resumen de una importación/sincronización. */
function tec_fib_resumen_txt(array $r, bool $simulado = false): string
{
    $t = ($simulado ? 'Simulación (no se ha guardado nada): ' : '') . $r['filas'] . ' filas · ' . $r['nuevas'] . ' nuevas · ' . $r['actualizadas'] . ' actualizadas · ' . $r['sin_cambios'] . ' sin cambios';
    if (!empty($r['cerradas'])) {
        $t .= ' · ' . $r['cerradas'] . ' pasan a cerradas';
    }
    if (!empty($r['produccion'])) {
        $t .= ' · ' . $r['produccion'] . ' producciones generadas';
    }
    if (!empty($r['sin_comercializadora'])) {
        $t .= ' · ' . $r['sin_comercializadora'] . ' sin comercializadora reconocida';
    }
    if (!empty($r['errores'])) {
        $t .= ' · ' . count($r['errores']) . ' con error: ' . implode(' | ', array_slice($r['errores'], 0, 3));
    }
    if (!empty($r['avisos'])) {
        $t .= ' · Avisos: ' . implode(' | ', array_slice($r['avisos'], 0, 3)) . (count($r['avisos']) > 3 ? ' (+' . (count($r['avisos']) - 3) . ')' : '');
    }
    return $t;
}

/* ───────────────────────── Datos del formulario de orden ───────────────────────── */

/** Campos de orden aceptados desde un formulario (fibra y reformas). */
function tec_fib_campos_form(): array
{
    return ['operadora_id', 'linea', 'tecnico_id', 'codigo_externo', 'comercializadora_id', 'marca', 'tipo_trabajo', 'actividad_id', 'fecha', 'franja_inicio', 'franja_fin',
        'cliente_nombre', 'direccion', 'codigo_postal', 'poblacion', 'provincia', 'telefono', 'email', 'lat', 'lng', 'zona_id', 'estado', 'observaciones',
        'gremio', 'prioridad', 'cobertura', 'sla_contacto_at', 'sla_resolucion_at', 'cita_at'];
}

/** Limpia y valida los campos del POST. Solo devuelve las claves presentes. */
function tec_fib_datos_post(array $post): array
{
    $d = [];
    foreach (tec_fib_campos_form() as $c) {
        if (!array_key_exists($c, $post)) {
            continue;
        }
        $v = is_array($post[$c]) ? '' : trim((string) $post[$c]);
        switch ($c) {
            case 'operadora_id':
            case 'tecnico_id':
            case 'comercializadora_id':
            case 'actividad_id':
            case 'zona_id':
                $d[$c] = (int) $v > 0 ? (int) $v : null;
                break;
            case 'lat':
            case 'lng':
                $d[$c] = ($v !== '' && is_numeric(str_replace(',', '.', $v))) ? (float) str_replace(',', '.', $v) : null;
                break;
            case 'fecha':
                $d[$c] = tec_date($v) ?: null;
                break;
            case 'franja_inicio':
            case 'franja_fin':
                $d[$c] = tec_time($v) ?: null;
                break;
            case 'sla_contacto_at':
            case 'sla_resolucion_at':
            case 'cita_at':
                $v = str_replace('T', ' ', $v);
                $d[$c] = preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $v) ? (strlen($v) === 16 ? $v . ':00' : $v) : null;
                break;
            case 'linea':
                $d[$c] = in_array($v, ['fibra', 'reformas'], true) ? $v : 'fibra';
                break;
            case 'estado':
                $d[$c] = tec_estado_orden_valido($v) ? $v : null;
                break;
            case 'prioridad':
                $d[$c] = array_key_exists($v, tec_prioridades()) ? $v : 'normal';
                break;
            case 'gremio':
                $d[$c] = array_key_exists($v, tec_gremios()) ? $v : null;
                break;
            case 'cobertura':
                $d[$c] = array_key_exists($v, tec_coberturas()) ? $v : null;
                break;
            case 'email':
                $d[$c] = $v !== '' && filter_var($v, FILTER_VALIDATE_EMAIL) ? mb_substr($v, 0, 190) : ($v === '' ? null : '__invalido__');
                break;
            case 'marca':
                $d[$c] = $v !== '' ? mb_strtoupper(mb_substr($v, 0, 80)) : null;
                break;
            default:
                $d[$c] = $v !== '' ? mb_substr($v, 0, $c === 'observaciones' ? 2000 : 190) : null;
        }
    }
    if (array_key_exists('estado', $d) && $d['estado'] === null) {
        unset($d['estado']);
    }
    return $d;
}

/**
 * Al reabrir una orden cerrada: retira la producción PENDIENTE que generó su cierre (no la
 * registrada por el técnico desde la app ni la ya validada) y permite regenerarla al volver a cerrar.
 * Devuelve cuántas líneas se retiraron.
 */
function tec_fib_reabrir_produccion(PDO $pdo, int $ordenId): int
{
    $del = $pdo->prepare("DELETE FROM tec_produccion WHERE orden_id = :o AND estado = 'pendiente' AND origen <> 'app'");
    $del->execute([':o' => $ordenId]);
    $n = $del->rowCount();
    $quedan = $pdo->prepare('SELECT COUNT(*) FROM tec_produccion WHERE orden_id = :o');
    $quedan->execute([':o' => $ordenId]);
    if ((int) $quedan->fetchColumn() === 0) {
        $pdo->prepare('UPDATE tec_ordenes SET produccion_generada = 0, updated_at = :u WHERE id = :id')->execute([':u' => tec_now(), ':id' => $ordenId]);
    }
    return $n;
}

/** Ids de orden desde POST (ids[] o id), saneados. */
function tec_fib_ids(array $post): array
{
    $ids = $post['ids'] ?? ($post['id'] ?? []);
    if (!is_array($ids)) {
        $ids = preg_split('/[\s,]+/', (string) $ids) ?: [];
    }
    return array_values(array_unique(array_filter(array_map('intval', $ids), static fn($x) => $x > 0)));
}

/** Órdenes por ids (filas crudas). */
function tec_fib_ordenes_por_ids(PDO $pdo, array $ids): array
{
    if ($ids === []) {
        return [];
    }
    $ph = [];
    $p = [];
    foreach (array_values($ids) as $i => $id) {
        $ph[] = ':i' . $i;
        $p[':i' . $i] = (int) $id;
    }
    $st = $pdo->prepare('SELECT * FROM tec_ordenes WHERE id IN (' . implode(',', $ph) . ')');
    $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/* ───────────────────────── Centro de control ───────────────────────── */

/** Filtros del centro de control (fecha única). */
function tec_fib_control_filtros(array $g): array
{
    $fecha = tec_date((string) ($g['fecha'] ?? '')) ?: tec_today();
    $linea = (string) ($g['linea'] ?? 'fibra');
    return [
        'fecha' => $fecha,
        'operadora_id' => (int) ($g['operadora_id'] ?? 0),
        'comercializadora_id' => (int) ($g['comercializadora_id'] ?? 0),
        'zona_id' => (int) ($g['zona_id'] ?? 0),
        'linea' => in_array($linea, ['fibra', 'reformas', 'todas'], true) ? $linea : 'fibra',
    ];
}

/** Desplazamiento determinista (≈ ±600 m) para colocar en la zona órdenes sin coordenadas. */
function tec_fib_jitter(int $id): array
{
    $a = (($id * 2654435761) % 1000) / 1000;
    $b = (($id * 40503) % 1000) / 1000;
    return [($a - 0.5) * 0.011, ($b - 0.5) * 0.014];
}

/**
 * Paquete de datos del Centro de control.
 * @return array{ahora:string,fecha:string,es_hoy:bool,tecnicos:list,ordenes:list,kpis:array,feed:list,cambios:list,zonas:list,refresco:int}
 */
function tec_fib_control_datos(PDO $pdo, array $f, string $since = ''): array
{
    $fecha = $f['fecha'];
    $esHoy = $fecha === tec_today();
    $lineaTec = $f['linea'] === 'todas' ? '' : $f['linea'];
    $tecs = tec_tecnicos($pdo, true, $lineaTec);
    if (!empty($f['zona_id'])) {
        $tecsZona = array_filter($tecs, static fn($t) => (int) $t['zona_id'] === (int) $f['zona_id']);
    }
    if ($esHoy) {
        try {
            tec_fichador_volcar_posiciones($pdo, $tecs);
            $tecs = tec_tecnicos($pdo, true, $lineaTec);
        } catch (Throwable $e) {
            error_log('[huerta_erp] control volcar posiciones: ' . $e->getMessage());
        }
    }
    $zonas = tec_zonas($pdo, false);
    $vehiculos = [];
    try {
        foreach ($pdo->query('SELECT id, matricula, nombre, tecnico_id FROM tec_vehiculos')->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $vehiculos[(int) $v['id']] = $v;
        }
    } catch (Throwable $e) {
    }
    $vehPorTec = [];
    foreach ($vehiculos as $v) {
        if ((int) $v['tecnico_id'] > 0) {
            $vehPorTec[(int) $v['tecnico_id']] = $v;
        }
    }
    $userIds = array_values(array_filter(array_map(static fn($t) => (int) $t['user_id'], $tecs)));
    $fich = tec_fichador_estado_hoy($pdo, $userIds, $fecha);

    // Posición: hoy = última conocida; otro día = último ping de ese día.
    $posDia = [];
    if (!$esHoy) {
        $st = $pdo->prepare('SELECT tecnico_id, ts, lat, lng, fuente FROM tec_posiciones WHERE ts >= :d1 AND ts <= :d2 ORDER BY ts ASC');
        $st->execute([':d1' => $fecha . ' 00:00:00', ':d2' => $fecha . ' 23:59:59']);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $posDia[(int) $r['tecnico_id']] = $r;
        }
    }
    $caduca = max(5, (int) tec_ajuste($pdo, 'posicion_caduca_min', '90'));
    $ahoraTs = (new DateTimeImmutable('now', tec_tz()))->getTimestamp();

    // Órdenes del día.
    $fo = ['desde' => $fecha, 'hasta' => $fecha, 'linea' => $f['linea'], 'operadora_id' => $f['operadora_id'], 'comercializadora_id' => $f['comercializadora_id'],
        'zona_id' => $f['zona_id'], 'orden' => 'franja', 'estado' => '', 'q' => '', 'tipo' => ''];
    $ordenes = tec_fib_buscar($pdo, $fo, 0)['filas'];
    $estados = tec_estados_orden();
    $porTec = [];
    $outOrd = [];
    $cambios = [];
    $k = ['total' => 0, 'realizadas' => 0, 'cerradas' => 0, 'en_curso' => 0, 'pendientes' => 0, 'incidencias' => 0, 'sin_tecnico' => 0];
    foreach ($ordenes as $o) {
        $e = $estados[(string) $o['estado']] ?? ['label' => $o['estado'], 'color' => '#64748b', 'cerrada' => false, 'tone' => 'neutral'];
        $tid = (int) $o['tecnico_id'];
        $k['total']++;
        if (in_array($o['estado'], ['realizado', 'certificada'], true)) {
            $k['realizadas']++;
        } elseif (in_array($o['estado'], ['ausente', 'cancelada'], true)) {
            $k['incidencias']++;
        } elseif ($o['estado'] === 'en_curso') {
            $k['en_curso']++;
        } else {
            $k['pendientes']++;
        }
        if ($e['cerrada']) {
            $k['cerradas']++;
        }
        if ($tid <= 0) {
            $k['sin_tecnico']++;
        }
        $porTec[$tid]['total'] = ($porTec[$tid]['total'] ?? 0) + 1;
        $porTec[$tid]['cerradas'] = ($porTec[$tid]['cerradas'] ?? 0) + ($e['cerrada'] ? 1 : 0);
        $porTec[$tid]['en_curso'] = ($porTec[$tid]['en_curso'] ?? 0) + ($o['estado'] === 'en_curso' ? 1 : 0);
        $lat = $o['lat'] !== null ? (float) $o['lat'] : null;
        $lng = $o['lng'] !== null ? (float) $o['lng'] : null;
        $aprox = false;
        if (($lat === null || $lng === null) && $o['z_lat'] !== null && $o['z_lng'] !== null) {
            [$dj, $dk] = tec_fib_jitter((int) $o['id']);
            $lat = (float) $o['z_lat'] + $dj;
            $lng = (float) $o['z_lng'] + $dk;
            $aprox = true;
        }
        $upd = (string) ($o['updated_at'] ?? '');
        if ($since !== '' && $upd !== '' && $upd > $since) {
            $cambios[] = (int) $o['id'];
        }
        $outOrd[] = [
            'id' => (int) $o['id'],
            'codigo' => (string) $o['codigo_externo'],
            'tecnico_id' => $tid ?: null,
            'tecnico' => trim((string) $o['t_nombre'] . ' ' . (string) $o['t_apellidos']),
            'estado' => (string) $o['estado'],
            'estado_label' => (string) $e['label'],
            'estado_tone' => (string) ($e['tone'] ?? 'neutral'),
            'estado_color' => (string) $e['color'],
            'cerrada' => (bool) $e['cerrada'],
            'cerrada_at' => $o['cerrada_at'] ? substr((string) $o['cerrada_at'], 11, 5) : '',
            'franja' => tec_fib_franja($o['franja_inicio'], $o['franja_fin']),
            'marca' => (string) ($o['marca'] ?: ($o['c_nombre'] ?? '')),
            'marca_color' => tec_fib_color($o['c_color'] ?? '', '#475569'),
            'marca_texto' => tec_fib_color($o['c_color_texto'] ?? '', '#ffffff'),
            'marca_legible' => tec_fib_color_legible($o['c_color'] ?? ''),
            'operadora' => (string) ($o['op_nombre'] ?? ''),
            'cliente' => (string) ($o['cliente_nombre'] ?? ''),
            'direccion' => (string) ($o['direccion'] ?? ''),
            'cp' => (string) ($o['codigo_postal'] ?? ''),
            'poblacion' => (string) ($o['poblacion'] ?? ''),
            'telefono' => (string) ($o['telefono'] ?? ''),
            'tipo' => (string) ($o['tipo_trabajo'] ?? ''),
            'zona_id' => (int) $o['zona_id'] ?: null,
            'lat' => $lat,
            'lng' => $lng,
            'aprox' => $aprox,
            'upd' => $upd,
        ];
    }

    // Puntos del día por técnico.
    $puntos = [];
    $st = $pdo->prepare("SELECT tecnico_id, SUM(puntos) AS p FROM tec_produccion WHERE fecha = :f AND estado <> 'rechazado' GROUP BY tecnico_id");
    $st->execute([':f' => $fecha]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $puntos[(int) $r['tecnico_id']] = (float) $r['p'];
    }
    $objDef = (float) str_replace(',', '.', tec_ajuste($pdo, 'puntos_objetivo_dia', '0'));

    $outTec = [];
    $fichados = 0;
    foreach ($tecs as $id => $t) {
        if (isset($tecsZona) && !isset($tecsZona[$id]) && empty($porTec[$id])) {
            continue;
        }
        $fi = $fich[(int) $t['user_id']] ?? ['estado' => 'sin_fichar', 'label' => (int) $t['user_id'] > 0 ? 'Sin fichar' : 'Sin usuario CRM', 'tone' => 'neutral', 'entrada' => null];
        if (in_array($fi['estado'], ['trabajando', 'pausa', 'fuera'], true)) {
            $fichados++;
        }
        if ($esHoy) {
            $plat = $t['last_lat'] !== null ? (float) $t['last_lat'] : null;
            $plng = $t['last_lng'] !== null ? (float) $t['last_lng'] : null;
            $pat = (string) ($t['last_pos_at'] ?? '');
            $pfu = (string) ($t['last_pos_fuente'] ?? '');
        } else {
            $pp = $posDia[(int) $id] ?? null;
            $plat = $pp ? (float) $pp['lat'] : null;
            $plng = $pp ? (float) $pp['lng'] : null;
            $pat = $pp ? (string) $pp['ts'] : '';
            $pfu = $pp ? (string) $pp['fuente'] : '';
        }
        $antig = null;
        if ($pat !== '') {
            $antig = (int) floor(($ahoraTs - (new DateTimeImmutable($pat, tec_tz()))->getTimestamp()) / 60);
        }
        $z = $zonas[(int) $t['zona_id']] ?? null;
        $veh = $vehiculos[(int) $t['vehiculo_id']] ?? ($vehPorTec[(int) $id] ?? null);
        $obj = $t['objetivo_puntos_dia'] !== null && (float) $t['objetivo_puntos_dia'] > 0 ? (float) $t['objetivo_puntos_dia'] : $objDef;
        $tot = (int) ($porTec[$id]['total'] ?? 0);
        $cer = (int) ($porTec[$id]['cerradas'] ?? 0);
        $outTec[] = [
            'id' => (int) $id,
            'nombre' => tec_tecnico_nombre($t),
            'corto' => trim((string) $t['nombre'] . ' ' . mb_substr((string) $t['apellidos'], 0, 1) . ((string) $t['apellidos'] !== '' ? '.' : '')),
            'iniciales' => tec_fib_iniciales((string) $t['nombre'], (string) $t['apellidos']),
            'codigo' => (string) ($t['codigo'] ?? ''),
            'color' => tec_fib_color($t['color'] ?? '', '#2563eb'),
            'telefono' => (string) ($t['telefono'] ?? ''),
            'estado_tecnico' => (string) $t['estado'],
            'zona_id' => (int) $t['zona_id'] ?: null,
            'zona' => $z ? (string) $z['nombre'] : '',
            'zona_color' => $z ? tec_fib_color($z['color'] ?? '', '#94a3b8') : '#94a3b8',
            'vehiculo' => $veh ? trim((string) ($veh['nombre'] ?: '') . ' ' . (string) $veh['matricula']) : '',
            'fichaje' => [
                'estado' => (string) $fi['estado'], 'label' => (string) $fi['label'], 'tone' => (string) $fi['tone'],
                'entrada' => !empty($fi['entrada']) ? substr((string) $fi['entrada'], 11, 5) : '',
            ],
            'lat' => $plat,
            'lng' => $plng,
            'pos_at' => $pat !== '' ? substr($pat, 11, 5) : '',
            'pos_fecha' => $pat !== '' ? tec_fecha_humana(substr($pat, 0, 10)) : '',
            'pos_fuente' => $pfu,
            'pos_min' => $antig,
            'pos_antigua' => $antig === null || $antig > $caduca,
            'total' => $tot,
            'cerradas' => $cer,
            'en_curso' => (int) ($porTec[$id]['en_curso'] ?? 0),
            'progreso' => $tot > 0 ? (int) round($cer * 100 / $tot) : 0,
            'puntos' => round($puntos[$id] ?? 0.0, 2),
            'objetivo' => $obj,
        ];
    }
    usort($outTec, static function ($a, $b) {
        $orden = ['trabajando' => 0, 'pausa' => 1, 'fuera' => 2, 'sin_fichar' => 3];
        return [($orden[$a['fichaje']['estado']] ?? 4), $a['nombre']] <=> [($orden[$b['fichaje']['estado']] ?? 4), $b['nombre']];
    });

    // Feed de cierres (últimos 15 del día).
    $feed = [];
    $cerr = array_filter($outOrd, static fn($o) => $o['cerrada'] && $o['cerrada_at'] !== '');
    usort($cerr, static fn($a, $b) => strcmp($b['cerrada_at'] . $b['upd'], $a['cerrada_at'] . $a['upd']));
    foreach (array_slice($cerr, 0, 15) as $o) {
        $feed[] = ['id' => $o['id'], 'hora' => $o['cerrada_at'], 'tecnico' => $o['tecnico'] ?: 'Sin técnico', 'codigo' => $o['codigo'], 'marca' => $o['marca'],
            'marca_color' => $o['marca_color'], 'marca_texto' => $o['marca_texto'], 'estado_label' => $o['estado_label'], 'estado_tone' => $o['estado_tone'], 'tipo' => $o['tipo']];
    }

    $outZonas = [];
    foreach ($zonas as $z) {
        if ($z['centro_lat'] === null || $z['centro_lng'] === null) {
            continue;
        }
        // Radio: dispersión de las órdenes de la zona (entre 2 y 9 km).
        $max = 0.0;
        foreach ($outOrd as $o) {
            if ((int) $o['zona_id'] === (int) $z['id'] && $o['lat'] !== null && !$o['aprox']) {
                $max = max($max, tec_fib_distancia_m((float) $z['centro_lat'], (float) $z['centro_lng'], (float) $o['lat'], (float) $o['lng']));
            }
        }
        $outZonas[] = ['id' => (int) $z['id'], 'nombre' => (string) $z['nombre'], 'color' => tec_fib_color($z['color'] ?? '', '#94a3b8'),
            'lat' => (float) $z['centro_lat'], 'lng' => (float) $z['centro_lng'], 'radio' => (int) min(9000, max(2000, $max * 1.15)), 'activa' => (int) $z['activo'] === 1];
    }

    return [
        'ok' => true,
        'ahora' => tec_now(),
        'hora' => substr(tec_now(), 11, 5),
        'fecha' => $fecha,
        'fecha_humana' => tec_dia_semana($fecha) . ' ' . tec_fecha_humana($fecha),
        'es_hoy' => $esHoy,
        'caduca_min' => $caduca,
        'tecnicos' => $outTec,
        'ordenes' => $outOrd,
        'kpis' => $k + [
            'tecnicos' => count($outTec),
            'fichados' => $fichados,
            'cumplimiento' => $k['total'] > 0 ? (int) round($k['realizadas'] * 100 / $k['total']) : 0,
        ],
        'feed' => $feed,
        'cambios' => $cambios,
        'zonas' => $outZonas,
    ];
}

/** Distancia haversine en metros. */
function tec_fib_distancia_m(float $la1, float $lo1, float $la2, float $lo2): float
{
    $r = 6371000.0;
    $p1 = deg2rad($la1);
    $p2 = deg2rad($la2);
    $dp = deg2rad($la2 - $la1);
    $dl = deg2rad($lo2 - $lo1);
    $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($a)));
}
