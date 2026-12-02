<?php
/**
 * Grupo Huerta ERP · Administración (RRHH → NÓMINAS → PRL/EPI).
 *
 * Capa de dominio de las vistas `hue_rrhh` y `hue_nominas` (portada de recursos_humanos al
 * modelo del fork). El maestro de personas es `hue_trabajadores`; los datos laborales que esa
 * tabla no tiene (DNI, contrato, prueba, nacimiento, línea de los no técnicos) viven en
 * `hue_rrhh_fichas` (1:1). Los técnicos de campo enlazan por `tec_tecnicos.trabajador_id`.
 *
 * API pública para otros agentes (dashboard gerencial, contabilidad, rentabilidad):
 *
 *   hue_nominas_coste(PDO $pdo, string $desde, string $hasta): array
 *       Coste empresa REAL de personal según nóminas registradas, en céntimos.
 *       $desde/$hasta: 'YYYY-MM' o 'YYYY-MM-DD' (se usa el mes; rango inclusivo).
 *       Devuelve [trabajador_id => ['YYYY-MM' => coste_empresa_cents]] (suma de todas las
 *       nóminas del mes: mensual + paga extra + finiquito + atrasos). Meses sin nómina no aparecen.
 *
 *   hue_nomina_coste_tecnico(PDO $pdo, int $tecnicoId, string $periodo): ?int
 *       Coste empresa (céntimos) del técnico `tec_tecnicos.id` en el mes 'YYYY-MM' vía
 *       tec_tecnicos.trabajador_id. null si el técnico no está enlazado a un trabajador o no
 *       hay nómina registrada ese mes (el llamante decide el respaldo: coste_mensual_cents…).
 *
 *   hue_nominas_coste_lineas(PDO $pdo, string $desde, string $hasta): array
 *       ['fibra'|'reformas'|'ambas'|'oficina' => ['YYYY-MM' => cents]] (línea del trabajador).
 *
 * Todo SQL es portable SQLite/MySQL (placeholders únicos, fechas calculadas en PHP).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/tec_lib.php';
require_once __DIR__ . '/tec_fichador.php';
require_once __DIR__ . '/tec_import.php'; // tec_norm()

/* ───────────────────────── Catálogos ───────────────────────── */

/** Líneas / centros de coste de personal. */
function hue_admin_lineas(): array
{
    return [
        'fibra'    => ['label' => 'Fibra',            'color' => 'sky'],
        'reformas' => ['label' => 'Reformas',         'color' => 'amber'],
        'ambas'    => ['label' => 'Fibra y reformas', 'color' => 'violet'],
        'oficina'  => ['label' => 'Oficina',          'color' => 'slate'],
    ];
}

function hue_admin_tipos_contrato(): array
{
    return [
        'indefinido'       => ['label' => 'Indefinido',       'color' => 'emerald'],
        'temporal'         => ['label' => 'Temporal',         'color' => 'amber'],
        'fijo_discontinuo' => ['label' => 'Fijo discontinuo', 'color' => 'sky'],
        'practicas'        => ['label' => 'Prácticas',        'color' => 'indigo'],
        'formacion'        => ['label' => 'Formación',        'color' => 'violet'],
        'otro'             => ['label' => 'Otro',             'color' => 'slate'],
    ];
}

function hue_admin_jornadas(): array
{
    return ['completa' => 'Completa', 'parcial' => 'Parcial'];
}

function hue_admin_tipos_documento(): array
{
    return [
        'contrato'    => ['label' => 'Contrato',    'color' => 'indigo',  'icon' => 'file-signature'],
        'nomina'      => ['label' => 'Nómina',      'color' => 'emerald', 'icon' => 'receipt-euro'],
        'dni'         => ['label' => 'DNI / NIE',   'color' => 'sky',     'icon' => 'id-card'],
        'certificado' => ['label' => 'Certificado', 'color' => 'violet',  'icon' => 'award'],
        'prl'         => ['label' => 'PRL',         'color' => 'amber',   'icon' => 'hard-hat'],
        'otro'        => ['label' => 'Otro',        'color' => 'slate',   'icon' => 'file'],
    ];
}

