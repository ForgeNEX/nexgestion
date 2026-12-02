<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/views/horario_curso.php
// HORARIO CURSO (prototipo Vercel «Escuela del Agua»): una columna por profesor activo en el día,
// franjas de clase encadenadas con cupo, alumnos con fechas de alta/baja, arrastrar y soltar,
// asistente «Añadir alumno», ficha lateral, ausencias temporales y «Horario del Día».

declare(strict_types=1);

/** @var PDO $pdo */
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
if (!swim_schema_ready($pdo)) { echo swim_schema_notice(); return; }
require_once dirname(__DIR__) . '/includes/horario_curso_helpers.php';
require_once dirname(__DIR__) . '/includes/semana_helpers.php';

$flash = isset($module_action_result) && is_array($module_action_result) ? $module_action_result : null;
$canSensitive = swim_can_sensitive($gestor_modulos ?? null, isset($current_group_id) ? (int) $current_group_id : null);
$canEdit = swim_can('natacion_horario_curso.editar', $gestor_modulos ?? null, isset($current_group_id) ? (int) $current_group_id : null);

$dayNames = swim_days();
$dayShort = ['L' => 'Lun', 'M' => 'Mar', 'X' => 'Mié', 'J' => 'Jue', 'V' => 'Vie', 'S' => 'Sáb'];
$period = null;
$periods = [];
$categories = [];
$teachers = [];
$week = [];
$studentsOut = [];
$absencesByTeacher = [];
$users = [];
$day = 'L';
$ref = swim_today();
$dayDates = [];
$totalStudents = 0;
$loadError = null;
$dv = null;

$hcMix = static function (string $hex, float $ratio): string {
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (preg_match('/^[0-9a-fA-F]{6}$/', $hex) !== 1) {
        return '#f1f5f9';
    }
    $out = '#';
    foreach ([0, 2, 4] as $i) {
        $c = hexdec(substr($hex, $i, 2));
        $out .= str_pad(dechex((int) round(255 + ($c - 255) * $ratio)), 2, '0', STR_PAD_LEFT);
    }
    return $out;
};
$hcColor = static function (string $hex): string {
    return preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1 ? $hex : '#64748b';
};

try {
    $periods = swim_periods($pdo);
    $period = swim_selected_period($pdo);
    if ($period) {
        $pid = (int) $period['id'];
        $categories = swim_categories($pdo, $pid);
        $weekdays = $period['weekdays_list'] ?: ['L', 'M', 'X', 'J', 'V'];
        $ref = swim_reference_date($period);
        $reqDate = swim_valid_date((string) ($_GET['date'] ?? ''));
        if ($reqDate !== null && $reqDate >= $period['starts_on'] && $reqDate <= $period['ends_on']) {
            $ref = $reqDate;
        }
        $reqDay = strtoupper(trim((string) ($_GET['day'] ?? '')));
        $refLetter = swim_day_letter_for_date($ref);
        if (in_array($reqDay, $weekdays, true)) {
            $day = $reqDay;
        } elseif ($reqDate !== null && $refLetter !== null && in_array($refLetter, $weekdays, true)) {
            $day = $refLetter;
        } elseif ($refLetter !== null && in_array($refLetter, $weekdays, true)) {
            $day = $refLetter;
        } else {
            $day = $weekdays[0];
        }
        foreach ($weekdays as $d) {
            $dayDates[$d] = swim_hc_day_date($period, $d, $ref);
        }

        $teachers = swim_period_teachers($pdo, $pid);
        $teacherIds = array_map(static fn($t) => $t['user_id'], $teachers);

        // Franjas del periodo y altas que solapan con la semana de referencia (2 consultas).
        $st = $pdo->prepare('SELECT id, teacher_user_id, day, position, start_time, end_time, duration_min, manual_delta_min, category_code FROM mod_swim_course_slots WHERE period_id = :p ORDER BY teacher_user_id, day, position, id');
        $st->execute([':p' => $pid]);
        $slotRows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ss = $pdo->prepare('SELECT ss.slot_id, ss.student_id, ss.valid_from, ss.valid_until FROM mod_swim_slot_students ss INNER JOIN mod_swim_course_slots cs ON cs.id = ss.slot_id WHERE cs.period_id = :p AND (ss.valid_until IS NULL OR ss.valid_until >= :d) ORDER BY ss.id');
        $ss->execute([':p' => $pid, ':d' => min($dayDates ?: [$ref])]);
        $slotDay = [];
        foreach ($slotRows as $r) {
            $slotDay[(int) $r['id']] = (string) $r['day'];
        }
        $inSlot = [];
        foreach ($ss->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $sid = (int) $r['slot_id'];
            $date = $dayDates[$slotDay[$sid] ?? ''] ?? null;
            if ($date === null || (string) $r['valid_from'] > $date || ($r['valid_until'] !== null && (string) $r['valid_until'] < $date)) {
                continue;
            }
            $inSlot[$sid][] = (int) $r['student_id'];
        }
        $slotsBy = [];
        foreach ($slotRows as $r) {
            $id = (int) $r['id'];
            $cat = $r['category_code'] ?: null;
            $slotsBy[(int) $r['teacher_user_id']][(string) $r['day']][] = [
                'id' => $id,
                's' => substr((string) $r['start_time'], 0, 5),
                'e' => substr((string) $r['end_time'], 0, 5),
                'd' => (int) $r['duration_min'],
                'm' => (int) $r['manual_delta_min'],
                'c' => $cat,
                'cap' => swim_slot_capacity($period, $categories, $cat),
                'st' => array_values(array_unique($inSlot[$id] ?? [])),
            ];
        }
        // Horas, duración y «overtime» de cada franja con los alumnos vigentes en la fecha del día.
        foreach ($dayDates as $d => $date) {
            foreach (swim_course_day($pdo, $period, $d, $date) as $cdCol) {
                $tu = (int) $cdCol['teacher']['user_id'];
                $byId = [];
                foreach ($cdCol['slots'] as $cs) {
                    $byId[(int) $cs['id']] = $cs;
                }
                foreach ($slotsBy[$tu][$d] ?? [] as $i => $sl) {
                    $cs = $byId[$sl['id']] ?? null;
                    if ($cs) {
                        $slotsBy[$tu][$d][$i]['s'] = substr((string) $cs['start_time'], 0, 5);
                        $slotsBy[$tu][$d][$i]['e'] = substr((string) $cs['end_time'], 0, 5);
                        $slotsBy[$tu][$d][$i]['d'] = (int) $cs['duration_min'];
                        $slotsBy[$tu][$d][$i]['ot'] = !empty($cs['overtime']);
                    }
                }
            }
        }
        $absOn = [];
        foreach ($dayDates as $d => $date) {
            $absOn[$d] = swim_hc_absences_on($pdo, $teacherIds, $date);
        }
        foreach ($weekdays as $d) {
            $week[$d] = [];
            foreach ($teachers as $t) {
                $cfg = $t['days'][$d] ?? null;
                if (!$cfg || !$cfg['is_active']) {
                    continue;
                }
                // Disponibilidad de esa semana (2.2.0): libra ⇒ columna ausente; horas distintas ⇒ franjas fuera rayadas.
                $abs = $absOn[$d][$t['user_id']] ?? null;
                $wk = null;
                $colSlots = $slotsBy[$t['user_id']][$d] ?? [];
                try {
                    $on = swim_teacher_cfg_on($pdo, $period, $t, $dayDates[$d]);
                    if ($on === null || !empty($on['week_override'])) {
                        $wkStart = swim_week_start($dayDates[$d]);
                        $wk = ['off' => $on === null, 's' => $on['start_time'] ?? null, 'e' => $on['end_time'] ?? null, 'n' => (string) ($on['week_notes'] ?? ''), 'week' => $wkStart];
                        if ($on === null && $abs === null) {
                            $abs = ['id' => 0, 'date_from' => max($wkStart, (string) $period['starts_on']), 'date_to' => min(date('Y-m-d', (int) strtotime($wkStart . ' +6 day')), (string) $period['ends_on']), 'reason' => 'Libra esta semana', 'week' => true];
                        }
                        if ($on !== null) {
                            foreach ($colSlots as $i => $sl) {
                                $colSlots[$i]['o'] = swim_minutes($sl['s']) < swim_minutes((string) $on['start_time']) || swim_minutes($sl['e']) > swim_minutes((string) $on['end_time']);
                            }
                        }
                    }
                } catch (Throwable $e) {
                    error_log('escuela_natacion horario_curso semana: ' . $e->getMessage());
                }
                $week[$d][] = ['t' => $t['user_id'], 'absent' => $abs, 'wk' => $wk, 'slots' => $colSlots];
            }
        }
        if ($teacherIds !== []) {
            $in = implode(',', array_map('intval', $teacherIds));
            $ab = $pdo->prepare("SELECT id, user_id, date_from, date_to, reason FROM mod_swim_teacher_absences WHERE user_id IN ($in) AND date_to >= :d ORDER BY date_from");
            $ab->execute([':d' => min(swim_today(), $ref)]);
            foreach ($ab->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $absencesByTeacher[(int) $r['user_id']][] = ['id' => (int) $r['id'], 'from' => (string) $r['date_from'], 'to' => (string) $r['date_to'], 'reason' => (string) ($r['reason'] ?? '')];
            }
        }

        // «Horario del Día»: proyección de la fecha del día (marcas, cambios puntuales y extras).
        $dvIds = [];
        try {
            $proj = swim_day_projection($pdo, $dayDates[$day] ?? $ref);
            $dvAbs = swim_hc_absences_on($pdo, $teacherIds, $dayDates[$day] ?? $ref);
            $dv = ['date' => $proj['date'], 'closed' => $proj['closed'] ?? null, 'cols' => []];
            foreach ($proj['teachers'] as $pc) {
                $pt = $pc['teacher'];
                $dvSlots = [];
                foreach ($pc['slots'] as $ps) {
                    $reg = [];
                    foreach ($ps['regular'] as $r) {
                        $reg[] = [(int) $r['student_id'], (string) $r['status']];
                        $dvIds[] = (int) $r['student_id'];
                    }
                    $ext = [];
                    foreach ($ps['extras'] as $x) {
                        $ext[] = [(int) $x['student_id'], (string) $x['kind'], (string) $x['status']];
                        $dvIds[] = (int) $x['student_id'];
                    }
                    $dvSlots[] = ['id' => (int) $ps['id'], 's' => substr((string) $ps['start_time'], 0, 5), 'e' => substr((string) $ps['end_time'], 0, 5), 'd' => (int) $ps['duration_min'], 'c' => $ps['category_code'] ?: null, 'cap' => (int) $ps['capacity'], 'free' => (int) $ps['free'], 'ot' => !empty($ps['overtime']), 'reg' => $reg, 'ext' => $ext];
                }
                $dv['cols'][] = ['t' => (int) $pt['user_id'], 'absent' => (bool) $pc['absent'], 'abs' => isset($dvAbs[(int) $pt['user_id']]), 'off' => !empty($pt['week_off']), 'slots' => $dvSlots];
            }
        } catch (Throwable $e) {
            error_log('escuela_natacion horario_curso proyección: ' . $e->getMessage());
        }

        // Alumnos del periodo (bandeja) + colocados.
        $ps = $pdo->prepare('SELECT student_id, requested_days, requested_time_start, requested_time_end, status FROM mod_swim_period_students WHERE period_id = :p');
        $ps->execute([':p' => $pid]);
        $periodStudents = [];
        foreach ($ps->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $periodStudents[(int) $r['student_id']] = $r;
            if ((string) $r['status'] !== 'baja') {
                $totalStudents++;
            }
        }
        $ids = array_keys($periodStudents);
        foreach ($inSlot as $list) {
            foreach ($list as $sid) {
                $ids[] = $sid;
            }
        }
        foreach ($dvIds as $sid) {
            $ids[] = $sid;
        }
        $brief = swim_students_brief($pdo, $ids, $canSensitive);
        $linkIds = [];
        foreach ($brief as $b) {
            foreach ($b['links'] as $l) {
                if (!isset($brief[(int) $l['id']])) {
                    $linkIds[] = (int) $l['id'];
                }
            }
        }
        if ($linkIds !== []) {
            $brief += swim_students_brief($pdo, $linkIds, $canSensitive);
        }
        $reqRows = [];
        $idList = array_keys($brief);
        foreach (array_chunk($idList, 400) as $chunk) {
            $rows = $pdo->query('SELECT id, requested_days_json, requested_time_start, requested_time_end FROM mod_swim_students WHERE id IN (' . implode(',', array_map('intval', $chunk)) . ')')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $r) {
                $reqRows[(int) $r['id']] = $r;
            }
        }
        $expLabels = ['sin_experiencia' => 'Sin experiencia', 'iniciacion' => 'Iniciación', 'intermedio' => 'Intermedio', 'avanzado' => 'Avanzado', 'perfeccionamiento' => 'Perfeccionamiento'];
        foreach ($brief as $id => $b) {
            $p = $periodStudents[$id] ?? null;
            $daysRaw = $p ? (string) $p['requested_days'] : '';
            if ($daysRaw === '') {
                $json = swim_json_decode((string) ($reqRows[$id]['requested_days_json'] ?? ''), []);
                $daysRaw = is_array($json) ? implode('', array_map('strval', $json)) : '';
            }
            $contacts = [];
            foreach ($b['contacts'] as $c) {
                $contacts[] = ['r' => $c['role'], 'n' => $c['name'], 'p' => $c['phone'], 'e' => $c['email']];
            }
            $exp = (string) $b['experience'];
            $studentsOut[$id] = [
                'id' => $id,
                'n' => $b['name'],
                'fn' => $b['first_name'],
                'ln' => $b['last_name'],
                'code' => $b['code'],
                'cat' => $b['category'],
                'age' => $b['age_label'],
                'exp' => $expLabels[$exp] ?? ($exp !== '' ? ucfirst(str_replace('_', ' ', $exp)) : '—'),
                'ne' => $b['has_special_need'],
                'need' => $b['special_need'],
                'days' => implode('', swim_parse_days($daysRaw)),
                'ts' => swim_valid_time((string) ($p['requested_time_start'] ?? ($reqRows[$id]['requested_time_start'] ?? ''))) ?? '',
                'te' => swim_valid_time((string) ($p['requested_time_end'] ?? ($reqRows[$id]['requested_time_end'] ?? ''))) ?? '',
                'inp' => $p !== null && (string) $p['status'] !== 'baja',
                'links' => array_values(array_map(static fn($l) => ['id' => (int) $l['id'], 'r' => (string) $l['relation']], $b['links'])),
                'contacts' => $contacts,
            ];
        }

        $known = array_flip($teacherIds);
        $us = $pdo->query("SELECT id, name FROM users WHERE status = 'active' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($us as $u) {
            if (!isset($known[(int) $u['id']])) {
                $users[] = ['id' => (int) $u['id'], 'name' => (string) $u['name']];
            }
        }
    }
} catch (Throwable $e) {
    error_log('escuela_natacion horario_curso: ' . $e->getMessage());
    $loadError = 'No se pudo cargar el horario curso.';
}

$pid = $period ? (int) $period['id'] : 0;
$dayDate = $dayDates[$day] ?? $ref;
$urlParams = ['period_id' => $pid ?: null, 'day' => $day];
if (isset($_GET['date']) && swim_valid_date((string) $_GET['date']) !== null) {
    $urlParams['date'] = (string) $_GET['date'];
}
$selfUrl = swim_view_url('natacion_horario_curso', $urlParams);
$dayUrls = [];
foreach ($dayDates as $d => $_) {
    $dayUrls[$d] = swim_view_url('natacion_horario_curso', ['period_id' => $pid ?: null, 'day' => $d] + (isset($urlParams['date']) ? ['date' => $urlParams['date']] : []));
}
$focus = (int) ($_GET['focus'] ?? 0);

// Estado del día activo.
$teacherMap = [];
foreach ($teachers as $i => $t) {
    if (mb_strlen($t['initials'], 'UTF-8') < 2) {
        $teachers[$i]['initials'] = mb_strtoupper(mb_substr(trim($t['name']), 0, 2, 'UTF-8'), 'UTF-8');
    }
    $teacherMap[$t['user_id']] = $teachers[$i];
}
$cols = $week[$day] ?? [];
$activeCount = 0;
$slotCount = 0;
$assignedSeats = 0;
foreach ($cols as $col) {
    if ($col['absent']) {
        continue;
    }
    $activeCount++;
    $slotCount += count($col['slots']);
    foreach ($col['slots'] as $sl) {
        $assignedSeats += count($sl['st']);
    }
}
$placedWeek = [];
foreach ($week as $list) {
    foreach ($list as $c) {
        foreach ($c['slots'] as $sl) {
            foreach ($sl['st'] as $sid) {
                $placedWeek[$sid] = true;
            }
        }
    }
}
$tabCounts = [];
foreach ($week as $d => $list) {
    $a = 0;
    $x = 0;
    foreach ($list as $c) {
        $c['absent'] ? $x++ : $a++;
    }
    $tabCounts[$d] = ['a' => $a, 'x' => $x];
}
$periodLabel = static function (array $p, array $all): string {
    if ($p['kind'] !== 'intensivo') {
        return 'Curso';
    }
    $n = 0;
    foreach ($all as $q) {
        if ($q['kind'] === 'intensivo') {
            $n++;
            if ((int) $q['id'] === (int) $p['id']) {
                return 'Intensivo ' . $n;
            }
        }
    }
    return 'Intensivo';
};
$catStyle = static function (?string $code) use ($categories, $hcMix, $hcColor): string {
    $c = $categories[(string) $code] ?? null;
    $dot = $hcColor($c['color_dot'] ?? '#94a3b8');
    $txt = $hcColor($c['color_text'] ?? '#334155');
    return '--c:' . $dot . ';--ct:' . $txt . ';--cb:' . $hcMix($dot, 0.07) . ';--cd:' . $hcMix($dot, 0.8);
};
$countTone = static function (int $n): string {
    return $n >= 4 ? 'r' : ($n >= 2 ? 'a' : 'g');
};
$hasSiblingPlaced = static function (int $sid) use ($studentsOut, $placedWeek): bool {
    foreach ($studentsOut[$sid]['links'] ?? [] as $l) {
        if (isset($placedWeek[(int) $l['id']])) {
            return true;
        }
    }
    return false;
};
$defaultFrom = $period ? swim_hc_default_from($period) : swim_today();
$fmtShort = static function (string $date): string {
    $ts = strtotime($date);
    return $ts ? date('d/m', $ts) : $date;
};

