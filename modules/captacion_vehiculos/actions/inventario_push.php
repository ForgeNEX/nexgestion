<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · inventario_push (BUILD_SPEC §3.4).
 *
 * Vuelca una captación comprada al módulo de Inventario (flota) SIN reescribir
 * un solo dato. Solo se ejecuta si el preflight pasa y la captación no se ha
 * volcado ya (inventario_vehiculo_id vacío: el volcado no se puede repetir).
 *
 * Dentro de una transacción:
 *  - crea la fila de fl_vehiculos volcando CAMPO A CAMPO todo el mapa de
 *    includes/inventario_map.php (identificación, situación legal,
 *    equipamiento, estado físico y mecánico, precio y trazabilidad): desde
 *    2026-07-29 el Inventario tiene una columna propia para cada dato y nada
 *    se acumula ya como texto dentro de `notas`, que recibe solo las notas
 *    internas de la captación. Los desplegables comparten claves entre los dos
 *    módulos; si una clave no existiera en el destino, el campo se deja vacío
 *    en vez de escribir basura;
 *  - copia las fotos (cv_fotos → fl_fotos, manteniendo principal y orden, con
 *    copia física del fichero a flota/storage/fotos con nombre nuevo) y los
 *    documentos (cv_documentos → fl_documentos, con el tipo equivalente o
 *    «otro»);
 *  - deja el enlace bidireccional (inventario_vehiculo_id / volcado_en /
 *    volcado_por en la captación; origen_texto + fl_historial en el vehículo);
 *  - audita el volcado en cv_auditoria (tipo «inventario»).
 *
 * Devuelve cv_action_respond({ok, vehiculo_id, url, msg}). Si algo falla, se
 * revierte la transacción (y se borran los ficheros ya copiados) y se devuelve
 * el error real.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

require_once __DIR__ . '/../includes/inventario_map.php';

$id = (int)($_POST['id'] ?? 0);
$c  = $id > 0 ? cv_captacion($id) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o fue eliminada.']);
}
if (!cv_module_active('flota')) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El módulo de Inventario no está disponible: actívalo en Ajustes → Módulos para poder pasar el vehículo al inventario.']);
}
if ((string)($c['estado'] ?? '') !== 'comprada') {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Para pasar el vehículo a inventario, la captación debe estar en estado Cerrada - Comprada.']);
}
if ((int)($c['inventario_vehiculo_id'] ?? 0) > 0) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'vehiculo_id' => (int)$c['inventario_vehiculo_id'],
        'url'         => 'router.php?view=flota_vehiculo&id=' . (int)$c['inventario_vehiculo_id'],
        'msg'         => 'Esta captación ya se volcó al inventario el ' . cv_datetime_es((string)($c['volcado_en'] ?? ''))
                       . ' (vehículo #' . (int)$c['inventario_vehiculo_id'] . '). El volcado no se puede repetir.']);
}
$faltan = cv_inventario_faltan($c, $pdo);
if ($faltan) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'faltan' => $faltan,
        'msg' => 'No se puede pasar al inventario: falta ' . implode(', ', $faltan) . '.']);
}

// Helpers del módulo de destino (catálogos, estados, fuentes e historial).
$flHelpers = dirname(__DIR__, 2) . '/flota/includes/helpers.php';
if (!is_file($flHelpers)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El módulo de Inventario no está instalado en el servidor: no se encuentran sus ficheros.']);
}
require_once $flHelpers;

$mapa = cv_inventario_mapa($c);
$raw  = [];
foreach ($mapa as $m) $raw[$m['clave']] = $m['raw'];

// Estado inicial del vehículo: en tránsito o en preparación (disponible como último recurso)
$estado = fl_estado_by_clave('transito') ?: (fl_estado_by_clave('preparacion') ?: fl_estado_by_clave('disponible'));
if (!$estado) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El inventario no tiene configurado ningún estado inicial (tránsito, preparación o disponible).']);
}

$ahora = cv_now();
$hoy   = cv_today();
$user  = cv_current_user_name();
$origenTexto = mb_substr((string)$raw['origen_texto'], 0, 190);

$copiados = [];   // ficheros creados: se borran si hay que revertir
$vehId = 0;

