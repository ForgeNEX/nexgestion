<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_panel.crear'], ['POST']);
if (!$guard['ok']) return $guard;

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) return ['ok' => false, 'error' => 'ID no válido.'];

try {
    $st = $pdo->prepare('SELECT * FROM prov_proveedores WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'error' => 'Proveedor no encontrado.'];

    // Se clona a partir de las columnas reales de la fila (tolera esquemas antiguos
    // sin migrar): id/timestamps fuera, identificadores únicos (NIF, email) en blanco.
    $data = $row;
    unset($data['id'], $data['created_at'], $data['updated_at']);
    $data['nombre']     = 'Copia de ' . $row['nombre'];
    $data['nif_cif']    = null;
    $data['email']      = null;
    $data['estado']     = 'inactivo';
    $data['fecha_alta'] = date('Y-m-d');
    $data['created_by'] = (int)($GLOBALS['current_user_id'] ?? ($_SESSION['user_id'] ?? 0)) ?: null;

    $cols = array_keys($data);
    $sql  = 'INSERT INTO prov_proveedores (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    $pdo->prepare($sql)->execute(array_values($data));
    $newId = (int)$pdo->lastInsertId();

    // Clonar contactos
    $st = $pdo->prepare('SELECT nombre, cargo, telefono, email, notas FROM prov_contactos WHERE proveedor_id = ?');
    $st->execute([$id]);
    $contactos = $st->fetchAll(PDO::FETCH_ASSOC);
    $ins = $pdo->prepare('INSERT INTO prov_contactos (proveedor_id, nombre, cargo, telefono, email, notas) VALUES (?,?,?,?,?,?)');
    foreach ($contactos as $c) {
        $ins->execute([$newId, $c['nombre'], $c['cargo'], $c['telefono'], $c['email'], $c['notas']]);
    }

    // Clonar etiquetas
    try {
        $st = $pdo->prepare('SELECT etiqueta_id FROM prov_proveedor_etiquetas WHERE proveedor_id = ?');
        $st->execute([$id]);
        $insEtq = $pdo->prepare('INSERT INTO prov_proveedor_etiquetas (proveedor_id, etiqueta_id) VALUES (?,?)');
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $etqId) {
            $insEtq->execute([$newId, (int)$etqId]);
        }
    } catch (Throwable $e) {}

    // Clonar valores de campos personalizados (secciones de la ficha)
    try {
        $st = $pdo->prepare('SELECT cf_id, valor FROM prov_section_cfv WHERE proveedor_id = ?');
        $st->execute([$id]);
        $insCfv = $pdo->prepare('INSERT INTO prov_section_cfv (proveedor_id, cf_id, valor) VALUES (?,?,?)');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $cfv) {
            $insCfv->execute([$newId, (int)$cfv['cf_id'], $cfv['valor']]);
        }
    } catch (Throwable $e) {}

    // Clonar valores de campos personalizados legacy (prov_custom_field_values)
    try {
        $st = $pdo->prepare("SELECT v.field_id, v.valor FROM prov_custom_field_values v JOIN prov_custom_fields f ON f.id = v.field_id WHERE v.entidad_id = ? AND f.entidad = 'proveedor'");
        $st->execute([$id]);
        $insLcf = $pdo->prepare('INSERT INTO prov_custom_field_values (field_id, entidad_id, valor) VALUES (?,?,?)');
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $lcf) {
            $insLcf->execute([(int)$lcf['field_id'], $newId, $lcf['valor']]);
        }
    } catch (Throwable $e) {}

    return ['ok' => true, 'message' => 'Proveedor clonado. ID nuevo: ' . $newId];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al clonar el proveedor: ' . mb_substr($e->getMessage(), 0, 180)];
}
