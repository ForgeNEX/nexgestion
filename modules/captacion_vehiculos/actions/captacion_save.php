<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · captacion_save — alta y edición de captación.
 *
 * Qué hace, en orden (BUILD_SPEC §1, §3.1 y §3.2):
 *  1. Recoge SOLO las columnas descritas por el motor de campos
 *     (`cv_campos_sistema()`), convirtiendo cada valor según su tipo. Nada de
 *     listas de columnas escritas a mano.
 *  2. Valida los obligatorios del contrato: nombre y teléfono del propietario
 *     (lo único imprescindible del alta), comercial, estado y tipo de
 *     captación; plataforma y matrícula solo si vienen rellenas (el enlace del
 *     anuncio NO es obligatorio en ningún caso); días, inicio e importe
 *     garantizado si es depósito de venta (y CALCULA `compromiso_fin` = inicio + días); motivo
 *     si el estado es rechazada.
 *  3. Vuelve a ejecutar `cv_dup_buscar` EN SERVIDOR: el botón deshabilitado del
 *     navegador no es una protección. Un `bloqueo` solo pasa con token de
 *     `dup_forzar` (administrador); un `aviso` solo pasa con token de
 *     `dup_confirmar`. Todo intento queda en `cv_duplicados`.
 *  4. Normaliza SIEMPRE con `cv_normalizar_fila()` (de ahí viven los índices y
 *     la detección de duplicados) e inserta o actualiza.
 *  5. Al crear: sella `asignado_en`, `ultima_actividad`, `created_at/by`,
 *     audita `creacion` y crea la tarea «Primer contacto» con `cv_tarea_crear`.
 *     Al editar: `cv_audit_diff` con las etiquetas de `cv_campos()` y `cv_touch`.
 *  6. Guarda los campos personalizados con `cv_valores_guardar`.
 *  7. Éxito → HX-Location a capt_ficha (nunca la cabecera de redirección dura
 *     de htmx: esa navega la página entera y el core desvía al Dashboard).
 *     Errores de validación → ['errors' => [...], 'old' => $_POST].
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_form.crear', 'capt_form.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';
require_once __DIR__ . '/../includes/campos.php';

$pdo = $GLOBALS['pdo'];

// ═══════════════════════════════════════════════════════════════════════════
// TOKENS DE DUPLICADO (mismo esquema firmado que dup_confirmar / dup_forzar;
// se declaran con function_exists porque cada acción es un fichero autónomo).
// ═══════════════════════════════════════════════════════════════════════════
if (!function_exists('cv_dup_secreto')) {
    function cv_dup_secreto(): string {
        $s = (string)cv_setting_get('cv_dup_token_secret', '');
        if (strlen($s) < 32) {
            try { $s = bin2hex(random_bytes(24)); }
            catch (Throwable $e) { $s = hash('sha256', uniqid('cv', true) . microtime(true)); }
            cv_setting_set('cv_dup_token_secret', $s);
        }
        return $s;
    }
}
if (!function_exists('cv_dup_huella')) {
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
}
if (!function_exists('cv_dup_token_valido')) {
    function cv_dup_token_valido(?string $token, string $proposito, string $huella): bool {
        $token = trim((string)$token);
        if ($token === '' || strpos($token, '.') === false) return false;
        [$b, $firma] = explode('.', $token, 2);
        if (!hash_equals(hash_hmac('sha256', $b, cv_dup_secreto()), $firma)) return false;
        $json = base64_decode(strtr($b, '-_', '+/') . str_repeat('=', (4 - strlen($b) % 4) % 4), true);
        $p = $json !== false ? json_decode((string)$json, true) : null;
        if (!is_array($p)) return false;
        if ((string)($p['p'] ?? '') !== $proposito) return false;
        if ((int)($p['u'] ?? 0) !== cv_current_user_id()) return false;
        if ((int)($p['e'] ?? 0) < time()) return false;
        return hash_equals((string)($p['f'] ?? ''), $huella);
    }
}

// ── Registro en edición ─────────────────────────────────────────────────────
$id       = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
$existing = $id > 0 ? cv_captacion($id) : null;
if ($id > 0 && !$existing) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o fue eliminada.']);
}
$isEdit = $existing !== null;
if ($isEdit && !cv_puede_editar($existing)) {
    return cv_action_respond([
        'ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . (string)($existing['comercial_nombre'] ?: 'otro comercial')
               . '. Pide el traspaso para poder editarla.',
    ]);
}

