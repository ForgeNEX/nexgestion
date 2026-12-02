<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/includes/inscripciones_helpers.php
// Ayudantes de la vista «Inscripciones»: configuración de la ficha (mod_swim_form_settings),
// consentimientos (mod_swim_student_consents) y alta de alumnos desde el formulario de inscripción.
// Prefijo propio swim_ins_. Sin salida.

declare(strict_types=1);

require_once __DIR__ . '/playoff.php';

if (!function_exists('swim_ins_builtin_consents')) {
    /** Consentimientos fijos del prototipo: código => [etiqueta, texto de aceptación]. */
    function swim_ins_builtin_consents(): array
    {
        return [
            'privacidad' => ['label' => 'Privacidad', 'text' => 'He leído y acepto la política de privacidad y el tratamiento de los datos del alumno/a.'],
            'imagen' => ['label' => 'Imagen', 'text' => 'Autorizo el uso de la imagen del alumno/a en las actividades y comunicaciones de la escuela.'],
            'contacto' => ['label' => 'Contacto', 'text' => 'Acepto recibir avisos de la escuela por teléfono, email o WhatsApp.'],
        ];
    }

    function swim_ins_levels(): array
    {
        return ['sin_experiencia' => 'Sin experiencia', 'iniciacion' => 'Iniciación', 'intermedio' => 'Intermedio', 'avanzado' => 'Avanzado'];
    }

    function swim_ins_setting_get(PDO $pdo, string $key, mixed $default): mixed
    {
        try {
            $st = $pdo->prepare('SELECT value_json FROM mod_swim_form_settings WHERE setting_key = :k');
            $st->execute([':k' => $key]);
            $raw = $st->fetchColumn();
            if ($raw === false) {
                return $default;
            }
            $value = json_decode((string) $raw, true);
            return $value === null ? $default : $value;
        } catch (Throwable $e) {
            error_log('escuela_natacion swim_ins_setting_get: ' . $e->getMessage());
            return $default;
        }
    }

    /** Upsert portable (SELECT y luego UPDATE o INSERT). */
    function swim_ins_setting_set(PDO $pdo, string $key, mixed $value): void
    {
        $json = swim_json($value);
        $st = $pdo->prepare('SELECT id FROM mod_swim_form_settings WHERE setting_key = :k');
        $st->execute([':k' => $key]);
        $id = (int) ($st->fetchColumn() ?: 0);
        if ($id > 0) {
            $pdo->prepare('UPDATE mod_swim_form_settings SET value_json = :v, updated_at = :now WHERE id = :id')
                ->execute([':v' => $json, ':now' => swim_now(), ':id' => $id]);
            return;
        }
        $pdo->prepare('INSERT INTO mod_swim_form_settings (setting_key, value_json, updated_at) VALUES (:k, :v, :now)')
            ->execute([':k' => $key, ':v' => $json, ':now' => swim_now()]);
    }

    /**
     * Configuración vigente de la ficha.
     * @return array{obligatorio:bool,salud:bool,specialties:list<string>,consents:array<string,array{code:string,label:string,text:string,active:bool,custom:bool}>}
     */
    function swim_ins_settings(PDO $pdo, array $categories): array
    {
        $req = swim_ins_setting_get($pdo, 'required_fields', ['obligatorio' => true, 'salud' => false]);
        $req = is_array($req) ? $req : [];
        $specs = swim_ins_setting_get($pdo, 'specialties', null);
        if (!is_array($specs)) {
            $specs = array_keys($categories);
        }
        $specs = array_values(array_filter(array_map('strval', $specs), static fn($c) => isset($categories[$c])));
        $active = swim_ins_setting_get($pdo, 'consents', ['privacidad' => true, 'imagen' => true, 'contacto' => true]);
        $active = is_array($active) ? $active : [];
        $labels = swim_ins_setting_get($pdo, 'consent_labels', []);
        $labels = is_array($labels) ? $labels : [];
        $consents = [];
        foreach (swim_ins_builtin_consents() as $code => $def) {
            $consents[$code] = ['code' => $code, 'label' => $def['label'], 'text' => $def['text'], 'active' => !empty($active[$code]), 'custom' => false];
        }
        foreach ($labels as $code => $label) {
            $code = (string) $code;
            if (isset($consents[$code]) || preg_match('/^[a-z_]{2,40}$/', $code) !== 1) {
                continue;
            }
            $label = trim((string) $label) !== '' ? (string) $label : ucfirst(str_replace('_', ' ', $code));
            $consents[$code] = ['code' => $code, 'label' => $label, 'text' => 'Acepto: ' . $label . '.', 'active' => !empty($active[$code]), 'custom' => true];
        }
        return [
            'obligatorio' => !empty($req['obligatorio']),
            'salud' => !empty($req['salud']),
            'specialties' => $specs,
            'consents' => $consents,
        ];
    }

    /** Periodos donde se puede inscribir (no cerrados). @return list<array<string,mixed>> */
    function swim_ins_open_periods(PDO $pdo): array
    {
        return array_values(array_filter(swim_periods($pdo), static fn($p) => (string) $p['status'] !== 'cerrado'));
    }

    /** ¿Es una respuesta de salud «sin necesidades»? */
    function swim_ins_is_none(string $text): bool
    {
        $t = mb_strtolower(trim($text, " \t\n\r\0\x0B.-"), 'UTF-8');
        return in_array($t, ['', 'ninguna', 'ninguno', 'no', 'nada', 'sin', 'sin necesidades', 'ninguna necesidad', 'n/a', 'na'], true);
    }

    /** Normaliza un teléfono (espacios únicos) o null si no es válido. */
    function swim_ins_phone(string $raw): ?string
    {
        $raw = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
        if ($raw === '' || preg_match('/^\+?[0-9 ().\-]+$/', $raw) !== 1) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        return strlen($digits) >= 9 && strlen($digits) <= 15 ? mb_substr($raw, 0, 60) : null;
    }

    /** Últimas altas en periodos (bandeja de cribado), con consentimientos firmados. */
    function swim_ins_recent(PDO $pdo, int $limit, bool $sensitive): array
    {
        $limit = max(1, min(50, $limit));
        $rows = $pdo->query('SELECT ps.id, ps.period_id, ps.student_id, ps.status, ps.source, ps.requested_days, ps.created_at, s.first_name, s.last_name, s.student_code, s.category, s.special_need, p.name AS period_name'
            . ' FROM mod_swim_period_students ps INNER JOIN mod_swim_students s ON s.id = ps.student_id LEFT JOIN mod_swim_periods p ON p.id = ps.period_id'
            . ' ORDER BY ps.created_at DESC, ps.id DESC LIMIT ' . $limit)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ids = array_values(array_unique(array_map(static fn($r) => (int) $r['student_id'], $rows)));
        $consents = [];
        if ($ids !== []) {
            $in = implode(',', array_map('intval', $ids));
            foreach ($pdo->query("SELECT student_id, consent_code, accepted_at, accepted_by_name FROM mod_swim_student_consents WHERE student_id IN ($in) ORDER BY consent_code")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $c) {
                $consents[(int) $c['student_id']][] = ['code' => (string) $c['consent_code'], 'at' => (string) $c['accepted_at'], 'by' => (string) ($c['accepted_by_name'] ?? '')];
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $sid = (int) $r['student_id'];
            $need = trim((string) ($r['special_need'] ?? ''));
            $out[] = [
                'student_id' => $sid,
                'period_id' => (int) $r['period_id'],
                'name' => trim((string) $r['first_name'] . ' ' . (string) $r['last_name']),
                'code' => (string) ($r['student_code'] ?: ('STU-' . (1000 + $sid))),
                'category' => (string) $r['category'],
                'period' => (string) ($r['period_name'] ?? ''),
                'status' => (string) $r['status'],
                'source' => (string) $r['source'],
                'days' => (string) $r['requested_days'],
                'date' => substr((string) $r['created_at'], 0, 16),
                'consents' => $consents[$sid] ?? [],
                'has_need' => $need !== '',
                'need' => $sensitive ? $need : '',
            ];
        }
        return $out;
    }
}

if (!function_exists('swim_ins_submit')) {
    /**
     * Alta de inscripción (ficha completa). La usan «Matricular Alumno» (personal) y la página pública.
     * $source: 'inscripcion' (personal, dentro del CRM) | 'web' (familia, enlace público).
     * Valida según la «Configuración de Ficha», crea el alumno (STU-xxxx), su contacto y sus firmas,
     * y lo inscribe en el periodo como pendiente de cribado.
     */
    function swim_ins_submit(PDO $pdo, array $post, string $source = 'inscripcion'): array
    {
        $isWeb = $source === 'web';
        $in = static fn(string $k, int $max = 200): string => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($post[$k] ?? '')) ?? ''), 0, $max, 'UTF-8');
        $list = static function (string $key) use ($post): array {
            $raw = $post[$key] ?? [];
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : ($raw === '' ? [] : preg_split('/[\s,]+/', $raw));
            }
            return is_array($raw) ? array_values(array_unique(array_filter(array_map(static fn($v) => trim((string) $v), $raw), static fn($v) => $v !== ''))) : [];
        };

        try {
            $period = swim_period($pdo, (int) ($post['period_id'] ?? 0));
            if (!$period || (string) $period['status'] === 'cerrado') {
                return ['ok' => false, 'error' => 'Elige un periodo abierto (curso o intensivo) para la inscripción.'];
            }
            $categories = swim_categories($pdo, (int) $period['id']);
            $settings = swim_ins_settings($pdo, swim_categories($pdo));

            // Datos personales.
            $first = $in('first_name', 120);
            $last = $in('last_name', 160);
            if ($first === '') {
                return ['ok' => false, 'error' => 'El nombre del alumno/a es obligatorio.', 'field' => 'first_name'];
            }
            $birth = null;
            $ageMonths = null;
            $ageYears = null;
            $birthRaw = $in('birth_date', 10);
            if ($birthRaw !== '') {
                $birth = swim_valid_date($birthRaw);
                if ($birth === null || $birth > swim_today() || $birth < '1900-01-01') {
                    return ['ok' => false, 'error' => 'La fecha de nacimiento no es válida.', 'field' => 'birth_date'];
                }
                $diff = (new DateTimeImmutable($birth))->diff(new DateTimeImmutable(swim_today()));
                $ageMonths = $diff->y * 12 + $diff->m;
                $ageYears = $diff->y;
            } elseif ($in('age', 6) !== '') {
                $ageRaw = str_replace(',', '.', $in('age', 6));
                if (!is_numeric($ageRaw) || (float) $ageRaw < 0 || (float) $ageRaw > 110) {
                    return ['ok' => false, 'error' => 'La edad no es válida.', 'field' => 'age'];
                }
                if (($post['age_unit'] ?? 'anos') === 'meses') {
                    $ageMonths = (int) round((float) $ageRaw);
                    $ageYears = intdiv($ageMonths, 12);
                } else {
                    $ageYears = (int) floor((float) $ageRaw);
                    $ageMonths = (int) round((float) $ageRaw * 12);
                }
            }

            // Categoría: debe estar entre las especialidades de la ficha y habilitada en el periodo.
            $offered = array_values(array_filter($settings['specialties'], static fn($c) => isset($categories[$c]) && $categories[$c]['enabled']));
            $category = $in('category', 40);
            if ($category === '' && $ageMonths !== null) {
                $suggested = swim_category_for_age(array_intersect_key($categories, array_flip($offered)), $ageMonths);
                $category = (string) ($suggested ?? '');
            }
            if ($category === '') {
                return ['ok' => false, 'error' => 'Elige la categoría del alumno/a.', 'field' => 'category'];
            }
            if (!in_array($category, $offered, true)) {
                $why = !in_array($category, $settings['specialties'], true) ? 'no está entre las especialidades de la ficha' : 'no se oferta en ' . $period['name'];
                return ['ok' => false, 'error' => 'La categoría «' . swim_category_label($categories, $category) . '» ' . $why . '.', 'field' => 'category'];
            }
            $level = (string) ($post['level'] ?? 'iniciacion');
            if (!isset(swim_ins_levels()[$level])) {
                $level = 'iniciacion';
            }

            // Días y franja preferidos.
            $days = [];
            foreach ($list('days') as $d) {
                $d = strtoupper($d);
                if (!isset(swim_days()[$d])) {
                    return ['ok' => false, 'error' => 'Día no válido: ' . $d . '.', 'field' => 'days'];
                }
                if (!in_array($d, $period['weekdays_list'], true)) {
                    return ['ok' => false, 'error' => swim_days()[$d] . ' no es lectivo en ' . $period['name'] . '.', 'field' => 'days'];
                }
                $days[$d] = true;
            }
            $days = array_values(array_filter(array_keys(swim_days()), static fn($d) => isset($days[$d])));
            if ($days === []) {
                return ['ok' => false, 'error' => 'Marca al menos un día preferido.', 'field' => 'days'];
            }
            $timeStart = null;
            $timeEnd = null;
            $franja = $in('franja', 20);
            if ($franja !== '') {
                [$a, $b] = array_pad(explode('-', $franja, 2), 2, '');
                $timeStart = swim_valid_time($a);
                $timeEnd = swim_valid_time($b);
                if ($timeStart === null || $timeEnd === null || swim_minutes($timeEnd) <= swim_minutes($timeStart)) {
                    return ['ok' => false, 'error' => 'La franja horaria preferida no es válida.', 'field' => 'franja'];
                }
            }

            // Contacto (obligatorio según la ficha).
            $tutor = $in('tutor', 160);
            $phoneRaw = $in('phone', 60);
            $email = mb_strtolower($in('email', 190), 'UTF-8');
            if ($settings['obligatorio']) {
                if ($tutor === '') {
                    return ['ok' => false, 'error' => 'El tutor o responsable es obligatorio.', 'field' => 'tutor'];
                }
                if ($phoneRaw === '') {
                    return ['ok' => false, 'error' => 'El teléfono es obligatorio.', 'field' => 'phone'];
                }
                if ($email === '') {
                    return ['ok' => false, 'error' => 'El email es obligatorio.', 'field' => 'email'];
                }
            }
            $phone = null;
            if ($phoneRaw !== '') {
                $phone = swim_ins_phone($phoneRaw);
                if ($phone === null) {
                    return ['ok' => false, 'error' => 'El teléfono no es válido (de 9 a 15 cifras, p. ej. +34 600 000 000).', 'field' => 'phone'];
                }
            }
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return ['ok' => false, 'error' => 'El email no es válido.', 'field' => 'email'];
            }

            // Salud / necesidades especiales.
            $need = mb_substr(trim((string) ($post['special_need'] ?? '')), 0, 500, 'UTF-8');
            if ($settings['salud'] && $need === '') {
                return ['ok' => false, 'error' => 'Indica las necesidades especiales o de salud (escribe «Ninguna» si no hay).', 'field' => 'special_need'];
            }
            $needStored = swim_ins_is_none($need) ? null : $need;

            // Consentimientos: todos los activos son obligatorios.
            $accepted = $list('consents');
            $toSign = [];
            foreach ($settings['consents'] as $code => $c) {
                if (!$c['active']) {
                    continue;
                }
                if (!in_array($code, $accepted, true)) {
                    return ['ok' => false, 'error' => 'Falta aceptar el consentimiento de ' . $c['label'] . '.', 'field' => 'consent_' . $code];
                }
                $toSign[] = $code;
            }

            // Duplicado: mismo nombre ya inscrito en este periodo.
            $dup = $pdo->prepare('SELECT s.id, s.student_code FROM mod_swim_students s INNER JOIN mod_swim_period_students ps ON ps.student_id = s.id WHERE ps.period_id = :p AND LOWER(s.first_name) = :f AND LOWER(s.last_name) = :l AND ps.status <> :baja LIMIT 1');
            $dup->execute([':p' => $period['id'], ':f' => mb_strtolower($first, 'UTF-8'), ':l' => mb_strtolower($last, 'UTF-8'), ':baja' => 'baja']);
            if ($row = $dup->fetch(PDO::FETCH_ASSOC)) {
                $code = (string) ($row['student_code'] ?: swim_next_student_code($pdo, (int) $row['id']));
                if ($isWeb) {
                    return ['ok' => false, 'error' => 'Ya hay una inscripción a nombre de ' . $first . ' ' . $last . ' en ' . $period['name'] . '. Si es un error, contacta con la escuela.'];
                }
                return ['ok' => false, 'error' => $first . ' ' . $last . ' ya está inscrito/a en ' . $period['name'] . ' (' . $code . ').'];
            }

            $now = swim_now();
            $pdo->beginTransaction();
            $extra = [];
            if ($need !== '' && $needStored === null) {
                $extra['Salud'] = $need;
            }
            $extra['Alta'] = $isWeb ? 'Invitación por correo (la familia rellenó la ficha)' : 'Formulario de inscripción';
            $pdo->prepare('INSERT INTO mod_swim_students (first_name, last_name, birth_date, age_years, age_months, category, experience_level, requested_days_json, requested_time_start, requested_time_end, payment_status, monthly_fee_cents, is_active, special_need, extra_data_json, created_by_user_id, created_at, updated_at) VALUES (:f, :l, :b, :ay, :am, :c, :e, :days, :ts, :te, :pay, 0, 1, :sn, :x, :u, :now1, :now2)')
                ->execute([
                    ':f' => $first, ':l' => $last, ':b' => $birth, ':ay' => $ageYears, ':am' => $ageMonths, ':c' => $category, ':e' => $level,
                    ':days' => swim_json($days), ':ts' => $timeStart, ':te' => $timeEnd, ':pay' => 'pendiente', ':sn' => $needStored,
                    ':x' => swim_json($extra), ':u' => $isWeb ? null : (swim_user_id() ?: null), ':now1' => $now, ':now2' => $now,
                ]);
            $studentId = (int) $pdo->lastInsertId();
            $studentCode = swim_next_student_code($pdo, $studentId);
            $pdo->prepare('UPDATE mod_swim_students SET student_code = :code WHERE id = :id')->execute([':code' => $studentCode, ':id' => $studentId]);

            if ($tutor !== '' || $phone !== null || $email !== '') {
                $isSelf = $tutor === '' || mb_strtolower($tutor, 'UTF-8') === mb_strtolower(trim($first . ' ' . $last), 'UTF-8');
                $pdo->prepare('INSERT INTO mod_swim_student_contacts (student_id, role, contact_name, phone, email, is_primary, created_at, updated_at) VALUES (:s, :r, :n, :p, :e, 1, :now1, :now2)')
                    ->execute([':s' => $studentId, ':r' => $isSelf ? 'propio' : 'tutor', ':n' => $tutor !== '' ? $tutor : trim($first . ' ' . $last), ':p' => $phone, ':e' => $email !== '' ? $email : null, ':now1' => $now, ':now2' => $now]);
            }

            $signer = $tutor !== '' ? $tutor : trim($first . ' ' . $last);
            $sel = $pdo->prepare('SELECT id FROM mod_swim_student_consents WHERE student_id = :s AND consent_code = :c');
            $upd = $pdo->prepare('UPDATE mod_swim_student_consents SET accepted_at = :at, accepted_by_name = :by, source = :src WHERE id = :id');
            $ins = $pdo->prepare('INSERT INTO mod_swim_student_consents (student_id, consent_code, accepted_at, accepted_by_name, source) VALUES (:s, :c, :at, :by, :src)');
            foreach ($toSign as $code) {
                $sel->execute([':s' => $studentId, ':c' => $code]);
                $cid = (int) ($sel->fetchColumn() ?: 0);
                if ($cid > 0) {
                    $upd->execute([':at' => $now, ':by' => mb_substr($signer, 0, 160), ':src' => $source, ':id' => $cid]);
                } else {
                    $ins->execute([':s' => $studentId, ':c' => $code, ':at' => $now, ':by' => mb_substr($signer, 0, 160), ':src' => $source]);
                }
            }

            swim_enroll_in_period($pdo, $period, $studentId, $days, $timeStart, $timeEnd, $isWeb ? 'web' : 'inscripcion');
            $pdo->commit();

            $name = trim($first . ' ' . $last);
            $periodName = (string) $period['name'];
            return swim_logged($pdo, $isWeb ? 'inscripcion_web' : 'inscripcion', [
                'ok' => true,
                'message' => 'Inscripción registrada: ' . $name . ' (' . $studentCode . ') pendiente de cribado en ' . $periodName,
                'student_id' => $studentId,
                'student_code' => $studentCode,
                'student_name' => $name,
                'period_id' => (int) $period['id'],
                'period_name' => $periodName,
                'category' => $category,
                'days' => implode('', $days),
                'consents' => $toSign,
                'has_need' => $needStored !== null,
                'created_at' => substr($now, 0, 16),
                'cribado_url' => swim_view_url('natacion_cribado', ['period_id' => (int) $period['id']]),
                'alumno_url' => swim_view_url('natacion_alumnos', ['student_id' => $studentId, 'q' => $studentCode]),
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('escuela_natacion swim_ins_submit: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'No se pudo registrar la inscripción.'];
        }
    }
}
