<?php
/**
 * whatsapp · Wrapper de IA. Usa src/AI/AIEngine.php del core real si está disponible
 * y wa_ajustes.ai_enabled = 1; si no, degrada a heurística local (nunca rompe el flujo).
 */

require_once __DIR__ . '/helpers.php';

if (!function_exists('wa_ai_available')) {
    function wa_ai_available(PDO $pdo): bool {
        if (wa_setting($pdo, 'ai_enabled', '1') !== '1') return false;
        $basePath = realpath(__DIR__ . '/../../../');
        return $basePath && is_file($basePath . '/src/AI/AIEngine.php');
    }
}

if (!function_exists('wa_ai_chat')) {
    /**
     * @param array<int,array{role:string,content:string}> $messages
     * @return array{ok:bool,content:string,error:?string}
     */
    function wa_ai_chat(PDO $pdo, array $messages, string $task, array $opts = []): array {
        if (!wa_ai_available($pdo)) {
            return ['ok' => false, 'content' => '', 'error' => 'IA no disponible en este entorno.'];
        }
        try {
            $basePath = realpath(__DIR__ . '/../../../');
            require_once $basePath . '/src/AI/AIEngine.php';
            $engine = new \App\AI\AIEngine($pdo);
            $res = $engine->chatTask($messages, $task, $opts);
            if (is_array($res) && !empty($res['ok'])) {
                return ['ok' => true, 'content' => (string) ($res['content'] ?? ''), 'error' => null];
            }
            return ['ok' => false, 'content' => '', 'error' => (string) ($res['error'] ?? 'La IA no ha podido generar una respuesta.')];
        } catch (Throwable $e) {
            return ['ok' => false, 'content' => '', 'error' => 'Error de IA: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('wa_ai_resumen_conversacion')) {
    /** @param array<int,array{direccion:string,tipo:string,contenido:?string,creado_en:string}> $mensajes */
    function wa_ai_resumen_conversacion(PDO $pdo, array $contacto, array $mensajes): array {
        $hilo = '';
        foreach ($mensajes as $m) {
            if ($m['tipo'] === 'system') continue;
            $quien = $m['direccion'] === 'in' ? 'Cliente' : ($m['tipo'] === 'note' ? 'Nota interna' : 'Agente');
            $hilo .= $quien . ': ' . (string) $m['contenido'] . "\n";
        }
        if (trim($hilo) === '') {
            return ['ok' => true, 'content' => 'Todavía no hay mensajes en esta conversación.'];
        }
        if (wa_ai_available($pdo)) {
            $sys = 'Eres un asistente de un equipo de atención al cliente por WhatsApp en España. '
                . 'Resume la conversación en 3-4 líneas en español: quién es el contacto, qué pide, qué se le ha respondido y qué queda pendiente. '
                . 'Sé conciso, sin relleno, sin markdown.';
            $res = wa_ai_chat($pdo, [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => "Contacto: " . ($contacto['nombre'] ?: $contacto['telefono']) . "\n\nConversación:\n" . $hilo],
            ], 'whatsapp_summary', ['max_tokens' => 260, 'temperature' => 0.3]);
            if ($res['ok'] && trim($res['content']) !== '') {
                return ['ok' => true, 'content' => trim($res['content'])];
            }
        }
        // Heurística local (sin IA disponible): últimos mensajes de cada lado.
        $ultimoCliente = null; $ultimoAgente = null; $total = 0;
        foreach ($mensajes as $m) {
            if ($m['tipo'] === 'system') continue;
            $total++;
            if ($m['direccion'] === 'in') $ultimoCliente = $m['contenido'];
            else $ultimoAgente = $m['contenido'];
        }
        $partes = [];
        $partes[] = 'Contacto: ' . ($contacto['nombre'] ?: $contacto['telefono']) . " · {$total} mensaje(s) en el hilo.";
        if ($ultimoCliente) $partes[] = 'Último mensaje del cliente: "' . mb_substr((string) $ultimoCliente, 0, 140) . '".';
        if ($ultimoAgente) $partes[] = 'Última respuesta del equipo: "' . mb_substr((string) $ultimoAgente, 0, 140) . '".';
        else $partes[] = 'Todavía no se ha respondido a este contacto.';
        $partes[] = '(Resumen generado sin IA: activa la IA en Configuración para un resumen más completo.)';
        return ['ok' => true, 'content' => implode(' ', $partes)];
    }
}

if (!function_exists('wa_ai_sugerir_respuesta')) {
    function wa_ai_sugerir_respuesta(PDO $pdo, array $contacto, array $mensajes): array {
        if (!wa_ai_available($pdo)) {
            return ['ok' => false, 'content' => '', 'error' => 'Activa la IA en Configuración para usar esta función.'];
        }
        $tono = wa_setting($pdo, 'ai_tono', 'Cercano y profesional.');
        $hilo = '';
        foreach (array_slice($mensajes, -20) as $m) {
            if ($m['tipo'] === 'system') continue;
            $quien = $m['direccion'] === 'in' ? 'Cliente' : 'Agente';
            $hilo .= $quien . ': ' . (string) $m['contenido'] . "\n";
        }
        $sys = "Eres un agente de atención al cliente por WhatsApp en España. Tono: {$tono} "
            . 'Escribe SOLO el mensaje de respuesta en español, listo para enviar, sin comillas ni explicaciones, sin markdown. Máximo 4 frases.';
        $res = wa_ai_chat($pdo, [
            ['role' => 'system', 'content' => $sys],
            ['role' => 'user', 'content' => "Contacto: " . ($contacto['nombre'] ?: $contacto['telefono']) . "\n\nConversación:\n" . $hilo . "\nRedacta la siguiente respuesta del agente."],
        ], 'whatsapp_suggest_reply', ['max_tokens' => 220, 'temperature' => 0.6]);
        if (!$res['ok']) return ['ok' => false, 'content' => '', 'error' => $res['error']];
        return ['ok' => true, 'content' => trim($res['content']), 'error' => null];
    }
}

if (!function_exists('wa_ai_clasificar')) {
    /** @return array{ok:bool,intencion:string,urgente:bool,sentimiento:string} */
    function wa_ai_clasificar(PDO $pdo, array $mensajes): array {
        $texto = '';
        foreach ($mensajes as $m) { if ($m['direccion'] === 'in') $texto .= $m['contenido'] . "\n"; }
        $texto = trim($texto);
        $intenciones = ['ventas', 'soporte', 'presupuesto', 'reclamacion', 'cita', 'otro'];
        if ($texto === '') return ['ok' => true, 'intencion' => 'otro', 'urgente' => false, 'sentimiento' => 'neutro'];

        if (wa_ai_available($pdo)) {
            $sys = 'Clasifica el mensaje de un cliente de WhatsApp. Responde EXCLUSIVAMENTE en JSON compacto '
                . 'con las claves intencion (una de: ventas, soporte, presupuesto, reclamacion, cita, otro), '
                . 'urgente (true/false) y sentimiento (positivo, neutro, negativo). Sin texto adicional.';
            $res = wa_ai_chat($pdo, [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => $texto],
            ], 'whatsapp_classify', ['max_tokens' => 80, 'temperature' => 0.1]);
            if ($res['ok']) {
                $json = json_decode(trim($res['content']), true);
                if (is_array($json) && isset($json['intencion'])) {
                    return [
                        'ok' => true,
                        'intencion' => in_array($json['intencion'], $intenciones, true) ? $json['intencion'] : 'otro',
                        'urgente' => (bool) ($json['urgente'] ?? false),
                        'sentimiento' => in_array($json['sentimiento'] ?? '', ['positivo', 'neutro', 'negativo'], true) ? $json['sentimiento'] : 'neutro',
                    ];
                }
            }
        }
        // Heurística local por palabras clave.
        $low = mb_strtolower($texto);
        $urgente = (bool) preg_match('/\b(urgente|ya mismo|inmediato|emergencia|hoy mismo)\b/u', $low);
        $intencion = 'otro';
        if (preg_match('/\b(reclamaci[oó]n|queja|no funciona|estafa|devolver|reembolso)\b/u', $low)) $intencion = 'reclamacion';
        elseif (preg_match('/\b(presupuesto|precio|cu[aá]nto cuesta|tarifa)\b/u', $low)) $intencion = 'presupuesto';
        elseif (preg_match('/\b(cita|reservar|agenda|disponibilidad)\b/u', $low)) $intencion = 'cita';
        elseif (preg_match('/\b(comprar|contratar|interesad[oa]|informaci[oó]n sobre)\b/u', $low)) $intencion = 'ventas';
        elseif (preg_match('/\b(ayuda|problema|incidencia|soporte|no me deja)\b/u', $low)) $intencion = 'soporte';
        $sentimiento = 'neutro';
        if (preg_match('/\b(gracias|genial|perfecto|estupendo)\b/u', $low)) $sentimiento = 'positivo';
        if (preg_match('/\b(mal|fatal|horrible|enfadad|molest|indignad)\w*\b/u', $low)) $sentimiento = 'negativo';
        return ['ok' => true, 'intencion' => $intencion, 'urgente' => $urgente, 'sentimiento' => $sentimiento];
    }
}

if (!function_exists('wa_ai_clasificar_y_guardar')) {
    /**
     * Clasifica una conversación y persiste intencion_ia/sentimiento_ia/urgente;
     * si wa_ajustes.ai_auto_etiquetar=1, aplica (o crea) la etiqueta correspondiente.
     * Compartida por actions/ai_classify.php (manual) y public/webhook.php (automática
     * en los primeros mensajes de una conversación nueva, según el spec del módulo).
     * @return array{ok:bool,intencion:?string,sentimiento:?string,urgente:bool,etiqueta_aplicada:?array,error:?string}
     */
    function wa_ai_clasificar_y_guardar(PDO $pdo, int $conversacionId): array {
        $stmt = $pdo->prepare('SELECT id FROM wa_conversaciones WHERE id = :id');
        $stmt->execute(['id' => $conversacionId]);
        if (!$stmt->fetchColumn()) {
            return ['ok' => false, 'intencion' => null, 'sentimiento' => null, 'urgente' => false, 'etiqueta_aplicada' => null, 'error' => 'La conversación no existe.'];
        }

        $stmtM = $pdo->prepare('SELECT direccion, tipo, contenido, creado_en FROM wa_mensajes WHERE conversacion_id = :id ORDER BY id ASC');
        $stmtM->execute(['id' => $conversacionId]);
        $mensajes = $stmtM->fetchAll(PDO::FETCH_ASSOC);

        $res = wa_ai_clasificar($pdo, $mensajes);

        $pdo->prepare('UPDATE wa_conversaciones SET intencion_ia = :i, sentimiento_ia = :s, urgente = :u WHERE id = :id')
            ->execute(['i' => $res['intencion'], 's' => $res['sentimiento'], 'u' => $res['urgente'] ? 1 : 0, 'id' => $conversacionId]);

        $etiquetaAplicada = null;
        if (wa_setting($pdo, 'ai_auto_etiquetar', '0') === '1' && $res['intencion'] !== 'otro') {
            $mapaIntencion = [
                'ventas' => 'Ventas', 'soporte' => 'Soporte', 'presupuesto' => 'Presupuesto enviado',
                'reclamacion' => 'Reclamación', 'cita' => 'Cita',
            ];
            $nombreEtq = $mapaIntencion[$res['intencion']] ?? ucfirst($res['intencion']);

            $stmtE = $pdo->prepare('SELECT id FROM wa_etiquetas WHERE nombre = :n');
            $stmtE->execute(['n' => $nombreEtq]);
            $etiquetaId = (int) $stmtE->fetchColumn();

            if ($etiquetaId <= 0) {
                $stmtLike = $pdo->prepare('SELECT id FROM wa_etiquetas WHERE nombre LIKE :n LIMIT 1');
                $stmtLike->execute(['n' => '%' . $nombreEtq . '%']);
                $etiquetaId = (int) $stmtLike->fetchColumn();
            }
            if ($etiquetaId <= 0) {
                $pdo->prepare('INSERT INTO wa_etiquetas (nombre, color, descripcion, activa) VALUES (:n, :c, :d, 1)')
                    ->execute(['n' => $nombreEtq, 'c' => '#25D366', 'd' => 'Creada automáticamente por clasificación IA']);
                $etiquetaId = (int) $pdo->lastInsertId();
            }

            $stmtExist = $pdo->prepare('SELECT 1 FROM wa_conversacion_etiquetas WHERE conversacion_id = :c AND etiqueta_id = :e');
            $stmtExist->execute(['c' => $conversacionId, 'e' => $etiquetaId]);
            if (!$stmtExist->fetchColumn()) {
                $pdo->prepare('INSERT INTO wa_conversacion_etiquetas (conversacion_id, etiqueta_id) VALUES (:c, :e)')
                    ->execute(['c' => $conversacionId, 'e' => $etiquetaId]);
                wa_system_message($pdo, $conversacionId, "Etiqueta '" . $nombreEtq . "' añadida automáticamente por IA");
                $etiquetaAplicada = ['id' => $etiquetaId, 'nombre' => $nombreEtq];
            }
        }

        return [
            'ok' => true,
            'intencion' => $res['intencion'],
            'sentimiento' => $res['sentimiento'],
            'urgente' => $res['urgente'],
            'etiqueta_aplicada' => $etiquetaAplicada,
            'error' => null,
        ];
    }
}

if (!function_exists('wa_ai_informe_periodo')) {
    function wa_ai_informe_periodo(PDO $pdo, array $kpis): array {
        if (wa_ai_available($pdo)) {
            $sys = 'Eres un analista de atención al cliente. A partir de estos KPIs de un periodo de conversaciones de WhatsApp, '
                . 'escribe un párrafo en español (5-7 frases): volumen, variación vs periodo anterior, agente más destacado, '
                . 'etiqueta que más crece, cuello de botella detectado y 2-3 recomendaciones concretas. Sin markdown, sin listas.';
            $res = wa_ai_chat($pdo, [
                ['role' => 'system', 'content' => $sys],
                ['role' => 'user', 'content' => json_encode($kpis, JSON_UNESCAPED_UNICODE)],
            ], 'whatsapp_report', ['max_tokens' => 380, 'temperature' => 0.4]);
            if ($res['ok'] && trim($res['content']) !== '') return ['ok' => true, 'content' => trim($res['content'])];
        }
        $delta = $kpis['conversaciones_anterior'] > 0
            ? round((($kpis['conversaciones_nuevas'] - $kpis['conversaciones_anterior']) / max(1, $kpis['conversaciones_anterior'])) * 100)
            : 0;
        $txt = sprintf(
            'En este periodo se abrieron %d conversaciones nuevas (%s%% respecto al periodo anterior), con %d mensajes enviados y %d recibidos. '
            . 'El tiempo medio de primera respuesta fue de %s y el de resolución de %s. '
            . 'Un %s%% de las conversaciones tardó más de 1 hora en recibir respuesta. '
            . '(Informe generado sin IA: actívala en Configuración para un análisis más completo con recomendaciones.)',
            $kpis['conversaciones_nuevas'] ?? 0,
            $delta >= 0 ? '+' . $delta : $delta,
            $kpis['mensajes_enviados'] ?? 0,
            $kpis['mensajes_recibidos'] ?? 0,
            $kpis['tiempo_primera_respuesta_fmt'] ?? 'sin datos',
            $kpis['tiempo_resolucion_fmt'] ?? 'sin datos',
            $kpis['pct_sin_responder_1h'] ?? 0
        );
        return ['ok' => true, 'content' => $txt];
    }
}