$ahora = cv_now();
$uid   = cv_current_user_id();
$uname = cv_current_user_name();

// ═══════════════════════════════════════════════════════════════════════════
// 1 · ENTRADA → COLUMNAS, SEGÚN EL TIPO DE CADA CAMPO DEL MOTOR
// ═══════════════════════════════════════════════════════════════════════════
$sistema   = cv_campos_sistema();
$noEditable = ['captura_path', 'informe_dgt_path', 'acuerdo_path'];   // adjuntos: se gestionan en la ficha

/** Convierte un valor de $_POST al tipo de columna que describe el motor. */
$convertir = function (string $tipo, $raw) {
    if (is_array($raw)) $raw = implode(',', array_map('strval', $raw));
    $v = trim((string)$raw);
    switch ($tipo) {
        case 'numero':
            if ($v === '') return null;
            $v = str_replace(['.', ' '], '', $v);
            return is_numeric($v) ? (int)$v : null;
        case 'decimal':
        case 'moneda':
        case 'porcentaje':
            return cv_dec($v);
        case 'si_no':
            return ($v !== '' && $v !== '0') ? 1 : 0;
        case 'fecha':
            $v = substr($v, 0, 10);
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        case 'fechahora':
            $v = str_replace('T', ' ', $v);
            return $v !== '' ? substr($v, 0, 19) : null;
        case 'relacion':
            return (int)$v > 0 ? (int)$v : null;
        default:
            return $v;
    }
};

$data = [];
// Campos con algo escrito que NO se ha podido convertir a su tipo: un importe
// con letras, una fecha imposible… Antes se guardaban en blanco sin decir nada
// y el comercial descubría el hueco días después (reportado en QA: «Oferta
// realizada (€)» aceptó texto). Ahora se avisa campo a campo.
$invalidos = [];
foreach ($sistema as $clave => $def) {
    if (in_array($def['tipo'], ['archivo', 'imagen', 'galeria', 'calculado'], true)) continue;
    if (in_array($clave, $noEditable, true)) continue;
    // En edición solo se tocan los campos que el formulario ha enviado: los
    // bloques ocultos desde Configuración no deben borrar datos existentes.
    if (!array_key_exists($clave, $_POST)) {
        if ($isEdit) continue;
        if ($def['tipo'] !== 'si_no') continue;
    }
    $bruto = $_POST[$clave] ?? '';
    $data[$clave] = $convertir((string)$def['tipo'], $bruto);

    $escrito = trim((string)(is_array($bruto) ? implode(',', $bruto) : $bruto));
    if ($data[$clave] === null && $escrito !== ''
        && in_array($def['tipo'], ['numero', 'decimal', 'moneda', 'porcentaje', 'fecha'], true)) {
        $invalidos[$clave] = (string)$def['tipo'];
    }
}

// Texto visible tal cual lo teclea el comercial; la comparación va por *_norm.
if (array_key_exists('matricula', $data)) {
    $data['matricula'] = strtoupper(trim((string)$data['matricula']));
}

$plataforma = (string)($data['plataforma'] ?? ($existing['plataforma'] ?? ''));
$tipoAdq    = (string)($data['tipo_adquisicion'] ?? ($existing['tipo_adquisicion'] ?? ''));
$estado     = (string)($data['estado'] ?? ($existing['estado'] ?? ''));
if (!$isEdit) {
    if ($estado === '')  { $estado  = cv_opt_defecto('estado') ?: 'nueva'; $data['estado'] = $estado; }
    if ($tipoAdq === '') { $tipoAdq = cv_opt_defecto('tipo_adquisicion') ?: 'compra_directa'; $data['tipo_adquisicion'] = $tipoAdq; }
    if (empty($data['prioridad'])) $data['prioridad'] = cv_opt_defecto('prioridad') ?: 'media';
    if ((int)($data['comercial_id'] ?? 0) <= 0) $data['comercial_id'] = $uid;
    if (empty($data['fecha_deteccion'])) $data['fecha_deteccion'] = cv_today();
}

// ═══════════════════════════════════════════════════════════════════════════
// 2 · VALIDACIÓN
// ═══════════════════════════════════════════════════════════════════════════
$errors = [];
$valor  = function (string $k) use ($data, $existing) {
    if (array_key_exists($k, $data)) return $data[$k];
    return $existing[$k] ?? null;
};
$vacio = function (string $k) use ($valor): bool {
    $v = $valor($k);
    return $v === null || trim((string)$v) === '';
};

