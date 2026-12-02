<?php
/**
 * proyectos/includes/jobs.php — automatizaciones diarias del módulo Proyectos.
 *
 * pj_run_daily_jobs($pdo) se llama 1 vez por carga desde db.php del preview
 * (o desde el cron del core). Guard por fecha en pj_settings.jobs_last_run.
 * Idempotencia de avisos por clave UNIQUE en pj_notificaciones.clave (la
 * gestiona pj_notify) + flags recordatorio_enviado/aviso_enviado.
 * TODAS las fechas se calculan en PHP (regla 6 de portabilidad).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/plan.php';

/**
 * Ejecuta los jobs diarios. Devuelve un resumen de contadores (útil en tests).
 */
function pj_run_daily_jobs(PDO $pdo): array {
    $out = [
        'ejecutado' => false, 'tareas_due' => 0, 'tareas_vencidas' => 0,
        'hitos_avisados' => 0, 'revisiones_recordadas' => 0,
        'salud_actualizada' => 0, 'revisiones_creadas' => 0,
    ];
    try {
        $hoy = date('Y-m-d');
        if ((string)pj_setting_get('jobs_last_run') === $hoy) { return $out; }
        $out['ejecutado'] = true;

        // ── 1 · Tareas que llegan HOY a su fecha límite ─────────────────────
        try {
            $st = $pdo->prepare(
                "SELECT t.id, t.titulo, t.asignado_user_id, t.proyecto_id,
                        p.nombre AS proyecto, p.responsable_user_id
                   FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
                  WHERE p.archivado = 0 AND t.estado != 'hecho'
                    AND t.fecha_limite = ? AND t.recordatorio_enviado = 0"
            );
            $st->execute([$hoy]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
                $link = '?view=proyectos_cronograma&pid=' . (int)$t['proyecto_id'];
                if (!empty($t['asignado_user_id'])) {
                    pj_notify((int)$t['asignado_user_id'], 'warning',
                        'Tarea vence hoy: ' . $t['titulo'],
                        'La tarea "' . $t['titulo'] . '" del proyecto ' . $t['proyecto'] . ' llega hoy a su fecha límite.',
                        $link, 'tarea_due:' . (int)$t['id'] . ':' . $hoy);
                }
                if (!empty($t['responsable_user_id'])) {
                    pj_notify((int)$t['responsable_user_id'], 'info',
                        'Tarea en fecha límite: ' . $t['titulo'],
                        '¿Hecha o no completada? La tarea "' . $t['titulo'] . '" (' . $t['proyecto'] . ') vence hoy.',
                        $link, 'tarea_due_resp:' . (int)$t['id'] . ':' . $hoy);
                }
                $pdo->prepare('UPDATE pj_tareas SET recordatorio_enviado = 1 WHERE id = ?')
                    ->execute([(int)$t['id']]);
                $out['tareas_due']++;
            }
        } catch (Throwable $e) {}

        // ── 2 · Tareas vencidas sin completar (aviso diario al responsable) ─
        try {
            $st = $pdo->prepare(
                "SELECT t.id, t.titulo, t.fecha_limite, t.proyecto_id,
                        p.nombre AS proyecto, p.responsable_user_id
                   FROM pj_tareas t JOIN pj_proyectos p ON p.id = t.proyecto_id
                  WHERE p.archivado = 0 AND t.estado != 'hecho'
                    AND t.fecha_limite IS NOT NULL AND t.fecha_limite < ?"
            );
            $st->execute([$hoy]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
                if (empty($t['responsable_user_id'])) { continue; }
                pj_notify((int)$t['responsable_user_id'], 'error',
                    'Tarea vencida: ' . $t['titulo'],
                    'La tarea "' . $t['titulo'] . '" del proyecto ' . $t['proyecto'] .
                    ' venció el ' . $t['fecha_limite'] . ' y sigue sin completarse.',
                    '?view=proyectos_cronograma&pid=' . (int)$t['proyecto_id'],
                    'tarea_vencida:' . (int)$t['id'] . ':' . $hoy);
                $out['tareas_vencidas']++;
            }
        } catch (Throwable $e) {}

        // ── 3 · Hitos a <= dias_aviso_hito ──────────────────────────────────
        try {
            $diasAviso = max(1, (int)pj_setting_get('dias_aviso_hito', 7));
            $limite = (new DateTime('today'))->modify('+' . $diasAviso . ' days')->format('Y-m-d');
            $st = $pdo->prepare(
                "SELECT h.id, h.nombre, h.fecha_objetivo, h.proyecto_id,
                        p.nombre AS proyecto, p.responsable_user_id
                   FROM pj_hitos h JOIN pj_proyectos p ON p.id = h.proyecto_id
                  WHERE p.archivado = 0 AND h.aviso_enviado = 0
                    AND h.estado IN ('pendiente','en_curso')
                    AND h.fecha_objetivo IS NOT NULL
                    AND h.fecha_objetivo >= ? AND h.fecha_objetivo <= ?"
            );
            $st->execute([$hoy, $limite]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $h) {
                if (!empty($h['responsable_user_id'])) {
                    pj_notify((int)$h['responsable_user_id'], 'warning',
                        'Hito próximo: ' . $h['nombre'],
                        'El hito "' . $h['nombre'] . '" del proyecto ' . $h['proyecto'] .
                        ' vence el ' . $h['fecha_objetivo'] . '.',
                        '?view=proyectos_detalle&id=' . (int)$h['proyecto_id'] . '&tab=entregas',
                        'hito_proximo:' . (int)$h['id']);
                }
                $pdo->prepare('UPDATE pj_hitos SET aviso_enviado = 1 WHERE id = ?')
                    ->execute([(int)$h['id']]);
                $out['hitos_avisados']++;
            }
        } catch (Throwable $e) {}

        // ── 4 · Revisiones de estado programadas para hoy ───────────────────
        try {
            $st = $pdo->prepare(
                "SELECT r.id, r.fecha, r.proyecto_id, r.responsable_user_id,
                        p.nombre AS proyecto, p.decisor_user_id, p.responsable_user_id AS resp_proyecto
                   FROM pj_revisiones r JOIN pj_proyectos p ON p.id = r.proyecto_id
                  WHERE p.archivado = 0 AND r.estado = 'programada'
                    AND r.recordatorio_enviado = 0 AND r.fecha = ?"
            );
            $st->execute([$hoy]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $destino = (int)($r['decisor_user_id'] ?: ($r['responsable_user_id'] ?: $r['resp_proyecto']));
                if ($destino > 0) {
                    pj_notify($destino, 'info',
                        'Revisión de estado hoy: ' . $r['proyecto'],
                        'Hoy toca revisión de estado del proyecto ' . $r['proyecto'] . '.',
                        '?view=proyectos_detalle&id=' . (int)$r['proyecto_id'] . '&tab=revisiones',
                        'revision_due:' . (int)$r['id']);
                }
                $pdo->prepare('UPDATE pj_revisiones SET recordatorio_enviado = 1 WHERE id = ?')
                    ->execute([(int)$r['id']]);
                $out['revisiones_recordadas']++;
            }
        } catch (Throwable $e) {}

        // ── 5 · Recalcular salud de proyectos activos ───────────────────────
        $activos = [];
        try {
            $st = $pdo->prepare("SELECT * FROM pj_proyectos WHERE fase != 'cerrado' AND archivado = 0");
            $st->execute();
            $activos = $st->fetchAll(PDO::FETCH_ASSOC);
            foreach ($activos as $p) {
                $r = pj_salud_calcular($pdo, (int)$p['id']);
                if (!empty($r['salud']) && $r['salud'] !== $p['salud']) {
                    $pdo->prepare('UPDATE pj_proyectos SET salud = ? WHERE id = ?')
                        ->execute([$r['salud'], (int)$p['id']]);
                    $out['salud_actualizada']++;
                }
            }
        } catch (Throwable $e) {}

        // ── 6 · Generar la siguiente revisión según cadencia ────────────────
        try {
            $paso = ['semanal' => 7, 'quincenal' => 14, 'mensual' => 30];
            foreach ($activos as $p) {
                $prox = (string)($p['proxima_revision'] ?? '');
                if ($prox === '' || $prox >= $hoy) { continue; }
                // ¿ya hay una revisión programada futura?
                $st = $pdo->prepare(
                    "SELECT COUNT(*) FROM pj_revisiones WHERE proyecto_id = ? AND estado = 'programada' AND fecha >= ?"
                );
                $st->execute([(int)$p['id'], $hoy]);
                if ((int)$st->fetchColumn() > 0) { continue; }

                $dias = $paso[$p['cadencia_revision'] ?? 'quincenal'] ?? 14;
                $sig = new DateTime($prox);
                $guard = 0;
                do { $sig->modify('+' . $dias . ' days'); $guard++; }
                while ($sig->format('Y-m-d') < $hoy && $guard < 60);
                $fechaSig = $sig->format('Y-m-d');

                $responsable = (int)($p['decisor_user_id'] ?: $p['responsable_user_id']);
                $pdo->prepare(
                    "INSERT INTO pj_revisiones (proyecto_id, fecha, responsable_user_id, estado) VALUES (?,?,?, 'programada')"
                )->execute([(int)$p['id'], $fechaSig, $responsable ?: null]);
                $revId = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE pj_proyectos SET proxima_revision = ? WHERE id = ?')
                    ->execute([$fechaSig, (int)$p['id']]);
                $out['revisiones_creadas']++;

                // Evento en el calendario del core, si el módulo lo expone
                $tabla = null;
                if (function_exists('pj_core_event_create')) {
                    try {
                        $tabla = pj_core_event_create([
                            'title' => 'Revisión de proyecto: ' . $p['nombre'],
                            'start' => $fechaSig,
                            'type' => 'revision',
                            'client_id' => $p['client_id'] ?? null,
                            'user_id' => $responsable ?: null,
                            'url' => '?view=proyectos_detalle&id=' . (int)$p['id'] . '&tab=revisiones',
                        ]);
                    } catch (Throwable $e) { $tabla = null; }
                }
                if ($tabla && $responsable > 0) {
                    pj_notify($responsable, 'info',
                        'Revisión programada: ' . $p['nombre'],
                        'Próxima revisión de estado el ' . $fechaSig . ' (cadencia ' . ($p['cadencia_revision'] ?? 'quincenal') . ').',
                        '?view=proyectos_detalle&id=' . (int)$p['id'] . '&tab=revisiones',
                        'revision_evento:' . $revId);
                }
            }
        } catch (Throwable $e) {}

        pj_setting_set('jobs_last_run', $hoy);
    } catch (Throwable $e) { /* jamás romper la carga de página */ }
    return $out;
}
