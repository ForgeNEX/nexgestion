<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · campo_save.
 *
 * Crea o edita un campo del formulario (tabla cv_campos) desde la pantalla de
 * configuración: nombre visible, tipo, bloque, obligatoriedad, valor por
 * defecto, texto de ayuda, validaciones, lista de opciones (si es desplegable),
 * relación (si es relación con otro módulo), fórmula (si es calculado) y las
 * marcas de columna de tabla / filtrable / exportable / oculto.
 *
 * Reglas duras:
 *  - Los 5 campos protegidos (matricula, prop_tel1, comercial_id, estado,
 *    tipo_adquisicion) SOLO se pueden renombrar. Al intentar ocultarlos se
 *    devuelve el mensaje literal del pedido.
 *  - Los campos de sistema conservan su clave (es la columna real de
 *    cv_captaciones) y su marca es_sistema.
 *  - Todo cambio queda en cv_config_log y en la auditoría inmutable.
 */
require_once __DIR__ . '/_guard.php';
$guard = capt_action_bootstrap(__FILE__, ['capt_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/campos.php';

if (!function_exists('cv_cfg_log')) {
    /** Registra un cambio de configuración en cv_config_log + auditoría inmutable. */
    function cv_cfg_log(string $ambito, string $objeto, string $accion, string $detalle = '', $old = null, $new = null): void {
        try {
            $st = $GLOBALS['pdo']->prepare('INSERT INTO cv_config_log
                (ambito, objeto, accion, detalle, usuario_id, usuario, created_at) VALUES (?,?,?,?,?,?,?)');
            $st->execute([$ambito, $objeto, $accion, $detalle, cv_current_user_id(), cv_current_user_name(), cv_now()]);
        } catch (Throwable $e) { error_log('[captacion config_log] ' . $e->getMessage()); }
        cv_audit(null, 'config', $ambito . ' · ' . $objeto, $old, $new, $accion . ($detalle !== '' ? ' — ' . $detalle : ''));
    }
}

if (!cv_es_admin()) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Solo un administrador puede cambiar la configuración del módulo.']);
}

$pdo = $GLOBALS['pdo'];

$id       = (int)($_POST['id'] ?? 0);
$etiqueta = trim((string)($_POST['etiqueta'] ?? ''));
$tipos    = cv_campos_tipos();

if ($etiqueta === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El nombre visible del campo no puede estar vacío.']);
}

// Validaciones: se guardan como JSON en cv_campos.validaciones.
$val = [];
foreach (['min' => 'val_min', 'max' => 'val_max', 'minlen' => 'val_minlen', 'maxlen' => 'val_maxlen', 'regex' => 'val_regex'] as $k => $post) {
    $v = trim((string)($_POST[$post] ?? ''));
    if ($v !== '') $val[$k] = $v;
}
if (isset($val['regex']) && @preg_match('/' . str_replace('/', '\/', $val['regex']) . '/', '') === false) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La expresión regular de validación no es válida. Revísala o déjala vacía.']);
}
$validaciones = $val ? json_encode($val, JSON_UNESCAPED_UNICODE) : null;

$tipo      = (string)($_POST['tipo'] ?? 'texto');
if (!isset($tipos[$tipo])) $tipo = 'texto';
$bloque    = trim((string)($_POST['bloque'] ?? ''));
$lista     = trim((string)($_POST['lista'] ?? ''));
$relacion  = trim((string)($_POST['relacion'] ?? ''));
$formula   = trim((string)($_POST['formula'] ?? ''));
$ayuda     = trim((string)($_POST['ayuda'] ?? ''));
$defecto   = trim((string)($_POST['valor_defecto'] ?? ''));
$oblig     = (int)!empty($_POST['obligatorio']);
$oculto    = (int)!empty($_POST['oculto']);
$enTabla   = (int)!empty($_POST['en_tabla']);
$filtrable = (int)!empty($_POST['filtrable']);
$exporta   = (int)!empty($_POST['exportable']);

if (in_array($tipo, ['select', 'multiselect'], true) && $lista === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Un desplegable necesita una lista de opciones. Elige una en «Lista de opciones» o créala en la pestaña Desplegables.']);
}
if ($tipo === 'relacion' && !in_array($relacion, ['clients', 'users', 'flota'], true)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Un campo de relación tiene que apuntar a Clientes, Usuarios o Inventario.']);
}

// El bloque destino tiene que existir.
if ($bloque !== '') {
    $st = $pdo->prepare('SELECT COUNT(*) FROM cv_bloques WHERE clave = ?');
    $st->execute([$bloque]);
    if (!(int)$st->fetchColumn()) {
        return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El bloque indicado ya no existe. Recarga la pantalla.']);
    }
}

// ── Edición ────────────────────────────────────────────────────────────────
if ($id > 0) {
    $row = cv_fetch('cv_campos', $id);
    if (!$row) return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ese campo ya no existe.']);

    $clave = (string)$row['clave'];

    if ((int)$row['protegido'] === 1) {
        if ($oculto === 1) {
            return cv_action_respond(['ok' => false, 'type' => 'error',
                'msg' => 'Este campo es necesario para el control de duplicados y no se puede eliminar. Puedes renombrarlo.']);
        }
        // Protegido: SOLO se acepta el cambio de nombre visible.
        $antes = (string)$row['etiqueta'];
        if ($antes === $etiqueta) {
            return cv_action_respond(['ok' => true, 'msg' => 'No había cambios que guardar.', 'id' => $id]);
        }
        $pdo->prepare('UPDATE cv_campos SET etiqueta = ? WHERE id = ?')->execute([$etiqueta, $id]);
        cv_cfg_log('campo', $clave, 'editar', 'Renombrado (campo protegido)', $antes, $etiqueta);
        return cv_action_respond(['ok' => true, 'id' => $id,
            'msg' => 'Campo renombrado. Los campos protegidos solo admiten el cambio de nombre.']);
    }

    if ((int)$row['es_sistema'] === 1 && $bloque === '') $bloque = (string)$row['bloque'];

    $pdo->prepare('UPDATE cv_campos SET bloque = ?, etiqueta = ?, tipo = ?, obligatorio = ?, valor_defecto = ?, ayuda = ?,
                       validaciones = ?, lista = ?, relacion = ?, formula = ?, oculto = ?, en_tabla = ?, filtrable = ?, exportable = ?
                   WHERE id = ?')
        ->execute([
            $bloque !== '' ? $bloque : $row['bloque'], $etiqueta, $tipo, $oblig, $defecto !== '' ? $defecto : null,
            $ayuda !== '' ? $ayuda : null, $validaciones, $lista !== '' ? $lista : null,
            $relacion !== '' ? $relacion : null, $formula !== '' ? $formula : null,
            $oculto, $enTabla, $filtrable, $exporta, $id,
        ]);

    $cambios = [];
    foreach ([
        'etiqueta' => $etiqueta, 'tipo' => $tipo, 'bloque' => ($bloque !== '' ? $bloque : (string)$row['bloque']),
        'obligatorio' => $oblig, 'oculto' => $oculto, 'en_tabla' => $enTabla, 'filtrable' => $filtrable, 'exportable' => $exporta,
    ] as $col => $nuevo) {
        if ((string)($row[$col] ?? '') !== (string)$nuevo) $cambios[] = $col;
    }
    cv_cfg_log('campo', $clave, $oculto === 1 && (int)$row['oculto'] === 0 ? 'ocultar' : 'editar',
        $cambios ? 'Cambios: ' . implode(', ', $cambios) : 'Sin cambios efectivos',
        (string)$row['etiqueta'], $etiqueta);
    cv_campos_reset();

    return cv_action_respond(['ok' => true, 'id' => $id, 'clave' => $clave,
        'msg' => 'Campo «' . $etiqueta . '» guardado.']);
}

// ── Alta de campo personalizado ────────────────────────────────────────────
$clave = strtolower(trim((string)($_POST['clave'] ?? '')));
if ($clave === '') {
    // Clave automática a partir del nombre visible.
    $clave = preg_replace('/[^a-z0-9]+/', '_', cv_sin_acentos($etiqueta));
    $clave = trim((string)$clave, '_');
    if ($clave !== '' && !preg_match('/^[a-z]/', $clave)) $clave = 'c_' . $clave;
    $clave = substr($clave, 0, 40);
}
if (!preg_match('/^[a-z][a-z0-9_]{1,39}$/', $clave)) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La clave interna del campo solo admite letras minúsculas, números y guiones bajos, y tiene que empezar por letra.']);
}
if (isset(cv_campos_sistema()[$clave])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Esa clave ya la usa un campo de sistema de la ficha. Elige otra.']);
}
$st = $pdo->prepare('SELECT COUNT(*) FROM cv_campos WHERE clave = ?');
$st->execute([$clave]);
if ((int)$st->fetchColumn()) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Ya existe un campo con la clave «' . $clave . '».']);
}
if ($bloque === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'Elige el bloque en el que va a vivir el campo nuevo.']);
}