function hue_admin_tipos_nomina(): array
{
    return [
        'mensual'   => ['label' => 'Mensual',    'color' => 'slate'],
        'extra'     => ['label' => 'Paga extra', 'color' => 'sky'],
        'finiquito' => ['label' => 'Finiquito',  'color' => 'rose'],
        'atrasos'   => ['label' => 'Atrasos',    'color' => 'amber'],
    ];
}

function hue_admin_estados_objetivo(): array
{
    return [
        'cumplido'    => ['label' => 'Cumplido',    'color' => 'emerald'],
        'parcial'     => ['label' => 'Parcial',     'color' => 'amber'],
        'no_cumplido' => ['label' => 'No cumplido', 'color' => 'rose'],
    ];
}

/** MIME admitidos para documentos de RRHH y PDFs de nómina. */
function hue_admin_mimes_documento(): array
{
    return ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'];
}

/* ───────────────────────── Respuestas de acción ───────────────────────── */

/** Respuesta OK de acción (message para el core/tec*, msg para huePost del fork). */
function hue_admin_ok(string $msg, array $extra = []): array
{
    return ['ok' => true, 'message' => $msg, 'msg' => $msg, 'type' => 'success'] + $extra;
}

/** Respuesta de error controlado; $errors = [campo => texto] para pintar inline. */
function hue_admin_err(string $msg, array $errors = []): array
{
    $r = ['ok' => false, 'error' => $msg, 'msg' => $msg, 'type' => 'error'];
    if ($errors) {
        $r['errors'] = $errors;
    }
    return $r;
}

/** Fecha opcional → 'Y-m-d' o null (acepta dd/mm/aaaa). MySQL no admite '' en DATE. */
function hue_admin_fecha(mixed $v): ?string
{
    $d = tec_date((string) $v);
    return $d === '' ? null : $d;
}

/** Periodo 'YYYY-MM' estricto o null. Acepta 'MM/YYYY' y 'YYYY/MM'. */
function hue_admin_periodo(mixed $v): ?string
{
    $v = trim((string) $v);
    if (preg_match('/^(\d{4})[-\/](\d{1,2})(?:[-\/]\d{1,2})?$/', $v, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
        return sprintf('%04d-%02d', (int) $m[1], (int) $m[2]);
    }
    if (preg_match('/^(\d{1,2})[-\/](\d{4})$/', $v, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
        return sprintf('%04d-%02d', (int) $m[2], (int) $m[1]);
    }
    return null;
}

/** 'YYYY-MM' → 'sep 2026'. */
function hue_admin_mes_label(string $periodo, bool $corto = true): string
{
    $meses = $corto
        ? ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic']
        : ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $m = (int) substr($periodo, 5, 2);
    return ($meses[$m] ?? $periodo) . ' ' . substr($periodo, 0, 4);
}

/** DNI/NIE normalizado para emparejar (mayúsculas, sin separadores). */
function hue_admin_norm_dni(string $dni): string
{
    return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $dni));
}

/** ¿Están creadas las tablas de administración? */
function hue_admin_schema_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT 1 FROM hue_nominas WHERE 1=0');
        $pdo->query('SELECT 1 FROM hue_rrhh_fichas WHERE 1=0');
        $pdo->query('SELECT 1 FROM hue_trabajadores WHERE 1=0');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/* ───────────────────────── Trabajadores (vista unificada) ───────────────────────── */

/**
 * Plantilla unificada: hue_trabajadores + hue_rrhh_fichas + tec_tecnicos (si enlazado).
 * @return array<int, array<string,mixed>> por trabajador_id, ordenado por nombre. Claves:
 *   id, nombre, estado, categoria, telefono, email, coste_hora, user_id, tecnico_id, dni, linea,
 *   fecha_alta, fecha_baja, fecha_nacimiento, tipo_contrato, jornada, fecha_fin_contrato,
 *   fecha_fin_prueba, puesto, num_ss, motivo_baja, ficha (array|null), tecnico (array|null)
 */
