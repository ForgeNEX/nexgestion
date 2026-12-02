<?php
/**
 * FLOTA · Acción vehiculo_save — alta y edición de vehículo.
 * Valida (matrícula única case-insensitive sin espacios/guiones incluyendo
 * borrados, obligatorios, rangos, catálogos), inserta o actualiza, registra
 * historial (alta 'sistema' / diff de campos con labels legibles) y aplica la
 * regla de fecha_venta al entrar/salir del estado 'vendido'.
 * Éxito: HX-Location a la ficha (&saved=1) para no salir del shell del core
 * (HX-Redirect hacía navegación completa y el core desviaba al Dashboard);
 * sin htmx, Location 303; con ajax=1 responde JSON.
 * Errores: return ['errors'=>…, 'old'=>$_POST] (la vista pinta inline).
 */
require_once __DIR__ . '/_guard.php';
$guard = flota_action_bootstrap(__FILE__, ['flota_vehiculo_form.crear', 'flota_vehiculo_form.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$id       = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
$existing = $id ? fl_vehiculo($id) : null;
if ($id && !$existing) {
    return fl_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'El vehículo no existe o fue eliminado.']);
}
$isEdit = $existing !== null;

// ── Normalización de entrada ────────────────────────────────────────────────
$matricula = strtoupper(preg_replace('/[\s\-]+/u', '', (string)($_POST['matricula'] ?? '')));
$vin       = strtoupper(trim((string)($_POST['vin'] ?? '')));
$marca     = trim((string)($_POST['marca'] ?? ''));
$modelo    = trim((string)($_POST['modelo'] ?? ''));
$version   = trim((string)($_POST['version'] ?? ''));
$color     = trim((string)($_POST['color'] ?? ''));
$anioRaw   = trim((string)($_POST['anio'] ?? ''));
$kmRaw     = trim((string)($_POST['km'] ?? ''));
$puertas   = trim((string)($_POST['puertas'] ?? ''));
$potencia  = trim((string)($_POST['potencia_cv'] ?? ''));
$combustible = (string)($_POST['combustible'] ?? '');
$cambio      = (string)($_POST['cambio'] ?? '');
$estadoId    = (int)($_POST['estado_id'] ?? 0);
$zona        = trim((string)($_POST['ubicacion_zona'] ?? ''));
$posicion    = trim((string)($_POST['ubicacion_posicion'] ?? ''));
$notas       = trim((string)($_POST['notas'] ?? ''));
$fuenteNombre = trim((string)($_POST['fuente'] ?? ''));
$origenTexto  = trim((string)($_POST['origen_texto'] ?? ''));
$fechaAdq     = trim((string)($_POST['fecha_adquisicion'] ?? ''));

$precioCompra = fl_dec($_POST['precio_compra'] ?? '');
$precioVenta  = fl_dec($_POST['precio_venta'] ?? '');
$comercialId  = (int)($_POST['comercial_id'] ?? 0);
$comisionPct  = fl_dec($_POST['comision_pct'] ?? '');

// ── Validación ──────────────────────────────────────────────────────────────
$errors = [];

if ($matricula === '') {
    $errors['matricula'] = 'La matrícula es obligatoria.';
} else {
    // Única case-insensitive sin espacios ni guiones, INCLUIDOS borrados, excluyendo el propio id.
    $st = $pdo->prepare("SELECT id FROM fl_vehiculos
                          WHERE UPPER(REPLACE(REPLACE(matricula, ' ', ''), '-', '')) = ? AND id <> ?");
    $st->execute([$matricula, $id]);
    if ($st->fetchColumn()) $errors['matricula'] = 'Ya existe un vehículo con esta matrícula.';
}
if ($marca === '')  $errors['marca']  = 'La marca es obligatoria.';
if ($modelo === '') $errors['modelo'] = 'El modelo es obligatorio.';

if ($anioRaw === '' || !ctype_digit($anioRaw)) {
    $errors['anio'] = 'El año es obligatorio.';
} elseif ((int)$anioRaw < 1900 || (int)$anioRaw > 2100) {
    $errors['anio'] = 'El año debe estar entre 1900 y 2100.';
}
if ($kmRaw === '' || !is_numeric($kmRaw)) {
    $errors['km'] = 'Los kilómetros son obligatorios.';
} elseif ((float)$kmRaw < 0) {
    $errors['km'] = 'Los kilómetros no pueden ser negativos.';
}
if (!array_key_exists($combustible, fl_combustibles())) $errors['combustible'] = 'Selecciona un combustible válido.';
if (!array_key_exists($cambio, fl_cambios()))           $errors['cambio']      = 'Selecciona un tipo de cambio válido.';
if (!$estadoId || !fl_estado($estadoId))                $errors['estado_id']   = 'Selecciona un estado válido.';

if ($precioVenta === null || $precioVenta <= 0) {
    $errors['precio_venta'] = 'El precio de venta es obligatorio y debe ser mayor que 0.';
}
if (trim((string)($_POST['precio_compra'] ?? '')) !== '' && ($precioCompra === null || $precioCompra < 0)) {
    $errors['precio_compra'] = 'Importe no válido.';
}
if ($comercialId > 0) {
    $stU = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = ?');
    $stU->execute([$comercialId]);
    if (!$stU->fetchColumn()) $errors['comercial_id'] = 'Comercial no válido.';
}
if (trim((string)($_POST['comision_pct'] ?? '')) !== '' && ($comisionPct === null || $comisionPct < 0 || $comisionPct > 100)) {
    $errors['comision_pct'] = 'Porcentaje no válido (0–100).';
}
if ($puertas !== '' && (!ctype_digit($puertas) || (int)$puertas < 1 || (int)$puertas > 9)) {
    $errors['puertas'] = 'Número de puertas no válido.';
}
if ($potencia !== '' && (!ctype_digit($potencia) || (int)$potencia < 1)) {
    $errors['potencia_cv'] = 'Potencia no válida.';
}
if ($fechaAdq !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaAdq)) {
    $errors['fecha_adquisicion'] = 'Fecha no válida.';
}

