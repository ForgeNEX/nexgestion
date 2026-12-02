<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/finanzas_helpers.php
// Utilidades de la vista «Finanzas» (natacion_finanzas) sobre mod_swim_payments.
// «Atrasado» no se guarda: es un cargo 'pendiente' con due_date < hoy.

declare(strict_types=1);

if (!function_exists('swim_fin_months')) {
    /** @return array<int,string> número de mes => nombre en español */
    function swim_fin_months(): array
    {
        return [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
            7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];
    }
}

if (!function_exists('swim_fin_valid_month')) {
    /** 'YYYY-MM' válido o null. */
    function swim_fin_valid_month(?string $month): ?string
    {
        $month = trim((string) $month);
        if (!preg_match('/^(\d{4})-(\d{2})$/', $month, $m)) {
            return null;
        }
        $y = (int) $m[1];
        $mo = (int) $m[2];
        return ($y >= 2000 && $y <= 2100 && $mo >= 1 && $mo <= 12) ? sprintf('%04d-%02d', $y, $mo) : null;
    }
}

if (!function_exists('swim_fin_month_label')) {
    /** '2026-10' => 'Octubre 2026' */
    function swim_fin_month_label(string $month): string
    {
        $y = (int) substr($month, 0, 4);
        $m = (int) substr($month, 5, 2);
        return (swim_fin_months()[$m] ?? $month) . ' ' . $y;
    }
}

if (!function_exists('swim_fin_concept')) {
    function swim_fin_concept(string $month): string
    {
        return 'Mensualidad ' . swim_fin_month_label($month);
    }
}

if (!function_exists('swim_fin_eur')) {
    /** Céntimos => '1.940 €' (con decimales solo si los hay: '65,50 €'). */
    function swim_fin_eur(int $cents): string
    {
        $dec = ($cents % 100) !== 0 ? 2 : 0;
        return number_format($cents / 100, $dec, ',', '.') . ' €';
    }
}

if (!function_exists('swim_fin_parse_euros')) {
    /** '65', '65,50', '65.5', '1.250,00' => céntimos, o null si no es un importe válido. */
    function swim_fin_parse_euros(mixed $raw): ?int
    {
        $s = str_replace([' ', '€', "\u{00A0}"], '', trim((string) $raw));
        if ($s === '') {
            return null;
        }
        if (str_contains($s, ',')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        }
        if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $s)) {
            return null;
        }
        return (int) round(((float) $s) * 100);
    }
}

if (!function_exists('swim_fin_date_label')) {
    /** '2026-10-05' => '05 oct 2026' (día en 2 dígitos, como toLocaleDateString es-ES con day '2-digit') */
    function swim_fin_date_label(?string $date): string
    {
        $date = substr((string) $date, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return '';
        }
        $short = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        return substr($date, 8, 2) . ' ' . $short[(int) substr($date, 5, 2)] . ' ' . substr($date, 0, 4);
    }
}

if (!function_exists('swim_fin_methods')) {
    /** @return array<string,string> */
    function swim_fin_methods(): array
    {
        return ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'bizum' => 'Bizum'];
    }
}

if (!function_exists('swim_fin_statuses')) {
    /** Estados guardados. @return array<string,string> */
    function swim_fin_statuses(): array
    {
        return ['pendiente' => 'Pendiente', 'pagado' => 'Pagado', 'validacion' => 'Validación', 'anulado' => 'Anulado'];
    }
}

if (!function_exists('swim_fin_effective_status')) {
    /** Estado mostrado: 'atrasado' si está pendiente y vencido. */
    function swim_fin_effective_status(string $status, string $dueDate, ?string $today = null): string
    {
        $today ??= date('Y-m-d');
        return ($status === 'pendiente' && substr($dueDate, 0, 10) < $today) ? 'atrasado' : $status;
    }
}

if (!function_exists('swim_fin_sync_student')) {
    /**
     * Sincroniza mod_swim_students.payment_status con sus cargos:
     * fallido si tiene algo atrasado, pendiente si le queda algo pendiente,
     * validacion si solo le queda algo en validación y pagado si no le queda nada.
     */
    function swim_fin_sync_student(PDO $pdo, int $studentId, ?string $today = null): string
    {
        $today ??= date('Y-m-d');
        $st = $pdo->prepare("SELECT status, due_date FROM mod_swim_payments WHERE student_id = :s AND status IN ('pendiente','validacion')");
        $st->execute([':s' => $studentId]);
        $late = false;
        $pending = false;
        $validation = false;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if ((string) $row['status'] === 'validacion') {
                $validation = true;
            } elseif (substr((string) $row['due_date'], 0, 10) < $today) {
                $late = true;
            } else {
                $pending = true;
            }
        }
        $new = $late ? 'fallido' : ($pending ? 'pendiente' : ($validation ? 'validacion' : 'pagado'));
        $up = $pdo->prepare('UPDATE mod_swim_students SET payment_status = :ps, updated_at = :u WHERE id = :id');
        $up->execute([':ps' => $new, ':u' => date('Y-m-d H:i:s'), ':id' => $studentId]);
        return $new;
    }
}

if (!function_exists('swim_fin_ready')) {
    /** ¿Existe mod_swim_payments (migración 000007)? */
    function swim_fin_ready(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT 1 FROM mod_swim_payments WHERE 1 = 0');
            return true;
        } catch (Throwable) {
            return false;
        }
    }
}

if (!function_exists('swim_fin_icon')) {
    /** Iconos de la pantalla Finanzas que no están en el kit (trazos Lucide). */
    function swim_fin_icon(string $name, string $class = 'swim-ico'): string
    {
        static $paths = [
            'alert-circle' => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/>',
            'dollar' => '<path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
            'trending-up' => '<path d="m22 7-8.5 8.5-5-5L2 17"/><path d="M16 7h6v6"/>',
            'check-circle' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/>',
            'more' => '<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>',
            'hourglass' => '<path d="M5 22h14M5 2h14M17 22v-4.17a2 2 0 0 0-.59-1.42L12 12l-4.41 4.41A2 2 0 0 0 7 17.83V22M7 2v4.17a2 2 0 0 0 .59 1.42L12 12l4.41-4.41A2 2 0 0 0 17 6.17V2"/>',
            'ban' => '<circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/>',
        ];
        $body = $paths[$name] ?? $paths['alert-circle'];
        return '<svg class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
    }
}