// Lo único imprescindible para dar de alta un lead es a quién llamar: nombre y
// teléfono del propietario. Plataforma y matrícula se completan después (una
// llamada entrante no siempre las trae); la matrícula la vuelve a exigir
// `inventario_preflight` antes de pasar el vehículo a inventario.
// Lo tecleado que no cuadra con su tipo se rechaza ANTES que nada: guardarlo en
// blanco sería perder el dato en silencio.
foreach ($invalidos as $clave => $tipo) {
    $errors[$clave] = $tipo === 'fecha'
        ? 'Esa fecha no es válida: usa el selector o escríbela completa.'
        : 'Escribe solo la cantidad, en números (por ejemplo 12.500 o 12.500,50).';
}

if (!$vacio('plataforma') && !cv_opt('plataforma', $plataforma)) $errors['plataforma'] = 'La plataforma seleccionada ya no existe.';
if ($vacio('prop_nombre'))      $errors['prop_nombre']      = 'El nombre del propietario es obligatorio.';
if ($vacio('prop_tel1'))        $errors['prop_tel1']        = 'El teléfono principal es obligatorio: es la clave de la detección de duplicados.';
else {
    // Un teléfono con letras se estaba aceptando: se quedaba en 3 dígitos y la
    // detección de duplicados dejaba de servir. Se exigen 9 dígitos —los de un
    // número español, que es por lo que compara el motor— salvo que traiga
    // prefijo internacional explícito, donde la longitud es otra según el país.
    $erroresTel = static function (?string $raw, string $etiqueta): ?string {
        $raw = (string)$raw;
        if (preg_match('/[^\d\s+().\-]/', $raw)) {
            return 'El teléfono solo puede llevar números (y, si acaso, prefijo, espacios o guiones).';
        }
        $internacional = preg_match('/^\s*(\+|00\d)/', $raw) === 1;
        $min = $internacional ? 6 : 9;
        if (strlen(cv_norm_tel($raw)) < $min) {
            return $etiqueta . ' no parece completo: escribe los 9 dígitos.';
        }
        return null;
    };
    $e1 = $erroresTel((string)$valor('prop_tel1'), 'El teléfono');
    if ($e1 !== null) $errors['prop_tel1'] = $e1;
    if (!$vacio('prop_tel2')) {
        $e2 = $erroresTel((string)$valor('prop_tel2'), 'El teléfono secundario');
        if ($e2 !== null) $errors['prop_tel2'] = $e2;
    }
}
if (!$vacio('matricula') && strlen(cv_norm_matricula((string)$valor('matricula'))) < 4) $errors['matricula'] = 'La matrícula no parece completa.';
if ((int)$valor('comercial_id') <= 0) $errors['comercial_id'] = 'Indica el comercial captador.';
if ($vacio('estado'))           $errors['estado']           = 'Selecciona el estado de la captación.';
elseif (!cv_opt('estado', $estado)) $errors['estado'] = 'El estado seleccionado ya no existe.';
if ($vacio('tipo_adquisicion')) $errors['tipo_adquisicion'] = 'Selecciona el tipo de captación.';
elseif (!cv_opt('tipo_adquisicion', $tipoAdq)) $errors['tipo_adquisicion'] = 'El tipo de captación seleccionado ya no existe.';

// El enlace del anuncio NUNCA es obligatorio (decisión del usuario, 31-jul-2026):
// aunque la plataforma sea online, el propietario puede llegar por cualquier vía
// —una llamada, un conocido, un cartel— sin que exista anuncio que pegar. Sigue
// siendo el dato más valioso cuando lo hay (si retiran el anuncio es lo único que
// queda), así que el formulario lo recomienda, pero no bloquea el alta.

// Depósito de venta: días, inicio e importe garantizado + cálculo del fin.
if ($tipoAdq === 'deposito_venta') {
    $dias = (int)$valor('dias_comprometidos');
    if ($dias <= 0)                     $errors['dias_comprometidos']  = 'Indica los días comprometidos.';
    if ($vacio('compromiso_inicio'))    $errors['compromiso_inicio']   = 'Indica la fecha de inicio del compromiso.';
    if ($valor('importe_garantizado') === null || (float)$valor('importe_garantizado') <= 0) {
        $errors['importe_garantizado'] = 'Indica el importe garantizado.';
    }
    if ($dias > 0 && !$vacio('compromiso_inicio')) {
        try {
            $ini = new DateTimeImmutable((string)$valor('compromiso_inicio'));
            $data['compromiso_fin'] = $ini->modify('+' . $dias . ' days')->format('Y-m-d');
        } catch (Throwable $e) { $errors['compromiso_inicio'] = 'La fecha de inicio no es válida.'; }
    }
} elseif (array_key_exists('compromiso_fin', $data)) {
    $data['compromiso_fin'] = $valor('compromiso_fin');
}

