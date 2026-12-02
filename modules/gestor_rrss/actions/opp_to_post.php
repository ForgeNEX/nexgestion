<?php
// action opp_to_post — convierte una oportunidad (o una tendencia) en un
// borrador de publicación listo para editar en el composer.
require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_radar', 'permission' => 'rrss_radar.crear', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/formats.php';

$pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Sin conexión de base de datos.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }
    $mid = (int) $marca['id'];

    $oppId = (int) ($_POST['oportunidad_id'] ?? 0);
    $tendId = (int) ($_POST['tendencia_id'] ?? 0);
    if ($oppId <= 0 && $tendId <= 0) {
        return ['ok' => false, 'error' => 'Indica una oportunidad o una tendencia.'];
    }

    $titulo = '';
    $descripcion = '';
    $platObjetivo = null;
    $opp = null;

    if ($oppId > 0) {
        $st = $pdo->prepare('SELECT * FROM gr_oportunidades WHERE id = ?');
        $st->execute([$oppId]);
        $opp = $st->fetch(PDO::FETCH_ASSOC);
        if (!$opp) { return ['ok' => false, 'error' => 'La oportunidad no existe.']; }
        if ((int) $opp['marca_id'] !== $mid) { return ['ok' => false, 'error' => 'Esa oportunidad pertenece a otra marca.']; }
        if ($opp['estado'] !== 'nueva') { return ['ok' => false, 'error' => 'Esta oportunidad ya fue gestionada.']; }
        $titulo = (string) $opp['titulo'];
        $descripcion = (string) $opp['descripcion'];
        $payload = gr_json_dec($opp['payload_json']);
        $platObjetivo = $payload['plataforma'] ?? null;
        if ($tendId <= 0 && !empty($payload['tendencia_id'])) { $tendId = (int) $payload['tendencia_id']; }
    }

    $tend = null;
    if ($tendId > 0) {
        $st = $pdo->prepare('SELECT * FROM gr_tendencias WHERE id = ?');
        $st->execute([$tendId]);
        $tend = $st->fetch(PDO::FETCH_ASSOC);
        if ($tend && (int) $tend['marca_id'] !== $mid) {
            return ['ok' => false, 'error' => 'Esa tendencia pertenece a otra marca.'];
        }
        if ($tend) {
            $platObjetivo = $platObjetivo ?: ($tend['plataforma'] ?: null);
            if ($titulo === '') {
                $titulo = 'Aprovecha «' . $tend['nombre'] . '»';
                $descripcion = 'Tendencia ' . $tend['tendencia'] . ' detectada por el radar'
                             . ((int) $tend['viral'] === 1 ? ' (viral)' : '') . '.';
            }
        } elseif ($oppId <= 0) {
            return ['ok' => false, 'error' => 'La tendencia no existe.'];
        }
    }

    // ── Texto propuesto según el tono de la marca ───────────────────────────
    $tono = (string) ($marca['tono'] ?? 'cercano');
    $nombreMarca = (string) $marca['nombre'];
    $tema = $tend['nombre'] ?? $titulo;
    $plantillas = [
        'cercano'    => "¿Habéis visto lo que se lleva ahora? %s 😍\n\nEn %s nos hemos puesto manos a la obra para traéroslo. ¡Contadnos qué os parece!",
        'formal'     => "%s.\n\nEn %s trabajamos para ofrecer siempre lo que nuestros clientes esperan. Consúltanos sin compromiso.",
        'ventas'     => "%s 🔥\n\nAprovecha ahora en %s: plazas y unidades limitadas. Escríbenos y te contamos cómo conseguirlo.",
        'divertido'  => "Alerta de tendencia 🚨 %s\n\nEn %s no nos lo podíamos perder. ¿Te apuntas?",
        'inspirador' => "%s.\n\nEn %s creemos que las pequeñas decisiones marcan la diferencia. Empieza hoy.",
        'tecnico'    => "%s.\n\nDesde %s te explicamos en detalle qué implica y cómo aprovecharlo paso a paso.",
    ];
    $tpl = $plantillas[$tono] ?? $plantillas['cercano'];
    $texto = sprintf($tpl, $tema, $nombreMarca);
    if ($descripcion !== '') { $texto .= "\n\n" . $descripcion; }

    // Hashtags: los de la marca + el de la tendencia si es un hashtag
    $hashtags = gr_json_dec($marca['hashtags_json'] ?? '[]');
    if ($tend && $tend['tipo'] === 'hashtag') { array_unshift($hashtags, (string) $tend['nombre']); }
    $hashtags = array_values(array_unique(array_filter(array_map(
        static fn($h) => trim((string) $h), $hashtags), static fn($h) => $h !== '')));
    $hashtags = array_slice($hashtags, 0, 6);

    // Programación propuesta: próximo día laborable a las 10:00
    $ts = strtotime('+1 day');
    while ((int) date('N', $ts) >= 6) { $ts = strtotime('+1 day', $ts); }
    $scheduled = date('Y-m-d 10:00:00', $ts);

    // Cuentas destino: las publicables de la plataforma objetivo, o todas
    $sql = "SELECT * FROM gr_cuentas WHERE marca_id = ? AND estado = 'conectada'";
    $args = [$mid];
    if ($platObjetivo && gr_platform((string) $platObjetivo)) {
        $sql .= ' AND plataforma = ?';
        $args[] = $platObjetivo;
    }
    $cq = $pdo->prepare($sql);
    $cq->execute($args);
    $cuentas = array_values(array_filter($cq->fetchAll(PDO::FETCH_ASSOC), static function ($c) {
        $pl = gr_platform((string) $c['plataforma']);
        return $pl && in_array('publish', $pl['capacidades'], true);
    }));
    if (!$cuentas && $platObjetivo) {
        // la plataforma de la tendencia no está conectada: usa todas las publicables
        $cq = $pdo->prepare("SELECT * FROM gr_cuentas WHERE marca_id = ? AND estado = 'conectada'");
        $cq->execute([$mid]);
        $cuentas = array_values(array_filter($cq->fetchAll(PDO::FETCH_ASSOC), static function ($c) {
            $pl = gr_platform((string) $c['plataforma']);
            return $pl && in_array('publish', $pl['capacidades'], true);
        }));
    }

    $pdo->prepare('INSERT INTO gr_posts (marca_id, texto, tipo, media_json, hashtags_json, estado, origen, scheduled_at, created_by)
                   VALUES (?,?,?,?,?,\'borrador\',\'radar\',?,?)')
        ->execute([$mid, $texto, 'imagen', gr_json_enc([]), gr_json_enc($hashtags), $scheduled, gr_current_user_id()]);
    $postId = (int) $pdo->lastInsertId();

    $insD = $pdo->prepare("INSERT INTO gr_post_destinos (post_id, cuenta_id, estado) VALUES (?,?,'pendiente')");
    foreach ($cuentas as $c) { $insD->execute([$postId, (int) $c['id']]); }

    if ($opp) {
        $pdo->prepare("UPDATE gr_oportunidades SET estado = 'convertida', post_id = ? WHERE id = ?")
            ->execute([$postId, $oppId]);
    }
    gr_evento($pdo, 'radar.oportunidad_convertida', $mid, 'Oportunidad convertida en borrador: ' . $titulo,
              ['post_id' => $postId, 'oportunidad_id' => $oppId ?: null, 'tendencia_id' => $tendId ?: null],
              null, 'post', $postId);

    return ['ok' => true, 'post_id' => $postId,
            'message' => 'Borrador creado con ' . count($cuentas) . ' cuenta(s) de destino.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss opp_to_post] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el borrador.'];
}
