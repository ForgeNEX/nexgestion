<?php
/**
 * Guardado de los ajustes del modulo.
 *
 * El permiso es el de SU vista (`plantilla_ajustes.gestionar`), no el del
 * listado: cada superficie declara los suyos en el manifiesto y una accion se
 * autoriza contra la superficie a la que pertenece.
 */

require_once __DIR__ . '/_guard.php';
$plantillaGuard = plt_action_bootstrap(['plantilla_ajustes.gestionar'], ['POST']);
if (!$plantillaGuard['ok']) {
    return $plantillaGuard;
}
require_once __DIR__ . '/../lib.php';

$plantillaCategoria = strtolower(trim((string) ($_POST['categoria_por_defecto'] ?? 'general')));
if (!array_key_exists($plantillaCategoria, plt_categorias())) {
    return ['ok' => false, 'error' => 'La categoria por defecto no pertenece al catalogo.'];
}
$plantillaTitulo = trim((string) ($_POST['titulo_listado'] ?? ''));
if ($plantillaTitulo === '' || mb_strlen($plantillaTitulo) > 120) {
    return ['ok' => false, 'error' => 'El titulo es obligatorio y no puede pasar de 120 caracteres.'];
}

try {
    plt_guardar_ajustes($pdo, [
        'titulo_listado' => $plantillaTitulo,
        'categoria_por_defecto' => $plantillaCategoria,
        'mostrar_inactivos' => !empty($_POST['mostrar_inactivos']) ? '1' : '0',
    ]);
} catch (Throwable $e) {
    error_log('[control_mantenimientos] save_ajustes: ' . $e->getMessage());

    return ['ok' => false, 'error' => 'No se pudieron guardar los ajustes.'];
}

return ['ok' => true, 'message' => 'Ajustes guardados correctamente.'];
