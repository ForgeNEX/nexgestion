<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · Motor de dominio.
 *
 * Aquí vive TODO lo que define el módulo y de lo que dependen vistas y acciones:
 *  - catálogos configurables (tabla cv_opciones) y sus badges;
 *  - propiedad del registro (bloqueo de captación) y semáforo de disponibilidad;
 *  - normalización + detección inteligente de duplicados (teléfonos, matrículas
 *    con confusiones de caracteres, nombres, email y URL de anuncio);
 *  - actividad, preaviso y archivado automático por inactividad;
 *  - auditoría inmutable;
 *  - métricas de la ficha (margen, documentación, compromiso, contactos).
 *
 * Reglas: nada de SQL no portable (usar los helpers cv_sql_*), fechas selladas
 * con cv_now()/cv_today(), y toda mutación relevante pasa por cv_audit().
 */

require_once __DIR__ . '/helpers.php';
// ui.php aporta s(), cv_color_classes() y los componentes que usan los chips de
// este fichero. La dependencia es mutua (ui.php requiere dominio.php): con
// require_once el segundo require devuelve de inmediato y ambos ficheros acaban
// definiendo todas sus funciones, entre por donde entre la petición.
require_once __DIR__ . '/ui.php';

// ═══════════════════════════════════════════════════════════════════════════
// CATÁLOGOS CONFIGURABLES (cv_opciones)
// ═══════════════════════════════════════════════════════════════════════════

/** Opciones de una lista: clave => ['clave','etiqueta','label','color','icon','orden','es_defecto','oculto','es_sistema']. */
function cv_opciones(string $lista, bool $incluirOcultas = false): array {
    static $cache = [];
    $ck = $lista . ($incluirOcultas ? '|all' : '');
    if (isset($cache[$ck])) return $cache[$ck];
    $out = [];
    try {
        $sql = 'SELECT * FROM cv_opciones WHERE lista = ?' . ($incluirOcultas ? '' : ' AND oculto = 0') . ' ORDER BY orden, id';
        $st  = $GLOBALS['pdo']->prepare($sql);
        $st->execute([$lista]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $r['label'] = $r['etiqueta'];
            $r['icon']  = $r['icono'];
            $out[(string)$r['clave']] = $r;
        }
    } catch (Throwable $e) { $out = []; }
    $cache[$ck] = $out;
    return $out;
}
/** Invalida la caché de opciones (tras opcion_save/opcion_delete en la misma petición). */
function cv_opciones_reset(): void {
    // Las acciones responden y terminan la petición: basta con no cachear entre
    // peticiones. Se deja explícito para quien necesite releer tras escribir.
    if (function_exists('opcache_reset')) { /* no-op intencional */ }
}
function cv_opt(string $lista, ?string $clave): ?array {
    if ($clave === null || $clave === '') return null;
    return cv_opciones($lista, true)[$clave] ?? null;
}
function cv_opt_label(string $lista, ?string $clave, string $fallback = '—'): string {
    $o = cv_opt($lista, $clave);
    return $o ? (string)$o['etiqueta'] : ($clave !== null && $clave !== '' ? (string)$clave : $fallback);
}
function cv_opt_color(string $lista, ?string $clave): string {
    $o = cv_opt($lista, $clave);
    return $o && !empty($o['color']) ? (string)$o['color'] : 'slate';
}
function cv_opt_icon(string $lista, ?string $clave): ?string {
    $o = cv_opt($lista, $clave);
    return $o && !empty($o['icono']) ? (string)$o['icono'] : null;
}
/** Clave marcada por defecto en una lista (o la primera). */
function cv_opt_defecto(string $lista): ?string {
    foreach (cv_opciones($lista) as $k => $o) if ((int)$o['es_defecto'] === 1) return (string)$k;
    foreach (cv_opciones($lista) as $k => $o) return (string)$k;
    return null;
}
/** Chip de color de una opción, listo para pintar. */
function cv_opt_badge(string $lista, ?string $clave): string {
    $o = cv_opt($lista, $clave);
    if (!$o) return '<span class="text-secondary text-xs">—</span>';
    $c = cv_color_classes((string)($o['color'] ?: 'slate'));
    $ico = !empty($o['icono']) ? '<i data-lucide="' . s((string)$o['icono']) . '" class="w-3 h-3"></i>' : '';
    return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap '
         . $c['badge'] . '">' . $ico . s((string)$o['etiqueta']) . '</span>';
}
/** <option> de una lista, con la clave seleccionada. */
function cv_opt_options(string $lista, ?string $sel, string $placeholder = '— Selecciona —'): string {
    $h = $placeholder !== '' ? '<option value="">' . s($placeholder) . '</option>' : '';
    foreach (cv_opciones($lista) as $k => $o) {
        $h .= '<option value="' . s((string)$k) . '"' . ((string)$sel === (string)$k ? ' selected' : '') . '>' . s((string)$o['etiqueta']) . '</option>';
    }
    return $h;
}

// Compatibilidad con cv_type_chip() de ui.php (tipo de captación).
function cv_type_label(?string $t): string { return cv_opt_label('tipo_adquisicion', $t); }
function cv_type_icon(?string $t): string  { return cv_opt_icon('tipo_adquisicion', $t) ?? 'car'; }

/** Estados que forman las columnas del kanban (excluye archivada/liberada). */
function cv_estados_kanban(): array {
    $out = [];
    foreach (cv_opciones('estado') as $k => $o) {
        if (in_array($k, ['archivada', 'liberada'], true)) continue;
        $out[$k] = $o;
    }
    return $out;
}
function cv_estado_cerrado(?string $clave): bool { return in_array((string)$clave, ['comprada', 'rechazada'], true); }
function cv_estado_badge(?string $clave): string { return cv_opt_badge('estado', $clave); }

// ═══════════════════════════════════════════════════════════════════════════
// PROPIEDAD DEL REGISTRO · SEMÁFORO DE DISPONIBILIDAD
// ═══════════════════════════════════════════════════════════════════════════

/**
 * ¿El usuario actual es administrador? El core es la autoridad; en preview
 * standalone (sin core) se asume que sí para poder probar el módulo entero.
 */
function cv_es_admin(): bool {
    // Cacheada: la pintan todos los ⚙️ de bloque de la ficha y del formulario.
    static $es = null;
    if ($es !== null) return $es;
    $es = cv_es_admin_calcular();
    return $es;
}
function cv_es_admin_calcular(): bool {
    $u = cv_current_user();
    if (is_array($u)) {
        foreach (['is_admin', 'admin', 'es_admin'] as $k) {
            if (!empty($u[$k])) return true;
        }
        $rol = strtolower((string)($u['role'] ?? $u['rol'] ?? $u['group_name'] ?? ''));
        if ($rol !== '' && (strpos($rol, 'admin') !== false || strpos($rol, 'director') !== false)) return true;
        if ($rol !== '') return false;                    // rol conocido y no admin
        if (isset($u['group_id']) && (int)$u['group_id'] === 1) return true;
    }
    return !is_file(dirname(__DIR__, 3) . '/db.php');     // preview sin core
}

/** ¿Puede el usuario actual editar esta captación? (captador asignado o admin). */
function cv_puede_editar(?array $c): bool {
    if (!$c) return false;
    if (cv_es_admin()) return true;
    if (!empty($c['archivado_en'])) return false;         // archivada: reactivar primero
    $mio = (int)($c['comercial_id'] ?? 0) === cv_current_user_id();
    $libre = (int)($c['comercial_id'] ?? 0) === 0 || !empty($c['liberado_en']);
    return $mio || $libre;
}

/**
 * Semáforo de disponibilidad: verde (libre o mía), ámbar (de otro comercial),
 * rojo (cerrada), gris (liberada, reclamable), azul (archivada).
 * Devuelve ['color','label','icon','chip'].
 */
