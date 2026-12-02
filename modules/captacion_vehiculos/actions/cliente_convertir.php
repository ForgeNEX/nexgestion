<?php
/**
 * CAPTACIÓN DE VEHÍCULOS · cliente_convertir.
 *
 * Crea el contacto en Clientes con los datos del propietario ya precargados
 * (nombre, teléfonos, email, NIF, dirección), lo deja VISIBLE en el listado del
 * CRM y guarda el vínculo en los dos lados (BUILD_SPEC §3.5).
 *
 * Por qué es más complicado que un INSERT de tres columnas: el esquema de
 * `clients` cambia entre instalaciones del core. Escribir solo name/phone/email
 * hacía que, en cores con columnas de propiedad (user_id, assigned_to...),
 * estado o borrado lógico, el contacto se creara con esas columnas a NULL y
 * NO apareciera en el listado de Clientes —el usuario lo vivía como «le doy a
 * crear y no se crea»—, o que el INSERT reventara por una columna NOT NULL sin
 * valor por defecto. Por eso aquí se lee el esquema REAL (nombre, tipo, si
 * admite NULL y valor por defecto) y se rellenan propiedad, estado, borrado
 * lógico, tipo, origen, fechas y cualquier columna obligatoria que quedara
 * suelta (ver cv_clients_schema/cv_clients_fila_construir en dominio.php).
 *
 * Si ya existe un cliente con ese teléfono NO se duplica: se vincula el
 * existente y se informa.
 */
