<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · import_preview — paso 2 del asistente de importación.
 *
 * Recibe $_FILES['fichero'] (CSV; .xls/.xlsx se intenta leer como CSV y si es un
 * binario real se pide guardarlo como CSV). Detecta el separador (; o ,) y mapea
 * las columnas por NOMBRE VISIBLE o por clave contra el motor de campos
 * (cv_campos_exportables), sin distinguir mayúsculas ni acentos.
 *
 * Valida fila a fila y NO escribe nada:
 *  - campos obligatorios ausentes y formatos inválidos (número, decimal, fecha,
 *    email, teléfono, enlace, sí/no);
 *  - desplegables por etiqueta o por clave; lo desconocido cae en el valor por
 *    defecto de la lista y se avisa en el informe;
 *  - matrícula o teléfono repetidos DENTRO del propio fichero;
 *  - duplicados contra la base de datos pasando por el motor cv_dup_buscar:
 *    nivel «bloqueo» descarta la fila; «aviso», «archivo» y «libre» se muestran
 *    como advertencia con su porcentaje y el comercial que ya la lleva.
 *
 * Devuelve cv_action_respond({ok, total, validas, descartadas, errores, resumen}).
 * Las filas válidas y las descartadas viajan al paso 3 en el hidden JSON de la
 * vista (import_commit las revalida antes de insertar).
 *
 * v1.5.0 — detección automática del CSV del scrapper (scrapper_contract.md):
 * si el fichero trae ≥4 cabeceras firma del scrapper, se procesa en modo
 * `scrapper` (sin exigir matrícula; identidad = enlace O portal+ID O teléfono)
 * y cada fila se CLASIFICA contra la base de datos: nueva / actualizada /
 * sin_cambios / ya_gestionada / republicada / comprada, con `accion`
 * (nueva|actualizar:ID|omitir) que import_commit revalida. El modo plantilla
 * queda intacto.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_importar.crear'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

$pdo = $GLOBALS['pdo'];

/** Campos que forman las columnas de la plantilla (clave => definición). */
if (!function_exists('cv_import_campos')) {
    function cv_import_campos(): array {
        $out = [];
        foreach (cv_campos_exportables() as $clave => $campo) {
            if (in_array((string)$campo['tipo'], ['imagen', 'archivo', 'galeria', 'calculado'], true)) continue;
            if ($clave === 'comercial_id') continue;   // lo sella import_commit
            $out[(string)$clave] = $campo;
        }
        return $out;
    }
}
/** minúsculas sin acentos ni espacios sobrantes, para casar cabeceras y opciones. */
if (!function_exists('cv_import_norm')) {
    function cv_import_norm(string $v): string {
        $v = cv_sin_acentos(trim($v));
        return (string)preg_replace('/\s+/', ' ', $v);
    }
}
/** Fecha es-ES o ISO → Y-m-d (cadena vacía si no se puede interpretar). */
if (!function_exists('cv_import_fecha')) {
    function cv_import_fecha(string $v): string {
        $v = trim($v);
        if ($v === '') return '';
        if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $v, $m)) {
            $v = sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) return '';
        $iso = substr($v, 0, 10);
        [$y, $mo, $d] = array_map('intval', explode('-', $iso));
        return checkdate($mo, $d, $y) ? $iso : '';
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// MODO SCRAPPER (v1.5.0) — helpers duplicados en import_preview/import_commit
// (mismo criterio que cv_import_campos: cada acción es autónoma; si tocas uno,
// toca el otro IGUAL).
// ═══════════════════════════════════════════════════════════════════════════

/** Cabeceras firma del scrapper (normalizadas): con ≥4 presentes en una línea, el fichero es del scrapper. */
if (!function_exists('cv_scrap_firma')) {
    function cv_scrap_firma(): array {
        return array_map('cv_import_norm',
            ['Portal', 'ID Anuncio', 'Enlace', 'Tipo Vendedor', 'Nombre Vendedor', 'Numero', 'F. Publicación', 'Estado Captación']);
    }
}
/** Cabecera del scrapper (normalizada) → campo destino o pseudo-campo (__portal, __precio, __estado, __agente, __resultado, __notas, __ignorar). */
if (!function_exists('cv_scrap_alias')) {
    function cv_scrap_alias(): array {
        $raw = [
            'Portal' => '__portal',
            'ID Anuncio' => 'anuncio_portal_id',
            'Título' => 'anuncio_titulo',
            'Enlace' => 'anuncio_url',
            'Marca' => 'marca',
            'Modelo' => 'modelo',
            'Año' => 'anio',
            'Kilómetros' => 'km',
            'Combustible' => 'combustible',
            'Cambio' => 'cambio',
            'Potencia (CV)' => 'potencia_cv',
            'Potencia' => 'potencia_cv',
            'Precio (€)' => '__precio',
            'Precio Formato' => '__ignorar',
            'Precio Anterior' => 'anuncio_precio_anterior',
            'Ratio €/Km' => '__ignorar',
            'Ratio EUR/Km' => '__ignorar',
            'Ciudad' => 'poblacion',
            'Provincia' => 'provincia',
            'Tipo Vendedor' => 'prop_tipo',
            'Nombre Vendedor' => 'prop_nombre',
            'Numero' => 'prop_tel1',
            'Número' => 'prop_tel1',
            '¿Tiene Tel.?' => '__ignorar',
            '¿Tiene Tel?' => '__ignorar',
            'Tiene Tel.' => '__ignorar',
            '¿Sospechoso?' => 'anuncio_sospechoso',
            'Sospechoso' => 'anuncio_sospechoso',
            'Motivo Sospecha' => 'anuncio_sospecha_motivo',
            'F. Publicación' => 'anuncio_publicado_en',
            'Fecha Publicación' => 'anuncio_publicado_en',
            'Fecha' => 'scrap_extraido_en',
            'Nº Fotos' => 'anuncio_num_fotos',
            'N. Fotos' => 'anuncio_num_fotos',
            'Fotos' => 'anuncio_num_fotos',
            'Descripción' => 'anuncio_descripcion',
            'Estado Captación' => '__estado',
            'Agente Asignado' => '__agente',
            'Agente' => '__agente',
            'Oferta (€)' => 'oferta_importe',
            'Oferta' => 'oferta_importe',
            'Comision' => 'comision_importe',
            'Comisión' => 'comision_importe',
            'Resultado Contacto' => '__resultado',
            'Notas' => '__notas',
        ];
        $out = [];
        foreach ($raw as $k => $v) $out[cv_import_norm($k)] = $v;
        return $out;
    }
}
/** ¿Es la fila decorativa de grupos del scrapper (IDENTIFICACIÓN / VEHÍCULO / PRECIO / …)? */
if (!function_exists('cv_scrap_es_grupo')) {
    function cv_scrap_es_grupo(array $celdas): bool {
        $grupos = ['identificacion', 'vehiculo', 'precio', 'ubicacion', 'telefono', 'fechas', 'descripcion', 'gestion'];
        $hits = 0; $otras = 0;
        foreach ($celdas as $c) {
            $n = cv_import_norm((string)$c);
            if ($n === '') continue;
            if (in_array($n, $grupos, true)) $hits++; else $otras++;
        }
        return $hits >= 2 && $hits >= $otras;
    }
}
if (!function_exists('cv_scrap_slug')) {
    function cv_scrap_slug(string $s): string {
        $s = cv_sin_acentos(trim($s));
        $s = (string)preg_replace('/[^a-z0-9]+/', '_', $s);
        return trim($s, '_');
    }
}
/** Host del enlace → nombre de portal conocido ('' si no se reconoce). */
if (!function_exists('cv_scrap_portal_desde_url')) {
    function cv_scrap_portal_desde_url(string $url): string {
        $u = strtolower($url);
        if (strpos($u, 'milanuncios') !== false) return 'milanuncios';
        if (strpos($u, 'wallapop') !== false)    return 'wallapop';
        if (strpos($u, 'coches.net') !== false)  return 'coches.net';
        return '';
    }
}
/**
 * Texto del portal → [clave de cv_opciones('plataforma')|null, esNueva].
 * milanuncios/wallapop/coches.net van a sus claves de sistema; el resto casa
 * por clave o etiqueta normalizada y, si no existe y $crear, se registra como
 * opción es_sistema=0 (el preview NO crea nada: pasa esNueva=true y avisa).
 */
