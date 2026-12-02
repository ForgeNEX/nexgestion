<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · ficha_bloque_save — edición en línea de UN bloque de
 * la ficha (el id `bloque_save` ya lo ocupa el editor de bloques de
 * Configuración, que crea y edita filas de cv_bloques: no se puede reutilizar
 * sin dejar sin acción a la pantalla de configuración).
 *
 * Recibe `id` (captación) y `bloque` (clave de cv_bloques) y guarda SOLO los
 * campos de ese bloque. Reutiliza la misma lógica que captacion_save.php
 * (conversión por tipo, validación, normalización, motor de duplicados y
 * efectos derivados), limitada a la whitelist de `cv_campos_bloque($bloque)`:
 *
 *  1. Whitelist del bloque. Todo lo que llegue en el POST y no esté en ella se
 *     descarta; la columna de cv_captaciones solo se interpola tras validarla
 *     contra `cv_campos_sistema()` (nunca sale del POST).
 *  2. Propiedad del registro: cv_puede_editar(); archivada o borrada → rechazo.
 *  3. Obligatorios visibles del bloque → ['errors' => …, 'old' => $_POST].
 *  4. Si el bloque toca la identidad (matrícula, bastidor, teléfonos, nombre o
 *     email) se renormaliza con cv_normalizar_fila() y se vuelve a pasar por
 *     cv_dup_buscar() excluyendo la propia captación: un `bloqueo` rechaza el
 *     guardado con el mensaje literal del BUILD_SPEC §3.2 y queda registrado en
 *     cv_duplicados (cv_dup_registrar).
 *  5. Efectos derivados: recálculo de compromiso_fin, motivo obligatorio al
 *     rechazar y protección del comercial asignado (solo lo mueve el admin, con
 *     captacion_asignar). Si el tipo deja de ser depósito de venta, los datos
 *     del compromiso NO se borran: solo dejan de mostrarse.
 *  6. Auditoría con cv_audit_diff() + cv_touch() y campos personalizados con
 *     cv_valores_guardar() (restringidos también a este bloque).
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

$pdo = $GLOBALS['pdo'];

// ── 1 · Registro y bloque ───────────────────────────────────────────────────
$id     = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
$bloque = trim((string)($_POST['bloque'] ?? ($_GET['bloque'] ?? '')));

$existing = $id > 0 ? cv_captacion($id) : null;      // cv_captacion ya filtra deleted_at
if (!$existing) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o fue eliminada.']);
}
if (!empty($existing['archivado_en'])) {
    return cv_action_respond([
        'ok' => false, 'type' => 'error',
        'msg' => 'La captación está archivada. Reactívala para poder editar sus datos.',
    ]);
}
if (!cv_puede_editar($existing)) {
    return cv_action_respond([
        'ok' => false, 'type' => 'error',
        'msg' => 'Esta captación la lleva ' . (string)($existing['comercial_nombre'] ?: 'otro comercial')
               . '. Pide el traspaso para poder editarla.',
    ]);
}

$campos = $bloque !== '' ? cv_campos_bloque($bloque) : [];
if (!$campos) {
    return cv_action_respond([
        'ok' => false, 'type' => 'error',
        'msg' => 'Ese bloque no tiene campos editables.',
    ]);
}

$ahora = cv_now();
$uid   = cv_current_user_id();
$uname = cv_current_user_name();

// ── 2 · Entrada → columnas, SOLO con la whitelist del bloque ────────────────
$sistema     = cv_campos_sistema();
$sinTipo     = ['archivo', 'imagen', 'galeria', 'calculado'];   // adjuntos: pestañas propias
$noEditables = ['captura_path', 'informe_dgt_path', 'acuerdo_path'];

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
            // Acepta lo que manda el navegador (Y-m-d) y también lo tecleado a
            // mano en formato español. Si viene algo escrito que NO se entiende,
            // se devuelve el centinela '@invalida' para que el guardado avise en
            // vez de vaciar el campo en silencio (fallo reportado: teclear
            // «20/11/2026» guardaba NULL y la ficha volvía con «—»).
            if ($v === '') return null;
            $v10 = substr($v, 0, 10);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v10)) return $v10;
            if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $v, $m)) {
                [$dd, $mm, $yy] = [(int)$m[1], (int)$m[2], (int)$m[3]];
                if (checkdate($mm, $dd, $yy)) {
                    return sprintf('%04d-%02d-%02d', $yy, $mm, $dd);
                }
            }
            return '@invalida';
        case 'fechahora':
            $v = str_replace('T', ' ', $v);
            return $v !== '' ? substr($v, 0, 19) : null;
        case 'relacion':
            return (int)$v > 0 ? (int)$v : null;
        default:
            return $v;
    }
};

