<?php
/**
 * RRHH · Importación masiva de empleados desde CSV.
 * - Detecta separador (';' o ','), quita BOM y admite las cabeceras de la
 *   plantilla en cualquier orden (las desconocidas se ignoran).
 * - Valida por fila: nombre, dni, email y fecha_alta obligatorios; email
 *   válido; DNI no duplicado (ni en BD ni dentro del propio fichero). Las
 *   filas inválidas se saltan y se reportan con su número de fila.
 * - Departamento por nombre (se crea si no existe); responsable por DNI en
 *   segunda pasada (puede referenciar filas del propio fichero).
 * - Audita cada alta. Devuelve flash {ok, msg, creados, saltados, errors[]}.
 */
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

$g = rrhh_action_bootstrap(__FILE__, ['rrhh_empleados.crear'], ['POST']);
if (!$g['ok']) return $g;
global $pdo;

// ── Fichero subido ───────────────────────────────────────────────────────────
if (empty($_FILES['csv']) || ($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
    return ['ok' => false, 'msg' => 'No se ha recibido ningún fichero CSV.'];
}
$f = $_FILES['csv'];
if ((int)$f['error'] !== UPLOAD_ERR_OK) {
    return ['ok' => false, 'msg' => 'Error al subir el fichero (código ' . (int)$f['error'] . ').'];
}
if ((int)$f['size'] > 10485760) {
    return ['ok' => false, 'msg' => 'El fichero supera el tamaño máximo de 10 MB.'];
}
$ext = strtolower((string)pathinfo((string)$f['name'], PATHINFO_EXTENSION));
if ($ext !== 'csv' && $ext !== 'txt') {
    return ['ok' => false, 'msg' => 'El fichero debe tener extensión .csv.'];
}

$contenido = @file_get_contents((string)$f['tmp_name']);
if ($contenido === false || trim($contenido) === '') {
    return ['ok' => false, 'msg' => 'El fichero está vacío o no se pudo leer.'];
}
// Quitar BOM y normalizar saltos de línea
if (str_starts_with($contenido, "\xEF\xBB\xBF")) $contenido = substr($contenido, 3);
$contenido = str_replace(["\r\n", "\r"], "\n", $contenido);
$lineas = array_values(array_filter(explode("\n", $contenido), static fn($l) => trim($l) !== ''));
if (count($lineas) < 2) {
    return ['ok' => false, 'msg' => 'El fichero no contiene filas de datos (solo cabecera o está vacío).'];
}

// Detección del separador sobre la línea de cabeceras
$sep = substr_count($lineas[0], ';') >= substr_count($lineas[0], ',') ? ';' : ',';

// ── Cabeceras (en cualquier orden) ───────────────────────────────────────────
$cabeceras = array_map(static fn($h) => strtolower(trim((string)$h)), str_getcsv($lineas[0], $sep));
$col = [];
foreach ($cabeceras as $i => $h) {
    if ($h !== '') $col[$h] = $i;
}
$obligatorias = ['nombre', 'dni', 'email', 'fecha_alta'];
$faltan = array_values(array_diff($obligatorias, array_keys($col)));
if ($faltan) {
    return ['ok' => false, 'msg' => 'Faltan columnas obligatorias en la cabecera: ' . implode(', ', $faltan) . '. Descarga la plantilla para ver el formato.'];
}

// ── Normalizadores ───────────────────────────────────────────────────────────
$norm_dni = static fn(string $v): string => strtoupper(preg_replace('/[\s-]+/', '', trim($v)));
$norm_fecha = static function (string $v): ?string {
    $v = trim($v);
    if ($v === '') return null;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? $v : null;
    if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $v, $m)) {
        return checkdate((int)$m[2], (int)$m[1], (int)$m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
    }
    return null;
};
// mb_strtolower no está garantizada en el preview (solo mb_substr/mb_strlen)
$lc = static fn(string $v): string => function_exists('mb_strtolower') ? mb_strtolower($v) : strtolower($v);

$usuario = rrhh_current_user($pdo)['name'];

// DNIs ya existentes en BD
$dnisBD = [];
foreach ($pdo->query('SELECT dni FROM rrhh_empleados')->fetchAll(PDO::FETCH_COLUMN) as $d) {
    $dnisBD[$norm_dni((string)$d)] = true;
}
// Departamentos por nombre (minúsculas)
$deps = [];
foreach ($pdo->query('SELECT id, nombre FROM rrhh_departamentos')->fetchAll(PDO::FETCH_ASSOC) as $d) {
    $deps[$lc(trim((string)$d['nombre']))] = (int)$d['id'];
}

$tiposContrato = rrhh_tipos_contrato();
$estados = rrhh_estados_empleado();

$creados = 0;
$saltados = 0;
$errores = [];
$vistosFichero = [];       // dni normalizado → true (duplicados dentro del fichero)
$responsablesPend = [];    // empleado_id nuevo → dni_responsable normalizado
$dniANuevoId = [];         // dni normalizado → id insertado (para responsables del propio fichero)

