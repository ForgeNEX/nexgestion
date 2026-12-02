<?php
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

/**
 * DocuInmo · helpers compartidos por views/actions.
 *
 * Se asume que el router preestablece $pdo (vía db.php del core o del preview).
 * Si por alguna razón el helper se carga sin router (CLI, debug), lo cargamos.
 *
 * @var PDO $pdo
 */

if (!isset($pdo) || !($pdo instanceof PDO)) {
    @require_once __DIR__ . '/../../db.php';
    /** @var PDO $pdo */
}

if (!function_exists('s')) {
    function s(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}

// ── Bootstrap idempotente de esquema (MySQL + SQLite) ─────────────────────
// Si una tabla nueva falta (ej. cuando el módulo se instaló con un SQL viejo)
// la creamos en caliente para que el panel funcione sin reinstalar.
if (!function_exists('di_bootstrap_schema')) {
    function di_bootstrap_schema(PDO $pdo): void {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            $isMy   = ($driver === 'mysql');
            $eng    = $isMy ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci" : "";
            $pk     = $isMy ? "INT UNSIGNED AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT";
            $intU   = $isMy ? "INT UNSIGNED" : "INTEGER";
            $bool   = $isMy ? "TINYINT(1)" : "INTEGER";
            $real   = $isMy ? "DECIMAL(14,2)" : "REAL";
            $txt    = $isMy ? "VARCHAR(255)" : "TEXT";
            $longTxt= $isMy ? "TEXT" : "TEXT";
            $datey  = $isMy ? "DATE" : "TEXT";
            $tsCur  = $isMy ? "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP" : "TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP";
            $tsCurUpd = $isMy ? "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP" : "TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP";
            $uniq = fn(string $name, string $cols) => $isMy ? "UNIQUE KEY $name ($cols)" : "UNIQUE($cols)";

            // ── expedientes ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_expedientes (
                id $pk,
                client_id $intU NOT NULL,
                code $txt NULL,
                titulo $txt NOT NULL,
                operacion_tipo $txt NOT NULL,
                operation_size $txt NULL,
                estado $txt NOT NULL,
                current_phase $txt NULL,
                property_address $txt NULL,
                property_city $txt NULL,
                property_ref $txt NULL,
                property_catastral $txt NULL,
                property_price $real NULL,
                property_m2 $real NULL,
                property_rooms $intU NULL,
                property_baths $intU NULL,
                property_year $intU NULL,
                property_orientation $txt NULL,
                property_status $txt NULL,
                property_parking $bool NOT NULL DEFAULT 0,
                property_storage $bool NOT NULL DEFAULT 0,
                commission_percent $real NULL,
                commission_fixed $real NULL,
                commission_invoiced $bool NOT NULL DEFAULT 0,
                commission_paid $bool NOT NULL DEFAULT 0,
                mortgage_status $txt NULL,
                mortgage_entity $txt NULL,
                arras_amount $real NULL,
                arras_deadline $datey NULL,
                notary_name $txt NULL,
                notary_address $txt NULL,
                notary_date $datey NULL,
                valuation_estimated $real NULL,
                valuation_notes $longTxt NULL,
                exclusivity_start $datey NULL,
                exclusivity_end $datey NULL,
                exclusivity_months $intU NULL,
                notas $longTxt NULL,
                responsable_comercial_user_id $intU NULL,
                responsable_firmas_user_id $intU NULL,
                responsable_marketing_user_id $intU NULL,
                created_by $intU NULL,
                created_at $tsCur,
                updated_at $tsCurUpd
            ) $eng");

            // Auto-añadir columnas si la tabla existía con esquema viejo.
            di_mod_ensure_columns($pdo, 'mod_docuinmo_expedientes', [
                'code'                          => "$txt NULL",
                'current_phase'                 => "$txt NULL",
                'operation_size'                => "$txt NULL",
                'property_address'              => "$txt NULL",
                'property_city'                 => "$txt NULL",
                'property_ref'                  => "$txt NULL",
                'property_catastral'            => "$txt NULL",
                'property_price'                => "$real NULL",
                'property_m2'                   => "$real NULL",
                'property_rooms'                => "$intU NULL",
                'property_baths'                => "$intU NULL",
                'property_year'                 => "$intU NULL",
                'property_orientation'          => "$txt NULL",
                'property_status'               => "$txt NULL",
                'property_parking'              => "$bool NOT NULL DEFAULT 0",
                'property_storage'              => "$bool NOT NULL DEFAULT 0",
                'commission_percent'            => "$real NULL",
                'commission_fixed'              => "$real NULL",
                'commission_invoiced'           => "$bool NOT NULL DEFAULT 0",
                'commission_paid'               => "$bool NOT NULL DEFAULT 0",
                'mortgage_status'               => "$txt NULL",
                'mortgage_entity'               => "$txt NULL",
                'arras_amount'                  => "$real NULL",
                'arras_deadline'                => "$datey NULL",
                'notary_name'                   => "$txt NULL",
                'notary_address'                => "$txt NULL",
                'notary_date'                   => "$datey NULL",
                'valuation_estimated'           => "$real NULL",
                'valuation_notes'               => "$longTxt NULL",
                'exclusivity_start'             => "$datey NULL",
                'exclusivity_end'               => "$datey NULL",
                'exclusivity_months'            => "$intU NULL",
                'notas'                         => "$longTxt NULL",
                'responsable_comercial_user_id' => "$intU NULL",
            ]);

            // En MySQL: si el esquema viejo tenía ENUM('venta','alquiler','captacion')
            // o VARCHAR muy corto, lo ensanchamos para que acepte COMPRA / VENTA /
            // INQUILINO / PROPIETARIO / INVERSION_HOLDERS, los nuevos estados, etc.
            di_mod_widen_to_varchar($pdo, 'mod_docuinmo_expedientes', [
                'operacion_tipo' => 32,
                'estado'         => 32,
                'current_phase'  => 64,
                'operation_size' => 32,
                'mortgage_status'=> 32,
                'code'           => 64,
            ]);

            // ── phases ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_phases (
                id $pk,
                operacion_tipo $txt NOT NULL,
                slug $txt NOT NULL,
                label $txt NOT NULL,
                color $txt NOT NULL,
                orden $intU NOT NULL DEFAULT 0,
                is_final $bool NOT NULL DEFAULT 0,
                is_system $bool NOT NULL DEFAULT 0,
                visible $bool NOT NULL DEFAULT 1,
                " . $uniq('uq_phase_op_slug', 'operacion_tipo, slug') . "
            ) $eng");
            di_mod_ensure_columns($pdo, 'mod_docuinmo_phases', [
                'visible' => "$bool NOT NULL DEFAULT 1",
            ]);

            // ── phase history ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_phase_history (
                id $pk,
                expediente_id $intU NOT NULL,
                from_phase $txt NULL,
                to_phase $txt NOT NULL,
                decision $txt NULL,
                notas $longTxt NULL,
                changed_by_user_id $intU NULL,
                created_at $tsCur
            ) $eng");

            // ── templates ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_templates (
                id $pk,
                operacion_tipo $txt NOT NULL,
                phase $txt NOT NULL,
                item_key $txt NOT NULL,
                item_label $txt NOT NULL,
                orden $intU NOT NULL DEFAULT 100,
                obligatorio $bool NOT NULL DEFAULT 1,
                " . $uniq('uq_tpl_key', 'operacion_tipo, phase, item_key') . "
            ) $eng");
            di_mod_ensure_columns($pdo, 'mod_docuinmo_templates', [
                'phase' => "$txt NULL",
            ]);
            di_mod_widen_to_varchar($pdo, 'mod_docuinmo_templates', [
                'operacion_tipo' => 32,
                'phase'          => 64,
            ]);

            // ── expediente items ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_expediente_items (
                id $pk,
                expediente_id $intU NOT NULL,
                phase $txt NULL,
                item_key $txt NOT NULL,
                item_label $txt NOT NULL,
                obligatorio $bool NOT NULL DEFAULT 1,
                orden $intU NOT NULL DEFAULT 100,
                estado_item $txt NOT NULL DEFAULT 'pendiente',
                vencimiento_at $datey NULL,
                observaciones $longTxt NULL,
                created_at $tsCur,
                updated_at $tsCurUpd
            ) $eng");
            di_mod_ensure_columns($pdo, 'mod_docuinmo_expediente_items', [
                'phase'          => "$txt NULL",
                'vencimiento_at' => "$datey NULL",
                'observaciones'  => "$longTxt NULL",
            ]);
            di_mod_widen_to_varchar($pdo, 'mod_docuinmo_expediente_items', [
                'phase'       => 64,
                'estado_item' => 32,
            ]);

            // ── item media links ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_item_media_links (
                id $pk,
                expediente_item_id $intU NOT NULL,
                media_id $intU NOT NULL,
                linked_at $tsCur,
                " . $uniq('uq_link', 'expediente_item_id, media_id') . "
            ) $eng");

            // ── visitas ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_visitas (
                id $pk,
                expediente_id $intU NOT NULL,
                visit_date $datey NOT NULL,
                visitor_name $txt NOT NULL,
                visitor_phone $txt NULL,
                feedback $longTxt NULL,
                interest_level $txt NOT NULL DEFAULT 'MID',
                created_at $tsCur
            ) $eng");

            // ── firmas ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_firmas (
                id $pk,
                expediente_id $intU NOT NULL,
                document_name $txt NOT NULL,
                status $txt NOT NULL DEFAULT 'PENDIENTE',
                signing_order $txt NOT NULL DEFAULT 'PARALLEL',
                signers_json $longTxt NULL,
                expires_at $datey NULL,
                created_at $tsCur
            ) $eng");

            // ── notas ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_notas (
                id $pk,
                expediente_id $intU NOT NULL,
                autor_user_id $intU NULL,
                tipo $txt NOT NULL DEFAULT 'nota',
                body $longTxt NOT NULL,
                created_at $tsCur
            ) $eng");

            // ── settings ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_settings (
                id $pk,
                clave $txt NOT NULL,
                valor $longTxt NULL,
                updated_at $tsCur,
                " . $uniq('uq_setting', 'clave') . "
            ) $eng");

            // ── sections ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_sections (
                id $pk,
                slug $txt NOT NULL,
                label $txt NOT NULL,
                icon $txt NULL,
                orden $intU NOT NULL DEFAULT 0,
                visible $bool NOT NULL DEFAULT 1,
                is_system $bool NOT NULL DEFAULT 0,
                descripcion $longTxt NULL,
                " . $uniq('uq_section_slug', 'slug') . "
            ) $eng");
            di_mod_ensure_columns($pdo, 'mod_docuinmo_sections', [
                'descripcion' => "$longTxt NULL",
            ]);

            // ── custom_fields ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_custom_fields (
                id $pk,
                seccion $txt NOT NULL DEFAULT 'expediente',
                field_key $txt NOT NULL,
                field_label $txt NOT NULL,
                field_type $txt NOT NULL DEFAULT 'text',
                opciones $longTxt NULL,
                requerido $bool NOT NULL DEFAULT 0,
                visible $bool NOT NULL DEFAULT 1,
                orden $intU NOT NULL DEFAULT 0,
                " . $uniq('uq_cf', 'seccion, field_key') . "
            ) $eng");

            // ── custom_values ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_custom_values (
                id $pk,
                expediente_id $intU NOT NULL,
                custom_field_id $intU NOT NULL,
                valor $longTxt NULL,
                " . $uniq('uq_cv', 'expediente_id, custom_field_id') . "
            ) $eng");

            // ── flujos personalizados (custom operation types) ──
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_docuinmo_custom_flows (
                id $pk,
                slug $txt NOT NULL,
                label $txt NOT NULL,
                orden $intU NOT NULL DEFAULT 0,
                visible $bool NOT NULL DEFAULT 1,
                created_at $tsCur,
                " . $uniq('uq_custom_flow_slug', 'slug') . "
            ) $eng");

            // ── Seeds idempotentes ──
            di_seed_defaults($pdo);

            // ── Migración de datos legacy → esquema v0.2.0 (una sola vez) ──
            di_normalize_legacy_data($pdo);
        } catch (Throwable $e) {
            // No interrumpas la vista por un fallo del bootstrap; ya se mostrará el error real más arriba.
        }
    }
}