$data       = [];   // columnas de cv_captaciones (campos de sistema del bloque)
$custom     = [];   // campos personalizados del bloque (cv_valores)
$postCampos = is_array($_POST['campos'] ?? null) ? $_POST['campos'] : [];

foreach ($campos as $clave => $campo) {
    $tipo = (string)($campo['tipo'] ?: 'texto');
    if (in_array($tipo, $sinTipo, true)) continue;

    if ((int)($campo['es_sistema'] ?? 0) === 1) {
        // La columna JAMÁS sale del POST: solo de la definición maestra.
        if (!isset($sistema[$clave])) continue;
        $col = (string)$sistema[$clave]['clave'];
        if (!preg_match('/^[a-z0-9_]+$/', $col)) continue;
        if (in_array($col, $noEditables, true)) continue;
        if (!array_key_exists($col, $_POST)) continue;      // el bloque no lo envía: no se toca
        $data[$col] = $convertir($tipo, $_POST[$col]);
        continue;
    }

    if (!array_key_exists($clave, $postCampos)) continue;
    $custom[$clave] = $postCampos[$clave];
}

if (!$data && !$custom) {
    return cv_action_respond(['ok' => true, 'msg' => 'No había nada que guardar en este bloque.', 'cambios' => 0]);
}

// Texto visible tal cual lo teclea el comercial; la comparación va por *_norm.
if (array_key_exists('matricula', $data)) {
    $data['matricula'] = strtoupper(trim((string)$data['matricula']));
}

/** Valor efectivo de una columna tras aplicar lo que envía el bloque. */
$valor = function (string $k) use (&$data, $existing) {
    if (array_key_exists($k, $data)) return $data[$k];
    return $existing[$k] ?? null;
};
$vacio = function (string $k) use ($valor): bool {
    $v = $valor($k);
    return $v === null || trim((string)$v) === '';
};

// Valores efectivos completos (sistema + personalizados) para evaluar las
// condiciones de visibilidad de los campos condicionales.
$customActual = cv_valores_de($id);
$efectivos    = array_merge($existing, $data, $customActual, $custom);

// ── 3 · Validación ──────────────────────────────────────────────────────────
$errors = [];

foreach ($campos as $clave => $campo) {
    if ((int)($campo['obligatorio'] ?? 0) !== 1) continue;
    if (in_array((string)$campo['tipo'], $sinTipo, true)) continue;
    if (!cv_campo_visible($campo, $efectivos)) continue;     // condicional no aplicable
    $es = (int)($campo['es_sistema'] ?? 0) === 1;
    if ($es && !array_key_exists($clave, $data)) continue;   // no lo envía este bloque
    if (!$es && !array_key_exists($clave, $custom)) continue;
    $v = $es ? $valor($clave) : $custom[$clave];
    if (is_array($v)) $v = implode(',', array_map('strval', $v));
    if ($v === null || trim((string)$v) === '' || ((string)$campo['tipo'] === 'relacion' && (int)$v <= 0)) {
        $errors[$clave] = 'El campo «' . (string)$campo['etiqueta'] . '» es obligatorio.';
    }
}

// Fechas tecleadas a mano que no se entienden: NUNCA se guardan como vacías.
// El navegador deja `value=""` en un <input type="date"> cuando lo escrito no
// forma una fecha válida, así que sin esta comprobación el campo se vaciaba y
// la ficha volvía con «—» después de decir «Bloque guardado».
foreach ($campos as $clave => $campo) {
    if ((string)($campo['tipo'] ?? '') !== 'fecha') continue;
    $es = (int)($campo['es_sistema'] ?? 0) === 1;
    $v  = $es ? ($data[$clave] ?? null) : ($custom[$clave] ?? null);
    if ($v === '@invalida') {
        $errors[$clave] = 'Escribe la fecha como dd/mm/aaaa (por ejemplo 20/11/2026) o elígela en el calendario.';
        if ($es) unset($data[$clave]); else unset($custom[$clave]);
    }
}

// Comprobaciones específicas de los campos protegidos del motor (§2), solo si
// este bloque los envía.
if (array_key_exists('prop_tel1', $data) && !isset($errors['prop_tel1']) && !$vacio('prop_tel1')
    && strlen(cv_norm_tel((string)$valor('prop_tel1'))) < 6) {
    $errors['prop_tel1'] = 'El teléfono no parece completo.';
}
if (array_key_exists('matricula', $data) && !isset($errors['matricula']) && !$vacio('matricula')
    && strlen(cv_norm_matricula((string)$valor('matricula'))) < 4) {
    $errors['matricula'] = 'La matrícula no parece completa.';
}
foreach ([
    'plataforma'       => 'La plataforma seleccionada ya no existe.',
    'estado'           => 'El estado seleccionado ya no existe.',
    'tipo_adquisicion' => 'El tipo de captación seleccionado ya no existe.',
] as $k => $msg) {
    if (array_key_exists($k, $data) && !isset($errors[$k]) && !$vacio($k) && !cv_opt($k, (string)$valor($k))) {
        $errors[$k] = $msg;
    }
}