if (!function_exists('cv_scrap_plataforma')) {
    function cv_scrap_plataforma(string $texto, bool $crear = false): array {
        $t = cv_import_norm($texto);
        if ($t === '') return [null, false];
        $ops = [];
        try { $ops = cv_opciones('plataforma', true); } catch (Throwable $e) { $ops = []; }
        $fijos = ['milanuncios' => 'milanuncios', 'wallapop' => 'wallapop',
                  'coches.net' => 'coches_net', 'coches net' => 'coches_net', 'cochesnet' => 'coches_net', 'coches_net' => 'coches_net'];
        if (isset($fijos[$t]) && (!$ops || isset($ops[$fijos[$t]]))) return [$fijos[$t], false];
        foreach ($ops as $clave => $o) {
            if ($t === cv_import_norm((string)$clave) || $t === cv_import_norm((string)($o['etiqueta'] ?? ''))) {
                return [(string)$clave, false];
            }
        }
        $clave = cv_scrap_slug($texto);
        if ($clave === '') return [null, false];
        if (isset($ops[$clave])) return [$clave, false];
        if (!$crear) return [$clave, true];
        try {
            $orden = 0;
            try { $orden = (int)$GLOBALS['pdo']->query("SELECT MAX(orden) FROM cv_opciones WHERE lista = 'plataforma'")->fetchColumn(); } catch (Throwable $e) {}
            $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_opciones
                (lista, clave, etiqueta, color, icono, orden, es_defecto, oculto, es_sistema, created_at)
                VALUES (?,?,?,?,?,?,0,0,0,?)');
            $st->execute(['plataforma', $clave, trim($texto) !== '' ? trim($texto) : $clave, 'slate', 'globe', $orden + 10, cv_now()]);
            if (function_exists('cv_opciones_reset')) cv_opciones_reset();
        } catch (Throwable $e) { /* UNIQUE(lista,clave): otra petición la creó a la vez; vale igual */ }
        return [$clave, true];
    }
}
/** Campos cuyo cambio hace que una fila cuente como «actualizada» (y generan evento). */
if (!function_exists('cv_scrap_campos_seguidos')) {
    function cv_scrap_campos_seguidos(): array {
        return ['precio_pedido', 'km', 'anuncio_titulo', 'anuncio_num_fotos', 'anuncio_descripcion', 'anuncio_precio_anterior'];
    }
}
/** Columnas de anuncio que SÍ se refrescan aunque la captación ya esté gestionada (nunca estado/comercial/datos comerciales). */
if (!function_exists('cv_scrap_cols_anuncio')) {
    function cv_scrap_cols_anuncio(): array {
        return ['anuncio_portal_id', 'anuncio_titulo', 'anuncio_descripcion', 'anuncio_num_fotos',
                'anuncio_precio_anterior', 'anuncio_publicado_en', 'scrap_extraido_en',
                'anuncio_sospechoso', 'anuncio_sospecha_motivo', 'anuncio_url', 'precio_pedido', 'precio_anunciado'];
    }
}
/** ¿El valor del fichero cambia el de la BD? Celda vacía = sin información (nunca borra). */
if (!function_exists('cv_scrap_valor_cambia')) {
    function cv_scrap_valor_cambia(string $campo, $nuevo, $viejo): bool {
        $n = trim((string)$nuevo);
        if ($n === '') return false;
        $v = trim((string)$viejo);
        if (in_array($campo, ['precio_pedido', 'precio_anunciado', 'anuncio_precio_anterior', 'oferta_importe', 'comision_importe'], true)) {
            if (!is_numeric($n)) return false;
            return !is_numeric($v) || abs((float)$n - (float)$v) >= 0.005;
        }
        if (in_array($campo, ['km', 'anuncio_num_fotos', 'anio', 'potencia_cv', 'anuncio_sospechoso'], true)) {
            return (int)$n !== (int)$v;
        }
        return $n !== $v;
    }
}
/**
 * Localiza la captación existente de una fila del scrapper:
 * (plataforma, anuncio_portal_id) → URL normalizada → motor difuso cv_dup_buscar
 * (detecta republicados con otro id). Devuelve la fila completa + '_via' o null.
 */
