<?php
// action regla_save — alta/edición de regla interna de la marca activa.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_automatizacion', 'permission' => 'rrss_automatizacion.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

$GR_DISPARADORES = ['comentario_negativo', 'resena_negativa', 'dm_intencion_compra', 'post_fallido', 'tendencia_viral'];
$GR_ACCIONES = ['crear_ticket', 'crear_lead', 'notificar', 'generar_borrador', 'reintentar'];

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $mid = (int) $marca['id'];

    $id = (int) ($_POST['id'] ?? 0);
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $disparador = (string) ($_POST['disparador'] ?? '');
    $accion = (string) ($_POST['accion'] ?? '');
    $kwRaw = trim((string) ($_POST['keywords'] ?? ''));

    if ($nombre === '') { return ['ok' => false, 'error' => 'El nombre de la regla es obligatorio.']; }
    if (!in_array($disparador, $GR_DISPARADORES, true)) { return ['ok' => false, 'error' => 'Disparador no válido.']; }
    if (!in_array($accion, $GR_ACCIONES, true)) { return ['ok' => false, 'error' => 'Acción no válida.']; }

    $cond = [];
    if ($kwRaw !== '') {
        $cond['keywords'] = array_values(array_filter(array_map('trim', explode(',', $kwRaw)), static fn($k) => $k !== ''));
    }
    if (in_array($disparador, ['comentario_negativo', 'resena_negativa'], true)) {
        $cond['rating_max'] = (int) ($_POST['rating_max'] ?? 2);
    }

    if ($id > 0) {
        $chk = $pdo->prepare('SELECT marca_id FROM gr_reglas WHERE id = ?');
        $chk->execute([$id]);
        $owner = $chk->fetchColumn();
        if ($owner === false) { return ['ok' => false, 'error' => 'La regla no existe.']; }
        if ((int) $owner !== $mid) { return ['ok' => false, 'error' => 'Esa regla pertenece a otra marca.']; }
        $pdo->prepare('UPDATE gr_reglas SET nombre = ?, disparador = ?, condiciones_json = ?, accion = ? WHERE id = ?')
            ->execute([$nombre, $disparador, gr_json_enc($cond), $accion, $id]);
        return ['ok' => true, 'id' => $id, 'message' => 'Regla actualizada.'];
    }

    $pdo->prepare('INSERT INTO gr_reglas (marca_id, nombre, disparador, condiciones_json, accion, params_json, activa)
                   VALUES (?,?,?,?,?,?,1)')
        ->execute([$mid, $nombre, $disparador, gr_json_enc($cond), $accion, gr_json_enc([])]);

    return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'message' => 'Regla creada y activada.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss regla_save] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la regla.'];
}
