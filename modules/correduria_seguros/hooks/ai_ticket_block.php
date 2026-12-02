<?php
/**
 * CORREDURÍA · Hook ai.context.ticket — estado del ticket de soporte de la
 * correduría y sus vínculos (asegurado, póliza, siniestro) para clasificar o
 * responder mejor.
 *
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el fichero DEVUELVE un callable.
 * El core lo invoca con (int $ticketId, $collector); si el colector expone
 * addBlock() se registra el bloque ahí y, en cualquier caso, se devuelve el
 * texto plano compacto ('' si el ticket no es de este módulo).
 */
return static function (int $ticketId = 0, mixed $collector = null): string {
    $emit = static function (string $text) use ($collector): string {
        if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
            $collector->addBlock([
                'module' => 'correduria_seguros',
                'entity' => 'ticket',
                'items'  => [[
                    'type'        => 'external.summary',
                    'title'       => 'Correduría de seguros · ticket',
                    'summary'     => $text,
                    'priority'    => 'medium',
                    'tokens_hint' => (int) ceil(strlen($text) / 4),
                ]],
            ]);
        }
        return $text;
    };

    try {
        require_once __DIR__ . '/../includes/helpers.php';

        $tid = $ticketId > 0 ? $ticketId : (int) ($_GET['ticket_id'] ?? 0);
        if ($tid <= 0) return '';
        $tik = cs_fetch('cs_tickets', $tid);
        if (!$tik) return '';

        $statuses = cs_ticket_statuses();
        $sLabel   = $statuses[$tik['status']]['label'] ?? (string)$tik['status'];

        $out = 'Correduría — ticket ' . $tik['ticket_number'] . ' «' . $tik['title'] . '»: '
             . $sLabel . ', prioridad ' . (string)$tik['priority'] . ".\n";
        if (!empty($tik['client_name_cache'])) {
            $out .= '- Asegurado: ' . $tik['client_name_cache'] . ".\n";
        }
        if (!empty($tik['policy_id'])) {
            $pol = cs_fetch('cs_polizas', (int)$tik['policy_id'], true);
            if ($pol) $out .= '- Póliza vinculada: ' . $pol['policy_number'] . ' (' . (string)$pol['status'] . ").\n";
        }
        if (!empty($tik['siniestro_id'])) {
            $sin = cs_fetch('cs_siniestros', (int)$tik['siniestro_id'], true);
            if ($sin) $out .= '- Siniestro vinculado: ' . $sin['claim_number'] . ' (' . (string)$sin['status'] . ").\n";
        }
        $out .= '- Abierto el ' . cs_date_es($tik['opened_at']) . ' (origen ' . (string)$tik['origin'] . ").\n";
        if (in_array((string)$tik['status'], ['resuelto', 'cerrado'], true)) {
            $out .= "- Sin acción pendiente en la correduría.\n";
        } elseif (empty($tik['first_response_at'])) {
            $out .= "- Riesgo: aún SIN primera respuesta — responder al asegurado cuanto antes.\n";
        } else {
            $out .= "- Acción recomendada: continuar el hilo hasta resolver y cerrar.\n";
        }
        return $emit($out);
    } catch (Throwable $e) {
        return '';
    }
};