if (!function_exists('cv_scrap_existente')) {
    function cv_scrap_existente(array $d): ?array {
        $pdo  = $GLOBALS['pdo'];
        $plat = trim((string)($d['plataforma'] ?? ''));
        $pid  = trim((string)($d['anuncio_portal_id'] ?? ''));
        if ($plat !== '' && $pid !== '') {
            try {
                $st = $pdo->prepare('SELECT * FROM cv_captaciones
                                     WHERE deleted_at IS NULL AND plataforma = ? AND anuncio_portal_id = ?
                                     ORDER BY id DESC LIMIT 1');
                $st->execute([$plat, $pid]);
                $c = $st->fetch(PDO::FETCH_ASSOC);
                if ($c) { $c['_via'] = 'portal_id'; return $c; }
            } catch (Throwable $e) {}
        }
        $url = cv_norm_url((string)($d['anuncio_url'] ?? ''));
        if ($url !== '') {
            try {
                $st = $pdo->prepare("SELECT * FROM cv_captaciones
                                     WHERE deleted_at IS NULL AND anuncio_url IS NOT NULL AND anuncio_url <> ''
                                       AND anuncio_url LIKE ? ORDER BY id DESC LIMIT 25");
                $st->execute(['%' . substr($url, 0, 60) . '%']);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
                    if (cv_norm_url((string)$c['anuncio_url']) === $url) { $c['_via'] = 'url'; return $c; }
                }
            } catch (Throwable $e) {}
        }
        try {
            $cands = cv_dup_buscar([
                'tel1'      => (string)($d['prop_tel1'] ?? ''),
                'nombre'    => (string)($d['prop_nombre'] ?? ''),
                'poblacion' => (string)($d['poblacion'] ?? ''),
                'url'       => (string)($d['anuncio_url'] ?? ''),
            ]);
            $min = (int)cv_dup_umbrales()['bloqueo'];
            foreach ($cands as $c) {
                if ((int)$c['pct'] < $min) continue;
                $full = cv_fetch('cv_captaciones', (int)$c['captacion']['id']);
                if ($full && empty($full['deleted_at'])) { $full['_via'] = 'difuso'; $full['_motivo'] = (string)$c['motivo']; return $full; }
            }
        } catch (Throwable $e) {}
        return null;
    }
}
/**
 * Clasifica una fila del scrapper contra la BD. Devuelve
 * ['tipo' => nueva|actualizada|sin_cambios|ya_gestionada|republicada|comprada,
 *  'accion' => nueva|actualizar:ID|omitir, 'existente' => fila|null,
 *  'cambios' => [campo => [antes, después]] (solo campos seguidos)].
 */
if (!function_exists('cv_scrap_clasificar')) {
    function cv_scrap_clasificar(array $d): array {
        $ex = cv_scrap_existente($d);
        if (!$ex) return ['tipo' => 'nueva', 'accion' => 'nueva', 'existente' => null, 'cambios' => []];
        $id = (int)$ex['id'];
        if ((string)($ex['estado'] ?? '') === 'comprada' || !empty($ex['inventario_vehiculo_id'])) {
            return ['tipo' => 'comprada', 'accion' => 'omitir', 'existente' => $ex, 'cambios' => []];
        }
        $cambios = [];
        foreach (cv_scrap_campos_seguidos() as $campo) {
            if (array_key_exists($campo, $d) && cv_scrap_valor_cambia($campo, $d[$campo], $ex[$campo] ?? null)) {
                $cambios[$campo] = [(string)($ex[$campo] ?? ''), trim((string)$d[$campo])];
            }
        }
        if ((string)($ex['anuncio_estado'] ?? '') === 'retirado' || !empty($ex['archivado_en']) || (string)($ex['estado'] ?? '') === 'archivada') {
            return ['tipo' => 'republicada', 'accion' => 'actualizar:' . $id, 'existente' => $ex, 'cambios' => $cambios];
        }
        $gestionada = !in_array((string)($ex['estado'] ?? ''), ['nueva', 'pendiente_llamada'], true);
        if (!$gestionada) {
            try {
                $st = $GLOBALS['pdo']->prepare('SELECT COUNT(*) FROM cv_contactos WHERE captacion_id = ?');
                $st->execute([$id]);
                $gestionada = (int)$st->fetchColumn() > 0;
            } catch (Throwable $e) {}
        }
        if ($gestionada) return ['tipo' => 'ya_gestionada', 'accion' => 'actualizar:' . $id, 'existente' => $ex, 'cambios' => $cambios];
        return $cambios
            ? ['tipo' => 'actualizada', 'accion' => 'actualizar:' . $id, 'existente' => $ex, 'cambios' => $cambios]
            : ['tipo' => 'sin_cambios', 'accion' => 'actualizar:' . $id, 'existente' => $ex, 'cambios' => []];
    }
}
/** «CITA:? 25/06/2026 06:00 pm» (tolerante) dentro de las notas → 'Y-m-d H:i:s'|null. Sin hora → 09:00. */
if (!function_exists('cv_scrap_cita')) {
    function cv_scrap_cita(string $notas): ?string {
        if (!preg_match('~cita:?\s*(\d{1,2}[/\-.]\d{1,2}[/\-.]\d{1,4})(?:\s+(\d{1,2})[:.h](\d{2}))?\s*(am|pm)?~i', $notas, $m)) return null;
        $fecha = cv_scrap_fecha($m[1]);
        if ($fecha === null) return null;
        $h   = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : 9;
        $min = isset($m[3]) && $m[3] !== '' ? (int)$m[3] : 0;
        $ampm = strtolower((string)($m[4] ?? ''));
        if ($ampm === 'pm' && $h < 12) $h += 12;
        if ($ampm === 'am' && $h === 12) $h = 0;
        if ($h > 23) $h = 23;
        if ($min > 59) $min = 59;
        return $fecha . ' ' . sprintf('%02d:%02d:00', $h, $min);
    }
}
/** Texto libre del scrapper → [clave de contacto_resultado, reconocido]. No mapeable → 'contactado' + false. */
if (!function_exists('cv_scrap_resultado_contacto')) {
    function cv_scrap_resultado_contacto(string $texto): array {
        $t = cv_import_norm($texto);
        if ($t === '') return ['', false];
        $ops = [];
        try { $ops = cv_opciones('contacto_resultado', true); } catch (Throwable $e) { $ops = []; }
        foreach ($ops as $clave => $o) {
            if ($t === cv_import_norm((string)$clave) || $t === cv_import_norm((string)($o['etiqueta'] ?? ''))) return [(string)$clave, true];
        }
        $sin = ['no contesta' => 'no_contesta', 'no responde' => 'no_contesta',
                'descartado' => 'rechaza', 'rechazado' => 'rechaza', 'no interesa' => 'rechaza', 'no le interesa' => 'rechaza',
                'interesado' => 'interesado', 'interesada' => 'interesado',
                'cita' => 'cita_agendada', 'cita agendada' => 'cita_agendada',
                'volver a llamar' => 'volver_llamar', 'llamar mas tarde' => 'volver_llamar'];
        if (isset($sin[$t]) && (!$ops || isset($ops[$sin[$t]]))) return [$sin[$t], true];
        return ['contactado', false];
    }
}
/** Lotes scrapper más recientes que incluyeron un portal (fila completa), DESC. */
if (!function_exists('cv_scrap_lotes_portal')) {
    function cv_scrap_lotes_portal(string $portal, int $limite = 10): array {
        if ($portal === '' || $limite <= 0) return [];
        try {
            $st = $GLOBALS['pdo']->query("SELECT id, portales, created_at FROM cv_import_lotes WHERE modo = 'scrapper' ORDER BY id DESC LIMIT 200");
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $l) {
                if (in_array($portal, array_map('trim', explode(',', (string)$l['portales'])), true)) {
                    $out[] = $l;
                    if (count($out) >= $limite) break;
                }
            }
            return $out;
        } catch (Throwable $e) { return []; }
    }
}

