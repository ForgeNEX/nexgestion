<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/section_cf_helper.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_perfil.editar'], ['POST']);
if (!$guard['ok']) return $guard;

$provId   = (int)($_POST['proveedor_id'] ?? 0);
$nombre   = trim($_POST['nombre'] ?? '');
$cargo    = trim($_POST['cargo'] ?? '');
$telefono = trim($_POST['telefono'] ?? '');
$email    = trim($_POST['email'] ?? '');
$notas    = trim($_POST['notas'] ?? '');

if ($provId <= 0)  return ['ok' => false, 'error' => 'ID de proveedor no válido.'];
if ($nombre === '') return ['ok' => false, 'error' => 'El nombre del contacto es obligatorio.'];
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'Email no válido.'];

try {
    $st = $pdo->prepare('INSERT INTO prov_contactos (proveedor_id, nombre, cargo, telefono, email, notas) VALUES (?,?,?,?,?,?)');
    $st->execute([
        $provId,
        mb_substr($nombre, 0, 150),
        $cargo !== '' ? mb_substr($cargo, 0, 100) : null,
        $telefono !== '' ? mb_substr($telefono, 0, 30) : null,
        $email !== '' ? mb_substr($email, 0, 120) : null,
        $notas !== '' ? $notas : null,
    ]);
    $contactoId = (int)$pdo->lastInsertId();

    // Guardar campos personalizados de sección contactos
    if ($contactoId > 0) {
        try {
            $__cfs = prov_section_cf_list($pdo, 'contactos', 'id');
            $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            foreach ($__cfs as $__cf) {
                $__key = 'scfv_' . (int)$__cf['id'];
                $__val = trim($_POST[$__key] ?? '');
                if ($__drv === 'mysql') {
                    $pdo->prepare('INSERT INTO prov_scf_item_vals (seccion, entity_id, cf_id, valor) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)')
                        ->execute(['contactos', $contactoId, (int)$__cf['id'], $__val !== '' ? $__val : null]);
                } else {
                    $pdo->prepare('INSERT OR REPLACE INTO prov_scf_item_vals (seccion, entity_id, cf_id, valor) VALUES (?,?,?,?)')
                        ->execute(['contactos', $contactoId, (int)$__cf['id'], $__val !== '' ? $__val : null]);
                }
            }
        } catch (Throwable $__e) {}
    }

    return ['ok' => true, 'message' => 'Contacto añadido.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al añadir el contacto.'];
}
