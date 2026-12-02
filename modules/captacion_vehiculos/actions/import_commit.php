<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · import_commit — paso 3 del asistente de importación.
 *
 * Recibe el hidden JSON del paso 2: `rows` (filas ya validadas por
 * import_preview) y `descartadas` (las que el motor de duplicados bloqueó).
 *
 *  - Inserta SOLO las válidas, revalidando antes contra cv_dup_buscar (entre la
 *    previsualización y la confirmación otro comercial puede haber dado de alta
 *    la misma captación) y contra los duplicados dentro del propio lote.
 *  - Normaliza SIEMPRE con cv_normalizar_fila() antes del INSERT.
 *  - Sella comercial_id / comercial_nombre / asignado_en / ultima_actividad /
 *    created_at (el fichero no puede decidir de quién es la captación).
 *  - Audita cada alta con cv_audit(..., 'creacion', …).
 *  - Registra en cv_duplicados todas las descartadas (alimenta el ranking y el
 *    panel de duplicados del administrador).
 *
 * Devuelve cv_action_respond({ok, insertadas, duplicadas, omitidas, creadas, msg}).
 *
 * v1.5.0 — modo `scrapper` (scrapper_contract.md): cada fila trae `accion`
 * (nueva|actualizar:ID|omitir) del preview, pero aquí se REVALIDA contra la BD
 * (cv_scrap_clasificar): INSERT de nuevas (con contacto/nota/cita del fichero),
 * UPDATE de actualizadas (solo datos del anuncio + eventos precio_baja/sube),
 * refresco restringido de ya gestionadas (JAMÁS estado/comercial), republicadas
 * y anuncio_visto_en en todas las vistas. SIEMPRE se registra el lote en
 * cv_import_lotes (también en modo plantilla) y, con sync_retiradas, se marcan
 * retiradas las activas no vistas en los últimos cv_scrap_retirado_lotes lotes
 * de su portal. Helpers cv_scrap_* duplicados con import_preview: mantener IGUALES.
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
            if ($clave === 'comercial_id') continue;   // lo sella esta acción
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

// ═══════════════════════════════════════════════════════════════════════════
// MODO SCRAPPER (v1.5.0) — helpers duplicados en import_preview/import_commit
// (mismo criterio que cv_import_campos: cada acción es autónoma; si tocas uno,
// toca el otro IGUAL).
// ═══════════════════════════════════════════════════════════════════════════