$stIns = $pdo->prepare('INSERT INTO rrhh_empleados
    (nombre, dni, email, telefono, fecha_nacimiento, direccion, departamento_id, puesto,
     tipo_contrato, fecha_alta, fecha_fin_contrato, fecha_fin_prueba, salario_base, estado,
     dias_vacaciones_anuales, etiquetas)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');

$totalLineas = count($lineas);
for ($n = 1; $n < $totalLineas; $n++) {
    $fila = $n + 1; // número de fila humano (1 = cabecera)
    $c = str_getcsv($lineas[$n], $sep);
    $v = static function (string $campo) use ($c, $col): string {
        return isset($col[$campo], $c[$col[$campo]]) ? trim((string)$c[$col[$campo]]) : '';
    };

    $nombre = $v('nombre');
    $dni    = $norm_dni($v('dni'));
    $email  = $v('email');
    $fAlta  = $norm_fecha($v('fecha_alta'));

    // Validación de obligatorios
    $fallos = [];
    if ($nombre === '') $fallos[] = 'nombre vacío';
    if ($dni === '')    $fallos[] = 'dni vacío';
    if ($email === '')  $fallos[] = 'email vacío';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $fallos[] = 'email no válido (' . $email . ')';
    if ($v('fecha_alta') === '') $fallos[] = 'fecha_alta vacía';
    elseif ($fAlta === null)     $fallos[] = 'fecha_alta no válida (' . $v('fecha_alta') . '), usa AAAA-MM-DD o DD/MM/AAAA';
    if ($fallos) {
        $saltados++;
        $errores[] = 'Fila ' . $fila . ': ' . implode('; ', $fallos) . '.';
        continue;
    }
    // DNI duplicado (BD o dentro del fichero)
    if (isset($dnisBD[$dni])) {
        $saltados++;
        $errores[] = 'Fila ' . $fila . ': DNI ' . $dni . ' ya existe en la base de datos, se salta.';
        continue;
    }
    if (isset($vistosFichero[$dni])) {
        $saltados++;
        $errores[] = 'Fila ' . $fila . ': DNI ' . $dni . ' repetido dentro del fichero, se salta.';
        continue;
    }
    $vistosFichero[$dni] = true;

    // Departamento por nombre: crear si no existe
    $depId = null;
    $depNombre = $v('departamento');
    if ($depNombre !== '') {
        $k = $lc($depNombre);
        if (!isset($deps[$k])) {
            $pdo->prepare('INSERT INTO rrhh_departamentos (nombre, descripcion) VALUES (?, ?)')
                ->execute([$depNombre, 'Creado automáticamente en la importación de empleados']);
            $deps[$k] = (int)$pdo->lastInsertId();
        }
        $depId = $deps[$k];
    }

    // Campos opcionales normalizados
    $tc = strtolower($v('tipo_contrato'));
    if (!isset($tiposContrato[$tc])) $tc = 'indefinido';
    $estado = strtolower($v('estado'));
    if (!isset($estados[$estado])) $estado = 'activo';
    $salario = str_replace(',', '.', preg_replace('/[^\d,.\-]/', '', $v('salario_base')));
    $salario = ($salario !== '' && is_numeric($salario)) ? (float)$salario : null;
    $diasVac = $v('dias_vacaciones_anuales');
    $diasVac = ($diasVac !== '' && is_numeric($diasVac)) ? (int)$diasVac : null;

    try {
        $stIns->execute([
            $nombre, $dni, $email,
            $v('telefono') !== '' ? $v('telefono') : null,
            $norm_fecha($v('fecha_nacimiento')),
            $v('direccion') !== '' ? $v('direccion') : null,
            $depId,
            $v('puesto') !== '' ? $v('puesto') : null,
            $tc, $fAlta,
            $norm_fecha($v('fecha_fin_contrato')),
            $norm_fecha($v('fecha_fin_prueba')),
            $salario, $estado, $diasVac,
            $v('etiquetas') !== '' ? $v('etiquetas') : null,
        ]);
    } catch (Throwable $e) {
        $saltados++;
        unset($vistosFichero[$dni]);
        $errores[] = 'Fila ' . $fila . ': error al insertar (' . $e->getMessage() . ').';
        continue;
    }
    $nuevoId = (int)$pdo->lastInsertId();
    $dniANuevoId[$dni] = $nuevoId;
    $creados++;
    rrhh_audit($pdo, $nuevoId, 'empleado', null, 'creado (importación CSV)', $usuario);

    $dniResp = $norm_dni($v('dni_responsable'));
    if ($dniResp !== '') {
        $responsablesPend[$nuevoId] = ['dni' => $dniResp, 'fila' => $fila];
    }
}

// ── Segunda pasada: responsables por DNI (BD + recién insertados) ────────────
if ($responsablesPend) {
    $stResp = $pdo->prepare('SELECT id, dni FROM rrhh_empleados');
    $stResp->execute();
    $dniAId = [];
    foreach ($stResp->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $dniAId[$norm_dni((string)$r['dni'])] = (int)$r['id'];
    }
    $stUpd = $pdo->prepare('UPDATE rrhh_empleados SET responsable_id = ? WHERE id = ?');
    foreach ($responsablesPend as $empId => $info) {
        $respId = $dniAId[$info['dni']] ?? null;
        if ($respId !== null && $respId !== $empId) {
            $stUpd->execute([$respId, $empId]);
        } else {
            $errores[] = 'Fila ' . $info['fila'] . ': dni_responsable ' . $info['dni'] . ' no corresponde a ningún empleado; se importó sin responsable.';
        }
    }
}

$ok = $creados > 0 || ($saltados === 0 && !$errores);
$msg = $creados > 0
    ? 'Importación completada: ' . $creados . ' empleado(s) creado(s)' . ($saltados > 0 ? ', ' . $saltados . ' fila(s) saltada(s)' : '') . '.'
    : 'No se creó ningún empleado: ' . $saltados . ' fila(s) saltada(s). Revisa los errores.';

return ['ok' => $ok, 'msg' => $msg, 'creados' => $creados, 'saltados' => $saltados, 'errors' => $errores];
