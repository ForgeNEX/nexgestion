<?php
/**
 * GOOGLE BUSINESS · Acción listing_save — alta y edición de ficha (OLA 1B).
 * Valida (nombre obligatorio y único dentro de la cuenta, cuenta existente,
 * teléfono/web/descripción/estado), inserta o actualiza, registra historial
 * (alta 'sistema' / gb_historial_diff con labels legibles), recalcula
 * gb_completitud_refresh y, si la cuenta es de método manual
 * (gb_listing_es_manual), crea gb_tarea_crear con el checklist de cambios
 * pendientes de aplicar en Google (regla dura §11).
 * Éxito: HX-Redirect a la ficha (&saved=1); con ajax=1 responde JSON.
 * Errores: return ['errors'=>…, 'old'=>$_POST] (la vista pinta inline + old).
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_listings.crear', 'gb_listings.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id       = (int)($_POST['id'] ?? ($_GET['id'] ?? 0));
$existing = $id ? gb_listing($id) : null;
if ($id && !$existing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}
$isEdit = $existing !== null;

// ── Normalización de entrada ────────────────────────────────────────────────
$cuentaId  = (int)($_POST['cuenta_id'] ?? 0);
$clienteId = (int)($_POST['cliente_id'] ?? 0) ?: null;
$nombre    = trim((string)($_POST['nombre'] ?? ''));
$direccion = trim((string)($_POST['direccion'] ?? ''));
$telefono  = trim((string)($_POST['telefono'] ?? ''));
$web       = trim((string)($_POST['web'] ?? ''));
$descripcion = trim((string)($_POST['descripcion'] ?? ''));
$zona      = trim((string)($_POST['zona_servicio'] ?? ''));
$estado    = (string)($_POST['estado'] ?? ($existing['estado'] ?? 'activa'));
$verificado = !empty($_POST['verificado']) ? 1 : 0;
$tono      = (string)($_POST['tono_marca'] ?? ($existing['tono_marca'] ?? 'cercano'));
$idioma    = trim((string)($_POST['idioma_respuesta'] ?? ($existing['idioma_respuesta'] ?? 'es')));
$modoIa    = (string)($_POST['modo_ia'] ?? ($existing['modo_ia'] ?? 'aprobar'));

// Categoría principal: select del catálogo o texto libre («__otra»)
$catPrincipal = trim((string)($_POST['categoria_principal'] ?? ''));
if ($catPrincipal === '__otra') {
    $catPrincipal = trim((string)($_POST['categoria_principal_otra'] ?? ''));
}
// Secundarias (JSON del editor de chips) y atributos (checkboxes)
$catsSec = json_decode((string)($_POST['categorias_secundarias'] ?? '[]'), true);
$catsSec = is_array($catsSec) ? array_values(array_unique(array_filter(array_map(
    fn($c) => trim((string)$c), $catsSec), fn($c) => $c !== ''))) : [];
$atribs  = array_values(array_intersect(
    array_map('strval', (array)($_POST['atributos'] ?? [])),
    array_keys(gb_atributos())
));

// ── Validación ──────────────────────────────────────────────────────────────
$errors = [];

if ($nombre === '') {
    $errors['nombre'] = 'El nombre del negocio es obligatorio.';
} elseif (function_exists('mb_strlen') ? mb_strlen($nombre) > 120 : strlen($nombre) > 160) {
    $errors['nombre'] = 'El nombre es demasiado largo (máx. 120 caracteres).';
}
$cuenta = $cuentaId ? gb_cuenta($cuentaId) : null;
if (!$cuenta) $errors['cuenta_id'] = 'Selecciona una cuenta/conexión válida.';
if ($clienteId !== null) {
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE id = ?');
        $st->execute([$clienteId]);
        if (!(int)$st->fetchColumn()) $errors['cliente_id'] = 'El cliente seleccionado no existe.';
    } catch (Throwable $e) { /* tabla clients no disponible */ }
}
if ($nombre !== '' && $cuenta) {
    // Nombre único dentro de la misma cuenta (fichas vivas, excluyendo el propio id)
    $st = $pdo->prepare('SELECT id FROM gb_listings WHERE deleted_at IS NULL AND cuenta_id = ? AND UPPER(nombre) = UPPER(?) AND id <> ?');
    $st->execute([$cuentaId, $nombre, $id]);
    if ($st->fetchColumn()) $errors['nombre'] = 'Ya existe una ficha con este nombre en la misma cuenta.';
}
if ($telefono !== '' && !preg_match('/^\+?[0-9][0-9\s\-\.\(\)]{7,19}$/', $telefono)) {
    $errors['telefono'] = 'Teléfono no válido (usa dígitos, espacios y opcionalmente prefijo +).';
}
if ($web !== '') {
    $webChk = preg_match('#^https?://#i', $web) ? $web : 'https://' . $web;
    if (!filter_var($webChk, FILTER_VALIDATE_URL)) {
        $errors['web'] = 'La URL del sitio web no es válida.';
    } else {
        $web = $webChk;
    }
}
$descLen = function_exists('mb_strlen') ? mb_strlen($descripcion) : strlen($descripcion);
if ($descripcion !== '' && $descLen > 750) {
    $errors['descripcion'] = 'La descripción supera los 750 caracteres de Google (' . $descLen . ').';
}
if (!isset(gb_estados_listing()[$estado]))  $errors['estado'] = 'Estado de ficha no válido.';
if (!isset(gb_tonos_marca()[$tono]))        $tono = 'cercano';
if (!in_array($modoIa, ['aprobar', 'auto'], true)) $modoIa = 'aprobar';
if (!preg_match('/^[a-z]{2}$/', $idioma))   $idioma = 'es';