if (!function_exists('di_mod_ensure_columns')) {
    function di_mod_ensure_columns(PDO $pdo, string $table, array $columns): void {
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            $existing = [];
            if ($driver === 'mysql') {
                foreach (($pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) ?: []) as $col) {
                    $existing[strtolower((string)$col['Field'])] = true;
                }
            } else {
                foreach (($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC) ?: []) as $col) {
                    $existing[strtolower((string)$col['name'])] = true;
                }
            }
            if (!$existing) return;
            foreach ($columns as $name => $type) {
                if (isset($existing[strtolower($name)])) continue;
                try { $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$name` $type"); }
                catch (Throwable $e) { /* ignorar */ }
            }
        } catch (Throwable $e) { /* tabla no existe todavía */ }
    }
}

/**
 * En MySQL: si una columna existe como ENUM(...) o VARCHAR demasiado corto,
 * la migra a VARCHAR(longitud) para que acepte los nuevos valores en
 * MAYÚSCULAS del módulo (COMPRA, VENTA, INQUILINO, PROPIETARIO, ...).
 *
 * En SQLite no hace falta (TEXT acepta cualquier cosa).
 *
 * @param array<string,int> $columns  ['operacion_tipo' => 32, 'estado' => 32, ...]
 */
if (!function_exists('di_mod_widen_to_varchar')) {
    function di_mod_widen_to_varchar(PDO $pdo, string $table, array $columns): void {
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver !== 'mysql') return;
            $rows = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $info = [];
            foreach ($rows as $r) {
                $info[strtolower((string)$r['Field'])] = (string)$r['Type'];
            }
            foreach ($columns as $name => $len) {
                $key = strtolower($name);
                if (!isset($info[$key])) continue;
                $type = strtolower($info[$key]);
                // Migra si es ENUM, SET, TINYTEXT, o VARCHAR < $len
                $needs = false;
                if (str_starts_with($type, 'enum(') || str_starts_with($type, 'set(') || $type === 'tinytext') {
                    $needs = true;
                } elseif (preg_match('/^varchar\((\d+)\)/', $type, $m) && (int)$m[1] < $len) {
                    $needs = true;
                }
                if (!$needs) continue;
                try {
                    $pdo->exec("ALTER TABLE `$table` MODIFY COLUMN `$name` VARCHAR($len) NULL");
                } catch (Throwable $e) { /* permisos / FK / etc. */ }
            }
        } catch (Throwable $e) { /* tabla no existe */ }
    }
}

/**
 * Migra los valores históricos al esquema nuevo.
 *
 *   operacion_tipo:  venta → VENTA · alquiler → INQUILINO · captacion → PROPIETARIO
 *                    + cualquier valor en minúscula → MAYÚSCULA
 *   estado:          abierto → ACTIVO · en_revision → PAUSADO ·
 *                    completado → COMPLETADO · bloqueado → BLOQUEADO
 *   current_phase:   si está vacío o NULL → CAPTACION
 *   estado_item:     ya estaba en minúscula y se mantiene en minúscula
 *
 * Se marca como hecha en mod_docuinmo_settings['schema_normalized_v1'] para que
 * solo corra una vez. Es segura: re-ejecutar no rompe nada porque los
 * mapeos vienen de valores que YA tienen forma nueva.
 */
if (!function_exists('di_normalize_legacy_data')) {
    function di_normalize_legacy_data(PDO $pdo): void {
        try {
            // ¿Ya está normalizado? Salimos.
            $st = $pdo->prepare("SELECT valor FROM mod_docuinmo_settings WHERE clave = ? LIMIT 1");
            $st->execute(['schema_normalized_v1']);
            if ($st->fetchColumn() === '1') return;

            // ── Expedientes: operacion_tipo ──
            $expMap = [
                'venta'      => 'VENTA',
                'alquiler'   => 'INQUILINO',
                'captacion'  => 'PROPIETARIO',
                'compra'     => 'COMPRA',
                'propietario'=> 'PROPIETARIO',
                'inquilino'  => 'INQUILINO',
                'inversion_holders' => 'INVERSION_HOLDERS',
                'inversion'  => 'INVERSION_HOLDERS',
            ];
            foreach ($expMap as $old => $new) {
                try {
                    $pdo->prepare("UPDATE mod_docuinmo_expedientes SET operacion_tipo = ? WHERE LOWER(operacion_tipo) = ?")
                        ->execute([$new, $old]);
                } catch (Throwable $e) {}
            }

            // ── Expedientes: estado ──
            $estMap = [
                'abierto'     => 'ACTIVO',
                'en_revision' => 'PAUSADO',
                'completado'  => 'COMPLETADO',
                'bloqueado'   => 'BLOQUEADO',
                'activo'      => 'ACTIVO',
                'pausado'     => 'PAUSADO',
            ];
            foreach ($estMap as $old => $new) {
                try {
                    $pdo->prepare("UPDATE mod_docuinmo_expedientes SET estado = ? WHERE LOWER(estado) = ?")
                        ->execute([$new, $old]);
                } catch (Throwable $e) {}
            }

            // ── Expedientes: current_phase vacío/NULL → CAPTACION ──
            try {
                $pdo->exec("UPDATE mod_docuinmo_expedientes SET current_phase = 'CAPTACION' WHERE current_phase IS NULL OR current_phase = ''");
                // Normaliza minúsculas → MAYÚSCULAS
                $pdo->exec("UPDATE mod_docuinmo_expedientes SET current_phase = UPPER(current_phase) WHERE current_phase IS NOT NULL");
            } catch (Throwable $e) {}

            // ── Templates: operacion_tipo y phase ──
            foreach ($expMap as $old => $new) {
                try {
                    $pdo->prepare("UPDATE mod_docuinmo_templates SET operacion_tipo = ? WHERE LOWER(operacion_tipo) = ?")
                        ->execute([$new, $old]);
                } catch (Throwable $e) {}
            }
            try {
                $pdo->exec("UPDATE mod_docuinmo_templates SET phase = UPPER(phase) WHERE phase IS NOT NULL");
                $pdo->exec("UPDATE mod_docuinmo_templates SET phase = 'DOCUMENTACION' WHERE phase IS NULL OR phase = ''");
            } catch (Throwable $e) {}

            // ── Expediente items: phase ──
            try {
                $pdo->exec("UPDATE mod_docuinmo_expediente_items SET phase = UPPER(phase) WHERE phase IS NOT NULL");
                $pdo->exec("UPDATE mod_docuinmo_expediente_items SET phase = 'DOCUMENTACION' WHERE phase IS NULL OR phase = ''");
            } catch (Throwable $e) {}

            // ── Asignar code a expedientes que no lo tienen ──
            try {
                $rows = $pdo->query("SELECT id, created_at FROM mod_docuinmo_expedientes WHERE code IS NULL OR code = ''")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $up = $pdo->prepare("UPDATE mod_docuinmo_expedientes SET code = ? WHERE id = ?");
                foreach ($rows as $r) {
                    $year = substr((string)($r['created_at'] ?? date('Y-m-d')), 0, 4) ?: date('Y');
                    $code = 'EXP-' . $year . '-' . str_pad((string)(int)$r['id'], 4, '0', STR_PAD_LEFT);
                    try { $up->execute([$code, (int)$r['id']]); } catch (Throwable $e) {}
                }
            } catch (Throwable $e) {}

            // ── Re-poblar mod_docuinmo_phase_history para los expedientes históricos que no tienen entrada inicial ──
            try {
                $rows = $pdo->query("
                    SELECT e.id, e.current_phase
                    FROM mod_docuinmo_expedientes e
                    WHERE NOT EXISTS (SELECT 1 FROM mod_docuinmo_phase_history h WHERE h.expediente_id = e.id)
                ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $ins = $pdo->prepare("INSERT INTO mod_docuinmo_phase_history (expediente_id, from_phase, to_phase, notas) VALUES (?, NULL, ?, ?)");
                foreach ($rows as $r) {
                    try { $ins->execute([(int)$r['id'], (string)($r['current_phase'] ?: 'CAPTACION'), 'Migración a esquema v0.2.0']); }
                    catch (Throwable $e) {}
                }
            } catch (Throwable $e) {}

            // Marcamos la migración como hecha.
            try {
                $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                if ($driver === 'mysql') {
                    $pdo->prepare("INSERT INTO mod_docuinmo_settings (clave, valor) VALUES (?, '1')
                                   ON DUPLICATE KEY UPDATE valor = '1', updated_at = CURRENT_TIMESTAMP")
                        ->execute(['schema_normalized_v1']);
                } else {
                    $pdo->prepare("INSERT INTO mod_docuinmo_settings (clave, valor) VALUES (?, '1')
                                   ON CONFLICT(clave) DO UPDATE SET valor = '1', updated_at = CURRENT_TIMESTAMP")
                        ->execute(['schema_normalized_v1']);
                }
            } catch (Throwable $e) {}
        } catch (Throwable $e) { /* no romper el render */ }
    }
}

if (!function_exists('di_seed_defaults')) {
    function di_seed_defaults(PDO $pdo): void {
        try {
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM mod_docuinmo_settings')->fetchColumn();
            if ($cnt === 0) {
                $defaults = [
                    ['default_view','kanban'],
                    ['tabs_visible','["dashboard","checklist","resumen","visitas","firmas","documentos","colaboradores","galeria","alertas","timeline","vinculados","financiero","notificaciones","historial"]'],
                    ['panel_tabs_visible','["expedientes","busqueda","actividad"]'],
                    ['confetti_on_close','1'],
                    ['enter_to_next_field','1'],
                ];
                foreach ($defaults as $r) {
                    $st = $pdo->prepare('INSERT INTO mod_docuinmo_settings (clave, valor) VALUES (?, ?)');
                    try { $st->execute($r); } catch (Throwable $e) {}
                }
            }
        } catch (Throwable $e) {}

        try {
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM mod_docuinmo_sections')->fetchColumn();
            if ($cnt === 0) {
                $secs = [
                    ['datos',         'Datos del inmueble',    'home',           10, 1, 1, 'Sección base · no ocultable'],
                    ['cliente',       'Cliente',               'user',           20, 1, 1, 'Datos del titular'],
                    ['responsables',  'Responsables',          'users',          30, 1, 1, 'Comercial, firmas, marketing'],
                    ['participantes', 'Participantes',         'user-plus',      40, 1, 1, 'Coparticipantes'],
                    ['honorarios',    'Honorarios y financiación','calculator',  50, 1, 1, 'Comisiones, hipoteca'],
                    ['valoracion',    'Valoración de mercado', 'trending-up',    60, 1, 1, 'Estimación de precio'],
                    ['arras',         'Arras y Notaría',       'pen-square',     70, 1, 1, 'Importe arras, notaría'],
                    ['exclusividad',  'Exclusividad',          'shield',         80, 1, 0, 'Periodo en exclusiva'],
                    ['notas',         'Notas',                 'sticky-note',    90, 1, 0, 'Observaciones libres'],
                ];
                $st = $pdo->prepare('INSERT INTO mod_docuinmo_sections (slug, label, icon, orden, visible, is_system, descripcion) VALUES (?,?,?,?,?,?,?)');
                foreach ($secs as $r) { try { $st->execute($r); } catch (Throwable $e) {} }
            }
        } catch (Throwable $e) {}

        try {
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM mod_docuinmo_phases')->fetchColumn();
            if ($cnt === 0) {
                $phases = [
                    ['COMPRA','CAPTACION','Captación','blue',10,0,1],
                    ['COMPRA','BUSQUEDA_ACTIVA','Búsqueda activa','blue',20,0,1],
                    ['COMPRA','FORMULARIO','Formulario','indigo',30,0,1],
                    ['COMPRA','DOCUMENTACION','Documentación','violet',40,0,1],
                    ['COMPRA','VALIDACION','Validación','fuchsia',50,0,1],
                    ['COMPRA','NEGOCIACION','Negociación','amber',60,0,1],
                    ['COMPRA','ACUERDO_INTERESADO','Propuesta / Señal','amber',70,0,1],
                    ['COMPRA','ARRAS','Contrato de Arras','orange',80,0,1],
                    ['COMPRA','HIPOTECA','Gestión Hipotecaria','rose',90,0,1],
                    ['COMPRA','NOTARIA','Notaría y Firmas','rose',100,0,1],
                    ['COMPRA','CIERRE','Cierre','emerald',110,0,1],
                    ['COMPRA','POSVENTA','Posventa','emerald',120,0,1],
                    ['COMPRA','CERRADO','Finalizado','slate',130,1,1],
                    ['COMPRA','CANCELADO','Cancelado','slate',140,1,1],
                    ['VENTA','CAPTACION','Captación','blue',10,0,1],
                    ['VENTA','VALORACION','Valoración','blue',20,0,1],
                    ['VENTA','FORMULARIO','Formulario inicial','indigo',30,0,1],
                    ['VENTA','DOCUMENTACION','Documentación','violet',40,0,1],
                    ['VENTA','VALIDACION','Validación','fuchsia',50,0,1],
                    ['VENTA','ACUERDO','Mandato/Exclusiva','amber',60,0,1],
                    ['VENTA','MARKETING_FORMULARIO','Brief Mkt','amber',70,0,1],
                    ['VENTA','MARKETING_EJECUCION','Producción Mkt','amber',80,0,1],
                    ['VENTA','VISITAS','Registro de visitas','orange',90,0,1],
                    ['VENTA','PREVENTA','Lanzamiento Preventa','orange',100,0,1],
                    ['VENTA','NEGOCIACION','Negociación','rose',110,0,1],
                    ['VENTA','ARRAS','Contrato de Arras','rose',120,0,1],
                    ['VENTA','NOTARIA','Notaría y Firmas','rose',130,0,1],
                    ['VENTA','CIERRE','Cierre','emerald',140,0,1],
                    ['VENTA','POSVENTA','Posventa','emerald',150,0,1],
                    ['VENTA','CERRADO','Finalizado','slate',160,1,1],
                    ['VENTA','CANCELADO','Cancelado','slate',170,1,1],
                    ['INQUILINO','CAPTACION','Contacto inicial','blue',10,0,1],
                    ['INQUILINO','FORMULARIO','Datos personales','indigo',20,0,1],
                    ['INQUILINO','DOCUMENTACION','Documentación inquilino','violet',30,0,1],
                    ['INQUILINO','VALIDACION','Verificación solvencia','fuchsia',40,0,1],
                    ['INQUILINO','VISITAS','Visitas a inmuebles','amber',50,0,1],
                    ['INQUILINO','NEGOCIACION','Negociación condiciones','amber',60,0,1],
                    ['INQUILINO','ACUERDO_INTERESADO','Reserva','orange',70,0,1],
                    ['INQUILINO','CIERRE','Firma contrato y entrega','emerald',80,0,1],
                    ['INQUILINO','POSVENTA','Seguimiento post-alquiler','emerald',90,0,1],
                    ['INQUILINO','CERRADO','Finalizado','slate',100,1,1],
                    ['INQUILINO','CANCELADO','Cancelado','slate',110,1,1],
                    ['PROPIETARIO','CAPTACION','Captación de propiedad','blue',10,0,1],
                    ['PROPIETARIO','VALORACION','Valoración de mercado','blue',20,0,1],
                    ['PROPIETARIO','FORMULARIO','Ficha de propiedad','indigo',30,0,1],
                    ['PROPIETARIO','DOCUMENTACION','Documentación legal','violet',40,0,1],
                    ['PROPIETARIO','ACUERDO','Mandato de alquiler','amber',50,0,1],
                    ['PROPIETARIO','MARKETING_FORMULARIO','Briefing marketing','amber',60,0,1],
                    ['PROPIETARIO','MARKETING_EJECUCION','Producción y anuncios','amber',70,0,1],
                    ['PROPIETARIO','VISITAS','Registro de visitas','orange',80,0,1],
                    ['PROPIETARIO','NEGOCIACION','Filtro y negociación','rose',90,0,1],
                    ['PROPIETARIO','CIERRE','Firma de contrato','emerald',100,0,1],
                    ['PROPIETARIO','POSVENTA','Gestión alquiler','emerald',110,0,1],
                    ['PROPIETARIO','CERRADO','Finalizado','slate',120,1,1],
                    ['PROPIETARIO','CANCELADO','Cancelado','slate',130,1,1],
                    ['INVERSION_HOLDERS','CAPTACION','Perfilado de inversor','blue',10,0,1],
                    ['INVERSION_HOLDERS','FORMULARIO','Criterios de inversión','indigo',20,0,1],
                    ['INVERSION_HOLDERS','DOCUMENTACION','KYC y Fondos','violet',30,0,1],
                    ['INVERSION_HOLDERS','BUSQUEDA_ACTIVA','Búsqueda de activos','fuchsia',40,0,1],
                    ['INVERSION_HOLDERS','VALORACION','Análisis de ROI/Yield','amber',50,0,1],
                    ['INVERSION_HOLDERS','VISITAS','Visitas técnicas','amber',60,0,1],
                    ['INVERSION_HOLDERS','NEGOCIACION','Oferta y negociación','rose',70,0,1],
                    ['INVERSION_HOLDERS','ARRAS','Reserva de activo','rose',80,0,1],
                    ['INVERSION_HOLDERS','CIERRE','Cierre de compra','emerald',90,0,1],
                    ['INVERSION_HOLDERS','POSVENTA','Gestión rentabilidad','emerald',100,0,1],
                    ['INVERSION_HOLDERS','CERRADO','Finalizado','slate',110,1,1],
                    ['INVERSION_HOLDERS','CANCELADO','Cancelado','slate',120,1,1],
                ];
                $st = $pdo->prepare('INSERT INTO mod_docuinmo_phases (operacion_tipo, slug, label, color, orden, is_final, is_system) VALUES (?,?,?,?,?,?,?)');
                foreach ($phases as $r) { try { $st->execute($r); } catch (Throwable $e) {} }
            }
        } catch (Throwable $e) {}
    }
}

// Ejecuta el bootstrap una sola vez por request.
di_bootstrap_schema($pdo);

// ── Constantes y catálogos ─────────────────────────────────────────────────
function di_operation_types(): array {
    return [
        'COMPRA'             => 'Compra',
        'VENTA'              => 'Venta',
        'INQUILINO'          => 'Inquilino',
        'PROPIETARIO'        => 'Propietario',
        'INVERSION_HOLDERS'  => 'Inversión Holders',
    ];
}

function di_operation_sizes(): array {
    return [
        'INDIVIDUAL' => 'Individual (estándar)',
        'PREMIUM'    => 'Premium',
        'GRANDE'     => 'Grande / Institucional',
    ];
}

function di_status_classes(string $estado): string {
    return match (strtoupper($estado)) {
        'ACTIVO'     => 'bg-emerald-500/15 text-emerald-700 border-emerald-500/30',
        'BLOQUEADO'  => 'bg-red-500/15 text-red-700 border-red-500/30',
        'COMPLETADO' => 'bg-blue-500/15 text-blue-700 border-blue-500/30',
        'PAUSADO'    => 'bg-amber-500/15 text-amber-700 border-amber-500/30',
        default      => 'bg-slate-500/15 text-slate-700 border-slate-500/30',
    };
}

function di_phase_color_palette(string $color): array {
    return match ($color) {
        'blue'    => ['bar' => 'bg-blue-500',    'chip' => 'bg-blue-500/10 text-blue-700',    'border' => 'border-blue-500/40'],
        'indigo'  => ['bar' => 'bg-indigo-500',  'chip' => 'bg-indigo-500/10 text-indigo-700','border' => 'border-indigo-500/40'],
        'violet'  => ['bar' => 'bg-violet-500',  'chip' => 'bg-violet-500/10 text-violet-700','border' => 'border-violet-500/40'],
        'fuchsia' => ['bar' => 'bg-fuchsia-500', 'chip' => 'bg-fuchsia-500/10 text-fuchsia-700','border' => 'border-fuchsia-500/40'],
        'amber'   => ['bar' => 'bg-amber-500',   'chip' => 'bg-amber-500/10 text-amber-700',  'border' => 'border-amber-500/40'],
        'orange'  => ['bar' => 'bg-orange-500',  'chip' => 'bg-orange-500/10 text-orange-700','border' => 'border-orange-500/40'],
        'rose'    => ['bar' => 'bg-rose-500',    'chip' => 'bg-rose-500/10 text-rose-700',    'border' => 'border-rose-500/40'],
        'emerald' => ['bar' => 'bg-emerald-500', 'chip' => 'bg-emerald-500/10 text-emerald-700','border' => 'border-emerald-500/40'],
        'slate'   => ['bar' => 'bg-slate-400',   'chip' => 'bg-slate-200 text-slate-700',     'border' => 'border-slate-300'],
        default   => ['bar' => 'bg-tertiary',    'chip' => 'bg-tertiary/10 text-tertiary',    'border' => 'border-tertiary/40'],
    };
}

// ── Setting helpers ────────────────────────────────────────────────────────
function di_get_setting(PDO $pdo, string $clave, $default = null) {
    try {
        $st = $pdo->prepare('SELECT valor FROM mod_docuinmo_settings WHERE clave = ? LIMIT 1');
        $st->execute([$clave]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null) ? $default : $v;
    } catch (Throwable $e) {
        return $default;
    }
}

function di_set_setting(PDO $pdo, string $clave, string $valor): void {
    try {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'mysql') {
            $pdo->prepare("INSERT INTO mod_docuinmo_settings (clave, valor)
                           VALUES (?, ?)
                           ON DUPLICATE KEY UPDATE valor = VALUES(valor), updated_at = CURRENT_TIMESTAMP")
                ->execute([$clave, $valor]);
        } else {
            $pdo->prepare("INSERT INTO mod_docuinmo_settings (clave, valor, updated_at)
                           VALUES (?, ?, CURRENT_TIMESTAMP)
                           ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor, updated_at = CURRENT_TIMESTAMP")
                ->execute([$clave, $valor]);
        }
    } catch (Throwable $e) { /* silent: el panel ya muestra el flash de error si aplica */ }
}

function di_get_tabs_visible(PDO $pdo): array {
    $raw = di_get_setting($pdo, 'tabs_visible', '');
    $arr = json_decode((string)$raw, true);
    if (!is_array($arr) || !$arr) {
        return ['dashboard','checklist','resumen','visitas','firmas','documentos','colaboradores','galeria','alertas','timeline','vinculados','financiero','notificaciones','historial'];
    }
    return array_values(array_filter($arr, 'is_string'));
}

function di_get_panel_tabs_visible(PDO $pdo): array {
    $raw = di_get_setting($pdo, 'panel_tabs_visible', '');
    $arr = json_decode((string)$raw, true);
    if (!is_array($arr) || !$arr) {
        return ['expedientes','busqueda','actividad'];
    }
    return array_values(array_filter($arr, 'is_string'));
}

function di_get_default_view(PDO $pdo): string {
    $v = di_get_setting($pdo, 'default_view', 'kanban');
    return in_array($v, ['kanban','lista'], true) ? $v : 'kanban';
}

/**
 * Tipos de operación visibles para todo el módulo (filtros, selectores, kanban).
 * Si nunca se ha guardado nada, son visibles todos por defecto.
 */
/**
 * Flujos personalizados (custom operation types) creados desde Ajustes.
 * Devuelve [slug => label] de los que están marcados como visibles
 * (o todos si $onlyVisible=false).
 */
function di_get_custom_flows(PDO $pdo, bool $onlyVisible = false): array {
    try {
        $sql = "SELECT id, slug, label, orden, visible
                FROM mod_docuinmo_custom_flows"
             . ($onlyVisible ? " WHERE visible = 1" : "")
             . " ORDER BY orden ASC, id ASC";
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

/**
 * Mezcla los tipos de operación base (hardcoded) con los flujos personalizados
 * creados por el usuario. Devuelve [slug => label].
 *
 * Con $onlyVisible=true aplica además el ajuste `operation_types_visible`
 * (checkbox Visible/Oculto de cada tipo en Ajustes) a bases y personalizados.
 */
function di_all_operation_types(PDO $pdo, bool $onlyVisible = false): array {
    $all = di_operation_types();
    foreach (di_get_custom_flows($pdo, $onlyVisible) as $f) {
        $all[(string)$f['slug']] = (string)$f['label'];
    }
    if ($onlyVisible) {
        $vis = di_get_visible_operation_types($pdo);
        $filtered = array_intersect_key($all, array_flip($vis));
        if ($filtered) return $filtered;
        // Estado inconsistente (todo oculto): no dejar el módulo sin tipos.
    }
    return $all;
}

function di_get_visible_operation_types(PDO $pdo): array {
    $raw = di_get_setting($pdo, 'operation_types_visible', '');
    $arr = json_decode((string)$raw, true);
    if (!is_array($arr) || !$arr) {
        return array_keys(di_all_operation_types($pdo));
    }
    $valid = array_keys(di_all_operation_types($pdo));
    return array_values(array_intersect($arr, $valid));
}

/**
 * Fases genéricas del Kanban (compartidas entre tipos de operación).
 * Se almacenan en mod_docuinmo_phases con operacion_tipo = 'ALL'.
 */
function di_generic_phases(PDO $pdo, bool $onlyVisible = false): array {
    try {
        $sql = "SELECT id, slug, label, color, orden, visible
                FROM mod_docuinmo_phases
                WHERE operacion_tipo = 'ALL'"
             . ($onlyVisible ? " AND visible = 1" : "")
             . " ORDER BY orden ASC, id ASC";
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

// ── Fases ──────────────────────────────────────────────────────────────────
function di_phases_for(PDO $pdo, string $tipo): array {
    try {
        $st = $pdo->prepare('SELECT id, slug, label, color, orden, is_final, is_system FROM mod_docuinmo_phases WHERE operacion_tipo = ? ORDER BY orden ASC, id ASC');
        $st->execute([$tipo]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows) return $rows;
    } catch (Throwable $e) { /* tabla aún no disponible, devolvemos fallback */ }
    // Fallback hardcoded SOLO para los 5 tipos base, garantiza que el kanban
    // se renderiza aunque la tabla de fases no haya llegado a crearse.
    // Para flujos personalizados sin fases todavía, devolvemos lista vacía
    // (los hardcoded llevan slug/label/color/orden/is_final pero NO 'id').
    $builtin = ['COMPRA','VENTA','INQUILINO','PROPIETARIO','INVERSION_HOLDERS'];
    if (in_array(strtoupper($tipo), $builtin, true)) {
        return di_phases_fallback($tipo);
    }
    return [];
}

function di_phase_label(PDO $pdo, string $tipo, string $slug): string {
    try {
        // Primero en el flujo del tipo; si no, entre las fases genéricas ('ALL').
        $st = $pdo->prepare("SELECT label FROM mod_docuinmo_phases WHERE operacion_tipo IN (?, 'ALL') AND slug = ? ORDER BY CASE operacion_tipo WHEN 'ALL' THEN 1 ELSE 0 END LIMIT 1");
        $st->execute([$tipo, $slug]);
        $label = $st->fetchColumn();
        if ($label) return (string)$label;
    } catch (Throwable $e) {}
    foreach (di_phases_fallback($tipo) as $p) {
        if ((string)$p['slug'] === $slug) return (string)$p['label'];
    }
    return $slug;
}

function di_phases_fallback(string $tipo): array {
    $all = [
        'COMPRA' => [
            ['CAPTACION','Captación','blue',10,0],['BUSQUEDA_ACTIVA','Búsqueda activa','blue',20,0],
            ['FORMULARIO','Formulario','indigo',30,0],['DOCUMENTACION','Documentación','violet',40,0],
            ['VALIDACION','Validación','fuchsia',50,0],['NEGOCIACION','Negociación','amber',60,0],
            ['ACUERDO_INTERESADO','Propuesta / Señal','amber',70,0],['ARRAS','Contrato de Arras','orange',80,0],
            ['HIPOTECA','Gestión Hipotecaria','rose',90,0],['NOTARIA','Notaría y Firmas','rose',100,0],
            ['CIERRE','Cierre','emerald',110,0],['POSVENTA','Posventa','emerald',120,0],
            ['CERRADO','Finalizado','slate',130,1],['CANCELADO','Cancelado','slate',140,1],
        ],
        'VENTA' => [
            ['CAPTACION','Captación','blue',10,0],['VALORACION','Valoración','blue',20,0],
            ['FORMULARIO','Formulario inicial','indigo',30,0],['DOCUMENTACION','Documentación','violet',40,0],
            ['VALIDACION','Validación','fuchsia',50,0],['ACUERDO','Mandato/Exclusiva','amber',60,0],
            ['MARKETING_FORMULARIO','Brief Mkt','amber',70,0],['MARKETING_EJECUCION','Producción Mkt','amber',80,0],
            ['VISITAS','Registro de visitas','orange',90,0],['PREVENTA','Lanzamiento Preventa','orange',100,0],
            ['NEGOCIACION','Negociación','rose',110,0],['ARRAS','Contrato de Arras','rose',120,0],
            ['NOTARIA','Notaría y Firmas','rose',130,0],['CIERRE','Cierre','emerald',140,0],
            ['POSVENTA','Posventa','emerald',150,0],['CERRADO','Finalizado','slate',160,1],
            ['CANCELADO','Cancelado','slate',170,1],
        ],
        'INQUILINO' => [
            ['CAPTACION','Contacto inicial','blue',10,0],['FORMULARIO','Datos personales','indigo',20,0],
            ['DOCUMENTACION','Documentación inquilino','violet',30,0],['VALIDACION','Verificación solvencia','fuchsia',40,0],
            ['VISITAS','Visitas a inmuebles','amber',50,0],['NEGOCIACION','Negociación condiciones','amber',60,0],
            ['ACUERDO_INTERESADO','Reserva','orange',70,0],['CIERRE','Firma y entrega','emerald',80,0],
            ['POSVENTA','Seguimiento','emerald',90,0],['CERRADO','Finalizado','slate',100,1],
            ['CANCELADO','Cancelado','slate',110,1],
        ],
        'PROPIETARIO' => [
            ['CAPTACION','Captación de propiedad','blue',10,0],['VALORACION','Valoración de mercado','blue',20,0],
            ['FORMULARIO','Ficha de propiedad','indigo',30,0],['DOCUMENTACION','Documentación legal','violet',40,0],
            ['ACUERDO','Mandato de alquiler','amber',50,0],['MARKETING_FORMULARIO','Briefing marketing','amber',60,0],
            ['MARKETING_EJECUCION','Producción y anuncios','amber',70,0],['VISITAS','Registro de visitas','orange',80,0],
            ['NEGOCIACION','Filtro y negociación','rose',90,0],['CIERRE','Firma de contrato','emerald',100,0],
            ['POSVENTA','Gestión alquiler','emerald',110,0],['CERRADO','Finalizado','slate',120,1],
            ['CANCELADO','Cancelado','slate',130,1],
        ],
        'INVERSION_HOLDERS' => [
            ['CAPTACION','Perfilado de inversor','blue',10,0],['FORMULARIO','Criterios de inversión','indigo',20,0],
            ['DOCUMENTACION','KYC y Fondos','violet',30,0],['BUSQUEDA_ACTIVA','Búsqueda de activos','fuchsia',40,0],
            ['VALORACION','Análisis de ROI/Yield','amber',50,0],['VISITAS','Visitas técnicas','amber',60,0],
            ['NEGOCIACION','Oferta y negociación','rose',70,0],['ARRAS','Reserva de activo','rose',80,0],
            ['CIERRE','Cierre de compra','emerald',90,0],['POSVENTA','Gestión rentabilidad','emerald',100,0],
            ['CERRADO','Finalizado','slate',110,1],['CANCELADO','Cancelado','slate',120,1],
        ],
    ];
    $set = $all[$tipo] ?? $all['COMPRA'];
    $out = [];
    foreach ($set as $r) {
        $out[] = ['slug' => $r[0], 'label' => $r[1], 'color' => $r[2], 'orden' => $r[3], 'is_final' => $r[4]];
    }
    return $out;
}

// ── Codigos legibles ──────────────────────────────────────────────────────
function di_expediente_code(array $exp): string {
    if (!empty($exp['code'])) return (string)$exp['code'];
    $year = substr((string)($exp['created_at'] ?? date('Y-m-d')), 0, 4) ?: date('Y');
    return 'EXP-' . $year . '-' . str_pad((string)(int)($exp['id'] ?? 0), 4, '0', STR_PAD_LEFT);
}

// ── URL helper ────────────────────────────────────────────────────────────
function di_url(string $view, array $params = []): string {
    $base = 'router.php?view=' . urlencode($view);
    if ($params === []) return $base;
    foreach ($params as $k => $v) {
        if ($v === null || $v === '') continue;
        $base .= '&' . urlencode((string)$k) . '=' . urlencode((string)$v);
    }
    return $base;
}

// ── Sincroniza items del expediente desde la plantilla ────────────────────
function di_sync_template_items(PDO $pdo, int $expedienteId, string $operacionTipo): void {
    try {
        $stTpl = $pdo->prepare('SELECT phase, item_key, item_label, orden, obligatorio FROM mod_docuinmo_templates WHERE operacion_tipo = ? ORDER BY orden ASC, id ASC');
        $stTpl->execute([$operacionTipo]);
        foreach (($stTpl->fetchAll(PDO::FETCH_ASSOC) ?: []) as $tpl) {
            $stExists = $pdo->prepare('SELECT COUNT(*) FROM mod_docuinmo_expediente_items WHERE expediente_id = ? AND item_key = ? AND phase = ?');
            $stExists->execute([$expedienteId, (string)$tpl['item_key'], (string)$tpl['phase']]);
            if ((int)$stExists->fetchColumn() > 0) continue;
            $pdo->prepare('INSERT INTO mod_docuinmo_expediente_items (expediente_id, phase, item_key, item_label, obligatorio, orden) VALUES (?,?,?,?,?,?)')
                ->execute([$expedienteId, (string)$tpl['phase'], (string)$tpl['item_key'], (string)$tpl['item_label'], (int)$tpl['obligatorio'], (int)$tpl['orden']]);
        }
    } catch (Throwable $e) { /* tabla aún no disponible */ }
}

// ── Tab panel definitions for expediente detail ───────────────────────────
function di_tab_definitions(): array {
    return [
        'dashboard'      => ['label' => 'Estado',           'icon' => 'layout-dashboard'],
        'checklist'      => ['label' => 'Checklist',        'icon' => 'check-circle-2'],
        'resumen'        => ['label' => 'Resumen',          'icon' => 'folder-open'],
        'visitas'        => ['label' => 'Visitas',          'icon' => 'users'],
        'firmas'         => ['label' => 'Firmas',           'icon' => 'pen-square'],
        'documentos'     => ['label' => 'Documentos',       'icon' => 'file-text'],
        'colaboradores'  => ['label' => 'Colaboradores',    'icon' => 'user-plus'],
        'galeria'        => ['label' => 'Galería',          'icon' => 'images'],
        'alertas'        => ['label' => 'Alertas',          'icon' => 'alert-triangle'],
        'timeline'       => ['label' => 'Timeline',         'icon' => 'clock'],
        'vinculados'     => ['label' => 'Vinculados',       'icon' => 'link-2'],
        'financiero'     => ['label' => 'Financiero',       'icon' => 'calculator'],
        'notificaciones' => ['label' => 'Notificaciones',   'icon' => 'bell'],
        'historial'      => ['label' => 'Historial',        'icon' => 'history'],
    ];
}