$catsPayload = [];
foreach ($categories as $code => $c) {
    $dot = $hcColor($c['color_dot']);
    $catsPayload[$code] = ['code' => $code, 'label' => $c['label'], 'dot' => $dot, 'text' => $hcColor($c['color_text']), 'bg' => $hcMix($dot, 0.07), 'bd' => $hcMix($dot, 0.8), 'max' => $c['max'], 'on' => $c['enabled']];
}
$teachersPayload = [];
foreach ($teachers as $t) {
    $days = [];
    foreach ($t['days'] as $d => $cfg) {
        $days[$d] = ['a' => $cfg['is_active'], 's' => $cfg['start_time'], 'e' => $cfg['end_time']];
    }
    $teachersPayload[$t['user_id']] = ['id' => $t['user_id'], 'name' => $t['name'], 'ini' => $t['initials'], 'role' => $t['role'], 'color' => $hcColor($t['color']), 'specs' => $t['specialties'], 'days' => $days, 'abs' => $absencesByTeacher[$t['user_id']] ?? []];
}
$payload = [
    'period' => $period ? ['id' => $pid, 'name' => (string) $period['name'], 'starts' => (string) $period['starts_on'], 'ends' => (string) $period['ends_on'], 'from' => $defaultFrom, 'cap' => (int) $period['default_capacity']] : null,
    'day' => $day,
    'dayDate' => $dayDate,
    'dayDates' => $dayDates,
    'days' => $dayNames,
    'short' => $dayShort,
    'cats' => $catsPayload,
    'teachers' => $teachersPayload,
    'week' => $week,
    'students' => $studentsOut,
    'palette' => swim_teacher_palette(),
    'dayUrls' => $dayUrls,
    'focus' => $focus,
    'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80),
    'canEdit' => $canEdit,
    'canSensitive' => $canSensitive,
    'today' => swim_today(),
    'dv' => $dv,
    'step' => $period ? (int) $period['step_minutes'] : 5,
];
?>
<div class="swim-root" data-module-root="escuela_natacion" data-swim-view="horario_curso" data-swim-url="<?php echo s($selfUrl); ?>">
<?php echo swim_ui_assets(); ?>
<?php echo swim_flash($flash); ?>

  <div class="swim-hc-head">
    <div class="swim-hc-top">
      <div class="swim-brand">
        <div class="swim-brand__logo"><?php echo swim_icon('waves', 'swim-ico swim-ico--lg'); ?></div>
        <div>
          <div class="swim-brand__name">Escuela del Agua</div>
          <div class="swim-brand__sub">Sistema de Gestión · Centro Acuático</div>
        </div>
      </div>
      <div class="swim-hc-stats">
        <div class="swim-hc-stat"><div class="swim-hc-stat__v"><?php echo number_format($totalStudents, 0, ',', '.'); ?></div><div class="swim-hc-stat__l">Alumnos totales</div></div>
        <div class="swim-hc-stat"><div class="swim-hc-stat__v" data-hc-stat="assigned"><?php echo $assignedSeats; ?></div><div class="swim-hc-stat__l">Asignados hoy</div></div>
        <div class="swim-hc-stat"><div class="swim-hc-stat__v"><?php echo $activeCount; ?></div><div class="swim-hc-stat__l">Profesores activos</div></div>
        <div class="swim-hc-stat"><div class="swim-hc-stat__v"><?php echo $slotCount; ?></div><div class="swim-hc-stat__l">Franjas horarias</div></div>
      </div>
      <div class="swim-hc-search">
        <?php echo swim_icon('search', 'swim-ico swim-ico--sm swim-hc-search__ico'); ?>
        <input type="search" class="<?php echo s(swim_field_classes('text', 'sm')); ?> swim-hc-search__q" data-hc-search placeholder="Buscar alumno y localizar..." autocomplete="off" aria-label="Buscar alumno y localizar">
        <div class="swim-hc-search__res hidden" data-hc-results role="listbox"></div>
      </div>
      <div class="swim-hc-actions">
        <?php if ($categories !== []): ?>
        <div class="swim-hc-catf">
          <div class="swim-menu">
            <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm swim-hc-btn swim-hc-catf__btn" data-swim-menu-toggle data-hc-catbtn aria-haspopup="true"><?php echo swim_icon('filter', 'swim-ico swim-ico--sm'); ?><i class="swim-hc-catf__dot hidden" data-hc-catdot></i><span data-hc-catlabel>Categoría</span></button>
            <div class="swim-menu__list swim-hc-catf__list hidden" role="menu" aria-label="Filtrar por categoría">
              <button type="button" class="swim-menu__item" data-hc-legend="" role="menuitem"><span class="swim-hc-catf__all"></span>Todas las categorías</button>
              <?php foreach ($categories as $code => $c): ?>
                <button type="button" class="swim-menu__item swim-hc-catf__i" data-hc-legend="<?php echo s($code); ?>" style="<?php echo s($catStyle($code)); ?>" role="menuitem"><i></i><?php echo s($c['label']); ?></button>
              <?php endforeach; ?>
            </div>
          </div>
          <button type="button" class="swim-btn swim-btn--ghost swim-btn--sm swim-btn--icon hidden" data-hc-catclear title="Quitar filtro de categoría" aria-label="Quitar filtro de categoría"><?php echo swim_icon('x', 'swim-ico swim-ico--sm'); ?></button>
        </div>
        <?php endif; ?>
        <div class="swim-menu">
          <button type="button" class="swim-btn swim-btn--emerald swim-btn--sm swim-hc-btn" data-swim-menu-toggle <?php echo $period ? '' : 'disabled'; ?>><?php echo swim_icon('download', 'swim-ico swim-ico--sm'); ?>Descargar</button>
          <div class="swim-menu__list swim-hc-dl hidden">
            <div class="swim-hc-dl__head">
              <span>Formato</span>
              <span class="swim-hc-dl__seg" role="group" aria-label="Alcance">
                <button type="button" data-hc-scope="day">Día</button><button type="button" class="is-active" data-hc-scope="week">Semana</button>
              </span>
            </div>
            <button type="button" class="swim-menu__item" data-hc-export="csv"><span aria-hidden="true">📊</span>CSV (.csv)</button>
            <button type="button" class="swim-menu__item" data-hc-export="json"><span aria-hidden="true">🗂️</span>JSON (.json)</button>
            <button type="button" class="swim-menu__item" data-hc-export="html"><span aria-hidden="true">🌐</span>HTML (.html)</button>
          </div>
        </div>
        <button type="button" class="swim-btn swim-btn--blue swim-btn--sm swim-hc-btn" data-hc-dayview <?php echo $period ? '' : 'disabled'; ?>><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm'); ?>Horario del Día</button>
        <?php if ($canEdit && $period): ?>
          <?php if ($teachers !== []): ?><button type="button" class="swim-btn swim-btn--sm swim-hc-btn swim-hc-btn--block" data-swim-open="hc-block"><span class="swim-hc-plus">+</span> Añadir Bloque</button><?php endif; ?>
          <button type="button" class="swim-btn swim-btn--sm swim-hc-btn" data-swim-open="hc-teacher"><span class="swim-hc-plus">+</span> Profesor</button>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($period): ?>
    <div class="swim-hc-tabsrow">
      <nav class="swim-hc-tabs" aria-label="Días del periodo">
        <?php foreach ($dayDates as $d => $date): $cnt = $tabCounts[$d] ?? ['a' => 0, 'x' => 0]; ?>
          <a class="swim-hc-tab<?php echo $d === $day ? ' is-active' : ''; ?>" <?php echo swim_nav_attrs($dayUrls[$d]); ?> title="<?php echo s($dayNames[$d] . ' ' . swim_hc_fmt_date($date)); ?>" <?php echo $d === $day ? 'aria-current="page"' : ''; ?>>
            <?php echo s($dayNames[$d]); ?>
            <span class="swim-hc-tab__n"><?php echo (int) $cnt['a']; ?></span>
            <?php if ($cnt['x'] > 0): ?><span class="swim-hc-tab__x">-<?php echo (int) $cnt['x']; ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="swim-hc-tabsrow__side">
        <span class="swim-hc-refdate" title="Fecha de referencia del día: altas, bajas y ausencias vigentes"><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm'); ?><?php echo s($dayNames[$day] . ' ' . swim_hc_fmt_date($dayDate)); ?></span>
        <?php if (count($periods) > 1): ?>
          <div class="swim-seg swim-hc-periods" role="tablist" aria-label="Periodo">
            <?php foreach ($periods as $p): ?>
              <a class="swim-seg__b<?php echo (int) $p['id'] === $pid ? ' is-active' : ''; ?>" <?php echo swim_nav_attrs(swim_view_url('natacion_horario_curso', ['period_id' => (int) $p['id'], 'day' => $day])); ?> title="<?php echo s($p['name']); ?>"><?php echo s($periodLabel($p, $periods)); ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>

<?php if ($loadError !== null): ?>
  <div class="swim-empty swim-hc-emptybox"><?php echo s($loadError); ?></div>
<?php elseif (!$period): ?>
  <div class="swim-empty swim-hc-emptybox">
    <div class="swim-hc-empty__ico">🏊</div>
    <p class="swim-hc-empty__t">No hay periodos creados</p>
    <p>Crea el curso y los intensivos en <a class="swim-hc-link" <?php echo swim_nav_attrs(swim_view_url('natacion_parametros')); ?>>Temporadas y parámetros</a>.</p>
  </div>
<?php elseif ($teachers === []): ?>
  <div class="swim-empty swim-hc-emptybox">
    <div class="swim-hc-empty__ico">🏊</div>
    <p class="swim-hc-empty__t">Este periodo aún no tiene profesores</p>
    <p>Añade los profesores y su disponibilidad en <a class="swim-hc-link" <?php echo swim_nav_attrs(swim_view_url('natacion_parametros', ['period_id' => $pid])); ?>>Temporadas y parámetros</a> y encuadra a los alumnos en el <a class="swim-hc-link" <?php echo swim_nav_attrs(swim_view_url('natacion_cribado', ['period_id' => $pid])); ?>>Cribado</a>. El horario curso se genera al consolidarlo.</p>
    <?php if ($canEdit): ?><p><button type="button" class="swim-btn swim-btn--sm" data-swim-open="hc-teacher">+ Añadir profesor aquí</button></p><?php endif; ?>
  </div>
<?php else: ob_start(); ?>
  <div class="swim-hc-board swim-hscroll" data-hc-board>
    <div class="swim-hc-cols">
    <?php foreach ($cols as $col):
        $t = $teacherMap[$col['t']];
        $cfg = $t['days'][$day];
        $absent = $col['absent'];
        $nStudents = 0;
        foreach ($col['slots'] as $sl) {
            $nStudents += count($sl['st']);
        }
        $grad = $absent ? 'linear-gradient(135deg,color-mix(in srgb,var(--sw-y-600) 87%,transparent),color-mix(in srgb,var(--sw-y-500) 67%,transparent))' : 'linear-gradient(135deg,' . $hcColor($t['color']) . 'ee,' . $hcColor($t['color']) . '99)';
        $pendFrom = $absent ? max($absent['date_from'], $defaultFrom) : $defaultFrom;
        $wk = $col['wk'] ?? null;
        $weekOnly = $absent && !empty($absent['week']);
        $realAbs = $absent && !$weekOnly;
        ?>
      <section class="swim-hc-col<?php echo $absent ? ' is-absent' : ''; ?>" data-hc-col="<?php echo (int) $t['user_id']; ?>" data-hc-specs="<?php echo s(implode(',', $t['specialties'])); ?>" aria-label="<?php echo s($t['name']); ?>">
        <header class="swim-hc-th" style="background:<?php echo s($grad); ?>">
          <div class="swim-hc-th__row">
            <div class="swim-hc-th__who">
              <span class="swim-hc-th__ini"><?php echo s($t['initials']); ?></span>
              <div class="swim-hc-th__txt">
                <p class="swim-hc-th__name" title="<?php echo s($t['name']); ?>"><?php echo s($t['name']); ?></p>
                <p class="swim-hc-th__role"><?php echo s($t['role']); ?><?php echo $t['contract_until'] ? ' · Temp' : ''; ?></p>
              </div>
            </div>
            <div class="swim-hc-th__btns">
              <button type="button" class="swim-hc-th__ok swim-hc-th__wkb<?php echo $wk ? ' is-on' : ''; ?>" data-wk-open data-wk-user="<?php echo (int) $t['user_id']; ?>" data-wk-week="<?php echo s($wk['week'] ?? swim_week_start($dayDate)); ?>" title="Disponibilidad esta semana" aria-label="Disponibilidad esta semana de <?php echo s($t['name']); ?>"><?php echo swim_icon('calendar', 'swim-ico swim-ico--sm'); ?></button>
            <?php if ($canEdit): ?>
              <button type="button" class="swim-hc-th__ok<?php echo $realAbs ? ' is-off' : ''; ?>" data-hc-absence="<?php echo (int) $t['user_id']; ?>" title="<?php echo $realAbs ? 'Ausencia temporal: gestionar' : 'Marcar ausencia temporal'; ?>" aria-label="<?php echo $realAbs ? 'Gestionar ausencia de ' . s($t['name']) : 'Marcar ausencia temporal de ' . s($t['name']); ?>"><?php echo $realAbs ? '✕' : '✓'; ?></button>
            <?php endif; ?>
            </div>
          </div>
          <div class="swim-hc-th__time">
            <input type="time" class="swim-hc-time" value="<?php echo s($cfg['start_time']); ?>" data-hc-hours="start" data-hc-teacher="<?php echo (int) $t['user_id']; ?>" aria-label="Hora de inicio de <?php echo s($t['name']); ?>" step="300" <?php echo $canEdit ? '' : 'disabled'; ?>>
            <span class="swim-hc-th__dash">–</span>
            <input type="time" class="swim-hc-time" value="<?php echo s($cfg['end_time']); ?>" data-hc-hours="end" data-hc-teacher="<?php echo (int) $t['user_id']; ?>" aria-label="Hora de fin de <?php echo s($t['name']); ?>" step="300" <?php echo $canEdit ? '' : 'disabled'; ?>>
          </div>
          <div class="swim-hc-th__foot">
            <div class="swim-hc-th__chips">
              <?php foreach (array_slice($t['specialties'], 0, 3) as $code): ?>
                <span class="swim-hc-th__chip" title="<?php echo s(swim_category_label($categories, $code)); ?>"><?php echo s(mb_substr(swim_category_label($categories, $code), 0, 6, 'UTF-8')); ?></span>
              <?php endforeach; ?>
              <?php if (count($t['specialties']) > 3): ?>
                <span class="swim-hc-th__chip" title="<?php echo s(implode(', ', array_map(static fn($c) => swim_category_label($categories, $c), array_slice($t['specialties'], 3)))); ?>">+<?php echo count($t['specialties']) - 3; ?></span>
              <?php endif; ?>
            </div>
            <span class="swim-hc-th__count"><?php echo $nStudents; ?> alumnos</span>
          </div>
          <?php if ($wk): ?>
            <div class="swim-hc-th__wk"><?php echo swim_wk_chip($wk['off'], $wk['s'], $wk['e'], $wk['n']); ?></div>
          <?php endif; ?>
          <?php if ($realAbs): ?>
            <div class="swim-hc-th__abs">AUSENCIA TEMPORAL · <?php echo s($fmtShort($absent['date_from'])); ?>–<?php echo s($fmtShort($absent['date_to'])); ?></div>
          <?php endif; ?>
        </header>

        <?php if ($weekOnly): ?>
          <div class="swim-hc-pending swim-hc-pending--week">
            <p class="swim-hc-pending__t">📅 Libra esta semana</p>
            <p class="swim-hc-pending__s"><?php echo $nStudents > 0 ? ($nStudents === 1 ? 'Su alumno no tiene' : 'Sus ' . $nStudents . ' alumnos no tienen') . ' clase con él del ' . s($fmtShort($absent['date_from'])) . ' al ' . s($fmtShort($absent['date_to'])) . '.' : 'Sin alumnos esta semana.'; ?><?php echo $wk && $wk['n'] !== '' ? ' · ' . s($wk['n']) : ''; ?></p>
            <?php if ($nStudents > 0): ?><p class="swim-hc-pending__s"><a class="swim-hc-link" <?php echo swim_nav_attrs(swim_view_url('natacion_horario_diario', ['date' => $dayDate])); ?>>Cambios puntuales en el Horario de uso diario →</a></p><?php endif; ?>
            <div class="swim-hc-pending__list">
              <?php foreach ($col['slots'] as $sl): foreach ($sl['st'] as $sid): $stu = $studentsOut[$sid] ?? null; if (!$stu) { continue; } ?>
                <div class="swim-hc-pchip" style="<?php echo s($catStyle($stu['cat'])); ?>" data-hc-student="<?php echo (int) $sid; ?>" data-hc-cat="<?php echo s($stu['cat']); ?>" title="<?php echo s($stu['n']); ?>" tabindex="0">
                  <span class="swim-hc-pchip__t"><?php echo s($sl['s']); ?></span>
                  <span class="swim-hc-pchip__n"><?php echo s($stu['fn'] . ' ' . explode(' ', $stu['ln'])[0]); ?></span>
                  <?php if ($stu['ne']): ?><b class="swim-hc-ne" title="<?php echo s($stu['need'] !== '' ? $stu['need'] : 'Necesidad especial'); ?>">⚠NE</b><?php endif; ?>
                </div>
              <?php endforeach; endforeach; ?>
            </div>
          </div>
        <?php elseif ($absent): ?>
          <div class="swim-hc-pending">
            <p class="swim-hc-pending__t">⏳ Pendientes de reubicar</p>
            <p class="swim-hc-pending__s"><?php echo $nStudents > 0 ? 'Arrastra cada alumno a otro profesor · del ' . s($fmtShort($pendFrom)) . ' al ' . s($fmtShort((string) $absent['date_to'])) . ' (vuelve después)' : 'Sin alumnos que reubicar'; ?><?php echo $absent['reason'] !== '' ? ' · ' . s($absent['reason']) : ''; ?></p>
            <div class="swim-hc-pending__list">
              <?php foreach ($col['slots'] as $sl): foreach ($sl['st'] as $sid): $stu = $studentsOut[$sid] ?? null; if (!$stu) { continue; } ?>
                <div class="swim-hc-pchip" style="<?php echo s($catStyle($stu['cat'])); ?>" data-hc-student="<?php echo (int) $sid; ?>" data-hc-from="<?php echo (int) $sl['id']; ?>" data-hc-fromdate="<?php echo s($pendFrom); ?>" data-hc-until="<?php echo s((string) $absent['date_to']); ?>" data-hc-cat="<?php echo s($stu['cat']); ?>" <?php echo $canEdit ? 'draggable="true"' : ''; ?> title="<?php echo s($stu['n']); ?>" tabindex="0">
                  <span class="swim-hc-pchip__t"><?php echo s($sl['s']); ?></span>
                  <span class="swim-hc-pchip__n"><?php echo s($stu['fn'] . ' ' . explode(' ', $stu['ln'])[0]); ?></span>
                  <?php if ($stu['ne']): ?><b class="swim-hc-ne" title="<?php echo s($stu['need'] !== '' ? $stu['need'] : 'Necesidad especial'); ?>">⚠NE</b><?php endif; ?>
                  <span class="swim-hc-pchip__bang">!</span>
                </div>
              <?php endforeach; endforeach; ?>
            </div>
          </div>
        <?php else: ?>
          <div class="swim-hc-slots">
            <?php if ($col['slots'] === []): ?>
              <div class="swim-hc-slot swim-hc-slot--none">
                <?php if ($canEdit): ?>
                  <button type="button" class="swim-hc-gen" data-hc-genslots="<?php echo (int) $t['user_id']; ?>" data-hc-gs="<?php echo s($cfg['start_time']); ?>" data-hc-ge="<?php echo s($cfg['end_time']); ?>" title="Crea las franjas vacías de <?php echo s($cfg['start_time'] . ' a ' . $cfg['end_time']); ?>">⚡ Generar franjas</button>
                  <span class="swim-hc-empty"><?php echo s($cfg['start_time'] . ' – ' . $cfg['end_time']); ?> sin franjas</span>
                <?php else: ?>
                  <span class="swim-hc-empty">Sin franjas en esta jornada.</span>
                <?php endif; ?>
              </div>
            <?php endif; ?>
            <?php foreach ($col['slots'] as $sl):
                $n = count($sl['st']);
                $full = $n >= $sl['cap'];
                ?>
              <div class="swim-hc-slot<?php echo $full ? ' is-full' : ''; ?><?php echo !empty($sl['o']) ? ' swim-wk-out' : ''; ?><?php echo !empty($sl['ot']) ? ' is-overtime' : ''; ?>"<?php echo !empty($sl['ot']) ? ' title="Termina después de su jornada"' : (!empty($sl['o']) ? ' title="Fuera de su disponibilidad esta semana"' : ''); ?> data-hc-slot="<?php echo (int) $sl['id']; ?>" data-hc-slotcat="<?php echo s((string) $sl['c']); ?>" data-hc-teacher="<?php echo (int) $t['user_id']; ?>">
                <div class="swim-hc-slot__head">
                  <div class="swim-hc-slot__time">
                    <span class="swim-hc-slot__s"><?php echo s($sl['s']); ?></span><span class="swim-hc-slot__ar">→</span><span class="swim-hc-slot__e"><?php echo s($sl['e']); ?></span><?php if (!empty($sl['ot'])): ?><span class="swim-hc-slot__ot" aria-label="Termina después de su jornada">⚠</span><?php endif; ?>
                    <span class="swim-hc-slot__d" title="<?php echo $sl['m'] !== 0 ? 'Ajuste manual ' . ($sl['m'] > 0 ? '+' : '') . $sl['m'] . ' min' : 'Duración automática'; ?>"><?php echo (int) $sl['d']; ?>m</span>
                    <span class="swim-hc-slot__n swim-hc-slot__n--<?php echo $countTone($n); ?>" title="<?php echo $n . ' de ' . $sl['cap'] . ' plazas'; ?>"><?php echo $n; ?>/<?php echo (int) $sl['cap']; ?></span>
                  </div>
                  <?php if ($canEdit): ?>
                  <div class="swim-hc-slot__btns">
                    <button type="button" class="swim-hc-mini" data-hc-delta="-1" aria-label="Acortar <?php echo (int) $period['step_minutes']; ?> min">−</button>
                    <button type="button" class="swim-hc-mini" data-hc-delta="1" aria-label="Alargar <?php echo (int) $period['step_minutes']; ?> min">+</button>
                    <button type="button" class="swim-hc-mini swim-hc-mini--dark" data-hc-add title="Añadir alumno" aria-label="Añadir alumno a la franja <?php echo s($sl['s']); ?>">+</button>
                  </div>
                  <?php endif; ?>
                </div>
                <div class="swim-hc-slot__body">
                  <?php if ($n === 0): ?>
                    <span class="swim-hc-empty">Vacío – arrastra o usa +</span>
                  <?php endif; ?>
                  <?php foreach ($sl['st'] as $sid): $stu = $studentsOut[$sid] ?? null; if (!$stu) { continue; } ?>
                    <div class="swim-hc-chipwrap">
                      <div class="swim-hc-chip" style="<?php echo s($catStyle($stu['cat'])); ?>" data-hc-student="<?php echo (int) $sid; ?>" data-hc-from="<?php echo (int) $sl['id']; ?>" data-hc-cat="<?php echo s($stu['cat']); ?>" <?php echo $canEdit ? 'draggable="true"' : ''; ?> title="<?php echo s($stu['n']); ?>" tabindex="0" role="button">
                        <?php if ($hasSiblingPlaced((int) $sid)): ?><span class="swim-hc-chip__link" title="Tiene hermanos o vinculados">👫</span><?php endif; ?>
                        <span class="swim-hc-chip__n"><?php echo s($stu['fn'] . ' ' . explode(' ', $stu['ln'])[0]); ?></span>
                        <?php if ($stu['ne']): ?><b class="swim-hc-ne" title="<?php echo s($stu['need'] !== '' ? $stu['need'] : 'Necesidad especial'); ?>">⚠NE</b><?php endif; ?>
                      </div>
                      <?php if ($canEdit): ?><button type="button" class="swim-hc-chip__x" data-hc-remove="<?php echo (int) $sid; ?>" title="Quitar alumno" aria-label="Quitar a <?php echo s($stu['n']); ?>">×</button><?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>

      <?php if ($cols === []): ?>
        <div class="swim-hc-noteachers">
          <div class="swim-hc-empty__ico">🏊</div>
          <p class="swim-hc-empty__t">Sin profesores activos</p>
          <p class="swim-muted swim-small"><?php echo s($dayNames[$day]); ?> no tiene profesores disponibles. Revisa su disponibilidad en <a class="swim-hc-link" <?php echo swim_nav_attrs(swim_view_url('natacion_parametros', ['period_id' => $pid])); ?>>Temporadas y parámetros</a>.</p>
        </div>
      <?php endif; ?>
      <?php if ($canEdit): ?>
        <div class="swim-hc-col swim-hc-col--add">
          <button type="button" class="swim-hc-addcol" data-swim-open="hc-teacher"><span class="swim-hc-addcol__i">➕</span><span class="swim-hc-addcol__t">Añadir profesor</span></button>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php echo preg_replace('/>\s+</', '><', (string) ob_get_clean()); endif; ?>


  <!-- Añadir alumno (asistente en 2 pasos) -->
  <div class="swim-modal hidden" data-swim-modal="hc-add" role="dialog" aria-modal="true" aria-labelledby="swim-hc-add-t">
    <div class="swim-modal__box swim-hc-mbox">
      <div class="swim-hc-mhead">
        <div class="swim-between swim-row">
          <div>
            <h3 class="swim-hc-mhead__t" id="swim-hc-add-t">Añadir alumno</h3>
            <p class="swim-hc-mhead__s" data-hc-add-sub></p>
          </div>
          <button type="button" class="swim-hc-mhead__x" data-swim-close aria-label="Cerrar">✕</button>
        </div>
        <div class="swim-hc-steps">
          <span class="swim-hc-step is-on" data-hc-step="1"><b>1</b>Categoría</span>
          <span class="swim-hc-steps__line"></span>
          <span class="swim-hc-step" data-hc-step="2"><b>2</b>Alumno</span>
        </div>
      </div>
      <div class="swim-hc-mbody">
        <div data-hc-pane="1">
          <p class="swim-hc-mtext" data-hc-add-intro></p>
          <div class="swim-hc-catgrid" data-hc-catgrid></div>
        </div>
        <div data-hc-pane="2" class="hidden">
          <div class="swim-hc-pane2top">
            <button type="button" class="swim-hc-back" data-hc-back>← Cambiar categoría <span class="swim-hc-pill" data-hc-catpill></span></button>
            <label class="swim-hc-from"><span>Alta desde</span><input type="date" class="<?php echo s(swim_field_classes('text', 'sm', 'inline')); ?>" data-hc-validfrom></label>
          </div>
          <input type="search" class="<?php echo s(swim_field_classes('text', 'md')); ?> swim-hc-mq" data-hc-q placeholder="Buscar por nombre..." autocomplete="off" aria-label="Buscar alumno por nombre">
          <div class="swim-hc-list" data-hc-list></div>
          <p class="swim-hc-listfoot" data-hc-listfoot></p>
        </div>
      </div>
    </div>
  </div>

  <!-- Quitar alumno (baja con fecha) -->
  <div class="swim-modal hidden" data-swim-modal="hc-remove" role="dialog" aria-modal="true" aria-labelledby="swim-hc-rm-t">
    <div class="swim-modal__box">
      <div class="swim-modal__head"><h3 class="swim-modal__title" id="swim-hc-rm-t">Quitar alumno de la franja</h3><button type="button" class="swim-x" data-swim-close aria-label="Cerrar"><?php echo swim_icon('x'); ?></button></div>
      <div class="swim-modal__body swim-form">
        <p class="swim-hc-mtext" data-hc-rm-text></p>
        <label><span class="<?php echo s(swim_label_classes()); ?>">A partir de</span><input type="date" class="<?php echo s(swim_field_classes('text')); ?>" data-hc-rm-date></label>
        <p class="swim-muted swim-xs">Es una baja con fecha: el alumno sigue en el horario hasta el día anterior y el historial se conserva.</p>
      </div>
      <div class="swim-modal__foot"><button type="button" class="swim-btn swim-btn--ghost" data-swim-close>Cancelar</button><button type="button" class="swim-btn swim-btn--red" data-hc-rm-ok>Dar de baja</button></div>
    </div>
  </div>

  <!-- Ausencia temporal del profesor -->
  <div class="swim-modal hidden" data-swim-modal="hc-absence" role="dialog" aria-modal="true" aria-labelledby="swim-hc-ab-t">
    <div class="swim-modal__box swim-hc-mbox swim-hc-mbox--md">
      <div class="swim-hc-mhead swim-hc-mhead--orange">
        <div class="swim-between swim-row">
          <div><h3 class="swim-hc-mhead__t" id="swim-hc-ab-t">Ausencia temporal</h3><p class="swim-hc-mhead__s" data-hc-ab-sub></p></div>
          <button type="button" class="swim-hc-mhead__x" data-swim-close aria-label="Cerrar">✕</button>
        </div>
      </div>
      <div class="swim-hc-mbody">
        <div data-hc-ab-list></div>
        <form hx-boost="false" class="swim-form" data-hc-ab-form>
          <div class="swim-form swim-form-2">
            <label><span class="<?php echo s(swim_label_classes()); ?>">Desde *</span><input type="date" name="date_from" required class="<?php echo s(swim_field_classes('text')); ?>"></label>
            <label><span class="<?php echo s(swim_label_classes()); ?>">Hasta *</span><input type="date" name="date_to" required class="<?php echo s(swim_field_classes('text')); ?>"></label>
          </div>
          <label><span class="<?php echo s(swim_label_classes()); ?>">Motivo</span><input type="text" name="reason" maxlength="255" placeholder="ej. Baja médica, formación, vacaciones…" class="<?php echo s(swim_field_classes('text')); ?>"></label>
          <p class="swim-muted swim-xs">Mientras dure, la columna del profesor se muestra en naranja y sus alumnos pasan a «Pendientes de reubicar».</p>
          <button type="submit" class="swim-hc-bigbtn swim-hc-bigbtn--orange">Marcar ausencia</button>
        </form>
      </div>
    </div>
  </div>

