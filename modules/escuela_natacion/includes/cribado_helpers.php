<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/cribado_helpers.php
// Utilidades propias de la vista «Pre-horario · Cribado» (views/cribado_playoff.php) y sus acciones
// cribado_*. Prefijo swim_cb_. No emiten salida. Dependen de includes/playoff.php.

declare(strict_types=1);

require_once __DIR__ . '/playoff.php';

if (!function_exists('swim_cb_cat_styles')) {
    /**
     * Colores de categoría del prototipo Gemini (fondo claro, texto oscuro, borde claro) por código.
     * Las categorías que no están en el prototipo se derivan de color_dot / color_text.
     * @return array<string, array{bg:string,text:string,border:string,dot:string,dark:string,label:string}>
     */
    function swim_cb_cat_styles(array $categories): array
    {
        static $proto = [
            'bebe' => ['#fdf4ff', '#a21caf', '#e879f9', '#d946ef', '#701a75'],
            'nino' => ['#eff6ff', '#1d4ed8', '#60a5fa', '#3b82f6', '#1e40af'],
            'adolescente' => ['#f0fdf4', '#15803d', '#4ade80', '#22c55e', '#166534'],
            'minigrupo' => ['#fff7ed', '#c2410c', '#fb923c', '#f97316', '#9a3412'],
            'adulto' => ['#f8fafc', '#334155', '#94a3b8', '#64748b', '#1e293b'],
            'tecnificacion' => ['#fefce8', '#854d0e', '#facc15', '#eab308', '#713f12'],
            'pruebas_acceso' => ['#fff1f2', '#9f1239', '#fda4af', '#f43f5e', '#9f1239'],
            'terapia' => ['#f0fdfa', '#0f766e', '#2dd4bf', '#14b8a6', '#115e59'],
            'embarazadas' => ['#faf5ff', '#6b21a8', '#c084fc', '#a855f7', '#581c87'],
        ];
        $out = [];
        foreach ($categories as $code => $cat) {
            $p = $proto[(string) $code] ?? null;
            $dot = (string) ($cat['color_dot'] ?? '#64748b') ?: '#64748b';
            $txt = (string) ($cat['color_text'] ?? '#334155') ?: '#334155';
            $out[(string) $code] = [
                'bg' => $p[0] ?? '#f1f5f9',
                'text' => $p[1] ?? $txt,
                'border' => $p[2] ?? $dot,
                'dot' => $p[3] ?? $dot,
                'dark' => $p[4] ?? $txt,
                'label' => (string) ($cat['label'] ?? $code),
            ];
        }
        return $out;
    }
}

if (!function_exists('swim_cb_experience_label')) {
    function swim_cb_experience_label(string $code): string
    {
        return [
            'sin_experiencia' => 'Sin experiencia',
            'iniciacion' => 'Iniciación',
            'intermedio' => 'Intermedio',
            'avanzado' => 'Avanzado',
        ][$code] ?? ($code !== '' ? ucfirst(str_replace('_', ' ', $code)) : '—');
    }
}

if (!function_exists('swim_cb_generic_cap')) {
    /** Cupo por franja de clase cuando el bloque está vacío: el mayor cupo entre las categorías del profesor. */
    function swim_cb_generic_cap(array $period, array $categories, array $specialties): int
    {
        $best = 0;
        $codes = $specialties !== [] ? $specialties : array_keys($categories);
        foreach ($codes as $code) {
            if (isset($categories[$code])) {
                $best = max($best, swim_slot_capacity($period, $categories, (string) $code));
            }
        }
        return $best > 0 ? $best : min(4, (int) $period['default_capacity']);
    }
}

