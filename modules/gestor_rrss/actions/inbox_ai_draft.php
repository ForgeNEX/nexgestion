<?php
// gestor_rrss/actions/inbox_ai_draft.php — Borrador de respuesta generado por
// PLANTILLAS deterministas según tipo + sentimiento + tono de la marca.
// SIN APIs externas: siempre disponible y editable antes de enviar.
// Return: ['ok'=>true,'texto'=>...].

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_inbox', 'permission' => 'rrss_inbox.ver', 'methods' => ['GET', 'POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

    $id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM gr_interacciones WHERE id = ?');
    $st->execute([$id]);
    $it = $st->fetch(PDO::FETCH_ASSOC);
    if (!$it || (int) $it['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Interacción no encontrada en la marca activa.'];
    }

    // Nombre "humano" del autor: sin @, sin teléfono pelado
    $autor = trim((string) ($it['autor'] ?? ''));
    $nombre = ltrim($autor, '@');
    if ($nombre === '' || preg_match('/^\+?[\d\s]+$/', $nombre)) { $nombre = ''; }

    $tono = (string) ($marca['tono'] ?? 'cercano');
    $formal = in_array($tono, ['formal', 'tecnico'], true);
    $saludo = $nombre !== ''
        ? ($formal ? 'Estimado/a ' . $nombre . ':' : '¡Hola, ' . $nombre . '!')
        : ($formal ? 'Estimado cliente:' : '¡Hola!');
    $firma = $formal ? "\n\nUn cordial saludo,\n" . $marca['nombre'] : "\n\nEl equipo de " . $marca['nombre'];
    $contacto = trim((string) ($marca['contacto'] ?? ''));
    $web = trim((string) ($marca['web'] ?? ''));
    $canal = $contacto !== '' ? $contacto : ($web !== '' ? $web : 'nuestro perfil por mensaje directo');

    $tipo = (string) $it['tipo'];
    $sent = (string) $it['sentimiento'];
    $negativa = $sent === 'negativo' || ($it['rating'] !== null && (int) $it['rating'] <= 2);
    $textoIt = mb_strtolower((string) ($it['texto'] ?? ''));
    $intencionCompra = false;
    foreach (['precio', 'comprar', 'reservar', 'reserva', 'presupuesto', 'cita', 'cuánto', 'cuanto', 'disponibilidad', 'contratar'] as $kw) {
        if (str_contains($textoIt, $kw)) { $intencionCompra = true; break; }
    }

    if ($tipo === 'resena' && $negativa) {
        $cuerpo = $formal
            ? 'Lamentamos sinceramente que su experiencia no haya estado a la altura de lo que esperaba. Su opinión nos ayuda a mejorar y nos gustaría conocer los detalles para ponerle solución cuanto antes. Le invitamos a contactarnos de forma privada en ' . $canal . ' para atenderle personalmente.'
            : 'Sentimos mucho que tu experiencia no fuera la que merecías 😔. Nos tomamos muy en serio lo que nos cuentas y queremos arreglarlo: escríbenos en privado a ' . $canal . ' y lo revisamos contigo personalmente.';
    } elseif ($tipo === 'resena') {
        $cuerpo = $formal
            ? 'Muchas gracias por dedicar su tiempo a valorarnos. Nos alegra enormemente que su experiencia haya sido positiva; será un placer volver a atenderle.'
            : '¡Mil gracias por tu reseña! 🙌 Nos alegra un montón que disfrutaras de la experiencia. Te esperamos muy pronto de nuevo.';
    } elseif ($tipo === 'dm' && $intencionCompra) {
        $cuerpo = $formal
            ? 'Gracias por su interés en ' . $marca['nombre'] . '. Con mucho gusto le facilitamos toda la información: puede contactarnos en ' . $canal . ($web !== '' && $canal !== $web ? ' o consultar ' . $web : '') . ' y le prepararemos una propuesta a medida a la mayor brevedad.'
            : '¡Gracias por escribirnos! 😊 Encantados de ayudarte con lo que necesitas. Escríbenos a ' . $canal . ($web !== '' && $canal !== $web ? ' o echa un vistazo a ' . $web : '') . ' y te preparamos una propuesta a tu medida hoy mismo.';
    } elseif ($tipo === 'dm') {
        $cuerpo = $formal
            ? 'Gracias por su mensaje. Hemos recibido su consulta y le responderemos con toda la información a la mayor brevedad posible.'
            : '¡Gracias por tu mensaje! Ahora mismo lo miramos y te respondemos con todo el detalle en breve 😊.';
    } elseif ($negativa) { // comentario o mención negativa
        $cuerpo = $formal
            ? 'Lamentamos la experiencia que nos describe. No es el nivel de servicio que queremos ofrecer y deseamos solucionarlo: le rogamos que nos escriba de forma privada en ' . $canal . ' para poder atenderle como merece.'
            : 'Sentimos mucho lo que nos cuentas 😔, no es la experiencia que queremos dar. Escríbenos por privado a ' . $canal . ' y lo solucionamos contigo cuanto antes.';
    } elseif ($sent === 'positivo') {
        $cuerpo = $formal
            ? 'Muchas gracias por sus amables palabras; nos alegra que le haya gustado. Esperamos verle de nuevo muy pronto.'
            : '¡Mil gracias! 🧡 Comentarios como el tuyo nos alegran el día. ¡Te esperamos pronto!';
    } else { // neutro
        $cuerpo = $formal
            ? 'Gracias por su comentario. Tomamos nota de su consulta y le respondemos a la mayor brevedad con la información solicitada.'
            : '¡Gracias por escribirnos! 😊 Tomamos nota y te contestamos enseguida con todo el detalle.';
    }

    return ['ok' => true, 'texto' => $saludo . "\n\n" . $cuerpo . $firma];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_ai_draft] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo generar el borrador: ' . $e->getMessage()];
}
