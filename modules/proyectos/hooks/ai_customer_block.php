<?php
/**
 * Proyectos · hook ai.context.customer — bloque compacto de negocio para la IA
 * del core sobre un cliente: proyectos activos, avance, próximo hito, riesgos
 * y siguiente acción recomendada. Texto plano, sin dump de columnas.
 *
 * Contrato del core (EXTERNAL_DEV_GUIDE §3.1): el fichero DEVUELVE un callable
 * que el core invoca con (int $clientId, $collector). Si el colector expone
 * addBlock() se registra el bloque ahí y, en cualquier caso, se devuelve el
 * texto ('' si no hay proyectos). Antes hacía echo, que el core no recoge.
 */
return static function (int $clientId = 0, mixed $collector = null): string {
    $emit = static function (string $text) use ($collector): string {
        if ($text !== '' && is_object($collector) && method_exists($collector, 'addBlock')) {
            $collector->addBlock([
                'module' => 'proyectos',
                'entity' => 'customer',
                'items'  => [[
                    'type'        => 'external.summary',
                    'title'       => 'Proyectos',
                    'summary'     => $text,
                    'priority'    => 'medium',
                    'tokens_hint' => (int) ceil(strlen($text) / 4),
                ]],
            ]);
        }
        return $text;
    };

    $pjCliId = $clientId > 0 ? $clientId : (int) ($_GET['client_id'] ?? 0);
    $pjOut = [];
    try {
        require_once __DIR__ . '/../includes/plan.php';
        $pdo = $GLOBALS['pdo'];
        if ($pjCliId > 0) {
            $st = $pdo->prepare("SELECT * FROM pj_proyectos WHERE client_id = ? AND archivado = 0 ORDER BY id DESC LIMIT 5");
            $st->execute([$pjCliId]);
            $pjProys = $st->fetchAll();
            if ($pjProys) {
                $pjHoy = (new DateTime())->format('Y-m-d');
                $pjOut[] = 'Proyectos del cliente (' . count($pjProys) . '):';
                foreach ($pjProys as $pjP) {
                    $pjPid = (int)$pjP['id'];
                    $pjLinea = '- «' . $pjP['nombre'] . '»: fase ' . (pj_fases()[$pjP['fase']]['label'] ?? $pjP['fase'])
                             . ', salud ' . $pjP['salud'] . ', avance ' . pj_avance_proyecto($pdo, $pjPid) . '%';
                    $st2 = $pdo->prepare("SELECT nombre, fecha_objetivo FROM pj_hitos WHERE proyecto_id = ? AND estado IN ('pendiente','en_curso') AND fecha_objetivo >= ? ORDER BY fecha_objetivo LIMIT 1");
                    $st2->execute([$pjPid, $pjHoy]);
                    if ($pjH = $st2->fetch()) $pjLinea .= '. Próximo hito: ' . $pjH['nombre'] . ' (' . pj_date_es((string)$pjH['fecha_objetivo']) . ')';
                    $st2 = $pdo->prepare("SELECT COUNT(*) FROM pj_tareas WHERE proyecto_id = ? AND estado != 'hecho' AND fecha_limite IS NOT NULL AND fecha_limite < ?");
                    $st2->execute([$pjPid, $pjHoy]);
                    if (($pjVen = (int)$st2->fetchColumn()) > 0) $pjLinea .= '. ' . $pjVen . ' tarea(s) vencida(s)';
                    $st2 = $pdo->prepare("SELECT COUNT(*) FROM pj_riesgos WHERE proyecto_id = ? AND estado != 'cerrado' AND nivel >= 6");
                    $st2->execute([$pjPid]);
                    if (($pjRi = (int)$st2->fetchColumn()) > 0) $pjLinea .= '. ⚠ ' . $pjRi . ' riesgo(s) de nivel alto abiertos';
                    $pjOut[] = $pjLinea . '.';
                }
                foreach ($pjProys as $pjP) {
                    if ($pjP['salud'] === 'rojo') {
                        $pjOut[] = 'Acción recomendada: revisar «' . $pjP['nombre'] . '» (en rojo) — priorizar tareas vencidas y mitigación de riesgos antes de la próxima revisión de estado.';
                        break;
                    }
                }
            }
        }
    } catch (Throwable $e) { /* módulo sin instalar: bloque vacío */ }

    return $pjOut ? $emit("[Proyectos]\n" . implode("\n", $pjOut) . "\n") : '';
};