// Estado rechazada: motivo obligatorio.
if ($estado === 'rechazada' && $vacio('motivo_rechazo')) {
    $errors['motivo_rechazo'] = 'Indica por qué se ha rechazado la captación.';
}

if ($errors) {
    return [
        'ok' => false, 'type' => 'error',
        'msg' => 'Revisa los campos marcados en rojo.',
        'errors' => $errors, 'old' => $_POST,
    ];
}

// ═══════════════════════════════════════════════════════════════════════════
// 3 · DETECCIÓN DE DUPLICADOS EN SERVIDOR (§3.2)
// ═══════════════════════════════════════════════════════════════════════════
$dupDatos = [
    'tel1'      => (string)$valor('prop_tel1'),
    'tel2'      => (string)$valor('prop_tel2'),
    'matricula' => (string)$valor('matricula'),
    'vin'       => (string)$valor('vin'),
    'nombre'    => (string)$valor('prop_nombre'),
    'email'     => (string)$valor('prop_email'),
    'poblacion' => (string)$valor('poblacion'),
    'url'       => (string)$valor('anuncio_url'),
];
$huella   = cv_dup_huella($dupDatos);
$forzado  = cv_es_admin() && cv_dup_token_valido($_POST['dup_forzar_token'] ?? '', 'forzado', $huella);
$confirmado = cv_dup_token_valido($_POST['dup_token'] ?? '', 'confirmado', $huella);

// Edición sin tocar NINGUNO de los datos que provocan duplicado: la
// coincidencia ya existía y ya se resolvió en su día. Volver a exigir
// confirmación dejaría la ficha imposible de editar (ni para corregir una
// errata en el color). El control se aplica en cuanto se cambia un teléfono,
// la matrícula, el bastidor, el email o el nombre.
$sinCambiosDup = $isEdit && $huella === cv_dup_huella([
    'tel1'      => (string)($existing['prop_tel1'] ?? ''),
    'tel2'      => (string)($existing['prop_tel2'] ?? ''),
    'matricula' => (string)($existing['matricula'] ?? ''),
    'vin'       => (string)($existing['vin'] ?? ''),
    'email'     => (string)($existing['prop_email'] ?? ''),
    'nombre'    => (string)($existing['prop_nombre'] ?? ''),
]);

$cands   = cv_dup_buscar($dupDatos, $id > 0 ? $id : null);
$bloqueos = [];
$avisos   = [];
foreach ($cands as $c) {
    if ($c['nivel'] === 'bloqueo') $bloqueos[] = $c;
    elseif ($c['nivel'] === 'aviso') $avisos[] = $c;
}

$valorDe = function (string $campo) use ($dupDatos): string {
    switch ($campo) {
        case 'matricula':   return $dupDatos['matricula'];
        case 'vin':         return $dupDatos['vin'];
        case 'prop_tel1':   return $dupDatos['tel1'] !== '' ? $dupDatos['tel1'] : $dupDatos['tel2'];
        case 'prop_tel2':   return $dupDatos['tel2'];
        case 'prop_email':  return $dupDatos['email'];
        case 'prop_nombre': return $dupDatos['nombre'];
        case 'anuncio_url': return $dupDatos['url'];
    }
    return '';
};

if ($bloqueos && !$forzado && !$sinCambiosDup) {
    $errs = [];
    $lineas = [];
    foreach ($bloqueos as $b) {
        $c = $b['captacion'];
        $com = (string)($c['comercial_nombre'] ?: ((int)($c['comercial_id'] ?? 0) > 0 ? cv_user_name((int)$c['comercial_id']) : 'otro comercial'));
        cv_dup_registrar((int)$c['id'], (string)$b['campo'], $valorDe((string)$b['campo']),
                         (int)$b['pct'], 'bloqueado', null, $com);
        $errs[(string)$b['campo']] = 'Coincide con la captación ' . cv_captacion_label($c)
            . ' (' . (int)$b['pct'] . '% · ' . (string)$b['motivo'] . ').';
        $lineas[] = '⚠️ Esta captación ya la está trabajando ' . $com . ' desde '
                  . cv_date_es((string)($c['asignado_en'] ?: $c['created_at'])) . '.';
    }
    return [
        'ok' => false, 'type' => 'error',
        'msg' => implode(' ', array_unique($lineas))
               . ' No se puede crear un duplicado: abre la ficha existente o solicita el traspaso.',
        'errors' => $errs, 'old' => $_POST, 'bloqueo' => true,
    ];
}

