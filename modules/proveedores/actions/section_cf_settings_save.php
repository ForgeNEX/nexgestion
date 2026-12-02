<?php
/** @var PDO $pdo */
require_once __DIR__ . '/_guard.php';
$guard = proveedores_action_bootstrap(__FILE__, ['proveedores_ajustes.gestionar', 'prov_section_settings.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;

$seccion = trim($_POST['seccion'] ?? '');
$cfVisible   = (array)($_POST['cf_visible']   ?? []);
$cfRequerido = (array)($_POST['cf_requerido'] ?? []);

if (!$seccion) return ['ok' => false, 'error' => 'Sección no válida.'];

// Cargar todos los campos de esta sección
$campos = [];
try {
    $st = $pdo->prepare('SELECT id FROM prov_section_cf WHERE seccion = ?');
    $st->execute([$seccion]);
    $campos = $st->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al cargar los campos.'];
}

if (empty($campos)) {
    return ['ok' => true, 'message' => 'No hay campos que actualizar.'];
}

try {
    $stUpd = $pdo->prepare('UPDATE prov_section_cf SET visible = ?, requerido = ? WHERE id = ? AND seccion = ?');
    foreach ($campos as $cfId) {
        $cfId    = (int)$cfId;
        $visible = isset($cfVisible[$cfId]) ? 1 : 0;
        $req     = isset($cfRequerido[$cfId]) ? 1 : 0;
        $stUpd->execute([$visible, $req, $cfId, $seccion]);
    }
    return ['ok' => true, 'message' => 'Configuración de campos personalizado guardada.'];
} catch (Throwable $e) {
    return ['ok' => false, 'error' => 'Error al guardar la configuración.'];
}