// ── Volcado CAMPO A CAMPO ───────────────────────────────────────────────────
// Cada entrada del mapa lleva su columna de destino en fl_vehiculos: se
// escriben todas las que tienen valor (los booleanos se escriben también
// cuando valen 0: «no tiene cargas» es un dato, no un hueco). Nada se acumula
// ya en `notas`: esa columna recibe SOLO las notas internas de la captación.
$fila = [];
foreach ($mapa as $m) {
    $col = (string)$m['destino'];
    $v   = $m['raw'];
    if ($v === null || $v === '') continue;              // sin valor → columna vacía
    if ($col === 'matricula') $v = (string)$v;
    if (in_array($col, ['anio', 'km', 'potencia_cv', 'puertas', 'cilindrada', 'num_propietarios',
                        'correa_km', 'captacion_id'], true)) {
        $v = (int)$v;
    }
    if (in_array($col, ['precio_compra', 'cargas_importe'], true)) $v = (float)$v;
    if ($col === 'origen_texto') $v = $origenTexto;      // recortado a 190 (VARCHAR del destino)
    $fila[$col] = $v;
}
// Booleanos: se copian SIEMPRE con su valor real (0 incluido).
foreach (['itv_vigente', 'tiene_cargas', 'embargos', 'impuesto_al_dia', 'siniestros',
          'mando_adicional', 'manuales', 'gato_herramientas', 'alfombrillas',
          'chaleco_triangulos', 'correa_cambiada', 'testigos', 'arranca_ok'] as $b) {
    $fila[$b] = (int)($raw[$b] ?? 0);
}
// Columnas que solo existen en Inventario o que fija el propio volcado.
// Se dejan vacías: ubicación en el concesionario, precio de venta al público,
// comercial de venta (que no es el captador) y cliente/operación.
$fila['estado_id']         = (int)$estado['id'];
$fila['fecha_alta']        = $hoy;
$fila['fuente_id']         = 0;   // valor real dentro de la transacción (fl_fuente_touch)
$fila['origen_cliente_id'] = (int)($c['cliente_id'] ?? 0) > 0 ? (int)$c['cliente_id'] : null;
$fila['created_at']        = $ahora;
$fila['updated_at']        = $ahora;
$fila['created_by']        = $user;
$fila = array_filter($fila, function ($v) { return $v !== null; });

// ── El destino puede no estar migrado ───────────────────────────────────────
// En producción el install de `flota` no se vuelve a lanzar: si la migración
// 2026-07-29 no se ejecutó, faltan columnas y el INSERT reventaba con
// «Unknown column 'fecha_matriculacion'». Se intentan crear (fuera de la
// transacción: en MySQL un ALTER hace COMMIT implícito) y, si alguna no se
// puede crear, se escribe el resto y se avisa —el volcado NO se aborta—.
$avisos        = [];
$colsFaltantes = [];
$esquema = cv_flota_asegurar_columnas($pdo, array_keys($fila));
if (!$esquema['sin_esquema']) {
    if ($esquema['creadas']) {
        error_log('[captacion inventario_push] Columnas creadas en fl_vehiculos: '
                  . implode(', ', $esquema['creadas']));
    }
    $colsFaltantes = $esquema['faltantes'];
    foreach ($colsFaltantes as $colFalta) unset($fila[$colFalta]);
    if ($colsFaltantes) {
        $avisos[] = cv_flota_aviso_columnas($pdo, cv_flota_etiquetas_columnas($c, $colsFaltantes));
    }
}

// Se «calienta» fl_now() ANTES de abrir la transacción: su primera llamada del
// request resuelve la zona horaria vía fl_setting_get → fl_settings_ensure, que
// puede lanzar un CREATE TABLE (DDL → COMMIT implícito en MySQL). Ejecutado
// dentro del try mataba la transacción: el volcado quedaba escrito en
// autocommit y commit() reventaba con «There is no active transaction» (falso
// error con el vehículo ya creado, y el catch borraba las fotos copiadas).
fl_now();

