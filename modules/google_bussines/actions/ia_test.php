<?php
/**
 * GOOGLE BUSINESS · Acción ia_test — prueba de conexión de la IA configurada:
 * llama a gb_ai_generate('seo', 'Di "conexión correcta" en español', []) con
 * la configuración GUARDADA y devuelve el resultado + proveedor usado para
 * mostrarlo en la tarjeta IA de la vista de configuración.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_config.gestionar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ai.php';

if (!gb_ai_disponible()) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'proveedor' => 'off', 'texto' => '',
                              'msg' => 'Las funciones de IA están desactivadas (modo "Sin IA"). Elige y guarda un proveedor antes de probar.']);
}

$r = gb_ai_generate('seo', 'Di "conexión correcta" en español', []);

if (!empty($r['ok'])) {
    return gb_action_respond([
        'ok' => true, 'type' => 'success',
        'proveedor' => (string)($r['proveedor'] ?? ''),
        'texto'     => (string)($r['texto'] ?? ''),
        'aviso'     => (string)($r['aviso'] ?? ''),
        'msg'       => 'Conexión IA correcta · proveedor: ' . (string)($r['proveedor'] ?? ''),
    ]);
}

return gb_action_respond([
    'ok' => false, 'type' => 'error',
    'proveedor' => (string)($r['proveedor'] ?? ''),
    'texto'     => '',
    'msg'       => 'La prueba de IA falló: ' . (string)($r['error'] ?? 'sin respuesta del proveedor.'),
]);