if ($avisos && !$confirmado && !$forzado && !$sinCambiosDup) {
    $errs = [];
    foreach ($avisos as $a) {
        $c = $a['captacion'];
        cv_dup_registrar((int)$c['id'], (string)$a['campo'], $valorDe((string)$a['campo']),
                         (int)$a['pct'], 'aviso', null, (string)($c['comercial_nombre'] ?? ''));
        $errs[(string)$a['campo']] = 'Posible duplicado de ' . cv_captacion_label($c)
            . ' (' . (int)$a['pct'] . '% · ' . (string)$a['motivo'] . ').';
    }
    return [
        'ok' => false, 'type' => 'error',
        'msg' => 'Hay posibles duplicados. Marca «No es la misma persona ni el mismo vehículo» para poder guardar.',
        'errors' => $errs, 'old' => $_POST, 'aviso' => true,
    ];
}

// ═══════════════════════════════════════════════════════════════════════════
// 4 · NORMALIZACIÓN + ESCRITURA
// ═══════════════════════════════════════════════════════════════════════════
// cv_normalizar_fila necesita ver los valores visibles: en edición se completa
// con lo que ya hay en la ficha para no vaciar una columna *_norm por un campo
// que este formulario no envía.
$norm = cv_normalizar_fila([
    'matricula'   => $valor('matricula'),
    'vin'         => $valor('vin'),
    'prop_tel1'   => $valor('prop_tel1'),
    'prop_tel2'   => $valor('prop_tel2'),
    'prop_nombre' => $valor('prop_nombre'),
    'prop_email'  => $valor('prop_email'),
]);
foreach (['matricula_norm', 'matricula_fuzzy', 'vin_norm', 'prop_tel1_norm', 'prop_tel2_norm', 'prop_nombre_norm', 'prop_email_norm'] as $k) {
    $data[$k] = $norm[$k];
}

$comercialId = (int)$valor('comercial_id');
$data['comercial_id']     = $comercialId;
$data['comercial_nombre'] = $comercialId === $uid ? $uname : cv_user_name($comercialId);