function hue_admin_trabajadores(PDO $pdo, bool $soloActivos = false, bool $refrescar = false): array
{
    static $cache = [];
    $k = spl_object_id($pdo);
    if ($refrescar || !isset($cache[$k])) {
        $out = [];
        try {
            $rows = $pdo->query('SELECT * FROM hue_trabajadores ORDER BY nombre, id')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $rows = [];
        }
        $fichas = [];
        try {
            foreach ($pdo->query('SELECT * FROM hue_rrhh_fichas')->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $fichas[(int) $f['trabajador_id']] = $f;
            }
        } catch (Throwable $e) {
        }
        $tecs = [];
        try {
            foreach ($pdo->query('SELECT id, trabajador_id, user_id, dni, linea, centro, fecha_alta, fecha_baja, tipo_contrato, estado, coste_mensual_cents FROM tec_tecnicos WHERE trabajador_id IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $t) {
                $tecs[(int) $t['trabajador_id']] = $t;
            }
        } catch (Throwable $e) {
        }
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $f = $fichas[$id] ?? null;
            $t = $tecs[$id] ?? null;
            $linea = $t ? (string) ($t['linea'] ?: 'fibra') : (string) (($f['linea'] ?? '') ?: 'oficina');
            if (!isset(hue_admin_lineas()[$linea])) {
                $linea = 'oficina';
            }
            $out[$id] = [
                'id' => $id,
                'nombre' => (string) $r['nombre'],
                'estado' => (string) ($r['estado'] ?? 'activo'),
                'categoria' => (string) ($r['categoria'] ?? ''),
                'telefono' => (string) ($r['telefono'] ?? ''),
                'email' => (string) ($r['email'] ?? ''),
                'coste_hora' => (float) ($r['coste_hora'] ?? 0),
                'user_id' => (int) (($r['user_id'] ?? 0) ?: ($t['user_id'] ?? 0)),
                'tecnico_id' => $t ? (int) $t['id'] : 0,
                'dni' => (string) (($f['dni'] ?? '') ?: ($t['dni'] ?? '')),
                'linea' => $linea,
                'fecha_alta' => (string) (($r['fecha_alta'] ?? '') ?: ($t['fecha_alta'] ?? '')),
                'fecha_baja' => (string) (($f['fecha_baja'] ?? '') ?: ($t['fecha_baja'] ?? '')),
                'fecha_nacimiento' => (string) ($f['fecha_nacimiento'] ?? ''),
                'tipo_contrato' => (string) ($f['tipo_contrato'] ?? ''),
                'jornada' => (string) ($f['jornada'] ?? ''),
                'fecha_fin_contrato' => (string) ($f['fecha_fin_contrato'] ?? ''),
                'fecha_fin_prueba' => (string) ($f['fecha_fin_prueba'] ?? ''),
                'puesto' => (string) (($f['puesto'] ?? '') ?: ($r['categoria'] ?? '')),
                'num_ss' => (string) ($f['num_ss'] ?? ''),
                'motivo_baja' => (string) ($f['motivo_baja'] ?? ''),
                'ficha' => $f,
                'tecnico' => $t,
            ];
        }
        uasort($out, static fn($a, $b) => strcmp(tec_norm($a['nombre']), tec_norm($b['nombre'])));
        $cache[$k] = $out;
    }
    if (!$soloActivos) {
        return $cache[$k];
    }
    return array_filter($cache[$k], static fn($t) => $t['estado'] === 'activo');
}

/** Un trabajador de la plantilla unificada o null. */
function hue_admin_trabajador(PDO $pdo, int $id): ?array
{
    return hue_admin_trabajadores($pdo)[$id] ?? null;
}

/** [id => nombre] para selects. */
function hue_admin_trabajadores_opciones(PDO $pdo, bool $soloActivos = false): array
{
    $o = [];
    foreach (hue_admin_trabajadores($pdo, $soloActivos) as $t) {
        $o[$t['id']] = $t['nombre'] . ($t['estado'] !== 'activo' ? ' (' . $t['estado'] . ')' : '');
    }
    return $o;
}

/**
 * Empareja una fila de la gestoría con un trabajador: primero por DNI/NIE normalizado,
 * después por nombre normalizado exacto y, si no, por nombre que contenga todas las palabras
 * (solo si hay un único candidato). Devuelve trabajador_id o null.
 */
