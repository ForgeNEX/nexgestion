<?php
/**
 * GOOGLE BUSINESS · Acción listing_import_preview — paso 2 del wizard de
 * importación de fichas. Recibe $_FILES['fichero'] (CSV; separador ; o ,),
 * mapea por nombre de cabecera (los de la plantilla) y valida fila a fila:
 *  - cuenta obligatoria y existente (por nombre o google_email, sin borradas)
 *  - nombre obligatorio, no duplicado en BD (misma cuenta, fichas vivas) ni
 *    repetido dentro del fichero
 *  - cliente opcional casado por nombre contra clients (desconocido → aviso)
 *  - estado contra gb_estados_listing (desconocido → activa, aviso)
 *  - verificado: 1/si/sí/true → 1
 * Devuelve gb_action_respond({ok, validas:[…con avisos], errores:[{fila,nombre,motivo}], total}).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listings.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

if (!function_exists('gb_import_norm')) {
    /** minúsculas sin acentos para comparar claves/nombres (sin mbstring). */
    function gb_import_norm(string $s): string {
        $s = strtr($s, ['Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
                        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return strtolower(trim($s));
    }
}

// ── Fichero recibido ─────────────────────────────────────────────────────────
$f = $_FILES['fichero'] ?? null;
if (!is_array($f) || (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($f['tmp_name']) || !is_file($f['tmp_name'])) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibió ningún fichero. Selecciona un CSV y vuelve a intentarlo.']);
}
$ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['csv', 'txt'], true)) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Formato no admitido (.' . $ext . '). Sube un fichero CSV generado desde la plantilla.']);
}
$raw = (string)file_get_contents((string)$f['tmp_name']);
if ($raw === '') {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El fichero está vacío.']);
}
if (str_starts_with($raw, "\xEF\xBB\xBF")) $raw = substr($raw, 3); // BOM UTF-8
if (!preg_match('//u', $raw)) { // CSV guardado en latin1 por Excel antiguo
    $raw = (string)@iconv('Windows-1252', 'UTF-8//IGNORE', $raw) ?: $raw;
}

$lineas = preg_split('/\r\n|\r|\n/', $raw) ?: [];
$lineas = array_values(array_filter($lineas, fn($l) => trim((string)$l) !== ''));
if (count($lineas) < 2) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El fichero no tiene filas de datos (solo cabecera o vacío).']);
}

// Separador: el más frecuente en la cabecera
$sep = substr_count($lineas[0], ';') >= substr_count($lineas[0], ',') ? ';' : ',';

$cabecera = str_getcsv($lineas[0], $sep);
$colIdx = [];
foreach ($cabecera as $i => $h) $colIdx[gb_import_norm((string)$h)] = $i;
if (!isset($colIdx['nombre']) || !isset($colIdx['cuenta'])) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Cabecera no reconocida: faltan las columnas «cuenta» y/o «nombre». Descarga la plantilla y respeta sus cabeceras.']);
}

