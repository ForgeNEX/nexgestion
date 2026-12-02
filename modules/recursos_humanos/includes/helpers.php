<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// ── Primitivas de piel del core (helpers.php del core, cargado por router.php) ──
// Fuera del core (harness de preview) no existen: estos shims reproducen la piel
// legacy de la suite para que las vistas rendericen igual. En producción NO se
// ejecutan: gana la primitiva real (modules/STACK_CORE_UI.md, «Primitivas de piel»).
if (!function_exists('ui_button_classes')) {
    function ui_button_classes(string $variant = 'secondary', string $size = 'md', bool $iconOnly = false): string {
        $base = 'inline-flex items-center gap-1.5 rounded-lg border font-semibold transition-colors';
        $sz = $iconOnly ? ($size === 'sm' ? 'p-1.5' : 'p-2') : ($size === 'sm' ? 'px-3 py-1.5 text-[12.5px]' : 'px-3.5 py-2 text-[13px]');
        $v = match ($variant) {
            'primary' => 'bg-slate-900 text-white hover:bg-slate-700 border-slate-900',
            'danger'  => 'bg-red-600 text-white hover:bg-red-500 border-red-600',
            'ghost'   => 'border-transparent text-secondary hover:bg-slate-100 hover:text-primary',
            default   => 'bg-surface text-primary hover:bg-slate-50 border-slate-300',
        };
        return "$base $sz $v";
    }
}
if (!function_exists('ui_field_classes')) {
    function ui_field_classes(string $variant = 'text', string $size = 'md', string $width = 'block', string $family = 'body'): string {
        if ($variant === 'choice') return 'w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-200';
        $base = 'rounded-lg border border-slate-300 bg-white focus:outline-hidden focus:ring-2 focus:ring-indigo-100 focus:border-indigo-400 transition-shadow disabled:bg-slate-50 disabled:text-slate-400';
        $sz = $size === 'sm' ? 'px-2.5 py-1.5 text-[13px]' : 'px-3 py-2 text-[13px]';
        return $base . ' ' . $sz . ($width === 'auto' ? '' : ' w-full') . ($family === 'mono' ? ' font-mono' : ' font-sans');
    }
}
if (!function_exists('ui_field_label_classes')) {
    function ui_field_label_classes(string $size = 'md'): string {
        return 'block text-[11.5px] font-semibold text-slate-600 normal-case tracking-normal ' . ($size === 'sm' ? 'mb-0.5' : 'mb-1');
    }
}
if (!function_exists('ui_field_help_classes')) {
    function ui_field_help_classes(string $size = 'md'): string {
        return 'text-[11px] text-slate-400 ' . ($size === 'sm' ? 'mt-0.5' : 'mt-1');
    }
}
if (!function_exists('ui_badge_classes')) {
    function ui_badge_classes(string $tone = 'neutral', string $variant = 'soft', string $size = 'sm'): string {
        $t = match ($tone) {
            'success' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'info'    => 'bg-blue-50 text-blue-700 border-blue-200',
            'warning' => 'bg-amber-50 text-amber-700 border-amber-300',
            'danger'  => 'bg-red-50 text-red-700 border-red-200',
            'special' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            default   => 'bg-slate-100 text-slate-600 border-slate-200',
        };
        $sz = $size === 'xs' ? 'px-1.5 py-0.5 text-[10px]' : 'px-2 py-0.5 text-[11px]';
        return "inline-flex items-center gap-1 rounded-full border font-semibold whitespace-nowrap $sz $t";
    }
}
if (!function_exists('ui_render_badge')) {
    function ui_render_badge(string $label, string $tone = 'neutral', string $variant = 'soft', string $size = 'sm'): string {
        return '<span class="' . s(ui_badge_classes($tone, $variant, $size)) . '">' . s($label) . '</span>';
    }
}
if (!function_exists('ui_selectable_classes')) {
    function ui_selectable_classes(string $shape = 'chip'): string { return 'ui-selectable ui-selectable--' . preg_replace('/[^a-z]/', '', $shape); }
}
if (!function_exists('ui_selected_attribute')) {
    function ui_selected_attribute(bool $activo, string $modo = 'selected'): string {
        return match ($modo) {
            'pressed' => 'aria-pressed="' . ($activo ? 'true' : 'false') . '"',
            'current' => $activo ? 'aria-current="page"' : '',
            'data'    => $activo ? 'data-selected="1"' : '',
            default   => 'aria-selected="' . ($activo ? 'true' : 'false') . '"',
        };
    }
}

