<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_panel.crear'], ['POST']);
if (!$guard['ok']) return $guard;

// Cargar configuración de campos
$fieldConfig = [];
try {
    $st = $pdo->prepare('SELECT campo, requerido FROM prov_section_settings WHERE seccion = ?');
    $st->execute(['datos']);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $fieldConfig[$r['campo']] = (bool)$r['requerido'];
    }
} catch (Throwable $e) {}

// Campos del sistema que siempre son obligatorios
$systemRequired = ['nombre' => true, 'fecha_alta' => true, 'estado' => true];

// Extraer valores
$fieldValues = [];
$systemFields = ['nombre','nif_cif','telefono','email','persona_contacto','ciudad','provincia','direccion','web','forma_pago','plazo_entrega_dias','sector','calificacion','notas_internas','fecha_alta','estado'];
foreach ($systemFields as $f) {
    $fieldValues[$f] = trim($_POST[$f] ?? '');
}

// Validación de campos obligatorios del sistema
foreach ($systemRequired as $field => $req) {
    if ($req && $fieldValues[$field] === '') {
        $labels = ['nombre' => 'Nombre', 'fecha_alta' => 'Fecha de alta', 'estado' => 'Estado'];
        return ['ok' => false, 'error' => 'El campo "' . ($labels[$field] ?? $field) . '" es obligatorio.'];
    }
}

// Validación de campos obligatorios según configuración
foreach ($fieldConfig as $field => $isReq) {
    if ($isReq && isset($fieldValues[$field]) && $fieldValues[$field] === '') {
        $labels = ['nombre'=>'Nombre','nif_cif'=>'NIF/CIF','telefono'=>'Teléfono','email'=>'Email','persona_contacto'=>'Persona de contacto','ciudad'=>'Ciudad','provincia'=>'Provincia','direccion'=>'Dirección','web'=>'Página web','forma_pago'=>'Forma de pago','plazo_entrega_dias'=>'Plazo de entrega','sector'=>'Sector','calificacion'=>'Calificación','notas_internas'=>'Notas internas'];
        return ['ok' => false, 'error' => 'El campo "' . ($labels[$field] ?? $field) . '" es obligatorio.'];
    }
}

// Validación de email
if ($fieldValues['email'] !== '' && !filter_var($fieldValues['email'], FILTER_VALIDATE_EMAIL)) {
    return ['ok' => false, 'error' => 'Email no válido.'];
}

// Validación de estado (dinámica desde prov_estados, con fallback a los de fábrica)
$estadosValidos = [];
try {
    $estadosValidos = $pdo->query('SELECT slug FROM prov_estados')->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}
if (!$estadosValidos) $estadosValidos = ['activo','inactivo','en_evaluacion'];
if (!in_array($fieldValues['estado'], $estadosValidos, true)) {
    $fieldValues['estado'] = (string)$estadosValidos[0];
}

// Columnas realmente presentes en la tabla: tolera esquemas antiguos sin migrar
// (p. ej. instalaciones v1 sin `provincia`), en vez de reventar con "Unknown column".
$tableCols = [];
try {
    $meta = $pdo->query('SELECT * FROM prov_proveedores LIMIT 0');
    for ($i = 0; $i < $meta->columnCount(); $i++) {
        $c = $meta->getColumnMeta($i);
        if (!empty($c['name'])) $tableCols[] = (string)$c['name'];
    }
} catch (Throwable $e) {}

