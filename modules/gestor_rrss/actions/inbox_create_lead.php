<?php
// gestor_rrss/actions/inbox_create_lead.php — Crea un lead comercial a partir
// de una interacción (típico: DM con intención de compra). Integración
// OPCIONAL con el core: detecta en runtime una tabla de leads
// (leads/prospects/crm_leads) y crea la fila mínima mapeando solo columnas
// presentes; si no existe ninguna, registra el vínculo internamente en
// gr_eventos (tipo integracion.lead) y guarda su id como lead_id.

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
    if (!empty($it['lead_id'])) {
        return ['ok' => true, 'lead_id' => (int) $it['lead_id'],
                'message' => 'Lead #' . (int) $it['lead_id'] . ' ya creado para esta interacción.'];
    }

    $plNombre = gr_platform((string) $it['plataforma'])['nombre'] ?? $it['plataforma'];
    $titulo = 'RRSS ' . $plNombre . ': ' . ($it['autor'] ?? 'usuario');
    $cuerpo = (string) ($it['texto'] ?? '');

    // ── Detección en runtime de la tabla de leads del core ──────────────────
    $tabla = null;
    foreach (['leads', 'prospects', 'crm_leads'] as $t) {
        try { $pdo->query("SELECT 1 FROM $t LIMIT 1"); $tabla = $t; break; } catch (Throwable $e) { /* no existe */ }
    }

    $leadId = 0;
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
            foreach (['name', 'nombre', 'title', 'titulo'] as $c) {
                if (in_array($c, $cols, true)) { $data[$c] = $titulo; break; }
            }
            foreach (['notes', 'notas', 'description', 'descripcion', 'mensaje', 'message', 'texto', 'body'] as $c) {
                if (in_array($c, $cols, true)) { $data[$c] = $cuerpo; break; }
            }
            foreach (['client_id', 'cliente_id', 'customer_id'] as $c) {
                if (in_array($c, $cols, true) && !empty($marca['client_id'])) { $data[$c] = (int) $marca['client_id']; break; }
            }
            foreach (['origen', 'origin', 'source', 'canal', 'fuente'] as $c) {
                if (in_array($c, $cols, true)) { $data[$c] = 'gestor_rrss'; break; }
            }
            if ($data === []) { throw new RuntimeException('Sin columnas mapeables en ' . $tabla); }
            $ph = implode(', ', array_fill(0, count($data), '?'));
            $pdo->prepare('INSERT INTO ' . $tabla . ' (' . implode(', ', array_keys($data)) . ') VALUES (' . $ph . ')')
                ->execute(array_values($data));
            $leadId = (int) $pdo->lastInsertId();
        } catch (Throwable $e) {
            error_log('[gestor_rrss inbox_create_lead] insert en ' . $tabla . ' falló: ' . $e->getMessage());
            $tabla = null; // caer al camino interno
        }
    }

    if ($leadId <= 0) {
        // Camino interno: el vínculo queda registrado como evento del módulo
        $interno = true;
        $pdo->prepare("INSERT INTO gr_eventos (marca_id, cuenta_id, tipo, entidad, entidad_id, detalle, payload_json)
                       VALUES (?, ?, 'integracion.lead', 'interaccion', ?, ?, ?)")
            ->execute([(int) $marca['id'], $it['cuenta_id'] !== null ? (int) $it['cuenta_id'] : null, $id,
                       $titulo, gr_json_enc(['interaccion_id' => $id, 'texto' => $cuerpo, 'autor' => $it['autor']])]);
        $leadId = (int) $pdo->lastInsertId();
    }

    $pdo->prepare('UPDATE gr_interacciones SET lead_id = ? WHERE id = ?')->execute([$leadId, $id]);
    gr_notify($pdo, 'Redes: lead creado desde la bandeja',
              $titulo . ($interno ? ' (registro interno)' : ' (#' . $leadId . ')'));

    return ['ok' => true, 'lead_id' => $leadId,
            'message' => $interno
                ? 'Módulo de leads no disponible: registrado internamente (ref #' . $leadId . ').'
                : 'Lead #' . $leadId . ' creado en ' . $tabla . '.'];
} catch (Throwable $e) {
    error_log('[gestor_rrss inbox_create_lead] ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo crear el lead: ' . $e->getMessage()];
}
