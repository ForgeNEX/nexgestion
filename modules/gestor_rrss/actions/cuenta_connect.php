<?php
// gestor_rrss/actions/cuenta_connect.php — Conecta una cuenta de la marca
// activa en una plataforma (flujo OAuth ya gestionado por NEXGESTION/SocialAPI.AI;
// en preview se simula con datos deterministas). Respeta max_cuentas por
// plataforma (Facebook hasta 5 páginas, resto 1).

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_cuentas', 'permission' => 'rrss_cuentas.gestionar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/socialapi.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa: selecciona una marca antes de conectar cuentas.']; }
    $marcaId = (int) $marca['id'];

    $plataforma = trim((string) ($_POST['plataforma'] ?? ''));
    $pl = gr_platform($plataforma);
    if (!$pl) { return ['ok' => false, 'error' => 'Plataforma no soportada.']; }

    // Límite por plataforma: contar filas NO desconectadas de la marca.
    $st = $pdo->prepare("SELECT COUNT(*) FROM gr_cuentas WHERE marca_id = ? AND plataforma = ? AND estado <> 'desconectada'");
    $st->execute([$marcaId, $plataforma]);
    $n = (int) $st->fetchColumn();
    $max = (int) ($pl['max_cuentas'] ?? 1);
    if ($n >= $max) {
        return ['ok' => false, 'error' => $max > 1
            ? 'Límite alcanzado: esta plataforma admite hasta ' . $max . ' páginas por marca.'
            : 'Ya hay una cuenta de ' . $pl['nombre'] . ' conectada para esta marca.'];
    }

    // Flujo OAuth ya gestionado (simulado en preview): obtener URL y "completar".
    $oauthUrl = gr_api_connect_url($pdo, $marca, $plataforma);

    // Datos deterministas de la cuenta resultante.
    $idx = $n; // 0-based dentro de la plataforma
    $base = preg_replace('/[^a-z0-9]+/', '', mb_strtolower((string) $marca['nombre'])) ?: 'marca' . $marcaId;
    $handle = '@' . $base . ($idx > 0 ? (string) ($idx + 1) : '');
    $nombreCuenta = (string) $marca['nombre'] . ($idx > 0 ? ' · Página ' . ($idx + 1) : '');
    $followers = (crc32($marcaId . '·' . $plataforma . '·' . $idx) % 3000) + 200;
    $apiId = 'sim_' . $plataforma . '_' . dechex(crc32('acc' . $marcaId . '·' . $plataforma . '·' . $idx));
    $now = date('Y-m-d H:i:s');
    $exp = date('Y-m-d H:i:s', strtotime('+60 days'));

    // Destino inicial (página FB / tablero Pinterest / ubicación GBP): 2-3
    // opciones disponibles y elegida la que corresponde al índice (la 1ª en el caso normal).
    $destinoJson = null;
    $tipoDest = (string) ($pl['destino'] ?? '');
    if ($tipoDest === 'pagina') {
        $ops = [(string) $marca['nombre'], $marca['nombre'] . ' · Promociones', 'Grupo ' . $marca['nombre']];
        $destinoJson = gr_json_enc(['tipo' => 'pagina', 'nombre' => $ops[min($idx, count($ops) - 1)], 'paginas_disponibles' => $ops]);
    } elseif ($tipoDest === 'tablero') {
        $ops = ['Inspiración', 'Productos y servicios', 'Novedades'];
        $destinoJson = gr_json_enc(['tipo' => 'tablero', 'nombre' => $ops[0], 'tableros_disponibles' => $ops]);
    } elseif ($tipoDest === 'ubicacion') {
        $sede = trim((string) ($marca['zona'] ?? '')) !== '' ? 'Sede ' . $marca['zona'] : 'Sede principal';
        $ops = [$sede, 'Segunda ubicación'];
        $destinoJson = gr_json_enc(['tipo' => 'ubicacion', 'nombre' => $ops[0], 'ubicaciones_disponibles' => $ops]);
    }

    $caps = gr_json_enc($pl['capacidades'] ?? []);

    // Si existe una fila desconectada de esta plataforma se REACTIVA (evita
    // duplicados en el grid); si no, se crea una nueva.
    $st = $pdo->prepare("SELECT id FROM gr_cuentas WHERE marca_id = ? AND plataforma = ? AND estado = 'desconectada' ORDER BY id DESC LIMIT 1");
    $st->execute([$marcaId, $plataforma]);
    $reuseId = (int) $st->fetchColumn();

    if ($reuseId > 0) {
        $pdo->prepare("UPDATE gr_cuentas SET estado = 'conectada', api_account_id = ?, capacidades_json = ?,
                        destino_json = COALESCE(destino_json, ?), followers = CASE WHEN followers > 0 THEN followers ELSE ? END,
                        connected_at = ?, expires_at = ? WHERE id = ?")
            ->execute([$apiId, $caps, $destinoJson, $followers, $now, $exp, $reuseId]);
        $cuentaId = $reuseId;
    } else {
        $pdo->prepare("INSERT INTO gr_cuentas (marca_id, plataforma, api_account_id, nombre_cuenta, handle,
                        estado, capacidades_json, destino_json, followers, connected_at, expires_at)
                       VALUES (?, ?, ?, ?, ?, 'conectada', ?, ?, ?, ?, ?)")
            ->execute([$marcaId, $plataforma, $apiId, $nombreCuenta, $handle, $caps, $destinoJson, $followers, $now, $exp]);
        $cuentaId = (int) $pdo->lastInsertId();
    }

    gr_evento($pdo, 'cuenta.conectada', $marcaId, 'Cuenta de ' . $pl['nombre'] . ' conectada (' . $handle . ')',
              ['plataforma' => $plataforma, 'handle' => $handle, 'oauth_url' => $oauthUrl],
              $cuentaId, 'cuenta', $cuentaId);

    return ['ok' => true, 'message' => $pl['nombre'] . ' conectado correctamente.', 'cuenta_id' => $cuentaId];
} catch (Throwable $e) {
    error_log('[gestor_rrss cuenta_connect] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo conectar la cuenta: ' . $e->getMessage()];
}