$st = $pdo->prepare('SELECT MAX(orden) FROM cv_campos WHERE bloque = ?');
$st->execute([$bloque]);
$orden = ((int)($st->fetchColumn() ?: 0)) + 10;

$pdo->prepare('INSERT INTO cv_campos
        (bloque, clave, etiqueta, tipo, obligatorio, valor_defecto, ayuda, validaciones, lista, relacion,
         formula, orden, oculto, en_tabla, filtrable, exportable, es_sistema, protegido, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,0,?)')
    ->execute([
        $bloque, $clave, $etiqueta, $tipo, $oblig, $defecto !== '' ? $defecto : null, $ayuda !== '' ? $ayuda : null,
        $validaciones, $lista !== '' ? $lista : null, $relacion !== '' ? $relacion : null,
        $formula !== '' ? $formula : null, $orden, $oculto, $enTabla, $filtrable, $exporta, cv_now(),
    ]);
$nuevoId = (int)$pdo->lastInsertId();

cv_cfg_log('campo', $clave, 'crear', 'Tipo ' . ($tipos[$tipo] ?? $tipo) . ' en el bloque ' . $bloque, null, $etiqueta);
cv_campos_reset();

return cv_action_respond(['ok' => true, 'id' => $nuevoId, 'clave' => $clave,
    'msg' => 'Campo «' . $etiqueta . '» creado en el bloque ' . $bloque . '.']);
