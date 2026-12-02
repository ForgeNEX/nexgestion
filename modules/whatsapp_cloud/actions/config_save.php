<?php
/**
 * whatsapp · Guarda los ajustes de Configuración por secciones.
 * POST seccion=conexion|agentes|automatizaciones|notificaciones|ia|firma
 * Las credenciales sensibles (token, app secret) NO se sobreescriben si llegan vacías.
 */
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../includes/helpers.php';

$boot = wa_action_bootstrap(['wa_configuracion.gestionar'], ['POST']);
if (!$boot['ok']) { return $boot; }
global $pdo;

// Solo administradores del módulo (salvo primer arranque sin agentes registrados).
try {
    $totalAgentes = (int) $pdo->query('SELECT COUNT(*) FROM wa_agentes')->fetchColumn();
} catch (Throwable $e) { $totalAgentes = 0; }
$agenteActual = wa_current_agent($pdo, wa_current_user_id());
if ($totalAgentes > 0 && $agenteActual['rol'] !== 'admin') {
    return ['ok' => false, 'error' => 'Solo los administradores del módulo pueden cambiar la configuración.'];
}

$seccion = strtolower(trim((string) ($_POST['seccion'] ?? '')));
$post = static function (string $k, string $default = ''): string {
    return trim((string) ($_POST[$k] ?? $default));
};
$flag = static function (string $k): string {
    return (string) ($_POST[$k] ?? '0') === '1' ? '1' : '0';
};
$intMin0 = static function (string $k, string $etiqueta, int $max = 100000) use ($post) {
    $v = $post($k, '0');
    if ($v === '') { $v = '0'; }
    if (!preg_match('/^\d+$/', $v) || (int) $v > $max) {
        return ['error' => $etiqueta . ' debe ser un número entero mayor o igual que 0.'];
    }
    return ['valor' => (string) (int) $v];
};
$hora = static function (string $k, string $etiqueta) use ($post) {
    $v = $post($k);
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) {
        return ['error' => $etiqueta . ' debe tener formato HH:MM (por ejemplo 09:00).'];
    }
    return ['valor' => $v];
};

$valores = []; // clave => valor a guardar

