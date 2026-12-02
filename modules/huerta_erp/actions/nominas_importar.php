<?php
/**
 * Nóminas · Importador del listado de la gestoría (CSV ; o , / XLSX) con includes/tec_import.php.
 * POST multipart: fichero `fichero`, periodo (AAAA-MM por defecto si el fichero no trae columna periodo),
 * sobrescribir=1 (actualiza las nóminas ya registradas del mismo trabajador/mes/tipo; el PDF se conserva).
 * Empareja cada fila por DNI/NIE y, si no, por nombre (hue_admin_emparejar). Columnas reconocidas: ver
 * plantilla `nominas_plantilla` (DNI, Trabajador, Periodo, Tipo, Bruto/Total devengado, SS trabajador,
 * IRPF, Neto/Líquido, SS empresa, Otros costes, Coste empresa, Horas extra, Importe horas extra, Dietas).
 * Si la gestoría trae «Coste empresa» se respeta; si no, se calcula (bruto + SS empresa + otros).
 */
require_once __DIR__ . '/_guard.php';
$g = tec_action_bootstrap(['hue_nominas.gestionar'], ['POST']);
if (!$g['ok']) {
    return $g;
}
$pdo = ($pdo ?? null) instanceof PDO ? $pdo : ($GLOBALS['pdo'] ?? null);
require_once dirname(__DIR__) . '/includes/hue_admin.php';
require_once dirname(__DIR__) . '/includes/tec_import.php';
if (!$pdo instanceof PDO || !hue_admin_schema_ready($pdo)) {
    return hue_admin_err('El esquema de Administración no está instalado.');
}

$f = $_FILES['fichero'] ?? null;
if (!$f || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_file((string) ($f['tmp_name'] ?? ''))) {
    return hue_admin_err('Selecciona el fichero de la gestoría (CSV o XLSX).', ['fichero' => 'Selecciona un fichero.']);
}
if ((int) $f['size'] > 10485760) {
    return hue_admin_err('El fichero supera 10 MB.');
}
$periodoDef = hue_admin_periodo($_POST['periodo'] ?? '');
$sobrescribir = !empty($_POST['sobrescribir']);

try {
    $filas = tec_tabla_leer((string) $f['tmp_name'], (string) ($f['name'] ?? ''));
} catch (Throwable $e) {
    return hue_admin_err('No se pudo leer el fichero: ' . $e->getMessage());
}
$alias = [
    'dni' => ['dni', 'nif', 'dni nie', 'nie', 'dni nif', 'documento'],
    'nombre' => ['trabajador', 'nombre', 'empleado', 'apellidos y nombre', 'nombre y apellidos', 'apellidos nombre', 'nombre completo'],
    'periodo' => ['periodo', 'periodo aaaa mm', 'mes', 'fecha', 'periodo liquidacion'],
    'tipo' => ['tipo', 'tipo nomina', 'tipo de nomina'],
    'bruto' => ['bruto', 'total devengado', 'devengado', 'salario bruto', 'importe bruto', 'total devengos'],
    'ss_t' => ['ss trabajador', 'seg social trabajador', 'seguridad social trabajador', 'cotizacion trabajador', 'ss trab', 'cuota obrera'],
    'irpf' => ['irpf', 'retencion irpf', 'ret irpf', 'retencion'],
    'neto' => ['neto', 'liquido', 'liquido a percibir', 'liquido total', 'neto a percibir', 'total a percibir'],
    'ss_e' => ['ss empresa', 'seg social empresa', 'seguridad social empresa', 'cotizacion empresa', 'coste ss empresa', 'cuota patronal'],
    'otros' => ['otros costes', 'otros', 'otros costes empresa'],
    'coste' => ['coste empresa', 'coste total', 'coste total empresa', 'coste empresa total'],
    'hx' => ['horas extra', 'h extra', 'horas extraordinarias', 'n horas extra'],
    'hx_imp' => ['importe horas extra', 'imp horas extra', 'horas extra importe'],
    'dietas' => ['dietas', 'dietas y gastos', 'dietas desplazamiento'],
];
// Localiza la cabecera: primera fila (de las 15 primeras) con identificador (DNI o nombre) e importe (bruto o coste)
$idx = null;
$datos = [];
foreach (array_slice($filas, 0, 15, true) as $i => $fila) {
    $cand = tec_tabla_indices($fila, $alias);
    if (($cand['dni'] !== null || $cand['nombre'] !== null) && ($cand['bruto'] !== null || $cand['coste'] !== null)) {
        $idx = $cand;
        $datos = array_slice($filas, $i + 1);
        break;
    }
}
if ($idx === null) {
    return hue_admin_err('No se encontró la fila de cabecera: se esperan columnas «DNI» o «Trabajador» y «Bruto» o «Coste empresa». Descarga la plantilla.');
}
if ($idx['periodo'] === null && $periodoDef === null) {
    return hue_admin_err('El fichero no trae columna «Periodo»: indica el mes de las nóminas.', ['periodo' => 'Indica el mes (AAAA-MM).']);
}

