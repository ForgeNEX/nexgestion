<?php
/**
 * hook ai.context.prospect — contexto de WhatsApp para la IA del CRM al
 * hablar de un prospecto. Texto plano compacto (nunca HTML/JSON); '' si no hay datos.
 *
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el fichero DEVUELVE un callable
 * que el core invoca con (int $prospectId, $collector). Si el colector expone
 * addBlock() se registra el bloque ahí y, en cualquier caso, se devuelve el
 * texto. Antes hacía echo, que el core no recoge. Totalmente defensivo.
 */
return static function (int $prospectId = 0, mixed $collector = null): string {
    $emit = static function (string $text) use ($collector): string {
        if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
            $collector->addBlock([
                'module' => 'whatsapp',
                'entity' => 'prospect',
                'items'  => [[
                    'type'        => 'external.summary',
                    'title'       => 'WhatsApp',
                    'summary'     => $text,
                    'priority'    => 'medium',
                    'tokens_hint' => (int) ceil(strlen($text) / 4),
                ]],
            ]);
        }
        return $text;
    };

    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) { return ''; }

    require_once __DIR__ . '/../includes/helpers.php';

    $waProspectoId = $prospectId > 0 ? $prospectId : (int) ($_GET['prospect_id'] ?? 0);
    if ($waProspectoId <= 0) { return ''; }

    try {
        $stC = $pdo->prepare('SELECT id FROM wa_contactos WHERE prospecto_id = :p LIMIT 1');
        $stC->execute(['p' => $waProspectoId]);
        $waContactoId = (int) $stC->fetchColumn();
        if ($waContactoId <= 0) { return ''; }

        $stConv = $pdo->prepare('SELECT COUNT(*) FROM wa_conversaciones WHERE contacto_id = :c');
        $stConv->execute(['c' => $waContactoId]);
        $waNumConv = (int) $stConv->fetchColumn();
        if ($waNumConv <= 0) { return ''; }

        $stUlt = $pdo->prepare('SELECT id, estado, agente_id, ultimo_mensaje_en, ultimo_mensaje_preview,
                ultimo_mensaje_direccion, intencion_ia, sentimiento_ia, urgente
            FROM wa_conversaciones WHERE contacto_id = :c
            ORDER BY ultimo_mensaje_en DESC, id DESC LIMIT 1');
        $stUlt->execute(['c' => $waContactoId]);
        $conv = $stUlt->fetch(PDO::FETCH_ASSOC);
        if (!$conv) { return ''; }

        $waEstados = ['abierta' => 'abierta', 'pendiente' => 'pendiente', 'resuelta' => 'resuelta'];
        $estadoTxt = $waEstados[$conv['estado']] ?? (string) $conv['estado'];

        $agenteTxt = '';
        if ($conv['agente_id']) {
            try {
                $stAg = $pdo->prepare("SELECT usuario_id FROM wa_agentes WHERE usuario_id = :u LIMIT 1");
                $stAg->execute(['u' => (int) $conv['agente_id']]);
                if ($stAg->fetchColumn()) { $agenteTxt = ', asignada a agente #' . (int) $conv['agente_id']; }
            } catch (Throwable $e) { /* sin datos de agente */ }
        }

        $partes = [];
        $partes[] = "WhatsApp: {$waNumConv} conversacion" . ($waNumConv === 1 ? '' : 'es') . ".";
        $partes[] = "Última: {$estadoTxt}{$agenteTxt}.";

        if ($conv['ultimo_mensaje_en']) {
            $rel = wa_fecha_relativa((string) $conv['ultimo_mensaje_en']);
            $quien = $conv['ultimo_mensaje_direccion'] === 'in' ? 'del prospecto' : 'del equipo';
            $preview = trim((string) ($conv['ultimo_mensaje_preview'] ?? ''));
            if ($preview !== '') {
                $preview = mb_substr($preview, 0, 120);
                $partes[] = "Último mensaje {$quien} ({$rel}): '{$preview}'.";
            }
        }

        if (!empty($conv['intencion_ia'])) {
            $partes[] = "Intención detectada: {$conv['intencion_ia']}.";
        }
        if (!empty($conv['sentimiento_ia'])) {
            $partes[] = "Sentimiento: {$conv['sentimiento_ia']}.";
        }
        if (!empty($conv['urgente'])) {
            $partes[] = "Marcada como urgente.";
        }

        try {
            $stT = $pdo->prepare('SELECT COUNT(*) FROM wa_tareas WHERE contacto_id = :c AND completada = 0');
            $stT->execute(['c' => $waContactoId]);
            $nTareas = (int) $stT->fetchColumn();
            if ($nTareas > 0) {
                $stT1 = $pdo->prepare('SELECT titulo FROM wa_tareas WHERE contacto_id = :c AND completada = 0 ORDER BY fecha ASC LIMIT 1');
                $stT1->execute(['c' => $waContactoId]);
                $titulo = (string) $stT1->fetchColumn();
                $sufijo = $titulo !== '' ? ": '{$titulo}'" : '';
                $partes[] = "{$nTareas} tarea" . ($nTareas === 1 ? '' : 's') . " pendiente" . ($nTareas === 1 ? '' : 's') . "{$sufijo}.";
            }
        } catch (Throwable $e) { /* sin tareas */ }

        try {
            $stCi = $pdo->prepare("SELECT COUNT(*) FROM wa_citas WHERE contacto_id = :c AND fecha >= :hoy");
            $stCi->execute(['c' => $waContactoId, 'hoy' => date('Y-m-d')]);
            $nCitas = (int) $stCi->fetchColumn();
            if ($nCitas > 0) {
                $partes[] = "{$nCitas} cita" . ($nCitas === 1 ? '' : 's') . " próxima" . ($nCitas === 1 ? '' : 's') . ".";
            }
        } catch (Throwable $e) { /* sin citas */ }

        return $emit(implode(' ', $partes));
    } catch (Throwable $e) {
        // Hook de contexto para IA: nunca debe romper la petición que lo invoca.
        return '';
    }
};