// ── Campos heredados de Captación de vehículos (legal, equipamiento, estado) ─
// Se normalizan desde una única definición (fl_campos_captacion) para que el
// formulario, el guardado y el historial no puedan desincronizarse.
$captData = [];
foreach (fl_campos_captacion() as $campo => $def) {
    $enviado = array_key_exists($campo, $_POST);
    $rawVal  = trim((string)($_POST[$campo] ?? ''));
    switch ($def['tipo']) {
        case 'bool':
            // Sin el campo en el POST (formularios parciales) se conserva lo que
            // hubiera; en alta, el valor por defecto del esquema.
            if (!$enviado) {
                $captData[$campo] = $isEdit
                    ? (int)($existing[$campo] ?? ($campo === 'arranca_ok' ? 1 : 0))
                    : ($campo === 'arranca_ok' ? 1 : 0);
            } else {
                $captData[$campo] = $rawVal === '1' ? 1 : 0;
            }
            break;
        case 'int':
            if (!$enviado) { $captData[$campo] = $isEdit ? ($existing[$campo] ?? null) : null; break; }
            if ($rawVal === '') { $captData[$campo] = null; break; }
            if (!ctype_digit($rawVal) || (int)$rawVal < 0) {
                $errors[$campo] = 'Valor no válido (número entero positivo).';
                $captData[$campo] = null;
            } else {
                $captData[$campo] = (int)$rawVal;
            }
            break;
        case 'dec':
            if (!$enviado) { $captData[$campo] = $isEdit ? ($existing[$campo] ?? null) : null; break; }
            if ($rawVal === '') { $captData[$campo] = null; break; }
            $d = fl_dec($rawVal);
            if ($d === null || $d < 0) { $errors[$campo] = 'Importe no válido.'; $captData[$campo] = null; }
            else { $captData[$campo] = $d; }
            break;
        case 'fecha':
            if (!$enviado) { $captData[$campo] = $isEdit ? ($existing[$campo] ?? null) : null; break; }
            if ($rawVal === '') { $captData[$campo] = null; break; }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawVal)) { $errors[$campo] = 'Fecha no válida.'; $captData[$campo] = null; }
            else { $captData[$campo] = $rawVal; }
            break;
        case 'texto':
            if (!$enviado) { $captData[$campo] = $isEdit ? ($existing[$campo] ?? null) : null; break; }
            $captData[$campo] = $rawVal !== '' ? $rawVal : null;
            break;
        default:   // desplegable con las MISMAS claves que en captación
            if (!$enviado) { $captData[$campo] = $isEdit ? ($existing[$campo] ?? null) : null; break; }
            if ($rawVal === '') { $captData[$campo] = null; break; }
            $cat = fl_catalogo_por_tipo((string)$def['tipo']) ?? [];
            if (!array_key_exists($rawVal, $cat)) {
                $errors[$campo] = 'Selecciona una opción válida.';
                $captData[$campo] = null;
            } else {
                $captData[$campo] = $rawVal;
            }
    }
}
if ($captData['tiene_cargas'] === 0) {
    // Sin cargas no tiene sentido conservar importe ni entidad (y el preflight
    // de captación mira exactamente esta bandera).
    $captData['cargas_importe'] = null;
    $captData['cargas_entidad'] = null;
}