if (!function_exists('swim_cb_room_for')) {
    /** Cuántos alumnos más de $cat caben en el bloque con estos recuentos (tope 99). */
    function swim_cb_room_for(array $period, array $categories, array $counts, string $cat, int $slotsAvailable): int
    {
        $k = 0;
        $probe = $counts;
        while ($k < 99 && swim_franja_fits($period, $categories, $probe, $cat, $slotsAvailable)) {
            $probe[$cat] = ($probe[$cat] ?? 0) + 1;
            $k++;
        }
        return $k;
    }
}

if (!function_exists('swim_cb_block_capacity')) {
    /**
     * Capacidad visible de un bloque (profesor × día × franja maestra) con las reglas del prototipo:
     * 1 clase por bloque, sin mezclar categorías y cupo = ratio de la categoría del bloque. La categoría del
     * bloque es la única que hay o, si ya hubiera mezcla heredada, la del primer alumno ($firstCategory).
     * Bloque vacío: el cupo genérico de las categorías del profesor.
     * @param array<string,int> $counts
     * @return array{capacity:int,full:bool,primary:?string}
     */
    function swim_cb_block_capacity(array $period, array $categories, array $counts, int $slotsAvailable, array $specialties = [], ?string $firstCategory = null): array
    {
        $counts = array_filter($counts, static fn($n) => (int) $n > 0);
        $total = array_sum($counts);
        $slots = max(1, $slotsAvailable);
        if ($total === 0) {
            return ['capacity' => $slots * swim_cb_generic_cap($period, $categories, $specialties), 'full' => false, 'primary' => null];
        }
        $primary = count($counts) === 1 ? (string) array_key_first($counts) : (($firstCategory !== null && isset($counts[$firstCategory])) ? $firstCategory : (string) array_key_first($counts));
        $capacity = $slots * swim_slot_capacity($period, $categories, $primary);
        // Coherente con swim_franja_fits: cabe otro de $primary solo si no hay otras categorías y queda cupo.
        $full = !swim_franja_fits($period, $categories, $counts, $primary, $slots);
        return ['capacity' => $capacity, 'full' => $full, 'primary' => $primary];
    }
}

if (!function_exists('swim_cb_block_counts')) {
    /**
     * Recuento por categoría de un bloque del cribado, excluyendo opcionalmente a un alumno.
     * @return array<string,int>
     */
    function swim_cb_block_counts(PDO $pdo, int $periodId, int $teacherId, string $day, string $franja, int $excludeStudentId = 0): array
    {
        $st = $pdo->prepare('SELECT s.category, COUNT(*) AS n FROM mod_swim_cribado_assignments a INNER JOIN mod_swim_students s ON s.id = a.student_id WHERE a.period_id = :p AND a.teacher_user_id = :t AND a.day = :d AND a.franja = :f AND a.student_id <> :x GROUP BY s.category');
        $st->execute([':p' => $periodId, ':t' => $teacherId, ':d' => $day, ':f' => $franja, ':x' => $excludeStudentId]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(string) $row['category']] = (int) $row['n'];
        }
        return $out;
    }
}

if (!function_exists('swim_cb_franja_visible')) {
    /** ¿La franja maestra cae dentro de la disponibilidad del profesor ese día? (misma tolerancia que el motor: ±60 min) */
    function swim_cb_franja_visible(array $franja, array $dayCfg): bool
    {
        $fStart = swim_minutes((string) $franja['hora']);
        $fEnd = swim_minutes((string) $franja['fin']);
        return $fStart >= swim_minutes((string) $dayCfg['start_time']) - 60 && $fEnd <= swim_minutes((string) $dayCfg['end_time']) + 60;
    }
}

if (!function_exists('swim_cb_is_morning')) {
    function swim_cb_is_morning(string $hora): bool
    {
        return swim_minutes($hora) < 14 * 60;
    }
}

if (!function_exists('swim_cb_period_from_post')) {
    /** Periodo indicado en POST (period_id obligatorio). */
    function swim_cb_period_from_post(PDO $pdo): ?array
    {
        $id = (int) ($_POST['period_id'] ?? 0);
        return $id > 0 ? swim_period($pdo, $id) : null;
    }
}

