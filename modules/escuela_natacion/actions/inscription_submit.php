<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/inscription_submit.php
// «Matricular Alumno» de Matrículas (natacion_curso): ficha completa de inscripción (swim_ins_submit) y,
// con autoassign=1, cribado automático para colocar al alumno en el pre-horario.
// POST: period_id, first_name, last_name, birth_date (Y-m-d) | age + age_unit (anos|meses), category, level,
//       days[] (L..S), franja ("HH:MM-HH:MM" o vacío), tutor, phone, email, special_need,
//       consents[] (códigos aceptados), autoassign (1/0).

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/ui_kit.php';
require_once dirname(__DIR__) . '/includes/matriculas_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

$res = swim_ins_submit($pdo, $_POST, 'inscripcion');
if (!empty($res['ok']) && (string) ($_POST['autoassign'] ?? '1') === '1') {
    $res['message'] = rtrim((string) $res['message'], '.') . '.' . swim_mt_autoassign_note($pdo, (int) $res['period_id'], (int) $res['student_id'], str_split((string) $res['days']));
}
return $res;
