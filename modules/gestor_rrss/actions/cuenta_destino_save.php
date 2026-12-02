<?php
// gestor_rrss/actions/cuenta_destino_save.php — Cambia el destino elegido de
// una cuenta (página de Facebook / tablero de Pinterest / ubicación de GBP).
// Mantiene las listas *_disponibles del destino_json y solo valida contra ellas.

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_cuentas', 'permission' => 'rrss_cuentas.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

    $cuentaId = (int) ($_POST['cuenta_id'] ?? 0);
    $destino = trim((string) ($_POST['destino'] ?? ''));
    if ($destino === '') { return ['ok' => false, 'error' => 'Indica el destino a seleccionar.']; }

    $st = $pdo->prepare('SELECT * FROM gr_cuentas WHERE id = ?');
    $st->execute([$cuentaId]);
    $cuenta = $st->fetch(PDO::FETCH_ASSOC);
    if (!$cuenta || (int) $cuenta['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Cuenta no encontrada en la marca activa.'];
    }

    $dj = gr_json_dec($cuenta['destino_json'] ?? '[]');
    $tipo = (string) ($dj['tipo'] ?? (gr_platform((string) $cuenta['plataforma'])['destino'] ?? ''));
    $listKey = ['pagina' => 'paginas_disponibles', 'tablero' => 'tableros_disponibles', 'ubicacion' => 'ubicaciones_disponibles'][$tipo] ?? null;
    if (!$dj || $listKey === null) {
        return ['ok' => false, 'error' => 'Esta cuenta no tiene selección de destino.'];
    }
    $disponibles = array_map('strval', (array) ($dj[$listKey] ?? []));
    if (!in_array($destino, $disponibles, true)) {
        return ['ok' => false, 'error' => 'El destino elegido no está entre los disponibles de la cuenta.'];
    }

    $dj['nombre'] = $destino; // se mantienen tipo + *_disponibles
    $pdo->prepare('UPDATE gr_cuentas SET destino_json = ? WHERE id = ?')
        ->execute([gr_json_enc($dj), $cuentaId]);

    $etiqueta = ['pagina' => 'Página', 'tablero' => 'Tablero', 'ubicacion' => 'Ubicación'][$tipo] ?? 'Destino';
    return ['ok' => true, 'message' => $etiqueta . ' seleccionada: ' . $destino, 'cuenta_id' => $cuentaId];
} catch (Throwable $e) {
    error_log('[gestor_rrss cuenta_destino_save] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar el destino: ' . $e->getMessage()];
}