if ($errors) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Revisa los campos marcados en rojo.', 'errors' => $errors, 'old' => $_POST];
}

$ahora = date('Y-m-d H:i:s');
$data = [
    'cuenta_id'              => $cuentaId,
    'cliente_id'             => $clienteId,
    'nombre'                 => $nombre,
    'direccion'              => $direccion !== '' ? $direccion : null,
    'telefono'               => $telefono !== '' ? $telefono : null,
    'categoria_principal'    => $catPrincipal !== '' ? $catPrincipal : null,
    'categorias_secundarias' => json_encode($catsSec, JSON_UNESCAPED_UNICODE),
    'web'                    => $web !== '' ? $web : null,
    'descripcion'            => $descripcion !== '' ? $descripcion : null,
    'atributos'              => json_encode($atribs, JSON_UNESCAPED_UNICODE),
    'zona_servicio'          => $zona !== '' ? $zona : null,
    'verificado'             => $verificado,
    'estado'                 => $estado,
    'tono_marca'             => $tono,
    'idioma_respuesta'       => $idioma,
    'modo_ia'                => $modoIa,
];

$labels = [
    'cuenta_id'              => 'Cuenta/conexión',
    'cliente_id'             => 'Cliente CRM',
    'nombre'                 => 'Nombre del negocio',
    'direccion'              => 'Dirección',
    'telefono'               => 'Teléfono',
    'categoria_principal'    => 'Categoría principal',
    'categorias_secundarias' => 'Categorías secundarias',
    'web'                    => 'Sitio web',
    'descripcion'            => 'Descripción',
    'atributos'              => 'Atributos',
    'zona_servicio'          => 'Zona de servicio',
    'verificado'             => 'Verificada',
    'estado'                 => 'Estado de la ficha',
    'tono_marca'             => 'Tono de marca',
    'idioma_respuesta'       => 'Idioma de respuesta',
    'modo_ia'                => 'Modo IA',
];
// Valores legibles para el historial (catálogos, JSON → listas, sí/no)
$legible = function (array $row): array {
    $r = $row;
    $r['verificado'] = (int)($row['verificado'] ?? 0) === 1 ? 'Sí' : 'No';
    $r['estado']     = gb_estados_listing()[$row['estado'] ?? '']['label'] ?? ($row['estado'] ?? null);
    $r['tono_marca'] = gb_tonos_marca()[$row['tono_marca'] ?? '']['label'] ?? ($row['tono_marca'] ?? null);
    $r['categorias_secundarias'] = implode(', ', gb_json_list($row['categorias_secundarias'] ?? '[]')) ?: '—';
    $ats = [];
    foreach (gb_json_list($row['atributos'] ?? '[]') as $a) $ats[] = gb_atributos()[$a]['label'] ?? $a;
    $r['atributos'] = implode(', ', $ats) ?: '—';
    if (array_key_exists('cuenta_id', $row)) {
        $c = $row['cuenta_id'] ? gb_cuenta((int)$row['cuenta_id'], true) : null;
        $r['cuenta_id'] = $c['nombre'] ?? null;
    }
    if (array_key_exists('cliente_id', $row)) {
        $r['cliente_id'] = $row['cliente_id'] ? gb_client_name((int)$row['cliente_id']) : null;
    }
    return $r;
};