// ── Catálogos y datos existentes para validar ────────────────────────────────
$cuentasMap = []; // norm(nombre|email) → fila
foreach ($pdo->query('SELECT id, nombre, google_email, metodo FROM gb_cuentas WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
    $cuentasMap[gb_import_norm((string)$c['nombre'])] = $c;
    if (!empty($c['google_email'])) $cuentasMap[gb_import_norm((string)$c['google_email'])] = $c;
}
if (!$cuentasMap) {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No hay ninguna cuenta/conexión creada: crea primero una en «Cuentas y conexiones».']);
}
$clientesMap = []; // norm(nombre) → id
foreach (gb_clients_options() as $cid => $cn) $clientesMap[gb_import_norm((string)$cn)] = (int)$cid;
$estadosCat = gb_estados_listing();
$estadoMap  = [];
foreach ($estadosCat as $k => $e) { $estadoMap[gb_import_norm($k)] = $k; $estadoMap[gb_import_norm($e['label'])] = $k; }

// Fichas vivas existentes por cuenta+nombre
$enBd = [];
foreach ($pdo->query('SELECT cuenta_id, nombre FROM gb_listings WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $l) {
    $enBd[(int)$l['cuenta_id'] . '|' . gb_import_norm((string)$l['nombre'])] = true;
}

// ── Validación fila a fila ───────────────────────────────────────────────────
$validas = []; $errores = []; $enFichero = [];

for ($n = 1, $nl = count($lineas); $n < $nl; $n++) {
    $fila  = $n + 1; // nº de línea humano (1 = cabecera)
    $celda = str_getcsv($lineas[$n], $sep);
    if (count(array_filter($celda, fn($c) => trim((string)$c) !== '')) === 0) continue;
    $get = fn(string $col) => trim((string)($celda[$colIdx[$col] ?? -1] ?? ''));

    $errs = []; $avisos = [];

    $nombre = $get('nombre');
    if ($nombre === '') $errs[] = 'Nombre del negocio vacío (obligatorio)';

    $cuentaRaw = $get('cuenta');
    $cuenta = $cuentasMap[gb_import_norm($cuentaRaw)] ?? null;
    if ($cuentaRaw === '') {
        $errs[] = 'Cuenta vacía (obligatoria: nombre o email de una conexión existente)';
    } elseif ($cuenta === null) {
        $errs[] = 'La cuenta «' . $cuentaRaw . '» no existe en Cuentas y conexiones';
    }

    if ($nombre !== '' && $cuenta !== null) {
        $clave = (int)$cuenta['id'] . '|' . gb_import_norm($nombre);
        if (isset($enBd[$clave])) {
            $errs[] = 'Ya existe una ficha con este nombre en la misma cuenta';
        } elseif (isset($enFichero[$clave])) {
            $errs[] = 'Ficha repetida dentro del fichero (fila ' . $enFichero[$clave] . ')';
        } else {
            $enFichero[$clave] = $fila;
        }
    }

    $clienteRaw = $get('cliente');
    $clienteId  = null;
    if ($clienteRaw !== '') {
        $clienteId = $clientesMap[gb_import_norm($clienteRaw)] ?? null;
        if ($clienteId === null) $avisos[] = 'Cliente «' . $clienteRaw . '» no encontrado en el CRM: se importa sin cliente';
    }

    $telefono = $get('telefono');
    if ($telefono !== '' && !preg_match('/^\+?[0-9][0-9\s\-\.\(\)]{7,19}$/', $telefono)) {
        $avisos[] = 'Teléfono «' . $telefono . '» no válido: se ignora';
        $telefono = '';
    }
    $web = $get('web');
    if ($web !== '') {
        $webChk = preg_match('#^https?://#i', $web) ? $web : 'https://' . $web;
        if (!filter_var($webChk, FILTER_VALIDATE_URL)) { $avisos[] = 'Web «' . $web . '» no válida: se ignora'; $web = ''; }
        else $web = $webChk;
    }
    $descripcion = $get('descripcion');
    $descLen = function_exists('mb_strlen') ? mb_strlen($descripcion) : strlen($descripcion);
    if ($descLen > 750) {
        $avisos[] = 'Descripción recortada a 750 caracteres';
        $descripcion = function_exists('mb_substr') ? mb_substr($descripcion, 0, 750) : substr($descripcion, 0, 750);
    }

    $verifRaw = gb_import_norm($get('verificado'));
    $verificado = in_array($verifRaw, ['1', 'si', 'sí', 'true', 'verificada', 'yes'], true) ? 1 : 0;

    $estadoRaw = $get('estado');
    $estado = $estadoMap[gb_import_norm($estadoRaw)] ?? null;
    if ($estado === null) {
        if ($estadoRaw !== '') $avisos[] = 'Estado desconocido «' . $estadoRaw . '» → Activa';
        $estado = 'activa';
    }

    if ($errs) {
        $errores[] = ['fila' => $fila, 'nombre' => $nombre !== '' ? $nombre : '—', 'motivo' => implode(' · ', $errs)];
        continue;
    }

    $validas[] = [
        'fila'                => $fila,
        'cuenta_id'           => (int)$cuenta['id'],
        'cuenta_nombre'       => (string)$cuenta['nombre'],
        'cliente_id'          => $clienteId,
        'nombre'              => $nombre,
        'direccion'           => $get('direccion'),
        'telefono'            => $telefono,
        'categoria_principal' => $get('categoria'),
        'web'                 => $web,
        'descripcion'         => $descripcion,
        'zona_servicio'       => $get('zona_servicio'),
        'verificado'          => $verificado,
        'estado'              => $estado,
        'avisos'              => $avisos,
    ];
}

return gb_action_respond([
    'ok'      => true,
    'validas' => $validas,
    'errores' => $errores,
    'total'   => count($validas) + count($errores),
]);