$trabajadores = hue_admin_trabajadores($pdo);
$now = tec_now();
$uid = tec_user_id() ?: null;
$creadas = $actualizadas = $omitidas = 0;
$sinEmparejar = [];
$errores = [];
$sel = $pdo->prepare('SELECT id FROM hue_nominas WHERE trabajador_id = :t AND periodo = :p AND tipo = :ti');
$ins = $pdo->prepare("INSERT INTO hue_nominas (trabajador_id, periodo, tipo, bruto_cents, ss_trabajador_cents, irpf_cents, neto_cents, ss_empresa_cents, otros_costes_cents,
    coste_empresa_cents, horas_extra, horas_extra_cents, dietas_cents, origen, created_by, created_at, updated_at)
    VALUES (:t, :p, :ti, :b, :st, :ir, :ne, :se, :ot, :co, :hx, :hi, :di, 'importacion', :cb, :ca, :ua)");
$upd = $pdo->prepare("UPDATE hue_nominas SET bruto_cents = :b, ss_trabajador_cents = :st, irpf_cents = :ir, neto_cents = :ne, ss_empresa_cents = :se,
    otros_costes_cents = :ot, coste_empresa_cents = :co, horas_extra = :hx, horas_extra_cents = :hi, dietas_cents = :di, origen = 'importacion', updated_at = :ua WHERE id = :id");

$pdo->beginTransaction();
try {
    foreach ($datos as $n => $fila) {
        $linea = $n + 2;
        $dni = tec_celda($fila, $idx['dni']);
        $nombre = tec_celda($fila, $idx['nombre']);
        if ($dni === '' && $nombre === '') {
            continue; // fila vacía o de totales
        }
        if (preg_match('/^total/i', $nombre) && $dni === '') {
            continue;
        }
        $tid = hue_admin_emparejar($trabajadores, $dni, $nombre);
        if ($tid === null) {
            $sinEmparejar[] = trim($nombre . ($dni !== '' ? ' (' . $dni . ')' : ''));
            continue;
        }
        $perTxt = tec_celda($fila, $idx['periodo']);
        $per = $perTxt !== '' ? (hue_admin_periodo($perTxt) ?? (($d = tec_date($perTxt)) !== '' ? substr($d, 0, 7) : null)) : $periodoDef;
        if ($per === null) {
            $errores[] = 'Fila ' . $linea . ': periodo «' . $perTxt . '» no válido.';
            continue;
        }
        $tipoTxt = tec_norm(tec_celda($fila, $idx['tipo']));
        $tipo = str_contains($tipoTxt, 'finiq') ? 'finiquito' : (str_contains($tipoTxt, 'atras') ? 'atrasos' : (str_contains($tipoTxt, 'extra') || str_contains($tipoTxt, 'paga') ? 'extra' : 'mensual'));
        $b = tec_cents(tec_celda($fila, $idx['bruto']));
        $st = tec_cents(tec_celda($fila, $idx['ss_t']));
        $ir = tec_cents(tec_celda($fila, $idx['irpf']));
        $netoTxt = tec_celda($fila, $idx['neto']);
        $ne = $netoTxt !== '' ? tec_cents($netoTxt) : $b - $st - $ir;
        $se = tec_cents(tec_celda($fila, $idx['ss_e']));
        $ot = tec_cents(tec_celda($fila, $idx['otros']));
        $co = tec_cents(tec_celda($fila, $idx['coste']));
        if ($co <= 0) {
            $co = hue_nomina_calcular_coste($b, $se, $ot);
        }
        if ($b <= 0 && $co <= 0) {
            $errores[] = 'Fila ' . $linea . ' (' . $nombre . '): sin importes.';
            continue;
        }
        $vals = [':b' => $b, ':st' => $st, ':ir' => $ir, ':ne' => $ne, ':se' => $se, ':ot' => $ot, ':co' => $co,
            ':hx' => round(tec_num(tec_celda($fila, $idx['hx'])), 2), ':hi' => tec_cents(tec_celda($fila, $idx['hx_imp'])),
            ':di' => tec_cents(tec_celda($fila, $idx['dietas'])), ':ua' => $now];
        $sel->execute([':t' => $tid, ':p' => $per, ':ti' => $tipo]);
        $existe = (int) $sel->fetchColumn();
        if ($existe > 0) {
            if (!$sobrescribir) {
                $omitidas++;
                continue;
            }
            $upd->execute($vals + [':id' => $existe]);
            $actualizadas++;
        } else {
            $ins->execute($vals + [':t' => $tid, ':p' => $per, ':ti' => $tipo, ':cb' => $uid, ':ca' => $now]);
            $creadas++;
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    return hue_admin_err('Importación cancelada (no se ha guardado nada): ' . $e->getMessage());
}

$partes = [$creadas . ' creadas', $actualizadas . ' actualizadas'];
if ($omitidas) {
    $partes[] = $omitidas . ' ya existían (sin cambios)';
}
if ($sinEmparejar) {
    $partes[] = count($sinEmparejar) . ' sin emparejar';
}
if ($errores) {
    $partes[] = count($errores) . ' con errores';
}
try {
    tec_log($pdo, 'nominas', null, 'importar', 'Fichero ' . ($f['name'] ?? '') . ': ' . implode(', ', $partes));
} catch (Throwable $e) {
}
$res = ['creadas' => $creadas, 'actualizadas' => $actualizadas, 'omitidas' => $omitidas, 'sin_emparejar' => array_slice($sinEmparejar, 0, 50), 'errores' => array_slice($errores, 0, 50)];
if ($creadas + $actualizadas === 0) {
    return hue_admin_err('No se importó ninguna nómina: ' . implode(', ', $partes) . '.') + $res;
}
return hue_admin_ok('Importación de nóminas: ' . implode(', ', $partes) . '.', $res);