if (!$isEdit) {
    $data['asignado_en']     = $ahora;         // lo sella la acción, nunca el formulario
    $data['ultima_actividad']= $ahora;
    $data['created_at']      = $ahora;
    $data['created_by']      = $uname;
    $data['updated_at']      = $ahora;
    $data['updated_by']      = $uname;

    $cols = array_keys($data);
    $sql  = 'INSERT INTO cv_captaciones (' . implode(', ', $cols) . ') VALUES ('
          . implode(', ', array_fill(0, count($cols), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($data));
    $id = (int)$pdo->lastInsertId();

    cv_audit($id, 'creacion', 'Alta de captación', null,
             cv_captacion_label($data + ['id' => $id]),
             'Captada en ' . cv_opt_label('plataforma', $plataforma) . ' por ' . $data['comercial_nombre'] . '.');

    // Si el administrador ha forzado el alta pese al bloqueo, el registro nuevo
    // queda enlazado con el existente en el panel de duplicados.
    if ($forzado && $bloqueos) {
        foreach ($bloqueos as $b) {
            $c = $b['captacion'];
            cv_dup_registrar((int)$c['id'], (string)$b['campo'], $valorDe((string)$b['campo']),
                             (int)$b['pct'], 'forzado_admin', $id, (string)($c['comercial_nombre'] ?? ''));
        }
    }
    if ($avisos && $confirmado) {
        foreach ($avisos as $a) {
            $c = $a['captacion'];
            cv_dup_registrar((int)$c['id'], (string)$a['campo'], $valorDe((string)$a['campo']),
                             (int)$a['pct'], 'confirmado_distinto', $id, (string)($c['comercial_nombre'] ?? ''));
        }
    }

    cv_tarea_crear($id, 'Primer contacto · ' . cv_captacion_label($data + ['id' => $id]),
                   $comercialId ?: $uid, cv_today(),
                   'Llamar al propietario ' . (string)$valor('prop_nombre') . ' (' . (string)$valor('prop_tel1') . ').');
    if ($comercialId > 0 && $comercialId !== $uid) {
        cv_notificar($comercialId, 'info', 'Nueva captación asignada',
            $uname . ' te ha asignado la captación ' . cv_captacion_label($data + ['id' => $id]) . '.',
            'router.php?view=capt_ficha&id=' . $id);
    }
} else {
    $data['updated_at'] = $ahora;
    $data['updated_by'] = $uname;
    // El comercial y su fecha de asignación son propiedad del registro: solo el
    // administrador los mueve, y con captacion_asignar (que exige motivo).
    if (!cv_es_admin()) {
        $data['comercial_id']     = (int)($existing['comercial_id'] ?: $comercialId);
        $data['comercial_nombre'] = (string)($existing['comercial_nombre'] ?: $data['comercial_nombre']);
    } elseif ((int)$existing['comercial_id'] !== (int)$data['comercial_id']) {
        $data['asignado_en'] = $ahora;
    }

    $sets = [];
    foreach (array_keys($data) as $c) $sets[] = $c . ' = ?';
    $pdo->prepare('UPDATE cv_captaciones SET ' . implode(', ', $sets) . ' WHERE id = ?')
        ->execute(array_merge(array_values($data), [$id]));

    // Diff auditado con las etiquetas configuradas por el administrador.
    $labels = [];
    foreach (cv_campos(true) as $clave => $campo) {
        if ((int)$campo['es_sistema'] !== 1) continue;
        if (!array_key_exists($clave, $data)) continue;
        $labels[$clave] = (string)$campo['etiqueta'];
    }
    cv_audit_diff($id, $existing, $data, $labels);
    cv_touch($id, 'Edición del formulario');
}

// ── 6 · Campos personalizados ───────────────────────────────────────────────
cv_valores_guardar($id, $_POST);

// ═══════════════════════════════════════════════════════════════════════════
// 7 · RESPUESTA
// ═══════════════════════════════════════════════════════════════════════════
$redirect = 'router.php?view=capt_ficha&id=' . $id . '&saved=1';
if (!empty($_GET['ajax']) || !empty($_POST['ajax'])) {
    return cv_action_respond([
        'ok'       => true,
        'id'       => $id,
        'redirect' => $redirect,
        'msg'      => $isEdit ? 'Captación actualizada correctamente.' : 'Captación creada y asignada. Ya tienes la tarea de primer contacto.',
    ]);
}
if (!headers_sent()) {
    if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
        // HX-Location, y nunca la cabecera de redirección dura de htmx: esa
        // provoca una navegación completa del navegador y el core, ante una
        // vista con menu:false pedida sin cabecera htmx, desvía al Dashboard.
        header('HX-Location: ' . json_encode([
            'path'   => $redirect,
            'target' => '#main-content',
            'swap'   => 'innerHTML',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    } else {
        header('Location: ' . $redirect, true, 303);
    }
    return;
}

// ── Sin cabeceras: la redirección viaja en el cuerpo ────────────────────────
// El core puede haber volcado salida antes de invocar la acción (pasa en
// producción), y entonces `header()` no hace NADA: se guardaba la captación,
// no se redirigía a su ficha y el core repintaba el formulario vacío en el
// «Paso 1». Efecto para el comercial: acaba de rellenar una ficha entera,
// pulsa «Crear captación» y no ve ni mensaje ni resultado — parece que se ha
// perdido todo, cuando en realidad está guardada.
// El shell del core ejecuta los <script> de los fragmentos que inserta, así
// que la navegación y el aviso se hacen desde aquí.
$msg = $isEdit ? 'Captación actualizada correctamente.' : 'Captación creada y asignada. Ya tienes la tarea de primer contacto.';
echo '<script data-fragment-script="cv-guardado">(function(){'
   . 'var destino=' . json_encode($redirect, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';'
   . 'var aviso=' . json_encode($msg, JSON_UNESCAPED_UNICODE) . ';'
   . 'try{ if(window.cvToast) cvToast(aviso,"success");'
   . 'else window.dispatchEvent(new CustomEvent("cp-toast",{detail:{msg:aviso,type:"success"}})); }catch(e){}'
   . 'setTimeout(function(){ try{'
   . '  if(window.htmx) htmx.ajax("GET",destino,{target:"#main-content",swap:"innerHTML"});'
   . '  else window.location = destino;'
   . '}catch(e){ window.location = destino; } },60);'
   . '})();</script>';
return;
