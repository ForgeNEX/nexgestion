<?php
/**
 * CAPTACIÓN · hook ai.context.customer — aporta al asistente IA del core las
 * captaciones vinculadas a un cliente: vehículo, estado, comercial, precios,
 * último contacto y —desde v1.5.0— el pulso comercial de cada captación:
 * objeciones registradas, último interés, seguimientos pendientes/vencidos,
 * racha de llamadas sin respuesta, eventos recientes del anuncio (bajadas de
 * precio con importes, retirado/republicado) y oferta/comisión pactadas.
 *
 * Contrato del hook: texto plano compacto; ante CUALQUIER fallo devuelve ''
 * (nunca rompe al asistente). Los enriquecimientos van además en try/catch
 * individuales: si una tabla v1.5.0 aún no existe, la línea base sobrevive.
 */
$hookTexto = static function (int $clientId): string {
    try {
        $pdo = $GLOBALS['pdo'];
        require_once __DIR__ . '/../includes/dominio.php';

        $st = $pdo->prepare('SELECT * FROM cv_captaciones
                             WHERE cliente_id = ? AND deleted_at IS NULL
                             ORDER BY id DESC LIMIT 6');
        $st->execute([$clientId]);
        $filas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (!$filas) return '';

        $out = [];
        foreach ($filas as $c) {
            $id = (int)$c['id'];
            $linea = sprintf('%s captada en %s el %s — estado: %s; la lleva %s.',
                cv_captacion_label($c),
                cv_opt_label('plataforma', $c['plataforma']),
                cv_date_es((string)($c['fecha_deteccion'] ?: $c['created_at'])),
                cv_opt_label('estado', $c['estado']),
                (string)($c['comercial_nombre'] ?: 'sin asignar'));
            if ($c['precio_pedido'] !== null && $c['precio_pedido'] !== '') {
                $linea .= ' Pide ' . cv_money($c['precio_pedido']) . '.';
            }
            if ($c['precio_final'] !== null && $c['precio_final'] !== '') {
                $linea .= ' Precio acordado ' . cv_money($c['precio_final']) . '.';
            }
            if (!empty($c['ultimo_contacto_at'])) {
                $linea .= ' Último contacto ' . cv_date_es((string)$c['ultimo_contacto_at'])
                        . ' (' . cv_opt_label('contacto_resultado', (string)$c['ultimo_contacto_resultado']) . ').';
            }
            if (!empty($c['archivado_en'])) {
                $linea .= ' ARCHIVADA el ' . cv_date_es((string)$c['archivado_en']) . '.';
            }

            // Oferta y comisión pactadas (v1.5.0).
            if (isset($c['oferta_importe']) && $c['oferta_importe'] !== null && $c['oferta_importe'] !== '') {
                $linea .= ' Oferta realizada: ' . cv_money($c['oferta_importe']) . '.';
            }
            if (isset($c['comision_importe']) && $c['comision_importe'] !== null && $c['comision_importe'] !== '') {
                $linea .= ' Comisión pactada: ' . cv_money($c['comision_importe']) . '.';
            }

            // Objeciones registradas y último interés (cv_contactos v1.5.0).
            try {
                $sc = $pdo->prepare("SELECT objecion, COUNT(*) AS n FROM cv_contactos
                                     WHERE captacion_id = ? AND objecion IS NOT NULL AND objecion <> ''
                                     GROUP BY objecion ORDER BY n DESC");
                $sc->execute([$id]);
                $objs = [];
                foreach ($sc->fetchAll(PDO::FETCH_ASSOC) ?: [] as $o) {
                    $objs[] = cv_opt_label('objecion', (string)$o['objecion']) . ((int)$o['n'] > 1 ? ' (x' . (int)$o['n'] . ')' : '');
                }
                if ($objs) $linea .= ' Objeciones: ' . implode(', ', $objs) . '.';
            } catch (Throwable $e) {}
            try {
                $si = $pdo->prepare("SELECT interes FROM cv_contactos
                                     WHERE captacion_id = ? AND interes IS NOT NULL AND interes <> ''
                                     ORDER BY fecha DESC, id DESC LIMIT 1");
                $si->execute([$id]);
                $int = (string)($si->fetchColumn() ?: '');
                if ($int !== '') $linea .= ' Último interés: ' . cv_opt_label('interes', $int) . '.';
            } catch (Throwable $e) {}

            // Racha de llamadas sin respuesta (últimos contactos consecutivos).
            try {
                $sr = $pdo->prepare('SELECT resultado FROM cv_contactos WHERE captacion_id = ?
                                     ORDER BY fecha DESC, id DESC LIMIT 10');
                $sr->execute([$id]);
                $racha = 0;
                foreach ($sr->fetchAll(PDO::FETCH_COLUMN) ?: [] as $res) {
                    if ((string)$res !== 'no_contesta') break;
                    $racha++;
                }
                if ($racha >= 2) $linea .= ' OJO: ' . $racha . ' llamadas seguidas sin respuesta.';
            } catch (Throwable $e) {}

            // Seguimientos pendientes y vencidos.
            try {
                $pend = cv_seguimientos_pendientes($id);
                if ($pend) {
                    $ahora = cv_now();
                    $venc  = 0;
                    foreach ($pend as $sg) if ((string)$sg['fecha_prevista'] < $ahora) $venc++;
                    $linea .= ' Seguimientos pendientes: ' . count($pend)
                            . ($venc > 0 ? ' (' . $venc . ' vencidos)' : '')
                            . '; próximo el ' . cv_date_es(substr((string)$pend[0]['fecha_prevista'], 0, 10)) . '.';
                }
            } catch (Throwable $e) {}

            // Eventos recientes del anuncio: bajadas con importes, retirado/republicado.
            $evs = [];
            try {
                $se = $pdo->prepare("SELECT tipo, valor_anterior, valor_nuevo, created_at FROM cv_anuncio_eventos
                                     WHERE captacion_id = ? AND tipo IN ('precio_baja','precio_sube','retirado','republicado')
                                     ORDER BY created_at DESC, id DESC LIMIT 3");
                $se->execute([$id]);
                foreach ($se->fetchAll(PDO::FETCH_ASSOC) ?: [] as $ev) {
                    $f = cv_date_es(substr((string)$ev['created_at'], 0, 10));
                    if ($ev['tipo'] === 'precio_baja' || $ev['tipo'] === 'precio_sube') {
                        $a = is_numeric($ev['valor_anterior']) ? cv_money((float)$ev['valor_anterior']) : null;
                        $n = is_numeric($ev['valor_nuevo']) ? cv_money((float)$ev['valor_nuevo']) : null;
                        $evs[] = ($ev['tipo'] === 'precio_baja' ? 'bajada de precio' : 'subida de precio')
                               . ($a !== null && $n !== null ? ' de ' . $a . ' a ' . $n : '') . ' el ' . $f;
                    } else {
                        $evs[] = 'anuncio ' . $ev['tipo'] . ' el ' . $f;
                    }
                }
                if ($evs) $linea .= ' Anuncio: ' . implode('; ', $evs) . '.';
            } catch (Throwable $e) {}
            if (isset($c['anuncio_estado']) && (string)$c['anuncio_estado'] === 'retirado' && !$evs) {
                $linea .= ' El anuncio está RETIRADO del portal'
                        . (!empty($c['anuncio_retirado_en']) ? ' desde el ' . cv_date_es(substr((string)$c['anuncio_retirado_en'], 0, 10)) : '') . '.';
            }

            $out[] = $linea;
        }
        return "Contexto Captación de vehículos:\n- " . implode("\n- ", $out);
    } catch (Throwable $e) {
        return '';
    }
};

/*
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el core invoca el callable con
 * (int $clientId, $collector). Si el colector expone addBlock() el bloque se
 * registra ahí; en cualquier caso se devuelve el texto plano de arriba.
 */
return static function (int $clientId = 0, mixed $collector = null) use ($hookTexto): string {
    $text = $clientId > 0 ? $hookTexto($clientId) : '';
    if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
        $collector->addBlock([
            'module' => 'captacion_vehiculos',
            'entity' => 'customer',
            'items'  => [[
                'type'        => 'external.summary',
                'title'       => 'Captación de vehículos',
                'summary'     => $text,
                'priority'    => 'medium',
                'tokens_hint' => (int) ceil(strlen($text) / 4),
            ]],
        ]);
    }
    return $text;
};
