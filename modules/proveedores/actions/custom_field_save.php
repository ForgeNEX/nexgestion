<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$id         = (int)($_POST['field_id'] ?? 0);
$entidad    = trim($_POST['entidad'] ?? 'proveedor');
$nombre     = trim($_POST['nombre'] ?? '');
$label      = trim($_POST['label'] ?? '');
$tipo       = trim($_POST['tipo'] ?? 'text');
$opciones   = trim($_POST['opciones'] ?? '');
$visible    = isset($_POST['visible']) ? 1 : 0;
$obligatorio= isset($_POST['obligatorio']) ? 1 : 0;
$orden      = (int)($_POST['orden'] ?? 0);

if ($label === '') return ['ok' => false, 'error' => 'La etiqueta del campo es obligatoria.'];
if (!in_array($entidad, ['proveedor','producto','pedido'], true)) return ['ok' => false, 'error' => 'Entidad no válida.'];
$tiposValidos = ['text','number','date','select','checkbox','textarea','file','url','email','phone'];
if (!in_array($tipo, $tiposValidos, true)) return ['ok' => false, 'error' => 'Tipo no válido.'];
if ($tipo === 'select' && trim($opciones) === '') return ['ok' => false, 'error' => 'Los campos desplegables necesitan al menos una opción (separadas por coma).'];

if ($nombre === '') {
    $nombre = strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $label));
}
$opcionesJson = $opciones !== '' ? json_encode(array_values(array_filter(array_map('trim', explode(',', $opciones))))) : null;

try {
    if ($id > 0) {
        $pdo->prepare('UPDATE prov_custom_fields SET entidad=?,nombre=?,label=?,tipo=?,opciones_json=?,visible=?,obligatorio=?,orden=? WHERE id=?')->execute([$entidad,$nombre,$label,$tipo,$opcionesJson,$visible,$obligatorio,$orden,$id]);
        return ['ok' => true, 'message' => 'Campo actualizado.'];
    } else {
        $pdo->prepare('INSERT INTO prov_custom_fields (entidad,nombre,label,tipo,opciones_json,visible,obligatorio,orden) VALUES (?,?,?,?,?,?,?,?)')->execute([$entidad,$nombre,$label,$tipo,$opcionesJson,$visible,$obligatorio,$orden]);
        return ['ok' => true, 'message' => 'Campo creado.'];
    }
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar el campo.'];
}