<?php if ($period && $teachers !== []): echo swim_wk_block($pdo, ['view' => 'horario_curso', 'viewId' => 'natacion_horario_curso', 'action' => 'week_override', 'period' => $period, 'teachers' => $teachers, 'week' => $dayDate, 'canEdit' => $canEdit]); endif; ?>

  <!-- Añadir profesor -->
  <div class="swim-modal hidden" data-swim-modal="hc-teacher" role="dialog" aria-modal="true" aria-labelledby="swim-hc-tp-t">
    <div class="swim-modal__box swim-hc-mbox swim-hc-mbox--md">
      <div class="swim-hc-mhead">
        <div class="swim-between swim-row">
          <h3 class="swim-hc-mhead__t" id="swim-hc-tp-t">Añadir profesor</h3>
          <button type="button" class="swim-hc-mhead__x" data-swim-close aria-label="Cerrar">✕</button>
        </div>
      </div>
      <form hx-boost="false" class="swim-hc-mbody swim-hc-tform" data-hc-tform>
        <label><span class="swim-hc-flabel">Usuario del CRM *</span>
          <select name="user_id" required class="<?php echo s(swim_field_classes('select')); ?>">
            <option value="">— Elige un usuario —</option>
            <?php foreach ($users as $u): ?><option value="<?php echo (int) $u['id']; ?>"><?php echo s($u['name']); ?></option><?php endforeach; ?>
          </select>
          <?php if ($users === []): ?><span class="swim-muted swim-xs">Todos los usuarios activos ya son profesores de este periodo.</span><?php endif; ?>
        </label>
        <label><span class="swim-hc-flabel">Rol / Cargo</span><input type="text" name="role_label" maxlength="60" placeholder="ej. Coordinador (opcional)" class="<?php echo s(swim_field_classes('text')); ?>"></label>
        <div><span class="swim-hc-flabel">Categorías habilitadas *</span>
          <div class="swim-pick swim-hc-tcats">
            <?php foreach ($categories as $code => $c): ?>
              <label><input type="checkbox" name="specialties" value="<?php echo s($code); ?>"><span class="swim-cat swim-hc-tcat" style="<?php echo s($catStyle($code)); ?>"><?php echo s($c['label']); ?></span></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div><span class="swim-hc-flabel">Color</span>
          <div class="swim-pick swim-hc-swatches">
            <?php foreach (swim_teacher_palette() as $i => $hex): ?>
              <label title="<?php echo s($hex); ?>"><input type="radio" name="color_hex" value="<?php echo s($hex); ?>" <?php echo $i === 5 ? 'checked' : ''; ?>><span class="swim-swatch" style="--c:<?php echo s($hex); ?>"></span></label>
            <?php endforeach; ?>
          </div>
        </div>
        <p class="swim-muted swim-xs">Se crea con disponibilidad de 16:00 a 21:00 (sábado 09:00–13:00) en los días lectivos del periodo; ajústala en su columna o en Temporadas y parámetros.</p>
        <button type="submit" class="swim-hc-bigbtn" data-hc-tsubmit disabled>Añadir profesor</button>
      </form>
    </div>
  </div>

  <!-- Horario del Día (vista compacta) -->
  <div class="swim-modal hidden swim-hc-daymodal" data-swim-modal="hc-dayview" role="dialog" aria-modal="true" aria-labelledby="swim-hc-dv-t">
    <div class="swim-modal__box swim-hc-dvbox">
      <div class="swim-hc-dvhead">
        <div class="swim-hc-dvhead__l">
          <div>
            <h3 class="swim-hc-dvhead__t" id="swim-hc-dv-t">📅 Horario del Día</h3>
            <p class="swim-hc-dvhead__s" data-hc-dv-sub></p>
          </div>
          <button type="button" class="swim-hc-dvpend hidden" data-dv-pendbtn><span class="swim-hc-dvpend__i">⏳</span><span><b data-dv-pendn></b><small>Pulsa para ver la lista →</small></span></button>
        </div>
        <div class="swim-row">
          <span class="swim-hc-dvleg"><i class="is-ok"></i>Disponible</span>
          <span class="swim-hc-dvleg"><i class="is-abs"></i>Ausente</span>
          <button type="button" class="swim-hc-dvhead__x" data-swim-close aria-label="Cerrar">✕</button>
        </div>
      </div>
      <div class="swim-hc-dvmain">
        <div class="swim-hc-dvbody" data-hc-dv-body></div>
        <aside class="swim-hc-dvside hidden" data-dv-side aria-label="Pendientes de reubicar"></aside>
      </div>
    </div>
  </div>

<?php if ($period && $canEdit && $teachers !== []): ?>
  <!-- Añadir Bloque (franja vacía en el horario curso) -->
  <div class="swim-modal hidden" data-swim-modal="hc-block" role="dialog" aria-modal="true" aria-labelledby="swim-hc-bl-t">
    <div class="swim-modal__box swim-hc-mbox swim-hc-mbox--md">
      <div class="swim-hc-mhead">
        <div class="swim-between swim-row">
          <div><h3 class="swim-hc-mhead__t" id="swim-hc-bl-t">Añadir Bloque al Horario del Curso</h3><p class="swim-hc-mhead__s">Franja de clase vacía · si la hora queda fuera de la jornada, se amplía</p></div>
          <button type="button" class="swim-hc-mhead__x" data-swim-close aria-label="Cerrar">✕</button>
        </div>
      </div>
      <form hx-boost="false" class="swim-hc-mbody swim-hc-tform" data-hc-bform>
        <label><span class="swim-hc-flabel">Profesor *</span>
          <select name="user_id" required class="<?php echo s(swim_field_classes('select')); ?>">
            <?php foreach ($teachers as $bt): ?><option value="<?php echo (int) $bt['user_id']; ?>" data-specs="<?php echo s(implode(',', $bt['specialties'])); ?>"><?php echo s($bt['name']); ?></option><?php endforeach; ?>
          </select>
        </label>
        <div class="swim-form-2 swim-form">
          <label><span class="swim-hc-flabel">Día *</span>
            <select name="day" required class="<?php echo s(swim_field_classes('select')); ?>">
              <?php foreach ($dayDates as $bd => $_): ?><option value="<?php echo s($bd); ?>" <?php echo $bd === $day ? 'selected' : ''; ?>><?php echo s($dayNames[$bd]); ?></option><?php endforeach; ?>
            </select>
          </label>
          <label><span class="swim-hc-flabel">Hora de inicio *</span><input type="time" name="start_time" required step="300" value="16:00" class="<?php echo s(swim_field_classes('text')); ?>"></label>
        </div>
        <label><span class="swim-hc-flabel">Categoría (opcional)</span>
          <select name="category_code" class="<?php echo s(swim_field_classes('select')); ?>">
            <option value="">— La fija el primer alumno —</option>
            <?php foreach ($categories as $code => $c): if (!$c['enabled']) { continue; } ?><option value="<?php echo s($code); ?>"><?php echo s($c['label']); ?></option><?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="swim-hc-bigbtn" data-hc-bsubmit>Guardar Bloque</button>
      </form>
    </div>
  </div>
<?php endif; ?>

  <!-- Ficha del alumno -->
  <div class="swim-drawer hidden" data-swim-modal="hc-drawer" role="dialog" aria-modal="true" aria-label="Ficha del alumno">
    <div class="swim-drawer__panel swim-hc-drawer" data-hc-drawer></div>
  </div>

