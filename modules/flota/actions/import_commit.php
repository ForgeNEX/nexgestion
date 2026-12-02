<?php
/**
 * FLOTA · import_commit — paso 3 del wizard: inserta las filas validadas.
 * Recibe `rows` (JSON con las filas normalizadas que devolvió import_preview)
 * y `batch_token` (opcional, generado una vez por el wizard al confirmar).
 * Revalida las matrículas contra la BD (protección de carrera entre preview y
 * commit, incluidas las borradas: matricula UNIQUE) y dentro del propio lote.
 * Inserta con timestamps de PHP, fl_fuente_touch() para la fuente,
 * fecha_alta = hoy si viene vacía y deja traza fl_historial_log(tipo 'sistema').
 *
 * Idempotencia (fl_import_batches, best-effort): si el mismo batch_token
 * llega dos veces — doble clic, o un handler duplicado por reciclado de
 * nodos/ids de la SPA al cambiar de vista — la 2ª petición devuelve el
 * resultado cacheado de la 1ª en vez de reprocesar el lote. Sin esto, la 2ª
 * pasada vería la matrícula ya insertada por la 1ª y reportaría "0
 * insertados", pisando en el frontend el resumen correcto de la 1ª aunque la
 * inserción real ya se hubiera hecho bien.
 *
 * Devuelve fl_action_respond({ok, insertados, omitidos, msg}).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_importar.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

if (!function_exists('fl_import_matnorm')) {
    function fl_import_matnorm(string $m): string {
        return strtoupper((string)preg_replace('/[\s\-.]+/', '', $m));
    }
}

$rows = json_decode((string)($_POST['rows'] ?? ''), true);
if (!is_array($rows) || $rows === []) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'No se recibieron filas validadas para importar.']);
}

$batchToken = trim((string)($_POST['batch_token'] ?? ''));
if ($batchToken !== '') {
    try {
        $stTok = $pdo->prepare('SELECT resultado FROM fl_import_batches WHERE token = ?');
        $stTok->execute([$batchToken]);
        $cached = $stTok->fetchColumn();
        if ($cached !== false) {
            $cachedPayload = json_decode((string)$cached, true);
            if (is_array($cachedPayload)) return fl_action_respond($cachedPayload);
        }
    } catch (Throwable $e) { /* fl_import_batches sin migrar aún: seguimos sin dedupe */ }
}

// Revalidación de matrículas contra BD (carrera): incluye borradas (UNIQUE)
$enBd = [];
foreach ($pdo->query('SELECT matricula FROM fl_vehiculos')->fetchAll(PDO::FETCH_COLUMN) ?: [] as $m) {
    $enBd[fl_import_matnorm((string)$m)] = true;
}
$estadosValidos     = fl_estados(true);
$estadoDisponibleId = (int)(fl_estado_by_clave('disponible')['id'] ?? 0);

$now  = fl_now();
$hoy  = fl_today();
$user = fl_current_user_name();

