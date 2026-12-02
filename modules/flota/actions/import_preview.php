<?php
/**
 * FLOTA · import_preview — paso 2 del wizard de importación.
 * Recibe $_FILES['fichero'] (CSV; .xls/.xlsx se intenta leer como CSV y si es
 * binario real se pide CSV con un error claro). Detecta separador (; o ,),
 * mapea por nombre de cabecera (los de la plantilla) y valida fila a fila:
 *  - matrícula obligatoria, no duplicada en BD (fl_vehiculos INCLUYENDO
 *    borradas: matricula es UNIQUE) ni repetida dentro del fichero
 *  - marca / modelo / anio / km obligatorios · precio_venta > 0
 *  - combustible/cambio contra catálogos (desconocido → gasolina/manual, aviso)
 *  - estado por clave o nombre case-insensitive contra fl_estados
 *    (desconocido → disponible, aviso)
 * Devuelve fl_action_respond({ok, validas:[campos normalizados + avisos],
 * errores:[{fila, matricula, motivo}], total}).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_importar.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

if (!function_exists('fl_import_norm')) {
    /** minúsculas sin acentos para comparar claves/nombres (sin mbstring). */
    function fl_import_norm(string $s): string {
        $s = strtr($s, ['Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
                        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return strtolower(trim($s));
    }
}
if (!function_exists('fl_import_matnorm')) {
    /** Matrícula canónica para detectar duplicados: mayúsculas sin espacios ni guiones. */
    function fl_import_matnorm(string $m): string {
        return strtoupper((string)preg_replace('/[\s\-.]+/', '', $m));
    }
}

// ── Fichero recibido ─────────────────────────────────────────────────────────
$f = $_FILES['fichero'] ?? null;
if (!is_array($f) || (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($f['tmp_name']) || !is_file($f['tmp_name'])) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió ningún fichero. Selecciona un CSV y vuelve a intentarlo.']);
}
$ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['csv', 'txt', 'xls', 'xlsx'], true)) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Formato no admitido (.' . $ext . '). Sube un fichero CSV (puedes generarlo desde la plantilla).']);
}
$raw = (string)file_get_contents((string)$f['tmp_name']);
if ($raw === '') {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El fichero está vacío.']);
}
// .xls/.xlsx reales son binarios (ZIP «PK» u OLE2): no podemos parsearlos aquí.
if (in_array($ext, ['xls', 'xlsx'], true) && (str_starts_with($raw, 'PK') || str_starts_with($raw, "\xD0\xCF\x11\xE0"))) {
    return fl_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El fichero es un Excel binario y no se puede leer directamente. Ábrelo en Excel/LibreOffice y guárdalo como «CSV (separado por punto y coma)», luego súbelo de nuevo.']);
}
if (str_starts_with($raw, "\xEF\xBB\xBF")) $raw = substr($raw, 3); // BOM UTF-8
if (!preg_match('//u', $raw)) { // CSV guardado en latin1 por Excel antiguo
    $raw = (string)@iconv('Windows-1252', 'UTF-8//IGNORE', $raw) ?: $raw;
}

$lineas = preg_split('/\r\n|\r|\n/', $raw) ?: [];
$lineas = array_values(array_filter($lineas, fn($l) => trim((string)$l) !== ''));
if (count($lineas) < 2) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El fichero no tiene filas de datos (solo cabecera o vacío).']);
}

// Separador: el más frecuente en la cabecera
$sep = substr_count($lineas[0], ';') >= substr_count($lineas[0], ',') ? ';' : ',';

// Mapa de cabeceras → índice de columna
$cabecera = str_getcsv($lineas[0], $sep);
$colIdx = [];
foreach ($cabecera as $i => $h) $colIdx[fl_import_norm((string)$h)] = $i;
if (!isset($colIdx['matricula'])) {
    return fl_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Cabecera no reconocida: falta la columna «matricula». Descarga la plantilla y respeta sus cabeceras.']);
}

// ── Catálogos para validar ───────────────────────────────────────────────────
$combMap = []; // norm(clave|label) → clave
foreach (fl_combustibles() as $k => $m) { $combMap[fl_import_norm($k)] = $k; $combMap[fl_import_norm($m['label'])] = $k; }
$cambioMap = [];
foreach (fl_cambios() as $k => $m) { $cambioMap[fl_import_norm($k)] = $k; $cambioMap[fl_import_norm($m['label'])] = $k; }
$estadoMap = []; // norm(clave|nombre) → fila de fl_estados
foreach (fl_estados(true) as $e) { $estadoMap[fl_import_norm((string)$e['clave'])] = $e; $estadoMap[fl_import_norm((string)$e['nombre'])] = $e; }
$estadoDisponible = fl_estado_by_clave('disponible');

// Matrículas ya existentes (INCLUIDAS las borradas: la columna es UNIQUE)
$enBd = [];
foreach ($pdo->query('SELECT matricula FROM fl_vehiculos')->fetchAll(PDO::FETCH_COLUMN) ?: [] as $m) {
    $enBd[fl_import_matnorm((string)$m)] = true;
}

// ── Validación fila a fila ───────────────────────────────────────────────────
$validas = []; $errores = []; $enFichero = [];
$anioMax = (int)fl_now('Y') + 1;