try {
    $data = [
        'nombre'             => mb_substr($fieldValues['nombre'], 0, 200),
        'nif_cif'            => $fieldValues['nif_cif'] !== '' ? mb_substr($fieldValues['nif_cif'], 0, 30) : null,
        'telefono'           => $fieldValues['telefono'] !== '' ? mb_substr($fieldValues['telefono'], 0, 30) : null,
        'email'              => $fieldValues['email'] !== '' ? mb_substr($fieldValues['email'], 0, 120) : null,
        'persona_contacto'   => $fieldValues['persona_contacto'] !== '' ? mb_substr($fieldValues['persona_contacto'], 0, 150) : null,
        'ciudad'             => $fieldValues['ciudad'] !== '' ? mb_substr($fieldValues['ciudad'], 0, 100) : null,
        'provincia'          => $fieldValues['provincia'] !== '' ? mb_substr($fieldValues['provincia'], 0, 100) : null,
        'direccion'          => $fieldValues['direccion'] !== '' ? mb_substr($fieldValues['direccion'], 0, 300) : null,
        'web'                => $fieldValues['web'] !== '' ? mb_substr($fieldValues['web'], 0, 200) : null,
        'forma_pago'         => $fieldValues['forma_pago'] !== '' ? mb_substr($fieldValues['forma_pago'], 0, 100) : null,
        'plazo_entrega_dias' => $fieldValues['plazo_entrega_dias'] !== '' ? (int)$fieldValues['plazo_entrega_dias'] : null,
        'sector'             => $fieldValues['sector'] !== '' ? mb_substr($fieldValues['sector'], 0, 200) : null,
        'estado'             => $fieldValues['estado'],
        'calificacion'       => $fieldValues['calificacion'] !== '' ? max(1, min(5, (int)$fieldValues['calificacion'])) : 3,
        'fecha_alta'         => $fieldValues['fecha_alta'],
        'notas_internas'     => $fieldValues['notas_internas'] !== '' ? $fieldValues['notas_internas'] : null,
        'created_by'         => ((int)($GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? 0)) ?: null),
    ];
    if ($tableCols) {
        $data = array_intersect_key($data, array_flip($tableCols));
    }
    $cols = array_keys($data);
    $sql  = 'INSERT INTO prov_proveedores (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($data));

    $provId = $pdo->lastInsertId();

    // Guardar etiquetas seleccionadas
    $etiquetasIds = (array)($_POST['etiqueta'] ?? []);
    if (!empty($etiquetasIds)) {
        try {
            $stEtq = $pdo->prepare('INSERT INTO prov_proveedor_etiquetas (proveedor_id, etiqueta_id) VALUES (?,?)');
            foreach ($etiquetasIds as $etqId) {
                $etqId = (int)$etqId;
                if ($etqId > 0) {
                    $stEtq->execute([$provId, $etqId]);
                }
            }
        } catch (Throwable $e) {}
    }

    // Guardar campos personalizados
    foreach ($_POST as $key => $val) {
        if (strpos($key, 'cf_') === 0) {
            $cfId = (int)substr($key, 3);
            if ($cfId > 0) {
                $val = trim($val);
                // Validar que el campo personalizado sea requerido
                try {
                    $stCf = $pdo->prepare('SELECT requerido FROM prov_section_cf WHERE id = ? AND seccion = ?');
                    $stCf->execute([$cfId, 'datos']);
                    $cfRow = $stCf->fetch(PDO::FETCH_ASSOC);
                    if ($cfRow && (bool)$cfRow['requerido'] && $val === '') {
                        return ['ok' => false, 'error' => 'Campo personalizado obligatorio no rellenado.'];
                    }
                } catch (Throwable $e) {}

                if ($val !== '') {
                    try {
                        $stIns = $pdo->prepare('INSERT INTO prov_section_cfv (proveedor_id, cf_id, valor) VALUES (?,?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)');
                        $stIns->execute([$provId, $cfId, $val]);
                    } catch (Throwable $e) {
                        try {
                            $stIns = $pdo->prepare('INSERT OR REPLACE INTO prov_section_cfv (proveedor_id, cf_id, valor) VALUES (?,?,?)');
                            $stIns->execute([$provId, $cfId, $val]);
                        } catch (Throwable $e2) {}
                    }
                }
            }
        }
    }

    return ['ok' => true, 'message' => 'Proveedor creado correctamente.'];
} catch (Throwable $e) {
    // Mensaje diagnóstico (truncado) para poder actuar; sin él, el fallo es mudo.
    return ['ok' => false, 'error' => 'Error al crear el proveedor: ' . mb_substr($e->getMessage(), 0, 180)];
}