require_once __DIR__ . '/_guard.php';
// Vale con «crear» O con «editar» sobre la ficha: quien puede trabajar la
// captación puede dar de alta al propietario en Clientes. Con solo «crear»
// declarado, un grupo con permiso de edición veía el botón y recibía
// «Permisos insuficientes» (y, hasta que los avisos se hicieron visibles,
// parecía que el botón no hacía nada).
$guard = capt_action_bootstrap(__FILE__, ['capt_ficha.crear', 'capt_ficha.editar', 'capt_panel.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/dominio.php';

$pdo = $GLOBALS['pdo'];

$tipoPropietario = 'Propietario de vehículo / proveedor';
$origenTexto     = 'Captación de vehículos';

$id = (int)($_POST['id'] ?? ($_POST['captacion_id'] ?? 0));
$c  = $id ? cv_captacion($id) : null;
if (!$c) {
    return cv_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La captación no existe o fue eliminada.']);
}
if ((int)($c['cliente_id'] ?? 0) > 0) {
    return cv_action_respond(['ok' => true,
        'msg' => 'Esta captación ya está vinculada al contacto «' . cv_client_name((int)$c['cliente_id']) . '» de Clientes.',
        'cliente_id' => (int)$c['cliente_id']]);
}

$nombre = trim((string)($c['prop_nombre'] ?? ''));
if ($nombre === '') {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Rellena el nombre del propietario antes de crear el contacto en Clientes.']);
}

$schema = cv_clients_schema(true);          // siempre fresco: es la fuente de verdad
if (!$schema) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se ha podido leer la tabla de Clientes del CRM (¿existe la tabla «clients» y tiene permisos de lectura?).']);
}

$ahora = cv_now();
$uname = cv_current_user_name();
$uid   = cv_current_user_id();

// ── ¿Ya existe un cliente con ese teléfono o ese email? ─────────────────────
// Antes se vinculaba en silencio (o se creaba un segundo contacto si solo
// coincidía el email) y el usuario no se enteraba de nada. Ahora, a la primera,
// se DEVUELVE el aviso con el detalle: la ficha lo enseña en el pop-up rojo y
// solo repite la llamada con `confirmado=1` si el usuario lo confirma. Con la
// confirmación, el comportamiento es el de siempre (vincular el existente si
// coincide el teléfono; crear el contacto si solo coincidía el email).
$confirmado = in_array((string)($_POST['confirmado'] ?? ''), ['1', 'true', 'si', 'sí'], true);

$existente = null;
$motivoDup = '';
foreach ([(string)($c['prop_tel1'] ?? ''), (string)($c['prop_tel2'] ?? '')] as $tel) {
    if (trim($tel) === '') continue;
    $existente = cv_cliente_por_telefono($tel);
    if ($existente) { $motivoDup = 'teléfono ' . trim($tel); break; }
}

// Mismo email: no vincula (no es prueba de que sea la misma persona), pero sí
// avisa antes de crear un segundo contacto con el mismo correo.
$porEmail = null;
$emailProp = trim((string)($c['prop_email'] ?? ''));
if (!$existente && $emailProp !== '') {
    $colEmail = cv_clients_col(['email', 'correo', 'mail', 'e_mail', 'email1', 'correo_electronico']);
    if ($colEmail !== null) {
        try {
            $st = $pdo->prepare('SELECT * FROM clients WHERE LOWER(' . $colEmail . ') = ? LIMIT 1');
            $st->execute([function_exists('mb_strtolower') ? mb_strtolower($emailProp, 'UTF-8') : strtolower($emailProp)]);
            $porEmail = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) { $porEmail = null; }
    }
    if ($porEmail) $motivoDup = 'email ' . $emailProp;
}

$yaHay = $existente ?: $porEmail;
if (!$confirmado && $yaHay && (int)($yaHay['id'] ?? 0) > 0) {
    $dupId     = (int)$yaHay['id'];
    $dupNombre = cv_client_nombre_fila($yaHay);
    if ($dupNombre === '') $dupNombre = cv_client_name($dupId);
    $telDup = '';
    foreach (cv_clients_cols_tel() as $colTel) {
        if (trim((string)($yaHay[$colTel] ?? '')) !== '') { $telDup = (string)$yaHay[$colTel]; break; }
    }
    return cv_action_respond([
        'ok'       => false,
        'necesita' => 'confirmar_duplicado',
        // Sin `msg`: el aviso lo da el pop-up de la ficha, no un toast de error.
        'dup'      => [
            'registrado'       => true,
            'telefono'         => $telDup !== '' ? $telDup : trim((string)($c['prop_tel1'] ?? '')),
            'nivel'            => 'aviso',
            'nivel_label'      => 'Ya existe en Clientes',
            'comercial'        => $dupNombre,
            'desde'            => 'ya dado de alta',
            'estado_label'     => 'Contacto del CRM',
            'vehiculo'         => trim((string)($c['marca'] ?? '') . ' ' . (string)($c['modelo'] ?? '')),
            'matricula'        => (string)($c['matricula'] ?? ''),
            'plataforma_label' => cv_opt_label('plataforma', (string)($c['plataforma'] ?? ''), 'Sin plataforma'),
            'ultimo_contacto'  => 'coincide por ' . $motivoDup,
            'ficha_url'        => '',
            'cliente'          => ['id' => $dupId, 'nombre' => $dupNombre, 'url' => cv_cliente_url($dupId)],
        ],
        'cliente_id'   => $dupId,
        'cliente_url'  => cv_cliente_url($dupId),
        'coincide_por' => $motivoDup,
        'vinculara'    => $existente ? true : false,
    ]);
}

if ($existente && (int)($existente['id'] ?? 0) > 0) {
    $clienteId = (int)$existente['id'];
    $pdo->prepare('UPDATE cv_captaciones SET cliente_id = ?, updated_at = ?, updated_by = ? WHERE id = ?')
        ->execute([$clienteId, $ahora, $uname, $id]);
    cv_audit($id, 'campo', 'Cliente del CRM', null, cv_client_name($clienteId),
             'Ya existía un contacto con ese teléfono: se ha vinculado en vez de crear uno nuevo.');
    cv_touch($id);
    return cv_action_respond([
        'ok'         => true,
        'msg'        => 'Este contacto ya existe en Clientes: ' . cv_client_name($clienteId)
                      . '. Se ha vinculado a la captación en lugar de crear uno duplicado.',
        'cliente_id' => $clienteId,
        'cliente_url'=> cv_cliente_url($clienteId),
        'duplicado'  => true,
        'cliente'    => $existente,
        'columnas_escritas' => [],
    ]);
}

// ── Alta del contacto adaptada al esquema REAL de la tabla ──────────────────
$direccion = trim((string)($c['prop_direccion_fiscal'] ?? ''));
if ($direccion === '') $direccion = trim((string)($c['direccion'] ?? ''));

$notaVinculo = 'Alta desde Captación de vehículos · captación #' . $id
             . ((string)($c['matricula'] ?? '') !== '' ? ' (' . (string)$c['matricula'] . ')' : '')
             . ' · ' . $tipoPropietario;

$construida = cv_clients_fila_construir($schema, [
    'nombre'       => $nombre,
    'tel1'         => (string)($c['prop_tel1'] ?? ''),
    'tel2'         => (string)($c['prop_tel2'] ?? ''),
    'email'        => (string)($c['prop_email'] ?? ''),
    'nif'          => (string)($c['prop_nif'] ?? ''),
    'direccion'    => $direccion,
    'poblacion'    => (string)($c['poblacion'] ?? ''),
    'provincia'    => (string)($c['provincia'] ?? ''),
    'cp'           => (string)($c['codigo_postal'] ?? ''),
    'notas'        => $notaVinculo,
    'captacion_id' => $id,
], [
    'user_id'   => $uid,
    'user_name' => $uname,
    'ahora'     => $ahora,
    'tipo'      => $tipoPropietario,
    'origen'    => $origenTexto,
]);
$datos   = $construida['datos'];
$motivos = $construida['motivos'];

$colNombre = cv_clients_col(['name', 'nombre', 'razon_social', 'full_name', 'cliente', 'titulo']);
if ($colNombre === null || !isset($datos[$colNombre])) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La tabla de Clientes del CRM no tiene una columna de nombre reconocible: '
               . 'no se puede dar de alta el contacto. Columnas encontradas: '
               . implode(', ', array_keys($schema)) . '.']);
}
$tipoCol = null;
foreach ($motivos as $col => $motivo) { if ($motivo === 'tipo') { $tipoCol = $col; break; } }