$trabajoCompleto = false;
try {
    $pdo->beginTransaction();

    $fuenteId = fl_fuente_touch('Captación de vehículos'
        . ((string)($c['plataforma'] ?? '') !== '' ? ' · ' . cv_opt_label('plataforma', (string)$c['plataforma']) : ''));
    if (array_key_exists('fuente_id', $fila)) {
        if ((int)$fuenteId > 0) $fila['fuente_id'] = (int)$fuenteId;
        else                    unset($fila['fuente_id']);
    }

    $cols = array_keys($fila);
    $st = $pdo->prepare('INSERT INTO fl_vehiculos (' . implode(', ', $cols) . ') VALUES ('
                        . implode(', ', array_fill(0, count($cols), '?')) . ')');
    $st->execute(array_values($fila));
    $vehId = (int)$pdo->lastInsertId();
    if ($vehId <= 0) throw new RuntimeException('No se pudo crear el vehículo en el inventario.');

    // ── Fotos: copia física + fila en fl_fotos (principal y orden intactos) ──
    $destFotos = app_module_upload_dir('flota', 'fotos');
    $stF = $pdo->prepare('SELECT * FROM cv_fotos WHERE captacion_id = ? ORDER BY es_principal DESC, orden, id');
    $stF->execute([$id]);
    $insF = $pdo->prepare('INSERT INTO fl_fotos (vehiculo_id, filename, path, es_principal, orden, size, mime, created_at, created_by)
                           VALUES (?,?,?,?,?,?,?,?,?)');
    $nFotos = 0;
    foreach ($stF->fetchAll(PDO::FETCH_ASSOC) ?: [] as $foto) {
        $origen = cv_storage_path((string)($foto['path'] ?? ''));
        if ($origen === null || !is_file($origen)) continue;
        $ext  = strtolower(pathinfo($origen, PATHINFO_EXTENSION)) ?: 'jpg';
        $slug = cv_now('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 10) . '.' . $ext;
        if (!@copy($origen, $destFotos . '/' . $slug)) {
            throw new RuntimeException('No se pudo copiar la foto «' . (string)$foto['filename'] . '» al inventario.');
        }
        $copiados[] = $destFotos . '/' . $slug;
        $insF->execute([
            $vehId,
            (string)($foto['filename'] ?: basename($origen)),
            'storage/fotos/' . $slug,
            (int)($foto['es_principal'] ?? 0) === 1 ? 1 : 0,
            (int)($foto['orden'] ?? 0),
            (int)($foto['size'] ?? 0),
            (string)($foto['mime'] ?: 'image/jpeg'),
            $ahora, $user,
        ]);
        $nFotos++;
    }

    // ── Documentos: copia física + fila en fl_documentos con el tipo equivalente
    $tiposFlota = fl_tipos_documento();
    $equiv = [
        'permiso_circulacion' => 'permiso_circulacion',
        'ficha_tecnica'       => 'ficha_tecnica',
        'contrato_compra'     => 'factura_compra',
    ];
    $destDocs = app_module_upload_dir('flota', 'docs');
    $stD = $pdo->prepare("SELECT * FROM cv_documentos WHERE captacion_id = ? AND path IS NOT NULL AND path <> '' ORDER BY id");
    $stD->execute([$id]);
    $insD = $pdo->prepare('INSERT INTO fl_documentos (vehiculo_id, tipo, filename, path, size, mime, created_at, created_by)
                           VALUES (?,?,?,?,?,?,?,?)');
    $nDocs = 0;
    foreach ($stD->fetchAll(PDO::FETCH_ASSOC) ?: [] as $doc) {
        $origen = cv_documento_path((string)($doc['path'] ?? ''));
        if ($origen === null || !is_file($origen)) continue;
        $clave = (string)($doc['item_clave'] ?? '');
        $tipo  = $equiv[$clave] ?? $clave;
        if (!isset($tiposFlota[$tipo])) $tipo = 'otro';
        $ext  = strtolower(pathinfo($origen, PATHINFO_EXTENSION)) ?: 'pdf';
        $slug = cv_now('Ymd_His') . '_' . substr(bin2hex(random_bytes(6)), 0, 10) . '.' . $ext;
        if (!@copy($origen, $destDocs . '/' . $slug)) {
            throw new RuntimeException('No se pudo copiar el documento «' . (string)$doc['filename'] . '» al inventario.');
        }
        $copiados[] = $destDocs . '/' . $slug;
        $insD->execute([
            $vehId, $tipo,
            (string)($doc['filename'] ?: basename($origen)),
            'storage/docs/' . $slug,
            (int)($doc['size'] ?? 0),
            (string)($doc['mime'] ?: 'application/octet-stream'),
            $ahora, $user,
        ]);
        $nDocs++;
    }

    // ── Enlace bidireccional + traza en el historial del vehículo ───────────
    // El enlace inverso vive en fl_vehiculos.captacion_id (columna, no texto):
    // la ficha del vehículo pinta con él «Ver la captación de origen».
    fl_historial_log($vehId, 'sistema', 'Alta desde captación', null,
        'Vehículo creado desde la captación #' . $id . ' (' . cv_captacion_label($c) . ') · '
        . 'router.php?view=capt_ficha&id=' . $id, $user);
    $nCampos = count(array_filter($fila, function ($v) { return $v !== '' && $v !== null; }));
    fl_historial_log($vehId, 'sistema', 'Datos volcados desde la captación', null,
        $nCampos . ' campos copiados de la captación #' . $id
        . ' (identificación, situación legal, equipamiento y estado físico).', $user);

    $pdo->prepare('UPDATE cv_captaciones SET inventario_vehiculo_id = ?, volcado_en = ?, volcado_por = ?,
                                             updated_at = ?, updated_by = ?
                    WHERE id = ?')
        ->execute([$vehId, $ahora, $user, $ahora, $user, $id]);

    $trabajoCompleto = true;
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { try { $pdo->rollBack(); } catch (Throwable $e2) {} }
    error_log('[captacion inventario_push] ' . $e->getMessage());
    // Red de seguridad: si la transacción murió por un COMMIT implícito (DDL de
    // algún helper) el trabajo puede estar YA persistido aunque aquí haya
    // excepción. Si el vehículo existe en la BD, borrar los ficheros copiados
    // dejaría filas de fl_fotos/fl_documentos apuntando a ficheros inexistentes.
    $persistido = false;
    if ($vehId > 0) {
        try {
            $st = $pdo->prepare('SELECT COUNT(*) FROM fl_vehiculos WHERE id = ?');
            $st->execute([$vehId]);
            $persistido = (int)$st->fetchColumn() > 0;
        } catch (Throwable $e2) {}
    }
    if (!$persistido) {
        foreach ($copiados as $f) { @unlink($f); }
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'msg' => 'No se pudo pasar el vehículo al inventario: ' . $e->getMessage()]);
    }
    if (!$trabajoCompleto) {
        return cv_action_respond(['ok' => false, 'type' => 'error',
            'vehiculo_id' => $vehId,
            'url'         => 'router.php?view=flota_vehiculo&id=' . $vehId,
            'msg' => 'El volcado se interrumpió a medias (' . $e->getMessage() . ') pero el vehículo #' . $vehId
                   . ' SÍ llegó a crearse en el inventario: revísalo y completa a mano fotos o documentos que falten.']);
    }
    // Todo el trabajo terminó y quedó persistido: el fallo fue solo del commit
    // final. Se asegura el enlace en la captación y se responde éxito con aviso.
    try {
        $pdo->prepare('UPDATE cv_captaciones SET inventario_vehiculo_id = ?, volcado_en = ?, volcado_por = ?,
                                                 updated_at = ?, updated_by = ?
                        WHERE id = ?')
            ->execute([$vehId, $ahora, $user, $ahora, $user, $id]);
    } catch (Throwable $e2) {}
    $avisos[] = 'El vehículo se creó correctamente, pero la transacción se cerró antes del commit final ('
              . $e->getMessage() . '): conviene revisar la ficha #' . $vehId . ' en el inventario.';
}

cv_audit($id, 'inventario', 'Volcado a Inventario', null,
    'Vehículo #' . $vehId . ' · ' . (string)$raw['matricula'],
    'Se creó el vehículo en el inventario con ' . $nFotos . ' foto(s) y ' . $nDocs . ' documento(s).'
    . ($esquema['creadas'] ? ' Columnas creadas automáticamente en fl_vehiculos: '
                             . implode(', ', $esquema['creadas']) . '.' : '')
    . ($avisos ? ' ' . implode(' ', $avisos) : ''));

return cv_action_respond([
    'ok'                 => true,
    'vehiculo_id'        => $vehId,
    'url'                => 'router.php?view=flota_vehiculo&id=' . $vehId,
    'fotos'              => $nFotos,
    'documentos'         => $nDocs,
    'columnas_creadas'   => $esquema['creadas'],
    'columnas_faltantes' => $colsFaltantes,
    'avisos'             => $avisos,
    'type'               => $avisos ? 'warning' : 'success',
    'msg'                => $avisos
        ? implode(' ', $avisos)
        : 'Vehículo añadido al inventario correctamente',
]);