$ins = $pdo->prepare('INSERT INTO fl_vehiculos
        (matricula, vin, marca, modelo, version, anio, km, combustible, cambio, color, puertas, potencia_cv,
         precio_compra, precio_venta, notas, estado_id, ubicacion_zona, ubicacion_posicion,
         fuente_id, origen_texto, fecha_adquisicion,
         fecha_alta, created_at, updated_at, created_by)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');

$insertados = 0; $omitidos = 0; $vistas = [];
foreach ($rows as $r) {
    if (!is_array($r)) { $omitidos++; continue; }
    $mat = strtoupper(trim((string)($r['matricula'] ?? '')));
    $matNorm = fl_import_matnorm($mat);
    $marca  = trim((string)($r['marca'] ?? ''));
    $modelo = trim((string)($r['modelo'] ?? ''));
    $anio   = (int)($r['anio'] ?? 0);
    $pVenta = (float)($r['precio_venta'] ?? 0);
    if ($mat === '' || isset($enBd[$matNorm]) || isset($vistas[$matNorm])
        || $marca === '' || $modelo === '' || $anio <= 0 || $pVenta <= 0) {
        $omitidos++;
        continue;
    }
    $vistas[$matNorm] = true;

    $estadoId = (int)($r['estado_id'] ?? 0);
    if (!isset($estadosValidos[$estadoId])) $estadoId = $estadoDisponibleId;

    $comb   = isset(fl_combustibles()[(string)($r['combustible'] ?? '')]) ? (string)$r['combustible'] : 'gasolina';
    $cambio = isset(fl_cambios()[(string)($r['cambio'] ?? '')]) ? (string)$r['cambio'] : 'manual';

    $fuenteTxt = trim((string)($r['fuente'] ?? ''));
    $fuenteId  = fl_fuente_touch($fuenteTxt); // crea/incrementa la fuente si viene informada

    $fechaAlta = trim((string)($r['fecha_alta'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaAlta)) $fechaAlta = $hoy;
    $fechaAdq = trim((string)($r['fecha_adquisicion'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaAdq)) $fechaAdq = null;

    try {
        $ins->execute([
            $mat,
            trim((string)($r['vin'] ?? '')) ?: null,
            $marca,
            $modelo,
            trim((string)($r['version'] ?? '')) ?: null,
            $anio,
            max(0, (int)($r['km'] ?? 0)),
            $comb,
            $cambio,
            trim((string)($r['color'] ?? '')) ?: null,
            isset($r['puertas']) && $r['puertas'] !== null && $r['puertas'] !== '' ? (int)$r['puertas'] : null,
            isset($r['potencia_cv']) && $r['potencia_cv'] !== null && $r['potencia_cv'] !== '' ? (int)$r['potencia_cv'] : null,
            (float)($r['precio_compra'] ?? 0),
            $pVenta,
            trim((string)($r['notas'] ?? '')) ?: null,
            $estadoId,
            trim((string)($r['ubicacion_zona'] ?? '')) ?: null,
            trim((string)($r['ubicacion_posicion'] ?? '')) ?: null,
            $fuenteId,
            null, /* origen_texto: la plantilla CSV no trae quién lo entregó; no duplicar la fuente aquí */
            $fechaAdq,
            $fechaAlta,
            $now,
            $now,
            $user,
        ]);
    } catch (Throwable $e) {
        // UNIQUE u otro fallo puntual: se omite la fila sin tumbar el lote
        $omitidos++;
        continue;
    }
    $vehId = (int)$pdo->lastInsertId();
    $enBd[$matNorm] = true;
    fl_historial_log($vehId, 'sistema', 'Importación', null,
        'Alta por importación CSV (fila ' . (int)($r['fila'] ?? 0) . ', matrícula ' . $mat . ')');
    $insertados++;
}

$msg = 'Importación completada: ' . $insertados . ' vehículo' . ($insertados === 1 ? '' : 's') . ' insertado' . ($insertados === 1 ? '' : 's')
     . ($omitidos > 0 ? ' · ' . $omitidos . ' omitido' . ($omitidos === 1 ? '' : 's') . ' (duplicados o datos inválidos)' : '') . '.';

$payload = [
    'ok'         => $insertados > 0,
    'type'       => $insertados > 0 ? 'success' : 'error',
    'insertados' => $insertados,
    'omitidos'   => $omitidos,
    'msg'        => $msg,
];

if ($batchToken !== '') {
    try {
        $pdo->prepare('INSERT INTO fl_import_batches (token, resultado, created_at) VALUES (?,?,?)')
            ->execute([$batchToken, json_encode($payload, JSON_UNESCAPED_UNICODE), $now]);
    } catch (Throwable $e) { /* fl_import_batches sin migrar aún, o token repetido por carrera: no bloquea la respuesta */ }
}

return fl_action_respond($payload);
