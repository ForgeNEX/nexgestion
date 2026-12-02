<?php
/**
 * Gestión de Prospectos y Clientes · helpers compartidos.
 *
 * Asume $pdo del router. Si se carga sin router (CLI/debug), se conecta al
 * preview de SQLite.
 *
 * @var PDO $pdo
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
if (!function_exists('ui_badge_skin_classes')) {
    function ui_badge_skin_classes(string $tone = 'neutral', string $variant = 'soft'): string {
        $classes = [
            'success' => 'bg-emerald-500/15 text-emerald-700 border-emerald-500/30',
            'info' => 'bg-blue-500/15 text-blue-700 border-blue-500/30',
            'warning' => 'bg-amber-500/15 text-amber-700 border-amber-500/30',
            'danger' => 'bg-rose-500/15 text-rose-700 border-rose-500/30',
            'neutral' => 'bg-secondary/10 text-secondary border-secondary/20',
        ];
        return $classes[$tone] ?? $classes['neutral'];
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

if (!isset($pdo) || !($pdo instanceof PDO)) {
    @require_once __DIR__ . '/../../db.php';
    /** @var PDO $pdo */
}

if (!function_exists('s')) {
    function s(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}

// Polyfills mb_* (entornos sin extensión mbstring — p. ej. el preview ligero).
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $str, $enc = null): string { return strtolower($str); }
}
if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $str, $enc = null): string { return strtoupper($str); }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $str, int $start, ?int $length = null, $enc = null): string {
        return $length === null ? substr($str, $start) : substr($str, $start, $length);
    }
}
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $str, $enc = null): int { return strlen($str); }
}
if (!function_exists('app_public_url')) {
    function app_public_url(string $alias, array $params = []): string {
        $query = ['public_alias' => trim(strtolower($alias), " \t\n\r\0\x0B/")];
        foreach ($params as $key => $value) {
            if ($value !== null) {
                $query[(string) $key] = (string) $value;
            }
        }
        return 'router.php?' . http_build_query($query);
    }
}
if (!function_exists('core_icon_attrs')) {
    function core_icon_attrs(string $name, string $classes = ''): string {
        $name = htmlspecialchars($name, ENT_QUOTES);
        $classes = htmlspecialchars($classes, ENT_QUOTES);
        return 'data-core-icon="' . $name . '" class="' . $classes . '"';
    }
}

