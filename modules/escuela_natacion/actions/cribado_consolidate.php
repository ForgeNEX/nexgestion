<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: confirma el pre-horario y coloca a los alumnos asignados en el Horario curso.
declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/cribado_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) return $guard;
/** @var PDO $pdo */
try {
    $period = swim_cb_period_from_post($pdo);
    if (!$period) {
        return ['ok' => false, 'error' => 'Selecciona un periodo válido.'];
    }
    $rawFrom = trim((string) ($_POST['valid_from'] ?? ''));
    $validFrom = null;
    if ($rawFrom !== '') {
        $validFrom = swim_valid_date($rawFrom);
        if ($validFrom === null) {
            return ['ok' => false, 'error' => 'La fecha de alta no es válida.'];
        }
        if ($validFrom < (string) $period['starts_on'] || $validFrom > (string) $period['ends_on']) {
            return ['ok' => false, 'error' => 'La fecha de alta debe estar dentro del periodo (' . $period['starts_on'] . ' → ' . $period['ends_on'] . ').'];
        }
    }
    $cnt = $pdo->prepare('SELECT COUNT(*) FROM mod_swim_cribado_assignments WHERE period_id = :p');
    $cnt->execute([':p' => $period['id']]);
    if ((int) $cnt->fetchColumn() === 0) {
        return ['ok' => false, 'error' => 'El pre-horario está vacío: asigna alumnos antes de confirmarlo.'];
    }
    $pdo->beginTransaction();
    $res = swim_consolidate_cribado($pdo, $period, $validFrom);
    $pdo->commit();
    $from = $validFrom ?? max(swim_today(), (string) $period['starts_on']);
    $msg = $res['placed'] . ' plaza' . ($res['placed'] === 1 ? '' : 's') . ' colocada' . ($res['placed'] === 1 ? '' : 's') . ' en el Horario curso desde el ' . date('d/m/Y', (int) strtotime($from));
    if ($res['skipped'] > 0) {
        $msg .= ' · ' . $res['skipped'] . ' ya estaban';
    }
    if ($res['errors'] !== []) {
        $msg .= ' · ' . count($res['errors']) . ' sin sitio';
    }
    swim_log($pdo, 'cribado_consolidado', 'Prehorario cerrado — paso a horario curso habilitado · ' . $res['placed'] . ' plaza' . ($res['placed'] === 1 ? '' : 's') . ($res['errors'] !== [] ? ' (' . count($res['errors']) . ' sin sitio)' : ''), ['placed' => $res['placed'], 'skipped' => $res['skipped'], 'errors' => count($res['errors']), 'valid_from' => $from], (int) $period['id']);
    return ['ok' => true, 'message' => $msg, 'placed' => $res['placed'], 'skipped' => $res['skipped'], 'errors' => array_slice($res['errors'], 0, 20)];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion cribado_consolidate: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo confirmar el pre-horario.'];
}
