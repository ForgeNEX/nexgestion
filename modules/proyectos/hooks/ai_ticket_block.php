<?php
/**
 * Proyectos · hook ai.context.ticket — si el ticket está vinculado a un
 * proyecto (pj_ticket_links) o su cliente tiene proyectos activos, aporta el
 * estado del proyecto para clasificar/responder mejor.
 *
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el fichero DEVUELVE un callable
 * que el core invoca con (int $ticketId, $collector). Si el colector expone
 * addBlock() se registra el bloque ahí y, en cualquier caso, se devuelve el
 * texto ('' si no aplica). Antes hacía echo, que el core no recoge.
 */
return static function (int $ticketId = 0, mixed $collector = null): string {
    $emit = static function (string $text) use ($collector): string {
        if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
            $collector->addBlock([
                'module' => 'proyectos',
                'entity' => 'ticket',
                'items'  => [[
                    'type'        => 'external.summary',
                    'title'       => 'Proyectos · ticket',
                    'summary'     => $text,
                    'priority'    => 'medium',
                    'tokens_hint' => (int) ceil(strlen($text) / 4),
                ]],
            ]);
        }
        return $text;
    };

    $pjTicketId = $ticketId > 0 ? $ticketId : (int) ($_GET['ticket_id'] ?? 0);
    $pjTCliId   = (int) ($_GET['client_id'] ?? 0);
    $pjOut = [];
    try {
        require_once __DIR__ . '/../includes/plan.php';
        $pdo = $GLOBALS['pdo'];
        $pjProyIds = [];
        if ($pjTicketId > 0) {
            $st = $pdo->prepare("SELECT DISTINCT proyecto_id FROM pj_ticket_links WHERE ticket_id = ?");
            $st->execute([$pjTicketId]);
            $pjProyIds = array_map('intval', array_column($st->fetchAll(), 'proyecto_id'));
        }
        if (!$pjProyIds && $pjTCliId > 0) {
            $st = $pdo->prepare("SELECT id FROM pj_proyectos WHERE client_id = ? AND archivado = 0 AND fase != 'cerrado' ORDER BY id DESC LIMIT 2");
            $st->execute([$pjTCliId]);
            $pjProyIds = array_map('intval', array_column($st->fetchAll(), 'id'));
        }
        $pjHoy = (new DateTime())->format('Y-m-d');
        foreach ($pjProyIds as $pjPid) {
            $pjP = pj_fetch('pj_proyectos', $pjPid);
            if (!$pjP) continue;
            $pjLinea = ($pjTicketId > 0 ? 'Ticket vinculado al proyecto' : 'El cliente tiene el proyecto')
                     . ' «' . $pjP['nombre'] . '»: fase ' . (pj_fases()[$pjP['fase']]['label'] ?? $pjP['fase'])
                     . ', salud ' . $pjP['salud'] . ', avance ' . pj_avance_proyecto($pdo, $pjPid) . '%';
            $st = $pdo->prepare("SELECT nombre, fecha_objetivo, estado FROM pj_hitos WHERE proyecto_id = ? AND fecha_objetivo >= ? ORDER BY fecha_objetivo LIMIT 1");
            $st->execute([$pjPid, $pjHoy]);
            if ($pjH = $st->fetch()) $pjLinea .= '. Próxima entrega/hito: ' . $pjH['nombre'] . ' el ' . pj_date_es((string)$pjH['fecha_objetivo']);
            $pjOut[] = $pjLinea . '. Responsable: ' . (pj_users_options()[(int)$pjP['responsable_user_id']] ?? 'sin asignar') . '.';
        }
    } catch (Throwable $e) { /* módulo sin instalar: bloque vacío */ }

    return $pjOut ? $emit("[Proyectos]\n" . implode("\n", $pjOut) . "\n") : '';
};
