<?php
/**
 * Grupo Huerta · Puente de SOLO LECTURA entre el fork de reformas (hue_*) y el
 * FICHADOR DEL CORE (tablas time_clock_*), vía includes/tec_fichador.php.
 *
 * El módulo ya no guarda fichajes propios (la tabla hue_fichajes desapareció):
 *  - las horas trabajadas de un trabajador se leen del fichador del core por su
 *    user_id (hue_trabajadores.user_id; si falta, el enlace inverso
 *    tec_tecnicos.trabajador_id → tec_tecnicos.user_id);
 *  - las horas imputadas a obra salen de los PARTES diarios validados
 *    (hue_partes), que son los que generan el coste de mano de obra.
 * Nunca escribe en time_clock_*.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/tec_fichador.php';

if (!function_exists('hue_fichador_activo')) {
    /** ¿Existe el fichador del core (tablas time_clock_*)? */
    function hue_fichador_activo(?PDO $pdo = null): bool {
        $pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
        return $pdo instanceof PDO && tec_fichador_activo($pdo);
    }
}

if (!function_exists('hue_trabajadores_user_ids')) {
    /**
     * [trabajador_id => user_id] de los trabajadores pedidos (o de todos si
     * $trabIds está vacío). Solo devuelve los que tienen enlace con un usuario.
     */
    function hue_trabajadores_user_ids(PDO $pdo, array $trabIds = []): array {
        $trabIds = array_values(array_unique(array_filter(array_map('intval', $trabIds))));
        $out = [];
        try {
            $sql = 'SELECT id, user_id FROM hue_trabajadores';
            $p = [];
            if ($trabIds) {
                $sql .= ' WHERE id IN (' . implode(',', array_fill(0, count($trabIds), '?')) . ')';
                $p = $trabIds;
            }
            $st = $pdo->prepare($sql);
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if ((int)$r['user_id'] > 0) $out[(int)$r['id']] = (int)$r['user_id'];
            }
        } catch (Throwable $e) { /* sin tabla: sin enlaces */ }
        // Enlace inverso desde la ficha operativa del técnico
        try {
            $sql = 'SELECT trabajador_id, user_id FROM tec_tecnicos WHERE trabajador_id IS NOT NULL AND user_id IS NOT NULL';
            foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $t = (int)$r['trabajador_id'];
                if ($t > 0 && !isset($out[$t]) && (!$trabIds || in_array($t, $trabIds, true)) && (int)$r['user_id'] > 0) {
                    $out[$t] = (int)$r['user_id'];
                }
            }
        } catch (Throwable $e) { /* tec_tecnicos aún no instalada */ }
        return $out;
    }
}

if (!function_exists('hue_fichador_horas')) {
    /**
     * Horas fichadas en el fichador del core por trabajador y día.
     * Usa time_clock_daily_summary y, para los días sin resumen consolidado
     * (p. ej. hoy), las calcula desde las entradas in/out.
     *
     * @return array<int, array<string, float>> [trabajador_id][Y-m-d] => horas
     */
    function hue_fichador_horas(PDO $pdo, array $trabIds, string $desde, string $hasta): array {
        $map = hue_trabajadores_user_ids($pdo, $trabIds);
        if (!$map || !hue_fichador_activo($pdo)) return [];
        $users = array_values($map);
        $res = tec_fichador_resumen($pdo, $users, $desde, $hasta);
        $crudo = tec_fichador_minutos_desde_entradas($pdo, $users, $desde, $hasta);
        $out = [];
        foreach ($map as $trab => $uid) {
            foreach ($res[$uid] ?? [] as $dia => $m) {
                $out[$trab][$dia] = round(((int)$m['worked']) / 60, 2);
            }
            foreach ($crudo[$uid] ?? [] as $dia => $min) {
                if (!isset($out[$trab][$dia])) $out[$trab][$dia] = round(((int)$min) / 60, 2);
            }
        }
        return $out;
    }
}

if (!function_exists('hue_fichador_total')) {
    /** Total de horas fichadas por trabajador en el rango: [trabajador_id => horas]. */
    function hue_fichador_total(PDO $pdo, array $trabIds, string $desde, string $hasta): array {
        $out = [];
        foreach (hue_fichador_horas($pdo, $trabIds, $desde, $hasta) as $t => $dias) {
            $out[$t] = round(array_sum($dias), 2);
        }
        return $out;
    }
}

if (!function_exists('hue_fichador_vista_url')) {
    /** Enlace a la pantalla del fichador del core. */
    function hue_fichador_vista_url(?PDO $pdo = null): string {
        $pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
        try {
            return $pdo instanceof PDO ? tec_fichador_url($pdo) : 'router.php?view=fichador_panel';
        } catch (Throwable $e) {
            return 'router.php?view=fichador_panel';
        }
    }
}
