<?php
// gestor_rrss/actions/inbox_create_ticket.php — Crea un ticket de soporte a
// partir de una interacción. Integración OPCIONAL con el core: detecta en
// runtime una tabla de tickets (tickets/crm_tickets/support_tickets) y crea la
// fila mínima mapeando solo columnas presentes; si no existe ninguna, registra
// el vínculo internamente en gr_eventos (tipo integracion.ticket) y guarda su
// id como ticket_id para que la interacción quede enlazada igualmente.

require __DIR__ . '/_guard.php';
$__g = gr_action_bootstrap(['view' => 'rrss_inbox', 'permission' => 'rrss_inbox.editar', 'methods' => ['POST']]);
if (empty($__g['ok'])) { return $__g; }

require_once __DIR__ . '/../includes/helpers.php';

$pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : ($pdo ?? null);
if (!$pdo instanceof PDO) { return ['ok' => false, 'error' => 'Base de datos no disponible.']; }

try {
    $marca = gr_active_brand($pdo);
    if (!$marca) { return ['ok' => false, 'error' => 'No hay marca activa.']; }

    $id = (int) ($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM gr_interacciones WHERE id = ?');
    $st->execute([$id]);
    $it = $st->fetch(PDO::FETCH_ASSOC);
    if (!$it || (int) $it['marca_id'] !== (int) $marca['id']) {
        return ['ok' => false, 'error' => 'Interacción no encontrada en la marca activa.'];
    }
    if (!empty($it['ticket_id'])) {
        return ['ok' => true, 'ticket_id' => (int) $it['ticket_id'],
                'message' => 'Ticket #' . (int) $it['ticket_id'] . ' ya creado para esta interacción.'];
    }

    $plNombre = gr_platform((string) $it['plataforma'])['nombre'] ?? $it['plataforma'];
    $titulo = 'RRSS ' . $plNombre . ': ' . ($it['autor'] ?? 'usuario');
    $cuerpo = (string) ($it['texto'] ?? '');

    // ── Detección en runtime de la tabla de tickets del core ────────────────
    $tabla = null;
    foreach (['tickets', 'crm_tickets', 'support_tickets'] as $t) {
        try { $pdo->query("SELECT 1 FROM $t LIMIT 1"); $tabla = $t; break; } catch (Throwable $e) { /* no existe */ }
    }

    $ticketId = 0;
    $interno = false;
    if ($tabla !== null) {
        try {
            $cols = [];
            if (gr_is_mysql($pdo)) {
                foreach ($pdo->query("SHOW COLUMNS FROM $tabla")->fetchAll(PDO::FETCH_ASSOC) as $c) { $cols[] = (string) $c['Field']; }
            } else {
                foreach ($pdo->query("PRAGMA table_info($tabla)")->fetchAll(PDO::FETCH_ASSOC) as $c) { $cols[] = (string) $c['name']; }
            }
            // Mapear SOLO columnas presentes (fila mínima)
            $data = [];
            foreach (['title', 'titulo', 'subject', 'asunto', 'nombre', 'name'] as $c) {
                if (in_array($c, $cols, true)) { $data[$c] = $titulo; break; }
            }
            foreach (['description', 'descripcion', 'body', 'texto', 'mensaje', 'message', 'notes', 'notas'] as $c) {
                if (in_array($c, $cols, true)) { $data[$c] = $cuerpo; break; }
            }
            foreach (['client_id', 'cliente_id', 'customer_id'] as $c) {
                if (in_array($c, $cols, true) && !empty($marca['client_id'])) { $data[$c] = (int) $marca['client_id']; break; }
            }
            foreach (['origen', 'origin', 'source', 'canal'] as $c) {
                if (in_array($c, $cols, true)) { $data[$c] = 'gestor_rrss'; break; }
            }
            if ($data === []) { throw new RuntimeException('Sin columnas mapeables en ' . $tabla); }
            $ph = implode(', ', array_fill(0, count($data), '?'));
            $pdo->prepare('INSERT INTO ' . $tabla . ' (' . implode(', ', array_keys($data)) . ') VALUES (' . $ph . ')')
                ->execute(array_values($data));
            $ticketId = (int) $pdo->lastInsertId();
        } catch (Throwable $e) {
            error_log('[gestor_rrss inbox_create_ticket] insert en ' . $tabla . ' falló: ' . $e->getMessage());
            $tabla = null; // caer al camino interno
        }
    }

    if ($ticketId <= 0) {
        // Camino interno: el vínculo queda registrado como evento del módulo
        $interno = true;
        $pdo->prepare("INSERT INTO gr_eventos (marca_id, cuenta_id, tipo, entidad, entidad_id, detalle, payload_json)
                       VALUES (?, ?, 'integracion.ticket', 'interaccion', ?, ?, ?)")
            ->execute([(int) $marca['id'], $it['cuenta_id'] !== null ? (int) $it['cuenta_id'] : null, $id,
                       $titulo, gr_json_enc(['interaccion_id' => $id, 'texto' => $cuerpo, 'autor' => $it['autor']])]);
        $ticketId = (int) $pdo->lastInsertId();
    }

    $pdo->prepare('UPDATE gr_interacciones SET ticket_id = ? WHERE id = ?')->execute([$ticketId, $id]);
    gr_notify($pdo, 'Redes: ticket creado desde la bandeja',
              $titulo . ($interno ? ' (registro interno)' : ' (#' . $ticketId . ')'));

    return ['ok' => true, 'ticket_id' => $ticketId,
            'message' => $interno
                ? 'Módulo de tickets no disponible: registrado internamente (ref #' . $ticketId . ').'
                : 'Ticket #' . $ticketId . ' creado en ' . $tabla . '.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_create_ticket] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el ticket: ' . $e->getMessage()];
}