// ── Bootstrap idempotente de esquema (MySQL + SQLite) ───────────────────────
if (!function_exists('gpc_bootstrap_schema')) {
    function gpc_bootstrap_schema(PDO $pdo): void {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $driver  = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            $isMy    = ($driver === 'mysql');
            $eng     = $isMy ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci" : "";
            $pk      = $isMy ? "INT UNSIGNED AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT";
            $intU    = $isMy ? "INT UNSIGNED" : "INTEGER";
            $bool    = $isMy ? "TINYINT(1)" : "INTEGER";
            $real    = $isMy ? "DECIMAL(10,7)" : "REAL";
            $txt     = $isMy ? "VARCHAR(255)" : "TEXT";
            $sht     = $isMy ? "VARCHAR(120)" : "TEXT";
            $sht40   = $isMy ? "VARCHAR(40)"  : "TEXT";
            $sht24   = $isMy ? "VARCHAR(24)"  : "TEXT";
            $sht16   = $isMy ? "VARCHAR(16)"  : "TEXT";
            $longTxt = $isMy ? "TEXT" : "TEXT";
            $datey   = $isMy ? "DATE" : "TEXT";
            $tsCur   = $isMy ? "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP" : "TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP";
            $tsUpd   = $isMy ? "DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP" : "TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP";
            $uniq    = fn(string $name, string $cols) => $isMy ? "UNIQUE KEY $name ($cols)" : "UNIQUE($cols)";

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_sectors (
                id $pk,
                parent_id $intU NULL,
                name $sht NOT NULL,
                slug $sht NOT NULL,
                color $sht16 NOT NULL DEFAULT '#6366f1',
                order_pos $intU NOT NULL DEFAULT 0,
                created_at $tsCur,
                " . $uniq('uq_gpc_sec_parent_slug', 'parent_id, slug') . "
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_tags (
                id $pk,
                name $sht NOT NULL,
                color $sht16 NOT NULL DEFAULT '#3B82F6',
                created_at $tsCur,
                " . $uniq('uq_gpc_tag_name', 'name') . "
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_kanban_stages (
                id $pk,
                sector_id $intU NULL,
                slug $sht NOT NULL,
                name $sht NOT NULL,
                color $sht24 NOT NULL DEFAULT 'indigo',
                order_pos $intU NOT NULL DEFAULT 0,
                is_first $bool NOT NULL DEFAULT 0,
                is_final $bool NOT NULL DEFAULT 0,
                created_at $tsCur,
                " . $uniq('uq_gpc_kstage', 'sector_id, slug') . "
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_followup_stages (
                id $pk,
                slug $sht NOT NULL,
                name $sht NOT NULL,
                color $sht24 NOT NULL DEFAULT 'amber',
                order_pos $intU NOT NULL DEFAULT 0,
                is_system $bool NOT NULL DEFAULT 0,
                created_at $tsCur,
                " . $uniq('uq_gpc_fstage_slug', 'slug') . "
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_prospects (
                id $pk,
                type $sht16 NOT NULL DEFAULT 'COMPANY',
                name $txt NOT NULL,
                company_name $txt NULL,
                mobile_phone $sht40 NULL,
                landline_phone $sht40 NULL,
                email $txt NULL,
                address $txt NULL,
                province $sht NULL,
                website $txt NULL,
                sector_id $intU NULL,
                subsector_id $intU NULL,
                latitude $real NULL,
                longitude $real NULL,
                section $sht24 NOT NULL DEFAULT 'PROSPECTS',
                kanban_stage_id $intU NULL,
                followup_stage_id $intU NULL,
                status $sht40 NOT NULL DEFAULT 'NUEVO',
                source $sht40 NULL,
                lead_score $sht16 NOT NULL DEFAULT 'cold',
                next_action_date $datey NULL,
                notes $longTxt NULL,
                created_by $intU NULL,
                created_at $tsCur,
                updated_at $tsUpd,
                last_contact_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_prospect_tags (
                prospect_id $intU NOT NULL,
                tag_id $intU NOT NULL,
                PRIMARY KEY (prospect_id, tag_id)
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_custom_fields (
                id $pk,
                field_key $sht NOT NULL,
                field_label $txt NOT NULL,
                field_type $sht24 NOT NULL DEFAULT 'text',
                options $longTxt NULL,
                required $bool NOT NULL DEFAULT 0,
                visible $bool NOT NULL DEFAULT 1,
                order_pos $intU NOT NULL DEFAULT 0,
                created_at $tsCur,
                " . $uniq('uq_gpc_cf_key', 'field_key') . "
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_custom_values (
                id $pk,
                prospect_id $intU NOT NULL,
                field_id $intU NOT NULL,
                valor $longTxt NULL,
                " . $uniq('uq_gpc_cv', 'prospect_id, field_id') . "
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_history (
                id $pk,
                prospect_id $intU NOT NULL,
                event_type $sht40 NOT NULL,
                message $longTxt NULL,
                meta $longTxt NULL,
                created_by $intU NULL,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_templates (
                id $pk,
                kind $sht24 NOT NULL,
                name $txt NOT NULL,
                subject $txt NULL,
                body $longTxt NOT NULL,
                body_json $longTxt NULL,
                sector_id $intU NULL,
                lang $sht16 NOT NULL DEFAULT 'es',
                is_default $bool NOT NULL DEFAULT 0,
                created_at $tsCur
            ) $eng");
            // Auto-añadir columnas si la tabla existía sin ellas
            $gpcAddCol = function(PDO $pdo, string $table, string $col, string $type) use ($isMy) {
                try {
                    if ($isMy) {
                        $r = $pdo->query("SHOW COLUMNS FROM `$table` LIKE '$col'")->fetch(PDO::FETCH_ASSOC);
                        if (!$r) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $type");
                    } else {
                        $info = $pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                        $has = false; foreach ($info as $c) if (strtolower((string)$c['name']) === strtolower($col)) { $has = true; break; }
                        if (!$has) $pdo->exec("ALTER TABLE $table ADD COLUMN $col $type");
                    }
                } catch (Throwable $e) {
                    @error_log("[mod_gpc] ALTER TABLE $table ADD $col falló: " . $e->getMessage());
                }
            };
            $gpcAddCol($pdo, 'mod_gpc_templates', 'body_json', $isMy ? 'TEXT NULL' : 'TEXT NULL');
            $gpcAddCol($pdo, 'mod_gpc_templates', 'lang',      $isMy ? "VARCHAR(16) NOT NULL DEFAULT 'es'" : "TEXT NOT NULL DEFAULT 'es'");
            $gpcAddCol($pdo, 'mod_gpc_prospects','lang',                $isMy ? 'VARCHAR(8) NULL'  : 'TEXT NULL');
            $gpcAddCol($pdo, 'mod_gpc_prospects','default_message',     $isMy ? 'TEXT NULL'        : 'TEXT NULL');
            $gpcAddCol($pdo, 'mod_gpc_prospects','last_contact_method', $isMy ? 'VARCHAR(24) NULL' : 'TEXT NULL');
            $gpcAddCol($pdo, 'mod_gpc_prospects','last_contact_at',     $isMy ? 'DATETIME NULL'    : 'TEXT NULL');

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_clients (
                id $pk,
                prospect_id $intU NULL,
                name $txt NOT NULL,
                company $txt NULL,
                email $txt NULL,
                phone $sht40 NULL,
                address $txt NULL,
                province $sht NULL,
                sector_id $intU NULL,
                notes $longTxt NULL,
                registered_at $tsCur,
                created_by $intU NULL
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_segments (
                id $pk,
                name $txt NOT NULL,
                filter_json $longTxt NOT NULL,
                description $txt NULL,
                created_by $intU NULL,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_rules (
                id $pk,
                name $txt NOT NULL,
                conditions_json $longTxt NOT NULL,
                actions_json $longTxt NOT NULL,
                enabled $bool NOT NULL DEFAULT 1,
                created_at $tsCur
            ) $eng");

            // Si la tabla existe con read_at NOT NULL (esquema legacy), la migramos.
            try {
                if (!$isMy) {
                    $info = $pdo->query("PRAGMA table_info(mod_gpc_notifications)")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    foreach ($info as $col) {
                        if (strtolower((string)$col['name']) === 'read_at' && (int)($col['notnull'] ?? 0) === 1) {
                            $pdo->exec("DROP TABLE IF EXISTS mod_gpc_notifications");
                            break;
                        }
                    }
                } else {
                    $row = $pdo->query("SHOW COLUMNS FROM mod_gpc_notifications LIKE 'read_at'")->fetch(PDO::FETCH_ASSOC) ?: [];
                    if ($row && stripos((string)($row['Null'] ?? ''), 'YES') === false) {
                        $pdo->exec("ALTER TABLE mod_gpc_notifications MODIFY COLUMN read_at DATETIME NULL");
                    }
                }
            } catch (Throwable $e) {}

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_notifications (
                id $pk,
                prospect_id $intU NULL,
                kind $sht40 NOT NULL,
                title $txt NOT NULL,
                body $longTxt NULL,
                severity $sht16 NOT NULL DEFAULT 'info',
                read_at " . ($isMy ? "DATETIME NULL" : "TEXT NULL") . ",
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_products (
                id $pk,
                name $txt NOT NULL,
                sku $sht NULL,
                category $sht NULL,
                price $real NOT NULL DEFAULT 0,
                currency $sht16 NOT NULL DEFAULT 'EUR',
                description $longTxt NULL,
                is_active $bool NOT NULL DEFAULT 1,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_prospect_products (
                id $pk,
                prospect_id $intU NOT NULL,
                product_id $intU NOT NULL,
                qty $real NOT NULL DEFAULT 1,
                unit_price $real NOT NULL DEFAULT 0,
                discount_pct $real NOT NULL DEFAULT 0,
                notes $longTxt NULL,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_pipeline_snapshots (
                id $pk,
                snapshot_date $datey NOT NULL,
                section $sht24 NOT NULL,
                sector_id $intU NULL,
                total_value $real NOT NULL DEFAULT 0,
                prospect_count $intU NOT NULL DEFAULT 0,
                created_at $tsCur
            ) $eng");

            // Migración: probability_pct en prospects
            $gpcAddCol($pdo, 'mod_gpc_prospects', 'probability_pct', $isMy ? 'INT NULL' : 'INTEGER NULL');
            $gpcAddCol($pdo, 'mod_gpc_prospects', 'estimated_amount', $isMy ? 'DECIMAL(14,2) NULL' : 'REAL NULL');

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_prospects_archive (
                id $pk,
                original_id $intU NOT NULL,
                name $txt NOT NULL,
                data_compressed $longTxt NOT NULL,
                size_original $intU NOT NULL DEFAULT 0,
                size_compressed $intU NOT NULL DEFAULT 0,
                archived_at $tsCur,
                archived_by $intU NULL,
                reason $txt NULL
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_note_replies (
                id $pk,
                parent_history_id $intU NOT NULL,
                prospect_id $intU NOT NULL,
                body $longTxt NOT NULL,
                created_by $intU NULL,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_template_history (
                id $pk,
                template_id $intU NOT NULL,
                kind $sht24 NOT NULL,
                name $txt NOT NULL,
                subject $txt NULL,
                body $longTxt NOT NULL,
                body_json $longTxt NULL,
                sector_id $intU NULL,
                lang $sht16 NOT NULL DEFAULT 'es',
                change_type $sht24 NOT NULL DEFAULT 'updated',
                changed_by $intU NULL,
                changed_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_template_variants (
                id $pk,
                template_id $intU NOT NULL,
                label $txt NOT NULL,
                body $longTxt NOT NULL,
                weight $intU NOT NULL DEFAULT 1,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_sla_rules (
                id $pk,
                sector_id $intU NULL,
                section $sht24 NOT NULL,
                max_hours_response $intU NOT NULL DEFAULT 24,
                max_hours_resolve $intU NULL,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_sector_grants (
                user_id $intU NOT NULL,
                sector_id $intU NOT NULL,
                role $sht16 NOT NULL DEFAULT 'edit',
                created_at $tsCur,
                PRIMARY KEY (user_id, sector_id)
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_campaigns (
                id $pk,
                name $txt NOT NULL,
                segment_id $intU NULL,
                status $sht24 NOT NULL DEFAULT 'draft',
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_campaign_steps (
                id $pk,
                campaign_id $intU NOT NULL,
                step_order $intU NOT NULL DEFAULT 1,
                delay_days $intU NOT NULL DEFAULT 0,
                template_id $intU NULL,
                condition_json $longTxt NULL,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_campaign_runs (
                id $pk,
                campaign_id $intU NOT NULL,
                prospect_id $intU NOT NULL,
                current_step $intU NOT NULL DEFAULT 0,
                last_run_at $tsCur,
                status $sht24 NOT NULL DEFAULT 'pending',
                started_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_score_rules (
                id $pk,
                name $txt NOT NULL,
                event_type $sht40 NOT NULL,
                days_window $intU NOT NULL DEFAULT 30,
                min_count $intU NOT NULL DEFAULT 1,
                points INTEGER NOT NULL DEFAULT 0,
                enabled $bool NOT NULL DEFAULT 1,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_webhook_queue (
                id $pk,
                webhook_id $intU NOT NULL,
                event $sht NOT NULL,
                payload $longTxt NOT NULL,
                attempts $intU NOT NULL DEFAULT 0,
                next_try_at $tsCur,
                status $sht24 NOT NULL DEFAULT 'pending',
                last_response $longTxt NULL,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_webhooks (
                id $pk,
                url $txt NOT NULL,
                events_json $longTxt NOT NULL,
                secret $sht NULL,
                enabled $bool NOT NULL DEFAULT 1,
                last_status $sht40 NULL,
                last_at $tsCur,
                created_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_ticket_links (
                id $pk,
                prospect_id $intU NOT NULL,
                external_id $intU NULL,
                title $txt NOT NULL,
                status $sht24 NOT NULL DEFAULT 'open',
                priority $sht16 NOT NULL DEFAULT 'normal',
                body $longTxt NULL,
                created_by $intU NULL,
                created_at $tsCur,
                updated_at $tsCur
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_assignments (
                prospect_id $intU NOT NULL,
                user_id     $intU NOT NULL,
                role        $sht24 NOT NULL DEFAULT 'owner',
                assigned_at $tsCur,
                PRIMARY KEY (prospect_id, user_id)
            ) $eng");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_settings (
                id $pk,
                clave $sht NOT NULL,
                valor $longTxt NULL,
                updated_at $tsCur,
                " . $uniq('uq_gpc_setting_clave', 'clave') . "
            ) $eng");

            gpc_seed_defaults($pdo);
            gpc_score_seed_defaults($pdo);
        } catch (Throwable $e) {
            // No interrumpir el render por errores de bootstrap; el flash mostrará el problema real.
        }
    }
}

// ── Seeds idempotentes ──────────────────────────────────────────────────────
if (!function_exists('gpc_seed_defaults')) {
    function gpc_seed_defaults(PDO $pdo): void {
        // settings
        try {
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM mod_gpc_settings')->fetchColumn();
            if ($cnt === 0) {
                $defaults = [
                    ['default_phone_prefix', '+34'],
                    ['enter_to_next_field',  '1'],
                    ['ai_enabled',           '0'],
                    ['ai_classify_enabled',  '0'],
                    ['ai_draft_enabled',     '0'],
                    ['ai_summary_enabled',   '0'],
                    ['ai_enrichment_enabled','0'],
                    ['ai_best_channel_enabled','0'],
                    ['kanban_default_view',  'all'],
                    ['whatsapp_group_endpoint',''],
                    ['confetti_on_conversion','1'],
                    ['reminders_default_days_before', '3'],
                ];
                $st = $pdo->prepare('INSERT INTO mod_gpc_settings (clave, valor) VALUES (?, ?)');
                foreach ($defaults as $r) { try { $st->execute($r); } catch (Throwable $e) {} }
            }
        } catch (Throwable $e) {}

        // sectores + subsectores demo
        try {
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM mod_gpc_sectors')->fetchColumn();
            if ($cnt === 0) {
                $sectors = [
                    ['Hostelería',  'hosteleria',  '#F59E0B', 10, [
                        ['Restaurantes', 'restaurantes'],
                        ['Bares y cafeterías', 'bares-cafeterias'],
                        ['Hoteles', 'hoteles'],
                    ]],
                    ['Retail',       'retail',     '#10B981', 20, [
                        ['Moda', 'moda'],
                        ['Electrónica', 'electronica'],
                        ['Alimentación', 'alimentacion'],
                    ]],
                    ['Servicios',    'servicios',  '#6366F1', 30, [
                        ['Asesoría / Gestoría', 'asesoria-gestoria'],
                        ['Consultoría', 'consultoria'],
                        ['Marketing y publicidad', 'marketing-publicidad'],
                    ]],
                    ['Salud',        'salud',      '#EF4444', 40, [
                        ['Clínicas', 'clinicas'],
                        ['Farmacias', 'farmacias'],
                    ]],
                    ['Construcción', 'construccion', '#0EA5E9', 50, [
                        ['Reformas', 'reformas'],
                        ['Promotoras', 'promotoras'],
                    ]],
                    ['Otros',        'otros',      '#94A3B8', 999, []],
                ];
                $stS = $pdo->prepare('INSERT INTO mod_gpc_sectors (parent_id, name, slug, color, order_pos) VALUES (NULL,?,?,?,?)');
                $stSub = $pdo->prepare('INSERT INTO mod_gpc_sectors (parent_id, name, slug, color, order_pos) VALUES (?,?,?,?,?)');
                foreach ($sectors as $s) {
                    try { $stS->execute([$s[0], $s[1], $s[2], $s[3]]); } catch (Throwable $e) { continue; }
                    $secId = (int)$pdo->lastInsertId();
                    $i = 10;
                    foreach (($s[4] ?? []) as $sub) {
                        try { $stSub->execute([$secId, $sub[0], $sub[1], $s[2], $i]); } catch (Throwable $e) {}
                        $i += 10;
                    }
                }
            }
        } catch (Throwable $e) {}

        // tags demo
        try {
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM mod_gpc_tags')->fetchColumn();
            if ($cnt === 0) {
                $tags = [
                    ['Caliente','#EF4444'],
                    ['Recontactar Q4','#F59E0B'],
                    ['Referido','#10B981'],
                    ['Importado','#64748B'],
                ];
                $st = $pdo->prepare('INSERT INTO mod_gpc_tags (name, color) VALUES (?, ?)');
                foreach ($tags as $r) { try { $st->execute($r); } catch (Throwable $e) {} }
            }
        } catch (Throwable $e) {}

        // etapas Kanban (globales) — idempotente por slug
        try {
            $stages = [
                ['first_contact', 'Primer contacto',  'indigo',  10, 1, 0],
                ['contactado',    'Contactado',       'emerald', 15, 0, 0],
                ['info_enviada',  'Info enviada',     'blue',    20, 0, 0],
                ['llamada_hecha', 'Llamada hecha',    'violet',  30, 0, 0],
                ['propuesta',     'Propuesta enviada','amber',   40, 0, 0],
                ['negociacion',   'Negociación',      'orange',  50, 0, 0],
                ['ganado',        'Ganado',           'emerald', 60, 0, 1],
                ['perdido',       'Perdido',          'slate',   70, 0, 1],
            ];
            $stChk = $pdo->prepare('SELECT COUNT(*) FROM mod_gpc_kanban_stages WHERE sector_id IS NULL AND slug = ?');
            $stIns = $pdo->prepare('INSERT INTO mod_gpc_kanban_stages (sector_id, slug, name, color, order_pos, is_first, is_final) VALUES (NULL,?,?,?,?,?,?)');
            foreach ($stages as $r) {
                try {
                    $stChk->execute([$r[0]]);
                    if ((int)$stChk->fetchColumn() === 0) $stIns->execute($r);
                } catch (Throwable $e) {}
            }
        } catch (Throwable $e) {}

        // etapas seguimiento
        try {
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM mod_gpc_followup_stages')->fetchColumn();
            if ($cnt === 0) {
                $stages = [
                    ['recontactar_ahora_no', 'No interesa ahora, recontactar', 'amber',   10, 1],
                    ['interesado_no_aun',    'Interesado pero aún no',          'orange',  20, 1],
                    ['no_interesa',          'No interesa',                     'slate',   30, 1],
                    ['campana_estacional',   'Campaña estacional',              'fuchsia', 40, 0],
                ];
                $st = $pdo->prepare('INSERT INTO mod_gpc_followup_stages (slug, name, color, order_pos, is_system) VALUES (?,?,?,?,?)');
                foreach ($stages as $r) { try { $st->execute($r); } catch (Throwable $e) {} }
            }
        } catch (Throwable $e) {}

        // plantillas mensaje
        try {
            $cnt = (int)$pdo->query('SELECT COUNT(*) FROM mod_gpc_templates')->fetchColumn();
            if ($cnt === 0) {
                $tpls = [
                    ['whatsapp', 'Primer contacto WhatsApp', null, "Hola {name} 👋, soy {agent} de {company}. Te escribo porque trabajamos con negocios de {sector} y nos encantaría contarte cómo podemos ayudarte. ¿Te viene bien una llamada breve esta semana?", 0],
                    ['email',    'Primer contacto Email',    'Hola desde {company}', "Hola {name},\n\nSoy {agent} de {company}. Te escribo porque ayudamos a empresas de {sector} a mejorar X. Si te encaja, podemos comentar por teléfono cuando te venga bien.\n\nUn saludo,\n{agent}", 1],
                    ['call_script','Guion llamada inicial',  null, "Saludo · Preséntate · Pregunta abierta sobre situación actual · Escucha · Propón siguiente paso (envío de info / reunión).", 0],
                ];
                $st = $pdo->prepare('INSERT INTO mod_gpc_templates (kind, name, subject, body, is_default) VALUES (?,?,?,?,?)');
                foreach ($tpls as $r) { try { $st->execute($r); } catch (Throwable $e) {} }
            }
        } catch (Throwable $e) {}
    }
}

gpc_bootstrap_schema($pdo);

// ── Constantes / catálogos ──────────────────────────────────────────────────
function gpc_module_slug(): string { return 'gestion_prospectos_clientes'; }

function gpc_section_catalog(): array {
    return [
        'PROSPECTS'  => ['label' => 'En prospectos', 'color' => 'slate'],
        'KANBAN'     => ['label' => 'En kanban',     'color' => 'indigo'],
        'FOLLOWUP'   => ['label' => 'En seguimiento','color' => 'amber'],
        'CLIENTS'    => ['label' => 'Cliente',       'color' => 'emerald'],
        'DISCARDED'  => ['label' => 'Descartado',    'color' => 'rose'],
    ];
}

function gpc_type_catalog(): array {
    return [
        'COMPANY'    => 'Empresa',
        'PERSON'     => 'Persona',
        'FREELANCER' => 'Autónomo',
    ];
}

// ── Productos / Servicios ─────────────────────────────────────────────────
function gpc_products_all(PDO $pdo, bool $onlyActive = false): array {
    try {
        $sql = "SELECT id, name, sku, category, price, currency, description, is_active
                FROM mod_gpc_products" . ($onlyActive ? " WHERE is_active = 1" : "") . "
                ORDER BY category, name";
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

function gpc_products_for_prospect(PDO $pdo, int $prospectId): array {
    try {
        $st = $pdo->prepare("SELECT pp.id AS link_id, pp.qty, pp.unit_price, pp.discount_pct, pp.notes,
                                    p.id, p.name, p.sku, p.category, p.currency
                             FROM mod_gpc_prospect_products pp
                             JOIN mod_gpc_products p ON p.id = pp.product_id
                             WHERE pp.prospect_id = ?
                             ORDER BY pp.id ASC");
        $st->execute([$prospectId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

function gpc_quote_totals(array $items, float $vatPct = 21.0): array {
    $subtotal = 0; $discountTotal = 0;
    foreach ($items as $it) {
        $line = (float)$it['qty'] * (float)$it['unit_price'];
        $discount = $line * ((float)$it['discount_pct'] / 100);
        $subtotal += $line;
        $discountTotal += $discount;
    }
    $base = $subtotal - $discountTotal;
    $vat = $base * ($vatPct / 100);
    return [
        'subtotal' => round($subtotal, 2),
        'discount' => round($discountTotal, 2),
        'base'     => round($base, 2),
        'vat_pct'  => $vatPct,
        'vat'      => round($vat, 2),
        'total'    => round($base + $vat, 2),
    ];
}

/** Devuelve monto estimado: priorizamos productos asignados, fallback a estimated_amount manual. */
function gpc_prospect_amount(PDO $pdo, array $prospect): float {
    $lines = gpc_products_for_prospect($pdo, (int)$prospect['id']);
    if ($lines) return (float)gpc_quote_totals($lines)['total'];
    return (float)($prospect['estimated_amount'] ?? 0);
}

function gpc_prospect_probability(array $prospect): int {
    if (isset($prospect['probability_pct']) && $prospect['probability_pct'] !== null && $prospect['probability_pct'] !== '') return (int)$prospect['probability_pct'];
    return gpc_default_probability((string)($prospect['section'] ?? 'PROSPECTS'));
}

function gpc_default_probability(string $section): int {
    return match ($section) {
        'PROSPECTS' => 10,
        'KANBAN'    => 30,
        'FOLLOWUP'  => 50,
        'CLIENTS'   => 100,
        default     => 0,
    };
}

// ── SLAs por sector + sección ─────────────────────────────────────────────
function gpc_sla_rules_all(PDO $pdo): array {
    try {
        return $pdo->query("SELECT r.id, r.sector_id, r.section, r.max_hours_response, r.max_hours_resolve, s.name AS sector_name, s.color
                            FROM mod_gpc_sla_rules r LEFT JOIN mod_gpc_sectors s ON s.id = r.sector_id
                            ORDER BY r.sector_id NULLS LAST, r.section ASC")
            ->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        try {
            // MySQL no soporta NULLS LAST en order — fallback
            return $pdo->query("SELECT r.id, r.sector_id, r.section, r.max_hours_response, r.max_hours_resolve, s.name AS sector_name, s.color
                                FROM mod_gpc_sla_rules r LEFT JOIN mod_gpc_sectors s ON s.id = r.sector_id
                                ORDER BY r.section ASC")
                ->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e2) { return []; }
    }
}

/** Devuelve el SLA aplicable a un prospecto, o null si no hay. */
function gpc_sla_for_prospect(PDO $pdo, array $prospect): ?array {
    $section = (string)($prospect['section'] ?? '');
    $sectorId = (int)($prospect['sector_id'] ?? 0) ?: null;
    try {
        // 1. Match exacto sector + section
        if ($sectorId) {
            $st = $pdo->prepare("SELECT max_hours_response, max_hours_resolve FROM mod_gpc_sla_rules WHERE sector_id = ? AND section = ? LIMIT 1");
            $st->execute([$sectorId, $section]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) return $row;
        }
        // 2. Sector global (NULL) + section
        $st = $pdo->prepare("SELECT max_hours_response, max_hours_resolve FROM mod_gpc_sla_rules WHERE sector_id IS NULL AND section = ? LIMIT 1");
        $st->execute([$section]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
    } catch (Throwable $e) {}
    return null;
}

/**
 * Estado del SLA: ['status' => 'ok|warning|breach|none', 'hours_elapsed', 'hours_max', 'pct'].
 * - ok       <= 70%
 * - warning  70%-100%
 * - breach   > 100%
 */
function gpc_sla_status(PDO $pdo, array $prospect): array {
    $sla = gpc_sla_for_prospect($pdo, $prospect);
    if (!$sla) return ['status' => 'none', 'hours_elapsed' => 0, 'hours_max' => 0, 'pct' => 0];
    $ref = $prospect['last_contact_at'] ?? $prospect['created_at'] ?? null;
    if (!$ref) return ['status' => 'none', 'hours_elapsed' => 0, 'hours_max' => 0, 'pct' => 0];
    $hoursElapsed = max(0, (time() - strtotime((string)$ref)) / 3600);
    $hoursMax = max(1, (int)$sla['max_hours_response']);
    $pct = (int)round($hoursElapsed * 100 / $hoursMax);
    $status = $pct > 100 ? 'breach' : ($pct >= 70 ? 'warning' : 'ok');
    return ['status' => $status, 'hours_elapsed' => round($hoursElapsed, 1), 'hours_max' => $hoursMax, 'pct' => $pct];
}

function gpc_sla_tone(string $status): string {
    return match ($status) {
        'ok' => 'success',
        'warning' => 'warning',
        'breach' => 'danger',
        default => 'neutral',
    };
}

function gpc_sla_classes(string $status): string {
    return ui_badge_skin_classes(gpc_sla_tone($status), 'soft');
}

// ── Replies threaded en notas ─────────────────────────────────────────────
function gpc_note_replies(PDO $pdo, int $historyId): array {
    try {
        $st = $pdo->prepare("SELECT r.id, r.body, r.created_by, r.created_at, u.name AS user_name
                             FROM mod_gpc_note_replies r LEFT JOIN users u ON u.id = r.created_by
                             WHERE r.parent_history_id = ? ORDER BY r.id ASC");
        $st->execute([$historyId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

function gpc_note_replies_for_prospect(PDO $pdo, int $prospectId): array {
    try {
        $st = $pdo->prepare("SELECT r.id, r.parent_history_id, r.body, r.created_by, r.created_at, u.name AS user_name
                             FROM mod_gpc_note_replies r LEFT JOIN users u ON u.id = r.created_by
                             WHERE r.prospect_id = ? ORDER BY r.id ASC");
        $st->execute([$prospectId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $byParent = [];
        foreach ($rows as $r) {
            $byParent[(int)$r['parent_history_id']][] = $r;
        }
        return $byParent;
    } catch (Throwable $e) { return []; }
}

// ── Versionado de plantillas ──────────────────────────────────────────────
function gpc_template_snapshot(PDO $pdo, int $templateId, string $changeType = 'updated'): void {
    try {
        $st = $pdo->prepare("SELECT kind, name, subject, body, body_json, sector_id, lang FROM mod_gpc_templates WHERE id = ? LIMIT 1");
        $st->execute([$templateId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return;
        $userId = (int)($_SESSION['user_id'] ?? 0) ?: null;
        $pdo->prepare("INSERT INTO mod_gpc_template_history (template_id, kind, name, subject, body, body_json, sector_id, lang, change_type, changed_by)
                       VALUES (?,?,?,?,?,?,?,?,?,?)")
            ->execute([$templateId, $row['kind'], $row['name'], $row['subject'], $row['body'], $row['body_json'], $row['sector_id'], $row['lang'] ?? 'es', $changeType, $userId]);
    } catch (Throwable $e) {}
}

function gpc_template_history_list(PDO $pdo, int $templateId): array {
    try {
        $st = $pdo->prepare("SELECT h.id, h.kind, h.name, h.subject, h.body, h.lang, h.change_type, h.changed_by, h.changed_at, u.name AS user_name
                             FROM mod_gpc_template_history h
                             LEFT JOIN users u ON u.id = h.changed_by
                             WHERE h.template_id = ?
                             ORDER BY h.id DESC LIMIT 50");
        $st->execute([$templateId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

// ── Plantillas A/B · variantes ────────────────────────────────────────────
function gpc_template_variants(PDO $pdo, int $templateId): array {
    try {
        $st = $pdo->prepare("SELECT id, label, body, weight FROM mod_gpc_template_variants WHERE template_id = ? ORDER BY id ASC");
        $st->execute([$templateId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

/** Selecciona una variante (weighted random) o null si no hay. */
function gpc_pick_template_variant(PDO $pdo, int $templateId): ?array {
    $vars = gpc_template_variants($pdo, $templateId);
    if (!$vars) return null;
    $sum = 0; foreach ($vars as $v) $sum += max(1, (int)$v['weight']);
    if ($sum <= 0) return $vars[0];
    $r = random_int(1, $sum);
    $acc = 0;
    foreach ($vars as $v) {
        $acc += max(1, (int)$v['weight']);
        if ($r <= $acc) return $v;
    }
    return $vars[count($vars) - 1];
}

// ── Permisos granulares por sector ────────────────────────────────────────
/**
 * Devuelve los sector_ids a los que el usuario logueado puede acceder.
 * Null = acceso completo (no hay restricciones). Vacío = ninguno (sin
 * permisos asignados pero el sistema usa filtro restrictivo).
 */
function gpc_user_allowed_sectors(PDO $pdo, ?int $userId = null): ?array {
    $userId = $userId ?? ((int)($_SESSION['user_id'] ?? 0));
    if ($userId <= 0) return null; // Sin sesión = sin filtro (entornos preview)
    try {
        // Si NO existe ningún grant del usuario en la tabla, no hay restricción.
        $st = $pdo->prepare("SELECT COUNT(*) FROM mod_gpc_sector_grants WHERE user_id = ?");
        $st->execute([$userId]);
        $n = (int)$st->fetchColumn();
        if ($n === 0) return null;
        $st = $pdo->prepare("SELECT sector_id FROM mod_gpc_sector_grants WHERE user_id = ?");
        $st->execute([$userId]);
        $sectors = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
        return array_map('intval', $sectors);
    } catch (Throwable $e) { return null; }
}

/**
 * Helper SQL para añadir restricción WHERE por sectores autorizados.
 * No hace nada si el usuario tiene acceso completo (null).
 */
function gpc_apply_sector_filter(PDO $pdo, array &$where, array &$params, string $alias = 'p.'): void {
    $sectors = gpc_user_allowed_sectors($pdo);
    if ($sectors === null) return;
    if (!$sectors) {
        // No tiene grants → no ve nada
        $where[] = "1 = 0";
        return;
    }
    $in = implode(',', array_fill(0, count($sectors), '?'));
    $where[] = "({$alias}sector_id IN ($in) OR {$alias}sector_id IS NULL)";
    array_push($params, ...$sectors);
}

function gpc_sector_grant_role(PDO $pdo, int $sectorId, ?int $userId = null): ?string {
    $userId = $userId ?? ((int)($_SESSION['user_id'] ?? 0));
    if ($userId <= 0) return null;
    try {
        $st = $pdo->prepare("SELECT role FROM mod_gpc_sector_grants WHERE user_id = ? AND sector_id = ? LIMIT 1");
        $st->execute([$userId, $sectorId]);
        return (string)($st->fetchColumn() ?: null);
    } catch (Throwable $e) { return null; }
}

// ── Lead scoring automático ───────────────────────────────────────────────
function gpc_score_seed_defaults(PDO $pdo): void {
    try {
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_score_rules")->fetchColumn();
        if ($cnt > 0) return;
        $defaults = [
            ['Contactado en últimos 7d',       'contacted',         7,  1,  5],
            ['Nota o interacción reciente',    'note',              14, 1,  2],
            ['Cambio de etapa Kanban reciente','stage_changed',     14, 1,  3],
            ['Convertido a cliente',           'converted',         60, 1, 20],
            ['Fecha de seguimiento vencida',   'date_expired',      30, 1, -3],
            ['Descartado',                     'discarded',         90, 1,-15],
        ];
        $st = $pdo->prepare('INSERT INTO mod_gpc_score_rules (name, event_type, days_window, min_count, points) VALUES (?,?,?,?,?)');
        foreach ($defaults as $r) { try { $st->execute($r); } catch (Throwable $e) {} }
    } catch (Throwable $e) {}
}

/**
 * Recalcula el lead score de un prospecto sumando las reglas habilitadas.
 * Mapeo final: ≥15 hot, ≥5 warm, resto cold. Devuelve [old, new, total_points].
 */
function gpc_recalculate_lead_score(PDO $pdo, int $prospectId): array {
    try {
        $rules = $pdo->query("SELECT id, name, event_type, days_window, min_count, points FROM mod_gpc_score_rules WHERE enabled = 1")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { $rules = []; }

    $total = 0;
    foreach ($rules as $rule) {
        try {
            $cntSt = $pdo->prepare("SELECT COUNT(*) FROM mod_gpc_history
                                    WHERE prospect_id = ? AND event_type = ?
                                      AND created_at >= datetime('now', ?)");
            $cntSt->execute([$prospectId, (string)$rule['event_type'], '-' . (int)$rule['days_window'] . ' days']);
            $cnt = (int)$cntSt->fetchColumn();
            if ($cnt >= (int)$rule['min_count']) $total += (int)$rule['points'];
        } catch (Throwable $e) {}
    }

    $score = $total >= 15 ? 'hot' : ($total >= 5 ? 'warm' : 'cold');

    try {
        $cur = $pdo->prepare("SELECT lead_score FROM mod_gpc_prospects WHERE id = ? LIMIT 1");
        $cur->execute([$prospectId]);
        $old = (string)($cur->fetchColumn() ?: 'cold');
        if ($old !== $score) {
            $pdo->prepare("UPDATE mod_gpc_prospects SET lead_score = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$score, $prospectId]);
            gpc_log_event($pdo, $prospectId, 'lead_score_changed', "Score: $old → $score ($total pts)", ['old' => $old, 'new' => $score, 'points' => $total]);
        }
        return ['old' => $old, 'new' => $score, 'total' => $total];
    } catch (Throwable $e) {
        return ['old' => 'cold', 'new' => $score, 'total' => $total];
    }
}

function gpc_score_recompute_batch(PDO $pdo, int $limit = 500): array {
    $stats = ['processed' => 0, 'changed' => 0];
    try {
        $st = $pdo->prepare("SELECT id FROM mod_gpc_prospects WHERE section IN ('PROSPECTS','KANBAN','FOLLOWUP') ORDER BY updated_at DESC LIMIT ?");
        $st->execute([$limit]);
        $ids = $st->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) { return $stats; }
    foreach ($ids as $pid) {
        $stats['processed']++;
        $r = gpc_recalculate_lead_score($pdo, (int)$pid);
        if ($r['old'] !== $r['new']) $stats['changed']++;
    }
    return $stats;
}

// ── OAuth helpers ──────────────────────────────────────────────────────────
function gpc_oauth_provider_config(string $provider): array {
    return match ($provider) {
        'hubspot' => [
            'authorize'   => 'https://app.hubspot.com/oauth/authorize',
            'token'       => 'https://api.hubapi.com/oauth/v1/token',
            'scopes'      => 'crm.objects.contacts.read crm.objects.contacts.write',
        ],
        'pipedrive' => [
            'authorize'   => 'https://oauth.pipedrive.com/oauth/authorize',
            'token'       => 'https://oauth.pipedrive.com/oauth/token',
            'scopes'      => 'contacts:full',
        ],
        default => [],
    };
}

function gpc_oauth_status(PDO $pdo, string $provider): array {
    $prefix = 'crm_oauth_' . $provider . '_';
    $access = (string)gpc_get_setting($pdo, $prefix . 'access_token', '');
    $expires = (int)gpc_get_setting($pdo, $prefix . 'expires_at', 0);
    return [
        'connected' => $access !== '',
        'expires_at'=> $expires,
        'expired'   => $expires > 0 && $expires < time(),
        'remaining' => max(0, $expires - time()),
    ];
}

function gpc_oauth_refresh(PDO $pdo, string $provider): bool {
    $cfg = gpc_oauth_provider_config($provider);
    if (!$cfg) return false;
    $prefix = 'crm_oauth_' . $provider . '_';
    $refresh = (string)gpc_get_setting($pdo, $prefix . 'refresh_token', '');
    $clientId = (string)gpc_get_setting($pdo, $prefix . 'client_id', '');
    $clientSecret = (string)gpc_get_setting($pdo, $prefix . 'client_secret', '');
    if ($refresh === '' || $clientId === '' || $clientSecret === '') return false;

    $params = http_build_query([
        'grant_type'    => 'refresh_token',
        'refresh_token' => $refresh,
        'client_id'     => $clientId,
        'client_secret' => $clientSecret,
    ]);
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => $params, 'timeout' => 5, 'ignore_errors' => true,
    ]]);
    $resp = @file_get_contents($cfg['token'], false, $ctx);
    if ($resp === false) return false;
    $d = json_decode($resp, true);
    if (!is_array($d) || empty($d['access_token'])) return false;
    gpc_set_setting($pdo, $prefix . 'access_token', (string)$d['access_token']);
    if (!empty($d['refresh_token'])) gpc_set_setting($pdo, $prefix . 'refresh_token', (string)$d['refresh_token']);
    if (!empty($d['expires_in'])) gpc_set_setting($pdo, $prefix . 'expires_at', (string)(time() + (int)$d['expires_in']));
    return true;
}

function gpc_crm_providers_catalog(): array {
    return [
        'none'      => 'Ninguno (desactivado)',
        'hubspot'   => 'HubSpot CRM',
        'pipedrive' => 'Pipedrive',
        'custom'    => 'Endpoint genérico',
    ];
}

/**
 * Exporta un prospecto al CRM externo configurado.
 *
 * @return array ['ok' => bool, 'provider' => string, 'external_id' => int|null, 'status' => string, 'error' => string|null]
 */
function gpc_crm_export(PDO $pdo, int $prospectId): array {
    $provider = (string)gpc_get_setting($pdo, 'crm_export_provider', 'none');
    $token    = (string)gpc_get_setting($pdo, 'crm_export_token', '');
    $endpoint = (string)gpc_get_setting($pdo, 'crm_export_endpoint', '');
    $domain   = (string)gpc_get_setting($pdo, 'crm_export_pipedrive_domain', '');

    if ($provider === 'none' || $provider === '') {
        return ['ok' => false, 'provider' => 'none', 'external_id' => null, 'status' => 'disabled', 'error' => 'CRM externo no configurado'];
    }
    if ($token === '' && $provider !== 'custom') {
        return ['ok' => false, 'provider' => $provider, 'external_id' => null, 'status' => 'no_token', 'error' => 'Falta token'];
    }

    try {
        $st = $pdo->prepare("SELECT p.name, p.company_name, p.email, p.mobile_phone, p.landline_phone, p.address, p.province,
                                    s.name AS sector_name
                             FROM mod_gpc_prospects p
                             LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
                             WHERE p.id = ? LIMIT 1");
        $st->execute([$prospectId]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { $p = null; }
    if (!$p) return ['ok' => false, 'provider' => $provider, 'external_id' => null, 'status' => 'prospect_not_found', 'error' => 'Prospecto no encontrado'];

    $url = ''; $body = ''; $headers = "Content-Type: application/json\r\nAccept: application/json\r\n";

    switch ($provider) {
        case 'hubspot':
            $parts = preg_split('/\s+/u', trim((string)$p['name']));
            $firstname = $parts[0] ?? '';
            $lastname  = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : '';
            $url = 'https://api.hubapi.com/crm/v3/objects/contacts';
            $body = json_encode(['properties' => array_filter([
                'firstname' => $firstname, 'lastname' => $lastname,
                'email'     => $p['email'] ?? null,
                'phone'     => $p['mobile_phone'] ?? $p['landline_phone'] ?? null,
                'company'   => $p['company_name'] ?? null,
                'address'   => $p['address'] ?? null,
                'state'     => $p['province'] ?? null,
                'industry'  => $p['sector_name'] ?? null,
                'lifecyclestage' => 'lead',
            ])], JSON_UNESCAPED_UNICODE);
            $headers .= "Authorization: Bearer $token\r\n";
            break;
        case 'pipedrive':
            if ($domain === '') return ['ok' => false, 'provider' => $provider, 'external_id' => null, 'status' => 'no_domain', 'error' => 'Falta dominio Pipedrive'];
            $url = "https://$domain.pipedrive.com/api/v1/persons?api_token=" . urlencode($token);
            $body = json_encode(array_filter([
                'name'  => $p['name'] ?? '',
                'email' => $p['email'] ? [$p['email']] : null,
                'phone' => $p['mobile_phone'] ? [$p['mobile_phone']] : null,
                'org_name' => $p['company_name'] ?? null,
            ]), JSON_UNESCAPED_UNICODE);
            break;
        case 'custom':
            if (!filter_var($endpoint, FILTER_VALIDATE_URL)) return ['ok' => false, 'provider' => $provider, 'external_id' => null, 'status' => 'no_endpoint', 'error' => 'Endpoint inválido'];
            $url = $endpoint;
            $body = json_encode([
                'source' => 'gestion_prospectos_clientes',
                'prospect_id' => $prospectId,
                'contact' => $p,
            ], JSON_UNESCAPED_UNICODE);
            if ($token !== '') $headers .= "X-Api-Token: $token\r\n";
            break;
    }

    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => $headers, 'content' => $body,
        'timeout' => 5, 'ignore_errors' => true,
    ]]);
    $resp = @file_get_contents($url, false, $ctx);
    $code = null;
    if (isset($http_response_header[0]) && preg_match('~HTTP/\S+\s+(\d{3})~', (string)$http_response_header[0], $m)) {
        $code = (int)$m[1];
    }

    $externalId = null;
    if (is_string($resp)) {
        $d = json_decode($resp, true);
        if (is_array($d)) {
            $externalId = (int)($d['id'] ?? $d['vid'] ?? $d['data']['id'] ?? 0) ?: null;
        }
    }

    $ok = ($code !== null && $code < 400);
    $status = $code ? 'http_' . $code : 'no_response';

    gpc_log_event($pdo, $prospectId, 'crm_exported', "Exportado a $provider ($status)", [
        'provider'    => $provider,
        'external_id' => $externalId,
        'http_code'   => $code,
    ]);

    return ['ok' => $ok, 'provider' => $provider, 'external_id' => $externalId, 'status' => $status, 'error' => $ok ? null : 'Respuesta no satisfactoria'];
}

function gpc_languages_catalog(): array {
    return [
        'es' => 'Español',
        'en' => 'English',
        'fr' => 'Français',
        'pt' => 'Português',
        'de' => 'Deutsch',
        'it' => 'Italiano',
    ];
}

function gpc_lead_score_tone(string $score): string {
    return match (strtolower($score)) {
        'hot' => 'danger',
        'warm' => 'warning',
        default => 'neutral',
    };
}
function gpc_lead_score_classes(string $score): string {
    return ui_badge_skin_classes(gpc_lead_score_tone($score), 'soft');
}
function gpc_lead_score_label(string $score): string {
    return match (strtolower($score)) {
        'hot'  => 'Caliente',
        'warm' => 'Templado',
        default=> 'Frío',
    };
}

function gpc_lead_score_output_class(string $score): string {
    return match (strtolower(trim($score))) {
        'hot' => 'score-hot',
        'warm' => 'score-warm',
        default => 'score-cold',
    };
}

function gpc_color_palette(string $color): array {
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

// ── Settings ────────────────────────────────────────────────────────────────
/**
 * Asegura la existencia de mod_gpc_prospect_contacts en BDs ya instaladas
 * (no rompe nada si ya existe). Idempotente.
 */
function gpc_ensure_prospect_contacts_table(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_prospect_contacts (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                prospect_id INT UNSIGNED NOT NULL,
                name VARCHAR(190) NOT NULL,
                role VARCHAR(120) NULL,
                phone VARCHAR(40) NULL,
                email VARCHAR(190) NULL,
                notes TEXT NULL,
                is_primary TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_gpc_pcontacts_prospect (prospect_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mod_gpc_prospect_contacts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                prospect_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                role TEXT NULL,
                phone TEXT NULL,
                email TEXT NULL,
                notes TEXT NULL,
                is_primary INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_gpc_pcontacts_prospect ON mod_gpc_prospect_contacts(prospect_id)");
        }
    } catch (Throwable $e) { /* ignore */ }
}

function gpc_prospect_contacts(PDO $pdo, int $prospectId): array {
    gpc_ensure_prospect_contacts_table($pdo);
    try {
        $st = $pdo->prepare("SELECT id, prospect_id, name, role, phone, email, notes, is_primary, created_at, updated_at
                             FROM mod_gpc_prospect_contacts WHERE prospect_id = ?
                             ORDER BY is_primary DESC, name ASC, id ASC");
        $st->execute([$prospectId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

/**
 * Devuelve el "mejor" teléfono disponible de un prospecto para acciones
 * como WhatsApp / llamar. Prefiere mobile_phone, luego landline_phone,
 * y como último recurso un company_name que sea todo dígitos (imports
 * antiguos mal mapeados). Devuelve '' si nada parece un teléfono.
 */
function gpc_pick_phone(array $p): string {
    $isPhoneLike = static function (string $s): bool {
        $digits = preg_replace('/\D+/', '', $s);
        return $digits !== '' && strlen($digits) >= 7 && strlen($digits) <= 15;
    };
    foreach (['mobile_phone', 'landline_phone'] as $k) {
        $v = trim((string)($p[$k] ?? ''));
        if ($v !== '' && $isPhoneLike($v)) return $v;
    }
    $c = trim((string)($p['company_name'] ?? ''));
    if ($c !== '' && $isPhoneLike($c) && preg_match('/^[\s\d+\-().]+$/', $c)) return $c;
    return '';
}

/**
 * Construye una URL https://wa.me/<num> correcta a partir de un teléfono que
 * puede venir con "+", separadores entre dos números, espacios, etc.
 * Devuelve cadena vacía si no se puede formar una URL válida.
 *
 * Si se pasa $message, se añade como ?text=… (urlencoded) para que WhatsApp
 * lo pre-rellene en el campo de envío.
 */
function gpc_wa_url(?string $phone, string $prefix = '+34', ?string $message = null): string {
    if ($phone === null) return '';
    $phone = trim($phone);
    if ($phone === '') return '';
    // Si vienen dos números separados, quedarnos con el primero
    $parts = preg_split('~[\/,;|\r\n]+|\s+(?:y|o|and|or)\s+~iu', $phone, 2);
    $first = (string)($parts[0] ?? $phone);
    $clean = preg_replace('/[^0-9+]/', '', $first);
    if ($clean === '' || $clean === null) return '';
    // Si tiene prefijo (+34 / +1...), quitar el '+' (wa.me solo acepta dígitos)
    if ($clean[0] === '+') {
        $digits = substr($clean, 1);
    } elseif (str_starts_with($clean, '00')) {
        $digits = substr($clean, 2);
    } else {
        // Sin prefijo: usar dígitos del prefijo por defecto
        $prefDigits = preg_replace('/\D+/', '', $prefix);
        $digits = $prefDigits . $clean;
    }
    if ($digits === '' || strlen($digits) < 7) return '';
    $url = 'https://wa.me/' . $digits;
    $msg = trim((string)$message);
    if ($msg !== '') {
        $url .= '?text=' . rawurlencode($msg);
    }
    return $url;
}

/**
 * Sustituye las variables {name}, {company}, {sector}, {agent} y {custom.*}
 * del mensaje predeterminado de un prospecto con los datos de la fila.
 * Devuelve cadena vacía si el mensaje está vacío.
 */
function gpc_resolve_prospect_message(?string $message, array $prospect, string $agent = 'Equipo Comercial'): string {
    $msg = trim((string)$message);
    if ($msg === '') return '';
    $vars = [
        '{name}'    => (string)($prospect['name'] ?? ''),
        '{company}' => (string)($prospect['company_name'] ?? ''),
        '{sector}'  => (string)($prospect['sector_name'] ?? $prospect['sector'] ?? 'tu sector'),
        '{agent}'   => $agent,
    ];
    foreach (($prospect['custom'] ?? []) as $k => $v) {
        $vars['{custom.' . $k . '}'] = (string)$v;
    }
    $out = strtr($msg, $vars);
    return preg_replace('/\{custom\.[a-z0-9_]+\}/i', '', $out) ?? $out;
}

function gpc_get_setting(PDO $pdo, string $clave, $default = null) {
    try {
        $st = $pdo->prepare('SELECT valor FROM mod_gpc_settings WHERE clave = ? LIMIT 1');
        $st->execute([$clave]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null) ? $default : $v;
    } catch (Throwable $e) {
        return $default;
    }
}
function gpc_set_setting(PDO $pdo, string $clave, string $valor): void {
    try {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'mysql') {
            $pdo->prepare("INSERT INTO mod_gpc_settings (clave, valor) VALUES (?, ?)
                           ON DUPLICATE KEY UPDATE valor = VALUES(valor), updated_at = CURRENT_TIMESTAMP")
                ->execute([$clave, $valor]);
        } else {
            $pdo->prepare("INSERT INTO mod_gpc_settings (clave, valor, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP)
                           ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor, updated_at = CURRENT_TIMESTAMP")
                ->execute([$clave, $valor]);
        }
    } catch (Throwable $e) { /* silencioso */ }
}

// ── Sectores / subsectores ─────────────────────────────────────────────────
function gpc_sectors(PDO $pdo, bool $includeSubsectors = false): array {
    try {
        $sql = "SELECT id, parent_id, name, slug, color, order_pos
                FROM mod_gpc_sectors
                WHERE parent_id IS NULL
                ORDER BY order_pos ASC, name ASC";
        $sectors = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (!$includeSubsectors) return $sectors;
        foreach ($sectors as &$sec) {
            $st = $pdo->prepare("SELECT id, parent_id, name, slug, color, order_pos
                                 FROM mod_gpc_sectors
                                 WHERE parent_id = ?
                                 ORDER BY order_pos ASC, name ASC");
            $st->execute([(int)$sec['id']]);
            $sec['subsectors'] = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        unset($sec);
        return $sectors;
    } catch (Throwable $e) { return []; }
}

function gpc_subsectors_for(PDO $pdo, int $sectorId): array {
    try {
        $st = $pdo->prepare("SELECT id, name, slug, color, order_pos
                             FROM mod_gpc_sectors
                             WHERE parent_id = ?
                             ORDER BY order_pos ASC, name ASC");
        $st->execute([$sectorId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

function gpc_sector_by_id(PDO $pdo, ?int $id): ?array {
    if (!$id) return null;
    try {
        $st = $pdo->prepare('SELECT id, parent_id, name, slug, color FROM mod_gpc_sectors WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) { return null; }
}

// ── Etapas Kanban ──────────────────────────────────────────────────────────
function gpc_kanban_stages(PDO $pdo, ?int $sectorId = null): array {
    try {
        if ($sectorId === null) {
            $sql = "SELECT id, sector_id, slug, name, color, order_pos, is_first, is_final
                    FROM mod_gpc_kanban_stages
                    WHERE sector_id IS NULL
                    ORDER BY order_pos ASC, id ASC";
            return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        $st = $pdo->prepare("SELECT id, sector_id, slug, name, color, order_pos, is_first, is_final
                             FROM mod_gpc_kanban_stages
                             WHERE sector_id = ?
                             ORDER BY order_pos ASC, id ASC");
        $st->execute([$sectorId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return $rows ?: gpc_kanban_stages($pdo, null);
    } catch (Throwable $e) { return []; }
}

function gpc_followup_stages(PDO $pdo): array {
    try {
        return $pdo->query("SELECT id, slug, name, color, order_pos, is_system
                            FROM mod_gpc_followup_stages
                            ORDER BY order_pos ASC, id ASC")
            ->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

// ── Etiquetas ──────────────────────────────────────────────────────────────
function gpc_tags(PDO $pdo): array {
    try {
        return $pdo->query("SELECT id, name, color FROM mod_gpc_tags ORDER BY name ASC")
            ->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

function gpc_tags_for_prospect(PDO $pdo, int $prospectId): array {
    try {
        $st = $pdo->prepare("SELECT t.id, t.name, t.color
                             FROM mod_gpc_prospect_tags pt
                             JOIN mod_gpc_tags t ON t.id = pt.tag_id
                             WHERE pt.prospect_id = ?
                             ORDER BY t.name ASC");
        $st->execute([$prospectId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

// ── Plantillas: conversión EditorJS JSON → texto plano ────────────────────
function gpc_editorjs_to_text(?string $json): string {
    if (!$json) return '';
    $data = json_decode($json, true);
    if (!is_array($data) || empty($data['blocks'])) return '';
    $lines = [];
    foreach ($data['blocks'] as $blk) {
        $type = (string)($blk['type'] ?? '');
        $d    = $blk['data'] ?? [];
        switch ($type) {
            case 'paragraph':
                $lines[] = strip_tags((string)($d['text'] ?? ''));
                break;
            case 'header':
                $lines[] = strip_tags((string)($d['text'] ?? ''));
                $lines[] = '';
                break;
            case 'list':
                $items = (array)($d['items'] ?? []);
                foreach ($items as $it) {
                    $lines[] = '- ' . strip_tags((string)$it);
                }
                break;
            case 'quote':
                $lines[] = '> ' . strip_tags((string)($d['text'] ?? ''));
                break;
            case 'delimiter':
                $lines[] = '---';
                break;
            default:
                if (!empty($d['text'])) $lines[] = strip_tags((string)$d['text']);
        }
    }
    return trim(implode("\n", $lines));
}

// ── Widgets configurables del Dashboard ───────────────────────────────────
function gpc_dashboard_widgets_catalog(): array {
    return [
        'kpi_total'      => ['title' => 'Total prospectos',  'w' => 3, 'h' => 2, 'icon' => 'users'],
        'kpi_overdue'    => ['title' => 'Acciones vencidas', 'w' => 3, 'h' => 2, 'icon' => 'alert-triangle'],
        'kpi_clients'    => ['title' => 'Clientes activos',  'w' => 3, 'h' => 2, 'icon' => 'briefcase'],
        'kpi_conversion' => ['title' => 'Conversión %',      'w' => 3, 'h' => 2, 'icon' => 'trending-up'],
        'by_sector'      => ['title' => 'Distribución por sector', 'w' => 6, 'h' => 4, 'icon' => 'pie-chart'],
        'recent'         => ['title' => 'Prospectos recientes',     'w' => 6, 'h' => 4, 'icon' => 'sparkles'],
        'overdue_list'   => ['title' => 'Top vencidos',             'w' => 6, 'h' => 4, 'icon' => 'clock'],
        'by_lead_score'  => ['title' => 'Lead scoring',             'w' => 6, 'h' => 3, 'icon' => 'flame'],
    ];
}

function gpc_render_dashboard_widget(PDO $pdo, string $wid): string {
    ob_start();
    switch ($wid) {
        case 'kpi_total':
            $v = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects")->fetchColumn();
            echo '<p class="text-3xl font-bold text-primary">' . $v . '</p><p class="text-[11px] text-secondary">prospectos en total</p>';
            break;
        case 'kpi_overdue':
            $v = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE next_action_date < date('now')")->fetchColumn();
            echo '<p class="text-3xl font-bold text-rose-600">' . $v . '</p><p class="text-[11px] text-secondary">acciones vencidas</p>';
            break;
        case 'kpi_clients':
            $v = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_clients")->fetchColumn();
            echo '<p class="text-3xl font-bold text-emerald-600">' . $v . '</p><p class="text-[11px] text-secondary">clientes en cartera</p>';
            break;
        case 'kpi_conversion':
            $conv = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'CLIENTS'")->fetchColumn();
            $disc = (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_prospects WHERE section = 'DISCARDED'")->fetchColumn();
            $denom = max(1, $conv + $disc);
            $pct = (int)round($conv * 100 / $denom);
            echo '<p class="text-3xl font-bold text-indigo-600">' . $pct . '%</p><p class="text-[11px] text-secondary">conversión convertidos/(convertidos+descartados)</p>';
            break;
        case 'by_sector':
            $rows = $pdo->query("SELECT COALESCE(s.name,'Sin sector') AS sector, s.color, COUNT(*) AS n
                                 FROM mod_gpc_prospects p LEFT JOIN mod_gpc_sectors s ON s.id = p.sector_id
                                 GROUP BY p.sector_id ORDER BY n DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $max = max(1, max(array_map(fn($r) => (int)$r['n'], $rows ?: [['n' => 1]])));
            echo '<div class="space-y-1.5">';
            foreach ($rows as $r) {
                $pct = (int)round((int)$r['n'] * 100 / $max);
                echo '<div class="text-[12px]"><div class="flex justify-between"><span>' . s((string)$r['sector']) . '</span><strong>' . (int)$r['n'] . '</strong></div>';
                echo '<div class="h-1.5 bg-neutral rounded-full overflow-hidden"><div class="h-full" style="width: ' . $pct . '%; background-color: ' . s((string)($r['color'] ?? '#6366f1')) . '"></div></div></div>';
            }
            if (!$rows) echo '<p class="text-[11px] text-secondary">Sin datos.</p>';
            echo '</div>';
            break;
        case 'recent':
            $rows = $pdo->query("SELECT id, name, company_name, created_at FROM mod_gpc_prospects ORDER BY id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            echo '<div class="space-y-1">';
            foreach ($rows as $r) {
                echo '<a href="router.php?view=gpc_prospects&mode=detail&id=' . (int)$r['id'] . '" hx-get="router.php?view=gpc_prospects&mode=detail&id=' . (int)$r['id'] . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex justify-between items-center text-[12px] px-2 py-1 rounded hover:bg-neutral">';
                echo '<span class="truncate"><strong>' . s((string)$r['name']) . '</strong> · <span class="text-secondary">' . s((string)($r['company_name'] ?? '')) . '</span></span>';
                echo '<span class="text-[10px] text-secondary">' . s(substr((string)$r['created_at'], 0, 10)) . '</span>';
                echo '</a>';
            }
            if (!$rows) echo '<p class="text-[11px] text-secondary">Sin recientes.</p>';
            echo '</div>';
            break;
        case 'overdue_list':
            $rows = $pdo->query("SELECT id, name, next_action_date FROM mod_gpc_prospects
                                 WHERE next_action_date < date('now')
                                 ORDER BY next_action_date ASC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            echo '<div class="space-y-1">';
            foreach ($rows as $r) {
                echo '<a href="router.php?view=gpc_prospects&mode=detail&id=' . (int)$r['id'] . '" hx-get="router.php?view=gpc_prospects&mode=detail&id=' . (int)$r['id'] . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex justify-between items-center text-[12px] px-2 py-1 rounded hover:bg-red-50">';
                echo '<span class="truncate">' . s((string)$r['name']) . '</span>';
                echo '<span class="text-[10px] text-red-700 font-bold">' . s((string)$r['next_action_date']) . '</span>';
                echo '</a>';
            }
            if (!$rows) echo '<p class="text-[11px] text-secondary">Sin vencidos.</p>';
            echo '</div>';
            break;
        case 'by_lead_score':
            $rows = $pdo->query("SELECT lead_score, COUNT(*) AS n FROM mod_gpc_prospects GROUP BY lead_score")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
            $colors = ['hot' => '#ef4444', 'warm' => '#f59e0b', 'cold' => '#94a3b8'];
            echo '<div class="grid grid-cols-3 gap-2 text-center">';
            foreach (['hot' => 'Caliente', 'warm' => 'Templado', 'cold' => 'Frío'] as $k => $lab) {
                $v = (int)($rows[$k] ?? 0);
                echo '<div><p class="text-2xl font-bold" style="color: ' . $colors[$k] . '">' . $v . '</p><p class="text-[10px] text-secondary">' . $lab . '</p></div>';
            }
            echo '</div>';
            break;
        default:
            echo '<p class="text-[11px] text-secondary">Widget desconocido.</p>';
    }
    return (string)ob_get_clean();
}

function gpc_get_user_dashboard_layout(PDO $pdo): array {
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $key = 'gpc_dashboard_layout_' . ($userId ?: 'default');
    $raw = (string)gpc_get_setting($pdo, $key, '');
    $layout = $raw ? json_decode($raw, true) : null;
    if (is_array($layout) && $layout) return $layout;
    // Default layout
    return [
        ['id' => 'kpi_total',      'x' => 0, 'y' => 0, 'w' => 3, 'h' => 2],
        ['id' => 'kpi_overdue',    'x' => 3, 'y' => 0, 'w' => 3, 'h' => 2],
        ['id' => 'kpi_clients',    'x' => 6, 'y' => 0, 'w' => 3, 'h' => 2],
        ['id' => 'kpi_conversion', 'x' => 9, 'y' => 0, 'w' => 3, 'h' => 2],
        ['id' => 'by_sector',      'x' => 0, 'y' => 2, 'w' => 6, 'h' => 4],
        ['id' => 'recent',         'x' => 6, 'y' => 2, 'w' => 6, 'h' => 4],
        ['id' => 'overdue_list',   'x' => 0, 'y' => 6, 'w' => 6, 'h' => 4],
        ['id' => 'by_lead_score',  'x' => 6, 'y' => 6, 'w' => 6, 'h' => 3],
    ];
}

// ── Webhooks salientes ────────────────────────────────────────────────────
function gpc_webhook_events_catalog(): array {
    return [
        'prospect.created'         => 'Prospecto creado',
        'prospect.updated'         => 'Prospecto actualizado',
        'prospect.section_changed' => 'Prospecto cambió de sección',
        'prospect.converted'       => 'Prospecto convertido a cliente',
        'prospect.discarded'       => 'Prospecto descartado',
        'ticket.created'           => 'Ticket creado',
        'note.added'               => 'Nota añadida (con menciones)',
    ];
}

function gpc_webhook_status_is_failure(string $status): bool {
    if ($status === 'no_response') return true;
    if (!str_starts_with($status, 'http_')) return false;
    $code = (int)substr($status, 5);
    return $code >= 500 || $code === 429 || $code === 408;
}

function gpc_dispatch_webhook(PDO $pdo, string $event, array $payload): void {
    try {
        $rows = $pdo->query("SELECT id, url, events_json, secret FROM mod_gpc_webhooks WHERE enabled = 1")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return; }
    if (!$rows) return;

    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE);
    foreach ($rows as $hook) {
        $events = json_decode((string)$hook['events_json'], true);
        if (!is_array($events) || !in_array($event, $events, true)) continue;

        $result = gpc_webhook_perform_request($hook, $event, $payload);
        try {
            $pdo->prepare("UPDATE mod_gpc_webhooks SET last_status = ?, last_at = CURRENT_TIMESTAMP WHERE id = ?")
                ->execute([$result['status'], (int)$hook['id']]);
        } catch (Throwable $e) {}

        // Encolar si fallo recuperable
        if (gpc_webhook_status_is_failure($result['status'])) {
            try {
                $pdo->prepare("INSERT INTO mod_gpc_webhook_queue (webhook_id, event, payload, attempts, next_try_at, status, last_response)
                               VALUES (?, ?, ?, 1, datetime('now', '+2 minutes'), 'pending', ?)")
                    ->execute([(int)$hook['id'], $event, $payloadJson, $result['status']]);
            } catch (Throwable $e) {
                // Fallback MySQL: usar DATE_ADD
                try {
                    $pdo->prepare("INSERT INTO mod_gpc_webhook_queue (webhook_id, event, payload, attempts, next_try_at, status, last_response)
                                   VALUES (?, ?, ?, 1, DATE_ADD(NOW(), INTERVAL 2 MINUTE), 'pending', ?)")
                        ->execute([(int)$hook['id'], $event, $payloadJson, $result['status']]);
                } catch (Throwable $e2) {}
            }
        }
    }
}

/** Hace una request HTTP a un webhook; devuelve ['status' => ..., 'response' => ...]. */
function gpc_webhook_perform_request(array $hook, string $event, array $payload): array {
    $body = json_encode([
        'event'   => $event,
        'module'  => 'gestion_prospectos_clientes',
        'sent_at' => date('c'),
        'data'    => $payload,
    ], JSON_UNESCAPED_UNICODE);

    $headers = "Content-Type: application/json\r\nX-Gpc-Event: $event\r\n";
    if (!empty($hook['secret'])) {
        $sig = hash_hmac('sha256', (string)$body, (string)$hook['secret']);
        $headers .= "X-Gpc-Signature: sha256=$sig\r\n";
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => $headers, 'content' => $body,
        'timeout' => 4, 'ignore_errors' => true,
    ]]);
    $resp = @file_get_contents((string)$hook['url'], false, $ctx);
    $status = 'no_response';
    if (isset($http_response_header[0]) && preg_match('~HTTP/\S+\s+(\d{3})~', (string)$http_response_header[0], $m)) {
        $status = 'http_' . $m[1];
    } elseif ($resp !== false) {
        $status = 'sent';
    }
    return ['status' => $status, 'response' => is_string($resp) ? substr($resp, 0, 500) : null];
}

/**
 * Procesa la cola de webhooks. Backoff exponencial: el intento N se reprograma
 * a "ahora + 2^N minutos". Tras MAX_ATTEMPTS la entrada queda en 'failed'.
 *
 * @return array ['processed' => int, 'sent' => int, 'requeued' => int, 'failed' => int]
 */
function gpc_process_webhook_queue(PDO $pdo, int $maxBatch = 50): array {
    $MAX_ATTEMPTS = 5;
    $stats = ['processed' => 0, 'sent' => 0, 'requeued' => 0, 'failed' => 0];
    try {
        $st = $pdo->prepare("SELECT q.id, q.webhook_id, q.event, q.payload, q.attempts,
                                    w.url, w.secret, w.enabled
                             FROM mod_gpc_webhook_queue q
                             JOIN mod_gpc_webhooks w ON w.id = q.webhook_id
                             WHERE q.status = 'pending' AND q.next_try_at <= CURRENT_TIMESTAMP
                             ORDER BY q.id ASC LIMIT ?");
        $st->execute([$maxBatch]);
        $entries = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return $stats; }

    foreach ($entries as $ent) {
        $stats['processed']++;
        if (!$ent['enabled']) {
            try { $pdo->prepare("UPDATE mod_gpc_webhook_queue SET status = 'failed', last_response = 'disabled' WHERE id = ?")
                ->execute([(int)$ent['id']]); } catch (Throwable $e) {}
            $stats['failed']++;
            continue;
        }
        $payload = json_decode((string)$ent['payload'], true) ?: [];
        $result = gpc_webhook_perform_request(['url' => $ent['url'], 'secret' => $ent['secret']], (string)$ent['event'], $payload);
        $isFail = gpc_webhook_status_is_failure($result['status']);
        if (!$isFail) {
            try {
                $pdo->prepare("UPDATE mod_gpc_webhook_queue SET status = 'sent', last_response = ?, attempts = attempts + 1 WHERE id = ?")
                    ->execute([$result['status'], (int)$ent['id']]);
            } catch (Throwable $e) {}
            $stats['sent']++;
            continue;
        }
        $attempts = (int)$ent['attempts'] + 1;
        if ($attempts >= $MAX_ATTEMPTS) {
            try {
                $pdo->prepare("UPDATE mod_gpc_webhook_queue SET attempts = ?, status = 'failed', last_response = ? WHERE id = ?")
                    ->execute([$attempts, $result['status'], (int)$ent['id']]);
            } catch (Throwable $e) {}
            $stats['failed']++;
        } else {
            $backoff = (int)pow(2, $attempts); // minutos
            try {
                $pdo->prepare("UPDATE mod_gpc_webhook_queue
                               SET attempts = ?, last_response = ?, next_try_at = datetime('now', '+$backoff minutes')
                               WHERE id = ?")
                    ->execute([$attempts, $result['status'], (int)$ent['id']]);
            } catch (Throwable $e) {
                try {
                    $pdo->prepare("UPDATE mod_gpc_webhook_queue
                                   SET attempts = ?, last_response = ?, next_try_at = DATE_ADD(NOW(), INTERVAL $backoff MINUTE)
                                   WHERE id = ?")
                        ->execute([$attempts, $result['status'], (int)$ent['id']]);
                } catch (Throwable $e2) {}
            }
            $stats['requeued']++;
        }
    }
    return $stats;
}

// ── Menciones @usuario ────────────────────────────────────────────────────
/**
 * Detecta menciones en un texto.
 * Patrones soportados:
 *   @123             → user_id directo (si existe)
 *   @nombre.apellido → busca usuario por nombre (case-insensitive)
 *   @email@dom.com   → busca por email exacto
 *
 * Devuelve un array de IDs únicos de usuarios encontrados.
 */
function gpc_extract_mentions(PDO $pdo, ?string $text): array {
    if (!$text) return [];
    $ids = [];
    // 1) @<digits>
    if (preg_match_all('/(?:^|\s)@(\d+)\b/u', $text, $m)) {
        foreach (array_unique($m[1]) as $uid) {
            $uid = (int)$uid; if ($uid <= 0) continue;
            try {
                $st = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
                $st->execute([$uid]);
                if ($st->fetchColumn()) $ids[$uid] = true;
            } catch (Throwable $e) {}
        }
    }
    // 2) @email@dom.tld   (dos arrobas seguidas)
    if (preg_match_all('/(?:^|\s)@([\w.\-+]+@[\w.\-]+\.[a-zA-Z]{2,})/u', $text, $m)) {
        foreach (array_unique($m[1]) as $email) {
            try {
                $st = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
                $st->execute([$email]);
                $uid = (int)$st->fetchColumn();
                if ($uid > 0) $ids[$uid] = true;
            } catch (Throwable $e) {}
        }
    }
    // 3) @nombre.apellido  (un único token, sin @ entre medias)
    if (preg_match_all('/(?:^|\s)@([a-zA-ZáéíóúñÁÉÍÓÚÑ][a-zA-Z0-9_\-\.áéíóúñÁÉÍÓÚÑ]*)/u', $text, $m)) {
        foreach (array_unique($m[1]) as $handle) {
            if (strpos($handle, '@') !== false) continue;          // ya tratado en (2)
            if (ctype_digit($handle)) continue;                     // ya tratado en (1)
            $needle = str_replace(['.', '_', '-'], ' ', $handle);
            try {
                $st = $pdo->prepare("SELECT id FROM users WHERE LOWER(name) LIKE LOWER(?) ORDER BY id ASC LIMIT 1");
                $st->execute(['%' . $needle . '%']);
                $uid = (int)$st->fetchColumn();
                if ($uid > 0) $ids[$uid] = true;
            } catch (Throwable $e) {}
        }
    }
    return array_keys($ids);
}

// ── Tickets vinculados ────────────────────────────────────────────────────
function gpc_tickets_for(PDO $pdo, int $prospectId): array {
    try {
        $st = $pdo->prepare("SELECT id, external_id, title, status, priority, body, created_at, updated_at
                             FROM mod_gpc_ticket_links WHERE prospect_id = ?
                             ORDER BY status = 'closed', id DESC");
        $st->execute([$prospectId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

function gpc_ticket_status_classes(string $status): string {
    $tone = match (strtolower($status)) {
        'open' => 'info',
        'in_progress' => 'warning',
        'closed' => 'success',
        default => 'neutral',
    };
    return ui_badge_skin_classes($tone, 'soft');
}

// ── Asignaciones (responsables) ────────────────────────────────────────────
function gpc_users(PDO $pdo): array {
    try {
        return $pdo->query("SELECT id, name, email FROM users ORDER BY name ASC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

function gpc_assignments_for(PDO $pdo, int $prospectId): array {
    try {
        $st = $pdo->prepare("SELECT a.user_id, a.role, a.assigned_at, u.name, u.email
                             FROM mod_gpc_assignments a
                             LEFT JOIN users u ON u.id = a.user_id
                             WHERE a.prospect_id = ?
                             ORDER BY a.role = 'owner' DESC, u.name ASC");
        $st->execute([$prospectId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

function gpc_user_initials(?string $name): string {
    if (!$name) return '?';
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $first = $parts[0] ?? '';
    $last  = (count($parts) > 1) ? end($parts) : '';
    return strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

function gpc_user_color(int $userId): string {
    $palette = ['#6366f1','#10b981','#f59e0b','#ef4444','#0ea5e9','#a855f7','#14b8a6','#f97316','#ec4899','#22c55e'];
    return $palette[$userId % count($palette)];
}

function gpc_render_avatar(int $userId, ?string $name, string $size = 'sm'): string {
    $cls = $size === 'xs' ? 'w-5 h-5 text-[9px]' : ($size === 'md' ? 'w-7 h-7 text-[11px]' : 'w-6 h-6 text-[10px]');
    $color = gpc_user_color($userId);
    $initials = s(gpc_user_initials($name));
    $title = s((string)($name ?? 'Usuario #' . $userId));
    return '<span class="inline-flex items-center justify-center ' . $cls . ' rounded-full font-bold text-white shrink-0" '
         . 'style="background-color: ' . $color . '" title="' . $title . '">' . $initials . '</span>';
}

// ── Logging de historial ───────────────────────────────────────────────────
function gpc_log_event(PDO $pdo, int $prospectId, string $eventType, ?string $message = null, ?array $meta = null, ?int $userId = null): void {
    try {
        $userId = $userId ?? ($_SESSION['user_id'] ?? null);
        $metaStr = $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null;
        $pdo->prepare("INSERT INTO mod_gpc_history (prospect_id, event_type, message, meta, created_by)
                       VALUES (?,?,?,?,?)")
            ->execute([$prospectId, $eventType, $message, $metaStr, $userId]);
    } catch (Throwable $e) {}
}

// ── URLs ────────────────────────────────────────────────────────────────────
function gpc_url(string $view, array $params = []): string {
    $base = 'router.php?view=' . urlencode($view);
    foreach ($params as $k => $v) {
        if ($v === null || $v === '') continue;
        $base .= '&' . urlencode((string)$k) . '=' . urlencode((string)$v);
    }
    return $base;
}

function gpc_section_views(): array {
    return [
        'gpc_kanban'    => ['label' => 'Prospectos',   'icon' => 'columns-3'],
        'gpc_followup'  => ['label' => 'Archivados',   'icon' => 'archive'],
        'gpc_clients'   => ['label' => 'Clientes',    'icon' => 'briefcase'],
        'gpc_team'      => ['label' => 'Mi equipo',   'icon' => 'users-round'],
        'gpc_config'    => ['label' => 'Configuración','icon' => 'settings'],
    ];
}

/** Modo de visualización del menú: 'both' (icono+texto), 'icons', 'text'. */
function gpc_nav_display_mode(PDO $pdo): string {
    $m = strtolower((string)gpc_get_setting($pdo, 'nav_display_mode', 'both'));
    return in_array($m, ['both', 'icons', 'text'], true) ? $m : 'both';
}

/** Lista de view IDs ocultos en el menú (también bloquea acceso por URL). */
function gpc_nav_hidden_views(PDO $pdo): array {
    $raw = (string)gpc_get_setting($pdo, 'nav_hidden_views', '');
    if ($raw === '') return [];
    $arr = array_filter(array_map('trim', explode(',', $raw)));
    // Nunca permitir ocultar la configuración (sería autoencierro)
    return array_values(array_diff($arr, ['gpc_config', 'gpc_dashboard']));
}

function gpc_view_is_blocked(PDO $pdo, string $viewId): bool {
    return in_array($viewId, gpc_nav_hidden_views($pdo), true);
}

/**
 * Bloquea la vista si ha sido ocultada en Configuración → Navegación.
 * Renderiza un mensaje + redirección al dashboard y termina la ejecución.
 */
function gpc_guard_view(PDO $pdo, string $viewId): void {
    if (!gpc_view_is_blocked($pdo, $viewId)) return;
    $dashUrl = gpc_url('gpc_dashboard');
    echo '<div data-module-root="gestion_prospectos_clientes" class="p-6">'
        . '<div class="max-w-md mx-auto bg-surface rounded-lg border border-amber-300 p-6 text-center">'
        . '<i data-lucide="lock" class="w-8 h-8 text-amber-600 mx-auto"></i>'
        . '<h3 class="font-display font-bold text-primary mt-2">Sección no disponible</h3>'
        . '<p class="text-[12px] text-secondary mt-1">Esta sección está oculta. Actívala desde <strong>Configuración → Navegación</strong>.</p>'
        . '<a href="' . s($dashUrl) . '" hx-get="' . s($dashUrl) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"'
        . ' class="inline-flex items-center gap-1.5 mt-3 px-3 py-1.5 rounded-md bg-tertiary text-white text-[12px]">'
        . '<i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Volver al dashboard</a>'
        . '</div>'
        . '<script data-fragment-script="gestion-prospectos-clientes--helpers-1">setTimeout(function(){ if(window.htmx){ htmx.ajax("GET", ' . json_encode($dashUrl) . ', "#main-content"); history.pushState({}, "", ' . json_encode($dashUrl) . '); } else { window.location = ' . json_encode($dashUrl) . '; } }, 1200);</script>'
        . '</div>';
    exit;
}

// ── Generación de notificaciones (recorre fechas) ──────────────────────────
function gpc_generate_notifications(PDO $pdo): int {
    static $done = false;
    if ($done) return 0;
    $done = true;

    $created = 0;
    try {
        $daysBefore = (int)gpc_get_setting($pdo, 'reminders_default_days_before', '3') ?: 3;

        // 1) Vencidos
        $st = $pdo->query("SELECT id, name, next_action_date, section FROM mod_gpc_prospects
                           WHERE next_action_date IS NOT NULL AND next_action_date < date('now')
                             AND section IN ('PROSPECTS','KANBAN','FOLLOWUP')");
        foreach (($st->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $created += gpc_upsert_notification(
                $pdo, (int)$row['id'], 'date_expired',
                'Caducó la fecha de seguimiento',
                'El prospecto ' . $row['name'] . ' venció el ' . $row['next_action_date'] . '.',
                'danger'
            );
        }

        // 2) Próximos N días (recordatorios)
        $st = $pdo->prepare("SELECT id, name, next_action_date FROM mod_gpc_prospects
                             WHERE next_action_date IS NOT NULL
                               AND next_action_date >= date('now')
                               AND next_action_date <= date('now', ?)
                               AND section IN ('PROSPECTS','KANBAN','FOLLOWUP')");
        $st->execute(['+' . $daysBefore . ' days']);
        foreach (($st->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
            $created += gpc_upsert_notification(
                $pdo, (int)$row['id'], 'date_reminder',
                'Recordatorio de seguimiento',
                'Próxima acción con ' . $row['name'] . ' el ' . $row['next_action_date'] . '.',
                'warning'
            );
        }
    } catch (Throwable $e) {}
    return $created;
}

function gpc_upsert_notification(PDO $pdo, int $prospectId, string $kind, string $title, string $body, string $severity): int {
    try {
        // No duplicar dentro del mismo día por (kind, prospect_id)
        $st = $pdo->prepare("SELECT id FROM mod_gpc_notifications
                             WHERE prospect_id = ? AND kind = ?
                               AND date(created_at) = date('now')
                             LIMIT 1");
        $st->execute([$prospectId, $kind]);
        if ($st->fetchColumn()) return 0;
        $pdo->prepare("INSERT INTO mod_gpc_notifications (prospect_id, kind, title, body, severity, read_at) VALUES (?,?,?,?,?,NULL)")
            ->execute([$prospectId, $kind, $title, $body, $severity]);
        // Despacho asíncrono best-effort al WhatsApp group si está configurado
        gpc_dispatch_to_whatsapp($pdo, ['prospect_id' => $prospectId, 'kind' => $kind, 'title' => $title, 'body' => $body, 'severity' => $severity]);
        return 1;
    } catch (Throwable $e) { return 0; }
}

/**
 * Envía la notificación al endpoint configurado (WhatsApp Business API, bridge,
 * webhook genérico) si hay URL en mod_gpc_settings.whatsapp_group_endpoint.
 *
 * Errores no bloquean: dejan trazas en mod_gpc_history del prospecto.
 * Retorna ['ok' => bool, 'error' => string|null, 'http_code' => int|null].
 */
function gpc_dispatch_to_whatsapp(PDO $pdo, array $payload): array {
    $endpoint = trim((string)gpc_get_setting($pdo, 'whatsapp_group_endpoint', ''));
    if ($endpoint === '') return ['ok' => false, 'error' => 'endpoint_not_configured', 'http_code' => null];
    if (!filter_var($endpoint, FILTER_VALIDATE_URL)) return ['ok' => false, 'error' => 'invalid_endpoint_url', 'http_code' => null];

    $json = json_encode(array_merge($payload, [
        'module'    => 'gestion_prospectos_clientes',
        'sent_at'   => date('c'),
    ]), JSON_UNESCAPED_UNICODE);

    $ctx = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/json\r\nAccept: application/json\r\nUser-Agent: NEXGestion-WhatsApp/1.0\r\n",
            'content' => $json,
            'timeout' => 4,
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($endpoint, false, $ctx);
    $code = null;
    if (isset($http_response_header[0]) && preg_match('~HTTP/\S+\s+(\d{3})~', (string)$http_response_header[0], $m)) {
        $code = (int)$m[1];
    }
    $ok = ($body !== false && ($code === null || $code < 400));

    if (!empty($payload['prospect_id'])) {
        gpc_log_event($pdo, (int)$payload['prospect_id'], $ok ? 'whatsapp_dispatched' : 'whatsapp_failed',
            $ok ? 'Notificación enviada al grupo de WhatsApp' : ('Fallo al enviar al grupo de WhatsApp (' . ($code ?: 'sin respuesta') . ')'),
            ['endpoint' => $endpoint, 'http_code' => $code, 'payload_kind' => $payload['kind'] ?? null]);
    }
    return ['ok' => $ok, 'error' => $ok ? null : ('http_' . ($code ?: 'no_response')), 'http_code' => $code];
}

function gpc_unread_notifications_count(PDO $pdo): int {
    try {
        return (int)$pdo->query("SELECT COUNT(*) FROM mod_gpc_notifications WHERE read_at IS NULL")->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

function gpc_recent_notifications(PDO $pdo, int $limit = 20): array {
    try {
        $st = $pdo->prepare("SELECT n.id, n.prospect_id, n.kind, n.title, n.body, n.severity, n.read_at, n.created_at, p.name AS prospect_name
                             FROM mod_gpc_notifications n
                             LEFT JOIN mod_gpc_prospects p ON p.id = n.prospect_id
                             ORDER BY n.read_at IS NULL DESC, n.id DESC LIMIT ?");
        $st->execute([$limit]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

// ── Render campana (Alpine dropdown) ───────────────────────────────────────
function gpc_render_bell(PDO $pdo): string {
    gpc_generate_notifications($pdo);
    $unread = gpc_unread_notifications_count($pdo);
    $notifs = gpc_recent_notifications($pdo, 12);

    ob_start(); ?>
    <div x-data="{ open:false }" class="relative">
        <button type="button" @click="open=!open"
                class="relative inline-flex items-center justify-center w-8 h-8 rounded-md text-primary hover:bg-secondary/10" title="Notificaciones">
            <i data-lucide="bell" class="w-4 h-4"></i>
            <?php if ($unread > 0): ?>
            <span class="absolute -top-0.5 -right-0.5 <?php echo s(ui_badge_classes('danger', 'solid', 'xs')); ?> min-w-[16px] h-[16px] !px-1 !py-0 text-[9px] justify-center"><?php echo $unread; ?></span>
            <?php endif; ?>
        </button>
        <div x-show="open" @click.outside="open=false" x-cloak
             x-transition.opacity
             class="absolute right-0 mt-1 w-96 bg-surface border border-secondary/15 rounded-lg shadow-2xl z-50">
            <div class="px-3 py-2 border-b border-secondary/10 flex items-center justify-between">
                <p class="text-[11px] label-mono text-secondary uppercase">Últimas alertas</p>
                <?php if ($unread > 0): ?>
                <form class="inline" hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'notification_read_all'])); ?>" hx-target="#main-content" hx-swap="innerHTML">
                    <button class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> !border-0 !p-0 text-[11px] text-tertiary">Marcar todo leído</button>
                </form>
                <?php endif; ?>
            </div>
            <div class="max-h-96 overflow-y-auto divide-y divide-secondary/10">
                <?php foreach ($notifs as $n):
                    $sev = (string)($n['severity'] ?? 'info');
                    $col = match($sev) { 'danger' => 'border-l-red-500', 'warning' => 'border-l-amber-500', default => 'border-l-blue-500' };
                    $isUnread = empty($n['read_at']);
                ?>
                    <article class="px-3 py-2 border-l-4 <?php echo $col; ?> <?php echo $isUnread ? 'bg-neutral/30' : ''; ?>">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-[12px] font-semibold text-primary"><?php echo s((string)$n['title']); ?></p>
                                <p class="text-[11px] text-secondary"><?php echo s((string)$n['body']); ?></p>
                                <p class="text-[10px] text-secondary mt-0.5"><?php echo s((string)$n['created_at']); ?></p>
                            </div>
                            <?php if ($isUnread): ?>
                                <form hx-post="<?php echo s(gpc_url('gpc_prospects', ['action' => 'notification_read'])); ?>" hx-target="#main-content" hx-swap="innerHTML" class="shrink-0">
                                    <input type="hidden" name="id" value="<?php echo (int)$n['id']; ?>">
                                    <button class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> !border-0 !p-0 text-[10px] text-tertiary">marcar leído</button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($n['prospect_id'])): ?>
                            <button type="button"
                                    @click="window.dispatchEvent(new CustomEvent('gpc:open-timeline', { detail: { id: <?php echo (int)$n['prospect_id']; ?> } }))"
                                    class="<?php echo s(ui_button_classes('ghost', 'sm')); ?> !border-0 !p-0 mt-1 text-[10px] text-tertiary">Ver historial</button>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
                <?php if (!$notifs): ?>
                    <p class="px-3 py-4 text-[12px] text-secondary text-center">Sin notificaciones por ahora.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    return (string)ob_get_clean();
}

// ── Layout helper: cabecera + subnav del módulo ────────────────────────────
function gpc_render_module_header(string $currentView, string $title, string $subtitle = '', ?array $flash = null): string {
    $sections = gpc_section_views();
    $pdo = ($GLOBALS['pdo'] ?? null) instanceof PDO ? $GLOBALS['pdo'] : null;
    $displayMode = $pdo ? gpc_nav_display_mode($pdo) : 'both';
    $hidden = $pdo ? gpc_nav_hidden_views($pdo) : [];
    // Filtrar pestañas ocultas
    foreach ($hidden as $h) unset($sections[$h]);
    // Datos para el botón "Asignar compañero" del menú (a la izquierda de Configuración)
    $navAssignUsers = [];
    $navAssignProspects = [];
    if ($pdo) {
        try {
            $navAssignUsers = $pdo->query("SELECT id, name FROM users ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
        try {
            $navAssignProspects = $pdo->query("SELECT id, name, company_name FROM mod_gpc_prospects
                                               WHERE section IN ('PROSPECTS','KANBAN','FOLLOWUP')
                                               ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {}
    }
    ob_start();
    ?>
    <header class="space-y-3">
        <nav class="flex flex-wrap items-center gap-1 border-b border-secondary/15 pb-2">
            <?php
                $showIcon = ($displayMode !== 'text');
                $showText = ($displayMode !== 'icons');
                $pad = ($displayMode === 'icons') ? 'px-2.5 py-2' : 'px-3 py-1.5';
                $isDashActive = $currentView === 'gpc_dashboard';
                $dashCls = ui_selectable_classes('chip');
            ?>
            <a href="<?php echo s(gpc_url('gpc_dashboard')); ?>"
               hx-get="<?php echo s(gpc_url('gpc_dashboard')); ?>"
               hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
               title="Panel" aria-label="Panel"
               <?php echo ui_selected_attribute($isDashActive, 'current'); ?>
               class="inline-flex items-center gap-1.5 <?php echo $pad; ?> rounded-md text-[12px] font-medium transition-colors <?php echo $dashCls; ?>">
                <?php if ($showIcon): ?>
                    <i data-lucide="layout-dashboard" class="w-3.5 h-3.5"></i>
                <?php endif; ?>
                <?php if ($showText): ?>
                    Panel
                <?php endif; ?>
            </a>
            <?php foreach ($sections as $vid => $meta):
                $isActive = $vid === $currentView;
                $cls = ui_selectable_classes('chip');
            ?>
                <?php if ($vid === 'gpc_config' && $navAssignUsers && $navAssignProspects): ?>
                <!-- Botón global "Asignar compañero" · a la izquierda de Configuración -->
                <div x-data="{ openNavAssign:false }" class="relative">
                    <button type="button" @click="openNavAssign = !openNavAssign"
                            title="Asignar compañero" aria-label="Asignar compañero"
                            :aria-expanded="openNavAssign.toString()"
                            class="<?php echo s(ui_button_classes('primary', 'sm')); ?> <?php echo $pad; ?>">
                        <?php if ($showIcon): ?>
                            <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                        <?php endif; ?>
                        <?php if ($showText): ?>
                            Asignar compañero
                        <?php endif; ?>
                    </button>
                    <div x-show="openNavAssign" @click.outside="openNavAssign=false" x-cloak
                         class="absolute right-0 mt-1 w-80 bg-surface border border-secondary/15 rounded-md shadow-xl z-[200] p-3 space-y-2">
                        <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Asignar prospecto a un compañero</p>
                        <input type="text" id="gpc-nav-assign-filter" placeholder="Filtrar prospectos…"
                               oninput="gpcNavAssignFilter(this.value)"
                               class="<?php echo s(ui_field_classes('text', 'sm')); ?> text-[12px]">
                        <select id="gpc-nav-assign-prospect" size="6" data-core-select data-core-select-engine="native"
                                class="<?php echo s(ui_field_classes('select', 'sm')); ?> text-[12px]">
                            <?php foreach ($navAssignProspects as $np):
                                $npLabel = (string)$np['name'] . (!empty($np['company_name']) ? ' · ' . (string)$np['company_name'] : ''); ?>
                                <option value="<?php echo (int)$np['id']; ?>"><?php echo s($npLabel); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="gpc-nav-assign-user" data-core-select
                                class="<?php echo s(ui_field_classes('select', 'sm')); ?> text-[12px]">
                            <option value="">— Compañero —</option>
                            <?php foreach ($navAssignUsers as $nu): ?>
                                <option value="<?php echo (int)$nu['id']; ?>"><?php echo s((string)$nu['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" onclick="gpcNavAssignSubmit(this)"
                                class="<?php echo s(ui_button_classes('primary', 'sm')); ?> w-full">
                            Asignar
                        </button>
                        <p id="gpc-nav-assign-msg" class="text-[11px] min-h-[1rem]"></p>
                    </div>
                </div>
                <script data-fragment-script="gpc-nav-assign">
                    if (!window.gpcNavAssignSubmit) {
                        window.gpcNavAssignFilter = function (q) {
                            q = (q || '').toLowerCase();
                            var sel = document.getElementById('gpc-nav-assign-prospect');
                            if (!sel) return;
                            Array.prototype.forEach.call(sel.options, function (o) {
                                o.hidden = q !== '' && o.textContent.toLowerCase().indexOf(q) === -1;
                            });
                        };
                        window.gpcNavAssignSubmit = function (btn) {
                            var pSel = document.getElementById('gpc-nav-assign-prospect');
                            var uSel = document.getElementById('gpc-nav-assign-user');
                            var msg  = document.getElementById('gpc-nav-assign-msg');
                            var pid  = pSel ? parseInt(pSel.value, 10) || 0 : 0;
                            var uid  = uSel ? parseInt(uSel.value, 10) || 0 : 0;
                            if (!pid || !uid) {
                                if (msg) { msg.textContent = 'Elige un prospecto y un compañero.'; msg.style.color = '#dc2626'; }
                                return;
                            }
                            var orig = btn.textContent;
                            btn.textContent = 'Asignando…'; btn.disabled = true;
                            var fd = new FormData();
                            fd.append('prospect_id', pid);
                            fd.append('user_id', uid);
                            fd.append('role', 'collaborator');
                            fetch(<?php echo json_encode(gpc_url('gpc_prospects', ['action' => 'assignment_add'])); ?>, {
                                method: 'POST', body: fd, headers: { 'HX-Request': 'true' }
                            })
                            .then(function (r) { return r.json().catch(function () { return null; }); })
                            .then(function (d) {
                                btn.textContent = orig; btn.disabled = false;
                                if (d && d.ok) {
                                    if (msg) { msg.textContent = d.message || 'Asignado correctamente.'; msg.style.color = '#059669'; }
                                    setTimeout(function () {
                                        if (msg) msg.textContent = '';
                                        var panel = btn.closest('[x-data]');
                                        if (panel && panel.__x) { panel.__x.$data.openNavAssign = false; }
                                        else if (panel) {
                                            var box = panel.querySelector('[x-show="openNavAssign"]');
                                            if (box) box.style.display = 'none';
                                        }
                                    }, 1800);
                                } else {
                                    if (msg) { msg.textContent = (d && d.error) ? d.error : 'No se pudo asignar.'; msg.style.color = '#dc2626'; }
                                }
                            })
                            .catch(function () {
                                btn.textContent = orig; btn.disabled = false;
                                if (msg) { msg.textContent = 'Error de red. Inténtalo de nuevo.'; msg.style.color = '#dc2626'; }
                            });
                        };
                    }
                </script>
                <?php endif; ?>
                <a href="<?php echo s(gpc_url($vid)); ?>"
                   hx-get="<?php echo s(gpc_url($vid)); ?>"
                   hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true"
                   title="<?php echo s($meta['label']); ?>"
                   aria-label="<?php echo s($meta['label']); ?>"
                   <?php echo ui_selected_attribute($isActive, 'current'); ?>
                   class="inline-flex items-center gap-1.5 <?php echo $pad; ?> rounded-md text-[12px] font-medium transition-colors <?php echo $cls; ?>">
                    <?php if ($showIcon): ?>
                        <i data-lucide="<?php echo s($meta['icon']); ?>" class="w-3.5 h-3.5"></i>
                    <?php endif; ?>
                    <?php if ($showText): ?>
                        <?php echo s($meta['label']); ?>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
            <?php /** @var PDO $pdo */
            if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) echo gpc_render_bell($GLOBALS['pdo']); ?>
            <div class="ml-auto">
                <?php echo gpc_render_global_search(); ?>
            </div>
        </nav>

        <?php
        ob_start();
        $moduleHeroKey = 'default';
        $moduleHeroTitle = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
        $moduleHeroDescription = html_entity_decode(strip_tags($subtitle), ENT_QUOTES, 'UTF-8');
        $moduleHeroActionsHtml = '';
        include __DIR__ . '/../../../views/partials/module_hero.php';
        echo (string)ob_get_clean();
        ?>

        <?php if ($flash && ($flash['ok'] ?? false)): ?>
            <div data-ds-tone="success" class="<?php echo s(ui_badge_skin_classes('success', 'soft')); ?> rounded-md px-3 py-2 text-[12px]">
                <?php echo s((string)($flash['message'] ?? 'OK')); ?>
            </div>
        <?php elseif ($flash && !empty($flash['error'])): ?>
            <div data-ds-tone="danger" class="<?php echo s(ui_badge_skin_classes('danger', 'soft')); ?> rounded-md px-3 py-2 text-[12px]">
                <?php echo s((string)$flash['error']); ?>
            </div>
        <?php endif; ?>
    </header>
    <?php
    return (string)ob_get_clean();
}

// ── Geocodificación ligera por provincia (capitales españolas) ─────────────
function gpc_province_centroids(): array {
    // Capitales aproximadas (lat, lng) para usar como pin del prospecto cuando
    // sólo tenemos provincia. No es geocoder real, pero permite poblar el
    // mapa sin red ni servicio externo.
    return [
        'a coruña'    => [43.3623, -8.4115],
        'coruña'      => [43.3623, -8.4115],
        'álava'       => [42.8467, -2.6722],
        'alava'       => [42.8467, -2.6722],
        'albacete'    => [38.9943, -1.8585],
        'alicante'    => [38.3452, -0.4810],
        'almería'     => [36.8340, -2.4637],
        'almeria'     => [36.8340, -2.4637],
        'asturias'    => [43.3614, -5.8593],
        'oviedo'      => [43.3614, -5.8593],
        'ávila'       => [40.6566, -4.6812],
        'avila'       => [40.6566, -4.6812],
        'badajoz'     => [38.8786, -6.9701],
        'baleares'    => [39.5696, 2.6502],
        'palma'       => [39.5696, 2.6502],
        'barcelona'   => [41.3851, 2.1734],
        'bizkaia'     => [43.2630, -2.9350],
        'vizcaya'     => [43.2630, -2.9350],
        'bilbao'      => [43.2630, -2.9350],
        'burgos'      => [42.3439, -3.6969],
        'cáceres'     => [39.4753, -6.3724],
        'caceres'     => [39.4753, -6.3724],
        'cádiz'       => [36.5298, -6.2924],
        'cadiz'       => [36.5298, -6.2924],
        'cantabria'   => [43.4623, -3.8099],
        'santander'   => [43.4623, -3.8099],
        'castellón'   => [39.9864, -0.0513],
        'castellon'   => [39.9864, -0.0513],
        'ciudad real' => [38.9848, -3.9274],
        'córdoba'     => [37.8882, -4.7794],
        'cordoba'     => [37.8882, -4.7794],
        'cuenca'      => [40.0703, -2.1374],
        'gipuzkoa'    => [43.3183, -1.9812],
        'guipúzcoa'   => [43.3183, -1.9812],
        'san sebastián' => [43.3183, -1.9812],
        'girona'      => [41.9794, 2.8214],
        'granada'     => [37.1773, -3.5986],
        'guadalajara' => [40.6332, -3.1669],
        'huelva'      => [37.2614, -6.9447],
        'huesca'      => [42.1401, -0.4087],
        'jaén'        => [37.7796, -3.7849],
        'jaen'        => [37.7796, -3.7849],
        'la rioja'    => [42.4627, -2.4449],
        'logroño'     => [42.4627, -2.4449],
        'las palmas'  => [28.1235, -15.4366],
        'león'        => [42.5987, -5.5671],
        'leon'        => [42.5987, -5.5671],
        'lleida'      => [41.6176, 0.6200],
        'lugo'        => [43.0125, -7.5559],
        'madrid'      => [40.4168, -3.7038],
        'málaga'      => [36.7213, -4.4214],
        'malaga'      => [36.7213, -4.4214],
        'murcia'      => [37.9922, -1.1307],
        'navarra'     => [42.8125, -1.6458],
        'pamplona'    => [42.8125, -1.6458],
        'ourense'     => [42.3406, -7.8642],
        'orense'      => [42.3406, -7.8642],
        'palencia'    => [42.0096, -4.5288],
        'pontevedra'  => [42.4310, -8.6444],
        'salamanca'   => [40.9701, -5.6635],
        'segovia'     => [40.9429, -4.1088],
        'sevilla'     => [37.3891, -5.9845],
        'soria'       => [41.7665, -2.4790],
        'tarragona'   => [41.1189, 1.2445],
        'santa cruz de tenerife' => [28.4636, -16.2518],
        'tenerife'    => [28.4636, -16.2518],
        'teruel'      => [40.3456, -1.1065],
        'toledo'      => [39.8628, -4.0273],
        'valencia'    => [39.4699, -0.3763],
        'valladolid'  => [41.6523, -4.7245],
        'zamora'      => [41.5034, -5.7445],
        'zaragoza'    => [41.6488, -0.8891],
        'ceuta'       => [35.8894, -5.3213],
        'melilla'     => [35.2923, -2.9381],
    ];
}

function gpc_geocode_from_province(?string $province): ?array {
    if (!$province) return null;
    $key = mb_strtolower(trim($province));
    // Probamos también el texto entero por si traen "Madrid, España"
    $centroids = gpc_province_centroids();
    if (isset($centroids[$key])) {
        [$lat, $lng] = $centroids[$key];
    } else {
        foreach ($centroids as $name => $coord) {
            if (str_contains($key, $name)) { [$lat, $lng] = $coord; break; }
        }
    }
    if (!isset($lat)) return null;
    // jitter +/- ~0.03 grados para evitar overlap
    $lat += (mt_rand(-300, 300) / 10000);
    $lng += (mt_rand(-300, 300) / 10000);
    return ['lat' => round($lat, 6), 'lng' => round($lng, 6)];
}

// ── Drawer lateral compartido (timeline) ──────────────────────────────────
function gpc_render_timeline_drawer(): string {
    ob_start(); ?>
    <div x-data="{
            open:false, prospectId:null, loaded:false,
            handleOpenTimeline(event) {
                this.open = true;
                this.prospectId = event.detail.id;
                this.loaded = false;
                this.$nextTick(() => {
                    const bodyEl = this.$refs.body || this.$root.querySelector('[x-ref=body]');
                    fetch('router.php?view=gpc_prospects&action=prospect_history&format=html&id=' + this.prospectId)
                        .then(r => r.ok ? r.text() : '<div class=\'p-4 text-red-700 text-[12px]\'>Error al cargar</div>')
                        .then(html => {
                            const target = bodyEl || this.$root.querySelector('[x-ref=body]');
                            if (target) { target.innerHTML = html; if (window.lucide) window.lucide.createIcons(); }
                            this.loaded = true;
                        })
                        .catch(() => { this.loaded = true; });
                });
            }
         }"
         @gpc:open-timeline.window="handleOpenTimeline($event)"
         @keydown.escape.window="open=false"
         class="fixed inset-0 z-[9999] pointer-events-none"
         x-cloak>
        <div x-show="open" x-transition.opacity class="absolute inset-0 bg-slate-900/40 pointer-events-auto" @click="open=false"></div>
        <aside x-show="open"
               x-transition:enter="transition ease-out duration-200"
               x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
               x-transition:leave="transition ease-in duration-150"
               x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
               class="absolute right-0 top-0 bottom-0 w-full sm:w-[420px] bg-surface shadow-2xl pointer-events-auto flex flex-col">
            <header class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between">
                <p class="text-[12px] label-mono text-secondary uppercase tracking-widest">Timeline</p>
                <button @click="open=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?>">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </header>
            <div class="flex-1 overflow-y-auto p-4" x-ref="body">
                <p class="text-[12px] text-secondary">Cargando…</p>
            </div>
        </aside>
    </div>
    <script data-fragment-script="gestion-prospectos-clientes--helpers-2">
    (function(){
        var sc = document.currentScript;
        var el = sc ? sc.previousElementSibling : null;
        if (!el) return;
        document.querySelectorAll('body > .gpc-timeline-drawer-root').forEach(function(n){ n.remove(); });
        el.classList.add('gpc-timeline-drawer-root');
        document.body.appendChild(el);
    })();
    </script>
    <?php
    return (string)ob_get_clean();
}

// ── Buscador global (Cmd/Ctrl+K) ──────────────────────────────────────────
function gpc_render_global_search(): string {
    ob_start(); ?>
    <div x-data='{
            open: false, q: "", results: null, loading: false, timer: null,
            openModal() { this.open = true; this.$nextTick(() => this.$refs.input && this.$refs.input.focus()); },
            close() { this.open = false; this.q = ""; this.results = null; },
            onInput() {
                clearTimeout(this.timer);
                if (this.q.trim().length < 2) { this.results = null; return; }
                this.loading = true;
                this.timer = setTimeout(async () => {
                    try {
                        const r = await fetch("router.php?view=gpc_prospects&action=global_search&q=" + encodeURIComponent(this.q));
                        this.results = await r.json();
                    } catch(e) { this.results = { error: true }; }
                    this.loading = false;
                }, 220);
            },
            goto(url) { this.close(); fetch(url, { headers: { "HX-Request": "true" } }).then(r => r.text()).then(h => { document.getElementById("main-content").innerHTML = h; if (window.htmx) htmx.process(document.getElementById("main-content")); history.pushState({}, "", url); }); }
         }'
         @keydown.window="if (($event.ctrlKey || $event.metaKey) && ($event.key === 'k' || $event.key === 'K')) { $event.preventDefault(); openModal(); } if ($event.key === 'Escape' && open) close()"
         @gpc:open-search.window="openModal()"
         class="relative">

        <button type="button" @click="openModal()"
                class="<?php echo s(ui_button_classes('secondary', 'sm')); ?>"
                title="Buscar (Ctrl/Cmd+K)">
            <i data-lucide="search" class="w-3.5 h-3.5"></i>
            <span class="hidden sm:inline">Buscar</span>
            <kbd class="hidden md:inline px-1 py-0.5 rounded bg-neutral border border-secondary/15 text-[9px] font-mono ml-1">⌘K</kbd>
        </button>

        <div x-show="open" x-cloak x-transition.opacity
             class="fixed inset-0 z-[180] bg-slate-900/40 backdrop-blur-xs flex items-start justify-center pt-24 px-4"
             @click.self="close()">
            <div class="bg-surface rounded-xl shadow-2xl border border-secondary/15 w-full max-w-2xl overflow-hidden"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0">
                <div class="px-4 py-3 border-b border-secondary/10 flex items-center gap-2">
                    <i data-lucide="search" class="w-4 h-4 text-secondary"></i>
                    <input x-ref="input" type="text" x-model="q" @input="onInput()"
                           placeholder="Buscar prospectos, clientes y tickets…"
                           class="<?php echo s(ui_field_classes('text', 'sm')); ?> flex-1 text-[14px]">
                    <span x-show="loading" class="text-[10px] text-secondary">cargando…</span>
                    <button @click="close()" class="text-secondary hover:text-primary"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <div class="max-h-[60vh] overflow-y-auto p-2 text-[12px]">
                    <template x-if="!results && q.length < 2">
                        <p class="text-secondary px-3 py-6 text-center">Escribe al menos 2 caracteres…</p>
                    </template>
                    <template x-if="results && !results.error">
                        <div class="space-y-3">
                            <!-- Prospectos -->
                            <div x-show="results.prospects.length > 0">
                                <p class="text-[10px] label-mono text-secondary uppercase px-2 py-1">Prospectos · <span x-text="results.prospects.length"></span></p>
                                <template x-for="r in results.prospects" :key="'p-' + r.id">
                                    <a href="#" @click.prevent="goto('router.php?view=gpc_prospects&mode=detail&id=' + r.id)"
                                       class="flex items-start gap-2 px-2 py-1.5 rounded hover:bg-neutral">
                                        <span data-ds-component="icon-tile" data-ds-accent="special" data-ds-accent-role="icon" class="text-[10px] font-bold shrink-0" x-text="r.name.charAt(0).toUpperCase()"></span>
                                        <div class="min-w-0 flex-1">
                                            <p class="font-semibold text-primary truncate" x-text="r.name"></p>
                                            <p class="text-[10px] text-secondary truncate"><span x-text="r.company_name || ''"></span> · <span x-text="r.section"></span> · <span x-text="r.sector || ''"></span></p>
                                        </div>
                                    </a>
                                </template>
                            </div>
                            <!-- Clientes -->
                            <div x-show="results.clients.length > 0">
                                <p class="text-[10px] label-mono text-secondary uppercase px-2 py-1">Clientes · <span x-text="results.clients.length"></span></p>
                                <template x-for="r in results.clients" :key="'c-' + r.id">
                                    <a href="#" @click.prevent="goto('router.php?view=gpc_clients')"
                                       class="flex items-start gap-2 px-2 py-1.5 rounded hover:bg-neutral">
                                        <span data-ds-component="icon-tile" data-ds-accent="success" data-ds-accent-role="icon" class="text-[10px] font-bold shrink-0" x-text="r.name.charAt(0).toUpperCase()"></span>
                                        <div class="min-w-0 flex-1">
                                            <p class="font-semibold text-primary truncate" x-text="r.name"></p>
                                            <p class="text-[10px] text-secondary truncate"><span x-text="r.company || ''"></span> · <span x-text="r.email || ''"></span></p>
                                        </div>
                                    </a>
                                </template>
                            </div>
                            <!-- Tickets -->
                            <div x-show="results.tickets.length > 0">
                                <p class="text-[10px] label-mono text-secondary uppercase px-2 py-1">Tickets · <span x-text="results.tickets.length"></span></p>
                                <template x-for="r in results.tickets" :key="'t-' + r.id">
                                    <a href="#" @click.prevent="goto('router.php?view=gpc_prospects&mode=detail&id=' + r.prospect_id)"
                                       class="flex items-start gap-2 px-2 py-1.5 rounded hover:bg-neutral">
                                        <span data-ds-component="icon-tile" data-ds-accent="warning" data-ds-accent-role="icon" class="text-[10px] font-bold shrink-0">T</span>
                                        <div class="min-w-0 flex-1">
                                            <p class="font-semibold text-primary truncate" x-text="r.title"></p>
                                            <p class="text-[10px] text-secondary truncate">Prospecto: <span x-text="r.prospect_name || ('#' + r.prospect_id)"></span> · <span x-text="r.status"></span> · <span x-text="r.priority"></span></p>
                                        </div>
                                    </a>
                                </template>
                            </div>
                            <p x-show="results.counts.prospects === 0 && results.counts.clients === 0 && results.counts.tickets === 0"
                               class="text-secondary px-3 py-6 text-center">Sin resultados para "<span x-text="q"></span>".</p>
                        </div>
                    </template>
                </div>
                <div class="px-4 py-2 border-t border-secondary/10 text-[10px] text-secondary flex items-center justify-between">
                    <span>↩ abre · esc cierra · ⌘K para volver a abrir</span>
                    <span>NEXGestión · búsqueda cross-módulo</span>
                </div>
            </div>
        </div>
    </div>
    <?php
    return (string)ob_get_clean();
}

// ── Modal de plantillas (WhatsApp / Email / Llamada) ──────────────────────
function gpc_render_template_modal(PDO $pdo): string {
    $templates = [];
    try {
        $templates = $pdo->query("SELECT id, kind, name, subject, body, sector_id, lang FROM mod_gpc_templates ORDER BY kind, name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($templates as &$t) {
            $t['variants'] = gpc_template_variants($pdo, (int)$t['id']);
        }
        unset($t);
    } catch (Throwable $e) {}
    $langsCatalog = gpc_languages_catalog();
    $prefix       = (string)gpc_get_setting($pdo, 'default_phone_prefix', '+34');
    $aiDraft      = (string)gpc_get_setting($pdo, 'ai_draft_enabled', '0') === '1';

    // Datos PHP empaquetados en un único <script type="application/json"> leído por el componente Alpine.
    $bootstrap = [
        'templates' => $templates,
        'langs'     => $langsCatalog,
        'prefix'    => $prefix,
        'aiEnabled' => $aiDraft,
    ];
    $bootJson = json_encode($bootstrap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

    ob_start(); ?>
    <script type="application/json" id="gpc-template-modal-data"><?php echo $bootJson; ?></script>
    <script data-fragment-script="gpc-template-modal">
    (function () {
        if (window.__gpcTemplateModalInit) return;
        window.__gpcTemplateModalInit = true;
        function register() {
            if (typeof window.Alpine === 'undefined' || !window.Alpine.data) {
                document.addEventListener('alpine:init', register, { once: true });
                return;
            }
            window.Alpine.data('gpcTemplateModal', function () {
                let boot = { templates: [], langs: { es: 'Español' }, prefix: '+34', aiEnabled: false };
                try {
                    const el = document.getElementById('gpc-template-modal-data');
                    if (el && el.textContent) boot = JSON.parse(el.textContent);
                } catch (e) { /* boot por defecto */ }
                return {
                    open: false,
                    prospectId: null,
                    prospect: null,
                    kind: 'whatsapp',
                    templateId: 0,
                    body: '',
                    subject: '',
                    lang: 'es',
                    variantLabel: 'original',
                    templates: Array.isArray(boot.templates) ? boot.templates : [],
                    langs: boot.langs || { es: 'Español' },
                    prefix: boot.prefix || '+34',
                    aiEnabled: !!boot.aiEnabled,
                    init() {
                    },
                    handleOpenTemplate(event) {
                        this.open = true;
                        this.prospectId = event.detail && event.detail.id ? event.detail.id : null;
                        this.prospect = null;
                        this.$nextTick(() => {
                            this.refreshLangOptions();
                            this.refreshTemplateOptions();
                            this.loadProspect();
                        });
                    },
                    refreshLangOptions() {
                        const sel = this.$refs.langSelect;
                        if (!sel) return;
                        const opts = this.langOptions();
                        const cur = this.lang;
                        sel.replaceChildren();
                        opts.forEach(o => {
                            const el = document.createElement('option');
                            el.value = o.code;
                            el.textContent = o.label;
                            sel.appendChild(el);
                        });
                        if (opts.some(o => o.code === cur)) sel.value = cur;
                        else if (opts.length) { this.lang = opts[0].code; sel.value = opts[0].code; }
                        if (window.CoreSelect && typeof window.CoreSelect.refresh === 'function') window.CoreSelect.refresh(sel);
                    },
                    refreshTemplateOptions() {
                        const sel = this.$refs.tplSelect;
                        if (!sel) return;
                        const list = this.visibleTemplates();
                        const cur = String(this.templateId || 0);
                        sel.replaceChildren();
                        const first = document.createElement('option');
                        first.value = '0';
                        first.textContent = '— Sin plantilla —';
                        sel.appendChild(first);
                        list.forEach(t => {
                            const el = document.createElement('option');
                            el.value = String(t.id);
                            el.textContent = String(t.name || '');
                            sel.appendChild(el);
                        });
                        const ids = ['0'].concat(list.map(t => String(t.id)));
                        if (ids.includes(cur)) sel.value = cur;
                        else { sel.value = '0'; this.templateId = 0; }
                        if (window.CoreSelect && typeof window.CoreSelect.refresh === 'function') window.CoreSelect.refresh(sel);
                    },
                    availableLangs() {
                        const set = new Set(this.templates.filter(t => t.kind === this.kind).map(t => t.lang || 'es'));
                        return Array.from(set);
                    },
                    langOptions() {
                        const codes = this.availableLangs();
                        if (!codes.length) return [{ code: 'es', label: 'es' }];
                        return codes.map(c => ({ code: c, label: (this.langs[c] || c) + ' (' + c + ')' }));
                    },
                    visibleTemplates() {
                        const all = this.templates.filter(t => t.kind === this.kind && (t.lang || 'es') === this.lang);
                        if (!this.prospect || !this.prospect.sector_id) return all;
                        const sid = +this.prospect.sector_id;
                        return all.slice().sort((a, b) => {
                            const sa = +(a.sector_id || 0), sb = +(b.sector_id || 0);
                            const pa = sa === sid ? 0 : (sa === 0 ? 1 : 2);
                            const pb = sb === sid ? 0 : (sb === 0 ? 1 : 2);
                            return pa - pb;
                        });
                    },
                    applyVars(text) {
                        if (!this.prospect) return text;
                        let out = (text || '')
                            .replaceAll('{name}', this.prospect.name || '')
                            .replaceAll('{company}', this.prospect.company_name || '')
                            .replaceAll('{sector}', this.prospect.sector || 'tu sector')
                            .replaceAll('{agent}', 'Equipo Comercial');
                        const custom = this.prospect.custom || {};
                        Object.keys(custom).forEach(k => {
                            out = out.replaceAll('{custom.' + k + '}', custom[k] || '');
                        });
                        out = out.replace(/\{custom\.[a-z0-9_]+\}/gi, '');
                        return out;
                    },
                    pickTemplate(id) {
                        this.templateId = +id || 0;
                        const t = this.templates.find(x => +x.id === +id);
                        if (!t) { this.variantLabel = 'original'; return; }
                        let chosenBody = t.body, chosenLabel = 'original';
                        if (Array.isArray(t.variants) && t.variants.length > 0) {
                            const all = [{ label: 'original', body: t.body, weight: 1 }].concat(t.variants);
                            const sum = all.reduce((acc, v) => acc + Math.max(1, +v.weight), 0);
                            const r = Math.floor(Math.random() * sum) + 1;
                            let acc = 0;
                            for (const v of all) {
                                acc += Math.max(1, +v.weight);
                                if (r <= acc) { chosenBody = v.body; chosenLabel = v.label; break; }
                            }
                        }
                        this.body = this.applyVars(chosenBody);
                        this.subject = this.applyVars(t.subject || '');
                        this.variantLabel = chosenLabel;
                    },
                    pickFirstTemplate() {
                        const f = this.visibleTemplates()[0];
                        if (f) this.pickTemplate(f.id); else { this.templateId = 0; }
                        this.refreshTemplateOptions();
                    },
                    changeKind(kind) {
                        this.kind = kind;
                        const avail = this.availableLangs();
                        if (!avail.includes(this.lang)) this.lang = avail.includes('es') ? 'es' : (avail[0] || 'es');
                        this.refreshLangOptions();
                        this.pickFirstTemplate();
                    },
                    changeLang() {
                        this.pickFirstTemplate();
                    },
                    async loadProspect() {
                        try {
                            const r = await fetch('router.php?view=gpc_prospects&action=prospect_history&id=' + encodeURIComponent(this.prospectId));
                            const d = await r.json();
                            this.prospect = d.prospect;
                            const wanted = (this.prospect && this.prospect.lang) ? this.prospect.lang : 'es';
                            const avail = this.availableLangs();
                            this.lang = avail.includes(wanted) ? wanted : (avail.includes('es') ? 'es' : (avail[0] || 'es'));
                            this.refreshLangOptions();
                            // Si el prospecto tiene mensaje propio, úsalo como base
                            if (this.prospect && this.prospect.default_message) {
                                this.body = this.applyVars(this.prospect.default_message);
                                this.subject = '';
                                this.templateId = 0;
                                this.variantLabel = 'custom';
                                this.refreshTemplateOptions();
                            } else {
                                this.pickFirstTemplate();
                                if (!this.body) this.body = this.applyVars('Hola {name},');
                            }
                        } catch (e) {
                            this.body = 'Hola,';
                        }
                    },
                    async aiDraft() {
                        if (!this.aiEnabled) return;
                        try {
                            const fd = new FormData();
                            fd.append('prospect_id', this.prospectId);
                            fd.append('kind', this.kind);
                            const r = await fetch('router.php?view=gpc_kanban&action=ai_draft_message', { method: 'POST', body: fd });
                            const d = await r.json();
                            if (d.ok) this.body = d.text;
                        } catch (e) { /* silenciar */ }
                    },
                    emailPreviewHtml() {
                        const subj = this.subject
                            ? this.subject.replace(/&/g, '&amp;').replace(/</g, '&lt;')
                            : '<span style="color:#cbd5e1">(sin asunto)</span>';
                        const to = (this.prospect && this.prospect.email) ? this.prospect.email : 'prospecto@ejemplo.com';
                        const lines = (this.body || '').split(/\n/).map(l => {
                            const safe = l.replace(/&/g, '&amp;').replace(/</g, '&lt;');
                            return safe ? '<p style="margin:0 0 8px 0">' + safe + '</p>' : '<br>';
                        }).join('');
                        return '<html><head><style>body{font-family:Inter,Arial,sans-serif;color:#1e293b;padding:14px;font-size:13px;line-height:1.5}h1{font-size:17px;margin:0 0 6px;color:#0f172a}.sub{color:#94a3b8;font-size:11px;margin-bottom:10px;border-bottom:1px solid #e2e8f0;padding-bottom:6px}</style></head><body><h1>' + subj + '</h1><div class="sub">Para: ' + to + '</div><div>' + lines + '</div></body></html>';
                    },
                    launch() {
                        if (!this.prospect) return;
                        try {
                            const fd = new FormData();
                            fd.append('id', this.prospectId);
                            fd.append('kind', this.kind);
                            fd.append('body', this.body);
                            fd.append('variant_label', this.variantLabel || 'original');
                            fd.append('template_id', this.templateId || 0);
                            fetch('router.php?view=gpc_kanban&action=kanban_send', { method: 'POST', body: fd, headers: { 'HX-Request': 'true' } }).catch(() => {});
                        } catch (e) {}
                        if (this.kind === 'whatsapp') {
                            const phone = (this.prospect.mobile_phone || '').replace(/[^0-9+]/g, '');
                            const url = 'https://wa.me/' + phone.replace(/^\+/, '') + '?text=' + encodeURIComponent(this.body);
                            window.open(url, '_blank');
                        } else if (this.kind === 'email') {
                            const url = 'mailto:' + encodeURIComponent(this.prospect.email || '') + '?subject=' + encodeURIComponent(this.subject) + '&body=' + encodeURIComponent(this.body);
                            window.location.href = url;
                        }
                        this.open = false;
                    }
                };
            });
        }
        register();
    })();
    </script>
    <div x-data="gpcTemplateModal"
         @gpc:open-template.window="handleOpenTemplate($event)"
         @keydown.escape.window="open=false"
         class="fixed inset-0 z-[210] pointer-events-none"
         x-cloak>
        <div x-show="open" x-transition.opacity class="absolute inset-0 bg-slate-900/50 pointer-events-auto" @click="open=false"></div>
        <div x-show="open"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0"
             class="absolute inset-0 flex items-center justify-center p-4 pointer-events-none">
            <section class="bg-surface rounded-lg shadow-2xl border border-secondary/15 w-full max-w-2xl pointer-events-auto">
                <header class="px-4 py-3 border-b border-secondary/10 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[10px] label-mono text-secondary uppercase tracking-widest">Contactar con plantilla</p>
                        <h3 class="text-base font-display font-bold text-primary truncate" x-text="prospect ? prospect.name : 'Cargando…'"></h3>
                    </div>
                    <button @click="open=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm', true), ENT_QUOTES) ?> shrink-0">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </header>
                <div class="p-4 space-y-3">
                    <div class="flex flex-wrap gap-1">
                        <button type="button" @click="changeKind('whatsapp')"
                                :aria-pressed="(kind==='whatsapp').toString()"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> <?= htmlspecialchars(ui_selectable_classes('toggle'), ENT_QUOTES) ?>">
                            <i data-lucide="message-circle" class="w-3.5 h-3.5"></i> WhatsApp
                        </button>
                        <button type="button" @click="changeKind('email')"
                                :aria-pressed="(kind==='email').toString()"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> <?= htmlspecialchars(ui_selectable_classes('toggle'), ENT_QUOTES) ?>">
                            <i data-lucide="mail" class="w-3.5 h-3.5"></i> Email
                        </button>
                        <button type="button" @click="changeKind('call_script')"
                                :aria-pressed="(kind==='call_script').toString()"
                                class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> <?= htmlspecialchars(ui_selectable_classes('toggle'), ENT_QUOTES) ?>">
                            <i data-lucide="phone" class="w-3.5 h-3.5"></i> Llamada
                        </button>
                        <template x-if="aiEnabled">
                            <button type="button" @click="aiDraft()" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?> ml-auto">
                                <i data-lucide="sparkles" class="w-3.5 h-3.5"></i> Sugerir IA
                            </button>
                        </template>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Idioma</label>
                        <select x-ref="langSelect" x-model="lang" @change="changeLang()" data-core-select
                                class="<?= htmlspecialchars(ui_field_classes('select', 'sm', 'auto'), ENT_QUOTES) ?> text-[11px]"></select>
                        <p x-show="availableLangs().length === 0" class="text-[10px] text-secondary">No hay plantillas para este canal.</p>
                    </div>

                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Plantilla</label>
                        <select x-ref="tplSelect" x-model.number="templateId" @change="pickTemplate(templateId)" data-core-select
                                class="<?= htmlspecialchars(ui_field_classes('select', 'sm'), ENT_QUOTES) ?> mt-0.5 text-[12px]"></select>
                    </div>

                    <div x-show="kind==='email'">
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Asunto</label>
                        <input type="text" x-model="subject" class="<?= htmlspecialchars(ui_field_classes('text', 'sm'), ENT_QUOTES) ?> mt-0.5 text-[12px]">
                    </div>

                    <div>
                        <label class="<?= htmlspecialchars(ui_field_label_classes('sm'), ENT_QUOTES) ?>">Mensaje</label>
                        <textarea x-model="body" rows="7" class="<?= htmlspecialchars(ui_field_classes('textarea', 'md'), ENT_QUOTES) ?> mt-0.5"></textarea>
                        <p class="text-[10px] text-secondary mt-1">Variables disponibles: <code>{name}</code> <code>{company}</code> <code>{sector}</code> <code>{agent}</code> <code>{custom.x}</code></p>
                    </div>

                    <div x-show="kind==='email' && body" class="border border-secondary/15 rounded-md overflow-hidden">
                        <header class="px-2 py-1 bg-neutral/60 border-b border-secondary/10 flex items-center justify-between">
                            <span class="text-[10px] label-mono text-secondary uppercase">Vista previa email</span>
                            <span class="text-[9px] text-secondary">live render</span>
                        </header>
                        <iframe sandbox="" :srcdoc="emailPreviewHtml()"
                                style="width:100%; height: 180px; border: 0; background: #f8fafc"></iframe>
                    </div>
                </div>
                <footer class="px-4 py-3 border-t border-secondary/10 flex items-center justify-end gap-2">
                    <button @click="open=false" class="<?= htmlspecialchars(ui_button_classes('secondary', 'sm'), ENT_QUOTES) ?>">Cancelar</button>
                    <button @click="launch()" class="<?= htmlspecialchars(ui_button_classes('primary', 'sm'), ENT_QUOTES) ?>">
                        <span x-show="kind==='whatsapp'">Enviar por WhatsApp</span>
                        <span x-show="kind==='email'">Abrir en cliente de email</span>
                        <span x-show="kind==='call_script'">Marcar llamada hecha</span>
                    </button>
                </footer>
            </section>
        </div>
    </div>
    <?php
    return (string)ob_get_clean();
}

// ── Botón estándar "Historial" para listas/cards ───────────────────────────
function gpc_timeline_button(int $prospectId, string $size = 'sm'): string {
    $box = $size === 'xs' ? 'w-7 h-7' : 'w-8 h-8';
    $isz = $size === 'xs' ? '14' : '16';
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="' . $isz . '" height="' . $isz . '" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">'
         . '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></svg>';
    return '<button type="button"'
         . ' @click="window.dispatchEvent(new CustomEvent(\'gpc:open-timeline\', { detail: { id: ' . (int)$prospectId . ' } }))"'
         . ' class="' . s(ui_button_classes('primary', $size === 'xs' ? 'sm' : 'md', true)) . ' ' . $box . '"'
         . ' title="Ver historial" aria-label="Ver historial">'
         . $svg
         . '</button>';
}

// ── Enter-to-next script (inline por vista para portabilidad) ──────────────
function gpc_enter_to_next_script(): string {
    return <<<HTML
<script data-fragment-script="gpc-enter-to-next">
(function () {
  if (window.__gpcEnterToNextInit) return;
  window.__gpcEnterToNextInit = true;
  const SELECTOR_FORM = '[data-module-root="gestion_prospectos_clientes"] form.gpc-form, form.gpc-form';
  const MOVABLE_TYPES = ['text','number','email','tel','url','password','search','date','time','datetime-local'];
  function focusable(form) {
    return Array.from(form.querySelectorAll('input, select, textarea, button')).filter(el => {
      if (el.disabled || el.readOnly) return false;
      if (el.type === 'hidden') return false;
      if (el.closest('[hidden]')) return false;
      return el.offsetParent !== null || el.type === 'date';
    });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter') return;
    const t = e.target;
    if (!t || !t.form) return;
    if (!t.form.matches(SELECTOR_FORM)) return;
    const tag = (t.tagName || '').toUpperCase();
    if (tag === 'TEXTAREA') {
      if (e.ctrlKey || e.metaKey) { e.preventDefault(); (t.form.requestSubmit ? t.form.requestSubmit() : t.form.submit()); }
      return;
    }
    const moveable = tag === 'INPUT' && MOVABLE_TYPES.includes((t.type || 'text').toLowerCase());
    if (tag !== 'SELECT' && !moveable) return;
    e.preventDefault();
    const fields = focusable(t.form);
    const idx = fields.indexOf(t);
    if (idx === -1) return;
    for (let i = idx + 1; i < fields.length; i++) {
      const n = fields[i];
      const nt = (n.tagName || '').toUpperCase();
      if (nt === 'BUTTON' && (n.type === 'submit' || !n.type)) {
        (t.form.requestSubmit ? t.form.requestSubmit(n) : t.form.submit());
        return;
      }
      if (nt === 'BUTTON') continue;
      n.focus(); if (typeof n.select === 'function' && nt === 'INPUT') n.select();
      return;
    }
    (t.form.requestSubmit ? t.form.requestSubmit() : t.form.submit());
  }, true);
})();
</script>
HTML;
}

// ── Badge de método de último contacto (icono + fecha) ────────────────────
if (!function_exists('gpc_last_contact_badge')) {
    function gpc_last_contact_badge(?string $method, ?string $when, string $size = 'sm'): string {
        if (!$when) return '';
        $method = strtolower((string)$method);
        $tone = match ($method) {
            'whatsapp'                => ['bg' => 'bg-emerald-50',  'tx' => 'text-emerald-700',  'br' => 'border-emerald-200',  'icon' => 'message-circle', 'label' => 'WhatsApp'],
            'email'                   => ['bg' => 'bg-blue-50',     'tx' => 'text-blue-700',     'br' => 'border-blue-200',     'icon' => 'mail',           'label' => 'Email'],
            'call_script','tel','call'=> ['bg' => 'bg-amber-50',    'tx' => 'text-amber-700',    'br' => 'border-amber-200',    'icon' => 'phone',          'label' => 'Llamada'],
            default                   => ['bg' => 'bg-slate-50',    'tx' => 'text-slate-600',    'br' => 'border-slate-200',    'icon' => 'clock',          'label' => 'Contacto'],
        };
        $isz = $size === 'xs' ? 'w-2.5 h-2.5' : 'w-3 h-3';
        $tsz = $size === 'xs' ? 'text-[9px]'  : 'text-[10px]';
        // Recorta el "when" a fecha si viene con hora.
        $whenShort = preg_replace('/\s+\d{2}:\d{2}(?::\d{2})?$/', '', (string)$when);
        return '<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded ' . $tsz . ' ' . $tone['bg'] . ' ' . $tone['tx'] . ' border ' . $tone['br'] . '" title="Último contacto por ' . htmlspecialchars($tone['label'], ENT_QUOTES) . ' · ' . htmlspecialchars((string)$when, ENT_QUOTES) . '">'
             . '<i data-lucide="' . htmlspecialchars($tone['icon'], ENT_QUOTES) . '" class="' . $isz . '"></i>'
             . '<span>' . htmlspecialchars((string)$whenShort, ENT_QUOTES) . '</span>'
             . '</span>';
    }
}

// ── Script global para contacto rápido (WhatsApp / Email / Tel) ────────────
// Expone window.gpcQuickContact(id, kind, opts). Si opts.useDefaultMessage,
// resuelve mensaje en el servidor (prospect_history) antes de abrir la URL.
if (!function_exists('gpc_quick_contact_script')) {
    function gpc_quick_contact_script(): string {
        return <<<'HTML'
<script data-fragment-script="gpc-quick-contact">
(function () {
  if (window.gpcQuickContact) return;
  function notifyStageUpdate(id, data) {
    try {
      window.dispatchEvent(new CustomEvent('gpc:contact-registered', { detail: Object.assign({ id: id }, data || {}) }));
    } catch (e) {}
  }
  function registerContact(id, kind) {
    var fd = new FormData();
    fd.append('id', id);
    fd.append('kind', kind);
    return fetch('router.php?view=gpc_kanban&action=kanban_send', {
      method: 'POST',
      body: fd,
      headers: { 'HX-Request': 'true' }
    }).then(function (r) { return r.json().catch(function () { return null; }); })
      .then(function (d) { if (d && d.ok) notifyStageUpdate(id, d); return d; })
      .catch(function () { return null; });
  }
  function buildUrl(kind, prospect, message, subject) {
    if (kind === 'whatsapp') {
      var phone = ((prospect && prospect.mobile_phone) || '').replace(/[^0-9+]/g, '').replace(/^\+/, '');
      return 'https://wa.me/' + phone + (message ? '?text=' + encodeURIComponent(message) : '');
    }
    if (kind === 'email') {
      var to = (prospect && prospect.email) || '';
      var q = [];
      if (subject) q.push('subject=' + encodeURIComponent(subject));
      if (message) q.push('body=' + encodeURIComponent(message));
      return 'mailto:' + encodeURIComponent(to) + (q.length ? '?' + q.join('&') : '');
    }
    if (kind === 'tel' || kind === 'call_script') {
      var num = ((prospect && (prospect.mobile_phone || prospect.landline_phone)) || '').replace(/[^0-9+]/g, '');
      return 'tel:' + num;
    }
    return '#';
  }
  function openUrl(url, kind) {
    if (kind === 'email' || kind === 'tel') {
      window.location.href = url;
    } else {
      window.open(url, '_blank');
    }
  }
  window.gpcQuickContact = function (id, kind, opts) {
    opts = opts || {};
    var sendKind = (kind === 'tel') ? 'call_script' : kind;

    // Caso A · tenemos URL final con mensaje ya resuelto por el servidor:
    // abrir directamente (mismo gesto del clic, sin popup blocker).
    if (opts.url && opts.message && (kind === 'whatsapp' || kind === 'email')) {
      registerContact(id, sendKind);
      if (kind === 'whatsapp') {
        window.open(opts.url, '_blank');
      } else {
        window.location.href = opts.url;
      }
      return false;
    }

    // Caso B · no hay mensaje pre-resuelto. Pre-abrimos una ventana para sortear
    // popup blockers, luego fetch al servidor para obtener mensaje del prospecto
    // o la plantilla global del canal y abrir con ?text=...
    var preWin = null;
    if (kind === 'whatsapp') {
      try { preWin = window.open('about:blank', '_blank'); } catch (e) {}
    }
    function doOpen(url) {
      if (preWin) {
        try { preWin.location.href = url; } catch (e) { window.open(url, '_blank'); }
      } else {
        openUrl(url, kind);
      }
    }
    fetch('router.php?view=gpc_prospects&action=prospect_history&id=' + encodeURIComponent(id))
      .then(function (r) { return r.json(); })
      .then(function (d) {
        var prospect = (d && d.prospect) || null;
        var defaults = (d && d.default_templates) || {};
        var message = opts.message || '';
        var subject = opts.subject || '';
        if (kind !== 'tel' && !message) {
          if (prospect && prospect.default_message_resolved) {
            // Mensaje personalizado del prospecto (prioridad)
            message = prospect.default_message_resolved;
          } else if (defaults[sendKind] && defaults[sendKind].body) {
            // Plantilla global del canal (WhatsApp o email) como fallback
            message = defaults[sendKind].body;
          }
          if (kind === 'email' && defaults.email && defaults.email.subject && !subject) {
            subject = defaults.email.subject;
          }
        }
        registerContact(id, sendKind);
        doOpen(buildUrl(kind, prospect, message, subject));
      })
      .catch(function () {
        registerContact(id, sendKind);
        doOpen(buildUrl(kind, opts.fallbackProspect || {}, opts.message || '', opts.subject || ''));
      });
    return false;
  };
})();
</script>
HTML;
    }
}