// ── Fichero recibido ────────────────────────────────────────────────────────
$f = $_FILES['fichero'] ?? null;
if (!is_array($f) || (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($f['tmp_name']) || !is_file((string)$f['tmp_name'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se recibió ningún fichero. Selecciona un CSV y vuelve a intentarlo.']);
}
$ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['csv', 'txt', 'xls', 'xlsx'], true)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Formato no admitido (.' . $ext . '). Sube un fichero CSV: puedes generarlo desde la plantilla.']);
}
$raw = (string)file_get_contents((string)$f['tmp_name']);
if (trim($raw) === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El fichero está vacío.']);
}
// Un .xls/.xlsx de verdad es binario (ZIP «PK» u OLE2): aquí solo se lee texto.
if (in_array($ext, ['xls', 'xlsx'], true) && (strncmp($raw, 'PK', 2) === 0 || strncmp($raw, "\xD0\xCF\x11\xE0", 4) === 0)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El fichero es un Excel binario y no se puede leer directamente. Ábrelo en Excel o LibreOffice, '
               . 'guárdalo como «CSV (separado por punto y coma)» y vuelve a subirlo.']);
}
if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);   // BOM UTF-8
if (!preg_match('//u', $raw)) {                                       // CSV en latin1
    $conv = @iconv('Windows-1252', 'UTF-8//IGNORE', $raw);
    if ($conv !== false && $conv !== '') $raw = $conv;
}

$lineas = preg_split('/\r\n|\r|\n/', $raw) ?: [];
$lineas = array_values(array_filter($lineas, function ($l) { return trim((string)$l) !== ''; }));
if (count($lineas) < 2) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El fichero no tiene filas de datos (solo la cabecera, o ninguna).']);
}

// ── Detección de formato: CSV del scrapper o plantilla del módulo ──────────
// El scrapper puede traer encima de la cabecera una fila decorativa de grupos
// (IDENTIFICACIÓN/VEHÍCULO/…) o una fila «Fuentes: …»: se busca la cabecera en
// las 3 primeras líneas y es scrapper si trae ≥4 cabeceras firma.
$firma = cv_scrap_firma();
$modo = 'plantilla';
$headerIdx = 0;
$sep = ';';
$maxScan = min(2, count($lineas) - 2);
for ($i = 0; $i <= $maxScan; $i++) {
    $sepI = substr_count($lineas[$i], ';') >= substr_count($lineas[$i], ',') ? ';' : ',';
    $hits = 0;
    foreach (str_getcsv($lineas[$i], $sepI, '"', '\\') as $h) {
        if (in_array(cv_import_norm((string)$h), $firma, true)) $hits++;
    }
    if ($hits >= 4) { $modo = 'scrapper'; $headerIdx = $i; $sep = $sepI; break; }
}
if ($modo === 'plantilla') {
    $sep = substr_count($lineas[0], ';') >= substr_count($lineas[0], ',') ? ';' : ',';
}
$nombreFichero = mb_substr(trim((string)$f['name']), 0, 255);

