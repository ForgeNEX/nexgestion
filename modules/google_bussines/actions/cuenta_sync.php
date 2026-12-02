<?php
/**
 * GOOGLE BUSINESS · cuenta_sync — sincronización simulada de una conexión.
 * Preview sin API real: simula el "pull" de Google de forma determinista y
 * creíble (semilla crc32(listing+fecha)): toca ultimo_sync, registra en
 * gb_sync_log, refresca la completitud de sus fichas y genera 0-2 reseñas y
 * la métrica del día por ficha si aún no existen. Punto de enchufe: las
 * funciones gb_sync_* de este fichero se sustituyen por llamadas reales a la
 * API de Google Business Profile en producción.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_cuentas.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];
$id  = (int)($_POST['id'] ?? 0);

$cuenta = gb_cuenta($id);
if (!$cuenta) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La conexión no existe o fue eliminada.']);
}
if ($cuenta['metodo'] === 'manual') {
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'Las conexiones manuales no sincronizan con Google: usa la lista de Tareas pendientes.']);
}

$now = date('Y-m-d H:i:s');
$hoy = date('Y-m-d');

// Token caducado → la sincronización falla y queda registrada como error.
$dias = gb_days_until($cuenta['token_expira'] ?? null);
if ($dias !== null && $dias < 0) {
    $pdo->prepare('INSERT INTO gb_sync_log (cuenta_id, fecha, tipo, resultado, detalle) VALUES (?,?,?,?,?)')
        ->execute([$id, $now, 'sync', 'error', 'Token caducado: es necesario reconectar la cuenta.']);
    $pdo->prepare("UPDATE gb_cuentas SET estado = 'expirada', updated_at = ? WHERE id = ?")->execute([$now, $id]);
    return gb_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'El token de «' . $cuenta['nombre'] . '» está caducado. Reconecta la cuenta para poder sincronizar.']);
}

if (!function_exists('gb_sync_pull_listing')) {
    /**
     * SIMULACIÓN del pull de una ficha (reemplazar por la API real en prod).
     * Determinista por (ficha, día). Devuelve [nReviews, nMetricas] creados.
     */
    function gb_sync_pull_listing(PDO $pdo, array $listing, string $hoy, string $now): array {
        $lid = (int)$listing['id'];
        mt_srand(crc32($lid . '|' . $hoy));
        $nuevasReviews = 0;
        $nuevasMetricas = 0;

        // Métrica del día si falta (valores plausibles según "tamaño" de la ficha).
        $st = $pdo->prepare('SELECT COUNT(*) FROM gb_metricas WHERE listing_id = ? AND fecha = ?');
        $st->execute([$lid, $hoy]);
        if ((int)$st->fetchColumn() === 0) {
            $base = 40 + (crc32($listing['nombre'] ?? '') % 80);
            $vistas   = $base + mt_rand(0, 60);
            $clicks   = (int)round($vistas * (0.06 + mt_rand(0, 6) / 100));
            $llamadas = (int)round($vistas * (0.02 + mt_rand(0, 3) / 100));
            $rutas    = (int)round($vistas * (0.03 + mt_rand(0, 4) / 100));
            $pdo->prepare('INSERT INTO gb_metricas (listing_id, fecha, vistas, clicks_web, llamadas, rutas) VALUES (?,?,?,?,?,?)')
                ->execute([$lid, $hoy, $vistas, $clicks, $llamadas, $rutas]);
            $nuevasMetricas = 1;
        }

        // 0-2 reseñas "recibidas" hoy si aún no llegó ninguna con fecha de hoy.
        $st = $pdo->prepare('SELECT COUNT(*) FROM gb_reviews WHERE listing_id = ? AND fecha = ?');
        $st->execute([$lid, $hoy]);
        if ((int)$st->fetchColumn() === 0) {
            $cuantas = mt_rand(0, 2);
            $autores = ['Lucía Romero', 'Javier Ortega', 'Marta Vidal', 'Antonio Nieto', 'Carmen Salas',
                        'Raúl Domínguez', 'Elena Pardo', 'Sergio Cano', 'Isabel Molina', 'David Herrera'];
            $textosPos = ['Muy buena atención, repetiré seguro.', 'Trato excelente y todo muy profesional.',
                          'Encantados con el servicio, lo recomiendo.', 'Rápidos, amables y buen precio.'];
            $textosNeg = ['La espera fue más larga de lo prometido.', 'Esperaba algo más por el precio.'];
            for ($i = 0; $i < $cuantas; $i++) {
                $rating = mt_rand(1, 10) <= 8 ? mt_rand(4, 5) : mt_rand(2, 3);
                $texto  = $rating >= 4 ? $textosPos[mt_rand(0, count($textosPos) - 1)]
                                       : $textosNeg[mt_rand(0, count($textosNeg) - 1)];
                $pdo->prepare('INSERT INTO gb_reviews (listing_id, autor, rating, texto, fecha, respondida, created_at)
                               VALUES (?,?,?,?,?,0,?)')
                    ->execute([$lid, $autores[mt_rand(0, count($autores) - 1)], $rating, $texto, $hoy, $now]);
                $nuevasReviews++;
            }
        }
        return [$nuevasReviews, $nuevasMetricas];
    }
}

$st = $pdo->prepare('SELECT * FROM gb_listings WHERE cuenta_id = ? AND deleted_at IS NULL');
$st->execute([$id]);
$fichas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$totReviews = 0;
foreach ($fichas as $f) {
    [$nR] = gb_sync_pull_listing($pdo, $f, $hoy, $now);
    $totReviews += $nR;
    gb_completitud_refresh((int)$f['id']);
    gb_historial_log((int)$f['id'], 'conexion', 'Sincronización', null,
        'Pull simulado desde Google (' . ($nR ? $nR . ' reseña' . ($nR === 1 ? '' : 's') . ' nueva' . ($nR === 1 ? '' : 's') : 'sin novedades') . ')');
}

$detalle = 'Sincronización simulada: ' . count($fichas) . ' ficha' . (count($fichas) === 1 ? '' : 's')
         . ' actualizada' . (count($fichas) === 1 ? '' : 's')
         . ($totReviews ? ', ' . $totReviews . ' reseña' . ($totReviews === 1 ? '' : 's') . ' nueva' . ($totReviews === 1 ? '' : 's') : '')
         . ', métricas del día al día.';
$pdo->prepare('INSERT INTO gb_sync_log (cuenta_id, fecha, tipo, resultado, detalle) VALUES (?,?,?,?,?)')
    ->execute([$id, $now, 'sync', 'ok', $detalle]);
$pdo->prepare("UPDATE gb_cuentas SET ultimo_sync = ?, estado = 'conectada', updated_at = ? WHERE id = ?")
    ->execute([$now, $now, $id]);

return gb_action_respond(['ok' => true, 'id' => $id, 'msg' => '«' . $cuenta['nombre'] . '» sincronizada. ' . $detalle]);
