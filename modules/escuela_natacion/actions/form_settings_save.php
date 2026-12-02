<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

// modules/escuela_natacion/actions/form_settings_save.php
// «Configuración de Ficha» (Inscripciones): interruptores de obligatoriedad, especialidades ofrecidas
// y consentimientos que se firman en el alta. Guarda en mod_swim_form_settings.
// POST:
//   op = save (por defecto) | add_consent | remove_consent
//   save: obligatorio (0/1), salud (0/1), specialties_sent=1 + specialties[] (códigos de categoría activos),
//         consents_sent=1 + consents[] (códigos de consentimiento activos). Solo se tocan los bloques enviados.
//   add_consent: consent_code ([a-z_], 2-40), consent_label (texto, 2-80). Se añade activo.
//   remove_consent: consent_code (solo personalizados; los fijos se desactivan, no se borran).

declare(strict_types=1);
require_once __DIR__ . '/_guard.php';
require_once dirname(__DIR__) . '/includes/playoff.php';
require_once dirname(__DIR__) . '/includes/inscripciones_helpers.php';
$guard = escuela_natacion_action_bootstrap(__FILE__);
if (!$guard['ok']) {
    return $guard;
}
/** @var PDO $pdo */

$list = static function (string $key): array {
    $raw = $_POST[$key] ?? [];
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        $raw = is_array($decoded) ? $decoded : ($raw === '' ? [] : explode(',', $raw));
    }
    return is_array($raw) ? array_values(array_unique(array_filter(array_map(static fn($v) => trim((string) $v), $raw), static fn($v) => $v !== ''))) : [];
};
$flag = static fn(string $key): bool => in_array(strtolower(trim((string) ($_POST[$key] ?? ''))), ['1', 'true', 'on', 'si', 'sí', 'yes'], true);

try {
    $categories = swim_categories($pdo);
    $settings = swim_ins_settings($pdo, $categories);
    $op = (string) ($_POST['op'] ?? 'save');
    $activeMap = [];
    foreach ($settings['consents'] as $code => $c) {
        $activeMap[$code] = $c['active'];
    }
    $labels = swim_ins_setting_get($pdo, 'consent_labels', []);
    $labels = is_array($labels) ? $labels : [];

    if ($op === 'add_consent') {
        $code = strtolower(trim((string) ($_POST['consent_code'] ?? '')));
        $label = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['consent_label'] ?? '')) ?? '');
        if (preg_match('/^[a-z_]{2,40}$/', $code) !== 1) {
            return ['ok' => false, 'error' => 'El código del consentimiento solo admite minúsculas y guion bajo (2 a 40 caracteres, sin números).'];
        }
        if (mb_strlen($label, 'UTF-8') < 2 || mb_strlen($label, 'UTF-8') > 80) {
            return ['ok' => false, 'error' => 'Escribe una etiqueta de 2 a 80 caracteres.'];
        }
        if (isset($settings['consents'][$code])) {
            return ['ok' => false, 'error' => 'Ya existe un consentimiento con el código «' . $code . '».'];
        }
        if (count($labels) >= 20) {
            return ['ok' => false, 'error' => 'Máximo 20 consentimientos personalizados.'];
        }
        $labels[$code] = $label;
        $activeMap[$code] = true;
        $pdo->beginTransaction();
        swim_ins_setting_set($pdo, 'consent_labels', $labels);
        swim_ins_setting_set($pdo, 'consents', $activeMap);
        $pdo->commit();
        return ['ok' => true, 'message' => 'Consentimiento «' . $label . '» añadido.', 'code' => $code];
    }

    if ($op === 'remove_consent') {
        $code = strtolower(trim((string) ($_POST['consent_code'] ?? '')));
        if (!isset($labels[$code])) {
            return ['ok' => false, 'error' => 'Solo se pueden quitar los consentimientos personalizados.'];
        }
        unset($labels[$code], $activeMap[$code]);
        $pdo->beginTransaction();
        swim_ins_setting_set($pdo, 'consent_labels', $labels === [] ? new stdClass() : $labels);
        swim_ins_setting_set($pdo, 'consents', $activeMap);
        $pdo->commit();
        return ['ok' => true, 'message' => 'Consentimiento quitado. Las firmas ya registradas se conservan.'];
    }

    if ($op !== 'save') {
        return ['ok' => false, 'error' => 'Operación no válida.'];
    }

    $required = ['obligatorio' => $settings['obligatorio'], 'salud' => $settings['salud']];
    if (array_key_exists('obligatorio', $_POST)) {
        $required['obligatorio'] = $flag('obligatorio');
    }
    if (array_key_exists('salud', $_POST)) {
        $required['salud'] = $flag('salud');
    }
    $specs = null;
    if ($flag('specialties_sent') || array_key_exists('specialties', $_POST)) {
        $specs = [];
        foreach ($list('specialties') as $code) {
            if (!isset($categories[$code])) {
                return ['ok' => false, 'error' => 'La especialidad «' . $code . '» no existe o está inactiva.'];
            }
            $specs[] = $code;
        }
        if ($specs === []) {
            return ['ok' => false, 'error' => 'Marca al menos una especialidad: sin ninguna no se podría inscribir a nadie.'];
        }
        // Orden del catálogo.
        $specs = array_values(array_filter(array_keys($categories), static fn($c) => in_array($c, $specs, true)));
    }
    if ($flag('consents_sent') || array_key_exists('consents', $_POST)) {
        $on = $list('consents');
        foreach ($on as $code) {
            if (!isset($settings['consents'][$code])) {
                return ['ok' => false, 'error' => 'El consentimiento «' . $code . '» no existe.'];
            }
        }
        foreach ($activeMap as $code => $_) {
            $activeMap[$code] = in_array($code, $on, true);
        }
    }

    $pdo->beginTransaction();
    swim_ins_setting_set($pdo, 'required_fields', $required);
    if ($specs !== null) {
        swim_ins_setting_set($pdo, 'specialties', $specs);
    }
    swim_ins_setting_set($pdo, 'consents', $activeMap === [] ? new stdClass() : $activeMap);
    $pdo->commit();

    return [
        'ok' => true,
        'message' => 'Configuración de la ficha guardada.',
        'settings' => [
            'obligatorio' => $required['obligatorio'],
            'salud' => $required['salud'],
            'specialties' => $specs ?? $settings['specialties'],
            'consents' => $activeMap,
        ],
    ];
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('escuela_natacion form_settings_save: ' . $e->getMessage());
    return ['ok' => false, 'error' => 'No se pudo guardar la configuración de la ficha.'];
}