if (!function_exists('cv_scrap_slug')) {
    function cv_scrap_slug(string $s): string {
        $s = cv_sin_acentos(trim($s));
        $s = (string)preg_replace('/[^a-z0-9]+/', '_', $s);
        return trim($s, '_');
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

$rows = json_decode((string)($_POST['rows'] ?? ''), true);
if (!is_array($rows) || $rows === []) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se recibieron filas validadas para importar. Vuelve a previsualizar el fichero.']);
}
$descartadas = json_decode((string)($_POST['descartadas'] ?? ''), true);
if (!is_array($descartadas)) $descartadas = [];

// Columnas reales de cv_captaciones que la importación puede escribir.
$sistema = cv_campos_sistema();
$campos  = cv_import_campos();
$escribibles = [];
foreach ($campos as $clave => $campo) {
    if ((int)($campo['es_sistema'] ?? 0) !== 1) continue;
    if (!isset($sistema[$clave])) continue;                    // no es columna real
    if (!preg_match('/^[a-z0-9_]+$/', (string)$clave)) continue;
    $escribibles[(string)$clave] = (string)$campo['tipo'];
}

/**
 * Guarda la respuesta de esta importación para que un segundo envío inmediato
 * (doble disparo del mismo clic) devuelva EXACTAMENTE lo mismo en vez de crear
 * otro lote. Se conserva unos segundos; nunca puede impedir responder.
 */
if (!function_exists('cv_import_eco_guardar')) {
    function cv_import_eco_guardar(string $clave, string $huella, array $respuesta): array {
        try {
            cv_setting_set($clave, json_encode([
                'huella'    => $huella,
                'ts'        => strtotime(cv_now()) ?: time(),
                'respuesta' => $respuesta,
            ], JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e) { /* sin eco: como mucho se repite el lote */ }
        return $respuesta;
    }
}

$usuarioId = cv_current_user_id();
$usuario   = cv_current_user_name();
$ahora     = cv_now();

$modo    = strtolower(trim((string)($_POST['modo'] ?? 'plantilla'))) === 'scrapper' ? 'scrapper' : 'plantilla';
$fichero = mb_substr(trim((string)($_POST['fichero'] ?? '')), 0, 255);
$sync    = (int)($_POST['sync_retiradas'] ?? 0) === 1 ? 1 : 0;

// ── Guarda contra el doble envío ────────────────────────────────────────────
// Un solo clic llegó a generar DOS lotes con el mismo fichero y el mismo
// segundo (uno con las altas y otro «sin cambios»): el registro de auditoría
// quedaba incoherente y el resultado en pantalla, contradictorio. Antes de
// registrar nada se comprueba si este mismo usuario acaba de confirmar una
// importación idéntica; si es así se devuelve lo que ya se hizo y no se toca
// nada. La huella incluye el contenido para no frenar importaciones distintas
// seguidas.
$huella = substr(hash('sha256', $modo . '|' . $fichero . '|' . (string)($_POST['rows'] ?? '')), 0, 32);
$claveEco = 'cv_import_eco_' . $usuarioId;
try {
    $eco = json_decode((string)cv_setting_get($claveEco, ''), true);
    if (is_array($eco) && ($eco['huella'] ?? '') === $huella
        && (strtotime($ahora) - (int)($eco['ts'] ?? 0)) <= 25) {
        return cv_action_respond(($eco['respuesta'] ?? []) + [
            'ok' => true, 'type' => 'info', 'repetido' => true,
        ]);
    }
} catch (Throwable $e) { /* la guarda nunca puede impedir importar */ }

// El lote se registra SIEMPRE (también en modo plantilla): da trazabilidad y
// permite calcular ausencias por portal. Se crea antes del bucle porque los
// INSERT/eventos referencian su id; los contadores se completan al final.
$loteId = 0;
try {
    $st = $pdo->prepare('INSERT INTO cv_import_lotes (fichero, modo, portales, sync_retiradas, usuario_id, usuario, created_at)
                         VALUES (?,?,?,?,?,?,?)');
    $st->execute([$fichero !== '' ? $fichero : null, $modo, '', $modo === 'scrapper' ? $sync : 0, $usuarioId, $usuario, $ahora]);
    $loteId = (int)$pdo->lastInsertId();
} catch (Throwable $e) { error_log('[captacion import lote] ' . $e->getMessage()); }

// ═══════════════════════════════════════════════════════════════════════════
// MODO SCRAPPER — sincronización de anuncios (revalida CADA fila contra la BD)
// ═══════════════════════════════════════════════════════════════════════════
if ($modo === 'scrapper') {
    // `pendientes` NO es columna de cv_import_lotes: es el subconjunto de
    // `nuevas` que ha quedado sin comercial en la bandeja «Scrapeados».
    $cnt = ['total' => 0, 'nuevas' => 0, 'actualizadas' => 0, 'sin_cambios' => 0, 'ya_gestionadas' => 0,
            'retiradas' => 0, 'republicadas' => 0, 'duplicadas' => 0, 'errores' => 0, 'pendientes' => 0];
    $creadas = []; $clavesLote = []; $portales = []; $idsVistos = [];

    foreach ($rows as $r) {
        if (!is_array($r)) { $cnt['errores']++; continue; }
        $cnt['total']++;
        $fila  = (int)($r['fila'] ?? 0);
        $datos = is_array($r['datos'] ?? null) ? $r['datos'] : [];
        $extra = is_array($r['extra'] ?? null) ? $r['extra'] : [];

        // La plataforma nueva detectada en el preview se crea AHORA (es_sistema=0)
        if (!empty($extra['plataforma_nueva'])) {
            [$platCreada] = cv_scrap_plataforma((string)$extra['plataforma_nueva'], true);
            if ($platCreada !== null) $datos['plataforma'] = $platCreada;
        }
        $pid  = trim((string)($datos['anuncio_portal_id'] ?? ''));
        $urlN = cv_norm_url((string)($datos['anuncio_url'] ?? ''));
        $telN = cv_norm_tel((string)($datos['prop_tel1'] ?? ''));
        $plat = trim((string)($datos['plataforma'] ?? ''));
        $tienePar = $plat !== '' && $pid !== '';
        if ($urlN === '' && !$tienePar && $telN === '') { $cnt['errores']++; continue; }

        $claveFila = $tienePar ? 'p:' . $plat . '#' . $pid : ($urlN !== '' ? 'u:' . $urlN : 't:' . $telN);
        if (isset($clavesLote[$claveFila])) { $cnt['duplicadas']++; continue; }
        $clavesLote[$claveFila] = true;
        if ($plat !== '') {
            $portales[$plat] = true;
            if ($pid !== '') $idsVistos[$plat][$pid] = true;
        }

        // REVALIDACIÓN: la acción del cliente es solo una pista; manda la BD
        // (carrera preview↔commit: otro lote o un alta manual pudo adelantarse).
        $cls  = cv_scrap_clasificar($datos);
        $tipo = (string)$cls['tipo'];

        if ($tipo === 'comprada') { $cnt['ya_gestionadas']++; continue; }   // no se toca nada

        if ($tipo === 'nueva') {
            $ins = [];
            foreach ($escribibles as $clave => $tipoCampo) {
                if (!array_key_exists($clave, $datos)) continue;
                $v = trim((string)$datos[$clave]);
                if ($v === '') { $ins[$clave] = null; continue; }
                switch ($tipoCampo) {
                    case 'numero':
                    case 'relacion':
                        $ins[$clave] = (int)$v; break;
                    case 'si_no':
                        $ins[$clave] = $v === '0' ? 0 : 1; break;
                    case 'decimal':
                    case 'moneda':
                    case 'porcentaje':
                        // El preview ya parseó el dinero con cv_scrap_precio; JAMÁS cv_dec aquí
                        $ins[$clave] = is_numeric($v) ? (float)$v : cv_scrap_precio($v); break;
                    default:
                        $ins[$clave] = $v;
                }
            }
            if ((string)($ins['estado'] ?? '') === '') $ins['estado'] = 'nueva';
            if ((string)($ins['prioridad'] ?? '') === '') $ins['prioridad'] = cv_opt_defecto('prioridad') ?? 'media';
            // Comercial: SOLO el agente resuelto en el preview («Agente
            // Asignado» que casa con un usuario del core). Si la fila no trae
            // agente resoluble, la captación NACE SIN DUEÑO y se queda en la
            // bandeja «Scrapeados» (capt_scrapeados) hasta que alguien la
            // reparta: importar no es lo mismo que trabajar el lead (v1.5.2).
            $agenteId     = (int)($extra['comercial_id'] ?? 0);
            $agenteNombre = trim((string)($extra['comercial_nombre'] ?? ''));
            if ($agenteId > 0) {
                $ins['comercial_id']         = $agenteId;
                $ins['comercial_nombre']     = $agenteNombre !== '' ? $agenteNombre : cv_user_name($agenteId);
                $ins['asignado_en']          = $ahora;
                $ins['asignacion_pendiente'] = 0;
            } else {
                $ins['comercial_id']         = null;
                $ins['comercial_nombre']     = null;
                $ins['asignado_en']          = null;
                $ins['asignacion_pendiente'] = 1;
            }
            $ins['ultima_actividad'] = $ahora;
            $ins['created_at']       = $ahora;
            $ins['updated_at']       = $ahora;
            $ins['created_by']       = $usuario;
            $ins['updated_by']       = $usuario;
            $ins['anuncio_estado']   = 'activo';
            $ins['anuncio_visto_en'] = $ahora;
            if ($loteId > 0) $ins['import_lote_id'] = $loteId;
            $ins = cv_normalizar_fila($ins);

            $cols = array_keys($ins);
            $sql  = 'INSERT INTO cv_captaciones (' . implode(', ', $cols) . ') VALUES ('
                  . implode(', ', array_fill(0, count($cols), '?')) . ')';
            try {
                $st = $pdo->prepare($sql);
                $st->execute(array_values($ins));
                $nuevoId = (int)$pdo->lastInsertId();
            } catch (Throwable $e) {
                error_log('[captacion import scrapper] ' . $e->getMessage());
                $cnt['errores']++;
                continue;
            }
            if ($nuevoId <= 0) { $cnt['errores']++; continue; }

            cv_anuncio_evento($nuevoId, $loteId ?: null, 'alta');
            $etiquetaFicha = cv_captacion_label($ins + ['id' => $nuevoId]);
            cv_audit($nuevoId, 'creacion', 'Alta por importación', null, $etiquetaFicha,
                     'Importación del scrapper (fila ' . $fila . ($loteId ? ', lote #' . $loteId : '') . ')');

            // Resultado Contacto del fichero → contacto real de tipo llamada
            $contacto = is_array($extra['contacto'] ?? null) ? $extra['contacto'] : null;
            if ($contacto && (string)($contacto['resultado'] ?? '') !== '') {
                $fechaC = !empty($datos['scrap_extraido_en']) ? (string)$datos['scrap_extraido_en'] . ' 00:00:00' : $ahora;
                $notasC = empty($contacto['reconocido']) ? 'Resultado del scrapper: ' . (string)($contacto['texto'] ?? '') : null;
                try {
                    $st = $pdo->prepare('INSERT INTO cv_contactos (captacion_id, fecha, usuario_id, usuario, tipo, resultado, notas, created_at)
                                         VALUES (?,?,?,?,?,?,?,?)');
                    // Sin agente resoluble la captación aún no tiene dueño: el
                    // contacto importado se firma con quien está importando.
                    $st->execute([$nuevoId, $fechaC, $ins['comercial_id'] ?: $usuarioId,
                                  $ins['comercial_nombre'] ?: $usuario, 'llamada',
                                  (string)$contacto['resultado'], $notasC, $ahora]);
                    $pdo->prepare('UPDATE cv_captaciones SET ultimo_contacto_at = ?, ultimo_contacto_resultado = ? WHERE id = ?')
                        ->execute([$fechaC, (string)$contacto['resultado'], $nuevoId]);
                } catch (Throwable $e) { error_log('[captacion import contacto] ' . $e->getMessage()); }
            }
            // Notas del fichero → una nota íntegra
            if (trim((string)($extra['nota'] ?? '')) !== '') {
                try {
                    $pdo->prepare('INSERT INTO cv_notas (captacion_id, texto, usuario_id, usuario, created_at) VALUES (?,?,?,?,?)')
                        ->execute([$nuevoId, (string)$extra['nota'], $usuarioId, $usuario, $ahora]);
                } catch (Throwable $e) { error_log('[captacion import nota] ' . $e->getMessage()); }
            }
            // Cita embebida en las notas → seguimiento programado
            if (trim((string)($extra['cita'] ?? '')) !== '') {
                cv_seguimiento_crear($nuevoId, (string)$extra['cita'], 'Cita del scrapper', 'alta');
            }

            $creadas[] = ['id' => $nuevoId, 'fila' => $fila, 'titulo' => $etiquetaFicha,
                          'url' => 'router.php?view=capt_ficha&id=' . $nuevoId];
            $cnt['nuevas']++;
            if ((int)$ins['asignacion_pendiente'] === 1) $cnt['pendientes']++;
            continue;
        }

        // Fila existente: refresco según clasificación (nunca estado/comercial)
        $ex = $cls['existente'];
        $id = (int)$ex['id'];
        $permitidas = $tipo === 'actualizada'
            ? array_values(array_unique(array_merge(cv_scrap_cols_anuncio(), cv_scrap_campos_seguidos())))
            : cv_scrap_cols_anuncio();
        $set = [];
        foreach ($permitidas as $campo) {
            if (!array_key_exists($campo, $datos)) continue;
            if (cv_scrap_valor_cambia($campo, $datos[$campo], $ex[$campo] ?? null)) $set[$campo] = trim((string)$datos[$campo]);
        }
        // Eventos por campo seguido realmente aplicado
        foreach ($cls['cambios'] as $campo => $par) {
            if (!array_key_exists($campo, $set)) continue;
            if ($campo === 'precio_pedido') {
                $tipoEv = (float)$par[1] < (float)$par[0] ? 'precio_baja' : 'precio_sube';
                cv_anuncio_evento($id, $loteId ?: null, $tipoEv, 'precio_pedido', $par[0], $par[1]);
            } else {
                cv_anuncio_evento($id, $loteId ?: null, 'cambio', $campo, $par[0], $par[1]);
            }
        }
        if ($tipo === 'republicada') {
            $set['anuncio_estado'] = 'republicado';
            cv_anuncio_evento($id, $loteId ?: null, 'republicado', 'anuncio_estado',
                              (string)($ex['anuncio_estado'] ?? ''), 'republicado');
        }
        if ($set) $set['anuncio_actualizado_en'] = $ahora;
        $set['anuncio_visto_en'] = $ahora;
        if ($loteId > 0) $set['import_lote_id'] = $loteId;
        try {
            $frag = [];
            foreach (array_keys($set) as $campo) $frag[] = $campo . ' = ?';
            $st = $pdo->prepare('UPDATE cv_captaciones SET ' . implode(', ', $frag) . ' WHERE id = ?');
            $st->execute(array_merge(array_values($set), [$id]));
        } catch (Throwable $e) {
            error_log('[captacion import scrapper upd] ' . $e->getMessage());
            $cnt['errores']++;
            continue;
        }
        if ($tipo === 'republicada')        $cnt['republicadas']++;
        elseif ($tipo === 'ya_gestionada')  $cnt['ya_gestionadas']++;
        elseif ($tipo === 'actualizada')    $cnt['actualizadas']++;
        else                                $cnt['sin_cambios']++;
    }

    // Portales del lote (necesario ANTES del barrido: el umbral cuenta este lote)
    $portalesCsv = implode(',', array_keys($portales));
    if ($loteId > 0) {
        try { $pdo->prepare('UPDATE cv_import_lotes SET portales = ? WHERE id = ?')->execute([$portalesCsv, $loteId]); }
        catch (Throwable $e) {}
    }

    // Retiradas: activas del portal no vistas en los últimos N lotes (N = cv_scrap_retirado_lotes)
    if ($sync === 1 && $loteId > 0) {
        $nLotesCfg = max(1, (int)cv_setting_get('cv_scrap_retirado_lotes', 2));
        foreach (array_keys($portales) as $plat) {
            $lotesPlat = cv_scrap_lotes_portal($plat, $nLotesCfg);       // incluye el lote actual
            if (count($lotesPlat) < $nLotesCfg) continue;                // aún no hay historial suficiente
            $umbralFecha = (string)$lotesPlat[$nLotesCfg - 1]['created_at'];
            try {
                $st = $pdo->prepare("SELECT id, comercial_id, matricula, marca, modelo, prop_nombre, anuncio_portal_id, anuncio_visto_en
                                     FROM cv_captaciones
                                     WHERE deleted_at IS NULL AND anuncio_estado = 'activo' AND plataforma = ?
                                       AND anuncio_portal_id IS NOT NULL AND anuncio_portal_id <> ''");
                $st->execute([$plat]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
                    $cid   = (int)$c['id'];
                    $visto = (string)($c['anuncio_visto_en'] ?? '');
                    if (isset($idsVistos[$plat][(string)$c['anuncio_portal_id']])) continue;
                    // Con N=1 basta con no venir en este fichero; con N≥2 además no
                    // haber sido vista desde el lote umbral (visto_en < su created_at:
                    // quien apareció en ese lote lleva exactamente su timestamp).
                    if ($nLotesCfg > 1 && $visto !== '' && $visto >= $umbralFecha) continue;
                    try {
                        $pdo->prepare("UPDATE cv_captaciones SET anuncio_estado = 'retirado', anuncio_retirado_en = ? WHERE id = ?")
                            ->execute([$ahora, $cid]);
                    } catch (Throwable $e) { continue; }
                    cv_anuncio_evento($cid, $loteId, 'retirado', 'anuncio_estado', 'activo', 'retirado');
                    $veh = trim((string)($c['marca'] ?? '') . ' ' . (string)($c['modelo'] ?? '')) ?: ((string)($c['matricula'] ?? '') ?: '#' . $cid);
                    if ((int)($c['comercial_id'] ?? 0) > 0) {
                        cv_notificar((int)$c['comercial_id'], 'warning', 'Anuncio retirado: posible vendido',
                            'El anuncio de ' . $veh . ' (' . cv_opt_label('plataforma', $plat) . ') ha desaparecido de los últimos '
                            . $nLotesCfg . ' lotes del scrapper. Puede que el propietario lo haya vendido.',
                            'router.php?view=capt_ficha&id=' . $cid);
                    }
                    $cnt['retiradas']++;
                }
            } catch (Throwable $e) { error_log('[captacion import retiradas] ' . $e->getMessage()); }
        }
    }

    // Contadores definitivos del lote
    if ($loteId > 0) {
        try {
            $pdo->prepare('UPDATE cv_import_lotes SET portales = ?, total = ?, nuevas = ?, actualizadas = ?, sin_cambios = ?,
                                                      ya_gestionadas = ?, retiradas = ?, republicadas = ?, duplicadas = ?, errores = ?
                           WHERE id = ?')
                ->execute([$portalesCsv, $cnt['total'], $cnt['nuevas'], $cnt['actualizadas'], $cnt['sin_cambios'],
                           $cnt['ya_gestionadas'], $cnt['retiradas'], $cnt['republicadas'], $cnt['duplicadas'], $cnt['errores'], $loteId]);
        } catch (Throwable $e) {}
    }

    $msg = 'Sincronización completada: ' . $cnt['nuevas'] . ' nueva' . ($cnt['nuevas'] === 1 ? '' : 's')
         . ' · ' . $cnt['actualizadas'] . ' actualizada' . ($cnt['actualizadas'] === 1 ? '' : 's')
         . ' · ' . $cnt['sin_cambios'] . ' sin cambios · ' . $cnt['ya_gestionadas'] . ' ya gestionada' . ($cnt['ya_gestionadas'] === 1 ? '' : 's')
         . ($cnt['republicadas'] > 0 ? ' · ' . $cnt['republicadas'] . ' republicada' . ($cnt['republicadas'] === 1 ? '' : 's') : '')
         . ($cnt['retiradas'] > 0 ? ' · ' . $cnt['retiradas'] . ' retirada' . ($cnt['retiradas'] === 1 ? '' : 's') : '')
         . ($cnt['duplicadas'] > 0 ? ' · ' . $cnt['duplicadas'] . ' repetida' . ($cnt['duplicadas'] === 1 ? '' : 's') . ' en el fichero' : '')
         . ($cnt['errores'] > 0 ? ' · ' . $cnt['errores'] . ' con error' : '')
         . ($loteId > 0 ? '. Lote #' . $loteId . ' registrado.' : '.')
         . ($cnt['pendientes'] > 0
             ? ' ' . $cnt['pendientes'] . ($cnt['pendientes'] === 1
                 ? ' queda en Scrapeados pendiente de asignar.'
                 : ' quedan en Scrapeados pendientes de asignar.')
             : '');

    return cv_action_respond(cv_import_eco_guardar($claveEco, $huella, [
        'ok'         => $cnt['errores'] < max(1, $cnt['total']),
        'type'       => 'success',
        'modo'       => 'scrapper',
        'lote_id'    => $loteId,
        'insertadas' => $cnt['nuevas'],
        'pendientes' => $cnt['pendientes'],
        'pendientes_url' => 'router.php?view=capt_scrapeados',
        'duplicadas' => $cnt['duplicadas'],
        'omitidas'   => $cnt['errores'],
        'stats'      => $cnt,
        'creadas'    => $creadas,
        'msg'        => $msg,
    ]));
}

$insertadas = 0; $duplicadas = 0; $omitidas = 0;
$creadas = []; $matLote = []; $telLote = [];

foreach ($rows as $r) {
    if (!is_array($r)) { $omitidas++; continue; }
    $fila   = (int)($r['fila'] ?? 0);
    $datos  = is_array($r['datos'] ?? null) ? $r['datos'] : [];
    $custom = is_array($r['campos'] ?? null) ? $r['campos'] : [];

    // Mínimo para dar de alta: nombre y teléfono del propietario. La matrícula
    // es opcional desde 1.5.0 (se completa al inspeccionar el vehículo).
    $matRaw = trim((string)($datos['matricula'] ?? ''));
    if (trim((string)($datos['prop_tel1'] ?? '')) === '' || trim((string)($datos['prop_nombre'] ?? '')) === '') {
        $omitidas++;
        continue;
    }
    $matNorm = cv_norm_matricula($matRaw);
    $telNorm = cv_norm_tel((string)($datos['prop_tel1'] ?? ''));
    if (($matNorm !== '' && isset($matLote[$matNorm])) || ($telNorm !== '' && isset($telLote[$telNorm]))) {
        $omitidas++;
        continue;
    }

    // Revalidación del bloqueo por duplicado (carrera entre preview y commit)
    $cands = cv_dup_buscar([
        'matricula' => $matRaw,
        'vin'       => (string)($datos['vin'] ?? ''),
        'tel1'      => (string)($datos['prop_tel1'] ?? ''),
        'tel2'      => (string)($datos['prop_tel2'] ?? ''),
        'nombre'    => (string)($datos['prop_nombre'] ?? ''),
        'email'     => (string)($datos['prop_email'] ?? ''),
        'poblacion' => (string)($datos['poblacion'] ?? ''),
        'url'       => (string)($datos['anuncio_url'] ?? ''),
    ]);
    if (cv_dup_bloquea($cands)) {
        foreach ($cands as $c) {
            if ($c['nivel'] !== 'bloqueo') continue;
            cv_dup_registrar((int)$c['captacion']['id'], (string)$c['campo'],
                (string)($datos[$c['campo']] ?? $matRaw), (int)$c['pct'], 'bloqueado', null,
                (string)($c['captacion']['comercial_nombre'] ?? ''));
        }
        $duplicadas++;
        continue;
    }

    // Fila a insertar: solo columnas conocidas + normalización obligatoria
    $ins = [];
    foreach ($escribibles as $clave => $tipo) {
        if (!array_key_exists($clave, $datos)) continue;    // columna ausente del fichero
        $v = $datos[$clave];
        if (is_array($v)) $v = implode(',', array_map('strval', $v));
        $v = trim((string)$v);
        if ($v === '') { $ins[$clave] = null; continue; }
        switch ($tipo) {
            case 'numero':
            case 'relacion':
                $ins[$clave] = (int)$v; break;
            case 'si_no':
                $ins[$clave] = $v === '0' ? 0 : 1; break;
            case 'decimal':
            case 'moneda':
            case 'porcentaje':
                $d = cv_dec($v);
                $ins[$clave] = $d === null ? null : $d; break;
            default:
                $ins[$clave] = $v;
        }
    }
    if ((string)($ins['estado'] ?? '') === '') $ins['estado'] = cv_opt_defecto('estado') ?? 'nueva';
    if ((string)($ins['prioridad'] ?? '') === '') $ins['prioridad'] = cv_opt_defecto('prioridad') ?? 'media';

    // Campos sellados por el sistema: el fichero no decide de quién es la ficha
    $ins['comercial_id']     = $usuarioId;
    $ins['comercial_nombre'] = $usuario;
    $ins['asignado_en']      = $ahora;
    $ins['ultima_actividad'] = $ahora;
    $ins['created_at']       = $ahora;
    $ins['updated_at']       = $ahora;
    $ins['created_by']       = $usuario;
    $ins['updated_by']       = $usuario;
    if ($loteId > 0) $ins['import_lote_id'] = $loteId;

    $ins = cv_normalizar_fila($ins);                    // *_norm y matricula_fuzzy

    $cols = array_keys($ins);
    $sql  = 'INSERT INTO cv_captaciones (' . implode(', ', $cols) . ') VALUES ('
          . implode(', ', array_fill(0, count($cols), '?')) . ')';
    try {
        $st = $pdo->prepare($sql);
        $st->execute(array_values($ins));
        $nuevoId = (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('[captacion import] ' . $e->getMessage());
        $omitidas++;
        continue;
    }
    if ($nuevoId <= 0) { $omitidas++; continue; }

    if ($matNorm !== '') $matLote[$matNorm] = true;
    if ($telNorm !== '') $telLote[$telNorm] = true;

    // Campos personalizados del administrador (viven en cv_valores)
    if ($custom) {
        $limpio = [];
        foreach ($custom as $k => $v) { if (trim((string)$v) !== '') $limpio[(string)$k] = (string)$v; }
        if ($limpio) cv_valores_guardar($nuevoId, ['campos' => $limpio]);
    }

    $etiquetaFicha = cv_captacion_label($ins + ['id' => $nuevoId]);
    cv_audit($nuevoId, 'creacion', 'Alta por importación', null, $etiquetaFicha,
             'Importación masiva desde CSV (fila ' . $fila . ')');

    // Los avisos de posible duplicado quedan registrados también
    foreach ($cands as $c) {
        if (!in_array((string)$c['nivel'], ['aviso', 'archivo', 'libre'], true)) continue;
        cv_dup_registrar((int)$c['captacion']['id'], (string)$c['campo'],
            (string)($datos[$c['campo']] ?? $matRaw), (int)$c['pct'],
            (string)$c['nivel'] === 'archivo' ? 'archivo' : 'aviso', $nuevoId,
            (string)($c['captacion']['comercial_nombre'] ?? ''));
    }

    $creadas[] = [
        'id'     => $nuevoId,
        'fila'   => $fila,
        'titulo' => $etiquetaFicha,
        'url'    => 'router.php?view=capt_ficha&id=' . $nuevoId,
    ];
    $insertadas++;
}

// Descartadas por duplicado en la previsualización: quedan en cv_duplicados
foreach ($descartadas as $d) {
    if (!is_array($d)) continue;
    foreach ((array)($d['dups'] ?? []) as $dup) {
        if (!is_array($dup) || (string)($dup['nivel'] ?? '') !== 'bloqueo') continue;
        cv_dup_registrar((int)($dup['captacion_id'] ?? 0), (string)($dup['campo'] ?? 'matricula'),
            (string)($dup['valor'] ?? ($d['matricula'] ?? '')), (int)($dup['pct'] ?? 0), 'bloqueado', null,
            (string)($dup['comercial'] ?? ''));
    }
    $duplicadas++;
}

// Contadores del lote (modo plantilla: nuevas/duplicadas; omitidas cuentan como errores)
if ($loteId > 0) {
    try {
        $pdo->prepare('UPDATE cv_import_lotes SET total = ?, nuevas = ?, duplicadas = ?, errores = ? WHERE id = ?')
            ->execute([count($rows) + count($descartadas), $insertadas, $duplicadas, $omitidas, $loteId]);
    } catch (Throwable $e) {}
}

$msg = 'Importación completada: ' . $insertadas . ' captaci' . ($insertadas === 1 ? 'ón creada' : 'ones creadas')
     . ($duplicadas > 0 ? ' · ' . $duplicadas . ' descartada' . ($duplicadas === 1 ? '' : 's') . ' por duplicado' : '')
     . ($omitidas > 0 ? ' · ' . $omitidas . ' omitida' . ($omitidas === 1 ? '' : 's') . ' por datos incompletos' : '') . '.';

return cv_action_respond(cv_import_eco_guardar($claveEco, $huella, [
    'ok'         => $insertadas > 0,
    'type'       => $insertadas > 0 ? 'success' : 'error',
    'modo'       => 'plantilla',
    'lote_id'    => $loteId,
    'insertadas' => $insertadas,
    'duplicadas' => $duplicadas,
    'omitidas'   => $omitidas,
    'creadas'    => $creadas,
    'msg'        => $msg,
]));