// Columnas del INSERT que se va a ejecutar (se recalcula DESPUÉS del execute
// con las claves reales: la lista auditada no puede decir que rellenó `nif` si
// lo que se escribió fue `dni`).
$campos = array_keys($datos);
$columnasEscritas = [];
foreach ($campos as $col) {
    $columnasEscritas[] = $col . ' (' . ($motivos[$col] ?? 'dato') . ')';
}

try {
    $sql = 'INSERT INTO clients (' . implode(', ', $campos) . ') VALUES ('
         . implode(', ', array_fill(0, count($campos), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($datos));
    $clienteId = (int)$pdo->lastInsertId();
} catch (Throwable $e) {
    // Mensaje REAL del motor: el usuario necesita saber de qué columna se queja.
    error_log('[captacion cliente_convertir] ' . $e->getMessage());
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La base de datos ha rechazado el alta del contacto en Clientes: ' . $e->getMessage()
               . ' — Se intentaron escribir estas columnas: ' . implode(', ', array_keys($datos)) . '.',
        'columnas_escritas' => $columnasEscritas]);
}
if ($clienteId <= 0) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El contacto no se ha creado en Clientes: la base de datos no ha devuelto ningún identificador nuevo.',
        'columnas_escritas' => $columnasEscritas]);
}

// ── Relectura: se devuelve lo que ha quedado REALMENTE guardado ─────────────
$fila = null;
try {
    $st = $pdo->prepare('SELECT * FROM clients WHERE id = ?');
    $st->execute([$clienteId]);
    $fila = $st->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) { $fila = null; }
if (!$fila) {
    return cv_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El alta se ejecutó pero el contacto no se puede releer en Clientes (id ' . $clienteId . '). '
               . 'Revisa si hay un disparador o un filtro de empresa en la tabla clients.',
        'columnas_escritas' => $columnasEscritas]);
}

// ── Vínculo en el lado de la captación + auditoría ──────────────────────────
$pdo->prepare('UPDATE cv_captaciones SET cliente_id = ?, updated_at = ?, updated_by = ? WHERE id = ?')
    ->execute([$clienteId, $ahora, $uname, $id]);

// Resumen legible de lo que se ha copiado DE VERDAD: «dato → columna(s)»,
// leyendo las claves del INSERT ya ejecutado (no la intención previa).
$datosVisibles = ['nombre', 'nombre completo', 'primer apellido', 'segundo apellido', 'teléfono',
                  'teléfono 2', 'email', 'DNI/NIF', 'dirección', 'población', 'provincia',
                  'código postal', 'notas', 'captación'];
$porMotivo = [];
foreach ($campos as $col) {
    $motivo = (string)($motivos[$col] ?? 'dato');
    if (!in_array($motivo, $datosVisibles, true)) continue;
    $porMotivo[$motivo][] = $col;
}
$resumen = [];
foreach ($datosVisibles as $motivo) {
    if (!empty($porMotivo[$motivo])) $resumen[] = $motivo . ' → ' . implode(', ', $porMotivo[$motivo]);
}
$resumenTxt = $resumen ? ' Datos copiados: ' . implode('; ', $resumen) . '.' : '';

cv_audit($id, 'campo', 'Cliente del CRM', null, $nombre . ' (#' . $clienteId . ')',
         'Propietario dado de alta en Clientes como ' . $tipoPropietario . '.' . $resumenTxt
         . ' Columnas rellenadas: ' . implode(', ', $columnasEscritas) . '.'
         . ($tipoCol === null ? ' La tabla de Clientes no tiene campo de tipo: se ha anotado en el contacto.' : ''));
cv_touch($id);

return cv_action_respond([
    'ok'                => true,
    'msg'               => 'Contacto «' . $nombre . '» creado en Clientes y vinculado a la captación.' . $resumenTxt,
    'cliente_id'        => $clienteId,
    'cliente_url'       => cv_cliente_url($clienteId),
    'cliente_nombre'    => $nombre,
    'cliente'           => $fila,
    'columnas_escritas' => $columnasEscritas,
    'resumen'           => $resumen,
    // Diagnóstico: TODAS las columnas de la tabla de Clientes de esta
    // instalación y cuáles quedaron sin rellenar. Si la ficha del cliente sigue
    // mostrando huecos, esta lista dice exactamente qué columnas existen y con
    // qué nombre, sin tener que adivinar el esquema del core.
    'columnas_tabla'    => array_keys($schema),
    'columnas_vacias'   => array_values(array_diff(array_keys($schema), array_keys($datos))),
]);