function hue_admin_emparejar(array $trabajadores, string $dni, string $nombre): ?int
{
    $dn = hue_admin_norm_dni($dni);
    if ($dn !== '') {
        foreach ($trabajadores as $t) {
            if ($t['dni'] !== '' && hue_admin_norm_dni($t['dni']) === $dn) {
                return (int) $t['id'];
            }
        }
    }
    $nn = tec_norm($nombre);
    if ($nn === '') {
        return null;
    }
    foreach ($trabajadores as $t) {
        if (tec_norm($t['nombre']) === $nn) {
            return (int) $t['id'];
        }
    }
    // "APELLIDOS, NOMBRE" de la gestoría vs "Nombre Apellidos" del ERP: por palabras
    $pal = array_values(array_filter(explode(' ', $nn), static fn($p) => strlen($p) > 1));
    $cands = [];
    foreach ($trabajadores as $t) {
        $tn = ' ' . tec_norm($t['nombre']) . ' ';
        $tp = array_values(array_filter(explode(' ', trim($tn)), static fn($p) => strlen($p) > 1));
        $todas = true;
        foreach ($tp as $p) {
            if (!in_array($p, $pal, true)) {
                $todas = false;
                break;
            }
        }
        if ($todas && count($tp) >= 2) {
            $cands[] = (int) $t['id'];
        }
    }
    return count($cands) === 1 ? $cands[0] : null;
}

/* ───────────────────────── Nóminas: coste real ───────────────────────── */

/** Coste empresa = bruto (total devengado, incluye horas extra y dietas) + SS empresa + otros costes. */
function hue_nomina_calcular_coste(int $brutoCents, int $ssEmpresaCents, int $otrosCents): int
{
    return $brutoCents + $ssEmpresaCents + $otrosCents;
}

/** Normaliza el rango de meses de las funciones de coste. @return array{0:string,1:string} */
function hue_nominas_rango(string $desde, string $hasta): array
{
    $d = hue_admin_periodo(substr(trim($desde), 0, 7)) ?? '0000-01';
    $h = hue_admin_periodo(substr(trim($hasta), 0, 7)) ?? '9999-12';
    return $d <= $h ? [$d, $h] : [$h, $d];
}

/**
 * Coste empresa real por trabajador y mes (céntimos) según hue_nominas.
 * @return array<int, array<string,int>> [trabajador_id => ['YYYY-MM' => coste_empresa_cents]]
 */
function hue_nominas_coste(PDO $pdo, string $desde, string $hasta): array
{
    [$d, $h] = hue_nominas_rango($desde, $hasta);
    $out = [];
    try {
        $st = $pdo->prepare('SELECT trabajador_id, periodo, SUM(coste_empresa_cents) AS c FROM hue_nominas
            WHERE periodo >= :d1 AND periodo <= :h1 GROUP BY trabajador_id, periodo ORDER BY trabajador_id, periodo');
        $st->execute([':d1' => $d, ':h1' => $h]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['trabajador_id']][(string) $r['periodo']] = (int) $r['c'];
        }
    } catch (Throwable $e) {
        error_log('[huerta_erp] hue_nominas_coste: ' . $e->getMessage());
    }
    return $out;
}

/**
 * Coste empresa (céntimos) del técnico en el mes, vía tec_tecnicos.trabajador_id.
 * null si no está enlazado o no hay nómina de ese mes.
 */