// ── 4 · Efectos derivados (idénticos a captacion_save) ──────────────────────
$tipoAdq = (string)$valor('tipo_adquisicion');
$estado  = (string)$valor('estado');

if ($tipoAdq === 'deposito_venta') {
    // Solo se exige lo que este bloque envía: no se bloquea la edición de otro.
    if (array_key_exists('dias_comprometidos', $data) && (int)$valor('dias_comprometidos') <= 0) {
        $errors['dias_comprometidos'] = 'Indica los días comprometidos.';
    }
    if (array_key_exists('compromiso_inicio', $data) && $vacio('compromiso_inicio')) {
        $errors['compromiso_inicio'] = 'Indica la fecha de inicio del compromiso.';
    }
    if (array_key_exists('importe_garantizado', $data)
        && ($valor('importe_garantizado') === null || (float)$valor('importe_garantizado') <= 0)) {
        $errors['importe_garantizado'] = 'Indica el importe garantizado.';
    }
    // Fin del compromiso = inicio + días comprometidos.
    if (array_key_exists('dias_comprometidos', $data) || array_key_exists('compromiso_inicio', $data)) {
        $dias = (int)$valor('dias_comprometidos');
        if ($dias > 0 && !$vacio('compromiso_inicio')) {
            try {
                $ini = new DateTimeImmutable((string)$valor('compromiso_inicio'));
                $data['compromiso_fin'] = $ini->modify('+' . $dias . ' days')->format('Y-m-d');
            } catch (Throwable $e) { $errors['compromiso_inicio'] = 'La fecha de inicio no es válida.'; }
        }
    }
}
// Si el tipo deja de ser depósito de venta NO se borra nada del compromiso:
// los datos siguen guardados y solo dejan de mostrarse en la ficha.

if ($estado === 'rechazada' && $vacio('motivo_rechazo')) {
    // El motivo vive en el mismo bloque que el estado (seguimiento): si este
    // bloque cambia el estado, tiene que traerlo.
    $errors[array_key_exists('motivo_rechazo', $data) ? 'motivo_rechazo' : 'estado']
        = 'Indica por qué se ha rechazado la captación.';
}

if ($errors) {
    return cv_action_respond([
        'ok' => false, 'type' => 'error',
        'msg' => 'Revisa los campos marcados en rojo.',
        'errors' => $errors, 'old' => $_POST,
    ]);
}

// ── 5 · Duplicados (§3.2), solo si el bloque toca la identidad ──────────────
$identidad = ['matricula', 'vin', 'prop_tel1', 'prop_tel2', 'prop_nombre', 'prop_email'];
$tocaIdentidad = false;
foreach ($identidad as $k) { if (array_key_exists($k, $data)) { $tocaIdentidad = true; break; } }

