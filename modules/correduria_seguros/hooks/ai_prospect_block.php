<?php
/**
 * CORREDURÍA · Hook ai.context.prospect — estado comercial del prospecto en el
 * pipeline de la correduría: fase, scoring, prima estimada, cierre previsto y
 * acción recomendada.
 *
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el fichero DEVUELVE un callable.
 * El core lo invoca con (int $prospectId, $collector); si el colector expone
 * addBlock() se registra el bloque ahí y, en cualquier caso, se devuelve el
 * texto plano compacto ('' si no es un prospecto de este módulo).
 */
return static function (int $prospectId = 0, mixed $collector = null): string {
    $emit = static function (string $text) use ($collector): string {
        if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
            $collector->addBlock([
                'module' => 'correduria_seguros',
                'entity' => 'prospect',
                'items'  => [[
                    'type'        => 'external.summary',
                    'title'       => 'Correduría de seguros · pipeline',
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

        $pid = $prospectId > 0 ? $prospectId : (int) ($_GET['prospect_id'] ?? 0);
        if ($pid <= 0) return '';
        $pro = cs_fetch('cs_prospectos', $pid);
        if (!$pro) return '';

        $stages = cs_prospect_stages();
        $tipos  = cs_insurance_types();
        $stage  = (string)$pro['stage'];
        $sLabel = $stages[$stage]['label'] ?? $stage;

        $out = 'Correduría — pipeline ' . $pro['lead_number'] . ": fase «{$sLabel}»"
             . ' (probabilidad ' . (int)$pro['probability'] . '%, score ' . (int)$pro['score'] . ").\n";
        $out .= '- Interés: ' . ($tipos[$pro['insurance_type']]['label'] ?? (string)$pro['insurance_type'])
              . ', prima estimada ' . cs_money($pro['estimated_premium']) . ".\n";
        if (!empty($pro['expected_close_date'])) {
            $out .= '- Cierre previsto: ' . cs_date_es($pro['expected_close_date']) . ".\n";
        }
        if (!empty($pro['stage_changed_at'])) {
            $dias = (int)floor((time() - strtotime((string)$pro['stage_changed_at'])) / 86400);
            if ($dias > 0) $out .= "- Lleva {$dias} día(s) en la fase actual.\n";
        }
        if ($stage === 'ganado') {
            $out .= '- Convertido en asegurado (cliente #' . (int)$pro['won_client_id'] . ").\n";
        } elseif ($stage === 'perdido') {
            $out .= '- Perdido' . (!empty($pro['lost_reason']) ? ': ' . $pro['lost_reason'] : '') . ".\n";
        } else {
            $next = [
                'lead'               => 'realizar primer contacto',
                'contactado'         => 'agendar reunión',
                'reunion_programada' => 'preparar y enviar cotización',
                'cotizacion_enviada' => 'hacer seguimiento de la cotización',
                'negociacion'        => 'cerrar la negociación y convertir a póliza',
            ][$stage] ?? 'avanzar a la siguiente fase';
            $out .= '- Acción recomendada: ' . $next . ".\n";
        }
        return $emit($out);
    } catch (Throwable $e) {
        return '';
    }
};
