<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_panel.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
$accion = trim($_POST['accion'] ?? '');
$ids    = array_map('intval', (array)($_POST['ids'] ?? []));
$ids    = array_filter($ids, fn($i) => $i > 0);

if (empty($ids)) return ['ok' => false, 'error' => 'No se seleccionaron proveedores.'];

if ($accion === 'cambiar_estado') {
    $estado = trim($_POST['estado'] ?? '');
    $estadosValidos = [];
    try { $estadosValidos = $pdo->query('SELECT slug FROM prov_estados')->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) {}
    if (!$estadosValidos) $estadosValidos = ['activo','inactivo','en_evaluacion'];
    if (!in_array($estado, $estadosValidos, true)) return ['ok' => false, 'error' => 'Estado no válido.'];
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("UPDATE prov_proveedores SET estado = ? WHERE id IN ({$in})");
        $st->execute(array_merge([$estado], $ids));
        return ['ok' => true, 'message' => count($ids) . ' proveedor(es) actualizados.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Error al actualizar.'];
    }
}

if ($accion === 'exportar') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="proveedores_' . date('Ymd') . '.csv"');
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT id, nombre, nif_cif, telefono, email, pais, ciudad, forma_pago, calificacion, estado, fecha_alta FROM prov_proveedores WHERE id IN ({$in}) ORDER BY nombre");
        $st->execute($ids);
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID','Nombre','NIF/CIF','Teléfono','Email','País','Ciudad','Forma Pago','Calificación','Estado','Fecha Alta']);
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, array_values($row));
        }
        fclose($out);
    } catch (Throwable $e) {}
    exit;
}

if ($accion === 'eliminar') {
    try {
        // Misma regla que delete.php: no borrar proveedores con pedidos activos
        $in = implode(',', array_fill(0, count($ids), '?'));
        $bloqueados = [];
        try {
            $st = $pdo->prepare("SELECT DISTINCT proveedor_id FROM prov_pedidos WHERE proveedor_id IN ({$in}) AND estado != 'borrador'");
            $st->execute($ids);
            $bloqueados = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {}
        $borrables = array_values(array_diff($ids, $bloqueados));
        if (empty($borrables)) {
            return ['ok' => false, 'error' => 'No se eliminó ninguno: todos los seleccionados tienen pedidos activos.'];
        }
        $in2 = implode(',', array_fill(0, count($borrables), '?'));
        $st = $pdo->prepare("DELETE FROM prov_proveedores WHERE id IN ({$in2})");
        $st->execute($borrables);
        $msg = count($borrables) . ' proveedor(es) eliminado(s).';
        if ($bloqueados) $msg .= ' ' . count($bloqueados) . ' omitido(s) por tener pedidos activos.';
        return ['ok' => true, 'message' => $msg];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Error al eliminar.'];
    }
}

if ($accion === 'asignar_etiqueta') {
    $etiquetaId = (int)($_POST['etiqueta_id'] ?? 0);
    if ($etiquetaId <= 0) return ['ok' => false, 'error' => 'Etiqueta no válida.'];
    try {
        $st = $pdo->prepare('SELECT id FROM prov_etiquetas WHERE id = ?');
        $st->execute([$etiquetaId]);
        if (!$st->fetchColumn()) return ['ok' => false, 'error' => 'Etiqueta no encontrada.'];

        $values = implode(',', array_fill(0, count($ids), '(?,?)'));
        $params = [];
        foreach ($ids as $id) {
            $params[] = $id;
            $params[] = $etiquetaId;
        }

        // Usar INSERT OR IGNORE para SQLite, INSERT IGNORE para MySQL
        $__drv = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $__sql = $__drv === 'sqlite'
            ? "INSERT OR IGNORE INTO prov_proveedor_etiquetas (proveedor_id, etiqueta_id) VALUES {$values}"
            : "INSERT IGNORE INTO prov_proveedor_etiquetas (proveedor_id, etiqueta_id) VALUES {$values}";

        $pdo->prepare($__sql)->execute($params);
        return ['ok' => true, 'message' => 'Etiqueta asignada a ' . count($ids) . ' proveedor(es).'];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Error al asignar etiqueta.'];
    }
}

return ['ok' => false, 'error' => 'Acción no reconocida.'];