if ($errors) {
    return ['ok' => false, 'type' => 'error', 'msg' => 'Revisa los campos marcados en rojo.', 'errors' => $errors, 'old' => $_POST];
}

// ── Fuente de adquisición (lista viva) y cliente de origen ─────────────────
$fuenteId = null;
if ($fuenteNombre !== '') {
    $fuenteActual = null;
    if ($isEdit && !empty($existing['fuente_id'])) {
        $f = fl_fetch('fl_fuentes', (int)$existing['fuente_id']);
        $fuenteActual = $f['nombre'] ?? null;
    }
    // Solo "tocar" (contador de uso / alta) si es nueva o distinta a la actual.
    $fuenteId = ($fuenteActual !== null && strcasecmp($fuenteActual, $fuenteNombre) === 0)
        ? (int)$existing['fuente_id']
        : fl_fuente_touch($fuenteNombre);
}
// Asociación explícita elegida en el autocompletador del formulario (id de
// clients del core, p.ej. cliente que entrega su coche a cambio). Si no viene,
// fallback: coincidencia exacta del texto con el nombre de un cliente.
$origenClienteId = null;
$origenClientePost = (int)($_POST['origen_cliente_id'] ?? 0);
if ($origenClientePost > 0) {
    try {
        $st = $pdo->prepare('SELECT id, name FROM clients WHERE id = ?');
        $st->execute([$origenClientePost]);
        if ($c = $st->fetch(PDO::FETCH_ASSOC)) {
            $origenClienteId = (int)$c['id'];
            if ($origenTexto === '') $origenTexto = (string)$c['name'];
        }
    } catch (Throwable $e) { /* tabla clients no disponible */ }
}
if ($origenClienteId === null && $origenTexto !== '') {
    try {
        $st = $pdo->prepare('SELECT id FROM clients WHERE UPPER(name) = UPPER(?)');
        $st->execute([$origenTexto]);
        $cid = $st->fetchColumn();
        if ($cid) $origenClienteId = (int)$cid;
    } catch (Throwable $e) { /* tabla clients no disponible */ }
}

$hoy   = fl_today();
$ahora = fl_now();
$nuevaClave = fl_estado($estadoId)['clave'] ?? '';

$data = [
    'matricula'          => $matricula,
    'vin'                => $vin !== '' ? $vin : null,
    'marca'              => $marca,
    'modelo'             => $modelo,
    'version'            => $version !== '' ? $version : null,
    'anio'               => (int)$anioRaw,
    'km'                 => (int)round((float)$kmRaw),
    'combustible'        => $combustible,
    'cambio'             => $cambio,
    'color'              => $color !== '' ? $color : null,
    'puertas'            => $puertas !== '' ? (int)$puertas : null,
    'potencia_cv'        => $potencia !== '' ? (int)$potencia : null,
    'precio_compra'      => $precioCompra ?? 0,
    'precio_venta'       => $precioVenta,
    'notas'              => $notas !== '' ? $notas : null,
    'estado_id'          => $estadoId,
    'ubicacion_zona'     => $zona !== '' ? $zona : null,
    'ubicacion_posicion' => $posicion !== '' ? $posicion : null,
    'fuente_id'          => $fuenteId,
    'origen_cliente_id'  => $origenClienteId,
    'origen_texto'       => $origenTexto !== '' ? $origenTexto : null,
    'fecha_adquisicion'  => $fechaAdq !== '' ? $fechaAdq : null,
    'comercial_id'       => $comercialId > 0 ? $comercialId : null,
    'comision_pct'       => $comisionPct,
];
// Campos 1:1 con la captación (mismos nombres de columna en ambos módulos).
$data = array_merge($data, $captData);