if ($modo === 'scrapper') {
    // ── Cabeceras del scrapper (alias propios; las de la plantilla también valen) ──
    $alias   = cv_scrap_alias();
    $campos  = cv_import_campos();
    $aliasPl = [];
    foreach ($campos as $clave => $campo) {
        $aliasPl[cv_import_norm((string)$campo['etiqueta'])] = $clave;
        $aliasPl[cv_import_norm((string)$clave)]             = $clave;
    }
    $colIdx = [];
    $noReconocidas = [];
    foreach (str_getcsv($lineas[$headerIdx], $sep, '"', '\\') as $i => $h) {
        $n = cv_import_norm((string)$h);
        if ($n === '') continue;
        if (isset($alias[$n])) {
            if ($alias[$n] === '__ignorar') continue;               // Precio Formato, Ratio €/Km, ¿Tiene Tel.? — sin aviso
            if (!isset($colIdx[$alias[$n]])) $colIdx[$alias[$n]] = $i;
        } elseif (isset($aliasPl[$n])) {
            if (!isset($colIdx[$aliasPl[$n]])) $colIdx[$aliasPl[$n]] = $i;
        } else {
            $noReconocidas[] = trim((string)$h);
        }
    }

    // Catálogos tolerantes para los desplegables del vehículo/propietario
    $listasSel = [];
    foreach (['combustible' => 'combustible', 'cambio' => 'cambio', 'prop_tipo' => 'tipo_propietario'] as $campoK => $lista) {
        $map = [];
        foreach (cv_opciones($lista) as $k => $o) {
            $map[cv_import_norm((string)$k)]             = (string)$k;
            $map[cv_import_norm((string)$o['etiqueta'])] = (string)$k;
        }
        $listasSel[$campoK] = ['lista' => $lista, 'map' => $map, 'defecto' => cv_opt_defecto($lista)];
    }
    // Usuarios del core para «Agente Asignado» (por nombre normalizado)
    $usuarios = [];
    foreach (cv_users_options() as $uid => $uname) {
        $usuarios[cv_norm_nombre((string)$uname)] = ['id' => (int)$uid, 'nombre' => (string)$uname];
    }

    $validas = []; $descartadas = []; $errores = [];
    $stats = ['nuevas' => 0, 'actualizadas' => 0, 'sin_cambios' => 0, 'ya_gestionadas' => 0,
              'republicadas' => 0, 'duplicadas' => 0, 'errores' => 0];
    $clavesLote = [];          // identidad → fila (repetidos dentro del fichero)
    $portalesVistos = [];      // clave de plataforma => true
    $idsEnFichero = [];        // plataforma => set de anuncio_portal_id (para retiradas previstas)
    $anioMax = (int)cv_now('Y') + 1;

    for ($n = $headerIdx + 1, $nl = count($lineas); $n < $nl; $n++) {
        $fila  = $n + 1;
        $celda = str_getcsv($lineas[$n], $sep, '"', '\\');
        $llenas = [];
        foreach ($celda as $c) { if (trim((string)$c) !== '') $llenas[] = trim((string)$c); }
        if (!$llenas) continue;
        if (count($llenas) === 1) continue;                        // fila separador (solo el nombre del portal)
        if (stripos($llenas[0], 'fuentes') === 0) continue;        // fila «Fuentes: …»
        if (cv_scrap_es_grupo($celda)) continue;                   // fila de grupos repetida

        $get = function (string $k) use ($colIdx, $celda): string {
            $i = $colIdx[$k] ?? null;
            return $i === null ? '' : trim((string)($celda[$i] ?? ''));
        };
        $avisos = []; $datos = []; $extra = [];

        // Portal → plataforma (si falta, se deriva del enlace)
        $enlace = $get('anuncio_url');
        if ($enlace !== '' && !preg_match('#^https?://#i', $enlace)) $enlace = 'https://' . ltrim($enlace, '/');
        if ($enlace !== '') $datos['anuncio_url'] = $enlace;
        $portalRaw = $get('__portal');
        if ($portalRaw === '' && $enlace !== '') $portalRaw = cv_scrap_portal_desde_url($enlace);
        [$plat, $platNueva] = cv_scrap_plataforma($portalRaw, false);
        if ($plat !== null) $datos['plataforma'] = $plat;
        if ($platNueva) {
            $extra['plataforma_nueva'] = trim($portalRaw);
            $avisos[] = 'Portal «' . trim($portalRaw) . '» no existe como plataforma: se creará al confirmar';
        }

        // ID del anuncio (si viene vacío, se extrae del enlace)
        $pid = $get('anuncio_portal_id');
        if ($pid === '' && $enlace !== '') $pid = (string)(cv_anuncio_id_desde_url($enlace) ?? '');
        if ($pid !== '') $datos['anuncio_portal_id'] = $pid;

        // Texto directo
        foreach (['marca', 'modelo', 'provincia', 'poblacion', 'prop_nombre', 'anuncio_titulo',
                  'anuncio_descripcion', 'anuncio_sospecha_motivo'] as $k) {
            $v = $get($k);
            if ($v !== '') $datos[$k] = $v;
        }
        // Enteros
        foreach (['anio' => 'Año', 'potencia_cv' => 'Potencia (CV)', 'anuncio_num_fotos' => 'Nº Fotos'] as $k => $et) {
            $rawV = $get($k);
            if ($rawV === '') continue;
            $num = preg_replace('/[^\d]/', '', $rawV);
            if ($num === '') { $avisos[] = $et . ': «' . $rawV . '» no es un número, se ignora'; continue; }
            if ($k === 'anio' && ((int)$num < 1900 || (int)$num > $anioMax)) {
                $avisos[] = 'Año «' . $rawV . '» fuera de rango (1900-' . $anioMax . '): se ignora';
                continue;
            }
            $datos[$k] = (string)(int)$num;
        }
        $rawV = $get('km');
        if ($rawV !== '') {
            $num = preg_replace('/[^\d]/', '', $rawV);
            if ($num !== '') $datos['km'] = (string)(int)$num;
        }
        // Dinero del scrapper: SIEMPRE cv_scrap_precio (jamás cv_dec: 11.990 son 11990 €)
        $rawV = $get('__precio');
        if ($rawV !== '') {
            $p = cv_scrap_precio($rawV);
            if ($p === null) $avisos[] = 'Precio «' . $rawV . '» no interpretable, se deja vacío';
            else { $datos['precio_pedido'] = (string)$p; $datos['precio_anunciado'] = (string)$p; }
        }
        foreach (['anuncio_precio_anterior' => 'Precio Anterior', 'oferta_importe' => 'Oferta (€)', 'comision_importe' => 'Comisión'] as $k => $et) {
            $rawV = $get($k);
            if ($rawV === '') continue;
            $p = cv_scrap_precio($rawV);
            if ($p === null) $avisos[] = $et . ': «' . $rawV . '» no interpretable, se ignora';
            else $datos[$k] = (string)$p;
        }
        // Fechas muy sucias (24/06/0206 → 2026-06-24)
        foreach (['anuncio_publicado_en' => 'F. Publicación', 'scrap_extraido_en' => 'Fecha'] as $k => $et) {
            $rawV = $get($k);
            if ($rawV === '') continue;
            $fecha = cv_scrap_fecha($rawV);
            if ($fecha === null) $avisos[] = $et . ': fecha «' . $rawV . '» no interpretable, se deja vacía';
            else $datos[$k] = $fecha;
        }
        // Desplegables tolerantes
        foreach ($listasSel as $campoK => $cat) {
            $rawV = $get($campoK);
            if ($rawV === '') continue;
            $k = $cat['map'][cv_import_norm($rawV)] ?? null;
            if ($k === null) {
                $k = $cat['defecto'];
                $avisos[] = '«' . $rawV . '» no está en la lista de ' . $cat['lista'] . ' → '
                          . ($k !== null ? cv_opt_label($cat['lista'], $k) : 'se deja vacío');
            }
            if ($k !== null && $k !== '') $datos[$campoK] = $k;
        }
        // ¿Sospechoso?
        $rawV = $get('anuncio_sospechoso');
        if ($rawV !== '') {
            $sn = cv_import_norm($rawV);
            $datos['anuncio_sospechoso'] = in_array($sn, ['si', 's', '1', 'true', 'x', 'verdadero', 'yes', 'y'], true) ? '1' : '0';
        }
        // Teléfono con espacios («689 541 452» → «689541452»)
        $rawV = $get('prop_tel1');
        if ($rawV !== '') {
            $tel = (string)preg_replace('/[\s.\-]+/', '', $rawV);
            if ($tel !== '') $datos['prop_tel1'] = $tel;
        }
        // Estado Captación en texto libre
        $rawEstado = $get('__estado');
        $motivoEstado = null;
        $estadoK = $rawEstado === '' ? null : cv_estado_desde_texto($rawEstado, $motivoEstado);
        if ($estadoK !== null) {
            $datos['estado'] = $estadoK;
            if ($motivoEstado !== null) $datos['motivo_rechazo'] = $motivoEstado;
        } else {
            $datos['estado'] = 'nueva';
            if ($rawEstado !== '') $avisos[] = 'Estado «' . $rawEstado . '» no reconocido: se deja en «' . cv_opt_label('estado', 'nueva') . '»';
        }
        // Agente Asignado → comercial por nombre contra los usuarios del core
        $rawV = $get('__agente');
        if ($rawV !== '') {
            $u = $usuarios[cv_norm_nombre($rawV)] ?? null;
            if ($u !== null) { $extra['comercial_id'] = $u['id']; $extra['comercial_nombre'] = $u['nombre']; }
            else $avisos[] = 'Agente «' . $rawV . '» no coincide con ningún usuario: se asignará a quien importa';
        }
        // Resultado Contacto → cv_contactos en el commit (solo en altas)
        $rawV = $get('__resultado');
        if ($rawV !== '') {
            [$resK, $reconocido] = cv_scrap_resultado_contacto($rawV);
            $extra['contacto'] = ['resultado' => $resK, 'texto' => $rawV, 'reconocido' => $reconocido ? 1 : 0];
            if (!$reconocido) $avisos[] = 'Resultado de contacto «' . $rawV . '» no reconocido: se registrará como «Contactado» con el texto en la llamada';
        }
        // Notas → cv_notas íntegra; patrón de cita → seguimiento
        $rawV = $get('__notas');
        if ($rawV !== '') {
            $extra['nota'] = $rawV;
            $cita = cv_scrap_cita($rawV);
            if ($cita !== null) {
                $extra['cita'] = $cita;
                $avisos[] = 'Cita detectada en las notas: se programará un seguimiento el ' . cv_datetime_es($cita);
            }
        }

        $veh = trim((string)($datos['marca'] ?? '') . ' ' . (string)($datos['modelo'] ?? ''));
        if ($veh === '') $veh = mb_substr((string)($datos['anuncio_titulo'] ?? ''), 0, 40);
        $etiqueta = [
            'fila'        => $fila,
            'matricula'   => $pid !== '' ? '#' . $pid : '—',
            'vehiculo'    => $veh !== '' ? $veh : '—',
            'propietario' => (string)($datos['prop_nombre'] ?? '') !== '' ? (string)$datos['prop_nombre'] : '—',
            'telefono'    => (string)($datos['prop_tel1'] ?? '') !== '' ? (string)$datos['prop_tel1'] : '—',
        ];

        // Identidad mínima: enlace O (plataforma + ID de anuncio) O teléfono
        $urlN = cv_norm_url((string)($datos['anuncio_url'] ?? ''));
        $telN = cv_norm_tel((string)($datos['prop_tel1'] ?? ''));
        $tienePar = isset($datos['plataforma']) && $pid !== '';
        if ($urlN === '' && !$tienePar && $telN === '') {
            $stats['errores']++;
            $errores[] = $etiqueta + ['motivo' => 'Fila sin nada identificable: hace falta el enlace, el portal con su ID de anuncio o un teléfono'];
            continue;
        }
        // Repetidos dentro del propio fichero
        $claveFila = $tienePar ? 'p:' . $datos['plataforma'] . '#' . $pid : ($urlN !== '' ? 'u:' . $urlN : 't:' . $telN);
        if (isset($clavesLote[$claveFila])) {
            $stats['duplicadas']++;
            $descartadas[] = $etiqueta + ['motivo' => 'Anuncio repetido dentro del fichero (ya está en la fila ' . $clavesLote[$claveFila] . ')', 'dups' => []];
            continue;
        }
        $clavesLote[$claveFila] = $fila;
        if (isset($datos['plataforma'])) {
            $portalesVistos[(string)$datos['plataforma']] = true;
            if ($pid !== '') $idsEnFichero[(string)$datos['plataforma']][$pid] = true;
        }

        // Clasificación de sincronización contra la BD (el commit la revalida)
        $cls  = cv_scrap_clasificar($datos);
        $tipo = (string)$cls['tipo'];
        $mapTipo = ['nueva' => 'nuevas', 'actualizada' => 'actualizadas', 'sin_cambios' => 'sin_cambios',
                    'ya_gestionada' => 'ya_gestionadas', 'republicada' => 'republicadas', 'comprada' => 'ya_gestionadas'];
        $stats[$mapTipo[$tipo]]++;

        $motivoTxt = '';
        if ($cls['existente'] !== null) {
            $exId = (int)$cls['existente']['id'];
            $partes = [];
            foreach ($cls['cambios'] as $campoC => $par) {
                $partes[] = $campoC . ': ' . ($par[0] === '' ? '—' : $par[0]) . ' → ' . $par[1];
            }
            if ($tipo === 'comprada')            $motivoTxt = 'Ya comprada o volcada a inventario (#' . $exId . '): no se toca';
            elseif ($tipo === 'republicada')     $motivoTxt = 'Reaparece un anuncio retirado o archivado (#' . $exId . '): se marca republicado';
            elseif ($tipo === 'ya_gestionada')   $motivoTxt = 'Ya gestionada (#' . $exId . '): solo se refrescan los datos del anuncio' . ($partes ? ' · ' . implode(' · ', $partes) : '');
            elseif ($tipo === 'actualizada')     $motivoTxt = 'Existe (#' . $exId . ') con cambios: ' . implode(' · ', $partes);
            else                                 $motivoTxt = 'Existe (#' . $exId . ') sin cambios: solo se refresca la fecha de visto';
            if (!empty($cls['existente']['_motivo'])) $motivoTxt .= ' · ' . (string)$cls['existente']['_motivo'];
        }

        $validas[] = $etiqueta + [
            'estado' => cv_opt_label('estado', (string)$datos['estado'], '—'),
            'tipo'   => $tipo,
            'accion' => (string)$cls['accion'],
            'motivo' => $motivoTxt,
            'avisos' => $avisos,
            'dups'   => [],
            'datos'  => $datos,
            'campos' => (object)[],
            'extra'  => $extra,
        ];
    }

    // Retiradas previstas si se marca la sincronización (simulación con el umbral real)
    $nLotesCfg = max(1, (int)cv_setting_get('cv_scrap_retirado_lotes', 2));
    $retPrevistas = 0;
    foreach (array_keys($portalesVistos) as $plat) {
        $previos = cv_scrap_lotes_portal($plat, $nLotesCfg - 1);
        if (count($previos) < $nLotesCfg - 1) continue;            // aún no hay historial suficiente
        $umbralFecha = $nLotesCfg === 1 ? cv_now() : (string)$previos[count($previos) - 1]['created_at'];
        try {
            $st = $pdo->prepare("SELECT anuncio_portal_id, anuncio_visto_en FROM cv_captaciones
                                 WHERE deleted_at IS NULL AND anuncio_estado = 'activo' AND plataforma = ?
                                   AND anuncio_portal_id IS NOT NULL AND anuncio_portal_id <> ''");
            $st->execute([$plat]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
                if (isset($idsEnFichero[$plat][(string)$c['anuncio_portal_id']])) continue;
                $visto = (string)($c['anuncio_visto_en'] ?? '');
                // Con N=1 basta con no venir en este fichero; con N≥2 además no
                // haber sido vista desde el lote umbral (misma regla que el commit).
                if ($nLotesCfg === 1 || $visto === '' || $visto < $umbralFecha) $retPrevistas++;
            }
        } catch (Throwable $e) {}
    }
    $stats['retiradas_previstas'] = $retPrevistas;

    $nV = count($validas); $nD = count($descartadas); $nE = count($errores);
    $resumen = 'Formato del scrapper: ' . $stats['nuevas'] . ' nueva' . ($stats['nuevas'] === 1 ? '' : 's')
             . ', ' . $stats['actualizadas'] . ' con cambios, ' . $stats['sin_cambios'] . ' sin cambios, '
             . $stats['ya_gestionadas'] . ' ya gestionada' . ($stats['ya_gestionadas'] === 1 ? '' : 's')
             . ($stats['republicadas'] > 0 ? ', ' . $stats['republicadas'] . ' republicada' . ($stats['republicadas'] === 1 ? '' : 's') : '')
             . ($nD > 0 ? ', ' . $nD . ' repetida' . ($nD === 1 ? '' : 's') . ' en el fichero' : '')
             . ($nE > 0 ? ' y ' . $nE . ' con error' : '') . '.';
    if ($noReconocidas) {
        $resumen .= ' Columnas no reconocidas que se ignoran: ' . implode(', ', array_slice($noReconocidas, 0, 8))
                  . (count($noReconocidas) > 8 ? '…' : '') . '.';
    }

    return cv_action_respond([
        'ok'          => true,
        'modo'        => 'scrapper',
        'fichero'     => $nombreFichero,
        'portales'    => implode(',', array_keys($portalesVistos)),
        'total'       => $nV + $nD + $nE,
        'validas'     => $validas,
        'descartadas' => $descartadas,
        'errores'     => $errores,
        'stats'       => $stats,
        'resumen'     => $resumen,
    ]);
}

// ── Cabeceras → clave de campo (por nombre visible o por clave técnica) ─────
$campos = cv_import_campos();
$alias  = [];
foreach ($campos as $clave => $campo) {
    $alias[cv_import_norm((string)$campo['etiqueta'])] = $clave;
    $alias[cv_import_norm((string)$clave)]             = $clave;
}
$colIdx      = [];
$noReconocidas = [];
foreach (str_getcsv($lineas[0], $sep, '"', '\\') as $i => $h) {
    $n = cv_import_norm((string)$h);
    if ($n === '') continue;
    if (isset($alias[$n])) $colIdx[$alias[$n]] = $i;
    else $noReconocidas[] = trim((string)$h);
}
// Lo imprescindible para identificar a quién llamar es el teléfono del
// propietario (la matrícula pasó a ser opcional en 1.5.0: muchos leads llegan
// sin ella y se completa al inspeccionar el vehículo).
if (!isset($colIdx['prop_tel1'])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Cabecera no reconocida: falta la columna «' . (string)($campos['prop_tel1']['etiqueta'] ?? 'Teléfono principal')
               . '». Descarga la plantilla y respeta sus cabeceras.']);
}