if (!function_exists('swim_cb_teacher')) {
    /** Profesor del periodo (formato swim_period_teachers) o null. */
    function swim_cb_teacher(PDO $pdo, int $periodId, int $userId): ?array
    {
        foreach (swim_period_teachers($pdo, $periodId) as $t) {
            if ($t['user_id'] === $userId) {
                return $t;
            }
        }
        return null;
    }
}

if (!function_exists('swim_cb_issue_key')) {
    /** Firma estable de una incidencia de la auditoría (code|day|franja|teacher|slot). */
    function swim_cb_issue_key(array $issue): string
    {
        $franja = (string) ($issue['franja'] ?? '');
        return strtoupper((string) ($issue['code'] ?? '')) . '|' . (string) ($issue['day'] ?? '') . '|' . (swim_valid_time($franja) ?? $franja)
            . '|' . (int) ($issue['teacher_user_id'] ?? 0) . '|' . (int) ($issue['slot_id'] ?? 0);
    }
}

if (!function_exists('swim_cb_audit_safe')) {
    /**
     * Auditoría del cribado sin lanzar (la migración 000008 puede no estar aplicada). Añade 'key' a cada incidencia.
     * @return list<array<string,mixed>>
     */
    function swim_cb_audit_safe(PDO $pdo, array $period): array
    {
        try {
            $issues = swim_cribado_audit($pdo, $period);
        } catch (Throwable $e) {
            error_log('escuela_natacion cribado auditoría: ' . $e->getMessage());
            return [];
        }
        foreach ($issues as &$i) {
            $i['key'] = swim_cb_issue_key($i);
        }
        unset($i);
        return $issues;
    }
}

if (!function_exists('swim_cb_issue_public')) {
    /** Incidencia para el cliente: sin alumnos (el servidor los recalcula siempre). */
    function swim_cb_issue_public(array $issue): array
    {
        return [
            'key' => (string) ($issue['key'] ?? swim_cb_issue_key($issue)),
            'code' => (string) $issue['code'],
            'severity' => (string) $issue['severity'],
            'message' => (string) $issue['message'],
            'day' => (string) $issue['day'],
            'franja' => (string) $issue['franja'],
            'teacher_user_id' => (int) $issue['teacher_user_id'],
            'slot_id' => $issue['slot_id'] !== null ? (int) $issue['slot_id'] : null,
            'students' => count($issue['student_ids'] ?? []),
            'fixable' => (bool) $issue['fixable'],
        ];
    }
}

if (!function_exists('swim_cb_source_label')) {
    /** Origen de la inscripción (period_students.source) como en el pre-horario de Vercel: «Archivo .CSV», «Playoff»… */
    function swim_cb_source_label(string $source): string
    {
        $source = strtolower(trim($source));
        if (str_starts_with($source, 'import_')) {
            return 'Archivo .' . strtoupper(substr($source, 7));
        }
        return [
            'import' => 'Archivo importado',
            'playoff' => 'DB',
            'manual' => 'Alta manual',
            'inscripcion' => 'Inscripción web',
            'web' => 'Inscripción web',
        ][$source] ?? ($source !== '' ? ucfirst($source) : 'Alta manual');
    }
}

if (!function_exists('swim_cb_row_has_value')) {
    /**
     * ¿La fila importada trae un valor no vacío en alguna columna cuyo nombre contiene uno de los alias?
     * (misma normalización que swim_map_student_row). Sirve para aplicar los valores por defecto del prototipo.
     */
    function swim_cb_row_has_value(array $row, array $aliases): bool
    {
        foreach ($row as $header => $value) {
            if (trim((string) $value) === '') {
                continue;
            }
            $h = strtr(mb_strtolower(trim((string) $header), 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', '_' => ' ']);
            foreach ($aliases as $alias) {
                if (str_contains($h, $alias)) {
                    return true;
                }
            }
        }
        return false;
    }
}