// modules/recursos_humanos/includes/helpers.php - Helpers compartidos del módulo RRHH.
// Vistas y acciones lo cargan con require_once. NO crea esquema: todo el DDL
// vive en db/install.*.sql (regla del harness).

// ── Catálogos ───────────────────────────────────────────────────────────────

function rrhh_tipos_contrato(): array {
    return [
        'indefinido' => 'Indefinido',
        'temporal'   => 'Temporal',
        'practicas'  => 'Prácticas',
        'freelance'  => 'Freelance / autónomo',
        'otro'       => 'Otro',
    ];
}

function rrhh_estados_empleado(): array {
    return ['activo' => 'Activo', 'baja' => 'De baja', 'inactivo' => 'Inactivo'];
}

function rrhh_tipos_ausencia(): array {
    return [
        'vacaciones'      => 'Vacaciones',
        'baja_medica'     => 'Baja médica',
        'permiso'         => 'Permiso',
        'asuntos_propios' => 'Asuntos propios',
        'otro'            => 'Otro',
    ];
}

function rrhh_estados_ausencia(): array {
    return ['pendiente' => 'Pendiente', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada'];
}

function rrhh_tipos_documento(): array {
    return [
        'dni'         => 'DNI / NIE',
        'contrato'    => 'Contrato',
        'nomina'      => 'Nómina',
        'certificado' => 'Certificación',
        'otro'        => 'Otro',
    ];
}

// Mapa tipo de ausencia RRHH → absence_type del módulo fichador
function rrhh_tipo_a_fichador(string $tipo): string {
    return [
        'vacaciones'      => 'vacation',
        'baja_medica'     => 'sick_leave',
        'permiso'         => 'personal_leave',
        'asuntos_propios' => 'personal_leave',
        'otro'            => 'other',
    ][$tipo] ?? 'other';
}

// ── Usuario actual (preview + producción) ───────────────────────────────────

function rrhh_current_user(PDO $pdo): array {
    if (!empty($GLOBALS['current_user']) && is_array($GLOBALS['current_user'])) {
        $u = $GLOBALS['current_user'];
        return ['id' => (int)($u['id'] ?? 1), 'name' => (string)($u['name'] ?? $u['nombre'] ?? 'Usuario')];
    }
    try {
        $row = $pdo->query('SELECT id, name FROM users ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        if ($row) return ['id' => (int)$row['id'], 'name' => (string)$row['name']];
    } catch (Throwable $e) { /* sin tabla users */ }
    return ['id' => 1, 'name' => 'Admin'];
}

// ── Settings ────────────────────────────────────────────────────────────────

function rrhh_setting_get(PDO $pdo, string $clave, ?string $default = null): ?string {
    $st = $pdo->prepare('SELECT valor FROM rrhh_settings WHERE clave = ?');
    $st->execute([$clave]);
    $v = $st->fetchColumn();
    return ($v === false || $v === null) ? $default : (string)$v;
}

function rrhh_setting_set(PDO $pdo, string $clave, string $valor): void {
    $st = $pdo->prepare('SELECT COUNT(*) FROM rrhh_settings WHERE clave = ?');
    $st->execute([$clave]);
    if ((int)$st->fetchColumn() > 0) {
        $pdo->prepare('UPDATE rrhh_settings SET valor = ?, updated_at = CURRENT_TIMESTAMP WHERE clave = ?')->execute([$valor, $clave]);
    } else {
        $pdo->prepare('INSERT INTO rrhh_settings (clave, valor) VALUES (?, ?)')->execute([$clave, $valor]);
    }
}

// ── Días laborables y saldo de vacaciones ───────────────────────────────────

/** Días laborables entre dos fechas inclusive (excluye sáb/dom y rrhh_festivos). */
function rrhh_dias_laborables(PDO $pdo, string $inicio, string $fin): int {
    $ini = strtotime($inicio . ' 12:00:00');
    $end = strtotime($fin . ' 12:00:00');
    if ($ini === false || $end === false || $end < $ini) return 0;
    $festivos = [];
    try {
        $st = $pdo->prepare('SELECT fecha FROM rrhh_festivos WHERE fecha BETWEEN ? AND ?');
        $st->execute([date('Y-m-d', $ini), date('Y-m-d', $end)]);
        $festivos = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) { /* tabla ausente */ }
    $dias = 0;
    for ($t = $ini; $t <= $end; $t += 86400) {
        $dow = (int)date('N', $t); // 6=sáb 7=dom
        if ($dow >= 6) continue;
        if (isset($festivos[date('Y-m-d', $t)])) continue;
        $dias++;
    }
    return $dias;
}

/** Saldo de vacaciones del año: [total, usados (aprobadas tipo vacaciones), pendientes, restantes]. */
function rrhh_balance_vacaciones(PDO $pdo, array $empleado, ?int $anio = null): array {
    $anio = $anio ?: (int)date('Y');
    $total = $empleado['dias_vacaciones_anuales'] !== null && $empleado['dias_vacaciones_anuales'] !== ''
        ? (int)$empleado['dias_vacaciones_anuales']
        : (int)rrhh_setting_get($pdo, 'dias_vacaciones_default', '23');
    $st = $pdo->prepare("SELECT estado, COALESCE(SUM(dias_solicitados),0) AS d FROM rrhh_ausencias
        WHERE empleado_id = ? AND tipo = 'vacaciones' AND estado IN ('aprobada','pendiente')
          AND substr(fecha_inicio,1,4) = ? GROUP BY estado");
    $st->execute([(int)$empleado['id'], (string)$anio]);
    $usados = 0.0; $pendientes = 0.0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ($r['estado'] === 'aprobada') $usados = (float)$r['d'];
        if ($r['estado'] === 'pendiente') $pendientes = (float)$r['d'];
    }
    return ['total' => $total, 'usados' => $usados, 'pendientes' => $pendientes, 'restantes' => $total - $usados];
}

// ── Auditoría de cambios ────────────────────────────────────────────────────

function rrhh_audit(PDO $pdo, int $empleadoId, string $campo, $antes, $despues, string $usuario): void {
    $a = $antes === null ? null : (string)$antes;
    $d = $despues === null ? null : (string)$despues;
    if ($a === $d) return;
    $pdo->prepare('INSERT INTO rrhh_audit_log (empleado_id, campo, valor_anterior, valor_nuevo, usuario) VALUES (?,?,?,?,?)')
        ->execute([$empleadoId, $campo, $a, $d, $usuario]);
}

/** Compara fila vieja/nueva y audita todos los campos cambiados. */
function rrhh_audit_diff(PDO $pdo, int $empleadoId, array $antes, array $despues, string $usuario): void {
    foreach ($despues as $campo => $valor) {
        if (!array_key_exists($campo, $antes)) continue;
        if (in_array($campo, ['updated_at', 'created_at'], true)) continue;
        rrhh_audit($pdo, $empleadoId, $campo, $antes[$campo], $valor, $usuario);
    }
}

// ── Integración con el módulo Fichador ──────────────────────────────────────

function rrhh_fichador_activo(PDO $pdo): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    if (function_exists('core_module_active') && !core_module_active('fichador')) return $ok = false;
    try { $pdo->query('SELECT 1 FROM time_clock_entries LIMIT 1'); return $ok = true; }
    catch (Throwable $e) { return $ok = false; }
}

/**
 * El fichador crea time_clock_absences vía fichador_ensure_schema() (llamada
 * desde sus propias vistas/acciones), NO desde su db/install.sqlite.sql. Si
 * RRHH sincroniza antes de que el fichador haya corrido, la tabla puede no
 * existir todavía: la aseguramos aquí de forma defensiva y no fatal.
 */
function rrhh_fichador_ensure_absences_table(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $schemaFile = dirname(__DIR__, 3) . '/src/Fichador/actions/_schema.php';
    if (is_file($schemaFile)) {
        try {
            require_once $schemaFile;
            if (function_exists('fichador_ensure_schema')) fichador_ensure_schema($pdo);
        } catch (Throwable $e) { /* fichador no disponible: se degrada en rrhh_fichador_activo */ }
    }
}

/**
 * Sincroniza una ausencia RRHH con time_clock_absences del fichador.
 * - aprobada  → crea/actualiza fila espejo con status 'approved' (esos días no
 *   cuentan como falta de fichaje ni disparan alerta de ausencia injustificada);
 * - rechazada → si había espejo, lo marca 'rejected';
 * - eliminada ($borrar=true) → borra la fila espejo.
 * Devuelve el id espejo (o null). Requiere empleado con user_id y fichador activo.
 */
function rrhh_sync_ausencia_fichador(PDO $pdo, array $ausencia, array $empleado, string $revisor, bool $borrar = false): ?int {
    if (!rrhh_fichador_activo($pdo)) return null;
    $userId = (int)($empleado['user_id'] ?? 0);
    if ($userId <= 0) return null;
    rrhh_fichador_ensure_absences_table($pdo);
    $espejo = (int)($ausencia['fichador_absence_id'] ?? 0);

    if ($borrar) {
        if ($espejo > 0) $pdo->prepare('DELETE FROM time_clock_absences WHERE id = ?')->execute([$espejo]);
        return null;
    }

    $statusMap = ['aprobada' => 'approved', 'rechazada' => 'rejected', 'pendiente' => 'pending'];
    $status = $statusMap[$ausencia['estado']] ?? 'pending';
    $notas = trim('RRHH #' . (int)$ausencia['id'] . ' · ' . (string)($ausencia['motivo'] ?? ''));

    if ($espejo > 0) {
        $pdo->prepare('UPDATE time_clock_absences SET absence_type = ?, start_date = ?, end_date = ?, notes = ?, status = ?, reviewed_by = NULL, reviewed_at = CURRENT_TIMESTAMP, review_notes = ? WHERE id = ?')
            ->execute([
                rrhh_tipo_a_fichador((string)$ausencia['tipo']),
                (string)$ausencia['fecha_inicio'], (string)$ausencia['fecha_fin'],
                $notas, $status, 'Revisado en RRHH por ' . $revisor, $espejo,
            ]);
        return $espejo;
    }
    if ($status === 'pending') return null; // solo se proyectan revisadas
    $pdo->prepare('INSERT INTO time_clock_absences (user_id, absence_type, start_date, end_date, notes, status, reviewed_at, review_notes) VALUES (?,?,?,?,?,?,CURRENT_TIMESTAMP,?)')
        ->execute([
            $userId, rrhh_tipo_a_fichador((string)$ausencia['tipo']),
            (string)$ausencia['fecha_inicio'], (string)$ausencia['fecha_fin'],
            $notas, $status, 'Revisado en RRHH por ' . $revisor,
        ]);
    $nuevo = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE rrhh_ausencias SET fichador_absence_id = ? WHERE id = ?')->execute([$nuevo, (int)$ausencia['id']]);
    return $nuevo;
}

/** Minutos trabajados/extra por mes del fichador para un user_id (o todos con null). */
function rrhh_fichador_resumen_mensual(PDO $pdo, ?int $userId, string $desde, string $hasta): array {
    if (!rrhh_fichador_activo($pdo)) return [];
    $sql = "SELECT substr(work_date,1,7) AS mes,
                   SUM(worked_minutes) AS worked, SUM(extra_minutes) AS extra, SUM(late_minutes) AS late
            FROM time_clock_daily_summary WHERE work_date BETWEEN :d AND :h";
    $params = [':d' => $desde, ':h' => $hasta];
    if ($userId !== null) { $sql .= ' AND user_id = :u'; $params[':u'] = $userId; }
    $sql .= ' GROUP BY substr(work_date,1,7) ORDER BY mes';
    try {
        $st = $pdo->prepare($sql); $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

// ── Subida y servicio de ficheros ───────────────────────────────────────────

function rrhh_storage_dir(): string {
    return app_module_upload_dir('recursos_humanos', 'uploads');
}

/**
 * Guarda un fichero subido ($_FILES[$field]) en storage/uploads/<subdir>.
 * Devuelve ['ok'=>true,'path'=>rel,'mime'=>..,'size'=>..,'name'=>original] o ['ok'=>false,'error'=>..].
 */
function rrhh_upload_store(string $field, string $subdir, array $allowedExt, int $maxBytes = 10485760): array {
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'no_file'];
    }
    $f = $_FILES[$field];
    if ((int)$f['error'] !== UPLOAD_ERR_OK) return ['ok' => false, 'error' => 'Error de subida (código ' . (int)$f['error'] . ').'];
    if ((int)$f['size'] > $maxBytes) return ['ok' => false, 'error' => 'El fichero supera el tamaño máximo (' . round($maxBytes / 1048576) . ' MB).'];
    $ext = strtolower((string)pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return ['ok' => false, 'error' => 'Extensión no permitida (.' . $ext . '). Permitidas: ' . implode(', ', $allowedExt) . '.'];
    }
    $dir = rrhh_storage_dir() . '/' . trim($subdir, '/');
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $base = preg_replace('/[^a-z0-9_-]+/i', '_', (string)pathinfo((string)$f['name'], PATHINFO_FILENAME));
    $rel = trim($subdir, '/') . '/' . date('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '_' . substr($base, 0, 60) . '.' . $ext;
    $dest = rrhh_storage_dir() . '/' . $rel;
    $moved = is_uploaded_file((string)$f['tmp_name']) ? move_uploaded_file((string)$f['tmp_name'], $dest) : @rename((string)$f['tmp_name'], $dest);
    if (!$moved) return ['ok' => false, 'error' => 'No se pudo guardar el fichero.'];
    return ['ok' => true, 'path' => $rel, 'mime' => (string)($f['type'] ?? ''), 'size' => (int)$f['size'], 'name' => (string)$f['name']];
}

/** Borra un fichero de storage/uploads validando que el path relativo no escapa. */
function rrhh_upload_delete(?string $rel): void {
    $rel = trim((string)$rel);
    if ($rel === '' || str_contains($rel, '..')) return;
    $abs = rrhh_storage_dir() . '/' . $rel;
    if (is_file($abs)) @unlink($abs);
}

/** URL staff para servir un fichero del módulo (foto o documento). */
function rrhh_file_url(string $rel): string {
    return 'router.php?view=rrhh_empleado_detalle&action=rrhh_file&path=' . rawurlencode($rel);
}

// ── Exportaciones (CSV / Excel / PDF-print) ─────────────────────────────────

/**
 * Emite una exportación y NO devuelve: el caller debe hacer `exit` (o `return;`
 * tras llamarla) para respetar el contrato de acciones del core.
 * $formato: csv | xls | pdf  ·  $rows: array de arrays alineados con $headers.
 */
function rrhh_export_emit(string $filename, string $formato, array $headers, array $rows, string $titulo = ''): void {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    if ($formato === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        echo "\xEF\xBB\xBF"; // BOM para Excel
        $out = fopen('php://output', 'w');
        fputcsv($out, $headers, ';');
        foreach ($rows as $r) fputcsv($out, $r, ';');
        fclose($out);
        return;
    }
    $esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $tabla = '<table border="1" cellspacing="0" cellpadding="4"><thead><tr>';
    foreach ($headers as $h) $tabla .= '<th style="background:#0f172a;color:#fff;text-align:left">' . $esc($h) . '</th>';
    $tabla .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $tabla .= '<tr>';
        foreach ($r as $c) $tabla .= '<td>' . $esc($c) . '</td>';
        $tabla .= '</tr>';
    }
    $tabla .= '</tbody></table>';
    if ($formato === 'xls') {
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
        echo "\xEF\xBB\xBF" . '<html><head><meta charset="utf-8"></head><body>' . $tabla . '</body></html>';
        return;
    }
    // pdf → HTML imprimible (window.print) en pestaña nueva
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>' . $esc($titulo ?: $filename) . '</title>'
        . '<style>body{font-family:Inter,system-ui,sans-serif;font-size:12px;margin:24px;color:#0f172a}h1{font-size:18px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #cbd5e1;padding:5px 7px;font-size:11px}th{background:#0f172a;color:#fff;text-align:left}@media print{button{display:none}}</style></head><body>'
        . '<button onclick="window.print()" style="padding:8px 14px;margin-bottom:14px;border:1px solid #cbd5e1;border-radius:8px;background:#0f172a;color:#fff;cursor:pointer">Imprimir / Guardar PDF</button>'
        . '<h1>' . $esc($titulo ?: $filename) . '</h1>'
        . '<p style="color:#64748b">Generado el ' . date('d/m/Y H:i') . ' · NEXGESTION · Recursos Humanos</p>'
        . $tabla . '</body></html>';
}

/** Resuelve el rango de fechas [desde, hasta] de un formulario de exportación (mes|anio|rango|filtrado). */
function rrhh_export_periodo(array $in): array {
    $modo = (string)($in['periodo'] ?? 'filtrado');
    if ($modo === 'mes') {
        $m = (string)($in['mes'] ?? date('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $m)) $m = date('Y-m');
        return [$m . '-01', date('Y-m-t', strtotime($m . '-01 12:00:00')), 'Mes ' . $m];
    }
    if ($modo === 'anio') {
        $a = preg_match('/^\d{4}$/', (string)($in['anio'] ?? '')) ? (string)$in['anio'] : date('Y');
        return [$a . '-01-01', $a . '-12-31', 'Año ' . $a];
    }
    if ($modo === 'rango') {
        $d = (string)($in['desde'] ?? ''); $h = (string)($in['hasta'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) $d = date('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $h)) $h = date('Y-m-d');
        return [$d, $h, 'Del ' . $d . ' al ' . $h];
    }
    return [null, null, 'Con filtros activos'];
}

// ── Alertas RRHH (dashboard + ficha) ────────────────────────────────────────

/**
 * Alertas activas: contratos que vencen, fin de periodo de prueba, documentos
 * caducados y cumpleaños del mes. Cada alerta: [tipo, nivel, empleado_id, nombre, texto, fecha].
 */
function rrhh_alertas(PDO $pdo, ?int $empleadoId = null): array {
    $hoy = date('Y-m-d');
    $dContrato = (int)rrhh_setting_get($pdo, 'alerta_dias_contrato', '30');
    $dPrueba = (int)rrhh_setting_get($pdo, 'alerta_dias_prueba', '15');
    $limContrato = date('Y-m-d', strtotime("+{$dContrato} days"));
    $limPrueba = date('Y-m-d', strtotime("+{$dPrueba} days"));
    $alertas = [];
    $whereEmp = $empleadoId ? ' AND e.id = ' . (int)$empleadoId : '';

    $st = $pdo->query("SELECT e.id, e.nombre, e.fecha_fin_contrato FROM rrhh_empleados e
        WHERE e.estado = 'activo' AND e.fecha_fin_contrato IS NOT NULL AND e.fecha_fin_contrato != ''
          AND e.fecha_fin_contrato BETWEEN '{$hoy}' AND '{$limContrato}'{$whereEmp} ORDER BY e.fecha_fin_contrato");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $alertas[] = ['tipo' => 'contrato', 'nivel' => 'warning', 'empleado_id' => (int)$r['id'], 'nombre' => $r['nombre'],
            'texto' => 'Contrato vence el ' . $r['fecha_fin_contrato'], 'fecha' => $r['fecha_fin_contrato']];
    }
    $st = $pdo->query("SELECT e.id, e.nombre, e.fecha_fin_prueba FROM rrhh_empleados e
        WHERE e.estado = 'activo' AND e.fecha_fin_prueba IS NOT NULL AND e.fecha_fin_prueba != ''
          AND e.fecha_fin_prueba BETWEEN '{$hoy}' AND '{$limPrueba}'{$whereEmp} ORDER BY e.fecha_fin_prueba");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $alertas[] = ['tipo' => 'prueba', 'nivel' => 'info', 'empleado_id' => (int)$r['id'], 'nombre' => $r['nombre'],
            'texto' => 'Fin de periodo de prueba el ' . $r['fecha_fin_prueba'], 'fecha' => $r['fecha_fin_prueba']];
    }
    $st = $pdo->query("SELECT d.empleado_id, e.nombre, d.nombre AS doc, d.fecha_caducidad FROM rrhh_documentos d
        JOIN rrhh_empleados e ON e.id = d.empleado_id
        WHERE e.estado = 'activo' AND d.fecha_caducidad IS NOT NULL AND d.fecha_caducidad != '' AND d.fecha_caducidad < '{$hoy}'{$whereEmp}
        ORDER BY d.fecha_caducidad");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $alertas[] = ['tipo' => 'documento', 'nivel' => 'danger', 'empleado_id' => (int)$r['empleado_id'], 'nombre' => $r['nombre'],
            'texto' => 'Documento caducado: ' . $r['doc'] . ' (' . $r['fecha_caducidad'] . ')', 'fecha' => $r['fecha_caducidad']];
    }
    $mes = date('m');
    $st = $pdo->query("SELECT e.id, e.nombre, e.fecha_nacimiento FROM rrhh_empleados e
        WHERE e.estado = 'activo' AND e.fecha_nacimiento IS NOT NULL AND e.fecha_nacimiento != ''
          AND substr(e.fecha_nacimiento,6,2) = '{$mes}'{$whereEmp} ORDER BY substr(e.fecha_nacimiento,9,2)");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $dia = substr((string)$r['fecha_nacimiento'], 8, 2);
        $alertas[] = ['tipo' => 'cumple', 'nivel' => 'success', 'empleado_id' => (int)$r['id'], 'nombre' => $r['nombre'],
            'texto' => 'Cumpleaños el día ' . $dia . ' de este mes', 'fecha' => date('Y-m-') . $dia];
    }
    return $alertas;
}

// ── IA (ruta code-only: sin dependencia de LLM externo) ─────────────────────

/** Resumen en lenguaje natural de un empleado: antigüedad, desempeño, ausencias, horas y alertas. */
function rrhh_ai_resumen_empleado(PDO $pdo, int $empleadoId): string {
    $st = $pdo->prepare('SELECT e.*, d.nombre AS departamento FROM rrhh_empleados e LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id WHERE e.id = ?');
    $st->execute([$empleadoId]);
    $e = $st->fetch(PDO::FETCH_ASSOC);
    if (!$e) return 'Empleado no encontrado.';

    $frases = [];
    $nombre = (string)$e['nombre'];
    $antig = '';
    if (!empty($e['fecha_alta'])) {
        $meses = (int)floor((time() - strtotime((string)$e['fecha_alta'])) / 2629800);
        $antig = $meses >= 12 ? floor($meses / 12) . ' año(s) y ' . ($meses % 12) . ' mes(es)' : $meses . ' mes(es)';
    }
    $frases[] = $nombre . ' es ' . ((string)($e['puesto'] ?: 'empleado/a')) . ' en ' . ((string)($e['departamento'] ?: 'la empresa'))
        . ($antig ? ', con una antigüedad de ' . $antig : '')
        . ' (contrato ' . (rrhh_tipos_contrato()[$e['tipo_contrato']] ?? $e['tipo_contrato']) . ', estado ' . (rrhh_estados_empleado()[$e['estado']] ?? $e['estado']) . ').';

    $st = $pdo->prepare('SELECT puntuacion, periodo, fecha FROM rrhh_evaluaciones WHERE empleado_id = ? ORDER BY fecha DESC LIMIT 3');
    $st->execute([$empleadoId]);
    $evs = $st->fetchAll(PDO::FETCH_ASSOC);
    if ($evs) {
        $media = round(array_sum(array_column($evs, 'puntuacion')) / count($evs), 1);
        $ultima = $evs[0];
        $tend = count($evs) > 1 ? ((int)$evs[0]['puntuacion'] <=> (int)end($evs)['puntuacion']) : 0;
        $frases[] = 'Su desempeño reciente es de ' . $media . '/10 de media (última evaluación: ' . $ultima['puntuacion'] . '/10 en ' . $ultima['periodo'] . ')'
            . ($tend > 0 ? ', con tendencia al alza.' : ($tend < 0 ? ', con tendencia a la baja.' : '.'));
    } else {
        $frases[] = 'Aún no tiene evaluaciones de desempeño registradas.';
    }

    $anio = (string)date('Y');
    $st = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(dias_solicitados),0) AS d FROM rrhh_ausencias WHERE empleado_id = ? AND estado = 'aprobada' AND substr(fecha_inicio,1,4) = ?");
    $st->execute([$empleadoId, $anio]);
    $aus = $st->fetch(PDO::FETCH_ASSOC);
    $bal = rrhh_balance_vacaciones($pdo, $e);
    $frases[] = 'En ' . $anio . ' acumula ' . (int)$aus['n'] . ' ausencia(s) aprobada(s) (' . (float)$aus['d'] . ' días laborables) y le quedan '
        . $bal['restantes'] . ' de ' . $bal['total'] . ' días de vacaciones.';

    if (!empty($e['user_id']) && rrhh_fichador_activo($pdo)) {
        $desde = date('Y-m-01'); $hasta = date('Y-m-d');
        $res = rrhh_fichador_resumen_mensual($pdo, (int)$e['user_id'], $desde, $hasta);
        if ($res) {
            $m = $res[count($res) - 1];
            $frases[] = 'Este mes lleva ' . round(((int)$m['worked']) / 60, 1) . ' h trabajadas según el control horario'
                . ((int)$m['extra'] > 0 ? ' (' . round(((int)$m['extra']) / 60, 1) . ' h extra)' : '')
                . ((int)$m['late'] > 30 ? ' y acumula ' . (int)$m['late'] . ' min de retrasos.' : '.');
        }
    }

    $alertas = rrhh_alertas($pdo, $empleadoId);
    $avisos = array_values(array_filter($alertas, static fn($a) => $a['tipo'] !== 'cumple'));
    if ($avisos) {
        $frases[] = 'Avisos pendientes: ' . implode('; ', array_map(static fn($a) => strtolower($a['texto']), $avisos)) . '.';
    }
    return implode(' ', $frases);
}

/**
 * Detección de absentismo (code-only) sobre fichador + ausencias.
 * Devuelve lista por empleado: riesgo (alto|medio|bajo), score y motivos[].
 * Analiza los últimos 90 días: retrasos frecuentes, ausencias repetidas y
 * concentración de ausencias en lunes/viernes.
 */
function rrhh_absentismo_analisis(PDO $pdo, ?int $empleadoId = null): array {
    $desde = date('Y-m-d', strtotime('-90 days'));
    $where = $empleadoId ? ' AND e.id = ' . (int)$empleadoId : '';
    $emps = $pdo->query("SELECT e.id, e.nombre, e.user_id, d.nombre AS departamento FROM rrhh_empleados e
        LEFT JOIN rrhh_departamentos d ON d.id = e.departamento_id
        WHERE e.estado = 'activo'{$where} ORDER BY e.nombre")->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($emps as $e) {
        $score = 0; $motivos = [];
        // Retrasos desde el fichador (resumen diario)
        if (!empty($e['user_id']) && rrhh_fichador_activo($pdo)) {
            try {
                $st = $pdo->prepare('SELECT COUNT(*) AS dias, SUM(CASE WHEN late_minutes > 10 THEN 1 ELSE 0 END) AS tarde FROM time_clock_daily_summary WHERE user_id = ? AND work_date >= ?');
                $st->execute([(int)$e['user_id'], $desde]);
                $r = $st->fetch(PDO::FETCH_ASSOC);
                $dias = (int)($r['dias'] ?? 0); $tarde = (int)($r['tarde'] ?? 0);
                if ($dias >= 5 && $tarde / max(1, $dias) >= 0.3) { $score += 3; $motivos[] = 'Retrasos frecuentes: ' . $tarde . ' de ' . $dias . ' jornadas con >10 min tarde'; }
                elseif ($dias >= 5 && $tarde / max(1, $dias) >= 0.15) { $score += 1; $motivos[] = 'Retrasos ocasionales: ' . $tarde . ' de ' . $dias . ' jornadas'; }
            } catch (Throwable $ex) { /* sin resumen */ }
        }
        // Ausencias cortas repetidas (no vacaciones)
        $st = $pdo->prepare("SELECT fecha_inicio, fecha_fin, tipo FROM rrhh_ausencias WHERE empleado_id = ? AND estado != 'rechazada' AND tipo != 'vacaciones' AND fecha_inicio >= ?");
        $st->execute([(int)$e['id'], $desde]);
        $aus = $st->fetchAll(PDO::FETCH_ASSOC);
        $cortas = 0; $lunVie = 0; $total = count($aus);
        foreach ($aus as $a) {
            $ini = strtotime($a['fecha_inicio'] . ' 12:00:00'); $fin = strtotime($a['fecha_fin'] . ' 12:00:00');
            if ($ini && $fin && ($fin - $ini) <= 86400) $cortas++;
            $dow = $ini ? (int)date('N', $ini) : 0;
            if ($dow === 1 || $dow === 5) $lunVie++;
        }
        if ($total >= 4) { $score += 2; $motivos[] = $total . ' ausencias no vacacionales en 90 días'; }
        if ($cortas >= 3) { $score += 2; $motivos[] = $cortas . ' ausencias de 1-2 días (patrón de ausencia corta repetida)'; }
        if ($total >= 3 && $lunVie / max(1, $total) >= 0.6) { $score += 2; $motivos[] = 'Concentración de ausencias en lunes/viernes (' . $lunVie . ' de ' . $total . ')'; }

        if ($score <= 0) continue;
        $out[] = [
            'empleado_id' => (int)$e['id'], 'nombre' => (string)$e['nombre'], 'departamento' => (string)($e['departamento'] ?? ''),
            'score' => $score, 'riesgo' => $score >= 5 ? 'alto' : ($score >= 3 ? 'medio' : 'bajo'), 'motivos' => $motivos,
        ];
    }
    usort($out, static fn($a, $b) => $b['score'] <=> $a['score']);
    return $out;
}

// ── Notificaciones (fallback silencioso en preview) ─────────────────────────

function rrhh_notify(?int $userId, string $message, string $type = 'info', ?string $href = null, array $meta = []): void {
    if (function_exists('core_notify')) {
        core_notify($userId, $message, $type, $href, array_merge(['module' => 'recursos_humanos'], $meta));
    }
}
