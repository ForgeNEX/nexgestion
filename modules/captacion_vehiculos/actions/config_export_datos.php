<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · config_export_datos.
 *
 * Descarga los datos de UN campo antes de eliminarlo: una fila por captación
 * que lo tenga relleno, con matrícula, vehículo, comercial, estado y el valor
 * guardado. Sirve tanto para campos de sistema (columna real de cv_captaciones)
 * como para campos personalizados (cv_valores).
 *
 * Emite su propio cuerpo (XLSX/CSV/PDF) y hace `return;` sin array: contrato de
 * acciones del BUILD_SPEC §1.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_config.gestionar'], ['GET', 'POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';
require_once __DIR__ . '/../includes/export.php';

$pdo   = $GLOBALS['pdo'];
$src   = $_POST + $_GET;
$clave = trim((string)($src['clave'] ?? ''));
$fmt   = (string)($src['format'] ?? 'xls');
if (!in_array($fmt, ['csv', 'xls', 'pdf'], true)) $fmt = 'xls';

/** Página de error legible: la descarga se abre en una pestaña nueva. */
$fallo = function (string $msg): void {
    if (!headers_sent()) header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>No se puede exportar</title></head>'
       . '<body style="font-family:Segoe UI,Arial,sans-serif;padding:28px;color:#0f172a">'
       . '<h1 style="font-size:16px">No se puede generar la exportación</h1>'
       . '<p style="font-size:13px;color:#475569">' . s($msg) . '</p></body></html>';
};

if (!cv_es_admin()) {
    $fallo('Solo un administrador puede exportar los datos de un campo desde la configuración.');
    return;
}

$campo = $clave !== '' ? cv_campo($clave) : null;
if (!$campo) {
    $fallo('No existe ningún campo con la clave «' . $clave . '».');
    return;
}

$header = ['Id', 'Matrícula', 'Marca', 'Modelo', 'Comercial', 'Estado', (string)$campo['etiqueta'], 'Última modificación'];
$rows   = [];

if ((int)($campo['es_sistema'] ?? 0) === 1) {
    // La columna sale de la definición maestra: nunca de la entrada del usuario.
    $sis = cv_campos_sistema();
    $col = isset($sis[$clave]) ? (string)$sis[$clave]['clave'] : '';
    if ($col === '' || !preg_match('/^[a-z0-9_]+$/', $col)) {
        $fallo('El campo indicado no corresponde con ninguna columna conocida de la ficha.');
        return;
    }
    $st = $pdo->query('SELECT id, matricula, marca, modelo, comercial_nombre, estado, ' . $col . ' AS valor, updated_at
                       FROM cv_captaciones
                       WHERE deleted_at IS NULL AND ' . $col . ' IS NOT NULL AND ' . $col . " <> ''
                       ORDER BY id");
    $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} else {
    $st = $pdo->prepare('SELECT c.id, c.matricula, c.marca, c.modelo, c.comercial_nombre, c.estado, v.valor, v.updated_at
                         FROM cv_valores v
                         INNER JOIN cv_captaciones c ON c.id = v.captacion_id
                         WHERE v.campo_clave = ? AND v.valor IS NOT NULL AND v.valor <> \'\' AND c.deleted_at IS NULL
                         ORDER BY c.id');
    $st->execute([$clave]);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

foreach ($filas as $f) {
    $valor = (string)($f['valor'] ?? '');
    if ((string)$campo['tipo'] === 'select' && !empty($campo['lista'])) {
        $valor = cv_opt_label((string)$campo['lista'], $valor, $valor);
    } elseif ((string)$campo['tipo'] === 'si_no') {
        $valor = ($valor !== '' && $valor !== '0') ? 'Sí' : 'No';
    } elseif ((string)$campo['tipo'] === 'relacion') {
        $valor = cv_campo_relacion_label($campo['relacion'] ?? null, (int)$valor);
    }
    $rows[] = [
        (int)$f['id'],
        (string)($f['matricula'] ?? ''),
        (string)($f['marca'] ?? ''),
        (string)($f['modelo'] ?? ''),
        (string)($f['comercial_nombre'] ?? ''),
        cv_opt_label('estado', (string)($f['estado'] ?? '')),
        $valor,
        cv_datetime_es($f['updated_at'] ?? null),
    ];
}

$nombre = 'captacion_campo_' . preg_replace('/[^A-Za-z0-9_-]/', '', $clave) . '_' . cv_now('Ymd_His');

cv_export_emit($fmt, $nombre, $header, $rows, [
    'title'       => 'Datos del campo «' . (string)$campo['etiqueta'] . '»',
    'filters'     => 'Captaciones con el campo relleno · ' . count($rows) . ' registro(s)',
    'orientation' => 'landscape',
]);
return;