function hue_nomina_coste_tecnico(PDO $pdo, int $tecnicoId, string $periodo): ?int
{
    $per = hue_admin_periodo($periodo);
    if ($per === null || $tecnicoId <= 0) {
        return null;
    }
    try {
        $st = $pdo->prepare('SELECT trabajador_id FROM tec_tecnicos WHERE id = :id');
        $st->execute([':id' => $tecnicoId]);
        $tid = (int) $st->fetchColumn();
        if ($tid <= 0) {
            return null;
        }
        $st = $pdo->prepare('SELECT COUNT(*) AS n, SUM(coste_empresa_cents) AS c FROM hue_nominas WHERE trabajador_id = :t AND periodo = :p');
        $st->execute([':t' => $tid, ':p' => $per]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return ($r && (int) $r['n'] > 0) ? (int) $r['c'] : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Coste empresa por línea (fibra/reformas/ambas/oficina) y mes.
 * @return array<string, array<string,int>>
 */
function hue_nominas_coste_lineas(PDO $pdo, string $desde, string $hasta): array
{
    $trab = hue_admin_trabajadores($pdo);
    $out = [];
    foreach (hue_nominas_coste($pdo, $desde, $hasta) as $tid => $meses) {
        $linea = $trab[$tid]['linea'] ?? 'oficina';
        foreach ($meses as $per => $c) {
            $out[$linea][$per] = ($out[$linea][$per] ?? 0) + $c;
        }
    }
    return $out;
}

/** Lista de meses 'YYYY-MM' entre dos periodos (inclusive). */
function hue_admin_meses(string $desde, string $hasta): array
{
    [$d, $h] = hue_nominas_rango($desde, $hasta);
    $out = [];
    $cur = DateTimeImmutable::createFromFormat('!Y-m-d', $d . '-01');
    $fin = DateTimeImmutable::createFromFormat('!Y-m-d', $h . '-01');
    if (!$cur || !$fin) {
        return [];
    }
    for ($i = 0; $cur <= $fin && $i < 240; $i++) {
        $out[] = $cur->format('Y-m');
        $cur = $cur->modify('+1 month');
    }
    return $out;
}

/* ───────────────────────── RRHH: alertas, ausencias, horas ───────────────────────── */

/**
 * Alertas de RRHH de la plantilla activa.
 * @return list<array{tipo:string,nivel:string,trabajador_id:int,nombre:string,texto:string,fecha:string}>
 *   tipo: contrato|prueba|documento|prl|epi · nivel: danger|warning|info
 */
function hue_rrhh_alertas(PDO $pdo, int $diasContrato = 30, int $diasPrueba = 15, int $diasCaducidad = 30): array
{
    $hoy = tec_today();
    $limC = date('Y-m-d', strtotime($hoy . ' +' . $diasContrato . ' days'));
    $limP = date('Y-m-d', strtotime($hoy . ' +' . $diasPrueba . ' days'));
    $limD = date('Y-m-d', strtotime($hoy . ' +' . $diasCaducidad . ' days'));
    $trab = hue_admin_trabajadores($pdo, true);
    $al = [];
    foreach ($trab as $t) {
        $fc = $t['fecha_fin_contrato'];
        if ($fc !== '' && $fc <= $limC) {
            $al[] = ['tipo' => 'contrato', 'nivel' => $fc < $hoy ? 'danger' : 'warning', 'trabajador_id' => $t['id'], 'nombre' => $t['nombre'],
                'texto' => ($fc < $hoy ? 'Contrato vencido el ' : 'Contrato vence el ') . tec_fecha_humana($fc), 'fecha' => $fc];
        }
        $fp = $t['fecha_fin_prueba'];
        if ($fp !== '' && $fp >= $hoy && $fp <= $limP) {
            $al[] = ['tipo' => 'prueba', 'nivel' => 'info', 'trabajador_id' => $t['id'], 'nombre' => $t['nombre'],
                'texto' => 'Fin del periodo de prueba el ' . tec_fecha_humana($fp), 'fecha' => $fp];
        }
    }
    // Documentos con caducidad
    try {
        $st = $pdo->prepare('SELECT trabajador_id, nombre, tipo, fecha_caducidad FROM hue_rrhh_documentos
            WHERE fecha_caducidad IS NOT NULL AND fecha_caducidad <= :l1 ORDER BY fecha_caducidad');
        $st->execute([':l1' => $limD]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $tid = (int) $r['trabajador_id'];
            if (!isset($trab[$tid])) {
                continue;
            }
            $f = substr((string) $r['fecha_caducidad'], 0, 10);
            $al[] = ['tipo' => 'documento', 'nivel' => $f < $hoy ? 'danger' : 'warning', 'trabajador_id' => $tid, 'nombre' => $trab[$tid]['nombre'],
                'texto' => ($f < $hoy ? 'Documento caducado: ' : 'Documento caduca: ') . $r['nombre'] . ' (' . tec_fecha_humana($f) . ')', 'fecha' => $f];
        }
    } catch (Throwable $e) {
    }
    // Formación PRL (fork)
    foreach (hue_rrhh_prl_caducidades($pdo, $diasCaducidad) as $r) {
        if (!isset($trab[$r['trabajador_id']])) {
            continue;
        }
        $al[] = ['tipo' => $r['tipo'], 'nivel' => $r['fecha'] < $hoy ? 'danger' : 'warning', 'trabajador_id' => $r['trabajador_id'], 'nombre' => $r['nombre'],
            'texto' => ($r['fecha'] < $hoy ? 'Caducado: ' : 'Caduca: ') . $r['concepto'] . ' (' . tec_fecha_humana($r['fecha']) . ')', 'fecha' => $r['fecha']];
    }
    usort($al, static function ($a, $b) {
        $o = ['danger' => 0, 'warning' => 1, 'info' => 2];
        return [$o[$a['nivel']] ?? 3, $a['fecha']] <=> [$o[$b['nivel']] ?? 3, $b['fecha']];
    });
    return $al;
}

/**
 * Formación PRL (hue_prl) y EPIs entregados con caducidad (tec_asignaciones de artículos
 * categoría epi) caducados o que caducan en ≤ $dias.
 * @return list<array{tipo:string,trabajador_id:int,tecnico_id:int,nombre:string,concepto:string,fecha:string}>
 */
function hue_rrhh_prl_caducidades(PDO $pdo, int $dias = 30): array
{
    $lim = date('Y-m-d', strtotime(tec_today() . ' +' . $dias . ' days'));
    $out = [];
    try {
        $st = $pdo->prepare("SELECT r.trabajador_id, r.formacion, r.fecha_caducidad, t.nombre FROM hue_prl r
            JOIN hue_trabajadores t ON t.id = r.trabajador_id
            WHERE r.fecha_caducidad IS NOT NULL AND r.fecha_caducidad <> '' AND r.fecha_caducidad <= :l1 ORDER BY r.fecha_caducidad");
        $st->execute([':l1' => $lim]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[] = ['tipo' => 'prl', 'trabajador_id' => (int) $r['trabajador_id'], 'tecnico_id' => 0, 'nombre' => (string) $r['nombre'],
                'concepto' => 'Formación PRL «' . $r['formacion'] . '»', 'fecha' => substr((string) $r['fecha_caducidad'], 0, 10)];
        }
    } catch (Throwable $e) {
    }
    try {
        $st = $pdo->prepare("SELECT s.tecnico_id, s.fecha_caducidad, a.nombre AS articulo, te.trabajador_id, te.nombre, te.apellidos FROM tec_asignaciones s
            JOIN tec_articulos a ON a.id = s.articulo_id
            JOIN tec_tecnicos te ON te.id = s.tecnico_id
            WHERE a.categoria = :c1 AND s.estado = :e1 AND s.fecha_caducidad IS NOT NULL AND s.fecha_caducidad <= :l1 ORDER BY s.fecha_caducidad");
        $st->execute([':c1' => 'epi', ':e1' => 'entregado', ':l1' => $lim]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[] = ['tipo' => 'epi', 'trabajador_id' => (int) $r['trabajador_id'], 'tecnico_id' => (int) $r['tecnico_id'],
                'nombre' => trim($r['nombre'] . ' ' . $r['apellidos']), 'concepto' => 'EPI «' . $r['articulo'] . '»',
                'fecha' => substr((string) $r['fecha_caducidad'], 0, 10)];
        }
    } catch (Throwable $e) {
    }
    usort($out, static fn($a, $b) => strcmp($a['fecha'], $b['fecha']));
    return $out;
}

/**
 * Trabajadores ausentes en una fecha: ausencias del fork (hue_ausencias) + ausencias del
 * fichador del core (time_clock_absences, por user_id). Sin duplicados por trabajador.
 * @return list<array{trabajador_id:int,nombre:string,tipo:string,desde:string,hasta:string,fuente:string}>
 */
function hue_rrhh_ausentes(PDO $pdo, ?string $fecha = null): array
{
    $fecha = $fecha ?: tec_today();
    $trab = hue_admin_trabajadores($pdo);
    $out = [];
    try {
        $st = $pdo->prepare('SELECT trabajador_id, tipo, fecha_inicio, fecha_fin FROM hue_ausencias WHERE fecha_inicio <= :f1 AND fecha_fin >= :f2');
        $st->execute([':f1' => $fecha, ':f2' => $fecha]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $tid = (int) $r['trabajador_id'];
            $out[$tid] = ['trabajador_id' => $tid, 'nombre' => $trab[$tid]['nombre'] ?? ('#' . $tid), 'tipo' => (string) $r['tipo'],
                'desde' => (string) $r['fecha_inicio'], 'hasta' => (string) $r['fecha_fin'], 'fuente' => 'rrhh'];
        }
    } catch (Throwable $e) {
    }
    $porUser = [];
    foreach ($trab as $t) {
        if ($t['user_id'] > 0) {
            $porUser[$t['user_id']] = $t['id'];
        }
    }
    if ($porUser) {
        foreach (tec_fichador_ausencias($pdo, array_keys($porUser), $fecha, $fecha) as $uid => $lista) {
            $tid = $porUser[$uid] ?? 0;
            if ($tid <= 0 || isset($out[$tid]) || !$lista) {
                continue;
            }
            $a = $lista[0];
            $out[$tid] = ['trabajador_id' => $tid, 'nombre' => $trab[$tid]['nombre'], 'tipo' => $a['tipo'], 'desde' => $a['desde'],
                'hasta' => $a['hasta'], 'fuente' => 'fichador'];
        }
    }
    return array_values($out);
}

/** Etiqueta de un tipo de ausencia (fork o fichador del core). */
function hue_rrhh_tipo_ausencia_label(string $tipo): string
{
    $map = ['vacaciones' => 'Vacaciones', 'vacation' => 'Vacaciones', 'baja' => 'Baja', 'sick' => 'Baja médica', 'sick_leave' => 'Baja médica',
        'permiso' => 'Permiso', 'personal' => 'Asuntos propios', 'leave' => 'Permiso', 'other' => 'Otra'];
    return $map[strtolower($tipo)] ?? ucfirst(str_replace('_', ' ', $tipo));
}

/**
 * Minutos extra del fichador por trabajador en el rango.
 * @return array<int,int> [trabajador_id => minutos extra]
 */
function hue_rrhh_extra_minutos(PDO $pdo, string $desde, string $hasta): array
{
    $porUser = [];
    foreach (hue_admin_trabajadores($pdo) as $t) {
        if ($t['user_id'] > 0) {
            $porUser[$t['user_id']] = $t['id'];
        }
    }
    $out = [];
    if (!$porUser) {
        return $out;
    }
    foreach (tec_fichador_resumen($pdo, array_keys($porUser), $desde, $hasta) as $uid => $dias) {
        $tid = $porUser[$uid] ?? 0;
        foreach ($dias as $d) {
            $out[$tid] = ($out[$tid] ?? 0) + (int) $d['extra'];
        }
    }
    return $out;
}

/**
 * Minutos trabajados/extra del fichador agregados por mes (toda la plantilla enlazada).
 * @return array<string, array{worked:int,extra:int}>
 */
function hue_rrhh_horas_por_mes(PDO $pdo, string $desde, string $hasta): array
{
    $users = [];
    foreach (hue_admin_trabajadores($pdo) as $t) {
        if ($t['user_id'] > 0) {
            $users[] = $t['user_id'];
        }
    }
    $out = [];
    foreach (tec_fichador_resumen($pdo, $users, $desde, $hasta) as $dias) {
        foreach ($dias as $dia => $d) {
            $m = substr($dia, 0, 7);
            $out[$m]['worked'] = ($out[$m]['worked'] ?? 0) + $d['worked'];
            $out[$m]['extra'] = ($out[$m]['extra'] ?? 0) + $d['extra'];
        }
    }
    ksort($out);
    return $out;
}

/** URL de navegación a una vista del módulo (para hx-get). */
function hue_admin_url(string $view, array $params = []): string
{
    return 'router.php?' . http_build_query(['view' => $view] + $params);
}

/** Emite un fichero guardado de un área (inline para PDF/imagen) y termina. */
function hue_admin_servir_fichero(string $abs, string $nombre, string $mime): void
{
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $inline = (bool) preg_match('#^(application/pdf|image/)#', $mime);
    $nombre = str_replace(['"', "\r", "\n"], '', $nombre) ?: basename($abs);
    header('Content-Type: ' . ($mime ?: 'application/octet-stream'));
    header('Content-Length: ' . (string) filesize($abs));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nombre . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=600');
    readfile($abs);
    exit;
}

/** Insignia con tono semántico del core (success|info|warning|danger|special|neutral). Solo vistas. */
function hue_admin_badge(string $label, string $tone = 'neutral'): string
{
    $cls = function_exists('ui_badge_classes') ? ui_badge_classes($tone, 'soft', 'sm') : 'inline-flex rounded px-1.5 text-[11px]';
    return '<span class="' . s($cls) . ' inline-flex items-center whitespace-nowrap">' . s($label) . '</span>';
}

/** 193 → "193 B", 20480 → "20 KB", 3145728 → "3,0 MB". */
function hue_admin_tamano(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return tec_fmt_num($bytes / 1024, 0) . ' KB';
    }
    return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
}
