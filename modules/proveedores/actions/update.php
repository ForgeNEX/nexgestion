<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/section_cf_helper.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;
$id        = (int)($_POST['id'] ?? 0);
$nombre    = trim($_POST['nombre'] ?? '');
$nif       = trim($_POST['nif_cif'] ?? '');
$telefono  = trim($_POST['telefono'] ?? '');
$email     = trim($_POST['email'] ?? '');
$contacto  = trim($_POST['persona_contacto'] ?? '');
$ciudad    = trim($_POST['ciudad'] ?? '');
$provincia = trim($_POST['provincia'] ?? '');
$direccion = trim($_POST['direccion'] ?? '');
$web       = trim($_POST['web'] ?? '');
$formaPago = trim($_POST['forma_pago'] ?? '');
$plazo     = isset($_POST['plazo_entrega_dias']) && $_POST['plazo_entrega_dias'] !== '' ? (int)$_POST['plazo_entrega_dias'] : null;
$estado    = trim($_POST['estado'] ?? 'activo');
$cal       = max(1, min(5, (int)($_POST['calificacion'] ?? 3)));
$fechaAlta = trim($_POST['fecha_alta'] ?? '');
$notas     = trim($_POST['notas_internas'] ?? '');
$tab       = trim($_GET['tab'] ?? 'datos');

if ($id <= 0)     return ['ok' => false, 'error' => 'ID no válido.'];
if ($nombre === '') return ['ok' => false, 'error' => 'El nombre es obligatorio.'];
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Email no válido.'];

// Estados dinámicos desde prov_estados (fallback a los de fábrica)
$estadosValidos = [];
try { $estadosValidos = $pdo->query('SELECT slug FROM prov_estados')->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) {}
if (!$estadosValidos) $estadosValidos = ['activo','inactivo','en_evaluacion'];
if (!in_array($estado, $estadosValidos, true)) $estado = (string)$estadosValidos[0];

$sector = trim($_POST['sector'] ?? '');

// Columnas realmente presentes (tolera esquemas antiguos sin migrar, p.ej. sin `provincia`)
$tableCols = [];
try {
    $meta = $pdo->query('SELECT * FROM prov_proveedores LIMIT 0');
    for ($i = 0; $i < $meta->columnCount(); $i++) {
        $c = $meta->getColumnMeta($i);
        if (!empty($c['name'])) $tableCols[] = (string)$c['name'];
    }
} catch (Throwable $e) {}

try {
    // UPDATE dinámico: solo se tocan las columnas cuyos campos vienen en el POST.
    // Los campos ocultos por configuración de sección (prov_section_settings) no se
    // envían en el formulario, y no deben machacar el valor guardado (p.ej. sector
    // a NULL o calificacion a 3 en cada guardado).
    $cols   = ['nombre = ?'];
    $params = [mb_substr($nombre, 0, 200)];
    $map = [
        'nif_cif'          => $nif !== '' ? mb_substr($nif, 0, 30) : null,
        'telefono'         => $telefono !== '' ? mb_substr($telefono, 0, 30) : null,
        'email'            => $email !== '' ? mb_substr($email, 0, 120) : null,
        'persona_contacto' => $contacto !== '' ? mb_substr($contacto, 0, 150) : null,
        'ciudad'           => $ciudad !== '' ? mb_substr($ciudad, 0, 100) : null,
        'provincia'        => $provincia !== '' ? mb_substr($provincia, 0, 100) : null,
        'direccion'        => $direccion !== '' ? mb_substr($direccion, 0, 300) : null,
        'web'              => $web !== '' ? mb_substr($web, 0, 200) : null,
        'forma_pago'       => $formaPago !== '' ? mb_substr($formaPago, 0, 100) : null,
        'plazo_entrega_dias' => $plazo,
        'estado'           => $estado,
        'calificacion'     => $cal,
        'fecha_alta'       => $fechaAlta !== '' ? $fechaAlta : date('Y-m-d H:i:s'),
        'notas_internas'   => $notas !== '' ? $notas : null,
        'sector'           => $sector !== '' ? mb_substr($sector, 0, 150) : null,
    ];
    foreach ($map as $col => $val) {
        if (!array_key_exists($col, $_POST)) continue;
        if ($tableCols && !in_array($col, $tableCols, true)) continue;
        $cols[]   = $col . ' = ?';
        $params[] = $val;
    }
    $params[] = $id;
    $st = $pdo->prepare('UPDATE prov_proveedores SET ' . implode(', ', $cols) . ' WHERE id = ?');
    $st->execute($params);

    // Guardar campos personalizados de la sección datos (prov_section_cfv)
    try {
        $__cfs = prov_section_cf_list($pdo, 'datos', 'id, requerido');
        $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        foreach ($__cfs as $__cf) {
            $__key  = 'scfv_' . (int)$__cf['id'];
            $__val  = trim($_POST[$__key] ?? '');
            if ((int)$__cf['requerido'] && $__val === '') continue;
            if ($__drv === 'mysql') {
                $pdo->prepare('INSERT INTO prov_section_cfv (proveedor_id, cf_id, valor) VALUES (?,?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor), updated_at=NOW()')
                    ->execute([$id, (int)$__cf['id'], $__val !== '' ? $__val : null]);
            } else {
                $pdo->prepare('INSERT OR REPLACE INTO prov_section_cfv (proveedor_id, cf_id, valor) VALUES (?,?,?)')
                    ->execute([$id, (int)$__cf['id'], $__val !== '' ? $__val : null]);
            }
        }
    } catch (Throwable $__e) {}

    return ['ok' => true, 'message' => 'Proveedor actualizado.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al actualizar el proveedor: ' . mb_substr($e->getMessage(), 0, 180)];
}