$cambios = []; // etiquetas modificadas → checklist de la tarea manual

if (!$isEdit) {
    $data['completitud'] = 0;
    $data['created_at']  = $ahora;
    $data['updated_at']  = $ahora;
    $cols = array_keys($data);
    $sql  = 'INSERT INTO gb_listings (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($data));
    $id = (int)$pdo->lastInsertId();
    gb_historial_log($id, 'sistema', 'Alta de ficha', null, $nombre . ' · cuenta ' . (string)($cuenta['nombre'] ?? $cuentaId));
    $cambios[] = 'Crear la ficha «' . $nombre . '» en Google Business Profile con sus datos NAP';
} else {
    $oldLeg = $legible($existing);
    $newLeg = $legible($data);
    foreach ($labels as $campo => $label) {
        if ((string)($oldLeg[$campo] ?? '') !== (string)($newLeg[$campo] ?? '')) {
            $cambios[] = $label . ': «' . (string)($oldLeg[$campo] ?? '—') . '» → «' . (string)($newLeg[$campo] ?? '—') . '»';
        }
    }
    gb_historial_diff($id, $oldLeg, $newLeg, $labels);
    $data['updated_at'] = $ahora;
    $sets = [];
    foreach (array_keys($data) as $c) $sets[] = $c . ' = ?';
    $pdo->prepare('UPDATE gb_listings SET ' . implode(', ', $sets) . ' WHERE id = ?')
        ->execute(array_merge(array_values($data), [$id]));
}

// Completitud SIEMPRE tras la mutación (regla dura §12)
gb_completitud_refresh($id);

// Modo manual → tarea con checklist de cambios (regla dura §11)
$tareaCreada = false;
if ($cambios && gb_listing_es_manual($id)) {
    gb_tarea_crear($id,
        ($isEdit ? 'Aplicar cambios de datos en Google · ' : 'Crear ficha en Google · ') . $nombre,
        "Checklist de cambios pendientes de aplicar a mano en Google Business Profile:\n- " . implode("\n- ", $cambios),
        'cambio');
    $tareaCreada = true;
}

$msg = ($isEdit ? 'Cambios de la ficha guardados.' : 'Ficha creada correctamente.')
     . ($tareaCreada ? ' Cambios añadidos a tareas pendientes (cuenta manual).' : '');

$redirect = 'router.php?view=gb_listing&id=' . $id . '&saved=1';
if (!empty($_GET['ajax']) || !empty($_POST['ajax'])) {
    return gb_action_respond(['ok' => true, 'id' => $id, 'redirect' => $redirect, 'msg' => $msg]);
}
if (!headers_sent()) header('HX-Redirect: ' . $redirect);
return;
