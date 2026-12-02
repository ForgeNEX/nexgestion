<?php
/**
 * gobf_tes_extracto_sugerir · Conciliación bancaria — paso 1: sube un extracto
 * CSV (fecha;concepto;importe) y devuelve (JSON) sugerencias de match contra
 * movimientos de gob_tesoreria NO conciliados: importe dentro de la tolerancia
 * configurada y fecha prevista/real dentro de la tolerancia de días. Matching
 * MANUAL ASISTIDO (no automático): el usuario confirma cada sugerencia por
 * separado con gobf_tes_conciliar. No persiste el extracto, solo lo parsea.
 *
 * Tolerancias CONFIGURABLES (antes fijas en ±0,01 € / ±5 días): llegan por POST
 * desde el propio modal de conciliación y se persisten como ajustes de empresa
 * (gob_settings: gobf_conc_tol_importe / gobf_conc_tol_dias) para que el
 * siguiente análisis las reutilice. Si no llegan, se usan las guardadas.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_tesoreria.editar'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

if (empty($_FILES['extracto']['name']) || !is_uploaded_file($_FILES['extracto']['tmp_name'] ?? '')) {
    return ['ok' => false, 'msg' => 'Adjunta un fichero CSV de extracto (fecha;concepto;importe).'];
}
if ((int)($_FILES['extracto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    return ['ok' => false, 'msg' => 'Error al recibir el fichero.'];
}

// ── Tolerancias de matching (configurables desde el modal) ───────────────────
if (array_key_exists('tol_importe', $_POST) && trim((string)$_POST['tol_importe']) !== '') {
    $tolIn = gob_dec($_POST['tol_importe']);
    if ($tolIn === null || $tolIn < 0 || $tolIn > 1000) {
        return ['ok' => false, 'msg' => 'La tolerancia de importe debe ser un número entre 0 y 1000 €.'];
    }
    gob_setting_set('gobf_conc_tol_importe', (string)round($tolIn, 2), 'finanzas');
}
if (array_key_exists('tol_dias', $_POST) && trim((string)$_POST['tol_dias']) !== '') {
    $diasIn = (int)$_POST['tol_dias'];
    if ($diasIn < 0 || $diasIn > 365) {
        return ['ok' => false, 'msg' => 'La tolerancia de fecha debe estar entre 0 y 365 días.'];
    }
    gob_setting_set('gobf_conc_tol_dias', (string)$diasIn, 'finanzas');
}
$tolImporte = gobf_conc_tol_importe();
$tolDias    = gobf_conc_tol_dias();

$fh = fopen($_FILES['extracto']['tmp_name'], 'r');
if (!$fh) return ['ok' => false, 'msg' => 'No se pudo leer el fichero.'];

// Movimientos candidatos: previstos/realizados aún no conciliados.
$st = $pdo->query("SELECT t.*, f.numero AS factura_numero FROM gob_tesoreria t
                    LEFT JOIN gob_facturas f ON f.id = t.factura_id
                    WHERE COALESCE(t.conciliado,0) = 0 AND t.estado IN ('previsto','realizado','vencido')");
$movs = $st->fetchAll(PDO::FETCH_ASSOC);

$lineas = [];
$first = true;
while (($row = fgetcsv($fh, 0, ';')) !== false) {
    if ($row === [null] || $row === false) continue;
    // Salta cabecera si la primera celda no parece fecha (con el parser flexible:
    // strtotime() rechazaba 'DD/MM/YYYY' y se tragaba la primera fila de datos).
    if ($first) { $first = false; if (!gob_parse_date_flex((string)($row[0] ?? ''))) continue; }
    $fecha = trim((string)($row[0] ?? ''));
    $concepto = trim((string)($row[1] ?? ''));
    $importeRaw = trim((string)($row[2] ?? ''));
    if ($fecha === '' || $importeRaw === '') continue;
    // Importe con gob_dec (helper de la suite): acepta tanto punto decimal
    // ('631.32', habitual en extractos bancarios) como coma es-ES ('1.234,56').
    // El parseo anterior borraba TODOS los puntos y convertía 631.32 en 63.132 €.
    $importe = gob_dec($importeRaw);
    // Fecha con parser explícito: 'DD/MM/YYYY' con strtotime() daba 1970-01-01 y
    // el motor de sugerencias no encontraba jamás una coincidencia.
    $fechaIso = gob_parse_date_flex($fecha);
    if ($importe === null || !$fechaIso || $importe == 0.0) continue;

    $sugerencias = [];
    foreach ($movs as $m) {
        $mImporte = (float)$m['importe'];
        // El extracto trae pagos en negativo habitualmente: compara en valor absoluto.
        if (abs(abs($importe) - $mImporte) > $tolImporte) continue;
        $fechaMov = $m['fecha_real'] ?: $m['fecha_prevista'];
        $dias = abs((strtotime($fechaIso) - strtotime($fechaMov)) / 86400);
        if ($dias > $tolDias) continue;
        $sugerencias[] = [
            'id' => (int)$m['id'],
            'tipo' => $m['tipo'],
            'concepto' => $m['concepto'],
            'importe_fmt' => gob_money($m['importe']),
            'fecha' => $fechaMov,
            'fecha_fmt' => gob_date_es($fechaMov),
            'factura_numero' => $m['factura_numero'],
            'dias_diferencia' => (int)$dias,
        ];
    }
    usort($sugerencias, fn($a, $b) => $a['dias_diferencia'] <=> $b['dias_diferencia']);

    $lineas[] = [
        'fecha' => $fechaIso,
        'fecha_fmt' => gob_date_es($fechaIso),
        'concepto' => $concepto,
        'importe' => $importe,
        'importe_fmt' => gob_money(abs($importe)),
        'sugerencias' => $sugerencias,
    ];
}
fclose($fh);

return [
    'ok' => true,
    'n_lineas' => count($lineas),
    'lineas' => $lineas,
    'tol_importe' => $tolImporte,
    'tol_dias' => $tolDias,
];