switch ($seccion) {
    case 'conexion':
        $apiVersion = $post('conexion_api_version', 'v20.0');
        if ($apiVersion === '') { $apiVersion = 'v20.0'; }
        if (!preg_match('/^v\d{1,3}\.\d{1,2}$/', $apiVersion)) {
            return ['ok' => false, 'error' => 'La versión de API debe tener el formato vNN.N (por ejemplo v20.0).'];
        }
        $phoneId = $post('conexion_phone_number_id');
        $wabaId = $post('conexion_waba_id');
        if ($phoneId !== '' && !preg_match('/^\d{5,32}$/', $phoneId)) {
            return ['ok' => false, 'error' => 'El Phone Number ID debe ser numérico.'];
        }
        if ($wabaId !== '' && !preg_match('/^\d{5,32}$/', $wabaId)) {
            return ['ok' => false, 'error' => 'El WABA ID debe ser numérico.'];
        }
        $verify = $post('conexion_verify_token');
        if ($verify !== '' && !preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $verify)) {
            return ['ok' => false, 'error' => 'El verify token debe tener entre 8 y 128 caracteres (letras, números, guion o guion bajo).'];
        }
        $valores = [
            'conexion_phone_number_id' => $phoneId,
            'conexion_waba_id' => $wabaId,
            'conexion_api_version' => $apiVersion,
            'conexion_verify_token' => $verify,
        ];
        // Sensibles: solo si el campo llega con contenido.
        $token = (string) ($_POST['conexion_token'] ?? '');
        if (trim($token) !== '') { $valores['conexion_token'] = trim($token); }
        $secret = (string) ($_POST['conexion_app_secret'] ?? '');
        if (trim($secret) !== '') { $valores['conexion_app_secret'] = trim($secret); }
        $mensaje = 'Datos de conexión guardados.';
        break;

    case 'agentes':
        $valores = ['ver_solo_asignadas' => $flag('ver_solo_asignadas')];
        $mensaje = 'Ajustes de agentes guardados.';
        break;

    case 'automatizaciones':
        $auto = $post('auto_asignacion', 'ninguna');
        if (!in_array($auto, ['ninguna', 'primero_responde', 'round_robin'], true)) {
            return ['ok' => false, 'error' => 'Modo de auto-asignación no válido.'];
        }
        $cierre = $intMin0('auto_cierre_dias', 'El auto-cierre (días)', 3650);
        if (isset($cierre['error'])) { return ['ok' => false, 'error' => $cierre['error']]; }
        $alerta = $intMin0('alerta_sin_responder_min', 'La alerta sin responder (minutos)', 100000);
        if (isset($alerta['error'])) { return ['ok' => false, 'error' => $alerta['error']]; }

        $horarioActivo = $flag('horario_activo');
        $ini = $hora('horario_inicio', 'La hora de inicio');
        if (isset($ini['error'])) { return ['ok' => false, 'error' => $ini['error']]; }
        $fin = $hora('horario_fin', 'La hora de fin');
        if (isset($fin['error'])) { return ['ok' => false, 'error' => $fin['error']]; }
        if ($ini['valor'] >= $fin['valor']) {
            return ['ok' => false, 'error' => 'La hora de fin debe ser posterior a la hora de inicio.'];
        }
        $diasRaw = $_POST['horario_dias'] ?? [];
        if (!is_array($diasRaw)) { $diasRaw = explode(',', (string) $diasRaw); }
        $dias = [];
        foreach ($diasRaw as $d) {
            $d = trim((string) $d);
            if (!preg_match('/^[1-7]$/', $d)) {
                return ['ok' => false, 'error' => 'Los días de la semana deben estar entre 1 (lunes) y 7 (domingo).'];
            }
            $dias[(int) $d] = (int) $d;
        }
        ksort($dias);
        if ($horarioActivo === '1' && $dias === []) {
            return ['ok' => false, 'error' => 'Selecciona al menos un día de la semana para el horario comercial.'];
        }
        $mensajeFuera = (string) ($_POST['mensaje_fuera_horario'] ?? '');
        $mensajeFuera = trim(str_replace("\r\n", "\n", $mensajeFuera));
        if (mb_strlen($mensajeFuera) > 1000) {
            return ['ok' => false, 'error' => 'El mensaje fuera de horario no puede superar los 1000 caracteres.'];
        }
        $valores = [
            'auto_asignacion' => $auto,
            'auto_cierre_dias' => $cierre['valor'],
            'horario_activo' => $horarioActivo,
            'horario_inicio' => $ini['valor'],
            'horario_fin' => $fin['valor'],
            'horario_dias' => implode(',', $dias),
            'mensaje_fuera_horario' => $mensajeFuera,
            'alerta_sin_responder_min' => $alerta['valor'],
        ];
        $mensaje = 'Automatizaciones guardadas.';
        break;

    case 'notificaciones':
        $valores = [
            'sonido_activo' => $flag('sonido_activo'),
            'notificaciones_activas' => $flag('notificaciones_activas'),
        ];
        $mensaje = 'Notificaciones guardadas.';
        break;

    case 'ia':
        $tono = trim(str_replace("\r\n", "\n", (string) ($_POST['ai_tono'] ?? '')));
        if (mb_strlen($tono) > 2000) {
            return ['ok' => false, 'error' => 'Las instrucciones de tono no pueden superar los 2000 caracteres.'];
        }
        $valores = [
            'ai_enabled' => $flag('ai_enabled'),
            'ai_resumen_enabled' => $flag('ai_resumen_enabled'),
            'ai_sugerencia_enabled' => $flag('ai_sugerencia_enabled'),
            'ai_clasificacion_enabled' => $flag('ai_clasificacion_enabled'),
            'ai_auto_etiquetar' => $flag('ai_auto_etiquetar'),
            'ai_tono' => $tono,
        ];
        $mensaje = 'Ajustes de IA guardados.';
        break;

    case 'firma':
        $valores = ['firma_agente_activa' => $flag('firma_agente_activa')];
        $mensaje = 'Ajustes de firma guardados.';
        break;

    default:
        return ['ok' => false, 'error' => 'Sección de configuración no válida.'];
}

try {
    $pdo->beginTransaction();
    foreach ($valores as $k => $v) {
        wa_set_setting($pdo, (string) $k, (string) $v);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    return ['ok' => false, 'error' => 'No se pudieron guardar los ajustes: ' . $e->getMessage()];
}

return ['ok' => true, 'mensaje' => $mensaje, 'seccion' => $seccion, 'guardadas' => array_keys($valores)];