function cv_semaforo(array $c): array {
    if (!empty($c['archivado_en'])) {
        return ['color' => 'blue', 'label' => 'Archivada · reactivable', 'icon' => 'archive',
                'chip' => 'bg-blue-50 text-blue-700 border-blue-200'];
    }
    if (!empty($c['liberado_en']) || (string)($c['estado'] ?? '') === 'liberada') {
        return ['color' => 'grey', 'label' => 'Liberada · reclamable', 'icon' => 'unlock',
                'chip' => 'bg-slate-100 text-slate-600 border-slate-300'];
    }
    if (cv_estado_cerrado($c['estado'] ?? null)) {
        return ['color' => 'red', 'label' => 'Cerrada', 'icon' => 'lock',
                'chip' => 'bg-red-50 text-red-700 border-red-200'];
    }
    $uid = cv_current_user_id();
    if ((int)($c['comercial_id'] ?? 0) === 0 || (int)$c['comercial_id'] === $uid) {
        return ['color' => 'green', 'label' => 'Libre o asignada a ti', 'icon' => 'circle-check',
                'chip' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
    }
    return ['color' => 'amber', 'label' => 'La lleva ' . (string)($c['comercial_nombre'] ?: 'otro comercial'), 'icon' => 'user-lock',
            'chip' => 'bg-amber-50 text-amber-700 border-amber-200'];
}
/** Punto de color del semáforo para listas y tarjetas. */
function cv_semaforo_dot(array $c): string {
    $s = cv_semaforo($c);
    $map = ['green' => 'bg-emerald-500', 'amber' => 'bg-amber-500', 'red' => 'bg-red-500',
            'grey' => 'bg-slate-400', 'blue' => 'bg-blue-500'];
    return '<span class="inline-flex items-center" title="' . s($s['label']) . '">'
         . '<span class="w-2.5 h-2.5 rounded-full ' . ($map[$s['color']] ?? 'bg-slate-400') . '"></span></span>';
}

// ═══════════════════════════════════════════════════════════════════════════
// NORMALIZACIÓN (base de la detección de duplicados)
// ═══════════════════════════════════════════════════════════════════════════

/** Teléfono → solo dígitos, sin prefijo internacional (+34 / 0034 / 34 en 11-12 díg.). */
function cv_norm_tel($v): string {
    $d = preg_replace('/\D+/', '', (string)$v);
    if ($d === '') return '';
    if (strlen($d) > 9) {
        if (strpos($d, '0034') === 0) $d = substr($d, 4);
        elseif (strpos($d, '34') === 0 && strlen($d) >= 11) $d = substr($d, 2);
        elseif (strpos($d, '00') === 0) $d = substr($d, 2);
    }
    if (strlen($d) > 9) $d = substr($d, -9);              // se compara por los 9 últimos
    return $d;
}
/** Matrícula → mayúsculas sin espacios, guiones ni puntos. */
function cv_norm_matricula($v): string {
    $x = strtoupper((string)$v);
    $x = preg_replace('/[^A-Z0-9]/', '', $x);
    return (string)$x;
}
/**
 * Forma canónica de una matrícula resolviendo confusiones habituales de
 * tecleo/OCR: O→0, I→1, B→8, S→5, Z→2, Q→0, G→6. Dos matrículas escritas
 * «igual pero con otro carácter» comparten esta forma.
 */
function cv_fuzzy_matricula($v): string {
    return strtr(cv_norm_matricula($v), ['O' => '0', 'I' => '1', 'B' => '8', 'S' => '5', 'Z' => '2', 'Q' => '0', 'G' => '6']);
}
function cv_norm_vin($v): string { return cv_norm_matricula($v); }
/** Quita acentos y pasa a minúsculas (sin depender de mbstring/iconv). */
function cv_sin_acentos(string $s): string {
    $map = ['á'=>'a','à'=>'a','ä'=>'a','â'=>'a','ã'=>'a','é'=>'e','è'=>'e','ë'=>'e','ê'=>'e',
            'í'=>'i','ì'=>'i','ï'=>'i','î'=>'i','ó'=>'o','ò'=>'o','ö'=>'o','ô'=>'o','õ'=>'o',
            'ú'=>'u','ù'=>'u','ü'=>'u','û'=>'u','ñ'=>'n','ç'=>'c',
            'Á'=>'a','À'=>'a','Ä'=>'a','Â'=>'a','É'=>'e','È'=>'e','Ë'=>'e','Ê'=>'e',
            'Í'=>'i','Ì'=>'i','Ï'=>'i','Î'=>'i','Ó'=>'o','Ò'=>'o','Ö'=>'o','Ô'=>'o',
            'Ú'=>'u','Ù'=>'u','Ü'=>'u','Û'=>'u','Ñ'=>'n','Ç'=>'c'];
    return strtolower(strtr($s, $map));
}
/**
 * Nombre → tokens sin acentos, sin partículas ni tratamientos, ordenados
 * alfabéticamente (así «García López, Juan» y «Juan Garcia Lopez» coinciden).
 */
function cv_norm_nombre($v): string {
    $x = cv_sin_acentos((string)$v);
    $x = preg_replace('/[^a-z0-9 ]+/', ' ', $x);
    $stop = ['de', 'del', 'la', 'las', 'los', 'el', 'y', 'da', 'do', 'dos', 'sr', 'sra', 'don', 'dna', 'doña'];
    $t = array_values(array_filter(preg_split('/\s+/', trim((string)$x)) ?: [], function ($w) use ($stop) {
        return $w !== '' && strlen($w) > 1 && !in_array($w, $stop, true);
    }));
    sort($t);
    return implode(' ', $t);
}
function cv_norm_email($v): string { return strtolower(trim((string)$v)); }
/** URL de anuncio → sin esquema, www, barra final ni parámetros de seguimiento. */
function cv_norm_url($v): string {
    $u = strtolower(trim((string)$v));
    if ($u === '') return '';
    $u = preg_replace('#^https?://#', '', $u);
    $u = preg_replace('#^www\.#', '', (string)$u);
    $parts = explode('?', (string)$u, 2);
    $base  = rtrim($parts[0], '/');
    $qs    = '';
    if (isset($parts[1]) && $parts[1] !== '') {
        parse_str($parts[1], $q);
        foreach (array_keys($q) as $k) {
            if (preg_match('/^(utm_|fbclid|gclid|msclkid|ref|referrer|source|_ga|mkt_)/i', (string)$k)) unset($q[$k]);
        }
        ksort($q);
        if ($q) $qs = '?' . http_build_query($q);
    }
    return $base . $qs;
}
/** Similitud 0-100 entre dos cadenas ya normalizadas. */
function cv_similitud(string $a, string $b): int {
    if ($a === '' || $b === '') return 0;
    if ($a === $b) return 100;
    $pc = 0.0;
    similar_text($a, $b, $pc);
    $lev = levenshtein(substr($a, 0, 255), substr($b, 0, 255));
    $max = max(strlen($a), strlen($b));
    $levPc = $max > 0 ? (1 - $lev / $max) * 100 : 0;
    return (int)round(max(0, min(100, ($pc * 0.5) + ($levPc * 0.5))));
}

// ═══════════════════════════════════════════════════════════════════════════
// DETECCIÓN INTELIGENTE DE DUPLICADOS
// ═══════════════════════════════════════════════════════════════════════════

/** Umbrales configurables (%): ['bloqueo' => 90, 'aviso' => 60]. */
function cv_dup_umbrales(): array {
    return [
        'bloqueo' => max(1, (int)cv_setting_get('cv_dup_bloqueo_pct', 90)),
        'aviso'   => max(1, (int)cv_setting_get('cv_dup_aviso_pct', 60)),
    ];
}

/** Secreto HMAC compartido por formulario web y adaptador staff_mobile. */
function cv_dup_secreto(): string {
    $s = (string)cv_setting_get('cv_dup_token_secret', '');
    if (strlen($s) < 32) {
        try { $s = bin2hex(random_bytes(24)); }
        catch (Throwable $e) { $s = hash('sha256', uniqid('cv', true) . microtime(true)); }
        cv_setting_set('cv_dup_token_secret', $s);
    }
    return $s;
}

/** Huella estable de los datos sensibles que identifican un posible duplicado. */
function cv_dup_huella(array $d): string {
    return sha1(implode('|', [
        cv_norm_tel((string)($d['tel1'] ?? '')),
        cv_norm_tel((string)($d['tel2'] ?? '')),
        cv_norm_matricula((string)($d['matricula'] ?? '')),
        cv_norm_vin((string)($d['vin'] ?? '')),
        cv_norm_email((string)($d['email'] ?? '')),
        cv_norm_nombre((string)($d['nombre'] ?? '')),
    ]));
}

/** Crea un token de confirmación ligado al usuario, propósito y huella. */
function cv_dup_token_crear(string $proposito, string $huella, int $minutos = 180): string {
    $payload = ['p' => $proposito, 'u' => cv_current_user_id(), 'f' => $huella, 'e' => time() + $minutos * 60];
    $base = rtrim(strtr(base64_encode((string)json_encode($payload)), '+/', '-_'), '=');
    return $base . '.' . hash_hmac('sha256', $base, cv_dup_secreto());
}

/** Valida un token sin depender de sesión PHP, también para API móvil. */
function cv_dup_token_valido(?string $token, string $proposito, string $huella): bool {
    $token = trim((string)$token);
    if ($token === '' || strpos($token, '.') === false) return false;
    [$base, $firma] = explode('.', $token, 2);
    if (!hash_equals(hash_hmac('sha256', $base, cv_dup_secreto()), $firma)) return false;
    $json = base64_decode(strtr($base, '-_', '+/') . str_repeat('=', (4 - strlen($base) % 4) % 4), true);
    $payload = $json !== false ? json_decode((string)$json, true) : null;
    if (!is_array($payload)) return false;
    return (string)($payload['p'] ?? '') === $proposito
        && (int)($payload['u'] ?? 0) === cv_current_user_id()
        && (int)($payload['e'] ?? 0) >= time()
        && hash_equals((string)($payload['f'] ?? ''), $huella);
}

/**
 * Busca captaciones que puedan ser el mismo propietario o el mismo vehículo.
 *
 * $datos acepta: matricula, vin, tel1, tel2, nombre, email, poblacion, url, id
 * (id = captación en edición, se excluye de la comparación).
 *
 * Devuelve una lista ordenada por porcentaje descendente:
 *   ['captacion' => fila, 'pct' => int, 'campo' => string, 'motivo' => string,
 *    'nivel' => 'bloqueo'|'aviso'|'archivo'|'libre']
 *
 * `nivel`:
 *  - bloqueo → no se puede guardar (registro vivo de otro comercial o propio)
 *  - archivo → existe en el archivo: no bloquea, ofrece reactivar
 *  - libre   → existe pero está liberada: no bloquea, ofrece reclamar
 *  - aviso   → posible duplicado: exige confirmación explícita del usuario
 */
function cv_dup_buscar(array $datos, ?int $excluirId = null): array {
    $pdo = $GLOBALS['pdo'];
    $u   = cv_dup_umbrales();

    $tel1 = cv_norm_tel($datos['tel1'] ?? '');
    $tel2 = cv_norm_tel($datos['tel2'] ?? '');
    $mat  = cv_norm_matricula($datos['matricula'] ?? '');
    $matF = cv_fuzzy_matricula($datos['matricula'] ?? '');
    $vin  = cv_norm_vin($datos['vin'] ?? '');
    $nom  = cv_norm_nombre($datos['nombre'] ?? '');
    $ema  = cv_norm_email($datos['email'] ?? '');
    $pob  = cv_sin_acentos(trim((string)($datos['poblacion'] ?? '')));
    $url  = cv_norm_url($datos['url'] ?? '');

    if ($tel1 === '' && $tel2 === '' && $mat === '' && $vin === '' && $nom === '' && $ema === '' && $url === '') {
        return [];
    }

    // Se traen los candidatos plausibles (exactos por índice + los que comparten
    // prefijo de matrícula/teléfono) y se afina en PHP. El LIKE acota el escaneo
    // sin perder los casos difusos, que necesitan comparación carácter a carácter.
    $cols = 'id, comercial_id, comercial_nombre, asignado_en, estado, estado_previo, matricula, matricula_norm, matricula_fuzzy,
             vin_norm, marca, modelo, anio, plataforma, prop_nombre, prop_nombre_norm, prop_tel1, prop_tel1_norm, prop_tel2,
             prop_tel2_norm, prop_email_norm, poblacion, anuncio_url, archivado_en, archivado_tipo, liberado_en,
             ultimo_contacto_at, ultimo_contacto_resultado, created_at, updated_at';
    $where  = ['deleted_at IS NULL'];
    $params = [];
    if ($excluirId) { $where[] = 'id <> ?'; $params[] = $excluirId; }

    $or = [];
    if ($mat !== '')  { $or[] = 'matricula_norm = ?'; $params[] = $mat;
                        $or[] = 'matricula_fuzzy = ?'; $params[] = $matF;
                        $or[] = 'matricula_fuzzy LIKE ?'; $params[] = substr($matF, 0, max(1, strlen($matF) - 2)) . '%'; }
    if ($vin !== '')  { $or[] = 'vin_norm = ?'; $params[] = $vin; }
    foreach ([$tel1, $tel2] as $t) {
        if ($t === '') continue;
        $or[] = 'prop_tel1_norm = ?'; $params[] = $t;
        $or[] = 'prop_tel2_norm = ?'; $params[] = $t;
        $or[] = 'prop_tel1_norm LIKE ?'; $params[] = substr($t, 0, max(1, strlen($t) - 2)) . '%';
    }
    if ($ema !== '')  { $or[] = 'prop_email_norm = ?'; $params[] = $ema; }
    if ($url !== '')  { $or[] = 'anuncio_url LIKE ?'; $params[] = '%' . substr($url, 0, 60) . '%'; }
    if ($nom !== '')  {
        $primer = explode(' ', $nom)[0] ?? '';
        if ($primer !== '') { $or[] = 'prop_nombre_norm LIKE ?'; $params[] = '%' . $primer . '%'; }
    }
    if (!$or) return [];
    $where[] = '(' . implode(' OR ', $or) . ')';

    $st = $pdo->prepare('SELECT ' . $cols . ' FROM cv_captaciones WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 200');
    $st->execute($params);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $out = [];
    foreach ($filas as $c) {
        $best = ['pct' => 0, 'campo' => '', 'motivo' => ''];
        $set = function (int $pct, string $campo, string $motivo) use (&$best) {
            if ($pct > $best['pct']) $best = ['pct' => $pct, 'campo' => $campo, 'motivo' => $motivo];
        };

        // Matrícula
        $cMat = (string)($c['matricula_norm'] ?? '');
        $cMatF = (string)($c['matricula_fuzzy'] ?? '');
        if ($mat !== '' && $cMat !== '') {
            if ($mat === $cMat)            $set(100, 'matricula', 'Misma matrícula');
            elseif ($matF === $cMatF)      $set(95,  'matricula', 'Matrícula equivalente (caracteres confundibles 0/O, 1/I, 8/B, 5/S, 2/Z)');
            elseif (strlen($matF) === strlen($cMatF) && levenshtein($matF, $cMatF) === 1)
                                           $set(85,  'matricula', 'Matrícula casi idéntica (1 carácter de diferencia)');
        }
        // Bastidor
        if ($vin !== '' && $vin === (string)($c['vin_norm'] ?? '')) $set(100, 'vin', 'Mismo número de bastidor');
        // Teléfonos (cruzados principal/secundario)
        foreach ([$tel1, $tel2] as $t) {
            if ($t === '') continue;
            foreach ([(string)($c['prop_tel1_norm'] ?? ''), (string)($c['prop_tel2_norm'] ?? '')] as $ct) {
                if ($ct === '') continue;
                if ($t === $ct)                          $set(100, 'prop_tel1', 'Mismo teléfono del propietario');
                elseif (strlen($t) === strlen($ct) && levenshtein($t, $ct) === 1)
                                                         $set(80,  'prop_tel1', 'Teléfono con un dígito de diferencia');
            }
        }
        // Email
        if ($ema !== '' && $ema === (string)($c['prop_email_norm'] ?? '')) $set(95, 'prop_email', 'Mismo email del propietario');
        // URL del anuncio
        if ($url !== '' && $url === cv_norm_url((string)($c['anuncio_url'] ?? ''))) $set(90, 'anuncio_url', 'Mismo anuncio de origen');
        // Nombre + población
        if ($nom !== '' && !empty($c['prop_nombre_norm'])) {
            $sim = cv_similitud($nom, (string)$c['prop_nombre_norm']);
            $mismaPob = $pob !== '' && cv_sin_acentos((string)($c['poblacion'] ?? '')) === $pob;
            if ($sim >= 85 && $mismaPob)      $set(min(88, $sim), 'prop_nombre', 'Propietario con nombre muy similar en la misma población');
            elseif ($sim >= 92)               $set(min(80, $sim), 'prop_nombre', 'Propietario con nombre muy similar');
            elseif ($sim >= 75 && $mismaPob)  $set(min(70, $sim), 'prop_nombre', 'Propietario con nombre parecido en la misma población');
        }

        if ($best['pct'] < $u['aviso']) continue;

        if (!empty($c['archivado_en']))                                   $nivel = 'archivo';
        elseif (!empty($c['liberado_en']) || $c['estado'] === 'liberada') $nivel = 'libre';
        elseif ($best['pct'] >= $u['bloqueo'])                            $nivel = 'bloqueo';
        else                                                              $nivel = 'aviso';

        $c['_ultimo_contacto'] = $c['ultimo_contacto_at'] ?? null;
        $out[] = ['captacion' => $c, 'pct' => $best['pct'], 'campo' => $best['campo'], 'motivo' => $best['motivo'], 'nivel' => $nivel];
    }

    usort($out, function ($a, $b) {
        $orden = ['bloqueo' => 0, 'archivo' => 1, 'libre' => 2, 'aviso' => 3];
        $d = ($orden[$a['nivel']] ?? 9) <=> ($orden[$b['nivel']] ?? 9);
        return $d !== 0 ? $d : ($b['pct'] <=> $a['pct']);
    });
    return $out;
}

/** ¿Hay algún candidato que impida guardar? */
function cv_dup_bloquea(array $candidatos): bool {
    foreach ($candidatos as $c) if ($c['nivel'] === 'bloqueo') return true;
    return false;
}

/** Registra un intento de duplicado (bloqueado, avisado, confirmado o forzado). */
function cv_dup_registrar(?int $captacionId, string $campo, string $valor, int $pct, string $resultado, ?int $nuevaId = null, string $propietario = ''): void {
    try {
        $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_duplicados
            (captacion_id, captacion_nueva_id, valor, campo, porcentaje, resultado, usuario_id, usuario, comercial_propietario, created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?)');
        $st->execute([$captacionId, $nuevaId, mb_substr((string)$valor, 0, 190), $campo, $pct, $resultado,
                      cv_current_user_id(), cv_current_user_name(), $propietario, cv_now()]);
    } catch (Throwable $e) { error_log('[captacion dup] ' . $e->getMessage()); }
}

// ═══════════════════════════════════════════════════════════════════════════
// AUDITORÍA INMUTABLE
// ═══════════════════════════════════════════════════════════════════════════

function cv_audit(?int $captacionId, string $tipo, ?string $campo = null, $old = null, $new = null, ?string $motivo = null): void {
    try {
        $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_auditoria
            (captacion_id, tipo, campo, valor_anterior, valor_nuevo, motivo, usuario_id, usuario, ip, created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?)');
        $st->execute([
            $captacionId, $tipo, $campo,
            $old === null ? null : (string)$old,
            $new === null ? null : (string)$new,
            $motivo, cv_current_user_id(), cv_current_user_name(),
            (string)($_SERVER['REMOTE_ADDR'] ?? ''), cv_now(),
        ]);
    } catch (Throwable $e) { error_log('[captacion audit] ' . $e->getMessage()); }
}

/** Audita solo los campos que cambian. $labels: columna => etiqueta legible. Devuelve nº de cambios. */
/**
 * ¿Son el mismo valor a efectos de auditoría? Compara según el tipo del campo,
 * no como texto: «12500.00» y «12500» son el MISMO importe, y guardar un bloque
 * sin tocar nada no debe ensuciar el historial con cambios inventados (solo
 * cambiaba el formato con el que el navegador devolvía el número).
 */
function cv_valor_igual(?string $tipo, $a, $b): bool {
    $sa = $a === null ? '' : trim((string)$a);
    $sb = $b === null ? '' : trim((string)$b);
    if ($sa === $sb) return true;
    switch ((string)$tipo) {
        case 'numero':
        case 'decimal':
        case 'moneda':
        case 'porcentaje':
        case 'estrellas':
            if ($sa === '' || $sb === '') return false;      // vaciar un importe SÍ es un cambio
            if (!is_numeric($sa) || !is_numeric($sb)) return false;
            return abs((float)$sa - (float)$sb) < 0.00001;
        case 'si_no':
            $bool = static fn(string $x): int => ($x !== '' && $x !== '0') ? 1 : 0;
            return $bool($sa) === $bool($sb);
        case 'fecha':
            return substr($sa, 0, 10) === substr($sb, 0, 10);
        case 'fechahora':
            return substr(str_replace('T', ' ', $sa), 0, 16) === substr(str_replace('T', ' ', $sb), 0, 16);
        case 'relacion':
            return (int)$sa === (int)$sb;
    }
    return false;
}

/**
 * Audita solo los campos que cambian de verdad.
 * $tipos (opcional): columna => tipo de campo, para comparar por valor y no por
 * texto (ver cv_valor_igual).
 */
function cv_audit_diff(int $captacionId, array $old, array $new, array $labels, array $tipos = []): int {
    $n = 0;
    foreach ($labels as $col => $label) {
        $o = $old[$col] ?? null;
        $v = $new[$col] ?? null;
        if (cv_valor_igual($tipos[$col] ?? null, $o, $v)) continue;
        $tipo = $col === 'estado' ? 'estado' : ($col === 'comercial_id' ? 'traspaso' : 'campo');
        if ($col === 'estado') { $o = cv_opt_label('estado', $o === null ? null : (string)$o); $v = cv_opt_label('estado', $v === null ? null : (string)$v); }
        cv_audit($captacionId, $tipo, $label, $o, $v);
        $n++;
    }
    return $n;
}

// ═══════════════════════════════════════════════════════════════════════════
// ACTIVIDAD · PREAVISO · ARCHIVADO AUTOMÁTICO
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Marca actividad en una captación (reinicia el contador de inactividad).
 * Cuenta como actividad: contacto registrado, cambio de estado, edición de
 * campos, documento adjuntado o nota añadida.
 */
function cv_touch(int $captacionId, string $motivo = ''): void {
    try {
        $st = $GLOBALS['pdo']->prepare('UPDATE cv_captaciones SET ultima_actividad = ?, updated_at = ?, updated_by = ? WHERE id = ?');
        $st->execute([cv_now(), cv_now(), cv_current_user_name(), $captacionId]);
    } catch (Throwable $e) {}
}

/** Umbral de días de inactividad para un estado (null = archivado desactivado). */
function cv_archivo_umbral(?string $estado): ?int {
    if ((int)cv_setting_get('cv_archivo_activo', 1) !== 1) return null;
    $base = (int)cv_setting_get('cv_archivo_dias', 30);
    $porEstado = json_decode((string)cv_setting_get('cv_archivo_dias_por_estado', '{}'), true);
    if (is_array($porEstado) && $estado !== null && isset($porEstado[$estado]) && (int)$porEstado[$estado] > 0) {
        return (int)$porEstado[$estado];
    }
    return $base > 0 ? $base : null;
}

/** Días transcurridos desde la última actividad. */
function cv_dias_inactiva(array $c): int {
    $ref = (string)($c['ultima_actividad'] ?: $c['updated_at'] ?: $c['created_at'] ?: '');
    $t = $ref !== '' ? strtotime($ref) : false;
    if (!$t) return 0;
    return max(0, (int)floor((strtotime(cv_now()) - $t) / 86400));
}

/**
 * Días que faltan para el archivado automático (null si no aplica).
 *
 * No aplica a las cerradas ni a las **liberadas**: el archivado existe para que
 * ninguna captación quede retenida indefinidamente por un comercial que ya no la
 * trabaja, y una captación liberada no está retenida por nadie — está a
 * disposición de quien quiera reclamarla.
 */
function cv_dias_para_archivo(array $c): ?int {
    if (!empty($c['archivado_en']) || cv_estado_cerrado($c['estado'] ?? null)) return null;
    if (!empty($c['liberado_en']) || (string)($c['estado'] ?? '') === 'liberada') return null;
    $umbral = cv_archivo_umbral((string)($c['estado'] ?? ''));
    if ($umbral === null) return null;
    return $umbral - cv_dias_inactiva($c);
}

/** Chip de inactividad (verde/ámbar/rojo) para listas y ficha. */
function cv_inactividad_chip(array $c): string {
    $d = cv_dias_para_archivo($c);
    if ($d === null) return '';
    if ($d <= 0)      $cls = 'bg-red-50 text-red-700 border-red-200';
    elseif ($d <= 3)  $cls = 'bg-amber-50 text-amber-700 border-amber-200';
    elseif ($d <= 7)  $cls = 'bg-yellow-50 text-yellow-700 border-yellow-200';
    else return '';
    return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap ' . $cls . '"'
         . ' title="Archivado automático por inactividad">'
         . '<i data-lucide="alarm-clock" class="w-3 h-3"></i>' . ($d <= 0 ? 'Archivable' : 'Archiva en ' . $d . ' d') . '</span>';
}

/**
 * Barrido de archivado automático: preaviso a N días y archivado al llegar al
 * umbral. Idempotente (el preaviso solo se manda una vez al día por captación).
 * Devuelve ['avisadas' => n, 'archivadas' => n].
 */
function cv_archivo_barrido(): array {
    $res = ['avisadas' => 0, 'archivadas' => 0];
    if ((int)cv_setting_get('cv_archivo_activo', 1) !== 1) return $res;
    $pdo = $GLOBALS['pdo'];
    $preaviso = max(0, (int)cv_setting_get('cv_archivo_preaviso_dias', 3));
    try {
        // La bandeja «Scrapeados» no se archiva por inactividad: nadie la está
        // trabajando todavía porque aún no tiene comercial asignado.
        $st = $pdo->query("SELECT * FROM cv_captaciones
                           WHERE deleted_at IS NULL AND archivado_en IS NULL
                             AND liberado_en IS NULL
                             AND COALESCE(asignacion_pendiente, 0) = 0
                             AND estado NOT IN ('comprada','rechazada','archivada','liberada')");
        $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return $res; }

    foreach ($filas as $c) {
        $restan = cv_dias_para_archivo($c);
        if ($restan === null) continue;
        $id = (int)$c['id'];

        if ($restan <= 0) {
            $upd = $pdo->prepare('UPDATE cv_captaciones
                                  SET estado = ?, estado_previo = ?, archivado_en = ?, archivado_tipo = ?, archivado_motivo = ?, updated_at = ?
                                  WHERE id = ?');
            $upd->execute(['archivada', (string)$c['estado'], cv_now(), 'auto',
                           'Archivada automáticamente tras ' . cv_dias_inactiva($c) . ' días sin actividad.', cv_now(), $id]);
            cv_audit($id, 'archivo', 'Archivado automático', cv_opt_label('estado', (string)$c['estado']), 'Archivada',
                     'Inactividad de ' . cv_dias_inactiva($c) . ' días');
            if ((int)cv_setting_get('cv_notif_archivo', 1) === 1 && (int)$c['comercial_id'] > 0) {
                cv_notificar((int)$c['comercial_id'], 'warning',
                    'Captación archivada por inactividad',
                    'Tu captación ' . (string)($c['matricula'] ?: '#' . $id) . ' se ha archivado automáticamente por inactividad.',
                    'router.php?view=capt_ficha&id=' . $id);
            }
            $res['archivadas']++;
            continue;
        }

        if ($preaviso > 0 && $restan <= $preaviso) {
            $yaAvisada = !empty($c['aviso_archivo_en']) && substr((string)$c['aviso_archivo_en'], 0, 10) === cv_today();
            if ($yaAvisada) continue;
            $pdo->prepare('UPDATE cv_captaciones SET aviso_archivo_en = ? WHERE id = ?')->execute([cv_now(), $id]);
            if ((int)cv_setting_get('cv_notif_archivo', 1) === 1 && (int)$c['comercial_id'] > 0) {
                cv_notificar((int)$c['comercial_id'], 'warning',
                    'Captación a punto de archivarse',
                    'Tu captación ' . (string)($c['matricula'] ?: '#' . $id) . ' se archivará automáticamente en ' . $restan . ' día(s) por inactividad.',
                    'router.php?view=capt_ficha&id=' . $id);
            }
            $res['avisadas']++;
        }
    }
    return $res;
}

// ═══════════════════════════════════════════════════════════════════════════
// NOTIFICACIONES · TAREAS DEL CRM
// ═══════════════════════════════════════════════════════════════════════════

/** Notifica a un usuario del staff usando el canal común del core si existe. */
/**
 * Enlace que SÍ se puede abrir desde fuera del módulo.
 *
 * Dentro del módulo se navega con `router.php?view=capt_<pantalla>`, pero el
 * core solo sirve como página completa las vistas que son entrada de menú: una
 * notificación, una tarea o un evento de calendario que apunte a `capt_ficha`
 * acaba en el Dashboard. `capt_panel` sí es entrada de menú y sabe abrir la
 * pantalla interna (bloque `ir=`/`open=` de views/panel.php), así que todo
 * enlace que salga del módulo se traduce a esa forma.
 *
 * Los enlaces que no son del módulo se devuelven intactos.
 */
if (!function_exists('cv_url_externa')) {
    function cv_url_externa(string $url): string {
        if ($url === '' || !preg_match('/[?&]view=capt_([a-z]+)/', $url, $m)) return $url;
        $pantalla = $m[1];
        if ($pantalla === 'panel') return $url;

        $qs = ['view' => 'capt_panel', 'ir' => $pantalla];
        if (preg_match('/[?&]id=(\d+)/', $url, $mid) && (int)$mid[1] > 0) $qs['open'] = (int)$mid[1];
        if ($pantalla === 'ficha'  && preg_match('/[?&]tab=([a-z_]+)/', $url, $mt))     $qs['tab'] = $mt[1];
        if ($pantalla === 'config' && preg_match('/[?&]bloque=([a-z_]+)/', $url, $mb))  $qs['bloque'] = $mb[1];
        return 'admin.php?' . http_build_query($qs);
    }
}

function cv_notificar(int $userId, string $tipo, string $titulo, string $mensaje = '', string $link = '', array $meta = []): void {
    if ($userId <= 0) return;
    $link = cv_url_externa($link);       // sale del módulo: debe poder abrirse
    if (function_exists('core_notify')) {
        try {
            core_notify($userId, $titulo . ($mensaje !== '' ? ' — ' . $mensaje : ''), $tipo, $link !== '' ? $link : null,
                        array_merge(['module' => 'captacion_vehiculos'], $meta));
            return;
        } catch (Throwable $e) {}
    }
    try {
        $st = $GLOBALS['pdo']->prepare('INSERT INTO core_notifications (user_id, type, title, message, link, is_read, created_at)
                                        VALUES (?,?,?,?,?,0,?)');
        $st->execute([$userId, $tipo, $titulo, $mensaje, $link, cv_now()]);
    } catch (Throwable $e) {}
}

/**
 * Crea una tarea real del CRM (best effort: si el core no expone tareas, se
 * anota en la auditoría para no perder el aviso).
 */
function cv_tarea_crear(int $captacionId, string $titulo, ?int $userId = null, ?string $fecha = null, string $descripcion = ''): void {
    $userId = $userId ?: cv_current_user_id();
    $fecha  = $fecha ?: cv_today();
    // La tarea vive en el CRM, fuera del módulo: enlace abrible desde el shell.
    $link   = cv_url_externa('router.php?view=capt_ficha&id=' . $captacionId);
    if (function_exists('core_task_create')) {
        try {
            core_task_create([
                'title' => $titulo, 'description' => $descripcion, 'due_date' => $fecha,
                'assigned_to' => $userId, 'link' => $link, 'module' => 'captacion_vehiculos',
                'entity_type' => 'captacion', 'entity_id' => $captacionId,
            ]);
            return;
        } catch (Throwable $e) {}
    }
    foreach ([
        ['tasks', 'title', 'description', 'due_date', 'assigned_to'],
        ['core_tasks', 'title', 'description', 'due_date', 'user_id'],
    ] as $t) {
        try {
            $st = $GLOBALS['pdo']->prepare("INSERT INTO {$t[0]} ({$t[1]}, {$t[2]}, {$t[3]}, {$t[4]}, created_at) VALUES (?,?,?,?,?)");
            $st->execute([$titulo, $descripcion . ' ' . $link, $fecha, $userId, cv_now()]);
            return;
        } catch (Throwable $e) {}
    }
    cv_audit($captacionId, 'campo', 'Tarea pendiente', null, $titulo . ' (' . cv_date_es($fecha) . ')');
}

// ═══════════════════════════════════════════════════════════════════════════
// CAPTACIONES: LECTURA Y MÉTRICAS DE FICHA
// ═══════════════════════════════════════════════════════════════════════════

/** Fetch por id con whitelist de tablas del módulo. */
function cv_fetch(string $table, int $id): ?array {
    static $white = ['cv_captaciones', 'cv_contactos', 'cv_fotos', 'cv_documentos', 'cv_doc_items', 'cv_notas',
                     'cv_auditoria', 'cv_duplicados', 'cv_transferencias', 'cv_opciones', 'cv_bloques', 'cv_pestanas',
                     'cv_campos', 'cv_perfiles', 'cv_seguimientos', 'cv_anuncio_eventos', 'cv_import_lotes',
                     'clients', 'users'];
    if (!in_array($table, $white, true)) return null;
    $st = $GLOBALS['pdo']->prepare("SELECT * FROM $table WHERE id = ?");
    $st->execute([$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}
function cv_captacion(int $id, bool $conBorradas = false): ?array {
    $c = cv_fetch('cv_captaciones', $id);
    if (!$c) return null;
    if (!$conBorradas && !empty($c['deleted_at'])) return null;
    return $c;
}
function cv_captacion_label(array $c): string {
    $veh = trim((string)($c['marca'] ?? '') . ' ' . (string)($c['modelo'] ?? ''));
    $mat = (string)($c['matricula'] ?? '');
    if ($veh === '' && $mat === '') return 'Captación #' . (int)($c['id'] ?? 0);
    return trim($veh . ($veh !== '' && $mat !== '' ? ' · ' : '') . $mat);
}
/** Foto principal de la captación (fila de cv_fotos o null). */
function cv_foto_principal(int $captacionId): ?array {
    $st = $GLOBALS['pdo']->prepare('SELECT * FROM cv_fotos WHERE captacion_id = ? ORDER BY es_principal DESC, orden, id LIMIT 1');
    $st->execute([$captacionId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}
/** URL para servir una foto vía la acción foto_ver (nunca ruta de disco directa). */
function cv_foto_url(int $fotoId, string $view = 'capt_panel'): string {
    return 'router.php?view=' . rawurlencode($view) . '&action=foto_ver&id=' . $fotoId;
}

/** Progreso del checklist de documentación: ['pct','hechos','total','faltan_inventario']. */
function cv_doc_progreso(int $captacionId): array {
    $pdo = $GLOBALS['pdo'];
    $items = $pdo->query('SELECT * FROM cv_doc_items WHERE oculto = 0 ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $st = $pdo->prepare('SELECT item_clave, entregado, path FROM cv_documentos WHERE captacion_id = ?');
    $st->execute([$captacionId]);
    $estado = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $d) {
        $k = (string)$d['item_clave'];
        if ($k === '') continue;
        $estado[$k] = ['entregado' => (int)$d['entregado'] === 1, 'path' => (string)($d['path'] ?? '')];
    }
    $total = count($items); $hechos = 0; $faltan = [];
    foreach ($items as $it) {
        $k = (string)$it['clave'];
        $e = $estado[$k] ?? null;
        $ok = $e && $e['entregado'] && (!(int)$it['adjunto_obligatorio'] || $e['path'] !== '');
        if ($ok) $hechos++;
        elseif ((int)$it['obligatorio_inventario'] === 1) $faltan[] = (string)$it['nombre'];
    }
    return [
        'pct'    => $total > 0 ? (int)round($hechos * 100 / $total) : 0,
        'hechos' => $hechos, 'total' => $total, 'faltan_inventario' => $faltan,
    ];
}

/** Margen estimado = precio de venta esperado − precio de compra − costes. */
function cv_margen(array $c): ?float {
    $venta = $c['precio_venta_estimado'] !== null && $c['precio_venta_estimado'] !== '' ? (float)$c['precio_venta_estimado'] : null;
    if ($venta === null) return null;
    $compra = $c['precio_final'] !== null && $c['precio_final'] !== ''
        ? (float)$c['precio_final']
        : ($c['valoracion_interna'] !== null && $c['valoracion_interna'] !== '' ? (float)$c['valoracion_interna'] : (float)($c['precio_pedido'] ?? 0));
    $costes = (float)($c['coste_reacond'] ?? 0);
    return $venta - $compra - $costes;
}
/** Días que restan del compromiso de depósito de venta (null si no aplica). */
function cv_compromiso_dias(array $c): ?int {
    if ((string)($c['tipo_adquisicion'] ?? '') !== 'deposito_venta' || empty($c['compromiso_fin'])) return null;
    return cv_days_until((string)$c['compromiso_fin']);
}
/** Contador del compromiso con color: verde >15, ámbar 15-5, rojo <5 o vencido. */
function cv_compromiso_chip(array $c): string {
    $d = cv_compromiso_dias($c);
    if ($d === null) return '';
    if ($d < 5)       $cls = 'bg-red-50 text-red-700 border-red-200';
    elseif ($d <= 15) $cls = 'bg-amber-50 text-amber-700 border-amber-200';
    else              $cls = 'bg-emerald-50 text-emerald-700 border-emerald-200';
    $txt = $d < 0 ? 'Vencido hace ' . abs($d) . ' d' : 'Quedan ' . $d . ' d';
    return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full border text-[11px] font-semibold whitespace-nowrap ' . $cls . '">'
         . '<i data-lucide="hourglass" class="w-3 h-3"></i>' . $txt . '</span>';
}
/** Último contacto registrado (fila de cv_contactos o null). */
function cv_ultimo_contacto(int $captacionId): ?array {
    $st = $GLOBALS['pdo']->prepare('SELECT * FROM cv_contactos WHERE captacion_id = ? ORDER BY fecha DESC, id DESC LIMIT 1');
    $st->execute([$captacionId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}
/** Días sin contacto (null si nunca se registró ninguno). */
function cv_dias_sin_contacto(array $c): ?int {
    $ref = (string)($c['ultimo_contacto_at'] ?? '');
    if ($ref === '') return null;
    $t = strtotime($ref);
    if (!$t) return null;
    return max(0, (int)floor((strtotime(cv_now()) - $t) / 86400));
}

// ═══════════════════════════════════════════════════════════════════════════
// CLIENTES · USUARIOS · MÓDULOS
// ═══════════════════════════════════════════════════════════════════════════

// ── Esquema REAL de la tabla `clients` del core ─────────────────────────────
// El core cambia de esquema entre instalaciones (multiempresa, propiedad del
// registro, estado, borrado lógico...). Escribir «a ciegas» solo name/phone/
// email hacía que el contacto se creara pero NO apareciera en el listado de
// Clientes (columnas de propiedad/estado a NULL) o que el INSERT reventara por
// una columna NOT NULL sin valor por defecto. Por eso se inspecciona la tabla
// entera —nombre, tipo, si admite NULL y valor por defecto— antes de insertar.

/** Tipo lógico de una columna a partir de su tipo declarado (SQLite/MySQL). */
if (!function_exists('cv_col_kind')) {
    function cv_col_kind(string $tipo): string {
        $t = strtolower(trim($tipo));
        if ($t === '') return 'text';
        if (strpos($t, 'enum') === 0 || strpos($t, 'set(') === 0) return 'enum';
        if (strpos($t, 'tinyint(1)') !== false || strpos($t, 'bool') !== false || strpos($t, 'bit') === 0) return 'bool';
        if (strpos($t, 'datetime') !== false || strpos($t, 'timestamp') !== false) return 'datetime';
        if (strpos($t, 'point') !== false || strpos($t, 'blob') !== false) return 'text';
        if (strpos($t, 'int') !== false || strpos($t, 'year') !== false) return 'int';
        if (preg_match('/(decimal|numeric|float|double|real)/', $t)) return 'float';
        if (strpos($t, 'date') !== false) return 'date';
        if (strpos($t, 'time') !== false) return 'time';
        return 'text';
    }
}
/** Valores admitidos por un ENUM/SET de MySQL (vacío si no lo es). */
if (!function_exists('cv_col_enum_valores')) {
    function cv_col_enum_valores(string $tipo): array {
        if (!preg_match("/^(?:enum|set)\s*\((.*)\)\s*$/is", trim($tipo), $m)) return [];
        $out = [];
        if (preg_match_all("/'((?:[^'\\\\]|\\\\.|'')*)'/s", $m[1], $mm)) {
            foreach ($mm[1] as $v) $out[] = str_replace(["\\'", "''"], "'", $v);
        }
        return $out;
    }
}
/**
 * Esquema de `clients`: columna => [name, tipo, notnull, default, pk, auto,
 * generada, enum]. Cacheado por petición; `$recargar` fuerza la relectura.
 */
if (!function_exists('cv_clients_schema')) {
    function cv_clients_schema(bool $recargar = false): array {
        static $sch = null;
        if ($sch !== null && !$recargar) return $sch;
        $sch = [];
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) return $sch;
        try {
            if (cv_is_mysql($pdo)) {
                foreach ($pdo->query('SHOW COLUMNS FROM clients')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $n = (string)($r['Field'] ?? '');
                    if ($n === '') continue;
                    $extra = strtolower((string)($r['Extra'] ?? ''));
                    $tipo  = (string)($r['Type'] ?? '');
                    $sch[$n] = [
                        'name'     => $n,
                        'tipo'     => $tipo,
                        'notnull'  => strtoupper((string)($r['Null'] ?? 'YES')) === 'NO',
                        'default'  => $r['Default'] ?? null,
                        'pk'       => strtoupper((string)($r['Key'] ?? '')) === 'PRI',
                        'auto'     => strpos($extra, 'auto_increment') !== false,
                        // «DEFAULT_GENERATED» (timestamps) SÍ se puede escribir;
                        // VIRTUAL/STORED GENERATED no admite valor en el INSERT.
                        'generada' => strpos($extra, 'generated') !== false && strpos($extra, 'default_generated') === false,
                        'enum'     => cv_col_enum_valores($tipo),
                    ];
                }
            } else {
                foreach ($pdo->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $n = (string)($r['name'] ?? '');
                    if ($n === '') continue;
                    $tipo = (string)($r['type'] ?? '');
                    $sch[$n] = [
                        'name'     => $n,
                        'tipo'     => $tipo,
                        'notnull'  => (int)($r['notnull'] ?? 0) === 1,
                        'default'  => $r['dflt_value'] ?? null,
                        'pk'       => (int)($r['pk'] ?? 0) > 0,
                        'auto'     => (int)($r['pk'] ?? 0) > 0 && cv_col_kind($tipo) === 'int',
                        'generada' => false,
                        'enum'     => [],
                    ];
                }
            }
        } catch (Throwable $e) { $sch = []; }
        return $sch;
    }
}
/** Nombres de las columnas reales de `clients`. */
if (!function_exists('cv_clients_columns')) {
    function cv_clients_columns(): array {
        return array_keys(cv_clients_schema());
    }
}
/**
 * Forma normalizada de un nombre de columna: minúsculas, sin guiones ni guiones
 * bajos. Así `apellido_1`, `Apellido1` y `apellido1` son la misma columna a
 * efectos de emparejamiento con los candidatos.
 */
if (!function_exists('cv_col_norm')) {
    function cv_col_norm(string $c): string {
        return preg_replace('/[^a-z0-9]/', '', strtolower($c)) ?? strtolower($c);
    }
}
/** Primera columna existente de una lista de candidatas (emparejamiento normalizado). */
if (!function_exists('cv_clients_col')) {
    function cv_clients_col(array $candidatas, array $usadas = []): ?string {
        $idx = [];
        foreach (array_keys(cv_clients_schema()) as $realCol) $idx[cv_col_norm($realCol)] = $realCol;
        foreach ($candidatas as $cand) {
            $c = $idx[cv_col_norm($cand)] ?? null;
            if ($c !== null && !in_array($c, $usadas, true)) return $c;
        }
        return null;
    }
}
/** Todas las columnas de `clients` que llevan un teléfono, en orden de preferencia. */
if (!function_exists('cv_clients_cols_tel')) {
    function cv_clients_cols_tel(): array {
        $idx = [];
        foreach (array_keys(cv_clients_schema()) as $realCol) $idx[cv_col_norm($realCol)] = $realCol;
        $out = [];
        foreach (['phone', 'telefono', 'tel', 'mobile', 'movil', 'phone1', 'telefono1',
                  'phone2', 'telefono2', 'tel2', 'movil2', 'whatsapp', 'tel_movil', 'telefono_movil'] as $cand) {
            $c = $idx[cv_col_norm($cand)] ?? null;
            if ($c !== null && !in_array($c, $out, true)) $out[] = $c;
        }
        return $out;
    }
}

/**
 * Parte un nombre completo español en [nombre, primer apellido, segundo apellido].
 *
 * Las partículas («de», «del», «de la», «de los», «da», «van», «di»…) viajan
 * PEGADAS al apellido al que preceden: «María de la Fuente Ríos» →
 * ['María', 'de la Fuente', 'Ríos']. Con una sola palabra, todo es nombre.
 * Admite también el formato «Apellidos, Nombre» de algunos listados.
 */
if (!function_exists('cv_nombre_partir')) {
    function cv_nombre_partir(string $completo): array {
        $completo = trim(preg_replace('/\s+/u', ' ', $completo) ?? '');
        if ($completo === '') return ['', '', ''];

        // «Martínez Pérez, Carlos» → nombre detrás de la coma.
        if (strpos($completo, ',') !== false) {
            $partes = array_map('trim', explode(',', $completo, 2));
            if ($partes[0] !== '' && ($partes[1] ?? '') !== '') {
                $ap = preg_split('/\s+/u', $partes[0]) ?: [];
                $primero = array_shift($ap) ?? '';
                return [$partes[1], $primero, implode(' ', $ap)];
            }
        }

        $tokens = preg_split('/\s+/u', $completo) ?: [];
        if (count($tokens) <= 1) return [$completo, '', ''];

        $particulas = ['de', 'del', 'la', 'las', 'lo', 'los', 'el', 'da', 'das', 'do', 'dos',
                       'van', 'von', 'der', 'den', 'di', 'della', 'du', 'le', 'mac', 'mc',
                       'san', 'santa', 'y', 'i', 'bin', 'ben', 'al', "d'", 'st', "o'"];
        $esParticula = static function (string $t) use ($particulas): bool {
            $t = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
            return in_array(rtrim($t, '.'), $particulas, true);
        };

        $nombre = (string)array_shift($tokens);
        $ap1 = []; $ap2 = [];
        $cerrado = false;                       // ¿ya tenemos el primer apellido?
        foreach ($tokens as $t) {
            if (!$cerrado) {
                $ap1[] = $t;
                if (!$esParticula($t)) $cerrado = true;   // la partícula arrastra la palabra siguiente
                continue;
            }
            $ap2[] = $t;
        }
        return [$nombre, implode(' ', $ap1), implode(' ', $ap2)];
    }
}

/**
 * URL de la FICHA de un cliente en el CRM (no del listado).
 *
 * `router.php?view=clientes&id=N` abre el LISTADO: el core necesita además el
 * modo y la pestaña. Fuente única para todas las acciones que devuelven un
 * enlace a Clientes (`cliente_url` en el JSON).
 */
if (!function_exists('cv_cliente_url')) {
    function cv_cliente_url(int $id): string {
        return 'admin.php?view=clientes&modo=detalle&id=' . $id . '&tab=vista_general';
    }
}

/**
 * Construye la fila a insertar en `clients` para el esquema recibido.
 *
 * FUNCIÓN PURA: no toca la base de datos, así que se puede probar contra
 * cualquier esquema «difícil» (columnas NOT NULL sin defecto, propiedad,
 * estado, borrado lógico...) sin crear nada.
 *
 * @param array $schema Salida de cv_clients_schema() (o equivalente de prueba).
 * @param array $v      Valores lógicos: nombre, tel1, tel2, email, nif,
 *                      direccion, poblacion, provincia, cp, notas, captacion_id.
 * @param array $ctx    user_id, user_name, ahora, tipo, origen.
 * @return array ['datos' => [col => valor], 'motivos' => [col => motivo]]
 */
if (!function_exists('cv_clients_fila_construir')) {
    function cv_clients_fila_construir(array $schema, array $v, array $ctx = []): array {
        $ahora  = (string)($ctx['ahora'] ?? cv_now());
        $hoy    = substr($ahora, 0, 10);
        $uid    = (int)($ctx['user_id'] ?? 0);
        $uname  = trim((string)($ctx['user_name'] ?? ''));
        $tipo   = (string)($ctx['tipo'] ?? '');
        $origen = (string)($ctx['origen'] ?? '');

        $datos = []; $motivos = [];

        // Índice NORMALIZADO de columnas: minúsculas y sin guiones ni guiones
        // bajos. Sin él, una instalación con `apellido_1`, `dni_nie` o
        // `codigoPostal` no casaba con ningún candidato y esos datos se
        // quedaban fuera aunque la columna existiera (fallo real reportado:
        // nombre, apellidos, DNI y CP vacíos en la ficha del cliente).
        $idx = [];
        foreach (array_keys($schema) as $realCol) {
            $idx[cv_col_norm($realCol)] = $realCol;
        }
        $real = static function (string $cand) use ($idx): ?string {
            return $idx[cv_col_norm($cand)] ?? null;
        };

        $escribible = static function (string $c) use ($schema): bool {
            $m = $schema[$c] ?? null;
            if (!$m) return false;
            if (!empty($m['auto']) || !empty($m['generada'])) return false;
            if (!empty($m['pk']) && cv_col_kind((string)$m['tipo']) === 'int') return false;
            return true;
        };
        // $valor puede ser un escalar o un callable(array $meta) que devuelve el
        // valor adaptado al tipo de esa columna (null = no escribir).
        $poner = static function (array $cands, $valor, string $motivo, bool $todas = false)
                 use (&$datos, &$motivos, $schema, $escribible, $real): void {
            foreach ($cands as $cand) {
                $c = $real($cand);
                if ($c === null || array_key_exists($c, $datos) || !$escribible($c)) continue;
                $val = is_callable($valor) ? $valor($schema[$c]) : $valor;
                if ($val === null || $val === '') continue;
                $datos[$c]   = $val;
                $motivos[$c] = $motivo;
                if (!$todas) return;
            }
        };
        /** Valor de texto recortado al tamaño declarado de la columna. */
        $texto = static function (array $m, string $s) {
            if (preg_match('/\((\d+)\)/', (string)$m['tipo'], $mm)) {
                $max = (int)$mm[1];
                if ($max > 0 && mb_strlen($s) > $max) $s = mb_substr($s, 0, $max);
            }
            return $s;
        };
        /** Opción de un ENUM que mejor encaja con una lista de preferencias. */
        $enumPick = static function (array $enum, array $prefs) {
            foreach ($prefs as $p) {
                foreach ($enum as $e) {
                    if (stripos($e, $p) !== false) return $e;
                }
            }
            return $enum ? $enum[0] : null;
        };

        // ── 1 · Datos visibles del contacto ────────────────────────────────
        // 1.a · Nombre. Muchas instalaciones del CRM guardan el nombre y los
        // apellidos por SEPARADO: escribir ahí el nombre completo de una pieza
        // dejaba el formulario de edición del cliente con los tres campos en
        // blanco. Si hay columnas de apellido, se parte; y si además existe una
        // columna de nombre completo, se rellena TAMBIÉN con el nombre entero.
        $existe = static function (array $cands) use ($escribible, $real): ?string {
            foreach ($cands as $cand) {
                $c = $real($cand);
                if ($c !== null && $escribible($c)) return $c;
            }
            return null;
        };
        $nombreCompleto = trim((string)($v['nombre'] ?? ''));
        $colsCompleto   = ['name', 'nombre_completo', 'full_name', 'razon_social', 'cliente', 'titulo'];
        $colPila = $existe(['nombre', 'first_name', 'firstname', 'nombre_pila', 'given_name', 'name_first']);
        // El primer apellido incluye las variantes NUMERADAS (last_name1,
        // surname1, first_surname): en cores que nombran la pareja
        // last_name1/last_name2, la lista anterior no casaba ninguna candidata,
        // colAp1 quedaba null y el apellido central del nombre («Javier Ruiz
        // Ortega» → Ruiz) no se escribía en NINGUNA columna (bug real: el
        // cliente se creaba solo con first_name y last_name2).
        $colAp1  = $existe(['apellido1', 'apellidos1', 'primer_apellido', 'apellido_paterno',
                            'last_name', 'lastname', 'last_name1', 'surname', 'surname1',
                            'first_surname', 'apellido', 'apellidos']);
        $colAp2  = $existe(['apellido2', 'apellidos2', 'segundo_apellido', 'apellido_materno',
                            'second_surname', 'second_last_name', 'last_name2', 'lastname2',
                            'surname2']);

        if ($nombreCompleto !== '' && $colPila !== null && ($colAp1 !== null || $colAp2 !== null)) {
            [$nomPila, $ap1, $ap2] = cv_nombre_partir($nombreCompleto);
            // Sin columna para el segundo apellido, los dos van juntos en la primera.
            if ($colAp2 === null && $ap2 !== '') { $ap1 = trim($ap1 . ' ' . $ap2); $ap2 = ''; }
            // Y al revés: si solo existe columna de SEGUNDO apellido, los dos
            // van juntos en ella antes que perder el primero por el camino.
            if ($colAp1 === null && $ap1 !== '') { $ap2 = trim($ap1 . ' ' . $ap2); $ap1 = ''; }
            $poner([$colPila], static fn(array $m) => $texto($m, $nomPila), 'nombre');
            if ($colAp1 !== null) $poner([$colAp1], static fn(array $m) => $texto($m, $ap1), 'primer apellido');
            if ($colAp2 !== null) $poner([$colAp2], static fn(array $m) => $texto($m, $ap2), 'segundo apellido');
            // La columna de nombre completo, si existe, recibe el nombre entero.
            $poner($colsCompleto, static fn(array $m) => $texto($m, $nombreCompleto), 'nombre completo', true);
        } else {
            $poner(['name', 'nombre', 'razon_social', 'full_name', 'nombre_completo', 'cliente', 'titulo'],
                   static fn(array $m) => $texto($m, $nombreCompleto), 'nombre');
        }

        // 1.b · Teléfonos: el secundario se escribía en ninguna columna cuando
        // la tabla usaba `movil`/`mobile` en vez de `telefono2`. Se prueban
        // todas las variantes y nunca se pisa la del teléfono principal ($poner
        // salta las columnas ya escritas).
        $poner(['phone', 'telefono', 'tel', 'mobile', 'movil', 'phone1', 'telefono1'],
               static fn(array $m) => $texto($m, (string)($v['tel1'] ?? '')), 'teléfono');
        $poner(['telefono2', 'phone2', 'movil', 'mobile', 'celular', 'tel_movil', 'telefono_movil',
                'phone_mobile', 'tel2', 'movil2', 'whatsapp'],
               static fn(array $m) => $texto($m, (string)($v['tel2'] ?? '')), 'teléfono 2');
        $poner(['email', 'correo', 'mail', 'email1'],
               static fn(array $m) => $texto($m, (string)($v['email'] ?? '')), 'email');

        // 1.c · Documento de identidad en TODAS las variantes que existan: el
        // formulario de edición del cliente puede leer `dni`, `nie`, `documento`…
        // y no `nif` (el contacto se creaba con el DNI/NIE en blanco).
        $poner(['nif', 'dni', 'nie', 'dni_nie', 'documento', 'doc_identidad', 'documento_identidad', 'cif', 'tax_id', 'identificacion',
                'nif_cif', 'numero_documento', 'num_documento'],
               static fn(array $m) => $texto($m, (string)($v['nif'] ?? '')), 'DNI/NIF', true);

        $poner(['address', 'direccion', 'domicilio', 'calle'],
               static fn(array $m) => $texto($m, (string)($v['direccion'] ?? '')), 'dirección');
        $poner(['city', 'poblacion', 'localidad', 'ciudad', 'municipio'],
               static fn(array $m) => $texto($m, (string)($v['poblacion'] ?? '')), 'población');
        $poner(['province', 'provincia', 'estado_provincia'],
               static fn(array $m) => $texto($m, (string)($v['provincia'] ?? '')), 'provincia');

        // 1.d · Código postal: si no viene suelto, se extrae de la dirección
        // (5 dígitos, formato español). La dirección se copia igualmente entera.
        $cp = trim((string)($v['cp'] ?? ''));
        if ($cp === '') {
            $fuenteCp = trim((string)($v['direccion'] ?? '')) . ' ' . trim((string)($v['poblacion'] ?? ''));
            if (preg_match('/\b\d{5}\b/', $fuenteCp, $mcp)) $cp = $mcp[0];
        }
        $poner(['cp', 'codigo_postal', 'postal_code', 'zip', 'zipcode', 'zip_code', 'postcode'],
               static fn(array $m) => $texto($m, $cp), 'código postal', true);
        $poner(['zona', 'area', 'region', 'sector'],
               static fn(array $m) => $texto($m, (string)($v['provincia'] ?? '')), 'zona');
        $poner(['notes', 'notas', 'observaciones', 'comentarios', 'descripcion'],
               static fn(array $m) => $texto($m, (string)($v['notas'] ?? '')), 'notas');

        // ── 2 · Tipo de contacto (solo si la columna es de texto) ──────────
        if ($tipo !== '') {
            $poner(['tipo', 'type', 'tipo_cliente', 'client_type', 'categoria', 'category', 'segmento'],
                static function (array $m) use ($tipo, $texto, $enumPick) {
                    $k = cv_col_kind((string)$m['tipo']);
                    if ($k === 'enum') return $enumPick((array)$m['enum'], ['proveedor', 'particular', 'cliente']);
                    if ($k !== 'text') return null;               // catálogo numérico: no inventamos ids
                    return $texto($m, $tipo);
                }, 'tipo');
        }

        // ── 3 · Origen / procedencia ───────────────────────────────────────
        if ($origen !== '') {
            $poner(['origen', 'source', 'origin', 'procedencia', 'canal'],
                static function (array $m) use ($origen, $texto, $enumPick) {
                    $k = cv_col_kind((string)$m['tipo']);
                    if ($k === 'enum') return $enumPick((array)$m['enum'], ['otro', 'manual', 'web']);
                    if ($k !== 'text') return null;
                    return $texto($m, $origen);
                }, 'origen');
        }

        // ── 4 · Referencia a la captación, si el esquema tiene dónde ───────
        if ((int)($v['captacion_id'] ?? 0) > 0) {
            $poner(['captacion_id', 'captacion_vehiculo_id'], (int)$v['captacion_id'], 'captación');
        }

        // ── 5 · Propiedad del registro (TODAS las columnas que existan) ────
        // Sin esto, en los cores que filtran el listado por el usuario/agente
        // asignado el contacto se crea pero NO se ve en Clientes.
        $poner(['user_id', 'owner_id', 'assigned_to', 'assigned_user_id', 'responsable_id',
                'agente_id', 'comercial_id', 'created_by', 'creado_por', 'usuario_id',
                'vendedor_id', 'gestor_id'],
            static function (array $m) use ($uid, $uname, $texto) {
                $k = cv_col_kind((string)$m['tipo']);
                if ($k === 'int' || $k === 'float') return $uid > 0 ? $uid : null;
                if ($k === 'text') return $uname !== '' ? $texto($m, $uname) : null;
                return null;
            }, 'propiedad', true);
        $poner(['usuario', 'user_name', 'created_by_name', 'responsable', 'comercial', 'agente'],
            static function (array $m) use ($uname, $texto) {
                return cv_col_kind((string)$m['tipo']) === 'text' && $uname !== '' ? $texto($m, $uname) : null;
            }, 'propiedad', true);

        // ── 6 · Estado: el valor que significa «activo» según el tipo ──────
        $poner(['estado', 'status', 'activo', 'active', 'is_active', 'enabled', 'habilitado', 'estado_id'],
            static function (array $m) use ($enumPick, $texto) {
                $k = cv_col_kind((string)$m['tipo']);
                if ($k === 'bool' || $k === 'int' || $k === 'float') return 1;
                if ($k === 'enum') return $enumPick((array)$m['enum'], ['activ', 'alta', 'vigente', 'habilit']);
                if ($k === 'text') return $texto($m, 'activo');
                return null;
            }, 'estado', true);

        // ── 7 · Borrado lógico: explícito, nunca «lo que caiga» ────────────
        foreach (['deleted_at', 'fecha_baja', 'baja_en', 'archived_at', 'archivado_en'] as $c) {
            if (isset($schema[$c]) && !array_key_exists($c, $datos) && $escribible($c) && empty($schema[$c]['notnull'])) {
                $datos[$c] = null; $motivos[$c] = 'sin borrar';
            }
        }
        $poner(['is_deleted', 'deleted', 'borrado', 'eliminado', 'archivado', 'is_archived', 'baja'],
            static function (array $m) {
                $k = cv_col_kind((string)$m['tipo']);
                if ($k === 'bool' || $k === 'int' || $k === 'float') return 0;
                if ($k === 'text') return '0';
                return null;
            }, 'sin borrar', true);

        // ── 8 · Fechas ─────────────────────────────────────────────────────
        $fecha = static function (array $m) use ($ahora, $hoy) {
            $k = cv_col_kind((string)$m['tipo']);
            if ($k === 'date') return $hoy;
            if ($k === 'int' || $k === 'float') return strtotime($ahora) ?: time();
            if ($k === 'datetime' || $k === 'text') return $ahora;
            return null;
        };
        $poner(['created_at', 'fecha_alta', 'created', 'fecha_creacion', 'alta', 'date_created', 'fecha'],
               $fecha, 'fecha de alta', true);
        $poner(['updated_at', 'modified_at', 'updated', 'fecha_modificacion', 'modificado_en'],
               $fecha, 'fecha de modificación', true);

        // ── 9 · Red de seguridad: NOT NULL sin valor por defecto ───────────
        // Cualquier columna obligatoria que no hayamos rellenado recibe un
        // valor neutro según su tipo; si no, el INSERT falla en silencio.
        foreach ($schema as $c => $m) {
            if (array_key_exists($c, $datos) || !$escribible($c)) continue;
            if (empty($m['notnull'])) continue;
            if ($m['default'] !== null && $m['default'] !== '') continue;
            $k = cv_col_kind((string)$m['tipo']);
            if ($k === 'int' || $k === 'float' || $k === 'bool') $val = 0;
            elseif ($k === 'datetime') $val = $ahora;
            elseif ($k === 'date')     $val = $hoy;
            elseif ($k === 'time')     $val = '00:00:00';
            elseif ($k === 'enum')     $val = !empty($m['enum']) ? $m['enum'][0] : '';
            else                       $val = '';
            $datos[$c]   = $val;
            $motivos[$c] = 'obligatoria (valor neutro)';
        }

        return ['datos' => $datos, 'motivos' => $motivos];
    }
}

/**
 * Nombre visible de una fila de `clients`, venga el nombre en una columna o
 * repartido en nombre + apellidos (los CRM «a la española»).
 */
if (!function_exists('cv_client_nombre_fila')) {
    function cv_client_nombre_fila(array $fila): string {
        $val = static function (array $cands) use ($fila): string {
            return cv_fila_valor($fila, $cands);
        };
        foreach (['name', 'nombre_completo', 'full_name', 'razon_social', 'cliente', 'titulo'] as $c) {
            $v = $val([$c]);
            if ($v !== '') return $v;
        }
        $partes = [];
        foreach ([['nombre', 'first_name', 'firstname', 'nombre_pila', 'given_name'],
                  ['apellido1', 'apellidos1', 'primer_apellido', 'apellido_paterno', 'last_name', 'last_name1', 'surname', 'surname1', 'apellido', 'apellidos'],
                  ['apellido2', 'apellidos2', 'segundo_apellido', 'apellido_materno', 'second_surname', 'second_last_name', 'last_name2', 'surname2']] as $grupo) {
            $v = $val($grupo);
            if ($v !== '') $partes[] = $v;
        }
        return trim(implode(' ', $partes));
    }
}

/**
 * Primer valor no vacío de una fila entre varias columnas candidatas, con
 * emparejamiento NORMALIZADO (`apellido_1`, `Apellido1` y `apellido1` son la
 * misma columna). El esquema de `clients` cambia de una instalación del core a
 * otra, así que leer por nombre exacto pierde datos en silencio.
 */
if (!function_exists('cv_fila_valor')) {
    function cv_fila_valor(array $fila, array $candidatas): string {
        $idx = [];
        foreach (array_keys($fila) as $col) $idx[cv_col_norm((string)$col)] = $col;
        foreach ($candidatas as $cand) {
            $c = $idx[cv_col_norm((string)$cand)] ?? null;
            if ($c === null) continue;
            $v = trim((string)($fila[$c] ?? ''));
            if ($v !== '') return $v;
        }
        return '';
    }
}

/**
 * Datos del propietario a partir de una fila de `clients` — el INVERSO de
 * `cv_clients_fila_construir()`.
 *
 * Se usa al vincular una captación con un contacto que ya existe en Clientes:
 * si el propietario es ese cliente, sus datos son los mismos y no tiene sentido
 * volver a teclearlos. Devuelve claves de CAPTACIÓN (las de `cv_campos_sistema`)
 * y solo las que traen algo; nunca inventa nada.
 *
 * El teléfono principal y el secundario salen de las columnas de teléfono que
 * tenga la tabla (`cv_clients_cols_tel`), sin repetir el mismo número en las dos.
 *
 * @return array<string, string> campo de captación => valor
 */
if (!function_exists('cv_client_datos_captacion')) {
    function cv_client_datos_captacion(array $fila): array {
        if (!$fila) return [];
        $out = [];

        $nombre = cv_client_nombre_fila($fila);
        if ($nombre !== '') $out['prop_nombre'] = $nombre;

        // Teléfonos: en orden de preferencia de la tabla, sin duplicar el mismo
        // número (una instalación puede repetirlo en `phone` y en `movil`).
        // Si la introspección del esquema no está disponible (o la fila viene de
        // otro sitio), se deducen de las claves de la propia fila: perder el
        // teléfono aquí sería perder justo el dato que ha traído hasta aquí.
        $colsTel = cv_clients_cols_tel();
        if (!$colsTel) {
            $idxFila = [];
            foreach (array_keys($fila) as $col) $idxFila[cv_col_norm((string)$col)] = $col;
            foreach (['phone', 'telefono', 'tel', 'mobile', 'movil', 'phone1', 'telefono1',
                      'phone2', 'telefono2', 'tel2', 'movil2', 'whatsapp', 'tel_movil', 'telefono_movil'] as $cand) {
                $c = $idxFila[cv_col_norm($cand)] ?? null;
                if ($c !== null && !in_array($c, $colsTel, true)) $colsTel[] = $c;
            }
        }
        $tels = [];
        foreach ($colsTel as $col) {
            $v = trim((string)($fila[$col] ?? ''));
            if ($v === '') continue;
            $norm = cv_norm_tel($v);
            if ($norm === '') continue;
            foreach ($tels as $ya) { if (cv_norm_tel($ya) === $norm) continue 2; }
            $tels[] = $v;
            if (count($tels) === 2) break;
        }
        if (isset($tels[0])) $out['prop_tel1'] = $tels[0];
        if (isset($tels[1])) $out['prop_tel2'] = $tels[1];

        $mapa = [
            'prop_email'            => ['email', 'correo', 'mail', 'email1', 'correo_electronico', 'e_mail'],
            'prop_nif'              => ['nif', 'dni', 'cif', 'nif_cif', 'dni_nie', 'documento', 'num_documento', 'identificacion', 'tax_id', 'vat'],
            'prop_direccion_fiscal' => ['direccion', 'direccion_fiscal', 'domicilio', 'address', 'address1', 'calle', 'via'],
            'poblacion'             => ['poblacion', 'ciudad', 'localidad', 'municipio', 'city', 'town'],
            'provincia'             => ['provincia', 'province', 'state', 'region'],
            'codigo_postal'         => ['cp', 'codigo_postal', 'codpostal', 'postal_code', 'zip', 'zipcode', 'postcode'],
        ];
        foreach ($mapa as $campo => $cands) {
            $v = cv_fila_valor($fila, $cands);
            if ($v !== '') $out[$campo] = $v;
        }

        return $out;
    }
}
function cv_client_name(int $id): string {
    if ($id <= 0) return '—';
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT * FROM clients WHERE id = ?');
        $st->execute([$id]);
        $fila = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $n = $fila ? cv_client_nombre_fila($fila) : '';
        return $n !== '' ? $n : 'Cliente #' . $id;
    } catch (Throwable $e) { return 'Cliente #' . $id; }
}
/** Busca un cliente del CRM por teléfono normalizado (detección "¿ya es cliente?"). */
function cv_cliente_por_telefono(string $tel): ?array {
    $t = cv_norm_tel($tel);
    if ($t === '' || strlen($t) < 6) return null;
    $cols = cv_clients_cols_tel();
    if (!$cols) return null;
    // Prefiltro barato por los últimos 6 dígitos (LIKE) y comparación fina con
    // los números ya normalizados: «+34 600 11 22 33» y «600112233» son el mismo.
    $cola  = substr($t, -6);
    $where = []; $params = [];
    foreach ($cols as $c) { $where[] = $c . ' LIKE ?'; $params[] = '%' . $cola . '%'; }
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT * FROM clients WHERE ' . implode(' OR ', $where) . ' LIMIT 200');
        $st->execute($params);
        $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($filas as $c) {
            foreach ($cols as $col) {
                if (!isset($c[$col])) continue;
                if (cv_norm_tel((string)$c[$col]) === $t) return $c;
            }
        }
        // Los teléfonos guardados con separadores («600 11 22 33») no los caza el
        // LIKE: segunda pasada sin prefiltro, acotada.
        $st = $GLOBALS['pdo']->query('SELECT * FROM clients ORDER BY id DESC LIMIT 500');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
            foreach ($cols as $col) {
                if (!isset($c[$col])) continue;
                if (cv_norm_tel((string)$c[$col]) === $t) return $c;
            }
        }
    } catch (Throwable $e) {}
    return null;
}
function cv_clients_options(): array {
    $col = cv_clients_col(['name', 'nombre', 'razon_social', 'full_name']) ?? 'name';
    try {
        return $GLOBALS['pdo']->query('SELECT id, ' . $col . ' FROM clients ORDER BY ' . $col)
            ->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (Throwable $e) { return []; }
}
function cv_users_options(): array {
    try { return $GLOBALS['pdo']->query('SELECT id, name FROM users ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR) ?: []; }
    catch (Throwable $e) { return []; }
}
function cv_user_name(int $id): string {
    if ($id <= 0) return '—';
    static $cache = [];
    if (isset($cache[$id])) return $cache[$id];
    try {
        $st = $GLOBALS['pdo']->prepare('SELECT name FROM users WHERE id = ?');
        $st->execute([$id]);
        $cache[$id] = (string)($st->fetchColumn() ?: 'Usuario #' . $id);
    } catch (Throwable $e) { $cache[$id] = 'Usuario #' . $id; }
    return $cache[$id];
}
/** Módulos del CRM con los que este se integra (lo consulta cv_integration_panel). */
function cv_crm_modules(): array {
    return [
        'captacion_vehiculos' => ['name' => 'Captación de vehículos'],
        'flota'               => ['name' => 'Flota · Inventario de vehículos'],
    ];
}
function cv_module_active(string $slug): bool {
    if (function_exists('core_module_active')) { try { return core_module_active($slug); } catch (Throwable $e) {} }
    return is_file(dirname(__DIR__, 2) . '/' . $slug . '/manifest.json');
}

// ═══════════════════════════════════════════════════════════════════════════
// NORMALIZACIÓN AL GUARDAR
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Rellena las columnas *_norm de una fila a partir de sus valores visibles.
 * Debe llamarse SIEMPRE antes de INSERT/UPDATE de cv_captaciones: de ellas
 * dependen los índices y la detección de duplicados.
 */
function cv_normalizar_fila(array $d): array {
    $d['matricula_norm']   = cv_norm_matricula($d['matricula'] ?? '');
    $d['matricula_fuzzy']  = cv_fuzzy_matricula($d['matricula'] ?? '');
    $d['vin_norm']         = cv_norm_vin($d['vin'] ?? '');
    $d['prop_tel1_norm']   = cv_norm_tel($d['prop_tel1'] ?? '');
    $d['prop_tel2_norm']   = cv_norm_tel($d['prop_tel2'] ?? '');
    $d['prop_nombre_norm'] = cv_norm_nombre($d['prop_nombre'] ?? '');
    $d['prop_email_norm']  = cv_norm_email($d['prop_email'] ?? '');
    return $d;
}

// ═══════════════════════════════════════════════════════════════════════════
// CAMBIO DE ESTADO CENTRALIZADO (v1.5.0)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Núcleo del cambio de estado de una captación: UPDATE (+motivo_rechazo si se
 * rechaza) + auditoría + entrada expresa «Cierre de compra» si se compra +
 * cv_touch. Extraído de actions/captacion_estado.php para que TODO cambio de
 * estado —acción, importador, seguimientos— quede registrado igual, venga de
 * donde venga. Las VALIDACIONES (propiedad, existencia de la clave, reglas de
 * cierre, archivadas…) son de quien llama: aquí solo se ejecuta y se audita.
 *
 * $opts: ['captacion' => fila ya cargada (ahorra el SELECT)].
 * Devuelve ['ok'=>bool, 'estado'?, 'anterior'?, 'sin_cambio'?, 'msg'?].
 */
function cv_estado_cambiar(int $id, string $nuevo, ?string $motivo = null, array $opts = []): array {
    $pdo = $GLOBALS['pdo'];
    $c   = $opts['captacion'] ?? cv_captacion($id);
    if (!$c) return ['ok' => false, 'msg' => 'La captación no existe o se ha eliminado.'];

    $anterior = (string)($c['estado'] ?? '');
    if ($nuevo === $anterior) {
        return ['ok' => true, 'sin_cambio' => true, 'estado' => $nuevo, 'anterior' => $anterior];
    }

    try {
        if ($nuevo === 'rechazada' && $motivo !== null && $motivo !== '') {
            $st = $pdo->prepare('UPDATE cv_captaciones SET estado = ?, motivo_rechazo = ?, updated_at = ?, updated_by = ? WHERE id = ?');
            $st->execute([$nuevo, $motivo, cv_now(), cv_current_user_name(), $id]);
        } else {
            $st = $pdo->prepare('UPDATE cv_captaciones SET estado = ?, updated_at = ?, updated_by = ? WHERE id = ?');
            $st->execute([$nuevo, cv_now(), cv_current_user_name(), $id]);
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo guardar el cambio de estado: ' . $e->getMessage()];
    }

    cv_audit($id, 'estado', 'Estado', cv_opt_label('estado', $anterior), cv_opt_label('estado', $nuevo),
             ($nuevo === 'rechazada' && $motivo !== null && $motivo !== '') ? cv_opt_label('motivo_rechazo', $motivo) : null);

    // El cierre por compra no exige nada al usuario, pero queda constancia expresa:
    // es el hito que habilita el volcado del vehículo a Inventario.
    if ($nuevo === 'comprada') {
        cv_audit($id, 'estado', 'Cierre de compra', null, cv_captacion_label($c),
                 'Captación cerrada como comprada por ' . cv_current_user_name() . '. Ya puede volcarse a Inventario.');
    }

    cv_touch($id);
    return ['ok' => true, 'estado' => $nuevo, 'anterior' => $anterior];
}

// ═══════════════════════════════════════════════════════════════════════════
// SEGUIMIENTOS PROGRAMADOS · AGENDA DEL CAPTADOR (v1.5.0)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Programa un seguimiento para una captación. $fecha en formato de BD
 * (Y-m-d H:i:s o Y-m-d). Audita y marca actividad. Devuelve el id creado
 * (0 si no se pudo crear: la agenda degrada, nunca rompe a quien llama).
 */
function cv_seguimiento_crear(int $captId, string $fecha, string $motivo, string $prioridad = 'media', ?int $contactoId = null): int {
    if ($captId <= 0 || trim($fecha) === '') return 0;
    try {
        $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_seguimientos
            (captacion_id, fecha_prevista, motivo, prioridad, estado, contacto_id, creado_por_id, creado_por, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?)');
        $st->execute([$captId, $fecha, mb_substr(trim($motivo), 0, 255), $prioridad ?: 'media', 'pendiente',
                      $contactoId, cv_current_user_id(), cv_current_user_name(), cv_now(), cv_now()]);
        $id = (int)$GLOBALS['pdo']->lastInsertId();
        cv_audit($captId, 'seguimiento', 'Seguimiento programado', null,
                 trim($motivo) !== '' ? trim($motivo) . ' — ' . cv_datetime_es($fecha) : cv_datetime_es($fecha));
        cv_touch($captId, 'seguimiento');
        return $id;
    } catch (Throwable $e) {
        error_log('[captacion seguimiento] ' . $e->getMessage());
        return 0;
    }
}

/**
 * Completa un seguimiento pendiente con su resultado. Si $nuevaFecha viene,
 * el seguimiento se marca `reprogramado` y se crea el siguiente con la misma
 * prioridad y motivo (encadenado). Devuelve ['ok'=>bool, 'msg'?,
 * 'siguiente_id'? (id del seguimiento encadenado si lo hay)].
 */
function cv_seguimiento_completar(int $id, string $resultado, ?string $nuevaFecha = null): array {
    $pdo = $GLOBALS['pdo'];
    try {
        $st = $pdo->prepare('SELECT * FROM cv_seguimientos WHERE id = ?');
        $st->execute([$id]);
        $seg = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { $seg = null; }
    if (!$seg) return ['ok' => false, 'msg' => 'El seguimiento no existe.'];
    if ((string)$seg['estado'] !== 'pendiente') {
        return ['ok' => false, 'msg' => 'Ese seguimiento ya no está pendiente.'];
    }

    $captId      = (int)$seg['captacion_id'];
    $reprograma  = $nuevaFecha !== null && trim($nuevaFecha) !== '';
    $estadoFinal = $reprograma ? 'reprogramado' : 'hecho';
    try {
        $pdo->prepare('UPDATE cv_seguimientos SET estado = ?, resultado = ?, completado_en = ?, completado_por = ?, updated_at = ? WHERE id = ?')
            ->execute([$estadoFinal, trim($resultado), cv_now(), cv_current_user_name(), cv_now(), $id]);
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo completar el seguimiento: ' . $e->getMessage()];
    }

    cv_audit($captId, 'seguimiento', $reprograma ? 'Seguimiento reprogramado' : 'Seguimiento completado',
             (string)($seg['motivo'] ?? ''), trim($resultado) !== '' ? trim($resultado) : $estadoFinal);
    cv_touch($captId, 'seguimiento');

    $out = ['ok' => true];
    if ($reprograma) {
        $sig = cv_seguimiento_crear($captId, trim($nuevaFecha), (string)($seg['motivo'] ?? ''),
                                    (string)($seg['prioridad'] ?? 'media'),
                                    $seg['contacto_id'] !== null ? (int)$seg['contacto_id'] : null);
        if ($sig > 0) $out['siguiente_id'] = $sig;
    }
    return $out;
}

/** Seguimientos pendientes de una captación, del más próximo al más lejano. */
function cv_seguimientos_pendientes(int $captId): array {
    try {
        $st = $GLOBALS['pdo']->prepare("SELECT * FROM cv_seguimientos
                                        WHERE captacion_id = ? AND estado = 'pendiente'
                                        ORDER BY fecha_prevista, id");
        $st->execute([$captId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

/**
 * Agenda del captador para el dashboard (OLA 2C): seguimientos de hoy y
 * vencidos, leads olvidados (sin contacto > cv_lead_olvidado_dias con estado
 * activo) y rachas de no-contesta (últimos N contactos seguidos con resultado
 * no_contesta, N = cv_nocontesta_max). $usuarioId filtra por comercial.
 * Cada lista trae la fila del seguimiento/captación con marca/modelo/matrícula.
 *
 * @return array{hoy:array,vencidos:array,olvidados:array,no_contesta_racha:array}
 */
function cv_seguimientos_agenda(?int $usuarioId = null): array {
    $out = ['hoy' => [], 'vencidos' => [], 'olvidados' => [], 'no_contesta_racha' => []];
    $pdo = $GLOBALS['pdo'];
    $hoy0 = cv_today() . ' 00:00:00';
    $hoy1 = cv_today() . ' 23:59:59';
    $filtroComercial = $usuarioId !== null && $usuarioId > 0 ? ' AND c.comercial_id = ' . (int)$usuarioId : '';

    // Seguimientos de hoy y vencidos (solo captaciones vivas y sin archivar).
    $base = "SELECT s.*, c.marca, c.modelo, c.matricula, c.comercial_id, c.comercial_nombre, c.estado AS capt_estado
               FROM cv_seguimientos s
               JOIN cv_captaciones c ON c.id = s.captacion_id
              WHERE s.estado = 'pendiente' AND c.deleted_at IS NULL AND c.archivado_en IS NULL" . $filtroComercial;
    try {
        $st = $pdo->prepare($base . ' AND s.fecha_prevista >= ? AND s.fecha_prevista <= ? ORDER BY s.fecha_prevista, s.id');
        $st->execute([$hoy0, $hoy1]);
        $out['hoy'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}
    try {
        $st = $pdo->prepare($base . ' AND s.fecha_prevista < ? ORDER BY s.fecha_prevista, s.id');
        $st->execute([$hoy0]);
        $out['vencidos'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}

    // Leads olvidados: activos no cerrados, sin contacto (ni actividad de alta)
    // desde hace más de cv_lead_olvidado_dias.
    $dias = max(1, (int)cv_setting_get('cv_lead_olvidado_dias', 10));
    try { $limite = (new DateTimeImmutable('now', cv_tz()))->modify('-' . $dias . ' days')->format('Y-m-d H:i:s'); }
    catch (Throwable $e) { $limite = date('Y-m-d H:i:s', time() - $dias * 86400); }
    try {
        $sql = "SELECT c.* FROM cv_captaciones c
                 WHERE c.deleted_at IS NULL AND c.archivado_en IS NULL
                   AND c.estado NOT IN ('comprada','rechazada','archivada','liberada')" . $filtroComercial . "
                   AND COALESCE(c.ultimo_contacto_at, c.created_at) < ?
                 ORDER BY COALESCE(c.ultimo_contacto_at, c.created_at)";
        $st = $pdo->prepare($sql);
        $st->execute([$limite]);
        $out['olvidados'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {}

    // Racha de no-contesta: prefiltro por el último resultado cacheado y
    // verificación de los últimos N contactos reales por captación.
    $n = max(1, (int)cv_setting_get('cv_nocontesta_max', 4));
    try {
        $sql = "SELECT c.* FROM cv_captaciones c
                 WHERE c.deleted_at IS NULL AND c.archivado_en IS NULL
                   AND c.estado NOT IN ('comprada','rechazada','archivada','liberada')" . $filtroComercial . "
                   AND c.ultimo_contacto_resultado = 'no_contesta'";
        $cand = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($cand) {
            $ult = $pdo->prepare('SELECT resultado FROM cv_contactos WHERE captacion_id = ? ORDER BY fecha DESC, id DESC LIMIT ' . $n);
            foreach ($cand as $c) {
                $ult->execute([(int)$c['id']]);
                $res = $ult->fetchAll(PDO::FETCH_COLUMN) ?: [];
                if (count($res) < $n) continue;
                $racha = true;
                foreach ($res as $r) if ((string)$r !== 'no_contesta') { $racha = false; break; }
                if ($racha) { $c['no_contesta_racha'] = $n; $out['no_contesta_racha'][] = $c; }
            }
        }
    } catch (Throwable $e) {}

    return $out;
}

// ═══════════════════════════════════════════════════════════════════════════
// EVENTOS DEL CICLO DE VIDA DEL ANUNCIO (v1.5.0)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Registra un evento del anuncio (alta, precio_baja, precio_sube, cambio,
 * retirado, republicado) asociado a un lote de importación. Best effort:
 * nunca rompe a quien llama.
 */
function cv_anuncio_evento(int $captId, ?int $loteId, string $tipo, ?string $campo = null, $antes = null, $despues = null): void {
    try {
        $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_anuncio_eventos
            (captacion_id, lote_id, tipo, campo, valor_anterior, valor_nuevo, created_at)
            VALUES (?,?,?,?,?,?,?)');
        $st->execute([$captId, $loteId, $tipo, $campo,
                      $antes === null ? null : (string)$antes,
                      $despues === null ? null : (string)$despues, cv_now()]);
    } catch (Throwable $e) { error_log('[captacion anuncio_evento] ' . $e->getMessage()); }
}

// ═══════════════════════════════════════════════════════════════════════════
// PARSERS TOLERANTES DEL SCRAPPER (v1.5.0 · scrapper_contract.md)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Dinero del scrapper → float|null. El scrapper manda miles con punto
 * («35.000», «35.000 €», «35000», «38.500,50»): el punto es SIEMPRE separador
 * de miles salvo que haya coma decimal presente. NO usar cv_dec() para estas
 * columnas: interpreta «11.990» como 11,99.
 */
function cv_scrap_precio($s): ?float {
    $v = trim((string)$s);
    if ($v === '') return null;
    $v = preg_replace('/[^0-9.,\-]/u', '', str_replace("\xc2\xa0", '', $v));
    if ($v === '' || $v === '-' || $v === '.' || $v === ',') return null;
    if (strpos($v, ',') !== false) {
        // Coma presente: es el decimal; los puntos son miles.
        $v = str_replace('.', '', $v);
        $v = str_replace(',', '.', $v);
    } else {
        // Sin coma: todo punto es de miles, nunca decimal.
        $v = str_replace('.', '', $v);
    }
    return is_numeric($v) ? (float)$v : null;
}

/**
 * Fecha dd/mm/yyyy MUY sucia del scrapper → 'Y-m-d'|null. Tolera separadores
 * /-., años de 2 cifras (13 → 2013) y corrige años de 3-4 cifras imposibles
 * (`24/06/0206` → 2026): si año < 1900 se prueban como candidatos
 * 2000 + últimos 2 dígitos y 2000 + los dígitos significativos sin ceros
 * (0206 → 06 → 2006 y 26 → 2026), se validan con checkdate y rango
 * 2000..año actual+1, y gana el más cercano al año en curso. null si no parsea.
 */
function cv_scrap_fecha($s): ?string {
    $v = trim((string)$s);
    if ($v === '') return null;
    // ISO (Y-m-d) primero: el patrón dd/mm también casaría dentro de «2026-06-24».
    if (preg_match('~^(\d{4})-(\d{2})-(\d{2})~', $v, $iso) && checkdate((int)$iso[2], (int)$iso[3], (int)$iso[1])) {
        return $iso[1] . '-' . $iso[2] . '-' . $iso[3];
    }
    if (!preg_match('~(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{1,4})~', $v, $m)) {
        return null;
    }
    $d = (int)$m[1]; $mes = (int)$m[2]; $y = (int)$m[3];
    $anioMax = (int)cv_now('Y') + 1;

    if ($y < 100) {
        $y = 2000 + $y;                                   // «13» → 2013
    }
    if ($y < 1900) {
        // Año imposible de 3-4 cifras: candidatos plausibles en 20xx.
        $cands = [2000 + ($y % 100)];
        $sig = preg_replace('/0+/', '', (string)$m[3]);   // dígitos sin ceros: 0206 → 26
        if ($sig !== '' && strlen($sig) <= 2) $cands[] = 2000 + (int)$sig;
        $mejor = null;
        foreach ($cands as $cand) {
            if ($cand < 2000 || $cand > $anioMax || !checkdate($mes, $d, $cand)) continue;
            if ($mejor === null || abs($cand - (int)cv_now('Y')) < abs($mejor - (int)cv_now('Y'))) $mejor = $cand;
        }
        if ($mejor === null) return null;
        $y = $mejor;
    }
    if ($y > $anioMax || !checkdate($mes, $d, $y)) return null;
    return sprintf('%04d-%02d-%02d', $y, $mes, $d);
}

/**
 * ID del anuncio a partir de su URL: milanuncios (`-123456789.htm`),
 * coches.net (`-12345678[-covo].aspx`), wallapop (`/item/...-123456789`) y,
 * como genérico, el ÚLTIMO grupo de 6+ dígitos de la URL. null si nada.
 */
function cv_anuncio_id_desde_url($url): ?string {
    $u = trim((string)$url);
    if ($u === '') return null;
    if (preg_match('~milanuncios\.[a-z.]+/[^\s]*-(\d{6,})\.htm~i', $u, $m)) return $m[1];
    if (preg_match('~coches\.net/[^\s]*-(\d{6,})(?:-covo)?\.aspx~i', $u, $m)) return $m[1];
    if (preg_match('~wallapop\.[a-z.]+/item/[^\s]*?(\d{6,})~i', $u, $m)) return $m[1];
    if (preg_match_all('~(\d{6,})~', $u, $m) && !empty($m[1])) return (string)end($m[1]);
    return null;
}

/**
 * Estado en texto libre del scrapper → clave de cv_opciones('estado')|null.
 * Tolerante: trim, minúsculas, sin acentos y sin signos. Primero intenta
 * casar con las etiquetas de los estados EXISTENTES (los custom del admin
 * también matchean); después aplica la tabla de sinónimos y valida la clave
 * resultante contra las opciones reales. «vendido» mapea a rechazada y deja
 * el motivo sugerido en $motivo (por referencia). Desconocido → null (el
 * importador pondrá `nueva` y avisará).
 */
function cv_estado_desde_texto($s, ?string &$motivo = null): ?string {
    $motivo = null;
    $t = trim((string)$s);
    if ($t === '') return null;
    $norm = static function (string $x): string {
        $x = cv_sin_acentos(mb_strtolower(trim($x)));
        $x = preg_replace('/[^a-z0-9 ]+/', ' ', $x);
        return trim(preg_replace('/\s+/', ' ', (string)$x));
    };
    $tn = $norm($t);
    if ($tn === '') return null;

    $estados = [];
    try { $estados = cv_opciones('estado', true); } catch (Throwable $e) { $estados = []; }

    // 1) Coincidencia directa con clave o etiqueta de un estado existente.
    foreach ($estados as $clave => $o) {
        if ($tn === $norm((string)$clave) || $tn === $norm((string)($o['etiqueta'] ?? ''))) return (string)$clave;
    }

    // 2) Tabla de sinónimos del scrapper (prefijos con «*»).
    $clave = null;
    if (in_array($tn, ['descartado', 'descartada', 'no interesa', 'no le interesa'], true)) $clave = 'rechazada';
    elseif ($tn === 'contactado' || $tn === 'contactada')                                   $clave = 'contactada';
    elseif (strpos($tn, 'cita') === 0)                                                      $clave = 'cita';
    elseif (strpos($tn, 'pendiente') === 0)                                                 $clave = 'pendiente_llamada';
    elseif ($tn === 'no contesta' || $tn === 'no responde')                                 $clave = 'no_contesta';
    elseif ($tn === 'interesado' || $tn === 'interesada')                                   $clave = 'interesado';
    elseif ($tn === 'seguimiento' || $tn === 'en seguimiento')                              $clave = 'seguimiento';
    elseif (strpos($tn, 'contrato') === 0)                                                  $clave = 'contrato_firmado';
    elseif ($tn === 'comprado' || $tn === 'comprada')                                       $clave = 'comprada';
    elseif ($tn === 'vendido' || $tn === 'vendida' || $tn === 'ya vendido')                 { $clave = 'rechazada'; $motivo = 'ya_vendido'; }
    elseif ($tn === 'nuevo' || $tn === 'nueva' || $tn === 'nuevo lead')                     $clave = 'nueva';

    // 3) La clave mapeada debe existir de verdad en la configuración.
    if ($clave !== null && (!$estados || isset($estados[$clave]))) return $clave;
    if ($clave === 'rechazada') $motivo = null;
    return null;
}

// ═══════════════════════════════════════════════════════════════════════════
// MÉTRICAS DE ACTIVIDAD COMERCIAL — se implementa en la OLA 2C (dashboards)
// ═══════════════════════════════════════════════════════════════════════════
//
// /**
//  * Agregados de actividad para ranking y dashboard sobre cv_contactos y
//  * cv_seguimientos del periodo: llamadas, contestadas (resultado ≠
//  * no_contesta), whatsapps, emails, seguimientos hechos, interesados, citas…
//  * $comercialId filtra por comercial; null = todos (agrupado por usuario_id).
//  *
//  * function cv_contactos_metricas(string $desde, string $hasta, ?int $comercialId = null): array
//  */

// ═══════════════════════════════════════════════════════════════════════════
// ¿ESTE TELÉFONO YA ESTÁ REGISTRADO? (v1.5.2 · regla única, transversal)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Índice de teléfonos de los clientes del CRM, construido UNA vez por petición.
 *
 * `cv_cliente_por_telefono()` hace dos consultas por número (LIKE + barrido de
 * respaldo). Llamarla fila a fila desde un listado de 25 filas dispararía 50
 * consultas: aquí se barre `clients` una sola vez y se indexa por teléfono
 * normalizado. Devuelve [tel_normalizado => id de cliente].
 */
function cv_clientes_tel_indice(int $limite = 1000): array {
    static $idx = null;
    if ($idx !== null) return $idx;
    $idx = [];
    try {
        $cols = cv_clients_cols_tel();
        if (!$cols) return $idx;
        $lim = max(1, min(5000, $limite));
        $st  = $GLOBALS['pdo']->query('SELECT * FROM clients ORDER BY id DESC LIMIT ' . $lim);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $fila) {
            foreach ($cols as $col) {
                if (!isset($fila[$col])) continue;
                $t = cv_norm_tel((string)$fila[$col]);
                if ($t === '' || strlen($t) < 6) continue;
                if (!isset($idx[$t])) $idx[$t] = (int)($fila['id'] ?? 0);
            }
        }
    } catch (Throwable $e) { $idx = []; }
    return $idx;
}

/**
 * ¿Este teléfono ya está en el sistema? Regla ÚNICA del módulo: la usan la
 * comprobación previa del alta, la bandeja «Scrapeados» y el importador.
 *
 * Busca en `cv_captaciones` por `prop_tel1_norm` y `prop_tel2_norm` — incluidas
 * las archivadas y las liberadas, excluidas las borradas (`deleted_at`) — y
 * además en los clientes del CRM. Devuelve `null` si el número está libre; si
 * no:
 *
 *   ['captacion'       => fila de cv_captaciones (o null si solo hay cliente),
 *    'comercial'       => nombre del comercial que la gestiona ('' si nadie),
 *    'comercial_id'    => int,
 *    'desde'           => fecha de asignación (o de alta si no la hay),
 *    'estado'          => clave de estado,
 *    'estado_label'    => etiqueta legible,
 *    'ultimo_contacto' => ['fecha' => ..., 'resultado' => ...] | null,
 *    'nivel'           => 'bloqueo' | 'aviso' | 'archivo' | 'libre',
 *    'cliente'         => ['id' => int, 'nombre' => string] | null,
 *    'total'           => cuántas captaciones comparten el número]
 *
 * `nivel`: bloqueo = captación viva de un comercial (o sin asignar) que se está
 * trabajando; archivo = solo existe archivada; libre = existe pero liberada;
 * aviso = no hay captación, pero el número es de un cliente del CRM.
 *
 * @param string   $tel        Teléfono tal cual lo escribió el usuario.
 * @param int|null $excluirId  Captación que NO cuenta (la que se está editando).
 * @param bool     $conCliente Consultar también los clientes del CRM.
 */
function cv_telefono_registrado(string $tel, ?int $excluirId = null, bool $conCliente = true): ?array {
    $t = cv_norm_tel($tel);
    if ($t === '' || strlen($t) < 6) return null;

    $filas = [];
    try {
        $sql = 'SELECT * FROM cv_captaciones
                 WHERE deleted_at IS NULL AND (prop_tel1_norm = ? OR prop_tel2_norm = ?)';
        $params = [$t, $t];
        if ($excluirId !== null && $excluirId > 0) { $sql .= ' AND id <> ?'; $params[] = $excluirId; }
        $sql .= ' ORDER BY id DESC LIMIT 50';
        $st = $GLOBALS['pdo']->prepare($sql);
        $st->execute($params);
        $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { $filas = []; }

    // Cliente del CRM con ese número (índice de una sola pasada).
    $cliente = null;
    if ($conCliente) {
        $idx = cv_clientes_tel_indice();
        if (isset($idx[$t]) && $idx[$t] > 0) {
            $cliente = ['id' => (int)$idx[$t], 'nombre' => cv_client_name((int)$idx[$t])];
        }
    }

    if (!$filas) {
        if ($cliente === null) return null;
        return [
            'captacion' => null, 'comercial' => '', 'comercial_id' => 0, 'desde' => null,
            'estado' => null, 'estado_label' => '—', 'ultimo_contacto' => null,
            'nivel' => 'aviso', 'cliente' => $cliente, 'total' => 0,
        ];
    }

    // La más relevante: primero las vivas, luego las liberadas, luego el archivo;
    // a igualdad, la más reciente (el SELECT ya viene por id DESC).
    $peso = function (array $c): int {
        if (!empty($c['archivado_en']))                                     return 2;
        if (!empty($c['liberado_en']) || ($c['estado'] ?? '') === 'liberada') return 1;
        return 0;
    };
    $mejor = null; $mejorPeso = 9;
    foreach ($filas as $c) {
        $p = $peso($c);
        if ($p < $mejorPeso) { $mejor = $c; $mejorPeso = $p; }
    }
    if ($mejor === null) return null;

    if ($mejorPeso === 2)      $nivel = 'archivo';
    elseif ($mejorPeso === 1)  $nivel = 'libre';
    else                       $nivel = 'bloqueo';

    $ultimo = null;
    if (!empty($mejor['ultimo_contacto_at'])) {
        $ultimo = ['fecha' => (string)$mejor['ultimo_contacto_at'],
                   'resultado' => (string)($mejor['ultimo_contacto_resultado'] ?? '')];
    }

    return [
        'captacion'       => $mejor,
        'comercial'       => trim((string)($mejor['comercial_nombre'] ?? '')),
        'comercial_id'    => (int)($mejor['comercial_id'] ?? 0),
        'desde'           => (string)($mejor['asignado_en'] ?? '') !== ''
                              ? (string)$mejor['asignado_en'] : (string)($mejor['created_at'] ?? ''),
        'estado'          => (string)($mejor['estado'] ?? ''),
        'estado_label'    => cv_opt_label('estado', (string)($mejor['estado'] ?? '')),
        'ultimo_contacto' => $ultimo,
        'nivel'           => $nivel,
        'cliente'         => $cliente,
        'total'           => count($filas),
    ];
}

/**
 * ¿Cuáles de estas captaciones tienen el teléfono REPETIDO? (motor único del
 * aviso «Ya registrado» que se pinta en todas las vistas del módulo.)
 *
 * Misma regla que `cv_telefono_registrado()`, pero resuelta en bloque para un
 * listado entero: dos consultas acotadas + el índice de clientes del CRM, en
 * vez de una consulta por fila. Una captación se marca si su teléfono (tel1 o
 * tel2, normalizados) coincide con OTRA captación viva —incluidas archivadas,
 * liberadas y las de la bandeja «Scrapeados»— o con un cliente del CRM.
 *
 * @param array $filas Filas con `id` y, si están, `prop_tel1_norm`/`prop_tel2_norm`
 *                     (si no vienen, se normalizan `prop_tel1`/`prop_tel2`).
 * @return array<int,bool> Mapa id => true de las que llevan aviso.
 */
function cv_dup_tel_marcar(array $filas): array {
    $aviso = [];
    try {
        $porNorm = [];                          // norm => [ids del listado con ese número]
        foreach ($filas as $f) {
            $id = (int)($f['id'] ?? 0);
            if ($id <= 0) continue;
            foreach ([['prop_tel1_norm', 'prop_tel1'], ['prop_tel2_norm', 'prop_tel2']] as [$kNorm, $kBruto]) {
                $n = trim((string)($f[$kNorm] ?? ''));
                if ($n === '') $n = cv_norm_tel((string)($f[$kBruto] ?? ''));
                if ($n === '' || strlen($n) < 6) continue;
                $porNorm[$n][] = $id;
            }
        }
        $norms = array_keys($porNorm);
        if (!$norms) return [];

        // 1) Otras captaciones (vivas, liberadas, archivadas o en la bandeja).
        foreach (array_chunk($norms, 400) as $trozo) {
            $in = implode(',', array_fill(0, count($trozo), '?'));
            $st = $GLOBALS['pdo']->prepare('SELECT id, prop_tel1_norm, prop_tel2_norm FROM cv_captaciones
                                             WHERE deleted_at IS NULL
                                               AND (prop_tel1_norm IN (' . $in . ') OR prop_tel2_norm IN (' . $in . '))');
            $st->execute(array_merge($trozo, $trozo));
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $o) {
                $oid = (int)$o['id'];
                foreach ([$o['prop_tel1_norm'], $o['prop_tel2_norm']] as $n) {
                    $n = trim((string)$n);
                    if ($n === '' || !isset($porNorm[$n])) continue;
                    foreach ($porNorm[$n] as $pid) {
                        if ($pid !== $oid) $aviso[$pid] = true;      // coincide con OTRA captación
                    }
                }
            }
        }
        // 2) Clientes del CRM (índice de una sola pasada, ya cacheado).
        $idxCli = cv_clientes_tel_indice();
        if ($idxCli) {
            foreach ($porNorm as $n => $ids) {
                if (!isset($idxCli[$n])) continue;
                foreach ($ids as $pid) $aviso[$pid] = true;
            }
        }
    } catch (Throwable $e) { return []; }
    return $aviso;
}

/**
 * Condición SQL que EXCLUYE la bandeja «Scrapeados» de las vistas de trabajo.
 *
 * Una fila importada del scrapper todavía NO es una captación que nadie esté
 * trabajando: vive en `capt_scrapeados` (asignacion_pendiente = 1) hasta que
 * alguien la asigna o pulsa «Pasar a captación». Hasta ese momento no debe
 * aparecer en el panel de captaciones, ni contar en sus métricas, ni en el
 * dashboard, ni en el ranking, ni ser archivada por inactividad.
 *
 * NO se aplica a la detección de duplicados ni a `cv_telefono_registrado()`:
 * ahí una fila de la bandeja SÍ cuenta (es justo el aviso «ya está en el
 * sistema» que evita que dos comerciales trabajen el mismo teléfono).
 *
 * COALESCE por si la instalación aún no pasó la migración 152.
 */
function cv_sql_no_pendiente(string $alias = 'c'): string {
    $a = $alias !== '' ? $alias . '.' : '';
    return 'COALESCE(' . $a . 'asignacion_pendiente, 0) = 0';
}