for ($n = 1, $nl = count($lineas); $n < $nl; $n++) {
    $fila  = $n + 1; // nº de línea humano (1 = cabecera)
    $celda = str_getcsv($lineas[$n], $sep);
    if (count(array_filter($celda, fn($c) => trim((string)$c) !== '')) === 0) continue;
    $get = fn(string $col) => trim((string)($celda[$colIdx[$col] ?? -1] ?? ''));

    $errs = []; $avisos = [];
    $matRaw  = $get('matricula');
    $matNorm = fl_import_matnorm($matRaw);
    if ($matRaw === '') {
        $errs[] = 'Matrícula vacía (obligatoria)';
    } elseif (isset($enBd[$matNorm])) {
        $errs[] = 'La matrícula ya existe en la base de datos';
    } elseif (isset($enFichero[$matNorm])) {
        $errs[] = 'Matrícula repetida dentro del fichero (fila ' . $enFichero[$matNorm] . ')';
    } else {
        $enFichero[$matNorm] = $fila;
    }

    $marca  = $get('marca');
    $modelo = $get('modelo');
    if ($marca === '')  $errs[] = 'Marca obligatoria';
    if ($modelo === '') $errs[] = 'Modelo obligatorio';

    $anioRaw = $get('anio');
    $anio = ctype_digit($anioRaw) ? (int)$anioRaw : null;
    if ($anio === null || $anio < 1950 || $anio > $anioMax) $errs[] = 'Año inválido u obligatorio (1950-' . $anioMax . ')';

    $kmRaw = str_replace(['.', ' '], '', $get('km'));
    $km = ($kmRaw !== '' && ctype_digit($kmRaw)) ? (int)$kmRaw : null;
    if ($km === null) $errs[] = 'Km obligatorios (número entero ≥ 0)';

    $pVenta = fl_dec($get('precio_venta'));
    if ($pVenta === null || $pVenta <= 0) $errs[] = 'Precio de venta obligatorio y mayor que 0';

    $combRaw = $get('combustible');
    $comb = $combMap[fl_import_norm($combRaw)] ?? null;
    if ($comb === null) {
        if ($combRaw !== '') $avisos[] = 'Combustible desconocido «' . $combRaw . '» → Gasolina';
        $comb = 'gasolina';
    }
    $cambioRaw = $get('cambio');
    $cambio = $cambioMap[fl_import_norm($cambioRaw)] ?? null;
    if ($cambio === null) {
        if ($cambioRaw !== '') $avisos[] = 'Cambio desconocido «' . $cambioRaw . '» → Manual';
        $cambio = 'manual';
    }
    $estadoRaw = $get('estado');
    $estadoRow = $estadoMap[fl_import_norm($estadoRaw)] ?? null;
    if ($estadoRow === null) {
        if ($estadoRaw !== '') $avisos[] = 'Estado desconocido «' . $estadoRaw . '» → Disponible';
        $estadoRow = $estadoDisponible;
    }
    if (!$estadoRow) { $errs[] = 'No existe el estado «disponible» en la configuración'; }

    $fechaAdq = $get('fecha_adquisicion');
    if ($fechaAdq !== '') {
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $fechaAdq, $m2)) {
            $fechaAdq = sprintf('%04d-%02d-%02d', (int)$m2[3], (int)$m2[2], (int)$m2[1]);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaAdq) || strtotime($fechaAdq) === false) {
            $avisos[] = 'Fecha de adquisición «' . $get('fecha_adquisicion') . '» no válida: se ignora';
            $fechaAdq = '';
        }
    }

    if ($errs) {
        $errores[] = ['fila' => $fila, 'matricula' => $matRaw !== '' ? $matRaw : '—', 'motivo' => implode(' · ', $errs)];
        continue;
    }

    $validas[] = [
        'fila'               => $fila,
        'matricula'          => strtoupper($matRaw),
        'vin'                => $get('vin'),
        'marca'              => $marca,
        'modelo'             => $modelo,
        'version'            => $get('version'),
        'anio'               => $anio,
        'km'                 => $km,
        'combustible'        => $comb,
        'cambio'             => $cambio,
        'color'              => $get('color'),
        'puertas'            => ctype_digit($get('puertas')) ? (int)$get('puertas') : null,
        'potencia_cv'        => ctype_digit($get('potencia_cv')) ? (int)$get('potencia_cv') : null,
        // Compat CSVs antiguos: si no viene precio_compra, se acepta precio_adquisicion (campo unificado)
        'precio_compra'      => fl_dec($get('precio_compra')) ?? fl_dec($get('precio_adquisicion')) ?? 0,
        'precio_venta'       => $pVenta,
        'estado_id'          => (int)$estadoRow['id'],
        'estado_nombre'      => (string)$estadoRow['nombre'],
        'ubicacion_zona'     => $get('ubicacion_zona'),
        'ubicacion_posicion' => $get('ubicacion_posicion'),
        'fuente'             => $get('fuente'),
        'fecha_adquisicion'  => $fechaAdq,
        'notas'              => $get('notas'),
        'avisos'             => $avisos,
    ];
}

return fl_action_respond([
    'ok'      => true,
    'validas' => $validas,
    'errores' => $errores,
    'total'   => count($validas) + count($errores),
]);