if (!$isEdit) {
    // ── INSERT ──────────────────────────────────────────────────────────────
    $data['fecha_alta']  = $hoy;
    $data['fecha_venta'] = $nuevaClave === 'vendido' ? $hoy : null;
    $data['created_at']  = $ahora;
    $data['updated_at']  = $ahora;
    $data['created_by']  = fl_current_user_name();

    $cols = array_keys($data);
    $sql  = 'INSERT INTO fl_vehiculos (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($data));
    $id = (int)$pdo->lastInsertId();

    fl_historial_log($id, 'sistema', 'Alta de vehículo', null, trim($marca . ' ' . $modelo) . ' · ' . $matricula);
} else {
    // ── UPDATE + historial diff con labels legibles ─────────────────────────
    $labels = [
        'matricula'          => 'Matrícula',
        'vin'                => 'VIN',
        'marca'              => 'Marca',
        'modelo'             => 'Modelo',
        'version'            => 'Versión',
        'anio'               => 'Año',
        'km'                 => 'Kilómetros',
        'combustible'        => 'Combustible',
        'cambio'             => 'Cambio',
        'color'              => 'Color',
        'puertas'            => 'Puertas',
        'potencia_cv'        => 'Potencia (CV)',
        'precio_compra'      => 'Precio de compra',
        'precio_venta'       => 'Precio de venta',
        'estado_id'          => 'Estado',
        'ubicacion_zona'     => 'Zona de ubicación',
        'ubicacion_posicion' => 'Posición de ubicación',
        'origen_texto'       => 'Origen (cliente/proveedor)',
        'fecha_adquisicion'  => 'Fecha de adquisición',
        'comercial_id'       => 'Comercial asignado',
        'comision_pct'       => 'Comisión del comercial (%)',
        'notas'              => 'Notas internas',
        'fuente_id'          => 'Fuente de adquisición',
    ];
    // Los campos heredados de la captación se auditan igual que el resto.
    foreach (fl_campos_captacion() as $campo => $def) $labels[$campo] = $def['label'];
    // Valores legibles para el diff: combustible/cambio/fuente por su nombre.
    $legible = function (array $row) {
        $r = $row;
        foreach (fl_campos_captacion() as $campo => $def) {
            if (!array_key_exists($campo, $row)) continue;
            $v = $row[$campo];
            $r[$campo] = ($v === null || $v === '') ? null : fl_valor_captacion_legible($campo, $v);
        }
        $r['combustible'] = fl_combustibles()[$row['combustible'] ?? '']['label'] ?? ($row['combustible'] ?? null);
        $r['cambio']      = fl_cambios()[$row['cambio'] ?? '']['label'] ?? ($row['cambio'] ?? null);
        if (array_key_exists('fuente_id', $row)) {
            $f = $row['fuente_id'] ? fl_fetch('fl_fuentes', (int)$row['fuente_id']) : null;
            $r['fuente_id'] = $f['nombre'] ?? null;
        }
        if (array_key_exists('comercial_id', $row)) {
            $u = $row['comercial_id'] ? fl_fetch('users', (int)$row['comercial_id']) : null;
            $r['comercial_id'] = $u['name'] ?? null;
        }
        return $r;
    };
    fl_historial_diff($id, $legible($existing), $legible($data), $labels);

    // Regla fecha_venta al cambiar de estado.
    $oldClave   = fl_estado((int)$existing['estado_id'])['clave'] ?? '';
    $fechaVenta = $existing['fecha_venta'] ?: null;
    if ($nuevaClave === 'vendido' && empty($fechaVenta)) {
        $fechaVenta = $hoy;
    } elseif ($nuevaClave !== 'vendido' && $oldClave === 'vendido' && !empty($fechaVenta)) {
        $st = $pdo->prepare("SELECT COUNT(*) FROM fl_operaciones WHERE vehiculo_id = ? AND tipo = 'venta' AND estado = 'activa'");
        $st->execute([$id]);
        if (!(int)$st->fetchColumn()) $fechaVenta = null;
    }
    $data['fecha_venta'] = $fechaVenta;
    $data['updated_at']  = $ahora;

    $sets = [];
    foreach (array_keys($data) as $c) $sets[] = $c . ' = ?';
    $sql = 'UPDATE fl_vehiculos SET ' . implode(', ', $sets) . ' WHERE id = ?';
    $pdo->prepare($sql)->execute(array_merge(array_values($data), [$id]));
}

// ── Respuesta ────────────────────────────────────────────────────────────────
$redirect = 'router.php?view=flota_vehiculo&id=' . $id . '&saved=1';
if (!empty($_GET['ajax']) || !empty($_POST['ajax'])) {
    return fl_action_respond([
        'ok'       => true,
        'id'       => $id,
        'redirect' => $redirect,
        'msg'      => $isEdit ? 'Vehículo actualizado correctamente.' : 'Vehículo creado. Añade ahora las fotos y documentos.',
    ]);
}
if (!headers_sent()) {
    if (!empty($_SERVER['HTTP_HX_REQUEST'])) {
        // HX-Location y NO HX-Redirect: HX-Redirect provoca una navegación
        // completa del navegador a router.php?view=flota_vehiculo…, y el core,
        // ante una petición normal (sin cabecera htmx) de una vista con
        // menu:false, manda al Dashboard — de ahí que tras guardar se acabara
        // en el Dashboard. Con HX-Location htmx pide la ficha por AJAX contra
        // #main-content y el usuario aterriza donde toca.
        header('HX-Location: ' . json_encode([
            'path'   => $redirect,
            'target' => '#main-content',
            'swap'   => 'innerHTML',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    } else {
        // Envío sin htmx (JS desactivado): redirección normal del navegador.
        header('Location: ' . $redirect, true, 303);
    }
}
return;