<style>
[data-swim-view="horario_curso"]{--hc-or:var(--sw-y-400)}
[data-swim-view="horario_curso"] .swim-hc-head{background:var(--sw-card);border:1px solid var(--s200);border-radius:16px;box-shadow:0 1px 2px color-mix(in srgb,var(--sw-n-900) 5%,transparent);margin-bottom:16px}
[data-swim-view="horario_curso"] .swim-hc-top{display:flex;align-items:center;gap:16px;padding:12px 18px;flex-wrap:wrap}
[data-swim-view="horario_curso"] .swim-brand{min-width:0}
[data-swim-view="horario_curso"] .swim-brand__logo{background:linear-gradient(135deg,var(--sw-a-500),var(--sw-a-300));border-radius:14px;box-shadow:0 4px 10px color-mix(in srgb,var(--sw-a-500) 25%,transparent)}
[data-swim-view="horario_curso"] .swim-brand__name{font-size:16px}
[data-swim-view="horario_curso"] .swim-hc-stats{display:flex;gap:22px;margin-left:8px}
[data-swim-view="horario_curso"] .swim-hc-stat{text-align:right;min-width:52px}
[data-swim-view="horario_curso"] .swim-hc-stat__v{font-size:20px;font-weight:900;color:var(--s900);line-height:1;font-variant-numeric:tabular-nums}
[data-swim-view="horario_curso"] .swim-hc-stat__l{font-size:9px;color:var(--s500);font-weight:500;margin-top:2px;max-width:64px;margin-left:auto;line-height:1.3}
[data-swim-view="horario_curso"] .swim-hc-search{flex:1 1 220px;min-width:190px;max-width:320px;margin:0 auto;position:relative}
[data-swim-view="horario_curso"] .swim-hc-search__ico{position:absolute;left:10px;top:50%;transform:translateY(-50%);color:var(--s400);pointer-events:none;z-index:1}
[data-swim-view="horario_curso"] .swim-hc-search__q{padding-left:30px!important;border-radius:12px}
[data-swim-view="horario_curso"] .swim-hc-search:focus-within{flex-basis:260px}
[data-swim-view="horario_curso"] .swim-hc-search__res{position:absolute;left:0;width:340px;max-width:calc(100vw - 40px);top:calc(100% + 6px);background:var(--sw-card);border:1px solid var(--s200);border-radius:14px;box-shadow:0 15px 30px color-mix(in srgb,var(--sw-n-900) 15%,transparent);z-index:70;padding:6px;max-height:340px;overflow:auto}
[data-swim-view="horario_curso"] .swim-hc-res{display:flex;width:100%;align-items:center;gap:8px;padding:8px 10px;border:0;background:transparent;border-radius:10px;cursor:pointer;text-align:left;font:inherit;color:var(--s700)}
[data-swim-view="horario_curso"] .swim-hc-res:hover,[data-swim-view="horario_curso"] .swim-hc-res.is-hi{background:var(--s100)}
[data-swim-view="horario_curso"] .swim-hc-res__n{font-size:13px;font-weight:700;color:var(--s800)}
[data-swim-view="horario_curso"] .swim-hc-res__w{font-size:10px;color:var(--s500);font-family:ui-monospace,Menlo,monospace}
[data-swim-view="horario_curso"] .swim-hc-catsel{width:auto;min-width:0;max-width:215px;flex:0 1 215px;border-radius:12px;font-size:12px}
[data-swim-view="horario_curso"] .swim-hc-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
[data-swim-view="horario_curso"] .swim-hc-catf{display:inline-flex;align-items:center;gap:4px}
[data-swim-view="horario_curso"] .swim-hc-catf__btn{max-width:230px}
[data-swim-view="horario_curso"] .swim-hc-catf__btn span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
[data-swim-view="horario_curso"] .swim-hc-catf__btn.is-on{border-color:var(--sw-a-500);color:var(--sw-a-700);background:var(--sw-a-50)}
[data-swim-view="horario_curso"] .swim-hc-catf__dot{width:8px;height:8px;border-radius:99px;background:var(--c);flex:none}
[data-swim-view="horario_curso"] .swim-hc-catf__list{left:0;right:auto;max-height:320px;overflow-y:auto}
[data-swim-view="horario_curso"] .swim-hc-catf__i i{width:8px;height:8px;border-radius:99px;background:var(--c);flex:none}
[data-swim-view="horario_curso"] .swim-hc-catf__all{width:8px;height:8px;border-radius:99px;border:1px solid var(--sw-n-400);flex:none}
[data-swim-view="horario_curso"] .swim-hc-catf__list .is-active{background:var(--s100);color:var(--sw-n-900)}
[data-swim-view="horario_curso"] .swim-hc-btn{height:34px;font-size:12px;border-radius:12px;padding:0 12px}
[data-swim-view="horario_curso"] .swim-hc-plus{font-size:14px;line-height:1}
[data-swim-view="horario_curso"] .swim-hc-dl{width:210px;padding:0;overflow:hidden;border-radius:16px}
[data-swim-view="horario_curso"] .swim-hc-dl__head{display:flex;align-items:center;justify-content:space-between;padding:8px 12px;background:var(--s50);border-bottom:1px solid var(--s100);font-size:10px;font-weight:900;color:var(--s500);text-transform:uppercase;letter-spacing:.08em}
[data-swim-view="horario_curso"] .swim-hc-dl__seg{display:inline-flex;background:var(--s200);border-radius:8px;padding:2px}
[data-swim-view="horario_curso"] .swim-hc-dl__seg button{border:0;background:transparent;font-size:10px;font-weight:800;color:var(--s600);padding:3px 8px;border-radius:6px;cursor:pointer;text-transform:none;letter-spacing:0}
[data-swim-view="horario_curso"] .swim-hc-dl__seg button.is-active{background:var(--sw-card);color:var(--s900);box-shadow:0 1px 2px rgba(0,0,0,.1)}
[data-swim-view="horario_curso"] .swim-hc-dl .swim-menu__item{padding:10px 16px;font-size:14px;border-radius:0}
[data-swim-view="horario_curso"] .swim-hc-tabsrow{display:flex;align-items:center;justify-content:space-between;gap:10px;border-top:1px solid var(--s100);padding:6px 18px;flex-wrap:wrap}
[data-swim-view="horario_curso"] .swim-hc-tabs{display:flex;gap:4px;overflow-x:auto;min-width:0;scrollbar-width:none}
[data-swim-view="horario_curso"] .swim-hc-tab{display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:12px;font-size:15px;font-weight:800;color:var(--s600);text-decoration:none;white-space:nowrap;flex:none}
[data-swim-view="horario_curso"] .swim-hc-tab:hover{background:var(--s100)}
[data-swim-view="horario_curso"] .swim-hc-tab.is-active{background:var(--s900);color:var(--sw-on)}
[data-swim-view="horario_curso"] .swim-hc-tab__n{font-size:10px;font-weight:900;padding:2px 6px;border-radius:999px;background:var(--s100);color:var(--s500)}
[data-swim-view="horario_curso"] .swim-hc-tab.is-active .swim-hc-tab__n{background:color-mix(in srgb,var(--sw-card) 20%,transparent);color:var(--sw-on)}
[data-swim-view="horario_curso"] .swim-hc-tab__x{font-size:9px;font-weight:900;padding:2px 4px;border-radius:999px;background:var(--sw-r-100);color:var(--sw-r-600)}
[data-swim-view="horario_curso"] .swim-hc-tabsrow__side{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
[data-swim-view="horario_curso"] .swim-hc-refdate{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;color:var(--s500)}
[data-swim-view="horario_curso"] .swim-hc-periods .swim-seg__b{padding:5px 12px}
[data-swim-view="horario_curso"] .swim-hc-board{padding:0 0 12px}
[data-swim-view="horario_curso"] .swim-hc-cols{display:flex;gap:12px;min-width:max-content;padding-bottom:12px;align-items:flex-start}
[data-swim-view="horario_curso"] .swim-hc-col{width:208px;flex:none;display:flex;flex-direction:column;gap:8px}
[data-swim-view="horario_curso"] .swim-hc-th{border-radius:20px;padding:12px;color:var(--sw-on);position:relative;overflow:hidden}
[data-swim-view="horario_curso"] .swim-hc-th__row{display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:8px}
[data-swim-view="horario_curso"] .swim-hc-th__who{display:flex;align-items:center;gap:8px;min-width:0}
[data-swim-view="horario_curso"] .swim-hc-th__ini{width:32px;height:32px;border-radius:12px;background:color-mix(in srgb,var(--sw-card) 25%,transparent);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:900;flex:none}
[data-swim-view="horario_curso"] .swim-hc-th__txt{min-width:0}
[data-swim-view="horario_curso"] .swim-hc-th__name{font-size:14px;font-weight:900;line-height:1.05;margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="horario_curso"] .swim-hc-th__role{font-size:9px;opacity:.75;margin:2px 0 0}
[data-swim-view="horario_curso"] .swim-hc-th__ok{width:24px;height:24px;border-radius:999px;border:0;background:color-mix(in srgb,var(--sw-card) 20%,transparent);color:var(--sw-on);font-size:10px;font-weight:900;cursor:pointer;flex:none;display:flex;align-items:center;justify-content:center}
[data-swim-view="horario_curso"] .swim-hc-th__ok:hover{background:color-mix(in srgb,var(--sw-card) 35%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-th__ok.is-off{background:var(--sw-r-400)}
[data-swim-view="horario_curso"] .swim-hc-th__time{display:flex;align-items:center;gap:4px;background:color-mix(in srgb,var(--sw-card) 15%,transparent);border-radius:12px;padding:6px}
[data-swim-view="horario_curso"] .swim-hc-time{background:transparent;border:0;color:var(--sw-on);font:600 10px ui-monospace,SFMono-Regular,Menlo,monospace;width:70px;min-width:0;flex:1 1 70px;padding:0;cursor:pointer;color-scheme:dark}
[data-swim-view="horario_curso"] .swim-hc-time:focus{outline:2px solid color-mix(in srgb,var(--sw-card) 60%,transparent);outline-offset:1px;border-radius:4px}
[data-swim-view="horario_curso"] .swim-hc-time::-webkit-calendar-picker-indicator{filter:invert(1);opacity:.8;width:10px;height:10px;margin-left:1px}
[data-swim-view="horario_curso"] .swim-hc-th__dash{font-size:9px;opacity:.6}
[data-swim-view="horario_curso"] .swim-hc-th__foot{display:flex;align-items:center;justify-content:space-between;gap:4px;margin-top:6px}
[data-swim-view="horario_curso"] .swim-hc-th__chips{display:flex;gap:4px;flex-wrap:wrap;min-width:0}
[data-swim-view="horario_curso"] .swim-hc-th__chip{font-size:8px;background:color-mix(in srgb,var(--sw-card) 20%,transparent);padding:2px 6px;border-radius:999px;font-weight:600}
[data-swim-view="horario_curso"] .swim-hc-th__count{font-size:10px;font-weight:700;opacity:.85;text-align:right;flex:none;max-width:52px}
[data-swim-view="horario_curso"] .swim-hc-th__btns{display:flex;gap:4px;flex:none}
[data-swim-view="horario_curso"] .swim-hc-th__wkb .swim-ico{width:12px;height:12px}
[data-swim-view="horario_curso"] .swim-hc-th__wkb.is-on{background:var(--sw-y-50);color:var(--sw-y-700)}
[data-swim-view="horario_curso"] .swim-hc-th__wk{margin-top:6px;display:flex}
[data-swim-view="horario_curso"] .swim-hc-th__abs{margin-top:6px;font-size:9px;background:color-mix(in srgb,var(--sw-r-400) 55%,transparent);border-radius:8px;padding:4px 8px;text-align:center;font-weight:800;letter-spacing:.02em}
[data-swim-view="horario_curso"] .swim-hc-slots{display:flex;flex-direction:column;gap:6px}
[data-swim-view="horario_curso"] .swim-hc-slot{position:relative;border-radius:16px;border:1px solid var(--s200);background:var(--sw-card);padding:10px;min-height:80px;transition:border-color .15s,background .15s,box-shadow .15s,opacity .2s,transform .15s}
[data-swim-view="horario_curso"] .swim-hc-slot:hover{border-color:var(--s300)}
[data-swim-view="horario_curso"] .swim-hc-slot.is-full{border-color:var(--sw-r-200);background:color-mix(in srgb,var(--sw-r-50) 60%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-slot.is-over{border-color:var(--sw-a-400);background:var(--sw-a-50);box-shadow:0 10px 20px color-mix(in srgb,var(--sw-a-500) 18%,transparent);transform:scale(1.01);outline:2px solid var(--sw-a-400)}
[data-swim-view="horario_curso"] .swim-hc-col.is-filtered{display:none}
[data-swim-view="horario_curso"] .swim-hc-slot.is-overtime{border-color:var(--sw-r-400);background:var(--sw-r-50);box-shadow:inset 3px 0 0 var(--sw-r-500)}
[data-swim-view="horario_curso"] .swim-hc-slot.is-overtime .swim-hc-slot__s,[data-swim-view="horario_curso"] .swim-hc-slot.is-overtime .swim-hc-slot__e{color:var(--sw-r-600)}
[data-swim-view="horario_curso"] .swim-hc-slot__ot{font-size:10px;color:var(--sw-r-600);margin-left:2px;font-family:Inter,system-ui,sans-serif}
[data-swim-view="horario_curso"] .swim-hc-gen{border:0;border-radius:12px;background:var(--s900);color:var(--sw-on);font-size:11px;font-weight:800;padding:7px 12px;cursor:pointer}
[data-swim-view="horario_curso"] .swim-hc-gen:hover{background:var(--s700)}
[data-swim-view="horario_curso"] .swim-hc-slot--none{flex-direction:column;gap:6px;padding:14px 10px}
[data-swim-view="horario_curso"] .swim-hc-chip.is-hl,[data-swim-view="horario_curso"] .swim-hc-pchip.is-hl{outline:0}
[data-swim-view="horario_curso"] .swim-hc-slot--none{min-height:0;display:flex;align-items:center;justify-content:center;border-style:dashed}
[data-swim-view="horario_curso"] .swim-hc-slot__head{display:flex;align-items:center;justify-content:space-between;gap:4px;margin-bottom:6px}
[data-swim-view="horario_curso"] .swim-hc-slot__time{display:flex;align-items:center;gap:2px;min-width:0;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-variant-numeric:tabular-nums;white-space:nowrap}
[data-swim-view="horario_curso"] .swim-hc-slot__s{font-size:10px;font-weight:900;color:var(--s600)}
[data-swim-view="horario_curso"] .swim-hc-slot__ar{font-size:9px;color:var(--s400);font-family:Inter,system-ui,sans-serif}
[data-swim-view="horario_curso"] .swim-hc-slot__e{font-size:10px;font-weight:700;color:var(--s500)}
[data-swim-view="horario_curso"] .swim-hc-slot__d{font-size:9px;background:var(--s100);color:var(--s500);border-radius:6px;padding:0 3px;margin-left:1px}
[data-swim-view="horario_curso"] .swim-hc-slot__n{font-size:9px;border-radius:6px;padding:0 4px;font-weight:800;font-family:Inter,system-ui,sans-serif}
[data-swim-view="horario_curso"] .swim-hc-slot__n--g{background:var(--sw-g-50);color:var(--sw-g-500)}
[data-swim-view="horario_curso"] .swim-hc-slot__n--a{background:var(--sw-y-50);color:var(--sw-y-500)}
[data-swim-view="horario_curso"] .swim-hc-slot__n--r{background:var(--sw-r-100);color:var(--sw-r-600)}
[data-swim-view="horario_curso"] .swim-hc-slot__btns{display:flex;gap:2px;flex:none}
[data-swim-view="horario_curso"] .swim-hc-mini{width:20px;height:20px;border-radius:8px;border:0;background:var(--s100);color:var(--s600);font-size:12px;font-weight:900;cursor:pointer;display:flex;align-items:center;justify-content:center;line-height:1;padding:0}
[data-swim-view="horario_curso"] .swim-hc-mini:hover{background:var(--s200)}
[data-swim-view="horario_curso"] .swim-hc-mini--dark{background:var(--s900);color:var(--sw-on)}
[data-swim-view="horario_curso"] .swim-hc-mini--dark:hover{background:var(--s700)}
[data-swim-view="horario_curso"] .swim-hc-slot__body{display:flex;flex-wrap:wrap;gap:4px}
[data-swim-view="horario_curso"] .swim-hc-empty{font-size:10px;color:var(--s300);font-style:italic}
[data-swim-view="horario_curso"] .swim-hc-chipwrap{position:relative;max-width:100%}
[data-swim-view="horario_curso"] .swim-hc-chip{display:flex;align-items:center;gap:5px;padding:4px 8px;border-radius:12px;border:1px solid var(--cd);background:var(--cb);color:var(--ct);font-size:12px;font-weight:700;cursor:grab;user-select:none;transition:transform .15s,box-shadow .15s;max-width:100%}
[data-swim-view="horario_curso"] .swim-hc-chip:hover{transform:scale(1.04);box-shadow:0 4px 10px color-mix(in srgb,var(--sw-n-900) 12%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-chip:active{cursor:grabbing}
[data-swim-view="horario_curso"] .swim-hc-chip:focus-visible,[data-swim-view="horario_curso"] .swim-hc-pchip:focus-visible{outline:2px solid var(--b500);outline-offset:1px}
[data-swim-view="horario_curso"] .swim-hc-chip__n{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:120px}
[data-swim-view="horario_curso"] .swim-hc-chip.is-hl,[data-swim-view="horario_curso"] .swim-hc-pchip.is-hl{box-shadow:0 0 0 2px var(--sw-card),0 0 0 4px var(--sw-y-300),0 10px 20px rgba(0,0,0,.15);transform:scale(1.06)}
[data-swim-view="horario_curso"] .swim-hc-chip__link{display:inline-flex;color:var(--ct);opacity:.8}
[data-swim-view="horario_curso"] .swim-hc-ico9{width:10px;height:10px}
[data-swim-view="horario_curso"] .swim-hc-ne{color:var(--sw-r-500);font-size:9px;font-weight:900;flex:none}
[data-swim-view="horario_curso"] .swim-hc-chip__x{position:absolute;top:-4px;right:-4px;width:15px;height:15px;border-radius:999px;background:var(--sw-r-500);color:var(--sw-on);border:0;font-size:10px;font-weight:900;line-height:1;cursor:pointer;display:none;align-items:center;justify-content:center;padding:0;z-index:2}
[data-swim-view="horario_curso"] .swim-hc-chipwrap:hover .swim-hc-chip__x,[data-swim-view="horario_curso"] .swim-hc-chip__x:focus{display:flex}
[data-swim-view="horario_curso"] .swim-hc-pending{border-radius:16px;border:2px dashed var(--sw-y-300);background:var(--sw-y-50);padding:12px}
[data-swim-view="horario_curso"] .swim-hc-pending__t{margin:0;font-size:13px;font-weight:900;color:var(--sw-r-800)}
[data-swim-view="horario_curso"] .swim-hc-pending__s{margin:2px 0 8px;font-size:10px;color:var(--sw-y-500)}
[data-swim-view="horario_curso"] .swim-hc-pending__list{display:flex;flex-direction:column;gap:5px}
[data-swim-view="horario_curso"] .swim-hc-pchip{position:relative;display:flex;align-items:center;gap:6px;padding:5px 8px;border-radius:12px;border:1px dashed var(--hc-or);background:var(--cb);color:var(--ct);font-size:11px;font-weight:700;cursor:grab;user-select:none}
[data-swim-view="horario_curso"] .swim-hc-pchip__t{font:700 9px ui-monospace,Menlo,monospace;color:var(--sw-y-600);background:var(--sw-y-100);border-radius:6px;padding:1px 4px}
[data-swim-view="horario_curso"] .swim-hc-pchip__n{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0;flex:1}
[data-swim-view="horario_curso"] .swim-hc-pchip__bang{position:absolute;top:-5px;right:-5px;width:14px;height:14px;border-radius:999px;background:var(--sw-y-400);color:var(--sw-on);font-size:8px;font-weight:900;display:flex;align-items:center;justify-content:center}
[data-swim-view="horario_curso"] .swim-hc-noteachers{padding:80px 48px;text-align:center}
[data-swim-view="horario_curso"] .swim-hc-empty__ico{font-size:44px;margin-bottom:8px}
[data-swim-view="horario_curso"] .swim-hc-empty__t{font-size:17px;font-weight:800;color:var(--s500);margin:0 0 4px}
[data-swim-view="horario_curso"] .swim-hc-emptybox{background:var(--sw-card);padding:48px 24px}
[data-swim-view="horario_curso"] .swim-hc-emptybox p{margin:6px 0}
[data-swim-view="horario_curso"] .swim-hc-link{color:var(--b600);font-weight:700;text-decoration:underline}
[data-swim-view="horario_curso"] .swim-hc-addcol{width:100%;border-radius:20px;border:2px dashed var(--s300);background:transparent;padding:16px;text-align:center;cursor:pointer;display:flex;flex-direction:column;align-items:center;gap:4px}
[data-swim-view="horario_curso"] .swim-hc-addcol:hover{border-color:var(--s400);background:var(--s50)}
[data-swim-view="horario_curso"] .swim-hc-addcol__i{font-size:22px}
[data-swim-view="horario_curso"] .swim-hc-addcol__t{font-size:12px;font-weight:700;color:var(--s500)}
[data-swim-view="horario_curso"] .swim-hc-legend{position:fixed;right:24px;bottom:24px;background:var(--sw-card);border-radius:16px;box-shadow:0 20px 25px -5px color-mix(in srgb,var(--sw-n-900) 12%,transparent),0 8px 10px -6px color-mix(in srgb,var(--sw-n-900) 10%,transparent);border:1px solid var(--s200);padding:12px;z-index:20;max-height:288px;overflow-y:auto;min-width:150px}
[data-swim-view="horario_curso"] .swim-hc-legend__t{font-size:9px;font-weight:900;color:var(--s400);text-transform:uppercase;letter-spacing:.14em;margin:0 0 8px}
[data-swim-view="horario_curso"] .swim-hc-legend__i{display:flex;align-items:center;gap:6px;width:100%;border:0;background:transparent;border-radius:8px;padding:2px 4px;cursor:pointer;font-size:10px;font-weight:700;color:var(--s600);text-align:left;margin-top:4px}
[data-swim-view="horario_curso"] .swim-hc-legend__i:hover{opacity:.8}
[data-swim-view="horario_curso"] .swim-hc-legend__i.is-active{background:var(--s100)}
[data-swim-view="horario_curso"] .swim-hc-legend__i i{width:8px;height:8px;border-radius:99px;background:var(--c);flex:none}
/* Modales del prototipo */
[data-swim-view="horario_curso"] .swim-hc-mbox{max-width:512px;border-radius:32px;overflow:hidden}
[data-swim-view="horario_curso"] .swim-hc-mbox--md{max-width:448px}
[data-swim-view="horario_curso"] .swim-hc-mhead{background:linear-gradient(135deg,var(--sw-n-900),var(--sw-n-700));padding:20px 24px;color:var(--sw-on)}
[data-swim-view="horario_curso"] .swim-hc-mhead--orange{background:linear-gradient(135deg,var(--sw-y-600),var(--sw-y-400))}
[data-swim-view="horario_curso"] .swim-hc-mhead__t{margin:0;font-size:18px;font-weight:900;color:var(--sw-on)}
[data-swim-view="horario_curso"] .swim-hc-mhead__s{margin:2px 0 0;font-size:12px;color:color-mix(in srgb,var(--sw-on) 60%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-mhead__x{border:0;background:transparent;color:color-mix(in srgb,var(--sw-on) 60%,transparent);font-size:20px;font-weight:700;cursor:pointer;padding:4px}
[data-swim-view="horario_curso"] .swim-hc-mhead__x:hover{color:var(--sw-on)}
[data-swim-view="horario_curso"] .swim-hc-steps{display:flex;align-items:center;gap:8px;margin-top:16px}
[data-swim-view="horario_curso"] .swim-hc-step{display:flex;align-items:center;gap:6px;font-size:12px;font-weight:700;color:color-mix(in srgb,var(--sw-on) 40%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-step b{width:20px;height:20px;border-radius:999px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:900;background:color-mix(in srgb,var(--sw-card) 20%,transparent);color:color-mix(in srgb,var(--sw-on) 50%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-step.is-on{color:var(--sw-on)}
[data-swim-view="horario_curso"] .swim-hc-step.is-on b{background:var(--sw-card);color:var(--s900)}
[data-swim-view="horario_curso"] .swim-hc-steps__line{flex:1;height:1px;background:color-mix(in srgb,var(--sw-card) 20%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-mbody{padding:24px;overflow:auto}
[data-swim-view="horario_curso"] .swim-hc-mtext{font-size:14px;color:var(--s600);margin:0 0 16px;line-height:1.45}
[data-swim-view="horario_curso"] .swim-hc-catgrid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
[data-swim-view="horario_curso"] .swim-hc-catbtn{display:flex;align-items:center;gap:8px;text-align:left;padding:12px;border-radius:16px;border:2px solid var(--cd);background:var(--cb);color:var(--ct);font-weight:700;font-size:14px;cursor:pointer;transition:transform .15s}
[data-swim-view="horario_curso"] .swim-hc-catbtn:hover{transform:scale(1.02)}
[data-swim-view="horario_curso"] .swim-hc-catbtn i{width:10px;height:10px;border-radius:99px;background:var(--c);flex:none}
[data-swim-view="horario_curso"] .swim-hc-pane2top{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:14px;flex-wrap:wrap}
[data-swim-view="horario_curso"] .swim-hc-back{display:inline-flex;align-items:center;gap:4px;border:0;background:transparent;font-size:12px;font-weight:700;color:var(--s500);cursor:pointer;padding:0}
[data-swim-view="horario_curso"] .swim-hc-back:hover{color:var(--s800)}
[data-swim-view="horario_curso"] .swim-hc-pill{display:inline-flex;padding:2px 8px;border-radius:999px;border:1px solid var(--cd);background:var(--cb);color:var(--ct);font-size:10px;font-weight:700}
[data-swim-view="horario_curso"] .swim-hc-from{display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:700;color:var(--s500)}
[data-swim-view="horario_curso"] .swim-hc-from input{width:140px}
[data-swim-view="horario_curso"] .swim-hc-mq{margin-bottom:12px;border-radius:12px}
[data-swim-view="horario_curso"] .swim-hc-list{max-height:256px;overflow-y:auto;border:1px solid var(--s100);border-radius:16px;padding:4px;display:flex;flex-direction:column;gap:2px}
[data-swim-view="horario_curso"] .swim-hc-li{display:flex;align-items:center;justify-content:space-between;gap:10px;width:100%;text-align:left;padding:10px 12px;border-radius:12px;border:0;background:transparent;cursor:pointer;font:inherit}
[data-swim-view="horario_curso"] .swim-hc-li:hover{background:var(--s50)}
[data-swim-view="horario_curso"] .swim-hc-li[aria-disabled="true"]{opacity:.55;cursor:not-allowed}
[data-swim-view="horario_curso"] .swim-hc-li__n{font-size:14px;font-weight:700;color:var(--s800);margin:0}
[data-swim-view="horario_curso"] .swim-hc-li__m{font-size:10px;color:var(--s400);margin:1px 0 0}
[data-swim-view="horario_curso"] .swim-hc-li__r{text-align:right;flex:none}
[data-swim-view="horario_curso"] .swim-hc-li__t{font:10px ui-monospace,Menlo,monospace;color:var(--s500);margin:0}
[data-swim-view="horario_curso"] .swim-hc-li__d{font-size:10px;color:var(--s400);margin:1px 0 0}
[data-swim-view="horario_curso"] .swim-hc-li__tags{display:flex;gap:4px;flex-wrap:wrap;margin-top:3px}
[data-swim-view="horario_curso"] .swim-hc-tag{font-size:9px;font-weight:800;border-radius:999px;padding:1px 6px;background:var(--s100);color:var(--s600)}
[data-swim-view="horario_curso"] .swim-hc-tag--ok{background:var(--sw-g-100);color:var(--sw-g-700)}
[data-swim-view="horario_curso"] .swim-hc-tag--warn{background:var(--sw-y-50);color:var(--sw-y-600)}
[data-swim-view="horario_curso"] .swim-hc-listfoot{font-size:10px;color:var(--s400);text-align:center;margin:8px 0 0}
[data-swim-view="horario_curso"] .swim-hc-bigbtn{width:100%;padding:12px;border-radius:16px;border:0;font-weight:900;font-size:14px;color:var(--sw-on);background:var(--s900);cursor:pointer}
[data-swim-view="horario_curso"] .swim-hc-bigbtn[disabled]{opacity:.4;cursor:not-allowed}
[data-swim-view="horario_curso"] .swim-hc-bigbtn--orange{background:var(--sw-y-500)}
[data-swim-view="horario_curso"] .swim-hc-tform{display:flex;flex-direction:column;gap:16px}
[data-swim-view="horario_curso"] .swim-hc-flabel{display:block;font-size:11px;font-weight:800;color:var(--s500);text-transform:uppercase;letter-spacing:.1em;margin-bottom:6px}
[data-swim-view="horario_curso"] .swim-hc-tcat{font-size:12px;padding:4px 10px;border-radius:12px;background:var(--cb);border-color:var(--cd)}
[data-swim-view="horario_curso"] .swim-hc-tcat i{display:none}
[data-swim-view="horario_curso"] .swim-hc-swatches{gap:8px}
[data-swim-view="horario_curso"] .swim-hc-swatches .swim-swatch{width:28px;height:28px;border:0;box-shadow:none;transition:transform .15s}
[data-swim-view="horario_curso"] .swim-hc-swatches input:checked+.swim-swatch{transform:scale(1.2);box-shadow:0 0 0 2px var(--sw-card),0 0 0 4px var(--s400)}
[data-swim-view="horario_curso"] .swim-hc-abrow{display:flex;align-items:center;justify-content:space-between;gap:8px;background:var(--sw-y-50);border:1px solid var(--sw-y-200);border-radius:12px;padding:8px 12px;margin-bottom:8px;font-size:12px}
[data-swim-view="horario_curso"] .swim-hc-abrow b{color:var(--sw-r-800)}
/* Horario del Día */
[data-swim-view="horario_curso"] .swim-hc-dvbox{max-width:min(96vw,1700px);height:92vh;border-radius:24px;overflow:hidden}
[data-swim-view="horario_curso"] .swim-hc-dvhead{background:linear-gradient(135deg,var(--sw-a-700),var(--sw-a-500));padding:16px 24px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex:none;flex-wrap:wrap}
[data-swim-view="horario_curso"] .swim-hc-dvhead__t{margin:0;color:var(--sw-on);font-size:20px;font-weight:900}
[data-swim-view="horario_curso"] .swim-hc-dvhead__s{margin:2px 0 0;color:var(--sw-a-100);font-size:14px;font-weight:500}
[data-swim-view="horario_curso"] .swim-hc-dvleg{display:inline-flex;align-items:center;gap:6px;font-size:10px;color:var(--sw-a-100);margin-right:6px}
[data-swim-view="horario_curso"] .swim-hc-dvleg i{width:12px;height:12px;border-radius:99px;background:var(--sw-g-300)}
[data-swim-view="horario_curso"] .swim-hc-dvleg i.is-abs{background:var(--sw-y-400)}
[data-swim-view="horario_curso"] .swim-hc-dvhead__x{width:36px;height:36px;border-radius:999px;border:0;background:color-mix(in srgb,var(--sw-card) 20%,transparent);color:var(--sw-on);font-size:17px;font-weight:700;cursor:pointer}
[data-swim-view="horario_curso"] .swim-hc-dvhead__x:hover{background:color-mix(in srgb,var(--sw-card) 30%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-dvmain{display:flex;flex:1;min-height:0;overflow:hidden;background:var(--s50)}
[data-swim-view="horario_curso"] .swim-hc-dvbody{overflow:auto;flex:1;padding:16px;min-width:0}
[data-swim-view="horario_curso"] .swim-hc-dvhead__l{display:flex;align-items:center;gap:16px;flex-wrap:wrap}
[data-swim-view="horario_curso"] .swim-hc-dvpend{display:flex;align-items:center;gap:8px;background:var(--sw-y-400);border:1px solid color-mix(in srgb,var(--sw-y-300) 40%,transparent);border-radius:16px;padding:8px 16px;color:var(--sw-on);cursor:pointer;text-align:left;font:inherit;transition:transform .15s,background .15s}
[data-swim-view="horario_curso"] .swim-hc-dvpend:hover{background:var(--sw-y-400)}
[data-swim-view="horario_curso"] .swim-hc-dvpend:active{transform:scale(.95)}
[data-swim-view="horario_curso"] .swim-hc-dvpend__i{font-size:18px}
[data-swim-view="horario_curso"] .swim-hc-dvpend b{display:block;font-size:14px;font-weight:900;line-height:1}
[data-swim-view="horario_curso"] .swim-hc-dvpend small{display:block;font-size:10px;color:var(--sw-y-200);margin-top:2px}
[data-swim-view="horario_curso"] .swim-hc-dvside{width:288px;flex:none;background:var(--sw-card);border-left:1px solid var(--s200);display:flex;flex-direction:column;overflow:hidden}
[data-swim-view="horario_curso"] .swim-hc-dvside.hidden{display:none}
[data-swim-view="horario_curso"] .swim-hc-dvside__h{padding:12px 16px;background:var(--sw-y-50);border-bottom:1px solid var(--sw-y-100);display:flex;align-items:center;justify-content:space-between;gap:8px}
[data-swim-view="horario_curso"] .swim-hc-dvside__h p{margin:0}
[data-swim-view="horario_curso"] .swim-hc-dvside__t{font-size:14px;font-weight:900;color:var(--sw-r-800)}
[data-swim-view="horario_curso"] .swim-hc-dvside__s{font-size:10px;color:var(--sw-y-500);margin-top:2px!important}
[data-swim-view="horario_curso"] .swim-hc-dvside__x{width:24px;height:24px;border-radius:999px;border:0;background:var(--sw-y-100);color:var(--sw-y-500);font-size:11px;font-weight:900;cursor:pointer}
[data-swim-view="horario_curso"] .swim-hc-dvside__x:hover{background:var(--sw-y-200)}
[data-swim-view="horario_curso"] .swim-hc-dvside__list{flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:8px}
[data-swim-view="horario_curso"] .swim-hc-dvside__g{display:flex;align-items:center;gap:8px;margin:0 0 6px;font-size:10px;font-weight:900;color:var(--s500);text-transform:uppercase;letter-spacing:.06em}
[data-swim-view="horario_curso"] .swim-hc-dvside__g i{width:6px;height:6px;border-radius:99px;background:var(--sw-y-400);flex:none}
[data-swim-view="horario_curso"] .swim-hc-dvside__items{display:flex;flex-direction:column;gap:4px;padding-left:12px}
[data-swim-view="horario_curso"] .swim-hc-dvside__foot{font-size:9px;color:var(--s400);text-align:center;padding-top:8px;font-style:italic;margin:0}
[data-swim-view="horario_curso"] .swim-hc-dvside__ok{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:24px;text-align:center}
[data-swim-view="horario_curso"] .swim-hc-dvside__ok p{margin:0}
[data-swim-view="horario_curso"] .swim-hc-dvp{display:flex;align-items:center;gap:8px;padding:6px 8px;border-radius:12px;border:1px solid var(--cd);background:var(--cb);cursor:grab;user-select:none;transition:transform .15s}
[data-swim-view="horario_curso"] .swim-hc-dvp:hover{transform:scale(1.02)}
[data-swim-view="horario_curso"] .swim-hc-dvp__n{font-size:11px;font-weight:700;color:var(--ct);margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="horario_curso"] .swim-hc-dvp__m{font:9px ui-monospace,Menlo,monospace;color:var(--s400);margin:0}
[data-swim-view="horario_curso"] .swim-hc-dvp__i{margin-left:auto;width:20px;height:20px;border-radius:999px;border:0;background:rgba(0,0,0,.08);font-size:10px;cursor:pointer;flex:none;opacity:0}
[data-swim-view="horario_curso"] .swim-hc-dvp:hover .swim-hc-dvp__i{opacity:1}
[data-swim-view="horario_curso"] .swim-hc-dvtog{width:28px;height:28px;border-radius:999px;border:0;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:900;color:var(--sw-on);cursor:pointer;flex:none;background:color-mix(in srgb,var(--sw-card) 20%,transparent);transition:background .15s}
[data-swim-view="horario_curso"] .swim-hc-dvtog:hover{background:color-mix(in srgb,var(--sw-card) 35%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-dvtog.is-off{background:var(--sw-r-500);box-shadow:0 4px 6px color-mix(in srgb,var(--sw-r-900) 30%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-dvtog.is-off:hover{background:var(--sw-r-400)}
[data-swim-view="horario_curso"] .swim-hc-dvth__pend{margin-top:8px;background:color-mix(in srgb,var(--sw-card) 20%,transparent);border:1px solid color-mix(in srgb,var(--sw-card) 30%,transparent);border-radius:12px;padding:6px 8px;display:flex;align-items:center;gap:6px;font-size:10px;font-weight:900;line-height:1.2}
[data-swim-view="horario_curso"] .swim-hc-dvth__pend span{font-weight:500;opacity:.8}
[data-swim-view="horario_curso"] .swim-hc-dvcol.is-abs .swim-hc-slots{border-radius:16px;box-shadow:0 0 0 2px var(--sw-card),0 0 0 4px var(--sw-y-300);padding:4px;background:color-mix(in srgb,var(--sw-y-50) 30%,transparent)}
[data-swim-view="horario_curso"] .swim-hc-dvslot.is-over{border-color:var(--sw-a-400);background:var(--sw-a-50);outline:2px solid var(--sw-a-400)}
[data-swim-view="horario_curso"] .swim-hc-dvchip[draggable="true"]{cursor:grab}
[data-swim-view="horario_curso"] .swim-hc-dvchip.is-extra{border-style:dashed;border-color:var(--sw-g-500)}
[data-swim-view="horario_curso"] .swim-hc-dvchip.is-gone{opacity:.45;text-decoration:line-through}
[data-swim-view="horario_curso"] .swim-hc-dvcols{display:flex;gap:12px;min-width:max-content;padding-bottom:16px;align-items:flex-start}
[data-swim-view="horario_curso"] .swim-hc-dvth{border-radius:20px;padding:12px;color:var(--sw-on)}
[data-swim-view="horario_curso"] .swim-hc-dvth__f{display:flex;align-items:center;justify-content:space-between;margin-top:6px}
[data-swim-view="horario_curso"] .swim-hc-dvth__h{font:9px ui-monospace,Menlo,monospace;opacity:.75}
[data-swim-view="horario_curso"] .swim-hc-dvslot .swim-hc-slot__body{flex-direction:column;flex-wrap:nowrap}
[data-swim-view="horario_curso"] .swim-hc-dvchip{font-size:10px;padding:4px 8px;border-radius:12px;border:1px solid var(--cd);background:var(--cb);color:var(--ct);font-weight:700;text-align:left;cursor:pointer;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
[data-swim-view="horario_curso"] .swim-hc-dvslot.is-abs{border-color:var(--sw-y-200);background:color-mix(in srgb,var(--sw-y-50) 70%,transparent);border-style:dashed}
[data-swim-view="horario_curso"] .swim-hc-dvslot.is-abs .swim-hc-dvchip{opacity:.5;filter:grayscale(1);border-style:dashed;border-color:var(--sw-y-400)}
/* Ficha */
[data-swim-view="horario_curso"] .swim-hc-drawer{max-width:448px;border-radius:24px 0 0 24px}
[data-swim-view="horario_curso"] .swim-hc-dr__head{position:sticky;top:0;background:var(--sw-card);z-index:1;padding:24px 24px 16px;border-bottom:1px solid var(--s100);display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
[data-swim-view="horario_curso"] .swim-hc-dr__name{font-size:24px;font-weight:900;color:var(--s900);margin:6px 0 0;line-height:1.15}
[data-swim-view="horario_curso"] .swim-hc-dr__meta{font-size:14px;color:var(--s500);margin:4px 0 0}
[data-swim-view="horario_curso"] .swim-hc-dr__x{width:36px;height:36px;border-radius:999px;border:0;background:var(--s100);color:var(--s600);font-weight:800;cursor:pointer;flex:none}
[data-swim-view="horario_curso"] .swim-hc-dr__x:hover{background:var(--s200)}
[data-swim-view="horario_curso"] .swim-hc-dr__body{padding:20px 24px;display:flex;flex-direction:column;gap:24px}
[data-swim-view="horario_curso"] .swim-hc-dr__h{font-size:12px;font-weight:800;color:var(--s400);text-transform:uppercase;letter-spacing:.08em;margin:0 0 8px}
[data-swim-view="horario_curso"] .swim-hc-dr__need{background:var(--sw-r-50);border:1px solid var(--sw-r-200);border-radius:16px;padding:16px}
[data-swim-view="horario_curso"] .swim-hc-dr__need p{margin:0}
[data-swim-view="horario_curso"] .swim-hc-dr__need .t{font-size:12px;font-weight:900;color:var(--sw-r-600);text-transform:uppercase;letter-spacing:.06em;margin-bottom:4px}
[data-swim-view="horario_curso"] .swim-hc-dr__need .d{font-size:14px;font-weight:700;color:var(--sw-r-800)}
[data-swim-view="horario_curso"] .swim-hc-dr__days{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
[data-swim-view="horario_curso"] .swim-hc-dr__day{font-size:12px;padding:4px 8px;border-radius:8px;background:var(--s100);color:var(--s700);font-weight:700}
[data-swim-view="horario_curso"] .swim-hc-dr__hours{font:700 14px ui-monospace,Menlo,monospace;color:var(--s800)}
[data-swim-view="horario_curso"] .swim-hc-dr__contact{background:var(--s50);border-radius:16px;padding:12px;display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:8px}
[data-swim-view="horario_curso"] .swim-hc-dr__contact p{margin:0}
[data-swim-view="horario_curso"] .swim-hc-dr__contact .r{font-size:10px;color:var(--s500);font-weight:700;text-transform:uppercase}
[data-swim-view="horario_curso"] .swim-hc-dr__contact .n{font-size:14px;font-weight:800;color:var(--s800)}
[data-swim-view="horario_curso"] .swim-hc-dr__contact .p{font:12px ui-monospace,Menlo,monospace;color:var(--s500)}
[data-swim-view="horario_curso"] .swim-hc-dr__contact .e{font-size:12px;color:var(--s400);overflow:hidden;text-overflow:ellipsis}
[data-swim-view="horario_curso"] .swim-hc-dr__acts{display:flex;flex-direction:column;gap:6px}
[data-swim-view="horario_curso"] .swim-hc-dr__acts a{width:32px;height:32px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:15px;text-decoration:none}
[data-swim-view="horario_curso"] .swim-hc-dr__acts .wa{background:var(--sw-g-50)}.swim-root .swim-hc-dr__acts .tel{background:var(--sw-a-100)}.swim-root .swim-hc-dr__acts .mail{background:var(--sw-y-50)}
[data-swim-view="horario_curso"] .swim-hc-dr__asg{display:flex;align-items:center;gap:10px;background:var(--s50);border-radius:12px;padding:8px 12px;margin-bottom:6px;font-size:12px}
[data-swim-view="horario_curso"] .swim-hc-dr__asg i{width:10px;height:10px;border-radius:99px;flex:none}
[data-swim-view="horario_curso"] .swim-hc-dr__asg .tn{font-weight:800;color:var(--s700)}
[data-swim-view="horario_curso"] .swim-hc-dr__asg .dn{color:var(--s500)}
[data-swim-view="horario_curso"] .swim-hc-dr__asg .tm{margin-left:auto;font-family:ui-monospace,Menlo,monospace;color:var(--s700)}
[data-swim-view="horario_curso"] .swim-hc-dr__go{border:0;background:transparent;color:var(--b600);font-size:11px;font-weight:800;cursor:pointer;padding:0 0 0 4px}
[data-swim-view="horario_curso"] .swim-hc-dr__link{display:flex;align-items:center;gap:12px;width:100%;background:var(--sw-y-50);border:1px solid var(--sw-y-50);border-radius:12px;padding:8px 12px;margin-bottom:6px;cursor:pointer;text-align:left;font:inherit}
[data-swim-view="horario_curso"] .swim-hc-dr__link:hover{background:var(--sw-y-50)}
[data-swim-view="horario_curso"] .swim-hc-dr__link .ln{font-size:12px;font-weight:800;color:var(--s800);margin:0}
[data-swim-view="horario_curso"] .swim-hc-dr__link .lw{font-size:10px;color:var(--s500);margin:2px 0 0}
[data-swim-view="horario_curso"] .swim-hc-dr__link .go{margin-left:auto;font-size:10px;color:var(--sw-y-500);font-weight:700;flex:none}
[data-swim-view="horario_curso"] .swim-hc-dr__lock{font-size:12px;color:var(--s500);background:var(--s50);border:1px dashed var(--s200);border-radius:12px;padding:10px 12px;margin:0}
@media (max-width:1100px){[data-swim-view="horario_curso"] .swim-hc-stats{gap:14px;margin-left:0}}
@media (max-width:720px){
  [data-swim-view="horario_curso"] .swim-hc-top{padding:12px;gap:10px}
  [data-swim-view="horario_curso"] .swim-hc-stats{order:3;width:100%;justify-content:space-between;gap:6px}
  [data-swim-view="horario_curso"] .swim-hc-stat{text-align:center;min-width:0}
  [data-swim-view="horario_curso"] .swim-hc-stat__l{margin:2px auto 0}
  [data-swim-view="horario_curso"] .swim-hc-search{order:4;max-width:none;flex-basis:100%;min-width:0}
  [data-swim-view="horario_curso"] .swim-hc-catsel{order:5;flex:1 1 100%;max-width:none}
  [data-swim-view="horario_curso"] .swim-hc-tabsrow__side{width:100%;min-width:0}
  [data-swim-view="horario_curso"] .swim-hc-periods{max-width:100%;min-width:0;overflow-x:auto;scrollbar-width:none}
  [data-swim-view="horario_curso"] .swim-hc-periods .swim-seg__b{white-space:nowrap}
  [data-swim-view="horario_curso"] .swim-hc-actions{order:6;width:100%}
  [data-swim-view="horario_curso"] .swim-hc-actions>*{flex:1 1 auto}
  [data-swim-view="horario_curso"] .swim-hc-actions .swim-menu>.swim-btn{width:100%}
  [data-swim-view="horario_curso"] .swim-hc-actions .swim-menu__list{left:0;right:auto}
  [data-swim-view="horario_curso"] .swim-hc-tabsrow{padding:6px 10px}
  [data-swim-view="horario_curso"] .swim-hc-tabs{width:100%}
  [data-swim-view="horario_curso"] .swim-hc-tab{font-size:13px;padding:6px 10px}
  [data-swim-view="horario_curso"] .swim-hc-legend{display:none}
  [data-swim-view="horario_curso"] .swim-hc-catgrid{grid-template-columns:1fr}
  [data-swim-view="horario_curso"] .swim-hc-mbox{border-radius:24px}
  [data-swim-view="horario_curso"] .swim-hc-dvbox{height:94vh;max-width:100%}
  [data-swim-view="horario_curso"] .swim-hc-dvmain{flex-direction:column}
  [data-swim-view="horario_curso"] .swim-hc-dvside{width:100%;max-height:45%;border-left:0;border-top:1px solid var(--s200)}
}
@media print{[data-swim-view="horario_curso"] .swim-hc-legend,[data-swim-view="horario_curso"] .swim-hc-slot__btns,[data-swim-view="horario_curso"] .swim-hc-top .swim-hc-actions,[data-swim-view="horario_curso"] .swim-hc-search{display:none!important}}
</style>
<script data-fragment-script="swim-horario_curso">
(function () {
  var root = document.querySelector('[data-swim-view="horario_curso"]'); if (!root || !window.SwimUI) return;
  var DATA = <?php echo swim_js($payload); ?>;
  var UI = window.SwimUI, esc = UI.esc, VIEW = 'natacion_horario_curso';
  var P = DATA.period; if (!P) return;
  var CATS = DATA.cats, T = DATA.teachers, S = DATA.students, DAY = DATA.day;
  var scope = 'week', catFilter = '';
  var DV = DATA.dv || { cols: [] }, dvSide = false, dvDrag = null;

  function $(sel, ctx) { return (ctx || root).querySelector(sel); }
  function $$(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }
  function catVars(code) { var c = CATS[code] || { dot: '#94a3b8', text: '#334155', bg: '#f8fafc', bd: '#cbd5e1' }; return '--c:' + c.dot + ';--ct:' + c.text + ';--cb:' + c.bg + ';--cd:' + c.bd; }
  function catLabel(code) { return CATS[code] ? CATS[code].label : (code || 'Sin categoría'); }
  function fmt(d) { if (!d) return ''; var p = d.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
  function fmtShort(d) { if (!d) return ''; var p = d.split('-'); return p[2] + '/' + p[1]; }
  function shortName(s) { return s.fn + ' ' + (s.ln || '').split(' ')[0]; }
  function norm(v) { return String(v || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function daysLabel(letters, long) { return (letters || '').split('').filter(Boolean).map(function (d) { return (long ? DATA.days : DATA.short)[d] || d; }).join(', '); }
  function toastAll(list) { (list || []).forEach(function (m, i) { setTimeout(function () { UI.toast('ℹ️ ' + m); }, 250 * (i + 1)); }); }
  function after(r, extra) { if (r && r.ok) { toastAll(r.notices); } UI.handle(r); if (extra && r && r.ok) extra(r); return r; }
  // Errores de especialidad con el texto del prototipo: «⛔ Rafa no trabaja la categoría "Bebés".»
  function errText(msg) {
    msg = String(msg || 'No se pudo completar la acción.');
    var m = /^(.+?) no da clases de (.+?)\.?$/.exec(msg);
    if (m) msg = m[1] + ' no trabaja la categoría "' + m[2] + '".';
    return msg.indexOf('⛔') === 0 ? msg : '⛔ ' + msg;
  }

  // ── Índices: dónde está cada alumno esta semana ──
  var placements = {}; var slotIndex = {};
  Object.keys(DATA.week).forEach(function (d) {
    DATA.week[d].forEach(function (col) {
      col.slots.forEach(function (sl) {
        slotIndex[sl.id] = { slot: sl, t: col.t, day: d, absent: col.absent };
        sl.st.forEach(function (sid) { (placements[sid] = placements[sid] || []).push({ day: d, t: col.t, s: sl.s, e: sl.e, slot: sl.id }); });
      });
    });
  });
  var order = 'LMXJVS';
  Object.keys(placements).forEach(function (k) { placements[k].sort(function (a, b) { return (order.indexOf(a.day) - order.indexOf(b.day)) || (a.s < b.s ? -1 : 1); }); });

  // ── Filtro por categoría ──
  // Como en el prototipo: solo quedan las columnas de los profesores que trabajan esa categoría.
  function applyFilter() {
    $$('[data-hc-col]').forEach(function (el) {
      var specs = (el.getAttribute('data-hc-specs') || '').split(',').filter(Boolean);
      el.classList.toggle('is-filtered', !!catFilter && specs.length > 0 && specs.indexOf(catFilter) < 0);
    });
    $$('[data-hc-legend]').forEach(function (el) { el.classList.toggle('is-active', el.getAttribute('data-hc-legend') === catFilter); });
    var btn = $('[data-hc-catbtn]'), lab = $('[data-hc-catlabel]'), dot = $('[data-hc-catdot]'), clr = $('[data-hc-catclear]');
    if (btn) btn.classList.toggle('is-on', !!catFilter);
    if (lab) lab.textContent = catFilter ? catLabel(catFilter) : 'Categoría';
    if (dot) { dot.classList.toggle('hidden', !catFilter); if (catFilter) dot.setAttribute('style', catVars(catFilter)); }
    if (clr) clr.classList.toggle('hidden', !catFilter);
    try { sessionStorage.setItem('swim-hc-cat', catFilter); } catch (e) {}
  }
  try { catFilter = sessionStorage.getItem('swim-hc-cat') || ''; if (catFilter && !CATS[catFilter]) catFilter = ''; } catch (e) { catFilter = ''; }
  applyFilter();

  // ── Localizar alumno ──
  var hlTimer = null;
  function highlight(sid) {
    var el = $$('[data-hc-student="' + sid + '"]').filter(function (x) { return !x.closest('.is-filtered'); })[0];
    if (!el) return false;
    $$('.is-hl').forEach(function (x) { x.classList.remove('is-hl'); });
    el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
    el.classList.add('is-hl'); clearTimeout(hlTimer); hlTimer = setTimeout(function () { el.classList.remove('is-hl'); }, 2500);
    return true;
  }
  function locate(sid) {
    sid = +sid; var list = placements[sid] || [];
    var here = list.filter(function (p) { return p.day === DAY; });
    if (here.length && highlight(sid)) return;
    if (list.length) { UI.go(DATA.dayUrls[list[0].day] + '&focus=' + sid); return; }
    openDrawer(sid); UI.toast('Sin asignar en el horario de esta semana.');
  }
  if (DATA.focus) { setTimeout(function () { highlight(DATA.focus); }, 120); }

  var resBox = $('[data-hc-results]'), q = $('[data-hc-search]'), hits = [], hi = 0, lastJump = 0;
  function renderResults() {
    var term = norm(q.value.trim());
    if (term.length < 2) { resBox.classList.add('hidden'); lastJump = 0; return; }
    hits = Object.keys(S).map(function (k) { return S[k]; }).filter(function (s) { return norm(s.n).indexOf(term) >= 0 || norm(s.code).indexOf(term) >= 0; }).slice(0, 8);
    hi = 0;
    resBox.innerHTML = hits.length ? hits.map(function (s, i) {
      var pl = (placements[s.id] || []).map(function (p) { return DATA.short[p.day] + ' ' + p.s; }).join(' · ') || 'Sin asignar';
      return '<button type="button" class="swim-hc-res' + (i === 0 ? ' is-hi' : '') + '" data-hc-hit="' + s.id + '" role="option"><span class="swim-hc-pill" style="' + catVars(s.cat) + '">' + esc(catLabel(s.cat)) + '</span><span class="swim-grow"><span class="swim-hc-res__n">' + esc(s.n) + '</span><br><span class="swim-hc-res__w">' + esc(pl) + '</span></span></button>';
    }).join('') : '<p class="swim-muted swim-small" style="margin:8px">Sin resultados</p>';
    resBox.classList.remove('hidden');
    if (window.__swimHcAutoQ && hits.length) { window.__swimHcAutoQ = false; locate(hits[0].id); }
    // Mientras se escribe: salta al primer resultado que está en este día y lo resalta (sin cerrar la lista).
    var jump = 0;
    for (var i = 0; i < hits.length; i++) { if ((placements[hits[i].id] || []).some(function (p) { return p.day === DAY; })) { jump = hits[i].id; break; } }
    if (jump && jump !== lastJump) { lastJump = jump; highlight(jump); }
  }
  if (q) {
    q.addEventListener('input', UI.debounce(renderResults, 120));
    if (DATA.q) { q.value = DATA.q; window.__swimHcAutoQ = true; renderResults(); }
    q.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (!hits.length) return; hi = (hi + (e.key === 'ArrowDown' ? 1 : hits.length - 1)) % hits.length; $$('[data-hc-hit]', resBox).forEach(function (b, i) { b.classList.toggle('is-hi', i === hi); }); }
      else if (e.key === 'Enter') { e.preventDefault(); if (hits[hi]) { resBox.classList.add('hidden'); locate(hits[hi].id); } }
      else if (e.key === 'Escape') { resBox.classList.add('hidden'); }
    });
    q.addEventListener('blur', function () { setTimeout(function () { resBox.classList.add('hidden'); }, 180); });
  }

  // ── Ficha del alumno ──
  function openDrawer(sid) {
    var s = S[sid]; if (!s) return;
    var c = CATS[s.cat] || {};
    var h = '<div class="swim-hc-dr__head"><div><span class="swim-hc-pill" style="' + catVars(s.cat) + ';font-size:12px;padding:4px 12px">' + esc(catLabel(s.cat)) + '</span>'
      + '<h2 class="swim-hc-dr__name">' + esc(s.n) + '</h2><p class="swim-hc-dr__meta">' + esc(s.age) + ' · ' + esc(s.exp) + ' · ID: ' + esc(s.code) + '</p></div>'
      + '<button type="button" class="swim-hc-dr__x" data-swim-close aria-label="Cerrar ficha">✕</button></div><div class="swim-hc-dr__body">';
    if (s.ne) {
      h += '<div class="swim-hc-dr__need"><p class="t">⚠️ Necesidad Especial</p><p class="d">' + (s.need ? esc(s.need) : '⚠ NE · detalle visible solo con permiso de datos sensibles') + '</p></div>';
    }
    h += '<div><p class="swim-hc-dr__h">Horquilla solicitada</p><div class="swim-hc-dr__days">'
      + (s.days ? s.days.split('').map(function (d) { return '<span class="swim-hc-dr__day">' + esc(DATA.days[d] || d) + '</span>'; }).join('') : '<span class="swim-muted swim-small">Sin días solicitados</span>')
      + (s.ts ? '<span class="swim-hc-dr__hours">' + esc(s.ts) + (s.te ? ' – ' + esc(s.te) : '') + '</span>' : '') + '</div></div>';
    h += '<div><p class="swim-hc-dr__h">Contactos</p>';
    if (!DATA.canSensitive) { h += '<p class="swim-hc-dr__lock">🔒 Contactos visibles solo con el permiso de datos sensibles.</p>'; }
    else if (!s.contacts.length) { h += '<p class="swim-muted swim-small" style="margin:0">Sin contactos registrados.</p>'; }
    else {
      s.contacts.forEach(function (ct) {
        var digits = String(ct.p || '').replace(/\D/g, ''); if (digits.length === 9) digits = '34' + digits;
        h += '<div class="swim-hc-dr__contact"><div style="min-width:0"><p class="r">' + esc(ct.r) + '</p><p class="n">' + esc(ct.n) + '</p>' + (ct.p ? '<p class="p">' + esc(ct.p) + '</p>' : '') + (ct.e ? '<p class="e">' + esc(ct.e) + '</p>' : '') + '</div><div class="swim-hc-dr__acts">'
          + (digits ? '<a class="wa" href="https://wa.me/' + esc(digits) + '" target="_blank" rel="noopener noreferrer" title="WhatsApp" aria-label="WhatsApp">💬</a><a class="tel" href="tel:' + esc(ct.p) + '" title="Llamar" aria-label="Llamar">📞</a>' : '')
          + (ct.e ? '<a class="mail" href="mailto:' + esc(ct.e) + '" title="Email" aria-label="Email">✉️</a>' : '') + '</div></div>';
      });
    }
    h += '</div><div><p class="swim-hc-dr__h">Asignaciones activas</p>';
    var pl = placements[sid] || [];
    if (!pl.length) { h += '<p class="swim-muted swim-xs" style="font-style:italic;margin:0">Sin asignar en ningún día</p>'; }
    pl.forEach(function (p) { var t = T[p.t] || {}; h += '<div class="swim-hc-dr__asg"><i style="background:' + esc(t.color || '#64748b') + '"></i><span class="tn">' + esc(t.name || '') + '</span><span class="dn">' + esc(DATA.days[p.day]) + '</span><span class="tm">' + esc(p.s) + '</span><button type="button" class="swim-hc-dr__go" data-hc-goto="' + sid + '" data-hc-goday="' + p.day + '">Ver →</button></div>'; });
    h += '</div>';
    if (s.links.length) {
      h += '<div><p class="swim-hc-dr__h">Vinculados (hermanos/amigos)</p>';
      s.links.forEach(function (l) {
        var o = S[l.id]; if (!o) return;
        var w = (placements[l.id] || []).map(function (p) { return DATA.short[p.day] + ' ' + p.s + ' · ' + ((T[p.t] || {}).name || ''); }).join(' | ') || 'Sin asignar';
        h += '<button type="button" class="swim-hc-dr__link" data-hc-linked="' + l.id + '"><span style="font-size:16px">👫</span><span style="min-width:0"><p class="ln">' + esc(o.n) + ' <span class="swim-hc-pill" style="' + catVars(o.cat) + '">' + esc(catLabel(o.cat)) + '</span></p><p class="lw">' + esc(l.r) + ' · ' + esc(w) + '</p></span><span class="go">Ver →</span></button>';
      });
      h += '</div>';
    }
    h += '</div>';
    $('[data-hc-drawer]').innerHTML = h;
    UI.openModal('hc-drawer');
  }

  // ── Añadir alumno (asistente) ──
  var add = { slot: null, t: null, cat: null };
  function openAdd(slotId) {
    var info = slotIndex[slotId]; if (!info) return;
    var t = T[info.t]; add = { slot: slotId, t: info.t, cat: null };
    var sl = info.slot;
    var allowed = (t.specs && t.specs.length ? t.specs : Object.keys(CATS)).filter(function (c) { return CATS[c] && CATS[c].on; });
    if (sl.c && sl.st.length) { allowed = [sl.c]; }
    $('[data-hc-add-sub]').textContent = t.name + ' · ' + DATA.days[info.day] + ' · ' + sl.s + ' → ' + sl.e;
    $('[data-hc-add-intro]').textContent = sl.c && sl.st.length ? 'Esta franja ya es de ' + catLabel(sl.c) + ': solo se pueden añadir alumnos de esa categoría.' : 'Selecciona la categoría del alumno a inscribir. Solo se muestran las categorías habilitadas para ' + t.name + '.';
    $('[data-hc-catgrid]').innerHTML = allowed.length ? allowed.map(function (c) { return '<button type="button" class="swim-hc-catbtn" data-hc-pickcat="' + esc(c) + '" style="' + catVars(c) + '"><i></i>' + esc(catLabel(c)) + '</button>'; }).join('') : '<p class="swim-muted swim-small">El profesor no tiene categorías habilitadas en este periodo.</p>';
    $('[data-hc-validfrom]').value = P.from; $('[data-hc-validfrom]').min = P.starts; $('[data-hc-validfrom]').max = P.ends;
    step(1);
    UI.openModal('hc-add');
    if (allowed.length === 1) { pickCat(allowed[0]); }
  }
  function step(n) {
    $$('[data-hc-pane]').forEach(function (p) { p.classList.toggle('hidden', p.getAttribute('data-hc-pane') !== String(n)); });
    $$('[data-hc-step]').forEach(function (p) { p.classList.toggle('is-on', +p.getAttribute('data-hc-step') <= n); });
  }
  function pickCat(c) {
    add.cat = c; var pill = $('[data-hc-catpill]'); pill.textContent = catLabel(c); pill.setAttribute('style', catVars(c));
    $('[data-hc-q]').value = ''; step(2); renderList(); setTimeout(function () { $('[data-hc-q]').focus(); }, 40);
  }
  function renderList() {
    var info = slotIndex[add.slot], sl = info.slot, term = norm($('[data-hc-q]').value.trim());
    var slotMin = +sl.s.slice(0, 2) * 60 + +sl.s.slice(3, 5);
    var rows = Object.keys(S).map(function (k) { return S[k]; }).filter(function (s) {
      return s.inp && s.cat === add.cat && sl.st.indexOf(s.id) < 0 && (!term || norm(s.n).indexOf(term) >= 0 || norm(s.code).indexOf(term) >= 0);
    }).map(function (s) {
      var wants = s.days.indexOf(info.day) >= 0, inTime = false;
      if (wants && s.ts) { var a = +s.ts.slice(0, 2) * 60 + +s.ts.slice(3, 5), b = s.te ? +s.te.slice(0, 2) * 60 + +s.te.slice(3, 5) : a + 60; inTime = slotMin >= a - 10 && slotMin < b; }
      var pl = placements[s.id] || [], same = pl.filter(function (p) { return p.day === info.day; })[0];
      return { s: s, rank: same ? 4 : (inTime ? 0 : (wants ? 1 : (pl.length ? 3 : 2))), wants: wants, same: same, pl: pl };
    }).sort(function (a, b) { return (a.rank - b.rank) || a.s.n.localeCompare(b.s.n, 'es'); });
    var total = rows.length; rows = rows.slice(0, 80);
    $('[data-hc-list]').innerHTML = rows.length ? rows.map(function (r) {
      var s = r.s, tags = '';
      if (r.wants) tags += '<span class="swim-hc-tag swim-hc-tag--ok">Solicitó este día</span>';
      if (r.same) tags += '<span class="swim-hc-tag swim-hc-tag--warn">Ya en ' + esc(DATA.short[r.same.day]) + ' ' + esc(r.same.s) + ' · ' + esc((T[r.same.t] || {}).name || '') + '</span>';
      else if (r.pl.length) tags += '<span class="swim-hc-tag">Ya tiene clase: ' + esc(r.pl.map(function (p) { return DATA.short[p.day] + ' ' + p.s; }).join(', ')) + '</span>';
      if (s.links.length) tags += '<span class="swim-hc-tag">👫 vinculado</span>';
      return '<button type="button" class="swim-hc-li" data-hc-pick="' + s.id + '"' + (r.same ? ' aria-disabled="true" title="Ya tiene clase este día: arrástralo para moverlo"' : '') + '><span style="min-width:0"><p class="swim-hc-li__n">' + esc(s.n) + (s.ne ? ' <span style="color:var(--sw-r-500);font-size:12px">⚠️</span>' : '') + '</p><p class="swim-hc-li__m">' + esc(s.age) + ' · ' + esc(s.exp) + ' · ' + esc(s.code) + '</p>' + (tags ? '<span class="swim-hc-li__tags">' + tags + '</span>' : '') + '</span>'
        + '<span class="swim-hc-li__r"><p class="swim-hc-li__t">' + esc(s.ts ? s.ts + '–' + (s.te || '') : '—') + '</p><p class="swim-hc-li__d">' + esc(daysLabel(s.days)) + '</p></span></button>';
    }).join('') : '<p class="swim-muted swim-xs" style="text-align:center;padding:16px;font-style:italic">No hay alumnos disponibles</p>';
    $('[data-hc-listfoot]').textContent = total + ' alumnos · Mostrando máx. 80';
  }
  function doAdd(sid) {
    var s = S[sid]; var vf = $('[data-hc-validfrom]').value || P.from;
    UI.post(VIEW, 'course_add_student', { period_id: P.id, slot_id: add.slot, student_id: sid, valid_from: vf }).then(function (r) {
      if (r && r.ok) { UI.closeModal('hc-add'); r.message = '✅ ' + r.message; }
      else if (r) { r.error = errText(r.error || 'No se pudo inscribir.'); }
      after(r);
    });
  }

  // ── Quitar alumno ──
  var rm = null;
  function openRemove(sid, slotId) {
    var s = S[sid], info = slotIndex[slotId]; if (!s || !info) return;
    rm = { sid: sid, slot: slotId };
    $('[data-hc-rm-text]').textContent = 'Dar de baja a ' + s.n + ' de la franja ' + info.slot.s + ' de ' + ((T[info.t] || {}).name || '') + ' (' + DATA.days[info.day] + ').';
    var d = $('[data-hc-rm-date]'); d.value = P.from; d.min = P.starts; d.max = P.ends;
    UI.openModal('hc-remove');
  }

  // ── Ausencia temporal ──
  var abT = null;
  function openAbsence(uid) {
    var t = T[uid]; if (!t) return; abT = uid;
    $('[data-hc-ab-sub]').textContent = t.name + ' · ' + DATA.days[DAY] + ' ' + fmt(DATA.dayDate);
    var list = t.abs || [];
    $('[data-hc-ab-list]').innerHTML = list.length ? '<p class="swim-hc-flabel">Ausencias registradas</p>' + list.map(function (a) {
      return '<div class="swim-hc-abrow"><span><b>' + esc(fmt(a.from)) + (a.to !== a.from ? ' – ' + esc(fmt(a.to)) : '') + '</b>' + (a.reason ? ' · ' + esc(a.reason) : '') + '</span><button type="button" class="swim-btn swim-btn--xs swim-btn--ghost" data-hc-abdel="' + a.id + '">Quitar</button></div>';
    }).join('') : '';
    var f = $('[data-hc-ab-form]'); f.reset(); f.date_from.value = DATA.dayDate; f.date_to.value = DATA.dayDate;
    UI.openModal('hc-absence');
  }

  // ── Horario del Día (interactivo, como el prototipo) ──
  // ✓/✕ marca al profesor ausente o disponible SOLO esa fecha; los alumnos de los ausentes pasan a
  // «Pendientes de reubicar» y se arrastran a una franja de otro profesor = cambio puntual de ese día.
  function dvPending() {
    var out = [];
    (DV.cols || []).forEach(function (col) {
      if (!col.absent) return;
      col.slots.forEach(function (sl) { sl.reg.forEach(function (r) { if (r[1] === 'cambio' || r[1] === 'avisada') return; out.push({ sid: r[0], t: col.t, s: sl.s, slot: sl.id }); }); });
    });
    return out;
  }
  function dvRemember() { try { sessionStorage.setItem('swim-hc-dv', JSON.stringify({ p: P.id, date: DV.date, side: dvSide })); } catch (e) {} }
  function dvSideHtml(pend) {
    var h = '<div class="swim-hc-dvside__h"><div><p class="swim-hc-dvside__t">⏳ Pendientes de reubicar</p><p class="swim-hc-dvside__s">' + pend.length + ' alumnos afectados</p></div><button type="button" class="swim-hc-dvside__x" data-dv-sideclose aria-label="Cerrar lista">✕</button></div>';
    if (!pend.length) return h + '<div class="swim-hc-dvside__ok"><p style="font-size:30px;margin-bottom:8px">✅</p><p class="swim-bold" style="font-size:14px;color:var(--s600)">Todos reubicados</p><p style="font-size:12px;color:var(--s400);margin-top:4px">No quedan alumnos pendientes</p></div>';
    h += '<div class="swim-hc-dvside__list">';
    (DV.cols || []).forEach(function (col) {
      var mine = pend.filter(function (x) { return x.t === col.t; }); if (!mine.length) return;
      var t = T[col.t] || { name: '' };
      h += '<div><p class="swim-hc-dvside__g"><i></i>' + esc(t.name) + ' — ' + mine.length + ' alumnos</p><div class="swim-hc-dvside__items">';
      mine.forEach(function (x) {
        var s = S[x.sid] || { fn: 'Alumno', ln: '#' + x.sid, cat: '' };
        h += '<div class="swim-hc-dvp" style="' + catVars(s.cat) + '" data-dv-student="' + x.sid + '" data-dv-from="' + x.slot + '"' + (DATA.canEdit ? ' draggable="true"' : '') + ' title="' + esc(s.n || '') + '"><div style="min-width:0;flex:1"><p class="swim-hc-dvp__n">' + esc(shortName(s)) + (s.ne ? ' <span style="color:var(--sw-r-500)">⚠</span>' : '') + '</p><p class="swim-hc-dvp__m">' + esc(x.s) + ' · ' + esc(catLabel(s.cat).slice(0, 8)) + '</p></div><button type="button" class="swim-hc-dvp__i" data-hc-info="' + x.sid + '" title="Ver ficha" aria-label="Ver ficha">i</button></div>';
      });
      h += '</div></div>';
    });
    return h + '<p class="swim-hc-dvside__foot">Arrastra cada alumno hacia una celda de otro profesor</p></div>';
  }
  function renderDayView() {
    var cols = DV.cols || [], avail = cols.filter(function (c) { return !c.absent; }).length, pend = dvPending();
    $('[data-hc-dv-sub]').textContent = DATA.days[DAY] + ' ' + fmtShort(DV.date || DATA.dayDate) + ' · ' + cols.length + ' profesores · ' + avail + ' disponibles';
    var pb = $('[data-dv-pendbtn]');
    pb.classList.toggle('hidden', pend.length === 0); $('[data-dv-pendn]').textContent = pend.length + ' alumnos pendientes';
    var side = $('[data-dv-side]');
    side.classList.toggle('hidden', !dvSide); if (dvSide) side.innerHTML = dvSideHtml(pend);
    if (DV.closed) { $('[data-hc-dv-body]').innerHTML = '<div style="text-align:center;padding:64px"><div style="font-size:44px">📅</div><p class="swim-hc-empty__t">Día no lectivo: ' + esc(DV.closed) + '</p></div>'; return; }
    if (!cols.length) { $('[data-hc-dv-body]').innerHTML = '<div style="text-align:center;padding:64px"><div style="font-size:44px">🏊</div><p class="swim-hc-empty__t">No hay profesores activos este día</p></div>'; return; }
    $('[data-hc-dv-body]').innerHTML = '<div class="swim-hc-dvcols">' + cols.map(function (col) {
      var t = T[col.t] || { name: '', ini: '', role: '', color: '#64748b', days: {} }, abs = !!col.absent, n = 0;
      col.slots.forEach(function (sl) { n += sl.reg.filter(function (r) { return r[1] !== 'cambio' && r[1] !== 'avisada'; }).length + sl.ext.length; });
      var pendN = pend.filter(function (x) { return x.t === col.t; }).length;
      var d = t.days[DAY] || {};
      var grad = abs ? 'linear-gradient(135deg,color-mix(in srgb,var(--sw-y-600) 87%,transparent),color-mix(in srgb,var(--sw-y-500) 67%,transparent))' : 'linear-gradient(135deg,' + t.color + 'ee,' + t.color + '99)';
      var tog = DATA.canEdit
        ? '<button type="button" class="swim-hc-dvtog' + (abs ? ' is-off' : '') + '" data-dv-toggle="' + col.t + '" title="' + (abs ? 'Restaurar disponibilidad' : 'Marcar ausencia temporal') + '" aria-label="' + (abs ? 'Restaurar disponibilidad de ' : 'Marcar ausente a ') + esc(t.name) + ' el ' + esc(fmt(DV.date)) + '">' + (abs ? '✕' : '✓') + '</button>'
        : '<span class="swim-hc-dvtog' + (abs ? ' is-off' : '') + '">' + (abs ? '✕' : '✓') + '</span>';
      var h = '<div class="swim-hc-col swim-hc-dvcol' + (abs ? ' is-abs' : '') + '"><div class="swim-hc-dvth" style="background:' + grad + '"><div class="swim-hc-th__row"><div class="swim-hc-th__who"><span class="swim-hc-th__ini">' + esc(t.ini) + '</span><div class="swim-hc-th__txt"><p class="swim-hc-th__name">' + esc(t.name) + '</p><p class="swim-hc-th__role">' + esc(t.role) + '</p></div></div>' + tog + '</div>'
        + '<div class="swim-hc-dvth__f"><span class="swim-hc-dvth__h">' + esc((d.s || '') + ' – ' + (d.e || '')) + '</span><span class="swim-hc-th__count" style="max-width:none">' + n + ' alumnos</span></div>'
        + (abs && pendN > 0 ? '<div class="swim-hc-dvth__pend">⏳<span style="opacity:1">' + pendN + ' alumnos<br><span>pendientes de reubicar</span></span></div>' : '')
        + (abs ? '<div class="swim-hc-th__abs">' + (col.off && !col.abs ? 'LIBRA ESTA SEMANA' : 'AUSENCIA TEMPORAL') + '</div>' : '') + '</div><div class="swim-hc-slots">';
      col.slots.forEach(function (sl) {
        var live = sl.reg.filter(function (r) { return r[1] !== 'cambio' && r[1] !== 'avisada'; }).length + sl.ext.length, tone = live >= 4 ? 'r' : (live >= 2 ? 'a' : 'g');
        var chips = sl.reg.map(function (r) {
          var s = S[r[0]]; if (!s) return '';
          var gone = r[1] === 'cambio' || r[1] === 'avisada';
          return '<button type="button" class="swim-hc-dvchip' + (gone ? ' is-gone' : '') + '" style="' + catVars(s.cat) + '" data-hc-info="' + r[0] + '" data-dv-student="' + r[0] + '" data-dv-from="' + sl.id + '"' + (DATA.canEdit && !gone ? ' draggable="true"' : '') + ' title="' + esc(s.n + (r[1] === 'cambio' ? ' · cambio puntual hoy' : (r[1] === 'avisada' ? ' · no asistencia avisada' : ''))) + '">' + esc(shortName(s)) + (s.ne ? ' <span class="swim-hc-ne">⚠</span>' : '') + '</button>';
        }).join('') + sl.ext.map(function (x) {
          var s = S[x[0]]; if (!s) return '';
          return '<button type="button" class="swim-hc-dvchip is-extra" style="' + catVars(s.cat) + '" data-hc-info="' + x[0] + '" title="' + esc(s.n + ' · ' + (x[1] === 'cambio_puntual' ? 'cambio puntual' : x[1])) + '">+ ' + esc(shortName(s)) + '</button>';
        }).join('');
        h += '<div class="swim-hc-slot swim-hc-dvslot' + (abs ? ' is-abs' : '') + (!abs && live >= sl.cap ? ' is-full' : '') + (sl.ot ? ' is-overtime' : '') + '" data-dv-slot="' + sl.id + '" data-dv-t="' + col.t + '"' + (sl.ot ? ' title="Termina después de su jornada"' : '') + '><div class="swim-hc-slot__head"><div class="swim-hc-slot__time"><span class="swim-hc-slot__s">' + esc(sl.s) + '</span><span class="swim-hc-slot__ar">→</span><span class="swim-hc-slot__e">' + esc(sl.e) + '</span><span class="swim-hc-slot__d">' + sl.d + 'm</span></div><span class="swim-hc-slot__n swim-hc-slot__n--' + tone + '">' + live + '/' + sl.cap + '</span></div><div class="swim-hc-slot__body">'
          + (chips || '<span class="swim-hc-empty">' + (abs ? '⏳ Sin profesor' : 'Vacío') + '</span>') + '</div></div>';
      });
      return h + '</div></div>';
    }).join('') + '</div>';
  }
  function openDayView() { renderDayView(); UI.openModal('hc-dayview'); }
  function dvToggle(uid) {
    var col = (DV.cols || []).filter(function (c) { return c.t === uid; })[0], t = T[uid] || { name: '' }; if (!col) return;
    if (col.absent && !col.abs) { UI.toast('📅 ' + t.name + ' libra esta semana: cámbialo en «Disponibilidad esta semana» (📅 de su columna).', 'error'); return; }
    var data = col.absent ? { op: 'clear_day', user_id: uid, date: DV.date } : { op: 'save', user_id: uid, date_from: DV.date, date_to: DV.date, reason: 'Ausente ese día (Horario del Día)' };
    dvRemember();
    UI.post(VIEW, 'teacher_absence', data).then(function (r) { if (!(r && r.ok)) { try { sessionStorage.removeItem('swim-hc-dv'); } catch (e) {} } after(r); });
  }
  function dvDrop(toSlot, toT) {
    var d = dvDrag; dvDrag = null; if (!d || toSlot === d.from) return;
    var s = S[d.sid] || {}, t = T[toT] || {}, col = (DV.cols || []).filter(function (c) { return c.t === toT; })[0];
    if (col && col.absent) { UI.toast('⛔ ' + (t.name || 'El profesor') + ' está ausente ese día.', 'error'); return; }
    if (t.specs && t.specs.length && t.specs.indexOf(s.cat) < 0) { UI.toast('⛔ ' + t.name + ' no trabaja la categoría "' + catLabel(s.cat) + '".', 'error'); return; }
    dvRemember();
    UI.post(VIEW, 'course_day_reassign', { date: DV.date, slot_id: toSlot, student_id: d.sid, kind: 'cambio_puntual', origin_slot_id: d.from }).then(function (r) {
      if (r && r.ok) r.message = '✅ ' + r.message + ' Solo el ' + fmt(DV.date) + '.';
      else { if (r) r.error = errText(r.error); try { sessionStorage.removeItem('swim-hc-dv'); } catch (e) {} }
      after(r);
    });
  }
  // Tras recargar (✓/✕ o reubicación) se vuelve a abrir el Horario del Día donde estaba.
  (function () {
    var st = null; try { st = JSON.parse(sessionStorage.getItem('swim-hc-dv') || 'null'); sessionStorage.removeItem('swim-hc-dv'); } catch (e) { st = null; }
    if (st && st.p === P.id && st.date === DV.date) { dvSide = !!st.side; setTimeout(openDayView, 60); }
  })();

  // ── Exportaciones (en el navegador, como el prototipo) ──
  // CSV y JSON: por defecto TODAS las jornadas de la semana (selector Día/Semana). La necesidad especial
  // solo se exporta con el permiso de datos sensibles; sin él, «⚠ NE».
  function needText(s) { if (!s || !s.ne) return 'Ninguna'; return DATA.canSensitive && s.need ? s.need : '⚠ NE'; }
  function rowsFor(days) {
    var out = [];
    days.forEach(function (d) {
      (DATA.week[d] || []).forEach(function (col) {
        var t = T[col.t] || { name: '' };
        col.slots.forEach(function (sl) {
          if (!sl.st.length) { out.push({ dia: DATA.days[d], prof: t.name, ini: sl.s, fin: sl.e, dur: sl.d, alumno: '—', cat: '—', ne: '—', empty: true, aus: !!col.absent }); return; }
          sl.st.forEach(function (sid) { var s = S[sid]; out.push({ dia: DATA.days[d], prof: t.name, ini: sl.s, fin: sl.e, dur: sl.d, alumno: s ? s.n : ('#' + sid), cat: s ? catLabel(s.cat) : '', ne: needText(s), hasNe: !!(s && s.ne), aus: !!col.absent }); });
        });
      });
    });
    return out;
  }
  function download(content, name, type) {
    var blob = new Blob([content], { type: type }), url = URL.createObjectURL(blob), a = document.createElement('a');
    a.href = url; a.download = name; root.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(url); }, 1500);
  }
  function exportAs(kind) {
    var days = scope === 'week' ? Object.keys(DATA.week) : [DAY];
    var rows = rowsFor(days);
    if (kind === 'csv') {
      var q2 = function (v) { return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"'; };
      var head = ['Día', 'Profesor', 'Inicio', 'Fin', 'Duración', 'Alumno', 'Categoría', 'Necesidad'];
      var csv = '﻿' + [head.map(q2).join(',')].concat(rows.map(function (r) { return [r.dia, r.prof, r.ini, r.fin, r.dur, r.alumno, r.cat, r.ne].map(q2).join(','); })).join('\r\n');
      download(csv, 'horario-escuela-agua-' + DAY + '.csv', 'text/csv;charset=utf-8'); UI.toast('✅ CSV descargado', 'success');
    } else if (kind === 'json') {
      var json = { periodo: P.name, generado: new Date().toISOString(), dias: days.map(function (d) { return { dia: DATA.days[d], fecha: DATA.dayDates[d], profesores: (DATA.week[d] || []).map(function (col) { var t = T[col.t]; return { profesor: t.name, rol: t.role, especialidades: t.specs.map(catLabel), ausente: !!col.absent, horario: (t.days[d] || {}).s + '-' + (t.days[d] || {}).e, franjas: col.slots.map(function (sl) { return { inicio: sl.s, fin: sl.e, duracion: sl.d, categoria: sl.c ? catLabel(sl.c) : null, cupo: sl.cap, alumnos: sl.st.map(function (sid) { var s = S[sid] || {}; return { nombre: s.n, codigo: s.code, categoria: catLabel(s.cat), necesidad: needText(s) }; }) }; }) }; }) }; }) };
      download(JSON.stringify(json, null, 2), 'horario-escuela-agua.json', 'application/json'); UI.toast('✅ JSON descargado', 'success');
    } else {
      var title = scope === 'week' ? 'Semana' : DATA.days[DAY];
      var html = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Horario ' + esc(title) + ' — Escuela del Agua</title><style>body{font-family:sans-serif;padding:24px;background:var(--sw-n-50)}h1{color:var(--sw-n-900);margin:0 0 4px}h2{margin:24px 0 0;font-size:16px;color:var(--sw-n-900)}p{color:var(--sw-n-500);margin:0}table{border-collapse:collapse;width:100%;margin-top:16px;background:var(--sw-card)}th{background:var(--sw-n-900);color:white;padding:8px 12px;text-align:left;font-size:12px}td{padding:8px 12px;border-bottom:1px solid var(--sw-n-200);font-size:12px}.teacher{font-weight:bold;color:var(--sw-a-700)}.time{font-family:monospace;color:var(--sw-n-600)}.alert{color:var(--sw-r-600);font-weight:bold}.abs{color:var(--sw-y-500);font-weight:bold}@media print{body{background:var(--sw-card);padding:0}}</style></head><body><h1>🏊 Escuela del Agua — ' + esc(title) + '</h1><p>' + esc(P.name) + ' · generado ' + esc(fmt(DATA.today)) + '</p>';
      days.forEach(function (d) {
        if (days.length > 1) html += '<h2>' + esc(DATA.days[d]) + ' ' + esc(fmt(DATA.dayDates[d])) + '</h2>';
        html += '<table><thead><tr><th>Profesor</th><th>Inicio</th><th>Fin</th><th>Min</th><th>Alumno</th><th>Categoría</th><th>Alerta</th></tr></thead><tbody>';
        rowsFor([d]).forEach(function (r) { html += '<tr><td class="teacher">' + esc(r.prof) + (r.aus ? ' <span class="abs">(ausente)</span>' : '') + '</td><td class="time">' + esc(r.ini) + '</td><td class="time">' + esc(r.fin) + '</td><td>' + r.dur + 'm</td><td' + (r.empty ? ' style="color:var(--sw-n-400)">Vacío' : '>' + esc(r.alumno)) + '</td><td>' + esc(r.empty ? '—' : r.cat) + '</td><td>' + (r.hasNe ? '<span class="alert">⚠️ ' + esc(r.ne) + '</span>' : '—') + '</td></tr>'; });
        html += '</tbody></table>';
      });
      html += '</body></html>';
      download(html, 'horario-' + DAY + '-escuela-agua.html', 'text/html;charset=utf-8'); UI.toast('✅ HTML descargado', 'success');
    }
  }

  // ── Arrastrar y soltar ──
  var drag = null;
  root.addEventListener('dragstart', function (e) {
    var dv = e.target.closest && e.target.closest('[data-dv-student][draggable="true"]');
    if (dv) { dvDrag = { sid: +dv.getAttribute('data-dv-student'), from: +dv.getAttribute('data-dv-from') }; drag = null; e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', String(dvDrag.sid)); } catch (x) {} return; }
    var el = e.target.closest && e.target.closest('[data-hc-student][draggable="true"]'); if (!el) return;
    drag = { sid: +el.getAttribute('data-hc-student'), from: +el.getAttribute('data-hc-from'), date: el.getAttribute('data-hc-fromdate') || P.from, until: el.getAttribute('data-hc-until') || '' };
    e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', String(drag.sid)); } catch (x) {}
  });
  root.addEventListener('dragend', function () { drag = null; dvDrag = null; $$('.swim-hc-slot.is-over').forEach(function (x) { x.classList.remove('is-over'); }); });
  root.addEventListener('dragover', function (e) {
    if (dvDrag) {
      var ds = e.target.closest && e.target.closest('[data-dv-slot]'); if (!ds) return;
      e.preventDefault(); e.dataTransfer.dropEffect = 'move';
      if (!ds.classList.contains('is-over')) { $$('.swim-hc-slot.is-over').forEach(function (x) { x.classList.remove('is-over'); }); ds.classList.add('is-over'); }
      return;
    }
    if (!drag) return; var sl = e.target.closest && e.target.closest('[data-hc-slot]'); if (!sl) return;
    e.preventDefault(); e.dataTransfer.dropEffect = 'move';
    if (!sl.classList.contains('is-over')) { $$('.swim-hc-slot.is-over').forEach(function (x) { x.classList.remove('is-over'); }); sl.classList.add('is-over'); }
  });
  root.addEventListener('dragleave', function (e) { var sl = e.target.closest && e.target.closest('[data-hc-slot],[data-dv-slot]'); if (sl && !sl.contains(e.relatedTarget)) sl.classList.remove('is-over'); });
  root.addEventListener('drop', function (e) {
    if (dvDrag) {
      var ds = e.target.closest && e.target.closest('[data-dv-slot]'); if (!ds) { dvDrag = null; return; }
      e.preventDefault(); ds.classList.remove('is-over');
      dvDrop(+ds.getAttribute('data-dv-slot'), +ds.getAttribute('data-dv-t'));
      return;
    }
    var sl = e.target.closest && e.target.closest('[data-hc-slot]'); if (!sl || !drag) return;
    e.preventDefault(); sl.classList.remove('is-over');
    var to = +sl.getAttribute('data-hc-slot'), d = drag; drag = null;
    if (to === d.from) return;
    var info = slotIndex[to], s = S[d.sid] || {}, t = info ? (T[info.t] || {}) : {};
    if (t.specs && t.specs.length && s.cat && t.specs.indexOf(s.cat) < 0) { UI.toast('⛔ ' + t.name + ' no trabaja la categoría "' + catLabel(s.cat) + '".', 'error'); return; }
    var body = { period_id: P.id, from_slot_id: d.from, to_slot_id: to, student_id: d.sid, from_date: d.date };
    if (d.until) body.until = d.until;
    UI.post(VIEW, 'course_move_student', body).then(function (r) {
      if (r && r.ok) r.message = '✅ ' + r.message; else if (r) r.error = errText(r.error || 'No se pudo mover.');
      after(r);
    });
  });

  // ── Clics ──
  root.addEventListener('click', function (e) {
    var b;
    if ((b = e.target.closest('[data-hc-hit]'))) { resBox.classList.add('hidden'); q.value = ''; locate(+b.getAttribute('data-hc-hit')); return; }
    if ((b = e.target.closest('[data-hc-remove]'))) { e.stopPropagation(); openRemove(+b.getAttribute('data-hc-remove'), +b.closest('[data-hc-slot]').getAttribute('data-hc-slot')); return; }
    if ((b = e.target.closest('[data-hc-add]'))) { openAdd(+b.closest('[data-hc-slot]').getAttribute('data-hc-slot')); return; }
    if ((b = e.target.closest('[data-hc-delta]'))) {
      var slotEl = b.closest('[data-hc-slot]'); b.disabled = true;
      UI.post(VIEW, 'course_slot_delta', { period_id: P.id, slot_id: slotEl.getAttribute('data-hc-slot'), delta: b.getAttribute('data-hc-delta') }).then(function (r) { b.disabled = false; after(r); });
      return;
    }
    if ((b = e.target.closest('[data-hc-student]')) && !e.target.closest('[data-hc-remove]')) { openDrawer(+b.getAttribute('data-hc-student')); return; }
    if ((b = e.target.closest('[data-hc-info]'))) { openDrawer(+b.getAttribute('data-hc-info')); return; }
    if ((b = e.target.closest('[data-hc-pickcat]'))) { pickCat(b.getAttribute('data-hc-pickcat')); return; }
    if ((b = e.target.closest('[data-hc-back]'))) { step(1); return; }
    if ((b = e.target.closest('[data-hc-pick]'))) {
      if (b.getAttribute('aria-disabled') === 'true') { UI.toast('⛔ Ya tiene clase este día: arrástralo para cambiarlo de franja.', 'error'); return; }
      doAdd(+b.getAttribute('data-hc-pick')); return;
    }
    if ((b = e.target.closest('[data-hc-rm-ok]'))) {
      if (!rm) return; b.disabled = true;
      UI.post(VIEW, 'course_remove_student', { period_id: P.id, slot_id: rm.slot, student_id: rm.sid, from_date: $('[data-hc-rm-date]').value }).then(function (r) { b.disabled = false; if (r && r.ok) UI.closeModal('hc-remove'); after(r); });
      return;
    }
    if ((b = e.target.closest('[data-hc-absence]'))) { openAbsence(+b.getAttribute('data-hc-absence')); return; }
    if ((b = e.target.closest('[data-hc-abdel]'))) {
      var id = b.getAttribute('data-hc-abdel');
      UI.confirm('¿Quitar esta ausencia? El profesor vuelve a estar disponible esas fechas.', { tone: 'danger', accept: 'Quitar ausencia' }).then(function (ok) {
        if (!ok) return; UI.post(VIEW, 'teacher_absence', { op: 'delete', id: id }).then(function (r) { if (r && r.ok) UI.closeModal('hc-absence'); after(r); });
      });
      return;
    }
    if ((b = e.target.closest('[data-hc-dayview]'))) { dvSide = false; openDayView(); return; }
    if ((b = e.target.closest('[data-dv-pendbtn]'))) { dvSide = !dvSide; renderDayView(); return; }
    if ((b = e.target.closest('[data-dv-sideclose]'))) { dvSide = false; renderDayView(); return; }
    if ((b = e.target.closest('[data-dv-toggle]'))) { dvToggle(+b.getAttribute('data-dv-toggle')); return; }
    if ((b = e.target.closest('[data-hc-genslots]'))) {
      b.disabled = true;
      UI.post(VIEW, 'course_teacher_hours', { period_id: P.id, user_id: b.getAttribute('data-hc-genslots'), day: DAY, start_time: b.getAttribute('data-hc-gs'), end_time: b.getAttribute('data-hc-ge') }).then(function (r) { b.disabled = false; if (r && r.ok) r.message = '⚡ ' + r.message; after(r); });
      return;
    }
    if ((b = e.target.closest('[data-hc-scope]'))) { e.stopPropagation(); scope = b.getAttribute('data-hc-scope'); $$('[data-hc-scope]').forEach(function (x) { x.classList.toggle('is-active', x === b); }); return; }
    if ((b = e.target.closest('[data-hc-export]'))) { var l = b.closest('.swim-menu__list'); if (l) l.classList.add('hidden'); exportAs(b.getAttribute('data-hc-export')); return; }
    if ((b = e.target.closest('[data-hc-legend]'))) { var c = b.getAttribute('data-hc-legend'); catFilter = (c === '' || catFilter === c) ? '' : c; applyFilter(); return; }
    if (e.target.closest('[data-hc-catclear]')) { catFilter = ''; applyFilter(); return; }
    if ((b = e.target.closest('[data-hc-goto]'))) {
      var sid = +b.getAttribute('data-hc-goto'), d2 = b.getAttribute('data-hc-goday');
      UI.closeModal('hc-drawer');
      if (d2 === DAY) { highlight(sid); } else { UI.go(DATA.dayUrls[d2] + '&focus=' + sid); }
      return;
    }
    if ((b = e.target.closest('[data-hc-linked]'))) { var lid = +b.getAttribute('data-hc-linked'); UI.closeModal('hc-drawer'); locate(lid); return; }
  });
  root.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    var el = e.target.closest && e.target.closest('[data-hc-student]'); if (!el || e.target !== el) return;
    e.preventDefault(); openDrawer(+el.getAttribute('data-hc-student'));
  });

  // ── Cambios de campos ──
  var hoursTimer = null;
  root.addEventListener('change', function (e) {
    var el = e.target;
    if (el.matches('[data-hc-catfilter]')) { catFilter = el.value; applyFilter(); return; }
    if (el.matches('[data-hc-hours]')) {
      var uid = el.getAttribute('data-hc-teacher'), col = el.closest('.swim-hc-th__time');
      var start = col.querySelector('[data-hc-hours="start"]').value, end = col.querySelector('[data-hc-hours="end"]').value;
      if (!start || !end) return;
      clearTimeout(hoursTimer);
      hoursTimer = setTimeout(function () {
        UI.post(VIEW, 'course_teacher_hours', { period_id: P.id, user_id: uid, day: DAY, start_time: start, end_time: end }).then(function (r) { after(r); });
      }, 900);
      return;
    }
    if (el.closest('[data-hc-tform]')) { syncTeacherForm(); }
    if (el.closest('[data-hc-bform]') && el.name === 'user_id') { syncBlockForm(); }
  });
  root.addEventListener('input', function (e) { if (e.target.matches('[data-hc-q]')) renderList(); });

  // ── Formularios ──
  function syncTeacherForm() {
    var f = $('[data-hc-tform]'); if (!f) return;
    var ok = f.user_id.value && f.querySelectorAll('input[name="specialties"]:checked').length > 0;
    var btn = $('[data-hc-tsubmit]'); btn.disabled = !ok;
    var col = f.querySelector('input[name="color_hex"]:checked'); btn.style.background = col ? col.value : '';
  }
  syncTeacherForm();
  function syncBlockForm() {
    var f = $('[data-hc-bform]'); if (!f) return;
    var o = f.user_id.options[f.user_id.selectedIndex], specs = o ? (o.getAttribute('data-specs') || '').split(',').filter(Boolean) : [];
    Array.prototype.forEach.call(f.category_code.options, function (x) { x.disabled = !!x.value && specs.length > 0 && specs.indexOf(x.value) < 0; });
    if (f.category_code.selectedOptions[0] && f.category_code.selectedOptions[0].disabled) f.category_code.value = '';
  }
  syncBlockForm();
  root.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.matches('[data-hc-tform]')) {
      e.preventDefault();
      var specs = Array.prototype.map.call(f.querySelectorAll('input[name="specialties"]:checked'), function (x) { return x.value; });
      var col = f.querySelector('input[name="color_hex"]:checked');
      var btn = $('[data-hc-tsubmit]'); btn.disabled = true;
      UI.post(VIEW, 'add_course_teacher', { period_id: P.id, user_id: f.user_id.value, role_label: f.role_label.value, color_hex: col ? col.value : '', specialties: specs }).then(function (r) { btn.disabled = false; if (r && r.ok) UI.closeModal('hc-teacher'); after(r); });
      return;
    }
    if (f.matches('[data-hc-bform]')) {
      e.preventDefault();
      var bb = $('[data-hc-bsubmit]'); bb.disabled = true;
      UI.post(VIEW, 'course_add_block', { period_id: P.id, user_id: f.user_id.value, day: f.day.value, start_time: f.start_time.value, category_code: f.category_code.value }).then(function (r) {
        bb.disabled = false; if (r && r.ok) { UI.closeModal('hc-block'); } else if (r) { r.error = errText(r.error); }
        after(r);
      });
      return;
    }
    if (f.matches('[data-hc-ab-form]')) {
      e.preventDefault(); if (!abT) return;
      UI.post(VIEW, 'teacher_absence', { op: 'save', user_id: abT, date_from: f.date_from.value, date_to: f.date_to.value, reason: f.reason.value }).then(function (r) { if (r && r.ok) UI.closeModal('hc-absence'); after(r); });
    }
  });
})();
</script>
</div>
