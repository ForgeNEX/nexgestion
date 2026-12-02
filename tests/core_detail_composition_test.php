<?php
declare(strict_types=1);

if (!function_exists('s')) {
    function s(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$baseDir = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
};
$render = static function (string $file, array $variables) use ($baseDir): string {
    extract($variables, EXTR_SKIP);
    ob_start();
    include $baseDir . DIRECTORY_SEPARATOR . $file;
    return (string) ob_get_clean();
};

$section = $render('views/partials/core_detail_section.php', [
    'coreDetailSectionId' => 'account-details',
    'coreDetailSectionEyebrow' => 'Cuenta',
    'coreDetailSectionTitle' => 'Datos personales',
    'coreDetailSectionDescription' => 'Datos de contacto.',
    'coreDetailSectionActionsHtml' => '<button type="button">Editar</button>',
    'coreDetailSectionContentHtml' => '<dl>Contenido autorizado</dl>',
]);
$assert(str_contains($section, 'data-ds-component="core-detail-section"'), 'La sección declara una superficie de detalle reutilizable.');
$assert(str_contains($section, 'data-core-detail-section="header"') && str_contains($section, 'data-core-detail-section="actions"'), 'La sección conserva regiones semánticas de cabecera y acción.');
$assert(str_contains($section, 'id="account-details"'), 'La sección admite una identidad estable.');

$fields = $render('views/partials/core_field_grid.php', [
    'coreFieldGridItems' => [
        ['label' => 'Correo', 'value' => '<correo@example.test>'],
        ['label' => 'Dirección', 'value' => '', 'span' => 'full'],
    ],
]);
$assert(str_contains($fields, 'data-ds-component="core-field-grid"') && str_contains($fields, 'data-core-field="label"'), 'El grid declara pares semánticos de etiqueta y valor.');
$assert(str_contains($fields, '&lt;correo@example.test&gt;') && !str_contains($fields, '<correo@example.test>'), 'El grid escapa valores de dominio.');
$assert(str_contains($fields, 'data-core-field-empty="1"') && str_contains($fields, 'md:col-span-2'), 'El grid representa vacíos y campos de ancho completo.');

$setting = $render('views/partials/core_setting_row.php', [
    'coreSettingRowTitle' => 'Autenticación de dos factores',
    'coreSettingRowStatus' => 'Activa',
    'coreSettingRowTone' => 'success',
    'coreSettingRowActionHtml' => '<button type="button">Gestionar</button>',
]);
$assert(str_contains($setting, 'data-ds-component="core-setting-row"') && str_contains($setting, 'data-ds-tone="success"'), 'La fila de ajustes declara tono y superficie reutilizables.');
$assert(str_contains($setting, 'data-core-setting-row="status"') && str_contains($setting, 'data-core-setting-row="action"'), 'La fila conserva estado y acción de dominio.');

$profile = (string) file_get_contents($baseDir . '/views/perfil.php');
$assert(str_contains($profile, "include __DIR__ . '/partials/module_hero.php';"), 'Perfil adopta el hero oficial del framework.');
$assert(str_contains($profile, "include __DIR__ . '/partials/core_detail_section.php';") && str_contains($profile, "include __DIR__ . '/partials/core_field_grid.php';"), 'Perfil consume los compositores core de detalle.');
$assert(
    str_contains($profile, 'id="profile-personal-modal"')
        && str_contains($profile, 'id="profile-appearance-modal"')
        && str_contains($profile, 'id="profile-password-modal"'),
    'Perfil declara modales CorePines separados para datos, apariencia y contraseña.'
);
$assert(
    str_contains($profile, "CorePines.openModal('profile-personal-modal'")
        && str_contains($profile, "CorePines.openModal('profile-appearance-modal'")
        && str_contains($profile, "CorePines.openModal('profile-password-modal'")
        && !str_contains($profile, 'profile-edit-modal'),
    'Cada acción contextual abre su modal específico y no conserva el modal combinado.'
);
$assert(str_contains($profile, 'class="core-pines-modal__body min-w-0 overflow-y-auto overscroll-contain"') && str_contains($profile, 'class="core-form-grid"'), 'El formulario de Perfil compone el cuerpo scrollable con el grid CoreForm.');
$assert(str_contains($profile, "include __DIR__ . '/partials/core_form_field.php';") && str_contains($profile, "include __DIR__ . '/partials/core_action.php';"), 'Perfil consume campos y acciones canónicos en lugar de estilos locales.');
$assert(str_contains($profile, 'hx-post="router.php?view=perfil&action=update"') && str_contains($profile, 'name="theme_slug"') && str_contains($profile, 'name="avatar_style"'), 'Perfil conserva el contrato de guardado completo.');

echo PHP_EOL . 'Failures: ' . $failures . PHP_EOL;
exit($failures > 0 ? 1 : 0);
