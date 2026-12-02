<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// Cribado: importa alumnos desde Excel (.xlsx), CSV, JSON o XML al periodo (bandeja Pendientes).
// Textos y valores por defecto del prototipo (nombre «Importado» / «Nº n», días L, 16:00-18:00, sin experiencia).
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
    $upload = swim_uploaded_file('file');
    if ($upload['error'] !== null) {
        return ['ok' => false, 'error' => $upload['error']];
    }
    $ext = strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION));
    if ($ext === 'pdf') {
        return ['ok' => false, 'error' => 'El PDF no se puede importar con fiabilidad: expórtalo a Excel (.xlsx), CSV, JSON o XML y arrástralo de nuevo.'];
    }
    $isExcel = in_array($ext, ['xlsx', 'xls', 'csv', 'txt'], true);
    // Errores de formato con los textos del prototipo, según el tipo de fichero.
    if ($ext === 'json') {
        $raw = (string) file_get_contents((string) $upload['path']);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $decoded = json_decode($raw, true);
        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            return ['ok' => false, 'error' => 'Error al parsear el archivo JSON'];
        }
        $list = is_array($decoded) && isset($decoded['alumnos']) && is_array($decoded['alumnos']) ? $decoded['alumnos'] : $decoded;
        if (!is_array($list) || !array_is_list($list)) {
            return ['ok' => false, 'error' => 'El archivo debe ser un array JSON de alumnos'];
        }
    } elseif ($ext === 'xml') {
        $prev = libxml_use_internal_errors(true);
        $xmlOk = simplexml_load_string((string) file_get_contents((string) $upload['path']), 'SimpleXMLElement', LIBXML_NONET) !== false;
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (!$xmlOk) {
            return ['ok' => false, 'error' => 'Error al procesar el archivo XML'];
        }
    }
    $parsed = swim_parse_file((string) $upload['path'], (string) $upload['name']);
    if ($parsed['error'] !== null) {
        if ($ext === 'xlsx' && str_starts_with((string) $parsed['error'], 'No se pudo leer')) {
            return ['ok' => false, 'error' => 'Error al procesar el Excel. Comprueba el formato de las celdas.'];
        }
        return ['ok' => false, 'error' => $parsed['error']];
    }
    if ($parsed['rows'] === []) {
        return ['ok' => false, 'error' => match (true) {
            $ext === 'xml' => 'No se detectaron registros compatibles en el XML',
            $ext === 'json' => 'El archivo debe ser un array JSON de alumnos',
            default => 'El archivo Excel está vacío',
        }];
    }
    if (count($parsed['rows']) > 5000) {
        return ['ok' => false, 'error' => 'El fichero tiene más de 5000 filas: divídelo en varios.'];
    }
    $source = 'import_' . ($ext === 'txt' ? 'csv' : $ext);
    $imported = 0;
    $created = 0;
    $discarded = 0;
    $pdo->beginTransaction();
    foreach ($parsed['rows'] as $idx => $row) {
        if (!is_array($row) || array_filter($row, static fn($v) => trim((string) $v) !== '') === []) {
            continue; // fila totalmente vacía
        }
        $mapped = swim_map_student_row($row);
        if (!empty($mapped['is_baja'])) {
            $discarded++; // Estado = Baja en la DB: no se inscribe
            continue;
        }
        // Valores por defecto del prototipo para lo que falte.
        if ($mapped['first_name'] === '') {
            $mapped['first_name'] = 'Importado';
            if ($mapped['last_name'] === '') {
                $mapped['last_name'] = 'Nº ' . ($idx + 1);
            }
        }
        if ($mapped['days'] === []) {
            $mapped['days'] = ['L'];
        }
        if ($mapped['time_start'] === null && $mapped['time_end'] === null) {
            $mapped['time_start'] = '16:00';
            $mapped['time_end'] = '18:00';
        } elseif ($mapped['time_start'] === null) {
            $mapped['time_start'] = '16:00';
        } elseif ($mapped['time_end'] === null) {
            // 18:00 como el prototipo, salvo que la hora pedida ya sea esa o posterior (entonces, una hora más).
            $mapped['time_end'] = swim_minutes($mapped['time_start']) < swim_minutes('18:00') ? '18:00' : swim_time_add($mapped['time_start'], 60);
        }
        if (!swim_cb_row_has_value($row, ['experiencia', 'experience', 'nivel natacion', 'sabe nadar'])) {
            $mapped['experience'] = 'sin_experiencia';
        }
        $res = swim_upsert_student_from_row($pdo, $period, $mapped, $source);
        $imported++;
        if ($res['created']) {
            $created++;
        }
    }
    $pdo->commit();
    if ($imported === 0) {
        return ['ok' => false, 'error' => $discarded > 0
            ? 'No se importó ningún alumno: las ' . $discarded . ' filas están de baja en la DB.'
            : match (true) {
                $ext === 'xml' => 'No se detectaron registros compatibles en el XML',
                $ext === 'json' => 'El archivo debe ser un array JSON de alumnos',
                default => 'El archivo Excel está vacío',
            }];
    }
    $msg = match (true) {
        $ext === 'xml' => 'Se importaron ' . $imported . ' inscripciones de XML',
        $ext === 'json' => 'Se importaron ' . $imported . ' inscripciones de JSON',
        default => 'Éxito: Se extrajeron ' . $imported . ' inscripciones completas',
    };
    if ($discarded > 0) {
        $msg .= ' (' . $discarded . ' de baja descartada' . ($discarded === 1 ? '' : 's') . ')';
    }
    swim_log($pdo, 'cribado_importacion', 'Importación al cribado (' . $upload['name'] . '): ' . $imported . ' alumnos, ' . $created . ' nuevos' . ($discarded > 0 ? ', ' . $discarded . ' de baja descartados' : ''), ['imported' => $imported, 'created' => $created, 'discarded' => $discarded, 'file' => (string) $upload['name']], (int) $period['id']);
    return ['ok' => true, 'message' => $msg, 'imported' => $imported, 'created' => $created, 'discarded' => $discarded];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('escuela_natacion cribado_import: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo importar el fichero.'];
}