if ($tocaIdentidad) {
    $huella = function (array $d): string {
        return sha1(implode('|', [
            cv_norm_tel((string)($d['prop_tel1'] ?? '')),
            cv_norm_tel((string)($d['prop_tel2'] ?? '')),
            cv_norm_matricula((string)($d['matricula'] ?? '')),
            cv_norm_vin((string)($d['vin'] ?? '')),
            cv_norm_email((string)($d['prop_email'] ?? '')),
            cv_norm_nombre((string)($d['prop_nombre'] ?? '')),
        ]));
    };
    $nuevos = [];
    $viejos = [];
    foreach ($identidad as $k) { $nuevos[$k] = (string)$valor($k); $viejos[$k] = (string)($existing[$k] ?? ''); }

    // Si la identidad no cambia, la coincidencia (si la hubiera) ya se resolvió
    // en su día: volver a exigirla dejaría la ficha imposible de corregir.
    if ($huella($nuevos) !== $huella($viejos)) {
        $dupDatos = [
            'tel1'      => $nuevos['prop_tel1'],
            'tel2'      => $nuevos['prop_tel2'],
            'matricula' => $nuevos['matricula'],
            'vin'       => $nuevos['vin'],
            'nombre'    => $nuevos['prop_nombre'],
            'email'     => $nuevos['prop_email'],
            'poblacion' => (string)$valor('poblacion'),
            'url'       => (string)$valor('anuncio_url'),
        ];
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

        $bloqueos = [];
        $avisos   = [];
        foreach (cv_dup_buscar($dupDatos, $id) as $cand) {
            if ($cand['nivel'] === 'bloqueo') $bloqueos[] = $cand;
            elseif ($cand['nivel'] === 'aviso') $avisos[] = $cand;
        }

        if ($bloqueos) {
            $errs   = [];
            $lineas = [];
            foreach ($bloqueos as $b) {
                $cc  = $b['captacion'];
                $com = (string)($cc['comercial_nombre'] ?: ((int)($cc['comercial_id'] ?? 0) > 0 ? cv_user_name((int)$cc['comercial_id']) : 'otro comercial'));
                cv_dup_registrar((int)$cc['id'], (string)$b['campo'], $valorDe((string)$b['campo']),
                                 (int)$b['pct'], 'bloqueado', $id, $com);
                $errs[(string)$b['campo']] = 'Coincide con la captación ' . cv_captacion_label($cc)
                    . ' (' . (int)$b['pct'] . '% · ' . (string)$b['motivo'] . ').';
                $lineas[] = '⚠️ Esta captación ya la está trabajando ' . $com . ' desde '
                          . cv_date_es((string)($cc['asignado_en'] ?: $cc['created_at'])) . '.';
            }
            return cv_action_respond([
                'ok' => false, 'type' => 'error',
                'msg' => implode(' ', array_unique($lineas))
                       . ' No se puede crear un duplicado: abre la ficha existente o solicita el traspaso.',
                'errors' => $errs, 'old' => $_POST, 'bloqueo' => true,
            ]);
        }

        // Los avisos no bloquean la edición en línea (no hay dónde marcar «no es
        // la misma persona» sin salir de la ficha), pero quedan registrados para
        // el ranking y el panel de duplicados del administrador.
        foreach ($avisos as $a) {
            $cc = $a['captacion'];
            cv_dup_registrar((int)$cc['id'], (string)$a['campo'], $valorDe((string)$a['campo']),
                             (int)$a['pct'], 'aviso', $id, (string)($cc['comercial_nombre'] ?? ''));
        }
    }

    // Normalización SIEMPRE que se toque la identidad (de ahí viven los índices
    // y el propio motor de duplicados).
    $norm = cv_normalizar_fila([
        'matricula'   => $valor('matricula'),
        'vin'         => $valor('vin'),
        'prop_tel1'   => $valor('prop_tel1'),
        'prop_tel2'   => $valor('prop_tel2'),
        'prop_nombre' => $valor('prop_nombre'),
        'prop_email'  => $valor('prop_email'),
    ]);
    foreach (['matricula_norm', 'matricula_fuzzy', 'vin_norm', 'prop_tel1_norm', 'prop_tel2_norm',
              'prop_nombre_norm', 'prop_email_norm'] as $k) {
        $data[$k] = $norm[$k];
    }
}

// El comercial y su fecha de asignación son propiedad del registro: solo el
// administrador los mueve, y con captacion_asignar (que exige motivo).
if (array_key_exists('comercial_id', $data)) {
    $comercialId = (int)$data['comercial_id'];
    if (!cv_es_admin()) {
        $data['comercial_id']     = (int)($existing['comercial_id'] ?: $comercialId);
        $data['comercial_nombre'] = (string)($existing['comercial_nombre'] ?: cv_user_name((int)$data['comercial_id']));
    } else {
        $data['comercial_nombre'] = $comercialId === $uid ? $uname : cv_user_name($comercialId);
        if ((int)$existing['comercial_id'] !== $comercialId) $data['asignado_en'] = $ahora;
    }
}

// ── 6 · Escritura, auditoría y campos personalizados ────────────────────────
$cambios = 0;
if ($data) {
    $data['updated_at'] = $ahora;
    $data['updated_by'] = $uname;

    $sets = [];
    foreach (array_keys($data) as $col) $sets[] = $col . ' = ?';   // columnas ya validadas
    $pdo->prepare('UPDATE cv_captaciones SET ' . implode(', ', $sets) . ' WHERE id = ? AND deleted_at IS NULL')
        ->execute(array_merge(array_values($data), [$id]));

    $labels = [];
    $tipos  = [];   // para comparar por valor y no por texto (12500.00 == 12500)
    foreach (cv_campos(true) as $clave => $campo) {
        if ((int)$campo['es_sistema'] !== 1) continue;
        if (!array_key_exists($clave, $data)) continue;
        $labels[$clave] = (string)$campo['etiqueta'];
        $tipos[$clave]  = (string)$campo['tipo'];
    }
    $cambios += cv_audit_diff($id, $existing, $data, $labels, $tipos);
}

if ($custom) {
    $cambios += cv_valores_guardar($id, ['campos' => $custom]);
}

cv_touch($id, 'Edición en línea de la ficha');

return cv_action_respond([
    'ok'      => true,
    'msg'     => 'Bloque guardado.',
    'cambios' => $cambios,
]);