// ── Catálogos de los desplegables: etiqueta o clave (sin acentos ni mayúsculas)
$listas = [];
foreach ($campos as $clave => $campo) {
    $lista = (string)($campo['lista'] ?? '');
    if ($lista === '' || isset($listas[$lista])) continue;
    $map = [];
    foreach (cv_opciones($lista) as $k => $o) {
        $map[cv_import_norm((string)$k)]             = (string)$k;
        $map[cv_import_norm((string)$o['etiqueta'])] = (string)$k;
    }
    $listas[$lista] = ['map' => $map, 'defecto' => cv_opt_defecto($lista)];
}

// ── Validación fila a fila ──────────────────────────────────────────────────
$validas = []; $descartadas = []; $errores = [];
$matEnFichero = []; $telEnFichero = [];
$anioMax = (int)cv_now('Y') + 1;

for ($n = 1, $nl = count($lineas); $n < $nl; $n++) {
    $fila  = $n + 1;                                   // nº de línea humano (1 = cabecera)
    $celda = str_getcsv($lineas[$n], $sep, '"', '\\');
    $vacia = true;
    foreach ($celda as $c) { if (trim((string)$c) !== '') { $vacia = false; break; } }
    if ($vacia) continue;

    $errs = []; $avisos = []; $datos = []; $custom = [];

    foreach ($campos as $clave => $campo) {
        $idx = $colIdx[$clave] ?? null;
        $rawV = $idx === null ? '' : trim((string)($celda[$idx] ?? ''));
        $tipo = (string)$campo['tipo'];
        $et   = (string)$campo['etiqueta'];
        $obl  = (int)$campo['obligatorio'] === 1;
        $val  = '';

        switch ($tipo) {
            case 'numero':
                if ($rawV !== '') {
                    $num = str_replace(['.', ' ', "\xc2\xa0"], '', $rawV);
                    if (!preg_match('/^-?\d+$/', $num)) { $errs[] = $et . ': «' . $rawV . '» no es un número entero'; break; }
                    $val = (string)(int)$num;
                    if ($clave === 'anio' && ((int)$val < 1900 || (int)$val > $anioMax)) {
                        $errs[] = $et . ': fuera de rango (1900-' . $anioMax . ')';
                    }
                    if ($clave === 'km' && (int)$val < 0) $errs[] = $et . ': no puede ser negativo';
                }
                break;

            case 'decimal':
            case 'moneda':
            case 'porcentaje':
                if ($rawV !== '') {
                    $dec = cv_dec($rawV);
                    if ($dec === null) { $errs[] = $et . ': «' . $rawV . '» no es un importe válido'; break; }
                    $val = (string)$dec;
                }
                break;

            case 'fecha':
                if ($rawV !== '') {
                    $iso = cv_import_fecha($rawV);
                    if ($iso === '') { $errs[] = $et . ': fecha «' . $rawV . '» no válida (usa DD/MM/AAAA)'; break; }
                    $val = $iso;
                }
                break;

            case 'fechahora':
                if ($rawV !== '') {
                    $t = strtotime(str_replace('/', '-', $rawV));
                    if ($t === false) {
                        $iso = cv_import_fecha($rawV);
                        if ($iso === '') { $errs[] = $et . ': fecha y hora «' . $rawV . '» no válidas'; break; }
                        $val = $iso . ' 00:00:00';
                    } else {
                        $val = date('Y-m-d H:i:s', $t);
                    }
                }
                break;

            case 'si_no':
                $sn = cv_import_norm($rawV);
                if ($sn === '') { $val = '0'; break; }
                if (in_array($sn, ['si', 's', '1', 'true', 'x', 'verdadero', 'yes', 'y'], true))      $val = '1';
                elseif (in_array($sn, ['no', 'n', '0', 'false', 'falso'], true))                      $val = '0';
                else { $avisos[] = $et . ': «' . $rawV . '» no es Sí/No, se interpreta como No'; $val = '0'; }
                break;

            case 'select':
            case 'multiselect':
                $lista = (string)($campo['lista'] ?? '');
                $cat   = $listas[$lista] ?? null;
                if ($cat === null) { $val = $rawV; break; }
                $partes = $tipo === 'multiselect' ? array_map('trim', explode(',', $rawV)) : [$rawV];
                $claves = [];
                foreach ($partes as $p) {
                    if (trim((string)$p) === '') continue;
                    $k = $cat['map'][cv_import_norm((string)$p)] ?? null;
                    if ($k === null) {
                        if ($tipo === 'select') {
                            $k = $cat['defecto'];
                            $avisos[] = $et . ': «' . $p . '» no está en la lista → '
                                      . ($k !== null ? cv_opt_label($lista, $k) : 'se deja vacío');
                        } else {
                            $avisos[] = $et . ': «' . $p . '» no está en la lista, se ignora';
                            continue;
                        }
                    }
                    if ($k !== null && $k !== '') $claves[] = $k;
                }
                if (!$claves && $tipo === 'select' && $obl && $cat['defecto'] !== null) {
                    $claves[] = $cat['defecto'];
                    $avisos[] = $et . ': vacío → ' . cv_opt_label($lista, $cat['defecto']);
                }
                $val = implode(',', array_unique($claves));
                break;

            case 'email':
                if ($rawV !== '') {
                    if (!filter_var($rawV, FILTER_VALIDATE_EMAIL)) { $errs[] = $et . ': «' . $rawV . '» no es un email válido'; break; }
                    $val = $rawV;
                }
                break;

            case 'telefono':
                if ($rawV !== '') {
                    if (strlen(cv_norm_tel($rawV)) < 6) { $errs[] = $et . ': «' . $rawV . '» no es un teléfono válido'; break; }
                    $val = $rawV;
                }
                break;

            case 'url':
                if ($rawV !== '') {
                    $u = $rawV;
                    if (!preg_match('#^https?://#i', $u)) {
                        if (strpos($u, '.') === false) { $errs[] = $et . ': «' . $rawV . '» no es un enlace válido'; break; }
                        $u = 'https://' . $u;
                        $avisos[] = $et . ': se completó el enlace como ' . $u;
                    }
                    $val = $u;
                }
                break;

            case 'relacion':
                if ($rawV !== '') {
                    if (!preg_match('/^\d+$/', $rawV)) {
                        $avisos[] = $et . ': se esperaba el número identificador del registro, «' . $rawV . '» se ignora';
                    } else {
                        $val = (string)(int)$rawV;
                    }
                }
                break;

            default:                                    // texto, texto_largo, estrellas…
                $val = $rawV;
        }

        if ($obl && ($val === '' || $val === null)) {
            $errs[] = 'Falta «' . $et . '» (obligatorio)';
        }
        // Columna ausente del fichero: no se envía el campo, para que el alta
        // conserve el valor por defecto de la base de datos en vez de vaciarlo.
        if ($idx === null && !$obl) continue;
        if ((int)($campo['es_sistema'] ?? 0) === 1) $datos[$clave] = $val;
        else                                        $custom[$clave] = $val;
    }

    // Identidad de la fila para el informe
    $matRaw   = (string)($datos['matricula'] ?? '');
    $matNorm  = cv_norm_matricula($matRaw);
    $telRaw   = (string)($datos['prop_tel1'] ?? '');
    $telNorm  = cv_norm_tel($telRaw);
    $etiqueta = [
        'fila'        => $fila,
        'matricula'   => $matRaw !== '' ? $matRaw : '—',
        'vehiculo'    => trim((string)($datos['marca'] ?? '') . ' ' . (string)($datos['modelo'] ?? '')) ?: '—',
        'propietario' => (string)($datos['prop_nombre'] ?? '') ?: '—',
        'telefono'    => $telRaw !== '' ? $telRaw : '—',
    ];

    // Duplicados dentro del propio fichero
    if ($matNorm !== '') {
        if (isset($matEnFichero[$matNorm])) $errs[] = 'Matrícula repetida dentro del fichero (ya está en la fila ' . $matEnFichero[$matNorm] . ')';
        else $matEnFichero[$matNorm] = $fila;
    }
    if ($telNorm !== '') {
        if (isset($telEnFichero[$telNorm])) $errs[] = 'Teléfono repetido dentro del fichero (ya está en la fila ' . $telEnFichero[$telNorm] . ')';
        else $telEnFichero[$telNorm] = $fila;
    }

    if ($errs) {
        $errores[] = $etiqueta + ['motivo' => implode(' · ', $errs)];
        continue;
    }

    // Duplicados contra la base de datos: SIEMPRE por el motor del módulo
    $cands = cv_dup_buscar([
        'matricula' => $matRaw,
        'vin'       => (string)($datos['vin'] ?? ''),
        'tel1'      => $telRaw,
        'tel2'      => (string)($datos['prop_tel2'] ?? ''),
        'nombre'    => (string)($datos['prop_nombre'] ?? ''),
        'email'     => (string)($datos['prop_email'] ?? ''),
        'poblacion' => (string)($datos['poblacion'] ?? ''),
        'url'       => (string)($datos['anuncio_url'] ?? ''),
    ]);
    $dups = []; $bloquea = false;
    foreach ($cands as $c) {
        $cp = $c['captacion'];
        $dups[] = [
            'captacion_id' => (int)$cp['id'],
            'nivel'        => (string)$c['nivel'],
            'pct'          => (int)$c['pct'],
            'campo'        => (string)$c['campo'],
            'motivo'       => (string)$c['motivo'],
            'comercial'    => (string)($cp['comercial_nombre'] ?: 'sin comercial asignado'),
            'estado'       => cv_opt_label('estado', (string)($cp['estado'] ?? '')),
            'valor'        => (string)($datos[$c['campo']] ?? $matRaw),
            'etiqueta'     => cv_captacion_label($cp),
        ];
        if ($c['nivel'] === 'bloqueo') $bloquea = true;
    }

    if ($bloquea) {
        $textos = [];
        foreach ($dups as $d) {
            if ($d['nivel'] !== 'bloqueo') continue;
            $textos[] = $d['motivo'] . ' (' . $d['pct'] . ' %) con la captación #' . $d['captacion_id']
                      . ' — la lleva ' . $d['comercial'];
        }
        $descartadas[] = $etiqueta + [
            'motivo' => 'Duplicado: ' . implode(' · ', $textos),
            'dups'   => $dups,
        ];
        continue;
    }
    foreach ($dups as $d) {
        if ($d['nivel'] === 'aviso') {
            $avisos[] = 'Posible duplicado (' . $d['pct'] . ' %): ' . $d['motivo'] . ' con la captación #'
                      . $d['captacion_id'] . ', que lleva ' . $d['comercial'];
        } elseif ($d['nivel'] === 'archivo') {
            $avisos[] = 'Existe en el archivo (' . $d['pct'] . ' %): captación #' . $d['captacion_id'] . ' — ' . $d['motivo'];
        } elseif ($d['nivel'] === 'libre') {
            $avisos[] = 'Existe liberada (' . $d['pct'] . ' %): captación #' . $d['captacion_id'] . ' — ' . $d['motivo'];
        }
    }

    $validas[] = $etiqueta + [
        'estado' => cv_opt_label('estado', (string)($datos['estado'] ?? ''), '—'),
        'avisos' => $avisos,
        'dups'   => $dups,
        'datos'  => $datos,
        'campos' => $custom,
    ];
}

$nV = count($validas);
$nD = count($descartadas);
$nE = count($errores);
$resumen = 'Se importarán ' . $nV . ' captaci' . ($nV === 1 ? 'ón' : 'ones')
         . '; se descartan ' . $nD . ' por duplicado'
         . ($nE > 0 ? ' y ' . $nE . ' por errores en los datos' : '') . '.';

if ($noReconocidas) {
    $resumen .= ' Columnas no reconocidas que se ignoran: ' . implode(', ', array_slice($noReconocidas, 0, 8))
              . (count($noReconocidas) > 8 ? '…' : '') . '.';
}

return cv_action_respond([
    'ok'          => true,
    'modo'        => 'plantilla',
    'fichero'     => $nombreFichero,
    'total'       => $nV + $nD + $nE,
    'validas'     => $validas,
    'descartadas' => $descartadas,
    'errores'     => $errores,
    'resumen'     => $resumen,
]);
